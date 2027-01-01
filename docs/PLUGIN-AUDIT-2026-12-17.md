## Follow-up audit update — 17 December 2026 (plugin 0.1.133)

- The Agent Directory path committed the offline/forced-out presence state before releasing tickets, but destroyed WordPress sessions only after release succeeded. A release transaction failure could therefore leave the target account authenticated even though its presence row said forced out. The shared force-logout operation now invalidates sessions and publishes offline presence immediately after the safe availability transition, before ticket release.
- The older `hc_ai_support_force_logout` AJAX endpoint bypassed the cross-product release helper. It only unassigned HelpCenter conversations using individual unchecked writes and never returned HCK tickets. It now delegates to the same shared operation as the Agent Directory and deletion paths.
- Agent Desk authorization previously checked role/capability and nonce but did not recheck the durable forced-logout marker. It now rejects requests from a forced-out agent even if a previously issued request is already in flight. Availability transitions also re-read the marker under the WordPress user-row lock and reject stale self-service transitions; a new login or explicit administrator availability action is required to clear forced logout.
- Cross-product release previously used `hck_add_log()`, which does not report insert failure, inside the outer transaction. This could release an HCK ticket without a durable HCK audit row. It now inserts and checks each HCK audit record directly within the ticket transaction; Cloudflare log mirroring is scheduled only after the transaction is confirmed committed.
- The release helper previously treated a failed HCK table-discovery query as if the optional HCK table did not exist and assumed all relevant tables support rollback. It now distinguishes discovery errors, requires InnoDB for the involved HelpCenter ticket/message tables and (when installed) HCK ticket/log tables, and fails before mutation otherwise.
- Ambiguous COMMIT results are verified using the durable unassigned ticket plus matching HelpCenter system message or HCK audit row. Queue dispatch, realtime notifications and external mirrors occur only after commit confirmation.
- Bulk deletion previously removed the standalone presence row before calling `wp_delete_user`. If WordPress rejected deletion, the remaining account could lose the force-out marker. The marker is now retained unless WordPress confirms deletion; failed release/deletion leaves the account blocked and available for an administrator retry.
- Automated regressions validate source contracts and error-path ordering. CI is not a live database/concurrency simulation; no production deployment was made.

## Follow-up audit update — 17 December 2026 (plugin 0.1.132)

- HelpCenter's online readers queried is_available and heartbeat age but did not also require force_logged_out=0. HCK already treated that flag as authoritative. HelpCenter now uses the same explicit filter, and query errors are treated as offline/unverified rather than silently eligible.
- The HelpCenter cooldown helper previously mapped a failed database read or malformed timestamp to "not in cooldown". It now has a clear/active/unavailable state; unavailable is fail-closed for assignment, and the supervisor snapshot reports the blocker as unverified workload.
- The agent portal's presence endpoint reported the stored is_available flag without checking the stored last_seen age, so a stale row could continue to look Available in the agent UI after heartbeats stopped. It now uses the existing timezone-aware 35-second freshness helper, reports database heartbeat-write failures, and returns offline for stale/forced-out presence.
- The portal sends a heartbeat every 10 seconds. HelpCenter retains its established low-cost recovery path: the heartbeat probes for an unassigned actionable ticket and invokes the HelpCenter dispatcher only when a waiting row exists, instead of repeatedly running the full dispatcher against an empty queue. An explicit Available transition wakes both product dispatchers; HCK's minute recovery still covers missed events/cooldown expiry.
- Supervisor directory availability changes previously dispatched HelpCenter only. They now publish the shared presence change and wake both separate product queues.
- HelpCenter's transactional manual-claim method treated the cross-product capacity lock as optional, and the legacy Accept endpoint used a separate direct UPDATE plus post-write message insert. The common claim path now requires the shared lock, checks availability/cooldown again after ticket row lock, and the legacy endpoint delegates to that writer.
- Automated source regressions cover the above paths. This is source/CI validation; no live database, browser heartbeat outage, or cross-process concurrency test was performed, and no production deployment was made.

## Follow-up audit update — 17 December 2026 (plugin 0.1.131)

- The automatic HCK dispatcher used a conditional UPDATE and the shared per-agent capacity lock, but released the lock immediately after the ticket update and wrote the auto_assigned history row afterwards through hck_add_log(). A failed history insert could therefore leave a durable assignment without its matching audit event.
- The dispatcher now checks the ticket and audit table engines once per run, locks each queue ticket with FOR UPDATE, rechecks that it remains unmerged/unassigned/actionable, refreshes online presence and HCK workload under the agent lock, and commits ticket ownership plus the auto_assigned log in one transaction.
- The named capacity lock is retained until commit confirmation. When COMMIT returns an ambiguous failure, both ticket assignee columns and the exact audit marker are verified before the dispatcher reports the assignment or queues mirrors/notifications. Uncertain persistence errors stop the current run safely.
- Exact workload ties previously fell through to a fixed ascending agent-ID order. They now use a per-ticket rotation rank after existing workload/capacity/performance policy comparisons; the primary routing strategy and HCK-only capacity remain unchanged.
- Added source-contract regression coverage for lock/transaction ordering, stale queue-row rejection, atomic audit persistence, ambiguous-commit verification, post-commit side effects and fair tie-breaking. No live tickets or production rows were changed; this is source/CI validation, not a live-site concurrency test.

## Follow-up audit update — 17 December 2026 (plugin 0.1.130)

- The generic HCK status handler only reserved HCK capacity when the original status was resolved or closed. Since awaiting_reply is intentionally excluded from workload, an agent could return a waiting ticket to open/in_progress without a capacity admission check. Admission now applies to every transition from a non-consuming state into an actionable state.
- The status handler and approved reopen path previously treated capacity-lock helpers as optional in assigned-agent cases. Agent-created tickets and HelpCenter-to-HCK conversion also skipped admission when those helpers were unavailable. Assigned admission now fails closed, distinguishes an unreadable workload from a full capacity, and retains the lock until the relevant transaction finishes.
- The customer reopen-request handler referenced $requester_id after its row lock without defining it. It now captures the authenticated requester before the transaction and uses the same identity for the locked ownership recheck and request row.
- Customer reopen request + audit now commit together; ambiguous commit verification checks both records. Agent reopen review verifies InnoDB for all mutated tables, requires the capacity lock for assigned approvals, treats update/read failures as errors, and verifies the audit log as part of ambiguous-commit confirmation.
- Added test-hck-reopen-capacity-guards.mjs to both workflows and updated the phase-2 transaction regression. No live tickets or production data were changed; this is source/CI validation, not a live-site concurrency test.

## Follow-up audit update — 17 December 2026 (plugin 0.1.129)

- The single-ticket HCK transfer path released the target agent's named capacity lock immediately after the ticket update, before confirming the transfer audit row. Ticket ownership and the HCK transfer log were separate autocommit writes, so an audit failure could leave a successful-looking transfer without history.
- The supervisor bulk path repeated the same unsafe sequence for every selected ticket and did not separately report persistence/concurrency failures.
- Added a shared per-ticket writer for both routes. It holds the target HCK capacity lock through commit, requires InnoDB for both tables, locks/rechecks the ticket row, rejects stale assignee snapshots, revalidates ordinary-agent authorization, checks the HCK-only capacity after locking, and commits the assignee columns with the transfer log.
- Cloudflare mirror enqueue, agent notification, AI summary invalidation, linked HelpCenter summary invalidation and dispatcher recovery occur after commit. Bulk keeps per-ticket partial-success behavior and now exposes failed counts separately from capacity skips.
- Added a Node source-contract regression to both workflows. No live tickets or production database rows were changed; this is source/CI validation, not a live-site concurrency test.

