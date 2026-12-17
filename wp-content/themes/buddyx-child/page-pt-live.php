<?php
/**
 * Template Name: Live Stream
 * Description: Livestream page for Channel -> Video (En-Ishi Live Studio & Viewer)
 */

defined('ABSPATH') || exit;

get_header();

$is_logged_in = is_user_logged_in();
$current_user = wp_get_current_user();
$user_id      = $is_logged_in ? (int) $current_user->ID : 0;
$user_name    = $is_logged_in ? ($current_user->display_name ?: $current_user->user_login) : 'Guest';
$user_avatar  = $is_logged_in ? get_avatar_url($user_id, ['size' => 96]) : 'https://www.gravatar.com/avatar/?d=mp&s=96';
$user_room    = $is_logged_in ? ('channel-' . sanitize_key($current_user->user_login ?: $user_id)) : 'enishi-main';

$requested_room  = isset($_GET['room']) ? sanitize_text_field(wp_unslash($_GET['room'])) : '';
$requested_mode  = isset($_GET['mode']) ? sanitize_text_field(wp_unslash($_GET['mode'])) : 'watch';
$place_id        = isset($_GET['place_id']) ? sanitize_text_field(wp_unslash($_GET['place_id'])) : '';
$place_name      = isset($_GET['place_name']) ? sanitize_text_field(wp_unslash($_GET['place_name'])) : '';
$place_address   = isset($_GET['place_address']) ? sanitize_text_field(wp_unslash($_GET['place_address'])) : '';

if ($is_logged_in && $place_id !== '' && $requested_mode === 'host') {
    $user_room = 'place-' . substr(md5($place_id), 0, 10) . '-u' . $user_id;
    if ($requested_room === '') {
        $requested_room = $user_room;
    }
}

$active_streams = function_exists('pt_get_active_livestreams_list')
    ? pt_get_active_livestreams_list()
    : [];

$flower_balance = ($is_logged_in && function_exists('pt_get_user_flower_balance'))
    ? pt_get_user_flower_balance($user_id)
    : 0;
$gift_catalog = function_exists('pt_get_stream_gift_catalog')
    ? pt_get_stream_gift_catalog()
    : [];
$topup_packages = function_exists('pt_get_pmpro_topup_packages_for_ui')
    ? pt_get_pmpro_topup_packages_for_ui()
    : [];
$pmpro_levels_url = function_exists('pmpro_url')
    ? pmpro_url('levels')
    : home_url('/membership-levels/');

if ($requested_room === '') {
    $requested_room = !empty($active_streams[0]['room']) ? $active_streams[0]['room'] : 'enishi-main';
}

$initial_host = null;
foreach ($active_streams as $st) {
    if (!empty($st['room']) && $st['room'] === $requested_room) {
        $initial_host = $st;
        break;
    }
}
if (!$initial_host) {
    $initial_host = !empty($active_streams[0]) ? $active_streams[0] : [
        'room'        => $requested_room,
        'title'       => 'En-Ishi Official Live Channel - Community & Discovery',
        'category'    => 'Talk & Hangout',
        'host_name'   => 'En-Ishi Channel',
        'host_avatar' => $user_avatar,
        'viewers'     => 0,
        'is_live'     => false,
    ];
}
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" />
<link rel="stylesheet" href="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets-enishi/css/pt-live.css?v=' . filemtime(get_stylesheet_directory() . '/assets-enishi/css/pt-live.css')); ?>" />
<script src="https://cdn.jsdelivr.net/npm/hls.js@1/dist/hls.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/livekit-client/dist/livekit-client.umd.min.js"></script>

