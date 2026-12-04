<?php

/**
 * Detects the flavor of a free-text description and renders it as an HTML
 * fragment.
 *
 * Descriptions come in a few flavors: Markdown, Org, plain text, and the
 * occasional HTML fragment. The authoritative hint is the media type a data:
 * URI carries in its own type slot (`data:text/markdown,...`), read by
 * toHtmlRef(); the document-level `content-type:` header (database predicate
 * togetl:contentType) is a legacy fallback the architect hopes to retire;
 * otherwise (and ONLY otherwise -- a specified type is never overridden by
 * guessing, however unrecognised; non-text majors are not shown as text at
 * all) we guess via detect(), which delegates to togos/tsoft1009's
 * FormatHeuristics and applies a hint-level tail policy there (featureless
 * prose takes the library's flowed-Markdown default; structurally-hinted
 * lines like timestamps and quotes stay plain so their newlines survive;
 * TEF/XML/JSON render escaped).
 *
 * Rich text is parsed for real by togos/tsoft1009 (org/markdown -> model tree
 * -> HTMLEmitter, wrapped as a Fragment root so we get body-only output). The
 * library taints every parse; we vet via its Transform_RefRewriting with
 * urlPolicy() (unsafe live URLs park to data-naughty-* attributes), untaint,
 * and emit — the emitters refuse tainted input, so the "have you sanitized?"
 * question cannot be skipped by accident. Parse warnings surface as visible
 * <div class="c15005-warning"> by the emitter's own convention — deliberate
 * for now (our sources are self-annotating).
 *
 * Remaining stopgaps: the HTML fragment path trusts its source outright
 * (TS1009's HTML parser is the library's named gap), and detect()'s tail
 * policy resolves TEF-incidental shapes but cannot decide genuinely
 * ambiguous syntax.
 */
class TOGoS_TS1010_DescriptionFormatter
{
	// Constants double as recognized togetl:contentType values.
	public const PLAIN = 'text/plain';
	public const MARKDOWN = 'text/markdown';
	public const ORG = 'text/org';
	public const HTML = 'text/html';
	/** Internal decision: declared type is a known non-text major. */
	private const NONTEXT = 'application/x-c15004-non-text';

	/** Hint names whose presence means "this really is the dialect". */
	private const DISTINCTIVE_ORG = [
		'org-directive', 'org-headline', 'org-todo', 'org-link',
		'org-description-list', 'org-planning', 'org-drawer', 'org-literal',
		'org-table-separator',
	];
	private const DISTINCTIVE_MD = [
		'md-atx-heading', 'md-link', 'md-refdef', 'md-fence', 'md-setext',
		'md-table-separator', 'md-bold',
		'atx-h1', // lone `# h1`: Org comment vs md heading; we read it as md
	];

	/** List/table/code shapes both parsers render identically. */
	private const GENERIC_SHAPE_HINTS = ['bullet', 'ordered-item', 'table-row', 'inline-code'];

	/** Hints whose presence, DENSE, makes text look PREFORMATTED -- the one
	 *  condition (architect criterion 2026-12-04) under which hard breaks
	 *  beat the markdown/org default. md-quote absent: quote blocks look
	 *  like markup, not preformatting. Mirrors TS1009's HINT_INFO nature;
	 *  delete with the tables at the 0.4.8 bump. */
	private const LINE_STRUCTURE_HINTS = [
		'org-diary-timestamp', 'org-datestamp', 'org-planning',
		'org-description-list',
	];

	/**
	 * Render a stored IDB-ref literal as HTML. Type precedence: the ref's own
	 * embedded media type (`data:text/markdown,...`), then $fallback (e.g. a
	 * document-level togetl:contentType, which we hope to retire), then
	 * detect() -- but ONLY when no type is specified at all. A specified
	 * type is never overridden by guessing, however odd it looks to us.
	 */
	public static function toHtmlRef( $idbRef, $fallback = null, $ref = 'description' ) {
		$type = TOGoS_TS1010_PageUtil::mediaTypeOf($idbRef) ?: $fallback;
		$class = self::classify($type);
		if( $class === self::NONTEXT ) return self::nonTextNotice($type, $idbRef);
		$text = TOGoS_TS1010_PageUtil::literalText($idbRef);
		if( TOGoS_TS1010_PageUtil::mediaIsBase64($idbRef) ) {
			$bin = base64_decode($text, true);
			if( $bin !== false ) $text = $bin;	// undecodable: show as stored
		}
		return self::toHtml($text, $class, $ref);
	}

