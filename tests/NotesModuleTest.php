<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes\Tests;

use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use SchoolOs\ModuleApi\InvalidInput;
use SchoolOs\ModuleApi\Portal\Child;
use SchoolOs\ModuleApi\Portal\ParentVisitor;
use SchoolOs\ModuleApi\Portal\Visitor;
use SchoolOs\ModuleTestkit\BoundaryCheck;
use SchoolOs\ModuleTestkit\FakeActor;
use SchoolOs\ModuleTestkit\FakePermissions;
use SchoolOs\ModuleTestkit\FakeSettings;
use SchoolOs\ModuleTestkit\FrozenClock;
use SchoolOs\ModuleTestkit\PdoDatabase;
use SchoolOs\ModuleTestkit\RecordingNotifier;
use SchoolOs\ModuleTestkit\RecordingRegistrar;
use SchoolOs\ModuleTestkit\RenderedPage;
use SchoolOs\ModuleTestkit\TestResponses;
use SchoolOs\ModuleTestkit\TestView;
use SchoolOsExample\Notes\Acknowledgements;
use SchoolOsExample\Notes\AcknowledgementsPage;
use SchoolOsExample\Notes\NoteCreate;
use SchoolOsExample\Notes\NoteKeeper;
use SchoolOsExample\Notes\Notes;
use SchoolOsExample\Notes\NotesModule;
use SchoolOsExample\Notes\NotesPage;
use SchoolOsExample\Notes\NotesParentPortal;
use SchoolOsExample\Notes\NotesPortal;
use SchoolOsExample\Notes\NotesRetention;

/** The example module on its own, with the test kit's fakes: no host, no MySQL. */
final class NotesModuleTest extends TestCase
{
    private PdoDatabase $db;

    private Notes $notes;

    protected function setUp(): void
    {
        $this->db = PdoDatabase::sqlite();
        // its migrations' tables, in SQLite
        $this->db->execute('CREATE TABLE example_notes (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, for_parents INTEGER NOT NULL DEFAULT 0, external_key TEXT UNIQUE, created_at TEXT NOT NULL)');
        $this->db->execute('CREATE TABLE example_notes_keepers (account_id INTEGER PRIMARY KEY)');
        $this->db->execute('CREATE TABLE example_notes_acks (note_id INTEGER NOT NULL, parent_id INTEGER NOT NULL, created_at TEXT NOT NULL, PRIMARY KEY (note_id, parent_id))');
        $this->notes = new Notes($this->db);
    }

    public function testItRegistersItsScreensRoutesPortalsRoleNotificationSettingAndJob(): void
    {
        $registered = RecordingRegistrar::of(new NotesModule());

        $this->assertSame(['Példamodul'], array_map(static fn ($m): string => $m->name, $registered->mainModules));
        $this->assertSame([['example_notes', null], ['example_notes_acks', 'example_notes_keeper']],
            array_map(static fn ($s): array => [$s->key, $s->role], $registered->mainModules[0]->screens));
        $this->assertSame([['GET', '/example_notes', ['example_notes_o']], ['POST', '/example_notes', ['example_notes_o', 'example_notes_i']],
            ['GET', '/example_notes_acks', []]],
            array_map(static fn ($r): array => [$r->method, $r->path, $r->neededRights()], $registered->routes));
        $this->assertSame(['peldamodul'], array_map(static fn ($p): string => $p->key, $registered->studentPortalModules));
        $this->assertSame([['peldamodul', NotesParentPortal::class]], array_map(static fn ($p): array => [$p->key, $p->handler], $registered->parentPortalModules));
        $this->assertSame(['portal.css'], $registered->portalStylesheets, 'its look on both portals');
        $this->assertSame([['example_notes_keeper', NoteKeeper::class]], array_map(static fn ($r): array => [$r->key, $r->rule], $registered->roles));
        $this->assertSame([['example_notes', 'parent_ack', 'example_notes_keeper']],
            array_map(static fn ($n): array => [$n->code, $n->event, $n->role], $registered->notifications));
        $this->assertSame(365, $registered->settings['retention_days']->default);
        $this->assertTrue($registered->jobs[0]->dataLifecycle);
        $this->assertSame(['example_notes.note_feed'], array_map(static fn ($f): string => $f->id, $registered->integrationFunctions));
        $this->assertSame([
            'example_notes.sample_feed',
            'example_notes.http_feed',
            // template:adapter-begin
            'example_notes.posters',
            // template:adapter-end
        ], array_map(static fn ($a): string => $a->provider, $registered->integrationAdapters));
    }

