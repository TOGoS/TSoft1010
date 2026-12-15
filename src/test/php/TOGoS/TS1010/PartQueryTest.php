<?php

/**
 * PartQuery grammar tests: known keys, presentation layout, and the strict
 * rejection paths (unknown grammar-looking names, repeated params,
 * unresolvable type terms) that keep typo'd filters from silently
 * returning the unfiltered list.
 */
class TOGoS_TS1010_PartQueryTest extends TOGoS_SimplerTest_TestCase
{
	private function expect400( array $params, $needle, $message ) {
		$caught = '';
		try { TOGoS_TS1010_PartQuery::fromParams($params); }
		catch( TOGoS_TS1010_BadRequestException $e ) { $caught = $e->getMessage(); }
		$this->assertTrue($caught !== '' && stripos($caught, $needle) !== false,
			"$message (got: '{$caught}')");
	}

	public function testDefaults() {
		$q = TOGoS_TS1010_PartQuery::fromParams([]);
		$this->assertEquals('grid', $q->layout(), 'default layout');
		$this->assertFalse($q->filter()->isFiltered(), 'no params = unconstrained');
	}

	public function testLayoutAccepted() {
		$this->assertEquals('list',
			TOGoS_TS1010_PartQuery::fromParams(['$format.layout' => 'list'])->layout());
		$q = TOGoS_TS1010_PartQuery::fromParams(['$format.layout' => '']);
		$this->assertEquals('grid', $q->layout(), 'empty layout = default');
	}

	public function testUnknownFormatOptionRejected() {
		$this->expect400(['$format.columns' => '3'], 'Unknown', 'unknown $format.* 400s');
	}

	public function testBadLayoutValueRejected() {
		$this->expect400(['$format.layout' => 'table'], 'layout', 'bad layout value lists valid ones');
	}

	public function testUnknownGrammarKeyRejected() {
		$this->expect400(['bogus:op' => 'x'], 'Unknown filter', 'unknown field:op 400s');
		$this->expect400(['a.b' => 'x'], 'Unknown filter', 'unknown dotted key 400s');
		$this->expect400(['$whatever' => 'x'], 'Unknown filter', 'unknown $-key 400s');
	}

	public function testNonGrammarKeysIgnored() {
		$q = TOGoS_TS1010_PartQuery::fromParams(['uri' => 'x', 'basePath' => '/app']);
		$this->assertEquals('grid', $q->layout(), 'other params pass through');
	}

	public function testRepeatedParamRejected() {
		// QueryString::pairsToParams folds duplicates to arrays.
		$this->expect400(['type' => ['tag:a:A', 'tag:a:B']], 'repeated',
			'multiple values 400 rather than silently picking one');
	}

	public function testBadTypeTermRejected() {
		$this->expect400(['type' => 'not-a-term'], 'not a URI or alias', 'type validates eagerly');
	}

	public function testDescribeEchoes() {
		$q = TOGoS_TS1010_PartQuery::fromParams([
			'$anyText:containsWords' => 'Filament Port', 'type' => '3dparts:PartSet']);
		$this->assertEquals('type=3dparts:PartSet & q=filament port',
			$q->filter()->describe(), 'describe echoes the generic key name');
	}

	public function testQKeyIsTheGenericSpelling() {
		$q = TOGoS_TS1010_PartQuery::fromParams(['q' => 'Filament Port']);
		$this->assertEquals(['filament', 'port'], $q->filter()->words()->getLiteralTexts(),
			'q parses like the legacy key');
		$both = TOGoS_TS1010_PartQuery::fromParams([
			'q' => 'spool', '$anyText:containsWords' => 'spool']);
		$this->assertEquals(['spool'], $both->filter()->words()->getLiteralTexts(), 'agreeing spellings coexist');
		$this->expect400(['q' => 'a', '$anyText:containsWords' => 'b'],
			'disagree', 'conflicting spellings 400');
	}
}
