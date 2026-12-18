# Versions and releases

> SDK: module-api 2.2, module-testkit 2.2

A release is made by the repository's own workflow (`.github/workflows/release.yml`), from what is merged: nobody
writes a version, a changelog entry, a tag or a hash. What a person decides is in the commits: the change itself, and
its Conventional Commits type, which the review checks like the rest of the change.

## What needs a release

The package is what `git archive` puts in by `.gitattributes`: what an installation runs. A change of it is released,
a change of anything else is not. The workflow compares the package's content at main's newest commit with the last
published release's (every file's content; `composer.json` without what Composer ignores in an installed package; the
build's own inputs, `.gitattributes` and `bin/release.php`), not file names, versions or changelog lines.

| Released | Not released |
|---|---|
| the code (`src/`, its views), the migrations (`database/`), the static files (`public/`), the help chapters (`docs/help/`), `LICENSE`, `LICENSE-APACHE`, `NOTICE` | the tests, the guide (`docs/guide/`), `README.md`, `AGENTS.md`, `CHANGELOG.md` |
| `composer.json`: the name, the type, `require` (the API's range, PHP), `autoload`, `extra` (the module), the description | `composer.lock` (Renovate's updates too), `require-dev`, `autoload-dev`, `config`, `repositories`, the scripts |
| how it is built: `.gitattributes` (what goes in, and how), `bin/release.php` (the build) | CI (`.github/`), `ci.sh`, the rest of `bin/`, `dev/`, the PHPStan and PHPUnit configuration, `renovate.json` |

The lock is CI's: it says which API the tests ran on, an installation resolves its own. A new API or test kit release
is a CI run here, never a release: the module asks for the API by range (`^2.2`), and only a change of that range is a
release.

## The version

Semantic Versioning on what an installation sees. Each commit since the last release that changes the package counts
by its subject. A merge counts too, by its own subject when it has a type, or by the pull request's title under
GitHub's "Merge pull request #N from …"; any other merge only by its commits (a squash merge's subject is the pull
request's title):

| Change | Commit | Level |
|---|---|---|
| a fix, a text, a style, an internal refactor | `fix: …`, `refactor: …`, `chore: …`, any other type | fix |
| a new screen, setting with a default, route, job, adapter or capability; an additive migration | `feat: …` | feature |
| a removed or renamed screen, right, route, setting or table; a required new setting; a destructive migration; a raised API major or PHP floor | `feat!: …`, `fix!: …` (any type with `!`) | breaking |

The content raises it by itself: a new migration marked `-- destructive: …` breaks, a changed `require` is at least a
feature. A subject without a type counts as a fix, with a warning in the run. The largest level moves the version:

| Last release | fix | feature | breaking |
|---|---|---|---|
| 1.0.0 and above, `X.Y.Z` | `X.Y.(Z+1)` | `X.(Y+1).0` | `(X+1).0.0` |
| 0.x, `0.Y.Z` | `0.Y.(Z+1)` | `0.Y.(Z+1)` | `0.(Y+1).0` |
| none yet | 0.1.0 | 0.1.0 | 0.1.0 |

On 0.x only a breaking change moves the minor, as Composer's `^0.Y` stops there: an installation's `^0.1` takes every
fix and feature, never a break. 1.0.0 is chosen by hand: run the workflow (Actions → release → Run workflow) with
`raise: major`; `raise: minor` makes the next 0.Y on purpose. Both release an unchanged package too.

What the merge will release, before it (`gh` reads the releases):

```sh
php bin/release.php plan --releases <(gh release list --json tagName,isDraft,isPrerelease)
```

`bin/release.php` is the template's: its tests (`vendor/bin/phpunit --testsuite release`) and its analysis
(`vendor/bin/phpstan analyse -c bin/phpstan-release.neon`) run in the template's own check, not in a module's CI.

## Releasing

A merge to `main`. When CI passes on it, the workflow:

1. takes main's newest commit whose CI passed (whatever order the runs end in), and that commit's own
   `bin/release.php` plans and builds it, not a newer one of main's;
