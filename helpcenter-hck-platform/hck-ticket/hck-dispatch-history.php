<?php
/**
 * Durable HCK automatic-assignment run history.
 *
 * This is operational telemetry only. It stores aggregate counters and trigger
 * metadata, never customer messages, email addresses, ticket subjects or secrets.
 */
if (!defined('ABSPATH')) exit;

function hck_dispatch_history_table() {
    global $wpdb;
    return $wpdb->prefix . 'hck_dispatch_runs';
}

function hck_dispatch_history_install() {
    global $wpdb;
    $table = hck_dispatch_history_table();
    $version = '1';
    if (get_option('hck_dispatch_history_db_version') === $version) {
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        if ($found === $table) return;
    }

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        trigger_name varchar(40) NOT NULL DEFAULT 'event',
        outcome varchar(48) NOT NULL DEFAULT 'unknown',
        started_at datetime NOT NULL,
        finished_at datetime NOT NULL,
        duration_ms int(10) unsigned NOT NULL DEFAULT 0,
        queue_before int(10) unsigned NOT NULL DEFAULT 0,
        queue_after int(10) unsigned NOT NULL DEFAULT 0,
        batch_limit int(10) unsigned NOT NULL DEFAULT 20,
        tickets_examined int(10) unsigned NOT NULL DEFAULT 0,
        online_agents int(10) unsigned NOT NULL DEFAULT 0,
        candidate_checks int(10) unsigned NOT NULL DEFAULT 0,
        capacity_blocked int(10) unsigned NOT NULL DEFAULT 0,
        workload_unavailable int(10) unsigned NOT NULL DEFAULT 0,
        lock_conflicts int(10) unsigned NOT NULL DEFAULT 0,
        presence_rechecks_failed int(10) unsigned NOT NULL DEFAULT 0,
        capacity_rechecks_failed int(10) unsigned NOT NULL DEFAULT 0,
        conditional_write_conflicts int(10) unsigned NOT NULL DEFAULT 0,
        database_write_errors int(10) unsigned NOT NULL DEFAULT 0,
        assigned_count int(10) unsigned NOT NULL DEFAULT 0,
        error_type varchar(80) NOT NULL DEFAULT '',
        details_json longtext DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY started_at (started_at),
        KEY outcome (outcome),
        KEY trigger_name (trigger_name)
    ) {$charset};");

    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if ($found === $table) {
        update_option('hck_dispatch_history_db_version', $version, false);
        if (!wp_next_scheduled('hck_dispatch_history_prune')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'hck_dispatch_history_prune');
        }
    }
}
add_action('init', 'hck_dispatch_history_install', 8);

function hck_dispatch_history_retention_days() {
    $days = function_exists('hck_get_setting')
        ? absint(hck_get_setting('hck_dispatch_history_retention_days', '30'))
        : 30;
    return max(7, min(365, $days ?: 30));
}

function hck_prune_dispatch_history() {
    global $wpdb;
    $table = hck_dispatch_history_table();
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if ($found !== $table) return 0;
    $cutoff = wp_date('Y-m-d H:i:s', current_time('timestamp', true) - (hck_dispatch_history_retention_days() * DAY_IN_SECONDS));
    $deleted = $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE started_at < %s", $cutoff));
    return $deleted === false ? 0 : (int) $deleted;
}
add_action('hck_dispatch_history_prune', 'hck_prune_dispatch_history');

function hck_record_dispatch_run($run) {
    global $wpdb;
    if (!is_array($run)) return false;
    $table = hck_dispatch_history_table();
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if ($found !== $table) return false;

    $started_at = sanitize_text_field((string) ($run['started_at'] ?? current_time('mysql')));
    $finished_at = sanitize_text_field((string) ($run['finished_at'] ?? current_time('mysql')));
    $details = $run['details'] ?? array();
    if (!is_array($details)) $details = array();
    $details_json = wp_json_encode($details);
    if (!is_string($details_json)) $details_json = '{}';

    $row = array(
        'trigger_name' => sanitize_key((string) ($run['trigger_name'] ?? 'event')),
        'outcome' => sanitize_key((string) ($run['outcome'] ?? 'unknown')),
        'started_at' => $started_at,
        'finished_at' => $finished_at,
        'duration_ms' => max(0, (int) ($run['duration_ms'] ?? 0)),
        'queue_before' => max(0, (int) ($run['queue_before'] ?? 0)),
        'queue_after' => max(0, (int) ($run['queue_after'] ?? 0)),
        'batch_limit' => max(1, min(50, (int) ($run['batch_limit'] ?? 20))),
        'tickets_examined' => max(0, (int) ($run['tickets_examined'] ?? 0)),
        'online_agents' => max(0, (int) ($run['online_agents'] ?? 0)),
        'candidate_checks' => max(0, (int) ($run['candidate_checks'] ?? 0)),
        'capacity_blocked' => max(0, (int) ($run['capacity_blocked'] ?? 0)),
        'workload_unavailable' => max(0, (int) ($run['workload_unavailable'] ?? 0)),
        'lock_conflicts' => max(0, (int) ($run['lock_conflicts'] ?? 0)),
        'presence_rechecks_failed' => max(0, (int) ($run['presence_rechecks_failed'] ?? 0)),
        'capacity_rechecks_failed' => max(0, (int) ($run['capacity_rechecks_failed'] ?? 0)),
        'conditional_write_conflicts' => max(0, (int) ($run['conditional_write_conflicts'] ?? 0)),
        'database_write_errors' => max(0, (int) ($run['database_write_errors'] ?? 0)),
        'assigned_count' => max(0, (int) ($run['assigned_count'] ?? 0)),
        'error_type' => sanitize_key((string) ($run['error_type'] ?? '')),
        'details_json' => $details_json,
    );
    $formats = array('%s','%s','%s','%s','%d','%d','%d','%d','%d','%d','%d','%d','%d','%d','%d','%d','%d','%d','%d','%s','%s');
    return $wpdb->insert($table, $row, $formats) ? (int) $wpdb->insert_id : false;
}

function hck_get_dispatch_history($limit = 10) {
    global $wpdb;
    $table = hck_dispatch_history_table();
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    if ($found !== $table) return array();
    $limit = max(1, min(50, absint($limit) ?: 10));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT id,trigger_name,outcome,started_at,finished_at,duration_ms,queue_before,queue_after,
                batch_limit,tickets_examined,online_agents,candidate_checks,capacity_blocked,
                workload_unavailable,lock_conflicts,presence_rechecks_failed,
                capacity_rechecks_failed,conditional_write_conflicts,database_write_errors,
                assigned_count,error_type,details_json
         FROM {$table} ORDER BY id DESC LIMIT %d",
        $limit
    ), ARRAY_A);
    if (!is_array($rows)) return array();
    foreach ($rows as &$row) {
        foreach (array('id','duration_ms','queue_before','queue_after','batch_limit','tickets_examined','online_agents','candidate_checks','capacity_blocked','workload_unavailable','lock_conflicts','presence_rechecks_failed','capacity_rechecks_failed','conditional_write_conflicts','database_write_errors','assigned_count') as $key) {
            $row[$key] = (int) ($row[$key] ?? 0);
        }
        $details = json_decode((string) ($row['details_json'] ?? ''), true);
        $row['details'] = is_array($details) ? $details : array();
        unset($row['details_json']);
    }
    unset($row);
    return $rows;
}
