<?php
/**
 * HCK Ticket System - Email Notifications
 * Editable subjects + bodies via admin settings.
 */

if (!defined('ABSPATH')) exit;

/**
 * Check if emails are enabled
 */
function hck_emails_enabled() {
    return hck_get_setting('hck_email_notifications', '1') === '1';
}

/**
 * Send an email
 */
function hck_send_mail($to, $subject, $body) {
    $site_name  = hck_get_setting('hck_site_title', get_bloginfo('name'));
    $from_email = hck_get_setting('hck_support_email', get_option('admin_email'));

    $headers = array(
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . $site_name . ' <' . $from_email . '>',
    );

    error_log('[HCK EMAIL] Sending to: ' . $to . ' | Subject: ' . $subject);
    $result = wp_mail($to, $subject, $body, $headers);
    error_log('[HCK EMAIL] Result: ' . ($result ? 'SENT' : 'FAILED'));
    return $result;
}

/**
 * Base HTML email template (fallback wrapper for legacy use)
 */
function hck_email_template($heading, $heading_color, $content_html) {
    $site_name = hck_get_setting('hck_site_title', get_bloginfo('name'));
    $year = date('Y');

    return '<!DOCTYPE html>
<html><head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:40px 20px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.08);">
<tr><td style="background:' . $heading_color . ';padding:30px;text-align:center;">
<h1 style="color:#fff;margin:0;font-size:22px;font-weight:700;">' . esc_html($heading) . '</h1>
</td></tr>
<tr><td style="padding:32px 28px;">
' . $content_html . '
</td></tr>
<tr><td style="padding:20px 28px;text-align:center;border-top:1px solid #E2E8F0;">
<p style="margin:0;font-size:12px;color:#94A3B8;">' . esc_html($site_name) . ' &copy; ' . $year . '</p>
</td></tr>
</table>
</td></tr>
</table>
</body></html>';
}

/**
 * Info table helper
 */
function hck_email_info_table($rows) {
    $html = '<table width="100%" cellpadding="0" cellspacing="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;margin:16px 0;border-collapse:collapse;">';
    foreach ($rows as $label => $value) {
        $html .= '<tr>';
        $html .= '<td style="padding:12px 16px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#475569;font-size:13px;width:40%;">' . esc_html($label) . '</td>';
        $html .= '<td style="padding:12px 16px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:13px;">' . wp_kses_post($value) . '</td>';
        $html .= '</tr>';
    }
    $html .= '</table>';
    return $html;
}

/**
 * Button helper
 */
function hck_email_button($text, $url) {
    return '<p style="text-align:center;margin:24px 0;"><a href="' . esc_url($url) . '" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">' . esc_html($text) . '</a></p>';
}

