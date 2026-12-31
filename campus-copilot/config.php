<?php
// ============================================================
// Campus Copilot — config.php
// Loads secrets from a .env file OUTSIDE the public webroot
// (e.g., ../.env or C:\xampp\campus-copilot.env) so API keys
// and SMTP credentials are never exposed in public PHP files.
// ============================================================
date_default_timezone_set('Asia/Karachi');

if (!function_exists('load_portal_env')) {
    function load_portal_env()
    {
        static $loaded = false;
        if ($loaded) return;
        $loaded = true;

        $candidates = [
            dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env',
            dirname(__DIR__) . DIRECTORY_SEPARATOR . 'campus-copilot.env',
            dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'campus-copilot.env',
        ];
        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                if (!is_array($lines)) continue;
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
                    [$k, $v] = explode('=', $line, 2);
                    $k = trim($k);
                    $v = trim($v);
                    if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
                        $v = substr($v, 1, -1);
                    }
                    if ($k !== '' && getenv($k) === false) {
                        putenv("{$k}={$v}");
                        $_ENV[$k] = $v;
                    }
                }
                break;
            }
        }
    }
}

if (!function_exists('env_val')) {
    function env_val($key, $default = '')
    {
        $val = getenv($key);
        if ($val === false || $val === '') {
            $val = $_ENV[$key] ?? $_SERVER[$key] ?? '';
        }
        if ($val === false || $val === '' || $val === null) {
            return $default;
        }
        return (string) $val;
    }
}

load_portal_env();

// Support standard DB_* env vars, Railway MYSQL* env vars, or MYSQL_URL / DATABASE_URL
$__dbUrl = env_val('MYSQL_URL', env_val('DATABASE_URL', ''));
$__parsedUrl = ($__dbUrl !== '') ? parse_url($__dbUrl) : false;

define('DB_HOST', env_val('DB_HOST', env_val('MYSQLHOST', is_array($__parsedUrl) && !empty($__parsedUrl['host']) ? $__parsedUrl['host'] : 'localhost')));
define('DB_PORT', (int) env_val('DB_PORT', env_val('MYSQLPORT', is_array($__parsedUrl) && !empty($__parsedUrl['port']) ? (string) $__parsedUrl['port'] : '3306')));
define('DB_NAME', env_val('DB_NAME', env_val('MYSQLDATABASE', is_array($__parsedUrl) && !empty($__parsedUrl['path']) ? ltrim($__parsedUrl['path'], '/') : 'campus_copilot')));
define('DB_USER', env_val('DB_USER', env_val('MYSQLUSER', is_array($__parsedUrl) && isset($__parsedUrl['user']) ? rawurldecode($__parsedUrl['user']) : 'root')));
define('DB_PASS', env_val('DB_PASS', env_val('MYSQLPASSWORD', is_array($__parsedUrl) && isset($__parsedUrl['pass']) ? rawurldecode($__parsedUrl['pass']) : '')));
define('DB_CHARSET', 'utf8mb4');
define('DB_SSL', env_val('DB_SSL', DB_PORT === 4000 ? '1' : '0') === '1');
define('CRON_SECRET', env_val('CRON_SECRET', ''));

// SMTP settings (loaded from external .env — never hardcode secrets here)
define('SMTP_HOST', env_val('SMTP_HOST', ''));
define('SMTP_PORT', (int) env_val('SMTP_PORT', '587'));
define('SMTP_SECURE', env_val('SMTP_SECURE', 'tls'));
define('SMTP_USER', env_val('SMTP_USER', ''));
define('SMTP_PASS', env_val('SMTP_PASS', ''));
define('MAIL_FROM_EMAIL', env_val('MAIL_FROM_EMAIL', 'noreply@campus-copilot.local'));
define('MAIL_FROM_NAME', env_val('MAIL_FROM_NAME', 'Campus Copilot — Minhaj University Lahore'));

// Server-side-only API secrets (loaded from external .env or host env vars)
define('OPENAI_API_KEY', env_val('OPENAI_API_KEY', ''));
define('AI_API_KEY', env_val('AI_API_KEY', OPENAI_API_KEY));
define('AI_MODEL', env_val('AI_MODEL', 'gpt-4o-mini'));
define('AI_BASE_URL', rtrim(env_val('AI_BASE_URL', 'https://api.openai.com/v1'), '/'));

define('WHATSAPP_TOKEN', env_val('WHATSAPP_API_TOKEN', env_val('WHATSAPP_TOKEN', '')));
define('WHATSAPP_PHONE_ID', env_val('WHATSAPP_PHONE_NUMBER_ID', env_val('WHATSAPP_PHONE_ID', '')));
define('WHATSAPP_VERIFY_TOKEN', env_val('WHATSAPP_VERIFY_TOKEN', ''));
define('WHATSAPP_APP_SECRET', env_val('WHATSAPP_APP_SECRET', ''));
define('WHATSAPP_TEMPLATE_LECTURE', env_val('WHATSAPP_TEMPLATE_LECTURE', 'campus_lecture_reminder'));
define('WHATSAPP_TEMPLATE_ALERT', env_val('WHATSAPP_TEMPLATE_ALERT', 'campus_general_alert'));

define('ADMIN_SETUP_TOKEN', env_val('ADMIN_SETUP_TOKEN', ''));
define('VAPID_PUBLIC_KEY', env_val('VAPID_PUBLIC_KEY', ''));
define('VAPID_PRIVATE_KEY', env_val('VAPID_PRIVATE_KEY', ''));
define('VAPID_SUBJECT', env_val('VAPID_SUBJECT', 'mailto:' . MAIL_FROM_EMAIL));
define('GOOGLE_SITE_VERIFICATION', env_val('GOOGLE_SITE_VERIFICATION', ''));

define('SITE_TITLE', 'Campus Copilot — Minhaj University Lahore');
define('APP_URL', rtrim(env_val('APP_URL', env_val('SITE_URL', '')), '/'));
define('SITE_URL', APP_URL);

function site_base_url($basePath = '')
{
    if (APP_URL !== '') {
        return APP_URL;
    }
    $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $scheme = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if ($basePath === '../') {
        $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptDir)), '/');
    }
    return $scheme . '://' . $host . ($scriptDir !== '' ? $scriptDir : '');
}

function public_url($slug = '', $basePath = '')
{
    $slug = ltrim((string) $slug, '/');
    if ($slug === '' || $slug === 'index.php') {
        return $basePath === '' ? './' : $basePath;
    }
    return $basePath . $slug;
}

require_once __DIR__ . '/includes/security.php';
apply_security_headers();

/**
 * Singleton PDO connection.
 */
function db()
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
        if (DB_SSL && defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $caCandidates = [
                env_val('DB_SSL_CA', ''),
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/pki/tls/certs/ca-bundle.crt',
                '/etc/ssl/certs/ca-bundle.crt',
                '/etc/ssl/cert.pem',
            ];
            foreach ($caCandidates as $caPath) {
                if ($caPath !== '' && is_file($caPath) && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
                    break;
                }
            }
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        // Keep MySQL NOW()/CURDATE() synchronized with PHP Asia/Karachi (+05:00)
        try {
            $pdo->exec("SET time_zone = '+05:00'");
        } catch (Throwable $tzErr) {
            // Ignore if managed DB restricts session time_zone
        }
    }
    return $pdo;
}

/**
 * HTML output escaping helper.
 */
function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}
