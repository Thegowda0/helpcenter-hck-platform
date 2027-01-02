<?php
/**
 * Plugin Name: HelpCenter + HCK Support Platform
 * Description: Standalone HelpCenter knowledge base, human support workspace, HCK ticket system, and Cloudflare storage integration.
 * Version: 0.2.76
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Text Domain: helpcenter-hck-platform
 */

// v0.2.76: Add audited product queue removal, canonical Agent Profiles, deleted-account history and responsive Control Panel layouts.
// v0.2.70: Finish remaining PDF/pasted-brief fixes for SEO icons, admin settings navigation, AI/email responsive controls and scoped notices.
// v0.2.69: Implement PDF-directed functional repairs for AI conversation controls, admin table sorting and agent notification sound authority.
// v0.2.68: Complete the requested admin/mobile CSS audit, repair detached agent-menu styling, and fix remaining ticket/search layout edge cases.
// v0.2.67: Improve agent/admin responsive UI, add editable customer OTP email, fix HCK ticket states and search analytics sorting.
// v0.2.66: Isolate admin workspaces at render time and remove duplicated AI analytics/history markup.
// v0.2.65: Restore strict hidden-state handling for top-level and nested Support Operations panels.
// v0.2.64: Restore the previous frontend CSS stack and repair AI configuration HTML boundaries so Ably and Push panels render.
// v0.2.63: Repair escaped configuration markup and earlier responsive stylesheet issues.
// v0.2.62: Exclude realtime and push dependencies from Cloudflare Rocket Loader.
// v0.2.61: Read the Human Support handoff policy once with a safe default.
// v0.2.60: Repair dbDelta schema parsing, migrate reserved job cursor safely and verify registry schema.
// v0.2.58: Repair the Index Manager registry schema before AJAX handlers.

