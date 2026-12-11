<?php
/**
 * HCK audited customer proxy sessions.
 * A one-time, short-lived handoff token starts a customer session in a separate browser context.
 */
if (!defined('ABSPATH')) exit;

function hck_proxy_table() { global $wpdb; return $wpdb->prefix . 'hck_proxy_audit'; }
function hck_proxy_install_table() {
    if (get_option('hck_proxy_db_version') === '1') return;
    global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php'; $t=hck_proxy_table(); $c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$t} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        session_id VARCHAR(64) NOT NULL,
        customer_id BIGINT(20) UNSIGNED NOT NULL,
        agent_id BIGINT(20) UNSIGNED NOT NULL,
        ticket_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
        event_type VARCHAR(64) NOT NULL,
        object_key VARCHAR(191) NOT NULL DEFAULT '',
        before_value LONGTEXT NULL,
        after_value LONGTEXT NULL,
        ip_address VARCHAR(45) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY  (id), KEY session_id (session_id), KEY customer_id (customer_id), KEY agent_id (agent_id), KEY created_at (created_at)
    ) {$c};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t)) === $t) update_option('hck_proxy_db_version','1',false);
}
add_action('init','hck_proxy_install_table',2);

function hck_proxy_write_audit($event,$object='',$before=null,$after=null,$context=null) {
    global $wpdb; $ctx=$context ?: hck_proxy_context(); if (!$ctx) return false;
    $wpdb->insert(hck_proxy_table(),array(
        'session_id'=>$ctx['sid'],'customer_id'=>(int)$ctx['customer'],'agent_id'=>(int)$ctx['agent'],'ticket_id'=>(int)$ctx['ticket'],
        'event_type'=>sanitize_key($event),'object_key'=>sanitize_text_field((string)$object),
        'before_value'=>is_null($before)?null:wp_json_encode($before),'after_value'=>is_null($after)?null:wp_json_encode($after),
        'ip_address'=>isset($_SERVER['REMOTE_ADDR'])?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'','created_at'=>current_time('mysql')
    )); return $wpdb->insert_id > 0;
}
function hck_proxy_context($require_customer=true) {
    if (empty($_COOKIE['hck_proxy_session'])) return false;
    $encoded=strtr((string)$_COOKIE['hck_proxy_session'],'-_','+/'); $encoded.=str_repeat('=',(4-(strlen($encoded)%4))%4); $raw=base64_decode($encoded,true); if (!$raw || strpos($raw,'|')===false) return false;
    $parts=explode('|',$raw); if (count($parts)!==6) return false;
    list($agent,$customer,$ticket,$expires,$sid,$sig)=$parts;
    $payload=implode('|',array_slice($parts,0,5)); $expected=hash_hmac('sha256',$payload,wp_salt('auth'));
    if (!hash_equals($expected,$sig) || (int)$expires < time()) return false;
    if ($require_customer && get_current_user_id() !== (int)$customer) return false;
    return array('agent'=>(int)$agent,'customer'=>(int)$customer,'ticket'=>(int)$ticket,'expires'=>(int)$expires,'sid'=>sanitize_key($sid));
}
function hck_proxy_is_active() { return (bool)hck_proxy_context(true); }

