# Agent readiness: DNS and edge configuration

This document records provider-level steps that the WordPress plugin cannot perform itself.

The current WordPress site URL has been configured in the repository examples as `https://hckimg.site`. Confirm **Settings → General → WordPress Address / Site Address** before publishing any DNS record. A staging or alternate canonical hostname must not publish these production names.

## DNS-AID (November 2026 Internet-Draft)

The current DNS-AID document is `draft-mozleywilliams-dawn-dnsaid-00` (November 2026), an Internet-Draft—not an RFC or a finalized IANA registration. It specifies SVCB-based discovery, recommends DNSSEC signing, and describes TXT as an interoperability fallback where providers cannot publish the SVCB service parameters.

The draft identifies the following discovery parameters:

- `alpn`: transport protocol such as `h2` or `h3`.
- `proto`: agent protocol such as `mcp` or `a2a`.
- `proto-ver`: protocol revision hint, for MCP the current revision is `2026-07-28`.
- `path`: service endpoint path.
- `well-known`: a well-known URI suffix, defined by a companion draft.
- `desc-ref` and `desc-ref-digest`: a capability descriptor URL and digest.

The protocol and descriptor parameters are defined by companion DAWN drafts and may not yet be available in every DNS control panel or resolver. Do not type a guessed numeric SvcParamKey into a DNS UI: private-use numeric assignments can differ. Confirm that the authoritative DNS provider accepts the named parameters (and has implemented the corresponding drafts) before publishing.

### Proposed organizational index record

The organization-level entrypoint expected by DNS-AID is `_index._agents.{domain}`. The draft deliberately leaves the index document format out of scope; this site publishes an ARD catalog at `/.well-known/ai-catalog.json`. The following is a proposed record shape to discuss with the DNS provider, not a claim that it is live or universally supported:

```dns
_index._agents.hckimg.site. 3600 IN SVCB 1 hckimg.site. alpn=h2 path=/.well-known/ai-catalog.json
```

### Proposed MCP service record

The public, read-only MCP endpoint added by the plugin is `https://hckimg.site/mcp`. A corresponding proposed SVCB record is:

```dns
helpcenter-agent.hckimg.site. 3600 IN SVCB 1 hckimg.site. alpn=h2 proto=mcp proto-ver=2026-07-28 path=/mcp desc-ref=https://hckimg.site/mcp/server-card
```

These are not yet published DNS records. If the DNS provider cannot accept the draft's `proto`, `proto-ver`, `path` or `desc-ref` parameters, use the draft's TXT fallback at the same owner name for the key/value parameters that the provider cannot publish; keep the SVCB target and priority semantics in mind because TXT cannot replace those. Do not claim DNS-AID is complete until the authoritative records are visible through public DNS.

### DNSSEC

The DNS-AID draft says SVCB records SHOULD be DNSSEC-signed for data-origin authentication and integrity. In Cloudflare:

1. Open the zone for the verified canonical hostname.
2. Enable DNSSEC on the zone.
3. Copy the DS record values displayed by Cloudflare into the registrar's DNSSEC/DS section.
4. Verify the DS record at the registrar and confirm DNSSEC validation with a validating resolver.

Do not invent or manually assemble DS values. Use the exact values the authoritative DNS provider gives you.

## Cloudflare Markdown for Agents

The plugin emits `Vary: Accept` on public HTML responses and keeps HTML as the origin default. It does not label origin HTML as Markdown. Cloudflare's edge conversion must be enabled separately:

1. Open the Cloudflare zone for the verified canonical hostname.
2. Go to **Agent Readiness → Markdown for Agents**.
3. Enable **Serve Markdown to AI agents** (subject to account and plan eligibility), or apply the documented hostname/path configuration rule.
4. Request a public HelpCenter article using `Accept: text/markdown`. Confirm the response body is Markdown and the edge response contains `Content-Type: text/markdown`, `Vary: Accept`, and `x-markdown-tokens` where emitted by the converter.

Cloudflare's current documentation lists Pro, Business, Enterprise and SSL for SaaS as supported plans. The plugin cannot toggle this Cloudflare zone setting.

## Payment discovery (MPP)

The public API and MCP tools added by this plugin are read-only knowledge retrieval. No billable operation, checkout flow, payment method, amount or currency is implemented. Therefore the OpenAPI document intentionally does **not** advertise `x-payment-info` or MPP. Do not add payment discovery metadata until a real payable operation and its payment authorization flow exist.

## Post-deployment checks

- Fetch `/.well-known/api-catalog`, `/openapi.json`, `/.well-known/ai-catalog.json`, `/mcp/server-card`, the scanner compatibility path `/.well-known/mcp/server-card.json`, and `/.well-known/agent-skills/index.json` without a WordPress login.
- Request a public article with `Accept: text/markdown` and verify the actual response headers and body.
- Query `_index._agents.hckimg.site` for SVCB and TXT records; verify DNSSEC validation with a DNSSEC-validating resolver.
- Check the homepage `Link` response header for the API catalog, OpenAPI document, service documentation and ARD manifest.
- POST to `/mcp` with the current `MCP-Protocol-Version: 2026-07-28`, matching `Mcp-Method`, JSON body `_meta`, and `Accept: application/json, text/event-stream`; verify `server/discover`, `tools/list`, and the two public tools.
- Run the Agent Ready scanner again after the DNS and edge settings have actually been published and enabled.
