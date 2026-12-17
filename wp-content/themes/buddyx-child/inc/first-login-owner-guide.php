<?php
/**
 * First-Login Onboarding Guide:
 * Explains "Message Place Owner" and guides users to become "Verified in System".
 *
 * @package BuddyX_Child
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolve the Profile Edit URL for the current user.
 */
function pt_get_owner_guide_profile_edit_url($user_id = 0)
{
    $user_id = $user_id ? intval($user_id) : get_current_user_id();

    if (function_exists('bp_loggedin_user_domain') && $user_id === get_current_user_id()) {
        $domain = bp_loggedin_user_domain();
        if (!empty($domain)) {
            return trailingslashit($domain) . 'edit/';
        }
    }

    if (function_exists('bp_core_get_user_domain') && $user_id > 0) {
        $domain = bp_core_get_user_domain($user_id);
        if (!empty($domain)) {
            return trailingslashit($domain) . 'edit/';
        }
    }

    $user = $user_id > 0 ? get_userdata($user_id) : null;
    if ($user && !empty($user->user_nicename)) {
        return home_url('/members/' . rawurlencode($user->user_nicename) . '/edit/');
    }

    return get_edit_profile_url($user_id);
}

/**
 * Resolve the Maps page URL (template page-pt-maps.php).
 */
function pt_get_owner_guide_maps_url()
{
    $pages = get_pages([
        'meta_key'   => '_wp_page_template',
        'meta_value' => 'page-pt-maps.php',
        'number'     => 1,
    ]);

    if (!empty($pages) && !empty($pages[0]->ID)) {
        return get_permalink($pages[0]->ID);
    }

    return home_url('/');
}

/**
 * AJAX: Mark the first-login owner verification guide as seen for the current user.
 */
add_action('wp_ajax_pt_dismiss_owner_verify_guide', 'pt_dismiss_owner_verify_guide_ajax');
function pt_dismiss_owner_verify_guide_ajax()
{
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => 'Unauthorized'], 401);
    }

    $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
    if (!wp_verify_nonce($nonce, 'pt_owner_verify_guide_nonce')) {
        wp_send_json_error(['message' => 'Invalid nonce'], 403);
    }

    update_user_meta(get_current_user_id(), 'pt_seen_owner_verify_guide', '1');
    wp_send_json_success(['dismissed' => true]);
}

/**
 * Render the first-login onboarding modal in wp_footer.
 */
