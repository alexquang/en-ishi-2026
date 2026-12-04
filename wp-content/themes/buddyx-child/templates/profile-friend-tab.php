<?php
/**
 * BuddyNext Profile - Friend Tab Template
 *
 * @var int    $profile_user_id
 * @var int    $viewer_id
 * @var string $panel_id
 * @var string $active_tab
 * @var bool   $is_owner
 * @var array  $incoming_requests
 * @var array  $friends_list
 */

defined('ABSPATH') || exit;

$friend_nonce = wp_create_nonce('pt_profile_friend_nonce');
$ajax_url     = admin_url('admin-ajax.php');
?>
<div
    class="bn-card pt-bn-friend-panel p-5 sm:p-6 bg-white border border-slate-200/90 rounded-2xl shadow-sm mt-3"
    id="<?php echo esc_attr($panel_id); ?>"
    data-tab-panel="friend"
    data-wp-context='<?php echo esc_attr(wp_json_encode(['tabSlug' => 'friend'])); ?>'
    data-wp-bind--hidden="!state.isActiveTab"
    <?php echo ('friend' === $active_tab) ? '' : 'hidden'; ?>
>
    <?php if ($is_owner) : ?>
        <!-- Incoming Friend Requests -->
        <div class="mb-7">
            <div class="flex items-center justify-between gap-3 pb-3 mb-4 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-blue-50 text-blue-700 flex items-center justify-center text-sm">
                        <i class="fa-solid fa-user-plus"></i>
                    </span>
                    <div>
                        <h3 class="text-base font-bold text-slate-900 m-0 leading-tight">
                            <?php esc_html_e('Friend Requests', 'buddyx-child'); ?>
                        </h3>
                        <p class="text-xs text-slate-500 m-0 mt-0.5">
                            <?php esc_html_e('Pending requests from members who want to connect with you.', 'buddyx-child'); ?>
                        </p>
                    </div>
                </div>
                <span id="pt-friend-req-count" class="inline-flex items-center justify-center min-w-[26px] h-6 px-2 rounded-full bg-blue-600 text-white text-xs font-bold">
                    <?php echo esc_html((string) count($incoming_requests)); ?>
                </span>
            </div>

            <div id="pt-friend-requests-grid" class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <?php if (!empty($incoming_requests)) : ?>
                    <?php foreach ($incoming_requests as $req) : ?>
                        <div class="pt-fr-card flex items-center justify-between gap-3 p-3.5 rounded-xl border border-slate-200 bg-slate-50/70" data-user-id="<?php echo esc_attr((string) $req['user_id']); ?>">
                            <div class="flex items-center gap-3 min-w-0">
                                <a href="<?php echo esc_url($req['profile_url']); ?>" class="shrink-0">
                                    <img src="<?php echo esc_url($req['avatar_url']); ?>" alt="" class="w-11 h-11 rounded-full object-cover border border-slate-200" />
                                </a>
                                <div class="min-w-0">
                                    <a href="<?php echo esc_url($req['profile_url']); ?>" class="block text-sm font-bold text-slate-900 truncate no-underline hover:text-blue-700">
                                        <?php echo esc_html($req['display_name']); ?>
                                    </a>
                                    <div class="text-xs text-slate-500 truncate">@<?php echo esc_html($req['user_login']); ?></div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <button
                                    type="button"
                                    class="pt-fr-action-btn px-3 py-1.5 rounded-lg text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 border-0 cursor-pointer transition-colors"
                                    data-op="accept"
                                    data-user-id="<?php echo esc_attr((string) $req['user_id']); ?>"
                                    data-friendship-id="<?php echo esc_attr((string) $req['friendship_id']); ?>"
                                >
                                    <?php esc_html_e('Accept', 'buddyx-child'); ?>
                                </button>
                                <button
                                    type="button"
                                    class="pt-fr-action-btn px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 cursor-pointer transition-colors"
                                    data-op="reject"
                                    data-user-id="<?php echo esc_attr((string) $req['user_id']); ?>"
                                    data-friendship-id="<?php echo esc_attr((string) $req['friendship_id']); ?>"
                                >
                                    <?php esc_html_e('Decline', 'buddyx-child'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else : ?>
                    <div id="pt-friend-requests-empty" class="col-span-full py-6 px-4 text-center rounded-xl border border-dashed border-slate-200 text-sm text-slate-500">
                        <?php esc_html_e('No pending friend requests.', 'buddyx-child'); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Friends List -->
    <div>
        <div class="flex items-center justify-between gap-3 pb-3 mb-4 border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-sm">
                    <i class="fa-solid fa-user-group"></i>
                </span>
                <div>
                    <h3 class="text-base font-bold text-slate-900 m-0 leading-tight">
                        <?php esc_html_e('Friends', 'buddyx-child'); ?>
                    </h3>
                    <p class="text-xs text-slate-500 m-0 mt-0.5">
                        <?php esc_html_e('Connected friends list.', 'buddyx-child'); ?>
                    </p>
                </div>
            </div>
            <span id="pt-friend-list-count" class="inline-flex items-center justify-center min-w-[26px] h-6 px-2 rounded-full bg-slate-100 text-slate-700 text-xs font-bold">
                <?php echo esc_html((string) count($friends_list)); ?>
            </span>
        </div>

        <div id="pt-friends-list-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <?php if (!empty($friends_list)) : ?>
                <?php foreach ($friends_list as $fr) : ?>
                    <div class="pt-fr-item flex items-center justify-between gap-3 p-3.5 rounded-xl border border-slate-200 bg-white hover:border-slate-300 transition-colors" data-user-id="<?php echo esc_attr((string) $fr['user_id']); ?>">
                        <div class="flex items-center gap-3 min-w-0">
                            <a href="<?php echo esc_url($fr['profile_url']); ?>" class="shrink-0">
                                <img src="<?php echo esc_url($fr['avatar_url']); ?>" alt="" class="w-11 h-11 rounded-full object-cover border border-slate-200" />
                            </a>
                            <div class="min-w-0">
                                <a href="<?php echo esc_url($fr['profile_url']); ?>" class="block text-sm font-bold text-slate-900 truncate no-underline hover:text-blue-700">
                                    <?php echo esc_html($fr['display_name']); ?>
                                </a>
                                <div class="text-xs text-slate-500 truncate">@<?php echo esc_html($fr['user_login']); ?></div>
                            </div>
                        </div>
                        <?php if ($is_owner) : ?>
                            <button
                                type="button"
                                class="pt-fr-action-btn px-2.5 py-1.5 rounded-lg text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 cursor-pointer shrink-0 transition-colors"
                                data-op="remove"
                                data-user-id="<?php echo esc_attr((string) $fr['user_id']); ?>"
                                title="<?php esc_attr_e('Unfriend', 'buddyx-child'); ?>"
                            >
                                <?php esc_html_e('Unfriend', 'buddyx-child'); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else : ?>
                <div class="col-span-full py-8 px-4 text-center rounded-xl border border-dashed border-slate-200 text-sm text-slate-500">
                    <?php esc_html_e('No friends yet.', 'buddyx-child'); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($is_owner) : ?>
<script>
(function () {
    const panel = document.getElementById(<?php echo wp_json_encode($panel_id); ?>);
    if (!panel || panel.dataset.ptFriendBound === '1') return;
    panel.dataset.ptFriendBound = '1';

    const ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
    const nonce = <?php echo wp_json_encode($friend_nonce); ?>;

    panel.addEventListener('click', async function (e) {
        const btn = e.target.closest('.pt-fr-action-btn');
        if (!btn) return;

        const op = btn.getAttribute('data-op') || '';
        const targetUserId = btn.getAttribute('data-user-id') || '';
        const friendshipId = btn.getAttribute('data-friendship-id') || '0';
        if (!op || !targetUserId) return;

        btn.disabled = true;
        try {
            const fd = new FormData();
            fd.append('action', 'pt_profile_friend_action');
            fd.append('nonce', nonce);
            fd.append('op', op);
            fd.append('target_user_id', targetUserId);
            fd.append('friendship_id', friendshipId);

            const res = await fetch(ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            });
            const json = await res.json();
            if (!json || !json.success) {
                alert((json && json.data && json.data.message) || 'Action failed.');
                btn.disabled = false;
                return;
            }

            if (op === 'accept') {
                window.location.assign(window.location.pathname + '?tab=friend');
                return;
            }

            const row = btn.closest('.pt-fr-card, .pt-fr-item');
            if (row) row.remove();

            const reqCountEl = document.getElementById('pt-friend-req-count');
            if (reqCountEl && op === 'reject') {
                const rem = panel.querySelectorAll('#pt-friend-requests-grid .pt-fr-card').length;
                reqCountEl.textContent = String(rem);
            }
            const listCountEl = document.getElementById('pt-friend-list-count');
            if (listCountEl && op === 'remove') {
                const rem = panel.querySelectorAll('#pt-friends-list-grid .pt-fr-item').length;
                listCountEl.textContent = String(rem);
            }
        } catch (err) {
            btn.disabled = false;
        }
    });
})();
</script>
<?php endif; ?>
