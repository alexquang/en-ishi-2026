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

if (!function_exists('enishi_ensure_single_wc_page')) {
    /**
     * Ensure a single WooCommerce utility page (Cart or Checkout) exists, is published,
     * does not collide with Paid Memberships Pro pages, and is saved in WP options.
     *
     * @param string $option_key    WooCommerce option name (e.g. 'woocommerce_checkout_page_id').
     * @param string $shortcode_tag Classic shortcode tag (e.g. 'woocommerce_checkout').
     * @param string $block_marker  Block comment marker (e.g. 'wp:woocommerce/checkout').
     * @param string $default_slug  Preferred page slug (e.g. 'checkout').
     * @param string $fallback_slug Conflict-free page slug (e.g. 'wc-checkout').
     * @param string $page_title    Page title when creating a new page.
     * @param bool   $created_flag  Passed by reference; set true if a new page was inserted.
     * @return int Page ID (> 0 on success).
     */
    function enishi_ensure_single_wc_page($option_key, $shortcode_tag, $block_marker, $default_slug, $fallback_slug, $page_title, &$created_flag)
    {
        global $wpdb;

        $pmpro_ids = [];
        if (function_exists('pmpro_getOption')) {
            $pmpro_ids = array_filter(array_map('intval', [
                pmpro_getOption('checkout_page_id'),
                pmpro_getOption('account_page_id'),
                pmpro_getOption('levels_page_id'),
                pmpro_getOption('confirmation_page_id'),
                pmpro_getOption('invoice_page_id'),
                pmpro_getOption('billing_page_id'),
                pmpro_getOption('cancel_page_id'),
            ]));
        }

        $is_pmpro_post = static function ($post) use ($pmpro_ids) {
            if (!($post instanceof WP_Post)) {
                return false;
            }
            if (in_array((int) $post->ID, $pmpro_ids, true)) {
                return true;
            }
            return strpos((string) $post->post_content, '[pmpro_') !== false;
        };

        $has_wc_content = static function ($content) use ($shortcode_tag, $block_marker) {
            $content = (string) $content;
            return strpos($content, '[' . $shortcode_tag) !== false
                || strpos($content, $block_marker) !== false;
        };

        $shortcode_content = '<!-- wp:shortcode -->[' . $shortcode_tag . ']<!-- /wp:shortcode -->';

        // 1. Fast path: verify currently configured option ID.
        $current_id = (int) get_option($option_key, 0);
        if ($current_id > 0) {
            $post = get_post($current_id);
            if ($post instanceof WP_Post && $post->post_type === 'page' && !$is_pmpro_post($post)) {
                if ($post->post_status === 'publish' && $has_wc_content($post->post_content)) {
                    return $current_id;
                }
                if ($post->post_status === 'publish' && trim((string) $post->post_content) === '') {
                    wp_update_post([
                        'ID'           => $current_id,
                        'post_content' => $shortcode_content,
                    ]);
                    return $current_id;
                }
                if ($post->post_status !== 'publish' && $has_wc_content($post->post_content)) {
                    wp_update_post([
                        'ID'          => $current_id,
                        'post_status' => 'publish',
                    ]);
                    $created_flag = true;
                    return $current_id;
                }
            }
        }

        // 2. Search existing published pages containing the WooCommerce shortcode or block.
        if ($wpdb) {
            $candidates = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT ID, post_content, post_status FROM {$wpdb->posts}
                     WHERE post_type = 'page'
                       AND post_status IN ('publish', 'draft', 'private', 'trash')
                       AND (post_content LIKE %s OR post_content LIKE %s)
                     ORDER BY FIELD(post_status, 'publish', 'private', 'draft', 'trash'), ID ASC
                     LIMIT 5",
                    '%[' . $wpdb->esc_like($shortcode_tag) . '%',
                    '%' . $wpdb->esc_like($block_marker) . '%'
                )
            );

            if (!empty($candidates)) {
                foreach ($candidates as $cand) {
                    $cand_post = get_post((int) $cand->ID);
                    if ($cand_post instanceof WP_Post && !$is_pmpro_post($cand_post)) {
                        if ($cand_post->post_status !== 'publish') {
                            wp_update_post([
                                'ID'          => $cand_post->ID,
                                'post_status' => 'publish',
                            ]);
                            $created_flag = true;
                        }
                        update_option($option_key, (int) $cand_post->ID);
                        return (int) $cand_post->ID;
                    }
                }
            }
        }

        // 3. Create a new dedicated WooCommerce page with conflict-free slug.
        $existing_by_slug = get_page_by_path($default_slug, OBJECT, 'page');
        $chosen_slug      = ($existing_by_slug instanceof WP_Post) ? $fallback_slug : $default_slug;

        $new_id = wp_insert_post([
            'post_status'    => 'publish',
            'post_type'      => 'page',
            'post_author'    => get_current_user_id() ?: 1,
            'post_name'      => $chosen_slug,
            'post_title'     => $page_title,
            'post_content'   => $shortcode_content,
            'comment_status' => 'closed',
            'ping_status'    => 'closed',
        ], true);

        if (!is_wp_error($new_id) && (int) $new_id > 0) {
            update_option($option_key, (int) $new_id);
            $created_flag = true;
            return (int) $new_id;
        }

        return 0;
    }
}

