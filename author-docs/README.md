# HelpCenter Author Documentation Portal

This is a standalone Cloudflare Pages site. It is not part of the WordPress plugin runtime or plugin ZIP.

## Cloudflare Pages deployment

1. In Cloudflare, open **Workers & Pages → Create → Pages → Connect to Git**.
2. Connect the public repository `Thegowda0/helpcenter-hck-platform`.
3. Set the production branch to `main`.
4. Set **Root directory** to `author-docs`.
5. Set **Build command** to `npm run build`.
6. Set **Build output directory** to `dist`.
7. Deploy. Every push affecting this directory will rebuild the portal.

The portal can later be moved to a dedicated author-site repository by copying this directory and changing the source path in the build script.

## Restricting access

The repository is public, so do not put secrets, API keys, customer information, or private operational values in this site. To make the deployed portal author-only, create a Cloudflare Access application for its Pages hostname and allow only the author's verified identity/email. Test in a private browser session before treating it as protected.

## Documentation coverage

The portal has curated implementation guides and a generated source reference. The generator inventories PHP classes, methods, functions, WordPress hooks, AJAX action names, and JavaScript functions from the plugin source tree. An inventory entry is a source map, not a claim that its behavior is fully explained. Each item must be reviewed and expanded into a verified guide as the audit progresses.