## Follow-up audit update — 17 December 2026 (plugin 0.1.125)

- v0.1.124 CI exposed an older human-handoff test that matched the exact former two-argument `claim_queued_ticket()` signature. The production method now has an optional third `$manual_claim=true` argument, so existing two-argument callers remain valid but the exact-string test was obsolete.
- Updated both legacy signature matchers and added explicit assertions for automatic dispatch delegating to the shared writer in automatic mode while retaining its distinct push wording.
- No runtime source changed in this follow-up. The v0.1.124 implementation remains unvalidated until v0.1.125 passes CI.

## Follow-up audit update — 17 December 2026 (plugin 0.1.124)

- Follow-up review found `assign_available_agent()` still implemented automatic assignment separately from manual `claim_queued_ticket()`: it updated ownership, released the capacity lock and then inserted an unchecked system message. A database error could assign a ticket without an audit event, and realtime was published with message ID 0.
- Automatic dispatch now delegates the write to the transactional `claim_queued_ticket()` path. Its `$manual_claim=false` mode preserves the original automatic-assignment system message (including pending-email wording), push title/body and idempotency key. Candidate selection/routing performance logic remains unchanged.
- The common path locks/revalidates the ticket, commits owner + message + cursor together, holds the shared capacity lock until commit, and publishes realtime/push only afterwards.
- Extended `test-v0166-agent-controls-audit.php`. No production queues or agent settings were changed.

## Follow-up audit update — 17 December 2026 (plugin 0.1.123)

- Corrected two brittle assertions in the live queue claim regression: PHP single-quoted `\n` was a literal backslash-n rather than a newline, and the first capacity-lock release belonged to an expected error branch.
- The regression now matches a real line break and checks the final lock release is after the commit statement.
- No runtime source changed; both workflows must validate v0.1.123 before release.

## Follow-up audit update — 17 December 2026 (plugin 0.1.122)

- `HC_Live_Support::claim_queued_ticket()` previously updated the unassigned ticket and released the shared capacity lock before calling `insert_message()` in a separate transaction. It did not check the message ID, so a failed audit-message insert could still return a successful claim and publish `ticket.assigned` with message ID 0.
- The claim now starts a transaction after capacity admission, re-locks/revalidates the queue row, rechecks agent presence/cooldown, conditionally assigns the ticket, inserts the system audit message with `update_ticket=false` and `publish_event=false`, updates the ticket cursor, and commits.
- All failure paths roll back and release the capacity lock. Realtime publication and push notification occur only after the transaction commits.
- Extended `test-v0166-agent-controls-audit.php`. No production queues, tickets, agent limits or database rows were touched.

## Follow-up audit update — 17 December 2026 (plugin 0.1.121)

- The HelpCenter Claim/Reopen click handler issued an asynchronous request without disabling the button, catching transport exceptions or restoring the server-authoritative state after failure. The HCK equivalent already used a guarded request flow.
- The HelpCenter action now disables immediately, catches errors, refreshes the currently selected ticket on failure, and re-enables only when the refreshed button remains visible and claimable for the same ticket.
- Extended `test-v0166-agent-controls-audit.php`. No ticket ownership rules or data were changed.

## Follow-up audit update — 17 December 2026 (plugin 0.1.120)

- Closed-ticket reopen previously updated assignment/status in autocommit mode, released the capacity lock, and only afterward inserted the system audit message. If message insertion failed, the ticket remained reopened without its audit event.
- Reopen now begins a transaction, locks and re-checks the closed ticket and original closer, updates assignment/status, writes the audit message within the same transaction, updates `last_message_id`, and only then commits. All failure paths roll back and release the capacity lock; the lock is retained until commit on success.
- The audit message is inserted with `update_ticket=false` to avoid a nested transaction; its event is published only after commit.
- Extended `test-v0166-agent-controls-audit.php`. No production ticket data or live database was changed.

## Follow-up audit update — 17 December 2026 (plugin 0.1.119)

- v0.1.118 CI passed PHP lint but the new regression still failed because it searched for `wp_send_json_error` after its message argument. In the PHP call, the function name necessarily precedes the argument text.
- Rewrote the regression to locate the `$settings_write_errors` branch, require `wp_send_json_error` within that branch, and assert that it occurs before `wp_send_json_success`.
- Test-only follow-up; the HelpCenter settings persistence implementation is unchanged. Re-validation is required.

## Follow-up audit update — 17 December 2026 (plugin 0.1.118)

- Corrected the v0.1.117 regression fix after its CI run identified a duplicated malformed assertion line in `test-hc-settings-persistence.php`.
- This release changes only the test file and version/changelog metadata; the settings persistence implementation remains the v0.1.116 change.
- Awaiting the v0.1.118 validation and packaging result before calling the HelpCenter persistence work release-ready.

## Follow-up audit update — 17 December 2026 (plugin 0.1.117)

- Corrected three PHP regression-test string literals that would otherwise interpolate `$checkbox_key`, `$key`, and `$saved_checkbox` inside double-quoted expected-source strings.
- No production implementation changed in this follow-up; validation must be judged on v0.1.117 and later runs, not the superseded v0.1.116 attempt.

## Follow-up audit update — 17 December 2026 (plugin 0.1.116)

- The HelpCenter settings AJAX handler used `HC_Core::update_setting()` without checking its database result or confirming that the requested value was stored. It then returned a success response even if an insert/update had failed.
- Added an early `hc_settings` existence check. After normal settings writes and automatic unchecked-checkbox resets, the handler now reads the values back directly from MySQL and tracks any write/read-back failures. The response reports the affected setting keys rather than claiming success.
- The special Ably key encryption path remains unchanged and still uses `HC_Realtime::save_api_key()`.
- Added `test-hc-settings-persistence.php`; production settings and database rows were not touched.

## Follow-up audit update — 17 December 2026 (plugin 0.1.115)

- The HCK settings handler previously ignored `$wpdb->update()` and `$wpdb->insert()` results and did not read settings back. A database error could therefore be reported as `Settings saved`.
- Added a settings-table existence check before writes, explicit insert/update error handling, and persisted-value verification for every submitted HCK setting. Failures now enter the handler's existing `Saved with warnings` response and are logged server-side.
- The separate `hck_reopen_window_days` WordPress option is also read back and checked.
- Extended `test-hck-settings-validation.php`; no production settings or data were touched.

## Follow-up audit update — 17 December 2026 (plugin 0.1.114)

- Follow-up review of the v0.1.113 routing change found that `#email` opens the outer Email workspace but defaults its inner selector to HelpCenter emails. Legacy HCK email/automation links therefore needed to land on `#email-hck` to reveal the HCK controls.
- Updated the legacy redirect to use the nested HCK tab and extended the existing regression assertion.
- No settings values or production data were changed.

## Follow-up audit update — 17 December 2026 (plugin 0.1.113)

