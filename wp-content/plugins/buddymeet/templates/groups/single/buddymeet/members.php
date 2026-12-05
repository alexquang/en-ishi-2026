<?php
if ( !defined( 'ABSPATH' ) ) exit;
global $bp;
$room = buddymeet_get_current_user_room();

do_action( 'bp_before_group_meet_member_content' ) ?>

<form action="#" method="post" id="send-invite-form" class="standard-form pt-private-meet-form">

    <div id="meet-wrapper" class="members-meet-parent">
        <?php if($room):?>
            <?php buddymeet_render_jitsi_meet($room['id'], $room['name']); ?>
            <input type="hidden" name="room" id="room" value="<?php esc_attr_e($room['id']); ?>" />
        <?php endif;?>
    </div>
    <?php wp_nonce_field( 'buddymeet_members_delete_room', '_wpnonce_members_delete_room' ) ?>

    <div class="pt-pm-field">
        <label class="pt-pm-label" for="room_name"><?php esc_html_e( 'Room Name', 'buddymeet' ); ?></label>
        <input type="text" name="room_name" id="room_name" class="pt-pm-input" value="<?php esc_attr_e($room ? $room['name'] : '') ?>" placeholder="<?php esc_attr_e( 'Nhập tên phòng họp...', 'buddymeet' ); ?>" />
    </div>

    <div class="pt-pm-field">
        <label class="pt-pm-label" for="send-to-input"><?php esc_html_e( 'Search for members to invite in the room', 'buddymeet' ); ?></label>
        <div class="pt-pm-search-wrap">
            <span class="pt-pm-search-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            </span>
            <input type="text" name="send-to-input" class="send-to-input pt-pm-input pt-pm-search-input" id="send-to-input" autocomplete="off" placeholder="<?php esc_attr_e( 'Nhập tên hoặc email để tìm kiếm...', 'buddymeet' ); ?>" />
        </div>

        <div id="pt-member-suggestions-box" class="pt-pm-suggestions-box">
            <div class="pt-pm-suggestions-header">
                <span id="pt-member-suggestions-count"><?php esc_html_e( 'Gợi ý thành viên (0)', 'buddymeet' ); ?></span>
            </div>
            <ul id="pt-member-suggestions-list" class="pt-pm-suggestions-list">
                <li class="pt-pm-suggestions-empty"><?php esc_html_e( 'Đang tải danh sách thành viên...', 'buddymeet' ); ?></li>
            </ul>
            <div id="pt-member-suggestions-footer" class="pt-pm-suggestions-footer" style="display:none;">
                <button type="button" id="pt-member-suggestions-more" class="pt-pm-more-btn"><?php esc_html_e( 'Xem thêm thành viên', 'buddymeet' ); ?></button>
            </div>
        </div>
    </div>

    <?php wp_nonce_field( 'buddymeet_members_add_invite', '_wpnonce_members_add_invite' ) ?>

    <div id="members-invite-list" class="members-invite-list">
        <?php do_action( 'bp_before_group_meet_member_list' ) ?>

        <ul id="meet-invite-list" class="item-list pt-pm-hidden-invite-list"></ul>

        <?php do_action( 'bp_after_group_meet_member_list' ) ?>

        <div class="submit pt-pm-actions">
            <input type="submit" name="stopCall" id="stopCall" class="submit-btn pt-pm-btn-cancel" value="<?php esc_attr_e( 'Hủy / Thoát', 'buddymeet' ); ?>" />
            <input type="submit" name="submit" id="sendInviteButton" class="submit-btn pt-pm-btn-submit" value="<?php esc_attr_e( 'Gửi lời mời', 'buddymeet' ); ?>" />
        </div>
    </div>

    <?php wp_nonce_field( 'buddymeet_send_invites', '_wpnonce_send_invites') ?>
    <?php wp_nonce_field( 'buddymeet_members_autocomplete', '_wpnonce_members_autocomplete') ?>

    <input type="hidden" name="group_id" id="group_id" value="<?php bp_group_id() ?>" />

</form>

<?php do_action( 'bp_after_group_meet_member_content' ) ?>



