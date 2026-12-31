<?php
// ============================================================
// Campus Copilot — admin/login.php (Hidden Direct URL Only)
// No default password is shipped in SQL. If the seeded admin
// account has no password yet, displays a one-time setup form
// (CSRF-protected, min 8 chars) and disables setup forever once set.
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
$seedAdminEmail = '';

try {
    $pdo = db();
    $admRow = $pdo->query("SELECT id, email, password_hash FROM users WHERE role = 'admin' LIMIT 1")->fetch();
    if ($admRow && empty($admRow['password_hash'])) {
        $needsSetup = true;
        $seedAdminEmail = $admRow['email'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        if ($needsSetup && isset($_POST['setup_admin_pass'])) {
            $newPass = $_POST['password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            if (strlen($newPass) < 8) {
                $loginError = 'Administrator password must be at least 8 characters long.';
            } elseif ($newPass !== $confirm) {
                $loginError = 'Passwords do not match.';
            } else {
                $hash = password_hash($newPass, PASSWORD_BCRYPT);
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, (int) $admRow['id']]);
                $needsSetup = false;
                $email = $seedAdminEmail;
                $setupOk = 'Administrator password configured securely with bcrypt. Please sign in below.';
            }
        } elseif (!$needsSetup && isset($_POST['admin_login'])) {
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            if ($email === '' || $password === '') {
                $loginError = 'Please enter both your email address and password.';
            } else {
                $user = login_user($pdo, $email, $password);
                if ($user && ($user['role'] ?? 'student') === 'admin') {
                    header('Location: ../admin.php');
                    exit;
                }
                if ($user) {
                    logout_student();
                }
                $loginError = 'Invalid administrator credentials.';
            }
        }
    }
} catch (PDOException $e) {
    $loginError = 'Database error: ' . $e->getMessage();
}

$basePath = '../';
$layout = 'public';
$pageTitle = $needsSetup ? 'Administrator First-Time Setup' : 'Administrator Sign In';
$active = '';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Restricted Portal Access</span>
                <h1><?php echo $needsSetup ? 'Set Administrator Password' : 'Administrator Sign In'; ?></h1>
                <p><?php echo $needsSetup
                    ? 'No default password is shipped. Create a strong password once for ' . h($seedAdminEmail) . '.'
                    : 'Authorized Minhaj University Lahore portal administrators only.'; ?></p>
            </div>
            <?php if ($setupOk): ?><div class="alert ok"><?php echo h($setupOk); ?></div><?php endif; ?>
            <?php if ($loginError): ?><div class="alert error"><?php echo h($loginError); ?></div><?php endif; ?>

            <?php if ($needsSetup): ?>
                <form method="post" class="form">
                    <?php echo csrf_field(); ?>
                    <label>Administrator Email
                        <input type="email" value="<?php echo h($seedAdminEmail); ?>" disabled>
                    </label>
                    <label>New Password (minimum 8 characters)
                        <input type="password" name="password" minlength="8" autocomplete="new-password" required>
                    </label>
                    <label>Confirm Password
                        <input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                    </label>
                    <button type="submit" name="setup_admin_pass" class="btn btn-full">Save Administrator Password</button>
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
