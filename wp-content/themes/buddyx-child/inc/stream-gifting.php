<?php
/**
 * Livestream Virtual Gifting, Dual Wallets & Host Revenue System
 *
 * 1. Dual Wallets (wp_stream_wallets):
 *    - coins_balance    : Spendable flower/coin balance topped up via PMPro.
 *    - earnings_balance : Host earnings/diamonds accumulated from viewer gifts.
 * 2. Top-up Flow: Maps PMPro Membership Levels to coins via pmpro_after_checkout
 *    and pmpro_updated_order (idempotent per order_id, supports repeat purchases).
 * 3. In-Stream Gifting Flow: REST API POST /wp-json/stream/v1/send-gift using
 *    MySQL START TRANSACTION / COMMIT / ROLLBACK for atomic viewer deduction,
 *    host earnings credit (with configurable revenue share), and audit logging.
 * 4. Host Dashboard: Shortcode [streamer_gift_dashboard] with earnings stats,
 *    detailed gift history, and Payout Request form.
 */

defined('ABSPATH') || exit;

define('PT_FLOWER_BALANCE_META_KEY', '_user_flower_balance');
define('PT_FLOWER_EARNED_META_KEY', '_user_flower_earned');
define('PT_STREAM_GIFT_LOGS_DB_VERSION', '1.1.0');

/**
 * Table names.
 */
function pt_stream_gift_logs_table_name()
{
    global $wpdb;
    return $wpdb->prefix . 'stream_gift_logs';
}

function pt_stream_wallets_table_name()
{
    global $wpdb;
    return $wpdb->prefix . 'stream_wallets';
}

function pt_stream_payout_requests_table_name()
{
    global $wpdb;
    return $wpdb->prefix . 'stream_payout_requests';
}

/**
 * Create or upgrade wp_stream_wallets, wp_stream_gift_logs, and wp_stream_payout_requests.
 */
add_action('init', 'pt_maybe_create_stream_gift_logs_table', 5);
function pt_maybe_create_stream_gift_logs_table()
{
    if (get_option('pt_stream_gift_logs_db_version') === PT_STREAM_GIFT_LOGS_DB_VERSION) {
        return;
    }

    global $wpdb;
    $wallets_table = pt_stream_wallets_table_name();
    $logs_table    = pt_stream_gift_logs_table_name();
    $payout_table  = pt_stream_payout_requests_table_name();
    $charset       = $wpdb->get_charset_collate();

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    $sql_wallets = "CREATE TABLE {$wallets_table} (
        user_id bigint(20) unsigned NOT NULL,
        coins_balance bigint(20) NOT NULL DEFAULT 0,
        earnings_balance bigint(20) NOT NULL DEFAULT 0,
        updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (user_id)
    ) {$charset};";

    $sql_logs = "CREATE TABLE {$logs_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        type varchar(20) NOT NULL DEFAULT 'gift',
        stream_id varchar(100) NOT NULL DEFAULT '',
        sender_id bigint(20) unsigned NOT NULL,
        receiver_id bigint(20) unsigned NOT NULL DEFAULT 0,
        gift_id varchar(50) NOT NULL DEFAULT '',
        gift_name varchar(100) NOT NULL DEFAULT '',
        quantity int(11) unsigned NOT NULL DEFAULT 1,
        coins_spent bigint(20) NOT NULL DEFAULT 0,
        host_earned bigint(20) NOT NULL DEFAULT 0,
        points bigint(20) NOT NULL DEFAULT 0,
        balance_after bigint(20) NOT NULL DEFAULT 0,
        pmpro_order_id bigint(20) unsigned DEFAULT NULL,
        pmpro_level_id int(11) unsigned DEFAULT NULL,
        note varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY idx_stream_type_created (stream_id,type,created_at),
        KEY idx_sender_created (sender_id,created_at),
        KEY idx_receiver_created (receiver_id,created_at),
        UNIQUE KEY uniq_pmpro_order (pmpro_order_id)
    ) {$charset};";

    $sql_payouts = "CREATE TABLE {$payout_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        user_id bigint(20) unsigned NOT NULL,
        amount bigint(20) unsigned NOT NULL,
        method varchar(60) NOT NULL DEFAULT 'bank_transfer',
        account_info varchar(255) NOT NULL DEFAULT '',
        status varchar(20) NOT NULL DEFAULT 'pending',
        note varchar(255) NOT NULL DEFAULT '',
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        processed_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY idx_user_status (user_id,status,created_at)
    ) {$charset};";

    dbDelta($sql_wallets);
    dbDelta($sql_logs);
    dbDelta($sql_payouts);

    update_option('pt_stream_gift_logs_db_version', PT_STREAM_GIFT_LOGS_DB_VERSION, true);
}

/**
 * Revenue share ratio for hosts (e.g. 0.70 = 70%, 1.0 = 100%).
 */
