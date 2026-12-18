<?php
/** Private Cloudflare R2 object storage using the S3-compatible API. */
if (!defined('ABSPATH')) exit;

function hck_r2_key() { return hash('sha256', wp_salt('auth').'|'.wp_salt('secure_auth'), true); }
function hck_r2_encrypt($value) {
    if (!function_exists('openssl_encrypt')) return new WP_Error('r2_crypto','OpenSSL is required.');
    $iv=random_bytes(12); $tag=''; $cipher=openssl_encrypt((string)$value,'aes-256-gcm',hck_r2_key(),OPENSSL_RAW_DATA,$iv,$tag);
    return $cipher===false ? new WP_Error('r2_encrypt','Could not encrypt credential.') : 'r2g1:'.base64_encode($iv.$tag.$cipher);
}
function hck_r2_decrypt($value) {
    if (strpos((string)$value,'r2g1:')!==0) return '';
    $raw=base64_decode(substr($value,5),true); if (!$raw || strlen($raw)<29) return '';
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',hck_r2_key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
    return is_string($plain)?$plain:'';
}
function hck_r2_config() {
    $c=get_option('hck_r2_config',array()); if (!is_array($c)) $c=array();
    $c['account_id']=sanitize_text_field($c['account_id']??''); $c['bucket']=sanitize_text_field($c['bucket']??'');
    $c['access_key']=sanitize_text_field($c['access_key']??''); $c['secret_key']=hck_r2_decrypt($c['secret_enc']??'');
    $c['endpoint']='https://'.$c['account_id'].'.r2.cloudflarestorage.com'; return $c;
}
function hck_r2_is_configured() { $c=hck_r2_config(); return $c['account_id']!==''&&$c['bucket']!==''&&$c['access_key']!==''&&$c['secret_key']!==''; }
/**
 * Validate an S3-compatible object key before it is embedded in a signed URL.
 * Keys are relative object names, never filesystem or URL paths.
 */
function hck_r2_normalize_object_key($key) {
    $key = (string) $key;
    if ($key === '' || strlen($key) > 1024 || $key[0] === '/' || preg_match('/[\\x00-\\x1F\\x7F\\\\\\\\]/', $key)) {
        return new WP_Error('r2_invalid_key', 'The R2 object key is invalid.');
    }
    foreach (explode('/', $key) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return new WP_Error('r2_invalid_key', 'The R2 object key is invalid.');
        }
    }
    return $key;
}

