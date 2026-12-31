<?php
// ============================================================
// Campus Copilot — api/index.php (Vercel Single-Function Router)
// Routes all HTTP requests into campus-copilot/ using 1 Vercel
// Serverless Function (stays well under Vercel Hobby's 12-fn limit).
// ============================================================

$appRoot = realpath(__DIR__ . '/../campus-copilot');
if ($appRoot === false) {
    http_response_code(500);
    exit('Application directory not found.');
}

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uriPath = rawurldecode((string) $uriPath);
$relPath = ltrim($uriPath, '/');

// Default homepage
if ($relPath === '') {
    $relPath = 'index.php';
}

// Clean public URLs (mirrors .htaccess)
if (in_array($relPath, ['features', 'about', 'faq', 'contact'], true)) {
    $relPath .= '.php';
}

// Clean scheduler routes (avoids /api/*.php edge blocks on Vercel)
if ($relPath === 'scheduler') {
    $relPath = 'api/cron_trigger.php';
} elseif ($relPath === 'db-init') {
    $_GET['init'] = '1';
    $relPath = 'api/cron_trigger.php';
}

// Block sensitive files and internal directories (mirrors .htaccess)
if (
    preg_match('#^(includes|cron)(/|$)#i', $relPath) ||
    preg_match('#(^|/)(\.env|\.htaccess)#i', $relPath) ||
    preg_match('#\.(sql|md|env|log)$#i', $relPath)
) {
    http_response_code(403);
    exit('Forbidden');
}

// Handle directory index (e.g., /admin -> /admin/index.php)
$candidate = $appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
if (is_dir($candidate)) {
    $relPath = rtrim($relPath, '/') . '/index.php';
    $candidate = $appRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
}

$realTarget = realpath($candidate);
if ($realTarget === false || strpos($realTarget, $appRoot) !== 0 || !is_file($realTarget)) {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

$ext = strtolower(pathinfo($realTarget, PATHINFO_EXTENSION));

// Serve static assets with proper MIME types and cache headers
if ($ext !== 'php') {
    $mimeTypes = [
        'css'  => 'text/css; charset=utf-8',
        'js'   => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'svg'  => 'image/svg+xml',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico'  => 'image/x-icon',
        'wav'  => 'audio/wav',
        'mp3'  => 'audio/mpeg',
        'xml'  => 'application/xml; charset=utf-8',
        'txt'  => 'text/plain; charset=utf-8',
        'pdf'  => 'application/pdf',
    ];
    header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
    if (in_array($ext, ['css', 'js', 'png', 'svg', 'jpg', 'jpeg', 'webp', 'wav', 'ico'], true)) {
        header('Cache-Control: public, max-age=2592000');
    }
    readfile($realTarget);
    exit;
}

// Execute PHP page with identical working directory and SCRIPT_NAME as Apache
$_SERVER['SCRIPT_FILENAME'] = $realTarget;
$_SERVER['SCRIPT_NAME'] = '/' . ltrim($relPath, '/');
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];

chdir(dirname($realTarget));
require $realTarget;