function pt_get_stream_revenue_share_rate()
{
    $rate = (float) get_option('pt_stream_revenue_share_rate', 0.70);
    $rate = max(0.0, min(1.0, $rate));
    return (float) apply_filters('pt_stream_revenue_share_rate', $rate);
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
 * Map PMPro Membership Level ID => Flower coins credited on checkout.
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
 * Ensure a wallet row exists in wp_stream_wallets (seeding from legacy usermeta if present).
 */
function pt_ensure_stream_wallet_row($user_id)
{
    global $wpdb;

    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return false;
    }

    pt_maybe_create_stream_gift_logs_table();

    $table        = pt_stream_wallets_table_name();
    $seed_coins   = max(0, (int) get_user_meta($user_id, PT_FLOWER_BALANCE_META_KEY, true));
    $seed_earning = max(0, (int) get_user_meta($user_id, PT_FLOWER_EARNED_META_KEY, true));

    $wpdb->query(
        $wpdb->prepare(
            "INSERT IGNORE INTO {$table} (user_id, coins_balance, earnings_balance)
             VALUES (%d, %d, %d)",
            $user_id,
            $seed_coins,
            $seed_earning
        )
    );

    return true;
}

/**
 * Get both wallet balances for a user.
 *
 * @return array{coins_balance:int, earnings_balance:int}
 */
function pt_get_user_stream_wallet($user_id)
{
    global $wpdb;

    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return ['coins_balance' => 0, 'earnings_balance' => 0];
    }

    pt_ensure_stream_wallet_row($user_id);

    $table = pt_stream_wallets_table_name();
    $row   = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT coins_balance, earnings_balance FROM {$table} WHERE user_id = %d LIMIT 1",
            $user_id
        ),
        ARRAY_A
    );

    return [
        'coins_balance'    => max(0, (int) ($row['coins_balance'] ?? 0)),
        'earnings_balance' => max(0, (int) ($row['earnings_balance'] ?? 0)),
    ];
}

/**
 * Get current spendable flower/coin balance for a user.
 */
function pt_get_user_flower_balance($user_id)
{
    $wallet = pt_get_user_stream_wallet($user_id);
    return $wallet['coins_balance'];
}

/**
 * Get current accumulated host earnings balance for a user.
 */
function pt_get_user_flower_earned($user_id)
{
    $wallet = pt_get_user_stream_wallet($user_id);
    return $wallet['earnings_balance'];
}

/**
 * Sync legacy usermeta keys with wp_stream_wallets values.
 */
function pt_sync_wallet_usermeta_cache($user_id)
{
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return;
    }
    $wallet = pt_get_user_stream_wallet($user_id);
    update_user_meta($user_id, PT_FLOWER_BALANCE_META_KEY, $wallet['coins_balance']);
    update_user_meta($user_id, PT_FLOWER_EARNED_META_KEY, $wallet['earnings_balance']);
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
 * Capture and validate pt_live_return URL when user visits PMPro levels/checkout.
 */
function pt_get_validated_live_return_url($raw_url = '')
{
    if ($raw_url === '') {
        return '';
    }
    $clean = esc_url_raw((string) $raw_url);
    $valid = wp_validate_redirect($clean, '');
    return $valid ?: '';
}

add_action('template_redirect', 'pt_capture_live_return_url', 5);
function pt_capture_live_return_url()
{
    if (empty($_REQUEST['pt_live_return'])) {
        return;
    }
    $return_url = pt_get_validated_live_return_url(wp_unslash($_REQUEST['pt_live_return']));
    if ($return_url === '') {
        return;
    }

    if (is_user_logged_in()) {
        set_transient('pt_live_return_' . get_current_user_id(), $return_url, 30 * MINUTE_IN_SECONDS);
    }
    if (!headers_sent()) {
        setcookie('pt_live_return', $return_url, time() + (30 * MINUTE_IN_SECONDS), COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), true);
    }
}

add_action('pmpro_checkout_after_user_fields', 'pt_pmpro_render_live_return_hidden_input');
function pt_pmpro_render_live_return_hidden_input()
{
    $return_url = '';
    if (!empty($_REQUEST['pt_live_return'])) {
        $return_url = pt_get_validated_live_return_url(wp_unslash($_REQUEST['pt_live_return']));
    } elseif (is_user_logged_in()) {
        $return_url = pt_get_validated_live_return_url((string) get_transient('pt_live_return_' . get_current_user_id()));
    } elseif (!empty($_COOKIE['pt_live_return'])) {
        $return_url = pt_get_validated_live_return_url(wp_unslash($_COOKIE['pt_live_return']));
    }

    if ($return_url !== '') {
        echo '<input type="hidden" name="pt_live_return" value="' . esc_attr($return_url) . '" />';
    }
}

