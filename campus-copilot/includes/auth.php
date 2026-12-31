<?php
// ============================================================
// Campus Copilot — includes/auth.php
// Unified authentication & role-based session helper.
// Passwords are stored with bcrypt (password_hash / password_verify).
// Roles: 'student' (default) and 'admin'.
// ============================================================
require_once __DIR__ . '/../config.php';

start_secure_session();

/** Logged-in user (array with id, name, roll_no, email, role) or null. */
function current_user()
{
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

/** Require any logged-in user; otherwise redirect to login.php. */
function require_login($basePath = '')
{
    if (!current_user()) {
        header('Location: ' . $basePath . 'login.php');
        exit;
    }
}

/** Require an authenticated admin user; otherwise redirect to hidden admin/login.php. */
function require_admin($basePath = '')
{
    if (!is_admin()) {
        header('Location: ' . $basePath . 'admin/login.php');
        exit;
    }
}

/**
 * Authenticate by email + password (bcrypt).
 * @return array|null  user session array, or null on invalid credentials
 */
function login_user($pdo, $email, $password)
{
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
        'role' => ($u['role'] ?? 'student') === 'admin' ? 'admin' : 'student',
    ];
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
    unset($_SESSION['student'], $_SESSION['admin']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}
