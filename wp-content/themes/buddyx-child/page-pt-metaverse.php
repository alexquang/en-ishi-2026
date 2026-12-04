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
.pt-mv-lobby {
    min-height: calc(100vh - 80px);
    background: radial-gradient(circle at 20% 0%, #1e1b4b 0%, #09090b 55%);
    color: #f4f4f5;
    padding: 32px 20px 64px;
    font-family: -apple-system, BlinkMacSystemFont, "Inter", "Segoe UI", Roboto, sans-serif;
}
.pt-mv-wrap {
    max-width: 1180px;
    margin: 0 auto;
}
.pt-mv-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 28px 30px;
    border-radius: 24px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(18px);
    margin-bottom: 28px;
}
.pt-mv-hero h1 {
    margin: 0 0 6px;
    font-size: 28px;
    font-weight: 800;
    color: #ffffff;
    letter-spacing: -0.02em;
}
.pt-mv-hero p {
    margin: 0;
    font-size: 14px;
    color: #a1a1aa;
}
.pt-mv-hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.pt-mv-btn-primary {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 42px;
    padding: 0 20px;
    border-radius: 9999px;
    border: none;
    background: linear-gradient(135deg, #6366f1 0%, #ec4899 100%);
    color: #ffffff;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: transform 0.15s ease, opacity 0.15s ease;
}
.pt-mv-btn-primary:hover {
    transform: translateY(-1px);
    color: #ffffff;
}
.pt-mv-btn-ghost {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 42px;
    padding: 0 18px;
    border-radius: 9999px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.06);
    color: #f4f4f5;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}
.pt-mv-btn-ghost:hover {
    background: rgba(255, 255, 255, 0.12);
    color: #ffffff;
}
.pt-mv-section {
    margin-bottom: 32px;
}
.pt-mv-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}
.pt-mv-section-head h2 {
    margin: 0;
    font-size: 17px;
    font-weight: 700;
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.pt-mv-live-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #22c55e;
    box-shadow: 0 0 10px rgba(34, 197, 94, 0.8);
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
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    color: #f4f4f5;
    font-size: 13px;
    text-decoration: none;
}
.pt-mv-creator-pill:hover {
    background: rgba(255, 255, 255, 0.12);
    color: #ffffff;
}
.pt-mv-creator-pill img {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    object-fit: cover;
    background: #27272a;
}
.pt-mv-creator-count {
    font-size: 11px;
    padding: 2px 7px;
    border-radius: 9999px;
    background: rgba(99, 102, 241, 0.25);
    color: #c7d2fe;
}
.pt-mv-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 16px;
}
.pt-mv-card {
    border-radius: 18px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.1);
    padding: 18px;
    display: flex;
    flex-direction: column;
    gap: 12px;
    transition: transform 0.15s ease, border-color 0.15s ease;
}
.pt-mv-card:hover {
    transform: translateY(-2px);
    border-color: rgba(255, 255, 255, 0.24);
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
    padding: 3px 9px;
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.09);
    color: #e4e4e7;
}
.pt-mv-online-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    font-weight: 600;
    padding: 3px 9px;
    border-radius: 9999px;
    background: rgba(34, 197, 94, 0.16);
    color: #4ade80;
}
.pt-mv-offline-badge {
    font-size: 11px;
    color: #71717a;
}
.pt-mv-card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: #ffffff;
}
.pt-mv-card-owner {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: #a1a1aa;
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
    height: 36px;
    border-radius: 10px;
    background: #ffffff;
    color: #09090b;
    font-size: 13px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    transition: background-color 0.15s ease;
}
.pt-mv-join-btn:hover {
    background: #e4e4e7;
    color: #09090b;
}
.pt-mv-del-btn {
    height: 36px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1px solid rgba(244, 63, 94, 0.35);
    background: rgba(244, 63, 94, 0.12);
    color: #fda4af;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}
.pt-mv-empty {
    padding: 24px;
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px dashed rgba(255, 255, 255, 0.12);
    color: #71717a;
    font-size: 13px;
    text-align: center;
}
.pt-mv-search {
    height: 36px;
    padding: 0 14px;
    border-radius: 9999px;
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(255, 255, 255, 0.06);
    color: #ffffff;
    font-size: 13px;
    outline: none;
    width: 220px;
}
/* Modal */
.pt-mv-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    background: rgba(0, 0, 0, 0.7);
    backdrop-filter: blur(8px);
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
    border-radius: 22px;
    background: #141419;
    border: 1px solid rgba(255, 255, 255, 0.14);
    padding: 24px;
    box-shadow: 0 24px 64px rgba(0, 0, 0, 0.65);
}
.pt-mv-modal h3 {
    margin: 0 0 6px;
    font-size: 19px;
    font-weight: 700;
    color: #ffffff;
}
.pt-mv-modal label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #a1a1aa;
    margin: 14px 0 6px;
}
.pt-mv-modal input,
.pt-mv-modal select {
    width: 100%;
    height: 42px;
    padding: 0 14px;
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.06);
    color: #ffffff;
    font-size: 14px;
    box-sizing: border-box;
}
.pt-mv-modal select option {
    background: #141419;
    color: #ffffff;
}
.pt-mv-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;
}
</style>

