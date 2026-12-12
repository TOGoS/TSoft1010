SHELL := bash

.DELETE_ON_ERROR:

.PHONY: all
all: lint test out/thedb.sqlite3

.PHONY: clean
clean:
	rm -rf out

# PHP source files (library, views, CLI entry points, bootstrap, tests).
# util/ also has non-PHP entry points, so list the PHP ones explicitly.
PHP_UTIL_FILES := util/gc-imports util/load-togetltsv util/curate-fixtures
PHP_FILES := $(shell find src www init-environment.php init-error-handling.php init-test-environment.php -type f -name '*.php' 2>/dev/null) $(PHP_UTIL_FILES)

.PHONY: lint
lint:
	@for f in $(PHP_FILES); do php -l "$$f" > /dev/null || exit 1; done
	@echo "lint ok: $(words $(PHP_FILES)) file(s)"

vendor/autoload.php: composer.json
	composer install

.PHONY: test
test: vendor/autoload.php test-ts
	php vendor/bin/phpsimplertest --bootstrap init-test-environment.php src/test/php

# Bun/TypeScript tests for the query tools. Skipped when Bun is not installed
# (the tools are optional, so a PHP-only checkout stays green).
.PHONY: test-ts
test-ts:
	@if command -v bun >/dev/null 2>&1; then bun test src/test/ts; \
	else echo "test-ts: bun not installed, skipping"; fi


# The browsed database uses the lean 5-column schema and is produced by the
# PHP importer, recreated from the committed TOGETLTSV streams. It deletes any
# pre-existing file first, since the schema may differ from an older build.
DEMO_FIXTURES := fixtures/demo
TOGETLTSV_INPUTS := $(wildcard $(DEMO_FIXTURES)/*.togetltsv)

out/thedb.sqlite3: vendor/autoload.php $(TOGETLTSV_INPUTS) $(PHP_FILES)
	rm -f "$@"
	php util/load-togetltsv $(foreach f,$(TOGETLTSV_INPUTS),"$f")

.PHONY: load
load: out/thedb.sqlite3

.PHONY: run-web-server
run-web-server: out/thedb.sqlite3
	php -S localhost:8080 -t www www/bootstrap.php
