<?php
/**
 * BP Nouveau Group's cover image template (Child Theme Override with Uploaded Cover History).
 */
defined('ABSPATH') || exit;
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

<p><?php esc_html_e('The Cover Image will be used to customize the header of your group.', 'buddypress'); ?></p>

<?php
bp_attachments_get_template_part('cover-images/index');

if (!bp_is_group_create() && function_exists('bp_get_current_group_id') && function_exists('pt_get_group_cover_history')) :
	$group_id     = (int) bp_get_current_group_id();
	$history      = $group_id > 0 ? pt_get_group_cover_history($group_id) : [];
	$current_url  = function_exists('bp_get_group_cover_url') ? (string) bp_get_group_cover_url($group_id) : '';
	$nonce        = wp_create_nonce('pt_group_cover_history');
	$ajax_url     = admin_url('admin-ajax.php');
?>
	<style>
		.pt-gch-wrap {
			margin-top: 22px;
			padding: 16px;
			border: 1px solid #e2e8f0;
			border-radius: 10px;
			background: #f8fafc;
		}
		.pt-gch-head {
			display: flex;
			align-items: center;
			justify-content: space-between;
			margin-bottom: 12px;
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
		}
		.pt-gch-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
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
				<p class="pt-gch-empty" id="pt-gch-empty"><?php esc_html_e('No cover images saved yet. Newly uploaded images will appear here.', 'buddyx-child'); ?></p>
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

		function updateCount() {
			if (!grid || !countEl) return;
			var n = grid.querySelectorAll('.pt-gch-card').length;
			countEl.textContent = n === 1 ? '1 image' : (n + ' images');
			var empty = document.getElementById('pt-gch-empty');
			if (n === 0 && !empty) {
				grid.innerHTML = '<p class="pt-gch-empty" id="pt-gch-empty">No cover images saved yet. Newly uploaded images will appear here.</p>';
			}
		}

		function esc(s) {
			var d = document.createElement('div');
			d.textContent = s || '';
			return d.innerHTML;
		}

		function prependCard(item) {
			if (!grid || !item || !item.id || !item.url) return;
			var empty = document.getElementById('pt-gch-empty');
			if (empty) empty.remove();
			if (grid.querySelector('[data-history-id="' + item.id + '"]')) return;

			var card = document.createElement('div');
			card.className = 'pt-gch-card';
			card.setAttribute('data-history-id', item.id);
			card.innerHTML =
				'<div class="pt-gch-thumb"><img src="' + esc(item.url) + '" alt="' + esc(item.name || 'Cover Image') + '" /></div>' +
				'<div class="pt-gch-meta">' +
					'<span class="pt-gch-date">Just uploaded</span>' +
					'<div class="pt-gch-actions">' +
						'<button type="button" class="pt-gch-btn pt-gch-btn--use" data-gch-use="' + esc(item.id) + '">Set as Cover</button>' +
						'<button type="button" class="pt-gch-btn pt-gch-btn--del" data-gch-del="' + esc(item.id) + '">Delete</button>' +
					'</div>' +
				'</div>';
			grid.insertBefore(card, grid.firstChild);
			updateCount();
		}

		wrap.addEventListener('click', function (e) {
			var useBtn = e.target.closest('[data-gch-use]');
			if (useBtn) {
				var hid = useBtn.getAttribute('data-gch-use');
				useBtn.disabled = true;
				useBtn.textContent = 'Applying...';
				$.post(ajaxUrl, {
					action: 'pt_set_group_cover_from_history',
					nonce: nonce,
					group_id: groupId,
					history_id: hid
				}).done(function (res) {
					if (res && res.success && res.data && res.data.url) {
						$('#header-cover-image').css('background-image', 'url(' + res.data.url + ')');
						if (window.bp && bp.CoverImage && typeof bp.CoverImage.deleteView === 'function') {
							bp.CoverImage.deleteView();
						}
					}
				}).always(function () {
					useBtn.disabled = false;
					useBtn.textContent = 'Set as Cover';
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
					}
				}).always(function () {
					delBtn.disabled = false;
				});
			}
		});

		// Auto-refresh the history grid immediately when Plupload finishes uploading a new cover image
		function refreshHistoryGrid() {
			fetch(window.location.href, { credentials: 'same-origin' })
				.then(function (r) { return r.text(); })
				.then(function (html) {
					var doc = new DOMParser().parseFromString(html, 'text/html');
					var nextGrid = doc.getElementById('pt-gch-grid');
					var nextCount = doc.getElementById('pt-gch-count');
					if (nextGrid && grid) grid.innerHTML = nextGrid.innerHTML;
					if (nextCount && countEl) countEl.textContent = nextCount.textContent;
				})
				.catch(function () {});
		}

		if (window.bp && bp.CoverImage && bp.CoverImage.Attachment) {
			bp.CoverImage.Attachment.on('change', function (model) {
				if (model && model.get && model.get('action') === 'uploaded') {
					refreshHistoryGrid();
				}
			});
		}
	})(jQuery);
	</script>
<?php endif; ?>
