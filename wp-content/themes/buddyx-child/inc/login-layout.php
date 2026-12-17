<?php
/**
 * Custom WordPress login page (wp-login.php) layout matching the BuddyX Child website.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

if (!function_exists('enishi_get_login_logo_url')) {
    /**
     * Resolve the active site logo URL from Customizer theme mods.
     *
     * @return string
     */
    function enishi_get_login_logo_url()
    {
        $custom_logo_id = (int) get_theme_mod('custom_logo');
        if ($custom_logo_id > 0) {
            $url = wp_get_attachment_image_url($custom_logo_id, 'full');
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        $buddyx_login_logo = get_theme_mod('custom_login_logo_image');
        if (is_string($buddyx_login_logo) && $buddyx_login_logo !== '') {
            return $buddyx_login_logo;
        }

        $site_icon_url = get_site_icon_url(128);
        if (is_string($site_icon_url) && $site_icon_url !== '') {
            return $site_icon_url;
        }

        return '';
    }
}

if (!function_exists('enishi_get_login_site_name')) {
    /**
     * Return a non-empty display name for the website.
     *
     * @return string
     */
    function enishi_get_login_site_name()
    {
        $name = trim((string) get_bloginfo('name', 'display'));
        return $name !== '' ? $name : 'G-Maps+α';
    }
}

/**
 * Enqueue Google Font (Poppins) and custom login stylesheet on wp-login.php.
 */
add_action('login_enqueue_scripts', static function () {
    wp_enqueue_style(
        'enishi-login-poppins',
        'https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap',
        [],
        null
    );

    $css_rel  = '/assets-enishi/css/pt-login.css';
    $css_path = get_stylesheet_directory() . $css_rel;
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'enishi-login-layout',
            get_stylesheet_directory_uri() . $css_rel,
            ['login', 'dashicons', 'enishi-login-poppins'],
            (string) filemtime($css_path)
        );
    }

    $gl_js_rel  = '/assets-enishi/js/pt-google-login.js';
    $gl_js_path = get_stylesheet_directory() . $gl_js_rel;
    if (file_exists($gl_js_path)) {
        wp_enqueue_script(
            'pt-google-login',
            get_stylesheet_directory_uri() . $gl_js_rel,
            [],
            (string) filemtime($gl_js_path),
            true
        );
        wp_localize_script(
            'pt-google-login',
            'ptGoogleLoginData',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'homeUrl' => home_url('/'),
            ]
        );
    }
}, 20);

/**
 * Add body class to scope custom wp-login.php styles cleanly.
 */
add_filter('login_body_class', static function ($classes) {
    $classes[] = 'enishi-wp-login';
    return $classes;
});

/**
 * Point logo URL and header text to the main website.
 */
add_filter('login_headerurl', static function () {
    return esc_url(home_url('/'));
}, 20);

add_filter('login_headertext', static function () {
    return esc_html(enishi_get_login_site_name());
}, 20);

/**
 * Clean browser tab title (e.g. "Log In ‹ G-Maps+α") instead of default "— WordPress".
 */
add_filter('login_title', static function ($login_title, $title = '') {
    $custom_title = get_theme_mod('custom_login_page_title');
    if (is_string($custom_title) && trim($custom_title) !== '') {
        return esc_html($custom_title);
    }

    $heading = is_string($title) && trim($title) !== '' ? trim($title) : __('Log In', 'buddyx-child');
    return esc_html($heading . ' ‹ ' . enishi_get_login_site_name());
}, 20, 2);

/**
 * Render the website top header bar and open centered layout stage on wp-login.php.
 */
