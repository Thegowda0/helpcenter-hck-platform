<?php
/**
 * Shared HelpCenter email-template defaults, option loading and secure save handler.
 * Used by Support Operations and the HCK admin Email Templates page.
 */
if (!defined('ABSPATH')) exit;
if (!current_user_can('manage_options')) return;

$defaults = array(
 'welcome_subject' => 'Your HelpCenter agent account',
 'welcome_body' => "Hello {name},\n\nYour HelpCenter agent account has been created.\nLogin ID: {login}\nAgent portal: {portal}\n\nPlease sign in and change your password if required.",
 'reset_subject' => 'Reset your HelpCenter agent password',
 'reset_body' => "Hello {name},\n\nUse this secure link to reset your password: {reset_url}\n\nIf you did not request this, you can ignore this email.",
 'pending_reply_subject' => 'New reply to your Help Center support request #{ticket_id}',
 'pending_reply_body' => "Hello {customer_name},\n\n{message}\n\nThis ticket is in email follow-up mode. Further updates from our support team will be sent to this email address.\n\nTicket #{ticket_id}",
 'pending_attachment_subject' => 'File attached to your Help Center support request #{ticket_id}',
 'pending_attachment_body' => "Hello {customer_name},\n\nOur support team sent you the file: {attachment_name}. Please find it attached.\n\nTicket #{ticket_id}",
 'side_start_subject' => 'HelpCenter side conversation · Ticket #{ticket_id}',
 'side_start_body' => "A private side conversation \"{side_subject}\" was started by {agent_name}.\n\nOpen the agent workspace: {side_url}",
 'side_reply_subject' => 'New reply · {side_subject}',
 'side_reply_body' => "{agent_name} replied to side conversation \"{side_subject}\" for ticket #{ticket_id}.\n\nOpen the agent workspace: {side_url}",
 'contact_templates_enabled' => '0',
 'contact_customer_subject' => 'We received your message — {site_name}',
 'contact_customer_body' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#263044;line-height:1.6"><h2>We received your message</h2><p>Hi {name},</p><p>Thanks for contacting {site_name}. We have received your message and will reply within 24 hours.</p><p><strong>Subject:</strong> {subject}</p><p>{message}</p>{attachment_link}<p><a href="{helpcenter_url}">Visit Help Center</a></p></body></html>',
 'contact_admin_subject' => '[New Inquiry] {subject}',
 'contact_admin_body' => '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#263044;line-height:1.6"><h2>New HelpCenter inquiry</h2><p><strong>From:</strong> {name} ({email})</p><p><strong>Subject:</strong> {subject}</p><p>{message}</p>{attachment_link}<p>Submitted: {submitted_at}</p></body></html>'
);
$values = array(
 'welcome_subject' => get_option('hc_escalation_agent_welcome_subject', $defaults['welcome_subject']),
 'welcome_body' => get_option('hc_escalation_agent_welcome_body', $defaults['welcome_body']),
 'reset_subject' => get_option('hc_escalation_reset_subject', $defaults['reset_subject']),
 'reset_body' => get_option('hc_escalation_reset_body', $defaults['reset_body']),
 'pending_reply_subject' => get_option('hc_escalation_pending_reply_subject', $defaults['pending_reply_subject']),
 'pending_reply_body' => get_option('hc_escalation_pending_reply_body', $defaults['pending_reply_body']),
 'pending_attachment_subject' => get_option('hc_escalation_pending_attachment_subject', $defaults['pending_attachment_subject']),
 'pending_attachment_body' => get_option('hc_escalation_pending_attachment_body', $defaults['pending_attachment_body']),
 'side_start_subject' => get_option('hc_escalation_side_start_subject', $defaults['side_start_subject']),
 'side_start_body' => get_option('hc_escalation_side_start_body', $defaults['side_start_body']),
 'side_reply_subject' => get_option('hc_escalation_side_reply_subject', $defaults['side_reply_subject']),
 'side_reply_body' => get_option('hc_escalation_side_reply_body', $defaults['side_reply_body']),
 'contact_templates_enabled' => get_option('hc_contact_templates_enabled', $defaults['contact_templates_enabled']),
 'contact_customer_subject' => get_option('hc_contact_customer_subject_template', $defaults['contact_customer_subject']),
 'contact_customer_body' => get_option('hc_contact_customer_body_template', $defaults['contact_customer_body']),
 'contact_admin_subject' => get_option('hc_contact_admin_subject_template', $defaults['contact_admin_subject']),
 'contact_admin_body' => get_option('hc_contact_admin_body_template', $defaults['contact_admin_body'])
);

if (isset($_POST['hc_agent_email_templates']) && check_admin_referer('hc_agent_email_templates')) {
 $values['welcome_subject'] = sanitize_text_field(wp_unslash($_POST['welcome_subject'] ?? ''));
 $values['welcome_body'] = sanitize_textarea_field(wp_unslash($_POST['welcome_body'] ?? ''));
 $values['reset_subject'] = sanitize_text_field(wp_unslash($_POST['reset_subject'] ?? ''));
 $values['reset_body'] = sanitize_textarea_field(wp_unslash($_POST['reset_body'] ?? ''));
 update_option('hc_escalation_agent_welcome_subject', $values['welcome_subject']);
 update_option('hc_escalation_agent_welcome_body', $values['welcome_body']);
 update_option('hc_escalation_reset_subject', $values['reset_subject']);
 update_option('hc_escalation_reset_body', $values['reset_body']);
 foreach (array(
  'pending_reply_subject'=>'hc_escalation_pending_reply_subject','pending_reply_body'=>'hc_escalation_pending_reply_body',
  'pending_attachment_subject'=>'hc_escalation_pending_attachment_subject','pending_attachment_body'=>'hc_escalation_pending_attachment_body',
  'side_start_subject'=>'hc_escalation_side_start_subject','side_start_body'=>'hc_escalation_side_start_body',
  'side_reply_subject'=>'hc_escalation_side_reply_subject','side_reply_body'=>'hc_escalation_side_reply_body'
 ) as $field=>$option) {
  $values[$field] = (substr($field,-8)==='_subject')
   ? sanitize_text_field(wp_unslash($_POST[$field] ?? ''))
   : sanitize_textarea_field(wp_unslash($_POST[$field] ?? ''));
  update_option($option, $values[$field]);
 }
 $values['contact_templates_enabled'] = !empty($_POST['contact_templates_enabled']) ? '1' : '0';
 update_option('hc_contact_templates_enabled', $values['contact_templates_enabled']);
 if ($values['contact_templates_enabled'] === '1') {
  foreach (array(
   'contact_customer_subject'=>'hc_contact_customer_subject_template',
   'contact_customer_body'=>'hc_contact_customer_body_template',
   'contact_admin_subject'=>'hc_contact_admin_subject_template',
   'contact_admin_body'=>'hc_contact_admin_body_template'
  ) as $field=>$option) {
   $values[$field] = (substr($field,-7)==='_subject')
    ? sanitize_text_field(wp_unslash($_POST[$field] ?? ''))
    : wp_kses_post(wp_unslash($_POST[$field] ?? ''));
   update_option($option, $values[$field]);
  }
 }
 echo '<div class="notice notice-success is-dismissible"><p>All HelpCenter email templates saved successfully.</p></div>';
}
