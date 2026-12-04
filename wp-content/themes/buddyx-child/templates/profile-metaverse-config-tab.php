<?php
/**
 * BuddyNext Profile - Metaverse Config Tab Template
 * File: wp-content/themes/buddyx-child/templates/profile-metaverse-config-tab.php
 *
 * @var string $panel_id
 * @var string $active_tab
 * @var int    $profile_user_id
 * @var array  $mv_config
 */

defined( 'ABSPATH' ) || exit;

$mv_nonce     = wp_create_nonce( 'pt_mv_config_nonce' );
$mv_ajax_url  = admin_url( 'admin-ajax.php' );
$mv_space_url = add_query_arg( 'mv_user', $profile_user_id, home_url( '/playcanvas/' ) );
$mv_scenes    = array(
    'Gallery'     => 'Gallery (Default)',
    'SaiSei'      => 'SaiSei Space',
    'CrystalRoom' => 'Crystal Room',
    'LotusRoom'   => 'Lotus Room',
    'TouyouRoom'  => 'Touyou Room',
    'OnmyojiRoom' => 'Onmyoji Room',
);
$current_scene       = $mv_config['default_scene'] ?? 'Gallery';
$mv_items            = $mv_config['items'] ?? array();
$has_paid_membership = isset( $has_paid_membership ) ? (bool) $has_paid_membership : true;
$pmpro_levels_url    = function_exists( 'pmpro_url' ) ? pmpro_url( 'levels' ) : home_url( '/membership-account/membership-levels/' );
?>

