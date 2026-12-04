<?php
/**
 * Hide Paid Memberships Pro login page/form and route all PMPro logins to Login with Google.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

if (!function_exists('enishi_get_google_login_url')) {
    /**
     * Build the Nextend Social Login (Google) URL with optional redirect target.
     *
     * @param string $redirect Optional URL to redirect to after login.
     * @return string
     */
    function enishi_get_google_login_url($redirect = '')
    {
        $url = add_query_arg('loginSocial', 'google', site_url('wp-login.php', 'login'));
        if (is_string($redirect) && $redirect !== '') {
            $url = add_query_arg('redirect', rawurlencode($redirect), $url);
        }
        return $url;
    }
}

if (!function_exists('enishi_render_google_login_card')) {
    /**
     * Render a clean Login with Google card matching the site layout.
     *
     * @param string $redirect Optional redirect URL after login.
     * @return string
     */
    function enishi_render_google_login_card($redirect = '')
    {
        ob_start();
        ?>
        <div class="pmpro">
            <div class="pmpro_card enishi-pmpro-google-login-card" style="max-width: 520px; margin: 24px auto;">
                <h2 class="pmpro_card_title pmpro_font-large">
                    <?php esc_html_e('Sign In', 'buddyx-child'); ?>
                </h2>
                <div class="pmpro_card_content" style="text-align: center; padding: 28px 24px;">
                    <?php if (is_user_logged_in()) : ?>
                        <p style="margin: 0 0 20px; color: #475569; font-size: 14px;">
                            <?php esc_html_e('You are already signed in.', 'buddyx-child'); ?>
                        </p>
                        <a class="pmpro_btn pmpro_btn-primary" href="<?php echo esc_url(home_url('/membership-account/')); ?>">
                            <?php esc_html_e('Go to My Account', 'buddyx-child'); ?>
                        </a>
                    <?php else : ?>
                        <p style="margin: 0 0 22px; color: #475569; font-size: 14px; line-height: 1.6;">
                            <?php esc_html_e('Please sign in with your Google account to continue.', 'buddyx-child'); ?>
                        </p>
                        <div class="enishi-pmpro-google-btn-wrap" style="display: flex; justify-content: center;">
                            <?php
                            if (shortcode_exists('nextend_social_login')) {
                                $sc = '[nextend_social_login provider="google"';
                                if (is_string($redirect) && $redirect !== '') {
                                    $sc .= ' redirect="' . esc_attr($redirect) . '"';
                                }
                                $sc .= ']';
                                echo do_shortcode($sc); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                            } else {
                                $google_url = enishi_get_google_login_url($redirect);
                                ?>
                                <a href="<?php echo esc_url($google_url); ?>"
                                   data-plugin="nsl"
                                   data-action="connect"
                                   data-provider="google"
                                   data-popupwidth="600"
                                   data-popupheight="600"
                                   class="pmpro_btn pmpro_btn-primary">
                                    <?php esc_html_e('Login with Google', 'buddyx-child'); ?>
                                </a>
                                <?php
                            }
                            ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

/**
 * Route PMPro login URLs directly to Google login.
 */
add_filter('pmpro_url', static function ($url, $page, $querystring, $scheme) {
    if ($page === 'login') {
        $redirect = '';
        if (is_string($querystring) && $querystring !== '') {
            parse_str(ltrim($querystring, '?'), $qs);
            if (!empty($qs['redirect_to'])) {
                $redirect = esc_url_raw((string) $qs['redirect_to']);
            }
        }
        return enishi_get_google_login_url($redirect);
    }
    return $url;
}, 20, 4);

add_filter('pmpro_login_url', static function ($login_url, $redirect, $force_reauth) {
    return enishi_get_google_login_url($redirect);
}, 20, 3);

/**
 * Hide/redirect the standalone PMPro login page (/membership-login/ or login_page_id).
 */
add_action('template_redirect', static function () {
    if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return;
    }

    $login_page_id = function_exists('pmpro_getOption') ? (int) pmpro_getOption('login_page_id') : 0;
    $is_pmpro_login = ($login_page_id > 0 && is_page($login_page_id)) || is_page('membership-login');

    if (!$is_pmpro_login) {
        return;
    }

    if (is_user_logged_in()) {
        $account_url = function_exists('pmpro_url') ? pmpro_url('account') : home_url('/membership-account/');
        wp_safe_redirect($account_url ?: home_url('/'), 302);
        exit;
    }

    $redirect = '';
    if (!empty($_GET['redirect_to'])) {
        $redirect = esc_url_raw(wp_unslash((string) $_GET['redirect_to']));
    } else {
        $redirect = home_url('/membership-account/');
    }

    wp_safe_redirect(enishi_get_google_login_url($redirect), 302);
    exit;
}, 5);

/**
 * Replace [pmpro_login] shortcode output with the Login with Google card.
 */
add_action('init', static function () {
    if (shortcode_exists('pmpro_login')) {
        remove_shortcode('pmpro_login');
    }
    add_shortcode('pmpro_login', static function () {
        $redirect = !empty($_GET['redirect_to'])
            ? esc_url_raw(wp_unslash((string) $_GET['redirect_to']))
            : '';
        return enishi_render_google_login_card($redirect);
    });
}, 20);
