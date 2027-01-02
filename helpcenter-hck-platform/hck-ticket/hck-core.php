<?php
/**
 * HCK Ticket System - Core Helpers
 */

if (!defined('ABSPATH')) exit;

// =============================================
// SETTINGS
// =============================================
function hck_get_setting($key, $default = '') {
    global $wpdb;
    $cache_key = 'hck_setting_' . sanitize_key($key);
    $found = false;
    $cached = wp_cache_get($cache_key, 'hck', false, $found);
    if ($found) return $cached;
    $table = $wpdb->prefix . 'hck_ticket_settings';
    $value = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$table} WHERE setting_key=%s LIMIT 1", $key));
    if ($value === null) $value = $default;
    wp_cache_set($cache_key, $value, 'hck', 60);
    return $value;
}

function hck_get_all_settings() {
    global $wpdb;
    $table = $wpdb->prefix . 'hck_ticket_settings';
    $rows = $wpdb->get_results("SELECT setting_key, setting_value FROM $table");
    $out = array();
    foreach ($rows as $r) $out[$r->setting_key] = $r->setting_value;
    return $out;
}

/** Update one HCK setting and invalidate the per-key object cache. */
function hck_update_setting($key, $value) {
    global $wpdb;
    $key = sanitize_key($key);
    if ($key === '') return false;
    $table = $wpdb->prefix . 'hck_ticket_settings';
    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE setting_key=%s LIMIT 1", $key));
    if ($exists) {
        $result = $wpdb->update(
            $table,
            array('setting_value' => (string) $value, 'updated_at' => current_time('mysql')),
            array('setting_key' => $key)
        );
    } else {
        $now = current_time('mysql');
        $result = $wpdb->insert($table, array(
            'setting_key' => $key,
            'setting_value' => (string) $value,
            'created_at' => $now,
            'updated_at' => $now,
        ));
    }
    wp_cache_delete('hck_setting_' . $key, 'hck');
    return $result !== false;
}

// =============================================
// TICKET HELPERS
// =============================================
function hck_get_ticket($id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}hck_tickets WHERE id = %d",
        $id
    ));
}

function hck_get_messages($ticket_id, $include_internal = true) {
    global $wpdb;
    $where = $include_internal ? '' : ' AND is_internal = 0';
    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}hck_ticket_messages WHERE ticket_id = %d{$where} ORDER BY created_at ASC,id ASC",
        $ticket_id
    ));
}

/** Fetch a bounded chronological transcript page using the message ID as a stable cursor. */
function hck_get_messages_page($ticket_id, $include_internal = true, $before_id = 0, $limit = 50) {
    global $wpdb;
    $ticket_id = absint($ticket_id);
    if (!$ticket_id) return array('messages' => array(), 'has_more' => false, 'next_before_id' => 0);
    $limit = max(1, min(100, absint($limit) ?: 50));
    $before_id = absint($before_id);

    // D1 is used only after an administrator completes the backfill and passes
    // record-count parity. Access control remains in the existing WordPress
    // ticket endpoints. Any Worker/read error falls back to the MySQL source.
    if (function_exists('hck_cf_live_get_records') && get_option('hck_cf_live_reads_enabled', '0') === '1') {
        $remote = hck_cf_live_get_records('hck_message', (string)$ticket_id, array(
            'before_sort' => $before_id,
            'latest' => !$before_id,
            'limit' => $limit + 1,
            'exclude_internal' => !$include_internal,
        ));
        if (!is_wp_error($remote)) {
            $has_more = count($remote) > $limit;
            if ($has_more) array_shift($remote); // the extra row is the oldest cursor row
            $next_before_id = $remote ? (int)($remote[0]->id ?? 0) : 0;
            return array('messages'=>$remote,'has_more'=>$has_more,'next_before_id'=>$next_before_id,'source'=>'cloudflare');
        }
    }

    $where = $include_internal ? '' : ' AND is_internal = 0';
    $cursor = $before_id ? $wpdb->prepare(' AND id < %d', $before_id) : '';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}hck_ticket_messages WHERE ticket_id = %d{$where}{$cursor} ORDER BY id DESC LIMIT %d",
        $ticket_id, $limit + 1
    ));
    $has_more = count((array) $rows) > $limit;
    if ($has_more) array_pop($rows);
    $rows = array_reverse((array) $rows);
    $next_before_id = $rows ? (int) $rows[0]->id : 0;
    return array('messages' => $rows, 'has_more' => $has_more, 'next_before_id' => $next_before_id, 'source' => 'mysql');
}

function hck_get_attachments($message_id) {
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}hck_ticket_attachments WHERE message_id = %d",
        $message_id
    ));
}

/**
 * Fetch attachments for a message collection in one query.
 * Returns a message_id => attachment rows map to avoid N+1 queries in transcripts.
 */
function hck_get_attachments_for_messages($message_ids) {
    global $wpdb;
    $ids = array_values(array_unique(array_filter(array_map('absint', (array) $message_ids))));
    if (!$ids) return array();
    // Keep the IN clause bounded even if a caller accidentally passes a huge transcript.
    $ids = array_slice($ids, 0, 1000);
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    $sql = $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}hck_ticket_attachments WHERE message_id IN ({$placeholders}) ORDER BY message_id ASC,id ASC",
        $ids
    );
    $rows = $wpdb->get_results($sql);
    $grouped = array();
    foreach ((array) $rows as $row) {
        $message_id = (int) $row->message_id;
        if (!isset($grouped[$message_id])) $grouped[$message_id] = array();
        $grouped[$message_id][] = $row;
    }
    return $grouped;
}

