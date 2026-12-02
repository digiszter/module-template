<?php

declare(strict_types=1);

namespace SchoolOsExample\Notes\Tests\Support;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use SchoolOs\ModuleApi\Integration\OutboundFailure;
use SchoolOs\ModuleApi\Integration\OutboundHttp;
use SchoolOs\ModuleApi\Integration\Outcome;

/**
 * A synthetic vendor behind the host's outbound HTTPS port, for the adapters' tests: it serves the files of dev/mock/
 * (the same tree the development host's mock service serves) under one address, as the host would send the calls:
 * - only https and only under the binding's allowlist ({@see $allowed}); anything else is refused before it is sent;
 * - the credential stays a placeholder: a header with `{credential}` is answered, the adapter never sees the secret
 *   ({@see SECRET} is what the host would put in, checked here so a test can prove the adapter never wrote it);
 * - an answer of a path may be replaced ({@see answer()}) or the vendor made unreachable ({@see down()}).
 * Every call is kept ({@see $calls}).
 */
final class SyntheticWebsite implements OutboundHttp
{
    public const BASE = 'https://www.example.org/';
    public const SECRET = 'synthetic-website-token';

    /** @var list<array{function:string,instance:string,method:string,url:string,headers:array<string,string>}> */
    public array $calls = [];
    /** @var array<string,ResponseInterface> path → a replaced answer */
    private array $answers = [];
    private ?Outcome $down = null;

    /** @param list<string> $allowed the binding's endpoints (an address ending in `/` allows the paths under it) */
    public function __construct(private readonly array $allowed = [self::BASE], private readonly string $root = __DIR__.'/../../dev/mock')
    {
    }

    /** @param array<string,string> $headers */
    public function answer(string $path, int $status, string $body = '', array $headers = []): self
    {
        $this->answers[ltrim($path, '/')] = new Response($status, $headers, $body);
        return $this;
    }

    /** Every call fails without an answer, with this outcome (no route, a timeout: transient). */
    public function down(Outcome $outcome): self
    {
        $this->down = $outcome;
        return $this;
    }

    public function send(string $function, string $instance, string $method, string $url, array $headers = [], string $body = ''): ResponseInterface
    {
        if (!str_starts_with($url, 'https://') || !$this->allows($url)) {
            throw new OutboundFailure(Outcome::permanent('refused: not an https address of the binding\'s endpoints'));
        }
        foreach ($headers as $value) {
            if (str_contains($value, self::SECRET)) {
                throw new \LogicException('the adapter sent the secret itself: it must send the {credential} placeholder');
            }
        }
        $this->calls[] = ['function' => $function, 'instance' => $instance, 'method' => $method, 'url' => $url, 'headers' => $headers];
        if ($this->down !== null) {
            throw new OutboundFailure($this->down);
        }
        if (!str_starts_with($url, self::BASE)) {
            return new Response(404);
        }
        $path = substr((string) parse_url($url, PHP_URL_PATH), 1);
        if (isset($this->answers[$path])) {
            return $this->answers[$path];
        }
        if (($headers['Authorization'] ?? '') !== 'Bearer {credential}') {
            return new Response(401);
        }
        $file = $this->root.'/'.$path;
        if ($method !== 'GET' || str_contains($path, '..') || !is_file($file)) {
            return new Response($method === 'GET' ? 404 : 405);
        }
        $type = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'json' => 'application/json',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };
        return new Response(200, ['Content-Type' => $type], (string) file_get_contents($file));
    }

    private function allows(string $url): bool
    {
        foreach ($this->allowed as $allowed) {
            if ($url === $allowed || (str_ends_with($allowed, '/') && str_starts_with($url, $allowed) && !str_contains(substr($url, strlen($allowed)), '..'))) {
                return true;
            }
        }
        return false;
    }
}
