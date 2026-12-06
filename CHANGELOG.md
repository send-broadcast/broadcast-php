# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Added

- `sequences->diagnostics($id)`: why subscribers do or do not get the sequence email, in one read,
  `GET /api/v1/sequences/{id}/diagnostics` (Broadcast 3.13).
- `broadcasts->diagnostics($id)`: why a broadcast is slow, stuck or failing (progress, pacing, errors, server room,
  an estimate and findings), `GET /api/v1/broadcasts/{id}/diagnostics` (Broadcast 3.13).
- `emailServers->usage($id)`: the hourly limit used by email type, room left per type, a provider block, what waits
  for room and findings, `GET /api/v1/email_servers/{id}/usage` (Broadcast 3.13).
- `channelHealth()` (`discovery->channelHealth()`): what is wrong in the channel; each finding names the
  diagnostics call to make next, `GET /api/v1/channel_health` (Broadcast 3.13).
- `sequences->listSubscribers` takes optional filters `status`, `stepId` and `waitingForRoom` (Broadcast 3.13),
  sent only when given.
- `broadcasts->rendered($id, subscriberId: null)`: the email as the send builds it (subject, preheader, html,
  text), with the merge tags run for one subscriber or the preview's sample values,
  `GET /api/v1/broadcasts/{id}/rendered` (Broadcast 3.14).
- `subscribers->engagement(email: | id:, type: null, page: null)`: a subscriber's sends, opens, clicks, bounces,
  complaints and unsubscribes, newest first, `GET /api/v1/subscribers/engagement` (Broadcast 3.14).
- `webhookEndpoints->retryDelivery($id, $deliveryId)`: send a delivery's event again now, as a new delivery with
  the same event id, `POST /api/v1/webhook_endpoints/{id}/deliveries/{delivery_id}/retry` (Broadcast 3.14).
  Delivery items from `deliveries` now carry `webhook_event_id`.
- Sequence drafts (Broadcast 3.14): while subscribers are on a sequence, step writes go to an unpublished draft
  (warning `saved_to_draft`). `sequences->draft($id)` shows what publishing changes and who moves where,
  `GET /api/v1/sequences/{id}/draft`; `sequences->publish($id)` makes the draft live,
  `POST /api/v1/sequences/{id}/publish` (ValidationError with a code when it cannot); `sequences->discardDraft($id)`
  drops it, `DELETE /api/v1/sequences/{id}/draft`.
- `sequences->listSteps`, `getStep` and `get` (with `includeSteps: true`) take an optional `version` (`'live'` or
  `'draft'`, Broadcast 3.14), sent only when given. Sequences now carry `live`, `has_draft` and `published_at`;
  steps carry `draft`.

## [0.10.1] - 2026-11-17

### Fixed

- `sequences->addSubscriber` and `sequences->removeSubscriber` sent an unwrapped body (`['email' => ...]`), and the
  server answered 400. The client now sends `['subscriber' => ['email' => ..., 'first_name' => ..., 'last_name' => ...]]`.
  The call signatures do not change; an array that already has `subscriber` is sent as is.
- `broadcasts->create` and `update`, `sequences->create` and `update`, and `sequences->createStep` and `updateStep` sent
  a flat body. The server reads `params.require(:broadcast)`, `:sequence` and `:sequence_step`, and dropped
  `taggify_list` (broadcasts, steps) and `email_headers` (broadcasts) without an error. The client now nests the
  attributes under `broadcast`, `sequence` and `sequence_step`. The call signatures do not change; an array that
  already has the wrapper key is sent as is.

## [0.10.0] - 2026-11-11

### Added

- `$client->channels()` (`$client->discovery->channels()`): the channels the token can reach, `GET /api/v1/channels`
  (Broadcast 3.1). Every channel for an admin token, its own channel for a channel token, with `token_type`.

## [0.9.0] - 2026-11-07

### Removed

- **Breaking:** `$client->migration` (`Broadcast\Resources\Migration`):
  `manifest`, the 19 export collections, `eachRecord` and `downloadFileAsset`.
  Broadcast 3 removes the `/api/migration/v1` export API. A server before 3.0
  still serves it; stay on 0.8.x to keep using it.