function hck_get_ticket_number($ticket) {
    if (!empty($ticket->ticket_number)) return (string)$ticket->ticket_number;
    $type = isset($ticket->ticket_type) && $ticket->ticket_type === 'hc' ? 'hc' : 'tc';
    $year = !empty($ticket->created_at) ? (int)mysql2date('Y',$ticket->created_at) : (int)wp_date('Y');
    $sequence = !empty($ticket->ticket_sequence) ? (int)$ticket->ticket_sequence : (int)$ticket->id;
    return function_exists('hck_format_ticket_number') ? hck_format_ticket_number($year,$sequence,$type) : ('HCK-'.$year.'-'.str_pad((string)$sequence,6,'0',STR_PAD_LEFT));
}

function hck_get_ticket_user_id($ticket) {
    // Handle both schema variants — always return int for strict comparison
    if (isset($ticket->user_id) && $ticket->user_id) return (int) $ticket->user_id;
    if (isset($ticket->customer_id) && $ticket->customer_id) return (int) $ticket->customer_id;
    return 0;
}

function hck_get_ticket_agent_id($ticket) {
    if (isset($ticket->agent_id) && $ticket->agent_id) return (int) $ticket->agent_id;
    if (isset($ticket->assigned_to) && $ticket->assigned_to) return (int) $ticket->assigned_to;
    return 0;
}



/** Revoke one anonymous bearer credential after its ticket identity has changed. */
function hck_revoke_guest_session_credential($token_hash) {
    $token_hash=strtolower(trim((string)$token_hash));
    if (!preg_match('/^[a-f0-9]{64}$/',$token_hash)) return false;
    global $wpdb;
    $table=$wpdb->prefix.'hck_guest_sessions';
    $wpdb->last_error='';
    $deleted=$wpdb->delete($table,array('token_hash'=>$token_hash),array('%s'));
    if ($deleted===false || !empty($wpdb->last_error)) {
        error_log('[HCK guest access] Could not revoke a stale guest session credential: '.$wpdb->last_error);
        return false;
    }
    return true;
}

/** Return the ticket ID authorized by the current short-lived guest ticket session. */
function hck_guest_session_ticket_id($requested_ticket_id = 0) {
    if (is_user_logged_in()) return 0;
    $requested_ticket_id = absint($requested_ticket_id);
    $cookie_name = $requested_ticket_id ? 'hck_guest_ticket_' . $requested_ticket_id : '';
    $token = $cookie_name && !empty($_COOKIE[$cookie_name]) ? sanitize_text_field(wp_unslash($_COOKIE[$cookie_name])) : '';
    if (!$token && !$requested_ticket_id && !empty($_COOKIE['hck_guest_ticket'])) $token = sanitize_text_field(wp_unslash($_COOKIE['hck_guest_ticket']));
    if (!preg_match('/^[A-Fa-f0-9]{64}$/', $token)) return 0;
    global $wpdb;
    $wpdb->last_error = '';
    $session_token_hash=hash('sha256',$token);
    $row = $wpdb->get_row($wpdb->prepare(
        'SELECT ticket_id,email FROM ' . $wpdb->prefix . 'hck_guest_sessions WHERE token_hash=%s AND expires_at>%s LIMIT 1',
        $session_token_hash, current_time('mysql')
    ));
    if (!empty($wpdb->last_error) || !$row || ($requested_ticket_id && (int)$row->ticket_id !== $requested_ticket_id)) return 0;

    // A guest session is valid only for the unclaimed ticket and the exact
    // customer email verified when the session was issued. If an administrator
    // or another trusted workflow changes that identity, the old browser
    // credential must stop authorizing ticket, AJAX and file access.
    $ticket_id = (int)$row->ticket_id;
    $wpdb->last_error = '';
    $ticket = hck_get_ticket($ticket_id);
    if (!empty($wpdb->last_error)) return 0;
    if (!$ticket || hck_get_ticket_user_id($ticket) > 0) {
        hck_revoke_guest_session_credential($session_token_hash);
        return 0;
    }

    $session_email = strtolower(sanitize_email((string)($row->email ?? '')));
    $ticket_email = strtolower(sanitize_email((string)($ticket->customer_email ?? '')));
    if ($session_email === '' || $ticket_email === '' || !hash_equals($ticket_email, $session_email)) {
        // Do not merely deny this request: otherwise changing the ticket email
        // back later would silently reactivate the old still-live cookie.
        hck_revoke_guest_session_credential($session_token_hash);
        return 0;
    }

    return $ticket_id;
}

// =============================================
// STATUS / PRIORITY LABELS
// =============================================
function hck_get_status_label($status) {
    $labels = array(
        'open'           => 'Open',
        'in_progress'    => 'In Progress',
        'awaiting_reply' => 'Awaiting Reply',
        'resolved'       => 'Resolved',
        'closed'         => 'Closed',
        'converted'      => 'Moved to HCK Ticket',
    );
    return isset($labels[$status]) ? $labels[$status] : ucfirst(str_replace('_', ' ', $status));
}

