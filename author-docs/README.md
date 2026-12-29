# HelpCenter Author Documentation Portal

This is a standalone Cloudflare Pages site. It is not part of the WordPress plugin runtime or plugin ZIP.

## Cloudflare Pages deployment

1. Connect the repository \`Thegowda0/helpcenter-hck-platform\`.
2. Set production branch to \`main\`.
3. Set root directory to \`author-docs\`.
4. Set build command to \`npm run build\`.
5. Set build output directory to \`dist\`.
6. Deploy. Pushes under \`author-docs/**\` and plugin source trigger a documentation build.

## Owner-only article publishing

The public documentation is read-only. The \`/admin\` route is a separate owner editor; it does not trust a client-supplied GitHub username or token.

The Pages Functions exchange GitHub OAuth codes on the server, validate that the GitHub login is exactly \`Thegowda0\`, check repository write permission, and store the resulting short-lived token in a Cloudflare KV namespace. The browser receives only an HttpOnly session cookie. Article additions, edits and removals are committed to \`author-docs/docs.json\` on \`main\`, which triggers a normal Pages rebuild.

### One-time GitHub OAuth app

Create a GitHub OAuth App while signed in as the repository owner:

- Application name: \`HelpCenter Author Docs\`
- Homepage URL: \`https://helpcenter-author-docs.pages.dev\`
- Authorization callback URL: \`https://helpcenter-author-docs.pages.dev/api/auth/callback\`
- Requested scope: \`public_repo\` (the app asks for this limited scope)

If the Pages hostname changes, update the OAuth callback URL to match exactly.

### Cloudflare Pages bindings

In Cloudflare Dashboard → Workers & Pages → \`helpcenter-author-docs\` → Settings → Functions:

1. Create a Workers KV namespace, for example \`helpcenter-docs-sessions\`.
2. Add a KV namespace binding with variable name \`DOCS_SESSIONS\`.
3. Add environment variable \`GITHUB_OAUTH_CLIENT_ID\` with the OAuth app client ID.
4. Add secret \`GITHUB_OAUTH_CLIENT_SECRET\` with the OAuth app client secret.
5. Save and redeploy Pages so the Functions use the new bindings.

Do not put the client secret or an access token in source files, build variables, browser JavaScript, or GitHub commits. The OAuth client ID is not a secret; the client secret must be stored as a Cloudflare secret. Sessions expire after eight hours.

### Authorization rules

- Only the GitHub login \`Thegowda0\` is accepted.
- The API independently checks that the signed-in account is the repository owner and has push permission.
- All write and sign-out requests require a same-origin browser request.
- OAuth state is random and verified on callback.
- The GitHub access token remains in KV; it is never returned to the browser.
- GitHub is the durable source of truth. Successful saves create commits on \`main\`; Pages then rebuilds the static site.
- The static documentation can remain publicly readable. The editor API is separately owner-gated. Use Cloudflare Access too if the reading content itself must be private.

## Content model

Human-authored articles live in \`docs.json\`. Each article has:

- \`id\`: stable lowercase URL-safe ID.
- \`section\`: navigation group.
- \`title\`: page heading.
- \`summary\`: short overview.
- \`body\`: Markdown subset rendered by the portal.

The editor supports create, edit and remove. Deleting an article is a Git commit and is recoverable through repository history. Reserved route IDs (home, admin, reference, deployment) cannot be used for an article.

## Source reference and coverage

The build script scans PHP and JavaScript source for classes, methods, functions, WordPress hooks, AJAX actions, and literal option/setting keys. Each inventory item links to a source line. The generated inventory is a navigation aid, not a verified explanation. Human-authored guides must still describe inputs, permission checks, side effects, data ownership, lifecycle, failure behavior, setup and safe recovery.

## Moving to another author website

Copy \`author-docs/\` to the future author-site repository, keep the Pages build command/output settings, and update the fixed repository/owner constants in \`functions/_lib/github.js\` and the OAuth callback configuration. Re-create the KV binding and OAuth secrets on the new Pages project.
