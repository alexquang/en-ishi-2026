<?php
/**
 * BuddyNext Profile - "Friend" Tab (after Metaverse Config)
 *
 * Displays incoming friend requests (with Accept/Decline), sent requests,
 * and confirmed friends list using BuddyPress Friends API.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

/**
 * 1. Add "Friend" tab after "Metaverse Config" on BuddyNext Profile.
 */
add_filter('buddynext_nav_items', 'pt_buddynext_add_friend_tab', 28, 2);
function pt_buddynext_add_friend_tab($items, $ctx)
{
    if (!is_array($items) || !is_object($ctx) || ($ctx->surface ?? '') !== 'profile') {
        return $items;
    }

    $subject_id = (int) ($ctx->subject_id ?? 0);
    if ($subject_id <= 0) {
        return $items;
    }

    $viewer_id = (int) ($ctx->viewer_id ?? get_current_user_id());
    $is_owner  = ($viewer_id > 0 && $subject_id === $viewer_id);

    $pending_count = 0;
    if ($is_owner && function_exists('friends_get_friendship_request_user_ids')) {
        $req_ids       = friends_get_friendship_request_user_ids($subject_id);
        $pending_count = is_array($req_ids) ? count($req_ids) : 0;
    }

    $tab_item = [
        'id'       => 'friend',
        'surface'  => 'profile',
        'layer'    => 'primary',
        'label'    => __('Friend', 'buddyx-child'),
        'tab'      => 'friend',
        'priority' => 105, // Metaverse Config is 100
    ];

    if ($pending_count > 0) {
        $tab_item['badge'] = $pending_count;
    }

    $items[] = $tab_item;

    return $items;
}

/**
 * 2. Render "Friend" tab panel.
 */
add_action('buddynext_part_profile_tab_panel_after', 'pt_buddynext_render_friend_panel');
function pt_buddynext_render_friend_panel($args)
{
    $profile_user_id = (int) ($args['profile_user_id'] ?? 0);
    $viewer_id       = (int) ($args['viewer_id'] ?? get_current_user_id());
    $active_tab      = (string) ($args['active_tab'] ?? 'posts');

    if ($profile_user_id <= 0) {
        return;
    }

    $is_owner = ($viewer_id > 0 && $profile_user_id === $viewer_id);
    $panel_id = function_exists('buddynext_nav_panel_id')
        ? buddynext_nav_panel_id('friend')
        : 'bn-panel-friend';

    $incoming_requests = [];
    if ($is_owner && function_exists('friends_get_friendship_request_user_ids')) {
        $req_user_ids = (array) friends_get_friendship_request_user_ids($profile_user_id);
        foreach ($req_user_ids as $uid) {
            $uid = (int) $uid;
            $u   = get_userdata($uid);
            if (!$u) {
                continue;
            }
            $fid = function_exists('friends_get_friendship_id')
                ? (int) friends_get_friendship_id($uid, $profile_user_id)
                : 0;
            $incoming_requests[] = [
                'user_id'       => $uid,
                'friendship_id' => $fid,
                'display_name'  => $u->display_name ?: $u->user_login,
                'user_login'    => $u->user_login,
                'avatar_url'    => get_avatar_url($uid, ['size' => 96]),
                'profile_url'   => function_exists('bp_members_get_user_url')
                    ? bp_members_get_user_url($uid)
                    : home_url('/members/' . $u->user_nicename . '/'),
            ];
        }
    }

    $friends_list = [];
    if (function_exists('friends_get_friend_user_ids')) {
        $friend_ids = (array) friends_get_friend_user_ids($profile_user_id);
        foreach ($friend_ids as $fid_user) {
            $fid_user = (int) $fid_user;
            $u        = get_userdata($fid_user);
            if (!$u) {
                continue;
            }
            $friends_list[] = [
                'user_id'      => $fid_user,
                'display_name' => $u->display_name ?: $u->user_login,
                'user_login'   => $u->user_login,
                'avatar_url'   => get_avatar_url($fid_user, ['size' => 96]),
                'profile_url'  => function_exists('bp_members_get_user_url')
                    ? bp_members_get_user_url($fid_user)
                    : home_url('/members/' . $u->user_nicename . '/'),
            ];
        }
    }

    $template_path = get_stylesheet_directory() . '/templates/profile-friend-tab.php';
    if (file_exists($template_path)) {
        include $template_path;
    }
}

/**
 * 3. AJAX: Accept, Reject, or Remove Friend from Profile Friend Tab.
 */
add_action('wp_ajax_pt_profile_friend_action', 'pt_profile_friend_action_ajax');
function pt_profile_friend_action_ajax()
{
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Login required'], 401);
    }

    check_ajax_referer('pt_profile_friend_nonce', 'nonce');

    $current_user_id = get_current_user_id();
    $op              = sanitize_key(wp_unslash($_POST['op'] ?? ''));
    $target_user_id  = (int) ($_POST['target_user_id'] ?? 0);
    $friendship_id   = (int) ($_POST['friendship_id'] ?? 0);

    if ($target_user_id <= 0 || $target_user_id === $current_user_id) {
        wp_send_json_error(['message' => 'Invalid user'], 400);
    }

    if ($friendship_id <= 0 && function_exists('friends_get_friendship_id')) {
        $friendship_id = (int) friends_get_friendship_id($target_user_id, $current_user_id);
    }

    if ($op === 'accept') {
        if ($friendship_id <= 0 || !function_exists('friends_accept_friendship')) {
            wp_send_json_error(['message' => 'Friendship request not found'], 404);
        }
        $ok = friends_accept_friendship($friendship_id);
        if (!$ok) {
            wp_send_json_error(['message' => 'Could not accept friend request'], 500);
        }
        wp_send_json_success(['op' => 'accept', 'target_user_id' => $target_user_id]);
    }

    if ($op === 'reject') {
        if ($friendship_id <= 0 || !function_exists('friends_reject_friendship')) {
            wp_send_json_error(['message' => 'Friendship request not found'], 404);
        }
        $ok = friends_reject_friendship($friendship_id);
        if (!$ok) {
            wp_send_json_error(['message' => 'Could not decline friend request'], 500);
        }
        wp_send_json_success(['op' => 'reject', 'target_user_id' => $target_user_id]);
    }

    if ($op === 'remove') {
        if (!function_exists('friends_remove_friendship')) {
            wp_send_json_error(['message' => 'Friends component unavailable'], 500);
        }
        $ok = friends_remove_friendship($current_user_id, $target_user_id);
        if (!$ok) {
            wp_send_json_error(['message' => 'Could not remove friend'], 500);
        }
        wp_send_json_success(['op' => 'remove', 'target_user_id' => $target_user_id]);
    }

    wp_send_json_error(['message' => 'Unsupported action'], 400);
}
