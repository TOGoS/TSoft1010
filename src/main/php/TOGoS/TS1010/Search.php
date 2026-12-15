<?php

/**
 * Whole-database text search: rank subjects by how many of their statement
 * objects contain every search word, then assemble generic result rows
 * (identity + a few highlighted match snippets).
 *
 * Word semantics mirror TOGoS_TS1010_PartFilter's (each word must appear in
 * SOME object of the subject, via the togetltext() decoder -- AND across
 * words, substring within), minus its 3D-part type gate. The row shape is
 * deliberately type-agnostic -- parts, prints, log entries, namespaces and
 * observation nodes all reduce to identity + prose -- so the same fragment
 * can later serve category members in place of the part-specific lists.
 *
 * @see TOGoS_TS1010_PageAction_ShowSearchPage
 * @see src/views/php/entity-rows.php
 */
class TOGoS_TS1010_Search
{
	/** Subjects per results page. */
	public const PAGE_SIZE = 50;

	/** Match snippets kept per result row. */
	public const SNIPPETS_PER_ROW = 3;

	/** Snippet context, in characters, around the first match. */
	public const SNIPPET_BEFORE = 60;
	public const SNIPPET_AFTER = 120;

	/** Workspool OID arcs (display aliases are PageUtil's business). */
	public const WSITEM_NS = 'urn:oid:1.3.6.1.4.1.44868.260.';
	public const JARSB_NS = 'urn:oid:1.3.6.1.4.1.44868.262.';

	/** Identity predicates, best label first: explicit names win, then
	 *  dcterms titles (log entries) and alternatives (the print-log's
	 *  work:slug labels), then the summary one-liner. */
	public const IDENTITY = [
		TOGoS_TS1010_Parts::GENERAL.'name',
		TOGoS_TS1010_Parts::GENERAL.'title',
		'http://purl.org/dc/terms/title',
		'http://purl.org/dc/terms/alternative',
		TOGoS_TS1010_Parts::GENERAL.'shortDescription',
	];

	/**
	 * Resolve a word that has entity-ID FORM (not merely some text) to its
	 * canonical URI; null when the shape is ambiguous (bare digits, p below
	 * 1000). Mirrors Scratch38-S0036's shortNameToUri: any WS+-digits shares
	 * the Workspool base (the family prefix is a class HINT, the type
	 * refines), JARSB is its own arc, gfm/bt fold into the parts arc's
	 * 500/600 offsets at exactly the digit counts PageUtil::partIdName
	 * mints. Existence is the caller's problem -- dangling IDs are worth
	 * showing too.
	 */
	public static function shorthandIri( $word ) {
		$w = strtolower(trim((string)$word)); // search words arrive lowercased
		$m = [];
		if( preg_match('/^ws[a-z]+-(\d{1,9})$/', $w, $m) ) return self::WSITEM_NS.$m[1];
		if( preg_match('/^jarsb-(\d{1,9})$/', $w, $m) ) return self::JARSB_NS.$m[1];
		if( preg_match('/^gfm(\d{3})$/', $w, $m) ) return TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.(500 + (int)$m[1]);
		if( preg_match('/^bt(\d{3})$/', $w, $m) ) return TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.(600 + (int)$m[1]);
		if( preg_match('/^p(\d{4,})$/', $w, $m) ) return TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.$m[1];
		return null;
	}

	/**
	 * Subjects the query NAMES, not just mentions, most-trusted first:
	 * ID-shaped words resolve via shorthandIri; the whole query is then
	 * compared case-insensitively against every subject's display name
	 * (shortUri -- exactly the naming the pages show, so 'gfm023' finds
	 * p523's sibling spellings for free) and against identity text.
	 * @return string[] URIs that exist as subjects, deduplicated
	 */
	public static function exactMatches( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db,
			array $words, $queryText ) {
		$candidates = [];
		foreach( $words as $word ) {
			$iri = self::shorthandIri($word);
			if( $iri !== null ) $candidates[] = $iri;
		}
		$q = trim((string)$queryText);
		if( $q !== '' ) {
			$lower = strtolower($q);
			foreach( $db->fetchAll('SELECT DISTINCT subject FROM statement') as $r ) {
				if( strtolower($pu->shortUri($r['subject'])) === $lower ) $candidates[] = $r['subject'];
			}
			$in = implode(',', array_fill(0, count(self::IDENTITY), '?'));
			$rows = $db->fetchAll(
				'SELECT DISTINCT subject FROM statement WHERE predicate IN ('.$in.')'
				.' AND LOWER(togetltext(object)) = ?',
				array_merge(self::IDENTITY, [$lower]));
			foreach( $rows as $r ) $candidates[] = $r['subject'];
		}
		$candidates = array_values(array_unique($candidates));
		if( !$candidates ) return [];
		$in = implode(',', array_fill(0, count($candidates), '?'));
		$present = array_column(
			$db->fetchAll("SELECT DISTINCT subject FROM statement WHERE subject IN ($in)", $candidates),
			'subject');
		$out = [];
		foreach( $candidates as $c ) {
			if( in_array($c, $present, true) ) $out[] = $c;
		}
		return array_slice($out, 0, 3); // a name collision section should stay a header, not a page
	}

