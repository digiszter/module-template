<?php
// Példamodul → Visszaigazolások: how many parents acknowledged each note meant for them.
/**
 * @var \SchoolOs\ModuleApi\View\View $view
 * @var list<array{title:string,count:int}> $counts
 */
?>
<?php if ($counts === []): ?>
    <p class="example-notes__empty">Még nincs szülőknek szóló jegyzet.</p>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table data-table--cards">
            <thead><tr><th>Jegyzet</th><th>Visszaigazolás</th></tr></thead>
            <tbody>
<?php foreach ($counts as $row): ?>
                <tr><td class="cell-title"><?= $view->e($row['title']) ?></td><td data-label="Visszaigazolás"><?= $view->e((string) $row['count']) ?> szülő</td></tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
