# The API: registrations, ports and services

> SDK: module-api 2.2, module-testkit 2.2

The API's whole public surface is in its package (`vendor/school-os/module-api/src/`, every class documented in its
header, `api.txt` the list). This chapter is the map.

## Registrations

What a module brings, it registers in `register(Registrar $registrar)`:

| Registration | What the host makes of it |
|---|---|
| `mainModule(new MainModule(name, icon, [Screen…], rights))` | a main module in the staff menu with its screens; a screen's read right is `<key>_o`, its write right `<key>_i`; `rights` are the action rights (key → label) |
| `new Screen(title, key, icon, role)` | a screen; with `role` only in the menu of those the role rule holds for |
| `route(Route::get/post/put/delete(path, Handler::class)->screen(key)->requires(right…)->action(name))` | a route; the handler is a PSR-15 `RequestHandlerInterface`; the host checks the login, the screen's `_o` right and the `requires()` rights before it runs; `action()` names the route for a handler serving several |
| `role(new Role(key, RoleRule::class, teachersOnly: bool))` | a role („the note keepers”): `RoleRule::holds(Actor)` decides; the role's screens and notifications follow it |
| `job(new Job(name, cron, description, JobHandler::class, dataLifecycle: bool))` | a scheduled job; `JobHandler::run(now): ?string` (a line for the job log, or null); `dataLifecycle: true` runs while the module is off too (retention) |
| `setting(name, Setting::…)` | a key of the module's configuration block `modules.<name>`, checked at startup, read through `Settings` |
| `studentPortalModule(new StudentPortalModule(key, label, PortalHandler::class))` | a tile and a page on the student portal |
| `parentPortalModule(new ParentPortalModule(key, label, ParentPortalHandler::class))` | the same on the parent portal; the visitor is the parent with their children |
| `portalStylesheet('portal.css')` | the module's stylesheet on every portal page while it is on |
| `notification(new Notification(code, event, label, description, role:, link:))` | a staff notification the users may ask for in their own settings; sent with `StaffNotifier` |
| `directMail(new DirectMail(kind, label, recipient))` | a letter to an address without an account (a parent, a guest); sent with `DirectMailer`; follows the module's live-mail switch unless `followsMailSwitch: false` |
| `permission()`, `permissionBundle()`, `positionType()` | the rights contract's offers, on the optional `Auth\PermissionRegistrar` (after `instanceof`) ([rights-data-config.md](rights-data-config.md)) |
| `settingsPage(new SettingsPage(screen, title, FieldGroup…))`, `editableSettings()` | settings the staff edit on a page the host builds and saves; read through `EditableSettings` |
| `timedSwitch(new TimedSwitch(…))` | an editable switch with an opening and a closing moment, read through `TimedSwitches` |
| `accountData(new AccountData(…))` | what deleting an account does with the module's rows |
| `setupRequirement(new Requirement(…))` | a condition of the module's setup in the setup status |
| `kiosk(new Kiosk(…))` | a small site of the module for visitors without an account, on a host name of its own |
| `integrationFunction()`, `integrationAdapter()` | the integration contract ([adapters.md](adapters.md)) |
| `placedScreen()`, `studentChannel()`, `openingNotice()`, `calendarSource()`, `overviewHighlight()`, `overviewDaySection()`, `overviewUpcoming()`, `homeroomSection()`, `receptionVisitors()`, `liveSlide()`, `portalDayItems()`, `bookingSource()`, `bookingParticipants()`, `bookingLink()`, `roomRequestSource()`, `studentData()`, `teacherReference()`, `roomNameReference()`, `roomIdReference()`, `parentReference()`, `parentDeleteBlocker()`, `accessSource()`, `yearEndStep()` | the module's parts on the host's shared surfaces and lists; each names a class of the module implementing the API's `…Source` interface, and its result is the API's value object |

A registration's value object checks its fields when it is made (an `InvalidRegistration` with the reason), so a unit
test with `RecordingRegistrar::of(new YourModule())` catches a wrong one without a host.

## Constructors: what a class may ask for

The host builds the module's classes (handlers, jobs, sources, adapters, services) by their constructors, in a PSR-11
container of the module's own, one instance per request. A constructor may take:

- **the API's ports**: `Data\Database` (the module's own tables), `Auth\Actor` (the logged-in user: `id()`, `name()`,
  `teacherId()`, `can(right)`), `Auth\Permissions` (who holds one of the module's own rights), `School\Institution`,
  `School\SchoolNetwork`, `Settings\Settings`, `Settings\EditableSettings`, `Settings\TimedSwitches`,
  `Http\Responses`, `Http\Flash`, `View\Templates`, `Directory\StaffDirectory`, `Directory\StudentDirectory`,
  `Directory\TeacherDirectory`, `Directory\ParentDirectory`, `Directory\NameMatcher`, `Notification\StaffNotifier`,
  `Notification\StudentNotifier`, `Notification\DirectMailer`, `Files\FileStore`, `Files\Uploads`, `Log\AuditLog`,
  `Documents\Pdf`, `Rooms\Rooms`, `Rooms\RoomBookings`, `Rooms\ItemBookings`, `Calendar\SchoolCalendar`,
  `Calendar\CalendarInvalidation`, `Data\Seats`, `Overview\LiveSlides`, `Integration\Adapters`,
  `Integration\OutboundHttp`, `Portal\VisitorSession` (a portal handler's visitor session);
- **only in some places**: `Http\Page` in a route's handler (and what it builds), `Kiosk\CodeLogin` in a kiosk's,
  `Integration\BoundInstance` in an adapter built for a call;
- **PSR interfaces**: `Psr\Log\LoggerInterface` (the module's own log channel), `Psr\Clock\ClockInterface`,
  `Psr\Http\Message\ResponseFactoryInterface`, `Psr\Http\Message\StreamFactoryInterface`;
- **the module's own classes**, built the same way.

Anything else (a host class, an interface nobody binds, a circular dependency, an untyped parameter without a
default) is a startup error naming the class and the parameter. A module never gets the container.

## Request input

```php
$input = RequestInput::of($request);   // a POST's form fields, a GET's query string
$title = trim($input->text('title'));   // '' when missing or of the wrong shape
$year = $input->int('year', 2026);
$ids = $input->array('ids');            // an `ids[]` field
if ($title === '') {
    throw new InvalidInput('A cím kötelező.');   // the user's words: the host answers 422 with an error toast
}
```

Every read is typed and never fails; trimming and checking are the module's. Uploaded files come from `Files\Uploads`,
the route's action from the request attribute `Route::ACTION`.

## Responses

A page is `Page::render(title, __DIR__.'/views/x.php', data, styles: ['x.css'], scripts: [Page::HTMX])` (the host's
frame: menu, header, the page's title bar); `renderBody()` without the title bar; `Page::forbidden()`,
`Page::notFound()`. An htmx or script request gets a `Responses` answer:

| Method | Answer |
|---|---|
| `fragment(template, data, status)` | an HTML fragment of the module's template |
| `toast(response, 'ok'|'error'|'info', text)` | the response with a toast |
| `event(response, Responses::LIST_CHANGED)` | the response with an event the page reacts to (a list reloads) |
| `redirect(path)` | an empty response that loads another page |
| `confirm(new Confirmation(…))` | the host's confirmation dialog of an action |
| `json(data, status)` | JSON (an API answer) |
| `spreadsheet(fileName, sheets)` | an `.xlsx` download (the page loads `Page::SPREADSHEET_DOWNLOAD`) |
| `pdf(pdf, fileName)` | a PDF made with `Documents\Pdf`, opened in the browser |
| `forbidden(message)`, `notFound(message)`, `invalid(message)` | 403, 404, 422 with an error toast (logged by the host) |
| `uncounted(response)` | left out of the usage statistics (a list the page polls) |

## Services worth knowing

- `Database`: `fetchAll`, `fetchOne`, `execute`, `lastInsertId`, `transaction(fn)` (joins an open one), `backup(label,
  tables)` before the module empties its tables, `table(name)` for a name a test host may rename. Every value is a `?`
  parameter, never part of the SQL text.
- `StaffNotifier::notify(code, event, accountId, Letter)`: a staff letter and in-app notification; the outgoing row is
  written in the caller's transaction, so a rollback sends nothing. `DirectMailer` the same for addresses without an
  account. A letter's body is a template (minimal Markdown with `{key}` places) and values: the host fills it in and
  escapes it; a module never hands over ready HTML.
- `AuditLog`: the record of who did what (an approval, a deletion); the module's `LoggerInterface` is its technical
  log. Neither ever carries a secret.
- `FileStore::directory()`: the module's own file directory; `Uploads` for the request's files.
- `Institution`: the institution's name and addresses; `appUrl()` the address of another application (a portal, a
  kiosk), never written out by the module.