function hck_r2_request($method,$key,$body=null,$content_type='application/octet-stream') {
    $c=hck_r2_config(); if (!hck_r2_is_configured()) return new WP_Error('r2_unconfigured','Configure and test the R2 connection first.');
    $key = hck_r2_normalize_object_key($key);
    if (is_wp_error($key)) return $key;
    $path='/'.rawurlencode($c['bucket']).'/'.implode('/',array_map('rawurlencode',explode('/',$key)));
    $url=$c['endpoint'].$path; $host=parse_url($c['endpoint'],PHP_URL_HOST); $region='auto'; $service='s3'; $amz=gmdate('Ymd\THis\Z'); $date=gmdate('Ymd');
    $payload_hash=hash('sha256',$body===null?'':$body); $headers=array('host'=>$host,'x-amz-content-sha256'=>$payload_hash,'x-amz-date'=>$amz);
    if ($body!==null) $headers['content-type']=$content_type;
    ksort($headers); $canonical_headers=''; foreach($headers as $k=>$v)$canonical_headers.=$k.':'.trim($v)."\n";
    $signed=implode(';',array_keys($headers)); $canonical=$method."\n".$path."\n\n".$canonical_headers."\n".$signed."\n".$payload_hash;
    $scope=$date.'/'.$region.'/'.$service.'/aws4_request'; $to_sign="AWS4-HMAC-SHA256\n".$amz."\n".$scope."\n".hash('sha256',$canonical);
    $kDate=hash_hmac('sha256',$date,'AWS4'.$c['secret_key'],true); $kRegion=hash_hmac('sha256',$region,$kDate,true); $kService=hash_hmac('sha256',$service,$kRegion,true); $kSigning=hash_hmac('sha256','aws4_request',$kService,true); $sig=hash_hmac('sha256',$to_sign,$kSigning);
    $send=array(); foreach($headers as $k=>$v)$send[$k]=$v; $send['Authorization']='AWS4-HMAC-SHA256 Credential='.$c['access_key'].'/'.$scope.', SignedHeaders='.$signed.', Signature='.$sig;
    $args=array('method'=>$method,'timeout'=>45,'redirection'=>0,'headers'=>$send); if($body!==null)$args['body']=$body;
    return wp_remote_request($url,$args);
}
function hck_r2_put_file($key,$path,$mime='application/octet-stream') { if(!is_readable($path))return new WP_Error('r2_file_missing','Local file is not readable.'); $body=file_get_contents($path); if($body===false)return new WP_Error('r2_read','Could not read local file.'); $r=hck_r2_request('PUT',$key,$body,$mime); if(is_wp_error($r))return $r; $code=wp_remote_retrieve_response_code($r); return ($code>=200&&$code<300)?true:new WP_Error('r2_put','R2 upload failed (HTTP '.$code.').'); }
function hck_r2_get_object($key) { $r=hck_r2_request('GET',$key); if(is_wp_error($r))return $r; $code=wp_remote_retrieve_response_code($r); return $code===200?wp_remote_retrieve_body($r):new WP_Error('r2_get','R2 read failed (HTTP '.$code.').'); }
function hck_r2_delete_object($key) { $r=hck_r2_request('DELETE',$key); if(is_wp_error($r))return $r; $code=wp_remote_retrieve_response_code($r); return in_array($code,array(200,204,404),true)?true:new WP_Error('r2_delete','R2 delete failed (HTTP '.$code.').'); }
function hck_r2_test_connection() {
    $key='hck-system-tests/connection-'.wp_generate_password(16,false,false).'.txt';
    $payload='HelpCenter R2 connection test '.gmdate('c');
    if (!hck_r2_track_staged($key, 2 * HOUR_IN_SECONDS)) {
        return new WP_Error('r2_test_track','Could not register the connection test object for safe cleanup.');
    }
    $r=hck_r2_request('PUT',$key,$payload,'text/plain');
    if(is_wp_error($r)) return $r;
    $code=wp_remote_retrieve_response_code($r);
    if($code<200||$code>=300) return new WP_Error('r2_test_put','R2 test upload failed (HTTP '.$code.').');
    $read=hck_r2_get_object($key);
    if(is_wp_error($read)||!hash_equals($payload,(string)$read)) return new WP_Error('r2_test_read','R2 read-back verification failed.');
    $del=hck_r2_delete_object($key);
    if(is_wp_error($del)) return $del;
    hck_r2_untrack_staged($key);
    update_option('hck_r2_tested_at',current_time('mysql'),false);
    return true;
}
function hck_r2_storage_mode() { return get_option('hck_file_storage_mode','local')==='r2'&&get_option('hck_r2_tested_at','')!==''?'r2':'local'; }
function hck_r2_store_upload($tmp,$key,$mime='application/octet-stream') {
    if(hck_r2_storage_mode()!=='r2') return false;
    // Record the object before the remote PUT. If PHP stops after R2 accepts
    // the bytes but before the attachment row is committed, cleanup can still
    // find and safely remove the unreferenced object.
    if (!hck_r2_track_staged($key, 2 * HOUR_IN_SECONDS)) {
        return new WP_Error('r2_upload_track','The R2 upload could not be registered for safe cleanup.');
    }
    $ok=hck_r2_put_file($tmp,$key,$mime);
    if(is_wp_error($ok)) return $ok; // Keep the tracker for bounded orphan cleanup.
    return 'r2://'.$key;
}

/** Return the durable staged-object tracking table name. */
function hck_r2_staged_table() {
    global $wpdb;
    return $wpdb->prefix . 'hck_r2_staged_objects';
}