add_action('wp_footer', 'pt_render_first_login_owner_verify_guide', 99);
function pt_render_first_login_owner_verify_guide()
{
    if (is_admin() || !is_user_logged_in()) {
        return;
    }

    $user_id      = get_current_user_id();
    $force_show   = isset($_GET['pt_show_owner_guide']) && $_GET['pt_show_owner_guide'] === '1';
    $already_seen = get_user_meta($user_id, 'pt_seen_owner_verify_guide', true) === '1';

    if ($already_seen && !$force_show) {
        return;
    }

    $profile_edit_url = pt_get_owner_guide_profile_edit_url($user_id);
    $maps_url         = pt_get_owner_guide_maps_url();
    $ajax_url         = admin_url('admin-ajax.php');
    $nonce            = wp_create_nonce('pt_owner_verify_guide_nonce');
    ?>
    <style id="pt-owner-guide-styles">
        .pt-owner-guide-overlay {
            position: fixed;
            inset: 0;
            z-index: 999999;
            background: rgba(15, 23, 42, 0.58);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.22s ease, visibility 0.22s ease;
        }
        .pt-owner-guide-overlay.is-open {
            opacity: 1;
            visibility: visible;
        }
        .pt-owner-guide-modal {
            width: 100%;
            max-width: 560px;
            max-height: 90vh;
            overflow-y: auto;
            background: #ffffff;
            border-radius: 18px;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
            color: #1e293b;
            font-family: inherit;
            transform: translateY(10px) scale(0.98);
            transition: transform 0.22s ease;
        }
        .pt-owner-guide-overlay.is-open .pt-owner-guide-modal {
            transform: translateY(0) scale(1);
        }
        .pt-owner-guide-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 20px 22px 14px;
            border-bottom: 1px solid #e2e8f0;
            background: linear-gradient(135deg, #eff6ff 0%, #f0fdf4 100%);
            border-radius: 18px 18px 0 0;
        }
        .pt-owner-guide-title-wrap {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .pt-owner-guide-kicker {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            width: fit-content;
            padding: 4px 10px;
            border-radius: 999px;
            background: #dcfce7;
            color: #15803d;
            font-size: 12px;
            font-weight: 700;
        }
        .pt-owner-guide-title {
            margin: 0;
            font-size: 19px;
            line-height: 1.35;
            font-weight: 700;
            color: #0f172a;
        }
        .pt-owner-guide-close {
            border: none;
            background: rgba(255, 255, 255, 0.85);
            color: #475569;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 16px;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .pt-owner-guide-close:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .pt-owner-guide-body {
            padding: 18px 22px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            font-size: 14px;
            line-height: 1.55;
        }
        .pt-owner-guide-intro {
            margin: 0;
            color: #334155;
        }
        .pt-owner-guide-steps {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .pt-owner-guide-step {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }
        .pt-owner-guide-step-num {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #1a73e8;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .pt-owner-guide-step-content strong {
            display: block;
            color: #0f172a;
            margin-bottom: 2px;
            font-size: 14px;
        }
        .pt-owner-guide-step-content span {
            color: #475569;
            font-size: 13px;
        }
        .pt-owner-guide-note {
            margin: 0;
            padding: 10px 12px;
            border-radius: 10px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            font-size: 13px;
        }
        .pt-owner-guide-footer {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            padding: 14px 22px 20px;
            border-top: 1px solid #e2e8f0;
        }
        .pt-owner-guide-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 10px 16px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .pt-owner-guide-btn-primary {
            background: #1a73e8;
            color: #ffffff !important;
        }
        .pt-owner-guide-btn-primary:hover {
            background: #1557b0;
            color: #ffffff !important;
        }
        .pt-owner-guide-btn-secondary {
            background: #f1f5f9;
            color: #0f172a !important;
            border-color: #cbd5e1;
        }
        .pt-owner-guide-btn-secondary:hover {
            background: #e2e8f0;
            color: #0f172a !important;
        }
        .pt-owner-guide-btn-ghost {
            background: transparent;
            color: #64748b;
            margin-right: auto;
            padding-left: 6px;
            padding-right: 6px;
        }
        .pt-owner-guide-btn-ghost:hover {
            color: #0f172a;
        }
        @media (max-width: 540px) {
            .pt-owner-guide-footer {
                flex-direction: column-reverse;
                align-items: stretch;
            }
            .pt-owner-guide-btn-ghost {
                margin-right: 0;
            }
        }
    </style>

    <div
        id="pt-owner-guide-overlay"
        class="pt-owner-guide-overlay"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pt-owner-guide-title"
    >
        <div class="pt-owner-guide-modal">
            <div class="pt-owner-guide-header">
                <div class="pt-owner-guide-title-wrap">
                    <span class="pt-owner-guide-kicker">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        Verified in System
                    </span>
                    <h3 id="pt-owner-guide-title" class="pt-owner-guide-title">
                        How to Enable "Message Place Owner"
                    </h3>
                </div>
                <button
                    type="button"
                    id="pt-owner-guide-close"
                    class="pt-owner-guide-close"
                    aria-label="Close guide"
                    title="Close"
                >
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <div class="pt-owner-guide-body">
                <p class="pt-owner-guide-intro">
                    Welcome! The <strong>Message Place Owner</strong> feature on our Business Maps lets customers chat directly with a place's owner in real time. To receive messages, your account needs to be recognized as <strong>Verified in System</strong> for your business.
                </p>

                <ol class="pt-owner-guide-steps">
                    <li class="pt-owner-guide-step">
                        <span class="pt-owner-guide-step-num">1</span>
                        <div class="pt-owner-guide-step-content">
                            <strong>Update Your Profile Information</strong>
                            <span>Go to your Profile Settings and enter your business name, phone number, website, or Google Place ID so it matches your listing on Google Maps.</span>
                        </div>
                    </li>
                    <li class="pt-owner-guide-step">
                        <span class="pt-owner-guide-step-num">2</span>
                        <div class="pt-owner-guide-step-content">
                            <strong>Link Your Place (Optional Alternatives)</strong>
                            <span>You can also create a Community Group with your exact business name, or upload photos/posts for your place on the Maps page.</span>
                        </div>
                    </li>
                    <li class="pt-owner-guide-step">
                        <span class="pt-owner-guide-step-num">3</span>
                        <div class="pt-owner-guide-step-content">
                            <strong>Get Verified &amp; Start Receiving Messages</strong>
                            <span>Once matched, your business will automatically show the <strong>Verified in System</strong> badge and customers can click <strong>Message Place Owner</strong> to contact you directly.</span>
                        </div>
                    </li>
                </ol>

                <p class="pt-owner-guide-note">
                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                    Not a business owner? You can still search any location on Maps and use <strong>Message Place Owner</strong> whenever a place displays the <strong>Verified in System</strong> badge.
                </p>
            </div>

            <div class="pt-owner-guide-footer">
                <button type="button" id="pt-owner-guide-dismiss" class="pt-owner-guide-btn pt-owner-guide-btn-ghost">
                    Got it
                </button>
                <a
                    href="<?php echo esc_url($maps_url); ?>"
                    id="pt-owner-guide-maps-link"
                    class="pt-owner-guide-btn pt-owner-guide-btn-secondary"
                >
                    <i class="fa-solid fa-map-location-dot" aria-hidden="true"></i>
                    Open Maps
                </a>
                <a
                    href="<?php echo esc_url($profile_edit_url); ?>"
                    id="pt-owner-guide-profile-link"
                    class="pt-owner-guide-btn pt-owner-guide-btn-primary"
                >
                    <i class="fa-solid fa-user-pen" aria-hidden="true"></i>
                    Update My Profile
                </a>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var overlay = document.getElementById("pt-owner-guide-overlay");
        if (!overlay) return;

        var storageKey = "pt_seen_owner_verify_guide_<?php echo intval($user_id); ?>";
        var forceShow = <?php echo $force_show ? 'true' : 'false'; ?>;

        if (!forceShow) {
            try {
                if (localStorage.getItem(storageKey) === "1") {
                    overlay.remove();
                    return;
                }
            } catch (e) {}
        }

        var dismissed = false;
        function markSeen() {
            if (dismissed) return;
            dismissed = true;

            try {
                localStorage.setItem(storageKey, "1");
            } catch (e) {}

            var body = new URLSearchParams();
            body.append("action", "pt_dismiss_owner_verify_guide");
            body.append("nonce", <?php echo wp_json_encode($nonce); ?>);

            if (navigator.sendBeacon) {
                navigator.sendBeacon(<?php echo wp_json_encode($ajax_url); ?>, body);
            } else {
                fetch(<?php echo wp_json_encode($ajax_url); ?>, {
                    method: "POST",
                    credentials: "same-origin",
                    keepalive: true,
                    body: body
                }).catch(function () {});
            }
        }

        function closeModal() {
            markSeen();
            overlay.classList.remove("is-open");
            setTimeout(function () {
                if (overlay && overlay.parentNode) {
                    overlay.parentNode.removeChild(overlay);
                }
            }, 240);
        }

        requestAnimationFrame(function () {
            overlay.classList.add("is-open");
        });

        var closeBtn = document.getElementById("pt-owner-guide-close");
        var dismissBtn = document.getElementById("pt-owner-guide-dismiss");
        var profileLink = document.getElementById("pt-owner-guide-profile-link");
        var mapsLink = document.getElementById("pt-owner-guide-maps-link");

        if (closeBtn) closeBtn.addEventListener("click", closeModal);
        if (dismissBtn) dismissBtn.addEventListener("click", closeModal);
        if (profileLink) profileLink.addEventListener("click", markSeen);
        if (mapsLink) mapsLink.addEventListener("click", markSeen);

        overlay.addEventListener("click", function (e) {
            if (e.target === overlay) {
                closeModal();
            }
        });

        document.addEventListener("keydown", function onKeyDown(e) {
            if (e.key === "Escape") {
                document.removeEventListener("keydown", onKeyDown);
                closeModal();
            }
        });
    })();
    </script>
    <?php
}
