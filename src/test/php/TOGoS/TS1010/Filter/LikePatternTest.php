<?php

/**
 * Value-type tests for the Filter package: LikePattern is the sole
 * encoder (escape-char agreement with the emitted ESCAPE clause by
 * construction), and the wrappers reject raw strings at the door.
 *
 * @see TOGoS_TS1010_Filter_LikePattern
 */
class TOGoS_TS1010_Filter_LikePatternTest extends TOGoS_SimplerTest_TestCase
{
	public function testEncodeWithEscapeChar() {
		$w = new TOGoS_TS1010_Filter_SearchWord('100%_fun&');
		$pattern = TOGoS_TS1010_Filter_LikePattern::containing($w);
		$this->assertEquals('%100&%&_fun&&%', $pattern->encode('&'),
			'%, _ and the escape char itself (& first, no double-escaping)');
	}

	public function testEncodeNullEscapeRefusesAmbiguousLiterals() {
		$wild = new TOGoS_TS1010_Filter_SearchWord('a%b');
		$threw = false;
		try { TOGoS_TS1010_Filter_LikePattern::containing($wild)->encode(null); }
		catch( LogicException $e ) { $threw = true; }
		$this->assertTrue($threw, 'no escape char + metacharacter literal is a contradiction, not a guess');
		$threw = false;
		try { TOGoS_TS1010_Filter_LikePattern::containing(new TOGoS_TS1010_Filter_SearchWord('a_b'))->encode(null); }
		catch( LogicException $e ) { $threw = true; }
		$this->assertTrue($threw, 'underscore is equally a metacharacter');
		$this->assertEquals('%plain%', TOGoS_TS1010_Filter_LikePattern::containing(
			new TOGoS_TS1010_Filter_SearchWord('plain'))->encode(null),
			'meta-free literals encode unescaped');
	}

	public function testSqlClauseEmitsMatchingPair() {
		list($sql, $params) = TOGoS_TS1010_Filter_LikePattern::containing(
			new TOGoS_TS1010_Filter_SearchWord('100%'))
			->sqlClause('togetltext(object)');
		$this->assertEquals("togetltext(object) LIKE ? ESCAPE ?", $sql,
			'the ESCAPE declaration comes from the same argument as the encoding -- bound');
		$this->assertEquals(['%100&%%', '&'], $params, 'pattern then escape char, in clause order');
		$quote = TOGoS_TS1010_Filter_LikePattern::containing(
			new TOGoS_TS1010_Filter_SearchWord('x'))->sqlClause('c', "'");
		$this->assertEquals("c LIKE ? ESCAPE ?", $quote[0],
			"a quote escape char is bound, so it cannot corrupt the SQL (A1)");
		$this->assertEquals(['%x%', "'"], $quote[1]);
		list($nullEsc, $nullParams) = TOGoS_TS1010_Filter_LikePattern::containing(
			new TOGoS_TS1010_Filter_SearchWord('plain'))->sqlClause('c', null);
		$this->assertEquals('c LIKE ?', $nullEsc, 'null escape emits no ESCAPE clause');
		$this->assertEquals(['%plain%'], $nullParams);
	}

	public function testEscapeCharValidation() {
		$p = TOGoS_TS1010_Filter_LikePattern::containing(new TOGoS_TS1010_Filter_SearchWord('x'));
		foreach( ['%', '__', '&x'] as $bad ) {
			$threw = false;
			try { $p->encode($bad); }
			catch( InvalidArgumentException $e ) { $threw = true; }
			$this->assertTrue($threw, "'{$bad}' is not a single non-metacharacter escape");
		}
	}

	public function testWrappersUseOnlyDeclaredProperties() {
		// A rename once left SearchWord's constructor assigning an
		// UNDECLARED $this->getLiteralText: tests stayed green (read and
		// write matched) while every construction emitted a PHP 8.2+
		// dynamic-property deprecation. isDefault() tells declared from
		// dynamic, which get_object_vars() from outside would not.
		$objects = [
			new TOGoS_TS1010_Filter_SearchWord('w'),
			TOGoS_TS1010_Filter_SearchWords::fromStrings(['a', 'b']),
			TOGoS_TS1010_Filter_LikePattern::containing(new TOGoS_TS1010_Filter_SearchWord('w')),
			TOGoS_TS1010_Filter_Wildcard::any(),
		];
		foreach( $objects as $o ) {
			foreach( (new ReflectionObject($o))->getProperties() as $rp ) {
				$this->assertTrue($rp->isDefault(),
					get_class($o).'::'.$rp->getName().' is declared, not dynamic');
			}
		}
	}

	public function testWrappersRejectSmuggling() {
		$threw = false;
		try { new TOGoS_TS1010_Filter_LikePattern(['%trusted%']); }
		catch( InvalidArgumentException $e ) { $threw = true; }
		$this->assertTrue($threw, 'pre-escaped strings are not components');
		$threw = false;
		try { new TOGoS_TS1010_Filter_SearchWords(['blo']); }
		catch( InvalidArgumentException $e ) { $threw = true; }
		$this->assertTrue($threw, 'SearchWords holds SearchWord, never raw strings');
		$threw = false;
		try { new TOGoS_TS1010_Filter_SearchWord(''); }
		catch( InvalidArgumentException $e ) { $threw = true; }
		$this->assertTrue($threw, 'empty literal words would match everything');
	}
}