add_filter('pmpro_confirmation_url', 'pt_pmpro_redirect_back_to_livestream', 20, 3);
function pt_pmpro_redirect_back_to_livestream($rurl, $user_id = 0, $pmpro_level = null)
{
    $uid        = (int) $user_id ?: get_current_user_id();
    $return_url = '';

    if (!empty($_REQUEST['pt_live_return'])) {
        $return_url = pt_get_validated_live_return_url(wp_unslash($_REQUEST['pt_live_return']));
    }
    if ($return_url === '' && $uid > 0) {
        $return_url = pt_get_validated_live_return_url((string) get_transient('pt_live_return_' . $uid));
    }
    if ($return_url === '' && !empty($_COOKIE['pt_live_return'])) {
        $return_url = pt_get_validated_live_return_url(wp_unslash($_COOKIE['pt_live_return']));
    }

    if ($return_url === '') {
        return $rurl;
    }

    if ($uid > 0) {
        delete_transient('pt_live_return_' . $uid);
    }
    if (!headers_sent()) {
        setcookie('pt_live_return', '', time() - 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), true);
    }

    return add_query_arg('topup_success', '1', $return_url);
}

/**
 * Credit flower coins into wp_stream_wallets.coins_balance for a successful PMPro order.
 */
function pt_pmpro_credit_flowers_for_order($user_id, $morder)
{
    global $wpdb;

    if ($user_id <= 0 || !is_object($morder)) {
        return false;
    }

    $status           = strtolower((string) ($morder->status ?? ''));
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

    $flowers       = (int) $packages[$level_id];
    $order_id      = (int) ($morder->id ?? 0);
    $logs_table    = pt_stream_gift_logs_table_name();
    $wallets_table = pt_stream_wallets_table_name();

    pt_ensure_stream_wallet_row($user_id);

    // Idempotency guard: never credit the same PMPro order twice
    if ($order_id > 0) {
        $already_logged = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$logs_table} WHERE pmpro_order_id = %d LIMIT 1",
                $order_id
            )
        );
        if ($already_logged > 0) {
            return false;
        }
    }

    $wpdb->query('START TRANSACTION');

    $updated = $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$wallets_table}
             SET coins_balance = coins_balance + %d
             WHERE user_id = %d",
            $flowers,
            $user_id
        )
    );

    if ($updated === false) {
        $wpdb->query('ROLLBACK');
        return false;
    }

    $new_balance = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT coins_balance FROM {$wallets_table} WHERE user_id = %d LIMIT 1",
            $user_id
        )
    );

    $inserted = $wpdb->insert(
        $logs_table,
        [
            'type'           => 'topup',
            'stream_id'      => '',
            'sender_id'      => $user_id,
            'receiver_id'    => 0,
            'gift_id'        => 'pmpro_level_' . $level_id,
            'gift_name'      => sprintf('Nạp gói #%d (%d Hoa)', $level_id, $flowers),
            'quantity'       => 1,
            'coins_spent'    => 0,
            'host_earned'    => 0,
            'points'         => $flowers,
            'balance_after'  => $new_balance,
            'pmpro_order_id' => $order_id > 0 ? $order_id : null,
            'pmpro_level_id' => $level_id,
            'note'           => !empty($morder->code) ? ('PMPro Order #' . sanitize_text_field((string) $morder->code)) : 'PMPro Checkout',
            'created_at'     => current_time('mysql'),
        ],
        ['%s', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', $order_id > 0 ? '%d' : null, '%d', '%s', '%s']
    );

    if ($inserted === false) {
        $wpdb->query('ROLLBACK');
        return false;
    }

    $wpdb->query('COMMIT');
    pt_sync_wallet_usermeta_cache($user_id);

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
 * Handle POST /wp-json/stream/v1/send-gift using MySQL Transaction.
 * Step 1: Atomically check & deduct coins_balance from Viewer (sender_id).
 * Step 2: Credit host_earned (with revenue share) into Host earnings_balance (receiver_id).
 * Step 3: Insert full audit record into wp_stream_gift_logs.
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

    $gift        = $catalog[$gift_id];
    $coins_spent = (int) $gift['cost'] * $quantity;

    // Resolve Host ID (receiver_id) from active livestreams registry
    $receiver_id    = 0;
    $active_streams = get_option('pt_active_livestreams', []);
    if (is_array($active_streams) && isset($active_streams[$stream_id]['host_id'])) {
        $receiver_id = (int) $active_streams[$stream_id]['host_id'];
    }

    // Prevent host/streamer from gifting themselves
    $sender_user      = wp_get_current_user();
    $sender_own_room  = 'channel-' . sanitize_key($sender_user->user_login ?: $sender_id);
    $is_self_place    = (bool) preg_match('/-u' . $sender_id . '$/', $stream_id);
    if ($receiver_id === $sender_id || $stream_id === $sender_own_room || $is_self_place) {
        return new WP_Error(
            'SELF_GIFT_NOT_ALLOWED',
            __('Bạn không thể tự tặng quà cho chính mình khi đang livestream.', 'buddyx-child'),
            ['status' => 403, 'code' => 'SELF_GIFT_NOT_ALLOWED']
        );
    }

    // Calculate host earnings with configurable revenue share rate
    $share_rate  = pt_get_stream_revenue_share_rate();
    $host_earned = ($receiver_id > 0 && $receiver_id !== $sender_id)
        ? max(0, (int) round($coins_spent * $share_rate))
        : 0;

    $wallets_table = pt_stream_wallets_table_name();
    $logs_table    = pt_stream_gift_logs_table_name();

    pt_ensure_stream_wallet_row($sender_id);
    if ($receiver_id > 0 && $receiver_id !== $sender_id) {
        pt_ensure_stream_wallet_row($receiver_id);
    }

    // Begin atomic database transaction
    $wpdb->query('START TRANSACTION');

    // Step 1: Check & deduct viewer coins_balance atomically
    $deducted = $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$wallets_table}
             SET coins_balance = coins_balance - %d
             WHERE user_id = %d AND coins_balance >= %d",
            $coins_spent,
            $sender_id,
            $coins_spent
        )
    );

    if ($deducted === false || (int) $wpdb->rows_affected !== 1) {
        $wpdb->query('ROLLBACK');
        $current_balance = pt_get_user_flower_balance($sender_id);
        $levels_url      = function_exists('pmpro_url') ? pmpro_url('levels') : home_url('/membership-levels/');

        return new WP_Error(
            'INSUFFICIENT_BALANCE',
            __('Số dư hoa không đủ. Vui lòng nạp thêm để tiếp tục tặng quà!', 'buddyx-child'),
            [
                'status'     => 400,
                'code'       => 'INSUFFICIENT_BALANCE',
                'balance'    => $current_balance,
                'required'   => $coins_spent,
                'levels_url' => $levels_url,
                'packages'   => pt_get_pmpro_topup_packages_for_ui(),
            ]
        );
    }

    // Step 2: Credit host earnings_balance
    $host_earnings = 0;
    if ($receiver_id > 0 && $receiver_id !== $sender_id && $host_earned > 0) {
        $credited = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wallets_table}
                 SET earnings_balance = earnings_balance + %d
                 WHERE user_id = %d",
                $host_earned,
                $receiver_id
            )
        );

        if ($credited === false || (int) $wpdb->rows_affected !== 1) {
            $wpdb->query('ROLLBACK');
            return new WP_Error(
                'HOST_CREDIT_FAILED',
                __('Không thể cộng điểm cho người livestream. Giao dịch đã được hoàn lại.', 'buddyx-child'),
                ['status' => 500]
            );
        }

        $host_earnings = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT earnings_balance FROM {$wallets_table} WHERE user_id = %d LIMIT 1",
                $receiver_id
            )
        );
    } elseif ($receiver_id > 0) {
        $host_earnings = pt_get_user_flower_earned($receiver_id);
    }

    $new_balance = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT coins_balance FROM {$wallets_table} WHERE user_id = %d LIMIT 1",
            $sender_id
        )
    );

    // Step 3: Insert log into wp_stream_gift_logs
    $logged = $wpdb->insert(
        $logs_table,
        [
            'type'           => 'gift',
            'stream_id'      => $stream_id,
            'sender_id'      => $sender_id,
            'receiver_id'    => $receiver_id,
            'gift_id'        => $gift_id,
            'gift_name'      => (string) $gift['name'],
            'quantity'       => $quantity,
            'coins_spent'    => $coins_spent,
            'host_earned'    => $host_earned,
            'points'         => $coins_spent,
            'balance_after'  => $new_balance,
            'pmpro_order_id' => null,
            'pmpro_level_id' => null,
            'note'           => '',
            'created_at'     => current_time('mysql'),
        ],
        ['%s', '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%d', null, null, '%s', '%s']
    );

    if ($logged === false) {
        $wpdb->query('ROLLBACK');
        return new WP_Error(
            'LOG_INSERT_FAILED',
            __('Không thể ghi nhận lịch sử tặng quà. Giao dịch đã được hoàn lại.', 'buddyx-child'),
            ['status' => 500]
        );
    }

    $log_id = (int) $wpdb->insert_id;

    // Commit atomic transaction
    $wpdb->query('COMMIT');

    pt_sync_wallet_usermeta_cache($sender_id);
    if ($receiver_id > 0 && $receiver_id !== $sender_id) {
        pt_sync_wallet_usermeta_cache($receiver_id);
    }

    $sender_user = wp_get_current_user();
    $sender_name = $sender_user->display_name ?: $sender_user->user_login;

    $gift_event = [
        'id'          => 'gift_' . ($log_id ?: wp_generate_password(8, false)),
        'type'        => 'gift',
        'stream_id'   => $stream_id,
        'sender_id'   => $sender_id,
        'receiver_id' => $receiver_id,
        'sender_name' => $sender_name,
        'avatar'      => get_avatar_url($sender_id, ['size' => 64]),
        'gift_id'     => $gift_id,
        'gift_name'   => (string) $gift['name'],
        'emoji'       => (string) $gift['emoji'],
        'animation'   => (string) ($gift['animation'] ?? 'float'),
        'quantity'    => $quantity,
        'coins_spent' => $coins_spent,
        'host_earned' => $host_earned,
        'points'      => $coins_spent,
        'time'        => wp_date('H:i'),
        'created_ts'  => time(),
    ];

    pt_push_stream_gift_event($stream_id, $gift_event);

    $top_donors          = pt_get_stream_top_donors($stream_id, 5);
    $session_total_gifts = pt_get_stream_session_total_gifts($stream_id);

    do_action('pt_stream_gift_sent', $stream_id, $gift_event, $top_donors);

    return rest_ensure_response([
        'success'             => true,
        'balance'             => $new_balance,
        'host_earned'         => $host_earned,
        'host_earnings'       => $host_earnings,
        'session_total_gifts' => $session_total_gifts,
        'gift_event'          => $gift_event,
        'top_donors'          => $top_donors,
    ]);
}

