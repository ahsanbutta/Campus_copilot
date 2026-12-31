<?php
// ============================================================
// Campus Copilot — login.php (Public Auth Page)
// Email + password login (bcrypt verified).
// Student -> dashboard.php | Admin -> admin.php
// ============================================================
require_once __DIR__ . '/includes/auth.php';

if ($u = current_user()) {
    header('Location: ' . (($u['role'] ?? 'student') === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$msgError = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    require_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($email === '' || $password === '') {
        $msgError = 'Please enter both your email address and password.';
    } else {
        try {
            $pdo = db();
            $user = login_user($pdo, $email, $password);
            if ($user) {
                header('Location: ' . (($user['role'] ?? 'student') === 'admin' ? 'admin.php' : 'dashboard.php'));
                exit;
            }
            $msgError = 'Invalid email or password. Please check your credentials or register for an account.';
        } catch (PDOException $e) {
            $msgError = 'Database error: ' . $e->getMessage();
        }
    }
}

$layout = 'public';
$pageTitle = 'Sign In';
$active = 'login';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Minhaj University Lahore</span>
                <h1>Student Sign In</h1>
                <p>Sign in with your university email and password to access your portal workspace.</p>
            </div>
            <?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>University Email
                    <input type="email" name="email" value="<?php echo h($email); ?>" placeholder="2024s-mulbscs-050@mul.edu.pk" autocomplete="email" required>
                </label>
                <label>Password
                    <input type="password" name="password" autocomplete="current-password" required>
                </label>
                <button type="submit" name="login" class="btn btn-full">Sign In</button>
            </form>
            <p class="auth-foot">New to Campus Copilot? <a href="register.php">Create a student account &rarr;</a></p>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
