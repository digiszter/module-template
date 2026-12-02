<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Data\Database;

/** The module's notes: its own table, `example_notes`. */
final class Notes
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Every note, the newest first; with `$forParents` only those meant for the parents.
     *
     * @return list<array{id:int,title:string,for_parents:bool,created_at:string}>
     */
    public function all(bool $forParents = false): array
    {
        return array_map(static fn (array $row): array => [
            'id' => is_numeric($row['id']) ? (int) $row['id'] : 0,
            'title' => is_scalar($row['title']) ? (string) $row['title'] : '',
            'for_parents' => is_numeric($row['for_parents']) && (int) $row['for_parents'] === 1,
            'created_at' => is_scalar($row['created_at']) ? (string) $row['created_at'] : '',
        ], $this->db->fetchAll('SELECT id, title, for_parents, created_at FROM example_notes'.($forParents ? ' WHERE for_parents = 1' : '')
            .' ORDER BY created_at DESC, id DESC'));
    }

    /** @return ?array{id:int,title:string,for_parents:bool,created_at:string} */
    public function find(int $id): ?array
    {
        foreach ($this->all() as $note) {
            if ($note['id'] === $id) {
                return $note;
            }
        }
        return null;
    }

    public function add(string $title, \DateTimeImmutable $at, bool $forParents = false): int
    {
        $this->db->execute('INSERT INTO example_notes (title, for_parents, created_at) VALUES (?, ?, ?)',
            [$title, $forParents ? 1 : 0, $at->format('Y-m-d H:i:s')]);
        return $this->db->lastInsertId();
    }

    /** Deletes the notes made before the moment (and their acknowledgements); returns how many notes. */
    public function deleteOlderThan(\DateTimeImmutable $before): int
    {
        return $this->db->transaction(function () use ($before): int {
            $this->db->execute('DELETE FROM example_notes_acks WHERE note_id IN (SELECT id FROM example_notes WHERE created_at < ?)',
                [$before->format('Y-m-d H:i:s')]);
            return $this->db->execute('DELETE FROM example_notes WHERE created_at < ?', [$before->format('Y-m-d H:i:s')]);
        });
    }
}
