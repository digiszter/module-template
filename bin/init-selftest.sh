#!/bin/sh
# The template's own check of bin/init.php (CI: .github/workflows/template.yml): each mode on a copy of the working
# tree, then that copy's whole check (./ci.sh) and no identifier of the example left outside the guides.
# Usage: bin/init-selftest.sh [default|without-adapter|adapter-only] (default: all three)
set -eu
cd "$(dirname "$0")/.."
work=$(mktemp -d "${TMPDIR:-/tmp}/init-selftest.XXXXXX")
trap 'rm -rf "$work"' EXIT
for mode in ${1:-default without-adapter adapter-only}; do
    copy="$work/$mode"
    mkdir "$copy"
    tar --exclude=./vendor --exclude=./.git --exclude=./.dev --exclude=./.phpunit.cache -cf - . | tar -xf - -C "$copy"
    case $mode in
        default) flag= ;;
        *) flag="--$mode" ;;
    esac
    echo "== $mode"
    # shellcheck disable=SC2086
    php "$copy/bin/init.php" --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' \
        --title 'Kirándulások' $flag
    (cd "$copy" && ./ci.sh)
    php -r '
        $root = $argv[1];
        $skip = "~^(vendor|\.phpunit\.cache|docs/guide)/|^(AGENTS\.md|tests/RepositoryContentTest\.php|\.github/workflows/release\.yml)$~";
        $left = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if ($file->isFile() && preg_match($skip, $relative) !== 1
                && preg_match("~example_notes|example-notes|SchoolOsExample|peldamodul|Példamodul|template:(module|adapter)~u",
                    $relative."\n".file_get_contents($file->getPathname())) === 1) {
                $left[] = $relative;
            }
        }
        if ($left !== []) {
            fwrite(STDERR, "the example\x27s identifiers are left in: ".implode(", ", $left)."\n");
            exit(1);
        }' "$copy"
    [ ! -e "$copy/bin/init.php" ] || { echo "bin/init.php is left"; exit 1; }
done
echo "bin/init.php: every mode passes"
