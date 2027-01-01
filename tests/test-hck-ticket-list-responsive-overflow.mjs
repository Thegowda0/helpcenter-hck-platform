import assert from 'node:assert/strict';
import fs from 'node:fs';

const read = (path) => fs.readFileSync(path, 'utf8');
const tickets = read('helpcenter-hck-platform/hck-ticket/admin/tickets.php');
const css = read('helpcenter-hck-platform/hck-ticket/assets/admin/admin.css');

assert.match(tickets, /class="hck-admin-card-body hck-admin-card-body-flush"\s*>[\s\S]*?<table class="hck-admin-table hck-admin-table-hover">/,
  'the HCK ticket list places its wide table inside the flush card body');
assert.match(css, /\.hck-admin-body \.hck-admin-card-body-flush\s*\{[^}]*overflow-x:\s*auto/s,
  'the actual HCK flush card body has horizontal scrolling');
assert.match(css, /\.hck-admin-body \.hck-admin-card-body-flush>\.hck-admin-table\s*\{[^}]*min-width:\s*1050px/s,
  'the table keeps its readable desktop column widths while the parent scrolls');
assert.match(css, /\.hck-admin-body\s*\{[^}]*overflow-x:\s*hidden/s,
  'the global shell clips page-level overflow, so the table must own its scroll container');
console.log('PASS: HCK ticket list keeps its wide table reachable on mobile through its real flush card container.');
