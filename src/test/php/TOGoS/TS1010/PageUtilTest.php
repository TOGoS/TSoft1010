<?php

/**
 * Tests for the pure/static pieces of PageUtil (IDB-ref display primitives).
 *
 * @see TOGoS_TS1010_PageUtil
 */
class TOGoS_TS1010_PageUtilTest extends TOGoS_SimplerTest_TestCase
{
	public function testSplitPipelinePlain() {
		$this->assertEquals(['http://x/y.png', null],
			TOGoS_TS1010_PageUtil::splitPipeline('http://x/y.png'), 'no bar, no tail');
	}

	public function testSplitPipelineLiteralWithDatatype() {
		$this->assertEquals(['data:,42', 'xsd:integer'],
			TOGoS_TS1010_PageUtil::splitPipeline('data:,42|xsd:integer'), 'head is the only URI-shaped part');
	}

	public function testSplitPipelineMultiTail() {
		$this->assertEquals(['data:,x', 'a|b'],
			TOGoS_TS1010_PageUtil::splitPipeline('data:,x|a|b'), 'everything after the first bar is the tail');
	}

	public function testSplitPipelineEmptyTail() {
		$this->assertEquals(['data:,x', null],
			TOGoS_TS1010_PageUtil::splitPipeline('data:,x|'), 'trailing bar alone is not a pending tail');
	}

	public function testLiteralPopoverMarkup() {
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		$html = $pu->literalPopover("data:,two%20words|xsd:string");
		$this->assertTrue(strpos($html, 'popover="auto"') !== false, 'top-layer popover');
		$this->assertTrue(strpos($html, 'anchor-name:--lit-pop-1') !== false
			&& strpos($html, 'position-anchor:--lit-pop-1') !== false, 'paired anchor ids');
		$this->assertTrue(strpos($html, 'title="data:,two%20words|xsd:string"') !== false,
			'no-JS fallback carries the raw value on the trigger');
		$this->assertTrue(strpos($html, '<span class="pop-dec">two words</span>') !== false,
			'decoded full text in panel');
		$this->assertTrue(strpos($html, '<code>|xsd:string</code>') !== false, 'tail broken out');
		$again = $pu->literalPopover('data:,x');
		$this->assertTrue(strpos($again, 'lit-pop-2') !== false, 'per-instance unique ids');
	}

