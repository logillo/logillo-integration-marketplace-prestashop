#!/bin/sh
# Runs the end-to-end tests on a fresh shop: starts it (PrestaShop installs
# itself), finishes it (setup.sh), keeps a snapshot of its database, and runs
# Playwright. Arguments go to
# Playwright. AGAIN=1 restores the snapshot of the last run instead of
# installing anew (seconds, not minutes); KEEP=1 leaves the shop up after.
# The module zip comes from dist/ (make zip); the stand-in API from MOCK, else
# the library's checkout next to this repository, else .mock/ as CI put it.
set -e
cd "$(dirname "$0")"
compose="docker compose"
mkdir -p .mock
mock="${MOCK:-../../logillo-library-php-marketplace/dev/mock-api.php}"
if [ -f "$mock" ]; then
	cp "$mock" .mock/mock-api.php
elif [ ! -f .mock/mock-api.php ]; then
	echo "e2e: no stand-in API: set MOCK to the library's dev/mock-api.php" >&2
	exit 1
fi

if [ -n "$AGAIN" ] && [ -f .snapshot.sql ]; then
	$compose up -d --wait db prestashop mock
	$compose exec -T db mariadb -uroot -pe2e-root-password prestashop < .snapshot.sql
else
	$compose down -v --remove-orphans
	$compose up -d --wait db prestashop mock
	$compose exec -T -e E2E_PORT="${E2E_PORT:-8093}" prestashop sh /e2e-setup.sh
	$compose exec -T db mariadb-dump -uroot -pe2e-root-password prestashop > .snapshot.sql
fi
curl -s -X DELETE "http://localhost:${E2E_MOCK_PORT:-9199}/__script" > /dev/null
curl -s -X DELETE "http://localhost:${E2E_MOCK_PORT:-9199}/__requests" > /dev/null

status=0
npx playwright test "$@" || status=$?
[ -n "$KEEP" ] || $compose down -v
exit $status
