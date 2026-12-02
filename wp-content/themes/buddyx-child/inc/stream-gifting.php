<?php
/**
 * Livestream Virtual Gifting & PMPro Flower Wallet Integration
 *
 * 1. Top-up Flow: Maps PMPro Membership Levels to flower points via pmpro_after_checkout
 *    and pmpro_updated_order (idempotent per order_id, supports repeat purchases).
 * 2. In-Stream Gifting Flow: REST API POST /wp-json/stream/v1/send-gift with atomic
 *    MySQL check-and-deduct on wp_usermeta (_user_flower_balance).
 * 3. Broadcast & Leaderboard: Stores logs in wp_stream_gift_logs and pushes real-time
 *    events for polling + LiveKit DataChannel broadcast.
 */

defined('ABSPATH') || exit;

define('PT_FLOWER_BALANCE_META_KEY', '_user_flower_balance');
define('PT_FLOWER_EARNED_META_KEY', '_user_flower_earned');
define('PT_STREAM_GIFT_LOGS_DB_VERSION', '1.0.0');

/**
 * Get the full table name for stream gift logs.
 */
function pt_stream_gift_logs_table_name()
{
    global $wpdb;
    return $wpdb->prefix . 'stream_gift_logs';
}

/**
 * Create or upgrade the wp_stream_gift_logs table using dbDelta.
 */
add_action('init', 'pt_maybe_create_stream_gift_logs_table', 5);
function pt_maybe_create_stream_gift_logs_table()
{
    if (get_option('pt_stream_gift_logs_db_version') === PT_STREAM_GIFT_LOGS_DB_VERSION) {
        return;
    }

    global $wpdb;
    $table_name      = pt_stream_gift_logs_table_name();
    $charset_collate = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql = "CREATE TABLE {$table_name} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        type varchar(20) NOT NULL DEFAULT 'gift',
        stream_id varchar(100) NOT NULL DEFAULT '',
        sender_id bigint(20) unsigned NOT NULL,
        recipient_id bigint(20) unsigned NOT NULL DEFAULT 0,
        gift_id varchar(50) NOT NULL DEFAULT '',
        gift_name varchar(100) NOT NULL DEFAULT '',
        quantity int(11) unsigned NOT NULL DEFAULT 1,
        points bigint(20) NOT NULL DEFAULT 0,
        balance_after bigint(20) NOT NULL DEFAULT 0,
        pmpro_order_id bigint(20) unsigned DEFAULT NULL,
        pmpro_level_id int(11) unsigned DEFAULT NULL,
        note varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY idx_stream_type_created (stream_id,type,created_at),
        KEY idx_sender_created (sender_id,created_at),
        KEY idx_recipient_created (recipient_id,created_at),
        UNIQUE KEY uniq_pmpro_order (pmpro_order_id)
    ) {$charset_collate};";

    dbDelta($sql);
    update_option('pt_stream_gift_logs_db_version', PT_STREAM_GIFT_LOGS_DB_VERSION, true);
}

/**
 * Virtual gift catalog for livestreaming.
 *
 * @return array<string, array<string, mixed>>
 */
function pt_get_stream_gift_catalog()
{
    $catalog = [
        'rose' => [
            'id'        => 'rose',
            'name'      => 'Hoa Hồng',
            'emoji'     => '🌹',
            'cost'      => 1,
            'animation' => 'float',
        ],
        'bouquet' => [
            'id'        => 'bouquet',
            'name'      => 'Bó Hoa',
            'emoji'     => '💐',
            'cost'      => 10,
            'animation' => 'burst',
        ],
        'crown' => [
            'id'        => 'crown',
            'name'      => 'Vương Miện',
            'emoji'     => '👑',
            'cost'      => 100,
            'animation' => 'grand',
        ],
    ];

    return apply_filters('pt_stream_gift_catalog', $catalog);
}

/**
 * Map PMPro Membership Level ID => Flower points credited on checkout.
 * Customize via option 'pt_pmpro_flower_packages' or filter 'pt_pmpro_flower_packages'.
 *
 * @return array<int, int>
 */
function pt_get_pmpro_flower_packages()
{
    $saved = get_option('pt_pmpro_flower_packages', []);
    if (is_array($saved) && !empty($saved)) {
        $packages = [];
        foreach ($saved as $lvl_id => $flowers) {
            if ((int) $lvl_id > 0 && (int) $flowers > 0) {
                $packages[(int) $lvl_id] = (int) $flowers;
            }
        }
        if (!empty($packages)) {
            return apply_filters('pt_pmpro_flower_packages', $packages);
        }
    }

    // Default mapping: Level ID => Flower Points
    $defaults = [
        1 => 100,
        2 => 500,
        3 => 1200,
    ];

    return apply_filters('pt_pmpro_flower_packages', $defaults);
}

