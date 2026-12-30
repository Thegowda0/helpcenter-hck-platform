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
const categoriesApi = read("functions/api/admin/categories.js");
const categories = JSON.parse(read("categories.json"));
const changelog = JSON.parse(read("changelog.json"));
const loginModule = await import("../functions/api/auth/login.js");
const stateCheckModule = await import("../functions/api/auth/state-check.js");
const healthModule = await import("../functions/api/auth/health.js");
const callbackModule = await import("../functions/api/auth/callback.js");
const app = read("app.js");
const css = read("styles.css");
const html = read("index.html");
const adminHtml = read("admin/index.html");
const redirects = read("_redirects");
const docs = JSON.parse(read("docs.json"));
const buildText = read("scripts/build.mjs");

assert.match(helper, /export const OWNER = "Thegowda0"/);
assert.match(helper, /export const REPOSITORY = "Thegowda0\/helpcenter-hck-platform"/);
assert.match(helper, /SESSION_TTL = 60 \* 60 \* 8/);
assert.match(callback, /user\.login[\s\S]*OWNER\.toLowerCase/);
assert.match(callback, /verifyRepositoryWrite\(tokenData\.access_token\)/);
assert.match(callback, /env\.DOCS_SESSIONS\.put/);
assert.match(callback, /oauth_state_missing_from_callback_cookie_present/);
assert.match(callback, /hasStateCookie: !!expected/);
assert.match(callback, /github_authorization_error_/);
assert.match(login, /scope.*public_repo|public_repo/);
assert.match(login, /target\.searchParams\.set\("state", state\)/);
assert.match(login, /same-origin page/);
assert.match(login, /Cloudflare-CDN-Cache-Control/);
assert.match(session, /login: session\.login/);
assert.doesNotMatch(session, /token:\s*session\.token/);
assert.match(adminApi, /sameOrigin\(request\)/);
assert.match(adminApi, /ownerSession\(request, env\)/);
assert.match(adminApi, /verifyRepositoryWrite\(session\.token\)/);
assert.match(adminApi, /branch:\s*"main"/);
assert.match(helper, /DOCS_PATH = "author-docs\/docs\.json"/);
assert.match(adminApi, /loadCategories\(auth\.session\.token\)/);
assert.match(adminApi, /allowedCategories\.includes\(article\.section\)/);
assert.match(categoriesApi, /sameOrigin\(request\)/);
assert.match(categoriesApi, /ownerSession\(request, env\)/);
assert.match(categoriesApi, /verifyRepositoryWrite\(session\.token\)/);
assert.match(categoriesApi, /Move those articles to another category first/);
assert.ok(categories.length >= 8);
assert.ok([...new Set(JSON.parse(read("docs.json")).map(x => x.section))].every(x => categories.includes(x)));
assert.ok(changelog.length > 0);
assert.ok(changelog.every(entry => /^\d{4}-\d{2}-\d{2}$/.test(entry.date) && entry.title && Array.isArray(entry.items)));

