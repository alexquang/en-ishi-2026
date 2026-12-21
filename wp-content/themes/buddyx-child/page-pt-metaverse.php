<?php
/**
 * Template Name: Metaverse Lobby
 *
 * @package BuddyX_Child
 */

get_header();

$initial_rooms = function_exists( 'pt_mv_get_rooms_with_stats' ) ? pt_mv_get_rooms_with_stats() : array();
$default_3d    = home_url( '/playcanvas/' );
$ajax_url      = admin_url( 'admin-ajax.php' );
$current_uid   = get_current_user_id();
$is_admin      = current_user_can( 'manage_options' );
?>

<style>
body.page-template-page-pt-metaverse .site-sub-header,
body.page-template-page-pt-metaverse .entry-header {
    display: none !important;
}
body.page-template-page-pt-metaverse,
body.page-template-page-pt-metaverse .site,
body.page-template-page-pt-metaverse #content,
body.page-template-page-pt-metaverse .site-content,
body.page-template-page-pt-metaverse .container,
body.page-template-page-pt-metaverse #primary,
body.page-template-page-pt-metaverse .site-main,
body.page-template-page-pt-metaverse .site-footer,
body.page-template-page-pt-metaverse .site-footer-wrapper {
    max-width: 100% !important;
    width: 100% !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
    background: #f4f7fb !important;
    border-top: none !important;
}
body.page-template-page-pt-metaverse .site-main {
    padding: 0 !important;
    margin: 0 !important;
}
.pt-mv-lobby {
    width: 100%;
    margin: 0;
    min-height: calc(100vh - 160px);
    background: #f4f7fb;
    color: #0f172a;
    padding: 28px 18px 64px;
    box-sizing: border-box;
    font-family: "Poppins", -apple-system, BlinkMacSystemFont, sans-serif;
}
.pt-mv-wrap {
    max-width: 1080px;
    margin: 0 auto;
    width: 100%;
}
.pt-mv-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 28px 32px;
    border-radius: 20px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    box-shadow: 0 4px 20px rgba(15, 23, 42, 0.05);
    margin-bottom: 30px;
}
.pt-mv-hero h1 {
    margin: 0 0 6px;
    font-size: 28px;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.02em;
}
.pt-mv-hero p {
    margin: 0;
    font-size: 14px;
    color: #64748b;
}
.pt-mv-hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.pt-mv-btn-primary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 42px;
    padding: 0 20px;
    border-radius: 10px;
    border: none;
    background: linear-gradient(135deg, #012068, #1a3a8f);
    color: #ffffff !important;
    font-family: "Poppins", sans-serif;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none !important;
    box-shadow: 0 3px 10px rgba(1, 32, 104, 0.22);
    transition: filter 0.15s ease, transform 0.12s ease, box-shadow 0.15s ease;
}
.pt-mv-btn-primary:hover {
    filter: brightness(1.08);
    box-shadow: 0 5px 14px rgba(1, 32, 104, 0.3);
    transform: translateY(-1px);
    color: #ffffff !important;
}
.pt-mv-btn-ghost {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 42px;
    padding: 0 18px;
    border-radius: 12px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a !important;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}
.pt-mv-btn-ghost:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #0f172a !important;
}
.pt-mv-section {
    margin-bottom: 32px;
}
.pt-mv-section-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}
.pt-mv-section-head h2 {
    margin: 0;
    font-size: 17px;
    font-weight: 700;
    color: #0f172a;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.pt-mv-live-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #22c55e;
    box-shadow: 0 0 8px rgba(34, 197, 94, 0.7);
}
.pt-mv-creators-strip {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.pt-mv-creator-pill {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 8px 14px 8px 8px;
    border-radius: 9999px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    color: #0f172a !important;
    font-size: 13px;
    font-weight: 500;
    text-decoration: none !important;
    transition: border-color 0.15s ease, transform 0.12s ease;
}
.pt-mv-creator-pill:hover {
    border-color: #cbd5e1;
    transform: translateY(-1px);
}
.pt-mv-creator-pill img {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    object-fit: cover;
    background: #e2e8f0;
}
.pt-mv-creator-count {
    font-size: 11px;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 9999px;
    background: #eff6ff;
    color: #1d4ed8;
}
.pt-mv-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 16px;
}
.pt-mv-card {
    border-radius: 16px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    padding: 18px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}
