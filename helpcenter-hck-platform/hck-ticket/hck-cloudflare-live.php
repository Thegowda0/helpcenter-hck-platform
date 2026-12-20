<?php
/**
 * Cloudflare live-data mirror.
 *
 * MySQL remains the source of truth during the migration and shadow-sync phase.
 * WordPress writes a compact durable outbox row in the same DB connection; a
 * background job sends batches to the authenticated Worker/D1 mirror.
 *
 * WordPress users, roles, capabilities and agent credentials are never copied.
 */
if (!defined('ABSPATH')) exit;

function hck_cf_live_entities() {
    global $wpdb;
    return array(
        'hc_category' => array('table'=>$wpdb->prefix.'hc_categories','parent'=>'parent_id','sort'=>'sort_order','updated'=>'updated_at'),
        'hc_article' => array('table'=>$wpdb->prefix.'hc_articles','parent'=>'category_id','sort'=>'sort_order','updated'=>'updated_at'),
        'hc_faq' => array('table'=>$wpdb->prefix.'hc_faqs','parent'=>'destination_id','sort'=>'sort_order','updated'=>'updated_at'),
        'hc_ai_conversation' => array('table'=>$wpdb->prefix.'hc_ai_conversations','parent'=>'session_hash','sort'=>'id','updated'=>'updated_at'),
        'hc_ai_message' => array('table'=>$wpdb->prefix.'hc_ai_messages','parent'=>'conversation_id','sort'=>'conversation_sequence','updated'=>'created_at'),
        'hc_revision' => array('table'=>$wpdb->prefix.'hc_revisions','parent'=>'item_id','sort'=>'id','updated'=>'created_at'),
        'hc_conversation' => array('table'=>$wpdb->prefix.'hc_ai_escalations','parent'=>'user_id','sort'=>'id','updated'=>'last_activity'),
        'hc_message' => array('table'=>$wpdb->prefix.'hc_ai_escalation_messages','parent'=>'ticket_id','sort'=>'ticket_sequence','updated'=>'created_at'),
        'hck_ticket' => array('table'=>$wpdb->prefix.'hck_tickets','parent'=>'user_id','sort'=>'id','updated'=>'updated_at'),
        'hck_message' => array('table'=>$wpdb->prefix.'hck_ticket_messages','parent'=>'ticket_id','sort'=>'id','updated'=>'created_at'),
        'hck_attachment' => array('table'=>$wpdb->prefix.'hck_ticket_attachments','parent'=>'ticket_id','sort'=>'id','updated'=>'created_at'),
        'hck_log' => array('table'=>$wpdb->prefix.'hck_ticket_logs','parent'=>'ticket_id','sort'=>'id','updated'=>'created_at'),
        'hck_rating' => array('table'=>$wpdb->prefix.'hck_ticket_ratings','parent'=>'ticket_id','sort'=>'id','updated'=>'created_at'),
        'hck_customer_note' => array('table'=>$wpdb->prefix.'hck_customer_notes','parent'=>'customer_user_id','sort'=>'id','updated'=>'created_at'),
    );
}

function hck_cf_live_outbox_table() {
    global $wpdb;
    return $wpdb->prefix . 'hck_cf_live_outbox';
}

function hck_cf_live_table_exists($table) {
    global $wpdb;
    $like = method_exists($wpdb, 'esc_like') ? $wpdb->esc_like($table) : addcslashes($table, '_%\\');
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $like)) === $table;
}

function hck_cf_live_install() {
    if (get_option('hck_cf_live_schema_version') === '1') return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $table = hck_cf_live_outbox_table();
    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        record_type varchar(40) NOT NULL,
        record_id varchar(160) NOT NULL,
        parent_id varchar(160) NOT NULL DEFAULT '',
        payload_json longtext NOT NULL,
        status varchar(16) NOT NULL DEFAULT 'pending',
        attempts smallint(5) unsigned NOT NULL DEFAULT 0,
        last_error text DEFAULT NULL,
        created_at datetime NOT NULL,
        sent_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY status_id (status,id),
        KEY record_key (record_type,record_id,id)
    ) {$charset};");
    if (hck_cf_live_table_exists($table)) update_option('hck_cf_live_schema_version', '1', false);
}

add_action('init', 'hck_cf_live_install', 8);
add_action('hck_cf_live_flush_outbox', 'hck_cf_live_flush_outbox');
add_action('hck_cf_live_migration_event', 'hck_cf_live_migration_cron');

/**
 * Enqueue a category plus all articles whose visibility or category membership
 * can be affected by it. Safe to call after any category lifecycle operation.
 */
function hck_cf_live_enqueue_category_tree($category_id) {
    global $wpdb;
    $category_id = absint($category_id);
    if (!$category_id || !hck_cf_live_is_enabled()) return 0;

    $category_ids = class_exists('HC_Lifecycle') && method_exists('HC_Lifecycle', 'tree_ids')
        ? HC_Lifecycle::tree_ids($category_id)
        : array($category_id);
    $category_ids = array_values(array_filter(array_unique(array_map('absint', (array)$category_ids))));
    if (!$category_ids) return 0;

    foreach ($category_ids as $id) hck_cf_live_enqueue_record('hc_category', $id);
    $marks = implode(',', array_fill(0, count($category_ids), '%d'));
    $article_table = $wpdb->prefix . 'hc_articles';
    $relation_table = $wpdb->prefix . 'hc_article_categories';
    $has_relation = hck_cf_live_table_exists($relation_table);
    $join = $has_relation ? " LEFT JOIN {$relation_table} rel ON rel.article_id=a.id" : '';
    $sql = "SELECT DISTINCT a.id FROM {$article_table} a{$join}
            WHERE a.category_id IN ({$marks}) OR a.subcategory_id IN ({$marks})";
    $args = array_merge($category_ids, $category_ids);
    if ($has_relation) {
        $sql .= " OR rel.category_id IN ({$marks})";
        $args = array_merge($args, $category_ids);
    }
    $article_ids = $wpdb->get_col($wpdb->prepare($sql, $args));
    foreach ((array)$article_ids as $article_id) hck_cf_live_enqueue_record('hc_article', (int)$article_id);
    return count($category_ids) + count((array)$article_ids);
}

