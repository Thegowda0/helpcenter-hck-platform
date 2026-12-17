import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (relative) => fs.readFileSync(path.join(root, relative), 'utf8');

function body(source, name) {
  const start = source.indexOf('function ' + name + '(');
  assert.ok(start >= 0, name + ' exists');
  const next = source.indexOf('\nfunction ', start + 10);
  return source.slice(start, next < 0 ? source.length : next);
}

const ajax = read('helpcenter-hck-platform/hck-ticket/hck-ajax.php');
const status = body(ajax, 'hck_ajax_admin_change_status');
const ticketView = read('helpcenter-hck-platform/hck-ticket/admin/ticket-view.php');
const adminJs = read('helpcenter-hck-platform/hck-ticket/assets/admin/admin.js');
const plugin = read('helpcenter-hck-platform/helpcenter-hck-platform.php');

assert.ok(status.includes("SHOW TABLE STATUS WHERE Name = %s") && status.includes("!== 'innodb'"),
  'status handler refuses non-transactional ticket or audit tables');
assert.ok(status.includes("$wpdb->query('START TRANSACTION') === false"),
  'status handler checks transaction start');
const start = status.indexOf("$wpdb->query('START TRANSACTION')");
const lock = status.indexOf('FOR UPDATE');
const update = status.indexOf('$wpdb->update(');
const statusLog = status.indexOf("'status_changed'");
const commit = status.indexOf("$wpdb->query('COMMIT')");
assert.ok(start >= 0 && start < lock && lock < update, 'status row is locked before the compare-and-set write');
assert.ok(update < statusLog && statusLog < commit, 'status audit row is written before transaction commit');
assert.ok(status.includes("'sla_resolution_breached'") && status.includes("'sla_resolved'"),
  'resolution SLA result and audit row are part of the same transaction');
assert.ok(status.includes('Resolved after SLA target') && status.includes('Resolved within SLA target'),
  'SLA audit wording remains compatible');
assert.ok(status.includes("$wpdb->query('ROLLBACK')"), 'failed writes roll back the transaction');
assert.ok(status.includes('$status_updated !== 1'), 'status write errors and lost compare-and-set updates fail closed');
assert.ok(!status.includes('hck_sla_mark_resolution('), 'status path does not mutate SLA before the transaction');
assert.ok(
  status.indexOf("$wpdb->query('COMMIT')") < status.indexOf("hck_cf_live_enqueue_record('hck_ticket'"),
  'Cloudflare ticket mirror is queued only after commit'
);
assert.ok(
  status.indexOf("$wpdb->query('COMMIT')") < status.indexOf("hck_cf_live_enqueue_record('hck_log'"),
  'audit mirrors are queued only after commit'
);
assert.ok(
  status.indexOf("$wpdb->query('COMMIT')") < status.indexOf('HCK_HelpCenter_Integration::sync_helpcenter_status'),
  'HelpCenter status synchronization happens only after HCK commit'
);
assert.ok(ticketView.includes('data-saved-status="<?php echo esc_attr($ticket->status); ?>"'),
  'status selector stores its server-confirmed initial value');
const selectorStart = adminJs.indexOf('window.hckAdminChangeStatus = function(status)');
assert.ok(selectorStart >= 0, 'status selector handler exists');
const selectorEnd = adminJs.indexOf('\\n    };', selectorStart);
const selectorHandler = adminJs.slice(selectorStart, selectorEnd < 0 ? adminJs.length : selectorEnd);
assert.ok(selectorHandler.includes('select.disabled = true'), 'status selector disables duplicate submissions');
assert.ok(selectorHandler.includes('select.value = previousStatus'), 'failed status request restores the prior selection');
assert.ok(selectorHandler.includes('select.disabled = false'), 'failed status request re-enables the selector');
const headerVersion = plugin.match(/^\\s*\\* Version: ([0-9.]+)/m)?.[1];
const runtimeVersion = plugin.match(/define\\('HC_PLATFORM_VERSION',\\s*'([^']+)'\\)/)?.[1];
assert.ok(headerVersion && headerVersion === runtimeVersion,
  'plugin header and runtime version stay aligned');

console.log('PASS: HCK status transition, SLA and audit transaction; admin selector recovery');