function hck_get_status_icon($status) {
    $icons = array(
        'open'           => 'folder-open',
        'in_progress'    => 'spinner',
        'awaiting_reply' => 'reply',
        'resolved'       => 'check-circle',
        'closed'         => 'lock',
    );
    return isset($icons[$status]) ? $icons[$status] : 'circle';
}

function hck_get_priority_label($priority) {
    return ucfirst($priority ?: 'normal');
}

function hck_get_priority_color($priority) {
    $colors = array(
        'low'    => '#94A3B8',
        'normal' => '#64748B',
        'high'   => '#F59E0B',
        'urgent' => '#EF4444',
    );
    return isset($colors[$priority]) ? $colors[$priority] : '#64748B';
}

// =============================================
// USER HELPERS
// =============================================
function hck_get_user_name($user_id) {
    return hck_get_user_display($user_id);
}

function hck_get_user_email($user_id) {
    $user = get_userdata($user_id);
    return $user ? $user->user_email : '';
}

function hck_get_avatar($user_id, $size = 40) {
    $url = get_avatar_url($user_id, array('size' => $size));
    return $url ?: 'https://www.gravatar.com/avatar/00000000000000000000000000000000?d=mp&s=' . $size;
}

function hck_get_initials($name) {
    $words = preg_split('/\s+/', trim($name));
    $initials = '';
    foreach ($words as $w) {
        if ($w) $initials .= strtoupper(substr($w, 0, 1));
        if (strlen($initials) >= 2) break;
    }
    return strtoupper(substr($initials, 0, 2));
}

/**
 * Get a display name for a user — never falls back to email.
 * Priority: first_name → display_name (if not email) → user_login → "User"
 */
function hck_get_user_display($user_id) {
    $user = get_userdata($user_id);
    if (!$user) return 'User';
    
    $first = trim((string) get_user_meta($user_id, 'first_name', true));
    if ($first !== '') return $first;
    
    $display = trim((string) $user->display_name);
    // Reject display_name if it looks like an email
    if ($display !== '' && strpos($display, '@') === false) {
        return $display;
    }
    
    $login = trim((string) $user->user_login);
    if ($login !== '') return $login;
    
    return 'User';
}

// =============================================
// TICKET NUMBER GENERATOR
// =============================================
function hck_ticket_number_config($type = 'tc') {
    $type = ($type === 'hc') ? 'hc' : 'tc';
    $prefix = trim((string) hck_get_setting('hck_ticket_prefix', 'HCK'));
    $prefix = strtoupper(preg_replace('/[^A-Z0-9-]+/i', '', $prefix));
    if ($prefix === '') $prefix = 'HCK';
    $suffix_key = $type === 'hc' ? 'hck_ticket_suffix_hc' : 'hck_ticket_suffix_tc';
    $suffix_default = $type === 'hc' ? 'HC' : 'TC';
    $suffix = strtoupper(preg_replace('/[^A-Z0-9-]+/i', '', trim((string)hck_get_setting($suffix_key, $suffix_default))));
    return array('prefix'=>$prefix,'suffix'=>$suffix,'type'=>$type);
}

function hck_format_ticket_number($year, $sequence, $type = 'tc') {
    $cfg = hck_ticket_number_config($type);
    $number = $cfg['prefix'] . '-' . (int)$year . '-' . str_pad((string)max(1,(int)$sequence), 6, '0', STR_PAD_LEFT);
    return $number . ($cfg['suffix'] !== '' ? '-' . $cfg['suffix'] : '');
}

function hck_generate_ticket_number($type = 'tc', &$sequence_out = null, &$year_out = null) {
    global $wpdb;
    $type = ($type === 'hc') ? 'hc' : 'tc';
    $year = (int) wp_date('Y');
    $table = $wpdb->prefix . 'hck_ticket_sequences_v2';
    $wpdb->query($wpdb->prepare("INSERT INTO {$table} (year,ticket_type,last_number) VALUES (%d,%s,LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_number=LAST_INSERT_ID(last_number+1)",$year,$type));
    $num = (int)$wpdb->get_var('SELECT LAST_INSERT_ID()');
    $sequence_out = max(1,$num); $year_out = $year;
    return hck_format_ticket_number($year,$num,$type);
}

/** Rebuild stored display numbers after a prefix/suffix change without changing sequence identity. */
function hck_regenerate_all_ticket_numbers() {
    global $wpdb;
    $table = $wpdb->prefix . 'hck_tickets';
    $rows = $wpdb->get_results("SELECT id,created_at,ticket_type,ticket_sequence,ticket_number,source FROM {$table} ORDER BY created_at ASC,id ASC");
    if (!$rows) return true;
    $wpdb->query('START TRANSACTION');
    foreach ($rows as $row) {
        $type = in_array((string)$row->ticket_type,array('hc','tc'),true) ? $row->ticket_type : (strpos((string)$row->source,'helpcenter')===0 ? 'hc' : 'tc');
        $year = (int)mysql2date('Y',$row->created_at ?: current_time('mysql'));
        $seq = (int)$row->ticket_sequence;
        if ($seq < 1) {
            if (preg_match('/-(\d{6,})/',(string)$row->ticket_number,$m)) $seq=(int)$m[1];
            if ($seq < 1) $seq=(int)$row->id;
        }
        $number = hck_format_ticket_number($year,$seq,$type);
        $ok = $wpdb->update($table,array('ticket_type'=>$type,'ticket_sequence'=>$seq,'ticket_number'=>$number),array('id'=>(int)$row->id));
        if ($ok === false) { $wpdb->query('ROLLBACK'); return false; }
    }
    $wpdb->query('COMMIT');
    return true;
}

