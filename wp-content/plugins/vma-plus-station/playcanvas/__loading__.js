pc.script.createLoadingScreen(function (app) {
    var showSplash = function () {
        var wrapper = document.createElement('div');
        wrapper.id = 'application-splash-wrapper';
        document.body.appendChild(wrapper);

        var splash = document.createElement('div');
        splash.id = 'application-splash';
        wrapper.appendChild(splash);

        var badge = document.createElement('div');
        badge.className = 'oc-loader-badge';
        badge.textContent = 'METAVERSE 3D';
        splash.appendChild(badge);

        var logo = document.createElement('img');
        var host = window.location.origin;
        if (!host.includes('launch.playcanvas')) {
            logo.src = PLUGIN_URL + 'station-wide.png';
        }
        logo.alt = 'Metaverse Space';
        logo.onerror = function () {
            logo.style.display = 'none';
        };
        splash.appendChild(logo);

        var container = document.createElement('div');
        container.id = 'progress-bar-container';
        splash.appendChild(container);

        var bar = document.createElement('div');
        bar.id = 'progress-bar';
        container.appendChild(bar);

        var status = document.createElement('div');
        status.id = 'oc-loader-status';
        status.textContent = 'Entering virtual space...';
        splash.appendChild(status);
    };

    var showSplashAgain = function () {
        var splash = document.getElementById('application-splash-wrapper');
        if (!splash) return;
        splash.style.display = 'flex';
        splash.style.pointerEvents = 'auto';
        requestAnimationFrame(function () {
            splash.style.opacity = '1';
        });
    };

    var hideSplash = function () {
        var splash = document.getElementById('application-splash-wrapper');
        if (!splash) return;
        splash.style.opacity = '0';
        splash.style.pointerEvents = 'none';
        setTimeout(function () {
            if (splash) {
                splash.style.display = 'none';
            }
        }, 450);
    };

    var setProgress = function (value) {
        var bar = document.getElementById('progress-bar');
        var status = document.getElementById('oc-loader-status');
        value = Math.min(1, Math.max(0, value));
        if (bar) {
            bar.style.width = (value * 100) + '%';
        }
        if (status) {
            status.textContent = 'Loading 3D space... ' + Math.round(value * 100) + '%';
        }
    };

    var createCss = function () {
        var css = [
            '#application-splash-wrapper {',
            '    position: fixed;',
            '    inset: 0;',
            '    z-index: 1000;',
            '    display: flex;',
            '    align-items: center;',
            '    justify-content: center;',
            '    background: radial-gradient(circle at 50% 35%, #181824 0%, #09090b 70%);',
            '    transition: opacity 0.45s ease;',
            '}',
            '#application-splash {',
            '    width: 300px;',
            '    max-width: 82vw;',
            '    display: flex;',
            '    flex-direction: column;',
            '    align-items: center;',
            '    gap: 16px;',
            '    text-align: center;',
            '}',
            '.oc-loader-badge {',
            '    font-size: 11px;',
            '    font-weight: 600;',
            '    letter-spacing: 0.16em;',
            '    color: #a1a1aa;',
            '    padding: 5px 12px;',
            '    border-radius: 9999px;',
            '    border: 1px solid rgba(255, 255, 255, 0.12);',
            '    background: rgba(255, 255, 255, 0.04);',
            '}',
            '#application-splash img {',
            '    max-width: 220px;',
            '    width: 100%;',
            '    height: auto;',
            '    opacity: 0.92;',
            '}',
            '#progress-bar-container {',
            '    width: 100%;',
            '    height: 3px;',
            '    border-radius: 9999px;',
            '    overflow: hidden;',
            '    background-color: rgba(255, 255, 255, 0.1);',
            '}',
            '#progress-bar {',
            '    width: 0%;',
            '    height: 100%;',
            '    border-radius: 9999px;',
            '    background: linear-gradient(90deg, #6366f1 0%, #a855f7 50%, #ec4899 100%);',
            '    transition: width 0.18s ease;',
            '}',
            '#oc-loader-status {',
            '    font-size: 12px;',
            '    color: #71717a;',
            '    letter-spacing: 0.02em;',
            '}'
        ].join('\n');

        var style = document.createElement('style');
        style.type = 'text/css';
        if (style.styleSheet) {
            style.styleSheet.cssText = css;
        } else {
            style.appendChild(document.createTextNode(css));
        }
        document.head.appendChild(style);
    };

    createCss();
    showSplash();

    app.on('preload:end', function () {
        app.off('preload:progress');
    });
    app.on('preload:progress', setProgress);
    app.on('SceneManager:sceneChangeStart', showSplashAgain);
    app.on('SceneManager:sceneChangeComplete', function () {
        setTimeout(hideSplash, 120);
    });
});
