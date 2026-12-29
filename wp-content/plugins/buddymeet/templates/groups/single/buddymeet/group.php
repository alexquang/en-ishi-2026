<?php
if ( !defined( 'ABSPATH' ) ) exit;

$group      = groups_get_current_group();
$group_id   = $group ? (int) $group->id : 0;
$group_name = $group ? $group->name : __('Group Meeting', 'buddymeet');
$meet_url   = $group ? trailingslashit(bp_get_group_url($group)) . buddymeet_get_slug() . '/group/' : '';
$user_id    = get_current_user_id();

$is_group_admin = ($group_id > 0 && $user_id > 0) && (
    (function_exists('groups_is_user_admin') && groups_is_user_admin($user_id, $group_id))
    || current_user_can('bp_moderate')
    || is_super_admin()
);
$is_group_mod = ($group_id > 0 && $user_id > 0 && function_exists('groups_is_user_mod') && groups_is_user_mod($user_id, $group_id));

$paid_enabled   = $group_id > 0 && groups_get_groupmeta($group_id, 'buddymeet_paid_enabled', true) === '1';
$entry_fee      = $group_id > 0 ? max(0, intval(groups_get_groupmeta($group_id, 'buddymeet_entry_fee', true))) : 0;
$unlocked_users = $group_id > 0 ? groups_get_groupmeta($group_id, 'buddymeet_paid_unlocked_users', true) : [];
if (!is_array($unlocked_users)) {
    $unlocked_users = [];
}
$unlocked_users = array_map('intval', $unlocked_users);

$can_enter_meet = (!$paid_enabled || $entry_fee <= 0 || $is_group_admin || $is_group_mod || ($user_id > 0 && in_array($user_id, $unlocked_users, true)));

$live_page_url = home_url('/video/');
$live_pages    = get_pages([
    'meta_key'   => '_wp_page_template',
    'meta_value' => 'page-pt-live.php',
    'number'     => 1,
]);
if (!empty($live_pages[0])) {
    $live_page_url = get_permalink($live_pages[0]->ID);
}
$group_live_url = $group_id > 0
    ? add_query_arg(['room' => 'group-' . $group_id, 'group_id' => $group_id], $live_page_url)
    : $live_page_url;

$meet_nonce   = wp_create_nonce('pt_group_meet_nonce');
$user_balance = ($user_id > 0 && function_exists('pt_get_user_flower_balance')) ? intval(pt_get_user_flower_balance($user_id)) : 0;
$topup_url    = function_exists('pmpro_url') ? pmpro_url('levels') : home_url('/membership-account/membership-levels/');

if ($can_enter_meet && is_user_logged_in() && $group_id > 0) {
    do_action('pt_buddymeet_group_opened', $group_id, $user_id, $meet_url);
}
?>

