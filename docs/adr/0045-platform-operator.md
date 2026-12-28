# ADR-0045: One operator organisation acts on other organisations, only through Auth

**Status:** Accepted
**Date:** 2026-12-07
**Amends:** ADR-0017 (organisation is an authorization dimension), ADR-0020 (AI gateway)

## Context

Every permission in Abeon belongs to a membership, and a token speaks for exactly one organisation
(ADR-0017). Nobody can act on an organisation they are not a member of, which is the point.

Some decisions are not the client's to make. AI is the first: whether an organisation may use AI at all,
which applications and up to what monthly amount is set by the company that runs the platform and bills
for it (ADR-0020). Until now that was a console command in AbeonUnified (`abeon:ai:org`), run by whoever
had `kubectl`. It left no trace in any audit log, and a client whose AI was off had no way to tell why.

## Decision

1. **Operator organisation.** One organisation carries `organisations.is_operator = true` in Auth. It is
   set and cleared with `abeon:org:operator {org} [--off]`, never through an API.
2. **`platform.*` permissions live only there.** The command grants `platform.ai.manage` to the operator's
   `owner` and `admin` roles. The names are not part of the role editor's catalogue, so no client can grant
   them, and Auth drops any `platform.*` grant when it builds a token for an organisation that is not the
   operator.
3. **Acting on another organisation goes through Auth.** Auth checks the permission and that the token's
   organisation is the operator, then calls AbeonUnified's internal API with its own service identity
   (`internal/platform/ai/orgs`). Unified accepts only the callers in `ai.operator_callers` (default
   `auth`) and never reads a user token for these routes.
4. **The target organisation's audit log records it.** Every change writes `platform.ai.org_updated` with
   the target organisation as `org_id`, the operator user as actor and the previous and new values in the
   metadata, so the client can see who changed their AI and when.
5. **A cap of 0 still allows free models.** The monthly cap limits what is paid. Free models (which need
   the client's consent, ADR-0020 amendment of 2026-11-27) answer even when the cap is 0 or used up; only
   the paid call is refused with `ai-cap-reached`.

## Consequences

- The operator is an ordinary organisation for everything else: its own users, roles and applications.
- New operator abilities add a `platform.*` name and an Auth endpoint; they do not widen any client token.
- Clients can ask for AI from their application (`POST /api/v1/ai/enable-request`); the request reaches
  the operator's `platform.ai.manage` holders as a notification, at most once a day per organisation.

## References

- **Proposed amendment 2026-12-23, [ADR-0046](0046-mcp-gateway-and-agent-tokens.md):** `platform.mcp.manage`, enabling MCP and its applications
  for an organisation. Not in force until ADR-0046 is accepted.
