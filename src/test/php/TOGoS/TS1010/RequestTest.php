<?php

/**
 * TOGoS_TS1010_Request environment plumbing: getPathInfo must arrive
 * RAW (percent-escapes intact) regardless of which superglobals a
 * server populates, because the /about/<uri> route performs exactly
 * one decode and needs to own that count. Probes of php -S 2026-12-23:
 * it percent-decodes PATH_INFO (when present) AND SCRIPT_NAME, but
 * leaves REQUEST_URI verbatim -- matching Apache's split.
 */
class TOGoS_TS1010_RequestTest extends TOGoS_SimplerTest_TestCase
{
	private $savedServer;

	protected function setUp() {
		$this->savedServer = $_SERVER;
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	protected function tearDown() {
		$_SERVER = $this->savedServer;
	}

	public function testPrefersRawRequestUriOverDecodedPathInfo() {
		$_SERVER['REQUEST_URI'] = '/bootstrap.php/about/tag:a%2Cb%252Fc';
		$_SERVER['PATH_INFO'] = '/about/tag:a,b%2Fc';	// php -S decoded this
		$_SERVER['SCRIPT_NAME'] = '/bootstrap.php';
		$_SERVER['QUERY_STRING'] = '';
		$request = TOGoS_TS1010_Request::fromGlobals();
		$this->assertEquals('/about/tag:a%2Cb%252Fc', $request->getPathInfo(),
			'raw REQUEST_URI wins, script prefix stripped; escaping survives one decode round only');
	}

	public function testRouterScriptModeWithoutScriptPrefix() {
		$_SERVER['REQUEST_URI'] = '/about/tag:a%2Cb';
		$_SERVER['SCRIPT_NAME'] = '/about/tag:a,b';	// decoded stand-in, not a .php file
		unset($_SERVER['PATH_INFO'], $_SERVER['QUERY_STRING']);
		$request = TOGoS_TS1010_Request::fromGlobals();
		$this->assertEquals('/about/tag:a%2Cb', $request->getPathInfo(),
			'nothing to strip when SCRIPT_NAME is not a .php prefix');
	}

	public function testCgiFallbackWithoutRequestUri() {
		unset($_SERVER['REQUEST_URI'], $_SERVER['QUERY_STRING']);
		$_SERVER['PATH_INFO'] = '/about/x';
		$_SERVER['SCRIPT_NAME'] = '/cgi-bin/bootstrap.php';
		$request = TOGoS_TS1010_Request::fromGlobals();
		$this->assertEquals('/about/x', $request->getPathInfo(),
			'PATH_INFO-only environments still route (decode-count caveat documented)');
		// A server-decoded '%20' is literal %20 TEXT in the URI (the client
		// had sent %2520); re-escaping % means the Router's one decode
		// restores the text instead of collapsing it to a space.
		$_SERVER['PATH_INFO'] = '/about/tag:a%20b';
		$request = TOGoS_TS1010_Request::fromGlobals();
		$this->assertEquals('/about/tag:a%2520b', $request->getPathInfo(),
			'decoded percent-text is re-escaped for the Router\'s single decode');
	}
}
