<?php
/**
 * Global error handling & unified /error/ page routing for BuddyX Child.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

if (!function_exists('enishi_get_current_request_path')) {
    /**
     * Return the normalized request path relative to the site home path.
     */
    function enishi_get_current_request_path()
    {
        $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '/';
        $req_path    = (string) wp_parse_url($request_uri, PHP_URL_PATH);
        $home_path   = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);

        $req_path  = trim($req_path, '/');
        $home_path = trim($home_path, '/');

        if ($home_path !== '' && strpos($req_path, $home_path) === 0) {
            $req_path = trim(substr($req_path, strlen($home_path)), '/');
        }

        return $req_path;
    }
}

if (!function_exists('enishi_is_error_page_request')) {
    /**
     * Check whether the current request is already targeting /error/.
     */
    function enishi_is_error_page_request()
    {
        return enishi_get_current_request_path() === 'error';
    }
}

if (!function_exists('enishi_is_error_redirect_eligible')) {
    /**
     * Determine whether an error on the current request should redirect to /error/.
     */
    function enishi_is_error_redirect_eligible()
    {
        if (enishi_is_error_page_request()) {
            return false;
        }

        if (
            (function_exists('is_admin') && is_admin())
            || (defined('DOING_AJAX') && DOING_AJAX)
            || (function_exists('wp_doing_ajax') && wp_doing_ajax())
            || (defined('DOING_CRON') && DOING_CRON)
            || (function_exists('wp_doing_cron') && wp_doing_cron())
            || (defined('REST_REQUEST') && REST_REQUEST)
            || (defined('WP_CLI') && WP_CLI)
            || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
            || (function_exists('wp_is_json_request') && wp_is_json_request())
            || (($GLOBALS['pagenow'] ?? '') === 'wp-login.php')
            || (function_exists('is_customize_preview') && is_customize_preview())
            || isset($_GET['elementor-preview'])
            || isset($_GET['preview'])
        ) {
            return false;
        }

        $req_path = enishi_get_current_request_path();
        if (preg_match('/\.(?:css|js|map|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|eot|json|xml|txt)$/i', $req_path)) {
            return false;
        }

        if (isset($_SERVER['HTTP_ACCEPT'])) {
            $accept = strtolower((string) $_SERVER['HTTP_ACCEPT']);
            if ($accept !== '' && strpos($accept, 'text/html') === false && strpos($accept, '*/*') === false) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('enishi_redirect_to_error_page')) {
    /**
     * Redirect the current browser request to the unified /error/ page.
     *
     * @param int|string $code HTTP or application error code.
     */
    function enishi_redirect_to_error_page($code = 500)
    {
        $clean_code = preg_replace('/[^0-9A-Za-z_-]/', '', (string) $code);
        if ($clean_code === '') {
            $clean_code = '500';
        }

        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $target_url = add_query_arg('code', $clean_code, home_url('/error/'));

        if (function_exists('wp_safe_redirect')) {
            wp_safe_redirect($target_url, 302);
        } else {
            header('Location: ' . $target_url, true, 302);
        }
        exit;
    }
}

/**
 * Ensure /error/ works out of the box even if no WordPress Page with slug "error" exists yet,
 * and redirect 404 frontend requests to /error/?code=404.
 */
add_action('template_redirect', static function () {
    if (enishi_is_error_page_request()) {
        global $wp_query;
        if ($wp_query && $wp_query->is_404()) {
            $wp_query->is_404  = false;
            $wp_query->is_page = true;
            status_header(200);
            nocache_headers();
        }
        return;
    }

    if (is_404() && enishi_is_error_redirect_eligible() && !headers_sent()) {
        enishi_redirect_to_error_page(404);
    }
}, 99);

/**
 * Load page-error.php for /error/ requests (virtual route or WP Page).
 */
add_filter('template_include', static function ($template) {
    if (enishi_is_error_page_request()) {
        $error_template = get_stylesheet_directory() . '/page-error.php';
        if (file_exists($error_template)) {
            return $error_template;
        }
    }
    return $template;
}, 99);

/**
 * Set a clean document title for the virtual /error/ route.
 */
add_filter('document_title_parts', static function ($title) {
    if (enishi_is_error_page_request()) {
        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash((string) $_GET['code'])) : '';
        $title['title'] = $code !== ''
            ? sprintf(__('Error %s', 'buddyx-child'), $code)
            : __('Error', 'buddyx-child');
    }
    return $title;
}, 99);

/**
 * Add body class on the error page for full-width layout consistency.
 */
add_filter('body_class', static function ($classes) {
    if (enishi_is_error_page_request() || is_page_template('page-error.php')) {
        $classes[] = 'enishi-is-error-page';
    }
    return $classes;
});

if (!function_exists('enishi_custom_wp_die_handler')) {
    /**
     * Custom wp_die handler that routes frontend HTML errors to /error/.
     *
     * @param string|WP_Error $message Error message or WP_Error.
     * @param string          $title   Error title.
     * @param array|string    $args    Arguments passed to wp_die().
     */
    function enishi_custom_wp_die_handler($message, $title = '', $args = [])
    {
        $status_code = 500;
        if (is_array($args) && isset($args['response'])) {
            $status_code = (int) $args['response'];
        } elseif (is_numeric($args)) {
            $status_code = (int) $args;
        } elseif ($message instanceof WP_Error) {
            $data = $message->get_error_data();
            if (is_array($data) && isset($data['status'])) {
                $status_code = (int) $data['status'];
            }
        }

        if ($status_code < 400) {
            $status_code = 500;
        }

        if (enishi_is_error_redirect_eligible() && !headers_sent()) {
            enishi_redirect_to_error_page($status_code);
        }

        if (function_exists('_default_wp_die_handler')) {
            _default_wp_die_handler($message, $title, $args);
        }
        exit;
    }
}

add_filter('wp_die_handler', static function () {
    return 'enishi_custom_wp_die_handler';
});

/**
 * Catch uncaught fatal PHP errors on frontend HTML requests and redirect to /error/?code=500.
 */
register_shutdown_function(static function () {
    $error = error_get_last();
    if (!$error || !isset($error['type'])) {
        return;
    }

    $fatal_types = [
        E_ERROR,
        E_PARSE,
        E_CORE_ERROR,
        E_COMPILE_ERROR,
        E_USER_ERROR,
        E_RECOVERABLE_ERROR,
    ];

    if (!in_array((int) $error['type'], $fatal_types, true)) {
        return;
    }

    if (enishi_is_error_redirect_eligible() && !headers_sent()) {
        enishi_redirect_to_error_page(500);
    }
});
