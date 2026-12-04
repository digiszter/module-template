#!/usr/bin/env bash
# The two pins of the module's School OS host, written from what is released, never by hand:
#   dev/host.lock          the dev host image by digest: a dev host release's host.lock, unchanged
#   .github/host-artifact  the host artifact of the host trial (.github/workflows/host-trial.yml) when the dev host image
#                          cannot be pulled: `<sha256>  school-os-host-<commit>.tar.gz`
#
#   bin/host-pins.sh init     both for a new module (bin/init.php): dev/host.lock from the newest dev host release, and
#                             the newest host artifact a full CI run of School OS tested (its record
#                             school-os-host-tested-<commit>, with its archive's sha256), still kept in the host repository
#   bin/host-pins.sh follow   both from the newest dev host release, when it is newer than the one dev/host.lock names:
#                             its host.lock and the host artifact it is built from (its own .github/host-artifact), never a
#                             newer one: a new School OS commit or artifact alone moves nothing (.github/workflows/dev-host.yml)
#
# The host repository: SCHOOL_OS_HOST_REPOSITORY (owner/name), else the one the dev host release's pin names.
# Environment: GH_TOKEN for gh, a token that may read the dev host's repository (contents) and, for init, the host
# repository's Actions artifacts; GITHUB_OUTPUT (follow: tag=, moved=yes|no). Needs gh, jq, unzip, base64.
# Exit code: 0 done (also: nothing to move), 1 a failure, 2 usage.
set -euo pipefail
DEV_HOST="${DEV_HOST_REPOSITORY:-digiszter/dev-host}"
root="$(cd "$(dirname "$0")/.." && pwd -P)"
lock_file="$root/dev/host.lock" pin_file="$root/.github/host-artifact"
work="$(mktemp -d "${TMPDIR:-/tmp}/host-pins.XXXXXX")"
trap 'rm -rf "$work"' EXIT
fail() { echo "bin/host-pins.sh: $*" >&2; exit 1; }
out() { [ -z "${GITHUB_OUTPUT:-}" ] || printf '%s=%s\n' "$1" "$2" >> "$GITHUB_OUTPUT"; }
LOCK_RE='^[a-z0-9.:-]+(/[a-z0-9._-]+)+@sha256:[0-9a-f]{64}$'
PIN_RE='^[0-9a-f]{64}  school-os-host-([0-9a-f]{40})\.tar\.gz$'

