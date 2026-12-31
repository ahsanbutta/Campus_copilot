<?php
// ============================================================
// Campus Copilot — register.php (Public Auth Page)
// Student registration: name, roll_no, program/semester/section,
// email, password (bcrypt), optional email verification link.
// Selecting a section automatically loads section lectures &
// assignments into the student's workspace.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/sections.php';
require_once __DIR__ . '/includes/mailer.php';

if ($u = current_user()) {
    header('Location: ' . (($u['role'] ?? 'student') === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

$msgError = '';
$name = '';
$rollNo = '';
$email = '';
$sectionId = 0;
$sections = [];

try {
    $pdo = db();
    $sections = get_all_sections($pdo);
} catch (Throwable $e) {
    $sections = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    require_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $rollNo = trim((string) ($_POST['roll_no'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $sectionId = (int) ($_POST['section_id'] ?? 0);
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    $pwErr = validate_strong_password($password);

    if ($name === '' || $rollNo === '' || $email === '' || $password === '') {
        $msgError = 'Please complete all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msgError = 'Please enter a valid university email address.';
    } elseif ($pwErr !== '') {
        $msgError = $pwErr;
    } elseif ($password !== $confirm) {
        $msgError = 'Passwords do not match. Please re-enter them.';
    } else {
        try {
            $pdo = db();
            run_portal_migrations($pdo);
            $chk = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
            $chk->execute([$email]);
            $existing = $chk->fetch();
            $hash = password_hash($password, PASSWORD_BCRYPT);

            $prog = 'BSCS';
            $sem = 1;
            $batch = '';
            $validSectionId = null;
            if ($sectionId > 0) {
                $sSt = $pdo->prepare("SELECT * FROM sections WHERE id = ? LIMIT 1");
                $sSt->execute([$sectionId]);
                if ($sRow = $sSt->fetch()) {
                    $prog = $sRow['program'];
                    $sem = (int) $sRow['semester'];
                    $batch = $sRow['batch'];
                    $validSectionId = (int) $sRow['id'];
                }
            }

            if ($existing && !empty($existing['password_hash'])) {
                $msgError = 'An account with this email already exists. Please sign in instead.';
            } elseif ($existing && empty($existing['password_hash'])) {
                // Never allow public register form to set a password for an admin account!
                if (($existing['role'] ?? 'student') === 'admin') {
                    $msgError = 'This email is reserved for portal administration. Please use the administrator portal.';
                } else {
                    $up = $pdo->prepare("UPDATE users SET name = ?, roll_no = ?, program = ?, semester = ?, section_id = ?, password_hash = ? WHERE id = ?");
                    $up->execute([$name, $rollNo, $prog, $sem, $validSectionId, $hash, (int) $existing['id']]);
                    session_regenerate_id(true);
                    $_SESSION['student'] = [
                        'id' => (int) $existing['id'],
                        'name' => $name,
                        'roll_no' => $rollNo,
                        'email' => $email,
                        'role' => 'student',
                        'section_id' => $validSectionId,
                    ];
                    $_SESSION['last_activity'] = time();
                    header('Location: dashboard.php');
                    exit;
                }
            } else {
                $verifyToken = bin2hex(random_bytes(24));
                $ins = $pdo->prepare(
                    "INSERT INTO users (name, roll_no, program, semester, section_id, batch, email, password_hash, role, email_verify_token)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'student', ?)"
                );
                $ins->execute([$name, $rollNo, $prog, $sem, $validSectionId, $batch, $email, $hash, $verifyToken]);
                $newUid = (int) $pdo->lastInsertId();

                // Send verification email when SMTP is configured (non-blocking)
                if (function_exists('sendPortalEmail') && SMTP_HOST !== '' && SMTP_USER !== '') {
                    $verifyLink = site_base_url() . '/verify_email.php?token=' . urlencode($verifyToken);
                    @sendPortalEmail(
                        $pdo,
                        $newUid,
                        $email,
                        'Verify your Campus Copilot email address',
                        "Hello {$name},\n\nWelcome to Campus Copilot (Minhaj University Lahore).\nPlease verify your email address by opening:\n{$verifyLink}\n\nIf you did not create this account, you can ignore this email.",
                        'email_verification'
                    );
                }

                session_regenerate_id(true);
                $_SESSION['student'] = [
                    'id' => $newUid,
                    'name' => $name,
                    'roll_no' => $rollNo,
                    'email' => $email,
                    'role' => 'student',
                    'section_id' => $validSectionId,
                ];
                $_SESSION['last_activity'] = time();
                header('Location: dashboard.php');
                exit;
            }
        } catch (PDOException $e) {
            $msgError = 'Registration error. Please try again.';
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
                <p>Select your program and section so your section timetable and assignments load automatically. Personal notes stay private.</p>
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
                <label>Program, Semester &amp; Section (Auto-loads Section Schedule)
                    <select name="section_id">
                        <option value="0">-- Select later / Personal timetable only --</option>
                        <?php foreach ($sections as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) $s['id'] === $sectionId ? 'selected' : ''; ?>>
                                <?php echo h($s['program'] . ' — Semester ' . $s['semester'] . ' — Section ' . $s['section_name'] . ($s['batch'] ? ' (' . $s['batch'] . ')' : '') . ($s['is_sample'] ? ' [SAMPLE]' : '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>University Email
                    <input type="email" name="email" value="<?php echo h($email); ?>" placeholder="2024s-mulbscs-051@mul.edu.pk" autocomplete="email" required>
                </label>
                <label>Strong Password (min 10 chars, upper, lower, number)
                    <input type="password" name="password" minlength="10" autocomplete="new-password" required>
                </label>
                <label>Confirm Password
                    <input type="password" name="confirm_password" minlength="10" autocomplete="new-password" required>
                </label>
                <button type="submit" name="register" class="btn btn-full">Create Account</button>
            </form>
            <p class="auth-foot">Already have an account? <a href="login.php">Sign In &rarr;</a></p>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
