<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Data\Database;
use SchoolOs\ModuleApi\Notification\Letter;
use SchoolOs\ModuleApi\Notification\StaffNotifier;

/**
 * The parents' acknowledgements of the notes meant for them (`example_notes_acks`): one per note and parent; the
 * keepers get a staff notification of each, queued in the same transaction (it goes only if the acknowledgement is
 * stored).
 */
final class Acknowledgements
{
    public function __construct(
        private readonly Database $db,
        private readonly Notes $notes,
        private readonly NoteKeeper $keepers,
        private readonly StaffNotifier $notifier,
    ) {
    }

    /**
     * The note ids a parent acknowledged.
     *
     * @return list<int>
     */
    public function ofParent(int $parentId): array
    {
        return array_map(static fn (array $row): int => is_numeric($row['note_id']) ? (int) $row['note_id'] : 0,
            $this->db->fetchAll('SELECT note_id FROM example_notes_acks WHERE parent_id = ? ORDER BY note_id', [$parentId]));
    }

    /**
     * How many parents acknowledged each note meant for the parents, the newest note first.
     *
     * @return list<array{title:string,count:int}>
     */
    public function counts(): array
    {
        $counts = [];
        foreach ($this->db->fetchAll('SELECT note_id, COUNT(*) AS n FROM example_notes_acks GROUP BY note_id') as $row) {
            $counts[is_numeric($row['note_id']) ? (int) $row['note_id'] : 0] = is_numeric($row['n']) ? (int) $row['n'] : 0;
        }
        return array_map(static fn (array $note): array => ['title' => $note['title'], 'count' => $counts[$note['id']] ?? 0],
            $this->notes->all(forParents: true));
    }

    /**
     * A parent acknowledges a note meant for the parents. False: no such note, or acknowledged already (nothing sent).
     */
    public function acknowledge(int $noteId, int $parentId, string $parentName, \DateTimeImmutable $at): bool
    {
        $note = $this->notes->find($noteId);
        if ($note === null || !$note['for_parents'] || in_array($noteId, $this->ofParent($parentId), true)) {
            return false;
        }
        $this->db->transaction(function () use ($note, $parentId, $parentName, $at): void {
            $this->db->execute('INSERT INTO example_notes_acks (note_id, parent_id, created_at) VALUES (?, ?, ?)',
                [$note['id'], $parentId, $at->format('Y-m-d H:i:s')]);
            // the subject is plain text; only the body is a template
            $letter = new Letter('Szülői visszaigazolás: '.$note['title'], '{parent} tudomásul vette a jegyzetet: **{title}**.',
                ['title' => $note['title'], 'parent' => $parentName], '/'.NotesModule::ACKS_SCREEN);
            foreach ($this->keepers->keepers() as $accountId) {
                $this->notifier->notify(NotesModule::NAME, NotesModule::ACK_EVENT, $accountId, $letter);
            }
        });
        return true;
    }
}