    public function testItProposesItsOwnRightsAndGrantsNothing(): void
    {
        $registered = RecordingRegistrar::of(new NotesModule());

        $this->assertSame([], $registered->ownRightProblems(NotesModule::NAME), 'the host would start it');
        $this->assertSame(['example_notes_o', 'example_notes_i', 'example_notes_moderate'], $registered->ownRights(),
            'the role screen has no right; the action right is its own');
        $this->assertSame(['example_notes.reader' => 1, 'example_notes.keeper' => 2],
            array_map(static fn ($b): int => $b->version, $registered->permissionBundles));
        $this->assertTrue($registered->permissions[NotesModule::MODERATE]->sensitive, 'never passed to a substitute');
        $this->assertSame(['example_notes.coordinator', 'school.secretary'], $registered->permissionBundles['example_notes.keeper']->positions);
        $this->assertSame(2, $registered->positionTypes['example_notes.coordinator']->maxHolders);
    }

    /** A registrar without the optional declarations (an older host's): the module registers the rest and offers nothing. */
    public function testItRegistersWithARegistrarWithoutTheDeclarations(): void
    {
        $registrar = $this->createMock(\SchoolOs\ModuleApi\Registrar::class);
        $registrar->expects($this->once())->method('mainModule');
        (new NotesModule())->register($registrar);
    }

    public function testTheHostWouldRefuseAForeignRightOrNamespace(): void
    {
        $registered = new RecordingRegistrar();
        (new NotesModule())->register($registered);
        $registered->permissionBundle(new \SchoolOs\ModuleApi\Auth\PermissionBundle('other_module.admin', 1, 'Idegen', ['core_accounts_i'], positions: ['other_module.boss']));
        $registered->permission(new \SchoolOs\ModuleApi\Auth\Permission('szin_tervezes_i', sensitive: true));

        $this->assertSame([
            'permission bundle other_module.admin is not in the namespace example_notes.…',
            'permission bundle other_module.admin lists core_accounts_i, not the module\'s own right',
            'permission bundle other_module.admin names the position type other_module.boss, neither school.… nor its own',
            'declared right szin_tervezes_i is not the module\'s own',
        ], $registered->ownRightProblems(NotesModule::NAME));
    }

    public function testTheKeepersRoleHoldsForTheListedAccountsOnly(): void
    {
        $this->db->execute('INSERT INTO example_notes_keepers (account_id) VALUES (7)');
        $rule = new NoteKeeper($this->db, new FakePermissions());

        $this->assertTrue($rule->holds(new FakeActor(7, 'Minta Tanár')));
        $this->assertFalse($rule->holds(new FakeActor(8, 'Másik Tanár')));
        $this->assertFalse($rule->holds(FakeActor::nobody()));
    }

    public function testAKeeperIsAlsoWhoeverTheInstallationGaveTheActionRight(): void
    {
        $this->db->execute('INSERT INTO example_notes_keepers (account_id) VALUES (7)');
        $own = RecordingRegistrar::of(new NotesModule())->ownRights();
        // the institution's right counts; a unit's right or another module's right does not
        $permissions = (new FakePermissions($own))->grant(9, NotesModule::MODERATE)->grant(10, NotesModule::MODERATE, unit: 3)->grant(11, 'szin_tervezes_i');
        $rule = new NoteKeeper($this->db, $permissions);

        $this->assertSame([7, 9], $rule->keepers());
        $this->assertTrue($rule->holds(new FakeActor(9)));
        $this->assertFalse($rule->holds(new FakeActor(10)), 'a unit\'s right is not the institution\'s');
        $this->assertFalse($permissions->allows(11, 'szin_tervezes_i'), 'another module\'s right is never held');
        $this->assertSame([3], $permissions->units(10, NotesModule::MODERATE));
    }

