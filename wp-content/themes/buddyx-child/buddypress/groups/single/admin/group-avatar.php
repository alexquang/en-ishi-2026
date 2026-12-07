<?php
/**
 * BP Nouveau Group's avatar template (Child Theme Override with Polished Layout + AJAX Uploaded Photos History).
 */
defined('ABSPATH') || exit;

$current_group_id  = function_exists('bp_get_current_group_id') ? (int) bp_get_current_group_id() : 0;
$current_group_obj = ($current_group_id > 0 && function_exists('groups_get_group')) ? groups_get_group($current_group_id) : null;
$current_avatar    = ($current_group_id > 0 && function_exists('bp_core_fetch_avatar'))
	? (string) bp_core_fetch_avatar(['item_id' => $current_group_id, 'object' => 'group', 'type' => 'full', 'html' => false])
	: '';
?>

<?php if (bp_is_group_create()) : ?>

	<h3 class="bp-screen-title creation-step-name">
		<?php esc_html_e('Upload Group profile photo', 'buddypress'); ?>
	</h3>

<?php else : ?>

	<h2 class="bp-screen-title">
		<?php esc_html_e('Change Group profile photo', 'buddypress'); ?>
	</h2>

<?php endif; ?>

<?php if (!bp_is_group_create()) : ?>
	<?php if (!bp_get_group_has_avatar()) : ?>
		<p class="bp-help-text"><?php esc_html_e('Add an image to use as a profile photo for this group. The image will be shown on the main group page, and in search results.', 'buddypress'); ?></p>
	<?php else : ?>
		<p class="bp-help-text"><?php esc_html_e('Edit or update your avatar image for this group.', 'buddypress'); ?></p>
	<?php endif; ?>

	<?php if ($current_avatar !== '') : ?>
		<div class="pt-photo-current-bar">
			<div class="pt-photo-current-thumb">
				<img id="pt-photo-current-img" src="<?php echo esc_url($current_avatar); ?>" alt="<?php echo esc_attr($current_group_obj ? $current_group_obj->name : 'Group Photo'); ?>" />
			</div>
			<div class="pt-photo-current-info">
				<span class="pt-photo-current-label"><?php echo esc_html($current_group_obj ? $current_group_obj->name : __('Group Photo', 'buddyx-child')); ?></span>
				<span class="pt-photo-current-sub" id="pt-photo-current-sub">
					<?php echo bp_get_group_has_avatar() ? esc_html__('Current group profile photo', 'buddyx-child') : esc_html__('Using default group photo', 'buddyx-child'); ?>
				</span>
			</div>
		</div>
	<?php endif; ?>
<?php endif; ?>

<?php if ('upload-image' === bp_get_avatar_admin_step()) : ?>
	<?php if (bp_is_group_create()) : ?>
		<div class="left-menu">
			<?php bp_new_group_avatar(); ?>
		</div>
		<div class="main-column">
	<?php else : ?>
		<div class="pt-photo-upload-card">
	<?php endif; ?>

			<p class="bp-help-text"><?php esc_html_e('Upload an image to use as a profile photo for this group. The image will be shown on the main group page, and in search results.', 'buddypress'); ?></p>

			<p class="pt-photo-legacy-row">
				<label for="file" class="bp-screen-reader-text"><?php esc_html_e('Select an image', 'buddypress'); ?></label>
				<input type="file" name="file" id="file" accept="image/*" />
				<input type="submit" name="upload" id="upload" value="<?php esc_attr_e('Upload Image', 'buddypress'); ?>" />
				<input type="hidden" name="action" id="action" value="bp_avatar_upload" />
			</p>

	<?php if (bp_is_group_create()) : ?>
			<p class="bp-help-text"><?php esc_html_e('To skip the group profile photo upload process, hit the "Next Step" button.', 'buddypress'); ?></p>
		</div>
	<?php else : ?>
		<?php if (bp_get_group_has_avatar()) : ?>
			<p><?php esc_html_e("If you'd like to remove the existing group profile photo but not upload a new one, please use the delete group profile photo button.", 'buddypress'); ?></p>
			<?php
			bp_button([
				'id'         => 'delete_group_avatar',
				'component'  => 'groups',
				'wrapper_id' => 'delete-group-avatar-button',
				'link_class' => 'edit',
				'link_href'  => bp_get_group_avatar_delete_link(),
				'link_title' => __('Delete Group Profile Photo', 'buddypress'),
				'link_text'  => __('Delete Group Profile Photo', 'buddypress'),
			]);
			?>
		<?php endif; ?>

		<?php
		bp_avatar_get_templates();
		wp_nonce_field('bp_avatar_upload');
		?>
		</div>
	<?php endif; ?>

	<?php if (bp_is_group_create()) : ?>
		<?php bp_avatar_get_templates(); ?>
	<?php endif; ?>