function hck_cf_live_is_enabled() {
    return get_option('hck_cf_live_sync_enabled', '0') === '1' && function_exists('hck_cf_is_configured') && hck_cf_is_configured();
}

function hck_cf_live_record_from_row($type, $row, $revision = 0) {
    global $wpdb;
    $entities = hck_cf_live_entities();
    if (!isset($entities[$type]) || !is_object($row) || !isset($row->id)) return null;
    $map = $entities[$type];
    $parent = isset($map['parent']) && isset($row->{$map['parent']}) ? (string) $row->{$map['parent']} : '';
    $sort = isset($map['sort']) && isset($row->{$map['sort']}) ? absint($row->{$map['sort']}) : absint($row->id);
    $updated = isset($map['updated']) && !empty($row->{$map['updated']}) ? (string) $row->{$map['updated']} : (string) ($row->created_at ?? '');
    $payload = get_object_vars($row);
    if ($type === 'hck_attachment') {
        unset($payload['cleanup_status'], $payload['cleanup_token'], $payload['cleanup_started_at']);
    }
    if ($type === 'hc_article') {
        // Article-category membership is a composite-key relation table. Store
        // its IDs in the article snapshot so D1 receives one complete article
        // record without inventing a fake auto-increment key for the relation.
        $relation_table = $wpdb->prefix . 'hc_article_categories';
        if (hck_cf_live_table_exists($relation_table)) {
            $payload['category_ids'] = array_values(array_map('absint', (array)$wpdb->get_col($wpdb->prepare(
                "SELECT category_id FROM {$relation_table} WHERE article_id=%d ORDER BY category_id ASC",
                (int)$row->id
            ))));
        } else {
            $payload['category_ids'] = array_values(array_filter(array(absint($row->category_id ?? 0), absint($row->subcategory_id ?? 0))));
        }
    }

    return array(
        'type' => $type,
        'id' => (string) absint($row->id),
        'parent_id' => $parent === '0' ? '' : $parent,
        'sort_order' => $sort,
        'revision' => max(0, (int) $revision),
        'updated_at' => $updated,
        'payload' => $payload,
    );
}

function hck_cf_live_disable_reads_after_enqueue_failure($type, $record_id, $reason) {
    update_option('hck_cf_live_reads_enabled', '0', false);
    $reason = sanitize_text_field((string)$reason);
    error_log('[HCK Cloudflare live] Durable outbox enqueue failed for ' . sanitize_key($type) . ' #' . absint($record_id) . ': ' . substr($reason, 0, 500) . '. D1 reads have been disabled.');
    return false;
}

/**
 * Add the current persisted row to the outbox. Call this after the row's main
 * INSERT/UPDATE, and before COMMIT when the caller already owns a transaction.
 */
function hck_cf_live_enqueue_record($type, $record_id) {
    global $wpdb;
    if (!hck_cf_live_is_enabled()) return false;
    $type = sanitize_key($type);
    $record_id = absint($record_id);
    $entities = hck_cf_live_entities();
    if (!$type || !isset($entities[$type]) || !$record_id) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Invalid mirror record type or ID');

    hck_cf_live_install();
    $source_table = $entities[$type]['table'];
    $outbox = hck_cf_live_outbox_table();
    $wpdb->last_error = '';
    $source_exists = hck_cf_live_table_exists($source_table);
    if (!empty($wpdb->last_error) || !$source_exists) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,!empty($wpdb->last_error)?$wpdb->last_error:'Source table is missing');

    $wpdb->last_error = '';
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$source_table} WHERE id=%d",$record_id));
    if (!empty($wpdb->last_error)) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Source row could not be read: '.$wpdb->last_error);
    if (!$row) {
        hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Source row disappeared before its mirror snapshot');
        return hck_cf_live_enqueue_tombstone($type,$record_id,'',$record_id);
    }

    $record = hck_cf_live_record_from_row($type,$row,0);
    if (!$record) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Source row could not be converted to a mirror record');
    $payload_json = wp_json_encode($record['payload']);
    if (!is_string($payload_json)) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Source payload could not be encoded');

    $wpdb->last_error = '';
    $outbox_exists = hck_cf_live_table_exists($outbox);
    if (!empty($wpdb->last_error) || !$outbox_exists) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,!empty($wpdb->last_error)?$wpdb->last_error:'Durable outbox table is missing');

    $saved = $wpdb->insert($outbox,array(
        'record_type'=>$record['type'],'record_id'=>$record['id'],'parent_id'=>$record['parent_id'],
        'payload_json'=>$payload_json,'status'=>'pending','created_at'=>current_time('mysql')
    ),array('%s','%s','%s','%s','%s','%s'));
    if (!$saved) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Outbox insert failed: '.$wpdb->last_error);
    if (!wp_next_scheduled('hck_cf_live_flush_outbox')) wp_schedule_single_event(time()+15,'hck_cf_live_flush_outbox');
    return (int)$wpdb->insert_id;
}


