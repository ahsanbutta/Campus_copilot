<?php
// ============================================================
// Campus Copilot — resources.php (LMS Workspace)
// Fees & Resources Download Centre.
// Fee challan due 25-12-2026 (amount unknown — never invented).
// Download buttons appear ONLY where a real local file exists.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Fees & Resources';
$active = 'resources';
require_once __DIR__ . '/includes/header.php';

$fee = null;
$feeDays = null;
$resources = [];
$dbError = '';

try {
    $pdo = db();
    $fee = $pdo->query("SELECT * FROM fees ORDER BY due_date ASC LIMIT 1")->fetch();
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

    <?php if ($dbError): ?>
        <div class="alert error">Database error: <?php echo h($dbError); ?></div>
    <?php else: ?>

    <section class="grid-2">
        <article class="card fee-card">
            <span class="eyebrow">Semester Fee Challan</span>
            <h2><?php echo h($fee['title'] ?? 'Semester Fee Challan'); ?></h2>
            <p class="big">Due: <?php echo $fee ? h(date('d M Y', strtotime($fee['due_date']))) : '25 Dec 2026'; ?></p>
            <?php if ($feeDays !== null): ?>
                <p><span class="badge warn"><?php echo $feeDays >= 0 ? $feeDays . ' day(s) remaining' : abs($feeDays) . ' day(s) overdue'; ?></span></p>
            <?php endif; ?>
            <p><strong>Payable Amount:</strong> Unknown — verify your exact challan amount on <strong>cms.mul.edu.pk</strong>. Campus Copilot never invents or estimates fee amounts.</p>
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
