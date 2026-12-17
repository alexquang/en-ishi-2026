<?php
/**
 * Nextend Social Login (Google) Popup + postMessage + AJAX UI Refresh.
 * Keeps exact scroll position and avoids full-page reload on Google login.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

/**
 * Detect whether the active NSL authentication request originated from our popup flow.
 */
function enishi_is_nsl_popup_flow_active(): bool
{
    if (!empty($_COOKIE['nsl_popup_flow']) && $_COOKIE['nsl_popup_flow'] === '1') {
        return true;
    }

    if (!empty($_REQUEST['redirect'])) {
        $req_redirect = rawurldecode(wp_unslash((string) $_REQUEST['redirect']));
        if (strpos($req_redirect, 'nsl_done=1') !== false) {
            return true;
        }
    }

    if (class_exists('\NSL\Persistent\Persistent')) {
        $persisted = (string) \NSL\Persistent\Persistent::get('redirect');
        if ($persisted !== '' && strpos($persisted, 'nsl_done=1') !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Clear the temporary popup flow cookie.
 */
function enishi_clear_nsl_popup_cookie(): void
{
    if (!headers_sent() && isset($_COOKIE['nsl_popup_flow'])) {
        setcookie('nsl_popup_flow', '', time() - 3600, '/', '', is_ssl(), false);
        unset($_COOKIE['nsl_popup_flow']);
    }
}

/**
 * Ensure NSL redirect filters resolve to /?nsl_done=1 during popup login
 * (overrides Fixed Redirect URL or child-theme default /maps/ redirect when popup is active).
 */
$enishi_force_nsl_popup_done_url = static function ($redirect_url) {
    if (enishi_is_nsl_popup_flow_active()) {
        return home_url('/?nsl_done=1');
    }
    return $redirect_url;
};

add_filter('google_login_redirect_url', $enishi_force_nsl_popup_done_url, 999);
add_filter('google_register_redirect_url', $enishi_force_nsl_popup_done_url, 999);
add_filter('nsl_googlelast_location_redirect', $enishi_force_nsl_popup_done_url, 999);
add_filter('nsl_googledefault_last_location_redirect', $enishi_force_nsl_popup_done_url, 999);
add_filter('nsl_login_redirect', static function ($url) {
    if (enishi_is_nsl_popup_flow_active()) {
        return home_url('/?nsl_done=1');
    }
    return $url;
}, 999);

/**
 * If an Administrator account is blocked during popup Google login, keep error redirect inside popup.
 */
add_filter('nsl_disabled_login_redirect_url', static function ($url) {
    if (enishi_is_nsl_popup_flow_active()) {
        return home_url('/?nsl_done=1&nsl_admin_blocked=1');
    }
    return $url;
}, 999);

/**
 * Intercept completion of NSL login (`nsl_login` runs immediately after `wp_set_auth_cookie`
 * and `wp_login`, right before NSL's `NextendSocialProvider::redirect()` which would otherwise
 * mutate `window.opener.location` and reload the parent window).
 */
add_action('nsl_login', static function ($user_id, $provider = null) {
    if (!enishi_is_nsl_popup_flow_active()) {
        return;
    }

    if (is_object($provider) && method_exists($provider, 'deleteLoginPersistentData')) {
        $provider->deleteLoginPersistentData();
    }
    if (class_exists('\NSL\Persistent\Persistent')) {
        \NSL\Persistent\Persistent::delete('redirect');
    }

    enishi_clear_nsl_popup_cookie();
    nocache_headers();
    wp_safe_redirect(home_url('/?nsl_done=1'));
    exit;
}, 999, 2);

/**
 * Handle `/?nsl_done=1` callback inside the popup window:
 * Notifies opener via postMessage and closes the popup without reloading the main page.
 */
add_action('template_redirect', static function () {
    if (!isset($_GET['nsl_done']) || (string) $_GET['nsl_done'] !== '1') {
        return;
    }

    enishi_clear_nsl_popup_cookie();
    nocache_headers();

    $admin_blocked = isset($_GET['nsl_admin_blocked']) && (string) $_GET['nsl_admin_blocked'] === '1';

    if (!$admin_blocked && !is_user_logged_in()) {
        return;
    }

    $message_type = $admin_blocked ? 'NSL_LOGIN_ADMIN_BLOCKED' : 'NSL_LOGIN_OK';

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
    }
    ?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Authentication Complete</title>
</head>
<body>
<script>
(function () {
    var msg = { type: <?php echo wp_json_encode($message_type); ?> };
    try {
        if (window.opener && !window.opener.closed) {
            window.opener.postMessage(msg, window.location.origin);
        }
    } catch (e) {}
    try {
        if (typeof BroadcastChannel === 'function') {
            var bc = new BroadcastChannel('nsl_popup_postmessage_fallback');
            bc.postMessage(msg);
            bc.close();
        }
    } catch (e) {}
    window.close();
})();
</script>
</body>
</html>
    <?php
    exit;
}, 1);

/**
 * AJAX endpoint: `wp_ajax_nsl_refresh_ui`
 * Returns user profile details, fresh nonces, and rendered header/account HTML fragments.
 */
add_action('wp_ajax_nsl_refresh_ui', static function () {
    nocache_headers();

    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Not authenticated.'], 401);
    }

    $user         = wp_get_current_user();
    $user_id      = (int) $user->ID;
    $display_name = $user->display_name !== '' ? $user->display_name : $user->user_login;
    $avatar_url   = get_avatar_url($user_id, ['size' => 96]);
    $rest_nonce   = wp_create_nonce('wp_rest');

    // Render full `#site-navigation` template part used by BuddyX / BuddyX-Child
    ob_start();
    get_template_part('template-parts/header/navigation');
    $navigation_html = (string) ob_get_clean();

    // Render standalone account/profile icon block (`template-parts/header/buddypress-profile`)
    ob_start();
    get_template_part('template-parts/header/buddypress-profile');
    $account_html = (string) ob_get_clean();

    // Render BuddyNext left rail (`nav.bn-app__rail`) when BuddyNext is active
    $rail_html = '';
    $bn_rail_template = WP_PLUGIN_DIR . '/buddynext/templates/shell/rail.php';
    if (class_exists('\BuddyNext\Core\PageRouter') && file_exists($bn_rail_template)) {
        ob_start();
        include $bn_rail_template;
        $rail_html = (string) ob_get_clean();
    }

    wp_send_json_success([
        'user_id'      => $user_id,
        'user_login'   => $user->user_login,
        'display_name' => sanitize_text_field($display_name),
        'avatar'       => esc_url_raw((string) $avatar_url),
        'rest_nonce'   => $rest_nonce,
        'nonces'       => [
            'wp_rest'                      => $rest_nonce,
            'pt_ai_search_nonce'           => wp_create_nonce('pt_ai_search_nonce'),
            'pt_live_nonce'                => wp_create_nonce('pt_live_nonce'),
            'pt_profile_chat_nonce'        => wp_create_nonce('pt_profile_chat_nonce'),
            'pt_realtime_notif_nonce'      => wp_create_nonce('pt_realtime_notif_nonce'),
            'pt_owner_verify_guide_nonce'  => wp_create_nonce('pt_owner_verify_guide_nonce'),
            'pt_profile_friend_nonce'      => wp_create_nonce('pt_profile_friend_nonce'),
            'pt_mv_config_nonce'           => wp_create_nonce('pt_mv_config_nonce'),
            'pt_group_invite_nonce'        => wp_create_nonce('pt_group_invite_nonce'),
            'pt_group_member_friend_nonce' => wp_create_nonce('pt_group_member_friend_nonce'),
        ],
        'fragments'    => [
            'navigation' => $navigation_html,
            'account'    => $account_html,
            'rail'       => $rail_html,
        ],
    ]);
});