<main class="ptlive-wrapper">
    <div class="ptlive-container">

        <!-- TOP BAR -->
        <header class="ptlive-topbar">
            <div class="ptlive-brand">
                <span class="ptlive-brand-badge">
                    <span class="ptlive-dot"></span> LIVE CHANNEL
                </span>
                <div class="ptlive-brand-title">
                    <h1>Channel &rarr; Video Livestream</h1>
                    <p>Real-time livestreaming &amp; community interaction on En-Ishi</p>
                </div>
            </div>

            <div class="ptlive-mode-tabs" role="tablist">
                <button type="button" id="ptlive-mode-watch" class="ptlive-mode-btn <?php echo $requested_mode !== 'host' ? 'is-active' : ''; ?>">
                    <i class="fa-solid fa-tv"></i>
                    <span>Watch Livestream</span>
                </button>
                <button type="button" id="ptlive-mode-host" class="ptlive-mode-btn mode-host <?php echo $requested_mode === 'host' ? 'is-active' : ''; ?>">
                    <i class="fa-solid fa-tower-broadcast"></i>
                    <span>Go Live</span>
                </button>
            </div>

            <div class="ptlive-top-stats">
                <div class="ptlive-stat-pill">
                    <i class="fa-solid fa-signal"></i>
                    <span>Live Now: <strong id="ptlive-active-total-count"><?php echo count($active_streams); ?></strong> channels</span>
                </div>
                <div class="ptlive-stat-pill">
                    <i class="fa-solid fa-hashtag"></i>
                    <span id="ptlive-room-tag"><?php echo esc_html($requested_room); ?></span>
                </div>
            </div>
        </header>

        <!-- MAIN STAGE + LIVE CHAT -->
        <section class="ptlive-main-grid">

            <!-- LEFT: VIDEO PLAYER & STUDIO -->
            <div class="ptlive-stage-card">
                <div class="ptlive-video-box">

                    <!-- HUD Top Overlay -->
                    <div class="ptlive-video-hud-top">
                        <div class="ptlive-hud-left">
                            <span id="ptlive-status-badge" class="ptlive-status-badge">
                                <i class="fa-solid fa-circle-pause"></i> OFFLINE
                            </span>
                            <span class="ptlive-hud-pill" title="Viewers">
                                <i class="fa-solid fa-eye"></i>
                                <span id="ptlive-viewer-count"><?php echo esc_html((string) (!empty($initial_host['is_live']) ? ($initial_host['viewers'] ?? 0) : 0)); ?></span>
                            </span>
                            <span class="ptlive-hud-pill" title="Stream Duration">
                                <i class="fa-regular fa-clock"></i>
                                <span id="ptlive-uptime">00:00</span>
                            </span>
                            <span class="ptlive-hud-pill ptlive-hud-gifts" title="Tổng quà nhận trong phiên Live">
                                <i class="fa-solid fa-gem" style="color:#fbbf24;"></i>
                                <span id="ptlive-session-gifts">0</span>
                            </span>
                        </div>
                        <div class="ptlive-hud-right">
                            <button type="button" id="ptlive-btn-fullscreen" class="ptlive-hud-pill ptlive-hud-btn" style="cursor:pointer;" title="Fullscreen">
                                <i class="fa-solid fa-expand"></i>
                            </button>
                            <button type="button" id="ptlive-btn-close-live" class="ptlive-hud-pill ptlive-hud-close-btn" style="display: none;" title="Tắt / Đóng Live Stream" aria-label="Tắt Live Stream">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Video Mount Container -->
                    <div id="ptlive-video-mount" class="ptlive-video-mount"></div>

                    <!-- Standby Overlay -->
                    <div id="ptlive-standby-overlay" class="ptlive-standby-overlay">
                        <button type="button" id="ptlive-standby-close-x" class="ptlive-standby-close-x" style="display: none;" title="Đóng / Thoát Live Stream" aria-label="Đóng Live Stream">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                        <div class="ptlive-standby-icon">
                            <i class="fa-solid fa-tower-broadcast"></i>
                        </div>
                        <h3 id="ptlive-standby-title">Welcome to the Video Livestream Channel</h3>
                        <p id="ptlive-standby-desc">
                            Select an active channel below to watch, or click <strong>Go Live</strong> to start your own broadcast.
                        </p>
                        <div class="ptlive-standby-actions">
                            <button type="button" id="ptlive-standby-primary-btn" class="ptlive-btn btn-primary">
                                <i class="fa-solid fa-video"></i> Go Live Now
                            </button>
                            <button type="button" id="ptlive-standby-exit-btn" class="ptlive-btn btn-close-ended" style="display: none;">
                                <i class="fa-solid fa-xmark"></i> Tắt Live Stream
                            </button>
                        </div>
                    </div>

                    <!-- Paid / Private Stream Paywall Overlay -->
                    <div id="ptlive-paywall-overlay" class="ptlive-paywall-overlay" style="display: none;">
                        <div class="ptlive-paywall-card">
                            <div class="ptlive-paywall-badge">
                                <i class="fa-solid fa-lock"></i> PAID / PRIVATE LIVE
                            </div>
                            <h3 id="ptlive-paywall-title">Private Livestream — Payment Required</h3>
                            <p id="ptlive-paywall-desc">
                                The host has enabled paid access for this private livestream. Unlock once to watch the entire session.
                            </p>
                            <div class="ptlive-paywall-price">
                                <span>Entry Fee:</span>
                                <strong><span id="ptlive-paywall-fee">10</span> 🌸 Hoa</strong>
                            </div>
                            <div class="ptlive-paywall-actions">
                                <button type="button" id="ptlive-btn-unlock-stream" class="ptlive-btn btn-primary">
                                    <i class="fa-solid fa-unlock-keyhole"></i> Unlock &amp; Watch Now
                                </button>
                                <button type="button" id="ptlive-paywall-topup-btn" class="ptlive-btn">
                                    <i class="fa-solid fa-plus"></i> Nạp Hoa
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Floating Reactions -->
                    <div id="ptlive-reactions-layer" class="ptlive-reactions-layer"></div>

                    <!-- Real-time Gift Toast / Animation Overlay -->
                    <div id="ptlive-gift-banner-layer" class="ptlive-gift-banner-layer" aria-live="polite"></div>
                </div>

                <!-- CONTROLS BAR -->
                <div class="ptlive-controls-bar">
                    <!-- Host Broadcast Controls -->
                    <div id="ptlive-host-controls" class="ptlive-controls-group" style="display: none;">
                        <button type="button" id="ptlive-btn-preview" class="ptlive-btn">
                            <i class="fa-solid fa-camera"></i>
                            <span>Camera Preview</span>
                        </button>
                        <button type="button" id="ptlive-btn-start" class="ptlive-btn btn-primary">
                            <i class="fa-solid fa-tower-broadcast"></i>
                            <span>Start Live</span>
                        </button>
                        <button type="button" id="ptlive-btn-stop" class="ptlive-btn btn-danger" style="display: none;">
                            <i class="fa-solid fa-stop"></i>
                            <span>End Live</span>
                        </button>
                        <button type="button" id="ptlive-btn-cam" class="ptlive-btn">
                            <i class="fa-solid fa-video"></i>
                            <span>Camera</span>
                        </button>
                        <button type="button" id="ptlive-btn-mic" class="ptlive-btn">
                            <i class="fa-solid fa-microphone"></i>
                            <span>Microphone</span>
                        </button>
                        <button type="button" id="ptlive-btn-screen" class="ptlive-btn">
                            <i class="fa-solid fa-desktop"></i>
                            <span>Share Screen</span>
                        </button>
                    </div>

                    <!-- Quick Reactions Bar (Available to both Viewers & Host) -->
                    <div class="ptlive-reaction-bar">
                        <span style="font-size:12px; color:var(--ptlive-muted); margin-right:4px;">Reactions:</span>
                        <button type="button" class="ptlive-react-btn" data-emoji="❤️" title="Love">❤️</button>
                        <button type="button" class="ptlive-react-btn" data-emoji="🔥" title="Fire">🔥</button>
                        <button type="button" class="ptlive-react-btn" data-emoji="👏" title="Clap">👏</button>
                        <button type="button" class="ptlive-react-btn" data-emoji="🎉" title="Party">🎉</button>
                        <button type="button" class="ptlive-react-btn" data-emoji="☕" title="Coffee">☕</button>
                    </div>
                </div>

                <!-- VIRTUAL GIFTING BAR (Flower Wallet & Gift Selector) -->
                <div class="ptlive-gift-bar" id="ptlive-gift-bar">
                    <div class="ptlive-gift-wallet">
                        <span class="ptlive-wallet-pill">
                            <span class="ptlive-wallet-icon">🌸</span>
                            <span>Số dư: <strong id="ptlive-flower-balance"><?php echo esc_html(number_format_i18n($flower_balance)); ?></strong> Hoa</span>
                        </span>
                        <button type="button" id="ptlive-btn-open-topup" class="ptlive-btn-topup">
                            <i class="fa-solid fa-plus"></i> Nạp Hoa
                        </button>
                    </div>

                    <div class="ptlive-gift-selector" id="ptlive-gift-selector" role="group" aria-label="Chọn quà tặng">
                        <?php
                        $first_gift = true;
                        foreach ($gift_catalog as $gift_item) :
                            $gid = (string) ($gift_item['id'] ?? '');
                        ?>
                            <button
                                type="button"
                                class="ptlive-gift-option <?php echo $first_gift ? 'is-selected' : ''; ?>"
                                data-gift-id="<?php echo esc_attr($gid); ?>"
                                data-gift-cost="<?php echo esc_attr((string) ($gift_item['cost'] ?? 1)); ?>"
                            >
                                <span class="ptlive-gift-emoji"><?php echo esc_html((string) ($gift_item['emoji'] ?? '🌹')); ?></span>
                                <span class="ptlive-gift-meta">
                                    <span class="ptlive-gift-name"><?php echo esc_html((string) ($gift_item['name'] ?? '')); ?></span>
                                    <span class="ptlive-gift-cost"><?php echo esc_html((string) ($gift_item['cost'] ?? 1)); ?> 🌸</span>
                                </span>
                            </button>
                        <?php
                            $first_gift = false;
                        endforeach;
                        ?>
                        <button type="button" id="ptlive-btn-send-gift" class="ptlive-btn btn-gift-send">
                            <i class="fa-solid fa-gift"></i>
                            <span>Tặng</span>
                        </button>
                    </div>
                    <div id="ptlive-host-self-gift-note" class="ptlive-host-self-gift-note" style="display:none;">
                        <i class="fa-solid fa-tower-broadcast"></i> Bạn đang là Host — không thể tự tặng quà cho chính mình.
                    </div>
                </div>

                <!-- STREAMER PROFILE & STREAM INFO BAR -->
                <div class="ptlive-info-bar">
                    <div class="ptlive-streamer-profile">
                        <img id="ptlive-streamer-avatar" class="ptlive-streamer-avatar" src="<?php echo esc_url($initial_host['host_avatar']); ?>" alt="Streamer Avatar" />
                        <div class="ptlive-streamer-meta">
                            <h2 id="ptlive-stream-title-display" class="ptlive-stream-title-display">
                                <?php echo esc_html($initial_host['title']); ?>
                            </h2>
                            <div class="ptlive-streamer-sub">
                                <span id="ptlive-streamer-name" class="ptlive-streamer-name"><?php echo esc_html($initial_host['host_name']); ?></span>
                                <span id="ptlive-stream-category-display" class="ptlive-category-tag"><?php echo esc_html($initial_host['category']); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="ptlive-info-actions">
                        <button type="button" id="ptlive-btn-follow" class="ptlive-btn">
                            <i class="fa-solid fa-heart"></i> Follow
                        </button>
                        <button type="button" id="ptlive-btn-share-link" class="ptlive-btn">
                            <i class="fa-solid fa-share-nodes"></i> Share
                        </button>
                    </div>
                </div>

                <!-- BROADCASTER STUDIO SETUP (Visible in Host Mode) -->
                <div id="ptlive-studio-setup" class="ptlive-studio-setup" style="display: none;">
                    <div class="ptlive-studio-setup-head">
                        <h4><i class="fa-solid fa-sliders"></i> Livestream Studio Setup</h4>
                    </div>
                    <div class="ptlive-setup-grid">
                        <div class="ptlive-field">
                            <label for="ptlive-input-title">Stream Title</label>
                            <input type="text" id="ptlive-input-title" placeholder="Enter your livestream title..." value="<?php echo esc_attr($place_name !== '' ? ('Live at ' . $place_name) : ($user_name . ' is live now')); ?>" />
                        </div>
                        <div class="ptlive-field">
                            <label for="ptlive-input-category">Category / Topic</label>
                            <select id="ptlive-input-category">
                                <option value="Talk & Hangout">Talk &amp; Hangout</option>
                                <option value="Cafe & Review">Cafe &amp; Place Review</option>
                                <option value="Music">Music &amp; Entertainment</option>
                                <option value="Food & Life">Food &amp; Lifestyle</option>
                                <option value="Events">Featured Events</option>
                            </select>
                        </div>
                        <div class="ptlive-field">
                            <label for="ptlive-select-camera">Camera Device</label>
                            <select id="ptlive-select-camera">
                                <option value="">Default Camera</option>
                            </select>
                        </div>
                        <div class="ptlive-field">
                            <label for="ptlive-select-mic">Microphone Device</label>
                            <select id="ptlive-select-mic">
                                <option value="">Default Microphone</option>
                            </select>
                        </div>
                        <div class="ptlive-field" style="grid-column: 1 / -1;">
                            <label for="ptlive-input-hls-url">HLS Stream URL (.m3u8) <small style="opacity:0.7;">(Optional — leave blank to broadcast from Camera/Mic)</small></label>
                            <input type="url" id="ptlive-input-hls-url" placeholder="https://your-stream-server/live/stream.m3u8" value="" />
                        </div>
                        <div class="ptlive-field ptlive-paid-field" style="grid-column: 1 / -1;">
                            <label class="ptlive-paid-toggle-label" for="ptlive-input-is-paid">
                                <input type="checkbox" id="ptlive-input-is-paid" value="1" />
                                <span>
                                    <i class="fa-solid fa-lock" style="color:#f59e0b;"></i>
                                    <strong>Paid / Private Live</strong>
                                    <small style="opacity:0.75; display:block; font-weight:400;">Require viewers to pay an entry fee (🌸 Hoa) to watch this private stream.</small>
                                </span>
                            </label>
                            <div id="ptlive-paid-fee-wrap" class="ptlive-paid-fee-wrap" style="display: none;">
                                <label for="ptlive-input-fee">Entry Fee (🌸 Hoa)</label>
                                <input type="number" id="ptlive-input-fee" min="1" max="100000" step="1" value="10" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT: REAL-TIME LIVE CHAT & TOP DONATE -->
            <aside class="ptlive-chat-card">
                <div class="ptlive-chat-header">
                    <h3><i class="fa-regular fa-comments"></i> Live Chat</h3>
                    <span id="ptlive-chat-room-tag" class="ptlive-chat-room-tag">#<?php echo esc_html($requested_room); ?></span>
                </div>

                <!-- TOP DONATE LEADERBOARD -->
                <div class="ptlive-top-donors" id="ptlive-top-donors-box">
                    <div class="ptlive-top-donors-head">
                        <span><i class="fa-solid fa-crown" style="color:var(--ptlive-amber);"></i> Top Donate</span>
                        <small>Phiên Live</small>
                    </div>
                    <div id="ptlive-top-donors-list" class="ptlive-top-donors-list">
                        <div class="ptlive-top-donors-empty">Chưa có lượt tặng hoa nào.</div>
                    </div>
                </div>

                <div id="ptlive-chat-messages" class="ptlive-chat-messages">
                    <div class="ptlive-chat-system">
                        Welcome to the live chat room! Please be respectful and friendly.
                    </div>
                </div>

                <div class="ptlive-chat-footer">
                    <form id="ptlive-chat-form" class="ptlive-chat-form" autocomplete="off">
                        <input
                            type="text"
                            id="ptlive-chat-input"
                            class="ptlive-chat-input"
                            placeholder="Send a chat message..."
                            maxlength="300"
                        />
                        <button type="submit" class="ptlive-btn btn-accent">
                            <i class="fa-solid fa-paper-plane"></i>
                        </button>
                    </form>
                </div>
            </aside>

        </section>

        <!-- DISCOVER ACTIVE LIVESTREAMS & CHANNELS -->
        <section class="ptlive-directory-section">
            <div class="ptlive-section-head">
                <h2><i class="fa-solid fa-fire" style="color:var(--ptlive-red);"></i> Live Video &amp; Stream Channels</h2>
                <div class="ptlive-filter-pills">
                    <button type="button" class="ptlive-filter-pill is-active" data-category="all">All</button>
                    <button type="button" class="ptlive-filter-pill" data-category="Talk & Hangout">Talk &amp; Hangout</button>
                    <button type="button" class="ptlive-filter-pill" data-category="Cafe & Review">Cafe &amp; Review</button>
                    <button type="button" class="ptlive-filter-pill" data-category="Music">Music</button>
                    <button type="button" class="ptlive-filter-pill" data-category="Food & Life">Food &amp; Life</button>
                    <button type="button" class="ptlive-filter-pill" data-category="Events">Events</button>
                </div>
            </div>

            <div id="ptlive-streams-grid" class="ptlive-streams-grid"></div>
        </section>

    </div>