function hck_proxy_start_link() {
    if (!is_user_logged_in() || !function_exists('hck_is_agent') || !hck_is_agent()) wp_die('Agent access required.',403);
    $ticket_id=absint($_REQUEST['ticket_id']??0); check_admin_referer('hck_proxy_start_'.$ticket_id);
    $ticket=hck_get_ticket($ticket_id); if (!$ticket || !hck_user_can_access_ticket($ticket)) wp_die('You are not authorized to access this customer.',403);
    $customer_id=(int)hck_get_ticket_user_id($ticket); if (!$customer_id || !get_userdata($customer_id)) wp_die('Proxy login is available only for registered customer accounts.',400);
    $token=wp_generate_password(64,false,false); $data=array('agent'=>get_current_user_id(),'customer'=>$customer_id,'ticket'=>$ticket_id,'expires'=>time()+120,'token_hash'=>hash('sha256',$token));
    set_transient('hck_proxy_token_'.hash('sha256',$token),$data,120);
    $url=home_url('/ticket/proxy/'.$token.'/');
    nocache_headers(); header('X-Robots-Tag: noindex, nofollow',true);
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Customer proxy link</title><style>body{margin:0;background:#f4f6fb;color:#1e293b;font:14px/1.55 system-ui,sans-serif}.wrap{max-width:680px;margin:9vh auto;padding:28px;background:#fff;border:1px solid #e1e7f0;border-radius:18px;box-shadow:0 14px 40px #1e293b12}.tag{color:#5146bd;font-weight:800;font-size:11px;letter-spacing:.1em;text-transform:uppercase}h1{font-size:23px;margin:8px 0}p{color:#64748b}.url{display:flex;gap:8px;margin:18px 0}.url input{flex:1;min-width:0;padding:12px;border:1px solid #d8deea;border-radius:9px;color:#334155}.url button{border:0;border-radius:9px;padding:0 16px;background:#5146bd;color:white;font-weight:700;cursor:pointer}.warn{padding:12px 14px;border-radius:10px;background:#fff7ed;color:#9a3412;font-size:12px}.meta{font-size:12px;color:#64748b}</style></head><body><main class="wrap"><div class="tag">HCK secure proxy session</div><h1>Customer access link generated</h1><p>This one-time link expires in 2 minutes and can be used only once. Copy it and paste it into a private/incognito window. The website cannot open Incognito automatically.</p><div class="url"><input id="proxyUrl" readonly value="'.esc_attr($url).'"><button type="button" id="copyProxy">Copy link</button></div><div class="warn">The proxy session is limited to 1 hour. Checkout, order creation and order cancellation are blocked. Actions made in the customer account are recorded in Customer 360.</div><p class="meta">Customer: '.esc_html($customer_id).' · Ticket: '.esc_html(hck_get_ticket_number($ticket)).'</p></main><script>document.getElementById("copyProxy").addEventListener("click",function(){var i=document.getElementById("proxyUrl");i.select();if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(i.value).then(()=>this.textContent="Copied");}else{document.execCommand("copy");this.textContent="Copied";}});</script></body></html>';
    exit;
}
add_action('admin_post_hck_proxy_start','hck_proxy_start_link');
add_action('hck_proxy_release_token_claim','hck_proxy_release_token_claim',10,1);

function hck_proxy_release_token_claim($option_name) { delete_option($option_name); }
function hck_proxy_consume_token($token) {
    if (!preg_match('/^[A-Za-z0-9]{64}$/',$token)) return false;
    $hash=hash('sha256',$token); $claim='hck_proxy_used_'.$hash;
    if (!add_option($claim, time(), '', false)) return false;
    if (!wp_next_scheduled('hck_proxy_release_token_claim',array($claim))) wp_schedule_single_event(time()+600,'hck_proxy_release_token_claim',array($claim));
    $key='hck_proxy_token_'.$hash; $data=get_transient($key); delete_transient($key);
    if (!is_array($data) || empty($data['customer']) || empty($data['agent']) || (int)$data['expires']<time()) return false;
    $customer=get_userdata((int)$data['customer']); if (!$customer) return false;
    $sid=wp_generate_password(32,false,false); $expires=time()+HOUR_IN_SECONDS;
    $payload=(int)$data['agent'].'|'.(int)$data['customer'].'|'.(int)$data['ticket'].'|'.$expires.'|'.$sid;
    $signed=$payload.'|'.hash_hmac('sha256',$payload,wp_salt('auth'));
    $cookie=rtrim(strtr(base64_encode($signed),'+/','-_'),'=');
    setcookie('hck_proxy_session',$cookie,array('expires'=>$expires,'path'=>COOKIEPATH ?: '/','domain'=>COOKIE_DOMAIN ?: '','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'));
    $_COOKIE['hck_proxy_session']=$cookie;
    wp_set_current_user((int)$data['customer']); wp_set_auth_cookie((int)$data['customer'],false,is_ssl());
    hck_proxy_write_audit('proxy_session_started','session',null,array('expires'=>wp_date('Y-m-d H:i:s',$expires)),array('agent'=>(int)$data['agent'],'customer'=>(int)$data['customer'],'ticket'=>(int)$data['ticket'],'sid'=>$sid));
    return true;
}

function hck_proxy_route($page) {
    if ($page!=='proxy') return false;
    nocache_headers(); header('X-Robots-Tag: noindex, nofollow',true);
    $token=(string)get_query_var('hck_proxy_token');
    if (!hck_proxy_consume_token($token)) { status_header(403); wp_die('This proxy login link is invalid, expired, or has already been used. Generate a new link from Customer 360.'); }
    wp_safe_redirect(function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):home_url('/my-account/')); exit;
}
add_action('template_redirect',function(){ hck_proxy_route(get_query_var('hck_page')); },0);

