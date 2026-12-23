<?php

/**
 * View rendering and presentation helpers shared by page actions.
 *
 * Views are plain PHP files under src/views/php; emitView extracts the params
 * (plus $PU, and the merged set as $viewVars) and includes the template,
 * URIs are stored fully expanded in the DB, so display-only prefix
 * compression happens here, never in the data.
 */
class TOGoS_TS1010_PageUtil extends TOGoS_TS1010_Component
{
	/** Root of the 3D parts number space. */
	public const PARTS_OID_ROOT = 'urn:oid:1.3.6.1.4.1.44868.265.';
	/** Workshop arcs (enterprise number 44868); WS*-minted items share
	 *  the .260 base, pickling jars (JARSB-) their own .262. */
	public const WORKSHOP_OID_ROOT = 'urn:oid:1.3.6.1.4.1.44868.260.';
	public const JARSB_OID_ROOT = 'urn:oid:1.3.6.1.4.1.44868.262.';

	/**
	 * WS-family prefixes for workshop (.260) subjects, chosen by their
	 * rdf:type -- the mirror of Scratch38-S0036's rule that any WS+-digits
	 * mints onto the shared base and the prefix only HINTS the class.
	 * Unknown types (and untyped subjects) display as WSITEM-. Event
	 * families are enumerated here because instance streams stay
	 * ontology-free: no subclass lookup available to generalize it.
	 */
	public const WS_NAME_PREFIX_BY_TYPE = [
		TOGoS_TS1010_Parts::WORK.'Project' => 'WSPROJECT-',
		TOGoS_TS1010_Parts::WORK.'Task' => 'WSTASK-',
		TOGoS_TS1010_Parts::WORK.'Order' => 'WSORDER-',
		TOGoS_TS1010_Parts::WORK.'Batch' => 'WSBATCH-',
		TOGoS_TS1010_Parts::WORK.'ItemBatch' => 'WSBATCH-',
		TOGoS_TS1010_Parts::WORK.'CoatApplication' => 'WSEVENT-',
		TOGoS_TS1010_Parts::WORK.'SandingOperation' => 'WSEVENT-',
		TOGoS_TS1010_Parts::WORK.'WorkshopActivity' => 'WSEVENT-',
	];

	/** Display-only prefix compression; keys are prefixes, values short forms.
	 *  First-match wins, so longer prefixes must come before their parents. */
	protected static $displayPrefixes = [
		'tag:nuke24.net,2026-11:togetl:tef:' => 'tef:',
		// Before the generic togetl: entry: the import hex abbreviated
		// git-style (full value in the statement table's title/hover).
		'tag:nuke24.net,2026-11:togetl:document-imports:' => 'import:',
		'tag:nuke24.net,2026-11:togetl:' => 'togetl:',
		'tag:nuke24.net,2026-11:3dparts:' => '3dparts:',
		'tag:nuke24.net,2026-11:general:' => 'general:',
		// Canonical short names (how these subjects are written in source TEF),
		// for display. The file aliases (e.g. `wsitem:` in #alias tables) are a
		// separate concern; see the document view for file fidelity.
		// (The .265 part-number subtree is handled by partIdName() -- its
		// display prefix depends on the numeric range. Enterprise number is
		// 44868; data still showing 44848 predates the importer typo fix and
		// deliberately gets NO abbreviation, keeping stale imports visible.)
		self::WORKSHOP_OID_ROOT => 'WSITEM-',
		// Print-log vocabulary (3DPrintingLog.org dialect).
		'tag:nuke24.net,2026-11:workshop:' => 'workshop:',
		'tag:nuke24.net,2026-11:prints:' => 'print:',
		'tag:nuke24.net,2026-11:notes:' => 'note:',
		'tag:nuke24.net,2026-11:thingies:anchor:' => 'anchor:',
		'tag:nuke24.net,2026-11:thingies:gcode:' => 'gcode:',
		'http://www.w3.org/1999/02/22-rdf-syntax-ns#' => 'rdf:',
		'http://www.w3.org/2000/01/rdf-schema#' => 'rdfs:',
		'http://www.w3.org/2001/XMLSchema#' => 'xsd:',
		// Prose-family vocabularies (see Parts::TEXT).
		'http://purl.org/dc/terms/' => 'dcterms:',
		'http://purl.org/dc/elements/1.1/' => 'dc:',
		'http://rdfs.org/sioc/ns#' => 'sioc:',
		// Event-shaped record vocabularies (see Parts::SOSA_*).
		'http://www.w3.org/ns/sosa/' => 'sosa:',
		'http://www.w3.org/ns/prov#' => 'prov:',
		'urn:oid:1.3.6.1.4.1.44868.257.' => 'M4909T-',
	];

