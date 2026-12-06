<?php

/**
 * URI vocabulary and presentation helpers for the 3D-parts views.
 *
 * Self-contained to that feature (see PageAction/ShowAboutPage, ShowPartsPage)
 * so it can be removed alongside them. Knows nothing about the
 * framework beyond a PageUtil for escaping/linking and a Database for cards.
 */
class TOGoS_TS1010_Parts
{
	public const GENERAL = 'tag:nuke24.net,2026-11:general:';
	public const PARTS = 'tag:nuke24.net,2026-11:3dparts:';
	public const TOGETL = 'tag:nuke24.net,2026-11:togetl:';
	public const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
	public const RDFS_COMMENT = 'http://www.w3.org/2000/01/rdf-schema#comment';

	public const TYPE_PART = self::PARTS . 'Part';
	public const TYPE_PART_SET = self::PARTS . 'PartSet';
	public const TYPE_PART_CATEGORY = self::PARTS . 'PartCategory';
	public const CONTENT_TYPE = self::TOGETL . 'contentType';

	// PartSets list members forward (`general:member`); PartCategories are
	// populated implicitly by their parts' `general:isMemberOf` back-refs.
	public const MEMBER = self::GENERAL . 'member';
	public const IS_MEMBER_OF = self::GENERAL . 'isMemberOf';
	public const SEE_ALSO = self::GENERAL . 'seeAlso';
	public const OBSOLETED_BY = self::GENERAL . 'obsoletedBy';

	// Short display labels for rdf:type objects, for the "Part Set · <uri>" line.
	// Unknown types fall back to their last URI segment.
	public const TYPE_LABELS = [
		self::PARTS.'Part' => 'Part',
		self::PARTS.'PartSet' => 'Part Set',
		self::PARTS.'PartCategory' => 'Part Category',
		self::GENERAL.'Category' => 'Category',
		self::TOGETL.'File' => 'File',
		self::TOGETL.'Document' => 'Document',
		self::TOGETL.'DocumentImport' => 'Import',
		self::TOGETL.'Namespace' => 'Namespace',
		self::TOGETL.'Narration' => 'Narration',
		self::GENERAL.'ProjectBase' => 'Project',
		self::GENERAL.'Format' => 'Format',
		self::GENERAL.'Standard' => 'Standard',
		'http://www.w3.org/1999/02/22-rdf-syntax-ns#Property' => 'Property',
		'http://www.w3.org/2000/01/rdf-schema#Class' => 'Class',
		'http://www.w3.org/2000/01/rdf-schema#Datatype' => 'Datatype',
	];

	// Predicate groups used to build the "nice" part view.
	public const NAMES = [ self::GENERAL.'name', self::GENERAL.'title' ];
	public const SUMMARY = [ self::GENERAL.'shortDescription' ];
	public const TEXT = [ self::RDFS_COMMENT ];
	public const IMAGES = [ self::PARTS.'openscadRendering', self::GENERAL.'image', self::GENERAL.'photo', 'http://xmlns.com/foaf/0.1/depiction' ];
	public const DOWNLOADS = [ self::PARTS.'stlFile', self::PARTS.'csgFile', self::PARTS.'openscadDesign', self::GENERAL.'file' ];
	public const LINKS = [
		self::GENERAL.'isDocumentedBy', self::GENERAL.'source', self::GENERAL.'mirror',
		self::GENERAL.'demo', self::GENERAL.'projectHomepage',
	];

	/**
	 * Group statement rows by predicate into predicate => [object, ...].
	 * @param array[] $rows each with 'predicate' and 'object' keys
	 * @return array<string,string[]>
	 */
	public static function groupByPredicate( array $rows ) {
		$byPred = [];
		foreach( $rows as $row ) $byPred[$row['predicate']][] = $row['object'];
		return $byPred;
	}

	public static function isPart( array $byPred ) {
		return isset($byPred[self::RDF_TYPE]) && in_array(self::TYPE_PART, $byPred[self::RDF_TYPE], true);
	}