.pt-mv-card:hover {
    transform: translateY(-2px);
    border-color: #cbd5e1;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.07);
}
.pt-mv-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.pt-mv-scene-badge {
    font-size: 11px;
    font-weight: 600;
    padding: 3px 10px;
    border-radius: 9999px;
    background: #f1f5f9;
    color: #334155;
}
.pt-mv-online-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    font-weight: 600;
    padding: 3px 10px;
    border-radius: 9999px;
    background: #dcfce7;
    color: #15803d;
}
.pt-mv-offline-badge {
    font-size: 11px;
    color: #94a3b8;
}
.pt-mv-card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: #0f172a;
}
.pt-mv-card-owner {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: #64748b;
}
.pt-mv-card-owner img {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    object-fit: cover;
}
.pt-mv-card-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: auto;
    padding-top: 6px;
}
.pt-mv-join-btn {
    flex: 1;
    height: 38px;
    border-radius: 10px;
    background: #0f172a;
    color: #ffffff !important;
    font-size: 13px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none !important;
    transition: background-color 0.15s ease;
}
.pt-mv-join-btn:hover {
    background: #1e293b;
}
.pt-mv-del-btn {
    height: 38px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1px solid #fecdd3;
    background: #fff1f2;
    color: #e11d48;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}
.pt-mv-empty {
    padding: 26px;
    border-radius: 16px;
    background: #ffffff;
    border: 1px dashed #cbd5e1;
    color: #64748b;
    font-size: 13px;
    text-align: center;
}
.pt-mv-search {
    height: 38px;
    padding: 0 14px;
    border-radius: 10px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-size: 13px;
    outline: none;
    width: 240px;
    max-width: 100%;
}
.pt-mv-search:focus {
    border-color: #012068;
    box-shadow: 0 0 0 3px rgba(1, 32, 104, 0.1);
}
/* Modal */
.pt-mv-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.pt-mv-modal-backdrop.is-open {
    display: flex;
}
.pt-mv-modal {
    width: 100%;
    max-width: 420px;
    border-radius: 20px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    padding: 24px;
    box-shadow: 0 24px 64px rgba(15, 23, 42, 0.25);
    color: #0f172a;
}
.pt-mv-modal h3 {
    margin: 0 0 6px;
    font-size: 19px;
    font-weight: 700;
    color: #0f172a;
}
.pt-mv-modal label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #334155;
    margin: 14px 0 6px;
}
.pt-mv-modal input,
.pt-mv-modal select {
    width: 100%;
    height: 42px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-size: 14px;
    box-sizing: border-box;
    outline: none;
}
.pt-mv-modal input:focus,
.pt-mv-modal select:focus {
    border-color: #012068;
    box-shadow: 0 0 0 3px rgba(1, 32, 104, 0.1);
}
.pt-mv-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;
}
@media (max-width: 900px) {
    .pt-mv-lobby {
        padding: 22px 16px 52px;
    }
    .pt-mv-hero {
        padding: 22px 24px;
    }
    .pt-mv-hero h1 {
        font-size: 24px;
    }
}
@media (max-width: 640px) {
    .pt-mv-lobby {
        padding: 16px 12px 44px;
    }
    .pt-mv-hero {
        padding: 18px 16px;
        border-radius: 16px;
        margin-bottom: 22px;
    }
    .pt-mv-hero h1 {
        font-size: 21px;
    }
    .pt-mv-hero-actions {
        width: 100%;
    }
    .pt-mv-hero-actions .pt-mv-btn-primary,
    .pt-mv-hero-actions .pt-mv-btn-ghost {
        flex: 1 1 100%;
        justify-content: center;
    }
    .pt-mv-section-head {
        align-items: stretch;
    }
    .pt-mv-search {
        width: 100%;
        font-size: 16px;
    }
    .pt-mv-grid {
        grid-template-columns: minmax(0, 1fr);
    }
    .pt-mv-modal-backdrop {
        padding: 12px;
        align-items: flex-end;
    }
    .pt-mv-modal {
        padding: 20px 16px;
        border-radius: 18px;
    }
    .pt-mv-modal input,
    .pt-mv-modal select {
        font-size: 16px;
    }
    .pt-mv-modal-footer {
        flex-wrap: wrap;
    }
    .pt-mv-modal-footer button {
        flex: 1 1 auto;
        justify-content: center;
    }
}
</style>

