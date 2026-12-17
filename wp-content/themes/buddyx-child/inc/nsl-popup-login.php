<?php
/**
 * Nextend Social Login (Google) — Seamless Popup + Partial UI / AJAX Refresh.
 * Prevents full-page reload on Google login while updating header, auth areas,
 * dynamic page sections, and nonces in the background.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

/**
 * Detect whether the active NSL authentication request originated from our background popup flow.
 */
function enishi_is_nsl_popup_flow_active(): bool
{
    if (!empty($_COOKIE['nsl_popup_flow']) && (string) $_COOKIE['nsl_popup_flow'] === '1') {
        return true;
    }

    if (!empty($_REQUEST['display']) && (string) $_REQUEST['display'] === 'popup') {
        return true;
    }

    if (!empty($_REQUEST['redirect'])) {
        $req_redirect = rawurldecode(wp_unslash((string) $_REQUEST['redirect']));
        if (strpos($req_redirect, 'nsl_done=1') !== false) {
            return true;
        }
    }

    if (class_exists('\NSL\Persistent\Persistent')) {
        $persisted_display = (string) \NSL\Persistent\Persistent::get('google_display');
        if ($persisted_display === 'popup') {
            return true;
        }

        $persisted_redirect = (string) \NSL\Persistent\Persistent::get('redirect');
        if ($persisted_redirect !== '' && strpos($persisted_redirect, 'nsl_done=1') !== false) {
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
 * (overrides Fixed Redirect URL or child-theme default /maps/ redirect when popup is active,
 * preventing any full-page navigation in the opener window).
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
 * Notifies opener via postMessage + BroadcastChannel + localStorage event
 * and closes the popup immediately without touching `window.opener.location`.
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
<html lang="en">
<head>
<meta charset="utf-8">
<title>Authentication Complete</title>
</head>
<body>
<script>
(function () {
    var msg = {
        type: <?php echo wp_json_encode($message_type); ?>,
        ts: Date.now()
    };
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
    try {
        if (typeof BroadcastChannel === 'function' && msg.type === 'NSL_LOGIN_OK') {
            var nslBc = new BroadcastChannel('nsl_login_broadcast_channel');
            nslBc.postMessage({ action: 'redirect', href: window.location.href, partial: true });
            nslBc.close();
        }
    } catch (e) {}
    try {
        localStorage.setItem('enishi_nsl_popup_signal', JSON.stringify(msg));
        setTimeout(function () {
            try { localStorage.removeItem('enishi_nsl_popup_signal'); } catch (err) {}
        }, 500);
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
 * Build rendered first-login owner verification guide HTML when the newly logged-in user
 * hasn't dismissed it yet, so it can appear dynamically without a page reload.
 */
function enishi_get_owner_guide_fragment_for_user(int $user_id): string
{
    if ($user_id <= 0 || !function_exists('pt_render_first_login_owner_verify_guide')) {
        return '';
    }

    if (get_user_meta($user_id, 'pt_seen_owner_verify_guide', true) === '1') {
        return '';
    }

    ob_start();
    pt_render_first_login_owner_verify_guide();
    return (string) ob_get_clean();
}

/**
 * AJAX endpoint: `wp_ajax_nsl_refresh_ui` & `wp_ajax_nopriv_nsl_refresh_ui`
 * Returns authenticated user info, fresh nonces, flower balance, and rendered header/rail/modal HTML fragments
 * so the frontend can perform a fast partial DOM refresh without reloading the whole page.
 */
function enishi_ajax_nsl_refresh_ui(): void
{
    nocache_headers();

    if (!is_user_logged_in()) {
        wp_send_json_success([
            'logged_in' => false,
        ]);
    }

    $user           = wp_get_current_user();
    $user_id        = (int) $user->ID;
    $display_name   = $user->display_name !== '' ? $user->display_name : $user->user_login;
    $avatar_url     = get_avatar_url($user_id, ['size' => 96]);
    $rest_nonce     = wp_create_nonce('wp_rest');
    $user_room      = 'channel-' . sanitize_key($user->user_login ?: (string) $user_id);
    $flower_balance = function_exists('pt_get_user_flower_balance')
        ? (int) pt_get_user_flower_balance($user_id)
        : 0;
    $unread_notifs  = function_exists('pt_get_authoritative_unread_notif_count')
        ? (int) pt_get_authoritative_unread_notif_count($user_id)
        : 0;
    $messages_url   = function_exists('pt_get_user_messages_profile_url')
        ? (string) pt_get_user_messages_profile_url($user_id)
        : home_url('/messages/');

    // 1. Render full `#site-navigation` template part used by BuddyX / BuddyX-Child
    ob_start();
    get_template_part('template-parts/header/navigation');
    $navigation_html = (string) ob_get_clean();

    // 2. Render standalone account/profile icon block (`template-parts/header/buddypress-profile`)
    ob_start();
    get_template_part('template-parts/header/buddypress-profile');
    $account_html = (string) ob_get_clean();

    // 3. Render BuddyNext left rail (`nav.bn-app__rail`) & mobile nav when BuddyNext is active
    $rail_html       = '';
    $mobile_nav_html = '';
    $bn_rail_tpl     = WP_PLUGIN_DIR . '/buddynext/templates/shell/rail.php';
    if (class_exists('\BuddyNext\Core\PageRouter') && file_exists($bn_rail_tpl)) {
        ob_start();
        $hub = '';
        include $bn_rail_tpl;
        $rail_html = (string) ob_get_clean();
    }
    if (function_exists('buddynext_get_template') && function_exists('buddynext_community_mobile_nav_enabled') && buddynext_community_mobile_nav_enabled()) {
        ob_start();
        buddynext_get_template('partials/nav.php', ['bn_nav_active' => '']);
        $mobile_nav_html = (string) ob_get_clean();
    }

    // 4. First-login onboarding modal if unseen
    $owner_guide_html = enishi_get_owner_guide_fragment_for_user($user_id);

    wp_send_json_success([
        'logged_in'      => true,
        'user_id'        => $user_id,
        'user_login'     => $user->user_login,
        'display_name'   => sanitize_text_field($display_name),
        'avatar'         => esc_url_raw((string) $avatar_url),
        'user_room'      => $user_room,
        'flower_balance' => $flower_balance,
        'unread_notifs'  => $unread_notifs,
        'messages_url'   => esc_url_raw($messages_url),
        'is_admin'       => current_user_can('manage_options'),
        'rest_nonce'     => $rest_nonce,
        'ai_nonce'       => wp_create_nonce('pt_ai_search_nonce'),
        'nonces'         => [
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
        'fragments'      => [
            'navigation'  => $navigation_html,
            'account'     => $account_html,
            'rail'        => $rail_html,
            'mobile_nav'  => $mobile_nav_html,
            'owner_guide' => $owner_guide_html,
        ],
    ]);
}

add_action('wp_ajax_nsl_refresh_ui', 'enishi_ajax_nsl_refresh_ui');
add_action('wp_ajax_nopriv_nsl_refresh_ui', 'enishi_ajax_nsl_refresh_ui');
