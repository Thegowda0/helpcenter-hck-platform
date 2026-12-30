import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const read = (p) => fs.readFileSync(new URL('../' + p, import.meta.url), 'utf8');
const root = 'helpcenter-hck-platform/';
const manager = read(root + 'helpcenter/class-hc-ai-index-manager.php');
const config = read(root + 'helpcenter/admin/operations/config-ai-knowledgebase.php');
const plugin = read(root + 'helpcenter-hck-platform.php');

const listStart = manager.indexOf('public static function ajax_list_sources()');
const listEnd = manager.indexOf('private static function allowed_extended_source_type', listStart);
assert.ok(listStart >= 0 && listEnd > listStart, 'native published-article registry endpoint exists');
const list = manager.slice(listStart, listEnd);
assert.ok(list.includes("$count_value=$wpdb->get_var($count_sql)"), 'registry count is read independently before pagination');
assert.ok(list.includes("if($wpdb->last_error!=='')wp_send_json_error"), 'database errors from the count query are returned as an explicit error');
assert.ok(list.includes("if($page>$pages)$page=1"), 'a stale page number is clamped after the filtered result count changes');
assert.ok(list.includes("$rows=$wpdb->get_results($wpdb->prepare($sql,$params2),ARRAY_A)"), 'the page rows use the same filter conditions and prepared parameters as the count');
assert.ok(list.includes("if(!is_array($rows))wp_send_json_error"), 'a failed row query cannot be converted into a successful empty list');
assert.ok(list.includes("if(!$rows&&$total>0)"), 'count/row inconsistencies trigger a verification pass');
assert.ok(list.includes("$total=max(0,(int)$count_value);$pages=max(1,(int)ceil($total/$per))"), 'the retry uses a fresh count and recalculates pagination');
assert.ok(list.includes("if(!$rows)wp_send_json_error(array('message'=>'The registry count still reports '"), 'a persistent count/row mismatch returns a diagnostic instead of a false no-match result');
assert.ok(list.includes("'items'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$per,'pages'=>$pages"), 'the success payload returns the validated rows and corrected pagination together');

const marker = '<script id="hc-ai-index-manager-admin">';
const at = config.indexOf(marker);
const start = config.indexOf('>', at) + 1;
const end = config.indexOf('</script>', start);
assert.ok(at >= 0 && end > start, 'Index Manager browser script exists');
const js = config.slice(start, end).replace(/<\?php[\s\S]*?\?>/g, '""');
new vm.Script(js, { filename: 'AI Index Manager admin.js' });

const reqStart = js.indexOf('function req(action,extra)');
const reqEnd = js.indexOf('\nfunction esc(v)', reqStart);
assert.ok(reqStart >= 0 && reqEnd > reqStart, 'the shared Index Manager AJAX request helper exists');
const req = js.slice(reqStart, reqEnd);
assert.ok(req.includes('response.text()'), 'AJAX helper reads the response body even for HTTP errors');
assert.ok(req.includes('JSON.parse(raw)'), 'AJAX helper parses WordPress JSON error payloads');
assert.ok(req.includes('payload.data.message'), 'AJAX helper extracts the actual WordPress error message');
assert.ok(req.includes('error.status=response.status'), 'AJAX helper preserves the HTTP status for recovery decisions');
assert.ok(req.includes('error.payload=payload'), 'AJAX helper preserves structured error detail');

assert.ok(js.includes("if(count)count.textContent='Registry unavailable'"), 'a failed list load invalidates the old server-rendered article count');
assert.ok(js.includes("if(pagination)pagination.textContent='Results unavailable — request failed'"), 'a failed list load cannot leave stale pagination beside an error');
assert.ok(js.includes('Could not load the article registry.'), 'a registry failure is displayed as a load error, not an empty result');
assert.ok(js.includes("say(message,'error')"), 'registry request failures are announced through the Operations toast');

const genericReqStart = config.indexOf('function req(action,extra)');
const genericReqEnd = config.indexOf('/* Human Support uses the dedicated live-support console below. */', genericReqStart);
assert.ok(genericReqStart >= 0 && genericReqEnd > genericReqStart, 'AI settings AJAX helper exists');
const genericReq = config.slice(genericReqStart, genericReqEnd);
assert.ok(genericReq.includes('response.text()') && genericReq.includes('JSON.parse(raw)'),
  'AI settings AJAX helper parses the WordPress response body for HTTP errors');
assert.ok(genericReq.includes('payload.httpStatus=response.status'),
  'AI settings AJAX helper preserves the HTTP status without discarding the WordPress JSON body');

const bulkStart = config.indexOf("document.getElementById('hcAiIndexSelected').onclick");
const bulkEnd = config.indexOf("var approvedUrlButton", bulkStart);
assert.ok(bulkStart >= 0 && bulkEnd > bulkStart, 'bulk selected-article indexing handler exists');
const bulk = config.slice(bulkStart, bulkEnd);
assert.ok(bulk.includes("if(r.httpStatus===409){out.textContent+=' Job History was refreshed;"),
  'a 409 from bulk indexing preserves the server message and refreshes Job History');
assert.ok(bulk.includes("if(r.httpStatus===409){out.textContent+=' Job History was refreshed; resume or cancel the active job before indexing selected articles.';loadJobs();}"),
  'a conflict refreshes Job History but keeps the current registry DOM and selection in place');
assert.ok(bulk.includes("if(r.httpStatus!==409)window.setTimeout(function(){loadSources();loadJobs()},800)"),
  'the error path refreshes the article list only for non-conflict failures');
assert.doesNotMatch(bulk,/if\(r\.httpStatus===409\)[^}]*window\.location\.reload/,
  'the conflict path does not force a page reload and discard current selection');
assert.ok(bulk.includes("r.httpStatus!==409"),
  'only non-conflict indexing errors use the non-blocking list refresh path');

const rowStart = js.indexOf("var one=ev.target.closest('[data-hc-index-one]')");
const rowEnd = js.indexOf("if(ev.target.closest('[data-preview-close]'))", rowStart);
assert.ok(rowStart >= 0 && rowEnd > rowStart, 'single-article re-index handler exists');
const single = js.slice(rowStart, rowEnd);
assert.ok(single.includes("x&&x.status===409"), 'single-article re-index distinguishes HTTP 409 conflicts');
assert.ok(single.includes('loadJobs()'), 'single-article re-index refreshes the active job details');

const header = (plugin.match(/^\s*\* Version:\s*([^\s]+)/m) || [])[1] || '';
const runtime = (plugin.match(/define\('HC_PLATFORM_VERSION',\s*'([^']+)'\)/) || [])[1] || '';
assert.match(header, /^\d+\.\d+\.\d+$/);
assert.equal(runtime, header);
console.log('PASS: v0.2.55 prevents false-empty article registry results, surfaces exact database/AJAX errors and recovers actionable HTTP 409 indexing conflicts.');