// =============================================
// ACCESS + VALIDATION HELPERS
// =============================================
function hck_user_is_agent($user_id = 0) {
    $user_id=$user_id?absint($user_id):get_current_user_id();
    if (!$user_id || !get_userdata($user_id)) return false;
    // HCK handling is granted by HCK-specific permissions only. A HelpCenter
    // escalation capability must never double as HCK ticket access.
    return user_can($user_id,'manage_options')
        || user_can($user_id,'manage_woocommerce')
        || user_can($user_id,'hck_reply_tickets');
}

function hck_is_agent() {
    return hck_user_is_agent(get_current_user_id());
}

/**
 * Distinguish supervisors from HelpCenter agents.
 * The hc_support_agent role intentionally has hc_manage_ai_escalations for
 * live-chat conversion, so that capability alone must not grant supervisor UI.
 */
function hck_is_supervisor_user($user_id = 0) {
    $user_id = $user_id ? absint($user_id) : get_current_user_id();
    if (!$user_id) return false;

    if (user_can($user_id, 'manage_options') || user_can($user_id, 'manage_woocommerce')) {
        return true;
    }

    $user = get_userdata($user_id);
    if ($user && in_array('hc_support_manager', (array) $user->roles, true)) return true;

    // Do not infer HCK supervisor visibility from HelpCenter-only capabilities.
    // HCK managers retain their explicit support-manager role or HCK-specific
    // administrator/manager permissions above.
    return false;
}

/**
 * Whether an authenticated account has staff-side, read-only-capable ticket
 * visibility. This includes agents, supervisors and explicit browse-only staff;
 * it does not grant reply, assignment or mutation permission.
 */
function hck_user_can_view_staff_tickets($user_id = 0) {
    $user_id=$user_id?absint($user_id):absint(get_current_user_id());
    if (!$user_id || !get_userdata($user_id)) return false;
    return hck_user_is_agent($user_id)
        || hck_is_supervisor_user($user_id)
        || user_can($user_id,'hck_view_tickets');
}

/**
 * Ticket-specific staff visibility. Unlike the general access helper, this
 * deliberately does not treat customer ownership as permission to use the
 * internal staff transcript or staff-only attachment path.
 */
function hck_user_can_view_staff_ticket($ticket, $user_id = 0) {
    if (!$ticket) return false;
    $user_id=$user_id?absint($user_id):absint(get_current_user_id());
    if (!$user_id || !get_userdata($user_id) || !hck_user_can_view_staff_tickets($user_id)) return false;
    if (hck_is_supervisor_user($user_id)) return true;
    if (user_can($user_id,'hck_view_tickets')) return true;
    return hck_user_is_agent($user_id) && hck_get_ticket_agent_id($ticket)===$user_id;
}

function hck_user_can_access_ticket($ticket, $user_id = 0) {
    if (!$ticket) return false;
    $user_id=$user_id?absint($user_id):absint(get_current_user_id());
    if (!$user_id) return false;

    // Customer ownership is independent of support staffing and must survive
    // a role change if the same WordPress account owns the ticket.
    if (hck_get_ticket_user_id($ticket)===$user_id) return true;

    if (hck_is_supervisor_user($user_id)) return true;

    // Read-only custom staff retain their explicit browse-all permission.
    if (user_can($user_id,'hck_view_tickets')) return true;

    // A stale agent_id/assigned_to value is historical attribution, not a
    // permanent access grant. The user must still hold a current HCK/Support capability.
    return hck_user_is_agent($user_id) && hck_get_ticket_agent_id($ticket)===$user_id;
}

function hck_valid_priorities() {
    return array('low', 'normal', 'high', 'urgent');
}

/**
 * Ticket categories configured in Settings, as slug => label.
 */
function hck_get_ticket_categories() {
    $raw = hck_get_setting('hck_ticket_categories', '');
    if (trim((string) $raw) === '') {
        $raw = 'Pre-Sale Question, Order Related, Technical Issue, Return / Refund, Other, HelpCenter';
    }
    $out = array();
    foreach (explode(',', $raw) as $label) {
        $label = trim($label);
        if ($label === '') continue;
        $slug = sanitize_title($label);
        if ($slug !== '') $out[$slug] = $label;
    }
    if (!isset($out['helpcenter'])) $out['helpcenter'] = 'HelpCenter';
    return $out;
}

function hck_user_can_handle_ticket($ticket, $user_id = 0) {
    if (!$ticket) return false;
    $user_id=$user_id?absint($user_id):absint(get_current_user_id());
    if (!$user_id || in_array((string)($ticket->status??''),array('resolved','closed'),true)) return false;

    // Team-wide supervisor visibility is intentionally read-only. Only
    // WordPress administrators/WooCommerce managers receive the normal global
    // handling override; other staff must retain current HCK access and own the ticket.
    if (user_can($user_id,'manage_options') || user_can($user_id,'manage_woocommerce')) return true;

    if (!hck_user_is_agent($user_id)) return false;
    return hck_get_ticket_agent_id($ticket)===$user_id;
}

