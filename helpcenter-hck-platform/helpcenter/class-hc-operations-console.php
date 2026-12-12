<?php
/** Unified Support Command Center data and supervisor actions. */
if (!defined('ABSPATH')) exit;

final class HC_Operations_Console {
    public static function register() {
        add_action('wp_ajax_hc_ops_snapshot', array(__CLASS__,'snapshot_ajax'));
        add_action('wp_ajax_hc_ops_save_capacity', array(__CLASS__,'save_capacity_ajax'));
        add_action('wp_ajax_hc_ops_save_assignment', array(__CLASS__,'save_assignment_ajax'));
    }
    private static function allowed() {
        return current_user_can('manage_options') || (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user());
    }
    private static function guard() {
        if (!is_user_logged_in() || !self::allowed()) wp_send_json_error(array('message'=>'Supervisor access is required.'),403);
        if (!check_ajax_referer('hc_ops_console','nonce',false)) wp_send_json_error(array('message'=>'Session expired. Refresh and retry.'),403);
    }
    private static function table_exists($table) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table))) === $table;
    }
    private static function staff_ids() {
        $ids=array();
        $raw=class_exists('HC_Core')?HC_Core::get_setting('hc_ai_support_agent_ids',''):'';
        $ids=array_merge($ids,array_map('absint',preg_split('/[,;\\s]+/',(string)$raw)));
        foreach(array('administrator','shop_manager','hc_support_agent') as $role)
            $ids=array_merge($ids,array_map('absint',(array)get_users(array('role'=>$role,'fields'=>'ID','number'=>500))));
        foreach(array('hc_agent_portal_access','hc_manage_ai_escalations','hck_reply_tickets') as $cap)
            $ids=array_merge($ids,array_map('absint',(array)get_users(array('capability'=>$cap,'fields'=>'ID','number'=>500))));
        return array_values(array_unique(array_filter($ids)));
    }
    private static function agents() {
        global $wpdb;
        $ids=self::staff_ids();
        $users=$ids?get_users(array('include'=>$ids,'orderby'=>'display_name','order'=>'ASC','number'=>500)):array();
        $hc_raw=class_exists('HC_Core')?HC_Core::get_setting('hc_ai_support_agent_ids',''):'';
        $hc_ids=array_map('absint',preg_split('/[,;\\s]+/',(string)$hc_raw));
        foreach(array('hc_support_agent') as $role) $hc_ids=array_merge($hc_ids,array_map('absint',(array)get_users(array('role'=>$role,'fields'=>'ID','number'=>500))));
        foreach(array('hc_agent_portal_access','hc_manage_ai_escalations') as $cap) $hc_ids=array_merge($hc_ids,array_map('absint',(array)get_users(array('capability'=>$cap,'fields'=>'ID','number'=>500))));
        $hc_ids=array_values(array_unique(array_filter($hc_ids)));
        if(!$hc_ids) $hc_ids=array_map('absint',(array)get_users(array('role'=>'administrator','fields'=>'ID','number'=>200)));
        $pt=$wpdb->prefix.'hc_ai_support_presence'; $presence=array();
        if(self::table_exists($pt)) foreach((array)$wpdb->get_results("SELECT user_id,is_available,last_seen,cooldown_until FROM {$pt}",ARRAY_A) as $p) $presence[(int)$p['user_id']]=$p;
        $now_mysql=current_time('mysql');
        $heartbeat_cutoff=wp_date('Y-m-d H:i:s',time()-35);
        $out=array();
        $hc_table=$wpdb->prefix.'hc_ai_escalations'; $hck_table=$wpdb->prefix.'hck_tickets';
        $hck_messages=$wpdb->prefix.'hck_ticket_messages';
        $cutoff=wp_date('Y-m-d H:i:s',current_time('timestamp',true)-(30*DAY_IN_SECONDS));
        foreach($users as $u) {
            $id=(int)$u->ID; $p=$presence[$id]??array();
            // Presence timestamps are stored in WordPress site-local MySQL time.
            // Compare the same formatted clock, not strtotime() against the PHP server timezone.
            $online=!empty($p['is_available']) && !empty($p['last_seen']) && strcmp((string)$p['last_seen'],$heartbeat_cutoff)>=0;
            $cooldown=!empty($p['cooldown_until']) && strcmp((string)$p['cooldown_until'],$now_mysql)>0;
            $load=function_exists('hck_get_agent_workload_count')?hck_get_agent_workload_count($id):0;
            $capacity=function_exists('hck_get_agent_workload_capacity')?hck_get_agent_workload_capacity($id):max(1,absint(get_user_meta($id,'hck_agent_capacity',true)?:1));
            $resolved=0; $overdue=0; $avg_response=null; $avg_resolution=null;
            if(self::table_exists($hc_table)) $resolved+=(int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$hc_table} WHERE assigned_agent_id=%d AND status IN ('closed','archived') AND COALESCE(last_activity,created_at)>=%s",$id,$cutoff
            ));
            if(self::table_exists($hck_table)) {
                $resolved+=(int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$hck_table} WHERE COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))=%d AND status IN ('resolved','closed') AND COALESCE(resolved_at,closed_at,updated_at)>=%s",$id,$cutoff
                ));
                $now_sql=current_time('mysql');
                $overdue=(int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$hck_table} WHERE COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))=%d AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply') AND ((sla_first_responded_at IS NULL AND sla_first_response_due_at IS NOT NULL AND sla_first_response_due_at<%s) OR (sla_resolution_due_at IS NOT NULL AND sla_resolution_due_at<%s))",$id,$now_sql,$now_sql
                ));
                if(self::table_exists($hck_messages)) $avg_response=$wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(TIMESTAMPDIFF(SECOND,x.created_at,fr.first_reply_at))/60 FROM {$hck_table} x
                     INNER JOIN (SELECT ticket_id,MIN(created_at) AS first_reply_at FROM {$hck_messages} WHERE is_admin=1 AND is_internal=0 GROUP BY ticket_id) fr ON fr.ticket_id=x.id
                     WHERE COALESCE(NULLIF(x.agent_id,0),NULLIF(x.assigned_to,0))=%d AND x.created_at>=%s AND fr.first_reply_at>=x.created_at",$id,$cutoff
                ));
                $avg_resolution=$wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(TIMESTAMPDIFF(SECOND,created_at,COALESCE(resolved_at,closed_at)))/60 FROM {$hck_table}
                     WHERE COALESCE(NULLIF(agent_id,0),NULLIF(assigned_to,0))=%d
                       AND (merged_into IS NULL OR merged_into=0)
                       AND COALESCE(resolved_at,closed_at)>=%s
                       AND COALESCE(resolved_at,closed_at)>created_at",$id,$cutoff
                ));
            }
            $hck_eligible=user_can($id,'manage_options') || user_can($id,'hck_reply_tickets') || user_can($id,'hc_manage_ai_escalations')
                || array_intersect(array('administrator','shop_manager','hc_support_agent'),(array)$u->roles);
            $out[]=array('id'=>$id,'name'=>(string)($u->display_name?:$u->user_login),'login'=>(string)$u->user_login,'email'=>(string)$u->user_email,
                'online'=>(bool)$online,'cooldown'=>(bool)$cooldown,'active'=>$load>=PHP_INT_MAX?null:(int)$load,'capacity'=>(int)$capacity,
                'can_receive'=>(bool)($online&&!$cooldown&&$load<$capacity),'hc_eligible'=>in_array($id,$hc_ids,true),'hck_eligible'=>(bool)$hck_eligible,
                'utilisation'=>$load<PHP_INT_MAX?min(100,(int)round(($load/max(1,$capacity))*100)):null,
                'resolved_30d'=>$resolved,'overdue'=>$overdue,'avg_response_minutes'=>$avg_response!==null?(float)$avg_response:null,'avg_resolution_minutes'=>$avg_resolution!==null?(float)$avg_resolution:null);
        }
        return $out;
    }
    private static function tickets($days) {
        global $wpdb;
        $hc=array(); $hck=array(); $ht=$wpdb->prefix.'hc_ai_escalations'; $tt=$wpdb->prefix.'hck_tickets';
        if(self::table_exists($ht)) {
            $rows=$wpdb->get_results("SELECT id,ai_title,visitor_name,visitor_email,issue,priority,status,assigned_agent_id,assigned_agent_name,created_at,last_activity FROM {$ht} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email') ORDER BY COALESCE(last_activity,created_at) DESC,id DESC LIMIT 150",ARRAY_A);
            foreach((array)$rows as $r) {
                $id=(int)$r['id'];
                $hc[]=array('id'=>$id,'source'=>'helpcenter','number'=>'HC-'.$id,'subject'=>(string)($r['ai_title']?:wp_trim_words((string)$r['issue'],12,'…')),
                    'customer'=>(string)($r['visitor_name']?:'Visitor'),'email'=>(string)$r['visitor_email'],'status'=>(string)$r['status'],
                    'priority'=>(string)($r['priority']?:'normal'),'agent_id'=>(int)$r['assigned_agent_id'],'agent_name'=>(string)$r['assigned_agent_name'],
                    'created_at'=>(string)$r['created_at'],'updated_at'=>(string)($r['last_activity']?:$r['created_at']),
                    'url'=>home_url('/support-agent/?tab=assigned&ticket='.$id));
            }
        }
        if(self::table_exists($tt)) {
            $rows=$wpdb->get_results("SELECT id,ticket_number,subject,customer_name,customer_email,priority,status,agent_id,assigned_to,created_at,updated_at,sla_first_response_due_at,sla_first_responded_at,sla_resolution_due_at,resolved_at,closed_at FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply','resolved','closed') ORDER BY updated_at DESC,id DESC LIMIT 150",ARRAY_A);
            $names=array();
            foreach(self::staff_ids() as $id){$u=get_userdata($id);if($u)$names[$id]=$u->display_name?:$u->user_login;}
            foreach((array)$rows as $r) {
                $id=(int)$r['id']; $agent=(int)($r['agent_id']?:$r['assigned_to']);
                $due=!empty($r['sla_first_responded_at'])?(string)$r['sla_resolution_due_at']:(string)($r['sla_first_response_due_at']?:$r['sla_resolution_due_at']);
                $complete=in_array((string)$r['status'],array('resolved','closed'),true);
                $sla_overdue=!$complete && $due!=='' && strcmp($due,current_time('mysql'))<0;
                $hck[]=array('id'=>$id,'source'=>'hck','number'=>(string)$r['ticket_number'],'subject'=>(string)$r['subject'],'customer'=>(string)($r['customer_name']?:'Customer'),
                    'email'=>(string)$r['customer_email'],'status'=>(string)$r['status'],'priority'=>(string)($r['priority']?:'normal'),
                    'agent_id'=>$agent,'agent_name'=>$agent?($names[$agent]??'Agent #'.$agent):'Unassigned','created_at'=>(string)$r['created_at'],'updated_at'=>(string)$r['updated_at'],
                    'sla_due'=>$due,'sla_overdue'=>(bool)$sla_overdue,'url'=>home_url('/ticket/admin/view/'.$id.'/'));
            }
        }
        $cutoff=wp_date('Y-m-d H:i:s',current_time('timestamp',true)-($days*DAY_IN_SECONDS));
        $hc_done=self::table_exists($ht)?(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ht} WHERE status IN ('closed','archived') AND COALESCE(closed_at,last_activity,created_at)>=%s",$cutoff)):0;
        $hck_done=self::table_exists($tt)?(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tt} WHERE status IN ('resolved','closed') AND COALESCE(resolved_at,closed_at,updated_at)>=%s",$cutoff)):0;
        return array('helpcenter'=>$hc,'hck'=>$hck,'completed'=>array('helpcenter'=>$hc_done,'hck'=>$hck_done,'total'=>$hc_done+$hck_done));
    }
    private static function summary($tickets,$agents) {
        global $wpdb; $ht=$wpdb->prefix.'hc_ai_escalations'; $tt=$wpdb->prefix.'hck_tickets';
        $hu=$ha=$hw=$tu=$ta=$tw=$overdue=0;
        $hc_queue_total=0; $hck_queue_total=0;
        if(self::table_exists($ht)) {
            $hc_queue_total=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE status IN ('queued','active','waiting_agent','waiting_customer','pending_email')");
        }
        if(self::table_exists($tt)) {
            $hck_queue_total=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply')");
        }
        if(self::table_exists($ht)) {
            $hu=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE assigned_agent_id=0 AND status IN ('queued','active','waiting_agent','waiting_customer','pending_email')");
            $ha=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE status IN ('active','waiting_agent')");
            $hw=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$ht} WHERE status IN ('waiting_customer','pending_email')");
        }
        if(self::table_exists($tt)) {
            $tu=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (agent_id IS NULL OR agent_id=0) AND (assigned_to IS NULL OR assigned_to=0) AND (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')");
            $ta=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress')");
            $tw=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status='awaiting_reply'");
            $now=current_time('mysql');
            $overdue=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tt} WHERE (merged_into IS NULL OR merged_into=0) AND status IN ('open','in_progress','awaiting_reply') AND ((sla_first_responded_at IS NULL AND sla_first_response_due_at IS NOT NULL AND sla_first_response_due_at<%s) OR (sla_resolution_due_at IS NOT NULL AND sla_resolution_due_at<%s))",$now,$now));
        }
        $online=count(array_filter($agents,function($a){return !empty($a['online']);}));
        $ready=count(array_filter($agents,function($a){return !empty($a['can_receive']);}));
        $workload=0; foreach($agents as $a) if(is_numeric($a['active']))$workload+=(int)$a['active'];
        return array('queue_total'=>$hc_queue_total+$hck_queue_total,'hc_queue_total'=>$hc_queue_total,'hck_queue_total'=>$hck_queue_total,
            'unassigned'=>$hu+$tu,'active'=>$ha+$ta,'waiting_customer'=>$hw+$tw,'overdue'=>$overdue,'online_agents'=>$online,'assignable_agents'=>$ready,
            'agent_count'=>count($agents),'hc_unassigned'=>$hu,'hck_unassigned'=>$tu,'hc_active'=>$ha,'hck_active'=>$ta,'hc_waiting'=>$hw,'hck_waiting'=>$tw,
            'combined_workload'=>$workload,'completed'=>$tickets['completed']['total']);
    }
    public static function snapshot_ajax() {
        self::guard(); $days=absint($_POST['range']??30); if(!in_array($days,array(7,30,90),true))$days=30;
        $agents=self::agents(); $tickets=self::tickets($days);
        wp_send_json_success(array('summary'=>self::summary($tickets,$agents),'agents'=>$agents,'tickets'=>$tickets,
            'settings'=>array('assignment_strategy'=>class_exists('HC_Core')?HC_Core::get_setting('hc_ai_support_assignment_strategy','least_workload'):'least_workload',
                'cooldown_minutes'=>class_exists('HC_Core')?absint(HC_Core::get_setting('hc_ai_support_assignment_interval_minutes','7')):7,
                'agent_ids'=>class_exists('HC_Core')?(string)HC_Core::get_setting('hc_ai_support_agent_ids',''):''),
            'generated_at'=>current_time('mysql')));
    }
    public static function save_capacity_ajax() {
        self::guard(); $id=absint($_POST['agent_id']??0); $capacity=absint($_POST['capacity']??0); $u=$id?get_userdata($id):false;
        $eligible=$u&&(user_can($id,'manage_options')||user_can($id,'hc_agent_portal_access')||user_can($id,'hc_manage_ai_escalations')||user_can($id,'hck_reply_tickets')||in_array('hc_support_agent',(array)$u->roles,true));
        if(!$eligible||$capacity<1||$capacity>500)wp_send_json_error(array('message'=>'Choose a valid support agent and a capacity from 1 to 500.'),400);
        if(!function_exists('hck_sync_agent_workload_capacity')||!hck_sync_agent_workload_capacity($id,$capacity))wp_send_json_error(array('message'=>'The shared capacity could not be saved.'),500);
        wp_send_json_success(array('message'=>'Shared workload capacity saved.','capacity'=>$capacity));
    }
    public static function save_assignment_ajax() {
        self::guard(); $strategy=sanitize_key(wp_unslash($_POST['strategy']??'least_workload')); $cooldown=absint($_POST['cooldown']??7);
        if($strategy!=='least_workload'||$cooldown>240)wp_send_json_error(array('message'=>'Choose balanced assignment and a cooldown from 0 to 240 minutes.'),400);
        if(!class_exists('HC_Core'))wp_send_json_error(array('message'=>'Support settings are unavailable.'),503);
        HC_Core::update_setting('hc_ai_support_assignment_strategy','least_workload');
        HC_Core::update_setting('hc_ai_support_assignment_interval_minutes',(string)$cooldown);
        wp_send_json_success(array('message'=>'Assignment settings saved.'));
    }
}
