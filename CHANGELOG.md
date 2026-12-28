# Changelog

All notable changes to `abeon/sdk` are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/); this package is pre-1.0.

## [0.28.0] — unreleased

### Added

- `Abeon\SDK\Mcp` (ADR-0046): `JwtValidator::decodeAgent()`, the `abeon.agent` middleware for an application's internal `/mcp`, and `AgentTool`, whose permission and level are checked on every call and whose calls are written to the audit log. Needs `laravel/mcp` in the application.
- `OutboundClient::send()` takes `keepBytes` for callers that need more than the 1 KB excerpt.

### Changed

- `mcp` is a platform service that may sign without an organisation binding (ADR-0039). A service that sets `ABEON_UNBOUND_SERVICES` itself has to add it.

## [0.27.3] — 2026-12-28

### Added

- Signed event envelopes (`docs/event-signing.md`). `OutboxDrainer` adds a `signature` field — a compact RS256 JWS by the service's own key (`ABEON_SERVICE_JWT_PRIVATE_KEY` / `ABEON_SERVICE_JWT_KID`) over `event_id`, `event_type`, `source`, `org_id` and a SHA-256 of the canonical envelope. Without a key it publishes unsigned, as before.
- `EventConsumer` verifies the signature with the JWKS and the ADR-0039 key bindings. A forged or tampered envelope is dead-lettered (`event-consumer.signature-rejected`); a verified one reaches handlers with `Event::$verifiedSource`, `Event::$verifiedOrgId` and `isVerified()`.
- `abeon.events.require_signature` (`ABEON_EVENTS_REQUIRE_SIGNATURE`, default `false`) dead-letters unsigned events.
- `JwtValidator::decodeEventSignature()`; `schemas/events/_envelope.json` has the optional `signature`.

## [0.27.2] — 2026-12-28

### Fixed

- Token refresh reads Auth's `Set-Cookie` whatever its case and forwards the browser's `User-Agent` and address (`X-Forwarded-For`) to Auth.
- The handoff callback refuses a `next` with control characters, so `/\t/evil` cannot become `//evil`.

### Changed

- `/health/ready` answers `{"status": "...", "checks": {"db": "up|down|degraded"}}`; error messages and latency go to the log (`abeon.health.check-failed`), not the response.
- CORS refuses `*` when `APP_ENV=production`: the allow-list is treated as empty and `abeon.cors.wildcard-refused-in-production` is logged.
- `ABEON_TRUSTED_PROXIES` defaults to `10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,127.0.0.1` instead of `*`, so a public peer can no longer pick its own address with `X-Forwarded-For`. Set `ABEON_TRUSTED_PROXIES=*` to get the old behaviour, or your ingress CIDR if it is public.

## [0.27.1] — 2026-12-28

### Fixed

- A JSON request without a session gets a 401 problem response instead of a redirect to the login screen.
- An Inertia visit to an instance's own address is sent to the platform with 409 and `X-Inertia-Location` instead of a cross-origin redirect.
- The entitlement refusal is `Abeon\SDK\Panel\AppNotEntitled` (403), so applications can render their own page for it.

### Added

- Notifications carry an optional `org_id` in the schema.

## [0.27.0] — 2026-12-18

### Changed

- `chrome.nextUi` ("Nowy wygląd") now defaults to true: the redesigned shell is on unless the user turns it off.

## [0.26.1] — 2026-12-18

### Fixed

- Preferences accept `chrome.shortcuts` (single-key shortcuts on/off, default true) and `chrome.nextUi` ("Nowy wygląd (beta)", default false). Both switches in the shared Settings page were answered with 422 "Unknown chrome preference".

## [0.26.0] — 2026-12-02

### Changed

- Theme profiles (`Accent::NAMES`) are now `cyberstudio`, `light`, `graphite`, `contrast`, `indigo`
  and `violet`. `contrast` is new: a high-contrast profile for accessibility.
- Retired names keep working: `Accent::normalize()` reads `blue`, `emerald` and `orange` as
  `cyberstudio` and `rose` as `violet`. The preferences endpoint accepts them and stores the new
  name; a stored value is read as the new name; `Tenant::accent` is normalised and an unknown value
  becomes `null`.

## [0.25.0] — 2026-11-27

### Added

- `Ai::complete()` options `model` (a model for this call only, checked by the gateway against the
  feature) and `max_cost_usd` (the upper estimate; the gateway refuses with `402 ai-cap-reached` a call
  that could take the month past the limit).
- `Ai::status()` gives each feature its model name and prices per million tokens with the markup, and
  the organisation's `confirm_above_usd`; `Ai::updateSettings()` takes `confirm_above_usd`.

## [0.24.0] — 2026-11-27

### Added

- `Ai::models(feature)`: models from the gateway's catalogue that can do the feature, with prices per
  million tokens, image input, structured output and the free flag.
- `Ai::settings()` / `Ai::updateSettings()`: the organisation's model per feature (or the platform
  default), free mode with a named consent and what happens when no free model answers
  (`paid` or `stop`), and the billing markup.
- `Ai::usage(month, scope)`: the month as billed, by application, feature, model and day, plus the
  latest calls without content; `scope: organisation` covers every application.
- `Ai::complete()` takes `user_id` and returns `free` and `attempts`; new refusals `409
  ai-model-unavailable` and `503 ai-free-exhausted`. `usage.cost_usd` is now the billed cost.

## [0.23.0] — 2026-11-19

### Added

