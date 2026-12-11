# Source validation — current uploaded baseline

These checks were run locally against a cleaned extraction of the user-provided archive. The cleaned extraction retained the runtime `vendor/` directory and the three managed component folders, while excluding the 14 historical backup files and the nested ZIP patch archive.

| Check | Result |
|---|---|
| PHP syntax | 829 PHP files checked; 0 syntax errors |
| PHP runtime used for lint | PHP 8.4.24 |
| JavaScript syntax | 14 JavaScript files checked; all passed |
| Node runtime | v22.16.0 |
| Cloudflare Worker TOML | Parsed successfully using Python `tomllib` |
| Clean source archive integrity | `tar.xz` listing/read check passed |

## Not tested

- PHP 8.2 compatibility on the production host (the GitHub import workflow is configured to lint under PHP 8.2).
- WordPress boot, theme integration, database migrations, authentication, role/capability enforcement, customer/agent workflows or browser UI.
- Ably realtime publish/subscribe behaviour or notifications.
- Cloudflare Worker deployment, bindings, D1/R2/Queue behaviour, or live message storage.
- Production backup/restore or updater rollback.

Passing syntax checks does not establish that every feature works at runtime.
