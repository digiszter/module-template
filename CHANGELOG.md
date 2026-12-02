# Changelog

## 0.1.4 (2026-12-02)

- The development host 0.2.1 (`dev/host.lock`; `bin/dev` is unchanged): `bin/dev reset` starts the host again,
  `bin/dev status` exits 1 when a part fails, a changed `dev/settings.yaml` is applied without `down` and `up`, the
  module's own icons are drawn, and a migration mismatch or an earlier image's volume comes with the command to run.
  The guide says so.

## 0.1.3 (2026-12-02)

- `bin/init.php` puts `tests/RepositoryContentTest.php` into the module's tests namespace (its allow-list stays the
  template's); `bin/init-selftest.sh` checks it in every mode.
- The README `bin/init.php` writes links the guides and `AGENTS.md` in the module's own repository: the released package
  does not carry them.
- The example adapter's mock posters (`dev/mock/posters/`) are 1080×1920 portrait images, so the host takes them; their
  versions are raised.
- The guide: how to give the module's rights in the development host (the module's permission bundle), how to find and
  start the poster sync (and the display sequence it needs), what the DEV switcher's entries are, that a changed
  `dev/settings.yaml` needs `bin/dev down` and `bin/dev up`, what the mock vendor can and cannot answer, that
  `FakeSettings` does not check a value against its pattern (and how to test the pattern), and that every change of
  `composer.json` needs `composer update --lock`.

## 0.1.2 (2026-12-02)

- The development host: `bin/dev` (the dev host 0.2.0 release's launcher) and `dev/host.lock` (its image by digest);
  `bin/dev up` runs the module in a local School OS with a synthetic school. The guide tells how to get it, its
  commands and its sample users; the README `bin/init.php` writes points to it.

## 0.1.1 (2026-12-02)

- `bin/init.php`: a title with an apostrophe is escaped in the PHP strings; a title with quotes, backslashes, markup
  or template signs is refused before anything changes.
- The development host is marked as not released yet in the guide and in the README `bin/init.php` writes, which no
  longer names `bin/dev`.

## 0.1.0 (2026-12-02)

- The template of a School OS module package on module-api 2.2 and module-testkit 2.2: an example business module
  (screens, a write form, rights, roles and permission bundles, tables and migrations, student and parent portal
  modules, a notification, settings, a data lifecycle job, help chapters, an integration function with its adapters
  and HTTPS handler) and an example in-process adapter of `core.website_feed` with a mock vendor and conformance tests.
- `bin/init.php` makes a new module of it (its own names; `--without-adapter`, `--adapter-only`).
- The module developer's guide (`docs/guide/`) and `AGENTS.md`, bound to the SDK version.
- CI (`./ci.sh`) and the release workflow (a dated version bump on `main` → tag, zip, `SHA256SUMS`, GitHub Release).
