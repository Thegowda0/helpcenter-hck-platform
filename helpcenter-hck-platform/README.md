# HelpCenter + HCK Support Platform — standalone plugin

This package moves the HelpCenter and HCK Ticket system out of the Elessi child theme and into a standalone WordPress plugin.

## Preserved behaviour

- HelpCenter routes remain `/helpcenter/`, `/helpcenter/admin/`, `/support-agent/`, and the existing article/search/workspace routes.
- HCK customer and agent/admin routes remain under `/ticket/`.
- The existing HelpCenter and HCK standalone wrappers remain responsible for rendering their own complete HTML, CSS, JavaScript, navigation and responsive layout.
- The HelpCenter and HCK codebases retain separate database tables, transcript formats, customer flows, permissions and access checks.
- Existing Ably realtime integration and Cloudflare archive/storage integration are retained.
- The existing WooCommerce My Account Support Tickets endpoint and HCK admin-bar shortcuts are moved into the plugin integration layer.

## Important migration notes

1. Do not activate this plugin while the old HelpCenter/HCK code is still being loaded from the child-theme `functions.php`. Use the supplied cleaned `functions.php` once, or remove the support-only loader/integration blocks identified in `MIGRATION.md`.
2. Your current Nginx server must deny direct HTTP access to both `/wp-content/uploads/helpcenter-private/` and `/wp-content/uploads/hck-tickets/` before attachments are served. Add the location blocks from `MIGRATION.md` or `docs/nginx-private-attachments.conf`, then run `nginx -t` and reload Nginx. Apache protection files are generated automatically; Nginx does not read `.htaccess`.
3. Keep the old theme `helpcenter/` and `hck-ticket/` folders backed up until the new plugin has passed live tests. The plugin retains fallback reads for old HelpCenter attachment files in the former theme folder and existing uploads-private storage.
4. Activate the plugin after the theme support loaders are removed. Activation registers the existing rewrite routes and flushes rewrite rules.
5. Deactivation does not delete support tables, ticket transcripts, articles, settings, or attachment data.

## Runtime requirements

- WordPress 6.4+
- PHP 8.2+
- Existing site database and WordPress user accounts
- Ably and Cloudflare credentials remain in WordPress settings; no secrets are included in this package.

## GitHub updates

Starting with version 0.1.1, the plugin checks the public GitHub repository `Thegowda0/helpcenter-hck-platform` for the latest published stable release. WordPress displays available releases through its normal Plugins and Dashboard Updates screens.

- The updater is built into the plugin; no separate updater plugin or GitHub token is required for this public repository.
- The Tools → HelpCenter Platform Updates page allows administrators to turn automatic installation of stable releases on or off (enabled by default).
- Each release must include both `helpcenter-hck-platform-VERSION.zip` and its `.sha256` sidecar file.
- The updater verifies SHA-256 before WordPress unpacks the ZIP. If the checksum is absent or does not match, the update is blocked.
- The updater reads published releases only; a commit or an uploaded file alone does not update the site.
- The GitHub Actions release workflow validates the plugin, builds the install ZIP, generates its SHA-256 sidecar, and publishes a stable GitHub Release.
- A plugin version-header change starts the release workflow only after it reaches `main`. Pull requests and development branches run validation and build candidate artifacts but do not publish a stable release.
- A separate validation workflow runs on development-branch pushes and pull requests. It checks PHP/JavaScript syntax, the Cloudflare Worker TOML, and the shared-workload regression tests.

## Shared agent workload

- One configured capacity is shared by active HelpCenter conversations and active HCK tickets. The HelpCenter and HCK tables, queues, transcripts, routes and customer workflows remain separate.
- Assignment, claiming, transfer, restore/reopen, manual HCK assignment, bulk assignment, agent-created HCK tickets and HelpCenter-to-HCK conversion all use the same capacity check.
- Per-agent MySQL named locks serialize capacity checks and assignment writes so concurrent assignments from either product do not independently overfill the same agent.
- Existing explicit HelpCenter capacity settings take precedence. Where no HelpCenter setting exists, the HCK per-user capacity is used. Unconfigured HelpCenter agents retain a one-conversation default; HCK-only staff retain a 15-ticket planning default.
- Agent workload indicators show the combined total. Product-specific ticket lists, queues and team analytics remain scoped to their own product.
- If either workload table is unavailable or its count query fails, new assignments fail closed rather than assuming capacity is available.

## Cloudflare live-data mirror and transcript-read pilot

The Cloudflare integration now has two distinct layers:

1. **Provisioning and private file storage.** The existing Worker, D1, R2, primary Queue and dead-letter Queue are provisioned and health-checked from HCK Settings → Cloudflare Infrastructure. The separate HCK Settings → R2 File Storage page controls whether new attachments are stored in R2. Provisioning the bucket does not silently change the attachment destination.
2. **Live-data shadow migration.** The plugin can copy existing HelpCenter and HCK records into D1 and mirror later changes through a durable MySQL outbox. The source tables remain intact and authoritative during this phase. WordPress users, roles, capabilities, passwords, agent identity and availability stay in WordPress.

