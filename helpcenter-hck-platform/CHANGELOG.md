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