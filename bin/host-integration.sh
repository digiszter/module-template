#!/usr/bin/env bash
# The module's host integration tests (tests/host/): copied into the tests/ of a School OS host checkout that has
# this package installed (composer require), then run there with the host's PHPUnit on the host's test database.
#   bin/host-integration.sh <host directory>
# Exit code: PHPUnit's; 2 bad use or a host test of the same name that differs.
set -euo pipefail
here="$(cd "$(dirname "$0")/.." && pwd)"
host="$(cd "${1:?usage: bin/host-integration.sh <host directory>}" && pwd)"
classes=()
for file in "$here"/tests/host/*.php; do
    target="$host/tests/$(basename "$file")"
    if [ -e "$target" ] && ! cmp -s "$file" "$target"; then
        echo "The host has a different $(basename "$file"): does it carry the module built in?" >&2
        exit 2
    fi
    cp "$file" "$target"
    name="$(basename "$file" .php)"
    [[ $name == *Test ]] && classes+=("$name")
done
filter="$(IFS='|'; echo "${classes[*]}")"
cd "$host"
exec php -d memory_limit=1G vendor/bin/phpunit --filter "/\\\\($filter)::/"