if (!function_exists('enishi_ensure_woocommerce_cart_checkout_pages')) {
    /**
     * Automatically ensure WooCommerce Cart and Checkout pages exist and are configured.
     *
     * @return array{cart_id:int, checkout_id:int}
     */
    function enishi_ensure_woocommerce_cart_checkout_pages()
    {
        if (!class_exists('WooCommerce')) {
            return ['cart_id' => 0, 'checkout_id' => 0];
        }

        $created = false;

        $cart_id = enishi_ensure_single_wc_page(
            'woocommerce_cart_page_id',
            'woocommerce_cart',
            'wp:woocommerce/cart',
            'cart',
            'wc-cart',
            __('Cart', 'buddyx-child'),
            $created
        );

        $checkout_id = enishi_ensure_single_wc_page(
            'woocommerce_checkout_page_id',
            'woocommerce_checkout',
            'wp:woocommerce/checkout',
            'checkout',
            'wc-checkout',
            __('Checkout', 'buddyx-child'),
            $created
        );

        if ($created) {
            flush_rewrite_rules(false);
        }

        return [
            'cart_id'     => $cart_id,
            'checkout_id' => $checkout_id,
        ];
    }
}

// Always disable WooCommerce Coming Soon mode so /checkout/ and /cart/ work for TeraWallet top-up.
add_filter('pre_option_woocommerce_coming_soon', static function () {
    return 'no';
}, 99);

