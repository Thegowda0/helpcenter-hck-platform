<?php
/**
 * Published staff announcements for the isolated HelpCenter agent workspace.
 * Announcements are persisted and read per agent; the live channel is only a refresh hint.
 */
if (!defined('ABSPATH')) exit;

class HC_Agent_Announcements {
    const VERSION = '1.1.0';

    public static function register() {
        add_action('init', array(__CLASS__, 'install'), 32);
        add_action('wp_ajax_hc_agent_announcement_admin', array(__CLASS__, 'admin_action'));
        add_action('wp_ajax_hc_agent_announcement_feed', array(__CLASS__, 'agent_feed'));
        add_action('wp_ajax_hc_agent_announcement_read', array(__CLASS__, 'mark_read'));
        add_action('hc_agent_announcement_publish_scheduled', array(__CLASS__, 'publish_scheduled'), 10, 1);
    }

    private static function tables() {
        global $wpdb;
        return array(
            'announcements' => $wpdb->prefix . 'hc_agent_announcements',
            'reads' => $wpdb->prefix . 'hc_agent_announcement_reads',
        );
    }

    /**
     * Remove a deleted agent from selected audiences and read receipts.
     * created_by remains intact so published announcements keep their audit trail.
     */
    public static function cleanup_deleted_agent_account($user_id) {
        global $wpdb;
        $user_id=absint($user_id);
        if (!$user_id) return false;
        $tables=self::tables();

        foreach ($tables as $table_name) {
            $wpdb->last_error='';
            $found=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table_name)));
            if (!empty($wpdb->last_error)) {
                error_log('[HelpCenter Announcements] Could not verify storage during deleted-agent cleanup: '.$wpdb->last_error);
                return false;
            }
            if ($found!==$table_name) continue;

            if ($table_name===$tables['reads']) {
                $wpdb->last_error='';
                if ($wpdb->query($wpdb->prepare("DELETE FROM {$table_name} WHERE user_id=%d",$user_id))===false) {
                    error_log('[HelpCenter Announcements] Could not remove deleted-agent read receipts: '.$wpdb->last_error);
                    return false;
                }
                continue;
            }

            $wpdb->last_error='';
            $rows=$wpdb->get_results($wpdb->prepare(
                "SELECT id,recipient_ids FROM {$table_name}
                 WHERE audience='selected' AND recipient_ids LIKE %s ORDER BY id ASC",
                '%'.$user_id.'%'
            ));
            if ($rows===null && !empty($wpdb->last_error)) {
                error_log('[HelpCenter Announcements] Could not read selected recipients for deleted agent: '.$wpdb->last_error);
                return false;
            }
            foreach ((array)$rows as $row) {
                $ids=array_values(array_unique(array_filter(array_map(
                    'absint',preg_split('/[,;\\s]+/',(string)$row->recipient_ids)
                ))));
                if (!in_array($user_id,$ids,true)) continue;
                $remaining=array_values(array_diff($ids,array($user_id)));
                $clean=implode(',',$remaining);
                $saved=$wpdb->update($table_name,array(
                    'recipient_ids'=>$clean,
                    'updated_at'=>current_time('mysql')
                ),array('id'=>(int)$row->id,'audience'=>'selected'),array('%s','%s'),array('%d','%s'));
                if ($saved===false) {
                    error_log('[HelpCenter Announcements] Could not update selected recipients for deleted agent: '.$wpdb->last_error);
                    return false;
                }
                $wpdb->last_error='';
                $verified=$wpdb->get_var($wpdb->prepare("SELECT recipient_ids FROM {$table_name} WHERE id=%d",(int)$row->id));
                if (!empty($wpdb->last_error) || (string)$verified!==$clean) {
                    error_log('[HelpCenter Announcements] Selected-recipient cleanup could not be verified for announcement '.(int)$row->id.'.');
                    return false;
                }
            }
        }
        return true;
    }

    public static function install() {
        if (get_option('hc_agent_announcements_db_version') === self::VERSION) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $tables = self::tables();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$tables['announcements']} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(190) NOT NULL,
            message text NOT NULL,
            severity varchar(20) NOT NULL DEFAULT 'info',
            audience varchar(20) NOT NULL DEFAULT 'all',
            recipient_ids text NULL,
            manager_id bigint(20) unsigned NOT NULL DEFAULT 0,
            target_roles text NULL,
            link_url text NULL,
            published_at datetime NOT NULL,
            expires_at datetime NULL,
            status varchar(20) NOT NULL DEFAULT 'published',
            created_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status_published (status,published_at),
            KEY expires_at (expires_at),
            KEY manager_status (manager_id,status)
        ) {$charset};");
        dbDelta("CREATE TABLE {$tables['reads']} (
            announcement_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            read_at datetime NOT NULL,
            PRIMARY KEY  (announcement_id,user_id),
            KEY user_read (user_id,read_at)
        ) {$charset};");
        update_option('hc_agent_announcements_db_version', self::VERSION, false);
    }

    private static function request_guard() {
        if (!is_user_logged_in() || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message'=>'Your session expired. Refresh and try again.'),403);
        }
    }

    private static function admin_guard() {
        self::request_guard();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
    }

    private static function manager_can_publish($manager_id) {
        return class_exists('HC_Agent_Team_Management')
            && HC_Agent_Team_Management::actor_has_permission($manager_id,'team_announcements');
    }
        private static function agent_guard() {
        $user = wp_get_current_user();
        $allowed = $user && $user->exists()
            && class_exists('HC_Agent_Portal')
            && HC_Agent_Portal::user_has_helpcenter_access((int)$user->ID,false);
        if (!$allowed || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'] ?? '')), 'hc_agent_portal')) {
            wp_send_json_error(array('message' => 'Agent portal access required. Refresh and sign in again.'), 403);
        }
    }

    private static function recipient_ids($raw) {
        $ids = is_array($raw) ? $raw : preg_split('/[,;\s]+/', (string) $raw);
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        if (!$ids) return array();
        $users = get_users(array('include' => $ids, 'fields' => 'ID', 'number' => 500));
        return array_values(array_intersect($ids, array_map('absint', (array) $users)));
    }

    private static function visible_to($announcement, $user_id) {
        $user_id = absint($user_id);
        if (!$user_id) return false;
        if ($announcement->audience === 'all') return true;
        if ($announcement->audience === 'team') {
            if (!class_exists('HC_Agent_Team_Management')) return false;
            $manager_id = absint($announcement->manager_id ?? 0);
            if (!$manager_id) return false;
            if ($user_id === $manager_id) return true;
            return HC_Agent_Team_Management::get_agent_manager_id($user_id) === $manager_id;
        }
        if ($announcement->audience === 'roles') {
            $target_roles = array_filter(array_map('sanitize_key', preg_split('/[,;\s]+/', (string)($announcement->target_roles ?? ''))));
            $user = get_userdata($user_id);
            return $user && (bool)array_intersect($target_roles,(array)$user->roles);
        }
        if ($announcement->audience === 'selected') {
            $ids = array_filter(array_map('absint', preg_split('/[,;\s]+/', (string) $announcement->recipient_ids)));
            return in_array($user_id, $ids, true);
        }
        return false;
    }

    public static function admin_action() {
        self::request_guard();
        global $wpdb;
        $tables = self::tables();
        $task = sanitize_key(wp_unslash($_POST['task'] ?? 'list'));
        $actor_id = get_current_user_id();
        $is_admin = current_user_can('manage_options');
        $is_manager = self::manager_can_publish($actor_id);
        if (!$is_admin && !$is_manager) wp_send_json_error(array('message'=>'Announcement management permission required.'),403);

        if ($task === 'save' || $task === 'create' || $task === 'edit') {
            $id = absint($_POST['announcement_id'] ?? 0);
            $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
            $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
            $severity = sanitize_key(wp_unslash($_POST['severity'] ?? 'info'));
            $audience = sanitize_key(wp_unslash($_POST['audience'] ?? 'all'));
            $link = esc_url_raw(wp_unslash($_POST['link_url'] ?? ''));
            $allowed_audiences = array('all','selected','team','roles');
            if (!in_array($severity,array('info','important','urgent'),true)) $severity='info';
            if (!in_array($audience,$allowed_audiences,true)) $audience='all';
            $title_length = function_exists('mb_strlen')?mb_strlen($title):strlen($title);
            $message_length = function_exists('mb_strlen')?mb_strlen($message):strlen($message);
            if ($title==='' || $title_length>190 || $message==='' || $message_length>5000) {
                wp_send_json_error(array('message'=>'Enter a title and message (up to 5,000 characters).'),400);
            }
            $manager_id = 0;
            $recipients = array();
            $target_roles = array();
            if ($is_manager && !$is_admin) {
                if ($audience !== 'team') wp_send_json_error(array('message'=>'Managers may publish only to their own team.'),403);
                $manager_id = $actor_id;
            } else {
                if ($audience === 'team') {
                    $manager_id = absint($_POST['manager_id'] ?? 0);
                    $manager = get_userdata($manager_id);
                    if (!$manager || !in_array('hc_support_manager',(array)$manager->roles,true)) {
                        wp_send_json_error(array('message'=>'Select an active support manager/team.'),400);
                    }
                } elseif ($audience === 'selected') {
                    $recipients = self::recipient_ids(wp_unslash($_POST['recipient_ids'] ?? array()));
                    $staff = get_users(array('include'=>$recipients,'role__in'=>array('hc_support_agent','hc_support_manager'),'fields'=>'ID','number'=>500));
                    $recipients = array_values(array_intersect($recipients,array_map('absint',(array)$staff)));
                    if (!$recipients) wp_send_json_error(array('message'=>'Select at least one active support agent or manager.'),400);
                } elseif ($audience === 'roles') {
                    $raw_roles = wp_unslash($_POST['target_roles'] ?? array());
                    $raw_roles = is_array($raw_roles)?$raw_roles:array($raw_roles);
                    $target_roles = array_values(array_intersect(array('hc_support_agent','hc_support_manager'),array_unique(array_map('sanitize_key',$raw_roles))));
                    if (!$target_roles) wp_send_json_error(array('message'=>'Select at least one support role.'),400);
                }
            }

            $zone = function_exists('wp_timezone')?wp_timezone():new DateTimeZone('UTC');
            $now_timestamp = current_datetime()->getTimestamp();
            $publish_raw = sanitize_text_field(wp_unslash($_POST['publish_at'] ?? ''));
            $publish_timestamp = $publish_raw!=='' ? DateTimeImmutable::createFromFormat('Y-m-d\TH:i',$publish_raw,$zone) : false;
            if ($publish_raw!=='' && (!$publish_timestamp || $publish_timestamp->getTimestamp()<=$now_timestamp)) {
                wp_send_json_error(array('message'=>'Choose a future publication date and time, or leave it empty to publish immediately.'),400);
            }
            $expires_raw = sanitize_text_field(wp_unslash($_POST['expires_at'] ?? ''));
            $expires_timestamp = $expires_raw!=='' ? DateTimeImmutable::createFromFormat('Y-m-d\TH:i',$expires_raw,$zone) : false;
            if ($expires_raw!=='' && (!$expires_timestamp || $expires_timestamp->getTimestamp()<=$now_timestamp)) {
                wp_send_json_error(array('message'=>'The expiry must be a future date and time.'),400);
            }
            if ($publish_timestamp && $expires_timestamp && $expires_timestamp->getTimestamp()<=$publish_timestamp->getTimestamp()) {
                wp_send_json_error(array('message'=>'Expiry must be later than the scheduled publication time.'),400);
            }
            $published_at = $publish_timestamp ? $publish_timestamp->format('Y-m-d H:i:s') : current_time('mysql');
            $expires = $expires_timestamp ? $expires_timestamp->format('Y-m-d H:i:s') : null;
            $status = $publish_timestamp ? 'scheduled' : 'published';

            $existing = null;
            if ($id) {
                $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tables['announcements']} WHERE id=%d",$id));
                if (!$existing) wp_send_json_error(array('message'=>'Announcement not found.'),404);
                if (!$is_admin && ((int)$existing->manager_id!==$actor_id || $existing->audience!=='team')) {
                    wp_send_json_error(array('message'=>'You may edit only announcements published to your own team.'),403);
                }
                if ($is_manager && !$is_admin && $audience!=='team') wp_send_json_error(array('message'=>'Managers may publish only to their own team.'),403);
                if ($is_manager && !$is_admin) $manager_id=$actor_id;
            }

            $data = array(
                'title'=>$title,
                'message'=>$message,
                'severity'=>$severity,
                'audience'=>$audience,
                'recipient_ids'=>$audience==='selected'?implode(',',$recipients):'',
                'manager_id'=>$manager_id,
                'target_roles'=>$audience==='roles'?implode(',',$target_roles):'',
                'link_url'=>$link,
                'published_at'=>$published_at,
                'expires_at'=>$expires,
                'status'=>$status,
                'updated_at'=>current_time('mysql'),
            );
            if ($id) {
                $saved = $wpdb->update($tables['announcements'],$data,array('id'=>$id));
            } else {
                $data['created_by']=$actor_id;
                $data['created_at']=current_time('mysql');
                $saved = $wpdb->insert($tables['announcements'],$data);
                $id = (int)$wpdb->insert_id;
            }
            if ($saved===false || (!$id && !$saved)) wp_send_json_error(array('message'=>'The announcement could not be saved. '.$wpdb->last_error),500);

            wp_clear_scheduled_hook('hc_agent_announcement_publish_scheduled',array($id));
            if ($status==='scheduled') {
                $schedule_timestamp = $publish_timestamp->getTimestamp();
                if (!wp_schedule_single_event($schedule_timestamp,'hc_agent_announcement_publish_scheduled',array($id))) {
                    wp_send_json_error(array('message'=>'The announcement was saved, but its scheduled publication could not be registered. Retry the save.'),503);
                }
            } else {
                self::publish_hint($id,$audience);
            }
            wp_send_json_success(array('message'=>$status==='scheduled'?'Announcement scheduled.':'Announcement published to its selected audience.','id'=>$id,'status'=>$status));
        }

        if ($task === 'archive') {
            $id = absint($_POST['announcement_id'] ?? 0);
            if (!$id) wp_send_json_error(array('message'=>'Announcement not found.'),404);
            $existing = $wpdb->get_row($wpdb->prepare("SELECT id,manager_id,audience FROM {$tables['announcements']} WHERE id=%d",$id));
            if (!$existing) wp_send_json_error(array('message'=>'Announcement not found.'),404);
            if (!$is_admin && ((int)$existing->manager_id!==$actor_id || $existing->audience!=='team')) wp_send_json_error(array('message'=>'You may archive only your own team announcements.'),403);
            $updated = $wpdb->update($tables['announcements'],array('status'=>'archived','updated_at'=>current_time('mysql')),array('id'=>$id),array('%s','%s'),array('%d'));
            wp_clear_scheduled_hook('hc_agent_announcement_publish_scheduled',array($id));
            if ($updated===false) wp_send_json_error(array('message'=>'The announcement could not be archived.'),500);
            wp_send_json_success(array('message'=>'Announcement archived.'));
        }

        if ($task !== 'list') wp_send_json_error(array('message'=>'Unknown announcement action.'),400);
        if ($is_admin) {
            $rows = $wpdb->get_results("SELECT a.*, (SELECT COUNT(*) FROM {$tables['reads']} r WHERE r.announcement_id=a.id) AS read_count FROM {$tables['announcements']} a ORDER BY a.published_at DESC LIMIT 80");
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT a.*, (SELECT COUNT(*) FROM {$tables['reads']} r WHERE r.announcement_id=a.id) AS read_count
                 FROM {$tables['announcements']} a
                 WHERE a.manager_id=%d AND a.audience='team'
                 ORDER BY a.published_at DESC LIMIT 80",
                $actor_id
            ));
        }
        $out = array();
        foreach ((array)$rows as $row) {
            $recipients = 0;
            if ($row->audience==='all') {
                $recipients = count(get_users(array('role__in'=>array('hc_support_agent','hc_support_manager'),'fields'=>'ID','number'=>1000)));
            } elseif ($row->audience==='team' && class_exists('HC_Agent_Team_Management')) {
                $recipients = count(HC_Agent_Team_Management::agents_for_manager((int)$row->manager_id))+1;
            } elseif ($row->audience==='selected') {
                $recipients = count(array_filter(array_map('absint',preg_split('/[,;\s]+/',(string)$row->recipient_ids))));
            } elseif ($row->audience==='roles') {
                $target_roles = array_filter(array_map('sanitize_key',preg_split('/[,;\s]+/',(string)$row->target_roles)));
                $recipients = $target_roles ? count(get_users(array('role__in'=>$target_roles,'fields'=>'ID','number'=>1000))) : 0;
            }
            $out[] = array(
                'id'=>(int)$row->id,
                'title'=>(string)$row->title,
                'message'=>(string)$row->message,
                'severity'=>(string)$row->severity,
                'audience'=>(string)$row->audience,
                'manager_id'=>(int)($row->manager_id??0),
                'recipient_ids'=>array_values(array_filter(array_map('absint',preg_split('/[,;\\s]+/',(string)$row->recipient_ids)))),
                'target_roles'=>array_values(array_filter(array_map('sanitize_key',preg_split('/[,;\\s]+/',(string)($row->target_roles??''))))),
                'published_at'=>(string)$row->published_at,
                'expires_at'=>(string)($row->expires_at??''),
                'status'=>(string)$row->status,
                'read_count'=>(int)$row->read_count,
                'recipient_count'=>$recipients,
                'can_edit'=>$is_admin || (int)($row->manager_id??0)===$actor_id,
                'created_by'=>(int)$row->created_by,
                'link_url'=>(string)$row->link_url,
            );
        }
        wp_send_json_success(array('announcements'=>$out));
    }

    public static function publish_hint($announcement_id, $audience = '') {
        if (class_exists('HC_Realtime') && method_exists('HC_Realtime','publish_staff_event')) {
            HC_Realtime::publish_staff_event('agent.announcement',array(
                'announcement_id'=>absint($announcement_id),
                'audience'=>sanitize_key($audience),
            ));
        }
    }

    public static function publish_scheduled($announcement_id) {
        global $wpdb;
        $tables = self::tables();
        $id = absint($announcement_id);
        if (!$id) return;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id,audience,published_at,status FROM {$tables['announcements']} WHERE id=%d",
            $id
        ));
        if (!$row || $row->status!=='scheduled') return;
        $zone=function_exists('wp_timezone')?wp_timezone():new DateTimeZone('UTC');
        $publish_at=DateTimeImmutable::createFromFormat('Y-m-d H:i:s',(string)$row->published_at,$zone);
        if (!$publish_at) {
            error_log('[HelpCenter announcements] Invalid scheduled publication timestamp for announcement #'.$id.'.');
            return;
        }
        if ($publish_at->getTimestamp() > current_datetime()->getTimestamp()) {
            wp_schedule_single_event($publish_at->getTimestamp(),'hc_agent_announcement_publish_scheduled',array($id));
            return;
        }
        $updated = $wpdb->update($tables['announcements'],array('status'=>'published','updated_at'=>current_time('mysql')),array('id'=>$id,'status'=>'scheduled'),array('%s','%s'),array('%d','%s'));
        if ($updated===false || $updated===0) return;
        self::publish_hint($id,(string)$row->audience);
    }

    public static function agent_feed() {
        self::agent_guard();
        global $wpdb;
        $tables = self::tables();
        $uid = get_current_user_id();
        $now = current_time('mysql');
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT a.*, r.read_at FROM {$tables['announcements']} a
             LEFT JOIN {$tables['reads']} r ON r.announcement_id=a.id AND r.user_id=%d
             WHERE a.status='published' AND (a.expires_at IS NULL OR a.expires_at>%s)
             ORDER BY a.published_at DESC LIMIT 40",
            $uid, $now
        ));
        $out = array();
        foreach ((array) $rows as $row) {
            if (!self::visible_to($row, $uid)) continue;
            $out[] = array(
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'message' => (string) $row->message,
                'severity' => (string) $row->severity,
                'link_url' => (string) $row->link_url,
                'published_at' => (string) $row->published_at,
                'is_read' => !empty($row->read_at),
            );
        }
        wp_send_json_success(array('announcements' => $out));
    }

    public static function mark_read() {
        self::agent_guard();
        global $wpdb;
        $tables = self::tables();
        $id = absint($_POST['announcement_id'] ?? 0);
        if (!$id) wp_send_json_error(array('message' => 'Announcement not found.'), 404);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tables['announcements']} WHERE id=%d AND status='published' AND (expires_at IS NULL OR expires_at>%s)",
            $id, current_time('mysql')
        ));
        if (!$row || !self::visible_to($row, get_current_user_id())) {
            wp_send_json_error(array('message' => 'This announcement is not available to your account.'), 404);
        }
        $wpdb->replace($tables['reads'], array(
            'announcement_id' => $id,
            'user_id' => get_current_user_id(),
            'read_at' => current_time('mysql'),
        ), array('%d','%d','%s'));
        wp_send_json_success(array('message' => 'Marked as read.'));
    }

    public static function render_agent_announcement_panel($user_id) {
        global $wpdb;
        $user_id=absint($user_id);
        if (!$user_id || get_current_user_id()!==$user_id) return;
        $tables=self::tables();
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT a.*,
                EXISTS(SELECT 1 FROM {$tables['reads']} r WHERE r.announcement_id=a.id AND r.user_id=%d) AS is_read
             FROM {$tables['announcements']} a
             WHERE a.status='published'
               AND (a.published_at IS NULL OR a.published_at<=%s)
               AND (a.expires_at IS NULL OR a.expires_at='' OR a.expires_at>%s)
             ORDER BY a.published_at DESC,a.id DESC LIMIT 100",
            $user_id,current_time('mysql'),current_time('mysql')
        ));
        $visible=array();
        foreach((array)$rows as $row) if(self::visible_to($row,$user_id)) $visible[]=$row;
        $unread=0;
        foreach($visible as $row) if(empty($row->is_read)) $unread++;
        ?>
        <section class="hc-agent-profile-card hc-agent-announcement-feed" id="hc-agent-announcement-feed">
            <header><div><span class="eyebrow">STAFF UPDATES</span><h4>Announcements <span class="hc-agent-announcement-unread-count" data-unread-count><?php echo (int)$unread; ?> unread</span></h4><p>Updates addressed to you or your assigned team.</p></div><i class="fa-solid fa-bullhorn"></i></header>
            <div class="hc-agent-announcement-feed-list">
                <?php if(!$visible): ?><p>No announcements for you yet.</p><?php else: foreach($visible as $announcement): $is_read=!empty($announcement->is_read); ?>
                    <article class="<?php echo $is_read?'is-read':'is-unread'; ?>" data-announcement="<?php echo (int)$announcement->id; ?>">
                        <div class="hc-agent-announcement-feed-title"><strong><?php echo esc_html((string)$announcement->title); ?></strong><span class="hc-agent-announcement-priority is-<?php echo esc_attr($announcement->severity); ?>"><?php echo esc_html(strtoupper((string)$announcement->severity)); ?></span></div>
                        <p><?php echo nl2br(esc_html((string)$announcement->message)); ?></p>
                        <?php if(!empty($announcement->link_url)): ?><a href="<?php echo esc_url($announcement->link_url); ?>" target="_blank" rel="noopener noreferrer">Open related link <i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endif; ?>
                        <footer><small><?php echo esc_html((string)$announcement->published_at); ?></small><?php if(!$is_read): ?><button type="button" class="button button-small" data-mark-read="<?php echo (int)$announcement->id; ?>">Mark as read</button><?php else: ?><span class="hc-agent-announcement-read-state"><i class="fa-solid fa-check"></i> Read</span><?php endif; ?></footer>
                    </article>
                <?php endforeach; endif; ?>
            </div>
            <style>
            #hc-agent-announcement-feed{margin-top:14px}
            #hc-agent-announcement-feed>header{display:flex;justify-content:space-between;gap:10px}
            #hc-agent-announcement-feed>header>div{min-width:0}
            #hc-agent-announcement-feed>header p{margin:4px 0;color:#8b97a8;font-size:9px}
            #hc-agent-announcement-feed>header>i{color:#6e66c1}
            #hc-agent-announcement-feed .hc-agent-announcement-unread-count{display:inline-flex;vertical-align:middle;margin-left:5px;padding:3px 6px;border-radius:20px;background:#f0efff;color:#5146bd;font-size:8px;font-weight:800}
            #hc-agent-announcement-feed .hc-agent-announcement-feed-list{display:grid;gap:8px;margin-top:11px}
            #hc-agent-announcement-feed article{padding:10px;border:1px solid #e9edf3;border-radius:9px;background:#fff}
            #hc-agent-announcement-feed article.is-unread{border-color:#dcd9f5;background:#fbfaff}
            #hc-agent-announcement-feed .hc-agent-announcement-feed-title{display:flex;justify-content:space-between;gap:8px}
            #hc-agent-announcement-feed .hc-agent-announcement-feed-title strong{color:#35445d;font-size:10px}
            #hc-agent-announcement-feed .hc-agent-announcement-priority{padding:3px 6px;border-radius:20px;background:#eef1f6;color:#758198;font-size:7px;font-weight:800}
            #hc-agent-announcement-feed .hc-agent-announcement-priority.is-urgent{background:#fff0ed;color:#ba5142}
            #hc-agent-announcement-feed .hc-agent-announcement-priority.is-important{background:#fff7e8;color:#9d7135}
            #hc-agent-announcement-feed article p{margin:6px 0;color:#65738a;font-size:9px;line-height:1.55;white-space:pre-wrap}
            #hc-agent-announcement-feed article>a{color:#5146bd;font-size:8px;text-decoration:none}
            #hc-agent-announcement-feed article footer{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px}
            #hc-agent-announcement-feed article footer small{color:#9aa4b2;font-size:8px}
            #hc-agent-announcement-feed .hc-agent-announcement-read-state{color:#27916d;font-size:8px;font-weight:800}
            #hc-agent-announcement-feed [data-mark-read]{min-height:26px;padding:3px 7px;font-size:8px}
            </style>
            <script id="hc-agent-announcement-feed-client">
            (function(){
                var root=document.getElementById('hc-agent-announcement-feed');if(!root||root.dataset.bound==='1')return;root.dataset.bound='1';
                var nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>,ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
                function updateCount(){var count=root.querySelectorAll('article.is-unread').length,badge=root.querySelector('[data-unread-count]');if(badge)badge.textContent=count+' unread';}
                root.querySelectorAll('[data-mark-read]').forEach(function(button){
                    button.addEventListener('click',function(){
                        button.disabled=true;
                        var fd=new FormData();fd.append('action','hc_agent_announcement_read');fd.append('nonce',nonce);fd.append('announcement_id',button.dataset.markRead);
                        fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()}).then(function(result){
                            if(!result.success)throw new Error(result.data&&result.data.message||'Read receipt could not be saved');
                            var row=button.closest('article');row.classList.remove('is-unread');row.classList.add('is-read');
                            var state=document.createElement('span');state.className='hc-agent-announcement-read-state';state.textContent='Read';button.replaceWith(state);updateCount();
                        }).catch(function(error){button.disabled=false;if(typeof window.hcOpsToast==='function')window.hcOpsToast(error.message||'Read receipt could not be saved','error')});
                    });
                });
            })();
            </script>
        </section>
        <?php
    }

    public static function render_manager_panel($manager_id) {
        $manager_id = absint($manager_id);
        if (!$manager_id || get_current_user_id() !== $manager_id || !self::manager_can_publish($manager_id)) return;
        ?>
        <section class="hc-agent-profile-card hc-manager-announcement-studio" id="hc-manager-announcements">
            <header><div><span class="eyebrow">TEAM COMMUNICATION</span><h4>Team announcements</h4><p>Publish updates only to agents assigned to your team. Administrators can see and audit your posts.</p></div><i class="fa-solid fa-bullhorn"></i></header>
            <form class="hc-manager-announcement-form" id="hc-manager-announcement-form">
                <input type="hidden" name="announcement_id" value="">
                <input type="hidden" name="audience" value="team">
                <label>Title<input name="title" maxlength="190" required placeholder="e.g. Weekend support handover"></label>
                <div class="hc-manager-announcement-row">
                    <label>Priority<select name="severity"><option value="info">Information</option><option value="important">Important</option><option value="urgent">Urgent</option></select></label>
                    <label>Optional link<input type="url" name="link_url" placeholder="https://…"></label>
                </div>
                <label>Message<textarea name="message" rows="4" maxlength="5000" required placeholder="Write an announcement for your team…"></textarea></label>
                <div class="hc-manager-announcement-row">
                    <label>Publish at (optional)<input type="datetime-local" name="publish_at"><small>Leave empty to publish immediately.</small></label>
                    <label>Auto-expire (optional)<input type="datetime-local" name="expires_at"></label>
                </div>
                <div class="hc-manager-announcement-actions"><span id="hc-manager-announcement-status" role="status" aria-live="polite">Each team member receives an individual read receipt.</span><button type="button" class="button" id="hc-manager-announcement-cancel" hidden>Cancel edit</button><button type="submit" class="button button-primary" id="hc-manager-announcement-submit">Publish to my team</button></div>
            </form>
            <div class="hc-manager-announcement-list-head"><strong>My team's announcements</strong><button type="button" class="button" id="hc-manager-announcement-refresh">Refresh</button></div>
            <div id="hc-manager-announcement-list" aria-live="polite"><p>Loading team announcements…</p></div>
        </section>
        <style>
        .hc-manager-announcement-studio{margin-top:15px}
        .hc-manager-announcement-studio>header{display:flex;align-items:flex-start;justify-content:space-between;gap:10px}
        .hc-manager-announcement-studio>header>div{min-width:0}
        .hc-manager-announcement-studio>header p{margin:4px 0;color:#8793a5;font-size:10px;line-height:1.55}
        .hc-manager-announcement-studio>header>i{color:#736bc8;font-size:15px}
        .hc-manager-announcement-form{display:grid;gap:10px;margin-top:13px;padding:13px;border:1px solid #e7e9f2;border-radius:11px;background:#fbfcff}
        .hc-manager-announcement-form label{display:grid;gap:5px;color:#5b6980;font-size:10px;font-weight:800}
        .hc-manager-announcement-form input,.hc-manager-announcement-form select,.hc-manager-announcement-form textarea{width:100%;min-width:0;min-height:36px;padding:8px 10px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#2e3d54;font-size:10px}
        .hc-manager-announcement-form textarea{resize:vertical;line-height:1.55}
        .hc-manager-announcement-form small{color:#99a3b2;font-size:8px;font-weight:500}
        .hc-manager-announcement-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
        .hc-manager-announcement-actions{display:flex;align-items:center;justify-content:flex-end;gap:7px;flex-wrap:wrap}
        .hc-manager-announcement-actions span{flex:1;min-width:170px;color:#8a95a6;font-size:9px;line-height:1.45}
        .hc-manager-announcement-list-head{display:flex;align-items:center;justify-content:space-between;gap:9px;margin:15px 0 7px}
        .hc-manager-announcement-list-head strong{font-size:10px;color:#45536a}
        .hc-manager-announcement-list{display:grid;gap:7px}
        .hc-manager-announcement-item{display:flex;align-items:flex-start;gap:8px;padding:10px;border:1px solid #e9edf3;border-radius:9px;background:#fff}
        .hc-manager-announcement-item>div{min-width:0;flex:1}
        .hc-manager-announcement-item strong{font-size:10px;color:#304057}
        .hc-manager-announcement-item p{margin:4px 0;color:#7c899e;font-size:9px;line-height:1.5;white-space:pre-wrap}
        .hc-manager-announcement-item small{color:#9aa4b2;font-size:8px}
        .hc-manager-announcement-item button{flex:0 0 auto}
        @media(max-width:480px){.hc-manager-announcement-row{grid-template-columns:1fr}.hc-manager-announcement-actions{align-items:stretch;flex-direction:column}.hc-manager-announcement-actions span{min-width:0}}
        </style>
        <script id="hc-manager-announcement-client">
        (function(){
            var root=document.getElementById('hc-manager-announcements');if(!root||root.dataset.bound==='1')return;root.dataset.bound='1';
            var form=root.querySelector('#hc-manager-announcement-form'),list=root.querySelector('#hc-manager-announcement-list'),status=root.querySelector('#hc-manager-announcement-status'),submit=root.querySelector('#hc-manager-announcement-submit'),cancel=root.querySelector('#hc-manager-announcement-cancel');
            var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
            function request(task,data){var fd=new FormData();fd.append('action','hc_agent_announcement_admin');fd.append('nonce',nonce);fd.append('task',task);Object.keys(data||{}).forEach(function(k){if(Array.isArray(data[k]))data[k].forEach(function(v){fd.append(k+'[]',v)});else fd.append(k,data[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
            function node(tag,cls,value){var n=document.createElement(tag);if(cls)n.className=cls;if(value!==undefined)n.textContent=value;return n}
            function reset(){form.reset();form.querySelector('[name=announcement_id]').value='';submit.textContent='Publish to my team';cancel.hidden=true}
            function edit(a){form.querySelector('[name=announcement_id]').value=a.id;['title','message','severity','link_url','expires_at'].forEach(function(k){var f=form.querySelector('[name="'+k+'"]');if(f)f.value=a[k]||''});var publish=form.querySelector('[name=publish_at]');if(publish)publish.value=a.status==='scheduled'?(a.published_at||'').replace(' ','T').slice(0,16):'';submit.textContent='Save changes';cancel.hidden=false;form.scrollIntoView({behavior:'smooth',block:'start'});form.querySelector('[name=title]').focus()}
            function load(){request('list',{}).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Could not load announcements');list.innerHTML='';var rows=r.data.announcements||[];if(!rows.length){list.appendChild(node('p','','No team announcements yet.'));return;}rows.forEach(function(a){var row=node('article','hc-manager-announcement-item'),body=node('div'),title=node('strong','',a.title),message=node('p','',a.message),meta=node('small','',a.severity.toUpperCase()+' · '+a.read_count+'/'+a.recipient_count+' read · '+a.published_at+' · '+a.status);body.append(title,message,meta);row.appendChild(body);if(a.can_edit){var editButton=node('button','button','Edit');editButton.type='button';editButton.addEventListener('click',function(){edit(a)});row.appendChild(editButton);if(a.status!=='archived'){var archive=node('button','button','Archive');archive.type='button';archive.addEventListener('click',function(){if(!window.confirm('Archive this team announcement?'))return;archive.disabled=true;request('archive',{announcement_id:a.id}).then(function(x){if(!x.success)throw new Error(x.data&&x.data.message||'Archive failed');load()}).catch(function(e){status.textContent=e.message;archive.disabled=false})});row.appendChild(archive)}}list.appendChild(row)});}).catch(function(e){list.textContent=e.message||'Could not load team announcements'})}
            form.addEventListener('submit',function(e){e.preventDefault();submit.disabled=true;status.textContent='Saving team announcement…';var d=new FormData(form),payload={announcement_id:d.get('announcement_id'),title:d.get('title'),message:d.get('message'),severity:d.get('severity'),audience:'team',link_url:d.get('link_url'),publish_at:d.get('publish_at'),expires_at:d.get('expires_at')};request('save',payload).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Save failed');status.textContent=r.data.message;reset();load()}).catch(function(e){status.textContent=e.message||'Could not save team announcement'}).finally(function(){submit.disabled=false})});
            cancel.addEventListener('click',reset);root.querySelector('#hc-manager-announcement-refresh').addEventListener('click',load);load();
        })();
        </script>
        <?php
    }

    public static function render_admin_panel() {
        if (!current_user_can('manage_options')) return;
        $users = get_users(array(
            'role__in' => array('hc_support_agent', 'hc_support_manager'),
            'orderby' => 'display_name',
            'order' => 'ASC',
            'number' => 500,
        ));
        $managers = get_users(array('role'=>'hc_support_manager','orderby'=>'display_name','order'=>'ASC','number'=>500));
        ?>
        <section class="hc-agents-card hc-announcement-studio" id="hc-agent-announcements">
            <div class="hc-agents-card-head">
                <div><span class="hc-agents-kicker">TEAM COMMUNICATION</span><h2>Agent announcements</h2><p>Publish operational notices, release updates and planned maintenance messages to the agent workspace.</p></div>
                <span class="hc-agents-head-icon"><i class="fa-solid fa-bullhorn"></i></span>
            </div>
            <form id="hc-announcement-form" class="hc-announcement-form">
                <input type="hidden" name="announcement_id" value="">
                <div class="hc-announcement-fields">
                    <label>Announcement title<input name="title" maxlength="190" required placeholder="e.g. New support workflow is live"></label>
                    <label>Priority<select name="severity"><option value="info">Information</option><option value="important">Important</option><option value="urgent">Urgent</option></select></label>
                    <label>Audience<select name="audience" id="hc-announcement-audience"><option value="all">All support staff</option><option value="selected">Selected individuals</option><option value="team">One manager's team</option><option value="roles">Selected roles</option></select></label>
                    <label>Optional link<input type="url" name="link_url" placeholder="https://…"></label>
                    <label>Publish at (optional)<input type="datetime-local" name="publish_at"><small>Leave empty to publish immediately.</small></label>
                    <label>Auto-expire (optional)<input type="datetime-local" name="expires_at"></label>
                    <label class="hc-announcement-message">Message<textarea name="message" rows="4" maxlength="5000" required placeholder="Write the announcement for your team…"></textarea></label>
                </div>
                <div class="hc-announcement-recipient-box" id="hc-announcement-team" hidden>
                    <strong>Choose a manager/team</strong>
                    <select name="manager_id"><?php foreach($managers as $manager): ?><option value="<?php echo (int)$manager->ID; ?>"><?php echo esc_html($manager->display_name?:$manager->user_login); ?></option><?php endforeach; ?></select>
                </div>
                <div class="hc-announcement-recipient-box" id="hc-announcement-roles" hidden>
                    <strong>Choose support roles</strong>
                    <div class="hc-announcement-recipient-grid">
                        <label><input type="checkbox" name="target_roles[]" value="hc_support_agent"><span>Support agents</span><small>Agents</small></label>
                        <label><input type="checkbox" name="target_roles[]" value="hc_support_manager"><span>Support managers</span><small>Managers</small></label>
                    </div>
                </div>
                <div class="hc-announcement-recipient-box" id="hc-announcement-recipients" hidden>
                    <strong>Choose recipients</strong>
                    <div class="hc-announcement-recipient-grid">
                    <?php foreach ($users as $agent): ?>
                        <label><input type="checkbox" name="recipient_ids[]" value="<?php echo (int) $agent->ID; ?>"><span><?php echo esc_html($agent->display_name ?: $agent->user_login); ?></span><small><?php echo esc_html(in_array('hc_support_manager', (array) $agent->roles, true) ? 'Manager' : 'Support agent'); ?></small></label>
                    <?php endforeach; ?>
                    </div>
                </div>
                <div class="hc-announcement-form-foot"><span id="hc-announcement-status" role="status" aria-live="polite">Announcements are delivered only to their selected audience and retain individual read receipts.</span><span class="hc-announcement-edit-actions"><button type="button" class="button" id="hc-announcement-cancel-edit" hidden>Cancel edit</button><button type="submit" class="button button-primary" id="hc-announcement-submit"><i class="fa-solid fa-paper-plane"></i> Publish announcement</button></span></div>
            </form>
            <div class="hc-announcement-admin-list"><div class="hc-announcement-list-head"><strong>Recent announcements</strong><button type="button" class="button" id="hc-announcement-refresh"><i class="fa-solid fa-rotate"></i> Refresh</button></div><div id="hc-announcement-list" aria-live="polite"><p class="description">Loading announcements…</p></div></div>
        </section>
        <style>
        #hc-agents-admin .hc-announcement-studio{margin:0 0 18px}
        #hc-agents-admin .hc-announcement-form{display:grid;gap:14px}
        #hc-agents-admin .hc-announcement-fields{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(140px,.7fr) minmax(180px,.8fr);gap:12px}
        #hc-agents-admin .hc-announcement-fields label{display:grid;gap:6px;font-size:11px;font-weight:750;color:#44516a;min-width:0}
        #hc-agents-admin .hc-announcement-fields input,#hc-agents-admin .hc-announcement-fields select,#hc-agents-admin .hc-announcement-fields textarea{width:100%;min-width:0;min-height:40px;border:1px solid #dfe5ef;border-radius:9px;padding:9px 11px;background:#fff;color:#253149}
        #hc-agents-admin .hc-announcement-fields .hc-announcement-message{grid-column:1/-1}
        #hc-agents-admin .hc-announcement-fields textarea{min-height:105px;resize:vertical}
        #hc-agents-admin .hc-announcement-recipient-box{padding:13px;border:1px solid #e4e8f1;border-radius:11px;background:#f9faff}
        #hc-agents-admin .hc-announcement-recipient-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:10px}
        #hc-agents-admin .hc-announcement-recipient-grid label{display:grid;grid-template-columns:18px minmax(0,1fr) auto;align-items:center;gap:7px;padding:9px;border:1px solid #e5e9f2;border-radius:8px;background:#fff;font-size:11px}
        #hc-agents-admin .hc-announcement-recipient-grid label input{width:15px;min-height:15px;margin:0}
        #hc-agents-admin .hc-announcement-recipient-grid small{color:#7b879c}
        #hc-agents-admin .hc-announcement-form-foot,.hc-announcement-list-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
        #hc-agents-admin .hc-announcement-form-foot span{color:#7c879b;font-size:11px}
        #hc-agents-admin .hc-announcement-admin-list{margin-top:18px;padding-top:15px;border-top:1px solid #edf0f5}
        #hc-agents-admin .hc-announcement-list-head{margin-bottom:9px}
        #hc-agents-admin .hc-announcement-admin-item{display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-bottom:1px solid #edf0f5}
        #hc-agents-admin .hc-announcement-admin-item>div{min-width:0;flex:1}
        #hc-agents-admin .hc-announcement-admin-item strong{display:block;font-size:12px;color:#29364d}
        #hc-agents-admin .hc-announcement-admin-item p{margin:3px 0;color:#758198;white-space:pre-wrap;overflow-wrap:anywhere}
        #hc-agents-admin .hc-announcement-admin-item small{color:#8b95a6}
        #hc-agents-admin .hc-announcement-admin-item button{flex:0 0 auto}
        @media(max-width:850px){#hc-agents-admin .hc-announcement-fields{grid-template-columns:1fr 1fr}#hc-agents-admin .hc-announcement-recipient-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:520px){#hc-agents-admin .hc-announcement-fields,#hc-agents-admin .hc-announcement-recipient-grid{grid-template-columns:1fr}#hc-agents-admin .hc-announcement-fields .hc-announcement-message{grid-column:auto}}
        </style>
        <script id="hc-agent-announcement-admin-v275">
        (function(){
            var root=document.getElementById('hc-agents-admin');if(!root)return;
            var form=root.querySelector('#hc-announcement-form'),list=root.querySelector('#hc-announcement-list'),status=root.querySelector('#hc-announcement-status');
            var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
            var audience=root.querySelector('#hc-announcement-audience'),recipients=root.querySelector('#hc-announcement-recipients'),team=root.querySelector('#hc-announcement-team'),roles=root.querySelector('#hc-announcement-roles');
            var submit=root.querySelector('#hc-announcement-submit'),cancel=root.querySelector('#hc-announcement-cancel-edit');
            function request(task,data){var fd=new FormData();fd.append('action','hc_agent_announcement_admin');fd.append('nonce',nonce);fd.append('task',task);Object.keys(data||{}).forEach(function(k){if(Array.isArray(data[k]))data[k].forEach(function(v){fd.append(k+'[]',v)});else fd.append(k,data[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
            function el(tag,cls,value){var n=document.createElement(tag);if(cls)n.className=cls;if(value!==undefined)n.textContent=value;return n}
            function syncAudience(){
                if(recipients)recipients.hidden=!audience||audience.value!=='selected';
                if(team)team.hidden=!audience||audience.value!=='team';
                if(roles)roles.hidden=!audience||audience.value!=='roles';
            }
            function resetEditor(){
                if(!form)return;form.reset();form.querySelector('[name=announcement_id]').value='';
                if(submit){submit.innerHTML='<i class="fa-solid fa-paper-plane"></i> Publish announcement'}
                if(cancel)cancel.hidden=true;syncAudience();
            }
            function editAnnouncement(a){
                form.querySelector('[name=announcement_id]').value=a.id;
                ['title','message','severity','audience','link_url','expires_at'].forEach(function(k){var field=form.querySelector('[name="'+k+'"]');if(field)field.value=a[k]||''});
                var publish=form.querySelector('[name=publish_at]');if(publish)publish.value=a.status==='scheduled'?(a.published_at||'').replace(' ','T').slice(0,16):'';
                var manager=form.querySelector('[name=manager_id]');if(manager)manager.value=String(a.manager_id||'');
                form.querySelectorAll('[name="recipient_ids[]"]').forEach(function(input){input.checked=(a.recipient_ids||[]).map(String).includes(input.value)});
                form.querySelectorAll('[name="target_roles[]"]').forEach(function(input){input.checked=(a.target_roles||[]).includes(input.value)});
                syncAudience();if(submit)submit.innerHTML='<i class="fa-solid fa-floppy-disk"></i> Save changes';if(cancel)cancel.hidden=false;
                form.scrollIntoView({behavior:'smooth',block:'start'});
                form.querySelector('[name=title]').focus();
            }
            function load(){
                request('list',{}).then(function(r){
                    if(!r.success)throw new Error(r.data&&r.data.message||'Could not load announcements');
                    list.innerHTML='';var rows=r.data.announcements||[];
                    if(!rows.length){list.appendChild(el('p','description','No announcements found.'));return;}
                    rows.forEach(function(a){
                        var row=el('article','hc-announcement-admin-item'),body=el('div'),title=el('strong','',a.title),message=el('p','',a.message);
                        var meta=el('small','',a.severity.toUpperCase()+' · '+a.audience+' · '+a.read_count+'/'+a.recipient_count+' read · '+a.published_at+' · '+a.status);
                        body.append(title,message,meta);row.appendChild(body);
                        if(a.can_edit){
                            var actions=el('div','hc-announcement-admin-actions');
                            var edit=el('button','button','Edit');edit.type='button';edit.addEventListener('click',function(){editAnnouncement(a)});
                            actions.appendChild(edit);
                            if(a.status!=='archived'){
                                var archive=el('button','button','Archive');archive.type='button';
                                archive.addEventListener('click',function(){
                                    if(!window.confirm('Archive this announcement? It will no longer appear in team workspaces.'))return;
                                    archive.disabled=true;request('archive',{announcement_id:a.id}).then(function(x){if(!x.success)throw new Error(x.data&&x.data.message||'Archive failed');load()}).catch(function(e){status.textContent=e.message;archive.disabled=false});
                                });actions.appendChild(archive);
                            }
                            row.appendChild(actions);
                        }
                        list.appendChild(row);
                    });
                }).catch(function(e){list.textContent=e.message||'Announcement list failed.'});
            }
            if(audience)audience.addEventListener('change',syncAudience);
            if(cancel)cancel.addEventListener('click',resetEditor);
            if(form)form.addEventListener('submit',function(e){
                e.preventDefault();var data=new FormData(form),button=submit;button.disabled=true;status.textContent='Saving announcement…';
                var payload={announcement_id:data.get('announcement_id'),title:data.get('title'),message:data.get('message'),severity:data.get('severity'),audience:data.get('audience'),link_url:data.get('link_url'),publish_at:data.get('publish_at'),expires_at:data.get('expires_at'),manager_id:data.get('manager_id'),recipient_ids:data.getAll('recipient_ids[]'),target_roles:data.getAll('target_roles[]')};
                request('save',payload).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Save failed');status.textContent=r.data.message;resetEditor();load()}).catch(function(e){status.textContent=e.message||'Save failed.'}).finally(function(){button.disabled=false});
            });
            var refresh=root.querySelector('#hc-announcement-refresh');if(refresh)refresh.addEventListener('click',load);
            syncAudience();load();
        })();
        </script>
        <?php
    }

    public static function render_agent_button($nonce, $ajax_url) {
        ?>
        <div class="hc-agent-announcement-control" id="hcAgentAnnouncementControl">
            <button type="button" id="hcAgentAnnouncementToggle" aria-label="Agent announcements" aria-haspopup="dialog" aria-expanded="false">
                <i class="fa-solid fa-bullhorn" aria-hidden="true"></i><span>Updates</span><b id="hcAgentAnnouncementUnread" hidden>0</b>
            </button>
            <section id="hcAgentAnnouncementPanel" role="dialog" aria-label="Team announcements" hidden>
                <header><div><small>TEAM UPDATES</small><strong>Announcements</strong></div><button type="button" id="hcAgentAnnouncementClose" aria-label="Close announcements"><i class="fa-solid fa-xmark"></i></button></header>
                <div id="hcAgentAnnouncementFeed" aria-live="polite"><p class="hc-agent-announcement-empty">Loading team updates…</p></div>
                <footer>Announcements from your support administrators</footer>
            </section>
        </div>
        <style>
        .hc-agent-announcement-control{position:relative;display:inline-flex;align-items:center;z-index:80;flex:0 0 auto}
        #hcAgentAnnouncementToggle{height:38px;display:inline-flex;align-items:center;gap:7px;padding:0 11px;border:1px solid #e4e8f0;border-radius:10px;background:#fff;color:#40516c;font-size:10px;font-weight:750;cursor:pointer}
        #hcAgentAnnouncementToggle:hover,#hcAgentAnnouncementToggle[aria-expanded=true]{border-color:#c9c6fa;background:#f6f5ff;color:#5146bd}
        #hcAgentAnnouncementToggle b{min-width:17px;height:17px;display:grid;place-items:center;padding:0 4px;border-radius:10px;background:#e95e68;color:#fff;font-size:9px}
        #hcAgentAnnouncementPanel{position:absolute;right:0;top:calc(100% + 9px);z-index:100100;width:min(370px,calc(100vw - 24px));max-height:min(72vh,540px);display:flex;flex-direction:column;overflow:hidden;border:1px solid #e2e7f0;border-radius:15px;background:#fff;box-shadow:0 18px 50px rgba(20,32,56,.20);color:#25354c;text-align:left}
        #hcAgentAnnouncementPanel[hidden]{display:none}
        #hcAgentAnnouncementPanel>header{display:flex;align-items:center;justify-content:space-between;padding:14px 15px;border-bottom:1px solid #edf0f5}
        #hcAgentAnnouncementPanel>header small{display:block;color:#6b69c6;font-size:9px;font-weight:850;letter-spacing:.12em}
        #hcAgentAnnouncementPanel>header strong{display:block;margin-top:3px;font-size:14px}
        #hcAgentAnnouncementPanel>header button{width:30px;height:30px;border:0;border-radius:8px;background:#f3f5f9;color:#68758b;cursor:pointer}
        #hcAgentAnnouncementFeed{overflow:auto;padding:5px 12px;min-height:70px}
        .hc-agent-announcement-item{padding:12px 3px;border-bottom:1px solid #eef1f5}
        .hc-agent-announcement-item:last-child{border-bottom:0}
        .hc-agent-announcement-item.is-unread{padding-left:10px;border-left:3px solid #5e63c9}
        .hc-agent-announcement-item>div{display:flex;align-items:center;justify-content:space-between;gap:8px}
        .hc-agent-announcement-item strong{font-size:12px;color:#25354c}
        .hc-agent-announcement-item small{font-size:9px;color:#8792a5}
        .hc-agent-announcement-item p{margin:6px 0;color:#68778e;font-size:11px;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere}
        .hc-agent-announcement-item a{display:inline-flex;margin-top:5px;color:#4d55bd;font-size:10px;font-weight:750;text-decoration:none}
        .hc-agent-announcement-item .hc-announcement-priority{font-size:8px;font-weight:850;letter-spacing:.06em;text-transform:uppercase}
        .hc-agent-announcement-empty{padding:20px 8px;text-align:center;color:#8792a5;font-size:11px}
        #hcAgentAnnouncementPanel>footer{padding:9px 14px;border-top:1px solid #edf0f5;color:#8994a7;font-size:9px}
        .hc-agent-announcement-toast{position:fixed;right:20px;top:82px;z-index:100200;width:min(360px,calc(100vw - 28px));padding:13px 15px;border:1px solid #dce4f0;border-left:4px solid #625cf5;border-radius:12px;background:#fff;box-shadow:0 12px 34px rgba(20,32,56,.17);color:#25354c}
        .hc-agent-announcement-toast strong{display:block;font-size:12px}
        .hc-agent-announcement-toast span{display:block;margin-top:4px;color:#718096;font-size:10px;line-height:1.45}
        @media(max-width:760px){#hcAgentAnnouncementToggle{width:36px;padding:0;justify-content:center}#hcAgentAnnouncementToggle span{display:none}#hcAgentAnnouncementPanel{right:-92px;max-height:70vh}.hc-agent-announcement-toast{right:12px;top:68px}}
        </style>
        <?php
    }

    public static function print_agent_script($nonce, $ajax_url) {
        ?>
        <script id="hc-agent-announcements-client">
        (function(){
            var root=document.getElementById('hcAgentAnnouncementControl');if(!root)return;
            var ajax=<?php echo wp_json_encode($ajax_url); ?>,nonce=<?php echo wp_json_encode($nonce); ?>,toggle=root.querySelector('#hcAgentAnnouncementToggle'),panel=root.querySelector('#hcAgentAnnouncementPanel'),feed=root.querySelector('#hcAgentAnnouncementFeed'),badge=root.querySelector('#hcAgentAnnouncementUnread'),close=root.querySelector('#hcAgentAnnouncementClose');
            var known={},loaded=false,busy=false;
            function request(action,extra){var fd=new FormData();fd.append('action',action);fd.append('nonce',nonce);Object.keys(extra||{}).forEach(function(k){fd.append(k,extra[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
            function node(tag,cls,value){var n=document.createElement(tag);if(cls)n.className=cls;if(value!==undefined)n.textContent=value;return n}
            function toast(item){window.dispatchEvent(new CustomEvent('hc-agent-announcement-received',{detail:{id:item.id,severity:item.severity}}));var t=node('div','hc-agent-announcement-toast'),title=node('strong','',item.title),detail=node('span','','A new team announcement has been published. Open Updates to read it.');t.append(title,detail);document.body.appendChild(t);window.setTimeout(function(){if(t.isConnected)t.remove()},8500);if('Notification'in window&&Notification.permission==='granted'&&!document.hidden){try{new Notification('Support team update',{body:item.title,tag:'hc-announcement-'+item.id,renotify:false})}catch(e){}}}
            function render(rows){feed.innerHTML='';if(!rows.length){feed.appendChild(node('p','hc-agent-announcement-empty','There are no current announcements.'));return;}rows.forEach(function(a){var item=node('article','hc-agent-announcement-item'+(a.is_read?'':' is-unread')),top=node('div'),title=node('strong','',a.title),meta=node('small','',a.published_at),message=node('p','',a.message),priority=node('span','hc-announcement-priority',a.severity);top.append(title,meta);item.append(top,priority,message);if(a.link_url){var link=node('a','','Open related link');link.href=a.link_url;link.target='_blank';link.rel='noopener noreferrer';item.appendChild(link);}if(!a.is_read){item.addEventListener('click',function(){request('hc_agent_announcement_read',{announcement_id:a.id}).then(function(){a.is_read=true;item.classList.remove('is-unread');updateBadge(rows)})},{once:true});}feed.appendChild(item);});updateBadge(rows)}
            function updateBadge(rows){var count=rows.filter(function(a){return !a.is_read}).length;badge.hidden=!count;badge.textContent=count>99?'99+':String(count)}
            function load(){if(busy)return;busy=true;request('hc_agent_announcement_feed',{}).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Could not load announcements');var rows=r.data.announcements||[];rows.forEach(function(a){if(!a.is_read&&!known[a.id]){if(loaded)toast(a);known[a.id]=true;}});render(rows);loaded=true}).catch(function(e){if(!loaded)feed.textContent=e.message||'Announcements could not be loaded.'}).finally(function(){busy=false})}
            function open(){panel.hidden=false;toggle.setAttribute('aria-expanded','true');load()}
            function shut(){panel.hidden=true;toggle.setAttribute('aria-expanded','false')}
            toggle.addEventListener('click',function(){panel.hidden?open():shut()});close.addEventListener('click',shut);
            document.addEventListener('click',function(e){if(!root.contains(e.target))shut()});
            document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!panel.hidden){shut();toggle.focus()}});
            load();window.setInterval(load,30000);
            window.addEventListener('hc-agent-announcement-event',function(){load()});
        })();
        </script>
        <?php
    }
}