/**
 * Keep only WooCommerce order IDs that really belong to $user_id.
 */
function hck_filter_user_orders($ids, $user_id) {
    $out = array();
    if (!is_array($ids) || !function_exists('wc_get_order')) return $out;
    foreach ($ids as $oid) {
        $oid = (int) $oid;
        if ($oid <= 0) continue;
        $order = wc_get_order($oid);
        if ($order && (int) $order->get_user_id() === (int) $user_id) $out[] = $oid;
    }
    return array_values(array_unique($out));
}

// =============================================
// FILE UPLOAD HANDLER
// =============================================
function hck_blocked_extensions() {
    return array(
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
        'cgi', 'pl', 'py', 'sh', 'bash', 'exe', 'dll', 'bat', 'cmd', 'com', 'msi',
        'js', 'mjs', 'html', 'htm', 'xhtml', 'svg', 'swf', 'jar', 'vbs', 'htaccess', 'ini',
    );
}

/**
 * Shared customer/agent upload configuration.
 *
 * Keep the browser picker and server validator in sync while retaining the
 * server as the security boundary for file size and extension validation.
 */
function hck_get_upload_config() {
    $max_mb = max(1, intval(hck_get_setting('hck_max_attachment_size', '10')));
    $allowed = array_filter(array_map('trim', explode(',', strtolower(hck_get_setting('hck_allowed_file_types', 'jpg,jpeg,png,webp,pdf,zip,doc,docx')))));
    $allowed = array_values(array_diff($allowed, hck_blocked_extensions()));

    return array(
        'max_mb' => $max_mb,
        'max_bytes' => $max_mb * 1024 * 1024,
        'allowed_extensions' => $allowed,
    );
}

function hck_upload_dir() {
    $upload = wp_upload_dir();
    if (!empty($upload['error'])) {
        return new WP_Error('hck_upload_directory', 'Private attachment storage is unavailable: ' . sanitize_text_field($upload['error']));
    }

    $dir = trailingslashit($upload['basedir']) . 'hck-tickets/';
    if (!is_dir($dir) && !wp_mkdir_p($dir)) {
        return new WP_Error('hck_upload_directory', 'Private attachment storage directory could not be created.');
    }

    // Downloads go through the permission-checked /ticket/file/ID/ route.
    // Repair existing files too: an old or edited .htaccess must not silently
    // weaken protection for every attachment already stored in this folder.
    $protection_files = array(
        '.htaccess' => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
        'index.php' => "<?php // silence\n",
    );
    foreach ($protection_files as $filename => $contents) {
        $path = $dir . $filename;
        $current = (is_file($path) && !is_link($path)) ? @file_get_contents($path) : false;
        if ($current !== $contents) {
            // Do not follow a replaced symlink when repairing the guard file.
            if (is_link($path) && !@unlink($path)) {
                return new WP_Error('hck_upload_protection', 'Private attachment protection file could not be replaced.');
            }
            $written = @file_put_contents($path, $contents, LOCK_EX);
            if ($written === false || @file_get_contents($path) !== $contents || is_link($path)) {
                return new WP_Error('hck_upload_protection', 'Private attachment protection could not be verified. Local file uploads are disabled until the folder can be protected.');
            }
        }
    }

    return $dir;
}

/**
 * Per-viewer HCK upload quota. This is applied in the common file handler,
 * so both pre-uploaded files and direct message attachments share one limit.
 */
function hck_upload_rate_check($ticket_id = 0) {
    $user_id = (int) get_current_user_id();
    if ($user_id > 0) {
        $identity = 'user:' . $user_id;
    } else {
        $ticket_id = absint($ticket_id);
        if (!$ticket_id || !function_exists('hck_guest_session_ticket_id') || (int)hck_guest_session_ticket_id($ticket_id) !== $ticket_id) {
            return new WP_Error('hck_upload_access', 'Please verify your ticket access before uploading.');
        }
        $cookie_name = 'hck_guest_ticket_' . $ticket_id;
        $token = !empty($_COOKIE[$cookie_name])
            ? sanitize_text_field(wp_unslash($_COOKIE[$cookie_name]))
            : (!empty($_COOKIE['hck_guest_ticket']) ? sanitize_text_field(wp_unslash($_COOKIE['hck_guest_ticket'])) : '');
        if (!preg_match('/^[A-Fa-f0-9]{64}$/', $token)) {
            return new WP_Error('hck_upload_access', 'Please verify your ticket access before uploading.');
        }
        $identity = 'guest:' . hash('sha256', $token);
    }

    $rate_key = 'hck_upload_viewer_rate_' . substr(
        hash_hmac('sha256', $identity, wp_salt('auth')),
        0,
        40
    );
    $count = (int) get_transient($rate_key);
    if ($count >= 20) {
        return new WP_Error(
            'hck_upload_rate_limited',
            'You have uploaded several files recently. Please wait a few minutes before uploading more.',
            array('status' => 429)
        );
    }
    set_transient($rate_key, $count + 1, 10 * MINUTE_IN_SECONDS);
    return true;
}