<div class="pt-mv-lobby">
    <div class="pt-mv-wrap">
        <!-- Hero -->
        <div class="pt-mv-hero">
            <div>
                <h1>Metaverse Spaces</h1>
                <p>Create your own 3D room, discover online spaces, and chat or talk with everyone.</p>
            </div>
            <div class="pt-mv-hero-actions">
                <button type="button" class="pt-mv-btn-primary" id="ptMvOpenCreateBtn">
                    <span>+ Create Room</span>
                </button>
                <a href="<?php echo esc_url( $default_3d ); ?>" class="pt-mv-btn-ghost">
                    <span>Enter Public 3D Lobby</span>
                </a>
            </div>
        </div>

        <!-- Online Rooms -->
        <div class="pt-mv-section">
            <div class="pt-mv-section-head">
                <h2><span class="pt-mv-live-dot"></span> Online Rooms</h2>
            </div>
            <div id="ptMvOnlineRoomsGrid" class="pt-mv-grid"></div>
        </div>

        <!-- Creators -->
        <div class="pt-mv-section">
            <div class="pt-mv-section-head">
                <h2>Room Creators</h2>
            </div>
            <div id="ptMvCreatorsStrip" class="pt-mv-creators-strip"></div>
        </div>

        <!-- All Rooms -->
        <div class="pt-mv-section">
            <div class="pt-mv-section-head">
                <h2>All Rooms</h2>
                <input type="search" id="ptMvRoomSearch" class="pt-mv-search" placeholder="Search room or creator...">
            </div>
            <div id="ptMvAllRoomsGrid" class="pt-mv-grid"></div>
        </div>
    </div>
</div>

