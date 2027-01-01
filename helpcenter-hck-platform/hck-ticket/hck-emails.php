<?php
/**
 * HCK Ticket System - Email Notifications
 * Editable subjects + bodies via admin settings.
 */

if (!defined('ABSPATH')) exit;

/**
 * Check if emails are enabled
 */
function hck_emails_enabled() {
    return hck_get_setting('hck_email_notifications', '1') === '1';
}

/**
 * Send an email
 */
function hck_send_mail($to, $subject, $body) {
    $site_name  = hck_get_setting('hck_site_title', get_bloginfo('name'));
    $from_email = hck_get_setting('hck_support_email', get_option('admin_email'));

    $headers = array(
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . $site_name . ' <' . $from_email . '>',
    );

    error_log('[HCK EMAIL] Sending to: ' . $to . ' | Subject: ' . $subject);
    $result = wp_mail($to, $subject, $body, $headers);
    error_log('[HCK EMAIL] Result: ' . ($result ? 'SENT' : 'FAILED'));
    return $result;
}

/**
 * Durable HCK lifecycle email outbox. The worker is at-least-once: wp_mail()
 * acceptance is not proof of final inbox delivery and an ambiguous transport
 * response can result in a duplicate after a lease expires.
 */
if (!defined('HCK_EMAIL_OUTBOX_SCHEMA_VERSION')) define('HCK_EMAIL_OUTBOX_SCHEMA_VERSION', '1');

function hck_email_outbox_table() {
    global $wpdb;
    return $wpdb->prefix . 'hck_email_outbox';
}

function hck_email_outbox_cron_schedules($schedules) {
    $schedules['hck_email_outbox_minute'] = array('interval'=>60,'display'=>'Every minute (HCK email recovery)');
    return $schedules;
}
add_filter('cron_schedules', 'hck_email_outbox_cron_schedules');

function hck_email_outbox_schedule() {
    if (!wp_next_scheduled('hck_email_outbox_flush')) {
        wp_schedule_event(time()+60, 'hck_email_outbox_minute', 'hck_email_outbox_flush');
    }
}

function hck_email_outbox_install() {
    global $wpdb;
    $table = hck_email_outbox_table();
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
    if ($found !== $table || get_option('hck_email_outbox_schema_version') !== HCK_EMAIL_OUTBOX_SCHEMA_VERSION) {
        if (!function_exists('dbDelta')) require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            notification_key char(64) NOT NULL,
            notification_type varchar(64) NOT NULL DEFAULT '',
            recipient varchar(320) NOT NULL,
            subject text NOT NULL,
            body longtext NOT NULL,
            headers longtext NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'pending',
            attempts smallint(5) unsigned NOT NULL DEFAULT 0,
            next_attempt_at datetime NOT NULL,
            locked_until datetime NULL,
            claim_token varchar(64) NULL,
            last_attempt_at datetime NULL,
            last_error_code varchar(100) NOT NULL DEFAULT '',
            last_error text NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            sent_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY notification_key (notification_key),
            KEY due_work (status,next_attempt_at,id),
            KEY lease_lookup (status,locked_until,id),
            KEY terminal_cleanup (status,updated_at)
        ) ENGINE=InnoDB {$charset};";
        dbDelta($sql);
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        $status = $found === $table ? $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$table)) : null;
        if ($status && strtolower((string)($status->Engine ?? '')) === 'innodb') {
            update_option('hck_email_outbox_schema_version',HCK_EMAIL_OUTBOX_SCHEMA_VERSION,false);
        } else {
            error_log('[HCK Email Outbox] Table install failed or storage is not InnoDB: '.$table.'. '.$wpdb->last_error);
        }
    }
    hck_email_outbox_schedule();
}
add_action('init','hck_email_outbox_install',8);

function hck_email_outbox_has_key($notification_key) {
    global $wpdb;
    if (!hck_email_outbox_table_ready()) return false;
    $key_hash = hash('sha256',(string)$notification_key);
    return (bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM ".hck_email_outbox_table()." WHERE notification_key=%s LIMIT 1",$key_hash));
}

function hck_email_outbox_table_ready() {
    global $wpdb;
    $table = hck_email_outbox_table();
    $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
    return $found === $table && get_option('hck_email_outbox_schema_version') === HCK_EMAIL_OUTBOX_SCHEMA_VERSION;
}

/**
 * Add the durable notification tables to the caller's lifecycle transaction.
 * A false result means the operation must fail before it mutates ticket state.
 */
function hck_notification_transaction_tables($tables=array(),$require_guest_access=false) {
    global $wpdb;
    $tables=array_values(array_unique(array_filter(array_map('strval',(array)$tables))));
    $required=array();
    if (function_exists('hck_emails_enabled') && hck_emails_enabled()) {
        if (!function_exists('hck_email_outbox_table_ready') || !hck_email_outbox_table_ready()) {
            error_log('[HCK Email Outbox] Lifecycle transaction blocked because the email outbox schema is unavailable.');
            return false;
        }
        $required[]=hck_email_outbox_table();
    }
    if (class_exists('HC_Web_Push') && method_exists('HC_Web_Push','outbox_table')) {
        $required[]=HC_Web_Push::outbox_table();
    }
    if ($require_guest_access) {
        $guest_table=$wpdb->prefix.'hck_guest_access_tokens';
        $guest_found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($guest_table)));
        if ($guest_found !== $guest_table) {
            error_log('[HCK Notification Outbox] Guest lifecycle notification blocked because the guest access token table is missing.');
            return false;
        }
        $required[]=$guest_table;
    }
    foreach (array_unique($required) as $table) {
        $status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s',$table));
        if (!$status || strtolower((string)($status->Engine ?? ''))!=='innodb') {
            error_log('[HCK Notification Outbox] Lifecycle transaction blocked because '.$table.' is missing or not InnoDB.');
            return false;
        }
    }
    return array_values(array_unique(array_merge($tables,$required)));
}

function hck_email_outbox_headers() {
    $site_name = hck_get_setting('hck_site_title',get_bloginfo('name'));
    $from_email = hck_get_setting('hck_support_email',get_option('admin_email'));
    if (!is_email($from_email)) $from_email = get_option('admin_email');
    return array(
        'Content-Type: text/html; charset=UTF-8',
        'From: '.sanitize_text_field($site_name).' <'.sanitize_email($from_email).'>',
    );
}

/** Persist rendered intent; an existing key is treated as already enqueued. */
/** Schedule email delivery after the surrounding lifecycle transaction commits. */
function hck_email_outbox_dispatch_after_commit() {
    $scheduled = wp_schedule_single_event(time(),'hck_email_outbox_flush_now');
    if ($scheduled === false || is_wp_error($scheduled)) {
        error_log('[HCK Email Outbox] Post-commit dispatch scheduling failed; the recurring recovery worker remains enabled.');
    } elseif (!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('spawn_cron')) {
        spawn_cron(time());
    }
}