/** Install a per-object tracker; unlike one shared option, concurrent uploads cannot overwrite each other's entries. */
function hck_r2_staged_table_install() {
    global $wpdb;
    $table = hck_r2_staged_table();
    if (get_option('hck_r2_staged_schema_version', '') === '1') {
        // Do not trust the schema marker alone: an operator or failed restore
        // may have removed the tracker table after the option was written.
        $wpdb->last_error = '';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if (empty($wpdb->last_error) && $exists === $table) return true;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE {$table} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        object_hash CHAR(64) NOT NULL,
        object_key VARCHAR(1024) NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'staged',
        created_at DATETIME NOT NULL,
        lease_until DATETIME DEFAULT NULL,
        claim_started_at DATETIME DEFAULT NULL,
        last_error TEXT DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY object_hash (object_hash),
        KEY status_created (status,created_at),
        KEY lease_until (lease_until)
    ) {$charset};";
    dbDelta($sql);
    $wpdb->last_error = '';
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if (!empty($wpdb->last_error) || $exists !== $table) {
        error_log('[HCK R2] Could not install the staged-object tracker: ' . $wpdb->last_error);
        return false;
    }
    update_option('hck_r2_staged_schema_version', '1', false);
    return true;
}

/** Register an object before uploading it so a process crash cannot leave an untracked R2 object. */
function hck_r2_track_staged($key, $lease_seconds = 0, $created_timestamp = 0) {
    global $wpdb;
    $key = hck_r2_normalize_object_key($key);
    if (is_wp_error($key)) return false;
    // On normal requests the init hook installs/verifies this table before
    // transactional AJAX handlers run. Never run dbDelta lazily inside an
    // open ticket transaction, because MySQL DDL may implicitly commit it.
    if (array_key_exists('hck_r2_staged_table_ready', $GLOBALS)) {
        if (!$GLOBALS['hck_r2_staged_table_ready']) return false;
    } elseif (!hck_r2_staged_table_install()) {
        return false;
    }
    $table = hck_r2_staged_table();
    $hash = hash('sha256', $key);
    $created = $created_timestamp > 0 ? wp_date('Y-m-d H:i:s', (int) $created_timestamp) : current_time('mysql');
    $lease = $lease_seconds > 0 ? wp_date('Y-m-d H:i:s', time() + min(6 * HOUR_IN_SECONDS, (int) $lease_seconds)) : null;
    $wpdb->last_error = '';
    if ($lease === null) {
        // Use literal SQL NULL; wpdb::prepare('%s', null) can become an empty
        // string, which strict SQL modes reject for DATETIME columns.
        $sql = $wpdb->prepare(
            "INSERT INTO {$table} (object_hash,object_key,status,created_at,lease_until,claim_started_at,last_error)
             VALUES (%s,%s,'staged',%s,NULL,NULL,NULL)
             ON DUPLICATE KEY UPDATE
               object_key=VALUES(object_key),
               lease_until=IF(status='staged' AND lease_until IS NULL,NULL,lease_until),
               last_error=IF(status='staged',NULL,last_error)",
            $hash, $key, $created
        );
    } else {
        $sql = $wpdb->prepare(
            "INSERT INTO {$table} (object_hash,object_key,status,created_at,lease_until,claim_started_at,last_error)
             VALUES (%s,%s,'staged',%s,%s,NULL,NULL)
             ON DUPLICATE KEY UPDATE
               object_key=VALUES(object_key),
               lease_until=IF(status='staged',VALUES(lease_until),lease_until),
               last_error=IF(status='staged',NULL,last_error)",
            $hash, $key, $created, $lease
        );
    }
    $saved = $wpdb->query($sql);
    if ($saved === false || !empty($wpdb->last_error)) {
        error_log('[HCK R2] Could not register staged object ' . $hash . ': ' . $wpdb->last_error);
        return false;
    }
    $wpdb->last_error = '';
    $state = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$table} WHERE object_hash=%s", $hash));
    return empty($wpdb->last_error) && $state === 'staged';
}

/** Extend the cleanup lease while a request is finalizing an existing staged object. */
function hck_r2_refresh_staged_lease($key, $lease_seconds = 1800) {
    global $wpdb;
    $key = hck_r2_normalize_object_key($key);
    if (is_wp_error($key) || !hck_r2_staged_table_install()) return false;
    $table = hck_r2_staged_table();
    $hash = hash('sha256', $key);
    $lease = wp_date('Y-m-d H:i:s', time() + min(6 * HOUR_IN_SECONDS, max(60, (int) $lease_seconds)));
    $wpdb->last_error = '';
    $updated = $wpdb->update($table, array('lease_until'=>$lease,'last_error'=>null), array('object_hash'=>$hash,'status'=>'staged'), array('%s','%s'), array('%s','%s'));
    if ($updated === false || !empty($wpdb->last_error)) return false;
    if ($updated > 0) return true;
    $wpdb->last_error = '';
    $state = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$table} WHERE object_hash=%s", $hash));
    if (!empty($wpdb->last_error) || $state === 'deleting') return false;
    if ($state === 'staged') return true;
    return hck_r2_track_staged($key, $lease_seconds);
}

