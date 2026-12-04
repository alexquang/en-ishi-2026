<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ?: 'en' ); ?>">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, viewport-fit=cover" />
    <meta charset="utf-8">
    <?php
    $playcanvas_ver = defined( 'PLUGIN_VERSION' ) ? PLUGIN_VERSION : '2.1.2';
    $site_name      = get_bloginfo( 'name' ) ?: 'Metaverse';
    $back_url       = home_url( '/metaverse/' );
    $plugin_assets  = plugin_dir_url( __DIR__ ) . 'assets/images/';
    echo '<link rel="stylesheet" href="' . esc_url( plugins_url( '/styles.css', __FILE__ ) . '?ver=' . rawurlencode( $playcanvas_ver ) ) . '" type="text/css" media="screen" />' . "\n";
    echo '<link rel="manifest" href="' . esc_url( plugins_url( '/manifest.json', __FILE__ ) ) . '" />' . "\n";
    ?>
    <style></style>
    <title><?php echo esc_html( $site_name . ' — Metaverse 3D' ); ?></title>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'playcanvas-stable.min.js' ); ?>"></script>
    <script>
        var PLUGIN_URL = "<?php echo esc_url( plugin_dir_url( __FILE__ ) ); ?>";
        var SCENE_PATH = "2052152.json";
        window.OC_AVATAR_NAME = <?php
        $oc_user = is_user_logged_in() ? wp_get_current_user() : null;
        echo wp_json_encode( $oc_user && $oc_user->display_name ? $oc_user->display_name : 'Avatar' );
        ?>;
        window.OC_AJAX_URL = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
    </script>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '__settings__.js' ); ?>"></script>
    <link href="<?php echo esc_url( plugin_dir_url( __DIR__ ) . 'bootstrap.css' ); ?>" rel="stylesheet">
</head>
<body>
<?php
if ( ! function_exists( 'ensureHttps' ) ) {
    /**
     * Ensures the URL starts with 'https://'.
     *
     * @param string $url The URL to be checked.
     * @return string The URL with 'https://' prepended if needed.
     */
    function ensureHttps( $url ) {
        if ( empty( $url ) || preg_match( '/^https?:\/\//', $url ) ) {
            return $url;
        }
        return 'https://' . $url;
    }
}

$options = get_option( 'wporg_options' );
if ( ! function_exists( 'vmaplus_option_is_iterable' ) ) {
    function vmaplus_option_is_iterable( $obj ) {
        return is_array( $obj ) || ( is_object( $obj ) && ( $obj instanceof \Traversable ) );
    }
}

// Load room info if ?room_id= is provided, and per-user Metaverse Config
$oc_room_id     = isset( $_GET['room_id'] ) ? preg_replace( '/[^a-zA-Z0-9_-]/', '', wp_unslash( $_GET['room_id'] ) ) : '';
$oc_room_info   = null;
if ( $oc_room_id !== '' && function_exists( 'pt_mv_get_rooms_raw' ) ) {
    $all_rooms = pt_mv_get_rooms_raw();
    if ( isset( $all_rooms[ $oc_room_id ] ) ) {
        $oc_room_info = $all_rooms[ $oc_room_id ];
    }
}

$mv_owner_id = isset( $_GET['mv_user'] ) ? absint( $_GET['mv_user'] ) : 0;
if ( $mv_owner_id === 0 && $oc_room_info && ! empty( $oc_room_info['owner_id'] ) ) {
    $mv_owner_id = (int) $oc_room_info['owner_id'];
}
if ( $mv_owner_id === 0 ) {
    $mv_owner_id = get_current_user_id();
}

$user_mv_config   = ( $mv_owner_id > 0 && function_exists( 'pt_mv_get_user_config' ) )
    ? pt_mv_get_user_config( $mv_owner_id )
    : array( 'default_scene' => 'Gallery', 'items' => array() );
if ( $oc_room_info && ! empty( $oc_room_info['scene'] ) ) {
    $user_mv_config['default_scene'] = $oc_room_info['scene'];
}
$user_mv_items    = $user_mv_config['items'] ?? array();
$user_mv_images   = array();
$user_mv_videos   = array();
foreach ( $user_mv_items as $u_item ) {
    if ( ( $u_item['type'] ?? 'image' ) === 'video' ) {
        $user_mv_videos[] = $u_item;
    } else {
        $user_mv_images[] = $u_item;
    }
}

