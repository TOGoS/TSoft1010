<?php

/**
 * Tests for description flavor detection and HTML rendering.
 *
 * detect() (pure heuristic) and the plain/html paths are hand-rolled; the
 * markdown/org paths delegate to togos/tsoft1009, so the block-level assertions
 * here describe that emitter's real output (e.g. <section> around headings,
 * pretty-printed lists), not a hand-written format.
 *
 * @see TOGoS_TS1010_DescriptionFormatter
 */
class TOGoS_TS1010_DescriptionFormatterTest extends TOGoS_SimplerTest_TestCase
{
	private function assertContainsText( $needle, $haystack, $message = '' ) {
		$this->assertTrue(strpos($haystack, $needle) !== false,
			"$message: expected to find ".var_export($needle, true)." in ".var_export($haystack, true));
	}

	private function assertLacksText( $needle, $haystack, $message = '' ) {
		$this->assertTrue(strpos($haystack, $needle) === false,
			"$message: did not expect ".var_export($needle, true)." in ".var_export($haystack, true));
	}

	public function testDetectHtml() {
		$this->assertEquals('text/html',
			TOGoS_TS1010_DescriptionFormatter::detect('<p>hi</p>'), 'leading angle bracket');
	}

	public function testDetectOrg() {
		$this->assertEquals('text/org',
			TOGoS_TS1010_DescriptionFormatter::detect("* Heading\nbody"), 'org headline');
		$this->assertEquals('text/org',
			TOGoS_TS1010_DescriptionFormatter::detect('see [[file:x][this]]'), 'org link syntax');
	}

	public function testDetectMarkdown() {
		$D = 'TOGoS_TS1010_DescriptionFormatter::detect';
		// Rule 1b: a bare '#' is ambiguous between Org comment and md heading
		// -> Org. Real, unambiguous md tells still say markdown.
		$this->assertEquals('text/org', $D('# Heading'), 'bare hash: ambiguous -> org');
		$this->assertEquals('text/markdown', $D('![alt](http://x/y.png)'), 'image syntax: md tell');
		$this->assertEquals('text/markdown', $D("## H\n\n[x](y)\n"), 'unmistakably md -> markdown');
	}

	public function testDetectDefaults() {
		$D = 'TOGoS_TS1010_DescriptionFormatter::detect';
		$this->assertEquals('text/plain', $D(''), 'empty is plain');
		// Rule 3 (architect decision process 2026-12-04): no tells, not
		// preformatted -> DEFAULT ORG (not the library's markdown default).
		$this->assertEquals('text/org', $D('a simple square block'), 'featureless -> org');
		$this->assertEquals('text/org', $D('the *very* thin walls'), 'bare emphasis: no tell -> org');
	}

	public function testDialectTellsFlowNoStructureVetoes() {
		$DF = 'TOGoS_TS1010_DescriptionFormatter';
		// Diary stamps and quotes are dialect TELLS, not preformatting
		// (architect 2026-12-04, final): dense logs classify Org and FLOW --
		// real org export does the same to consecutive lines. The old
		// density veto to plain was a caller invention, withdrawn.
		$this->assertEquals('text/org',
			$DF::detect("[2019-07-12T09:58]--[10:01]\n[2019-07-12T10:16] - wiped\n"),
			'dense diary: org tell -> org (flows, accepted)');
		$this->assertEquals('text/markdown',
			$DF::detect("> Dries in 25 minutes\n> For wood & more\n"),
			'quotes are md tells -> markdown (flow, visible >)');
		// Trust-the-library round (2026-12-04): shapes both parsers RENDER
		// flow out of the veto and take the dialect verdict.
		$this->assertEquals('text/org', $DF::detect("1. wash\n2. dry\n3. store\n"),
			'ordered list renders as a list, not literal dots');
		$this->assertEquals('text/org', $DF::detect("| A | B |\n| 1 | 2 |\n"),
			'bare pipe table renders as a table, not literal pipes');
		$html = $DF::toHtml("| A | B |\n| 1 | 2 |\n");
		$this->assertContainsText('<table>', $html, 'and actually renders one');
		// Density gate (joelets mystery 2026-12-04): ONE timestamp line among
		// prose paragraphs is an addendum, not an activity log -- the Org
		// verdict flows it instead of a presence-based PLAIN veto.
		$this->assertEquals('text/org', $DF::detect(
			"The plants look sad,\nI suspect insufficient watering.\n\n"
			."WSITEM-400078 is dead.\n\n"
			."[2026-10-27T17:10]: Okay, I sprayed peroxide,\nbut they need a change of scenery.\n"),
			'sparse timestamp among prose: dialect verdict wins');
		// But distinctive dialect markers do upgrade.
		$this->assertEquals('text/org',
			$DF::detect("#+begin_quote\nquoted\n#+end_quote\n"), 'org literal block');
		$this->assertEquals('text/markdown',
			$DF::detect("Count\n\n| A | B |\n|---|---|\n| 1 | 2 |\n"), 'md pipe table');
		$html = $DF::toHtml("| Item | Len |\n|------+-----|\n| rod  | 4in |\n");
		$this->assertContainsText('<table>', $html, 'org plus-separator table renders');
	}