	protected $pageUtilParams;
	/** @var int instance counter for literal hover popover ids. */
	private $literalPopSeq = 0;

	/**
	 * @param array $pageUtilParams PER-INSTANCE presentation settings —
	 *   deliberately NOT web-request parameters (those go to PageAction).
	 *   The entry point/composer knows where the rendered page sits relative
	 *   to the app root and passes 'basePath' accordingly ('' or absent =
	 *   dot-relative, the zero-config default for app-served pages; '../'
	 *   when embedding the fragment one directory deep; '/app' for a known
	 *   absolute mount).
	 */
	public function __construct( TOGoS_TS1010_Registry $registry, array $pageUtilParams = [] ) {
		parent::__construct($registry);
		$this->pageUtilParams = $pageUtilParams;
	}

	public function templateFile( $viewName ) {
		$file = $this->registry->getViewTemplateDirectory().'/'.$viewName.'.php';
		if( !file_exists($file) ) {
			throw new RuntimeException("No view template for '{$viewName}': {$file}");
		}
		return $file;
	}

	/** Merge the framework handle and the self-reference into a view's vars. */
	protected function fortifyViewParams( array $viewVars ) {
		// $PU merged FIRST: array-union favors existing keys, so an explicit
		// $viewVars['PU'] can never replace the framework handle mid-template.
		// Note nothing request-derived enters here any more: view vars come
		// only from getTemplateParameters(); presentation settings arrive via
		// the PageUtil constructor's $pageUtilParams.
		$viewVars = ['PU' => $this] + $viewVars;
		$viewVars['viewVars'] = $viewVars;
		return $viewVars;
	}

	/**
	 * One uniform section structure for the entity pages: a <details
	 * .sect> whose <summary> wraps an h2.section-h (heading content in a
	 * summary is explicitly spec-allowed), opened and closed as a pair so
	 * the body streams inline like every other view construct. Every
	 * section is therefore foldable; the ONLY per-call-site decision is
	 * $open — which sections start collapsed is one word to change.
	 * Styles live in base.css (cross-fragment by nature).
	 */
	public function emitSectionStart( $label, $open = true, $count = null ) {
		echo '<details class="sect"' . ($open ? ' open' : '') . '><summary>'
			.'<h2 class="section-h">'.$this->e($label)
			.($count !== null ? ' <span class="muted">('.$this->e($count).')</span>' : '')
			.'</h2></summary>';
	}
	public function emitSectionEnd() {
		echo '</details>';
	}

	/**
	 * Include a view, streaming straight to php://output (no buffering).
	 * The primitive; viewBlob() wraps this for Nife responses.
	 */
	public function emitView( $viewName, array $viewVars = [] ) {
		$viewVars = $this->fortifyViewParams($viewVars);
		extract($viewVars, EXTR_SKIP);
		include $this->templateFile($viewName);
	}

