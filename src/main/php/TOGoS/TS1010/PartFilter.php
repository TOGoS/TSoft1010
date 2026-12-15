<?php

/**
 * Data-level constraints for part listings: which rdf:type, which derived
 * text words. Pure WHERE-clause concerns -- query-string GRAMMAR (key names,
 * `$` markers, presentation options) is TOGoS_TS1010_PartQuery's job, and
 * the split means new page-level knobs never touch constraint logic.
 *
 * Word matching runs through the togetltext() SQL function (see
 * TOGoS_TS1010_Database::registerSearchFunction), so searches hit the
 * human-readable decoding of each literal -- case, percent-encoding, type
 * slots, and pipeline tails all handled by the ONE decoder, PageUtil.
 *
 * @see TOGoS_TS1010_PartQuery
 */
class TOGoS_TS1010_PartFilter
{
	/** rdf:type term aliases (short namespace -> expansion). */
	private static $aliases = [
		'3dparts:' => TOGoS_TS1010_Parts::PARTS,
		'general:' => TOGoS_TS1010_Parts::GENERAL,
		'togetl:' => TOGoS_TS1010_Parts::TOGETL,
		'rdf:' => 'http://www.w3.org/1999-02-22-rdf-syntax-ns#',
		'rdfs:' => 'http://www.w3.org/2000/01/rdf-schema#',
	];

	/** @var string|null raw type term as submitted */
	private $typeTerm;
	/** @var string|null eagerly-expanded type URI */
	private $typeUri;
	/** @var TOGoS_TS1010_Filter_SearchWords lowercased, typed words */
	private $words;

	/**
	 * @param string|null $typeTerm alias or absolute URI term.
	 * @param string|null $wordsRaw whitespace-separated search words.
	 * @throws TOGoS_TS1010_BadRequestException on unresolvable terms.
	 */
	public static function of( $typeTerm = null, $wordsRaw = null ) {
		$f = new self();
		$f->words = new TOGoS_TS1010_Filter_SearchWords([]);
		if( $typeTerm !== null && trim($typeTerm) !== '' ) {
			$f->typeTerm = trim($typeTerm);
			$f->typeUri = self::expandTypeTerm($f->typeTerm);
		}
		if( $wordsRaw !== null && trim($wordsRaw) !== '' ) {
			$words = preg_split('/\s+/', trim($wordsRaw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
			// togetltext() matches lowercase, so lowercasing happens HERE --
			// once, at the string-to-SearchWord boundary.
			$f->words = TOGoS_TS1010_Filter_SearchWords::fromStrings(array_map('strtolower', $words));
		}
		return $f;
	}

	/** @return bool whether any constraint deviates the list from "all parts". */
	public function isFiltered() {
		return !$this->words->isEmpty() || $this->typeTerm !== null;
	}

	/** @return TOGoS_TS1010_Filter_SearchWords the active words (lowercased). */
	public function words() { return $this->words; }

	/** @return string|null the raw type term as submitted, for form refill. */
	public function typeTerm() { return $this->typeTerm; }

	/** The rdf:type URI constraining subjects (default: all 3D parts). */
	public function typeUri() {
		return $this->typeUri ?? TOGoS_TS1010_Parts::TYPE_PART;
	}

	private static function expandTypeTerm( $term ) {
		foreach( self::$aliases as $alias => $ns ) {
			if( strpos($term, $alias) === 0 ) return $ns.substr($term, strlen($alias));
		}
		if( preg_match('#^(https?://|urn:|tag:)#', $term) ) return $term;
		throw new TOGoS_TS1010_BadRequestException(
			"Type '{$term}' is not a URI or alias (".implode(', ', array_keys(self::$aliases)).')');
	}

	/**
	 * @return array{0:string,1:string[]} a SELECT subject ... fragment
	 *   combining all constraints with AND (via IN-intersection).
	 */
	public function subjectsSql() {
		// DISTINCT on the outer query: without it, each matching statement
		// row re-yields its subject, duplicating cards per predicate count.
		$sql = 'SELECT DISTINCT subject FROM statement WHERE subject IN ('
			.'SELECT DISTINCT subject FROM statement WHERE predicate = ? AND object = ?)';
		$params = [TOGoS_TS1010_Parts::RDF_TYPE, $this->typeUri()];
		foreach( $this->words->all() as $word ) {
			list($clause, $like) = TOGoS_TS1010_Filter_LikePattern::containing($word)
				->sqlClause('togetltext(object)');
			$sql .= ' AND subject IN ('
				.'SELECT DISTINCT subject FROM statement WHERE '.$clause.')';
			$params[] = $like;
		}
		return [$sql, $params];
	}

	/**
	 * Word constraints applied to a CALLER-provided subject base, skipping
	 * the type condition -- for parallel result sections (set/category chips
	 * alongside a part search) that don't share the part type filter.
	 * @return array{0:string,1:string[]}
	 */
	public function wordsOnlySql( $baseSql, array $baseParams ) {
		$sql = 'SELECT DISTINCT subject FROM statement WHERE subject IN ('.$baseSql.')';
		$params = $baseParams;
		foreach( $this->words->all() as $word ) {
			list($clause, $like) = TOGoS_TS1010_Filter_LikePattern::containing($word)
				->sqlClause('togetltext(object)');
			$sql .= ' AND subject IN ('
				.'SELECT DISTINCT subject FROM statement WHERE '.$clause.')';
			$params[] = $like;
		}
		return [$sql, $params];
	}

	/** Human summary for the page header, echoing the effective query. */
	public function describe() {
		$bits = [];
		if( $this->typeTerm !== null ) $bits[] = 'type='.$this->typeTerm;
		if( !$this->words->isEmpty() ) $bits[] = 'q='.$this->words->toUserQueryText();
		return implode(' & ', $bits);
	}
}