2. compares its package with the last published release's (`bin/release.php plan`): the same, nothing to release
   (a green run that says so); different, the version as above and the notes: the subjects of the commits that changed
   the package, the new migrations (a pull request's title that is the subject of its own commit is one line);
3. builds the zip (`<name>-X.Y.Z.zip`: the package, the version written into its `composer.json` only) and
   `SHA256SUMS`, the same bytes for the same commit (`bin/release.php build`);
4. installs it into an empty Composer project twice: from the zip, and from the tag of a git repository, as an
   installation takes it;
5. makes a draft release with both files, reads them back, and only then publishes it: that makes the tag `X.Y.Z`
   (without a `v`) on the commit;
6. verifies the published release: its tag on the commit, its files against `SHA256SUMS` and GitHub's digests. A run
   with nothing to release verifies the last published release the same way, on its own commit.

The version is only the tag's: `X.Y.Z`, without a `v`. A repository's earlier releases may be tagged `vX.Y.Z`; they
keep their tags and count the same (the last release, a version never made again), and Composer reads both forms.
`composer.json` carries none (the run fails if it does: Composer skips a tag whose `composer.json` names another
version); an installation's Composer reads it from the tag, the zip has it written in.
The changelog is the releases' notes, one release per version. `CHANGELOG.md` says so, and its one heading,
`0.0.0 (the working copy)`, is the development host's version of the working copy (`bin/dev` reads it there); never
edit it into a version.

A joint release of several changes is one pull request with them, or their merges in a row: each run releases what has
gathered on main since the last release, so nothing waits unseen.

**After every change of `composer.json`**, run `composer update --lock` and commit the new `composer.lock` with it: the
lock carries a hash of what decides the dependencies (the name, the requirements, the repositories, `extra`…), and
`./ci.sh` stops at its first step, `composer validate`, while it is out of date. It changes no installed version.

## When a run fails or stops

A red release run is a change that is not released: it says why. Every stop is completed by running it again (Re-run
jobs), by the next merge's run, or by a run started by hand (Run workflow), which also covers a merge whose CI never
started (it runs `./ci.sh` itself then):

- stopped before publishing: nothing is public; a draft it left is made again;
- stopped after publishing: the release is verified again, by the rerun or by any later run (every run verifies the
  last published release);
- a run of an older commit, late or repeated: that commit is in a release already, nothing to do.

One run releases at a time; GitHub keeps one waiting run beside it and cancels an older waiting one (three quick
merges: the middle run shows cancelled). Nothing is lost: the run that goes releases main's newest commit whose CI
passed. On a public repository GitHub switches the weekly run off after 60 days without activity; the next commit or a
run by hand switches it on again.

A published version is never made again or replaced, in either tag form. A tag `X.Y.Z` or `vX.Y.Z` on another commit
without a release (made by hand) is passed: the run takes the next patch and warns. A repository made from the template
releases nothing until `bin/init.php` has given it its own package name: its runs until then are green with a notice
(„the package still has the template's name”). Nothing is skipped by that: the first release after `bin/init.php` is
0.1.0 with everything.

## Protecting the releases

Once per repository, by an owner (Settings):

- **Immutable releases** (General → Releases → „Enable release immutability”, or `gh api -X PUT
  repos/OWNER/REPO/immutable-releases`): a published release's tag and files can no longer be changed or deleted.
  `bin/init.php` switches them on when its `gh` login may (an owner or admin), and prints these steps when it cannot.
  The workflow warns on every release while it is off.
- **A tag ruleset** for `refs/tags/[0-9]*` (and `refs/tags/v*` where earlier releases are tagged so): restrict updates
  and deletions, no bypass (the workflow only creates tags, by publishing a release).
- **A branch ruleset** for `main`: pull requests only, the `check` job required (source: GitHub Actions). The pull
  request that follows School OS's releases passes it too (below).

On a private repository of a free organisation plan rulesets are not available, immutable releases are: they lock a
released version's tag too (a push that deletes or moves it is refused), not a tag without a release. The workflow
never moves, deletes or reuses a tag either way.

An installation takes a release by its tag (`composer require <package>:^1.2` with the repository as a `vcs` source)
or as the zip checked against `SHA256SUMS`; Composer verifies the module's API constraint against the host's API before
anything is installed.

## Following School OS's releases

The workflow `school-os.yml` (every Monday, or by hand) moves `dev/host.lock` to a newer School OS release
([testing.md](testing.md)) through a pull request, with the run's own token: no App, no secret. The ruleset above
holds for it as for any other:

1. it opens the pull request on the branch `school-os/<version>`. The CI, host trial and other runs GitHub lists on it
   as waiting for approval are not needed (GitHub holds back what a pull request of the run's token starts);
2. it starts `ci.yml` on that branch itself, and the host trial. When CI passed on the pull request's head commit, it
   writes the required `check` on that commit as a commit status that links the CI run: GitHub does not count the job
   of a run started this way as a required check;
3. it merges the pull request when both passed. When CI or the trial failed, or the trial was skipped or not available,
   the pull request stays open for a person, and without a passed CI the ruleset keeps it closed to a merge. A
   person's own commit on it starts CI as usual; without one, „Approve workflows to run” does.

It needs, once per repository (Settings → Actions → General), „Allow GitHub Actions to create and approve pull
requests”: `bin/init.php` switches it on when its `gh` login may, and prints the step when it cannot. `ci.yml` keeps its
`workflow_dispatch` trigger. The merge changes nothing in the package, so it releases nothing.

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
4. The module's own version follows: a raised API minimum is a feature (installations on an older host cannot take
   it); a new API major breaks, so its commit has a `!`.
5. The README's compatibility table gets the new line.

Renovate (`renovate.json`) keeps the CI actions and the Composer development tools current and merges the non-major
ones itself once CI passes; it never raises the API, the test kit or PHP: those are a person's change, as above.
