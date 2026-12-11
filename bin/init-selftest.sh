#!/bin/sh
# The template's own check of bin/init.php (CI: .github/workflows/template.yml): each mode on a copy of the working
# tree, then that copy's whole check (./ci.sh), no identifier of the example left outside the guides, and the content
# test (kept as it is) in the module's tests namespace. A fake gh answers, offline, init's calls: immutable releases and
# Actions' pull requests: done (default), refused (without-adapter), no gh at all (adapter-only). Every copy keeps the
# template's pin of School OS (dev/host.lock) and the template's Apache-2.0 licence, its NOTICE and attributions, in the
# package: the template's licence (default), a proprietary one (without-adapter), another SPDX one (adapter-only). Then bin/host-pins.sh on a fake registry (the release order, the channels,
# a promotion, a digest that does not hold). With INIT_SELFTEST_IMAGE=1 (needs Docker) the default mode's copy also starts
# on the pinned development image (bin/dev up, bin/dev check) and is removed again.
# Usage: bin/init-selftest.sh [default|without-adapter|adapter-only] (default: all three)
set -eu
cd "$(dirname "$0")/.."
work=$(mktemp -d "${TMPDIR:-/tmp}/init-selftest.XXXXXX")
project="init-selftest-$$"
server=''
cleanup() {
    [ -z "$server" ] || kill "$server" 2>/dev/null || :
    if [ "${INIT_SELFTEST_IMAGE:-0}" = 1 ] && command -v docker >/dev/null; then
        docker container ls -aq --filter "label=com.docker.compose.project=$project" | xargs -r docker container rm -f >/dev/null || :
        for kind in volume network; do
            docker "$kind" ls -q --filter "label=com.docker.compose.project=$project" | xargs -r docker "$kind" rm >/dev/null || :
        done
    fi
    rm -rf "$work"
}
trap cleanup EXIT
php=$(command -v php)
mkdir "$work/gh" "$work/no-gh"
cat > "$work/gh/gh" <<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$GH_CALLS"
[ "$GH_ANSWER" = ok ] || { echo 'Must have admin rights to Repository. (HTTP 403)' >&2; exit 1; }
case "$*" in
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
        default) flag= title="Teacher's trips – 2027" path="$work/gh:$PATH" answer=ok license= ;;
        without-adapter) flag="--$mode" title='Kirándulások' path="$work/gh:$PATH" answer=refused license=proprietary ;;
        *) flag="--$mode" title='Kirándulások' path="$work/no-gh" answer=none license=MIT ;;
    esac
    echo "== $mode"
    : > "$work/gh-calls"
    # shellcheck disable=SC2086
    PATH=$path GH_CALLS="$work/gh-calls" GH_ANSWER=$answer "$php" "$copy/bin/init.php" --name school_trips \
        --package acme/school-trips --namespace 'Acme\SchoolTrips' --title "$title" $flag ${license:+--license "$license"} \
        > "$work/init-out" || { cat "$work/init-out"; exit 1; }
    cat "$work/init-out"
    # the licences: the template's Apache-2.0 text as it is (LICENSE, or LICENSE-APACHE beside the module's own), the
    # template's NOTICE whole at the end of the module's, composer.json and the README naming them, all in the package
    if [ -z "$license" ]; then
        cmp -s LICENSE "$copy/LICENSE" && [ ! -e "$copy/LICENSE-APACHE" ] \
            && grep -qxF "Licence: Apache-2.0, the template's (LICENSE); NOTICE names the module and keeps the template's notice." "$work/init-out" \
            || { echo "the template's licence is not the module's LICENSE as it is"; exit 1; }
        apache=LICENSE want_license=Apache-2.0
    else
        cmp -s LICENSE "$copy/LICENSE-APACHE" \
            || { echo "the template's licence is not in LICENSE-APACHE as it is"; exit 1; }
        grep -qxF 'acme/school-trips' "$copy/LICENSE" && grep -qF 'Apache License,' "$copy/LICENSE" && grep -qF '(LICENSE-APACHE)' "$copy/LICENSE" \
            && ! grep -qF 'TERMS AND CONDITIONS' "$copy/LICENSE" \
            && grep -qF "Licence: the module's own code is $license (LICENSE" "$work/init-out" \
            && grep -qF "the template stays Apache-2.0 (LICENSE-APACHE, as it is) and NOTICE keeps the template's notice" "$work/init-out" \
            || { cat "$copy/LICENSE"; echo "LICENSE is not the module's own, pointing to the template's"; exit 1; }
        case $license in
            proprietary) grep -qF 'All rights reserved' "$copy/LICENSE" ;;
            *) grep -qF "licensed under $license" "$copy/LICENSE" ;;
        esac || { cat "$copy/LICENSE"; echo "LICENSE does not say the module's licence ($license)"; exit 1; }
        apache=LICENSE-APACHE want_license=$license
    fi
    notice_size=$(wc -c < NOTICE)
    tail -c "$notice_size" "$copy/NOTICE" | cmp -s NOTICE - && head -1 "$copy/NOTICE" | grep -qxF 'acme/school-trips' \
        && grep -qF "Its own code: $want_license (LICENSE)." "$copy/NOTICE" && grep -qF "Version 2.0 ($apache)" "$copy/NOTICE" \
        || { cat "$copy/NOTICE"; echo "NOTICE does not keep the template's notice under the module's own"; exit 1; }
    php -r 'exit(json_decode(file_get_contents($argv[1]), true)["license"] === $argv[2] ? 0 : 1);' "$copy/composer.json" "$want_license" \
        || { echo "composer.json's licence is not $want_license"; exit 1; }
    grep -qF "(\`$apache\`), with the attributions in" "$copy/README.md" \
        && grep -qF '](https://github.com/digiszter/integration-contract/tree/main/school-os-license)' "$copy/README.md" \
        || { echo "the README does not name the licences and the development licence's text"; exit 1; }
    (cd "$copy" && git init -q && git add -A && git archive --format=tar "$(git write-tree)" | tar -tf - > "$work/package" && rm -rf .git)
    for file in LICENSE NOTICE ${license:+LICENSE-APACHE}; do
        grep -qxF "$file" "$work/package" || { echo "$file is not in the package (.gitattributes)"; exit 1; }
    done
    # gh's calls: immutable releases, Actions' pull requests
    case $answer in
        none) want='' ;;
        *) want="api -X PUT repos/acme/school-trips/immutable-releases