### Fixed

- No "curl_close() is deprecated" notice on PHP 8.5: the transport no longer
  calls `curl_close()` (a no-op since PHP 8.0).

## [0.8.0] - 2026-10-17

### Added

- `OptInForms::TRIGGER_FREQUENCIES` includes `once_per_days` (Broadcast 2.49): the popup shows
  again after `trigger_settings.frequency_cookie_days` days, a whole number, 1 or
  more; blank means 30. The client still sends any word as it is, so nothing
  changes for a server before 2.49, which refuses the word with 422.

## [0.7.0] - 2026-10-16

### Added

- `$client->channelSettings->get()` and `->update($settings)` for
  `GET`/`PATCH /api/v1/channel/settings` (Broadcast 2.46.0): general, sender,
  unsubscribe page (with the privacy policy and legal notice links),
  confirmation page and opt-in forms (`opt_in_forms.match_brand_kit`) settings. Needs the new `channel_settings` permissions.
- `$client->channelDesign->update($kit)` for `PATCH /api/v1/channel/design`
  (Broadcast 2.46.0): change the brand kit. Needs `channel_settings_write`.
  The logo is the `logo_url` of an image in the channel's file library.
- `$client->fileAssets` for `/api/v1/file_assets` (Broadcast 2.48.0), the
  channel's file library: `list`, `get`, `upload` (multipart/form-data from a
  path or a stream), `uploadBase64` (JSON with base64 `data`) and `delete`.
  PNG, JPEG or GIF under 10 MB. Deleting a brand kit logo throws
  `ValidationException` (422). Needs the new `file_assets` permissions.

## [0.6.0] - 2026-10-10

### Added

- `email.send_delayed` and `broadcast.batch_completed` in `Webhook::eventTypes()`
  (and in `Webhook::EMAIL_EVENTS` / `Webhook::BROADCAST_EVENTS`), matching the
  server (Broadcast 2.43.0). `email.send_delayed` fires when a transactional
  email waits for room under its server's hourly limit.
- `excluded_segment_ids` on broadcasts, sequences and autopilots: segments a
  send never reaches. The server refuses a segment that is both sent to and
  excluded with 422.
- `subscribers->create(['unsubscribed_at' => ...])`: creates a subscriber who
  has already unsubscribed, in one request, with any token. Before, the server
  ignored the field and a migration had to create, then unsubscribe.

- `OptInForms::TRIGGER_FREQUENCIES`: the words `trigger_settings['frequency']`
  accepts (`always`, `every_visit`, `once_per_session`, `once_per_day`,
  `once_per_week`, `once`).

### Changed

- Opt-in forms: the server now refuses an unknown `trigger_settings`
  frequency word with 422 (`ValidationException`). Before, it saved any word,
  and an unknown one showed the popup on every visit. The client still sends
  what it is given.

## [0.5.0] - 2026-10-06

### Added

- `$client->topics` for `/api/v1/topics` (subscriber topics): `list`, `get`,
  `create`, `update`, `delete`. Topics use the subscriber permissions.
  Broadcasts and sequences accept `topic_id`.
- `$client->subscribers->update($email, $attrs, 'merge')`: change only the
  custom_data keys sent; `null` deletes a key. The default stays replace.
- `subscriber.preferences_updated` webhook event type, in
  `Webhook::SUBSCRIBER_EVENTS` and `Webhook::eventTypes()` (now 35).

## [0.4.0] - 2026-10-03

### Added

- `$client->migration->unsubscribedEmails()` for
  `GET /api/migration/v1/unsubscribed_emails`, the channel's own suppression
  list; `eachRecord('unsubscribedEmails')` pages it. `suppressions` returns only
  the global suppression list, so an export needs both.

## [0.3.1] - 2026-09-25

No code changes. Packagist had recorded an earlier commit for 0.3.0, so this
release publishes the same code under the current commit.

## [0.3.0] - 2026-09-25

### Added
- `subscribers.purged` and `subscribers.purge_failed` webhook event types, in
  `Webhook::SUBSCRIBER_EVENTS` and `Webhook::eventTypes()` (now 34). A purge of
  the whole list sends one of these instead of a `subscriber.deleted` per
  subscriber.
