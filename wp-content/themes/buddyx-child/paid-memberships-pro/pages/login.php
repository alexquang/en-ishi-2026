<?php
/**
 * Template: Login (Overridden to use Login with Google)
 *
 * @package buddyx-child
 */

defined('ABSPATH') || exit;

if (function_exists('enishi_render_google_login_card')) {
    $redirect = !empty($_GET['redirect_to'])
        ? esc_url_raw(wp_unslash((string) $_GET['redirect_to']))
        : home_url('/membership-account/');
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo enishi_render_google_login_card($redirect);
}
