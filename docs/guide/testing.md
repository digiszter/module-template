# Testing and debugging

> SDK: module-api 2.2, module-testkit 2.2

A module is tested without a host: the test kit (`school-os/module-testkit`, a dev dependency) gives a fake for every
port, the host's registration rules, the conformance checks of the shared functions and the boundary check. `./ci.sh`
runs everything the CI runs:

```sh
composer validate --no-check-publish
composer install
vendor/bin/phpunit                     # the tests
vendor/bin/phpstan analyse -c phpstan.neon.dist   # level max, src/ and tests/
vendor/bin/module-boundary             # only the API, Psr\, PHP and the module's own classes and tables
# and php -l on dev/*.php (the development host's files use the host's classes, PHPStan does not read them)
```

## The test kit

| Class | For |
|---|---|
| `RecordingRegistrar::of($module)` | the registrations as lists (`mainModules`, `routes`, `jobs`, `settings`, `integrationAdapters`…), with the value objects' own checks; `ownRightProblems($name)` the rights contract's breaches |
| `PdoDatabase::sqlite()` | the `Database` port on an in-memory SQLite: create the tables the test needs |
| `FakeActor(id, name, rights)`, `FakeActor::nobody()` | the logged-in user, with the rights the case needs |
| `FakePermissions` | the effective rights of other accounts |
| `FakeSettings::of($module, values)` | the module's settings: the values you give, the registered default for the others; a value is not checked against its setting's type, limits or pattern (only the accessor's PHP type: `string()` of an integer throws), so test a pattern on the registration (below) |
| `FakeEditableSettings::of()`, `FakeTimedSwitches::of()` | the staff-edited settings and switches |
| `RenderedPage`, `TestView`, `TestResponses` | `Page`, `View` and `Responses` that render the module's real templates: assert on the HTML, the status and the `HX-Trigger` header |
| `FrozenClock` | the clock (`moveTo()`) |
| `RecordingNotifier`, `RecordingStudentNotifier`, `RecordingDirectMailer` | what would be sent |
| `FakeStaffDirectory`, `FakeStudentDirectory`, `FakeTeacherDirectory`, `FakeParentDirectory`, `FakeNameMatcher` | the institution's people |
| `FakeRooms`, `FakeRoomBookings`, `FakeItemBookings`, `FakeSchoolCalendar`, `FakeSeats`, `FakeInstitution` | the shared registries |
| `FakeUploads`, `TempFileStore`, `FakePdf`, `FakeFlash` | files, documents, messages |
| `FakeAdapters`, `FakeOutboundHttp` | the integration contract: binding with the host's rules, outgoing calls with an allowlist |
| `FakeWebsiteFeed`, `FakeCalendarProvider`, `FakeDirectoryProvider`, `FakeSchoolNetwork`, `FakeLiveSlides` | the core functions' fake providers, for a module consuming them |
| `InboundConformance`, `WebsiteFeedConformance`, `CalendarConformance`, `DirectoryConformance` | the shared rules of a handler or a provider: an empty list is a pass |
| `BoundaryCheck` | what `module-boundary` runs, for a test of your own |

## What to test

- **The registrations** (`tests/NotesModuleTest.php`): the manifest, the main module and screens, every route with the
  rights it needs, the jobs, the settings, the adapters. A changed route or right shows up here first.
- **The handlers**: build them with the fakes, call `handle()` with a `ServerRequest` (`guzzlehttp/psr7`,
  which the test kit brings), assert the status, the HTML and the toast. Every role: a writer, a reader, one without the right.
  Wrong input: the `InvalidInput` and its message in the users' words.
- **The services** on `PdoDatabase::sqlite()`: the rules, the edges (empty, the limit, a duplicate).
- **A setting's pattern or limits**: the host checks the installation's value against them at its start, the test kit's
  `FakeSettings` does not. Test the registered `Setting` itself: `RecordingRegistrar::of($module)->settings['posters_url']`
  gives its `pattern` (with delimiters, for `preg_match()`), `min`, `max` and `choices`; assert that a good value
  matches and a wrong one does not (`tests/WebsitePostersTest.php`, `testItsSettingTakesOnlyAnHttpsAddressOrNothing`).
- **The migrations** are SQL for the host's MySQL: the development image runs them (`bin/dev migrate`, [dev-image.md](dev-image.md)); keep the SQL of
  the tests' SQLite tables in step with them.
- **An adapter**: [adapters.md](adapters.md), „Testing an adapter”.
- **A handler of a function**: `InboundConformance::problems($handler, $valid, $invalid, $committed)`.
- **The repository**: `tests/RepositoryContentTest.php` keeps out planning ids, real addresses and private hosts;
  `tests/GuideVersionTest.php` keeps the guides' SDK line equal to the installed API and test kit.

## The host trial

Apart from `./ci.sh`, the workflow `host-trial.yml` attaches the module to a real School OS on every pull request
that changes something it checks (not the documentation or the other workflows), switches it on and runs its host
tests (`tests/host/*Test.php`, when it has some): `bin/dev up`, `bin/dev check` and `bin/dev test-host`, on the release
`dev/host.lock` pins, as locally ([dev-image.md](dev-image.md)). Its result is the check run „Host trial result”:
passed, failed, skipped (the same content passed before on the same pinned release: that run is named) or not available
(no host to run on: the reason and its fix are named). Not available is also the answer when the pinned release's
module API is not the one `composer.json` requires: no compatible School OS release yet, never a false pass or a red
trial. It is no gate of a merge or a release. The image is public and pulled anonymously: the trial needs no login, no
secret and no access to School OS's source. A module with a built-in copy in the host takes it out first with its own
`bin/host-prepare.sh`.

**The pin follows School OS's releases**, nothing else: the workflow `school-os.yml` (every Monday, or by hand) runs
`bin/host-pins.sh follow`. When the registry has a release of the lock's channel newer than the pinned one, it moves
`dev/host.lock` to that release's development image in one pull request on the branch `school-os/<version>`; the host
trial runs on it, and the pull request is merged when the trial passed. Failed, skipped or not available, it stays open
for a person (an older one is closed when a newer release comes). A new School OS commit alone opens nothing. The
workflow needs, in the repository's Actions settings, „Allow GitHub Actions to create and approve pull requests”
(`bin/init.php` switches it on with an owner's `gh` login, or names the step); the pull request of the run's token starts
no workflow of its own, so the host trial is called from `school-os.yml` itself, and `ci.yml` (which does not read the
pin) does not run on it.

## What CI costs

GitHub bills a private repository every job by the started minute, so a job of ten seconds costs as much as one of
sixty. The workflows have few jobs for that reason:

| When | What runs |
|---|---|
| a pull request | `check` (`./ci.sh`), and the host trial in one job |
| a pull request of the documentation only (`README.md`, `AGENTS.md`, `docs/`) | `check` |
| a merge | `check`, then the release; the host trial does not run again |
| every Monday | the release's fallback run and the pin's follower, one short job each when there is nothing to do |

`check` is the required check: it has no path filter, because a pull request that it does not run on waits for it
forever. A new check is a step of it (in `ci.sh`), not a job of its own. A newer push to a pull request stops the runs of
the older one.

## Debugging

- **A registration fails** with `InvalidRegistration`: the message names the field and its rule; the unit test with
  `RecordingRegistrar::of()` shows it without a host.
- **A constructor the host cannot build**: only the API's ports, the PSR interfaces listed in [api.md](api.md) and the
  module's own classes. The host's module check names the class and the parameter.
- **PHPStan** at level max: add the `@var` header of every view (the views are not analysed, their callers are) and
  `@return` shapes of the service methods; never lower the level or add a baseline.
- **The boundary**: the report names the file, the line and the name; replace a host class with the API's port, an own
  HTTP call with `OutboundHttp`, a foreign table with a registration.
- **In the host**: the module's log channel (its `LoggerInterface`, `bin/dev logs`), the host's startup message for a
  module that does not start, the HTTP status of a route (401 not logged in, 403 no right, 404 module off or unknown
  route, 422 `InvalidInput`), `bin/dev contracts` for a collision ([dev-image.md](dev-image.md)).
- **An adapter in the host**: `Adapters::status()` says why it is unavailable (`unbound`, `disabled`,
  `unknown_provider`, `incompatible`, `missing_capability`, `held`, `foreign`); the host's integration log has the
  outcomes by count. A `permanent` outcome for an address means it is not in the binding's endpoints.
