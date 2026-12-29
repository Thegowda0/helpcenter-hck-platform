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
  return redirect(target.toString(), {
    "Set-Cookie": [
      cookieHeader("hc_docs_oauth_state", "", { path: "/api/auth/", maxAge: 0 }),
      cookieHeader(STATE_COOKIE, state, { path: "/", maxAge: 600 })
    ]
  });
}