/**
 * Build top-up packages list with PMPro checkout URLs for the frontend modal.
 *
 * @return array<int, array<string, mixed>>
 */
function pt_get_pmpro_topup_packages_for_ui()
{
    $packages     = pt_get_pmpro_flower_packages();
    $checkout_url = function_exists('pmpro_url') ? pmpro_url('checkout') : home_url('/membership-checkout/');
    $levels_by_id = [];

    if (function_exists('pmpro_getAllLevels')) {
        $all_levels = pmpro_getAllLevels(true, true);
        if (is_array($all_levels)) {
            foreach ($all_levels as $lvl) {
                $levels_by_id[(int) $lvl->id] = $lvl;
            }
        }
    }

    $result = [];
    foreach ($packages as $level_id => $flowers) {
        $level_obj = $levels_by_id[$level_id] ?? null;
        $price_str = '';
        if ($level_obj && isset($level_obj->initial_payment) && function_exists('pmpro_formatPrice')) {
            $price_str = wp_strip_all_tags(pmpro_formatPrice((float) $level_obj->initial_payment));
        }
        $result[] = [
            'level_id'     => (int) $level_id,
            'name'         => $level_obj ? (string) $level_obj->name : sprintf('Gói %d Hoa', (int) $flowers),
            'flowers'      => (int) $flowers,
            'price'        => $price_str,
            'checkout_url' => add_query_arg('level', (int) $level_id, $checkout_url),
        ];
    }

    return $result;
}

/**
 * Get current flower balance for a user.
 */
function pt_get_user_flower_balance($user_id)
{
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return 0;
    }
    return max(0, (int) get_user_meta($user_id, PT_FLOWER_BALANCE_META_KEY, true));
}

/**
 * Get total flowers earned by a host user.
 */
function pt_get_user_flower_earned($user_id)
{
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return 0;
    }
    return max(0, (int) get_user_meta($user_id, PT_FLOWER_EARNED_META_KEY, true));
}

/**
 * Ensure a numeric usermeta row exists before performing atomic SQL updates.
 */
function pt_ensure_numeric_usermeta_row($user_id, $meta_key)
{
    global $wpdb;

    $exists = $wpdb->get_var(
        $wpdb->prepare(
            "SELECT umeta_id FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1",
            $user_id,
            $meta_key
        )
    );

    if (!$exists) {
        add_user_meta($user_id, $meta_key, 0, true);
    }
}

/**
 * Atomically add points to a usermeta integer counter.
 *
 * @return int Updated balance.
 */
function pt_atomic_add_user_meta_int($user_id, $meta_key, $amount)
{
    global $wpdb;

    $user_id = (int) $user_id;
    $amount  = (int) $amount;
    if ($user_id <= 0 || $amount <= 0) {
        return 0;
    }

    pt_ensure_numeric_usermeta_row($user_id, $meta_key);

    $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$wpdb->usermeta}
             SET meta_value = CAST(meta_value AS SIGNED) + %d
             WHERE user_id = %d AND meta_key = %s",
            $amount,
            $user_id,
            $meta_key
        )
    );

    wp_cache_delete($user_id, 'user_meta');

    return max(0, (int) get_user_meta($user_id, $meta_key, true));
}

/**
 * Atomically check and deduct flower balance from wp_usermeta.
 * Prevents negative balances under concurrent spam clicks.
 *
 * @return array{ok:bool, balance:int}
 */
function pt_atomic_deduct_user_flowers($user_id, $cost)
{
    global $wpdb;

    $user_id = (int) $user_id;
    $cost    = (int) $cost;
    if ($user_id <= 0 || $cost <= 0) {
        return ['ok' => false, 'balance' => 0];
    }

    pt_ensure_numeric_usermeta_row($user_id, PT_FLOWER_BALANCE_META_KEY);

    $affected = $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$wpdb->usermeta}
             SET meta_value = CAST(meta_value AS SIGNED) - %d
             WHERE user_id = %d
               AND meta_key = %s
               AND CAST(meta_value AS SIGNED) >= %d",
            $cost,
            $user_id,
            PT_FLOWER_BALANCE_META_KEY,
            $cost
        )
    );

    wp_cache_delete($user_id, 'user_meta');
    $new_balance = pt_get_user_flower_balance($user_id);

    return [
        'ok'      => ($affected !== false && $affected > 0),
        'balance' => $new_balance,
    ];
}