# the newest dev host release's tag
latest_tag() {
    local tag
    tag="$(gh api "repos/$DEV_HOST/releases/latest" --jq .tag_name)" || fail "no release of $DEV_HOST can be read"
    [[ "$tag" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "$DEV_HOST: the newest release's tag is no version ($tag)"
    echo "$tag"
}
# a release's host.lock, checked: its image line by digest, its version in the comment
release_lock() {
    gh release download "$1" -R "$DEV_HOST" -p host.lock -O "$work/host.lock" --clobber || fail "$DEV_HOST $1: no host.lock"
    [ "$(grep -vcE '^\s*(#|$)' "$work/host.lock")" = 1 ] && grep -vE '^\s*(#|$)' "$work/host.lock" | grep -qE "$LOCK_RE" \
        || fail "$DEV_HOST $1: its host.lock is not one image by digest"
    grep -qF "(dev host $1)" "$work/host.lock" || fail "$DEV_HOST $1: its host.lock does not name the version"
}
# the dev host release's own pin of its host artifact (its repository's .github/host-artifact at the tag)
release_pin() {
    gh api "repos/$DEV_HOST/contents/.github/host-artifact?ref=$1" --jq .content | base64 -d > "$work/release-pin" \
        || fail "$DEV_HOST $1: no .github/host-artifact"
    grep -vE '^\s*(#|$)' "$work/release-pin" | grep -qE "$PIN_RE" || fail "$DEV_HOST $1: its .github/host-artifact holds no pin"
}
# the module's pin file: what it is, where it comes from, the line
write_pin() {
    local line="$1" note="$2" commit
    [[ "$line" =~ $PIN_RE ]] || fail "not a pin: $line"
    commit="${BASH_REMATCH[1]}"
    mkdir -p "$root/.github"
    cat > "$pin_file" <<EOF
# The School OS host of the host trial (.github/workflows/host-trial.yml) when the dev host image of dev/host.lock cannot
# be pulled: a host artifact of the host repository, kept there for 90 days. Written by bin/host-pins.sh (at bin/init.php
# the newest tested host, then the host of each new dev host release, with dev/host.lock): never edited by hand.
# host: ${commit:0:12} ($note)
$line
EOF
}

case "${1:-}" in
    init)
        tag="$(latest_tag)"
        release_lock "$tag"
        host="${SCHOOL_OS_HOST_REPOSITORY:-}"
        if [ -z "$host" ]; then
            release_pin "$tag"
            host="$(sed -nE 's~^# source: \S+/([A-Za-z0-9-]+/[A-Za-z0-9._-]+)$~\1~p' "$work/release-pin" | head -1)"
            [ -n "$host" ] || fail "$DEV_HOST $tag: its pin names no host repository (SCHOOL_OS_HOST_REPOSITORY: owner/name)"
        fi
        # the host repository's artifacts, newest first: the newest tested record whose host artifact is still kept
        : > "$work/artifacts"
        for page in 1 2 3 4 5; do
            gh api "repos/$host/actions/artifacts?per_page=100&page=$page" > "$work/page" \
                || fail "the Actions artifacts of the host repository cannot be read"
            jq -c '.artifacts[] | select(.expired | not)' "$work/page" >> "$work/artifacts"
            [ "$(jq '.artifacts | length' "$work/page")" = 100 ] || break
        done
        line='' tested=''
        while read -r id name; do
            commit="${name#school-os-host-tested-}"
            grep -q "\"name\":\"school-os-host-$commit\"" "$work/artifacts" || continue
            rm -rf "$work/tested" && mkdir "$work/tested"
            gh api "repos/$host/actions/artifacts/$id/zip" > "$work/tested.zip" && unzip -q -o "$work/tested.zip" -d "$work/tested" \
                || fail "$name cannot be downloaded"
            jq -e --arg c "$commit" '.commit == $c and .archive.file == "school-os-host-\($c).tar.gz"
                and (.archive.sha256 | test("^[0-9a-f]{64}$"))' "$work/tested/tested.json" > /dev/null || fail "$name: tested.json does not hold"
            line="$(jq -r '"\(.archive.sha256)  \(.archive.file)"' "$work/tested/tested.json")"
            tested="$(jq -r '.tested_by // "" | sub(".*/runs/"; "run ")' "$work/tested/tested.json")"
            break
        done < <(jq -r 'select(.name | test("^school-os-host-tested-[0-9a-f]{40}$")) | "\(.id) \(.name)"' "$work/artifacts")
        [ -n "$line" ] || fail "no tested host artifact is kept in the host repository (a host artifact is kept for 90 days)"
        mkdir -p "$root/dev"
        cp "$work/host.lock" "$lock_file"
        write_pin "$line" "the newest tested host at bin/init.php${tested:+; tested: $tested}"
        commit="${line##*school-os-host-}"
        echo "dev/host.lock: the dev host $tag. .github/host-artifact: the tested host ${commit%.tar.gz}"
        ;;
    follow)
        tag="$(latest_tag)"
        out tag "$tag"
        current="$(sed -nE 's/.*\(dev host ([0-9]+\.[0-9]+\.[0-9]+)\).*/\1/p' "$lock_file" 2> /dev/null | head -1 || :)"
        if [ -n "$current" ] && [ "$(printf '%s\n%s\n' "$current" "$tag" | sort -V | tail -1)" = "$current" ]; then
            echo "dev/host.lock names the dev host $current; the newest release is $tag: nothing to move"
            out moved no
            exit 0
        fi
        release_lock "$tag"
        release_pin "$tag"
        tested="$(sed -nE 's/^# tested: (no)\b.*/\1/p; s/^# tested: .*\/runs\/([0-9]+).*/run \1/p' "$work/release-pin" | head -1)"
        cp "$work/host.lock" "$lock_file"
        write_pin "$(grep -E "$PIN_RE" "$work/release-pin")" "the host of the dev host $tag; tested: ${tested:-no}"
        echo "dev/host.lock and .github/host-artifact: the dev host ${current:-(none)} -> $tag"
        out moved yes
        ;;
    *) sed -n '7,13p' "$0" | sed 's/^# \{0,1\}//' >&2; exit 2 ;;
esac