// Built-in demo posters (all 18 slots) so the 3D Gallery displays rich artworks out of the box
$buddynext_demo = plugins_url( 'buddynext/assets/demo/' );
$demo_posters = array(
    1  => array( 'title' => 'World I',         'image' => $plugin_assets . 'world_1.png',          'url' => home_url( '/maps/' ) ),
    2  => array( 'title' => 'World II',        'image' => $plugin_assets . 'world_2.png',          'url' => home_url( '/video/' ) ),
    3  => array( 'title' => 'World III',       'image' => $plugin_assets . 'world_3.png',          'url' => home_url( '/activity/' ) ),
    4  => array( 'title' => 'Popular Space I', 'image' => $plugin_assets . 'popular-world1.jpg',   'url' => home_url( '/groups/' ) ),
    5  => array( 'title' => 'Popular Space II','image' => $plugin_assets . 'popular-world2.jpg',   'url' => home_url( '/members/' ) ),
    6  => array( 'title' => 'Gallery Hall',    'image' => $plugin_assets . 'gallery_top.png',      'url' => home_url( '/spaces/' ) ),
    7  => array( 'title' => 'Cyber Cover 01',  'image' => $buddynext_demo . 'covers/cover-01.png', 'url' => home_url( '/maps/' ) ),
    8  => array( 'title' => 'Cyber Cover 02',  'image' => $buddynext_demo . 'covers/cover-02.png', 'url' => home_url( '/video/' ) ),
    9  => array( 'title' => 'Cyber Cover 03',  'image' => $buddynext_demo . 'covers/cover-03.png', 'url' => home_url( '/activity/' ) ),
    10 => array( 'title' => 'Cyber Cover 04',  'image' => $buddynext_demo . 'covers/cover-04.png', 'url' => home_url( '/groups/' ) ),
    11 => array( 'title' => 'Cyber Cover 05',  'image' => $buddynext_demo . 'covers/cover-05.png', 'url' => home_url( '/members/' ) ),
    12 => array( 'title' => 'Cyber Cover 06',  'image' => $buddynext_demo . 'covers/cover-06.png', 'url' => home_url( '/spaces/' ) ),
    13 => array( 'title' => 'Cyber Cover 07',  'image' => $buddynext_demo . 'covers/cover-07.png', 'url' => home_url( '/maps/' ) ),
    14 => array( 'title' => 'Cyber Cover 08',  'image' => $buddynext_demo . 'covers/cover-08.png', 'url' => home_url( '/video/' ) ),
    15 => array( 'title' => 'Creator 01',      'image' => $buddynext_demo . 'avatars/avatar-01.png', 'url' => home_url( '/members/' ) ),
    16 => array( 'title' => 'Creator 02',      'image' => $buddynext_demo . 'avatars/avatar-02.png', 'url' => home_url( '/members/' ) ),
    17 => array( 'title' => 'Creator 03',      'image' => $buddynext_demo . 'avatars/avatar-03.png', 'url' => home_url( '/members/' ) ),
    18 => array( 'title' => 'Creator 04',      'image' => $buddynext_demo . 'avatars/avatar-04.png', 'url' => home_url( '/members/' ) ),
);

