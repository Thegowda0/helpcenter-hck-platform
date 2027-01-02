## 0.2.78 — Control Panel root routing, responsive Operations and filtered ticket history

### Agent Overview and performance reporting
- Add the same date-filtered reporting dashboard to the signed-in Agent Desk and authorised Control Panel agent profiles, with Today, This week, This month, single-day and custom-range filters.
- Report handled tickets from retained public agent replies and resolutions from explicit HelpCenter close ownership or HCK status-change audit events.
- Separate HelpCenter and HCK handled/resolved trends, first-response and resolution-time averages, current assignments, per-product capacity, HCK SLA overdue work and HelpCenter-to-HCK follow-ups attributed to the converting agent.
- Add clickable recent ticket activity and preserve original HelpCenter/HCK ticket workspaces; current workload is a live snapshot and is not presented as historical workload.
- Enforce self-only agent access, manager direct-report scope and administrator access to enabled support agents. Missing source data is shown as unavailable.
- Remove generic last-activity/update timestamp fallbacks from the existing agent resolution trend counters and add regression coverage for permissions, attribution and date filters.



### Control Panel route and page recovery
- Normalize the Control Panel route from its canonical request path, explicitly mapping /control-panel/ to Overview even when an old query variable or cache leaves a stale nested route value.
- Preserve nested routes under a WordPress subdirectory installation by deriving the Control Panel base path from home_url().
- Add a dedicated /control-panel/agent-directory/{agent-id}/tickets/ route for the agent's complete retained ticket history.
- Keep the agent profile focused on operational metrics and currently assigned work; replace the inline history table with a link to the dedicated ticket-history page.

### Dedicated, filterable agent ticket history
- Render the complete retained HelpCenter and HCK ticket history on its own server-rendered page, separate from the agent profile.
- Add GET filters for product, status, priority, free-text ticket/customer search and created-date range.
- Keep all filters when moving between result pages and support normal bookmarkable URLs.
- Apply filters in the shared history query with prepared SQL, validated filter values and a filtered total count.
- Preserve manager team scoping and direct links to the native HelpCenter and HCK ticket workspaces.

### Support Operations tablet/mobile recovery
- Extend the off-canvas navigation and single-column content layout through 1024px, not only phone-sized viewports.
- Apply the mobile drawer rules to the actual anchor-based navigation items as well as the hamburger button, including the Control Panel link.
- Synchronize the JavaScript drawer breakpoint with the CSS breakpoint and preserve close, overlay, Escape and focus behaviour.
- Force the Support Operations content area to use the available viewport width so the desktop sidebar cannot leave the dashboard clipped beside it on phones or tablets.
- Remove legacy #hc-ai-tab-… fragments immediately in the page head, including old bookmarks whose fragment has additional suffix text.

### Validation
- Add regression coverage for explicit root-to-Overview normalization, the nested ticket-history route, separate profile/history page rendering, history filters and pagination, Support Operations tablet layout, device-width viewport and legacy-fragment cleanup.
- Advance the one-time Control Panel rewrite marker to control-panel-shell-3.
- Keep ordinary GET navigation and filters; no AJAX page navigation is introduced.
### Control Panel management Overview
- Add administrator and manager date filters for Today, This week, This month and a validated custom range of up to 366 days, using standard GET navigation.
- Add separate daily HelpCenter/HCK creation and recorded-resolution trends using created_at, closed_at, archived_at and resolved_at; do not infer resolution from generic last-activity/update timestamps.
- Add manager/team distribution with support-agent headcount, online presence and separate product workload counts, including safe unavailable values.
- Add a scoped staff workload snapshot linking to canonical agent profiles; manager views remain restricted to their own direct-report directory.
- Add responsive filters, trend charts and team/staff summary layouts with regression coverage for date validation, lifecycle timestamps, product separation and team scoping.

## 0.2.77 — Control Panel recovery, WordPress users and ticket history

### Control Panel navigation and presentation
- Refresh the Control Panel rewrite-map version on existing installations and add request-path recovery for nested Control Panel routes when a cached/stale rewrite query variable is missing.
- Keep Overview from silently rendering blank when its service class is unavailable; display a clear operational error instead.
- Normalize Control Panel and Support Operations typography, input/table text and Font Awesome font-family/weight declarations, including icon pseudo-elements, to protect the standalone workspaces from theme CSS overrides.

### WordPress users and agent ticket history
- Replace the Support Agent/Manager-only Users & Roles listing with a paginated WordPress user directory containing all registered roles, search by username/name/email, role filters, sort field/direction and standard user-profile links.
- Preserve support-role promotion/demotion safeguards: ordinary WordPress accounts do not receive support role mutations, administrators remain protected, and manager conversion still requires a valid team-transfer destination.
- Add a separate paginated “View all tickets” section to canonical agent profiles without changing “Currently assigned work”.
- Include HelpCenter and HCK tickets across active, resolved and closed statuses when current assignment, closure ownership, agent-authored messages or retained agent action logs establish the relationship. Each result opens the matching native ticket route.
- Enforce manager team scope in the history service and fail closed on query errors. Historical assignments that predate all retained assignment/message/action evidence cannot be reconstructed.

### Validation
- Add regression coverage for route recovery, WordPress-wide user listing/sorting, protected role transitions, profile ticket history, direct ticket links and the standalone typography/icon fixes.
- Keep navigation on ordinary GET routes and mutations on the existing nonce-protected POST actions.
 
## 0.2.76 — Queue governance, account history and responsive Control Panel

### Queue participation and agent safety
- Complete product-specific queue removal for HelpCenter and HCK. Managers can exclude an agent only after that product's unresolved assigned work is verified at zero; unavailable workload data fails closed.
- Serialize queue removal with assignment admission locks to prevent races with automatic assignment, claims, transfers, restoration and reopen flows.
- Keep excluded agents read-only for the selected product: preserve permitted record viewing and downloads while blocking replies, notes, claims, ticket edits, status/priority changes and new uploads/assignments.
- Preserve independent HelpCenter and HCK queue states, manager comments, actor name/email, timed expiry and per-agent audit history.

### Realtime Agent Directory and canonical profiles
- Refresh presence, assignment, workload and queue participation from the authenticated staff snapshot and existing Ably invalidations, with bounded fallback reconciliation.
- Keep individual agent profiles in the Control Panel Agent Directory; remove the duplicate Agent Details panel from Support Operations and link to the canonical profile.
- Restore operational profile measurements using the existing reporting calculations: availability-session time, response/resolution averages, follow-up counts, resolved throughput, overdue counts and product-specific waiting times.
- Preserve the assigned-work list for the selected, authorised agent and enforce manager team scope before returning profile metrics.

### Previous Support Accounts
- Add a separate read-only archive for deleted Support Agent and Support Manager accounts.
- Capture identity, former role/manager, last availability and heartbeat, product queue states, deleting actor name/email and deletion time before WordPress removes the user.
- Preserve pre-logout availability for plugin-initiated single, bulk and manager deletion paths; save the archive only after deletion is confirmed.
- Retry temporary archive write failures idempotently and emit a realtime directory invalidation when the history row is stored.
- Show administrators all history and restrict managers to former agents from their own team. Older deletions before the archive existed cannot be reconstructed.

### Control Panel responsiveness and validation
- Improve tablet and mobile shell, search/header, forms, settings, directory filters and history layouts while keeping wide tables inside their own scroll containers.
- Add regression coverage for queue exclusion, account deletion order, historical account visibility, manager scoping, responsive layouts and profile ownership.
- Validate PHP and JavaScript syntax/regressions, Cloudflare live-data/tombstone behavior, Worker configuration, runtime upload exclusion, ZIP integrity and documentation generation in CI.

## 0.2.75 — Control Panel, staff security and HCK data integrity

### Control Panel and support operations
- Add the server-rendered `/control-panel/` workspace with direct routes for Overview, Create Account, Agent Directory, Teams & Management, Announcements, Bug Reports, Users & Roles and Settings.
- Provide ordinary GET navigation and nonce-protected POST mutations rather than AJAX navigation or AJAX data actions. Remove the obsolete `#hc-ai-tab-knowledge` fragment from Support Agent URLs.
- Add agent and manager account workflows using the existing WordPress identities and support roles. Agent creation requires a manager assignment; login identifiers and secure account setup are generated automatically.
- Add the Agent Directory, individual profiles, manager relationships, team transfers, role transitions, manager safeguards, product queue participation and administrator-only account-security actions.
- Connect team performance, workload, announcement, bug-report and Overview pages to the existing staff, team, queue, communication and report records. Apply manager/team scoping before result limits and at write time.
- Connect all seven Settings pages with validated, transactional, read-after-write-verified updates. Preserve the existing separate HelpCenter and HCK settings stores and independent product capacity rules.

### Staff lifecycle and permissions
- Harden manager creation, assignment, promotion, demotion, deletion and external WordPress role transitions with row locks, checked transactions, audit records and safe direct-report reassignment.
- Prevent manager deletion and agent assignment races, prevent duplicate cleanup callbacks and avoid nested transaction cleanup.
- Apply exact audience and ownership checks to manager communications and bug-report actions; surface database failures instead of silently presenting incomplete lists.
- Preserve existing ticket ownership, conversation ownership, staff identities, queues and operational records.

### HCK guest access and credential security
- Make guest OTP claims single-use and transactionally coupled to ticket ownership, guest sessions and audit records.
- Revoke stale guest sessions and sibling OTP links when an account claims a ticket. Bind guest credentials to the current ticket ownership and customer email.
- Permanently invalidate stale tokens when a ticket is merged, becomes account-owned, disappears or changes email; revalidate cached chat links before reuse.
- Add bounded daily cleanup of expired guest sessions and OTP records, with indexed expiry fields and continuation scheduling. Preserve merged-ticket read-only history and customer records.

### Attachments and Cloudflare consistency
- Commit HCK attachment deletion and Cloudflare tombstone enqueue atomically, with rollback and retry-safe cleanup.
- Defer physical upload cleanup until the owning database transaction has rolled back, preserving previously staged uploads.
- Require durable Cloudflare outbox enqueue for attachment linking when live mirroring is enabled; failed enqueue aborts the parent ticket/reply transaction.
- Include HelpCenter-to-HCK conversion snapshots, copied messages, attachments, conversion notice and outbox events in the conversion transaction. Verify expected outbox records after ambiguous commits.
- Keep MySQL-only installations working without requiring Cloudflare mirror events.

### Validation
- Extend the plugin regression suite for Control Panel routes, account and manager lifecycle, permissions, communications, guest credential rotation/cleanup, attachment rollback, tombstones, outbox enqueue and conversion integrity.
- The exact release-candidate source passed the PHP syntax and regression suite, JavaScript syntax and regression suite, Cloudflare live-data/tombstone tests, Worker configuration, source-tree checks and plugin ZIP packaging in CI.

## 0.2.74 — Integrated Support Agent teams and queue participation

- Add mandatory manager assignment when creating a support agent; support-manager accounts continue to use the existing account-type flow without a manager assignment.
- Add persistent agent-to-manager relationships, administrator fallback management when no support manager exists, existing-agent backfill, manager profiles, agent-facing My Manager / My Team profile details, and safe team transfer when a manager is demoted or removed.
- Add role promotion/demotion controls and manager removal safeguards that transfer direct reports before deleting a manager account.
- Add durable HelpCenter and HCK Ticket queue-exclusion controls for agents and support managers, with optional expiry/reason and audit history. Excluded staff remain logged in and may continue existing work, but are omitted from new automatic assignments; timed exclusions automatically restore participation and redispatch waiting work, and HelpCenter self-claim is blocked while excluded.
- Show manager and product-specific queue participation in the Agent Directory and keep all manager controls inside the existing Support Agent area.
- Preserve existing HelpCenter and HCK Ticket workload/capacity separation, agent announcement and bug-report systems, and existing ticket/conversation ownership.

## 0.2.73 — Unified email library and single General Settings save

- Present HCK Ticket and HelpCenter messages in one continuous email-template accordion list; convert HelpCenter agent welcome and password-reset messages into matching entries with HCK-style preview and reset controls.
- Keep all existing template option keys, placeholders, nonces, HCK/HelpCenter delivery workflows and separate secure save handlers.
- Replace the two visible General Settings save buttons with one Save Settings action that submits both existing forms and reports each result.
- Improve General Settings card layout, responsive inner navigation, switch alignment and sidebar scrollbar styling.
- Strip only the known obsolete `#hc-ai-tab-*` URL fragment and skip dashboard snapshot polling on static General Settings and Email Templates routes.

## 0.2.72 — Server-rendered Support Operations and unified settings

- Render the requested Support Operations panel and nested Configuration, Performance, and History view in the initial HTML to remove the default-dashboard flash.
- Move the combined HCK Ticket and HelpCenter email-template studio into Support Operations at `/support-operations/email-templates/`; redirect the former HCK Admin email-template route to the new page.
- Rebuild General Settings as one topic-based workspace for experience, ticket setup, automation, files, and notifications. Existing HelpCenter and HCK forms keep their own secure save handlers and storage.
- Keep direct route navigation, responsive navigation, and the Knowledge Base/admin fixes from v0.2.71 intact.

## 0.2.71 — Unified admin pages and direct Support Operations routes

- Consolidate HCK Ticket and HelpCenter notification templates into the single HCK Admin **Email Templates** page while preserving existing WordPress option keys, template placeholders, nonce validation, and delivery workflows.
- Render the native HCK email notification controls and every HCK email template once in the combined template workspace; keep General Settings separate and remove the duplicate HelpCenter/HCK email workspace from Support Operations.
- Merge HelpCenter and HCK General Settings into one continuous, responsive page with clearly separated product groups and their existing save handlers.
- Replace Support Operations hash-fragment navigation with direct, bookmarkable section URLs, including Configuration, Performance, and Conversation History subsections; update legacy HelpCenter/HCK redirects to hash-free destinations.
- Add contextual Knowledge Base child navigation for Articles, Categories, FAQs, and Popular, visible only while the Knowledge Base section is active.
- Compact the Knowledge Base New Article action and restore a modern, scoped style for the article listing header, rows, and sorting controls.
- Remove the exposed AI indexing CSS comment and redundant uppercase Support Operations eyebrow labels that appeared above actual page headings.
- Add regression coverage for routes, authorization, combined template/settings forms, Knowledge Base navigation and article-list styling. No settings, ticket/customer records, agents, uploads, credentials, or AI vectors are intentionally migrated or deleted.

## 0.2.70 — Finish the PDF and pasted-brief UI audit

- Restrict the duplicate HelpCenter loader warning to the WordPress Plugins screen so it no longer repeats across HelpCenter and HCK admin workspaces.
- Add real Font Awesome icons to all four SEO Audit statistic cards.
- Remove the sticky overlap from the main HelpCenter settings navigation and keep its section links below the page heading; align search icons inside their input gutters.
- Hide the redundant Support Settings jump links inside Support Operations and compact the actual settings cards, field grids, attachment master toggle, notification toggles and save dock.
- Repair the HelpCenter Email Templates disclosure header with an icon, left-aligned title/description, chevron and a compact three-column nested template accordion that wraps cleanly on mobile. Keep the parent disclosure expanded by default.
- Compact AI model cards and constrain article/source filters, re-index schedule, embedding cost, feedback calibration, RAG review and Golden Dataset controls with responsive layouts.
- Preserve existing agent-directory-only HelpCenter capacity editing, responsive action menus, admin-controlled notification sound, chatbot launcher, customer password/OTP switching, editable OTP email, HCK admin read-only/merge/C360 styling, My Tickets empty state and cumulative animated rating behavior.
- Add a dedicated regression audit for the completed PDF and pasted brief. No database schema, ticket/customer records, agent accounts, credentials, attachments or AI vectors are modified.

## 0.2.69 — PDF-directed functional repairs

- Wire AI conversation-history search, sorting and page-size controls to the rendered conversation cards, including ID, username, message count and created/updated date ordering.
- Correct universal HelpCenter table-sort key mapping so header clicks request server-supported sort fields rather than invalid URL parameters.
- Make the administrator-selected notification sound authoritative in the agent workspace; remove per-agent sound selectors and event-sound overrides while retaining agent mute, local volume and sound preview.
- Add missing icons and responsive card treatment to Workload & Assignment and KB Health, including a clear no-findings state and an icon-led scan action.
- Remove the redundant HelpCenter Support Settings jump navigator; constrain setting toggles and cards to a responsive two-column / single-column layout.
- Correct HelpCenter search-icon placement, agent-directory search/filter wrapping, HelpCenter email-template accordion alignment, and HCK customer empty-state/recent-ticket borders and spacing.
- Apply responsive profile and KPI card refinements while preserving existing agent capacity ownership and ticket workflows.
- Add focused regression coverage for these behaviors. No customer, ticket, knowledge-base, credential or vector records are changed.

## 0.2.68 — Complete Support and HCK UI audit

- Complete the Support Agents responsive layout: replace the horizontal section strip with a responsive icon-led grid, reflow directory controls and table rows, and style the action menu after its script moves it to the document body.
- Keep per-agent HelpCenter capacity editing in Agent Directory only; preserve the product-level default and separate HCK capacity configuration.
- Add a compatibility fallback for the unassigned-work KPI so both the current actionable-work key and the legacy unassigned key display the inbox icon.
- Correct the HelpCenter operational email-template summary cascade so Font Awesome icons, descriptions and chevrons render together without a competing plus glyph; retain the open-by-default Email Templates disclosure.
- Add Font Awesome icons and a responsive grid to HelpCenter Support Settings navigation, enforce the attachment master-toggle/helper-text alignment, and prevent the Appearance settings navigation from overlaying its introduction.
- Compact AI model cards and selectors; constrain model-picker menus, schedule/cost controls, article and extended-source filters, golden-dataset textarea and KB Health action button at desktop, tablet and phone breakpoints.
- Apply the responsive article/category/FAQ search toolbar layout to the actual templates.
- Override the more-specific HCK dashboard/My Tickets one-line ticket-subject rule so long and no-space subjects wrap; improve responsive ticket-row spacing and active rating-star visibility.
- Prevent a still-pending reopen request from appearing alongside the generic closed-ticket card after the reopen window expires.
- Truncate long merge-ticket option labels safely while preserving the full subject in the option title.
- Preserve the existing OTP template in the active HCK email-template route and its essential-account-email delivery handling.
- Add a comprehensive v0.2.68 UI regression test. No database schema, customer/ticket records, credentials, uploads or AI vectors are changed.

## 0.2.67 — Responsive Support Operations and HCK customer experience fixes