/**
 * Queue a physical D1 delete after a source record is permanently removed.
 * Revision is the outbox sequence, so an older queued upsert cannot resurrect
 * the record after this tombstone has been applied.
 */
function hck_cf_live_enqueue_tombstone($type, $record_id, $parent_id = '', $sort_order = 0) {
    global $wpdb;
    if (!hck_cf_live_is_enabled()) return false;
    $type = sanitize_key($type);
    $record_id = absint($record_id);
    $parent_id = (string)$parent_id;
    if (!$type || !isset(hck_cf_live_entities()[$type]) || !$record_id || ($parent_id !== '' && !preg_match('/^[A-Za-z0-9._:-]{1,160}$/',$parent_id))) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Invalid mirror tombstone identifiers');

    hck_cf_live_install();
    $outbox = hck_cf_live_outbox_table();
    $payload_json = wp_json_encode(array('__cf_operation'=>'delete','sort_order'=>absint($sort_order)));
    if (!is_string($payload_json)) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Tombstone payload could not be encoded');
    $wpdb->last_error = '';
    $outbox_exists = hck_cf_live_table_exists($outbox);
    if (!empty($wpdb->last_error) || !$outbox_exists) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,!empty($wpdb->last_error)?$wpdb->last_error:'Durable outbox table is missing for a tombstone');
    $saved = $wpdb->insert($outbox,array(
        'record_type'=>$type,'record_id'=>(string)$record_id,'parent_id'=>$parent_id,
        'payload_json'=>$payload_json,'status'=>'pending','created_at'=>current_time('mysql')
    ),array('%s','%s','%s','%s','%s','%s'));
    if (!$saved) return hck_cf_live_disable_reads_after_enqueue_failure($type,$record_id,'Tombstone outbox insert failed: '.$wpdb->last_error);
    if (!wp_next_scheduled('hck_cf_live_flush_outbox')) wp_schedule_single_event(time()+15,'hck_cf_live_flush_outbox');
    return (int)$wpdb->insert_id;
}


function hck_cf_live_bookmark_transient_key($type = '', $parent_id = '') {
    // D1 bookmarks describe a database-wide point in the write history, not a
    // single row. One shared bookmark avoids thousands of per-ticket transients.
    return 'hck_cf_d1_bm_global';
}

function hck_cf_live_store_bookmark($type, $parent_id, $bookmark) {
    $bookmark = trim((string)$bookmark);
    if ($bookmark === '' || strlen($bookmark) > 512 || preg_match('/[\\x00-\\x1F\\x7F]/', $bookmark)) return false;
    // D1 bookmarks are opaque tokens, not sortable version numbers. The write
    // caller holds the shared D1 writer lock until this value is persisted, so
    // save it in the exact order in which our D1 write sessions complete.
    set_transient(hck_cf_live_bookmark_transient_key(), $bookmark, 180 * DAY_IN_SECONDS);
    return true;
}

function hck_cf_live_get_bookmark($type = '', $parent_id = '') {
    return (string)get_transient(hck_cf_live_bookmark_transient_key());
}

/**
 * Serialize D1 write sessions across cron, admin-triggered backfill and manual
 * flushes. D1 bookmarks are opaque, so we cannot compare them to reject a late
 * response; holding this lock through bookmark persistence prevents downgrade.
 */
function hck_cf_live_with_d1_write_lock($callback) {
    global $wpdb;
    if (!is_callable($callback)) return new WP_Error('hck_cf_live_lock_callback', 'Invalid D1 writer callback.');
    $scope = (defined('DB_NAME') ? DB_NAME : '') . '|' . (string)$wpdb->prefix;
    $lock_name = 'hckcf_d1_' . substr(hash('sha256', $scope), 0, 40);
    $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 20)', $lock_name));
    if ((string)$locked !== '1') {
        return new WP_Error('hck_cf_live_writer_busy', 'Another Cloudflare mirror batch is still running. This batch will be retried.');
    }
    try {
        return call_user_func($callback);
    } catch (Throwable $error) {
        error_log('[HCK Cloudflare live] D1 writer exception: ' . $error->getMessage());
        return new WP_Error('hck_cf_live_writer_exception', 'Cloudflare mirror batch failed unexpectedly and will be retried.');
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
    }
}

function hck_cf_live_worker_request($method, $path, $body = null, $timeout = 12, $extra_headers = array()) {
    if (!function_exists('hck_cf_is_configured') || !hck_cf_is_configured()) {
        return new WP_Error('hck_cf_live_not_configured', 'Cloudflare Worker URL and API secret are not configured.');
    }
    $args = array(
        'method' => strtoupper($method),
        'timeout' => max(3, min(30, (int) $timeout)),
        'redirection' => 0,
        'headers' => array(
            'Authorization' => 'Bearer ' . hck_cf_get_api_secret(),
            'Accept' => 'application/json',
        ),
    );
    if ($body !== null) {
        $args['headers']['Content-Type'] = 'application/json';
        $args['body'] = wp_json_encode($body);
    }
    foreach ((array)$extra_headers as $header_name=>$header_value) {
        if (is_scalar($header_value) && (string)$header_value !== '') {
            $args['headers'][(string)$header_name] = (string)$header_value;
        }
    }
    $response = wp_remote_request(hck_cf_worker_url($path), $args);
    if (is_wp_error($response)) return $response;
    $status = (int) wp_remote_retrieve_response_code($response);
    $decoded = json_decode(wp_remote_retrieve_body($response), true);
    if ($status < 200 || $status >= 300 || !is_array($decoded) || empty($decoded['ok'])) {
        $message = is_array($decoded) && !empty($decoded['error']) ? sanitize_text_field($decoded['error']) : 'Cloudflare live-data API returned HTTP ' . $status . '.';
        return new WP_Error('hck_cf_live_http', $message, array('status'=>$status));
    }
    $bookmark = (string)wp_remote_retrieve_header($response, 'x-d1-bookmark');
    if ($bookmark !== '') $decoded['_d1_bookmark'] = $bookmark;
    return $decoded;
}

