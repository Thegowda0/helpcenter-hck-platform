<?php
if (!defined('ABSPATH')) exit;

if (!function_exists('hck_customer_login_otp_acquire_lock')) {
    function hck_customer_login_otp_acquire_lock($email, $timeout = 3) {
        global $wpdb;
        $normalized = strtolower(trim(sanitize_email((string)$email)));
        if (!is_email($normalized)) return false;
        // MySQL named locks are connection-scoped. The opaque name stays below
        // the 64-character limit and never exposes the email address.
        $lock_name = 'hck_customer_login_otp_' . substr(hash('sha256',$normalized),0,40);
        $wpdb->last_error = '';
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,%d)',$lock_name,max(0,min(5,(int)$timeout))));
        if (!empty($wpdb->last_error) || (string)$acquired !== '1') return false;
        return $lock_name;
    }
}

if (!function_exists('hck_customer_login_otp_release_lock')) {
    function hck_customer_login_otp_release_lock($lock_name) {
        global $wpdb;
        $lock_name = (string)$lock_name;
        if ($lock_name === '') return false;
        $wpdb->last_error = '';
        $released = $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock_name));
        if (!empty($wpdb->last_error) || (string)$released !== '1') {
            error_log('[HCK customer login] OTP serialization lock could not be released cleanly.');
            return false;
        }
        return true;
    }
}

// This page is intentionally standalone and is rendered directly by the HCK
// customer router, not inside the logged-in customer dashboard wrapper.
$site_name = hck_get_setting('hck_site_title', 'Support Center');
$redirect_candidate = isset($_REQUEST['redirect_to']) ? wp_unslash($_REQUEST['redirect_to']) : '';
$redirect_to = wp_validate_redirect($redirect_candidate, hck_customer_url());
$notice = '';
$notice_type = '';
$otp_sent = false;
$otp_email = '';
$active_mode = 'password';

