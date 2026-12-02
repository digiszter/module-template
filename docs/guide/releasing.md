# Versions and releases

> SDK: module-api 2.2, module-testkit 2.2

## The module's version

A module follows Semantic Versioning on what an installation sees:

| Change | Version |
|---|---|
| a fix, a text, a style, an internal refactor | patch |
| a new screen, setting with a default, route, job, adapter or capability; an additive migration | minor |
| a removed or renamed screen, right, route, setting or table; a required new setting; a destructive migration; a raised API major or PHP floor | major |

The version is `composer.json`'s `version`, and its entry in `CHANGELOG.md`:

```markdown
## 1.2.0 (2026-12-02)

- New: a parent can acknowledge a note on the parent portal.
- Migration: 202612020900_acknowledgements (additive).
```

`## X.Y.Z (unreleased)` while it is being built; the date when it is released. Write what an installation's operator
needs: the new behaviour, the migrations (and what a destructive one loses), new settings and their defaults.

## Releasing

A release is a merged pull request, nothing more:

1. In the pull request: raise `version`, date its `CHANGELOG.md` entry, and refresh the lock's content hash
   (`composer update --lock`).
2. CI is green (`.github/workflows/ci.yml`, `./ci.sh`), the review is done, merge.
3. The push to `main` runs `.github/workflows/release.yml`: when that version has no GitHub Release yet, it runs
   `./ci.sh` again, builds the zip with `git archive` (without what `.gitattributes` marks `export-ignore`) and its
   `SHA256SUMS`, installs the zip into an empty Composer project as a consumer would, tags the commit `vX.Y.Z` and
   publishes the release with the zip and `SHA256SUMS` and the changelog entry as notes.

**After every change of `composer.json`**, not only a version bump, run `composer update --lock` and commit the new
`composer.lock` with it: the lock carries a hash of what decides the dependencies (the name, the version, the
requirements, the repositories, `extra`…), and `./ci.sh` stops at its first step, `composer validate`, while it is out
of date. It changes no installed version, and it changes nothing when the hash is still right.

A version is released once and never replaced: an `(unreleased)` entry or an existing release does nothing; a tag of
the version on another commit fails the run; a run that failed after tagging completes on a rerun. Protect the
repository so: `main` only through pull requests with the `check` job required, `v*` tags neither moved nor deleted.

An installation uses the release through the tag (`composer require <package>:^1.2` with the repository as a `vcs`
source); Composer verifies the module's API constraint against the host's API before anything is installed.

## The API and the test kit

`school-os/module-api` and `school-os/module-testkit` are released from their own repositories
(`github.com/digiszter/module-api`, `github.com/digiszter/module-testkit`: tags, releases, changelogs). The API's
SemVer: a minor adds (a port, a registration, an optional parameter) and every module built on an older minor of the
same major works unchanged; a major may break, and a host supports one major at a time.

Raising the SDK is a change of its own:

1. `composer.json`: `"school-os/module-api": "^2.3"` (and the test kit to the same minor); `composer update
   school-os/module-api school-os/module-testkit`.
2. Read the API's changelog; use what you need.
3. The guides' SDK line (`> SDK: module-api 2.3, module-testkit 2.3`) follows the lock (`tests/GuideVersionTest.php`
   fails until it does); check what the new minor changed in them.
4. The module's own version: raising the API's minimum is a minor of the module (installations on an older host cannot
   take it), a new API major is a major.
5. The README's compatibility table gets the new line.

Renovate (`renovate.json`) keeps the CI actions and the Composer development tools current and merges the non-major
ones itself once CI passes; it never raises the API, the test kit or PHP: those are a person's change, as above.