	/**
	 * Render $text as an HTML fragment (no wrapping <div>; callers supply it).
	 * $declared, e.g. a togetl:contentType value, wins over detection;
	 * $ref labels the source for provenance in any emitted parse warnings.
	 * Prefer toHtmlRef() when the undecoded IDB ref is at hand.
	 */
	public static function toHtml( $text, $declared = null, $ref = 'description' ) {
		switch( self::resolveType($text, $declared) ) {
			case self::HTML:
				// TODO sanitize with a real allowlist (strip scripts, unsafe URL
				// schemes, event handlers) rather than trusting the source;
				// waiting on TS1009's HTML parser, per its README.
				return $text;
			case self::MARKDOWN:
				return self::renderParsed(
					TOGoS_TS1009_Parser_MarkdownParser::parse($text, $ref));
			case self::ORG:
				return self::renderParsed(TOGoS_TS1009_Parser_OrgTransform::associate(
					TOGoS_TS1009_Parser_OrgParser::parse($text, $ref)));
			case self::NONTEXT:
				return self::nonTextNotice($declared);
			case self::PLAIN:
			default:
				return self::renderPlain($text);
		}
	}

	/**
	 * Classify a declared content type (or null/'' for "unspecified").
	 * Returns a renderable flavour, NONTEXT for known non-text majors, or
	 * null meaning "no type specified -- detection may guess". Specified
	 * but unrecognised types are LEFT ALONE (architect rule): rendered as
	 * plain escaped text, never re-guessed into markdown/org.
	 */
	private static function classify( $declared ) {
		if( $declared === null || trim($declared) === '' ) return null;
		$canon = TOGoS_TS1009_Common_ContentTypes::normalize($declared);
		$mapped = self::fromLibraryType($canon);
		if( $mapped !== null ) return $mapped;
		// Known non-text majors must not be shown as text; anything else
		// (text/* or unparseable) degrades to escaped plain.
		return preg_match('#^(image|audio|video|font|model)/#', $canon)
			? self::NONTEXT : self::PLAIN;
	}

	/** Placeholder for non-text content: type badge + raw link, no body. */
	private static function nonTextNotice( $declared, $idbRef = null ) {
		$type = self::escape(TOGoS_TS1009_Common_ContentTypes::normalize($declared));
		$out = '<span class="nontext" title="non-text content type; not rendered as text">'
			.'<b>'.$type.'</b> content</span>';
		if( $idbRef !== null ) {
			list($head) = TOGoS_TS1010_PageUtil::splitPipeline($idbRef);
			$out .= ' <a class="lit-ref" href="'.self::escape($head).'"'
				.' title="exact stored value">raw</a>';
		}
		return $out;
	}

	/**
	 * Guess the flavor of $text using togos/tsoft1009's FormatHeuristics
	 * throughout -- score() for evidence, decide() for the verdict -- with
	 * one DENSITY-gated override, informed by render-behaviour probes
	 * (2026-12-04, refined same day on the joelets note):
	 *
	 *  - Text whose lines are MOSTLY (>=50%) LINE_STRUCTURE_HINTS (diary/date
	 *    stamps, planning, `::` lists, quotes) is a LOG: neither parser
	 *    preserves its per-line breaks, so PLAIN's nl2br wins the veto.
	 *    Sparse structural lines among prose (a dated addendum to a paragraph
	 *    note) are incidental -- the dialect verdict flows it correctly.
	 *  - Everything else defers to the library: featureless prose flows as its
	 *    Markdown default (source hard-wraps are formatting, not content --
	 *    architect call); bullets, ordered lists, bare pipe tables and inline
	 *    code all render as real <ul>/<table>/<code> through its Org/Markdown
	 *    verdicts (an earlier blanket veto discarded them, and a star-line
	 *    special rule proved redundant -- the library reaches Org for `* `
	 *    bullets via its generic-shape tiebreak on its own).
	 *  - Stops (HTML/XML/JSON/TEF), empty and preformat-dominated text stay
	 *    the library's call via fromLibraryType(); the genuine Org/Markdown
	 *    tie (AMBIGUOUS) resolves to Markdown, the forgiving superset.
	 *
	 * Declared content-types (data: URI slot, togetl:contentType) still
	 * outrank all of this -- the guess only serves the untyped.
	 *
	 * @see TOGoS_TS1009_Parser_FormatHeuristics
	 */
	public static function detect( $text ) {
		$hints = TOGoS_TS1009_Parser_FormatHeuristics::score(new Nife_StringBlob($text));
		$lib = TOGoS_TS1009_Parser_FormatHeuristics::decide($hints);
		if( $lib === TOGoS_TS1009_Common_ContentTypes::AMBIGUOUS ) {
			return self::MARKDOWN; // genuine dialect tie: forgiving superset wins
		}
		$mapped = self::fromLibraryType($lib);
		if( $lib !== TOGoS_TS1009_Common_ContentTypes::ORG
			&& $lib !== TOGoS_TS1009_Common_ContentTypes::MARKDOWN ) {
			return $mapped === null ? self::PLAIN : $mapped; // stops + preformat
		}
		foreach( self::DISTINCTIVE_ORG as $hint ) {
			if( isset($hints[$hint]) ) return self::ORG;
		}
		foreach( self::DISTINCTIVE_MD as $hint ) {
			if( isset($hints[$hint]) ) return self::MARKDOWN;
		}
		foreach( self::GENERIC_SHAPE_HINTS as $hint ) {
			if( isset($hints[$hint]) ) return $mapped; // both parsers render it
		}
		/* Line-structure hints get a DENSITY test, not a presence test:
			activity logs carry a timestamp/quote on essentially every line
			(breaks ARE the content -> PLAIN), while prose with the odd
			`[2026-10-27T17:10]:` addendum is a note, not a log -- the
			dialect verdict (Org flows it properly) wins there. */
		$structural = 0;
		foreach( self::LINE_STRUCTURE_HINTS as $hint ) $structural += $hints[$hint] ?? 0;
		if( $structural > 0 ) {
			$content = max(1, $hints['content-line'] ?? 1);
			return $structural / $content >= 0.5 ? self::PLAIN : $mapped;
		}
		return $mapped; // featureless: the library's flowed-Markdown default
	}