	/** True if the subject is typed PartSet or PartCategory (a "collection"). */
	public static function isCollection( array $byPred ) {
		if( empty($byPred[self::RDF_TYPE]) ) return false;
		return array_intersect($byPred[self::RDF_TYPE], [self::TYPE_PART_SET, self::TYPE_PART_CATEGORY]) !== [];
	}

	/**
	 * Short human label(s) for the subject's rdf:type(s): mapped ones use
	 * TYPE_LABELS, others their trailing URI segment. Null when untyped.
	 */
	public static function typeLabel( array $byPred ) {
		$labels = [];
		foreach( $byPred[self::RDF_TYPE] ?? [] as $typeUri ) {
			$label = self::TYPE_LABELS[$typeUri] ?? null;
			if( $label === null ) {
				$cut = max(strrpos($typeUri, ':'), strrpos($typeUri, '#'));
				$label = $cut === false ? $typeUri : substr($typeUri, $cut + 1);
			}
			$labels[$label] = true;
		}
		return $labels ? implode(' / ', array_keys($labels)) : null;
	}

	/**
	 * ['label','url'] pairs pointing at every referenced subject's canonical
	 * page. (Routing was per-type once (/part vs /group vs /subject); the
	 * single /about page made the distinction — and its type queries — moot.)
	 */
	public static function refLinks( TOGoS_TS1010_PageUtil $pu, array $iris ) {
		$out = [];
		foreach( array_values(array_unique($iris)) as $uri ) {
			// Full stored value is the link target and label source; nothing elided.
			$out[] = ['label' => $pu->shortUri($uri), 'url' => $pu->aboutUrl($uri), 'pending' => null];
		}
		return $out;
	}

	/** seeAlso objects as links: http URLs direct, subject refs to their page. */
	public static function seeAlsoLinks( TOGoS_TS1010_PageUtil $pu, array $byPred ) {
		$out = [];
		$refs = [];
		foreach( $byPred[self::SEE_ALSO] ?? [] as $object ) {
			list($head, $tail) = TOGoS_TS1010_PageUtil::splitPipeline($object);
			if( self::isHttp($head) ) $out[] = ['label' => self::filename($head), 'url' => $head, 'pending' => $tail];
			elseif( $pu->isLiteral($object) || $pu->isBlank($object) ) $out[] = ['label' => self::literalText($object), 'url' => null, 'pending' => null, 'ref' => $object];
			else $refs[] = $object;
		}
		return array_merge($out, self::refLinks($pu, self::sortIris($refs)));
	}

	/**
	 * obsoletedBy edges both ways, as refLink pairs under 'by' (subjects
	 * that supersede $uri -- "Obsoleted by") and 'of' (subjects $uri
	 * supersedes -- "Obsoletes"). Chains are real (p2118->p2119->p2120),
	 * so a mid-chain part legitimately fills both rows.
	 */
	public static function obsoletedByLinks( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, $uri ) {
		$by = array_column($db->fetchAll(
			'SELECT DISTINCT object AS uri FROM statement WHERE predicate = ? AND subject = ?',
			[self::OBSOLETED_BY, $uri]), 'uri');
		$of = array_column($db->fetchAll(
			'SELECT DISTINCT subject AS uri FROM statement WHERE predicate = ? AND object = ?',
			[self::OBSOLETED_BY, $uri]), 'uri');
		return ['by' => self::refLinks($pu, self::sortIris($by)), 'of' => self::refLinks($pu, self::sortIris($of))];
	}

	/** Groups a subject belongs to (either membership direction), as refLinks. */
	public static function memberOfLinks( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, $uri ) {
		$rows = $db->fetchAll(
			'SELECT DISTINCT object AS uri FROM statement WHERE predicate = ? AND subject = ?'
			.' UNION SELECT DISTINCT subject AS uri FROM statement WHERE predicate = ? AND object = ?',
			[self::IS_MEMBER_OF, $uri, self::MEMBER, $uri]
		);
		return self::refLinks($pu, self::sortIris(array_column($rows, 'uri')));
	}

	/** First non-empty decoded literal among the given predicates, or null. */
	public static function firstText( array $byPred, array $predicates ) {
		foreach( $predicates as $p ) {
			if( empty($byPred[$p]) ) continue;
			$text = self::literalText($byPred[$p][0]);
			if( $text !== '' ) return $text;
		}
		return null;
	}