- Restore the inbox icon and highlighted KPI treatment for unassigned actionable work in Support Operations.
- Improve the Support Agents workspace navigation, search/filter/action layout, responsive directory table and floating row action menu; make agent profile avatars round.
- Centralize per-agent HelpCenter capacity editing in the Agent Directory. Remove duplicate per-agent editors and the obsolete Performance-panel save handler while preserving global defaults and separate HCK limits.
- Compact saved quick replies into preview rows with Edit/Delete actions revealed on hover or focus and available on touch devices.
- Open the HelpCenter Email Templates studio by default and add icon-led, responsive summaries to the operational email-template disclosures.
- Improve responsive layout for AI model selectors, long model IDs, schedule/cost fields, article/source filters, dataset textarea, support attachment controls, settings navigation and HelpCenter admin search fields.
- Add working accessible ascending/descending sorting to all Search Analytics tables.
- Constrain the floating HelpCenter assistant launcher on small screens.
- Add an editable HCK Customer Sign-in Code (OTP) email template and route customer portal OTP mail through the existing template pipeline. Treat the OTP as an essential account email even when optional notifications are disabled.
- Fix customer login method visibility and mobile layout, while retaining WordPress nonce helpers and removing duplicate nonce field IDs.
- Consolidate closed/reopen ticket states, prevent long customer ticket subjects from overflowing, make rating stars cumulative and keyboard-accessible, and polish HCK admin empty states, merge-ticket selectors and customer notes.
- Add v0.2.67 regression coverage for the above UI, login, email, sorting, capacity and ticket-state behavior. No database schema, ticket/customer records, credentials, uploads or AI vectors are modified.

## 0.2.66 — Isolate admin workspaces and remove duplicate AI panels

- Render every inactive top-level Support Operations workspace with the native `hidden` attribute from the first response; the selected workspace is the only one displayed.
- Strengthen Configuration tab switching so hidden R2, Cloudflare, AI, Ably and Push panels are also enforced with an important inline display state and accessible `aria-hidden` values.
- Remove the second, byte-for-byte duplicate AI analytics/conversation-history output block, its duplicate IDs/styles, and the unmatched second closing form tag. Keep the original analytics/history block and all underlying queries, handlers and data intact.
- Add regression coverage for initial hidden states, configuration-panel isolation, single AI analytics/history instances and balanced form/style/script markup.

## 0.2.65 — Restore Support Operations tab visibility

- Fix the top-level workspace visibility rule so only the active Support Operations panel can be displayed; inactive panels remain hidden even before the navigation script applies its state.
- Respect the native `hidden` state for detached AI workspace sub-panels rather than forcing hidden panels to display.
- Keep the tab navigation handlers, configuration selection, realtime/notification modules, database records and public HelpCenter frontend styles unchanged.
- Add regression coverage for top-level and nested workspace visibility.

## 0.2.64 — Restore previous frontend CSS and repair blank configuration panels

- Revert the v0.2.63 HelpCenter frontend stylesheet expansion. The frontend wrapper is restored to its previous `frontend.css`, `frontend-cards.css` and `frontend-article.css` set; `frontend-refresh.css` and `frontend-final.css` are no longer added by that change.
- Revert the Support Operations responsive CSS source edit to its exact pre-v0.2.63 form. No other admin-wide stylesheet is changed.
- Repair malformed markup in the AI provider configuration include: close its preview CSS blocks before the following platform sections and remove an orphaned analytics script tail that had an unmatched closing tag. This allows the later Ably and Push panel markup to be parsed as HTML instead of being swallowed by an open style block.
- Keep the two literal escaped newline markup fixes from v0.2.63. Add regression checks for the CSS rollback, balanced AI include tags, Ably/Push panel markup and their existing client/server hooks.
- No credentials, settings, tickets, conversation history, push subscriptions, database rows or AI vectors are changed by this repair.

## 0.2.63 — Repair configuration markup and complete the HelpCenter responsive CSS stack

- Remove two literal escaped newline prefixes that were printed as text before AI configuration style blocks.
- Repair the Support Operations mobile breakpoint where a literal backslash-n joined two CSS media rules and could prevent responsive rules from parsing correctly.
- Load the existing `frontend-refresh.css` and `frontend-final.css` layers after the legacy HelpCenter base, cards and article styles, matching the documented cascade order.
- Cache-bust each frontend stylesheet independently so a changed layer is not hidden behind the base stylesheet's timestamp.
- Add regression coverage for the escaped markup, responsive CSS boundary, stylesheet order and existing Ably/Web Push configuration hooks. No tickets, settings, credentials, push subscriptions or AI vectors are changed.

## 0.2.62 — Stabilize realtime and browser-push script loading with Cloudflare

- Add `data-cfasync="false"` before `src` on the Human Support Ably SDK, realtime client and live-support client script tags so Cloudflare Rocket Loader cannot defer those dependent scripts independently.
- Apply the same exclusion to the site-wide Web Push configuration bootstrap and its dependent client script.
- Add a regression test for the script execution order and Rocket Loader exclusions; retain the previous handoff-policy and Index Manager protections.
- This is a script-loading compatibility fix only. It does not change Ably credentials, channel permissions, VAPID keys, push subscriptions, ticket data or stored conversations.

## 0.2.61 — Fix Human Support handoff-policy fallback

- Read `hc_ai_support_handoff_policy` once into a local variable with the `timeout` default, then validate the local value. This removes the second unguarded settings-array access that caused an `Undefined array key` PHP warning when the setting had never been saved.
- Preserve both configured behaviors (`timeout` and `wait_assignment`) and keep `timeout` as the fallback for missing or invalid values.
- No database migration, ticket movement, indexing change, or vector cleanup is performed by this fix.

## 0.2.60 — Repair AI Index Manager table installation on MariaDB

- Rewrite all three Index Manager `dbDelta()` table definitions with one column or index per line, matching WordPress schema-parser requirements.
- Replace the reserved SQL column name `cursor` with `last_cursor` for new reads and writes; copy existing cursor values forward without dropping the legacy column or job rows.
- Verify base columns and required indexes for sources, jobs and job-items tables before marking schema version 1.3.3 complete.
- Use MariaDB-compatible nullable text columns and keep schema repairs additive. Existing article registry rows, job history and Pinecone vectors are preserved; no full re-index or destructive table rebuild is initiated.
- Keep the public Job History AJAX field named `cursor` for frontend compatibility.

## 0.2.59 — Runtime recovery for missing Index Manager columns

- If the article registry row query reports a missing registry column, inspect and repair the current site's source-registry table immediately, then retry the read once.
- If the additive repair cannot be verified, stop with HTTP 503 and a clear migration diagnostic instead of returning the original SQL error.
- Preserve existing registry rows and vectors; no table rebuild, truncation or re-index is performed.

## 0.2.58 — AI Index Manager schema recovery and Technical Docs navigation

- Repair the AI Index Manager registry schema synchronously when the manager registers, before any administrator AJAX list/index/unindex request can run. The schema check no longer waits for a later init callback.
- Advance the Index Manager schema to 1.3.2 and verify required source and job columns after the additive repair. If the schema still cannot be verified, return a clear HTTP 503 and stop the action before it can query or mutate registry records.
- Keep the recovery non-destructive: no source registry rows, job history or Pinecone vectors are dropped or truncated, and the repair does not trigger a full re-index.
- Add a separate external **Technical Docs** link to both HelpCenter and HCK administration sidebars, opening the standalone documentation portal in a new tab.

## 0.2.57 — Searchable documentation hub and contextual help

- Add a responsive HelpCenter administration documentation hub with grouped starter guides for platform architecture, setup, knowledge sources, AI/RAG and indexing, bot customization, support operations, agents, queues, realtime, notifications, HCK tickets, SLAs, Cloudflare infrastructure, attachments, security and troubleshooting.
- Add a live PHP technical inventory that discovers loaded HelpCenter/HCK classes, methods and plugin-prefixed functions, showing visibility, source file and line references. The inventory is explicitly presented as a source index rather than a replacement for reviewed behavioural documentation.
- Add stable documentation topic IDs and a reusable contextual information-link helper so administrator and supervisor screens can link directly to relevant guidance.
- Restrict the documentation route to administrators and authorized supervisors, add it to the HelpCenter admin navigation, and register the rewrite route with a one-time rewrite refresh for existing installations.
- Add regression coverage for the documentation route, topic registry, contextual help integration, responsive page and live API inventory.

## 0.2.56 — Self-repairing AI index registry schema

- Fix the article-registry SQL failure caused by an older or partially upgraded source table missing `vector_health_status`. The Index Manager now checks the actual database schema instead of trusting its version option alone.
- Repair missing vector-health, count, audit, quality and Pinecone job-snapshot columns additively. Every column is verified after migration, concurrent first-request upgrades are tolerated, and the schema version is not advanced when repair cannot be confirmed.
- Keep existing article/source registry rows, job history and Pinecone vectors intact; no full re-index or vector deletion is triggered by this schema repair.
- Add regression coverage for missing-column recovery, version-option drift and migration failure safety.

## 0.2.55 — Knowledge registry visibility and indexing conflict recovery

- Stop the article registry from showing a misleading empty state when its count query finds published articles but the row query fails or returns an inconsistent result. Database errors now return an explicit administrator-facing response; pagination is clamped after filter changes and the count/row mismatch is retried once.
- Parse WordPress AJAX JSON error bodies even for non-2xx responses, preserving the server’s actual conflict explanation instead of reducing HTTP 409 to a generic status.
- When selected or single-article indexing is blocked by an active full-index, targeted retry, audit or batch lock, display the real reason and refresh Job History so the owning job can be resumed or safely stopped.
- On registry request failure, clear stale counts/pagination and show a registry-unavailable state rather than implying that no articles match.
- Add regression coverage for count/row consistency guards, clear HTTP 409 messages, and the Job History recovery path. No existing Pinecone vectors, articles or tickets are deleted by this repair.

## 0.2.54 — Support Operations tab and panel recovery

- Repair Support Operations navigation across every workspace tab: locate displaced panels by their stable IDs and reattach them to the command-center main area without rebuilding or discarding their content.
- Make selected-panel visibility explicit with synchronized `hidden`, `aria-hidden`, active navigation state and a protected display rule, so stale admin/theme CSS cannot leave tabs blank or show the wrong panel.
- Preserve the currently open workspace and surface the existing missing-panel diagnostic only when the requested panel truly cannot be found.
- Add a DOM-level regression that exercises every registered tab, a detached Knowledge indexing panel, and the fail-safe path for a genuinely absent panel.

## 0.2.53 — Live source and Pinecone namespace integrity

- Extend the read-only vector audit beyond comparing Pinecone documents with saved registry metadata: re-read the current public HelpCenter article, FAQ or enabled WordPress source and compare its live content fingerprint with the indexed fingerprint.
- Report changed content separately from missing vectors, metadata mismatches, hidden/unpublished sources and source-read failures. These outcomes remain diagnostic only; the audit does not upsert or delete vectors.
- Capture the Pinecone index dimension, total vector count, selected namespace vector count and snapshot timestamp for each audit. Refuse an audit when the configured embedding dimension disagrees with the index.
- Upgrade the Index Manager job schema non-destructively and surface the new live-source and namespace findings in the AI Index Manager.
- Add regression coverage for live fingerprint reconciliation, hidden-source reporting, namespace snapshots and preservation of the read-only audit boundary.

## 0.2.52 — Vector cleanup and deleted-source reconciliation

- On native article, FAQ and WordPress upserts that time out or report partial acceptance, delete only newly introduced candidate vector IDs. IDs reused from the last complete version are protected.
- If exact cleanup of uncertain replacement vectors cannot be confirmed, persist an `unindex_pending` source state with all possible vector IDs. That keeps the source out of customer retrieval and gives administrators a repairable record instead of silently losing track of vectors.
- Automatic article change/deletion sync now reads the durable source registry when the legacy manifest is absent or incomplete, marks unavailable sources pending before Pinecone deletion, and clears the registry only after deletion is accepted.
- Remove the undefined legacy variable in the automatic delete synchronizer and add regression coverage for deletion, partial upsert recovery and preservation of last-good vectors.

## 0.2.51 — Indexing reliability and beginner-friendly AI setup

- Fix WordPress post-type source listing: the API now serializes available post types as a JSON array, and the browser also safely accepts older object-shaped responses instead of calling `.forEach()` on an object.
- Keep full HelpCenter article indexing moving through sequential, short AJAX batches while the Index Content screen is open. A returned batch-lock conflict is treated as a busy state, not a permanent indexing failure.
- Return live full-index job ID, status, cursor, total and remaining counts to the screen; automatically resume a running full-index job when an administrator reopens the page.
- Preserve pause, resume, cancel, cursor and existing-vector safety; the normal WordPress scheduled event remains a fallback when the administrator leaves the screen.
- Add one-click indexing for all FAQ or public WordPress sources matching the selected search/status filters, collecting all paginated IDs before processing so changing statuses cannot skip later pages.
- Rename the AI workspace sections with task-focused labels and add a beginner workflow guide plus numbered indexing steps. Clarify that the full HelpCenter article index does not include FAQs, WordPress content or manual/approved URL knowledge.

## 0.2.50 — Approved HTTPS knowledge sources

- Add administrator-controlled ingestion for explicitly submitted public HTTPS URLs, with safe WordPress HTTP fetching, redirect refusal, private/local destination protection, a 1.5 MB response limit, HTML/plain-text content-type allowlisting, and readable-text extraction.
- Store approved URL sources beside existing manual knowledge with a durable training ID, exact URL, SHA-256 content fingerprint, chunk count and indexed/pending state.
- Keep approved URL vectors in the existing Pinecone namespace and manual-knowledge content family; require a matching indexed source record and fingerprint before RAG can use a vector or expose its citation URL.
- Re-index the same URL upsert-first. Previous vectors are removed only after every replacement chunk is accepted; uncertain partial cleanup remains visible as unindex-pending.
- Add approved URL controls and escaped source links to AI Operations. PDF URLs are explicitly rejected in this release because no PDF text parser is bundled; pasted, approved extracted text remains supported through Manual Knowledge.

## 0.2.49 — Read-only job history timestamps

- Prevent Job History refreshes from rewriting the last real processing timestamp of targeted retry jobs. Legacy retry inactivity checks now measure time since the last retry request, not time since the dashboard was viewed.
- Keep full-index progress synchronisation unchanged; only full-index jobs refresh `updated_at` from legacy progress options.
- Add a regression proving the targeted retry timestamp is preserved during job-history reads and the old safe-stop eligibility can mature without any Pinecone mutation.

## 0.2.48 — Atomic job starts and retry recovery

- Serialize creation of full re-index, targeted retry and Pinecone audit jobs with one atomic job-start lock; a second request cannot supersede a live job by racing the active-job option.
- Recheck active-job ownership, orphaned running job rows, audit state and retry-request leases inside the serialized job-creation operation.
- Guard native indexing/unindexing and full-index controls against orphaned targeted jobs and in-flight retry requests even if the active-job pointer is missing.
- Add a visible “Resume retry from saved cursor” action to Job History. Resumption uses the job’s saved filter/category and database cursor, so closing the browser no longer strands an active targeted retry.
- Create full-index job records before changing legacy running state, and serialize audit creation through the same job-start lock.

## 0.2.47 — Full-index control safety and retry lock renewal

- Guard full-index Pause, Resume, Continue and Cancel controls against active targeted-reindex jobs and live Pinecone audits. Resume also refuses to start while a current full-index batch still owns the cursor.
- Renew the targeted-retry request lease after each processed article using compare-and-swap. A request that loses ownership stops before updating the durable retry cursor.
- Preserve the existing retry job scope/cursor persistence and full-index lease renewal from v0.2.46.

## 0.2.46 — Index job concurrency and ownership

- Add an atomic, expiring request lock for targeted retry batches so parallel tabs or administrators cannot advance different retry jobs at the same time.
- Restrict retry resume to active `targeted_reindex` jobs and verify that the job being resumed owns, or can safely claim, the shared active-job pointer.
- Reuse the central index-operation guard before creating a retry job, including the legacy full-index state, read-only Pinecone audit and live full-index batch lock.
- Extend the full-index batch lease and renew it with compare-and-swap after each accepted article before advancing the cursor. If ownership is lost, the cursor is left unchanged so deterministic IDs make the article safe to retry.

## 0.2.45 — Index operation reliability and recovery

- Re-index HelpCenter articles with an upsert-first sequence: old/legacy vectors are removed only after every replacement chunk is accepted, and reused deterministic IDs are never deleted.
- Preserve the last successful article/FAQ/WordPress source fingerprint and vector IDs on failed or rate-limited re-indexes. Customer RAG rejects partial new writes and only keeps serving prior vectors when their fingerprint still matches the current live content.
- Gate native article retrieval against durable source status, fingerprint and chunker metadata; failed first-time partial upserts and unindexed sources cannot enter customer answers.
- Repair single and bulk article Unindex for the scalable registry, including records absent from the legacy 2,000-entry compatibility manifest. Successful unindex clears the durable source state.
- Separate failed and retry-wait filters, close zero-row retry jobs instead of leaving them active, and add a manual Run next batch action when WP-Cron is delayed.
- Prevent duplicate UI requests with single-flight guards and restore bulk buttons after errors. Restrict FAQ/WordPress Unindex to records with exact stored vector IDs.
- Validate FAQ and opted-in WordPress citations in chat responses and saved conversation history against current public same-site records. Include all managed source families in integrity and embedding-volume estimates.

## 0.2.44 — FAQ and managed WordPress knowledge sources

- Add FAQ indexing with lifecycle visibility checks, safe same-site citations and exact source-specific Pinecone vector IDs.
- Add opt-in indexing for public, publicly queryable WordPress post types. Drafts, private/password-protected posts, attachments, revisions and unselected post types remain excluded.
- Add separate paginated FAQ/WordPress source management with search, status filters, batch indexing/re-indexing, safe unindexing and saved post-type opt-ins.
- Extend RAG retrieval to re-load approved FAQ/WordPress records, compare their current content fingerprints and chunker version, and rebuild citation titles/URLs from live WordPress records before reranking.
- Extend the read-only Pinecone document audit to all three managed source families (HelpCenter articles, FAQs and WordPress sources).
- Keep the semantic Q&A cache article-only until its cache schema can validate FAQ and WordPress source fingerprints; mixed-source answers bypass that cache.
- Preserve the existing native article indexing, Pinecone namespace, embedding configuration, manual knowledge and customer retrieval safeguards.

## 0.2.43 — Live Pinecone vector integrity audit

- Add a read-only background audit that fetches actual Pinecone Documents API records for batches of indexed HelpCenter articles and compares document IDs and metadata with the durable source registry.
- Report verified, missing, unexpected, metadata-mismatched, recently written and legacy/unverifiable sources separately. Recent writes receive an eventual-consistency grace period to avoid false missing-vector reports.
- Persist per-source audit counts and the last audit result, with job history, progress and discrepancy samples in AI Index Manager.
- Preserve the existing Pinecone upsert/delete format, namespace, embeddings and customer retrieval path. The audit never mutates Pinecone documents.

## 0.2.42 — Index automation and operational analytics