function hck_email_outbox_enqueue($to,$subject,$body,$notification_key,$notification_type,$defer_dispatch=false) {
    global $wpdb;
    $to = sanitize_email($to);
    $subject = sanitize_text_field($subject);
    $body = (string)$body;
    if (!is_email($to) || $subject === '' || trim($body) === '' || (string)$notification_key === '') return false;
    if (!hck_email_outbox_table_ready()) {
        error_log('[HCK Email Outbox] Refusing to run schema DDL inside a notification write; outbox is not ready.');
        return false;
    }
    $table = hck_email_outbox_table();
    $now = current_time('mysql');
    $key_hash = hash('sha256',(string)$notification_key);
    $saved = $wpdb->insert($table,array(
        'notification_key'=>$key_hash,
        'notification_type'=>substr(sanitize_key($notification_type ?: 'lifecycle'),0,64),
        'recipient'=>$to,
        'subject'=>$subject,
        'body'=>$body,
        'headers'=>wp_json_encode(hck_email_outbox_headers()),
        'status'=>'pending',
        'attempts'=>0,
        'next_attempt_at'=>$now,
        'created_at'=>$now,
        'updated_at'=>$now,
    ));
    if ($saved !== 1) {
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE notification_key=%s LIMIT 1",$key_hash));
        if ($existing) return true;
        error_log('[HCK Email Outbox] Could not persist '.$notification_type.' notification: '.$wpdb->last_error);
        return false;
    }
    if ($defer_dispatch) {
        static $shutdown_registered = false;
        if (!$shutdown_registered) {
            $shutdown_registered = true;
            register_shutdown_function('hck_email_outbox_dispatch_after_commit');
        }
    } else {
        $scheduled = wp_schedule_single_event(time(),'hck_email_outbox_flush_now');
        if ($scheduled === false || is_wp_error($scheduled)) {
            error_log('[HCK Email Outbox] Immediate scheduling failed for row '.(int)$wpdb->insert_id.'; recurring recovery remains enabled.');
        } elseif (!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && function_exists('spawn_cron')) {
            spawn_cron(time());
        }
    }
    return true;
}

function hck_queue_template_mail($to,$key,$tags=array(),$fallback_subject='',$notification_key='',$notification_type='',$defer_dispatch=false) {
    $essential = in_array((string)$key,array('email_account_password_reset','email_guest_account_password','email_customer_login_otp'),true);
    if ((!hck_emails_enabled() && !$essential) || !is_email($to)) return false;
    $subject_template = hck_get_email_subject($key);
    if ($subject_template === '') $subject_template = $fallback_subject;
    $subject = hck_replace_email_tags($subject_template,$tags);
    $body = hck_replace_email_tags(hck_get_email_template($key),$tags);
    if ($body === '' || $notification_key === '') return false;
    return hck_email_outbox_enqueue($to,$subject,$body,$notification_key,$notification_type ?: $key,$defer_dispatch);
}

add_action('hck_email_outbox_flush_now','hck_email_outbox_flush',10,0);
add_action('hck_email_outbox_flush','hck_email_outbox_flush',10,0);

/** Lease and process a bounded batch; an expired lease is recoverable. */
function hck_email_outbox_flush($limit=20) {
    global $wpdb;
    if (!hck_email_outbox_table_ready()) return array('processed'=>0,'sent'=>0,'failed'=>0);
    // Pending lifecycle mail respects the current global preference. Re-enabling
    // mail resumes the same durable rows through the minute recovery schedule.
    if (!hck_emails_enabled()) return array('processed'=>0,'sent'=>0,'failed'=>0,'paused'=>true);
    $table = hck_email_outbox_table();
    $limit = max(1,min(50,absint($limit)));
    $now = current_time('mysql');
    // A worker that repeatedly dies after claiming must not strand a row
    // forever in "sending" once its bounded attempt budget is consumed.
    $exhausted = $wpdb->query($wpdb->prepare(
        "UPDATE {$table} SET status='failed',locked_until=NULL,claim_token=NULL,
         last_error_code='worker_retry_limit',last_error='Worker lease expired after the maximum number of attempts.',updated_at=%s
         WHERE status='sending' AND attempts>=12 AND (locked_until IS NULL OR locked_until<=%s)",
        $now,$now
    ));
    if ($exhausted === false) error_log('[HCK Email Outbox] Could not finalize expired rows at the retry limit: '.$wpdb->last_error);
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT id FROM {$table} WHERE next_attempt_at<=%s
         AND (status='pending' OR (status='sending' AND (locked_until IS NULL OR locked_until<=%s)))
         ORDER BY id ASC LIMIT %d",$now,$now,$limit
    ));
    if (!empty($wpdb->last_error)) {
        error_log('[HCK Email Outbox] Due-row read failed: '.$wpdb->last_error);
        return array('processed'=>0,'sent'=>0,'failed'=>0);
    }
    $stats = array('processed'=>0,'sent'=>0,'failed'=>0,'claim_lost'=>0);
    foreach ((array)$ids as $raw_id) {
        $id = absint($raw_id);
        if (!$id) continue;
        $token = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : md5(uniqid((string)$id,true));
        $lease = wp_date('Y-m-d H:i:s',time()+300);
        $claim = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status='sending',attempts=attempts+1,locked_until=%s,claim_token=%s,last_attempt_at=%s,updated_at=%s
             WHERE id=%d AND next_attempt_at<=%s
             AND (status='pending' OR (status='sending' AND (locked_until IS NULL OR locked_until<=%s)))",
            $lease,$token,$now,$now,$id,$now,$now
        ));
        if ($claim === false) { error_log('[HCK Email Outbox] Row claim failed '.$id.': '.$wpdb->last_error); continue; }
        if ($claim !== 1) { $stats['claim_lost']++; continue; }
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d AND status='sending' AND claim_token=%s",$id,$token));
        if (!$row) { error_log('[HCK Email Outbox] Claimed row could not be read: '.$id); continue; }
        $stats['processed']++;
        $headers = json_decode((string)$row->headers,true);
        if (!is_array($headers) || !$headers) $headers = hck_email_outbox_headers();
        $error_code = '';
        $error_text = '';
        $capture = function($error) use (&$error_code,&$error_text) {
            if (is_wp_error($error)) {
                $codes = $error->get_error_codes();
                $error_code = sanitize_key((string)($codes[0] ?? 'wp_mail_failed')) ?: 'wp_mail_failed';
                $error_text = sanitize_text_field(substr((string)$error->get_error_message(),0,400));
            }
        };
        add_action('wp_mail_failed',$capture,10,1);
        try {
            $sent = wp_mail((string)$row->recipient,(string)$row->subject,(string)$row->body,$headers);
        } catch (Throwable $error) {
            $sent = false;
            $error_code = 'exception';
            $error_text = sanitize_text_field(substr((string)$error->getMessage(),0,400));
        } finally {
            remove_action('wp_mail_failed',$capture,10);
        }
        $attempts = (int)$row->attempts;
        if ($sent) {
            $updated = $wpdb->update($table,array(
                'status'=>'sent','sent_at'=>current_time('mysql'),'locked_until'=>null,'claim_token'=>null,
                'last_error_code'=>'','last_error'=>null,'updated_at'=>current_time('mysql'),
            ),array('id'=>$id,'status'=>'sending','claim_token'=>$token));
            if ($updated === 1) $stats['sent']++;
            elseif ($updated === false) error_log('[HCK Email Outbox] Sent-state update failed '.$id.': '.$wpdb->last_error);
            else error_log('[HCK Email Outbox] Sent-state lease was lost for row '.$id.'; at-least-once retry remains possible.');
            continue;
        }
        $terminal = $attempts >= 12;
        $delay = min(3600,15*(2 ** min(8,max(0,$attempts-1))));
        $updated = $wpdb->update($table,array(
            'status'=>$terminal?'failed':'pending',
            'next_attempt_at'=>$terminal?$now:wp_date('Y-m-d H:i:s',time()+$delay),
            'locked_until'=>null,'claim_token'=>null,
            'last_error_code'=>$error_code ?: 'mail_failed',
            'last_error'=>$error_text ?: 'The configured mail transport did not accept the message.',
            'updated_at'=>current_time('mysql'),
        ),array('id'=>$id,'status'=>'sending','claim_token'=>$token));
        if ($updated === 1) {
            if ($terminal) $stats['failed']++;
            error_log('[HCK Email Outbox] '.($terminal?'Retry limit reached':'Retry scheduled').' for row '.$id.', type='.$row->notification_type.', attempt='.$attempts.'.');
        } elseif ($updated === false) error_log('[HCK Email Outbox] Retry-state update failed '.$id.': '.$wpdb->last_error);
        else error_log('[HCK Email Outbox] Stale failure update rejected for row '.$id.'.');
    }
    return $stats;
}