	/**
	 * Raw objects under the given predicates, skipping empty values and
	 * $exclude (a decoded-text comparison, e.g. skip text equal to the
	 * heading). Kept undecoded so the data: URI's embedded media type reaches
	 * TOGoS_TS1010_DescriptionFormatter::toHtmlRef().
	 */
	public static function texts( array $byPred, array $predicates, $exclude = null ) {
		$out = [];
		foreach( $predicates as $p ) {
			foreach( $byPred[$p] ?? [] as $object ) {
				$text = self::literalText($object);
				if( $text !== '' && $text !== $exclude ) $out[] = $object;
			}
		}
		return $out;
	}

	/** First raw object among the given predicates, or null. */
	public static function firstObject( array $byPred, array $predicates ) {
		foreach( $predicates as $p ) {
			if( !empty($byPred[$p]) ) return $byPred[$p][0];
		}
		return null;
	}

	/**
	 * Absolute http(s) URLs for the given predicates, as ['url','name','pending']
	 * pairs; url is the pipeline head (a navigable URI), pending its unrendered
	 * tail when one exists.
	 */
	public static function files( array $byPred, array $predicates ) {
		$out = [];
		foreach( $predicates as $p ) {
			foreach( $byPred[$p] ?? [] as $object ) {
				list($head, $tail) = TOGoS_TS1010_PageUtil::splitPipeline($object);
				if( self::isHttp($head) ) $out[] = [
					'url' => $head, 'name' => self::filename($head), 'pending' => $tail,
				];
			}
		}
		return $out;
	}

	/** First image URL among a set of predicates, for thumbnail listings. */
	public static function firstImage( array $byPred, array $predicates ) {
		$files = self::files($byPred, $predicates);
		return $files ? $files[0]['url'] : null;
	}

	/**
	 * Gallery cards ['uri','name','thumb'] for the subjects produced by
	 * $subjectSql (a SELECT whose column is aliased `subject`, bound with
	 * $subjectParams), e.g. all parts, or one set/category's members.
	 * Cards are ordered by Parts::sortKey.
	 */
	public static function partCards( TOGoS_TS1010_Database $db, $subjectSql, array $subjectParams ) {
		// Iterate the SUBJECT set (a part with no name/thumb still lists);
		// the values fetch is keyed lookup only.
		$uris = array_column($db->fetchAll($subjectSql, $subjectParams), 'subject');
		$bySubject = self::valuesBySubject(
			$db, $subjectSql, $subjectParams, [self::SUMMARY[0], self::IMAGES[0]]);
		$cards = [];
		foreach( $uris as $uri ) {
			$values = $bySubject[$uri] ?? [];
			$names = self::collect($values, self::SUMMARY);
			$images = self::collect($values, self::IMAGES);
			$cards[] = [
				'uri' => $uri,
				'name' => $names ? self::literalText($names[0]) : null,
				'thumb' => self::httpUrl($images[0] ?? null),
			];
		}
		self::sortRowsByUri($cards);
		return $cards;
	}

	/**
	 * Full-width list rows for the same subject set: every image, the whole
	 * description text, and all file/link objects -- for the row-per-part
	 * layout. Text values stay RAW IDB refs (the view decodes and formats
	 * them, so per-value data: type slots survive); file lists are pre-split
	 * ['url','name','pending'] heads via files().
	 * @return array[] ['uri','name'=>raw|null,'texts'=>raw[],'images'=>pair[],'files'=>pair[],'links'=>pair[]]
	 */
	public static function partRows( TOGoS_TS1010_Database $db, $subjectSql, array $subjectParams ) {
		$predicates = array_merge(self::SUMMARY, self::TEXT, self::IMAGES,
			self::DOWNLOADS, self::LINKS, [self::CONTENT_TYPE]);
		$uris = array_column($db->fetchAll($subjectSql, $subjectParams), 'subject');
		$bySubject = self::valuesBySubject($db, $subjectSql, $subjectParams, $predicates);
		$rows = [];
		foreach( $uris as $uri ) {
			$values = $bySubject[$uri] ?? [];
			$names = self::collect($values, self::SUMMARY);
			$rows[] = [
				'uri' => $uri,
				'name' => $names ? self::literalText($names[0]) : null,
				'texts' => self::collect($values, self::TEXT),
				'images' => self::files($values, self::IMAGES),
				'files' => self::files($values, self::DOWNLOADS),
				'links' => self::files($values, self::LINKS),
				'declaredType' => self::firstText($values, [self::CONTENT_TYPE]),
			];
		}
		self::sortRowsByUri($rows);
		return $rows;
	}