- Add optional daily, weekly or monthly WP-Cron full re-index scheduling with safe checks that skip runs while another index job is active or needs resuming.
- Add index-job elapsed time, articles-per-minute throughput and estimated remaining time to job history.
- Add a source-volume and approximate embedding-cost estimator using an administrator-entered USD price per million tokens. Estimates are approximate and do not assume provider pricing.
- Add targeted retry for rate-limited records and category-specific re-indexing.
- Preserve existing manual indexing, pagination, production chunk previews, Pinecone vectors and customer retrieval behavior.

## 0.2.41 — Scalable AI Index Manager

- Replace the fixed 5,000-row article picker with server-side pagination, search, index-status filtering and category filtering across the complete published HelpCenter article set.
- Add durable source, job and per-job item tables for index status, chunk counts, content fingerprints, vector ID metadata, timestamps, progress cursors and errors. Backfill the existing compatibility manifest without deleting current Pinecone vectors.
- Add full-index pause, resume and cancel controls. Pausing and cancelling are checked between article operations; cancelling retains already indexed vectors and source content.
- Add targeted re-index actions for failed and outdated sources, plus individual article re-indexing through the existing production indexer.
- Add production-chunk preview and a local source-integrity report for current, outdated, unindexed, failed, stale-chunk and orphaned registry records.
- Preserve the existing Pinecone namespace, embedding configuration, chunking implementation, customer retrieval, reranking, CRAG, semantic cache, citations, retrieval lab and Golden Dataset benchmark.
- Add regression coverage for the Index Manager and align existing release-version assertions with the new plugin version.

## 0.2.40 — Explain RAG retrieval failures by stage

- Extend the administrator-only Golden Dataset benchmark to retain per-pass article-ID evidence for dense vector candidates, MySQL keyword candidates, live-content fingerprint validation, embedding compatibility, compatible candidates and reranker output.
- Capture stale-content fingerprints, missing legacy fingerprints and article-specific embedding model/dimension mismatches when the corresponding dense vector was actually returned.
- Capture the full compatible reranker candidate list only during Golden Dataset runs, then reapply the saved top-K passage limit before calculating real hit-rate and ranking metrics. Normal customer retrieval keeps its existing top-K request and does not retain article-ID sidecars.
- Classify expected-target misses as confidence-gate filtering, context top-K displacement, stale indexed content, missing legacy metadata, embedding mismatch, candidate-compatibility rejection, reranker failure, dense/keyword retrieval gaps, embedding/provider unavailability or a dual-source candidate-recall gap.
- Show aggregate cause counts, evidence and recommended review steps in the AI Knowledge Base dashboard, plus per-case root-cause explanations.
- Explicitly distinguish a candidate-recall gap from a missing/incomplete article claim: the expected article is validated as published before the run, but this benchmark cannot prove whether absent source candidates mean a missing vector or insufficient article wording.
- Keep the live confidence threshold unchanged; the benchmark remains administrator-only and diagnostic.

## 0.2.39 — Evidence-based RAG confidence threshold sweep

- Extend the administrator-only Golden Dataset benchmark with an optional benchmark-only capture of unfiltered reranked candidates before the live confidence gate filters them. Ordinary customer retrieval does not retain or expose this candidate sidecar.
- Record the observed top candidate score and the expected article's best candidate score for each verified test case, counting article ranks uniquely rather than counting multiple chunks from one article as separate articles.
- Add a 0.10–0.90 threshold sweep with accepted-query coverage, expected-article eligibility, precision, recall, false accepts and F1 at each candidate setting.
- Include the exact current production threshold even when it falls between the standard sweep increments.
- Show an exploratory best-F1 candidate only when at least 20 verified cases are present and at least one threshold has a non-zero F1. The candidate is advisory and is never applied automatically.
- Explicitly document that the score sweep re-scores candidates observed in the benchmark run; it does not re-run retrieval or simulate a different CRAG retry trigger for every candidate threshold.

## 0.2.38 — Verified RAG topic and article diagnostics

- Capture the expected article's first-pass rank before CRAG rewrites replace the initial retrieval list, so retry recovery is measured only when the target was genuinely absent initially and appears after rewriting.
- Add optional, administrator-supplied topic labels to Golden Dataset cases and group benchmark quality by topic without changing existing case formats.
- Add expected-article gap summaries with case volume, hit/miss counts, hit rate, top-1 rate and CRAG recovery/persistent-miss counts, ordered to surface the weakest documented areas first.
- Expand per-case diagnostics to show initial rank, final rank and whether CRAG recovered the expected article or the target remained missing.
- Keep the live confidence threshold unchanged; the new report is diagnostic evidence, not an automatic production calibration.

## 0.2.37 — Verified real-query RAG review queue

- Add an administrator-only review queue for low-confidence and negatively rated retrieval records.
- Redact emails, phone numbers, URLs, order/ticket/account references, addresses, payment-card-like numbers, names explicitly introduced as such, and common credential/token patterns before question text reaches the browser.
- Let administrators edit the redacted question, search only currently published HelpCenter articles, and explicitly approve the correct target or dismiss an unsuitable signal.
- Persist curated questions and expected article IDs in separate review fields; never overwrite raw query logs, original feedback or weekly-improvement state.
- Export only approved cases whose expected articles are still published, with a 25-case cap for the existing Golden Dataset runner.
- Add non-destructive RAG log schema migration and regression coverage for redaction, review validation, article target search and export privacy.

## 0.2.36 — Privacy-safe live RAG feedback signals

- Add an administrator-only live report that groups retrieval scores against voluntary helpful/unhelpful feedback for 7, 30 or 90 days.
- Return aggregate counts and score means only; do not expose customer questions, session hashes, feedback tokens or matched article IDs.
- Suppress score-band details below five retrievals and suppress sentiment splits below five ratings.
- Add a non-destructive `created_at` index to the existing RAG log table so date-filtered reports remain efficient as logs grow.
- Clearly distinguish voluntary feedback trends from verified relevance; keep Golden Dataset evaluation as the ground-truth benchmark.

## 0.2.35 — Golden Dataset evaluation and score calibration

- Reject malformed, stale, unpublished, cross-site or mismatched expected article targets before the benchmark makes any provider calls.
- Add top-1, top-3 and configured top-K hit rates, MRR and nDCG to the Golden Dataset benchmark.
- Report threshold precision/recall, raw score separation between correct and incorrect cases, and CRAG second-pass recovery statistics.
- Keep all validated cases in the denominator, including retrieval failures; never silently skip malformed test cases.
- Clarify in the Operations UI that reranker scores are ranking signals, not calibrated probabilities.

## 0.2.34 — Accurate hybrid retrieval diagnostics

- Make the administrator retrieval test use the same configured reranker threshold, candidate limits and context-passage count as live RAG.
- Report per-pass semantic and keyword candidate counts, fused and compatible passages, reranked results, dense-search failures and embedding-metadata mismatches.
- Include administrator-entered manual knowledge in retrieval diagnostics even though these safe, ID-validated passages have no public article URL.
- Preserve diagnostics across the initial retrieval and corrective CRAG rewrites; respect the configured context-passage count after the rewrite merge.

## 0.2.33 — Safer Internet fallback and language controls

- Add administrator-selectable Brave Search language preferences for English, Hindi, Kannada, Tamil, Telugu, Bengali, Marathi and Gujarati.
- Expand privacy gating so personal order, package, parcel, shipment, delivery, tracking, ticket, case, invoice, payment and subscription lookups stay on the private HelpCenter path.
- Validate the chosen search language against a strict supported-code allowlist on save and again at runtime.
- Extend regression coverage for language persistence and privacy suppression of package/order lookups.

## 0.2.33 — Safer Internet fallback and language controls

- Add administrator-selectable Brave Search language preferences for English, Hindi, Kannada, Tamil, Telugu, Bengali, Marathi and Gujarati.
- Expand privacy gating so personal order, package, parcel, shipment, delivery, tracking, ticket, case, invoice, payment and subscription lookups stay on the private HelpCenter path.
- Validate the chosen search language against a strict supported-code allowlist on save and again at runtime.
- Extend regression coverage for language persistence and privacy suppression of package/order lookup queries.

## 0.2.32 — Internet-assisted search settings hardening

- Store trusted-domain allowlists with real newline separators so multiple hostnames survive validation and round-trip through settings.
- Enforce Brave LLM Context's 75-word query maximum as well as the existing 550-character bound to prevent invalid external requests.
- Extend regression checks for multi-domain persistence and the provider's query-length contract.

## 0.2.31 — Adaptive RAG controls and optional Internet-assisted answers

- Add scoped, mobile-friendly AI Platform controls for adaptive retrieval, multi-part query handling, keyword retrieval, answer verification, corrective-search count and local-evidence requirements.
- Add an optional Brave Search LLM Context integration. It is disabled by default and only runs after local HelpCenter retrieval is insufficient.
- Keep Internet search credentials server-side, retain saved credentials when a blank password field is submitted, and sanitize all region, source-count, context-budget and domain-filter settings.
- Protect privacy by excluding likely personal identifiers and account-specific or company-policy questions from external search. External snippets are treated as untrusted data, clearly labelled and cited separately from HelpCenter sources.
- Keep external-search failures non-fatal: the normal grounded HelpCenter fallback and human-handoff path remain available.
- Add regression coverage for settings allowlisting, default-off behaviour, secret preservation, external citation filtering, privacy suppression and failure fallback.
- Replace wildcard article-table scans with a managed composite MySQL FULLTEXT index for lexical candidates. Add background build/refresh/status controls; keyword retrieval remains idle until the index is ready, and Pinecone semantic retrieval continues unchanged.

## 0.2.30 — RAG corrective retrieval and assistant typing indicator

- Increase the visitor RAG time budget and bound each fast embedding, Pinecone candidate search and reranking stage so the first pass no longer consumes the time reserved for corrective retrieval.
- When the initial rerank is weak or the first search/rerank fails, attempt query rewriting and a second retrieval pass before returning the no-confirmed-answer response.
- Accept one valid rewrite when the rewrite model returns incomplete output, and generate bounded deterministic query variants when the model returns malformed output or a provider error.
- Preserve the strict 0.35 relevance gate and source-grounded answer policy. The bot still offers human help when the corrective passes cannot find a verified answer; it does not turn weak matches into unsupported answers.
- Allow legacy article chunks during index migration only when the source is still live and the stored content fingerprint matches the current published article. Hidden, deleted, stale or unverified article chunks remain excluded.
- Fix the empty Bot thinking bubble lifecycle: attach its typing state before transcript grouping, render the animated dots in the live customer widget, announce the state accessibly, and respect reduced-motion preferences. The existing answer text reveal animation remains enabled.
- Add regression coverage for the visitor retry budget, rewrite fallback, initial retrieval failures, legacy chunk verification, strict grounding and typing animation rendering.

## 0.2.29 — Bot theme presets, role-aware message contrast and preview/frontend parity

- Add 12 ready-made colour themes (Ocean, Indigo, Forest, Sunset, Rose, Midnight, Slate, Lavender, Emerald, Coral, Sand and Monochrome). Selecting a preset populates the individual saved settings; every field remains editable and is persisted by the existing AI settings save action.
- Correct customer sender names and timestamps to inherit the actual customer-bubble foreground instead of a low-contrast neutral metadata colour. Agent and Bot metadata likewise inherit their own bubble text colours.
- Remove the old human-customer colour override from the final styling contract so the one visible customer palette controls AI and human-support messages consistently.
- Rebuild the customer widget header into a two-row structure and center action controls in a responsive grid. Fix the clipped Alerts/toolbar controls on narrow screens.
- Enforce circular icon holders for launcher, header avatar, welcome mark and message avatars; remove rectangular icon backing plates.
- Expand the customizer preview to Welcome, AI chat and Human support modes, including quick prompts, toolbar, typing state, handoff divider, input, links, status and footer. Wire every visible colour field to the preview and live widget CSS variables.
- Add regression coverage for preset completeness, palette allowlisting, role-specific metadata contrast, responsive toolbar layout, circular icon geometry and preview script parsing.

## 0.2.28 — Mobile-first Bot Customization and unified customer chat identity

- Rebuild the Bot Customization editor into clear sections for identity/launcher, welcome content, brand/surfaces, Bot/customer/agent bubbles, composer/prompts and status details. Add a responsive AI/Human live preview and accessible Font Awesome icon choices.
- Remove duplicate launcher, accent, send, avatar, human-customer, footer/meta and handoff colour controls from the visible editor. Keep legacy stored option keys and map them to the new canonical fields so saved values are preserved.
- Share one selected Bot icon across the launcher, header, welcome screen, Bot messages and AI-return control; use the same custom logo for launcher/header with icon fallback.
- Share customer bubble colours between AI chat and human-support transcripts. Make launcher/send actions follow one brand colour; move retention and follow-up behaviour into a collapsed Advanced section.
- Explicitly clear inherited highlight backgrounds, borders, shadows and underlines from sender labels and timestamps without changing enclosing message bubble colours.
- Add regression coverage for the mobile customizer, palette aliases, unified icon wiring, preview JavaScript and transparent sender/timestamp styling.

## 0.2.27 — Bot sender identity and saved bubble palette

- Render Bot and human-agent sender names inside the first bubble of each grouped message sequence instead of above the bubble. Keep the Bot's configured name/icon and the actual sender name/icon for human-agent replies.
- Make only Bot/agent sender labels non-selectable and remove those labels from copied selections; the message body, links and customer sender labels remain copyable.
- Apply the saved Bot Customization background, text and border settings as the final authority for AI replies, human-agent replies, AI-chat customer messages and human-support customer messages, including AI replies inside human-support mode.
- Extend transcript-layout and Bot Customization regression tests to cover in-bubble labels, clipboard filtering and the final palette selectors.

## 0.2.26 — Honest AI timeout outcomes and explicit retry

- Distinguish a question confirmed in the saved transcript from a send whose persistence could not be confirmed; avoid telling customers that an unconfirmed question was saved.
- After bounded transcript recovery expires, offer an explicit “Send as new message” action using the original question text and a fresh client message ID. Do not automatically replay the uncertain POST or silently create a duplicate turn.
- Preserve session/support-mode guards on the retry action and add executable tests for saved and unconfirmed outcomes, retry text and bounded recovery attempts.

## 0.2.25 — Active-widget handoff race protection

- Apply the session and conversation-generation guard to the PHP-generated customer widget, which is the live visitor script; delayed eligibility checks can no longer open a form after the customer changes conversations or enters support mode.
- Deduplicate concurrent follow-up eligibility checks for the same transcript and suppress repeated handoff form/notice insertion.
- Add an executable regression harness against the active inline widget covering duplicate clicks, stale responses after conversation switches, and correct anchoring in the current transcript.

## 0.2.24 — Reliable AI recovery and turn-aware loading

- Make timeout recovery reconcile transcript rows in conversation-sequence order and commit the server high-water cursor only after every delivered row has been applied. A malformed row now remains eligible for the next retry instead of being silently skipped.
- Tie the AI waiting bubble to the exact optimistic user message and its persisted conversation sequence. Older/replayed assistant events cannot clear a newer question's loading state.
- Cancel the slow-wait timer and clear pending-turn identity when the matching answer arrives or the request is dismissed.
- Add executable recovery tests for partial batches, retry cursor position, saved-answer recovery, and out-of-order assistant replay.

## 0.2.23 — Bounded RAG latency and race-safe handoff

- Bound the visitor-facing CRAG path to a 70-second retrieval budget; skip additional rewrites when time is low while preserving the first ranked result. Administrator/indexing request retry profiles remain unchanged.
- Give visitor reranker requests a single bounded attempt and give CRAG query rewriting its own short timeout, avoiding the general four-attempt indexing retry policy on interactive requests.
- Bind handoff eligibility checks and form insertion to the originating session and conversation generation, preventing delayed checks from opening a form in a different transcript.
- Suppress duplicate open-follow-up notices and repeated in-flight checks for the same conversation.
- Harden mobile citation links against long unbroken titles and URLs without overriding the saved Bot Customization palette.

## 0.2.22 — Actionable AI failure handoff

- Include the original customer question and an editable handoff summary when embedding, RAG retrieval, reranking or model generation fails after the user message has been saved.
- Mark these saved AI failure responses as human-handoff eligible. The customer widget now adds a Connect to a human action to matching failure replies in live chat and restored history.
- Apply the same handoff affordance when bounded retry/reconciliation cannot recover a generated answer, rather than leaving the visitor with a dead-end retry message.
- Add PHP and JavaScript regression checks for the failure payload, original-question context, saved-transcript CTA and editable prefilled escalation form.

## 0.2.21 — Customer citation origin and allow-list

- Persist and return only same-origin HTTP(S) URLs under the canonical `/helpcenter/article/` route. History records are revalidated and sanitized before they reach the customer widget.
- Restrict assistant-generated Markdown and bare URLs to the exact verified source URLs selected by RAG. Unsupported external links and non-article links are rendered as plain text or removed.
- Keep public article sources capped at eight, normalize source titles, and validate source scores before persisting.
- Add PHP behavior tests for same-site origin/path checks, scheme/port mismatches, lookalike routes and filtering of unsupported model links.

## 0.2.20 — RAG article citation provenance

- Tie every article passage selected by RAG to a current published HelpCenter article ID and an exact matching content fingerprint. Missing or stale fingerprints are rejected.
- Rebuild article title, slug and citation URL from the live database record after the content-hash check. Do not trust a URL supplied by the Pinecone vector record.
- Reject non-manual candidates without an article ID; keep the separate verified-ID path for URL-less manual training introduced in v0.2.19.
- Add regression checks for canonical source URLs, missing/stale fingerprints and article-ID requirements.

## 0.2.19 — Restore administrator manual knowledge in RAG

- Keep administrator-entered manual training passages eligible during Pinecone retrieval even though those records intentionally do not carry public HelpCenter article URLs. Require the generated `hc-manual-` training ID and non-empty text; article passages still require a valid public URL.
- Preserve the distinction between public article citations and URL-less administrator training context. The chat instruction now requires links for article-backed facts but forbids fabricating links for manual-only evidence.
- Add regression coverage proving URL-less manual records pass the source gate, article records remain URL-validated, and the manual training schema is not changed.

## 0.2.18 — Visitor typing state isolation

- Capture the ticket ID and support session ID when visitor typing begins. Idle-stop callbacks and transport teardown now target that original ticket even if the visitor switches conversations before the timeout fires.
- Reset the typing heartbeat throttle when the active support ticket/session changes so the first keystrokes in a newly opened conversation are not suppressed.
- Preserve fallback `sender_id` values in Agent Desk transcript DOM metadata so post-render regrouping keeps different same-name agents separate. Add behavior checks for sender identity and five-minute grouping boundaries.
- Clear pending visitor typing timers and send a stop state for the original ticket when leaving or stopping a support session.
- Add executable regression checks for cross-ticket stop events, timer cancellation and first-event throttle reset.

## 0.2.17 — Human-support typing presence lifecycle

