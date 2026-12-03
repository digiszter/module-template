#!/bin/sh
# The template's own check of bin/init.php (CI: .github/workflows/template.yml): each mode on a copy of the working
# tree, then that copy's whole check (./ci.sh), no identifier of the example left outside the guides, and the content
# test (kept as it is) in the module's tests namespace. A fake gh answers its call for immutable releases: switched on
# (default), refused (without-adapter), no gh at all (adapter-only).
# Usage: bin/init-selftest.sh [default|without-adapter|adapter-only] (default: all three)
set -eu
cd "$(dirname "$0")/.."
work=$(mktemp -d "${TMPDIR:-/tmp}/init-selftest.XXXXXX")
trap 'rm -rf "$work"' EXIT
php=$(command -v php)
mkdir "$work/gh" "$work/no-gh"
cat > "$work/gh/gh" <<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$GH_CALLS"
[ "$GH_ANSWER" = ok ] || { echo 'Must have admin rights to Repository. (HTTP 403)' >&2; exit 1; }
SH
chmod +x "$work/gh/gh"
for mode in ${1:-default without-adapter adapter-only}; do
    copy="$work/$mode"
    mkdir "$copy"
    tar --exclude=./vendor --exclude=./.git --exclude=./.dev --exclude=./.phpunit.cache -cf - . | tar -xf - -C "$copy"
    # an apostrophe in the title goes into PHP strings escaped (the default mode); the others take a plain one
    case $mode in
        default) flag= title="Teacher's trips – 2027" path="$work/gh:$PATH" answer=ok ;;
        without-adapter) flag="--$mode" title='Kirándulások' path="$work/gh:$PATH" answer=refused ;;
        *) flag="--$mode" title='Kirándulások' path="$work/no-gh" answer=none ;;
    esac
    echo "== $mode"
    : > "$work/gh-calls"
    # shellcheck disable=SC2086
    PATH=$path GH_CALLS="$work/gh-calls" GH_ANSWER=$answer "$php" "$copy/bin/init.php" --name school_trips \
        --package acme/school-trips --namespace 'Acme\SchoolTrips' --title "$title" $flag > "$work/init-out" || { cat "$work/init-out"; exit 1; }
    cat "$work/init-out"
    # immutable releases: switched on through gh, or the exact steps when that is not possible
    case $answer in
        none) [ ! -s "$work/gh-calls" ] ;;
        *) [ "$(cat "$work/gh-calls")" = 'api -X PUT repos/acme/school-trips/immutable-releases' ] ;;
    esac || { echo "gh was not called for immutable releases as it should be"; exit 1; }
    case $answer in
        ok) grep -qxF 'Immutable releases are on for acme/school-trips.' "$work/init-out" ;;
        refused) grep -qF 'Immutable releases are NOT on for acme/school-trips (gh: Must have admin rights to Repository. (HTTP 403))' "$work/init-out" ;;
        none) grep -qF 'Immutable releases are NOT on for acme/school-trips (gh is not installed)' "$work/init-out" ;;
    esac && { [ $answer = ok ] || grep -qF 'gh api -X PUT repos/acme/school-trips/immutable-releases, or on GitHub: Settings' "$work/init-out"; } \
        || { echo "bin/init.php does not say what it did about immutable releases"; exit 1; }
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
