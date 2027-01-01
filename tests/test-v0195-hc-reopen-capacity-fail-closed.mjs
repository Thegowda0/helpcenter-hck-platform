import assert from 'node:assert/strict';
import fs from 'node:fs';

const portal = fs.readFileSync('helpcenter-hck-platform/helpcenter/class-hc-agent-portal.php', 'utf8');
const start = portal.indexOf('public static function claim() {');
const end = portal.indexOf('private static function send_json_success_fast(', start);
assert.ok(start >= 0 && end > start, 'Agent Desk claim handler exists');
const claim = portal.slice(start, end);
const closedBranch = claim.slice(claim.indexOf("if(!$ticket||$ticket->status!=='closed')"));

assert.match(closedBranch, /function_exists\('hck_acquire_agent_capacity_lock'\)[\s\S]*function_exists\('hck_release_agent_capacity_lock'\)[\s\S]*function_exists\('hck_get_agent_helpcenter_workload_count'\)[\s\S]*function_exists\('hck_get_agent_helpcenter_capacity'\)/,
  'closed-ticket reopen requires all four shared lock/workload/capacity helpers');
assert.match(closedBranch, /if \(!\$capacity_helpers_available\)[\s\S]*wp_send_json_error\([\s\S]*503/,
  'missing capacity infrastructure blocks reopen with a service error instead of bypassing the limit');
const acquire = closedBranch.indexOf('hck_acquire_agent_capacity_lock($uid,3)');
const workload = closedBranch.indexOf('hck_get_agent_helpcenter_workload_count($uid)', acquire);
const capacity = closedBranch.indexOf('hck_get_agent_helpcenter_capacity($uid)', workload);
const transaction = closedBranch.indexOf("START TRANSACTION", capacity);
assert.ok(acquire >= 0 && workload > acquire && capacity > workload && transaction > capacity,
  'the agent lock is acquired and independent HelpCenter workload/capacity are verified before the reopen transaction starts');
assert.match(closedBranch, /\$load >= PHP_INT_MAX \|\| \$capacity < 1[\s\S]*503/,
  'missing/unreadable workload and invalid capacity both fail closed with a service error');
assert.match(closedBranch, /if \(\$load >= \$capacity\)[\s\S]*409/,
  'an agent at HelpCenter capacity cannot reopen an additional active conversation');
assert.match(closedBranch, /hck_release_agent_capacity_lock\(\$uid\)/,
  'all capacity rejection paths release the acquired lock');
assert.match(closedBranch, /if\(\$wpdb->query\('START TRANSACTION'\)===false\)[\s\S]*if\(\$has_capacity_lock\) hck_release_agent_capacity_lock\(\$uid\)/,
  'transaction-start failure releases the shared workload lock');
assert.match(closedBranch, /SELECT id,conversation_id,status,closed_by_agent_id FROM \{\$t\} WHERE id=%d FOR UPDATE/,
  'reopen still locks and rechecks the closed ticket row');
assert.match(closedBranch, /HC_Live_Support::insert_message\([\s\S]*'not_required',false,false\)/,
  'reopen audit message remains inside the same ownership transaction');
console.log('PASS: HelpCenter closed-ticket reopen requires verified shared capacity and lock before assignment.');