- Remove the customer-side agent-typing/presence node when the support realtime transport is stopped. This prevents a stale typing indicator from remaining in closed, converted, follow-up, restored, or switched-away transcripts after its expiry timer is cancelled.
- Extend typing regression coverage to verify transport teardown clears the visible presence node and that Agent Desk continues to reuse a single typing bubble per transcript.

## 0.2.16 — Customer transcript scroll stability and Bot Customization theme parity

- Keep closed, converted and follow-up human-support status notices ticket-scoped and idempotent during repeated status polling. Refreshes update the existing notice rather than appending duplicates.
- Preserve a visitor's manual upward transcript position. Agent replies only auto-scroll when the reader was already at the latest message, and delayed scroll settling stops when the visitor changes the scroll position.
- Make saved Bot Customization colours authoritative after the legacy reference-chat layout styles. Bind AI/customer/human-customer/agent bubbles, transcript surfaces, metadata, avatar, launcher, composer, handoff/system notices, dividers and typing indicators to the configured palette.
- Preserve the existing two-stop gradient settings validation and header/runtime version matching. Add regression coverage for closed transcript scrolling and theme precedence over legacy hard-coded styles.

## 0.2.14 — HCK reply and attachment ownership safety

- Move HCK reply idempotency handling behind the ticket-row lock and current ownership recheck. A former assignee cannot use a retry with an old client message ID to bypass the current assignment boundary.
- Revalidate HCK agent assignment after temporary attachment storage and before registering the attachment against the ticket. If the ticket was transferred during the upload, roll back registration and safely clean up the newly stored file.
- Keep attachment registration and the Cloudflare mirror outbox intent in the same transaction for agent uploads.
- Preserve customer, guest OTP and new-ticket upload flows, along with the existing private attachment response format.
- Extend the agent profile/upload regression suite to cover lock ordering, post-upload assignment checks, rollback and mirror-intent ordering.

## 0.1.211 — HCK conversion and staged attachment safety

- Serialize new HelpCenter staged-upload reservations with the source conversation row lock. The HCK conversion transaction takes the same lock, so a new reservation cannot race past the conversion status change.
- Refuse manual or automatic conversion while any upload, staged send or staged deletion has an active durable lease. Both upload reservation and staged-send claims take the same source-conversation row lock as conversion, so either the operation commits its lease first or conversion wins and the operation observes the read-only status. Automatic conversion retries through the existing timeout recovery path; the original conversation remains available.
- Permit the original visitor session to inspect/cancel its unsent staged files after an unassigned timeout conversion, without reopening the converted composer or allowing new uploads/sends.
- Return safe metadata for ready-but-unsent staged files after conversion and show a clear customer banner explaining those files were not transferred and must be attached again in the HCK portal. No staged chip is treated as a sent message.
- Check R2 attachment existence with a signed HEAD request while building the conversion timeline instead of downloading to a temporary file that was discarded. The actual copy downloads once.
- Verify exact byte counts while materializing R2 attachment sources to a temp file; remove partial temp files on short/failed writes and clean temp sources on copy/size failures.
- Preserve transactional transcript/attachment/link/audit conversion, duplicate-conversion idempotency, rollback reference checks and the commit-unconfirmed rule that retains copied files.
- Add regression coverage for the shared row-lock ordering, in-flight staged-operation deferral, converted visitor scope, unsent-file notice, private metadata-only responses, R2 HEAD preflight and temporary-file integrity/cleanup.

## 0.1.210 — Staged customer attachment recovery

- Add an owner- and ticket-scoped restoration endpoint that rebuilds customer staged-file chips from the durable upload registry after a full page refresh.
- Return only ready, unexpired uploads with safe display metadata; never expose filesystem paths or R2 keys. Skip missing local files and report in-flight upload/send reservations separately.
- Restore staged files when an active human-support ticket is reopened, during initial ticket recovery and on back/forward-cache resume.
- Deduplicate restored chips by upload token and discard late responses from a previously selected ticket.
- Clear only the browser's old-ticket chip view when switching human-support tickets or returning to AI; the durable staged uploads remain available when their original ticket is reopened.
- Briefly retry restoration while an upload/send reservation is still in progress, and prevent a new file selection until that reservation is reconciled.
- Preserve the converted-ticket cutoff: converted conversations remain read-only in HelpCenter and staged files are not silently promoted to sent HCK ticket messages.
- Add regression coverage for endpoint authorization scope, ready/expiry filtering, no path disclosure, reload restoration, duplicate tokens and out-of-order ticket-switch responses.

## 0.1.209 — Customer attachment downloads

- Add a signed download link alongside customer image/video/PDF/text previews and for non-previewable file types in the human-support transcript.
- Permit non-previewable file types through the existing signed attachment endpoint only when the request explicitly sets `download=1`; ordinary preview requests continue to return the established unsupported-preview response.
- Preserve ticket/message-specific signatures, visitor session binding, internal-note exclusion, current agent permission checks, post-storage authority rechecks, retention handling, content-length integrity checks, no-store headers and MIME sniffing protection.
- Replace stale download controls whenever attachment metadata or signed URLs change; duplicate realtime/poll delivery remains idempotent, and expired attachments never receive download links.
- Keep staged multi-file sends as separate committed message rows and preserve their existing retry/idempotency paths.
- Add regression coverage for previewable files, non-previewable office documents, expired attachments, renewed signed URLs and download-endpoint authorization ordering.

## 0.1.208 — AI history switching state integrity

- Persist AI isolation per conversation ID in tab-scoped session storage, so switching away from an independent/new conversation and returning to it keeps visitor-history fallback disabled.
- Restore the isolation marker for the selected AI conversation instead of unconditionally resetting it when the history picker changes.
- Carry isolation markers through duplicated-tab session rotation, initial tab restoration and return from human support.
- When an AI response is generating or an attachment is uploading, restore the history picker to the actually active conversation and explain why switching is temporarily unavailable.
- Preserve ordinary visitor-history fallback, exact-session incremental sync, human-support ticket switching, attachment staging, feedback, RAG citations and Ably recovery.
- Add regression coverage for per-session isolation persistence, switching back to an isolated conversation, and picker state while busy.

## 0.1.207 — Isolated AI tab history protection

- Honour the existing `isolated_chat` request flag in the customer AI history endpoint: isolated sessions no longer fall back to the browser-wide visitor history when their own session has no transcript.
- Mark a newly forked non-human browser tab as an isolated AI conversation before it restores history, and persist that state in the tab's session storage.
- Preserve the visitor-hash history fallback for ordinary, non-isolated sessions so legacy recovery remains available where safe.
- Keep exact human-ticket restoration separate: a fork containing an active human transcript does not rotate or isolate that ticket's session.
- Add regression coverage for duplicate-tab isolation, explicit independent chats, and non-isolated visitor-history compatibility.

## 0.1.206 — AI transcript sync cursor safety

- Commit AI message ID and conversation-sequence cursors only after the message has a valid persisted ID and its transcript node has been reconciled successfully.
- Prevent invalid or partially rendered realtime-sync rows from advancing the sequence cursor past messages that still need recovery.
- Process incremental HTTP sync batches in order and advance the server high-water sequence only after every returned row has been handled; an invalid row leaves the cursor at the last successfully reconciled message for the next poll.
- Keep Ably delivery as the instant path and HTTP incremental polling as the durable recovery path, with existing message-ID/client-message-ID deduplication intact.
- Preserve human-support transport, history switching, attachment rendering, RAG citations, feedback actions and bot customization.
- Add a regression test that simulates a partially valid batch and verifies the next poll resumes from the last committed sequence.

## 0.1.205 — Customer chat transcript rendering and controls

- Make sender-label rendering idempotent: remove stale sibling and legacy nested labels before rebuilding message groups, preventing repeated bot/agent names after history hydration and realtime reconciliation.
- Ignore empty/whitespace-only user and assistant records in the visible transcript without deleting or rewriting stored history; keep source-only messages and rich-content/attachment messages visible.
- Count only meaningful AI conversation messages before revealing the New conversation control, so empty transcript rows cannot expose it prematurely.
- Group adjacent messages by stable sender identity, retain the five-minute boundary when valid timestamps exist, and safely handle legacy rows with missing timestamps without manufacturing a current timestamp.
- Keep the optional history/New toolbar in normal header flow on desktop and mobile; preserve Bot Customization, citations, feedback actions, human handoff, attachments, typing indicators and realtime sync.
- Add regression coverage for repeated hydration, empty messages, legacy timestamps, meaningful message counts and header-toolbar visibility.

## 0.1.204 — Semantic cache, conversational retrieval, KB health and Markdown agents

- Add a dedicated Pinecone `qa_cache` namespace. Reuse only answers with similarity at least 0.94 after verifying that every cited native HelpCenter article remains published and its content fingerprint is unchanged; cache entries expire after 30 days.
- Invalidate QA cache rows on the HelpCenter article lifecycle event, with a compatibility `save_post` hook for bridged HelpCenter post types. Deletion retries asynchronously and never blocks article saves.
- Contextualize follow-up questions from the last three saved conversation messages into a standalone search query before embedding and Pinecone retrieval. The original transcript remains intact for answer generation.
- Add a monthly, batched **KB Health** audit for broken internal links, articles older than 180 days with negative retrieval feedback, and LLM-reviewed possible factual contradictions. Findings are administrator-visible and never auto-edit published content; contradiction checks have a monthly request cap.
- Add smart human handoff for low-confidence retrieval and thumbs-down feedback. The existing secure escalation form receives an editable LLM summary; ticket creation and notification still require the visitor to submit the form.
- Serve published native HelpCenter articles as clean Markdown with YAML frontmatter when clients send `Accept: text/markdown` or request the `.md` suffix. HTML remains the default representation.
- Add regression coverage for cache freshness/invalidation, three-message contextualization, KB Health scheduling and admin access, handoff summary/consent, and Markdown routing/content negotiation.

## 0.1.203 — Match the live chatbot avatar to saved customization

- Respect the Bot Customization logo field exactly: when no valid custom image URL is configured, render the selected Font Awesome fallback icon instead of silently substituting the WordPress theme's site-wide logo.
- Keep the editor preview and live customer widget consistent with the saved assistant identity.
- Extend the existing customer bot regression suite to guard the blank-logo fallback and synchronized plugin/runtime versions.

## 0.1.202 — HelpCenter SEO, Pinecone Reranking, CRAG and Feedback Loop

- Preserve the HelpCenter's native `hc_articles` repository and custom editor; no WordPress CPT or parallel article store is introduced.
- Add administrator-only **Optimize SEO & AI** with OpenAI JSON mode, exactly 50-word direct answer, validated H2 structure, 60-character meta title, 155-character description, published KB internal links, visible FAQ content, and TechArticle + FAQPage JSON-LD.
- Store metadata on HelpCenter article rows, include it in article revisions, invalidate stale schema on manual edits, and render saved SEO metadata/schema inside the standalone HelpCenter document head.
- Extend the existing `/llms.txt` endpoint with concise summaries for all currently public articles; retain the existing AI crawler rules in robots.txt.
- Rebuild article embeddings on H2/H3 boundaries with article/section/URL headers, versioned IDs, explicit legacy ID removal, chunk-version metadata, and trailing-vector cleanup after shorter re-indexes.
- Route customer chat and HelpCenter search summaries through 20-candidate Pinecone retrieval, `bge-reranker-v2-m3` top-four ranking, a 0.35 confidence gate, and a two-query corrective retrieval pass; answer generation and query rewrites use temperature zero and public source links are enforced.
- Add the `kb_rag_logs` table, REST nonce + session/network feedback rate limits, customer thumbs feedback, weekly low-confidence/negative feedback clustering, and review-only draft creation in the native HelpCenter article table.
- Add **Re-Index All KB Articles** and Golden Dataset Accuracy/MRR Benchmark to the existing AI Knowledge Base admin panel.
- Extend regression coverage for SEO generation, metadata/schema migration, source bootstrap, heading chunk migration, rerank/CRAG, feedback security and draft tooling.

## 0.1.201 — HelpCenter SEO, Pinecone Reranking, CRAG and RAG Feedback

- Add the administrator-only **Optimize SEO & AI** action to the existing HelpCenter article editor. It uses the configured OpenAI key and JSON mode to generate an exact 50-word direct answer, structured H2/H3 article HTML, bounded meta title/description, validated internal KB links, and TechArticle + FAQPage JSON-LD.
- Store SEO fields on the native `hc_articles` records, expose them through the existing HelpCenter meta/schema renderers, retain revision history, and invalidate previously generated JSON-LD when an article is manually edited.
- Extend `/llms.txt` with short summaries for every currently public HelpCenter article. Preserve the existing AI crawler allow rules in the robots.txt filter.
- Rebuild Pinecone article chunks around H2/H3 section boundaries and prefix each chunk with article title, section heading and canonical HelpCenter URL. Use version-scoped vector IDs and article/content-hash filters to remove stale chunks before and after a new upsert without deleting the current version.
- Change customer chat retrieval to fetch 20 Pinecone candidates, rerank with `bge-reranker-v2-m3`, retain the top four with score at least 0.35, and run answer generation at temperature 0 with source-link instructions.
- Add a corrective RAG pass: when the initial rerank is below 0.35, generate two focused search rewrites and re-query/rerank before using the existing safe fallback.
- Add the `kb_rag_logs` table and a nonce-protected, rate-limited feedback endpoint wired to existing chat thumbs-up/down actions. Run a weekly low-confidence/negative-feedback clustering job that creates review-only drafts in the native HelpCenter article table.
- Add **Re-Index All KB Articles** and the Golden Dataset Accuracy Benchmark (accuracy + MRR) to the existing AI Knowledge Base admin panel.
- Add PHP/JavaScript regression coverage for the new Pinecone rerank/CRAG contract and preserve the existing HelpCenter and HCK flows.

## 0.1.199 — Customer bot chat layout and sender identity

- Fix customer-facing AI and human-support messages expanding to the full row: keep the conversation row full-width for alignment, but size each bubble to its content with a responsive maximum width and safe text wrapping.
- Remove per-message avatars and the reserved avatar gutter from the customer widget. Show a compact sender line at the start of each five-minute sender group instead.
- Display the customized Bot Customization name and selected Font Awesome icon for AI replies; display the actual agent name with a small headset icon for human replies; display the customer name without an avatar or icon.
- Keep saved Bot Customization bubble colors, message timestamps, grouping, typing indicators, attachments and message actions intact.
- Normalize composer, send, header and message-action control dimensions for mobile and desktop, including safe mobile textarea sizing.
- Add source-level regression coverage for identity data wiring, avatar-free rendering, content-width bubble rules and responsive control sizing.

## 0.1.198 — HCK private-note privacy and synchronization

- Close a previous-ticket detail privacy gap: ticket ownership and the unassigned-claim preview path expose public messages only; private notes, handoff briefs, private-note audit entries and staff AI summaries require ticket-specific staff visibility.
- Fetch the previous-ticket transcript with the staff-visibility flag at the database query boundary, then retain a defensive internal-row filter before attachments are loaded.
- Add a dedicated `hck-staff-{ticket}` realtime subscription for staff viewers with access to the internal transcript. Customer realtime tokens never receive this channel.
- Persist content-free `hck.note.updated` invalidations for private-note add/edit/delete in the same InnoDB transaction as the note and audit row; verify the outbox marker after ambiguous commits and schedule delivery only after commit.
- Refresh the Agent Desk previous-ticket transcript and private-note panel when a staff-only note invalidation arrives. Note text is never published in the event.
- Fix the HCK polling recovery notification to use the normalized message row content instead of an undefined variable.
- Keep public HCK message delivery separate; the customer-facing publisher continues to reject internal notes, and customer polling/initial history continue excluding private messages.
- Add regression coverage for owner/claim preview privacy, staff-only channel authorization, transactional note events, customer-channel isolation and polling notification recovery.

## 0.1.197 — HCK multi-attachment previews and downloads

- Preserve every attachment in HCK Agent Desk realtime messages, incremental polls and previous-ticket history instead of reducing each message to its first attachment.
- Render each HCK attachment independently with image previews, PDF previews, inline video for allowlisted browser-playable formats, and a clear download action.
- Use one shared server renderer for the initial customer ticket transcript and older staff-history responses so all attachments look consistent across initial load and history pagination.
- Render the same multi-attachment card structure for realtime customer-side agent messages, and upgrade an existing message when a later echo includes attachment metadata.
- Normalize MIME types before HCK polling and Ably delivery so the same file is recognized consistently across initial, realtime and recovery paths.
- Extend the protected attachment response to serve only known video extensions inline; other file types retain download disposition and the existing access checks, storage locks and integrity verification.
- Keep signed/permission-checked attachment URLs, avoid exposing local/R2 storage paths, and retain the existing chat palette and responsive layout.
- Add regression coverage for mixed attachment batches, all-file download actions, safe DOM rendering, initial/history/realtime consistency, MIME normalization and the inline-video allowlist.

## 0.1.196 — Bidirectional realtime typing indicators

- Add an animated incoming-side typing bubble for customer typing in both HelpCenter and HCK Agent Desk conversations.
- Show agent typing in the HelpCenter customer widget and HCK customer ticket transcript with a compact three-dot bubble.
- Use the existing ticket-scoped Ably channels and authorization; the HCK customer publishes typing only to `hck-customer-{ticket}`, while the agent publishes only to `hck-agent-{ticket}`.
- Reuse HelpCenter's assigned-agent-checked typing endpoint and its existing customer typing endpoint; consume the corresponding ephemeral `typing.visitor` / `typing.agent` events immediately.
- Send only typing state and ticket ID. No keystrokes, draft text, transcript rows or database message records are created.
- Throttle typing-on signals, send typing-off on idle, blur, submit and context change, and auto-expire remote indicators after 4.8 seconds to avoid stuck bubbles.
- Respect reduced-motion preferences and keep the existing message bubble layout and selected bot theme intact.
- Add regression coverage for both channel directions, authorization paths, privacy, cleanup and animated/reduced-motion styling.

## 0.1.195 — Reconcile HCK Agent Desk self-echoes immediately

- After an HCK public agent reply saves, fetch the exact committed message by its client-message ID so the optimistic bubble is replaced with the authoritative body, timestamp and attachment preview immediately.
- Exact-message recovery bypasses the incremental after-ID cursor and Cloudflare sort cursor, preventing a concurrent customer event from advancing past the agent's own lower-ID message.
- Queue exact client-ID refresh requests when another HCK poll is already in flight instead of silently dropping the reconciliation request.
- Use the same exact lookup after an ambiguous save response; retries continue to reuse the original idempotency key.
- Refresh the Agent Desk private-note list after HCK internal-note saves without sending internal notes through the public realtime or customer poll path.
- Reconcile full HCK message rows onto existing optimistic bubbles during history refreshes and prevent repeated attachment links in the attachment detail panel.
- Preserve HCK ticket authorization, internal-note privacy, outbox delivery and existing chat styling.
- Add regression coverage for cursor-independent exact lookup, queued refreshes, attachment echo replacement and private-note separation.

## 0.1.194 — Reconcile Agent Desk attachment-only replies

