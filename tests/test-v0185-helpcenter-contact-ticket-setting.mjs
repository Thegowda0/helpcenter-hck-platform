import assert from 'node:assert/strict';
import fs from 'node:fs';

const contact = fs.readFileSync('helpcenter-hck-platform/helpcenter/templates/contact.php', 'utf8');
const settings = fs.readFileSync('helpcenter-hck-platform/helpcenter/admin/settings.php', 'utf8');
const plugin = fs.readFileSync('helpcenter-hck-platform/helpcenter-hck-platform.php', 'utf8');

assert.match(settings, /'hc_enable_tickets'\s*=>\s*'Enable Support Tickets'/,
  'Admin retains the Support Tickets feature toggle');
assert.match(settings, /\$checked\s*=\s*\(\$s\[\$key\]\s*\?\?\s*'1'\)\s*===\s*'1'/,
  'Admin treats the feature as enabled when no saved value exists');
assert.match(contact, /\$tickets_on\s*=\s*HC_Core::get_setting\('hc_enable_tickets',\s*'1'\)\s*===\s*'1'/,
  'customer Contact page uses the same enabled-by-default state');
assert.equal((contact.match(/hc_enable_tickets/g) || []).length, 1,
  'Contact page reads one source of truth for ticket-card availability');
assert.match(contact, /if\s*\(\$tickets_on\)\s*\$active_count\+\+/,
  'contact-card layout count follows the same ticket flag');
assert.match(contact, /<\?php if \(\$tickets_on\): \?>[\s\S]*?Submit a Ticket/,
  'the customer ticket option is rendered from that same flag');
const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1];
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1];
assert.ok(header && /^\d+\.\d+\.\d+$/.test(header), 'plugin header contains a semantic version');
assert.equal(runtime, header, 'plugin header and runtime updater version stay aligned');
console.log('PASS: customer Contact ticket-card visibility matches the HelpCenter Admin feature default.');
