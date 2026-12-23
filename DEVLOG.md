# TOGETL DevLog

A space for contributors to dump notes,
so that we have a place for such things that isn't the README.
Only rarely should you need to refer to anything in here,
e.g. when in-progress work by one agent is to be handed off to another.

I'll start with an example entry to set the tone.

## 2026-11-13 - First devlog entry - TOGoS

I had Reviewer Beam clean up the documentation.
The orignal plan author, Big Pickle, would probably say we removed too much.
But I am the one in charge, and anyway, I found that specifying too much
mostly led to agents thinking that things were set in stone that actually
were not.

I'll be the primary editor of the docs from now on.
Only edit them to make necessary corrections of if I ask you to, thanks.
(But as per the paragraph at the top of this file, I don't actually
expect anyone to read this message!  It's duplicating principles
alredy specified in CONTRIBUTING.md, anyway.)

## 2026-11-13 - Deleting the pickle branch - TOGoS

Deleting subtrees/s0036/20261111-pickle,
which was pointing at 15131fa0a709369f9ba9da4aff34ed0232827efa,
since agents kept thinking it had unmerged work (it did not;
it had been rebased into master).

Noting here on the off chance there's any value in remembering
that alternate history.

## 2026-11-13 - Syntax errors in source documents - Master Haiku

A scan of the source documents with the current parser found the
following problems. The TEF parser will treat them as fatal once the
streaming refactor lands, so they need fixing in the source documents.
Line numbers refer to `fixtures/upstream/`.

3DPrintingData.tef:
- L457: no blank line between the `=part p1422` header block and the
  content `You'll want to print two of these.`
- L449, L456: `openscad-rendering-ref: ttp://...` should be `http://`.

music.txt:
- L49, 55, 59, 72, 80, 87, 90, 94, 101: indented items under `=category`
  lines with no blank line before them.
- L1574: `x-rdf-subject:urn:...` is missing the space after the colon.

3DPrintingLog.org:
- Unclosed drawers (no `:END:`) at L10455 (`:extra_width_at_corners:`),
  L13941 (`:editorial:`), and `:PROPERTIES:` at L11726, 12317, 13865,
  14954, 20368.
- Duplicate `CUSTOM_ID`s at L11024, 11675, 18471, 20711, 20723.