// v0.2.55: Make Knowledge source registry count/rows consistent and expose actionable 409 indexing conflicts.
// v0.2.54: Recover displaced Support Operations panels and enforce one-visible-panel tab navigation.
// v0.2.53: Reconcile live source fingerprints with saved vector metadata and capture Pinecone namespace health before read-only audits.
// v0.2.51: Fix WordPress source type payloads, continue full indexing in resumable batches, and simplify AI knowledge workflows.
// v0.2.47: Guard full-index controls by job family and heartbeat targeted retry leases.
// v0.2.46: Add atomic targeted-retry ownership, strict job-family resume validation and full-index lock renewal.
// v0.2.45: Repair index operation safety, last-good vector preservation, failed-source retrieval gating, registry-aware Unindex, retry/manual continuation and source citation history.
// v0.2.44: Add managed HelpCenter FAQ and opt-in public WordPress sources with live fingerprint validation, source-specific Pinecone audit and AI Index UI controls.
// v0.2.43: Add read-only Pinecone Documents API audit for exact document IDs, chunk metadata, missing/extra vectors and eventual-consistency handling.
// v0.2.42: Add optional scheduled re-indexing, throughput/ETA analytics, manual-rate embedding cost estimates and category/rate-limit retry controls.
// v0.2.41: Add scalable AI Index Manager pagination, persistent source/job registry, pause/resume, targeted retries, chunk previews and integrity reporting.
// v0.2.29: Add twelve fully wired themes, role-aware bubble metadata, centered controls and a parity-matched welcome/AI/human preview.
// v0.2.28: Rebuild mobile-first Bot Customization, unify icon/palette behaviour and remove label/time highlight strips.
// v0.2.27: Put agent/bot sender identity inside bubbles, exclude it from copied text, and enforce saved bubble palettes.
// v0.2.26: Distinguish unconfirmed AI sends from saved turns and expose explicit safe new-message retries.
// v0.2.25: Guard active inline human-handoff checks against stale sessions and duplicate requests.
// v0.2.24: Reconcile AI timeout recovery rows before cursor commit and protect current-turn loading state.
// v0.2.23: Bound visitor RAG latency, guard stale handoff checks and wrap mobile citations.
// v0.2.22: Add actionable human handoff to saved AI failure and timeout recovery messages.
// v0.2.21: Restrict customer citations to exact same-site article sources and sanitize history metadata.
// v0.2.20: Bind article citations to verified live records and canonical URLs.
// v0.2.19: Restore URL-less administrator manual knowledge as eligible RAG evidence without inventing citations.
// v0.2.18: Isolate visitor typing by ticket/session and preserve Agent Desk sender identity on rerender.
// v0.2.17: Remove stale customer-side support presence when its transport is torn down.
// v0.2.16: Make the saved Bot Customization palette authoritative over legacy customer-chat colours.
// v0.1.210: Restore owner-scoped staged customer attachments after refresh and isolate chips by ticket.
// v0.1.209: Add private signed download actions for non-previewable customer attachments.
// v0.1.208: Persist AI isolation per conversation across history switching and keep busy picker selection honest.
// v0.1.207: Keep duplicated/isolated AI tabs out of visitor-history fallback.
// v0.1.206: Commit AI realtime sequence cursors only after transcript message reconciliation.
// v0.1.205: Make customer transcript rendering idempotent, ignore empty records and keep New controls in flow.
// v0.1.204: Add semantic QA cache, follow-up contextualization, KB Health, smart handoff and Markdown article delivery.
// v0.1.203: Align the live chatbot avatar fallback with saved Bot Customization identity.
// v0.1.202: Finalize HelpCenter SEO/AI optimization, versioned chunk migration, CRAG, citation enforcement, and feedback drafts.
// v0.1.200: Place subtle sender labels above bubbles and preserve five-minute sender grouping.
// v0.1.194: Show and reconcile pending Agent Desk attachment messages by stable file identity.
// v0.1.193: Reconcile customer support attachment previews onto optimistic bubbles.
// v0.1.192: Reconcile AI optimistic user bubbles by persisted client-message identity.
// v0.1.191: Isolate duplicated customer tabs and recover terminal realtime clients after resume.
// v0.1.190: Protect customer history switching, pending support sends and copy fallback reporting.
// v0.1.188: Align live bot customization and strengthen lifecycle-aware Pinecone RAG retrieval.
// v0.1.187: Align HCK dispatch, readiness and assignment targets with HCK handling permissions.
// v0.1.186: Align Support Operations HelpCenter eligibility with the live Agent Desk access gate.
// v0.1.185: Restore Support Operations agent details and enforce offline login/logout availability.
// v0.1.167: Make Agent Desk customer-detail and CRM metadata saves require transaction-ready storage and durable realtime invalidation.
// v0.1.166: Keep Agent Desk private-note events metadata-only and transactional on visitor realtime routes.
// v0.1.165: Keep internal HCK attachment storage paths and private R2 keys out of upload responses.
// v0.1.164: Make legacy supervisor replies and private notes transactional; keep internal-note events metadata-only.
// v0.1.163: Make legacy HelpCenter priority changes lock-safe and atomic with transcript/realtime audit.
// v0.1.162: Recheck HCK private-note and customer-note authorization under ticket locks and commit audit history atomically.
// v0.1.161: Recheck HCK priority-change authorization under the ticket row lock and commit the audit row atomically.
// v0.1.160: Persist HelpCenter claim, transfer, close, archive, restore and reopen realtime intents inside their ticket transactions.
// v0.1.159: Prevent Agent Desk customer-detail saves from erasing tags after a failed metadata read.
// v0.1.158: Require HCK public reply realtime outbox persistence before commit and launch delivery after commit.
// v0.1.157: Fail closed when HelpCenter closed-ticket reopen capacity cannot be verified.
// v0.1.156: Commit HelpCenter agent transfers, transcript audits and realtime events atomically.
// v0.1.155: Make customer-history HCK ticket claims audit-atomic and race-safe.
// v0.1.154: Preserve HCK Take ticket eligibility when background refresh fails.
// v0.1.153: Keep HCK Agent Desk composer and Take ticket action safe on load failures.
// v0.1.152: Keep agent conversation content and composer safe when ticket loading fails.
// v0.1.151: Align HCK legacy settings/SLA redirect permissions with Support Operations supervisors.
// v0.1.150: Render HCK customer filenames and toast messages as text, not HTML.
// v0.1.149: Prevent HCK ticket creation from silently dropping failed staged uploads.
// v0.1.148: Allow HCK customer attachment-only replies and show pending file names.
// v0.1.147: Enforce the contact attachment setting in the public upload handler.
// v0.1.146: Align the HelpCenter Contact page ticket card with the Admin default.
// v0.1.145: Fix HelpCenter Support Overview sidebar queue badge target.
// v0.1.144: Align legacy HelpCenter support-route access with Support Operations supervisor authorization.
// v0.1.143: Commit HCK lifecycle email and push intents atomically; dispatch only after commit and dedupe by audit event ID.
// v0.1.139: Harden notification outboxes, participant retries and missing-Ably credential recovery.
// v0.1.138: Make HelpCenter lifecycle transitions audit-atomic, queue-safe and visitor-send race-safe.