<?php endif; ?>

<?php if ('crop-image' === bp_get_avatar_admin_step()) : ?>
	<h2><?php esc_html_e('Crop Group Profile Photo', 'buddypress'); ?></h2>

	<img src="<?php bp_avatar_to_crop(); ?>" id="avatar-to-crop" class="avatar" alt="<?php esc_attr_e('Profile photo to crop', 'buddypress'); ?>" />

	<div id="avatar-crop-pane">
		<img src="<?php bp_avatar_to_crop(); ?>" id="avatar-crop-preview" class="avatar" alt="<?php esc_attr_e('Profile photo preview', 'buddypress'); ?>" />
	</div>

	<input type="submit" name="avatar-crop-submit" id="avatar-crop-submit" value="<?php esc_attr_e('Crop Image', 'buddypress'); ?>" />
	<input type="hidden" name="image_src" id="image_src" value="<?php bp_avatar_to_crop_src(); ?>" />
	<input type="hidden" id="x" name="x" />
	<input type="hidden" id="y" name="y" />
	<input type="hidden" id="w" name="w" />
	<input type="hidden" id="h" name="h" />

	<?php
	if (!bp_is_group_create()) {
		wp_nonce_field('bp_avatar_cropstore');
	}
	?>
<?php endif; ?>

<?php
if (!bp_is_group_create() && $current_group_id > 0 && function_exists('pt_get_group_avatar_history')) :
	$group_id = $current_group_id;
	$history  = pt_get_group_avatar_history($group_id);
	$nonce    = wp_create_nonce('pt_group_avatar_history');
	$ajax_url = admin_url('admin-ajax.php');
