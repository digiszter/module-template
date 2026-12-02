<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SchoolOs\ModuleApi\Auth\Actor;
use SchoolOs\ModuleApi\Http\Page;

/**
 * Példamodul → Jegyzetek: the notes in the staff application (its route needs the screen's read right). Who holds the
 * screen's write right (`example_notes_i`) gets the „Új jegyzet” form too ({@see NoteCreate}).
 */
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