function hck_cf_live_send_records($records, $source = 'wordpress') {
    if (!$records) return array('accepted'=>0,'rows_written'=>0,'batches'=>0);
    $chunks = array();
    $current = array();
    $current_bytes = 0;
    foreach (array_values($records) as $record) {
        $json = wp_json_encode($record);
        if (!is_string($json)) return new WP_Error('hck_cf_live_json', 'A live record could not be encoded as JSON.');
        $bytes = strlen($json);
        if ($bytes > 1450000) {
            return new WP_Error('hck_cf_live_record_too_large', 'A live record exceeds the safe D1 row size. Record type ' . sanitize_key($record['type'] ?? 'unknown') . ' / ID ' . sanitize_text_field((string)($record['id'] ?? '')) . ' must be stored as an R2 object before it can be mirrored.');
        }
        if ($current && (count($current) >= 50 || $current_bytes + $bytes > 2500000)) {
            $chunks[] = $current;
            $current = array();
            $current_bytes = 0;
        }
        $current[] = $record;
        $current_bytes += $bytes;
    }
    if ($current) $chunks[] = $current;

    $summary = array('accepted'=>0,'rows_written'=>0,'batches'=>0);
    foreach ($chunks as $chunk) {
        $result = hck_cf_live_with_d1_write_lock(function () use ($chunk, $source) {
            $response = hck_cf_live_worker_request('POST', 'v1/live/upsert', array('source'=>$source,'records'=>$chunk), 15);
            if (!is_wp_error($response) && !empty($response['_d1_bookmark'])) {
                hck_cf_live_store_bookmark('', '', $response['_d1_bookmark']);
            }
            return $response;
        });
        if (is_wp_error($result)) return $result;
        $summary['accepted'] += (int)($result['accepted'] ?? count($chunk));
        $summary['rows_written'] += (int)($result['rows_written'] ?? 0);
        $summary['batches']++;
    }
    return $summary;
}

function hck_cf_live_send_deletes($records, $source = 'wordpress') {
    if (!$records) return array('accepted'=>0,'rows_deleted'=>0);
    return hck_cf_live_with_d1_write_lock(function () use ($records, $source) {
        $result = hck_cf_live_worker_request('POST', 'v1/live/delete', array('source'=>$source,'records'=>array_values($records)), 15);
        if (!is_wp_error($result) && !empty($result['_d1_bookmark'])) {
            hck_cf_live_store_bookmark('', '', $result['_d1_bookmark']);
        }
        return $result;
    });
}

