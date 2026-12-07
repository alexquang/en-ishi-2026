<?php
/**
 * BP Nouveau Group's cover image template (Child Theme Override with Polished Layout + AJAX Uploaded Cover History).
 */
defined('ABSPATH') || exit;

$current_group_id  = function_exists('bp_get_current_group_id') ? (int) bp_get_current_group_id() : 0;
$current_group_obj = ($current_group_id > 0 && function_exists('groups_get_group')) ? groups_get_group($current_group_id) : null;
$current_cover_url = ($current_group_id > 0 && function_exists('bp_get_group_cover_url')) ? (string) bp_get_group_cover_url($current_group_id) : '';
?>

<?php if (bp_is_group_create()) : ?>

	<h3 class="bp-screen-title creation-step-name">
		<?php esc_html_e('Upload Cover Image', 'buddypress'); ?>
	</h3>

	<div id="header-cover-image"></div>

<?php else : ?>

	<h2 class="bp-screen-title">
		<?php esc_html_e('Change Cover Image', 'buddypress'); ?>
	</h2>

<?php endif; ?>

<p class="bp-help-text"><?php esc_html_e('The Cover Image will be used to customize the header of your group.', 'buddypress'); ?></p>

<?php if (!bp_is_group_create()) : ?>
	<div class="pt-cover-current-bar">
		<div class="pt-cover-current-thumb">
			<img
				id="pt-cover-current-img"
				src="<?php echo esc_url($current_cover_url); ?>"
				alt="<?php echo esc_attr($current_group_obj ? $current_group_obj->name : 'Cover Image'); ?>"
				<?php echo $current_cover_url === '' ? 'style="display:none;"' : ''; ?>
			/>
			<span
				id="pt-cover-current-placeholder"
				class="pt-cover-current-placeholder"
				<?php echo $current_cover_url !== '' ? 'style="display:none;"' : ''; ?>
			>
				<?php esc_html_e('No Cover', 'buddyx-child'); ?>
			</span>
		</div>
		<div class="pt-cover-current-info">
			<span class="pt-cover-current-label"><?php echo esc_html($current_group_obj ? $current_group_obj->name : __('Group Cover Image', 'buddyx-child')); ?></span>
			<span class="pt-cover-current-sub" id="pt-cover-current-sub">
				<?php echo $current_cover_url !== '' ? esc_html__('Current group cover image', 'buddyx-child') : esc_html__('No cover image set yet', 'buddyx-child'); ?>
			</span>
		</div>
	</div>

	<div class="pt-cover-upload-card">
		<?php bp_attachments_get_template_part('cover-images/index'); ?>
	</div>
<?php else : ?>
	<?php bp_attachments_get_template_part('cover-images/index'); ?>
<?php endif; ?>

<?php
if (!bp_is_group_create() && $current_group_id > 0 && function_exists('pt_get_group_cover_history')) :
	$group_id = $current_group_id;
	$history  = pt_get_group_cover_history($group_id);
	$nonce    = wp_create_nonce('pt_group_cover_history');
	$ajax_url = admin_url('admin-ajax.php');