	public function testDeclaredTypeWins() {
		// detect() would call this plain; declaring markdown must parse it rich.
		$this->assertContainsText('<strong>bold</strong>',
			TOGoS_TS1010_DescriptionFormatter::toHtml('**bold**', 'text/markdown'),
			'declared markdown renders');
		$this->assertContainsText('&lt;script&gt;',
			TOGoS_TS1010_DescriptionFormatter::toHtml('<script>', 'text/plain'),
			'declared plain escapes the html');
	}

	public function testPlainEscapesAndBreaks() {
		$this->assertEquals('a&lt;b<br>'."\nc",
			TOGoS_TS1010_DescriptionFormatter::toHtml("a<b\nc", 'text/plain'),
			'escaped with line breaks');
	}

	public function testHtmlPassthrough() {
		$this->assertEquals('<b>hi</b>',
			TOGoS_TS1010_DescriptionFormatter::toHtml('<b>hi</b>', 'text/html'),
			'declared html passes through (TODO: sanitize)');
	}

	public function testMarkdownBlocks() {
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml("# T\n- one\n- two", 'text/markdown');
		$this->assertContainsText('<h1>T</h1>', $html, 'heading');
		$this->assertContainsText('<li>one</li>', $html, 'list item');
		$this->assertContainsText('<li>two</li>', $html, 'list item');
		$this->assertContainsText('<ul>', $html, 'list start');
	}

	public function testMarkdownEmphasis() {
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml('The walls are *very* thin.', 'text/markdown');
		$this->assertContainsText('<em>very</em>', $html, 'single-star emphasis');
	}

	public function testOrgHeadlineSection() {
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml("* Head\nbody", 'text/org');
		$this->assertContainsText('<h1>Head</h1>', $html, 'org headline becomes heading');
		$this->assertContainsText('body', $html, 'body text kept');
	}

	public function testPipeTableRenders() {
		// The big stopgap-era win: tables were unparseable by regex.
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml("| A | B |\n|---|---|\n| 1 | 2 |", 'text/markdown');
		$this->assertContainsText('<table>', $html, 'table element emitted');
		$this->assertContainsText('<td>1</td>', $html, 'cell content');
	}

	public function testMarkdownLinkSafety() {
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml('[ok](http://x/y)', 'text/markdown');
		$this->assertContainsText('<a href="http://x/y">ok</a>', $html, 'safe link kept');

		// Script URLs park: anchor survives with the label, the live href is
		// gone, the original stays visible-but-inert in data-naughty-href.
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml('[bad](javascript:alert(1))', 'text/markdown');
		$this->assertLacksText('<a href="javascript', $html, 'no live script href (note: bare href="javascript would also match inside the parked data-naughty-href attribute)');
		$this->assertContainsText('data-naughty-href="javascript:alert(1)', $html, 'original parked as naughty attr');
		$this->assertContainsText('bad</a>', $html, 'label preserved');

		// data: stays live by policy (browsers block top-level data: nav).
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml('[x](data:,hi)', 'text/markdown');
		$this->assertContainsText('<a href="data:,hi">x</a>', $html, 'data: link kept live');
	}

	public function testImageRendering() {
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml('![pic](http://x/y.png)', 'text/markdown');
		$this->assertContainsText('src="http://x/y.png"', $html, 'image src kept');
		$this->assertContainsText('alt="pic"', $html, 'alt text');
	}

	public function testOrgLinks() {
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml('[[http://x/y][label]]', 'text/org');
		$this->assertContainsText('<a href="http://x/y">label</a>', $html, 'labeled org link');
		$html = TOGoS_TS1010_DescriptionFormatter::toHtml('[[http://x/y]]', 'text/org');
		$this->assertContainsText('<a href="http://x/y">http://x/y</a>', $html, 'bare org link');
	}

