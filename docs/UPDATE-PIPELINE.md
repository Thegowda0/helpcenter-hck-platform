# WordPress plugin update pipeline

## Bootstrap

The site owner has confirmed that plugin version `0.1.0-alpha1` is installed and its HelpCenter/HCK workspaces are working.

The updater is added in plugin version `0.1.1`. Because the installed 0.1.0-alpha1 does not contain a GitHub update checker, install 0.1.1 once manually after the v0.1.1 GitHub Release has been published.

## One-time repository import

See [incoming/README.md](../incoming/README.md). The ZIP must be uploaded to the `development` branch at the exact path `incoming/helpcenter-hck-platform-0.1.1.zip`. Run the **Import working WordPress plugin source** workflow from `main`.

The workflow imports the ZIP contents to `helpcenter-hck-platform/`, checks PHP and JavaScript syntax, parses the Cloudflare Worker TOML, and commits the resulting source to `development`. It does not deploy to WordPress or Cloudflare.

## Publish the first release

After the import succeeds, run **Build and publish WordPress plugin release** from `main`:

- Version: `0.1.1`
- Release notes: `Adds native WordPress update checks, optional automatic stable updates, and SHA-256 package verification.`

The workflow confirms that the plugin header version matches the requested release version, re-runs static checks, builds a WordPress-compatible ZIP with exactly one top-level `helpcenter-hck-platform/` directory, creates a SHA-256 sidecar, and publishes both assets in release `v0.1.1`.

## Future updates

For each future revision:

1. Update files in `development/helpcenter-hck-platform/`.
2. Increment the plugin header and `HC_PLATFORM_VERSION` together.
3. Run the validation workflow (or the release workflow, which also runs all validations).
4. Publish a new version such as `v0.1.2`.
5. WordPress checks GitHub's latest stable release and offers / installs the version through its own updater.

The updater polls through WordPress' normal plugin-update checks and caches release metadata for six hours. Automatic installation is on by default; the administrator can disable it under **Tools → HelpCenter Platform Updates**.

## Integrity and limitations

- A release is ignored when its ZIP or checksum sidecar is missing.
- The package download is SHA-256 verified before WordPress extracts or replaces plugin files.
- The repository is public, so source and release assets are publicly visible.
- GitHub API availability and WordPress outbound HTTPS access are required.
- This process updates the plugin only; it does not deploy Cloudflare Worker changes automatically or change the child theme.
- WordPress filesystem permissions, backups and rollback remain governed by the site's hosting configuration.
