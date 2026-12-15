<?php

/**
 * Pure tests for the 3D-parts helpers: predicate grouping, literal decoding,
 * file classification. No database or filesystem.
 *
 * @see TOGoS_TS1010_Parts
 */
class TOGoS_TS1010_PartsTest extends TOGoS_SimplerTest_TestCase
{
	private function byPred() {
		return TOGoS_TS1010_Parts::groupByPredicate([
			['predicate' => TOGoS_TS1010_Parts::RDF_TYPE, 'object' => TOGoS_TS1010_Parts::TYPE_PART],
			['predicate' => TOGoS_TS1010_Parts::GENERAL.'shortDescription', 'object' => "data:,2x2%20cap"],
			['predicate' => TOGoS_TS1010_Parts::RDFS_COMMENT, 'object' => "data:,Print%20two%20of%20these."],
			['predicate' => TOGoS_TS1010_Parts::PARTS.'openscadRendering', 'object' => 'http://pic/p1148-top.png'],
			['predicate' => TOGoS_TS1010_Parts::PARTS.'stlFile', 'object' => 'http://files/p1148.stl'],
			['predicate' => TOGoS_TS1010_Parts::GENERAL.'isMemberOf', 'object' => 'urn:oid:1.3.6.1.4.1.44868.265.999'],
		]);
	}

	public function testIsPart() {
		$this->assertTrue(TOGoS_TS1010_Parts::isPart($this->byPred()), 'typed as Part');
		$this->assertFalse(TOGoS_TS1010_Parts::isPart([
			TOGoS_TS1010_Parts::RDF_TYPE => [TOGoS_TS1010_Parts::GENERAL.'Format']]), 'other type is not a part');
	}

	public function testIsCollection() {
		$this->assertTrue(TOGoS_TS1010_Parts::isCollection([
			TOGoS_TS1010_Parts::RDF_TYPE => [TOGoS_TS1010_Parts::TYPE_PART_SET]]), 'PartSet is a collection');
		$this->assertTrue(TOGoS_TS1010_Parts::isCollection([
			TOGoS_TS1010_Parts::RDF_TYPE => [TOGoS_TS1010_Parts::TYPE_PART_CATEGORY]]), 'PartCategory is');
		$this->assertFalse(TOGoS_TS1010_Parts::isCollection($this->byPred()), 'plain part is not');
		$this->assertFalse(TOGoS_TS1010_Parts::isCollection([]), 'no types is not');
	}

	public function testTypeLabel() {
		$this->assertEquals('Part Set', TOGoS_TS1010_Parts::typeLabel([
			TOGoS_TS1010_Parts::RDF_TYPE => [TOGoS_TS1010_Parts::TYPE_PART_SET]]), 'friendly set label');
		$this->assertEquals('Part Category', TOGoS_TS1010_Parts::typeLabel([
			TOGoS_TS1010_Parts::RDF_TYPE => [TOGoS_TS1010_Parts::TYPE_PART_CATEGORY]]), 'friendly category label');
		$this->assertEquals('Widget', TOGoS_TS1010_Parts::typeLabel([
			TOGoS_TS1010_Parts::RDF_TYPE => [TOGoS_TS1010_Parts::PARTS.'Widget']]), 'unmapped falls back to last segment');
		$this->assertEquals('Part / File', TOGoS_TS1010_Parts::typeLabel([
			TOGoS_TS1010_Parts::RDF_TYPE => [TOGoS_TS1010_Parts::TYPE_PART, TOGoS_TS1010_Parts::TOGETL.'File']]),
			'multiple types joined');
		$this->assertEquals('Observation', TOGoS_TS1010_Parts::typeLabel([
			TOGoS_TS1010_Parts::RDF_TYPE => ['http://www.w3.org/ns/sosa/Observation']]),
			'event-family label (round 29)');
		$this->assertEquals('Person', TOGoS_TS1010_Parts::typeLabel([
			TOGoS_TS1010_Parts::RDF_TYPE => ['http://xmlns.com/foaf/0.1/Person']]),
			'unmapped path-form URI falls back to last slash segment');
		$this->assertNull(TOGoS_TS1010_Parts::typeLabel([]), 'untyped has no label');
	}

