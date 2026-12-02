# The development host

> SDK: module-api 2.2, module-testkit 2.2

The unit tests run without a host. To see the module in a running School OS (its screens in the frame, the menu of
each role, the migrations on MySQL, the portals, the jobs, the adapter calling a mock vendor), the development host
installs the repository into a published host image with a synthetic school. Nothing of the host's source is needed:
the image is pulled by digest.

> **Status: not available yet.** The development host (its published image and its launcher, `bin/dev`) is not
> released yet, and this template does not carry `bin/dev` or `dev/host.lock`: none of the commands below runs today.
> Until it is released, develop and test the module without a host ([testing.md](testing.md)): `./ci.sh` checks
> everything the CI checks. This chapter describes the interface the host is built to, so the files under `dev/` are
> ready for it; when it is released, a release of this template brings `bin/dev` and the image's pin, and this note
> goes. Its image must carry module-api 2.2 or newer for this template's bindings (`core.website_feed`).

## The commands (once the host is released)

```sh
bin/dev pin <image ref>   # writes dev/host.lock: ghcr.io/digiszter/dev-host@sha256:… (the image this repository runs on)
bin/dev up                # start: the host, its database, the synthetic school, the mock vendor
bin/dev status            # what runs, the addresses, the logged-in users to pick
bin/dev migrate           # the module's migrations (and the host's)
bin/dev sample            # the module's sample data again (dev/sample-school/)
bin/dev logs              # the host's and the module's logs
bin/dev shell             # a shell in the host
bin/dev check             # the host's module check: manifest, constructors, migrations, collisions
bin/dev contracts         # the module against the host's contracts
bin/dev test-host         # tests/host/*.php with the host's PHPUnit, if the module has any
bin/dev reset             # a fresh database and school
bin/dev down              # stop
```

The host's state is under `.dev/` (ignored by git). Commit `dev/host.lock`: everybody working on the module, and its
CI if it runs the host, uses the same image.

## How the repository is installed

- The repository is mounted read-only at `/workspace` and installed as a path package (a symlink): a change of a class,
  a view or a stylesheet is live on the next request; a new migration needs `bin/dev migrate`, a new registration a
  reload of the page.
- The module's block (`modules.<name>`) is switched on.
- If the host image carries the same module built in (a module being moved out of a host), the repository's
  `bin/host-prepare.sh` is called first to take the built-in copy out of the way.

## What the repository brings for it

| File | What the host does with it |
|---|---|
| `dev/host.lock` | the image, by digest (`#` comment lines allowed) |
| `dev/settings.yaml` | an overlay at the end of the host's configuration: the module's settings, integration switches, adapter bindings; `${DEV_HOST_MOCK_URL}` (`https://mock/`, a private address: `lan: true`) is filled in |
| `dev/secrets/<name>` | the secrets the bindings name (`{secret: <name>}`); synthetic values only |
| `dev/sample-school/<module>.php` | the module's sample data, loaded on a fresh database (and by `bin/dev sample`): a `SampleSchoolModule` returning the values it writes and loading them through the module's own classes, never by mail or notification |
| `dev/mock/` | the mock vendor, served over https at `${DEV_HOST_MOCK_URL}`: a GET returns the file; a POST is logged and answered with `<path>.post.json` if there is one |
| `tests/host/*.php` | tests that need the real host, run by `bin/dev test-host` |

The template's `dev/settings.yaml` switches the example on, binds `core.website_feed`'s `default` instance to the
`example_notes.posters` adapter with the mock vendor's poster list (`dev/mock/posters/default.json` and its images)
and a synthetic token, and binds the module's own `note_feed` to the sample adapter. The development host trusts its
own certificate authority, so the mock's endpoint needs no `tls_pin`.

## Looking at it

- Log in through the host's user switcher as each role the module knows: a user with the screen's rights, one with
  only the read right, one with none, the role's holder (the example's note keeper is the synthetic school's
  organiser), a student and a parent on the portals.
- Click everything: every screen, button, dialog and state (empty, full, wrong input, the limit), at 390 px and at
  desktop width, in the light and the dark theme.
- `/styleguide` is the host's live catalogue of the frame's components.
- The adapter: run the host's poster sync (see `bin/dev status` for the job names) and look at the posters; change
  `dev/mock/posters/default.json` to see an update, an unreadable entry, a vendor failure.
