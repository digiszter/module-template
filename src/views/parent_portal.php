<?php
// Példamodul on the parent portal: the notes meant for the parents, each with its acknowledgement.
/**
 * @var \SchoolOs\ModuleApi\View\View $view
 * @var list<array{id:int,title:string,for_parents:bool,created_at:string}> $notes
 * @var list<int> $acknowledged
 * @var list<string> $children
 */
?>
<header class="modulfej">
    <h1>Példamodul</h1>
    <p>A szülőknek szóló jegyzetek<?= $children === [] ? '' : ' ('.$view->e(implode(', ', $children)).')' ?>.</p>
</header>
<ul class="example-notes__list">
<?php foreach ($notes as $note): ?>
    <li>
        <span><?= $view->e($note['title']) ?></span>
<?php if (in_array($note['id'], $acknowledged, true)): ?>
        <span class="example-notes__done">Tudomásul véve</span>
<?php else: ?>
        <form method="post" action="/<?= $view->e(\SchoolOsExample\Notes\NotesModule::PORTAL_KEY) ?>/<?= $view->e(\SchoolOsExample\Notes\NotesParentPortal::ACKNOWLEDGE) ?>">
            <?= $view->csrfField() ?>
            <input type="hidden" name="jegyzet" value="<?= $view->e((string) $note['id']) ?>">
            <button type="submit" class="gomb">Tudomásul vettem</button>
        </form>
<?php endif; ?>
    </li>
<?php endforeach; ?>
</ul>