	public function testImagesHeadingReflectsSourcePredicates() {
		$R = 'http://x/r.png'; $P = 'http://x/p.jpg'; $I = 'http://x/i.gif';
		$this->assertEquals('Renderings', TOGoS_TS1010_Parts::imagesHeading([
			TOGoS_TS1010_Parts::PARTS.'openscadRendering' => [$R]]), 'pure render set keeps its name');
		$this->assertEquals('Photos', TOGoS_TS1010_Parts::imagesHeading([
			TOGoS_TS1010_Parts::GENERAL.'photo' => [$P]]), 'pure photo set');
		$this->assertEquals('Pictures', TOGoS_TS1010_Parts::imagesHeading([
			'http://xmlns.com/foaf/0.1/depiction' => [$I]]), 'generic predicates call it Pictures');
		$this->assertEquals('Renderings & Photos', TOGoS_TS1010_Parts::imagesHeading([
			TOGoS_TS1010_Parts::PARTS.'openscadRendering' => [$R],
			TOGoS_TS1010_Parts::GENERAL.'photo' => [$P]]),
			'two groups join, ordered by IMAGE_GROUP_LABELS priority');
		$this->assertEquals('Renderings, Photos, & Other Pictures', TOGoS_TS1010_Parts::imagesHeading([
			TOGoS_TS1010_Parts::PARTS.'openscadRendering' => [$R, 'mailto:nobody'],
			TOGoS_TS1010_Parts::GENERAL.'photo' => [$P],
			TOGoS_TS1010_Parts::GENERAL.'image' => [$I]]), 'all groups listed, generic becomes Other');
		$this->assertEquals('Renderings & Other Pictures', TOGoS_TS1010_Parts::imagesHeading([
			TOGoS_TS1010_Parts::PARTS.'openscadRendering' => [$R],
			TOGoS_TS1010_Parts::GENERAL.'image' => [$I]]), 'paired generic reads as Other, not bare');
		$this->assertEquals('Photos', TOGoS_TS1010_Parts::imagesHeading([
			TOGoS_TS1010_Parts::PARTS.'openscadRendering' => ['urn:not-a-url'],
			TOGoS_TS1010_Parts::GENERAL.'photo' => [$P],
			'http://xmlns.com/foaf/0.1/depiction' => ['tag:nuke24.net,2026-11:other']]),
			'non-http values contribute no group -- only real pictures vote');
	}

	public function testImageLabelMapCoversExactlyTheImagePredicates() {
		$map = array_keys(TOGoS_TS1010_Parts::IMAGE_GROUP_LABELS);
		$images = TOGoS_TS1010_Parts::IMAGES;
		sort($map); sort($images);
		$this->assertSame($images, $map,
			'heading map and gallery vocabulary stay the same predicate set (order may differ by design)');
	}

	public function testFirstTextDecodesLiteral() {
		$this->assertEquals('2x2 cap',
			TOGoS_TS1010_Parts::firstText($this->byPred(), TOGoS_TS1010_Parts::SUMMARY),
			'short description decoded from data: form');
	}

	public function testFirstTextNullWhenAbsent() {
		$this->assertNull(TOGoS_TS1010_Parts::firstText($this->byPred(), TOGoS_TS1010_Parts::NAMES),
			'no name/title present');
	}

	public function testTextsSkipsExclude() {
		$texts = TOGoS_TS1010_Parts::texts($this->byPred(), TOGoS_TS1010_Parts::SUMMARY, '2x2 cap');
		$this->assertEquals([], $texts, 'heading text excluded from summary body');
	}

	public function testTextsReturnRawRefs() {
		$out = TOGoS_TS1010_Parts::texts($this->byPred(), TOGoS_TS1010_Parts::SUMMARY);
		$this->assertEquals(['data:,2x2%20cap'], $out,
			'refs undecoded so any embedded media-type slot survives to toHtmlRef');
	}

	public function testTextPredicatesAreTheProseTriple() {
		$this->assertEquals([
			TOGoS_TS1010_Parts::SIOC_CONTENT,
			TOGoS_TS1010_Parts::DC_DESCRIPTION,
			TOGoS_TS1010_Parts::RDFS_COMMENT,
		], TOGoS_TS1010_Parts::TEXT, 'body, then description, then node note');
		$this->assertSame(array_keys(TOGoS_TS1010_Parts::PROSE_KINDS), TOGoS_TS1010_Parts::TEXT,
			'every TEXT predicate carries a kind label in the same order');
	}