- Found that the Support Operations lifecycle panel included only the HCK email view (`section=email`). The auto-close/reminder controls live in the separate HCK `section=automation` view, which was never included in the consolidated panel. The old HCK automation URL also redirected to General, so the lifecycle controls were effectively unreachable from the admin workspace.
- Updated the HCK email/lifecycle partial to render two distinct forms: Automation & Lifecycle first, HCK Email Notifications/Templates second. Updated the legacy automation redirect to open the lifecycle tab.
- Extended `test-native-operations-configuration.php` to assert both partials and the redirect.
- No HCK configuration values or production data were changed by the source update.

## Follow-up audit update — 17 December 2026 (plugin 0.1.112)

- Confirmed a data-integrity bug in `hck_ajax_save_settings()`: the reminder-before-auto-close rule ran after the setting loop. The handler could return an error while leaving the invalid automation values saved.
- Moved cross-field validation before all writes. It evaluates values from the current request together with existing saved values for any omitted fields, preserving partial-form saves.
- Rejected combinations now return an explicit message that no settings were changed. Added `test-hck-settings-validation.php` to prevent the post-write validation regression.
- No live HCK settings or production database rows were changed.

## Follow-up audit update — 17 December 2026 (plugin 0.1.111)

- A stale compatibility block in `HC_Ajax::save_settings()` copied `hc_ai_support_agent_capacity_json` entries into `hck_agent_capacity` user meta. This contradicted the separate capacity readers: HelpCenter uses its dedicated JSON map, while HCK uses its own per-agent user-meta value.
- Removed that cross-product write. HelpCenter settings saves now leave HCK capacity untouched.
- Extended `test-v0175-independent-product-capacity.php` to inspect the actual HelpCenter AJAX save handler, because the previous independent-capacity regression did not read that file and therefore missed the coupling.
- Existing HCK user-meta capacity values were not changed or migrated. No production database was queried or modified.

## Follow-up audit update — 17 December 2026 (plugin 0.1.110)

- Found one remaining optional HCK template include in Support Operations that checked only whether `HCK_ADMIN` was defined, not whether `operations/history-hck.php` existed.
- Added an `is_file()` guard and a visible warning fallback. The HCK history panel can no longer emit an include warning solely because that optional view file is missing.
- Added the HCK history path to the admin-availability regression and extended the document-structure check.
- No customer bot markup, ticket data, transcript records or production files were changed.

## Follow-up audit update — 17 December 2026 (plugin 0.1.109)

- The assignment-policy save uses one transaction across `hc_settings` and `hck_ticket_settings`, but neither table schema explicitly forces a transactional engine. MySQL can accept `START TRANSACTION` while writes to a MyISAM table remain non-transactional, so a later rollback would not undo those partial writes.
- Added a runtime `SHOW TABLE STATUS` check. The save now proceeds only when both settings tables report InnoDB; otherwise it logs the detected engines and returns a visible error before changing either setting store.
- Extended assignment-policy regression coverage to verify the engine guard runs before transaction start.
- Source-level change only; the live production table engines were not queried or changed.

## Follow-up audit update — 17 December 2026 (plugin 0.1.108)

- The Support Operations workload-policy save wrote `hc_ai_support_assignment_interval_minutes` (agent cooldown) but did not read it back before reporting success. It now verifies that value alongside routing strategy, queue aging, auto-assignment, handoff wait and default capacity.
- The handler also now checks whether MySQL accepted `START TRANSACTION` and `COMMIT`. Failures return explicit errors and are logged server-side, rather than continuing with an unconfirmed save.
- Extended `test-assignment-policies.php` to guard both conditions. The HelpCenter and HCK setting keys remain independent.
- Source-level change only; no production database or customer-facing UI was modified or live-tested.

## Follow-up audit update — 17 December 2026 (plugin 0.1.107)

- Stage 1 review found an unguarded HCK SLA template include. The rest of Support Operations intentionally treats HCK-only editors as optional, but this panel could still attempt to include HCK_ADMIN . sla.php without verifying that the path and file exist. It now renders a visible warning when the HCK SLA editor is unavailable instead of generating a PHP include warning.
- The Support Operations template also emitted its responsive navigation stylesheet after the closing </html> tag. The block now lives inside the document before </body>.
- Added a regression test for both cases and wired it into validation and release pipelines.
- The change is limited to the Support Operations admin document. Customer-facing bot markup, saved Bot Customization settings, ticket data and production services were not changed or live-tested.

## Follow-up audit update — 17 December 2026 (plugin 0.1.101)

- Reviewed HCK `/ticket/file/{id}/` and HelpCenter signed `admin-ajax.php` attachment delivery. The existing authorization checks remain intact: HCK verifies guest-session/ticket ownership or current staff ticket access, requires attachment-message/ticket identity, and blocks customer access to internal-note attachments. HelpCenter verifies the HMAC before reading the row, checks the visitor session hash or logged-in viewer, and rechecks current assignment/closed-owner/supervisor access.
- Found an R2 recovery gap in HCK: the R2 migration uploads and verifies the private local file, then updates the DB path but intentionally leaves the local original in place. The download handler previously returned 404 on any R2 read error without checking that retained copy. Added a fallback only for the exact `hck-tickets/<filename>` key shape, with sanitized flat filename, symlink rejection, canonical root containment, regular/readable-file checks and recorded-size validation.
- HCK and HelpCenter now reject zero-length files and, where the DB row has a positive expected size, reject local or R2 byte lengths that do not match that size. This avoids returning truncated or mismatched objects as successful downloads.
- Added `Referrer-Policy: no-referrer` to both protected download responses. Existing no-cache and MIME-sniffing protections remain.
- Added `tests/test-attachment-download-integrity.mjs` and wired it into validation and release workflows.

**Scope:** source changes and automated regression coverage only. No production WordPress site, live database, customer attachment, R2 bucket, Cloudflare Worker, Nginx setting, permission rule, attachment schema or chatbot UI was modified or live-tested.

---

## Follow-up audit update — 17 December 2026 (plugin 0.1.100)

- Found that staged-file capacity was enforced by reading and rewriting a WordPress transient array. Simultaneous uploads from multiple tabs/workers could both pass the maximum check and lose each other's index update. Added a durable HelpCenter staging registry with a unique per-scope slot and unique per-scope client upload key.
- The count-and-reserve critical section is serialized by a short MySQL advisory lock shared by new reservations and pre-v0.1.100 adoption. It counts every non-expired row, including uploading/sending/deleting states, before admitting a new slot. The lock is released before file bytes are written to local storage or R2.
- Added stable per-file `client_upload_id` values in the customer bot composer and Agent Desk. Network/timeout/409 retries reuse the same ID; a repeated ready reservation returns the original staged token rather than copying the file twice. Agent nonce-refresh retries also retain the upload ID.
- The registry is the source of truth and transients are rebuildable cache. The send endpoint reconstructs lost transient metadata from the registry, claims a token exclusively, and releases abandoned sending claims on shutdown. The cancel endpoint claims deletion exclusively and refuses to race an active send.
- Upgrade adoption imports only live pre-registry staged tokens under the same lock, skips tokens whose attachment message was already committed, and preserves the historical three-file hard cap. The current setting applies to new reservations; previously staged files remain sendable after a reduction. Old transient indexes are rebuilt from registry state after migration.
- The scheduled staged cleanup expires ready uploads after one hour and releases abandoned uploading/sending/deleting reservations only after their lease expires; R2 object deletion remains handled by the existing reference-safe v0.1.99 cleaner.
- Attachment-only send failures restore their file chips and allow an idempotent retry; rejected/uncertain cancel operations restore the chip and show an actionable message. The cancel endpoint treats a repeated delete after a lost response as success.
- Added `tests/test-hc-staged-upload-concurrency.mjs` to validation and release workflows.

