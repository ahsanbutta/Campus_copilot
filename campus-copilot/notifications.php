<?php
// ============================================================
// Campus Copilot — notifications.php (LMS Workspace)
// Unified Notifications Inbox with read/unread state & filtering.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Notifications';
$active = 'notifications';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/notifications.php';

$msg = '';
$dbError = '';
$filter = $_GET['type'] ?? 'all';
$rows = [];

try {
    $pdo = db();
    generateLectureReminders($pdo, $uid);
    generateAssignmentAlerts($pdo);
    generateFeeAlerts($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        if (isset($_POST['mark_all_read'])) {
            $st = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE is_read = 0 AND (user_id = ? OR user_id IS NULL)");
            $st->execute([$uid]);
            $msg = 'All notifications marked as read.';
        } elseif (isset($_POST['mark_read'])) {
            $st = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND (user_id = ? OR user_id IS NULL)");
            $st->execute([(int) $_POST['notif_id'], $uid]);
            $msg = 'Notification marked as read.';
        }
    }

    $validTypes = ['lecture', 'attendance', 'assignment', 'fee', 'complaint', 'announcement'];
    if (in_array($filter, $validTypes, true)) {
        $st = $pdo->prepare(
            "SELECT * FROM notifications WHERE type = ? AND (user_id = ? OR user_id IS NULL) ORDER BY is_read ASC, created_at DESC LIMIT 60"
        );
        $st->execute([$filter, $uid]);
    } else {
        $filter = 'all';
        $st = $pdo->prepare(
            "SELECT * FROM notifications WHERE (user_id = ? OR user_id IS NULL) ORDER BY is_read ASC, created_at DESC LIMIT 60"
        );
        $st->execute([$uid]);
    }
    $rows = $st->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Unified Inbox</span>
            <h1 class="page-title">Notifications</h1>
            <p class="subtitle">Lecture reminders (10 min prior), attendance alerts, assignment deadlines, fee reminders, complaint updates, and announcements.</p>
        </div>
        <form method="post">
            <?php echo csrf_field(); ?>
            <button type="submit" name="mark_all_read" class="btn secondary small">Mark All as Read</button>
        </form>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <div class="chips" role="navigation" aria-label="Filter notifications">
        <?php foreach (['all' => 'All', 'lecture' => 'Lectures', 'attendance' => 'Attendance', 'assignment' => 'Assignments', 'fee' => 'Fees', 'complaint' => 'Complaints', 'announcement' => 'Announcements'] as $k => $lbl): ?>
            <a href="notifications.php?type=<?php echo h($k); ?>" class="chip<?php echo $filter === $k ? ' active' : ''; ?>"><?php echo h($lbl); ?></a>
        <?php endforeach; ?>
    </div>

    <section class="card">
        <?php if (!$rows): ?>
            <p class="subtitle">No notifications in this category yet.</p>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($rows as $n): ?>
                <li class="<?php echo !$n['is_read'] ? 'notif-unread' : ''; ?>">
                    <div class="page-head">
                        <div>
                            <span class="badge <?php echo !$n['is_read'] ? 'warn' : 'neutral'; ?>"><?php echo h(ucfirst($n['type'])); ?></span>
                            <?php if ($n['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?>
                            <strong><?php echo h($n['title']); ?></strong>
                            <div class="subtitle"><?php echo h($n['body']); ?></div>
                            <small class="hint"><?php echo h(date('d M Y, H:i', strtotime($n['created_at']))); ?></small>
                        </div>
                        <div class="page-actions">
                            <?php if (!empty($n['link'])): ?>
                                <a href="<?php echo h($n['link']); ?>" class="btn secondary small">Open</a>
                            <?php endif; ?>
                            <?php if (!$n['is_read']): ?>
                                <form method="post" class="form-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="notif_id" value="<?php echo (int) $n['id']; ?>">
                                    <button type="submit" name="mark_read" class="btn small">Mark Read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