</main>

<div id="ptlive-toast" class="ptlive-toast"></div>

<!-- TOP-UP FLOWERS MODAL (PMPro Checkout) -->
<div id="ptlive-topup-modal" class="ptlive-modal" hidden>
    <div class="ptlive-modal-backdrop" data-close-topup></div>
    <div class="ptlive-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ptlive-topup-title">
        <div class="ptlive-modal-head">
            <h3 id="ptlive-topup-title">🌸 Nạp thêm Hoa để tặng Streamer</h3>
            <button type="button" class="ptlive-modal-close" data-close-topup aria-label="Đóng">&times;</button>
        </div>
        <p class="ptlive-modal-desc" id="ptlive-topup-desc">
            Chọn gói nạp hoa bên dưới để thanh toán nhanh qua Paid Memberships Pro.
        </p>
        <div id="ptlive-topup-packages" class="ptlive-topup-packages">
            <?php
            $current_live_return = add_query_arg('room', $requested_room, get_permalink() ?: home_url('/live-stream/'));
            foreach ($topup_packages as $pkg) :
                $pkg_url = add_query_arg('pt_live_return', $current_live_return, $pkg['checkout_url']);
            ?>
                <a class="ptlive-topup-pkg" href="<?php echo esc_url($pkg_url); ?>" data-base-url="<?php echo esc_attr($pkg['checkout_url']); ?>">
                    <div class="ptlive-topup-pkg-left">
                        <span class="ptlive-topup-pkg-emoji">🌸</span>
                        <div>
                            <strong><?php echo esc_html($pkg['name']); ?></strong>
                            <small>+<?php echo esc_html(number_format_i18n((int) $pkg['flowers'])); ?> Hoa</small>
                        </div>
                    </div>
                    <span class="ptlive-topup-pkg-cta">
                        <?php echo !empty($pkg['price']) ? esc_html($pkg['price']) : 'Nạp ngay'; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="ptlive-modal-foot">
            <a id="ptlive-topup-all-levels" href="<?php echo esc_url(add_query_arg('pt_live_return', $current_live_return, $pmpro_levels_url)); ?>" data-base-url="<?php echo esc_attr($pmpro_levels_url); ?>" class="ptlive-btn">
                Xem tất cả gói nạp
            </a>
        </div>
    </div>
