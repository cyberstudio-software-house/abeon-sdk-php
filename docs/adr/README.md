# Architecture Decision Records

The contract of record for the Abeon platform. Where an ADR and the code disagree, the ADR is the
intent and the code is the bug — except where an ADR is marked **Superseded**, in which case follow the
arrow.

**Reading order for someone new:** ADR-0016 (tenancy — it shapes everything else), then ADR-0001 (JWT),
ADR-0004 (REST shape), ADR-0002 (events). The rest are reachable from those.

## Index

| # | Title | Status | What it decides |
|---|---|---|---|
| [0001](0001-jwt-format.md) | JWT format | Accepted · *amended by 0016, 0023, 0024, 0025* | User and service token claims, RS256, lifetimes, cookie names, 60 s clock skew |
| [0002](0002-event-envelope.md) | Event envelope (RabbitMQ) | Accepted · *amended by 0016* | Envelope shape, routing-key grammar, outbox publish, idempotent consume **Amended 2026-09-30:** the upcaster chain is gone; `EventConsumer` accepts major version 1 and dead-letters the rest |
| [0003](0003-correlation-id.md) | Correlation ID | Accepted | End-to-end correlation propagation across HTTP, events and logs |
| [0004](0004-rest-envelope-and-errors.md) | REST envelope and errors | Accepted | Response envelope, RFC 7807 problem details |
| [0005](0005-service-to-service-auth.md) | Service-to-service auth | Accepted · *amended by 0016, 0025, 0039* | Per-service RS256 keys, short-lived service tokens, JWKS validation, rotation grace |
| [0006](0006-notifications-contract.md) | Notifications contract | **Superseded by [0019](0019-abeon-unified-service.md)** · *amended by 0028* | *The contract itself is still current* — only the owning service changed **Amended 2026-09-30:** the `Notifier` helper is gone; the path is the event through the outbox |
| [0007](0007-search-and-command-registry.md) | Search and command registry | Accepted | Cmd+K command registry, per-service search providers |
| [0008](0008-broadcasting-auth.md) | Broadcasting auth | Accepted | Reverb channel authorisation, `private-org.{id}` guard |
| [0009](0009-user-preferences.md) | User preferences | Accepted · *amended by 0016* | `/auth/me/preferences`, versioned blob, per-user-per-organisation · **Amended 2026-11-16 (note 2026-11-18):** `chrome.accent` is a named theme profile (sidebar, accent, primary), `graphite` and `light` included; `@abeon/ui` 1.10.0, SDK 0.22.0 |
| [0010](0010-auth-me-and-apps-endpoints.md) | `/auth/user` + `/auth/apps` | Accepted · *amended by 0015, 0016, 0019, 0025, 0026* | Chrome data plane; app visibility = `tenant_apps` ∩ permissions; the token gates the UI **Amended 2026-09-22** by ADR-0031 · **Amended 2026-09-30:** the SDK's base `AppsController` is gone; each service owns its endpoint |
| [0011](0011-cross-app-search-service.md) | Cross-app search service | Accepted (Phase 2) | Federated search service; contract now, service later **Amended 2026-09-30:** the PHP `SearchResult` DTO is gone; the TypeScript type is the contract |
| [0012](0012-single-tenant-per-instance.md) | Single-tenant per instance | **Superseded by [0016](0016-multi-tenant-organisations.md)** | Reversed. Its "retrofit cost" paragraph is worth reading anyway |
| [0013](0013-full-page-navigation.md) | Full-page navigation | Accepted | Cross-app navigation is a full page load, not client-side routing **Amended 2026-09-22** by ADR-0031 |
| [0014](0014-suite-dashboard-composition.md) | Suite dashboard composition | Accepted (Phase 2) | How the suite home page composes per-app widgets |
| [0015](0015-app-store-and-entitlement.md) | App store and entitlement | Accepted · *amended by 0016, 0019* | `AppDescriptor.enabled`, store API; enablement is a `tenant_apps` row **Amended 2026-09-22** by ADR-0031 |
| [0016](0016-multi-tenant-organisations.md) | **Multi-tenant organisations** | Accepted · *amended by 0022, 0024* | One deployment, many client organisations. `org_id` is an authorization dimension **Amended 2026-09-22** by ADR-0031 |
| [0017](0017-tenant-switching.md) | Tenant switching | Accepted | Switching organisation re-issues the token; clients never assert their own tenant **Amended 2026-09-22** by ADR-0031 |
| [0018](0018-tenant-scoping.md) | Tenant scoping | Accepted · *amended by 0022* | The SDK owns row scoping; a missing tenant throws rather than returning everything **Amended 2026-09-22** by ADR-0031 · **Amended 2026-09-30:** `TenantScope`/`BelongsToTenant` removed — `TenantContext` and the fail-closed rule stand, enforcement is by convention |
| [0019](0019-abeon-unified-service.md) | AbeonUnified service | Accepted · *amended by 0022, 0028, 0038* | `abeon-notifications` renamed and widened; the outbound-integration doctrine **Amended 2026-09-30:** `ServiceRegistry` and `abeon:registry:import` are gone; the registry is Unified's own table |
| [0020](0020-ai-gateway.md) | AI gateway | Accepted | OpenRouter only via Unified, platform key, per-organisation metering |
| [0021](0021-object-storage-layout.md) | Object storage layout | Accepted | One OCS container per organisation, `{service}/` prefixes |
| [0022](0022-organisation-provisioning.md) | Organisation provisioning | Accepted · *amended 2026-08-13* | `unified.app.registered` → Auth creates the organisation + owner → `auth.org.created` carries the id back; user creation returns the invitation link **Amended 2026-09-22** by ADR-0031 |
| [0023](0023-token-revocation-and-sessions.md) | Token revocation and sessions | Accepted | Refresh rotation, reuse kills the family, a stated ≤ 15-min revocation window |
| [0024](0024-permission-expansion.md) | Permission expansion | Accepted | No wildcards on the wire; Auth expands roles at issue time; 4 KB token budget **Amended 2026-09-30:** no publisher declares a permission catalogue; `service.permissions.declared` has no producer |
| [0025](0025-auth-service-invariants.md) | Auth service invariants | Accepted | Six edge behaviours: no-organisation refusal, default org, over-budget refusal, JWKS degradation, audit immutability, rate-limit precedence |
| [0026](0026-administration-is-an-sdk-surface.md) | Administration surface | Accepted | Auth ships no frontend: API + hooks in the packages, screens in the boilerplate **Amended 2026-09-30:** no base `AppsController` ships with the SDK |
| [0027](0027-pre-authentication-screens.md) | Pre-authentication screens | Accepted | Login, reset and invitation acceptance live in one dedicated app; the return-to parameter is allowlisted. **Amended 2026-08-14** (visual layer is `@abeon/ui`'s) and **2026-08-17** (§Shape gains a frontend build) |
| [0028](0028-notification-channels-and-preferences.md) | Notification channels and preferences | Accepted | `channels` on every request with `in_app` required; per-user preference rules in Unified; the event through the outbox is the only emit path **Amended 2026-09-30:** the `Notifier` helper was removed; services publish `*.notification.requested` directly |
| [0029](0029-sdk-ts-is-the-frontend-half.md) | `@abeon/sdk-ts` scope | Accepted | The TypeScript package is the frontend half; service JWT, service client, events, outbox and health stay in `abeon/sdk` |
| [0030](0030-email-channel.md) | E-mail channel and transactional messages | Accepted | `{service}.message.requested` through the outbox, templates and delivery in Unified, idempotency from a business key, suppression list |
| [0031](0031-app-instance-per-client.md) | One instance of each business application per client | Accepted · *amended by 0039* | Buying an app provisions the client's own instance and database; one host per client with apps under path prefixes; login across domains by a one-time code; instance bound to `ABEON_ORG_ID`. **Amended 2026-09-24 by ADR-0035** (platform host is the default; a router picks the instance) · **Amended 2026-09-30:** an instance does not use `BelongsToTenant` because the trait no longer exists |
| [0032](0032-redis-shared-ephemeral-store.md) | Redis is the shared ephemeral store | Accepted | Cache, locks and rate-limit counters move to one Redis with an explicit prefix per service and per client instance; the outbox, the processed-event ledger and login lockouts stay in the database; queues and sessions unchanged for now |
| [0033](0033-public-surface.md) | An instance may publish a public surface | Accepted · *amended by 0040* | A client's instance can serve a public site on the client's own domain: the public host is a column on the assignment in Unified, the panel host stays Auth's, and the panel refuses a request on the public host **Amended 2026-09-30:** the public side is guarded by the `Route::domain()` binding, not by middleware |
| [0034](0034-object-storage-on-s3.md) | Object storage speaks S3, and applications hold no credentials | Superseded by 0043 | Amends ADR-0021: the layout stands, the protocol becomes S3 so the `{service}/` prefix is enforced rather than agreed, and an application holds no keys at all — it asks AbeonUnified for a signed address and moves the bytes itself |
| [0035](0035-platform-host-and-instance-router.md) | The platform host is the default address, and a router picks the instance | Accepted | Amends ADR-0031 §2–3: `app.abeon.pl` serves the panel by default and an own domain becomes optional; a router at the entry validates the token, reads `org_id` and resolves the instance; one session on the platform host, the one-time code narrowed to clients with an own domain; the root becomes a launcher |
| [0036](0036-cms-is-api-first.md) | The CMS is API-first, and the site in front of it is interchangeable | Accepted · *amended by 0040, 0041* | The CMS is an Inertia panel plus a versioned Content API read with a site key; blocks and collections are published as JSON Schema; webhooks signed with HMAC push revalidation; no site ships with v1, and ADR-0033's public surface stays available for one. Narrows architecture §16 decision 2 |
| [0037](0037-files-module-in-the-sdk.md) | File management is a module in the SDK, and Unified keeps the storage keys | Accepted | Amends ADR-0034: `Abeon\SDK\Files` + sdk-ts hooks + template screens; records in each application's database; a file is `ready` only after `complete` checks it; variants generated ahead, never on request; used files cannot be deleted; Unified gains multipart, list, usage and export. A separate files service was chosen and reversed the same week |
| [0038](0038-integrations-and-secrets-vault.md) | Integrations live with their domain, and a client's keys live in a vault in Unified | Accepted · *amended by 0041* | Amends ADR-0019: platform-key providers stay gateways in Unified (now GUS too); client-key integrations such as payments live in the owning application, with credentials in an encrypted vault in Unified that each application reads only for its own organisation and service; one Integrations screen in the template |
| [0039](0039-instance-service-identity.md) | Each instance signs with its own key, bound to its organisation | Accepted (implemented 2026-10-29) | Closes ADR-0031 §6: one RS256 key per instance (`cms@acme`) minted at provisioning, registered in Auth with `abeon_service`/`abeon_org_id`; `ServiceAuthMiddleware` refuses a token whose claims differ from the key's binding. Required before the vault (0038) is used |
| [0040](0040-content-api-addressing-and-site-keys.md) | The Content API has its own host, site keys and a stateless surface | Accepted (implemented, 2026-11-18) | `content.abeon.pl/v1`, routed by `ack_{instance_ref}_…` keys; a stateless route group; key bound to one site and environment with read/submit/collect_phrases scopes; fail-closed site scope; preview token in a header and never cached; captcha, client IP, upload tickets and unlock for public writes; one public host per instance stays (0033) |
| [0041](0041-outbound-http-to-client-urls.md) | Calls to client-supplied URLs go through one hardened client | Accepted (implemented 2026-10-30) | `OutboundClient` in the SDK: HTTPS only, resolve-and-pin with private/metadata/cluster ranges refused, no redirects, size and time limits, minimal logging, egress proxy; signature with timestamp and delivery id; retries and auto-disable; platform-generated webhook secrets encrypted in the app database |
| [0042](0042-service-audit-log.md) | Every service keeps an append-only audit log, written through the SDK | Accepted | `abeon_audit_log` per service, published by the SDK; triggers refuse UPDATE and DELETE younger than 365 days; `AuditLog::record()` and the `Audited` trait with masked secrets; actor from `act` when impersonated; retention 730 days by default |
| [0043](0043-object-storage-on-swift.md) | Object storage speaks Swift, with two containers per organisation | Accepted | Supersedes ADR-0034's protocol: OCS is Swift 2.17 without bucket policies, so Unified talks Swift over HTTP with Keystone v3; `-pub` (`.r:*`) and `-prv` containers per organisation, SLO segments beside the object; TempURL addresses with a container key; multipart as SLO; Content-Type is no longer signed and the residual risk is accepted |
| [0044](0044-client-extensions.md) | Client code lives in an extension built on a pinned base image | Proposed | Amends ADR-0031 §1: a client needing code gets a `<client>-<app>-ext` repository; image built from a base pinned by digest and rebuilt on every base release; v1 extensions add blocks, listeners and scheduled commands, no own permissions; trust rests on review and CI; an AI agent works only in that repository |
| [0045](0045-platform-operator.md) | One operator organisation acts on other organisations, only through Auth | Accepted | Amends ADR-0017 and ADR-0020: `organisations.is_operator`, `platform.*` grants only in the operator's tokens, cross-organisation calls go through Auth to Unified internal routes, audit in the target organisation, cap 0 still allows free models |
| [0046](0046-mcp-gateway-and-agent-tokens.md) | Agents reach the platform through one MCP gateway, with tokens of their own | Proposed | Would amend ADR-0001, 0023, 0035 and 0045: one `/mcp` address, Auth as OAuth server with Client ID Metadata Documents, `agent` tokens with a single audience exchanged per application, a connection per person and organisation with a level per application, every tool checks a permission and a level |

## Supersessions

```
0012  single-tenant per instance   ──►  0016  multi-tenant organisations
0006  notifications contract       ──►  0019  AbeonUnified service   (contract carried forward verbatim)
```

## The 2026-08-12 tenancy set

ADR-0016 to ADR-0021 landed together and are best read as one change. ADR-0016 reverses the
single-tenant decision; 0017 and 0018 make it operable; 0019 gives the platform tier an owner; 0020 and
0021 attach the external services. Six existing ADRs were amended in place to match — 0001, 0002, 0005,
0009, 0010, 0015 — each carrying a note in its `## References`.

Two of those amendments are load-bearing and easy to miss:

- **ADR-0002** gained a top-level `org_id` on the envelope. Event consumers have no request context and
  no `AuthContext`, so the envelope is their only possible source of tenant — ADR-0018 cannot reach any
  handler without it.
- **ADR-0001** made `org_id` **required** on user tokens. It was previously optional and informational.

Background and provenance: `abeon-concept-status-2026-08-12.md` (where the platform stood and why),
`abeon-sdk-delta-2026-08-12.md` (what still has to be built), and
`abeon-adr-reconciliation-plan-2026-08-12.md` (the plan this set executed).

## The 2026-08-13 Auth set

ADR-0022 to ADR-0024 close the three questions that stood between the frozen Auth contract and an Auth
service somebody could actually build. They come out of `abeon-auth-plan.md` (Proposed), which holds the
full capability spec; only the decisions that could not be left to the implementation became ADRs.

- **0022** — how an organisation and its first user come into existence. The concept graph's onboarding
  flow finally has an owner: Unified registers, Auth provisions, `auth.org.created` closes the loop.
- **0023** — what a session *is*. Rotation, reuse detection, and an honest number for how long a revoked
  session keeps working.
- **0024** — the one that was already broken. `*.*.*` satisfies neither the JWT schema nor either SDK's
  `hasPermission()`; the real Auth expands roles instead.

## The 2026-08-13 Auth decision set

ADR-0025 and ADR-0026 close what the plan had left open, together with amendments to 0001, 0005, 0010
and 0022. Read them as one pass over `abeon-auth-spec.md`'s findings:

- **0025** collects six edge behaviours that had no home — including two defects the spec found in
  shipped code: clock-skew tolerance was 0 across the platform (`JWT::$leeway` never set), and the
  JWKS rotation grace period in ADR-0005 was derived from the token lifetime when the binding quantity
  is the consumer's cache TTL. Both are corrected in the ADRs they belong to.
- **0026** settles the administration surface: Auth ships no frontend at all. API and hooks in the
  packages, screens in the boilerplate — the split the App Store already uses.
- **0022** grew a general rule: user creation returns the invitation link to its caller, so accounts can
  be created before Unified has an email channel, without giving Auth a mail credential.

One correction runs the other way. ADR-0010's 2026-08-12 amendment claimed `GET /api/v1/auth/user` gains
the caller's memberships; **ADR-0017 decided the opposite the same day** (a separate `/auth/tenants`
endpoint, because the `User` DTO is contract-frozen), and the code follows ADR-0017. The claim is struck
in place with its provenance.