if (!function_exists('enishi_sync_woocommerce_wallet_payment_setup')) {
    /**
     * Align WooCommerce currency and Stripe payment gateway credentials with the website's
     * active Paid Memberships Pro payment setup so TeraWallet deposits work out of the box.
     */
    function enishi_sync_woocommerce_wallet_payment_setup()
    {
        if (!class_exists('WooCommerce')) {
            return;
        }

        // 0. Ensure WooCommerce Coming Soon mode is disabled in DB so store/checkout pages are live.
        if (get_option('woocommerce_coming_soon', 'no') !== 'no') {
            update_option('woocommerce_coming_soon', 'no');
        }
        if (get_option('woocommerce_store_pages_only', 'no') !== 'no') {
            update_option('woocommerce_store_pages_only', 'no');
        }

        // 1. Keep WooCommerce currency & decimals aligned with the site's primary PMPro currency (default USD).
        $site_currency = strtoupper(trim((string) get_option('pmpro_currency', 'USD')));
        if ($site_currency === '') {
            $site_currency = 'USD';
        }

        $zero_decimal_currencies = [
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
            'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
        ];
        $expected_decimals = in_array($site_currency, $zero_decimal_currencies, true) ? '0' : '2';

        $current_wc_currency = strtoupper(trim((string) get_option('woocommerce_currency', '')));
        if ($current_wc_currency !== $site_currency) {
            update_option('woocommerce_currency', $site_currency);
            update_option('woocommerce_price_num_decimals', $expected_decimals);
        } elseif ((string) get_option('woocommerce_price_num_decimals', '2') !== $expected_decimals && $expected_decimals === '2') {
            update_option('woocommerce_price_num_decimals', '2');
        }

        // 2. Sync Stripe API / Connect keys from Paid Memberships Pro into WooCommerce Stripe Gateway when needed.
        $stripe_plugin_file = 'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php';
        $has_stripe_plugin  = class_exists('WC_Stripe')
            || defined('WC_STRIPE_VERSION')
            || file_exists(WP_PLUGIN_DIR . '/' . $stripe_plugin_file);

        if (!$has_stripe_plugin) {
            return;
        }

        // Auto-activate WooCommerce Stripe Gateway plugin if installed but inactive.
        if (!class_exists('WC_Stripe') && !defined('WC_STRIPE_VERSION') && file_exists(WP_PLUGIN_DIR . '/' . $stripe_plugin_file)) {
            if (!function_exists('is_plugin_active')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            if (function_exists('is_plugin_active') && !is_plugin_active($stripe_plugin_file) && function_exists('activate_plugin')) {
                activate_plugin($stripe_plugin_file, '', false, true);
            }
        }

        $wc_stripe = get_option('woocommerce_stripe_settings', []);
        if (!is_array($wc_stripe)) {
            $wc_stripe = [];
        }

        // 2a. Central merchant Stripe account (all wallet deposits are collected here, then
        // TeraWallet credits the depositing user's balance when the order is paid).
        // Keys come from constants / env (wp-config-local.php) and are NEVER committed to git.
        $central_pub = defined('ENISHI_STRIPE_PUBLISHABLE_KEY') ? ENISHI_STRIPE_PUBLISHABLE_KEY : (string) getenv('ENISHI_STRIPE_PUBLISHABLE_KEY');
        $central_sec = defined('ENISHI_STRIPE_SECRET_KEY') ? ENISHI_STRIPE_SECRET_KEY : (string) getenv('ENISHI_STRIPE_SECRET_KEY');
        $central_pub = trim((string) $central_pub);
        $central_sec = trim((string) $central_sec);
        if ($central_pub !== '' && $central_sec !== '') {
            $is_live_key = (bool) preg_match('/^pk_live_/', $central_pub) && (bool) preg_match('/^[rs]k_live_/', $central_sec);
            $is_test_key = (bool) preg_match('/^pk_test_/', $central_pub) && (bool) preg_match('/^[rs]k_test_/', $central_sec);
            if ($is_live_key || $is_test_key) {
                $desired = $wc_stripe;
                $desired['enabled']  = 'yes';
                $desired['testmode'] = $is_live_key ? 'no' : 'yes';
                if ($is_live_key) {
                    $desired['publishable_key'] = $central_pub;
                    $desired['secret_key']      = $central_sec;
                } else {
                    $desired['test_publishable_key'] = $central_pub;
                    $desired['test_secret_key']      = $central_sec;
                }
                $desired['capture']     = 'yes';
                $desired['pmc_enabled'] = 'no';
                $desired['title']       = !empty($desired['title']) ? $desired['title'] : __('Credit / Debit Card', 'buddyx-child');
                $desired['upe_checkout_experience_enabled']           = 'yes';
                $desired['upe_checkout_experience_accepted_payments'] = ['card'];
                if ($desired !== $wc_stripe) {
                    update_option('woocommerce_stripe_settings', $desired);
                }
                return;
            }
        }

        $is_valid_test_pair = static function ($pub, $sec) {
            return is_string($pub) && is_string($sec)
                && (bool) preg_match('/^pk_test_/', trim($pub))
                && (bool) preg_match('/^[rs]k_test_/', trim($sec));
        };

        $is_valid_live_pair = static function ($pub, $sec) {
            return is_string($pub) && is_string($sec)
                && (bool) preg_match('/^pk_live_/', trim($pub))
                && (bool) preg_match('/^[rs]k_live_/', trim($sec));
        };

        $host_name       = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $is_dev_env      = (strpos($host_name, 'dev.') === 0 || strpos($host_name, 'staging.') === 0 || $host_name === 'localhost' || $host_name === '127.0.0.1');
        $wc_testmode     = ('yes' === ($wc_stripe['testmode'] ?? 'yes'));
        $wc_has_test     = $is_valid_test_pair($wc_stripe['test_publishable_key'] ?? '', $wc_stripe['test_secret_key'] ?? '');
        $wc_has_live     = $is_valid_live_pair($wc_stripe['publishable_key'] ?? '', $wc_stripe['secret_key'] ?? '');
        $wc_active_ready = ('yes' === ($wc_stripe['enabled'] ?? 'no'))
            && ($wc_testmode ? $wc_has_test : ($wc_has_live && !$is_dev_env));

        if ($wc_active_ready) {
            // Ensure UPE card method is not accidentally empty/blocked by PMC sync on restricted keys.
            $needs_upe_fix = false;
            if (empty($wc_stripe['upe_checkout_experience_accepted_payments']) || !is_array($wc_stripe['upe_checkout_experience_accepted_payments'])) {
                $wc_stripe['upe_checkout_experience_accepted_payments'] = ['card'];
                $needs_upe_fix = true;
            }
            if (!isset($wc_stripe['pmc_enabled'])) {
                $wc_stripe['pmc_enabled'] = 'no';
                $needs_upe_fix = true;
            }
            if ($needs_upe_fix) {
                update_option('woocommerce_stripe_settings', $wc_stripe);
            }
            return;
        }

        // Gather candidate Stripe key pairs from Paid Memberships Pro (API keys + Stripe Connect live/sandbox).
        $pmpro_candidates = [
            [
                trim((string) get_option('pmpro_stripe_publishablekey', '')),
                trim((string) get_option('pmpro_stripe_secretkey', '')),
            ],
            [
                trim((string) get_option('pmpro_live_stripe_connect_publishablekey', '')),
                trim((string) get_option('pmpro_live_stripe_connect_secretkey', '')),
            ],
            [
                trim((string) get_option('pmpro_sandbox_stripe_connect_publishablekey', '')),
                trim((string) get_option('pmpro_sandbox_stripe_connect_secretkey', '')),
            ],
        ];

        $found_test = $wc_has_test ? [trim((string) $wc_stripe['test_publishable_key']), trim((string) $wc_stripe['test_secret_key'])] : null;
        $found_live = $wc_has_live ? [trim((string) $wc_stripe['publishable_key']), trim((string) $wc_stripe['secret_key'])] : null;

        foreach ($pmpro_candidates as $pair) {
            [$pub, $sec] = $pair;
            if (!$found_test && $is_valid_test_pair($pub, $sec)) {
                $found_test = [$pub, $sec];
            }
            if (!$found_live && $is_valid_live_pair($pub, $sec)) {
                $found_live = [$pub, $sec];
            }
        }

        if (!$found_test && !$found_live) {
            return;
        }

        $pmpro_env = (string) get_option('pmpro_gateway_environment', 'sandbox');
        $use_live  = (!$is_dev_env && $found_live !== null && is_ssl() && ($pmpro_env === 'live' || $found_test === null));

        $wc_stripe['enabled']     = 'yes';
        $wc_stripe['testmode']    = $use_live ? 'no' : 'yes';
        $wc_stripe['title']       = !empty($wc_stripe['title']) ? $wc_stripe['title'] : __('Credit / Debit Card', 'buddyx-child');
        $wc_stripe['description'] = !empty($wc_stripe['description']) ? $wc_stripe['description'] : __('Pay securely using your credit or debit card.', 'buddyx-child');
        $wc_stripe['capture']     = 'yes';
        $wc_stripe['pmc_enabled'] = 'no';
        $wc_stripe['express_checkout'] = 'no';
        $wc_stripe['saved_cards']      = 'yes';
        $wc_stripe['upe_checkout_experience_enabled']           = 'yes';
        $wc_stripe['upe_checkout_experience_accepted_payments'] = ['card'];

        if ($found_test !== null) {
            $wc_stripe['test_publishable_key'] = $found_test[0];
            $wc_stripe['test_secret_key']      = $found_test[1];
        }
        if ($found_live !== null) {
            $wc_stripe['publishable_key'] = $found_live[0];
            $wc_stripe['secret_key']      = $found_live[1];
        }

        update_option('woocommerce_stripe_settings', $wc_stripe);
    }
}

add_action('init', static function () {
    if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
        return;
    }
    enishi_sync_woocommerce_wallet_payment_setup();
}, 4);