	/**
	 * A view as a Nife_Blob. Nife_OutputBlob is echo-aware: when the response is
	 * sent via Nife_Util::outputResponse this streams with no buffering at all;
	 * only if something stringifies it (an embedding host wanting a body
	 * string) do ob_* functions capture it then.
	 */
	public function viewBlob( $viewName, array $viewVars = [] ) {
		$viewVars = $this->fortifyViewParams($viewVars);
		return new Nife_OutputBlob(function() use ( $viewName, $viewVars ) {
			extract($viewVars, EXTR_SKIP);
			include $this->templateFile($viewName);
		});
	}

	public function emitHtmlBoilerplate( $title, array $extraViewVars = [] ) {
		$this->emitView('html-boilerplate', ['title'=>$title] + $extraViewVars);
	}
	public function emitHtmlFooter( array $extraViewVars = [] ) {
		$this->emitView('html-footer', $extraViewVars);
	}

	/** Escape a scalar for HTML text. */
	public function e( $value ) {
		return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Build a URL for a generated page. Default is dot-relative to the
	 * current page's directory: app-served pages are depth-1 siblings of
	 * each other, so relative links survive whatever prefix reaches the
	 * router (subdirectory, reverse-proxy rewrites, plain root) with no
	 * configuration. basePath (a PageUtil construction param; see
	 * Router::rootRelativeBasePath for deriving it from the request) forces
	 * a different prefix — trusted composer input, never request input,
	 * hence no sanitizing.
	 */
	public function url( $path, array $query = [] ) {
		$qs = $query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '';
		$base = (string)($this->pageUtilParams['basePath'] ?? './');
		if( $base === '' ) $base = './';
		if( substr($base, -1) !== '/' ) $base .= '/';
		return $base.ltrim($path, '/').$qs;
	}

	/**
	 * Percent-encode a URI for embedding as a PATH COMPONENT -- one
	 * literal-slash-delimited segment (e.g. /about/<here>). What the
	 * surrounding grammar forces escaped: '/' (it would end the segment --
	 * the Router splits on literal slashes before its single decode),
	 * '?' and '#' (they start the query/fragment), '%' (every escape
	 * starts with it), spaces/control. ':' and ',' are unforced (RFC 3986
	 * allows both in segments; ':' is legal from the first segment's
	 * position after scheme/authority too) and stay literal because the
	 * corpus is tag:/urn: saturated and commas join tag: authorities --
	 * readability without a hair of ambiguity.
	 */
	public static function minimallyUriEncodePathComponent( $uri ) {
		return str_replace(['%3A', '%2C'], [':', ','], rawurlencode($uri));
	}

	/**
	 * Percent-encode a URI for embedding as a QUERY STRING VALUE -- the
	 * part after a key's '=' up to the next '&'. There '/' is pure data
	 * (no parser treats a bare slash as structure mid-value), so it is
	 * released on top of the stricter component encoding; '&' '=' stay
	 * escaped (pair grammar), '#' stays escaped (ends the query), and
	 * so does '?' -- legal in a value by the letter of the RFC, but
	 * intermediaries mumble over it, and unlike ':'/','/'' literalness
	 * buys our values nothing. Comma and colon stay literal as in path
	 * components; both spellings resolve identically either way.
	 */
	public static function minimallyUriEncodeQsValue( $uri ) {
		return str_replace('%2F', '/', self::minimallyUriEncodePathComponent($uri));
	}

	/**
	 * The canonical entity page. The path form (/about/<uri>) is canonical;
	 * the query form (/about?uri=) remains the fallback and is what gets
	 * generated when TOGETL_URL_FORM is 'query' (deploys that can't surface
	 * PATH_INFO). Each embedding uses its own minimal encoder: colons and
	 * commas literal in both, slashes additionally literal in the query.
	 * $view appends ?view=.
	 */
	public function aboutUrl( $uri, $view = null ) {
		$viewQs = $view === null ? '' : '?view='.rawurlencode($view);
		if( $this->registry->getUrlForm() === 'query' ) {
			return $this->url('/about').'?uri='.self::minimallyUriEncodeQsValue($uri)
				.($view === null ? '' : '&view='.rawurlencode($view));
		}
		return $this->url('/about/'.self::minimallyUriEncodePathComponent($uri)).$viewQs;
	}
	public function importUrl( $source ) {
		return $this->url('/import', ['source'=>$source]);
	}

	/**
	 * Link an IDB ref; refs become links, literals render as decoded quoted
	 * text with a rich hover (literalPopover) and a link to the raw value,
	 * blank nodes as plain text. A stored
	 * ref may carry a `|`-pipeline tail (see splitPipeline); hrefs only ever
	 * use the head (the only URI-shaped part), and any tail that the href or
	 * displayed text elides is flagged with a pendingNote().
	 */
	public function refLink( $idbRef ) {
		list($head, $tail) = self::splitPipeline($idbRef);
		if( $this->isLiteral($head) ) {
			return $this->literalPopover($idbRef).' '.
				'<a class="lit-ref" href="'.$this->e($head).'" title="exact stored value">ref</a>'.
				($tail !== null ? ' '.$this->pendingNote($tail) : '');
		}
		if( $this->isBlank($idbRef) ) {
			return '<span class="ref-value">'.$this->e($idbRef).'</span>';
		}
		// Subject links address the app, not the raw ref, so the full stored
		// value (pipeline included) is the correct query parameter; the title
		// keeps it recoverable where views clip the text (statement tables).
		return '<a class="uri" href="'.$this->e($this->aboutUrl($idbRef)).'"'
			.' title="'.$this->e($idbRef).'">'
			.$this->e($this->shortRef($idbRef)).'</a>';
	}

	/**
	 * Split a stored IDB ref into its head (the only valid URI) and the
	 * `|`-pipeline tail (datatype and possible future annotations). Tail is
	 * null when there is no pipeline or nothing after the bar.
	 */
	public static function splitPipeline( $ref ) {
		$bar = strpos($ref, '|');
		if( $bar === false ) return [$ref, null];
		$tail = substr($ref, $bar + 1);
		return [substr($ref, 0, $bar), $tail === '' ? null : $tail];
	}

	/** Marks a display value whose pipeline tail we deliberately do not interpret yet. */
	public function pendingNote( $tail ) {
		return '<span class="pending" title="pipeline tail: '.$this->e($tail).'">(to be decoded)</span>';
	}

	/**
	 * Decode a data: literal to display text: strip the `data:` scheme, its
	 * mediating comma, and the `|`-pipeline tail (e.g. `|xsd:integer`), then
	 * percent-decode. Splitting on `|` happens BEFORE decoding, so a `%7C`
	 * inside the text survives rather than reading as a delimiter.
	 *
	 * Formally the stored object is a pipeline of `|`-separated URI/URI-like
	 * tokens (see DEVLOG "IDB ref"): the head is the value, trailing segments
	 * describe its datatype (and possibly future annotations). We display the
	 * head only and drop the tail for now; note the tail is stored verbatim
	 * alias-relative (`|xsd:integer`, not the expanded XSD URI; see
	 * TOGETLTSVParser::expandHead). Surfacing datatypes is tracked in TODO.org.
	 *
	 * Trailing whitespace is stripped (display only): many source comments end
	 * in a newline, which would otherwise wrap the closing quote to the next
	 * line. The raw value (encoding and whitespace intact) lives in the ref
	 * link's href; hovers show decoded text (literalPopover).
	 */
	public static function literalText( $object ) {
		if( strpos($object, 'data:') !== 0 ) return $object;
		$rest = substr($object, strlen('data:'));
		$comma = strpos($rest, ',');
		if( $comma !== false ) $rest = substr($rest, $comma + 1);
		$bar = strpos($rest, '|');
		if( $bar !== false ) $rest = substr($rest, 0, $bar);
		return rtrim(rawurldecode($rest));
	}

	/**
	 * Rich literal hover: the display label wrapped in a Popover-API
	 * trigger whose panel (anchor-positioned, so it escapes the
	 * overflow-clipped table cells) carries the FULL decoded text
	 * (wrapping, selectable) plus the exact stored value and a copy-raw
	 * button. Progressive enhancement: the trigger keeps a raw-value
	 * title= for no-JS/no-API contexts (embedded fragments, old
	 * browsers); www/lithover.js drops it only where the popover works,
	 * and handles hover/focus opening and click-pinning.
	 *
	 * $label overrides the visible text (callers with custom clipping);
	 * null defaults to the decoded literal.
	 */
	public function literalPopover( $idbRef, $label = null ) {
		list($head, $tail) = self::splitPipeline($idbRef);
		if( $label === null ) $label = self::literalText($head);
		$id = 'lit-pop-'.(++$this->literalPopSeq);
		$raw = $this->e($idbRef);
		$decoded = $this->e(self::literalText($idbRef));
		$tailHtml = $tail === null ? ''
			: '<span class="pop-tail">pipeline: <code>|'.$this->e($tail).'</code></span>';
		return '<span class="lithover" tabindex="0" title="'.$raw.'"'
			.' style="anchor-name:--'.$id.'" aria-describedby="'.$id.'">'
			.'<span class="literal">'.$this->e($label).'</span>'
			.'<span class="lit-pop" id="'.$id.'" popover="auto" role="tooltip"'
			.' style="position-anchor:--'.$id.';">'
			.'<span class="pop-dec">'.$decoded.'</span>'
			.$tailHtml
			.'<span class="pop-raw"><code>'.$raw.'</code></span>'
			.'<button class="pop-copy" type="button">copy raw</button>'
			.'</span></span>';
	}

	/**
	 * The media type in a data: URI's own type slot (`data:text/markdown,...`),
	 * or null when absent/empty (`data:,...`). This is the authoritative
	 * per-value type when a source bothers to carry one: it should outrank the
	 * document-level `togetl:contentType` hint, which in turn outranks guessing.
	 */
	public static function mediaTypeOf( $idbRef ) {
		if( strpos($idbRef, 'data:') !== 0 ) return null;
		$rest = substr($idbRef, strlen('data:'));
		$comma = strpos($rest, ',');
		if( $comma === false ) return null;
		$type = substr($rest, 0, $comma);
		$semi = strpos($type, ';');
		if( $semi !== false ) $type = substr($type, 0, $semi);	// drop parameters
		return $type === '' ? null : $type;
	}

	/**
	 * Does the data: URI's parameter zone declare a base64 body? (Reporting
	 * the type alongside base64 is deliberate: a specified type is never
	 * treated as unspecified; mediaIsBase64 tells the display layer the
	 * body needs decoding before reading, or not at all for non-text.)
	 */
	public static function mediaIsBase64( $idbRef ) {
		if( strpos($idbRef, 'data:') !== 0 ) return false;
		$rest = substr($idbRef, strlen('data:'));
		$comma = strpos($rest, ',');
		if( $comma === false ) return false;
		$semi = strpos($rest, ';');
		if( $semi === false || $semi > $comma ) return false;
		foreach( explode(';', substr($rest, $semi + 1, $comma - $semi - 1)) as $param ) {
			if( strcasecmp(trim($param), 'base64') === 0 ) return true;
		}
		return false;
	}

	/**
	 * "A", "A & B", "A, B, & C" -- comma-separated with the OPERATOR WORD
	 * preceded by the Oxford comma (architect-approved punctuation).
	 */
	public static function oxfordize( $opWord = 'and', array $items = [] ) {
		$items = array_values($items);
		$n = count($items);
		if( $n === 0 ) return '';
		if( $n === 1 ) return (string)$items[0];
		if( $n === 2 ) return $items[0].' '.$opWord.' '.$items[1];
		return implode(', ', array_slice($items, 0, -1))
			.', '.$opWord.' '.$items[$n - 1];
	}

	/**
	 * THE short-form-to-URI expander: takes a display URI or an
	 * entity-ID shorthand ('note:xyz', 'import:abcd', 'WSITEM-475',
	 * 'wsproject-475', 'gfm023', 'JARSB-45' -- the forms shortRef emits
	 * and, for the numeric arcs, the family spellings Scratch38-S0036
	 * mints), returns the long URI, or null when nothing known expands
	 * it. Direction is in the name: shorthand IN, URI OUT.
	 *
	 * Two branches, one doorway:
	 * 1. displayPrefixes, reversed (built lazily; longest short-prefix
	 *    first; ':' terminators keep prefixes mutually unambiguous).
	 * 2. numeric ID arcs: any WS+-digits on the workshop base (.260),
	 *    JARSB on .262, gfm/bt/p via parsePartIdName (.265 offsets,
	 *    round-trip-checked there) -- sibling rules, same file as the
	 *    partIdName they invert.
	 *
	 * Prefix matching is case-insensitive; the remainder keeps the
	 * caller's case (slugs are case-sensitive identities). Bare digits,
	 * sub-1000 p, and prose expand to nothing. Absolute URIs expand to
	 * THEMSELVES (identity), completing the invariant
	 * expandShorthandUri(shortRef($uri)) === $uri: shortRef already
	 * passes through what it cannot shorten, and paste-a-full-URI was
	 * behaviour the old display scan gave for free.
	 */
	public static function expandShorthandUri( $text ) {
		$t = trim((string)$text);
		if( $t === '' ) return null;
		static $reverse = null;
		if( $reverse === null ) {
			$reverse = [];
			foreach( self::$displayPrefixes as $long => $short ) $reverse[$short] = $long;
			uksort($reverse, function( $a, $b ) { return strlen($b) <=> strlen($a); });
		}
		foreach( $reverse as $short => $long ) {
			if( stripos($t, $short) === 0 ) return $long.substr($t, strlen($short));
		}
		$m = [];
		if( preg_match('/^ws[a-z]+-(\d{1,9})$/i', $t, $m) ) return self::WORKSHOP_OID_ROOT.$m[1];
		if( preg_match('/^jarsb-(\d{1,9})$/i', $t, $m) ) return self::JARSB_OID_ROOT.$m[1];
		$digits = self::parsePartIdName($t);
		if( $digits !== null ) return self::PARTS_OID_ROOT.$digits;
		// Absolute URIs expand to themselves: shortRef passes through
		// whatever it cannot shorten, so pasted full URIs (and every
		// unabbreviated subject) round-trip as the identity case.
		if( preg_match('#^(https?://|urn:|tag:)#i', $t) ) return $t;
		return null;
	}

	public function shortRef( $uri ) {
		if( strpos($uri, self::PARTS_OID_ROOT) === 0 ) {
			$name = self::partIdName(substr($uri, strlen(self::PARTS_OID_ROOT)));
			if( $name !== null ) return $name;
		}
		foreach( self::$displayPrefixes as $prefix => $short ) {
			if( strpos($uri, $prefix) === 0 ) return $short.substr($uri, strlen($prefix));
		}
		return $uri;
	}

	/**
	 * shortRef() plus workshop family refinement: a .260 URI is named by
	 * the display prefix of whichever rdf:type carries one (WSPROJECT-,
	 * WSTASK-, ...), falling back to WSITEM- for unknown or unloaded
	 * types. Callers that have types loaded (entity pages, search rows)
	 * pass them; everything else keeps calling plain shortRef().
	 */
	public function displayRef( $uri, array $types = [] ) {
		if( strpos($uri, self::WORKSHOP_OID_ROOT) === 0 ) {
			$tail = substr($uri, strlen(self::WORKSHOP_OID_ROOT));
			if( preg_match('/^\d+$/', $tail) ) {
				foreach( $types as $type ) {
					$prefix = self::WS_NAME_PREFIX_BY_TYPE[$type] ?? null;
					if( $prefix !== null ) return $prefix.$tail;
				}
				return 'WSITEM-'.$tail;
			}
		}
		return $this->shortRef($uri);
	}

	/**
	 * The one status-chip renderer: a .status pill holding the claim's
	 * .val plus optional .when, tinted through Parts::statusChipClass
	 * (base.css .status-* paints it). With $href it wraps as an anchor
	 * (entity pages link the observation node), $title decorating it.
	 * Consumers are nice-head's status row and /projects cards; the
	 * null/em-dash case stays with each caller -- they differ per
	 * surface (a .plain chip there, an empty table cell here).
	 * @param array $claim a Parts::statusClaims-shaped entry:
	 *   ['value'=>string,'time'=>string|null,...]
	 */
	public function statusChip( array $claim, $href = null, $title = null ) {
		$tint = TOGoS_TS1010_Parts::statusChipClass($claim['value']);
		$cls = 'status'.($tint !== '' ? ' '.$tint : '');
		$inner = '<span class="val">'.$this->e($claim['value']).'</span>';
		if( $claim['time'] !== null )
			$inner .= '<span class="when">'.$this->e($claim['time']).'</span>';
		if( $href !== null )
			return '<a class="'.$cls.'" href="'.$this->e($href).'"'
				.($title !== null ? ' title="'.$this->e($title).'"' : '').'>'.$inner.'</a>';
		return '<span class="'.$cls.'">'.$inner.'</span>';
	}

	/**
	 * Display name for the numeric tail of a part OID, per the "Part IDs"
	 * section of 3DPrintingLog.org -- the range picks the prefix:
	 *   gfm + G :: 500 + G      (e.g. 523 -> gfm023)
	 *   bt  + B :: 600 + B      (e.g. 613 -> bt013)
	 *   p   + P :: P            (1000+; p-numbers below 1000 are disallowed)
	 * Null for unassigned/invalid ranges and non-numeric tails, so callers
	 * show the full URI rather than inventing a name.
	 */
	public static function partIdName( $tail ) {
		if( !preg_match('/^\d+$/', $tail) ) return null;
		$n = (int)$tail;
		if( $n >= 500 && $n < 600 ) return 'gfm'.str_pad($n - 500, 3, '0', STR_PAD_LEFT);
		if( $n >= 600 && $n < 700 ) return 'bt'.str_pad($n - 600, 3, '0', STR_PAD_LEFT);
		if( $n >= 1000 ) return 'p'.$n;
		return null;
	}

	/**
	 * Inverse of partIdName: a part display name (bt013, gfm023, p1148)
	 * back to its .265-arc digits -- defined as exactly what partIdName
	 * round-trips, so out-of-range spellings (gfm123, bt250, p01234)
	 * that would alias other entities' URIs return null instead. Lives
	 * beside the minting rule (Scratch38-S0036's shortNameToUri mirrors
	 * the in-range forms).
	 */
	public static function parsePartIdName( $name ) {
		$m = [];
		$name = strtolower(trim((string)$name));
		if( preg_match('/^gfm(\d{3})$/', $name, $m) ) $tail = (string)(500 + (int)$m[1]);
		elseif( preg_match('/^bt(\d{3})$/', $name, $m) ) $tail = (string)(600 + (int)$m[1]);
		elseif( preg_match('/^p(\d{4,})$/', $name, $m) ) $tail = $m[1];
		else return null;
		// Round-trip check: accept only names partIdName would itself mint
		// for that tail. Without it the inverse is wider than the minting
		// rule -- gfm123 would promote bt023, gfm999 would reach into the
		// p range, bt250 would land on the unassigned 850s, p01234 would
		// alias the canonical p1234.
		return self::partIdName($tail) === $name ? $tail : null;
	}

	public function isLiteral( $ref ) {
		return TOGoS_TS1010_Parts::isLiteral($ref);
	}
	public function isBlank( $ref ) {
		return strpos($ref, '_:') === 0;
	}
}
