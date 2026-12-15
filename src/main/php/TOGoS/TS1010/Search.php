<?php

/**
 * Whole-database text search: among subjects whose statements together
 * contain EVERY word, rank by how many statements match ANY word; then
 * assemble generic result rows (identity + a few highlighted snippets).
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

	/** Exact-match promotions shown (a name-collision section should stay
	 *  a header, not a page). */
	public const EXACT_MAX = 3;

	/**
	 * The identity predicates are those whose values NAME the subject --
	 * what a reader would answer if asked "what is this thing called?",
	 * best candidate first.
	 * @return string[]
	 */
	public static function getIdentityPredicates() {
		return array_merge(
			TOGoS_TS1010_Parts::NAMES,
			['http://purl.org/dc/terms/title', 'http://purl.org/dc/terms/alternative'],
			TOGoS_TS1010_Parts::SUMMARY
		);
	}

	/**
	 * Subjects the query NAMES, not just mentions, most-trusted first,
	 * all via the one expander (PageUtil::expandShorthandUri: parses
	 * display URIs and ID-shaped forms into long URIs -- a probe plan,
	 * never a per-subject render loop, A4): each word expands (search
	 * words arrive lowercased, so slugs with capitals resolve only via
	 * the whole-query pass), the whole trimmed query expands too, and
	 * finally the query is matched case-insensitively against identity
	 * text. Existence of every candidate is verified in one probe.
	 * @return string[] URIs that exist as subjects, deduplicated
	 */
	public static function exactMatches( TOGoS_TS1010_Database $db,
			TOGoS_TS1010_Filter_SearchWords $words, $queryText ) {
		$candidates = [];
		foreach( $words->all() as $word ) {
			$uri = TOGoS_TS1010_PageUtil::expandShorthandUri($word->getLiteralText());
			if( $uri !== null ) $candidates[] = $uri;
		}
		$q = trim((string)$queryText);
		if( $q !== '' ) {
			$expanded = TOGoS_TS1010_PageUtil::expandShorthandUri($q);
			if( $expanded !== null ) $candidates[] = $expanded;
			$lower = strtolower($q);
			$identity = self::getIdentityPredicates();
			$in = implode(',', array_fill(0, count($identity), '?'));
			$rows = $db->fetchAll(
				'SELECT DISTINCT subject FROM statement WHERE predicate IN ('.$in.')'
				.' AND LOWER(togetltext(object)) = ?',
				array_merge($identity, [$lower]));
			foreach( $rows as $r ) $candidates[] = $r['subject'];
		}
		$candidates = array_values(array_unique($candidates));
		if( !$candidates ) return [];
		$in = implode(',', array_fill(0, count($candidates), '?'));
		$present = array_flip(array_column(
			$db->fetchAll("SELECT DISTINCT subject FROM statement WHERE subject IN ($in)", $candidates),
			'subject')); // flip => isset() hash lookups below, not in_array scans
		$out = [];
		foreach( $candidates as $c ) {
			if( isset($present[$c]) ) $out[] = $c;
		}
		return array_slice($out, 0, self::EXACT_MAX);
	}

	/**
	 * @param TOGoS_TS1010_Filter_SearchWords $searchWords the query's words.
	 * @param string[] $exclude subjects to leave out of the mention list
	 *   (the exact-match promotion above it), so nothing shows twice.
	 * @return array ['total'=>int, 'rows'=>row[]] where row is
	 *   ['uri','displayUri','name'=>string|null,'typeLabel'=>string|null,'thumb'=>string|null,
	 *    'snippets'=>['pred'=>uri,'html'=>escaped-with-marks][]]
	 */
	public static function run( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db,
			TOGoS_TS1010_Filter_SearchWords $searchWords,
			$offset = 0, $limit = self::PAGE_SIZE, array $exclude = [] ) {
		if( $searchWords->isEmpty() ) return ['total'=>0, 'rows'=>[]];
		$offset = max(0, (int)$offset);
		$limit = min(max(1, (int)$limit), self::PAGE_SIZE);
		$texts = $searchWords->getLiteralTexts();

		// Clause/param pairs from ONE builder (see LikePattern::sqlClause):
		// every ESCAPE declaration arrives married to its encoding, so no
		// query here can forget one half (the bug this replaced ranked
		// backslashes against percent signs).
		$likes = $searchWords->likeClauses('togetltext(object)');
		$anySql = implode(' OR ', array_column($likes, 'sql'));
		$anyParams = [];
		$allIns = $allParams = [];
		foreach( $likes as $like ) {
			$anyParams = array_merge($anyParams, $like['params']);
			$allIns[] = TOGoS_TS1010_Filter_SearchWords::subjectIn($like);
			$allParams = array_merge($allParams, $like['params']);
		}
		$allAnds = implode(' AND ', $allIns); // $allIns non-empty: words were checked
		// Exclusion clause sits at the end of both queries' WHERE chains, so
		// its params append last; URIs are bound, never interpolated.
		$excludeClause = $exclude
			? ' AND subject NOT IN ('.implode(',', array_fill(0, count($exclude), '?')).')' : '';

		// Total matching subjects (each word somewhere on the subject), for
		// the count line and pagination bounds.
		$rows = $db->fetchAll(
			'SELECT COUNT(*) AS n FROM (SELECT subject FROM statement WHERE '
			.$allAnds.$excludeClause.' GROUP BY subject)',
			array_merge($allParams, $exclude));
		$total = (int)($rows[0]['n'] ?? 0);
		if( $total === 0 || $offset >= $total ) return ['total'=>$total, 'rows'=>[]];

		// Rank: statements matching ANY word counted per subject (hits),
		// restricted to subjects carrying EVERY word somewhere.
		$subjects = array_column($db->fetchAll(
			'SELECT subject, COUNT(*) AS hits FROM statement'
			.' WHERE ('.$anySql.') AND '.$allAnds.$excludeClause
			.' GROUP BY subject ORDER BY hits DESC, subject LIMIT '
			.$limit.' OFFSET '.$offset, // max/min-bounded ints above, never user SQL
			array_merge($anyParams, $allParams, $exclude)),
			'subject');
		return ['total'=>$total, 'rows'=>self::resultRows($pu, $db, $subjects, $texts)];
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
		foreach( array_chunk($subjects, TOGoS_TS1010_Parts::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			$rows = $db->fetchAll(
				"SELECT subject, predicate, object FROM statement WHERE subject IN ($in)",
				$chunk);
			foreach( $rows as $row ) $statements[$row['subject']][] = $row;
		}
		$out = [];
		$identity = self::getIdentityPredicates(); // once per page, not per row
		foreach( $subjects as $uri ) {
			$rows = $statements[$uri] ?? [];
			$byPred = TOGoS_TS1010_Parts::groupByPredicate($rows);
			$name = TOGoS_TS1010_Parts::firstText($byPred, $identity);
			$thumbs = TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::IMAGES);
			$out[] = [
				'uri' => $uri,
				'displayUri' => $pu->displayUri($uri, $byPred[TOGoS_TS1010_Parts::RDF_TYPE] ?? []),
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
			// $words are non-empty by origin (SearchWords guarantees it);
			// no empty-string guards here, which once meant array_filter
			// silently dropping the literal word '0' from highlighting.
			foreach( $words as $w ) if( strpos($lower, $w) !== false ) $matched++;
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
		$alt = implode('|', array_map(function( $w ) { return preg_quote($w, '/'); }, $words));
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
