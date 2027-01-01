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

    private static function admin_guard() {
        if (!current_user_can('manage_options') || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
    }

    public static function submit() {
        self::agent_guard();
        $uid = get_current_user_id();
        $rate_key = 'hc_agent_bug_report_rate_' . $uid;
        $rate = (int) get_transient($rate_key);
        if ($rate >= 5) wp_send_json_error(array('message' => 'You have submitted several reports recently. Please wait before sending another.'), 429);

        $types = array('bug','technical','display','realtime','attachment','other');
        $type = sanitize_key(wp_unslash($_POST['report_type'] ?? 'other'));
        if (!in_array($type, $types, true)) $type = 'other';
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $description = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));
        $title_length = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        $description_length = function_exists('mb_strlen') ? mb_strlen($description) : strlen($description);
        if ($title === '' || $title_length > 190 || $description === '' || $description_length < 12 || $description_length > 8000) {
            wp_send_json_error(array('message' => 'Add a short title and describe the problem in at least 12 characters (maximum 8,000).'), 400);
        }

        $page_url = esc_url_raw(wp_unslash($_POST['page_url'] ?? ''));
        $site_host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $page_host = wp_parse_url($page_url, PHP_URL_HOST);
        if ($page_url && $page_host && strtolower($page_host) !== strtolower($site_host)) $page_url = '';
        $ticket = sanitize_text_field(wp_unslash($_POST['ticket_reference'] ?? ''));
        $ticket = function_exists('mb_substr') ? mb_substr($ticket, 0, 100) : substr($ticket, 0, 100);
        $browser = sanitize_text_field(wp_unslash($_POST['browser_info'] ?? ''));
        $browser = function_exists('mb_substr') ? mb_substr($browser, 0, 500) : substr($browser, 0, 500);

        global $wpdb;
        $now = current_time('mysql');
        $saved = $wpdb->insert(self::table(), array(
            'user_id' => $uid,
            'report_type' => $type,
            'title' => $title,
            'description' => $description,
            'page_url' => $page_url,
            'ticket_reference' => $ticket,
            'browser_info' => $browser,
            'status' => 'new',
            'created_at' => $now,
            'updated_at' => $now,
        ), array('%d','%s','%s','%s','%s','%s','%s','%s','%s','%s'));
        if (!$saved) wp_send_json_error(array('message' => 'The report could not be saved. Please try again.'), 500);
        set_transient($rate_key, $rate + 1, HOUR_IN_SECONDS);
        wp_send_json_success(array('message' => 'Your report has been sent to the support administrators.', 'report_id' => (int) $wpdb->insert_id));
    }

    public static function admin_action() {
        self::admin_guard();
        global $wpdb;
        $table = self::table();
        $task = sanitize_key(wp_unslash($_POST['task'] ?? 'list'));
        if ($task === 'status') {
            $id = absint($_POST['report_id'] ?? 0);
            $status = sanitize_key(wp_unslash($_POST['status'] ?? 'new'));
            if (!$id || !in_array($status, array('new','in_review','resolved'), true)) {
                wp_send_json_error(array('message' => 'Choose a valid report and status.'), 400);
            }
            $updated = $wpdb->update($table, array('status' => $status, 'updated_at' => current_time('mysql')), array('id' => $id), array('%s','%s'), array('%d'));
            if ($updated === false) wp_send_json_error(array('message' => 'The report status could not be updated.'), 500);
            wp_send_json_success(array('message' => 'Report status updated.'));
        }
        $rows = $wpdb->get_results("SELECT r.*, u.display_name, u.user_email, u.user_login FROM {$table} r LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id ORDER BY FIELD(r.status,'new','in_review','resolved'), r.created_at DESC LIMIT 60");
        $out = array();
        foreach ((array) $rows as $row) {
            $out[] = array(
                'id' => (int) $row->id,
                'agent' => (string) ($row->display_name ?: $row->user_login ?: 'Former user'),
                'email' => (string) $row->user_email,
                'type' => (string) $row->report_type,
                'title' => (string) $row->title,
                'description' => (string) $row->description,
                'page_url' => (string) $row->page_url,
                'ticket_reference' => (string) $row->ticket_reference,
                'browser_info' => (string) $row->browser_info,
                'status' => (string) $row->status,
                'created_at' => (string) $row->created_at,
            );
        }
        wp_send_json_success(array('reports' => $out));
    }

    public static function render_agent_button($nonce, $ajax_url) {
        ?>
        <div class="hc-agent-bug-report-control" id="hcAgentBugReportControl">
            <button type="button" id="hcAgentBugReportOpen"><i class="fa-regular fa-flag" aria-hidden="true"></i><span>Report a problem</span></button>
            <section id="hcAgentBugReportDialog" role="dialog" aria-modal="true" aria-labelledby="hcAgentBugReportTitle" hidden>
                <div class="hc-agent-bug-report-backdrop" data-hc-bug-close></div>
                <div class="hc-agent-bug-report-card">
                    <header><div><small>AGENT SUPPORT</small><h2 id="hcAgentBugReportTitle">Report a problem</h2><p>Send a technical issue or unexpected behaviour to the support administrators.</p></div><button type="button" data-hc-bug-close aria-label="Close report form"><i class="fa-solid fa-xmark"></i></button></header>
                    <form id="hcAgentBugReportForm">
                        <label>Issue category<select name="report_type"><option value="bug">Bug / unexpected behaviour</option><option value="technical">Technical problem</option><option value="display">Layout or display issue</option><option value="realtime">Realtime / notification issue</option><option value="attachment">Image or attachment issue</option><option value="other">Other</option></select></label>
                        <label>Short title<input name="title" maxlength="190" required placeholder="e.g. Image upload fails in HCK reply"></label>
                        <label>What happened?<textarea name="description" rows="5" maxlength="8000" required placeholder="Describe what you expected, what actually happened, and the steps to reproduce it."></textarea></label>
                        <label>Related ticket (optional)<input name="ticket_reference" maxlength="100" placeholder="Ticket ID or reference"></label>
                        <div class="hc-agent-bug-report-context"><i class="fa-solid fa-circle-info"></i><span>Current page and browser details are included to help diagnose the issue. Do not include passwords or private customer data.</span></div>
                        <div class="hc-agent-bug-report-status" id="hcAgentBugReportStatus" role="status" aria-live="polite"></div>
                        <footer><button type="button" data-hc-bug-close>Cancel</button><button type="submit" class="primary" id="hcAgentBugReportSubmit"><i class="fa-solid fa-paper-plane"></i> Send report</button></footer>
                    </form>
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
        #hcAgentBugReportForm footer{display:flex;justify-content:flex-end;gap:8px;padding-top:4px}
        #hcAgentBugReportForm footer button{min-height:36px;padding:8px 12px;border:1px solid #e0e5ee;border-radius:9px;background:#fff;color:#5d6980;font-size:10px;font-weight:750;cursor:pointer}
        #hcAgentBugReportForm footer button.primary{border-color:#5046b9;background:#5146bd;color:#fff}
        @media(max-width:600px){#hcAgentBugReportOpen span{display:none}#hcAgentBugReportOpen{width:36px;justify-content:center;padding:0}#hcAgentBugReportDialog{padding:10px}.hc-agent-bug-report-card>header,#hcAgentBugReportForm{padding-right:14px;padding-left:14px}}
        </style>
        <?php
    }

    public static function print_agent_script($nonce, $ajax_url) {
        ?>
        <script id="hc-agent-bug-report-client">
        (function(){
            var root=document.getElementById('hcAgentBugReportControl');if(!root)return;
            var open=root.querySelector('#hcAgentBugReportOpen'),dialog=root.querySelector('#hcAgentBugReportDialog'),form=root.querySelector('#hcAgentBugReportForm'),status=root.querySelector('#hcAgentBugReportStatus'),submit=root.querySelector('#hcAgentBugReportSubmit'),lastFocus=null;
            var nonce=<?php echo wp_json_encode($nonce); ?>,ajax=<?php echo wp_json_encode($ajax_url); ?>;
            function show(){lastFocus=document.activeElement;dialog.hidden=false;document.body.style.overflow='hidden';form.querySelector('[name=report_type]').focus()}
            function close(){dialog.hidden=true;document.body.style.overflow='';if(lastFocus&&lastFocus.focus)lastFocus.focus()}
            open.addEventListener('click',show);dialog.querySelectorAll('[data-hc-bug-close]').forEach(function(b){b.addEventListener('click',close)});
            document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!dialog.hidden)close()});
            form.addEventListener('submit',function(e){
                e.preventDefault();submit.disabled=true;status.textContent='Sending report…';
                var fd=new FormData(form);fd.append('action','hc_agent_bug_report_submit');fd.append('nonce',nonce);
                fd.append('page_url',window.location.href);fd.append('browser_info',navigator.userAgent||'');
                fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()}).then(function(r){
                    if(!r.success)throw new Error(r.data&&r.data.message||'The report could not be sent.');
                    status.textContent=r.data.message+' Reference #'+r.data.report_id+'.';form.reset();
                    submit.disabled=true;window.setTimeout(close,1800);
                }).catch(function(e){status.textContent=e.message||'The report could not be sent.';submit.disabled=false});
            });
            dialog.addEventListener('click',function(e){if(e.target===dialog)close()});
        })();
        </script>
        <?php
    }

    public static function render_admin_panel() {
        if (!current_user_can('manage_options')) return;
        ?>
        <section class="hc-agents-card hc-agent-bug-admin" id="hc-agent-bug-reports">
            <div class="hc-agents-card-head"><div><span class="hc-agents-kicker">PRODUCT QUALITY</span><h2>Agent bug reports</h2><p>Review technical issues and UI problems reported by support agents, then track triage status.</p></div><span class="hc-agents-head-icon"><i class="fa-solid fa-bug"></i></span></div>
            <div class="hc-agent-bug-admin-toolbar"><span>Newest reports first · up to 60 recent reports</span><button type="button" class="button" id="hc-agent-bug-refresh"><i class="fa-solid fa-rotate"></i> Refresh</button></div>
            <div id="hc-agent-bug-list" aria-live="polite"><p class="description">Loading agent reports…</p></div>
        </section>
        <style>
        #hc-agents-admin .hc-agent-bug-admin{margin:0 0 18px}
        #hc-agents-admin .hc-agent-bug-admin-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px;color:#8490a2;font-size:10px}
        #hc-agents-admin .hc-agent-bug-row{display:grid;grid-template-columns:minmax(0,1fr) 150px;gap:12px;padding:13px 0;border-bottom:1px solid #edf0f5}
        #hc-agents-admin .hc-agent-bug-main{min-width:0}
        #hc-agents-admin .hc-agent-bug-main strong{display:block;color:#2e3b52;font-size:12px;overflow-wrap:anywhere}
        #hc-agents-admin .hc-agent-bug-main small{display:block;margin-top:3px;color:#8792a4;font-size:9px;overflow-wrap:anywhere}
        #hc-agents-admin .hc-agent-bug-main p{margin:8px 0;color:#637188;font-size:11px;line-height:1.55;white-space:pre-wrap;overflow-wrap:anywhere}
        #hc-agents-admin .hc-agent-bug-context{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px;color:#818da0;font-size:9px}
        #hc-agents-admin .hc-agent-bug-context a{color:#5146bd}
        #hc-agents-admin .hc-agent-bug-actions{display:grid;align-content:start;gap:6px}
        #hc-agents-admin .hc-agent-bug-actions select{width:100%;min-height:34px;border:1px solid #dfe5ef;border-radius:8px;background:#fff;font-size:10px}
        #hc-agents-admin .hc-agent-bug-actions button{min-height:31px}
        @media(max-width:640px){#hc-agents-admin .hc-agent-bug-row{grid-template-columns:1fr}#hc-agents-admin .hc-agent-bug-actions{grid-template-columns:1fr auto;align-items:center}}
        </style>
        <script>
        (function(){
            var root=document.getElementById('hc-agents-admin');if(!root)return;
            var list=root.querySelector('#hc-agent-bug-list'),status=root.querySelector('#hc-agent-bug-status'),refresh=root.querySelector('#hc-agent-bug-refresh');
            var ajax=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('hc_nonce')); ?>;
            function request(task,data){var fd=new FormData();fd.append('action','hc_agent_bug_report_admin');fd.append('nonce',nonce);fd.append('task',task);Object.keys(data||{}).forEach(function(k){fd.append(k,data[k])});return fetch(ajax,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()})}
            function el(tag,cls,value){var n=document.createElement(tag);if(cls)n.className=cls;if(value!==undefined)n.textContent=value;return n}
            function safeLink(url){try{var x=new URL(url,window.location.origin);return x.origin===window.location.origin?x.href:''}catch(e){return ''}}
            function load(){request('list',{}).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Could not load reports');list.innerHTML='';var rows=r.data.reports||[];if(!rows.length){list.appendChild(el('p','description','No agent bug reports have been submitted.'));return;}rows.forEach(function(a){var row=el('article','hc-agent-bug-row'),main=el('div','hc-agent-bug-main'),title=el('strong','',a.title),meta=el('small','', '#'+a.id+' · '+a.agent+' · '+a.email+' · '+a.type+' · '+a.created_at),desc=el('p','',a.description),ctx=el('div','hc-agent-bug-context');main.append(title,meta,desc);if(a.ticket_reference)ctx.appendChild(el('span','','Ticket: '+a.ticket_reference));if(a.browser_info)ctx.appendChild(el('span','',a.browser_info));var url=safeLink(a.page_url);if(url){var link=el('a','','Open reported page');link.href=url;link.target='_blank';link.rel='noopener noreferrer';ctx.appendChild(link)}if(ctx.childNodes.length)main.appendChild(ctx);var actions=el('div','hc-agent-bug-actions'),select=el('select'),opts=[['new','New'],['in_review','In review'],['resolved','Resolved']];opts.forEach(function(o){var op=el('option','',o[1]);op.value=o[0];select.appendChild(op)});select.value=a.status;var button=el('button','button','Update status');button.type='button';button.addEventListener('click',function(){button.disabled=true;request('status',{report_id:a.id,status:select.value}).then(function(v){if(!v.success)throw new Error(v.data&&v.data.message||'Status update failed');load()}).catch(function(e){button.disabled=false;button.title=e.message})});actions.append(select,button);row.append(main,actions);list.appendChild(row)});}).catch(function(e){list.textContent=e.message||'Reports could not be loaded.'})}
            if(refresh)refresh.addEventListener('click',load);load();
        })();
        </script>
        <?php
    }
}
