<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SchoolOs\ModuleApi\Auth\Actor;
use SchoolOs\ModuleApi\Http\Page;
use SchoolOs\ModuleApi\Http\Responses;

/** Példamodul → Visszaigazolások: the screen of the note keepers' role (the handler checks the role, the menu shows it by it). */
final class AcknowledgementsPage implements RequestHandlerInterface
{
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly NoteKeeper $keeper,
        private readonly Actor $actor,
        private readonly Page $page,
        private readonly Responses $responses,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->keeper->holds($this->actor)) {
            return $this->responses->forbidden('Ezt a lapot a jegyzetfelelősök látják.');
        }
        return $this->page->render('Visszaigazolások', __DIR__.'/views/acknowledgements.php', ['counts' => $this->acknowledgements->counts()],
            styles: ['notes.css']);
    }
}
