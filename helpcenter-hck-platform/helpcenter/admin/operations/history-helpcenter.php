<?php
if (!defined('ABSPATH') || !defined('HC_PATH')) exit;
$hcops_support_mode = 'inbox';
include HC_PATH . 'admin/human-support.php';
unset($hcops_support_mode);
