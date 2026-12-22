<?php

/**
 * Central component factory.
 *
 * Lazily constructs and caches components (database, importer, router),
 * mirroring the Phrebar Registry: $registry->foo hits getFoo() (computed
 * settings), then loadFoo() or TOGoS_TS1010_Foo (components).
 *
 * Configuration is environment variables, full stop: the constructor's
 * $config is a small map of the env vars this app reads (keys exactly as
 * they appear in the environment, e.g. TOGETL_DB), already resolved to
 * usable values by init-environment.php. Components access them through
 * getFoo() accessors or requireConfig(), never via getenv() — so a Registry built by tests,
 * the CLI, or an embedding host behaves identically regardless of ambient
 * environment. withConfig() returns a Registry with the overrides merged
 * and an EMPTY component cache, so components rebuild against the update.
 */
class TOGoS_TS1010_Registry
{
	protected $projectRootDir;

	/** Environment-derived settings; keys are env var names. */
	protected $config;

	/** Lazily constructed, reusable components. */
	protected $cachedComponents = [];

	/**
	 * @param string $projectRootDir absolute path to the project root.
	 * @param array  $config         settings map, env-var names as keys
	 *                               (init-environment.php supplies this).
	 */
	public function __construct( $projectRootDir, array $config = [] ) {
		$this->projectRootDir = rtrim($projectRootDir, '/');
		$this->config = $config;
	}

	/**
	 * @return static a Registry over the same root with $overrides merged
	 *   over the current config (override values win; null/'' means unset).
	 *   Cached components are not carried over.
	 */
	public function withConfig( array $overrides ) {
		$config = $overrides + $this->config;
		return new static($this->projectRootDir, $config);
	}

	/** @return static this Registry, but with TOGETL_DB pointed at $dbPath. */
	public function withDbPath( $dbPath ) {
		return $this->withConfig(['TOGETL_DB' => $dbPath]);
	}

	/** Resolve a possibly-relative path against the project root. */
	public function rootPath( $path ) {
		if( $path === null || $path === '' ) return null;
		if( $path[0] === '/' ) return $path;
		return $this->projectRootDir.'/'.$path;
	}

	/** @return string the database file path, from TOGETL_DB. */
	public function getDatabasePath() {
		return $this->requireConfig('TOGETL_DB');
	}

	/**
	 * @return string 'path' (canonical /about/<uri>) or 'query' (/about?uri=).
	 *   An OPTIONAL presentation toggle, so -- unlike TOGETL_DB -- its absence
	 *   is not a construction bug: hand-built test Registries omit it and get
	 *   the canonical default.
	 */
	public function getUrlForm() {
		return ($this->config['TOGETL_URL_FORM'] ?? 'path') === 'query' ? 'query' : 'path';
	}

	/**
	 * @return string a required config (environment) value. Throws if
	 *   absent: construction (init-environment.php) owns defaults and
	 *   resolution, so a missing key here means someone built a Registry
	 *   without going through it. Somebody fucted up.
	 */
	public function requireConfig( $key ) {
		$value = $this->config[$key] ?? null;
		if( $value === null || $value === '' ) {
			throw new RuntimeException(
				"TOGoS_TS1010_Registry: required config '{$key}' is unset; "
				."construct via init-environment.php (or withConfig() to override it)"
			);
		}
		return $value;
	}

	/**
	 * Magic property access: getFoo() computed settings first, then
	 * lazily-built components via loadFoo() or class instantiation.
	 * Getter results are not cached (they're cheap lookups); component
	 * values are. Unknown names throw.
	 */
	public function __get( $attrName ) {
		$ucf = ucfirst($attrName);
		$getter = "get{$ucf}";
		if( method_exists($this, $getter) ) {
			return $this->$getter();
		}
		if( isset($this->cachedComponents[$attrName]) ) {
			return $this->cachedComponents[$attrName];
		}
		$loader = "load{$ucf}";
		if( method_exists($this, $loader) ) {
			return $this->cachedComponents[$attrName] = $this->$loader();
		}
		$className = "TOGoS_TS1010_{$ucf}";
		if( class_exists($className) ) {
			return $this->cachedComponents[$attrName] = new $className($this);
		}
		throw new Exception("No such component: TOGoS_TS1010_Registry#{$attrName}");
	}

	public function loadDatabase() { return new TOGoS_TS1010_Database($this->getDatabasePath()); }
	public function loadImporter() { return new TOGoS_TS1010_TOGETLTSVImporter($this); }
	public function loadRouter()  { return new TOGoS_TS1010_Router($this); }

	/** Directory holding view templates (src/views/php). */
	public function getViewTemplateDirectory() {
		return $this->projectRootDir.'/src/views/php';
	}
}