/** Safe aggregate diagnostics; no message body, subject, or full recipient is returned. */
function hck_email_outbox_diagnostics() {
    global $wpdb;
    $empty = array('available'=>false,'pending_count'=>0,'ready_count'=>0,'leased_count'=>0,'failed_count'=>0,'sent_last_24h'=>0,'next_retry_at'=>'','failed_items'=>array());
    if (!hck_email_outbox_table_ready()) return $empty;
    $table = hck_email_outbox_table();
    $now = current_time('mysql');
    $summary = $wpdb->get_row($wpdb->prepare(
        "SELECT COALESCE(SUM(status='pending'),0) pending_count,
         COALESCE(SUM(status='pending' AND next_attempt_at<=%s),0) ready_count,
         COALESCE(SUM(status='sending' AND locked_until>%s),0) leased_count,
         COALESCE(SUM(status='failed'),0) failed_count,
         COALESCE(SUM(status='sent' AND sent_at>=%s),0) sent_last_24h,
         MIN(CASE WHEN status='pending' THEN next_attempt_at ELSE NULL END) next_retry_at
         FROM {$table}",$now,$now,wp_date('Y-m-d H:i:s',time()-DAY_IN_SECONDS)
    ),ARRAY_A);
    if (!is_array($summary) || !empty($wpdb->last_error)) return $empty;
    foreach (array('pending_count','ready_count','leased_count','failed_count','sent_last_24h') as $key) $summary[$key]=(int)($summary[$key]??0);
    $summary['available']=true;
    $summary['cron_scheduled']=(bool)wp_next_scheduled('hck_email_outbox_flush');
    $summary['next_retry_at']=sanitize_text_field((string)($summary['next_retry_at']??''));
    $rows=$wpdb->get_results("SELECT id,notification_type,recipient,attempts,last_attempt_at,last_error_code,updated_at FROM {$table} WHERE status='failed' ORDER BY updated_at DESC,id DESC LIMIT 8",ARRAY_A);
    $summary['failed_items_available']=is_array($rows)&&empty($wpdb->last_error);
    $summary['failed_items']=array();
    foreach ((array)$rows as $row) {
        $email=sanitize_email((string)($row['recipient']??''));
        $at=strpos($email,'@');
        $summary['failed_items'][]=array(
            'id'=>(int)$row['id'],
            'type'=>sanitize_key((string)$row['notification_type']),
            'recipient'=>$at===false?'':substr($email,0,1).'***'.substr($email,$at),
            'attempts'=>(int)$row['attempts'],
            'last_attempt_at'=>sanitize_text_field((string)($row['last_attempt_at']??'')),
            'error_code'=>sanitize_key((string)($row['last_error_code']??'')),
            'updated_at'=>sanitize_text_field((string)($row['updated_at']??'')),
        );
    }
    return $summary;
}

function hck_email_outbox_retry_failed_ajax() {
    if (!current_user_can('manage_options')) wp_send_json_error(array('message'=>'Unauthorized.'),403);
    check_ajax_referer('hck_nonce','nonce');
    global $wpdb;
    if (!hck_email_outbox_table_ready()) wp_send_json_error(array('message'=>'The HCK email outbox is not available.'),503);
    $table=hck_email_outbox_table();
    $ids=$wpdb->get_col("SELECT id FROM {$table} WHERE status='failed' ORDER BY updated_at ASC,id ASC LIMIT 50");
    if (!empty($wpdb->last_error)) wp_send_json_error(array('message'=>'Failed email records could not be read. Check the database error log.'),500);
    $requeued=0;
    $now=current_time('mysql');
    foreach ((array)$ids as $id) {
        $updated=$wpdb->update($table,array(
            'status'=>'pending','attempts'=>0,'next_attempt_at'=>$now,'locked_until'=>null,'claim_token'=>null,
            'last_error_code'=>'','last_error'=>null,'updated_at'=>$now,
        ),array('id'=>absint($id),'status'=>'failed'));
        if ($updated===1) $requeued++;
        elseif ($updated===false) error_log('[HCK Email Outbox] Failed to requeue row '.absint($id).': '.$wpdb->last_error);
    }
    if ($requeued) {
        wp_schedule_single_event(time(),'hck_email_outbox_flush_now');
        if (!(defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON)&&function_exists('spawn_cron')) spawn_cron(time());
    }
    wp_send_json_success(array('requeued'=>$requeued,'message'=>$requeued?'Requeued '.$requeued.' failed HCK email(s).':'There are no failed HCK emails to retry.'));
}
add_action('wp_ajax_hck_email_outbox_retry_failed','hck_email_outbox_retry_failed_ajax');

