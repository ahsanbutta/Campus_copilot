<?php
// ============================================================
// Campus Copilot — profile.php (Phase 2 Upgraded)
// Account details, bcrypt password change, multi-channel
// notification preferences (In-App, Email, WhatsApp opt-in,
// Browser Push/Alarm), reminder lead timing, and quiet hours.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/whatsapp.php';
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Profile';
$active = 'profile';
require_once __DIR__ . '/includes/header.php';

$msg = '';
$msgErr = '';
$profile = current_user();

try {
    $pdo = db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prefs'])) {
        require_csrf();
        $pInApp = isset($_POST['pref_inapp']) ? 1 : 0;
        $pLec = isset($_POST['pref_email_lectures']) ? 1 : 0;
        $pAsg = isset($_POST['pref_email_assignments']) ? 1 : 0;
        $pFee = isset($_POST['pref_email_fees']) ? 1 : 0;
        $pDig = isset($_POST['pref_email_digest']) ? 1 : 0;
        $pPush = isset($_POST['pref_browser_push']) ? 1 : 0;
        $pSnd = isset($_POST['pref_alarm_sound']) ? 1 : 0;
        $pWa = isset($_POST['pref_whatsapp_optin']) ? 1 : 0;
        $rawPhone = trim($_POST['whatsapp_phone'] ?? '');
        $normPhone = $rawPhone !== '' ? normalize_e164_phone($rawPhone) : '';

        $lead = (int) ($_POST['reminder_lead_minutes'] ?? 10);
        if (!in_array($lead, [5, 10, 15, 30], true)) {
            $lead = 10;
        }
        $qEnabled = isset($_POST['quiet_hours_enabled']) ? 1 : 0;
        $qStart = preg_match('/^\d{2}:\d{2}$/', $_POST['quiet_start'] ?? '') ? $_POST['quiet_start'] . ':00' : '22:00:00';
        $qEnd = preg_match('/^\d{2}:\d{2}$/', $_POST['quiet_end'] ?? '') ? $_POST['quiet_end'] . ':00' : '07:00:00';

        if ($pWa === 1 && $normPhone === '') {
            $msgErr = 'To opt in to WhatsApp alerts, please enter a valid phone number (e.g., +923001234567 or 03001234567).';
        } else {
            $up = $pdo->prepare(
                "UPDATE users
                 SET pref_inapp = ?, pref_email_lectures = ?, pref_email_assignments = ?,
                     pref_email_fees = ?, pref_email_digest = ?, pref_browser_push = ?,
                     pref_alarm_sound = ?, pref_whatsapp_optin = ?, whatsapp_phone = ?,
                     reminder_lead_minutes = ?, quiet_hours_enabled = ?, quiet_start = ?, quiet_end = ?
                 WHERE id = ?"
            );
            $up->execute([
                $pInApp, $pLec, $pAsg, $pFee, $pDig, $pPush, $pSnd,
                $pWa, $normPhone !== '' ? $normPhone : null,
                $lead, $qEnabled, $qStart, $qEnd, $uid
            ]);
            $msg = 'Notification channels, reminder timing, and quiet hours saved.';
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
        require_csrf();
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $cfm = $_POST['confirm_password'] ?? '';
        if ($cur === '' || $new === '' || $cfm === '') {
            $msgErr = 'Please fill in all password fields.';
        } elseif (strlen($new) < 6) {
            $msgErr = 'New password must be at least 6 characters long.';
        } elseif ($new !== $cfm) {
            $msgErr = 'New password and confirmation do not match.';
        } else {
            $hStmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
            $hStmt->execute([$uid]);
            $hash = (string) $hStmt->fetchColumn();
            if (!password_verify($cur, $hash)) {
                $msgErr = 'Current password is incorrect.';
            } else {
                $newHash = password_hash($new, PASSWORD_BCRYPT);
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$newHash, $uid]);
                $msg = 'Password updated successfully (stored with bcrypt hashing).';
            }
        }
    }

    $st = $pdo->prepare(
        "SELECT id, name, roll_no, program, batch, email, role,
                pref_inapp, pref_email_lectures, pref_email_assignments, pref_email_fees,
                pref_email_digest, pref_browser_push, pref_alarm_sound,
                pref_whatsapp_optin, whatsapp_phone, reminder_lead_minutes,
                quiet_hours_enabled, quiet_start, quiet_end, created_at
         FROM users WHERE id = ? LIMIT 1"
    );
    $st->execute([$uid]);
    $row = $st->fetch();
    if ($row) {
        $profile = $row;
    }
} catch (PDOException $e) {
    $msgErr = 'Database error: ' . $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Account &amp; Multi-Channel Controls</span>
            <h1 class="page-title">My Profile</h1>
            <p class="subtitle">Choose notification channels, WhatsApp opt-in, lecture reminder timing, quiet hours, and alarm sound.</p>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($msgErr): ?><div class="alert error"><?php echo h($msgErr); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Account Information</h2>
            <ul class="list">
                <li><strong>Full Name:</strong> <?php echo h($profile['name'] ?? ''); ?></li>
                <li><strong>Roll Number:</strong> <?php echo h($profile['roll_no'] ?? ''); ?></li>
                <li><strong>Program:</strong> <?php echo h($profile['program'] ?? 'BSCS'); ?><?php if (!empty($profile['batch'])): ?> (<?php echo h($profile['batch']); ?>)<?php endif; ?></li>
                <li><strong>Email:</strong> <?php echo h($profile['email'] ?? ''); ?></li>
                <li><strong>Account Type:</strong> <span class="badge neutral"><?php echo h(ucfirst($profile['role'] ?? 'student')); ?></span></li>
            </ul>
        </article>

        <article class="card">
            <h2>Change Password</h2>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Current Password <input type="password" name="current_password" autocomplete="current-password" required></label>
                <label>New Password (min. 6 characters) <input type="password" name="new_password" autocomplete="new-password" required></label>
                <label>Confirm New Password <input type="password" name="confirm_password" autocomplete="new-password" required></label>
                <button type="submit" name="change_password" class="btn">Update Password</button>
            </form>
        </article>
    </section>

    <section class="card" id="notif-prefs">
        <h2>Notification Channels, Timing &amp; Quiet Hours</h2>
        <p class="subtitle">Control how and when Campus Copilot alerts you. External messages (Email &amp; WhatsApp) scheduled during Quiet Hours are automatically deferred until Quiet Hours end.</p>
        <form method="post" class="form">
            <?php echo csrf_field(); ?>
            <div class="grid-2">
                <div>
                    <h3>Channels</h3>
                    <label><input type="checkbox" name="pref_inapp" value="1" <?php echo !empty($profile['pref_inapp']) ? 'checked' : ''; ?>> In-App Notifications Inbox</label>
                    <label><input type="checkbox" name="pref_email_lectures" value="1" <?php echo !empty($profile['pref_email_lectures']) ? 'checked' : ''; ?>> Email: Lecture reminders</label>
                    <label><input type="checkbox" name="pref_email_assignments" value="1" <?php echo !empty($profile['pref_email_assignments']) ? 'checked' : ''; ?>> Email: New assignments &amp; deadline reminders</label>
                    <label><input type="checkbox" name="pref_email_fees" value="1" <?php echo !empty($profile['pref_email_fees']) ? 'checked' : ''; ?>> Email: Fee challan reminders</label>
                    <label><input type="checkbox" name="pref_email_digest" value="1" <?php echo !empty($profile['pref_email_digest']) ? 'checked' : ''; ?>> Email: Daily 7:00 AM morning digest</label>
                    <label><input type="checkbox" name="pref_browser_push" value="1" <?php echo !empty($profile['pref_browser_push']) ? 'checked' : ''; ?>> Browser Push Notification (while portal is open)</label>
                    <label><input type="checkbox" name="pref_alarm_sound" value="1" <?php echo !empty($profile['pref_alarm_sound']) ? 'checked' : ''; ?>> Browser Alarm Sound (uncheck to mute chime)</label>
                </div>

                <div>
                    <h3>Official WhatsApp Cloud API (Opt-In)</h3>
                    <label><input type="checkbox" name="pref_whatsapp_optin" value="1" <?php echo !empty($profile['pref_whatsapp_optin']) ? 'checked' : ''; ?>> I opt in to receive approved WhatsApp template alerts</label>
                    <label>WhatsApp Phone Number (E.164 or PK mobile)
                        <input type="tel" name="whatsapp_phone" value="<?php echo h($profile['whatsapp_phone'] ?? ''); ?>" placeholder="+923001234567">
                    </label>

                    <h3>Reminder Timing &amp; Quiet Hours</h3>
                    <label>Lecture Reminder Lead Time
                        <select name="reminder_lead_minutes">
                            <?php $curLead = (int) ($profile['reminder_lead_minutes'] ?? 10); ?>
                            <?php foreach ([5 => '5 minutes before lecture', 10 => '10 minutes before lecture (Default)', 15 => '15 minutes before lecture', 30 => '30 minutes before lecture'] as $m => $lbl): ?>
                                <option value="<?php echo $m; ?>" <?php echo $curLead === $m ? 'selected' : ''; ?>><?php echo h($lbl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label><input type="checkbox" name="quiet_hours_enabled" value="1" <?php echo !empty($profile['quiet_hours_enabled']) ? 'checked' : ''; ?>> Enable Quiet Hours (defer Email/WhatsApp &amp; silence browser alarm)</label>
                    <div class="form-grid">
                        <label>Quiet Start <input type="time" name="quiet_start" value="<?php echo h(substr((string) ($profile['quiet_start'] ?? '22:00:00'), 0, 5)); ?>"></label>
                        <label>Quiet End <input type="time" name="quiet_end" value="<?php echo h(substr((string) ($profile['quiet_end'] ?? '07:00:00'), 0, 5)); ?>"></label>
                    </div>
                </div>
            </div>

            <div class="btn-row">
                <button type="submit" name="save_prefs" class="btn">Save Notification Settings</button>
                <button type="button" id="enableBrowserAlerts" class="btn secondary small">Enable Browser Push</button>
                <button type="button" id="testAlarmBtn" class="btn secondary small">Test Alarm Chime</button>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
