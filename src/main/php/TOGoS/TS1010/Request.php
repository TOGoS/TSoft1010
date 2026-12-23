<?php

/**
 * A Nife request built from PHP superglobals (Nife_FancyRequest::fromSuperGlobals
 * is broken in nife 0.2.12). Beyond Nife_HTTP_Request it exposes path info.
 *
 * Deliberately does NOT parse the query string: parsing is a consumer choice
 * (see TOGoS_TS1010_QueryString), and $_GET/parse_str mangle key characters
 * ('.' becomes '_') that the filter grammar needs. The raw QUERY_STRING is
 * kept intact; getUri() exposes it.
 */
class TOGoS_TS1010_Request implements Nife_HTTP_Request
{
	protected $method;
	protected $pathInfo;
	protected $queryString;
	protected $headers;

	public function __construct( $method, $pathInfo, $queryString = '', array $headers = [] ) {
		$this->method = strtoupper($method);
		$this->pathInfo = $pathInfo;
		$this->queryString = $queryString;
		$this->headers = $headers;
	}

	public static function fromGlobals() {
		$server = isset($_SERVER) ? $_SERVER : [];
		// REQUEST_URI is the one superglobal defined as the RAW, undecoded
		// request target -- Apache, php -S and the nginx fastcgi convention
		// all preserve it verbatim. PATH_INFO/SCRIPT_NAME are not safe to
		// prefer: php -S leaves them UNSET or percent-DECODED depending on
		// the URL's shape (probe 2026-12-23: set-but-decoded for
		// /script.php/... requests, absent for router-script mode, forcing
		// a raw REQUEST_URI fallback), and production behaviour indicates
		// Apache supplies a decoded PATH_INFO. The decode COUNT may well
		// agree across servers; what varies is which variable feeds us --
		// and the candidates carry different meanings, so the effective
		// number of pending decodes varied per deployment. The contract
		// is: raw path in, exactly one decode, performed by the Router.
		$rawPath = isset($server['REQUEST_URI'])
			? (parse_url($server['REQUEST_URI'], PHP_URL_PATH) ?: '')
			: '';
		if( $rawPath === '' ) {
			// CGI environments without REQUEST_URI: PATH_INFO is the only
			// game, but it is genuinely unusable in general -- the server
			// folded %2F into '/', an information LOSS: re-encoding '/'
			// would be equally wrong (it would turn the structural
			// /about/ separator into URI content), so that distinction is
			// unrecoverable here. '%' literals, however, are unambiguous:
			// re-escaping them (% -> %25) makes our one Router decode
			// exactly undo the server's documented one, so a URI whose
			// text contains %XX survives. Plain URIs route fine; slashy
			// escaped ones are best-effort, by physics not laziness.
			$rawPath = isset($server['PATH_INFO'])
				? str_replace('%', '%25', $server['PATH_INFO'])
				: '';
		}
		if( $rawPath === '' ) $rawPath = '/';
		$pathInfo = $rawPath;
		// Strip a leading router-script path only when it is a real .php file
		// that is a proper prefix of the request (Apache rewriting to
		// bootstrap.php, or php -S /script.php/trailing). Under `php -S -t
		// www router.php` with no script in the URL, SCRIPT_NAME may be the
		// (decoded) request itself, so require the .php prefix test.
		$script = isset($server['SCRIPT_NAME']) ? $server['SCRIPT_NAME'] : '';
		if( $script !== '' && $script !== $pathInfo
			&& preg_match('/\.php$/', $script) && strpos($pathInfo, $script) === 0 ) {
			$pathInfo = substr($pathInfo, strlen($script));
		}
		if( $pathInfo === '' ) $pathInfo = '/';
		$queryString = isset($server['QUERY_STRING']) ? $server['QUERY_STRING'] : '';
		$headers = self::collectHeaders($server);
		return new self(
			isset($server['REQUEST_METHOD']) ? $server['REQUEST_METHOD'] : 'GET',
			$pathInfo, $queryString, $headers
		);
	}

	protected static function collectHeaders( array $server ) {
		$headers = [];
		foreach( $server as $k => $v ) {
			if( strpos($k, 'HTTP_') === 0 ) {
				$name = strtolower(str_replace('_', '-', substr($k, 5)));
				$headers[$name] = $v;
			}
		}
		return $headers;
	}

	// --- Nife_HTTP_Request ---
	public function getMethod() { return $this->method; }
	/** Path+query, not a fully-qualified URI (scheme/host unknown from superglobals). */
	public function getUri() {
		return $this->pathInfo . ($this->queryString !== '' ? '?'.$this->queryString : '');
	}
	public function getHeaders() { return $this->headers; }
	public function getContent() { return null; } // read-only browser: no body

	// --- routing helpers (beyond the interface) ---
	public function getPathInfo() { return $this->pathInfo; }
}
