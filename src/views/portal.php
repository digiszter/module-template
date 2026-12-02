<?php
// Példamodul on the student portal: the notes, the newest first.
/**
 * @var \SchoolOs\ModuleApi\View\View $view
 * @var list<array{id:int,title:string,created_at:string}> $notes
 */
?>
<header class="modulfej">
    <h1>Példamodul</h1>
    <p>Egy külön Composer-csomagként telepített minta modul jegyzetei.</p>
</header>
<?php if ($notes === []): ?>
<p class="example-notes__empty">Még nincs jegyzet.</p>
<?php else: ?>
<ul class="example-notes__list">
<?php foreach ($notes as $note): ?>
    <li><?= $view->e($note['title']) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
