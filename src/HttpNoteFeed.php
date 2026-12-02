<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes;

use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\OutboundHttp;
use SchoolOs\ModuleApi\Integration\Outcome;
use SchoolOs\ModuleApi\Settings\Settings;

/**
 * An in-process adapter of example_notes.note_feed that reads an outside JSON feed (provider example_notes.http_feed):
 * only through the host's {@see OutboundHttp} (the binding's allowlist, timeout and credential; the adapter never holds
 * the token, the host puts it into `{credential}`). The feed's address is the module's setting `feed_url`.
 */
final class HttpNoteFeed implements NoteFeed
{
    public function __construct(private readonly OutboundHttp $http, private readonly Settings $settings)
    {
    }

    public function notes(): array
    {
        $response = $this->http->send(self::FUNCTION, 'default', 'GET', $this->settings->string('feed_url'),
            ['Accept' => 'application/json', 'Authorization' => 'Bearer {credential}']);
        if ($response->getStatusCode() !== 200) {
            throw new OutboundFailure($response->getStatusCode() >= 500 || $response->getStatusCode() === 429
                ? Outcome::transient('the feed answered '.$response->getStatusCode())
                : Outcome::permanent('the feed answered '.$response->getStatusCode()));
        }
        $items = json_decode((string) $response->getBody(), true);
        $notes = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $at = is_array($item) && is_string($item['occurred_at'] ?? null) ? \DateTimeImmutable::createFromFormat(\DATE_RFC3339, $item['occurred_at']) : false;
            if (is_array($item) && is_string($item['id'] ?? null) && is_string($item['title'] ?? null) && $at !== false) {
                $notes[] = new FeedNote($item['id'], $at, $item['title'], ($item['for_parents'] ?? false) === true);
            }
        }
        return $notes;
    }
}