// v0.1.132: Align shared presence checks, heartbeat routing and locked HelpCenter claims.
// v0.1.131: Make automatic HCK dispatcher assignment/history atomic and rotate equal-workload tie-breaks.
// v0.1.130: Enforce HCK capacity on status re-entry and harden customer/agent reopen admission.
// v0.1.129: Make HCK single and bulk agent reassignment capacity-serialized and audit-atomic.
// v0.1.128: Make HCK customer ratings and reopen requests single-transaction, duplicate-safe writes.
// v0.1.127: Make HCK scheduled auto-close revalidate inactivity and commit closure records atomically.
// v0.1.126: Make HCK status, SLA and audit writes atomic; recover the admin selector after failures.
// v0.1.125: Update handoff regression for the optional automatic-assignment mode.
// v0.1.124: Route automatic dispatcher assignments through the atomic queue-claim writer.
// v0.1.123: Correct source-order matching in the live queue-claim regression.
// v0.1.122: Commit live queue assignment and its system audit message atomically.
// v0.1.121: Guard HelpCenter agent claim/reopen button against duplicate pending submissions.
// v0.1.120: Commit closed-ticket reopen and its system audit message atomically.
// v0.1.119: Assert HelpCenter persistence error response ordering without assuming call text order.
// v0.1.118: Remove a duplicated malformed line in the HelpCenter persistence regression.
// v0.1.117: Correct literal matching in the HelpCenter settings persistence regression.
// v0.1.116: Verify HelpCenter settings table availability, checkbox resets and persisted values.
// v0.1.115: Verify HCK settings table availability, database writes and persisted values.
// v0.1.114: Deep-link legacy HCK lifecycle/email settings into the HCK inner tab.
// v0.1.113: Restore HCK automation controls in the Support Operations lifecycle tab.
// v0.1.112: Reject invalid HCK reminder/auto-close combinations before persisting settings.
// v0.1.111: Prevent HelpCenter capacity settings from overwriting independent HCK per-agent limits.
// v0.1.110: Guard the optional HCK history panel against missing template files.
// v0.1.109: Require transactional settings tables before all-or-nothing Operations policy saves.
// v0.1.108: Verify cooldown persistence and explicit transaction start/commit outcomes in Operations saves.
// v0.1.107: Guard the optional HCK SLA editor and keep Operations responsive CSS inside the document.
// v0.1.106: Serialize HCK cleanup by shared physical attachment object.
// v0.1.105: Protect active local staged uploads from age-only cleanup.
// v0.1.104: Initialize storage cleanup lock state before early exit paths.
// v0.1.103: Coordinate HelpCenter downloads with retention and orphan-file cleanup.
// v0.1.102: Serialize attachment downloads with retention/orphan cleanup and revalidate current ticket access before response.
// v0.1.101: Verify attachment download bytes and use safe retained HCK local mirrors when R2 reads fail.
// v0.1.100: Enforce atomic per-owner staged upload limits, stable upload retry IDs, and exclusive send/cancel claims.
// v0.1.99: Track staged/final R2 objects durably; protect committed references and make expiry cleanup retry-safe.
// v0.1.98: Resolve legacy attachments safely and fail closed on R2 migration query errors.
// v0.1.97: Make HelpCenter retention fail closed and synchronize R2 migration with mirror records.
// v0.1.96: Unify lease-safe attachment cleanup and harden R2 object-key/migration integrity.
// v0.1.95: Enforce merged-ticket immutability and independent HCK reopen capacity.
// v0.1.92: Keep files referenced by durable rows when a COMMIT response is ambiguous.
// v0.1.91: Remove new local/R2 uploads when ticket or reply transactions roll back.
// v0.1.90: Make HCK ticket creation atomic, strictly link uploads, and fail closed on invalid Cloudflare credentials.
// v0.1.89: Add cross-IP per-email limits to customer OTP sign-in code delivery.
// v0.1.88: Rate-limit HCK ticket transcript polling per authorized viewer and ticket.
// v0.1.87: Clarify secure contact attachment placeholder behaviour in the email-template editor and preview.
// v0.1.86: Throttle public HelpCenter search and keep contact attachments out of public uploads.
// v0.1.85: Complete the reliability/security audit; keep customer bot customization and existing support workflows unchanged.
// v0.1.84: Detect legacy HelpCenter path collisions and fail visibly instead of exiting after a failed include.
// v0.1.82: Register Support Operations recovery before product module imports and show early PHP fatal diagnostics.
// v0.1.80: Restore Admin and Support Operation route/AJAX boot reliability and expose backend load errors.
// v0.1.79: Restore the pre-v0.1.77 customer bot frontend; retain saved Bot Customization settings and v0.1.78 realtime recovery.
// v0.1.78: Recover customer AI Ably connections after terminal failure; retain HTTP sync fallback.
// v0.1.77: Premium customer bot UI, saved palette parity and responsive AI/human surfaces.
// v0.1.57: Apply the approved social-style Support Chat UI while preserving transcript and realtime workflows.
 // v0.1.188: make live bot styling follow saved customization and keep Pinecone RAG lifecycle/retrieval aligned.
