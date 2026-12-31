<?php
// ============================================================
// Campus Copilot — explainer.php (Student Tool)
// Notes Explainer + 5-Question Quiz Generator.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/study_tools.php';

$layout = 'app';
$pageTitle = 'Notes Explainer & Quiz';
$active = 'explainer';
require_once __DIR__ . '/includes/header.php';

$notes = '';
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['explain'])) {
    require_csrf();
    $notes = trim($_POST['notes'] ?? '');
    if ($notes !== '') {
        $result = explainNotes($notes);
    }
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Study</span>
            <h1 class="page-title">Notes Explainer &amp; Quiz</h1>
            <p class="subtitle">Paste lecture notes to extract key takeaways and generate five self-test quiz questions.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <section class="card">
        <form method="post" class="form">
            <?php echo csrf_field(); ?>
            <label>Lecture Notes
                <textarea name="notes" rows="7" placeholder="Paste your lecture notes or textbook paragraph here..." required><?php echo h($notes); ?></textarea>
            </label>
            <button type="submit" name="explain" class="btn">Summarize &amp; Generate 5-Question Quiz</button>
        </form>
    </section>

    <?php if ($result): ?>
    <section class="grid-2">
        <article class="card">
            <h2>Key Summary Points</h2>
            <ul class="list">
                <?php foreach ($result['summary'] as $s): ?>
                    <li><?php echo h($s); ?></li>
                <?php endforeach; ?>
            </ul>
        </article>
        <article class="card">
            <h2>5-Question Revision Quiz</h2>
            <ol class="list">
                <?php foreach ($result['quiz'] as $i => $q): ?>
                    <li><strong>Q<?php echo $i + 1; ?>.</strong> <?php echo h($q); ?></li>
                <?php endforeach; ?>
            </ol>
        </article>
    </section>
    <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
