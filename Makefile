.PHONY: help lib lint test zip release

# The release version is the module's own ($this->version).
VERSION := $(shell sed -n "s/.*\$$this->version = '\([^']*\)';.*/\1/p" logilloshipping/logilloshipping.php)
LIB ?= ../logillo-library-php-marketplace

help: ## List targets
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-8s\033[0m %s\n", $$1, $$2}'

lib: ## Copy the shared library (logillo-library-php-marketplace) into logilloshipping/lib, and its mock API into dev/
	@test -d $(LIB)/src || { echo "lib: no library at $(LIB)"; exit 1; }
	@mkdir -p logilloshipping/lib
	@cp $(LIB)/src/*.php logilloshipping/lib/
	@perl -0pi -e "s/^namespace Logillo\\\\Marketplace;\n/namespace Logillo\\\\Marketplace;\n\nif (!defined('_PS_VERSION_')) {\n    exit;\n}\n/m" logilloshipping/lib/*.php
	@cp $(LIB)/dev/mock-api.php dev/mock-api.php
	@echo "lib: $$(git -C $(LIB) describe --always --dirty 2>/dev/null || echo uncommitted)"

lint: ## Syntax check of every PHP file
	@find logilloshipping dev tests -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null && echo "lint ok"

test: lint ## Unit tests of the release facts (the shared core's are the library's)
	php tests/run.php

zip: test ## dist/logilloshipping-<version>.zip, the file a shop uploads
	@mkdir -p dist
	zip -qr dist/logilloshipping-$(VERSION).zip logilloshipping -x '*.DS_Store' 'logilloshipping/config.xml' 'logilloshipping/config_*.xml'
	@echo "dist/logilloshipping-$(VERSION).zip"

release: zip ## Publish v<version> on GitHub: the zip and update.json, which shops' module reads
	@$(MAKE) -s lib
	@php dev/release.php check
	@test -z "$$(git status --porcelain)" || { echo "release: commit everything first"; exit 1; }
	@git fetch -q origin && test "$$(git rev-parse HEAD)" = "$$(git rev-parse origin/main)" || { echo "release: push main first"; exit 1; }
	@! git ls-remote --exit-code --tags origin "refs/tags/v$(VERSION)" > /dev/null || { echo "release: v$(VERSION) is released already"; exit 1; }
	cp dist/logilloshipping-$(VERSION).zip dist/logilloshipping.zip
	php dev/release.php manifest > dist/update.json
	php dev/release.php notes > dist/notes.md
	gh release create "v$(VERSION)" dist/logilloshipping.zip dist/update.json --target "$$(git rev-parse HEAD)" --title "$(VERSION)" --notes-file dist/notes.md --latest