/** Remove tracking only after an object delete has actually succeeded or a committed row owns it. */
function hck_r2_untrack_staged($key) {
    global $wpdb;
    $key = hck_r2_normalize_object_key($key);
    if (is_wp_error($key) || !hck_r2_staged_table_install()) return false;
    $wpdb->last_error = '';
    $deleted = $wpdb->delete(hck_r2_staged_table(), array('object_hash'=>hash('sha256',$key)), array('%s'));
    if ($deleted === false || !empty($wpdb->last_error)) return false;
    // Remove any pre-v0.1.99 entry too; the compatibility list is retired after import.
    $legacy = get_option('hck_r2_staged_objects', null);
    if (is_array($legacy) && array_key_exists($key, $legacy)) { unset($legacy[$key]); update_option('hck_r2_staged_objects', $legacy, false); }
    return true;
}

/** Delete only an unreferenced staged object; uncertain or committed objects are retained. */
function hck_r2_delete_staged_object($key) {
    $key = hck_r2_normalize_object_key($key);
    if (is_wp_error($key)) return $key;

    // A caller may have an ambiguous database result. The committed message
    // or attachment row is authoritative and must win over staged cleanup.
    $reference_state = hck_r2_staged_reference_state($key);
    if ($reference_state === null) {
        return new WP_Error('hck_r2_reference_check_failed', 'Could not verify whether the staged R2 object is referenced; the object was retained for retry.');
    }
    if ($reference_state === true) {
        if (!hck_r2_untrack_staged($key)) {
            return new WP_Error('hck_r2_untrack_failed', 'The R2 object is referenced by a saved attachment, but its staged tracker could not be retired.');
        }
        return true;
    }

    $result = hck_r2_delete_object($key);
    if (is_wp_error($result)) return $result;
    if (!hck_r2_untrack_staged($key)) {
        return new WP_Error('hck_r2_untrack_failed', 'The R2 object was deleted, but its staged tracker could not be retired; cleanup will retry.');
    }
    return true;
}

/** Return true/false for committed references, or null when the database could not verify safety. */
function hck_r2_staged_reference_state($key) {
    global $wpdb;
    $reference = 'r2://' . (string) $key;
    $tables = array(
        array($wpdb->prefix . 'hc_ai_escalation_messages', 'attachment_path'),
        array($wpdb->prefix . 'hck_ticket_attachments', 'file_path')
    );
    foreach ($tables as $pair) {
        list($table, $column) = $pair;
        $wpdb->last_error = '';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if (!empty($wpdb->last_error)) return null;
        if ($exists !== $table) continue;
        $wpdb->last_error = '';
        $found = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column}=%s", $reference));
        if (!empty($wpdb->last_error) || !is_numeric($found)) return null;
        if ((int) $found > 0) return true;
    }
    return false;
}

function hck_r2_release_staged_claim($id, $reason = '') {
    global $wpdb;
    $wpdb->update(hck_r2_staged_table(), array('status'=>'staged','claim_started_at'=>null,'lease_until'=>null,'last_error'=>sanitize_text_field((string)$reason)), array('id'=>(int)$id,'status'=>'deleting'), array('%s','%s','%s','%s'), array('%d','%s'));
}

/**
 * Reclaim expired staged objects in bounded batches. A committed attachment row
 * always wins over the staging tracker; DB errors or R2 delete failures never
 * cause the tracker to be discarded.
 */