**Scope:** source changes and automated regression coverage only. No production WordPress site, live database, customer uploads, R2 bucket, Cloudflare Worker, Nginx configuration, chatbot markup/theme or Bot Customization setting was modified or live-tested.

---

## Follow-up audit update — 17 December 2026 (plugin 0.1.99)

- Found that R2 staged tracking used a single WordPress option array updated by read/modify/write. Two concurrent uploads could overwrite each other's tracker entry. Replaced it with one database row per object, keyed by SHA-256 of the object key, with indexes for expiry and lease checks. Existing option-array records are imported before the legacy option is retired.
- Found that the R2 staged cleaner deleted expired keys without checking whether a committed message row now referenced the key. It now checks both HelpCenter message attachments and HCK ticket attachments. A referenced object is untracked but never deleted; a database error fails closed and releases the claim for retry.
- Added a per-object cleanup lease and recoverable `deleting` claim. Stage sends extend the lease; crashed cleanup workers are retried after a stale claim window. Failed R2 deletes retain their tracker rows, and 404 remains an idempotent successful delete. Large expired backlogs continue in bounded scheduled batches, and the tracker installer verifies the real table rather than trusting a stored schema marker.
- Stage objects are registered before their R2 PUT. Final R2 objects and migration-created R2 objects are registered before their PUT and remain tracked until the MySQL reference update/transaction commits. If a process crashes after R2 but before MySQL, the cleaner can reclaim the unreferenced object; if commit succeeded but untracking did not, the database reference protects it.
- Reworked cancellation, duplicate retry, rollback and success paths to delete then untrack. Failed deletes remain in the tracker. Reference lookup failures never coerce to zero references or trigger destructive cleanup.
- Brought the legacy one-step HelpCenter upload endpoint under the same pre-PUT tracking and post-commit ownership handoff. It no longer requires a local private directory when R2 storage is active.
- Added final-object read-back size/hash verification and refreshes local staged-file mtimes during send so the scheduled local sweep does not remove an actively processed upload.
- Added `tests/test-hc-staged-r2-lifecycle.mjs` to both validation and release workflows.

**Scope:** source changes and automated regression coverage only. No production WordPress site, live database, staged uploads, R2 bucket, Cloudflare Worker, Nginx configuration, customer chatbot markup or Bot Customization setting was modified or live-tested.

---

## Follow-up audit update — 17 December 2026 (plugin 0.1.98)

- Found that HelpCenter's legacy attachment resolver discarded the stored directory and returned the first matching basename. When two legacy storage roots contained the same filename, downloads and retention could select the wrong file, while R2 migration used a different root precedence.
- Added one canonical resolver for current private uploads, plugin-era storage and theme-era storage. Full filesystem paths are accepted only when contained in a real private root; filename-only references are accepted only when exactly one root contains that filename. Ambiguous references remain untouched and are reported rather than guessed.
- Reused that resolver in R2 migration so migration, download, retention and email identify the same local source.
- Found that failed R2 migration table/read/count queries could be treated as empty results and set the completion marker incorrectly. Required SQL reads now fail closed, retain the existing completion state, record an error, release the migration lock and schedule a retry.
- Hardened email attachment temp-file lifecycle: failed writes remove partial files, and R2 temp copies are removed in a `finally` block even when a mail hook throws.
- Added `tests/test-hc-attachment-reconciliation.mjs` to both validation and release workflows.

**Scope:** source changes and automated regression coverage only. No production WordPress site, live database, private upload directory, R2 bucket, Cloudflare Worker, Nginx configuration, email transport, customer chatbot markup or Bot Customization setting was modified or live-tested.

---

## Follow-up audit update — 17 December 2026 (plugin 0.1.97)

- The HelpCenter attachment retention job previously cleared attachment_path using only the message ID after deleting the old binary. If the R2 migration replaced that path between the initial SELECT and the retention UPDATE, the retention job could erase the newer R2 reference. It now uses a compare-and-set update on both message ID and the exact path deleted.
- The local orphan sweep previously treated a failed database reference query like an empty reference list. It now skips the filesystem sweep and logs the query failure instead of risking deletion of still-referenced uploads.
- HelpCenter R2 migration now uses a per-message object key to avoid basename collisions, compares the exact original path before switching the row, removes the copied object only when it is confirmed unreferenced after a concurrent change, and enqueues an hc_message mirror update after success.
- HCK attachment migration now enqueues the corresponding hck_attachment mirror update after its MySQL path update.
- Added tests/test-hc-attachment-storage-retention.mjs to both validation and release workflows. It guards signed-download authorization, customer/agent upload ownership, retention compare-and-set behaviour, fail-closed orphan cleanup and mirror parity.

**Scope:** source changes and automated regression coverage only. No production WordPress site, live ticket database, local attachment store, R2 bucket, Cloudflare Worker, Nginx configuration, customer chatbot markup or Bot Customization setting was modified or live-tested.

---

## Follow-up audit update — 17 December 2026 (plugin 0.1.96)

- Found a second, legacy orphan-attachment cleanup path inside daily HCK maintenance. It deleted attachment rows even when R2 deletion failed and did not use the same cleanup lease as staged-upload linking.
- Consolidated the daily maintenance and administrator cleanup actions onto one bounded, lease-protected batch helper. Both now use conditional row claims, stale-lease recovery, shared-file reference checks, safe local path resolution, durable-row preservation on storage errors and D1 tombstones.
- Large cleanup backlogs continue in bounded scheduled batches. Rows with invalid or unresolved local paths remain available for diagnosis rather than being silently discarded.
- Validated S3-compatible R2 object keys before URL signing, rejecting absolute paths, dot-segment traversal, control characters and overlong keys.
- R2 migration now resolves HCK local files through the canonical private storage path helper and skips/rechecks rows under cleanup.
- Existing HCK ticket-level download authorization, guest-session checks, internal-note restrictions, staged uploader ownership, message-to-ticket validation, and bot customization/frontend remain unchanged.

**Scope:** source changes and regression coverage only. No production WordPress site, live ticket database, local uploads, R2 bucket, Cloudflare Worker, or Nginx configuration was modified or live-tested by this pass.

---

## Follow-up audit update — 17 December 2026 (plugin 0.1.95)

- Made orphan attachment cleanup concurrency-safe with a database-backed cleanup state, unique claim token and five-minute recovery lease. Staged upload linking now requires `cleanup_status='ready'`, while protected downloads reject rows being cleaned.
- Cleanup checks file-reference queries before touching storage, preserves shared objects, leaves failed R2/local deletion rows retryable, and emits a D1 attachment tombstone after a successful MySQL row deletion.
- R2 DELETE now treats HTTP 404 as already deleted, allowing recovery after a process exits between object deletion and database-row deletion.
- Cloudflare mirror enqueue now disables D1 reads if a source snapshot, outbox table, payload or tombstone cannot be durably enqueued. A source row missing during snapshot is treated as a delete event instead of a silent no-op.
- D1 transcript reads fall back to MySQL when outbox-state queries fail; outbox SELECT/count/mark-sent failures are surfaced and retried. Attachment cleanup lease internals are excluded from D1 payloads.
- Updated the HCK database schema to v3.0.9 and expanded attachment cleanup/outbox regression coverage.

