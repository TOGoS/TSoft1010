<?php

/**
 * A set of SearchWords considered together in one search. Dumb wrapper:
 * holds and exposes them; the AND-together semantics (one containment
 * pattern per word, intersected on subjects) belong to whoever builds
 * the queries from ->all().
 *
 * @see TOGoS_TS1010_Filter_SearchWord
 */
class TOGoS_TS1010_Filter_SearchWords
{
	/** @var TOGoS_TS1010_Filter_SearchWord[] */
	private $words;

	/** @param TOGoS_TS1010_Filter_SearchWord[] $words */
	public function __construct( array $words ) {
		foreach( $words as $w ) {
			if( !$w instanceof TOGoS_TS1010_Filter_SearchWord ) {
				throw new InvalidArgumentException(
					'SearchWords holds only SearchWord; got '.(is_object($w) ? get_class($w) : gettype($w))
					.' -- raw strings must not reach query builders'
				);
			}
		}
		$this->words = array_values($words);
	}

	/** @param string[] $texts convenience for callers holding plain words. */
	public static function fromStrings( array $texts ) {
		$words = array_map(function( $t ) { return new TOGoS_TS1010_Filter_SearchWord($t); }, $texts);
		return new self($words);
	}

	/** @return TOGoS_TS1010_Filter_SearchWord[] */
	public function all() { return $this->words; }

	/** @return string[] the literal texts, for display and text-snippet work. */
	public function getLiteralTexts() { return array_map(function( $w ) { return $w->getLiteralText(); }, $this->words); }

	/** The words joined for echoing back as a query. */
	public function toUserQueryText() { return implode(' ', $this->getLiteralTexts()); }

	public function isEmpty() { return !$this->words; }
}
