<?php
// ============================================================
// Campus Copilot — complaints.php (Student Tool)
// Submit complaints, auto-route to department, 3-day SLA,
// and automatic escalation after 3 days.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$user = current_user();
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Complaints';
$active = 'complaints';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/notifications.php';

$deptMap = [
    'hostel' => 'Hostel Office',
    'transport' => 'Transport Office',
    'admin' => 'Student Affairs & Administration',
    'other' => 'General Helpdesk',
];

$msg = '';
$dbError = '';
$complaints = [];

try {
    $pdo = db();

    // Auto-escalate open complaints older than 3 days
    $pdo->exec("UPDATE complaints SET status = 'escalated' WHERE status = 'open' AND created_at < NOW() - INTERVAL 3 DAY");

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_complaint'])) {
        require_csrf();
        $cat = array_key_exists($_POST['category'] ?? '', $deptMap) ? $_POST['category'] : 'other';
        $title = trim($_POST['title'] ?? '');
        $details = trim($_POST['details'] ?? '');
        $dept = $deptMap[$cat];
        if ($title !== '') {
            $ins = $pdo->prepare(
                "INSERT INTO complaints (user_id, student_name, roll_no, category, title, details, department, status, sla_due, is_sample)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'open', DATE_ADD(NOW(), INTERVAL 3 DAY), 0)"
            );
            $ins->execute([$uid, $user['name'], $user['roll_no'], $cat, $title, $details, $dept]);
            notifyCreate($pdo, 'complaint', "Complaint Routed — {$dept}",
                "Your complaint \"{$title}\" was routed to {$dept} with a 3-day SLA.", 'complaints.php', 0, $uid);
            $msg = "Complaint submitted and automatically routed to {$dept} (3-day SLA).";
        }
    }

    $cStmt = $pdo->prepare("SELECT * FROM complaints WHERE user_id = ? ORDER BY created_at DESC LIMIT 25");
    $cStmt->execute([$uid]);
    $complaints = $cStmt->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Campus</span>
            <h1 class="page-title">Complaints &amp; 3-Day SLA</h1>
            <p class="subtitle">Submit campus issues with automatic department routing and automatic escalation if unresolved after 3 days.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Submit a Complaint</h2>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Category (Auto-Routes to Department)
                    <select name="category">
                        <option value="hostel">Hostel &rarr; Hostel Office</option>
                        <option value="transport">Transport &rarr; Transport Office</option>
                        <option value="admin">Administration &rarr; Student Affairs</option>
                        <option value="other">Other &rarr; General Helpdesk</option>
                    </select>
                </label>
                <label>Subject <input type="text" name="title" placeholder="Brief summary of the issue" required></label>
                <label>Details <textarea name="details" rows="4" placeholder="Describe the location, date, and issue clearly..." required></textarea></label>
                <button type="submit" name="submit_complaint" class="btn">Submit Complaint</button>
            </form>
        </article>

        <article class="card">
            <h2>Complaint Status Tracker</h2>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th scope="col">Issue</th><th scope="col">Department</th><th scope="col">SLA Due</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($complaints as $c):
                        $bCls = $c['status'] === 'resolved' ? 'ok' : ($c['status'] === 'escalated' ? 'danger' : 'warn');
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo h($c['title']); ?></strong>
                                <?php if ($c['is_sample']): ?> <span class="badge sample">SAMPLE</span><?php endif; ?>
                                <div class="hint"><?php echo h($c['details']); ?></div>
                            </td>
                            <td><?php echo h($c['department']); ?></td>
                            <td><?php echo h(date('d M Y', strtotime($c['sla_due']))); ?></td>
                            <td><span class="badge <?php echo $bCls; ?>"><?php echo h(ucfirst($c['status'])); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