// Proxy sessions cannot enter WordPress administration or use the admin bar.
add_action('admin_init',function(){ if (hck_proxy_is_active() && !wp_doing_ajax()) { wp_safe_redirect(function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):home_url('/my-account/')); exit; } });
add_filter('show_admin_bar',function($show){ return hck_proxy_is_active()?false:$show; },99);

// Hard-block purchase and customer cancellation actions while proxying.
add_action('woocommerce_checkout_process',function(){ if (hck_proxy_is_active()) { hck_proxy_write_audit('blocked_checkout_attempt','checkout',null,array('result'=>'blocked')); if (function_exists('wc_add_notice')) wc_add_notice('Checkout is disabled during a support proxy session.','error'); } },1);
add_action('woocommerce_before_cancel_order',function($order_id){if(hck_proxy_is_active()){hck_proxy_write_audit('blocked_order_cancellation','order',(int)$order_id,array('result'=>'blocked'));wp_die('Order cancellation is disabled during a support proxy session.', 'Action restricted', array('response'=>403));}},1);
add_filter('woocommerce_valid_order_statuses_for_cancel',function($statuses,$order){ return hck_proxy_is_active()?array():$statuses; },99,2);
add_filter('woocommerce_can_cancel_order',function($can,$order){ return hck_proxy_is_active()?false:$can; },99,2);
add_action('template_redirect',function(){
    if (!hck_proxy_is_active()) return;
    if ((function_exists('is_checkout') && is_checkout() && !(function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-received'))) || (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay'))) { wp_safe_redirect(function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):home_url('/my-account/')); exit; }
    if (isset($_REQUEST['cancel_order']) || (isset($_REQUEST['action']) && sanitize_key(wp_unslash($_REQUEST['action']))==='woocommerce_cancel_order')) { hck_proxy_write_audit('blocked_order_cancellation','order',null,array('result'=>'blocked')); wp_safe_redirect(function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):home_url('/my-account/')); exit; }
},1);
add_filter('rest_pre_dispatch',function($result,$server,$request){
    if (!hck_proxy_is_active()) return $result;
    $route=$request->get_route(); $method=strtoupper($request->get_method());
    if (preg_match('#^/wc/store/v[0-9]+/checkout#',$route) || (preg_match('#^/wc/v[0-9]+/orders(?:/|$)#',$route) && in_array($method,array('POST','PUT','PATCH','DELETE'),true))) return new WP_Error('hck_proxy_restricted','Order creation and modification are disabled during support proxy sessions.',array('status'=>403));
    return $result;
},99,3);