- `$client->users` — user management (list/get/create/update/deactivate/
  activate/delete), channel permissions (`channelPermissions`,
  `setChannelPermissions`, `removeChannelPermissions`,
  `bulkChannelPermissions`), and system permissions (`systemPermissions`,
  `updateSystemPermissions`). All operations require an admin (system) API
  token; sudo users are read-only and sudo can never be granted.
  `setChannelPermissions`/`bulkChannelPermissions` require exactly one of
  `permissions`, `role`, or `preset_id`, throwing `InvalidArgumentException`
  otherwise.
- `BaseResource::httpPut()`, for the channel-permissions replace-the-record
  endpoint.
- `$client->channelDesign->get()` for `GET /api/v1/channel/design`: the
  token's channel brand kit, fully resolved. Read-only; needs `templates_read`.

## [0.2.0] - 2026-07-28

A minor rather than a patch bump: `Response` now rejects an operation it
previously accepted. The old behaviour produced an incoherent body, so nothing
sensible depended on it, but code that ran before can now throw — and that is a
breaking change however unlikely it is to bite.

### Changed
- **`Response` rejects appending.** `$response[] = $value` now throws
  `LogicException`. A Response wraps a JSON object; appending created an integer
  key beside the string ones, leaving a body that was neither an object nor a
  list, and contradicted the declared `array<string, mixed>`. Assign a key
  instead. Found by PHPStan, pinned by a test.

### Added
- PHPStan level 8, wired into `composer analyse` and CI. The transport boundary
  is now typed precisely: HTTP verbs are a literal union and paths are
  `non-empty-string`, so the cURL option types can be verified rather than
  assumed.

## [0.1.0] - 2026-07-27

First release. Feature parity with `broadcast-ruby` v0.3.0 — the reference
implementation — verified at **104/104 API operations** by the coverage report
in the `broadcast` repo.

### Transport
- Required explicit `host`, with `BROADCAST_HOST` / `BROADCAST_API_TOKEN` env
  fallbacks matching the Broadcast CLI's config keys
- Bearer auth, `User-Agent: broadcast-php/<version>`
- Response warnings surfaced, with `log` / `raise` / `ignore` modes
- `Idempotency-Key` request header and `isIdempotentReplay()` detection
- `X-RateLimit-*` parsing; 429 retry honouring `Retry-After`, bounded by
  `maxRetryDelay`
- Retries on timeout and 5xx with linear backoff; 422 is never retried
- Typed exceptions for 401/403/404/409/422/429/5xx
- Redirects followed on GET only, never across hosts — the request carries a
  bearer token, and `CURLOPT_FOLLOWLOCATION` would take it along
- Raw response path for `text/plain` (`/api/v1/skill`) and binary file assets
- Channel scoping via `broadcastChannelId` and `withChannel()`
- Debug logging that never emits credentials or request bodies

### Resources
Subscribers, broadcasts (incl. statistics), sequences (incl. steps), segments,
templates, opt-in forms, email servers, webhook endpoints, transactionals,
autopilot, discovery, and the 20 migration/export operations.

### Non-negotiables carried over from the Ruby gem
- **Credential redaction guard** on email servers and autopilot, so a
  fetch-modify-save cannot overwrite a real credential with bullet characters
- Webhook HMAC-SHA256 verification with a 5-minute window and `hash_equals`
- No credentials or subscriber emails in debug output

### Verification
Suite run on PHP 8.5.8 / PHPUnit 11.5.56: **112 tests, 316 assertions, 0
failures**. The webhook signature was cross-checked against the Ruby, Node and
Python SDKs — all four produce a byte-identical HMAC for the same payload,
timestamp and secret.

### Notes
- Booleans are serialised as `true`/`false` in query strings. PHP casts `true`
  to `"1"`, which Rails does not read as true.
- The transport seam is a one-method `HttpClientInterface` rather than PSR-18,
  so the package installs without `psr/http-message` and friends. A PSR-18
  client adapts onto it in a few lines.
