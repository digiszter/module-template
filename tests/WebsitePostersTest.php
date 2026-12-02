<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes\Tests;

use PHPUnit\Framework\TestCase;
use SchoolOs\ModuleApi\Integration\BoundInstance;
use SchoolOs\ModuleApi\Integration\Compatibility;
use SchoolOs\ModuleApi\Integration\IntegrationAdapter;
use SchoolOs\ModuleApi\Integration\IntegrationFunction;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleApi\Integration\RetryPolicy;
use SchoolOs\ModuleApi\InvalidInput;
use SchoolOs\ModuleApi\Website\Poster;
use SchoolOs\ModuleApi\Website\PosterImage;
use SchoolOs\ModuleApi\Website\WebsiteFeedSource;
use SchoolOs\ModuleTestkit\FakeAdapters;
use SchoolOs\ModuleTestkit\FakeSettings;
use SchoolOs\ModuleTestkit\RecordingRegistrar;
use SchoolOs\ModuleTestkit\WebsiteFeedConformance;
use SchoolOsExample\Notes\Adapter\WebsitePosters;
use SchoolOsExample\Notes\NotesModule;
use SchoolOsExample\Notes\Tests\Support\SyntheticWebsite;

/**
 * The in-process adapter of the core function core.website_feed on its own: the synthetic website (dev/mock/) behind the
 * host's outbound port, no host, no network.
 */
final class WebsitePostersTest extends TestCase
{
    private const LIST = SyntheticWebsite::BASE.'posters/{instance}.json';

    public function testItKeepsTheFunctionsSharedInvariants(): void
    {
        $unreadable = (new SyntheticWebsite())->answer('posters/default.json', 200, '{"items": []}');
        $this->assertSame([], WebsiteFeedConformance::problems($this->adapter(new SyntheticWebsite()), $this->adapter($unreadable)));
    }

    public function testItTranslatesTheWebsitesListIntoPosters(): void
    {
        $list = $this->adapter(new SyntheticWebsite())->posters();

        $this->assertTrue($list->complete);
        $this->assertSame([
            ['open-day-2027', 'Nyílt nap', SyntheticWebsite::BASE.'posters/open-day.png', 'v2', '2027-01-10', '2027-01-20'],
            ['concert-2027', 'Tavaszi hangverseny', SyntheticWebsite::BASE.'posters/concert.png', 'v4', '', '2027-03-25'],
        ], array_map(static fn (Poster $p): array => [$p->key, $p->title, $p->image, $p->fingerprint, $p->from, $p->until], $list->posters));
    }

    public function testItGivesAnImageOfTheListOnlyAndChecksItsType(): void
    {
        $website = new SyntheticWebsite();
        $adapter = $this->adapter($website);
        $poster = $adapter->posters()->posters[0];

        $this->assertSame('image/png', $adapter->image($poster)->type);
        $forged = new Poster($poster->key, '', SyntheticWebsite::BASE.'posters/concert.png', 'v1', '', '2027-01-20');
        $this->expectException(InvalidInput::class);
        $adapter->image($forged);
    }

    public function testAnImageThatIsNotWhatTheWebsiteSaysIsRefused(): void
    {
        $website = (new SyntheticWebsite())->answer('posters/open-day.png', 200, "\xFF\xD8\xFFnot a png", ['Content-Type' => 'image/png']);
        $adapter = $this->adapter($website);

        $this->expectException(InvalidInput::class);
        $adapter->image($adapter->posters()->posters[0]);
    }

    public function testAnEntryItCannotReadIsLeftOutAndTheListIsNotComplete(): void
    {
        $website = (new SyntheticWebsite())->answer('posters/default.json', 200, (string) json_encode(['posters' => [
            ['id' => 'ok', 'title' => "Két\nsor", 'image' => '/posters/concert.png', 'version' => 'v1', 'until' => '2027-03-25'],
            ['id' => 'no-until', 'image' => '/posters/concert.png', 'version' => 'v1'],
            ['id' => 'foreign-image', 'image' => 'http://elsewhere.example.org/x.png', 'version' => 'v1', 'until' => '2027-03-25'],
            ['id' => 'ok', 'image' => '/posters/open-day.png', 'version' => 'v2', 'until' => '2027-03-25'],
            'not an entry',
        ]]));

        $list = $this->adapter($website)->posters();

        $this->assertFalse($list->complete);
        $this->assertSame([['ok', 'Két sor']], array_map(static fn (Poster $p): array => [$p->key, $p->title], $list->posters));
    }

