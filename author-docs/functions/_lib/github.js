export const OWNER = "Thegowda0";
export const REPOSITORY = "Thegowda0/helpcenter-hck-platform";
export const DOCS_PATH = "author-docs/docs.json";
export const SESSION_COOKIE = "hc_docs_session";
export const STATE_COOKIE = "hc_docs_oauth_state_v2";
export const SESSION_TTL = 60 * 60 * 8;

export function json(data, status = 200, headers = {}) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json; charset=utf-8", "Cache-Control": "no-store", ...headers }
  });
}
export function redirect(location, headers = {}) {
  const responseHeaders = new Headers({ Location: location, "Cache-Control": "no-store" });
  for (const [name, value] of Object.entries(headers)) {
    if (Array.isArray(value)) value.forEach(item => responseHeaders.append(name, item));
    else responseHeaders.set(name, value);
  }
  return new Response(null, { status: 302, headers: responseHeaders });
}
export function cookieValue(request, name) {
  const raw = request.headers.get("Cookie") || "";
  for (const part of raw.split(";")) {
    const item = part.trim();
    const at = item.indexOf("=");
    if (at < 0) continue;
    if (item.slice(0, at) === name) return decodeURIComponent(item.slice(at + 1));
  }
  return "";
}
export function cookieHeader(name, value, options = {}) {
  const parts = [name + "=" + encodeURIComponent(value), "Path=" + (options.path || "/api/"), "Secure", "HttpOnly", "SameSite=Lax"];
  if (Number.isFinite(options.maxAge)) parts.push("Max-Age=" + options.maxAge);
  return parts.join("; ");
}
export function missingConfig(env) {
  const missing = [];
  if (!env.GITHUB_OAUTH_CLIENT_ID) missing.push("GITHUB_OAUTH_CLIENT_ID");
  if (!env.GITHUB_OAUTH_CLIENT_SECRET) missing.push("GITHUB_OAUTH_CLIENT_SECRET");
  if (!env.DOCS_SESSIONS) missing.push("DOCS_SESSIONS KV binding");
  return missing;
}
export function sameOrigin(request) {
  const origin = request.headers.get("Origin");
  return !!origin && origin === new URL(request.url).origin;
}
export async function githubRequest(token, url, init = {}) {
  const headers = new Headers(init.headers || {});
  headers.set("Authorization", "Bearer " + token);
  headers.set("Accept", "application/vnd.github+json");
  headers.set("X-GitHub-Api-Version", "2022-11-28");
  headers.set("User-Agent", "HelpCenter-Author-Docs");
  return fetch(url, { ...init, headers });
}
export async function ownerSession(request, env) {
  if (!env.DOCS_SESSIONS) return null;
  const sid = cookieValue(request, SESSION_COOKIE);
  if (!sid || !/^[a-f0-9-]{36}$/i.test(sid)) return null;
  const raw = await env.DOCS_SESSIONS.get("session:" + sid);
  if (!raw) return null;
  let saved;
  try { saved = JSON.parse(raw); } catch { await env.DOCS_SESSIONS.delete("session:" + sid); return null; }
  if (!saved.token || String(saved.login || "").toLowerCase() !== OWNER.toLowerCase()) {
    await env.DOCS_SESSIONS.delete("session:" + sid);
    return null;
  }
  const response = await githubRequest(saved.token, "https://api.github.com/user");
  if (!response.ok) { await env.DOCS_SESSIONS.delete("session:" + sid); return null; }
  const user = await response.json();
  if (String(user.login || "").toLowerCase() !== OWNER.toLowerCase()) {
    await env.DOCS_SESSIONS.delete("session:" + sid);
    return null;
  }
  return { sid, token: saved.token, login: user.login };
}
export async function verifyRepositoryWrite(token) {
  const response = await githubRequest(token, "https://api.github.com/repos/" + REPOSITORY);
  if (!response.ok) return false;
  const repo = await response.json();
  return String(repo.owner?.login || "").toLowerCase() === OWNER.toLowerCase() && repo.permissions?.push === true;
}
