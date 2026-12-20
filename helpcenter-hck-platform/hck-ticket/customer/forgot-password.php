<?php
if (!defined('ABSPATH')) exit;
nocache_headers();
$message=''; $sent=false;
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['hck_request_password_reset'])) {
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce']??'')),'hck_forgot_password')) wp_die('Security check failed. Please refresh and try again.','Password recovery',array('response'=>403));
    $email=sanitize_email(wp_unslash($_POST['email']??''));
    if (!is_email($email)) {
        $message='Enter a valid email address.';
    } else {
        $sent=true;
        $rate_key='hck_pw_reset_'.hash('sha256',strtolower($email));
        if (!get_transient($rate_key)) {
            set_transient($rate_key,1,MINUTE_IN_SECONDS);
            $user=get_user_by('email',$email);
            if ($user) {
                $key=get_password_reset_key($user);
                if (!is_wp_error($key)) {
                    $url=add_query_arg(array('key'=>$key,'login'=>$user->user_login),hck_customer_url('reset-password/'));
                    $tags=array('{customer_name}'=>$user->display_name?:$user->user_login,'{customer_email}'=>$user->user_email,'{site_name}'=>hck_get_setting('hck_site_title',get_bloginfo('name')),'{reset_url}'=>$url);
                    $sent_mail=hck_send_template_mail($user->user_email,'email_account_password_reset',$tags);
                    if (!$sent_mail) error_log('[HCK PASSWORD] Password reset email could not be handed to wp_mail for user '.$user->ID.'.');
                }
            }
        }
        // Do not disclose whether an email address belongs to an account.
        $message='If an account exists for that email address, a password reset link has been sent.';
    }
}
?>
<div class="hck-login-wrap"><div class="hck-login-card hck-password-card"><div class="hck-login-logo"><i class="fas fa-key"></i></div><h1>Forgot your password?</h1><p>Enter the email address linked to your support account. We will send a secure reset link if an account is found.</p>
<?php if($message): ?><div class="hck-password-notice <?php echo $sent?'is-success':'is-error'; ?>" role="status"><?php echo esc_html($message); ?></div><?php endif; ?>
<?php if(!$sent): ?><form method="post"><input type="hidden" name="hck_request_password_reset" value="1"><?php wp_nonce_field('hck_forgot_password'); ?><label class="hck-password-label" for="hckResetEmail">Email address</label><input class="hck-input" type="email" id="hckResetEmail" name="email" required autocomplete="email" placeholder="you@example.com"><button class="hck-btn hck-btn-primary hck-btn-lg hck-btn-block" type="submit" style="margin-top:16px"><i class="fas fa-paper-plane"></i> Send reset link</button></form><?php endif; ?>
<a class="hck-login-register" href="<?php echo esc_url(hck_customer_url('login/')); ?>"><i class="fas fa-arrow-left"></i> Back to sign in</a></div></div>
