# The development host

> SDK: module-api 2.2, module-testkit 2.2

The unit tests run without a host. To see the module in a running School OS (its screens in the frame, the menu of
each role, the migrations on MySQL, the portals, the jobs, the adapter calling a mock vendor), the development host
installs the repository into a published host image with a synthetic school. Nothing of the host's source is needed:
the image is pulled by digest.

## Getting it

The host is a private container image, `ghcr.io/digiszter/dev-host`; an account that may read its repository may pull
it. The repository carries its launcher, `bin/dev` (the dev host release's `bin-dev`, unchanged), and the image's pin,
`dev/host.lock` (the release's `host.lock`: the image by digest). Log in to the registry once, with the GitHub CLI's
own token (it needs `read:packages`; no personal access token):

```sh
gh auth refresh -h github.com -s read:packages
gh auth token | docker login ghcr.io -u "$(gh api user --jq .login)" --password-stdin
bin/dev up
```

The first `up` pulls the image and prepares the database, the synthetic school, the module and its sample data (a
few minutes); later ones take seconds. It needs Docker with Compose v2, and its ports free (8180 staff, 8193 student
portal, 8195 parent portal, 8443 the test https endpoint, 8444 the mock vendor, 8125 the mail catcher, 8306 MySQL;
`.dev/env` may move them: `DEV_HOST_PORT_WEB=…`). A host whose module API this repository's requirement does not
accept stops at `up` with both versions.

## The commands

```sh
bin/dev up                # start: the host, its database, the synthetic school, the mock vendor; prints the addresses
bin/dev status            # the services, the versions, the API compatibility, the migrations, the addresses
bin/dev check             # the module API requirement (composer.json) against the host's (exit 1: not compatible)
bin/dev migrate           # the module's new migrations (database/migrations/)
bin/dev sample            # the module's sample data again (dev/sample-school/), on the loaded school
bin/dev logs [app]        # the services' logs, or the host's own logs (app): the module's log channel among them
bin/dev shell [command]   # a shell (or a command) in the host, as the web server's user
bin/dev contracts         # the host's contracts (module API, test kit, integration contract) into .dev/contracts/
bin/dev test-host         # tests/host/*Test.php with the host's PHPUnit, if the module has any
bin/dev reset             # a fresh database and school
bin/dev down              # stop; the data stays
bin/dev pin <image ref>   # pin another image (a dev host release's tag or digest) in dev/host.lock
```

The synthetic school's users are in the header's DEV user switcher: an administrator, a teacher without rights, a
homeroom teacher and an organiser (`bin/dev status` names them); a sample parent of two sample students logs in to the
parent portal with a code that arrives in the mail catcher.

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