	public function testNiceHeadLinkRowsRender() {
		// Regression 2026-12-05: nested alternative-syntax if/else/endif
		// inside nice-head silently swallowed the url!=null link case
		// ("See also: ." with no anchor). Cases are now flat if/elseif/else.
		$reg = new TOGoS_TS1010_Registry(getcwd(), ['TOGETL_DB' => 'nope']);	// not touched
		$pu = new TOGoS_TS1010_PageUtil($reg);
		$blob = $pu->viewBlob('nice-head', [
			'uri' => 'urn:oid:x', 'count' => 1, 'typeLabel' => null, 'summary' => null,
			'fallbackType' => null, 'texts' => [], 'images' => [], 'downloads' => [],
			'statuses' => [
				['value' => 'done', 'time' => '2025-12-03', 'observation' => 'urn:obs1'],
				['value' => 'in-progress', 'time' => null, 'observation' => null],
				['value' => 'tabled', 'time' => null, 'observation' => null],
			],
			'links' => [], 'inboundByPredicate' => [], 'inboundCount' => 0,
			'obsoletedBy' => [['label' => 'p2119', 'url' => './about?uri=urn:oid:succ', 'pending' => null,
				'chain' => [['label' => 'p2119', 'url' => './about?uri=urn:oid:succ'], ['label' => 'p2120', 'url' => './about?uri=urn:oid:succ2']]]],
			'obsoletes' => [['label' => 'p2118', 'url' => './about?uri=urn:oid:pred', 'pending' => null]],
			'memberOf' => [['label' => 'p2310', 'url' => './about?uri=urn:oid:set', 'pending' => null]],
			'seeAlso' => [
				[['label' => 'p2140', 'url' => './about?uri=urn:oid:peer', 'pending' => null]][0],
				['label' => 'note', 'url' => null, 'pending' => null, 'ref' => 'data:,note'],
				['label' => 'bare', 'url' => null, 'pending' => null],
			],
		]);
		$html = (string)$blob;
		$this->assertTrue(strpos($html, 'class="status status-done"') !== false,
			'entity status chip carries the done tint (regression: chip stayed gray, class never applied here)');
		$this->assertTrue(strpos($html, 'class="status status-progress"') !== false, 'progress tinted span case');
		$this->assertTrue(strpos($html, '<span class="status"><span class="val">tabled') !== false,
			'tabled stays plain -- no class leaks onto it');
		$this->assertTrue(strpos($html, '<a href="./about?uri=urn:oid:set">p2310</a>') !== false,
			'memberOf anchor renders');
		$this->assertTrue(strpos($html, '<a href="./about?uri=urn:oid:peer">p2140</a>') !== false,
			'seeAlso url-set anchor renders (the bug case)');
		$this->assertTrue(strpos($html, 'lithover') !== false, 'url-null-with-ref gets popover');
		$this->assertTrue(strpos($html, '<span class="literal">bare</span>') !== false,
			'url-null gets literal span');
		$this->assertTrue(strpos($html, 'p2140</a>,') !== false, 'comma separator follows first seeAlso link');
		$this->assertTrue(strpos($html, '<strong class="obs-label">Obsoleted by:</strong> <a href="./about?uri=urn:oid:succ">p2119</a>') !== false,
			'obsoleted-by renders emphasized in the meta line');
		$this->assertTrue(strpos($html, '<li>See also: <a href="./about?uri=urn:oid:peer">p2140</a>') !== false,
			'see-also moved into meta as its own list item');
		$this->assertTrue(strpos($html, '<ul class="meta">') !== false, 'meta line is a list');
		$this->assertTrue(strpos($html, '<li>Obsoletes: <a href="./about?uri=urn:oid:pred">p2118</a></li>') !== false,
			'obsoletes renders as a meta item');
		$this->assertTrue(strpos($html, '<p>Member of: <a href="./about?uri=urn:oid:set">p2310</a></p>') !== false,
			'member-of remains a row below the band');
		$this->assertTrue(strpos($html, 'p2119</a><span class="obs-arrow">&#8594;</span><a href="./about?uri=urn:oid:succ2">p2120</a>') !== false,
			'chain renders with arrow between successors');
	}

	public function testViewTemplatesNoHtmlModeControlKeywords() {
		// token_get_all() catches the bug CLASS: an `else:`/`endif`/`elseif(`
		// that landed in inline HTML (after a close-tag) is printed as text and
		// silently drops the branch, instead of parsing as PHP.
		$dir = dirname(__DIR__, 5) . '/src/views/php';
		foreach( glob($dir.'/*.php') as $file ) {
			foreach( token_get_all(file_get_contents($file)) as $token ) {
				if( !is_array($token) || token_name($token[0]) !== 'T_INLINE_HTML' ) continue;
				$this->assertTrue(!preg_match('/(^|\n)\s*(else|elseif|endif|endforeach)\b/', $token[1]),
					'HTML-mode control keyword in '.$file.': '.trim(substr($token[1], 0, 60)));
			}
		}
	}

