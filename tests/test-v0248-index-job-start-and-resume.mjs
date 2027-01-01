import assert from 'node:assert/strict';
import fs from 'node:fs';

const read=(path)=>fs.readFileSync(new URL('../'+path,import.meta.url),'utf8');
const root='helpcenter-hck-platform/';
const ai=read(root+'helpcenter/class-hc-ai.php');
const manager=read(root+'helpcenter/class-hc-ai-index-manager.php');
const config=read(root+'helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin=read(root+'helpcenter-hck-platform.php');
const testWorkflow=read('.github/workflows/test-plugin.yml');
const releaseWorkflow=read('.github/workflows/release-plugin.yml');

const startLockStart=manager.indexOf('private static function acquire_job_start_lock()');
const startLockEnd=manager.indexOf('private static function release_job_start_lock(',startLockStart);
assert.ok(startLockStart>=0&&startLockEnd>startLockStart,'A shared atomic job-start lock exists.');
const acquire=manager.slice(startLockStart,startLockEnd);
assert.ok(acquire.includes("add_option($key,$value,'','no')"),'Job-start lock acquisition uses the atomic WordPress option insert.');
assert.ok(acquire.includes('UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s'),'A stale job-start lease is reclaimed with compare-and-swap.');
const releaseStart=manager.indexOf('private static function release_job_start_lock(');
const releaseEnd=manager.indexOf('public static function begin_job(',releaseStart);
const release=manager.slice(releaseStart,releaseEnd);
assert.ok(release.includes('DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s'),'Job-start lock release is fenced to the owning lock value.');

const beginStart=manager.indexOf('public static function begin_job(');
const beginEnd=manager.indexOf('public static function sync_active_job()',beginStart);
assert.ok(beginStart>=0&&beginEnd>beginStart,'The durable job creation method exists.');
const begin=manager.slice(beginStart,beginEnd);
assert.ok(begin.includes('self::acquire_job_start_lock()'),'All long-running job creation uses the common atomic lock.');
assert.ok(begin.includes("array('running','paused','queued','error')"),'A live or unresolved active pointer prevents a second job from being created.');
assert.ok(begin.includes("job_type IN ('full_reindex','scheduled_full_reindex','targeted_reindex')"),'Orphaned running index jobs block new jobs even if the active option disappeared.');
assert.ok(begin.includes("get_option('hc_ai_index_vector_audit_active_job_id',0)"),'A running vector audit blocks new indexing jobs.');
assert.ok(begin.includes("job_type='vector_audit' AND status='running'"),'A running audit remains a blocker even if its active-audit pointer was lost.');
assert.ok(begin.includes("get_option('hc_ai_index_targeted_retry_lock','')"),'A targeted retry HTTP request blocks competing job creation.');
assert.ok(begin.includes('$allow_retry_lock'),'Only the retry request that owns the retry lease can bypass its own retry-lock check.');
assert.ok(!begin.includes("'status'=>'superseded'"),'A new job never silently marks another live job as superseded.');
assert.ok(begin.indexOf("self::acquire_job_start_lock()")<begin.indexOf("$wpdb->insert(self::table('jobs')"),'The lock is acquired before a new job row is inserted.');
assert.ok(begin.indexOf("$wpdb->insert(self::table('jobs')")<begin.indexOf('update_option(self::ACTIVE_JOB,$id,false)'),'The new active-job pointer is assigned only after job insertion.');
assert.ok(begin.includes("The job could not claim the active-job pointer."),'Failure to persist the active pointer is reported in the job row.');
assert.ok(begin.includes("$existing['job_type']==='targeted_reindex'&&in_array((string)$existing['status'],array('complete','cancelled','error','superseded'),true)"),'A terminal targeted retry with a stale pointer is cleared before creating a new job.');
assert.ok(manager.includes("'cancel_legacy_retry'=>'ajax_cancel_legacy_retry'"),'A bounded endpoint is registered to close pre-1.2 retry jobs with no saved scope.');

const guardStart=ai.indexOf('public static function index_operation_guard_for_manager(');
const guardEnd=ai.indexOf('/** Fetch live HelpCenter document metadata',guardStart);
assert.ok(guardStart>=0&&guardEnd>guardStart,'The shared native indexing-operation guard exists.');
const guardBlock=ai.slice(guardStart,guardEnd);
assert.ok(guardBlock.includes('$ignore_job_id=0,$allow_retry_lock=false'),'The guard can safely ignore only the retry job currently being resumed.');
assert.ok(guardBlock.includes("get_option('hc_ai_index_targeted_retry_lock','')"),'The guard prevents native operations while a targeted retry request is active.');
assert.ok(guardBlock.includes('AND id<>%d'),'The guard searches for orphaned jobs excluding only the retry being resumed.');
assert.ok(guardBlock.includes("job_type IN ('full_reindex','scheduled_full_reindex','targeted_reindex')"),'The guard checks every indexing job family, not only the active pointer.');
assert.ok(guardBlock.includes("get_option('hc_ai_index_batch_lock','')"),'The existing full-index batch lock is still respected.');
assert.ok(guardBlock.includes("job_type='vector_audit' AND status='running'"),'Native indexing controls reject orphaned audit jobs.');
assert.ok(guardBlock.includes("$job['job_type']==='targeted_reindex'&&in_array((string)$job['status'],array('complete','cancelled','error','superseded'),true)"),'Terminal targeted retry pointers are cleared so they cannot strand future operations.');

const fullControlGuard=ai.slice(ai.indexOf('public static function full_index_control_guard('),ai.indexOf('private static function index_job_guard(',ai.indexOf('public static function full_index_control_guard(')));
assert.ok(fullControlGuard.includes("$job['job_type']==='targeted_reindex'&&in_array((string)$job['status'],array('complete','cancelled','error','superseded'),true)"),'Full-index controls also clear terminal stale targeted-job pointers.');
const scheduledStart=ai.indexOf('public static function start_index_scheduled()');
const scheduledEnd=ai.indexOf('public static function start_index()',scheduledStart);
const scheduled=ai.slice(scheduledStart,scheduledEnd);
assert.ok(scheduled.indexOf("HC_AI_Index_Manager::begin_job('scheduled_full_reindex'")<scheduled.indexOf("update_option('hc_ai_index_status','running'"),'Scheduled indexing claims its job before writing legacy running status.');
assert.ok(scheduled.includes('if(!$job)return new WP_Error('),'A scheduled run skips if the atomic job claim is unavailable.');

const manualStart=ai.indexOf('public static function start_index(){');
const manualEnd=ai.indexOf('static function admin_check()',manualStart);
const manual=ai.slice(manualStart,manualEnd);
assert.ok(manual.indexOf("HC_AI_Index_Manager::begin_job('full_reindex'")<manual.indexOf("update_option('hc_ai_index_status','running'"),'Manual full indexing claims its job before writing legacy running status.');
assert.ok(manual.includes('if(!$job)wp_send_json_error'),'Manual full indexing fails closed if another operation won the job-start lock.');

const jobsStart=manager.indexOf('public static function ajax_jobs()');
const jobsEnd=manager.indexOf('public static function ajax_control()',jobsStart);
const jobs=manager.slice(jobsStart,jobsEnd);
assert.ok(jobs.includes("$retry_request_active=$retry_started>0&&$retry_started>=$now-3600"),'Job History exposes whether a targeted retry HTTP lease is currently active.');
assert.ok(jobs.includes("'retry_request_active'=>$retry_request_active"),'Job History returns the retry lease state to the UI.');
const syncStart=manager.indexOf('public static function sync_active_job()');
const syncEnd=manager.indexOf('private static function admin_check()',syncStart);
const sync=manager.slice(syncStart,syncEnd);
assert.ok(sync.includes('SELECT id,job_type,status,last_cursor,last_error'),'Job synchronization reads the durable job cursor and last error.');
assert.ok(sync.includes("$is_full?absint(get_option('hc_ai_index_cursor',0)):absint($job['last_cursor']??0)"),'Targeted retries keep their own stored cursor when Job History refreshes.');
assert.ok(sync.includes("$is_full?sanitize_textarea_field((string)get_option('hc_ai_index_last_error','')):sanitize_textarea_field((string)($job['last_error']??''))"),'Targeted retries keep their own last error instead of inheriting the full-index error.');
const auditStart=manager.indexOf('public static function ajax_vector_audit_start()');
const auditEnd=manager.indexOf('public static function vector_audit_batch()',auditStart);
const audit=manager.slice(auditStart,auditEnd);
assert.ok(audit.includes('self::acquire_job_start_lock()'),'Read-only Pinecone audit creation shares the atomic job-start lock.');
assert.ok(audit.includes('finally{self::release_job_start_lock($lock);}'),'The audit job-start lock is released before its first network batch.');
assert.ok(audit.includes("get_option('hc_ai_index_targeted_retry_lock','')"),'Audit creation refuses to race a targeted retry.');
assert.ok(audit.includes("in_array((string)get_option('hc_ai_index_status',''),array('running','paused','error'),true)"),'Audit creation respects a legacy full-index state even when an old active-job pointer is missing.');

const retryStart=manager.indexOf('public static function ajax_retry_batch()');
const retryEnd=manager.indexOf('public static function ajax_integrity()',retryStart);
const retry=manager.slice(retryStart,retryEnd);
assert.ok(retry.includes('HC_AI::index_operation_guard_for_manager($job,true)'),'Retry resume reruns the central guard while ignoring only its own job and retry lock.');
assert.ok(retry.includes('HC_AI::index_operation_guard_for_manager(0,true)'),'A new retry checks for orphan jobs while allowing its own request lock.');
assert.ok(retry.includes("self::begin_job('targeted_reindex',$total,$mode,$cat,true)"),'Targeted job creation passes its own retry-lock ownership explicitly.');
assert.ok(retry.includes('SELECT id,job_type,status,last_cursor,filter_mode,filter_category_id'),'A resumed retry reads persisted filter scope and database cursor.');

assert.ok(config.includes('data-hc-resume-targeted-retry='),'Job History renders a resume action for active targeted retry jobs.');
assert.ok(config.includes('Resume retry from saved cursor'),'The recovery action explains that it resumes from the server-saved cursor.');
assert.ok(config.includes("&&!d.retry_request_active"),'The Resume action is hidden while another retry HTTP request still owns the lease.');
assert.ok(config.includes('function retry(mode,categoryId,resumeJobId)'),'The existing retry runner accepts an optional saved job ID.');
assert.ok(config.includes('var job=Number(resumeJobId)||0'),'The resume action reuses the existing targeted retry job instead of creating another.');
const legacyCancelStart=manager.indexOf('public static function ajax_cancel_legacy_retry()');
const legacyCancelEnd=manager.indexOf('public static function ajax_integrity()',legacyCancelStart);
const legacyCancel=manager.slice(legacyCancelStart,legacyCancelEnd);
assert.ok(legacyCancel.includes("trim((string)$row['filter_mode'])!==''"),'Only pre-1.2 retry jobs with no saved filter can use legacy cancellation.');
assert.ok(legacyCancel.includes("$retry_lock_key='hc_ai_index_targeted_retry_lock'"),'Legacy cancellation shares the same request lock as retry/resume.');
assert.ok(legacyCancel.includes("add_option($retry_lock_key,$retry_lock_value,'','no')"),'Legacy cancellation obtains the retry lock atomically before changing job state.');
assert.ok(legacyCancel.includes('finally{'),'Legacy cancel releases the owned retry lock even if the database update fails.');
assert.ok(legacyCancel.includes('DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s'),'Legacy cancel only releases the lock value it acquired.');
assert.ok(legacyCancel.includes("$row['job_type']!=='targeted_reindex'"),'Legacy cancellation cannot touch full-index or audit jobs.');
assert.ok(legacyCancel.includes("'status'=>'cancelled'"),'Legacy cancellation closes only the obsolete job record.');
assert.ok(legacyCancel.includes('No Pinecone vectors were deleted'),'Legacy cancellation explicitly preserves all Pinecone vectors.');
assert.doesNotMatch(legacyCancel,/HC_AI::pinecone|documents\/delete/,'Legacy cancellation never mutates Pinecone.');
assert.ok(legacyCancel.includes('if((int)$updated!==1)'),'A lost concurrent update is reported instead of falsely claiming the legacy job was stopped.');
assert.ok(legacyCancel.includes("$last_updated>=time()-3600"),'Legacy cancellation is unavailable until the old retry has been idle for a full hour.');
assert.ok(manager.includes("$job['can_stop_legacy_retry']=$job['job_type']==='targeted_reindex'"),'Job History computes server-side eligibility for the safe legacy stop action.');
assert.ok(config.includes('j.can_stop_legacy_retry'),'The legacy stop button only appears after the server inactivity check.');
assert.ok(config.includes('data-hc-stop-legacy-retry='),'Job History displays a separate action for unscoped legacy retry jobs.');
assert.ok(config.includes('Stop legacy retry (keeps vectors)'),'The legacy action tells administrators that indexed vectors are retained.');


const header=(plugin.match(/^\s*\* Version:\s*([^\s]+)/m)||[])[1]||'';
const runtime=(plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/)||[])[1]||'';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime,header);
assert.ok(testWorkflow.includes('node tests/test-v0248-index-job-start-and-resume.mjs'),'The new regression runs in the validation workflow.');
assert.ok(releaseWorkflow.includes('node tests/test-v0248-index-job-start-and-resume.mjs'),'The release workflow runs the same regression before publishing.');

console.log('PASS: v0.2.48 serializes job creation across full indexing/retry/audit, recovers orphaned jobs safely and exposes targeted retry resume from its saved cursor.');
