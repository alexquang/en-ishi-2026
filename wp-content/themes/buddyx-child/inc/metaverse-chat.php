<?php
/**
 * Metaverse 3D Live Chat, Presence & WebRTC Voice Signaling (WordPress AJAX)
 *
 * @package BuddyX_Child
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'pt_mv_sanitize_room' ) ) {
    function pt_mv_sanitize_room( $room ) {
        $clean = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $room );
        return $clean !== '' ? substr( $clean, 0, 40 ) : 'Gallery';
    }
}

if ( ! function_exists( 'pt_mv_sanitize_peer_id' ) ) {
    function pt_mv_sanitize_peer_id( $peer_id ) {
        $clean = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $peer_id );
        return substr( $clean, 0, 48 );
    }
}

if ( ! function_exists( 'pt_mv_current_display_name' ) ) {
    function pt_mv_current_display_name( $fallback = '' ) {
        if ( is_user_logged_in() ) {
            $user = wp_get_current_user();
            if ( $user && ! empty( $user->display_name ) ) {
                return $user->display_name;
            }
        }
        $name = sanitize_text_field( (string) $fallback );
        return $name !== '' ? mb_substr( $name, 0, 32 ) : 'Guest';
    }
}

add_action( 'wp_ajax_pt_mv_heartbeat', 'pt_mv_heartbeat_ajax' );
add_action( 'wp_ajax_nopriv_pt_mv_heartbeat', 'pt_mv_heartbeat_ajax' );

function pt_mv_heartbeat_ajax() {
    $room    = pt_mv_sanitize_room( wp_unslash( $_POST['room'] ?? 'Gallery' ) );
    $peer_id = pt_mv_sanitize_peer_id( wp_unslash( $_POST['peer_id'] ?? '' ) );
    if ( $peer_id === '' ) {
        wp_send_json_error( [ 'message' => 'Missing peer_id' ], 400 );
    }

    $name     = pt_mv_current_display_name( wp_unslash( $_POST['name'] ?? '' ) );
    $x        = floatval( $_POST['x'] ?? 0 );
    $y        = floatval( $_POST['y'] ?? 0 );
    $z        = floatval( $_POST['z'] ?? 0 );
    $yaw      = floatval( $_POST['yaw'] ?? 0 );
    $speaking = ! empty( $_POST['speaking'] ) && $_POST['speaking'] !== '0';
    $mic_on   = ! empty( $_POST['mic_on'] ) && $_POST['mic_on'] !== '0';
    $now      = time();

    $presence_key = 'pt_mv_presence_' . $room;
    $peers        = get_transient( $presence_key );
    if ( ! is_array( $peers ) ) {
        $peers = [];
    }

    // Prune stale peers (> 18 seconds without heartbeat)
    foreach ( $peers as $pid => $info ) {
        if ( ! is_array( $info ) || ( $now - (int) ( $info['last_seen'] ?? 0 ) ) > 18 ) {
            unset( $peers[ $pid ] );
        }
    }

    $peers[ $peer_id ] = [
        'peer_id'   => $peer_id,
        'name'      => $name,
        'x'         => $x,
        'y'         => $y,
        'z'         => $z,
        'yaw'       => $yaw,
        'speaking'  => $speaking,
        'mic_on'    => $mic_on,
        'last_seen' => $now,
    ];

    set_transient( $presence_key, $peers, 30 );

    $chat_key = 'pt_mv_chat_' . $room;
    $messages = get_transient( $chat_key );
    if ( ! is_array( $messages ) ) {
        $messages = [];
    }

    // Pop queued WebRTC signals for this peer
    $sig_key = 'pt_mv_rtc_' . $peer_id;
    $signals = get_transient( $sig_key );
    if ( is_array( $signals ) && ! empty( $signals ) ) {
        delete_transient( $sig_key );
    } else {
        $signals = [];
    }

    wp_send_json_success( [
        'peers'    => array_values( $peers ),
        'messages' => $messages,
        'signals'  => $signals,
    ] );
}

add_action( 'wp_ajax_pt_mv_send_chat', 'pt_mv_send_chat_ajax' );
add_action( 'wp_ajax_nopriv_pt_mv_send_chat', 'pt_mv_send_chat_ajax' );

function pt_mv_send_chat_ajax() {
    $room    = pt_mv_sanitize_room( wp_unslash( $_POST['room'] ?? 'Gallery' ) );
    $peer_id = pt_mv_sanitize_peer_id( wp_unslash( $_POST['peer_id'] ?? '' ) );
    $text    = trim( sanitize_text_field( wp_unslash( $_POST['text'] ?? '' ) ) );

    if ( $peer_id === '' || $text === '' ) {
        wp_send_json_error( [ 'message' => 'Empty message' ], 400 );
    }

    $text = mb_substr( $text, 0, 300 );
    $name = pt_mv_current_display_name( wp_unslash( $_POST['name'] ?? '' ) );

    $chat_key = 'pt_mv_chat_' . $room;
    $messages = get_transient( $chat_key );
    if ( ! is_array( $messages ) ) {
        $messages = [];
    }

    $messages[] = [
        'id'      => uniqid( 'm_', true ),
        'peer_id' => $peer_id,
        'name'    => $name,
        'text'    => $text,
        'time'    => wp_date( 'H:i' ),
    ];

    if ( count( $messages ) > 50 ) {
        $messages = array_slice( $messages, -50 );
    }

    set_transient( $chat_key, $messages, 12 * HOUR_IN_SECONDS );

    wp_send_json_success( [
        'messages' => $messages,
    ] );
}

add_action( 'wp_ajax_pt_mv_rtc_signal', 'pt_mv_rtc_signal_ajax' );
add_action( 'wp_ajax_nopriv_pt_mv_rtc_signal', 'pt_mv_rtc_signal_ajax' );

function pt_mv_rtc_signal_ajax() {
    $from_peer = pt_mv_sanitize_peer_id( wp_unslash( $_POST['from'] ?? '' ) );
    $to_peer   = pt_mv_sanitize_peer_id( wp_unslash( $_POST['to'] ?? '' ) );
    $type      = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
    $payload   = wp_unslash( $_POST['payload'] ?? '' );

    if ( $from_peer === '' || $to_peer === '' || $type === '' ) {
        wp_send_json_error( [ 'message' => 'Invalid signal' ], 400 );
    }

    $sig_key = 'pt_mv_rtc_' . $to_peer;
    $queue   = get_transient( $sig_key );
    if ( ! is_array( $queue ) ) {
        $queue = [];
    }

    $queue[] = [
        'from'    => $from_peer,
        'type'    => $type,
        'payload' => $payload,
    ];

    if ( count( $queue ) > 40 ) {
        $queue = array_slice( $queue, -40 );
    }

    set_transient( $sig_key, $queue, 60 );

    wp_send_json_success( [ 'queued' => true ] );
}