// Merge user-uploaded images into demo_posters slots (user images take priority)
$active_posters = $demo_posters;
if ( ! empty( $user_mv_images ) ) {
    foreach ( $user_mv_images as $u_idx => $u_img ) {
        $slot = $u_idx + 1;
        if ( $slot > 18 ) break;
        $active_posters[ $slot ] = array(
            'title' => $u_img['title'] ?: 'My Artwork #' . $slot,
            'image' => $u_img['url'],
            'url'   => ! empty( $u_img['click_url'] ) ? ensureHttps( $u_img['click_url'] ) : $u_img['url'],
        );
    }
}
?>
<input type="hidden" id="DefaultSceneName" value="<?php echo esc_attr( $user_mv_config['default_scene'] ?? 'Gallery' ); ?>">
<script>
window.OC_ROOM_ID = <?php echo wp_json_encode( $oc_room_id ); ?>;
window.OC_ROOM_NAME = <?php echo wp_json_encode( $oc_room_info['name'] ?? '' ); ?>;
window.OC_DEMO_IMAGES = <?php echo wp_json_encode( array_values( array_map( function ( $p ) { return $p['image']; }, array_slice( $active_posters, 0, 3 ) ) ) ); ?>;
window.OC_USER_VIDEOS = <?php echo wp_json_encode( array_values( array_map( function ( $v ) { return array( 'title' => $v['title'] ?? '', 'url' => $v['url'] ?? '' ); }, $user_mv_videos ) ) ); ?>;
</script>
<div class="oc-poster-data" aria-hidden="true">
    <?php
    $has_custom_posters = false;
    if ( vmaplus_option_is_iterable( $options ) ) {
        for ( $chk = 1; $chk <= 18; $chk++ ) {
            if ( ! empty( $options[ 'poster_image' . $chk ] ) ) {
                $has_custom_posters = true;
                break;
            }
        }
    }

    for ( $index = 1; $index <= 18; $index++ ) :
        if ( ! empty( $user_mv_images ) ) {
            $img_val = $active_posters[ $index ]['image'];
            $url_val = $active_posters[ $index ]['url'];
        } elseif ( $has_custom_posters && vmaplus_option_is_iterable( $options ) ) {
            $img_val = ! empty( $options[ 'poster_image' . $index ] ) ? $options[ 'poster_image' . $index ] : '';
            $url_val = ! empty( $options[ 'poster_url' . $index ] ) ? ensureHttps( $options[ 'poster_url' . $index ] ) : '';
        } else {
            $img_val = isset( $active_posters[ $index ] ) ? $active_posters[ $index ]['image'] : '';
            $url_val = isset( $active_posters[ $index ] ) ? $active_posters[ $index ]['url'] : '';
        }
        ?>
        <div id="<?php echo esc_attr( 'Poster' . $index . '_image' ); ?>"><?php echo esc_html( $img_val ); ?></div>
        <div id="<?php echo esc_attr( 'Poster' . $index . '_url' ); ?>"><?php echo esc_html( $url_val ); ?></div>
    <?php endfor; ?>
</div>

