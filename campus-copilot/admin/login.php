<?php
// ============================================================
// Campus Copilot — admin/login.php (Hidden Direct URL Only)
// Security hardened:
//  - Once an admin password exists, first-time setup is permanently
//    disabled and cannot be reopened.
//  - If setup is still needed, requires ADMIN_SETUP_TOKEN from server
//    environment variables (never a public open setup form).
//  - Strong password policy (10+ chars, upper, lower, number).
//  - Rate limiting / lockout (5 failed attempts -> 15 min lockout).
//  - Full admin audit logging in admin_audit_log.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';

if (is_admin()) {
    header('Location: ../admin.php');
    exit;
}

$loginError = '';
$setupOk = '';
$email = '';
$needsSetup = false;
$setupTokenConfigured = (ADMIN_SETUP_TOKEN !== '');
$seedAdminEmail = '';

try {
    $pdo = db();
    ensure_auth_security_tables($pdo);

    $admRow = $pdo->query("SELECT id, email, password_hash FROM users WHERE role = 'admin' LIMIT 1")->fetch();
    if ($admRow && empty($admRow['password_hash'])) {
        $needsSetup = true;
        $seedAdminEmail = $admRow['email'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        if (isset($_POST['setup_admin_pass'])) {
            if (!$needsSetup) {
                log_admin_audit($pdo, null, $seedAdminEmail, 'setup_blocked_already_done', 'Attempted setup after admin password already existed.');
                header('Location: login.php');
                exit;
            }
            $limit = check_login_rate_limit($pdo, $seedAdminEmail, 'admin_setup', 5, 15);
            if ($limit['blocked']) {
                $loginError = 'Too many setup attempts. Please wait ' . $limit['wait_minutes'] . ' minutes.';
                log_admin_audit($pdo, (int) $admRow['id'], $seedAdminEmail, 'setup_rate_limited', 'Rate limit triggered on admin setup.');
            } elseif (!$setupTokenConfigured) {
                $loginError = 'Administrator setup is locked. Set ADMIN_SETUP_TOKEN in server environment variables to initialize.';
                log_admin_audit($pdo, (int) $admRow['id'], $seedAdminEmail, 'setup_blocked_no_token', 'ADMIN_SETUP_TOKEN not configured.');
            } else {
                $submittedToken = trim((string) ($_POST['setup_token'] ?? ''));
                $newPass = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['confirm_password'] ?? '');
                $pwError = validate_strong_password($newPass);

                if ($submittedToken === '' || !hash_equals(ADMIN_SETUP_TOKEN, $submittedToken)) {
                    record_auth_attempt($pdo, $seedAdminEmail, false, 'admin_setup');
                    log_admin_audit($pdo, (int) $admRow['id'], $seedAdminEmail, 'setup_invalid_token', 'Invalid setup token provided.');
                    $loginError = 'Invalid setup token. Check ADMIN_SETUP_TOKEN in your environment variables.';
                } elseif ($pwError !== '') {
                    $loginError = $pwError;
                } elseif ($newPass !== $confirm) {
                    $loginError = 'Passwords do not match.';
                } else {
                    $hash = password_hash($newPass, PASSWORD_BCRYPT);
                    $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND (password_hash IS NULL OR password_hash = '')")
                        ->execute([$hash, (int) $admRow['id']]);
                    record_auth_attempt($pdo, $seedAdminEmail, true, 'admin_setup');
                    log_admin_audit($pdo, (int) $admRow['id'], $seedAdminEmail, 'admin_setup_completed', 'Administrator password initialized; setup permanently disabled.');
                    $needsSetup = false;
                    $email = $seedAdminEmail;
                    $setupOk = 'Administrator password configured securely with bcrypt. First-time setup is now permanently disabled. Please sign in below.';
                }
            }
        } elseif (!$needsSetup && isset($_POST['admin_login'])) {
            $email = trim((string) ($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $limit = check_login_rate_limit($pdo, $email, 'admin', 5, 15);
            if ($limit['blocked']) {
                $loginError = 'Too many failed administrator login attempts. Please wait ' . $limit['wait_minutes'] . ' minutes before trying again.';
                log_admin_audit($pdo, null, $email, 'admin_login_locked', 'Rate limit lockout active.');
            } elseif ($email === '' || $password === '') {
                $loginError = 'Please enter both your email address and password.';
            } else {
                $user = login_user($pdo, $email, $password);
                if ($user && ($user['role'] ?? 'student') === 'admin') {
                    record_auth_attempt($pdo, $email, true, 'admin');
                    log_admin_audit($pdo, (int) $user['id'], $email, 'admin_login_success', 'Signed in to Admin Panel.');
                    header('Location: ../admin.php');
                    exit;
                }
                if ($user) {
                    logout_student();
                }
                record_auth_attempt($pdo, $email, false, 'admin');
                log_admin_audit($pdo, null, $email, 'admin_login_failed', 'Invalid administrator credentials.');
                $loginError = 'Invalid administrator credentials.';
            }
        }
    }
} catch (PDOException $e) {
    $loginError = 'Database connection error. Please verify database configuration.';
}

$basePath = '../';
$layout = 'public';
$robotsMeta = 'noindex, nofollow';
$pageTitle = $needsSetup ? 'Administrator Initialization' : 'Administrator Sign In';
$active = '';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Restricted Portal Access</span>
                <h1><?php echo $needsSetup ? 'Protected Admin Setup' : 'Administrator Sign In'; ?></h1>
                <p><?php echo $needsSetup
                    ? 'First-time setup requires your server ADMIN_SETUP_TOKEN. Once set, setup is permanently disabled.'
                    : 'Authorized Minhaj University Lahore portal administrators only.'; ?></p>
            </div>
            <?php if ($setupOk): ?><div class="alert ok"><?php echo h($setupOk); ?></div><?php endif; ?>
            <?php if ($loginError): ?><div class="alert error"><?php echo h($loginError); ?></div><?php endif; ?>

            <?php if ($needsSetup && !$setupTokenConfigured): ?>
                <div class="alert warn">
                    <strong>Public setup is disabled.</strong> To initialize the administrator password, add <code>ADMIN_SETUP_TOKEN</code> in your server environment variables, redeploy, and return to this page.
                </div>
            <?php elseif ($needsSetup): ?>
                <form method="post" class="form">
                    <?php echo csrf_field(); ?>
                    <label>Administrator Email
                        <input type="email" value="<?php echo h($seedAdminEmail); ?>" disabled>
                    </label>
                    <label>One-Time Setup Token (from <code>ADMIN_SETUP_TOKEN</code>)
                        <input type="password" name="setup_token" autocomplete="off" required>
                    </label>
                    <label>New Strong Password (min 10 chars, upper, lower, number)
                        <input type="password" name="password" minlength="10" autocomplete="new-password" required>
                    </label>
                    <label>Confirm Password
                        <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required>
                    </label>
                    <button type="submit" name="setup_admin_pass" class="btn btn-full">Initialize Administrator Password</button>
                </form>
            <?php else: ?>
                <form method="post" class="form">
                    <?php echo csrf_field(); ?>
                    <label>Administrator Email
                        <input type="email" name="email" value="<?php echo h($email); ?>" placeholder="2024s-mulbscs-050@mul.edu.pk" autocomplete="email" required>
                    </label>
                    <label>Password
                        <input type="password" name="password" autocomplete="current-password" required>
                    </label>
                    <button type="submit" name="admin_login" class="btn btn-full">Sign In to Admin Panel</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