- Render a pending transcript bubble for each staged agent attachment, including attachment-only sends, using the same deterministic `hcfile-` client message ID the server stores.
- Let the existing message reconciliation path replace each pending file bubble with its committed attachment preview when the send response, Ably event or polling response arrives.
- For text-plus-attachment failures, show per-file retry state linked to the original idempotent send rather than leaving files looking as though they are still sending.
- For attachment-only failures, retain already-confirmed attachment rows in the transcript and restore only files whose client IDs are still pending or absent.
- Preserve the current attachment preview design, signed URLs, storage workflow, server idempotency, and per-ticket ordering.
- Add regression coverage for deterministic file IDs, optimistic attachment bubbles, server echo replacement, and selective failure recovery.

## 0.1.193 — Reconcile customer support attachments on optimistic messages

- Keep the existing visitor message bubble when its saved HTTP/realtime echo arrives, and apply the committed attachment metadata to that same bubble.
- Render image, video, supported document, expired-file and unsupported-preview states through one idempotent helper for both new and already-visible messages.
- Refresh a preview only when its attachment metadata changes, preventing duplicate attachment nodes when Ably and polling deliver the same message.
- Preserve existing message IDs, client-message IDs, per-ticket sequence ordering, attachment URL handling, and chat styling.
- Add regression coverage for optimistic-bubble attachment reconciliation and duplicate delivery.

## 0.1.192 — Reconcile AI optimistic messages by client identity

- Persist the AI user-message client ID through history responses, incremental conversation sync and committed realtime event payloads.
- Store that ID on the optimistic customer bubble and match server echoes by exact ID before any legacy text-based fallback.
- When a committed echo is reconciled, upgrade the existing optimistic bubble with its permanent message ID, sequence, timestamp and server-sanitized content. Avoid a second user bubble and allow failed-send recovery to recognize the matching answer.
- Keep text matching only for older rows without a stored client ID.
- Add regression coverage for identity propagation, exact optimistic-bubble matching and identical-text messages with different send IDs.

## 0.1.191 — Isolate duplicated customer tabs and recover realtime after resume

- Expose the realtime client’s browser-tab identity and fork status to the customer widget. When a browser duplicates a tab and copies its sessionStorage, each fork receives an independent AI conversation session; an already-open human ticket remains attached to its exact ticket/session.
- Make the realtime tab identity stable across ordinary reloads even when localStorage coordination is unavailable, while retaining non-recovering mode when safe cross-tab leases cannot be maintained.
- On page/visibility resume, revalidate tab ownership and rebuild the correct transport after a detected tab fork.
- Recreate terminally closed/failed AI or human-support Ably connections instead of treating a stale connection object as active. Healthy reconnecting sockets retain the normal Ably recovery path and HTTP polling fallback.
- Add regression coverage for duplicated-tab leases, normal reload identity retention, customer AI session isolation, active human-ticket preservation, and terminal realtime-client recovery.

## 0.1.190 — Harden customer conversation-history recovery and controls

- Serialize customer human-history pagination refreshes. A new first-page request supersedes any in-flight older-page response, preventing stale rows/cursors from replacing the current history list after a conversation switch or refresh.
- Keep history-picker navigation on the active transcript while human-support messages or attachment sends remain unconfirmed; show a clear message instead of switching away from pending work.
- Make the clipboard fallback report success only when the browser confirms the copy command, avoiding a false “copied” state when the browser rejects the operation.
- Add focused regression coverage for history request ordering, pending-send navigation protection, and clipboard fallback success/failure.

## 0.1.189 — Repair customer bot attachment-send recovery

- Preserve the exact staged-file metadata snapshot and idempotency tokens before clearing the customer composer when sending a human-support message with attachments.
- Fix attachment-only send failure recovery so the original staged files can be restored into the composer and safely resent instead of being lost when the save request fails.
- Preserve the same-ID retry record for text-plus-attachment messages so retrying an uncertain save reuses the original staged tokens and client message ID without creating duplicate messages or duplicate uploads.
- Add a focused regression test for snapshot ordering, attachment-only recovery, mixed text/file retry, and stable upload IDs.

## 0.1.188 — Align bot customization with the live frontend and strengthen RAG

- Fix the final customer-widget CSS cascade so saved Bot Customization colours apply after chat messages are transformed into compact chat bubbles. AI replies, visitor bubbles, human-agent replies, and human-support visitor messages now use their correct independent backend palette settings.
- Apply the saved header, message area, composer, launcher/icon, avatar, quick prompt, handoff/system notice, unread divider, timestamp/link, and typing indicator colours to the actual widget. Preserve the existing layout and responsive/keyboard behaviour, and retain clear keyboard focus and reduced-motion support.
- Add configurable Pinecone chunk size and overlap, retrieval candidate count, and context passage count. Validate and clamp these controls before saving.
- Add overlapping word-aligned chunks to preserve context across chunk boundaries, semantic-first retrieval reranking with a small lexical/title relevance boost, and a two-passage-per-source context balance.
- Make customer retrieval and full/selected/background indexing use the HelpCenter's canonical public-article visibility rules. Stale vectors for hidden, draft, trashed, or permanently deleted articles are filtered at retrieval and queued for removal.
- Queue a safe background article re-index or vector cleanup after article saves, publication/draft transitions, trash/restore, category visibility changes, category trash/restore, and permanent deletion. Transient Pinecone failures receive bounded retries without blocking the customer article save path.
- Keep the backend retrieval tester aligned with the live chat retrieval pipeline and expose semantic, lexical, rerank, and embedding compatibility diagnostics.
- Add focused regression coverage for widget palette parity, backend RAG settings, shared retrieval ranking, article visibility, and lifecycle-triggered vector synchronization.

- Improve chat keyboard and screen-reader semantics: the floating launcher reports its expanded state, the dialog is labelled by the current bot name, the transcript is exposed as a conversation log, and Escape closes history first or closes the chat while restoring focus.
## 0.1.187 — Align HCK routing and assignment with HCK handling permissions

- Filter HCK automatic-dispatch candidates through the canonical `hck_user_is_agent()` gate. A HelpCenter portal-only capability or a stale configured ID no longer makes an account eligible for HCK assignment.
- Apply the same HCK eligibility rule to the Support Operations agent snapshot so HCK readiness, eligible counts and product capacity reporting cannot show a user as HCK-ready when HCK ticket handling would reject them.
- Reuse the canonical HCK gate when validating target agents in atomic ticket reassignment, supervisor bulk assignment and create-ticket-on-behalf flows. This also consistently recognizes WooCommerce managers through the capability check.
- Align the HCK Team Workload staff list with the same canonical eligibility rule, including capability-only administrators and WooCommerce managers.
- Ensure HelpCenter-to-HCK conversion leaves the HCK ticket unassigned when the converting agent does not hold HCK handling permissions.
- Add regression coverage for dispatch, dashboard readiness, assignment targets, capability-only staff discovery and conversion fallback.

## 0.1.186 — Align Support Operations with HelpCenter agent access

- Filter configured HelpCenter agent IDs through the same Agent Desk access check used by the live dispatcher, including the administrator override.
- Exclude stale allow-list entries whose WordPress accounts remain present but no longer have HelpCenter support access, preventing false eligibility and misleading dispatch-readiness metrics in Support Operations.
- Add regression coverage for parity between Support Operations and the live HelpCenter dispatcher access gate.

## 0.1.185 — Restore Support Operations agent profiles and offline login state

- Fix the Agent Details renderer so each selected agent profile, status, contact identity, independent HelpCenter/HCK workload, response metrics and assigned work are actually written into the detail panel.
- Keep the Support Agent brand link as native navigation to `/support-agent/`; remove the click interception that only reset the current in-memory workspace.
- Make every fresh support-agent login start Offline and close any stale open availability interval, including after supervisor force logout. A fresh login clears the durable forced-out marker only through the transactional offline transition; it never restores Available automatically.
- Make ordinary WordPress logout close the availability session and mark the agent Offline without manufacturing a force-logout marker. Keep heartbeat requests status-neutral.
- Improve the customer profile dialog's spacing, input sizing, action hierarchy, keyboard focus and mobile presentation without changing its customer-record-only scope or fields.
- Add regression checks for agent-detail rendering, native homepage navigation, login/logout availability transitions and the customer profile dialog layout.

## 0.1.184 — Fix mobile HelpCenter search and harden attachment cleanup

- Keep the mobile HelpCenter header in a strict logo | flexible search | Contact layout, preserving the full logo icon width on narrow phones and allowing only the search track to shrink.
- Treat header search, hero search and the portaled results dropdown as one shared interaction surface so clicks in one search cannot close the other search's overlay; allow touch and wheel interaction inside both search surfaces.
- Use the shared ownership-checking cleanup path when a customer attachment INSERT result is ambiguous for either local or R2 storage, preventing deletion of a file/object that may already have a committed row.
- Remove unguarded R2 deletion fallbacks from HelpCenter-to-HCK conversion rollback and attachment-copy failure paths; retain tracked objects for retry when the safe helper is unavailable.
- Recheck both HelpCenter and HCK attachment references before deleting R2 objects after a migration compare-and-set race; require numeric reference counts so unexpected database results never look like zero references.
- Reject symlink candidates during local rollback cleanup and retain the object/file when reference checks or path validation are uncertain.
- Add regression coverage for the mobile search overlay/layout, ambiguous attachment inserts, conversion/migration rollback safety, numeric reference checks and symlink refusal.

## 0.1.183 — Secure HCK agent attachment previews

- Render attachment filenames in both HCK agent preview paths through DOM text nodes and `textContent`, preventing crafted filenames from being interpreted as markup.
- Render HCK admin toast messages as text so filenames and server-returned error messages cannot inject HTML through upload warnings or AJAX feedback.
- Preserve the existing attachment-chip layout, file-size labels, remove controls, 10 MB client-side warning, and reply-form file submission.
- Add a dedicated regression test and run it in the full plugin validation workflow.
- Leave customer ticket transcript markup, customer upload transport, ticket reply persistence, and the customized HelpCenter bot UI/theme unchanged.
## 0.1.182 — Isolate HelpCenter dashboard table sizing

- Scope the HelpCenter admin wrapper's fixed 60/15/25 table columns to the dashboard's compact summary tables instead of every flushed table.
- Add a separate two-column layout for Top Searches while preserving the three-column layout on Recent Articles, Popular Articles and no-result search summaries.
- Keep dashboard summary tables fluid at phone widths and reduce their cell padding on smaller screens.
- Preserve independent table sizing and the existing scroll behavior for Article, Category and FAQ management tables.
- Add a regression test that validates both the dashboard opt-in markup and the absence of the old generic selector.

## 0.1.181 — Keep HCK ticket list usable on mobile

- Make the actual `.hck-admin-card-body-flush` container around the HCK ticket list horizontally scrollable on narrow screens.
- Preserve the ticket table's 1,050px minimum width so all columns remain readable and reachable without widening or clipping the admin page.
- Add a regression that checks the rendered ticket-list parent, the scroll behavior and the global shell overflow rule.
- Preserve ticket data, ticket actions, HelpCenter/HCK workflows and the customer-facing interface.

## 0.1.180 — Repair responsive admin shells and HelpCenter mobile header

- Repair the HelpCenter admin mobile drawer overlay: synchronize the body state consumed by the overlay CSS and remove the ineffective sibling-only reveal path.
- Make the HelpCenter and HCK admin drawers keyboard-safe and accessible with labelled navigation, expanded state, inert/hidden closed navigation, Escape/backdrop/navigation close behavior, focus trapping/restoration and scroll-lock restoration.
- Consolidate HCK drawer activation on the native click path instead of separately binding touchend and click handlers.
- Fix the HelpCenter customer mobile header layout by using the intended two-row grid: logo and readable Home/Contact navigation on the first row, search spanning the second row.
- Add dedicated mobile admin drawer and HelpCenter header layout regression tests to the main plugin CI workflow.
- Preserve the customized HelpCenter bot widget/theme, customer transcript design, HelpCenter/HCK ticket workflows, assignment and capacity policies, and storage behavior.

## 0.1.179 — Harden Support Operations interactions and embedded editors

- Serialize manual, periodic and post-save dashboard snapshot refreshes so requests cannot overlap and an older response cannot overwrite a newer snapshot.
- Guard workload-policy, ticket-assignment, agent-capacity and quick-reply actions against missing/stale controls; validate values before sending and restore only controls that remain attached to the document.
- Surface action validation, success and failure through the shared Support Operations toast while retaining each editor's inline status message.
- Return keyboard focus to the mobile hamburger trigger when navigation closes, and expose the selected state of product queue and agent availability filters to assistive technology.
- Add a shared toast bridge for embedded editors and report results from agent access/account/password/management actions, clipboard copy, AI indexing/unindexing/retrieval/training, Web Push, Cloudflare and Ably.
- Replace the blocking browser alert in HelpCenter General agent selection with a warning toast.
- Harden the HCK SLA editor: validate all eight target values in five-minute increments from 5 to 43,200 minutes, guard missing HCK request credentials, parse error responses safely and show global success/failure feedback.
- Reject invalid agent capacity input rather than silently clamping it; preserve the last saved value on validation errors.
- Extend JavaScript syntax checks to the inline scripts embedded in Operations editor partials and add regression coverage for action feedback, refresh serialization, accessibility states, SLA validation and agent actions.
- Preserve existing server-side authorization, AJAX endpoints, product-specific assignment logic, separate HelpCenter/HCK workloads, customer transcript formats and bot customization.

## 0.1.178 — Complete Support Operations dashboard audit

- Replace the mobile horizontal navigation strip with an accessible hamburger-triggered drawer, including an overlay, close control, Escape handling, focus management and an explicit expanded state. Keep the desktop sidebar unchanged.
- Fix malformed title attributes on 16 Operations navigation icons and remove duplicate stylesheet IDs.
- Guard optional HelpCenter Operations modules so missing files display clear in-panel warnings instead of silently breaking the workspace.
- Add snapshot source-health checks for required HelpCenter/HCK tables and display actionable warnings in the dashboard.
- Isolate each dashboard panel renderer so an exception in one area does not prevent the remaining panels from updating; report render failures through warning notifications.
- Aggregate per-agent performance, reply-wait and HCK follow-up metrics in grouped queries, and cache per-request table existence and staff directory lookups.
- Preserve existing ticket/transcript formats, customer bot customization, HelpCenter/HCK assignment policies and independent capacity rules.
- Extend PHP and JavaScript regression coverage for the drawer, navigation markup, unique element IDs, grouped metrics, source-health reporting and panel-render isolation.

## 0.1.177 — Repair Support Operations blank tabs and mobile layout

- Remove five extra/misplaced closing tags: four AI workspace containers and the Overview panel's Assignment readiness card. These malformed closures prematurely closed the dashboard root, leaving ticket and later panels outside the root searched by the tab controller.
- Keep every top-level Operations panel inside the `.hcops-app` root and main workspace so navigation event handlers can find and activate the selected panel.
- Make the tab controller report a visible toast when a requested panel is missing without hiding the currently open panel; expose the active item with `aria-current` and scroll it into view on mobile.
- Add a final responsive layout layer for phone and tablet widths: horizontally scrollable touch navigation, full-width main content, single-column operational cards/forms, compact KPIs and scrollable nested workspace tabs.
- Add a regression that strips PHP/script/style blocks, verifies balanced `div` nesting, confirms every nav tab has a matching panel inside `<main>`, and checks mobile layout rules.

## 0.1.176 — Make customer login OTPs single-use under concurrency

- Add an opaque, per-email MySQL named lock shared by OTP send and verification workflows.
- Serialize cooldown and email-rate checks with OTP replacement so simultaneous requests cannot overwrite one another's code or bypass the per-email request ceiling.
- Serialize OTP read, attempt counting and deletion so two simultaneous verification submissions cannot both authenticate with the same transient code.
- Release the named lock in a finally block and explicitly before successful redirects; fail closed when the lock cannot be acquired.
- Keep neutral responses for unknown email addresses and avoid deleting OTP transients when the submitted email is invalid.
- Add regression coverage for lock use, send throttling, one-time consumption and release ordering.

## 0.1.175 — Make HCK compatibility realtime relays assignment-safe

- Lock the HCK ticket row before rechecking the current assigned agent, account owner or verified guest session for the compatibility realtime relay endpoint.
- Lock the exact stored message and require its sender identity and body to match the authenticated caller before relaying.
- Keep internal notes, closed/resolved customer tickets, merged tickets and another participant's saved messages out of the public relay channel.
- Persist the HCK realtime outbox event inside the same transaction as the permission check, then schedule delivery only after commit.
- Verify the deterministic outbox event key after an ambiguous commit and retain polling as the recovery path.
- Remove duplicate-reply branches that previously invoked the relay after releasing the ticket lock; the primary reply transaction already persists the durable event.
- Add regression coverage for assignment lock ordering, author validation, outbox commit ordering and duplicate retry behavior.

## 0.1.174 — Make HCK guest ticket claims single-use

- Recheck the OTP against the token row while holding `FOR UPDATE`, then lock the parent HCK ticket before creating access.
- Consume the guest claim token with a compare-and-set update requiring `used_at IS NULL` and a live expiry; create the guest session or account link, token-used marker and audit log in one InnoDB transaction.
- Lock and validate linked HelpCenter conversation rows when a guest ticket is linked to an account, while keeping guest-session-only claims independent of optional HelpCenter tables.
- Verify the token, access audit and resulting session/account ownership after an ambiguous commit.
- Reserve the one-minute OTP send window with a conditional update so simultaneous page loads cannot overwrite each other's verification code.
- Keep invalid OTP attempts bounded and atomically recorded, reject consumed/expired tokens on reload, and handle secure session-token generation failures without leaving an open transaction.
- Add regression coverage for row-lock ordering, one-time token consumption, optional linked-table checks and OTP-send serialization.

## 0.1.173 — Rotate HCK guest-access links safely

- Recheck the current ticket and assigned-agent permission under a ticket-row lock before resending guest access.
- Generate a replacement claim token, invalidate all prior unused and unexpired tokens for that ticket/email, persist the audit log and enqueue the replacement email in one InnoDB transaction.
- Roll back token creation and revocation if the durable email-outbox write or audit insert fails, preserving previously working links.
- Verify the replacement token, audit record, outbox row and absence of older active links after an ambiguous commit.
- Dispatch the queued email only after the transaction commits; keep token values out of database logs and store only token hashes.
- Update the Agent Desk button to report “Access email queued” rather than implying inbox delivery has already happened.
- Add regression coverage for action registration, authorization, token rotation, outbox and commit ordering.

## 0.1.172 — Block staged uploads after HelpCenter-to-HCK conversion

- Reject new HelpCenter staged-file uploads when the source conversation has been converted to HCK, before any upload validation, storage write or staging-slot reservation.
- Direct agents to add new attachments through the linked HCK ticket.
- Keep the shared ownership-scoped cancel endpoint able to remove already-staged uploads after conversion.
- Retain the final ticket-locked send guard so stale upload/send requests cannot create a message after handoff.
- Add regression coverage for stage rejection and preserved cancellation behavior.

