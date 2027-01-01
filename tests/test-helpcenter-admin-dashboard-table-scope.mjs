import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(path, 'utf8');
const wrapper = read('helpcenter-hck-platform/helpcenter/admin/wrapper.php');
const dashboard = read('helpcenter-hck-platform/helpcenter/admin/dashboard.php');
const articles = read('helpcenter-hck-platform/helpcenter/admin/articles-list.php');
const categories = read('helpcenter-hck-platform/helpcenter/admin/categories-list.php');
const faqs = read('helpcenter-hck-platform/helpcenter/admin/faqs-list.php');

const styleMatch = wrapper.match(/<style id="hc-inline-table-fix">([\s\S]*?)<\/style>/);
assert.ok(styleMatch, 'HelpCenter wrapper retains the dashboard summary table style layer');
const tableStyles = styleMatch[1];

assert.match(tableStyles, /table\.hc-admin-table\.hc-dashboard-summary-table\s*\{/,
  'fixed dashboard column sizing is scoped to dashboard summary tables');
assert.doesNotMatch(tableStyles, /\.hc-admin-card-body\.hc-flush table\.hc-admin-table\s*\{/,
  'no generic flush-table selector can affect Article, Category or FAQ lists');
assert.match(tableStyles, /hc-dashboard-summary-table-two-col/,
  'the two-column Top Searches summary has its own column layout');
assert.match(tableStyles, /@media \(max-width: 767px\)/,
  'dashboard summary cell padding is reduced on mobile');
assert.match(tableStyles, /min-width: 0 !important/,
  'dashboard summary tables are exempt from the wide content-table minimum');

const summaryTables = [...dashboard.matchAll(/<table class="hc-admin-table ([^"]+)">/g)].map(match => match[1]);
assert.equal(summaryTables.length, 4, 'all four HelpCenter dashboard summaries opt into compact table sizing');
assert.equal(summaryTables.filter(classes => classes.includes('hc-dashboard-summary-table-two-col')).length, 1,
  'exactly the Top Searches summary uses the two-column variant');
assert.ok(summaryTables.every(classes => classes.includes('hc-dashboard-summary-table')),
  'every dashboard summary opts into the compact table style');

assert.match(articles, /<table class="hc-admin-table hc-articles-table"/,
  'Articles management table retains the shared table class and its page-scoped responsive class');
for (const [name, source] of [['Categories', categories], ['FAQs', faqs]]) {
  assert.match(source, /<table class="hc-admin-table"/, name + ' management table retains its normal table class');
}
for (const [name, source] of [['Articles', articles], ['Categories', categories], ['FAQs', faqs]]) {
  assert.doesNotMatch(source, /hc-dashboard-summary-table/,
    name + ' management table does not inherit dashboard-only column widths');
}
console.log('PASS: HelpCenter dashboard table sizing is scoped and content-management tables keep their own responsive layout.');
