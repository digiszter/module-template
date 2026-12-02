<?php

declare(strict_types=1);

use SchoolOs\ModuleApi\Data\Database;
use SchoolOsExample\Notes\Notes;
use SchoolOsExample\Notes\NotesModule;

/**
 * The module's rows in the development host's synthetic school (`bin/dev up` on a fresh database, `bin/dev sample` again):
 * a few notes, one of them for the parents, and the organiser as a note keeper. The host loads this file and gives it
 * the school already written ({@see SampleSchoolContext}); the module's own classes come from its container, as the host
 * builds them, and write through the module's ports: no mail, no notification. Synthetic data only.
 */
return new class extends SampleSchoolModule {
    /** [title, for the parents, school days before today] */
    private const NOTES = [
        ['Tanévnyitó a tornateremben', false, -10],
        ['Szülői értekezlet a 9. évfolyamnak', true, -6],
        ['Őszi kirándulás: indulás a főbejárattól', false, -2],
    ];

    public function values(): array
    {
        return ['példamodul' => array_column(self::NOTES, 0)];
    }

    public function load(SampleSchoolContext $c): void
    {
        $container = $c->container(new NotesModule());
        $notes = $container->get(Notes::class);
        $db = $container->get(Database::class);
        assert($notes instanceof Notes && $db instanceof Database);
        foreach (self::NOTES as [$title, $forParents, $day]) {
            $notes->add($title, new DateTimeImmutable($c->schoolDay($day).' 09:00'), $forParents);
        }
        $keeper = $c->account($c->plan['actors']['organiser']);
        if ($keeper > 0) {
            $db->execute('INSERT INTO example_notes_keepers (account_id) VALUES (?)', [$keeper]);
        }
        $c->say(count(self::NOTES).' jegyzet, 1 jegyzetkezelő');
    }
};