The mirrored record types include HelpCenter categories, articles, FAQs, AI conversations/messages, human-support conversations/messages and revisions, plus HCK tickets, messages, attachment metadata, audit logs, ratings and private customer notes. HelpCenter article-category membership is included in the article snapshot. Permanent deletions and retention cleanups use revision-ordered tombstones so a late old upsert cannot resurrect a deleted record.

### What reads use Cloudflare today

After the backfill is complete and the parity check passes, an administrator can enable the reversible **agent transcript-read pilot**. It offloads the transcript-page queries for the HelpCenter Agent Desk and HCK agent ticket view to D1. The normal WordPress permission checks still run first. If the Worker is unavailable, or that ticket has a pending/failed mirror event, the request automatically uses MySQL instead.

This is deliberately **not a full database cutover**. Customer ticket pages, the chatbot's AI context/history reads, article/search queries, most dashboard analytics and WordPress account/agent lookups still use their existing WordPress paths. New customer/agent writes still commit in MySQL first and are copied to D1 asynchronously. The outbox adds a small MySQL write during this shadow phase, so it is not accurate to claim that this phase eliminates MySQL load. It reduces the selected agent-transcript read load after the pilot is enabled while preserving a live rollback route.

### Safe connection and migration sequence

1. Install the latest plugin release using the normal WordPress updater.
2. Open **HCK → Settings → Cloudflare Infrastructure**. Enter the Cloudflare Account ID, a scoped Cloudflare API token, and keep the existing resource names if they are already provisioned (hck-ticket-db, hck-ticket-archive, hck-ticket-archive-queue, hck-support-archive-dlq, hck-cloudflare-api). Save the connection.
3. Click **Verify, provision and deploy Worker**, then run **Test Worker / D1 / R2 / Queue**. The setup reuses matching resources; it does not delete existing tables or files.
4. Click **Start / resume shadow migration**. Backfill runs in bounded batches and resumes from its saved cursor. Keep WordPress cron/server cron reliably running so backfill and outbox jobs continue.
5. When the migration state is complete, click **Flush pending updates**, then **Verify counts + sample checksums**. The check compares per-type row counts, samples the latest three source payloads per type for SHA-256 equality, and requires no pending or failed outbox rows. This is a strong rollout gate, but not a full hash of every record.
6. Only after verification passes, click **Enable D1 transcript reads**. To roll back, click **Revert transcript reads to MySQL**. The mirror continues to receive updates while the pilot runs.

Do not delete WordPress/MySQL data, disable the WordPress database, or change the attachment destination merely because provisioning succeeded. Do not paste Cloudflare API tokens or Worker secrets into chats, GitHub source, or browser JavaScript; they are saved encrypted/secret-side by the plugin.

### Performance scope and next steps

The shadow phase still writes to MySQL, so it does not remove MySQL writes or eliminate server load. Once parity is verified and the read pilot is enabled, D1 serves the guarded HelpCenter Agent Desk and HCK agent transcript pages, HCK incremental transcript polling, and the AI handoff-history reads tied to the exact authorized ticket conversation. Customer/agent identity and permissions remain checked in WordPress before a D1 read. Requests with pending/failed outbox updates or Worker errors fall back to MySQL.

D1 bookmarks are opaque consistency tokens; the plugin does not compare them lexicographically. D1 writes are serialized across outbox/backfill workers while the returned bookmark is persisted. Transcript reads continue from the last confirmed write bookmark and cannot replace it with a late read response. Large AI handoff histories are fetched in bounded 200-row D1 pages; any failed page causes a complete MySQL fallback rather than returning a partial history.

Bigger reductions require separately migrating and validating customer ticket/detail rendering, knowledge-base article/category/search reads, AI provider context reads, and direct-to-R2 attachment uploads, then making Cloudflare authoritative for those data paths. Those are not switched on by this release.

During automatic provisioning, the plugin requests D1 read replication mode `auto` on the existing database and reads the setting back. This requires Cloudflare D1 Write/Edit permission; if the token lacks that permission, infrastructure provisioning can complete on the primary and the admin page shows a replication warning. D1 replicas are asynchronous and serve reads only; writes remain on the primary. The Worker uses D1 Sessions: writes start from `first-primary`, return a bookmark, and later transcript reads continue from the last bookmark. Cloudflare documents that this is required for sequentially consistent replica reads. The admin page reports whether the latest tested transcript request was served by the primary or a replica region. Do not assume reads are already faster just because replication mode is enabled; verify the reported route under actual production traffic.

## Validation boundaries

The development workflow checks plugin PHP and JavaScript syntax, the Worker TOML, shared-agent workload regression tests, D1 tombstone ordering, bookmark propagation and Worker API behavior. It does not replace a real-account Cloudflare provisioning test, full-row migration audit, WordPress permission review, real database concurrency testing, or end-to-end browser/email/Ably testing. Production Cloudflare provisioning and portal end-to-end behaviour must still be tested on the connected site before enabling D1 reads.