    /** @return iterable<string,array{SyntheticWebsite,string,?int}> */
    public static function failures(): iterable
    {
        yield 'no answer' => [(new SyntheticWebsite())->down(Outcome::transient('timeout')), Outcome::TRANSIENT, null];
        yield 'too many requests' => [(new SyntheticWebsite())->answer('posters/default.json', 429, '', ['Retry-After' => '120']), Outcome::TRANSIENT, 120];
        yield 'server error' => [(new SyntheticWebsite())->answer('posters/default.json', 503), Outcome::TRANSIENT, null];
        yield 'wrong credential' => [(new SyntheticWebsite())->answer('posters/default.json', 401), Outcome::PERMANENT, null];
        yield 'no such list' => [(new SyntheticWebsite())->answer('posters/default.json', 404), Outcome::PERMANENT, null];
        yield 'not JSON' => [(new SyntheticWebsite())->answer('posters/default.json', 200, '<html>'), Outcome::PERMANENT, null];
        yield 'not its document' => [(new SyntheticWebsite())->answer('posters/default.json', 200, '{"posters": {"a": 1}}'), Outcome::PERMANENT, null];
        yield 'outside the binding' => [new SyntheticWebsite(['https://other.example.org/']), Outcome::PERMANENT, null];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failures')]
    public function testAListItCannotReadIsAFailureThatSaysWhetherToRetry(SyntheticWebsite $website, string $outcome, ?int $retryAfter): void
    {
        try {
            $this->adapter($website)->posters();
            $this->fail('a list');
        } catch (OutboundFailure $e) {
            $this->assertSame([$outcome, $retryAfter], [$e->outcome->kind, $e->outcome->retryAfter]);
        }
    }

    public function testATransientFailureIsRetriedWithBackoffAPermanentOneNever(): void
    {
        $policy = new RetryPolicy(attempts: 3, baseDelay: 30, maxDelay: 600);
        $this->assertSame(120, $policy->delay(Outcome::transient('429', 120), 1), 'the website\'s Retry-After');
        $this->assertNull($policy->delay(Outcome::permanent('401'), 1));
        $this->assertNull($policy->delay(Outcome::transient('503'), 3), 'attempts used up');
    }

    public function testEveryCallGoesOutUnderItsBoundInstanceWithTheCredentialPlaceholder(): void
    {
        $website = new SyntheticWebsite();
        $second = new WebsitePosters($website, FakeSettings::of(new NotesModule(), ['posters_url' => self::LIST]),
            new BoundInstance(WebsiteFeedSource::FUNCTION, 'second'));

        $this->assertSame(['sports-day-2027'], array_map(static fn (Poster $p): string => $p->key, $second->posters()->posters));
        $second->image($second->posters()->posters[0]);

        $this->assertSame([['core.website_feed', 'second', 'GET', SyntheticWebsite::BASE.'posters/second.json', 'Bearer {credential}']],
            array_values(array_unique(array_map(static fn (array $c): array => [$c['function'], $c['instance'], $c['method'], $c['url'], $c['headers']['Authorization'] ?? ''],
                array_filter($website->calls, static fn (array $c): bool => str_ends_with($c['url'], '.json'))), SORT_REGULAR)));
        $this->assertSame(['second'], array_values(array_unique(array_column($website->calls, 'instance'))));
    }

    public function testWithoutItsSettingItReadsNothing(): void
    {
        $website = new SyntheticWebsite();
        $adapter = new WebsitePosters($website, FakeSettings::of(new NotesModule()), new BoundInstance(WebsiteFeedSource::FUNCTION, 'default'));
        try {
            $adapter->posters();
            $this->fail('a list');
        } catch (OutboundFailure $e) {
            $this->assertSame(Outcome::PERMANENT, $e->outcome->kind);
        }
        $this->assertSame([], $website->calls);
    }

    public function testItsSettingTakesOnlyAnHttpsAddressOrNothing(): void
    {
        // FakeSettings hands a value over unchecked: the host checks it against the registered pattern at its start
        $pattern = RecordingRegistrar::of(new NotesModule())->settings['posters_url']->pattern ?? '';

        $this->assertSame(1, preg_match($pattern, self::LIST));
        $this->assertSame(1, preg_match($pattern, ''), 'unset: the adapter reads nothing');
        $this->assertSame(0, preg_match($pattern, 'http://www.example.org/posters/{instance}.json'), 'not https');
        $this->assertSame(0, preg_match($pattern, 'https://www.example.org'), 'no path');
    }

    public function testItsRegistrationFitsTheCoresFunction(): void
    {
        $adapters = array_values(array_filter(RecordingRegistrar::of(new NotesModule())->integrationAdapters,
            static fn (IntegrationAdapter $a): bool => $a->function === WebsiteFeedSource::FUNCTION));
        // the function as the host registers it: its port and version are the API's
        $core = new IntegrationFunction(WebsiteFeedSource::FUNCTION, WebsiteFeedSource::VERSION, WebsiteFeedSource::class);

        $this->assertSame([[NotesModule::POSTERS, WebsitePosters::class]], array_map(static fn (IntegrationAdapter $a): array => [$a->provider, $a->adapter], $adapters));
        $this->assertSame([], Compatibility::problems($core, $adapters[0]));
        $this->assertSame([], Compatibility::problems(new IntegrationFunction(WebsiteFeedSource::FUNCTION, '1.4', WebsiteFeedSource::class), $adapters[0]),
            'a later minor version of the function still takes it');
        $this->assertNotSame([], Compatibility::problems(new IntegrationFunction(WebsiteFeedSource::FUNCTION, '2.0', WebsiteFeedSource::class), $adapters[0]),
            'a new major version does not');

        $bound = (new FakeAdapters([$core]))->bind($adapters[0], $this->adapter(new SyntheticWebsite()));
        $this->assertInstanceOf(WebsitePosters::class, $bound->adapter(WebsiteFeedSource::FUNCTION, WebsiteFeedSource::class));
    }

    private function adapter(SyntheticWebsite $website, string $instance = 'default'): WebsitePosters
    {
        return new WebsitePosters($website, FakeSettings::of(new NotesModule(), ['posters_url' => self::LIST]),
            new BoundInstance(WebsiteFeedSource::FUNCTION, $instance));
    }
}
