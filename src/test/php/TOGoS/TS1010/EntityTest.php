<?php

/**
 * Entity-level tests over a seeded temp database: the describe() bundles,
 * notably the obsoletedBy chain handling (mid-chain parts fill both
 * directions).
 *
 * @see TOGoS_TS1010_Entity
 */
class TOGoS_TS1010_EntityTest extends TOGoS_SimplerTest_TestCase
{
	private $dir;
	private $dbPath;

	protected function setUp() {
		$this->dir = sys_get_temp_dir().'/ts1010-entity-'.getmypid();
		@mkdir($this->dir);
		$this->dbPath = $this->dir.'/e.sqlite3';
		@unlink($this->dbPath);
		$pdo = new PDO('sqlite:'.$this->dbPath);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
		$S = 'tag:nuke24.net,2026-11:togetl:document-imports:t1';
		$G = 'tag:nuke24.net,2026-11:general:';
		$R = TOGoS_TS1010_PageUtil::PARTS_OID_ROOT;
		$ins = $pdo->prepare('INSERT OR IGNORE INTO statement VALUES (?,?,?,?,?)');
		// chain: p2118 -> p2119 -> p2120 (2119 is both obsoleted and obsoleting)
		$ins->execute([$S,'L1',$R.'2118',$G.'obsoletedBy',$R.'2119']);
		$ins->execute([$S,'L2',$R.'2119',$G.'obsoletedBy',$R.'2120']);
		// cycle trap: 3100 <-> 3101 must terminate the walk, not hang
		$ins->execute([$S,'L3',$R.'3100',$G.'obsoletedBy',$R.'3101']);
		$ins->execute([$S,'L4',$R.'3101',$G.'obsoletedBy',$R.'3100']);
		// prose triple on 2119 (plus an empty comment that must not surface)
		$ins->execute([$S,'L5',$R.'2119','http://rdfs.org/sioc/ns#content','data:text/org,Body%20text']);
		$ins->execute([$S,'L6',$R.'2119','http://purl.org/dc/terms/description','data:,A%20description']);
		$ins->execute([$S,'L7',$R.'2119',TOGoS_TS1010_Parts::RDFS_COMMENT,'data:,']);
		$ins->execute([$S,'L8',$R.'2119',TOGoS_TS1010_Parts::RDFS_COMMENT,'data:,Node%20note']);
		// status mix on 2121: undated direct claim, two dated observations
		// (day + quarter precision), and a facet-less observation ref.
		$ST = TOGoS_TS1010_Parts::STATUS;	// general:status since the 2026-12 vocab split
		$SB = 'tag:nuke24.net,2026-11:togetl:observations:';
		$RS = 'http://www.w3.org/ns/sosa/hasSimpleResult';
		$RT = 'http://www.w3.org/ns/sosa/resultTime';
		$ins->execute([$S,'L9',$R.'2121',$ST,'data:,waiting']);
		$ins->execute([$S,'L10',$R.'2121',$ST,$SB.'o1']);
		$ins->execute([$S,'L11',$SB.'o1',$RS,'data:,done']);
		$ins->execute([$S,'L12',$SB.'o1',$RT,'data:,2022-12-28|xsd:date']);
		$ins->execute([$S,'L13',$R.'2121',$ST,$SB.'o2']);
		$ins->execute([$S,'L14',$SB.'o2',$RS,'data:,tabled']);
		$ins->execute([$S,'L15',$SB.'o2',$RT,'data:,2023Q4|togetl:quarter']);
		$ins->execute([$S,'L16',$R.'2121',$ST,$SB.'o3']);
		// a typed .260 subject for the type-family display name
		$ins->execute([$S,'L17','urn:oid:1.3.6.1.4.1.44868.260.201721',
			TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::WORK.'Project']);
		// a parent with three children (typed-project, untyped, reified-status)
		$P = 'urn:oid:1.3.6.1.4.1.44868.260.900';
		$c1 = 'urn:oid:1.3.6.1.4.1.44868.260.901';
		$c2 = 'urn:oid:1.3.6.1.4.1.44868.260.902';
		$c3 = 'urn:oid:1.3.6.1.4.1.44868.260.903';
		$SUB = TOGoS_TS1010_Parts::SUBTASK_OF;
		$TT = TOGoS_TS1010_Parts::RDF_TYPE;
		$ins->execute([$S,'L18',$c1,$TT,TOGoS_TS1010_Parts::WORK.'Project']);
		$ins->execute([$S,'L19',$c1,'http://purl.org/dc/terms/title','data:,Buy%20router']);
		$ins->execute([$S,'L20',$c1,$ST,'data:,in-progress']);
		$ins->execute([$S,'L21',$c1,$SUB,$P]);
		$ins->execute([$S,'L22',$c2,'http://purl.org/dc/terms/alternative','data:,clear%20bench']);
		$ins->execute([$S,'L23',$c2,$SUB,$P]);
		$ins->execute([$S,'L24',$c3,$SUB,$P]);
		$ins->execute([$S,'L25',$c3,$ST,$SB.'obs903']);
		$ins->execute([$S,'L26',$SB.'obs903',$RS,'data:,done']);
		$ins->execute([$S,'L27',$SB.'obs903',$RT,'data:,2026-12-01|xsd:date']);
		unset($pdo);
	}