function hck_handle_upload($file) {
    $upload_config = hck_get_upload_config();
    $max_mb = $upload_config['max_mb'];
    $max_size = $upload_config['max_bytes'];
    $allowed = $upload_config['allowed_extensions'];

    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) return array('error' => 'Upload failed');
    if (!is_uploaded_file($file['tmp_name'])) return array('error' => 'Upload failed');
    if ($file['size'] <= 0) return array('error' => 'The file is empty');
    if ($file['size'] > $max_size) return array('error' => 'File exceeds ' . $max_mb . 'MB');

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, $allowed, true)) {
        return array('error' => 'File type .' . $ext . ' not allowed');
    }
    // Validate the actual file content/MIME instead of trusting the browser's
    // supplied Content-Type. This is especially important for guest-uploaded files.
    $checked = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
    if (empty($checked['type']) || (empty($checked['ext']) || strtolower($checked['ext']) !== $ext)) {
        return array('error' => 'The file content does not match its file extension.');
    }

    // Images must really be images
    if (in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
        $info = @getimagesize($file['tmp_name']);
        if (!$info) return array('error' => 'The image file is not valid');
    }

    $quota = hck_upload_rate_check(absint($_POST['ticket_id'] ?? 0));
    if (is_wp_error($quota)) {
        $quota_data = $quota->get_error_data();
        return array(
            'error' => $quota->get_error_message(),
            'status' => is_array($quota_data) && !empty($quota_data['status']) ? absint($quota_data['status']) : 429,
        );
    }

    $upload   = wp_upload_dir();
    $safe     = sanitize_file_name($file['name']);
    $new_name = wp_generate_password(24, false) . '_' . $safe;

    // R2 is independent of local uploads-directory permissions. Only prepare
    // the protected local folder when the configured R2 writer declines/falls
    // back to local storage.
    $r2_path = function_exists('hck_r2_store_upload') ? hck_r2_store_upload($file['tmp_name'], 'hck-tickets/' . $new_name, $checked['type']) : false;
    if (is_wp_error($r2_path)) return array('error' => $r2_path->get_error_message());
    if ($r2_path === false) {
        $dir = hck_upload_dir();
        if (is_wp_error($dir)) return array('error' => $dir->get_error_message());
        $target = $dir . $new_name;
        if (!move_uploaded_file($file['tmp_name'], $target)) return array('error' => 'Could not save file');
    }

    return array(
        'filename'      => sanitize_text_field($file['name']),
        'file_path'     => $r2_path ? $r2_path : trailingslashit($upload['baseurl']) . 'hck-tickets/' . $new_name,
        'file_size'     => (int) $file['size'],
        'file_type'     => $ext,
        'original_name' => sanitize_text_field($file['name']),
    );
}

/** Link customers/agents use to download an attachment (access-checked). */
function hck_attachment_url($att) {
    return hck_customer_url('file/' . (int) $att->id . '/');
}

function hck_attachment_mime_type($att) {
    $filename = sanitize_file_name((string)($att->filename ?? ''));
    $detected = $filename !== '' ? wp_check_filetype($filename) : array();
    if (!empty($detected['type'])) return strtolower((string)$detected['type']);
    $stored = strtolower(trim((string)($att->file_type ?? '')));
    if (strpos($stored, '/') !== false) return $stored;
    $extension = $stored !== '' ? $stored : strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $known = array(
        'jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp',
        'pdf'=>'application/pdf','mp4'=>'video/mp4','m4v'=>'video/mp4','webm'=>'video/webm','ogv'=>'video/ogg'
    );
    return $known[$extension] ?? 'application/octet-stream';
}

/**
 * Render one HCK attachment with a safe inline preview (where supported) and
 * an explicit access-checked download link. The URL always resolves through
 * hck_attachment_url(), which revalidates ticket ownership/assignment.
 */
function hck_render_attachment_preview_markup($att) {
    if (!$att || empty($att->id) || !function_exists('hck_attachment_url')) return '';
    $raw_url = hck_attachment_url($att);
    if (!$raw_url) return '';
    $url = esc_url($raw_url);
    $name = sanitize_text_field((string)($att->filename ?? 'Attachment'));
    if ($name === '') $name = 'Attachment';
    $safe_name = esc_html($name);
    $mime = hck_attachment_mime_type($att);
    $safe_mime = esc_attr($mime);
    $preview = '';
    if (strpos($mime, 'image/') === 0) {
        $preview = '<a class="hck-attachment-image-preview" href="'.$url.'" target="_blank" rel="noopener" aria-label="Open '.esc_attr($name).'"><img src="'.$url.'" alt="'.esc_attr($name).'" loading="lazy" decoding="async" referrerpolicy="same-origin"></a>';
    } elseif (strpos($mime, 'video/') === 0) {
        $preview = '<video class="hck-attachment-video-preview" src="'.$url.'" controls preload="metadata" playsinline aria-label="'.esc_attr($name).'"></video>';
    } elseif ($mime === 'application/pdf') {
        $preview = '<iframe class="hck-attachment-pdf-preview" src="'.$url.'" title="'.esc_attr($name).'" loading="lazy" sandbox></iframe>';
    }
    $size = absint($att->file_size ?? 0);
    $size_label = $size > 0 ? size_format($size) : '';
    $download = '<div class="hck-attachment-preview-meta"><span class="hck-attachment-preview-name">'.$safe_name.($size_label !== '' ? ' · '.esc_html($size_label) : '').'</span><a class="hck-file-download" href="'.$url.'" download="'.esc_attr($name).'" aria-label="Download '.esc_attr($name).'"><i class="fas fa-download" aria-hidden="true"></i><span>Download</span></a></div>';
    if ($preview === '') {
        return '<div class="hck-attachment-preview-card is-file" data-attachment-mime="'.$safe_mime.'"><div class="hck-attachment-preview-file-icon"><i class="fas fa-paperclip" aria-hidden="true"></i></div>'.$download.'</div>';
    }
    return '<div class="hck-attachment-preview-card" data-attachment-mime="'.$safe_mime.'">'.$preview.$download.'</div>';
}

