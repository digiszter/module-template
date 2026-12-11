# Instructions for agents working in this module repository

> SDK: module-api 2.2, module-testkit 2.2

This repository is one School OS module: a Composer package of the type `school-os-module`, built only on the module
API (`school-os/module-api`) and tested with its test kit (`school-os/module-testkit`). The host application is not
here and is not needed: do not look for it, do not import its classes, do not copy its code. Everything you need is in
this repository, in `vendor/school-os/module-api/src/` (every class documented in its header) and in the guide,
`docs/guide/` (bound to the SDK versions above). Read the chapter of what you touch before you start:

| You touch | Read |
|---|---|
| the module class, a registration, a new identifier | [lifecycle.md](docs/guide/lifecycle.md), [naming.md](docs/guide/naming.md), [api.md](docs/guide/api.md) |
| a screen, a view, a stylesheet, a portal page, a help chapter | [ui.md](docs/guide/ui.md) |
| a right, a role, a table, a migration, a setting | [rights-data-config.md](docs/guide/rights-data-config.md) |
| an integration function, an adapter, an outgoing call | [adapters.md](docs/guide/adapters.md) |
| tests, a failing check | [testing.md](docs/guide/testing.md) |
| a version, the changelog, a release, the SDK version | [releasing.md](docs/guide/releasing.md) |
| running it in a host | [dev-image.md](docs/guide/dev-image.md) |

## Hard rules

- **The boundary.** Use only `SchoolOs\ModuleApi\…`, `Psr\…`, PHP and this package's own namespace; name only the
  manifest's tables in SQL. No HTTP client of your own: outgoing calls go through `OutboundHttp`. `vendor/bin/module-boundary`
  enforces it; never work around it (a table name built at run time, a string class name).
- **Constructors** take only the API's ports, the listed PSR interfaces and the module's own classes ([api.md](docs/guide/api.md)).
- **Identifiers** start with the module's name (screens, rights, roles, jobs, tables, providers, bundles); a collision
  with the core or another module stops the host.
- **Rights.** The module never grants a right. Every write route `->requires()` the screen's `_i` right; a page that
  shows a form checks `Actor::can()`; a role's screen checks the role again in its handler.
- **Data.** Prepared statements only (`?` parameters). Own tables only. A released migration never changes; a change
  is a new migration; a migration that deletes or overwrites data carries `-- destructive: …` and is a major version.
  Personal data is registered for deletion (`accountData()`, the references) and has a retention where it must not
  live forever.
- **Secrets** are never settings, never logged, never seen: a credential is the binding's, sent as `{credential}`.
  Logs carry ids and counts, never names, e-mail addresses or message contents.
- **Views** escape every value (`$view->e()`, `$view->text()` for free text); ready HTML only from `$view`'s helpers.
  htmx fragments, not JSON, for the screens; the frame's components and classes before your own CSS.
- **Words.** The users' texts (titles, buttons, messages, help) are in the institution's language and its users'
  words; code, comments and identifiers are English. No class or table name in a message.
- **Adapters** fail closed: an outcome for every vendor answer (`transient` with Retry-After for 429/5xx, `permanent`
  otherwise), every field of the vendor's answer checked against the function's value objects, idempotent by the
  external id, acknowledged only after commit.
- **Content.** Sample names, `example.org` addresses and documentation IP ranges only; no real person, institution,
  host, private address or token in code, tests, docs or commits (`tests/RepositoryContentTest.php`).

## Before you report

1. `./ci.sh` exits 0 (tests, PHPStan level max, the boundary, `php -l` of `dev/`). Never lower PHPStan's level, add a
   baseline, skip or loosen a test.
2. New behaviour has tests: the registration (route and rights), the handler for each role and for wrong input, the
   service's rules and edges; an adapter its conformance check and every failure.
3. A user-visible change updates its help chapter (`docs/help/`) and, when the development host is available, is
   clicked through there as every role, at 390 px and desktop width ([dev-image.md](docs/guide/dev-image.md)).
4. No version and no changelog entry by hand: the release workflow makes them from the commits
   ([releasing.md](docs/guide/releasing.md)). The commit's subject is the release note: its type is the version
   (`fix:`, `feat:`, `!` for what breaks an installation), its text what an operator needs (a new setting by name).
5. Raising the SDK updates the guides' SDK line with the lock (`tests/GuideVersionTest.php`).

## Commits and pull requests

One English Conventional Commits line per commit (`feat: …`, `fix: …`, `docs: …`), no body. Pull requests target
`main`; the release workflow releases a merged change of the package by itself. Never force-push `main`, never make,
move or delete a release tag (`X.Y.Z`, earlier `vX.Y.Z`) by hand.
