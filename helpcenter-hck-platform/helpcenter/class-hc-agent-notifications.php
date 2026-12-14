<?php
/**
 * Administrator-managed custom notification audio for the agent workspace.
 */
if (!defined('ABSPATH')) exit;

class HC_Agent_Notifications {
    public static function register() {
        add_action('wp_ajax_hc_agent_upload_notification_sound', array(__CLASS__, 'upload_sound'));
        add_action('wp_ajax_hc_agent_remove_notification_sound', array(__CLASS__, 'remove_sound'));
    }

    public static function upload_sound() {
        if (!current_user_can('manage_options') || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
        if (empty($_FILES['sound_file']) || !is_array($_FILES['sound_file'])) {
            wp_send_json_error(array('message' => 'Choose an audio file to upload.'), 400);
        }
        $file = $_FILES['sound_file'];
        if (!empty($file['error'])) wp_send_json_error(array('message' => 'The audio upload failed. Please choose the file again.'), 400);
        if ((int) ($file['size'] ?? 0) < 1 || (int) $file['size'] > 5 * MB_IN_BYTES) {
            wp_send_json_error(array('message' => 'Notification audio must be smaller than 5 MB.'), 400);
        }
        $allowed_extensions = array('mp3', 'wav', 'ogg', 'm4a');
        $extension = strtolower(pathinfo(sanitize_file_name($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($extension, $allowed_extensions, true)) {
            wp_send_json_error(array('message' => 'Use an MP3, WAV, OGG or M4A audio file.'), 400);
        }
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string) finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
            }
        }
        $allowed_mimes = array(
            'mp3' => array('audio/mpeg', 'audio/mp3', 'audio/x-mpeg'),
            'wav' => array('audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'),
            'ogg' => array('audio/ogg', 'application/ogg'),
            'm4a' => array('audio/mp4', 'video/mp4', 'application/octet-stream'),
        );
        if ($mime !== '' && !in_array($mime, $allowed_mimes[$extension], true)) {
            wp_send_json_error(array('message' => 'The uploaded file does not appear to be a supported audio format.'), 400);
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        $mimes = array('mp3'=>'audio/mpeg','wav'=>'audio/wav','ogg'=>'audio/ogg','m4a'=>'audio/mp4');
        $upload = wp_handle_upload($file, array('test_form' => false, 'mimes' => $mimes));
        if (!is_array($upload) || !empty($upload['error']) || empty($upload['url'])) {
            wp_send_json_error(array('message' => is_array($upload) ? ($upload['error'] ?? 'The audio file could not be stored.') : 'The audio file could not be stored.'), 500);
        }
        $url = esc_url_raw($upload['url']);
        update_option('hc_ai_support_alert_sound_upload_url', $url, false);
        update_option('hc_ai_support_alert_sound_upload_name', sanitize_file_name($file['name']), false);
        wp_send_json_success(array('message' => 'Custom notification sound uploaded.', 'url' => $url, 'name' => sanitize_file_name($file['name'])));
    }

    public static function remove_sound() {
        if (!current_user_can('manage_options') || !check_ajax_referer('hc_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => 'Administrator permission required.'), 403);
        }
        delete_option('hc_ai_support_alert_sound_upload_url');
        delete_option('hc_ai_support_alert_sound_upload_name');
        wp_send_json_success(array('message' => 'Custom notification sound removed. Preset sounds remain available.'));
    }
}