/** Render all attachments linked to one HCK message in stored order. */
function hck_render_message_attachments_markup($attachments) {
    $html = '';
    foreach ((array)$attachments as $att) {
        $html .= hck_render_attachment_preview_markup($att);
    }
    return $html !== '' ? '<div class="hck-admin-msg-files hck-attachment-preview-grid">'.$html.'</div>' : '';
}

/** Absolute path of a stored attachment, or '' if it is not inside the ticket upload folder. */
function hck_attachment_path($att) {
    if (strpos((string)$att->file_path, 'r2://') === 0) return (string)$att->file_path;
    $base = basename((string) wp_parse_url($att->file_path, PHP_URL_PATH));
    if ($base === '' || $base === '.' || $base === '..') return '';
    $upload = wp_upload_dir();
    $dir  = trailingslashit($upload['basedir']) . 'hck-tickets/';
    $path = $dir . $base;
    $real = realpath($path);
    $real_dir = realpath($dir);
    // Require a directory boundary, not just a textual prefix. Otherwise a
    // symlink resolving into a sibling such as hck-tickets-backup could pass.
    $real_dir_prefix = $real_dir ? rtrim($real_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR : '';
    if (!$real || $real_dir_prefix === '' || strpos($real, $real_dir_prefix) !== 0) return '';
    return $real;
}

/**
 * Resolve the local copy retained by the R2 migration.
 *
 * Only the exact key shape used by HCK uploads/migration is eligible; never
 * treat an arbitrary R2 key as a local filesystem path. The candidate must
 * be a regular readable file inside the canonical private ticket directory.
 */
function hck_attachment_local_mirror_path($r2_key, $expected_size = 0) {
    $key = function_exists('hck_r2_normalize_object_key')
        ? hck_r2_normalize_object_key($r2_key)
        : (string) $r2_key;
    if (is_wp_error($key) || strpos((string)$key, 'hck-tickets/') !== 0) return '';

    $filename = substr((string)$key, strlen('hck-tickets/'));
    if ($filename === '' || basename($filename) !== $filename || sanitize_file_name($filename) !== $filename) return '';

    $upload = wp_upload_dir();
    if (!empty($upload['error']) || empty($upload['basedir'])) return '';
    $dir = trailingslashit($upload['basedir']) . 'hck-tickets';
    $real_dir = realpath($dir);
    $candidate = trailingslashit($dir) . $filename;
    if (!$real_dir || is_link($candidate)) return '';

    $real = realpath($candidate);
    if (!$real || !is_file($real) || !is_readable($real)) return '';
    $prefix = trailingslashit(wp_normalize_path($real_dir));
    if (strpos(wp_normalize_path($real), $prefix) !== 0) return '';
    $actual_size = @filesize($real);
    if ($actual_size === false || (int)$actual_size <= 0) return '';
    if ((int)$expected_size > 0 && (int)$actual_size !== (int)$expected_size) return '';
    return $real;
}

// =============================================
// LOGGING
// =============================================
function hck_add_log($ticket_id, $user_id, $action, $details = '') {
    global $wpdb;
    $inserted = $wpdb->insert($wpdb->prefix . 'hck_ticket_logs', array(
        'ticket_id'  => $ticket_id,
        'user_id'    => $user_id,
        'action'     => $action,
        'details'    => $details,
        'created_at' => current_time('mysql'),
    ));
    if ($inserted && function_exists('hck_cf_live_enqueue_record')) {
        hck_cf_live_enqueue_record('hck_log', (int) $wpdb->insert_id);
    }
}

// =============================================
// STATISTICS
// =============================================
/**
 * Prepared customer-owner filter for HCK ticket queries.
 *
 * user_id is authoritative when populated. Legacy rows with user_id=0/NULL
 * may still use customer_id; a conflicting customer_id must never become a
 * second owner when user_id already identifies another account.
 */
function hck_get_ticket_customer_owner_where_sql($user_id) {
    global $wpdb;
    $user_id = absint($user_id);
    if (!$user_id) return '1=0';

    $tickets_table = $wpdb->prefix . 'hck_tickets';
    $has_user_id = hck_column_exists($tickets_table, 'user_id');
    $has_customer_id = hck_column_exists($tickets_table, 'customer_id');

    if ($has_user_id && $has_customer_id) {
        return $wpdb->prepare(
            '(user_id=%d OR ((user_id IS NULL OR user_id=0) AND customer_id=%d))',
            $user_id,
            $user_id
        );
    }
    if ($has_user_id) return $wpdb->prepare('user_id=%d', $user_id);
    if ($has_customer_id) return $wpdb->prepare('customer_id=%d', $user_id);

    // Unknown schema: never widen customer visibility.
    return '1=0';
}

/**
 * Prepared identity filter for staff-only customer history aggregation.
 *
 * A linked WordPress user ID is authoritative. The legacy customer_id column
 * is consulted only when user_id is empty. Email may group only records with
 * no account ID at all; it must never override a different linked account.
 *
 * Do not use this helper for customer-facing access: guest tickets still need
 * the existing OTP claim flow before an account can open them.
 */
function hck_get_ticket_customer_history_where_sql($user_id, $email = '') {
    global $wpdb;
    $user_id = absint($user_id);
    $email = sanitize_email((string)$email);
    $tickets_table = $wpdb->prefix . 'hck_tickets';
    $has_user_id = hck_column_exists($tickets_table, 'user_id');
    $has_customer_id = hck_column_exists($tickets_table, 'customer_id');

    if ($user_id) {
        $owner_where = hck_get_ticket_customer_owner_where_sql($user_id);
        if (!is_email($email)) return $owner_where;

        if ($has_user_id && $has_customer_id) {
            return $wpdb->prepare(
                "({$owner_where} OR ((COALESCE(user_id,0)=0 AND COALESCE(customer_id,0)=0) AND LOWER(customer_email)=LOWER(%s)))",
                $email
            );
        }
        if ($has_user_id) {
            return $wpdb->prepare(
                "({$owner_where} OR ((COALESCE(user_id,0)=0) AND LOWER(customer_email)=LOWER(%s)))",
                $email
            );
        }
        if ($has_customer_id) {
            return $wpdb->prepare(
                "({$owner_where} OR ((COALESCE(customer_id,0)=0) AND LOWER(customer_email)=LOWER(%s)))",
                $email
            );
        }
        return '1=0';
    }

    if (!is_email($email)) return '1=0';
    if ($has_user_id && $has_customer_id) {
        return $wpdb->prepare(
            '((COALESCE(user_id,0)=0 AND COALESCE(customer_id,0)=0) AND LOWER(customer_email)=LOWER(%s))',
            $email
        );
    }
    if ($has_user_id) {
        return $wpdb->prepare(
            '((COALESCE(user_id,0)=0) AND LOWER(customer_email)=LOWER(%s))',
            $email
        );
    }
    if ($has_customer_id) {
        return $wpdb->prepare(
            '((COALESCE(customer_id,0)=0) AND LOWER(customer_email)=LOWER(%s))',
            $email
        );
    }
    return '1=0';
}

function hck_get_user_stats($user_id) {
    global $wpdb;
    $t = $wpdb->prefix . 'hck_tickets';
    $owner_where = hck_get_ticket_customer_owner_where_sql($user_id);

    $rows = $wpdb->get_results(
        "SELECT status, COUNT(*) as cnt FROM $t WHERE $owner_where GROUP BY status"
    );
    
    $stats = array('total' => 0, 'open' => 0, 'in_progress' => 0, 'awaiting_reply' => 0, 'resolved' => 0, 'closed' => 0);
    foreach ($rows as $r) {
        $stats['total'] += $r->cnt;
        if (isset($stats[$r->status])) $stats[$r->status] = $r->cnt;
    }
    return $stats;
}

function hck_get_admin_stats() {
    global $wpdb;
    $t = $wpdb->prefix . 'hck_tickets';
    return array(
        'total'         => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t"),
        'open'          => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status = 'open'"),
        'in_progress'   => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status IN ('in_progress','awaiting_reply')"),
        'resolved'      => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status = 'resolved'"),
        'closed'        => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE status = 'closed'"),
        'unassigned'    => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE " . (hck_column_exists($t, 'agent_id') ? 'agent_id' : 'assigned_to') . " IS NULL AND status NOT IN ('closed','resolved')"),
        'urgent'        => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE priority = 'urgent' AND status NOT IN ('closed','resolved')"),
    );
}

// =============================================
// COLUMN EXISTENCE CHECK (for schema compatibility)
// =============================================
function hck_column_exists($table, $column) {
    global $wpdb;
    static $cache = array();
    $key = $table . '.' . $column;
    if (isset($cache[$key])) return $cache[$key];
    
    $found = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
         WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s",
        DB_NAME, $table, $column
    ));
    $cache[$key] = ($found > 0);
    return $cache[$key];
}

// =============================================
// TIME HELPERS
// =============================================
function hck_time_ago($datetime) {
    return human_time_diff(strtotime($datetime), current_time('timestamp')) . ' ago';
}

function hck_format_date($datetime, $format = 'M d, Y h:i A') {
    return date($format, strtotime($datetime));
}

// =============================================
// URL HELPERS
// =============================================
function hck_customer_url($path = '') {
    return home_url('/ticket/' . ltrim($path, '/'));
}

function hck_admin_url($path = '') {
    return home_url('/ticket/admin/' . ltrim($path, '/'));
}

// =============================================
// AVOID THEME POLLUTION
// =============================================
function hck_is_ticket_page() {
    return (bool) get_query_var('hck_page');
}


// =============================================
// COLOR HELPER
// =============================================
function hck_adjust_brightness($hex, $steps) {
    $hex = ltrim($hex, '#');
    if (strlen($hex) == 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    $r = max(0, min(255, hexdec(substr($hex, 0, 2)) + $steps));
    $g = max(0, min(255, hexdec(substr($hex, 2, 2)) + $steps));
    $b = max(0, min(255, hexdec(substr($hex, 4, 2)) + $steps));
    return sprintf('#%02x%02x%02x', $r, $g, $b);
}