api -X PUT repos/acme/school-trips/actions/permissions/workflow -f default_workflow_permissions=read -F can_approve_pull_request_reviews=true" ;;
    esac
    [ "$(cat "$work/gh-calls")" = "$want" ] \
        || { echo "gh was not called as it should be:"; cat "$work/gh-calls"; exit 1; }
    pinned="$(sed -nE 's/^# School OS ([^:]+): .* Channel: (stable|fast)\./\1 (channel \2)/p' dev/host.lock)"
    case $answer in
        ok) grep -qxF 'Immutable releases are on for acme/school-trips.' "$work/init-out" \
                && grep -qxF 'GitHub Actions may open pull requests in acme/school-trips (the School OS workflow).' "$work/init-out" ;;
        refused) grep -qF 'Immutable releases are NOT on for acme/school-trips (gh: Must have admin rights to Repository. (HTTP 403))' "$work/init-out" \
                && grep -qF 'GitHub Actions may NOT open pull requests in acme/school-trips (gh: Must have admin rights' "$work/init-out" ;;
        none) grep -qF 'Immutable releases are NOT on for acme/school-trips (gh is not installed)' "$work/init-out" \
                && grep -qF 'GitHub Actions may NOT open pull requests in acme/school-trips (gh is not installed)' "$work/init-out" ;;
    esac && grep -qF "dev/host.lock pins School OS $pinned; the School OS workflow moves it" "$work/init-out" \
        && { [ $answer = ok ] || grep -qF 'gh api -X PUT repos/acme/school-trips/immutable-releases, or on GitHub: Settings' "$work/init-out"; } \
        || { echo "bin/init.php does not say what it did about immutable releases, the pin or Actions"; exit 1; }
    # the pin: the template's, as it is (no network at init: the School OS workflow moves it)
    cmp -s dev/host.lock "$copy/dev/host.lock" \
        || { echo "dev/host.lock is not the template's"; exit 1; }
    (cd "$copy" && ./ci.sh)
    # the new module on the pinned, released development image: it starts with the module attached and compatible
    if [ "${INIT_SELFTEST_IMAGE:-0}" = 1 ] && [ $mode = default ]; then
        (cd "$copy" && DEV_HOST_PROJECT=$project bin/dev up && DEV_HOST_PROJECT=$project bin/dev check) > "$work/dev-out" 2>&1 \
            || { cat "$work/dev-out"; echo "the new module does not start on the pinned development image"; exit 1; }
        grep -E '^(School OS|built for|school-os/|Attached module|school_trips:)' "$work/dev-out"
        grep -qxF 'Attached module: school_trips' "$work/dev-out" \
            || { cat "$work/dev-out"; echo "the new module is not attached"; exit 1; }
    fi
    find "$copy" -name '*.php' -not -path "$copy/vendor/*" | while read -r file; do php -l "$file" >/dev/null || exit 1; done
    php -r '
        $root = $argv[1];
        $skip = "~^(vendor|\.phpunit\.cache|\.dev|docs/guide)/|^(AGENTS\.md|\.github/workflows/release\.yml)$~";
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
# so is a licence that is not one SPDX identifier or proprietary
for license in 'GPL v3' 'MIT OR Apache-2.0' '(MIT)'; do
    if php "$copy/bin/init.php" --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' \
        --title 'Kirándulások' --license "$license" 2>/dev/null; then
        echo "the licence $license was accepted"; exit 1
    fi
