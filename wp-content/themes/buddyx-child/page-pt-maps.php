<?php
/**
 * Template Name: Google Map Home
 *
 * @package BuddyX_Child
 */

get_header();
?>
<style>
.gm-popup-tabs {
    display: flex !important;
}
.gm-popup-tabs > .gm-popup-tab.gm-live-btn,
.gm-popup-tabs > .gm-live-btn {
    order: -10 !important;
}
</style>
<script>
window.gmUserLoggedIn = <?php echo is_user_logged_in() ? 'true' : 'false'; ?>;
var gmUserLoggedIn = window.gmUserLoggedIn;
window.gmLivePageUrl = <?php echo wp_json_encode(home_url('/video/')); ?>;
(function () {
    function ensureLiveTabFirst(root) {
        var tabsList = (root || document).querySelectorAll('.gm-popup-tabs');
        for (var i = 0; i < tabsList.length; i++) {
            var tabs = tabsList[i];
            var liveBtn = tabs.querySelector('.gm-live-btn');
            if (liveBtn && tabs.firstElementChild !== liveBtn) {
                tabs.insertBefore(liveBtn, tabs.firstElementChild);
            }
        }
    }
    function bootLiveTabObserver() {
        ensureLiveTabFirst(document);
        var target = document.body || document.documentElement;
        if (target && typeof MutationObserver === 'function' && !window._ptLiveTabObserverInstalled) {
            window._ptLiveTabObserverInstalled = true;
            new MutationObserver(function () {
                ensureLiveTabFirst(document);
            }).observe(target, { childList: true, subtree: true });
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootLiveTabObserver);
    } else {
        bootLiveTabObserver();
    }
    document.addEventListener('buddynext:navigated', bootLiveTabObserver);
})();
</script>