/** Flush an oldest-first batch of durable MySQL outbox events to D1. */
function hck_cf_live_flush_outbox($limit = 50) {
    global $wpdb;
    if (!hck_cf_live_is_enabled()) return new WP_Error('hck_cf_live_disabled','Enable Cloudflare live sync after the Worker is provisioned.');
    hck_cf_live_install();
    $table=hck_cf_live_outbox_table();
    $limit=max(1,min(50,absint($limit)?:50));
    $retry_later=static function($delay=120){if(!wp_next_scheduled('hck_cf_live_flush_outbox'))wp_schedule_single_event(time()+max(15,(int)$delay),'hck_cf_live_flush_outbox');};

    $wpdb->last_error='';
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status='pending' ORDER BY id ASC LIMIT %d",$limit));
    if(!empty($wpdb->last_error)){
        error_log('[HCK Cloudflare live] Could not read durable outbox: '.$wpdb->last_error);
        $retry_later();
        return new WP_Error('hck_cf_live_outbox_read_failed','The durable Cloudflare outbox could not be read. A retry has been scheduled.');
    }
    if(!$rows){
        $wpdb->last_error='';
        $pending=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status='pending'");
        if(!empty($wpdb->last_error)){
            error_log('[HCK Cloudflare live] Could not count pending outbox rows: '.$wpdb->last_error);
            $retry_later();
            return new WP_Error('hck_cf_live_outbox_count_failed','Pending Cloudflare outbox rows could not be counted. A retry has been scheduled.');
        }
        return array('sent'=>0,'deleted'=>0,'pending'=>$pending);
    }

    $records=array(); $deletes=array(); $sent_ids=array();
    foreach($rows as $row){
        $payload=json_decode((string)$row->payload_json,true);
        if(!is_array($payload)){
            $invalid=$wpdb->update($table,array('status'=>'failed','last_error'=>'Outbox JSON payload is invalid.'),array('id'=>(int)$row->id),array('%s','%s'),array('%d'));
            if($invalid===false){
                error_log('[HCK Cloudflare live] Could not quarantine invalid outbox row '.(int)$row->id.': '.$wpdb->last_error);
                $retry_later();
                return new WP_Error('hck_cf_live_outbox_invalid_update','An invalid outbox row could not be quarantined. A retry has been scheduled.');
            }
            continue;
        }
        $revision=(int)$row->id;
        if(($payload['__cf_operation']??'')==='delete') $deletes[]=array('type'=>(string)$row->record_type,'id'=>(string)$row->record_id,'parent_id'=>(string)$row->parent_id,'revision'=>$revision);
        else $records[]=array(
            'type'=>(string)$row->record_type,'id'=>(string)$row->record_id,'parent_id'=>(string)$row->parent_id,
            'sort_order'=>absint($payload['ticket_sequence']??$payload['conversation_sequence']??$payload['sort_order']??$row->record_id),
            'revision'=>$revision,'updated_at'=>(string)($payload['updated_at']??$payload['last_activity']??$payload['created_at']??''),
            'payload'=>$payload
        );
        $sent_ids[]=$revision;
    }

    if(!$records&&!$deletes){
        $wpdb->last_error='';
        $pending=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status='pending'");
        if(!empty($wpdb->last_error)){ $retry_later(); return new WP_Error('hck_cf_live_outbox_count_failed','Pending Cloudflare outbox rows could not be counted. A retry has been scheduled.'); }
        return array('sent'=>0,'deleted'=>0,'pending'=>$pending);
    }

    $upsert_result=$records?hck_cf_live_send_records($records,'wordpress-outbox'):array('accepted'=>0,'rows_written'=>0);
    if(is_wp_error($upsert_result)){
        foreach($rows as $row)$wpdb->query($wpdb->prepare("UPDATE {$table} SET attempts=attempts+1,last_error=%s WHERE id=%d AND status='pending'",$upsert_result->get_error_message(),(int)$row->id));
        error_log('[HCK Cloudflare live] Outbox upsert flush failed: '.$upsert_result->get_error_message());
        $retry_later();
        return $upsert_result;
    }

    $delete_result=$deletes?hck_cf_live_send_deletes($deletes,'wordpress-outbox'):array('accepted'=>0,'rows_deleted'=>0);
    if(is_wp_error($delete_result)){
        foreach($rows as $row)$wpdb->query($wpdb->prepare("UPDATE {$table} SET attempts=attempts+1,last_error=%s WHERE id=%d AND status='pending'",$delete_result->get_error_message(),(int)$row->id));
        error_log('[HCK Cloudflare live] Outbox delete flush failed: '.$delete_result->get_error_message());
        $retry_later();
        return $delete_result;
    }

    $ids=array_values(array_filter(array_map('absint',$sent_ids)));
    if($ids){
        $marks=implode(',',array_fill(0,count($ids),'%d'));
        $wpdb->last_error='';
        $marked=$wpdb->query($wpdb->prepare("UPDATE {$table} SET status='sent',sent_at=%s,last_error=NULL WHERE id IN ({$marks}) AND status='pending'",array_merge(array(current_time('mysql')),$ids)));
        if($marked===false||!empty($wpdb->last_error)){
            error_log('[HCK Cloudflare live] Worker accepted the batch but local outbox status update failed: '.$wpdb->last_error);
            $retry_later();
            return new WP_Error('hck_cf_live_outbox_mark_failed','Cloudflare accepted the data, but local outbox status could not be updated. An idempotent retry has been scheduled.');
        }
    }

    $wpdb->last_error='';
    $pending=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status='pending'");
    if(!empty($wpdb->last_error)){
        error_log('[HCK Cloudflare live] Could not count pending rows after flush: '.$wpdb->last_error);
        $retry_later();
        return new WP_Error('hck_cf_live_outbox_count_failed','The mirror write completed, but pending rows could not be counted. A retry has been scheduled.');
    }
    if($pending>0)$retry_later(30);
    return array('sent'=>count($records),'deleted'=>count($deletes),'pending'=>$pending,'upsert_worker'=>$upsert_result,'delete_worker'=>$delete_result);
}


function hck_cf_live_worker_status() {
    return hck_cf_live_worker_request('GET', 'v1/live/status', null, 8);
}

/**
 * Read a scoped set of mirrored records from D1. This helper is deliberately
 * server-side: the Worker secret never reaches the browser and callers must
 * perform their normal WordPress ticket/customer permission checks first.
 */