?>
	<style>
		.pt-gch-wrap {
			margin-top: 6px;
			padding: 18px;
			border: 1px solid #e2e8f0;
			border-radius: 14px;
			background: #f8fafc;
		}
		.pt-gch-head {
			display: flex;
			align-items: center;
			justify-content: space-between;
			margin-bottom: 14px;
			padding-bottom: 10px;
			border-bottom: 1px solid #e2e8f0;
		}
		.pt-gch-head h3 {
			margin: 0;
			font-size: 15px;
			font-weight: 700;
			color: #0f172a;
		}
		.pt-gch-count {
			font-size: 12px;
			color: #64748b;
			font-weight: 600;
			background: #ffffff;
			border: 1px solid #e2e8f0;
			border-radius: 999px;
			padding: 2px 10px;
		}
		.pt-gch-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
			gap: 14px;
		}
		.pt-gch-card {
			background: #fff;
			border: 1px solid #e2e8f0;
			border-radius: 12px;
			overflow: hidden;
			display: flex;
			flex-direction: column;
			transition: border-color 0.15s ease, box-shadow 0.15s ease;
		}
		.pt-gch-card:hover {
			border-color: #94a3b8;
			box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
		}
		.pt-gch-thumb {
			width: 100%;
			aspect-ratio: 16 / 6;
			background: #e2e8f0;
			overflow: hidden;
		}
		.pt-gch-thumb img {
			width: 100%;
			height: 100%;
			object-fit: cover;
			display: block;
		}
		.pt-gch-meta {
			padding: 10px 12px;
			display: flex;
			flex-direction: column;
			gap: 8px;
		}
		.pt-gch-date {
			font-size: 12px;
			color: #64748b;
		}
		.pt-gch-actions {
			display: flex;
			align-items: center;
			gap: 8px;
		}
		.pt-gch-btn {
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
		.pt-gch-btn--use {
			background: #2563eb !important;
			border-color: #2563eb !important;
			color: #fff !important;
		}
		.pt-gch-btn--use:hover {
			background: #1d4ed8 !important;
			border-color: #1d4ed8 !important;
		}
		.pt-gch-btn--del {
			flex: 0 0 auto !important;
			color: #dc2626 !important;
			border-color: #fecaca !important;
			background: #fef2f2 !important;
		}
		.pt-gch-btn--del:hover {
			background: #fee2e2 !important;
			border-color: #fca5a5 !important;
		}
		.pt-gch-empty {
			grid-column: 1 / -1;
			font-size: 13px;
			color: #64748b;
			margin: 4px 0;
		}
	</style>

	<div class="pt-gch-wrap" id="pt-group-cover-history" data-group-id="<?php echo esc_attr((string) $group_id); ?>">
		<div class="pt-gch-head">
			<h3><?php esc_html_e('Uploaded Cover Images', 'buddyx-child'); ?></h3>
			<span class="pt-gch-count" id="pt-gch-count"><?php echo esc_html(sprintf(_n('%d image', '%d images', count($history), 'buddyx-child'), count($history))); ?></span>
		</div>

		<div class="pt-gch-grid" id="pt-gch-grid">
			<?php if (empty($history)) : ?>
				<div class="pt-gch-empty" id="pt-gch-empty"><?php esc_html_e('No cover images saved yet. Newly uploaded images will appear here.', 'buddyx-child'); ?></div>
			<?php else : ?>
				<?php foreach ($history as $item) :
					$hid   = (string) ($item['id'] ?? '');
					$hurl  = (string) ($item['url'] ?? '');
					$hdate = !empty($item['uploaded_at']) ? date_i18n('d/m/Y H:i', strtotime((string) $item['uploaded_at'])) : '';
				?>
					<div class="pt-gch-card" data-history-id="<?php echo esc_attr($hid); ?>">
						<div class="pt-gch-thumb">
							<img src="<?php echo esc_url($hurl); ?>" alt="<?php echo esc_attr((string) ($item['name'] ?? 'Cover Image')); ?>" loading="lazy" />
						</div>
						<div class="pt-gch-meta">
							<span class="pt-gch-date"><?php echo esc_html($hdate); ?></span>
							<div class="pt-gch-actions">
								<button type="button" class="pt-gch-btn pt-gch-btn--use" data-gch-use="<?php echo esc_attr($hid); ?>">
									<?php esc_html_e('Set as Cover', 'buddyx-child'); ?>
								</button>
								<button type="button" class="pt-gch-btn pt-gch-btn--del" data-gch-del="<?php echo esc_attr($hid); ?>" title="<?php esc_attr_e('Remove from list', 'buddyx-child'); ?>">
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
		var wrap = document.getElementById('pt-group-cover-history');
		if (!wrap) return;
		var grid = document.getElementById('pt-gch-grid');
		var countEl = document.getElementById('pt-gch-count');
		var groupId = wrap.getAttribute('data-group-id');
		var ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
		var nonce = <?php echo wp_json_encode($nonce); ?>;
		var refreshTimer = null;

		function esc(s) {
			var d = document.createElement('div');
			d.textContent = s || '';
			return d.innerHTML;
		}

		function updateCurrentCoverImages(url) {
			var previewImg = document.getElementById('pt-cover-current-img');
			var placeholder = document.getElementById('pt-cover-current-placeholder');
			var subEl = document.getElementById('pt-cover-current-sub');
			var headerCover = document.getElementById('header-cover-image');

			if (url) {
				var busted = url + (url.indexOf('?') === -1 ? '?' : '&') + 't=' + Date.now();
				if (headerCover) {
					headerCover.style.backgroundImage = 'url(' + busted + ')';
				}
				if (previewImg) {
					previewImg.src = busted;
					previewImg.style.display = '';
				}
				if (placeholder) {
					placeholder.style.display = 'none';
				}
				if (subEl) {
					subEl.textContent = 'Current group cover image';
				}
			} else {
				if (headerCover) {
					headerCover.style.backgroundImage = 'none';
				}
				if (previewImg) {
					previewImg.removeAttribute('src');
					previewImg.style.display = 'none';
				}
				if (placeholder) {
					placeholder.style.display = '';
				}
				if (subEl) {
					subEl.textContent = 'No cover image set yet';
				}
			}
		}

		function updateCount() {
			if (!grid || !countEl) return;
			var n = grid.querySelectorAll('.pt-gch-card').length;
			countEl.textContent = n === 1 ? '1 image' : (n + ' images');
			var empty = document.getElementById('pt-gch-empty');
			if (n === 0 && !empty) {
				grid.innerHTML = '<div class="pt-gch-empty" id="pt-gch-empty">No cover images saved yet. Newly uploaded images will appear here.</div>';
			}
		}

		function renderHistoryList(items) {
			if (!grid) return;
			if (!Array.isArray(items) || items.length === 0) {
				grid.innerHTML = '<div class="pt-gch-empty" id="pt-gch-empty">No cover images saved yet. Newly uploaded images will appear here.</div>';
				updateCount();
				return;
			}

			var html = '';
			items.forEach(function (item) {
				if (!item || !item.id || !item.url) return;
				html +=
					'<div class="pt-gch-card" data-history-id="' + esc(item.id) + '">' +
						'<div class="pt-gch-thumb">' +
							'<img src="' + esc(item.url) + '" alt="' + esc(item.name || 'Cover Image') + '" loading="lazy" />' +
						'</div>' +
						'<div class="pt-gch-meta">' +
							'<span class="pt-gch-date">' + esc(item.date || '') + '</span>' +
							'<div class="pt-gch-actions">' +
								'<button type="button" class="pt-gch-btn pt-gch-btn--use" data-gch-use="' + esc(item.id) + '">Set as Cover</button>' +
								'<button type="button" class="pt-gch-btn pt-gch-btn--del" data-gch-del="' + esc(item.id) + '" title="Remove from list">Delete</button>' +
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
				action: 'pt_get_group_cover_history',
				nonce: nonce,
				group_id: groupId
			}).done(function (res) {
				if (!res || !res.success || !res.data) return;
				if (Array.isArray(res.data.history)) {
					renderHistoryList(res.data.history);
				}
				updateCurrentCoverImages(res.data.current_url || '');
			});
		}

		function scheduleHistoryRefresh() {
			clearTimeout(refreshTimer);
			refreshTimer = setTimeout(refreshHistoryGrid, 150);
		}

		function bindBpCoverAttachment() {
			if (!window.bp || !bp.CoverImage || !bp.CoverImage.Attachment || bp.CoverImage.Attachment.__ptHistoryBound === wrap) {
				return false;
			}
			bp.CoverImage.Attachment.__ptHistoryBound = wrap;
			bp.CoverImage.Attachment.on('change', function (model) {
				if (!model || !model.get) return;
				var act = model.get('action');
				if (act === 'uploaded') {
					if (model.get('url')) {
						updateCurrentCoverImages(model.get('url'));
					}
					scheduleHistoryRefresh();
				} else if (act === 'deleted') {
					updateCurrentCoverImages(model.get('url') || '');
				}
			});
			return true;
		}

		if (!bindBpCoverAttachment()) {
			var waitTicks = 0;
			var waitTimer = setInterval(function () {
				waitTicks++;
				if (bindBpCoverAttachment() || waitTicks >= 30) {
					clearInterval(waitTimer);
				}
			}, 150);
		}

		if ($) {
			$(document).off('ajaxSuccess.ptGroupCoverHistory').on('ajaxSuccess.ptGroupCoverHistory', function (event, xhr, settings) {
				if (!document.body.contains(wrap)) {
					$(document).off('ajaxSuccess.ptGroupCoverHistory');
					return;
				}
				var dataStr = '';
				if (settings && typeof settings.data === 'string') {
					dataStr = settings.data;
				} else if (settings && settings.url) {
					dataStr = String(settings.url);
				}
				if (dataStr.indexOf('bp_cover_image_upload') !== -1) {
					scheduleHistoryRefresh();
				}
			});
		}

		wrap.addEventListener('click', function (e) {
			var useBtn = e.target.closest('[data-gch-use]');
			if (useBtn) {
				var hid = useBtn.getAttribute('data-gch-use');
				var origText = useBtn.textContent;
				useBtn.disabled = true;
				useBtn.textContent = 'Applying...';
				$.post(ajaxUrl, {
					action: 'pt_set_group_cover_from_history',
					nonce: nonce,
					group_id: groupId,
					history_id: hid
				}).done(function (res) {
					if (res && res.success && res.data && res.data.url) {
						updateCurrentCoverImages(res.data.url);
						if (window.bp && bp.CoverImage && typeof bp.CoverImage.deleteView === 'function') {
							bp.CoverImage.deleteView();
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

			var delBtn = e.target.closest('[data-gch-del]');
			if (delBtn) {
				var delId = delBtn.getAttribute('data-gch-del');
				delBtn.disabled = true;
				$.post(ajaxUrl, {
					action: 'pt_delete_group_cover_history_item',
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