add_filter('auth_cookie_expiration',function($seconds,$user_id,$remember){$ctx=hck_proxy_context(false);return ($ctx && (int)$user_id===$ctx['customer'])?HOUR_IN_SECONDS:$seconds;},99,3);
add_action('wp_footer',function(){
    $ctx=hck_proxy_context(true); if(!$ctx) return; $agent=get_userdata($ctx['agent']);
    echo '<div class="hck-proxy-session-banner" role="status"><strong>Support proxy session</strong><span>Customer account view · Agent: '.esc_html($agent?$agent->display_name:('Agent #'.$ctx['agent'])).'</span><span>Purchases and order cancellations are disabled.</span></div>';
    echo '<style>.hck-proxy-session-banner{position:fixed;z-index:999999;left:12px;right:12px;bottom:12px;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;padding:10px 14px;border:1px solid #b8c5ff;border-radius:12px;background:#172554;color:#fff;box-shadow:0 8px 28px #0f172a35;font:600 12px/1.4 system-ui,sans-serif}.hck-proxy-session-banner strong{color:#c7d2fe}.hck-proxy-session-banner span{color:#e2e8f0}</style>';
},99);

// Record customer profile and account metadata changes without recording passwords or secrets.
function hck_proxy_safe_value($value) {
    if (is_scalar($value) || is_null($value)) return is_string($value)?substr(wp_strip_all_tags($value),0,1000):$value;
    return '[structured value]';
}
function hck_proxy_meta_audit($check,$object_id,$meta_key,$meta_value,$extra='') {
    $ctx=hck_proxy_context(true); if (!$ctx || (int)$object_id!==$ctx['customer']) return $check;
    $key=(string)$meta_key; if (preg_match('/pass|token|secret|key|session|auth|nonce/i',$key)) return $check;
    $before=hck_proxy_safe_value(get_user_meta((int)$object_id,$key,true));
    hck_proxy_write_audit('customer_meta_changed',$key,$before,hck_proxy_safe_value($meta_value),$ctx); return $check;
}
add_filter('add_user_metadata','hck_proxy_meta_audit',10,5);
add_filter('update_user_metadata','hck_proxy_meta_audit',10,5);
add_filter('delete_user_metadata',function($check,$object_id,$meta_key,$meta_value,$delete_all=false){$ctx=hck_proxy_context(true);if($ctx&&(int)$object_id===$ctx['customer']&&!preg_match('/pass|token|secret|key|session|auth|nonce/i',(string)$meta_key))hck_proxy_write_audit('customer_meta_deleted',(string)$meta_key,null,null,$ctx);return $check;},10,5);
add_action('wp_set_password',function($password,$user_id){$ctx=hck_proxy_context(true);if($ctx&&(int)$user_id===$ctx['customer'])hck_proxy_write_audit('customer_password_changed','account_security',null,array('password'=>'changed'),$ctx);},10,2);
add_action('profile_update',function($user_id,$old_user_data){$ctx=hck_proxy_context(true);if(!$ctx||(int)$user_id!==$ctx['customer'])return;$u=get_userdata($user_id);if(!$u)return;hck_proxy_write_audit('customer_profile_updated','profile',array('display_name'=>$old_user_data->display_name,'email'=>$old_user_data->user_email),array('display_name'=>$u->display_name,'email'=>$u->user_email),$ctx);},10,2);
add_action('woocommerce_customer_save_address',function($user_id,$address_type){$ctx=hck_proxy_context(true);if(!$ctx||(int)$user_id!==$ctx['customer'])return;$keys=array('first_name','last_name','company','address_1','address_2','city','state','postcode','country','phone');$after=array();foreach($keys as $key){$v=get_user_meta($user_id,$address_type.'_'.$key,true);if($key==='phone'||$key==='address_1'||$key==='address_2')$after[$key]=$v!==''?'[updated]':'';else $after[$key]=hck_proxy_safe_value($v);}hck_proxy_write_audit('customer_address_updated',$address_type,null,$after,$ctx);},10,2);
add_action('wp_logout',function($user_id){$ctx=hck_proxy_context(false);if(!$ctx||(int)$user_id!==$ctx['customer'])return;hck_proxy_write_audit('proxy_session_ended','session',null,array('ended'=>true),$ctx);setcookie('hck_proxy_session','',array('expires'=>time()-HOUR_IN_SECONDS,'path'=>COOKIEPATH ?: '/','domain'=>COOKIE_DOMAIN ?: '','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax'));unset($_COOKIE['hck_proxy_session']);},1);