add_action('login_header', static function () {
    if (!empty($GLOBALS['interim_login'])) {
        return;
    }

    $site_name = enishi_get_login_site_name();
    $logo_url  = enishi_get_login_logo_url();
    $home_url  = home_url('/');
    $maps_url  = home_url('/maps/');
    ?>
    <header class="enishi-login-topbar" role="banner">
        <div class="enishi-login-topbar__inner">
            <a class="enishi-login-topbar__brand" href="<?php echo esc_url($home_url); ?>">
                <?php if ($logo_url !== '') : ?>
                    <img class="enishi-login-topbar__logo" src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" />
                <?php else : ?>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z" fill="#ef5455"/>
                    </svg>
                    <span><?php echo esc_html($site_name); ?></span>
                <?php endif; ?>
            </a>

            <nav class="enishi-login-topbar__actions" aria-label="<?php esc_attr_e('Website navigation', 'buddyx-child'); ?>">
                <a class="enishi-login-topbar__link" href="<?php echo esc_url($maps_url); ?>">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                        <circle cx="12" cy="10" r="3"></circle>
                    </svg>
                    <span><?php esc_html_e('Explore Maps', 'buddyx-child'); ?></span>
                </a>
                <a class="enishi-login-topbar__btn" href="<?php echo esc_url($home_url); ?>">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    <span><?php esc_html_e('Back to Website', 'buddyx-child'); ?></span>
                </a>
            </nav>
        </div>
    </header>
    <main class="enishi-login-main" role="main">
    <?php
}, 5);

/**
 * Inject branded card header (logo + contextual title/subtitle) inside #login.
 */
add_filter('login_message', static function ($message) {
    $action = isset($GLOBALS['action']) && is_string($GLOBALS['action'])
        ? $GLOBALS['action']
        : (isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? sanitize_key($_REQUEST['action']) : 'login');

    $site_name = enishi_get_login_site_name();
    $logo_url  = enishi_get_login_logo_url();

    switch ($action) {
        case 'lostpassword':
        case 'retrievepassword':
            $heading  = __('Forgot Password', 'buddyx-child');
            $subtitle = __('Enter your username or email address to receive a password reset link.', 'buddyx-child');
            break;
        case 'rp':
        case 'resetpass':
            $heading  = __('Reset Password', 'buddyx-child');
            $subtitle = __('Create a strong new password for your account.', 'buddyx-child');
            break;
        case 'register':
            $heading  = __('Create Account', 'buddyx-child');
            $subtitle = sprintf(
                /* translators: %s: Website name. */
                __('Register a new account on %s.', 'buddyx-child'),
                $site_name
            );
            break;
        case 'checkemail':
            $heading  = __('Check Your Email', 'buddyx-child');
            $subtitle = __('Follow the instructions sent to your email address to continue.', 'buddyx-child');
            break;
        case 'confirm_admin_email':
            $heading  = __('Confirm Admin Email', 'buddyx-child');
            $subtitle = __('Verify that your administration email address is still up to date.', 'buddyx-child');
            break;
        default:
            $heading  = __('Sign In', 'buddyx-child');
            $subtitle = sprintf(
                /* translators: %s: Website name. */
                __('Sign in to continue to %s.', 'buddyx-child'),
                $site_name
            );
            break;
    }

    ob_start();
    ?>
    <div class="enishi-login-card-header">
        <?php if ($logo_url !== '') : ?>
            <a class="enishi-login-card-brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php echo esc_attr($site_name); ?>">
                <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($site_name); ?>" />
            </a>
        <?php else : ?>
            <div class="enishi-login-card-badge" aria-hidden="true">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                </svg>
            </div>
        <?php endif; ?>
        <h2 class="enishi-login-card-title"><?php echo esc_html($heading); ?></h2>
        <p class="enishi-login-card-subtitle"><?php echo esc_html($subtitle); ?></p>
    </div>
    <?php
    $card_header = ob_get_clean();

    return $card_header . (is_string($message) ? $message : '');
}, 5);

/**
 * Close centered stage and render a subtle website footer on wp-login.php.
 */
add_action('login_footer', static function () {
    if (!empty($GLOBALS['interim_login'])) {
        return;
    }

    $site_name = enishi_get_login_site_name();
    ?>
    </main>
    <footer class="enishi-login-footer" role="contentinfo">
        <span>&copy; <?php echo esc_html(wp_date('Y')); ?> <a href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html($site_name); ?></a>. <?php esc_html_e('All rights reserved.', 'buddyx-child'); ?></span>
    </footer>
    <?php
}, 2);
