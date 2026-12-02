# Screens, views and the users' surfaces

> SDK: module-api 2.2, module-testkit 2.2

A module's screens live in the host's frame and look like every other screen: the host gives the menu, the header,
the title bar, the stylesheets, htmx, the toasts and the dialog. The module brings the page's content, its fragments
and, where needed, a small stylesheet of its own. The live catalogue of the frame's components (buttons, tables,
forms, cards, tabs, dialogs, icons) is the host's style guide page, `/styleguide`, on the development host (not
released yet, [dev-host.md](dev-host.md)): use what it shows before writing your own CSS.

## A screen

```php
final class NotesPage implements RequestHandlerInterface
{
    public function __construct(private readonly Notes $notes, private readonly Actor $actor, private readonly Page $page)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->page->render('Jegyzetek', __DIR__.'/views/notes.php', [
            'notes' => $this->notes->all(),
            'canWrite' => $this->actor->can(NotesModule::SCREEN.'_i'),
        ], styles: ['notes.css'], scripts: [Page::HTMX]);
    }
}
```

- A handler reads, a service class (`Notes`) holds the SQL and the rules; the handler has no SQL.
- The route decides who may open it: `Route::get('/x', XPage::class)->screen('x')` needs the screen's read right; a
  write needs its write right too: `Route::post('/x', XCreate::class)->screen('x')->requires('x_i')`. The host checks
  both before the handler runs. What a page shows to whom (a form for the writers only) is the handler's
  `Actor::can()`; the route still guards the write.
- `Page::HTMX` loads the host's htmx; `Page::SPREADSHEET_DOWNLOAD` and `SPREADSHEET_UPLOAD` its spreadsheet scripts. A
  module brings no other library: no jQuery, no Alpine, no bundler.

## Views

A view is a PHP template of the module (`src/views/`), given the `data` keys as variables and `$view`
(`SchoolOs\ModuleApi\View\View`). Its header says so, for the reader and the analysers:

```php
<?php
/**
 * @var \SchoolOs\ModuleApi\View\View $view
 * @var list<array{id:int,title:string}> $notes
 */
?>
<td class="cell-title"><?= $view->e($note['title']) ?></td>
```

**Every output is escaped.** A value from the caller is unknown text: `$view->e()`; a number `(int)`; a free text a
person wrote (a comment, a description) `$view->text()` (escaped, links clickable, line breaks kept) or
`$view->line()` (one line). Ready HTML comes only from `$view`'s own helpers: `icon()`, `csrfField()`, `heading()`,
`template()` (a settings text template with values), `userPicker()`, `roomPicker()`, `locationPicker()`. No
`nl2br()`, no `white-space: pre-line` for user text.

## htmx: fragments, not JSON

The screens work with htmx: a list, a form and a confirmation come from the server as ready HTML fragments
(`src/views/parts/*`), the markup's `hx-get`/`hx-post`/`hx-delete` says what to ask and where to put it.

```html
<form hx-post="/example_notes" hx-target="#example-notes">
    <?= $view->csrfField() ?>
    …
    <button type="submit" class="button button--primary"><?= $view->icon('plus-circle') ?> Mentés</button>
</form>
```

The handler answers with `Responses::fragment()` (the new section) and a toast; wrong input is an `InvalidInput`
(422, an error toast, nothing swapped: the form keeps what was typed). The example's „Új jegyzet” form is this pattern
(`NoteCreate`, `views/parts/section.php`).