<div class="pt-mv-lobby">
    <div class="pt-mv-wrap">
        <!-- Hero -->
        <div class="pt-mv-hero">
            <div>
                <h1>Metaverse Spaces</h1>
                <p>Tạo phòng 3D riêng, xem các phòng đang online và tham gia trò chuyện cùng mọi người.</p>
            </div>
            <div class="pt-mv-hero-actions">
                <button type="button" class="pt-mv-btn-primary" id="ptMvOpenCreateBtn">
                    <span>+ Tạo Room</span>
                </button>
                <a href="<?php echo esc_url( $default_3d ); ?>" class="pt-mv-btn-ghost">
                    <span>Vào sảnh 3D chung</span>
                </a>
            </div>
        </div>

        <!-- Online Rooms -->
        <div class="pt-mv-section">
            <div class="pt-mv-section-head">
                <h2><span class="pt-mv-live-dot"></span> Các Room đang Online</h2>
            </div>
            <div id="ptMvOnlineRoomsGrid" class="pt-mv-grid"></div>
        </div>

        <!-- Creators -->
        <div class="pt-mv-section">
            <div class="pt-mv-section-head">
                <h2>Danh sách User đã tạo Room</h2>
            </div>
            <div id="ptMvCreatorsStrip" class="pt-mv-creators-strip"></div>
        </div>

        <!-- All Rooms -->
        <div class="pt-mv-section">
            <div class="pt-mv-section-head">
                <h2>Tất cả Room</h2>
                <input type="search" id="ptMvRoomSearch" class="pt-mv-search" placeholder="Tìm tên room hoặc user...">
            </div>
            <div id="ptMvAllRoomsGrid" class="pt-mv-grid"></div>
        </div>
    </div>
</div>

<!-- Create Room Modal -->
<div class="pt-mv-modal-backdrop" id="ptMvCreateModal">
    <div class="pt-mv-modal">
        <div id="ptMvStepForm">
            <h3>Tạo Room Metaverse</h3>
            <p style="margin:0;font-size:13px;color:#a1a1aa;">Đặt tên cho không gian 3D của bạn rồi nhấn Tạo Room.</p>
            <label for="ptMvNewRoomName">Tên Room</label>
            <input type="text" id="ptMvNewRoomName" placeholder="Ví dụ: Phòng triển lãm của tôi..." maxlength="60">
            <label for="ptMvNewRoomScene">Chọn không gian 3D</label>
            <select id="ptMvNewRoomScene">
                <option value="Gallery">Gallery (Default)</option>
                <option value="SaiSei">SaiSei Space</option>
                <option value="CrystalRoom">Crystal Room</option>
                <option value="LotusRoom">Lotus Room</option>
                <option value="TouyouRoom">Touyou Room</option>
                <option value="OnmyojiRoom">Onmyoji Room</option>
            </select>
            <div id="ptMvCreateErr" style="margin-top:10px;font-size:12px;color:#fb7185;"></div>
            <div class="pt-mv-modal-footer">
                <button type="button" class="pt-mv-btn-ghost" id="ptMvCancelCreateBtn">Hủy</button>
                <button type="button" class="pt-mv-btn-primary" id="ptMvConfirmCreateBtn">Tạo Room</button>
            </div>
        </div>

        <div id="ptMvStepJoin" style="display:none;text-align:center;">
            <div style="font-size:36px;margin-bottom:8px;">✨</div>
            <h3>Đã tạo Room thành công!</h3>
            <p id="ptMvCreatedSummary" style="font-size:13px;color:#a1a1aa;margin:6px 0 18px;"></p>
            <div class="pt-mv-modal-footer" style="justify-content:center;">
                <button type="button" class="pt-mv-btn-ghost" id="ptMvCloseAfterCreateBtn">Đóng</button>
                <a href="#" id="ptMvJoinCreatedBtn" class="pt-mv-btn-primary">Join Room Ngay &rarr;</a>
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
                '<span>Tạo bởi <strong>' + esc(r.owner_name || 'Guest') + '</strong></span>' +
            '</div>' +
            '<div class="pt-mv-card-actions">' +
                '<a href="' + esc(r.join_url) + '" class="pt-mv-join-btn">Join Room</a>' +
                (canDel ? '<button type="button" class="pt-mv-del-btn" data-del-room="' + esc(r.room_id) + '">Xóa</button>' : '') +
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
                : '<div class="pt-mv-empty" style="grid-column:1/-1;">Hiện chưa có room nào đang online. Hãy tạo room hoặc Join một room bên dưới!</div>';
        }

        if (allGrid) {
            allGrid.innerHTML = filtered.length
                ? filtered.map(renderRoomCard).join('')
                : '<div class="pt-mv-empty" style="grid-column:1/-1;">Chưa có room nào được tạo. Nhấn <strong>+ Tạo Room</strong> để bắt đầu!</div>';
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
                        '<span class="pt-mv-creator-count">' + c.count + ' room</span>' +
                    '</a>';
                }).join('')
                : '<div class="pt-mv-empty" style="width:100%;">Chưa có user nào tạo room.</div>';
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
                errEl.textContent = 'Vui lòng nhập tên room.';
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
                        summaryEl.textContent = 'Room "' + res.data.room.name + '" (' + res.data.room.scene + ') đã sẵn sàng.';
                        joinLinkEl.href = res.data.room.join_url;
                        stepForm.style.display = 'none';
                        stepJoin.style.display = 'block';
                    } else {
                        errEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Không thể tạo room.';
                    }
                })
                .catch(function () {
                    confirmBtn.disabled = false;
                    errEl.textContent = 'Lỗi kết nối.';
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
})();
</script>

<?php get_footer(); ?>