function hck_r2_cleanup_staged($limit = 100) {
    global $wpdb;
    if (!hck_r2_staged_table_install()) return 0;
    $table = hck_r2_staged_table();
    $legacy = get_option('hck_r2_staged_objects', null);
    if (is_array($legacy)) {
        foreach ($legacy as $key => $created) {
            if (!hck_r2_track_staged((string)$key, 0, (int)$created)) {
                error_log('[HCK R2] Legacy staged-object tracker import failed; cleanup paused.');
                return 0;
            }
        }
        delete_option('hck_r2_staged_objects');
    }
    $limit = max(1, min(500, (int)$limit));
    $cutoff = wp_date('Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS);
    $lease_now = current_time('mysql');
    $claim_cutoff = wp_date('Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS);
    $now = current_time('mysql');
    $wpdb->last_error = '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id,object_key FROM {$table}
         WHERE (status='staged' AND created_at < %s AND (lease_until IS NULL OR lease_until < %s))
            OR (status='deleting' AND (claim_started_at IS NULL OR claim_started_at < %s))
         ORDER BY id ASC LIMIT %d",
        $cutoff, $lease_now, $claim_cutoff, $limit
    ));
    if (!empty($wpdb->last_error) || !is_array($rows)) {
        error_log('[HCK R2] Could not read staged-object cleanup queue: ' . $wpdb->last_error);
        return 0;
    }
    $deleted = 0;
    foreach ($rows as $row) {
        $wpdb->last_error = '';
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='deleting',claim_started_at=%s
             WHERE id=%d AND ((status='staged' AND created_at < %s AND (lease_until IS NULL OR lease_until < %s))
                OR (status='deleting' AND (claim_started_at IS NULL OR claim_started_at < %s)))",
            $now, (int)$row->id, $cutoff, $lease_now, $claim_cutoff
        ));
        if ($claimed !== 1) continue;
        $reference_state = hck_r2_staged_reference_state((string)$row->object_key);
        if ($reference_state === null) {
            hck_r2_release_staged_claim((int)$row->id, 'Database reference check failed; object retained for retry.');
            continue;
        }
        if ($reference_state === true) {
            // The message row is authoritative. Retire only this tracker entry.
            $wpdb->delete($table, array('id'=>(int)$row->id,'status'=>'deleting'), array('%d','%s'));
            continue;
        }
        $result = hck_r2_delete_object((string)$row->object_key);
        if (is_wp_error($result)) {
            hck_r2_release_staged_claim((int)$row->id, $result->get_error_message());
            continue;
        }
        $removed = $wpdb->delete($table, array('id'=>(int)$row->id,'status'=>'deleting'), array('%d','%s'));
        if ($removed === false) {
            // The next run sees a stale deleting claim; R2 DELETE 404 is idempotent.
            error_log('[HCK R2] Object was deleted but its tracker row could not be removed: ' . (int)$row->id);
            continue;
        }
        $deleted++;
    }

    // Continue large expired-object backlogs in bounded follow-up batches.
    $wpdb->last_error = '';
    $remaining = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table}
         WHERE (status='staged' AND created_at < %s AND (lease_until IS NULL OR lease_until < %s))
            OR (status='deleting' AND (claim_started_at IS NULL OR claim_started_at < %s))",
        $cutoff, $lease_now, $claim_cutoff
    ));
    if (!empty($wpdb->last_error)) {
        error_log('[HCK R2] Could not count remaining staged objects: ' . $wpdb->last_error);
    } elseif ((int)$remaining > 0 && !wp_next_scheduled('hck_r2_cleanup_staged_event')) {
        wp_schedule_single_event(time() + 60, 'hck_r2_cleanup_staged_event');
    }
    return $deleted;
}
add_action('hck_r2_cleanup_staged_event', 'hck_r2_cleanup_staged');