- **Short forms and confirmations go into the frame's dialog**: a button with `hx-get="/x/form/5"
  hx-target="#dg-modal-content"` opens what it gets in the dialog; an empty answer (after a successful save) closes it.
  After a save elsewhere, answer `Responses::event($response, Responses::LIST_CHANGED)` and let the list reload itself
  (`hx-trigger="dg:list-changed from:body"`).
- **A long form, or one with several parts, gets a page of its own** with a „Vissza a listához” button.
- A slow request needs nothing: a click or submit running longer than 400 ms disables its button and shows a spinner
  by itself.
- htmx events bubble: in an `hx-on::after-request` of a form, branch on `event.detail.pathInfo.requestPath`.

## Buttons

The colour says the role (the host's style guide shows them):

| Class | For |
|---|---|
| `.button--primary` | the screen's one main action: „Új …” in the title bar, „Mentés” at the bottom of a form |
| `.button` | everything secondary: a download, „Mégsem”, „Vissza a listához” |
| `.button--plain` | a table row's icon-only actions (with `title` and `aria-label`), a dialog's × |
| `.button--warning` | a save with a consequence to acknowledge („Igen, így …”) |
| `.button--danger` | only the confirmation of an irreversible action (delete, merge, close); in a row the delete is a plain bin icon, the red comes in the confirmation |

At most one main button in a title bar. A selected state (a year, a view) is a `.segmented` row of links with
`aria-current="page"`, not a button colour. Labels: „Új <noun>”, „Mentés”, „Excel”, „PDF”; a confirmation „Igen,
<verb>” („Igen, törlöm”).

## Lists and tables

A list is a table that turns into cards on a phone:

```html
<div class="table-wrap">
    <table class="data-table data-table--cards">
        <thead><tr><th>Jegyzet</th><th>Létrehozva</th></tr></thead>
        <tbody><tr><td class="cell-title">…</td><td data-label="Létrehozva">…</td></tr></tbody>
    </table>
</div>
```

The first cell is the card's title (`cell-title`), the others carry their column's name in `data-label`. An empty
list says so in words („Még nincs jegyzet.”). Every screen works at 390 px and at desktop width: check both.

## The module's own stylesheet

`public/notes.css` is published as `/assets/modules/<name>/notes.css` and loaded by `styles: ['notes.css']`. Prefix
every class with the module (`example-notes__form`), use the frame's variables (`var(--text-muted)`), never fixed
colours: the frame has a light and a dark theme. A module's files may be CSS, JS, images and fonts only; no PHP, no
hidden files, no links.

## Icons

A menu or screen icon is the host's (`bi-journal-text`: the Bootstrap Icons names the host's sprite carries) or the
module's own: `<module name>-<file>` for `public/icons/<file>.svg`. An own icon is a plain drawing (`svg`, `g`, `path`,
`circle`, `ellipse`, `rect`, `line`, `polyline`, `polygon`, `title`; no script, style, link, `use` or entity) without a
colour of its own: the frame fills it with `currentColor`. In a view: `$view->icon('plus-circle')`.

## The portals

A student or parent portal module has a tile and a page (`PortalHandler`: `concerns(Visitor)`, `tile()`, `page()`,
`action()`). The page's template gets the portal's frame (its own palette, the „Kezdőlap” button, the message of the
last action): its header is `<header class="modulfej">`, its buttons `.gomb`. An action is a form posting to
`/<portal key>/<action>` with `$view->csrfField()`; `action()` answers with a `Message` (shown on the page) or null.
`concerns()` false hides the tile and sends the visitor back to the start page. The module's portal stylesheet comes
from `portalStylesheet('portal.css')`.

## Help chapters

Every screen the staff use has a help chapter in `docs/help/*.md`, written for the users in their words (what they
see and do, not tables or classes). The header:

```markdown
---
title: Példamodul – jegyzetek
slug: peldamodul-jegyzetek
part: Szervezés és ügyintézés
order: 990
summary: Egy szintetikus modulcsomag mintafejezete: a jegyzetek listája.
screens: example_notes
---
```

`screens` binds the chapter to the screen (the header's question mark opens it); `restricted: yes` shows a chapter only
to those who can open one of its screens (the work of a role, not every teacher's business). Never write the
institution's own host names or addresses into a chapter. When a screen changes, its chapter changes in the same pull
request.

## Checking a screen

The unit tests render the views with the test kit (`RenderedPage`, `TestView`, `TestResponses`: [testing.md](testing.md));
what they cannot see (the layout at 390 px and at desktop width, the dialog, the dark theme, a role's menu) you check
in the development host with a browser (once it is released), as each role: a user with the right, one without, one with only the read right.
