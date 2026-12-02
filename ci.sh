#!/bin/sh
# The repository's whole check, the same locally and in CI: the Composer install from the lock (the released module
# API and its test kit), the tests, PHPStan at its strictest, the module boundary (only the module API, Psr\, PHP and
# its own classes) and the syntax of the development host's files (dev/: they use the host's classes, so PHPStan does
# not read them). Usage: ./ci.sh
set -eu
cd "$(dirname "$0")"
composer validate --no-check-publish
composer install --no-interaction --no-progress
vendor/bin/phpunit
vendor/bin/phpstan analyse --no-progress -c phpstan.neon.dist
vendor/bin/module-boundary
find dev -name '*.php' | while read -r file; do php -l "$file" >/dev/null || exit 1; done