	/** Concatenate this subject's objects for the given predicate group. */
	private static function collect( array $valuesByPredicate, array $predicates ) {
		$out = [];
		foreach( $predicates as $p ) {
			foreach( $valuesByPredicate[$p] ?? [] as $object ) $out[] = $object;
		}
		return $out;
	}

	/**
	 * Shared fetch: one query for all requested predicates, grouped as
	 * subject => predicate => [objects...] preserving row order.
	 */
	private static function valuesBySubject( TOGoS_TS1010_Database $db, $subjectSql,
		array $subjectParams, array $predicates ) {
		$in = implode(',', array_fill(0, count($predicates), '?'));
		$st = $db->pdo()->prepare(
			'SELECT subject, predicate, object FROM statement'
			." WHERE predicate IN ($in) AND subject IN ($subjectSql)"
			.' ORDER BY subject, rowid');
		$st->execute(array_merge($predicates, $subjectParams));
		$out = [];
		foreach( $st as $row ) {
			$out[$row['subject']][$row['predicate']][] = $row['object'];
		}
		return $out;
	}

	private static function sortRowsByUri( array &$rows ) {
		usort($rows, function( $a, $b ) { return self::cmp($a['uri'], $b['uri']); });
	}

	/** Pipeline-head, if it is an absolute http(s) URL; else null. */
	private static function httpUrl( $idbRef ) {
		if( $idbRef === null ) return null;
		list($head,) = TOGoS_TS1010_PageUtil::splitPipeline($idbRef);
		return self::isHttp($head) ? $head : null;
	}

	/** Render an object cell: http -> direct file/link, data: -> text, else subject link. */
	public static function objectHtml( TOGoS_TS1010_PageUtil $pu, $object ) {
		list($head, $tail) = TOGoS_TS1010_PageUtil::splitPipeline($object);
		if( self::isHttp($head) ) {
			$label = self::filename($head);
			return '<a class="file" href="'.$pu->e($head).'" rel="noopener">'.$pu->e($label).'</a>'
				.($tail !== null ? ' '.$pu->pendingNote($tail) : '');
		}
		return $pu->refLink($object);
	}

	/** Decode a data: literal to text; see TOGoS_TS1010_PageUtil::literalText. */
	public static function literalText( $object ) {
		return TOGoS_TS1010_PageUtil::literalText($object);
	}

	public static function isHttp( $url ) {
		return strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0;
	}

	/** Last path segment (the file name) of a URL, falling back to the whole string. */
	public static function filename( $url ) {
		$path = parse_url($url, PHP_URL_PATH);
		$name = $path ? basename($path) : '';
		return $name !== '' ? $name : $url;
	}

	/** Sort key for part subjects like urn:oid:...265.<n>: numeric, else the raw URI. */
	public static function sortKey( $uri ) {
		if( preg_match('/(\d+)$/', $uri, $m) ) return [(int)$m[1], $uri];
		return [PHP_INT_MAX, $uri];
	}

	/** Sort URIs by sortKey (in place); returns them. */
	public static function sortIris( array $iris ) {
		usort($iris, [self::class, 'cmp']);
		return $iris;
	}

	/** Order URIs by sortKey. */
	private static function cmp( $a, $b ) {
		$ka = self::sortKey($a);
		$kb = self::sortKey($b);
		return $ka[0] === $kb[0] ? strcmp($ka[1], $kb[1]) : ($ka[0] < $kb[0] ? -1 : 1);
	}
}
