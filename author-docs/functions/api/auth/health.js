import { STATE_COOKIE, SESSION_COOKIE, cookieValue, json } from "../../_lib/github.js";

const BUILD_ID = "oauth-cookie-probe-2026-12-30-1";
const noStore = {
  "Cache-Control": "no-store, private, max-age=0",
  "CDN-Cache-Control": "no-store",
  "Cloudflare-CDN-Cache-Control": "no-store",
  "Pragma": "no-cache",
  "Expires": "0",
  "Vary": "Cookie"
};

export async function onRequestGet({ request, env }) {
  const cookies = request.headers.get("Cookie") || "";
  const statePresent = !!cookieValue(request, STATE_COOKIE);
  const sessionPresent = !!cookieValue(request, SESSION_COOKIE);
  const configured = {
    githubClientId: !!env.GITHUB_OAUTH_CLIENT_ID,
    githubClientSecret: !!env.GITHUB_OAUTH_CLIENT_SECRET,
    docsSessionsKv: !!env.DOCS_SESSIONS
  };
  return json({
    service: "helpcenter-author-docs-oauth",
    build: BUILD_ID,
    functionRouting: "active",
    configured,
    stateCookie: statePresent ? "received" : "not_received",
    sessionCookie: sessionPresent ? "received" : "not_received",
    anyCookieHeader: !!cookies,
    cache: "disabled"
  }, 200, noStore);
}
