<?php
// ============================================================
// Campus Copilot — reset_password.php (Part 5: Complete Reset)
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/migrations.php';

$rawToken = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$msg = '';
$msgError = '';
$validRow = null;

try {
    $pdo = db();
    run_portal_migrations($pdo);
    if ($rawToken !== '') {
        $hash = hash('sha256', $rawToken);
        $st = $pdo->prepare(
            "SELECT pr.*, u.email FROM password_resets pr
             INNER JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at >= NOW()
             LIMIT 1"
        );
        $st->execute([$hash]);
        $validRow = $st->fetch() ?: null;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_reset'])) {
        require_csrf();
        $newPass = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $pwErr = validate_strong_password($newPass);

        if (!$validRow) {
            $msgError = 'This password reset link is invalid or has expired.';
        } elseif ($pwErr !== '') {
            $msgError = $pwErr;
        } elseif ($newPass !== $confirm) {
            $msgError = 'Passwords do not match.';
        } else {
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                ->execute([password_hash($newPass, PASSWORD_BCRYPT), (int) $validRow['user_id']]);
            $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")
                ->execute([(int) $validRow['id']]);
            $validRow = null;
            $msg = 'Your password has been updated securely. You can now sign in with your new password.';
        }
    }
} catch (Throwable $e) {
    $msgError = 'Could not process password reset.';
}

$layout = 'public';
$robotsMeta = 'noindex, nofollow';
$pageTitle = 'Set New Password';
$active = '';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Account Recovery</span>
                <h1>Set a New Password</h1>
            </div>
            <?php if ($msg): ?>
                <div class="alert ok"><?php echo h($msg); ?></div>
                <a href="login.php" class="btn btn-full">Sign In Now</a>
            <?php elseif (!$validRow): ?>
                <div class="alert error"><?php echo h($msgError ?: 'This password reset link is invalid or has expired.'); ?></div>
                <a href="forgot_password.php" class="btn btn-full">Request a New Link</a>
            <?php else: ?>
                <?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>
                <form method="post" class="form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="token" value="<?php echo h($rawToken); ?>">
                    <label>New Strong Password (min 10 chars, upper, lower, number)
                        <input type="password" name="password" minlength="10" autocomplete="new-password" required>
                    </label>
                    <label>Confirm New Password
                        <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required>
                    </label>
                    <button type="submit" name="do_reset" class="btn btn-full">Update Password</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
