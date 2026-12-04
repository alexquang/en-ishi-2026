<?php
/**
 * BuddyNext Profile - Friend Tab Template (Self-contained Modern Layout)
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
<style>
.pt-fr-panel {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  padding: 22px 24px;
  margin-top: 14px;
  box-shadow: 0 4px 18px rgba(15, 23, 42, 0.04);
  font-family: "Poppins", -apple-system, BlinkMacSystemFont, sans-serif;
  color: #0f172a;
}
.pt-fr-section + .pt-fr-section {
  margin-top: 26px;
  padding-top: 22px;
  border-top: 1px solid #f1f5f9;
}
.pt-fr-section-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
}
.pt-fr-title-wrap {
  display: flex;
  align-items: center;
  gap: 12px;
}
.pt-fr-icon-box {
  width: 40px;
  height: 40px;
  border-radius: 11px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 16px;
  flex-shrink: 0;
}
.pt-fr-icon-box.is-blue {
  background: #eff6ff;
  color: #1d4ed8;
}
.pt-fr-icon-box.is-green {
  background: #ecfdf5;
  color: #059669;
}
.pt-fr-title {
  margin: 0;
  font-size: 16px;
  font-weight: 700;
  color: #0f172a;
  line-height: 1.25;
}
.pt-fr-sub {
  margin: 2px 0 0;
  font-size: 12.5px;
  color: #64748b;
}
.pt-fr-count-pill {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 28px;
  height: 26px;
  padding: 0 9px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
}
.pt-fr-count-pill.is-blue {
  background: #1d4ed8;
  color: #ffffff;
}
.pt-fr-count-pill.is-slate {
  background: #f1f5f9;
  color: #334155;
}
.pt-fr-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}
.pt-fr-grid.is-friends {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}
.pt-fr-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 16px;
  border-radius: 13px;
  border: 1px solid #e2e8f0;
  background: #f8fafc;
  transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}
.pt-fr-card.is-friend {
  background: #ffffff;
}
.pt-fr-card:hover {
  border-color: #cbd5e1;
  box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
}
.pt-fr-user {
  display: flex;
  align-items: center;
  gap: 11px;
  min-width: 0;
}
.pt-fr-avatar {
  width: 44px !important;
  height: 44px !important;
  border-radius: 50% !important;
  object-fit: cover !important;
  border: 1px solid #e2e8f0 !important;
  flex-shrink: 0;
}
.pt-fr-user-meta {
  min-width: 0;
}
.pt-fr-name {
  display: block;
  font-size: 14px;
  font-weight: 700;
  color: #0f172a !important;
  text-decoration: none !important;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.pt-fr-name:hover {
  color: #1d4ed8 !important;
}
.pt-fr-handle {
  font-size: 12px;
  color: #64748b;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.pt-fr-actions {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-shrink: 0;
}
.pt-fr-btn {
  display: inline-flex !important;
  align-items: center;
  justify-content: center;
  padding: 6px 12px !important;
  border-radius: 8px !important;
  font-size: 12px !important;
  font-weight: 600 !important;
  line-height: 1.25 !important;
  cursor: pointer;
  box-shadow: none !important;
  transition: all 0.15s ease;
}
.pt-fr-btn:disabled {
  opacity: 0.6;
  cursor: wait;
}
.pt-fr-btn--accept {
  background: #1d4ed8 !important;
  border: 1px solid #1d4ed8 !important;
  color: #ffffff !important;
}
.pt-fr-btn--accept:hover {
  background: #1e40af !important;
}
.pt-fr-btn--decline {
  background: #ffffff !important;
  border: 1px solid #cbd5e1 !important;
  color: #334155 !important;
}
.pt-fr-btn--decline:hover {
  background: #f1f5f9 !important;
}
.pt-fr-btn--remove {
  background: #fef2f2 !important;
  border: 1px solid #fecaca !important;
  color: #dc2626 !important;
}
.pt-fr-btn--remove:hover {
  background: #fee2e2 !important;
}
.pt-fr-empty {
  grid-column: 1 / -1;
  padding: 24px 16px;
  text-align: center;
  border: 1px dashed #cbd5e1;
  border-radius: 12px;
  background: #f8fafc;
  color: #64748b;
  font-size: 13.5px;
}
@media (max-width: 1024px) {
  .pt-fr-grid.is-friends {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 680px) {
  .pt-fr-panel {
    padding: 16px;
  }
  .pt-fr-grid,
  .pt-fr-grid.is-friends {
    grid-template-columns: 1fr;
  }
}
</style>

<div
    class="bn-card pt-fr-panel"
    id="<?php echo esc_attr($panel_id); ?>"
    data-tab-panel="friend"
    data-wp-context='<?php echo esc_attr(wp_json_encode(['tabSlug' => 'friend'])); ?>'
    data-wp-bind--hidden="!state.isActiveTab"
    <?php echo ('friend' === $active_tab) ? '' : 'hidden'; ?>
>
    <?php if ($is_owner) : ?>
        <div class="pt-fr-section">
            <div class="pt-fr-section-head">
                <div class="pt-fr-title-wrap">
                    <span class="pt-fr-icon-box is-blue" aria-hidden="true">
                        <i class="fa-solid fa-user-plus"></i>
                    </span>
                    <div>
                        <h3 class="pt-fr-title"><?php esc_html_e('Friend Requests', 'buddyx-child'); ?></h3>
                        <p class="pt-fr-sub"><?php esc_html_e('Pending requests from members who want to connect with you.', 'buddyx-child'); ?></p>
                    </div>
                </div>
                <span id="pt-friend-req-count" class="pt-fr-count-pill is-blue">
                    <?php echo esc_html((string) count($incoming_requests)); ?>
                </span>
            </div>

            <div id="pt-friend-requests-grid" class="pt-fr-grid">
                <?php if (!empty($incoming_requests)) : ?>
                    <?php foreach ($incoming_requests as $req) : ?>
                        <div class="pt-fr-card" data-user-id="<?php echo esc_attr((string) $req['user_id']); ?>">
                            <div class="pt-fr-user">
                                <a href="<?php echo esc_url($req['profile_url']); ?>">
                                    <img src="<?php echo esc_url($req['avatar_url']); ?>" alt="" class="pt-fr-avatar" />
                                </a>
                                <div class="pt-fr-user-meta">
                                    <a href="<?php echo esc_url($req['profile_url']); ?>" class="pt-fr-name"><?php echo esc_html($req['display_name']); ?></a>
                                    <div class="pt-fr-handle">@<?php echo esc_html($req['user_login']); ?></div>
                                </div>
                            </div>
                            <div class="pt-fr-actions">
                                <button type="button" class="pt-fr-btn pt-fr-btn--accept pt-fr-action-btn" data-op="accept" data-user-id="<?php echo esc_attr((string) $req['user_id']); ?>" data-friendship-id="<?php echo esc_attr((string) $req['friendship_id']); ?>">
                                    <?php esc_html_e('Accept', 'buddyx-child'); ?>
                                </button>
                                <button type="button" class="pt-fr-btn pt-fr-btn--decline pt-fr-action-btn" data-op="reject" data-user-id="<?php echo esc_attr((string) $req['user_id']); ?>" data-friendship-id="<?php echo esc_attr((string) $req['friendship_id']); ?>">
                                    <?php esc_html_e('Decline', 'buddyx-child'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else : ?>
                    <div class="pt-fr-empty"><?php esc_html_e('No pending friend requests.', 'buddyx-child'); ?></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="pt-fr-section">
        <div class="pt-fr-section-head">
            <div class="pt-fr-title-wrap">
                <span class="pt-fr-icon-box is-green" aria-hidden="true">
                    <i class="fa-solid fa-user-group"></i>
                </span>
                <div>
                    <h3 class="pt-fr-title"><?php esc_html_e('Friends', 'buddyx-child'); ?></h3>
                    <p class="pt-fr-sub"><?php esc_html_e('Connected friends list.', 'buddyx-child'); ?></p>
                </div>
            </div>
            <span id="pt-friend-list-count" class="pt-fr-count-pill is-slate">
                <?php echo esc_html((string) count($friends_list)); ?>
            </span>
        </div>

        <div id="pt-friends-list-grid" class="pt-fr-grid is-friends">
            <?php if (!empty($friends_list)) : ?>
                <?php foreach ($friends_list as $fr) : ?>
                    <div class="pt-fr-card is-friend" data-user-id="<?php echo esc_attr((string) $fr['user_id']); ?>">
                        <div class="pt-fr-user">
                            <a href="<?php echo esc_url($fr['profile_url']); ?>">
                                <img src="<?php echo esc_url($fr['avatar_url']); ?>" alt="" class="pt-fr-avatar" />
                            </a>
                            <div class="pt-fr-user-meta">
                                <a href="<?php echo esc_url($fr['profile_url']); ?>" class="pt-fr-name"><?php echo esc_html($fr['display_name']); ?></a>
                                <div class="pt-fr-handle">@<?php echo esc_html($fr['user_login']); ?></div>
                            </div>
                        </div>
                        <?php if ($is_owner) : ?>
                            <div class="pt-fr-actions">
                                <button type="button" class="pt-fr-btn pt-fr-btn--remove pt-fr-action-btn" data-op="remove" data-user-id="<?php echo esc_attr((string) $fr['user_id']); ?>">
                                    <?php esc_html_e('Unfriend', 'buddyx-child'); ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else : ?>
                <div class="pt-fr-empty"><?php esc_html_e('No friends yet.', 'buddyx-child'); ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    const panel = document.getElementById(<?php echo wp_json_encode($panel_id); ?>);
    if (!panel || panel.dataset.ptFriendBound === '1') return;
    panel.dataset.ptFriendBound = '1';

    const ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
    const nonce = <?php echo wp_json_encode($friend_nonce); ?>;
    const profileUserId = <?php echo (int) $profile_user_id; ?>;
    const isOwner = <?php echo $is_owner ? 'true' : 'false'; ?>;
    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function renderLists(data) {
        const reqGrid = document.getElementById('pt-friend-requests-grid');
        const reqCount = document.getElementById('pt-friend-req-count');
        const frGrid = document.getElementById('pt-friends-list-grid');
        const frCount = document.getElementById('pt-friend-list-count');

        if (isOwner && reqGrid && Array.isArray(data.requests)) {
            if (reqCount) reqCount.textContent = String(data.requests.length);
            if (!data.requests.length) {
                reqGrid.innerHTML = '<div class="pt-fr-empty">No pending friend requests.</div>';
            } else {
                reqGrid.innerHTML = data.requests.map((r) => (
                    '<div class="pt-fr-card" data-user-id="' + esc(r.user_id) + '">' +
                        '<div class="pt-fr-user">' +
                            '<a href="' + esc(r.profile_url) + '"><img src="' + esc(r.avatar_url) + '" alt="" class="pt-fr-avatar" /></a>' +
                            '<div class="pt-fr-user-meta">' +
                                '<a href="' + esc(r.profile_url) + '" class="pt-fr-name">' + esc(r.display_name) + '</a>' +
                                '<div class="pt-fr-handle">@' + esc(r.user_login) + '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div class="pt-fr-actions">' +
                            '<button type="button" class="pt-fr-btn pt-fr-btn--accept pt-fr-action-btn" data-op="accept" data-user-id="' + esc(r.user_id) + '" data-friendship-id="' + esc(r.friendship_id) + '">Accept</button>' +
                            '<button type="button" class="pt-fr-btn pt-fr-btn--decline pt-fr-action-btn" data-op="reject" data-user-id="' + esc(r.user_id) + '" data-friendship-id="' + esc(r.friendship_id) + '">Decline</button>' +
                        '</div>' +
                    '</div>'
                )).join('');
            }
        }

        if (frGrid && Array.isArray(data.friends)) {
            if (frCount) frCount.textContent = String(data.friends.length);
            if (!data.friends.length) {
                frGrid.innerHTML = '<div class="pt-fr-empty">No friends yet.</div>';
            } else {
                frGrid.innerHTML = data.friends.map((f) => (
                    '<div class="pt-fr-card is-friend" data-user-id="' + esc(f.user_id) + '">' +
                        '<div class="pt-fr-user">' +
                            '<a href="' + esc(f.profile_url) + '"><img src="' + esc(f.avatar_url) + '" alt="" class="pt-fr-avatar" /></a>' +
                            '<div class="pt-fr-user-meta">' +
                                '<a href="' + esc(f.profile_url) + '" class="pt-fr-name">' + esc(f.display_name) + '</a>' +
                                '<div class="pt-fr-handle">@' + esc(f.user_login) + '</div>' +
                            '</div>' +
                        '</div>' +
                        (isOwner ? '<div class="pt-fr-actions"><button type="button" class="pt-fr-btn pt-fr-btn--remove pt-fr-action-btn" data-op="remove" data-user-id="' + esc(f.user_id) + '">Unfriend</button></div>' : '') +
                    '</div>'
                )).join('');
            }
        }
    }

    async function refreshFriendTab() {
        try {
            const res = await fetch(ajaxUrl + '?action=pt_get_profile_friends_data&profile_user_id=' + encodeURIComponent(profileUserId), {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            const json = await res.json();
            if (json && json.success && json.data) {
                renderLists(json.data);
            }
        } catch (e) {}
    }

    document.addEventListener('click', function (e) {
        const tabTrigger = e.target.closest('[data-tab="friend"], a[href*="tab=friend"], a[href*="/friend"]');
        if (tabTrigger) {
            setTimeout(refreshFriendTab, 80);
        }
    });

    refreshFriendTab();
    setInterval(function () {
        if (!panel.hidden && !document.hidden) {
            refreshFriendTab();
        }
    }, 10000);

    if (!isOwner) return;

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

            await refreshFriendTab();
        } catch (err) {
            btn.disabled = false;
        }
    });
})();
</script>