**Scope:** source changes and automated CI only. No production WordPress site, live ticket database, live attachment store, Cloudflare Worker, or R2 bucket was modified or live-tested by this pass.

---

## Follow-up audit update — 17 December 2026 (plugin 0.1.94)

- Hardened the HCK ticket merge and reopen-request workflows against failed transaction starts, failed SELECTs that could otherwise look like empty results, and ambiguous COMMIT responses.
- Merge now locks and revalidates both ticket rows, checks the message/attachment/audit reads, and verifies the source merged marker plus destination system message before treating an uncertain commit as successful.
- Customer reopen requests now lock/revalidate ticket ownership and status, check pending-request queries for SQL errors, and verify the persisted request row after an uncertain commit. Reopen reason size is capped at 3,000 characters.
- Agent reopen review now locks both the ticket and pending request, revalidates reviewer access and agent assignment under lock, checks HCK-only capacity while holding the capacity reservation, writes the audit row transactionally, and queues mirror records only after commit confirmation.
- Added `tests/test-hck-phase2-transactions.mjs` to both validation and release pipelines.

**Scope:** source changes and automated CI only. No production WordPress site, live ticket database, Nginx configuration, SMTP, Ably app, Pinecone index, R2 bucket or Cloudflare Worker was modified or live-tested by this pass.

---

# HelpCenter + HCK Plugin Audit — 17 December 2026

## Follow-up audit update — 17 December 2026 (plugin 0.1.93)

A further focused review of HCK permissions and assignment boundaries was completed after v0.1.92. This pass did not change the customer bot frontend, Bot Customization, transcript formats, or the underlying customer/agent roles.

- Merged HCK tickets are now consistently read-only for status updates, customer-level note creation, and internal-note editing/deletion. The existing read, reply, attachment, assignment and merge restrictions remain in place.
- Customer-level internal notes now use the canonical supervisor-role helper, so HelpCenter support managers are treated consistently with other supervisor-only HCK actions.
- HCK reopen approvals now check the assigned agent's HCK-only active-ticket count and HCK ticket capacity. The prior check combined HelpCenter conversations with HCK tickets and could reject a valid HCK reopen even though the products have separate capacity limits.
- The generic status endpoint remains assigned-agent-only and still refuses terminal tickets. Reopening continues to require the dedicated customer reopen-request review workflow; no direct reopen bypass was introduced.
- Priority updates now report database write failures accurately and do not create audit/mirror events for unchanged values.
- Added `tests/test-hck-ticket-permissions.mjs` and included it in both the validation and release workflows.

**Scope:** this remains a source-level review with CI coverage. No production WordPress site, database, Nginx configuration, email transport, Ably app, Pinecone index, R2 bucket or Cloudflare Worker was modified or live-tested by this pass.

---

## Executive summary

A source-level reliability and security audit was performed against the `development` branch of this repository. The review concentrated on the combined-plugin bootstrap, Support Operations and Agent Desk routing, AI chat/history, human-support handoff, HCK ticket and attachment paths, access control, realtime/Web Push, R2/Cloudflare storage integration, database bootstrap/versioning and release automation.

The audit found multiple release-blocking, data-integrity and authorization problems. Fixes have been committed to the current branch under plugin version **0.1.85**. The existing bot customization/settings and customer-facing chat markup were intentionally left intact; the fixes focused on backend request paths, attachment handling, rate limits, and CI.

**Important limitation:** this is not a claim that all 982 plugin files were manually reviewed line-by-line or that the production site was exercised. This was a focused source audit of high-risk entry points and critical flows, supported by 53 automated test scripts. Production database, browser, email, Nginx, Ably, Pinecone, R2 and Cloudflare Worker behavior still requires verification on the live WordPress host.

## Repository and test inventory

At the audit snapshot:

- Plugin source files: 982
- PHP files: 841
- JavaScript files: 15
- Automated test scripts under `tests/`: 53
- Validation workflow invokes all 53 test scripts.
- Release workflow invokes all 53 test scripts.
- Plugin header and runtime version constant both report `0.1.85`.

The current source tree contains only attachment-storage protection/placeholder files in `helpcenter/storage/attachments/`; no customer upload images remain tracked on the current branch.

## Confirmed findings and changes

### 1. Main bootstrap and release pipeline — critical

**Finding:** the main plugin bootstrap was truncated during the activation routine, producing a PHP parse error and preventing the validation and release workflows from reaching the regression tests.

**Change:** restored the missing bootstrap code and repaired version checks that were pinned to `0.1.83` while the plugin had moved on to `0.1.84`. The package workflow now derives the package name from the plugin header and checks that the runtime version matches.

**Files:** `helpcenter-hck-platform/helpcenter-hck-platform.php`, Support Operations/Agent Desk regression tests, and `.github/workflows/test-plugin.yml`.

### 2. Runtime customer uploads in a public repository — critical

**Finding:** six real runtime attachment images had been committed below `helpcenter/storage/attachments/`.

**Change:** removed the six upload files from the current `development` tree, added ignore rules for runtime attachment content, and added source-tree guards to validation and release workflows. Current packaging must fail if runtime customer uploads are committed again.

**Residual risk:** the removal affects the current branch only. The images may still be retrievable from older Git commits and older release assets. Git history has **not** been rewritten or purged. A coordinated history cleanup and review of older public release ZIPs is still required if those uploads contained customer data.

### 3. AI conversation history and first-message concurrency — high

**Finding:** the public AI history handler derived a visitor fallback hash but discarded it when querying conversation history. Also, initial conversation creation used an unlocked read-before-insert; parallel first messages could create separate conversations.

**Change:** pass the visitor hash into the history lookup and serialize first-conversation creation with a session-scoped MySQL named lock. The lookup is rechecked after acquiring the lock and the lock is released in a `finally` block.

**Tests:** `test-ai-visitor-history-fallback.mjs`, `test-ai-conversation-creation-lock.mjs`.

### 4. Shared-IP rate limiting for the AI chatbot — high

**Finding:** the bot imposed a low request ceiling on `REMOTE_ADDR`. Behind shared Cloudflare/NAT egress, unrelated visitors can appear to share one address and throttle each other.

**Change:** increased the network-wide ceiling to 300 requests/minute and retained a stricter 10/minute limit keyed to the browser visitor identity, falling back to the chat session hash.

**Test:** `test-ai-rate-limit-cloudflare.mjs`.

### 5. HCK attachment authorization — critical

**Finding:** the HCK attachment download handler treated any logged-in support agent as authorized to download all ticket attachments, rather than enforcing access to the specific ticket. Unattached upload records also lacked an uploader-only check.

**Change:** staff downloads now use the HCK ticket access policy; unattached uploads are restricted to their uploader (or a supervisor); linked attachment messages must belong to the same ticket; customers cannot download internal-note attachments.

**Test:** `test-hck-attachment-authorization.mjs`.

### 6. HCK attachment cleanup, R2 rollback and ticket state — high

**Finding:** orphan cleanup only selected uploads with `ticket_id=0`, missing preuploads already associated with an existing ticket. The cleanup path did not delete R2 objects and could remove database references without confirming object deletion. Failed registration also did not reliably roll back R2 uploads.