add_action('admin_post_hck_r2_save',function(){ if(!current_user_can('manage_options'))wp_die('Unauthorized',403);check_admin_referer('hck_r2_save');$old=get_option('hck_r2_config',array());$secret=trim((string)wp_unslash($_POST['secret_key']??''));$enc=$secret!==''?hck_r2_encrypt($secret):($old['secret_enc']??'');if(is_wp_error($enc))wp_die(esc_html($enc->get_error_message()));$cfg=array('account_id'=>sanitize_text_field(wp_unslash($_POST['account_id']??'')),'bucket'=>sanitize_text_field(wp_unslash($_POST['bucket']??'')),'access_key'=>sanitize_text_field(wp_unslash($_POST['access_key']??'')),'secret_enc'=>$enc);update_option('hck_r2_config',$cfg,false);delete_option('hck_r2_tested_at');wp_safe_redirect(add_query_arg('r2_saved','1',home_url('/support-operations/')).'#configuration-r2');exit;});
add_action('wp_ajax_hck_r2_test',function(){if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>'Unauthorized'),403);check_ajax_referer('hck_nonce','nonce');$r=hck_r2_test_connection();if(is_wp_error($r))wp_send_json_error(array('message'=>$r->get_error_message()),503);wp_send_json_success(array('message'=>'R2 upload, read-back and delete tests passed.'));});
add_action('admin_post_hck_r2_set_mode',function(){if(!current_user_can('manage_options'))wp_die('Unauthorized',403);check_admin_referer('hck_r2_set_mode');$mode=sanitize_key($_POST['mode']??'local');if(!in_array($mode,array('local','r2'),true))$mode='local';if($mode==='r2'&&(!get_option('hck_r2_tested_at','')||!hck_r2_is_configured()))wp_die('Test the R2 connection before enabling R2 storage.');update_option('hck_file_storage_mode',$mode,false);if($mode==='r2'){delete_option('hck_r2_migration_complete');if(!wp_next_scheduled('hck_r2_migrate_event'))wp_schedule_single_event(time()+15,'hck_r2_migrate_event');}else{wp_clear_scheduled_hook('hck_r2_migrate_event');delete_option('hck_r2_cron_last_result');}wp_safe_redirect(home_url('/support-operations/#configuration-r2'));exit;});

