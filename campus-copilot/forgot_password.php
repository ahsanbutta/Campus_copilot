<?php
// ============================================================
// Campus Copilot — forgot_password.php (Part 5: Password Reset)
// Sends a 1-hour single-use reset link via configured SMTP.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/migrations.php';
require_once __DIR__ . '/includes/mailer.php';

$msg = '';
$msgError = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_reset'])) {
    require_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msgError = 'Please enter a valid email address.';
    } elseif (SMTP_HOST === '' || SMTP_USER === '' || SMTP_PASS === '') {
        $msgError = 'Email delivery (SMTP) is not configured on this server yet. Please contact your administrator.';
    } else {
        try {
            $pdo = db();
            run_portal_migrations($pdo);
            $st = $pdo->prepare("SELECT id, name, email FROM users WHERE email = ? AND role <> 'admin' LIMIT 1");
            $st->execute([$email]);
            $u = $st->fetch();
            if ($u) {
                $rawToken = bin2hex(random_bytes(24));
                $tokenHash = hash('sha256', $rawToken);
                $expires = date('Y-m-d H:i:s', time() + 3600);
                $pdo->prepare("INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)")
                    ->execute([(int) $u['id'], $tokenHash, $expires]);
                $link = site_base_url() . '/reset_password.php?token=' . urlencode($rawToken);
                sendPortalEmail(
                    $pdo,
                    (int) $u['id'],
                    $u['email'],
                    'Campus Copilot — Password Reset Link',
                    "Hello {$u['name']},\n\nWe received a request to reset your Campus Copilot password.\nOpen the link below within 1 hour to set a new password:\n{$link}\n\nIf you did not request this, you can safely ignore this email.",
                    'password_reset'
                );
            }
            // Always return generic message to prevent account enumeration
            $msg = 'If an account matches that email, a password reset link has been sent (valid for 1 hour).';
        } catch (Throwable $e) {
            $msgError = 'Unable to process password reset request right now.';
        }
    }
}

$layout = 'public';
$robotsMeta = 'noindex, nofollow';
$pageTitle = 'Forgot Password';
$active = '';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Account Recovery</span>
                <h1>Reset Your Password</h1>
                <p>Enter your registered university email address and we will send a 1-hour reset link.</p>
            </div>
            <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
            <?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>University Email
                    <input type="email" name="email" value="<?php echo h($email); ?>" autocomplete="email" required>
                </label>
                <button type="submit" name="request_reset" class="btn btn-full">Send Reset Link</button>
            </form>
            <p class="auth-foot"><a href="login.php">&larr; Back to Sign In</a></p>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