**Change:** orphan cleanup now includes all uploads with `message_id=0`; unreferenced R2 objects are deleted before their rows, and failed object deletion preserves the row for retry. Failed registration attempts roll back unregistered R2 objects. Customer uploads are rejected for merged, closed or resolved tickets.

**Test:** `test-hck-attachment-cleanup.mjs`.

### 7. HCK local attachment path boundary — high

**Finding:** the local path validator compared canonical paths using a textual directory prefix without requiring a directory separator, so a sibling path with a shared prefix could pass.

**Change:** the validator now requires the resolved file path to begin with the resolved storage directory plus a path separator.

**Test:** `test-hck-attachment-path-boundary.mjs`.

### 8. Unbound legacy HCK uploader — high

**Finding:** the generic `hck_upload_file` action could create files without associating them with a ticket or attachment row. The current customer ticket UI and Agent Desk use separate ticket-bound upload paths; no in-repository caller for this generic action was found.

**Change:** the legacy action now requires its nonce and returns HTTP 410 with an instruction to upload from the ticket conversation. The current ticket-bound customer and Agent Desk staging routes remain in place.

**Compatibility note:** any external integration still calling `hck_upload_file` must migrate to the ticket-bound upload workflow.

**Test:** `test-hck-legacy-upload-disabled.mjs`.

### 9. Public contact form — high

**Finding:** exact-message deduplication was a check-then-set, allowing parallel identical requests to send duplicate confirmations. File validation trusted the browser-supplied MIME type, and per-IP limits alone can over-throttle shared proxy addresses.

**Change:** identical contact submissions are serialized by a short-lived MySQL named lock; the dedupe marker is set only after successful delivery. Attachment validation now uses WordPress server-side file type checks, verifies image content and PDF signature, and passes a restricted MIME allowlist to the upload handler. Rate controls combine a generous network ceiling with a stricter keyed per-email ceiling.

**Test:** `test-hc-contact-form-hardening.mjs`.

### 10. Search analytics and helpful votes — medium/high

**Findings:** search-click analytics accepted unlimited unique query payloads. Helpful voting used a non-atomic duplicate check and stored raw visitor IPs.

**Changes:** search-click inserts now have a per-network write limit and continue to store a keyed visitor digest. Helpful votes are serialized per article/visitor, write the vote and counter update transactionally, and store keyed IP digests for new records. Legacy raw-IP rows are still checked to prevent duplicate voting during transition.

**Tests:** `test-hc-search-click-rate-limit.mjs`, `test-hc-helpful-vote-integrity.mjs`.

**Residual privacy item:** existing historical `hc_helpful_votes.user_ip` values are not batch-rewritten by this change; they may still contain raw IP addresses until a separately planned migration/retention cleanup is performed.

### 11. Nginx private attachment protection — deployment requirement

The repository now documents Nginx deny rules for both:

- `/wp-content/uploads/helpcenter-private/`
- `/wp-content/uploads/hck-tickets/`

Nginx does not read `.htaccess`. The example is in `helpcenter-hck-platform/docs/nginx-private-attachments.conf`, and the migration guide describes the required deployment step.

**Not applied:** no production Nginx configuration was changed by this audit. The site operator must add the rules to the active HTTPS server block, run `nginx -t`, reload Nginx, and verify direct URLs return 404/403 while authenticated attachment downloads still work through the application.

## Areas inspected

The review covered critical paths and integration boundaries in:

- Combined plugin bootstrap, module loading and HelpCenter/HCK loader ordering.
- Support Operations routing, early AJAX registration, supervisor guards and snapshot/configuration wiring.
- Agent Desk AJAX registrations, role/nonce guards, ticket ownership, claim/transfer and staged upload ownership.
- Public AI chat, visitor/session identity, conversation history, retries and idempotency.
- Human-support escalation, queue/session locking, visitor transcript, signed attachment links and staged-upload context checks.
- HCK customer/agent AJAX, ticket reply/poll access, guest verification and legacy/current upload routes.
- HCK attachment serving, path resolution, orphan cleanup and local/R2 rollback behavior.
- Realtime token issuance and per-ticket channel permissions.
- Web Push subscription ownership, endpoint validation and outbox operations.
- R2 upload/read/delete helpers and resumable migration logic.
- Database boot/version paths and existing schema usage.
- Validation and release workflows, version alignment, package creation and test coverage.

This review focused on access, reliability, data integrity and regressions that can explain blank pages, stuck messages, non-working buttons, upload leaks and inconsistent queue behavior. It is not a line-by-line manual audit of all frontend templates, stylesheets or every legacy helper.

## Automated verification

The two GitHub Actions workflows each run the same 53 test scripts and also perform PHP syntax checks, JavaScript syntax checks, Cloudflare Worker TOML validation, a runtime-upload source-tree guard and a package build.

**Final CI result (17 December 2026): PASS.** The corrected validation workflow completed successfully as run `49940688243`, and the release workflow completed successfully as run `49940688193`, both on commit `d84795cb836e3a69c9706cd3770c07e78444bd3c`. The release workflow rebuilt and published the `v0.1.85` ZIP and SHA-256 asset. An earlier failure was caused by a brittle test locator that assumed a particular method-brace layout and by a backward method boundary; both test-only defects were corrected before the successful final run.

Automated tests do not simulate the production WordPress database, live browser permissions, SMTP, Ably connectivity, Pinecone model compatibility, R2 credentials or Cloudflare Worker responses.

## Required production verification before deployment

1. Take a backup of the plugin files, database and attachment stores.
2. Deploy the Nginx private-directory deny rules and verify them before enabling new attachment flows.
3. Install the audited ZIP in staging first; confirm current customer bot customization and existing saved settings are unchanged.
4. Test a customer-owned ticket, an OTP-verified guest ticket, an assigned agent ticket and a different agent attempting cross-ticket attachment access.
5. Test HCK local storage and R2 storage separately, including failed uploads, unlinked preuploads, deletion, and retry after a transient R2 failure.
6. Test an AI first message from two tabs, visitor history after refresh, rate limiting across multiple visitors behind the same proxy, and escalation reuse.
7. Test agent claiming, assignment, transfer, independent HelpCenter/HCK capacities, realtime publish/retry, Web Push subscription, SMTP delivery and Operations permission boundaries.
8. Inspect PHP/server logs and browser console/network errors during these tests; verify mobile Agent Desk and customer chat in real browsers.

## Current status

The code and regression fixes are committed to the `development` branch under plugin version `0.1.85`. Release readiness is conditional on the latest corrected GitHub Actions validation/release runs and the staging/production verification above. The plugin has **not** been installed or changed on the live WordPress site by this audit.


## Follow-up 0.1.86 — Search abuse control and contact attachment privacy

- The public live-search action now applies a 60-requests-per-minute per-browser limit using a random HttpOnly/SameSite=Lax cookie, plus a 1,200-requests-per-minute network ceiling. Both transient identities are keyed; the browser token and visitor IP are not stored in plain text in transient names.
- The network ceiling is intentionally high because multiple legitimate visitors may share Cloudflare/NAT egress. This is an application-level mitigation, not a substitute for Cloudflare WAF/bot controls.
- Contact form uploads are validated before being moved to a site-specific directory under the system temporary root, which is rejected when it resolves inside the web root. Directory/file permissions are restricted on POSIX systems. The file is attached to the admin notification and deleted after mail attempts, with shutdown cleanup as a fallback.
- Customer and admin email content no longer receives a public attachment URL. Custom `{attachment_link}` placeholders now render a receipt/attachment notice rather than a direct link.
- These changes are source-level fixes. They still require the development-branch CI and production mail/browser checks; no live WordPress server or mail transport was modified.


