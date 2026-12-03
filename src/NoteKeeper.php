<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Auth\Actor;
use SchoolOs\ModuleApi\Auth\Permissions;
use SchoolOs\ModuleApi\Auth\RoleRule;
use SchoolOs\ModuleApi\Data\Database;

/**
 * The note keepers' role: the staff accounts listed in the module's own table `example_notes_keepers`, and those the
 * installation gave the module's action right {@see NotesModule::MODERATE} (through an approved bundle, a position…: the
 * host's one rule, read through the {@see Permissions} port). They see the Visszaigazolások screen and may get the
 * parents' acknowledgements as a notification. The own table is the module's own list, the right the installation's.
 */
final class NoteKeeper implements RoleRule
{
    /** @var ?list<int> the keepers, read once a request */
    private ?array $keepers = null;

    public function __construct(private readonly Database $db, private readonly Permissions $permissions)
    {
    }

    public function holds(Actor $actor): bool
    {
        $id = $actor->id();
        return $id !== null && in_array($id, $this->keepers(), true);
    }

    /** @return list<int> the keepers' account ids, in order */
    public function keepers(): array
    {
        if ($this->keepers === null) {
            $listed = array_map(static fn (array $row): int => is_numeric($row['account_id']) ? (int) $row['account_id'] : 0,
                $this->db->fetchAll('SELECT account_id FROM example_notes_keepers ORDER BY account_id'));
            $keepers = array_values(array_unique([...$listed, ...$this->permissions->holders(NotesModule::MODERATE)]));
            sort($keepers);
            $this->keepers = $keepers;
        }
        return $this->keepers;
    }
}
