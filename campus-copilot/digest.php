<?php
// ============================================================
// Campus Copilot — digest.php (Student Tool)
// Daily Digest: concise summary of today's classes, pending
// assignments, fee countdown, and recent announcements.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Daily Digest';
$active = 'digest';
require_once __DIR__ . '/includes/header.php';

$today = date('Y-m-d');
$todayNum = (int) date('N');
$lectures = [];
$pending = [];
$fee = null;
$announcements = [];
$dbError = '';

try {
    $pdo = db();
    $pdo->exec("UPDATE complaints SET status = 'escalated' WHERE status = 'open' AND created_at < NOW() - INTERVAL 3 DAY");

    if ($todayNum !== 7) {
        $st = $pdo->prepare(
            "SELECT t.*, c.code, c.title FROM timetable t LEFT JOIN courses c ON t.course_id = c.id
             WHERE t.user_id = ? AND t.day_of_week = ? ORDER BY t.start_time ASC"
        );
        $st->execute([$uid, $todayNum]);
        $lectures = $st->fetchAll();
    }
    $pending = $pdo->query(
        "SELECT a.*, c.code FROM assignments a LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.status = 'pending' ORDER BY a.due_date ASC"
    )->fetchAll();
    $fee = $pdo->query("SELECT * FROM fees ORDER BY due_date ASC LIMIT 1")->fetch();
    $announcements = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 3")->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Daily Briefing · <?php echo h(date('l, d M Y')); ?></span>
            <h1 class="page-title">Daily Digest</h1>
            <p class="subtitle">A consolidated snapshot of your day across classes, deadlines, fees, and campus notices.</p>
        </div>
        <a href="dashboard.php" class="btn secondary small">&larr; Back to Dashboard</a>
    </div>

    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Today's Classes</h2>
            <?php if (!$lectures): ?>
                <p class="subtitle">No classes scheduled today. <a href="timetable.php">Manage Timetable &rarr;</a></p>
            <?php else: ?>
                <ul class="list">
                    <?php foreach ($lectures as $l): ?>
                        <li><strong><?php echo h(substr($l['start_time'], 0, 5)); ?>–<?php echo h(substr($l['end_time'], 0, 5)); ?></strong> · <?php echo h($l['code']); ?> (Room <?php echo h($l['room']); ?>)</li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>

        <article class="card">
            <h2>Pending Assignments</h2>
            <?php if (!$pending): ?>
                <p class="subtitle">All assignments submitted.</p>
            <?php else: ?>
                <ul class="list">
                    <?php foreach ($pending as $a): ?>
                        <li><strong><?php echo h($a['title']); ?></strong> <?php if ($a['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?> — Due <?php echo $a['due_date'] ? h(date('d M Y', strtotime($a['due_date']))) : 'TBA'; ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>

        <article class="card fee-card">
            <h2>Fee Challan Status</h2>
            <?php if ($fee): ?>
                <p><strong><?php echo h($fee['title']); ?></strong> is due on <strong><?php echo h(date('d M Y', strtotime($fee['due_date']))); ?></strong>. Verify exact amount on cms.mul.edu.pk.</p>
            <?php else: ?>
                <p class="subtitle">No fee reminders active.</p>
            <?php endif; ?>
        </article>

        <article class="card">
            <h2>Recent Announcements</h2>
            <ul class="list">
                <?php foreach ($announcements as $an): ?>
                    <li><strong><?php echo h($an['title']); ?></strong> <small class="hint">(<?php echo h(date('d M Y', strtotime($an['created_at']))); ?>)</small><div class="subtitle"><?php echo h($an['body']); ?></div></li>
                <?php endforeach; ?>
            </ul>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
