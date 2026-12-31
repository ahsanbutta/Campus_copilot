<?php
// ============================================================
// Campus Copilot — automation.php (Phase 2 Upgraded)
// Multi-Channel Automation Dashboard:
//   - All 8 scheduled jobs (including retry_deliveries)
//   - Real delivery metrics across In-App, Email, WhatsApp
//   - Retry queue & quiet-hours deferral tracking
//   - Admin On/Off toggles & manual "Run Now" trigger
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/automation.php';

$uid = current_user_id();
$isAdminUser = is_admin();

$layout = 'app';
$pageTitle = 'Automation Dashboard';
$active = 'automation';
require_once __DIR__ . '/includes/header.php';

$msg = '';
$msgErr = '';
$jobs = [];
$deliveries = [];
$stats = ['sent' => 0, 'retrying' => 0, 'deferred' => 0, 'failed' => 0];
$smtpReady = defined('SMTP_HOST') && SMTP_HOST !== '' && defined('SMTP_USER') && SMTP_USER !== '';
$waReady = defined('WHATSAPP_TOKEN') && WHATSAPP_TOKEN !== '' && defined('WHATSAPP_PHONE_ID') && WHATSAPP_PHONE_ID !== '';

try {
    $pdo = db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdminUser) {
        require_csrf();
        if (isset($_POST['toggle_job'])) {
            $jk = trim($_POST['job_key'] ?? '');
            $newState = (int) ($_POST['new_state'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE automation_jobs SET is_enabled = ? WHERE job_key = ?")->execute([$newState, $jk]);
            $msg = 'Automation job "' . $jk . '" ' . ($newState ? 'enabled.' : 'paused.');
        } elseif (isset($_POST['run_now'])) {
            $jk = trim($_POST['job_key'] ?? '');
            $res = runAutomationJob($pdo, $jk, true);
            $msg = "Executed \"{$jk}\" — {$res['status']}.";
        }
    }

    $jobs = $pdo->query("SELECT * FROM automation_jobs ORDER BY id ASC")->fetchAll();
    foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM notification_deliveries GROUP BY status")->fetchAll() as $r) {
        if (isset($stats[$r['status']])) {
            $stats[$r['status']] = (int) $r['n'];
        }
    }

    if ($isAdminUser) {
        $deliveries = $pdo->query("SELECT * FROM notification_deliveries ORDER BY created_at DESC LIMIT 30")->fetchAll();
    } else {
        $st = $pdo->prepare("SELECT * FROM notification_deliveries WHERE user_id = ? ORDER BY created_at DESC LIMIT 30");
        $st->execute([$uid]);
        $deliveries = $st->fetchAll();
    }
} catch (PDOException $e) {
    $msgErr = 'Database error: ' . $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Multi-Channel Scheduler · In-App · Email · WhatsApp · Browser</span>
            <h1 class="page-title">Automation Dashboard</h1>
            <p class="subtitle">Monitor scheduled jobs, per-channel deliveries, quiet-hours deferrals, and automatic retry queues.</p>
        </div>
        <div class="page-actions">
            <a href="profile.php#notif-prefs" class="btn secondary small">My Channels &amp; Quiet Hours</a>
            <a href="portal.php" class="btn secondary small">Manual vs. Auto Policy</a>
        </div>
    </div>

    <?php if (!$smtpReady || !$waReady): ?>
        <div class="alert warn">
            <strong>Channel Configuration:</strong>
            SMTP Email: <strong><?php echo $smtpReady ? 'Connected' : 'Not configured'; ?></strong> ·
            Official WhatsApp Cloud API: <strong><?php echo $waReady ? 'Connected' : 'Not configured'; ?></strong>.
            Add credentials to your external <code>.env</code> file (outside public webroot — see <code>.env.example</code>). Failed external sends are automatically queued for exponential-backoff retries (max 3).
        </div>
    <?php endif; ?>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($msgErr): ?><div class="alert error"><?php echo h($msgErr); ?></div><?php endif; ?>

    <section class="kpi-grid">
        <article class="card kpi-card">
            <span class="kpi-label">Active Jobs</span>
            <div class="kpi-value" data-count-to="<?php echo count(array_filter($jobs, function ($j) { return !empty($j['is_enabled']); })); ?>"><?php echo count(array_filter($jobs, function ($j) { return !empty($j['is_enabled']); })); ?></div>
            <p class="kpi-meta">Out of <?php echo count($jobs); ?> jobs via <code>cron/run_scheduler.php</code></p>
        </article>
        <article class="card kpi-card">
            <span class="kpi-label">Deliveries Sent</span>
            <div class="kpi-value" data-count-to="<?php echo (int) $stats['sent']; ?>"><?php echo (int) $stats['sent']; ?></div>
            <p class="kpi-meta">Across In-App, Email, and WhatsApp</p>
        </article>
        <article class="card kpi-card">
            <span class="kpi-label">Retrying / Deferred</span>
            <div class="kpi-value" data-count-to="<?php echo (int) ($stats['retrying'] + $stats['deferred']); ?>"><?php echo (int) ($stats['retrying'] + $stats['deferred']); ?></div>
            <p class="kpi-meta"><?php echo (int) $stats['retrying']; ?> retrying · <?php echo (int) $stats['deferred']; ?> deferred (quiet hours)</p>
        </article>
        <article class="card kpi-card">
            <span class="kpi-label">Permanently Failed</span>
            <div class="kpi-value" data-count-to="<?php echo (int) $stats['failed']; ?>"><?php echo (int) $stats['failed']; ?></div>
            <p class="kpi-meta">Exhausted max 3 retries</p>
        </article>
    </section>

    <section class="card">
        <h2>Scheduled Automation Jobs</h2>
        <div class="table-wrap">
            <table class="tbl">
                <thead>
                    <tr>
                        <th scope="col">Job</th>
                        <th scope="col">Schedule</th>
                        <th scope="col">Last Run</th>
                        <th scope="col">Next Run</th>
                        <th scope="col">Status</th>
                        <?php if ($isAdminUser): ?><th scope="col">Controls</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($jobs as $j): ?>
                    <tr>
                        <td>
                            <strong><?php echo h($j['title']); ?></strong>
                            <div class="hint"><?php echo h($j['description']); ?></div>
                        </td>
                        <td><span class="badge neutral"><?php echo h($j['schedule_label']); ?></span></td>
                        <td><?php echo $j['last_run_at'] ? h(date('d M Y, H:i', strtotime($j['last_run_at']))) : 'Never'; ?></td>
                        <td><?php echo $j['next_run_at'] ? h(date('d M Y, H:i', strtotime($j['next_run_at']))) : 'Pending'; ?></td>
                        <td>
                            <span class="badge <?php echo !empty($j['is_enabled']) ? 'ok' : 'warn'; ?>">
                                <?php echo !empty($j['is_enabled']) ? 'Enabled' : 'Paused'; ?>
                            </span>
                            <div class="hint"><?php echo h($j['last_status']); ?></div>
                        </td>
                        <?php if ($isAdminUser): ?>
                        <td>
                            <form method="post" class="form-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="job_key" value="<?php echo h($j['job_key']); ?>">
                                <input type="hidden" name="new_state" value="<?php echo !empty($j['is_enabled']) ? '0' : '1'; ?>">
                                <button type="submit" name="toggle_job" class="btn secondary small"><?php echo !empty($j['is_enabled']) ? 'Turn Off' : 'Turn On'; ?></button>
                            </form>
                            <form method="post" class="form-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="job_key" value="<?php echo h($j['job_key']); ?>">
                                <button type="submit" name="run_now" class="btn small">Run Now</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Multi-Channel Delivery Log &amp; Retry Queue</h2>
        <?php if (!$deliveries): ?>
            <p class="subtitle">No deliveries recorded yet. Scheduled jobs log every In-App, Email, and WhatsApp dispatch here with retry counts.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th scope="col">Time</th>
                            <th scope="col">Channel</th>
                            <th scope="col">Job</th>
                            <th scope="col">Recipient</th>
                            <th scope="col">Subject</th>
                            <th scope="col">Retries</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($deliveries as $d):
                        $bCls = $d['status'] === 'sent' ? 'ok' : ($d['status'] === 'failed' ? 'danger' : 'warn');
                    ?>
                        <tr>
                            <td><?php echo h(date('d M, H:i', strtotime($d['created_at']))); ?></td>
                            <td><span class="badge neutral"><?php echo h(strtoupper(str_replace('_', ' ', $d['channel']))); ?></span></td>
                            <td><code><?php echo h($d['job_key']); ?></code></td>
                            <td><?php echo h($d['recipient']); ?></td>
                            <td>
                                <strong><?php echo h($d['subject']); ?></strong>
                                <?php if (!empty($d['error_message'])): ?><div class="hint"><?php echo h($d['error_message']); ?></div><?php endif; ?>
                            </td>
                            <td><?php echo (int) $d['retry_count']; ?> / <?php echo (int) $d['max_retries']; ?></td>
                            <td>
                                <span class="badge <?php echo $bCls; ?>"><?php echo h(ucfirst($d['status'])); ?></span>
                                <?php if (!empty($d['next_retry_at'])): ?>
                                    <div class="hint">Next: <?php echo h(date('H:i', strtotime($d['next_retry_at']))); ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
