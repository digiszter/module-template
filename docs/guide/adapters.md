# Adapters and the integration contract

> SDK: module-api 2.2, module-testkit 2.2

An outside system (a website, a printer fleet, a calendar, an entry system, a vendor's service) is reached through an
**integration function**: a versioned port with its own value objects. The code that speaks one vendor's protocol is
an **adapter**, a class of a module; which adapter serves which **instance** of a function is the installation's
choice, in its configuration, never the code's. The rest of the system knows the function, never the vendor.

## The parts

| Part | What it is | In the template |
|---|---|---|
| function | `IntegrationFunction(id, version, port, capabilities, inbound, description)`: an id `<owner>.<name>`, a `MAJOR.MINOR` version, one port interface, optional capabilities (`for_parents`) and an optional `InboundHandler` for the HTTPS form | the module's own `example_notes.note_feed` 1.0 (`NoteFeed`, `NoteFeedInbox`) |
| core function | a function the core owns, its port and value objects in the API: `core.wifi`, `core.website_feed`, `core.printers`, `core.directory`, `core.calendar`, `core.entry_system` (all 1.0) | `core.website_feed` (`WebsiteFeedSource`) |
| adapter | `IntegrationAdapter(provider, function, version, adapter class, capabilities)`: a provider `<module>.<name>` implementing one version of one function | `example_notes.sample_feed`, `example_notes.http_feed`, `example_notes.posters` |
| instance | a named use of a function (`default`, `second`): its binding carries the provider, the transport, the credentials and the endpoints | `adapters.core.website_feed.default` in `dev/settings.yaml` |
| binding | the installation's configuration of one instance | see below |

Any installed module may register an adapter of any function; registering it changes neither the function's owner
nor the core, and gives the adapter no right: what it may reach is only what its binding allows.

## Binding an instance

```yaml
integrations:
  website_feed: {enabled: true}          # a core function follows its integration switch
adapters:
  core:                                  # the owner: `core`, or the function's module (adapters.example_notes.note_feed…)
    website_feed:                        # the function's name
      default:                           # the instance
        enabled: true
        transport: in_process            # in_process: a module's adapter; https: an outside sender pushes to the host
        provider: example_notes.posters  # the adapter
        credentials: [{secret: website_token}]
        endpoints:
          - {url: 'https://www.example.org/'}            # exact, or a base ending in `/`
          - {url: 'https://192.0.2.10/', lan: true, tls_pin: 'sha256//…'}
        timeout: 10                      # seconds, at most 30
```

- One provider per instance, no discovery, no fallback to another provider, never two writers to one target.
- A credential is named, never written: `{secret: <name>}` is a file in the installation's secrets. The binding owns
  it; no other binding may name an HTTPS binding's secret.
- `endpoints` is the allowlist of the adapter's outgoing calls: an exact address, or a base ending in `/` with anything
  under it (no `..`). `lan: true` allows a private address; `tls_pin` pins a self-signed LAN device's public key.
- An unknown provider in the configuration is not a startup error: the function reports it (`unknown_provider`), and
  the rest of the system works.

## Asking for an adapter: fail closed

The function's owner (or any module, for a core function the core shares) asks the host:

```php
try {
    $feed = $this->adapters->adapter(NoteFeed::FUNCTION, NoteFeed::class, 'default', needs: [NoteFeed::FOR_PARENTS]);
    $notes = $feed->notes();
} catch (AdapterUnavailable $e) {     // unbound, disabled, unknown_provider, incompatible, missing_capability, held, foreign
    return null;                       // only this function stops
} catch (OutboundFailure $e) {         // the vendor's answer: $e->outcome
    return 'no answer: '.$e->outcome->kind;
}
```

`Adapters::status()` tells the same without building it (`available()`, `health()`: healthy, disabled, unhealthy). A
core function's adapter is asked for by the core itself (the poster sync calls `core.website_feed`); the adapter
module only registers it.

## Writing an adapter

The template's `src/Adapter/WebsitePosters.php` is a complete one: the website's poster list for `core.website_feed`.

```php
final class WebsitePosters implements WebsiteFeedSource
{
    public function __construct(
        private readonly OutboundHttp $http,
        private readonly Settings $settings,
        private readonly BoundInstance $bound,     // the instance this call serves
    ) {
    }
}
```

- **Built per call, per instance.** The host builds the adapter in its own module's container, for the instance being
  called, and gives it `BoundInstance` (`$bound->function`, `$bound->instance`). One installed adapter serves any
  number of instances, each with its own credentials and endpoints, without a setting naming the instance. Only an
  adapter built for a call gets `BoundInstance`; no other class of the module can ask for it.
- **Out only through `OutboundHttp`.** `send(function, instance, method, url, headers, body)` calls out under the
  bound instance's binding: only for an in-process instance bound to this provider and switched on; only to the
  binding's endpoints, https only, no user info, fragment or control character; the host resolves the name and checks
  every address (never loopback, link-local or reserved; a private one only for a `lan` endpoint), pins the call to the
  checked address, follows no redirect, uses no proxy, verifies TLS, keeps the binding's timeout and refuses an answer
  over the function's size limit. A module's own HTTP client is a boundary breach.
- **Credentials as a placeholder.** Write `{credential}` where the secret goes (`'Authorization' => 'Bearer
  {credential}'`): the host puts the binding's first secret there. The adapter never sees, stores or logs a secret.
  A token exchange (`{token}`, `{token:<account>}`) comes from the binding's `auth` block, the same way.
- **Its settings are the module's settings** (`posters_url`, with `{instance}` in it for a per-instance address);
  never secrets, never the endpoints (those are the binding's).
- **Translate, never trust.** The vendor's answer is unknown input: check every field against the function's value
  objects (`Poster`'s key, fingerprint and dates, `PosterImage::sniff()` against the declared type). Skip an unreadable
  entry and say the list is incomplete (`PosterList(…, complete: false)`), so the host does not take a missing entry
  for a deletion. An image or a detail is served only for what the adapter listed itself.

## Failures, retries and idempotency

An adapter ends a failed call with `throw new OutboundFailure(Outcome::…)`; the host's `send()` throws the same for a
call it refused or that got no answer.

| Outcome | Meaning | What the caller does |
|---|---|---|
| `accepted(id)` | done and durably committed | nothing more |
| `duplicate(id)` | already done before (the same external id) | nothing more: it counts as done |
| `transient(reason, retryAfter)` | try again later: 429, 5xx, a timeout, the restore mode's hold | `RetryPolicy` waits (doubling, never sooner than Retry-After, giving up above the maximum) |
| `permanent(reason)` | never succeeds as it is: 4xx, a malformed answer, an address outside the binding | never sent again unchanged |
| `uncertain(reason)` | it may or may not have happened | reconcile, never resend blindly |

```php
$policy = new RetryPolicy(attempts: 3, baseDelay: 5, maxDelay: 300);
$wait = $policy->delay($e->outcome, $attempt);   // seconds, or null: stop (the next run picks it up)
```

- **Idempotency is the receiver's.** Every record from outside carries an `ExternalId(source, value)`: the source is
  the instance it came through (never the sender's word), the value the vendor's own id. The handler keeps the key
  unique in its own table (the example's `external_key`) and answers `duplicate` for a key it has.
- **Acknowledge only after commit.** `accepted`/`duplicate` only once the write is durable; an exception inside the
  handler is `transient`. A malformed message is `permanent` and writes nothing.
- **Logs** carry the function, the instance, the provider and counts of outcomes; never a secret, a token or the
  message's content.

## The HTTPS form (a function's inbound handler)

A function with an `InboundHandler` may also be fed by an outside sender, in any language, without an adapter in the
host: `POST /api/integration/v1/<function>/<instance>` with the binding's token in `X-Integration-Token` and the
envelope `{"version": "1.0", "messages": [{"id": "…", "occurred_at": "2026-12-01T08:00:00+01:00", "data": {…}}]}`
(1–100 messages; `id` 1–128 printable ASCII). The answer lists an outcome per message in order (`accepted`,
`duplicate`, `transient` with `retry_after`, `permanent`, `uncertain`). Refusals: an unknown, unbound, switched-off or
in-process instance 404, not https or a sender outside the binding's `networks` 403, no token 401, a wrong one 403,
the restore mode 503, too large 413, too many 429, a malformed envelope 400. One meaning, two routes: the in-process
pull and the HTTPS push feed the same handler (`NoteFeedPull` and `NoteFeedInbox`; the sender's example is
`bin/push-notes.php`).

## Versions and compatibility

A function's version is `MAJOR.MINOR`. An adapter fits a function when the major is the same, its minor is at most the
function's, its capabilities are ones the function knows, and its class implements the port
(`Compatibility::problems(function, adapter)` lists what does not fit).

- **The owner** raises the minor for an addition old adapters can ignore (a new optional field, a new capability), the
  major for anything else. A major change is a new function version the installation moves to deliberately.
- **The adapter** declares the version it implements (`WebsiteFeedSource::VERSION`, the API's constant, follows the
  installed API). Its own package's version is separate: a new vendor field the function does not carry is a patch or
  a minor of the module, not of the function.
- The API's own SemVer: a module requiring `^2.2` installs on any 2.x host from 2.2; a function's 1.x adapters keep
  working on a host whose function is 1.y, y ≥ x.

## Testing an adapter

- **A mock vendor.** `tests/Support/SyntheticWebsite.php` is an `OutboundHttp` that serves `dev/mock/` (the same files
  the development host's mock service serves), checks the allowlist, answers 401 unless the credential placeholder is
  sent, and fails the test if a real secret ever reaches it. `FakeOutboundHttp` (the test kit) is the plain version:
  an allowlist, canned answers, recorded calls.
- **The function's conformance check.** `WebsiteFeedConformance::problems($source, $unreadable)` (the test kit has one
  per core function with rules beyond types: `CalendarConformance`, `DirectoryConformance`, `InboundConformance` for a
  handler) checks the function's shared rules; your test asserts an empty list.
- **Every failure.** A dataProvider of vendor answers (no answer, 429 with Retry-After, 503, 401, 404, not JSON, the
  wrong shape, an address outside the binding) asserting the outcome's kind and retry delay.
- **What the development host cannot show.** Its mock vendor ([dev-image.md](dev-image.md#the-mock-vendor)) serves the
  same files and can be made unreachable or made to answer 404, a malformed body or a status of your choice, but it checks no
  credential and sends no header of its own (no `Retry-After`): a wrong credential and the retry delay are tested here
  only. Its record of the requests shows a credential in clear (except in `Authorization`): synthetic secrets only.
- **The registration.** `FakeAdapters([…functions])->bind($adapter, $object, $instance)->adapter($function, $port)`
  applies the host's rules without a host; `Compatibility::problems()` against the function's current and a future
  minor and a new major.

`tests/WebsitePostersTest.php` does all of these.