add_action('init', static function () {
    if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
        return;
    }
    enishi_ensure_woocommerce_cart_checkout_pages();
}, 8);

/**
 * Add body class on WooCommerce My Account / TeraWallet / Checkout pages for consistent layout.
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

    $is_wc_flow = (function_exists('is_checkout') && is_checkout())
        || (function_exists('is_cart') && is_cart());
    if ($is_wc_flow) {
        $classes[] = 'enishi-wc-checkout-page';
    }

    return array_values(array_unique($classes));
});

/**
 * Enqueue TeraWallet & Checkout layout stylesheet.
 */
add_action('wp_enqueue_scripts', static function () {
    $css_path = get_stylesheet_directory() . '/assets-enishi/css/pt-wallet.css';
    if (!file_exists($css_path)) {
        return;
    }

    $should_load = is_page('my-wallet')
        || (function_exists('is_account_page') && is_account_page())
        || (function_exists('is_checkout') && is_checkout())
        || (function_exists('is_cart') && is_cart());

    if ($should_load) {
        wp_enqueue_style(
            'pt-wallet-style',
            get_stylesheet_directory_uri() . '/assets-enishi/css/pt-wallet.css',
            ['buddyx-child-style'],
            filemtime($css_path)
        );
    }
}, 30);

/**
 * Streamline Checkout fields for digital TeraWallet top-up orders (pre-fill user name/email, skip physical street address).
 */