	public function testEmitSectionPair() {
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		ob_start();
		$pu->emitSectionStart('Things', true, 2);
		echo '<i>body</i>';
		$pu->emitSectionEnd();
		$pu->emitSectionStart('Hidden', false);
		$pu->emitSectionEnd();
		$out = ob_get_clean();
		$this->assertTrue(strpos($out, '<details class="sect" open><summary><h2 class="section-h">Things'
			.' <span class="muted">(2)</span></h2></summary><i>body</i></details>') !== false,
			'open section with count and streamed body');
		$this->assertTrue(strpos($out, '<details class="sect"><summary><h2 class="section-h">Hidden</h2></summary></details>') !== false,
			'collapsed section renders without the open attribute, no count');
	}
	public function testAboutUrlFormsAndPunctuationPreservation() {
		$U = 'urn:oid:1.3.6.1.4.1.44868.260.202280';
		// default (and explicit 'path') form
		$pu = new TOGoS_TS1010_PageUtil(
			new TOGoS_TS1010_Registry('/nonexistent-root', ['TOGETL_URL_FORM' => 'path']));
		$this->assertEquals('./about/urn:oid:1.3.6.1.4.1.44868.260.202280',
			$pu->aboutUrl($U), 'path form, colons literal');
		$this->assertEquals('./about/urn:oid:1.3.6.1.4.1.44868.260.202280?view=statements',
			$pu->aboutUrl($U, 'statements'), 'view rides as query on the path form');
		// query fallback form also preserves colons
		$pq = new TOGoS_TS1010_PageUtil(
			new TOGoS_TS1010_Registry('/nonexistent-root', ['TOGETL_URL_FORM' => 'query']));
		$this->assertEquals('./about?uri=urn:oid:1.3.6.1.4.1.44868.260.202280',
			$pq->aboutUrl($U), 'query form, colons literal');
		$this->assertEquals('./about?uri=urn:x&view=statements',
			$pq->aboutUrl('urn:x', 'statements'), 'query form carries both params');
		// per-embedding-context minimal escaping
		$this->assertEquals('http:%2F%2Fx%2Fy',
			TOGoS_TS1010_PageUtil::minimallyUriEncodePathComponent('http://x/y'),
			'path component: slashes escape (they would end the segment), colon stays');
		$this->assertEquals('http://x/y',
			TOGoS_TS1010_PageUtil::minimallyUriEncodeQsValue('http://x/y'),
			'query value: slashes are pure data, released');
		$this->assertEquals('a%26b%3Dc%23d%3Fe',
			TOGoS_TS1010_PageUtil::minimallyUriEncodeQsValue('a&b=c#d?e'),
			'pair grammar and fragment stay escaped');
		$this->assertEquals('tag:n,x:y',
			TOGoS_TS1010_PageUtil::minimallyUriEncodePathComponent('tag:n,x:y'),
			'colons and commas literal in both contexts');
		$this->assertEquals('a%20b', TOGoS_TS1010_PageUtil::minimallyUriEncodePathComponent('a b'),
			'space escapes');
		$this->assertEquals('a%252Cb', TOGoS_TS1010_PageUtil::minimallyUriEncodePathComponent('a%2Cb'),
			'a percent that is part of the URI escapes too, so one decode round-trips it');
		// the query-form about URL uses the value encoder end to end
		$this->assertEquals('./about?uri=http://x/y',
			$pq->aboutUrl('http://x/y'), 'query form carries slashes literally');
	}

	public function testOxfordize() {
		$this->assertEquals('', TOGoS_TS1010_PageUtil::oxfordize('and', []), 'empty list, empty string');
		$this->assertEquals('Solo', TOGoS_TS1010_PageUtil::oxfordize('and', ['Solo']),
			'no operator word for one');
		$this->assertEquals('A & B', TOGoS_TS1010_PageUtil::oxfordize('&', ['A', 'B']),
			'two items, no comma');
		$this->assertEquals('A, B, & C', TOGoS_TS1010_PageUtil::oxfordize('&', ['A', 'B', 'C']),
			'Oxford comma before the operator word');
		$this->assertEquals('A, B, C, and D', TOGoS_TS1010_PageUtil::oxfordize('and', ['A', 'B', 'C', 'D']),
			'the comma generalizes past three');
	}

