# School OS module template

A template for a [School OS](https://github.com/digiszter/module-api) module: a Composer package of the type
`school-os-module`, built only on the released module API and tested with its test kit, with CI and an automatic
release. It carries two working examples:

- **a business module** („Példamodul → Jegyzetek”): screens in the staff menu, a write form, rights, a role and
  permission bundles, own tables and migrations, student and parent portal tiles, a staff notification, settings, a
  retention job, help chapters, and an integration function of its own with two adapters and an HTTPS handler;
- **an in-process adapter** of an existing function: the website poster list of `core.website_feed`, bound per
  instance, calling out only through the host, tested against a mock vendor and the function's conformance check.

## Start a module

```sh
gh repo create acme/school-trips --template digiszter/module-template --private --clone
cd school-trips
php bin/init.php --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' --title 'Kirándulások'
composer install
./ci.sh
```

`--without-adapter` keeps the business module only, `--adapter-only` the adapter only. Then read
[the guide](https://github.com/digiszter/module-template/blob/main/docs/guide/README.md); an agent reads [AGENTS.md](https://github.com/digiszter/module-template/blob/main/AGENTS.md).

## Run it in a School OS

`bin/dev up` starts a local School OS with a synthetic school and this working copy installed in it, live: the
development host, a private image pinned by digest in `dev/host.lock` (log in to its registry once:
[docs/guide/dev-host.md](https://github.com/digiszter/module-template/blob/main/docs/guide/dev-host.md)).

## What is where

| Path | What |
|---|---|
| `src/` | the module class, handlers, services, views (`src/views/`); the adapter in `src/Adapter/` |
| `database/migrations/` | the module's schema, one migration per change |
| `public/` | stylesheets and icons, published under `/assets/modules/<name>/` |
| `docs/help/` | the users' help chapters |
| `docs/guide/` | the module developer's guide |
| `tests/` | the tests (`tests/Support/` the mock vendor) |
| `dev/` | the development host's files: its pin (`host.lock`), settings overlay, synthetic secrets, sample data, mock vendor |
| `bin/dev` | the development host's launcher |
| `ci.sh` | the whole check, locally and in CI |
| `.github/workflows/host-trial.yml` | the host trial on the pinned dev host image: attached, compatible, its host tests (`tests/host/`, if any); one result of passed, failed, skipped or not available (`bin/host-trial-plan.sh`) |
| `.github/workflows/release.yml`, `bin/release.php` | the release: a merged change of the package is released by itself, its version and notes from the commits ([releasing](https://github.com/digiszter/module-template/blob/main/docs/guide/releasing.md)) |
| `bin/init.php` | makes a new module of the template (removes itself) |

## Compatibility

| Template | module-api | module-testkit | PHP |
|---|---|---|---|
| 0.1.x | ^2.2 | ^2.2 | ≥ 8.3 |

## Licence

Apache-2.0, see [LICENSE](LICENSE).
