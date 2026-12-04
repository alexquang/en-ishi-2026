/**
 * oncyber.io-style Live Chat, WebRTC Voice Chat & Multiplayer Presence for PlayCanvas
 */
(function () {
    "use strict";

    var ajaxUrl = window.OC_AJAX_URL || "/wp-admin/admin-ajax.php";
    var localName = window.OC_AVATAR_NAME && window.OC_AVATAR_NAME !== "Avatar"
        ? window.OC_AVATAR_NAME
        : "Guest-" + Math.floor(100 + Math.random() * 900);

    var peerId = "p_" + Math.random().toString(36).slice(2, 10) + "_" + Date.now().toString(36);
    var currentRoom = window.OC_ROOM_ID || "Gallery";
    var knownMessageIds = new Set();
    var knownPeerMap = {};
    var remoteAvatars = {};

    // Voice / WebRTC state
    var micOn = false;
    var isSpeaking = false;
    var localStream = null;
    var audioCtx = null;
    var analyser = null;
    var peerConnections = {};
    var remoteAudioEls = {};

    var rtcConfig = {
        iceServers: [
            { urls: "stun:stun.l.google.com:19302" },
            { urls: "stun:stun1.l.google.com:19302" }
        ]
    };

    function getPcApp() {
        return typeof pc !== "undefined" && pc.Application ? pc.Application.getApplication() : null;
    }

    function getLocalPlayerTransform() {
        var app = getPcApp();
        if (!app) return { x: 0, y: 0, z: 0, yaw: 0 };

        var cm = app.root.findByName("CharactersManager");
        var ent = cm && cm.script && cm.script.characterManager
            ? cm.script.characterManager.currentCharacterEntity
            : null;
        if (!ent) {
            var found = app.root.findByTag("localPlayer");
            if (found && found.length > 0) ent = found[0];
        }
        if (!ent) return { x: 0, y: 0, z: 0, yaw: 0 };

        var pos = ent.getPosition();
        var eul = ent.getEulerAngles();
        return {
            x: Number(pos.x.toFixed(3)),
            y: Number(pos.y.toFixed(3)),
            z: Number(pos.z.toFixed(3)),
            yaw: Number(eul.y.toFixed(2))
        };
    }

    // =========================================================
    // UI Helpers
    // =========================================================
    function escapeHtml(str) {
        return String(str || "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    function appendSystemMessage(text) {
        var list = document.getElementById("ocChatMessages");
        if (!list) return;
        var div = document.createElement("div");
        div.className = "oc-chat-msg oc-chat-system";
        div.textContent = text;
        list.appendChild(div);
        list.scrollTop = list.scrollHeight;
    }

    function renderChatMessages(messages) {
        var list = document.getElementById("ocChatMessages");
        if (!list || !Array.isArray(messages)) return;

        var added = 0;
        messages.forEach(function (m) {
            if (!m || !m.id || knownMessageIds.has(m.id)) return;
            knownMessageIds.add(m.id);
            added++;

            var isSelf = m.peer_id === peerId;
            var item = document.createElement("div");
            item.className = "oc-chat-msg" + (isSelf ? " is-self" : "");
            item.innerHTML =
                '<div class="oc-chat-meta">' +
                '<span class="oc-chat-sender">' + escapeHtml(m.name) + '</span>' +
                '<span class="oc-chat-time">' + escapeHtml(m.time || "") + '</span>' +
                '</div>' +
                '<div class="oc-chat-text">' + escapeHtml(m.text) + '</div>';
            list.appendChild(item);
        });

        if (added > 0) {
            list.scrollTop = list.scrollHeight;
            var panel = document.getElementById("ocChatPanel");
            var badge = document.getElementById("ocChatUnread");
            if (panel && panel.classList.contains("is-collapsed") && badge) {
                var cur = parseInt(badge.textContent || "0", 10) || 0;
                badge.textContent = String(cur + added);
                badge.style.display = "inline-flex";
            }
        }
    }

    function updateOnlineUsersUI(peers) {
        var countEl = document.getElementById("ocOnlineCount");
        var listEl = document.getElementById("ocOnlineList");
        if (countEl) {
            countEl.textContent = String(peers.length);
        }
        if (listEl) {
            listEl.innerHTML = peers.map(function (p) {
                var isSelf = p.peer_id === peerId;
                var micBadge = p.mic_on
                    ? (p.speaking ? '<span class="oc-user-mic is-speaking">Speaking</span>' : '<span class="oc-user-mic">Mic On</span>')
                    : "";
                return '<div class="oc-online-user">' +
                    '<span class="oc-user-dot' + (p.speaking ? ' is-speaking' : '') + '"></span>' +
                    '<span class="oc-user-name">' + escapeHtml(p.name) + (isSelf ? " (You)" : "") + '</span>' +
                    micBadge +
                    '</div>';
            }).join("");
        }
    }

    // =========================================================
    // Remote 3D Avatars in PlayCanvas
    // =========================================================
    function makeRemoteNameTag(app, label) {
        var canvas = document.createElement("canvas");
        canvas.width = 512;
        canvas.height = 128;
        var ctx = canvas.getContext("2d");

        ctx.clearRect(0, 0, 512, 128);
        ctx.fillStyle = "rgba(18, 18, 24, 0.86)";
        ctx.beginPath();
        ctx.roundRect(36, 20, 440, 88, 44);
        ctx.fill();
        ctx.strokeStyle = "rgba(255, 255, 255, 0.25)";
        ctx.lineWidth = 4;
        ctx.stroke();

        ctx.fillStyle = "#22d3ee";
        ctx.beginPath();
        ctx.arc(82, 64, 16, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = "#ffffff";
        ctx.font = "600 36px Inter, Arial, sans-serif";
        ctx.textAlign = "left";
        ctx.textBaseline = "middle";
        ctx.fillText((label || "Guest").slice(0, 14), 114, 66);

        var tex = new pc.Texture(app.graphicsDevice, {
            width: 512,
            height: 128,
            format: pc.PIXELFORMAT_R8_G8_B8_A8,
            mipmaps: true
        });
        tex.setSource(canvas);

        var mat = new pc.StandardMaterial();
        mat.diffuse = new pc.Color(1, 1, 1);
        mat.diffuseMap = tex;
        mat.emissive = new pc.Color(1, 1, 1);
        mat.emissiveMap = tex;
        mat.emissiveIntensity = 0.9;
        mat.opacityMap = tex;
        mat.blendType = pc.BLEND_NORMAL;
        mat.alphaTest = 0.1;
        mat.cull = pc.CULLFACE_NONE;
        mat.update();

        var tag = new pc.Entity("OC_RemoteTag");
        tag.addComponent("render", { type: "plane", material: mat, castShadows: false, receiveShadows: false });
        tag.setLocalPosition(0, 2.02, 0);
        tag.setLocalScale(-0.75, 1, 0.19);
        tag.setLocalEulerAngles(90, 0, 0);
        return tag;
    }

    function createRemoteAvatarEntity(app, peer) {
        var root = new pc.Entity("OC_Remote_" + peer.peer_id);

        var bodyMat = new pc.StandardMaterial();
        bodyMat.diffuse.fromString("#6366f1");
        bodyMat.emissive.fromString("#6366f1");
        bodyMat.emissiveIntensity = 0.18;
        bodyMat.update();

        var headMat = new pc.StandardMaterial();
        headMat.diffuse.fromString("#22d3ee");
        headMat.emissive.fromString("#22d3ee");
        headMat.emissiveIntensity = 0.22;
        headMat.update();

        var body = new pc.Entity("Body");
        body.addComponent("render", { type: "capsule", material: bodyMat });
        body.setLocalPosition(0, 0.95, 0);
        body.setLocalScale(0.45, 0.55, 0.35);
        root.addChild(body);

        var head = new pc.Entity("Head");
        head.addComponent("render", { type: "sphere", material: headMat });
        head.setLocalPosition(0, 1.56, 0);
        head.setLocalScale(0.38, 0.38, 0.38);
        root.addChild(head);

        var ringMat = new pc.StandardMaterial();
        ringMat.diffuse.fromString("#22c55e");
        ringMat.emissive.fromString("#22c55e");
        ringMat.emissiveIntensity = 1.0;
        ringMat.update();

        var ring = new pc.Entity("SpeakRing");
        ring.addComponent("render", { type: "cylinder", material: ringMat });
        ring.setLocalPosition(0, 0.04, 0);
        ring.setLocalScale(0.85, 0.02, 0.85);
        ring.enabled = false;
        root.addChild(ring);

        var tag = makeRemoteNameTag(app, peer.name);
        root.addChild(tag);

        root.setPosition(peer.x || 0, peer.y || 0, peer.z || 0);
        app.root.addChild(root);

        return {
            entity: root,
            tag: tag,
            ring: ring,
            targetPos: new pc.Vec3(peer.x || 0, peer.y || 0, peer.z || 0),
            targetYaw: peer.yaw || 0,
            speaking: !!peer.speaking
        };
    }

    function syncRemoteAvatars(peers) {
        var app = getPcApp();
        if (!app) return;

        var activeIds = {};
        peers.forEach(function (p) {
            if (!p || p.peer_id === peerId) return;
            activeIds[p.peer_id] = true;

            if (!knownPeerMap[p.peer_id]) {
                knownPeerMap[p.peer_id] = p.name;
                appendSystemMessage(p.name + " joined the space");
            }

            if (!remoteAvatars[p.peer_id]) {
                remoteAvatars[p.peer_id] = createRemoteAvatarEntity(app, p);
            } else {
                remoteAvatars[p.peer_id].targetPos.set(p.x || 0, p.y || 0, p.z || 0);
                remoteAvatars[p.peer_id].targetYaw = p.yaw || 0;
                remoteAvatars[p.peer_id].speaking = !!p.speaking;
            }
        });

        Object.keys(remoteAvatars).forEach(function (pid) {
            if (!activeIds[pid]) {
                var leftName = knownPeerMap[pid];
                if (leftName) {
                    appendSystemMessage(leftName + " left the space");
                    delete knownPeerMap[pid];
                }
                if (remoteAvatars[pid].entity && !remoteAvatars[pid].entity._destroyed) {
                    remoteAvatars[pid].entity.destroy();
                }
                delete remoteAvatars[pid];
                closePeerConnection(pid);
            }
        });
    }

    // =========================================================
    // WebRTC Voice Chat
    // =========================================================
    function sendRtcSignal(toPeer, type, payload) {
        var body = new URLSearchParams({
            action: "pt_mv_rtc_signal",
            from: peerId,
            to: toPeer,
            type: type,
            payload: JSON.stringify(payload)
        });
        fetch(ajaxUrl, {
            method: "POST",
            credentials: "same-origin",
            body: body
        }).catch(function () {});
    }

    function closePeerConnection(remoteId) {
        if (peerConnections[remoteId]) {
            try { peerConnections[remoteId].close(); } catch (e) {}
            delete peerConnections[remoteId];
        }
        if (remoteAudioEls[remoteId]) {
            remoteAudioEls[remoteId].srcObject = null;
            remoteAudioEls[remoteId].remove();
            delete remoteAudioEls[remoteId];
        }
    }

    function getOrCreatePeerConnection(remoteId) {
        if (peerConnections[remoteId]) return peerConnections[remoteId];

        var pcConn = new RTCPeerConnection(rtcConfig);
        peerConnections[remoteId] = pcConn;

        if (localStream) {
            localStream.getTracks().forEach(function (track) {
                pcConn.addTrack(track, localStream);
            });
        }

        pcConn.onicecandidate = function (e) {
            if (e.candidate) {
                sendRtcSignal(remoteId, "ice", e.candidate);
            }
        };

        pcConn.ontrack = function (e) {
            var audio = remoteAudioEls[remoteId];
            if (!audio) {
                audio = document.createElement("audio");
                audio.autoplay = true;
                audio.playsInline = true;
                document.body.appendChild(audio);
                remoteAudioEls[remoteId] = audio;
            }
            if (e.streams && e.streams[0]) {
                audio.srcObject = e.streams[0];
                audio.play().catch(function () {});
            }
        };

        return pcConn;
    }

    function handleRtcSignals(signals) {
        if (!Array.isArray(signals) || signals.length === 0) return;

        signals.forEach(function (sig) {
            if (!sig || !sig.from || !sig.type) return;
            var remoteId = sig.from;
            var payload = null;
            try {
                payload = JSON.parse(sig.payload);
            } catch (e) {
                return;
            }

            var pcConn = getOrCreatePeerConnection(remoteId);
            if (sig.type === "offer") {
                pcConn.setRemoteDescription(new RTCSessionDescription(payload))
                    .then(function () { return pcConn.createAnswer(); })
                    .then(function (ans) { return pcConn.setLocalDescription(ans); })
                    .then(function () {
                        sendRtcSignal(remoteId, "answer", pcConn.localDescription);
                    })
                    .catch(function () {});
            } else if (sig.type === "answer") {
                if (pcConn.signalingState === "have-local-offer") {
                    pcConn.setRemoteDescription(new RTCSessionDescription(payload)).catch(function () {});
                }
            } else if (sig.type === "ice") {
                pcConn.addIceCandidate(new RTCIceCandidate(payload)).catch(function () {});
            }
        });
    }

    function connectVoiceToPeers(peers) {
        if (!micOn || !localStream) return;
        peers.forEach(function (p) {
            if (!p || p.peer_id === peerId) return;
            if (!peerConnections[p.peer_id] && peerId < p.peer_id) {
                var pcConn = getOrCreatePeerConnection(p.peer_id);
                pcConn.createOffer()
                    .then(function (offer) { return pcConn.setLocalDescription(offer); })
                    .then(function () {
                        sendRtcSignal(p.peer_id, "offer", pcConn.localDescription);
                    })
                    .catch(function () {});
            }
        });
    }

    function startSpeakingDetector(stream) {
        try {
            var AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            audioCtx = new AudioCtx();
            var src = audioCtx.createMediaStreamSource(stream);
            analyser = audioCtx.createAnalyser();
            analyser.fftSize = 256;
            src.connect(analyser);
            var data = new Uint8Array(analyser.frequencyBinCount);

            var tick = function () {
                if (!micOn || !analyser) {
                    isSpeaking = false;
                    return;
                }
                analyser.getByteFrequencyData(data);
                var sum = 0;
                for (var i = 0; i < data.length; i++) sum += data[i];
                var avg = sum / data.length;
                isSpeaking = avg > 14;
                var micBtn = document.getElementById("ocMicBtn");
                if (micBtn) micBtn.classList.toggle("is-speaking", isSpeaking);
                requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        } catch (e) {}
    }

    function toggleMic() {
        var micBtn = document.getElementById("ocMicBtn");
        if (micOn) {
            micOn = false;
            isSpeaking = false;
            if (localStream) {
                localStream.getTracks().forEach(function (t) { t.stop(); });
                localStream = null;
            }
            if (audioCtx) {
                try { audioCtx.close(); } catch (e) {}
                audioCtx = null;
                analyser = null;
            }
            Object.keys(peerConnections).forEach(closePeerConnection);
            if (micBtn) {
                micBtn.classList.remove("is-active", "is-speaking");
                micBtn.querySelector("span").textContent = "Mic Off";
            }
            return;
        }

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert("Browser does not support microphone access.");
            return;
        }

        navigator.mediaDevices.getUserMedia({ audio: true, video: false })
            .then(function (stream) {
                localStream = stream;
                micOn = true;
                if (micBtn) {
                    micBtn.classList.add("is-active");
                    micBtn.querySelector("span").textContent = "Mic On";
                }
                startSpeakingDetector(stream);
                sendHeartbeat();
            })
            .catch(function () {
                alert("Please allow microphone permission to talk in the Metaverse.");
            });
    }

    // =========================================================
    // Heartbeat & Chat Network Loop
    // =========================================================
    function sendHeartbeat() {
        var tr = getLocalPlayerTransform();
        var body = new URLSearchParams({
            action: "pt_mv_heartbeat",
            room: currentRoom,
            peer_id: peerId,
            name: localName,
            x: tr.x,
            y: tr.y,
            z: tr.z,
            yaw: tr.yaw,
            speaking: isSpeaking ? "1" : "0",
            mic_on: micOn ? "1" : "0"
        });

        fetch(ajaxUrl, {
            method: "POST",
            credentials: "same-origin",
            body: body
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success || !res.data) return;
                var peers = res.data.peers || [];
                updateOnlineUsersUI(peers);
                syncRemoteAvatars(peers);
                renderChatMessages(res.data.messages || []);
                handleRtcSignals(res.data.signals || []);
                connectVoiceToPeers(peers);
            })
            .catch(function () {});
    }

    function sendChatText(text) {
        var clean = String(text || "").trim();
        if (!clean) return;

        var body = new URLSearchParams({
            action: "pt_mv_send_chat",
            room: currentRoom,
            peer_id: peerId,
            name: localName,
            text: clean
        });

        fetch(ajaxUrl, {
            method: "POST",
            credentials: "same-origin",
            body: body
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.success && res.data && res.data.messages) {
                    renderChatMessages(res.data.messages);
                }
            })
            .catch(function () {});
    }

    // =========================================================
    // Bind HUD Events & PlayCanvas Update Loop
    // =========================================================
    function bindUI() {
        var chatPanel = document.getElementById("ocChatPanel");
        var chatToggle = document.getElementById("ocChatToggleBtn");
        var chatInput = document.getElementById("ocChatInput");
        var chatSend = document.getElementById("ocChatSendBtn");
        var micBtn = document.getElementById("ocMicBtn");
        var onlineBtn = document.getElementById("ocOnlineBtn");
        var onlinePopover = document.getElementById("ocOnlinePopover");
        var unreadBadge = document.getElementById("ocChatUnread");

        // Prevent keyboard/mouse events in chat panel from moving PlayCanvas actor
        if (chatPanel) {
            ["keydown", "keyup", "keypress", "mousedown", "wheel"].forEach(function (ev) {
                chatPanel.addEventListener(ev, function (e) {
                    e.stopPropagation();
                });
            });
        }

        if (chatToggle && chatPanel) {
            chatToggle.addEventListener("click", function (e) {
                e.stopPropagation();
                var collapsed = chatPanel.classList.toggle("is-collapsed");
                if (!collapsed && unreadBadge) {
                    unreadBadge.textContent = "0";
                    unreadBadge.style.display = "none";
                    if (chatInput) chatInput.focus();
                }
            });
        }

        if (chatSend && chatInput) {
            chatSend.addEventListener("click", function () {
                sendChatText(chatInput.value);
                chatInput.value = "";
            });
            chatInput.addEventListener("keydown", function (e) {
                e.stopPropagation();
                if (e.key === "Enter") {
                    e.preventDefault();
                    sendChatText(chatInput.value);
                    chatInput.value = "";
                }
            });
        }

        document.querySelectorAll(".oc-react-btn").forEach(function (btn) {
            btn.addEventListener("click", function (e) {
                e.stopPropagation();
                var emoji = this.getAttribute("data-emoji");
                if (emoji) sendChatText(emoji);
            });
        });

        if (micBtn) {
            micBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                toggleMic();
            });
        }

        if (onlineBtn && onlinePopover) {
            onlineBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                onlinePopover.classList.toggle("is-open");
            });
            document.addEventListener("click", function (e) {
                if (!onlinePopover.contains(e.target) && !onlineBtn.contains(e.target)) {
                    onlinePopover.classList.remove("is-open");
                }
            });
        }

        // Track room changes from space switcher
        document.querySelectorAll(".oc-space-option").forEach(function (opt) {
            opt.addEventListener("click", function () {
                var nextScene = this.getAttribute("data-scene");
                if (nextScene && nextScene !== currentRoom) {
                    currentRoom = nextScene;
                    knownMessageIds.clear();
                    knownPeerMap = {};
                    var list = document.getElementById("ocChatMessages");
                    if (list) list.innerHTML = "";
                    sendHeartbeat();
                }
            });
        });
    }

    function initPlayCanvasSync() {
        var app = getPcApp();
        if (!app) {
            setTimeout(initPlayCanvasSync, 200);
            return;
        }

        app.on("update", function (dt) {
            var camPos = window.globalPlayerCamera ? window.globalPlayerCamera.getPosition() : null;
            Object.keys(remoteAvatars).forEach(function (pid) {
                var r = remoteAvatars[pid];
                if (!r || !r.entity || r.entity._destroyed) return;
                var cur = r.entity.getPosition();
                cur.lerp(cur, r.targetPos, Math.min(1, dt * 8));
                r.entity.setPosition(cur);
                r.entity.setEulerAngles(0, r.targetYaw, 0);
                if (r.ring) r.ring.enabled = !!r.speaking;
                if (r.tag && camPos) {
                    r.tag.lookAt(camPos);
                    r.tag.rotateLocal(90, 0, 0);
                }
            });
        });
    }

    bindUI();
    initPlayCanvasSync();
    sendHeartbeat();
    setInterval(sendHeartbeat, 1500);
})();