/**
 * Get total gift points/earnings received in the current live session for a room.
 */
function pt_get_stream_session_total_gifts($stream_id)
{
    global $wpdb;

    $stream_id = sanitize_text_field((string) $stream_id);
    if ($stream_id === '') {
        return 0;
    }

    $logs_table     = pt_stream_gift_logs_table_name();
    $active_streams = get_option('pt_active_livestreams', []);
    $started_at     = 0;
    if (is_array($active_streams) && !empty($active_streams[$stream_id]['started_at'])) {
        $started_at = (int) $active_streams[$stream_id]['started_at'];
    }

    if ($started_at > 0) {
        $started_mysql = wp_date('Y-m-d H:i:s', $started_at);
        $total = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(SUM(CASE WHEN host_earned > 0 THEN host_earned ELSE coins_spent END), 0)
                 FROM {$logs_table}
                 WHERE stream_id = %s AND type = 'gift' AND created_at >= %s",
                $stream_id,
                $started_mysql
            )
        );
    } else {
        $total = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COALESCE(SUM(CASE WHEN host_earned > 0 THEN host_earned ELSE coins_spent END), 0)
                 FROM {$logs_table}
                 WHERE stream_id = %s AND type = 'gift'",
                $stream_id
            )
        );
    }

    return max(0, (int) $total);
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
            "SELECT sender_id, SUM(CASE WHEN coins_spent > 0 THEN coins_spent ELSE points END) AS total_points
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
        'stream_id'           => $stream_id,
        'balance'             => $user_id > 0 ? pt_get_user_flower_balance($user_id) : 0,
        'session_total_gifts' => pt_get_stream_session_total_gifts($stream_id),
        'top_donors'          => pt_get_stream_top_donors($stream_id, 5),
        'recent_gifts'        => pt_get_stream_recent_gift_events($stream_id),
    ]);
}