function hck_cf_live_get_records($type, $parent_id, $args = array()) {
    if (get_option('hck_cf_live_reads_enabled', '0') !== '1') {
        return new WP_Error('hck_cf_live_reads_off', 'Cloudflare reads are not enabled.');
    }
    if (!hck_cf_live_is_enabled()) {
        return new WP_Error('hck_cf_live_not_configured', 'Cloudflare live synchronization is not active.');
    }
    $type = sanitize_key($type);
    $parent_id = (string) $parent_id;
    if (!isset(hck_cf_live_entities()[$type]) || $parent_id === '') {
        return new WP_Error('hck_cf_live_invalid_query', 'Invalid Cloudflare record query.');
    }

    // Do not serve a potentially stale D1 transcript while a committed MySQL
    // change for this ticket is still waiting to be replicated.
    $outbox = hck_cf_live_outbox_table();
    global $wpdb;
    $wpdb->last_error = '';
    $outbox_exists = hck_cf_live_table_exists($outbox);
    if (!empty($wpdb->last_error) || !$outbox_exists) {
        return new WP_Error('hck_cf_live_outbox_missing', 'Cloudflare outbox is unavailable or could not be checked; use the MySQL read path.');
    }
    $wpdb->last_error = '';
    $pending_for_parent = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$outbox} WHERE record_type=%s AND parent_id=%s AND status IN ('pending','failed')",
        $type, $parent_id
    ));
    if (!empty($wpdb->last_error)) {
        return new WP_Error('hck_cf_live_outbox_read_failed', 'Cloudflare outbox state could not be verified; use the MySQL read path.');
    }
    if ($pending_for_parent > 0) {
        return new WP_Error('hck_cf_live_pending_write', 'A recent support update is waiting to replicate; use the MySQL read path for this request.');
    }

    $params = array(
        'type' => $type,
        'parent_id' => $parent_id,
        'limit' => max(1, min(200, absint($args['limit'] ?? 50) ?: 50)),
    );
    if (!empty($args['before_sort'])) $params['before_sort'] = absint($args['before_sort']);
    if (!empty($args['after_sort'])) $params['after_sort'] = absint($args['after_sort']);
    if (!empty($args['before_id'])) $params['before_id'] = absint($args['before_id']);
    if (!empty($args['after_id'])) $params['after_id'] = absint($args['after_id']);
    if (!empty($args['order_by_id'])) $params['order_by_id'] = '1';
    if (!empty($args['roles'])) $params['roles'] = implode(',', array_values(array_intersect(array('user','assistant'), (array)$args['roles'])));
    if (!empty($args['latest'])) $params['latest'] = '1';
    if (!empty($args['exclude_internal'])) $params['exclude_internal'] = '1';

    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $bookmark = hck_cf_live_get_bookmark($type, $parent_id);
    $headers = $bookmark !== '' ? array('x-d1-bookmark'=>$bookmark) : array();
    $result = hck_cf_live_worker_request('GET', 'v1/live/records?' . $query, null, 8, $headers);
    if (is_wp_error($result)) {
        error_log('[HCK Cloudflare live] Read fallback to MySQL for ' . $type . ': ' . $result->get_error_message());
        return $result;
    }
    if (!isset($result['items']) || !is_array($result['items'])) {
        return new WP_Error('hck_cf_live_bad_response', 'Cloudflare returned an invalid live-record response.');
    }
    $records = array();
    foreach ($result['items'] as $item) {
        if (!is_array($item) || empty($item['payload']) || !is_array($item['payload'])) continue;
        $records[] = (object) $item['payload'];
    }
    // Keep the last confirmed write bookmark. Read sessions are not allowed
    // to overwrite it because an older in-flight read could finish after a write.
    update_option('hck_cf_live_last_read_route', array(
        'record_type'=>$type,
        'served_by_region'=>(string)($result['served_by_region'] ?? ''),
        'served_by_primary'=>array_key_exists('served_by_primary',$result) ? (bool)$result['served_by_primary'] : null,
        'checked_at'=>current_time('mysql')
    ), false);
    return $records;
}

function hck_cf_live_source_counts() {
    global $wpdb;
    $counts = array();
    foreach (hck_cf_live_entities() as $type=>$map) {
        if (!hck_cf_live_table_exists($map['table'])) continue;
        $counts[$type] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$map['table']}");
    }
    return $counts;
}

function hck_cf_live_canonical_value($value) {
    if (is_object($value)) $value = get_object_vars($value);
    if (!is_array($value)) return $value;
    $is_list = function_exists('array_is_list') ? array_is_list($value) : array_keys($value) === range(0, count($value) - 1);
    if (!$is_list) ksort($value, SORT_STRING);
    foreach ($value as $key=>$item) $value[$key] = hck_cf_live_canonical_value($item);
    return $value;
}

