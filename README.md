# TOGETLTSV Loader and Web Browser (TSoft1010)

A read-only web browser over TOGETLTSV statement streams loaded into SQLite.

Split out from [Scratch38-S0036](https://github.com/TOGoS/Scratch38/tree/subtrees/s0036/master),
a Java program for extracting data from various personal documents
and emitting them as [TOGETLTSV](https://www.nuke24.net/docs/2026/TOGETLTSV202601.html).

## Architecture

Standard Phrebar project architecture:

The whole project is usable standalone or as a library.

The browser returns Nife `HTTP_Response`/`Blob` objects, so it can be embedded from another site.

Functions are written in a 'mostly functional' style,
where side-effects are delayed as long as possible.

## Layout

This follows the Phrebar / PHPTemplateProject conventions:

- `composer.json` - PHP package/dependency info (Composer). Pulls `ryprop/nife`
  and `togos/action`.
- `init-environment.php` - loads the autoloader and builds the Registry.
- `init-error-handling.php` - robust early error/exception logging.
- `init-test-environment.php` - bootstrap for the test runner.
- Environment: `TOGETL_DB` selects the database file (default `out/thedb.sqlite3`).
  No JSON config files. Link base paths are derived per request (relative),
  not configured.
- `www/` - web document root (`bootstrap.php`, static assets).
- `util/` - thin command-line entry points (executables, no `.php` extension).
- `src/main/php/TOGoS/TS1010/` - application components (Registry, Router,
  Database, TOGETLTSVImporter, TOGETLTSVParser, LineSplitter,
  DBStatementInserter, PageUtil, PageAction/*).
- `src/views/php/` - view templates.
- `src/tools/ts/` - Bun/TypeScript query model and client shared by the query
  CLIs and the OpenCode plugin (`schema.ts`, `query.ts`, `DBClient.ts`,
  `sql.ts`, `formatTable.ts`, `cli.ts`).
- `.opencode/plugins/ts1010-db.ts` - OpenCode plugin exposing
  `ts1010_db_query` and `ts1010_db_query_statements`.
- `out/` - generated: the loaded `out/thedb.sqlite3`.

## Terminology

All values are referenced by URI.

In general, "**reF**" is used to mean a by-name reference
which may be a URI or some shorthand
whose resolution rules depend on context.

In the SQLite database, anything in the `source`/`subject`/`predicate`/`object` columns
is an **IDB ref** by convention: a URI-shaped name owned by this database.

## Build and Run

```sh
make                  # composer install + lint, then load the demo streams
make run-web-server   # load the demo DB and serve at http://localhost:8080/
```

To load streams by hand:

```sh
php util/load-togetltsv \
	fixtures/demo/3DPrintingData.togetltsv \
    fixtures/demo/namespaces.togetltsv
```

Streams declare a stable source-file entity (`togetl:sourceFile`), so
re-importing an updated document adds a second import of the same entity;
the whole load runs in one transaction. Pass `--supersede` to also drop
older imports of the entities just loaded (plain loads never delete).
`php util/gc-imports` reports stale versions and entity-less imports
(report-only by default; `--stale-versions` / `--identity-less` to delete).
To pick a survivor among versions already in the database, without
re-loading anything: `--keep <ref>` (import source URI, document URI, or a
unique suffix like `togetl:document-import:V3`) drops every *other* import
of that one's entity -- keeper is chosen by identity, never by arrival.

The database is disposable and can be recreated from TOGETLTSV streams on demand.
See [SETUP.md](SETUP.md) for prerequisites.

## Query tools

`util/query-statements` and `util/query-db` are Bun scripts over the same database.
They open it read-only by default and require it to already exist, so a missing
path fails instead of creating an empty file. The path comes from `--db=<path>`,
then `TOGETL_DB`, then `out/thedb.sqlite3` next to the script. `util/query-db
--allow-write` is the only way to open it read-write.

```sh
util/query-statements --filter='object:like=%gridbeam%' --limit=50
util/query-statements --filter='predicate=http://www.w3.org/1999/02/22-rdf-syntax-ns#type&object:like=%grid%' --table
util/query-statements --filter='subject=urn:oid:...' --order-by=subject,-object --limit=10
util/query-db "SELECT predicate, COUNT(*) AS n FROM statement GROUP BY predicate ORDER BY n DESC LIMIT 10"
```

`util/query-statements` takes a filter expression instead of SQL. The
shorthand is its string form: `field[:operator]=value` pairs joined by `&`
(ANDed), with operator one of `eq` (default), `neq`, `lt`, `le`, `gt`, `ge`,
`like`, `notlike`, `in`, `notin`, `is` (`is=null`, `is=notnull`); `in` and
`notin` take comma-separated lists. `not:` composes in the key, negating
whatever follows it in the chain (`object:not:eq=x`, `field:not:is=null`).
Values are never scanned for syntax, so `subject=urn:oid:...` needs no
operator prefix. `--where=<sql>` is the escape hatch: a raw SQL boolean
predicate, ANDed with `--filter`.

### Filter conventions

A filter string is our conventional key-equals-value string representation
of the structured filter model -- the same tagged-union the plugin's
`filter` object uses. Each pair maps directly to a comparison node
(columns are the five statement fields, operators the union's ops), `&`
builds the AND node, and `not:` wraps one. This is based on, and
deliberately deviates from, PHP-CMIPREST's stringified filter syntax: the
structured forms stay compatible, but where CMIPREST puts the operator in
the value, we keep the whole operator chain in the key -- leaving the
value strictly as data, URI colons and all.

The filter is a union of all its parts in the sense that matters: it is
the conjunction of every pair given, so the result is always a subset of
what fewer filters would return. Adding filters only ever narrows;
specifying none means no constraint at all -- you get everything (up to
the row guards).

One concession to `&` being the pair separator survives in the value:
values are percent-decoded once on arrival (`%26` for a literal `&`,
`%25` for a literal `%`), while `LIKE` uses SQL wildcards (`%`, `_`).
The residual trap: a wildcard directly before hex-looking text is eaten
by that decoding (`object:like=%100...` begins with `%10` -- a control
byte), and stored `data:` values are themselves percent-encoded, so
matching a stored space means double-encoding (`%2520` -> `%20`). The
structured `filter` object skips decoding entirely; prefer it when `%`
is meaningful.

`util/query-db` runs exactly one SQL statement. A query without an explicit
`LIMIT` (or `--limit`) that would return more than 100 rows is an error;
structured limits (the `--limit` option, the plugin's `limit`) must be at most
10000 — page with `--offset`. `--table` renders an aligned table; the default is JSON.

The OpenCode plugin exposes the same query model as `ts1010_db_query` and
`ts1010_db_query_statements`. Both tools require an explicit `dbPath`, for
example `out/thedb.sqlite3`. `ts1010_db_query_statements` accepts a structured
`filter` object, the `filterText` shorthand, or the raw `whereSql` predicate,
plus `orderBy`, `limit`, and `offset`.

## Status

- **Importer**: loads TOGETLTSV streams into the SQLite database; exercised by
  `util/load-togetltsv` (CLI) and the Makefile.
- **Browser**: provides a web interface to look at the data.
  Currently somewhat skeletal, but has specialized views for TOGoS's '3D Parts'
  data, including a filterable parts list with two layouts
  (`/parts?$anyText:containsWords=filament+port&$format.layout=list`).
  Goal is to be able to 'nicely' show information on various types of things.
- **Schema**: lean 5-column `statement` table, no surrogate ID.
- **Query tools**: Bun CLIs and an OpenCode plugin for read-only SQL and
  filtered statement queries against the browsed database.
- **Known inefficiency**: text search decodes every candidate `object`
  per-row via a SQL callback (`togetltext`); fine at demo scale, and the
  scale answer (a derived FTS5-trigram index) touches the import, supersede,
  and filter layers, so it is deferred rather than half-adopted.
