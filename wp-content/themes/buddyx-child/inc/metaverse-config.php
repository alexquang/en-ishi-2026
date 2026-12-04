<?php
/**
 * My Profile -> "Metaverse Config" Tab & Per-User Image/Clip Upload Backend
 *
 * @package BuddyX_Child
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'pt_mv_user_has_paid_membership' ) ) {
    function pt_mv_user_has_paid_membership( int $user_id ): bool {
        if ( ! function_exists( 'pmpro_getMembershipLevelForUser' ) ) {
            return true;
        }
        $levels = function_exists( 'pmpro_getMembershipLevelsForUser' )
            ? pmpro_getMembershipLevelsForUser( $user_id )
            : array();

        if ( empty( $levels ) || ! is_array( $levels ) ) {
            $single = pmpro_getMembershipLevelForUser( $user_id, true );
            $levels = ! empty( $single ) ? array( $single ) : array();
        }

        if ( empty( $levels ) ) {
            return false;
        }

        foreach ( $levels as $level ) {
            $lvl_id = (int) ( $level->id ?? $level->ID ?? 0 );
            if ( $lvl_id <= 0 ) {
                continue;
            }
            $name = strtolower( trim( (string) ( $level->name ?? '' ) ) );
            if ( $name !== '' && $name !== 'free' && strpos( $name, 'free' ) === false ) {
                return true;
            }
        }

        return false;
    }
}

if ( ! function_exists( 'pt_mv_get_user_config' ) ) {
    function pt_mv_get_user_config( int $user_id ): array {
        $raw = get_user_meta( $user_id, 'pt_metaverse_config', true );
        if ( ! is_array( $raw ) ) {
            $raw = array();
        }
        $allowed_scenes = array( 'Gallery', 'SaiSei', 'CrystalRoom', 'LotusRoom', 'TouyouRoom', 'OnmyojiRoom' );
        $scene          = isset( $raw['default_scene'] ) && in_array( $raw['default_scene'], $allowed_scenes, true )
            ? $raw['default_scene']
            : 'Gallery';
        $items          = isset( $raw['items'] ) && is_array( $raw['items'] ) ? array_values( $raw['items'] ) : array();

        return array(
            'default_scene' => $scene,
            'items'         => $items,
        );
    }
}

/**
 * 1. Add "Metaverse Config" tab after "Chat" on BuddyNext Profile
 */
add_filter( 'buddynext_nav_items', 'pt_buddynext_add_metaverse_config_tab', 26, 2 );
function pt_buddynext_add_metaverse_config_tab( $items, $ctx ) {
    if ( ! is_array( $items ) || ! is_object( $ctx ) || ( $ctx->surface ?? '' ) !== 'profile' ) {
        return $items;
    }

    $subject_id = (int) ( $ctx->subject_id ?? 0 );
    $viewer_id  = (int) ( $ctx->viewer_id ?? 0 );

    if ( ! $subject_id || ( $subject_id !== $viewer_id && ! current_user_can( 'manage_options' ) ) ) {
        return $items;
    }

    $items[] = array(
        'id'       => 'metaverse-config',
        'surface'  => 'profile',
        'layer'    => 'primary',
        'label'    => __( 'Metaverse Config', 'buddyx-child' ),
        'tab'      => 'metaverse-config',
        'priority' => 100, // Chat is 95
    );

    return $items;
}

/**
 * 2. Render "Metaverse Config" tab panel
 */
add_action( 'buddynext_part_profile_tab_panel_after', 'pt_buddynext_render_metaverse_config_panel' );
function pt_buddynext_render_metaverse_config_panel( $args ) {
    $profile_user_id = (int) ( $args['profile_user_id'] ?? 0 );
    $viewer_id       = (int) ( $args['viewer_id'] ?? get_current_user_id() );
    $active_tab      = (string) ( $args['active_tab'] ?? 'posts' );

    if ( ! $profile_user_id || ( $profile_user_id !== $viewer_id && ! current_user_can( 'manage_options' ) ) ) {
        return;
    }

    $panel_id            = function_exists( 'buddynext_nav_panel_id' ) ? buddynext_nav_panel_id( 'metaverse-config' ) : 'bn-panel-metaverse-config';
    $has_paid_membership = pt_mv_user_has_paid_membership( $profile_user_id );
    $mv_config           = pt_mv_get_user_config( $profile_user_id );
    $template_path       = get_stylesheet_directory() . '/templates/profile-metaverse-config-tab.php';

    if ( file_exists( $template_path ) ) {
        include $template_path;
    }
}

/**
 * 3. AJAX: Upload image or video clip to user's Metaverse
 */
