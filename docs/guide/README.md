# The module developer's guide

> SDK: module-api 2.2, module-testkit 2.2

A School OS module is a Composer package of the type `school-os-module`. It is built only on the module API
(`school-os/module-api`: interfaces, value objects and one exception) and tested with its test kit
(`school-os/module-testkit`): the host is never a dependency, and nothing of the host's source is needed to build,
test or release a module. This guide is complete for that work on its own; it is bound to the SDK versions in the line
above, the same ones `composer.lock` installs (`tests/GuideVersionTest.php` keeps the two together).

The template carries two working examples, both on the released API and test kit:

- **a business module**, „Példamodul → Jegyzetek” (`src/`): a main module with two screens (one of them for a role), a
  write through an htmx form, rights and permission bundles, three tables with their migrations, a student and a parent
  portal tile, a staff notification, settings, a data lifecycle job, help chapters, and an integration function of its
  own with two adapters and an HTTPS inbound handler;
- **an in-process adapter** of an existing function (`src/Adapter/WebsitePosters.php`): the provider
  `example_notes.posters` of the core function `core.website_feed` 1.0, bound per instance, calling out only through
  the host's `OutboundHttp`, tested against a mock vendor (`dev/mock/`) and the test kit's conformance check.

## From zero to a release

1. Create a repository from the template (GitHub: „Use this template”), clone it.
2. `php bin/init.php --name … --package … --namespace … --title … [--license …]`: the module gets its own name
   everywhere and its own licence beside the template's Apache-2.0 one; with `--without-adapter` it is a business
   module only, with `--adapter-only` an adapter module only ([naming.md](naming.md)).
3. `composer install`, `./ci.sh`: the tests, PHPStan at its strictest and the module boundary, the same as the CI.
4. Build: the registrations in the module class, the handlers, the views, the migrations ([api.md](api.md),
   [ui.md](ui.md), [rights-data-config.md](rights-data-config.md), [adapters.md](adapters.md)).
5. Test without a host ([testing.md](testing.md)); look at it in a running host, the development image ([dev-image.md](dev-image.md): `bin/dev up`).
6. Release: merge. The repository's own workflow releases a change of the package by itself: the version and the
   notes from the commits, the tag, the zip and its `SHA256SUMS` ([releasing.md](releasing.md)).

## The chapters

| Chapter | What it covers |
|---|---|
| [naming.md](naming.md) | creating a module from the template, `bin/init.php`, the identifiers and their rules |
| [lifecycle.md](lifecycle.md) | the package and its contracts: manifest, registration, the host's startup checks, states, install, update, removal, the boundary |
| [api.md](api.md) | the registrations, the ports a class may take in its constructor, the request input, the responses |
| [ui.md](ui.md) | the staff screens, the views and their escaping, htmx, buttons, the portals, the help chapters, static files and icons |
| [rights-data-config.md](rights-data-config.md) | rights, roles and permission bundles; tables and migrations; settings and secrets; personal data |
| [adapters.md](adapters.md) | the integration contract: functions, adapters, instances and bindings, outbound HTTPS, credentials, failures, idempotency, compatibility |
| [testing.md](testing.md) | the test kit, conformance checks, the boundary check, PHPStan, debugging |
| [releasing.md](releasing.md) | versions, the changelog, the release workflow, dependency updates |
| [dev-image.md](dev-image.md) | the development image (`bin/dev`): the module installed into a running School OS with a synthetic school, the pinned release (`dev/host.lock`) |

For an agent working in a module repository: [AGENTS.md](../../AGENTS.md).
