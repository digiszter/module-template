#!/bin/sh
# The template's own check of bin/init.php (CI: .github/workflows/template.yml): each mode on a copy of the working
# tree, then that copy's whole check (./ci.sh), no identifier of the example left outside the guides, and the content
# test (kept as it is) in the module's tests namespace. A fake gh answers, offline, init's calls: immutable releases,
# the host's pins (bin/host-pins.sh init: a dev host release and a host repository's artifacts), Actions' pull requests
# and the read-only App's credentials: all done (default), all refused (without-adapter), no gh at all (adapter-only).
# Usage: bin/init-selftest.sh [default|without-adapter|adapter-only] (default: all three)
set -eu
cd "$(dirname "$0")/.."
work=$(mktemp -d "${TMPDIR:-/tmp}/init-selftest.XXXXXX")
trap 'rm -rf "$work"' EXIT
php=$(command -v php)
mkdir "$work/gh" "$work/no-gh" "$work/fake"
# the fake host repository: a newer tested record that expired, one whose host artifact is gone, then the newest kept
old=1111111111111111111111111111111111111111 gone=2222222222222222222222222222222222222222 kept=3333333333333333333333333333333333333333
sha=abababababababababababababababababababababababababababababababab
printf '# The pinned School OS dev host image (dev host 9.8.7).\nghcr.io/example/dev-host@sha256:%s\n' "$sha" > "$work/fake/host.lock"
printf '# source: https://%s/acme/school-os\n# tested: no\n%s  school-os-host-%s.tar.gz\n' github.com "$sha" "$old" \
    | base64 > "$work/fake/release-pin"
printf '{"commit": "%s", "archive": {"file": "school-os-host-%s.tar.gz", "sha256": "%s"}, "tested_by": "https://%s/acme/school-os/actions/runs/42"}\n' \
    "$kept" "$kept" "cdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcd" github.com > "$work/fake/tested.json"
(cd "$work/fake" && zip -q tested.zip tested.json)
cat > "$work/fake/artifacts.json" <<JSON
{"artifacts": [
  {"id": 9, "name": "school-os-host-tested-$old", "expired": true},
  {"id": 8, "name": "school-os-host-tested-$gone", "expired": false},
  {"id": 7, "name": "school-os-host-pr-$kept", "expired": false},
  {"id": 6, "name": "school-os-host-tested-$kept", "expired": false},
  {"id": 5, "name": "school-os-host-$kept", "expired": false},
  {"id": 4, "name": "school-os-host-$old", "expired": false}
]}
JSON
cat > "$work/gh/gh" <<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$GH_CALLS"
[ "$GH_ANSWER" = ok ] || { echo 'Must have admin rights to Repository. (HTTP 403)' >&2; exit 1; }
case "$*" in
    'api repos/digiszter/dev-host/releases/latest --jq .tag_name') echo 9.8.7 ;;
    'release download 9.8.7 -R digiszter/dev-host -p host.lock -O '*) cp "$FAKE/host.lock" "$9" ;;
    'api repos/digiszter/dev-host/contents/.github/host-artifact?ref=9.8.7 --jq .content') cat "$FAKE/release-pin" ;;
    'api repos/acme/school-os/actions/artifacts?per_page=100&page=1') cat "$FAKE/artifacts.json" ;;
    'api repos/acme/school-os/actions/artifacts/6/zip') cat "$FAKE/tested.zip" ;;
    'variable list -R acme/school-trips '*) echo SOS_READ_APP_ID ;;
    'secret list -R acme/school-trips '*) echo SOS_READ_APP_PRIVATE_KEY ;;
    'api -X PUT '*) ;;
    *) echo "fake gh: unexpected call: $*" >&2; exit 1 ;;
esac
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
    PATH=$path GH_CALLS="$work/gh-calls" GH_ANSWER=$answer FAKE="$work/fake" "$php" "$copy/bin/init.php" --name school_trips \
        --package acme/school-trips --namespace 'Acme\SchoolTrips' --title "$title" $flag > "$work/init-out" || { cat "$work/init-out"; exit 1; }
    cat "$work/init-out"
    # gh's calls: immutable releases, the pins, Actions' pull requests, the credentials (refused: the pins stop at the first)
    case $answer in
        none) want='' ;;
        refused) want="api -X PUT repos/acme/school-trips/immutable-releases
