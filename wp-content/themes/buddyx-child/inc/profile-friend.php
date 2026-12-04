<?php
/**
 * BuddyNext Profile - "Friend" Tab (after Metaverse Config)
 *
 * Displays incoming friend requests (with Accept/Decline) and confirmed friends
 * directly from BuddyPress Friends table + AJAX live refresh.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

/**
 * Helper: Query incoming friend requests & confirmed friends for a user directly from DB.
 *
 * @param int  $profile_user_id Profile owner user ID.
 * @param bool $include_requests Whether to fetch incoming pending requests.
 * @return array{requests:array, friends:array}
 */
function pt_get_profile_friends_payload($profile_user_id, $include_requests = true)
{
    global $wpdb;

    $profile_user_id = (int) $profile_user_id;
    $requests        = [];
    $friends         = [];

    if ($profile_user_id <= 0) {
        return ['requests' => $requests, 'friends' => $friends];
    }

    wp_cache_delete($profile_user_id, 'bp_friends_requests');
    wp_cache_delete($profile_user_id, 'bp_friends_friend_ids');

    $bp_prefix     = function_exists('bp_core_get_table_prefix') ? bp_core_get_table_prefix() : $wpdb->prefix;
    $friends_table = (function_exists('buddypress') && !empty(buddypress()->friends->table_name))
        ? buddypress()->friends->table_name
        : ($bp_prefix . 'bp_friends');

    $has_table = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $friends_table)) === $friends_table);

    if ($has_table) {
        if ($include_requests) {
            $req_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, initiator_user_id, date_created
                     FROM {$friends_table}
                     WHERE friend_user_id = %d
                       AND is_confirmed = 0
                     ORDER BY id DESC",
                    $profile_user_id
                ),
                ARRAY_A
            );

            if (is_array($req_rows)) {
                foreach ($req_rows as $row) {
                    $uid = (int) ($row['initiator_user_id'] ?? 0);
                    $u   = $uid > 0 ? get_userdata($uid) : false;
                    if (!$u) {
                        continue;
                    }
                    $requests[] = [
                        'user_id'       => $uid,
                        'friendship_id' => (int) ($row['id'] ?? 0),
                        'display_name'  => $u->display_name ?: $u->user_login,
                        'user_login'    => $u->user_login,
                        'avatar_url'    => get_avatar_url($uid, ['size' => 96]),
                        'profile_url'   => function_exists('bp_members_get_user_url')
                            ? bp_members_get_user_url($uid)
                            : home_url('/members/' . $u->user_nicename . '/'),
                    ];
                }
            }
        }

        $friend_rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT initiator_user_id, friend_user_id
                 FROM {$friends_table}
                 WHERE (initiator_user_id = %d OR friend_user_id = %d)
                   AND is_confirmed = 1
                 ORDER BY id DESC",
                $profile_user_id,
                $profile_user_id
            ),
            ARRAY_A
        );

        $seen_ids = [];
        if (is_array($friend_rows)) {
            foreach ($friend_rows as $row) {
                $init_id = (int) ($row['initiator_user_id'] ?? 0);
                $fr_id   = (int) ($row['friend_user_id'] ?? 0);
                $other   = ($init_id === $profile_user_id) ? $fr_id : $init_id;
                if ($other <= 0 || $other === $profile_user_id || isset($seen_ids[$other])) {
                    continue;
                }
                $seen_ids[$other] = true;
                $u                = get_userdata($other);
                if (!$u) {
                    continue;
                }
                $friends[] = [
                    'user_id'      => $other,
                    'display_name' => $u->display_name ?: $u->user_login,
                    'user_login'   => $u->user_login,
                    'avatar_url'   => get_avatar_url($other, ['size' => 96]),
                    'profile_url'  => function_exists('bp_members_get_user_url')
                        ? bp_members_get_user_url($other)
                        : home_url('/members/' . $u->user_nicename . '/'),
                ];
            }
        }
    }

    return [
        'requests' => $requests,
        'friends'  => $friends,
    ];
}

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

    $viewer_id     = (int) ($ctx->viewer_id ?? get_current_user_id());
    $is_owner      = ($viewer_id > 0 && $subject_id === $viewer_id);
    $pending_count = 0;

    if ($is_owner) {
        $payload       = pt_get_profile_friends_payload($subject_id, true);
        $pending_count = count($payload['requests']);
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
 * 2. Support direct URL /members/{username}/friend/ -> /members/{username}/?tab=friend
 *    and ensure ?tab=friend activates the Friend panel on initial SSR load.
 */
add_action('template_redirect', static function () {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }
    $req_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '';
    if ($req_uri !== '' && preg_match('#^(/members/[^/]+)/friend/?$#i', (string) wp_parse_url($req_uri, PHP_URL_PATH), $m)) {
        wp_safe_redirect(home_url($m[1] . '/?tab=friend'), 302);
        exit;
    }
}, 5);

add_filter('buddynext_part_profile_tab_panel_args', static function ($args) {
    if (!empty($_GET['tab']) && sanitize_key(wp_unslash($_GET['tab'])) === 'friend') {
        $args['active_tab'] = 'friend';
    }
    return $args;
}, 20);

/**
 * 3. Render "Friend" tab panel.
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

    $is_owner          = ($viewer_id > 0 && $profile_user_id === $viewer_id);
    $panel_id          = function_exists('buddynext_nav_panel_id')
        ? buddynext_nav_panel_id('friend')
        : 'bn-panel-friend';
    $payload           = pt_get_profile_friends_payload($profile_user_id, $is_owner);
    $incoming_requests = $payload['requests'];
    $friends_list      = $payload['friends'];

    $template_path = get_stylesheet_directory() . '/templates/profile-friend-tab.php';
    if (file_exists($template_path)) {
        include $template_path;
    }
}

/**
 * 4. AJAX: Fetch fresh Friend Requests & Friends list for the Friend tab.
 */
add_action('wp_ajax_pt_get_profile_friends_data', 'pt_get_profile_friends_data_ajax');
add_action('wp_ajax_nopriv_pt_get_profile_friends_data', 'pt_get_profile_friends_data_ajax');
function pt_get_profile_friends_data_ajax()
{
    $profile_user_id = (int) ($_GET['profile_user_id'] ?? $_POST['profile_user_id'] ?? 0);
    if ($profile_user_id <= 0) {
        wp_send_json_error(['message' => 'Invalid profile user'], 400);
    }

    $viewer_id = get_current_user_id();
    $is_owner  = ($viewer_id > 0 && $profile_user_id === $viewer_id);
    $payload   = pt_get_profile_friends_payload($profile_user_id, $is_owner);

    wp_send_json_success([
        'is_owner' => $is_owner,
        'requests' => $payload['requests'],
        'friends'  => $payload['friends'],
    ]);
}

/**
 * 5. AJAX: Accept, Reject, or Remove Friend from Profile Friend Tab.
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
        wp_cache_delete($current_user_id, 'bp_friends_requests');
        wp_cache_delete($current_user_id, 'bp_friends_friend_ids');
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
        wp_cache_delete($current_user_id, 'bp_friends_requests');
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
        wp_cache_delete($current_user_id, 'bp_friends_friend_ids');
        wp_send_json_success(['op' => 'remove', 'target_user_id' => $target_user_id]);
    }

    wp_send_json_error(['message' => 'Unsupported action'], 400);
}
