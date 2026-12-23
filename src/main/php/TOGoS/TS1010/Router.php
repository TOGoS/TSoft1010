<?php

/**
 * Maps a Nife request to a page action and runs it, returning a
 * Nife_HTTP_Response. This is the single request-handling entry point, so it
 * can be driven by www/bootstrap.php (php -S / Apache) or called directly with
 * a Nife request from another site.
 */
class TOGoS_TS1010_Router extends TOGoS_TS1010_Component
{
	/** @return Nife_HTTP_Response */
	public function handleRequest( Nife_HTTP_Request $request ) {
		$path = $this->pathInfo($request);
		$queryParams = $this->queryParams($request);
		// Let the built-in server serve real static files out of www/.
		if( $this->isStaticAsset($path) ) return null;
		// Field diagnostic (2026-12-23): settle per-deployment decode
		// questions empirically instead of inferring them.
		if( $path === '/pathdebug' || strpos($path, '/pathdebug/') === 0 )
			return Nife_Util::httpResponse(200, self::pathDebugReport(), 'text/plain; charset=utf-8');
		// /about/<uri> may carry slashes in <uri>; base-path depth is about
		// the /about/ route level, not the (arbitrary) depth of the ref.
		$basePath = (strpos($path, '/about/') === 0) ? '/about/' : $path;
		$action = $this->requestToAction(
			$path, $queryParams, ['basePath' => self::rootRelativeBasePath($basePath)]);
		if( $action === null ) {
			return Nife_Util::httpResponse(404, "Not found: {$path}", 'text/plain; charset=utf-8');
		}
		return $action();
	}

	/**
	 * Relative link prefix from a requested URL back to the app root, e.g.
	 * '/' or '/parts' -> './'; '/foo/' or '/foo/bar' -> '../'. App routes are
	 * root-level, so this is './' in practice today; it exists for serving
	 * under nested paths (index-style aliases) and documents the derivation
	 * embedders can reuse when including fragments at arbitrary depths.
	 */
	public static function rootRelativeBasePath( $path ) {
		$p = '/'.ltrim((string)parse_url($path, PHP_URL_PATH), '/');
		$dir = substr($p, -1) === '/' ? $p : substr($p, 0, strrpos($p, '/') + 1);
		$depth = max(0, substr_count($dir, '/') - 1);
		return $depth === 0 ? './' : str_repeat('../', $depth);
	}

	/**
	 * @param string $path  path info, e.g. '/about'
	 * @param array  $queryParams query parameters
	 * @param array  $pageUtilParams per-instance PageUtil settings (basePath)
	 * @return TOGoS_TS1010_PageAction|null
	 */
	protected function requestToAction( $path, array $queryParams, array $pageUtilParams = [] ) {
		// Path form: /about/<uri> is canonical (colons/commas literal in
		// <uri>). Request::fromGlobals guarantees the raw request path, so
		// exactly ONE percent-decode happens here, on the URI segment only.
		// Splitting on literal '/' BEFORE decoding keeps encoded slashes
		// (%2F, from minimallyUriEncodePathComponent for URIs like http://)
		// inside the URI, and reserves any further segments for future
		// sub-routes (/about/<uri>/something) instead of silently
		// absorbing them.
		if( strpos($path, '/about/') === 0 ) {
			$rest = substr($path, strlen('/about/'));
			$slash = strpos($rest, '/');
			if( $slash !== false ) return null;	// sub-component: not routed yet -> 404
			if( $rest !== '' ) $queryParams['uri'] = rawurldecode($rest);
			$path = '/about';
		}
		switch( $path ) {
			case '':
			case '/':
				// The search page IS the front door; the brand in the header
				// links back here (no separate Search nav entry).
				return new TOGoS_TS1010_PageAction_ShowSearchPage($this->registry, $queryParams, $pageUtilParams);
			case '/imports':
				return new TOGoS_TS1010_PageAction_ShowImportsPage($this->registry, $queryParams, $pageUtilParams);
			case '/import':
				return new TOGoS_TS1010_PageAction_ShowDocumentPage($this->registry, $queryParams, $pageUtilParams);
			case '/about':
				return new TOGoS_TS1010_PageAction_ShowAboutPage($this->registry, $queryParams, $pageUtilParams);
			case '/parts':
				return new TOGoS_TS1010_PageAction_ShowPartsPage($this->registry, $queryParams, $pageUtilParams);
			case '/search':
				return new TOGoS_TS1010_PageAction_ShowSearchPage($this->registry, $queryParams, $pageUtilParams);
			case '/prints':
				return new TOGoS_TS1010_PageAction_ShowPrintsPage($this->registry, $queryParams, $pageUtilParams);
			case '/projects':
				return new TOGoS_TS1010_PageAction_ShowProjectsPage($this->registry, $queryParams, $pageUtilParams);
			default:
				return null;
		}
	}

	/** Path from the request (never ambient superglobals, so a foreign
	 *  Nife_HTTP_Request routes on its own URI). */
	/**
	 * Literal values the server handed PHP for the path-relevant
	 * superglobals, plus what our own layer derives from them -- written
	 * because PATH_INFO-vs-REQUEST_URI behaviour was proven locally only
	 * for php -S, and Apache's is still inferred from production working
	 * by old accident. Probe any deployment with e.g.
	 * /pathdebug/tag:a%2Cb%252Fc: a ',' where %2C was sent proves the
	 * server decoded; %252C becoming %2C proves exactly one round; %2F
	 * folding into '/' shows the loss PATH_INFO can never undo. Plain
	 * text throughout, so nothing reflects as markup. 86 when settled.
	 */
	public static function pathDebugReport() {
		$show = function( $key ) {
			return $key . ': '
				. (isset($_SERVER[$key]) ? '"' . $_SERVER[$key] . '"' : '(unset)') . "\n";
		};
		$out = $show('REQUEST_URI') . $show('PATH_INFO')
			. $show('SCRIPT_NAME') . $show('QUERY_STRING') . "\n";
		$path = TOGoS_TS1010_Request::fromGlobals()->getPathInfo();
		$out .= 'derived path (ours; owed exactly one decode): "' . $path . "\"\n";
		if( strpos($path, '/about/') === 0 ) {
			$seg = substr($path, strlen('/about/'));
			$slash = strpos($seg, '/');
			if( $slash !== false ) $seg = substr($seg, 0, $slash);
			$out .= 'about segment after our one decode: "' . rawurldecode($seg) . "\"\n";
		}
		return $out;
	}

	protected function pathInfo( Nife_HTTP_Request $request ) {
		if( $request instanceof TOGoS_TS1010_Request ) return $request->getPathInfo();
		$path = parse_url($request->getUri(), PHP_URL_PATH);
		return ($path === null || $path === false) ? '/' : $path;
	}

	protected function queryParams( Nife_HTTP_Request $request ) {
		$qs = parse_url($request->getUri(), PHP_URL_QUERY);
		return TOGoS_TS1010_QueryString::parse(is_string($qs) ? $qs : '');
	}

	protected function isStaticAsset( $path ) {
		if( $path === '' || $path === '/' || strpos($path, '..') !== false ) return false;
		return is_file($this->registry->rootPath('www'.$path));
	}
}