<!-- oncyber.io-style Minimalist Dark Glassmorphic HUD -->
<div class="oc-hud" id="ocHud">
    <div class="oc-hud-top">
        <div class="oc-hud-left">
            <a href="<?php echo esc_url( $back_url ); ?>" class="oc-pill oc-back-btn" title="Back to Site" aria-label="Back to Site">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M19 12H5"></path>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>Back</span>
            </a>

            <div class="oc-space-switcher">
                <button type="button" class="oc-pill oc-space-select-btn" id="ocSpaceBtn" aria-expanded="false" aria-haspopup="true">
                    <span class="oc-live-dot" aria-hidden="true"></span>
                    <span class="oc-space-title" id="ocCurrentSpaceLabel"><?php echo esc_html( ! empty( $oc_room_info['name'] ) ? $oc_room_info['name'] : 'Gallery · Demo' ); ?></span>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </button>
                <div class="oc-space-menu" id="ocSpaceMenu" role="menu">
                    <button type="button" class="oc-space-option is-active" data-scene="Gallery" data-label="Gallery · Demo" role="menuitem">
                        <span>Gallery (Default)</span>
                        <span>3D</span>
                    </button>
                    <button type="button" class="oc-space-option" data-scene="SaiSei" data-label="SaiSei Space" role="menuitem">
                        <span>SaiSei Space</span>
                        <span>3D</span>
                    </button>
                    <button type="button" class="oc-space-option" data-scene="CrystalRoom" data-label="Crystal Room" role="menuitem">
                        <span>Crystal Room</span>
                        <span>3D</span>
                    </button>
                    <button type="button" class="oc-space-option" data-scene="LotusRoom" data-label="Lotus Room" role="menuitem">
                        <span>Lotus Room</span>
                        <span>3D</span>
                    </button>
                    <button type="button" class="oc-space-option" data-scene="TouyouRoom" data-label="Touyou Room" role="menuitem">
                        <span>Touyou Room</span>
                        <span>3D</span>
                    </button>
                    <button type="button" class="oc-space-option" data-scene="OnmyojiRoom" data-label="Onmyoji Room" role="menuitem">
                        <span>Onmyoji Room</span>
                        <span>3D</span>
                    </button>
                </div>
            </div>

            <div class="oc-online-wrap">
                <button type="button" class="oc-pill oc-online-btn" id="ocOnlineBtn" title="Online Users" aria-label="Online Users">
                    <span class="oc-live-dot" aria-hidden="true"></span>
                    <span id="ocOnlineCount">1</span>
                    <span>online</span>
                </button>
                <div class="oc-online-popover" id="ocOnlinePopover">
                    <div class="oc-online-title">People in Space</div>
                    <div id="ocOnlineList"></div>
                </div>
            </div>
        </div>

        <div class="oc-hud-actions">
            <button type="button" class="oc-icon-btn oc-avatar-btn oc-mic-btn" id="ocMicBtn" title="Voice Chat (Microphone)" aria-label="Toggle Microphone">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"></path>
                    <path d="M19 10v2a7 7 0 0 1-14 0v-2"></path>
                    <line x1="12" y1="19" x2="12" y2="23"></line>
                    <line x1="8" y1="23" x2="16" y2="23"></line>
                </svg>
                <span>Mic Off</span>
            </button>
            <button type="button" class="oc-icon-btn oc-avatar-btn" id="ocMediaBtn" title="Gallery &amp; Clips" aria-label="Gallery and Clips">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                    <circle cx="8.5" cy="8.5" r="1.5"></circle>
                    <polyline points="21 15 16 10 5 21"></polyline>
                </svg>
                <span>Media</span>
            </button>
            <button type="button" class="oc-icon-btn oc-avatar-btn" id="ocSwapAvatarBtn" title="Switch Avatar" aria-label="Switch Avatar">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                    <circle cx="12" cy="7" r="4"></circle>
                </svg>
                <span>Avatar</span>
            </button>
            <button type="button" class="oc-icon-btn" id="ocHelpBtn" title="Controls" aria-label="Controls">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"></circle>
                    <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            </button>
            <button type="button" class="oc-icon-btn" id="ocShareBtn" title="Share Space" aria-label="Share Space">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="18" cy="5" r="3"></circle>
                    <circle cx="6" cy="12" r="3"></circle>
                    <circle cx="18" cy="19" r="3"></circle>
                    <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
                    <line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
                </svg>
            </button>
            <button type="button" class="oc-icon-btn" id="ocFullscreenBtn" title="Toggle Fullscreen" aria-label="Toggle Fullscreen">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="15 3 21 3 21 9"></polyline>
                    <polyline points="9 21 3 21 3 15"></polyline>
                    <line x1="21" y1="3" x2="14" y2="10"></line>
                    <line x1="3" y1="21" x2="10" y2="14"></line>
                </svg>
            </button>
        </div>
    </div>

    <div class="oc-hud-bottom">
        <div class="oc-controls-bar" id="ocControlsBar">
            <span class="oc-hint-item"><span class="oc-kbd">WASD</span> Move</span>
            <span class="oc-hint-item"><span class="oc-kbd">Drag</span> Look</span>
            <span class="oc-hint-item"><span class="oc-kbd">Shift</span> Sprint</span>
            <span class="oc-hint-item"><span class="oc-kbd">Space</span> Jump</span>
            <span class="oc-hint-item"><span class="oc-kbd">Click</span> Interact</span>
            <button type="button" class="oc-bar-close" id="ocBarClose" title="Hide hints" aria-label="Hide hints">&times;</button>
        </div>
    </div>
</div>

