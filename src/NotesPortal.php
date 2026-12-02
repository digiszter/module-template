<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Portal\Message;
use SchoolOs\ModuleApi\Portal\PortalHandler;
use SchoolOs\ModuleApi\Portal\PortalPage;
use SchoolOs\ModuleApi\Portal\Tile;
use SchoolOs\ModuleApi\Portal\Visitor;

/**
 * The example module on the student portal: a tile with the number of notes and a page listing them, read only. It
 * shows only while the module is switched on (the frame reads the portal modules of switched-on modules only).
 */
final class NotesPortal implements PortalHandler
{
    private const ICON = '<path d="M6 3.5h9l3 3v14H6z"/><path d="M9 10h6M9 13.5h6M9 17h4"/>';

    public function __construct(private readonly Notes $notes)
    {
    }

    public function concerns(Visitor $visitor): bool
    {
        return true;
    }

    public function tile(Visitor $visitor): Tile
    {
        $count = count($this->notes->all());
        return new Tile(NotesModule::MAIN_MODULE, $count === 0 ? 'Még nincs jegyzet.' : $count.' jegyzet', self::ICON);
    }

    public function page(Visitor $visitor): PortalPage
    {
        return new PortalPage(NotesModule::MAIN_MODULE, __DIR__.'/views/portal.php', ['notes' => $this->notes->all()]);
    }

    public function action(Visitor $visitor, string $action, array $input): ?Message
    {
        return null;
    }
}