function hck_email_outbox_cleanup() {
    global $wpdb;
    if (!hck_email_outbox_table_ready()) return;
    $table=hck_email_outbox_table();
    $sent_cutoff=wp_date('Y-m-d H:i:s',time()-30*DAY_IN_SECONDS);
    $failed_cutoff=wp_date('Y-m-d H:i:s',time()-90*DAY_IN_SECONDS);
    $deleted=$wpdb->query($wpdb->prepare(
        "DELETE FROM {$table} WHERE (status='sent' AND updated_at<%s)
         OR (status='failed' AND updated_at<%s AND (locked_until IS NULL OR locked_until<%s))",
        $sent_cutoff,$failed_cutoff,current_time('mysql')
    ));
    if ($deleted===false) error_log('[HCK Email Outbox] Retention cleanup failed: '.$wpdb->last_error);
}
add_action('hck_email_outbox_cleanup','hck_email_outbox_cleanup');
add_action('hck_daily_maintenance','hck_email_outbox_cleanup');

function hck_queue_mail($to,$subject,$body,$notification_key,$notification_type,$defer_dispatch=false) {
    if (!hck_emails_enabled()) return false;
    return hck_email_outbox_enqueue($to,$subject,$body,$notification_key,$notification_type,$defer_dispatch);
}

if (!function_exists('hck_notification_enqueue_error')) {
    function hck_notification_enqueue_error($channel, $event) {
        $channel = sanitize_key($channel ?: 'notification');
        $event = sanitize_key($event ?: 'lifecycle');
        error_log('[HCK Notification Outbox] Could not persist ' . $channel . ' intent for ' . $event . '.');
        return new WP_Error(
            'hck_notification_enqueue_failed',
            'The required ticket notification could not be saved. No ticket change was committed.',
            array('channel' => $channel, 'event' => $event)
        );
    }
}

/**
 * Base HTML email template (fallback wrapper for legacy use)
 */
function hck_email_template($heading, $heading_color, $content_html) {
    $site_name = hck_get_setting('hck_site_title', get_bloginfo('name'));
    $year = date('Y');

    return '<!DOCTYPE html>
<html><head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:40px 20px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.08);">
<tr><td style="background:' . $heading_color . ';padding:30px;text-align:center;">
<h1 style="color:#fff;margin:0;font-size:22px;font-weight:700;">' . esc_html($heading) . '</h1>
</td></tr>
<tr><td style="padding:32px 28px;">
' . $content_html . '
</td></tr>
<tr><td style="padding:20px 28px;text-align:center;border-top:1px solid #E2E8F0;">
<p style="margin:0;font-size:12px;color:#94A3B8;">' . esc_html($site_name) . ' &copy; ' . $year . '</p>
</td></tr>
</table>
</td></tr>
</table>
</body></html>';
}

/**
 * Info table helper
 */
function hck_email_info_table($rows) {
    $html = '<table width="100%" cellpadding="0" cellspacing="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;margin:16px 0;border-collapse:collapse;">';
    foreach ($rows as $label => $value) {
        $html .= '<tr>';
        $html .= '<td style="padding:12px 16px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#475569;font-size:13px;width:40%;">' . esc_html($label) . '</td>';
        $html .= '<td style="padding:12px 16px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:13px;">' . wp_kses_post($value) . '</td>';
        $html .= '</tr>';
    }
    $html .= '</table>';
    return $html;
}

/**
 * Button helper
 */
function hck_email_button($text, $url) {
    return '<p style="text-align:center;margin:24px 0;"><a href="' . esc_url($url) . '" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">' . esc_html($text) . '</a></p>';
}