assert.match(app, /location\.pathname==="\/admin"/);
assert.match(app, /location\.pathname==="\/admin\/"/);
assert.match(app, /function isAdminRoute\(\)/);
assert.match(app, /async function init\(\)\s*\{\s*if\(isAdminRoute\(\)\)/);
assert.doesNotMatch(app, /async async function init/);
assert.match(app, /if\(isAdminRoute\(\)\)\{route\(\);return\}/);
assert.match(app, /await loadAdminDocs\(\)/);
assert.match(app, /renderAdminList\("article"\)/);
assert.match(app, /renderAdminList\("page"\)/);
assert.match(app, /get\("admin"\)==="1"/);
assert.match(app, /Continue with GitHub/);
assert.match(app, /function renderContentEditor\(kind,id\)/);
assert.match(app, /function renderCategories\(\)/);
assert.match(app, /data-remove=/);
assert.match(app, /data-remove-category=/);
assert.match(app, /function initPublicSearch\(\)/);
assert.match(app, /function readingGuideOrder\(\)/);
assert.doesNotMatch(app, /START HERE · STEP-BY-STEP HANDBOOK|reading-start/);
assert.match(app, /doc-pagination-links/);
assert.match(app, /function renderChangelog\(\)/);
assert.match(html, /href="#changelog"/);
assert.match(css, /\.home-library-heading/);
assert.match(app, /function renderChangelog\(\)/);
assert.match(app, /Restart from installation/);
assert.match(app, /changelogs=Array\.isArray\(ch\)\?ch:\[\]/);
assert.match(app, /classList\.add\("search-open"\)/);
assert.match(app, /searchResults/);
assert.match(app, /function deleteContent\(id,kind\)/);
assert.match(app, /\/api\/admin\/articles/);
assert.match(css, /@media\(max-width:760px\)/);
assert.match(css, /\.sidebar\.open/);
assert.match(css, /\.hero\[hidden\]\{display:none!important\}/);
assert.match(css, /\.admin-grid/);
assert.match(css, /\.admin-field textarea/);
assert.match(css, /\.article-body \.doc-table-wrap td\{background:#f8fafc;color:#172638\}/);
assert.match(css, /\.sidebar-close/);
assert.match(css, /\.search-results/);
assert.match(css, /\.hero\.search-open\{overflow:visible;z-index:30\}/);
assert.match(css, /\.doc-pagination-links/);
assert.match(css, /\.changelog-entry/);
assert.match(css, /\.admin-dashboard-grid/);
assert.match(html, /href="\/admin\/"/);
assert.match(html, /href="\/styles\.css"/);
assert.match(html, /src="\/app\.js(?:\?[^\"]*)?"/);
assert.match(html, /app\.js\?v=portal-20261230-guided-reading/);
assert.match(html, /id="searchResults"/);
assert.match(html, /id="sidebarClose"/);
assert.match(html, /href="#changelog"/);
assert.match(adminHtml, /id="content"/);
assert.match(adminHtml, /src="\/app\.js(?:\?[^\"]*)?"/);
assert.match(adminHtml, /app\.js\?v=portal-20261230-guided-reading/);
assert.match(adminHtml, /id="searchResults"/);
assert.match(adminHtml, /id="sidebarClose"/);
assert.match(adminHtml, /<title>Documentation Admin/);
assert.match(adminHtml, /id="hero"[^>]*hidden/);
assert.match(adminHtml, /Loading the owner dashboard/);
assert.match(app, /fetch\("\/docs\.json"\)/);
assert.match(app, /fetch\("\/reference\.json"\)/);
assert.match(app, /const tableSep=line=>/);
assert.ok(app.includes("doc-table-wrap"));
assert.ok(app.includes("<ol>"));
assert.match(buildText, /Scheduled event/);
assert.match(buildText, /changelog\.json/);
assert.match(read("../.github/workflows/author-docs.yml"), /new Function\(require\(/);
assert.match(css, /\.article-body \.doc-table-wrap/);
assert.match(css, /\.shell\.nav-open \.sidebar-backdrop/);
assert.match(redirects, /^\/admin \/admin\/ 301/m);
assert.doesNotMatch(redirects, /^\/admin\/ \/\?admin=1/m);
assert.ok(buildText.includes('path.join(here,"..","admin","index.html")'));
assert.ok(docs.some(x => x.id === "documentation-admin"));
assert.ok(docs.some(x => x.id === "index-manager-internals"));
assert.ok(docs.some(x => x.id === "live-support-lifecycle-internals"));
assert.match(buildText, /add_shortcode/);
assert.match(buildText, /register_rest_route/);
assert.match(buildText, /add_rewrite_rule/);
assert.match(buildText, /WP_CLI::add_command/);

const { onRequestPost, onRequestDelete } = await import("../functions/api/admin/articles.js");
const base = "https://helpcenter-author-docs.pages.dev";

const oauthEnv = {
  GITHUB_OAUTH_CLIENT_ID: "test-client-id",
  GITHUB_OAUTH_CLIENT_SECRET: "test-client-secret",
  DOCS_SESSIONS: { put: async () => {} }
};
const loginResponse = await loginModule.onRequestGet({
  request: new Request(base + "/api/auth/login"),
  env: oauthEnv
});
assert.equal(loginResponse.status, 200, "login must first return a same-origin cookie verification page");
assert.equal(loginResponse.headers.get("Location"), null, "login must not leave for GitHub before cookie verification");
assert.match(loginResponse.headers.get("Cache-Control") || "", /no-store/, "login response must not be cached");
assert.match(loginResponse.headers.get("Cloudflare-CDN-Cache-Control") || "", /no-store/, "Cloudflare edge caching must be disabled for login");
const loginHtml = await loginResponse.text();
const authorizeMatch = loginHtml.match(/const authorizeUrl=("https:\/\/github\.com[^"]+");/);
assert.ok(authorizeMatch, "login page must hold the GitHub authorization URL until the cookie probe succeeds");
const authorizeUrl = new URL(JSON.parse(authorizeMatch[1]));
assert.equal(authorizeUrl.origin, "https://github.com");
assert.equal(authorizeUrl.pathname, "/login/oauth/authorize");
assert.match(authorizeUrl.searchParams.get("state") || "", /^[a-f0-9]{64}$/, "login must send a high-entropy state value");
assert.equal(authorizeUrl.searchParams.get("redirect_uri"), base + "/api/auth/callback");
const setCookie = loginResponse.headers.get("Set-Cookie") || "";
assert.match(setCookie, new RegExp("hc_docs_oauth_state_v2=" + authorizeUrl.searchParams.get("state")));
assert.match(setCookie, /Path=\//, "state cookie must be available at the root callback path");
assert.match(loginHtml, /fetch\("\/api\/auth\/state-check"/);
assert.match(loginHtml, /window\.location\.replace\(authorizeUrl\)/);
const cookiePair = setCookie.split(";")[0];
const cookieProbe = await stateCheckModule.onRequestGet({
  request: new Request(base + "/api/auth/state-check", { headers: { Cookie: cookiePair } }),
  env: oauthEnv
});
assert.equal(cookieProbe.status, 200, "state check must confirm a cookie delivered by the login response");
assert.equal((await cookieProbe.json()).cookiePresent, true);
const missingCookieProbe = await stateCheckModule.onRequestGet({
  request: new Request(base + "/api/auth/state-check"),
  env: oauthEnv
});
assert.equal(missingCookieProbe.status, 409, "state check must detect when the browser did not retain the cookie");
assert.equal((await missingCookieProbe.json()).cookiePresent, false);
assert.match(cookieProbe.headers.get("Cache-Control") || "", /no-store/, "cookie probe must not be cached");

const healthResponse = await healthModule.onRequestGet({
  request: new Request(base + "/api/auth/health"),
  env: oauthEnv
});
assert.equal(healthResponse.status, 200);
const healthData = await healthResponse.json();
assert.equal(healthData.build, "oauth-cookie-probe-2026-12-30-1");
assert.equal(healthData.functionRouting, "active");
assert.deepEqual(healthData.configured, {
  githubClientId: true,
  githubClientSecret: true,
  docsSessionsKv: true
});
assert.equal(healthData.stateCookie, "not_received");
assert.doesNotMatch(JSON.stringify(healthData), /test-secret|access_token|hc_docs_oauth_state_v2=[a-f0-9]/);
assert.match(healthResponse.headers.get("Cache-Control") || "", /no-store/);

const deniedCallback = await callbackModule.onRequestGet({
  request: new Request(base + "/api/auth/callback?error=access_denied"),
  env: oauthEnv
});
assert.equal(deniedCallback.status, 302);
assert.match(deniedCallback.headers.get("Location") || "", /\/admin\/\?error=/);
assert.match(deniedCallback.headers.get("Location") || "", /github_authorization_error_access_denied/,
  "provider denial must not be mislabeled as missing state");

const missingStateCallback = await callbackModule.onRequestGet({
  request: new Request(base + "/api/auth/callback?code=dummy-code", {
    headers: { Cookie: "hc_docs_oauth_state_v2=dummy-state" }
  }),
  env: oauthEnv
});
assert.equal(missingStateCallback.status, 302);
assert.match(missingStateCallback.headers.get("Location") || "", /oauth_state_missing_from_callback_cookie_present/,
  "callback must explain when state is missing but browser cookie remains");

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