<div class="google-map-section">

    <div class="google-map-container" id="google-map-container">
        <!-- Bộ lọc danh mục nhanh kiểu Google Maps -->
        <div class="top-categories">

            <button type="button" class="cat-btn" data-type="restaurant">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">🍜</span> <span class="cat-label">Restaurants</span>
            </button>

            <button type="button" class="cat-btn" data-type="lodging">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">🏨</span> <span class="cat-label">Hotels</span>
            </button>

            <button type="button" class="cat-btn" data-type="cafe">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">☕</span> <span class="cat-label">Coffee</span>
            </button>

            <button type="button" class="cat-btn" data-type="shopping_mall">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">🛍</span> <span class="cat-label">Shopping</span>
            </button>

            <button type="button" class="cat-btn" data-type="gas_station">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">⛽</span> <span class="cat-label">Gas</span>
            </button>

            <button type="button" class="cat-btn" data-type="pharmacy">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">💊</span> <span class="cat-label">Pharmacy</span>
            </button>

            <button type="button" class="cat-btn" data-type="atm">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">🏧</span> <span class="cat-label">ATM</span>
            </button>

            <button type="button" class="cat-btn" data-type="parking">
                <span class="cat-emoji notranslate" translate="no" aria-hidden="true">🅿️</span> <span class="cat-label">Parking</span>
            </button>

        </div>

        <div class="search-wrapper" id="search-wrapper">
            <div class="map-search-box">
                <input
                    id="pac-input"
                    type="text"
                    placeholder="Search Google Maps"
                    autocomplete="off">
                <button type="button" class="clear-search-btn" id="clear-search-btn" title="Clear search" aria-label="Clear search" style="display: none;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
                <button type="button" class="find-btn" id="find-btn" title="Search" aria-label="Search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </button>
                <button type="button" class="directions-open-btn" id="directions-open-btn" title="Directions" aria-label="Directions">
                    <i class="fa-solid fa-diamond-turn-right"></i>
                </button>
                <button type="button" class="ai-search-btn" id="ai-search-btn" title="Search with Gemini" aria-label="Search with Gemini">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                        <path
                            d="M12 2C12 7.52 16.48 12 22 12
                            C16.48 12 12 16.48 12 22
                            C12 16.48 7.52 12 2 12
                            C7.52 12 12 7.52 12 2Z"
                            fill="currentColor" />
                    </svg>
                </button>
            </div>

            <div class="result-wrapper">

                <div id="gm-place-popup" class="gm-place-popup"></div>

                <div id="result-panel">

                    <!-- Bảng Chỉ đường (Directions Panel) kiểu Google Maps -->
                    <div id="gm-directions-panel" class="gm-directions-panel" style="display: none;">
                        <div class="gm-dir-header">
                            <div class="gm-dir-modes">
                                <button type="button" class="gm-dir-mode active" data-mode="DRIVING" title="Driving">
                                    <i class="fa-solid fa-car"></i>
                                </button>
                                <button type="button" class="gm-dir-mode" data-mode="TWO_WHEELER" title="Motorcycle">
                                    <i class="fa-solid fa-motorcycle"></i>
                                </button>
                                <button type="button" class="gm-dir-mode" data-mode="TRANSIT" title="Transit">
                                    <i class="fa-solid fa-bus"></i>
                                </button>
                                <button type="button" class="gm-dir-mode" data-mode="WALKING" title="Walking">
                                    <i class="fa-solid fa-person-walking"></i>
                                </button>
                                <button type="button" class="gm-dir-mode" data-mode="BICYCLING" title="Cycling">
                                    <i class="fa-solid fa-bicycle"></i>
                                </button>
                            </div>
                            <button type="button" id="gm-dir-close" class="gm-dir-close" title="Close directions" aria-label="Close directions">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>

                        <div class="gm-dir-inputs">
                            <div class="gm-dir-icons">
                                <i class="fa-regular fa-circle gm-dir-start-icon"></i>
                                <span class="gm-dir-dots"></span>
                                <i class="fa-solid fa-location-dot gm-dir-end-icon"></i>
                            </div>
                            <div class="gm-dir-fields">
                                <div class="gm-dir-field-row">
                                    <input type="text" id="gm-dir-origin" placeholder="Choose starting point, or click on the map..." autocomplete="off">
                                    <button type="button" id="gm-dir-use-gps" class="gm-dir-gps-btn" title="Use my current location">
                                        <i class="fa-solid fa-location-crosshairs"></i>
                                    </button>
                                </div>
                                <div class="gm-dir-field-row">
                                    <input type="text" id="gm-dir-dest" placeholder="Choose destination..." autocomplete="off">
                                </div>
                            </div>
                            <button type="button" id="gm-dir-swap" class="gm-dir-swap-btn" title="Reverse starting point and destination">
                                <i class="fa-solid fa-arrow-right-arrow-left fa-rotate-90"></i>
                            </button>
                        </div>

                        <div class="gm-dir-actions">
                            <button type="button" id="gm-dir-search-btn" class="gm-dir-submit-btn">
                                <i class="fa-solid fa-route"></i> Get Directions
                            </button>
                            <button type="button" id="gm-dir-clear-btn" class="gm-dir-clear-route-btn">
                                Clear
                            </button>
                        </div>

                        <div id="gm-dir-summary" class="gm-dir-summary" style="display: none;"></div>
                        <div id="gm-dir-steps" class="gm-dir-steps"></div>
                    </div>

                    <div id="results" class="results-style"></div>

                </div>

                <button type="button" id="toggle-results" aria-label="Toggle Results Panel">
                    <i class="fa-solid fa-chevron-left"></i>
                </button>

            </div>

            <!-- GEMINI RESULT -->
            <div id="ai-result-panel" class="ai-result-panel">

                <div class="ai-result-header">

                    <div class="ai-result-title">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                        <span>Gemini AI</span>
                    </div>

                    <button
                        id="close-ai-result"
                        class="ai-close-btn"
                        type="button"
                        aria-label="Close Gemini Result">
                        <i class="fa-solid fa-xmark"></i>
                    </button>

                </div>

                <div
                    id="ai-result-content"
                    class="ai-result-content">
                </div>

            </div>
            <!-- END GEMINI RESULT -->

        </div>

        <div id="map"></div>

        <button type="button" id="gm-search-area-btn" class="gm-search-area-btn" style="display: none;">
            <i class="fa-solid fa-magnifying-glass"></i> Search this area
        </button>

        <!-- Nút bật/tắt các công cụ bản đồ góc phải dưới -->
        <button type="button" id="gm-controls-toggle-btn" class="gm-control-btn gm-controls-toggle-btn" title="Map Controls" aria-label="Map Controls" aria-expanded="false">
            <i class="fa-solid fa-sliders"></i>
        </button>

        <!-- Cụm nút điều khiển kiểu Google Maps góc phải dưới -->
        <div class="gm-map-controls">
            <button type="button" id="gm-my-location-btn" class="gm-control-btn" title="Your Location" aria-label="Your Location">
                <i class="fa-solid fa-location-crosshairs"></i>
            </button>
            <div class="gm-zoom-group">
                <button type="button" id="gm-zoom-in-btn" class="gm-control-btn" title="Zoom in" aria-label="Zoom in">
                    <i class="fa-solid fa-plus"></i>
                </button>
                <button type="button" id="gm-zoom-out-btn" class="gm-control-btn" title="Zoom out" aria-label="Zoom out">
                    <i class="fa-solid fa-minus"></i>
                </button>
            </div>
            <button type="button" id="gm-streetview-btn" class="gm-control-btn" title="Toggle Street View" aria-label="Toggle Street View">
                <i class="fa-solid fa-street-view"></i>
            </button>
            <button type="button" id="gm-fullscreen-btn" class="gm-control-btn" title="Toggle Fullscreen" aria-label="Toggle Fullscreen">
                <i class="fa-solid fa-expand"></i>
            </button>
        </div>

        <div class="map-layers-control">
            <button type="button" id="layers-toggle">
                <i class="fa-solid fa-layer-group"></i>
                Layers
            </button>

            <div id="layers-menu">
                <label>
                    <input type="checkbox" id="traffic-layer">
                    Traffic
                </label>

                <label>
                    <input type="checkbox" id="transit-layer">
                    Transit
                </label>

                <label>
                    <input type="checkbox" id="bike-layer">
                    Bicycle
                </label>

                <hr>

                <label>
                    <input type="radio" name="maptype" value="roadmap" checked>
                    Roadmap
                </label>

                <label>
                    <input type="radio" name="maptype" value="satellite">
                    Satellite
                </label>

                <label>
                    <input type="radio" name="maptype" value="hybrid">
                    Hybrid
                </label>

                <label>
                    <input type="radio" name="maptype" value="terrain">
                    Terrain
                </label>
            </div>
        </div>
    </div>

