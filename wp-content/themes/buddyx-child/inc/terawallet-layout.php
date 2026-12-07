<?php
/**
 * TeraWallet (woo-wallet) routing & layout integration for BuddyX Child.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

if (!function_exists('enishi_get_terawallet_url')) {
    /**
     * Resolve the active TeraWallet dashboard URL without hitting 404.
     *
     * @return string
     */
    function enishi_get_terawallet_url()
    {
        $wallet_page = get_page_by_path('my-wallet');
        if ($wallet_page instanceof WP_Post && $wallet_page->post_status === 'publish') {
            return get_permalink($wallet_page);
        }

        if (function_exists('woo_wallet_get_dashboard_url')) {
            $url = woo_wallet_get_dashboard_url();
            if (!empty($url)) {
                return $url;
            }
        }

        if (function_exists('wc_get_account_endpoint_url')) {
            $endpoint = get_option('woocommerce_woo_wallet_endpoint', 'my-wallet');
            $url      = wc_get_account_endpoint_url($endpoint);
            if (!empty($url)) {
                return $url;
            }
        }

        return home_url('/my-account/');
    }
}

/**
 * Prevent 404 if someone visits /my-wallet/ when no WP Page with slug "my-wallet" exists.
 */
add_action('template_redirect', static function () {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    $req_uri  = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '/';
    $req_path = trim((string) wp_parse_url($req_uri, PHP_URL_PATH), '/');

    if ($req_path === 'my-wallet' && is_404()) {
        $target = enishi_get_terawallet_url();
        if (!empty($target) && trim((string) wp_parse_url($target, PHP_URL_PATH), '/') !== 'my-wallet') {
            wp_safe_redirect($target, 302);
            exit;
        }
    }
}, 5);

/**
 * Add body class on WooCommerce My Account / TeraWallet pages for consistent layout.
 */
add_filter('body_class', static function ($classes) {
    $is_wallet_endpoint = false;
    if (function_exists('is_account_page') && is_account_page()) {
        $endpoint = get_option('woocommerce_woo_wallet_endpoint', 'my-wallet');
        if (function_exists('is_wc_endpoint_url') && (is_wc_endpoint_url($endpoint) || is_wc_endpoint_url('woo-wallet'))) {
            $is_wallet_endpoint = true;
        }
    }

    if ($is_wallet_endpoint || is_page('my-wallet')) {
        $classes[] = 'my-wallet-page';
        $classes[] = 'enishi-terawallet-page';
    }

    return array_values(array_unique($classes));
});

/**
 * Enqueue TeraWallet layout stylesheet.
 */
add_action('wp_enqueue_scripts', static function () {
    $css_path = get_stylesheet_directory() . '/assets-enishi/css/pt-wallet.css';
    if (!file_exists($css_path)) {
        return;
    }

    $should_load = is_page('my-wallet')
        || (function_exists('is_account_page') && is_account_page());

    if ($should_load) {
        wp_enqueue_style(
            'pt-wallet-style',
            get_stylesheet_directory_uri() . '/assets-enishi/css/pt-wallet.css',
            ['buddyx-child-style'],
            filemtime($css_path)
        );
    }
}, 30);

if (!function_exists('enishi_format_wallet_amount_plain')) {
    /**
     * Format a wallet amount as plain text (e.g. "$20.00") for notifications.
     *
     * @param float  $amount   Numeric amount.
     * @param string $currency Optional ISO currency code.
     * @param int    $user_id  Optional user ID for TeraWallet price args.
     * @return string
     */
    function enishi_format_wallet_amount_plain($amount, $currency = '', $user_id = 0)
    {
        $args = function_exists('woo_wallet_wc_price_args')
            ? woo_wallet_wc_price_args($user_id ?: get_current_user_id(), $currency !== '' ? ['currency' => $currency] : [])
            : ($currency !== '' ? ['currency' => $currency] : []);

        $formatted = function_exists('wc_price')
            ? wc_price((float) $amount, $args)
            : number_format((float) $amount, 2);

        return trim(html_entity_decode(wp_strip_all_tags((string) $formatted), ENT_QUOTES, 'UTF-8'));
    }
}

