<?php
// ============================================================
// Campus Copilot — analyzer.php (Student Tool)
// Past-Paper Topic Analyzer: paste past papers to count topic
// frequencies and review stored high-frequency exam topics.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Past-Paper Topic Analyzer';
$active = 'analyzer';
require_once __DIR__ . '/includes/header.php';

$paperText = '';
$counts = [];
$topics = [];
$dbError = '';

try {
    $topics = db()->query(
        "SELECT t.*, c.code FROM topics t LEFT JOIN courses c ON t.course_id = c.id ORDER BY t.frequency DESC"
    )->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['analyze'])) {
    require_csrf();
    $paperText = trim($_POST['paper_text'] ?? '');
    if ($paperText !== '') {
        $lower = strtolower($paperText);
        foreach ($topics as $t) {
            $needle = strtolower($t['topic']);
            $n = substr_count($lower, $needle);
            if ($n > 0) {
                $counts[$t['topic']] = $n;
            }
        }
        arsort($counts);
    }
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Study</span>
            <h1 class="page-title">Past-Paper Topic Analyzer</h1>
            <p class="subtitle">Paste past examination questions to detect recurring concepts and prioritize revision.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Analyze Past-Paper Text</h2>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Paste Past Paper Questions
                    <textarea name="paper_text" rows="7" placeholder="Paste questions from past papers (e.g., Explain Amdahl Law, compare Flynn Taxonomy, JavaScript DOM)..." required><?php echo h($paperText); ?></textarea>
                </label>
                <button type="submit" name="analyze" class="btn">Analyze Topic Frequency</button>
            </form>
            <?php if ($paperText !== ''): ?>
                <h3>Detected Topic Matches</h3>
                <?php if ($counts): ?>
                    <ul class="list">
                        <?php foreach ($counts as $topicName => $n): ?>
                            <li><strong><?php echo h($topicName); ?></strong> — matched <span class="badge ok"><?php echo (int) $n; ?> time(s)</span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="hint">No indexed syllabus keywords matched. Try including full topic names from the table on the right.</p>
                <?php endif; ?>
            <?php endif; ?>
        </article>

        <article class="card">
            <h2>Indexed Topic Frequencies <span class="badge sample">SAMPLE</span></h2>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th scope="col">Course</th><th scope="col">Topic</th><th scope="col">Frequency</th></tr></thead>
                    <tbody>
                    <?php foreach ($topics as $t): ?>
                        <tr>
                            <td><strong><?php echo h($t['code'] ?: '—'); ?></strong></td>
                            <td>
                                <strong><?php echo h($t['topic']); ?></strong>
                                <?php if ($t['sample_question']): ?><div class="hint"><?php echo h($t['sample_question']); ?></div><?php endif; ?>
                            </td>
                            <td><span class="badge neutral"><?php echo (int) $t['frequency']; ?>x</span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
