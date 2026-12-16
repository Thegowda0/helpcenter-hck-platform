---
name: helpcenter-public-knowledge
description: Search and retrieve published public HelpCenter documentation.
---

# HelpCenter Public Knowledge

Use this skill to answer questions from the site's official published HelpCenter documentation.

## Public API

Base URL: `/wp-json/hc/v1/`

- Search articles: `GET /wp-json/hc/v1/articles?search={query}&page=1&per_page=10`
- Read an article: `GET /wp-json/hc/v1/articles/{slug}`
- List published categories: `GET /wp-json/hc/v1/categories`
- Check API availability: `GET /wp-json/hc/v1/status`

Search phrases must be 2–150 characters. `per_page` is limited to 20. Search results contain canonical public article URLs; use those URLs when citing the source. The article endpoint returns content only for currently published, visible articles.

## Browser tools

When the page supports WebMCP, the browser may expose:

- `search_help_articles`: search published articles and return canonical URLs.
- `get_help_article`: read the published article for a given slug.

## Safety and scope

This API and its tools are read-only. They expose published knowledge articles and categories only. They do not expose HCK tickets, HelpCenter customer conversations, customer identities, agent accounts, private notes, attachments, admin settings, or operational dashboards. Do not infer private support state from public documentation. When an answer is not in a published article, say so and direct the visitor to the normal HelpCenter contact page.
