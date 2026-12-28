# Signed event envelopes

**Amends:** ADR-0002 (event envelope), builds on ADR-0005 and ADR-0039 (service keys bound to an organisation).

## Why

Every instance shares the broker credentials, and the envelope's `source` and `org_id` are written by
the publisher. Without a signature a compromised instance can claim to be another service, or omit
`org_id` and be taken for a platform event (Unified's notification fan-in then skipped the membership
check and could reach any user).

## What the publisher adds

`OutboxDrainer` signs each envelope right before it goes to the broker, so the payload is final and the
identity is the process's own configuration. The envelope gets one extra field, `signature`; nothing else
changes.

- Key: the service's outbound key, `abeon.auth.service_jwt.private_key` / `kid`
  (`ABEON_SERVICE_JWT_PRIVATE_KEY`, `ABEON_SERVICE_JWT_KID`) — the same key `ServiceTokenProvider` signs
  service tokens with, published in the JWKS with `abeon_owner` and, for instances, `abeon_org_id`.
- No key configured: the envelope is published unsigned.
- Format: compact JWS, RS256, header `kid`.
- Claims:

| claim | value |
| --- | --- |
| `iss`, `service_name` | `abeon.service.name` |
| `aud` | `abeon-events` (never `abeon`, so it cannot pass as a service token, and a service token cannot pass as a signature) |
| `type` | `event` |
| `org_id` | the envelope's `org_id`; omitted when null |
| `event_id`, `event_type` | copied from the envelope |
| `iat` | signing time; no `exp`, an event may wait in a queue longer than any token lives |
| `envelope_sha256` | hex SHA-256 of the canonical JSON below |

### Canonical JSON

The object `{event_id, event_type, timestamp, source, version, org_id, actor, data}` taken from the
envelope (a missing field is `null`; `metadata` and `signature` are not covered), with:

- object keys sorted by byte order, recursively; lists keep their order;
- encoded without whitespace, `/` and non-ASCII characters unescaped (PHP
  `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS`);
- numbers as PHP's `json_encode` writes them (`10.0` → `10`);
- an empty object and an empty list both encode as `[]` (PHP decodes both to the same array). A
  non-PHP verifier must do the same.

## What the consumer checks

`EventConsumer` verifies before any handler runs, through `JwtValidator::decodeEventSignature()`:

1. the `kid` is in the JWKS (one flush and retry, as for tokens) and the signature is valid;
2. `aud` is `abeon-events` and `type` is `event`;
3. the key's `abeon_owner` is the claimed `service_name`, and `iss` equals it;
4. a key with `abeon_org_id` signs only for that organisation (a bound key cannot claim another
   organisation or none); an unbound key must belong to a platform service (`ABEON_UNBOUND_SERVICES`);
5. the envelope's `source`, `org_id`, `event_id`, `event_type` equal the claims, and the canonical hash
   matches.

Any failure dead-letters the message and logs `event-consumer.signature-rejected` with the reason.
On success the handler receives an `Event` with `verifiedSource` and `verifiedOrgId` taken from the
signature, and `isVerified() === true`. An unsigned event has `isVerified() === false` and both fields
null; with `ABEON_EVENTS_REQUIRE_SIGNATURE=true` it is dead-lettered instead (`event-consumer.unsigned`).

A handler that makes a trust decision reads `verifiedSource` / `verifiedOrgId`, never `source` /
`orgId`.

## Key rotation

A signature is checked against the JWKS at consumption time. A retired `kid` must stay published for as
long as events signed with it can still be in a queue or a dead-letter queue, or replaying them fails.

## Rollout

1. Release the SDK; bump every publisher and consumer.
2. Give every drainer its service key (`ABEON_SERVICE_JWT_KID`, `ABEON_SERVICE_JWT_PRIVATE_KEY`); check
   the published messages carry `signature`.
3. Watch consumers for `event-consumer.signature-rejected` and handlers for unsigned warnings.
4. Set `ABEON_EVENTS_REQUIRE_SIGNATURE=true` on the consumers.
