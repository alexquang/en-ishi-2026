/**
 * EN-ISHI LIVESTREAM STUDIO & VIEWER CONTROLLER (Channel -> Video)
 * Supports LiveKit WebRTC Streaming + Local Camera Preview Fallback + Real-Time Chat & Reactions
 */
(function () {
    'use strict';

    const cfg = window.ptLiveConfig || {};
    const ajaxUrl = cfg.ajaxUrl || '/wp-admin/admin-ajax.php';
    const restTokenUrl = cfg.restTokenUrl || '/wp-json/enishi/v1/livekit-token';

    const state = {
        mode: cfg.initialMode || 'watch', // 'watch' | 'host'
        roomName: cfg.initialRoom || 'enishi-main',
        isLive: false,
        isPreviewing: false,
        camEnabled: true,
        micEnabled: true,
        screenSharing: false,
        lkRoom: null,
        hlsInstance: null,
        mediaRecorder: null,
        chunkSeq: 0,
        chunkPollTimer: null,
        lastChunkSeq: -1,
        frameViewerSeq: 0,
        roomHasFrame: false,
        livekitFailed: false,
        localStream: null,
        screenStream: null,
        uptimeSeconds: 0,
        uptimeTimer: null,
        heartbeatTimer: null,
        chatPollTimer: null,
        lastChatId: 0,
        seenChatIds: new Set(),
        seenGiftIds: new Set(),
        selectedGiftId: (Array.isArray(cfg.giftCatalog) && cfg.giftCatalog[0] ? cfg.giftCatalog[0].id : 'rose'),
        flowerBalance: Number(cfg.flowerBalance || 0),
        isSendingGift: false,
        activeCategoryFilter: 'all',
        streams: Array.isArray(cfg.initialStreams) ? cfg.initialStreams : [],
        currentHostInfo: cfg.initialHostInfo || null,
        sessionEnded: false,
        viewerWasLive: false,
        viewerStreamClosed: false,
    };

    const els = {};

    function cacheElements() {
        els.modeWatchBtn = document.getElementById('ptlive-mode-watch');
        els.modeHostBtn = document.getElementById('ptlive-mode-host');
        els.videoMount = document.getElementById('ptlive-video-mount');
        els.standbyOverlay = document.getElementById('ptlive-standby-overlay');
        els.standbyTitle = document.getElementById('ptlive-standby-title');
        els.standbyDesc = document.getElementById('ptlive-standby-desc');
        els.standbyPrimaryBtn = document.getElementById('ptlive-standby-primary-btn');
        els.standbyCloseXBtn = document.getElementById('ptlive-standby-close-x');
        els.standbyExitBtn = document.getElementById('ptlive-standby-exit-btn');
        els.statusBadge = document.getElementById('ptlive-status-badge');
        els.viewerCount = document.getElementById('ptlive-viewer-count');
        els.uptimeDisplay = document.getElementById('ptlive-uptime');
        els.roomTag = document.getElementById('ptlive-room-tag');
        els.chatRoomTag = document.getElementById('ptlive-chat-room-tag');
        els.reactionsLayer = document.getElementById('ptlive-reactions-layer');

        // Host controls
        els.hostControlsGroup = document.getElementById('ptlive-host-controls');
        els.previewBtn = document.getElementById('ptlive-btn-preview');
        els.startLiveBtn = document.getElementById('ptlive-btn-start');
        els.stopLiveBtn = document.getElementById('ptlive-btn-stop');
        els.toggleCamBtn = document.getElementById('ptlive-btn-cam');
        els.toggleMicBtn = document.getElementById('ptlive-btn-mic');
        els.shareScreenBtn = document.getElementById('ptlive-btn-screen');
        els.studioSetupPanel = document.getElementById('ptlive-studio-setup');

        // Inputs in Studio Setup
        els.streamTitleInput = document.getElementById('ptlive-input-title');
        els.streamCategorySelect = document.getElementById('ptlive-input-category');
        els.cameraSelect = document.getElementById('ptlive-select-camera');
        els.micSelect = document.getElementById('ptlive-select-mic');
        els.hlsUrlInput = document.getElementById('ptlive-input-hls-url');
        els.isPaidCheckbox = document.getElementById('ptlive-input-is-paid');
        els.paidFeeWrap = document.getElementById('ptlive-paid-fee-wrap');
        els.paidFeeInput = document.getElementById('ptlive-input-fee');

        // Paid Stream Paywall
        els.paywallOverlay = document.getElementById('ptlive-paywall-overlay');
        els.paywallFee = document.getElementById('ptlive-paywall-fee');
        els.unlockStreamBtn = document.getElementById('ptlive-btn-unlock-stream');
        els.paywallTopupBtn = document.getElementById('ptlive-paywall-topup-btn');

        // Streamer Info Bar
        els.streamerAvatar = document.getElementById('ptlive-streamer-avatar');
        els.streamTitleDisplay = document.getElementById('ptlive-stream-title-display');
        els.streamerName = document.getElementById('ptlive-streamer-name');
        els.streamCategoryDisplay = document.getElementById('ptlive-stream-category-display');
        els.followBtn = document.getElementById('ptlive-btn-follow');
        els.shareLinkBtn = document.getElementById('ptlive-btn-share-link');
        els.fullscreenBtn = document.getElementById('ptlive-btn-fullscreen');
        els.closeLiveBtn = document.getElementById('ptlive-btn-close-live');

        // Chat
        els.chatMessages = document.getElementById('ptlive-chat-messages');
        els.chatForm = document.getElementById('ptlive-chat-form');
        els.chatInput = document.getElementById('ptlive-chat-input');

        // Directory
        els.streamsGrid = document.getElementById('ptlive-streams-grid');
        els.activeTotalCount = document.getElementById('ptlive-active-total-count');
        els.toast = document.getElementById('ptlive-toast');

        // Virtual Gifting & Top Donate
        els.flowerBalance = document.getElementById('ptlive-flower-balance');
        els.sessionGifts = document.getElementById('ptlive-session-gifts');
        els.giftSelector = document.getElementById('ptlive-gift-selector');
        els.hostSelfGiftNote = document.getElementById('ptlive-host-self-gift-note');
        els.sendGiftBtn = document.getElementById('ptlive-btn-send-gift');
        els.openTopupBtn = document.getElementById('ptlive-btn-open-topup');
        els.topupModal = document.getElementById('ptlive-topup-modal');
        els.topupDesc = document.getElementById('ptlive-topup-desc');
        els.giftBannerLayer = document.getElementById('ptlive-gift-banner-layer');
        els.topDonorsList = document.getElementById('ptlive-top-donors-list');
    }

    function showToast(msg) {
        if (!els.toast) return;
        els.toast.textContent = msg;
        els.toast.classList.add('is-visible');
        clearTimeout(els.toast._timer);
        els.toast._timer = setTimeout(() => {
            els.toast.classList.remove('is-visible');
        }, 3200);
    }

    function formatDuration(sec) {
        const hrs = Math.floor(sec / 3600);
        const mins = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        const pad = (n) => (n < 10 ? '0' + n : '' + n);
        return hrs > 0
            ? `${pad(hrs)}:${pad(mins)}:${pad(s)}`
            : `${pad(mins)}:${pad(s)}`;
    }

    function startUptimeClock(initialSeconds = 0) {
        stopUptimeClock();
        state.uptimeSeconds = initialSeconds;
        if (els.uptimeDisplay) {
            els.uptimeDisplay.textContent = formatDuration(state.uptimeSeconds);
        }
        state.uptimeTimer = setInterval(() => {
            state.uptimeSeconds += 1;
            if (els.uptimeDisplay) {
                els.uptimeDisplay.textContent = formatDuration(state.uptimeSeconds);
            }
        }, 1000);
    }

    function stopUptimeClock() {
        if (state.uptimeTimer) {
            clearInterval(state.uptimeTimer);
            state.uptimeTimer = null;
        }
        if (els.uptimeDisplay) {
            els.uptimeDisplay.textContent = '00:00';
        }
    }

    function syncHudCloseButtonVisibility() {
        if (!els.closeLiveBtn) return;
        const hasActiveMedia = !!(
            state.isLive ||
            state.isPreviewing ||
            state.viewerWasLive ||
            state.hlsInstance ||
            state.lkRoom ||
            (els.videoMount && els.videoMount.children.length > 0) ||
            (els.paywallOverlay && els.paywallOverlay.style.display === 'flex')
        );
        els.closeLiveBtn.style.display = hasActiveMedia ? 'inline-flex' : 'none';
    }

    function resetStandbyCopyForCurrentMode() {
        if (state.mode === 'host') {
            if (els.standbyTitle) els.standbyTitle.textContent = 'Livestream Studio (Go Live)';
            if (els.standbyDesc) {
                els.standbyDesc.textContent =
                    'Test your Camera & Microphone with "Camera Preview" or click "Start Live" to begin broadcasting right away.';
            }
            if (els.standbyPrimaryBtn) {
                els.standbyPrimaryBtn.innerHTML = '<i class="fa-solid fa-tower-broadcast"></i> Start Livestream';
            }
        } else {
            if (els.standbyTitle) els.standbyTitle.textContent = 'Welcome to the Video Livestream Channel';
            if (els.standbyDesc) {
                els.standbyDesc.textContent =
                    'Select an active channel below to watch, or switch to "Go Live" mode to start your own broadcast.';
            }
            if (els.standbyPrimaryBtn) {
                els.standbyPrimaryBtn.innerHTML = '<i class="fa-solid fa-video"></i> Go Live Now';
            }
        }
    }

    function setEndedOverlayState(ended, customTitle, customDesc) {
        state.sessionEnded = !!ended;
        const wrapper = document.querySelector('.ptlive-wrapper');
        if (wrapper) {
            wrapper.classList.toggle('is-stream-ended', !!ended);
        }
        if (els.standbyOverlay) {
            els.standbyOverlay.classList.toggle('is-ended', !!ended);
        }
        if (els.standbyCloseXBtn) {
            els.standbyCloseXBtn.style.display = ended ? 'inline-flex' : 'none';
        }
        if (els.standbyExitBtn) {
            els.standbyExitBtn.style.display = ended ? 'inline-flex' : 'none';
        }
        if (ended) {
            if (els.standbyTitle) {
                els.standbyTitle.textContent = customTitle || 'Phiên Live Stream đã kết thúc';
            }
            if (els.standbyDesc) {
                els.standbyDesc.textContent =
                    customDesc ||
                    'Nhấn nút ✕ hoặc "Tắt Live Stream" để đóng màn hình kết thúc, hoặc bắt đầu một phiên Live mới.';
            }
        } else {
            resetStandbyCopyForCurrentMode();
        }
        syncHudCloseButtonVisibility();
    }

    function closeStreamInPlace(showClosedToast = true) {
        stopHeartbeat();
        stopUptimeClock();
        stopChunkRecorder();
        stopChunkViewer();
        stopFrameBroadcaster();
        stopPeerHost();
        destroyHlsPlayer();
        stopLocalStreams();
        if (state.lkRoom) {
            try {
                state.lkRoom.disconnect();
            } catch (e) {}
            state.lkRoom = null;
        }
        state.isLive = false;
        state.viewerWasLive = false;
        state.viewerStreamClosed = true;
        state.lockedStreamMeta = null;

        if (els.paywallOverlay) {
            els.paywallOverlay.style.display = 'none';
        }
        if (els.videoMount) {
            els.videoMount.innerHTML = '';
            els.videoMount.style.backgroundImage = '';
        }
        if (els.viewerCount) {
            els.viewerCount.textContent = '0';
        }
        if (els.startLiveBtn) {
            els.startLiveBtn.disabled = false;
            els.startLiveBtn.style.display = 'inline-flex';
        }
        if (els.stopLiveBtn) {
            els.stopLiveBtn.style.display = 'none';
        }
        if (els.standbyOverlay) {
            els.standbyOverlay.classList.remove('is-hidden');
        }

        document.querySelectorAll('.ptlive-stream-card.is-watching').forEach((card) => {
            card.classList.remove('is-watching');
        });

        setEndedOverlayState(false);
        updateStatusUI(false, 'OFFLINE');
        syncHudCloseButtonVisibility();

        if (showClosedToast) {
            showToast('Đã đóng Live Stream.');
        }
    }

    function stopFrameBroadcaster() {
        if (state.framePushTimer) {
            clearInterval(state.framePushTimer);
            state.framePushTimer = null;
        }
    }

    function stopPeerHost() {
        if (state.hostPeer) {
            try {
                state.hostPeer.destroy();
            } catch (e) {}
            state.hostPeer = null;
        }
    }

    function updateStatusUI(isLive, statusText) {
        const wrapper = document.querySelector('.ptlive-wrapper');
        if (wrapper) {
            wrapper.classList.toggle('is-room-live', !!isLive);
        }
        if (!els.statusBadge) return;
        if (isLive) {
            els.statusBadge.classList.add('is-live');
            els.statusBadge.innerHTML = `<span class="ptlive-dot"></span> ${statusText || 'LIVE'}`;
        } else {
            els.statusBadge.classList.remove('is-live');
            els.statusBadge.innerHTML = `<i class="fa-solid fa-circle-pause"></i> ${statusText || 'OFFLINE'}`;
        }
        syncHudCloseButtonVisibility();
    }

    function setStatusBadge(isLive, statusText) {
        updateStatusUI(isLive, statusText);
    }

    /* ----------------------------------------------------------------------
       MEDIA DEVICES (CAMERA & MICROPHONE)
       ---------------------------------------------------------------------- */
    async function populateDevices() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            const videoInputs = devices.filter((d) => d.kind === 'videoinput');
            const audioInputs = devices.filter((d) => d.kind === 'audioinput');

            if (els.cameraSelect && videoInputs.length > 0) {
                const currentCam = els.cameraSelect.value;
                els.cameraSelect.innerHTML = videoInputs
                    .map((d, idx) => `<option value="${d.deviceId}">${d.label || 'Camera ' + (idx + 1)}</option>`)
                    .join('');
                if (currentCam) els.cameraSelect.value = currentCam;
            }

            if (els.micSelect && audioInputs.length > 0) {
                const currentMic = els.micSelect.value;
                els.micSelect.innerHTML = audioInputs
                    .map((d, idx) => `<option value="${d.deviceId}">${d.label || 'Microphone ' + (idx + 1)}</option>`)
                    .join('');
                if (currentMic) els.micSelect.value = currentMic;
            }
        } catch (err) {
            console.warn('Could not enumerate devices:', err);
        }
    }

    async function startLocalCameraPreview() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showToast('Your browser does not support Camera/Microphone access.');
            return null;
        }
        try {
            stopLocalStreams();
            const camId = els.cameraSelect && els.cameraSelect.value ? els.cameraSelect.value : undefined;
            const micId = els.micSelect && els.micSelect.value ? els.micSelect.value : undefined;

            const constraints = {
                video: camId ? { deviceId: { exact: camId }, width: { ideal: 1280 }, height: { ideal: 720 } } : { width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: micId ? { deviceId: { exact: micId } } : true,
            };

            const stream = await navigator.mediaDevices.getUserMedia(constraints);
            state.localStream = stream;
            state.isPreviewing = true;

            attachMediaStreamToStage(stream, true);
            if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
            syncHudCloseButtonVisibility();
            await populateDevices();
            return stream;
        } catch (err) {
            console.error('Camera preview error:', err);
            showToast('Cannot access Camera/Microphone: ' + (err.message || 'Please grant permission'));
            return null;
        }
    }

    function attachMediaStreamToStage(stream, muted = false, isScreen = false) {
        if (!els.videoMount) return;
        els.videoMount.innerHTML = '';
        const video = document.createElement('video');
        video.autoplay = true;
        video.playsInline = true;
        video.muted = muted;
        if (isScreen) video.className = 'ptlive-screen-video';
        video.srcObject = stream;
        els.videoMount.appendChild(video);
        video.play().catch(() => {});
    }

    function stopLocalStreams() {
        if (state.localStream) {
            state.localStream.getTracks().forEach((t) => t.stop());
            state.localStream = null;
        }
        if (state.screenStream) {
            state.screenStream.getTracks().forEach((t) => t.stop());
            state.screenStream = null;
        }
        state.isPreviewing = false;
        state.screenSharing = false;
        if (els.shareScreenBtn) els.shareScreenBtn.classList.remove('is-active-share');
    }

    /* ----------------------------------------------------------------------
       LIVEKIT & BROADCAST / WATCH ENGINE
       ---------------------------------------------------------------------- */
    /* ----------------------------------------------------------------------
       HLS.JS PLAYER & CHUNKED LIVE RELAY (1-HOST -> VIEWERS)
       ---------------------------------------------------------------------- */
    function destroyHlsPlayer() {
        if (state.hlsInstance) {
            try {
                state.hlsInstance.destroy();
            } catch (e) {}
            state.hlsInstance = null;
        }
    }

    function createVideoElement(muted = false) {
        if (!els.videoMount) return null;
        els.videoMount.innerHTML = '';
        const video = document.createElement('video');
        video.autoplay = true;
        video.playsInline = true;
        video.controls = true;
        video.muted = muted;
        video.style.width = '100%';
        video.style.height = '100%';
        video.style.objectFit = 'cover';
        els.videoMount.appendChild(video);
        return video;
    }

    function playHlsStream(hlsUrl, muted = false) {
        if (!hlsUrl) return false;
        destroyHlsPlayer();
        stopChunkViewer();

        const video = createVideoElement(muted);
        if (!video) return false;

        if (window.Hls && window.Hls.isSupported()) {
            const hls = new window.Hls({
                lowLatencyMode: true,
                enableWorker: true,
                liveSyncDurationCount: 3,
                liveMaxLatencyDurationCount: 6,
                backBufferLength: 30,
            });
            state.hlsInstance = hls;

            hls.loadSource(hlsUrl);
            hls.attachMedia(video);

            hls.on(window.Hls.Events.MANIFEST_PARSED, () => {
                if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                updateStatusUI(true, '🔴 LIVE');
                startUptimeClock(0);
                video.play().catch(() => {
                    video.muted = true;
                    video.play().catch(() => {});
                });
            });

            hls.on(window.Hls.Events.ERROR, (event, data) => {
                if (!data || !data.fatal) return;
                if (data.type === window.Hls.ErrorTypes.NETWORK_ERROR) {
                    hls.startLoad();
                } else if (data.type === window.Hls.ErrorTypes.MEDIA_ERROR) {
                    hls.recoverMediaError();
                } else {
                    destroyHlsPlayer();
                }
            });

            return true;
        }

        if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = hlsUrl;
            video.addEventListener('loadedmetadata', () => {
                if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                updateStatusUI(true, '🔴 LIVE');
                startUptimeClock(0);
                video.play().catch(() => {});
            });
            return true;
        }

        return false;
    }

    function pickSupportedRecorderMime() {
        if (typeof MediaRecorder === 'undefined') return '';
        const candidates = [
            'video/webm;codecs=vp8,opus',
            'video/webm;codecs=vp9,opus',
            'video/webm',
            'video/mp4',
        ];
        for (const mime of candidates) {
            if (MediaRecorder.isTypeSupported(mime)) return mime;
        }
        return '';
    }

    function startChunkRecorder(pushRelayChunks = true) {
        stopChunkRecorder();
        if (!state.localStream || typeof MediaRecorder === 'undefined') return;

        const mime = pickSupportedRecorderMime();
        state.chunkSeq = 0;

        try {
            const recorder = mime
                ? new MediaRecorder(state.localStream, { mimeType: mime, videoBitsPerSecond: 900000 })
                : new MediaRecorder(state.localStream);
            state.mediaRecorder = recorder;
            state.recordedChunks = [];

            recorder.ondataavailable = async (ev) => {
                if (!ev.data || ev.data.size === 0) return;
                state.recordedChunks.push(ev.data);
                if (!pushRelayChunks || !state.isLive) return;
                const seq = state.chunkSeq++;
                const form = new FormData();
                form.append('action', 'pt_live_push_chunk');
                form.append('nonce', cfg.nonce || '');
                form.append('room', state.roomName);
                form.append('seq', String(seq));
                form.append('mime', ev.data.type || mime || 'video/webm');
                form.append('chunk', ev.data, `chunk_${seq}.webm`);

                try {
                    await fetch(ajaxUrl, {
                        method: 'POST',
                        body: form,
                        credentials: 'same-origin',
                    });
                } catch (e) {}
            };

            recorder.start(2000);
        } catch (e) {
            console.warn('Chunk recorder unavailable:', e);
        }
    }

    function stopChunkRecorder() {
        if (state.mediaRecorder) {
            try {
                if (state.mediaRecorder.state !== 'inactive') {
                    state.mediaRecorder.stop();
                }
            } catch (e) {}
            state.mediaRecorder = null;
        }
    }

    function stopChunkViewer() {
        if (state.chunkPollTimer) {
            clearInterval(state.chunkPollTimer);
            state.chunkPollTimer = null;
        }
        state.lastChunkSeq = -1;
        state.frameViewerSeq += 1;
        if (state.viewerPeer) {
            try { state.viewerPeer.destroy(); } catch (e) {}
            state.viewerPeer = null;
        }
    }

    function startChunkViewer(roomName) {
        stopChunkViewer();
        if (!els.videoMount) return;

        const video = createVideoElement(false);
        if (!video) return;

        let mediaSource = null;
        let sourceBuffer = null;
        const queue = [];
        let appending = false;
        let mseInitialized = false;

        function pumpQueue() {
            if (appending || !sourceBuffer || sourceBuffer.updating || queue.length === 0) return;
            appending = true;
            const buf = queue.shift();
            try {
                sourceBuffer.appendBuffer(buf);
            } catch (e) {
                appending = false;
            }
        }

        const pollChunks = async () => {
            if (state.roomName !== roomName || (state.isLive && state.mode === 'host')) {
                stopChunkViewer();
                return;
            }
            try {
                const res = await fetch(
                    `${ajaxUrl}?action=pt_live_get_chunks&room=${encodeURIComponent(roomName)}`,
                    { credentials: 'same-origin' }
                );
                const json = await res.json();
                if (!json || !json.success || !json.data || !json.data.active) {
                    return;
                }

                if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                if (typeof setStatusBadge === 'function') setStatusBadge(true);

                const chunks = Array.isArray(json.data.chunks) ? json.data.chunks : [];
                const mime = json.data.mime || 'video/webm;codecs=vp8,opus';
                if (chunks.length === 0) return;

                if (!mseInitialized && window.MediaSource && MediaSource.isTypeSupported(mime)) {
                    mseInitialized = true;
                    video.muted = true;
                    mediaSource = new MediaSource();
                    video.src = URL.createObjectURL(mediaSource);
                    mediaSource.addEventListener('sourceopen', () => {
                        try {
                            sourceBuffer = mediaSource.addSourceBuffer(mime);
                            sourceBuffer.mode = 'sequence';
                            sourceBuffer.addEventListener('updateend', () => {
                                appending = false;
                                pumpQueue();
                                video.play().catch(() => {});
                            });
                            pumpQueue();
                        } catch (e) {}
                    });
                }

                const newChunks = chunks.filter((c) => Number(c.seq) > state.lastChunkSeq);
                if (newChunks.length === 0) return;
                updateStatusUI(true, '🔴 LIVE');
                if (!state.uptimeTimer) startUptimeClock(0);

                for (const c of newChunks) {
                    state.lastChunkSeq = Math.max(state.lastChunkSeq, Number(c.seq));
                    if (mseInitialized) {
                        const arrBuf = await fetch(c.url).then((r) => r.arrayBuffer());
                        queue.push(arrBuf);
                        pumpQueue();
                        video.play().catch(() => {
                            video.muted = true;
                            video.play().catch(() => {});
                        });
                    } else {
                        // Sequential fallback if MSE codec is not supported
                        video.src = c.url;
                        video.play().catch(() => {});
                    }
                }
            } catch (e) {}
        };

        pollChunks();
        const jitterMs = 2000 + Math.floor(Math.random() * 800);
        state.chunkPollTimer = setInterval(() => {
            if (document.visibilityState === 'hidden') return;
            pollChunks();
        }, jitterMs);
    }

    async function fetchLivekitToken(roomName, asHost = false) {
        const url = new URL(restTokenUrl, window.location.origin);
        url.searchParams.set('room', roomName);
        url.searchParams.set('role', asHost ? 'host' : 'viewer');

        const res = await fetch(url.toString(), {
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': cfg.restNonce || '',
            },
        });
        if (!res.ok) {
            throw new Error('Failed to fetch LiveKit token (' + res.status + ')');
        }
        return await res.json();
    }

    async function startBroadcast() {
        if (!cfg.isLoggedIn) {
            if (typeof window.openLoginModal === 'function') {
                window.openLoginModal();
            } else {
                showToast('Please log in to start a livestream (Go Live).');
            }
            return;
        }

        const myRoom = cfg.userRoom || ('channel-' + (cfg.userId || 'host'));
        state.roomName = myRoom;

        const streamTitle = (els.streamTitleInput && els.streamTitleInput.value.trim()) || ((cfg.userName || 'Host') + ' is live now');
        const streamCategory = (els.streamCategorySelect && els.streamCategorySelect.value) || 'Talk & Hangout';
        const hlsUrl = (els.hlsUrlInput && els.hlsUrlInput.value.trim()) || '';

        if (els.startLiveBtn) els.startLiveBtn.disabled = true;
        updateStatusUI(false, 'CONNECTING...');

        let connectedToLiveKit = false;
        if (hlsUrl) {
            // Host provided an HLS (.m3u8) stream URL (e.g., OBS / MediaMTX)
            playHlsStream(hlsUrl, true);
        } else {
            // Ensure local camera stream is ready first so broadcaster always sees video immediately
            if (!state.localStream) {
                const preview = await startLocalCameraPreview();
                if (!preview) {
                    if (els.startLiveBtn) els.startLiveBtn.disabled = false;
                    updateStatusUI(false, 'OFFLINE');
                    return;
                }
            }

            // Try connecting to LiveKit server if available
            if (window.LivekitClient && !state.livekitFailed) {
                try {
                    const tokenData = await fetchLivekitToken(state.roomName, true);
                    if (state.lkRoom) {
                        await state.lkRoom.disconnect();
                        state.lkRoom = null;
                    }

                    const lkRoom = new window.LivekitClient.Room({
                        adaptiveStream: true,
                        dynacast: true,
                    });

                    bindLiveKitRoomEvents(lkRoom);

                    await Promise.race([
                        lkRoom.connect(tokenData.url, tokenData.token),
                        new Promise((_, reject) => setTimeout(() => reject(new Error('LiveKit connect timeout')), 2500)),
                    ]);

                    // Publish tracks from localStream
                    if (state.localStream) {
                        for (const track of state.localStream.getTracks()) {
                            await lkRoom.localParticipant.publishTrack(track);
                        }
                    }

                    state.lkRoom = lkRoom;
                    connectedToLiveKit = true;
                } catch (lkErr) {
                    state.livekitFailed = true;
                    console.warn('LiveKit server fallback to Peer/Frame relay:', lkErr.message);
                }
            }
        }

        // Register active stream in WordPress backend so viewers see it in Channel -> Video & Place Live
        const isPaid = !!(els.isPaidCheckbox && els.isPaidCheckbox.checked);
        const entryFee = isPaid
            ? Math.max(1, Math.min(100000, parseInt((els.paidFeeInput && els.paidFeeInput.value) || '10', 10) || 10))
            : 0;
        try {
            const body = new URLSearchParams({
                action: 'pt_live_start_stream',
                nonce: cfg.nonce || '',
                room: state.roomName,
                title: streamTitle,
                category: streamCategory,
                hls_url: hlsUrl,
                place_id: cfg.placeId || '',
                place_name: cfg.placeName || '',
                place_address: cfg.placeAddress || '',
                is_paid: isPaid ? '1' : '0',
                entry_fee: String(entryFee),
            });
            const resp = await fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
                credentials: 'same-origin',
            });
            const json = await resp.json();
            if (json && json.success && json.data && json.data.streams) {
                state.streams = json.data.streams;
                renderStreamsDirectory();
            }
        } catch (e) {
            console.warn('Could not register stream in WP backend:', e);
        }

        state.isLive = true;
        setEndedOverlayState(false);
        updateStatusUI(true, '🔴 LIVE');
        startUptimeClock(0);
        if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');

        if (!hlsUrl) {
            // Always record locally so host can choose to save or discard video when ending live
            startChunkRecorder(!connectedToLiveKit);
            if (!connectedToLiveKit) {
                startPeerHost(state.roomName);
            }
            // Always push lightweight frame snapshots so viewers behind strict NAT/firewalls still see video
            startFrameBroadcaster(connectedToLiveKit ? 250 : 90);
        }

        if (els.startLiveBtn) {
            els.startLiveBtn.disabled = false;
            els.startLiveBtn.style.display = 'none';
        }
        if (els.stopLiveBtn) {
            els.stopLiveBtn.style.display = 'inline-flex';
        }

        // Update header display
        if (els.streamTitleDisplay) els.streamTitleDisplay.textContent = streamTitle;
        if (els.streamCategoryDisplay) els.streamCategoryDisplay.textContent = streamCategory;
        if (els.streamerName) els.streamerName.textContent = cfg.userName || 'Host';
        if (els.streamerAvatar && cfg.userAvatar) els.streamerAvatar.src = cfg.userAvatar;
        if (els.roomTag) els.roomTag.textContent = state.roomName;
        if (els.chatRoomTag) els.chatRoomTag.textContent = '#' + state.roomName;

        appendSystemChatMessage(
            connectedToLiveKit
                ? '🎥 You are now live via LiveKit Server!'
                : '🎥 You are now live (Direct Camera Studio Mode)!'
        );
        showToast('Livestream started!');

        startHeartbeat();
    }

    async function stopBroadcast() {
        stopHeartbeat();
        stopUptimeClock();
        stopChunkRecorder();
        stopChunkViewer();
        stopFrameBroadcaster();
        stopPeerHost();
        destroyHlsPlayer();

        if (state.lkRoom) {
            try {
                await state.lkRoom.disconnect();
            } catch (e) {}
            state.lkRoom = null;
        }

        stopLocalStreams();
        state.isLive = false;

        if (els.videoMount) {
            els.videoMount.innerHTML = '';
            els.videoMount.style.backgroundImage = '';
        }
        if (els.viewerCount) els.viewerCount.textContent = '0';
        if (els.standbyOverlay) els.standbyOverlay.classList.remove('is-hidden');
        setEndedOverlayState(
            true,
            'Phiên Live Stream đã kết thúc',
            'Nhấn nút ✕ hoặc "Tắt Live Stream" để đóng cửa sổ phát trực tiếp, hoặc bấm "Start Livestream" để phát lại.'
        );
        updateStatusUI(false, 'OFFLINE');

        if (els.startLiveBtn) els.startLiveBtn.style.display = 'inline-flex';
        if (els.stopLiveBtn) els.stopLiveBtn.style.display = 'none';

        try {
            const body = new URLSearchParams({
                action: 'pt_live_stop_stream',
                nonce: cfg.nonce || '',
                room: state.roomName,
            });
            const resp = await fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
                credentials: 'same-origin',
            });
            const json = await resp.json();
            if (json && json.success && json.data && json.data.streams) {
                state.streams = json.data.streams;
                renderStreamsDirectory();
            }
        } catch (e) {}

        appendSystemChatMessage('⏹ The livestream session has ended.');
        showToast('Livestream ended.');
    }

    async function joinRoomAsViewer(roomName, streamMeta = null) {
        if (state.isLive && state.mode === 'host') {
            showToast('Please end your active livestream before switching channels.');
            return;
        }

        state.viewerStreamClosed = false;
        state.roomName = roomName;
        if (els.roomTag) els.roomTag.textContent = roomName;
        if (els.chatRoomTag) els.chatRoomTag.textContent = '#' + roomName;

        if (streamMeta) {
            state.currentHostInfo = streamMeta;
            if (els.streamTitleDisplay) els.streamTitleDisplay.textContent = streamMeta.title || 'Livestream Channel';
            if (els.streamerName) els.streamerName.textContent = streamMeta.host_name || 'Streamer';
            if (els.streamCategoryDisplay) els.streamCategoryDisplay.textContent = streamMeta.category || 'Livestream';
            if (els.streamerAvatar && streamMeta.host_avatar) els.streamerAvatar.src = streamMeta.host_avatar;
            if (els.viewerCount) els.viewerCount.textContent = streamMeta.viewers || 1;
        }
        updateGiftBarForHostState();

        // Reset chat history for new room
        state.lastChatId = 0;
        state.seenChatIds.clear();
        if (els.chatMessages) {
            els.chatMessages.innerHTML = '';
        }
        appendSystemChatMessage(`👋 Joined chat room #${roomName}`);
        fetchChatMessages(true);

        // Highlight active card
        document.querySelectorAll('.ptlive-stream-card').forEach((card) => {
            card.classList.toggle('is-watching', card.dataset.room === roomName);
        });

        // Reset previous HLS / chunk / LiveKit players before joining
        destroyHlsPlayer();
        stopChunkViewer();
        if (state.lkRoom) {
            try {
                await state.lkRoom.disconnect();
            } catch (e) {}
            state.lkRoom = null;
        }

        const matchedMeta = streamMeta || state.streams.find((s) => s && s.room === roomName) || null;
        if (matchedMeta && matchedMeta.is_live) {
            state.viewerWasLive = true;
            setEndedOverlayState(false);
            updateStatusUI(true, matchedMeta.is_paid ? '🔒 PAID LIVE' : '🔴 LIVE');
            const elapsed = matchedMeta.started_at
                ? Math.max(0, Math.floor(Date.now() / 1000) - Number(matchedMeta.started_at))
                : 0;
            startUptimeClock(elapsed);
        } else {
            state.viewerWasLive = false;
            setEndedOverlayState(false);
            updateStatusUI(false);
            stopUptimeClock();
        }

        // Enforce Paid / Private Live paywall before connecting video streams
        const isLockedPaidStream = !!(
            matchedMeta &&
            matchedMeta.is_live &&
            matchedMeta.is_paid &&
            !matchedMeta.has_access &&
            Number(matchedMeta.host_id || 0) !== Number(cfg.userId || 0)
        );
        if (els.paywallOverlay) {
            if (isLockedPaidStream) {
                if (els.paywallFee) {
                    els.paywallFee.textContent = String(matchedMeta.entry_fee || 10);
                }
                if (els.videoMount) els.videoMount.innerHTML = '';
                if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                els.paywallOverlay.style.display = 'flex';
                state.lockedStreamMeta = matchedMeta;
                syncHudCloseButtonVisibility();
                return;
            } else {
                els.paywallOverlay.style.display = 'none';
                state.lockedStreamMeta = null;
            }
        }

        const hlsUrl = matchedMeta && matchedMeta.hls_url ? matchedMeta.hls_url : '';

        // 1. Primary: Play HLS (.m3u8) stream via hls.js
        if (hlsUrl && playHlsStream(hlsUrl, false)) {
            return;
        }

        // 2. Fallback: LiveKit WebRTC if available, else PeerJS + Frame relay
        let receivedLiveKitTrack = false;
        if (window.LivekitClient && !state.livekitFailed) {
            try {
                const tokenData = await fetchLivekitToken(roomName, false);
                const lkRoom = new window.LivekitClient.Room({
                    adaptiveStream: true,
                    dynacast: true,
                });

                lkRoom.on(window.LivekitClient.RoomEvent.TrackSubscribed, (track) => {
                    if (track.kind === 'video') {
                        receivedLiveKitTrack = true;
                        stopChunkViewer();
                    }
                });

                bindLiveKitRoomEvents(lkRoom);

                await Promise.race([
                    lkRoom.connect(tokenData.url, tokenData.token),
                    new Promise((_, reject) => setTimeout(() => reject(new Error('LiveKit timeout')), 2500)),
                ]);

                state.lkRoom = lkRoom;
                updateRemoteViewerCount();

                // Attach any already-subscribed tracks from remote participants
                if (lkRoom.remoteParticipants) {
                    lkRoom.remoteParticipants.forEach((participant) => {
                        if (!participant || !participant.trackPublications) return;
                        participant.trackPublications.forEach((pub) => {
                            if (pub && pub.isSubscribed && pub.track) {
                                if (pub.track.kind === 'video' && els.videoMount && !els.videoMount.querySelector('video')) {
                                    receivedLiveKitTrack = true;
                                    stopChunkViewer();
                                    els.videoMount.innerHTML = '';
                                    const el = pub.track.attach();
                                    el.autoplay = true;
                                    el.playsInline = true;
                                    el.muted = true;
                                    els.videoMount.appendChild(el);
                                    el.play().catch(() => {});
                                } else if (pub.track.kind === 'audio') {
                                    const audioEl = pub.track.attach();
                                    audioEl.autoplay = true;
                                    document.body.appendChild(audioEl);
                                    audioEl.play().catch(() => {});
                                }
                            }
                        });
                    });
                }

                if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                if (typeof setStatusBadge === 'function') setStatusBadge(true);

                // If host isn't publishing via LiveKit within 2.5s, fall back to PeerJS / Frame viewer
                setTimeout(() => {
                    const hasPlayingVideo = els.videoMount && els.videoMount.querySelector('video') && els.videoMount.querySelector('video').videoWidth > 0;
                    if (!receivedLiveKitTrack && !hasPlayingVideo && state.roomName === roomName && !state.hlsInstance) {
                        startPeerViewer(roomName);
                    }
                }, 2500);
                return;
            } catch (err) {
                state.livekitFailed = true;
                console.warn('Viewer LiveKit fallback to Peer/Frame relay:', err.message);
            }
        }

        startPeerViewer(roomName);
    }

    function getPeerRoomId(roomName) {
        return 'ptlive-' + String(roomName || 'main').replace(/[^a-zA-Z0-9_-]/g, '');
    }

    function createSilentStreamForViewer() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return new MediaStream();
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const dst = ctx.createMediaStreamDestination();
            const gain = ctx.createGain();
            gain.gain.value = 0;
            osc.connect(gain);
            gain.connect(dst);
            osc.start();
            return dst.stream;
        } catch (e) {
            return new MediaStream();
        }
    }

    function startPeerHost(roomName) {
        if (typeof window.Peer === 'undefined' || !state.localStream) return;
        if (state.hostPeer) {
            try { state.hostPeer.destroy(); } catch (e) {}
            state.hostPeer = null;
        }
        const hostId = getPeerRoomId(roomName);
        const peer = new window.Peer(hostId, {
            debug: 0,
            config: {
                iceServers: [
                    { urls: 'stun:stun.l.google.com:19302' },
                    { urls: 'stun:stun1.l.google.com:19302' },
                ],
            },
        });
        state.hostPeer = peer;
        peer.on('call', (call) => {
            if (state.localStream) {
                call.answer(state.localStream);
            }
        });
    }

    function startPeerViewer(roomName) {
        if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
        if (typeof setStatusBadge === 'function') setStatusBadge(true);
        if (els.videoMount && Array.isArray(state.streams)) {
            const ch = state.streams.find((c) => c && c.room === roomName);
            const poster = (ch && (ch.host_avatar || ch.thumb)) || '';
            const hostName = (ch && ch.host_name) || 'Host';
            if (poster) {
                els.videoMount.style.backgroundImage = `linear-gradient(rgba(15,23,42,0.55), rgba(15,23,42,0.75)), url("${poster}")`;
                els.videoMount.style.backgroundSize = 'cover';
                els.videoMount.style.backgroundPosition = 'center';
            }
            els.videoMount.setAttribute('data-connecting-host', hostName);
        }
        if (typeof window.Peer === 'undefined') {
            startFrameViewer(roomName);
            return;
        }
        if (state.viewerPeer) {
            try { state.viewerPeer.destroy(); } catch (e) {}
            state.viewerPeer = null;
        }
        const hostId = getPeerRoomId(roomName);
        const peer = new window.Peer(undefined, {
            debug: 0,
            config: {
                iceServers: [
                    { urls: 'stun:stun.l.google.com:19302' },
                    { urls: 'stun:stun1.l.google.com:19302' },
                ],
            },
        });
        state.viewerPeer = peer;
        let gotStream = false;
        const fallbackTimer = setTimeout(() => {
            if (!gotStream && state.roomName === roomName) {
                startFrameViewer(roomName);
            }
        }, 1500);

        peer.on('error', () => {
            if (!gotStream && state.roomName === roomName) {
                clearTimeout(fallbackTimer);
                startFrameViewer(roomName);
            }
        });

        peer.on('open', () => {
            const attemptCall = () => {
                if (gotStream || state.roomName !== roomName) return;
                const call = peer.call(hostId, createSilentStreamForViewer());
                if (!call) return;
                call.on('stream', (remoteStream) => {
                    if (state.roomName !== roomName) return;
                    if (!remoteStream || remoteStream.getVideoTracks().length === 0) {
                        clearTimeout(fallbackTimer);
                        startFrameViewer(roomName);
                        return;
                    }
                    gotStream = true;
                    clearTimeout(fallbackTimer);
                    if (state.chunkPollTimer) {
                        clearInterval(state.chunkPollTimer);
                        state.chunkPollTimer = null;
                    }
                    const video = createVideoElement(false);
                    if (!video) return;
                    video.muted = true;
                    video.srcObject = remoteStream;
                    video.play().catch(() => {});
                    if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                    if (typeof setStatusBadge === 'function') setStatusBadge(true);

                    // Watchdog: if PeerJS WebRTC delivers no actual video frames (black screen), fall back to frame viewer
                    setTimeout(() => {
                        if (state.roomName === roomName && (!video.videoWidth || video.videoWidth === 0)) {
                            startFrameViewer(roomName);
                        }
                    }, 2500);
                });
            };
            attemptCall();
            setTimeout(attemptCall, 2000);
        });
    }

    function startFrameBroadcaster(intervalMs = 90) {
        if (state.framePushTimer) {
            clearInterval(state.framePushTimer);
            state.framePushTimer = null;
        }
        const canvas = document.createElement('canvas');
        canvas.width = 640;
        canvas.height = 360;
        const ctx = canvas.getContext('2d');
        let pushing = false;

        state.framePushTimer = setInterval(() => {
            if (!state.isLive || state.mode !== 'host' || pushing) return;
            const video = els.videoMount ? els.videoMount.querySelector('video') : null;
            if (!video || video.readyState < 2 || !video.videoWidth || !video.videoHeight) return;
            const targetW = Math.min(640, video.videoWidth);
            const targetH = Math.max(1, Math.round(targetW * (video.videoHeight / video.videoWidth)));
            if (canvas.width !== targetW || canvas.height !== targetH) {
                canvas.width = targetW;
                canvas.height = targetH;
            }
            pushing = true;
            try {
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(async (blob) => {
                    if (blob && state.isLive) {
                        const form = new FormData();
                        form.append('action', 'pt_live_push_frame');
                        form.append('room', state.roomName);
                        form.append('frame', blob, 'latest.jpg');
                        try {
                            await fetch(ajaxUrl, {
                                method: 'POST',
                                body: form,
                                credentials: 'same-origin',
                            });
                        } catch (e) {}
                    }
                    pushing = false;
                }, 'image/jpeg', 0.62);
            } catch (e) {
                pushing = false;
            }
        }, intervalMs);
    }

    function startFrameViewer(roomName) {
        if (!els.videoMount || state.roomName !== roomName) return;
        const existingVid = els.videoMount.querySelector('video');
        if (existingVid && existingVid.videoWidth > 0) return;
        stopChunkViewer();
        const mySeq = ++state.frameViewerSeq;
        const safeRoom = String(roomName || '').toLowerCase().replace(/[^a-z0-9_-]/g, '');
        const baseFrameUrl = `/wp-content/uploads/pt-live-chunks/${safeRoom}/latest.jpg`;

        els.videoMount.innerHTML = '';
        els.videoMount.style.display = 'flex';
        els.videoMount.style.alignItems = 'center';
        els.videoMount.style.justifyContent = 'center';
        els.videoMount.style.background = '#0b1120';
        const img = document.createElement('img');
        img.alt = 'Live Stream';
        img.style.cssText = 'max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;display:none;border-radius:12px;';
        els.videoMount.appendChild(img);

        const viewerId = (window.sessionStorage && sessionStorage.getItem('pt_live_vid')) ||
            ('v_' + Math.random().toString(36).slice(2, 10));
        if (window.sessionStorage) {
            try { sessionStorage.setItem('pt_live_vid', viewerId); } catch (e) {}
        }
        const pingViewer = async () => {
            if (mySeq !== state.frameViewerSeq || state.roomName !== roomName || (state.isLive && state.mode === 'host')) return;
            try {
                const body = new URLSearchParams({
                    action: 'pt_live_viewer_ping',
                    room: roomName,
                    viewer_id: viewerId,
                });
                const res = await fetch(ajaxUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString(),
                    credentials: 'same-origin',
                });
                const json = await res.json();
                if (json && json.success && json.data && els.viewerCount) {
                    els.viewerCount.textContent = json.data.is_live ? Number(json.data.viewers || 0) : 0;
                }
            } catch (e) {}
        };
        pingViewer();
        const pingTimer = setInterval(() => {
            if (mySeq !== state.frameViewerSeq || state.roomName !== roomName) {
                clearInterval(pingTimer);
                return;
            }
            pingViewer();
        }, 2500);

        const loadNext = () => {
            if (mySeq !== state.frameViewerSeq || state.roomName !== roomName || (state.isLive && state.mode === 'host')) return;
            if (document.visibilityState === 'hidden') {
                setTimeout(loadNext, 600);
                return;
            }
            if (!state.roomHasFrame) {
                setTimeout(loadNext, 1000);
                return;
            }
            const nextImg = new Image();
            nextImg.onload = () => {
                if (mySeq !== state.frameViewerSeq || state.roomName !== roomName) return;
                img.src = nextImg.src;
                if (img.style.display !== 'block') {
                    img.style.display = 'block';
                }
                if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                if (typeof setStatusBadge === 'function') setStatusBadge(true);
                setTimeout(loadNext, 120);
            };
            nextImg.onerror = () => {
                if (mySeq !== state.frameViewerSeq || state.roomName !== roomName) return;
                state.roomHasFrame = false;
                if (!img.getAttribute('src')) {
                    img.style.display = 'none';
                    const stillLive = state.streams.some((s) => s && s.room === roomName && s.is_live);
                    if (!stillLive) {
                        if (els.standbyOverlay) els.standbyOverlay.classList.remove('is-hidden');
                        if (typeof setStatusBadge === 'function') setStatusBadge(false);
                    }
                }
                setTimeout(loadNext, 1500);
            };
            nextImg.src = `${baseFrameUrl}?t=${Date.now()}`;
        };
        loadNext();
    }

    function bindLiveKitRoomEvents(lkRoom) {
        if (!window.LivekitClient) return;
        const RoomEvent = window.LivekitClient.RoomEvent;

        lkRoom.on(RoomEvent.TrackSubscribed, (track, publication, participant) => {
            if (track.kind === 'video') {
                stopChunkViewer();
                if (els.videoMount) {
                    els.videoMount.innerHTML = '';
                    const el = track.attach();
                    el.autoplay = true;
                    el.playsInline = true;
                    el.muted = true;
                    els.videoMount.appendChild(el);
                    el.play().catch(() => {});
                }
                if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');
                updateStatusUI(true, '🔴 LIVE');
                startUptimeClock(0);
            } else if (track.kind === 'audio') {
                const audioEl = track.attach();
                audioEl.autoplay = true;
                document.body.appendChild(audioEl);
                audioEl.play().catch(() => {});
            }
            updateRemoteViewerCount();
        });

        lkRoom.on(RoomEvent.TrackUnsubscribed, (track) => {
            track.detach().forEach((el) => el.remove());
            updateRemoteViewerCount();
        });

        lkRoom.on(RoomEvent.ParticipantConnected, () => {
            updateRemoteViewerCount();
        });

        lkRoom.on(RoomEvent.ParticipantDisconnected, () => {
            updateRemoteViewerCount();
        });

        lkRoom.on(RoomEvent.DataReceived, (payload, participant) => {
            try {
                const raw = new TextDecoder().decode(payload);
                let data;
                try {
                    data = JSON.parse(raw);
                } catch (_) {
                    data = { type: 'chat', user: participant ? participant.identity : 'User', text: raw };
                }

                if (data.type === 'reaction') {
                    spawnFloatingReaction(data.emoji || '❤️');
                } else if (data.type === 'gift' && data.event) {
                    handleIncomingGiftEvent(data.event, false);
                    if (Array.isArray(data.top_donors)) {
                        renderTopDonors(data.top_donors);
                    }
                    if (typeof data.session_total_gifts === 'number') {
                        updateSessionGiftsDisplay(data.session_total_gifts);
                    }
                } else if (data.type === 'chat' && data.text) {
                    if (data.id && state.seenChatIds.has(String(data.id))) return;
                    if (data.id) state.seenChatIds.add(String(data.id));
                    appendChatMessage({
                        id: data.id || Date.now(),
                        user: data.user || (participant ? participant.identity : 'Guest'),
                        avatar: data.avatar || '',
                        text: data.text,
                        time: data.time || '',
                        is_host: !!data.is_host,
                    });
                }
            } catch (e) {
                console.warn('DataReceived parse error:', e);
            }
        });
    }

    function updateRemoteViewerCount() {
        if (!state.lkRoom || !els.viewerCount) return;
        const isRoomLive = state.isLive || (els.statusBadge && els.statusBadge.classList.contains('is-live'));
        const remoteCount = state.lkRoom.remoteParticipants ? state.lkRoom.remoteParticipants.size : 0;
        els.viewerCount.textContent = isRoomLive ? remoteCount : 0;
    }

    /* ----------------------------------------------------------------------
       CAMERA / MIC / SCREEN SHARE CONTROLS
       ---------------------------------------------------------------------- */
    async function toggleCamera() {
        state.camEnabled = !state.camEnabled;
        if (state.localStream) {
            state.localStream.getVideoTracks().forEach((t) => {
                t.enabled = state.camEnabled;
            });
        }
        if (els.toggleCamBtn) {
            els.toggleCamBtn.classList.toggle('is-off', !state.camEnabled);
            els.toggleCamBtn.innerHTML = state.camEnabled
                ? '<i class="fa-solid fa-video"></i> <span>Camera</span>'
                : '<i class="fa-solid fa-video-slash"></i> <span>Camera Off</span>';
        }
        showToast(state.camEnabled ? 'Camera turned on' : 'Camera turned off');
    }

    async function toggleMicrophone() {
        state.micEnabled = !state.micEnabled;
        if (state.localStream) {
            state.localStream.getAudioTracks().forEach((t) => {
                t.enabled = state.micEnabled;
            });
        }
        if (els.toggleMicBtn) {
            els.toggleMicBtn.classList.toggle('is-off', !state.micEnabled);
            els.toggleMicBtn.innerHTML = state.micEnabled
                ? '<i class="fa-solid fa-microphone"></i> <span>Microphone</span>'
                : '<i class="fa-solid fa-microphone-slash"></i> <span>Muted</span>';
        }
        showToast(state.micEnabled ? 'Microphone unmuted' : 'Microphone muted');
    }

    async function toggleScreenShare() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
            showToast('Your browser does not support screen sharing.');
            return;
        }

        if (state.screenSharing) {
            if (state.screenStream) {
                state.screenStream.getTracks().forEach((t) => t.stop());
                state.screenStream = null;
            }
            state.screenSharing = false;
            if (els.shareScreenBtn) els.shareScreenBtn.classList.remove('is-active-share');
            if (state.localStream) {
                attachMediaStreamToStage(state.localStream, true, false);
            }
            showToast('Screen sharing stopped.');
            return;
        }

        try {
            const screenStream = await navigator.mediaDevices.getDisplayMedia({
                video: true,
                audio: true,
            });
            state.screenStream = screenStream;
            state.screenSharing = true;
            if (els.shareScreenBtn) els.shareScreenBtn.classList.add('is-active-share');

            attachMediaStreamToStage(screenStream, true, true);
            if (els.standbyOverlay) els.standbyOverlay.classList.add('is-hidden');

            const videoTrack = screenStream.getVideoTracks()[0];
            if (videoTrack) {
                videoTrack.onended = () => {
                    state.screenSharing = false;
                    if (els.shareScreenBtn) els.shareScreenBtn.classList.remove('is-active-share');
                    if (state.localStream) {
                        attachMediaStreamToStage(state.localStream, true, false);
                    }
                };
            }

            if (state.lkRoom && state.lkRoom.localParticipant && videoTrack) {
                await state.lkRoom.localParticipant.publishTrack(videoTrack);
            }

            showToast('Sharing screen!');
        } catch (err) {
            console.warn('Screen share cancelled:', err);
        }
    }

    /* ----------------------------------------------------------------------
       MODE SWITCHING: WATCH VS BROADCAST STUDIO
       ---------------------------------------------------------------------- */
    function switchMode(mode) {
        state.mode = mode === 'host' ? 'host' : 'watch';
        const wrapper = document.querySelector('.ptlive-wrapper');
        if (wrapper) {
            wrapper.classList.toggle('is-host-mode', state.mode === 'host');
        }

        if (els.modeWatchBtn) els.modeWatchBtn.classList.toggle('is-active', state.mode === 'watch');
        if (els.modeHostBtn) els.modeHostBtn.classList.toggle('is-active', state.mode === 'host');

        if (els.hostControlsGroup) {
            els.hostControlsGroup.style.display = state.mode === 'host' ? 'flex' : 'none';
        }
        if (els.studioSetupPanel) {
            els.studioSetupPanel.style.display = state.mode === 'host' ? 'block' : 'none';
        }

        if (state.mode === 'host') {
            setEndedOverlayState(false);
            const hostRoom = cfg.userRoom || ('channel-' + (cfg.userId || 'host'));
            state.roomName = hostRoom;
            if (els.roomTag) els.roomTag.textContent = hostRoom;
            if (els.chatRoomTag) els.chatRoomTag.textContent = '#' + hostRoom;

            if (!state.isLive && !state.isPreviewing) {
                if (els.standbyOverlay) els.standbyOverlay.classList.remove('is-hidden');
                if (els.standbyTitle) els.standbyTitle.textContent = 'Livestream Studio (Go Live)';
                if (els.standbyDesc) {
                    els.standbyDesc.textContent =
                        'Test your Camera & Microphone with "Camera Preview" or click "Start Live" to begin broadcasting right away.';
                }
                if (els.standbyPrimaryBtn) {
                    els.standbyPrimaryBtn.innerHTML = '<i class="fa-solid fa-tower-broadcast"></i> Start Livestream';
                }
            }
            populateDevices();
        } else {
            if (!state.isLive) {
                setEndedOverlayState(false);
                stopLocalStreams();
                if (els.videoMount) els.videoMount.innerHTML = '';
                if (els.standbyOverlay) els.standbyOverlay.classList.remove('is-hidden');
                if (els.standbyTitle) els.standbyTitle.textContent = 'Welcome to the Video Livestream Channel';
                if (els.standbyDesc) {
                    els.standbyDesc.textContent =
                        'Select an active channel below to watch, or switch to "Go Live" mode to start your own broadcast.';
                }
                if (els.standbyPrimaryBtn) {
                    els.standbyPrimaryBtn.innerHTML = '<i class="fa-solid fa-video"></i> Go Live Now';
                }
            }
        }
        updateGiftBarForHostState();
    }

    /* ----------------------------------------------------------------------
       CHAT & REACTIONS (LIVEKIT DATACHANNEL + WP AJAX PERSISTENCE)
       ---------------------------------------------------------------------- */
    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function appendChatMessage(msg) {
        if (!els.chatMessages) return;
        const row = document.createElement('div');
        row.className = 'ptlive-chat-msg';
        const avatar = msg.avatar || cfg.defaultAvatar || 'https://www.gravatar.com/avatar/?d=mp&s=64';
        const authorClass = msg.is_host ? 'ptlive-chat-author is-host' : 'ptlive-chat-author';

        row.innerHTML = `
            <img src="${escapeHtml(avatar)}" alt="${escapeHtml(msg.user)}">
            <div class="ptlive-chat-bubble">
                <span class="ptlive-chat-time">${escapeHtml(msg.time || '')}</span>
                <span class="${authorClass}">${escapeHtml(msg.user)}:</span>
                <span class="ptlive-chat-text">${escapeHtml(msg.text)}</span>
            </div>
        `;
        els.chatMessages.appendChild(row);
        els.chatMessages.scrollTop = els.chatMessages.scrollHeight;
    }

    function appendSystemChatMessage(text) {
        if (!els.chatMessages) return;
        const div = document.createElement('div');
        div.className = 'ptlive-chat-system';
        div.textContent = text;
        els.chatMessages.appendChild(div);
        els.chatMessages.scrollTop = els.chatMessages.scrollHeight;
    }

    async function sendChatMessage(text) {
        const trimmed = (text || '').trim();
        if (!trimmed) return;

        const msgId = 'msg_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7);
        const nowStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        const payloadObj = {
            id: msgId,
            type: 'chat',
            room: state.roomName,
            user: cfg.userName || 'Guest',
            avatar: cfg.userAvatar || '',
            text: trimmed,
            time: nowStr,
            is_host: state.mode === 'host' && state.isLive,
        };

        state.seenChatIds.add(msgId);
        appendChatMessage(payloadObj);

        // Broadcast via LiveKit DataChannel if connected
        if (state.lkRoom && state.lkRoom.localParticipant) {
            try {
                await state.lkRoom.localParticipant.publishData(
                    new TextEncoder().encode(JSON.stringify(payloadObj)),
                    { reliable: true }
                );
            } catch (e) {}
        }

        // Persist via WordPress AJAX so all viewers receive it
        try {
            const body = new URLSearchParams({
                action: 'pt_live_send_chat',
                nonce: cfg.nonce || '',
                room: state.roomName,
                msg_id: msgId,
                text: trimmed,
                is_host: payloadObj.is_host ? '1' : '0',
            });
            await fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
                credentials: 'same-origin',
            });
        } catch (e) {}
    }

    async function fetchChatMessages(initial = false) {
        try {
            const url = new URL(ajaxUrl, window.location.origin);
            url.searchParams.set('action', 'pt_live_get_state');
            url.searchParams.set('room', state.roomName);

            const res = await fetch(url.toString(), { credentials: 'same-origin' });
            const json = await res.json();
            if (!json || !json.success || !json.data) return;

            const data = json.data;
            if (Array.isArray(data.messages)) {
                data.messages.forEach((m) => {
                    if (!m.id || state.seenChatIds.has(String(m.id))) return;
                    state.seenChatIds.add(String(m.id));
                    appendChatMessage(m);
                });
            }

            if (Array.isArray(data.streams)) {
                state.streams = data.streams;
                renderStreamsDirectory();

                // Detect when the host ends the livestream while a viewer is watching
                if (state.mode === 'watch' && state.roomName && !state.viewerStreamClosed) {
                    const activeRoom = data.streams.find((s) => s && s.room === state.roomName && s.is_live);
                    if (activeRoom) {
                        if (!state.viewerWasLive) {
                            joinRoomAsViewer(activeRoom.room, activeRoom);
                        }
                        state.viewerWasLive = true;
                        if (state.sessionEnded) {
                            setEndedOverlayState(false);
                        }
                    } else if (state.viewerWasLive) {
                        state.viewerWasLive = false;
                        stopChunkViewer();
                        destroyHlsPlayer();
                        stopUptimeClock();
                        if (state.lkRoom) {
                            try {
                                state.lkRoom.disconnect();
                            } catch (e) {}
                            state.lkRoom = null;
                        }
                        if (els.videoMount) {
                            els.videoMount.innerHTML = '';
                            els.videoMount.style.backgroundImage = '';
                        }
                        if (els.viewerCount) els.viewerCount.textContent = '0';
                        if (els.standbyOverlay) els.standbyOverlay.classList.remove('is-hidden');
                        updateStatusUI(false, 'ENDED');
                        setEndedOverlayState(
                            true,
                            'Phiên Live Stream đã kết thúc',
                            'Streamer đã kết thúc buổi phát trực tiếp này. Nhấn nút ✕ để tắt và đóng Live Stream.'
                        );
                        appendSystemChatMessage('⏹ Phiên livestream đã kết thúc.');
                    }
                }
            }

            if (Array.isArray(data.gift_events)) {
                data.gift_events.forEach((ev) => {
                    handleIncomingGiftEvent(ev, initial);
                });
            }

            if (Array.isArray(data.top_donors)) {
                renderTopDonors(data.top_donors);
            }

            if (typeof data.flower_balance === 'number' && cfg.isLoggedIn) {
                updateFlowerBalanceDisplay(data.flower_balance);
            }

            if (typeof data.session_total_gifts === 'number') {
                updateSessionGiftsDisplay(data.session_total_gifts);
            }

            state.roomHasFrame = !!data.has_frame;
        } catch (e) {}
    }

    /* ----------------------------------------------------------------------
       VIRTUAL GIFTING & TOP DONATE LEADERBOARD
       ---------------------------------------------------------------------- */
    function isCurrentUserHostOfRoom() {
        if (state.mode === 'host') return true;
        if (cfg.isLoggedIn && cfg.userId) {
            if (cfg.userRoom && state.roomName === cfg.userRoom) return true;
            if (state.currentHostInfo && Number(state.currentHostInfo.host_id) === Number(cfg.userId)) return true;
        }
        return false;
    }

    function updateGiftBarForHostState() {
        const isSelfHost = isCurrentUserHostOfRoom();
        if (els.giftSelector) {
            els.giftSelector.style.display = isSelfHost ? 'none' : 'flex';
        }
        if (els.hostSelfGiftNote) {
            els.hostSelfGiftNote.style.display = isSelfHost ? 'inline-flex' : 'none';
        }
    }

    function updateSessionGiftsDisplay(total) {
        if (els.sessionGifts) {
            els.sessionGifts.textContent = Math.max(0, Number(total || 0)).toLocaleString('vi-VN');
        }
    }

    function updateFlowerBalanceDisplay(balance) {
        state.flowerBalance = Math.max(0, Number(balance || 0));
        if (els.flowerBalance) {
            els.flowerBalance.textContent = state.flowerBalance.toLocaleString('vi-VN');
        }
    }

    function syncTopupReturnUrls() {
        const returnUrl = new URL(window.location.href);
        if (state.roomName) {
            returnUrl.searchParams.set('room', state.roomName);
        }
        if (state.mode === 'host') {
            returnUrl.searchParams.set('mode', 'host');
        }
        returnUrl.searchParams.delete('topup_success');
        const returnStr = returnUrl.toString();

        document.querySelectorAll('#ptlive-topup-packages .ptlive-topup-pkg, #ptlive-topup-all-levels').forEach((link) => {
            const base = link.getAttribute('data-base-url') || link.getAttribute('href');
            if (!base) return;
            try {
                const u = new URL(base, window.location.origin);
                u.searchParams.set('pt_live_return', returnStr);
                link.setAttribute('href', u.toString());
            } catch (e) {}
        });
    }

    function openTopupModal(customMessage) {
        if (!els.topupModal) return;
        syncTopupReturnUrls();
        if (els.topupDesc && customMessage) {
            els.topupDesc.textContent = customMessage;
        }
        els.topupModal.hidden = false;
        document.body.classList.add('ptlive-modal-open');
    }

    function closeTopupModal() {
        if (!els.topupModal) return;
        els.topupModal.hidden = true;
        document.body.classList.remove('ptlive-modal-open');
    }

    function renderTopDonors(donors) {
        if (!els.topDonorsList) return;
        if (!Array.isArray(donors) || donors.length === 0) {
            els.topDonorsList.innerHTML = '<div class="ptlive-top-donors-empty">Chưa có lượt tặng hoa nào.</div>';
            return;
        }

        els.topDonorsList.innerHTML = donors.map((d, idx) => {
            const rank = Number(d.rank || idx + 1);
            const medal = rank === 1 ? '🥇' : (rank === 2 ? '🥈' : (rank === 3 ? '🥉' : `#${rank}`));
            const name = escapeHtml(d.name || 'Viewer');
            const pts = Number(d.total_points || 0).toLocaleString('vi-VN');
            const avatar = escapeHtml(d.avatar || '');
            return `
                <div class="ptlive-donor-row rank-${rank}">
                    <span class="ptlive-donor-rank">${medal}</span>
                    ${avatar ? `<img class="ptlive-donor-avatar" src="${avatar}" alt="${name}" />` : ''}
                    <span class="ptlive-donor-name">${name}</span>
                    <span class="ptlive-donor-points">${pts} 🌸</span>
                </div>
            `;
        }).join('');
    }

    function showGiftBannerAnimation(event) {
        if (!els.giftBannerLayer || !event) return;
        const sender = escapeHtml(event.sender_name || 'Viewer');
        const giftName = escapeHtml(event.gift_name || 'Quà tặng');
        const emoji = escapeHtml(event.emoji || '🌹');
        const qty = Number(event.quantity || 1);
        const animClass = event.animation === 'grand' ? 'is-grand' : (event.animation === 'burst' ? 'is-burst' : 'is-float');

        const banner = document.createElement('div');
        banner.className = `ptlive-gift-banner ${animClass}`;
        banner.innerHTML = `
            <span class="ptlive-gift-banner-emoji">${emoji}</span>
            <span class="ptlive-gift-banner-text">
                <strong>${sender}</strong> vừa tặng <strong>${qty > 1 ? qty + 'x ' : ''}${giftName}</strong>
            </span>
        `;
        els.giftBannerLayer.appendChild(banner);

        // Spawn extra floating emojis for visual impact
        const burstCount = event.animation === 'grand' ? 10 : (event.animation === 'burst' ? 5 : 2);
        for (let i = 0; i < burstCount; i++) {
            setTimeout(() => spawnFloatingReaction(event.emoji || '🌹'), i * 110);
        }

        setTimeout(() => {
            banner.classList.add('is-leaving');
            setTimeout(() => banner.remove(), 350);
        }, 3400);
    }

    function handleIncomingGiftEvent(event, silent = false) {
        if (!event || !event.id) return;
        const idKey = String(event.id);
        if (state.seenGiftIds.has(idKey)) return;
        state.seenGiftIds.add(idKey);

        if (!silent) {
            showGiftBannerAnimation(event);
            if (els.chatMessages) {
                const sys = document.createElement('div');
                sys.className = 'ptlive-chat-system ptlive-chat-gift';
                const qty = Number(event.quantity || 1);
                sys.textContent = `${event.emoji || '🌹'} ${event.sender_name || 'Viewer'} vừa tặng ${qty > 1 ? qty + 'x ' : ''}${event.gift_name || 'Hoa'}`;
                els.chatMessages.appendChild(sys);
                els.chatMessages.scrollTop = els.chatMessages.scrollHeight;
            }
        }
    }

    async function sendSelectedGift() {
        if (!cfg.isLoggedIn) {
            showToast('Vui lòng đăng nhập để tặng hoa cho streamer!');
            return;
        }
        if (isCurrentUserHostOfRoom()) {
            showToast('Bạn không thể tự tặng quà cho chính mình!');
            return;
        }
        if (state.isSendingGift) return;

        const giftId = state.selectedGiftId || 'rose';
        const restUrl = cfg.restSendGiftUrl || '/wp-json/stream/v1/send-gift';

        state.isSendingGift = true;
        if (els.sendGiftBtn) {
            els.sendGiftBtn.disabled = true;
            els.sendGiftBtn.classList.add('is-loading');
        }

        try {
            const res = await fetch(restUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': cfg.restNonce || '',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    stream_id: state.roomName,
                    gift_id: giftId,
                    quantity: 1,
                    nonce: cfg.restNonce || '',
                }),
            });

            const json = await res.json();

            if (!res.ok || !json.success) {
                const errCode = json.code || (json.data && json.data.code);
                if (errCode === 'INSUFFICIENT_BALANCE') {
                    if (json.data && typeof json.data.balance === 'number') {
                        updateFlowerBalanceDisplay(json.data.balance);
                    }
                    openTopupModal(json.message || 'Số dư hoa không đủ. Vui lòng nạp thêm qua Paid Memberships Pro!');
                    return;
                }
                showToast(json.message || 'Không thể gửi quà lúc này.');
                return;
            }

            if (typeof json.balance === 'number') {
                updateFlowerBalanceDisplay(json.balance);
            }
            if (typeof json.session_total_gifts === 'number') {
                updateSessionGiftsDisplay(json.session_total_gifts);
            }
            if (json.gift_event) {
                handleIncomingGiftEvent(json.gift_event, false);
            }
            if (Array.isArray(json.top_donors)) {
                renderTopDonors(json.top_donors);
            }

            // Broadcast immediately over LiveKit DataChannel to host & all viewers
            if (state.lkRoom && state.lkRoom.localParticipant && json.gift_event) {
                try {
                    await state.lkRoom.localParticipant.publishData(
                        new TextEncoder().encode(JSON.stringify({
                            type: 'gift',
                            event: json.gift_event,
                            top_donors: json.top_donors || [],
                            session_total_gifts: json.session_total_gifts || 0,
                        })),
                        { reliable: true }
                    );
                } catch (e) {}
            }
        } catch (err) {
            console.error('sendSelectedGift error:', err);
            showToast('Lỗi kết nối khi gửi quà.');
        } finally {
            state.isSendingGift = false;
            if (els.sendGiftBtn) {
                els.sendGiftBtn.disabled = false;
                els.sendGiftBtn.classList.remove('is-loading');
            }
        }
    }

    function spawnFloatingReaction(emoji = '❤️') {
        if (!els.reactionsLayer) return;
        const span = document.createElement('span');
        span.className = 'ptlive-floating-heart';
        span.textContent = emoji;
        span.style.left = Math.floor(10 + Math.random() * 55) + 'px';
        els.reactionsLayer.appendChild(span);
        setTimeout(() => {
            span.remove();
        }, 2500);
    }

    async function sendReaction(emoji) {
        spawnFloatingReaction(emoji);
        if (state.lkRoom && state.lkRoom.localParticipant) {
            try {
                await state.lkRoom.localParticipant.publishData(
                    new TextEncoder().encode(JSON.stringify({ type: 'reaction', emoji })),
                    { reliable: false }
                );
            } catch (e) {}
        }
    }

    /* ----------------------------------------------------------------------
       DIRECTORY RENDERING & HEARTBEAT
       ---------------------------------------------------------------------- */
    function renderStreamsDirectory() {
        if (!els.streamsGrid) return;
        const list = state.streams.filter((s) => {
            if (state.activeCategoryFilter === 'all') return true;
            return (s.category || '').toLowerCase() === state.activeCategoryFilter.toLowerCase();
        });

        const liveCount = state.streams.filter((s) => s.is_live).length;
        const wrapper = document.querySelector('.ptlive-wrapper');
        if (wrapper) {
            wrapper.classList.toggle('has-active-streams', liveCount > 0);
        }
        if (els.activeTotalCount) {
            els.activeTotalCount.textContent = liveCount;
        }

        if (list.length === 0) {
            els.streamsGrid.innerHTML = `
                <div style="grid-column: 1 / -1; text-align:center; padding: 28px; color: var(--ptlive-muted);">
                    No channels found in this category yet. Click <b>Go Live</b> to start the first broadcast!
                </div>
            `;
            return;
        }

        els.streamsGrid.innerHTML = list
            .map((item) => {
                const isCurrent = item.room === state.roomName;
                const badgeClass = item.is_live ? 'ptlive-card-badge' : 'ptlive-card-badge is-standby';
                const badgeLabel = item.is_live ? '🔴 LIVE' : 'STANDBY';
                return `
                    <article class="ptlive-stream-card ${isCurrent ? 'is-watching' : ''}" data-room="${escapeHtml(item.room)}">
                        <div class="ptlive-card-thumb">
                            <img src="${escapeHtml(item.thumb || item.host_avatar)}" alt="${escapeHtml(item.title)}">
                            <span class="${badgeClass}">${badgeLabel}</span>
                            <span class="ptlive-card-viewers"><i class="fa-solid fa-eye"></i> ${Number(item.viewers || 0)}</span>
                        </div>
                        <div class="ptlive-card-body">
                            <img class="ptlive-card-avatar" src="${escapeHtml(item.host_avatar)}" alt="${escapeHtml(item.host_name)}">
                            <div class="ptlive-card-info">
                                <h4 class="ptlive-card-title">${escapeHtml(item.title)}</h4>
                                <div class="ptlive-card-host">
                                    <span>${escapeHtml(item.host_name)}</span>
                                    <span class="ptlive-category-tag">${escapeHtml(item.category || 'Live')}</span>
                                </div>
                            </div>
                        </div>
                    </article>
                `;
            })
            .join('');

        // Directory click is handled via event delegation in init() so 2s polling never drops clicks
    }

    function startHeartbeat() {
        stopHeartbeat();
        state.heartbeatTimer = setInterval(async () => {
            if (!state.isLive) return;
            try {
                const body = new URLSearchParams({
                    action: 'pt_live_heartbeat',
                    nonce: cfg.nonce || '',
                    room: state.roomName,
                    viewers: String(
                        state.lkRoom && state.lkRoom.remoteParticipants
                            ? state.lkRoom.remoteParticipants.size + 1
                            : 1
                    ),
                });
                const res = await fetch(ajaxUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString(),
                    credentials: 'same-origin',
                });
                const json = await res.json();
                if (json && json.success && json.data && els.viewerCount) {
                    els.viewerCount.textContent = json.data.is_live ? Number(json.data.viewers || 0) : 0;
                }
            } catch (e) {}
        }, 2500);
    }

    function stopHeartbeat() {
        if (state.heartbeatTimer) {
            clearInterval(state.heartbeatTimer);
            state.heartbeatTimer = null;
        }
    }

    function sendStopBeacon() {
        if (!state.isLive || !state.roomName) return;
        const payload = new URLSearchParams({
            action: 'pt_live_stop_stream',
            nonce: cfg.nonce || '',
            room: state.roomName,
        });
        try {
            if (navigator.sendBeacon) {
                const blob = new Blob([payload.toString()], {
                    type: 'application/x-www-form-urlencoded; charset=UTF-8',
                });
                navigator.sendBeacon(ajaxUrl, blob);
                return;
            }
        } catch (e) {}
        try {
            fetch(ajaxUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: payload.toString(),
                credentials: 'same-origin',
                keepalive: true,
            });
        } catch (e) {}
    }

    window.addEventListener('pagehide', sendStopBeacon);
    window.addEventListener('beforeunload', function (e) {
        sendStopBeacon();
        if (state.isLive && state.mode === 'host') {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    async function saveRecordedVideoIfAny() {
        stopChunkRecorder();
        // Give MediaRecorder a brief moment to flush final ondataavailable chunk
        await new Promise((resolve) => setTimeout(resolve, 250));
        if (state.recordedChunks && state.recordedChunks.length > 0) {
            const blob = new Blob(state.recordedChunks, { type: 'video/webm' });
            const form = new FormData();
            form.append('action', 'pt_live_save_recording');
            form.append('nonce', cfg.nonce || '');
            form.append('room', state.roomName || '');
            form.append('title', (els.streamTitleInput && els.streamTitleInput.value.trim()) || 'Livestream Recording');
            form.append('video', blob, 'livestream.webm');
            await fetch(ajaxUrl, {
                method: 'POST',
                body: form,
                credentials: 'same-origin',
            });
            state.recordedChunks = [];
            return true;
        }
        return false;
    }

    function showSaveRecordingPrompt(targetUrl, closeAfterEnd = false) {
        let modal = document.getElementById('ptLiveSaveModal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'ptLiveSaveModal';
            modal.style.cssText =
                'position:fixed;inset:0;z-index:999999;background:rgba(15,23,42,0.65);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:16px;';
            modal.innerHTML =
                '<div style="position:relative;width:100%;max-width:440px;background:#111827;color:#f8fafc;border:1px solid #334155;border-radius:16px;padding:26px 24px 24px;box-shadow:0 20px 50px rgba(0,0,0,0.45);text-align:center;">' +
                  '<button type="button" id="ptLiveSaveCloseXBtn" aria-label="Đóng" title="Đóng" style="position:absolute;top:12px;right:12px;width:32px;height:32px;border-radius:50%;border:1px solid rgba(148,163,184,0.25);background:rgba(30,41,59,0.85);color:#cbd5e1;font-size:18px;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;">&times;</button>' +
                  '<h3 id="ptLiveSaveModalTitle" style="margin:0 0 8px;font-size:18px;color:#fff;padding:0 20px;">Kết thúc Live — Lưu video?</h3>' +
                  '<p id="ptLiveSaveModalDesc" style="margin:0 0 20px;font-size:13.5px;color:#94a3b8;line-height:1.5;"></p>' +
                  '<div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:center;">' +
                    '<button type="button" id="ptLiveSaveYesBtn" style="padding:10px 16px;border-radius:10px;border:0;background:#2563eb;color:#fff;font-size:13px;font-weight:700;cursor:pointer;">Lưu video</button>' +
                    '<button type="button" id="ptLiveSaveNoBtn" style="padding:10px 16px;border-radius:10px;border:1px solid #475569;background:#1e293b;color:#e2e8f0;font-size:13px;font-weight:600;cursor:pointer;">Không lưu</button>' +
                    '<button type="button" id="ptLiveSaveCancelBtn" style="padding:10px 16px;border-radius:10px;border:0;background:transparent;color:#94a3b8;font-size:13px;font-weight:600;cursor:pointer;">Ở lại</button>' +
                  '</div>' +
                '</div>';
            document.body.appendChild(modal);
        }

        const descEl = document.getElementById('ptLiveSaveModalDesc');
        const yesBtn = document.getElementById('ptLiveSaveYesBtn');
        const noBtn = document.getElementById('ptLiveSaveNoBtn');
        const cancelBtn = document.getElementById('ptLiveSaveCancelBtn');
        const closeXBtn = document.getElementById('ptLiveSaveCloseXBtn');

        if (descEl) {
            descEl.textContent = targetUrl
                ? 'Bạn đang phát trực tiếp. Bạn có muốn lưu lại video trước khi chuyển sang trang khác không?'
                : closeAfterEnd
                    ? 'Bạn đang phát trực tiếp. Bạn có muốn lưu lại video trước khi tắt và đóng Live Stream không?'
                    : 'Bạn có muốn lưu lại video của phiên livestream này trước khi kết thúc không?';
        }
        yesBtn.disabled = false;
        noBtn.disabled = false;
        yesBtn.textContent = targetUrl
            ? 'Lưu video & Rời trang'
            : closeAfterEnd
                ? 'Lưu & Tắt Live'
                : 'Lưu video & Kết thúc';
        noBtn.textContent = targetUrl
            ? 'Không lưu & Rời trang'
            : closeAfterEnd
                ? 'Tắt ngay (Không lưu)'
                : 'Không lưu & Kết thúc';
        modal.style.display = 'flex';

        const dismissModal = function () {
            modal.style.display = 'none';
        };

        cancelBtn.onclick = dismissModal;
        if (closeXBtn) closeXBtn.onclick = dismissModal;
        modal.onclick = function (ev) {
            if (ev.target === modal) dismissModal();
        };

        noBtn.onclick = async function () {
            modal.style.display = 'none';
            state.recordedChunks = [];
            if (targetUrl) {
                sendStopBeacon();
                state.isLive = false;
                window.location.assign(targetUrl);
            } else {
                await stopBroadcast();
                if (closeAfterEnd) {
                    closeStreamInPlace(false);
                }
            }
        };

        yesBtn.onclick = async function () {
            yesBtn.disabled = true;
            noBtn.disabled = true;
            yesBtn.textContent = 'Đang lưu video...';
            try {
                const saved = await saveRecordedVideoIfAny();
                if (saved) {
                    showToast('Đã lưu video livestream thành công!');
                }
            } catch (err) {}
            modal.style.display = 'none';
            if (targetUrl) {
                sendStopBeacon();
                state.isLive = false;
                window.location.assign(targetUrl);
            } else {
                await stopBroadcast();
                if (closeAfterEnd) {
                    closeStreamInPlace(false);
                }
            }
        };
    }

    document.addEventListener('click', function (e) {
        if (!state.isLive || state.mode !== 'host') return;
        const link = e.target.closest('a[href]');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank') return;
        e.preventDefault();
        showSaveRecordingPrompt(link.href);
    }, true);

    /* ----------------------------------------------------------------------
       INITIALIZATION & EVENT LISTENERS
       ---------------------------------------------------------------------- */
    function init() {
        cacheElements();
        if (!els.videoMount) return;

        // Mode buttons
        if (els.modeWatchBtn) {
            els.modeWatchBtn.addEventListener('click', () => switchMode('watch'));
        }
        if (els.modeHostBtn) {
            els.modeHostBtn.addEventListener('click', () => switchMode('host'));
        }

        // Standby primary action button
        if (els.standbyPrimaryBtn) {
            els.standbyPrimaryBtn.addEventListener('click', () => {
                if (state.mode !== 'host') {
                    switchMode('host');
                }
                startBroadcast();
            });
        }

        // Host controls
        if (els.previewBtn) {
            els.previewBtn.addEventListener('click', async () => {
                await startLocalCameraPreview();
                showToast('Camera preview started.');
            });
        }
        if (els.startLiveBtn) {
            els.startLiveBtn.addEventListener('click', startBroadcast);
        }
        if (els.stopLiveBtn) {
            els.stopLiveBtn.addEventListener('click', () => {
                if (state.isLive && state.mode === 'host') {
                    showSaveRecordingPrompt(null);
                } else {
                    stopBroadcast();
                }
            });
        }
        if (els.isPaidCheckbox && els.paidFeeWrap) {
            els.isPaidCheckbox.addEventListener('change', () => {
                els.paidFeeWrap.style.display = els.isPaidCheckbox.checked ? 'flex' : 'none';
            });
        }
        if (els.paywallTopupBtn) {
            els.paywallTopupBtn.addEventListener('click', () => {
                if (typeof openTopupModal === 'function') {
                    openTopupModal();
                } else if (els.openTopupBtn) {
                    els.openTopupBtn.click();
                }
            });
        }
        if (els.unlockStreamBtn) {
            els.unlockStreamBtn.addEventListener('click', async () => {
                if (!cfg.isLoggedIn) {
                    showToast('Vui lòng đăng nhập để mở khóa phiên Live trả phí.');
                    return;
                }
                const locked = state.lockedStreamMeta;
                if (!locked || !locked.room) return;
                els.unlockStreamBtn.disabled = true;
                try {
                    const body = new URLSearchParams({
                        action: 'pt_live_unlock_stream',
                        nonce: cfg.nonce || '',
                        room: locked.room,
                    });
                    const resp = await fetch(ajaxUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: body.toString(),
                        credentials: 'same-origin',
                    });
                    const json = await resp.json();
                    if (json && json.success && json.data && json.data.unlocked) {
                        if (typeof json.data.balance === 'number' && els.flowerBalance) {
                            els.flowerBalance.textContent = json.data.balance.toLocaleString();
                        }
                        if (Array.isArray(json.data.streams)) {
                            state.streams = json.data.streams;
                            renderStreamsDirectory();
                        }
                        locked.has_access = true;
                        if (els.paywallOverlay) els.paywallOverlay.style.display = 'none';
                        showToast('Đã mở khóa phiên Live thành công!');
                        joinRoomAsViewer(locked.room, locked);
                    } else {
                        const errData = (json && json.data) || {};
                        showToast(errData.message || 'Không thể mở khóa phiên Live.');
                        if (errData.code === 'insufficient_balance' && els.openTopupBtn) {
                            els.openTopupBtn.click();
                        }
                    }
                } catch (err) {
                    showToast('Lỗi kết nối. Vui lòng thử lại.');
                } finally {
                    els.unlockStreamBtn.disabled = false;
                }
            });
        }
        if (els.toggleCamBtn) {
            els.toggleCamBtn.addEventListener('click', toggleCamera);
        }
        if (els.toggleMicBtn) {
            els.toggleMicBtn.addEventListener('click', toggleMicrophone);
        }
        if (els.shareScreenBtn) {
            els.shareScreenBtn.addEventListener('click', toggleScreenShare);
        }

        // Device selector changes while previewing/live
        if (els.cameraSelect) {
            els.cameraSelect.addEventListener('change', () => {
                if (state.isPreviewing || state.isLive) startLocalCameraPreview();
            });
        }
        if (els.micSelect) {
            els.micSelect.addEventListener('change', () => {
                if (state.isPreviewing || state.isLive) startLocalCameraPreview();
            });
        }

        // Fullscreen, Close (X), Share Link & Follow
        if (els.fullscreenBtn) {
            els.fullscreenBtn.addEventListener('click', () => {
                const box = document.querySelector('.ptlive-video-box');
                if (!box) return;
                if (!document.fullscreenElement) {
                    box.requestFullscreen && box.requestFullscreen();
                } else {
                    document.exitFullscreen && document.exitFullscreen();
                }
            });
        }

        const handleCloseLiveAction = () => {
            if (document.fullscreenElement && document.exitFullscreen) {
                try {
                    document.exitFullscreen();
                } catch (e) {}
            }
            // Host is currently broadcasting -> offer save/discard + stop stream in-place
            if (state.isLive && state.mode === 'host') {
                showSaveRecordingPrompt(null, true);
                return;
            }
            // Host is only previewing camera -> stop camera preview cleanly
            if (state.isPreviewing && state.mode === 'host' && !state.sessionEnded) {
                closeStreamInPlace(false);
                showToast('Đã tắt xem trước Camera.');
                return;
            }
            // Close active/ended stream in-place on /video/ without navigating away
            closeStreamInPlace(true);
        };

        if (els.closeLiveBtn) {
            els.closeLiveBtn.addEventListener('click', handleCloseLiveAction);
        }
        if (els.standbyCloseXBtn) {
            els.standbyCloseXBtn.addEventListener('click', () => closeStreamInPlace(true));
        }
        if (els.standbyExitBtn) {
            els.standbyExitBtn.addEventListener('click', () => closeStreamInPlace(true));
        }

        if (els.shareLinkBtn) {
            els.shareLinkBtn.addEventListener('click', () => {
                const shareUrl = new URL(window.location.href);
                shareUrl.searchParams.set('room', state.roomName);
                navigator.clipboard
                    .writeText(shareUrl.toString())
                    .then(() => showToast('Livestream channel link copied to clipboard!'))
                    .catch(() => showToast('Channel link: ' + shareUrl.toString()));
            });
        }

        if (els.followBtn) {
            els.followBtn.addEventListener('click', () => {
                const isFollowing = els.followBtn.classList.toggle('btn-accent');
                els.followBtn.innerHTML = isFollowing
                    ? '<i class="fa-solid fa-check"></i> Following'
                    : '<i class="fa-solid fa-heart"></i> Follow';
                showToast(isFollowing ? 'Following this channel!' : 'Unfollowed channel.');
            });
        }

        // Reactions
        document.querySelectorAll('.ptlive-react-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                sendReaction(btn.dataset.emoji || '❤️');
            });
        });

        // Virtual Gifting
        document.querySelectorAll('.ptlive-gift-option').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.ptlive-gift-option').forEach((b) => b.classList.remove('is-selected'));
                btn.classList.add('is-selected');
                state.selectedGiftId = btn.dataset.giftId || 'rose';
            });
        });

        if (els.sendGiftBtn) {
            els.sendGiftBtn.addEventListener('click', sendSelectedGift);
        }

        if (els.openTopupBtn) {
            els.openTopupBtn.addEventListener('click', () => {
                openTopupModal('Chọn gói nạp hoa bên dưới để thanh toán nhanh qua Paid Memberships Pro.');
            });
        }

        document.querySelectorAll('[data-close-topup]').forEach((el) => {
            el.addEventListener('click', closeTopupModal);
        });

        // Chat submit
        if (els.chatForm) {
            els.chatForm.addEventListener('submit', (e) => {
                e.preventDefault();
                if (!els.chatInput) return;
                const val = els.chatInput.value;
                els.chatInput.value = '';
                sendChatMessage(val);
            });
        }

        // Category filters
        document.querySelectorAll('.ptlive-filter-pill').forEach((pill) => {
            pill.addEventListener('click', () => {
                document.querySelectorAll('.ptlive-filter-pill').forEach((p) => p.classList.remove('is-active'));
                pill.classList.add('is-active');
                state.activeCategoryFilter = pill.dataset.category || 'all';
                renderStreamsDirectory();
            });
        });

        // Stream directory card click (event delegation so 2s refresh never drops clicks)
        if (els.streamsGrid) {
            els.streamsGrid.addEventListener('click', (e) => {
                const card = e.target.closest('.ptlive-stream-card');
                if (!card) return;
                const targetRoom = card.dataset.room;
                if (!targetRoom) return;
                const found = state.streams.find((s) => s.room === targetRoom);
                if (state.mode === 'host' && !state.isLive) {
                    switchMode('watch');
                }
                joinRoomAsViewer(targetRoom, found || null);
                const stage = document.querySelector('.ptlive-stage-card');
                if (stage) {
                    stage.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                showToast('Switched to channel: ' + ((found && found.title) || targetRoom));
            });
        }

        // Render initial directory & connect to initial room
        renderStreamsDirectory();
        switchMode(state.mode);
        fetchChatMessages(true);

        // Show top-up confirmation toast when returning from PMPro Checkout
        try {
            const curUrl = new URL(window.location.href);
            if (curUrl.searchParams.get('topup_success') === '1') {
                showToast(`🌸 Nạp hoa thành công! Số dư hiện tại: ${state.flowerBalance.toLocaleString('vi-VN')} Hoa`);
                curUrl.searchParams.delete('topup_success');
                window.history.replaceState({}, '', curUrl.toString());
            }
        } catch (e) {}

        if (state.mode === 'watch') {
            const initialStream =
                state.streams.find((s) => s && s.is_live && s.room === state.roomName) ||
                state.streams.find((s) => s && s.is_live);
            if (initialStream) {
                joinRoomAsViewer(initialStream.room, initialStream);
            } else {
                updateStatusUI(false, 'OFFLINE');
                syncHudCloseButtonVisibility();
            }
        }

        // Poll chat & active streams every 2s for realtime updates
        state.chatPollTimer = setInterval(() => {
            if (document.visibilityState === 'hidden') return;
            fetchChatMessages(false);
        }, 2000);
    }

    // Seamless partial refresh when user logs in with Google without full-page reload
    window.addEventListener('pt:google_login_success', (e) => {
        const d = (e && e.detail) || {};
        cfg.isLoggedIn = true;
        if (d.user_id) cfg.userId = d.user_id;
        if (d.display_name) cfg.userName = d.display_name;
        if (d.avatar) cfg.userAvatar = d.avatar;
        if (d.user_room) cfg.userRoom = d.user_room;
        if (d.rest_nonce) cfg.restNonce = d.rest_nonce;
        if (d.nonces && d.nonces.pt_live_nonce) {
            cfg.nonce = d.nonces.pt_live_nonce;
        }
        if (typeof d.flower_balance === 'number') {
            cfg.flowerBalance = d.flower_balance;
            updateFlowerBalanceDisplay(d.flower_balance);
        }
        if (typeof syncHostSelfGiftUi === 'function') {
            syncHostSelfGiftUi();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