## 0.1.171 — Make HCK reply audit history transactional

- Require InnoDB ticket, message, attachment and audit tables alongside the existing realtime, Cloudflare and notification storage checks before reply transactions begin.
- Commit the `replied` or `internal_note` audit row with the message, attachment links, ticket status and public realtime intent.
- Roll back the reply and newly-created physical uploads if its audit row cannot be inserted.
- Verify message, audit, ticket status and attachment reads after an ambiguous COMMIT response; clean uploads only after a confirmed rollback.
- Mirror the exact audit row to Cloudflare after MySQL commit confirmation and keep internal notes off public realtime channels.
- Add a focused regression for the full transaction sequence and ambiguous-commit behavior.

## 0.1.170 — Make customer HCK ticket creation fully transactional

- Require InnoDB for ticket, message, attachment, audit, eligible notification/guest and enabled Cloudflare mirror-outbox tables before creation starts.
- Commit the customer ticket, first transcript message, strict attachment links, notification intents and `created` audit row together.
- Roll back the entire creation when the audit entry cannot be written.
- Verify ticket, message, audit and attachment markers after an ambiguous COMMIT response; preserve physical uploads while the outcome is uncertain.
- Keep Cloudflare as an additive mirror and queue its creation audit after MySQL commit confirmation.
- Add regression coverage for storage preflight, commit order, rollback and ambiguous-commit handling.

## 0.1.169 — Make HCK create-on-behalf audit atomic

- Insert the `created_on_behalf` audit row inside the same transaction as the new HCK ticket and opening transcript message.
- Roll back ticket, message and notification intents if the creation audit cannot be saved.
- Verify the exact audit row and read result after an ambiguous COMMIT response before reporting success.
- Mirror the ticket, message and exact audit row to Cloudflare only after MySQL commit confirmation.
- Add regression coverage for table preflight, write ordering, rollback, ambiguous commit verification and post-commit mirroring.

## 0.1.168 — Refresh Agent Desk on metadata-only ticket invalidations

- Handle `ticket.updated` in the Agent Desk realtime listener using the existing forced transcript reconciliation path.
- Keep public `message.updated` and `message.deleted` refresh handling intact.
- Ensure private-note add/edit/delete and customer-detail changes refresh active Agent Desk context without publishing note content or IDs through visitor message events.
- Update the legacy dashboard audit and the customer-detail regression to cover the privacy-safe invalidation flow.

## 0.1.167 — Make Agent Desk customer-detail saves transaction-safe

- Require InnoDB for the HelpCenter ticket table and, when tags/sub-status are being saved, the CRM metadata table.
- Require a healthy InnoDB realtime outbox before starting a customer-detail mutation.
- Queue a content-free `ticket.updated` invalidation in the same transaction as customer details, priority/status and tag/sub-status changes.
- Roll back the entire save if the invalidation cannot be stored; schedule delivery only after commit.
- Preserve the locked current-assignee check and fail-closed metadata read guard.
- Add order-sensitive regression coverage for preflight, row locking, metadata writes and outbox timing.

## 0.1.166 — Protect Agent Desk private-note realtime events

- Require InnoDB ticket, CRM note and transcript tables plus a transaction-ready realtime outbox before private-note mutations.
- Replace visitor-facing message-created/message-updated events with metadata-only ticket-updated invalidations for note add, edit and delete.
- Persist each invalidation inside the same transaction as its private-note and transcript changes; roll back when the durable event cannot be saved.
- Schedule realtime delivery only after the transaction commits.
- Lock legacy note-to-transcript matches and the corresponding transcript rows before note edits/deletes.
- Add regression coverage for the privacy boundary and transaction ordering.

## 0.1.165 — Keep HCK attachment storage paths private

- Stop returning internal attachment `file_path` values from the HCK temporary-upload AJAX response.
- Continue storing the physical local path or private R2 object key in the server-side attachment row.
- Preserve the attachment ID, filename, size and MIME type required by the customer upload composer.
- Verify that no customer upload client depends on the removed response field and add a regression test for the public response boundary.

## 0.1.164 — Harden legacy HelpCenter supervisor replies and notes

- Require transactional InnoDB ticket/transcript storage and a ready realtime outbox before supervisor replies or private notes begin.
- Lock and recheck ticket status/authority before inserting a supervisor reply; commit message, status, cursor and durable message-created event together.
- Preserve duplicate client-message retry behavior and pending-email retry scheduling.
- Commit internal notes and ticket cursor/activity together; publish only metadata-only ticket-updated invalidation rather than a customer-facing message-created event.
- Roll back message, ticket and event changes when any required persistence step fails; schedule delivery after commit.
- Add regression tests for both supervisor endpoints and the internal-note event privacy boundary.

## 0.1.163 — Make legacy HelpCenter priority updates transactional

- Recheck ticket existence, editable status and assigned-agent permission after locking the ticket row.
- Require InnoDB ticket/transcript tables and a transaction-ready realtime outbox before changing priority.
- Commit the priority change, system transcript event, latest-message cursor and durable realtime events together.
- Roll back the entire change when the transcript message, cursor update or realtime event cannot be persisted.
- Skip duplicate system messages when the priority is unchanged and schedule realtime delivery only after commit.
- Add regression coverage for permission order and transaction boundaries.

## 0.1.162 — Make HCK staff-note mutations assignment-safe

- Lock the HCK ticket and private-note rows before rechecking whether the current user still has staff visibility and note-author/supervisor authority.
- Commit private-note edits/deletions and their audit log rows together; roll back on audit failures and verify note plus audit state after ambiguous commits.
- Return a success response when an edit contains unchanged note text rather than treating a zero-row update as a failure.
- Lock and re-authorize the ticket before adding a customer-level note, preventing a former assignee from writing customer notes after a concurrent transfer.
- Require InnoDB for all ticket/note/audit tables involved and mirror changed records to Cloudflare only after commit.
- Add regression coverage for ownership lock ordering, note author checks and transactional audit persistence.

## 0.1.161 — Make HCK priority updates race-safe

- Lock the HCK ticket row before rechecking whether the current agent is still authorized to handle it.
- Reject merged tickets and stale assignees after the row lock, preventing a former assignee from changing priority following a concurrent transfer.
- Require InnoDB for the ticket and log tables before starting the transaction.
- Commit the priority update and its audit log together; roll back if the audit insert fails.
- Verify both ticket priority and audit row after an ambiguous commit, then enqueue Cloudflare mirrors only after commit confirmation.
- Add regression coverage for authorization order, transaction boundaries and mirror timing.

## 0.1.160 — Make HelpCenter lifecycle realtime events transactional

- Add a reusable readiness check requiring the realtime outbox to exist and use InnoDB before ticket lifecycle transactions begin.
- Queue HelpCenter manual/automatic claim events in the same transaction as assignment and system transcript audit entries.
- Queue transfer, archive, restore and close events in the same transaction as the lifecycle status/ownership update and transcript message.
- Queue Agent Desk closed-ticket reopen and close events before commit; Agent Desk transfer already retains its transactional audit/outbox path and now requires the outbox preflight.
- Roll back the ticket state change if the corresponding durable realtime event cannot be saved; schedule delivery only after commit.
- Add order-sensitive regression coverage for lifecycle event insertion and post-commit delivery scheduling.

## 0.1.159 — Fail closed on Agent Desk metadata read errors

- Verify the existing per-ticket CRM metadata row can be read before preserving tags and applying customer-detail changes.
- Roll back the entire workspace update when the metadata query fails, instead of treating a failed read as an empty tag list.
- Keep the unique per-ticket metadata primary key and transactional detail/tag update.
- Add a regression check for schema uniqueness and error handling before tag decoding or replacement.

## 0.1.158 — Make HCK reply realtime delivery transaction-safe

- Require the HCK realtime service for public replies and verify that the durable outbox event was successfully persisted before committing the message.
- Roll back the reply and remove newly staged files when the durable delivery intent cannot be stored.
- Defer immediate outbox worker launch until after the message, attachments, ticket state and realtime intent have committed.
- Preserve idempotent duplicate event handling and keep internal notes outside public realtime channels.
- Add a regression test for the transaction boundary and post-commit delivery scheduling.

## 0.1.157 — Fail closed on HelpCenter reopen capacity errors

- Require the shared agent workload lock and all HelpCenter workload/capacity readers before reopening a closed conversation.
- Return a service error without changing the ticket when any lock/capacity helper is unavailable or workload data cannot be verified.
- Reject reopening when the agent has reached their independent HelpCenter conversation limit.
- Release the shared capacity lock on all capacity rejection and transaction-start failure paths.
- Keep closed-ticket ownership checks, row locking and transactional reopen audit messages unchanged.
- Add a focused regression test for unavailable helpers, workload errors and capacity rejection.

## 0.1.156 — Make HelpCenter Agent Desk transfers atomic

- Keep the transfer ownership update, system transcript audit message, latest-message cursor and realtime outbox events inside one database transaction.
- Roll back the reassignment if the audit message, transcript cursor or realtime event intent cannot be persisted.
- Require the shared agent-capacity lock for actionable transfers instead of silently proceeding without it.
- Recheck target-agent availability and cooldown after locking the ticket, and retain HelpCenter-only workload admission.
- Clear the previous acceptance timestamp when a ticket is returned to the unassigned queue.
- Schedule realtime outbox delivery only after commit and use the exact audit message ID.

## 0.1.155 — Make customer-history HCK claims atomic and race-safe

- Route prior-ticket claims from the HelpCenter customer-history panel through the shared HCK assignment transaction.
- Recheck that the ticket remains unassigned after its row is locked, preventing a concurrent agent claim from being overwritten.
- Commit the ticket ownership update and `agent_transferred` audit entry together, while retaining HCK-only capacity checks and normal assignment notification behavior.
- Suppress redundant assignment notifications when an agent claims the ticket for themselves.
- Keep customer identity, readable HelpCenter context, merged-ticket and non-terminal-status checks before assignment.
- Add regression coverage for the customer-history claim path and its locked unassigned guard.

## 0.1.154 — Preserve HCK Take ticket state during background refresh

- Do not disable the existing Take ticket button or clear its eligibility flag when an incremental HCK conversation refresh begins.
- A failed background refresh therefore leaves the visible ticket and its available Take ticket action unchanged.
- A successful refresh still recalculates Take ticket eligibility using the server response; the server remains authoritative when the agent claims the ticket.

## 0.1.153 — Make HCK Agent Desk ticket loading fail safely

- Hide the shared reply composer and disable message/file controls while an HCK ticket is loading, before the server confirms `can_handle`.
- Enable or disable the reply textarea and send control from the loaded ticket's server-side `can_handle` result.
- Preserve the existing Take ticket action when an incremental/background HCK refresh fails.
- On an initial HCK load failure, keep message and file controls disabled and the composer hidden while showing the load error.

## 0.1.152 — Make agent ticket loading fail safely

- Preserve the already-open HelpCenter conversation when an incremental/background refresh fails; do not replace its transcript with a full-page load error.
- Hide and disable the reply composer during a fresh ticket load.
- Keep the composer hidden and disabled when the initial ticket fetch or response processing fails, until the agent retries and the ticket loads successfully.
- Retain the existing retry action and server-side assignment/ownership checks.

## 0.1.151 — Repair HCK supervisor access to legacy settings redirects

- Allow HCK supervisors to reach the legacy Settings and SLA route handlers that redirect to Support Operations.
- Keep direct rendering of the old Settings and SLA templates restricted to WordPress administrators.
- Preserve read-only ticket access and all team/queue authorization rules.

## 0.1.150 — Make customer upload and toast rendering safe

- Render customer-side HCK attachment chip filenames and upload error labels through DOM text nodes instead of concatenating user-controlled values into HTML.
- Render toast messages through `textContent`, so server-provided error text cannot become markup.
- Preserve existing file-chip classes, progress indicators, completion/error icons, remove controls and toast styling.

## 0.1.149 — Prevent silent loss of failed New Ticket attachments

- Block HCK customer New Ticket submission while any selected staged attachment is in a failed upload state.
- Tell the customer to remove or retry the failed file before creating the ticket, rather than silently creating a ticket without the selected attachment.
- Keep the existing wait-for-upload behavior and strict server-side staged-upload validation.

## 0.1.148 — Restore attachment-only customer replies

- Allow an HCK customer to submit a reply containing one or more successfully uploaded attachments without requiring accompanying text.
- Keep the submit guard: a reply with neither text nor a completed attachment is rejected; uploads still must finish and pass validation first.
- Show pending attachment names safely in the conversation while the message is being saved, including for attachment-only replies.
- Keep server-side ownership, ticket-state, nonce, attachment and transactional validation unchanged.

## 0.1.147 — Enforce the Contact attachment setting server-side

- Reject contact-form attachment uploads when `hc_contact_upload` is disabled, even when a request is submitted directly to the public AJAX endpoint.
- Keep the existing MIME, file signature, size, private temporary storage and cleanup validations in place.
- Text-only contact messages continue to work when attachments are disabled.

## 0.1.146 — Align Contact page ticket availability with Admin

- Use the same enabled-by-default `hc_enable_tickets` value on the customer Contact page as the HelpCenter Admin feature setting.
- Remove the duplicate read that could hide the Submit a Ticket option on fresh installs when no explicit value had yet been saved.

## 0.1.145 — Repair HelpCenter admin support badge

- Match both Support Overview badge lookup and rendering to the menu item's actual `support-command-center` ID.
- Restore the queued/active/waiting support count in the HelpCenter admin sidebar without changing queue data or navigation.

## 0.1.144 — Align legacy support-route permissions

- Require the same administrator or HCK supervisor authorization for legacy HelpCenter Human Support / Support Operations links that their destination already enforces.
- Prevent regular live-support agents with conversion access from being redirected into a Support Operations page they are not authorized to open.
- Keep normal agent workspace, chat conversion and supervisor permissions unchanged.
- Add a focused regression check and include it in validation and release workflows.

## 0.1.143 — Fail-closed HCK lifecycle notification persistence

- Make deferred lifecycle notification helpers distinguish intentional skips (email disabled or no valid recipient) from outbox persistence failures.
- Abort and roll back ticket creation, agent-created ticket creation, assignment, status changes, merge, reopen request/decision and scheduled auto-close when an eligible email or browser-push intent cannot be persisted.
- Keep non-transactional reply/reminder delivery behavior unchanged; workers still dispatch only after the business transaction commits.
- Add regression assertions covering enqueue failure handling and rollback guards across every transactional lifecycle path.

## 0.1.142 — Atomic HCK lifecycle notification intents and post-commit dispatch

- Persist lifecycle email and browser-push intents in the same InnoDB transaction as HCK ticket creation, assignment, status changes, merge, reopen requests/decisions and automatic close.
- Add the agent-created-on-behalf ticket path to a single transaction covering the ticket, opening transcript message, guest access token and notification intents.
- Add transactional preflight checks for the relevant email, Web Push and guest-token outbox tables; fail closed when required tables are unavailable or not InnoDB.
- Use committed audit IDs as event identities for status, assignment and merge notifications so two distinct transitions in the same second cannot collide.
- Defer notification worker dispatch until after commit. PHP shutdown now starts non-blocking Cron dispatch rather than sending SMTP or Web Push inline; recurring workers recover abrupt process exits.
- Make concurrent duplicate Web Push inserts idempotent when two requests race on the same unique notification key.
- Require a secure guest URL for guest merge/reopen-decision mail; never fall back to an unverified direct ticket link.
- Preserve independent HelpCenter/HCK workload rules and the existing reply notification retry path.

## 0.1.141 — Durable HCK lifecycle email outbox and recovery

- Persist HCK ticket-created, assignment, resolved, closed, reopen, merge and reminder emails to a dedicated InnoDB outbox before delivery; stable event keys prevent duplicate queue rows.
- Add a leased worker with token-fenced state updates, five-minute crash recovery, exponential retry up to 12 attempts, and terminal failure state.
- Pause queued lifecycle email delivery while global HCK email notifications are disabled; resume automatically when re-enabled.
- Add HCK Email settings diagnostics for pending/ready/leased/failed counts, masked failed recipients, retry status and administrator-only requeue of up to 50 terminal failures.
- Retain accepted email history for 30 days and terminal failures for 90 days; pending work is never removed by retention cleanup.
- Keep the existing per-message reply notification retry flow separate. SMTP acceptance is reported as transport acceptance, not confirmed inbox delivery.

## 0.1.140 — HCK lifecycle notification recipients and deduplication

- HCK resolved/closed notifications now reach guest customers using their stored email and a secure guest ticket link; customer browser push is sent independently of email preferences.
- HCK reopen requests send a deduplicated browser push to the assigned agent; approved/rejected decisions send deduplicated customer push alerts.
- HCK merge now sends a deduplicated customer push to the consolidated ticket and supplies secure guest access in the merge email where available.
- Lifecycle push notifications remain post-commit and use event-specific keys (status timestamp, reopen request ID, or source/target merge IDs) to suppress duplicate alerts.

## 0.1.139 — Reliable notification outboxes and HCK reply retry

- Ably events now enter the durable retry outbox even when API credentials are missing; stable message event keys prevent duplicate retry rows.
- Extend the HelpCenter realtime outbox claim lease beyond the maximum serialized batch timeout and check claim, read, delete and retry writes before proceeding.
- Save Web Push failed-endpoint subsets and retry state in one fenced database update so partial delivery cannot accidentally replay already-accepted devices.
- HCK reply emails now retry transient mail failures with bounded exponential backoff and a per-message lease; disabled email preferences are treated as intentional suppression while customer-reply browser push remains independent.

## 0.1.138 — HelpCenter + HCK ticket lifecycle and queue-state hardening

- HCK customer close now verifies InnoDB for ticket, transcript, audit and enabled Cloudflare outbox tables before opening a transaction; lock errors and ambiguous-commit reads fail closed.
- HCK merge now preflights every transactional participant, including attachments and pending reopen requests, and verifies source/destination audit rows after an ambiguous commit.
- HCK replies now lock and revalidate ticket assignment, customer/guest ownership and merged state before inserting a message; parallel client retries are checked under the lock and ambiguous commits no longer trigger premature attachment-file cleanup.
- HelpCenter-to-HCK conversion now verifies both products' ticket/transcript/link/audit tables, checks all conversion-critical writes and commit outcome, and preserves copied attachment files when the commit cannot be confirmed.
- Close, archive, restore and transfer now share an InnoDB-checked, ticket-row-locked transaction that commits state, system transcript and message cursor together. Lost COMMIT acknowledgements are verified against both durable rows.
- Restore and transfer fail closed when shared-lock or HelpCenter-only workload/capacity checks are unavailable. The shared per-agent lock remains common; HelpCenter and HCK workload counters remain independent.
- Queue returns clear stale accepted/agent-connected timestamps, and archived tickets must use restore rather than transfer.
- Visitor sends re-lock their session-bound ticket inside the write transaction and reject replies after close/convert. Ambiguous COMMIT results are checked before releasing pre-agent quota.
- Add focused lifecycle/concurrency regression coverage while preserving the existing bot frontend, transcript design, HCK workflows and R2/Cloudflare integration.

