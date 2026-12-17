.PHONY: help deps lint test zip e2e release

# The release version is the module's own ($this->version).
VERSION := $(shell sed -n "s/.*\$$this->version = '\([^']*\)';.*/\1/p" logilloshipping/logilloshipping.php)
# The stand-in Logillo API, from the library's checkout next to this one.
MOCK ?= ../logillo-library-php-marketplace/dev/mock-api.php

help: ## List targets
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  \033[36m%-8s\033[0m %s\n", $$1, $$2}'

deps: ## Install the locked dependencies (the shared library) into logilloshipping/vendor
	@cd logilloshipping && composer install -q --no-dev

lint: ## Syntax check of every PHP file of the module's own
	@find logilloshipping dev tests -name '*.php' -not -path 'logilloshipping/vendor/*' -print0 | xargs -0 -n1 php -l > /dev/null && echo "lint ok"

test: lint ## Unit tests of the release facts (the shared core's are the library's)
	php tests/run.php

zip: deps test ## dist/logilloshipping-<version>.zip, the file a shop uploads (with vendor/)
	@mkdir -p dist
	rm -f dist/logilloshipping-$(VERSION).zip
	zip -qr dist/logilloshipping-$(VERSION).zip logilloshipping -x '*.DS_Store' 'logilloshipping/config.xml' 'logilloshipping/config_*.xml'
	@echo "dist/logilloshipping-$(VERSION).zip"

e2e: zip ## End-to-end tests in a real browser on a fresh shop, against the stand-in API (e2e/run.sh)
	cd e2e && npm ci --silent && npx playwright install chromium > /dev/null
	MOCK=$(abspath $(MOCK)) e2e/run.sh

release: zip ## Publish v<version> on GitHub: the zip and update.json, which shops' module reads
	@php dev/release.php check
	@cd logilloshipping && composer show logillo/marketplace-core | grep -Eq '^versions : \* v?[0-9]+\.[0-9]+\.[0-9]+$$' || { echo "release: lock logillo/marketplace-core to a released version"; exit 1; }
	@test -z "$$(git status --porcelain)" || { echo "release: commit everything first"; exit 1; }
	@git fetch -q origin && test "$$(git rev-parse HEAD)" = "$$(git rev-parse origin/main)" || { echo "release: push main first"; exit 1; }
	@! git ls-remote --exit-code --tags origin "refs/tags/v$(VERSION)" > /dev/null || { echo "release: v$(VERSION) is released already"; exit 1; }
	cp dist/logilloshipping-$(VERSION).zip dist/logilloshipping.zip
	php dev/release.php manifest > dist/update.json
	php dev/release.php notes > dist/notes.md
	gh release create "v$(VERSION)" dist/logilloshipping.zip dist/update.json --target "$$(git rev-parse HEAD)" --title "$(VERSION)" --notes-file dist/notes.md --latest
