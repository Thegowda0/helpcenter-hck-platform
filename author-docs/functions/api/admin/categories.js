import { REPOSITORY, githubRequest, json, ownerSession, sameOrigin, verifyRepositoryWrite } from "../../_lib/github.js";

const FILE_PATH = "author-docs/categories.json";
const DOCS_PATH = "author-docs/docs.json";

function decodeContent(value) {
  const binary = atob(String(value || "").replace(/\\s/g, ""));
  const bytes = Uint8Array.from(binary, c => c.charCodeAt(0));
  return new TextDecoder().decode(bytes);
}
function encodeContent(value) {
  const bytes = new TextEncoder().encode(value);
  let binary = "";
  for (let i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
  return btoa(binary);
}
async function readFile(token, path) {
  const response = await githubRequest(token, "https://api.github.com/repos/" + REPOSITORY + "/contents/" + path + "?ref=main");
  if (!response.ok) throw new Error("Could not read " + path + " from GitHub (HTTP " + response.status + ").");
  return response.json();
}
async function authorized(request, env) {
  if (!sameOrigin(request)) return { error: json({ error: "Cross-origin request rejected." }, 403) };
  const session = await ownerSession(request, env);
  if (!session) return { error: json({ error: "Owner authentication expired. Sign in again." }, 401) };
  if (!(await verifyRepositoryWrite(session.token))) return { error: json({ error: "The authenticated account no longer has repository write permission." }, 403) };
  return { session };
}
export async function onRequestPut({ request, env }) {
  const auth = await authorized(request, env);
  if (auth.error) return auth.error;
  let payload;
  try { payload = await request.json(); } catch { return json({ error: "Request body must be valid JSON." }, 400); }
  if (!Array.isArray(payload.categories) || payload.categories.length < 1 || payload.categories.length > 40) {
    return json({ error: "Provide between 1 and 40 categories." }, 400);
  }
  const categories = payload.categories.map(value => String(value || "").trim());
  if (categories.some(name => name.length < 2 || name.length > 60 || /[<>]/.test(name))) {
    return json({ error: "Category names must be 2–60 characters and cannot contain angle brackets." }, 400);
  }
  if (new Set(categories.map(name => name.toLowerCase())).size !== categories.length) {
    return json({ error: "Category names must be unique (case-insensitive)." }, 400);
  }
  try {
    const [categoryFile, docsFile] = await Promise.all([
      readFile(auth.session.token, FILE_PATH),
      readFile(auth.session.token, DOCS_PATH)
    ]);
    const articles = JSON.parse(decodeContent(docsFile.content));
    if (!Array.isArray(articles)) return json({ error: "The current documentation index is invalid; category changes were stopped." }, 500);
    const used = [...new Set(articles.map(item => String(item.section || "").trim()).filter(Boolean))];
    const missing = used.filter(section => !categories.includes(section));
    if (missing.length) {
      return json({ error: "These categories still contain articles and cannot be removed yet: " + missing.join(", ") + ". Move those articles to another category first." }, 409);
    }
    const response = await githubRequest(auth.session.token, "https://api.github.com/repos/" + REPOSITORY + "/contents/" + FILE_PATH, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        message: "docs: update documentation categories",
        content: encodeContent(JSON.stringify(categories, null, 2) + "\n"),
        sha: categoryFile.sha,
        branch: "main"
      })
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.message || ("GitHub could not save categories (HTTP " + response.status + ")."));
    return json({ success: true, categories, message: "Categories committed to main. Cloudflare Pages will rebuild the portal." });
  } catch (error) {
    return json({ error: error.message || "Category update failed." }, 502);
  }
}
