<?php
/**
 * Durable, private bug reports submitted by support agents.
 */
if (!defined('ABSPATH')) exit;

class HC_Agent_Bug_Reports {
    const VERSION = '1.1.0';

    public static function register() {
        add_action('init', array(__CLASS__, 'install'), 33);
        add_action('wp_ajax_hc_agent_bug_report_submit', array(__CLASS__, 'submit'));
        add_action('wp_ajax_hc_agent_bug_report_admin', array(__CLASS__, 'admin_action'));
        add_action('wp_ajax_hc_agent_bug_report_my_reports', array(__CLASS__, 'my_reports'));
        add_action('wp_ajax_hc_agent_bug_report_reply', array(__CLASS__, 'reply_my_report'));
        add_action('wp_ajax_hc_agent_bug_attachment_download', array(__CLASS__, 'download_attachment'));
    }

    private static function table($kind = 'reports') {
        global $wpdb;
        $suffix = array('reports'=>'hc_agent_bug_reports','comments'=>'hc_agent_bug_comments','attachments'=>'hc_agent_bug_attachments','history'=>'hc_agent_bug_history');
        return $wpdb->prefix . ($suffix[$kind] ?? $suffix['reports']);
    }

    public static function install() {
        if (get_option('hc_agent_bug_reports_db_version') === self::VERSION) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $comments = self::table('comments');
        $attachments = self::table('attachments');
        $history = self::table('history');
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            report_type varchar(40) NOT NULL DEFAULT 'other',
            product varchar(32) NOT NULL DEFAULT 'support_operations',
            priority varchar(16) NOT NULL DEFAULT 'normal',
            title varchar(190) NOT NULL,
            description longtext NOT NULL,
            expected_behavior longtext NULL,
            actual_behavior longtext NULL,
            reproduction_steps longtext NULL,
            page_url text NULL,
            ticket_reference varchar(100) NULL,
            browser_info text NULL,
            assigned_to bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(24) NOT NULL DEFAULT 'new',
            admin_note text NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status_created (status,created_at),
            KEY user_created (user_id,created_at),
            KEY assigned_status (assigned_to,status),
            KEY product_priority (product,priority)
        ) {$charset};");
        dbDelta("CREATE TABLE {$comments} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            report_id bigint(20) unsigned NOT NULL,
            author_id bigint(20) unsigned NOT NULL DEFAULT 0,
            visibility varchar(16) NOT NULL DEFAULT 'public',
            body longtext NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY report_created (report_id,created_at)
        ) {$charset};");
        dbDelta("CREATE TABLE {$attachments} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            report_id bigint(20) unsigned NOT NULL,
            file_name varchar(255) NOT NULL,
            mime_type varchar(120) NOT NULL,
            file_size bigint(20) unsigned NOT NULL DEFAULT 0,
            file_data longblob NOT NULL,
            uploaded_by bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY report_id (report_id)
        ) {$charset};");
        dbDelta("CREATE TABLE {$history} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            report_id bigint(20) unsigned NOT NULL,
            actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
            action_key varchar(40) NOT NULL,
            old_value longtext NULL,
            new_value longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY report_created (report_id,created_at)
        ) {$charset};");
        update_option('hc_agent_bug_reports_db_version', self::VERSION, false);
    }
    private static function agent_guard() {
        $uid=get_current_user_id();
        $is_agent=$uid>0 && class_exists('HC_Agent_Portal')
            && HC_Agent_Portal::user_has_helpcenter_access($uid,false);
        if (!$is_agent || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'] ?? '')), 'hc_agent_portal')) {
            wp_send_json_error(array('message'=>'Agent portal access required. Refresh the Agent Desk and try again.'),403);
        }
    }

    private static function request_guard() {
        if (!is_user_logged_in() || !check_ajax_referer('hc_nonce','nonce',false)) {
            wp_send_json_error(array('message'=>'Your session expired. Refresh and try again.'),403);
        }
    }

    private static function admin_guard() {
        self::request_guard();
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
    }

    private static function manager_can_triage($manager_id) {
        return class_exists('HC_Agent_Team_Management')
            && HC_Agent_Team_Management::actor_has_permission($manager_id,'team_bug_reports');
    }

    private static function report_access($actor_id, $report) {
        $actor_id=absint($actor_id);
        if (!$actor_id || !$report) return false;
        if (user_can($actor_id,'manage_options')) return true;
        if (!self::manager_can_triage($actor_id)) return false;
        $reporter=absint($report->user_id);
        return class_exists('HC_Agent_Team_Management')
            && HC_Agent_Team_Management::actor_can_manage_agent($actor_id,$reporter,'team_bug_reports');
    }

    private static function history($report_id,$actor_id,$action,$old_value=null,$new_value=null) {
        global $wpdb;
        $wpdb->insert(self::table('history'),array(
            'report_id'=>absint($report_id),'actor_id'=>absint($actor_id),
            'action_key'=>sanitize_key($action),'old_value'=>wp_json_encode($old_value),
            'new_value'=>wp_json_encode($new_value),'created_at'=>current_time('mysql')
        ),array('%d','%d','%s','%s','%s','%s'));
    }

    private static function store_private_attachment($report_id,$actor_id) {
        if (empty($_FILES['attachment']) || !is_array($_FILES['attachment'])) return true;
        $file=$_FILES['attachment'];
        $error=(int)($file['error']??UPLOAD_ERR_NO_FILE);
        if ($error===UPLOAD_ERR_NO_FILE) return true;
        if ($error!==UPLOAD_ERR_OK) return new WP_Error('upload_error','The attachment upload did not complete.');
        $size=(int)($file['size']??0);
        if ($size<1 || $size>5*1024*1024) return new WP_Error('upload_size','Attachments must be smaller than 5 MB.');
        $tmp=(string)($file['tmp_name']??'');
        if (!$tmp || !is_uploaded_file($tmp)) return new WP_Error('upload_invalid','The attachment upload could not be verified.');
        $name=sanitize_file_name((string)($file['name']??'attachment'));
        $type=wp_check_filetype_and_ext($tmp,$name);
        $mime=(string)($type['type']??'');
        $allowed=array('image/jpeg','image/png','image/webp','image/gif','application/pdf','text/plain');
        if (!in_array($mime,$allowed,true)) return new WP_Error('upload_type','Attach a PNG, JPEG, WebP, GIF, PDF or plain-text file.');
        $data=file_get_contents($tmp);
        if (!is_string($data) || strlen($data)!==$size) return new WP_Error('upload_read','The attachment could not be read safely.');
        global $wpdb;
        $saved=$wpdb->insert(self::table('attachments'),array(
            'report_id'=>absint($report_id),'file_name'=>$name,'mime_type'=>$mime,
            'file_size'=>$size,'file_data'=>$data,'uploaded_by'=>absint($actor_id),
            'created_at'=>current_time('mysql')
        ),array('%d','%s','%s','%d','%s','%d','%s'));
        if (!$saved) return new WP_Error('attachment_save','The private attachment could not be stored.');
        return (int)$wpdb->insert_id;
    }

    public static function submit() {
        self::agent_guard();
        $uid=get_current_user_id();
        $rate_key='hc_agent_bug_report_rate_'.$uid;
        $rate=(int)get_transient($rate_key);
        if($rate>=5)wp_send_json_error(array('message'=>'You have submitted several reports recently. Please wait before sending another.'),429);

        $types=array('bug','technical','display','realtime','attachment','other');
        $type=sanitize_key(wp_unslash($_POST['report_type']??'other'));
        if(!in_array($type,$types,true))$type='other';
        $products=array('helpcenter','hck_ticket','support_operations');
        $product=sanitize_key(wp_unslash($_POST['product']??'support_operations'));
        if(!in_array($product,$products,true))$product='support_operations';
        $priorities=array('normal','high','urgent','critical');
        $priority=sanitize_key(wp_unslash($_POST['priority']??'normal'));
        if(!in_array($priority,$priorities,true))$priority='normal';
        $title=sanitize_text_field(wp_unslash($_POST['title']??''));
        $description=sanitize_textarea_field(wp_unslash($_POST['description']??''));
        $expected=sanitize_textarea_field(wp_unslash($_POST['expected_behavior']??''));
        $actual=sanitize_textarea_field(wp_unslash($_POST['actual_behavior']??''));
        $steps=sanitize_textarea_field(wp_unslash($_POST['reproduction_steps']??''));
        $title_length=function_exists('mb_strlen')?mb_strlen($title):strlen($title);
        $description_length=function_exists('mb_strlen')?mb_strlen($description):strlen($description);
        if($title===''||$title_length>190||$description===''||$description_length<12||$description_length>8000){
            wp_send_json_error(array('message'=>'Add a short title and describe the problem in at least 12 characters (maximum 8,000).'),400);
        }
        if(strlen($expected)>8000||strlen($actual)>8000||strlen($steps)>12000){
            wp_send_json_error(array('message'=>'Expected behaviour, actual behaviour or reproduction steps are too long.'),400);
        }
        $page_url=esc_url_raw(wp_unslash($_POST['page_url']??''));
        $site_host=wp_parse_url(home_url('/'),PHP_URL_HOST);
        $page_host=wp_parse_url($page_url,PHP_URL_HOST);
        if($page_url&&$page_host&&strtolower($page_host)!==strtolower($site_host))$page_url='';
        $ticket=sanitize_text_field(wp_unslash($_POST['ticket_reference']??''));
        $ticket=function_exists('mb_substr')?mb_substr($ticket,0,100):substr($ticket,0,100);
        $browser=sanitize_text_field(wp_unslash($_POST['browser_info']??''));
        $browser=function_exists('mb_substr')?mb_substr($browser,0,500):substr($browser,0,500);

        global $wpdb;
        $now=current_time('mysql');
        $saved=$wpdb->insert(self::table(),array(
            'user_id'=>$uid,'report_type'=>$type,'product'=>$product,'priority'=>$priority,
            'title'=>$title,'description'=>$description,'expected_behavior'=>$expected,
            'actual_behavior'=>$actual,'reproduction_steps'=>$steps,'page_url'=>$page_url,
            'ticket_reference'=>$ticket,'browser_info'=>$browser,'assigned_to'=>0,
            'status'=>'new','created_at'=>$now,'updated_at'=>$now,
        ),array('%d','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%d','%s','%s','%s'));
        if(!$saved)wp_send_json_error(array('message'=>'The report could not be saved. Please try again.'),500);
        $report_id=(int)$wpdb->insert_id;
        $attachment=self::store_private_attachment($report_id,$uid);
        if(is_wp_error($attachment)){
            $wpdb->delete(self::table(),array('id'=>$report_id),array('%d'));
            wp_send_json_error(array('message'=>$attachment->get_error_message()),400);
        }
        self::history($report_id,$uid,'submitted',null,array('product'=>$product,'priority'=>$priority));
        set_transient($rate_key,$rate+1,HOUR_IN_SECONDS);
        wp_send_json_success(array('message'=>'Your report has been sent to the support triage queue.','report_id'=>$report_id));
    }

    public static function my_reports() {
        self::agent_guard();
        global $wpdb;
        $uid=get_current_user_id();
        $table=self::table();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE user_id=%d ORDER BY created_at DESC LIMIT 50",$uid));
        $out=array();
        foreach((array)$rows as $row){
            $comments=$wpdb->get_results($wpdb->prepare(
                "SELECT c.id,c.body,c.created_at,u.display_name FROM ".self::table('comments')." c
                 LEFT JOIN {$wpdb->users} u ON u.ID=c.author_id
                 WHERE c.report_id=%d AND c.visibility='public' ORDER BY c.id ASC",
                (int)$row->id
            ));
            $attachments=$wpdb->get_results($wpdb->prepare("SELECT id,file_name,mime_type,file_size FROM ".self::table('attachments')." WHERE report_id=%d",(int)$row->id));
            $download=array();
            foreach((array)$attachments as $attachment){
                $download[]=array('id'=>(int)$attachment->id,'name'=>(string)$attachment->file_name,'mime'=>(string)$attachment->mime_type,'url'=>add_query_arg(array('action'=>'hc_agent_bug_attachment_download','attachment_id'=>(int)$attachment->id,'nonce'=>wp_create_nonce('hc_agent_portal')),admin_url('admin-ajax.php')));
            }
            $out[]=array(
                'id'=>(int)$row->id,'title'=>(string)$row->title,'product'=>(string)$row->product,
                'priority'=>(string)$row->priority,'status'=>(string)$row->status,'created_at'=>(string)$row->created_at,
                'description'=>(string)$row->description,'expected_behavior'=>(string)$row->expected_behavior,
                'actual_behavior'=>(string)$row->actual_behavior,'reproduction_steps'=>(string)$row->reproduction_steps,
                'comments'=>array_map(function($comment){return array('body'=>(string)$comment->body,'created_at'=>(string)$comment->created_at,'author'=>(string)($comment->display_name?:'Support team'));},(array)$comments),
                'attachments'=>$download
            );
        }
        wp_send_json_success(array('reports'=>$out));
    }

    public static function reply_my_report() {
        self::agent_guard();
        global $wpdb;
        $report_id=absint($_POST['report_id']??0);
        $body=sanitize_textarea_field(wp_unslash($_POST['body']??''));
        $length=function_exists('mb_strlen')?mb_strlen($body):strlen($body);
        if(!$report_id||$length<2||$length>5000)wp_send_json_error(array('message'=>'Enter a reply between 2 and 5,000 characters.'),400);
        $uid=get_current_user_id();
        $report=$wpdb->get_row($wpdb->prepare("SELECT id,user_id,status FROM ".self::table()." WHERE id=%d AND user_id=%d",$report_id,$uid));
        if(!$report)wp_send_json_error(array('message'=>'This report is not yours.'),403);
        if(!in_array((string)$report->status,array('waiting_agent','in_review','reopened'),true))wp_send_json_error(array('message'=>'This report is not currently accepting an agent reply.'),409);
        $saved=$wpdb->insert(self::table('comments'),array(
            'report_id'=>$report_id,'author_id'=>$uid,'visibility'=>'public','body'=>$body,'created_at'=>current_time('mysql')
        ),array('%d','%d','%s','%s','%s'));
        if(!$saved)wp_send_json_error(array('message'=>'Your reply could not be saved.'),500);
        $wpdb->update(self::table(),array('status'=>'in_review','updated_at'=>current_time('mysql')),array('id'=>$report_id),array('%s','%s'),array('%d'));
        self::history($report_id,$uid,'agent_replied',array('status'=>$report->status),array('status'=>'in_review'));
        wp_send_json_success(array('message'=>'Your reply was sent to the support team.'));
    }

    public static function download_attachment() {
        global $wpdb;
        $attachment_id=absint($_GET['attachment_id']??$_POST['attachment_id']??0);
        if(!$attachment_id)wp_die('Attachment not found.',404);
        $row=$wpdb->get_row($wpdb->prepare(
            "SELECT a.file_name,a.mime_type,a.file_size,a.file_data,r.user_id,r.id AS report_id
             FROM ".self::table('attachments')." a
             INNER JOIN ".self::table()." r ON r.id=a.report_id
             WHERE a.id=%d",
            $attachment_id
        ));
        if(!$row)wp_die('Attachment not found.',404);
        $actor_id=get_current_user_id();
        $authorized=false;
        if($actor_id===(int)$row->user_id && wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce']??$_POST['nonce']??'')),'hc_agent_portal'))$authorized=true;
        if(!$authorized && $actor_id && check_ajax_referer('hc_nonce','nonce',false)){
            $report=(object)array('user_id'=>(int)$row->user_id);
            $authorized=self::report_access($actor_id,$report);
        }
        if(!$authorized)wp_die('You are not allowed to access this attachment.',403);
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: '.(string)$row->mime_type);
        header('Content-Length: '.(int)$row->file_size);
        header('Content-Disposition: attachment; filename="'.str_replace(array('"',"\r","\n"),'',(string)$row->file_name).'"');
        echo $row->file_data;
        exit;
    }

    public static function admin_action() {
        self::request_guard();
        global $wpdb;
        $table=self::table();
        $actor_id=get_current_user_id();
        $is_admin=current_user_can('manage_options');
        $is_manager=class_exists('HC_Agent_Team_Management') && HC_Agent_Team_Management::actor_has_permission($actor_id,'team_bug_reports');
        if(!$is_admin&&!$is_manager)wp_send_json_error(array('message'=>'Bug-report triage permission required.'),403);
        $task=sanitize_key(wp_unslash($_POST['task']??'list'));
        $report_id=absint($_POST['report_id']??0);
        $report=$report_id?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$report_id)):null;
        if($task!=='list'&&(!$report||!self::report_access($actor_id,$report)))wp_send_json_error(array('message'=>'This report is outside your permitted team scope.'),403);

        if($task==='status'){
            $status=sanitize_key(wp_unslash($_POST['status']??'new'));
            $allowed=array('new','in_review','waiting_agent','resolved','reopened');
            if(!in_array($status,$allowed,true))wp_send_json_error(array('message'=>'Choose a valid report status.'),400);
            $old=$report->status;
            $updated=$wpdb->update($table,array('status'=>$status,'updated_at'=>current_time('mysql')),array('id'=>$report_id),array('%s','%s'),array('%d'));
            if($updated===false)wp_send_json_error(array('message'=>'The report status could not be updated.'),500);
            self::history($report_id,$actor_id,'status_changed',array('status'=>$old),array('status'=>$status));
            wp_send_json_success(array('message'=>'Report status updated.'));
        }
        if($task==='assign'){
            $assignee=absint($_POST['assigned_to']??0);
            $target=$assignee?get_userdata($assignee):false;
            if($assignee&&!$target)wp_send_json_error(array('message'=>'Choose an existing support account.'),400);
            if($assignee){
                $valid=in_array('hc_support_agent',(array)$target->roles,true)||in_array('hc_support_manager',(array)$target->roles,true);
                if(!$valid)wp_send_json_error(array('message'=>'Only support agents or managers can be assigned this report.'),400);
                if(!$is_admin && (!class_exists('HC_Agent_Team_Management') || !HC_Agent_Team_Management::actor_can_manage_agent($actor_id,$assignee,'team_bug_reports'))) {
                    wp_send_json_error(array('message'=>'You may assign reports only to agents in your own team.'),403);
                }
            }
            $old=(int)$report->assigned_to;
            $updated=$wpdb->update($table,array('assigned_to'=>$assignee,'updated_at'=>current_time('mysql')),array('id'=>$report_id),array('%d','%s'),array('%d'));
            if($updated===false)wp_send_json_error(array('message'=>'The report could not be assigned.'),500);
            self::history($report_id,$actor_id,'assigned',array('assigned_to'=>$old),array('assigned_to'=>$assignee));
            wp_send_json_success(array('message'=>'Report assignment saved.'));
        }
        if($task==='priority'){
            $priority=sanitize_key(wp_unslash($_POST['priority']??'normal'));
            if(!in_array($priority,array('normal','high','urgent','critical'),true))wp_send_json_error(array('message'=>'Choose a valid priority.'),400);
            $old=$report->priority;
            $updated=$wpdb->update($table,array('priority'=>$priority,'updated_at'=>current_time('mysql')),array('id'=>$report_id),array('%s','%s'),array('%d'));
            if($updated===false)wp_send_json_error(array('message'=>'Priority could not be updated.'),500);
            self::history($report_id,$actor_id,'priority_changed',array('priority'=>$old),array('priority'=>$priority));
            wp_send_json_success(array('message'=>'Priority updated.'));
        }
        if($task==='comment'||$task==='request_info'){
            $body=sanitize_textarea_field(wp_unslash($_POST['body']??''));
            $visibility=sanitize_key(wp_unslash($_POST['visibility']??'public'));
            if($task==='request_info'){$visibility='public';$body=$body!==''?$body:'Please provide more information so we can investigate this report.';}
            if(!in_array($visibility,array('public','internal'),true)||$body==='')wp_send_json_error(array('message'=>'Enter a reply or internal note.'),400);
            if(!$is_admin && $visibility==='internal' && !self::report_access($actor_id,$report))wp_send_json_error(array('message'=>'Internal notes are not permitted for this report.'),403);
            $saved=$wpdb->insert(self::table('comments'),array('report_id'=>$report_id,'author_id'=>$actor_id,'visibility'=>$visibility,'body'=>$body,'created_at'=>current_time('mysql')),array('%d','%d','%s','%s','%s'));
            if(!$saved)wp_send_json_error(array('message'=>'The reply could not be saved.'),500);
            if($task==='request_info')$wpdb->update($table,array('status'=>'waiting_agent','updated_at'=>current_time('mysql')),array('id'=>$report_id),array('%s','%s'),array('%d'));
            self::history($report_id,$actor_id,$visibility==='internal'?'internal_note_added':'public_reply_added',null,null);
            wp_send_json_success(array('message'=>$task==='request_info'?'More information requested.':'Report comment saved.'));
        }
        if($task==='list'){
            if($is_admin){
                $rows=$wpdb->get_results("SELECT r.*,u.display_name,u.user_email,u.user_login,a.display_name AS assignee_name
                    FROM {$table} r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id LEFT JOIN {$wpdb->users} a ON a.ID=r.assigned_to
                    ORDER BY FIELD(r.status,'new','reopened','in_review','waiting_agent','resolved'),FIELD(r.priority,'critical','urgent','high','normal'),r.created_at DESC LIMIT 100");
            } else {
                $agent_ids=class_exists('HC_Agent_Team_Management')?array_map('absint',wp_list_pluck(HC_Agent_Team_Management::agents_for_manager($actor_id),'ID')):array();
                if(!$agent_ids){wp_send_json_success(array('reports'=>array()));}
                $marks=implode(',',array_fill(0,count($agent_ids),'%d'));
                $sql=$wpdb->prepare("SELECT r.*,u.display_name,u.user_email,u.user_login,a.display_name AS assignee_name
                    FROM {$table} r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id LEFT JOIN {$wpdb->users} a ON a.ID=r.assigned_to
                    WHERE r.user_id IN ({$marks})
                    ORDER BY FIELD(r.status,'new','reopened','in_review','waiting_agent','resolved'),FIELD(r.priority,'critical','urgent','high','normal'),r.created_at DESC LIMIT 100",$agent_ids);
                $rows=$wpdb->get_results($sql);
            }
            $out=array();
            foreach((array)$rows as $row){
                $attachments=$wpdb->get_results($wpdb->prepare("SELECT id,file_name,mime_type,file_size FROM ".self::table('attachments')." WHERE report_id=%d",(int)$row->id));
                $comments=$wpdb->get_results($wpdb->prepare("SELECT c.*,u.display_name FROM ".self::table('comments')." c LEFT JOIN {$wpdb->users} u ON u.ID=c.author_id WHERE c.report_id=%d ORDER BY c.id ASC",(int)$row->id));
                $out[]=array(
                    'id'=>(int)$row->id,'agent'=>(string)($row->display_name?:$row->user_login?:'Former user'),'email'=>(string)$row->user_email,
                    'product'=>(string)$row->product,'type'=>(string)$row->report_type,'priority'=>(string)$row->priority,
                    'title'=>(string)$row->title,'description'=>(string)$row->description,
                    'expected_behavior'=>(string)$row->expected_behavior,'actual_behavior'=>(string)$row->actual_behavior,
                    'reproduction_steps'=>(string)$row->reproduction_steps,'page_url'=>(string)$row->page_url,
                    'ticket_reference'=>(string)$row->ticket_reference,'browser_info'=>(string)$row->browser_info,
                    'status'=>(string)$row->status,'assigned_to'=>(int)$row->assigned_to,'assignee_name'=>(string)$row->assignee_name,
                    'created_at'=>(string)$row->created_at,
                    'attachments'=>array_map(function($attachment){return array('id'=>(int)$attachment->id,'name'=>(string)$attachment->file_name,'mime'=>(string)$attachment->mime_type,'size'=>(int)$attachment->file_size,'url'=>add_query_arg(array('action'=>'hc_agent_bug_attachment_download','attachment_id'=>(int)$attachment->id,'nonce'=>wp_create_nonce('hc_nonce')),admin_url('admin-ajax.php')));},(array)$attachments),
                    'comments'=>array_map(function($comment){return array('id'=>(int)$comment->id,'author'=>(string)($comment->display_name?:'Staff'),'visibility'=>(string)$comment->visibility,'body'=>(string)$comment->body,'created_at'=>(string)$comment->created_at);},(array)$comments)
                );
            }
            wp_send_json_success(array('reports'=>$out));
        }
        wp_send_json_error(array('message'=>'Unknown bug-report action.'),400);
    }

    public static function render_agent_button($nonce, $ajax_url) {
        ?>
        <div class="hc-agent-bug-report-control" id="hcAgentBugReportControl">
            <button type="button" id="hcAgentBugReportOpen"><i class="fa-regular fa-flag" aria-hidden="true"></i><span>Report a problem</span></button>
            <section id="hcAgentBugReportDialog" role="dialog" aria-modal="true" aria-labelledby="hcAgentBugReportTitle" hidden>
                <div class="hc-agent-bug-report-backdrop" data-hc-bug-close></div>
                <div class="hc-agent-bug-report-card">
                    <header><div><small>AGENT SUPPORT</small><h2 id="hcAgentBugReportTitle">Report a problem</h2><p>Send a technical issue or unexpected behaviour to the support administrators.</p></div><button type="button" data-hc-bug-close aria-label="Close report form"><i class="fa-solid fa-xmark"></i></button></header>
                    <form id="hcAgentBugReportForm" enctype="multipart/form-data">
                        <div class="hc-agent-bug-report-grid">
                            <label>Product<select name="product"><option value="helpcenter">HelpCenter</option><option value="hck_ticket">HCK Ticket</option><option value="support_operations" selected>Support Operations</option></select></label>
                            <label>Priority<select name="priority"><option value="normal">Normal</option><option value="high">High</option><option value="urgent">Urgent</option><option value="critical">Critical</option></select></label>
                            <label>Issue category<select name="report_type"><option value="bug">Bug / unexpected behaviour</option><option value="technical">Technical problem</option><option value="display">Layout or display issue</option><option value="realtime">Realtime / notification issue</option><option value="attachment">Image or attachment issue</option><option value="other">Other</option></select></label>
                            <label>Short title<input name="title" maxlength="190" required placeholder="e.g. Image upload fails in HCK reply"></label>
                            <label class="hc-agent-bug-full">What happened?<textarea name="description" rows="3" maxlength="8000" required placeholder="Describe the problem and when it occurs."></textarea></label>
                            <label>Expected behaviour<textarea name="expected_behavior" rows="2" maxlength="8000" placeholder="What should have happened?"></textarea></label>
                            <label>Actual behaviour<textarea name="actual_behavior" rows="2" maxlength="8000" placeholder="What happened instead?"></textarea></label>
                            <label class="hc-agent-bug-full">Steps to reproduce<textarea name="reproduction_steps" rows="3" maxlength="12000" placeholder="1. Open… 2. Select… 3. Observe…"></textarea></label>
                            <label>Related ticket (optional)<input name="ticket_reference" maxlength="100" placeholder="Ticket ID or reference"></label>
                            <label>Screenshot or file (max 5 MB)<input type="file" name="attachment" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain"><small>PNG, JPEG, WebP, GIF, PDF or TXT. Stored privately; only authorized staff can download it.</small></label>
                        </div>
                        <div class="hc-agent-bug-report-context"><i class="fa-solid fa-shield-halved"></i><span>Current page and browser details are included. Do not include passwords or private customer data.</span></div>
                        <div class="hc-agent-bug-report-status" id="hcAgentBugReportStatus" role="status" aria-live="polite"></div>
                        <footer><button type="button" data-hc-bug-close>Cancel</button><button type="submit" class="primary" id="hcAgentBugReportSubmit"><i class="fa-solid fa-paper-plane"></i> Send report</button></footer>
                    </form>
                    <section class="hc-agent-my-reports">
                        <header><div><strong>My Reports</strong><small>Track the reports you have submitted and see support-team replies.</small></div><button type="button" id="hcAgentBugMyReportsRefresh">Refresh</button></header>
                        <div id="hcAgentBugMyReportsList" aria-live="polite"><p>Loading your reports…</p></div>
                    </section>
                </div>
            </section>
        </div>
        <style>
        .hc-agent-bug-report-control{display:inline-flex;align-items:center;flex:0 0 auto}
        #hcAgentBugReportOpen{display:inline-flex;align-items:center;gap:7px;min-height:38px;padding:0 11px;border:1px solid #e4e8f0;border-radius:10px;background:#fff;color:#56647b;font-size:10px;font-weight:750;cursor:pointer}
        #hcAgentBugReportOpen:hover{border-color:#c9c6fa;background:#f6f5ff;color:#5146bd}
        #hcAgentBugReportDialog{position:fixed;inset:0;z-index:100300;display:grid;place-items:center;padding:20px}
        #hcAgentBugReportDialog[hidden]{display:none}
        .hc-agent-bug-report-backdrop{position:absolute;inset:0;background:rgba(15,23,42,.58);backdrop-filter:blur(4px)}
        .hc-agent-bug-report-card{position:relative;z-index:1;width:min(520px,100%);max-height:min(88vh,760px);overflow:auto;border:1px solid #e3e8f1;border-radius:17px;background:#fff;box-shadow:0 28px 80px rgba(15,23,42,.27);color:#27364d}
        .hc-agent-bug-report-card>header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:19px 20px;border-bottom:1px solid #eef1f5}
        .hc-agent-bug-report-card>header small{color:#6259c2;font-size:9px;font-weight:850;letter-spacing:.12em}
        .hc-agent-bug-report-card>header h2{margin:4px 0;font-size:17px;line-height:1.25}
        .hc-agent-bug-report-card>header p{margin:0;color:#7a879b;font-size:11px;line-height:1.5}
        .hc-agent-bug-report-card>header button{display:grid;place-items:center;width:32px;height:32px;border:0;border-radius:9px;background:#f3f5f9;color:#65728a;cursor:pointer}
        #hcAgentBugReportForm{display:grid;gap:12px;padding:17px 20px 19px}
        #hcAgentBugReportForm>label{display:grid;gap:6px;color:#4f5e75;font-size:10px;font-weight:800}
        #hcAgentBugReportForm input,#hcAgentBugReportForm select,#hcAgentBugReportForm textarea{width:100%;min-width:0;min-height:39px;padding:9px 10px;border:1px solid #dfe5ef;border-radius:9px;background:#fff;color:#29384f;font:inherit;font-size:11px}
        #hcAgentBugReportForm textarea{min-height:115px;resize:vertical;line-height:1.55}
        .hc-agent-bug-report-context{display:flex;gap:8px;padding:10px;border:1px solid #e5eaf2;border-radius:9px;background:#f8faff;color:#7a879b;font-size:9px;line-height:1.5}
        .hc-agent-bug-report-context i{color:#6058bd}
        .hc-agent-bug-report-status{min-height:16px;color:#52617a;font-size:10px}
        #hcAgentBugReportForm .hc-agent-bug-report-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}
        #hcAgentBugReportForm .hc-agent-bug-report-grid>label{display:grid;gap:6px;color:#4f5e75;font-size:10px;font-weight:800}
        #hcAgentBugReportForm .hc-agent-bug-full{grid-column:1/-1}
        #hcAgentBugReportForm .hc-agent-bug-report-grid input[type=file]{padding:7px;font-size:9px}
        #hcAgentBugReportForm .hc-agent-bug-report-grid small{color:#8b96a8;font-size:8px;line-height:1.45}
        #hcAgentBugReportForm footer{display:flex;justify-content:flex-end;gap:8px;padding-top:4px}
        #hcAgentBugReportForm footer button{min-height:36px;padding:8px 12px;border:1px solid #e0e5ee;border-radius:9px;background:#fff;color:#5d6980;font-size:10px;font-weight:750;cursor:pointer}
        #hcAgentBugReportForm footer button.primary{border-color:#5046b9;background:#5146bd;color:#fff}
        .hc-agent-my-reports{margin:0 20px 18px;padding:14px;border:1px solid #e5eaf2;border-radius:11px;background:#fafbfe}
        .hc-agent-my-reports>header{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:9px}
        .hc-agent-my-reports>header div{display:grid;gap:3px}.hc-agent-my-reports>header strong{font-size:11px;color:#34445d}.hc-agent-my-reports>header small{color:#8b96a8;font-size:9px}
        .hc-agent-my-reports>header button{border:1px solid #e1e6ef;border-radius:7px;background:#fff;color:#63718a;font-size:9px;padding:6px 8px}
        .hc-agent-my-report{padding:10px 0;border-top:1px solid #e9edf3}.hc-agent-my-report strong{font-size:10px;color:#314159}.hc-agent-my-report small{color:#8894a6;font-size:8px}
        .hc-agent-my-report p{margin:5px 0;color:#68778e;font-size:9px;line-height:1.5;white-space:pre-wrap}
        .hc-agent-my-report-comments{display:grid;gap:6px;margin-top:8px;padding-left:9px;border-left:2px solid #e5e2fa}
        .hc-agent-my-report-comments p{margin:0;padding:6px 8px;border-radius:7px;background:#fff}
        .hc-agent-my-report a{display:inline-flex;margin:3px 8px 0 0;color:#4e55b4;font-size:9px;text-decoration:none}
        .hc-agent-my-report-reply{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:7px;margin-top:9px}
        .hc-agent-my-report-reply textarea{min-width:0;width:100%;min-height:38px;padding:8px;border:1px solid #dfe5ef;border-radius:8px;font-size:9px}
        .hc-agent-my-report-reply button{align-self:end;min-height:34px;font-size:9px}
        @media(max-width:480px){.hc-agent-my-report-reply{grid-template-columns:1fr}}
        @media(max-width:600px){#hcAgentBugReportOpen span{display:none}#hcAgentBugReportOpen{width:36px;justify-content:center;padding:0}#hcAgentBugReportDialog{padding:10px}.hc-agent-bug-report-grid{grid-template-columns:1fr!important}.hc-agent-bug-full{grid-column:auto!important}.hc-agent-bug-report-card>header,#hcAgentBugReportForm{padding-right:14px;padding-left:14px}}
        </style>
        <?php
    }

    public static function print_agent_script($nonce, $ajax_url) {
        ?>
        <script id="hc-agent-bug-report-client">
        (function(){
            var root=document.getElementById('hcAgentBugReportControl');if(!root)return;
            var open=root.querySelector('#hcAgentBugReportOpen'),dialog=root.querySelector('#hcAgentBugReportDialog'),form=root.querySelector('#hcAgentBugReportForm'),status=root.querySelector('#hcAgentBugReportStatus'),submit=root.querySelector('#hcAgentBugReportSubmit'),lastFocus=null;
            var myList=root.querySelector('#hcAgentBugMyReportsList'),myRefresh=root.querySelector('#hcAgentBugMyReportsRefresh');
            var nonce=<?php echo wp_json_encode($nonce); ?>,ajax=<?php echo wp_json_encode($ajax_url); ?>;
            function requestMyReports(){var fd=new FormData();fd.append('action','hc_agent_bug_report_my_reports');fd.append('nonce',nonce);return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
            function node(tag,cls,value){var n=document.createElement(tag);if(cls)n.className=cls;if(value!==undefined)n.textContent=value;return n}
            function loadMyReports(){
                if(!myList)return;myList.textContent='Loading your reports…';
                requestMyReports().then(function(r){
                    if(!r.success)throw new Error(r.data&&r.data.message||'Your reports could not be loaded');
                    myList.innerHTML='';var reports=r.data.reports||[];
                    if(!reports.length){myList.appendChild(node('p','','You have not submitted any reports yet.'));return;}
                    reports.forEach(function(a){
                        var row=node('article','hc-agent-my-report'),title=node('strong','','#'+a.id+' · '+a.title),meta=node('small','',a.product.replace('_',' ').toUpperCase()+' · '+a.priority.toUpperCase()+' · '+a.status.replace('_',' ')+' · '+a.created_at),desc=node('p','',a.description);
                        row.append(title,meta,desc);
                        (a.attachments||[]).forEach(function(file){var link=node('a','','Download '+file.name);link.href=file.url;link.rel='nofollow';link.setAttribute('download',file.name);row.appendChild(link)});
                        if(a.comments&&a.comments.length){var comments=node('div','hc-agent-my-report-comments');a.comments.forEach(function(comment){var p=node('p','','');p.textContent=comment.author+' · '+comment.created_at+'\n'+comment.body;comments.appendChild(p)});row.appendChild(comments);}
                        if(a.status==='waiting_agent'){
                            var reply=node('form','hc-agent-my-report-reply'),replyInput=node('textarea');replyInput.required=true;replyInput.maxLength=5000;replyInput.placeholder='Reply to the support team…';
                            var send=node('button','button','Send reply');send.type='submit';reply.append(replyInput,send);
                            reply.addEventListener('submit',function(event){event.preventDefault();send.disabled=true;var fd=new FormData();fd.append('action','hc_agent_bug_report_reply');fd.append('nonce',nonce);fd.append('report_id',a.id);fd.append('body',replyInput.value);fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()}).then(function(result){if(!result.success)throw new Error(result.data&&result.data.message||'Reply failed');loadMyReports()}).catch(function(error){status.textContent=error.message||'Reply failed';send.disabled=false})});
                            row.appendChild(reply);
                        }
                        myList.appendChild(row);
                    });
                }).catch(function(e){myList.textContent=e.message||'Your reports could not be loaded.'});
            }
            function show(){lastFocus=document.activeElement;dialog.hidden=false;document.body.style.overflow='hidden';form.querySelector('[name=report_type]').focus();loadMyReports()}
            function close(){dialog.hidden=true;document.body.style.overflow='';if(lastFocus&&lastFocus.focus)lastFocus.focus()}
            open.addEventListener('click',show);dialog.querySelectorAll('[data-hc-bug-close]').forEach(function(b){b.addEventListener('click',close)});
            document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!dialog.hidden)close()});
            form.addEventListener('submit',function(e){
                e.preventDefault();submit.disabled=true;status.textContent='Sending report…';
                var fd=new FormData(form);fd.append('action','hc_agent_bug_report_submit');fd.append('nonce',nonce);
                fd.append('page_url',window.location.href);fd.append('browser_info',navigator.userAgent||'');
                fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()}).then(function(r){
                    if(!r.success)throw new Error(r.data&&r.data.message||'The report could not be sent.');
                    status.textContent=r.data.message+' Reference #'+r.data.report_id+'.';form.reset();loadMyReports();
                    window.setTimeout(close,1800);
                }).catch(function(e){status.textContent=e.message||'The report could not be sent.';submit.disabled=false});
            });
            if(myRefresh)myRefresh.addEventListener('click',loadMyReports);
            dialog.addEventListener('click',function(e){if(e.target===dialog)close()});
        })();
        </script>
        <?php
    }

    public static function render_admin_panel() {
        if (!current_user_can('manage_options')) return;
        self::render_triage_panel(0);
    }

    public static function render_manager_panel($manager_id) {
        $manager_id=absint($manager_id);
        if (!$manager_id || get_current_user_id()!==$manager_id || !self::manager_can_triage($manager_id)) return;
        self::render_triage_panel($manager_id);
    }

    private static function render_triage_panel($manager_id = 0) {
        $manager_id=absint($manager_id);
        if ($manager_id) {
            $staff=class_exists('HC_Agent_Team_Management')?HC_Agent_Team_Management::agents_for_manager($manager_id):array();
            $heading='My team bug reports';
            $description='Triage issues reported by your direct reports. Other managers’ teams are not visible here.';
            $id_suffix='manager';
        } else {
            $staff=get_users(array('role__in'=>array('hc_support_agent','hc_support_manager'),'orderby'=>'display_name','order'=>'ASC','number'=>500));
            $heading='Agent bug reports';
            $description='Review, assign and resolve technical issues submitted by support staff.';
            $id_suffix='admin';
        }
        $assignees=array();
        foreach((array)$staff as $member)$assignees[]=array('id'=>(int)$member->ID,'name'=>(string)($member->display_name?:$member->user_login));
        ?>
        <section class="hc-agents-card hc-agent-bug-admin" id="hc-agent-bug-reports-<?php echo esc_attr($id_suffix); ?>" data-triage-scope="<?php echo $manager_id?'team':'all'; ?>">
            <div class="hc-agents-card-head">
                <div><span class="hc-agents-kicker">PRODUCT QUALITY</span><h2><?php echo esc_html($heading); ?></h2><p><?php echo esc_html($description); ?></p></div>
                <span class="hc-agents-head-icon"><i class="fa-solid fa-bug"></i></span>
            </div>
            <div class="hc-agent-bug-admin-toolbar">
                <div class="hc-agent-bug-filters">
                    <label>Product<select data-bug-filter="product"><option value="all">All products</option><option value="helpcenter">HelpCenter</option><option value="hck_ticket">HCK Ticket</option><option value="support_operations">Support Operations</option></select></label>
                    <label>Status<select data-bug-filter="status"><option value="all">All statuses</option><option value="new">New</option><option value="reopened">Reopened</option><option value="in_review">In review</option><option value="waiting_agent">Waiting for agent</option><option value="resolved">Resolved</option></select></label>
                    <label>Priority<select data-bug-filter="priority"><option value="all">All priorities</option><option value="critical">Critical</option><option value="urgent">Urgent</option><option value="high">High</option><option value="normal">Normal</option></select></label>
                </div>
                <button type="button" class="button" data-bug-refresh><i class="fa-solid fa-rotate"></i> Refresh</button>
            </div>
            <div class="hc-agent-bug-triage-status" role="status" aria-live="polite"></div>
            <div class="hc-agent-bug-list" aria-live="polite"><p class="description">Loading agent reports…</p></div>
        </section>
        <style>
        #hc-agents-admin .hc-agent-bug-admin{margin:0}
        .hc-agent-bug-admin-toolbar{display:flex;align-items:flex-end;justify-content:space-between;gap:10px;margin-bottom:12px}
        .hc-agent-bug-filters{display:flex;flex-wrap:wrap;gap:8px;min-width:0}
        .hc-agent-bug-filters label{display:grid;gap:4px;color:#7b879a;font-size:9px;font-weight:800}
        .hc-agent-bug-filters select{min-width:120px;min-height:34px;padding:6px 8px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#53627a;font-size:10px}
        .hc-agent-bug-triage-status{margin:6px 0;color:#8290a4;font-size:10px}
        .hc-agent-bug-list{display:grid;gap:10px}
        .hc-agent-bug-row{display:grid;grid-template-columns:minmax(0,1fr);gap:12px;padding:14px;border:1px solid #e5eaf1;border-radius:12px;background:#fff}
        .hc-agent-bug-main{min-width:0}
        .hc-agent-bug-main>header{display:flex;align-items:flex-start;justify-content:space-between;gap:10px}
        .hc-agent-bug-main>header>div{min-width:0}
        .hc-agent-bug-main strong{display:block;color:#2e3b52;font-size:12px;overflow-wrap:anywhere}
        .hc-agent-bug-main small{display:block;margin-top:3px;color:#8792a4;font-size:9px;overflow-wrap:anywhere}
        .hc-agent-bug-main p{margin:8px 0;color:#637188;font-size:10px;line-height:1.55;white-space:pre-wrap;overflow-wrap:anywhere}
        .hc-agent-bug-detail-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:9px}
        .hc-agent-bug-detail{min-width:0;padding:9px;border:1px solid #edf0f5;border-radius:8px;background:#fafbfe}
        .hc-agent-bug-detail strong{color:#7b879b;font-size:8px;text-transform:uppercase;letter-spacing:.06em}
        .hc-agent-bug-detail p{margin:4px 0 0;color:#59677f;font-size:9px}
        .hc-agent-bug-files,.hc-agent-bug-context{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
        .hc-agent-bug-files a,.hc-agent-bug-context a{color:#5146bd;font-size:9px;text-decoration:none}
        .hc-agent-bug-priority{padding:4px 7px;border-radius:20px;background:#f1f3f8;color:#5f6d83;font-size:8px;font-weight:800;text-transform:uppercase}
        .hc-agent-bug-priority.is-critical,.hc-agent-bug-priority.is-urgent{background:#fff0ed;color:#b64e3f}
        .hc-agent-bug-actions{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;padding-top:11px;border-top:1px solid #edf0f5}
        .hc-agent-bug-actions label{display:grid;gap:4px;color:#8390a4;font-size:8px;font-weight:800}
        .hc-agent-bug-actions select{width:100%;min-width:0;min-height:34px;padding:6px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#4f5d75;font-size:9px}
        .hc-agent-bug-actions button{min-height:34px;align-self:end;font-size:9px}
        .hc-agent-bug-discussion{display:grid;gap:8px;padding-top:11px;border-top:1px solid #edf0f5}
        .hc-agent-bug-comments{display:grid;gap:6px}
        .hc-agent-bug-comment{padding:8px 9px;border:1px solid #ebeff5;border-radius:8px;background:#fafbfe}
        .hc-agent-bug-comment.is-internal{border-color:#e9e4f9;background:#fbfaff}
        .hc-agent-bug-comment strong{font-size:9px;color:#66748b}
        .hc-agent-bug-comment p{margin:4px 0;color:#5d6b82;font-size:9px;line-height:1.5;white-space:pre-wrap}
        .hc-agent-bug-comment small{color:#9aa4b2;font-size:8px}
        .hc-agent-bug-reply{display:grid;grid-template-columns:minmax(0,1fr) 140px auto auto;gap:7px;align-items:end}
        .hc-agent-bug-reply textarea{min-width:0;width:100%;min-height:36px;padding:8px;border:1px solid #dfe5ef;border-radius:8px;font-size:9px}
        .hc-agent-bug-reply select{min-height:36px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;color:#53627a;font-size:9px}
        .hc-agent-bug-reply button{min-height:36px;font-size:9px}
        .hc-agent-bug-reply .is-request-info{border-color:#d9d5f3;background:#f6f4ff;color:#5146bd}
        @media(max-width:820px){.hc-agent-bug-detail-grid{grid-template-columns:1fr 1fr}.hc-agent-bug-actions{grid-template-columns:1fr 1fr}.hc-agent-bug-reply{grid-template-columns:1fr 1fr}}
        @media(max-width:560px){.hc-agent-bug-admin-toolbar{align-items:stretch;flex-direction:column}.hc-agent-bug-filters{display:grid;grid-template-columns:1fr 1fr}.hc-agent-bug-filters select{min-width:0;width:100%}.hc-agent-bug-detail-grid{grid-template-columns:1fr}.hc-agent-bug-actions{grid-template-columns:1fr 1fr}.hc-agent-bug-reply{grid-template-columns:1fr 1fr}}
        </style>
        <script id="hc-agent-bug-triage-v275">
        (function(){
            var root=document.currentScript&&document.currentScript.previousElementSibling;if(!root||!root.classList.contains('hc-agent-bug-admin'))root=document.querySelector('.hc-agent-bug-admin');if(!root||root.dataset.bound==='1')return;root.dataset.bound='1';
            var list=root.querySelector('.hc-agent-bug-list'),status=root.querySelector('.hc-agent-bug-triage-status'),refresh=root.querySelector('[data-bug-refresh]'),scope=root.dataset.triageScope;
            var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
            var assignees=<?php echo wp_json_encode($assignees); ?>;
            function request(task,data){var fd=new FormData();fd.append('action','hc_agent_bug_report_admin');fd.append('nonce',nonce);fd.append('task',task);Object.keys(data||{}).forEach(function(k){fd.append(k,data[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
            function node(tag,cls,value){var n=document.createElement(tag);if(cls)n.className=cls;if(value!==undefined)n.textContent=value;return n}
            function select(options,value){var s=node('select');options.forEach(function(pair){var o=node('option','',pair[1]);o.value=pair[0];s.appendChild(o)});s.value=String(value);return s}
            function safeUrl(value){try{var u=new URL(value,window.location.origin);return u.origin===window.location.origin?u.href:''}catch(e){return ''}}
            function notify(message,error){if(status)status.textContent=message;if(typeof window.hcOpsToast==='function')window.hcOpsToast(message,error?'error':'success')}
            function renderComments(container,comments){
                var box=node('div','hc-agent-bug-comments');
                (comments||[]).forEach(function(comment){var item=node('article','hc-agent-bug-comment'+(comment.visibility==='internal'?' is-internal':'')),head=node('strong','',(comment.visibility==='internal'?'INTERNAL NOTE · ':'')+comment.author),body=node('p','',comment.body),date=node('small','',comment.created_at);item.append(head,body,date);box.appendChild(item)});
                if(box.childNodes.length)container.appendChild(box);
            }
            function render(rows){
                list.innerHTML='';
                var productFilter=root.querySelector('[data-bug-filter=product]').value,statusFilter=root.querySelector('[data-bug-filter=status]').value,priorityFilter=root.querySelector('[data-bug-filter=priority]').value;
                rows=rows.filter(function(a){return (productFilter==='all'||a.product===productFilter)&&(statusFilter==='all'||a.status===statusFilter)&&(priorityFilter==='all'||a.priority===priorityFilter)});
                if(!rows.length){list.appendChild(node('p','description','No reports match these filters.'));return}
                rows.forEach(function(a){
                    var row=node('article','hc-agent-bug-row'),main=node('div','hc-agent-bug-main'),header=node('header'),identity=node('div'),title=node('strong','','#'+a.id+' · '+a.title),meta=node('small','',a.agent+' · '+a.email+' · '+a.product.replace('_',' ')+' · '+a.type+' · '+a.created_at),priority=node('span','hc-agent-bug-priority is-'+a.priority,a.priority);
                    identity.append(title,meta);header.append(identity,priority);main.appendChild(header);main.appendChild(node('p','',a.description));
                    var details=node('div','hc-agent-bug-detail-grid');
                    [['Expected behaviour',a.expected_behavior],['Actual behaviour',a.actual_behavior],['Reproduction steps',a.reproduction_steps]].forEach(function(pair){if(pair[1]){var d=node('div','hc-agent-bug-detail');d.append(node('strong','',pair[0]),node('p','',pair[1]));details.appendChild(d)}});
                    if(details.childNodes.length)main.appendChild(details);
                    var context=node('div','hc-agent-bug-context');
                    if(a.ticket_reference)context.appendChild(node('span','','Ticket: '+a.ticket_reference));
                    if(a.browser_info)context.appendChild(node('span','',a.browser_info));
                    var page=safeUrl(a.page_url);if(page){var pageLink=node('a','','Open reported page');pageLink.href=page;pageLink.target='_blank';pageLink.rel='noopener noreferrer';context.appendChild(pageLink)}
                    if(context.childNodes.length)main.appendChild(context);
                    var files=node('div','hc-agent-bug-files');
                    (a.attachments||[]).forEach(function(file){var url=safeUrl(file.url);if(url){var link=node('a','','Download '+file.name);link.href=url;link.rel='nofollow';link.setAttribute('download',file.name);files.appendChild(link)}});
                    if(files.childNodes.length)main.appendChild(files);
                    var actions=node('div','hc-agent-bug-actions');
                    var statusSelect=select([['new','New'],['reopened','Reopened'],['in_review','In review'],['waiting_agent','Waiting for agent'],['resolved','Resolved']],a.status);
                    var prioritySelect=select([['normal','Normal'],['high','High'],['urgent','Urgent'],['critical','Critical']],a.priority);
                    var assignOptions=[['0','Unassigned']].concat(assignees.map(function(person){return [String(person.id),person.name]}));
                    var assignSelect=select(assignOptions,a.assigned_to||0);
                    function wrap(label,control){var l=node('label','',label);l.appendChild(control);return l}
                    actions.append(wrap('Status',statusSelect),wrap('Priority',prioritySelect),wrap('Assigned to',assignSelect));
                    var save=node('button','button','Save triage');save.type='button';
                    save.addEventListener('click',async function(){
                        save.disabled=true;
                        try{
                            var tasks=[['status',{report_id:a.id,status:statusSelect.value}],['priority',{report_id:a.id,priority:prioritySelect.value}],['assign',{report_id:a.id,assigned_to:assignSelect.value}]];
                            for(var i=0;i<tasks.length;i++){var result=await request(tasks[i][0],tasks[i][1]);if(!result.success)throw new Error(result.data&&result.data.message||'Triage update failed')}
                            notify('Bug report #'+a.id+' updated.',false);load();
                        }catch(error){notify(error.message||'Triage update failed.',true)}
                        finally{save.disabled=false}
                    });
                    actions.appendChild(save);row.append(main,actions);
                    var discussion=node('div','hc-agent-bug-discussion');renderComments(discussion,a.comments);
                    var reply=node('form','hc-agent-bug-reply'),textarea=node('textarea');textarea.required=true;textarea.placeholder='Write a reply or internal note…';
                    var visibility=select([['public','Public reply to reporter'],['internal','Internal note']], 'public');
                    var send=node('button','button','Send reply');send.type='submit';
                    var requestInfo=node('button','button is-request-info','Request information');requestInfo.type='button';
                    reply.append(textarea,visibility,send,requestInfo);
                    reply.addEventListener('submit',function(event){event.preventDefault();send.disabled=true;request('comment',{report_id:a.id,body:textarea.value,visibility:visibility.value}).then(function(result){if(!result.success)throw new Error(result.data&&result.data.message||'Reply failed');notify('Reply saved.',false);load()}).catch(function(error){notify(error.message,true);send.disabled=false})});
                    requestInfo.addEventListener('click',function(){if(!textarea.value.trim())textarea.value='Please provide more information so we can investigate this report.';request('request_info',{report_id:a.id,body:textarea.value}).then(function(result){if(!result.success)throw new Error(result.data&&result.data.message||'Request failed');notify('More information requested.',false);load()}).catch(function(error){notify(error.message,true)})});
                    discussion.appendChild(reply);row.appendChild(discussion);list.appendChild(row);
                });
            }
            var rows=[];
            function load(){list.textContent='Loading reports…';request('list',{}).then(function(result){if(!result.success)throw new Error(result.data&&result.data.message||'Could not load reports');rows=result.data.reports||[];render(rows)}).catch(function(error){list.textContent=error.message||'Reports could not be loaded.';notify(list.textContent,true)})}
            root.querySelectorAll('[data-bug-filter]').forEach(function(control){control.addEventListener('change',function(){render(rows)})});
            if(refresh)refresh.addEventListener('click',load);load();
        })();
        </script>
        <?php
    }
}
}