// v0.1.187: Align HCK dispatch, readiness and assignment targets with HCK handling permissions.
 // v0.1.56: match Agent Desk chat visuals to HCK, render timestamps, group sender headers and repair refresh-safe routes.

if (!defined('ABSPATH')) {
    exit;
}


// v0.1.82: register Support Operations recovery before loading any product module.
// This catches failures inside the HCK loader and HelpCenter class imports, not
// only failures that happen after the page renderer has started.
if (!function_exists('hc_platform_support_operations_is_request')) {
    function hc_platform_support_operations_is_request() {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $request_path = rtrim((string) parse_url($request_uri, PHP_URL_PATH), '/');
        $target_url = function_exists('home_url') ? home_url('/support-operations/') : '/support-operations/';
        $target_path = rtrim((string) parse_url($target_url, PHP_URL_PATH), '/');
        if ($request_path === $target_path) return true;
        if (strpos($request_path, $target_path . '/') !== 0) return false;
        $remainder = trim(substr($request_path, strlen($target_path)), '/');
        return (bool) preg_match('/^[a-z0-9-]+(?:\/[a-z0-9-]+)?$/', $remainder);
    }
}

if (!function_exists('hc_platform_control_panel_is_request')) {
    function hc_platform_control_panel_is_request() {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $request_path = rtrim((string) parse_url($request_uri, PHP_URL_PATH), '/');
        $target_url = function_exists('home_url') ? home_url('/control-panel/') : '/control-panel/';
        $target_path = rtrim((string) parse_url($target_url, PHP_URL_PATH), '/');
        if ($request_path === $target_path) return true;
        if (strpos($request_path, $target_path . '/') !== 0) return false;
        $remainder = trim(substr($request_path, strlen($target_path)), '/');
        return (bool) preg_match('/^[a-z0-9-]+(?:\/[a-z0-9-]+)*$/', $remainder);
    }
}

if (!function_exists('hc_platform_support_operations_request_fallback')) {
    function hc_platform_support_operations_request_fallback() {
        if (hc_platform_control_panel_is_request()) {
            $request_path = rtrim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
            $target_path = rtrim((string) parse_url(home_url('/control-panel/'), PHP_URL_PATH), '/');
            $section_path = trim(substr($request_path, strlen($target_path)), '/');
            if (function_exists('set_query_var')) {
                set_query_var('hc_page', 'control-panel');
                set_query_var('hc_control_panel_route', $section_path);
            }
            $query = $GLOBALS['wp_query'] ?? null;
            if (is_object($query) && method_exists($query, 'set')) {
                $query->set('hc_page', 'control-panel');
                $query->set('hc_control_panel_route', $section_path);
                $query->is_404 = false;
            }
            return;
        }
        if (!hc_platform_support_operations_is_request()) return;
        $request_path = rtrim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
        $target_path = rtrim((string) parse_url(home_url('/support-operations/'), PHP_URL_PATH), '/');
        $section_path = trim(substr($request_path, strlen($target_path)), '/');
        if (function_exists('set_query_var')) {
            set_query_var('hc_page', 'support-operations-console');
            set_query_var('hc_ops_section', $section_path);
        }
        $query = $GLOBALS['wp_query'] ?? null;
        if (is_object($query) && method_exists($query, 'set')) {
            $query->set('hc_page', 'support-operations-console');
            $query->set('hc_ops_section', $section_path);
            $query->is_404 = false;
        }
    }
}

