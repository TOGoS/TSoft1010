<?php

/**
 * One unit of USER text to be matched literally in a LIKE pattern.
 * A dumb wrapper: it stores, it does not escape, lowercase, split, or
 * know about SQL. The lowercasing (to meet togetltext()'s lowercasing)
 * happens upstream where the query string is parsed.
 *
 * @see TOGoS_TS1010_Filter_LikePattern the only type that encodes
 */
class TOGoS_TS1010_Filter_SearchWord
{
	private $literalText;

	/** @param string $literalText non-empty user text, no SQL meaning. */
	public function __construct( $literalText ) {
		if( !is_string($literalText) || $literalText === '' ) {
			throw new InvalidArgumentException('SearchWord needs a non-empty literal');
		}
		$this->literalText = $literalText;
	}

	public function getLiteralText() { return $this->literalText; }
}
