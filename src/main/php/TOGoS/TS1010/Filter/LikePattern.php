<?php

/**
 * A LIKE pattern as STRUCTURE: an ordered list of components, each either
 * a deliberate Wildcard or a literal SearchWord. THE ONLY TYPE THAT
 * ENCODES -- encode() turns components into the pattern string, and
 * sqlClause() emits the clause and its parameter as one unit so the
 * ESCAPE declaration and the escaping that must agree with it can never
 * drift apart (they were separate literals once; the rank query forgot
 * one and matched backslashes against percent signs for a day).
 *
 * @see TOGoS_TS1010_Filter_SearchWord
 * @see TOGoS_TS1010_Filter_Wildcard
 */
class TOGoS_TS1010_Filter_LikePattern
{
	/** @var TOGoS_TS1010_Filter_Wildcard[]|TOGoS_TS1010_Filter_SearchWord[] */
	private $components;

	/** @param array $components Wildcard and SearchWord instances only. */
	public function __construct( array $components ) {
		foreach( $components as $c ) {
			if( !$c instanceof TOGoS_TS1010_Filter_Wildcard
				&& !$c instanceof TOGoS_TS1010_Filter_SearchWord ) {
				throw new InvalidArgumentException(
					'LikePattern components are Wildcard|SearchWord; got '
					.(is_object($c) ? get_class($c) : gettype($c))
					.' -- pre-escaped strings must not be smuggled in'
				);
			}
		}
		$this->components = array_values($components);
	}

	/** The common shape: the word anywhere in the text. */
	public static function containing( TOGoS_TS1010_Filter_SearchWord $word ) {
		$any = TOGoS_TS1010_Filter_Wildcard::any();
		return new self([$any, $word, $any]);
	}

	/**
	 * Concatenate components: wildcards emit '%', literals emit their text
	 * with the escape character AND the LIKE metacharacters ('%', '_')
	 * escaped. The escape char is replaced FIRST so the markers just
	 * inserted are not re-escaped.
	 *
	 * @param string|null $escapeCharacter single char, not a metacharacter
	 *   (SQLite's rule); null means no ESCAPE clause may accompany the
	 *   pattern, so literals containing wildcards would be ambiguous --
	 *   those THROW rather than silently guessing intent.
	 */
	public function encode( $escapeCharacter = null ) {
		if( $escapeCharacter !== null ) {
			if( strlen($escapeCharacter) !== 1 || strpos('%_', $escapeCharacter) !== false ) {
				throw new InvalidArgumentException(
					"LIKE escape character must be one non-metacharacter, got '{$escapeCharacter}'");
			}
		}
		$out = '';
		foreach( $this->components as $c ) {
			if( $c instanceof TOGoS_TS1010_Filter_Wildcard ) { $out .= '%'; continue; }
			$text = $c->getLiteralText();
			if( $escapeCharacter === null ) {
				if( strpbrk($text, '%_') !== false ) {
					throw new LogicException(
						"Literal '{$text}' contains a LIKE metacharacter but no escape"
						." character was given: encode('&') (matching the query's ESCAPE)");
				}
				$out .= $text;
			} else {
				$out .= str_replace(
					[$escapeCharacter, '_', '%'],
					[$escapeCharacter.$escapeCharacter, $escapeCharacter.'_', $escapeCharacter.'%'],
					$text
				);
			}
		}
		return $out;
	}

	/**
	 * [sql, params] for `$column LIKE ? [ESCAPE ?]`. THE SANCTIONED CALL
	 * SHAPE: the clause text and the encoding agree by construction, both
	 * derived from the one $escapeCharacter argument -- and the escape
	 * character is BOUND, not interpolated, so even a quote-character
	 * escape could not corrupt the SQL. params holds the pattern (and the
	 * escape character, when one was used), in clause order.
	 */
	public function sqlClause( $column, $escapeCharacter = '&' ) {
		$pattern = $this->encode($escapeCharacter);
		if( $escapeCharacter === null ) {
			return [$column.' LIKE ?', [$pattern]];
		}
		return [$column.' LIKE ? ESCAPE ?', [$pattern, $escapeCharacter]];
	}
}
