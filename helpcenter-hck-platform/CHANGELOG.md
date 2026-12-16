## 0.1.83 — Guard Support Operations against legacy path collisions

- Validate pre-existing HelpCenter path and asset constants against the combined plugin directory before rendering Support Operations.
- Stop safely with HTTP 503 and administrator-only path details when an old theme/plugin bootstrap points HelpCenter templates or assets at another directory.
- Load the Operations workspace from the canonical plugin path after validation instead of relying on an unverified global include path.
- Return an explicit HTTP 500 diagnostic and write a server-log entry if the packaged Operations template is missing, avoiding a non-fatal include warning followed by an empty response.
- Preserve existing ticket, transcript, customer chat, assignment and saved Bot Customization data.

## 0.1.82 — Early Support Operations bootstrap diagnostics

- Register direct Support Operations route recovery and the fatal-error shutdown handler from the plugin entry point, before HelpCenter or HCK modules are imported.
- Buffer only Support Operations requests from the beginning of plugin bootstrap, so fatal errors during HCK/HelpCenter imports or workspace rendering replace partial output with a diagnostic page.
- Include a bootstrap-stage marker in administrator-only diagnostics and retain server-side error logging.
- Remove the late duplicate route/fatal handler from the HelpCenter bootstrap.
- Add a regression guard for early registration order and make the release workflow execute the PHP regression cases that were previously run only by the validation workflow.
- No ticket, transcript, assignment, bot customization or customer-facing interface data is changed.

## 0.1.81 — Recover completely blank Support Operations requests

- Permit the combined platform to load HelpCenter when HCK was already loaded independently; still stop when a duplicate HelpCenter implementation is present to avoid class/function redeclaration.
- Add a direct `/support-operations/` request fallback before either product router, so stale host/CDN rewrite tables cannot prevent the route from resolving.
- Buffer the route response and render an administrator-visible PHP fatal diagnostic with the error message, file basename and line when an unrecoverable error interrupts the workspace; log the complete error server-side.
- Replace silent redirects for insufficient Support Operations permissions with an explicit HTTP 403 explanation.
- Preserve existing ticket, transcript, realtime and saved Bot Customization data.

## 0.1.80 — Restore Admin and Support Operation availability

- Advance the HelpCenter rewrite migration to 0.1.21 so existing installations refresh HelpCenter Admin and `/support-operations/` routes once after upgrade.
- Register Support Operation AJAX handlers immediately after the operations class loads, with an idempotent guard, instead of relying only on the later `init` bootstrap callback.
- Keep HelpCenter AI provider, Ably and push configuration available independently of the optional HCK settings bridge; HCK-only storage panels show a clear warning when their module is unavailable.
- Replace endless Bot Customization and AI workspace loading placeholders with explicit access or initialization errors.
- Surface Support Operation AJAX and snapshot failures in visible toast notifications with HTTP/response context.
- No customer transcript, ticket, assignment, Bot Customization saved-option, or realtime message data is deleted or migrated.

## 0.1.79 — Restore previous customer bot frontend

- Reverted the v0.1.77 customer-facing premium UI redesign that changed the established bot layout and styling.
- Restored the prior customer widget presentation from before v0.1.77.
- Kept existing Bot Customization settings and saved values; no new theme override layer is introduced.
- Preserved v0.1.78 customer AI realtime reconnection recovery and HTTP fallback.
- No changes to HCK ticket UI, agent dashboard, message storage, or ticket workflows.

## 0.1.78 — Customer AI realtime reconnection and transport audit

- Fixed the customer AI bot realtime lifecycle: failed/closed Ably connections now clear their stale connection reference and schedule a fresh token-backed connection.
- Added bounded exponential reconnect backoff (1–30 seconds), retry on an SDK/client script that was not ready at initial chat open, and retry cancellation when switching away from AI.
- Kept the WordPress conversation-sync poll active as the reliable fallback during realtime outages. The AI polling interval remains faster while Ably is attached and reverts to its fallback cadence during disconnects.
- Preserved existing transient Ably reconnect behavior for connecting/disconnected/suspended states; the plugin only rebuilds the client for terminal failed/closed states or a failed initial connect.
- Kept human-support realtime handling separate and unchanged; its existing reconnect/backoff and status polling remain intact.
- Added customer realtime regression coverage for the exact inline widget script, reconnect lifecycle, backoff, polling fallback, fresh-token callback, channel attachment readiness, least-privilege customer token, and durable MySQL outbox.
- This is a source and CI audit. It does not claim a live two-browser Ably test against the installed site's credentials; deployment verification remains required.

## 0.1.77 — Customer chatbot frontend redesign and UI audit

- Added a consolidated premium design-system override for the customer-facing widget: launcher, header, AI conversation canvas, welcome state, prompt cards, bubbles, composer, history, feedback actions, upload progress, handoff notices and error/retry states.
- Separated the AI conversation surface from the human-support transcript. AI chat now uses its configured message-canvas colour instead of inheriting the WhatsApp-style human transcript background.
- Connected saved Bot Customization colour tokens to the live widget for header, identity/avatar, launcher, AI/customer bubbles, human customer and agent bubbles, composer, send action, prompts, handoff, system notices, timestamps and unread divider.
- Preserved the existing human transcript row structure, sender avatars, message grouping, timestamps, attachment workflow, AI/human conversation switching and message/send handlers. Ably/realtime and transport code were not changed in this UI-only release.
- Improved mobile sizing with Visual Viewport and safe-area support, responsive composer sizing, reduced-motion handling, keyboard focus visibility and consistent hidden-state behavior.
- Added inline-widget syntax/regression coverage to development and release workflows. Live WordPress/browser interaction, visual rendering on the customer site and connectivity remain deployment checks; connectivity is explicitly deferred to a separate audit.

## 0.1.76 — Public agent discovery and read-only knowledge tools

- Added RFC 9727 API Catalog Linkset, OpenAPI 3.1 description, homepage Link response headers and public API health route.
- Added an ARD AI Catalog v0.9 release-candidate manifest and Agent Skills Discovery v0.2.0 index with a SHA-256 digest of the exact public skill file.
- Added a final SEP-2127 MCP Server Card at `/mcp/server-card` and the scanner-compatible `/.well-known/mcp/server-card.json` alias, with CORS, ETag and cache handling.
- Added a stateless MCP Streamable HTTP endpoint supporting modern 2026-07-28 discovery and the legacy 2025 initialize handshake, with origin checks, protocol-header validation and only two read-only public article tools.
- Added progressive WebMCP registration for browser-supported public HelpCenter pages only. The tools can search published articles and read one published article; they cannot access HCK tickets, private conversations, agent accounts or administration.
- Added `Vary: Accept` to public HTML responses so Cloudflare Markdown for Agents can convert at the edge without the origin mislabelling HTML as Markdown.
- DNS-AID publication, DNSSEC/registrar DS records and Cloudflare Markdown for Agents remain zone-level configuration steps; documented proposed records and post-deployment verification. MPP is not advertised because the plugin exposes no billable operations or payment flow.

## 0.1.75 — Independent HelpCenter and HCK agent capacity

- Separated HelpCenter human-support conversation workload/capacity from HCK ticket workload/capacity across automatic assignment, manual claim, reassignment, reopening, supervisor operations, agent directory and agent self-profile views.
- Preserved shared agent identity, online availability, heartbeat, cooldown and a per-agent concurrency lock; neither product's active work consumes the other product's capacity.
- Made workload verification fail closed per product, so a failed HelpCenter count does not block HCK assignment and a failed HCK count does not block HelpCenter assignment.
- Applied the Operations default capacity only to HelpCenter. HCK retains its independent per-agent limit and 15-ticket fallback default.
- Triggered queue recovery after either product's capacity is saved and added regression coverage for independent counts, limits, failure handling and UI reporting.
- Left the customer-facing chatbot frontend and Bot Customization renderer unchanged.

## 0.1.74 — Visible support dashboard diagnostics and recovery

- Added severity-coloured, dismissible Agent Desk toasts for server rejections, failed HelpCenter/HCK requests, upload failures, console warnings/errors, uncaught JavaScript exceptions, unhandled promise rejections, attachment-preview failures and network loss/recovery.
- Added deduplication and a capped toast queue so repeated realtime/polling warnings remain visible without flooding the screen. Diagnostic text is rendered safely as text.
- Preserved failed full live-transcript refresh requests across hidden tabs and retry failures; upload network exceptions now also flow through the toast layer.
- Added regression checks for toast severity, error capture, request reporting, safe text rendering and live refresh recovery.

## 0.1.73 — Comprehensive support dashboard audit and state/permission fixes

