# The development image

> SDK: module-api 2.2, module-testkit 2.2

The unit tests run without a host. To see the module in a running School OS (its screens in the frame, the menu of
each role, the migrations on MySQL, the portals, the jobs, the adapter calling a mock vendor), `bin/dev` installs the
repository into School OS's released development image with a synthetic school. Nothing of School OS's source is
needed, and no login: the image is public and pulled by digest.

## Getting it

The image is `school-os-dev`, published with every School OS release (`ghcr.io/sitya/school-os-dev` today; when School
OS's repository moves, its new place is pinned once: `SCHOOL_OS_DEV_IMAGE=<registry>/<owner>/school-os-dev
bin/host-pins.sh follow`, which always moves the pin there: to the channel's newest release, else the pinned version,
else the newest release there). The repository carries `bin/dev` (the launcher the image carries, unchanged) and the
pin, `dev/host.lock`: one School OS release and its development image by digest, the same locally and in the host
trial ([testing.md](testing.md), „The host trial”).

The image is School OS's, licensed under the School OS Development License: free for development, testing,
integration, CI, demonstration and evaluation, not for an institution's live use; it does not restrict the licence of
the module's own code. Its full text, with the licence structure it builds on, is public before the first pull:
[school-os-license](https://github.com/digiszter/integration-contract/tree/main/school-os-license) (each version under
the tag of the integration contract version that carried it).

```sh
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
bin/dev pin <image ref>   # a local override: another image (a tag, a digest, a local build) in dev/host.lock, without a version
```

`DEV_HOST_IMAGE=<image>` runs another image once, without touching the pin.

The synthetic school's users are in the header's DEV user switcher: an administrator, a teacher without rights, a
homeroom teacher and an organiser (`bin/dev status` lists their e-mail addresses); a sample parent of two sample
students logs in to the parent portal with a code that arrives in the mail catcher. The switcher shows names, not
addresses, and lists every staff account of the school (the teachers as „<name> · tanár”): the administrator is
„Fejlesztői admin”, the teacher without rights „Minta Tanár”; the homeroom teacher and the organiser have generated
sample names like the other teachers. To see who you are, open your own page (your name in the header, „Saját
beállítások”): it shows the account's e-mail address, the one `bin/dev status` lists.

The host's state is under `.dev/` (ignored by git). Commit `dev/host.lock`: everybody working on the module, and its
host trial, uses the same image. It follows School OS's releases, never a single commit: `bin/host-pins.sh` reads the
registry anonymously and pins a release by the digest its manifest hashes to.

```sh
bin/host-pins.sh follow                  # the newest release of the lock's channel, when it is newer than the pinned one
bin/host-pins.sh follow --channel fast   # follow the fast releases too (X.Y.Z-fast.N); --channel stable goes back
bin/host-pins.sh pin 1.2.3               # one release by its version (the next follow moves it on again)
```

The channel is kept in the lock: `stable` (the releases X.Y.Z, the default) or `fast` (also X.Y.Z-fast.N, which come
before X.Y.Z). Until School OS has a stable release, a stable pin stays on the fast one it has. The workflow
`school-os.yml` runs `follow` every Monday (or by hand): a newer release comes in a pull request, merged when CI and
the host trial pass on it. `bin/dev pin` writes no version: the next `follow` puts a release back.

## How the repository is installed

- The repository is mounted read-only at `/workspace` and installed as a path package (a symlink): a change of a class,
  a view or a stylesheet is live on the next request; a new migration needs `bin/dev migrate`, a new registration a
  reload of the page. A changed `dev/settings.yaml` is applied by `bin/dev up`, `status` and the commands that run in
  the host; `dev/secrets/` is copied when the host starts: after a change of it, `bin/dev down && bin/dev up`. The
  module's `public/` is linked into the host (an edit is live); a new file at its top level or a new or changed icon
  (`public/icons/`) is taken at the next `bin/dev up`.
- When the database's recorded migrations no longer match the code (a renamed module, a changed migration), `bin/dev
  up` stops with the host's lines: in development, `bin/dev reset` starts afresh (the data is dropped).
- The module's block (`modules.<name>`) is switched on.
- If the host image carries the same module built in (a module being moved out of a host), the repository's
  `bin/host-prepare.sh` is called first to take the built-in copy out of the way.

## What the repository brings for it

| File | What the host does with it |
|---|---|
| `dev/host.lock` | the pinned School OS release: its version and channel in the comment, its development image by digest (`bin/host-pins.sh` writes it) |
| `dev/settings.yaml` | an overlay at the end of the host's configuration: the module's settings, integration switches, adapter bindings; `${DEV_HOST_MOCK_URL}` (`https://mock/`, a private address: `lan: true`) is filled in |
| `dev/secrets/<name>` | the secrets the bindings name (`{secret: <name>}`); synthetic values only |
| `dev/sample-school/<module>.php` | the module's sample data, loaded on a fresh database (and by `bin/dev sample`): a `SampleSchoolModule` returning the values it writes and loading them through the module's own classes, never by mail or notification |
| `dev/mock/` | the mock vendor, served over https at `${DEV_HOST_MOCK_URL}`: a GET returns the file (404 without it); a POST is logged and answered with `<path>.post.json` if there is one; a file `<path>.status` (a number) sets the status of that path's answer; every request is recorded (see „The mock vendor” below) |
| `tests/host/*.php` | tests that need the real host, run by `bin/dev test-host` |

The template's `dev/settings.yaml` switches the example on, binds `core.website_feed`'s `default` instance to the
`example_notes.posters` adapter with the mock vendor's poster list (`dev/mock/posters/default.json` and its images)
and a synthetic token, and binds the module's own `note_feed` to the sample adapter. The development host trusts its
own certificate authority, so the mock's endpoint needs no `tls_pin`.

## Giving the module's rights

The module never grants a right, and the development host does not either: the administrator („Fejlesztői admin”)
holds the host's rights, not the module's, so even it gets 403 on the module's screens until it is given them. Give
them as an installation's rights admin does:

1. Admin → Felhasználók → Szerepkörök, „Modulok ajánlott jogcsomagjai”: the module's permission bundles are listed
   there as „Új ajánlat” ([rights-data-config.md](rights-data-config.md)).
2. „Megnézem és jóváhagyom” shows the bundle's rights; „Jóváhagyom” makes it a role, without members.
3. On the role's page, tick the members (the users of the DEV switcher) and save. Their rights hold from the next
   request.

Give the bundles to the users you test with, so that one holds the writer's rights, one only the reader's and one
none of them.

## Looking at it

- Log in through the host's user switcher as each role the module knows: a user with the screen's rights, one with
  only the read right, one with none, the role's holder (the example's note keeper is the synthetic school's
  organiser), a student and a parent on the portals.
