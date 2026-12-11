<?php
if (!defined('ABSPATH')) exit;
nocache_headers();
$login=sanitize_user(wp_unslash($_REQUEST['login']??'')); $key=sanitize_text_field(wp_unslash($_REQUEST['key']??''));
$user=($login!==''&&$key!=='')?check_password_reset_key($key,$login):new WP_Error('invalid_key','This password reset link is invalid or has expired.');
$error=''; $done=false;
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['hck_set_new_password'])) {
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'hck_reset_password')) wp_die('Security check failed. Please refresh and try again.','Password reset',array('response'=>403));
    $login=sanitize_user(wp_unslash($_POST['login']??'')); $key=sanitize_text_field(wp_unslash($_POST['key']??''));
    $user=($login!==''&&$key!=='')?check_password_reset_key($key,$login):new WP_Error('invalid_key','This password reset link is invalid or has expired.');
    $pass=(string)wp_unslash($_POST['password']??''); $confirm=(string)wp_unslash($_POST['password_confirm']??'');
    if (is_wp_error($user)) $error='This password reset link is invalid, expired or already used. Request a new link to continue.';
    elseif (strlen($pass)<12) $error='Choose a password with at least 12 characters.';
    elseif ($pass!==$confirm) $error='The passwords do not match.';
    else { reset_password($user,$pass); $done=true; }
}
?>
<div class="hck-login-wrap"><div class="hck-login-card hck-password-card"><div class="hck-login-logo"><i class="fas fa-lock"></i></div>
<?php if($done): ?><h1>Password updated</h1><p>Your support account password has been changed successfully. You can now sign in using your new password.</p><a class="hck-btn hck-btn-primary hck-btn-lg hck-btn-block" href="<?php echo esc_url(hck_customer_url('login/')); ?>"><i class="fas fa-sign-in-alt"></i> Continue to sign in</a>
<?php elseif(is_wp_error($user)): ?><h1>Reset link unavailable</h1><p><?php echo esc_html($error?:'This password reset link is invalid or has expired.'); ?></p><a class="hck-btn hck-btn-primary hck-btn-lg hck-btn-block" href="<?php echo esc_url(hck_customer_url('forgot-password/')); ?>">Request a new reset link</a>
<?php else: ?><h1>Choose a new password</h1><p>Use at least 12 characters. Your new password will replace the current one.</p><?php if($error): ?><div class="hck-password-notice is-error" role="alert"><?php echo esc_html($error); ?></div><?php endif; ?><form method="post"><input type="hidden" name="hck_set_new_password" value="1"><input type="hidden" name="key" value="<?php echo esc_attr($key); ?>"><input type="hidden" name="login" value="<?php echo esc_attr($login); ?>"><?php wp_nonce_field('hck_reset_password'); ?><label class="hck-password-label" for="hckNewPassword">New password</label><input class="hck-input" id="hckNewPassword" type="password" name="password" required minlength="12" autocomplete="new-password"><label class="hck-password-label" for="hckConfirmPassword" style="margin-top:12px">Confirm new password</label><input class="hck-input" id="hckConfirmPassword" type="password" name="password_confirm" required minlength="12" autocomplete="new-password"><button class="hck-btn hck-btn-primary hck-btn-lg hck-btn-block" type="submit" style="margin-top:16px"><i class="fas fa-check"></i> Save new password</button></form><?php endif; ?>
</div></div>
