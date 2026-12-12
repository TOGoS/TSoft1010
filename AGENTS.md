# Agent instructions for TSoft1010

For general instructions
[/home/tog/docs/TSoft40/AGENT-STARTER.md](https://github.com/TOGoS/TSoft40/blob/master/AGENT-STARTER.md)
(if that path is missing locally, fetch the GitHub URL).

## What this project is

TSoft1010 (split out from Scratch38-S0036 / TOGETL as Scratchier46-C15004,
renamed for standalone Composer packaging)
loads TOGETLTSV 202601 statement streams into SQLite
and provides a read-only web browser in `www/`.

It is primarily PHP. Scratch38-S0036 converts source documents into TOGETLTSV;
this project loads those streams and browses them. An earlier Java loader was
retired once the PHP importer covered what the browser needs. A small
Bun/TypeScript layer (`util/query-db`, `util/query-statements`, and the
`.opencode/plugins/ts1010-db.ts` OpenCode plugin) provides read-only query
tools over the browsed database.

## Structure and conventions

Follows the Phrebar / PHPTemplateProject layout and PHP style (smart tabs for
leading indentation, same-line braces):

- Class prefix `TOGoS_TS1010_` -> directory `src/main/php/TOGoS/TS1010/` (underscores
  in class names are PSR-0 namespace separators; directory names have none).
- Components reach siblings via the Registry (`$this->database`, `$this->router`).
- `init-environment.php` builds and returns the `$registry`; `util/` scripts and
  `www/bootstrap.php` are thin entry points over those components.
- Public API is Nife: pages return `Nife_HTTP_Response`/`Nife_Blob`, so the
  browser can be embedded from another site.
- Terminology: "URI" (not "IRI"); term-column values are "IDB refs" (see
  `DEVLOG.md`). Predicates still must not carry a `-ref` suffix.
- The browsed DB is `out/thedb.sqlite3` with the lean 5-column `statement`
  table, recreated from `fixtures/demo/*.togetltsv` by `util/load-togetltsv`.
  Fixtures are a *curated* demo subset (a few hundred lines), never the full
  personal dataset: regenerate them from the full streams in `out/` with
  `util/curate-fixtures out fixtures/demo`, which the `~/bin/togetl-update-pn2`
  flow does after loading the browsed DB from `out/` directly.
- TypeScript lives in `src/tools/ts/` and uses tabs, double quotes, and
  semicolons. It has no build step: Bun runs the `.ts` files directly.
- The query tools open the database read-only by default and never create it.
  Path order is `--db=<path>`, then `TOGETL_DB`, then `out/thedb.sqlite3` next
  to the script; the OpenCode tools require an explicit `dbPath`. `--allow-write`
  on `util/query-db` is the only write path. Queries are one statement, and
  more than 100 rows without an explicit limit is an error.
- Query expressions are data-only tagged unions in `src/tools/ts/query.ts`,
  rendered by pure functions; values are bound parameters and columns are
  allowlisted. Fronts accept the structured `filter`, the key-side
  `field[:op]=value` shorthand (string form of the same union; based on but
  deliberately deviating from PHP-CMIPREST by keeping operators out of
  values; `not:` composes in the key), or the raw `--where`/`whereSql`
  escape hatch. Structured limits above 10000 are rejected (page with
  `offset`); the raw-SQL `LIMIT` is the escape hatch.

## Validation

```sh
make
```

Lints the PHP, runs `composer install`, and loads the demo streams into
`out/thedb.sqlite3`. `make test` runs the PHP suite plus `bun test src/test/ts`
for the query tools (skipped when Bun is absent). Serve with `make run-web-server`.
If Bun is available,
smoke-test the query tools with `util/query-statements --limit=5 --table`.