	public function testTaskItemsEmitCheckboxAttribute() {
		// base.css styles li[data-checkbox] as a little box showing the
		// marker character verbatim; this pins the tsoft1009 contract
		// (attribute name, class, values passed through) the CSS relies on.
		$html = TOGoS_TS1010_DescriptionFormatter::toHtmlRef(
			'data:text/markdown,-%20%5Bx%5D%20alpha%0A-%20%5BX%5D%20bravo%0A-%20%5B%20%5D%20charlie%0A-%20plain%20item',
			null, 'x');
		$this->assertContainsText('class="task" data-checkbox="x"', $html, 'lowercase x verbatim');
		$this->assertContainsText('class="task" data-checkbox="X"', $html, 'uppercase X verbatim');
		$this->assertContainsText('class="task" data-checkbox=" "', $html, 'a space is still a marker');
		$this->assertEquals(3, substr_count($html, 'data-checkbox'), 'plain item gets no box');
	}

	public function testUriMediaTypeBeatsFallbackAndDetection() {
		// The data: URI's own slot is the authoritative declaration.
		$this->assertContainsText('<strong>bold</strong>', TOGoS_TS1010_DescriptionFormatter::toHtmlRef(
			'data:text/markdown,**bold**', null, 'x'), 'embedded markdown type parsed');
		$this->assertContainsText('<strong>bold</strong>', TOGoS_TS1010_DescriptionFormatter::toHtmlRef(
			'data:text/markdown,**bold**', 'text/plain', 'x'), 'embedded type outranks fallback');
		$this->assertContainsText('<strong>bold</strong>', TOGoS_TS1010_DescriptionFormatter::toHtmlRef(
			'data:,**bold**', 'text/markdown', 'x'), 'fallback (togetl:contentType) still applies to untyped refs');
		$html = TOGoS_TS1010_DescriptionFormatter::toHtmlRef('data:,**bold**', 'text/plain', 'x');
		$this->assertContainsText('**bold**', $html, 'empty slot + plain fallback keeps literal stars');
		$this->assertLacksText('<strong>', $html, 'plain fallback does not parse');
		// Specified means specified (architect rule 2026-12-04): an
		// unrecognised slot is NOT re-guessed and NOT parsed as markup.
		$this->assertEquals('# Heading', TOGoS_TS1010_DescriptionFormatter::toHtmlRef(
			'data:weird/thing,# Heading', null, 'x'),
			'specified unknown type: left alone as plain text, not guessed');
		// Only the truly-unspecified fall through to detection -- and the
		// ambiguous '#' tell resolves Org (a comment), never an invented heading.
		$amb = TOGoS_TS1010_DescriptionFormatter::toHtmlRef('data:,# Heading', null, 'x');
		$this->assertTrue(strpos($amb, '<h1>') === false,
			'ambiguous # under org is a comment, not a heading');
		// Known non-text majors are not rendered as text at all.
		$b64 = TOGoS_TS1010_DescriptionFormatter::toHtmlRef(
			'data:image/png;base64,iVBORw0KGgo=', null, 'x');
		$this->assertContainsText('image/png', $b64, 'non-text notice names the type');
		// Body must never appear as visible text -- only inside the raw
		// link's href attribute (which is exactly its purpose).
		$this->assertTrue(!preg_match('#>[^<]*iVBOR#', $b64),
			'base64 body not rendered as text');
		$this->assertContainsText('href="data:image/png;base64,iVBORw0KGgo="', $b64,
			'raw link preserved for the curious');
		$this->assertEquals('Hi there', TOGoS_TS1010_DescriptionFormatter::toHtmlRef(
			'data:text/plain;base64,SGkgdGhlcmU=', null, 'x'),
			'text/* + base64 decodes for display');
	}

	public function testUrlPolicy() {
		$block = function( $url ) {
			$out = TOGoS_TS1010_DescriptionFormatter::urlPolicy(['type' => 'href', 'actual' => $url, 'naughty' => null]);
			return $out['actual'];
		};
		$this->assertNull($block('javascript:alert(1)'), 'script scheme parked');
		$this->assertNull($block("java\tscript:alert(1)"), 'tab-evasion blocked via library cleaning');
		$this->assertNull($block('file:///etc/passwd'), 'file: parked');
		$this->assertEquals('http://x/y', $block('http://x/y'), 'http kept');
		$this->assertEquals('mailto:a@b.c', $block('mailto:a@b.c'), 'mailto kept');
		$this->assertEquals('data:,hi', $block('data:,hi'), 'data: kept live by policy stance');
		$this->assertEquals('#frag', $block('#frag'), 'fragment kept');
		$this->assertEquals('rel/path.png', $block('rel/path.png'), 'relative kept');
		// Idempotence: already-parked nodes with no live URL pass through.
		$parked = ['type' => 'href', 'actual' => null, 'naughty' => 'javascript:x'];
		$this->assertEquals($parked, TOGoS_TS1010_DescriptionFormatter::urlPolicy($parked), 'park slot preserved');
	}
}
