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
