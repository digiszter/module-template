# Creating a module and naming it

> SDK: module-api 2.2, module-testkit 2.2

## Create the repository

Create a new repository from the template (GitHub: „Use this template”, or `gh repo create <owner>/<name> --template
digiszter/module-template --private --clone`). A module's repository may be private or public; the template is public.

Then, once, before your first own commit:

```sh
php bin/init.php --name school_trips --package acme/school-trips --namespace 'Acme\SchoolTrips' \
    --title 'Kirándulások' [--portal-key kirandulasok] [--repository acme/school-trips] \
    [--without-adapter | --adapter-only]
composer install
./ci.sh
git add -A && git commit -m "feat: start the school_trips module"
```

`bin/init.php` is plain PHP (no Composer needed). It renames the example's identifiers in the code, the views, the
migrations, the help chapters, the tests and the development files; removes what the mode leaves out; writes no
version (the first release makes 0.1.0); writes a new README; keeps `composer.lock` valid; switches the repository's
immutable releases on with `gh` (the `--repository`, by default the package; an owner's or admin's login), or says
exactly how to switch them on when it cannot ([releasing.md](releasing.md)); and removes itself and the template's
own self-test. The example's class names (`NotesModule`, `Notes`, `NotesPage`…) stay: rename them as
your domain needs, PHPStan and the tests show every place.

| Mode | What stays |
|---|---|
| default | the business module and the adapter |
| `--without-adapter` | the business module (its own integration function stays: remove it if you do not need one) |
| `--adapter-only` | an adapter module: `AdapterModule` registering the adapter and its setting, no screen, no table |

The guides (`docs/guide/`, `AGENTS.md`) are not rewritten: they describe the template's example as it is.

## The identifiers

| Identifier | Rule | Where it appears |
|---|---|---|
| module name (`--name`) | `^[a-z][a-z0-9_]{1,39}$` | `extra.school-os-module.name`, `Manifest::$name`, the configuration block `modules.<name>`, the log channel, `/assets/modules/<name>/`, the migrations' records (`<name>/<version>`) |
| module code | the same rule; by default the name | where the host stores the module's data (editable settings, notification codes, direct mail kinds `<code>/<kind>`); a module whose data is stored under another code names it (`new Manifest($name, $tables, code: …)`) |
| table | `^[a-z][a-z0-9_]{0,63}$`, listed in the manifest | start every table with the module name: a table another module or the core has is a startup error |
| screen key | `^[a-z][a-z0-9_]{1,61}$` (room for `_o`, `_i`) | the URL, the read right `<key>_o` and the write right `<key>_i`; start it with the module name |
| action right | the same rule | `MainModule`'s rights, `Permission`; start it with the module name |
| role | the same rule | `Role`; start it with the module name |
| route | a path of its own | method and path together are unique in the installation |
| job | `^[a-z0-9-]{1,60}$` | start it with the module name in dashes (`example-notes-retention`) |
| portal key | `^[a-z][a-z0-9]*(-[a-z0-9]+)*$`, 2–40 | the portal address `/<key>` and the action posts `/<key>/<action>` |
| notification | its code (`^[a-z][a-z0-9_]{0,39}$`, the module name) and event | the pair is unique in the installation |
| integration function | `<module name>.<name>`, `^[a-z][a-z0-9_]{1,39}\.[a-z][a-z0-9_]{1,59}$` | the owner module's own function; `core.…` is the core's |
| adapter provider | starts with the registering module's name (`example_notes.posters`) | the binding's `provider` |
| permission bundle, position type | `<module name>.<name>` | the rights admin's approval |
| own icon | `<module name>-<file>` (`example_notes-note`), the file `public/icons/<file>.svg` | the module name may not be the first part of a core icon's name (`person` is taken by `person-badge`) |

The host refuses a collision at startup and in the image build: a main module, screen, right, route, job, portal key,
notification code, kiosk or table that is already the core's or another module's. Pick names nobody else will:
the module name as the first part of every identifier does that. The development host runs the same check at
its start: the module in a real host ([dev-image.md](dev-image.md)).

## Words on the screen

The users' words are the institution's language (the example is Hungarian): the titles, labels, buttons, messages,
help chapters. The code, its comments and the identifiers are English. A text the user reads is written for the user
(„A jegyzet címe 1–120 karakter.”), never a class or table name.
