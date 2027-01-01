import { STATE_COOKIE, cookieHeader, missingConfig, redirect } from "../../_lib/github.js";

const noStoreHeaders = {
  "Cache-Control": "no-store, private, max-age=0",
  "CDN-Cache-Control": "no-store",
  "Cloudflare-CDN-Cache-Control": "no-store",
  "Pragma": "no-cache",
  "Expires": "0",
  "Vary": "Cookie",
  "X-Content-Type-Options": "nosniff",
  "Referrer-Policy": "no-referrer",
  "X-Robots-Tag": "noindex, nofollow"
};

export async function onRequestGet({ request, env }) {
  if (missingConfig(env).length) {
    return redirect(new URL("/admin/?setup=1", request.url).toString());
  }

  const stateBytes = crypto.getRandomValues(new Uint8Array(32));
  const state = Array.from(stateBytes, x => x.toString(16).padStart(2, "0")).join("");
  const callback = new URL("/api/auth/callback", request.url).toString();
  const target = new URL("https://github.com/login/oauth/authorize");
  target.searchParams.set("client_id", env.GITHUB_OAUTH_CLIENT_ID);
  target.searchParams.set("redirect_uri", callback);
  target.searchParams.set("scope", "public_repo");
  target.searchParams.set("state", state);
  target.searchParams.set("allow_signup", "false");

  // Do not redirect to GitHub immediately. First return a same-origin page so
  // the browser can store the HttpOnly cookie, then verify it server-side.
  // This distinguishes a dropped Set-Cookie header from a later OAuth failure.
  const nonceBytes = crypto.getRandomValues(new Uint8Array(16));
  const nonce = Array.from(nonceBytes, x => x.toString(16).padStart(2, "0")).join("");
  const authorizeUrl = JSON.stringify(target.toString()).replace(/</g, "\\u003c");
  const html = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Preparing secure GitHub sign-in</title>
<style>
:root{color-scheme:light dark}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font:16px/1.55 system-ui,-apple-system,Segoe UI,sans-serif;background:#f4f6fb;color:#172033}.panel{width:min(100%,520px);padding:32px;border:1px solid #e1e6f0;border-radius:18px;background:#fff;box-shadow:0 16px 48px #17203312}h1{font-size:22px;margin:0 0 10px}.muted{color:#5e687b}.status{margin:22px 0;padding:14px;border-radius:10px;background:#eef4ff;color:#214d91}.detail{display:none;margin:16px 0;color:#8b351d}.link{display:inline-block;margin-top:12px;color:#2459ad;font-weight:650}@media(prefers-color-scheme:dark){body{background:#111827;color:#f3f4f6}.panel{background:#1f2937;border-color:#374151}.muted{color:#c2cad6}.status{background:#1e3a5f;color:#dbeafe}.link{color:#93c5fd}}
</style>
</head>
<body>
<main class="panel">
<h1>Preparing secure GitHub sign-in</h1>
<p class="muted">Checking that this browser can retain the temporary sign-in security cookie before continuing to GitHub.</p>
<div id="status" class="status" role="status" aria-live="polite">Checking browser session…</div>
<p id="detail" class="detail">The site did not receive its temporary sign-in cookie. GitHub sign-in has not been started. A browser privacy setting or an edge/cache rule may be preventing the cookie from being stored. No GitHub credentials have been requested or changed.</p>
<a class="link" href="/?admin=1">Return to documentation admin</a>
</main>
<script nonce="${nonce}">
const statusNode=document.getElementById("status");
const detailNode=document.getElementById("detail");
const authorizeUrl=${authorizeUrl};
(async()=>{
  try{
    const response=await fetch("/api/auth/state-check",{method:"GET",credentials:"same-origin",cache:"no-store",headers:{"Accept":"application/json"}});
    const result=await response.json().catch(()=>({}));
    if(!response.ok||result.cookiePresent!==true)throw new Error("state_cookie_not_received");
    statusNode.textContent="Browser cookie verified. Redirecting to GitHub…";
    window.location.replace(authorizeUrl);
  }catch(error){
    statusNode.textContent="Could not verify the sign-in cookie.";
    detailNode.style.display="block";
  }
})();
</script>
</body>
</html>`;

  return new Response(html, {
    status: 200,
    headers: {
      ...noStoreHeaders,
      "Content-Type": "text/html; charset=utf-8",
      "Content-Security-Policy": `default-src 'none'; script-src 'nonce-${nonce}'; style-src 'unsafe-inline'; connect-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'`,
      "Set-Cookie": cookieHeader(STATE_COOKIE, state, { path: "/", maxAge: 600 })
    }
  });
}