api repos/digiszter/dev-host/releases/latest --jq .tag_name
api -X PUT repos/acme/school-trips/actions/permissions/workflow -f default_workflow_permissions=read -F can_approve_pull_request_reviews=true
variable list -R acme/school-trips --json name --jq .[].name
secret list -R acme/school-trips --json name --jq .[].name" ;;
        ok) want="api -X PUT repos/acme/school-trips/immutable-releases
api repos/digiszter/dev-host/releases/latest --jq .tag_name
release download 9.8.7 -R digiszter/dev-host -p host.lock -O HOST_LOCK --clobber
api repos/digiszter/dev-host/contents/.github/host-artifact?ref=9.8.7 --jq .content
api repos/acme/school-os/actions/artifacts?per_page=100&page=1
api repos/acme/school-os/actions/artifacts/6/zip
api -X PUT repos/acme/school-trips/actions/permissions/workflow -f default_workflow_permissions=read -F can_approve_pull_request_reviews=true
variable list -R acme/school-trips --json name --jq .[].name
secret list -R acme/school-trips --json name --jq .[].name" ;;
    esac
    [ "$(sed -E 's~ -O [^ ]+/host\.lock ~ -O HOST_LOCK ~' "$work/gh-calls")" = "$want" ] \
        || { echo "gh was not called as it should be:"; cat "$work/gh-calls"; exit 1; }
    case $answer in
        ok) grep -qxF 'Immutable releases are on for acme/school-trips.' "$work/init-out" \
                && grep -qxF 'dev/host.lock: the dev host 9.8.7. .github/host-artifact: the tested host '"$kept" "$work/init-out" \
                && grep -qxF 'GitHub Actions may open pull requests in acme/school-trips (the dev host workflow).' "$work/init-out" \
                && grep -qxF "The read-only GitHub App's credentials are set in acme/school-trips." "$work/init-out" ;;
        refused) grep -qF 'Immutable releases are NOT on for acme/school-trips (gh: Must have admin rights to Repository. (HTTP 403))' "$work/init-out" \
                && grep -qF 'The host is NOT pinned (bin/host-pins.sh: no release of digiszter/dev-host can be read)' "$work/init-out" \
                && grep -qF 'GitHub Actions may NOT open pull requests in acme/school-trips (gh: Must have admin rights' "$work/init-out" \
                && grep -qF 'Missing in acme/school-trips (or not readable with gh'"'"'s login): the variable SOS_READ_APP_ID, the secret SOS_READ_APP_PRIVATE_KEY' "$work/init-out" ;;
        none) grep -qF 'Immutable releases are NOT on for acme/school-trips (gh is not installed)' "$work/init-out" \
                && grep -qF 'The host is NOT pinned (bash is not installed)' "$work/init-out" \
                && grep -qF 'GitHub Actions may NOT open pull requests in acme/school-trips (gh is not installed)' "$work/init-out" ;;
    esac && { [ $answer = ok ] || grep -qF 'gh api -X PUT repos/acme/school-trips/immutable-releases, or on GitHub: Settings' "$work/init-out"; } \
        || { echo "bin/init.php does not say what it did about immutable releases, the pins, Actions or the credentials"; exit 1; }
    # the pins: the newest dev host release's host.lock as it is, the newest tested host artifact still kept
    if [ $answer = ok ]; then
        cmp -s "$work/fake/host.lock" "$copy/dev/host.lock" || { echo "dev/host.lock is not the release's host.lock"; exit 1; }
        [ "$(grep -v '^#' "$copy/.github/host-artifact")" = "cdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcd  school-os-host-$kept.tar.gz" ] \
            && grep -qxF "# host: $(printf %.12s "$kept") (the newest tested host at bin/init.php; tested: run 42)" "$copy/.github/host-artifact" \
            || { echo ".github/host-artifact is not the newest tested host artifact:"; cat "$copy/.github/host-artifact"; exit 1; }
    else
        cmp -s dev/host.lock "$copy/dev/host.lock" && [ ! -e "$copy/.github/host-artifact" ] \
            || { echo "a pin was written though gh could not read the releases"; exit 1; }
    fi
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