<!-- Create Room Modal -->
<div class="pt-mv-modal-backdrop" id="ptMvCreateModal">
    <div class="pt-mv-modal">
        <div id="ptMvStepForm">
            <h3>Create Metaverse Room</h3>
            <p style="margin:0;font-size:13px;color:#64748b;">Name your 3D space and click Create Room.</p>
            <label for="ptMvNewRoomName">Room Name</label>
            <input type="text" id="ptMvNewRoomName" placeholder="e.g. My 3D Exhibition..." maxlength="60">
            <label for="ptMvNewRoomScene">Select 3D Space</label>
            <select id="ptMvNewRoomScene">
                <option value="Gallery">Gallery (Default)</option>
                <option value="SaiSei">SaiSei Space</option>
                <option value="CrystalRoom">Crystal Room</option>
                <option value="LotusRoom">Lotus Room</option>
                <option value="TouyouRoom">Touyou Room</option>
                <option value="OnmyojiRoom">Onmyoji Room</option>
            </select>
            <div id="ptMvCreateErr" style="margin-top:10px;font-size:12px;color:#ef4444;"></div>
            <div class="pt-mv-modal-footer">
                <button type="button" class="pt-mv-btn-ghost" id="ptMvCancelCreateBtn">Cancel</button>
                <button type="button" class="pt-mv-btn-primary" id="ptMvConfirmCreateBtn">Create Room</button>
            </div>
        </div>

        <div id="ptMvStepJoin" style="display:none;text-align:center;">
            <div style="font-size:36px;margin-bottom:8px;">✨</div>
            <h3>Room Created!</h3>
            <p id="ptMvCreatedSummary" style="font-size:13px;color:#64748b;margin:6px 0 18px;"></p>
            <div class="pt-mv-modal-footer" style="justify-content:center;">
                <button type="button" class="pt-mv-btn-ghost" id="ptMvCloseAfterCreateBtn">Close</button>
                <a href="#" id="ptMvJoinCreatedBtn" class="pt-mv-btn-primary">Join Room Now &rarr;</a>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var ajaxUrl    = <?php echo wp_json_encode( $ajax_url ); ?>;
    var currentUid = <?php echo (int) $current_uid; ?>;
    var isAdmin    = <?php echo $is_admin ? 'true' : 'false'; ?>;
    var roomsData  = <?php echo wp_json_encode( $initial_rooms ); ?> || [];

    var onlineGrid   = document.getElementById('ptMvOnlineRoomsGrid');
    var allGrid      = document.getElementById('ptMvAllRoomsGrid');
    var creatorsEl   = document.getElementById('ptMvCreatorsStrip');
    var searchInput  = document.getElementById('ptMvRoomSearch');

    var modal        = document.getElementById('ptMvCreateModal');
    var openBtn      = document.getElementById('ptMvOpenCreateBtn');
    var cancelBtn    = document.getElementById('ptMvCancelCreateBtn');
    var confirmBtn   = document.getElementById('ptMvConfirmCreateBtn');
    var nameInput    = document.getElementById('ptMvNewRoomName');
    var sceneSelect  = document.getElementById('ptMvNewRoomScene');
    var errEl        = document.getElementById('ptMvCreateErr');
    var stepForm     = document.getElementById('ptMvStepForm');
    var stepJoin     = document.getElementById('ptMvStepJoin');
    var summaryEl    = document.getElementById('ptMvCreatedSummary');
    var joinLinkEl   = document.getElementById('ptMvJoinCreatedBtn');
    var closeAfterEl = document.getElementById('ptMvCloseAfterCreateBtn');

    function esc(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function renderRoomCard(r) {
        var isOnline = (r.online_count || 0) > 0;
        var canDel   = isAdmin || (currentUid > 0 && Number(r.owner_id) === currentUid);
        var statusHtml = isOnline
            ? '<span class="pt-mv-online-badge"><span class="pt-mv-live-dot"></span> ' + r.online_count + ' online</span>'
            : '<span class="pt-mv-offline-badge">0 online</span>';
        var avatarHtml = r.owner_avatar
            ? '<img src="' + esc(r.owner_avatar) + '" alt="">'
            : '';

        return '<div class="pt-mv-card">' +
            '<div class="pt-mv-card-top">' +
                '<span class="pt-mv-scene-badge">' + esc(r.scene || 'Gallery') + '</span>' +
                statusHtml +
            '</div>' +
            '<h3 class="pt-mv-card-title">' + esc(r.name) + '</h3>' +
            '<div class="pt-mv-card-owner">' +
                avatarHtml +
                '<span>Created by <strong>' + esc(r.owner_name || 'Guest') + '</strong></span>' +
            '</div>' +
            '<div class="pt-mv-card-actions">' +
                '<a href="' + esc(r.join_url) + '" class="pt-mv-join-btn">Join Room</a>' +
                (canDel ? '<button type="button" class="pt-mv-del-btn" data-del-room="' + esc(r.room_id) + '">Delete</button>' : '') +
            '</div>' +
        '</div>';
    }

    function renderAll() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var onlineRooms = roomsData.filter(function (r) { return (r.online_count || 0) > 0; });
        var filtered    = roomsData.filter(function (r) {
            if (!q) return true;
            return (r.name || '').toLowerCase().indexOf(q) !== -1 || (r.owner_name || '').toLowerCase().indexOf(q) !== -1;
        });

        if (onlineGrid) {
            onlineGrid.innerHTML = onlineRooms.length
                ? onlineRooms.map(renderRoomCard).join('')
                : '<div class="pt-mv-empty" style="grid-column:1/-1;">No rooms are online right now. Create a room or join one below!</div>';
        }

        if (allGrid) {
            allGrid.innerHTML = filtered.length
                ? filtered.map(renderRoomCard).join('')
                : '<div class="pt-mv-empty" style="grid-column:1/-1;">No rooms created yet. Click <strong>+ Create Room</strong> to get started!</div>';
        }

        if (creatorsEl) {
            var byCreator = {};
            roomsData.forEach(function (r) {
                var key = (r.owner_id > 0 ? 'u_' + r.owner_id : 'g_' + (r.owner_name || 'Guest'));
                if (!byCreator[key]) {
                    byCreator[key] = {
                        name: r.owner_name || 'Guest',
                        avatar: r.owner_avatar || '',
                        count: 0,
                        joinUrl: r.join_url
                    };
                }
                byCreator[key].count++;
            });
            var creators = Object.values(byCreator);
            creatorsEl.innerHTML = creators.length
                ? creators.map(function (c) {
                    return '<a href="' + esc(c.joinUrl) + '" class="pt-mv-creator-pill">' +
                        (c.avatar ? '<img src="' + esc(c.avatar) + '" alt="">' : '') +
                        '<span>' + esc(c.name) + '</span>' +
                        '<span class="pt-mv-creator-count">' + c.count + ' room' + (c.count > 1 ? 's' : '') + '</span>' +
                    '</a>';
                }).join('')
                : '<div class="pt-mv-empty" style="width:100%;">No users have created a room yet.</div>';
        }
    }

    function refreshRooms() {
        var fd = new FormData();
        fd.append('action', 'pt_mv_list_rooms');
        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.success && res.data && Array.isArray(res.data.rooms)) {
                    roomsData = res.data.rooms;
                    renderAll();
                }
            })
            .catch(function () {});
    }

    function openCreateModal() {
        if (!modal) return;
        stepForm.style.display = 'block';
        stepJoin.style.display = 'none';
        errEl.textContent = '';
        nameInput.value = '';
        modal.classList.add('is-open');
        setTimeout(function () { nameInput.focus(); }, 60);
    }

    function closeCreateModal() {
        if (modal) modal.classList.remove('is-open');
    }

    if (openBtn) openBtn.addEventListener('click', openCreateModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeCreateModal);
    if (closeAfterEl) closeAfterEl.addEventListener('click', closeCreateModal);
    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeCreateModal();
        });
    }

    if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
            var roomName = nameInput.value.trim();
            if (!roomName) {
                errEl.textContent = 'Please enter a room name.';
                nameInput.focus();
                return;
            }
            confirmBtn.disabled = true;
            errEl.textContent = '';

            var fd = new FormData();
            fd.append('action', 'pt_mv_create_room');
            fd.append('name', roomName);
            fd.append('scene', sceneSelect.value);

            fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    confirmBtn.disabled = false;
                    if (res && res.success && res.data && res.data.room) {
                        if (Array.isArray(res.data.rooms)) {
                            roomsData = res.data.rooms;
                            renderAll();
                        }
                        summaryEl.textContent = 'Room "' + res.data.room.name + '" (' + res.data.room.scene + ') is ready.';
                        joinLinkEl.href = res.data.room.join_url;
                        stepForm.style.display = 'none';
                        stepJoin.style.display = 'block';
                    } else {
                        errEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Unable to create room.';
                    }
                })
                .catch(function () {
                    confirmBtn.disabled = false;
                    errEl.textContent = 'Connection error.';
                });
        });
    }

    document.addEventListener('click', function (e) {
        var delBtn = e.target.closest('[data-del-room]');
        if (!delBtn) return;
        var rid = delBtn.getAttribute('data-del-room');
        if (!rid) return;

        var fd = new FormData();
        fd.append('action', 'pt_mv_delete_room');
        fd.append('room_id', rid);
        fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.success && res.data && Array.isArray(res.data.rooms)) {
                    roomsData = res.data.rooms;
                    renderAll();
                }
            });
    });

    if (searchInput) searchInput.addEventListener('input', renderAll);

    renderAll();
    setInterval(refreshRooms, 5000);

    window.addEventListener('pt:google_login_success', function (e) {
        var d = (e && e.detail) || {};
        if (d.user_id) currentUid = Number(d.user_id);
        if (typeof d.is_admin === 'boolean') isAdmin = d.is_admin;
        refreshRooms();
    });
})();
</script>

<?php get_footer(); ?>
