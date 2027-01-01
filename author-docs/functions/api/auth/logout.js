import { SESSION_COOKIE, cookieHeader, cookieValue, json, ownerSession, sameOrigin } from "../../_lib/github.js";

export async function onRequestPost({ request, env }) {
  if (!sameOrigin(request)) return json({ error: "Cross-origin logout request rejected." }, 403);
  const sid = cookieValue(request, SESSION_COOKIE);
  if (sid && env.DOCS_SESSIONS) await env.DOCS_SESSIONS.delete("session:" + sid);
  return json({ success: true }, 200, { "Set-Cookie": cookieHeader(SESSION_COOKIE, "", { path: "/api/", maxAge: 0 }) });
}
