<?php
/**
 * Template: Account
 * Version: 2.0
 *
 * En-Ishi Custom Modern Layout for Paid Memberships Pro
 *
 * @version 2.0
 * @package buddyx-child
 */
defined('ABSPATH') || exit;

if (!is_user_logged_in()) {
    if (function_exists('enishi_render_google_login_card')) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo enishi_render_google_login_card(home_url('/membership-account/'));
    } else {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo pmpro_shortcode_account('');
    }
    return;
}

global $wpdb;

$current_user = wp_get_current_user();
$user_id      = (int) $current_user->ID;
$display_name = $current_user->display_name ?: $current_user->user_login;
$user_email   = $current_user->user_email;
$user_login   = $current_user->user_login;

// Initials fallback for circular blue badge
$words    = preg_split('/\s+/', trim($display_name));
$initials = '';
if (is_array($words) && !empty($words[0])) {
    $initials .= mb_strtoupper(mb_substr($words[0], 0, 1));
    if (count($words) > 1) {
        $initials .= mb_strtoupper(mb_substr(end($words), 0, 1));
    }
}
if ($initials === '') {
    $initials = 'U';
}

$summary = function_exists('pt_get_user_pmpro_deposit_summary')
    ? pt_get_user_pmpro_deposit_summary($user_id)
    : [
        'total'        => 0.0,
        'formatted'    => function_exists('pmpro_formatPrice') ? pmpro_formatPrice(0) : '$0.00',
        'orders_count' => 0,
        'last_paid_at' => '',
        'level_name'   => 'Free',
    ];

$level_name = (string) ($summary['level_name'] ?: 'Free');
$active_level_id = 0;
if (function_exists('pmpro_getMembershipLevelsForUser')) {
    $user_levels = pmpro_getMembershipLevelsForUser($user_id);
    if (!empty($user_levels) && is_array($user_levels)) {
        $first_lvl = reset($user_levels);
        if (!empty($first_lvl->id)) {
            $active_level_id = (int) $first_lvl->id;
        }
    }
}

// URLs
$edit_profile_url = function_exists('pmpro_url') && pmpro_url('member_profile_edit')
    ? pmpro_url('member_profile_edit')
    : (function_exists('bp_loggedin_user_domain') ? bp_loggedin_user_domain() . 'profile/edit/' : get_edit_profile_url($user_id));

$change_pw_url = function_exists('pmpro_url') && pmpro_url('member_profile_edit')
    ? add_query_arg('view', 'change-password', pmpro_url('member_profile_edit'))
    : wp_lostpassword_url();

$logout_url = wp_logout_url(home_url('/'));
$levels_url = function_exists('pmpro_url') ? pmpro_url('levels') : home_url('/membership-levels/');
$cancel_url = function_exists('pmpro_url') ? pmpro_url('cancel') : home_url('/membership-cancel/');
if ($active_level_id > 0) {
    $cancel_url = add_query_arg('levelstocancel', $active_level_id, $cancel_url);
}
$invoice_base_url = function_exists('pmpro_url') ? pmpro_url('invoice') : home_url('/membership-invoice/');
$wallet_url       = function_exists('enishi_get_terawallet_url')
    ? enishi_get_terawallet_url()
    : (function_exists('woo_wallet_get_dashboard_url') ? woo_wallet_get_dashboard_url() : home_url('/my-account/'));
$settings_url     = home_url('/settings/account/');

// Orders list
$orders_table = !empty($wpdb->pmpro_membership_orders)
    ? $wpdb->pmpro_membership_orders
    : ($wpdb->prefix . 'pmpro_membership_orders');
$levels_table = $wpdb->prefix . 'pmpro_membership_levels';
$orders       = [];

if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $orders_table)) === $orders_table) {
    $orders = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT o.code, o.total, o.status, o.timestamp, l.name AS level_name
             FROM {$orders_table} o
             LEFT JOIN {$levels_table} l ON o.membership_id = l.id
             WHERE o.user_id = %d
             ORDER BY o.id DESC
             LIMIT 20",
            $user_id
        ),
        ARRAY_A
    );
}
?>

