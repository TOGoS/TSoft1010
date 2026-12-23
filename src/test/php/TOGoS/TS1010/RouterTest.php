<?php

/**
 * Router request-handling tests. These construct the router over an in-memory
 * database (via TOGETL_DB) so a fully-routed request returns 200, while routing
 * decisions themselves touch no files.
 */
class TOGoS_TS1010_RouterTest extends TOGoS_SimplerTest_TestCase
{
	private function router() {
		return new TOGoS_TS1010_Router(new TOGoS_TS1010_Registry('/nonexistent-root'));
	}

	public function testMissingParamReturnsBadRequest() {
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/about', '', []));
		$this->assertEquals(400, $response->getStatusCode(), 'missing uri -> 400');
	}

	public function testArrayParamReturnsBadRequest() {
		// ?uri[]=x parses to a non-scalar-ish param name; must 400, not 500.
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/about', 'uri[]=x'));
		$this->assertEquals(400, $response->getStatusCode(), 'array-ish uri -> 400');
	}

	public function testRepeatedParamReturnsBadRequest() {
		// Duplicate keys fold to a list (QueryString::pairsToParams) and must
		// 400 rather than silently picking one value.
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/about', 'uri=a&uri=b'));
		$this->assertEquals(400, $response->getStatusCode(), 'repeated uri -> 400');
	}