	public function testExpandShorthandUri() {
		// display-prefix branch
		$this->assertEquals('tag:nuke24.net,2026-11:notes:20220804',
			TOGoS_TS1010_PageUtil::expandShorthandUri('note:20220804'), 'notes slug round-trips');
		$this->assertEquals('tag:nuke24.net,2026-11:togetl:document-imports:dffe983fece311ce',
			TOGoS_TS1010_PageUtil::expandShorthandUri('import:dffe983fece311ce'), 'git-style import ids');
		$this->assertEquals('urn:oid:1.3.6.1.4.1.44868.260.400075',
			TOGoS_TS1010_PageUtil::expandShorthandUri('WSITEM-400075'), 'workshop prefix + digits');
		$this->assertEquals('http://www.w3.org/2000/01/rdf-schema#comment',
			TOGoS_TS1010_PageUtil::expandShorthandUri('rdfs:comment'), 'fragment-form namespaces');
		$this->assertEquals('tag:nuke24.net,2026-11:notes:X',
			TOGoS_TS1010_PageUtil::expandShorthandUri('NOTE:X'),
			'prefix case-insensitive, slug case preserved');
		// numeric ID-arc branch
		$this->assertEquals('urn:oid:1.3.6.1.4.1.44868.260.400075',
			TOGoS_TS1010_PageUtil::expandShorthandUri('wsproject-400075'),
			'any WS-family prefix shares the workshop base');
		$this->assertEquals('urn:oid:1.3.6.1.4.1.44868.262.45',
			TOGoS_TS1010_PageUtil::expandShorthandUri('JARSB-45'), 'pickling jars are their own arc');
		$this->assertEquals(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'613',
			TOGoS_TS1010_PageUtil::expandShorthandUri('bt013'), '600 offset, inverse of partIdName');
		$this->assertEquals(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'523',
			TOGoS_TS1010_PageUtil::expandShorthandUri('gfm023'), '500 offset');
		$this->assertEquals(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'1734',
			TOGoS_TS1010_PageUtil::expandShorthandUri('p1734'), 'bare p needs 1000+');
		// refusals: ambiguous or not shorthand at all
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri('p123'), 'sub-1000 p stays ambiguous');
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri('20260429'), 'bare digits stay ambiguous');
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri('plain prose'),
			'prose is not shorthand');
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri(''), 'empty stays null');
		// out-of-range spellings alias OTHER entities without the
		// parsePartIdName round-trip check (gfm123/.623 is bt023's URI, etc)
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri('gfm123'), 'gfm123 -> bt023 alias refused');
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri('gfm999'), 'gfm999 -> p1499 alias refused');
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri('bt250'), 'bt250 -> unassigned 850 refused');
		$this->assertNull(TOGoS_TS1010_PageUtil::expandShorthandUri('p01234'), 'leading zeros are not canonical');
		// absolute URIs expand to themselves (pasted full URIs promote)
		$this->assertEquals('urn:oid:1.3.6.1.4.1.44868.265.750',
			TOGoS_TS1010_PageUtil::expandShorthandUri('urn:oid:1.3.6.1.4.1.44868.265.750'),
			'unassigned-range URI round-trips via identity');
		$this->assertEquals('tag:nuke24.net,2026-11:thingies:anchor:x',
			TOGoS_TS1010_PageUtil::expandShorthandUri('tag:nuke24.net,2026-11:thingies:anchor:x'),
			'absolute URIs are their own long form');
	}

	public function testShortUriRoundTripsThroughExpand() {
		// The invariant expandShorthandUri's docblock claims for ALL
		// display output: expand(shortRef(x)) === x, over real corpus
		// subjects (abbreviated, part-range, unshortened, and raw URIs).
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		$samples = [
			'urn:oid:1.3.6.1.4.1.44868.260.400075', // WSITEM-
			'tag:nuke24.net,2026-11:notes:20220804', // note:
			'tag:nuke24.net,2026-11:togetl:document-imports:abcd1234abcd1234', // import:
			'urn:oid:1.3.6.1.4.1.44868.265.613', // bt013
			'urn:oid:1.3.6.1.4.1.44868.265.523', // gfm023
			'urn:oid:1.3.6.1.4.1.44868.265.1148', // p1148
			'urn:oid:1.3.6.1.4.1.44868.265.750', // unassigned: passes through
			'http://ns.nuke24.net/Something/', // no prefix: passes through
			'tag:nuke24.net,2026-11:togetl:sources:Projects', // togetl:
		];
		foreach( $samples as $uri ) {
			$short = $pu->shortRef($uri);
			$this->assertSame($uri, TOGoS_TS1010_PageUtil::expandShorthandUri($short),
				"expand reverses shortRef for {$short}");
		}
	}

	public function testDisplayUriUsesTypeFamilies() {
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		$U = 'urn:oid:1.3.6.1.4.1.44868.260.';
		$W = TOGoS_TS1010_Parts::WORK;	// workshop:, post 2026-12 vocab split
		$this->assertEquals('WSPROJECT-201721', $pu->displayRef($U.'201721', [$W.'Project']));
		$this->assertEquals('WSTASK-61', $pu->displayRef($U.'61', [$W.'Task']));
		$this->assertEquals('WSORDER-100640', $pu->displayRef($U.'100640', [$W.'Order']));
		$this->assertEquals('WSBATCH-5', $pu->displayRef($U.'5', [$W.'ItemBatch']), 'ItemBatch shares the batch family');
		$this->assertEquals('WSEVENT-400001', $pu->displayRef($U.'400001', [$W.'CoatApplication']));
		$this->assertEquals('WSPROJECT-3', $pu->displayRef($U.'3', [$W.'StainedItem', $W.'Project']),
			'types scan until one carries a family');
		$this->assertEquals('WSITEM-400050', $pu->displayRef($U.'400050', [$W.'Organism']),
			'known type, no family: falls back');
		$this->assertEquals('WSITEM-7', $pu->displayRef($U.'7'), 'no types loaded: falls back');
		$this->assertEquals('bt013', $pu->displayRef(TOGoS_TS1010_PageUtil::PARTS_OID_ROOT.'613', [$W.'Project']),
			'non-workshop URIs are untouched by types');
		$this->assertEquals('WSITEM-400050#p180', $pu->displayRef($U.'400050#p180', [$W.'Project']),
			'page fragments are not pure digits; shortRef handles them');
	}

	public function testPrintLogDisplayPrefixes() {
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		$this->assertEquals('print:20231027T2200-KM',
			$pu->shortRef('tag:nuke24.net,2026-11:prints:20231027T2200-KM'), 'print event IDs stay compact');
		$this->assertEquals('anchor:bt009c',
			$pu->shortRef('tag:nuke24.net,2026-11:thingies:anchor:bt009c'), 'anchor IDs');
		$this->assertEquals('note:20230729-TGA53H',
			$pu->shortRef('tag:nuke24.net,2026-11:notes:20230729-TGA53H'), 'log entry IDs');
		$this->assertEquals('workshop:gcodeRef',
			$pu->shortRef('tag:nuke24.net,2026-11:workshop:gcodeRef'), 'workshop predicates');
		$this->assertEquals('import:dffe983fece311ce',
			$pu->shortRef('tag:nuke24.net,2026-11:togetl:document-imports:dffe983fece311ce'),
			'import ids abbreviated git-style (beats the generic togetl: prefix)');
		$this->assertEquals('dcterms:description',
			$pu->shortRef('http://purl.org/dc/terms/description'), 'prose predicates compress');
		$this->assertEquals('dc:title',
			$pu->shortRef('http://purl.org/dc/elements/1.1/title'), 'legacy dc elements too');
		$this->assertEquals('sioc:content',
			$pu->shortRef('http://rdfs.org/sioc/ns#content'), 'sioc body text');
		$this->assertEquals('sosa:resultTime',
			$pu->shortRef('http://www.w3.org/ns/sosa/resultTime'), 'event vocab (path form)');
		$this->assertEquals('prov:wasGeneratedBy',
			$pu->shortRef('http://www.w3.org/ns/prov#wasGeneratedBy'), 'prov vocab (fragment form)');
	}

	public function testPartIdNameRanges() {
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		$R = 'urn:oid:1.3.6.1.4.1.44868.265.';
		$this->assertEquals('p1148', $pu->shortRef($R.'1148'), 'p for 1000+');
		$this->assertEquals('bt013', $pu->shortRef($R.'613'), '613 -> bt013 per spec example');
		$this->assertEquals('gfm023', $pu->shortRef($R.'523'), '5xx -> gfm');
		$this->assertEquals('bt000', $pu->shortRef($R.'600'), 'range base pads to 000');
		$this->assertEquals($R.'750', $pu->shortRef($R.'750'), 'unassigned 7xx stays full URI');
		$this->assertEquals($R.'499', $pu->shortRef($R.'499'), 'p below 1000 disallowed: no invented name');
		$this->assertEquals($R.'613x', $pu->shortRef($R.'613x'), 'non-numeric tail untouched');
	}

	public function testLegacyTypoEnterpriseStaysVisible() {
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		$legacy = 'urn:oid:1.3.6.1.4.1.44848.265.1148';
		$this->assertEquals($legacy, $pu->shortRef($legacy),
			'typo-enterprise data gets NO abbreviation -- stale imports stay obvious');
	}

	public function testMediaTypeOf() {
		$P = 'TOGoS_TS1010_PageUtil';
		$this->assertEquals('image/png', $P::mediaTypeOf('data:image/png;base64,iVBOR'),
			'base64 keeps its declared type (specified is specified)');
		$this->assertTrue($P::mediaIsBase64('data:text/plain;charset=utf8;base64,SGk='),
			'base64 detected anywhere in the parameter list');
		$this->assertFalse($P::mediaIsBase64('data:text/plain,hi'), 'plain is not base64');
		$this->assertNull(TOGoS_TS1010_PageUtil::mediaTypeOf('data:,hello'), 'empty slot is no type');
		$this->assertEquals('text/markdown',
			TOGoS_TS1010_PageUtil::mediaTypeOf('data:text/markdown,hi'), 'embedded type read');
		$this->assertNull(TOGoS_TS1010_PageUtil::mediaTypeOf('urn:x'), 'non-data has no slot');
		$this->assertNull(TOGoS_TS1010_PageUtil::mediaTypeOf('data:nocomma'), 'malformed, no comma');
	}

	public function testLiteralTextKeepsEncodedBars() {
		// %7C must survive: the split happens on raw bars before decoding, so a
		// pipe *inside* the value is content, not structure.
		$this->assertEquals('a|b', TOGoS_TS1010_PageUtil::literalText('data:,a%7Cb'),
			'percent-encoded bar is literal text');
		$this->assertEquals('ab', TOGoS_TS1010_PageUtil::literalText('data:,ab|xsd:string'),
			'raw bar ends the value');
	}

	public function testLiteralTextTrimsTrailingWhitespace() {
		$this->assertEquals('thin.', TOGoS_TS1010_PageUtil::literalText('data:,thin.%0A%20'),
			'trailing newline/space stripped so the closing quote stays inline');
		$this->assertEquals("a\nb", TOGoS_TS1010_PageUtil::literalText('data:,a%0Ab%0A'),
			'interior newlines kept; only the tail is trimmed');
	}

	public function testUrlDefaultsToRelative() {
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'));
		$this->assertEquals('./parts', $pu->url('/parts'), 'dot-relative: resolves against the current directory');
		$this->assertEquals('./about?uri=x%20y', $pu->url('/about', ['uri' => 'x y']), 'query appended');
		$this->assertEquals('./about?uri=a%2Fb%23c', $pu->url('/about', ['uri' => 'a/b#c']), 'RFC3986-encodes');
	}

	public function testUrlUsesBasePathConstructionParam() {
		// basePath is a per-instance PageUtil param (composer-supplied,
		// entry-point-derived), never a request or deployment value.
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'),
			['basePath' => '../']);
		$this->assertEquals('../parts', $pu->url('/parts'), 'one directory deep');
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'),
			['basePath' => '/app']);
		$this->assertEquals('/app/parts', $pu->url('/parts'), 'absolute mount normalizes its slash');
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry('/nonexistent-root'),
			['basePath' => '']);
		$this->assertEquals('./parts', $pu->url('/parts'), 'empty param = the relative default');
	}

	public function testRootRelativeBasePathDerivation() {
		$rp = 'TOGoS_TS1010_Router::rootRelativeBasePath';
		$this->assertEquals('./', $rp('/'), 'root');
		$this->assertEquals('./', $rp('/parts'), 'root-level page');
		$this->assertEquals('./', $rp('/parts?uri=x'), 'query ignored');
		$this->assertEquals('../', $rp('/foo/'), 'directory page one deep');
		$this->assertEquals('../', $rp('/foo/bar'), 'file page one deep');
		$this->assertEquals('../../', $rp('/a/b/c'), 'two deep');
	}

	public function testQueryCannotOverrideFrameworkHandle() {
		// (historical): fortify must always bind $PU to the real PageUtil.
		$pu = new TOGoS_TS1010_PageUtil(new TOGoS_TS1010_Registry(dirname(__DIR__, 5)));
		$blob = $pu->viewBlob('all-statements',
			['thisUri' => 'x', 'outgoing' => [], 'incoming' => [], 'PU' => 'hijack']);
		$body = (string)$blob;
		$this->assertTrue(strpos($body, 'No statements involve this URI') !== false,
			'rendered despite a PU-clobber attempt');
	}
}
