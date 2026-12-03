#!/bin/sh
# The template's own check of bin/init.php (CI: .github/workflows/template.yml): each mode on a copy of the working
# tree, then that copy's whole check (./ci.sh), no identifier of the example left outside the guides, and the content
# test (kept as it is) in the module's tests namespace.
# Usage: bin/init-selftest.sh [default|without-adapter|adapter-only] (default: all three)
set -eu
cd "$(dirname "$0")/.."
work=$(mktemp -d "${TMPDIR:-/tmp}/init-selftest.XXXXXX")
trap 'rm -rf "$work"' EXIT
for mode in ${1:-default without-adapter adapter-only}; do
    copy="$work/$mode"
    mkdir "$copy"
    tar --exclude=./vendor --exclude=./.git --exclude=./.dev --exclude=./.phpunit.cache -cf - . | tar -xf - -C "$copy"
    # an apostrophe in the title goes into PHP strings escaped (the default mode); the others take a plain one
    case $mode in
        default) flag= title="Teacher's trips – 2027" ;;
        *) flag="--$mode" title='Kirándulások' ;;
    esac
    echo "== $mode"
    # shellcheck disable=SC2086
    php "$copy/bin/init.php" --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' \
        --title "$title" $flag
    (cd "$copy" && ./ci.sh)
    find "$copy" -name '*.php' -not -path "$copy/vendor/*" | while read -r file; do php -l "$file" >/dev/null || exit 1; done
    php -r '
        $root = $argv[1];
        $skip = "~^(vendor|\.phpunit\.cache|docs/guide)/|^(AGENTS\.md|\.github/workflows/release\.yml)$~";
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
    # the content test keeps its allow-list but is in the tests' namespace (composer.json's autoload-dev)
    grep -qxF 'namespace Acme\SchoolTrips\Tests;' "$copy/tests/RepositoryContentTest.php" \
        || { echo "tests/RepositoryContentTest.php is not in the namespace Acme\SchoolTrips\Tests"; exit 1; }
    grep -qF 'module-template' "$copy/tests/RepositoryContentTest.php" \
        || { echo "tests/RepositoryContentTest.php lost its allow-list"; exit 1; }
    [ ! -e "$copy/bin/init.php" ] || { echo "bin/init.php is left"; exit 1; }
    # no version written: the release workflow's tag is the version
    ! grep -q '"version"' "$copy/composer.json" || { echo "composer.json has a version"; exit 1; }
done
# a title that would break a file is refused before anything changes
copy="$work/refused"
mkdir "$copy"
tar --exclude=./vendor --exclude=./.git --exclude=./.dev --exclude=./.phpunit.cache -cf - . | tar -xf - -C "$copy"
for title in 'Say "hi"' 'Back\\slash' '<b>Bold</b>' '$price' '-dash first'; do
    if php "$copy/bin/init.php" --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' \
        --title "$title" 2>/dev/null; then
        echo "the title $title was accepted"; exit 1
    fi
done
grep -q '"name": "digiszter/module-template"' "$copy/composer.json" && [ -e "$copy/bin/init.php" ] \
    || { echo "a refused title changed the copy"; exit 1; }
echo "bin/init.php: every mode passes"
