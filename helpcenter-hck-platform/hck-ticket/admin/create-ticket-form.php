<?php
if (!defined('ABSPATH')) exit;
$hck_create_supervisor = function_exists('hck_is_supervisor_user') && hck_is_supervisor_user();
$hck_create_agents = get_users(array('role__in'=>array('administrator','shop_manager','hc_support_agent'),'orderby'=>'display_name','number'=>300));
$hck_create_more = get_users(array('capability'=>'hck_reply_tickets','orderby'=>'display_name','number'=>300));
$hck_create_map=array(); foreach(array_merge((array)$hck_create_agents,(array)$hck_create_more) as $u) $hck_create_map[(int)$u->ID]=$u;
?>
<details class="hck-create-ticket-panel" id="hckCreateOnBehalfPanel">
    <summary><span class="hck-create-ticket-icon"><i class="fas fa-user-plus"></i></span><span><strong>Create ticket on behalf of a customer</strong><small>Record a customer request received by phone, chat or another channel.</small></span><i class="fas fa-chevron-down hck-create-ticket-chevron"></i></summary>
    <form id="hckCreateOnBehalfForm" class="hck-create-ticket-grid">
        <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('hck_nonce')); ?>">
        <div class="hck-create-field"><label>Customer email *</label><input type="email" name="customer_email" required maxlength="190" placeholder="customer@example.com"></div>
        <div class="hck-create-field"><label>Customer name *</label><input type="text" name="customer_name" required maxlength="120" placeholder="Customer name"></div>
        <div class="hck-create-field hck-create-wide"><label>Ticket subject *</label><input type="text" name="subject" required minlength="5" maxlength="200" placeholder="Briefly describe the issue"></div>
        <div class="hck-create-field"><label>Category</label><select name="category"><?php foreach(hck_get_ticket_categories() as $slug=>$label): ?><option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?></select></div>
        <div class="hck-create-field"><label>Priority</label><select name="priority"><option value="low">Low</option><option value="normal" selected>Normal</option><option value="high">High</option><option value="urgent">Urgent</option></select></div>
        <?php if ($hck_create_supervisor): ?><div class="hck-create-field"><label>Assign to agent</label><select name="agent_id"><option value="0">Unassigned</option><?php foreach($hck_create_map as $u): ?><option value="<?php echo (int)$u->ID; ?>"><?php echo esc_html($u->display_name); ?></option><?php endforeach; ?></select></div><?php else: ?><input type="hidden" name="agent_id" value="<?php echo (int)get_current_user_id(); ?>"><div class="hck-create-field"><label>Assignment</label><div class="hck-create-self-assignment"><i class="fas fa-user-check"></i> Assign to me</div></div><?php endif; ?>
        <div class="hck-create-field hck-create-wide"><label>Customer's issue / first message *</label><textarea name="message" rows="4" required minlength="10" placeholder="Write the issue as described by the customer..."></textarea></div>
        <div class="hck-create-actions hck-create-wide"><span id="hckCreateOnBehalfStatus" aria-live="polite">The customer will receive a ticket confirmation email.</span><button type="submit" class="hck-admin-btn hck-admin-btn-primary"><i class="fas fa-ticket-alt"></i> Create ticket</button></div>
    </form>
</details>
