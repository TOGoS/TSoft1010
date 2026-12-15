<?php

/**
 * A deliberate wildcard inside a LIKE pattern: "any string". The ONLY
 * way a bare % enters a pattern is by being this object, which is what
 * makes "did the user's % leak as a wildcard?" answerable structurally.
 *
 * @see TOGoS_TS1010_Filter_LikePattern
 */
class TOGoS_TS1010_Filter_Wildcard
{
	private function __construct() {}

	public static function any() { return new self(); }
}