- Unified Agent Desk supervisor, support-manager and ticket-assignment permissions across ticket details, search, reassignment, private notes and HCK read access. Ordinary agents remain restricted to their own assigned work.
- Prevented converted HelpCenter conversations from being reopened through the customer/priority/status metadata editor; transcript summaries now follow assigned-ticket/own-closed/supervisor access rules.
- Kept private-note records and their conversation transcript copies synchronized on create, edit and delete, with realtime invalidation and full transcript refresh recovery for hidden tabs and busy polling.
- Made side-conversation creation/replies transactional and race-safe, including the initial message and participant checks.
- Ensured forced logout and account deletion return assigned HelpCenter and HCK tickets to their respective queues before access is removed. Prevented self-deletion and manager-account deletion by non-admins.
- Fixed follow-up email audit tracking and removed ambiguous second-send retries. The endpoint now reports when an email was accepted but its internal audit note was not saved.
- Fixed Support Agents directory search, exposed unavailable shared-workload status correctly, and prevented the HCK Agent Dashboard from showing database-failure sentinels as real workload.
- Added an end-to-end dashboard audit suite for AJAX handler wiring, permissions, assignment/release flows, note synchronization, summary access, mobile breakpoints and inline Support Agents JavaScript syntax.
- Left the public chatbot frontend and its Bot Customization presentation unchanged.

## 0.1.72 — Allow support managers to convert assigned follow-up conversations

- Matched the supervisor conversion endpoint's existing `hc_manage_ai_escalations` permission with the ownership check in the shared HelpCenter-to-HCK transaction.
- Support managers can now convert a conversation assigned to another agent from the supervisor inbox or Agent Desk; ordinary agents still must be the assigned owner.
- Kept the same supervisor check in both the Agent Desk conversion service and the transaction's final ownership recheck, so the permission remains enforced under the row lock.
- Added regression coverage for support-manager authorization and retained agent ownership restrictions.

## 0.1.71 — Fix Agent Desk follow-up ticket conversion

- Corrected the shared workload check during HelpCenter-to-HCK conversion. The source HelpCenter conversation is excluded while capacity is checked, so transferring an existing assigned conversation does not double-count it as new work.
- Aligned the Agent Desk conversion service with its portal-access capability check and retained the server-side assigned-agent ownership restriction.
- Ensured portal-access agents who create a follow-up ticket remain assigned to that HCK ticket.
- Added regression coverage for workload transfer exclusion, conversion endpoint wiring, capability parity, and assignment preservation.

## 0.1.70 — Align HCK conversation bubbles and restore Bot Customization save

- Matched HCK agent ticket history and realtime messages to the HelpCenter conversation rules: customer bubbles on the left, agent bubbles on the right, consistent avatar/author/role headers, and each message timestamp inside its own bubble.
- Mirrored the same presentation in the HCK customer ticket portal: the customer's own messages appear on the right and support-agent messages on the left. Initial history, realtime messages, and optimistic sending bubbles now share the same structure.
- Kept sender grouping consistent across HCK agent and customer views: consecutive messages from the same sender within five minutes hide repeated author/avatar details while retaining an individual timestamp on every bubble. Removed the extra “5+ minute gap” divider.
- Restored the existing AI settings Save button to the Bot Customization workspace. It remains connected to the original AI settings form, authenticated AJAX save handler, and success/error notice; it does not introduce a separate bot frontend or styling system.
- Left the public chatbot frontend renderer and its appearance settings unchanged. The bot continues to read its saved appearance from the existing Bot Customization settings.
- Added regressions for HCK server-rendered, realtime and optimistic message markup; five-minute grouping; mirrored customer/agent styling; and the relocated Bot Customization save control.

## 0.1.69 — Fix Agent Desk selection, Claim visibility and composer

- Keep the selected HelpCenter ticket card synchronized immediately when a conversation opens, when the inbox list refreshes, and when returning to the workspace. Apply the same selected state to the home ticket cards.
- Make the native hidden state authoritative for styled buttons. Standard HelpCenter Claim is now explicitly disabled unless the server-confirmed state permits reopening that agent's own closed ticket, and the click handler checks the same ticket ID and permission token before submitting.
- Remove the redundant visible Send reply footer/button; keyboard Enter-to-send continues to use the existing message persistence path.
- Compact the composer controls, textarea, and attachment/tool icons, and align the conversation title, edit control, and ticket metadata in the header.
- Move message timestamps into the bubble metadata only and include seconds there.
- Save HelpCenter private notes atomically to both the internal workspace-notes table and the ticket transcript as sender_type=internal_note. Customer-facing message queries continue to exclude these rows; support agents receive the note in chat and the internal-notes panel, with a realtime ticket event after commit.
- Add regression coverage for selected-card state, Claim guards, compact composer controls, duplicate timestamps, and private-note transcript privacy.
  
## 0.1.68 — Restore Agent Desk controls and prevent stale ticket state

- Compared the workspace control behavior with the v0.1.50 release (17 versions back) and restored direct per-button listeners for the static queue tabs, customer-context tabs, and Reply / Private Note composer modes. The current chat transcript renderer, message ordering, chat layout and visual styling are retained.
- Prevented incremental ticket polling from forcing the composer back to Reply, so a selected Private Note mode stays selected while the transcript refreshes.
- Fixed the HCK previous-ticket loading race: each details request now uses its captured ticket ID and a request generation, and an older response cannot overwrite the currently selected ticket or its Claim state.
- Claim is hidden and disabled while a new HCK ticket is loading. Visibility now uses one server-backed predicate that checks `can_claim`, `can_handle`, ticket status, assignee name, and all supported assignee ID fields. The click handler rechecks the selected ticket and claim state before sending.
- Added regression tests for direct control wiring, persistent composer mode, assignment-aware Claim visibility, and stale HCK response rejection.

## 0.1.67 — Repair Agent Desk initialization and ticket realtime permissions

- Fixed the notification-settings DOM insertion so the reference node is always a direct child of the selected header. Optional alert setup now fails safely without preventing the rest of the Agent Desk from registering its controls.
- Hardened relocation of the existing floating Alerts control to use the settings host's actual parent and avoid moving an ancestor/descendant into itself.
- Applied the existing server-side `$can_publish_agent` decision to the private HelpCenter ticket reply channel. Only an administrator or the currently assigned agent on a non-closed ticket receives publish access; other staff remain subscribe-only.
- Added regression checks for safe DOM insertion and least-privilege Ably capability generation.

## 0.1.66 — Repair Agent Desk assignment controls and request recovery

- Added a server-calculated `can_assign` permission to both initial and incremental HelpCenter ticket responses. The assignment picker, search, hidden select, and Reassign button now enable only for the assigned agent or a supervisor authorized to transfer the ticket.
- Fixed the loading-state regression that left assignment search and picker controls disabled after ticket details loaded.
- Added a shared multipart request helper for HCK replies and HelpCenter staged replies. It refreshes an expired nonce once and retries the original FormData without dropping uploaded files or repeated attachment fields.
- Added one-time nonce refresh to staged XHR file uploads while preserving upload progress. Cancelling or switching tickets invalidates the retry sequence, so a cancelled upload cannot restart unexpectedly.
- Removed the unused pre-save realtime relay path. Public replies remain database-first and use the committed server event for realtime delivery; a failed browser relay cannot block saving.
- Expanded the Agent Desk regression suite with runtime assignment-state checks, registered AJAX endpoint coverage, multipart nonce recovery checks, and upload-cancellation checks.

## 0.1.65 — Harden Agent Desk switching, action requests and claim visibility

- Moved queue, customer-context and Reply/Private Note switching to a single capture-phase delegated click dispatcher. Nested icons and labels now resolve to their parent control, and unrelated bubbling listeners cannot swallow the switch action.
- Added authenticated nonce refresh for the Agent Desk and HCK AJAX clients. A stale page token is refreshed once and the original request retried; concurrent refresh attempts share one request. This prevents expired cached page tokens from making the dashboard's actions appear dead.
- Tightened HCK Take ticket visibility: the action is suppressed when the API reports the current agent can already handle the ticket, either assignment column contains an owner, or an assignee name is present.
- Added regression coverage for capture-phase navigation, delegated context/composer switching, nonce recovery and assignment-safe Take ticket visibility.

## 0.1.64 — Restore Agent Desk navigation and correct claim/reopen states

- Queue navigation now uses an early delegated click handler, so clicks on tab labels or icons switch between Assigned, Created and Closed by Me reliably.
- Queue tabs remain clickable while list requests are loading. Existing request sequencing prevents stale responses from replacing the newly selected queue.
- The Closed by Me action is now labelled **Reopen ticket**, and only appears for the agent who closed that ticket. It no longer presents an already-assigned closed ticket as something to claim.
- HCK previous-ticket ownership is normalized across both `agent_id` and `assigned_to`. Claim is available only when both assignment fields are empty and the ticket status permits claiming; the browser and server enforce the same rule.
- Added focused regression checks for queue event wiring, non-blocking tab navigation, reopen labelling and dual-column HCK ownership.

