<?php
// ============================================================
// Campus Copilot — includes/auth.php
// Unified authentication, role-based sessions, rate limiting,
// strong password policy, and admin audit logging.
// ============================================================
require_once __DIR__ . '/../config.php';

// Lazy session start: skip DB session ONLY on anonymous GET requests to cacheable
// static/read-only public pages (so Vercel Edge CDN caches them). Always start
// session BEFORE HTML output on auth/form pages (login, register, contact, admin, etc.)
// so CSRF cookies are sent properly.
$__scriptBase = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$__cacheablePublic = in_array($__scriptBase, ['index.php', 'features.php', 'about.php', 'faq.php', 'articles.php', 'article.php', 'sitemap.php', 'robots.php'], true);
if (
    php_sapi_name() !== 'cli' &&
    (!$__cacheablePublic || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || !empty($_COOKIE[session_name()]))
) {
    start_secure_session();
}

/** Client IP address (proxy-aware for Vercel / reverse proxies). */
function client_ip()
{
    $fwd = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($fwd !== '') {
        $parts = explode(',', $fwd);
        return substr(trim($parts[0]), 0, 64);
    }
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 64);
}

/** Logged-in user (array with id, name, roll_no, email, role) or null. */
function current_user()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }
    return $_SESSION['student'] ?? null;
}

/** Logged-in user id or null. */
function current_user_id()
{
    $u = current_user();
    return $u ? (int) $u['id'] : null;
}

/** True if logged-in user has admin role. */
function is_admin()
{
    $u = current_user();
    return $u !== null && ($u['role'] ?? 'student') === 'admin';
}

/** True if logged-in user is admin or verified class representative (CR). */
function is_admin_or_cr()
{
    $u = current_user();
    return $u !== null && in_array($u['role'] ?? 'student', ['admin', 'cr'], true);
}

/** Require any logged-in user; otherwise redirect to login.php. */
function require_login($basePath = '')
{
    start_secure_session();
    if (!current_user()) {
        header('Location: ' . $basePath . 'login.php');
        exit;
    }
}

/** Require an authenticated admin user; otherwise redirect to hidden admin/login.php. */
function require_admin($basePath = '')
{
    start_secure_session();
    if (!is_admin()) {
        header('Location: ' . $basePath . 'admin/login.php');
        exit;
    }
}

/** Validate strong password policy (min 10 chars, upper, lower, digit). */
function validate_strong_password($password)
{
    $password = (string) $password;
    if (strlen($password) < 10) {
        return 'Password must be at least 10 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one uppercase letter, one lowercase letter, and one number.';
    }
    return '';
}

/** Ensure auth_attempts table exists without breaking legacy DBs. */
function ensure_auth_security_tables(PDO $pdo)
{
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        require_once __DIR__ . '/migrations.php';
        run_portal_migrations($pdo);
    } catch (Throwable $e) {
        // Ignore if DB is read-only; caller handles gracefully
    }
}

/**
 * Check login rate limit (max 5 failed attempts in 15 minutes per email or IP).
 * @return array ['blocked' => bool, 'wait_minutes' => int]
 */
function check_login_rate_limit(PDO $pdo, $email, $scope = 'student', $maxAttempts = 5, $windowMinutes = 15)
{
    try {
        ensure_auth_security_tables($pdo);
        $ip = client_ip();
        $email = strtolower(trim((string) $email));
        $since = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));

        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM auth_attempts
             WHERE scope = ? AND succeeded = 0 AND created_at >= ?
               AND (ip_address = ? OR (email <> '' AND email = ?))"
        );
        $st->execute([$scope, $since, $ip, $email]);
        $fails = (int) $st->fetchColumn();
        if ($fails >= $maxAttempts) {
            return ['blocked' => true, 'wait_minutes' => $windowMinutes];
        }
    } catch (Throwable $e) {
        // Do not block valid login if audit table check fails
    }
    return ['blocked' => false, 'wait_minutes' => 0];
}

/** Record a login attempt (success or failure). */
function record_auth_attempt(PDO $pdo, $email, $succeeded, $scope = 'student')
{
    try {
        ensure_auth_security_tables($pdo);
        $st = $pdo->prepare(
            "INSERT INTO auth_attempts (scope, email, ip_address, succeeded) VALUES (?, ?, ?, ?)"
        );
        $st->execute([$scope, strtolower(trim((string) $email)), client_ip(), $succeeded ? 1 : 0]);
    } catch (Throwable $e) {
        // Silent fail on logging
    }
}

/** Record an entry in admin_audit_log. */
function log_admin_audit(PDO $pdo, $adminId, $email, $action, $details = '')
{
    try {
        ensure_auth_security_tables($pdo);
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $st = $pdo->prepare(
            "INSERT INTO admin_audit_log (admin_id, email, action, details, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $st->execute([
            $adminId !== null ? (int) $adminId : null,
            strtolower(trim((string) $email)),
            substr((string) $action, 0, 80),
            (string) $details,
            client_ip(),
            $ua,
        ]);
    } catch (Throwable $e) {
        // Silent fail on logging
    }
}

/**
 * Authenticate by email + password (bcrypt).
 * @return array|null  user session array, or null on invalid credentials
 */
function login_user($pdo, $email, $password)
{
    start_secure_session();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([trim((string) $email)]);
    $u = $stmt->fetch();
    if (!$u || empty($u['password_hash']) || !password_verify((string) $password, $u['password_hash'])) {
        return null;
    }
    session_regenerate_id(true);
    $_SESSION['student'] = [
        'id' => (int) $u['id'],
        'name' => $u['name'],
        'roll_no' => $u['roll_no'],
        'email' => $u['email'],
        'role' => in_array($u['role'] ?? 'student', ['admin', 'cr', 'student'], true) ? $u['role'] : 'student',
        'section_id' => isset($u['section_id']) ? ($u['section_id'] !== null ? (int) $u['section_id'] : null) : null,
    ];
    $_SESSION['last_activity'] = time();
    return $_SESSION['student'];
}

/** Backwards-compatible alias for login_user(). */
function login_student($pdo, $email, $password)
{
    return login_user($pdo, $email, $password);
}

/** Log out current user cleanly. */
function logout_student()
{
    unset($_SESSION['student'], $_SESSION['admin'], $_SESSION['last_activity']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}