if (!function_exists('enishi_get_wallet_transactions_url')) {
    /**
     * Resolve the TeraWallet dashboard URL for Wallet Transfer notifications.
     *
     * @return string
     */
    function enishi_get_wallet_transactions_url()
    {
        return enishi_get_terawallet_url();
    }
}

if (!function_exists('enishi_format_wallet_transfer_notif_text')) {
    /**
     * Build a consistent human-readable message for a wallet transfer credit notification.
     *
     * @param int  $transaction_id Credit transaction ID.
     * @param int  $sender_id      Sender user ID.
     * @param int  $recipient_id   Recipient user ID.
     * @param bool $include_note   Whether to append custom transfer note when available.
     * @return array{text:string, amount:float, amount_text:string, currency:string}
     */
    function enishi_format_wallet_transfer_notif_text($transaction_id, $sender_id, $recipient_id = 0, $include_note = false)
    {
        $transaction_id = (int) $transaction_id;
        $sender_id      = (int) $sender_id;
        $recipient_id   = (int) $recipient_id;

        $txn      = ($transaction_id > 0 && function_exists('get_wallet_transaction')) ? get_wallet_transaction($transaction_id) : null;
        $amount   = $txn && isset($txn->amount) ? (float) $txn->amount : 0.0;
        $currency = $txn && !empty($txn->currency) ? (string) $txn->currency : '';
        $details  = $txn && !empty($txn->details) ? trim(wp_strip_all_tags((string) $txn->details)) : '';

        $amount_text = $amount > 0 ? enishi_format_wallet_amount_plain($amount, $currency, $recipient_id) : '';
        $sender_user = $sender_id > 0 ? get_userdata($sender_id) : null;
        $sender_name = $sender_user ? ($sender_user->display_name ?: $sender_user->user_login) : '';

        if ($sender_name !== '' && $amount_text !== '') {
            $text = sprintf(
                /* translators: 1: sender display name, 2: formatted amount */
                __('%1$s sent you %2$s via Wallet Transfer.', 'buddyx-child'),
                $sender_name,
                $amount_text
            );
        } elseif ($sender_name !== '') {
            $text = sprintf(__('%s sent you funds via Wallet Transfer.', 'buddyx-child'), $sender_name);
        } else {
            $text = __('You received a Wallet Transfer.', 'buddyx-child');
        }

        if ($include_note && $details !== '' && stripos($details, 'Wallet funds received from ') !== 0) {
            $text .= ' ' . sprintf(__('Note: "%s"', 'buddyx-child'), wp_trim_words($details, 15));
        }

        return [
            'text'        => $text,
            'amount'      => $amount,
            'amount_text' => $amount_text,
            'currency'    => $currency,
        ];
    }
}

/**
 * Notify recipient (BuddyNext + BuddyPress + realtime bell/toast) when a Wallet Transfer credits their account.
 */
add_action('woo_wallet_transfer_amount_credited', static function ($credit_id, $to_user_id, $from_user_id) {
    $credit_id    = (int) $credit_id;
    $to_user_id   = (int) $to_user_id;
    $from_user_id = (int) $from_user_id;

    if ($credit_id <= 0 || $to_user_id <= 0 || $from_user_id <= 0 || $to_user_id === $from_user_id) {
        return;
    }

    $formatted = enishi_format_wallet_transfer_notif_text($credit_id, $from_user_id, $to_user_id, true);
    $notif_msg = $formatted['text'];
    $tx_url    = enishi_get_wallet_transactions_url();

    if (function_exists('buddynext_service')) {
        try {
            $notif_svc = buddynext_service('notifications');
            if (is_object($notif_svc) && method_exists($notif_svc, 'create')) {
                $notif_svc->create([
                    'recipient_id' => $to_user_id,
                    'actor_id'     => $from_user_id,
                    'sender_id'    => $from_user_id,
                    'type'         => 'wallet',
                    'object_type'  => 'wallet_transfer',
                    'object_id'    => $credit_id,
                    'data'         => [
                        'url'         => $tx_url,
                        'message'     => $notif_msg,
                        'amount'      => $formatted['amount'],
                        'amount_text' => $formatted['amount_text'],
                        'currency'    => $formatted['currency'],
                    ],
                    'url'          => $tx_url,
                    'title'        => __('Wallet Transfer Received', 'buddyx-child'),
                    'message'      => $notif_msg,
                    'body'         => $notif_msg,
                ]);
            }
        } catch (\Throwable $e) {
        }
    }

    if (function_exists('bp_is_active') && bp_is_active('notifications') && function_exists('bp_notifications_add_notification')) {
        bp_notifications_add_notification([
            'user_id'           => $to_user_id,
            'item_id'           => $credit_id,
            'secondary_item_id' => $from_user_id,
            'component_name'    => 'wallet',
            'component_action'  => 'wallet_transfer_received',
            'date_notified'     => function_exists('bp_core_current_time') ? bp_core_current_time() : current_time('mysql'),
            'is_new'            => 1,
            'allow_duplicate'   => true,
        ]);
    }

    if (function_exists('pt_flush_all_notif_caches')) {
        pt_flush_all_notif_caches($to_user_id);
    }
}, 10, 3);