    public function testAParentAcknowledgesANoteOnceAndTheKeepersAreNotified(): void
    {
        $this->db->execute('INSERT INTO example_notes_keepers (account_id) VALUES (7), (9)');
        $this->notes->add('Minta jegyzet a diákoknak', new \DateTimeImmutable('2026-11-01 08:00'));
        $note = $this->notes->add('Minta <jegyzet> a szülőknek', new \DateTimeImmutable('2026-11-02 08:00'), forParents: true);
        $notifier = new RecordingNotifier();
        $portal = $this->parentPortal($notifier);
        $parent = new ParentVisitor(41, 'Minta Szülő', 'minta.szulo@example.org', children: [new Child('72000000001', 'Minta Diák', '9.A', 9)]);

        $this->assertTrue($portal->concerns($parent));
        $tile = $portal->tile($parent);
        $this->assertSame(['1 új jegyzet', true], [$tile->status, $tile->attention]);
        $page = $portal->page($parent);
        $html = (new TestView())->render($page->template, $page->data);
        $this->assertStringContainsString('Minta &lt;jegyzet&gt; a szülőknek', $html, 'escaped');
        $this->assertStringNotContainsString('a diákoknak', $html, 'only the notes meant for the parents');
        $this->assertStringContainsString('Minta Diák (9.A)', $html, 'the children from the visitor');
        $this->assertStringContainsString('action="/peldamodul/tudomasul"', $html);

        $this->assertTrue($this->acknowledged($portal, $parent, (string) $note));
        $this->assertSame([[NotesModule::NAME, 'parent_ack', 7], [NotesModule::NAME, 'parent_ack', 9]],
            array_map(static fn (array $sent): array => [$sent['code'], $sent['event'], $sent['account']], $notifier->sent), 'every keeper');
        $this->assertSame('Szülői visszaigazolás: Minta <jegyzet> a szülőknek', $notifier->sent[0]['letter']->subject, 'plain text, not a template');
        $this->assertSame(['title' => 'Minta <jegyzet> a szülőknek', 'parent' => 'Minta Szülő'], $notifier->sent[0]['letter']->values);
        $this->assertFalse($this->acknowledged($portal, $parent, (string) $note), 'once');
        $this->assertFalse($this->acknowledged($portal, $parent, '1'), 'not a note for the parents');
        $this->assertNull($portal->action($parent, 'mas', []));
        $this->assertCount(2, $notifier->sent, 'nothing more sent');
        $this->assertSame('Minden jegyzetet tudomásul vett.', $portal->tile($parent)->status);
    }

    public function testWithoutANoteForTheParentsItDoesNotConcernThem(): void
    {
        $this->notes->add('Minta jegyzet a diákoknak', new \DateTimeImmutable());

        $this->assertFalse($this->parentPortal(new RecordingNotifier())->concerns(new ParentVisitor(41, 'Minta Szülő', 'minta.szulo@example.org')));
    }

    public function testTheAcknowledgementsScreenIsTheKeepersOnly(): void
    {
        $this->db->execute('INSERT INTO example_notes_keepers (account_id) VALUES (7)');
        $note = $this->notes->add('Minta jegyzet a szülőknek', new \DateTimeImmutable(), forParents: true);
        $this->db->execute('INSERT INTO example_notes_acks (note_id, parent_id, created_at) VALUES (?, 41, ?), (?, 42, ?)', [$note, '2026-11-02', $note, '2026-11-03']);
        $page = new RenderedPage();
        $acks = new Acknowledgements($this->db, $this->notes, new NoteKeeper($this->db, new FakePermissions()), new RecordingNotifier());

        $shown = (new AcknowledgementsPage($acks, new NoteKeeper($this->db, new FakePermissions()), new FakeActor(7), $page, new TestResponses()))->handle(new ServerRequest('GET', '/example_notes_acks'));
        $denied = (new AcknowledgementsPage($acks, new NoteKeeper($this->db, new FakePermissions()), new FakeActor(8), $page, new TestResponses()))->handle(new ServerRequest('GET', '/example_notes_acks'));

        $this->assertSame(200, $shown->getStatusCode());
        $this->assertStringContainsString('2 szülő', (string) $shown->getBody());
        $this->assertSame(403, $denied->getStatusCode());
    }

