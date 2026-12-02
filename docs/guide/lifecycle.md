# The module's lifecycle and contracts

> SDK: module-api 2.2, module-testkit 2.2

## The package

```json
{
    "name": "acme/school-trips",
    "type": "school-os-module",
    "require": {"php": ">=8.3", "school-os/module-api": "^2.2"},
    "require-dev": {"school-os/module-testkit": "^2.2"},
    "repositories": [
        {"type": "vcs", "url": "https://github.com/digiszter/module-api"},
        {"type": "vcs", "url": "https://github.com/digiszter/module-testkit"}
    ],
    "autoload": {"psr-4": {"Acme\\SchoolTrips\\": "src/"}},
    "extra": {"school-os-module": {"name": "school_trips", "module": "Acme\\SchoolTrips\\NotesModule"}}
}
```

- `type: school-os-module`: the host finds the package by it, through Composer's installed packages; no Composer
  plugin, nothing downloaded at run time.
- `extra.school-os-module`: the module's name (the configuration block's key) and its `Module` class, in the package's
  own PSR-4 namespace.
- `require.school-os/module-api`: `^MAJOR.MINOR`, required. Composer refuses a module that does not fit the host's API
  before it is installed, and the host checks the constraint again at startup.
- The template's `composer.json` has a `version` (the release workflow reads it); in an installation the version comes
  from the release tag.

| Directory | What | Where it goes in the host |
|---|---|---|
| `src/` | the `Module` class, the handlers, the services, the views (`src/views/`) | the module's code |
| `public/` | stylesheets, scripts, images, fonts, `icons/*.svg` | copied to `/assets/modules/<name>/` |
| `docs/help/*.md` | the users' help chapters | the host's help, while the module is on |
| `database/migrations/*.sql` | the module's schema, one migration per change | run by the host's migration command |
| `tests/` | the module's own tests | the module's CI only |
| `dev/` | the development host's files (sample data, settings, mock vendor) | the development host only |

Only what an installation needs goes into the release zip: `.gitattributes` marks the rest `export-ignore`.

## The module class

```php
final class NotesModule implements Module
{
    public function manifest(): Manifest
    {
        return new Manifest('school_trips', tables: ['school_trips', 'school_trips_keepers']);
    }

    public function register(Registrar $registrar): void
    {
        $registrar->mainModule(new MainModule('Kirándulások', 'bi-journal-text', [new Screen('Jegyzetek', 'school_trips', 'bi-journal-text')]));
        $registrar->route(Route::get('/school_trips', NotesPage::class)->screen('school_trips'));
        // …
    }
}
```

`manifest()` names the module and its tables: the module may read and write only these, and its migrations may only
create, change and write these. `register()` is called once at startup with the host's registrar; it only describes
(no I/O, no database). Every registration is a typed value object that checks its own fields when it is made: a wrong
identifier fails in your unit test already, with the reason ([api.md](api.md)).

## What the host checks at startup

Every entry point checks every installed module; one bad module stops the application with one message (as a missing
setting does). The image build runs the same check, so a bad or colliding module never makes an image. An error is:

- no readable `composer.json` or `extra.school-os-module`, a wrong name, no `module` class, the class outside the
  package's namespace or not a `SchoolOs\ModuleApi\Module`;
- no `school-os/module-api` constraint, not `^MAJOR.MINOR`, or not accepting the installed API;
- the manifest's name differs from `composer.json`'s, or a registration is invalid (the same thing twice, one handler
  on routes with different rights, a setting called `enabled`…);
- a handler of the wrong interface (`RequestHandlerInterface`, `JobHandler`, `PortalHandler`…), or a constructor asking
  for something the host cannot give ([api.md](api.md), „Constructors”);
- a migration touching a table outside the manifest, a malformed migration, a `database/schema/` directory, a table
  the core already owns;
- a **collision**: a main module, screen, right, route, job, portal key, notification code, kiosk or table that is the
  core's or another module's (a switched-off module's too); the module name as the first part of a core icon's name;
- a **rights contract** breach: a bundle or position type outside the module's namespace, a bundle listing a right that
  is not the module's own, an unknown position type, a right of another module declared;
- the module name taken by another module, or by a central log channel (`app`, `db`, `security`, `mail`, `audit`,
  `google`, `wifi`).

A bad module is never half registered. The order is fixed: the built-in modules first, then the packages by name.

## States

| State | What happens |
|---|---|
| installed, `modules.<name>.enabled: true` | a full module: menu, routes, rights, help, jobs, portal tiles, adapters |
| installed, `enabled: false` | no functional trace (404, nothing in the menu, on the portals, in the help); its data lifecycle jobs still run; its data and the users' rights stay |
| installed, no block | startup error: the installation decides whether it wants the module |
| not installed, no block | nothing of it is left; tables with rows show as „a module no longer installed” in the setup status |
| not installed, `enabled: true` | startup error |
| not installed, `enabled: false` | fine: the block may stay |

## Installation, update, removal

The institution installs a module from its repository with a tagged version (no Packagist needed):

1. the repository in the installation's composer files: `composer config repositories.school-trips vcs https://github.com/<owner>/school-trips`
   (a private repository: a read-only token only for the build, `COMPOSER_AUTH`, never in the image);
2. `composer require acme/school-trips:^1.0`, `composer.json` and `composer.lock` committed;
3. the block `school_trips: {enabled: false}` under `modules` in the configuration;
4. the host's module check, then its migrations (`php bin/migrate.php apply`: the module's migrations after the core's);
5. `enabled: true`: the module lives from the next request.

An update: `composer update acme/school-trips`, the lock committed, then `composer install` and the migrations. A
removal never deletes data: switch it off (its data lifecycle keeps running), delete or back up its data if it is not
needed any more, `composer remove`, then delete the block or leave it `enabled: false`. Its tables, its migrations'
records and its log files stay until the operator removes them.

## The boundary

A module uses only the module API, the PSR interfaces, PHP and its own namespace; its SQL names only its manifest's
tables. `vendor/bin/module-boundary` (in `./ci.sh`) checks this on the syntax tree: a host class written any way
(`use`, full name, type, `instanceof`, `catch`, `::class`), in the views too, is a breach; so is an own HTTP client
(curl, Guzzle, `file_get_contents` of a URL): outside calls go through `OutboundHttp` ([adapters.md](adapters.md)). A
table name put together at run time is not seen by the check: do not do it. The check is a rule for honest code, not a
sandbox; the host's review of a module is still a review.

Modules never talk to each other's classes, tables or views. What one module offers another goes through the host: an
integration function, a registration the host reads (a calendar source, a day item), a port.
