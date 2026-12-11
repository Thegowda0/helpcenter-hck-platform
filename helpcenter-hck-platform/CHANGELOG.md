# Changelog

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
