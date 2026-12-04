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
