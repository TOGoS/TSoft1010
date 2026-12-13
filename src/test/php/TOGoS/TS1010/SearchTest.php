<?php

/**
 * Database-level tests for whole-corpus search: ranking, AND semantics,
 * identity resolution, snippet escaping/marking, and paging. Seeded temp
 * database, same harness style as TOGoS_TS1010_EntityTest.
 *
 * @see TOGoS_TS1010_Search
 */
class TOGoS_TS1010_SearchTest extends TOGoS_SimplerTest_TestCase
{
	private $dir;
	private $dbPath;

	protected function setUp() {
		$this->dir = sys_get_temp_dir().'/ts1010-search-'.getmypid();
		@mkdir($this->dir);
		$this->dbPath = $this->dir.'/s.sqlite3';
		@unlink($this->dbPath);
		$pdo = new PDO('sqlite:'.$this->dbPath);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($pdo);
		$S = 'tag:nuke24.net,2026-11:togetl:document-imports:t1';
		$G = 'tag:nuke24.net,2026-11:general:';
		$W = 'tag:nuke24.net,2026-11:work:';
		$A = 'http://purl.org/dc/terms/alternative';
		$C = TOGoS_TS1010_Parts::RDFS_COMMENT;
		$ins = $pdo->prepare('INSERT OR IGNORE INTO statement VALUES (?,?,?,?,?)');
		// alpha: name + two "blo" statements (2 hits, the rank leader)
		$ins->execute([$S,'L1','urn:alpha',$G.'name','data:,Alpha%20Widget']);
		$ins->execute([$S,'L2','urn:alpha',$C,'data:,bloody%20brilliant']);
		$ins->execute([$S,'L3','urn:alpha',$G.'seeAlso','data:,more%20blo']);
		// beta: alternative label, two "blo" words in one body statement
		$ins->execute([$S,'L4','urn:beta',$A,'data:,Beta%20thing']);
		$ins->execute([$S,'L5','urn:beta','http://rdfs.org/sioc/ns#content','data:,the%20alpha%20beta%20blo%20blob']);
		// gamma: no label at all, HTML-ish payload to exercise escaping
		$ins->execute([$S,'L6','urn:gamma',$W.'note','data:,gamma%20%3Cb%3Eblo%3C%2Fb%3E%20%26%20co']);
		// delta: matches nothing
		$ins->execute([$S,'L7','urn:delta',$G.'name','data:,Delta']);
		unset($pdo);
	}

	protected function tearDown() {
		@unlink($this->dbPath);
		@rmdir($this->dir);
	}

	private function run( array $words, $offset = 0, $limit = TOGoS_TS1010_Search::PAGE_SIZE ) {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 4), ['TOGETL_DB' => $this->dbPath]);
		return TOGoS_TS1010_Search::run(
			new TOGoS_TS1010_PageUtil($reg), $reg->database, $words, $offset, $limit);
	}

	public function testRankingIdentityAndOrder() {
		$result = $this->run(['blo']);
		$this->assertEquals(3, $result['total'], 'three subjects carry the word');
		$this->assertEquals(['urn:alpha', 'urn:beta', 'urn:gamma'],
			array_column($result['rows'], 'uri'), 'hit-count desc, uri asc as tiebreak');
		$byUri = [];
		foreach( $result['rows'] as $row ) $byUri[$row['uri']] = $row;
		$this->assertEquals('Alpha Widget', $byUri['urn:alpha']['name'], 'general:name wins');
		$this->assertEquals('Beta thing', $byUri['urn:beta']['name'], 'dcterms:alternative labels print-log data');
		$this->assertNull($byUri['urn:gamma']['name'], 'unlabeled subject defers to the view fallback');
	}

	public function testMultipleWordsAreAndPerSubject() {
		$this->assertEquals(['urn:alpha'],
			array_column($this->run(['blo', 'brilliant'])['rows'], 'uri'),
			'both words must live on the subject (not necessarily one statement)');
		$this->assertEquals(0, $this->run(['blo', 'nowhere'])['total']);
		$this->assertEquals([], $this->run([])['rows'], 'no searchable words short-circuits');
	}

	public function testSnippetsEscapeMarkAndNamePredicates() {
		$result = $this->run(['blo']);
		$byUri = [];
		foreach( $result['rows'] as $row ) $byUri[$row['uri']] = $row;
		$alpha = $byUri['urn:alpha']['snippets'];
		$this->assertTrue(count($alpha) === 2, 'both matching statements snippeted');
		$this->assertTrue(strpos($alpha[0]['html'], '<mark>blo</mark>') !== false, 'match wrapped');
		$this->assertTrue(strpos($alpha[0]['html'], 'brilliant') !== false, 'context around match');
		$this->assertEquals(TOGoS_TS1010_Parts::RDFS_COMMENT, $alpha[0]['pred'], 'predicate travels for the chip');
		$gamma = $byUri['urn:gamma']['snippets'][0]['html'];
		$this->assertTrue(strpos($gamma, '<b>') === false, 'source HTML never emitted raw');
		$this->assertTrue(strpos($gamma, '&lt;b&gt;<mark>blo</mark>&lt;/b&gt;') !== false,
			'escaping happens before marking, not inside it');
	}

	public function testSnippetPrefersMultiWordStatements() {
		// Only urn:beta carries both words; its content statement matches
		// BOTH, the alternative-name statement just "beta".
		$result = $this->run(['blo', 'beta']);
		$this->assertEquals(['urn:beta'], array_column($result['rows'], 'uri'), 'AND narrows to one subject');
		$snips = $result['rows'][0]['snippets'];
		$this->assertEquals('http://rdfs.org/sioc/ns#content', $snips[0]['pred'],
			'the statement matching both words ranks above one matching only one');
	}

	public function testPaging() {
		$page1 = $this->run(['blo'], 0, 2);
		$this->assertEquals(3, $page1['total'], 'total spans pages');
		$this->assertEquals(['urn:alpha', 'urn:beta'], array_column($page1['rows'], 'uri'));
		$page2 = $this->run(['blo'], 2, 2);
		$this->assertEquals(['urn:gamma'], array_column($page2['rows'], 'uri'));
		$this->assertEquals([], $this->run(['blo'], 99, 2)['rows'], 'offset past total yields none');
	}
}