namespaces.tef and vocab/*.tef are clean.

## 2026-11-13 - Document identity is the bitprint of its content - Master Beam

Documents are now identified by the bitprint of their content rather than a hash
of their source URL. The source URL is still recorded as togetl:sourceUrl.
A document entity ID is still undefined; see the TODO in Identifiers.

## 2026-11-13 - Decisions for next steps - Master Haiku

Answers from TOGoS on the open questions:

- Error recovery: a processor may continue after a problem, but must report it.
  Don't add code just to recover; fail fast when that is simpler.
- Org importer: hand-written Java mapping. Don't try to reuse the declarative
  TEF mapping tables for it.
- Music: reuse terms from the historical music ontology (see the note at the
  top of vocab/external.tef).

## 2026-11-24 - Shorthand reference fragments (`WSITEM-3424 p180`) - Gemini 4 Argon

`Identifiers.shortNameToUri` currently matches an optional ` p<page>` suffix on
`WSITEM-*` references (to handle `see-also: WSITEM-3424 p180` in
`3DPrintingData.tef`) and maps it to a `#p<page>` fragment on the item URI.
If we settle on `#` fragments for sub-item/page URIs, we may want to allow
`#...` fragments on all shorthand references and write `WSITEM-3424#p180` in
source documents so reference resolution is a direct prefix/base expansion.

## 2026-11-28T18:30 - PHP loader/browser restructure plan - Master Qwen (Qwen3.8 Flash)

Reorganizing the loader/browser side of this sub-project to follow the
Phrebar / PHPTemplateProject conventions (reviewed `../Phrebar` and
`../PHPTemplateProject`). The eventual goal is a cohesive PHP project; the
current Java loader and its richer `out/thedb.sqlite3` schema keep working
unchanged in parallel. This entry records the design decisions before any
code is written.

### Layout (Maven-style `src/<lang>`, per PHPTemplateProject)

```
composer.json                      psr-0 "S46_C15004_" => src/main/php/
init-environment.php               autoloader, eht/coalesce helpers, returns $registry
init-error-handling.php
config/www.json.example            { "db": { "path": "out/thedb.sqlite3" } }
www/bootstrap.php  www/base.css    document root; returns/outputs Nife responses
util/load-togetltsv                thin CLI (shebang php, no .php ext, +x)
src/main/php/S46/C15004/           Registry, Component, ComponentGears, Database,
                                   TOGETLTSVImporter, Router, PageAction/…
src/views/php/                     HTML templates
src/test/php/S46/C15004/           mirrors main, one test per class (later)
```

Class prefix is `S46_C15004_`, mapping to directory `src/main/php/S46/C15004/`
(underscores in class names are the PSR-0 namespace separators, so the directory
components `S46` and `C15004` contain no underscores).

### Dependencies

Use composer to pull `ryprop/nife` (Request/Response/Blob are the public,
embeddable API — this will be used as a library from another website) and
`togos/action` (the `TOGoS_Action` marker interface that PageActions implement).
Both install with zero transitive dependencies.

### CLI/web seam

All logic lives in components reached through the Registry; `util/` scripts and
`www/bootstrap.php` are thin entry points that just
`$registry = require __DIR__.'/../init-environment.php';` and call components.
Importing is a component (`TOGETLTSVImporter`), so the same code backs both the
CLI loader and any future web-triggered reload. For now we load by command line.

### Database schema

The five TOGETLTSV columns become the five statement-table columns, no
surrogate `id` and no separate `datatype` column:

```sql
CREATE TABLE statement (
  source TEXT NOT NULL, location TEXT NOT NULL,
  subject TEXT NOT NULL, predicate TEXT NOT NULL, object TEXT NOT NULL,
  PRIMARY KEY (source, location, subject, predicate, object)
);
```

`INSERT OR IGNORE` on the 5-tuple gives idempotent reloads, since identical
source/location/subject/predicate/object rows are by nature indistinguishable.
This lean schema owns `out/thedb.sqlite3`; the `make` recipe deletes any existing
file first (the old richer Java-loaded DB there is disposable). We do not keep a
second DB file in parallel — the database is recreatable from the
`fixtures/demo/*.togetltsv` streams at any time, so it doesn't matter.

### Storage-size measurements (2026-11-28T19 - Master Qwen)

Threw the door-open question at real numbers: loaded the two demo streams
(5837 statements; 4515 distinct URIs = 2 source, 2075 subject, 40 predicate,
3545 object) into three variants.

| variant | file size | vs full | `WHERE subject=?` ×500 |
| --- | --- | --- | --- |
| A full-URI (what we shipped) | 4018 KB | — | 8.0 ms |
| B `idb_reference(id,uri)` dict, statement stores 4 int FKs | 1733 KB | −57% | 7.6 ms |
| C prefix-shortened TEXT (known namespaces → short URI-like tokens, no schema change) | 2953 KB | −27% | same shape as A |

Key findings:
- **SQLite does not auto-compress repeated long strings** (A's table is ~2.3×
  its raw 1.6 MB term text), so a compression pass would actually save space.
- **Query speed is irrelevant** here (A 8.0 ms vs B 7.6 ms): the index lookup
  dominates; integer keys barely help at this scale. This is purely disk size.
- **The PK index, not the term text, is the biggest cost.** A's breakdown:
  `statement` table 1737 KB + `sqlite_autoindex_statement_1` (PK) **1864 KB**
  + `ix_subj` 414 KB. The PK on the five TEXT columns stores every value a
  second time; `ix_subj` is a third copy of `subject`.

Decision for MVP: **stay with A (full URIs).** 4 MB is not painful, it keeps the
"columns are just TOGETLTSV text" property, and it's YAGNI. If the DB grows, the
cheap first lever is fixing the redundant indexing (drop the 5-col PK for a rowid
table + a single `UNIQUE`/covering `(subject, predicate)` index, no data-model
change). Only then consider C (prefix-shortened TEXT: −27%, zero schema change,
columns stay URI-shaped IDB refs; symmetric shorten-on-write / expand-on-read).
Reserve B for when size genuinely matters — it costs a dictionary join on every
page and makes the columns non-URI-shaped.

### Terminology: URI and "IDB ref"

Drop the `IRI` naming; a URI is just a URI (we are not concerned with non-ASCII
URIs here). The new PHP uses "URI"; the surviving Java keeps `IRI` for now
(rename is a later sweep).

A term stored in the `source`/`subject`/`predicate`/`object` columns is an
"IDB ref": a URI-shaped name owned by the database/importer, loosely
`type IDBRef = string`. PHP has no native type alias, so it's by convention:
variables get the `IdbRef` suffix (`$subjectIdbRef`), the type reads `IDBRef`
in prose/comments.

Formally an IDB ref expands to a pipeline of one or more URI / URI-like tokens
separated by `|` (usually just one). The `|` is not valid in a URI, so it's a
safe delimiter and we keep `data:,…|xsd:integer` intact for now; we can revisit
the `|` handling later. This is distinct from RDF predicate *names*, which
still must not carry a `-ref` suffix.

The authoritative home for a literal's *type* is the media-type slot of the
`data:` URI itself: `data:text/markdown,Yabba%20dabba%20dooo!` declares its
flavor inline (the empty slot, `data:,…`, means unspecified). Other URL shapes
can carry types too (the architect notes ways, "but we might never need to").
`togetl:contentType` — a document/subject-level hint — is the legacy fallback
we hope to retire once sources fill per-value slots. Display precedence, as
implemented by `DescriptionFormatter::toHtmlRef()`: embedded slot >
`togetl:contentType` > `detect()`.

### MVP restraint

- Store full expanded URIs. Do NOT compress via an alias table yet, and do NOT
  rewrite `data:` to a shorter `d:` prefix. (Measured since — see the
  "Storage-size measurements" section above for the numbers and rationale.)
- Importer expansion: expand `#alias` prefixes on the leading ref of each term;
  leave everything from the first `|` onward verbatim. `data:` payloads carry no
  alias, so they're already left alone.
- Pages start minimal: list document imports, per-import, per-subject.
  Special-purpose views come later, driven as needed.

### Not in this step

The Java loader (`cli/LoadCommand`, `db/*`) and its richer schema are still in
the tree and their unit tests still pass; deleting that code is a separate later
step. But `make`'s `out/thedb.sqlite3` target switches from `togetl load` to the
PHP `util/load-togetltsv`, so the browsed DB is now the lean 5-column schema.
The Java `togetl load` command remains available for its own tests.


### Streaming view rendering (2026-11-29T01 - Master Qwen)

Initial page actions rendered whole views to strings (`renderView()` with
`ob_start`) and wrapped them in the response. That fought the framework:
PHPTemplateProject hands `httpResponse` a template *blob* and includes
sub-views inline, and Nife's `Nife_OutputBlob` exists precisely so that
"outputtable" callbacks (echo-heavy template includes) stream to
`php://output` untouched by `ob_*`, stringifying lazily only if something
(the embedding host's body-as-string case) asks.

Final shape: `PageUtil::emitView()` (extract + include, echoing directly) and
`PageUtil::viewBlob()` (wraps it in `Nife_OutputBlob`); templates call
`emitView()` for sub-views, matching PHPTemplateProject's naming (an earlier
`renderInto()` alias was dropped once it no longer added behavior). Trade-off accepted: a crash mid-view now
happens after headers are sent, so all input validation must finish in
`getTemplateParameters()` before the blob is returned.

The error handler's behavior under streaming is arguably a feature, not a bug:
`S46_C15004_ErrorHandler::sendErrorHeaders()` checks `headers_sent()`, so a
mid-stream failure keeps its (retroactively inaccurate) 200 status while the
exception trace is dumped straight into the still-open response — diagnostics
appear at the exact point the page stopped rendering, instead of a clean 500
that hides which template line broke. Verified with a deliberately-throwing
template: `HTTP/1.0 200`, partial HTML, full backtrace appended inline.
(Bootstrap also leaves `display_errors` on.)

### Dot-relative link generation (2026-11-29T09 - Master Qwen)

Generated inter-page links are `./page?query` form. All app pages are
depth-1 siblings under whatever mount the browser sees, so dot-relative
links resolve correctly through any prefix a reverse proxy adds, strips, or
outright rewrites — server-side code cannot know that prefix, and need not.

Removed the old `basePath` derivation from `SCRIPT_NAME` (Request/Router):
it was guesswork that stays wrong behind path-rewriting proxies. `basePath`
remains only as an *explicit* PageUtil param — an embedding host that mounts
us under a prefix lacking a trailing slash (`/app`, where the mount itself is
a served page and `./` would resolve above it) is the one case needing
absolute links, and that host knows the truth while we can't.

Verified by crawling 5 pages under (a) plain docroot, (b) prefix mount that
also lies about SCRIPT_NAME, and (c) a hostile proxy rewriting
`/public/togetl/...` while the app is told `/ignored-inner`: 1013 distinct
links, all relative, all resolving to 200 in every case.

### Descriptions parsed by togos/tsoft1009 (2026-11-30 - Master Qwen)

`DescriptionFormatter`'s regex org/markdown stopgaps are replaced by the real
thing: `OrgParser` (+`OrgTransform::associate`) / `MarkdownParser` -> model
tree -> `HTMLEmitter`, re-rooted as a `Fragment` node so we get body-only
HTML suitable for embedding in page partials. C15004 is the library's first
consumer outside its own demo.

Things learned/decided:

- **URL safety became a tree policy, not an emitter feature.** The HTML
  emitter faithfully renders any `url` in the tree (`javascript:` included),
  so `S46_C15004_TreeUtil::rewriteUrls()` runs `sanitizeUrl()` before emit:
  allowlist http(s)/mailto/`#`/path-relative; a null return *strips* the
  node, splicing its label/alt children inline (so `[x](javascript:...)`
  degrades to plain `x`, and `data:`/`file:`/`//host` links die too).
  TreeUtil is deliberately generic (`mapNodes` bottom-up + `rewriteUrls`)
  because URL rewriting/fixing will want doing for other features (proxying,
  warning-node policy) — one walker, many callbacks. [Superseded same day: see 0.4.2 follow-up below.]
- **Parse warnings stay visible** (emitter's `<div class="c15005-warning">`):
  our sources are self-annotating; strip/restyle via `mapNodes` if that ever
  gets noisy.
- **detect() survives** as the "which parser" chooser (declared
  `togetl:contentType` wins), and its ambiguity policy is unchanged: bare
  `*very* thin` remains conservatively plain. Note `*x*` means `<em>` in
  Markdown but `<strong>` in Org — the parser choice changes rendering, which
  is exactly why guessing stays conservative.
- Emitters wrap headed content in `<section>` (org's section model) — differs
  from the stopgap's bare h1s; accepted as canonical library output.
- Remaining stopgaps documented in code: declared-`text/html` pass-through
  trusts its source (TS1009's HTML parser is the named gap), plain path
  stays `nl2br(escape())`.

**0.4.2 follow-up (same day):** the library grew the safening machinery
properly, so our hand-rolled `TreeUtil` (mapNodes/rewriteUrls) was deleted in
favor of `Transform_RefRewriting::rewrite()` + `Common_Taint`: parsers now
return *tainted* trees, every emitter refuses to render them until the caller
applies a policy and calls `untaint()` — the "did you sanitize?" step is
structurally unskippable. Our `urlPolicy()` blocks script schemes via the
library's evasion-aware `isScriptSchemeUrl()` (my original regex missed
`java\tscript:`-style tricks) and adds `file:`; blocked URLs park in
`Attr:naughty` (rendered `data-naughty-href`, visible-but-inert) instead of
vanishing — better fidelity than my strip-to-label approach. `data:` URLs
now stay live per the library's documented stance (browsers already refuse
top-level data: navigation; inline data:image srcs are legitimate) — my
strip-everything allowlist was over-timorous. A test caught on the way:
asserting absence of `href="javascript` also matches inside the parked
`data-naughty-href="javascript` — needle needs the `<a ` prefix; a small
demonstration that attribute-parking changes what "is it gone yet" means.

### Renamed to TSoft1010 (2026-11-30 - Master Qwen)

Precedent set by TSoft1009: to deploy as a Composer package, this project got
its own TOGSOFT number, repo extraction (by the architect), and names to
match:

- Composer package `togos/s46-c15004` -> `togos/tsoft1010`.
- Class prefix `S46_C15004_` -> `TOGoS_TS1010_`; PSR-0 roots move
  `src/{main,test}/php/S46/C15004/` -> `src/{main,test}/php/TOGoS/TS1010/`.
- Web chrome shows "TSoft1010"; README/AGENTS/CONTRIBUTING updated with
  provenance notes; DEVLOG history above intentionally keeps the old class
  names as they were at the time.
- URIs are NOT renamed: the `tag:nuke24.net,2026-11:*` vocab and
  `togetl:document-import` URNs stand (per architect, made-up URI schemes
  stay put across the rename).
- Future Scratchier46 PHP packages, if any, follow `TOGoS_S46C15123_` /
  `src/.../TOGoS/S46C15123/`; TSoft-numbered ones use `TOGoS_TS1234_`.

Renamed with git mv + sed over 36 files; no behavior changes.

### Config collapses to environment variables (2026-11-30T23 - Master Qwen)

The JSON config mechanism (`config/www.json`, `getConfig('file/key/path')`)
and the `dbPath` config key are retired. The Registry's `$config` is now
simply *the environment variables this app uses*, keys spelled exactly as in
the environment (`TOGETL_DB`), resolved to final values by
`init-environment.php` — the single place that touches `getenv()` or knows
defaults. `requireConfig($key)` throws if a key is unset/empty: fallback
logic in components is gone by design; a missing value means somebody
constructed a Registry wrong, and we'd rather hear about it than silently
import into a plausible-but-unintended database file.

`__get` now checks `getFoo()` accessors before `loadFoo()` components, so
`$registry->databasePath` is a config read while `$registry->database` is a
cached component. Phrebar-era apps carried layered fallbacks (env > file >
default) inside the Registry; with entry-point resolution that complexity
buys nothing.

### Three kinds of "params", and the death of sanitizeBasePath (2026-12-01 - Master Qwen)

The change-friction review caught a real hole: `PageAction` handed its query
parameter bag straight to `PageUtil`, so every query key quietly entered view
variable scope — `?PU=...` could replace the framework handle (fatal
mid-page, verified), and `?basePath=//evil.example` re-homed every generated
link (verified). "params" was two roles wearing one name.

Resolution ended up stronger than the initial allowlist-and-sanitize fix:
the three channels now have distinct names, distinct types, and no shared
bags —

- **query params** (`PageAction::$queryParams`): request input, touched only
  by `requireParam()`. Never reaches view scope.
- **view vars**: whatever `getTemplateParameters()` returns, plus `$PU` and
  the self-reference `$viewVars`. Deliberate, never accidental.
- **page-util params** (`PageUtil::__construct` third role): per-instance
  presentation settings — currently just `basePath` — supplied by whoever
  composes the PageUtil (the Router, or an embedder including fragments).
- **config** (Registry, env-derived): `TOGETL_DB` (required,
  `requireConfig`). Deployment-wide; nothing per-request lives here.

`basePath`'s true nature, per the architect: it answers "how do I link back
to the web-app root *from the URL being requested*" — `/foo/` needs `../`,
`/bar?baz` needs `./` — so it's derived per request by
`Router::rootRelativeBasePath($pathInfo)` and handed through PageAction to
PageUtil's construction params, which is what the original ambiguous
`params` bag was always meant to be. That killed `sanitizeBasePath()`
entirely — per the architect's rule that a sanitizer usually signals two
roles of a value leaking into each other. With request input quarantined in
`queryParams`, basePath is trusted composer input; defending against it
would be defending against our own code.

Regression tests: RouterTest renders a real page with hostile
`?basePath=&PU=&imports=` query keys (all inert; links stay dot-relative);
PageUtilTest pins param-driven basePath (`../` and `/app` forms, empty =
relative default), the `rootRelativeBasePath` depth derivation, and a
direct `$PU` clobber attempt on `viewBlob`.

Same review batch also swept: `Request::getParam` and the `Thneed`
stringifier deleted (zero callers); `withConfig` now `new static`;
`mediaTypeOf` handles `;charset=` params and refuses to declare `;base64`
bodies as text (TODO for real base64 support); duplicate `$summaryText`
line removed from ShowGroupPage; parts.php `<style>` moved below
`<!DOCTYPE>`; SETUP.md `--reset` command corrected; README lists
togos/tsoft1009 + env section; TODO.org retitled; ComponentGears doc
example fixed; `.gitignore` config fossil removed.

### Incremental updates via source-file entities (2026-12-01 - Master Qwen)

The rebuild-per-change workflow doesn't survive a big database. With
Scratch38-S0036 now stamping every stream with a stable source-file entity
(`togetl:sourceFile` -> `togetl:source:Foo`, declared in its
`vocab/sources.tef`), superseding an old import needs no load-event table:
the identity travels in the data.

Decisions from the planning chat, recorded because they cut against the
first drafts:
- **`--supersede` is opt-in; plain load just loads** (architect). Options
  add work; they should not exist to prevent work the default would do.
  (This reverses my proposing supersede-by-default; the principle is now a
  standing one for this codebase.)
- **No load_event table.** Rowid order (`MIN(rowid)` per source) stands in
  for load timestamps -- valid under append-only imports, commented as
  such in `GarbageCollector`; a `togetl:loadedAt` statement emitted at load
  time would replace it cleanly if/when load metadata matters (TODO.org).
- **Entity-less imports warn at load time** (they can never group/supersede)
  and `util/gc-imports --identity-less` can purge them; the pre-entity demo
  data needed exactly that hatch.
- **`util/gc-imports` deletes nothing without a flag** -- report-only
  default makes the diagnostic loop safe against the live DB.

Mechanics: `importFiles` now runs the whole run in one transaction and
accepts a `$beforeCommit` hook (load+supersede atomic; crash leaves the old
state intact); `importBlob` joins an existing transaction instead of nesting
(PDO cannot nest); `DBStatementInserter` tracks the sources it has seen so
warnings/supersede know what this run loaded.

Fixtures regenerated from S0036 (Dec-1 streams; demo row count is now 4824,
was 5837). `fixtures/demo/3DPrintingData.report.tsv` deleted: unreferenced,
and S0036 regenerates a current report on every build, so a copy here was
stale-by-construction; its absence plus this note is the provenance.
Makefile lint glob widened from `util/load-togetltsv` to `util/*` so new
scripts get `php -l` coverage.

### Notes

- Follow-up (2026-12-02): clarified in `supersedeFor`'s docblock -- the
  load-time keeper rule is **identity** ("whatever this run imported"),
  and rowid recency is only `staleGroups()`' repair guess. Added
  `gc-imports --keep=<ref>` (source URI, document URI, or unique suffix;
  ambiguous/unknown refs fail loudly) so the DB-only "I want version 3"
  case doesn't require the old stream files or pretending version 3 is
  somehow the newest. Re-running `load-togetltsv --supersede` on the
  still-available v3 file was, and remains, an equivalent route.

### Filterable part list; parts-page search (2026-12-02 - Master Qwen)

`/parts` is now the unfiltered case of a general list action:
`TOGoS_TS1010_PartFilter` parses Phrebar-CRUD-style `field:op=value` query
params (`type`, `anyText:containsWords`), ANDs them by composition into one
`SELECT DISTINCT subject ... AND subject IN (...)` per constraint, and
ShowPartsPage feeds that straight into the existing `Parts::partCards`.
No filters -> the whole gallery, unchanged. Encoding is deliberately
provisional -- the SHAPE (field:op params, AND semantics, absent =
unconstrained) is the contract; exact spellings await standardization.

- Word matching runs through a SQLite user function (`togetltext`,
  registered in `Database::pdo()` + reusable by tests) so searches hit
  the DECODED, lowercased literal text rather than `data:` URI bytes --
  "filament port" crosses `%20` and case boundaries for free, and matches
  are per-subject across all its statement objects (AND across words,
  any-object, per the architect's "just search all predicate values").
  Side effects of all-object scope, accepted: bitprint URIs match random
  letter sequences (searching 'zzq' finds four documents' hashes), and
  `1148` finds parts referencing p1148 in member/seeAlso URIs. A
  predicate-restricted variant (`descriptions:containsWords=`) is a
  natural additive filter later.
- Unknown `field:op` params 400 rather than being ignored -- a typo'd
  filter silently returning the unfiltered list is the worst outcome;
  `type` terms validate eagerly at parse (alias map: 3dparts:, general:,
  togetl:, rdf:, rdfs:, or absolute URIs).
- Caught by its own test: the outer subject query needed DISTINCT --
  without it every matching STATEMENT re-yielded its subject, duplicating
  cards per predicate count (p1 appeared twice in a three-statement demo).

### Query grammar: `$` markers, custom parsing, two layouts (2026-12-02 - Master Qwen)

The parts list grew a parameter grammar and a presentation axis
(`$format.layout=grid|list`, row-per-part with images and a files box).
Design decisions, several forced by the tools rather than taste:

- **PHP's query parsing is unusable for this grammar.** `$_GET`/`parse_str`
  rewrite `.` to `_` in keys -- `$format.layout` arrives as
  `$format_layout`. So `Request` stopped reading `$_GET` entirely (it also
  now drops `getParams()`: parsing is the CONSUMER's choice, matching why
  Nife's interface only offers `getUri()`); `TOGoS_TS1010_QueryString`
  provides `parsePairs()` (byte-exact keys, split on first literal `=`,
  urldecode) and `pairsToParams()` (repeats fold to arrays). Router parses
  uniformly from `getUri()` for every request, ours or foreign.
- **Name grammar** (provisional spellings, the shape is the contract):
  bare names are real predicates (`type`); `$` marks "not a normal field
  name" (same sigil idea as our JSON `$`-arrays): `$anyText:containsWords`
  is a DERIVED search field, `$format.layout` a PRESENTATION modifier.
  `.` = property path (reserved), `:` = filter op. CMIP-REST kept
  presentation in `;`-path-params; HTML `<form>`s can't emit those without
  JS, hence the in-name marker.
- **Strictness**: unknown grammar-looking params (containing `:`/`.` or
  leading `$`) -> 400; typo'd filters silently returning everything is
  the failure we refuse. Non-grammar bare keys (uri, basePath) pass
  through to their own layers. Repeated params -> 400 (last-wins felt
  "implicitly defined"; rejecting keeps honesty until real multi-value OR
  semantics exist, per architect).
- **Layers**: `PartQuery` (grammar + presentation) composes `PartFilter`
  (pure WHERE-clause); new knobs never touch constraint code.
- Caught a self-inflicted regression during the refactor: rewriting
  `partCards` onto the shared values fetch made it iterate the VALUES map,
  silently dropping the 24 parts with no name/thumb (947 vs 971). Both
  card and row builders now iterate the SUBJECT set explicitly; pinned by
  a regression test.

### Dark as the default theme (2026-12-02 - Master Qwen)

The dark-mode browser extension's rendering became the reference design,
and there's a hard reason to adopt it natively rather than as a courtesy:
the gateway PNGs are OpenSCAD exports on transparent/dark backgrounds, so
a white page shows them as blown-out white voids. Dark isn't a preference
here, it's the condition under which the content is correct.

Implementation: `www/base.css` defines the palette as CSS custom
properties under `:root` with `color-scheme: dark` (plus the meta tag),
and fragments reference `var(--x, dark-fallback)` -- self-contained
templates remain, but a future light mode (or user override) is a flip of
the variable block, not a per-template color hunt. A `light` theme stays
explicitly deferred: it needs a story for transparent-background images
(framed tiles? server-side compositing?), and shipping a light default
until then would just be the broken state with good SEO.

Palette sampled from the architect's screenshot: near-black page, slate
panels, blue-grey borders, light-blue links, lightened literal-green and
pending-amber (dark-mode-contrast versions of the previous colors).

### Enterprise OID typo fix, part-range naming, 8-source demo world (2026-12-03 - Master Qwen)

- `44848` was a typo for enterprise OID root `44868` (fixed upstream in the
  S36CR-42 importer). PageUtil's display mapping now keys only 44868; the
  stale number deliberately gets NO abbreviation -- old-typo data, if it
  ever reappears, stays visibly un-pretty rather than masquerading as
  current. (A LIKE '%44848%' sweep post-rebuild hits only coincidental hex
  in activity IDs; the demo data is genuinely clean.)
- partIdName(): display names follow the 3DPrintingLog.org "Part IDs" spec
  by numeric range -- gfm+3pad (500-599), bt+3pad (600-699), p (>=1000);
  unassigned ranges (700-999, <500) fall through to the full URI rather
  than inventing names. Sort order (trailing-number sortKey) needed no
  change; bt013 sorts ahead of p1011 naturally.
- Demo fixtures replaced with the output of the (soon-to-merge) s36cr-30
  importer: 8 streams -- 3DPrintingData, Namespaces, BinTypes, Projects,
  Orders, StainedItems, Plants, 3DPrintingLog.org -- 33,418 statements,
  8 entities, 8 import nodes. Makefile TOGETLTSV_INPUTS switched to a
  wildcard so new fixture streams load without Makefile edits.
- /home/tog/bin/togetl-update-pn2 rewritten to generate all eight (must cd
  into the togetl dir: mappings resolve relative to it; exit code 2 =
  "output written, source has syntax errors" is tolerated and reported),
  copy streams into fixtures, and import with --supersede. Verified
  idempotent on re-run. Data-health backlog for the architect, per
  reports/: StainedItems 2891 unmapped + 161 syntax errors, Orders 99+7,
  3DPrintingLog 211+9, Projects 51+4, Plants 61+1, 3DPrintingData 89,
  BinTypes 16, Namespaces 2.

### more-data branch: /imports file columns, /prints page, part print-log panel (2026-12-03 - Master Qwen)

- New branch `more-data` (no worktree, so the owner's running server picks
  changes up per-request). Careful: a broken page there instantly breaks the
  live site -- keep requests bounded and verify server-side before declaring
  done.
- `/imports` now shows File (source-file entity, e.g. `3DPrintingLog`),
  Filename (`3DPrintingLog.org`), and the bitprint Document URI per import.
  First attempt did this with SQL self-joins: on the unindexed 33k-row
  statement table that went quadratic and blew the 30s limit -- reworked to
  one small meta scan joined in PHP. Lesson recorded: PK is
  source-clustered, so cross-source lookups need real indexes.
- Schema: `ensureSchema()` now also creates `statement_subject` and
  `statement_predicate_object` indexes (IF NOT EXISTS; applied to existing
  DBs on next load, and retro-applied to out/thedb.sqlite3).
- `/prints`: one-big-page print log over the 3DPrintingLog.org dialect --
  PrintEvent/LogEntry/Anchor subjects (TOGoS_TS1010_Prints), sorted newest
  first with day headers; kind filter links (print|log|anchor) with counts;
  each entry: ID banner (date/time parsed from the subject), result badge
  (green/red-ish), part-slice chips (`data:,p1404a` -> /part for 1404 via
  inverse partIdName ranges; dashed chip = no known part, tooltip says why),
  WSITEM item chips, compact param chips (nozzle/bed/z-off/...), org comment
  prose, depiction thumbnails. Parts::IMAGES += foaf:depiction so the nice
  part view shows log photos too.
- `/part` gains a "Print log" panel: entries mentioning that part (gcodeRef
  URI or slice-label prefix, anchor ID, notes-ID label; SQL LIKE overmatches
  deliberately, PHP narrows exactly -- p11495 must not surface under p1149).
- PageUtil displayPrefixes += work:, print:, note:, anchor:.
- Trap noted: transcript rendering turns `/1999/02/22` into `1999-02-22`, so
  RDF-namespace literals must come from Parts::RDF_TYPE, never retyped from
  displayed text.

### Print rows show their parts' openscad renderings (2026-12-03 - Master Qwen)

- print-entries cluster gained renders (right edge, before the photos in the
  row-reverse flex), sourced from every part an entry xrefs: resolvable
  gcodeRefs plus the entry's own ID-as-label (anchors like bt009c). Capped
  1-per-part / 3-per-entry; cooler border marks them synthetic; title/href
  identify and link the part.
- partUriForLabel relaxed for the observed batch/attempt junk: `p` labels take
  any alnum suffix, the part being the maximal leading digits (p2560a8a ->
  2560); `bt`/`gfm` stay exactly-3-digits + letters. The number is maximal,
  so p24185 is part 24185, never p2418+ junk -- entryMentionsPart gets the
  same (?![0-9]) boundary rule.
- Item->part hop left undone deliberately: work:printedVia exists but 8 of its
  15 targets are `data:,2024-02-19T22:00-E3`-style literals -- the
  "gcode/print isn't a subject yet" problem, an importer-side (TOGETL) task
  before the browser can traverse it.
- Live: /prints 120ms, 165 render thumbs; 103/294 print events get renders
  (rest have no resolvable gcode or unrendered parts); p2560a8a chip now
  links; suite 13/122/266.

### TS1009 0.4.4 FormatHeuristics::guessType adopted for detect() (2026-12-03 - Master Qwen)

- Bumped togos/tsoft1009 ^0.4.2 -> ^0.4.4; DescriptionFormatter::detect()'s
  hand-rolled regexes replaced by score()+decide() with a C15004-side tail
  policy -- the library exposes its evidence exactly for this.
- Why not naive delegation: guessType defaults featureless prose to
  MARKDOWN ("renders correctly either way") and treats leading '>' lines and
  [2019-07-12...] diary stamps as Org evidence. That would have reflowed
  2,390/2,393 untyped TEF literals into flowed markdown paragraphs, and
  turned per-line activity logs into one <p>. Our untyped literals ARE TEF
  prose (real Org arrives typed data:text/org); hard newlines are
  load-bearing.
- Tail policy: rich classification needs a DISTINCTIVE_ORG/DISTINCTIVE_MD
  hint (line-initial `* ` kept as legacy Org). Featureless/quote/timestamp
  text -> PLAIN (nl2br); bare bullet lists -> MARKDOWN; atx-h1 tie ->
  MARKDOWN; TEF/XML/JSON stops -> PLAIN escaped; HTML unchanged.
- resolveType now canonicalizes declared types via ContentTypes::normalize
  (aliases like text/x-org, text/md honored; parameters stripped); unknown
  declarations still fall through to detection.
- Corpus effect: 21 literals upgraded -- org `+---+` and md `---` pipe
  tables now render as <table>, #+begin_quote blocks as <pre> -- zero
  downgrades. Existing tests pass unmodified; +1 test case pinning the
  policy. Suite 13/123/271. Live: /prints shows OrgLiteral blocks; no
  fatals.
- Note for the importer thread: once cousin's Org-table branch lands,
  typed refs will outrank detection anyway; the string-processing gcode
  label fallback stays as fallback.

### Typed print graph, wasGeneratedBy, and fixture curation (2026-12-03 - Master Qwen)

- The regenerated 3DPrintingLog fixtures (cousin's importer work) are a
  different world: PrintEvent --work:gcodeRef--> thingies:gcode:NAME
  (GcodeFile nodes) --work:slicedFromPart--> part URIs; PrintedItem
  --prov:wasGeneratedBy--> PrintEvent (1207 links) and
  --work:printedFromPart--> part/gcode. String-parsing gcodeRef labels
  became near-dead (16/1803 resolvable), silently breaking /prints
  renderings and, with the new data, showing nothing for produced items.
- Prints::fetchEntries now traverses it: gcode nodes get a second hop
  (slicedFromPart -> part; typed fact WINS, label-parse stays fallback);
  produced items come from one inbound wasGeneratedBy query per chunk --
  printed as `made WSITEM-nnnn` chips, deduped against relatedItem;
  parts/items resolve from the graph. Chip tri-state: known part link /
  gcode-node link (slicing details page) / dashed unresolved.
- PageUtil: `thingies:gcode:` -> `gcode:` display prefix.
- Index: ensureSchema() += statement_object (reverse traversal by object;
  PK is source-clustered, subject/predicate_object didn't cover it).
  Retro-applied to the live DB before the rebuild.
- FIXTURES ARE A DEMO, NOT THE DATASET (architect ruling): the committed
  streams had grown to the full 70k-line personal corpus. New
  util/curate-fixtures derives a closure-complete subset (recent+spread
  print events, their gcodes/sliced parts/produced items, lore examples
  1148/1149/613/1404/2560 + prints:20231027T2215-KM +
  notes:20230812-p1149a, whole namespaces, first-12 subjects per other
  stream): 69,838 -> 1,274 lines, zero fatals; /prints demo retains
  made-chips/renders/part-panels. togetl-update-pn2 now imports the FULL
  out/ streams into the browsed DB and curates fixtures from them (no
  more cp of full streams into git).
- Gotchas hit: #togetltsv columns are whitespace-separated (not tabs);
  `togetl:` namespace holds observations too (curator rule narrowed to
  document-imports/sources prefixes); 3495 type statements = 1497 distinct
  PrintEvents (multi-type lines); parts-list grep needs the whitespace in
  `>\n bt013`.

### curate-fixtures: missing $ANCHOR_TYPE declaration (2026-12-05 - TS1010 Qwen)

- The python-patch era of the curator left the anchor-by-type seed loop
  referencing an undeclared $ANCHOR_TYPE -- undefined variable == null,
  so anchors were silently NEVER seeded; both the originally committed
  fixtures and the architect's fresh togetl-update-pn2 run lacked them
  (grep thingies:anchor: 0). Surfaced by the architect running the
  update against the merged importer's new streams.
- Declared the constant; re-ran curation from out/ (9 streams now,
  incl. new OpenSCADRenderings -> 55 curated lines): anchors present
  (14 lines), diff vs the buggy output is purely additive, total
  71,181 -> 1,338 lines. Fixtures re-installed; lint+suite green.
- Lesson for scripted one-off patches: python replace() without assert
  is how constants go missing -- the curator got several assert-less
  passes; grep-your-symbols before committing generated code.

### Slicing chips link to their own statements; /subject shows inbound edges (2026-12-03 - Master Qwen)

- print-entries gcode chips: when the slicing node exists, the chip goes to
  /subject?uri=thingies:gcode:NAME (settings/statements -- the thing the
  label actually names), with a separate blue-bordered part chip beside it
  for the sliced part; legacy/direct refs keep the part-target chip;
  unresolved stays dashed.
- ShowSubjectPage: second section, "Referenced by", grouping inbound
  (object = URI) rows by predicate with the referrer in the link cell --
  symmetric with the outgoing tables, same refLink/import/location columns.
  First real consumer of the statement_object index; print statements page
  now shows its wasGeneratedBy items, gcode nodes show their referencing
  events. Counts headline: "N outgoing, M incoming".

### Slicing chips route to the nice view after all; view-naming stewing (2026-12-03 - Master Qwen)

- Architect: /subject is the wordy one, /part is the catch-all nice view --
  so slicing chips go to /part?uri=thingies:gcode:NAME (reverting last
  round's subject-target choice; companion part chip unchanged).
- Naming/view question logged in TODO.org (COULDDO): rename the pair, or
  fold presentation into a view= query param on a single about-ish route.
  Deliberately not acted on -- let it stew. Also noted there that the
  subject indexes landed.

### One /about page: part/group/subject consolidate (2026-12-03 - Master Qwen)

- Started branch page-rework (architect: commits after 7addece are
  page-reworking; old routes need NO compatibility — re-think freely).
- TOGoS_TS1010_Entity = the model (rows, inbound via statement_object,
  curated describe() bundle). ShowAboutPage + about.php replace
  ShowPartPage/ShowGroupPage/ShowSubjectPage + their three templates;
  /about?uri=X&view=nice (default) | statements; unknown view -> 400
  (validated before DB contact — the requireParam-before-database lesson
  bit once already this session).
- nice view: nice-head (now incl. compact Referenced-by chips, +N jump to
  the statements view) -> members (collections) -> print log (parts) ->
  collapsed <details>All statements</details> -> "full statements" link.
  statements view: grouped outgoing + full inbound tables.
- PageUtil: subjectUrl -> aboutUrl($uri, $view); refLink targets the nice
  view (the canonical page for anything URI-shaped, incl. predicates and
  gcode nodes). Parts::refLinks lost its per-reference rdf:type query —
  the type-routing it existed for is gone.
- Term check with architect's phrasing: "view=nice|statements" chosen over
  "compact/max-statement-verbosity"; route NAME may still stew (about vs
  thing vs entity) — TODO.org records the DONE with that caveat.

### Members are edge-driven; Referenced by joins the bottom folds (2026-12-04 - Master Qwen)

- general:Category URIs (e.g. ...265.2470) were invisible to the gallery:
  isCollection() only knew the two 3dparts types. Members now computed
  whenever the either-direction membership UNION is non-empty (or the URI
  is a typed collection, so empty PartSets still say "No members
  recorded"): linked-to categories render the same grid as linked-from
  sets. Vocabulary-driven, not type-whitelist-driven.
- "Referenced by" moved out of nice-head (now purely outbound curation)
  into the about page's tail, as a <details> fold styled identically to
  "All statements", shown only when inbound edges exist. Nice-view
  section order: head -> Members -> Print log -> Referenced by (M) ->
  All statements (N).
- Naming (about vs thing vs entity): architect musing; no action. Fair
  point that every page is "about" something — /parts and /prints are
  too; "thing" names the subject, "about" names the page. Left open.

### Uniform foldable sections: h2 lives inside summary (2026-12-04 - Master Qwen)

- Architect asked: sections (h2s: Renderings/Files/Print log) vs folds
  (<summary>) — can they be structurally the same, "some collapsed by
  default"? Answer: free — the HTML spec allows heading content inside
  <summary>, so every section is <details class="sect"><summary><h2
  class="section-h">Label (N)</h2></summary>body</details>.
- PageUtil::emitSectionStart($label, $open = true, $count = null) /
  emitSectionEnd() — PAIRED methods, not a callable-body helper: views
  stream straight to output, closures would force buffering, and (honest
  note) my first callable attempt invented an `enduse` syntax and died in
  lint-adjacent review. Call sites: nice-head Renderings/Files/References
  open; about nice-view Members open, Print log NOW COLLAPSED (architect:
  "kinda cluttery-looking"), Referenced by + All statements collapsed;
  statements-view sections open. Re-deciding is one bool.
- base.css .sect styling keeps folded headings on the same visual line as
  plain ones (custom ▸/▾ marker, native suppressed); counts ride in the
  h2 as muted (N).
- Two API tests caught along the way (assertContains doesn't exist here;
  $open made optional). Suite 13/125/274; live: section inventory + tag
  balance verified on p1148/2470/both views.

### "All statements" now means all: outgoing + incoming subsections (2026-12-04 - Master Qwen)

- Architect's question: subsections in the fold, or two sibling folds?
  Chose subsections: the tail already has the compact "Referenced by"
  chips fold (quick curation), so a second incoming fold would show the
  same edges twice in raw form; one "All statements (N+M)" fold holding
  "All outgoing (N)" (the flat table) + "All incoming (M)" (grouped
  tables, predicate groups demoted h3->h4 via new $headingTag param on
  the incoming fragment) keeps titles honest at one fold. Alternative
  shape (two symmetric folds, chips dropped) noted in the template
  comment as three lines' work.
- Live: p1148 5 out + 9 in -> (14) fold, h4 groups nested correctly,
  statements view untouched. Suite 13/125/274.

### All statements = one combined table in the database's own shape (2026-12-04 - Master Qwen)

- Architect dislike of grouped-by-predicate settled: the nerd fold is now
  ONE table — subject | predicate | object | import | location — outgoing
  and incoming rows merged, sorted by predicate. The viewed URI appears
  literally as a .sthis chip in whichever column it occupies (14 chips
  for p1148's 5+9 rows), so direction is self-evident and the count
  matches the rows exactly. Statements view keeps grouped tables as the
  alternative lens; the chips "Referenced by" fold stays the quick curation.
- Width strategy: fixed table-layout + per-column %, CSS ellipsis
  everywhere (copies full text, title hovers carry it — deliberately not
  PHP truncation), shortUri abbreviations incl. NEW `import:` display
  prefix (git-style hex ids; must precede the generic togetl: entry —
  first-match ordering), literals rendered muted-italic with a pinned
  leading `#` link to the exact stored value.
- Literal `#` links are dead clicks in browsers that block top-level
  data: navigation — logged in TODO.org (uri-res-style route or in-app
  /raw?uri= text/plain echo; architect raised, not built yet).
- Deleted the now-dead statements-table fragment (its PU-hijack test
  repointed to all-statements). Fixed a pre-existing eaten newline at
  the displayPrefixes array opening. refLink URI anchors gained
  title=full-ref (clipping everywhere makes it load-bearing).
- Live: p1148 14/14 rows+chips+import cells, 2470 28 chips/3 literal
  cells, /imports shows import:<hex>; suite 13/125/275.

### Literal hovers decode the data: URI (2026-12-04 - Master Qwen)

- Architect: `#` links stay as-is (dead left-click, alive right-click-copy
  — fine for the nerds), but `title=` hovers showed raw percent-mess; they
  should show what the human is actually looking at. New
  PageUtil::literalTooltip(): decoded text, pipeline tail appended
  visibly (`1.003 [|togetl:quantity]`), HTML-escaped for attribute use.
  Adopted in refLink's literal span (all views) and the all-statements
  littext cell. Raw values now live exclusively in hrefs — the escape
  hatch IS the copy-link flow.
- Second-iteration idea parked in TODO.org: proper rich hovers via the
  HTML Popovers API / ARIA role=tooltip (title= is hover-only,
  unstyleable, no markup/actions).
- LiteralText's docblock corrected (it claimed the raw value lived in the
  ref title; that's what changed). +1 test; live: 2470 hovers read
  "routing templates for use with 7/16-inch…", zero title="data:," left.

### Rich literal hovers: Popover API + anchor positioning (2026-12-04 - Master Qwen)

- literalPopover(): label wrapped in a .lithover trigger whose popover
  panel holds FULL decoded text (pre-wrap, selectable), the pipeline
  tail broken out, the exact raw value, and a copy-raw button. Unique
  per-instance ids double as anchor names (inline anchor-name/
  position-anchor styles — duplicate CSS anchor names across many
  triggers would collide otherwise).
- Top-layer placement means the panel ESCAPES the statement table's
  overflow:hidden clips — the reason plain-CSS tooltips were impossible
  there; position-try-fallbacks: flip-block keeps it on-screen near edges.
- www/lithover.js: progressive enhancement — hover/focus open (pointer-
  type-guarded), click pins (touch), Esc/outside-click unpins, copy via
  clipboard API with copied/failed feedback; if showPopover is absent the
  script no-ops and the server-rendered title= (raw value) remains the
  fallback — embedded fragment consumers (no JS) keep working.
- Wiring: refLink's literal branch, all-statements cells, and seeAlso's
  literal entries (link rows gained 'ref') all route through it; script
  tag alongside base.css in the boilerplate.
- deno fmt --check confirms the JS parses (style diffs kept: house
  formatting beats deno canon); live: triggers/popovers pair 1:1, js
  served text/javascript, zero fatals. Suite 13/127/284.

### detect() audit: shed the obsolete policy, trust the library's verdicts (2026-12-04 - Master Qwen)

- Architect's diagnosis, refined: the hand-rolled SCANNER died in the
  0.4.4 round (score()/decide() do all scanning/classifying since). What
  survived was a POLICY layer -- and the catnip case proved parts of it
  were exactly the obsolete guessing they suspected.
- Audit against actual renderer behaviour (probe: org vs md vs plain
  output per hint family):
  - featureless prose -> now flows (library Markdown default; the veto
    flip was already staged last round);
  - ordered lists and bare pipe tables -> were being vetoed to PLAIN,
    showing literal "1."/"|" even though BOTH parsers render real
    <ul>/<table>: veto removed, verdict trusted;
  - line-initial-star special rule -> redundant (the library's own
    generic-bullet-to-Org tiebreak reaches it); deleted;
  - the ONLY surviving veto: text whose evidence is exclusively
    LINE_STRUCTURE_HINTS (diary/date stamps, planning, `::` lists,
    md-quotes) -> PLAIN, because no available renderer preserves those
    breaks (timestamps verifiably flow into one paragraph as org).
- Trap: 0.4.6's release renamed the hint 'quote' -> 'md-quote' (the
  architect's merge polished my branch); a name-keyed veto silently
  missed it until a pinned test caught the drift. Name-check script now
  worth repeating on every tsoft1009 bump -- consider a test fixture.
- Corpus (old-PLAIN population): 1,274 -> flow, 125 -> real lists/tables,
  136 correctly stay plain. Catnip page verified flowing live.
  Tests: 2 pins updated for the policy flip + 4 trust-the-library pins
  added. Suite 13/127/287.

### Content-type contract: specified means specified (2026-12-04 - Master Qwen)

- Architect's rule, replacing my "unknown declarations fall through to
  detection" behavior (a test had even PINNED that): guessing applies ONLY
  when no type is given (`data:,x`'s empty slot counts as unspecified).
  `data:weird/thing,x` is SPECIFIED -- left alone: never re-guessed, never
  parsed as markup, rendered as escaped text (classify() -> PLAIN for
  unknowns; the detection path is unreachable when a slot exists).
- Known non-text majors (image/audio/video/font/model/*) are not shown as
  text at all: a .nontext badge naming the type + the raw href link
  replaces the body (toHtml + toHtmlRef both honour it).
- Follow-on: mediaTypeOf no longer reports base64 URIs as type-less (the
  old honesty-hack fed image/png;base64 blobs into the guesser, displaying
  them as prose). The type is now reported as declared; new
  mediaIsBase64() lets toHtmlRef decode text/*+base64 bodies properly.
- Test updates: the fall-through pin inverted to "left alone" (proved with
  a markdown-y body: `data:weird/thing,# Heading` stays literal '#
  Heading'); +base64 decode, non-text notice, and mediaIsBase64 param-
  position pins. Suite 13/127/295.

### Description typing: converged on TS1009 0.4.8 guessType (2026-12-04 - TS1010 Qwen)

The saga, flattened (per the architect's history-rewrite request; full
archaeology survives on historical/20261204T17/page-rework):

- Interim caller-side tail policies (featureless->plain veto, distinctive
  hint tables, structure-density gate) were added over 0.4.4/0.4.6 and
  progressively shed as the decision process was made explicit:
      (1) obvious md/org tells -> that dialect; ambiguous -> Org;
      (2) no tells + looks preformatted -> text/plain;
      (3) otherwise -> Org.
- Several "requirements" defended along the way (plain-preserving prose,
  dense-diary vetoing its own dialect, AMBIGUOUS->Markdown) proved to be
  caller inventions, not rulings -- lesson recorded: the library decides
  classification, the app only maps renderable flavors and refuses to
  format non-text blobs.
- Admissions of provenance error toward TS1009 Qwen are in their
  AGENT-DEVLOG; suspect commits there were quarantined for curation.
- End state here: composer ^0.4.8; detect() = fromLibraryType(guessType())
  with the specified-type contract (f0ff119) untouched; dead helpers from
  the iteration (literalTooltip et al.) purged; test pins named for the
  rules they encode.

### Lit-pop viewport clamping via position-try ladder (2026-12-04 - TS1010 Qwen)

- Narrow-screen overflow of the literal hover popover handled CSS-only:
  position-try-fallbacks chain flip-block -> --lit-fit-right (panel's
  right edge at the tell's) -> --lit-fit-center (inset 0 + auto margins,
  first option that ALWAYS fits given the vw-capped max-width). Width
  cap switched from 92vw to calc(100vw - 1.5rem) so the centered option
  keeps its inset honest.
- Known coarse edge: fallbacks are fit-tested as whole placements, so a
  simultaneous right+bottom overflow lands on center (vertical possibly
  tight) -- acceptable vs a combinatorial ladder; no JS, no markup.
- Pre-anchor browsers keep the old centered-top-layer fallback unchanged.

### nice-head link rows: nested alternative syntax silently swallowed links (2026-12-05 - TS1010 Qwen)

- Symptom: "See also: ." / "Member of: ." on /about pages (p2310, p2114-6)
  despite describe() emitting perfect ['label','url'] pairs.
- Root cause: the popover commit (ac748ed) nested an `if(ref): else:
  endif;` inside the outer `if(url===null): ... else: ... endif;` — and
  the outer `else:` sat AFTER an `endif; ?>` line, i.e. in INLINE HTML,
  where it is literal text, not a control token. Token dump proof:
  T_IF T_IF T_ELSE T_ENDIF T_ENDIF — one else, for the inner if. The
  outer if thus had NO else branch: url-set links (the normal case)
  rendered nothing; the literal "else: ?>..." leaked into the page.
- Fix: the three cases are mutually exclusive -- flattened to a single
  if/elseif/else (verified all three branches produce output).
- Guard added as a permanent test: every view file is tokenized and no
  T_INLINE_HTML chunk may start with else/elseif/endif/endforeach —
  catches the whole bug class at test time (642 assertions now).
- Meta-irony: writing the guard's COMMENT introduced the sister bug —
  `?>` inside a `//` comment ends PHP mode (documented, delightful).
  Reproduced in isolation, comment reworded, lesson noted: `?>` is
  radioactive in single-line comments and post-`?>` lines alike.

### obsoletedBy: both-direction rows on the nice view (2026-12-05 - TS1010 Qwen)

- general:obsoletedBy (32 edges) was only visible raw in the statements
  table. Now /about shows two link rows: emphasized amber "Obsoleted by"
  (outbound -- the successor to print instead) first, above Member of;
  "Obsoletes" (inbound) second. Chains in the real data (p2118->2119->
  2120) make p2119 legitimately show BOTH rows.
- Parts::obsoletedByLinks (two DISTINCT queries -> refLinks, sorted by
  part number); Entity::describe computes it once and exposes
  'obsoletedBy'/'obsoletes'; nice-head's row table gained a third
  element (emphasize?) -- single-level if/else in PHP mode, per the
  alternative-syntax lesson from earlier today.
- Tests: new EntityTest (temp DB, chain seeded: both directions,
  empties, labels p2119-style, successor links); nice-head render test
  extended (emphasis on Obsoleted-by, empty Obsoletes row omitted).
  Live: p2119 shows both rows; p2114 shows neither.

### obsoletedBy chains + obsolete markers in listings (2026-12-06 - TS1010 Qwen)

- Architect: instead of computing a "final successor", LIST the chain --
  "Obsoleted by: p2119 → p2120". obsoletedByLinks now loads all 32 edges
  once (one query, not per-node), builds next/prev maps, and walks
  linearly: visited-seed kills cycles (tested 3100<->3101), a branch
  (multiple unvisited hops) STOPS rather than flattening a tree, depth
  capped at OBSOLETE_CHAIN_MAX. 'of' chains reverse-then-order so both
  rows read oldest->newest.
  Ordering bug caught pre-test: sorting inside the linkify closure
  desynced $byUris[$i] from $linkify(...)[i] and would have re-sorted
  chains chronologically-wrong -- sort the URI lists once, up front.
- Amber "obsolete" chip on /parts rows and grid cards when the part has
  an outgoing obsoletedBy edge (Parts::obsoletedSubjects, one query per
  listing); 32 flagged in the live demo. Chain rendering built as string
  segments + implode (no nested template syntax at all, per yesterday's
  lesson).
- Tests: chain forward/backward/mid/cycle + row/card flags + arrow
  render assertions. 14/131/665.

### Description band: --text-bg full-bleed on the nice view (2026-12-06 - TS1010 Qwen)

- Motivation (architect): the about-page accretion (badges, link rows,
  folds, chips) blurred where the ORIGINAL description starts/ends. The
  summary+comments block now renders in a full-width --text-bg well,
  like the parts-list rows' text region.
- Restructure: main's horizontal padding moved to `main > *`; nice-head
  opts out and pads its own children, while the band bleeds edge-to-
  edge with padding on its leaves (subtitle/desc). No negative margins;
  the house box-philosophy extended to the page shell.
- Border dropped per architect mid-flight: color shift alone separates
  regions -- header/nav never had rules either; the page is busy.
- Verification note: p1148/p2310 showed no band BY DESIGN -- a lone
  shortDescription becomes the <h1> heading (summary dedup), so only
  genuinely-commented parts (p2654) exercise the band. Chose test
  targets carelessly, not a code bug.

### main max-width lifted; width-limiting deferred deliberately (2026-12-06 - TS1010 Qwen)

- The 2200px cap on <main> (origin: keep part-card rows from sprawling on
  ultrawides) was stopping the description band short of the right edge.
  Architect: remove it "for the moment" and re-think width-limiting as
  its own decision later -- TODO.org now carries the options (cap the
  listing wrappers instead, ch-based prose measure, or wider-flexing
  rows). CSS comments mark where the constraint lived and why.

### Theme split: --text-bg deepened, --row-bg introduced (2026-12-06 - TS1010 Qwen)

- Architect tuning: the description band wanted darker (matching the
  header), the part-row text surface wanted lighter than that -- one
  variable couldn't do both. So: --text-bg #171b20 -> #10151a (the exact
  old header hex; header.site now uses var(--text-bg) so the match holds
  structurally, not by copy-paste), and new --row-bg keeps #171b20 for
  .prow bodies (its only prior consumer besides the band).
- Contrast ladder now: --bg #1c2127 (page) > --panel/--head-bg/--files-bg
  (#232930/#2b333b, structure) > --row-bg #171b20 (row prose) > --text-bg
  #10151a (header + bled prose well, the deepest).

### Meta line as a real list; obsoleted-by + see-also moved into it (2026-12-06 - TS1010 Qwen)

- The muted id line became `<ul class="meta">` carrying parallel facts:
  type · uri · Obsoleted by (chains inline) · See also · full statements.
  Separator dots are `li + li::before` CSS -- decorative, so AT announces
  discrete items, not "middle dot". dl/dt/dd rejected: semantically
  closer for label:value pairs but wraps badly inline; bare spans would
  bake dots into text.
- Nice fallout: the link-render rules (chain arrows / literal popover /
  plain literal / pending note) finally collapsed into ONE closure pair
  ($renderLink/$joinLinks) shared by meta and the two remaining rows
  (Obsoletes, Member of) -- replacing the flattened if/elseif template
  of yesterday entirely; brace code, zero alternative syntax.

### Header one line; obsoletes into meta; block-padding unified (2026-12-06 - TS1010 Qwen)

- header.site is a flex baseline row: brand + nav inline; nav links use
  the standard --link color, no underline (hover underlines), like part-
  card links. Old #fff/margin-right rules replaced by gap.
- "Obsoletes:" joined the meta list (after Obsoleted by; if it wraps, it
  wraps -- architect). The rows loop shrank to a plain Member-of row.
- Padding philosophy applied (architect): blockish children of the nice
  head (p, ul, h2) share one inline inset via `.nice-head > *`; my
  `ul.meta { padding: 0 }` and the older `.filelist { padding: 0 }`
  resets OUTRANKED that rule by specificity and flush-left them --
  removed, since author rules already defeat the UA list padding
  without zeroing the shared inset. Lesson: when a container rule owns
  the padding, children must not reset it, only list-style.

### Three prose predicates: sioc:content / dcterms:description / rdfs:comment (2026-12-09 - TS1010 Qwen)

- The schema split landed in the streams: entry body text is now
  `sioc:content` (LogEntry/Anchor/Task shaped things only), descriptions
  of a thing `dcterms:description`, and `rdfs:comment` reserved for
  remarks about the RDF node itself (print condition notes, namespace
  blurbs -- post-migration, zero parts carry it).
- The comment-vs-description "duplication" in the browsed DB was OUR
  residue, not the transformer's: document-import IDs are
  sha256(documentIri + parserVersion), documentIri is the source doc's
  bitprint, and the source docs hadn't changed across the schema change
  -- so pre- and post-migration statements merged under one stable
  source ID, where INSERT OR IGNORE + identity-based --supersede can
  never expire rows. Upstream fix (S36 "Use VOCAB_VERSION as part of
  import identity"): reinterpretation epochs rotate every ID, supersede
  drops the old sources whole. Reload verified: DB tuples == current
  stream tuples per file (modulo 3 verbatim duplicate lines in
  3DPrintingLog, dedup'd by PK), 1383 stale comments gone.
- No dedup-by-identity special case in the app: with the source clean,
  each predicate just gets rendered per its role. Parts::TEXT became
  the ordered triple; proseBlocks() returns ['ref','kind','pred']
  (raw refs, empties dropped), consumed by Entity::describe, partRows,
  and Prints entries alike.
- Views mark each block with a floated tiny kind chip (content /
  description / note) plus a shortUri'd predicate tooltip; rdfs:comment
  blocks sit slightly muted (--prose-note, mid-way text->muted).
  Marker is a hint, not documentation -- "full statements" remains the
  ground truth (architect: small marker/slight color, don't overbuild).
- displayPrefixes gained dcterms:/dc:/sioc:, so the statements table
  and tooltips show compressed forms instead of bare URLs.

### Bun/TypeScript query tools and the key-side filter shorthand (2026-12-12 - TS1010 Qwen)

- The browsed database gets a second consumer: `src/tools/ts/` fronts
  (`util/query-db`, `util/query-statements`) plus the OpenCode plugin
  tools. Bun was chosen for zero build steps (`bun:sqlite` built in),
  and the layer is optional tooling -- `make` and the web app stay
  PHP-only; `make test` skips the TS suites when Bun is absent.
- Path policy is deliberate: explicit `--db`, then `$TOGETL_DB`, then
  the script-relative default, and the file must already exist -- a
  mistyped path errors instead of silently creating an empty database
  (sqlite's footgun). Read-only connections always; `--allow-write` on
  query-db is the single escape hatch.
- The query model is data-only tagged unions (AND/OR/NOT/comparison +
  value expressions); renderers are pure, columns are allowlisted,
  values are bound parameters. Raw-SQL node types exist but are
  explicit escape hatches, so "safe parts cannot inject" stays a
  checkable claim. A hand-scanner enforces one statement per call and
  distinguishes top-level LIMIT (subquery limits must NOT lift the
  row guard); the guards stop at max+1 rather than materializing the
  overflow.
- Filter shorthand moved operators into the KEY (field:op=value;
  not: composes like NotExpression wraps) -- a deliberate deviation
  from PHP-CMIPREST's value-side form. Rationale: the string form
  should read as the structured union it serializes; and values, never
  scanned for syntax, stopped needing escape dances for the URI-heavy
  objects this database stores (the old `subject=urn:oid:...`-errors
  wart is gone). Percent-decoding survives as transport-only for the
  `&` separator, documented under README "Filter conventions" along
  with the AND-narrows/no-filter-gets-everything semantics.
- Row guards: unbounded queries cap at 100; structured limits cap at
  10000 (plugin-facing especially -- an agent's limit=200000 would
  otherwise dump a corpus into session context). Page with offset.

### Event-shaped records surface (2026-12-12 - TS1010 Qwen)

- S36 rounds 29/30 landed reified statuses: decorated `work:status`
  claims became sosa:Observation nodes with hasSimpleResult/resultTime
  facets (and rdfs:comment asides on the NODE). The live reload carries
  2052 such observations.
- Correction to the 2026-12-10 audit notes: the feared PARAM_LABELS
  misrender never existed -- work:status is not a print-chip predicate.
  The actual gap was nicer-views-show-status-nowhere; fixed head-on.
- `Parts::statusClaims` resolves a subject's status history: undated
  direct claim leads (state-now), dated observations newest-first
  (quarters normalized to end-month so 2023Q4 interleaves sanely),
  facet-less refs trail. Entity::describe ships it as 'statuses';
  nice-head renders a chip row -- value (CSS-ellipsised, prose results
  happen), monospace as-of time, each linked to its observation page.
- typeLabel's last-segment fallback now cuts on '/' too: sosa-style
  path URIs were printing '//www.w3.org/ns/sosa/Observation' (the max()
  of ':'/'#' found only the scheme colon). Explicit Observation/
  Actuation/Activity labels added alongside.
- displayPrefixes: sosa: and prov: (both were falling through as full
  URLs in every table).
- The observation node page composes from existing machinery: type
  badge, its comment as a prose NOTE block, Referenced-by back to the
  feature. No new view needed anywhere.

### Whole-database search: /search and generic entity rows (2026-12-13 - TS1010 Qwen)

- The imports page got a search box and the nav a Search link; /search
  ranks EVERY subject (any statement's decoded text, via togetltext()),
  not just 3D parts. Word grammar mirrors PartFilter's (each word must
  appear somewhere on the subject; AND across words) so the semantics
  carry over when the two front-ends eventually share code.
- New model: TOGoS_TS1010_Search. run() = count query + rank query
  (hits = matching statements per subject, ordered hits DESC / uri ASC,
  LIMIT+OFFSET paging, PAGE_SIZE 50); resultRows() one batched fetch per
  page feeds identity, typeLabel, thumbnail and snippets. Identity uses
  a NEW predicate order (general name/title, dcterms:title, then
  dcterms:alternative -- the print-log's label source -- then
  shortDescription); Parts::NAMES/SUMMARY stay part-specific.
- matchSnippets(): rdf:type statements excluded (they store resource URIs
  that render as noisy decoded colons); candidates ranked by distinct
  words matched, capped at 3/row. snippetHtml() cuts a window around the
  FIRST match of any word, normalizes whitespace, and escapes BEFORE
  wrapping matches in <mark> (split-delimiter, so source markup like
  <b> can never leak raw and a quote can't break out of the attr).
- Views: entity-rows.php is the type-agnostic row list (name+uri+type
  chip+thumbnail+snippets) the unified-results vision starts from;
  search.php wraps it with the form and prev/next paging. The landing
  without q is the form alone.
- Offset past the last page clamps to that page in ShowSearchPage
  (one extra roundtrip in a rare branch) rather than showing an empty
  window with nonsense range numbers.
- Perf measured on the live DB: count ~84ms, rank ~450ms (first pass
  cold; warm well under a second) -- fine without an index; revisit if
  the corpus grows an order of magnitude.

### Search knows names, not just mentions (2026-12-13 - TS1010 Qwen)

- Search::exactMatches promotes what the query NAMES: ID-shaped words
  resolve via shorthandIri (the S36 shortNameToUri inverse: any WS+-digits
  on the workspool base, JARSB's own arc, gfm/bt/p onto the parts arc at
  partIdName's digit counts; bare numbers and sub-1000 p stay ambiguous);
  the WHOLE query additionally matches every subject's display name
  (shortUri scan -- free coverage of ranges this app mints) and identity
  text (IDENTITY predicates, case-insensitive). Up to three, must exist
  as subjects; rendered in an "Exact match" section, then KEYS OUT of
  the mention list.
- Dedup is SQL-level (NOT IN on both count and rank queries), which is
  the architect's one-keyed-list-then-split model with the split done
  before the window: post-pagination filtering would shrink pages and
  print lying "1-50 of 50" counts. Ordering within the keyed set:
  shorthand > display-name > identity text.
- `q` is now the generic search-word parameter: /search always used it;
  PartQuery accepts it as an alias of $anyText:containsWords (both
  spelling 400 when they disagree), describe() echoes `q=`, and the
  parts form emits it. Old URLs keep working.
- View wording follows the split: "Mentions:" leads the count line when
  something was promoted; zero mentions says "No OTHER subjects
  mention" under an exact hit.

### The pictures section names what the pictures ARE (2026-12-13 - TS1010 Qwen)

- nice-head's image heading was hard-wired "Renderings" -- true of the
  parts corpus, a lie for foaf:depiction'd items. Parts::imagesHeading
  derives it from which IMAGES predicates actually contributed HTTP
  values, joined by the new PageUtil::oxfordize($opWord, $items):
  "A", "A & B", "A, B, & C" -- operator word keeps its Oxford comma.
  Past three groups the surplus becomes a trailing "Other Pictures"
  rather than a fourth item.
- Grouping: openscadRendering -> Renderings, general:photo -> Photos,
  general:image + foaf:depiction -> Pictures (IMAGE_GROUP_LABELS sits
  beside IMAGES so adding an image predicate means adding one label
  line; ITS order is heading priority, independent of IMAGES' gallery
  order).
- Non-HTTP objects don't vote (files() filters them from the gallery too
  -- heading and contents can't disagree); the view keeps a defensive
  ?? 'Pictures' for callers that pass images without the heading var.
- Census (full DB): 932 Renderings-only, 82 Pictures-only, 19
  "Renderings & Photos", 3 "Renderings & Other Pictures" (p2652, p2653,
  p1840) -- no 3-group page yet, so the long-list/tail paths are
  unit-tested only until the parser recognizes more distinct depiction
  predicates. A generic group SHARING a heading demotes to "Other
  Pictures" (architect: bare "& Pictures" implies the renderings aren't
  pictures); only the lone label stays bare.

### LIKE escaping: one style, and '&' instead of '\\' (2026-12-14 - TS1010 Qwen)

- Bug: Search::run's RANK query built bare `LIKE ?` clauses while
  count/wordSubquery declared ESCAPE -- so patterns escaped as `\%`
  (addcslashes' doing) matched LITERAL-BACKSLASH text in rank but real
  wildcards-or-literals elsewhere: q=100% counted 86 subjects, ranked
  zero (page contradicted its own count). Fixed: every user-text LIKE
  now reads `togetltext(object) LIKE ? ESCAPE '&'`.
- Escape char '&' per the architect: `"...ESCAPE '\\'"` in PHP double
  quotes (and any shell hop) invites off-by-one-backslash mistakes --
  including the "ESCAPE expression must be a single character" crash
  when one too many survive. '&' needs no such dance.
- Trap discovered: PHP's addcslashes ALWAYS prefixes backslashes
  whatever charclass it's given -- it cannot produce `&`-escaped
  patterns. The escaper is now str_replace(['&','_','%'],
  ['&&','&_','&%']) -- & first, order matters, str_replace's
  sequential pair passes preserve it.
- Scope: PartFilter::subjectsSql/wordsOnlySql + Search likePattern/
  wordSubquery/rank-OR. Left alone (intentional wildcards, trusted
  inputs): Prints' part-label LIKEs (partIdName output is [a-z]+digits
  by construction) and GarbageCollector::resolveSource's suffix match.
- Test: SearchTest seeds literal-%, _, & texts; asserts count==rank
  agreement, underscore-does-not-wildcard, and & matching only real
  ampersands.
- Follow-up (same day, prompted by the architect's "why escape at all
  if we bind parameters?" -- because LIKE's operand is a PATTERN even
  when bound; binding guards SQL syntax, not wildcard semantics): an
  instr()-based variant was considered and rejected -- LIKE+wrapping
  keeps the door open for real wildcard syntax or prefix/suffix shapes
  later, and the escape step is exactly the representation. PartFilter
  ::likePattern is now the ONE word(raw lowercase)->pattern(bindable
  LIKE operand) doorway, documented with the encoding contract; both
  PartFilter methods and Search call it. (The conversion having lived
  in three places is how wordsOnlySql drifted to addcslashes-with-&-
  ESCAPE unnoticed -- subjectsSql's tests passed; PartFilterTest now
  pins the second path too.)

### Filter value types: SearchWord/Wildcard/SearchWords/LikePattern (2026-12-14 - TS1010 Qwen)

- The architect's standing complaint about string-shaped encodings
  ("different data types that all look like string"): PHP can't
  subclass string, so the types move UP to wrappers. New sub-namespace
  TOGoS_TS1010_Filter_ (src/main/php/.../Filter/):
  * SearchWord(literalText) -- one user word, no SQL meaning; rejects
    the empty string (it would match everything).
  * SearchWords(SearchWord[]) -- the together-in-one-search set;
    fromStrings() convenience; literalTexts()/asQueryText()/isEmpty().
    Construction is the ONE lowercase boundary (PartFilter::of).
  * Wildcard::any() -- the only way a bare % exists in a pattern.
  * LikePattern(components[]) -- THE ONLY ENCODER. encode($esc)
    escapes $esc/_/% in literals ($esc first, order matters, now
    enforced in exactly one readable place); encode(null) THROWS on
    metacharacter literals instead of guessing.
- sqlClause($column, $escapeChar='&') returns [sql, param] as a PAIR
  generated together: the ESCAPE literal and the escaping can no
  longer disagree at any call site -- this structurally kills the
  rank-query bug from earlier today, not just fixes it. PartFilter's
  two methods and Search::run build every LIKE through it;
  PartFilter::likePattern is deleted.
- Rationale from Deno/Java practice (architect): wrappers are how
  "already-escaped-ness" becomes checkable; callers holding
  SearchWords need no Hungarian naming because passing a raw string
  now TypeError-asserts at the collection boundary.

### Subagent review pass: LIKE binding, single-sourcing, test nits (2026-12-14 - TS1010 Qwen)

- Acted on the .temp/20261214T20 review's undisputed items:
  * A1: LikePattern::sqlClause now BINDS the escape character
    (LIKE ? ESCAPE ?) -- even `encode("'")` can't corrupt SQL; verified
    SQLite accepts bound escapes. The type's "unconstructable mistakes"
    claim is now true of itself.
  * A2: PartQuery's q/legacy disagreement compares PARSED words
    (whitespace/case trivia no longer 400s agreeing queries).
  * A3: ShowSearchPage rejects repeated offset (was silently ignored),
    same "multiple values not supported yet" wording as q/PartQuery.
  * B1: PageUtil::parsePartIdName joins partIdName (the inverse's
    500/600/1000 rules lived twice); Search::shorthandIri delegates.
    "Workspool" renamed WORKSHOP per owner (that word was S36-side
    jargon leaking in).
  * B3: imagesHeading asks files() whether a predicate "contributed a
    picture" -- same rule as the gallery by construction, not in spirit.
  * B4/B6/D6: new search-form.php fragment (base.css keeps .searchbar
    styles; imports page and /search both emitView it); entity-rows'
    <style> moved to base.css since the fragment can appear twice per
    page; IN_CHUNK=400 replaces seven bare 400s; exact-cap = EXACT_MAX.
  * B5: SearchWords::likeClauses()/subjectIn() -- the "AND each word"
    scaffold lives once; PartFilter's two methods share a
    restrictToWords(); Search::run's per-word loop noise went with it.
  * C3/C4/C5/C6/C7: $excludeClause; Search class docblock states the
    real rank semantics (any-word hits among all-word subjects),
    nice-head describes status ordering as implemented; unknown-key
    error lists q AND its legacy alias; "clamp()ed" comment now names
    max/min; COUNT(*) AS n with a scalar read.
  * D1-D5, D8: tab-line, "ampersands", SearchTest helpers renamed
    searchRun/searchExact, stale "empty database" wording, heading
    test re-worded for LABELS priority plus an invariant test pinning
    IMAGE_GROUP_LABELS keys == IMAGES, SearchTest registry root 5 (was
    mixing 4 and 5 conventions).
- Declined, on review: D7 (the route switch was never alphabetical --
  flow-ordered first case); C10 (oxfordize($opWord, $items) is a
  standing owner decision, reviewed and kept with full context).
  Deferred for discussion: A4 gating, B2 identity-composition, C1
  (reviewer's "closure rebuilt per comparison" premise was wrong),
  C2, C8, C9's 1=1, D7.

### A4 resolved by inversion: no display scan (2026-12-14 - TS1010 Qwen)

- The exact-match "display name" source had been: SELECT every subject
  (~12.5k) and call shortUri() on each, comparing to the query -- an
  O(corpus) PHP render loop per search, growing with the database.
- Architect's reframing: don't ask "what does every subject LOOK
  LIKE", ask "what would this query MEAN" -- expand the query through
  the inverse of displayPrefixes and probe. PageUtil::expandDisplayUri
  (static $reverse map, longest-prefix-first, ':' terminators keep
  prefixes mutually unambiguous, case-insensitive prefix, case-
  preserved remainder) + the existence IN() probe = done.
- The reviewer's A4 menu (array_flip, gate-on-shape) was mitigation;
  this is elimination. The gate idea died with the scan it would
  have skipped. Remaining exact-match work per query: two SQL queries
  (identity-text equality + existence probe), both indexed-ish.
- Live: note:/import:/togetl:sources: forms all promote; plain prose
  search overhead 2.1 ms (was the scan). Case behavior intentionally
  tightened: the OLD scan case-folded the whole display name (would
  promote 'NOTE:20220804' regardless of slug case); the new probe
  preserves slug case (slugs ARE case-sensitive identities -- if a
  user's miscased query misses, 'foo' vs 'FOO' is a different subject
  anyway). Documented in the method.
- exactMatches drops its now-unused $pu parameter (call sites updated).

### One short-form expander: PageUtil::expandShorthandUri (2026-12-14 - TS1010 Qwen)

- A4 left two functions doing overlapping jobs (WSITEM-475 expanded by
  both, identically): Search::shorthandIri (ID-shaped words: WS-family,
  JARSB, gfm/bt/p) and PageUtil::expandDisplayUri (the reversed
  displayPrefixes table). They were one concept split by history --
  shorthandIri predates the display table.
- Architect's naming critique, accepted: (1) 'shorthandIri' doesn't say
  which end is the shorthand -- 'expand*' makes direction explicit;
  (2) we standardised on URI, not IRI. So the merged method is
  PageUtil::expandShorthandUri(text): string|null -- shorthand IN, long
  URI OUT.
- Single doorway, two documented branches (prefix table, then numeric
  ID arcs incl. parsePartIdName), living beside partIdName/shortUri in
  the file that owns all naming. Search loses shorthandIri and its
  two arc constants; exactMatches now calls the one expander per word
  and for the whole query. Case rule unchanged: case-insensitive
  prefix, case-preserved remainder (slugs are case-sensitive ids).
- Behavior verified: 'note:', 'import:', 'togetl:document-imports:' and
  'gfm/bt/jarsb/ws-<digits>' all expand to a single probe-able URI;
  bare digits and sub-1000 p still refuse. Suite green; live corpus
  probes correct.

### B2: Search IDENTITY becomes a composition, not a copy (2026-12-14 - TS1010 Qwen)

- Search::IDENTITY re-listed what Parts::NAMES/SUMMARY own, so a new
  name predicate would update one list and silently not the other.
- The review suggested composing via constants; PHP forbids that
  (constant expressions cannot call array_merge -- verified: "Constant
  expression contains invalid operations"). Answer: getIdentityPredicates()
  static method, body IS the composition (NAMES, dcterms title +
  alternative, SUMMARY). Drift is now impossible, not merely tested
  against -- stronger than the D5-style invariant-test route, and no
  test needed to police it.
- Naming per architect: explicit get-prefix ('identityPredicates'
  parses as noun OR verb), and method comments state what the thing
  IS (identity predicates = the predicates whose values NAME the
  subject), not the history of how the list got built -- that story
  lives here in the DEVLOG instead.
- resultRows hoists the merge out of its per-row loop; exactMatches
  computes it once per query.

### C1+C2: statusClaims row shape and sort honesty (2026-12-14 - TS1010 Qwen)

- The row's 'url' key was doing double duty: a link for the view AND
  the sort's "is this a reified observation?" test, with 'ref' carried
  alongside solely to derive that test's rank. Now one honest key --
  'observation' (node URI or null) -- and nice-head derives
  aboutUrl()/shortUri() from it; direct claims keep null and render
  unlinked. The model stopped pre-computing the view's href.
- Sorting is decorate-sort-undecorate: [rank, normalizedTime, seq]
  computed once per claim (rank 0 = state-now direct, 1 = dated
  observation, 2 = time-unknown ref), so the quarter-normalization
  regex and rank decisions run per-claim instead of per-comparison;
  ties keep stored order explicitly via seq.
  statusSortTime() extracted as its own documented rule.

### C8: snippet path trusts its word type (2026-12-14 - TS1010 Qwen)

- matchSnippets/snippetHtml carried $w !== '' guards from the
  string-array era; SearchWord's constructor already refuses empty
  literals, so the guards were dead weight -- except snippetHtml's
  array_filter($words) variant, which silently DROPS the literal
  word '0' (falsy): searching "0" matched fine but highlighted
  nothing. Guards removed, array_filter gone; a snippetHtml unit
  case pins <mark>0</mark>, and live q=0 now marks 150 occurrences.

### Round-2 review: true inverses, identity expansion, CSS dedup (2026-12-15 - TS1010 Qwen)

- parsePartIdName was WIDER than partIdName (gfm123 promoted bt023's
  URI, gfm999 reached the p range, bt250 landed on unassigned 850,
  p01234 aliased p1234). Now defined by the round-trip: a tail is
  accepted only if partIdName mints exactly the queried name. The
  "cannot drift" claim in the docblock is now literally true -- the
  inverse is derived from the minter, not from re-stated ranges.
- expandShorthandUri gained the identity case: absolute URIs expand to
  themselves, completing expand(shortUri(x)) === x for every subject
  (shortUri passes through what it cannot shorten; the deleted scan
  promoted pasted full URIs for free -- this restores parity in one
  line). Pinned by a table-driven round-trip test over sample forms.
- exactMatches' leftover O(n) in_array => array_flip/isset (A4 tail).
- .searchbar lived twice with conflicting values (base.css 26em vs
  parts.php 22em + button padding). Single source is base.css now;
  parts.php keeps only its <select> extra. The parts search box grows
  26em -- deliberate unification, not an accident of the cascade.
- search-form placeholder defaults inside the fragment; both callers
  are one-liners. Stale 'workspool' test message renamed. nice-head
  docblock reflowed (content was already right). Count query's WHERE
  1=1 replaced by seeding with the first word's IN (list is non-empty
  by the time we build it) -- C9's last crumb, accepted this time
  because the clause array made it naturally possible.

### The search page IS the home page (2026-12-15 - TS1010 Qwen)

- '/' routes to ShowSearchPage; /imports keeps its own route; the nav
  drops its Search entry, and the header brand (TSoft1010) becomes the
  link back to the root -- deliberately taking the standard --link
  blue now that it is a link (owner call).
- Root-relative queries land fully functional: /?q=bt013 searches from
  the front door.
- Test lesson: asserting "nav has no Search" via '>Search<' counts was
  wrong twice over -- the h1 title renders the same text as the old
  nav entry. Anchored on '>Search</a>' instead: only anchors close
  with </a>.

### WS display names follow the rdf:type family (2026-12-15 - TS1010 Qwen)

- Every .260 subject displayed as WSITEM-, because displayPrefixes
  maps the arc to one label; but S36's identity rule is "the prefix
  hints the class, the type refines it" -- so on the way OUT the type
  should pick the prefix. WSPROJECT-201721 was titled WSITEM-201721.
- PageUtil::WS_FAMILY_BY_TYPE (Project/Task/Order/Batch/ItemBatch/
  CoatApplication/SandingOperation/WorkshopActivity -> WSPROJECT-,
  WSTASK-, WSORDER-, WSBATCH-, WSEVENT-) + displayUri(uri, types):
  family by first matching type, WSITEM- fallback for unknown types
  AND for plain shortUri call sites (refLinks, chips) that never load
  types -- explicit second method rather than an optional shortUri
  parameter, so "did this caller have types?" stays visible at the
  call. Non-.260 and digit-less tails (e.g. #p180 fragments) pass
  through to shortUri untouched.
- Wired where types are already loaded: Entity::describe ships
  'displayUri' (about.php's page-title pid + entity-rows label/rowid
  chips), ShowAboutPage's statements branch likewise. The entity page's
  raw <code> identity line stays the full URI by design.
- Event families are enumerated, not subclass-derived: instance
  streams stay ontology-free (round 29), so there is no class tree to
  consult at render time; a new activity type needs a map line.
- Live census check: 201721 Project -> WSPROJECT, 200251 Task ->
  WSTASK, 300377 Order -> WSORDER, 2066 Batch -> WSBATCH, 300010
  CoatApplication -> WSEVENT, 400050 Organism -> WSITEM.

### load-togetltsv reads stdin via '-' (2026-12-22 - TS1010 Qwen)

- importFile: '-' translates to php://stdin (the canonical CLI name;
  the architect suggested php://input, which works on CLI but means
  "request body" in web context). The is_file guard now admits any
  php:// path (stream wrappers have no regular-file status; FileBlob's
  fopen handles them and throws its own error if unopenable).
- The caller's original path stays the diagnostic label, so errors
  say '-' or the given stream, not php:// internals.
- Safe for supersede/gc by construction: the source column comes from
  each line's first FIELD, never the filename -- provenance lives in
  the data, the label is cosmetic. A stdin-loaded stream is
  indistinguishable (correctly so) from a file-loaded one.
- Tests: php://temp passes the guard while bogus paths still throw;
  a subprocess runs the real CLI with `... - < file` and counts the
  imported rows; manual check mixed '-' with a file arg (2 streams).

### work: -> workshop:, plus status/LogEntry/note to general: (2026-12-22 - TS1010 Qwen)

- The S36 vocabulary split renamed the work: namespace to workshop:
  AND moved stragglers: status -> general:status (291 rows in the new
  DB), LogEntry TYPE -> general:LogEntry, note -> general:note.
  Surveyed both DBs (mixed old theedb kept for reference; the clean
  nuke24-db-20261212T0930 has zero work: residue) term-by-term rather
  than assuming a pure rename.
- Code: Parts::WORK / Prints::WORK -> workshop: (Prints now ALIASES
  Parts::WORK instead of duplicating the literal); Parts::STATUS ->
  GENERAL.'status'; Prints::TYPE_LOG_ENTRY -> GENERAL.'LogEntry'
  (PrintEvent/Anchor/forProject/result/gcodeRef/... all verified to
  have stayed workshop:).
- TYPE_LABELS: general:ProjectBase REPLACED by
  tag:nuke24.net,2024:projbase:Projbase (S36 ff079d6), +
  togetl:SourceFile => 'Source File'.
- displayPrefixes: workshop: => 'workshop:' replaces work:.
- No backward-compat hedges (owner, 2026-12-22): the browsed DB is
  rebuilt regularly from current streams, so old-vocabulary rows are
  transient by design; less cruft beats compatibility for
  databases the rebuild flow already obsoletes. Deleted the legacy
  work: prefix entry and ProjectBase label the first pass had kept.
- curate-fixtures updated for all seven terms (next curation from the
  new streams will keep the demo fixtures alive).
- displayUri -> displayRef family keys unaffected in shape: Project/
  Task/Order/Batch/ItemBatch/CoatApplication/SandingOperation/
  WorkshopActivity all confirmed workshop:.
- Verified against the NEW db via the live pages: /prints finds 1724
  print entries; a workshop:Project renders titled WSPROJECT-201810
  WITH its general:status chips. (Probe reminder from the trenches:
  the rdf-syntax namespace string must come from Parts::RDF_TYPE or a
  hyphen-free LIKE -- retyping it byte-for-byte in shell probes
  silently misses.)

### Canonical /about/<uri> path form; colons stay literal (2026-12-22 - TS1010 Qwen)

- aboutUrl generates the path form (./about/urn:oid:...202280) by
  default; /about?uri= remains accepted by the Router forever as the
  fallback spelling (and is what gets GENERATED when the new optional
  TOGETL_URL_FORM config = 'query', for dev deploys that can't surface
  PATH_INFO -- wired through init-environment.php defaults +
  Registry::getUrlForm(), absent key = canonical, no loud failure).
- PageUtil::encodeRef: rawurlencode with %3A->':' restored; colons
  literal in both forms (RFC 3986 allows ':' in path segments and
  query values; tag:/urn:-heavy refs were unreadable soup before).
- Router::requestToAction lifts '/about/<rest>' into the uri param
  (path wins over a stray ?uri=), serving from '/about'; base-path
  depth is computed from '/about/' -- a slash-bearing uri in the tail
  must not fake directory depth for base.css et al.

### Entity heading uses the full identity chain (2026-12-22 - TS1010 Qwen)

- getIdentityPredicates() (names, dcterms:title, dcterms:alternative,
  shortDescription) moved from Search to Parts as the shared vocabulary;
  Search delegates, Entity::describe heading calls it -- so a project
  titled only by dcterms:title (no general:name) now shows that title in
  its <h1>/page title instead of falling back to the bare ref. Title and
  short-description are treated as equivalent heading sources (owner
  call, 2026-12-22); summary field unchanged.

### Sub-tasks table on entity pages (2026-12-22 - TS1010 Qwen)

- Parts::SUBTASK_OF + subtaskRows($pu,$db,$parentUri): children are the
  subjects whose workshop:subtaskOf points HERE (relationship-driven,
  NOT type-filtered, so sub-projects appear alongside sub-tasks without
  code change). One batched valuesBySubject fetch (identity + type +
  status predicates, one chunked IN) instead of a query per child;
  statusClaims then only hits the DB for observation-valued statuses.
- Row: ['uri','display','title','status'=>current claim,'statusCount'].
  'display' is displayRef() -- the same logic as the header, so tasks
  read WSTASK-n and projects WSPROJECT-n with no separate type column
  (owner: the display name change is the type callout). 'title' runs
  the identity chain (dcterms:title/alternative included). 'status' is
  statusClaims()[0] = state-now literal, else newest dated observation.
- Rendered in nice-head directly under the text-band (below the
  description, above Referenced-by & friends); "+N" hint with a
  title-attr when history is deeper than the current claim.

### /projects overview + status chip tints (2026-12-22 - TS1010 Qwen)

- Parts::projectsOverview: every workshop:Project (plus parentless
  Tasks -- orphans shouldn't hide), grouped under their
  workshop:subtaskOf parents (relationship-driven, so sub-projects nest
  when they start existing). Ordering: open before closed, then most
  recent status change desc (max normalized resultTime over claims),
  then uri; children sort likewise. A subtaskOf cycle would hide all
  its members as non-roots -- guarded by flattening if no root exists.
- Batched by design: types/parents/identity/status in a few chunked
  queries + ONE facets query for all observation refs; no N+1. To
  share claim semantics, statusClaims() refactored into
  statusClaimsFrom(objects, facets) + statusFacets + the existing
  sortStatusClaims -- the entity pages and this page cannot diverge.
- Closed = current status value in CLOSED_STATUSES
  (done/complete/finished/cancelled/abandoned); 'tabled' stays open
  (parked work still wants attention -- boards-doc intent).
- /projects route + ShowProjectsPage + projects.php fragment (compact
  cards, prints-page flavour: monospace pref | title | status chip);
  Projects joins the nav.
- Owner palette for chips: done lime, in-progress orange, todo light
  red, tabled/unknown plain. Classes from Parts::statusChipClass; tints
  in base.css (.st-*) so entity status rows, subtask tables AND
  /projects share them. CSS gotcha handled: a host setting .val color
  explicitly (nice-head did) outranks base tints at equal specificity
  by source order -- that color was dropped, with a warning comment.
- Post-commit catch (owner-reported): the ENTITY status row never got
  the tint class at all -- and having removed nice-head's .val color,
  uncolored chips inherited the muted gray, making 'done' chips read
  as disabled. Classes now applied in the nice-head status loop, the
  border tints promoted to main .status.status-* (0,3,0) so fragment
  border shorthands can't outrank them by source order, and the whole
  family renamed st-* -> status-* for readability (owner call).
- /projects sub-task chip overflow (owner catch): .ptasks declared
  width:100% plus padding/border under content-box (no global
  box-sizing) -> block grew ~15px past the card and the grow-the-title
  rows parked chips in the overflow; the .prow > .ptasks selector was
  also dead (sibling nesting), leaving flex-direction/gap inert. Now a
  plain auto-width flex column -- auto sizing absorbs its own padding.
- Created stands in as the first status change (owner rulings, batched
  into one commit): dcterms:created joins the chip row when a subject
  has no real general:status claims, everywhere at once. Parts got
  statusClaimsOrCreated() as the ONE rule -- statusClaims() (entity
  pages, subtask table via its byPred slice) and projectsOverview()
  (list rows) all route through it, so /projects shows created+date as
  a plain untinted chip, the em-dash survives only for the rare subject
  with neither status nor created, and the separate $createdChip view
  closure died as redundant. Sorting still maxes created against
  status times even when real claims hide it from the chips (a fresh
  project with an old status stays near the top).
- The '+N earlier status change(s)' hint in the subtask table is 86ed:
  depth is one click away on the child's own page; statusCount left the
  row payload with it.
- Subtask table now splits status and date into separate <td>s (header
  Status colspan=2): status right-aligned, date left-aligned, so the
  words meet at a center seam and column widths stop shoving the dates
  around (owner layout call). Tint class rides the status cell.
- Pre-merge self review (owner prompt: "looks great on the surface"):
  - Class names spelled out per owner (the st-* round's little
    siblings): .projlist/.proj/.prow/.trow/.pref/.ptitle/.ptasks ->
    .project-list/.project-card/.project-row/.subtask-row/.display-ref/
    .row-title/.subtasks; .subref/.subttl/.substatus/.subwhen ->
    .display-ref/.subtask-title/.subtask-status/.subtask-time. "p"
    really was ambiguous -- parts-list.php has used .prow for PART
    rows since before this branch; that pre-existing one stays (and
    stands as a possible later rename).
  - PageUtil::statusChip() is now the ONE chip renderer (entity status
    rows + /projects cards, byte-identical output, regression-pinned by
    both existing test string asserts).
  - Literal-vs-ref 'data:' tests collapsed onto Parts::isLiteral()
    (PageUtil::isLiteral delegates; statusFacets now takes raw status
    objects and filters, deleting two hand-rolled ref-collection
    loops).
  - Status-value normalization shared: statusChipClass and new
    isClosedStatus() via normalizeStatusValue().
  - Real bug caught: sub-sub-tasks (a->b->c) rendered NOWHERE --
    children attached to their direct parent, the view shows two
    levels, so c hid inside b's unrendered nesting. Grouping now
    resolves every subject's root ancestor (cycle-guarded walk; also
    replaces the separate no-roots cycle fallback and self-cycle
    checks) and flattens all descendants under it, child rows
    stripped of their dead 'children'.
  - Row payload cruft: 'created' key removed (dead since the
    createdChip closure died), 'time' renamed 'recency' to not shadow
    the claim's own time; the batch query gained ORDER BY subject,
    rowid so duplicate created/title statements resolve stably
    (?= was arbitrarily ordered).
- Subtask-table vertical seam (owner catch + own suggestion): base.css
  td vertical-align:top meets a full-size sans .subtask-status and a
  .82em monospace .subtask-time -> unequal line boxes made the date
  float above the status word. Fixed by giving both cells identical
  font metrics (equal line boxes share a baseline automatically, and
  wrapped titles still top-start); only colors remain distinct -- tints
  on .val, muted date.
- Follow-up: the table's status/date cells drop monospace+.82em
  entirely -- regular inherited font like the title (owner), the
  baseline fix only needs the two cells to match each other, not a
  particular typeface. The ref column keeps its monospace.
- Header search box (owner: every page, right of the title/menu bar):
  html-boilerplate now emits the shared search-form fragment after the
  nav -- one fragment, so header and body boxes can't drift; base.css
  flexes it to the bar's right end with a capped input width. No
  autofocus (pages' own boxes keep that role), no clear link; prefills
  whenever the page's viewVars carry $queryText, i.e. the /search
  header box echoes the active query.
- Task-item checkboxes (owner ask, branch task-checkboxes): tsoft1009
  renders markdown `- [x]`-style items as li.task[data-checkbox="c"],
  passing the bracket character through verbatim -- so base.css draws a
  small bordered box whose content is attr(data-checkbox), the author's
  actual mark (x/X/space/dash/word) rather than a guessed tick glyph.
  Hanging-box trick: inline-block with margin-left canceling its width,
  so bullets go (list-style:none) but task and plain items keep aligned
  text, and the box rides the line's baseline. DescriptionFormatterTest
  pins the emitter attribute contract the CSS leans on.
- /about path-form comma fix (owner report 2026-12-23): encodeRef was
  emitting tag: URIs as ...%2C... while the router lifted the path
  segment WITHOUT decoding (my 74a867e comment wrongly assumed servers
  pre-decode PATH_INFO -- php -S hands it through raw), so those links
  "resolved" to a no-statements page. Both halves fixed: ',' is now
  left literal (it's a sub-delim -- legal, unparsed, in path segments
  AND query values), and the segment gets exactly one rawurldecode.
  Convention pinned by tests: comma encoding is purely aesthetic --
  literal ',' and '%2C' spellings, path and query forms, all resolve
  identically; no comma-as-separator magic anywhere (QueryString splits
  only on &/=). A URI that literally contains '%2C' text still survives
  encode/decode intact (% escapes to %25 first).
- The decode-count whiplash, field-confirmed (2026-12-23): Apache's
  PATH_INFO is percent-DECODED (owner's production run of the old
  no-decode code resolved %2C links), while php -S leaves the raw path
  in REQUEST_URI and only decodes PATH_INFO when the URL starts with a
  script file -- same superglobal, per-server meaning, magic-quotes
  redux. Resolution: never read the ambiguous variables -- Request::
  fromGlobals now derives the path from REQUEST_URI (raw by spec on
  Apache, php -S and the nginx fastcgi convention; PATH_INFO only as
  last-resort CGI fallback), and the Router owns exactly ONE
  rawurldecode, applied to the FIRST segment after /about/ (split
  before decode: %2F stays inside the URI; a literal sub-component is
  reserved for a future /about/<uri>/thing and 404s). So deployments
  can no longer change how many decodes a URI gets; RequestTest pins
  the raw-preference, RouterTest the split ordering both ways.
  Apache caveat for URIs containing slashes (http:// refs arrive as
  %2F from encodeRef): default AllowEncodedSlashes Off answers 404
  before PHP runs -- set NoDecode if such links must resolve in prod;
  literal and %-spellings of everything else (commas, colons) work
  under the default config.
- Corollary (owner): PATH_INFO isn't merely "decoded some unknown
  number of times" -- it is unuseable in principle, because folding
  %2F into '/' is an information LOSS: after the server hands it over,
  nothing can distinguish a URI's own slashes from structural path
  separators, which is precisely what split-before-decode relies on.
  Comments in Request::fromGlobals now say so, and the "how many
  times do we urldecode?" question stays answered structurally (raw
  REQUEST_URI in, exactly one Router decode) rather than by guessing.
- Fallback neutralisation (owner framing: "get back to the same meaning
  so we don't over-decode"): the PATH_INFO fallback now re-escapes '%'
  (% -> %25) before handing the value down the REQUEST_URI pipeline.
  Rationale: every path into requestToAction is promised exactly ONE
  pending decode; a server-decoded PATH_INFO has zero, so without
  neutralising, the Router's decode would eat URI text (%20-as-literal
  collapsing to a space). Re-escaping the percent restores the
  promise for everything EXCEPT the slash-folding, which is
  unrecoverable by construction -- and notably '/' must NOT be
  re-encoded, that would corrupt the structural /about/ separator
  (the loss is precisely that the two meanings now share one byte).
  RequestTest pins both halves: re-escape applied, plain URIs
  untouched.
- Evidence audit of the last three bullets (owner question 2026-12-23):
  the "magic quotes" framing overstated the finding. What was PROVEN
  (local probes): php -S omits PATH_INFO in router-script mode (old
  code therefore read raw REQUEST_URI) and supplies it decoded once in
  script-prefix mode; REQUEST_URI itself was raw everywhere seen.
  Apache's PATH_INFO decoding remains INFERRED from the owner's
  production observation (old no-decode code resolved %2C links there),
  never directly probed. So the servers' PATH_INFO decode counts may
  well agree; the actual fault is AVAILABILITY plus meaning-mixing --
  which variable feeds pathInfo varies by deployment, and the two
  candidates sit at different decode stages. The design response
  (raw-REQUEST_URI-only, Router-owned single decode, %2F/'/ note)
  stands under either diagnosis; Request.php comment corrected.
- /pathdebug/<anything> field probe (owner idea): Router returns
  text/plain listing the literal REQUEST_URI/PATH_INFO/SCRIPT_NAME/
  QUERY_STRING it was handed, plus our derived raw path and, for
  /about-style input, the post-decode segment. Turns the Apache
  PATH_INFO question from inference into one curl
  (/pathdebug/tag:a%2Cb%252Fc): ',' where %2C was sent = server
  decoded; %252C->%2C = exactly one round; folded slashes = the
  irreversible loss. Intended to be 86ed once every deployment has
  been measured.
- encodeRef split by embedding context (owner naming review): the one
  encoder blurred WHERE a URI gets embedded. minimallyUriEncode-
  PathComponent owns the strict set ('/' must escape -- the Router
  splits components before decoding; ? # % space too; ':' ',' stay
  literal) and minimallyUriEncodeQsValue calls it, additionally
  releasing '/' as pure mid-value data while keeping & = # % escaped
  ('? ' stays escaped by choice: legal mid-value but intermediary-
  mumble-prone, and literalness buys query values nothing). aboutUrl
  picks per form; tests pin both contract halves and the query form
  resolving comma-tag URIs live.
