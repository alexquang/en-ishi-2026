<?php
/**
 * WordPress Fatal Error Drop-in.
 * Redirects eligible frontend requests to /error/?code=500 or renders a matching standalone error card.
 */

$request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
$req_path    = trim((string) parse_url($request_uri, PHP_URL_PATH), '/');
$is_admin    = strpos($req_path, 'wp-admin') === 0 || strpos($req_path, 'wp-login.php') !== false;
$is_api      = (defined('DOING_AJAX') && DOING_AJAX) || (defined('REST_REQUEST') && REST_REQUEST) || (defined('DOING_CRON') && DOING_CRON);
$is_error    = ($req_path === 'error' || substr($req_path, -6) === '/error');

if (!$is_admin && !$is_api && !$is_error && !headers_sent()) {
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
    $target = $host !== '' ? $scheme . '://' . $host . '/error/?code=500' : '/error/?code=500';
    header('Location: ' . $target, true, 302);
    exit;
}

if (!headers_sent()) {
    header('HTTP/1.1 500 Internal Server Error', true, 500);
    header('Content-Type: text/html; charset=utf-8');
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>500 - Something Went Wrong</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            font-family: "Poppins", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background:
                radial-gradient(circle at 12% 10%, rgba(255, 152, 0, 0.10) 0%, transparent 40%),
                radial-gradient(circle at 88% 14%, rgba(10, 85, 212, 0.08) 0%, transparent 42%),
                linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
            color: #0f172a;
        }
        .card {
            width: 100%;
            max-width: 540px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 20px;
            padding: 44px 36px;
            text-align: center;
            box-shadow: 0 20px 50px rgba(15, 23, 42, 0.07);
        }
        .badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 999px;
            background: #fff7ed;
            border: 1px solid #fed7aa;
            color: #c2410c;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 14px;
        }
        .code {
            font-size: 64px;
            font-weight: 700;
            line-height: 1;
            margin: 0 0 10px;
            color: #012068;
        }
        h1 {
            font-size: 24px;
            font-weight: 600;
            margin: 0 0 12px;
        }
        p {
            font-size: 15px;
            line-height: 1.65;
            color: #6b7280;
            margin: 0 0 28px;
        }
        .btn {
            display: inline-block;
            padding: 12px 24px;
            border-radius: 12px;
            background: linear-gradient(135deg, #ff9800, #ff6d00);
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            box-shadow: 0 8px 20px rgba(255, 109, 0, 0.25);
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="badge">500 Server Error</div>
        <div class="code">500</div>
        <h1>Something Went Wrong</h1>
        <p>An unexpected error occurred on our server. Please return to the homepage and try again.</p>
        <a class="btn" href="/">Back to Home</a>
    </div>
</body>
</html>
