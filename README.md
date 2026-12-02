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
[the guide](docs/guide/README.md); an agent reads [AGENTS.md](AGENTS.md).

## What is where

| Path | What |
|---|---|
| `src/` | the module class, handlers, services, views (`src/views/`); the adapter in `src/Adapter/` |
| `database/migrations/` | the module's schema, one migration per change |
| `public/` | stylesheets and icons, published under `/assets/modules/<name>/` |
| `docs/help/` | the users' help chapters |
| `docs/guide/` | the module developer's guide |
| `tests/` | the tests (`tests/Support/` the mock vendor) |
| `dev/` | the development host's files: settings overlay, synthetic secrets, sample data, mock vendor |
| `ci.sh` | the whole check, locally and in CI |
| `bin/init.php` | makes a new module of the template (removes itself) |

## Compatibility

| Template | module-api | module-testkit | PHP |
|---|---|---|---|
| 0.1.x | ^2.2 | ^2.2 | ≥ 8.3 |

## Licence

Apache-2.0, see [LICENSE](LICENSE).