	/**
	 * @param string[] $words lowercased search words (non-empty).
	 * @param string[] $exclude subjects to leave out of the mention list
	 *   (the exact-match promotion above it), so nothing shows twice.
	 * @return array ['total'=>int, 'rows'=>row[]] where row is
	 *   ['uri','name'=>string|null,'typeLabel'=>string|null,'thumb'=>string|null,
	 *    'snippets'=>['pred'=>uri,'html'=>escaped-with-marks][]]
	 */
	public static function run( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, array $words,
			$offset = 0, $limit = self::PAGE_SIZE, array $exclude = [] ) {
		$words = array_values(array_filter($words, function( $w ) { return $w !== '' && trim($w) !== ''; }));
		if( !$words ) return ['total'=>0, 'rows'=>[]];
		$offset = max(0, (int)$offset);
		$limit = min(max(1, (int)$limit), self::PAGE_SIZE);

		// The ONE word-to-pattern doorway (PartFilter::likePattern, '&'
		// escape) -- shared so the two front-ends cannot drift encodings.
		$likes = array_map(['TOGoS_TS1010_PartFilter', 'likePattern'], $words);
		// Exclusion clause sits at the end of both queries' WHERE chains, so
		// its params append last; URIs are bound, never interpolated.
		$notIn = $exclude
			? ' AND subject NOT IN ('.implode(',', array_fill(0, count($exclude), '?')).')' : '';
		// Total matching subjects (each word somewhere on the subject), for
		// the count line and pagination bounds.
		$sql = 'SELECT COUNT(*) FROM (SELECT subject FROM statement'
			.' WHERE subject IN ('.self::wordSubquery($likes[0]).')';
		$params = [$likes[0]];
		foreach( array_slice($likes, 1) as $like ) {
			$sql .= ' AND subject IN ('.self::wordSubquery($like).')';
			$params[] = $like;
		}
		$sql .= $notIn.' GROUP BY subject)';
		$params = array_merge($params, $exclude);
		$counts = $db->fetchAll($sql, $params);
		$total = (int)($counts[0]['COUNT(*)'] ?? 0);
		if( $total === 0 || $offset >= $total ) return ['total'=>$total, 'rows'=>[]];

		// Rank: statements matching ANY word counted per subject (hits),
		// restricted to subjects carrying EVERY word somewhere -- word 1 is
		// already implied by the OR, so it needs no separate IN subquery.
		$or = implode(' OR ', array_fill(0, count($likes), "togetltext(object) LIKE ? ESCAPE '&'"));
		$sql = 'SELECT subject, COUNT(*) hits FROM statement'
			." WHERE ($or)";
		$params = $likes;
		foreach( array_slice($likes, 1) as $like ) {
			$sql .= ' AND subject IN ('.self::wordSubquery($like).')';
			$params[] = $like;
		}
		$sql .= $notIn.' GROUP BY subject ORDER BY hits DESC, subject LIMIT '.
			$limit.' OFFSET '.$offset; // ints: clamp()ed above, not user SQL
		$params = array_merge($params, $exclude);
		$subjects = array_column($db->fetchAll($sql, $params), 'subject');
		return ['total'=>$total, 'rows'=>self::resultRows($pu, $db, $subjects, $words)];
	}

	private static function wordSubquery( $like ) {
		return 'SELECT DISTINCT subject FROM statement'
			." WHERE togetltext(object) LIKE ? ESCAPE '&'";
	}