/**
 * USD conversion rate per 1 gift point (default 1.0 = $1.00 per point).
 * Customize via option 'pt_stream_gift_usd_rate' or filter 'pt_stream_gift_usd_rate'.
 */
function pt_get_stream_gift_usd_rate()
{
    $rate = (float) get_option('pt_stream_gift_usd_rate', 1.0);
    if ($rate <= 0) {
        $rate = 1.0;
    }
    return (float) apply_filters('pt_stream_gift_usd_rate', $rate);
}

/**
 * Minimum withdrawal threshold in USD ($100).
 */
function pt_get_stream_min_withdraw_usd()
{
    return (float) apply_filters('pt_stream_min_withdraw_usd', 100.0);
}

/**
 * Get livestream gift earnings, sent gifts, and $100 withdrawal eligibility for a user.
 *
 * @return array<string, mixed>
 */
function pt_get_user_balance_gift_summary($user_id)
{
    global $wpdb;

    $user_id          = (int) $user_id;
    $usd_rate         = pt_get_stream_gift_usd_rate();
    $min_withdraw_usd = pt_get_stream_min_withdraw_usd();
    $min_points       = (int) ceil($min_withdraw_usd / $usd_rate);

    $format_usd = static function ($amt) {
        return function_exists('pmpro_formatPrice')
            ? pmpro_formatPrice((float) $amt)
            : ('$' . number_format((float) $amt, 2));
    };

    $summary = [
        'earnings_points'    => 0,
        'earnings_usd'       => 0.0,
        'earnings_formatted' => $format_usd(0),
        'sent_points'        => 0,
        'sent_usd'           => 0.0,
        'sent_formatted'     => $format_usd(0),
        'usd_rate'           => $usd_rate,
        'min_withdraw_usd'   => $min_withdraw_usd,
        'min_withdraw_points'=> $min_points,
        'can_withdraw'       => false,
        'payouts'            => [],
    ];

    if ($user_id <= 0) {
        return $summary;
    }

    pt_maybe_create_stream_gift_logs_table();

    $wallet       = pt_get_user_stream_wallet($user_id);
    $logs_table   = pt_stream_gift_logs_table_name();
    $payout_table = pt_stream_payout_requests_table_name();

    $sent_points = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COALESCE(SUM(CASE WHEN coins_spent > 0 THEN coins_spent ELSE points END), 0)
             FROM {$logs_table}
             WHERE sender_id = %d AND type = 'gift'",
            $user_id
        )
    );

    $earnings_points = (int) $wallet['earnings_balance'];
    $earnings_usd    = round($earnings_points * $usd_rate, 2);
    $sent_usd        = round($sent_points * $usd_rate, 2);

    $payouts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, amount, method, account_info, status, created_at
             FROM {$payout_table}
             WHERE user_id = %d
             ORDER BY id DESC
             LIMIT 10",
            $user_id
        ),
        ARRAY_A
    );

    $summary['earnings_points']    = $earnings_points;
    $summary['earnings_usd']       = $earnings_usd;
    $summary['earnings_formatted'] = $format_usd($earnings_usd);
    $summary['sent_points']        = $sent_points;
    $summary['sent_usd']           = $sent_usd;
    $summary['sent_formatted']     = $format_usd($sent_usd);
    $summary['can_withdraw']       = ($earnings_usd >= $min_withdraw_usd);
    $summary['payouts']            = is_array($payouts) ? $payouts : [];

    return $summary;
}