    public function testItsScreenListsTheNotes(): void
    {
        $this->notes->add('Minta <jegyzet>', new \DateTimeImmutable('2026-01-02 08:00'));
        $page = new RenderedPage();

        $response = (new NotesPage($this->notes, new FakeActor(1, 'Minta Olvasó', ['example_notes_o']), $page))->handle(new ServerRequest('GET', '/example_notes'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Minta &lt;jegyzet&gt;', (string) $response->getBody(), 'escaped');
        $this->assertStringNotContainsString('hx-post', (string) $response->getBody(), 'a reader gets no form');
        $this->assertSame(['Jegyzetek', ['notes.css']], [$page->title, $page->styles]);
    }

    public function testAWriterGetsTheFormAndANewNoteJoinsTheList(): void
    {
        $page = new RenderedPage();
        $body = (string) (new NotesPage($this->notes, new FakeActor(1, 'Minta Író', ['example_notes_o', 'example_notes_i']), $page))
            ->handle(new ServerRequest('GET', '/example_notes'))->getBody();
        $this->assertStringContainsString('hx-post="/example_notes"', $body);
        $this->assertStringContainsString('Még nincs jegyzet.', $body);

        $create = new NoteCreate($this->notes, new TestResponses(), new FrozenClock(new \DateTimeImmutable('2026-01-05 10:00')));
        $response = $create->handle((new ServerRequest('POST', '/example_notes'))->withParsedBody(['title' => '  Szülői értekezlet  ', 'for_parents' => '1']));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Szülői értekezlet', (string) $response->getBody(), 'the new list, trimmed');
        $this->assertSame(['dg:toast' => ['type' => 'ok', 'text' => 'A jegyzet elkészült.']], json_decode($response->getHeaderLine('HX-Trigger'), true));
        $this->assertSame([['Szülői értekezlet', true, '2026-01-05 10:00:00']],
            array_map(static fn (array $n): array => [$n['title'], $n['for_parents'], $n['created_at']], $this->notes->all()));
    }

    public function testAnEmptyOrTooLongTitleIsRefusedInTheUsersWords(): void
    {
        $create = new NoteCreate($this->notes, new TestResponses(), new FrozenClock(new \DateTimeImmutable('2026-01-05 10:00')));
        foreach (['   ', str_repeat('x', 121)] as $title) {
            try {
                $create->handle((new ServerRequest('POST', '/example_notes'))->withParsedBody(['title' => $title]));
                $this->fail('accepted: '.$title);
            } catch (InvalidInput $e) {
                $this->assertSame('A jegyzet címe 1–120 karakter.', $e->getMessage());
            }
        }
        $this->assertSame([], $this->notes->all(), 'nothing written');
    }

    public function testItsPortalTileCountsTheNotes(): void
    {
        $portal = new NotesPortal($this->notes);
        $visitor = new Visitor('72000000001', 'Minta Diák', 'minta.diak@example.org');

        $this->assertSame('Még nincs jegyzet.', $portal->tile($visitor)->status);
        $this->notes->add('Minta', new \DateTimeImmutable());
        $this->assertSame('1 jegyzet', $portal->tile($visitor)->status);
    }

    public function testTheRetentionJobDeletesTheOldNotesOnly(): void
    {
        $this->notes->add('Régi', new \DateTimeImmutable('2020-01-01 08:00'));
        $this->notes->add('Új', new \DateTimeImmutable('2026-11-01 08:00'));
        $job = new NotesRetention($this->notes, FakeSettings::of(new NotesModule(), ['retention_days' => 30]));

        $this->assertSame('1 jegyzet törölve', $job->run(new \DateTimeImmutable('2026-11-20 03:15')));
        $this->assertSame(['Új'], array_column($this->notes->all(), 'title'));
    }

    public function testTheRetentionJobDeletesAnOldNotesAcknowledgementsToo(): void
    {
        $old = $this->notes->add('Régi', new \DateTimeImmutable('2020-01-01 08:00'), forParents: true);
        $this->db->execute('INSERT INTO example_notes_acks (note_id, parent_id, created_at) VALUES (?, 41, ?)', [$old, '2020-01-02']);

        $this->assertSame(1, $this->notes->deleteOlderThan(new \DateTimeImmutable('2026-01-01')));
        $this->assertSame([], $this->db->fetchAll('SELECT * FROM example_notes_acks'));
    }

    public function testItKeepsTheModuleBoundary(): void
    {
        $this->assertSame([], BoundaryCheck::package(dirname(__DIR__)));
    }

    /** The „Tudomásul vettem” button's action: whether it succeeded (null: no message). */
    private function acknowledged(NotesParentPortal $portal, ParentVisitor $parent, string $note): ?bool
    {
        return $portal->action($parent, NotesParentPortal::ACKNOWLEDGE, ['jegyzet' => $note])?->success;
    }

    private function parentPortal(RecordingNotifier $notifier): NotesParentPortal
    {
        $acknowledgements = new Acknowledgements($this->db, $this->notes, new NoteKeeper($this->db, new FakePermissions()), $notifier);
        return new NotesParentPortal($this->notes, $acknowledgements, new FrozenClock(new \DateTimeImmutable('2026-11-20 10:00')));
    }
}