## 0.1.63 — Repair live Agent Desk controls, full-width chat and AI/customer transcript roles

- Restored the full-width conversation workspace: removed the 880px/760px inner chat cap and made the transcript and composer stretch to the available centre column on desktop, tablet and mobile.
- Fixed standalone live conversations using the actual assigned HelpCenter ticket ID for customer edits, private notes, metadata, assignment, summaries, follow-up email, text assistance, file staging and replies. Workspace notes and side conversations now load in live mode too. Server-side ownership checks remain in force.
- Fixed the private-note event handler so it does not intercept HCK's own composer path; the private-note modal now saves to the selected product's correct store.
- Added a visible Send / Save private note action that forwards to the existing message persistence handler, with a distinct colour for private-note mode.
- AI/assistant/bot sender variants now resolve to the AI style and AI replies align on the right. The customer's original concern has a premium violet/blue treatment distinct from ordinary white customer messages.
- Removed the five-minute gap pill entirely while retaining the five-minute sender/avatar grouping rule.
- Added regression coverage for active-live control wiring, HCK note isolation, visible send action, full-width responsive layout, customer-concern styling, AI alignment and the absence of gap warnings.

## 0.1.62 — Agent notification sound preview and action audit

- Fixed the Agent Desk “Test ticket sound” action so it no longer fails silently. It is disabled when sound alerts are disabled by the administrator; when browser-local sound volume is zero it tells the agent how to fix it; otherwise an explicit preview click can play the selected sound even when routine incoming alerts are muted for that agent.
- Kept site-admin sound policy, browser push permission, per-agent mute preference and selected assignment/reply sounds separate. The test preview does not unmute routine incoming alerts or change saved preferences.
- Added regression coverage for the test-preview handler, muted-preview behaviour, administrator-disabled state, zero-volume feedback, and the existing notification permission delegation.

## 0.1.61 — Correct sender grouping, customer bubbles and premium Agent Desk actions

- Fixed sender grouping at the transcript source: after chronological ordering, initial history, realtime additions and older-history prepends are regrouped against the actual previous sender. Repeated avatars and sender headers now collapse for consecutive same-sender messages up to and including five minutes; larger gaps get one divider.
- Kept customer messages and the original customer concern on the white glass bubble with dark readable text at the same message size. The concern marker is a small blue label and no longer turns the whole customer bubble amber.
- Added a dedicated premium colour layer for Agent Desk counters, queue tabs, ticket status/priority chips, unread markers, action buttons, customer-context tabs/cards, message tools and focus states. Existing Font Awesome icons are colour-accented by action; button labels and functions are unchanged.
- Preserved the actual PHP/HTML/JS workspace, real inbox/card navigation, ticket claim/resolve, follow-up creation, assignment, customer editing/email, reply/private-note composer, attachment upload, Ably realtime, deep links and permissions.
- Added regression coverage for sender identity grouping, the inclusive five-minute boundary, history/realtime grouping hooks, white customer/original-concern treatment, dashboard action colours and retained event handlers.

## 0.1.60 — Reference-matched HelpCenter Agent chat and site-wide Inter typography

- Reworked the HelpCenter Agent Desk conversation pane to match the supplied chat-standard.html: translucent glass shell and header, radial pale background, compact sender metadata, left/right grouped message rows, blue-violet agent bubbles, white customer bubbles, cyan AI bubbles, amber private notes, centered system events, glass attachment cards, and the reply/private-note composer.
- Kept the existing inbox navigation, customer-context panel, live ticket data, permissions, AJAX requests, message persistence, Ably realtime delivery, deduplication, upload handlers, private-note editing and read acknowledgements. The stylesheet targets the real production DOM; it does not add the reference file's demo messages or fake actions.
- Added responsive conversation styling for tablet, mobile and narrow phones without overriding the existing inbox/chat visibility switch.
- Standardized the Inter Google Font weights to the exact family and weights used in the uploaded HTML and applied Inter to the full HelpCenter + HCK site and WordPress admin text UI while preserving Font Awesome, Dashicons and code fonts.
- Added regression checks for the real transcript markup, chat palette, AI-vs-agent role mapping, composer, responsive rules, and retained production handlers.

## 0.1.58 — Reference-led Agent Desk dashboard and source cleanup

- Refreshed the full HelpCenter Agent Desk presentation to follow the supplied three-panel reference: a clearer inbox, a more polished conversation workspace, and a compact customer-context rail.
- Updated the top navigation, search rail, ticket cards, home overview, message bubbles, sender rows, timestamps, attachment previews, reply/private-note composer, and customer detail cards.
- Kept the existing production markup, ticket data, PHP permission checks, AJAX actions, message persistence, private notes, upload flow, deduplication, and Ably handlers. No demo messages or fake send/close actions were introduced.
- Added a dedicated dashboard design regression test and included it in both CI validation and release packaging.
- Consolidated legacy HelpCenter/HCK patch-note and deployment text files under the repository-level `docs/legacy-implementation-notes/` archive. They are no longer bundled inside the WordPress plugin ZIP; their original file bodies and paths are retained.
- Kept `helpcenter-hck-platform/CHANGELOG.md` as the single package release changelog and moved the HCK Nginx attachment-protection instructions into `MIGRATION.md`.
- Removed the obsolete one-time `incoming/README.md` import instruction. Vendor documentation, deployment requirements, current package documentation, and runtime source files are retained.

## 0.1.52 — Exact reference chat layout and reliable human-ticket refresh

- Human ticket opening now writes `hc_support_ticket` into the current page URL using `history.replaceState`; a refresh restores that exact ticket before considering stale AI-view state. Closing the widget or switching back to AI removes the route marker.
- Rebuilt the HelpCenter transcript rows to match the supplied layout: 32px user/bot/agent avatars, fixed avatar spacers for grouped messages, user-right and other-left rows, green visitor bubbles, white bot/agent bubbles, copyable message text and CSS-only unselectable timestamps.
- Same-sender messages group only when consecutive and within five minutes; longer gaps show the full formatted timestamp divider.
- Added regression checks for URL-based ticket restoration, route cleanup, message row structure, palette, avatar lanes and timestamp grouping.

## 0.1.51 — Apply the chat design across live, history and realtime transcripts

- Corrected the HelpCenter live human-chat CSS cascade so customer messages render blue and human-agent replies green despite older human-mode overrides.
- Updated the HelpCenter Agent Desk transcript after the old v0.1.49 overrides: 32px reserved avatar lanes, blue customer bubbles, green agent bubbles, five-minute grouping, long-gap dividers and CSS-only unselectable timestamps.
- Applied the same transcript design and timestamp treatment to HCK ticket admin and customer history, including messages appended from Ably in realtime.
- Added targeted regression coverage for the actual render paths and strengthened CI to run the new checks before packaging.

## 0.1.50 — Restore-safe HelpCenter human chat and consistent message rendering

- Fixed refresh and deep-link restoration so an open human-support conversation returns to the selected ticket instead of falling back to the AI welcome screen. The current human/AI view is stored per tab, and explicit ticket query links are resolved before transcript restoration.
- Unified the HelpCenter AI and human-support message presentation across history, optimistic customer sends, quick replies, HTTP reconciliation, Ably realtime updates and live agent replies.
- Applied blue customer bubbles and green agent bubbles to the human-support transcript.
- Added 32px sender avatars with a reserved avatar lane, compact same-sender grouping for adjacent messages within five minutes, and a visible divider after longer gaps.
- Rendered full date/time labels only with CSS pseudo-elements so the timestamp text is not included as selectable message content.
- Preserved AI source links when an assistant message arrives through realtime before the HTTP response.
- Added regression assertions for refresh restoration, selected-view persistence, sender colours, avatar sizing, five-minute grouping, time-gap dividers and CSS-only timestamps.
- PHP syntax and full regression, JavaScript, Cloudflare Worker and package ZIP validation are required by the release workflow before publishing.

## 0.1.49 — Restore HCK chat design and harden Agent Desk workflows

- Restored the Agent Desk message renderer to the HCK message anatomy: sender avatar, sender name/role/time, separate message bubble, attachment group and matching internal-note/system states. Preserved the Agent Desk's message IDs, sequence metadata, edit/delete controls and retry hooks.
- Restored the HCK customer conversation data attributes and role classes, and applied the premium navy/purple ticket subject hero to the customer ticket view. Kept the native HCK Admin ticket renderer and its original premium detail hero intact.
- Added a **Created** Agent Desk queue backed by the HCK HelpCenter conversion-link table. Tickets created by the signed-in agent open directly in the native HCK ticket detail screen.
- Fixed server-side route recovery for refreshing an open Agent Desk ticket, and added the Created queue URL with a one-time rewrite refresh.
- Simplified Operations → Quick replies to a list of reply-message text boxes only. Agents see every matching saved reply when any typed word or character occurs in the reply. Suggestions are compact and scrollable; Good Morning, Good afternoon and Good evening remain separate greeting suggestions. With no matching saved reply, no saved-template suggestion appears.
- Kept Enter-to-send and Shift+Enter line breaks, and made the compatibility Send action inaccessible in the visible composer.
- Aligned Agent Desk staged-upload and bug-report authorization with the Agent Desk's actual eligible support-agent roles, resolving the incorrect session-refresh rejection.
- Removed the floating “Get ticket alerts when away?” opt-in banner, repaired the missing announcement-sound setting that interrupted notification controls, and retained browser notification setup inside the Agent Desk notification panel.
- Applied a consistent system/Inter font stack and mobile refinements to Agent Desk, HCK Admin and HCK customer screens.
- Added regression coverage for Created ticket routing, HCK markup/hero preservation, quick reply search, uploads, bug reports and notification controls.