if (!function_exists('hc_platform_support_operations_fatal_diagnostic')) {
    function hc_platform_support_operations_fatal_diagnostic() {
        if (!hc_platform_support_operations_is_request() && !hc_platform_control_panel_is_request()) return;

        $error = error_get_last();
        $fatal_types = array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR);
        $is_fatal = is_array($error) && in_array((int) ($error['type'] ?? 0), $fatal_types, true);
        $base_level = isset($GLOBALS['hc_platform_support_ops_buffer_level'])
            ? (int) $GLOBALS['hc_platform_support_ops_buffer_level']
            : 0;

        if (!$is_fatal) {
            while (ob_get_level() > $base_level) {
                @ob_end_flush();
            }
            return;
        }

        $message = (string) ($error['message'] ?? 'Unknown fatal error');
        $file = (string) ($error['file'] ?? 'unknown file');
        $line = (int) ($error['line'] ?? 0);
        $stage = (string) ($GLOBALS['hc_platform_support_ops_boot_stage'] ?? 'plugin bootstrap');
        $workspace_label = hc_platform_control_panel_is_request() ? 'Control Panel' : 'Support Operations';
        error_log(sprintf(
            '[HelpCenter %s] Fatal PHP error during %s: %s in %s:%d',
            $workspace_label,
            $stage,
            $message,
            $file,
            $line
        ));

        while (ob_get_level() > $base_level) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            if (function_exists('status_header')) status_header(500);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }

        $details = '';
        if (function_exists('current_user_can') && current_user_can('manage_options')) {
            $details = '<pre style="white-space:pre-wrap;overflow-wrap:anywhere;margin:16px 0 0;padding:14px;border:1px solid #fecaca;border-radius:10px;background:#fff;color:#7f1d1d;font:12px/1.5 ui-monospace,monospace">'
                . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
                . "\n" . htmlspecialchars(basename($file), ENT_QUOTES, 'UTF-8')
                . ':' . $line
                . "\nBootstrap stage: " . htmlspecialchars($stage, ENT_QUOTES, 'UTF-8')
                . '</pre>';
        }

        $escaped_workspace = htmlspecialchars($workspace_label, ENT_QUOTES, 'UTF-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $escaped_workspace . ' could not load</title><style>body{margin:0;padding:32px;background:#f4f6fa;color:#1e293b;font:14px/1.6 -apple-system,BlinkMacSystemFont,Segoe UI,sans-serif}.panel{max-width:760px;margin:7vh auto;padding:26px;border:1px solid #e5e7eb;border-radius:16px;background:#fff;box-shadow:0 12px 34px #0f172a12}h1{margin:0 0 10px;font-size:22px;color:#991b1b}p{color:#475569}small{color:#64748b}</style></head><body><main class="panel"><h1>' . $escaped_workspace . ' could not load</h1><p>A PHP fatal error stopped the workspace during plugin initialization or page rendering. The error has been written to the server PHP error log.</p>'
            . $details
            . '<p><small>Reload this page after applying the correction. Technical details are visible only to site administrators.</small></p></main></body></html>';
    }
}

if (function_exists('add_action') && (hc_platform_support_operations_is_request() || hc_platform_control_panel_is_request())) {
    $GLOBALS['hc_platform_support_ops_boot_stage'] = 'combined plugin entry';
    $GLOBALS['hc_platform_support_ops_buffer_level'] = ob_get_level();
    ob_start();
    register_shutdown_function('hc_platform_support_operations_fatal_diagnostic');
    // Run before the HCK and HelpCenter routers, even if the rewrite table is stale.
    add_action('template_redirect', 'hc_platform_support_operations_request_fallback', -1000);
}

