<?php
if (!defined('ABSPATH') || !defined('HCK_ADMIN')) exit;
$hcops_hck_embed = true;

// Keep HCK lifecycle controls in their own form, separate from email templates.
$hcops_hck_settings_section = 'automation';
include HCK_ADMIN . 'settings.php';

$hcops_hck_settings_section = 'email';
include HCK_ADMIN . 'settings.php';
unset($hcops_hck_settings_section, $hcops_hck_embed);
