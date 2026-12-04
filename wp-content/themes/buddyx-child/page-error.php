<?php
/**
 * Template Name: Error Page
 * Description: Unified error page matching the En-ishi BuddyX Child layout.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

$raw_code = '';
if (isset($GLOBALS['enishi_error_code']) && $GLOBALS['enishi_error_code'] !== '') {
    $raw_code = (string) $GLOBALS['enishi_error_code'];
} elseif (isset($_GET['code'])) {
    $raw_code = sanitize_text_field(wp_unslash((string) $_GET['code']));
} elseif (is_404()) {
    $raw_code = '404';
} else {
    $http_code = http_response_code();
    $raw_code  = ($http_code && $http_code >= 400) ? (string) $http_code : '500';
}

$error_code = preg_replace('/[^0-9A-Za-z_-]/', '', $raw_code);
if ($error_code === '') {
    $error_code = 'ERROR';
}

$error_catalog = [
    '400' => [
        'badge'   => '400 Bad Request',
        'title'   => __('Invalid Request', 'buddyx-child'),
        'message' => __('The request could not be processed. Please check the URL or try again.', 'buddyx-child'),
    ],
    '401' => [
        'badge'   => '401 Unauthorized',
        'title'   => __('Authentication Required', 'buddyx-child'),
        'message' => __('Please sign in to access this page.', 'buddyx-child'),
    ],
    '403' => [
        'badge'   => '403 Forbidden',
        'title'   => __('Access Denied', 'buddyx-child'),
        'message' => __('You do not have permission to view this page or perform this action.', 'buddyx-child'),
    ],
    '404' => [
        'badge'   => '404 Not Found',
        'title'   => __('Page Not Found', 'buddyx-child'),
        'message' => __('The page you are looking for might have been moved, deleted, or does not exist.', 'buddyx-child'),
    ],
    '429' => [
        'badge'   => '429 Too Many Requests',
        'title'   => __('Slow Down', 'buddyx-child'),
        'message' => __('Too many requests were sent in a short time. Please wait a moment and try again.', 'buddyx-child'),
    ],
    '500' => [
        'badge'   => '500 Server Error',
        'title'   => __('Something Went Wrong', 'buddyx-child'),
        'message' => __('An unexpected error occurred on our server. Please try again in a few moments.', 'buddyx-child'),
    ],
    '502' => [
        'badge'   => '502 Bad Gateway',
        'title'   => __('Service Temporarily Unavailable', 'buddyx-child'),
        'message' => __('We received an invalid response from an upstream server. Please try again shortly.', 'buddyx-child'),
    ],
    '503' => [
        'badge'   => '503 Service Unavailable',
        'title'   => __('Temporarily Unavailable', 'buddyx-child'),
        'message' => __('The service is currently busy or undergoing maintenance. Please check back soon.', 'buddyx-child'),
    ],
    '504' => [
        'badge'   => '504 Gateway Timeout',
        'title'   => __('Request Timed Out', 'buddyx-child'),
        'message' => __('The server took too long to respond. Please refresh or try again later.', 'buddyx-child'),
    ],
];

$meta = $error_catalog[$error_code] ?? [
    'badge'   => ($error_code !== 'ERROR' ? 'Error ' . $error_code : 'Error'),
    'title'   => __('Unexpected Error', 'buddyx-child'),
    'message' => __('Something unexpected happened while loading this page. Please return home or try again.', 'buddyx-child'),
];

$home_url = home_url('/');
$maps_url = home_url('/maps/');

get_header();
?>

<style>
body.enishi-is-error-page #content,
body.enishi-is-error-page .site-content,
body.enishi-is-error-page .container,
body.page-template-page-error #content,
body.page-template-page-error .site-content,
body.page-template-page-error .container,
body.error404 #content,
body.error404 .site-content,
body.error404 .container {
    max-width: 100% !important;
    width: 100% !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
}

body.enishi-is-error-page .site-main,
body.page-template-page-error .site-main,
body.error404 .site-main {
    padding: 0 !important;
    margin: 0 !important;
    width: 100% !important;
    max-width: 100% !important;
}

.enishi-error-page {
    width: 100vw;
    margin-left: calc(50% - 50vw);
    margin-right: calc(50% - 50vw);
    min-height: calc(100vh - 160px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 48px 20px;
    box-sizing: border-box;
    background:
        radial-gradient(circle at 12% 10%, rgba(255, 152, 0, 0.10) 0%, transparent 40%),
        radial-gradient(circle at 88% 14%, rgba(10, 85, 212, 0.08) 0%, transparent 42%),
        linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
    font-family: "Poppins", sans-serif;
}

.enishi-error-card {
    width: 100%;
    max-width: 560px;
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 20px;
    padding: 44px 36px;
    text-align: center;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.07);
    box-sizing: border-box;
}

.enishi-error-icon {
    width: 72px;
    height: 72px;
    margin: 0 auto 20px;
    border-radius: 18px;
    background: linear-gradient(135deg, rgba(255, 152, 0, 0.14), rgba(255, 109, 0, 0.08));
    border: 1px solid rgba(255, 109, 0, 0.22);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #ff6d00;
}

.enishi-error-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 999px;
    background: #fff7ed;
    border: 1px solid #fed7aa;
    color: #c2410c;
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.02em;
    margin-bottom: 16px;
}

.enishi-error-code {
    font-size: clamp(48px, 8vw, 72px);
    font-weight: 700;
    line-height: 1;
    margin: 0 0 10px;
    background: linear-gradient(135deg, #012068 0%, #0a55d4 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.enishi-error-title {
    font-size: 24px;
    font-weight: 600;
    color: #0f172a;
    margin: 0 0 12px;
    line-height: 1.3;
}

.enishi-error-message {
    font-size: 15px;
    line-height: 1.65;
    color: #6b7280;
    margin: 0 0 28px;
}

.enishi-error-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    justify-content: center;
}

.enishi-error-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 12px 24px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none !important;
    cursor: pointer;
    border: 1px solid transparent;
    transition: transform 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease;
    font-family: "Poppins", sans-serif;
}

.enishi-error-btn--primary {
    background: linear-gradient(135deg, #ff9800, #ff6d00);
    color: #ffffff !important;
    box-shadow: 0 8px 20px rgba(255, 109, 0, 0.25);
}

.enishi-error-btn--primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 12px 24px rgba(255, 109, 0, 0.32);
    color: #ffffff !important;
}

.enishi-error-btn--secondary {
    background: #f8fafc;
    border-color: #e2e8f0;
    color: #1e293b !important;
}

.enishi-error-btn--secondary:hover {
    background: #f1f5f9;
    transform: translateY(-1px);
    color: #0f172a !important;
}

@media (max-width: 600px) {
    .enishi-error-card {
        padding: 32px 22px;
        border-radius: 16px;
    }

    .enishi-error-title {
        font-size: 20px;
    }

    .enishi-error-actions {
        flex-direction: column;
    }

    .enishi-error-btn {
        width: 100%;
    }
}
</style>

<main id="primary" class="site-main">
    <section class="enishi-error-page" aria-labelledby="enishi-error-heading">
        <div class="enishi-error-card">
            <div class="enishi-error-icon" aria-hidden="true">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
            </div>

            <div class="enishi-error-badge">
                <?php echo esc_html($meta['badge']); ?>
            </div>

            <div class="enishi-error-code">
                <?php echo esc_html($error_code); ?>
            </div>

            <h1 id="enishi-error-heading" class="enishi-error-title">
                <?php echo esc_html($meta['title']); ?>
            </h1>

            <p class="enishi-error-message">
                <?php echo esc_html($meta['message']); ?>
            </p>

            <div class="enishi-error-actions">
                <a href="<?php echo esc_url($home_url); ?>" class="enishi-error-btn enishi-error-btn--primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                    <?php esc_html_e('Back to Home', 'buddyx-child'); ?>
                </a>

                <button type="button" class="enishi-error-btn enishi-error-btn--secondary" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '<?php echo esc_js($maps_url); ?>'; }">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    <?php esc_html_e('Go Back', 'buddyx-child'); ?>
                </button>
            </div>
        </div>
    </section>
</main><!-- #primary -->

<?php
get_footer();