**Architecture:** HelpCenter and HCK retain their separate tables, permissions and transcript formats. The Created view reads the existing conversion link table; uploads still use the existing staging flow; Ably and Cloudflare roles are unchanged.

## 0.1.48 — Agent quick replies, durable workspace routes and HCK customer portal

- Added Operations → Quick replies for administrators to create, edit and remove agent response templates. Templates have a label, trigger phrase and suggested message; {customer name} and {agent name} placeholders are filled from the active conversation and agent profile.
- Added contextual Agent Desk suggestions that appear only when the current draft matches a trigger. Typing Hi can suggest “Hi, Mohan.”; typing Good displays separate Good Morning, Good afternoon and Good evening greeting cards. No typed match produces no template recommendations. The built-in time-of-day greeting cards are only shown when the draft starts with “Good”.
- Removed the visible Send button while retaining the existing keyboard/send compatibility handler. Reduced the composer height and aligned agent/customer bubbles with the HCK sender-row and bubble design.
- Added refresh-safe Agent Desk URLs for ticket details, assigned/closed queues, search and the agent profile. Added a one-time rewrite refresh migration for existing installations. Opening a ticket no longer starts a redundant initial queue request, and idle queue polling pauses while a ticket is open.
- Refreshed the HCK customer dashboard, ticket list, ticket creation, ticket detail and conversation layouts with responsive page-specific styling.
- Replaced the HCK customer login link-out with a standalone account page supporting username/email plus password and email one-time codes. OTP codes are hashed, expire after 10 minutes, are single-use, have a five-attempt limit and resend cooldown, and use neutral send responses to avoid confirming whether an email is registered.
- Added regression checks for routes, quick reply matching, admin-only saving, compact composer, customer password/OTP login and responsive customer pages.

**Architecture:** HelpCenter and HCK ticket tables, transcript formats, permissions and customer workflows remain separate. The new customer login uses WordPress accounts; MySQL remains the live system of record, Ably remains realtime, and Cloudflare remains the existing mirror/limited-read pilot.

## 0.1.47 — Agent workspace correctness and ownership hardening

- Consolidates the latest merged agent-workspace fixes, including the CRM composer initialization-order correction.
- Revalidates agent ownership at the write boundary for HelpCenter ticket replies, closes, transfers, CRM edits, internal notes, title changes and staged/direct attachments.
- Prevents former assignees from committing or retrieving agent attachments after a ticket transfer.
- Aligns agent presence and HelpCenter SLA calculations with the WordPress site timezone.
- Serializes availability-session changes and keeps administrator availability toggles, forced logout and session totals consistent.
- Restricts closed-conversation reopening to its original closer while preserving supervisor access.
- Retains separate HelpCenter and HCK ticket stores, transcripts, permissions and customer workflows.

**Validation:** Built from the development branch after its latest successful plugin regression run. The open HCK reply/upload ownership PR is not included until merged and validated.

## 0.1.38 — Support Operations workspace refinement

- Reorganized the Operations navigation into clear operational, team, AI/knowledge and platform-settings groups.
- Added a dedicated Agent details view backed by the existing live Operations snapshot. It displays availability-session time, shared workload/capacity, product-specific routing status, waiting counts, recorded HCK response/resolution measures, follow-up totals where available, and currently assigned actionable work. It does not add duplicate workload calculations or infer missing timing data.
- Added a direct View details action to each agent directory row. Refined the Support Agents page controls, action hierarchy, button colors, focus/disabled states and small-screen layout.
- Split General settings into separate HelpCenter and HCK workspaces, and Email templates into separate HelpCenter and HCK/lifecycle workspaces while retaining each product's original save scopes and handlers.
- Moved bot appearance, knowledge indexing, AI training, AI feedback/analytics and AI conversation history into their own top-level Operations workspaces. Configuration's AI section is now limited to provider credentials, models, Pinecone retrieval and usage limits.
- Replaced the AI conversation-history shortcut with the full existing searchable conversation-history panel.
- Preserved all existing WordPress option keys, encrypted credential storage, API handlers, nonces and product-specific ticket/transcript stores. Moved AI controls retain their original AI settings form association when rendered in their dedicated workspaces.
- Improved Support Operations navigation, panel spacing, responsive behavior and tab controls on tablet/mobile layouts.

## 0.1.36 — Native Support Operations configuration migration

