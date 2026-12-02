<?php
// Példamodul → Jegyzetek: the notes, the newest first, and the „Új jegyzet” form for those who may write (the page frame
// adds the title bar). The form posts with htmx; the answer replaces the section (an empty form and the new list).
/**
 * @var \SchoolOs\ModuleApi\View\View $view
 * @var list<array{id:int,title:string,for_parents:bool,created_at:string}> $notes
 * @var bool $canWrite
 */
?>
<section id="example-notes">
<?php include __DIR__.'/parts/section.php'; ?>
</section>
