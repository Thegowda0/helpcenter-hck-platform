<?php
/**
 * Help Center AI Platform Foundation (v45)
 * Persistent conversations, message history, opt-in memory, feedback and job ledger.
 */
if (!defined('ABSPATH')) exit;

class HC_AI_Platform {
    const DB_VERSION = '1.0.7';

    public static function init() {
        self::install();
        add_action('wp_ajax_hc_ai_feedback', array(__CLASS__, 'feedback'));
        add_action('wp_ajax_nopriv_hc_ai_feedback', array(__CLASS__, 'feedback'));
        add_action('admin_post_hc_ai_feedback_status', array(__CLASS__, 'feedback_status'));
        add_action('hc_ai_cleanup_conversations', array(__CLASS__, 'cleanup_conversations'));
        // wp_get_schedule() accepts the hook name and its argument array, not
        // the timestamp returned by wp_next_scheduled(). Passing the timestamp
        // here made the lookup miss the existing event on every request, causing
        // the cleanup event to be repeatedly unscheduled and recreated.
        $cleanup_schedule = function_exists('wp_get_schedule')
            ? wp_get_schedule('hc_ai_cleanup_conversations')
            : false;
        if ($cleanup_schedule !== 'hourly') {
            wp_clear_scheduled_hook('hc_ai_cleanup_conversations');
            wp_schedule_event(time() + 300, 'hourly', 'hc_ai_cleanup_conversations');
        } elseif (!wp_next_scheduled('hc_ai_cleanup_conversations')) {
            wp_schedule_event(time() + 300, 'hourly', 'hc_ai_cleanup_conversations');
        }
    }