</div>

<!-- Dialog Message (Gửi tin nhắn cho chủ quán qua BuddyPress / BuddyX) -->
<div id="gmMessageDialog" class="gm-message-dialog">

    <div class="gm-message-modal">

        <div class="gm-message-header">

            <h3>
                <i class="fa-solid fa-paper-plane"></i>
                <span>Message Place Owner</span>
            </h3>

            <button type="button" id="gmMessageClose" aria-label="Close Message Dialog">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <div class="gm-message-body">

            <div class="gm-message-place-summary">
                <div class="gm-message-place-icon">
                    <i class="fa-solid fa-mug-hot"></i>
                </div>
                <div class="gm-message-place-meta">
                    <div id="gmMessagePlaceName" class="gm-message-place-name">Place Name</div>
                    <div id="gmMessagePlaceAddress" class="gm-message-place-address"></div>
                </div>
            </div>

            <!-- Trạng thái chủ quán trong hệ thống -->
            <div id="gmMessageOwnerBox" class="gm-message-owner-box">
                <div class="gm-message-owner-loading">
                    <i class="fa-solid fa-spinner fa-spin"></i>
                    <span>Checking place owner in the system...</span>
                </div>
            </div>

            <form id="gmMessageForm" class="gm-message-form">
                <div class="gm-message-field">
                    <label for="gmMessageSubject">Subject</label>
                    <input
                        type="text"
                        id="gmMessageSubject"
                        name="subject"
                        placeholder="Enter message subject..."
                        autocomplete="off">
                </div>

                <div class="gm-message-field">
                    <label for="gmMessageText">Message <span class="required">*</span></label>
                    <textarea
                        id="gmMessageText"
                        name="message"
                        rows="3"
                        placeholder="Write your message to the place owner..."
                        required></textarea>
                </div>

                <!-- Lịch sử tin nhắn cũ với chủ quán (chỉ hiển thị khi Verified in System) -->
                <div id="gmMessageHistoryWrap" class="gm-message-history-wrap notranslate" translate="no" style="display: none;">
                    <div class="gm-message-history-header notranslate" translate="no">
                        <span class="gm-message-history-title notranslate" translate="no">
                            <i class="fa-regular fa-comments"></i>
                            <span>Previous Messages</span>
                            <span class="gm-history-live-badge" title="Realtime sync active">
                                <span class="gm-history-live-dot"></span> Live
                            </span>
                        </span>
                        <span id="gmMessageHistoryCount" class="gm-message-history-count notranslate" translate="no"></span>
                    </div>
                    <div id="gmMessageHistoryList" class="gm-message-history-list notranslate" translate="no"></div>
                </div>

                <div id="gmMessageStatus" class="gm-message-status" style="display: none;"></div>

                <div class="gm-message-actions">
                    <button type="button" id="gmMessageCancelBtn" class="gm-message-cancel-btn">
                        Cancel
                    </button>
                    <button type="submit" id="gmMessageSendBtn" class="gm-message-send-btn">
                        <i class="fa-solid fa-paper-plane"></i>
                        <span>Send Message</span>
                    </button>
                </div>
            </form>

        </div>

    </div>

