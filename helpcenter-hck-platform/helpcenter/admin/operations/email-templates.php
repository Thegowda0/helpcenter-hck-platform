<?php
/** Native Support Operations email template editor for HelpCenter agent messages. */
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) return;

$hc_agent_email_defaults = array(
    'welcome_subject' => 'Your HelpCenter agent account',
    'welcome_body' => "Hello {name},\n\nYour HelpCenter agent account has been created.\nLogin ID: {login}\nAgent portal: {portal}\n\nPlease sign in and change your password if required.",
    'reset_subject' => 'Reset your HelpCenter agent password',
    'reset_body' => "Hello {name},\n\nUse this secure link to reset your password: {reset_url}\n\nIf you did not request this, you can ignore this email."
);
$hc_agent_email_values = array(
    'welcome_subject' => get_option('hc_escalation_agent_welcome_subject', $hc_agent_email_defaults['welcome_subject']),
    'welcome_body' => get_option('hc_escalation_agent_welcome_body', $hc_agent_email_defaults['welcome_body']),
    'reset_subject' => get_option('hc_escalation_reset_subject', $hc_agent_email_defaults['reset_subject']),
    'reset_body' => get_option('hc_escalation_reset_body', $hc_agent_email_defaults['reset_body'])
);
$hc_agent_email_notice = '';
$hc_agent_email_error = false;
if (isset($_POST['hc_agent_email_templates']) && check_admin_referer('hc_agent_email_templates')) {
    $hc_agent_email_values['welcome_subject'] = sanitize_text_field(wp_unslash($_POST['welcome_subject'] ?? ''));
    $hc_agent_email_values['welcome_body'] = sanitize_textarea_field(wp_unslash($_POST['welcome_body'] ?? ''));
    $hc_agent_email_values['reset_subject'] = sanitize_text_field(wp_unslash($_POST['reset_subject'] ?? ''));
    $hc_agent_email_values['reset_body'] = sanitize_textarea_field(wp_unslash($_POST['reset_body'] ?? ''));
    update_option('hc_escalation_agent_welcome_subject', $hc_agent_email_values['welcome_subject']);
    update_option('hc_escalation_agent_welcome_body', $hc_agent_email_values['welcome_body']);
    update_option('hc_escalation_reset_subject', $hc_agent_email_values['reset_subject']);
    update_option('hc_escalation_reset_body', $hc_agent_email_values['reset_body']);
    $hc_agent_email_notice = 'HelpCenter agent email templates saved.';
}

$hc_agent_email_templates = array(
    'welcome' => array(
        'title' => 'Agent welcome email',
        'description' => 'Sent when an administrator creates a HelpCenter support-agent account.',
        'subject_key' => 'welcome_subject',
        'body_key' => 'welcome_body'
    ),
    'reset' => array(
        'title' => 'Agent password reset',
        'description' => 'Used only for the secure password-reset email flow. The password itself is never emailed.',
        'subject_key' => 'reset_subject',
        'body_key' => 'reset_body'
    )
);
?>
<section class="hcops-card hcops-email-template-module" id="hcops-agent-email-templates">
 <div class="hcops-card-head"><div><h3>HelpCenter agent email templates</h3><p>Welcome and secure password-reset messages. Each template shows only the shortcodes used by its own subject and body.</p></div></div>
 <div class="hcops-card-body">
  <?php if ($hc_agent_email_notice): ?><p class="hcops-template-notice" role="status"><?php echo esc_html($hc_agent_email_notice); ?></p><?php endif; ?>
  <form method="post" class="hcops-agent-email-form">
   <?php wp_nonce_field('hc_agent_email_templates'); ?>
   <input type="hidden" name="hc_agent_email_templates" value="1">
   <div class="hcops-email-template-grid">
    <?php foreach ($hc_agent_email_templates as $template_id => $template): ?>
     <?php
      $subject = (string) $hc_agent_email_values[$template['subject_key']];
      $body = (string) $hc_agent_email_values[$template['body_key']];
      preg_match_all('/\{[a-zA-Z0-9_]+\}/', $subject . "\n" . $body, $matches);
      $tokens = array_values(array_unique($matches[0]));
     ?>
     <details class="hcops-email-template-card" <?php echo $template_id === 'welcome' ? 'open' : ''; ?>>
      <summary><span><strong><?php echo esc_html($template['title']); ?></strong><small><?php echo esc_html($template['description']); ?></small></span><i class="fa-solid fa-chevron-down"></i></summary>
      <div class="hcops-email-template-fields">
       <label>Subject line<input type="text" name="<?php echo esc_attr($template['subject_key']); ?>" value="<?php echo esc_attr($subject); ?>" maxlength="200"></label>
       <label>Email body<textarea name="<?php echo esc_attr($template['body_key']); ?>" rows="9"><?php echo esc_textarea($body); ?></textarea></label>
       <div class="hcops-template-tokens"><strong>Shortcodes used in this email</strong>
        <?php if ($tokens): foreach ($tokens as $token): ?><code><?php echo esc_html($token); ?></code><?php endforeach; else: ?><small>No shortcodes are currently used by this template.</small><?php endif; ?>
       </div>
      </div>
     </details>
    <?php endforeach; ?>
   </div>
   <div class="hcops-email-template-actions"><span>These changes update the existing HelpCenter agent email options; no messages are sent when you save.</span><button type="submit" class="hcops-small-btn is-primary"><i class="fa-solid fa-floppy-disk"></i> Save agent templates</button></div>
  </form>
 </div>
</section>
<style>
.hcops-email-template-module{margin-top:15px}
.hcops-email-template-grid{display:grid;gap:10px}
.hcops-email-template-card{border:1px solid #e5eaf1;border-radius:12px;background:#fff;overflow:hidden}
.hcops-email-template-card>summary{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;cursor:pointer;list-style:none}
.hcops-email-template-card>summary::-webkit-details-marker{display:none}
.hcops-email-template-card>summary span{display:grid;gap:4px}
.hcops-email-template-card>summary strong{color:#26344b;font-size:12px}
.hcops-email-template-card>summary small{color:#8793a6;font-size:10px}
.hcops-email-template-card>summary i{color:#6b63c9}
.hcops-email-template-fields{display:grid;gap:12px;padding:16px;border-top:1px solid #edf0f5}
.hcops-email-template-fields label{display:grid;gap:6px;color:#526078;font-size:11px;font-weight:700}
.hcops-email-template-fields input,.hcops-email-template-fields textarea{width:100%;box-sizing:border-box;border:1px solid #dce3ed;border-radius:9px;padding:10px 11px;color:#29374e;font:500 12px Inter,sans-serif}
.hcops-email-template-fields textarea{min-height:170px;font-family:ui-monospace,SFMono-Regular,monospace;font-size:11px;line-height:1.6}
.hcops-template-tokens{padding:10px 12px;border:1px solid #e7eaf2;border-radius:9px;background:#f8faff}
.hcops-template-tokens strong{display:block;margin-bottom:6px;color:#66728a;font-size:10px}
.hcops-template-tokens code{display:inline-block;margin:3px 4px 3px 0;padding:4px 6px;border-radius:5px;background:#eeeffc;color:#5146bd;font-size:10px}
.hcops-email-template-actions{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:14px}
.hcops-email-template-actions>span{color:#8793a6;font-size:10px}
.hcops-template-notice{padding:10px 12px;border:1px solid #d8eee2;border-radius:9px;background:#f4fbf6;color:#26734f;font-size:11px}
</style>