- Click everything: every screen, button, dialog and state (empty, full, wrong input, the limit), at 390 px and at
  desktop width, in the light and the dark theme.
- `/styleguide` is the host's live catalogue of the frame's components.
- The adapter: see the poster sync below.

## The adapter and the poster sync

The host's website poster sync reads `core.website_feed` (the template's adapter, bound in `dev/settings.yaml`) and puts
the posters into the InfoTV's display sequence named „Alap”. The synthetic school has no such sequence, and without it
the sync stops with „Nincs „Alap” vetítési sor”. Once, as the administrator:

1. InfoTV → Vetítési sorok → „Új vetítési sor”, named „Alap”, with at least one image of the media library; save.
2. InfoTV → Média → „Frissítés most” runs the sync at once; its message counts the new, updated and removed posters, or
   says why it failed. The posters are in the media list.

The sync also runs as a scheduled job: it is the website poster sync in the host's job list,
`bin/dev shell php bin/scheduler.php jobs` (`bin/dev status` does not list the jobs). The host takes a poster image of
at least 1080×1920 px, portrait only; a smaller one is refused with the poster's id in the sync's message. Change
`dev/mock/posters/default.json` to see an update (a new `version`), an entry it cannot read, or a vendor failure
(below).

## The mock vendor

What can be tried in the host, at `${DEV_HOST_MOCK_URL}` (`dev/mock/`):

- a missing list or image: an address without a file answers 404;
- a malformed answer: not JSON, the wrong shape, an entry without a required field (edit the file);
- an error status: a file next to it, `dev/mock/posters/default.json.status` with `503` in it, gives that status with the
  file's body (remove it afterwards; never commit it);
- the vendor down: stop the mock container (`docker stop` of the `mock` service `bin/dev status` lists, then
  `docker start`): its name no longer resolves.

What only the unit tests can show (`tests/WebsitePostersTest.php`, [adapters.md](adapters.md)): the mock checks no
credential (it serves every request, so a missing or wrong credential is never refused), sends no header of its own
(no `Retry-After` for a 429), and never times out.

**The record shows the credential.** `${DEV_HOST_MOCK_URL}_dev/requests` (from your machine, the mock vendor's address
`bin/dev up` prints) lists every request as the host sent it: its headers, its query and its body, with the binding's
secret already put in for `{credential}`. Only the `Authorization` header is left out (the mock's web server does not
pass it on); a credential in any other header, in the query or in the body is there in clear. So `dev/secrets/` holds
synthetic values only: never a real vendor's token, and never a binding of the development host to a real vendor.

