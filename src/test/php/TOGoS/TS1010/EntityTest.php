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
