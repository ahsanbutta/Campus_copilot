<?php
// ============================================================
// Campus Copilot — register.php (Public Auth Page)
// Student registration: name, roll_no, email, password (bcrypt).
// ============================================================
require_once __DIR__ . '/includes/auth.php';

if ($u = current_user()) {
    header('Location: ' . (($u['role'] ?? 'student') === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$msgError = '';
$name = '';
$rollNo = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    require_csrf();
    $name = trim($_POST['name'] ?? '');
    $rollNo = trim($_POST['roll_no'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '' || $rollNo === '' || $email === '' || $password === '') {
        $msgError = 'Please complete all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msgError = 'Please enter a valid university email address.';
    } elseif (strlen($password) < 6) {
        $msgError = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $msgError = 'Passwords do not match. Please re-enter them.';
    } else {
        try {
            $pdo = db();
            $chk = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
            $chk->execute([$email]);
            $existing = $chk->fetch();
            $hash = password_hash($password, PASSWORD_BCRYPT);

            if ($existing && !empty($existing['password_hash'])) {
                $msgError = 'An account with this email already exists. Please sign in instead.';
            } elseif ($existing && empty($existing['password_hash'])) {
                $up = $pdo->prepare("UPDATE users SET name = ?, roll_no = ?, password_hash = ? WHERE id = ?");
                $up->execute([$name, $rollNo, $hash, (int) $existing['id']]);
                session_regenerate_id(true);
                $role = ($existing['role'] ?? 'student') === 'admin' ? 'admin' : 'student';
                $_SESSION['student'] = [
                    'id' => (int) $existing['id'],
                    'name' => $name,
                    'roll_no' => $rollNo,
                    'email' => $email,
                    'role' => $role,
                ];
                header('Location: ' . ($role === 'admin' ? 'admin.php' : 'dashboard.php'));
                exit;
            } else {
                $ins = $pdo->prepare(
                    "INSERT INTO users (name, roll_no, program, batch, email, password_hash, role)
                     VALUES (?, ?, 'BSCS', '', ?, ?, 'student')"
                );
                $ins->execute([$name, $rollNo, $email, $hash]);
                session_regenerate_id(true);
                $_SESSION['student'] = [
                    'id' => (int) $pdo->lastInsertId(),
                    'name' => $name,
                    'roll_no' => $rollNo,
                    'email' => $email,
                    'role' => 'student',
                ];
                header('Location: dashboard.php');
                exit;
            }
        } catch (PDOException $e) {
            $msgError = 'Database error: ' . $e->getMessage();
        }
    }
}

$layout = 'public';
$pageTitle = 'Register';
$active = 'register';
require_once __DIR__ . '/includes/header.php';
?>
<div class="wrap">
    <div class="auth-shell">
        <div class="card auth-card">
            <div class="auth-head">
                <span class="eyebrow">Minhaj University Lahore</span>
                <h1>Create Student Account</h1>
                <p>Your timetable, attendance records, and notifications stay private to your account.</p>
            </div>
            <?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Full Name
                    <input type="text" name="name" value="<?php echo h($name); ?>" placeholder="e.g., Ali Raza" autocomplete="name" required>
                </label>
                <label>Roll Number
                    <input type="text" name="roll_no" value="<?php echo h($rollNo); ?>" placeholder="e.g., 051" required>
                </label>
                <label>University Email
                    <input type="email" name="email" value="<?php echo h($email); ?>" placeholder="2024s-mulbscs-051@mul.edu.pk" autocomplete="email" required>
                </label>
                <label>Password (minimum 6 characters)
                    <input type="password" name="password" autocomplete="new-password" required>
                </label>
                <label>Confirm Password
                    <input type="password" name="confirm_password" autocomplete="new-password" required>
                </label>
                <button type="submit" name="register" class="btn btn-full">Create Account</button>
            </form>
            <p class="auth-foot">Already have an account? <a href="login.php">Sign In &rarr;</a></p>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
