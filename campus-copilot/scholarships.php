<?php
// ============================================================
// Campus Copilot — scholarships.php (Student Tool)
// Scholarship Matcher (SAMPLE criteria — verify officially).
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Scholarship Matcher';
$active = 'scholarships';
require_once __DIR__ . '/includes/header.php';

$marks = isset($_GET['marks']) && $_GET['marks'] !== '' ? (int) $_GET['marks'] : null;
$income = isset($_GET['income']) && $_GET['income'] !== '' ? (int) $_GET['income'] : null;
$all = [];
$dbError = '';

try {
    $all = db()->query("SELECT * FROM scholarships ORDER BY deadline ASC")->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

$matches = array_filter($all, function ($s) use ($marks, $income) {
    if ($marks !== null && $s['min_marks'] !== null && $marks < (int) $s['min_marks']) return false;
    if ($income !== null && $s['max_income'] !== null && $income > (int) $s['max_income']) return false;
    return true;
});
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Finance</span>
            <h1 class="page-title">Scholarship Matcher</h1>
            <p class="subtitle">Check matching scholarship options by academic percentage and monthly household income.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <div class="alert warn">
        <strong>SAMPLE Data Notice:</strong> Eligibility thresholds below are sample demonstration entries. Always verify official criteria and deadlines on HEC, PEEF, or Minhaj University Lahore Financial Aid portals.
    </div>

    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="card">
        <form method="get" class="form">
            <div class="form-grid">
                <label>Your Marks Percentage (%)
                    <input type="number" name="marks" min="0" max="100" value="<?php echo $marks !== null ? (int) $marks : ''; ?>" placeholder="e.g., 78">
                </label>
                <label>Monthly Family Income (PKR, optional)
                    <input type="number" name="income" min="0" value="<?php echo $income !== null ? (int) $income : ''; ?>" placeholder="e.g., 80000">
                </label>
            </div>
            <div class="btn-row">
                <button type="submit" class="btn small">Check Eligibility</button>
                <a href="scholarships.php" class="btn secondary small">Show All</a>
            </div>
        </form>
    </section>

    <section class="card">
        <h2>Matching Scholarships</h2>
        <?php if (!$matches): ?>
            <p class="subtitle">No sample scholarships matched your filters.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th scope="col">Scholarship</th><th scope="col">Provider</th><th scope="col">Min Marks</th><th scope="col">Max Income</th><th scope="col">Deadline</th></tr></thead>
                    <tbody>
                    <?php foreach ($matches as $s): ?>
                        <tr>
                            <td>
                                <strong><?php echo h($s['name']); ?></strong>
                                <?php if ($s['is_sample']): ?> <span class="badge sample">SAMPLE</span><?php endif; ?>
                                <div class="hint"><?php echo h($s['amount_note']); ?></div>
                            </td>
                            <td><?php echo h($s['provider']); ?></td>
                            <td><?php echo $s['min_marks'] !== null ? (int) $s['min_marks'] . '%' : '—'; ?></td>
                            <td><?php echo $s['max_income'] !== null ? 'PKR ' . number_format((int) $s['max_income']) : 'No cap'; ?></td>
                            <td><?php echo $s['deadline'] ? h(date('d M Y', strtotime($s['deadline']))) : '—'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
