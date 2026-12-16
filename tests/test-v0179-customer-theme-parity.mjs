import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const css = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter/assets/css/hc-ai-theme-parity.css'), 'utf8');
const integration = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/includes/theme-integration.php'), 'utf8');
const plugin = fs.readFileSync(path.join(root, 'helpcenter-hck-platform/helpcenter-hck-platform.php'), 'utf8');

for (const token of [
  '--hc-ai-header-bg-color', '--hc-ai-header-text-color', '--hc-ai-messages-bg-color',
  '--hc-ai-bot-bubble-bg-color', '--hc-ai-customer-bubble-bg-color',
  '--hc-ai-human-customer-bubble-bg-color', '--hc-ai-agent-bubble-bg-color',
  '--hc-ai-input-bg-color', '--hc-ai-send-bg-color', '--hc-ai-prompt-bg-color',
  '--hc-ai-system-notice-bg-color', '--hc-ai-handoff-divider-text-color',
  '--hc-ai-unread-divider-bg-color', '--hc-ai-message-meta-color',
]) assert.ok(css.includes(token), 'theme parity CSS consumes ' + token);

assert.match(css, /html body #hc-ai-root#hc-ai-root/, 'theme rules have higher specificity than historical inline rules');
assert.match(css, /\.hc-ai-human-mode #hc-ai-messages/, 'human mode canvas uses saved message background');
assert.match(css, /\.hc-ai-support-message\.user[^\{]*\.msg-bubble/, 'human customer bubbles use saved palette');
assert.match(css, /\.hc-ai-agent-reply \.msg-bubble/, 'agent bubbles use saved palette');
assert.doesNotMatch(css, /#efeae2|#d9fdd3|#2878d0|#e5f6eb/, 'no hardcoded WhatsApp or legacy human message colours');
assert.match(css, /#hc-ai-input:disabled/, 'read-only ticket composer is themed');
assert.match(css, /#hc-ai-form #hc-ai-send/, 'read-only send control is themed');
assert.match(css, /\.hc-ai-support-system/, 'read-only system notices are themed');
assert.match(css, /\.hc-ai-handoff-divider/, 'handoff divider is themed');
assert.match(integration, /hc-ai-theme-parity\.css/, 'stylesheet is enqueued by the plugin');
assert.match(integration, /filemtime\(\$css_file\)/, 'stylesheet version uses file modification time for cache busting');
assert.match(plugin, /\* Version: 0\.1\.79/, 'plugin version header is 0.1.79');
assert.match(plugin, /define\('HC_PLATFORM_VERSION', '0\.1\.79'\)/, 'updater version is 0.1.79');
console.log('PASS: customer bot theme parity, saved palette, read-only ticket view and cache busting checks');