// =============================================
// DEFAULT TEMPLATES
// =============================================
function hck_get_default_email_templates() {
    $brand      = '#6366F1';
    $brand_dark = '#4F46E5';
    $site_name  = '{site_name}';

    // ------------------------------------------------------------
    // Shared wrapper: header + body + footer
    // ------------------------------------------------------------
    $wrap = function($heading, $color, $body) use ($site_name) {
        return '<!DOCTYPE html>
<html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $heading . '</title></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased;">
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F1F5F9;padding:40px 16px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(15,23,42,0.08);">
  <tr><td style="background:linear-gradient(135deg,' . $color . ' 0%,' . $color . 'CC 100%);padding:32px 28px;text-align:center;">
    <h1 style="color:#FFFFFF;margin:0;font-size:22px;font-weight:700;letter-spacing:-0.3px;">' . $heading . '</h1>
  </td></tr>
  <tr><td style="padding:36px 32px;">
    ' . $body . '
  </td></tr>
  <tr><td style="padding:20px 32px 24px;text-align:center;border-top:1px solid #F1F5F9;">
    <p style="margin:0 0 6px;font-size:12px;color:#94A3B8;line-height:1.5;">This email was sent by <strong style="color:#64748B;">' . $site_name . '</strong>. If you didn\'t request this, you can safely ignore it.</p>
    <p style="margin:0;font-size:11px;color:#CBD5E1;">&copy; ' . date('Y') . ' ' . $site_name . '. All rights reserved.</p>
  </td></tr>
</table>
</td></tr>
</table>
</body></html>';
    };

    return array(

        // =========================================================
        // 1. NEW TICKET — CUSTOMER
        // =========================================================
        'email_new_ticket_customer' => $wrap('Ticket Received', $brand, '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Thanks for reaching out. We\'ve received your ticket and our team will get back to you as soon as possible.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket Number</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Priority</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{priority}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">View Your Ticket</a>
  </td></tr>
</table>

<p style="font-size:12px;color:#94A3B8;text-align:center;margin:28px 0 0;line-height:1.6;">Tip: you can reply directly from the ticket page to add more details or attach files.</p>
'),

        // =========================================================
        // 2. NEW TICKET — ADMIN
        // =========================================================
        'email_agent_ticket_assigned' => $wrap('Ticket Assigned to You', '#4F46E5', '<p>Hello {agent_name},</p><p>A support ticket has been assigned to you. Please review the customer details and continue the conversation from your agent workspace.</p><p><strong>Ticket:</strong> {ticket_number}<br><strong>Customer:</strong> {customer_name}<br><strong>Subject:</strong> {ticket_subject}<br><strong>Priority:</strong> {priority}</p><p style="text-align:center;margin:24px 0;"><a href="{admin_url}" style="display:inline-block;background:#4F46E5;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:700;font-size:14px;">Open assigned ticket</a></p>'),

        'email_new_ticket_admin' => $wrap('New Support Ticket', '#EF4444', '
<p style="font-size:15px;color:#0F172A;margin:0 0 20px;font-weight:600;">A new ticket has been submitted.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Customer</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{customer_name}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Category</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{category}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Priority</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;font-weight:600;">{priority}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{admin_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Open in Admin Panel</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 3. ADMIN REPLY — CUSTOMER
        // =========================================================
        'email_admin_reply' => $wrap('New Reply on Your Ticket', '#10B981', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Our support team has responded to your ticket. You can read the reply and continue the conversation from the link below.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">View Reply</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 4. CUSTOMER REPLY — ADMIN
        // =========================================================
        'email_customer_reply' => $wrap('Customer Replied', '#8B5CF6', '
<p style="font-size:15px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hello {agent_name},</p><p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 20px;">The customer has added a new reply to a ticket currently assigned to you. Please review the latest message and respond from your agent workspace.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Customer</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{customer_name}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{admin_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Open Ticket</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 5. TICKET RESOLVED
        // =========================================================
        'email_ticket_resolved' => $wrap('Ticket Resolved', '#10B981', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Great news — your support ticket has been resolved. If the issue is fully taken care of, feel free to rate your experience.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto 24px;">
  <tr><td style="border-radius:10px;background:#F59E0B;">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Rate Your Experience</a>
  </td></tr>
</table>

<p style="font-size:13px;color:#64748B;text-align:center;margin:0;">If you need more help, simply reply to reopen the ticket.</p>
'),

        // =========================================================
        // 6. TICKET CLOSED
        // =========================================================
        'email_ticket_closed' => $wrap('Ticket Closed', '#64748B', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Your ticket has been closed. Thanks for contacting us — if you need anything else, feel free to open a new ticket anytime.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{create_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Create New Ticket</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 7. INACTIVITY REMINDER
        // =========================================================
        'email_reminder' => $wrap('We\'re Waiting for Your Reply', '#F59E0B', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">We replied to your ticket <strong>{days_inactive} days ago</strong> and haven\'t heard back yet. If we don\'t hear from you within <strong>{days_remaining} days</strong>, this ticket will be closed automatically.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #FDE68A;font-weight:600;color:#92400E;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #FDE68A;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#92400E;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:#F59E0B;">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Reply Now</a>
  </td></tr>
</table>
'),
        // Additional transactional emails previously sent with hard-coded bodies.
        'email_ticket_merge_customer' => $wrap('Tickets Consolidated', '#6366F1', '<p>Hi {customer_name},</p><p>Your support tickets <strong>{source_ticket_number}</strong> and <strong>{target_ticket_number}</strong> have been consolidated so our team can continue helping you in one conversation.</p><p>Your previous messages and attachments are available in the consolidated ticket.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Open consolidated ticket</a></p>'),
        'email_reopen_request_admin' => $wrap('Customer Reopen Request', '#8B5CF6', '<p>A customer has requested that a closed or resolved ticket be reopened.</p><p><strong>Ticket:</strong> {ticket_number}<br><strong>Customer:</strong> {customer_name}<br><strong>Reason:</strong> {reason}</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{admin_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Review request</a></p>'),
        'email_reopen_approved_customer' => $wrap('Ticket Reopened', '#10B981', '<p>Hi {customer_name},</p><p>Your request to reopen support ticket <strong>{ticket_number}</strong> has been approved. You can continue the conversation in your support portal.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Continue conversation</a></p>'),
        'email_reopen_rejected_customer' => $wrap('Reopen Request Update', '#64748B', '<p>Hi {customer_name},</p><p>Your request to reopen support ticket <strong>{ticket_number}</strong> was not approved.</p><p>{reason}</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{create_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Create a new ticket</a></p>'),
        'email_customer_login_otp' => $wrap('Your Customer Sign-in Code', '#4F46E5', '<p>Hello {customer_name},</p><p>Use this one-time code to sign in to your customer Support Center account.</p><p style="font-size:30px;font-weight:700;letter-spacing:7px;text-align:center;color:#312E81;">{verification_code}</p><p>This code expires in 10 minutes and can only be used once. Do not share it with anyone. If you did not request this code, you can safely ignore this email.</p>'),
        'email_guest_otp' => $wrap('Verify Ticket Access', '#4F46E5', '<p>Use the following one-time code to access support ticket <strong>{ticket_number}</strong>.</p><p style="font-size:30px;font-weight:700;letter-spacing:7px;text-align:center;color:#312E81;">{verification_code}</p><p>This code expires in 10 minutes. Do not share it with anyone.</p>'),
        'email_guest_account_password' => $wrap('Set Your Support Account Password', '#4F46E5', '<p>Hello {customer_name},</p><p>Your support account has been created. Use the secure link below to choose your password.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{reset_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Set account password</a></p><p>This secure link can only be used once. If you did not request this account, please contact support.</p>'),
        'email_account_password_reset' => $wrap('Reset Your Support Account Password', '#4F46E5', '<p>Hello {customer_name},</p><p>We received a request to reset the password for your support account.</p><p>Use the secure button below to choose a new password. This link expires and can only be used once.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{reset_url}" style="display:inline-block;background:#4F46E5;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:700;font-size:14px;">Reset password</a></p><p>If you did not request this change, you can ignore this email. Your current password will remain unchanged.</p>'),
        'email_guest_access_link' => $wrap('Secure Ticket Access', '#4F46E5', '<p>Hi {customer_name},</p><p>Here is a new secure access link for your support ticket <strong>{ticket_number}</strong>. Open the link and enter the one-time code sent to this email address.</p><p>Replies must be submitted through the ticket portal; email replies are not added to the ticket.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Access your support ticket</a></p>'),
        'email_followup_created_customer' => $wrap('Follow-up Ticket Created', '#4F46E5', '<p>Hello {customer_name},</p><p>{followup_reason}</p><p>We have recorded your concern in our ticket system.</p><p><strong>Ticket reference:</strong> {ticket_number}</p><p>Please use the ticket portal for all further replies. Replies to this email will not be added to your ticket. Your original chatbot conversation is retained as read-only history.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">View and reply to your ticket</a></p>'),
        'email_followup_created_internal' => $wrap('Automatic HelpCenter Follow-up Created', '#F59E0B', '<p>A HelpCenter human-support request was automatically converted after five minutes without an agent connecting.</p><p><strong>Ticket:</strong> {ticket_number}<br><strong>Customer:</strong> {customer_name} ({customer_email})<br><strong>Concern:</strong> {reason}</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{admin_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Open ticket</a></p>'),
    );
}

/**
 * Default subjects
 */
function hck_get_default_email_subjects() {
    return array(
        'email_new_ticket_customer' => '[{ticket_number}] Ticket Created - {site_name}',
        'email_new_ticket_admin'    => '[NEW TICKET] {ticket_number} - {ticket_subject}',
        'email_agent_ticket_assigned' => '[Assigned to you] {ticket_number} - {ticket_subject}',
        'email_admin_reply'         => '[{ticket_number}] New Reply - {site_name}',
        'email_customer_reply'      => '[{ticket_number}] Customer Reply - {site_name}',
        'email_ticket_resolved'     => '[{ticket_number}] Ticket Resolved - {site_name}',
        'email_ticket_closed'       => '[{ticket_number}] Ticket Closed - {site_name}',
        'email_reminder'            => '[{ticket_number}] Reminder - {site_name}',
        'email_ticket_merge_customer' => '[{target_ticket_number}] Support tickets consolidated - {site_name}',
        'email_reopen_request_admin' => '[Action required] Reopen request - {ticket_number}',
        'email_reopen_approved_customer' => '[{ticket_number}] Your ticket has been reopened',
        'email_reopen_rejected_customer' => '[{ticket_number}] Update on your reopen request',
        'email_guest_otp' => 'Your support ticket verification code',
        'email_customer_login_otp' => '[{site_name}] Your customer sign-in code',
        'email_guest_account_password' => 'Set your support account password',
        'email_account_password_reset' => 'Reset your Support Center password',
        'email_guest_access_link' => '[{ticket_number}] Secure ticket access link',
        'email_followup_created_customer' => 'Follow-up created · {ticket_number}',
        'email_followup_created_internal' => 'Automatic HelpCenter follow-up created · {ticket_number}',
    );
}

/**
 * Get a template body (saved or default)
 */
function hck_get_email_template($key) {
    $saved = hck_get_setting($key, '');
    if (trim($saved) !== '') return $saved;
    $defaults = hck_get_default_email_templates();
    return isset($defaults[$key]) ? $defaults[$key] : '';
}

/**
 * Get a template subject (saved or default)
 */
function hck_get_email_subject($key) {
    $saved = hck_get_setting($key . '_subject', '');
    if (trim($saved) !== '') return $saved;
    $defaults = hck_get_default_email_subjects();
    return isset($defaults[$key]) ? $defaults[$key] : '';
}

/** Send one of the editable, previewable HCK templates. */
function hck_send_template_mail($to, $key, $tags = array(), $fallback_subject = '') {
    $essential_account_email = in_array((string)$key, array('email_account_password_reset','email_guest_account_password','email_customer_login_otp'), true);
    if ((!hck_emails_enabled() && !$essential_account_email) || !is_email($to)) return false;
    $subject_template = hck_get_email_subject($key);
    if ($subject_template === '') $subject_template = $fallback_subject;
    $subject = hck_replace_email_tags($subject_template, $tags);
    $body = hck_replace_email_tags(hck_get_email_template($key), $tags);
    if ($body === '') return false;
    return hck_send_mail($to, $subject, $body);
}

/**
 * Replace template tags with values
 */
function hck_replace_email_tags($text, $data = array()) {
    $defaults = array(
        '{ticket_number}'  => '',
        '{ticket_subject}' => '',
        '{ticket_id}'      => '',
        '{customer_name}'  => '',
        '{customer_email}' => '',
        '{site_name}'      => hck_get_setting('hck_site_title', get_bloginfo('name')),
        '{status}'         => '',
        '{priority}'       => '',
        '{category}'       => '',
        '{admin_name}'     => '',
        '{agent_name}'     => '',
        '{reply}'          => '',
        '{ticket_url}'     => '',
        '{admin_url}'      => '',
        '{create_url}'     => home_url('/ticket/create/'),
        '{order_id}'       => '',
        '{order_details}'  => '',
        '{rating}'         => '',
        '{current_date}'   => date('F j, Y'),
        '{current_time}'   => date('g:i A'),
        '{days_inactive}'  => '',
        '{days_remaining}' => '',
        '{verification_code}' => '',
        '{reset_url}' => '',
        '{reason}' => '',
        '{followup_reason}' => '',
        '{source_ticket_number}' => '',
        '{target_ticket_number}' => '',
        '{sla_label}' => '',
    );
    $data = array_merge($defaults, $data);
    foreach ($data as $tag => $value) {
        $text = str_replace($tag, $value, $text);
    }
    return $text;
}

/**
 * Resolve customer contact details for both registered and unclaimed guest tickets.
 */
function hck_ticket_notification_email($ticket, $user = null) {
    if ($user && !empty($user->user_email) && is_email($user->user_email)) return $user->user_email;
    $email = isset($ticket->customer_email) ? sanitize_email($ticket->customer_email) : '';
    return is_email($email) ? $email : '';
}


/** Build tag map for a ticket. */
function hck_email_build_tags($ticket, $user) {
    $ticket_id  = (int) $ticket->id;
    $ticket_num = hck_get_ticket_number($ticket);
    $customer_name = !empty($ticket->customer_name) ? $ticket->customer_name : ($user ? hck_get_user_display($user->ID) : hck_get_user_display(hck_get_ticket_user_id($ticket)));
    $ticket_owner_id = (int)hck_get_ticket_user_id($ticket);
    $ticket_url = ($ticket_owner_id > 0 && !$user) ? '' : hck_customer_url('view/' . $ticket_id . '/');
    return array(
        '{ticket_number}'  => $ticket_num,
        '{ticket_subject}' => $ticket->subject,
        '{ticket_id}'      => $ticket_id,
        '{customer_name}'  => $customer_name,
        '{customer_email}' => hck_ticket_notification_email($ticket, $user),
        '{status}'         => hck_get_status_label($ticket->status),
        '{priority}'       => hck_get_priority_label($ticket->priority),
        '{category}'       => ucfirst($ticket->category),
        '{ticket_url}'     => $ticket_url,
        '{admin_url}'      => hck_admin_url('view/' . $ticket_id . '/'),
    );
}

// =============================================
// NOTIFICATION: NEW TICKET (CUSTOMER)
// =============================================
function hck_notify_new_ticket_customer($ticket_id,$defer_dispatch=false,$strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    if (!hck_emails_enabled()) return $strict_enqueue ? true : false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return $strict_enqueue ? hck_notification_enqueue_error('email','new_ticket_customer') : false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $is_guest = hck_get_ticket_user_id($ticket) <= 0;
    $email = hck_ticket_notification_email($ticket, $user);
    // A missing customer address is a legitimate no-recipient case, not an
    // outbox persistence failure; the ticket itself can still be created.
    if (!$email) return $strict_enqueue ? true : false;
    if (hck_email_outbox_has_key('hck:new-ticket:'.$ticket_id.':customer')) return true;
    $tags = hck_email_build_tags($ticket, $user);
    if ($is_guest && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return $strict_enqueue ? hck_notification_enqueue_error('guest_access','new_ticket_customer') : false;
        $tags['{ticket_url}'] = $guest_url;
        $tags['{customer_name}'] = $ticket->customer_name ?: 'Customer';
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_new_ticket_customer'), $tags);
    if ($is_guest) { if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('Open your support ticket',$guest_url); $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">For guest access, open this unique link and enter the one-time code sent to this email address. You can choose to create a website account or continue without one. Please send all replies through the ticket portal; email replies are not added to the ticket.</p>'; }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_new_ticket_customer'), $tags);
    $queued = hck_queue_mail($email,$subject,$body,'hck:new-ticket:'.$ticket_id.':customer','new_ticket_customer',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','new_ticket_customer');
    return $queued;
}
function hck_notify_new_ticket_admin($ticket_id,$defer_dispatch=false,$strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    if (!hck_emails_enabled()) return $strict_enqueue ? true : false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return $strict_enqueue ? hck_notification_enqueue_error('email','new_ticket_admin') : false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $admin_email = hck_get_setting('hck_support_email', get_option('admin_email'));
    if (!is_email($admin_email)) return $strict_enqueue ? true : false;
    $tags = hck_email_build_tags($ticket, $user);
    $body = hck_replace_email_tags(hck_get_email_template('email_new_ticket_admin'), $tags);
    $subject = hck_replace_email_tags(hck_get_email_subject('email_new_ticket_admin'), $tags);
    $queued = hck_queue_mail($admin_email,$subject,$body,'hck:new-ticket:'.$ticket_id.':admin','new_ticket_admin',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','new_ticket_admin');
    return $queued;
}
function hck_notify_agent_ticket_assigned($ticket_id, $agent_id, $event_id=0, $defer_dispatch=false, $strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    $ticket = hck_get_ticket($ticket_id);
    $agent = get_userdata(absint($agent_id));
    if (!$ticket || !$agent) return $strict_enqueue ? hck_notification_enqueue_error('assignment','agent_assigned') : false;

    // The assignment stamp identifies this persisted owner change for both
    // browser-push and durable email idempotency.
    $assignment_stamp = preg_replace('/[^0-9]/', '', (string)($ticket->updated_at ?? ''));
    if ($assignment_stamp === '') $assignment_stamp = (string)current_time('timestamp');
    $assignment_event = absint($event_id) ? 'log-' . absint($event_id) : $assignment_stamp;

    // Browser push is independent from email preferences. In strict/deferred
    // lifecycle mode, failure to store either enabled channel aborts the ticket
    // transaction rather than silently losing the notification intent.
    if (class_exists('HC_Web_Push')) {
        $push_queued = HC_Web_Push::send(
            'agent',
            (int)$agent_id,
            'HCK ticket assigned',
            'HCK ticket #' . (int)$ticket_id . ' has been assigned to you.',
            hck_admin_url('view/' . (int)$ticket_id . '/'),
            'hck-agent-assigned-' . (int)$ticket_id . '-' . (int)$agent_id . '-' . $assignment_event,
            (int)$ticket_id,
            (string)($ticket->updated_at ?? ''),
            $defer_dispatch
        );
        if ($strict_enqueue && $push_queued !== true) return hck_notification_enqueue_error('push','agent_assigned');
    }

    if (!hck_emails_enabled() || !is_email($agent->user_email)) return $strict_enqueue ? true : false;
    $customer=get_userdata(hck_get_ticket_user_id($ticket));
    $tags=hck_email_build_tags($ticket,$customer);
    $tags['{agent_name}']=$agent->display_name?:$agent->user_login;
    if (hck_email_outbox_has_key('hck:assignment:'.$ticket_id.':'.$agent_id.':'.$assignment_event)) return true;
    $body=hck_replace_email_tags(hck_get_email_template('email_agent_ticket_assigned'),$tags);
    $subject=hck_replace_email_tags(hck_get_email_subject('email_agent_ticket_assigned'),$tags);
    $queued = hck_queue_mail($agent->user_email,$subject,$body,'hck:assignment:'.$ticket_id.':'.$agent_id.':'.$assignment_event,'agent_assigned',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','agent_assigned');
    return $queued;
}
function hck_notify_customer_on_reply($ticket_id) {
    if (!hck_emails_enabled()) return false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $is_guest = hck_get_ticket_user_id($ticket) <= 0;
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return false;
    $tags = hck_email_build_tags($ticket, $user);
    if ($is_guest && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return false;
        $tags['{ticket_url}'] = $guest_url;
        $tags['{customer_name}'] = $ticket->customer_name ?: 'Customer';
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_admin_reply'), $tags);
    if ($is_guest) { if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('View and reply to your ticket',$guest_url); $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">Open this unique ticket link and enter the one-time code sent to this email address to view and reply. Email replies are not added to the ticket.</p>'; }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_admin_reply'), $tags);
    return hck_send_mail($email, $subject, $body);
}

// =============================================
// NOTIFICATION: CUSTOMER REPLY (ADMIN)
// =============================================
function hck_notify_admin_on_reply($ticket_id, $message_id = 0) {
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $assigned_id = function_exists('hck_get_ticket_agent_id') ? hck_get_ticket_agent_id($ticket) : 0;
    $assigned_agent = $assigned_id ? get_userdata($assigned_id) : false;

    // A public customer reply should reach the assigned agent even when HCK
    // email notifications are disabled. Internal notes are filtered upstream.
    // The message ID makes the durable push-outbox key idempotent on job retries.
    if ($assigned_id && $assigned_agent && class_exists('HC_Web_Push')) {
        $message_id = absint($message_id);
        $reply_tag = $message_id
            ? 'hck-agent-reply-' . (int)$ticket_id . '-' . $message_id
            : 'hck-agent-reply-' . (int)$ticket_id . '-' . substr(md5((string)($ticket->updated_at ?? '') . '|' . (string)($ticket->status ?? '')), 0, 12);
        HC_Web_Push::send(
            'agent',
            (int)$assigned_id,
            'New customer reply on HCK ticket',
            'A customer has replied to HCK ticket #' . (int)$ticket_id . '. Open the ticket to respond.',
            hck_admin_url('view/' . (int)$ticket_id . '/'),
            $reply_tag,
            (int)$ticket_id,
            (string)($ticket->updated_at ?? '')
        );
    }

    // Browser push is independent; preserve the existing email preference and
    // return value for callers that use this function to track mail delivery.
    if (!hck_emails_enabled()) return false;
    // Customer replies go to the agent who currently owns the ticket. Only
    // unassigned tickets fall back to the configured support mailbox.
    $recipient = ($assigned_agent && is_email($assigned_agent->user_email))
        ? $assigned_agent->user_email
        : hck_get_setting('hck_support_email', get_option('admin_email'));
    if (!is_email($recipient)) return false;
    $tags = hck_email_build_tags($ticket, $user);
    $tags['{agent_name}'] = $assigned_agent ? ($assigned_agent->display_name ?: $assigned_agent->user_login) : 'Support Team';
    $tags['{reply}'] = 'A customer has replied to this ticket. Please open the ticket to review the latest message.';
    $body = hck_replace_email_tags(hck_get_email_template('email_customer_reply'), $tags);
    $subject = hck_replace_email_tags(hck_get_email_subject('email_customer_reply'), $tags);
    return hck_send_mail($recipient, $subject, $body);
}

// =============================================
// NOTIFICATION: TICKET RESOLVED
// =============================================
function hck_notify_ticket_resolved($ticket_id,$event_id=0,$defer_dispatch=false,$strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return $strict_enqueue ? hck_notification_enqueue_error('ticket','ticket_resolved') : false;
    $event_stamp = preg_replace('/[^0-9]/', '', (string)($ticket->resolved_at ?: $ticket->updated_at ?: $ticket->created_at));
    if ($event_stamp === '') $event_stamp = substr(hash('sha256', (int)$ticket_id . '|resolved'), 0, 12);
    $event_identity = absint($event_id) ? 'log-' . absint($event_id) : $event_stamp;
    if (class_exists('HC_Web_Push')) {
        $push_queued = HC_Web_Push::send('customer',(int)$ticket_id,'Your support ticket was resolved',
            'Support has marked ticket #'.(int)$ticket_id.' as resolved. Open the ticket to review the update.',
            hck_customer_url('view/'.(int)$ticket_id.'/'),
            'hck-customer-status-'.(int)$ticket_id.'-resolved-'.$event_identity,(int)$ticket_id,
            (string)($ticket->resolved_at ?: $ticket->updated_at ?: ''),$defer_dispatch);
        if ($strict_enqueue && $push_queued !== true) return hck_notification_enqueue_error('push','ticket_resolved');
    }
    if (!hck_emails_enabled()) return $strict_enqueue ? true : false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $is_guest = hck_get_ticket_user_id($ticket) <= 0;
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return $strict_enqueue ? true : false;
    if (hck_email_outbox_has_key('hck:status:'.$ticket_id.':resolved:'.$event_identity)) return true;
    $tags = hck_email_build_tags($ticket, $user);
    if ($is_guest && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return $strict_enqueue ? hck_notification_enqueue_error('guest_access','ticket_resolved') : false;
        $tags['{ticket_url}'] = $guest_url;
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_ticket_resolved'), $tags);
    if ($is_guest && !empty($guest_url)) {
        if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('Open your support ticket',$guest_url);
        $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">Use this unique link and the one-time code sent to your email to securely view your guest ticket.</p>';
    }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_ticket_resolved'), $tags);
    $queued = hck_queue_mail($email,$subject,$body,'hck:status:'.$ticket_id.':resolved:'.$event_identity,'ticket_resolved',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','ticket_resolved');
    return $queued;
}
function hck_notify_ticket_closed($ticket_id,$event_id=0,$defer_dispatch=false,$strict_enqueue=null) {
    $strict_enqueue = $strict_enqueue === null ? (bool)$defer_dispatch : (bool)$strict_enqueue;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return $strict_enqueue ? hck_notification_enqueue_error('ticket','ticket_closed') : false;
    $event_stamp = preg_replace('/[^0-9]/', '', (string)($ticket->closed_at ?: $ticket->updated_at ?: $ticket->created_at));
    if ($event_stamp === '') $event_stamp = substr(hash('sha256', (int)$ticket_id . '|closed'), 0, 12);
    $event_identity = absint($event_id) ? 'log-' . absint($event_id) : $event_stamp;
    if (class_exists('HC_Web_Push')) {
        $push_queued = HC_Web_Push::send('customer',(int)$ticket_id,'Your support ticket was closed',
            'Support has closed ticket #'.(int)$ticket_id.'. Open the ticket to review its history or request reopening.',
            hck_customer_url('view/'.(int)$ticket_id.'/'),
            'hck-customer-status-'.(int)$ticket_id.'-closed-'.$event_identity,(int)$ticket_id,
            (string)($ticket->closed_at ?: $ticket->updated_at ?: ''),$defer_dispatch);
        if ($strict_enqueue && $push_queued !== true) return hck_notification_enqueue_error('push','ticket_closed');
    }
    if (!hck_emails_enabled()) return $strict_enqueue ? true : false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $is_guest = hck_get_ticket_user_id($ticket) <= 0;
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return $strict_enqueue ? true : false;
    if (hck_email_outbox_has_key('hck:status:'.$ticket_id.':closed:'.$event_identity)) return true;
    $tags = hck_email_build_tags($ticket, $user);
    if ($is_guest && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return $strict_enqueue ? hck_notification_enqueue_error('guest_access','ticket_closed') : false;
        $tags['{ticket_url}'] = $guest_url;
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_ticket_closed'), $tags);
    if ($is_guest && !empty($guest_url)) {
        if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('Open your support ticket',$guest_url);
        $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">Use this unique link and the one-time code sent to your email to securely view your guest ticket.</p>';
    }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_ticket_closed'), $tags);
    $queued = hck_queue_mail($email,$subject,$body,'hck:status:'.$ticket_id.':closed:'.$event_identity,'ticket_closed',$defer_dispatch);
    if ($strict_enqueue && $queued !== true) return hck_notification_enqueue_error('email','ticket_closed');
    return $queued;
}
function hck_notify_reminder($ticket_id, $days_inactive, $days_remaining) {
    if (!hck_emails_enabled()) return false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    if (!$user) return false;
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return false;

    $tags = hck_email_build_tags($ticket, $user);
    $tags['{days_inactive}']  = (string) (int) $days_inactive;
    $tags['{days_remaining}'] = (string) (int) $days_remaining;

    $body    = hck_replace_email_tags(hck_get_email_template('email_reminder'), $tags);
    $subject = hck_replace_email_tags(hck_get_email_subject('email_reminder'), $tags);

    return hck_queue_mail($email,$subject,$body,'hck:reminder:'.$ticket_id.':'.substr(hash('sha256',(string)($ticket->updated_at ?? '').'|'.(int)$days_inactive.'|'.(int)$days_remaining),0,16),'ticket_reminder');
}