	public function testDottedParamKeysSurviveRouting() {
		// End-to-end proof the grammar survives: PHP's $_GET would have turned
		// '$format.layout' into '$format_layout'; our parser keeps it intact.
		$db = sys_get_temp_dir().'/ts1010-layout-'.getmypid().'.sqlite3';
		@unlink($db);
		$setup = new PDO('sqlite:'.$db);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($setup);
		unset($setup);
		try {
			$registry = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $db]);
			$response = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/parts', '$format.layout=list&type=nonsense'));
			$this->assertEquals(400, $response->getStatusCode(), 'dotted key parsed; bad type rejected');
			$ok = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/parts', '$format.layout=list'));
			$this->assertEquals(200, $ok->getStatusCode());
			$this->assertTrue(strpos((string)$ok->getContent(), 'class="prow"') !== false
				|| strpos((string)$ok->getContent(), 'No 3D parts loaded') !== false,
				'list layout selected without error');
		} finally {
			@unlink($db);
		}
	}

	public function testSearchIsHomeAndRoutesWork() {
		$db = sys_get_temp_dir().'/ts1010-search-route-'.getmypid().'.sqlite3';
		@unlink($db);
		$setup = new PDO('sqlite:'.$db);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($setup);
		$setup->prepare('INSERT INTO statement VALUES (?,?,?,?,?)')->execute(
			['tag:nuke24.net,2026-11:togetl:document-imports:t1', 'L1', 'urn:z',
			 'tag:nuke24.net,2026-11:general:name', 'data:,zzqq%20item']);
		unset($setup);
		try {
			$registry = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $db]);
			$landing = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/search', ''));
			$this->assertEquals(200, $landing->getStatusCode(), 'q is optional on the landing');
			$this->assertTrue(strpos((string)$landing->getContent(), 'name="q"') !== false,
				'landing shows the search form');
			$far = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/search', 'q=zzqq&offset=999999'));
			$this->assertTrue(strpos((string)$far->getContent(), 'Subjects 1&ndash;1') !== false,
				'offset past the last page clamps to it');
			$named = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/search', 'q=zzqq%20item'));
			$namedBody = (string)$named->getContent();
			$this->assertTrue(strpos($namedBody, 'Exact match') !== false, 'full-name query promotes the subject');
			$this->assertTrue(strpos($namedBody, 'No other subjects mention') !== false,
				'the promoted subject is not repeated in the mention list');
			$searched = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/search', 'q=anything'));
			$this->assertTrue(strpos((string)$searched->getContent(), 'No subjects mention') !== false,
				'unmatched words report cleanly (fixture DB holds one other row)');
			$repeated = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/search', 'q=a&q=b'));
			$this->assertEquals(400, $repeated->getStatusCode(), 'repeated q -> 400');
			$home = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/', ''));
			$homeBody = (string)$home->getContent();
			$this->assertTrue(strpos($homeBody, 'name="q"') !== false,
				'home page IS the search landing');
			$this->assertTrue(strpos($homeBody, '<a class="brand" href="./">') !== false,
				'the brand links back to the root');
			$this->assertTrue(strpos($homeBody, '>Search</a>') === false,
				'nav lost its Search entry (h1/button/placeholder may still say Search)');
			$imports = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/imports', ''));
			$this->assertTrue(strpos((string)$imports->getContent(), 'Document Imports') !== false,
				'/imports keeps its own route');
		} finally {
			@unlink($db);
		}
	}

	public function testAboutPathFormRouting() {
		$db = sys_get_temp_dir().'/ts1010-aboutpath-'.getmypid().'.sqlite3';
		@unlink($db);
		$setup = new PDO('sqlite:'.$db);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($setup);
		$setup->prepare('INSERT INTO statement VALUES (?,?,?,?,?)')->execute(
			['src', 'L1', 'urn:oid:1.3.6.1.4.1.44868.260.7',
			 TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::WORK.'Project']);
		$setup->prepare('INSERT INTO statement VALUES (?,?,?,?,?)')->execute(
			['src', 'L2', 'tag:nuke24.net,2026-11:terrarium',
			 TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::WORK.'Project']);
		$setup->prepare('INSERT INTO statement VALUES (?,?,?,?,?)')->execute(
			['src', 'L3', 'urn:x/y', TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::WORK.'Project']);
		unset($setup);
		try {
			$registry = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $db]);
			// path form: colon-literal URI rides in the path
			$path = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/about/urn:oid:1.3.6.1.4.1.44868.260.7', ''));
			$this->assertEquals(200, $path->getStatusCode(), 'path form routes');
			$this->assertTrue(strpos((string)$path->getContent(), 'WSPROJECT-7') !== false,
				'path form resolved the uri into the entity');
			// query form still routes identically
			$query = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/about', 'uri=urn:oid:1.3.6.1.4.1.44868.260.7'));
			$this->assertEquals(200, $query->getStatusCode(), 'query form still works');
			// tag: URIs carry commas: the %-encoded path segment must be
			// decoded before lookup (regression: %2C stayed literal, yielding
			// a no-statements page for a subject that exists)
			$encoded = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/about/tag:nuke24.net%2C2026-11:terrarium', ''));
			$this->assertEquals(200, $encoded->getStatusCode());
			$this->assertTrue(strpos((string)$encoded->getContent(), 'full statements (1)') !== false,
				'percent-encoded comma resolved and matched the stored URI');
			// ...and the literal-comma form minimallyUriEncodePathComponent now generates, too
			$literal = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/about/tag:nuke24.net,2026-11:terrarium', ''));
			$this->assertTrue(strpos((string)$literal->getContent(), 'full statements (1)') !== false,
				'comma-literal links work without any decoding');
			// Query form: ',' vs '%2C' are an aesthetic choice, not semantics --
			// parse() splits only on &/= and percent-decodes values once, so
			// both spellings must hit the same subject. (Deliberately NO
			// comma-as-separator magic: encode/encode not, nothing breaks.)
			foreach( ['tag:nuke24.net,2026-11:terrarium', 'tag:nuke24.net%2C2026-11:terrarium'] as $qs ) {
				$r = $registry->router->handleRequest(
					new TOGoS_TS1010_Request('GET', '/about', 'uri='.$qs));
				$this->assertTrue(strpos((string)$r->getContent(), 'full statements (1)') !== false,
					"query form spelling $qs finds the same subject");
			}
			// /about/ with nothing after it has no uri -> 400 (not a silent home)
			$empty = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/about/', ''));
			$this->assertEquals(400, $empty->getStatusCode(), 'empty path uri -> missing-param 400');
			// URI-internal slashes were encoded by minimallyUriEncodePathComponent, so a LITERAL
			// slash is a sub-component separator -- splitting before
			// decoding keeps %2F inside the URI and reserves /about/x/y...
			$encSlash = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/about/urn:x%2Fy', ''));
			$this->assertTrue(strpos((string)$encSlash->getContent(), 'full statements (1)') !== false,
				'encoded slash stays part of the URI');
			$tail = $registry->router->handleRequest(
				new TOGoS_TS1010_Request('GET', '/about/urn:x/y', ''));
			$this->assertEquals(404, $tail->getStatusCode(),
				'unrouted sub-component 404s instead of guessing a slashy URI');
		} finally {
			@unlink($db);
		}
	}

	public function testPathDebugEndpoint() {
		$saved = $_SERVER;
		try {
			$_SERVER['REQUEST_URI'] = '/bootstrap.php/pathdebug/tag:a%2Cb%252Fc';
			$_SERVER['SCRIPT_NAME'] = '/bootstrap.php';
			unset($_SERVER['PATH_INFO'], $_SERVER['QUERY_STRING']);
			$report = TOGoS_TS1010_Router::pathDebugReport();
			$this->assertTrue(strpos($report, '"/bootstrap.php/pathdebug/tag:a%2Cb%252Fc"') !== false,
				'REQUEST_URI echoed verbatim, escapes intact');
			$this->assertTrue(strpos($report, 'PATH_INFO: (unset)') !== false,
				'missing superglobals are reported, not hidden');
			$this->assertTrue(strpos($report, 'derived path (ours; owed exactly one decode): "/pathdebug/tag:a%2Cb%252Fc"') !== false,
				'script prefix stripped by our own layer, still raw');
			$response = $this->router()->handleRequest(
				new TOGoS_TS1010_Request('GET', '/pathdebug/whatever', ''));
			$this->assertEquals(200, $response->getStatusCode(), 'debug route serves');
			$this->assertTrue(strpos((string)$response->getContent(), 'REQUEST_URI:') !== false);
		} finally {
			$_SERVER = $saved;
		}
	}

	public function testUnknownPathReturnsNotFound() {
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/nope', '', []));
		$this->assertEquals(404, $response->getStatusCode(), 'unknown route -> 404');
	}

	public function testUnknownViewReturnsBadRequest() {
		// /about's view parameter is validated before anything touches the DB.
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/about', 'uri=x&view=spreadsheet'));
		$this->assertEquals(400, $response->getStatusCode(), 'unknown view -> 400');
	}

	public function testPathInfoComesFromRequestNotSuperglobals() {
		// A request whose own path routes to an action, even though $_SERVER
		// (unset here) says otherwise; unknown routes prove routing used the arg.
		$response = $this->router()->handleRequest(
			new TOGoS_TS1010_Request('GET', '/import', '', [])); // missing param -> 400
		$this->assertEquals(400, $response->getStatusCode(), 'routed by request path');
	}

	public function testQueryParamsCannotReachViewScope() {
		// Request input (query) and presentation params (PageUtil scope) are
		// separate channels: only PageAction::$viewSettingParams crosses over.
		$db = sys_get_temp_dir().'/ts1010-router-'.getmypid().'.sqlite3';
		@unlink($db);
		$setup = new PDO('sqlite:'.$db);
		TOGoS_TS1010_TOGETLTSVImporter::ensureSchema($setup);
		unset($setup);
		$registry = new TOGoS_TS1010_Registry(dirname(__DIR__, 5), ['TOGETL_DB' => $db]);
		$response = $registry->router->handleRequest(new TOGoS_TS1010_Request('GET', '/parts', '', [
			'basePath' => '//evil.example/app',	// now purely a config name; query cannot set it
			'PU' => 'hijack',					// must never override the framework handle
			'imports' => 'clobber',				// view var; must be ignored
		]));
		@unlink($db);
		$this->assertEquals(200, $response->getStatusCode(), 'page renders despite hostile params');
		$body = (string)$response->getContent();
		$this->assertTrue(strpos($body, '//evil.example') === false, 'hostile basePath neutralized');
		$this->assertTrue(strpos($body, './base.css') !== false, 'links fall back to dot-relative');
	}
}
