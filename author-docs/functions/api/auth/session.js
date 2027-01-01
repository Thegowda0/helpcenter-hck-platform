import { missingConfig, json, ownerSession } from "../../_lib/github.js";

export async function onRequestGet({ request, env }) {
  const missing = missingConfig(env);
  if (missing.length) return json({ configured: false, authenticated: false, missing });
  const session = await ownerSession(request, env);
  return json(session
    ? { configured: true, authenticated: true, login: session.login }
    : { configured: true, authenticated: false });
}