</div>

<!-- Dialog Place Live Streams -->
<div id="gmPlaceLiveDialog" class="gm-place-live-dialog">
    <div class="gm-place-live-modal">
        <div class="gm-place-live-header">
            <h3>
                <span class="gm-live-dot"></span>
                <span id="gmPlaceLiveTitle">Live Streams</span>
            </h3>
            <button type="button" id="gmPlaceLiveClose" aria-label="Close Live Dialog">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div id="gmPlaceLiveList" class="gm-place-live-list"></div>
        <div class="gm-place-live-footer">
            <button type="button" id="gmPlaceLiveStartBtn" class="gm-place-live-start-btn">
                <i class="fa-solid fa-video"></i>
                <span>Start Livestream Here</span>
            </button>
        </div>
    </div>
</div>

<!-- Dialog Picture -->
<div id="gmPictureDialog" class="gm-picture-dialog">

    <div class="gm-picture-modal">

        <div class="gm-picture-header">

            <h3>
                <i class="fa-solid fa-images"></i>
                Place Pictures
            </h3>

            <button
                type="button"
                id="gmUploadPhotoBtn"
                class="gm-upload-btn">
                <i class="fa-solid fa-upload"></i>
                Upload
            </button>

            <input
                type="file"
                id="gmUploadPhotoFile"
                accept="image/*"
                hidden>

            <button type="button" id="gmPictureClose" aria-label="Close Picture Dialog">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <div class="gm-picture-body">

            <div id="gmPictureContent">

                <div class="gm-empty">
                    No pictures loaded
                </div>

            </div>

        </div>

    </div>

</div>

<!-- Lightbox xem ảnh phóng to -->
<div id="gmLightboxDialog" class="gm-lightbox-dialog">
    <button type="button" id="gmLightboxClose" class="gm-lightbox-close" aria-label="Close Lightbox">
        <i class="fa-solid fa-xmark"></i>
    </button>
    <button type="button" id="gmLightboxPrev" class="gm-lightbox-nav gm-lightbox-prev" aria-label="Previous Image">
        <i class="fa-solid fa-chevron-left"></i>
    </button>
    <div class="gm-lightbox-content">
        <img id="gmLightboxImg" src="" alt="Place photo">
        <div id="gmLightboxCaption" class="gm-lightbox-caption"></div>
    </div>
    <button type="button" id="gmLightboxNext" class="gm-lightbox-nav gm-lightbox-next" aria-label="Next Image">
        <i class="fa-solid fa-chevron-right"></i>
    </button>
</div>

<!-- Dialog Video -->
<div id="gmVideoDialog" class="gm-video-dialog">

    <div class="gm-video-modal">

        <div class="gm-video-header">

            <h3>
                <i class="fa-solid fa-video"></i>
                Place Videos
            </h3>

            <button
                type="button"
                id="gmUploadVideoBtn"
                class="gm-upload-btn">
                <i class="fa-solid fa-upload"></i>
                Upload
            </button>

            <input
                type="file"
                id="gmUploadVideoFile"
                accept="video/*"
                hidden>

            <button type="button" id="gmVideoClose" aria-label="Close Video Dialog">
                <i class="fa-solid fa-xmark"></i>
            </button>

        </div>

        <div class="gm-video-body">

            <div id="gmVideoContent">

                <div class="gm-empty">
                    No Video loaded
                </div>

            </div>

        </div>

    </div>

</div>

<!-- Dialog Login Required -->
<div id="gmLoginRequiredDialog" class="gm-login-dialog">

    <div class="gm-login-dialog-content">

        <button
            type="button"
            id="gmLoginDialogClose"
            class="gm-login-dialog-close"
            aria-label="Close Login Dialog"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="gm-login-dialog-icon">
            <i class="fa-solid fa-lock"></i>
        </div>

        <h3>Login Required</h3>

        <p id="gmLoginRequiredText">
            Please log in to send a message or upload a video or picture.
        </p>

        <div id="gmNextendGoogleLogin">

            <?php
            if ( shortcode_exists( 'nextend_social_login' ) ) {
                echo do_shortcode( '[nextend_social_login provider="google"]' );
            } else {
                echo '<a class="button gm-login-btn" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Log In</a>';
            }
            ?>

        </div>

    </div>

</div>

<?php get_footer(); ?>