/** Resumable attachment migration. Local originals are intentionally retained. */
function hck_r2_migrate_batch($limit = 25) {
    global $wpdb;
    if (hck_r2_storage_mode() !== 'r2') return array('migrated'=>0,'remaining'=>0,'message'=>'Select R2 storage after testing the connection.');
    if (get_transient('hck_r2_migration_lock')) return array('migrated'=>0,'remaining'=>-1,'message'=>'A migration batch is already running.');
    set_transient('hck_r2_migration_lock',1,5*MINUTE_IN_SECONDS);
    $limit=max(1,min(50,(int)$limit));
    $migrated=0;
    $errors=array();
    // A failed table/read/count query must not be mistaken for an empty backlog.
    $abort = function($context) use ($wpdb, &$errors, &$migrated) {
        $detail=trim((string)$wpdb->last_error);
        $errors[]=$context.' query failed'.($detail!==''?': '.$detail:'; migration was paused.');
        update_option('hck_r2_migration_last',array('at'=>current_time('mysql'),'migrated'=>$migrated,'remaining'=>-1,'errors'=>array_slice($errors,0,20)),false);
        delete_transient('hck_r2_migration_lock');
        if(!wp_next_scheduled('hck_r2_migrate_event')) wp_schedule_single_event(time()+60,'hck_r2_migrate_event');
        return array('migrated'=>$migrated,'remaining'=>-1,'errors'=>$errors,'message'=>'Migration paused because a database query failed. The completion marker was not changed.');
    };

    $hck_table=$wpdb->prefix.'hck_ticket_attachments';
    $wpdb->last_error='';
    $hck_table_result=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hck_table));
    if(!empty($wpdb->last_error)) return $abort('HCK attachment table check');
    $hck_exists=$hck_table_result===$hck_table;
    $hck_rows=array();
    if($hck_exists) {
        $wpdb->last_error='';
        $hck_rows=$wpdb->get_results($wpdb->prepare("SELECT id,file_path,filename FROM {$hck_table} WHERE file_path NOT LIKE 'r2://%%' AND cleanup_status='ready' ORDER BY id ASC LIMIT %d",$limit));
        if(!empty($wpdb->last_error)||!is_array($hck_rows)) return $abort('HCK attachment batch read');
    }

    foreach($hck_rows as $row) {
        // Reuse the protected local path resolver; never migrate a symlink or
        // a file outside the private HCK upload directory into R2.
        $local=function_exists('hck_attachment_path') ? hck_attachment_path($row) : '';
        if(!$local||!is_readable($local)||!is_file($local)) { $errors[]='HCK attachment '.$row->id.': local source missing or unsafe'; continue; }
        $key='hck-tickets/'.basename($local);
        // Migration-created objects use the same orphan tracker as staged uploads.
        if(!hck_r2_track_staged($key,2*HOUR_IN_SECONDS)) {
            $errors[]='HCK attachment '.$row->id.': could not register the R2 object for safe cleanup';
            continue;
        }
        $put=hck_r2_put_file($key,$local,'application/octet-stream');
        if(is_wp_error($put)) { $errors[]='HCK attachment '.$row->id.': '.$put->get_error_message(); continue; }
        $bytes=hck_r2_get_object($key);
        $local_size=@filesize($local);
        $local_hash=@hash_file('sha256',$local);
        if(is_wp_error($bytes)||$local_size===false||!is_string($local_hash)||strlen($bytes)!==(int)$local_size||!hash_equals($local_hash,hash('sha256',(string)$bytes))) { $errors[]='HCK attachment '.$row->id.': R2 verification failed'; continue; }
        $changed=$wpdb->update($hck_table,array('file_path'=>'r2://'.$key),array('id'=>(int)$row->id,'file_path'=>$row->file_path,'cleanup_status'=>'ready'),array('%s'),array('%d','%s','%s'));
        if($changed===1) {
            $migrated++;
            if(function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hck_attachment',(int)$row->id);
            hck_r2_untrack_staged($key);
        } elseif($changed===false) {
            $errors[]='HCK attachment '.$row->id.': database path update failed: '.$wpdb->last_error;
        }
    }

    $remaining_hck=0;
    if($hck_exists) {
        $wpdb->last_error='';
        $remaining_hck_value=$wpdb->get_var("SELECT COUNT(*) FROM {$hck_table} WHERE file_path NOT LIKE 'r2://%' AND cleanup_status='ready'");
        if(!empty($wpdb->last_error)||!is_numeric($remaining_hck_value)) return $abort('HCK remaining attachment count');
        $remaining_hck=(int)$remaining_hck_value;
    }

    $hc_table=$wpdb->prefix.'hc_ai_escalation_messages';
    $wpdb->last_error='';
    $hc_table_result=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$hc_table));
    if(!empty($wpdb->last_error)) return $abort('HelpCenter attachment table check');
    $hc_exists=$hc_table_result===$hc_table;
    if($remaining_hck < $limit && $hc_exists) {
        $room=max(1,$limit-$migrated);
        $wpdb->last_error='';
        $hc_rows=$wpdb->get_results($wpdb->prepare("SELECT id,attachment_path FROM {$hc_table} WHERE attachment_path IS NOT NULL AND attachment_path<>'' AND attachment_path NOT LIKE 'r2://%%' ORDER BY id ASC LIMIT %d",$room));
        if(!empty($wpdb->last_error)||!is_array($hc_rows)) return $abort('HelpCenter attachment batch read');

        foreach($hc_rows as $row) {
            $source_path=(string)$row->attachment_path;
            // Migration, download, retention and email must identify the same
            // legacy source. Ambiguous duplicate basenames remain untouched.
            $candidate=class_exists('HC_Live_Support') && is_callable(array('HC_Live_Support','resolve_attachment_storage_reference'))
                ? HC_Live_Support::resolve_attachment_storage_reference($source_path)
                : false;
            // Retain an explicit regular-file/readability guard at the migration boundary.
            $local = is_string($candidate) && strpos($candidate, 'r2://') !== 0
                && is_file($candidate) && is_readable($candidate)
                ? $candidate
                : false;
            if(!$local) {
                $errors[]='HelpCenter attachment '.$row->id.': local source missing, ambiguous or unsafe';
                continue;
            }
            $key='helpcenter/messages/'.(int)$row->id.'/attachment';
            if(!hck_r2_track_staged($key,2*HOUR_IN_SECONDS)) {
                $errors[]='HelpCenter attachment '.$row->id.': could not register the R2 object for safe cleanup';
                continue;
            }
            $put=hck_r2_put_file($key,$local,'application/octet-stream');
            if(is_wp_error($put)) { $errors[]='HelpCenter attachment '.$row->id.': '.$put->get_error_message(); continue; }
            $bytes=hck_r2_get_object($key);
            $local_size=@filesize($local);
            $local_hash=@hash_file('sha256',$local);
            if(is_wp_error($bytes)||$local_size===false||!is_string($local_hash)||strlen($bytes)!==(int)$local_size||!hash_equals($local_hash,hash('sha256',(string)$bytes))) {
                $errors[]='HelpCenter attachment '.$row->id.': R2 verification failed';
                continue;
            }

            // Compare-and-set the source path so retention cannot be undone.
            $changed=$wpdb->update($hc_table,array('attachment_path'=>'r2://'.$key),array('id'=>(int)$row->id,'attachment_path'=>$source_path),array('%s'),array('%d','%s'));
            if($changed===1) {
                $migrated++;
                if(function_exists('hck_cf_live_enqueue_record')) hck_cf_live_enqueue_record('hc_message',(int)$row->id);
                hck_r2_untrack_staged($key);
            } else {
                $wpdb->last_error='';
                $references_value=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$hc_table} WHERE attachment_path=%s",'r2://'.$key));
                $references=(int)$references_value;
                if(!empty($wpdb->last_error)||!is_numeric($references_value)) {
                    $errors[]='HelpCenter attachment '.$row->id.': could not confirm the new R2 object reference after a concurrent update';
                } elseif($references===0) {
                    // A compare-and-set loss can race another subsystem. Recheck
                    // both HelpCenter and HCK committed references before deleting.
                    $cleanup=hck_r2_delete_staged_object($key);
                    if(is_wp_error($cleanup)) $errors[]='HelpCenter attachment '.$row->id.': reference-checked R2 cleanup failed: '.$cleanup->get_error_message();
                }
                $errors[]='HelpCenter attachment '.$row->id.': attachment path changed during migration; database reference was left untouched';
            }
        }
    }

    $remaining_hc=0;
    if($hc_exists) {
        $wpdb->last_error='';
        $remaining_hc_value=$wpdb->get_var("SELECT COUNT(*) FROM {$hc_table} WHERE attachment_path IS NOT NULL AND attachment_path<>'' AND attachment_path NOT LIKE 'r2://%'");
        if(!empty($wpdb->last_error)||!is_numeric($remaining_hc_value)) return $abort('HelpCenter remaining attachment count');
        $remaining_hc=(int)$remaining_hc_value;
    }

    $remaining=$remaining_hck+$remaining_hc;
    update_option('hck_r2_migration_complete',$remaining===0?1:0,false);
    update_option('hck_r2_migration_last',array('at'=>current_time('mysql'),'migrated'=>$migrated,'remaining'=>$remaining,'errors'=>array_slice($errors,0,20)),false);
    delete_transient('hck_r2_migration_lock');
    if($remaining>0&&!wp_next_scheduled('hck_r2_migrate_event')) wp_schedule_single_event(time()+60,'hck_r2_migrate_event');
    return array('migrated'=>$migrated,'remaining'=>$remaining,'errors'=>$errors,'message'=>$remaining===0?'Migration complete. Local originals have been retained.':'Batch complete; remaining attachments will be processed automatically.');
}
add_action('hck_r2_migrate_event',function(){
    update_option('hck_r2_cron_last_run',current_time('mysql'),false);
    $result=hck_r2_migrate_batch(25);
    update_option('hck_r2_cron_last_result',array('migrated'=>(int)($result['migrated']??0),'remaining'=>(int)($result['remaining']??0),'message'=>sanitize_text_field($result['message']??'')),false);
});
add_action('init',function(){
    if (hck_r2_storage_mode() !== 'r2') return;

    // Install/verify the orphan tracker before AJAX or admin-post handlers can
    // open ticket transactions. Lazy DDL from inside a ticket transaction can
    // implicitly commit that transaction on MySQL.
    $GLOBALS['hck_r2_staged_table_ready'] = hck_r2_staged_table_install();
    if (!$GLOBALS['hck_r2_staged_table_ready']) {
        error_log('[HCK R2] Staged-object tracker is unavailable; R2 writes will fail closed until it can be installed.');
        return;
    }

    if(!get_option('hck_r2_migration_complete') && !wp_next_scheduled('hck_r2_migrate_event')) {
        wp_schedule_single_event(time()+30,'hck_r2_migrate_event');
    }
},30);
add_action('wp_ajax_hck_r2_migrate',function(){
    if(!current_user_can('manage_options'))wp_send_json_error(array('message'=>'Unauthorized'),403);
    check_ajax_referer('hck_nonce','nonce');
    update_option('hck_r2_cron_last_run',current_time('mysql'),false);
    $result=hck_r2_migrate_batch(25);
    update_option('hck_r2_cron_last_result',array('migrated'=>(int)($result['migrated']??0),'remaining'=>(int)($result['remaining']??0),'message'=>sanitize_text_field($result['message']??'')),false);
    wp_send_json_success($result);
});
