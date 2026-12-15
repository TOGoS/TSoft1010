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
		// named things for exact-match promotion (workshop + part arcs)
		$R = TOGoS_TS1010_PageUtil::PARTS_OID_ROOT;
		$ins->execute([$S,'L8','urn:oid:1.3.6.1.4.1.44868.260.400075',$W.'status','data:,retired']);
		$ins->execute([$S,'L9',$R.'613',$G.'shortDescription','data:,barrel adapter']);
		// literal LIKE metacharacters in text (escape-character regression);
		// deliberately free of the other fixtures' blo/alpha/beta words.
		$ins->execute([$S,'L10','urn:pct',$G.'shortDescription','data:,100%%20tub%20a_b']);
		$ins->execute([$S,'L11','urn:axb',$G.'shortDescription','data:,axb decoy 100x']);
		$ins->execute([$S,'L12','urn:amps',$G.'name','data:,Tools%20%26%20gear']);
		// a display-form-addressable subject (shortUri -> 'note:20220804')
		$ins->execute([$S,'L13','tag:nuke24.net,2026-11:notes:20220804',$W.'status','data:,done']);
		unset($pdo);
	}

	protected function tearDown() {
		@unlink($this->dbPath);
		@rmdir($this->dir);
	}

	private function searchRun( array $words, $offset = 0, $limit = TOGoS_TS1010_Search::PAGE_SIZE,
			array $exclude = [] ) {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $this->dbPath]);
		return TOGoS_TS1010_Search::run(
			new TOGoS_TS1010_PageUtil($reg), $reg->database,
			TOGoS_TS1010_Filter_SearchWords::fromStrings($words), $offset, $limit, $exclude);
	}

	private function searchExact( array $words, $text ) {
		$reg = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $this->dbPath]);
		return TOGoS_TS1010_Search::exactMatches(
			$reg->database, TOGoS_TS1010_Filter_SearchWords::fromStrings($words), $text);
	}

	public function testShorthandIriForms() {
		$this->assertEquals('urn:oid:1.3.6.1.4.1.44868.260.400075',
			TOGoS_TS1010_Search::shorthandIri('wsproject-400075'),
			'any WS-family prefix shares the workshop base');
		$this->assertEquals('urn:oid:1.3.6.1.4.1.44868.262.45',
			TOGoS_TS1010_Search::shorthandIri('JARSB-45'), 'pickling jars are their own arc');
		$this->assertEquals(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'613',
			TOGoS_TS1010_Search::shorthandIri('bt013'), '600 offset, inverse of partIdName');
		$this->assertEquals(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'523',
			TOGoS_TS1010_Search::shorthandIri('gfm023'), '500 offset');
		$this->assertEquals(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'1734',
			TOGoS_TS1010_Search::shorthandIri('p1734'), 'bare p needs 1000+');
		$this->assertNull(TOGoS_TS1010_Search::shorthandIri('p123'), 'sub-1000 p stays ambiguous');
		$this->assertNull(TOGoS_TS1010_Search::shorthandIri('widget'), 'prose is not ID-shaped');
		$this->assertNull(TOGoS_TS1010_Search::shorthandIri('20260429'), 'bare digits stay ambiguous');
	}

	public function testExactMatchesPromoteNamedThings() {
		$this->assertEquals(['urn:oid:1.3.6.1.4.1.44868.260.400075'],
			$this->searchExact(['wsproject-400075'], 'WSPROJECT-400075'),
			'off-display WS spelling still resolves');
		$this->assertEquals([TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'613'],
			$this->searchExact(['bt013'], 'bt013'),
			'part shorthand inverts through parsePartIdName');
		$this->assertEquals(['tag:nuke24.net,2026-11:notes:20220804'],
			$this->searchExact(['note:20220804'], 'note:20220804'),
			'display form expands to its long URI (A4: parse, not scan)');
		$this->assertEquals([], $this->searchExact(['wsitem-999999'], 'WSITEM-999999'),
			'well-formed but unloaded IDs are not promoted');
		$this->assertEquals(['urn:alpha'], $this->searchExact(['alpha', 'widget'], 'Alpha Widget'),
			'whole-query identity match promotes its subject');
	}

	public function testRankingIdentityAndOrder() {
		$result = $this->searchRun(['blo']);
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
			array_column($this->searchRun(['blo', 'brilliant'])['rows'], 'uri'),
			'both words must live on the subject (not necessarily one statement)');
		$this->assertEquals(0, $this->searchRun(['blo', 'nowhere'])['total']);
		$this->assertEquals([], $this->searchRun([])['rows'], 'no searchable words short-circuits');
	}

	public function testSnippetsEscapeMarkAndNamePredicates() {
		$result = $this->searchRun(['blo']);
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
		$result = $this->searchRun(['blo', 'beta']);
		$this->assertEquals(['urn:beta'], array_column($result['rows'], 'uri'), 'AND narrows to one subject');
		$snips = $result['rows'][0]['snippets'];
		$this->assertEquals('http://rdfs.org/sioc/ns#content', $snips[0]['pred'],
			'the statement matching both words ranks above one matching only one');
	}

	public function testExcludeKeepsExactSubjectsOutOfTheMentionList() {
		// urn:alpha is exactly named 'Alpha Widget' AND textually matches it.
		$this->assertEquals(['urn:alpha'],
			array_column($this->searchRun(['alpha', 'widget'])['rows'], 'uri'),
			'in the list before exclusion');
		$excluded = $this->searchRun(['alpha', 'widget'], 0, TOGoS_TS1010_Search::PAGE_SIZE, ['urn:alpha']);
		$this->assertEquals(0, $excluded['total'], 'count drops with the exclusion, not just the rows');
		$this->assertEquals([], $excluded['rows']);
		// Multi-page honesty: beta excluded, others remain and total adjusts.
		$all = $this->searchRun(['blo']);
		$minus = $this->searchRun(['blo'], 0, TOGoS_TS1010_Search::PAGE_SIZE, ['urn:beta']);
		$this->assertEquals($all['total'] - 1, $minus['total']);
		$this->assertFalse(in_array('urn:beta', array_column($minus['rows'], 'uri'), true));
	}

	public function testLikeMetaCharactersEscapedConsistently() {
		$hits = $this->searchRun(['100%']);
		$this->assertEquals(1, $hits['total'], 'literal percent matches literal text only');
		$this->assertEquals(['urn:pct'], array_column($hits['rows'], 'uri'),
			'rank agrees with count (the ESCAPE-clause regression)');
		$this->assertEquals(['urn:pct'],
			array_column($this->searchRun(['a_b'])['rows'], 'uri'),
			'underscore stays literal: the axb decoy must not match');
		$this->assertEquals(['urn:amps', 'urn:gamma'],
			array_column($this->searchRun(['&'])['rows'], 'uri'),
			'& is the escape char: matches only literal ampersands (two fixtures), never as a wildcard');
	}

	public function testPaging() {
		$page1 = $this->searchRun(['blo'], 0, 2);
		$this->assertEquals(3, $page1['total'], 'total spans pages');
		$this->assertEquals(['urn:alpha', 'urn:beta'], array_column($page1['rows'], 'uri'));
		$page2 = $this->searchRun(['blo'], 2, 2);
		$this->assertEquals(['urn:gamma'], array_column($page2['rows'], 'uri'));
		$this->assertEquals([], $this->searchRun(['blo'], 99, 2)['rows'], 'offset past total yields none');
	}
}
