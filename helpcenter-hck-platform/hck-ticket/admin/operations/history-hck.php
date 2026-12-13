<?php
if (!defined('ABSPATH') || !defined('HCK_ADMIN')) exit;
$hcops_hck_history_embed = true;
include HCK_ADMIN . 'tickets.php';
unset($hcops_hck_history_embed);
