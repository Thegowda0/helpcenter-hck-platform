import {
  OWNER, REPOSITORY, SESSION_COOKIE, STATE_COOKIE, SESSION_TTL,
  cookieHeader, cookieValue, githubRequest, missingConfig, redirect, verifyRepositoryWrite
} from "../../_lib/github.js";

export async function onRequestGet({ request, env }) {
  const url = new URL(request.url);
  const clearState = [
    cookieHeader(STATE_COOKIE, "", { path: "/", maxAge: 0 }),
    cookieHeader("hc_docs_oauth_state", "", { path: "/api/auth/", maxAge: 0 })
  ];
  const fail = code => redirect(new URL("/?admin=1&error=" + encodeURIComponent(code), request.url).toString(), {
    "Set-Cookie": clearState
  });

  if (missingConfig(env).length) return fail("server_not_configured");
  const state = url.searchParams.get("state") || "";
  const expected = cookieValue(request, STATE_COOKIE);
  const providerError = url.searchParams.get("error") || "";

  // Provider errors cannot create a session. Surface them before state validation
  // so a denied authorization is not mislabeled as a missing state parameter.
  if (providerError) {
    const safeError = /^[a-z0-9_-]{1,80}$/i.test(providerError)
      ? providerError.toLowerCase()
      : "unknown";
    console.warn("[docs-oauth] GitHub authorization error", {
      error: safeError,
      hasState: !!state,
      hasStateCookie: !!expected
    });
    return fail("github_authorization_error_" + safeError);
  }

  if (!state) {
    // Never accept a callback without state. Keep the diagnostic free of codes,
    // state values, cookies, or tokens so it is safe to expose to the admin UI.
    const diagnostic = expected
      ? "oauth_state_missing_from_callback_cookie_present"
      : "oauth_state_missing_from_callback_cookie_missing";
    console.warn("[docs-oauth] Callback missing state", {
      hasCode: !!url.searchParams.get("code"),
      hasStateCookie: !!expected,
      host: url.host
    });
    return fail(diagnostic);
  }
  if (!expected) return fail("oauth_state_cookie_missing");
  if (state !== expected) return fail("oauth_state_cookie_mismatch");
  const code = url.searchParams.get("code");
  if (!code) return fail("missing_oauth_code");

  const tokenResponse = await fetch("https://github.com/login/oauth/access_token", {
    method: "POST",
    headers: {
      "Accept": "application/json",
      "Content-Type": "application/json",
      "User-Agent": "HelpCenter-Author-Docs"
    },
    body: JSON.stringify({
      client_id: env.GITHUB_OAUTH_CLIENT_ID,
      client_secret: env.GITHUB_OAUTH_CLIENT_SECRET,
      code,
      redirect_uri: new URL("/api/auth/callback", request.url).toString()
    })
  });
  if (!tokenResponse.ok) return fail("github_token_exchange_failed");
  const tokenData = await tokenResponse.json();
  if (!tokenData.access_token) return fail("github_token_missing");

  const userResponse = await githubRequest(tokenData.access_token, "https://api.github.com/user");
  if (!userResponse.ok) return fail("github_identity_check_failed");
  const user = await userResponse.json();
  if (String(user.login || "").toLowerCase() !== OWNER.toLowerCase()) return fail("repository_owner_only");

  const canWrite = await verifyRepositoryWrite(tokenData.access_token);
  if (!canWrite) return fail("repository_write_permission_missing");

  const sid = crypto.randomUUID();
  await env.DOCS_SESSIONS.put("session:" + sid, JSON.stringify({
    token: tokenData.access_token,
    login: user.login,
    created_at: new Date().toISOString()
  }), { expirationTtl: SESSION_TTL });

  const sessionCookie = cookieHeader(SESSION_COOKIE, sid, { path: "/api/", maxAge: SESSION_TTL });
  return redirect(new URL("/?admin=1&login=success", request.url).toString(), {
    "Set-Cookie": [...clearState, sessionCookie]
  });
}
