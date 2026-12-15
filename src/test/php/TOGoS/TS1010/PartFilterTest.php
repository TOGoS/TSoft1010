<?php

/**
 * PartFilter data-constraint tests: type default, decoded word matching,
 * AND-across-rows semantics, wildcard escaping. Grammar/parse cases live in
 * TOGoS_TS1010_PartQueryTest; filters are constructed through PartQuery here
 * (the normal production path).
 */
class TOGoS_TS1010_PartFilterTest extends TOGoS_SimplerTest_TestCase
{
	private function db() {
		$pdo = new PDO('sqlite::memory:');
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
		TOGoS_TS1010_Database::registerSearchFunction($pdo);
		return $pdo;
	}

	private function row( PDO $pdo, $source, $subject, $predicate, $object ) {
		$pdo->prepare('INSERT OR IGNORE INTO statement VALUES(?,?,?,?,?)')
			->execute([$source, '-', $subject, $predicate, $object]);
	}

	private function P() { return 'tag:nuke24.net,2026-11:3dparts:Part'; }
	private function RDF() { return TOGoS_TS1010_Parts::RDF_TYPE; }

	private function buildFixture( PDO $pdo ) {
		$this->row($pdo, 'S', 'p1', $this->RDF(), $this->P());
		$this->row($pdo, 'S', 'p1', 'tag:nuke24.net,2026-11:general:shortDescription',
			'data:,Filament%20port%20holder');
		$this->row($pdo, 'S', 'p2', $this->RDF(), $this->P());
		$this->row($pdo, 'S', 'p2', 'tag:nuke24.net,2026-11:general:keyword', 'data:,FILAMENT');
		$this->row($pdo, 'S', 'p3', $this->RDF(), 'tag:nuke24.net,2026-11:3dparts:PartSet');
		$this->row($pdo, 'S', 'p3', 'tag:nuke24.net,2026-11:general:shortDescription',
			'data:,filament spool stand');
	}

	private function subjects( PDO $pdo, array $params ) {
		$filter = TOGoS_TS1010_PartQuery::fromParams($params)->filter();
		list($sql, $args) = $filter->subjectsSql();
		$st = $pdo->prepare($sql);
		$st->execute($args);
		$out = array_column($st->fetchAll(), 'subject');
		sort($out);
		return $out;
	}

	public function testWordsOnlySqlMatchesLiteralsLikeSubjectsSql() {
		// The group-chips path drifted once (str_replace landed on
		// subjectsSql but not this method); pin shared semantics.
		$pdo = $this->db();
		$this->row($pdo, 'S', 'g1', 'tag:nuke24.net,2026-11:general:name',
			'data:,ratio%20100%25%20of%20fun');
		$this->row($pdo, 'S', 'g2', 'tag:nuke24.net,2026-11:general:name',
			'data:,100x%20nothing');
		$filter = TOGoS_TS1010_PartFilter::of(null, '100%');
		list($sql, $args) = $filter->wordsOnlySql('SELECT subject FROM statement', []);
		$st = $pdo->prepare($sql);
		$st->execute($args);
		$this->assertEquals(['g1'], array_column($st->fetchAll(), 'subject'),
			'percent is literal on BOTH LIKE builders, not just the typed one');
	}

	public function testDefaultsToListAllParts() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$this->assertEquals(['p1','p2'], $this->subjects($pdo, []), 'no filters -> all Part-typed');
	}

	public function testWordMatchingDecodesAndLowercases() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$this->assertEquals(['p1'],
			$this->subjects($pdo, ['$anyText:containsWords' => 'Filament Port']),
			'both words ANDed, crossing %20 encoding and case');
	}

	public function testWordsMatchAcrossRowsNotWithinOne() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$this->assertEquals([], $this->subjects($pdo, ['$anyText:containsWords' => 'spool FILAMENT']),
			'no Part has both words');
		$this->assertEquals(['p3'], $this->subjects($pdo, [
			'$anyText:containsWords' => 'spool filament', 'type' => '3dparts:PartSet']),
			'matches combine across a subject\'s statements');
	}

	public function testTypeAliasAndAbsolute() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$this->assertEquals(['p3'], $this->subjects($pdo, ['type' => '3dparts:PartSet']), 'alias expanded');
		$this->assertEquals(['p1','p2'], $this->subjects($pdo,
			['type' => 'tag:nuke24.net,2026-11:3dparts:Part']), 'absolute passes through');
	}

	public function testEmptyPartsStillList() {
		// Regression: partCards/partRows iterate the SUBJECT set, not the
		// values map -- a part with no description or thumbnail still lists.
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$this->row($pdo, 'S', 'p5', $this->RDF(), $this->P()); // bare part
		$all = $this->subjects($pdo, []);
		$this->assertEquals(['p1','p2','p5'], $all, 'unadorned part included');
	}

	public function testWordsOnlySqlIgnoresTypeConstraint() {
		// Group chips under search: base = group subjects; words apply, the
		// filter's own type constraint (Part) must NOT.
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$filter = TOGoS_TS1010_PartQuery::fromParams(
			['$anyText:containsWords' => 'spool'])->filter();
		$groupBase = 'SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		list($sql, $args) = $filter->wordsOnlySql(
			$groupBase, [$this->RDF(), 'tag:nuke24.net,2026-11:3dparts:PartSet']);
		$st = $pdo->prepare($sql);
		$st->execute($args);
		$this->assertEquals(['p3'], array_column($st->fetchAll(), 'subject'),
			'matching group kept despite the Part-typed filter');
	}

	public function testEmptyWordsUnconstrained() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$this->assertEquals(['p1','p2'], $this->subjects($pdo, ['$anyText:containsWords' => '']),
			'empty form field = no filter applied');
	}

	public function testWildcardsInWordsAreLiteral() {
		$pdo = $this->db();
		$this->buildFixture($pdo);
		$this->assertEquals([], $this->subjects($pdo, ['$anyText:containsWords' => '100%']),
			'% is escaped, not a wildcard');
	}
}