<div class="group-meet pt-buddymeet-container" style="background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:16px;box-shadow:0 2px 10px rgba(15,23,42,0.04);">
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #f1f5f9;">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <span style="width:10px;height:10px;border-radius:9999px;background:#10b981;display:inline-block;"></span>
            <strong style="font-size:15px;color:#0f172a;"><?php echo esc_html($group_name); ?> — <?php esc_html_e('Group Meeting Room', 'buddymeet'); ?></strong>
            <?php if ($paid_enabled && $entry_fee > 0) : ?>
                <span style="display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:999px;background:#fef3c7;color:#b45309;font-size:12px;font-weight:700;">
                    🌸 <?php echo esc_html(number_format_i18n($entry_fee)); ?> <?php esc_html_e('Paid Meet', 'buddymeet'); ?>
                </span>
            <?php endif; ?>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <?php if ($is_group_admin) : ?>
                <a href="<?php echo esc_url($group_live_url); ?>"
                    style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;background:#ef4444;color:#fff;font-size:12.5px;font-weight:700;text-decoration:none;">
                    🔴 <?php esc_html_e('Phát Live', 'buddymeet'); ?>
                </a>
            <?php endif; ?>
            <?php if ($meet_url) : ?>
                <button type="button"
                    onclick="navigator.clipboard && navigator.clipboard.writeText('<?php echo esc_js($meet_url); ?>').then(() => { this.textContent = 'Copied!'; setTimeout(() => { this.textContent = 'Copy Room Link'; }, 2000); });"
                    style="padding:7px 14px;border-radius:8px;border:1px solid #cbd5e1;background:#f8fafc;color:#334155;font-size:12.5px;font-weight:600;cursor:pointer;">
                    <?php esc_html_e('Copy Room Link', 'buddymeet'); ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($is_group_admin) : ?>
        <div id="pt-group-meet-fee-bar" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;padding:12px 14px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;">
                <label style="display:inline-flex;align-items:center;gap:8px;font-size:13px;font-weight:700;color:#0f172a;cursor:pointer;margin:0;">
                    <input type="checkbox" id="pt-gm-paid-toggle" <?php checked($paid_enabled); ?> style="width:16px;height:16px;cursor:pointer;" />
                    <span><?php esc_html_e('Bật chế độ thu phí buổi Meet', 'buddymeet'); ?></span>
                </label>
                <div style="display:inline-flex;align-items:center;gap:6px;">
                    <label for="pt-gm-entry-fee" style="font-size:12.5px;color:#475569;margin:0;"><?php esc_html_e('Phí vào phòng (🌸):', 'buddymeet'); ?></label>
                    <input type="number" id="pt-gm-entry-fee" min="1" max="100000" value="<?php echo esc_attr($entry_fee > 0 ? $entry_fee : 10); ?>"
                        style="width:90px;padding:5px 8px;border-radius:8px;border:1px solid #cbd5e1;font-size:13px;font-weight:600;" />
                </div>
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;color:#64748b;cursor:pointer;margin:0;" title="<?php esc_attr_e('Bắt buộc thành viên đã mở khóa trước đó thanh toán lại cho buổi Meet mới', 'buddymeet'); ?>">
                    <input type="checkbox" id="pt-gm-reset-unlocked" style="cursor:pointer;" />
                    <span><?php esc_html_e('Tạo phiên thu phí mới', 'buddymeet'); ?></span>
                </label>
            </div>
            <div style="display:flex;align-items:center;gap:10px;">
                <span id="pt-gm-fee-status" style="font-size:12.5px;font-weight:600;color:#10b981;"></span>
                <button type="button" id="pt-gm-save-fee-btn"
                    style="padding:7px 14px;border-radius:8px;border:none;background:#1d4ed8;color:#fff;font-size:12.5px;font-weight:700;cursor:pointer;">
                    <?php esc_html_e('Lưu cài đặt', 'buddymeet'); ?>
                </button>
            </div>
        </div>
        <script>
        (function () {
            var btn = document.getElementById('pt-gm-save-fee-btn');
            if (!btn) return;
            btn.addEventListener('click', function () {
                var paidEl = document.getElementById('pt-gm-paid-toggle');
                var feeEl = document.getElementById('pt-gm-entry-fee');
                var resetEl = document.getElementById('pt-gm-reset-unlocked');
                var statusEl = document.getElementById('pt-gm-fee-status');
                btn.disabled = true;
                statusEl.style.color = '#64748b';
                statusEl.textContent = 'Đang lưu...';
                var body = new URLSearchParams({
                    action: 'pt_group_meet_save_settings',
                    nonce: <?php echo wp_json_encode($meet_nonce); ?>,
                    group_id: String(<?php echo (int) $group_id; ?>),
                    is_paid: paidEl && paidEl.checked ? '1' : '0',
                    entry_fee: feeEl ? String(feeEl.value || '10') : '10',
                    reset_unlocked: resetEl && resetEl.checked ? '1' : '0'
                });
                fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString(),
                    credentials: 'same-origin'
                })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    btn.disabled = false;
                    if (res && res.success) {
                        statusEl.style.color = '#10b981';
                        statusEl.textContent = (res.data && res.data.message) ? res.data.message : 'Đã lưu!';
                        if (resetEl) resetEl.checked = false;
                    } else {
                        statusEl.style.color = '#ef4444';
                        statusEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Lỗi khi lưu.';
                    }
                })
                .catch(function () {
                    btn.disabled = false;
                    statusEl.style.color = '#ef4444';
                    statusEl.textContent = 'Lỗi kết nối.';
                });
            });
        })();
        </script>
    <?php endif; ?>

    <?php if ($can_enter_meet) : ?>
        <?php buddymeet_render_jitsi_meet(); ?>
    <?php else : ?>
        <div id="pt-gm-paywall" style="max-width:460px;margin:28px auto;padding:28px 24px;border-radius:16px;background:linear-gradient(180deg,#fffbeb,#ffffff);border:1px solid #fde68a;text-align:center;box-shadow:0 8px 24px rgba(15,23,42,0.06);">
            <div style="width:56px;height:56px;margin:0 auto 14px;border-radius:14px;background:#fef3c7;color:#d97706;display:flex;align-items:center;justify-content:center;font-size:26px;">
                🔒
            </div>
            <h3 style="margin:0 0 8px;font-size:19px;font-weight:800;color:#0f172a;">
                <?php esc_html_e('Buổi Meet thu phí', 'buddymeet'); ?>
            </h3>
            <p style="margin:0 0 18px;font-size:13.5px;color:#475569;line-height:1.55;">
                <?php printf(esc_html__('Trưởng nhóm đã bật chế độ thu phí cho phòng Meet này. Mở khóa để tham gia ngay.', 'buddymeet')); ?>
            </p>
            <div style="display:flex;justify-content:center;gap:16px;margin-bottom:20px;font-size:13.5px;">
                <div style="padding:10px 16px;border-radius:10px;background:#fff;border:1px solid #e2e8f0;">
                    <div style="font-size:11.5px;color:#64748b;margin-bottom:2px;"><?php esc_html_e('Phí tham gia', 'buddymeet'); ?></div>
                    <strong style="font-size:16px;color:#d97706;">🌸 <?php echo esc_html(number_format_i18n($entry_fee)); ?></strong>
                </div>
                <div style="padding:10px 16px;border-radius:10px;background:#fff;border:1px solid #e2e8f0;">
                    <div style="font-size:11.5px;color:#64748b;margin-bottom:2px;"><?php esc_html_e('Số dư của bạn', 'buddymeet'); ?></div>
                    <strong style="font-size:16px;color:#0f172a;">🌸 <?php echo esc_html(number_format_i18n($user_balance)); ?></strong>
                </div>
            </div>
            <div id="pt-gm-unlock-error" style="display:none;margin-bottom:14px;padding:10px 12px;border-radius:8px;background:#fef2f2;color:#b91c1c;font-size:13px;font-weight:600;"></div>
            <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:10px;">
                <button type="button" id="pt-gm-unlock-btn"
                    style="padding:10px 22px;border-radius:10px;border:none;background:linear-gradient(135deg,#d97706,#f59e0b);color:#fff;font-size:14px;font-weight:700;cursor:pointer;box-shadow:0 4px 12px rgba(217,119,6,0.28);">
                    <?php printf(esc_html__('Mở khóa & Tham gia (%s 🌸)', 'buddymeet'), number_format_i18n($entry_fee)); ?>
                </button>
                <?php if ($user_balance < $entry_fee) : ?>
                    <a href="<?php echo esc_url($topup_url); ?>"
                        style="display:inline-flex;align-items:center;padding:10px 18px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;color:#0f172a;font-size:13.5px;font-weight:700;text-decoration:none;">
                        <?php esc_html_e('Nạp thêm Hoa', 'buddymeet'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <script>
        (function () {
            var unlockBtn = document.getElementById('pt-gm-unlock-btn');
            var errBox = document.getElementById('pt-gm-unlock-error');
            if (!unlockBtn) return;
            unlockBtn.addEventListener('click', function () {
                unlockBtn.disabled = true;
                if (errBox) errBox.style.display = 'none';
                var body = new URLSearchParams({
                    action: 'pt_group_meet_unlock',
                    nonce: <?php echo wp_json_encode($meet_nonce); ?>,
                    group_id: String(<?php echo (int) $group_id; ?>)
                });
                fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString(),
                    credentials: 'same-origin'
                })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res && res.success) {
                        window.location.reload();
                    } else {
                        unlockBtn.disabled = false;
                        if (errBox) {
                            errBox.textContent = (res && res.data && res.data.message) ? res.data.message : 'Không thể mở khóa buổi Meet.';
                            errBox.style.display = 'block';
                        }
                    }
                })
                .catch(function () {
                    unlockBtn.disabled = false;
                    if (errBox) {
                        errBox.textContent = 'Lỗi kết nối. Vui lòng thử lại.';
                        errBox.style.display = 'block';
                    }
                });
            });
        })();
        </script>
    <?php endif; ?>
</div>