## Follow-up 0.1.87 — Email-template compatibility guidance

- Updated the HelpCenter email-template editor's customer/admin guidance so `{attachment_link}` is described as a standalone secure receipt notice, not a clickable public file URL.
- Updated the preview data so the administrator preview no longer inserts a sample public attachment URL.
- Added a regression check for the editor copy and preview sample.


## Follow-up 0.1.88 — HCK transcript polling protection

- HCK's public incremental transcript poll remains bound to the ticket owner or a short-lived OTP-verified guest-ticket cookie; agents remain subject to the ticket access helper. Guest customers receive only public messages, with internal notes excluded.
- Added a per-viewer/per-ticket ceiling of 120 polls per minute, evaluated after access checks and before message-table reads. This is above the current 1.8-second fallback poll cadence and allows several simultaneously open tabs.
- The rate key is an HMAC digest and does not expose the guest token or account identifier. This mitigates abusive repeated polling from a single authorized session; it is not a global infrastructure-level DDoS control.
- Added an automated regression test and included it in both validation and release pipelines.


## Follow-up 0.1.89 — HCK OTP delivery abuse protection

- The customer OTP sign-in form already used a one-minute cooldown keyed to email/IP and a five-guess limit for each generated code. The email/IP key is now a keyed HMAC digest.
- Added a second ceiling of six code-send attempts per email address in ten minutes, regardless of source IP. This reduces distributed OTP-email spam while keeping the response neutral and checking the limit before account lookup.
- The existing six-digit code expiry, password-hashed storage, one-use behaviour, and five failed verification-attempt limit remain unchanged.
- Added an automated regression check to both CI workflows.


## Follow-up 0.1.91 — Physical upload rollback

- The HCK attachment helper now optionally returns a list of physical objects newly created within the current request transaction. Ticket creation and ticket replies pass this list by reference.
- If the final MySQL commit fails, or the reply's ticket status update fails after file creation, newly created local/R2 objects are deleted after the database rollback. Previously staged uploads are not removed; their database rows remain in their original unattached or ticket-bound staging state.
- Cleanup failures for R2 and local files are written to the PHP error log rather than silently ignored.
- The reply handler now checks transaction-start failure instead of continuing with an unchecked START TRANSACTION request.
- Fixed an outbox regression-test boundary that had assumed two Cloudflare helper methods had no parameters.
- This is source/CI work only; no live database, R2 bucket or Worker was modified.


## Follow-up 0.1.92 — Preserve objects on ambiguous COMMIT outcomes

- Before removing a newly-created local/R2 upload after a failed ticket/reply transaction, the cleanup helper now queries the attachment table for any remaining row referencing that exact stored path.
- If a row still exists, the object is preserved. This handles the ambiguous case where a database connection can lose the COMMIT response after the server has actually committed the attachment row.
- Updated the pre-existing Agent Profile/Upload PHP regression to assert the new helper signature and reply call with rollback path collection, rather than the previous signature.
- Extended the dedicated rollback test to require this database-reference guard.


## 2026-12-17 — HCK scheduled auto-close race

- Confirmed a stale-candidate race in `hck_run_maintenance()`: the daily job selected ticket IDs using an inactivity cutoff, then closed each ticket later without rechecking its current status or `updated_at`. A reply arriving between selection and mutation could therefore be followed by an incorrect automatic close.
- The previous path also ignored the ticket update result and wrote the system message and `auto_closed` audit row independently, while notifications and HelpCenter synchronization could run without confirming all records were saved.
- v0.1.127 now checks the ticket, message and audit tables are InnoDB, locks and revalidates each candidate against the original status set and inactivity cutoff, and commits the status/message/audit records together. Failed writes roll back and produce server diagnostics; external mirrors and notifications occur only after commit confirmation.
- Regression: `tests/test-hck-auto-close-transaction.mjs` is run by both validation and release workflows.
- Production database engine configuration and scheduled runtime behavior still require verification on the deployed site; CI covers source contracts and syntax, not live scheduled-job execution.


## 2026-12-17 — HCK customer rating/reopen persistence race

- Confirmed that `hck_ajax_rate_ticket()` wrote the rating row before creating an optional reopen request, updating the ticket, and recording the audit entry. Failure recovery used manual deletes rather than a transaction; concurrent requests could both pass the initial `rated_at` check before either saved the ticket update.
- v0.1.128 now locks and rechecks the ticket row, verifies the rating window and customer ownership after locking, serializes the pending-request check, and commits rating, ticket state, optional request and audit entry together. All involved tables must be InnoDB. Cloudflare mirrors, reopen notifications, HelpCenter status sync and assignment recovery occur only after commit confirmation.
- Customer feedback that reports the issue is unresolved still creates a controlled reopen request; it does not reopen the ticket directly and keeps the existing agent/supervisor approval workflow.
- Regression: `tests/test-hck-ticket-rating-transaction.mjs` is run by both validation and release workflows.
- Production database engines and concurrent customer submissions still require runtime verification on the deployed site.


## 2026-12-17 — Agent account lifecycle and historical ownership audit (v0.1.134)

