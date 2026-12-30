import assert from 'node:assert/strict';
import fs from 'node:fs';

const read=(path)=>fs.readFileSync(new URL('../'+path,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const plugin=read(root+'helpcenter-hck-platform.php');

const guardStart=ai.indexOf('public static function full_index_control_guard($reject_live_batch=false)');
const guardEnd=ai.indexOf('private static function index_job_guard($ignore_job_id=0,$allow_retry_lock=false)',guardStart);
assert.ok(guardStart>=0&&guardEnd>guardStart,'Dedicated full-index control guard exists.');
const guard=ai.slice(guardStart,guardEnd);
assert.ok(guard.includes('self::vector_audit_guard()'),'Full-index controls refuse to run during an active Pinecone audit.');
assert.ok(guard.includes("!in_array((string)$job['job_type'],array('full_reindex','scheduled_full_reindex'),true)"),'Only full-index job families can be controlled by full-index buttons.');
assert.ok(guard.includes("job_type='targeted_reindex' AND status IN ('running','queued','paused')"),'A targeted job remains protected even if its active-job option pointer is missing.');
assert.ok(guard.includes("get_option('hc_ai_index_batch_lock','')"),'Resume detects a live full-index batch lock.');
assert.ok(guard.includes('$reject_live_batch'),'Resume can reject a currently running batch without blocking pause/cancel.');

const controlStart=manager.indexOf('public static function ajax_control()');
const controlEnd=manager.indexOf('public static function ajax_retry_batch()',controlStart);
assert.ok(controlStart>=0&&controlEnd>controlStart,'Full-index control endpoint exists.');
const control=manager.slice(controlStart,controlEnd);
assert.ok(control.includes("HC_AI::full_index_control_guard($op==='resume')"),'Pause/resume/continue/cancel all pass the active job-family guard.');
assert.ok(control.indexOf("HC_AI::full_index_control_guard($op==='resume')")<control.indexOf("if($op==='pause')"),'Control ownership is validated before any status mutation.');
assert.ok(control.includes("$op==='resume'"),'Resume remains a separately guarded state transition.');
assert.ok(control.includes("wp_schedule_single_event(time()+5,$hook)"),'A valid resume schedules a new batch only after passing the guard.');

const retryStart=manager.indexOf('public static function ajax_retry_batch()');
const retryEnd=manager.indexOf('public static function ajax_integrity()',retryStart);
const retry=manager.slice(retryStart,retryEnd);
assert.ok(retry.includes("register_shutdown_function(function()use($wpdb,$retry_lock_key,&$retry_lock_value)"),'Shutdown cleanup releases the latest renewed retry lease value.');
assert.ok(retry.includes("$renewed_retry_lock=(string)time().'|'.$retry_lock_token"),'Retry lock is renewed after article processing.');
assert.ok(retry.includes("WHERE option_name=%s AND option_value=%s"),'Retry lease renewal is compare-and-swap fenced to this request.');
assert.ok(retry.indexOf("HC_AI::index_article_for_manager($id)")<retry.indexOf('$renewed_retry_lock='),'Retry lease is renewed after the current article operation returns.');
assert.ok(retry.indexOf('$renewed_retry_lock=')<retry.indexOf("$wpdb->update(self::table('jobs')"),'A lost retry lease stops before shared job progress/cursor is updated.');
assert.ok(retry.includes("retry batch lost its lock"),'A request that loses its lease returns a recoverable error and leaves the database cursor unchanged.');

const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime,header);
console.log('PASS: v0.2.48 protects full-index controls from targeting retry jobs and renews targeted-retry leases before advancing durable progress.');
