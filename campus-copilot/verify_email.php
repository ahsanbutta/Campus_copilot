<?php
// ============================================================
// Campus Copilot — verify_email.php (Part 5: Email Verification)
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/migrations.php';

$token = trim((string) ($_GET['token'] ?? ''));
$ok = false;
$msg = 'Invalid or expired verification link.';

if ($token !== '' && strlen($token) >= 24) {
    try {
        $pdo = db();
        run_portal_migrations($pdo);
        $st = $pdo->prepare("SELECT id, email FROM users WHERE email_verify_token = ? LIMIT 1");
        $st->execute([$token]);
        $u = $st->fetch();
        if ($u) {
            $pdo->prepare("UPDATE users SET email_verified_at = NOW(), email_verify_token = NULL WHERE id = ?")
                ->execute([(int) $u['id']]);
            $ok = true;
            $msg = 'Your email address (' . $u['email'] . ') has been verified. You can now sign in and receive automated email alerts.';
        }
    } catch (Throwable $e) {
        $msg = 'Could not verify email right now. Please try again.';
    }
}

$layout = 'public';
$robotsMeta = 'noindex, nofollow';
$pageTitle = 'Email Verification';
$active = '';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Account Security</span>
                <h1><?php echo $ok ? 'Email Verified' : 'Verification Issue'; ?></h1>
            </div>
            <div class="alert <?php echo $ok ? 'ok' : 'error'; ?>"><?php echo h($msg); ?></div>
            <a href="login.php" class="btn btn-full">Continue to Sign In</a>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