add_filter('woocommerce_checkout_fields', static function ($fields) {
    if (!function_exists('is_wallet_rechargeable_cart') || !is_wallet_rechargeable_cart()) {
        return $fields;
    }

    $remove_billing = [
        'billing_company',
        'billing_address_1',
        'billing_address_2',
        'billing_city',
        'billing_postcode',
        'billing_state',
        'billing_phone',
    ];
    foreach ($remove_billing as $key) {
        unset($fields['billing'][$key]);
    }

    if (isset($fields['billing']['billing_country'])) {
        $fields['billing']['billing_country']['required'] = false;
    }

    unset($fields['order']['order_comments']);

    return $fields;
}, 20);

add_filter('woocommerce_checkout_get_value', static function ($value, $input) {
    if ($value !== null && $value !== '') {
        return $value;
    }
    if (!is_user_logged_in() || !function_exists('is_wallet_rechargeable_cart') || !is_wallet_rechargeable_cart()) {
        return $value;
    }

    $user = wp_get_current_user();
    if (!($user instanceof WP_User) || !$user->ID) {
        return $value;
    }

    switch ($input) {
        case 'billing_first_name':
            $first = trim((string) $user->first_name);
            if ($first !== '') {
                return $first;
            }
            $parts = preg_split('/\s+/', trim((string) ($user->display_name ?: $user->user_login)));
            return !empty($parts[0]) ? $parts[0] : $user->user_login;

        case 'billing_last_name':
            $last = trim((string) $user->last_name);
            if ($last !== '') {
                return $last;
            }
            $parts = preg_split('/\s+/', trim((string) ($user->display_name ?: '')));
            return (is_array($parts) && count($parts) > 1) ? implode(' ', array_slice($parts, 1)) : 'Member';

        case 'billing_email':
            return (string) $user->user_email;

        case 'billing_country':
            $base_country = (function_exists('WC') && WC()->countries) ? (string) WC()->countries->get_base_country() : '';
            return $base_country !== '' ? $base_country : 'US';
    }

    return $value;
}, 10, 2);

/**
 * Treat TeraWallet top-up orders as purely digital so completed online payments settle & credit immediately.
 */
add_filter('woocommerce_order_item_needs_processing', static function ($needs_processing, $product) {
    if ($product instanceof WC_Product && function_exists('get_wallet_rechargeable_product')) {
        $wallet_product = get_wallet_rechargeable_product();
        if ($wallet_product instanceof WC_Product && (int) $wallet_product->get_id() === (int) $product->get_id()) {
            return false;
        }
    }
    return $needs_processing;
}, 10, 2);

add_filter('woocommerce_payment_complete_order_status', static function ($status, $order_id, $order = null) {
    if (!$order && $order_id && function_exists('wc_get_order')) {
        $order = wc_get_order($order_id);
    }
    if ($order && function_exists('is_wallet_rechargeable_order') && is_wallet_rechargeable_order($order)) {
        return 'completed';
    }
    return $status;
}, 20, 3);

add_filter('woocommerce_order_button_text', static function ($button_text) {
    if (function_exists('is_wallet_rechargeable_cart') && is_wallet_rechargeable_cart()) {
        return __('Complete Deposit', 'buddyx-child');
    }
    return $button_text;
});

/**
 * Show a "Back to My Wallet" link and Wallet Deposit Summary card on Wallet Topup Checkout and Order Received screens.
 */
