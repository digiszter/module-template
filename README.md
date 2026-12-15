# School OS module template

A GitHub template for a [School OS](https://github.com/digiszter/module-api) module: a Composer package of the type
`school-os-module`, built only on the module API and tested with its test kit, with CI, a local School OS from its
public development image and an automatic release. It carries two working examples:

- **a business module** („Példamodul → Jegyzetek”): screens, a write form, rights, a role, permission bundles, own
  tables and migrations, portal tiles, a notification, settings, a retention job, help chapters and an integration
  function of its own;
- **an in-process adapter** of the core function `core.website_feed`, tested against a mock vendor.

## Start a module

```sh
gh repo create acme/school-trips --template digiszter/module-template --private --clone
cd school-trips
php bin/init.php --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' --title 'Kirándulások' \
    --license proprietary
composer install
./ci.sh
```

`bin/init.php` gives the module its own identifiers, README and licence (the template's Apache-2.0 code keeps its
licence and notice), then removes itself. `--without-adapter` keeps the
business module only, `--adapter-only` the adapter only; `php bin/init.php --help` lists every option.

## Develop

| Command | What it does |
|---|---|
| `./ci.sh` | the whole check, the same as CI: tests, PHPStan (level max), the module boundary, `php -l` of `dev/` |
| `bin/dev up` | a local School OS with a synthetic school and this working copy installed: the release `dev/host.lock` pins, its public development image, no login ([dev-image.md](https://github.com/digiszter/module-template/blob/main/docs/guide/dev-image.md)) |
| `bin/host-pins.sh follow` | the pin on the newest School OS release of its channel (fast: every release; `--channel stable` for the stable ones only) |

How a module is built, tested and released: [the module developer's guide](https://github.com/digiszter/module-template/blob/main/docs/guide/README.md);
for an agent: [AGENTS.md](https://github.com/digiszter/module-template/blob/main/AGENTS.md).

## Release

A merge to `main` that changes the package releases it: the version and the notes come from the Conventional Commits
subjects, nothing is written by hand ([releasing.md](https://github.com/digiszter/module-template/blob/main/docs/guide/releasing.md)).

## Layout

| Path | What |
|---|---|
| `src/` | the module class, handlers, services, views (`src/views/`); the adapter in `src/Adapter/` |
| `database/migrations/` | the module's schema, one migration per change |
| `public/` | stylesheets and icons, published under `/assets/modules/<name>/` |
| `docs/help/` | the users' help chapters |
| `docs/guide/` | the module developer's guide |
| `tests/` | the tests (`tests/Support/`: the mock vendor) |
| `dev/` | the local School OS's files: the release pin (`host.lock`), settings overlay, synthetic secrets, sample data, mock vendor |
| `bin/` | `dev` (the local School OS), `init.php` (template setup), `release.php` (release build), `host-pins.sh` (the release pin), `host-trial-plan.sh` (host trial), `push-notes.php` (a sample HTTPS sender) |
| `.github/workflows/` | CI, the host trial, the release pin's follower (`school-os.yml`) and the release |

## Compatibility

| Template | module-api | module-testkit | PHP |
|---|---|---|---|
| 0.1.x | ^2.2 | ^2.2 | ≥ 8.3 |

## Licence

Apache-2.0, see [LICENSE](LICENSE) and [NOTICE](NOTICE). A module made from the template may license its own code as
its owners choose (`bin/init.php --license proprietary`, or any SPDX identifier); the code it takes over from the
template stays Apache-2.0 with the template's notice, and `bin/init.php` keeps both in the module
([naming.md](https://github.com/digiszter/module-template/blob/main/docs/guide/naming.md#the-licence)).

The School OS development image that `bin/dev` runs is subject to the School OS Development License, not to the
template's licence. Its full text, with the licence structure it builds on, is public:
[school-os-license](https://github.com/digiszter/integration-contract/tree/main/school-os-license) (each version under
the tag of the integration contract version that carried it).
