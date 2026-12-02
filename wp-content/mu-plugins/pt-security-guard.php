<?php
/**
 * Plugin Name: PT Security Guard
 * Description: Blocks known C2 endpoints, prevents credential-harvester/webshell resurrection, and purges rogue admin accounts.
 * Version:     1.0.0
 */

defined('ABSPATH') || exit;

// 1. Block known webshell cookies / request signatures immediately.
if (
    (isset($_COOKIE['user_id']) && $_COOKIE['user_id'] === 'admin@h4x0rqt') ||
    (isset($_REQUEST['_a'], $_REQUEST['_p']) && in_array($_REQUEST['_a'], array('ls', 'rd', 'sv', 'dl', 'up', 'mk'), true))
) {
    status_header(403);
    exit('Forbidden');
}

// 2. Auto-remove known dropper / harvester files if anything attempts to recreate them.
$pt_sec_forbidden_files = array(
    WP_CONTENT_DIR . '/mu-plugins/.cache.php',
    WP_CONTENT_DIR . '/upgrade/.cache.php',
    WP_CONTENT_DIR . '/bootstrap.cache.php',
    WP_CONTENT_DIR . '/xcommand.php',
    WP_CONTENT_DIR . '/alfa.php',
);
foreach ($pt_sec_forbidden_files as $pt_sec_file) {
    if (is_file($pt_sec_file)) {
        @chmod($pt_sec_file, 0600);
        @unlink($pt_sec_file);
        error_log('[PT Security Guard] Removed unauthorized file: ' . $pt_sec_file);
    }
}

// 3. Block outbound HTTP requests to known malicious C2 hosts/IPs.
add_filter(
    'pre_http_request',
    static function ($preempt, $parsed_args, $url) {
        if (!is_string($url) || $url === '') {
            return $preempt;
        }
        $blocked_indicators = array(
            '45.61.187.50',
            'privateprok.pages.dev',
            'getshellxxxx',
            ':50001/data.php',
        );
        $lower_url = strtolower($url);
        foreach ($blocked_indicators as $indicator) {
            if (strpos($lower_url, $indicator) !== false) {
                error_log('[PT Security Guard] Blocked outbound C2 request: ' . $url);
                return new WP_Error('pt_sec_blocked_host', 'Blocked outbound request to untrusted host.');
            }
        }
        return $preempt;
    },
    1,
    3
);

// 4. Strip fake/malicious plugins if still referenced in active_plugins option.
add_filter(
    'option_active_plugins',
    static function ($plugins) {
        if (!is_array($plugins)) {
            return $plugins;
        }
        $blocked_plugins = array(
            'redis-cache-pro/redis-cache-pro.php',
            'w2s-fire-7dbc3b/w2s-fire-7dbc3b.php',
            'w2s-guard-7dbc3b/w2s-guard-7dbc3b.php',
        );
        return array_values(array_diff($plugins, $blocked_plugins));
    },
    1
);

// 5. Block authentication & active sessions for rogue accounts injected by fake redis-cache-pro dropper.
add_filter(
    'authenticate',
    static function ($user, $username) {
        $rogue_logins = array('adminlin', 'admin_lin');
        if (is_string($username) && in_array(strtolower(trim($username)), $rogue_logins, true)) {
            return new WP_Error('pt_sec_blocked_user', 'Access denied.');
        }
        if ($user instanceof WP_User) {
            if (
                in_array(strtolower($user->user_login), $rogue_logins, true) ||
                strtolower($user->user_email) === 'u@u.com'
            ) {
                return new WP_Error('pt_sec_blocked_user', 'Access denied.');
            }
        }
        return $user;
    },
    1,
    2
);

add_filter(
    'determine_current_user',
    static function ($user_id) {
        if (!$user_id) {
            return $user_id;
        }
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT user_login, user_email FROM {$wpdb->users} WHERE ID = %d LIMIT 1",
                (int) $user_id
            )
        );
        if ($row) {
            $login = strtolower((string) $row->user_login);
            $email = strtolower((string) $row->user_email);
            if (in_array($login, array('adminlin', 'admin_lin'), true) || $email === 'u@u.com') {
                return 0;
            }
        }
        return $user_id;
    },
    99
);

// 6. One-time DB cleanup of rogue admin accounts (adminlin / admin_lin / u@u.com).
add_action(
    'init',
    static function () {
        if (get_option('pt_sec_purged_rogue_admins_v1') === '1') {
            return;
        }
        global $wpdb;
        $rogue_ids = $wpdb->get_col(
            "SELECT ID FROM {$wpdb->users} WHERE user_login IN ('adminlin', 'admin_lin') OR user_email = 'u@u.com'"
        );
        if (!empty($rogue_ids)) {
            foreach ($rogue_ids as $rid) {
                $rid = (int) $rid;
                if ($rid > 0) {
                    $wpdb->delete($wpdb->usermeta, array('user_id' => $rid), array('%d'));
                    $wpdb->delete($wpdb->users, array('ID' => $rid), array('%d'));
                    if (function_exists('clean_user_cache')) {
                        clean_user_cache($rid);
                    }
                    error_log('[PT Security Guard] Purged rogue admin user ID: ' . $rid);
                }
            }
        }
        update_option('pt_sec_purged_rogue_admins_v1', '1', true);
    },
    1
);