<div class="pt-pmpro-acc-page">
    <!-- Top Header -->
    <div class="pt-pmpro-acc-header">
        <div>
            <h1 class="pt-pmpro-acc-title"><?php esc_html_e('My Account', 'buddyx-child'); ?></h1>
            <nav class="pt-pmpro-acc-breadcrumb" aria-label="Breadcrumb">
                <a href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Dashboard', 'buddyx-child'); ?></a>
                <span>/</span>
                <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Settings', 'buddyx-child'); ?></a>
                <span>/</span>
                <span><?php esc_html_e('My Account', 'buddyx-child'); ?></span>
            </nav>
        </div>
    </div>

    <!-- 2-Column Top Cards -->
    <div class="pt-pmpro-acc-grid">
        <!-- Left Card: Profile -->
        <section class="pt-pmpro-acc-card pt-pmpro-acc-profile">
            <div class="pt-pmpro-acc-user-head">
                <div class="pt-pmpro-acc-avatar" aria-hidden="true">
                    <?php echo esc_html($initials); ?>
                </div>
                <h2 class="pt-pmpro-acc-welcome">
                    <?php echo esc_html(sprintf(__('Welcome, %s', 'buddyx-child'), $display_name)); ?>
                </h2>
            </div>

            <div class="pt-pmpro-acc-info-list">
                <div class="pt-pmpro-acc-info-row">
                    <div class="pt-pmpro-acc-info-left">
                        <span class="pt-pmpro-acc-info-ico">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        </span>
                        <span class="pt-pmpro-acc-info-val"><?php echo esc_html($user_email); ?></span>
                    </div>
                    <span class="pt-pmpro-acc-status-ico is-green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a5 5 0 1 0-5-5 5 5 0 0 0 5 5Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg>
                    </span>
                </div>

                <div class="pt-pmpro-acc-info-row">
                    <div class="pt-pmpro-acc-info-left">
                        <span class="pt-pmpro-acc-info-ico">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        </span>
                        <span class="pt-pmpro-acc-info-val">@<?php echo esc_html($user_login); ?></span>
                    </div>
                    <span class="pt-pmpro-acc-status-ico is-muted" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a5 5 0 1 0-5-5 5 5 0 0 0 5 5Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg>
                    </span>
                </div>
            </div>

            <div class="pt-pmpro-acc-actions">
                <a href="<?php echo esc_url($edit_profile_url); ?>" class="pt-pmpro-pill-btn is-primary">
                    <?php esc_html_e('Edit Profile', 'buddyx-child'); ?>
                </a>
                <a href="<?php echo esc_url($change_pw_url); ?>" class="pt-pmpro-pill-btn is-outline-blue">
                    <?php esc_html_e('Change Password', 'buddyx-child'); ?>
                </a>
                <a href="<?php echo esc_url($logout_url); ?>" class="pt-pmpro-pill-btn is-outline-red">
                    <?php esc_html_e('Log Out', 'buddyx-child'); ?>
                </a>
            </div>
        </section>

        <!-- Right Card: Wallet & Plan -->
        <section class="pt-pmpro-acc-card pt-pmpro-acc-wallet">
            <div class="pt-pmpro-acc-wallet-top">
                <div>
                    <div class="pt-pmpro-acc-wallet-label"><?php esc_html_e('Total Deposited', 'buddyx-child'); ?></div>
                    <div class="pt-pmpro-acc-wallet-amount"><?php echo wp_kses_post($summary['formatted']); ?></div>
                    <div class="pt-pmpro-acc-wallet-orders">
                        <?php echo esc_html(sprintf(_n('%d order', '%d orders', (int) $summary['orders_count'], 'buddyx-child'), (int) $summary['orders_count'])); ?>
                    </div>
                </div>
                <a href="<?php echo esc_url($wallet_url); ?>" class="pt-pmpro-acc-wallet-badge">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
                    <span><?php esc_html_e('Wallet', 'buddyx-child'); ?></span>
                </a>
            </div>

            <?php
            $plan_icon = function_exists('enishi_get_membership_level_icon_data')
                ? enishi_get_membership_level_icon_data($level_name, $active_level_id)
                : [
                    'key'    => 'default',
                    'bg'     => '#eff6ff',
                    'ico_bg' => '#1d4ed8',
                    'ico_fg' => '#ffffff',
                    'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
                ];
            $plan_style = sprintf(
                '--pt-plan-bg:%s;--pt-plan-ico-bg:%s;--pt-plan-ico-fg:%s;',
                esc_attr($plan_icon['bg']),
                esc_attr($plan_icon['ico_bg']),
                esc_attr($plan_icon['ico_fg'])
            );
            ?>
            <div class="pt-pmpro-acc-plan-box is-level-<?php echo esc_attr($plan_icon['key']); ?>" style="<?php echo $plan_style; ?>">
                <span class="pt-pmpro-acc-plan-ico" aria-hidden="true">
                    <?php
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo $plan_icon['svg'];
                    ?>
                </span>
                <span class="pt-pmpro-acc-plan-name">
                    <?php echo esc_html($level_name . ' ' . __('Plan', 'buddyx-child')); ?>
                </span>
            </div>

            <div class="pt-pmpro-acc-plan-actions">
                <a href="<?php echo esc_url($levels_url); ?>" class="pt-pmpro-pill-btn is-slate">
                    <?php esc_html_e('Change', 'buddyx-child'); ?>
                </a>
                <?php if ($active_level_id > 0) : ?>
                    <a href="<?php echo esc_url($cancel_url); ?>" class="pt-pmpro-pill-btn is-outline-red">
                        <?php esc_html_e('Cancel', 'buddyx-child'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <!-- Bottom Card: Order History -->
    <section class="pt-pmpro-acc-card pt-pmpro-acc-history">
        <h2 class="pt-pmpro-acc-history-title"><?php esc_html_e('Order History', 'buddyx-child'); ?></h2>

        <?php if (!empty($orders)) : ?>
            <div class="pt-pmpro-acc-table-wrap">
                <table class="pt-pmpro-acc-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('DATE', 'buddyx-child'); ?></th>
                            <th><?php esc_html_e('LEVEL', 'buddyx-child'); ?></th>
                            <th><?php esc_html_e('TOTAL', 'buddyx-child'); ?></th>
                            <th><?php esc_html_e('STATUS', 'buddyx-child'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $ord) :
                            $ord_date = !empty($ord['timestamp'])
                                ? date_i18n(get_option('date_format'), strtotime((string) $ord['timestamp']))
                                : '—';
                            $ord_total = function_exists('pmpro_formatPrice')
                                ? pmpro_formatPrice((float) ($ord['total'] ?? 0))
                                : ('$' . number_format((float) ($ord['total'] ?? 0), 2));
                            $raw_status = strtolower((string) ($ord['status'] ?? 'success'));
                            $is_paid    = in_array($raw_status, ['success', 'completed', 'paid', ''], true);
                            $status_lbl = $is_paid ? __('Paid', 'buddyx-child') : ucfirst($raw_status);
                            $inv_url    = !empty($ord['code']) ? add_query_arg('invoice', $ord['code'], $invoice_base_url) : '';
                        ?>
                            <tr>
                                <td>
                                    <?php if ($inv_url) : ?>
                                        <a href="<?php echo esc_url($inv_url); ?>" class="pt-pmpro-acc-date-link"><?php echo esc_html($ord_date); ?></a>
                                    <?php else : ?>
                                        <?php echo esc_html($ord_date); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html((string) ($ord['level_name'] ?: '—')); ?></td>
                                <td class="pt-pmpro-acc-total-cell"><?php echo wp_kses_post($ord_total); ?></td>
                                <td>
                                    <span class="pt-pmpro-acc-status-pill <?php echo $is_paid ? 'is-paid' : 'is-other'; ?>">
                                        <?php echo esc_html($status_lbl); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            <p class="pt-pmpro-acc-empty"><?php esc_html_e('No orders found yet.', 'buddyx-child'); ?></p>
        <?php endif; ?>
    </section>
</div>
