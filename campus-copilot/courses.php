<?php
// ============================================================
// Campus Copilot — courses.php (LMS Workspace)
// Verified BSCS courses and faculty instructors.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Courses';
$active = 'courses';
require_once __DIR__ . '/includes/header.php';

$courses = [];
$dbError = '';
try {
    $courses = db()->query("SELECT * FROM courses ORDER BY code ASC")->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Minhaj University Lahore · BSCS</span>
            <h1 class="page-title">Enrolled Courses</h1>
            <p class="subtitle">Verified course list and instructors. Check cms.mul.edu.pk for any unconfirmed course titles.</p>
        </div>
        <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="btn secondary small">Open MUL CMS &rarr;</a>
    </div>

    <?php if ($dbError): ?>
        <div class="alert error">Database error: <?php echo h($dbError); ?></div>
    <?php else: ?>
        <section class="card">
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr><th scope="col">Code</th><th scope="col">Course Title</th><th scope="col">Instructor</th><th scope="col">Notes</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($courses as $c): ?>
                        <tr>
                            <td><strong><?php echo h($c['code']); ?></strong></td>
                            <td><?php echo h($c['title']); ?></td>
                            <td><?php echo h($c['teacher'] ?: 'Verify on CMS'); ?></td>
                            <td class="hint"><?php echo h($c['note'] ?: '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