// =============================================
// DEFAULT TEMPLATES
// =============================================
function hck_get_default_email_templates() {
    $brand      = '#6366F1';
    $brand_dark = '#4F46E5';
    $site_name  = '{site_name}';

    // ------------------------------------------------------------
    // Shared wrapper: header + body + footer
    // ------------------------------------------------------------
    $wrap = function($heading, $color, $body) use ($site_name) {
        return '<!DOCTYPE html>
<html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $heading . '</title></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;-webkit-font-smoothing:antialiased;">
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F1F5F9;padding:40px 16px;">
<tr><td align="center">
<table width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(15,23,42,0.08);">
  <tr><td style="background:linear-gradient(135deg,' . $color . ' 0%,' . $color . 'CC 100%);padding:32px 28px;text-align:center;">
    <h1 style="color:#FFFFFF;margin:0;font-size:22px;font-weight:700;letter-spacing:-0.3px;">' . $heading . '</h1>
  </td></tr>
  <tr><td style="padding:36px 32px;">
    ' . $body . '
  </td></tr>
  <tr><td style="padding:20px 32px 24px;text-align:center;border-top:1px solid #F1F5F9;">
    <p style="margin:0 0 6px;font-size:12px;color:#94A3B8;line-height:1.5;">This email was sent by <strong style="color:#64748B;">' . $site_name . '</strong>. If you didn\'t request this, you can safely ignore it.</p>
    <p style="margin:0;font-size:11px;color:#CBD5E1;">&copy; ' . date('Y') . ' ' . $site_name . '. All rights reserved.</p>
  </td></tr>
</table>
</td></tr>
</table>
</body></html>';
    };

    return array(

        // =========================================================
        // 1. NEW TICKET — CUSTOMER
        // =========================================================
        'email_new_ticket_customer' => $wrap('Ticket Received', $brand, '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Thanks for reaching out. We\'ve received your ticket and our team will get back to you as soon as possible.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket Number</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Priority</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{priority}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">View Your Ticket</a>
  </td></tr>
</table>

<p style="font-size:12px;color:#94A3B8;text-align:center;margin:28px 0 0;line-height:1.6;">Tip: you can reply directly from the ticket page to add more details or attach files.</p>
'),

        // =========================================================
        // 2. NEW TICKET — ADMIN
        // =========================================================
        'email_agent_ticket_assigned' => $wrap('Ticket Assigned to You', '#4F46E5', '<p>Hello {agent_name},</p><p>A support ticket has been assigned to you. Please review the customer details and continue the conversation from your agent workspace.</p><p><strong>Ticket:</strong> {ticket_number}<br><strong>Customer:</strong> {customer_name}<br><strong>Subject:</strong> {ticket_subject}<br><strong>Priority:</strong> {priority}</p><p style="text-align:center;margin:24px 0;"><a href="{admin_url}" style="display:inline-block;background:#4F46E5;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:700;font-size:14px;">Open assigned ticket</a></p>'),

        'email_new_ticket_admin' => $wrap('New Support Ticket', '#EF4444', '
<p style="font-size:15px;color:#0F172A;margin:0 0 20px;font-weight:600;">A new ticket has been submitted.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Customer</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{customer_name}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Category</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{category}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Priority</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;font-weight:600;">{priority}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{admin_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Open in Admin Panel</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 3. ADMIN REPLY — CUSTOMER
        // =========================================================
        'email_admin_reply' => $wrap('New Reply on Your Ticket', '#10B981', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Our support team has responded to your ticket. You can read the reply and continue the conversation from the link below.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">View Reply</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 4. CUSTOMER REPLY — ADMIN
        // =========================================================
        'email_customer_reply' => $wrap('Customer Replied', '#8B5CF6', '
<p style="font-size:15px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hello {agent_name},</p><p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 20px;">The customer has added a new reply to a ticket currently assigned to you. Please review the latest message and respond from your agent workspace.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Customer</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;">{customer_name}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{admin_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Open Ticket</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 5. TICKET RESOLVED
        // =========================================================
        'email_ticket_resolved' => $wrap('Ticket Resolved', '#10B981', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Great news — your support ticket has been resolved. If the issue is fully taken care of, feel free to rate your experience.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto 24px;">
  <tr><td style="border-radius:10px;background:#F59E0B;">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Rate Your Experience</a>
  </td></tr>
</table>

<p style="font-size:13px;color:#64748B;text-align:center;margin:0;">If you need more help, simply reply to reopen the ticket.</p>
'),

        // =========================================================
        // 6. TICKET CLOSED
        // =========================================================
        'email_ticket_closed' => $wrap('Ticket Closed', '#64748B', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">Your ticket has been closed. Thanks for contacting us — if you need anything else, feel free to open a new ticket anytime.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #E2E8F0;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#64748B;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:' . $brand . ';">
    <a href="{create_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Create New Ticket</a>
  </td></tr>
</table>
'),

        // =========================================================
        // 7. INACTIVITY REMINDER
        // =========================================================
        'email_reminder' => $wrap('We\'re Waiting for Your Reply', '#F59E0B', '
<p style="font-size:16px;color:#0F172A;margin:0 0 8px;font-weight:600;">Hi {customer_name},</p>
<p style="font-size:14px;color:#475569;line-height:1.6;margin:0 0 24px;">We replied to your ticket <strong>{days_inactive} days ago</strong> and haven\'t heard back yet. If we don\'t hear from you within <strong>{days_remaining} days</strong>, this ticket will be closed automatically.</p>

<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:12px;margin:0 0 28px;border-collapse:separate;overflow:hidden;">
  <tr>
    <td style="padding:14px 18px;border-bottom:1px solid #FDE68A;font-weight:600;color:#92400E;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;width:42%;">Ticket</td>
    <td style="padding:14px 18px;border-bottom:1px solid #FDE68A;color:#0F172A;font-size:14px;font-weight:600;">{ticket_number}</td>
  </tr>
  <tr>
    <td style="padding:14px 18px;font-weight:600;color:#92400E;font-size:12px;text-transform:uppercase;letter-spacing:0.5px;">Subject</td>
    <td style="padding:14px 18px;color:#0F172A;font-size:14px;">{ticket_subject}</td>
  </tr>
</table>

<table cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
  <tr><td style="border-radius:10px;background:#F59E0B;">
    <a href="{ticket_url}" style="display:inline-block;color:#FFFFFF;padding:14px 36px;text-decoration:none;font-weight:600;font-size:14px;border-radius:10px;">Reply Now</a>
  </td></tr>
</table>
'),
        // Additional transactional emails previously sent with hard-coded bodies.
        'email_ticket_merge_customer' => $wrap('Tickets Consolidated', '#6366F1', '<p>Hi {customer_name},</p><p>Your support tickets <strong>{source_ticket_number}</strong> and <strong>{target_ticket_number}</strong> have been consolidated so our team can continue helping you in one conversation.</p><p>Your previous messages and attachments are available in the consolidated ticket.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Open consolidated ticket</a></p>'),
        'email_reopen_request_admin' => $wrap('Customer Reopen Request', '#8B5CF6', '<p>A customer has requested that a closed or resolved ticket be reopened.</p><p><strong>Ticket:</strong> {ticket_number}<br><strong>Customer:</strong> {customer_name}<br><strong>Reason:</strong> {reason}</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{admin_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Review request</a></p>'),
        'email_reopen_approved_customer' => $wrap('Ticket Reopened', '#10B981', '<p>Hi {customer_name},</p><p>Your request to reopen support ticket <strong>{ticket_number}</strong> has been approved. You can continue the conversation in your support portal.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Continue conversation</a></p>'),
        'email_reopen_rejected_customer' => $wrap('Reopen Request Update', '#64748B', '<p>Hi {customer_name},</p><p>Your request to reopen support ticket <strong>{ticket_number}</strong> was not approved.</p><p>{reason}</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{create_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Create a new ticket</a></p>'),
        'email_guest_otp' => $wrap('Verify Ticket Access', '#4F46E5', '<p>Use the following one-time code to access support ticket <strong>{ticket_number}</strong>.</p><p style="font-size:30px;font-weight:700;letter-spacing:7px;text-align:center;color:#312E81;">{verification_code}</p><p>This code expires in 10 minutes. Do not share it with anyone.</p>'),
        'email_guest_account_password' => $wrap('Set Your Support Account Password', '#4F46E5', '<p>Hello {customer_name},</p><p>Your support account has been created. Use the secure link below to choose your password.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{reset_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Set account password</a></p><p>This secure link can only be used once. If you did not request this account, please contact support.</p>'),
        'email_account_password_reset' => $wrap('Reset Your Support Account Password', '#4F46E5', '<p>Hello {customer_name},</p><p>We received a request to reset the password for your support account.</p><p>Use the secure button below to choose a new password. This link expires and can only be used once.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{reset_url}" style="display:inline-block;background:#4F46E5;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:700;font-size:14px;">Reset password</a></p><p>If you did not request this change, you can ignore this email. Your current password will remain unchanged.</p>'),
        'email_guest_access_link' => $wrap('Secure Ticket Access', '#4F46E5', '<p>Hi {customer_name},</p><p>Here is a new secure access link for your support ticket <strong>{ticket_number}</strong>. Open the link and enter the one-time code sent to this email address.</p><p>Replies must be submitted through the ticket portal; email replies are not added to the ticket.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Access your support ticket</a></p>'),
        'email_followup_created_customer' => $wrap('Follow-up Ticket Created', '#4F46E5', '<p>Hello {customer_name},</p><p>{followup_reason}</p><p>We have recorded your concern in our ticket system.</p><p><strong>Ticket reference:</strong> {ticket_number}</p><p>Please use the ticket portal for all further replies. Replies to this email will not be added to your ticket. Your original chatbot conversation is retained as read-only history.</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{ticket_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">View and reply to your ticket</a></p>'),
        'email_followup_created_internal' => $wrap('Automatic HelpCenter Follow-up Created', '#F59E0B', '<p>A HelpCenter human-support request was automatically converted after five minutes without an agent connecting.</p><p><strong>Ticket:</strong> {ticket_number}<br><strong>Customer:</strong> {customer_name} ({customer_email})<br><strong>Concern:</strong> {reason}</p>' . '<p style="text-align:center;margin:24px 0;"><a href="{admin_url}" style="display:inline-block;background:#6366F1;color:#fff;padding:14px 32px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px;">Open ticket</a></p>'),
    );
}

/**
 * Default subjects
 */
function hck_get_default_email_subjects() {
    return array(
        'email_new_ticket_customer' => '[{ticket_number}] Ticket Created - {site_name}',
        'email_new_ticket_admin'    => '[NEW TICKET] {ticket_number} - {ticket_subject}',
        'email_agent_ticket_assigned' => '[Assigned to you] {ticket_number} - {ticket_subject}',
        'email_admin_reply'         => '[{ticket_number}] New Reply - {site_name}',
        'email_customer_reply'      => '[{ticket_number}] Customer Reply - {site_name}',
        'email_ticket_resolved'     => '[{ticket_number}] Ticket Resolved - {site_name}',
        'email_ticket_closed'       => '[{ticket_number}] Ticket Closed - {site_name}',
        'email_reminder'            => '[{ticket_number}] Reminder - {site_name}',
        'email_ticket_merge_customer' => '[{target_ticket_number}] Support tickets consolidated - {site_name}',
        'email_reopen_request_admin' => '[Action required] Reopen request - {ticket_number}',
        'email_reopen_approved_customer' => '[{ticket_number}] Your ticket has been reopened',
        'email_reopen_rejected_customer' => '[{ticket_number}] Update on your reopen request',
        'email_guest_otp' => 'Your support ticket verification code',
        'email_guest_account_password' => 'Set your support account password',
        'email_account_password_reset' => 'Reset your Support Center password',
        'email_guest_access_link' => '[{ticket_number}] Secure ticket access link',
        'email_followup_created_customer' => 'Follow-up created · {ticket_number}',
        'email_followup_created_internal' => 'Automatic HelpCenter follow-up created · {ticket_number}',
    );
}

/**
 * Get a template body (saved or default)
 */
function hck_get_email_template($key) {
    $saved = hck_get_setting($key, '');
    if (trim($saved) !== '') return $saved;
    $defaults = hck_get_default_email_templates();
    return isset($defaults[$key]) ? $defaults[$key] : '';
}

/**
 * Get a template subject (saved or default)
 */
function hck_get_email_subject($key) {
    $saved = hck_get_setting($key . '_subject', '');
    if (trim($saved) !== '') return $saved;
    $defaults = hck_get_default_email_subjects();
    return isset($defaults[$key]) ? $defaults[$key] : '';
}

/** Send one of the editable, previewable HCK templates. */
function hck_send_template_mail($to, $key, $tags = array(), $fallback_subject = '') {
    $essential_account_email = in_array((string)$key, array('email_account_password_reset','email_guest_account_password'), true);
    if ((!hck_emails_enabled() && !$essential_account_email) || !is_email($to)) return false;
    $subject_template = hck_get_email_subject($key);
    if ($subject_template === '') $subject_template = $fallback_subject;
    $subject = hck_replace_email_tags($subject_template, $tags);
    $body = hck_replace_email_tags(hck_get_email_template($key), $tags);
    if ($body === '') return false;
    return hck_send_mail($to, $subject, $body);
}

/**
 * Replace template tags with values
 */
function hck_replace_email_tags($text, $data = array()) {
    $defaults = array(
        '{ticket_number}'  => '',
        '{ticket_subject}' => '',
        '{ticket_id}'      => '',
        '{customer_name}'  => '',
        '{customer_email}' => '',
        '{site_name}'      => hck_get_setting('hck_site_title', get_bloginfo('name')),
        '{status}'         => '',
        '{priority}'       => '',
        '{category}'       => '',
        '{admin_name}'     => '',
        '{agent_name}'     => '',
        '{reply}'          => '',
        '{ticket_url}'     => '',
        '{admin_url}'      => '',
        '{create_url}'     => home_url('/ticket/create/'),
        '{order_id}'       => '',
        '{order_details}'  => '',
        '{rating}'         => '',
        '{current_date}'   => date('F j, Y'),
        '{current_time}'   => date('g:i A'),
        '{days_inactive}'  => '',
        '{days_remaining}' => '',
        '{verification_code}' => '',
        '{reset_url}' => '',
        '{reason}' => '',
        '{followup_reason}' => '',
        '{source_ticket_number}' => '',
        '{target_ticket_number}' => '',
        '{sla_label}' => '',
    );
    $data = array_merge($defaults, $data);
    foreach ($data as $tag => $value) {
        $text = str_replace($tag, $value, $text);
    }
    return $text;
}

/**
 * Resolve customer contact details for both registered and unclaimed guest tickets.
 */
function hck_ticket_notification_email($ticket, $user = null) {
    if ($user && !empty($user->user_email) && is_email($user->user_email)) return $user->user_email;
    $email = isset($ticket->customer_email) ? sanitize_email($ticket->customer_email) : '';
    return is_email($email) ? $email : '';
}


/** Build tag map for a ticket. */
function hck_email_build_tags($ticket, $user) {
    $ticket_id  = (int) $ticket->id;
    $ticket_num = hck_get_ticket_number($ticket);
    $customer_name = !empty($ticket->customer_name) ? $ticket->customer_name : ($user ? hck_get_user_display($user->ID) : hck_get_user_display(hck_get_ticket_user_id($ticket)));
    return array(
        '{ticket_number}'  => $ticket_num,
        '{ticket_subject}' => $ticket->subject,
        '{ticket_id}'      => $ticket_id,
        '{customer_name}'  => $customer_name,
        '{customer_email}' => hck_ticket_notification_email($ticket, $user),
        '{status}'         => hck_get_status_label($ticket->status),
        '{priority}'       => hck_get_priority_label($ticket->priority),
        '{category}'       => ucfirst($ticket->category),
        '{ticket_url}'     => hck_customer_url('view/' . $ticket_id . '/'),
        '{admin_url}'      => hck_admin_url('view/' . $ticket_id . '/'),
    );
}

// =============================================
// NOTIFICATION: NEW TICKET (CUSTOMER)
// =============================================
function hck_notify_new_ticket_customer($ticket_id) {
    if (!hck_emails_enabled()) return false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return false;
    $tags = hck_email_build_tags($ticket, $user);
    if (!$user && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return false;
        $tags['{ticket_url}'] = $guest_url;
        $tags['{customer_name}'] = $ticket->customer_name ?: 'Customer';
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_new_ticket_customer'), $tags);
    if (!$user) { if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('Open your support ticket',$guest_url); $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">For guest access, open this unique link and enter the one-time code sent to this email address. You can choose to create a website account or continue without one. Please send all replies through the ticket portal; email replies are not added to the ticket.</p>'; }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_new_ticket_customer'), $tags);
    return hck_send_mail($email, $subject, $body);
}

// =============================================
// NOTIFICATION: NEW TICKET (ADMIN)
// =============================================
function hck_notify_new_ticket_admin($ticket_id) {
    if (!hck_emails_enabled()) return false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $admin_email = hck_get_setting('hck_support_email', get_option('admin_email'));
    if (!is_email($admin_email)) return false;
    $tags = hck_email_build_tags($ticket, $user);
    $body = hck_replace_email_tags(hck_get_email_template('email_new_ticket_admin'), $tags);
    $subject = hck_replace_email_tags(hck_get_email_subject('email_new_ticket_admin'), $tags);
    return hck_send_mail($admin_email, $subject, $body);
}

// =============================================
// NOTIFICATION: TICKET ASSIGNED TO AGENT
// =============================================
function hck_notify_agent_ticket_assigned($ticket_id, $agent_id) {
    $ticket = hck_get_ticket($ticket_id);
    $agent = get_userdata(absint($agent_id));
    if (!$ticket || !$agent) return false;

    // Browser push is a separate channel from email preferences. The HelpCenter
    // service worker is shared by the agent portal, but HCK ticket records remain
    // in HCK and are linked only by the notification URL/context ID.
    if (class_exists('HC_Web_Push')) {
        $assignment_stamp = preg_replace('/[^0-9]/', '', (string)($ticket->updated_at ?? ''));
        if ($assignment_stamp === '') $assignment_stamp = (string)current_time('timestamp');
        HC_Web_Push::send(
            'agent',
            (int)$agent_id,
            'HCK ticket assigned',
            'HCK ticket #' . (int)$ticket_id . ' has been assigned to you.',
            hck_admin_url('view/' . (int)$ticket_id . '/'),
            'hck-agent-assigned-' . (int)$ticket_id . '-' . (int)$agent_id . '-' . $assignment_stamp,
            (int)$ticket_id,
            (string)($ticket->updated_at ?? '')
        );
    }

    if (!hck_emails_enabled() || !is_email($agent->user_email)) return false;
    $customer=get_userdata(hck_get_ticket_user_id($ticket));
    $tags=hck_email_build_tags($ticket,$customer);
    $tags['{agent_name}']=$agent->display_name?:$agent->user_login;
    $body=hck_replace_email_tags(hck_get_email_template('email_agent_ticket_assigned'),$tags);
    $subject=hck_replace_email_tags(hck_get_email_subject('email_agent_ticket_assigned'),$tags);
    return hck_send_mail($agent->user_email,$subject,$body);
}

// =============================================
// NOTIFICATION: ADMIN REPLY (CUSTOMER)
// =============================================
function hck_notify_customer_on_reply($ticket_id) {
    if (!hck_emails_enabled()) return false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return false;
    $tags = hck_email_build_tags($ticket, $user);
    if (!$user && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return false;
        $tags['{ticket_url}'] = $guest_url;
        $tags['{customer_name}'] = $ticket->customer_name ?: 'Customer';
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_admin_reply'), $tags);
    if (!$user) { if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('View and reply to your ticket',$guest_url); $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">Open this unique ticket link and enter the one-time code sent to this email address to view and reply. Email replies are not added to the ticket.</p>'; }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_admin_reply'), $tags);
    return hck_send_mail($email, $subject, $body);
}

// =============================================
// NOTIFICATION: CUSTOMER REPLY (ADMIN)
// =============================================
function hck_notify_admin_on_reply($ticket_id, $message_id = 0) {
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $assigned_id = function_exists('hck_get_ticket_agent_id') ? hck_get_ticket_agent_id($ticket) : 0;
    $assigned_agent = $assigned_id ? get_userdata($assigned_id) : false;

    // A public customer reply should reach the assigned agent even when HCK
    // email notifications are disabled. Internal notes are filtered upstream.
    // The message ID makes the durable push-outbox key idempotent on job retries.
    if ($assigned_id && $assigned_agent && class_exists('HC_Web_Push')) {
        $message_id = absint($message_id);
        $reply_tag = $message_id
            ? 'hck-agent-reply-' . (int)$ticket_id . '-' . $message_id
            : 'hck-agent-reply-' . (int)$ticket_id . '-' . substr(md5((string)($ticket->updated_at ?? '') . '|' . (string)($ticket->status ?? '')), 0, 12);
        HC_Web_Push::send(
            'agent',
            (int)$assigned_id,
            'New customer reply on HCK ticket',
            'A customer has replied to HCK ticket #' . (int)$ticket_id . '. Open the ticket to respond.',
            hck_admin_url('view/' . (int)$ticket_id . '/'),
            $reply_tag,
            (int)$ticket_id,
            (string)($ticket->updated_at ?? '')
        );
    }

    // Browser push is independent; preserve the existing email preference and
    // return value for callers that use this function to track mail delivery.
    if (!hck_emails_enabled()) return false;
    // Customer replies go to the agent who currently owns the ticket. Only
    // unassigned tickets fall back to the configured support mailbox.
    $recipient = ($assigned_agent && is_email($assigned_agent->user_email))
        ? $assigned_agent->user_email
        : hck_get_setting('hck_support_email', get_option('admin_email'));
    if (!is_email($recipient)) return false;
    $tags = hck_email_build_tags($ticket, $user);
    $tags['{agent_name}'] = $assigned_agent ? ($assigned_agent->display_name ?: $assigned_agent->user_login) : 'Support Team';
    $tags['{reply}'] = 'A customer has replied to this ticket. Please open the ticket to review the latest message.';
    $body = hck_replace_email_tags(hck_get_email_template('email_customer_reply'), $tags);
    $subject = hck_replace_email_tags(hck_get_email_subject('email_customer_reply'), $tags);
    return hck_send_mail($recipient, $subject, $body);
}

// =============================================
// NOTIFICATION: TICKET RESOLVED
// =============================================
function hck_notify_ticket_resolved($ticket_id) {
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $event_stamp = preg_replace('/[^0-9]/', '', (string)($ticket->resolved_at ?: $ticket->updated_at ?: $ticket->created_at));
    if ($event_stamp === '') $event_stamp = substr(hash('sha256', (int)$ticket_id . '|resolved'), 0, 12);
    if (class_exists('HC_Web_Push')) {
        HC_Web_Push::send('customer',(int)$ticket_id,'Your support ticket was resolved',
            'Support has marked ticket #'.(int)$ticket_id.' as resolved. Open the ticket to review the update.',
            hck_customer_url('view/'.(int)$ticket_id.'/'),
            'hck-customer-status-'.(int)$ticket_id.'-resolved-'.$event_stamp,(int)$ticket_id,
            (string)($ticket->resolved_at ?: $ticket->updated_at ?: ''));
    }
    if (!hck_emails_enabled()) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return false;
    $tags = hck_email_build_tags($ticket, $user);
    if (!$user && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return false;
        $tags['{ticket_url}'] = $guest_url;
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_ticket_resolved'), $tags);
    if (!$user && !empty($guest_url)) {
        if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('Open your support ticket',$guest_url);
        $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">Use this unique link and the one-time code sent to your email to securely view your guest ticket.</p>';
    }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_ticket_resolved'), $tags);
    return hck_send_mail($email, $subject, $body);
}

// =============================================
// NOTIFICATION: TICKET CLOSED
// =============================================
function hck_notify_ticket_closed($ticket_id) {
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $event_stamp = preg_replace('/[^0-9]/', '', (string)($ticket->closed_at ?: $ticket->updated_at ?: $ticket->created_at));
    if ($event_stamp === '') $event_stamp = substr(hash('sha256', (int)$ticket_id . '|closed'), 0, 12);
    if (class_exists('HC_Web_Push')) {
        HC_Web_Push::send('customer',(int)$ticket_id,'Your support ticket was closed',
            'Support has closed ticket #'.(int)$ticket_id.'. Open the ticket to review its history or request reopening.',
            hck_customer_url('view/'.(int)$ticket_id.'/'),
            'hck-customer-status-'.(int)$ticket_id.'-closed-'.$event_stamp,(int)$ticket_id,
            (string)($ticket->closed_at ?: $ticket->updated_at ?: ''));
    }
    if (!hck_emails_enabled()) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return false;
    $tags = hck_email_build_tags($ticket, $user);
    if (!$user && class_exists('HCK_HelpCenter_Integration')) {
        $guest_url = HCK_HelpCenter_Integration::create_guest_access_link($ticket_id, $email, $ticket->customer_name ?: 'Customer');
        if (!$guest_url) return false;
        $tags['{ticket_url}'] = $guest_url;
    }
    $body = hck_replace_email_tags(hck_get_email_template('email_ticket_closed'), $tags);
    if (!$user && !empty($guest_url)) {
        if (strpos($body, esc_url($guest_url)) === false) $body .= hck_email_button('Open your support ticket',$guest_url);
        $body .= '<p style="font-size:12px;color:#64748B;line-height:1.6">Use this unique link and the one-time code sent to your email to securely view your guest ticket.</p>';
    }
    $subject = hck_replace_email_tags(hck_get_email_subject('email_ticket_closed'), $tags);
    return hck_send_mail($email, $subject, $body);
}

// =============================================
// NOTIFICATION: REMINDER (waiting on customer)
// =============================================
function hck_notify_reminder($ticket_id, $days_inactive, $days_remaining) {
    if (!hck_emails_enabled()) return false;
    $ticket = hck_get_ticket($ticket_id);
    if (!$ticket) return false;
    $user = get_userdata(hck_get_ticket_user_id($ticket));
    if (!$user) return false;
    $email = hck_ticket_notification_email($ticket, $user);
    if (!$email) return false;

    $tags = hck_email_build_tags($ticket, $user);
    $tags['{days_inactive}']  = (string) (int) $days_inactive;
    $tags['{days_remaining}'] = (string) (int) $days_remaining;

    $body    = hck_replace_email_tags(hck_get_email_template('email_reminder'), $tags);
    $subject = hck_replace_email_tags(hck_get_email_subject('email_reminder'), $tags);

    return hck_send_mail($email, $subject, $body);
}