    public static function install() {
        global $wpdb;
        $migration_lock = 'hc_ai_ai_seq_' . md5($wpdb->prefix);
        $migration_acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 15)', $migration_lock));
        if ($migration_acquired !== 1) return;
        if (get_option('hc_ai_platform_db_version') === self::DB_VERSION) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $p = $wpdb->prefix;
        dbDelta("CREATE TABLE {$p}hc_ai_conversations (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            session_hash char(64) NOT NULL,
            visitor_hash char(64) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            title varchar(255) NOT NULL DEFAULT 'New conversation',
            status varchar(20) NOT NULL DEFAULT 'active',
            message_count int(10) unsigned NOT NULL DEFAULT 0,
            last_committed_sequence bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY session_lookup (session_hash, status),
            KEY visitor_lookup (visitor_hash, updated_at),
            KEY user_lookup (user_id, updated_at),
            KEY updated_at (updated_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hc_ai_messages (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_id bigint(20) unsigned NOT NULL,
            conversation_sequence bigint(20) unsigned NOT NULL DEFAULT 0,
            role varchar(20) NOT NULL,
            content longtext NOT NULL,
            sources longtext DEFAULT NULL,
            client_message_id varchar(64) NULL DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY conversation_order (conversation_id, id),

            UNIQUE KEY conversation_client_message (conversation_id, client_message_id),
            KEY created_at (created_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hc_ai_memories (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            session_hash char(64) NOT NULL,
            memory_key varchar(100) NOT NULL,
            memory_value text NOT NULL,
            approved tinyint(1) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY session_memory (session_hash, approved),
            KEY user_memory (user_id, approved)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hc_ai_feedback (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
            message_id bigint(20) unsigned NOT NULL DEFAULT 0,
            session_hash char(64) NOT NULL,
            rating varchar(20) NOT NULL,
            comment text DEFAULT NULL,
            question longtext DEFAULT NULL,
            answer longtext DEFAULT NULL,
            source_urls longtext DEFAULT NULL,
            source_details longtext DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'new',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status_created (status, created_at),
            KEY conversation_lookup (conversation_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$p}hc_ai_jobs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            job_type varchar(60) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'queued',
            payload longtext DEFAULT NULL,
            attempts smallint(5) unsigned NOT NULL DEFAULT 0,
            last_error text DEFAULT NULL,
            run_after datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY job_status (status, run_after)
        ) {$charset};");
        // Backfill under a named MySQL advisory lock. Do not mark the schema
        // upgraded unless every row, parent counter and unique index is verified.
        $rows = $wpdb->get_results("SELECT id,conversation_id,conversation_sequence FROM {$p}hc_ai_messages ORDER BY conversation_id ASC,id ASC", ARRAY_A);
        if ($rows === null) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $seq = array();
        foreach ((array) $rows as $row) { $cid=(int)$row['conversation_id']; if(!isset($seq[$cid]))$seq[$cid]=0; $seq[$cid]=max($seq[$cid],(int)$row['conversation_sequence']); }
        foreach ((array) $rows as $row) {
            $cid=(int)$row['conversation_id'];
            if ((int)$row['conversation_sequence'] > 0) continue;
            $seq[$cid]++;
            if ($wpdb->update("{$p}hc_ai_messages", array('conversation_sequence'=>$seq[$cid]), array('id'=>(int)$row['id'],'conversation_sequence'=>0), array('%d'), array('%d','%d')) === false) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        }
        foreach ($seq as $cid=>$last) if ($wpdb->query($wpdb->prepare("UPDATE {$p}hc_ai_conversations SET last_committed_sequence=GREATEST(last_committed_sequence,%d) WHERE id=%d", $last, $cid)) === false) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $remaining=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$p}hc_ai_messages WHERE conversation_sequence=0");
        $duplicates=(int)$wpdb->get_var("SELECT COUNT(*) FROM (SELECT conversation_id,conversation_sequence FROM {$p}hc_ai_messages GROUP BY conversation_id,conversation_sequence HAVING COUNT(*)>1) hc_seq_dupes");
        if ($remaining !== 0 || $duplicates !== 0) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $ai_indexes = $wpdb->get_results("SHOW INDEX FROM {$p}hc_ai_messages WHERE Key_name='conversation_sequence'", ARRAY_A);
        if (!$ai_indexes && $wpdb->query("ALTER TABLE {$p}hc_ai_messages ADD UNIQUE KEY conversation_sequence (conversation_id,conversation_sequence)") === false) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        $ai_indexes = $wpdb->get_results("SHOW INDEX FROM {$p}hc_ai_messages WHERE Key_name='conversation_sequence'", ARRAY_A);
        if (!$ai_indexes) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock)); return; }
        update_option('hc_ai_platform_db_version', self::DB_VERSION, false);
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $migration_lock));
    }

    /** Remove expired conversations and enforce per-session history limits. */
    public static function cleanup_conversations() {
        global $wpdb;
        $conversations = $wpdb->prefix . 'hc_ai_conversations';
        $messages = $wpdb->prefix . 'hc_ai_messages';
        $feedback = $wpdb->prefix . 'hc_ai_feedback';
        $short_hours = max(1, min(720, absint(HC_Core::get_setting('hc_ai_retention_hours', '24'))));
        $max_age_days = max(1, min(365, absint(HC_Core::get_setting('hc_ai_max_age_days', '7'))));
        $keep = max(1, min(100, absint(HC_Core::get_setting('hc_ai_max_conversations', '10'))));
        // Short/incomplete chats (0–2 stored messages) expire after the short-chat window.
        // Substantive conversations (>2 messages) may remain available up to the separate maximum age.
        // These are independent cohorts; the 24-hour rule no longer overrides the 7-day rule.
        $short_cutoff = wp_date('Y-m-d H:i:s', time() - ($short_hours * HOUR_IN_SECONDS));
        $long_cutoff = wp_date('Y-m-d H:i:s', time() - ($max_age_days * DAY_IN_SECONDS));
        $ticket_table = $wpdb->prefix . 'hc_ai_escalations';
        $has_tickets = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ticket_table)) === $ticket_table;
        $protected_sql = $has_tickets ? " AND id NOT IN (SELECT DISTINCT conversation_id FROM {$ticket_table} WHERE conversation_id>0)" : '';
        $expired = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$conversations} WHERE ((message_count <= 2 AND updated_at < %s) OR (message_count > 2 AND updated_at < %s)) {$protected_sql}",
            $short_cutoff, $long_cutoff
        ));
        $expired = array_map('intval', is_array($expired) ? $expired : array());

        // Keep only the newest N conversations for each visitor browser identity.
        $visitor_groups = $wpdb->get_col("SELECT DISTINCT CASE WHEN visitor_hash<>'' THEN visitor_hash ELSE session_hash END AS visitor_group FROM {$conversations}");
        foreach ((array) $visitor_groups as $visitor_group) {
            $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$conversations} WHERE (visitor_hash=%s OR (visitor_hash='' AND session_hash=%s)) {$protected_sql} ORDER BY updated_at DESC, id DESC", $visitor_group, $visitor_group));
            if (count($ids) > $keep) {
                foreach (array_slice($ids, $keep) as $id) $expired[] = (int) $id;
            }
        }
        $expired = array_values(array_unique(array_filter($expired)));
        foreach (array_chunk($expired, 200) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            // Record D1 tombstones before the source rows are physically removed.
            // The outbox is durable and the D1 delete revision supersedes older
            // queued upserts, preventing an expired transcript from reappearing.
            if (function_exists('hck_cf_live_enqueue_tombstone')) {
                $message_ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$messages} WHERE conversation_id IN ({$placeholders})", $chunk));
                foreach ((array)$message_ids as $message_id) hck_cf_live_enqueue_tombstone('hc_ai_message', (int)$message_id);
                foreach ($chunk as $conversation_id) hck_cf_live_enqueue_tombstone('hc_ai_conversation', (int)$conversation_id);
            }
            $sql = $wpdb->prepare("DELETE FROM {$messages} WHERE conversation_id IN ({$placeholders})", $chunk);
            $wpdb->query($sql);
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $feedback)) === $feedback) {
                // Delete only feedback attached to the expired conversation IDs. Do not erase
                // feedback from a different retained conversation belonging to the same visitor.
                $feedback_sql = $wpdb->prepare("DELETE FROM {$feedback} WHERE conversation_id IN ({$placeholders})", $chunk);
                $wpdb->query($feedback_sql);
            }
            $wpdb->query($wpdb->prepare("DELETE FROM {$conversations} WHERE id IN ({$placeholders})", $chunk));
        }
        // Legacy feedback without a conversation link follows the substantive maximum age.
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $feedback)) === $feedback) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$feedback} WHERE conversation_id=0 AND created_at < %s", $long_cutoff));
        }
        // Clean up any orphaned messages left by interrupted/older plugin versions.
        if (function_exists('hck_cf_live_enqueue_tombstone')) {
            $orphan_ids = $wpdb->get_col("SELECT m.id FROM {$messages} m LEFT JOIN {$conversations} c ON c.id=m.conversation_id WHERE c.id IS NULL");
            foreach (array_chunk((array)$orphan_ids, 200) as $orphan_chunk) {
                foreach ($orphan_chunk as $message_id) hck_cf_live_enqueue_tombstone('hc_ai_message', (int)$message_id);
            }
        }
        $wpdb->query("DELETE m FROM {$messages} m LEFT JOIN {$conversations} c ON c.id=m.conversation_id WHERE c.id IS NULL");
        return count($expired);
    }

    public static function session_hash($raw) {
        $raw = is_string($raw) ? trim($raw) : '';
        if (!preg_match('/^[a-f0-9-]{32,64}$/i', $raw)) return '';
        return hash_hmac('sha256', strtolower($raw), wp_salt('auth'));
    }

    public static function conversation($session_hash, $visitor_hash = '') {
        if (!$session_hash) return 0;
        // Serialize first-message creation for a browser session. Without this
        // lock, two parallel first messages can both observe no row and create
        // separate conversations before save_message() can lock either parent.
        global $wpdb;
        $table = $wpdb->prefix . 'hc_ai_conversations';
        $lock_name = 'hc_ai_conv_' . substr(hash('sha256', (string) $session_hash), 0, 40);
        $lock_acquired = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)', $lock_name));
        if ($lock_acquired !== 1) {
            // Prefer the already-created conversation if another request owns
            // the lock; fail closed rather than creating a competing row.
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE session_hash=%s ORDER BY updated_at DESC,id DESC LIMIT 1",
                $session_hash
            ));
        }

        try {
            $id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE session_hash=%s ORDER BY updated_at DESC,id DESC LIMIT 1",
                $session_hash
            ));
            if ($id) {
                $update = array(
                    'status' => 'active',
                    'user_id' => get_current_user_id(),
                    'updated_at' => current_time('mysql'),
                );
                $formats = array('%s','%d','%s');
                if ($visitor_hash) {
                    $update['visitor_hash'] = $visitor_hash;
                    $formats[] = '%s';
                }
                $updated = $wpdb->update($table, $update, array('id' => $id), $formats, array('%d'));
                if ($updated !== false && function_exists('hck_cf_live_enqueue_record')) {
                    hck_cf_live_enqueue_record('hc_ai_conversation', $id);
                }
                return $id;
            }

            $now = current_time('mysql');
            $inserted = $wpdb->insert($table, array(
                'session_hash' => $session_hash,
                'visitor_hash' => $visitor_hash,
                'user_id' => get_current_user_id(),
                'title' => 'New conversation',
                'status' => 'active',
                'message_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ), array('%s','%s','%d','%s','%s','%d','%s','%s'));
            $new_id = $inserted ? (int) $wpdb->insert_id : 0;
            if ($new_id && function_exists('hck_cf_live_enqueue_record')) {
                hck_cf_live_enqueue_record('hc_ai_conversation', $new_id);
            }
            return $new_id;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
        }
    }

    public static function history($conversation_id, $limit = 8) {
        global $wpdb;
        $table = $wpdb->prefix . 'hc_ai_messages';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT role, content FROM {$table} WHERE conversation_id=%d AND role IN ('user','assistant') ORDER BY conversation_sequence DESC LIMIT %d",
            $conversation_id, max(2, min(40, (int)$limit))
        ), ARRAY_A);
        return array_reverse(is_array($rows) ? $rows : array());
    }

    public static function is_public_article_source_url($url) {
        $url = esc_url_raw((string) $url);
        if (!$url || !wp_http_validate_url($url) || !preg_match('#^https?://#i', $url)) return false;
        $home = wp_parse_url(home_url('/'));
        $source = wp_parse_url($url);
        $article_base = wp_parse_url(home_url('/helpcenter/article/'), PHP_URL_PATH);
        if (!is_array($home) || !is_array($source) || empty($home['host']) || empty($source['host'])) return false;
        if (strtolower((string) ($home['scheme'] ?? '')) !== strtolower((string) ($source['scheme'] ?? ''))) return false;
        if (strtolower((string) $home['host']) !== strtolower((string) $source['host'])) return false;
        if ((int) ($home['port'] ?? 0) !== (int) ($source['port'] ?? 0)) return false;
        $prefix = rtrim((string) $article_base, '/') . '/';
        $path = (string) ($source['path'] ?? '');
        return $prefix !== '/' && strpos($path, $prefix) === 0 && strlen($path) > strlen($prefix);
    }

    /** Validate any current same-site public knowledge citation, not only HelpCenter article URLs. */
    public static function is_public_knowledge_source_url($url) {
        if (self::is_public_article_source_url($url)) return true;
        return class_exists('HC_AI') && HC_AI::is_current_public_extended_source_url($url);
    }

    public static function client_history($session_hash, $limit = 80, $visitor_hash = '') {
        if (!$session_hash && !$visitor_hash) return array('conversation_id' => 0, 'messages' => array());
        global $wpdb;
        $conversations = $wpdb->prefix . 'hc_ai_conversations';
        $messages = $wpdb->prefix . 'hc_ai_messages';
        $conversation_id = $session_hash ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT c.id FROM {$conversations} c WHERE c.session_hash=%s AND EXISTS (SELECT 1 FROM {$messages} m WHERE m.conversation_id=c.id AND m.role IN ('user','assistant')) ORDER BY c.updated_at DESC,c.id DESC LIMIT 1",
            $session_hash
        )) : 0;
        if (!$conversation_id && $visitor_hash) {
            $conversation_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT c.id FROM {$conversations} c WHERE c.visitor_hash=%s AND EXISTS (SELECT 1 FROM {$messages} m WHERE m.conversation_id=c.id AND m.role IN ('user','assistant')) ORDER BY c.updated_at DESC,c.id DESC LIMIT 1",
                $visitor_hash
            ));
        }
        if (!$conversation_id) return array('conversation_id' => 0, 'messages' => array());
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, conversation_sequence, role, content, sources, client_message_id, created_at FROM {$messages} WHERE conversation_id=%d AND role IN ('user','assistant') ORDER BY conversation_sequence DESC LIMIT %d",
            $conversation_id, max(2, min(100, (int) $limit))
        ), ARRAY_A);
        $rows = array_reverse(is_array($rows) ? $rows : array());
        $out = array();
        foreach ($rows as $row) {
            $decoded = !empty($row['sources']) ? json_decode($row['sources'], true) : array();
            $out[] = array(
                'id' => (int) $row['id'],
                'conversation_sequence' => (int) ($row['conversation_sequence'] ?? 0),
                'role' => $row['role'] === 'user' ? 'user' : 'assistant',
                'content' => (string) $row['content'],
                'client_message_id' => (string) ($row['client_message_id'] ?? ''),
                'sources' => is_array($decoded) ? array_values(array_filter(array_map(function($source) {
                    if (!is_array($source) || empty($source['title']) || empty($source['url']) || !self::is_public_knowledge_source_url($source['url'])) return null;
                    return array(
                        'title' => sanitize_text_field((string) $source['title']),
                        'url' => esc_url_raw((string) $source['url']),
                        'score' => isset($source['score']) && is_numeric($source['score']) ? round((float) $source['score'], 5) : null
                    );
                }, array_slice($decoded, 0, 8)))) : array(),
                'created_at' => (string) $row['created_at'],
            );
        }
        return array('conversation_id' => $conversation_id, 'messages' => $out);
    }

    public static function save_message($conversation_id, $role, $content, $sources = array(), $session_hash = '', $client_message_id = '', &$was_duplicate = null) {
        global $wpdb;
        $was_duplicate = false;
        $conversation_id = (int) $conversation_id;
        if ($conversation_id <= 0) return 0;
        $table = $wpdb->prefix . 'hc_ai_messages';
        $conversations = $wpdb->prefix . 'hc_ai_conversations';
        $safe_content = sanitize_textarea_field((string) $content);
        $client_message_id = ($role === 'user') ? sanitize_text_field((string)$client_message_id) : '';
        if ($client_message_id !== '' && !preg_match('/^[a-zA-Z0-9_-]{16,64}$/', $client_message_id)) $client_message_id = '';
        if ($client_message_id !== '') {
            $existing = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE conversation_id=%d AND role='user' AND client_message_id=%s LIMIT 1", $conversation_id, $client_message_id));
            if ($existing) { $was_duplicate = true; return $existing; }
        }
        // Serialize writers on the parent conversation row. Sequence allocation,
        // message insert, and counter update commit as one InnoDB transaction.
        if ($wpdb->query('START TRANSACTION') === false) return 0;
        $parent = $wpdb->get_row($wpdb->prepare("SELECT id,title,last_committed_sequence FROM {$conversations} WHERE id=%d FOR UPDATE", $conversation_id), ARRAY_A);
        if (!$parent) { $wpdb->query('ROLLBACK'); return 0; }
        $sequence = (int) $parent['last_committed_sequence'] + 1;
        $safe_sources = array();
        foreach (array_slice((array) $sources, 0, 8) as $source) {
            if (!is_array($source) || empty($source['title']) || empty($source['url']) || !self::is_public_knowledge_source_url($source['url'])) continue;
            $safe_sources[] = array(
                'title' => sanitize_text_field((string) $source['title']),
                'url' => esc_url_raw((string) $source['url']),
                'score' => isset($source['score']) && is_numeric($source['score']) ? round((float) $source['score'], 5) : null
            );
        }
        $insert_data = array(
            'conversation_id' => $conversation_id,
            'conversation_sequence' => $sequence,
            'role' => $role,
            'content' => $safe_content,
            'sources' => $safe_sources ? wp_json_encode($safe_sources) : null,
            'client_message_id' => $client_message_id !== '' ? $client_message_id : null,
            'created_at' => current_time('mysql')
        );
        $inserted = $wpdb->insert($table, $insert_data, array('%d','%d','%s','%s','%s','%s','%s'));
        $message_id = $inserted ? (int) $wpdb->insert_id : 0;
        if (!$message_id) {
            $wpdb->query('ROLLBACK');
            if ($client_message_id !== '') {
                $message_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE conversation_id=%d AND role='user' AND client_message_id=%s LIMIT 1", $conversation_id, $client_message_id));
                if ($message_id) { $was_duplicate = true; return $message_id; }
            }
            return 0;
        }
        $title = (string) $parent['title'];
        $new_title = ($role === 'user' && ($title === '' || $title === 'New conversation')) ? (wp_trim_words($safe_content, 9, '…') ?: 'New conversation') : $title;
        $updated = $wpdb->query($wpdb->prepare("UPDATE {$conversations} SET last_committed_sequence=%d,message_count=message_count+1,updated_at=%s,title=%s WHERE id=%d", $sequence, current_time('mysql'), $new_title, $conversation_id));
        if ($updated === false) { $wpdb->query('ROLLBACK'); return 0; }
        // The D1 mirror intent is committed atomically with the AI message and
        // parent sequence update; the actual Cloudflare request runs in cron.
        if (function_exists('hck_cf_live_enqueue_record')) {
            hck_cf_live_enqueue_record('hc_ai_message', $message_id);
            hck_cf_live_enqueue_record('hc_ai_conversation', $conversation_id);
        }
        if ($wpdb->query('COMMIT') === false) { $wpdb->query('ROLLBACK'); return 0; }
        if ($session_hash && class_exists('HC_Realtime') && $role === 'assistant') HC_Realtime::publish_ai_message_event($session_hash, $conversation_id, $message_id, $role);
        return $message_id;
    }

    public static function feedback() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'hc_ai_public')) {
            wp_send_json_error(array('message' => 'Please refresh and try again.'), 403);
        }
        $hash = self::session_hash(sanitize_text_field(wp_unslash($_POST['session_id'] ?? '')));
        $rating = sanitize_key(wp_unslash($_POST['rating'] ?? ''));
        if (!$hash || !in_array($rating, array('helpful','not_helpful'), true)) {
            wp_send_json_error(array('message' => 'Invalid feedback.'));
        }
        global $wpdb;
        $conversation_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}hc_ai_conversations WHERE session_hash=%s ORDER BY updated_at DESC,id DESC LIMIT 1",
            $hash
        ));
        if (!$conversation_id) wp_send_json_error(array('message' => 'Conversation not found. Please refresh and try again.'), 404);
        $question = sanitize_textarea_field(wp_unslash($_POST['question'] ?? ''));
        $answer = sanitize_textarea_field(wp_unslash($_POST['answer'] ?? ''));
        $sources_raw = sanitize_textarea_field(wp_unslash($_POST['source_urls'] ?? ''));
        $source_details_raw = wp_unslash($_POST['sources_json'] ?? '[]');
        $source_details_input = json_decode(is_string($source_details_raw) ? $source_details_raw : '[]', true);
        // Keep only validated HTTP(S) source URLs, capped to avoid oversized feedback payloads.
        $source_urls = array();
        $source_details = array();
        if (is_array($source_details_input)) {
            foreach (array_slice($source_details_input, 0, 8) as $source) {
                if (!is_array($source) || empty($source['url'])) continue;
                $url = esc_url_raw((string)$source['url']);
                if (!$url || !wp_http_validate_url($url) || !preg_match('#^https?://#i', $url)) continue;
                $source_details[] = array('title' => sanitize_text_field($source['title'] ?? 'Help article'), 'url' => $url, 'score' => isset($source['score']) && is_numeric($source['score']) ? round((float)$source['score'], 5) : null);
            }
        }
        foreach (array_slice(preg_split('/\r\n|\r|\n/', $sources_raw), 0, 8) as $url) {
            $url = esc_url_raw(trim($url));
            if ($url && wp_http_validate_url($url) && preg_match('#^https?://#i', $url)) $source_urls[] = $url;
        }
        $wpdb->insert($wpdb->prefix . 'hc_ai_feedback', array(
            'conversation_id' => $conversation_id,
            'session_hash' => $hash,
            'rating' => $rating,
            'comment' => sanitize_textarea_field(wp_unslash($_POST['comment'] ?? '')),
            'question' => mb_substr($question, 0, 1200),
            'answer' => mb_substr($answer, 0, 12000),
            'source_urls' => wp_json_encode(array_values(array_unique($source_urls))),
            'source_details' => wp_json_encode($source_details),
            'status' => 'new',
            'created_at' => current_time('mysql')
        ), array('%d','%s','%s','%s','%s','%s','%s','%s','%s'));
        if (!$wpdb->insert_id) wp_send_json_error(array('message' => 'Feedback could not be saved. Please try again.'), 500);
        wp_send_json_success(array('message' => 'Thank you for your feedback.'));
    }

    /** Admin-only workflow for triaging feedback and marking improvements. */
    public static function feedback_status() {
        if (!current_user_can('manage_options')) wp_die('You are not allowed to update AI feedback.', 403);
        $id = absint($_GET['id'] ?? 0);
        $status = sanitize_key(wp_unslash($_GET['status'] ?? ''));
        check_admin_referer('hc_ai_feedback_status_' . $id);
        if (!$id || !in_array($status, array('new','reviewed','improved'), true)) wp_die('Invalid feedback status.', 400);
        global $wpdb;
        $wpdb->update($wpdb->prefix . 'hc_ai_feedback', array('status' => $status), array('id' => $id), array('%s'), array('%d'));
        $redirect = wp_get_referer();
        if (!$redirect) $redirect = admin_url();
        wp_safe_redirect($redirect . '#hc-ai-feedback-review');
        exit;
    }
}