?>
	<style>
		.pt-gah-wrap {
			margin-top: 6px;
			padding: 18px;
			border: 1px solid #e2e8f0;
			border-radius: 14px;
			background: #f8fafc;
		}
		.pt-gah-head {
			display: flex;
			align-items: center;
			justify-content: space-between;
			margin-bottom: 14px;
			padding-bottom: 10px;
			border-bottom: 1px solid #e2e8f0;
		}
		.pt-gah-head h3 {
			margin: 0;
			font-size: 15px;
			font-weight: 700;
			color: #0f172a;
		}
		.pt-gah-count {
			font-size: 12px;
			color: #64748b;
			font-weight: 600;
			background: #ffffff;
			border: 1px solid #e2e8f0;
			border-radius: 999px;
			padding: 2px 10px;
		}
		.pt-gah-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
			gap: 14px;
		}
		.pt-gah-card {
			background: #fff;
			border: 1px solid #e2e8f0;
			border-radius: 12px;
			overflow: hidden;
			display: flex;
			flex-direction: column;
			transition: border-color 0.15s ease, box-shadow 0.15s ease;
		}
		.pt-gah-card:hover {
			border-color: #94a3b8;
			box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
		}
		.pt-gah-thumb {
			width: 100%;
			aspect-ratio: 1 / 1;
			background: #e2e8f0;
			overflow: hidden;
		}
		.pt-gah-thumb img {
			width: 100%;
			height: 100%;
			object-fit: cover;
			display: block;
		}
		.pt-gah-meta {
			padding: 10px 12px;
			display: flex;
			flex-direction: column;
			gap: 8px;
		}
		.pt-gah-date {
			font-size: 12px;
			color: #64748b;
		}
		.pt-gah-actions {
			display: flex;
			align-items: center;
			gap: 8px;
		}
		.pt-gah-btn {
			flex: 1;
			padding: 6px 12px !important;
			font-size: 12.5px !important;
			font-weight: 600 !important;
			line-height: 1.3 !important;
			border-radius: 8px !important;
			border: 1px solid #cbd5e1 !important;
			background: #fff !important;
			color: #1e293b !important;
			cursor: pointer;
			white-space: nowrap !important;
			text-align: center;
			box-shadow: none !important;
		}
		.pt-gah-btn--use {
			background: #2563eb !important;
			border-color: #2563eb !important;
			color: #fff !important;
		}
		.pt-gah-btn--use:hover {
			background: #1d4ed8 !important;
			border-color: #1d4ed8 !important;
		}
		.pt-gah-btn--del {
			flex: 0 0 auto !important;
			color: #dc2626 !important;
			border-color: #fecaca !important;
			background: #fef2f2 !important;
		}
		.pt-gah-btn--del:hover {
			background: #fee2e2 !important;
			border-color: #fca5a5 !important;
		}
		.pt-gah-empty {
			grid-column: 1 / -1;
			font-size: 13px;
			color: #64748b;
			margin: 4px 0;
		}
	</style>

	<div class="pt-gah-wrap" id="pt-group-avatar-history" data-group-id="<?php echo esc_attr((string) $group_id); ?>">
		<div class="pt-gah-head">
			<h3><?php esc_html_e('Uploaded Group Photos', 'buddyx-child'); ?></h3>
			<span class="pt-gah-count" id="pt-gah-count"><?php echo esc_html(sprintf(_n('%d image', '%d images', count($history), 'buddyx-child'), count($history))); ?></span>
		</div>

		<div class="pt-gah-grid" id="pt-gah-grid">
			<?php if (empty($history)) : ?>
				<div class="pt-gah-empty" id="pt-gah-empty"><?php esc_html_e('No group photos saved yet. Newly uploaded photos will appear here.', 'buddyx-child'); ?></div>
			<?php else : ?>
				<?php foreach ($history as $item) :
					$hid   = (string) ($item['id'] ?? '');
					$hurl  = (string) ($item['url'] ?? '');
					$hdate = !empty($item['uploaded_at']) ? date_i18n('d/m/Y H:i', strtotime((string) $item['uploaded_at'])) : '';
				?>
					<div class="pt-gah-card" data-history-id="<?php echo esc_attr($hid); ?>">
						<div class="pt-gah-thumb">
							<img src="<?php echo esc_url($hurl); ?>" alt="<?php echo esc_attr((string) ($item['name'] ?? 'Group Photo')); ?>" loading="lazy" />
						</div>
						<div class="pt-gah-meta">
							<span class="pt-gah-date"><?php echo esc_html($hdate); ?></span>
							<div class="pt-gah-actions">
								<button type="button" class="pt-gah-btn pt-gah-btn--use" data-gah-use="<?php echo esc_attr($hid); ?>">
									<?php esc_html_e('Set as Photo', 'buddyx-child'); ?>
								</button>
								<button type="button" class="pt-gah-btn pt-gah-btn--del" data-gah-del="<?php echo esc_attr($hid); ?>" title="<?php esc_attr_e('Remove from list', 'buddyx-child'); ?>">
									<?php esc_html_e('Delete', 'buddyx-child'); ?>
								</button>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	</div>

	<script>
	(function ($) {
		var wrap = document.getElementById('pt-group-avatar-history');
		if (!wrap) return;
		var grid = document.getElementById('pt-gah-grid');
		var countEl = document.getElementById('pt-gah-count');
		var groupId = wrap.getAttribute('data-group-id');
		var ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
		var nonce = <?php echo wp_json_encode($nonce); ?>;
		var refreshTimer = null;

		function esc(s) {
			var d = document.createElement('div');
			d.textContent = s || '';
			return d.innerHTML;
		}

		function updateCurrentAvatarImages(url) {
			if (!url) return;
			var busted = url + (url.indexOf('?') === -1 ? '?' : '&') + 't=' + Date.now();
			var headerAvatar = document.querySelector('#item-header-avatar img.avatar');
			if (headerAvatar) {
				headerAvatar.src = busted;
			}
			var previewImg = document.getElementById('pt-photo-current-img');
			if (previewImg) {
				previewImg.src = busted;
			}
		}

		function updateCount() {
			if (!grid || !countEl) return;
			var n = grid.querySelectorAll('.pt-gah-card').length;
			countEl.textContent = n === 1 ? '1 image' : (n + ' images');
			var empty = document.getElementById('pt-gah-empty');
			if (n === 0 && !empty) {
				grid.innerHTML = '<div class="pt-gah-empty" id="pt-gah-empty">No group photos saved yet. Newly uploaded photos will appear here.</div>';
			}
		}

		function renderHistoryList(items) {
			if (!grid) return;
			if (!Array.isArray(items) || items.length === 0) {
				grid.innerHTML = '<div class="pt-gah-empty" id="pt-gah-empty">No group photos saved yet. Newly uploaded photos will appear here.</div>';
				updateCount();
				return;
			}

			var html = '';
			items.forEach(function (item) {
				if (!item || !item.id || !item.url) return;
				html +=
					'<div class="pt-gah-card" data-history-id="' + esc(item.id) + '">' +
						'<div class="pt-gah-thumb">' +
							'<img src="' + esc(item.url) + '" alt="' + esc(item.name || 'Group Photo') + '" loading="lazy" />' +
						'</div>' +
						'<div class="pt-gah-meta">' +
							'<span class="pt-gah-date">' + esc(item.date || '') + '</span>' +
							'<div class="pt-gah-actions">' +
								'<button type="button" class="pt-gah-btn pt-gah-btn--use" data-gah-use="' + esc(item.id) + '">Set as Photo</button>' +
								'<button type="button" class="pt-gah-btn pt-gah-btn--del" data-gah-del="' + esc(item.id) + '" title="Remove from list">Delete</button>' +
							'</div>' +
						'</div>' +
					'</div>';
			});
			grid.innerHTML = html;
			updateCount();
		}

		function refreshHistoryGrid() {
			if (!document.body.contains(wrap)) return;
			$.post(ajaxUrl, {
				action: 'pt_get_group_avatar_history',
				nonce: nonce,
				group_id: groupId
			}).done(function (res) {
				if (!res || !res.success || !res.data) return;
				if (Array.isArray(res.data.history)) {
					renderHistoryList(res.data.history);
				}
				if (res.data.current_url) {
					updateCurrentAvatarImages(res.data.current_url);
				}
			});
		}

		function scheduleHistoryRefresh() {
			clearTimeout(refreshTimer);
			refreshTimer = setTimeout(refreshHistoryGrid, 150);
		}

		function bindBpAvatarAttachment() {
			if (!window.bp || !bp.Avatar || !bp.Avatar.Attachment || bp.Avatar.Attachment.__ptHistoryBound === wrap) {
				return false;
			}
			bp.Avatar.Attachment.__ptHistoryBound = wrap;
			bp.Avatar.Attachment.on('change', function (model) {
				if (!model || !model.get) return;
				var act = model.get('action');
				if (act === 'uploaded') {
					scheduleHistoryRefresh();
					var subEl = document.getElementById('pt-photo-current-sub');
					if (subEl) subEl.textContent = 'Current group profile photo';
				} else if (act === 'deleted') {
					if (model.get('url')) {
						updateCurrentAvatarImages(model.get('url'));
					}
					var subDelEl = document.getElementById('pt-photo-current-sub');
					if (subDelEl) subDelEl.textContent = 'Using default group photo';
				}
			});
			return true;
		}

		if (!bindBpAvatarAttachment()) {
			var waitTicks = 0;
			var waitTimer = setInterval(function () {
				waitTicks++;
				if (bindBpAvatarAttachment() || waitTicks >= 30) {
					clearInterval(waitTimer);
				}
			}, 150);
		}

		// Backup listener in case bp_avatar_set completes via jQuery AJAX before/without Attachment hook
		if ($) {
			$(document).off('ajaxSuccess.ptGroupAvatarHistory').on('ajaxSuccess.ptGroupAvatarHistory', function (event, xhr, settings) {
				if (!document.body.contains(wrap)) {
					$(document).off('ajaxSuccess.ptGroupAvatarHistory');
					return;
				}
				var dataStr = '';
				if (settings && typeof settings.data === 'string') {
					dataStr = settings.data;
				} else if (settings && settings.url) {
					dataStr = String(settings.url);
				}
				if (dataStr.indexOf('bp_avatar_set') !== -1) {
					scheduleHistoryRefresh();
				}
			});
		}

		wrap.addEventListener('click', function (e) {
			var useBtn = e.target.closest('[data-gah-use]');
			if (useBtn) {
				var hid = useBtn.getAttribute('data-gah-use');
				var origText = useBtn.textContent;
				useBtn.disabled = true;
				useBtn.textContent = 'Applying...';

				$.post(ajaxUrl, {
					action: 'pt_set_group_avatar_from_history',
					nonce: nonce,
					group_id: groupId,
					history_id: hid
				}).done(function (res) {
					if (res && res.success && res.data && res.data.url) {
						updateCurrentAvatarImages(res.data.url);
						var subEl = document.getElementById('pt-photo-current-sub');
						if (subEl) subEl.textContent = 'Current group profile photo';
						if (window.bp && bp.Avatar && bp.Avatar.navItems && bp.Avatar.navItems.get('delete')) {
							bp.Avatar.navItems.get('delete').set({ hide: 0 });
						}
						useBtn.textContent = 'Applied!';
						setTimeout(function () { useBtn.textContent = origText; useBtn.disabled = false; }, 1200);
					} else {
						useBtn.textContent = origText;
						useBtn.disabled = false;
					}
				}).fail(function () {
					useBtn.textContent = origText;
					useBtn.disabled = false;
				});
				return;
			}

			var delBtn = e.target.closest('[data-gah-del]');
			if (delBtn) {
				var delId = delBtn.getAttribute('data-gah-del');
				delBtn.disabled = true;
				$.post(ajaxUrl, {
					action: 'pt_delete_group_avatar_history_item',
					nonce: nonce,
					group_id: groupId,
					history_id: delId
				}).done(function (res) {
					if (res && res.success) {
						var card = grid.querySelector('[data-history-id="' + delId + '"]');
						if (card) card.remove();
						updateCount();
					} else {
						delBtn.disabled = false;
					}
				}).fail(function () {
					delBtn.disabled = false;
				});
			}
		});
	})(jQuery);
	</script>
<?php endif; ?>