<!-- Bottom-Left Live Chat Panel -->
<div class="oc-chat-panel" id="ocChatPanel">
    <div class="oc-chat-header" id="ocChatToggleBtn" title="Toggle Chat">
        <span class="oc-chat-header-title">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
            </svg>
            <span>Space Chat</span>
            <span class="oc-chat-unread" id="ocChatUnread">0</span>
        </span>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <polyline points="6 9 12 15 18 9"></polyline>
        </svg>
    </div>
    <div class="oc-chat-body" id="ocChatMessages"></div>
    <div class="oc-chat-reacts">
        <button type="button" class="oc-react-btn" data-emoji="👋">👋</button>
        <button type="button" class="oc-react-btn" data-emoji="🔥">🔥</button>
        <button type="button" class="oc-react-btn" data-emoji="👏">👏</button>
        <button type="button" class="oc-react-btn" data-emoji="❤️">❤️</button>
    </div>
    <div class="oc-chat-form">
        <input type="text" class="oc-chat-input" id="ocChatInput" placeholder="Say something..." maxlength="300" autocomplete="off">
        <button type="button" class="oc-chat-send" id="ocChatSendBtn">Send</button>
    </div>
</div>

<!-- Gallery & Clips Modal -->
<div class="oc-modal-backdrop" id="ocMediaModal" role="dialog" aria-modal="true" aria-labelledby="ocMediaTitle">
    <div class="oc-modal oc-media-modal">
        <div class="oc-modal-header">
            <h3 id="ocMediaTitle">Gallery &amp; Video Clips</h3>
            <button type="button" class="oc-bar-close" id="ocMediaClose" aria-label="Close">&times;</button>
        </div>
        <div class="oc-media-scroll">
            <div>
                <h4 class="oc-media-section-title">3D Video Clips</h4>
                <div class="oc-clips-grid">
                    <?php if ( ! empty( $user_mv_videos ) ) : ?>
                        <?php foreach ( $user_mv_videos as $u_vid ) : ?>
                            <div class="oc-clip-card">
                                <video src="<?php echo esc_url( $u_vid['url'] ); ?>" controls muted loop playsinline class="oc-clip-canvas" style="object-fit:cover;"></video>
                                <div class="oc-clip-meta">
                                    <span><?php echo esc_html( $u_vid['title'] ?: 'My Clip' ); ?></span>
                                    <span class="oc-clip-badge">MY CLIP</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <div class="oc-clip-card">
                        <canvas class="oc-clip-canvas" data-clip="neon" width="320" height="180"></canvas>
                        <div class="oc-clip-meta">
                            <span>Neon Cyber Pulse</span>
                            <span class="oc-clip-badge">LIVE 3D</span>
                        </div>
                    </div>
                    <div class="oc-clip-card">
                        <canvas class="oc-clip-canvas" data-clip="holo" width="320" height="180"></canvas>
                        <div class="oc-clip-meta">
                            <span>Holographic Wave</span>
                            <span class="oc-clip-badge">LIVE 3D</span>
                        </div>
                    </div>
                    <div class="oc-clip-card">
                        <canvas class="oc-clip-canvas" data-clip="grid" width="320" height="180"></canvas>
                        <div class="oc-clip-meta">
                            <span>Metaverse Matrix</span>
                            <span class="oc-clip-badge">LIVE 3D</span>
                        </div>
                    </div>
                </div>
            </div>
            <div>
                <h4 class="oc-media-section-title">Exhibition Artworks (18)</h4>
                <div class="oc-art-grid">
                    <?php foreach ( $active_posters as $idx => $art ) : ?>
                        <a href="<?php echo esc_url( $art['url'] ); ?>" target="_blank" rel="noopener" class="oc-art-card">
                            <img src="<?php echo esc_url( $art['image'] ); ?>" alt="<?php echo esc_attr( $art['title'] ); ?>" loading="lazy">
                            <span class="oc-art-label"><?php echo esc_html( '#' . $idx . ' · ' . $art['title'] ); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Controls Modal -->
