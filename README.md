# broadcast/broadcast-php

Official PHP client for [Broadcast](https://sendbroadcast.net), the self-hosted email marketing platform.

Works with any self-hosted Broadcast instance. Covers **123/123 API operations** of Broadcast 3.1, verified against the API's generated OpenAPI document.

📖 **[PHP SDK documentation](https://sendbroadcast.net/docs/php-sdk)** · [API reference](https://sendbroadcast.net/docs/api-authentication) · [All docs](https://sendbroadcast.net/docs)

Also available: [Ruby](https://github.com/send-broadcast/broadcast-ruby) · [Node/TypeScript](https://github.com/send-broadcast/broadcast-node) · [Python](https://github.com/send-broadcast/broadcast-python)

## Installation

```bash
composer require broadcast/broadcast-php
```

PHP 8.1+ with `ext-curl` and `ext-json`. The only Composer dependency is
`psr/log`, so it drops into a Laravel app, a WordPress plugin, or a plain script
without pulling in a stack of transitive packages.

## Getting Your API Token

1. Log in to your Broadcast dashboard
2. Go to **Settings > API Keys**
3. Click **New API Key**
4. Name it, select the permissions you need (see [Permissions](#api-token-permissions) below), and save
5. Copy the token

## Quick Start

```php
use Broadcast\Client;

$client = new Client([
    'apiToken' => getenv('BROADCAST_API_TOKEN'),
    'host' => 'https://mail.example.com',   // required
]);

$client->subscribers->create(['email' => 'ada@example.com', 'first_name' => 'Ada']);

$client->transactionals->create([
    'to' => 'ada@example.com',
    'subject' => 'Welcome',
    'body' => '<p>Glad you are here.</p>',
]);
```

### `host` is required

There is no default. Broadcast is self-hosted-first, so every instance lives at
its own domain and any built-in guess would be wrong for nearly everyone.

`BROADCAST_HOST` and `BROADCAST_API_TOKEN` are the same names the Broadcast CLI
uses in `~/.config/broadcast/config`.

---

## Configuration

```php
new Client([
    'apiToken' => '...',
    'host' => 'https://...',
    'timeout' => 30,             // read timeout, seconds
    'openTimeout' => 10,
    'retryAttempts' => 3,
    'retryDelay' => 1,           // base backoff, multiplied by attempt number
    'maxRetryDelay' => 30,       // ceiling on a server-sent Retry-After
    'warningsMode' => 'log',     // 'log' | 'raise' | 'ignore'
    'logger' => $psr3Logger,
    'debug' => false,
    'broadcastChannelId' => 42,  // admin/system tokens
]);
```

A typo in an option name throws `ConfigurationException` rather than being
silently ignored.

---

## Responses

`Response` implements `ArrayAccess`, so a result reads like the parsed body
while carrying transport metadata as methods:

```php
$result = $client->subscribers->create(['email' => 'ada@example.com']);

$result['id'];                     // the body
$result->status();                 // 201
$result->warnings();               // list<Warning>
$result->rateLimit()?->remaining;
$result->isIdempotentReplay();
```

Array access reads the body, methods read metadata — so a body field named
`status` (which broadcasts have) stays reachable as `$result['status']`.

---

## Warnings

A 2xx response can carry warnings: the API accepted your request but ignored
part of it. A mistyped filter silently widens a result set unless you look.

```
'log'    (default) — warn through the PSR-3 logger, return normally
'raise'            — throw WarningException. NOTE: the write already happened.
'ignore'           — say nothing; read them off $result->warnings()
```

---

## Rate Limits

Every response carries the current limit state, and 429s are retried
automatically honouring the server's `Retry-After` (capped at `maxRetryDelay`).

```php
$result = $client->subscribers->list();

$result->rateLimit()->limit;      // 120
$result->rateLimit()->remaining;  // 118
$result->rateLimit()->reset;      // DateTimeImmutable

// Back off before you get throttled
if ($result->rateLimit()?->remaining < 10) {
    sleep(1);
}
```

If the retries are exhausted you get a `RateLimitException`, which carries
`->retryAfter` so you can requeue the job sensibly.

---

## Errors

```
BroadcastException
├── ConfigurationException
├── ApiException
│   ├── AuthenticationException   401
│   ├── AuthorizationException    403
│   ├── NotFoundException         404
│   ├── ConflictException         409  idempotency replay still in flight
│   └── RateLimitException        429  carries ->retryAfter
├── ValidationException           422
├── TimeoutException
├── DeliveryException
└── WarningException                   carries ->warnings and ->response
```

`ValidationException` and `TimeoutException` are siblings of `ApiException`, not
children — matching the Ruby gem, so `catch (ApiException)` does not swallow a
validation failure.

Timeouts, 429s, and 5xx are retried with backoff. A 422 is not: it is
deterministic, so retrying is pure latency.

---

## Common Tasks

### Subscribers

```php
$client->subscribers->list(['page' => 1, 'is_active' => true, 'tags' => ['vip']]);
$client->subscribers->find('ada@example.com');
// Broadcast 3.14+: sends, opens, clicks, bounces, complaints and unsubscribes, newest first; by email or id
$client->subscribers->engagement(email: 'ada@example.com');
$client->subscribers->engagement(id: 42, type: 'clicked', page: 2);
$client->subscribers->create(['email' => 'ada@example.com']);
$client->subscribers->update('ada@example.com', ['first_name' => 'Ada']);
$client->subscribers->addTags('ada@example.com', ['beta']);
$client->subscribers->removeTags('ada@example.com', ['beta']);
$client->subscribers->activate('ada@example.com');
$client->subscribers->deactivate('ada@example.com');
$client->subscribers->unsubscribe('ada@example.com');
$client->subscribers->resubscribe('ada@example.com');
$client->subscribers->redact('ada@example.com');   // irreversible
```

`created_after` / `created_before` that fail to parse are **ignored** by the
server rather than rejected — they return a `parameter_ignored` warning, so a
bad timestamp silently widens your result set. Check `$result->warnings()`.

### Broadcasts

```php
$client->broadcasts->create(['subject' => 'Weekly', 'body' => '<p>Hi</p>']);
$client->broadcasts->send($id);                    // no undo
$client->broadcasts->schedule($id, '2026-08-01T09:00:00Z', 'UTC');
$client->broadcasts->cancelSchedule($id);
$client->broadcasts->statistics($id);
$client->broadcasts->statisticsTimeline($id);
$client->broadcasts->statisticsLinks($id);
$client->broadcasts->diagnostics($id); // Broadcast 3.13+: why it is slow, stuck or failing; findings
$client->broadcasts->rendered($id); // Broadcast 3.14+: the email as sent: subject, preheader, html, text
$client->broadcasts->rendered($id, subscriberId: 42); // merge tags for that subscriber, not sample values
```

### Sequences

```php
$client->sequences->get($id, includeSteps: true);
$client->sequences->addSubscriber($id, ['email' => 'ada@example.com']);
$client->sequences->removeSubscriber($id, 'ada@example.com');
$client->sequences->diagnostics($id); // Broadcast 3.13+: backlog, server room, errors, findings
// Filters (Broadcast 3.13+): status, stepId, waitingForRoom
$client->sequences->listSubscribers($id, status: 'active', stepId: 5, waitingForRoom: true);
$client->sequences->createStep($id, ['subject' => 'Day 1']);
$client->sequences->moveStep($id, $stepId, $underId);
```

**Drafts (Broadcast 3.14+).** While subscribers are on a sequence's steps
(`live` in the sequence JSON), step creates, updates, deletes and moves go to an
unpublished draft: the response has the warning `saved_to_draft`, and
subscribers keep following the published steps until you publish. Sequence
settings and the entry tag apply at once. Step ids stay the same.

```php
$client->sequences->listSteps($id, version: 'live'); // default: the draft when one exists
$client->sequences->getStep($id, $stepId, version: 'draft');
$client->sequences->get($id, includeSteps: true, version: 'live');
$client->sequences->draft($id);        // what publishing changes, where subscribers on removed steps move
$client->sequences->publish($id);      // no undo; ValidationError with errors[].code when it cannot
$client->sequences->discardDraft($id); // drop the draft; the published steps stay
```

### Segments, templates, opt-in forms

```php
$client->segments->create(['name' => 'VIPs']);
$client->templates->create(['label' => 'Welcome', 'subject' => 'Hi']);
$client->optInForms->analytics($id, new DateTimeImmutable('2026-01-01'));
// How often the same visitor sees a popup: one of OptInForms::TRIGGER_FREQUENCIES, or ValidationException (422).
$client->optInForms->update($id, ['trigger_settings' => ['frequency' => 'once_per_day']]);
// Every N days (Broadcast 2.49 and later): frequency_cookie_days is a whole number, 1 or more; blank means 30.
$client->optInForms->update($id, ['trigger_settings' => ['frequency' => 'once_per_days', 'frequency_cookie_days' => 7]]);
$client->optInForms->createVariant($id, 'B', 50);
$client->optInForms->duplicate($id, 'Copy');
```

Reading a segment recounts its members server-side, so `segments->get` is not free.

### Topics

A topic is one kind of email subscribers opt in to or out of (webinars, offers).
Its value lives in a top-level `custom_data` key (`true`, `false`, or no value)
or in a tag. `unset_receives` decides, at send time, whether a subscriber with no
value receives it; Broadcast never writes a default. Topics use the subscriber
permissions.

```php
$topic = $client->topics->create(['name' => 'Webinars', 'custom_data_key' => 'sub_webinars']);
$client->topics->create(['name' => 'News', 'storage' => 'tag', 'tag_name' => 'news']);
$client->topics->list();
$client->topics->update($topic['id'], ['unset_receives' => false]);
$client->topics->delete($topic['id']); // 422 while a broadcast or sequence uses it

// Send to a topic: (segments) AND topic
$client->broadcasts->create(['subject' => 'Webinar', 'body' => '...', 'segment_ids' => [2], 'topic_id' => $topic['id']]);

// Send to everyone except a segment (also on sequences and autopilots)
$client->broadcasts->create(['subject' => 'Offer', 'body' => '...', 'excluded_segment_ids' => [$competitors['id']]]);

// Migrate someone who already unsubscribed, in one request
$client->subscribers->create(['email' => 'opted-out@example.com', 'unsubscribed_at' => '2025-03-14T09:30:00Z']);

// Change only the keys you send (null deletes a key); the default replaces custom_data
$client->subscribers->update('jane@example.com', ['custom_data' => ['sub_webinars' => false]], 'merge');
```

The subscriber JSON has `topics`: each topic's stored value (`true`, `false`, or
`null`). Topic changes fire `subscriber.preferences_updated` as well as
`subscriber.updated`.

### Channel design (brand kit)

```php
$design = $client->channelDesign->get();
$design['colors']['accent'];          // '#2563eb'
$design['typography']['font_stack'];  // email-safe font stack
$design['brand']['logo_url'];         // public URL, or null
```

Fully resolved (defaults filled in), and always the token's own channel.
Reading needs `templates_read` (or, from Broadcast 2.46.0,
`channel_settings_read`). Block emails built with the drag-and-drop editor
inherit these values.

From Broadcast 2.46.0 you can change it. This needs `channel_settings_write`:

```php
$kit = $client->channelDesign->update([
    'colors' => ['accent' => '#ff5500'],
    'typography' => ['font' => 'georgia'],
    'brand' => ['logo_url' => 'https://your-broadcast.example/files/eyJ...-logo.png'],
]);
$kit->warnings(); // e.g. a key the server did not recognize
```

Send only what changes, in the shape `get()` returns. An empty string or
`null` puts a value back to its default, and `social_links` replaces the list.
`font_stack` and `width` are read-only. The logo must be the `logo_url` of an
image in the channel's file library; the server never fetches a URL. A value
the Brand Kit page would refuse throws `ValidationException` (422), and
nothing is saved.

### Channel settings

```php
$settings = $client->channelSettings->get();
$settings['unsubscribe_page']['legal_notice_url']; // 'https://example.com/impressum'

$updated = $client->channelSettings->update([
    'unsubscribe_page' => [
        'privacy_policy_url' => 'https://example.com/privacy',
        'legal_notice_url' => 'https://example.com/impressum',
    ],
]);
$updated->warnings();
```

Broadcast 2.46.0 or later. The settings are grouped like the Settings pages:
`general`, `sender`, `unsubscribe_page` (with the legal links),
`confirmation_page` and `opt_in_forms` (`match_brand_kit`: whether new opt-in
forms start from the brand kit). Updates are partial: nested text and colours merge, an
empty string or `null` removes a value, and `languages` replaces the list.
Reading needs `channel_settings_read`, changing needs `channel_settings_write`;
both are off on every token until you tick them.

The `match_brand_kit` switches (`unsubscribe_page`, `confirmation_page`
and `opt_in_forms`) decide where the brand kit is used. They are set
here, not with the brand kit update.

### File assets

```php
$file = $client->fileAssets->upload('/path/to/logo.png');
$file['url']; // public URL that never expires

// From an open stream: name the file
$client->fileAssets->upload(fopen('php://temp', 'r+b'), ['filename' => 'banner.jpg']);

// Already holding base64? Send it as JSON
$client->fileAssets->uploadBase64(['filename' => 'logo.png', 'data' => base64_encode($bytes)]);

$client->fileAssets->list(['filter' => 'logo', 'limit' => 20]); // ['data' => [...], 'total' => n]
$client->fileAssets->get($file['id']);
$client->fileAssets->delete($file['id']);

// Use it as the brand kit logo
$client->channelDesign->update(['brand' => ['logo_url' => $file['url']]]);
```

Broadcast 2.48.0 or later. The channel's file library: PNG, JPEG or GIF
images under 10 MB. `upload()` sends multipart/form-data and takes the
content type from the file extension unless you pass `content_type`. It also
takes `channel_restricted` (`true` links the file to this channel only; by
default every channel can use it, as in the web app) and `idempotency_key`.
Another file type, or a file that is too large, throws `ValidationException`
(422). `delete()` of a file that is a channel's brand kit logo also throws
`ValidationException`: choose another logo first. Reading needs
`file_assets_read`, uploading and deleting need `file_assets_write`.

### Email servers

```php
$client->emailServers->usage($id); // Broadcast 3.13+: hourly limit used by email type, room left, findings
```

**Credential redaction guard.** The API returns credentials bullet-masked
(`••••••••`). A naive fetch-modify-save would write those bullets back and
destroy a working SMTP password. `update()` strips any credential field whose
value matches the redaction pattern and warns:

```php
$server = $client->emailServers->get($id);
$server['smtp_password'];                     // '••••••••'
$client->emailServers->update($id, ['name' => 'Renamed', 'smtp_password' => $server['smtp_password']]);
// -> sends only ['name' => 'Renamed'], warns about the dropped field
```

### Autopilot

```php
$client->autopilots->create(['name' => 'Weekly', 'ai_model' => 'openai/gpt-4o']);
$client->autopilots->activate($id);
$client->autopilots->triggerRun($id);     // 202 — async, poll runs()
$client->autopilots->runs($id, ['limit' => 10]);
```

`activate` requires an active source, an API key, and a model. Sources and tone
samples have **no API endpoints** — they live in the web UI, so an autopilot
created entirely over the API cannot be activated until a source is added there.

### Transactional email

```php
$client->transactionals->create([
    'to' => 'ada@example.com',
    'subject' => 'Receipt',
    'body' => '<p>Thanks</p>',
    'idempotency_key' => "receipt-{$order->id}",
]);
```

The server stores the response for 24 hours keyed on (token, key) and replays it
rather than sending a second email. The key is part of a fingerprint over
method + path + body:

- same key, same payload, still running → `ConflictException` (409)
- same key, **different** payload → `ValidationException` (422)

That 422 means "this key was already used for something else", not that the
email was invalid. Do not retry it with the same key.

This is the only endpoint that accepts `Idempotency-Key`.

### Discovery

```php
$client->whoami();   // token identity and permissions
$client->status();   // channel readiness — check before a send
$client->channelHealth(); // Broadcast 3.13+: what is wrong; findings name the next diagnostics call
$client->prime();    // full capability manifest
$client->skill();    // plain-text agent skill manifest (a string)
```

---

## Channel Scoping

```php
$client->withChannel(123, fn () => $client->emailServers->list());
```

The previous scope is restored afterwards, including when the callable throws.

To find the channel ids, list the channels the token can reach (Broadcast 3.1 or later):

```php
foreach ($client->channels()['channels'] as $channel) {
    $client->withChannel($channel['id'], fn () => $client->subscribers->list());
}
```

---

## Webhooks

```php
use Broadcast\Webhook;

$valid = Webhook::verify(
    $rawBody,                    // the raw body, not a re-encoded array
    $_SERVER['HTTP_X_BROADCAST_SIGNATURE'] ?? null,
    $_SERVER['HTTP_X_BROADCAST_TIMESTAMP'] ?? null,
    getenv('WEBHOOK_SECRET') ?: null,
);

if (!$valid) {
    http_response_code(401);
    exit;
}
```

HMAC-SHA256 over `timestamp.payload`, `v1,<base64>` header format, 5-minute
timestamp tolerance, `hash_equals` comparison. `verify` returns `false` for
every rejection rather than distinguishing them.

Pass the **raw** request body (`file_get_contents('php://input')`). Re-encoding
a decoded array changes the bytes and verification will fail.

`Webhook::eventTypes()` lists all 37 event names. `Webhook::SUBSCRIBER_EVENTS`
includes `subscribers.purged` and `subscribers.purge_failed`: a purge of the
whole list sends one of these instead of a `subscriber.deleted` per subscriber.

```php
$client->webhookEndpoints->deliveries($endpointId, ['page' => 1]); // each item carries webhook_event_id
// Broadcast 3.14+: send a delivery's event again now, as a new delivery with the same
// event id (drop event ids you already handled) and a new timestamp and signature.
// status is 'queued', or 'held' while the endpoint is delayed.
$client->webhookEndpoints->retryDelivery($endpointId, $deliveryId);
```

---

## Using Your Own HTTP Client

The bundled `CurlHttpClient` keeps installation dependency-free. To route
requests through Guzzle, Symfony HttpClient, or a PSR-18 client, implement
`Broadcast\HttpClientInterface` — one method — and pass it as `httpClient`:

```php
$client = new Client([..., 'httpClient' => new MyPsr18Adapter($psr18)]);
```

The interface is deliberately smaller than PSR-18: PSR-18 would pull in
`psr/http-message`, `psr/http-factory` and a concrete implementation for what is
one request and one response.

---

## API Token Permissions

Each token can be scoped to specific resources. Use the minimum permissions your
integration requires.

| Resource | Read permission | Write permission |
|----------|----------------|------------------|
| Transactional Emails | `transactionals_read` -- get delivery status | `transactionals_write` -- send emails |
| Subscribers | `subscribers_read` -- list, find | `subscribers_write` -- create, update, tag, deactivate, unsubscribe, redact |
| Sequences | `sequences_read` -- list, get, list steps, draft | `sequences_write` -- create, update, delete, manage steps, publish, discardDraft, enroll subscribers |
| Broadcasts | `broadcasts_read` -- list, get, statistics | `broadcasts_write` -- create, update, delete, send, schedule |
| Segments | `segments_read` -- list, get | `segments_write` -- create, update, delete |
| Templates | `templates_read` -- list, get, channel design | `templates_write` -- create, update, delete |
| Opt-In Forms | `opt_in_forms_read` -- list, get, analytics | `opt_in_forms_write` -- create, update, delete, create_variant, duplicate |
| Email Servers | `email_servers_read` -- list, get | `email_servers_write` -- create, update, delete, test_connection, copy_to_channel (admin) |
| Webhook Endpoints | `webhook_endpoints_read` -- list, get, deliveries | `webhook_endpoints_write` -- create, update, delete, test, retryDelivery |
| Autopilot | `autopilot_read` -- list, get, runs | `autopilot_write` -- create, update, delete, activate, pause, deactivate, trigger_run |
| Channel Settings | `channel_settings_read` -- channelSettings get, channelDesign get | `channel_settings_write` -- channelSettings update, channelDesign update |
| File Assets | `file_assets_read` -- list, get | `file_assets_write` -- upload, uploadBase64, delete |

---

## Troubleshooting

### `AuthenticationException` (401)

- **Check the token:** it must be an API key from **Settings > API Keys**, not a
  password or a session cookie.
- **Check the host:** pointing at the wrong instance produces a valid-looking
  401, because the token is unknown there.

### `AuthorizationException` (403)

The token is valid but lacks the permission for that call. Check the table
above, then re-issue the key with the resource enabled — permissions are fixed
at creation.

### `ValidationException` (422) on a repeated send

If you reused an `idempotency_key` with a *different* payload, the API rejects
it: the key is fingerprinted over method, path and body. It means "this key was
already used for something else", not that the email was invalid. Use a new key.

### Emails accepted but never delivered

Call `$client->status()`. If `readiness.transactionals` is `false`, the channel
has no usable email server or sender identity — the API accepts the request and
the send stalls. On a demo instance, sends are always accepted and never
delivered.

### `ApiException` mentioning a redirect

Your `host` is wrong — usually `http` instead of `https`, or a bare apex that
redirects to `www`. The client refuses to follow redirects on writes, and never
across hosts, because every request carries your API token. Set `host` to the
final URL.

---

## Development

```bash
composer install
composer test          # mocked HTTP, no network
composer analyse       # PHPStan level 8
composer check         # both
```

CI runs the suite on PHP 8.1 through 8.5 and against both the oldest and newest
allowed `psr/log`, plus PHPStan level 8 on the highest version.

---

## Documentation

- **[PHP SDK guide](https://sendbroadcast.net/docs/php-sdk)** — the same material as this README, on the docs site
- **[API reference](https://sendbroadcast.net/docs/api-authentication)** — endpoints, parameters, and permissions
- **[API response warnings](https://sendbroadcast.net/docs/api-response-warnings)** — why a 2xx can still tell you something went wrong
- **[Webhook endpoints](https://sendbroadcast.net/docs/api-webhook-endpoints)** — signature format and event types
- **[Agents CLI](https://sendbroadcast.net/docs/agents-cli)** — the same credentials, from a terminal

### Other SDKs

| Language | Package | Repository |
|---|---|---|
| PHP | broadcast/broadcast-php | this repository |
| Ruby | [broadcast-ruby](https://rubygems.org/gems/broadcast-ruby) | [broadcast-ruby](https://github.com/send-broadcast/broadcast-ruby) |
| Node / TypeScript | @send-broadcast/sdk | [broadcast-node](https://github.com/send-broadcast/broadcast-node) |
| Python | broadcast-python | [broadcast-python](https://github.com/send-broadcast/broadcast-python) |

All four cover the same 104 operations and behave the same way on the wire — the transport contract (warnings, idempotency, rate-limit handling, redirect safety, credential redaction) is identical across languages.

---

## License

MIT
