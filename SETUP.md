# Setup

What this project needs, and how to get it on Debian or Alpine.

## What you need

| Component | Needed for | Debian 13 | Alpine |
| --- | --- | --- | --- |
| PHP CLI + `pdo_sqlite` | importer (`util/load-togetltsv`) and browser | `php-cli php-sqlite3` | `php php-cli php-pdo_sqlite` |
| Composer | install PHP dependencies (`vendor/`) | `composer` | `composer` |
| curl, ca-certificates | composer downloads | apt | apk |
| [Bun](https://bun.sh/) 1.x (optional) | query CLIs (`util/db-*`); the OpenCode plugin uses OpenCode's own runtime | `curl -fsSL https://bun.sh/install \| bash` | same |

`scripts/install-deps.sh --distro debian|alpine` installs the PHP packages and
the download prerequisites. Install Bun separately if you want the query tools;
`make` and the web browser do not need it.

## Quick start

```sh
scripts/install-deps.sh --distro debian   # or alpine
make                                      # composer install, lint, load demo streams
make run-web-server                       # http://localhost:8080/
```

## Database

`out/thedb.sqlite3` holds the lean 5-column `statement` table and is recreated
from the committed `fixtures/demo/*.togetltsv` streams. Load by hand with:

```sh
php util/load-togetltsv --reset fixtures/demo/3DPrintingData.togetltsv \
                        fixtures/demo/namespaces.togetltsv
```

See [README.md](README.md) for the layout and [DEVLOG.md](DEVLOG.md) for the
schema and terminology decisions.

## Query tools

If Bun is installed, `util/query-statements` and `util/query-db` read the same
database without going through PHP:

```sh
util/query-statements --filter='object:like=%gridbeam%' --limit=50
util/query-db "SELECT COUNT(*) AS n FROM statement"
```

They open the database read-only by default and fail if it does not exist. See
[README.md](README.md#query-tools) for path resolution, the filter shorthand, and
the row limit.
