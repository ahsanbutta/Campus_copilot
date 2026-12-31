<?php
// ============================================================
// Campus Copilot — resources.php (LMS Workspace)
// Fees & Resources Download Centre.
// Personal fee challan reminders (amount unknown — never invented).
// Download buttons appear ONLY where a real local file exists.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Fees & Resources';
$active = 'resources';
require_once __DIR__ . '/includes/header.php';

$fee = null;
$feeDays = null;
$resources = [];
$msg = '';
$dbError = '';

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_fee'])) {
        require_csrf();
        $ftitle = trim((string) ($_POST['fee_title'] ?? 'Semester Fee Challan'));
        $fdue = trim((string) ($_POST['due_date'] ?? ''));
        $fvia = trim((string) ($_POST['pay_via'] ?? 'Meezan Bank / Finja / Easypaisa'));
        if ($fdue !== '') {
            $pdo->prepare("DELETE FROM fees WHERE user_id = ?")->execute([$uid]);
            $pdo->prepare("INSERT INTO fees (user_id, title, due_date, pay_via, status) VALUES (?, ?, ?, ?, 'unpaid')")
                ->execute([$uid, $ftitle ?: 'Semester Fee Challan', $fdue, $fvia ?: 'Meezan Bank / Finja / Easypaisa']);
            $msg = 'Your personal fee challan due date has been saved.';
        }
    }

    $fStmt = $pdo->prepare("SELECT * FROM fees WHERE user_id = ? ORDER BY due_date ASC LIMIT 1");
    $fStmt->execute([$uid]);
    $fee = $fStmt->fetch() ?: null;
    if ($fee && !empty($fee['due_date'])) {
        $feeDays = (int) round((strtotime($fee['due_date']) - strtotime(date('Y-m-d'))) / 86400);
    }
    $resources = $pdo->query(
        "SELECT r.*, c.code FROM course_resources r
         LEFT JOIN courses c ON r.course_id = c.id
         ORDER BY r.is_sample ASC, r.id ASC"
    )->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Finance &amp; Downloads</span>
            <h1 class="page-title">Fees &amp; Resources</h1>
            <p class="subtitle">Semester fee challan reminder, official payment channels, and course resource directory.</p>
        </div>
        <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="btn secondary small">Open MUL CMS &rarr;</a>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?>
        <div class="alert error">Database error: <?php echo h($dbError); ?></div>
    <?php else: ?>

    <section class="grid-2">
        <article class="card fee-card">
            <span class="eyebrow">Personal Fee Challan Reminder</span>
            <h2><?php echo h($fee['title'] ?? 'No Fee Challan Added Yet'); ?></h2>
            <p class="big"><?php echo $fee ? ('Due: ' . h(date('d M Y', strtotime($fee['due_date'])))) : 'Add your own due date below'; ?></p>
            <?php if ($feeDays !== null): ?>
                <p><span class="badge warn"><?php echo $feeDays >= 0 ? $feeDays . ' day(s) remaining' : abs($feeDays) . ' day(s) overdue'; ?></span></p>
            <?php endif; ?>
            <p><strong>Payable Amount:</strong> Verify your exact challan amount on <strong>cms.mul.edu.pk</strong>. Campus Copilot never invents or estimates fee amounts.</p>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Challan Label <input type="text" name="fee_title" value="<?php echo h($fee['title'] ?? ''); ?>" placeholder="e.g., Semester Fee Challan"></label>
                <label>Due Date <input type="date" name="due_date" value="<?php echo h($fee['due_date'] ?? ''); ?>" required></label>
                <button type="submit" name="save_fee" class="btn small">Save My Fee Due Date</button>
            </form>
        </article>

        <article class="card">
            <h2>Official Payment Channels &amp; Upload Steps</h2>
            <ul class="list">
                <li><strong>1. Download Challan:</strong> Sign in at <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener">cms.mul.edu.pk</a> and download your official fee voucher.</li>
                <li><strong>2. Pay Fee:</strong> Pay through <strong>Meezan Bank</strong>, <strong>Finja</strong>, or <strong>Easypaisa</strong> (via Finja).</li>
                <li><strong>3. Upload Paid Receipt:</strong> Upload the paid challan copy directly on <strong>cms.mul.edu.pk</strong> so your clearance is recorded.</li>
            </ul>
        </article>
    </section>

    <section class="card">
        <h2>Course Resources Download Centre</h2>
        <p class="subtitle">Local download buttons appear only when an actual file exists on disk; otherwise, download the official file directly from CMS.</p>
        <div class="table-wrap">
            <table class="tbl">
                <thead>
                    <tr><th scope="col">Course</th><th scope="col">Resource</th><th scope="col">Type</th><th scope="col">Source / Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($resources as $r):
                    $hasRealFile = !empty($r['file_path']) && file_exists(__DIR__ . '/' . ltrim($r['file_path'], '/'));
                ?>
                    <tr>
                        <td><strong><?php echo h($r['code'] ?: 'General'); ?></strong></td>
                        <td>
                            <strong><?php echo h($r['title']); ?></strong>
                            <?php if ($r['is_sample']): ?> <span class="badge sample">SAMPLE</span><?php endif; ?>
                            <?php if ($r['note']): ?><div class="hint"><?php echo h($r['note']); ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge neutral"><?php echo h(str_replace('_', ' ', ucfirst($r['kind']))); ?></span></td>
                        <td>
                            <?php if ($hasRealFile): ?>
                                <a href="<?php echo h($r['file_path']); ?>" class="btn small" download>Download File</a>
                            <?php else: ?>
                                <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="btn secondary small">Download from CMS</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