- Replaced the Configuration iframe/shortcut arrangement with native editors rendered directly inside Support Operations → Configuration.
- Moved the complete R2 file-storage editor, Cloudflare infrastructure/provisioning editor, AI provider and Pinecone knowledgebase editor, and Ably realtime editor into the Operations workspace.
- Also moved browser push setup, subscription/device diagnostics and delivery-queue recovery into a fifth native Push Notifications module in the same Configuration workspace.
- Removed the moved R2/Cloudflare sections from HCK Settings, removed the Ably section from the original Human Support settings form, removed the standalone AI Platform page and its HelpCenter navigation entry, and removed Web Push from the general Admin Settings navigation.
- Legacy AI Platform, R2, Cloudflare and Web Push URLs redirect to their new Operations module instead of rendering a second copy of the settings page.
- R2, Cloudflare and Ably saves keep their existing option stores, encryption, nonces, API handlers and connection tests. Ably uses a dedicated \`operations_ably\` allowlist with no checkbox-reset group, so saving its API key cannot silently switch off unrelated Human Support notification settings.
- R2 mode changes and Cloudflare account saves return to the matching Support Operations module.
- General HelpCenter content settings and unrelated HCK ticket settings remain in their original workspaces. HelpCenter and HCK still retain separate ticket/transcript stores; WordPress/MySQL remains the live system of record; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot.

## 0.1.35 — Push delivery health and controlled recovery

- Expanded the Web Push outbox with per-item last-attempt time, last successful-attempt time, a safe error code and aggregate endpoint outcome counters.
- Added a read-only delivery health view to Notifications & Web Push, showing pending, ready, leased and permanently failed work, accepted-by-provider volume in the last 24 hours, oldest pending age and next retry.
- Added administrator-only recovery that requeues at most 50 permanently failed outbox items, requires the existing admin nonce, preserves the notification key and partial-failure endpoint subset, and resumes the normal worker/backoff path.
- Records expired endpoints separately from successful provider acceptance. Expired subscriptions are removed from subscription, presence and ticket-map records and are no longer misleadingly reported as accepted deliveries.
- Recent failed records expose only row IDs, attempt counts, error codes and aggregate outcomes; the dashboard does not expose endpoint URLs, subscription keys, payload bodies or customer message content.
- Added dedicated regression coverage for schema upgrades, outbox fencing, safe diagnostics, administrator retry authorization, bounded retries and expired-subscription classification.

**Delivery boundary:** "Accepted" means the push service accepted the request, not that the browser or operating system displayed a notification. Real-device verification is still required. Ably remains the realtime channel for active agent workspaces; Web Push is the background-alert channel. HelpCenter and HCK continue to share the existing opt-in/subscription transport.

## 0.1.34 — Durable HCK dispatch history and recovery reliability

- Added a dedicated MySQL table for durable HCK automatic-assignment run history, with bounded retention and scheduled pruning. The history stores operational counters and trigger metadata only; it does not store customer messages, subjects, email addresses, credentials or transcript content.
- Records distinct dispatch triggers for new customer tickets, customer replies, agent-created tickets, HelpCenter conversions, shared recovery passes and the minute recovery cron.
- Captures queue size before/after, tickets examined, online agents, candidate checks, capacity blocks, workload-unavailable checks, lock conflicts, presence/capacity recheck failures, conditional-write conflicts, database write errors, assignments and elapsed time.
- Makes the HCK dispatcher exception-safe: per-agent locks are released in a \`finally\` block and the in-request running guard is always reset, including after errors.
- Exposes the eight most recent HCK dispatch runs under Support Operations → Workload & assignment, alongside the existing read-only queue diagnosis.
- Keeps the existing independent HelpCenter/HCK queues and dispatchers, shared capacity authority, queue priority/aging, cooldown, handoff timeout and per-agent limits unchanged.

**Other agreed workload features retained:** Shared active-work capacity, configurable default and per-agent capacity, HelpCenter handoff wait, post-conversation cooldown, independent auto-assignment switches and queue-age priority escalation remain in the Workload & assignment workspace. No Cloudflare write cutover, ticket mutation or production deployment is included.

## 0.1.33 — Read-only queue dispatch diagnostics

- Added a read-only supervisor diagnosis for the next 12 waiting HelpCenter escalations and HCK tickets, ordered using each product's own dispatcher priority and queue-age rules.
- Shows the queue position, saved priority, status, wait age and ticket workspace link for each sampled record.
- Summarizes product-specific eligibility and current blockers: automatic assignment disabled, no eligible agents, forced logout, manual offline status, stale/missing heartbeat, cooldown, full shared capacity or unverified workload.
- If eligible agents currently have free shared capacity but a sampled ticket remains unassigned, the dashboard says so without pretending it can prove a past lock race or failed write.
- Shows the last recorded HelpCenter dispatch summary when available. Explicitly notes that HCK does not yet persist equivalent per-run diagnostics.
- Diagnostics do not call either dispatcher, acquire assignment locks, write ticket records, change agent availability or alter priority fields.

**Architecture boundary:** HelpCenter and HCK queue tables, transcripts, status rules, assignment policies and independent dispatchers remain separate. Both products continue to use the shared capacity authority. WordPress/MySQL remains the live write system; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot. This release does not change the dispatch execution path.

## 0.1.32 — Product-aware agent readiness and heartbeat diagnostics

- Corrected supervisor availability diagnostics to respect forced logout and show whether each agent has a fresh, stale or missing heartbeat plus its age in seconds.
- Made HelpCenter and HCK eligibility diagnostics match their respective dispatchers, including capability-only agents and the configured support-agent list.
- Added separate per-product readiness states for auto-assignment off, ineligible, forced logout, manually offline, missing/stale heartbeat, unverified workload, cooldown, at capacity, near capacity and ready.
- Changed the supervisor snapshot to fail closed when shared workload functions are absent or return an error sentinel; it no longer displays an unverifiable workload as zero.
- Added shared-map versus legacy HCK capacity metadata diagnostics. The shared capacity helper remains authoritative; a legacy mismatch is reported, not used to block dispatch or overwrite settings.
- Updated queue intelligence to explain blockers independently for HelpCenter and HCK, using each product's own auto-assignment setting and actionable queue count.
- Added regression checks for heartbeat freshness, forced logout, product-specific eligibility/readiness, fail-closed workload reporting and capacity metadata drift.

**Architecture boundary:** These are supervisor diagnostics and presentation changes only. The existing HelpCenter and HCK dispatchers, queue ordering, independent auto-assignment switches, ticket tables, transcripts, assignment locks and shared capacity authority remain unchanged. WordPress/MySQL remains the live write system; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot. No production deployment or Cloudflare write cutover is included.

## 0.1.31 — Agent directory and workload visibility

- Reduced the Support Agents directory from seven columns to five by bringing each agent’s name, email and login ID together, and combining active-work usage with its shared capacity.
- Added a compact workload meter and kept the inline 1–500 shared-capacity editor. Changing a limit updates the visible meter immediately and reports the save result; failed saves reload the stored value.
- Grouped Edit profile, availability, password-reset email and Force logout in one accessible per-agent actions menu instead of displaying four buttons in every row.
- Added available/offline totals to the directory status line and retained search, selection, bulk deletion, refresh and all existing account operations.
- Reworked mobile rows to use labelled agent cards without repeating a large grid of action buttons.
- Added regression coverage for the five-column directory, action routing, workload meter, capacity editing and responsive layout.

**Architecture boundary:** This is an administration presentation and interaction update. The shared HelpCenter/HCK capacity source, availability logic, user permissions, separate ticket stores and account actions remain unchanged. WordPress/MySQL remains the live write system; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot.

## 0.1.30 — Support Agents workspace refinement

- Simplified the agent creation form so the primary workflow asks only for an agent name and work email, with shared active-work capacity presented as a separate, clearly explained setting.
- Moved the editable Login ID and password-management controls into a collapsed optional Account options section. Automatic secure password generation remains the default; administrators can still pre-generate a password or choose a manual password of at least 12 characters.
- Kept the shared workload limit and its existing 1–500 bounds/default unchanged.
- Improved the form's responsive layout and automatically collapse optional account settings after a successful account creation.
- Preserved the existing AJAX action, nonce, user role/capabilities, HelpCenter/HCK capacity synchronisation, invitation email workflow, password-reset templates and agent directory behaviour.
- Added regression coverage for the simplified primary fields, capacity control, optional account settings and retained password workflows.

**Architecture boundary:** This release changes the agent-administration presentation only. Agent identity, permissions, shared availability/capacity and separate HelpCenter/HCK ticket stores remain unchanged. WordPress/MySQL remains the live write system; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot.

## 0.1.29 — HCK agent Web Push enrollment and delivery

- Connected the standalone HCK Agent Workspace to the shared service-worker Web Push enrollment client. HCK-only staff can now save a browser subscription using their existing `hck_reply_tickets` capability instead of relying only on foreground JavaScript notifications.
- Replaced the HCK header's local-only permission prompt with the shared opt-in flow and added a server-originated test push to the signed-in agent's exact current browser endpoint.
- The HCK notification panel now distinguishes browser permission from a saved push subscription and exposes the server test only after enrollment is verified.
- Avoided duplicate hidden-tab notifications when the service worker already has a verified subscription.
- Passed the active HCK ticket into shared browser presence so a push for the exact visible ticket can be suppressed. Service-worker notification clicks now recognise existing `/ticket/` tabs.
- Corrected HCK assignment and customer-reply notification destinations to open the HCK ticket detail route, including for HCK-only users who cannot use the HelpCenter Agent Desk.
- Added regression coverage for HCK enrollment, exact-device self-testing, presence, notification click routing and HCK-only notification destinations.

**Architecture boundary:** HCK tickets, transcripts, customer workflows and permissions remain in the HCK system. This reuses the shared agent identity and Web Push transport only. WordPress/MySQL remains the live write store; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot. No live deployment or Cloudflare write cutover is included.

## 0.1.28 — Web Push enrollment reliability

- Fixed the standalone HelpCenter admin shell so the Notifications & Web Push setup page explicitly loads the shared browser push client. The page bypasses WordPress's normal footer hook, so its device opt-in button previously had no client bootstrap to handle the click.
- Made the bootstrap's floating agent opt-in prompt optional, preventing a duplicate prompt on the dedicated setup page.
- Removed a competing duplicate service-worker renewal message listener. Renewed subscriptions are processed through the existing IndexedDB-backed path, which persists the new endpoint and clears the renewal record after successful registration.
- Added regression checks for admin-page bootstrap, prompt suppression and single-path subscription renewal.

**Architecture boundary:** This is a notification-enrollment reliability fix only. HelpCenter and HCK keep separate ticket stores and workflows; WordPress/MySQL remains the live write system, Ably remains realtime, and Cloudflare remains the mirror/limited-read pilot. No live-site deployment or Cloudflare write cutover is part of this release.

## 0.1.27 — Agent workload intelligence

- Added live combined-capacity visibility: active workload, total shared capacity, free slots from online eligible agents outside cooldown, utilisation, near-capacity agents and at-capacity agents.
- Added queue-age intelligence for HelpCenter and HCK using each product's own actionable-unassigned statuses and recorded queue timestamps. The dashboard reports actual oldest wait age, not a speculative future ETA.
- Added per-agent routing readiness explanations for offline, cooldown, at-capacity, near-capacity, unavailable workload counts and agents ready to receive new work.
- Added cross-product resolution trend comparisons for the last seven days versus the preceding seven days, aggregated once per product and agent without merging ticket stores.
- Kept telemetry read-only; assignment order, capacity enforcement, availability, cooldown, locks, statuses, ownership and transcripts are unchanged.
- Added regression coverage for queue-age metrics, spare-capacity counts, agent routing explanations and seven-day trend data.

## 0.1.26 — Sample-qualified response-aware routing

- Added an opt-in shared distribution strategy that uses capacity utilization and active workload first, then compares recent first-response speed only when otherwise-tied agents each have at least five first-response samples in the last 30 days.
- Combines first-response evidence from the separate HelpCenter message ledger and HCK first-response SLA timestamp; no transcript, ticket, status, SLA or ownership data is changed.
- No response-speed preference is applied when either candidate lacks sufficient samples; the existing deterministic tie-break is retained. Response performance never overrides workload/capacity ordering. Existing routing modes and the legacy default remain unchanged.
- Added regression coverage for cross-product aggregation, minimum-sample neutrality, workload precedence and legacy strategy behavior.

## 0.1.25 — Cross-product queue recovery

- Added a deduplicated single-event recovery request that retries both existing HCK and HelpCenter dispatchers after workload capacity changes, public staff replies, ticket status transitions, transfers and closes.
- Added a one-minute HelpCenter recovery schedule to complement HCK's existing one-minute retry. This recovers missed availability events and unassigned tickets waiting for an agent cooldown to expire.
- Preserved separate product queues, automatic-assignment switches and ticket workflows. Both dispatchers continue to enforce shared capacity, presence, cooldown and per-agent locks before assignment.
- Added regression coverage for recovery-event coalescing, dual-dispatch coordination, HelpCenter periodic recovery and the slot-release trigger paths.

## 0.1.24 — Queue-age priority escalation

- Added opt-in age-based routing priority to unassigned HelpCenter and HCK queues. Each full configured interval promotes a waiting ticket one effective level, capped at Urgent.
- Uses HelpCenter `COALESCE(queue_started_at,created_at)` and HCK `created_at` queue clocks. The normal priority-first, oldest-first order remains unchanged when disabled.
- Computes effective priority at dispatch time; stored priority, ticket status, ownership, transcripts and independent ticket tables are never rewritten.
- Added a shared 1–1440 minute interval control, disabled by default for existing installations, with regression coverage for both queue clocks, bounds and dispatcher wiring.

## 0.1.23 — Capacity-aware routing controls

- Added a shared agent-distribution strategy for HelpCenter and HCK: capacity-balanced routing compares each agent's active workload as a share of their individual capacity; the legacy lowest-active-count strategy remains selectable.
- Preserved each product's priority-first, oldest-first queue order. The selected strategy only chooses among eligible agents and does not bypass availability, cooldown, capacity limits or the cross-product assignment lock.
- Kept existing installations on their previous raw-count behavior by mapping the historical `least_workload` value to the legacy `lowest_count` option until an administrator changes the strategy.
- Added runtime regression checks for both distribution modes and source-level checks proving both dispatchers use the same comparator.

## 0.1.22 — Configurable workload controls and configuration workspace

- Added an administrator-controlled default shared active-work capacity (1–500). It applies to newly created agents and agents without a personal limit; saved per-agent HelpCenter and HCK capacities remain authoritative.
- Added a configurable HelpCenter human-handoff wait (1–60 minutes). The watchdog cutoff, scheduled timeout, fallback eligibility, customer countdown and queue message all use the same setting. Assigned or connected conversations are not automatically converted.
- Kept the existing shared post-conversation cooldown (0–240 minutes), and preserved the existing priority-first / lowest-active-count assignment behavior as the legacy distribution option. Independent HelpCenter and HCK automatic-assignment switches remain intact.
- Embedded the existing R2 file-storage, Cloudflare infrastructure, AI/Pinecone provider and knowledge-base, and Ably settings editors in the unified Configuration workspace. Same-origin module frames remove only the outer admin shell; the original routed forms, nonces, save handlers, encryption and settings stores remain authoritative.
- Added direct-open fallbacks for each embedded editor. Browser push and notification delivery settings remain a top-level link so browser permission and service-worker actions run in a normal page context.
- Updated the Human Support settings page to display the configured handoff timeout instead of fixed five-minute copy.
- Updated new-agent capacity defaults to inherit the platform default and added regression coverage for shared-capacity precedence, dynamic handoff timing, embedded editors and reconnect countdown continuity.

**Architecture boundary:** HelpCenter and HCK retain separate ticket tables, statuses, transcripts, permissions and customer workflows. Shared agent identity, availability and actionable-work capacity remain common. WordPress/MySQL remains the live write store; Ably remains realtime; Cloudflare remains the mirror / limited-read pilot.

**Scope note:** The Configuration workspace embeds the existing settings editors rather than introducing a new credential-management layer. Additional routing strategies and further admin-editor consolidation remain follow-on work.

## 0.1.21 — Independent HelpCenter and HCK assignment policies

- Added separate automatic-assignment switches for HelpCenter human escalations and HCK actionable tickets in Support Operations → Workload & Assignment.
- Turning off one product's automatic assignment does not disable the other product's dispatcher; unassigned work remains visible for manual routing.
- Fresh support installations start with automatic assignment disabled for both products. Existing installations retain their previous automatic-routing behavior until an administrator changes either switch.
- Agent Available / Unavailable status and shared actionable-work capacity remain common across both products.
- Preserved sticky ownership for agent-created HelpCenter follow-up tickets. Timeout-generated follow-ups remain unassigned and follow the HCK assignment policy.
- Added regression coverage for independent dispatcher gates, separate settings persistence, fresh-install defaults, and follow-up ownership.

**Architecture boundary:** HelpCenter and HCK retain separate ticket tables, statuses, transcripts, permissions and customer workflows. No existing owner is changed when automatic assignment is disabled. WordPress/MySQL remains the live write store; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot.

## 0.1.20 — Expanded Support Operations dashboard and live monitoring

- Expanded the additive Support Operations workspace into dedicated sections for operational dashboard, unified queue, agents, workload and assignment, analytics, SLA monitoring, AI and knowledge base, conversation history, infrastructure, email templates, and general settings.
- Added current agent availability time from the existing availability-session ledger. Online state still uses the current presence heartbeat; the dashboard does not infer online state from session duration.
- Added HelpCenter human-handoff queue wait, assigned duration, and last-message response-wait indicators based on the existing escalation and message tables.
- Added recently updated chatbot conversations (10-minute activity window) and HCK SLA breaches from an independent oldest-first query. These counts and details do not merge the HelpCenter AI, HelpCenter human-support, and HCK record stores.
- Added a dedicated post-conversation cooldown editor with clear wording. It controls the existing cooldown applied when a HelpCenter human-support conversation is closed; it is not the handoff timeout or an HCK reply SLA.
- Added links to the existing AI/Pinecone, bot customization, indexing, training, history, Ably, Web Push, Cloudflare/R2, HCK settings and product-specific email template workspaces. The original settings forms and save scopes remain authoritative and are not combined into one save action.
- Preserved original HelpCenter and HCK routes and added regression checks for the new telemetry, separate data sources, old workspaces, and routing boundaries.

**Scope note:** This is the additive dashboard and observability foundation. Product-specific auto-assignment controls, the unified email-template registry, visitor page-context heartbeat, full central infrastructure editors, and expanded workload automation are not represented as complete in this release. Existing assignment behavior is unchanged. No database records or legacy settings are deleted.

**Architecture boundary:** HelpCenter and HCK continue to use separate ticket tables, statuses, transcripts, permissions and customer workflows. Shared workload capacity remains based on the established actionable statuses. WordPress/MySQL remains the live write store; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot.

## 0.1.19 — Restore original support administration and add numeric queue overview

- Restored the original HelpCenter Human Support page with both the live Support Inbox and complete Support Settings panel. Existing setting keys, save scope, nonce and AJAX flow remain intact.
- Restored the original HelpCenter Support Operations and Agents & Team navigation, Agent Directory and agent-account routes. Agent creation, directory, private-file retention and email-template tools remain accessible at their prior URLs.
- Restored the original HCK Ticket Management, Agents & Team, SLA Management, customer, ticket settings and ticket detail routes and sidebar navigation. Removed redirects that intercepted the original HCK admin pages.
- Kept the Support Overview at `/support-operations/` as an additional dashboard, not as a replacement for any original admin page.
- Added exact live counts for the combined open queue and separate HelpCenter/HCK queues. Counts include each product's open and waiting statuses, exclude merged HCK tickets and completed/closed records, and never merge ticket data.
- Added direct overview shortcuts to the original HelpCenter inbox/settings/agent pages and HCK ticket/team/SLA/settings workspaces.
- Kept one shared agent workload capacity across both products. The restored Human Support settings do not submit the obsolete separate per-product capacity field.
- Preserved the v0.1.18 AI experience customizer and responsive admin refinements.
- Added regression coverage for restored routes and menus, the full Support Inbox/settings page, source-specific queue counts and original-workspace shortcuts.

**Architecture boundary:** HelpCenter and HCK continue to use separate ticket tables, statuses, transcript formats, permissions and customer workflows. The overview is a supervisory dashboard only. WordPress/MySQL remains the live write store; Ably remains realtime; Cloudflare remains the mirror/limited-read pilot.

## 0.1.18 — Support Command Center and premium responsive admin

- Added a standalone Support Command Center at `/support-operations/` with an operational overview, unified ticket queue, agent/team workspace, performance view and configuration area.
- Combined recent HelpCenter live conversations and HCK tickets into one searchable `All queues` view with product-specific filters, source labels and links to each product's existing authorized detail view.
- Routed ticket reassignment through the existing guarded HelpCenter transfer and HCK bulk-assignment endpoints. Assignment options respect each product's actual agent eligibility, while both products continue to use the shared actionable-work capacity.
- Added team readiness and performance signals: online/assignable agent counts, shared workload/capacity, completed volume, overdue HCK tickets, average first public response and average resolution where timestamps are available.
- Consolidated agent account creation, directory, availability, shared capacity and email templates into the Command Center. The HCK SLA policy editor and Human Support configuration are available in its Configuration workspace.
- Removed the standalone Human Support inbox section. The former Human Support and Agents admin routes redirect to the relevant Command Center tabs.
- Replaced duplicate HelpCenter Support Operations / Agents & Team navigation and HCK ticket/team/SLA links with one Support Command Center entry. Legacy HCK operations routes redirect to the appropriate workspace tab.
- Cleaned up and aligned the Human Support settings layout while preserving its existing option keys, settings scope, nonce and AJAX save handler. Removed the stale hidden agent-capacity field to prevent an older settings form from overwriting a newer shared capacity value.
- Rebuilt the AI experience editor into a WordPress Customizer-style layout: controls on the left and a normal, non-fixed live preview on the right, stacking at narrower widths.
- Added responsive premium admin layout styles for HelpCenter and HCK. The seven-column agent directory converts into labelled mobile cards with responsive account actions.
- Added regression tests for route consolidation, shared queue source handling, product-specific agent eligibility, settings preservation, AI editor layout and mobile directory behaviour.

**Architecture boundary:** HelpCenter and HCK retain separate ticket tables, statuses, transcript formats, permissions and customer workflows. The Command Center is an operational view and does not merge ticket records or message histories. WordPress/MySQL remains the live write store; Ably remains realtime; Cloudflare remains the existing mirror/limited-read pilot.

## 0.1.17 — Unified workload capacity, agent console and push diagnostics

- Restored one shared per-agent actionable-work limit across HelpCenter live conversations and HCK tickets while keeping both products’ tables, statuses, transcripts, permissions and customer workflows independent.
- Capacity counts only agent-actionable records: HelpCenter `active` / `waiting_agent` and HCK `open` / `in_progress`. HelpCenter `waiting_customer` / `pending_email` and HCK `awaiting_reply`, resolved or closed records do not consume a slot.
- Applied the combined count and shared capacity to HelpCenter auto-assignment, queue claims, transfers, HCK auto-assignment, direct/bulk assignment, reopen, HCK agent-portal claims and HelpCenter-to-HCK conversion. Existing per-agent capacity precedence/defaults and cross-product assignment locks are preserved.
- Agent creation and the HelpCenter agent directory now expose one shared capacity value. The HCK team workload editor writes the same setting and its per-agent workload column displays the cross-product actionable count.
- Simplified the Support Agents workspace by removing the unrelated attachment-storage status card and making email templates collapsible; existing create, directory, account and template actions remain in place.
- Added agent-targeted push testing: administrators can choose an agent with saved device subscriptions and send a server-side test to those devices. The result explicitly distinguishes push-service acceptance from OS display.
- Enabled push enrollment, browser-presence updates and subscription maintenance for HCK-only staff with the existing `hck_reply_tickets` capability, not just HelpCenter portal users.
- Automatically recreate the recurring push-outbox retry and cleanup schedules when WordPress has removed them, even if the subscription tables are already up to date.
- Preserve the one-slot default for HelpCenter agents authenticated by capability without the dedicated support-agent role.
- Corrected the plugin updater's internal version constant to match the 0.1.17 plugin header.
- Added regression coverage for the shared workload, status exclusions, shared capacity synchronisation, agent console changes and per-agent push diagnostics.

**Architecture boundary:** HelpCenter and HCK retain their existing separate data models and customer workflows. WordPress/MySQL remains the live write store; Ably remains realtime; Cloudflare D1 remains the mirror/limited read pilot. This release does not switch support writes or identities to Cloudflare.

## 0.1.16 — Agent capacity, push alerts, settings isolation and preview parity

- New support agents now receive a configurable HelpCenter live-conversation capacity at creation, defaulting to one. HCK ticket capacity remains separate.
- Simplified the agent creation workspace by removing the duplicate Agent Desk information card.
- Replaced the blocking browser-request Composer installer with a fast check of the packaged Web Push library and VAPID key setup. Missing packaged dependencies now produce an immediate, actionable error.
- Added per-device push readiness diagnostics and an administrator test notification that reports push-service acceptance separately from operating-system display.
- Added agent browser push alerts for HCK ticket assignment and public customer replies. Push alerts remain independent of HCK email preferences and use message-identity-based outbox deduplication.
- Updated service-worker notification clicks to focus the existing support-agent portal for HCK ticket alerts.
- Corrected AI widget launcher icon and connected-status preview colours; wired handoff and unread separators to their actual text, line and background colour controls.
- Kept the AI preview beside appearance controls on desktop and medium-width layouts, with a responsive stacked layout on smaller screens.
- Scoped HCK suffix and auto-close/reminder validations to the Identity and Automation sections they belong to, so unrelated settings saves are not blocked by unrelated legacy values.
- Added CI regression checks for agent capacity, push setup and routing, preview colour parity, HelpCenter/HCK settings scope isolation and HCK section-specific validation.

## 0.1.14 — Consistent capacity admission across assignment paths

- Preserved HelpCenter `waiting_customer` and legacy `pending_email` states when auto-assigning or transferring a conversation. Those records stay assigned but do not consume an agent action slot.
- HCK transfer and bulk-transfer checks now enforce capacity only for `open` and `in_progress`; `awaiting_reply` remains assigned but does not consume a slot.
- Reopening an HCK ticket into `awaiting_reply` no longer fails because the agent is at capacity. Reopening into `open` or `in_progress` still checks the shared limit.
- HCK tickets claimed from customer history now use the same shared capacity lock and actionable-work check.
- Preserved Cloudflare outbox updates for HCK status/assignment changes, HelpCenter force-logout queue handling, and the existing direct-assignment flow.
- Full PHP, JavaScript, Cloudflare mirror/tombstone and Worker configuration validation passed.

## 0.1.13 — Actionable-work capacity accounting

- Shared agent capacity now counts only records requiring an agent action: HelpCenter `active` and `waiting_agent`; HCK `open` and `in_progress`.
- HelpCenter `waiting_customer` and legacy `pending_email` no longer consume an active-work slot.
- HCK `awaiting_reply` no longer consumes an active-work slot because that state is set after an agent reply and waits for the customer.
- When the customer replies, HCK returns to `in_progress` or HelpCenter returns to `waiting_agent`, so the case counts again when agent action is required.
- Linked HelpCenter conversions remain counted once: the converted HelpCenter source is excluded and its HCK follow-up is counted.
- Updated automatic assignment, HCK/HelpCenter capacity checks and agent-portal fallback counts; force-logout queue handling is unchanged.
- Shared capacity still applies across both products and database errors still fail closed.

## 0.1.12 — Direct assignment and actionable diagnostics

- Removed the Unassigned Queue tab and manual queue-claim controls from the agent workspace. New conversations are intended to be assigned to an eligible Available agent automatically.
- Removed the supervisor inbox's misleading self-claim button. Supervisors monitor and route; the assignment dispatcher chooses the agent based on current availability and shared capacity.
- Replaced the dispatcher option lock with a connection-scoped MySQL advisory lock released in a `finally` block, avoiding stale queue locks after PHP errors.
- Queue-dispatch exceptions are caught after ticket commit so a saved customer request is not converted into an HTTP 500 solely because assignment failed.
- Added a supervisor-safe assignment snapshot showing eligible agents, fresh Available presence, shared workload/capacity blockers and cooldowns.
- The supervisor inbox now displays assignment readiness and waiting counts. AJAX errors include the actual HTTP status and WordPress error message/body excerpt instead of hiding it behind a generic error.
- Preserved combined HelpCenter + HCK capacity enforcement, WordPress/MySQL live writes, Ably realtime, and the existing Cloudflare D1 mirror/read pilot.

## 0.1.11 — Agent capability parity and reliable queue claiming

- Automatic assignment now includes users granted either supported agent-portal capability: `hc_agent_portal_access` and `hc_manage_ai_escalations`, as well as the HelpCenter Support Agent role and explicitly configured agent IDs. This matches the portal's own access check.
- The administrator agent directory now uses the same eligibility pool, so capability-only agents are visible consistently in agent management.
- Fixed the lower-level claim guard: it previously rejected `active`, `waiting_agent` and `waiting_customer` queue rows even though the portal and conditional assignment update accepted them.
- Added regression checks for capability parity and all supported waiting states.

**Architecture boundary:** WordPress/MySQL remains the live support write store, Ably remains realtime, and Cloudflare D1 remains a mirror plus the existing transcript-read pilot with MySQL fallback.

## 0.1.10 — Direct assignment to available agents

- New human-support requests now run the queue dispatcher immediately after the MySQL transaction commits. WP-Cron remains a recovery mechanism, not the only trigger.
- Agent eligibility now includes accounts granted the dedicated HelpCenter agent capability, even when they do not have the custom agent role. This aligns the assignment pool with accounts that can actually enter the agent portal.
- Assignment, queue visibility, queue counts, heartbeat dispatch and manual claiming now recognise the same live waiting states: queued, active, waiting_agent, waiting_customer and pending_email, while still requiring an unassigned ticket.
- Manual availability changes and normal available-agent heartbeats both retry queue dispatch.
- Shared HelpCenter + HCK capacity checks, capacity locking and conditional single-winner assignment remain in place.

**Migration boundary:** MySQL remains the live support write store, Ably remains realtime, and Cloudflare D1 remains a mirror plus the existing transcript-read pilot with MySQL fallback.

## 0.1.9 — Reliable human handoff and single bot replies

- Added a dedicated Unassigned Queue to the HelpCenter agent workspace. Waiting live conversations are visible to enabled agents instead of being hidden until automatic assignment succeeds.
- Added a claim action for unassigned waiting conversations. The server verifies enabled-agent status, fresh availability, cooldown and shared HelpCenter + HCK workload capacity, then uses a conditional database update so only one agent can claim a conversation.
- Retried queue dispatch during normal available-agent heartbeats, so missed one-time cron dispatches and short-lived assignment-lock contention do not leave the queue idle until an agent manually toggles availability again.
- Reconciled the chatbot's HTTP assistant response through the same persisted-message-ID deduplication path used by Ably/history sync, preventing the same stored assistant reply from appearing twice when realtime arrives first. HTTP sources are retained when realtime created the bubble first.
- Added regression checks for queue visibility, safe claiming, heartbeat dispatch and AI message deduplication.

**Migration boundary:** Support writes remain in WordPress/MySQL, Ably remains the realtime transport, and Cloudflare D1 remains a mirror plus the existing limited transcript-read pilot with MySQL fallback. This release does not switch customer traffic or support writes to Cloudflare.

## 0.1.8 — Keep live mirror count and parity results visible

- Separated the live Cloudflare D1 record total from the parity-verification output so status refreshes cannot overwrite verification details or make the record count flash and disappear.
- Added regression assertions for the separate display targets and their update paths.

## 0.1.7 — Automatic admin nonce recovery

- Added a read-only, administrator-only AJAX endpoint that issues a fresh WordPress security nonce without requiring the expired nonce.
- Updated Cloudflare infrastructure actions to request a fresh nonce and retry the rejected action once; a second rejection is reported clearly instead of looping.
- Disabled caching for Cloudflare admin AJAX requests and updates the shared page nonce after a successful refresh.
- Extended the Cloudflare AJAX diagnostics regression test to cover nonce refresh, authentication and single-retry behavior.

## 0.1.6 — Cloudflare connection diagnostics

- Replaced the generic Cloudflare request failure with action-specific WordPress AJAX diagnostics, including HTTP status, expired nonce, missing handler, non-JSON/PHP response and network failure cases.
- Improved the Worker health check to distinguish connection failures, rejected Worker secrets, missing routes, invalid responses and individual D1/R2/Queue binding failures.
- Added safe machine-readable error codes to Worker health and infrastructure-provisioning AJAX failures. API tokens and Worker secrets are never included in browser diagnostics.
- Added a regression test for the Cloudflare diagnostic paths and corrected the CI test step so each PHP regression test runs as its own command.

## 0.1.5 — Cloudflare Infrastructure settings visibility fix

- Fixed the Cloudflare Infrastructure settings template being nested inside the R2 File Storage condition, which caused the Cloudflare page to display only its shared heading and description.
- Rendered Cloudflare provisioning and live-migration controls independently from R2 File Storage without changing either section's saved settings or migration behavior.
- Added a regression test to both validation and release workflows to ensure the Cloudflare section remains independent and retains its expected controls.

## 0.1.4 — Cloudflare consistency, migration and portal-read hardening

- Fixed article snapshot creation to load the WordPress database handle before reading HelpCenter article-category membership.
- Serialized D1 outbox/backfill write sessions with a MySQL advisory lock while persisting the returned D1 bookmark; removed unsupported lexical comparisons between opaque bookmark tokens.
- Kept the last confirmed write bookmark authoritative. D1 read-session responses do not overwrite it, preventing a late read from replacing a newer write bookmark.
- Normalized the D1 Sessions bookmark return value whether Cloudflare returns a string or an object containing a bookmark.
- Paginated large HelpCenter AI handoff histories in bounded 200-row D1 pages. If any page fails, the request uses the complete MySQL history instead of returning a partial transcript.
- Corrected the D1 regional read-replication configuration update to use Cloudflare's partial-update API and verify the resulting mode.
- Audited HCK customer/guest ownership, agent ticket access, linked HelpCenter ticket checks, HelpCenter assignment/closed-history/supervisor access and exact AI conversation scoping before D1 transcript/history reads.
- Added regression assertions for bookmark propagation and D1 tombstone ordering. Existing MySQL fallback and explicit read-pilot rollback remain in place.

**Migration boundary:** This remains a shadow mirror and a limited transcript-read pilot. WordPress/MySQL still receives support writes first; D1 does not replace the full customer portal, knowledge-base search, AI retrieval system, user/agent identity or permissions. Real-account Cloudflare provisioning and production browser/portal testing are still required before enabling the D1 read pilot.

# Changelog

## 0.1.3 — Cloudflare live-data mirror and agent transcript-read pilot

- Added a Worker/D1 API for authenticated live-record upserts, reads, status and revision-safe deletes.
- Added D1 live_records schema provisioning, separate from the existing archive-object tables.
- Added a durable MySQL outbox for HelpCenter and HCK source writes, asynchronous batched delivery, retries, and permanent-delete tombstones.
- Added resumable backfill of HelpCenter articles/categories/FAQs, AI conversation history, human-support transcripts and revisions, plus HCK tickets/messages/attachment metadata/audit logs/ratings/private customer notes.
- Kept WordPress users, roles, capabilities, passwords, agent identity and availability in WordPress. HelpCenter and HCK remain separate products and record types.
- Added parity verification using per-type row counts and latest-three sample SHA-256 payload checksums. D1 read enablement is blocked while counts/samples differ or pending/failed outbox rows remain.
- Added an opt-in D1 transcript-read pilot for the HelpCenter Agent Desk and HCK agent ticket view, retaining WordPress access checks and MySQL fallback for Worker failures or unreplicated ticket updates.
- Added an immediate admin rollback to MySQL transcript reads.
- Added revision-ordered tombstones for hard deletes and retention cleanups so older queued upserts cannot restore deleted D1 records.
- Added safer live replication request batching and D1 payload size checks.
- Added automatic D1 global read-replication provisioning and read-back verification (requires D1 Write/Edit permission).
- Added D1 Sessions and database bookmarks across mirrored writes and transcript reads to preserve sequential consistency while allowing read-replica routing.
- Added admin diagnostics for replica mode and whether the most recent transcript read was served by primary or a regional replica.
- Added regression checks that all D1 batch statements belong to the same session and that a read continues from the bookmark produced by the previous write.

**Migration boundary:** This release does not make D1 the authoritative database. Customer ticket pages, article/search reads, AI context reads, most dashboards and all WordPress identity/permission lookups remain on their existing paths. Writes still commit to MySQL first and are mirrored asynchronously. The attachment destination remains controlled separately on HCK Settings → R2 File Storage. No production data is switched until an administrator provisions Cloudflare, completes the backfill, passes parity verification and explicitly enables the read pilot.

## 0.1.2 — Shared agent workload

- Added a shared workload count across active HelpCenter conversations and active HCK tickets without merging their tables, queues, transcripts, routes or customer workflows.
- Enforced the same per-agent capacity across HelpCenter auto-assignment, claims, transfers, restores and reopen actions; HCK assignment, bulk assignment, agent-created tickets; and HelpCenter-to-HCK conversion.
- Added per-agent MySQL named locks around cross-product capacity checks and assignment writes to reduce concurrent over-assignment.
- Synchronized capacity changes from either admin workspace into the existing HelpCenter setting and HCK user-meta locations.
- Preserved existing capacity precedence and defaults: explicit HelpCenter capacity first, then existing HCK per-user capacity, then one for unconfigured HelpCenter agents and 15 for HCK-only staff.
- Updated agent directory, assignment picker, HCK agent workload ring, team workload table and Human Support settings to display the combined count and shared capacity.
- Added regression tests for workload aggregation, exclusions, capacity precedence/defaults, settings synchronization, locks and fail-closed database errors.
- Added a dedicated development-branch validation workflow.

## 0.1.1 — GitHub updater bootstrap

- Added GitHub Releases-based WordPress plugin updates.
- Added a Tools → HelpCenter Platform Updates settings page.
- Require a published ZIP and SHA-256 sidecar; downloaded packages are verified before WordPress unpacks them.
