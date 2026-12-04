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
 * otherwise we guess — detect(), which delegates to togos/tsoft1009's
 * FormatHeuristics and applies a tail policy there (featureless prose stays
 * plain so hard newlines survive; TEF/XML/JSON render escaped).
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

	/**
	 * Render a stored IDB-ref literal as HTML. Type precedence: the ref's own
	 * embedded media type (`data:text/markdown,...`), then $fallback (e.g. a
	 * document-level togetl:contentType, which we hope to retire), then
	 * detect().
	 */
	public static function toHtmlRef( $idbRef, $fallback = null, $ref = 'description' ) {
		$type = TOGoS_TS1010_PageUtil::mediaTypeOf($idbRef) ?: $fallback;
		return self::toHtml(TOGoS_TS1010_PageUtil::literalText($idbRef), $type, $ref);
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
			case self::PLAIN:
			default:
				return self::renderPlain($text);
		}
	}

	/**
	 * Guess the flavor of $text by delegating to togos/tsoft1009's
	 * FormatHeuristics and applying our tail policy to the same evidence.
	 *
	 * The library's decide() is tuned for whole documents; untyped literals
	 * here are TEF field values, where diary-style dates and leading '>' or
	 * numeric list lines are incidental, not dialect evidence. So a rich
	 * classification requires a DISTINCTIVE_ORG/DISTINCTIVE_MD hint (or a
	 * line-initial `* ` -- the Org single-star headline the library cannot
	 * claim uniquely against Markdown bullets; we keep the legacy Org
	 * reading). Featureless prose stays PLAIN, so hard newlines survive via
	 * nl2br rather than the library's flowed-as-Markdown default; plain
	 * bullet lists read as Markdown. Non-dialect stops (TEF/XML/JSON) and
	 * preformat-dominated text render PLAIN; an unresolved Org/Markdown tie
	 * goes to Markdown, the forgiving superset.
	 *
	 * The remaining ambiguity is fundamental, not a parser gap, so declared
	 * content-types (data: URI slot, togetl:contentType) remain the way to
	 * force a reading -- and real Org sources arrive typed already.
	 *
	 * @see TOGoS_TS1009_Parser_FormatHeuristics
	 */
	public static function detect( $text ) {
		$hints = TOGoS_TS1009_Parser_FormatHeuristics::score(new Nife_StringBlob($text));
		$lib = TOGoS_TS1009_Parser_FormatHeuristics::decide($hints);
		if( $lib !== TOGoS_TS1009_Common_ContentTypes::ORG
			&& $lib !== TOGoS_TS1009_Common_ContentTypes::MARKDOWN
			&& $lib !== TOGoS_TS1009_Common_ContentTypes::AMBIGUOUS ) {
			$mapped = self::fromLibraryType($lib); // HTML/XML/JSON/TEF/PLAIN
			return $mapped === null ? self::PLAIN : $mapped;
		}
		foreach( self::DISTINCTIVE_ORG as $hint ) {
			if( isset($hints[$hint]) ) return self::ORG;
		}
		if( preg_match('/^\*+\s/m', $text) ) return self::ORG; // line-initial star
		foreach( self::DISTINCTIVE_MD as $hint ) {
			if( isset($hints[$hint]) ) return self::MARKDOWN;
		}
		if( isset($hints['bullet']) ) return self::MARKDOWN; // simple lists render fine
		return self::PLAIN; // incidental dates/quotes/featureless prose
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
		// normalize() handles parameters and aliases (text/x-org, text/md, ...);
		// unrecognized declarations fall through to content detection.
		if( $declared !== null && trim($declared) !== '' ) {
			$mapped = self::fromLibraryType(TOGoS_TS1009_Common_ContentTypes::normalize($declared));
			if( $mapped !== null ) return $mapped;
		}
		return self::detect($text);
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
