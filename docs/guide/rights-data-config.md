# Rights, data, migrations and configuration

> SDK: module-api 2.2, module-testkit 2.2

## Rights

A module **never grants** a right. It names its rights and offers bundles of them; the installation's rights admin
gives them to people, roles and positions.

- **Screen rights.** Every screen has a read right `<key>_o` and a write right `<key>_i`. A route needs the screen's
  read right (`->screen(key)`) and whatever `->requires()` adds; the host checks them before the handler runs.
- **Action rights.** `MainModule`'s `rights` (key → label) are the module's other rights („acknowledges for the
  institution”). Declare a right that signs, pays or acts for the institution as `new Permission(right, sensitive:
  true)`: a substitute never gets it through a substitution. `unit: true`: the right is asked in an organisational unit.
- **Reading rights.** `Actor::can(right)` for the logged-in user; `Permissions::allows(accountId, right, unit)` and
  `holders(right, unit)` for anyone. Both answer for the module's own rights only; any other right is never held (fail
  closed).
- **Roles.** `new Role(key, RoleRule::class)`: a rule the module decides (`holds(Actor)`: „listed in the module's
  keepers table, or holding the moderate right”). A screen with `role:` shows in the menu of those it holds for; its
  handler checks the rule again (a URL is not a permission).
- **Permission bundles and position types** (on the optional `Auth\PermissionRegistrar`, after `instanceof`: an older
  host's registrar has none and the module works without them): `new PermissionBundle('<module>.<name>', version,
  name, [rights], description, [position types])` offers a versioned bundle of the module's own rights;
  `new PositionType('<module>.<name>', name, maxHolders:)` a functional position. The admin approves an offer as a
  role, with a preview; a new version of a bundle is offered again. `RecordingRegistrar::ownRightProblems()` tells,
  without a host, what the host would refuse.

Check every handler with the roles that matter: a user with the right, one without it, one with only the read right,
one holding the role and one not. In the development host, nobody holds the module's rights at first, not even its administrator: approve
the module's bundles and give them to the test users as [dev-image.md](dev-image.md#giving-the-modules-rights) shows.

## Data

- **Own tables only.** The manifest lists them, the module's SQL names only them, and no other module or the core
  reads them. What others need goes through a registration or an integration function, never a shared table.
- **The `Database` port.** Prepared statements only: every value is a `?` parameter. `transaction(fn)` for a write
  of several statements; a notification or a direct mail written inside it is sent only if it commits.
- **Personal data is deletable.** A row tied to an account says what deleting the account does with it
  (`accountData()`); a row tied to a student, a teacher, a parent or a room is registered as a reference
  (`studentData()`, `teacherReference()`, `parentReference()`, `roomNameReference()`, `roomIdReference()`), so the
  host's merges and deletions reach it. What must not live forever has a retention job (`Job(…, dataLifecycle:
  true)`: it runs while the module is off too). Logs and audit records carry ids and counts, never names, e-mail
  addresses or secrets.
- **Backups.** The module's tables are in the installation's database and its backups. Before the module empties a
  table itself (a year-end reset), `Database::backup(label, tables)`.

## Migrations

The module's schema is its migrations, `database/migrations/<YYYYMMDDHHMM>_<slug>.sql`; the host runs the pending ones
in version order after the core's, and records them under the module's name (`<module>/<version>`).

- The first migration creates the tables (`CREATE TABLE`, `utf8mb4`); every later change is a new migration. A
  released migration **never changes**: a fix is a new one (the host refuses a changed file).
- Plain SQL: each statement ends with `;` at the end of a line, comments are `--` lines. Start the file with a comment
  saying which version brings it and why.
- A migration may create, change and write only the manifest's tables.
- A migration that deletes or overwrites data (`DROP`, `TRUNCATE`, `DELETE`, `UPDATE`, `REPLACE`, a column's
  `MODIFY`/`CHANGE`) says what is lost in its header, `-- destructive: …`, and runs only when the operator confirms it.
  Never decide alone that old data is no longer needed.
- Keep the old and the new code working on the intermediate schema: dropping a column is two releases (first stop
  writing it and give it a default, then drop it).
- Removing a module drops nothing: its tables and records stay until the operator decides.
- The unit tests build the tables they need on SQLite (`PdoDatabase::sqlite()`); the development host runs the
  real migrations on MySQL (`bin/dev migrate`).

## Configuration

A module's settings are the keys of its block, `modules.<name>`, in the installation's configuration; the host checks
them against the module's registrations at every start (a switched-off module's too): an unknown or wrongly typed key
is a startup error, a missing one takes its default.

```php
$registrar->setting('retention_days', Setting::integer(1, 3660)->default(365)->describe('days a note is kept'));
$registrar->setting('posters_url', Setting::string()->pattern('~^(|https://[^\s/?#@]+/[^\s#]*)$~')->default('')
    ->example('https://www.example.org/posters/{instance}.json')->describe('the website\'s poster list'));
```

- Types: `Setting::string()`, `integer(min, max)`, `boolean()`, `choice(…)`, `listOf(Setting)`; then `required()`,
  `default()`, `pattern()`, `nonEmpty()`, `example()`, `describe()` (the operator reads it in the generated sample),
  `formerly(path)` (a key that moved).
- `enabled` is the host's (the switch); a module may not register it.
- Read them through `Settings`: `integer('retention_days')`, `string()`, `boolean()`, `get()`.
- **Secrets are never module settings.** A credential belongs to an integration binding: the host keeps it and puts it
  into an outgoing request for the module ([adapters.md](adapters.md)). A module never reads, stores or logs one.
- **What the staff should change themselves** (a text, a deadline, a switch) is an editable setting: `settingsPage()`
  or `editableSettings()` with `Field`s, read through `EditableSettings`; a switch with opening and closing moments is a
  `TimedSwitch`. The configuration file is the operator's, the editable settings are the users'.
