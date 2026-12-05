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

<?php if ( $room ) :
    $pm_group_obj = function_exists( 'groups_get_current_group' ) ? groups_get_current_group() : null;
    $pm_meet_url  = ( $pm_group_obj && function_exists( 'bp_get_group_url' ) )
        ? trailingslashit( bp_get_group_url( $pm_group_obj ) ) . buddymeet_get_slug() . '/members/' . $room['id']
        : '';
    ?>
    <div id="meet-wrapper" class="members-meet-parent group-meet pt-buddymeet-container" style="background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:16px;margin-bottom:20px;box-shadow:0 2px 10px rgba(15,23,42,0.04);">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #f1f5f9;">
            <div style="display:flex;align-items:center;gap:10px;">
                <span style="width:10px;height:10px;border-radius:9999px;background:#10b981;display:inline-block;"></span>
                <strong style="font-size:15px;color:#0f172a;"><?php echo esc_html( $room['name'] ); ?> — <?php esc_html_e( 'Private Meeting Room', 'buddymeet' ); ?></strong>
            </div>
            <?php if ( $pm_meet_url ) : ?>
                <button type="button"
                    onclick="navigator.clipboard && navigator.clipboard.writeText('<?php echo esc_js( $pm_meet_url ); ?>').then(() => { this.textContent = '<?php echo esc_js( __( 'Copied!', 'buddymeet' ) ); ?>'; setTimeout(() => { this.textContent = '<?php echo esc_js( __( 'Copy Room Link', 'buddymeet' ) ); ?>'; }, 2000); });"
                    style="padding:7px 14px;border-radius:8px;border:1px solid #cbd5e1;background:#f8fafc;color:#334155;font-size:12.5px;font-weight:600;cursor:pointer;">
                    <?php esc_html_e( 'Copy Room Link', 'buddymeet' ); ?>
                </button>
            <?php endif; ?>
        </div>
        <?php buddymeet_render_jitsi_meet( $room['id'], $room['name'] ); ?>
    </div>
<?php endif; ?>

<form action="#" method="post" id="send-invite-form" class="standard-form pt-private-meet-form">

    <?php if ( $room ) : ?>
        <input type="hidden" name="room" id="room" value="<?php esc_attr_e( $room['id'] ); ?>" />
    <?php endif; ?>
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



