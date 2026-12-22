<?php

/**
 * Helpers for the 3DPrintingLog.org import model: PrintEvent / LogEntry /
 * Anchor subjects, whose IDs embed dates (prints:YYYYMMDDTHHMM-PRINTER,
 * notes:YYYYMMDD-label, thingies:anchor:label). gcodeRef ties an entry to a
 * part slice -- `p1404a` (slice a of part 1404), `bt009c` -- by the inverse
 * of TOGoS_TS1010_PageUtil::partIdName's ranges.
 *
 * Deliberately sibling to (not a subclass of) Parts: the vocabularies differ;
 * only the grouping helpers are reused via TOGoS_TS1010_Parts.
 *
 * @see TOGoS_TS1010_PageAction_ShowPrintsPage
 */
class TOGoS_TS1010_Prints
{
	// The workshop: namespace, single-sourced from Parts (the two literal
	// copies were one drift away from disagreement).
	public const WORK = TOGoS_TS1010_Parts::WORK;
	public const ANCHOR_ROOT = 'tag:nuke24.net,2026-11:thingies:anchor:';

	public const TYPE_PRINT_EVENT = self::WORK.'PrintEvent';
	// LogEntry moved to general: in the vocabulary split (2026-12);
	// PrintEvent/Anchor stayed under workshop:.
	public const TYPE_LOG_ENTRY = TOGoS_TS1010_Parts::GENERAL.'LogEntry';
	public const TYPE_ANCHOR = self::WORK.'Anchor';

	/** rdf:type object URI -> friendly badge (mirrors Parts::TYPE_LABELS). */
	public const TYPE_BADGES = [
		self::TYPE_PRINT_EVENT => 'Print',
		self::TYPE_LOG_ENTRY => 'Log',
		self::TYPE_ANCHOR => 'Anchor',
	];

	public const GCODE_REF = self::WORK.'gcodeRef';
	public const RELATED_ITEM = self::WORK.'relatedItem';
	public const RESULT = self::WORK.'result';
	public const DEPICTION = 'http://xmlns.com/foaf/0.1/depiction';
	public const SLICED_FROM_PART = self::WORK.'slicedFromPart';
	public const WAS_GENERATED_BY = 'http://www.w3.org/ns/prov#wasGeneratedBy';
	public const GCODE_ROOT = 'tag:nuke24.net,2026-11:thingies:gcode:';

	/** Openscad renders per referenced part, and per entry overall. */
	public const RENDERS_PER_PART = 1;
	public const MAX_RENDERS = 3;

	/** Predicate -> short chip label; order in this map is display order. */
	public const PARAM_LABELS = [
		self::WORK.'filamentRef' => 'filament',
		self::WORK.'batchRef' => 'batch',
		self::WORK.'fedFromDryer' => 'dryer',
		self::WORK.'nozzleTemp' => 'nozzle',
		self::WORK.'bedTemp' => 'bed',
		self::WORK.'printSpeed' => 'speed',
		self::WORK.'printTime' => 'time',
		self::WORK.'extrusionMultiplier' => 'extr',
		self::WORK.'zOffset' => 'z-off',
		self::WORK.'xyOffset' => 'xy-off',
		self::WORK.'usedGlue' => 'glue',
		self::WORK.'forProject' => 'project',
		self::WORK.'preparation' => 'prep',
	];