function hck_cf_live_payload_checksum($payload) {
    $json = json_encode(hck_cf_live_canonical_value($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    return is_string($json) ? hash('sha256', $json) : '';
}

function hck_cf_live_verify_parity() {
    global $wpdb;
    $remote = hck_cf_live_worker_status();
    if (is_wp_error($remote)) return $remote;
    $source = hck_cf_live_source_counts();
    $destination = array();
    foreach ((array)($remote['types'] ?? array()) as $row) {
        $destination[(string)$row['record_type']] = (int)$row['records'];
    }
    $outbox = hck_cf_live_outbox_table();
    $pending = hck_cf_live_table_exists($outbox) ? (int)$wpdb->get_var("SELECT COUNT(*) FROM {$outbox} WHERE status IN ('pending','failed')") : 0;
    $comparison = array();
    $matches = true;
    foreach ($destination as $remote_type=>$remote_count) {
        if (!array_key_exists($remote_type, $source) && (int)$remote_count > 0) {
            $matches = false;
            $comparison[$remote_type] = array('mysql'=>0,'cloudflare'=>(int)$remote_count,'count_matches'=>false,'sample_matches'=>false,'sampled'=>0);
        }
    }
    $sample_matches = true;
    $sample_details = array();
    $entities = hck_cf_live_entities();
    foreach ($source as $type=>$count) {
        $target = (int)($destination[$type] ?? 0);
        $same = $count === $target;
        $comparison[$type] = array('mysql'=>$count,'cloudflare'=>$target,'count_matches'=>$same,'sample_matches'=>null);
        if (!$same) $matches = false;

        // Compare up to three newest source rows per record type against the
        // Worker's canonical payload checksum. Counts alone can miss stale rows.
        if ($count > 0 && isset($entities[$type])) {
            $map = $entities[$type];
            $table = $map['table'];
            $sort_column = preg_replace('/[^A-Za-z0-9_]/', '', (string)($map['sort'] ?? 'id'));
            if ($sort_column === '') $sort_column = 'id';
            $source_rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY {$sort_column} DESC,id DESC LIMIT 3");
            $remote_sample = hck_cf_live_worker_request('GET', 'v1/live/records?' . http_build_query(array('type'=>$type,'limit'=>3,'latest'=>'1'), '', '&', PHP_QUERY_RFC3986), null, 8);
            if (is_wp_error($remote_sample)) return $remote_sample;
            $remote_by_id = array();
            foreach ((array)($remote_sample['items'] ?? array()) as $item) {
                if (is_array($item) && isset($item['id'])) $remote_by_id[(string)$item['id']] = $item;
            }
            $type_sample_ok = true;
            $checked = 0;
            foreach ((array)$source_rows as $source_row) {
                $record_id = (string) absint($source_row->id);
                $normalized_source = hck_cf_live_record_from_row($type, $source_row, 0);
                $source_checksum = $normalized_source ? hck_cf_live_payload_checksum($normalized_source['payload']) : '';
                $remote_item = $remote_by_id[$record_id] ?? null;
                if (!$source_checksum || !$remote_item || empty($remote_item['checksum_sha256']) || !hash_equals($source_checksum, (string)$remote_item['checksum_sha256'])) {
                    $type_sample_ok = false;
                }
                $checked++;
            }
            $comparison[$type]['sample_matches'] = $type_sample_ok;
            $comparison[$type]['sampled'] = $checked;
            if (!$type_sample_ok) $sample_matches = false;
            $sample_details[$type] = array('checked'=>$checked,'matches'=>$type_sample_ok);
        }
    }
    return array(
        'matches'=>$matches && $sample_matches && $pending===0,
        'count_matches'=>$matches,
        'sample_matches'=>$sample_matches,
        'sample_details'=>$sample_details,
        'mysql_counts'=>$source,
        'cloudflare_counts'=>$destination,
        'comparison'=>$comparison,
        'pending_outbox'=>$pending,
        'total_cloudflare_records'=>(int)($remote['total_records']??0)
    );
}

function hck_cf_live_migration_state() {
    $state = get_option('hck_cf_live_migration_state', array());
    return is_array($state) ? $state : array();
}

function hck_cf_live_migration_start() {
    if (!function_exists('hck_cf_is_configured') || !hck_cf_is_configured()) {
        return new WP_Error('hck_cf_live_not_configured', 'Save Cloudflare credentials and deploy the Worker before migrating live support data.');
    }
    $state = hck_cf_live_migration_state();
    if (!empty($state['status']) && $state['status'] === 'running') return $state;
    if (!empty($state['status']) && $state['status'] === 'complete') {
        update_option('hck_cf_live_sync_enabled', '1', false);
        return $state;
    }
    update_option('hck_cf_live_sync_enabled', '1', false);
    $state = array('status'=>'running','started_at'=>current_time('mysql'),'completed_at'=>'','cursors'=>array(),'completed'=>array(),'sent'=>0,'current'=>'');
    update_option('hck_cf_live_migration_state', $state, false);
    if (!wp_next_scheduled('hck_cf_live_migration_event')) wp_schedule_single_event(time() + 20, 'hck_cf_live_migration_event');
    return $state;
}

/** Copy a bounded source-table page to D1. Source rows are never modified or deleted. */
function hck_cf_live_migrate_batch($limit = 50) {
    global $wpdb;
    if (!hck_cf_live_is_enabled()) return new WP_Error('hck_cf_live_disabled', 'Start the Cloudflare live-data migration first.');
    $state = hck_cf_live_migration_state();
    if (empty($state['status']) || $state['status'] !== 'running') return new WP_Error('hck_cf_live_not_running', 'The live-data migration is not running.');
    if (get_transient('hck_cf_live_migration_lock')) return new WP_Error('hck_cf_live_busy', 'A migration batch is already running.');
    set_transient('hck_cf_live_migration_lock', 1, 4 * MINUTE_IN_SECONDS);
    $limit = max(1, min(50, absint($limit) ?: 50));
    $entities = hck_cf_live_entities();
    $current = '';
    foreach ($entities as $type=>$map) {
        if (empty($state['completed'][$type])) { $current = $type; break; }
    }
    if ($current === '') {
        $state['status'] = 'complete';
        $state['completed_at'] = current_time('mysql');
        $state['current'] = '';
        update_option('hck_cf_live_migration_state', $state, false);
        delete_transient('hck_cf_live_migration_lock');
        if (!wp_next_scheduled('hck_cf_live_flush_outbox')) wp_schedule_single_event(time()+5,'hck_cf_live_flush_outbox');
        return array('state'=>$state,'done'=>true);
    }
    $map = $entities[$current];
    $state['current'] = $current;
    if (!hck_cf_live_table_exists($map['table'])) {
        $state['completed'][$current] = 'table_missing';
        update_option('hck_cf_live_migration_state', $state, false);
        delete_transient('hck_cf_live_migration_lock');
        return array('state'=>$state,'done'=>false,'skipped'=>$current);
    }
    $cursor = absint($state['cursors'][$current] ?? 0);
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$map['table']} WHERE id>%d ORDER BY id ASC LIMIT %d", $cursor, $limit));
    if (!$rows) {
        $state['completed'][$current] = true;
        update_option('hck_cf_live_migration_state', $state, false);
        delete_transient('hck_cf_live_migration_lock');
        return array('state'=>$state,'done'=>false,'entity_complete'=>$current);
    }
    $records = array();
    foreach ($rows as $row) {
        $record = hck_cf_live_record_from_row($current, $row, 0);
        if ($record) $records[] = $record;
    }
    if ($records) {
        $sent = hck_cf_live_send_records($records, 'wordpress-backfill');
        if (is_wp_error($sent)) {
            delete_transient('hck_cf_live_migration_lock');
            return $sent;
        }
    }
    $last_row = end($rows);
    $state['cursors'][$current] = $last_row ? (int) $last_row->id : $cursor;
    $state['sent'] = (int)($state['sent'] ?? 0) + count($records);
    update_option('hck_cf_live_migration_state', $state, false);
    delete_transient('hck_cf_live_migration_lock');
    return array('state'=>$state,'sent'=>count($records),'done'=>false,'entity'=>$current,'cursor'=>(int)$state['cursors'][$current]);
}

function hck_cf_live_migration_cron() {
    $state = hck_cf_live_migration_state();
    if (empty($state['status']) || $state['status'] !== 'running') return;
    $result = hck_cf_live_migrate_batch(50);
    if (is_wp_error($result)) {
        update_option('hck_cf_live_migration_last_error', $result->get_error_message(), false);
        if (!wp_next_scheduled('hck_cf_live_migration_event')) wp_schedule_single_event(time()+120,'hck_cf_live_migration_event');
        return;
    }
    if (!wp_next_scheduled('hck_cf_live_migration_event')) wp_schedule_single_event(time()+20,'hck_cf_live_migration_event');
}

add_action('wp_ajax_hck_cf_live_status', function () {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $remote = hck_cf_live_worker_status();
    if (is_wp_error($remote)) wp_send_json_error(array('message'=>$remote->get_error_message()),503);
    $provision_status = get_option('hck_cf_provision_status', array());
    if (!is_array($provision_status)) $provision_status = array();
    wp_send_json_success(array(
        'state'=>hck_cf_live_migration_state(),
        'worker'=>$remote,
        'source_counts'=>hck_cf_live_source_counts(),
        'reads_enabled'=>get_option('hck_cf_live_reads_enabled','0')==='1',
        'read_replication'=>(string)($provision_status['read_replication'] ?? 'not_verified'),
        'read_replication_warning'=>(string)($provision_status['read_replication_warning'] ?? ''),
        'last_read_route'=>get_option('hck_cf_live_last_read_route',array()),
        'pending_outbox'=>hck_cf_live_table_exists(hck_cf_live_outbox_table())?(int)$GLOBALS['wpdb']->get_var('SELECT COUNT(*) FROM '.hck_cf_live_outbox_table()." WHERE status IN ('pending','failed')"):0
    ));
});

add_action('wp_ajax_hck_cf_live_migrate_start', function () {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $state = hck_cf_live_migration_start();
    if (is_wp_error($state)) wp_send_json_error(array('message'=>$state->get_error_message()),503);
    $result = hck_cf_live_migrate_batch(50);
    if (is_wp_error($result)) wp_send_json_error(array('message'=>$result->get_error_message()),503);
    wp_send_json_success(array('message'=>'Cloudflare live-data backfill started. MySQL remains unchanged.','result'=>$result));
});

add_action('wp_ajax_hck_cf_live_migrate_batch', function () {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $result = hck_cf_live_migrate_batch(50);
    if (is_wp_error($result)) wp_send_json_error(array('message'=>$result->get_error_message()),503);
    wp_send_json_success(array('message'=>'Migration batch completed.','result'=>$result));
});

add_action('wp_ajax_hck_cf_live_flush', function () {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $result = hck_cf_live_flush_outbox(50);
    if (is_wp_error($result)) wp_send_json_error(array('message'=>$result->get_error_message()),503);
    wp_send_json_success(array('message'=>'Pending Cloudflare updates flushed.','result'=>$result));
});


add_action('wp_ajax_hck_cf_live_enable_reads', function () {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $state = hck_cf_live_migration_state();
    if (($state['status'] ?? '') !== 'complete') {
        wp_send_json_error(array('message'=>'Finish the resumable backfill before enabling Cloudflare transcript reads.'),409);
    }
    $parity = hck_cf_live_verify_parity();
    if (is_wp_error($parity)) wp_send_json_error(array('message'=>$parity->get_error_message()),503);
    if (empty($parity['matches'])) {
        wp_send_json_error(array('message'=>'Per-type counts, sampled checksums or outbox status did not pass verification. MySQL stays in use.'),409);
    }
    update_option('hck_cf_live_read_verified_at', current_time('mysql'), false);
    update_option('hck_cf_live_reads_enabled', '1', false);
    wp_send_json_success(array('message'=>'Cloudflare D1 transcript reads enabled for the HCK transcript-page pilot. MySQL fallback remains automatic.','result'=>$parity));
});

add_action('wp_ajax_hck_cf_live_disable_reads', function () {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
    check_ajax_referer('hck_nonce','nonce');
    update_option('hck_cf_live_reads_enabled', '0', false);
    wp_send_json_success(array('message'=>'Cloudflare transcript reads disabled. HCK will read transcripts from MySQL.'));
});

add_action('wp_ajax_hck_cf_live_verify', function () {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Administrator permission required.'),403);
    check_ajax_referer('hck_nonce','nonce');
    $result = hck_cf_live_verify_parity();
    if (is_wp_error($result)) wp_send_json_error(array('message'=>$result->get_error_message()),503);
    wp_send_json_success(array('message'=>$result['matches']?'MySQL and Cloudflare row counts and latest sampled payload checksums match; no pending or failed outbox records remain.':'Mirror verification is not yet at parity. MySQL remains the source of truth.','result'=>$result));
});