if (defined('HC_VERSION')) {
    add_action('template_redirect', function () {
        if (!hc_platform_support_operations_is_request() && !hc_platform_control_panel_is_request()) return;
        wp_die(
            '<h1>Administrative workspace is blocked by a duplicate HelpCenter loader</h1><p>The HelpCenter core is already loaded before this plugin. Disable the legacy theme HelpCenter loader or duplicate HelpCenter plugin, then reload this page. HCK may remain loaded independently.</p>',
            'Duplicate HelpCenter installation',
            array('response' => 503)
        );
    }, -100);
    // Show this diagnostic where the administrator can resolve duplicate plugin
    // installations, not on every HelpCenter/HCK admin screen.
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins') || !function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'plugins') {
            return;
        }
        echo '<div class="notice notice-error is-dismissible"><p><strong>HelpCenter + HCK Support Platform:</strong> another HelpCenter copy has already been loaded. Disable the legacy HelpCenter theme loader or duplicate HelpCenter plugin before enabling this package. A separately loaded HCK module is supported and does not prevent this plugin from starting.</p></div>';
    });
    return;
}

if (!defined('HC_PLATFORM_FILE')) {
    define('HC_PLATFORM_FILE', __FILE__);
}
if (!defined('HC_PLATFORM_DIR')) {
    define('HC_PLATFORM_DIR', plugin_dir_path(__FILE__));
}
if (!defined('HC_PLATFORM_URL')) {
    define('HC_PLATFORM_URL', plugin_dir_url(__FILE__));
}
if (!defined('HC_PLATFORM_VERSION')) {
    define('HC_PLATFORM_VERSION', '0.2.76');
}

// v0.1.25: deduplicated cross-product queue recovery after workload-changing events.
// v0.1.37 migrates both product queues to manual assignment once.
// Agent-created HelpCenter follow-ups remain pinned to their creating agent; timeout follow-ups use HCK policy.
// WordPress/MySQL remains the live write store, Ably realtime and Cloudflare the mirror/limited-read pilot.

/**
 * Unconfigured assignment defaults to manual for both products. The v0.1.37
 * one-time migration also disables any previously enabled automatic-assign
 * switches; administrators can independently re-enable either product.
 */
if (!function_exists('hc_platform_auto_assignment_default')) {
    function hc_platform_auto_assignment_default($product = '') {
        // Unconfigured policies always start in manual mode. An explicitly
        // saved HelpCenter or HCK setting still takes precedence in its
        // product-specific dispatcher.
        return '0';
    }
}

/**
 * v0.1.37: make both incoming work queues manual by default as explicitly
 * requested. Existing queue records and agent ownership are untouched.
 * Administrators can independently re-enable either queue from Operations.
 */
function hc_platform_v037_manual_assignment_migration() {
    if (get_option('hc_platform_v037_manual_assignment_migrated', '') === '1') return;
    if (!class_exists('HC_Core') || !function_exists('hck_update_setting') || !function_exists('hck_get_setting')) return;

    HC_Core::update_setting('hc_ai_support_auto_assign_enabled', '0');
    hck_update_setting('hck_auto_assign_enabled', '0');

    $hc_saved = (string) HC_Core::get_setting('hc_ai_support_auto_assign_enabled', '1') === '0';
    $hck_saved = (string) hck_get_setting('hck_auto_assign_enabled', '1') === '0';
    if ($hc_saved && $hck_saved) update_option('hc_platform_v037_manual_assignment_migrated', '1', false);
}
add_action('plugins_loaded', 'hc_platform_v037_manual_assignment_migration', 999);

/*
 * HelpCenter's bootstrap loads the sibling HCK Ticket loader before registering
 * its own classes. Both products keep their existing, separate routers,
 * templates, permissions, database tables and transcript formats.
 */
if (hc_platform_support_operations_is_request()) $GLOBALS['hc_platform_support_ops_boot_stage'] = 'loading HelpCenter and HCK modules';
require_once HC_PLATFORM_DIR . 'helpcenter/helpcenter.php';
if (hc_platform_support_operations_is_request()) $GLOBALS['hc_platform_support_ops_boot_stage'] = 'HelpCenter and HCK modules loaded';
require_once HC_PLATFORM_DIR . 'includes/theme-integration.php';
require_once HC_PLATFORM_DIR . 'includes/class-hc-platform-github-updater.php';

