<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes\Adapter;

use Psr\Http\Message\ResponseInterface;
use SchoolOs\ModuleApi\Integration\BoundInstance;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\OutboundHttp;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleApi\InvalidInput;
use SchoolOs\ModuleApi\Settings\Settings;
use SchoolOs\ModuleApi\Website\Poster;
use SchoolOs\ModuleApi\Website\PosterImage;
use SchoolOs\ModuleApi\Website\PosterList;
use SchoolOs\ModuleApi\Website\WebsiteFeedSource;

/**
 * The example in-process adapter of an existing core function: `core.website_feed` 1.0, a website's posters for the
 * school's displays. The host drives it once the installation binds it (`adapters.core.website_feed.<instance>`); the
 * adapter only reads the website and translates its format into the port's value objects.
 *
 * The website (a made-up vendor format; the tests' {@see \SchoolOsExample\Notes\Tests\Support\SyntheticWebsite} serves
 * it) answers a JSON document, `{"posters": [...]}`:
 *
 * | entry     | the port's {@see Poster}                                               |
 * |-----------|------------------------------------------------------------------------|
 * | `id`      | `key` (required, stable for the same event)                            |
 * | `title`   | `title` (one line, at most 200 characters; missing: '')                |
 * | `image`   | `image`: an https address, or a path on the list's host (required)     |
 * | `version` | `fingerprint`: changes when, and only when, the image does (required)   |
 * | `from`    | `from` (`Y-m-d`; missing: '')                                          |
 * | `until`   | `until` (`Y-m-d`, required)                                            |
 *
 * The rules of the contract, as this adapter keeps them:
 * - one instance, one binding: the host builds the adapter for the instance it was called for ({@see BoundInstance}),
 *   and every call goes out under that instance's binding (its endpoints, timeout, size limit and credential); the
 *   list's address may name the instance (`{instance}` in the module setting `posters_url`);
 * - only through the host's {@see OutboundHttp}: no own HTTP client; the credential is the `{credential}` placeholder,
 *   the host puts the binding's secret in, the adapter never holds it;
 * - an entry it cannot read is left out and the list is not complete; a list it cannot read at all is an
 *   {@see OutboundFailure}, never an empty list;
 * - a failure says whether to try again: no answer, 429 and 5xx are transient (with the website's Retry-After), anything
 *   else permanent; reading is idempotent, so the host may repeat it.
 */
final class WebsitePosters implements WebsiteFeedSource
{
    /** @var array<string,Poster> the posters of the last list read, by key */
    private array $posters = [];

    public function __construct(
        private readonly OutboundHttp $http,
        private readonly Settings $settings,
        private readonly BoundInstance $bound,
    ) {
    }

    public function posters(): PosterList
    {
        $url = str_replace('{instance}', $this->bound->instance, $this->settings->string('posters_url'));
        if ($url === '') {
            throw new OutboundFailure(Outcome::permanent('no poster list address (the module setting posters_url)'));
        }
        $response = $this->get($url, 'application/json');
        try {
            $document = json_decode((string) $response->getBody(), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new OutboundFailure(Outcome::permanent('the poster list is not JSON'));
        }
        if (!is_array($document) || !is_array($document['posters'] ?? null) || !array_is_list($document['posters'])) {
            throw new OutboundFailure(Outcome::permanent('the poster list is not the expected document (no posters list)'));
        }

        $posters = [];
        $complete = true;
        foreach ($document['posters'] as $entry) {
            $poster = is_array($entry) ? self::poster($entry, $url) : null;
            if ($poster === null || isset($posters[$poster->key]) || count($posters) >= PosterList::MAX_POSTERS) {
                $complete = false;
                continue;
            }
            $posters[$poster->key] = $poster;
        }
        $this->posters = $posters;
        return new PosterList(array_values($posters), $complete);
    }

    public function image(Poster $poster): PosterImage
    {
        // only an image of the list just read: never an address the caller made up
        $known = $this->posters[$poster->key] ?? null;
        if ($known === null || $known->image !== $poster->image) {
            throw new InvalidInput('A plakát nincs a most olvasott listán.');
        }
        $response = $this->get($known->image, 'image/jpeg, image/png');
        $bytes = (string) $response->getBody();
        $declared = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'))[0]));
        $type = PosterImage::sniff($bytes);
        if ($type === '' || ($declared !== '' && $declared !== $type)) {
            throw new InvalidInput('A plakát képe nem JPEG vagy PNG, vagy nem az, aminek a honlap mondja.');
        }
        return new PosterImage($bytes, $type);
    }

    private function get(string $url, string $accept): ResponseInterface
    {
        $response = $this->http->send(self::FUNCTION, $this->bound->instance, 'GET', $url,
            ['Accept' => $accept, 'Authorization' => 'Bearer {credential}']);
        $status = $response->getStatusCode();
        if ($status === 200) {
            return $response;
        }
        if ($status === 429 || $status >= 500) {
            $after = $response->getHeaderLine('Retry-After');
            throw new OutboundFailure(Outcome::transient("answer $status", ctype_digit($after) ? max(1, min(86400, (int) $after)) : null));
        }
        throw new OutboundFailure(Outcome::permanent("answer $status"));
    }

    /** @param array<mixed> $entry */
    private static function poster(array $entry, string $listUrl): ?Poster
    {
        $text = static fn (string $name): string => is_string($entry[$name] ?? null) || is_int($entry[$name] ?? null) ? trim((string) $entry[$name]) : '';
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $text('title'))));
        try {
            return new Poster($text('id'), mb_substr(preg_match('//u', $title) === 1 ? $title : '', 0, 200),
                self::address($text('image'), $listUrl), $text('version'), $text('from'), $text('until'));
        } catch (InvalidInput) {
            return null;
        }
    }

    /** An image's address: an https one as it is, a path (`/…`) on the list's host; anything else '' (not readable). */
    private static function address(string $image, string $listUrl): string
    {
        if (str_starts_with($image, 'https://')) {
            return $image;
        }
        if (str_starts_with($image, '/') && !str_starts_with($image, '//') && preg_match('~^https://[^/]+~', $listUrl, $origin) === 1) {
            return $origin[0].$image;
        }
        return '';
    }
}