	/**
	 * RefRewriting policy: script-scheme URLs (javascript:, vbscript:, and
	 * evasion forms like java\tscript: — detection delegated to the library's
	 * isScriptSchemeUrl) plus file: lose their live URL and park the original
	 * in Attr:naughty (rendered as data-naughty-href/src: visible in page
	 * source, inert). data: URLs deliberately stay live per the library's
	 * documented stance — browsers refuse top-level data: navigation and
	 * data:image inline srcs are legitimate. Idempotent: nodes with no live
	 * URL pass through, preserving anything already parked.
	 */
	public static function urlPolicy( array $ref ) {
		$url = $ref['actual'] ?? null;
		if( $url === null ) return $ref;
		$stripped = str_replace(["\t", "\n", "\r"], '', ltrim($url));
		if( TOGoS_TS1009_Transform_RefRewriting::isScriptSchemeUrl($url)
			|| preg_match('#^file:#i', $stripped) ) {
			return ['type' => $ref['type'], 'actual' => null, 'naughty' => $url];
		}
		return $ref;
	}

	private static function resolveType( $text, $declared ) {
		$class = self::classify($declared);
		return $class === null ? self::detect($text) : $class;
	}

	/**
	 * Map a library ContentTypes value onto this class's four renderable
	 * flavors; null for anything unrecognized (caller falls through). Types
	 * without a dedicated renderer here (TEF/XML/JSON) are safest escaped.
	 */
	private static function fromLibraryType( $libraryType ) {
		switch( $libraryType ) {
			case TOGoS_TS1009_Common_ContentTypes::ORG: return self::ORG;
			case TOGoS_TS1009_Common_ContentTypes::MARKDOWN: return self::MARKDOWN;
			case TOGoS_TS1009_Common_ContentTypes::HTML: return self::HTML;
			case TOGoS_TS1009_Common_ContentTypes::PLAIN:
			case TOGoS_TS1009_Common_ContentTypes::TEF:
			case TOGoS_TS1009_Common_ContentTypes::XML:
			case TOGoS_TS1009_Common_ContentTypes::JSON: return self::PLAIN;
			case TOGoS_TS1009_Common_ContentTypes::AMBIGUOUS:
				// Org and Markdown tie; Markdown is the forgiving superset
				// (`# h1` becomes a heading there, a comment in Org).
				return self::MARKDOWN;
			default: return null;
		}
	}

	/**
	 * Vet the freshly-parsed (tainted) tree, declare it safe by our policy,
	 * re-root as a Fragment for body-only output, and emit.
	 */
	private static function renderParsed( array $tree ) {
		$tree = TOGoS_TS1009_Transform_RefRewriting::rewrite($tree, [self::class, 'urlPolicy']);
		$tree = TOGoS_TS1009_Common_Taint::untaint($tree);
		$fragment = [
			'classRef' => TOGoS_TS1009_Common_NodeTypes::FRAGMENT,
			'children' => $tree['children'] ?? [],
		];
		return (string) TOGoS_TS1009_Emitter_HTMLEmitter::format($fragment);
	}

	private static function renderPlain( $text ) {
		return nl2br(self::escape($text), false);
	}

	private static function escape( $text ) {
		return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