<style>
.pt-mv-config-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    margin-top: 12px;
    overflow: hidden;
    font-family: inherit;
}
.pt-mv-inner {
    padding: 24px 26px;
}
.pt-mv-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding-bottom: 18px;
    border-bottom: 1px solid #f1f5f9;
}
.pt-mv-title {
    margin: 0;
    font-size: 18px;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.3;
}
.pt-mv-subtitle {
    margin: 4px 0 0;
    font-size: 13px;
    color: #64748b;
}
.pt-mv-open-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 38px;
    padding: 0 16px;
    border-radius: 10px;
    background: #0f172a;
    color: #ffffff !important;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    transition: background-color 0.15s ease, transform 0.12s ease;
    white-space: nowrap;
}
.pt-mv-open-btn:hover {
    background: #1e293b;
    transform: translateY(-1px);
}
.pt-mv-section {
    margin-top: 20px;
}
.pt-mv-label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 6px;
}
.pt-mv-space-row {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 10px;
}
.pt-mv-space-field {
    flex: 1;
    min-width: 220px;
}
.pt-mv-select,
.pt-mv-input {
    width: 100%;
    height: 40px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #0f172a;
    font-size: 13px;
    box-sizing: border-box;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.pt-mv-select:focus,
.pt-mv-input:focus {
    border-color: #012068;
    box-shadow: 0 0 0 3px rgba(1, 32, 104, 0.1);
}
.pt-mv-btn-secondary {
    height: 40px;
    padding: 0 18px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #0f172a;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.15s ease;
}
.pt-mv-btn-secondary:hover {
    background: #f1f5f9;
}
.pt-mv-upload-box {
    margin-top: 22px;
    padding: 18px 20px;
    border-radius: 14px;
    background: #f8fafc;
    border: 1.5px dashed #cbd5e1;
}
.pt-mv-upload-heading {
    font-size: 14px;
    font-weight: 700;
    color: #0f172a;
    margin: 0 0 12px;
}
.pt-mv-upload-inputs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 12px;
}
.pt-mv-upload-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.pt-mv-file-label {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 220px;
    font-size: 12px;
    color: #475569;
}
.pt-mv-file-input {
    font-size: 12px;
    color: #475569;
    max-width: 100%;
}
.pt-mv-btn-primary {
    height: 38px;
    padding: 0 18px;
    border-radius: 10px;
    border: none;
    background: linear-gradient(135deg, #012068, #1a3a8f);
    color: #ffffff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 3px 10px rgba(1, 32, 104, 0.22);
    transition: filter 0.15s ease, opacity 0.15s ease;
}
.pt-mv-btn-primary:hover {
    filter: brightness(1.08);
}
@media (max-width: 640px) {
    .pt-mv-inner {
        padding: 18px 16px;
    }
    .pt-mv-upload-inputs {
        grid-template-columns: 1fr;
    }
}
.pt-mv-btn-primary:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}
.pt-mv-status {
    font-size: 12px;
    font-weight: 500;
    color: #475569;
    margin-top: 8px;
    min-height: 16px;
}
.pt-mv-media-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin: 24px 0 12px;
}
.pt-mv-media-head h4 {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    color: #0f172a;
}
.pt-mv-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
    gap: 12px;
}
.pt-mv-empty {
    grid-column: 1 / -1;
    padding: 28px 16px;
    text-align: center;
    font-size: 13px;
    color: #94a3b8;
    background: #f8fafc;
    border-radius: 12px;
    border: 1px solid #f1f5f9;
}
.pt-mv-item {
    position: relative;
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
    background: #0f172a;
    display: flex;
    flex-direction: column;
}
.pt-mv-item-media {
    width: 100%;
    height: 124px;
    object-fit: cover;
    display: block;
}
.pt-mv-badge {
    position: absolute;
    top: 8px;
    left: 8px;
    padding: 2px 7px;
    border-radius: 9999px;
    font-size: 10px;
    font-weight: 700;
    color: #ffffff;
    letter-spacing: 0.04em;
}
.pt-mv-badge.is-video {
    background: #e11d48;
}
.pt-mv-badge.is-image {
    background: #4f46e5;
}
.pt-mv-delete-btn {
    position: absolute;
    top: 8px;
    right: 8px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    border: none;
    background: rgba(15, 23, 42, 0.72);
    color: #ffffff;
    font-size: 14px;
    line-height: 1;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background-color 0.15s ease;
}
.pt-mv-delete-btn:hover {
    background: #ef4444;
}
.pt-mv-item-title {
    padding: 8px 10px;
    background: #ffffff;
    font-size: 12px;
    font-weight: 600;
    color: #1e293b;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
@media (max-width: 640px) {
    .pt-mv-inner {
        padding: 18px 16px;
    }
    .pt-mv-upload-inputs {
        grid-template-columns: 1fr;
    }
}
</style>

<div
    class="bn-card pt-mv-config-panel"
    id="<?php echo esc_attr( $panel_id ); ?>"
    data-tab-panel="metaverse-config"
    data-wp-context='<?php echo esc_attr( wp_json_encode( array( 'tabSlug' => 'metaverse-config' ) ) ); ?>'
    data-wp-bind--hidden="!state.isActiveTab"
    <?php echo ( 'metaverse-config' === $active_tab ) ? '' : 'hidden'; ?>
>
    <div class="pt-mv-inner">
        <?php if ( ! $has_paid_membership ) : ?>
            <div style="text-align:center;padding:36px 20px;">
                <div style="width:56px;height:56px;margin:0 auto 14px;border-radius:50%;background:#fef2f2;color:#ef4444;display:flex;align-items:center;justify-content:center;font-size:24px;">&#128274;</div>
                <h3 class="pt-mv-title" style="margin-bottom:8px;">Upgrade Required</h3>
                <p class="pt-mv-subtitle" style="max-width:440px;margin:0 auto 20px;">
                    You need to upgrade your account to use this feature.
                </p>
                <a href="<?php echo esc_url( $pmpro_levels_url ); ?>" class="pt-mv-btn-primary" style="display:inline-flex;align-items:center;text-decoration:none;padding:0 22px;">
                    Upgrade Membership
                </a>
            </div>
        <?php else : ?>
        <div class="pt-mv-header">
            <div>
                <h3 class="pt-mv-title">Metaverse Config</h3>
                <p class="pt-mv-subtitle">Upload your own images &amp; video clips to display inside your 3D Metaverse gallery.</p>
            </div>
            <a href="<?php echo esc_url( $mv_space_url ); ?>" target="_blank" rel="noopener" class="pt-mv-open-btn">
                <span>Open My Metaverse</span>
                <span aria-hidden="true">&#8599;</span>
            </a>
        </div>

        <div class="pt-mv-section">
            <label for="ptMvSceneSelect" class="pt-mv-label">Default 3D Space</label>
            <div class="pt-mv-space-row">
                <div class="pt-mv-space-field">
                    <select id="ptMvSceneSelect" class="pt-mv-select">
                        <?php foreach ( $mv_scenes as $s_key => $s_label ) : ?>
                            <option value="<?php echo esc_attr( $s_key ); ?>" <?php selected( $current_scene, $s_key ); ?>>
                                <?php echo esc_html( $s_label ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="button" id="ptMvSaveSceneBtn" class="pt-mv-btn-secondary">Save Space</button>
            </div>
        </div>

        <div class="pt-mv-upload-box">
            <div class="pt-mv-upload-heading">Upload Image or Video Clip (Max 18 items)</div>
            <div class="pt-mv-upload-inputs">
                <input type="text" id="ptMvUploadTitle" placeholder="Title (optional)" maxlength="80" class="pt-mv-input">
                <input type="url" id="ptMvUploadClickUrl" placeholder="Link URL when clicked (optional)" class="pt-mv-input">
            </div>
            <div class="pt-mv-upload-bar">
                <div class="pt-mv-file-label">
                    <input
                        type="file"
                        id="ptMvUploadFile"
                        accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
                        class="pt-mv-file-input"
                    >
                </div>
                <button type="button" id="ptMvUploadBtn" class="pt-mv-btn-primary">Upload to Metaverse</button>
            </div>
            <div id="ptMvStatusText" class="pt-mv-status"></div>
        </div>

        <div class="pt-mv-media-head">
            <h4>Your Metaverse Media (<span id="ptMvItemCount"><?php echo count( $mv_items ); ?></span>/18)</h4>
        </div>

        <div id="ptMvMediaGrid" class="pt-mv-grid">
            <?php if ( empty( $mv_items ) ) : ?>
                <div class="pt-mv-empty">
                    No custom images or clips uploaded yet. Your Metaverse is currently showing the default demo gallery.
                </div>
            <?php else : ?>
                <?php foreach ( $mv_items as $item ) :
                    $is_vid = ( $item['type'] ?? 'image' ) === 'video';
                    ?>
                    <div class="pt-mv-item" data-item-id="<?php echo esc_attr( $item['id'] ); ?>">
                        <?php if ( $is_vid ) : ?>
                            <video src="<?php echo esc_url( $item['url'] ); ?>" muted loop playsinline autoplay class="pt-mv-item-media"></video>
                            <span class="pt-mv-badge is-video">CLIP</span>
                        <?php else : ?>
                            <img src="<?php echo esc_url( $item['url'] ); ?>" alt="<?php echo esc_attr( $item['title'] ?? '' ); ?>" class="pt-mv-item-media">
                            <span class="pt-mv-badge is-image">IMG</span>
                        <?php endif; ?>
                        <button type="button" class="pt-mv-delete-btn" data-item-id="<?php echo esc_attr( $item['id'] ); ?>" title="Delete">&times;</button>
                        <div class="pt-mv-item-title"><?php echo esc_html( $item['title'] ?? 'Untitled' ); ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ( ! $has_paid_membership ) : ?>
<div id="ptMvFreeDialog" style="position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,0.58);backdrop-filter:blur(4px);display:none;align-items:center;justify-content:center;padding:20px;">
    <div style="width:100%;max-width:400px;background:#ffffff;border-radius:18px;padding:26px 24px;box-shadow:0 20px 50px rgba(15,23,42,0.28);text-align:center;position:relative;">
        <button type="button" id="ptMvFreeDialogClose" aria-label="Close" style="position:absolute;top:14px;right:14px;width:28px;height:28px;border-radius:50%;border:none;background:#f1f5f9;color:#475569;font-size:16px;cursor:pointer;">&times;</button>
        <div style="width:48px;height:48px;margin:0 auto 12px;border-radius:50%;background:#fef2f2;color:#ef4444;display:flex;align-items:center;justify-content:center;font-size:20px;">&#128274;</div>
        <h3 style="margin:0 0 8px;font-size:18px;font-weight:700;color:#0f172a;">Upgrade Required</h3>
        <p style="margin:0 0 20px;font-size:14px;color:#475569;line-height:1.5;">
            You need to upgrade your account to use this feature.
        </p>
        <div style="display:flex;justify-content:center;gap:10px;">
            <button type="button" id="ptMvFreeDialogOk" class="pt-mv-btn-secondary">Close</button>
            <a href="<?php echo esc_url( $pmpro_levels_url ); ?>" class="pt-mv-btn-primary" style="display:inline-flex;align-items:center;text-decoration:none;padding:0 18px;">Upgrade Plan</a>
        </div>
    </div>
</div>
<script>
(function () {
    var dialog = document.getElementById('ptMvFreeDialog');
    var closeBtn = document.getElementById('ptMvFreeDialogClose');
    var okBtn = document.getElementById('ptMvFreeDialogOk');

    function showFreeDialog() {
        if (dialog) dialog.style.display = 'flex';
    }
    function hideFreeDialog() {
        if (dialog) dialog.style.display = 'none';
    }

    if (closeBtn) closeBtn.addEventListener('click', hideFreeDialog);
    if (okBtn) okBtn.addEventListener('click', hideFreeDialog);
    if (dialog) {
        dialog.addEventListener('click', function (e) {
            if (e.target === dialog) hideFreeDialog();
        });
    }

    document.addEventListener('click', function (e) {
        var tabBtn = e.target.closest('[data-tab="metaverse-config"], [id*="metaverse-config"], a[href*="metaverse-config"], button[data-wp-context*="metaverse-config"]');
        if (tabBtn) {
            showFreeDialog();
        }
    }, true);

    <?php if ( 'metaverse-config' === $active_tab ) : ?>
    showFreeDialog();
    <?php endif; ?>
})();
</script>
<?php endif; ?>

<script>
(function () {
    var ajaxUrl = <?php echo wp_json_encode( $mv_ajax_url ); ?>;
    var nonce   = <?php echo wp_json_encode( $mv_nonce ); ?>;

    var sceneSelect = document.getElementById('ptMvSceneSelect');
    var saveBtn     = document.getElementById('ptMvSaveSceneBtn');
    var fileInput   = document.getElementById('ptMvUploadFile');
    var titleInput  = document.getElementById('ptMvUploadTitle');
    var urlInput    = document.getElementById('ptMvUploadClickUrl');
    var uploadBtn   = document.getElementById('ptMvUploadBtn');
    var statusEl    = document.getElementById('ptMvStatusText');
    var gridEl      = document.getElementById('ptMvMediaGrid');
    var countEl     = document.getElementById('ptMvItemCount');

    function esc(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function renderItems(items) {
        if (!gridEl) return;
        if (countEl) countEl.textContent = String(items.length);
        if (!items.length) {
            gridEl.innerHTML = '<div class="pt-mv-empty">No custom images or clips uploaded yet. Your Metaverse is currently showing the default demo gallery.</div>';
            return;
        }
        gridEl.innerHTML = items.map(function (item) {
            var isVid = item.type === 'video';
            var mediaHtml = isVid
                ? '<video src="' + esc(item.url) + '" muted loop playsinline autoplay class="pt-mv-item-media"></video><span class="pt-mv-badge is-video">CLIP</span>'
                : '<img src="' + esc(item.url) + '" alt="' + esc(item.title) + '" class="pt-mv-item-media"><span class="pt-mv-badge is-image">IMG</span>';
            return '<div class="pt-mv-item" data-item-id="' + esc(item.id) + '">' +
                mediaHtml +
                '<button type="button" class="pt-mv-delete-btn" data-item-id="' + esc(item.id) + '" title="Delete">&times;</button>' +
                '<div class="pt-mv-item-title">' + esc(item.title || 'Untitled') + '</div>' +
            '</div>';
        }).join('');
    }

    if (saveBtn && sceneSelect) {
        saveBtn.addEventListener('click', function () {
            if (statusEl) statusEl.textContent = 'Saving...';
            var fd = new FormData();
            fd.append('action', 'pt_mv_save_config');
            fd.append('nonce', nonce);
            fd.append('default_scene', sceneSelect.value);
            fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (statusEl) statusEl.textContent = (res && res.success) ? 'Space saved!' : 'Failed to save.';
                })
                .catch(function () {
                    if (statusEl) statusEl.textContent = 'Error saving.';
                });
        });
    }

    if (uploadBtn && fileInput) {
        uploadBtn.addEventListener('click', function () {
            var file = fileInput.files && fileInput.files[0];
            if (!file) {
                if (statusEl) statusEl.textContent = 'Please select an image or video clip first.';
                return;
            }
            uploadBtn.disabled = true;
            if (statusEl) statusEl.textContent = 'Uploading...';

            var fd = new FormData();
            fd.append('action', 'pt_mv_upload_media');
            fd.append('nonce', nonce);
            fd.append('file', file);
            fd.append('title', titleInput ? titleInput.value : '');
            fd.append('click_url', urlInput ? urlInput.value : '');

            fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    uploadBtn.disabled = false;
                    if (res && res.success && res.data && res.data.config) {
                        renderItems(res.data.config.items || []);
                        fileInput.value = '';
                        if (titleInput) titleInput.value = '';
                        if (urlInput) urlInput.value = '';
                        if (statusEl) statusEl.textContent = 'Uploaded!';
                    } else {
                        if (statusEl) statusEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Upload failed.';
                    }
                })
                .catch(function () {
                    uploadBtn.disabled = false;
                    if (statusEl) statusEl.textContent = 'Upload error.';
                });
        });
    }

    if (gridEl) {
        gridEl.addEventListener('click', function (e) {
            var delBtn = e.target.closest('.pt-mv-delete-btn');
            if (!delBtn) return;
            var itemId = delBtn.getAttribute('data-item-id');
            if (!itemId) return;

            var fd = new FormData();
            fd.append('action', 'pt_mv_delete_media');
            fd.append('nonce', nonce);
            fd.append('item_id', itemId);

            fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res && res.success && res.data && res.data.config) {
                        renderItems(res.data.config.items || []);
                    }
                });
        });
    }
})();
</script>
