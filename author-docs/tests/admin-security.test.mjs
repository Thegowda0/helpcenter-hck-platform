import assert from "node:assert/strict";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const read = p => fs.readFileSync(path.join(root, p), "utf8");

const helper = read("functions/_lib/github.js");
const callback = read("functions/api/auth/callback.js");
const login = read("functions/api/auth/login.js");
const session = read("functions/api/auth/session.js");
const adminApi = read("functions/api/admin/articles.js");
const app = read("app.js");
const css = read("styles.css");
const html = read("index.html");
const redirects = read("_redirects");
const docs = JSON.parse(read("docs.json"));
const buildText = read("scripts/build.mjs");

assert.match(helper, /export const OWNER = "Thegowda0"/);
assert.match(helper, /export const REPOSITORY = "Thegowda0\/helpcenter-hck-platform"/);
assert.match(helper, /SESSION_TTL = 60 \* 60 \* 8/);
assert.match(callback, /user\.login[\s\S]*OWNER\.toLowerCase/);
assert.match(callback, /verifyRepositoryWrite\(tokenData\.access_token\)/);
assert.match(callback, /env\.DOCS_SESSIONS\.put/);
assert.match(login, /scope.*public_repo|public_repo/);
assert.match(session, /login: session\.login/);
assert.doesNotMatch(session, /token:\s*session\.token/);
assert.match(adminApi, /sameOrigin\(request\)/);
assert.match(adminApi, /ownerSession\(request, env\)/);
assert.match(adminApi, /verifyRepositoryWrite\(session\.token\)/);
assert.match(adminApi, /branch:\s*"main"/);
assert.match(helper, /DOCS_PATH = "author-docs\/docs\.json"/);
assert.match(adminApi, /"home",\s*"admin",\s*"reference",\s*"deployment"/);

assert.match(app, /location\.pathname==="\/admin"/);
assert.match(app, /get\("admin"\)==="1"/);
assert.match(app, /Continue with GitHub/);
assert.match(app, /data-edit=/);
assert.match(app, /data-delete=/);
assert.match(app, /\/api\/admin\/articles/);
assert.match(css, /@media\(max-width:760px\)/);
assert.match(css, /\.sidebar\.open/);
assert.match(css, /\.admin-grid/);
assert.match(css, /\.admin-field textarea/);
assert.match(html, /href="\/\?admin=1"/);
assert.match(html, /href="\/styles\.css"/);
assert.match(html, /src="\/app\.js"/);
assert.match(app, /fetch\("\/docs\.json"\)/);
assert.match(app, /fetch\("\/reference\.json"\)/);
assert.match(app, /const tableSep=line=>/);
assert.ok(app.includes("doc-table-wrap"));
assert.ok(app.includes("<ol>"));
assert.match(buildText, /Scheduled event/);
assert.match(css, /\.article-body \.doc-table-wrap/);
assert.match(css, /\.shell\.nav-open \.sidebar-backdrop/);
assert.match(redirects, /^\/admin \/\?admin=1 302/m);
assert.match(redirects, /^\/admin\/ \/\?admin=1 302/m);
assert.ok(docs.some(x => x.id === "documentation-admin"));
assert.ok(docs.some(x => x.id === "index-manager-internals"));
assert.ok(docs.some(x => x.id === "live-support-lifecycle-internals"));
assert.match(buildText, /add_shortcode/);
assert.match(buildText, /register_rest_route/);
assert.match(buildText, /add_rewrite_rule/);
assert.match(buildText, /WP_CLI::add_command/);

const { onRequestPost, onRequestDelete } = await import("../functions/api/admin/articles.js");
const base = "https://helpcenter-author-docs.pages.dev";
const unauthPost = await onRequestPost({
  request: new Request(base + "/api/admin/articles", {
    method: "POST",
    headers: { Origin: base, "Content-Type": "application/json" },
    body: JSON.stringify({ article: { id: "attempt", section: "X", title: "X", summary: "X", body: "X" } })
  }),
  env: {}
});
assert.equal(unauthPost.status, 401, "anonymous article writes must be rejected");

const unauthDelete = await onRequestDelete({
  request: new Request(base + "/api/admin/articles?id=install", {
    method: "DELETE",
    headers: { Origin: base }
  }),
  env: {}
});
assert.equal(unauthDelete.status, 401, "anonymous article removal must be rejected");

const crossOrigin = await onRequestPost({
  request: new Request(base + "/api/admin/articles", {
    method: "POST",
    headers: { Origin: "https://attacker.example", "Content-Type": "application/json" },
    body: "{}"
  }),
  env: {}
});
assert.equal(crossOrigin.status, 403, "cross-origin writes must be rejected");

console.log("PASS: author admin is owner-gated, server-side token based, same-origin protected, and mobile layout hooks are present.");
