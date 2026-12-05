<?php
if ( !defined( 'ABSPATH' ) ) exit;
global $bp;
$room            = buddymeet_get_current_user_room();
$pm_group_id     = function_exists( 'bp_get_current_group_id' ) ? (int) bp_get_current_group_id() : 0;
$pm_room_id      = ( $room && ! empty( $room['id'] ) ) ? (string) $room['id'] : '';
$initial_members = array();

if ( function_exists( 'pt_get_private_meet_system_members' ) ) {
    $initial_members = pt_get_private_meet_system_members( $pm_group_id, $pm_room_id, '' );
} else {
    $fallback_users = get_users( array(
        'number'  => -1,
        'orderby' => 'display_name',
        'order'   => 'ASC',
        'exclude' => array_filter( array( (int) get_current_user_id() ) ),
    ) );
    foreach ( (array) $fallback_users as $fu ) {
        $fuid  = (int) $fu->ID;
        $fname = $fu->display_name ? $fu->display_name : $fu->user_login;
        $initial_members[] = array(
            'value'     => $fuid,
            'label'     => $fname . ' (' . $fu->user_login . ')',
            'name'      => $fname,
            'email'     => (string) $fu->user_email,
            'login'     => (string) $fu->user_login,
            'avatar'    => function_exists( 'bp_core_fetch_avatar' ) ? bp_core_fetch_avatar( array( 'item_id' => $fuid, 'type' => 'thumb', 'width' => 40, 'height' => 40, 'html' => false ) ) : get_avatar_url( $fuid, array( 'size' => 40 ) ),
            'is_online' => false,
        );
    }
}

$total_initial_members = count( $initial_members );
$initial_visible_limit = 5;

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
        <input type="text" name="room_name" id="room_name" class="pt-pm-input" value="<?php esc_attr_e($room ? $room['name'] : '') ?>" <?php echo $room ? 'disabled="disabled"' : ''; ?> placeholder="<?php esc_attr_e( 'Enter room name...', 'buddymeet' ); ?>" />
    </div>

    <div class="pt-pm-field">
        <label class="pt-pm-label" for="send-to-input"><?php esc_html_e( 'Search for members to invite in the room', 'buddymeet' ); ?></label>
        <div class="pt-pm-search-wrap">
            <span class="pt-pm-search-icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            </span>
            <input type="text" name="send-to-input" class="send-to-input pt-pm-input pt-pm-search-input" id="send-to-input" autocomplete="off" placeholder="<?php esc_attr_e( 'Enter name or email to search...', 'buddymeet' ); ?>" />
        </div>

        <div id="pt-member-suggestions-box" class="pt-pm-suggestions-box">
            <div class="pt-pm-suggestions-header">
                <span id="pt-member-suggestions-count"><?php echo esc_html( sprintf( __( 'Suggested members (%d)', 'buddymeet' ), $total_initial_members ) ); ?></span>
            </div>
            <ul id="pt-member-suggestions-list" class="pt-pm-suggestions-list">
                <?php if ( empty( $initial_members ) ) : ?>
                    <li class="pt-pm-suggestions-empty"><?php esc_html_e( 'No matching members found.', 'buddymeet' ); ?></li>
                <?php else : ?>
                    <?php foreach ( $initial_members as $idx => $m_item ) :
                        $m_uid    = (int) $m_item['value'];
                        $m_name   = (string) $m_item['name'];
                        $m_avatar = (string) $m_item['avatar'];
                        $m_online = ! empty( $m_item['is_online'] );
                        $is_extra = $idx >= $initial_visible_limit;
                        $first_ch = $m_name !== '' ? mb_substr( $m_name, 0, 1 ) : '?';
                        $initial  = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first_ch ) : strtoupper( $first_ch );
                        ?>
                        <li class="pt-pm-suggestion-item<?php echo $is_extra ? ' is-collapsed-extra' : ''; ?>" data-user-id="<?php echo esc_attr( $m_uid ); ?>"<?php echo $is_extra ? ' style="display:none;"' : ''; ?>>
                            <div class="pt-pm-suggestion-user">
                                <div class="pt-pm-avatar-wrap">
                                    <?php if ( $m_avatar !== '' ) : ?>
                                        <img class="pt-pm-avatar" src="<?php echo esc_url( $m_avatar ); ?>" alt="<?php echo esc_attr( $m_name ); ?>" loading="lazy" />
                                    <?php else : ?>
                                        <span class="pt-pm-avatar pt-pm-avatar-fallback"><?php echo esc_html( $initial ); ?></span>
                                    <?php endif; ?>
                                    <?php if ( $m_online ) : ?>
                                        <span class="pt-pm-online-dot" title="<?php esc_attr_e( 'Online', 'buddymeet' ); ?>"></span>
                                    <?php endif; ?>
                                </div>
                                <span class="pt-pm-member-name"><?php echo esc_html( $m_name ); ?></span>
                            </div>
                            <button type="button" class="pt-pm-invite-toggle" data-user-id="<?php echo esc_attr( $m_uid ); ?>">
                                <span class="pt-pm-btn-icon">+</span> <?php esc_html_e( 'Invite', 'buddymeet' ); ?>
                            </button>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
            <div id="pt-member-suggestions-footer" class="pt-pm-suggestions-footer"<?php echo ( $total_initial_members > $initial_visible_limit ) ? '' : ' style="display:none;"'; ?>>
                <button type="button" id="pt-member-suggestions-more" class="pt-pm-more-btn"><?php esc_html_e( 'Show more members', 'buddymeet' ); ?></button>
            </div>
            <script type="application/json" id="pt-pm-initial-members"><?php echo wp_json_encode( $initial_members ); ?></script>
        </div>
    </div>

    <?php wp_nonce_field( 'buddymeet_members_add_invite', '_wpnonce_members_add_invite' ) ?>

    <div id="members-invite-list" class="members-invite-list">
        <?php do_action( 'bp_before_group_meet_member_list' ) ?>

        <ul id="meet-invite-list" class="item-list pt-pm-hidden-invite-list"></ul>

        <?php do_action( 'bp_after_group_meet_member_list' ) ?>

        <div class="submit pt-pm-actions">
            <input type="submit" name="stopCall" id="stopCall" class="submit-btn pt-pm-btn-cancel" value="<?php esc_attr_e( 'Cancel / Leave', 'buddymeet' ); ?>" />
            <input type="submit" name="submit" id="sendInviteButton" class="submit-btn pt-pm-btn-submit submit-disabled" disabled="disabled" value="<?php esc_attr_e( 'Send Invites', 'buddymeet' ); ?>" />
        </div>
    </div>

    <?php wp_nonce_field( 'buddymeet_send_invites', '_wpnonce_send_invites') ?>
    <?php wp_nonce_field( 'buddymeet_members_autocomplete', '_wpnonce_members_autocomplete') ?>

    <input type="hidden" name="group_id" id="group_id" value="<?php bp_group_id() ?>" />

</form>

<?php do_action( 'bp_after_group_meet_member_content' ) ?>



