<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes\Tests;

use PHPUnit\Framework\TestCase;
use SchoolOs\ModuleApi\Integration\AdapterUnavailable;
use SchoolOs\ModuleApi\Integration\Compatibility;
use SchoolOs\ModuleApi\Integration\IntegrationAdapter;
use SchoolOs\ModuleApi\Integration\IntegrationFunction;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleTestkit\FakeAdapters;
use SchoolOs\ModuleTestkit\FakeOutboundHttp;
use SchoolOs\ModuleTestkit\FakeSettings;
use SchoolOs\ModuleTestkit\FrozenClock;
use SchoolOs\ModuleTestkit\InboundConformance;
use SchoolOs\ModuleTestkit\PdoDatabase;
use SchoolOs\ModuleTestkit\RecordingRegistrar;
use SchoolOsExample\Notes\HttpNoteFeed;
use SchoolOsExample\Notes\NoteFeed;
use SchoolOsExample\Notes\NoteFeedInbox;
use SchoolOsExample\Notes\NoteFeedPull;
use SchoolOsExample\Notes\NotesModule;
use SchoolOsExample\Notes\SampleNoteFeed;

/** The example's integration function on its own, with the test kit: no host, no network, no MySQL. */
final class NoteFeedTest extends TestCase
{
    private PdoDatabase $db;

    private IntegrationFunction $function;

    protected function setUp(): void
    {
        $this->db = PdoDatabase::sqlite();
        $this->db->execute('CREATE TABLE example_notes (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, for_parents INTEGER NOT NULL DEFAULT 0, external_key TEXT UNIQUE, created_at TEXT NOT NULL)');
        $this->function = RecordingRegistrar::of(new NotesModule())->integrationFunctions[0];
    }

    public function testTheHandlerKeepsTheSharedInvariants(): void
    {
        $this->assertSame([], InboundConformance::problems(new NoteFeedInbox($this->db), ['title' => 'Minta', 'for_parents' => true],
            ['title' => ''], fn (): int => $this->rows()));
    }

    public function testItsAdaptersFitItsFunction(): void
    {
        $own = array_filter(RecordingRegistrar::of(new NotesModule())->integrationAdapters, static fn ($a): bool => $a->function === NoteFeed::FUNCTION);
        $this->assertCount(2, $own);
        foreach ($own as $adapter) {
            $this->assertSame([], Compatibility::problems($this->function, $adapter), $adapter->provider);
        }
    }

    public function testThePullTakesTheBoundAdaptersNotesOnce(): void
    {
        $adapters = (new FakeAdapters([$this->function]))->bind(self::provider('example_notes.sample_feed'), new SampleNoteFeed(new FrozenClock(new \DateTimeImmutable('2026-01-05 09:00:00'))));
        $pull = new NoteFeedPull($adapters, new NoteFeedInbox($this->db));

        $this->assertSame('2 új jegyzet a külső forrásból', $pull->run(new \DateTimeImmutable('2026-01-05 09:00:00')));
        $this->assertNull($pull->run(new \DateTimeImmutable('2026-01-05 09:15:00')), 'the same notes again: duplicates');
        $this->assertSame([['default:sample-1', 0], ['default:sample-2', 1]],
            array_map(static fn (array $row): array => [$row['external_key'], is_numeric($row['for_parents']) ? (int) $row['for_parents'] : -1],
                $this->db->fetchAll('SELECT external_key, for_parents FROM example_notes ORDER BY id')));
    }

    public function testWithoutAUsableAdapterOnlyThePullStops(): void
    {
        $inbox = new NoteFeedInbox($this->db);
        $this->assertNull((new NoteFeedPull(new FakeAdapters([$this->function]), $inbox))->run(new \DateTimeImmutable()), 'unbound: no fault');
        $newer = new IntegrationAdapter('example_notes.sample_feed', NoteFeed::FUNCTION, '2.0', SampleNoteFeed::class);
        $incompatible = (new FakeAdapters([$this->function]))->bind($newer, new SampleNoteFeed(new FrozenClock(new \DateTimeImmutable('2026-01-05'))));
        $this->assertSame('Jegyzetforrás nem elérhető: '.AdapterUnavailable::INCOMPATIBLE, (new NoteFeedPull($incompatible, $inbox))->run(new \DateTimeImmutable()));
        $this->assertSame(AdapterUnavailable::MISSING_CAPABILITY, (new FakeAdapters([$this->function]))
            ->bind(new IntegrationAdapter('example_notes.sample_feed', NoteFeed::FUNCTION, '1.0', SampleNoteFeed::class), new SampleNoteFeed(new FrozenClock(new \DateTimeImmutable('2026-01-05'))))
            ->status(NoteFeed::FUNCTION, needs: [NoteFeed::FOR_PARENTS])->reason);
        $this->assertSame(0, $this->rows());
    }

    public function testTheHttpAdapterCallsOnlyItsAllowlistAndNeverHoldsTheToken(): void
    {
        $http = (new FakeOutboundHttp(['https://feed.example.org/notes']))
            ->answer(200, (string) json_encode([['id' => 'n-1', 'occurred_at' => '2026-01-05T07:30:00+01:00', 'title' => 'Külső minta', 'for_parents' => true],
                ['id' => 'broken']]));
        $notes = (new HttpNoteFeed($http, FakeSettings::of(new NotesModule(), ['feed_url' => 'https://feed.example.org/notes'])))->notes();

        $this->assertSame([['n-1', 'Külső minta', true]], array_map(static fn ($n): array => [$n->id, $n->title, $n->forParents], $notes), 'a malformed item is skipped');
        $this->assertSame('Bearer {credential}', $http->calls[0]['headers']['Authorization'], 'the host puts the credential in');
        $this->expectException(OutboundFailure::class);
        (new HttpNoteFeed(new FakeOutboundHttp(['https://feed.example.org/notes']), FakeSettings::of(new NotesModule(), ['feed_url' => 'https://elsewhere.example.org/'])))->notes();
    }

    public function testAFailingFeedSaysWhetherToRetry(): void
    {
        $settings = FakeSettings::of(new NotesModule(), ['feed_url' => 'https://feed.example.org/notes']);
        $busy = new HttpNoteFeed((new FakeOutboundHttp(['https://feed.example.org/notes']))->answer(503), $settings);
        try {
            $busy->notes();
            $this->fail('no failure');
        } catch (OutboundFailure $e) {
            $this->assertSame(Outcome::TRANSIENT, $e->outcome->kind);
        }
        $gone = new HttpNoteFeed((new FakeOutboundHttp(['https://feed.example.org/notes']))->answer(404), $settings);
        try {
            $gone->notes();
            $this->fail('no failure');
        } catch (OutboundFailure $e) {
            $this->assertSame(Outcome::PERMANENT, $e->outcome->kind);
        }
    }

    private static function provider(string $id): IntegrationAdapter
    {
        return new IntegrationAdapter($id, NoteFeed::FUNCTION, '1.0', SampleNoteFeed::class, [NoteFeed::FOR_PARENTS]);
    }

    private function rows(): int
    {
        $row = $this->db->fetchOne('SELECT COUNT(*) AS n FROM example_notes');
        return is_numeric($row['n'] ?? null) ? (int) $row['n'] : 0;
    }
}
