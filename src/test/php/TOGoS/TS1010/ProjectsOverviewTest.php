<?php

/**
 * Projects-overview tests: Parts::projectsOverview ordering (open first,
 * recent change next), subtaskOf nesting, type-aware display refs, plus
 * the /projects route and the status-chip class helper.
 *
 * @see TOGoS_TS1010_Parts::projectsOverview
 */
class TOGoS_TS1010_ProjectsOverviewTest extends TOGoS_SimplerTest_TestCase
{
	private $dir;
	private $dbPath;

	private function U( $n ) { return 'urn:oid:1.3.6.1.4.1.44868.260.'.$n; }

	protected function setUp() {
		$this->dir = sys_get_temp_dir().'/ts1010-projects-'.getmypid();
		@mkdir($this->dir);
		$this->dbPath = $this->dir.'/p.sqlite3';
		@unlink($this->dbPath);
		$pdo = new PDO('sqlite:'.$this->dbPath);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
		$S = 'src'; $TT = TOGoS_TS1010_Parts::RDF_TYPE;
		$W = TOGoS_TS1010_Parts::WORK; $G = TOGoS_TS1010_Parts::GENERAL;
		$ST = TOGoS_TS1010_Parts::STATUS; $SUB = TOGoS_TS1010_Parts::SUBTASK_OF;
		$RS = TOGoS_TS1010_Parts::SOSA_SIMPLE_RESULT; $RT = TOGoS_TS1010_Parts::SOSA_RESULT_TIME;
		$OBS = 'tag:nuke24.net,2026-11:togetl:observations:';
		$ins = $pdo->prepare('INSERT OR IGNORE INTO statement VALUES (?,?,?,?,?)');
		// open project, recent change, two children (one done, one statusless)
		$ins->execute([$S,'a1',$this->U(910),$TT,$W.'Project']);
		$ins->execute([$S,'a2',$this->U(910),'http://purl.org/dc/terms/title','data:,CNC%20Router']);
		$ins->execute([$S,'a3',$this->U(910),$ST,$OBS.'o1']);
		$ins->execute([$S,'a4',$OBS.'o1',$RS,'data:,in-progress']);
		$ins->execute([$S,'a5',$OBS.'o1',$RT,'data:,2026-12-01|xsd:date']);
		$ins->execute([$S,'a6',$this->U(911),$TT,$W.'Task']);
		$ins->execute([$S,'a7',$this->U(911),'http://purl.org/dc/terms/title','data:,Buy%20bits']);
		$ins->execute([$S,'a8',$this->U(911),$ST,$OBS.'o2']);
		$ins->execute([$S,'a9',$OBS.'o2',$RS,'data:,done']);
		$ins->execute([$S,'a10',$OBS.'o2',$RT,'data:,2026-11-20|xsd:date']);
		$ins->execute([$S,'a11',$this->U(911),$SUB,$this->U(910)]);
		$ins->execute([$S,'a12',$this->U(912),$TT,$W.'Task']);
		$ins->execute([$S,'a13',$this->U(912),'http://purl.org/dc/terms/alternative','data:,Clear%20bench']);
		$ins->execute([$S,'a14',$this->U(912),$SUB,$this->U(910)]);
		// closed project, older change: must sink below the open ones
		$ins->execute([$S,'b1',$this->U(920),$TT,$W.'Project']);
		$ins->execute([$S,'b2',$this->U(920),$ST,$OBS.'o3']);
		$ins->execute([$S,'b3',$OBS.'o3',$RS,'data:,complete']);
		$ins->execute([$S,'b4',$OBS.'o3',$RT,'data:,2026-11-15|xsd:date']);
		// open, never status-changed: open-but-undated, below dated opens
		$ins->execute([$S,'c1',$this->U(930),$TT,$W.'Project']);
		unset($pdo);
	}

	protected function tearDown() {
		@unlink($this->dbPath);
		@rmdir($this->dir);
	}

	private function overview() {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $this->dbPath]);
		return TOGoS_TS1010_Parts::projectsOverview(new TOGoS_TS1010_PageUtil($reg), $reg->database);
	}

	public function testOrderingAndNesting() {
		$rows = $this->overview();
		$this->assertEquals([$this->U(910), $this->U(930), $this->U(920)],
			array_column($rows, 'uri'),
			'open-with-recent-change, open-undated, closed');
		$kids = $rows[0]['children'];
		$this->assertEquals([$this->U(912), $this->U(911)], array_column($kids, 'uri'),
			'children nest under their parent; open child before closed child');
		$this->assertEquals([], $rows[1]['children'], 'childless project has no rows');
	}

	public function testRowContent() {
		$rows = $this->overview();
		$p = $rows[0];
		$this->assertEquals('WSPROJECT-910', $p['display'], 'type-aware display ref');
		$this->assertEquals('WSTASK-911', $p['children'][1]['display'], 'tasks name as WSTASK');
		$this->assertEquals('CNC Router', $p['title']);
		$this->assertEquals('Clear bench', $p['children'][0]['title'],
			'alternative counts as title');
		$this->assertEquals('in-progress', $p['status']['value']);
		$this->assertEquals('2026-12-01', $p['status']['time'], 'slot stripped');
		$this->assertFalse($p['closed']);
		$this->assertTrue($rows[2]['closed'], 'complete counts as closed');
		$this->assertNull($rows[1]['status'], 'no claims, no status');
	}

	public function testStatusChipClasses() {
		$F = ['TOGoS_TS1010_Parts', 'statusChipClass'];
		$this->assertEquals('status-done', $F('done'), 'done => lime');
		$this->assertEquals('status-done', $F('Complete'), 'case-insensitive, synonyms too');
		$this->assertEquals('status-progress', $F('in-progress'), 'in-progress => orange');
		$this->assertEquals('status-todo', $F('to-do'), 'to-do => light red');
		$this->assertEquals('', $F('tabled'), 'tabled stays plain (owner palette)');
		$this->assertEquals('', $F('packed in box, put in car'), 'unknown prose stays plain');
	}

	public function testProjectsRouteRendersCards() {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $this->dbPath]);
		$response = $reg->router->handleRequest(new TOGoS_TS1010_Request('GET', '/projects', ''));
		$this->assertEquals(200, $response->getStatusCode());
		$body = (string)$response->getContent();
		$this->assertTrue(strpos($body, 'class="projlist"') !== false, 'cards render');
		$this->assertTrue(strpos($body, 'WSPROJECT-910') !== false, 'display refs present');
		$this->assertTrue(strpos($body, 'status status-done') !== false, 'done chip tinted');
		$this->assertTrue(strpos($body, 'status status-progress') !== false, 'progress chip tinted');
		$this->assertTrue(strpos($body, '>Projects</a>') !== false, 'nav offers Projects');
	}
}
