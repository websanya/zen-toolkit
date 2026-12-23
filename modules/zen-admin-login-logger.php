<?php
/**
 * MU Plugin: Admin Login Logger
 * Automatically logs logins of admins with timestamp.
 */
if (!defined('ABSPATH')) exit;

// Production mu-плагин уже пишет те же события и загружается первым.
if (function_exists('write_admin_log')) return;

$hostname = $_SERVER['HTTP_HOST'] ?? 'unknown-site';
$log_dir = function_exists( 'zen_env_audit_dir' ) ? zen_env_audit_dir() : '/var/www/admin-audit-logs';
$log_file = rtrim($log_dir, '/') . '/' . $hostname . '_admin.log';

function zen_write_admin_log($message) {
    global $log_file, $log_dir;

    if (!is_dir($log_dir)) return;
    if (!is_writable($log_dir)) return;

    $line = sprintf("[%s] %s (%s)\n", date('Y-m-d H:i:s'), $message, $_SERVER['REMOTE_ADDR'] ?? '-');
    file_put_contents($log_file, $line, FILE_APPEND);
}

add_action('wp_login', function($login, $user) {
    if (!in_array('administrator', $user->roles)) return;
    zen_write_admin_log("LOGIN: $login");
}, 10, 2);

add_action('clear_auth_cookie', function() {
    $user = wp_get_current_user();
    if (empty($user->user_login) || !in_array('administrator', $user->roles)) return;
    zen_write_admin_log("LOGOUT: {$user->user_login}");
});