	public function testProseBlocksOrderKindsAndEmpties() {
		$byPred = TOGoS_TS1010_Parts::groupByPredicate([
			['predicate' => TOGoS_TS1010_Parts::RDFS_COMMENT, 'object' => 'data:,Node%20note'],
			['predicate' => TOGoS_TS1010_Parts::DC_DESCRIPTION, 'object' => 'data:,'],
			['predicate' => TOGoS_TS1010_Parts::DC_DESCRIPTION, 'object' => 'data:,A%20description'],
			['predicate' => TOGoS_TS1010_Parts::SIOC_CONTENT, 'object' => 'data:text/org,Body%20text'],
		]);
		$blocks = TOGoS_TS1010_Parts::proseBlocks($byPred);
		$this->assertEquals(['content', 'description', 'note'], array_column($blocks, 'kind'),
			'TEXT order regardless of statement order; empty description dropped');
		$this->assertEquals('data:text/org,Body%20text', $blocks[0]['ref'],
			'raw ref survives so the embedded slot reaches toHtmlRef');
		$this->assertEquals(TOGoS_TS1010_Parts::DC_DESCRIPTION, $blocks[1]['pred'],
			'predicate travels with the block (view tooltip)');
	}

	public function testFirstObject() {
		$this->assertEquals('data:,2x2%20cap',
			TOGoS_TS1010_Parts::firstObject($this->byPred(), TOGoS_TS1010_Parts::SUMMARY), 'raw first value');
		$this->assertNull(TOGoS_TS1010_Parts::firstObject($this->byPred(), TOGoS_TS1010_Parts::NAMES),
			'absent predicates give null');
	}

	public function testFilesHttpOnlyWithNames() {
		$images = TOGoS_TS1010_Parts::files($this->byPred(), TOGoS_TS1010_Parts::IMAGES);
		$this->assertEquals([['url' => 'http://pic/p1148-top.png', 'name' => 'p1148-top.png', 'pending' => null]],
			$images, 'rendering becomes a url+name pair');
		$downloads = TOGoS_TS1010_Parts::files($this->byPred(), TOGoS_TS1010_Parts::DOWNLOADS);
		$this->assertEquals('http://files/p1148.stl', $downloads[0]['url'], 'stl link');
		$this->assertEquals('p1148.stl', $downloads[0]['name'], 'stl filename');
	}

	public function testFilesSplitsPipelineTails() {
		$files = TOGoS_TS1010_Parts::files(
			[TOGoS_TS1010_Parts::GENERAL.'file' => ['http://x/p1.stl|gzip']],
			[TOGoS_TS1010_Parts::GENERAL.'file']);
		$this->assertEquals('http://x/p1.stl', $files[0]['url'], 'href is head only');
		$this->assertEquals('gzip', $files[0]['pending'], 'tail surfaced as pending');
	}

	public function testFirstImage() {
		$this->assertEquals('http://pic/p1148-top.png',
			TOGoS_TS1010_Parts::firstImage($this->byPred(), TOGoS_TS1010_Parts::IMAGES), 'thumbnail url');
		$this->assertNull(TOGoS_TS1010_Parts::firstImage([], TOGoS_TS1010_Parts::IMAGES), 'no images -> null');
	}

	public function testLiteralTextForms() {
		$this->assertEquals('123', TOGoS_TS1010_Parts::literalText('data:,123'), 'bare literal');
		$this->assertEquals('123', TOGoS_TS1010_Parts::literalText('data:,123|xsd:integer'), 'datatype suffix stripped');
		$this->assertEquals('a b', TOGoS_TS1010_Parts::literalText('data:,a%20b'), 'percent-decoded');
		$this->assertEquals('urn:x', TOGoS_TS1010_Parts::literalText('urn:x'), 'non-data passthrough');
	}

	public function testFilenameFromUrl() {
		$this->assertEquals('p1.stl',
			TOGoS_TS1010_Parts::filename('http://h/uri-res/raw/urn:bitprint:A/p1.stl'), 'basename of path');
	}

	public function testSortKey() {
		$this->assertEquals([1148, 'urn:oid:...265.1148'],
			TOGoS_TS1010_Parts::sortKey('urn:oid:...265.1148'), 'numeric trailing id');
		$this->assertEquals('1148', (string) TOGoS_TS1010_Parts::sortKey('urn:oid:x.1148')[0], 'int value');
	}

	public function testIsHttp() {
		$this->assertTrue(TOGoS_TS1010_Parts::isHttp('https://x/y'), 'https');
		$this->assertFalse(TOGoS_TS1010_Parts::isHttp('urn:x'), 'urn is not http');
		$this->assertFalse(TOGoS_TS1010_Parts::isHttp('data:,x'), 'data is not http');
	}
}