</div>

<script>
    window.ptLiveConfig = <?php echo wp_json_encode([
        'ajaxUrl'            => admin_url('admin-ajax.php'),
        'restTokenUrl'       => rest_url('enishi/v1/livekit-token'),
        'restSendGiftUrl'    => rest_url('stream/v1/send-gift'),
        'restLeaderboardUrl' => rest_url('stream/v1/leaderboard'),
        'restNonce'          => wp_create_nonce('wp_rest'),
        'nonce'              => wp_create_nonce('pt_live_nonce'),
        'isLoggedIn'         => $is_logged_in,
        'userId'             => $user_id,
        'userName'           => $user_name,
        'userAvatar'         => $user_avatar,
        'userRoom'           => $user_room,
        'initialRoom'        => $requested_room,
        'initialMode'        => $requested_mode === 'host' ? 'host' : 'watch',
        'placeId'            => $place_id,
        'placeName'          => $place_name,
        'placeAddress'       => $place_address,
        'initialStreams'     => $active_streams,
        'initialHostInfo'    => $initial_host,
        'flowerBalance'      => $flower_balance,
        'giftCatalog'        => array_values($gift_catalog),
        'topupPackages'      => $topup_packages,
        'levelsUrl'          => $pmpro_levels_url,
        'mapsUrl'            => home_url('/maps/'),
    ]); ?>;
</script>
<script src="https://unpkg.com/peerjs@1.5.4/dist/peerjs.min.js"></script>
<script src="<?php echo esc_url(get_stylesheet_directory_uri() . '/assets-enishi/js/pt-live.js?v=' . filemtime(get_stylesheet_directory() . '/assets-enishi/js/pt-live.js')); ?>"></script>

<?php get_footer(); ?>