- `Panel` (`Abeon\SDK\Panel\…`): the PHP side of a business application's panel, until now copied into
  every application. `AbeonWebAuth`, `EnsureAppEntitled`, `EnsurePanelSurface`, `ScopeCookiesToBasePath`,
  `SendPanelToPlatform`, `RequireSameOrigin`, `SecurityHeaders`, `TokenRefresher`, `RefreshedSession`,
  `PreferencesReader`, `WrongOrganisation`, `AuthProxyController`, `NotificationProxyController` (over the
  `ProxiesToService` trait) and `HandoffCallbackController`. Background in `docs/notes/` (token-refresh,
  service-proxy, web-auth, host-handoff, app-entitlement, path-prefix, public-surface, inertia-shared-props).
- `Panel::routes()` registers `/auth/callback`, `/broadcasting/auth` and the `/api/v1/auth/*` and
  `/api/v1/notifications/*` proxies; the proxies run `RequireSameOrigin`. `Panel::WEB_MIDDLEWARE` is the
  `web` group's prefix (`SecurityHeaders`, `ScopeCookiesToBasePath`, `EnsurePanelSurface`,
  `SendPanelToPlatform`). `Panel::props($request)` is the `abeon` Inertia prop.
- `AbeonWebAuth` throws `WrongOrganisation` (a 403 `HttpException` carrying `instanceOrgId`) for a token of
  another organisation, so an application can render the switch page; other 403s stay `abort(403)`. It
  answers an Inertia visit without a session with `409` + `X-Inertia-Location` and needs no Inertia package.
- `Files\FoldersController`: the library's folder tree and tag list over the module's `folders`/`tags`.
- Config: `auth.ui_url` (`ABEON_AUTH_UI_URL`), `public_host`, `platform_url`, `unified.url`,
  `refresh.lock_store`.

### Upgrading an application (from a copied panel)

Delete `app/Auth/{PreferencesReader,RefreshedSession,TokenRefresher,WrongOrganisation}.php`,
`app/Http/Controllers/{AuthProxyController,HandoffCallbackController,NotificationProxyController}.php`,
`app/Http/Controllers/Concerns/ProxiesToService.php`, `app/Http/Controllers/Files/FoldersController.php`,
`app/Http/Middleware/{AbeonWebAuth,EnsureAppEntitled,EnsurePanelSurface,ScopeCookiesToBasePath,SendPanelToPlatform,RequireSameOrigin,SecurityHeaders}.php`
and the matching `docs/notes/*.md`. Then:

- `bootstrap/app.php`: `$middleware->web(prepend: Panel::WEB_MIDDLEWARE)`; any reference to the
  deleted middleware or `App\Auth\WrongOrganisation` points at `Abeon\SDK\Panel\…`.
- `routes/web.php`: replace the callback, broadcasting and proxy routes with `Panel::routes()`; use
  `Abeon\SDK\Panel\AbeonWebAuth`/`EnsureAppEntitled` and `Abeon\SDK\Files\FoldersController`.
- `HandleInertiaRequests::share()`: `'abeon' => fn () => Panel::props($request)`.
- Tests that faked `App\Auth\TokenRefresher` use `Abeon\SDK\Panel\TokenRefresher`.

## [0.22.0] — 2026-11-18

### Added

- `Theme\Accent`: `graphite` and `light` theme profiles. Each name is now a profile pairing a sidebar, an accent and a primary colour in `@abeon/ui` 1.10.0.

## [0.21.0] — 2026-11-16

### Changed

