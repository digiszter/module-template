<?php
// Példamodul → Jegyzetek: the page's section (the page's part and the answer of a new note).
/**
 * @var \SchoolOs\ModuleApi\View\View $view
 * @var list<array{id:int,title:string,for_parents:bool,created_at:string}> $notes
 * @var bool $canWrite
 */
?>
<?php if ($canWrite): ?>
<form class="example-notes__form" hx-post="/example_notes" hx-target="#example-notes">
    <?= $view->csrfField() ?>
    <label class="example-notes__title">Új jegyzet
        <input type="text" name="title" maxlength="120" required>
    </label>
    <label class="example-notes__check"><input type="checkbox" name="for_parents" value="1"> A szülőknek is</label>
    <button type="submit" class="button button--primary"><?= $view->icon('plus-circle') ?> Mentés</button>
</form>
<?php endif; ?>
<?php if ($notes === []): ?>
<p class="example-notes__empty">Még nincs jegyzet.</p>
<?php else: ?>
<div class="table-wrap">
    <table class="data-table data-table--cards">
        <thead><tr><th>Jegyzet</th><th>Szülőknek</th><th>Létrehozva</th></tr></thead>
        <tbody>
<?php foreach ($notes as $note): ?>
            <tr>
                <td class="cell-title"><?= $view->e($note['title']) ?></td>
                <td data-label="Szülőknek"><?= $note['for_parents'] ? 'igen' : 'nem' ?></td>
                <td data-label="Létrehozva"><?= $view->e($note['created_at']) ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