/**
 * --------------------------------------------------------------------------
 * 1. PMPro Top-up Flow: Hook pmpro_after_checkout & pmpro_updated_order
 * --------------------------------------------------------------------------
 */
add_action('pmpro_after_checkout', 'pt_pmpro_credit_flowers_after_checkout', 10, 2);
function pt_pmpro_credit_flowers_after_checkout($user_id, $morder)
{
    pt_pmpro_credit_flowers_for_order((int) $user_id, $morder);
}

add_action('pmpro_updated_order', 'pt_pmpro_credit_flowers_on_order_update', 10, 1);
function pt_pmpro_credit_flowers_on_order_update($morder)
{
    if (!is_object($morder) || empty($morder->user_id)) {
        return;
    }
    if (($morder->status ?? '') !== 'success') {
        return;
    }
    pt_pmpro_credit_flowers_for_order((int) $morder->user_id, $morder);
}

/**
 * Credit flowers for a successful PMPro order (idempotent by order_id).
 */
function pt_pmpro_credit_flowers_for_order($user_id, $morder)
{
    global $wpdb;

    if ($user_id <= 0 || !is_object($morder)) {
        return false;
    }

    $status = strtolower((string) ($morder->status ?? ''));
    $invalid_statuses = ['refunded', 'review', 'token', 'error', 'pending', 'cancelled'];
    if ($status !== '' && in_array($status, $invalid_statuses, true)) {
        return false;
    }

    $level_id = (int) ($morder->membership_id ?? 0);
    if ($level_id <= 0 && isset($morder->membership_level->id)) {
        $level_id = (int) $morder->membership_level->id;
    }
    if ($level_id <= 0) {
        return false;
    }

    $packages = pt_get_pmpro_flower_packages();
    if (empty($packages[$level_id])) {
        return false;
    }

    $flowers  = (int) $packages[$level_id];
    $order_id = (int) ($morder->id ?? 0);
    $table    = pt_stream_gift_logs_table_name();

    pt_maybe_create_stream_gift_logs_table();

    // Idempotency guard: never credit the same PMPro order twice
    if ($order_id > 0) {
        $already_logged = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE pmpro_order_id = %d LIMIT 1",
                $order_id
            )
        );
        if ($already_logged > 0) {
            return false;
        }
    }

    $new_balance = pt_atomic_add_user_meta_int($user_id, PT_FLOWER_BALANCE_META_KEY, $flowers);

    $inserted = $wpdb->insert(
        $table,
        [
            'type'           => 'topup',
            'stream_id'      => '',
            'sender_id'      => $user_id,
            'recipient_id'   => 0,
            'gift_id'        => 'pmpro_level_' . $level_id,
            'gift_name'      => sprintf('Nạp gói #%d (%d Hoa)', $level_id, $flowers),
            'quantity'       => 1,
            'points'         => $flowers,
            'balance_after'  => $new_balance,
            'pmpro_order_id' => $order_id > 0 ? $order_id : null,
            'pmpro_level_id' => $level_id,
            'note'           => !empty($morder->code) ? ('PMPro Order #' . sanitize_text_field((string) $morder->code)) : 'PMPro Checkout',
            'created_at'     => current_time('mysql'),
        ],
        ['%s', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%d', $order_id > 0 ? '%d' : null, '%d', '%s', '%s']
    );

    if ($inserted === false) {
        // If unique constraint on pmpro_order_id triggered concurrently, rollback balance
        if ($order_id > 0) {
            pt_atomic_deduct_user_flowers($user_id, $flowers);
        }
        return false;
    }

    do_action('pt_pmpro_flowers_credited', $user_id, $flowers, $level_id, $order_id, $new_balance);

    return true;
}

/**
 * --------------------------------------------------------------------------
 * 2. REST API: POST /wp-json/stream/v1/send-gift & GET /leaderboard
 * --------------------------------------------------------------------------
 */