/**
 * Record sender transfer details so the sender gets a clear confirmation toast & enriched notice after redirect.
 */
add_action('woo_wallet_transfer_amount_debited', static function ($debit_id, $from_user_id, $to_user_id) {
    $debit_id     = (int) $debit_id;
    $from_user_id = (int) $from_user_id;
    $to_user_id   = (int) $to_user_id;

    if ($from_user_id <= 0 || $to_user_id <= 0) {
        return;
    }

    $txn      = ($debit_id > 0 && function_exists('get_wallet_transaction')) ? get_wallet_transaction($debit_id) : null;
    $currency = $txn && !empty($txn->currency) ? (string) $txn->currency : '';

    // Prefer the net transferred amount entered by the user when available, else debit ledger amount.
    $amount = 0.0;
    if (isset($_POST['woo_wallet_transfer_amount']) && is_numeric($_POST['woo_wallet_transfer_amount'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $amount = (float) sanitize_text_field(wp_unslash($_POST['woo_wallet_transfer_amount'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    } elseif ($txn && isset($txn->amount)) {
        $amount = (float) $txn->amount;
    }

    $amount_text    = $amount > 0 ? enishi_format_wallet_amount_plain($amount, $currency, $from_user_id) : '';
    $recipient_user = get_userdata($to_user_id);
    $recipient_name = $recipient_user ? ($recipient_user->display_name ?: $recipient_user->user_login) : ('User #' . $to_user_id);

    $payload = [
        'amount_text'    => $amount_text,
        'recipient_name' => $recipient_name,
        'tx_url'         => enishi_get_wallet_transactions_url(),
    ];

    $GLOBALS['pt_last_wallet_transfer'] = $payload;
    set_transient('pt_wallet_transfer_toast_' . $from_user_id, $payload, 90);
}, 10, 3);

/**
 * Enrich TeraWallet's "Amount transferred successfully!" notice with amount & recipient.
 */
add_filter('woocommerce_add_success', static function ($message) {
    $info = $GLOBALS['pt_last_wallet_transfer'] ?? null;
    if (!is_array($info) || strpos((string) $message, 'Amount transferred successfully') === false) {
        return $message;
    }

    if (!empty($info['amount_text']) && !empty($info['recipient_name'])) {
        return sprintf(
            /* translators: 1: amount, 2: recipient name */
            __('Amount transferred successfully! Sent %1$s to %2$s.', 'buddyx-child'),
            esc_html($info['amount_text']),
            esc_html($info['recipient_name'])
        );
    }

    return $message;
}, 20);

/**
 * Display a floating confirmation toast to the sender right after Wallet Transfer redirect.
 */
add_action('wp_footer', static function () {
    if (!is_user_logged_in()) {
        return;
    }

    $user_id = get_current_user_id();
    $key     = 'pt_wallet_transfer_toast_' . $user_id;
    $payload = get_transient($key);
    if (!is_array($payload)) {
        return;
    }

    delete_transient($key);

    $amount_text    = (string) ($payload['amount_text'] ?? '');
    $recipient_name = (string) ($payload['recipient_name'] ?? '');
    $tx_url         = !empty($payload['tx_url']) ? (string) $payload['tx_url'] : enishi_get_wallet_transactions_url();

    $msg = ($amount_text !== '' && $recipient_name !== '')
        ? sprintf(__('Successfully transferred %1$s to %2$s.', 'buddyx-child'), $amount_text, $recipient_name)
        : __('Wallet transfer completed successfully!', 'buddyx-child');
    ?>
    <div id="pt-wallet-transfer-toast" role="status" aria-live="polite" style="position:fixed;bottom:24px;right:24px;z-index:999999;max-width:390px;background:#0f172a;color:#ffffff;padding:15px 18px;border-radius:14px;border:1px solid rgba(52,211,153,0.35);box-shadow:0 16px 36px rgba(15,23,42,0.32);display:flex;align-items:flex-start;gap:12px;font-family:Poppins,sans-serif;transition:opacity 0.3s ease,transform 0.3s ease;">
        <span style="width:32px;height:32px;border-radius:9px;background:rgba(16,185,129,0.18);color:#34d399;display:inline-flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0;" aria-hidden="true">&#10003;</span>
        <div style="flex:1;min-width:0;">
            <strong style="display:block;font-size:13.5px;font-weight:700;color:#34d399;margin-bottom:3px;"><?php esc_html_e('Transfer Successful', 'buddyx-child'); ?></strong>
            <div style="font-size:13px;line-height:1.45;color:#f1f5f9;word-break:break-word;"><?php echo esc_html($msg); ?></div>
            <div style="margin-top:8px;">
                <a href="<?php echo esc_url($tx_url); ?>" style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:7px;background:rgba(255,255,255,0.1);color:#ffffff;font-size:12px;font-weight:600;text-decoration:none;">
                    <?php esc_html_e('View My Wallet', 'buddyx-child'); ?> &rarr;
                </a>
            </div>
        </div>
        <button type="button" onclick="this.parentElement.remove();" aria-label="<?php esc_attr_e('Close', 'buddyx-child'); ?>" style="background:transparent;border:0;color:#94a3b8;font-size:18px;line-height:1;padding:0 2px;cursor:pointer;flex-shrink:0;">&times;</button>
    </div>
    <script>
    (function () {
        var el = document.getElementById('pt-wallet-transfer-toast');
        if (!el) return;
        setTimeout(function () {
            el.style.opacity = '0';
            el.style.transform = 'translateY(14px)';
            setTimeout(function () {
                if (el && el.parentNode) el.parentNode.removeChild(el);
            }, 320);
        }, 7000);
    })();
    </script>
    <?php
}, 95);

/**
 * Force wallet transfer notifications on-site in BuddyNext.
 */
add_filter('buddynext_notification_force_on_site', static function ($force, $recipient_id, $type, $payload) {
    $obj_type = is_array($payload) && !empty($payload['object_type']) ? (string) $payload['object_type'] : '';
    if ($type === 'wallet' || $obj_type === 'wallet_transfer') {
        return true;
    }
    return $force;
}, 10, 4);

/**
 * BuddyNext notification URL, message, meta & row formatting for wallet transfers.
 */
add_filter('buddynext_notification_url', static function ($url, $type, $actor_id, $object_id, $data) {
    $raw     = is_string($data) ? (json_decode($data, true) ?: []) : (is_array($data) ? $data : []);
    $raw_url = !empty($raw['url']) ? (string) $raw['url'] : '';
    $raw_msg = !empty($raw['message']) ? (string) $raw['message'] : '';
    if ($type === 'wallet' || ($raw_url !== '' && strpos($raw_url, 'my-wallet') !== false) || ($raw_msg !== '' && stripos($raw_msg, 'Wallet Transfer') !== false)) {
        return enishi_get_terawallet_url();
    }
    return $url;
}, 20, 5);

add_filter('buddynext_notification_message', static function ($message, $type, $actor_name, $object_id, $data) {
    if ($type === 'wallet') {
        $raw = is_string($data) ? (json_decode($data, true) ?: []) : (is_array($data) ? $data : []);
        if (!empty($raw['message'])) {
            return (string) $raw['message'];
        }
        return !empty($actor_name)
            ? sprintf(__('%s sent you funds via Wallet Transfer.', 'buddyx-child'), $actor_name)
            : __('You received a Wallet Transfer.', 'buddyx-child');
    }
    return $message;
}, 15, 5);

add_filter('buddynext_notification_meta', static function ($meta, $type) {
    if ($type === 'wallet') {
        return [
            'icon'  => 'wallet',
            'tone'  => 'success',
            'label' => __('Wallet', 'buddyx-child'),
        ];
    }
    return $meta;
}, 15, 2);

add_filter('buddynext_part_notification_row_args', static function ($args) {
    if (!isset($args['notif_row']) || !is_object($args['notif_row'])) {
        return $args;
    }

    $row      = $args['notif_row'];
    $type     = !empty($row->type) ? (string) $row->type : '';
    $obj_type = !empty($row->object_type) ? (string) $row->object_type : '';

    $raw_data = [];
    if (!empty($row->data)) {
        $raw_data = is_string($row->data) ? (json_decode($row->data, true) ?: []) : (array) $row->data;
    }

    $raw_url = !empty($raw_data['url']) ? (string) $raw_data['url'] : '';
    $raw_msg = !empty($raw_data['message']) ? (string) $raw_data['message'] : '';
    $is_wallet = ($type === 'wallet' || $obj_type === 'wallet_transfer' || ($raw_url !== '' && strpos($raw_url, 'my-wallet') !== false) || ($raw_msg !== '' && stripos($raw_msg, 'Wallet Transfer') !== false));

    if (!$is_wallet) {
        return $args;
    }

    if (!isset($args['payload']) || !is_array($args['payload'])) {
        $args['payload'] = [];
    }

    $args['payload']['url']   = enishi_get_terawallet_url();
    $args['payload']['label'] = __('Wallet', 'buddyx-child');
    $args['payload']['icon']  = 'wallet';
    $args['payload']['tone']  = 'success';

    if ($raw_msg !== '') {
        $args['payload']['message'] = $raw_msg;
    } elseif (empty($args['payload']['message'])) {
        $args['payload']['message'] = __('You received a Wallet Transfer.', 'buddyx-child');
    }

    return $args;
}, 25, 1);

/**
 * Register 'wallet' component and format BuddyPress notifications for wallet transfers.
 */
add_filter('bp_notifications_get_registered_components', static function ($components) {
    if (!is_array($components)) {
        $components = [];
    }
    if (!in_array('wallet', $components, true)) {
        $components[] = 'wallet';
    }
    return $components;
});

add_filter('bp_notifications_get_notifications_for_user', static function ($action, $item_id, $secondary_item_id, $total_items, $format = 'string', $component_action_name = '', $component_name = '', $id = 0) {
    $action_name = !empty($component_action_name) ? $component_action_name : $action;
    if ($action_name !== 'wallet_transfer_received' && $component_name !== 'wallet') {
        return $action;
    }

    $tx_url = enishi_get_wallet_transactions_url();
    $count  = !empty($total_items) ? (int) $total_items : 1;

    if ($count > 1) {
        $text = sprintf(__('You received %d new wallet transfers.', 'buddyx-child'), $count);
    } else {
        $formatted = enishi_format_wallet_transfer_notif_text($item_id, $secondary_item_id);
        $text      = $formatted['text'];
    }

    if ($format === 'string') {
        return '<a href="' . esc_url($tx_url) . '">' . esc_html($text) . '</a>';
    }

    return [
        'text' => esc_html($text),
        'link' => esc_url($tx_url),
    ];
}, 10, 8);

add_filter('bp_get_the_notification_description', static function ($description, $notification) {
    if (!is_object($notification) || (($notification->component_name ?? '') !== 'wallet' && ($notification->component_action ?? '') !== 'wallet_transfer_received')) {
        return $description;
    }

    $tx_url    = enishi_get_wallet_transactions_url();
    $formatted = enishi_format_wallet_transfer_notif_text(
        (int) ($notification->item_id ?? 0),
        (int) ($notification->secondary_item_id ?? 0),
        (int) ($notification->user_id ?? 0)
    );

    return '<a href="' . esc_url($tx_url) . '">' . esc_html($formatted['text']) . '</a>';
}, 15, 2);