add_action('woocommerce_before_checkout_form', static function () {
    if (!function_exists('is_wallet_rechargeable_cart') || !is_wallet_rechargeable_cart()) {
        return;
    }
    $wallet_url      = add_query_arg('wallet_action', 'add', enishi_get_terawallet_url());
    $user_id         = get_current_user_id();
    $current_balance = ($user_id > 0 && function_exists('woo_wallet')) ? (float) woo_wallet()->wallet->get_wallet_balance($user_id, 'edit') : 0.0;
    $deposit_amount  = (function_exists('WC') && WC()->cart) ? (float) WC()->cart->get_subtotal() : 0.0;
    $after_balance   = $current_balance + max(0.0, $deposit_amount);
    $price_args      = function_exists('woo_wallet_wc_price_args') ? woo_wallet_wc_price_args($user_id) : [];
    ?>
    <div class="enishi-wallet-checkout-back" style="margin-bottom:14px;">
        <a href="<?php echo esc_url($wallet_url); ?>" style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;font-weight:600;color:#012068;text-decoration:none;">
            &larr; <?php esc_html_e('Back to My Wallet', 'buddyx-child'); ?>
        </a>
    </div>
    <?php if ($deposit_amount > 0 && function_exists('wc_price')) : ?>
        <div class="enishi-wallet-deposit-summary">
            <div class="enishi-wallet-deposit-summary__item">
                <span class="enishi-wallet-deposit-summary__label"><?php esc_html_e('Current Balance', 'buddyx-child'); ?></span>
                <strong class="enishi-wallet-deposit-summary__val"><?php echo wp_kses_post(wc_price($current_balance, $price_args)); ?></strong>
            </div>
            <div class="enishi-wallet-deposit-summary__item is-highlight">
                <span class="enishi-wallet-deposit-summary__label"><?php esc_html_e('Deposit Amount', 'buddyx-child'); ?></span>
                <strong class="enishi-wallet-deposit-summary__val">+<?php echo wp_kses_post(wc_price($deposit_amount, $price_args)); ?></strong>
            </div>
            <div class="enishi-wallet-deposit-summary__item">
                <span class="enishi-wallet-deposit-summary__label"><?php esc_html_e('Balance After Deposit', 'buddyx-child'); ?></span>
                <strong class="enishi-wallet-deposit-summary__val"><?php echo wp_kses_post(wc_price($after_balance, $price_args)); ?></strong>
            </div>
        </div>
    <?php endif; ?>
    <?php
}, 5);

add_action('woocommerce_thankyou', static function ($order_id) {
    if (!$order_id || !function_exists('wc_get_order') || !function_exists('is_wallet_rechargeable_order')) {
        return;
    }
    $order = wc_get_order($order_id);
    if (!$order || !is_wallet_rechargeable_order($order)) {
        return;
    }
    $wallet_url  = enishi_get_terawallet_url();
    $is_credited = (bool) $order->get_meta('_wc_wallet_purchase_credited', true);
    $user_id     = (int) $order->get_customer_id();
    $balance_str = ($user_id > 0 && function_exists('woo_wallet')) ? woo_wallet()->wallet->get_wallet_balance($user_id) : '';
    ?>
    <div class="enishi-wallet-thankyou-card">
        <div class="enishi-wallet-thankyou-card__info">
            <span class="enishi-wallet-thankyou-card__badge <?php echo $is_credited ? 'is-credited' : 'is-pending'; ?>">
                <?php echo $is_credited ? esc_html__('Credited to Wallet', 'buddyx-child') : esc_html__('Awaiting Verification', 'buddyx-child'); ?>
            </span>
            <?php if ($balance_str !== '') : ?>
                <div class="enishi-wallet-thankyou-card__balance">
                    <?php esc_html_e('Updated Wallet Balance:', 'buddyx-child'); ?>
                    <strong><?php echo wp_kses_post($balance_str); ?></strong>
                </div>
            <?php endif; ?>
        </div>
        <a href="<?php echo esc_url($wallet_url); ?>" class="enishi-wallet-thankyou-card__btn">
            &larr; <?php esc_html_e('Return to My Wallet', 'buddyx-child'); ?>
        </a>
    </div>
    <?php
}, 5);

add_filter('buddynext_client_nav_deny', static function ($deny) {
    if (!is_array($deny)) {
        $deny = [];
    }
    $deny['wc_checkout'] = ['/wc-checkout', '/wc-cart', '/cart', '/my-wallet'];
    return $deny;
});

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
 * Notify user (BuddyNext + BuddyPress + realtime toast) when a Wallet Deposit / Top-up purchase is credited.
 */