	protected function tearDown() {
		@unlink($this->dbPath);
		@rmdir($this->dir);
	}

	private function describe( $n ) {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 4), ['TOGETL_DB' => $this->dbPath]);
		$entity = new TOGoS_TS1010_Entity($reg->database, TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.$n);
		return $entity->describe(new TOGoS_TS1010_PageUtil($reg));
	}

	public function testDescribeTextsAreOrderedProseBlocks() {
		$texts = $this->describe('2119')['texts'];
		$this->assertEquals(['content', 'description', 'note'], array_column($texts, 'kind'),
			'all three prose families surface in TEXT order; the empty comment is dropped');
		$this->assertEquals('data:text/org,Body%20text', $texts[0]['ref'],
			'describe hands views raw refs, slots intact');
	}

	public function testDescribeStatusesResolveReifiedClaims() {
		$statuses = $this->describe('2121')['statuses'];
		$this->assertEquals(['waiting', 'tabled', 'done', 'togetl:observations:o3'],
			array_column($statuses, 'value'),
			'undated direct claim leads, then newest-first (2023Q4 normalizes after 2022-12-28), facet-less ref falls back to its label');
		$this->assertEquals([null, '2023Q4', '2022-12-28', null],
			array_column($statuses, 'time'), 'slot-stripped times ride along');
		$this->assertEquals([null, 1, 1, 1],
			array_map(function( $s ) { return $s['observation'] === null ? null : 1; }, $statuses),
			'only reified claims name an observation node');
		$none = $this->describe('2118')['statuses'];
		$this->assertEquals([], $none, 'no status statements means no chips');
	}

	public function testDescribeCarriesTypeAwareDisplayUri() {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 4), ['TOGETL_DB' => $this->dbPath]);
		$entity = new TOGoS_TS1010_Entity($reg->database, 'urn:oid:1.3.6.1.4.1.44868.260.201721');
		$d = $entity->describe(new TOGoS_TS1010_PageUtil($reg));
		$this->assertEquals('WSPROJECT-201721', $d['displayRef'], 'the bundle names by type family');
		$this->assertEquals('urn:oid:1.3.6.1.4.1.44868.260.201721', $d['uri'], 'the raw URI travels alongside');
	}

	public function testDescribeSubtaskRows() {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 4), ['TOGETL_DB' => $this->dbPath]);
		$entity = new TOGoS_TS1010_Entity($reg->database, 'urn:oid:1.3.6.1.4.1.44868.260.900');
		$rows = $entity->describe(new TOGoS_TS1010_PageUtil($reg))['subtasks'];
		$this->assertEquals(
			['urn:oid:1.3.6.1.4.1.44868.260.901', 'urn:oid:1.3.6.1.4.1.44868.260.902',
			 'urn:oid:1.3.6.1.4.1.44868.260.903'],
			array_column($rows, 'uri'), 'relationship-driven children, uri-sorted');
		$byUri = [];
		foreach( $rows as $r ) $byUri[$r['uri']] = $r;
		$this->assertEquals('WSPROJECT-901', $byUri['urn:oid:1.3.6.1.4.1.44868.260.901']['display'],
			'typed child gets the family display ref');
		$this->assertEquals('WSITEM-902', $byUri['urn:oid:1.3.6.1.4.1.44868.260.902']['display'],
			'untyped child falls back to WSITEM');
		$this->assertEquals('Buy router', $byUri['urn:oid:1.3.6.1.4.1.44868.260.901']['title']);
		$this->assertEquals('clear bench', $byUri['urn:oid:1.3.6.1.4.1.44868.260.902']['title'],
			'alternative counts as a title');
		$this->assertEquals('in-progress', $byUri['urn:oid:1.3.6.1.4.1.44868.260.901']['status']['value']);
		$this->assertNull($byUri['urn:oid:1.3.6.1.4.1.44868.260.902']['status'], 'no claims, no status');
		$reified = $byUri['urn:oid:1.3.6.1.4.1.44868.260.903']['status'];
		$this->assertEquals(['done', '2026-12-01'], [$reified['value'], $reified['time']],
			'observation-valued status resolves to result + time');
		$this->assertEquals(1, $byUri['urn:oid:1.3.6.1.4.1.44868.260.901']['statusCount']);
		// child itself has no children
		$rows2 = (new TOGoS_TS1010_Entity($reg->database,
			'urn:oid:1.3.6.1.4.1.44868.260.901'))->describe(new TOGoS_TS1010_PageUtil($reg))['subtasks'];
		$this->assertEquals([], $rows2, 'leaf subject has no subtask rows');
	}

	public function testObsoletedByChains() {
		$labels = function( $chain ) { return array_column($chain, 'label'); };
		$by18 = $this->describe('2118')['obsoletedBy'];
		$this->assertEquals(['p2119', 'p2120'], $labels($by18[0]['chain']),
			'successor chain listed in order');
		$of20 = $this->describe('2120')['obsoletes'];
		$this->assertEquals(['p2118', 'p2119'], $labels($of20[0]['chain']),
			'predecessor chain oldest-first for arrow reading');
		$mid = $this->describe('2119');
		$this->assertEquals(['p2120'], $labels($mid['obsoletedBy'][0]['chain']), 'mid-chain forward');
		$this->assertEquals(['p2118'], $labels($mid['obsoletes'][0]['chain']), 'mid-chain backward');
		$cyc = $this->describe('3100')['obsoletedBy'];
		$this->assertEquals(['p3101'], $labels($cyc[0]['chain']), 'cycle terminates at visited node');
	}

	public function testRowAndCardObsoleteFlags() {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 4), ['TOGETL_DB' => $this->dbPath]);
		$db = $reg->database;
		$rows = TOGoS_TS1010_Parts::partRows($db,
			'SELECT DISTINCT subject AS subject FROM statement WHERE subject LIKE ?', [TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'%']);
		$byUri = [];
		foreach( $rows as $r ) $byUri[$r['uri']] = $r;
		$R = TOGoS_TS1010_PageUtil::PARTS_OID_ROOT;
		$this->assertTrue(!empty($byUri[$R.'2118']['obsoleted']), 'successored part flagged in rows');
		$this->assertTrue(!empty($byUri[$R.'2119']['obsoleted']), 'mid-chain flagged');
		$this->assertTrue(empty($byUri[$R.'2120']['obsoleted']), 'newest not flagged');
		$cards = TOGoS_TS1010_Parts::partCards($db,
			'SELECT DISTINCT subject AS subject FROM statement WHERE subject = ?', [$R.'2118']);
		$this->assertTrue(!empty($cards[0]['obsoleted']), 'flag reaches cards too');
	}

	public function testObsoletedByBothDirections() {
		$d = $this->describe('2118');
		$this->assertEquals([], $d['obsoletes'], 'oldest in chain obsoletes nothing');
		$this->assertEquals(1, count($d['obsoletedBy']));
		$this->assertEquals('p2119', $d['obsoletedBy'][0]['label'], 'label via partIdName');
		$this->assertTrue(strpos($d['obsoletedBy'][0]['url'], '265.2119') !== false, 'links to successor');

		$mid = $this->describe('2119');
		$this->assertEquals('p2120', $mid['obsoletedBy'][0]['label'], 'mid-chain: obsoleted by');
		$this->assertEquals('p2118', $mid['obsoletes'][0]['label'], 'mid-chain: obsoletes');

		$end = $this->describe('2120');
		$this->assertEquals([], $end['obsoletedBy'], 'newest is obsoleted by nobody');
		$this->assertEquals('p2119', $end['obsoletes'][0]['label'], 'newest obsoletes');
	}
}
