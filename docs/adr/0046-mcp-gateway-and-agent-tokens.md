# ADR-0046: Agents reach the platform through one MCP gateway, with tokens of their own

**Status:** Accepted
**Date:** 2026-12-23
**Amends:** ADR-0001 (token types and audience), ADR-0023 (sessions), ADR-0035 (router), ADR-0045 (operator)

## Context

Clients want to use Abeon from Claude Code, Codex and other agents over the Model Context Protocol. The
platform has permissions per membership and an audit log, but no way to let a program act for a person:

- Auth issues browser sessions only. There is no OAuth authorization server.
- Every user token carries `aud: abeon`, so it is valid at every service. MCP (revision 2026-07-28) requires
  a server to accept only tokens issued for it and forbids passing a received token on.
- The router reads the `abeon_token` cookie and redirects to login. An agent has no cookie.
- The one MCP server we run (`/mcp/hermes` in the agent) uses one shared token on the internal network. It
  cannot say who is asking.

A local spike on 2026-12-23 tested the decision below with Claude Code 2.1.357 and Codex CLI 0.180.0.

## Decision

### 1. One gateway, thin

Agents connect to `https://{platform host}/mcp`. The gateway is a separate process whose code lives in
`abeon-unified`, like the router. It validates the agent's token, reads the organisation from it, finds the
instance in the registry, merges the tool lists of the consented applications and forwards calls. It holds no
session, knows no roles and grants nothing. The ingress sends `/mcp` straight to it, past the instance router.

Each application serves its own tools at an internal `/mcp`, built from an SDK module. Tool names carry the
application's prefix (`cms_list_sites`).

### 2. Auth is the authorization server

Authorization code with PKCE S256, public clients, protected resource metadata (RFC 9728), the `resource`
parameter (RFC 8707) required and equal to the gateway's address, `iss` in the authorization response
(RFC 9207). Built on `league/oauth2-server` with our own token class, keys and validation around it.

Clients identify themselves with a Client ID Metadata Document, fetched through `OutboundClient` (ADR-0041)
and only from hosts on an allowlist. Dynamic registration is not offered.

The issuer is the platform host. auth-ui serves the metadata documents and the consent there and relays the
token endpoint to Auth, so an agent never needs an address of Auth itself.

### 3. Two agent tokens, never a user token

| | Gateway token | Application token |
|---|---|---|
| `type` | `agent` | `agent` |
| `aud` | the gateway's address | `urn:abeon:app:{app}:{org_id}` |
| Carries | user, `org_id`, `client_id`, connection, levels per application | user, `org_id`, `client_id`, connection, one level, the person's permissions in that application |
| Lifetime | 15 minutes | 15 minutes, and never past the gateway token it came from |

The gateway exchanges the first for the second at an internal Auth endpoint, with its own service identity.
Neither is accepted by `AuthMiddleware`, the panel or another application, because both checks (`aud`, `type`)
fail. `act` is not used: it means impersonation (ADR-0001) and would make the agent the actor in the audit log.

### 4. A connection, and levels per application

Consent creates a **connection**: person, organisation, client, one level per application. The organisation is
chosen on the consent screen. One connection speaks for one organisation.

Levels are ordered, for the CMS: none, read, drafts, publish. The effective level is the lowest of the
consent and the organisation's limit, computed by Auth at every exchange. The operator enables MCP and the
applications for an organisation (`platform.mcp.manage`); the organisation's administrator sets the limits
within that (`core.agents.manage`).

### 5. A tool requires a permission and a level

Both are declared in the tool's code and checked by the application on every call, not only when listing.
The application token carries the person's full permissions in that application and the level separately.
Filtering permissions by level was rejected: some permissions decide what a person may *see*. In the CMS
`cms.sites.manage` opens every site, so a filtered token would hide sites from an administrator. The level is also
the only guard where one permission covers editing and publishing (collections, menus).

Never exposed at any level: keys, webhook and integration secrets, users and roles, `cms.code.write`,
passwords, deletion, bulk operations, `platform.*`.

Publishing by an agent needs the publish level and `cms.pages.publish`, and passes the same checks as a
person's, including the review of AI-written content.

### 6. Revocation

Disconnecting ends the connection: refresh and exchange are refused at once. A gateway that caches an
application token may use it until it expires, at most 15 minutes. Refresh tokens rotate and reuse ends the
connection, with the same-client race window ADR-0023 already has.

## Consequences

**Positive**

- One address and one login for every application. No secret in any configuration file.
- An application adds tools, not authentication.
- A leaked token is useless outside its audience and is short-lived.

**Negative**

- A stolen connection reaches every consented application, not one.
- A gateway outage cuts off all agents. Panels and public sites are not affected.
- Each call costs an exchange. The spike measured a median of 100 ms through the gateway against 19 ms
  directly, on development servers. The gateway therefore keeps an application token for up to five minutes
  and a tool list for one.
- A project's `.mcp.json` cannot name the organisation. Tools that write must return its name.
- Auth becomes a public OAuth server, which is a larger surface to maintain.

**Rejected**

- *A server per application without a gateway:* smaller blast radius, but a new connection per application and
  a migration of every agent later.
- *API keys and a local program:* a long-lived secret in configuration files, no web clients.
- *Laravel Passport:* its source has no Client ID Metadata Documents and no `resource` handling
  (checked 2026-12-23), so it adds tables and screens without the parts we need.
- *Organisation in the address:* not needed, both clients keep separate credentials for two connections with
  the same address.

## References

- MCP 2026-07-28: [authorization](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization),
  [client registration](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization/client-registration)
- Related: ADR-0005, ADR-0024, ADR-0031, ADR-0039, ADR-0041, ADR-0042
- Spike: local branches `spike/mcp` in `abeon-auth`, `abeon-unified` and `abeon-cms`. Not production code.
- Implementation notes: `abeon-auth/docs/notes/mcp.md`, `abeon-unified/docs/notes/mcp-gateway.md`, `abeon-cms/docs/mcp.md`.
- Not tested yet: HTTPS and the cluster, claude.ai, Cursor and VS Code, a second real application.