add_action('woo_wallet_credit_purchase_completed', static function ($transaction_id, $order) {
    $transaction_id = (int) $transaction_id;
    if ($transaction_id <= 0 || !($order instanceof WC_Order)) {
        return;
    }

    $user_id = (int) $order->get_customer_id();
    if ($user_id <= 0) {
        return;
    }

    $txn         = function_exists('get_wallet_transaction') ? get_wallet_transaction($transaction_id) : null;
    $amount      = ($txn && isset($txn->amount)) ? (float) $txn->amount : (float) $order->get_subtotal();
    $currency    = ($txn && !empty($txn->currency)) ? (string) $txn->currency : (string) $order->get_currency();
    $amount_text = $amount > 0 ? enishi_format_wallet_amount_plain($amount, $currency, $user_id) : '';
    $wallet_url  = enishi_get_terawallet_url();

    $new_balance_raw  = function_exists('woo_wallet') ? (float) woo_wallet()->wallet->get_wallet_balance($user_id, 'edit') : 0.0;
    $new_balance_text = $new_balance_raw > 0 ? enishi_format_wallet_amount_plain($new_balance_raw, $currency, $user_id) : '';

    if ($amount_text !== '' && $new_balance_text !== '') {
        $notif_msg = sprintf(
            /* translators: 1: credited deposit amount, 2: updated wallet balance */
            __('Your wallet deposit of %1$s has been credited. Updated balance: %2$s.', 'buddyx-child'),
            $amount_text,
            $new_balance_text
        );
    } elseif ($amount_text !== '') {
        $notif_msg = sprintf(__('Your wallet deposit of %s has been credited to your account.', 'buddyx-child'), $amount_text);
    } else {
        $notif_msg = __('Your wallet deposit has been credited to your account.', 'buddyx-child');
    }

    if (function_exists('buddynext_service')) {
        try {
            $notif_svc = buddynext_service('notifications');
            if (is_object($notif_svc) && method_exists($notif_svc, 'create')) {
                $notif_svc->create([
                    'recipient_id' => $user_id,
                    'actor_id'     => $user_id,
                    'sender_id'    => $user_id,
                    'type'         => 'wallet',
                    'object_type'  => 'wallet_topup',
                    'object_id'    => $transaction_id,
                    'data'         => [
                        'url'              => $wallet_url,
                        'message'          => $notif_msg,
                        'amount'           => $amount,
                        'amount_text'      => $amount_text,
                        'new_balance_text' => $new_balance_text,
                        'currency'         => $currency,
                    ],
                    'url'          => $wallet_url,
                    'title'        => __('Wallet Deposit Credited', 'buddyx-child'),
                    'message'      => $notif_msg,
                    'body'         => $notif_msg,
                ]);
            }
        } catch (\Throwable $e) {
        }
    }

    if (function_exists('bp_is_active') && bp_is_active('notifications') && function_exists('bp_notifications_add_notification')) {
        bp_notifications_add_notification([
            'user_id'           => $user_id,
            'item_id'           => $transaction_id,
            'secondary_item_id' => (int) $order->get_id(),
            'component_name'    => 'wallet',
            'component_action'  => 'wallet_topup_completed',
            'date_notified'     => function_exists('bp_core_current_time') ? bp_core_current_time() : current_time('mysql'),
            'is_new'            => 1,
            'allow_duplicate'   => true,
        ]);
    }

    if (function_exists('pt_flush_all_notif_caches')) {
        pt_flush_all_notif_caches($user_id);
    }

    set_transient('pt_wallet_topup_toast_' . $user_id, [
        'amount_text'      => $amount_text,
        'new_balance_text' => $new_balance_text,
        'tx_url'           => $wallet_url,
    ], 120);
}, 10, 2);

/**
 * Display a floating confirmation toast to the user right after Wallet Transfer or Wallet Deposit.
 */