Still open, deliberately: `tenant_apps` before Unified exists (a build-time detail), the impersonation
`act` claim's implementation (its shape is fixed as RFC 8693 in ADR-0001), and GDPR erasure semantics.

**ADR-0027 was added the same day, but by a different route.** The first three came from reading the plan;
this one came from *running* the platform — pointing the boilerplate at the real Auth and finding that the
redirect to a login screen led to a 404, because ADR-0026 had given Auth no frontend and nobody had named
an owner for the one screen every user meets first.

## Conventions

> **Naming note, 2026-09-07.** The TypeScript SDK was called `abeon-shared` / `@abeon/shared` until
> that date and is now `abeon-sdk-ts` / `@abeon/sdk-ts`. Every ADR here that names it uses the new
> name, including ADRs written before the rename — they describe a contract that is still in force,
> and leaving a dead name in a contract of record is worse than the small anachronism. Documents
> that record a *state on a date* (the dated status and plan files at the repository root) keep the
> old name on purpose.

- **Amend in place** for changes that refine a decision; add a dated note to `## References` naming the
  amending ADR. The reader of an ADR must see the current rule in the body, not a trail of appendices.
- **Supersede with a new ADR** for reversals. Never edit the original's reasoning — the record of why a
  decision looked right at the time is the most useful thing in it. Set its status to
  `Superseded by ADR-00NN` and add a short banner explaining what changed.
- **Sections:** `Context` · `Decision` · `Consequences` · `References`. Consequences must include the
  negative ones and the rejected options, with reasons.
- Update this index in the same change. An index that lags is worse than none.
