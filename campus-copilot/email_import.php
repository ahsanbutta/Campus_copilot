<?php
// ============================================================
// Campus Copilot — email_import.php (Part 1C: Optional Email Alerts)
// Optional, revocable university email alert parser.
// NEVER asks for or stores any email password.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

require_once __DIR__ . '/includes/migrations.php';
require_once __DIR__ . '/includes/notifications.php';

$pdo = db();
run_portal_migrations($pdo);

$msg = '';
$msgError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (isset($_POST['parse_email'])) {
        $from = trim((string) ($_POST['from_email'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['raw_body'] ?? ''));

        if ($subject === '' || $body === '') {
            $msgError = 'Please enter both the email subject and body.';
        } else {
            $type = 'announcement';
            if (preg_match('/assignment|submission|homework|lab\s*task/i', $subject . ' ' . $body)) {
                $type = 'assignment';
            } elseif (preg_match('/fee|challan|voucher|dues/i', $subject . ' ' . $body)) {
                $type = 'fee';
            }
            $dueDate = '';
            if (preg_match('/(\d{4}-\d{2}-\d{2})/', $body, $m)) {
                $dueDate = $m[1];
            } elseif (preg_match('/(\d{1,2}[-\/]\d{1,2}[-\/]\d{4})/', $body, $m)) {
                $ts = strtotime(str_replace('/', '-', $m[1]));
                if ($ts) $dueDate = date('Y-m-d', $ts);
            }
            $courseCode = '';
            if (preg_match('/\b([A-Z]{2,5}\s?\d{3,4})\b/', strtoupper($subject . ' ' . $body), $cm)) {
                $courseCode = str_replace(' ', '', $cm[1]);
            }
            $extracted = json_encode([
                'type' => $type,
                'course_code' => $courseCode,
                'title' => $subject,
                'due_date' => $dueDate,
            ]);
            $pdo->prepare(
                "INSERT INTO email_inbound_queue (user_id, from_email, subject, raw_body, extracted_json, status)
                 VALUES (?, ?, ?, ?, ?, 'pending')"
            )->execute([$uid, $from, $subject, $body, $extracted]);
            $msg = 'Email alert parsed and placed in your confirmation queue below. Review and confirm before adding.';
        }
    }

    if (isset($_POST['confirm_item'])) {
        $qid = (int) ($_POST['queue_id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM email_inbound_queue WHERE id = ? AND user_id = ? AND status = 'pending' LIMIT 1");
        $st->execute([$qid, $uid]);
        $row = $st->fetch();
        if ($row) {
            $ext = json_decode((string) $row['extracted_json'], true) ?: [];
            $title = $ext['title'] ?? $row['subject'];
            $due = $ext['due_date'] ?? '';
            $type = $ext['type'] ?? 'announcement';
            $bodyMsg = ($ext['course_code'] ? "[{$ext['course_code']}] " : '') . $title . ($due ? " — Due: {$due}" : '');
            notifyCreate($pdo, $type, 'Confirmed Email Alert', $bodyMsg, 'notifications.php', 0, $uid);
            $pdo->prepare("UPDATE email_inbound_queue SET status = 'confirmed' WHERE id = ? AND user_id = ?")->execute([$qid, $uid]);
            $msg = 'Alert confirmed and added to your Campus Copilot notifications.';
        }
    }

    if (isset($_POST['dismiss_item'])) {
        $qid = (int) ($_POST['queue_id'] ?? 0);
        $pdo->prepare("UPDATE email_inbound_queue SET status = 'dismissed' WHERE id = ? AND user_id = ?")->execute([$qid, $uid]);
        $msg = 'Email alert dismissed.';
    }
}

$pending = $pdo->prepare("SELECT * FROM email_inbound_queue WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
$pending->execute([$uid]);
$queueRows = $pending->fetchAll();

$layout = 'app';
$pageTitle = 'Email Alert Import';
$active = 'email_import';
require_once __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>University Email Alert Import (Optional)</h1>
        <p class="muted">Paste or forward university announcement, fee, or assignment emails to extract deadlines with your confirmation. <strong>100% optional, revocable, and never asks for your email password.</strong></p>
    </div>
</div>

<?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
<?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>

<div class="grid-2">
    <div class="card">
        <h2>Extract Alert from University Email</h2>
        <form method="post" class="form">
            <?php echo csrf_field(); ?>
            <label>Sender Email (optional)
                <input type="email" name="from_email" placeholder="e.g., coordinator@mul.edu.pk">
            </label>
            <label>Email Subject
                <input type="text" name="subject" placeholder="e.g., COMP340 Assignment 2 Deadline Extended" required>
            </label>
            <label>Email Body
                <textarea name="raw_body" rows="6" placeholder="Paste the university email text here..." required></textarea>
            </label>
            <button type="submit" name="parse_email" class="btn">Parse &amp; Queue for Confirmation</button>
        </form>
    </div>

    <div class="card">
        <h2>Pending &amp; Recent Extracted Alerts</h2>
        <?php if (empty($queueRows)): ?>
            <p class="muted">No email alerts parsed yet.</p>
        <?php else: ?>
            <?php foreach ($queueRows as $q):
                $ext = json_decode((string) $q['extracted_json'], true) ?: [];
            ?>
                <div class="confirm-card">
                    <div class="meta-row">
                        <span class="badge"><?php echo h(strtoupper($ext['type'] ?? 'ALERT')); ?></span>
                        <span class="badge"><?php echo h(strtoupper($q['status'])); ?></span>
                    </div>
                    <p><strong><?php echo h($q['subject']); ?></strong></p>
                    <?php if (!empty($ext['course_code']) || !empty($ext['due_date'])): ?>
                        <p class="muted">Course: <?php echo h($ext['course_code'] ?: 'Detected N/A'); ?> · Due Date: <?php echo h($ext['due_date'] ?: 'Not detected'); ?></p>
                    <?php endif; ?>
                    <?php if ($q['status'] === 'pending'): ?>
                        <form method="post" class="btn-row">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="queue_id" value="<?php echo (int) $q['id']; ?>">
                            <button type="submit" name="confirm_item" class="btn small">Confirm &amp; Add Alert</button>
                            <button type="submit" name="dismiss_item" class="btn ghost small">Dismiss</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