add_action('wp_footer', static function () {
    if (!is_user_logged_in()) {
        return;
    }

    $user_id      = get_current_user_id();
    $topup_key    = 'pt_wallet_topup_toast_' . $user_id;
    $transfer_key = 'pt_wallet_transfer_toast_' . $user_id;

    $topup_payload    = get_transient($topup_key);
    $transfer_payload = is_array($topup_payload) ? null : get_transient($transfer_key);

    if (is_array($topup_payload)) {
        delete_transient($topup_key);
        $amount_text      = (string) ($topup_payload['amount_text'] ?? '');
        $new_balance_text = (string) ($topup_payload['new_balance_text'] ?? '');
        $tx_url           = !empty($topup_payload['tx_url']) ? (string) $topup_payload['tx_url'] : enishi_get_terawallet_url();
        $toast_title      = __('Deposit Successful', 'buddyx-child');
        if ($amount_text !== '' && $new_balance_text !== '') {
            $msg = sprintf(__('Added %1$s to your wallet. Current balance: %2$s.', 'buddyx-child'), $amount_text, $new_balance_text);
        } elseif ($amount_text !== '') {
            $msg = sprintf(__('Successfully deposited %s into your wallet.', 'buddyx-child'), $amount_text);
        } else {
            $msg = __('Your wallet deposit was credited successfully!', 'buddyx-child');
        }
    } elseif (is_array($transfer_payload)) {
        delete_transient($transfer_key);
        $amount_text    = (string) ($transfer_payload['amount_text'] ?? '');
        $recipient_name = (string) ($transfer_payload['recipient_name'] ?? '');
        $tx_url         = !empty($transfer_payload['tx_url']) ? (string) $transfer_payload['tx_url'] : enishi_get_wallet_transactions_url();
        $toast_title    = __('Transfer Successful', 'buddyx-child');
        $msg            = ($amount_text !== '' && $recipient_name !== '')
            ? sprintf(__('Successfully transferred %1$s to %2$s.', 'buddyx-child'), $amount_text, $recipient_name)
            : __('Wallet transfer completed successfully!', 'buddyx-child');
    } else {
        return;
    }
    ?>
    <div id="pt-wallet-transfer-toast" role="status" aria-live="polite" style="position:fixed;bottom:24px;right:24px;z-index:999999;max-width:390px;background:#0f172a;color:#ffffff;padding:15px 18px;border-radius:14px;border:1px solid rgba(52,211,153,0.35);box-shadow:0 16px 36px rgba(15,23,42,0.32);display:flex;align-items:flex-start;gap:12px;font-family:Poppins,sans-serif;transition:opacity 0.3s ease,transform 0.3s ease;">
        <span style="width:32px;height:32px;border-radius:9px;background:rgba(16,185,129,0.18);color:#34d399;display:inline-flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0;" aria-hidden="true">&#10003;</span>
        <div style="flex:1;min-width:0;">
            <strong style="display:block;font-size:13.5px;font-weight:700;color:#34d399;margin-bottom:3px;"><?php echo esc_html($toast_title); ?></strong>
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
    if ($type === 'wallet' || in_array($obj_type, ['wallet_transfer', 'wallet_topup'], true)) {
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
    $is_wallet = ($type === 'wallet' || in_array($obj_type, ['wallet_transfer', 'wallet_topup'], true) || ($raw_url !== '' && strpos($raw_url, 'my-wallet') !== false) || ($raw_msg !== '' && (stripos($raw_msg, 'Wallet Transfer') !== false || stripos($raw_msg, 'wallet deposit') !== false)));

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
    if (!in_array($action_name, ['wallet_transfer_received', 'wallet_topup_completed'], true) && $component_name !== 'wallet') {
        return $action;
    }

    $tx_url = enishi_get_wallet_transactions_url();
    $count  = !empty($total_items) ? (int) $total_items : 1;

    if ($action_name === 'wallet_topup_completed') {
        $txn      = ($item_id > 0 && function_exists('get_wallet_transaction')) ? get_wallet_transaction((int) $item_id) : null;
        $amt_text = ($txn && isset($txn->amount) && (float) $txn->amount > 0)
            ? enishi_format_wallet_amount_plain((float) $txn->amount, !empty($txn->currency) ? (string) $txn->currency : '', (int) ($txn->user_id ?? 0))
            : '';
        $text = $count > 1
            ? sprintf(__('You completed %d wallet deposits.', 'buddyx-child'), $count)
            : ($amt_text !== ''
                ? sprintf(__('Your wallet deposit of %s has been credited.', 'buddyx-child'), $amt_text)
                : __('Your wallet deposit has been credited.', 'buddyx-child'));
    } elseif ($count > 1) {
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
    $comp_name   = is_object($notification) ? (string) ($notification->component_name ?? '') : '';
    $comp_action = is_object($notification) ? (string) ($notification->component_action ?? '') : '';
    if (!is_object($notification) || ($comp_name !== 'wallet' && !in_array($comp_action, ['wallet_transfer_received', 'wallet_topup_completed'], true))) {
        return $description;
    }

    $tx_url = enishi_get_wallet_transactions_url();
    if ($comp_action === 'wallet_topup_completed') {
        $item_id  = (int) ($notification->item_id ?? 0);
        $txn      = ($item_id > 0 && function_exists('get_wallet_transaction')) ? get_wallet_transaction($item_id) : null;
        $amt_text = ($txn && isset($txn->amount) && (float) $txn->amount > 0)
            ? enishi_format_wallet_amount_plain((float) $txn->amount, !empty($txn->currency) ? (string) $txn->currency : '', (int) ($notification->user_id ?? 0))
            : '';
        $text = $amt_text !== ''
            ? sprintf(__('Your wallet deposit of %s has been credited.', 'buddyx-child'), $amt_text)
            : __('Your wallet deposit has been credited.', 'buddyx-child');
        return '<a href="' . esc_url($tx_url) . '">' . esc_html($text) . '</a>';
    }

    $formatted = enishi_format_wallet_transfer_notif_text(
        (int) ($notification->item_id ?? 0),
        (int) ($notification->secondary_item_id ?? 0),
        (int) ($notification->user_id ?? 0)
    );

    return '<a href="' . esc_url($tx_url) . '">' . esc_html($formatted['text']) . '</a>';
}, 15, 2);