- `Theme\Accent`: `cyberstudio` (Cyberstudio's brand: ultramarine and cyan) is the default; `indigo` stays as a choice.

## [0.20.1] — 2026-11-16

### Fixed

- `fixtures/tenant.json` carries `accent`, so the tenant DTO round-trips against it.

## [0.20.0] — 2026-11-16

### Added

- `DTO\Tenant::$accent` and `accent` in `dto/tenant.json`: the organisation's chrome accent, null for the default.

## [0.19.0] — 2026-11-16

### Added

- `Theme\Accent`: the chrome's accent palette (`indigo` default, `blue`, `emerald`, `violet`, `rose`, `orange`).
- Preferences: `chrome.accent` (null = as the organisation), refused when outside the palette; schema and
  fixture updated (ADR-0009 amendment).

## [0.18.0] — 2026-11-05

### Added

- `Ai\Ai` (ADR-0020): `complete($feature, $messages, $options)` calls the AI gateway; `status()` says
  whether the organisation and this application may use AI, with the cap and what is used. Config
  `abeon.ai.service` (default `unified`) and `abeon.ai.timeout` (90 s).
- A completion is sent once, never retried: the gateway charges every call it forwards.

## [0.17.0] — 2026-10-30

### Added

- `Integrations\Secrets` (ADR-0038): `get($provider)` reads the organisation's key from the vault in AbeonUnified,
  cached in the process for five minutes only; `reportTest($provider, $ok)`.

## [0.16.1] — 2026-10-30

### Changed

- `cms.form.submitted`: `context.type` may also be `collection_item` (Abeon CMS, etap 5).

## [0.16.0] — 2026-10-30

### Added

- Audit log (ADR-0042): `Audit\AuditLog::record()`, the `Audit\Audited` trait for Eloquent models, the
  `abeon_audit_log` table (`vendor:publish --tag=abeon-audit-migrations`) kept append-only by database
  triggers, `abeon:audit:check` and `abeon:audit:prune` (`abeon.audit.retention_days`, 730 by default,
  never below 365).
- `User::$actorId`: the person really acting when a token is impersonated (`act.sub`, ADR-0001).

## [0.15.1] — 2026-10-30

### Added

- Event schemas `cms.page.published` and `cms.page.unpublished` (Abeon CMS, etap 6).
- Event schemas `cms.form.submitted`, `cms.submission.erased` and `cms.message.requested` (Abeon CMS, etap 7).
- `MessageRequest` takes an optional reply address (`replyToEmail`, `replyToName`), sent as `reply_to` and only when
  given; `message-requested.json` describes it. AbeonUnified sets it as the mail's `Reply-To`.

## [0.15.0] — 2026-10-30

### Added

- `Http\Outbound\OutboundClient` (ADR-0041): the one way to call an address a client typed in. HTTPS only (plain
  HTTP only when a caller asks for it to check whether a link answers), host resolved once and the connection
  pinned to the checked address, every resolved address must be public (`AddressPolicy`: private, loopback,
  link-local with the metadata address, carrier NAT, multicast, IPv4-mapped IPv6, plus `abeon.outbound.denied_cidrs`
  for the cluster's ranges), no redirects (a 3xx is `OutboundResponse::REDIRECT`), connect 3 s, total 10 s, at most
  64 KB read and 1 KB kept. `refusal()` validates a URL when it is saved.

## [0.14.2] — 2026-10-30

### Fixed

- **The Gate bridge checked permissions against the first request's user.** `PermissionsServiceProvider` is a
  singleton attached to the Gate once and held the `AuthContext` it was built with, while `AuthContext` is
  scoped to a request. Under Octane, or any process serving more than one request, `can:` middleware answered
  for whoever the first request belonged to. It now resolves the current `AuthContext` on every check; the
  constructor takes a `Closure(): AuthContext`. php-fpm deployments were not affected, one request per process.

## [0.14.1] — 2026-10-29

### Fixed (review of the files module, 2026-10-29)

- `ObjectPath` refuses a `public` segment below the visibility: the container's anonymous grant
  spans slashes, so `svc/private/public/x` was publicly readable. AbeonUnified refuses it too.
- `Files::reconcile()` lists only the module's own prefixes (`files/`, `thumbnails/`, `private/uploads/`);
  it used to treat every other object under `{service}/` as an orphan and delete it after 7 days.
- `Uploads::complete()` claims the file atomically, so racing calls start one job; a failed multipart
  assembly is `FileRejected::MISSING_OBJECT`, not a 500.
- `ProcessFile` receives the ETag `complete()` checked and refuses bytes written over the staging key
  since, then sniffs the downloaded file again; parser failures (`Processing\ToolFailed`) mark the
  file failed at once instead of retrying; `$timeout` is 900 s; `FileReady` is dispatched before the
  staging object is removed, and a failed removal no longer fails the job.
- The quota check counts uploads still pending or processing.
- `Toolbox` also limits file size, CPU time and open files, and gives each job its own `HOME`/`TMPDIR`.
- `prune-pending` also removes abandoned uploads that were trashed.

## [0.14.0] — 2026-10-29

### Added

**Files module, core (ADR-0037, Files PRD §5.1).**

- `Files\Uploads`: `begin()` records a pending file and signs an upload to a private staging key, or opens a
  multipart upload above `abeon.files.multipart_threshold`; `partUrl()`; `complete()` checks the stored size
  and the type by content (first 64 KiB, `finfo`) before the file moves to `processing`. A mismatch marks it
  `failed` and deletes the staged object.
- `Files\FilePolicy` (`abeon.files.types`: type => maximum bytes), organisation quota checked at `begin()`,
  `duplicateOf` when the caller sends a SHA-256 of a ready file.
- `Files\Files`: `find`, `publicUrl`, `readUrl`, `trash`, `restore`, `purge`; commands
  `abeon:files:prune-pending` and `abeon:files:purge-trash`.
- Migrations `files`, `file_variants`, `file_usages`, `folders`, `tags`, `file_tag`, published with
  `vendor:publish --tag=abeon-files-migrations` and not loaded by default.
- `Files\Processing\ProcessFile` (queue `abeon.files.queue`, default `files`), dispatched by `complete()`:
  the original rotated upright and re-encoded without EXIF/XMP/IPTC (colour profile kept), WebP and fallback
  variants from `abeon.files.presets` (`inside`, or `cover` around the focal point), PDF page count and a
  first-page preview, real SHA-256, then status `ready` and the Laravel event `Files\FileReady`.
  `Files::setFocalPoint()` remakes the variants.
- Parsers run through `Files\Processing\Toolbox`: libvips and poppler as separate processes with none of the
  application's environment, `VIPS_BLOCK_UNTRUSTED=1`, `prlimit` on address space and a timeout; images
  over `abeon.files.processing.max_pixels` fail with `too_many_pixels`. Requires `libvips-tools`,
  `poppler-utils` and `util-linux` in the image.
- `Files\UsesFiles` trait: a model lists the file uuids it uses (`usedFileUuids()`, optional
  `fileUsageLabel()`/`fileUsageUrl()`) and `file_usages` follows every save; a force delete removes the rows,
  a soft delete keeps them. `Files::trash()` refuses a file in use with `FileRejected::IN_USE` and the list in
  `$usages`; `Files::purge()` (erasure) removes it with its usages.
- `Files::reconcile()` and `abeon:files:reconcile`: records against the objects under `{service}/`, reports
  missing objects (exit code 1) and orphans, deletes orphans older than `--orphan-days` (7).
- `Files\StorageQuotaWarning`: raised at most once a day when an upload would take the organisation past
  80% of its quota.
- Schema `http/storage-objects.json` for the storage endpoints beside `sign`.
- Requires `illuminate/bus`, `illuminate/queue`, `illuminate/cache`, `illuminate/events` and
  `symfony/process` directly.
- `Storage\ObjectStore`: `head`, `list`, `usage`, `beginMultipart`, `partUrl`, `completeMultipart`,
  `abortMultipart` (Unified endpoints added 2026-10-29).

## [0.13.0] — 2026-10-29

### Changed

**A business application's service key signs for one organisation only (ADR-0039).**

- `JwtValidator` refuses a service token when the key's `abeon_org_id` (`JwtValidator::JWK_ORG`)
  differs from the token's `org_id`, or when the key has no organisation and the service is not a
  platform service.
- Platform services are listed in `abeon.auth.unbound_services` (env `ABEON_UNBOUND_SERVICES`, default
  `auth,unified,auth-ui,provisioner`); `AbeonConfig::unboundServices()` reads it.
- **Breaking for deployments:** Auth must publish bound keys (`{service}@{orgId}.json`) before services
  upgrade, or instance tokens are refused.

## [0.12.0] — 2026-09-30

### Removed

**Surface with no caller in any of the four services, after a repo-wide audit.** Everything here had
zero call sites across `abeon-auth`, `auth-ui`, `abeon-unified` and `abeon-boilerplate-inertia`, and
comes back with its first real user rather than waiting for one.

- `Tenancy\TenantScope` and `Tenancy\BelongsToTenant` — no model on the platform used the trait; every
  tenant filter is a hand-written `where('org_id', …)`. `TenantContext` stays.
- `src/helpers.php` (`abeon_user()`, `abeon_correlation_id()`) and its `autoload.files` entry — the file
  loaded on every request in four services for two functions nobody called.
- `Auth\Endpoints\AppsController` — Auth wrote its own because this one cannot resolve `enabled` per
  organisation, which its own docblock said.
- `Notifications\Notifier`, `NotificationRequest`, `NotificationChannel` — no publisher.
- `Auth\PermissionsDeclarator`, `abeon:permissions:declare`, `DTO\Permission` — ADR-0024's federated
  catalogue has no consumer.
- `Services\ServiceRegistry`, `abeon:registry:register` — Unified fills its registry from its own import.
- `abeon:config:validate` — `AbeonConfig` already throws a named exception per missing key.
- `Events\EventUpcaster` and the upcast loop, `Events\AcceptsEventVersions` — zero implementations; the
  consumer accepts major version 1, which is every event on the platform.
- `DTO\SearchResult`, `DTO\Pagination` — no references. Their JSON Schemas stay: they are the contract
  `@abeon/sdk-ts` mirrors.
- `Uuid::isValid()` — `CorrelationIdMiddleware` deliberately accepts any UUID shape via `isWellFormed()`.
- A `vendor/` copy committed under another name: 9372 files, 95 MB, gone from the index.

## [0.11.4] — 2026-09-29

### Changed

- **`ObjectStore::uploadUrl()` requires the content type.** ADR-0034 §4 signs it into the address and
  AbeonUnified refuses a `put` without one, so the optional parameter promised a call the platform
  answers with a 422 — and a signature obtained without a type would have been a general-purpose write
  handle for that key. Callers that already pass one are unaffected.

## [0.11.3] — 2026-09-29

### Fixed

- **The readiness probe no longer resolves a user.** `routes/health.php` gained `throttle:60,1` in
  0.11.2, and the unnamed form keys itself through `ThrottleRequests::resolveRequestSignature()`, which
  calls `$request->user()` and boots the configured guard. A service that declares a guard with no
  driver — on purpose, because identity comes from the token — then answered **500** on
  `/health/ready`, which a kubelet reads as a pod that is not ready. The route now uses
  `throttle:abeon-health`, a named limiter registered by `AbeonServiceProvider` and keyed on the
  address; the limit itself is unchanged.

## [0.11.2] — 2026-09-28

### Fixed

- **The consumer validates the whole envelope.** ADR-0002 says a message that does not conform to
  `_envelope.json` is refused; the check was two of its nine required fields, and `org_id` was read
  as `(int) $value` — so `true` became organisation 1 and a string became organisation 0, silently,
  and a handler wrote them as if they were meant.
- **`crm.#` matches `crm`**, as AMQP matches it. The regex required the separator, so the broker
  routed messages this service then acked with nothing done.
- **`correlation_id` and `service` are top-level fields** of a log line rather than members of
  `extra`. Loki's `| json` flattens a nested object to `extra_correlation_id`, so ADR-0003's own
  payoff query matched nothing.
- **An inbound `X-Correlation-ID` is kept whatever UUID version it carries.** Strictly v4 until
  now, which replaced a v7 — a shape this platform mints — and every upstream gateway's id.
- **A permission declaration is checked before it is published**, against the pattern
  `schemas/events/service.permissions.declared.json` pins (ADR-0024 refuses wildcards on the wire).
- **Unknown keys inside `chrome` are refused** (ADR-0009 §Validation). They were stored, echoed
  back as saved, and never applied.
- **`OutboxLagCheck` counts rows that exhausted `max_attempts` separately** instead of measuring
  lag from them, so one permanently failed event no longer pins the probe at `degraded` for ever.
- **A bound instance carries its organisation.** `TenantContext` falls back to `ABEON_ORG_ID`, so a
  queued job or console command in a client's instance no longer publishes `org_id: null`
  (ADR-0031 §4).
- **An unknown name in `ABEON_HEALTH_CHECKS` is logged** rather than silently skipped, and
  `/health/ready` is throttled.

### Added

- **`abeon:events:prune`** and `EventPruner`: a retention window for `abeon_event_outbox` and
  `abeon_processed_events`, which nothing ever deleted from. Only processed rows go.
- **A slow-handler warning** on the consumer (`abeon.events.consumer.slow_handler_seconds`): every
  subscription shares one loop, so a handler that waits holds up the rest and looks like silence.

## [0.11.1] — 2026-09-28

### Fixed

- **The outbox waits for the broker.** `OutboxDrainer` switches the channel into confirm mode and
  awaits the acknowledgements for a batch before marking any row processed. `basic_publish()` returns
  before the broker has the message and returns just as happily when it never takes it, so a row could
  be marked for an event nobody accepted — the one thing the outbox exists to prevent.
- **A cooldown on the JWKS refetch.** An unknown `kid` makes `JwtValidator` flush the cached key set,
  and a `kid` is part of the token, so anybody could turn a stream of junk tokens into a stream of
  requests against Auth's JWKS endpoint from every service at once. The flush now refetches at most
  once every `JwksClient::REFRESH_COOLDOWN_SECONDS`.

### Added

- **`abeon:events:dlq`** — counts, and with `--replay` republishes, the events this service
  dead-lettered. The queues had no reader at all, so a handler broken by a deploy piled messages up
  where only the broker's own console would show them.
- **`EventConsumer::deadLetterQueues()`**, which names them.

## [0.11.0] — 2026-09-24

### Added

- **Object storage** (ADR-0034): `schemas/dto/stored-object.json`, `schemas/http/storage-sign.json`,
  `ObjectPath`, `ObjectStore` and `SignedUrl` — one container per organisation, addresses signed by
  AbeonUnified, no keys in the applications.
- **ADR-0035**: the platform host is the default address for the panel and a router at the entry
  reads `org_id` from the token to pick the instance.

## [0.10.0] — 2026-09-23

### Added

- **`public_host`** on `events/unified.app_instance.requested.json` and the new
  **`events/unified.app_instance.host_changed.json`** (ADR-0033): where a client's instance publishes
  its public surface, and how a change to that address reaches the deployment layer. Null on the second
  event means the host is withdrawn and the route should go.

## [0.9.0] — 2026-09-23

### Added

- **`status`** on `dto/app-descriptor.json` and `DTO\AppDescriptor`: the state of an organisation's
  instance of an application — `requested`, `provisioning`, `ready` or `failed` (ADR-0031 §5). Only a
  `ready` instance is reachable.
- **`events/unified.app_instance.requested.json`** — the order AbeonUnified publishes when an
  organisation is given an application, for the deployment layer to act on.

## [0.8.0] — 2026-09-23

### Added

- **`host`** on `dto/tenant.json`, `dto/organisation.json`, `events/auth.org.created.json` and
  `events/auth.org.updated.json`, plus `DTO\Tenant::$host`: where an organisation's applications are
  served (ADR-0031 §2). A bare hostname — no scheme, port or path — so the browser can be sent to
  `https://{host}/...` without further parsing. Optional on the events so anything published before
  this version still validates.

## [0.7.1] — 2026-09-22

### Changed

- `TrustedProxies` also believes `X-Forwarded-Prefix`, so an application served under a path prefix
  on its client's host (ADR-0031 §2) generates prefixed URLs while its routes match the stripped path.

## [0.7.0] — 2026-09-22

### Added

- **`ABEON_ORG_ID` (`abeon.service.org_id`)** binds a deployment to one organisation (ADR-0031 §4).
  `AbeonConfig::instanceOrgId()` reads it and refuses a value that is not a positive integer.
- **`AuthException::wrongOrganisation()`** — 403, type `…/errors/wrong-organisation`.

### Changed

- `JwtValidator::decodeUser()` refuses a user token for another organisation when the deployment is
  bound. Unbound services (Auth, Unified) behave as before.
- `EventConsumer` acks events of other organisations unhandled on a bound deployment; platform events
  without `org_id` still reach handlers (ADR-0031 §6).
- `AbeonConfig::consumerQueuePrefix()` defaults to `{service}-org{id}` on a bound deployment, so two
  instances of one application never share a queue. `ABEON_QUEUE_PREFIX` still wins.

## [0.6.1] — 2026-09-18

### Added

- `events/auth.message.requested.json` — Auth's copy of the transactional-message payload, so the key it
  publishes is discoverable in the catalog (ADR-0002 keys schemas by file name, and a wildcard cannot be
  one).

## [0.6.0] — 2026-09-18

### Added

- **`Messaging\Messages` and `Messaging\MessageRequest`** — transactional e-mail as an event through the
  outbox (`{service}.message.requested`), with the idempotency key coming from the business fact rather
  than a generator. ADR-0030.
- **`events/message-requested.json`** and **`dto/message.json`** with fixtures, validated here and in
  `@abeon/sdk-ts`.
- **`email_verified`** in `dto/user.json` and `DTO\User` (optional on the wire, default `false`) for FR-4.

## [0.5.0] — 2026-09-17

### Added

- **`Http\QueryParser` and `Http\QuerySpec`** — the list conventions of ADR-0004 (`filter[field]`, `sort`,
  `page`, `per_page`) with a per-endpoint allowlist; unsupported fields answer 422
  (`Exceptions\InvalidQueryException`). Pagination stays opt-in for the caller. ADR-0004 amended.
- **Event versions in `EventConsumer`.** Handlers accept major version 1 unless they implement
  `Events\AcceptsEventVersions`; `Events\EventUpcaster` (tag `abeon.event_upcaster`) rewrites envelopes
  before dispatch; an event no handler accepts is dead-lettered. ADR-0002 amended.

## [0.4.0] — 2026-09-17

### Added

- **`channels`** in `events/notification-requested.json`: `in_app` (required) and `email`. Absent means
  `["in_app"]`. ADR-0028.
- **`dto/notification-preferences.json`** — per-user rules for which channels a notification type may use,
  served by AbeonUnified at `/api/v1/notifications/preferences`. ADR-0028.
- **`Abeon\SDK\Notifications\Notifier`** with `NotificationRequest` and `NotificationChannel`: publishes
  `{service}.notification.requested` through the outbox, the default emit path. ADR-0028.
- Fixtures `notification-requested.json` and `notification-preferences.json`, validated here and in
  `@abeon/sdk-ts`.
- **ADR-0029**: `@abeon/sdk-ts` is the frontend half of the contract; backend capabilities stay here.

## [0.3.4] — 2026-09-17

### Added

- **`chrome.pinnedSections`** in `dto/preferences.json` — named sections of the pinned list,
  `{id, label, order}` — and `pinnedSections: []` in the defaults `PreferencesController` synthesises. The
  `default` section needs no entry. ADR-0009 amended.

## [0.3.3] — 2026-09-17

### Removed

- **`chrome.appOrder`** from `dto/preferences.json` and from the defaults `PreferencesController`
  synthesises. It came from the MVP's app-order screen, which never saved anything; here nothing set it
  and nothing read it. A patch rather than a minor, because no consumer used it — the app switcher is
  ordered by the catalogue. A stored `appOrder` is left in place and ignored. ADR-0009 amended.

### Changed

- Pins in `dto/preferences.json` carry the application they belong to and describe the stored shape
  (`id, app, label, href, iconName, sectionId, order`), checked by a contract test. ADR-0009 amended.

## [0.3.2] — 2026-09-17

### Added

- **`ABEON_OUTBOX_SKIP_LOCKED`** (`abeon.events.outbox.skip_locked`, default off). `OutboxDrainer` could
  claim rows with `FOR UPDATE SKIP LOCKED` since 0.1, but the published config file never defined the
  key, so no service could switch it on without its own config. With every service on MariaDB it now
  has an engine to act on: several drainer replicas split the backlog instead of waiting on each
  other's row locks.

## [0.3.1] — 2026-09-16

### Fixed

- **`OutboxPublisher` could not write to MariaDB.** It stored the envelope's ISO 8601 timestamp
  (`2026-09-16T13:26:26.893Z`) directly in `abeon_event_outbox.created_at`. SQLite keeps whatever it is
  given, so every test passed; MariaDB in strict mode rejects the value with error 1292, and because
  the outbox write shares the business transaction, the business write was rolled back with it. The
  column now gets `Y-m-d H:i:s` in UTC; the envelope keeps its wire format.

### Changed

- The database tests run on MariaDB 11.8 instead of in-memory SQLite, locally and in CI. The move is
  what found the bug above. `OutboxDrainer`'s row locks are now exercised for real: one test asserts
  the claim is `for update`, another `for update skip locked`.

## [0.3.0] — 2026-09-07

### Changed

- **`php` narrowed from `^8.3` to `^8.4`.** A minor rather than a patch, because it
  removes a platform this package claimed to support. Nothing in the Abeon estate has
  ever run on 8.3 — every container, runbook and test recipe is `php:8.4-cli` — and the
  claim was actively costing something: this repository's CI ran a matrix of 8.3 and
  8.4, and the 8.3 leg failed on **every run from 2026-05-28**, because the lock is
  resolved on 8.4 and pulls packages requiring `>=8.4.1`. Four months of a permanently
  half-red CI that reported nothing either way. The CI matrix is now 8.4 alone.
- `orchestra/testbench` `^9.0` → `^10.0`, moving the test environment to Laravel 12 —
  the same major every consumer runs. This is dev-only and invisible to consumers, but
  it is what makes `composer audit` clean here: `testbench ^9` pins `laravel/framework
  ^11.x`, and every 11.x release is subject to advisories.

## [0.2.0] — 2026-09-07

### Security

- **`firebase/php-jwt` ^6.10 → ^7.0.** Every stable 6.x release carries CVE-2025-45769
  ("weak encryption", severity low, affects `< 7.0.0`), which is why the estate's lock files
  all sat on `6.x-dev`: `minimum-stability: dev` was the only way to get a version Composer
  would not block. Nothing in this repository depended on that being a dev branch — it was
  the shape of the constraint, not a decision.

### Changed

- v7 enforces a minimum HMAC key length. That surfaced in one test rather than in the
  validator: `JwtValidatorTest::test_rejects_an_algorithm_confusion_token` built its attacker
  token with a 23-byte secret, so under v7 it threw inside `JWT::encode()` and never reached
  the assertion. The secret is 32+ bytes now and the test asserts what it always claimed to —
  verified by making the validator take `alg` from the token header, which turns it red.

## [0.1.0] — 2026-09-07

First tagged version. Everything below was already in use — four services and the
boilerplate consume this package through a symlink, so the code has been exercised
continuously — but nothing pointed at a fixed reference, so a fresh checkout could only
track a moving branch. The tag exists so the boilerplate can pin.

### 2026-08-12 — per-organisation preferences, registry ownership, config

#### Changed
- **Preferences are per user per organisation** (ADR-0009 as amended by ADR-0016). `user_preferences`
  is keyed `(user_id, org_id)` with a unique constraint; the organisation comes from the caller's
  token, so **the URL is unchanged** — switching organisation simply makes the same request resolve to
  a different row. Reading or writing with no organisation is refused rather than falling back to a
  shared row (ADR-0018).
  7 tests added, since this path had none: isolation between organisations, that a write in one does
  not clobber the other, separation between users in the same organisation, refusal without an
  organisation, and that PATCH still merges.
- **`ServiceRegistry::register()` posts to `service('unified')`** instead of `service('auth')`
  (ADR-0019). Auth owns users, memberships, roles and permissions; Unified owns applications and their
  assignment. Read paths keep their URLs with Auth proxying, because the chrome and both SDKs already
  call them — only self-registration moves, since nothing outside this SDK depends on it.
- **`config/abeon.php`** resolves the two platform-tier services by name: `auth` (`ABEON_AUTH_URL`) and
  `unified` (`ABEON_UNIFIED_URL`). An unconfigured service still throws `unknownService` rather than
  silently resolving to null.

#### Not built, deliberately
The AI client (delta item 11) is a wrapper around one `ServiceClient` call, for a gateway that does not
exist yet, and ADR-0020 leaves the request shape as "OpenRouter's, narrowed to what the platform
supports". Building it now would mean guessing that shape and shipping something untestable. It belongs
with the gateway.

### 2026-08-12 — `Tenant` DTO (ADR-0017)

#### Added
- **`schemas/dto/tenant.json` + `src/DTO/Tenant.php`** — a client organisation, as returned by
  `GET /api/v1/auth/tenants` for the chrome's switcher.

  Deliberately thin: id, name, slug, optional logo, and `current`. **No roles or permissions** — those
  are per membership and arrive in the re-issued JWT (ADR-0017). A client that could read its own
  authorisation from this list would be deriving authorisation from a response it can influence; a
  contract test asserts the schema rejects a `permissions` key.

  ADR-0017 left the shape open ("whether it is a separate endpoint"). Settled here in favour of a
  separate endpoint rather than widening `GET /api/v1/auth/user`: the `User` DTO is contract-frozen,
  mirrored in `@abeon/sdk-ts` and covered by golden fixtures shared byte-for-byte, so nesting a
  collection into it is a breaking change to a working contract — for data with a different cardinality
  and refresh cadence.

### 2026-08-12 — `Tenancy`: row scoping (ADR-0018)

The mechanism ADR-0018 specified. Lands before the first domain table exists, which is the cheapest
this will ever be.

#### Added
- **`Abeon\SDK\Tenancy\TenantContext`** — the organisation the current unit of work belongs to. In an
  HTTP request it falls back to `AuthContext`, so the common path needs no wiring. Elsewhere there is
  nothing to fall back on — `EventConsumer` deliberately does not populate `AuthContext` — so consumers,
  queued jobs and console commands enter a tenant explicitly with
  `runFor($orgId, fn () => …)`, which restores the previous value afterwards **including on exceptions**,
  so a failing handler cannot leave a worker pinned to one organisation. Bound `scoped()`, like
  `AuthContext`.
- **`Abeon\SDK\Tenancy\TenantScope`** — global query scope. **Fails closed:** with no tenant in context
  it throws rather than returning every organisation's rows.
- **`Abeon\SDK\Tenancy\BelongsToTenant`** — `use` it on a model to get the scope, automatic stamping of
  `org_id` on create, and `Model::withoutTenantScope(fn () => …)` — one greppable token, so auditing
  cross-organisation access is a search rather than a code review. Nested calls use a counter, so an
  inner block cannot re-enable scoping for an outer one.

#### Known limits, documented rather than papered over
- Raw access (`DB::table()`, SQL, query-builder joins) bypasses Eloquent scopes entirely.
- Migrations, seeders and console commands run tenant-less by nature.
- **`saveQuietly()` / `withoutEvents()` suppress the stamp**, inserting an unstamped row. This cannot be
  closed from inside the trait, so **the tenant column must be `NOT NULL`** — the database is the
  backstop. Found while building the component; there is a test asserting the constraint fires.

23 tests covering scoping, cross-organisation invisibility by id, fail-closed reads and writes, the
escape hatch (including restoration after a throw and correct nesting), and the consumer shape — run
against real SQLite rather than a mocked builder, since the thing under test is the SQL that comes out.

### 2026-08-12 — multi-tenancy: ADR reconciliation + contract changes

Brings the recorded architecture back in line with the concept meeting. Plan:
`../abeon-adr-reconciliation-plan-2026-08-12.md`. Background: `../abeon-concept-status-2026-08-12.md`.

#### Added
- **ADR-0016 Multi-tenant organisations** (supersedes ADR-0012) — one deployment serves many client
  organisations; `org_id` becomes an authorization and data-scoping dimension. Carries the provenance:
  this restores the original MVP's model rather than inventing one.
- **ADR-0017 Tenant switching** — switching organisation re-issues the token via a new Auth endpoint.
  Clients never assert their own tenant.
- **ADR-0018 Tenant scoping** — the SDK owns row scoping; a tenant-scoped model queried with no tenant
  in context **throws**. Records the blind spots (raw SQL, consumers, console commands) explicitly.
- **ADR-0019 AbeonUnified service** (supersedes ADR-0006) — `abeon-notifications` renamed and widened
  to own the app registry, organisation↔app assignment and app data. ADR-0006's notification contract
  carries forward verbatim. States the outbound-integration doctrine.
- **ADR-0020 AI gateway** — OpenRouter reachable only via Unified, on the platform key, metered per
  organisation. Streaming and BYO keys reserved in the contract, not built.
- **ADR-0021 Object storage layout** — one OCS container per organisation with `{service}/` prefixes,
  superseding arch doc §8.4. Records that Swift ACLs are container-level, so the prefix is an SDK
  convention rather than an enforced boundary.
- `schemas/events/app-registered.json` — the registration event (`id`, `name`, `owner_email`, `org_id`).
- `docs/adr/README.md` — index with statuses, supersession arrows and the ADR conventions.

#### Changed — contract
- **`schemas/events/_envelope.json`: new required top-level `org_id`** (nullable). Top-level rather than
  inside `actor`, because a system-generated event still belongs to an organisation. Applied to envelope
  1.0 **in place** rather than bumping to 2.0 — no service consumes it yet, so the breaking change was
  free now and would have been a migration later. Reasoning recorded in ADR-0002 under *Versioning*.
- **`schemas/auth/jwt-user.json`: `org_id` is now required and non-null.** It was optional and
  informational under the superseded ADR-0012.
- **`schemas/auth/jwt-service.json`: optional `org_id`** for on-behalf-of calls.
- **`schemas/dto/user.json`: `org_id` is now a required key** (still nullable).
- `src/Events/Event.php` — new `?int $orgId`, round-tripped through `fromEnvelope()` / `toEnvelope()`.
- `src/Events/EnvelopeBuilder.php` — emits `org_id` from `AuthContext`. `null` means "no organisation",
  never "all organisations".
- ADRs 0001, 0002, 0005, 0009, 0010, 0015 amended in place, each with a dated note in `## References`.

#### Changed — code, so the contract and the implementation agree
- **`JwtValidator::decodeUser()` rejects a user token without a non-null `org_id`.** It previously
  read `$claims['org_id'] ?? null`, so a token missing the claim became a user with no organisation.
  Failing at the trust boundary keeps a missing tenant out of query scoping, where "no tenant" is one
  mistake away from "every tenant".
- **`AuthContext::orgId()` and `requireOrgId()`** — the accessors ADR-0018 names. `requireOrgId()`
  throws (new `AuthException::noOrganisation()`, 403) rather than returning null, per the fail-closed
  rule.
- **`ServiceTokenProvider::token(?int $orgId)`** — the cache is now keyed per organisation instead of
  one process-wide slot, and the token carries `org_id` when acting on behalf of one. A shared slot
  would have handed one organisation's token to another organisation's request.
- **`ServiceClient` propagates the current organisation** into the service token. It takes a *closure*
  resolving `AuthContext`, not an instance: the client is a singleton while `AuthContext` is
  request-scoped, so a held instance would pin the first request's organisation for the life of the
  process.
- **`AppsController::isVisibleTo()` now hides apps explicitly marked `enabled === false`.** It
  previously ignored `enabled` entirely, so a disabled app stayed visible to anyone using the base
  controller directly. `null` is still not a denial — self-registration leaves it null by contract
  (ADR-0015 §1), so treating null as "not assigned" would render every self-registered catalogue
  empty. Resolving assignment per organisation needs the `tenant_apps` relation and belongs to the
  registry's owning service; ADR-0010's implementation note now says so explicitly.

#### Known gaps (tracked in `../abeon-sdk-delta-2026-08-12.md`)
- The `Tenancy` and `Storage` components are specified (ADR-0018, ADR-0021) but not built.
- The dev stub has one organisation and no memberships, so nothing multi-tenant can be demonstrated
  end to end yet.

**Verified:** PHPUnit **194/194** (362 assertions, up from 171), PHPStan level 8 clean,
`@abeon/sdk-ts` **154/154** with `sync-schemas:check` in sync and `tsc --noEmit` clean.

### 2026-05-27 — hardening & contract freeze

Made the package "stable enough" to build the Auth Service on. Full stage report:
`../abeon-base-hardening-2026-05-27.md`.

#### Added
- **`JwtValidatorTest`** (11 cases) and **`JwksClientTest`** (5 cases) — first coverage of the JWT/auth trust anchor, including an alg-confusion case that proves RS256 is pinned (HS256 rejected), unknown-`kid` flush+retry, and key-rotation recovery.
- **`OutboxDrainerTest`** (4 cases) — publish-once + mark-processed, no-republish, failure recording, and the SQLite skip-lock no-op path.
- **`SchemaContractTest`** (9 cases) — validates `User`, `AppDescriptor`, `ProblemDetails`, and the event envelope DTO serialization **against the JSON Schemas** in `schemas/` (via `opis/json-schema`), plus round-trip parity with golden fixtures shared with `@abeon/sdk-ts`.
- `tests/fixtures/contract/*.json` — golden fixtures (byte-identical to `@abeon/sdk-ts`'s).
- `phpstan.neon` (**level 8**) + `phpstan-baseline.neon` (7 pre-existing findings captured as tracked debt).
- Composer `scripts`: `composer test` (phpunit), `composer stan` (phpstan).
- `.github/workflows/ci.yml` — CI on PHP 8.3 + 8.4 (install → phpstan → phpunit).
- `require-dev`: `opis/json-schema ^2.3`.
- `AbeonConfig::outboxSkipLocked()` — reads `abeon.events.outbox.skip_locked` (default `false`).

#### Fixed
- **CR-1 (OutboxDrainer race):** `drainOnce()` now runs fetch + publish + mark inside a single transaction, and `fetchBatch()` locks the claimed rows (`lockForUpdate()`, or `FOR UPDATE SKIP LOCKED` when `skip_locked` is enabled). Driver-aware: a no-op on SQLite / SQL Server, which fall back to the documented single-replica convention. Prevents a second drainer replica from republishing the same events.

#### Notes
- Pint is intentionally not part of the gate yet (the codebase uses manual `=>` alignment that Pint's default preset would reformat).
- The 138-test baseline at the start of this work already included the HI-1/HI-3/HI-4/HI-5 fixes and the HI-2 idempotency docs from the 2026-05-15 review; suite now totals 167 tests / 317 assertions.