/**
 * --------------------------------------------------------------------------
 * 3. Host Dashboard Shortcode: [streamer_gift_dashboard] & Payout Requests
 * --------------------------------------------------------------------------
 */
add_action('init', 'pt_handle_streamer_payout_request_submit');
function pt_handle_streamer_payout_request_submit()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['pt_stream_payout_submit'])) {
        return;
    }
    if (!is_user_logged_in()) {
        return;
    }

    $nonce = isset($_POST['pt_stream_payout_nonce']) ? sanitize_text_field(wp_unslash($_POST['pt_stream_payout_nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'pt_stream_payout_action')) {
        set_transient('pt_payout_notice_' . get_current_user_id(), ['type' => 'error', 'msg' => 'Phiên bảo mật không hợp lệ.'], 60);
        return;
    }

    global $wpdb;
    $user_id      = get_current_user_id();
    $amount       = isset($_POST['payout_amount']) ? absint($_POST['payout_amount']) : 0;
    $method       = isset($_POST['payout_method']) ? sanitize_key(wp_unslash($_POST['payout_method'])) : 'bank_transfer';
    $account_info = isset($_POST['payout_account']) ? sanitize_text_field(wp_unslash($_POST['payout_account'])) : '';

    $usd_rate         = pt_get_stream_gift_usd_rate();
    $min_withdraw_usd = pt_get_stream_min_withdraw_usd();
    $min_points       = (int) ceil($min_withdraw_usd / $usd_rate);

    if ($amount < $min_points) {
        set_transient(
            'pt_payout_notice_' . $user_id,
            [
                'type' => 'error',
                'msg'  => sprintf(
                    'Quy định rút tiền tối thiểu là $%s (%s 💎).',
                    number_format($min_withdraw_usd, 0),
                    number_format_i18n($min_points)
                ),
            ],
            60
        );
        return;
    }
    if ($account_info === '') {
        set_transient('pt_payout_notice_' . $user_id, ['type' => 'error', 'msg' => 'Vui lòng nhập thông tin tài khoản nhận thanh toán.'], 60);
        return;
    }

    pt_ensure_stream_wallet_row($user_id);
    $wallets_table = pt_stream_wallets_table_name();
    $payout_table  = pt_stream_payout_requests_table_name();

    $wpdb->query('START TRANSACTION');

    $deducted = $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$wallets_table}
             SET earnings_balance = earnings_balance - %d
             WHERE user_id = %d AND earnings_balance >= %d",
            $amount,
            $user_id,
            $amount
        )
    );

    if ($deducted === false || (int) $wpdb->rows_affected !== 1) {
        $wpdb->query('ROLLBACK');
        set_transient('pt_payout_notice_' . $user_id, ['type' => 'error', 'msg' => 'Số dư quà tích lũy không đủ để tạo yêu cầu rút.'], 60);
        return;
    }

    $inserted = $wpdb->insert(
        $payout_table,
        [
            'user_id'      => $user_id,
            'amount'       => $amount,
            'method'       => $method,
            'account_info' => $account_info,
            'status'       => 'pending',
            'note'         => '',
            'created_at'   => current_time('mysql'),
        ],
        ['%d', '%d', '%s', '%s', '%s', '%s', '%s']
    );

    if ($inserted === false) {
        $wpdb->query('ROLLBACK');
        set_transient('pt_payout_notice_' . $user_id, ['type' => 'error', 'msg' => 'Không thể lưu yêu cầu rút tiền. Vui lòng thử lại.'], 60);
        return;
    }

    $wpdb->query('COMMIT');
    pt_sync_wallet_usermeta_cache($user_id);

    set_transient('pt_payout_notice_' . $user_id, ['type' => 'success', 'msg' => sprintf('Đã gửi yêu cầu quy đổi %s 💎 thành công!', number_format_i18n($amount))], 60);
}

