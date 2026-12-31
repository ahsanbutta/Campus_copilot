<?php
// ============================================================
// Campus Copilot — admin/automation.php (Admin-Only Monitor)
// Shows every scheduled job's last run, next run, status, exact
// last error, On/Off switch, "Run Test" button, and an SMTP
// Test Email diagnostic tool. Never linked publicly.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_admin('../');
require_once __DIR__ . '/../includes/automation.php';

$adminUser = current_user();
$msg = '';
$msgErr = '';
$jobs = [];
$recentErrors = [];
$dbTz = '';
$phpTz = date_default_timezone_get();
$smtpReady = defined('SMTP_HOST') && SMTP_HOST !== '' && defined('SMTP_USER') && SMTP_USER !== '';
$waReady = defined('WHATSAPP_TOKEN') && WHATSAPP_TOKEN !== '' && defined('WHATSAPP_PHONE_ID') && WHATSAPP_PHONE_ID !== '';

try {
    $pdo = db();
    $dbTz = (string) $pdo->query("SELECT @@session.time_zone")->fetchColumn();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        if (isset($_POST['run_test'])) {
            $jk = trim($_POST['job_key'] ?? '');
            $res = runAutomationJob($pdo, $jk, true);
            $msg = "Test run for \"{$jk}\" finished — {$res['status']}";
            if (!empty($res['error'])) {
                $msgErr = "Latest error reported by \"{$jk}\": {$res['error']}";
            }
        } elseif (isset($_POST['toggle_job'])) {
            $jk = trim($_POST['job_key'] ?? '');
            $newState = (int) ($_POST['new_state'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE automation_jobs SET is_enabled = ? WHERE job_key = ?")->execute([$newState, $jk]);
            $msg = "Job \"{$jk}\" " . ($newState ? 'enabled.' : 'paused.');
        } elseif (isset($_POST['send_test_email'])) {
            $to = trim($_POST['test_email'] ?? $adminUser['email']);
            $res = sendPortalEmail(
                $pdo,
                $to,
                $adminUser['name'],
                'Campus Copilot — SMTP Test Email (' . date('d M Y, H:i') . ')',
                "Hello {$adminUser['name']},\n\nThis is a live SMTP diagnostic email from Campus Copilot (Timezone: {$phpTz} / MySQL: {$dbTz}).\n\n— Campus Copilot",
                'smtp_test',
                (int) $adminUser['id']
            );
            if ($res['ok']) {
                $msg = "Test email delivered successfully to {$to}.";
            } else {
                $msgErr = "SMTP test failed: {$res['error']}";
            }
        } elseif (isset($_POST['send_test_whatsapp'])) {
            $toPhone = trim($_POST['test_phone'] ?? '');
            $tpl = defined('WHATSAPP_TEMPLATE_ALERT') ? WHATSAPP_TEMPLATE_ALERT : 'campus_general_alert';
            $wRes = sendWhatsAppTemplate($toPhone, $tpl, [$adminUser['name'], 'Campus Copilot WhatsApp Test']);
            if ($wRes['ok']) {
                $msg = "Test WhatsApp template sent to {$toPhone}.";
            } else {
                $msgErr = "WhatsApp test failed: {$wRes['error']}";
            }
        }
    }

    $jobs = $pdo->query("SELECT * FROM automation_jobs ORDER BY id ASC")->fetchAll();
    $recentErrors = $pdo->query(
        "SELECT channel, job_key, recipient, status, retry_count, max_retries, error_message, created_at
         FROM notification_deliveries
         WHERE error_message IS NOT NULL
         ORDER BY id DESC LIMIT 15"
    )->fetchAll();
} catch (Throwable $e) {
    $msgErr = 'Database error: ' . $e->getMessage();
}

$basePath = '../';
$layout = 'app';
$pageTitle = 'Admin Automation Monitor';
$active = 'admin';
require_once __DIR__ . '/../includes/header.php';
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Administration · Background Jobs &amp; Diagnostics</span>
            <h1 class="page-title">Automation Monitor</h1>
            <p class="subtitle">Inspect every cron job's last run, status, and errors, or trigger a live test run.</p>
        </div>
        <div class="page-actions">
            <a href="../admin.php" class="btn secondary small">&larr; Back to Admin Panel</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($msgErr): ?><div class="alert error"><?php echo h($msgErr); ?></div><?php endif; ?>

    <section class="kpi-grid">
        <article class="card kpi-card">
            <span class="kpi-label">Timezone Sync</span>
            <div class="kpi-value"><?php echo h($phpTz); ?></div>
            <p class="kpi-meta">MySQL session: <code><?php echo h($dbTz); ?></code> · Now: <?php echo h(date('H:i:s')); ?></p>
        </article>
        <article class="card kpi-card">
            <span class="kpi-label">SMTP Email</span>
            <div class="kpi-value"><?php echo $smtpReady ? 'Ready' : 'Not Set'; ?></div>
            <p class="kpi-meta"><?php echo $smtpReady ? h(SMTP_HOST . ':' . SMTP_PORT) : 'Configure external .env'; ?></p>
        </article>
        <article class="card kpi-card">
            <span class="kpi-label">WhatsApp Cloud API</span>
            <div class="kpi-value"><?php echo $waReady ? 'Ready' : 'Not Set'; ?></div>
            <p class="kpi-meta"><?php echo $waReady ? 'Connected via .env' : 'Optional — set in .env'; ?></p>
        </article>
        <article class="card kpi-card">
            <span class="kpi-label">Scheduled Jobs</span>
            <div class="kpi-value"><?php echo count($jobs); ?></div>
            <p class="kpi-meta">Master script: <code>cron/run_scheduler.php</code></p>
        </article>
    </section>

    <section class="card">
        <h2>Scheduled Jobs Status &amp; Errors</h2>
        <div class="table-wrap">
            <table class="tbl">
                <thead>
                    <tr>
                        <th scope="col">Job</th>
                        <th scope="col">Last Run</th>
                        <th scope="col">Status</th>
                        <th scope="col">Last Error</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($jobs as $j): ?>
                    <tr>
                        <td>
                            <strong><?php echo h($j['title']); ?></strong>
                            <div class="hint"><code><?php echo h($j['job_key']); ?></code> · <?php echo h($j['schedule_label']); ?></div>
                        </td>
                        <td>
                            <?php echo $j['last_run_at'] ? h(date('d M Y, H:i:s', strtotime($j['last_run_at']))) : 'Never'; ?>
                            <div class="hint">Next: <?php echo $j['next_run_at'] ? h(date('H:i', strtotime($j['next_run_at']))) : 'Pending'; ?></div>
                        </td>
                        <td>
                            <span class="badge <?php echo !empty($j['is_enabled']) ? 'ok' : 'warn'; ?>">
                                <?php echo !empty($j['is_enabled']) ? 'Enabled' : 'Paused'; ?>
                            </span>
                            <div class="hint"><?php echo h($j['last_status']); ?></div>
                        </td>
                        <td>
                            <?php if (!empty($j['last_error'])): ?>
                                <span class="badge danger">Error</span>
                                <div class="hint"><?php echo h($j['last_error']); ?></div>
                            <?php else: ?>
                                <span class="badge ok">None</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" class="form-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="job_key" value="<?php echo h($j['job_key']); ?>">
                                <button type="submit" name="run_test" class="btn small">Run Test</button>
                            </form>
                            <form method="post" class="form-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="job_key" value="<?php echo h($j['job_key']); ?>">
                                <input type="hidden" name="new_state" value="<?php echo !empty($j['is_enabled']) ? '0' : '1'; ?>">
                                <button type="submit" name="toggle_job" class="btn secondary small"><?php echo !empty($j['is_enabled']) ? 'Pause' : 'Enable'; ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="grid-2">
        <article class="card">
            <h2>Send SMTP Test Email</h2>
            <p class="subtitle">Verify your external <code>.env</code> SMTP settings live and inspect exact error diagnostics if delivery fails.</p>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Recipient Email
                    <input type="email" name="test_email" value="<?php echo h($adminUser['email']); ?>" required>
                </label>
                <button type="submit" name="send_test_email" class="btn small">Send Test Email</button>
            </form>
            <h3>Send Test WhatsApp (Official Cloud API)</h3>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Opted-In Phone (E.164 or 03XXXXXXXXX)
                    <input type="tel" name="test_phone" placeholder="+923001234567" required>
                </label>
                <button type="submit" name="send_test_whatsapp" class="btn secondary small">Send Test WhatsApp</button>
            </form>
        </article>

        <article class="card">
            <h2>Recent Delivery Errors</h2>
            <?php if (!$recentErrors): ?>
                <p class="subtitle">No delivery errors logged.</p>
            <?php else: ?>
                <ul class="list">
                <?php foreach ($recentErrors as $err): ?>
                    <li>
                        <span class="badge danger"><?php echo h(strtoupper($err['channel'])); ?></span>
                        <strong><?php echo h($err['job_key']); ?></strong> &rarr; <?php echo h($err['recipient']); ?>
                        (retry <?php echo (int) $err['retry_count']; ?>/<?php echo (int) $err['max_retries']; ?>)
                        <div class="hint"><?php echo h($err['error_message']); ?></div>
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>
    </section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