- WordPress core exposes distinct pre-removal paths: `delete_user` before site-level deletion, `wpmu_delete_user` before network-wide deletion, and `remove_user_from_blog` before multisite membership removal. The plugin now covers each path rather than relying only on the Support Operation directory action. Official references: [wp_delete_user()](https://developer.wordpress.org/reference/functions/wp_delete_user/), [delete_user](https://developer.wordpress.org/reference/hooks/delete_user/), [wpmu_delete_user](https://developer.wordpress.org/reference/hooks/wpmu_delete_user/) and [remove_user_from_blog](https://developer.wordpress.org/reference/hooks/remove_user_from_blog/).
- Active HelpCenter and HCK work is released through the existing InnoDB-checked cross-product transaction before deletion/removal. A failure aborts the WordPress removal flow and emits an error-log entry; the caller receives a clear failure instead of silently orphaning assigned work.
- Site-local operational state is cleaned: presence, agent Web Push endpoints and tab presence, queued/failed agent push notifications, open private side-conversations, selected announcement recipients/read receipts, the HelpCenter allow-list and the HelpCenter capacity map. Selected announcement rows that lose their last recipient remain in the database as historical announcements but are no longer visible to any agent.
- Post-delete cleanup is idempotent and queued for retry when a table write fails. A later plugin request repairs the scheduled retry event if WP-Cron scheduling was interrupted.
- Historical attribution is intentionally retained: ticket/message rows, closed-ticket assignee and closer IDs, HCK logs, HelpCenter conversation authors, private note authors, bug reports, announcement creator IDs, and availability session totals. WordPress removes the deleted user's usermeta as part of permanent account deletion; site-level multisite membership removal does not destroy network-wide user sessions or globally shared usermeta.
- Regression: `tests/test-agent-account-lifecycle-ownership.php` is run by validation and release workflows. CI verifies source contracts and PHP syntax; it does not emulate actual WordPress deletion, a live multisite network, MySQL lock contention or WP-Cron retries. Those still require staging/production-like verification.


## 2026-12-17 — Product permission and access revocation audit (v0.1.135)

- WordPress role assignment APIs fire `add_user_role`, `remove_user_role` and `set_user_role` after writing the current site's capability map. The plugin now reconciles on those actions and on the matching `added_user_meta`, `updated_user_meta` and `deleted_user_meta` capability-key changes. This covers the native role editor and direct per-user capability changes without treating ordinary profile edits as permission changes. References: [WP_User::set_role()](https://developer.wordpress.org/reference/classes/wp_user/set_role/), [add_user_role](https://developer.wordpress.org/reference/hooks/add_user_role/), [remove_user_role](https://developer.wordpress.org/reference/hooks/remove_user_role/) and [set_user_role](https://developer.wordpress.org/reference/hooks/set_user_role/).
- The HelpCenter Agent Desk, private image staging, announcements, bug reports and browser-push registration now share the same HelpCenter access decision. It recognises explicitly selected staff only while their WordPress role remains within the permitted administrator/editor/author/shop-manager set. A downgrade to an unrelated role removes the stale allow-list entry and the dispatcher filters out the user. Existing support roles and the individual HelpCenter capabilities remain valid grants.
- Revocation is product-aware. Losing HelpCenter access closes that user's availability and returns only HelpCenter conversations; losing HCK support access returns only actionable HCK tickets. The other product's session and assignments stay intact. When both products are revoked, all WordPress sessions are invalidated. Failed work release is logged and retried. Role hooks only queue a coalesced reconciliation because `WP_User::set_role()` can fire remove/add actions before the final `set_user_role` notification; the follow-up reads the final capability set rather than a transient intermediate state. Legacy redundant allow-list entries created automatically alongside dedicated agent/manager roles are normalized once, and new dedicated agents are no longer redundantly added to that extra-staff list.
- HCK ticket access no longer treats a stale `agent_id`/`assigned_to` reference as permanent authorization. Staff must retain current HCK support access; customers still retain access to their own tickets, and explicit read-only `hck_view_tickets` access stays read-only. HelpCenter support managers retain team-wide read visibility, but that supervisor visibility does not grant arbitrary handling or reply rights; handlers must be the current assignee unless they have the normal administrator/WooCommerce-manager override.
- CI source-contract tests verify policy wiring and syntax. Actual role changes, direct usermeta changes, concurrency and queue delivery still require live WordPress/MySQL validation; no production deployment was performed.


## 2026-12-17 — Ticket transcript and attachment authorization audit (v0.1.136)

- Found a mismatch between HCK's canonical read policy and file/transcript endpoints: `hck_user_can_access_ticket()` granted explicit `hck_view_tickets` browse-only users team-wide read access, but attachment delivery and incremental transcript endpoints classified staff using only `hck_is_agent()`. These users could open ticket details but could not retrieve their attachments or load live/older transcript rows. A separate staff-reader predicate now covers agents, supervisors and browse-only users; all views still pass the ticket-level visibility check, and write endpoints continue to use the handler policy.
- HCK file downloads continue to enforce uploader ownership for unattached files, ticket/message relationship integrity, public-vs-internal message visibility, guest-ticket session scope, locked cleanup state, current ticket access after storage I/O, canonical filesystem containment, R2/local fallback and byte-size integrity. The staff-reader correction does not grant reply or mutation rights.
- HelpCenter signed-preview downloads now explicitly reject visitor-view links for internal-note messages. The endpoint rereads the message visibility type immediately before response. Logged-in agent URLs also require current HelpCenter staff eligibility; stale assignee IDs alone are no longer sufficient. A durable forced-logout marker blocks signed links already open in another in-flight request, and lookup failures fail closed.
- Both initial and post-storage authorization checks run before any file bytes are emitted. Existing no-cache, no-referrer, MIME-sniffing protection, object locks and R2/local integrity checks remain in place.
- CI tests verify source-level policy wiring and syntax, including the read-only/write boundary. They do not replace live WordPress/MySQL permission-matrix tests; no production deployment was performed.

- A mixed WordPress account can simultaneously be a customer and an agent. The general customer ticket-access function intentionally continues to recognize ticket ownership, but the new ticket-specific staff-reader helper does not use customer ownership. Ordinary agents need a current assignment; supervisors and explicitly browse-only staff use their own distinct grant. The HCK staff detail route, internal transcript pagination, polling, attachment access and private-note edit/delete now use this staff-specific predicate. A customer who also has an agent role but is not assigned receives only the public customer transcript through the customer path.
- HCK staged attachments with `message_id=0` are not public ticket attachments yet. When retrieved through the customer path they must still have `uploaded_by` equal to the requesting customer/guest identity; this check is repeated after storage I/O before streaming bytes.
- The HCK internal-note edit/delete helper no longer relies on general ticket access, which includes customer ownership. It requires ticket-specific staff visibility before applying the existing note-author/supervisor moderation rule.


## 2026-12-17 — Attachment draft privacy and customer close hardening (v0.1.137)

- HCK download checks already required ticket-level access and filtered internal-note attachments for customers. The audit found the message_id=0 staged-upload uploader check was only applied to the customer/guest branch. An assigned agent or read-only supervisor with access to the parent ticket could therefore retrieve another user's not-yet-linked staged file by attachment ID. The uploader check is now enforced for staff too, both before storage reads and after storage I/O.
- HCK acquired its shared physical object lock before authorizing the request. This did not expose file bytes, but an unauthorized attachment-ID request could unnecessarily contend with a real download or cleanup. The lock now begins only after ticket/uploader/message authorization.
- The customer ticket page previously hid or rendered close controls based only on status, and the POST close route did not reject merged source tickets or lock/recheck state. The close flow now locks the current ticket row, revalidates owner and merged/terminal state, uses a conditional status update, and inserts system/audit rows in the same transaction. The customer transcript continues to query only non-internal messages.
- HelpCenter staged and legacy upload entry points now reject a durable forced-logout marker before accepting an old Agent Desk nonce; public-widget visitor uploads retain their existing public nonce and session-hash flow.
- Existing source-contract and integrity tests cover these changes. No live MySQL concurrency/fault-injection run and no production deployment were performed.


## 2026-12-17 — HelpCenter lifecycle transition and queue-state hardening (0.1.138)

- HelpCenter close/archive/restore/transfer previously updated the conversation row and wrote the system transcript entry separately. They now use an InnoDB-checked, ticket-row-locked transaction that checks expected status/assignment and commits state, transcript and message cursor together. Ambiguous commit acknowledgements are verified against both durable rows.
- Restore and transfer fail closed when the shared per-agent lock or HelpCenter-specific workload/capacity checks are unavailable. The shared lock remains common to both products, but admission counts only HelpCenter conversations; HCK ticket capacity remains independent.
- Returning a transferred/restored conversation to the queue clears stale accepted and agent-connected timestamps. Archived conversations must use the explicit restore endpoint rather than transfer.
- Visitor replies re-lock the exact session-bound ticket inside the message transaction and reject sends after close/convert. Transaction start is checked and ambiguous commits are verified before releasing pre-agent message quota.
- Regression coverage added. No live MySQL lock-contention/fault-injection run and no production deployment were performed.