add_shortcode('streamer_gift_dashboard', 'pt_render_streamer_gift_dashboard_shortcode');
function pt_render_streamer_gift_dashboard_shortcode()
{
    if (!is_user_logged_in()) {
        return '<div class="pt-sgd-notice">Vui lòng đăng nhập để xem bảng thống kê quà tặng Livestream.</div>';
    }

    global $wpdb;
    pt_maybe_create_stream_gift_logs_table();

    $user_id       = get_current_user_id();
    $wallet        = pt_get_user_stream_wallet($user_id);
    $logs_table    = pt_stream_gift_logs_table_name();
    $payout_table  = pt_stream_payout_requests_table_name();
    $share_percent = (int) round(pt_get_stream_revenue_share_rate() * 100);

    $total_received = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COALESCE(SUM(host_earned), 0)
             FROM {$logs_table}
             WHERE receiver_id = %d AND type = 'gift'",
            $user_id
        )
    );

    $gift_logs = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT l.*, u.display_name AS sender_name, u.user_login AS sender_login
             FROM {$logs_table} l
             LEFT JOIN {$wpdb->users} u ON l.sender_id = u.ID
             WHERE l.receiver_id = %d AND l.type = 'gift'
             ORDER BY l.id DESC
             LIMIT 50",
            $user_id
        ),
        ARRAY_A
    );

    $payouts = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM {$payout_table} WHERE user_id = %d ORDER BY id DESC LIMIT 20",
            $user_id
        ),
        ARRAY_A
    );

    $notice = get_transient('pt_payout_notice_' . $user_id);
    if ($notice) {
        delete_transient('pt_payout_notice_' . $user_id);
    }

    ob_start();
    ?>
    <div class="pt-sgd-wrap">
        <style>
            .pt-sgd-wrap { max-width: 980px; margin: 20px auto; font-family: inherit; color: #1e293b; }
            .pt-sgd-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; margin-bottom: 22px; }
            .pt-sgd-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px 18px; box-shadow: 0 4px 12px rgba(15,23,42,.04); }
            .pt-sgd-card-label { font-size: 12px; font-weight: 700; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
            .pt-sgd-card-val { font-size: 24px; font-weight: 800; color: #0f172a; }
            .pt-sgd-card--earn { background: linear-gradient(135deg, #fffbeb, #fef3c7); border-color: #fde68a; }
            .pt-sgd-panel { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 18px 20px; margin-bottom: 20px; }
            .pt-sgd-panel h3 { margin: 0 0 12px; font-size: 16px; font-weight: 800; }
            .pt-sgd-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; }
            .pt-sgd-field label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 4px; color: #475569; }
            .pt-sgd-field input, .pt-sgd-field select { width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 9px; font-size: 14px; }
            .pt-sgd-btn { padding: 10px 18px; border: none; border-radius: 9px; background: #012068; color: #fff; font-weight: 700; cursor: pointer; }
            .pt-sgd-table { width: 100%; border-collapse: collapse; font-size: 13px; }
            .pt-sgd-table th, .pt-sgd-table td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #f1f5f9; }
            .pt-sgd-table th { font-size: 11px; text-transform: uppercase; color: #64748b; background: #f8fafc; }
            .pt-sgd-alert { padding: 12px 14px; border-radius: 10px; margin-bottom: 16px; font-size: 13px; font-weight: 600; }
            .pt-sgd-alert.success { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
            .pt-sgd-alert.error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
            .pt-sgd-badge { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #fef3c7; color: #92400e; }
        </style>

        <?php if (!empty($notice['msg'])) : ?>
            <div class="pt-sgd-alert <?php echo esc_attr($notice['type'] === 'success' ? 'success' : 'error'); ?>">
                <?php echo esc_html($notice['msg']); ?>
            </div>
        <?php endif; ?>

        <div class="pt-sgd-cards">
            <div class="pt-sgd-card pt-sgd-card--earn">
                <div class="pt-sgd-card-label">Số dư Quà tích lũy (Có thể rút)</div>
                <div class="pt-sgd-card-val"><?php echo esc_html(number_format_i18n($wallet['earnings_balance'])); ?> 💎</div>
            </div>
            <div class="pt-sgd-card">
                <div class="pt-sgd-card-label">Tổng doanh thu quà đã nhận</div>
                <div class="pt-sgd-card-val"><?php echo esc_html(number_format_i18n($total_received)); ?> 💎</div>
            </div>
            <div class="pt-sgd-card">
                <div class="pt-sgd-card-label">Ví Xu chi tiêu (Tặng quà)</div>
                <div class="pt-sgd-card-val"><?php echo esc_html(number_format_i18n($wallet['coins_balance'])); ?> 🌸</div>
            </div>
            <div class="pt-sgd-card">
                <div class="pt-sgd-card-label">Tỷ lệ chia sẻ Host</div>
                <div class="pt-sgd-card-val"><?php echo esc_html((string) $share_percent); ?>%</div>
            </div>
        </div>

        <div class="pt-sgd-panel">
            <h3>💸 Yêu cầu rút tiền / quy đổi (Payout Request)</h3>
            <form method="post" class="pt-sgd-form">
                <?php wp_nonce_field('pt_stream_payout_action', 'pt_stream_payout_nonce'); ?>
                <?php
                $sgd_min_pts = (int) ceil(pt_get_stream_min_withdraw_usd() / pt_get_stream_gift_usd_rate());
                ?>
                <div class="pt-sgd-field">
                    <label for="pt-sgd-amount">Số điểm quy đổi (💎 — Tối thiểu $<?php echo esc_html(number_format(pt_get_stream_min_withdraw_usd(), 0)); ?>)</label>
                    <input type="number" id="pt-sgd-amount" name="payout_amount" min="<?php echo esc_attr((string) $sgd_min_pts); ?>" max="<?php echo esc_attr((string) max($sgd_min_pts, $wallet['earnings_balance'])); ?>" required placeholder="Tối thiểu <?php echo esc_attr((string) $sgd_min_pts); ?>" />
                </div>
                <div class="pt-sgd-field">
                    <label for="pt-sgd-method">Hình thức nhận</label>
                    <select id="pt-sgd-method" name="payout_method">
                        <option value="bank_transfer">Chuyển khoản Ngân hàng</option>
                        <option value="paypal">PayPal</option>
                        <option value="momo">Ví MoMo</option>
                    </select>
                </div>
                <div class="pt-sgd-field">
                    <label for="pt-sgd-account">Thông tin tài khoản nhận</label>
                    <input type="text" id="pt-sgd-account" name="payout_account" required placeholder="STK - Ngân hàng - Tên chủ TK" />
                </div>
                <div class="pt-sgd-field">
                    <button type="submit" name="pt_stream_payout_submit" value="1" class="pt-sgd-btn">Gửi yêu cầu</button>
                </div>
            </form>

            <?php if (!empty($payouts)) : ?>
                <table class="pt-sgd-table" style="margin-top:16px;">
                    <thead>
                        <tr>
                            <th>Thời gian</th>
                            <th>Số điểm</th>
                            <th>Phương thức</th>
                            <th>Tài khoản</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payouts as $p) : ?>
                            <tr>
                                <td><?php echo esc_html((string) $p['created_at']); ?></td>
                                <td><strong><?php echo esc_html(number_format_i18n((int) $p['amount'])); ?> 💎</strong></td>
                                <td><?php echo esc_html((string) $p['method']); ?></td>
                                <td><?php echo esc_html((string) $p['account_info']); ?></td>
                                <td><span class="pt-sgd-badge"><?php echo esc_html(strtoupper((string) $p['status'])); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="pt-sgd-panel">
            <h3>🎁 Lịch sử quà tặng đã nhận</h3>
            <?php if (empty($gift_logs)) : ?>
                <p style="margin:0;color:#64748b;font-size:13px;">Chưa có giao dịch tặng quà nào.</p>
            <?php else : ?>
                <div style="overflow-x:auto;">
                    <table class="pt-sgd-table">
                        <thead>
                            <tr>
                                <th>Thời gian</th>
                                <th>Phiên Live</th>
                                <th>Người tặng</th>
                                <th>Quà tặng</th>
                                <th>Xu đã chi</th>
                                <th>Host nhận</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($gift_logs as $row) :
                                $sender_label = !empty($row['sender_name']) ? $row['sender_name'] : (!empty($row['sender_login']) ? $row['sender_login'] : ('User #' . (int) $row['sender_id']));
                            ?>
                                <tr>
                                    <td><?php echo esc_html((string) $row['created_at']); ?></td>
                                    <td>#<?php echo esc_html((string) $row['stream_id']); ?></td>
                                    <td><strong><?php echo esc_html($sender_label); ?></strong></td>
                                    <td><?php echo esc_html((string) $row['gift_name']); ?> (x<?php echo esc_html((string) $row['quantity']); ?>)</td>
                                    <td><?php echo esc_html(number_format_i18n((int) $row['coins_spent'])); ?> 🌸</td>
                                    <td><strong style="color:#d97706;">+<?php echo esc_html(number_format_i18n((int) $row['host_earned'])); ?> 💎</strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
