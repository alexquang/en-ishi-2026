/**
 * Zoom-like Group Meeting Room powered by PeerJS (WebRTC) + WordPress AJAX room sync.
 */
(function () {
  "use strict";

  function createSilentAudioStream() {
    try {
      var AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return new MediaStream();
      var ctx = new AudioCtx();
      var osc = ctx.createOscillator();
      var dst = ctx.createMediaStreamDestination();
      var gain = ctx.createGain();
      gain.gain.value = 0;
      osc.connect(gain);
      gain.connect(dst);
      osc.start();
      return dst.stream;
    } catch (e) {
      return new MediaStream();
    }
  }

  function escapeHtml(str) {
    return String(str || "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  window.ptInitZoomMeet = function (cfg) {
    var root = document.querySelector(cfg.parentNode || "#meet");
    if (!root) return;

    var ajaxUrl = cfg.ajaxUrl || "/wp-admin/admin-ajax.php";
    var roomName = cfg.room || "enishi-room";
    var subject = cfg.subject || "Group Meeting";
    var userName = cfg.userName || "Guest";
    var userAvatar = cfg.userAvatar || "";

    if (root.dataset.ptZmeetActiveRoom === roomName && root.querySelector(".pt-zmeet-root") && !root.querySelector(".pt-zmeet-overlay")) {
      return;
    }
    root.dataset.ptZmeetActiveRoom = roomName;

    var localStream = null;
    var screenStream = null;
    var peer = null;
    var myPeerId = "";
    var syncTimer = null;
    var isJoined = false;
    var isMicOn = true;
    var isCamOn = true;
    var isScreenSharing = false;
    var activeTab = "chat";
    var knownChatCount = 0;

    // peerId -> { call, stream, info }
    var remotePeers = {};

    var ICONS = {
      users: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
      mic: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>',
      micOff: '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><line x1="1" y1="1" x2="23" y2="23"/><path d="M9 9v3a3 3 0 0 0 5.12 2.12M15 9.34V4a3 3 0 0 0-5.94-.6"/><path d="M17 16.95A7 7 0 0 1 5 12v-2m14 0v2a7 7 0 0 1-.11 1.23"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>',
      cam: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/></svg>',
      screen: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>',
      chat: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
      leave: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.68 13.31a16 16 0 0 0 3.41 2.6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7 2 2 0 0 1 1.72 2v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.42 19.42 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91"/><line x1="23" y1="1" x2="1" y2="23"/></svg>'
    };

    root.innerHTML =
      '<div class="pt-zmeet-root">' +
        '<div class="pt-zmeet-topbar">' +
          '<div class="pt-zmeet-topbar-left">' +
            '<span class="pt-zmeet-status-dot"></span>' +
            '<span class="pt-zmeet-room-title">' + escapeHtml(subject) + "</span>" +
          "</div>" +
          '<div class="pt-zmeet-topbar-right">' +
            '<span class="pt-zmeet-pill" id="ptZmeetStatusText">Connecting...</span>' +
            '<span class="pt-zmeet-pill" id="ptZmeetCountPill">' + ICONS.users + " 1</span>" +
          "</div>" +
        "</div>" +
        '<div class="pt-zmeet-main">' +
          '<div class="pt-zmeet-stage">' +
            '<div class="pt-zmeet-grid count-1" id="ptZmeetGrid"></div>' +
          "</div>" +
          '<aside class="pt-zmeet-sidebar is-open" id="ptZmeetSidebar">' +
            '<div class="pt-zmeet-sidebar-tabs">' +
              '<button type="button" class="pt-zmeet-sidebar-tab is-active" data-ztab="chat">Chat</button>' +
              '<button type="button" class="pt-zmeet-sidebar-tab" data-ztab="participants">Participants</button>' +
            "</div>" +
            '<div class="pt-zmeet-chat-list" id="ptZmeetChatList"></div>' +
            '<div class="pt-zmeet-participants-list" id="ptZmeetParticipantsList" style="display:none;"></div>' +
            '<div class="pt-zmeet-chat-form" id="ptZmeetChatForm">' +
              '<input type="text" id="ptZmeetChatInput" placeholder="Send a message..." autocomplete="off" />' +
              '<button type="button" id="ptZmeetChatSendBtn">Send</button>' +
            "</div>" +
          "</aside>" +
        "</div>" +
        '<div class="pt-zmeet-controls">' +
          '<button type="button" class="pt-zmeet-ctrl-btn" id="ptZmeetMicBtn">' + ICONS.mic + " <span>Mute</span></button>" +
          '<button type="button" class="pt-zmeet-ctrl-btn" id="ptZmeetCamBtn">' + ICONS.cam + " <span>Stop Video</span></button>" +
          '<button type="button" class="pt-zmeet-ctrl-btn" id="ptZmeetScreenBtn">' + ICONS.screen + " <span>Share Screen</span></button>" +
          '<button type="button" class="pt-zmeet-ctrl-btn is-active" id="ptZmeetSidebarBtn">' + ICONS.chat + " <span>Chat</span></button>" +
          '<button type="button" class="pt-zmeet-ctrl-btn is-leave" id="ptZmeetLeaveBtn">' + ICONS.leave + " <span>Leave</span></button>" +
        "</div>" +
      "</div>";

    var gridEl = root.querySelector("#ptZmeetGrid");
    var statusTextEl = root.querySelector("#ptZmeetStatusText");
    var countPillEl = root.querySelector("#ptZmeetCountPill");
    var sidebarEl = root.querySelector("#ptZmeetSidebar");
    var chatListEl = root.querySelector("#ptZmeetChatList");
    var participantsListEl = root.querySelector("#ptZmeetParticipantsList");
    var chatFormEl = root.querySelector("#ptZmeetChatForm");
    var chatInputEl = root.querySelector("#ptZmeetChatInput");
    var chatSendBtn = root.querySelector("#ptZmeetChatSendBtn");
    var micBtn = root.querySelector("#ptZmeetMicBtn");
    var camBtn = root.querySelector("#ptZmeetCamBtn");
    var screenBtn = root.querySelector("#ptZmeetScreenBtn");
    var sidebarBtn = root.querySelector("#ptZmeetSidebarBtn");
    var leaveBtn = root.querySelector("#ptZmeetLeaveBtn");

    function updateGridClass() {
      var total = 1 + Object.keys(remotePeers).length;
      gridEl.className = "pt-zmeet-grid";
      if (total <= 4) {
        gridEl.classList.add("count-" + total);
      }
      countPillEl.innerHTML = ICONS.users + " " + total;
    }

    function createOrUpdateTile(id, label, avatar, stream, isLocal, micEnabled, camEnabled) {
      var tileId = "pt-zmeet-tile-" + id;
      var tile = document.getElementById(tileId);
      if (!tile) {
        tile = document.createElement("div");
        tile.id = tileId;
        tile.className = "pt-zmeet-tile" + (isLocal ? " is-local" : "");
        tile.innerHTML =
          '<video autoplay playsinline ' + (isLocal ? "muted" : "") + "></video>" +
          '<div class="pt-zmeet-avatar-fallback">' +
            (avatar
              ? '<img src="' + escapeHtml(avatar) + '" alt="" />'
              : '<div class="pt-zmeet-avatar-initial">' + escapeHtml((label || "G").charAt(0).toUpperCase()) + "</div>") +
          "</div>" +
          '<div class="pt-zmeet-tile-label">' +
            '<span class="pt-zmeet-mic-off" style="display:none;">' + ICONS.micOff + "</span>" +
            "<span>" + escapeHtml(label) + (isLocal ? " (You)" : "") + "</span>" +
          "</div>";
        gridEl.appendChild(tile);
      }

      var videoEl = tile.querySelector("video");
      var fallbackEl = tile.querySelector(".pt-zmeet-avatar-fallback");
      var micSlashEl = tile.querySelector(".pt-zmeet-mic-off");

      if (stream && videoEl.srcObject !== stream) {
        videoEl.srcObject = stream;
        videoEl.play().catch(function () {});
      }

      var hasLiveVideo =
        camEnabled !== false &&
        stream &&
        stream.getVideoTracks().some(function (t) {
          return t.readyState === "live" && t.enabled;
        });

      fallbackEl.style.display = hasLiveVideo ? "none" : "flex";
      videoEl.style.display = hasLiveVideo ? "block" : "none";
      if (micSlashEl) {
        micSlashEl.style.display = micEnabled === false ? "inline-block" : "none";
      }
      if (isLocal) {
        tile.classList.toggle("is-screen", isScreenSharing);
      }
      updateGridClass();
    }

    function removeRemoteTile(peerId) {
      var tile = document.getElementById("pt-zmeet-tile-" + peerId);
      if (tile && tile.parentNode) {
        tile.parentNode.removeChild(tile);
      }
      updateGridClass();
    }

    function renderParticipantsList() {
      var html =
        '<div class="pt-zmeet-participant-row">' +
          "<span><strong>" + escapeHtml(userName) + "</strong> (You)</span>" +
          '<span style="color:' + (isMicOn ? "#10b981" : "#ef4444") + ';">' + (isMicOn ? ICONS.mic : ICONS.micOff) + "</span>" +
        "</div>";

      Object.keys(remotePeers).forEach(function (pid) {
        var info = remotePeers[pid].info || {};
        var remoteMic = info.mic_on !== false;
        html +=
          '<div class="pt-zmeet-participant-row">' +
            "<span>" + escapeHtml(info.user_name || "Member") + "</span>" +
            '<span style="color:' + (remoteMic ? "#10b981" : "#ef4444") + ';">' + (remoteMic ? ICONS.mic : ICONS.micOff) + "</span>" +
          "</div>";
      });
      participantsListEl.innerHTML = html;
    }

    function renderChatMessages(messages) {
      if (!Array.isArray(messages)) return;
      if (messages.length === knownChatCount) return;
      knownChatCount = messages.length;

      chatListEl.innerHTML = messages
        .map(function (m) {
          return (
            '<div class="pt-zmeet-chat-msg">' +
              '<div class="pt-zmeet-chat-msg-head">' +
                "<strong>" + escapeHtml(m.user_name || "Member") + "</strong>" +
                "<span>" + escapeHtml(m.time || "") + "</span>" +
              "</div>" +
              "<div>" + escapeHtml(m.text || "") + "</div>" +
            "</div>"
          );
        })
        .join("");
      chatListEl.scrollTop = chatListEl.scrollHeight;
    }

    function bindCallEvents(call, remotePeerId) {
      if (!remotePeers[remotePeerId]) {
        remotePeers[remotePeerId] = { call: call, stream: null, info: {} };
      } else {
        remotePeers[remotePeerId].call = call;
      }

      call.on("stream", function (remoteStream) {
        if (!remotePeers[remotePeerId]) return;
        remotePeers[remotePeerId].stream = remoteStream;
        var info = remotePeers[remotePeerId].info || {};
        createOrUpdateTile(
          remotePeerId,
          info.user_name || "Member",
          info.avatar || "",
          remoteStream,
          false,
          info.mic_on !== false,
          info.cam_on !== false
        );
      });

      call.on("close", function () {
        delete remotePeers[remotePeerId];
        removeRemoteTile(remotePeerId);
        renderParticipantsList();
      });

      call.on("error", function () {
        delete remotePeers[remotePeerId];
        removeRemoteTile(remotePeerId);
        renderParticipantsList();
      });
    }

    function replaceOutgoingVideoTrack(newTrack) {
      Object.keys(remotePeers).forEach(function (pid) {
        var entry = remotePeers[pid];
        if (!entry || !entry.call || !entry.call.peerConnection) return;
        var senders = entry.call.peerConnection.getSenders();
        senders.forEach(function (sender) {
          if (sender.track && sender.track.kind === "video") {
            sender.replaceTrack(newTrack).catch(function () {});
          }
        });
      });
    }

    function syncRoomWithServer() {
      if (!isJoined || !myPeerId) return;
      var body = new URLSearchParams({
        action: "pt_meet_sync",
        room: roomName,
        peer_id: myPeerId,
        user_name: userName,
        avatar: userAvatar,
        mic_on: isMicOn ? "1" : "0",
        cam_on: isCamOn ? "1" : "0",
      });

      fetch(ajaxUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: body.toString(),
        credentials: "same-origin",
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (res) {
          if (!res || !res.success || !res.data) return;
          var peers = Array.isArray(res.data.peers) ? res.data.peers : [];
          var activeIds = {};

          peers.forEach(function (p) {
            if (!p || !p.peer_id || p.peer_id === myPeerId) return;
            activeIds[p.peer_id] = true;

            if (!remotePeers[p.peer_id]) {
              remotePeers[p.peer_id] = { call: null, stream: null, info: p };
              createOrUpdateTile(
                p.peer_id,
                p.user_name || "Member",
                p.avatar || "",
                null,
                false,
                p.mic_on !== false,
                false
              );
              if (peer && localStream && myPeerId < p.peer_id) {
                var call = peer.call(p.peer_id, localStream);
                if (call) {
                  bindCallEvents(call, p.peer_id);
                }
              }
            } else {
              remotePeers[p.peer_id].info = p;
              if (remotePeers[p.peer_id].stream) {
                createOrUpdateTile(
                  p.peer_id,
                  p.user_name || "Member",
                  p.avatar || "",
                  remotePeers[p.peer_id].stream,
                  false,
                  p.mic_on !== false,
                  p.cam_on !== false
                );
              }
            }
          });

          Object.keys(remotePeers).forEach(function (pid) {
            if (!activeIds[pid]) {
              if (remotePeers[pid].call) {
                try {
                  remotePeers[pid].call.close();
                } catch (e) {}
              }
              delete remotePeers[pid];
              removeRemoteTile(pid);
            }
          });

          renderParticipantsList();
          renderChatMessages(res.data.messages || []);
        })
        .catch(function () {});
    }

    function leaveMeeting(showEndedOverlay) {
      isJoined = false;
      delete root.dataset.ptZmeetActiveRoom;
      if (syncTimer) {
        clearInterval(syncTimer);
        syncTimer = null;
      }

      if (myPeerId) {
        var body = new URLSearchParams({
          action: "pt_meet_leave",
          room: roomName,
          peer_id: myPeerId,
        });
        if (navigator.sendBeacon) {
          navigator.sendBeacon(ajaxUrl, body);
        } else {
          fetch(ajaxUrl, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: body.toString(),
            keepalive: true,
          }).catch(function () {});
        }
      }

      Object.keys(remotePeers).forEach(function (pid) {
        if (remotePeers[pid] && remotePeers[pid].call) {
          try {
            remotePeers[pid].call.close();
          } catch (e) {}
        }
      });
      remotePeers = {};

      if (peer) {
        try {
          peer.destroy();
        } catch (e) {}
        peer = null;
      }

      if (localStream) {
        localStream.getTracks().forEach(function (t) {
          t.stop();
        });
        localStream = null;
      }
      if (screenStream) {
        screenStream.getTracks().forEach(function (t) {
          t.stop();
        });
        screenStream = null;
      }

      if (showEndedOverlay) {
        var overlay = document.createElement("div");
        overlay.className = "pt-zmeet-overlay";
        overlay.innerHTML =
          "<h3>You left the meeting</h3>" +
          "<p>Click below to rejoin the group meeting room.</p>" +
          '<button type="button" class="pt-zmeet-primary-btn" id="ptZmeetRejoinBtn"><i class="fa-solid fa-rotate-right"></i> Rejoin Meeting</button>';
        root.querySelector(".pt-zmeet-root").appendChild(overlay);
        overlay.querySelector("#ptZmeetRejoinBtn").addEventListener("click", function () {
          window.ptInitZoomMeet(cfg);
        });
      }
    }

    function ensurePeerJsLoaded() {
      if (typeof window.Peer !== "undefined") {
        return Promise.resolve(true);
      }
      return new Promise(function (resolve) {
        var existing = document.querySelector('script[src*="peerjs"]');
        var waitTicks = 0;
        var checkTimer = setInterval(function () {
          waitTicks++;
          if (typeof window.Peer !== "undefined") {
            clearInterval(checkTimer);
            resolve(true);
          } else if (waitTicks >= 20) {
            clearInterval(checkTimer);
            var fallbackScript = document.createElement("script");
            fallbackScript.src = "https://cdn.jsdelivr.net/npm/peerjs@1.5.4/dist/peerjs.min.js";
            fallbackScript.onload = function () {
              resolve(typeof window.Peer !== "undefined");
            };
            fallbackScript.onerror = function () {
              resolve(false);
            };
            document.head.appendChild(fallbackScript);
          }
        }, 150);
        if (!existing) {
          var s = document.createElement("script");
          s.src = "https://unpkg.com/peerjs@1.5.4/dist/peerjs.min.js";
          document.head.appendChild(s);
        }
      });
    }

    async function startMeeting() {
      try {
        localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
        isMicOn = true;
        isCamOn = true;
      } catch (e1) {
        try {
          localStream = await navigator.mediaDevices.getUserMedia({ audio: true });
          isMicOn = true;
          isCamOn = false;
        } catch (e2) {
          localStream = createSilentAudioStream();
          isMicOn = false;
          isCamOn = false;
        }
      }

      micBtn.classList.toggle("is-off", !isMicOn);
      micBtn.querySelector("span").textContent = isMicOn ? "Mute" : "Unmute";
      camBtn.classList.toggle("is-off", !isCamOn);
      camBtn.querySelector("span").textContent = isCamOn ? "Stop Video" : "Start Video";

      createOrUpdateTile("local", userName, userAvatar, localStream, true, isMicOn, isCamOn);
      renderParticipantsList();

      var hasPeerLib = await ensurePeerJsLoaded();
      if (!hasPeerLib || typeof window.Peer === "undefined") {
        myPeerId = "http-" + Math.random().toString(36).slice(2, 10);
        isJoined = true;
        statusTextEl.textContent = "Connected";
        syncRoomWithServer();
        syncTimer = setInterval(syncRoomWithServer, 2500);
        return;
      }

      var fallbackTimer = setTimeout(function () {
        if (!isJoined) {
          myPeerId = "http-" + Math.random().toString(36).slice(2, 10);
          isJoined = true;
          statusTextEl.textContent = "Connected";
          syncRoomWithServer();
          if (!syncTimer) {
            syncTimer = setInterval(syncRoomWithServer, 2500);
          }
        }
      }, 4000);

      peer = new window.Peer(undefined, {
        debug: 1,
        config: {
          iceServers: [
            { urls: "stun:stun.l.google.com:19302" },
            { urls: "stun:stun1.l.google.com:19302" },
          ],
        },
      });

      peer.on("open", function (id) {
        clearTimeout(fallbackTimer);
        myPeerId = id;
        isJoined = true;
        statusTextEl.textContent = "Connected";
        syncRoomWithServer();
        if (!syncTimer) {
          syncTimer = setInterval(syncRoomWithServer, 2500);
        }
      });

      peer.on("call", function (call) {
        call.answer(localStream || createSilentAudioStream());
        bindCallEvents(call, call.peer);
      });

      peer.on("error", function () {
        if (!isJoined) {
          myPeerId = "http-" + Math.random().toString(36).slice(2, 10);
          isJoined = true;
          statusTextEl.textContent = "Connected";
          syncRoomWithServer();
          if (!syncTimer) {
            syncTimer = setInterval(syncRoomWithServer, 2500);
          }
        }
      });
    }

    // Controls
    micBtn.addEventListener("click", function () {
      if (!localStream) return;
      var audioTracks = localStream.getAudioTracks();
      if (!audioTracks.length) return;
      isMicOn = !isMicOn;
      audioTracks.forEach(function (t) {
        t.enabled = isMicOn;
      });
      micBtn.classList.toggle("is-off", !isMicOn);
      micBtn.querySelector("span").textContent = isMicOn ? "Mute" : "Unmute";
      createOrUpdateTile("local", userName, userAvatar, localStream, true, isMicOn, isCamOn);
      syncRoomWithServer();
    });

    camBtn.addEventListener("click", function () {
      if (!localStream) return;
      var videoTracks = localStream.getVideoTracks();
      if (!videoTracks.length) return;
      isCamOn = !isCamOn;
      videoTracks.forEach(function (t) {
        t.enabled = isCamOn;
      });
      camBtn.classList.toggle("is-off", !isCamOn);
      camBtn.querySelector("span").textContent = isCamOn ? "Stop Video" : "Start Video";
      createOrUpdateTile("local", userName, userAvatar, localStream, true, isMicOn, isCamOn);
      syncRoomWithServer();
    });

    screenBtn.addEventListener("click", async function () {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) return;
      if (isScreenSharing) {
        if (screenStream) {
          screenStream.getTracks().forEach(function (t) {
            t.stop();
          });
          screenStream = null;
        }
        isScreenSharing = false;
        screenBtn.classList.remove("is-active");
        var camTrack = localStream ? localStream.getVideoTracks()[0] : null;
        if (camTrack) {
          replaceOutgoingVideoTrack(camTrack);
          createOrUpdateTile("local", userName, userAvatar, localStream, true, isMicOn, isCamOn);
        }
        return;
      }

      try {
        screenStream = await navigator.mediaDevices.getDisplayMedia({ video: true });
        var screenTrack = screenStream.getVideoTracks()[0];
        if (!screenTrack) return;
        isScreenSharing = true;
        screenBtn.classList.add("is-active");
        replaceOutgoingVideoTrack(screenTrack);
        createOrUpdateTile("local", userName, userAvatar, screenStream, true, isMicOn, true);

        screenTrack.onended = function () {
          if (isScreenSharing) {
            screenBtn.click();
          }
        };
      } catch (e) {}
    });

    sidebarBtn.addEventListener("click", function () {
      sidebarEl.classList.toggle("is-open");
      sidebarBtn.classList.toggle("is-active", sidebarEl.classList.contains("is-open"));
    });

    root.querySelectorAll(".pt-zmeet-sidebar-tab").forEach(function (tabBtn) {
      tabBtn.addEventListener("click", function () {
        activeTab = tabBtn.dataset.ztab || "chat";
        root.querySelectorAll(".pt-zmeet-sidebar-tab").forEach(function (b) {
          b.classList.toggle("is-active", b === tabBtn);
        });
        chatListEl.style.display = activeTab === "chat" ? "flex" : "none";
        if (chatFormEl) {
          chatFormEl.style.display = activeTab === "chat" ? "flex" : "none";
        }
        participantsListEl.style.display = activeTab === "participants" ? "flex" : "none";
      });
    });

    function submitChatMessage() {
      if (!chatInputEl) return;
      var text = chatInputEl.value.trim();
      if (!text) return;
      chatInputEl.value = "";
      var body = new URLSearchParams({
        action: "pt_meet_chat",
        room: roomName,
        user_name: userName,
        text: text,
      });
      fetch(ajaxUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: body.toString(),
        credentials: "same-origin",
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (res) {
          if (res && res.success && res.data && res.data.messages) {
            renderChatMessages(res.data.messages);
          }
        })
        .catch(function () {});
    }

    if (chatSendBtn) {
      chatSendBtn.addEventListener("click", function (e) {
        e.preventDefault();
        submitChatMessage();
      });
    }

    if (chatInputEl) {
      chatInputEl.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
          e.preventDefault();
          submitChatMessage();
        }
      });
    }

    leaveBtn.addEventListener("click", function () {
      leaveMeeting(true);
    });

    function handleLeaveOnExit() {
      leaveMeeting(false);
    }

    window.ptEndActiveGroupMeeting = handleLeaveOnExit;
    window.addEventListener("ptGroupTabWillChange", handleLeaveOnExit);
    window.addEventListener("pagehide", handleLeaveOnExit);
    window.addEventListener("beforeunload", handleLeaveOnExit);

    startMeeting();
  };
})();
