import { STATE_COOKIE, cookieHeader, missingConfig, redirect } from "../../_lib/github.js";

export async function onRequestGet({ request, env }) {
  if (missingConfig(env).length) return redirect(new URL("/admin?setup=1", request.url).toString());
  const stateBytes = crypto.getRandomValues(new Uint8Array(32));
  const state = Array.from(stateBytes, x => x.toString(16).padStart(2, "0")).join("");
  const callback = new URL("/api/auth/callback", request.url).toString();
  const target = new URL("https://github.com/login/oauth/authorize");
  target.searchParams.set("client_id", env.GITHUB_OAUTH_CLIENT_ID);
  target.searchParams.set("redirect_uri", callback);
  target.searchParams.set("scope", "public_repo");
  target.searchParams.set("state", state);
  target.searchParams.set("allow_signup", "false");
  // Send exactly one cookie on the authorization redirect. The legacy
  // cookie was retired when STATE_COOKIE was versioned; clearing it here
  // creates an unnecessary second Set-Cookie header on the critical hop.
  return redirect(target.toString(), {
    "Set-Cookie": cookieHeader(STATE_COOKIE, state, { path: "/api/auth/callback", maxAge: 600 })
  });
}
