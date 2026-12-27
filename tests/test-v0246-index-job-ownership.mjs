import assert from 'node:assert/strict';
import fs from 'node:fs';

const read=(path)=>fs.readFileSync(new URL('../'+path,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const plugin=read(root+'helpcenter-hck-platform.php');

const batchStart=ai.indexOf('public static function index_batch(');
const batchEnd=ai.indexOf('static function chat_model(',batchStart);
assert.ok(batchStart>=0&&batchEnd>batchStart,'Full-index batch processor exists.');
const batch=ai.slice(batchStart,batchEnd);
assert.ok(batch.includes("if($lock_started>0&&$lock_started<time()-3600)"),'Full-index batch lease allows a slow batch up to one hour before stale reclamation.');
assert.ok(batch.includes("$renewed_lock=(string)time().'|'.$lock_token"),'Full-index batch renews its lease using its original ownership token.');
assert.ok(batch.includes('WHERE option_name=%s AND option_value=%s'),'Lease renewal uses compare-and-swap, never blind replacement.');
assert.ok(batch.indexOf("self::index_one_article($a)")<batch.indexOf('$renewed_lock='),'The article upsert must finish before the lease renewal/cursor write.');
assert.ok(batch.indexOf('$renewed_lock=')<batch.indexOf("update_option('hc_ai_index_cursor'"),'The cursor advances only after this request successfully renews its batch lock.');
assert.ok(batch.includes("return new WP_Error('hc_ai_batch_lock_lost'"),'A batch that loses lock ownership stops before advancing the cursor.');

assert.ok(ai.includes('public static function index_operation_guard_for_manager($ignore_job_id=0,$allow_retry_lock=false){')&&ai.includes('return self::index_job_guard($ignore_job_id,$allow_retry_lock);'),'Admin retry uses the shared central guard and passes its own job/lock ownership explicitly.');
const operationGuard=ai.slice(ai.indexOf('public static function index_operation_guard_for_manager'),ai.indexOf('public static function fetch_article_documents_for_audit',ai.indexOf('public static function index_operation_guard_for_manager')));
assert.ok(operationGuard.includes("get_option('hc_ai_index_batch_lock','')"),'New operations are blocked while a full-index batch still owns the cursor.');
assert.ok(operationGuard.includes('time()-3600'),'Only a batch lease older than the extended safe window can be treated as stale.');

const retryStart=manager.indexOf('public static function ajax_retry_batch()');
const retryEnd=manager.indexOf('public static function ajax_integrity()',retryStart);
assert.ok(retryStart>=0&&retryEnd>retryStart,'Targeted retry endpoint exists.');
const retry=manager.slice(retryStart,retryEnd);
assert.ok(retry.includes("$retry_lock_key='hc_ai_index_targeted_retry_lock'"),'Each targeted retry HTTP request has a shared atomic lock.');
assert.ok(retry.includes('time()-3600'),'The retry lease is long enough for a bounded ten-article provider batch.');
assert.ok(retry.includes('add_option($retry_lock_key,$retry_lock_value'),'The targeted retry lock is acquired atomically.');
assert.ok(retry.includes('register_shutdown_function(function()use($wpdb,$retry_lock_key,&$retry_lock_value)'), 'Retry lock is released using the most recently renewed owner value on every normal/error response path.');
assert.ok(retry.includes('WHERE option_name=%s AND option_value=%s'),'Retry lock release is fenced to the exact value owned by this request.');
assert.ok(retry.includes("$resume['job_type']!=='targeted_reindex'"),'Only targeted-reindex jobs can be resumed by the retry endpoint.');
assert.ok(retry.includes("$active_row&&in_array($active_row['status'],array('running','paused','error','queued'),true)"),'A retry checks the active job family/status before taking the pointer.');
assert.ok(retry.includes('HC_AI::index_operation_guard_for_manager(0,true)')&&retry.includes('HC_AI::index_operation_guard_for_manager($job,true)'),'New/resumed retry jobs use the central guard while explicitly allowing only their own retry lease.');
assert.ok(retry.includes("self::begin_job('targeted_reindex',$total,$mode,$cat,true)"),'New retry jobs pass the ownership exception into atomic job creation.');
assert.ok(retry.indexOf("$active_row=$wpdb->get_row")<retry.indexOf('update_option(self::ACTIVE_JOB,$job,false)'), 'The current active job is read and checked before a retry takes ownership of the pointer.');
assert.ok(manager.includes("filter_mode varchar(24) NOT NULL DEFAULT ''"),'Retry jobs persist the filter mode in the job history table.');
assert.ok(manager.includes('filter_category_id bigint(20) unsigned NOT NULL DEFAULT 0'),'Retry jobs persist their category scope in the job history table.');
assert.ok(manager.includes("const DB_VERSION='1.2.0'"),'The schema version migrates existing job history with the retry-scope columns.');
assert.ok(manager.includes("public static function begin_job($type,$total,$filter_mode='',$filter_category_id=0,$allow_retry_lock=false)"),'Job creation persists retry filter/category and receives explicit lease ownership.');
assert.ok(manager.includes("self::begin_job('targeted_reindex',$total,$mode,$cat,true)"),'New targeted jobs persist their exact filter scope and pass retry-lock ownership explicitly.');
assert.ok(retry.includes("SELECT id,job_type,status,cursor,filter_mode,filter_category_id"),'Retry resumes load saved scope and the durable database cursor.');
assert.ok(retry.includes("$after=absint($resume['cursor']??0)"),'Client-supplied after_id cannot skip records when resuming a retry.');
assert.ok(retry.includes("$mode=$stored_mode;$cat=absint($resume['filter_category_id']??0)"),'A resumed retry cannot change its original filter/category between requests.');
const stalePointer=retry.slice(retry.indexOf('if($active&&$active!==$job)'),retry.indexOf('update_option(self::ACTIVE_JOB,$job,false)'));
assert.ok(stalePointer.includes('delete_option(self::ACTIVE_JOB);$active=0;'),'A stale active pointer is cleared in both the option and local state.');
assert.ok(stalePointer.indexOf('delete_option(self::ACTIVE_JOB);$active=0;')<stalePointer.indexOf('HC_AI::index_operation_guard_for_manager()'),'Clearing a stale pointer must be followed by the central guard before assigning the retry job.');
assert.ok(stalePointer.includes('HC_AI::index_operation_guard_for_manager()'),'After clearing a stale pointer, retry checks legacy full-index status and batch ownership.');


const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.equal(header,'0.2.48');
assert.equal(runtime,header);
console.log('PASS: v0.2.48 serializes targeted retry requests, enforces targeted-job ownership, protects active job pointers and renews full-index batch locks safely.');