done
grep -q '"name": "digiszter/module-template"' "$copy/composer.json" && [ -e "$copy/bin/init.php" ] && cmp -s LICENSE "$copy/LICENSE" \
    && cmp -s NOTICE "$copy/NOTICE" || { echo "a refused title or licence changed the copy"; exit 1; }
echo "bin/init.php: every mode passes"

# bin/host-pins.sh on a fake registry (PHP's built-in server; a registry on localhost is read over HTTP): an anonymous
# token, the tags two to a page, a manifest per tag whose digest is its bytes' (6.6.6: the registry names another one)
mkdir -p "$work/registry" "$work/pins/bin" "$work/pins/dev"
cp bin/host-pins.sh "$work/pins/bin/"
cat > "$work/registry/router.php" <<'PHP'
<?php
$url = parse_url($_SERVER['REQUEST_URI']);
parse_str($url['query'] ?? '', $query);
if ($url['path'] === '/token') {
    echo json_encode(['token' => preg_match('~^repository:(example|next)/school-os-dev:pull$~', $query['scope']) === 1 ? 'anonymous' : 'other']);
    return true;
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer anonymous') {
    header('WWW-Authenticate: Bearer realm="http://'.$_SERVER['HTTP_HOST'].'/token",service="fake",scope="repository:example/school-os-dev:pull"', true, 401);
    return true;
}
// two places of the image: example/ (its tags.json) and next/ (next.json), where it moves
$owner = preg_match('~^/v2/(example|next)/school-os-dev/~', $url['path'], $o) === 1 ? $o[1] : '';
$tags = json_decode((string) @file_get_contents(__DIR__.($owner === 'next' ? '/next.json' : '/tags.json')), true) ?: [];
if ($url['path'] === "/v2/$owner/school-os-dev/tags/list") {
    $from = isset($query['last']) ? array_search($query['last'], $tags, true) + 1 : 0;
    $page = array_slice($tags, $from, 2);
    if ($from + 2 < count($tags)) {
        header("Link: </v2/$owner/school-os-dev/tags/list?last=".end($page).'&n=2>; rel="next"');
    }
    echo json_encode(['name' => "$owner/school-os-dev", 'tags' => $page]);
    return true;
}
if (preg_match("~^/v2/$owner/school-os-dev/manifests/(.+)$~", $url['path'], $m) === 1 && in_array($m[1], $tags, true)) {
    $body = json_encode(['schemaVersion' => 2, 'release' => $m[1]]);
    header('Content-Type: application/vnd.oci.image.index.v1+json');
    header('Docker-Content-Digest: sha256:'.hash('sha256', $m[1] === '6.6.6' ? 'another' : $body));
    echo $body;
    return true;
}
http_response_code(404);
return true;
PHP
port=$((20000 + $$ % 20000))
address="127.0.0.1:$port"
"$php" -S "$address" "$work/registry/router.php" > "$work/registry/log" 2>&1 &
server=$!
image="localhost:$port/example/school-os-dev"
digest() { printf '{"schemaVersion":2,"release":"%s"}' "$1" | sha256sum | cut -c1-64; }
tags() { printf '%s\n' "$@" | jq -R . | jq -s . > "$work/registry/tags.json"; }
lock="$work/pins/dev/host.lock"
# pins: ARGS... -> its exit code; its output in $work/pins-out, its GITHUB_OUTPUT in $work/pins-github
pins() {
    : > "$work/pins-github"
    rc=0
    GITHUB_OUTPUT="$work/pins-github" bash "$work/pins/bin/host-pins.sh" "$@" > "$work/pins-out" 2>&1 || rc=$?
    return $rc
}
expect() {
    want_version=$1 want_channel=$2
    [ "$(cat "$lock")" = "# School OS $want_version: its development image, by digest. Channel: $want_channel.
# Written by bin/host-pins.sh (follow, pin), never by hand; bin/dev pin REF is a local override that follow replaces.
$image@sha256:$(digest "$want_version")" ] || { echo "dev/host.lock is not School OS $want_version ($want_channel):"; cat "$lock" "$work/pins-out"; exit 1; }
}
said() { grep -qF "$1" "$work/pins-out" || { echo "bin/host-pins.sh did not say: $1"; cat "$work/pins-out"; exit 1; }; }
moved() { grep -qxF "moved=$1" "$work/pins-github" || { echo "bin/host-pins.sh: not moved=$1"; cat "$work/pins-out" "$work/pins-github"; exit 1; }; }
die() { echo "bin/host-pins.sh: $1"; cat "$work/pins-out"; exit 1; }
for _ in $(seq 1 50); do curl -s -o /dev/null "http://$address/" && break; sleep 0.1; done

# the release order: X.Y.Z-fast.N before X.Y.Z, N and every part numerically; cosign's tags and others are no release
tags 0.9.0 1.0.0-fast.2 sha256-abc latest 1.1.0-fast.10 1.0.0 1.0.0-fast.1 1.1.0-fast.2 0.10.0
export SCHOOL_OS_DEV_IMAGE="$image"
pins follow || die 'the first pin failed'
unset SCHOOL_OS_DEV_IMAGE
expect 1.0.0 stable && moved yes
pins follow || die 'follow failed'
moved no && said 'pins School OS 1.0.0, the newest stable release: nothing to move' && expect 1.0.0 stable
pins follow --channel fast || die 'follow --channel fast failed'
moved yes && expect 1.1.0-fast.10 fast
pins follow || die 'follow on fast failed'
moved no && expect 1.1.0-fast.10 fast
# back to stable: nothing newer to move to, but the channel is kept
pins follow --channel stable || die 'follow --channel stable failed'
moved no && said 'newer than the newest stable release (1.0.0)' && expect 1.1.0-fast.10 stable
pins pin 0.10.0 || die 'pin 0.10.0 failed'
expect 0.10.0 stable
pins pin 0.9.0 --channel fast || die 'pin 0.9.0 failed'
expect 0.9.0 fast
pins pin 2.0.0 && die 'a version that is not released was pinned'
said 'has no release 2.0.0' && expect 0.9.0 fast
pins pin latest && die 'a tag that is no version was pinned'
expect 0.9.0 fast
# a digest that does not hold is never pinned
tags 0.9.0 6.6.6
pins follow --channel stable && die 'a digest that does not hold was pinned'
said "the registry's digest is not its manifest's" && expect 0.9.0 fast
# no stable release yet: the pin stays; the first stable one (a promotion of the same build) moves it
tags 0.1.0-fast.1
pins pin 0.1.0-fast.1 --channel stable || die 'pin 0.1.0-fast.1 failed'
expect 0.1.0-fast.1 stable
pins follow || die 'follow without a stable release failed'
moved no && said 'has no stable release yet: the pin stays at School OS 0.1.0-fast.1' && expect 0.1.0-fast.1 stable
tags 0.1.0-fast.1 0.1.0
pins follow || die 'follow to the first stable release failed'
moved yes && said 'School OS 0.1.0-fast.1 -> 0.1.0' && expect 0.1.0 stable
# a pin without a version (bin/dev pin REF) is put back on the channel's newest release
printf '# The pinned School OS development image (bin/dev pin <ref>).\n%s@sha256:%s\n' "$image" "$(digest 0.1.0-fast.1)" > "$lock"
pins follow || die 'follow from a pin without a version failed'
moved yes && expect 0.1.0 stable
# the image moved (SCHOOL_OS_DEV_IMAGE): the pin always moves there, also when the new place has no stable release yet
next="localhost:$port/next/school-os-dev"
printf '["0.1.0-fast.1"]' > "$work/registry/next.json"
pins pin 0.1.0-fast.1 --channel stable || die 'pin 0.1.0-fast.1 again failed'
export SCHOOL_OS_DEV_IMAGE="$next"
pins follow || die 'follow to the new place failed'
unset SCHOOL_OS_DEV_IMAGE
moved yes && [ "$(tail -1 "$lock")" = "$next@sha256:$(digest 0.1.0-fast.1)" ] && grep -qxF '# School OS 0.1.0-fast.1: its development image, by digest. Channel: stable.' "$lock" \
    || die 'the pin did not move to the new place (no stable release there)'
pins follow || die 'follow at the new place failed'
moved no && [ "$(tail -1 "$lock")" = "$next@sha256:$(digest 0.1.0-fast.1)" ] || die 'the pin left the new place'
# moved where the channel has a newer release: that one; back where the pinned version is newer: the pinned one
printf '["0.1.0-fast.1", "0.1.0", "0.2.0-fast.1"]' > "$work/registry/next.json"
pins pin 0.1.0-fast.1 --channel stable || die 'pin 0.1.0-fast.1 at the new place failed'
export SCHOOL_OS_DEV_IMAGE="$image"
pins follow || die 'follow back to the first place failed'
unset SCHOOL_OS_DEV_IMAGE
moved yes && expect 0.1.0 stable
export SCHOOL_OS_DEV_IMAGE="$next"
pins follow --channel fast || die 'follow --channel fast to the new place failed'
moved yes && [ "$(tail -1 "$lock")" = "$next@sha256:$(digest 0.2.0-fast.1)" ] || die 'the pin is not the new place'\''s newest fast release'
export SCHOOL_OS_DEV_IMAGE="$image"
pins follow || die 'follow back with a newer pinned version failed'
unset SCHOOL_OS_DEV_IMAGE
moved yes && said 'School OS 0.2.0-fast.1 -> 0.1.0' && expect 0.1.0 fast
# no registry: a failure, the pin unchanged
export SCHOOL_OS_DEV_IMAGE=localhost:1/example/school-os-dev
pins follow && die 'follow without a registry passed'
unset SCHOOL_OS_DEV_IMAGE
expect 0.1.0 fast
pins bogus && die 'a bad command passed'
[ $rc = 2 ] || die "a bad command's exit code is $rc, not 2"
echo "bin/host-pins.sh: the releases, the channels and the digests hold"
