# Agent readiness: DNS and edge configuration

This document records the zone-level steps that cannot be performed by the WordPress plugin itself.

Target origin used by this plugin: `hckimg.site`. Confirm the canonical hostname in the WordPress Site Address setting before publishing DNS.

## DNS-AID (draft)

The current DNS-AID work has moved from `draft-mozleywilliams-dnsop-dnsaid` to the November 2026 `draft-mozleywilliams-dawn-dnsaid-00`. It is still an Internet-Draft, not an RFC. The current draft uses SVCB records with common discovery parameters such as `alpn`, `proto`, `path`, and `well-known`; earlier examples that use experimental `keyNNNNN` SvcParamKeys may be outdated.

After confirming the domain, DNS provider support for the current SvcParamKeys, and the published endpoint, prepare an organizational index record such as:

```dns
_index._agents.hckimg.site. 3600 IN SVCB 1 hckimg.site. alpn=h2 well-known=.well-known/ai-catalog.json
```

For the MCP service itself, the current draft's example shape is:

```dns
helpcenter-agent.hckimg.site. 3600 IN SVCB 1 . alpn=h2 proto=mcp path=/mcp
```

These are proposed records, not proof that they are published. Check whether the authoritative provider accepts the current `well-known` and `proto` SvcParamKeys. Where it does not, use only the fallback form described by the current draft or wait for provider support rather than substituting unregistered numeric parameters blindly.

DNSSEC is recommended by the current draft. In Cloudflare, enable DNSSEC for the zone, then follow the dashboard's DS-record instructions at the registrar. Do not add a DS record manually until Cloudflare supplies the exact values.

## Cloudflare Markdown for Agents

The plugin emits `Vary: Accept` on public HTML pages and keeps HTML as the origin default. It does not falsely label HTML as Markdown. Cloudflare's edge converter must be enabled separately:

1. Open the Cloudflare zone for the confirmed canonical hostname.
2. Go to **Agent Readiness → Markdown for Agents**.
3. Enable **Serve Markdown to AI agents** (subject to plan eligibility), or use a hostname/path Configuration Rule.
4. Test a public HelpCenter article using `Accept: text/markdown`; expect `Content-Type: text/markdown`, `Vary: Accept`, and `x-markdown-tokens` where emitted by the converter.

The current Cloudflare documentation lists Pro, Business, Enterprise and SSL for SaaS as supported plans.

## Payment discovery

No paid or billable API operation is exposed by this plugin. It therefore does not publish `x-payment-info` or a fictitious MPP payment endpoint. Add MPP discovery only when a real payment operation, amount, currency, payment method and payment authorization flow are implemented.

## Post-deployment checks

- Fetch `/.well-known/api-catalog`, `/openapi.json`, `/.well-known/ai-catalog.json`, `/.well-known/mcp/server-card.json` and `/.well-known/agent-skills/index.json` without a WordPress login.
- Send `Accept: text/markdown` to a public HelpCenter article and verify the actual response headers and body.
- Query `_index._agents.hckimg.site` for SVCB and verify DNSSEC validation with a DNSSEC-validating resolver.
- Check the homepage Link response header.
- Run the Agent Ready scanner again after the DNS and edge settings are deployed.