new HC_Platform_GitHub_Updater(HC_PLATFORM_FILE, HC_PLATFORM_VERSION);

/**
 * Flush Agent Desk ticket, queue, search and profile routes after route changes.
 * This is a one-time, non-destructive rewrite refresh for the v0.1.49 Created queue.
 */
function hc_platform_v0149_agent_routes_migration() {
    if (get_option('hc_platform_v0149_agent_routes_flushed', '') === '1') {
        return;
    }
    if (!function_exists('flush_rewrite_rules')) {
        return;
    }
    flush_rewrite_rules(false);
    update_option('hc_platform_v0149_agent_routes_flushed', '1', false);
}
add_action('init', 'hc_platform_v0149_agent_routes_migration', 9999);


/**
 * v0.1.53: refresh the HelpCenter Agent Desk deep-link rules once.
 * Existing installations may have flushed v0.1.49 routes before the ticket
 * detail route was added. This is additive and does not modify support data.
 */
function hc_platform_v0153_agent_dashboard_routes_migration() {
    if (get_option('hc_platform_v0153_agent_dashboard_routes_flushed', '') === '1') {
        return;
    }
    if (!function_exists('flush_rewrite_rules')) {
        return;
    }
    flush_rewrite_rules(false);
    update_option('hc_platform_v0153_agent_dashboard_routes_flushed', '1', false);
}
add_action('init', 'hc_platform_v0153_agent_dashboard_routes_migration', 9999);

/**
 * v0.1.56: refresh Agent Desk rewrite rules after adding the request-path
 * fallback. This repairs installs whose older rewrite option was already set.
 */
function hc_platform_v0156_agent_routes_migration() {
    if (get_option('hc_platform_v0156_agent_routes_flushed', '') === '1') return;
    if (!function_exists('flush_rewrite_rules')) return;
    flush_rewrite_rules(false);
    update_option('hc_platform_v0156_agent_routes_flushed', '1', false);
}
add_action('init', 'hc_platform_v0156_agent_routes_migration', 10000);


/**
 * Flush the existing HelpCenter/HCK rewrite routes and WooCommerce endpoint
 * when the plugin is activated. No existing tables or settings are deleted.
 */
function hc_platform_activate() {
    global $wpdb;

    // Detect a truly fresh support installation without mistaking an upgrade
    // from the former theme-based HelpCenter/HCK installation for a new site.
    $legacy_tables = array(
        $wpdb->prefix . 'hc_settings',
        $wpdb->prefix . 'hc_ai_escalations',
        $wpdb->prefix . 'hck_ticket_settings',
        $wpdb->prefix . 'hck_tickets',
    );
    $has_legacy_support = false;
    foreach ($legacy_tables as $legacy_table) {
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($legacy_table)));
        if ($found === $legacy_table) {
            $has_legacy_support = true;
            break;
        }
    }
    if (!$has_legacy_support && get_option('hc_platform_manual_assignment_defaults', null) === null) {
        add_option('hc_platform_manual_assignment_defaults', '1', '', false);
    }

    if (function_exists('hck_register_rewrites')) {
        hck_register_rewrites();
    }
    if (class_exists('HC_Rewrite')) {
        HC_Rewrite::register();
    }
    if (function_exists('add_rewrite_endpoint') && defined('EP_ROOT') && defined('EP_PAGES')) {
        add_rewrite_endpoint('support-tickets', EP_ROOT | EP_PAGES);
    }
    flush_rewrite_rules(false);
}
register_activation_hook(__FILE__, 'hc_platform_activate');

/**
 * Flush plugin rewrite rules on deactivation. Data, transcripts, settings,
 * attachment files and scheduled one-time work are deliberately retained.
 */
function hc_platform_deactivate() {
    wp_clear_scheduled_hook('hck_daily_maintenance');
    wp_clear_scheduled_hook('hck_sla_five_minute_scan');
    flush_rewrite_rules(false);
}
register_deactivation_hook(__FILE__, 'hc_platform_deactivate');