## 0.1.137 — Attachment draft privacy and customer ticket close hardening

- Restrict HCK not-yet-linked staged attachments to their original uploader for agents, browse-only staff, supervisors and customers. Recheck uploader ownership after storage I/O immediately before streaming, while preserving normal ticket/message attachment access.
- Acquire the shared HCK physical-file/R2-object lock only after ticket, uploader, message relationship and internal-note authorization succeeds, preventing unauthorized attachment-ID requests from contending with legitimate downloads and cleanup.
- Harden the customer ticket-close POST: lock and re-read the ticket, revalidate ownership and merged/terminal state, compare-and-set the status, and commit the close transcript and audit rows together. Hide the close control for merged, converted, archived and terminal tickets.
- Reject HelpCenter staged and legacy attachment uploads from a currently forced-logged-out agent even when an older Agent Desk nonce remains valid.
- Add regression coverage for staged uploader ownership across both authorization passes, storage-lock ordering, customer merged-ticket close protection and customer transcript internal-note exclusion. Preserve existing private attachment roots, R2 fallback/integrity, guest sessions, ticket schemas and customer-facing bot configuration.

## 0.1.136 — Ticket transcript and attachment authorization parity

- Add one HCK staff-read policy for supervisors and explicit browse-only `hck_view_tickets` accounts. Apply it consistently to attachment downloads, live transcript polling and older transcript pagination, while keeping reply, upload, reassignment and other write actions on their existing handler checks.
- Recheck HCK attachment access against the canonical ticket visibility policy before streaming; read-only staff can retrieve attachments from tickets they are authorized to view, while customers remain restricted to their own public-message attachments and verified guests remain ticket-cookie scoped.
- Harden HelpCenter signed attachment previews: visitor signatures cannot retrieve internal-note attachments, and agent/supervisor preview requests recheck current HelpCenter eligibility, ticket assignment/supervisor status and the durable forced-logout marker both before storage I/O and immediately before sending bytes.
- Make staff transcript visibility ticket-specific. Customer ownership still grants the customer-facing transcript, but cannot be used by an account that also has a support role to open the internal staff view unless that account is currently assigned, a supervisor, or explicitly browse-only staff. A customer can only fetch its own not-yet-linked staged attachment, not another user's staged file on the same ticket.
- Require ticket-specific staff visibility for private-note edit/delete as well as transcript/attachment reads. Add regression coverage for mixed customer/staff identities, staged uploader ownership, customer internal-note exclusion, stale agent access and forced-logout invalidation. Existing R2 byte-integrity, private-path containment, lock and retention checks remain enabled in both CI workflows.

## 0.1.135 — Product-specific access revocation and ticket authorization

- Unify HelpCenter Agent Desk, image staging, login, announcements, bug-report and browser-push eligibility around the configured current-site staff allow-list plus active support roles/capabilities. Dispatch no longer assigns new HelpCenter work to a downgraded or deleted account merely because its old numeric ID remains in settings.
- Reconcile access after WordPress `set_user_role`, `add_user_role`, `remove_user_role` and current-site capabilities usermeta changes. When access is lost, release only the product whose authorization disappeared: HelpCenter presence is forced offline and its conversations are returned to its queue; HCK tickets are independently unassigned with audit rows. Role/capability events are coalesced and reconciled after WordPress completes the full role transition, preventing a temporary no-role gap from prematurely releasing work. A one-time migration removes redundant allow-list entries that older releases automatically added for dedicated HelpCenter agent/manager roles.
- Preserve the other product's session and assignments when access is revoked for only one product. When both support products are revoked, invalidate all WordPress sessions. Database/release failures are logged and queued for retry.
- Make HCK ticket visibility and handling verify current support capabilities before treating an old assignment ID as access. Customer ownership and explicit read-only `hck_view_tickets` access remain separate. Preserve the established read-only supervisor boundary: HelpCenter support managers retain team-wide ticket visibility, while handling still requires the normal assigned-agent or administrator/WooCommerce-manager rule.
- Keep administrator and WooCommerce-manager overrides intact; allow explicitly configured administrators, editors, authors and shop managers to use HelpCenter Agent Desk access while selected.
- Add regression checks for role changes, direct capability-meta changes, product separation, supervisor handling and former-agent ticket access to both CI workflows.

## 0.1.134 — Agent deletion lifecycle, routing cleanup and ownership retention

- Add guarded WordPress account departure hooks for single-site deletion, multisite network deletion and per-site membership removal. All paths release active HelpCenter and HCK work before access is removed.
- Stop WordPress deletion/removal when forced logout, transactional workload release or required site-local cleanup fails; do not silently leave actionable tickets assigned to an inaccessible account.
- Clean site-local presence, agent push subscriptions/presence, pending or failed agent-targeted push sends, side-conversation participation, selected announcement recipients/read receipts, HelpCenter staff allow-list membership and HelpCenter capacity overrides.
- Queue idempotent cleanup retries after the account is deleted if a post-delete storage operation fails; retry scheduling is repaired on later plugin requests.
- Preserve historical message authorship, closed-ticket assignee/closer references, HCK and HelpCenter audit rows, bug reports, announcement authorship, private-note authorship and availability-time history. Do not cascade-delete customer transcripts or ticket records.
- Keep multisite membership removal site-scoped: it releases that site's work and does not destroy sessions for the same account on other network sites.
- Add source-contract regression coverage to both validation and release workflows. Live multisite and MySQL failure-injection testing remains a deployment-side check.

## 0.1.133 — Safe force logout, cross-product release and agent deletion

- Consolidate the Agent Directory and legacy HelpCenter supervisor force-logout endpoints onto one shared session-first operation.
- Mark the agent offline, close availability accounting, invalidate all WordPress sessions and publish the offline presence event before attempting ticket release. A release failure no longer leaves the agent signed in.
- Make the Agent Desk guard reject the durable forced-logout marker, including requests already in flight when the supervisor invalidates sessions.
- Prevent stale self-service availability requests from clearing a forced-logout marker after waiting on the user-row lock. Only a new login or an administrator availability change can clear it.
- Require InnoDB for the availability ledger and all ticket/message/audit tables involved in cross-product release.
- Check HCK audit inserts explicitly inside the same transaction as ticket unassignment; mirror log rows and dispatch queues only after commit.
- Verify ticket ownership and audit/message markers when a cross-product COMMIT result is ambiguous.
- Keep a failed account deletion blocked and retain its presence marker; remove that marker only after WordPress confirms successful user deletion.
- Add regression coverage for both force-logout endpoints, transactional audit failure, non-InnoDB tables, session destruction ordering, guard enforcement and partial deletion retries.

## 0.1.132 — Shared presence consistency and HelpCenter claim guards

- Require HelpCenter online-agent checks to exclude force-logged-out presence rows, matching HCK's authoritative availability filter.
- Fail closed when a HelpCenter cooldown cannot be read or its timestamp is malformed; distinguish unverified cooldown state in the supervisor dispatch snapshot.
- Make the agent portal report Available only when the latest heartbeat is within the 35-second freshness window and the heartbeat write succeeds.
- Keep heartbeat recovery lightweight: HelpCenter probes for an unassigned waiting ticket and dispatches only when one exists; HCK dispatch runs immediately on explicit Available changes, with scheduled recovery for missed events and cooldown expiry.
- When a supervisor enables an agent in the directory, trigger both product dispatchers and publish the updated shared presence event.
- Require the shared per-agent capacity lock for HelpCenter manual claims; route the legacy Accept endpoint through the same transactional claim writer and recheck availability/cooldown under lock.
- Add regression tests for forced logout, freshness, heartbeat write errors, cooldown read failures, lock-required claims and both-queue availability triggers.

## 0.1.131 — Atomic automatic HCK assignment and fair tie-breaking

- Commit each automatic HCK ticket assignment and its auto_assigned audit row in one InnoDB transaction while holding the shared per-agent capacity lock.
- Lock and revalidate the queue ticket row before admission; retain the conditional unassigned/actionable write to protect against competing dispatchers and manual operations.
- Confirm ticket and audit markers after an ambiguous commit; only then update dispatch counters and enqueue Cloudflare mirrors/agent notifications.
- Stop the current dispatch run on transaction-start, assignment-write or audit-write failures instead of continuing after an uncertain persistence state.
- Preserve per-agent fresh presence and HCK-only workload/capacity rechecks under the shared lock.
- Rotate exact workload ties by ticket ID so equal candidates do not always resolve to the lowest agent ID.
- Add automatic-dispatch transaction and fairness regression coverage to both CI workflows.

## 0.1.130 — HCK status re-entry and reopen capacity guards

- Reserve HCK-only capacity for every transition from a non-actionable state into open or in-progress, including awaiting_reply returning to active work.
- Fail closed when the HCK capacity lock/readers are unavailable or a workload query cannot be verified; keep the capacity lock through the status/reopen transaction.
- Require InnoDB for customer reopen-request and agent reopen-review transaction tables; fix the undefined authenticated requester ID used by the locked customer ownership recheck.
- Commit the customer reopen request and its audit row together, and verify the audit marker after an ambiguous commit.
- Make approved reopen fail closed without the HCK capacity lock, require a confirmed ticket update, and verify the reopen-decision audit row after an ambiguous commit.
- Harden assigned agent-created tickets and HelpCenter-to-HCK conversions against missing capacity helpers and workload-query failures; check conversion transaction start before creating the open ticket.
- Add regression coverage for status re-entry, customer ownership, approved reopen, conversions and automatic assignment admission.

## 0.1.129 — Atomic HCK agent reassignment and bulk assignment

- Route single-ticket and supervisor bulk reassignment through one shared per-ticket transaction.
- Hold the target agent's HCK-only capacity lock until ownership and the transfer audit row commit; recheck ticket status and HCK capacity under a row lock.
- Reject stale transfer requests when another request has already changed the ticket's assignee; keep merged tickets read-only and revalidate non-supervisor permissions.
- Require InnoDB for ticket and audit tables, verify durable markers after ambiguous commits, and perform Cloudflare mirroring, notifications and linked HelpCenter summary invalidation only after commit.
- Preserve bulk partial-success semantics while reporting capacity skips separately from database/concurrency failures.
- Add regression coverage to both validation and release workflows.

## 0.1.128 — Atomic HCK customer rating and reopen request

- Serialize customer feedback by locking the HCK ticket row and rechecking ticket ownership, terminal status, rating state and reopen window.
- Commit the rating row, ticket rating/closure fields, optional pending reopen request and audit row in one InnoDB transaction.
- Prevent concurrent duplicate ratings and duplicate pending reopen requests through the shared ticket-row serialization point.
- Verify persisted markers after an ambiguous commit response; enqueue Cloudflare mirrors and notify/synchronize only after commit.
- Preserve agent/supervisor approval for all customer reopen requests and add validation/release regression coverage.

## 0.1.127 — Race-safe HCK scheduled auto-close

- Recheck ticket status and inactivity cutoff under a row lock before automatically closing a candidate.
- Commit the closed status, system message and audit log in one InnoDB transaction; fail closed and log diagnostics if storage is not transaction-ready or any write fails.
- Queue Cloudflare mirrors, HelpCenter synchronization, closure notifications and assignment recovery only after commit confirmation.
- Add regression coverage to both validation and release workflows.

## 0.1.126 — Atomic HCK status transitions and selector recovery

- Commit HCK ticket status, resolution SLA outcome and status/SLA audit rows together; roll back when any required write fails.
- Lock and revalidate the ticket row before updating, and queue Cloudflare mirrors plus HelpCenter synchronization only after commit.
- Keep the generic status endpoint subject to its existing authorization rules; dedicated terminal-ticket reopen approval remains unchanged.
- Restore and re-enable the admin status selector after a failed request, with a refresh to recover server state.
- Add a regression test to both validation and release workflows.

## 0.1.125 — Update queue-claim regression for shared assignment mode

- Update the legacy human-handoff regression to recognize the optional third argument on `claim_queued_ticket()` while preserving existing two-argument callers.
- Assert that automatic dispatch delegates to the shared atomic claim writer in automatic mode and retains its distinct notification wording.
- Test-only follow-up; the runtime assignment implementation is unchanged from v0.1.124.

## 0.1.124 — Unify manual and automatic HelpCenter assignment writes

- Route the automatic dispatcher through the same transactional writer used by manual queue claims, eliminating its separate autocommit assignment + unchecked audit-message path.
- Preserve auto-assignment's prior system-message wording, pending-email wording, push title/body and notification deduplication key through an explicit assignment mode.
- Keep candidate selection/routing strategy unchanged; the shared writer now performs authoritative capacity, presence, cooldown and queue-row checks while holding the capacity lock through commit.
- Extend the Agent Desk audit test to prevent a second unsafe assignment implementation from returning.

## 0.1.123 — Correct live queue claim regression matching

- Match the actual newline between `insert_message()` flags and use the last capacity-lock release occurrence when checking that the lock remains held through commit.
- Test-only follow-up; v0.1.122 queue-claim implementation is unchanged.

## 0.1.122 — Make live queue claim and audit event atomic

- Hold the shared capacity lock through the assignment transaction and re-check online/cooldown state before committing.
- Lock and revalidate the unassigned queue row, update ownership, insert the system claim message inside the same transaction, and update `last_message_id` before commit.
- Roll back assignment and message sequence when the audit insert, cursor link or commit fails; publish the ticket-assigned realtime event and send push only after commit.
- Extend the agent controls audit regression to verify the transaction, row lock, audit message ordering and capacity-lock release.

## 0.1.121 — Harden HelpCenter agent claim/reopen interaction

- Disable the HelpCenter Claim/Reopen action immediately while its request is in flight, matching the HCK action's duplicate-submission guard.
- Catch failed requests, show the server/network error, and reload the selected ticket from the server so the button reflects current ownership/status.
- Restore the button's disabled state from its refreshed visibility and `data-can-claim` state, without re-enabling a button for a ticket the agent has switched away from.
- Extend the current agent controls regression to enforce this request lifecycle.

## 0.1.120 — Make closed-ticket reopen and audit-message write atomic

- Wrap the closed-ticket claim/reopen path in a database transaction and re-lock/re-check the ticket before changing ownership.
- Insert the system audit message inside the same transaction using `insert_message(..., update_ticket=false, publish_event=false)`, then persist the ticket's `last_message_id` before commit.
- Roll back the status/assignment change when the audit message, ticket cursor update or transaction commit fails; retain the per-agent HelpCenter capacity lock until commit.
- Extend the agent controls audit regression to cover transaction ordering and rollback protection.

## 0.1.119 — Correct HelpCenter persistence response regression

- Assert that the settings write-error branch emits `wp_send_json_error` before the success response, matching the actual PHP call structure.
- Remove an incorrect test assumption that the error function name appears after its message text.
- No HelpCenter or HCK runtime behavior changed in this test-only follow-up.

## 0.1.118 — Repair HelpCenter settings regression assertion

- Remove a duplicated, malformed assertion line from `test-hc-settings-persistence.php` so the persistence regression parses and runs correctly.
- No plugin runtime implementation changed in this test-only follow-up.

## 0.1.117 — Correct HelpCenter persistence regression literals

- Correct PHP test string quoting so source-code variable names are matched literally and are not interpolated by the test runtime.
- Keep the HelpCenter settings write/read-back behavior introduced in v0.1.116 unchanged.

## 0.1.116 — Verify HelpCenter configuration persistence

- Verify the HelpCenter settings table exists before any checkbox-reset or settings writes.
- Read back unchecked-checkbox resets and all ordinary settings after `HC_Core::update_setting()`; report affected keys through the AJAX error response if persistence cannot be confirmed.
- Keep the dedicated Ably key encryption/save handler unchanged.
- Add HelpCenter settings persistence regression checks and include them in validation and release workflows.

## 0.1.115 — Verify HCK configuration persistence

- Check that the HCK settings table exists before processing a settings save.
- Check insert/update return values and read back each saved setting before reporting success; database failures are written to the PHP error log and surfaced as settings warnings.
- Verify the separate HCK reopen-window WordPress option after saving.
- Extend HCK settings regression coverage for table checks, database write results and post-save read-back verification.

## 0.1.114 — Deep-link HCK settings to the HCK lifecycle workspace

- Route legacy HCK Email and Automation settings URLs to the HCK inner tab (`#email-hck`), not the outer Email workspace's default HelpCenter tab.
- Extend the native Operations regression to enforce the correct inner-tab destination.
- Preserve the two separate HCK forms and all existing settings and email handlers.

## 0.1.113 — Restore HCK lifecycle controls in Support Operations

- Render the HCK Automation & Lifecycle editor as its own settings form inside the HCK email/lifecycle workspace, followed by the separate HCK email-template form.
- Route legacy HCK automation settings URLs to the Email templates & lifecycle tab instead of the General settings tab.
- Extend native Operations configuration regression checks to verify both forms are included and the legacy redirect is correct.
- Keep HCK lifecycle values in the HCK settings store; HelpCenter configuration and customer-facing bot customization remain unchanged.

## 0.1.112 — Validate HCK lifecycle settings before persistence

- Move the reminder-before-auto-close cross-field validation to the start of the HCK settings save handler, before any settings are written.
- Calculate the effective configuration using submitted values plus currently saved values for fields omitted by partial forms.
- Reject invalid combinations with an explicit message confirming that no settings were changed.
- Add a regression test and include it in both CI validation and release packaging tests.

## 0.1.111 — Preserve independent HelpCenter and HCK agent capacity limits

- Remove the legacy mirror that copied HelpCenter's per-agent capacity JSON into HCK's `hck_agent_capacity` user meta whenever HelpCenter settings were saved.
- Keep HelpCenter per-agent capacity in its own settings map and HCK ticket capacity in its own user-meta value; saving one product's settings can no longer overwrite the other's limit.
- Extend the independent-product-capacity regression to inspect the HelpCenter settings AJAX handler and forbid cross-product writes.
- Existing HCK capacity values are left untouched; no capacity migration or production database writes are performed.

## 0.1.110 — Guard the optional HCK conversation-history view

- Verify the HCK history partial exists before including it inside Support Operations.
- Render a clear in-page warning when the optional HCK history view is missing, rather than emitting a PHP include warning.
- Extend admin-availability and document-structure regressions to cover the HCK history partial.
- Preserve HelpCenter history, HCK records, ticket permissions and transcript formats.

## 0.1.109 — Require transactional settings tables for assignment-policy saves

- Verify both HelpCenter and HCK settings-table storage engines before starting the shared assignment-policy transaction.
- Fail closed with a visible, logged diagnostic unless both settings tables use InnoDB; non-transactional engines can ignore rollback even when START TRANSACTION succeeds.
- Extend assignment-policy regression coverage to require the engine check before any setting writes.
- Preserve separate HelpCenter/HCK setting keys and existing ticket/customer workflows.

