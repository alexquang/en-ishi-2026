<?php
/**
 * Metaverse Lobby Rooms Management & Auto-Page Routing (/metaverse/)
 *
 * @package BuddyX_Child
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'pt_mv_get_rooms_raw' ) ) {
    function pt_mv_get_rooms_raw(): array {
        $rooms = get_option( 'pt_metaverse_rooms', array() );
        return is_array( $rooms ) ? $rooms : array();
    }
}

if ( ! function_exists( 'pt_mv_get_room_online_count' ) ) {
    function pt_mv_get_room_online_count( string $room_id ): int {
        $clean = preg_replace( '/[^a-zA-Z0-9_-]/', '', $room_id );
        if ( $clean === '' ) {
            return 0;
        }
        $peers = get_transient( 'pt_mv_presence_' . substr( $clean, 0, 40 ) );
        if ( ! is_array( $peers ) ) {
            return 0;
        }
        $now   = time();
        $count = 0;
        foreach ( $peers as $info ) {
            if ( is_array( $info ) && ( $now - (int) ( $info['last_seen'] ?? 0 ) ) <= 18 ) {
                $count++;
            }
        }
        return $count;
    }
}

if ( ! function_exists( 'pt_mv_get_rooms_with_stats' ) ) {
    function pt_mv_get_rooms_with_stats(): array {
        $raw   = pt_mv_get_rooms_raw();
        $list  = array();
        foreach ( $raw as $room ) {
            if ( ! is_array( $room ) || empty( $room['room_id'] ) ) {
                continue;
            }
            $rid                  = (string) $room['room_id'];
            $owner_id             = (int) ( $room['owner_id'] ?? 0 );
            $room['online_count'] = pt_mv_get_room_online_count( $rid );
            $room['owner_avatar'] = $owner_id > 0 ? get_avatar_url( $owner_id, array( 'size' => 96 ) ) : (string) ( $room['owner_avatar'] ?? '' );
            $room['join_url']     = add_query_arg(
                array_filter(
                    array(
                        'room_id' => $rid,
                        'mv_user' => $owner_id > 0 ? $owner_id : null,
                    )
                ),
                home_url( '/playcanvas/' )
            );
            $list[] = $room;
        }

        // Sort: online rooms first, then newest
        usort( $list, static function ( $a, $b ) {
            if ( $a['online_count'] !== $b['online_count'] ) {
                return $b['online_count'] <=> $a['online_count'];
            }
            return (int) ( $b['created_at'] ?? 0 ) <=> (int) ( $a['created_at'] ?? 0 );
        } );

        return $list;
    }
}

/**
 * Auto-create /metaverse/ page with template page-pt-metaverse.php
 */
add_action( 'init', function () {
    if ( get_option( 'pt_metaverse_lobby_page_v1' ) ) {
        return;
    }

    $page = get_page_by_path( 'metaverse' );
    if ( ! $page ) {
        $page_id = wp_insert_post(
            array(
                'post_title'   => 'Metaverse',
                'post_name'    => 'metaverse',
                'post_status'  => 'publish',
                'post_type'    => 'page',
                'post_content' => '',
            )
        );
        if ( $page_id && ! is_wp_error( $page_id ) ) {
            update_post_meta( $page_id, '_wp_page_template', 'page-pt-metaverse.php' );
            update_option( 'pt_metaverse_lobby_page_v1', 1 );
        }
    } else {
        update_post_meta( $page->ID, '_wp_page_template', 'page-pt-metaverse.php' );
        update_option( 'pt_metaverse_lobby_page_v1', 1 );
    }
}, 20 );

/**
 * AJAX: Create a new Metaverse room
 */
add_action( 'wp_ajax_pt_mv_create_room', 'pt_mv_create_room_ajax' );
add_action( 'wp_ajax_nopriv_pt_mv_create_room', 'pt_mv_create_room_ajax' );

function pt_mv_create_room_ajax() {
    $name = trim( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ) );
    if ( $name === '' ) {
        wp_send_json_error( array( 'message' => 'Please enter a room name.' ), 400 );
    }
    $name = mb_substr( $name, 0, 60 );

    $allowed_scenes = array( 'Gallery', 'SaiSei', 'CrystalRoom', 'LotusRoom', 'TouyouRoom', 'OnmyojiRoom' );
    $scene          = sanitize_text_field( wp_unslash( $_POST['scene'] ?? 'Gallery' ) );
    if ( ! in_array( $scene, $allowed_scenes, true ) ) {
        $scene = 'Gallery';
    }

    $user_id    = get_current_user_id();
    $owner_name = 'Guest';
    if ( $user_id > 0 ) {
        $u          = get_userdata( $user_id );
        $owner_name = ( $u && ! empty( $u->display_name ) ) ? $u->display_name : 'User #' . $user_id;
    }

    $room_id = 'rm_' . substr( md5( uniqid( (string) $user_id, true ) ), 0, 10 );
    $room    = array(
        'room_id'    => $room_id,
        'name'       => $name,
        'scene'      => $scene,
        'owner_id'   => $user_id,
        'owner_name' => $owner_name,
        'created_at' => time(),
    );

    $rooms             = pt_mv_get_rooms_raw();
    $rooms[ $room_id ] = $room;
    update_option( 'pt_metaverse_rooms', $rooms, false );

    $room['online_count'] = 0;
    $room['owner_avatar'] = $user_id > 0 ? get_avatar_url( $user_id, array( 'size' => 96 ) ) : '';
    $room['join_url']     = add_query_arg(
        array_filter(
            array(
                'room_id' => $room_id,
                'mv_user' => $user_id > 0 ? $user_id : null,
            )
        ),
        home_url( '/playcanvas/' )
    );

    wp_send_json_success( array(
        'room'  => $room,
        'rooms' => pt_mv_get_rooms_with_stats(),
    ) );
}

/**
 * AJAX: List all rooms + online stats
 */
add_action( 'wp_ajax_pt_mv_list_rooms', 'pt_mv_list_rooms_ajax' );
add_action( 'wp_ajax_nopriv_pt_mv_list_rooms', 'pt_mv_list_rooms_ajax' );

function pt_mv_list_rooms_ajax() {
    wp_send_json_success( array(
        'rooms' => pt_mv_get_rooms_with_stats(),
    ) );
}

/**
 * AJAX: Delete a room (owner or admin)
 */
add_action( 'wp_ajax_pt_mv_delete_room', 'pt_mv_delete_room_ajax' );

function pt_mv_delete_room_ajax() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'Login required' ), 401 );
    }
    $room_id = sanitize_text_field( wp_unslash( $_POST['room_id'] ?? '' ) );
    $rooms   = pt_mv_get_rooms_raw();

    if ( empty( $rooms[ $room_id ] ) ) {
        wp_send_json_error( array( 'message' => 'Room not found' ), 404 );
    }

    $owner_id = (int) ( $rooms[ $room_id ]['owner_id'] ?? 0 );
    if ( $owner_id !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Permission denied' ), 403 );
    }

    unset( $rooms[ $room_id ] );
    update_option( 'pt_metaverse_rooms', $rooms, false );

    wp_send_json_success( array(
        'rooms' => pt_mv_get_rooms_with_stats(),
    ) );
}
