<?php

/**
 * Projects-overview tests: Parts::projectsOverview ordering (open first,
 * recent change -- status OR creation -- next), subtaskOf nesting,
 * type-aware display refs, plus the /projects route and the status-chip
 * class helper.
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
		$W = TOGoS_TS1010_Parts::WORK;
		$ST = TOGoS_TS1010_Parts::STATUS; $SUB = TOGoS_TS1010_Parts::SUBTASK_OF;
		$CR = TOGoS_TS1010_Parts::DC_CREATED;
		$RS = TOGoS_TS1010_Parts::SOSA_SIMPLE_RESULT; $RT = TOGoS_TS1010_Parts::SOSA_RESULT_TIME;
		$OBS = 'tag:nuke24.net,2026-11:togetl:observations:';
		$ins = $pdo->prepare('INSERT OR IGNORE INTO statement VALUES (?,?,?,?,?)');
		// open project: status change 2026-12-01, created 2026-11-25
		$ins->execute([$S,'a1',$this->U(910),$TT,$W.'Project']);
		$ins->execute([$S,'a2',$this->U(910),'http://purl.org/dc/terms/title','data:,CNC%20Router']);
		$ins->execute([$S,'a3',$this->U(910),$ST,$OBS.'o1']);
		$ins->execute([$S,'a4',$OBS.'o1',$RS,'data:,in-progress']);
		$ins->execute([$S,'a5',$OBS.'o1',$RT,'data:,2026-12-01|xsd:date']);
		$ins->execute([$S,'a15',$this->U(910),$CR,'data:,2026-11-25|xsd:date']);
		$ins->execute([$S,'a6',$this->U(911),$TT,$W.'Task']);
		$ins->execute([$S,'a7',$this->U(911),'http://purl.org/dc/terms/title','data:,Buy%20bits']);
		$ins->execute([$S,'a8',$this->U(911),$ST,$OBS.'o2']);
		$ins->execute([$S,'a9',$OBS.'o2',$RS,'data:,done']);
		$ins->execute([$S,'a10',$OBS.'o2',$RT,'data:,2026-11-20|xsd:date']);
		$ins->execute([$S,'a11',$this->U(911),$SUB,$this->U(910)]);
		$ins->execute([$S,'a12',$this->U(912),$TT,$W.'Task']);
		$ins->execute([$S,'a13',$this->U(912),'http://purl.org/dc/terms/alternative','data:,Clear%20bench']);
		$ins->execute([$S,'a14',$this->U(912),$SUB,$this->U(910)]);
		$ins->execute([$S,'a16',$this->U(912),$CR,'data:,2026-12-10|xsd:date']);
		// closed project, older everywhere: must sink below the open ones
		$ins->execute([$S,'b1',$this->U(920),$TT,$W.'Project']);
		$ins->execute([$S,'b2',$this->U(920),$ST,$OBS.'o3']);
		$ins->execute([$S,'b3',$OBS.'o3',$RS,'data:,complete']);
		$ins->execute([$S,'b4',$OBS.'o3',$RT,'data:,2026-11-15|xsd:date']);
		$ins->execute([$S,'b5',$this->U(920),$CR,'data:,2026-11-01|xsd:date']);
		// open, NEVER status-changed, but freshly created: its creation
		// date counts as recency, so it leads even a dated-status project
		$ins->execute([$S,'c1',$this->U(930),$TT,$W.'Project']);
		$ins->execute([$S,'c2',$this->U(930),$CR,'data:,2026-12-15|xsd:date']);
		// created-only entity for the entity-page stand-in test
		$ins->execute([$S,'d1',$this->U(940),$TT,$W.'Project']);
		$ins->execute([$S,'d2',$this->U(940),$CR,'data:,2026-06-06|xsd:date']);
		// neither status nor created: the ONLY case for the em-dash chip
		$ins->execute([$S,'e1',$this->U(950),$TT,$W.'Project']);
		// three-level chain 960->961->962: descendants flatten under the
		// ROOT ancestor, so the two-level view cannot lose 962
		$ins->execute([$S,'f1',$this->U(960),$TT,$W.'Project']);
		$ins->execute([$S,'f2',$this->U(960),$CR,'data:,2026-12-15|xsd:date']);
		$ins->execute([$S,'f3',$this->U(961),$TT,$W.'Task']);
		$ins->execute([$S,'f4',$this->U(961),$CR,'data:,2026-12-14|xsd:date']);
		$ins->execute([$S,'f5',$this->U(961),$SUB,$this->U(960)]);
		$ins->execute([$S,'f6',$this->U(962),$TT,$W.'Task']);
		$ins->execute([$S,'f7',$this->U(962),$SUB,$this->U(961)]);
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

	private function rowBy( array $rows, $uri ) {
		foreach( $rows as $r ) if( $r['uri'] === $uri ) return $r;
		return null;
	}

	public function testOrderingAndNesting() {
		$rows = $this->overview();
		$this->assertEquals([$this->U(930), $this->U(960), $this->U(910), $this->U(940),
			$this->U(950), $this->U(920)],
			array_column($rows, 'uri'),
			'open-first; creation recency (2026-12-15) beats a dated status (2026-12-01), '
			.'uri breaks recency ties, older creation sinks, undated further, closed last');
		$kids = $this->rowBy($rows, $this->U(910))['children'];
		$this->assertEquals([$this->U(912), $this->U(911)], array_column($kids, 'uri'),
			'children nest; open child (by creation recency) before closed child');
		$this->assertEquals([], $this->rowBy($rows, $this->U(930))['children'],
			'childless project has no rows');
		$chain = $this->rowBy($rows, $this->U(960))['children'];
		$this->assertEquals([$this->U(961), $this->U(962)], array_column($chain, 'uri'),
			'grandchildren flatten under the root ancestor instead of hiding');
		$this->assertNull($this->rowBy($rows, $this->U(961)),
			'the mid-chain subject is not also a root');
		$this->assertEquals([], $this->rowBy($chain, $this->U(961))['children'],
			'child rows carry no nested rows');
	}

	public function testRowContent() {
		$rows = $this->overview();
		$p = $this->rowBy($rows, $this->U(910));
		$this->assertEquals('WSPROJECT-910', $p['display'], 'type-aware display ref');
		$kids = $p['children'];
		$this->assertEquals('WSTASK-911', $kids[1]['display'], 'tasks name as WSTASK');
		$this->assertEquals('CNC Router', $p['title']);
		$this->assertEquals('Clear bench', $kids[0]['title'], 'alternative counts as title');
		$this->assertEquals('in-progress', $p['status']['value']);
		$this->assertEquals('2026-12-01', $p['status']['time'], 'slot stripped');
		$this->assertEquals('2026-12-01', $p['recency'], 'recency = max(status, created)');
		$this->assertEquals('2026-12-15', $this->rowBy($rows, $this->U(930))['recency'],
			'creation alone sets recency for never-status-changed subjects');
		$this->assertFalse($p['closed']);
		$this->assertTrue($this->rowBy($rows, $this->U(920))['closed'], 'complete counts as closed');
		// Centralized rule (statusClaimsOrCreated): created stands in as
		// the chip, so a bare em-dash needs no status AND no created.
		$this->assertEquals(['value'=>'created', 'time'=>'2026-12-15', 'observation'=>null],
			$this->rowBy($rows, $this->U(930))['status'], 'created is the first status change');
		$this->assertNull($this->rowBy($rows, $this->U(950))['status'], 'no claims, no created, no status');
	}

	public function testCreatedStandInOnAllChipSurfaces() {
		// owner ruling: created is the first status change -- it joins the
		// entity page's chip row (and subtask table) only when nothing
		// real exists.
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $this->dbPath]);
		$pu = new TOGoS_TS1010_PageUtil($reg);
		$statuses = (new TOGoS_TS1010_Entity($reg->database, $this->U(940)))->describe($pu)['statuses'];
		$this->assertEquals([['value'=>'created','time'=>'2026-06-06','observation'=>null]], $statuses,
			'created stands in, slot stripped, untinted value');
		$real = (new TOGoS_TS1010_Entity($reg->database, $this->U(910)))->describe($pu)['statuses'];
		$this->assertFalse(in_array('created', array_column($real, 'value'), true),
			'no stand-in once real claims exist');
		// same rule through the subtask table's batched rows
		$kids = TOGoS_TS1010_Parts::subtaskRows($pu, $reg->database, $this->U(910));
		$this->assertEquals(['value'=>'created','time'=>'2026-12-10','observation'=>null],
			$this->rowBy($kids, $this->U(912))['status'], 'subtasks get the stand-in too');
		$this->assertEquals('done', $this->rowBy($kids, $this->U(911))['status']['value']);
		$this->assertFalse(array_key_exists('statusCount', $this->rowBy($kids, $this->U(911))),
			'the +N earlier-changes hint is retired');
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
		$this->assertTrue(strpos($body, 'class="project-list"') !== false, 'cards render');
		$this->assertTrue(strpos($body, 'WSPROJECT-910') !== false, 'display refs present');
		$this->assertTrue(strpos($body, 'status status-done') !== false, 'done chip tinted');
		$this->assertTrue(strpos($body, 'status status-progress') !== false, 'progress chip tinted');
		$this->assertTrue(strpos($body, '<span class="val">created</span><span class="when">2026-12-15') !== false,
			'created chip stands in where no status exists');
		$this->assertTrue(strpos($body, '<span class="val">created</span><span class="when">2026-11-25') === false,
			'no created chip once a status chip carries the date');
		$this->assertEquals(2, substr_count($body, '<span class="val muted">—</span>'),
			'em-dash chips only for the two subjects with neither status nor created (950, 962)');
		$this->assertTrue(strpos($body, 'earlier status change') === false,
			'the +N hint is gone from the page');
		$this->assertTrue(strpos($body, '>Projects</a>') !== false, 'nav offers Projects');
	}
}
