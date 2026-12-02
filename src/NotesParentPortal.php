<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use Psr\Clock\ClockInterface;
use SchoolOs\ModuleApi\Portal\Message;
use SchoolOs\ModuleApi\Portal\ParentPortalHandler;
use SchoolOs\ModuleApi\Portal\ParentVisitor;
use SchoolOs\ModuleApi\Portal\PortalPage;
use SchoolOs\ModuleApi\Portal\Tile;

/**
 * The example module on the parent portal: the notes meant for the parents, each with a „Tudomásul vettem” button. It
 * concerns a parent while there is such a note; the tile counts the ones they have not acknowledged yet.
 */
final class NotesParentPortal implements ParentPortalHandler
{
    /** The action of the „Tudomásul vettem” button: POST /peldamodul/tudomasul. */
    public const ACKNOWLEDGE = 'tudomasul';

    private const ICON = '<path d="M6 3.5h9l3 3v14H6z"/><path d="m9 13 2 2 4-4"/>';

    public function __construct(
        private readonly Notes $notes,
        private readonly Acknowledgements $acknowledgements,
        private readonly ClockInterface $clock,
    ) {
    }

    public function concerns(ParentVisitor $visitor): bool
    {
        return $this->notes->all(forParents: true) !== [];
    }

    public function tile(ParentVisitor $visitor): Tile
    {
        $open = count(array_diff(array_column($this->notes->all(forParents: true), 'id'), $this->acknowledgements->ofParent($visitor->id)));
        return new Tile(NotesModule::MAIN_MODULE, $open === 0 ? 'Minden jegyzetet tudomásul vett.' : $open.' új jegyzet', self::ICON, attention: $open > 0);
    }

    public function page(ParentVisitor $visitor): PortalPage
    {
        return new PortalPage(NotesModule::MAIN_MODULE, __DIR__.'/views/parent_portal.php', [
            'notes' => $this->notes->all(forParents: true),
            'acknowledged' => $this->acknowledgements->ofParent($visitor->id),
            'children' => array_map(static fn ($child): string => $child->name.' ('.$child->classLabel.')', $visitor->children),
        ]);
    }

    public function action(ParentVisitor $visitor, string $action, array $input): ?Message
    {
        if ($action !== self::ACKNOWLEDGE) {
            return null;
        }
        $noteId = is_numeric($input['jegyzet'] ?? null) ? (int) $input['jegyzet'] : 0;
        return $this->acknowledgements->acknowledge($noteId, $visitor->id, $visitor->name, $this->clock->now())
            ? new Message(true, 'Köszönjük, rögzítettük, hogy tudomásul vette.')
            : new Message(false, 'Ezt a jegyzetet nem lehet tudomásul venni (már megtette, vagy nincs ilyen).');
    }
}
