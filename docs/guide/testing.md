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
- **The migrations** are SQL for the host's MySQL: the development host runs them (`bin/dev migrate`, [dev-host.md](dev-host.md)); keep the SQL of
  the tests' SQLite tables in step with them.
- **An adapter**: [adapters.md](adapters.md), „Testing an adapter”.
- **A handler of a function**: `InboundConformance::problems($handler, $valid, $invalid, $committed)`.
- **The repository**: `tests/RepositoryContentTest.php` keeps out planning ids, real addresses and private hosts;
  `tests/GuideVersionTest.php` keeps the guides' SDK line equal to the installed API and test kit.

## The host trial

Apart from `./ci.sh`, the workflow `host-trial.yml` attaches the module to a real School OS host on every pull request
and push that changes something it checks (not the documentation or the other workflows), switches it on and runs its
host tests (`tests/host/*Test.php`, when it has some). Its result is the check run „Host trial result”: passed, failed,
skipped (the same content passed before on the same host: that run is named) or not available (no host: the reason and
its fix are named). It is no gate of a merge or a release.

The host is one of two pins, both written by `bin/host-pins.sh`, never by hand:

| Pin | The host | Read with |
|---|---|---|
| `dev/host.lock` | the dev host image of a dev host release, by digest ([dev-host.md](dev-host.md)) | the run's token, when the repository may pull the dev-host package (its package settings, „Manage Actions access”) |
| `.github/host-artifact` | a host artifact of the School OS host repository (`<sha256>  school-os-host-<commit>.tar.gz`), kept there for 90 days: downloaded and checked against the pin (`bin/fetch-host.sh`), installed with Composer (`bin/host-trial.sh`) | the read-only GitHub App: variable `SOS_READ_APP_ID`, secret `SOS_READ_APP_PRIVATE_KEY` |

The image comes first; when the run cannot pull it, the host artifact. `bin/init.php` writes both pins for a new module
(the newest dev host release, and the newest host artifact a full CI run of School OS tested) and names what the
repository still needs (the App's credentials, Actions' right to open pull requests). A module with a built-in copy in
the host takes it out first with its own `bin/host-prepare.sh`.

**The pins follow the dev host's releases**, nothing else: the workflow `dev-host.yml` (weekdays, or by hand) looks for a
dev host release newer than the one `dev/host.lock` names. With one, `bin/host-pins.sh follow` moves `dev/host.lock` to
its `host.lock` and `.github/host-artifact` to the host artifact that release is built from (never a newer one), in one
pull request on the branch `dev-host/<version>`; the host trial runs on it, and the pull request is merged when the trial
passed. Failed, skipped or not available, it stays open for a person (an older one is closed when a newer release
comes). A new School OS commit or host artifact alone opens nothing: the module follows released versions. The
workflow needs the App installed on the dev host's repository (`Contents: Read-only`) and, in the repository's Actions
settings, „Allow GitHub Actions to create and approve pull requests”; the pull request of the run's token starts no
workflow of its own, so the host trial is called from `dev-host.yml` itself, and `ci.yml` (which does not read the pins)
does not run on it.

Locally: `bin/host-pins.sh follow` (or `init`) with a `gh` login that may read the dev host's repository writes the same
pins; `bin/dev up` and `bin/dev check` try the module on the image.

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
  route, 422 `InvalidInput`), `bin/dev contracts` for a collision ([dev-host.md](dev-host.md)).
- **An adapter in the host**: `Adapters::status()` says why it is unavailable (`unbound`, `disabled`,
  `unknown_provider`, `incompatible`, `missing_capability`, `held`, `foreign`); the host's integration log has the
  outcomes by count. A `permanent` outcome for an address means it is not in the binding's endpoints.