add_action('rest_api_init', 'pt_register_stream_gifting_rest_routes');
function pt_register_stream_gifting_rest_routes()
{
    register_rest_route('stream/v1', '/send-gift', [
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'pt_rest_stream_send_gift',
        'permission_callback' => 'pt_rest_stream_send_gift_permission',
        'args'                => [
            'stream_id' => [
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'gift_id' => [
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_key',
            ],
            'quantity' => [
                'required'          => false,
                'type'              => 'integer',
                'default'           => 1,
                'sanitize_callback' => 'absint',
            ],
        ],
    ]);

    register_rest_route('stream/v1', '/leaderboard', [
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'pt_rest_stream_leaderboard',
        'permission_callback' => '__return_true',
        'args'                => [
            'stream_id' => [
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
        ],
    ]);
}

/**
 * Permission & nonce verification for POST /wp-json/stream/v1/send-gift.
 */
function pt_rest_stream_send_gift_permission(WP_REST_Request $request)
{
    if (!is_user_logged_in()) {
        return new WP_Error(
            'UNAUTHORIZED',
            __('Vui lòng đăng nhập để tặng quà.', 'buddyx-child'),
            ['status' => 401]
        );
    }

    // Standard WP REST header nonce OR explicit body 'nonce' param
    $header_nonce = $request->get_header('X-WP-Nonce');
    $body_nonce   = sanitize_text_field((string) $request->get_param('nonce'));

    $valid_header = ($header_nonce && wp_verify_nonce($header_nonce, 'wp_rest'));
    $valid_body   = ($body_nonce && (wp_verify_nonce($body_nonce, 'wp_rest') || wp_verify_nonce($body_nonce, 'pt_live_nonce')));

    if (!$valid_header && !$valid_body) {
        return new WP_Error(
            'INVALID_NONCE',
            __('Phiên bảo mật không hợp lệ. Vui lòng tải lại trang.', 'buddyx-child'),
            ['status' => 403]
        );
    }

    return true;
}

/**
 * Handle POST /wp-json/stream/v1/send-gift.
 */
function pt_rest_stream_send_gift(WP_REST_Request $request)
{
    global $wpdb;

    pt_maybe_create_stream_gift_logs_table();

    $sender_id = get_current_user_id();
    $stream_id = sanitize_text_field((string) $request->get_param('stream_id'));
    $gift_id   = sanitize_key((string) $request->get_param('gift_id'));
    $quantity  = max(1, min(99, (int) $request->get_param('quantity')));

    if ($stream_id === '') {
        return new WP_Error('INVALID_STREAM', __('Thiếu mã phòng livestream.', 'buddyx-child'), ['status' => 400]);
    }

    $catalog = pt_get_stream_gift_catalog();
    if (!isset($catalog[$gift_id])) {
        return new WP_Error('INVALID_GIFT', __('Loại quà tặng không hợp lệ.', 'buddyx-child'), ['status' => 400]);
    }

    $gift       = $catalog[$gift_id];
    $total_cost = (int) $gift['cost'] * $quantity;

    // Resolve host_id from active livestreams registry
    $host_id = 0;
    $active_streams = get_option('pt_active_livestreams', []);
    if (is_array($active_streams) && isset($active_streams[$stream_id]['host_id'])) {
        $host_id = (int) $active_streams[$stream_id]['host_id'];
    }

    // Atomic check & deduct on _user_flower_balance
    $deduct = pt_atomic_deduct_user_flowers($sender_id, $total_cost);
    if (!$deduct['ok']) {
        $levels_url = function_exists('pmpro_url') ? pmpro_url('levels') : home_url('/membership-levels/');
        return new WP_Error(
            'INSUFFICIENT_BALANCE',
            __('Số dư hoa không đủ. Vui lòng nạp thêm để tiếp tục tặng quà!', 'buddyx-child'),
            [
                'status'     => 400,
                'code'       => 'INSUFFICIENT_BALANCE',
                'balance'    => $deduct['balance'],
                'required'   => $total_cost,
                'levels_url' => $levels_url,
                'packages'   => pt_get_pmpro_topup_packages_for_ui(),
            ]
        );
    }

    $new_balance = (int) $deduct['balance'];
    $host_earned = 0;
    if ($host_id > 0 && $host_id !== $sender_id) {
        $host_earned = pt_atomic_add_user_meta_int($host_id, PT_FLOWER_EARNED_META_KEY, $total_cost);
    } elseif ($host_id > 0) {
        $host_earned = pt_get_user_flower_earned($host_id);
    }

    // Log transaction to wp_stream_gift_logs
    $table = pt_stream_gift_logs_table_name();
    $wpdb->insert(
        $table,
        [
            'type'           => 'gift',
            'stream_id'      => $stream_id,
            'sender_id'      => $sender_id,
            'recipient_id'   => $host_id,
            'gift_id'        => $gift_id,
            'gift_name'      => (string) $gift['name'],
            'quantity'       => $quantity,
            'points'         => $total_cost,
            'balance_after'  => $new_balance,
            'pmpro_order_id' => null,
            'pmpro_level_id' => null,
            'note'           => '',
            'created_at'     => current_time('mysql'),
        ],
        ['%s', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%d', null, null, '%s', '%s']
    );

    $log_id      = (int) $wpdb->insert_id;
    $sender_user = wp_get_current_user();
    $sender_name = $sender_user->display_name ?: $sender_user->user_login;

    $gift_event = [
        'id'          => 'gift_' . ($log_id ?: wp_generate_password(8, false)),
        'type'        => 'gift',
        'stream_id'   => $stream_id,
        'sender_id'   => $sender_id,
        'sender_name' => $sender_name,
        'avatar'      => get_avatar_url($sender_id, ['size' => 64]),
        'gift_id'     => $gift_id,
        'gift_name'   => (string) $gift['name'],
        'emoji'       => (string) $gift['emoji'],
        'animation'   => (string) ($gift['animation'] ?? 'float'),
        'quantity'    => $quantity,
        'points'      => $total_cost,
        'time'        => wp_date('H:i'),
        'created_ts'  => time(),
    ];

    // Broadcast Layer (Polling Queue + Chat Feed)
    pt_push_stream_gift_event($stream_id, $gift_event);

    $top_donors = pt_get_stream_top_donors($stream_id, 5);

    /**
     * Action hook for external real-time broadcasters (WebSocket / Pusher / LiveKit server).
     */
    do_action('pt_stream_gift_sent', $stream_id, $gift_event, $top_donors);

    return rest_ensure_response([
        'success'     => true,
        'balance'     => $new_balance,
        'host_earned' => $host_earned,
        'gift_event'  => $gift_event,
        'top_donors'  => $top_donors,
    ]);
}

/**
 * Store recent gift events in a transient for polling clients.
 */
function pt_push_stream_gift_event($stream_id, array $event)
{
    $key    = 'pt_live_gift_events_' . md5($stream_id);
    $events = get_transient($key);
    if (!is_array($events)) {
        $events = [];
    }

    $events[] = $event;
    if (count($events) > 30) {
        $events = array_slice($events, -30);
    }

    set_transient($key, $events, 12 * HOUR_IN_SECONDS);
}

/**
 * Retrieve recent gift events for a stream room.
 *
 * @return array<int, array<string, mixed>>
 */
function pt_get_stream_recent_gift_events($stream_id)
{
    $key    = 'pt_live_gift_events_' . md5((string) $stream_id);
    $events = get_transient($key);
    return is_array($events) ? $events : [];
}

/**
 * Query Top Donors leaderboard for a specific stream room.
 *
 * @return array<int, array<string, mixed>>
 */
function pt_get_stream_top_donors($stream_id, $limit = 5)
{
    global $wpdb;

    $stream_id = sanitize_text_field((string) $stream_id);
    $limit     = max(1, min(20, (int) $limit));
    if ($stream_id === '') {
        return [];
    }

    $table = pt_stream_gift_logs_table_name();
    $rows  = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT sender_id, SUM(points) AS total_points
             FROM {$table}
             WHERE stream_id = %s
               AND type = 'gift'
             GROUP BY sender_id
             ORDER BY total_points DESC, MAX(id) ASC
             LIMIT %d",
            $stream_id,
            $limit
        ),
        ARRAY_A
    );

    if (!is_array($rows) || empty($rows)) {
        return [];
    }

    $donors = [];
    $rank   = 1;
    foreach ($rows as $row) {
        $uid  = (int) ($row['sender_id'] ?? 0);
        $user = $uid > 0 ? get_userdata($uid) : null;
        $donors[] = [
            'rank'         => $rank++,
            'user_id'      => $uid,
            'name'         => $user ? ($user->display_name ?: $user->user_login) : ('User #' . $uid),
            'avatar'       => $uid > 0 ? get_avatar_url($uid, ['size' => 64]) : 'https://www.gravatar.com/avatar/?d=mp&s=64',
            'total_points' => (int) ($row['total_points'] ?? 0),
        ];
    }

    return $donors;
}

/**
 * Handle GET /wp-json/stream/v1/leaderboard.
 */
function pt_rest_stream_leaderboard(WP_REST_Request $request)
{
    pt_maybe_create_stream_gift_logs_table();

    $stream_id = sanitize_text_field((string) $request->get_param('stream_id'));
    $user_id   = get_current_user_id();

    return rest_ensure_response([
        'stream_id'    => $stream_id,
        'balance'      => $user_id > 0 ? pt_get_user_flower_balance($user_id) : 0,
        'top_donors'   => pt_get_stream_top_donors($stream_id, 5),
        'recent_gifts' => pt_get_stream_recent_gift_events($stream_id),
    ]);
}
