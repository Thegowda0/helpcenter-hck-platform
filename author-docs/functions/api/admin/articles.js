import {
  DOCS_PATH, OWNER, REPOSITORY, githubRequest, json, ownerSession, sameOrigin, verifyRepositoryWrite
} from "../../_lib/github.js";

function decodeContent(value) {
  const binary = atob(String(value || "").replace(/\s/g, ""));
  const bytes = Uint8Array.from(binary, c => c.charCodeAt(0));
  return new TextDecoder().decode(bytes);
}
function encodeContent(value) {
  const bytes = new TextEncoder().encode(value);
  let binary = "";
  for (let i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
  return btoa(binary);
}
async function loadDocs(token) {
  const response = await githubRequest(token, "https://api.github.com/repos/" + REPOSITORY + "/contents/" + DOCS_PATH + "?ref=main");
  if (!response.ok) throw new Error("Could not read the current documentation from GitHub (HTTP " + response.status + ").");
  const file = await response.json();
  return { file, articles: JSON.parse(decodeContent(file.content)) };
}
async function saveDocs(token, file, articles, message) {
  const response = await githubRequest(token, "https://api.github.com/repos/" + REPOSITORY + "/contents/" + DOCS_PATH, {
    method: "PUT",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      message: message.slice(0, 120),
      content: encodeContent(JSON.stringify(articles, null, 2) + "\n"),
      sha: file.sha,
      branch: "main"
    })
  });
  const result = await response.json().catch(() => ({}));
  if (response.status === 409 || response.status === 422) throw new Error("GitHub rejected the update because the document changed or the commit could not be applied. Reload /admin and retry against the latest version.");
  if (!response.ok) throw new Error(result.message || ("GitHub could not commit the documentation (HTTP " + response.status + ")."));
  return result;
}
async function authorized(request, env) {
  if (!sameOrigin(request)) return { error: json({ error: "Cross-origin request rejected." }, 403) };
  const session = await ownerSession(request, env);
  if (!session) return { error: json({ error: "Owner authentication expired. Sign in with the repository owner GitHub account again." }, 401) };
  if (!(await verifyRepositoryWrite(session.token))) return { error: json({ error: "The authenticated account no longer has write permission to the documentation repository." }, 403) };
  return { session };
}
function cleanArticle(input, allowedCategories) {
  const article = {
    id: String(input?.id || "").trim().toLowerCase(),
    kind: String(input?.kind || "article").trim().toLowerCase(),
    section: String(input?.section || input?.category || "").trim(),
    title: String(input?.title || "").trim(),
    summary: String(input?.summary || "").trim(),
    body: String(input?.body || "")
  };
  if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(article.id) || article.id.length > 80) throw new Error("Article ID must use lowercase letters, numbers and hyphens.");
  if (["home", "admin", "reference", "deployment"].includes(article.id)) throw new Error("That article ID is reserved by the documentation website.");
  if (!["article", "page"].includes(article.kind)) throw new Error("Content type must be Article or Page.");
  if (!article.section || !allowedCategories.includes(article.section)) throw new Error("Choose an existing category. Create categories separately in Admin → Categories.");
  if (!article.title || article.title.length > 160) throw new Error("Enter a title (maximum 160 characters).");
  if (!article.summary || article.summary.length > 320) throw new Error("Enter a summary (maximum 320 characters).");
  if (!article.body.trim() || article.body.length > 30000) throw new Error("Page body is required and must be no more than 30,000 characters.");
  return article;
}
async function loadCategories(token) {
  const response = await githubRequest(token, "https://api.github.com/repos/" + REPOSITORY + "/contents/author-docs/categories.json?ref=main");
  if (!response.ok) throw new Error("Could not read documentation categories from GitHub (HTTP " + response.status + ").");
  const file = await response.json();
  const binary = atob(String(file.content || "").replace(/\\s/g, ""));
  const bytes = Uint8Array.from(binary, c => c.charCodeAt(0));
  const categories = JSON.parse(new TextDecoder().decode(bytes));
  if (!Array.isArray(categories)) throw new Error("The categories file is invalid.");
  return categories;
}

export async function onRequestPost({ request, env }) {
  const auth = await authorized(request, env);
  if (auth.error) return auth.error;
  let payload;
  try { payload = await request.json(); } catch { return json({ error: "Request body must be valid JSON." }, 400); }
  let article;
  let allowedCategories;
  try { allowedCategories = await loadCategories(auth.session.token); article = cleanArticle(payload.article, allowedCategories); } catch (e) { return json({ error: e.message }, 400); }
  try {
    const { file, articles } = await loadDocs(auth.session.token);
    if (!Array.isArray(articles)) return json({ error: "The current docs.json is not an article array; update was stopped safely." }, 500);
    const index = articles.findIndex(item => item.id === article.id);
    if (index >= 0) articles[index] = article; else articles.push(article);
    await saveDocs(auth.session.token, file, articles, "docs: publish " + article.id);
    return json({ success: true, message: "Article committed to main. Cloudflare Pages will rebuild the documentation from the new commit.", article_id: article.id });
  } catch (e) { return json({ error: e.message || "Documentation commit failed." }, 502); }
}
export async function onRequestDelete({ request, env }) {
  const auth = await authorized(request, env);
  if (auth.error) return auth.error;
  const id = new URL(request.url).searchParams.get("id") || "";
  if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(id) || ["home", "admin", "reference", "deployment"].includes(id)) return json({ error: "Invalid or reserved article ID." }, 400);
  try {
    const { file, articles } = await loadDocs(auth.session.token);
    if (!Array.isArray(articles)) return json({ error: "The current docs.json is not an article array; deletion was stopped safely." }, 500);
    const next = articles.filter(item => item.id !== id);
    if (next.length === articles.length) return json({ error: "Article not found." }, 404);
    await saveDocs(auth.session.token, file, next, "docs: remove " + id);
    return json({ success: true, message: "Article removal committed to main. Cloudflare Pages will rebuild without it.", article_id: id });
  } catch (e) { return json({ error: e.message || "Documentation removal failed." }, 502); }
}