## 0.1.108 — Verify complete Support Operations workload-policy saves

- Add the missing read-back check for the HelpCenter agent cooldown value. A save can no longer report success when the cooldown setting failed to persist.
- Check the SQL results for both transaction start and commit, log database errors server-side, and return visible actionable errors instead of proceeding as though the transaction succeeded.
- Extend assignment-policy regression coverage for cooldown verification and transaction-control failures.
- Keep HelpCenter and HCK assignment settings separate; no queue records, customer UI or Bot Customization settings changed.

## 0.1.107 — Harden Support Operations optional HCK panel and document structure

- Guard the HCK SLA editor include by checking both the HCK admin path and the actual sla.php file. When it is unavailable, show an inline warning rather than attempting an invalid include; the rest of HelpCenter Operations remains available.
- Move the responsive Support Operations navigation stylesheet inside the document before </body> so no style markup is emitted after </html>.
- Add regression coverage for the optional SLA include and complete document closing structure.
- Preserve customer bot markup, Bot Customization settings, ticket records, and existing HelpCenter/HCK workflows.

## 0.1.106 — Serialize HCK cleanup by shared physical attachment object

- Add a deterministic advisory lock keyed to the canonical local file path or validated R2 object key, in addition to the existing per-attachment lock.
- Hold the shared-object lock across physical reference checks, storage deletion and attachment-row deletion so concurrent cleaners cannot both retain/delete based on stale cross-row counts.
- Make local reference checks compare normalized filenames across URL/host/query variants, and keep R2 key comparisons case-sensitive.
- Apply the same physical-object lock to attachment downloads and release it on normal and shutdown/error paths.
- Extend HCK attachment concurrency and download-integrity regression tests; preserve ticket permissions, attachment URLs, local mirror recovery, transcripts and customer bot UI.

## 0.1.105 — Protect active local staged uploads during cleanup

- Replace both age-only local staged-file sweeps with one durable-registry-aware cleanup routine.
- Preserve unexpired ready reservations and active uploading/sending/deleting leases; protect both registered stored names and stored paths.
- Fail closed when reservation cleanup or the active-reservation query fails, and restrict removal to old regular files canonically inside the private staging directory.
- Extend staged-upload concurrency regressions for registry ownership, lease protection and both cleanup entry points.
- Preserve upload limits, retry IDs, composer behaviour, ticket transcripts and customer bot UI.

## 0.1.104 — Initialize attachment cleanup lock state before early exits

- Initialize storage-lock state before the per-message retention recheck so a concurrent row deletion can safely take the existing finally cleanup path without an undefined-variable notice.
- Add a regression assertion that the lock state is initialized before the first row recheck.
- No attachment behavior, URLs, customer UI, storage configuration, or retention policy changes.

## 0.1.103 — Coordinate HelpCenter attachment reads with orphan cleanup

- Add a storage-reference advisory lock alongside the existing message lock. Downloads and retention now coordinate on the actual local path or R2 object key.
- Make the HelpCenter orphan sweep acquire that same lock before deleting a local file, including files whose message row has already disappeared.
- Canonicalize orphan candidates under the private storage root and reject symlinks before unlinking; a missing message row can no longer bypass the download lock.
- Extend attachment integrity regressions for download, retention and orphan-sweep lock sharing.
- Preserve attachment URLs, storage configuration, transcript records, customer chat UI and retention settings.

## 0.1.102 — Serialize attachment downloads against cleanup and revalidate access

- Add a shared per-attachment MySQL named lock to HCK downloads and orphan cleanup. Cleanup skips an attachment while an authorized download is reading or streaming it; every cleanup branch releases its lock.
- Add the same per-message lock to HelpCenter signed downloads and retention cleanup. Retention re-reads the current attachment reference and closed/archived eligibility under the lock before removing bytes.
- Recheck current ticket ownership/assignment, guest-session validity, message linkage and internal-note visibility after storage I/O and immediately before sending the response. Transfers or access changes during a slow storage read no longer rely only on the initial authorization snapshot.
- Register shutdown releases for downloads and hold locks through local streaming or completed R2 output. A busy lock fails safely with a retryable service response.
- Extend the attachment integrity regression suite to cover download/cleanup lock coordination, shutdown release and final authorization rechecks.
- No ticket schema, transcript format, customer bot frontend, selected bot theme, Bot Customization setting, or production storage configuration is changed. No production site or storage service was modified or live-tested.

## 0.1.101 — Attachment download integrity and safe R2 fallback

- HCK download now falls back to the local copy retained by R2 migration when an R2 read fails. The fallback accepts only the exact `hck-tickets/<filename>` key shape, validates the filename, rejects symlinks, and verifies the canonical private upload-directory boundary.
- The HCK fallback also compares the retained local file size to the attachment row before serving. R2 responses, local responses, and HelpCenter attachment downloads are checked against the recorded byte size when available; empty or mismatched objects fail closed.
- Both HCK and HelpCenter attachment responses explicitly send `Referrer-Policy: no-referrer`, while retaining their existing authorization, no-cache and `X-Content-Type-Options: nosniff` checks.
- Add `tests/test-attachment-download-integrity.mjs` to both validation and release workflows.
- No public upload directories, direct attachment links, ticket permissions, internal-note access rules, attachment schemas, retention settings or chatbot UI were changed.

## 0.1.100 — Atomic staged uploads, stable retries and exclusive send/cancel

- Replace the staged-file transient index as the limit authority with a durable `hc_ai_staged_uploads` registry. Unique `(scope_hash,scope_slot)` and `(scope_hash,client_upload_hash)` constraints bound staged files across tabs and PHP workers.
- Serialize only the short count-and-reserve critical section with a per-ticket/owner MySQL advisory lock. File bytes are written after the lock is released; a settings decrease counts all still-live rows before admitting new slots.
- Give each browser file selection a stable `client_upload_id`. Customer widget and Agent Desk retry network/timeouts/HTTP 409 using that same ID; the server returns the existing staged token rather than storing a second copy.
- Treat the database registry as the source of truth and transient records/indexes as rebuildable cache. Send and cancel can recover missing transient metadata from SQL.
- Use compare-and-set states (`uploading`, `ready`, `sending`, `deleting`) so only one request may send or cancel a staged token. Shutdown cleanup returns abandoned send claims to ready; expired upload/delete leases are reclaimable.
- Adopt active pre-v0.1.100 transient uploads into the new registry under the same reservation lock, while skipping expired/committed tokens and respecting the currently configured limit.
- Restore attachment chips after an unconfirmed attachment-only send or failed cancel, with an idempotent server cancel response after lost replies.
- Add regression coverage for atomic limits, duplicate reservation/retry, transient recovery, upgrade adoption, interrupted uploads, send/cancel exclusivity and both browser clients.
- Preserve existing customer bot markup/theme, Bot Customization settings, chat message rendering, attachment formats/limits and product ticket schemas.

## 0.1.99 — HelpCenter staged upload and orphan R2 lifecycle safety

- Replace the shared R2 staged-object option array with a durable per-object database tracker using a unique object hash, eliminating concurrent read/modify/write loss between simultaneous uploads.
- Register R2 stage objects before PUT, final attachment objects before finalization, and migration-created attachment objects before migration PUT. Process crashes cannot leave these new R2 writes untracked.
- Lease staged objects while a send is in progress. After a message commit, the committed HelpCenter/HCK row becomes authoritative; the cleaner checks both attachment tables and never deletes a referenced object.
- Fail closed when the reference query fails, retry stale cleanup claims after process crashes, and retain tracker rows when R2 deletion fails. HTTP 404 remains an idempotent successful delete.
- Use delete-then-untrack semantics for cancel/retry/success paths. Final R2 objects are untracked only after the message transaction commits; failed sends retain cleanup tracking.
- Apply the same tracking lifecycle to the legacy one-step HelpCenter upload endpoint and verify finalized R2 copies with read-back size/hash checks.
- Extend local staged-file mtimes during send so the scheduled two-hour sweep does not remove an actively processed upload.
- Import existing `hck_r2_staged_objects` option entries into the new table before retiring the old list; verify the physical tracker table even when its schema marker is already present, and preserve active leases on duplicate unleased registrations.
- Add a regression suite for concurrent-safe tracking, upload-before-track ordering, leases, reference-protected cleanup, retryable deletes and both staged/legacy send paths.
- No chatbot markup, customer bot theme, saved Bot Customization, ticket schema, transcript format or production setting is changed.

## 0.1.98 — HelpCenter legacy attachment reconciliation and migration safety

- Make HelpCenter downloads, retention and R2 migration use one canonical private-storage resolver for current uploads, plugin-era storage and theme-era storage.
- Resolve exact stored filesystem paths only inside a known private root. Filename-only legacy rows are accepted only when exactly one allowed storage root contains that filename; ambiguous duplicate basenames fail closed instead of serving, deleting or migrating the wrong customer's file.
- Reject unsafe R2 object references during HelpCenter attachment resolution when the R2 key validator is available.
- Stop R2 migration when a required table check, attachment batch read or remaining-row count query fails. Keep the migration completion marker unchanged, record the error, release the lock and schedule a retry rather than treating a database failure as an empty backlog.
- Reuse the canonical HelpCenter path resolver from R2 migration and verify local file size/hash reads before accepting a copy.
- Always remove temporary R2 attachment copies created for email delivery, including partial temp files and exceptions thrown by mail hooks.
- Add regression coverage for legacy-root containment, duplicate-basename ambiguity, canonical migration resolution, migration SQL failure handling and email temp-file cleanup.
- No chatbot markup, customer bot theme, saved Bot Customization, ticket schema, transcript format or production setting is changed.

## 0.1.97 — HelpCenter attachment retention and R2 migration integrity

- Make retention clear an attachment row only when its stored path still matches the exact local/R2 object that the cleanup pass removed. A concurrent migration can no longer replace the path and then have retention erase the newer R2 reference.
- Skip the local orphan-file sweep when the database query used to build its referenced-file set fails; a database outage must never look like an empty reference list.
- Make HelpCenter R2 migration use a unique object key per message, compare-and-set the original attachment path, remove only an unreferenced R2 object when a concurrent retention update wins, and refresh the hc_message Cloudflare mirror after a successful migration.
- Refresh the hck_attachment Cloudflare mirror after HCK attachment migration updates MySQL.
- Add regression coverage for signed download authorization, assigned-agent/session upload ownership, retention/migration races, fail-closed orphan cleanup and both Cloudflare mirror updates.
- No chatbot markup, customer bot theme, saved Bot Customization, ticket schema, transcript format or production setting is changed.

## 0.1.96 — Consolidated HCK attachment cleanup and R2 integrity

- Route the daily HCK orphan cleanup and administrator-triggered cleanup through the same lease-protected batch helper. This closes a race where scheduled maintenance could delete a staged upload while it was being linked to a message.
- Keep attachment rows when an R2/local deletion fails or a local path cannot be safely resolved; verify same-path references before deleting shared storage objects.
- Process cleanup in bounded batches and schedule continuation when older unlinked records remain.
- Validate R2 object keys before signing requests, rejecting absolute paths, traversal segments, control characters and keys beyond the S3-compatible 1,024-byte limit.
- Make R2 migration use the canonical private-path resolver and skip/recheck attachment rows whose cleanup lease is active.
- Preserve existing ticket-level customer, guest-session and staff attachment authorization; no chatbot frontend, Bot Customization, ticket/transcript format or production setting is changed.
- Add regression assertions for the shared cleanup path, scheduled maintenance, staged upload claims and R2 migration/path validation.

## 0.1.95 — Race-safe attachment cleanup and durable mirror recovery

- Add a per-attachment cleanup state/token/lease so old unlinked uploads are atomically claimed before physical deletion; new-ticket and existing-ticket upload linking cannot claim a row during cleanup.
- Recover abandoned cleanup leases after a process crash, preserve shared objects, keep failed deletions retryable, and block downloads while an orphan is being removed.
- Enqueue a D1 tombstone after an attachment row is deleted from MySQL; treat an already-missing R2 object as an idempotent successful delete.
- Disable D1 reads when a durable mirror snapshot/tombstone cannot be enqueued, convert a missing source row to a tombstone and force MySQL fallback when outbox-state queries fail.
- Retry outbox reads/mark-sent failures rather than reporting a false empty queue or silently losing retry scheduling.
- Keep cleanup tokens and lease fields out of Cloudflare attachment payloads; expand attachment and outbox regression checks.

## 0.1.94 — Safe HCK merge and reopen transaction boundaries

- Fail closed when HCK merge/reopen transactions cannot start or required database reads fail; never treat a failed query as an empty ticket history or an absent reopen request.
- Recheck ticket identity, ownership, merge state, reopen eligibility and pending-request state under row locks before writing.
- Verify durable ticket/request/message markers after an ambiguous COMMIT response before reporting success or sending notifications.
- Move HCK reopen audit and Cloudflare mirror writes until after the underlying transaction is confirmed committed.
- Add dedicated regression coverage for merge, customer reopen requests and agent reopen reviews in both validation and release workflows.

## 0.1.93 — HCK permission boundaries and independent reopen capacity

- Keep merged HCK tickets immutable across status changes, customer-level notes, and internal-note edits/deletes.
- Use the canonical supervisor policy when authorizing customer-level internal notes, including HelpCenter support managers.
- Keep generic status changes assigned-agent-only; terminal tickets continue to use the explicit customer reopen-request review workflow.
- Evaluate an approved HCK reopen against HCK ticket workload/capacity only, rather than incorrectly including HelpCenter conversations.
- Report failed priority writes accurately and avoid recording audit/mirror events for no-op priority updates.
- Add HCK permission, merged-ticket, reopen-capacity and write-failure regression coverage to both validation and release workflows.

## 0.1.92 — Safe cleanup after ambiguous database commits

- Check the attachment table before deleting a newly-created local/R2 upload on rollback; if a durable row still references the file, preserve the object rather than risk breaking a committed attachment.
- Keep the existing explicit rollback cleanup for new ticket/reply uploads and log physical cleanup failures.
- Update the agent profile upload regression to recognize the stricter rollback-path helper signature and reply call.
- Extend the rollback regression to cover ambiguous COMMIT responses.

## 0.1.91 — Rollback cleanup for ticket attachments

- Track newly created local/R2 uploads across HCK ticket/reply transactions and remove them if the subsequent ticket status update or database commit fails.
- Keep pre-staged uploads intact when a later create/reply request fails; only files newly moved during the failed transaction are removed.
- Log failed local or R2 physical cleanup so residual objects are diagnosable.
- Fix the Cloudflare outbox regression test's function-boundary anchors.
- Add a dedicated regression for local/R2 rollback cleanup.

## 0.1.89 — HCK customer OTP abuse protection

- Add a per-email ceiling of six sign-in code requests per ten minutes, in addition to the existing one-per-minute email/IP cooldown.
- Use keyed HMAC digests for both OTP rate identities; do not expose raw email or IP values in transient names.
- Apply the email ceiling before looking up the WordPress account, preserving the neutral response that prevents account enumeration.
- Keep the existing one-time code expiry and five failed verification-attempt limit.
- Add a regression test to both validation and release workflows.

## 0.1.88 — HCK transcript polling protection

- Rate-limit HCK incremental transcript polling to 120 requests per minute per authorized viewer/ticket.
- Verify ticket/guest-session access before counting a poll and enforce the limit before transcript reads.
- Key transient identities with the WordPress auth salt; do not expose guest tokens or user IDs in transient names.
- Keep the limit above normal 1.8-second realtime-fallback polling, including multiple browser tabs.
- Add a dedicated HCK poll access/rate-limit regression test to validation and release workflows.

## 0.1.87 — Contact email template guidance

- Update the HelpCenter contact email-template editor to explain the new secure attachment placeholder behaviour.
- Clarify that `{attachment_link}` should be used as a standalone body item and now renders a receipt notice, not a public download URL.
- Replace the editor's public sample attachment URL with a secure-receipt preview string.
- Add a regression check to prevent the template UI from reintroducing public attachment URLs.

## 0.1.86 — Public search and contact attachment privacy

- Add per-browser throttling to public HelpCenter live search and retain a high shared-network ceiling for Cloudflare/NAT visitors.
- Store a random, HttpOnly, SameSite=Lax visitor token; only keyed digests are used in transient rate-limit keys.
- Keep contact-form attachments in a site-specific private system-temp directory outside the web root, with restrictive directory/file permissions and shutdown cleanup.
- Attach validated contact uploads directly to the admin notification email and remove public WordPress uploads URLs from customer/admin email templates.
- Add regression coverage for search throttling and private contact attachment handling.

## 0.1.85 — Security and reliability audit fixes

- Repair the truncated combined-plugin bootstrap and keep the plugin header and runtime version aligned.
- Make AI conversation-history fallback work with the visitor identity hash, and serialize first-conversation creation so parallel first messages converge on one session.
- Restrict HCK attachment downloads to the ticket's authorized owner/agent/supervisor; keep unattached uploads uploader-only and verify message-to-ticket linkage.
- Fix HCK local attachment path boundary checks and make orphan cleanup cover ticket-bound uploads and R2 objects without deleting rows when object deletion fails.
- Reject customer uploads for merged, closed or resolved HCK tickets; roll back unregistered R2 objects.
- Throttle public contact submissions and search-click analytics; validate contact attachments using server-side file type checks and image/PDF signatures.
- Remove runtime attachment images from the current source tree, ignore all runtime attachment contents, and make CI reject future customer uploads in the repository.
- Run the new AI, HCK attachment, contact-form and analytics regression tests in both validation and release workflows.
- Retire the unbound legacy HCK upload action while preserving ticket-bound customer and Agent Desk upload flows.
- Serialize helpful votes, store keyed visitor digests for new votes, and retain legacy duplicate checks during transition.
- Serialize identical contact-form submissions to prevent duplicate mail under concurrent requests.
- Scope strict chatbot rate limits to visitor identity and make the network-wide ceiling tolerant of shared Cloudflare/NAT egress.
- Ensure the release workflow runs whenever test files change.
- Preserve the existing customer bot design/customization, ticket tables, transcripts, agent assignment rules, Cloudflare/Ably integrations and existing customer-facing UI.

## 0.1.84 — Release sync and bootstrap hardening

- Bumped the plugin header, internal platform version, changelog, and release workflow notes in sync for the next GitHub release.
- Kept the HCK loader constant guard and existing Support Operations bootstrap protections intact.
- Preserved ticket, transcript, customer chat, assignment, and Bot Customization data paths.

## 0.1.83 — Guard Support Operations against legacy path collisions

- Validate pre-existing HelpCenter filesystem path constants against the combined plugin directory before rendering Support Operations.
- Stop safely with HTTP 503 and administrator-only path details when an old theme/plugin bootstrap points HelpCenter templates at another directory.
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