if (is_user_logged_in()) {
    $current_id = get_current_user_id();
    if (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user()) {
        $destination = home_url('/ticket/admin/');
    } elseif (function_exists('hck_is_agent') && hck_is_agent()) {
        $destination = home_url('/ticket/agent/');
    } else {
        $destination = hck_customer_url();
    }
    wp_safe_redirect($destination);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nonce = isset($_POST['hck_customer_login_nonce']) ? sanitize_text_field(wp_unslash($_POST['hck_customer_login_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'hck_customer_login')) {
        $notice = 'Your session has expired. Refresh this page and try again.';
        $notice_type = 'error';
    } elseif (!empty($_POST['website'])) {
        // Quietly reject automated submissions without exposing account state.
        $notice = 'Please check your details and try again.';
        $notice_type = 'error';
    } else {
        $mode = isset($_POST['hck_login_mode']) ? sanitize_key(wp_unslash($_POST['hck_login_mode'])) : 'password';
        $redirect_candidate = isset($_POST['redirect_to']) ? wp_unslash($_POST['redirect_to']) : $redirect_candidate;
        $redirect_to = wp_validate_redirect($redirect_candidate, hck_customer_url());

        if ($mode === 'password') {
            $identity = isset($_POST['login_identity']) ? trim(sanitize_text_field(wp_unslash($_POST['login_identity']))) : '';
            $password = isset($_POST['login_password']) ? (string) wp_unslash($_POST['login_password']) : '';
            if ($identity === '' || $password === '') {
                $notice = 'Enter your username or email address and password.';
                $notice_type = 'error';
            } else {
                if (is_email($identity)) {
                    $account = get_user_by('email', sanitize_email($identity));
                    if ($account) $identity = $account->user_login;
                }
                $signed_in = wp_signon(array(
                    'user_login' => sanitize_user($identity),
                    'user_password' => $password,
                    'remember' => !empty($_POST['remember_me']),
                ), is_ssl());
                if (is_wp_error($signed_in)) {
                    $notice = 'We could not sign you in with those details. Check your username/email and password, then try again.';
                    $notice_type = 'error';
                } else {
                    wp_set_current_user((int) $signed_in->ID);
                    if (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user()) {
                        $destination = home_url('/ticket/admin/');
                    } elseif (function_exists('hck_is_agent') && hck_is_agent()) {
                        $destination = home_url('/ticket/agent/');
                    } else {
                        $destination = $redirect_to;
                    }
                    wp_safe_redirect($destination);
                    exit;
                }
            }
        } elseif ($mode === 'send_otp' || $mode === 'resend_otp') {
            $active_mode = 'otp';
            $email = isset($_POST['otp_email']) ? sanitize_email(wp_unslash($_POST['otp_email'])) : '';
            $otp_email = $email;
            if (!is_email($email)) {
                $notice = 'Enter a valid email address.';
                $notice_type = 'error';
            } else {
                $normalized_email = strtolower($email);
                $otp_lock_name = hck_customer_login_otp_acquire_lock($normalized_email,3);
                if (!$otp_lock_name) {
                    $notice = 'A sign-in code request is already being processed. Please wait a moment and try again.';
                    $notice_type = 'error';
                } else {
                    try {
                        $remote_identity = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '');
                        $rate_key = 'hck_customer_otp_rate_' . substr(
                            hash_hmac('sha256', $normalized_email . '|' . $remote_identity, wp_salt('auth')),
                            0,
                            40
                        );
                        if (get_transient($rate_key)) {
                            $notice = 'Please wait a minute before requesting another code.';
                            $notice_type = 'error';
                        } else {
                            $email_rate_key = 'hck_customer_otp_email_rate_' . substr(
                                hash_hmac('sha256', $normalized_email, wp_salt('auth')),
                                0,
                                40
                            );
                            $email_rate_count = (int) get_transient($email_rate_key);
                            if ($email_rate_count >= 6) {
                                $notice = 'Too many sign-in codes have been requested for this email. Please try again later.';
                                $notice_type = 'error';
                            } else {
                                // The per-email named lock makes both cooldown checks
                                // and the new transient write atomic across PHP workers.
                                set_transient($rate_key, 1, 60);
                                set_transient($email_rate_key, $email_rate_count + 1, 10 * MINUTE_IN_SECONDS);
                                $account = get_user_by('email', $email);
                                if ($account) {
                                    try {
                                        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                                    } catch (Throwable $error) {
                                        $code = (string) wp_rand(100000, 999999);
                                    }
                                    $record = array(
                                        'user_id' => (int) $account->ID,
                                        'email' => $normalized_email,
                                        'code_hash' => wp_hash_password($code),
                                        'attempts' => 0,
                                        'expires_at' => time() + 600,
                                    );
                                    set_transient('hck_customer_login_otp_' . hash('sha256', $normalized_email), $record, 600);
                                    $subject = sprintf('[%s] Your sign-in code', wp_specialchars_decode($site_name, ENT_QUOTES));
                                    $body = "Your sign-in code is: {$code}\n\nThis code expires in 10 minutes and can be used once. If you did not request it, you can ignore this email.";
                                    if (function_exists('hck_send_template_mail')) {
                                        hck_send_template_mail(
                                            $account->user_email,
                                            'email_customer_login_otp',
                                            array(
                                                '{verification_code}' => $code,
                                                '{customer_name}' => (string) $account->display_name,
                                            ),
                                            $subject
                                        );
                                    } else {
                                        wp_mail($account->user_email, $subject, $body);
                                    }
                                }
                                // Keep the response neutral so the form cannot be used to
                                // discover whether an email address has an account.
                                $otp_sent = true;
                                $notice = 'If an account uses that email address, a one-time sign-in code has been sent. Check your inbox and spam folder.';
                                $notice_type = 'success';
                            }
                        }
                    } finally {
                        hck_customer_login_otp_release_lock($otp_lock_name);
                    }
                }
            }
        } elseif ($mode === 'verify_otp') {
            $active_mode = 'otp';
            $email = isset($_POST['otp_email']) ? sanitize_email(wp_unslash($_POST['otp_email'])) : '';
            $otp_email = $email;
            $code = isset($_POST['otp_code']) ? preg_replace('/\D+/', '', (string) wp_unslash($_POST['otp_code'])) : '';
            $key = 'hck_customer_login_otp_' . hash('sha256', strtolower($email));
            if (!is_email($email)) {
                $notice = 'That code has expired or is no longer valid. Request a new code.';
                $notice_type = 'error';
            } else {
                $otp_lock_name = hck_customer_login_otp_acquire_lock($email,3);
                if (!$otp_lock_name) {
                    $notice = 'Another sign-in verification is being processed. Please wait a moment and try again.';
                    $notice_type = 'error';
                    $otp_sent = true;
                } else {
                    $otp_redirect = '';
                    try {
                        // Read, validate, count attempts and consume the transient
                        // while holding the same per-email lock used by send_otp.
                        $record = get_transient($key);
                        if (!is_array($record) || empty($record['user_id']) || empty($record['code_hash']) || (int) ($record['expires_at'] ?? 0) < time()) {
                            delete_transient($key);
                            $notice = 'That code has expired or is no longer valid. Request a new code.';
                            $notice_type = 'error';
                        } elseif (!preg_match('/^\d{6}$/', $code)) {
                            $notice = 'Enter the six-digit code from your email.';
                            $notice_type = 'error';
                            $otp_sent = true;
                        } elseif ((int) ($record['attempts'] ?? 0) >= 5) {
                            delete_transient($key);
                            $notice = 'Too many incorrect attempts. Request a new code.';
                            $notice_type = 'error';
                        } elseif (!wp_check_password($code, (string) $record['code_hash'], (int) $record['user_id'])) {
                            $record['attempts'] = (int) ($record['attempts'] ?? 0) + 1;
                            set_transient($key, $record, max(1, (int) $record['expires_at'] - time()));
                            $notice = 'That code does not match. Check the email and try again.';
                            $notice_type = 'error';
                            $otp_sent = true;
                        } else {
                            $account = get_userdata((int) $record['user_id']);
                            if (!$account || strtolower((string) $account->user_email) !== strtolower($email)) {
                                delete_transient($key);
                                $notice = 'That code is no longer valid. Request a new code.';
                                $notice_type = 'error';
                            } else {
                                // Consume the code before creating the authenticated
                                // session; a second request sees no live transient.
                                delete_transient($key);
                                wp_set_current_user((int) $account->ID);
                                wp_set_auth_cookie((int) $account->ID, false, is_ssl());
                                do_action('wp_login', $account->user_login, $account);
                                if (function_exists('hck_is_supervisor_user') && hck_is_supervisor_user()) {
                                    $otp_redirect = home_url('/ticket/admin/');
                                } elseif (function_exists('hck_is_agent') && hck_is_agent()) {
                                    $otp_redirect = home_url('/ticket/agent/');
                                } else {
                                    $otp_redirect = $redirect_to;
                                }
                            }
                        }
                    } finally {
                        hck_customer_login_otp_release_lock($otp_lock_name);
                    }
                    // Do not exit inside try/finally: release the database lock first.
                    if ($otp_redirect !== '') {
                        wp_safe_redirect($otp_redirect);
                        exit;
                    }
                }
            }
        } else {
            $notice = 'Choose a sign-in method and try again.';
            $notice_type = 'error';
        }
    }
}

$otp_email = $otp_email !== '' ? $otp_email : (isset($_POST['otp_email']) ? sanitize_email(wp_unslash($_POST['otp_email'])) : '');
$otp_sent = $otp_sent || (isset($_POST['hck_login_mode']) && in_array(sanitize_key(wp_unslash($_POST['hck_login_mode'])), array('verify_otp'), true));
?><!doctype html>
<html lang="en">
<head>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap">
<link rel="stylesheet" href="<?php echo esc_url(HC_ASSETS . 'css/hc-platform-typography.css?v=' . (defined('HC_PATH') && is_file(HC_PATH . 'assets/css/hc-platform-typography.css') ? filemtime(HC_PATH . 'assets/css/hc-platform-typography.css') : (defined('HC_VERSION') ? HC_VERSION : '1'))); ?>">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="color-scheme" content="light">
<title><?php echo esc_html($site_name); ?> · Sign in</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
:root{--hck-login-ink:#17243a;--hck-login-muted:#77849a;--hck-login-line:#e4e9f1;--hck-login-purple:#5d57d8;--hck-login-bg:#f4f6fb}
*{box-sizing:border-box}
html,body{min-height:100%;margin:0}
body{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;background:var(--hck-login-bg);color:var(--hck-login-ink);-webkit-font-smoothing:antialiased}
button,input{font:inherit}
.hck-auth-page{min-height:100vh;display:grid;grid-template-columns:minmax(0,1.05fr) minmax(390px,.95fr);background:#fff}
.hck-auth-story{position:relative;display:flex;flex-direction:column;justify-content:space-between;gap:40px;overflow:hidden;padding:clamp(30px,6vw,76px);background:radial-gradient(circle at 80% 10%,#746cf0 0,transparent 34%),linear-gradient(145deg,#111c35 0%,#232f59 56%,#423b91 100%);color:#fff}
.hck-auth-story:after{position:absolute;content:"";width:540px;height:540px;right:-230px;bottom:-250px;border:1px solid #ffffff20;border-radius:50%;box-shadow:0 0 0 45px #ffffff08,0 0 0 90px #ffffff05}
.hck-auth-brand{position:relative;z-index:1;display:flex;align-items:center;gap:12px;color:#fff;text-decoration:none;font-size:14px;font-weight:850;letter-spacing:.01em}
.hck-auth-brand-mark{display:grid;place-items:center;width:38px;height:38px;border:1px solid #ffffff28;border-radius:12px;background:#ffffff18;color:#fff;font-size:17px}
.hck-auth-story-copy{position:relative;z-index:1;max-width:540px;margin:auto 0}
.hck-auth-eyebrow{display:inline-flex;align-items:center;gap:7px;color:#c8caff;font-size:10px;font-weight:850;letter-spacing:.16em;text-transform:uppercase}
.hck-auth-story h1{margin:18px 0 14px;font-size:clamp(32px,4.4vw,56px);line-height:1.05;letter-spacing:-.045em}
.hck-auth-story p{max-width:450px;margin:0;color:#d5d9f4;font-size:14px;line-height:1.8}
.hck-auth-points{display:grid;gap:13px;margin:32px 0 0;padding:0;list-style:none}
.hck-auth-points li{display:flex;align-items:center;gap:11px;color:#e9eaff;font-size:12px}
.hck-auth-points i{display:grid;place-items:center;width:25px;height:25px;border-radius:8px;background:#ffffff15;color:#bfc5ff}
.hck-auth-story-foot{position:relative;z-index:1;color:#abb4d7;font-size:10px}
.hck-auth-form-side{display:grid;place-items:center;padding:34px 24px;background:#fff}
.hck-auth-card{width:min(100%,430px)}
.hck-auth-card-head{margin-bottom:24px}
.hck-auth-card-head .mini{color:var(--hck-login-purple);font-size:10px;font-weight:850;letter-spacing:.14em;text-transform:uppercase}
.hck-auth-card-head h2{margin:9px 0 7px;color:#1c2940;font-size:28px;letter-spacing:-.035em}
.hck-auth-card-head p{margin:0;color:#8390a4;font-size:12px;line-height:1.65}
.hck-auth-tabs{display:grid;grid-template-columns:1fr 1fr;gap:5px;padding:4px;margin-bottom:19px;border:1px solid #e8ebf2;border-radius:11px;background:#f8f9fc}
.hck-auth-tab{display:flex;align-items:center;justify-content:center;gap:8px;min-height:38px;border:0;border-radius:8px;background:transparent;color:#7a879b;font-size:11px;font-weight:800;cursor:pointer}
.hck-auth-tab.is-active{background:#fff;color:#433da9;box-shadow:0 2px 7px #202b4410}
.hck-auth-notice{display:flex;align-items:flex-start;gap:9px;margin:0 0 16px;padding:12px 13px;border:1px solid;border-radius:10px;font-size:11px;line-height:1.55}
.hck-auth-notice.is-success{border-color:#c9ead9;background:#f1fbf5;color:#226744}
.hck-auth-notice.is-error{border-color:#f0d0d0;background:#fff6f6;color:#a23c3c}
.hck-auth-form{display:grid;gap:13px}
.hck-auth-field{display:grid;gap:7px}
.hck-auth-field label{color:#48566d;font-size:10px;font-weight:800}
.hck-auth-field input{width:100%;min-height:46px;padding:0 13px;border:1px solid #dfe5ef;border-radius:9px;background:#fff;color:#25344c;font-size:13px;outline:none;transition:border .15s,box-shadow .15s}
.hck-auth-field input:focus{border-color:#8e88e5;box-shadow:0 0 0 3px #6059d619}
.hck-auth-field input::placeholder{color:#a2adbd}
.hck-auth-checkrow{display:flex;align-items:center;justify-content:space-between;gap:12px;color:#8792a4;font-size:10px}
.hck-auth-checkrow label{display:flex;align-items:center;gap:7px}
.hck-auth-checkrow input{accent-color:var(--hck-login-purple)}
.hck-auth-link{color:#5a54c5;font-size:10px;font-weight:800;text-decoration:none}
.hck-auth-link:hover{text-decoration:underline}
.hck-auth-primary{display:flex;align-items:center;justify-content:center;gap:9px;width:100%;min-height:47px;padding:10px 14px;border:1px solid #5650c9;border-radius:10px;background:linear-gradient(135deg,#6961e3,#5048bd);color:#fff;font-size:12px;font-weight:850;cursor:pointer;box-shadow:0 7px 18px #5c55d52a}
.hck-auth-primary:hover{filter:brightness(1.04)}
.hck-auth-secondary{width:100%;min-height:42px;border:1px solid #e1e6ef;border-radius:9px;background:#fff;color:#69768a;font-size:11px;font-weight:800;cursor:pointer}
.hck-auth-divider{display:flex;align-items:center;gap:11px;margin:19px 0;color:#a0aabb;font-size:9px;font-weight:800;text-transform:uppercase;letter-spacing:.12em}
.hck-auth-divider:before,.hck-auth-divider:after{content:"";height:1px;flex:1;background:#edf0f5}
.hck-auth-foot{margin-top:20px;text-align:center;color:#9aa4b3;font-size:10px;line-height:1.6}
.hck-auth-mobile-brand{display:none}
.hck-auth-honeypot{position:absolute!important;left:-10000px!important;width:1px!important;height:1px!important;overflow:hidden!important}
@media(max-width:900px){.hck-auth-page{grid-template-columns:minmax(0,1fr)}.hck-auth-story{display:none}.hck-auth-form-side{min-height:100vh;padding:30px 18px}.hck-auth-mobile-brand{display:flex;align-items:center;gap:9px;margin:0 0 30px;color:#3b4389;font-weight:850;font-size:12px}.hck-auth-mobile-brand i{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:#eeedff;color:#514bc0}}
@media(max-width:420px){.hck-auth-form-side{padding:24px 16px}.hck-auth-card-head h2{font-size:25px}}

/* Keep the inactive sign-in method hidden even though the forms use display:grid. */
.hck-auth-form[hidden],#hckEmailOtpLogin[hidden]{display:none!important}
.hck-auth-page,.hck-auth-form-side,.hck-auth-card,.hck-auth-form,.hck-auth-field{min-width:0;max-width:100%;box-sizing:border-box}
.hck-auth-form-side{width:100%;overflow-x:hidden}
.hck-auth-card{margin-inline:auto}
.hck-auth-field input{min-width:0;max-width:100%;box-sizing:border-box}
.hck-auth-notice{overflow-wrap:anywhere}
@media(max-width:900px){.hck-auth-form-side{width:100%;padding:clamp(18px,5vw,34px) clamp(14px,4vw,24px)}.hck-auth-card{width:min(100%,460px)}}
@media(max-width:420px){.hck-auth-card-head h2{font-size:clamp(22px,7vw,26px)}.hck-auth-checkrow{align-items:flex-start;flex-wrap:wrap}.hck-auth-tabs{width:100%}.hck-auth-tab{min-width:0;padding:8px 5px;font-size:10px}}
</style>
</head>
<body>
<main class="hck-auth-page">
 <section class="hck-auth-story" aria-label="Support Center">
  <a class="hck-auth-brand" href="<?php echo esc_url(home_url('/')); ?>"><span class="hck-auth-brand-mark"><i class="fa-solid fa-headset"></i></span><?php echo esc_html($site_name); ?></a>
  <div class="hck-auth-story-copy">
   <span class="hck-auth-eyebrow"><i class="fa-solid fa-shield-halved"></i> Customer support portal</span>
   <h1>Your support,<br>all in one place.</h1>
   <p>Sign in to follow your requests, continue conversations with our team, and keep every support update together.</p>
   <ul class="hck-auth-points">
    <li><i class="fa-solid fa-ticket"></i> Track ticket status and progress</li>
    <li><i class="fa-solid fa-comments"></i> Reply to your support team</li>
    <li><i class="fa-solid fa-lock"></i> Secure access to your account</li>
   </ul>
  </div>
  <div class="hck-auth-story-foot">Private customer access · Secure sign-in</div>
 </section>
 <section class="hck-auth-form-side">
  <div class="hck-auth-card">
   <div class="hck-auth-mobile-brand"><i class="fa-solid fa-headset"></i><?php echo esc_html($site_name); ?></div>
   <header class="hck-auth-card-head"><span class="mini">Welcome back</span><h2>Sign in to your account</h2><p>Use your account password or request a one-time code by email.</p></header>
   <div class="hck-auth-tabs" role="tablist" aria-label="Sign-in method">
    <button type="button" class="hck-auth-tab <?php echo $active_mode === 'password' ? 'is-active' : ''; ?>" data-auth-mode="password" aria-selected="<?php echo $active_mode === 'password' ? 'true' : 'false'; ?>"><i class="fa-solid fa-key"></i> Password</button>
    <button type="button" class="hck-auth-tab <?php echo $active_mode === 'otp' ? 'is-active' : ''; ?>" data-auth-mode="otp" aria-selected="<?php echo $active_mode === 'otp' ? 'true' : 'false'; ?>"><i class="fa-solid fa-envelope"></i> Email code</button>
   </div>
   <?php if ($notice !== ''): ?><div class="hck-auth-notice <?php echo $notice_type === 'success' ? 'is-success' : 'is-error'; ?>" role="status"><i class="fa-solid <?php echo $notice_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i><span><?php echo esc_html($notice); ?></span></div><?php endif; ?>
   <form method="post" class="hck-auth-form" id="hckPasswordLogin" <?php echo $active_mode === 'password' ? '' : 'hidden'; ?>>
    <?php echo str_replace(' id="hck_customer_login_nonce"', '', wp_nonce_field('hck_customer_login', 'hck_customer_login_nonce', false, false)); ?>
    <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_to); ?>">
    <input type="hidden" name="hck_login_mode" value="password">
    <label class="hck-auth-honeypot">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    <div class="hck-auth-field"><label for="hckLoginIdentity">Username or email</label><input id="hckLoginIdentity" type="text" name="login_identity" value="<?php echo isset($_POST['login_identity']) ? esc_attr(wp_unslash($_POST['login_identity'])) : ''; ?>" placeholder="Enter username or email" autocomplete="username" required></div>
    <div class="hck-auth-field"><label for="hckLoginPassword">Password</label><input id="hckLoginPassword" type="password" name="login_password" placeholder="Enter your password" autocomplete="current-password" required></div>
    <div class="hck-auth-checkrow"><label><input type="checkbox" name="remember_me" value="1"> Remember me</label><a class="hck-auth-link" href="<?php echo esc_url(hck_customer_url('forgot-password/')); ?>">Forgot password?</a></div>
    <button class="hck-auth-primary" type="submit"><i class="fa-solid fa-arrow-right-to-bracket"></i> Sign in securely</button>
   </form>
   <section id="hckEmailOtpLogin" <?php echo $active_mode === 'otp' ? '' : 'hidden'; ?>>
    <?php if ($otp_sent): ?>
    <form method="post" class="hck-auth-form">
     <?php echo str_replace(' id="hck_customer_login_nonce"', '', wp_nonce_field('hck_customer_login', 'hck_customer_login_nonce', false, false)); ?>
     <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_to); ?>">
     <input type="hidden" name="otp_email" value="<?php echo esc_attr($otp_email); ?>">
     <input type="hidden" name="hck_login_mode" value="verify_otp">
     <label class="hck-auth-honeypot">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
     <div class="hck-auth-field"><label for="hckOtpCode">Six-digit email code</label><input id="hckOtpCode" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" name="otp_code" placeholder="000000" autocomplete="one-time-code" required></div>
     <button class="hck-auth-primary" type="submit"><i class="fa-solid fa-check"></i> Verify and sign in</button>
    </form>
    <div class="hck-auth-divider">Didn't receive a code?</div>
    <form method="post" class="hck-auth-form">
     <?php echo str_replace(' id="hck_customer_login_nonce"', '', wp_nonce_field('hck_customer_login', 'hck_customer_login_nonce', false, false)); ?>
     <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_to); ?>">
     <input type="hidden" name="otp_email" value="<?php echo esc_attr($otp_email); ?>">
     <input type="hidden" name="hck_login_mode" value="resend_otp">
     <button type="submit" class="hck-auth-secondary">Send a new code</button>
    </form>
    <?php else: ?>
    <form method="post" class="hck-auth-form">
     <?php echo str_replace(' id="hck_customer_login_nonce"', '', wp_nonce_field('hck_customer_login', 'hck_customer_login_nonce', false, false)); ?>
     <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_to); ?>">
     <input type="hidden" name="hck_login_mode" value="send_otp">
     <label class="hck-auth-honeypot">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
     <div class="hck-auth-field"><label for="hckOtpEmail">Account email address</label><input id="hckOtpEmail" type="email" name="otp_email" value="<?php echo esc_attr($otp_email); ?>" placeholder="you@example.com" autocomplete="email" required></div>
     <button class="hck-auth-primary" type="submit"><i class="fa-solid fa-paper-plane"></i> Email me a sign-in code</button>
    </form>
    <?php endif; ?>
   </section>
   <div class="hck-auth-foot">Need help accessing your account? Contact our support team.</div>
  </div>
 </section>
</main>
<script>
(function(){
 var tabs=document.querySelectorAll('[data-auth-mode]'),password=document.getElementById('hckPasswordLogin'),otp=document.getElementById('hckEmailOtpLogin');
 tabs.forEach(function(tab){tab.addEventListener('click',function(){var mode=tab.getAttribute('data-auth-mode');tabs.forEach(function(other){var active=other===tab;other.classList.toggle('is-active',active);other.setAttribute('aria-selected',active?'true':'false')});password.hidden=mode!=='password';otp.hidden=mode!=='otp';var field=(mode==='password'?password:otp).querySelector('input:not([type=hidden]):not([name=website])');if(field)field.focus();});});
})();
</script>
</body>
</html>
