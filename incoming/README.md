# One-time upload of the updater-enabled plugin

The installed version 0.1.0-alpha1 is working, but it does not contain the GitHub updater. This is the one-time source import needed to publish version 0.1.1.

1. Open this folder while the repository branch selector is set to **development**.
2. Choose **Add file → Upload files**.
3. Upload the ZIP file `helpcenter-hck-platform-0.1.1.zip` without renaming it.
4. Commit the upload to `development`.
5. Open **Actions** and run **Import working WordPress plugin source**. Select the `main` branch for the workflow, and keep the default archive path.

Expected repository path:

`incoming/helpcenter-hck-platform-0.1.1.zip`

The workflow imports the package to `helpcenter-hck-platform/` and runs static checks. It does not install or deploy anything to the live website.

After a successful import, run **Build and publish WordPress plugin release** from `main` with version `0.1.1`. Then install that release once over the existing plugin to activate automatic update support.