add_action( 'wp_ajax_pt_mv_upload_media', 'pt_mv_upload_media_ajax' );
function pt_mv_upload_media_ajax() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'Login required' ), 401 );
    }
    check_ajax_referer( 'pt_mv_config_nonce', 'nonce' );

    $user_id = get_current_user_id();
    if ( ! pt_mv_user_has_paid_membership( $user_id ) ) {
        wp_send_json_error( array( 'message' => 'Free accounts cannot use this feature. Please upgrade your membership plan.' ), 403 );
    }
    if ( empty( $_FILES['file'] ) || ! empty( $_FILES['file']['error'] ) ) {
        wp_send_json_error( array( 'message' => 'No valid file uploaded' ), 400 );
    }

    $file      = $_FILES['file'];
    $mime      = sanitize_mime_type( $file['type'] ?? '' );
    $ext       = strtolower( pathinfo( $file['name'] ?? '', PATHINFO_EXTENSION ) );
    $img_exts  = array( 'jpg', 'jpeg', 'png', 'webp', 'gif' );
    $vid_exts  = array( 'mp4', 'webm', 'mov', 'm4v' );

    $is_image = strpos( $mime, 'image/' ) === 0 || in_array( $ext, $img_exts, true );
    $is_video = strpos( $mime, 'video/' ) === 0 || in_array( $ext, $vid_exts, true );

    if ( ! $is_image && ! $is_video ) {
        wp_send_json_error( array( 'message' => 'Only image (JPG, PNG, WEBP, GIF) and video (MP4, WEBM, MOV) files are allowed.' ), 400 );
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $uploaded = wp_handle_upload( $file, array( 'test_form' => false ) );
    if ( ! empty( $uploaded['error'] ) ) {
        wp_send_json_error( array( 'message' => $uploaded['error'] ), 400 );
    }

    $file_url  = $uploaded['url'];
    $file_path = $uploaded['file'];
    $file_type = wp_check_filetype( basename( $file_path ), null );

    $attach_id = wp_insert_attachment(
        array(
            'post_mime_type' => $file_type['type'],
            'post_title'     => sanitize_file_name( pathinfo( $file_path, PATHINFO_FILENAME ) ),
            'post_content'   => '',
            'post_status'    => 'inherit',
            'post_author'    => $user_id,
        ),
        $file_path
    );

    if ( ! is_wp_error( $attach_id ) ) {
        $attach_data = wp_generate_attachment_metadata( $attach_id, $file_path );
        wp_update_attachment_metadata( $attach_id, $attach_data );
    } else {
        $attach_id = 0;
    }

    $title     = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
    $click_url = esc_url_raw( wp_unslash( $_POST['click_url'] ?? '' ) );
    if ( $title === '' ) {
        $title = sanitize_text_field( pathinfo( $file['name'] ?? 'Artwork', PATHINFO_FILENAME ) );
    }

    $config = pt_mv_get_user_config( $user_id );
    $item   = array(
        'id'            => uniqid( 'mvm_', true ),
        'type'          => $is_video ? 'video' : 'image',
        'title'         => mb_substr( $title, 0, 80 ),
        'url'           => esc_url_raw( $file_url ),
        'click_url'     => $click_url,
        'attachment_id' => (int) $attach_id,
        'created_at'    => time(),
    );

    array_unshift( $config['items'], $item );
    if ( count( $config['items'] ) > 18 ) {
        $config['items'] = array_slice( $config['items'], 0, 18 );
    }

    update_user_meta( $user_id, 'pt_metaverse_config', $config );

    wp_send_json_success( array(
        'item'   => $item,
        'config' => $config,
    ) );
}

/**
 * 4. AJAX: Save default 3D scene & item metadata
 */
add_action( 'wp_ajax_pt_mv_save_config', 'pt_mv_save_config_ajax' );
function pt_mv_save_config_ajax() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'Login required' ), 401 );
    }
    check_ajax_referer( 'pt_mv_config_nonce', 'nonce' );

    $user_id        = get_current_user_id();
    if ( ! pt_mv_user_has_paid_membership( $user_id ) ) {
        wp_send_json_error( array( 'message' => 'Free accounts cannot use this feature. Please upgrade your membership plan.' ), 403 );
    }
    $config         = pt_mv_get_user_config( $user_id );
    $allowed_scenes = array( 'Gallery', 'SaiSei', 'CrystalRoom', 'LotusRoom', 'TouyouRoom', 'OnmyojiRoom' );
    $scene          = sanitize_text_field( wp_unslash( $_POST['default_scene'] ?? '' ) );

    if ( in_array( $scene, $allowed_scenes, true ) ) {
        $config['default_scene'] = $scene;
    }

    update_user_meta( $user_id, 'pt_metaverse_config', $config );
    wp_send_json_success( array( 'config' => $config ) );
}

/**
 * 5. AJAX: Delete an uploaded media item from user's Metaverse
 */
add_action( 'wp_ajax_pt_mv_delete_media', 'pt_mv_delete_media_ajax' );
function pt_mv_delete_media_ajax() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'Login required' ), 401 );
    }
    check_ajax_referer( 'pt_mv_config_nonce', 'nonce' );

    $user_id = get_current_user_id();
    if ( ! pt_mv_user_has_paid_membership( $user_id ) ) {
        wp_send_json_error( array( 'message' => 'Free accounts cannot use this feature. Please upgrade your membership plan.' ), 403 );
    }
    $item_id = sanitize_text_field( wp_unslash( $_POST['item_id'] ?? '' ) );
    $config  = pt_mv_get_user_config( $user_id );

    $next_items = array();
    foreach ( $config['items'] as $item ) {
        if ( ( $item['id'] ?? '' ) === $item_id ) {
            $att_id = (int) ( $item['attachment_id'] ?? 0 );
            if ( $att_id > 0 && (int) get_post_field( 'post_author', $att_id ) === $user_id ) {
                wp_delete_attachment( $att_id, true );
            }
            continue;
        }
        $next_items[] = $item;
    }

    $config['items'] = $next_items;
    update_user_meta( $user_id, 'pt_metaverse_config', $config );

    wp_send_json_success( array( 'config' => $config ) );
}
