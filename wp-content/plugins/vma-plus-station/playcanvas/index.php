<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ?: 'en' ); ?>">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, minimum-scale=1, user-scalable=no, viewport-fit=cover" />
    <meta charset="utf-8">
    <?php
    $playcanvas_ver = defined( 'PLUGIN_VERSION' ) ? PLUGIN_VERSION : '2.1.2';
    $site_name      = get_bloginfo( 'name' ) ?: 'Metaverse';
    $back_url       = home_url( '/maps/' );
    echo '<link rel="stylesheet" href="' . esc_url( plugins_url( '/styles.css', __FILE__ ) . '?ver=' . rawurlencode( $playcanvas_ver ) ) . '" type="text/css" media="screen" />' . "\n";
    echo '<link rel="manifest" href="' . esc_url( plugins_url( '/manifest.json', __FILE__ ) ) . '" />' . "\n";
    ?>
    <style></style>
    <title><?php echo esc_html( $site_name . ' — Metaverse 3D' ); ?></title>
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'playcanvas-stable.min.js' ); ?>"></script>
    <script>
        var PLUGIN_URL = "<?php echo esc_url( plugin_dir_url( __FILE__ ) ); ?>";
        var SCENE_PATH = "2052152.json";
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

if ( vmaplus_option_is_iterable( $options ) ) : ?>
<div class="oc-poster-data" aria-hidden="true">
    <?php
    $index = 1;
    while ( $index <= 18 ) :
        $img_val = ! empty( $options[ 'poster_image' . $index ] ) ? $options[ 'poster_image' . $index ] : '';
        $url_val = ! empty( $options[ 'poster_url' . $index ] ) ? ensureHttps( $options[ 'poster_url' . $index ] ) : '';
        ?>
        <div id="<?php echo esc_attr( 'Poster' . $index . '_image' ); ?>"><?php echo esc_html( $img_val ); ?></div>
        <div id="<?php echo esc_attr( 'Poster' . $index . '_url' ); ?>"><?php echo esc_html( $url_val ); ?></div>
        <?php
        $index++;
    endwhile;
    ?>
</div>
<?php endif; ?>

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

            <div class="oc-pill oc-space-pill">
                <span class="oc-live-dot" aria-hidden="true"></span>
                <span class="oc-space-title"><?php echo esc_html( $site_name ); ?> · Metaverse</span>
            </div>
        </div>

        <div class="oc-hud-actions">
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
    <script src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . '__loading__.js' ); ?>"></script>
    <script src="<?php echo esc_url( plugin_dir_url( __DIR__ ) . 'bootstrap.bundle.js' ); ?>"></script>
</body>
</html>
