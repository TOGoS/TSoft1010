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
	public const WORK = 'tag:nuke24.net,2026-11:workshop:';
	public const RDF_TYPE = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
	public const RDFS_COMMENT = 'http://www.w3.org/2000/01/rdf-schema#comment';
	public const DC_DESCRIPTION = 'http://purl.org/dc/terms/description';
	public const DC_TITLE = 'http://purl.org/dc/terms/title';
	public const DC_ALTERNATIVE = 'http://purl.org/dc/terms/alternative';
	public const DC_CREATED = 'http://purl.org/dc/terms/created';
	public const SIOC_CONTENT = 'http://rdfs.org/sioc/ns#content';
	// Event-shaped records (S36 ONTOLOGY rounds 29/30): a decorated status
	// claim reifies into a sosa:Observation node carrying these facets.
	public const STATUS = self::GENERAL.'status';
	public const SOSA_SIMPLE_RESULT = 'http://www.w3.org/ns/sosa/hasSimpleResult';
	public const SOSA_RESULT_TIME = 'http://www.w3.org/ns/sosa/resultTime';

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

	/** Chain-walk depth cap; branches stop the walk (see obsoletedByLinks). */
	public const OBSOLETE_CHAIN_MAX = 10;

	/** Batch size for IN()-chunked statement fetches (Parts, Prints, Search). */
	public const IN_CHUNK = 400;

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
		// Project bases mint under tag:nuke24.net,2024:projbase:Projbase
		// since S36 retired the general: alias.
		'tag:nuke24.net,2024:projbase:Projbase' => 'Project',
		self::TOGETL.'SourceFile' => 'Source File',
		self::GENERAL.'Format' => 'Format',
		self::GENERAL.'Standard' => 'Standard',
		'http://www.w3.org/1999/02/22-rdf-syntax-ns#Property' => 'Property',
		'http://www.w3.org/2000/01/rdf-schema#Class' => 'Class',
		'http://www.w3.org/2000/01/rdf-schema#Datatype' => 'Datatype',
		// Event-shaped record families (round 29 skeleton).
		'http://www.w3.org/ns/sosa/Observation' => 'Observation',
		'http://www.w3.org/ns/sosa/Actuation' => 'Actuation',
		'http://www.w3.org/ns/prov#Activity' => 'Activity',
	];

	// Predicate groups used to build the "nice" part view.
	public const NAMES = [ self::GENERAL.'name', self::GENERAL.'title' ];
	public const SUMMARY = [ self::GENERAL.'shortDescription' ];
	/**
	 * Identity predicates, best label first: explicit names, then dcterms
	 * titles/alternatives, then the summary one-liner. "What is this thing
	 * called?" -- shared by the entity heading and search's exact-match
	 * promotion so both resolve names identically. A method, not a const,
	 * because PHP const expressions cannot call array_merge.
	 * @return string[]
	 */
	public static function getIdentityPredicates() {
		return array_merge(
			self::NAMES, [self::DC_TITLE, self::DC_ALTERNATIVE], self::SUMMARY);
	}
	// Prose predicates, in display order: the entry's own body text
	// (sioc:content, entry-shaped things only), then a description of the
	// thing (dcterms:description), then rdfs:comment -- now reserved for
	// notes about the RDF node itself, and rendered as the quiet tail.
	public const TEXT = [ self::SIOC_CONTENT, self::DC_DESCRIPTION, self::RDFS_COMMENT ];
	/** TEXT predicates => the tiny inline kind labels the prose views show. */
	public const PROSE_KINDS = [
		self::SIOC_CONTENT => 'content',
		self::DC_DESCRIPTION => 'description',
		self::RDFS_COMMENT => 'note',
	];
	public const IMAGES = [ self::PARTS.'openscadRendering', self::GENERAL.'image', self::GENERAL.'photo', 'http://xmlns.com/foaf/0.1/depiction' ];
	/** Section-heading groups for the IMAGES predicates: an openscad
	 *  render is not a photograph, and a stained-glass "Photo" hanging
	 *  under "Renderings" is a category error (architect request). */
	public const IMAGE_GROUP_LABELS = [
		self::PARTS.'openscadRendering' => 'Renderings',
		self::GENERAL.'photo' => 'Photos',
		self::GENERAL.'image' => 'Pictures',
		'http://xmlns.com/foaf/0.1/depiction' => 'Pictures',
	];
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
				// Last segment by any of the URI delimiters: sosa-style paths
				// (…/sosa/Observation) have no trailing '#' or ':'.
				$cut = max(strrpos($typeUri, ':'), strrpos($typeUri, '#'), strrpos($typeUri, '/'));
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
			$out[] = ['label' => $pu->shortRef($uri), 'url' => $pu->aboutUrl($uri), 'pending' => null];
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
	 * obsoletedBy edges both ways, CHAINED: 'by' lists successors of $uri
	 * and 'of' lists predecessors (each entry's 'chain' extends linearly
	 * via the same predicate, rendered oldest->newest with arrows; chains
	 * are real, e.g. p2118->p2119->p2120). A node with multiple next/prev
	 * entries is a branch -- the walk stops there rather than flattening
	 * a tree into a misleading line. Visited-seed guards cycles; depth is
	 * capped. Entries keep plain ['label','url'] fields too, so renderers
	 * without chain support still show the direct link.
	 */
	public static function obsoletedByLinks( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, $uri ) {
		$next = [];	// subject => objects (successors)
		$prev = [];	// object => subjects (predecessors)
		foreach( $db->fetchAll('SELECT subject, object FROM statement WHERE predicate = ?',
			[self::OBSOLETED_BY]) as $edge ) {
			$next[$edge['subject']][] = $edge['object'];
			$prev[$edge['object']][] = $edge['subject'];
		}
		$walk = function( $start, array $map, array $seen ) {
			$chain = [$start];
			$seen[$start] = true;
			while( count($chain) < self::OBSOLETE_CHAIN_MAX ) {
				$last = $chain[count($chain) - 1];
				if( !isset($map[$last]) ) break;
				$cands = array_values(array_filter($map[$last],
					function( $n ) use( $seen ) { return !isset($seen[$n]); }));
				if( count($cands) !== 1 ) break;	// branch: stop at the ambiguous hop
				$chain[] = $cands[0];
				$seen[$cands[0]] = true;
			}
			return $chain;
		};
		// NB: refLinks preserves order (unique+values only), so sorting the
		// uri lists HERE keeps $byUris/$ofUris index-aligned with links and
		// keeps chains in chronological (walk) order.
		$linkify = function( $uris ) use( $pu ) {
			return self::refLinks($pu, $uris);
		};
		$out = ['by' => [], 'of' => []];
		$byUris = self::sortIris(array_values(array_unique($next[$uri] ?? [])));
		foreach( $linkify($byUris) as $i => $link ) {
			$link['chain'] = $linkify($walk($byUris[$i], $next, [$uri => true]));
			$out['by'][] = $link;
		}
		$ofUris = self::sortIris(array_values(array_unique($prev[$uri] ?? [])));
		foreach( $linkify($ofUris) as $i => $link ) {
			$link['chain'] = $linkify(array_reverse($walk($ofUris[$i], $prev, [$uri => true])));
			$out['of'][] = $link;
		}
		return $out;
	}

	/** Set-keyed subjects that any obsoletedBy edge marks as superseded. */
	public static function obsoletedSubjects( TOGoS_TS1010_Database $db ) {
		$out = [];
		foreach( $db->fetchAll('SELECT DISTINCT subject FROM statement WHERE predicate = ?',
			[self::OBSOLETED_BY]) as $row ) $out[$row['subject']] = true;
		return $out;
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

	/**
	 * The TEXT predicates' prose as display blocks, TEXT order: each value
	 * tagged with its kind label (see PROSE_KINDS) and predicate, so the
	 * views can mark provenance without guessing. Empty literals drop out;
	 * refs stay RAW so embedded media-type slots reach toHtmlRef().
	 * @return array[] ['ref'=>raw string,'kind'=>string,'pred'=>string]
	 */
	public static function proseBlocks( array $byPred ) {
		$out = [];
		foreach( self::TEXT as $predicate ) {
			foreach( ($byPred[$predicate] ?? []) as $object ) {
				if( self::literalText($object) === '' ) continue;
				$out[] = ['ref'=>$object, 'kind'=>self::PROSE_KINDS[$predicate], 'pred'=>$predicate];
			}
		}
		return $out;
	}

	/**
	 * Status history for the nice views: general:status objects, direct or
	 * reified (round 30). Undecorated claims are the state-now and lead;
	 * observation refs resolve to their hasSimpleResult + resultTime and
	 * carry the node URI (the view links it; the node holds any comment
	 * facets). Ordering: undated direct claim, then dated observations
	 * newest-first (quarters normalize to end-month so mixed precisions
	 * interleave), then undated refs. Subjects with no claims at all but
	 * a dcterms:created get a single 'created' stand-in claim.
	 * @return array[] ['value'=>string,'time'=>string|null,'observation'=>string|null]
	 */
	/** An IDB ref carrying inline text (vs one pointing at a node). */
	public static function isLiteral( $object ) {
		return strpos($object, 'data:') === 0;
	}

	public static function statusClaims( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, array $byPred ) {
		$objects = $byPred[self::STATUS] ?? [];
		return self::statusClaimsOrCreated(
			self::statusClaimsFrom($pu, $objects, self::statusFacets($db, $objects)),
			self::createdText($byPred[self::DC_CREATED] ?? null));
	}

	/** Decoded dcterms:created of a byPred slice, or null. */
	private static function createdText( ?array $objects ) {
		if( !$objects ) return null;
		$text = self::literalText($objects[0]);
		return $text !== '' ? $text : null;
	}

	/**
	 * The ONE stand-in rule (owner ruling 2026-12-22): dcterms:created is
	 * the first status change -- it appears as a 'created' claim only
	 * when nothing real exists, so hosts never show it beside real
	 * statuses and never show a bare em-dash for a dated-but-untouched
	 * subject. Every chip producer (entity page, subtask table,
	 * /projects rows) routes through here.
	 */
	private static function statusClaimsOrCreated( array $claims, $createdText ) {
		if( $claims || $createdText === null ) return $claims;
		return [['value'=>'created', 'time'=>$createdText, 'observation'=>null]];
	}

	/**
	 * Claims from raw status objects (literals and observation refs) plus
	 * a pre-fetched facet map -- the shared builder behind statusClaims()
	 * and projectsOverview(), so the batched page never re-queries facets.
	 */
	private static function statusClaimsFrom( TOGoS_TS1010_PageUtil $pu, array $objects, array $facets ) {
		$claims = [];
		foreach( $objects as $object ) {
			if( self::isLiteral($object) ) {
				$text = self::literalText($object);
				if( $text !== '' ) $claims[] = ['value'=>$text, 'time'=>null, 'observation'=>null];
				continue;
			}
			$value = self::literalText($facets[$object][self::SOSA_SIMPLE_RESULT] ?? '');
			$claims[] = [
				'value' => $value !== '' ? $value : $pu->shortRef($object),
				'time' => isset($facets[$object][self::SOSA_RESULT_TIME])
					? self::literalText($facets[$object][self::SOSA_RESULT_TIME]) : null,
				'observation' => $object,
			];
		}
		return self::sortStatusClaims($claims);
	}

	/**
	 * The one status-claims ordering: undated direct claims (the state-now)
	 * lead, dated observations follow newest-first (quarters normalize to
	 * end-month so mixed precisions interleave), undated refs trail; ties
	 * keep stored order. Shared by statusClaims() and projectsOverview().
	 */
	public static function sortStatusClaims( array $claims ) {
		$decorated = [];
		foreach( $claims as $seq => $claim ) {
			if( $claim['observation'] === null ) $rank = 0;	// state-now claim
			elseif( $claim['time'] === null ) $rank = 2;		// time merely unknown
			else $rank = 1;									// dated observation
			$decorated[] = [$rank, $rank === 1 ? self::statusSortTime($claim['time']) : '', $seq, $claim];
		}
		usort($decorated, function( $a, $b ) {
			if( $a[0] !== $b[0] ) return $a[0] - $b[0];
			if( $a[1] !== $b[1] ) return strcmp($b[1], $a[1]);	// newest first
			return $a[2] - $b[2];								// stored order within ties
		});
		return array_column($decorated, 3);
	}

	/**
	 * Sortable ISO-basic form of a status time; a bare quarter becomes
	 * its end-month so '2023Q4' lands between '2023-11' and '2024-01'.
	 */
	private static function statusSortTime( $time ) {
		if( preg_match('/^(\d{4})Q([1-4])$/', $time, $m) )
			return $m[1].'-'.str_pad((string)((int)$m[2] * 3), 2, '0', STR_PAD_LEFT);
		return $time;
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
	 * Heading for the inline-image section, from the predicates that
	 * actually contributed http values, oxfordized with '&': a lone group
	 * names itself, pairs read "Renderings & Photos", but a generic group
	 * sharing the heading demotes to "Other Pictures" (renderings ARE
	 * pictures). Past three groups the surplus rides on that tail.
	 */
	public static function imagesHeading( array $byPred ) {
		$labels = [];
		// IMAGE_GROUP_LABELS order, not IMAGES order: the heading lists
		// specific groups before generic ones regardless of predicate order.
		// files() decides "contributed a picture" (http head after pipeline
		// splitting), the same rule the gallery renders -- one source.
		foreach( self::IMAGE_GROUP_LABELS as $predicate => $label ) {
			if( in_array($label, $labels, true) ) continue;
			if( self::files($byPred, [$predicate]) ) $labels[] = $label;
		}
		if( !$labels ) return 'Pictures';
		$surplus = count($labels) > 3;
		if( $surplus ) $labels = array_slice($labels, 0, 3);
		if( count($labels) > 1 ) {
			// "Renderings & Pictures" reads as though renderings are not
			// pictures; only standing alone does the generic group earn
			// the bare label.
			$labels = array_map(function( $label ) {
				return $label === 'Pictures' ? 'Other Pictures' : $label;
			}, $labels);
		}
		if( $surplus && !in_array('Other Pictures', $labels, true) ) $labels[] = 'Other Pictures';
		return TOGoS_TS1010_PageUtil::oxfordize('&', $labels);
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
		$obsolete = self::obsoletedSubjects($db);
		$cards = [];
		foreach( $uris as $uri ) {
			$values = $bySubject[$uri] ?? [];
			$names = self::collect($values, self::SUMMARY);
			$images = self::collect($values, self::IMAGES);
			$cards[] = [
				'uri' => $uri,
				'name' => $names ? self::literalText($names[0]) : null,
				'thumb' => self::httpUrl($images[0] ?? null),
				'obsoleted' => isset($obsolete[$uri]),
			];
		}
		self::sortRowsByUri($cards);
		return $cards;
	}

	/**
	 * Full-width list rows for the same subject set: every image, the whole
	 * description text, and all file/link objects -- for the row-per-part
	 * layout. Text values are proseBlocks() triples (raw refs plus kind and
	 * predicate; the view decodes and formats them, so per-value data:
	 * type slots survive); file lists are pre-split ['url','name','pending']
	 * heads via files().
	 * @return array[] ['uri','name'=>raw|null,'texts'=>proseBlock[],'images'=>pair[],'files'=>pair[],'links'=>pair[]]
	 */
	public static function partRows( TOGoS_TS1010_Database $db, $subjectSql, array $subjectParams ) {
		$predicates = array_merge(self::SUMMARY, self::TEXT, self::IMAGES,
			self::DOWNLOADS, self::LINKS, [self::CONTENT_TYPE]);
		$uris = array_column($db->fetchAll($subjectSql, $subjectParams), 'subject');
		$bySubject = self::valuesBySubject($db, $subjectSql, $subjectParams, $predicates);
		$obsolete = self::obsoletedSubjects($db);
		$rows = [];
		foreach( $uris as $uri ) {
			$values = $bySubject[$uri] ?? [];
			$names = self::collect($values, self::SUMMARY);
			$rows[] = [
				'uri' => $uri,
				'name' => $names ? self::literalText($names[0]) : null,
				'texts' => self::proseBlocks($values),
				'images' => self::files($values, self::IMAGES),
				'files' => self::files($values, self::DOWNLOADS),
				'links' => self::files($values, self::LINKS),
				'declaredType' => self::firstText($values, [self::CONTENT_TYPE]),
				'obsoleted' => isset($obsolete[$uri]),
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
	public const SUBTASK_OF = self::WORK.'subtaskOf';
	public const TYPE_PROJECT = self::WORK.'Project';
	public const TYPE_TASK = self::WORK.'Task';
	/** Current-status values (case-insensitive) that CLOSE a project/task
	 *  for overview ordering. 'tabled' is deliberately NOT here: parked
	 *  work still wants to surface ahead of finished work. */
	public const CLOSED_STATUSES = ['done', 'complete', 'finished', 'cancelled', 'abandoned'];
	/**
	 * Status value -> chip color class (base.css .status-*; owner palette
	 * 2026-12-22): done lime, in-progress orange, todo light red;
	 * 'tabled' and everything unrecognised stay plain (default chip ink).
	 */
	public const STATUS_CHIP_CLASSES = [
		'done' => 'status-done',
		'complete' => 'status-done',
		'finished' => 'status-done',
		'in-progress' => 'status-progress',
		'todo' => 'status-todo',
		'to-do' => 'status-todo',
	];

	/** Chip color class for a status value ('' = plain). */
	public static function statusChipClass( $value ) {
		return self::STATUS_CHIP_CLASSES[self::normalizeStatusValue($value)] ?? '';
	}

	/** Whether a status value ends the work for overview ordering. */
	public static function isClosedStatus( $value ) {
		return in_array(self::normalizeStatusValue($value), self::CLOSED_STATUSES, true);
	}

	/** Canonical lookup key for status vocab: lowercased, trimmed. */
	private static function normalizeStatusValue( $value ) {
		return strtolower(trim((string)$value));
	}

	/**
	 * Compact overview for the /projects page: every workshop:Project (and
	 * any Task without an in-page parent -- none today, but an orphan
	 * shouldn't go invisible), with subtaskOf descendants flattened under
	 * their root ancestor. Statuses are read in a handful of batched
	 * chunk queries -- no per-row lookups -- and share sortStatusClaims()
	 * with the entity pages. Root order: open before closed, then most
	 * recent status change, then uri; children sort likewise.
	 * @return array[] ['uri','display'=>string,'title'=>string|null,
	 *   'status'=>array|null,'recency'=>string|null,'closed'=>bool,
	 *   'children'=>row[] (all descendants, flattened one level)]
	 */
	public static function projectsOverview( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db ) {
		$subjects = [];
		foreach( [self::TYPE_PROJECT, self::TYPE_TASK] as $type ) {
			$rows = $db->fetchAll(
				'SELECT subject FROM statement WHERE predicate = ? AND object = ?',
				[self::RDF_TYPE, $type]);
			foreach( $rows as $r ) $subjects[$r['subject']] = true;
		}
		$subjects = array_keys($subjects);
		if( !$subjects ) return [];

		$parent = [];
		foreach( $db->fetchAll('SELECT subject, object FROM statement WHERE predicate = ?',
				[self::SUBTASK_OF]) as $r ) $parent[$r['subject']] = $r['object'];

		$identity = self::getIdentityPredicates();
		$statusObjs = $types = $labelled = $created = [];
		foreach( array_chunk($subjects, self::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			$pin = implode(',', array_fill(0, count($identity) + 3, '?'));
			$rows = $db->fetchAll(
				"SELECT subject, predicate, object FROM statement"
				." WHERE subject IN ($in) AND predicate IN ($pin)"
				.' ORDER BY subject, rowid',	// stable pick for duplicate created/title statements
				array_merge($chunk, array_merge($identity, [self::RDF_TYPE, self::STATUS, self::DC_CREATED])));
			foreach( $rows as $r ) {
				if( $r['predicate'] === self::STATUS ) $statusObjs[$r['subject']][] = $r['object'];
				elseif( $r['predicate'] === self::RDF_TYPE ) $types[$r['subject']][] = $r['object'];
				elseif( $r['predicate'] === self::DC_CREATED ) $created[$r['subject']][] = $r['object'];
				else $labelled[$r['subject']][$r['predicate']][] = $r['object'];
			}
		}

		$facets = self::statusFacets($db, array_merge([], ...array_values($statusObjs)));

		$rowFor = function( $uri ) use ( $pu, $identity, $labelled, $types, $statusObjs, $created, $facets ) {
			$createdText = self::createdText($created[$uri] ?? null);
			// Same stand-in rule as the entity page and subtask table --
			// one chip source everywhere: created only with no real claims.
			$claims = self::statusClaimsOrCreated(
				self::statusClaimsFrom($pu, $statusObjs[$uri] ?? [], $facets), $createdText);
			// Recency = most recent status change, but dcterms:created counts
			// too: a project that has never status-changed still ages, and
			// freshly-made plans should not sink below stale dated ones (even
			// when real claims hide the creation date from the chip row).
			$time = null;
			foreach( $claims as $c ) {
				if( $c['time'] === null ) continue;
				$s = self::statusSortTime($c['time']);
				if( $time === null || $s > $time ) $time = $s;
			}
			if( $createdText !== null ) {
				$cs = self::statusSortTime($createdText);
				if( $time === null || $cs > $time ) $time = $cs;
			}
			$current = $claims ? $claims[0] : null;
			return [
				'uri' => $uri,
				'display' => $pu->displayRef($uri, $types[$uri] ?? []),
				'title' => self::firstText($labelled[$uri] ?? [], $identity),
				'status' => $current,
				// 'recency' distinguishes from a claim's own 'time'.
				'recency' => $time,
				'closed' => $current !== null && self::isClosedStatus($current['value']),
				'children' => [],
			];
		};

		$byUri = [];
		foreach( $subjects as $uri ) $byUri[$uri] = $rowFor($uri);
		// Group every descendant under its ROOT ancestor, so a->b->c
		// chains still put c on the page (the view renders two levels;
		// a mid-chain b must not swallow c). The walk is cycle-guarded,
		// so corrupt subtaskOf loops resolve to rooted members rather
		// than vanishing or spinning; a parent outside this page simply
		// means the subject IS a root (orphans shouldn't hide).
		$inPage = array_flip($subjects);
		$rootOf = function( $uri ) use ( $parent, $inPage ) {
			$seen = [];
			while( isset($parent[$uri]) && isset($inPage[$parent[$uri]]) && !isset($seen[$uri]) ) {
				$seen[$uri] = true;
				$uri = $parent[$uri];
			}
			return $uri;
		};
		$roots = [];
		$kidUris = [];
		foreach( $subjects as $uri ) {
			$r = $rootOf($uri);
			if( $r === $uri ) $roots[] = $uri;
			else $kidUris[$r][] = $uri;
		}
		$key = function( $uri ) use ( $byUri ) {
			return [$byUri[$uri]['closed'] ? 1 : 0, $byUri[$uri]['recency'] ?? '', $uri];
		};
		$cmp = function( $a, $b ) use ( $key ) {
			$ka = $key($a); $kb = $key($b);
			if( $ka[0] !== $kb[0] ) return $ka[0] - $kb[0];	// open first
			if( $ka[1] !== $kb[1] ) return strcmp($kb[1], $ka[1]);	// recent change first
			return strcmp($ka[2], $kb[2]);
		};
		usort($roots, $cmp);
		$out = [];
		foreach( $roots as $uri ) {
			$kidList = $kidUris[$uri] ?? [];
			usort($kidList, $cmp);
			$row = $byUri[$uri];
			foreach( $kidList as $k ) {
				$kid = $byUri[$k];
				$kid['children'] = [];	// one nesting level by design
				$row['children'][] = $kid;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Observation-node result/time facets keyed by node URI. Accepts raw
	 * general:status objects (literals included) and extracts the unique
	 * refs itself, so literal-vs-ref filtering lives in exactly two
	 * places: here (what to fetch) and statusClaimsFrom (how to render).
	 * @param string[] $objects
	 */
	private static function statusFacets( TOGoS_TS1010_Database $db, array $objects ) {
		$refs = [];
		foreach( $objects as $object )
			if( !self::isLiteral($object) ) $refs[] = $object;
		$facets = [];
		foreach( array_chunk(array_unique($refs), self::IN_CHUNK) as $chunk ) {
			$in = implode(',', array_fill(0, count($chunk), '?'));
			$rows = $db->fetchAll(
				'SELECT subject, predicate, object FROM statement'
				." WHERE subject IN ($in) AND predicate IN (?, ?)",
				array_merge($chunk, [self::SOSA_SIMPLE_RESULT, self::SOSA_RESULT_TIME])
			);
			foreach( $rows as $row ) $facets[$row['subject']][$row['predicate']] = $row['object'];
		}
		return $facets;
	}

	/**
	 * Direct sub-tasks / sub-projects: subjects whose workshop:subtaskOf
	 * points at $parentUri. Selected by RELATIONSHIP, not type, so when
	 * sub-projects get their own rdf:type they appear without a code
	 * change (the display ref will then read WSPROJECT-/WSTASK- via the
	 * same header logic). Each row carries the nice display ref, the
	 * identity title, and the current status (statusClaims()[0], so the
	 * created stand-in applies to subtasks too).
	 * @return array[] ['uri','display'=>string,'title'=>string|null,
	 *   'status'=>array|null]
	 */
	public static function subtaskRows( TOGoS_TS1010_PageUtil $pu, TOGoS_TS1010_Database $db, $parentUri ) {
		$subjectSql = 'SELECT DISTINCT subject FROM statement WHERE predicate = ? AND object = ?';
		$subjectParams = [self::SUBTASK_OF, $parentUri];
		$uris = array_column($db->fetchAll($subjectSql, $subjectParams), 'subject');
		if( !$uris ) return [];
		$identity = self::getIdentityPredicates();
		// One batched fetch of the children's naming + typing + status
		// predicates; statusClaims then reads the refs it needs from here
		// and only queries facets for observation-valued statuses.
		// DC_CREATED rides along because statusClaims' created stand-in
		// reads it from the byPred slice (subtasks must get the same
		// 'created' chip as parents, not an em-dash).
		$values = self::valuesBySubject($db, $subjectSql, $subjectParams,
			array_merge($identity, [self::RDF_TYPE, self::STATUS, self::DC_CREATED]));
		$rows = [];
		foreach( $uris as $uri ) {
			$byPred = $values[$uri] ?? [];
			$claims = self::statusClaims($pu, $db, $byPred);
			$rows[] = [
				'uri' => $uri,
				'display' => $pu->displayRef($uri, $byPred[self::RDF_TYPE] ?? []),
				'title' => self::firstText($byPred, $identity),
				'status' => $claims ? $claims[0] : null,
			];
		}
		self::sortRowsByUri($rows);
		return $rows;
	}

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