<div class="oc-modal-backdrop" id="ocControlsModal" role="dialog" aria-modal="true" aria-labelledby="ocControlsTitle">
    <div class="oc-modal">
        <div class="oc-modal-header">
            <h3 id="ocControlsTitle">Navigation Controls</h3>
            <button type="button" class="oc-bar-close" id="ocModalClose" aria-label="Close">&times;</button>
        </div>
        <div class="oc-modal-list">
            <div class="oc-modal-row"><span>Move / Walk</span><span class="oc-kbd">W A S D / Arrows</span></div>
            <div class="oc-modal-row"><span>Look Around</span><span class="oc-kbd">Click &amp; Drag</span></div>
            <div class="oc-modal-row"><span>Sprint</span><span class="oc-kbd">Shift</span></div>
            <div class="oc-modal-row"><span>Jump</span><span class="oc-kbd">Space</span></div>
            <div class="oc-modal-row"><span>Zoom Camera</span><span class="oc-kbd">Scroll Wheel</span></div>
            <div class="oc-modal-row"><span>Open Artwork / Link</span><span class="oc-kbd">Click Poster</span></div>
        </div>
    </div>
</div>

<div class="oc-toast" id="ocToast"></div>

<script>
(function () {
    var controlsBar = document.getElementById('ocControlsBar');
    var barClose = document.getElementById('ocBarClose');
    var helpBtn = document.getElementById('ocHelpBtn');
    var modal = document.getElementById('ocControlsModal');
    var modalClose = document.getElementById('ocModalClose');
    var shareBtn = document.getElementById('ocShareBtn');
    var fsBtn = document.getElementById('ocFullscreenBtn');
    var mediaBtn = document.getElementById('ocMediaBtn');
    var mediaModal = document.getElementById('ocMediaModal');
    var mediaClose = document.getElementById('ocMediaClose');
    var swapAvatarBtn = document.getElementById('ocSwapAvatarBtn');
    var spaceBtn = document.getElementById('ocSpaceBtn');
    var spaceMenu = document.getElementById('ocSpaceMenu');
    var spaceLabel = document.getElementById('ocCurrentSpaceLabel');
    var toastEl = document.getElementById('ocToast');
    var toastTimer = null;

    function showOcToast(msg) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toastEl.classList.remove('is-visible');
        }, 2200);
    }

    function getPcApp() {
        return typeof pc !== 'undefined' && pc.Application ? pc.Application.getApplication() : null;
    }

    if (spaceBtn && spaceMenu) {
        spaceBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var next = !spaceMenu.classList.contains('is-open');
            spaceMenu.classList.toggle('is-open', next);
            spaceBtn.setAttribute('aria-expanded', next ? 'true' : 'false');
        });

        document.addEventListener('click', function (e) {
            if (!spaceMenu.contains(e.target) && !spaceBtn.contains(e.target)) {
                spaceMenu.classList.remove('is-open');
                spaceBtn.setAttribute('aria-expanded', 'false');
            }
        });

        spaceMenu.querySelectorAll('.oc-space-option').forEach(function (opt) {
            opt.addEventListener('click', function (e) {
                e.stopPropagation();
                var sceneName = this.getAttribute('data-scene');
                var label = this.getAttribute('data-label');
                var app = getPcApp();
                if (!app) return;

                var smEntity = app.root.findByName('SceneManager');
                if (smEntity && smEntity.script && smEntity.script.sceneManager) {
                    spaceMenu.querySelectorAll('.oc-space-option').forEach(function (b) {
                        b.classList.remove('is-active');
                    });
                    this.classList.add('is-active');
                    if (spaceLabel && label) spaceLabel.textContent = label;
                    spaceMenu.classList.remove('is-open');
                    spaceBtn.setAttribute('aria-expanded', 'false');
                    smEntity.script.sceneManager.changeSceneAdditiveByName(sceneName);
                }
            });
        });
    }

    if (swapAvatarBtn) {
        swapAvatarBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var app = getPcApp();
            if (app) {
                app.fire('CharacterManager:SwapCharacter');
                showOcToast('Avatar switched');
            }
        });
    }

    if (barClose && controlsBar) {
        barClose.addEventListener('click', function (e) {
            e.stopPropagation();
            controlsBar.classList.add('is-hidden');
        });
    }

    if (helpBtn && modal) {
        helpBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            modal.classList.add('is-open');
        });
    }

    if (modalClose && modal) {
        modalClose.addEventListener('click', function () {
            modal.classList.remove('is-open');
        });
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                modal.classList.remove('is-open');
            }
        });
    }

    var clipAnimId = null;
    function startClipPreviews() {
        if (clipAnimId) return;
        var canvases = document.querySelectorAll('.oc-clip-canvas');
        var t0 = performance.now();
        function frame(now) {
            if (!mediaModal || !mediaModal.classList.contains('is-open')) {
                clipAnimId = null;
                return;
            }
            var t = (now - t0) / 1000;
            canvases.forEach(function (c) {
                var ctx = c.getContext('2d');
                var w = c.width, h = c.height;
                var mode = c.getAttribute('data-clip');
                if (mode === 'neon') {
                    ctx.fillStyle = '#09091a';
                    ctx.fillRect(0, 0, w, h);
                    for (var i = 0; i < 4; i++) {
                        ctx.strokeStyle = i % 2 === 0 ? '#ec4899' : '#6366f1';
                        ctx.lineWidth = 3;
                        ctx.beginPath();
                        for (var x = 0; x <= w; x += 12) {
                            var y = h * 0.5 + Math.sin(x * 0.03 + t * 3 + i) * 28;
                            if (x === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
                        }
                        ctx.stroke();
                    }
                } else if (mode === 'holo') {
                    ctx.fillStyle = '#06111c';
                    ctx.fillRect(0, 0, w, h);
                    for (var r = 1; r <= 4; r++) {
                        var rad = ((t * 35 + r * 28) % 110) + 8;
                        ctx.strokeStyle = 'rgba(34,211,238,' + (1 - rad / 125).toFixed(2) + ')';
                        ctx.lineWidth = 2.5;
                        ctx.beginPath();
                        ctx.arc(w / 2, h / 2, rad, 0, Math.PI * 2);
                        ctx.stroke();
                    }
                } else {
                    ctx.fillStyle = '#09090b';
                    ctx.fillRect(0, 0, w, h);
                    ctx.strokeStyle = 'rgba(168,85,247,0.35)';
                    ctx.lineWidth = 1.5;
                    var off = (t * 28) % 28;
                    for (var gx = 0; gx < w; gx += 28) {
                        ctx.beginPath(); ctx.moveTo(gx, 0); ctx.lineTo(gx, h); ctx.stroke();
                    }
                    for (var gy = off; gy < h; gy += 28) {
                        ctx.beginPath(); ctx.moveTo(0, gy); ctx.lineTo(w, gy); ctx.stroke();
                    }
                }
            });
            clipAnimId = requestAnimationFrame(frame);
        }
        clipAnimId = requestAnimationFrame(frame);
    }

    if (mediaBtn && mediaModal) {
        mediaBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            mediaModal.classList.add('is-open');
            startClipPreviews();
        });
    }

    if (mediaClose && mediaModal) {
        mediaClose.addEventListener('click', function () {
            mediaModal.classList.remove('is-open');
        });
        mediaModal.addEventListener('click', function (e) {
            if (e.target === mediaModal) {
                mediaModal.classList.remove('is-open');
            }
        });
    }

    if (shareBtn) {
        shareBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var url = window.location.href;
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(function () {
                    showOcToast('Space link copied!');
                }).catch(function () {
                    showOcToast('Copy URL from address bar');
                });
            } else {
                showOcToast('Copy URL from address bar');
            }
        });
    }

    if (fsBtn) {
        fsBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().catch(function () {});
            } else {
                document.exitFullscreen().catch(function () {});
            }
        });
    }
})();
</script>

    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '__modules__.js' ); ?>"></script>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '__start__.js' ); ?>"></script>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '__loading__.js?ver=' . rawurlencode( $playcanvas_ver . '.1' ) ); ?>"></script>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'oncyber-avatar.js?ver=' . rawurlencode( $playcanvas_ver . '.2' ) ); ?>"></script>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'oncyber-demo-media.js?ver=' . rawurlencode( $playcanvas_ver . '.1' ) ); ?>"></script>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'oncyber-chat.js?ver=' . rawurlencode( $playcanvas_ver . '.1' ) ); ?>"></script>
    <script src="<?php echo esc_url( plugin_dir_url( __DIR__ ) . 'bootstrap.bundle.js' ); ?>"></script>
</body>
</html>
