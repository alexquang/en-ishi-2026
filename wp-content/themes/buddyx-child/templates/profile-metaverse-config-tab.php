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

$mv_nonce       = wp_create_nonce( 'pt_mv_config_nonce' );
$mv_ajax_url    = admin_url( 'admin-ajax.php' );
$mv_space_url   = add_query_arg( 'mv_user', $profile_user_id, home_url( '/playcanvas/' ) );
$mv_scenes      = array(
    'Gallery'     => 'Gallery (Default)',
    'SaiSei'      => 'SaiSei Space',
    'CrystalRoom' => 'Crystal Room',
    'LotusRoom'   => 'Lotus Room',
    'TouyouRoom'  => 'Touyou Room',
    'OnmyojiRoom' => 'Onmyoji Room',
);
$current_scene  = $mv_config['default_scene'] ?? 'Gallery';
$mv_items       = $mv_config['items'] ?? array();
?>

<div
    class="bn-card pt-mv-config-panel bg-white border border-slate-200/90 rounded-2xl shadow-sm mt-3 overflow-hidden"
    id="<?php echo esc_attr( $panel_id ); ?>"
    data-tab-panel="metaverse-config"
    data-wp-context='<?php echo esc_attr( wp_json_encode( array( 'tabSlug' => 'metaverse-config' ) ) ); ?>'
    data-wp-bind--hidden="!state.isActiveTab"
    <?php echo ( 'metaverse-config' === $active_tab ) ? '' : 'hidden'; ?>
>
    <div class="p-5 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h3 class="text-lg font-bold text-slate-900 m-0">Metaverse Config</h3>
                <p class="text-xs text-slate-500 mt-1 mb-0">
                    Upload your own images &amp; video clips to display inside your 3D Metaverse gallery.
                </p>
            </div>
            <a
                href="<?php echo esc_url( $mv_space_url ); ?>"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-white bg-slate-900 hover:bg-slate-800 transition no-underline"
            >
                <span>Open My Metaverse</span>
                <span aria-hidden="true">&#8599;</span>
            </a>
        </div>

        <!-- Default 3D World -->
        <div class="mt-5 flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[220px]">
                <label for="ptMvSceneSelect" class="block text-xs font-semibold text-slate-700 mb-1.5">
                    Default 3D Space
                </label>
                <select
                    id="ptMvSceneSelect"
                    class="w-full h-10 px-3 rounded-xl border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:border-indigo-500"
                >
                    <?php foreach ( $mv_scenes as $s_key => $s_label ) : ?>
                        <option value="<?php echo esc_attr( $s_key ); ?>" <?php selected( $current_scene, $s_key ); ?>>
                            <?php echo esc_html( $s_label ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button
                type="button"
                id="ptMvSaveSceneBtn"
                class="h-10 px-4 rounded-xl text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 transition border-0 cursor-pointer"
            >
                Save Space
            </button>
        </div>

        <!-- Upload Image / Video Clip Form -->
        <div class="mt-6 p-4 rounded-2xl bg-slate-50 border border-dashed border-slate-300">
            <div class="text-sm font-semibold text-slate-800 mb-3">
                Upload Image or Video Clip (Max 18 items)
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                <input
                    type="text"
                    id="ptMvUploadTitle"
                    placeholder="Title (optional)"
                    maxlength="80"
                    class="h-10 px-3 rounded-xl border border-slate-200 text-sm bg-white"
                >
                <input
                    type="url"
                    id="ptMvUploadClickUrl"
                    placeholder="Link URL when clicked (optional)"
                    class="h-10 px-3 rounded-xl border border-slate-200 text-sm bg-white"
                >
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <input
                    type="file"
                    id="ptMvUploadFile"
                    accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
                    class="text-xs text-slate-600"
                >
                <button
                    type="button"
                    id="ptMvUploadBtn"
                    class="h-9 px-4 rounded-xl text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 transition border-0 cursor-pointer"
                >
                    Upload to Metaverse
                </button>
                <span id="ptMvStatusText" class="text-xs text-slate-500"></span>
            </div>
        </div>

        <!-- Uploaded Media Grid -->
        <div class="mt-6">
            <div class="flex items-center justify-between mb-3">
                <h4 class="text-sm font-semibold text-slate-800 m-0">
                    Your Metaverse Media (<span id="ptMvItemCount"><?php echo count( $mv_items ); ?></span>/18)
                </h4>
            </div>
            <div id="ptMvMediaGrid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                <?php if ( empty( $mv_items ) ) : ?>
                    <div class="col-span-full text-xs text-slate-400 py-6 text-center bg-slate-50 rounded-xl">
                        No custom images or clips uploaded yet. Your Metaverse is currently showing the default demo gallery.
                    </div>
                <?php else : ?>
                    <?php foreach ( $mv_items as $item ) :
                        $is_vid = ( $item['type'] ?? 'image' ) === 'video';
                        ?>
                        <div class="pt-mv-item relative rounded-xl overflow-hidden border border-slate-200 bg-slate-900 group" data-item-id="<?php echo esc_attr( $item['id'] ); ?>">
                            <?php if ( $is_vid ) : ?>
                                <video src="<?php echo esc_url( $item['url'] ); ?>" muted loop playsinline autoplay class="w-full h-32 object-cover block"></video>
                                <span class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white">CLIP</span>
                            <?php else : ?>
                                <img src="<?php echo esc_url( $item['url'] ); ?>" alt="<?php echo esc_attr( $item['title'] ?? '' ); ?>" class="w-full h-32 object-cover block">
                                <span class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-600 text-white">IMG</span>
                            <?php endif; ?>
                            <button
                                type="button"
                                class="pt-mv-delete-btn absolute top-2 right-2 w-6 h-6 rounded-full bg-black/70 text-white text-xs border-0 cursor-pointer flex items-center justify-center hover:bg-rose-600"
                                data-item-id="<?php echo esc_attr( $item['id'] ); ?>"
                                title="Delete"
                            >&times;</button>
                            <div class="p-2 bg-white text-xs text-slate-800 font-medium truncate">
                                <?php echo esc_html( $item['title'] ?? 'Untitled' ); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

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
            gridEl.innerHTML = '<div class="col-span-full text-xs text-slate-400 py-6 text-center bg-slate-50 rounded-xl">No custom images or clips uploaded yet. Your Metaverse is currently showing the default demo gallery.</div>';
            return;
        }
        gridEl.innerHTML = items.map(function (item) {
            var isVid = item.type === 'video';
            var mediaHtml = isVid
                ? '<video src="' + esc(item.url) + '" muted loop playsinline autoplay class="w-full h-32 object-cover block"></video><span class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-600 text-white">CLIP</span>'
                : '<img src="' + esc(item.url) + '" alt="' + esc(item.title) + '" class="w-full h-32 object-cover block"><span class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-600 text-white">IMG</span>';
            return '<div class="pt-mv-item relative rounded-xl overflow-hidden border border-slate-200 bg-slate-900 group" data-item-id="' + esc(item.id) + '">' +
                mediaHtml +
                '<button type="button" class="pt-mv-delete-btn absolute top-2 right-2 w-6 h-6 rounded-full bg-black/70 text-white text-xs border-0 cursor-pointer flex items-center justify-center hover:bg-rose-600" data-item-id="' + esc(item.id) + '" title="Delete">&times;</button>' +
                '<div class="p-2 bg-white text-xs text-slate-800 font-medium truncate">' + esc(item.title || 'Untitled') + '</div>' +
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
