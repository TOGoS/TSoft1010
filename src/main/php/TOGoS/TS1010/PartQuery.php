<?php

/**
 * Interprets query-string parameters for the part list into a filter plus
 * presentation options -- the grammar layer over TOGoS_TS1010_PartFilter.
 *
 * Parameter-name conventions (provisional; the shape is the contract):
 *   type=...                     real predicate shorthand (rdf:type)
 *   q=...                        search words; alias of the derived-value
 *   $anyText:containsWords=...   spelling ('$' marks "not a normal field
 *                                name", ':' a filter op), kept for old URLs
 *   $format.layout=grid|list     PRESENTATION modifier; '$' + '.' for
 *                                pseudo-property path
 *
 * Non-'$' parameters without ':'/'.' (uri, basePath, ...) belong to other
 * layers and pass through ignored. Anything that LOOKS like grammar (contains
 * ':' or '.', or starts with '$') but isn't known is a 400 -- a typo'd filter
 * silently returning the unfiltered list is the failure mode we refuse, and
 * per the architect: implicitly-defined behavior changing IS breaking, so we
 * reject instead of guessing. Repeated parameters (pairsToParams folds them
 * to arrays) also 400: multi-value OR semantics may exist someday, but
 * silently picking one value is not "defined enough" to allow today.
 */
class TOGoS_TS1010_PartQuery
{
	public const LAYOUTS = ['grid', 'list'];

	private $filter;
	private $layout = 'grid';

	/** @throws TOGoS_TS1010_BadRequestException on malformed input. */
	public static function fromParams( array $params ) {
		$q = new self();
		$typeTerm = $q->scalar($params, 'type');
		$words = $q->scalar($params, '$anyText:containsWords');
		// 'q' is the generic search-word param (the /search page's name); the
		// derived-value key stays accepted as the legacy spelling of itself.
		$qWords = $q->scalar($params, 'q');
		if( $qWords !== null && $words !== null
			// compare PARSED words, so whitespace/case trivia of the two
			// spellings cannot disagree when their queries cannot.
			&& TOGoS_TS1010_PartFilter::of(null, $qWords)->words()->getLiteralTexts()
				!== TOGoS_TS1010_PartFilter::of(null, $words)->words()->getLiteralTexts() ) {
			throw new TOGoS_TS1010_BadRequestException(
				"q and \$anyText:containsWords disagree; send one or the other");
		}
		if( $qWords !== null ) $words = $qWords;
		$layout = $q->scalar($params, '$format.layout');

		foreach( $params as $key => $unused ) {
			$known = in_array($key, ['type', 'q', '$anyText:containsWords', '$format.layout'], true);
			if( $known ) continue;
			if( $key[0] === '$' || strpos($key, ':') !== false || strpos($key, '.') !== false ) {
				throw new TOGoS_TS1010_BadRequestException(
					"Unknown filter/presentation parameter '{$key}'; supported: type, ".
					'q (or its alias $anyText:containsWords), $format.layout ('.implode('|', self::LAYOUTS).')');
			}
			// other bare params are none of this layer's business
		}

		$q->filter = TOGoS_TS1010_PartFilter::of($typeTerm, $words);
		if( $layout !== null && trim($layout) !== '' ) {
			if( !in_array($layout, self::LAYOUTS, true) ) {
				throw new TOGoS_TS1010_BadRequestException(
					"Unknown \$format.layout '{$layout}'; expected one of: ".implode(', ', self::LAYOUTS));
			}
			$q->layout = $layout;
		}
		return $q;
	}

	/** @return TOGoS_TS1010_PartFilter */
	public function filter() { return $this->filter; }

	/** @return string 'grid'|'list' */
	public function layout() { return $this->layout; }

	/**
	 * Fetch one param's value as a plain string, or null when absent/blank.
	 * @throws TOGoS_TS1010_BadRequestException when repeated (array).
	 */
	private function scalar( array $params, $key ) {
		if( !array_key_exists($key, $params) ) return null;
		$value = $params[$key];
		if( is_array($value) ) {
			throw new TOGoS_TS1010_BadRequestException(
				"Parameter '{$key}' repeated; multiple values not supported yet");
		}
		if( !is_string($value) ) {
			throw new TOGoS_TS1010_BadRequestException("Parameter '{$key}' must be a string");
		}
		return trim($value) === '' ? null : $value;
	}
}
