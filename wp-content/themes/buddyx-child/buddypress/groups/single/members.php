<?php
/**
 * BuddyPress - Groups Members (System Membership List with Multi-Field Search)
 *
 * @since 3.0.0
 */

$group_id     = function_exists('bp_get_current_group_id') ? (int) bp_get_current_group_id() : 0;
$friend_nonce = wp_create_nonce('pt_group_member_friend_nonce');
$initial_list = function_exists('pt_render_system_membership_list')
    ? pt_render_system_membership_list([
        'orderby'  => 'newest',
        'page'     => 1,
        'mode'     => 'members',
        'group_id' => $group_id,
    ])
    : ['html' => '', 'total' => 0];
?>

<div class="pt-members-toolbar">
    <form class="pt-members-search-form" onsubmit="return false;">
        <span class="pt-search-icon" aria-hidden="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
        </span>
        <input
            type="search"
            id="pt-group-members-search"
            class="pt-members-search-input"
            placeholder="<?php esc_attr_e('Search by name, email, phone, alias...', 'buddyx-child'); ?>"
            autocomplete="off"
        />
    </form>

    <div class="pt-members-sort-wrap">
        <select id="pt-group-members-orderby" class="pt-members-orderby-select" aria-label="<?php esc_attr_e('Sort members', 'buddyx-child'); ?>">
            <option value="newest"><?php esc_html_e('Newest', 'buddyx-child'); ?></option>
            <option value="active"><?php esc_html_e('Recently Active', 'buddyx-child'); ?></option>
            <option value="alphabetical"><?php esc_html_e('Alphabetical', 'buddyx-child'); ?></option>
        </select>
    </div>
</div>

<h2 class="bp-screen-title pt-members-heading">
    <?php esc_html_e('Membership List', 'buddyx-child'); ?>
    <span class="pt-members-total-badge" id="pt-members-total-badge"><?php echo esc_html((string) ($initial_list['total'] ?? 0)); ?></span>
</h2>

<div
    id="members-group-list"
    class="group_members dir-list pt-system-members-wrap"
    data-mode="members"
    data-group-id="<?php echo esc_attr((string) $group_id); ?>"
    data-friend-nonce="<?php echo esc_attr($friend_nonce); ?>"
    data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
>
    <?php echo $initial_list['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div><!-- .group_members.dir-list -->