	/**
	 * Generic rows for the given subjects, preserving the caller's order.
	 * One batched fetch of their statements serves identity, type label,
	 * thumbnail and snippet selection alike.
	 */
	public static function resultRows( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db,
			array $subjects, array $words ) {
		if( !$subjects ) return [];
		$statements = [];
		foreach( array_chunk($subjects, 400) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			$rows = $db->fetchAll(
				"SELECT subject, predicate, object FROM statement WHERE subject IN ($in)",
				$chunk);
			foreach( $rows as $row ) $statements[$row['subject']][] = $row;
		}
		$out = [];
		foreach( $subjects as $uri ) {
			$rows = $statements[$uri] ?? [];
			$byPred = TOGoS_TS1010_Parts::groupByPredicate($rows);
			$name = TOGoS_TS1010_Parts::firstText($byPred, self::IDENTITY);
			$thumbs = TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::IMAGES);
			$out[] = [
				'uri' => $uri,
				'name' => $name,
				'typeLabel' => TOGoS_TS1010_Parts::typeLabel($byPred),
				'thumb' => $thumbs[0]['url'] ?? null,
				'snippets' => self::matchSnippets($pu, $rows, $words),
			];
		}
		return $out;
	}

	/**
	 * Up to SNIPPETS_PER_ROW statements whose decoded text matches, the
	 * ones covering more distinct words first (then stored order).
	 */
	public static function matchSnippets( TOGoS_TS1010_PageUtil $pu, array $rows, array $words ) {
		$candidates = [];
		foreach( $rows as $row ) {
			if( $row['predicate'] === TOGoS_TS1010_Parts::RDF_TYPE ) continue; // typed URIs, not prose
			$text = TOGoS_TS1010_Parts::literalText($row['object']);
			$lower = strtolower($text);
			$matched = 0;
			foreach( $words as $w ) if( $w !== '' && strpos($lower, $w) !== false ) $matched++;
			if( $matched === 0 ) continue;
			$candidates[] = ['matched'=>$matched, 'order'=>count($candidates),
				'pred'=>$row['predicate'], 'text'=>$text];
		}
		usort($candidates, function( $a, $b ) {
			if( $a['matched'] !== $b['matched'] ) return $b['matched'] - $a['matched'];
			return $a['order'] - $b['order'];
		});
		$out = [];
		foreach( array_slice($candidates, 0, self::SNIPPETS_PER_ROW) as $c ) {
			$out[] = ['pred'=>$c['pred'], 'html'=>self::snippetHtml($pu, $c['text'], $words)];
		}
		return $out;
	}

	/** One-line window around the first match of any word, escaped, marked. */
	public static function snippetHtml( TOGoS_TS1010_PageUtil $pu, $text, array $words ) {
		$lower = strtolower($text);
		$pos = false;
		foreach( $words as $w ) {
			if( $w === '' ) continue;
			$at = strpos($lower, $w);
			if( $at !== false && ($pos === false || $at < $pos) ) $pos = $at;
		}
		$cutStart = $pos === false ? 0 : max(0, $pos - self::SNIPPET_BEFORE);
		$cutEnd = $pos === false ? self::SNIPPET_BEFORE + self::SNIPPET_AFTER
			: $pos + self::SNIPPET_AFTER;
		$window = substr($text, $cutStart, $cutEnd - $cutStart);
		$window = preg_replace('/\s+/u', ' ', $window);
		if( $window === null ) return $pu->e($text); // invalid UTF-8: plain, no marking
		$prefix = $cutStart > 0 ? '…' : '';
		$suffix = strlen($text) > $cutEnd ? '…' : '';
		// Escape the window in pieces so matched spans can carry <mark>.
		$alt = implode('|', array_map(function( $w ) { return preg_quote($w, '/'); }, array_filter($words)));
		$html = $prefix;
		if( $alt !== '' ) {
			$parts = preg_split('/('.$alt.')/iu', $window, -1, PREG_SPLIT_DELIM_CAPTURE);
			if( $parts !== false ) {
				foreach( $parts as $i => $part )
					$html .= $i % 2 ? '<mark>'.$pu->e($part).'</mark>' : $pu->e($part);
			} else $html .= $pu->e($window);
		} else $html .= $pu->e($window);
		return $html.$suffix;
	}
}