	/**
	 * Fetch fully-assembled entry rows for every subject matching the given
	 * selection SQL (must yield a `subject` column). Ordering is left to the
	 * caller (see sortEntries()).
	 *
	 * Three graph hops beyond the entries' own statements: gcodeRef targets
	 * are GcodeFile nodes whose slicedFromPart gives the typed part link
	 * (string-parsing the node's name is the fallback when the fact is
	 * missing); PrintedItems link back at PrintEvents via prov:wasGeneratedBy
	 * (inbound, indexed by statement_object); and the referenced parts'
	 * openscad renderings ride along.
	 *
	 * @return array list of ['uri','short','localId','date','time','printer',
	 *   'badge','result','gcodes','items','produced','params','texts',
	 *   'images','renders'], where gcodes are ['label','uri'|null,'gcodeUri',
	 *   'known','nodeKnown'] part references (uri = resolved part), items are
	 *   related items minus those already listed as produced, texts are
	 *   Parts::proseBlocks() triples, and renders are
	 *   ['url','part','uri'] openscad renderings of the parts involved.
	 */
	public static function fetchEntries( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, $subjectSql, array $subjectParams = [] ) {
		$uris = [];
		foreach( $db->fetchAll($subjectSql, $subjectParams) as $r ) $uris[$r['subject']] = true;
		if( empty($uris) ) return [];

		$xrefsByEntry = [];
		$nodesByEntry = [];
		$entries = [];
		$uris = array_keys($uris);
		foreach( array_chunk($uris, TOGoS_TS1010_Parts::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			$rows = $db->fetchAll(
				"SELECT subject, predicate, object FROM statement WHERE subject IN ($in)",
				$chunk
			);
			$bySubject = [];
			foreach( $rows as $row ) $bySubject[$row['subject']][] = $row;
			foreach( $bySubject as $uri => $rows2 ) {
				$pending = [];
				$gcodeNodes = [];
				$entries[$uri] = self::assemble($pu, $uri, TOGoS_TS1010_Parts::groupByPredicate($rows2), $pending, $gcodeNodes);
				$xrefsByEntry[$uri] = $pending;
				$nodesByEntry[$uri] = $gcodeNodes;
			}
		}

		// Hop one: gcode node -> part, the typed fact, where asserted.
		$allNodes = [];
		foreach( $nodesByEntry as $nodes ) foreach( $nodes as $n ) $allNodes[$n] = true;
		$partOfNode = [];
		foreach( array_chunk(array_keys($allNodes), TOGoS_TS1010_Parts::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			foreach( $db->fetchAll(
				"SELECT subject, object FROM statement WHERE predicate = ? AND subject IN ($in)",
				array_merge([self::SLICED_FROM_PART], $chunk)
			) as $row ) {
				if( !isset($partOfNode[$row['subject']]) ) $partOfNode[$row['subject']] = $row['object'];
			}
		}

		// Hop two: items produced by these entries (inbound wasGeneratedBy).
		$producedBy = [];
		foreach( array_chunk($uris, TOGoS_TS1010_Parts::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			foreach( $db->fetchAll(
				"SELECT subject, object FROM statement WHERE predicate = ? AND object IN ($in)",
				array_merge([self::WAS_GENERATED_BY], $chunk)
			) as $row ) {
				$producedBy[$row['object']][] = $row['subject'];
			}
		}

		// One existence check for everything xref'd (parts, direct URIs,
		// gcode nodes), so chips only link to things actually loaded.
		$allXref = [];
		foreach( $xrefsByEntry as $pending ) foreach( $pending as $g ) $allXref[$g] = true;
		foreach( $allNodes as $node => $_ ) $allXref[$node] = true;
		foreach( $partOfNode as $part ) $allXref[$part] = true;
		$known = [];
		$allXref = array_keys($allXref);
		foreach( array_chunk($allXref, TOGoS_TS1010_Parts::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			foreach( $db->fetchAll("SELECT DISTINCT subject FROM statement WHERE subject IN ($in)", $chunk) as $r ) {
				$known[$r['subject']] = true;
			}
		}

		// Openscad renderings of the referenced parts, so a print row shows
		// what the part looks like without a visit to the part page.
		$renders = [];
		$renderPred = TOGoS_TS1010_Parts::PARTS.'openscadRendering';
		foreach( array_chunk(array_keys($known), TOGoS_TS1010_Parts::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			$rows = $db->fetchAll(
				"SELECT subject, object FROM statement WHERE predicate = ? AND subject IN ($in)",
				array_merge([$renderPred], $chunk)
			);
			foreach( $rows as $row ) {
				if( TOGoS_TS1010_Parts::isHttp($row['object']) ) $renders[$row['subject']][] = $row['object'];
			}
		}

		$out = [];
		foreach( $entries as $uri => $entry ) {
			$xrefs = $xrefsByEntry[$uri];
			foreach( $entry['gcodes'] as $i => $gcode ) {
				if( $gcode['gcodeUri'] !== null ) {
					$typed = $partOfNode[$gcode['gcodeUri']] ?? $gcode['uri']; // typed beats label-parse
					$entry['gcodes'][$i]['uri'] = $typed;
					if( $typed !== null ) $xrefs[] = $typed;
					$entry['gcodes'][$i]['nodeKnown'] = isset($known[$gcode['gcodeUri']]);
				}
				$entry['gcodes'][$i]['known'] = $entry['gcodes'][$i]['uri'] !== null && isset($known[$entry['gcodes'][$i]['uri']]);
			}
			$produced = [];
			foreach( ($producedBy[$uri] ?? []) as $itemUri ) {
				$produced[] = ['label' => $pu->shortRef($itemUri), 'uri' => $itemUri];
			}
			$entry['produced'] = $produced;
			$producedSet = array_column($produced, 'uri');
			$entry['items'] = array_values(array_filter($entry['items'],
				function( $item ) use( $producedSet ) { return $item['uri'] === null || !in_array($item['uri'], $producedSet); }));
			$seen = [];
			foreach( $xrefs as $partUri ) {
				if( !isset($renders[$partUri]) || ($seen[$partUri] ?? 0) >= self::RENDERS_PER_PART ) continue;
				$seen[$partUri] = ($seen[$partUri] ?? 0) + 1;
				$entry['renders'][] = ['url' => $renders[$partUri][0], 'part' => $pu->shortRef($partUri), 'uri' => $partUri];
			}
			$entry['renders'] = array_slice($entry['renders'], 0, self::MAX_RENDERS);
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * @param array $pendingGcode out: part/direct URIs this entry references,
	 * for the caller's existence check.
	 * @param array $gcodeNodes out: GcodeFile node URIs, for the caller's
	 * slicedFromPart hop.
	 */
	private static function assemble( TOGoS_TS1010_PageUtil $pu, $uri, array $byPred, array &$pendingGcode, array &$gcodeNodes ) {
		$short = $pu->shortRef($uri);
		$localId = $short;
		$pos = strrpos($localId, ':');
		if( $pos !== false ) $localId = substr($localId, $pos + 1);
		$entry = [
			'uri' => $uri,
			'short' => $short,
			'localId' => $localId,
			'date' => null,
			'time' => null,
			'printer' => null,
			'badge' => null,
			'result' => null,
			'gcodes' => [],
			'items' => [],
			'produced' => [],
			'params' => [],
			'texts' => [],
			'images' => [],
			'renders' => [],
		];
		if( preg_match('/^(\d{8})(?:T(\d{4}))?(?:-([A-Za-z0-9]+))?$/', $localId, $m) ) {
			$entry['date'] = substr($m[1], 0, 4).'-'.substr($m[1], 4, 2).'-'.substr($m[1], 6, 2);
			$entry['time'] = ($m[2] ?? '') !== '' ? substr($m[2], 0, 2).':'.substr($m[2], 2, 2) : null;
			$entry['printer'] = isset($m[3]) && $m[3] !== '' ? $m[3] : null;
		}

		foreach( ($byPred[TOGoS_TS1010_Parts::RDF_TYPE] ?? []) as $type ) {
			if( isset(self::TYPE_BADGES[$type]) ) $entry['badge'] = self::TYPE_BADGES[$type];
		}
		$result = $byPred[self::RESULT][0] ?? null;
		if( $result !== null ) $entry['result'] = TOGoS_TS1010_Parts::literalText($result);

		foreach( ($byPred[self::GCODE_REF] ?? []) as $object ) {
			if( strpos($object, self::GCODE_ROOT) === 0 ) {
				// A GcodeFile node: the part comes from its slicedFromPart
				// fact (resolved by the caller); the label-parse is fallback.
				$label = substr($object, strlen(self::GCODE_ROOT));
				$entry['gcodes'][] = [
					'label' => $label, 'uri' => self::partUriForLabel($label),
					'gcodeUri' => $object, 'known' => false, 'nodeKnown' => false,
				];
				$gcodeNodes[] = $object;
				$pendingGcode[] = $object;
			}
			elseif( strpos($object, 'data:') === 0 ) {
				// Legacy literal (the importer no longer emits these).
				$label = TOGoS_TS1010_Parts::literalText($object);
				$entry['gcodes'][] = [
					'label' => $label, 'uri' => self::partUriForLabel($label),
					'gcodeUri' => null, 'known' => false, 'nodeKnown' => false,
				];
				$part = self::partUriForLabel($label);
				if( $part !== null ) $pendingGcode[] = $part;
			}
			else {
				// Already a part/item reference; label comes from its URI.
				$entry['gcodes'][] = [
					'label' => null, 'uri' => $object,
					'gcodeUri' => null, 'known' => false, 'nodeKnown' => false,
				];
				$pendingGcode[] = $object;
			}
		}
		// The entry's own ID may be a part label (anchors like bt009c, and
		// notes embedding p1149a); use it as a renders xref only -- the ID
		// isn't an asserted gcodeRef, so it gets no chip.
		$self = self::partUriForLabel($localId);
		if( $self !== null ) $pendingGcode[] = $self;
		foreach( ($byPred[self::RELATED_ITEM] ?? []) as $object ) {
			$entry['items'][] = [
				'label' => strpos($object, 'data:') === 0 ? TOGoS_TS1010_Parts::literalText($object) : $pu->shortRef($object),
				'uri' => strpos($object, 'data:') === 0 ? null : $object,
			];
		}
		foreach( self::PARAM_LABELS as $predicate => $label ) {
			foreach( ($byPred[$predicate] ?? []) as $object ) {
				$entry['params'][] = ['label' => $label, 'value' => TOGoS_TS1010_Parts::literalText($object)];
			}
		}
		foreach( TOGoS_TS1010_Parts::proseBlocks($byPred) as $block ) $entry['texts'][] = $block;
		foreach( ($byPred[self::DEPICTION] ?? []) as $object ) {
			if( TOGoS_TS1010_Parts::isHttp($object) ) {
				$entry['images'][] = ['url' => $object, 'name' => TOGoS_TS1010_Parts::filename($object)];
			}
		}
		return $entry;
	}

	/**
	 * Map a gcode/anchor label like p1404a, bt009c, or gfm023 to the part URI
	 * it slices (inverse of PageUtil::partIdName's ranges). p-labels carry
	 * batch/attempt junk after the number (p2560a8a); the part is still the
	 * leading digits. bt/gfm stay strict: exactly the 3 padded digits, then
	 * letters only. Null when the label isn't part-shaped (bare numbers stay
	 * null: ambiguous with other ID spaces).
	 */
	public static function partUriForLabel( $label ) {
		if( preg_match('/^p(\d+)[a-z0-9]*$/i', $label, $m) ) {
			$n = (int)$m[1];
			return $n >= 1000 ? TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.$n : null;
		}
		if( preg_match('/^bt(\d{3})[a-z]*$/i', $label, $m) ) return TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.(600 + (int)$m[1]);
		if( preg_match('/^gfm(\d{3})[a-z]*$/i', $label, $m) ) return TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.(500 + (int)$m[1]);
		return null;
	}

	/** Human label for a gcode chip: the literal label, else shortRef(URI). */
	public static function gcodeLabel( TOGoS_TS1010_PageUtil $pu, array $gcode ) {
		return $gcode['label'] ?? $pu->shortRef($gcode['uri']);
	}

	/** Sort entries by date/time descending (undated last, then by ID). */
	public static function sortEntries( array $entries ) {
		$key = function( $e ) {
			return ($e['date'] ?? '0000-00-00').'|'.($e['time'] ?? '').'|'.$e['localId'];
		};
		usort($entries, function( $a, $b ) use( $key ) { return strcmp($key($b), $key($a)); });
		return $entries;
	}

	/**
	 * Assembled entries that mention the given part (SQL candidates narrowed
	 * by exact PHP-side matching), newest first.
	 */
	public static function fetchMentionsForPart( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, $partUri ) {
		$uris = self::subjectsMentioningPart($db, $partUri);
		if( empty($uris) ) return [];
		$entries = self::fetchEntries($pu, $db,
			'SELECT subject FROM statement WHERE subject IN ('
			.implode(',', array_fill(0, count($uris), '?')).')', $uris);
		$tail = strpos($partUri, TOGoS_TS1010_PageUtil::PARTS_OID_ROOT) === 0
			? substr($partUri, strlen(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT)) : null;
		$name = $tail !== null ? TOGoS_TS1010_PageUtil::partIdName($tail) : null;
		$kept = [];
		foreach( $entries as $entry ) {
			if( self::entryMentionsPart($entry, $partUri, $name) ) $kept[] = $entry;
		}
		return self::sortEntries($kept);
	}

	/** Exact counterpart of subjectsMentioningPart's fuzzy LIKE conditions. */
	public static function entryMentionsPart( array $entry, $partUri, $name ) {
		foreach( $entry['gcodes'] as $gcode ) {
			if( $gcode['uri'] === $partUri ) return true;
		}
		if( $name === null ) return false;
		// (?![0-9]): the number is maximal, so a digit right after the name's
		// digits means a different part (p24185x is not p2418).
		if( preg_match('/^'.preg_quote($name, '/').'(?![0-9])[a-z0-9]*$/i', $entry['localId']) ) return true; // anchor
		return (bool)preg_match('/-'.preg_quote($name, '/').'(?![0-9])[a-z0-9]*$/i', $entry['localId']); // notes ID
	}

	/**
	 * Entry subjects (print events, log entries, anchors) mentioning the
	 * given part: by gcodeRef URI, by slice-label prefix (data:,p1148...),
	 * by anchor ID, or by log-entry ID label (notes:DATE-p1149a).
	 */
	public static function subjectsMentioningPart( TOGoS_TS1010_Database $db, $partUri ) {
		$conds = ["predicate = ? AND object = ?"];
		$params = [self::GCODE_REF, $partUri];
		// Entries whose gcodeRef node declares slicedFromPart = this part.
		$conds[] = 'predicate = ? AND object IN (SELECT subject FROM statement WHERE predicate = ? AND object = ?)';
		$params[] = self::GCODE_REF;
		$params[] = self::SLICED_FROM_PART;
		$params[] = $partUri;
		$tail = null;
		if( strpos($partUri, TOGoS_TS1010_PageUtil::PARTS_OID_ROOT) === 0 ) {
			$tail = substr($partUri, strlen(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT));
		}
		$name = $tail !== null ? TOGoS_TS1010_PageUtil::partIdName($tail) : null;
		if( $name !== null ) {
			$conds[] = 'predicate = ? AND object LIKE ?';
			$params[] = self::GCODE_REF;
			$params[] = 'data:,'.$name.'%';
			$conds[] = 'subject LIKE ?';
			$params[] = self::ANCHOR_ROOT.$name.'%';
			$conds[] = "subject LIKE ?";
			$params[] = 'tag:nuke24.net,2026-11:notes:%-'.$name.'%';
		}
		$rows = $db->fetchAll(
			'SELECT DISTINCT subject FROM statement WHERE ('.implode(') OR (', $conds).')'
			. ' AND subject IN (SELECT subject FROM statement WHERE predicate = ?'
			.' AND object IN (?, ?, ?))',
			array_merge($params, [
				TOGoS_TS1010_Parts::RDF_TYPE,
				self::TYPE_PRINT_EVENT, self::TYPE_LOG_ENTRY, self::TYPE_ANCHOR,
			])
		);
		return array_column($rows, 'subject');
	}
}
