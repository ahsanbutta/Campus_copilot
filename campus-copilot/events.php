<?php
// ============================================================
// Campus Copilot — events.php (Student Tool)
// Campus Events: browse, register, and track certificates.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$user = current_user();

$layout = 'app';
$pageTitle = 'Campus Events';
$active = 'events';
require_once __DIR__ . '/includes/header.php';

$msg = '';
$dbError = '';
$events = [];
$regs = [];

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_event'])) {
        require_csrf();
        $eid = (int) $_POST['event_id'];
        $ins = $pdo->prepare("INSERT INTO event_registrations (event_id, student_name, roll_no, certificate) VALUES (?, ?, ?, 'pending')");
        $ins->execute([$eid, $user['name'], $user['roll_no']]);
        $msg = 'You have been registered for the event.';
    }
    $events = $pdo->query("SELECT * FROM events ORDER BY event_date ASC")->fetchAll();
    $st = $pdo->prepare(
        "SELECT r.*, e.title, e.event_date FROM event_registrations r
         LEFT JOIN events e ON r.event_id = e.id
         WHERE r.roll_no = ? ORDER BY r.registered_at DESC"
    );
    $st->execute([$user['roll_no']]);
    $regs = $st->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Campus</span>
            <h1 class="page-title">Campus Events</h1>
            <p class="subtitle">Browse campus seminars and competitions, register online, and track certificate issuance.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Upcoming Events</h2>
            <ul class="list">
                <?php foreach ($events as $ev): ?>
                <li>
                    <strong><?php echo h($ev['title']); ?></strong>
                    <?php if ($ev['is_sample']): ?> <span class="badge sample">SAMPLE</span><?php endif; ?>
                    <div class="hint"><?php echo h(date('d M Y', strtotime($ev['event_date']))); ?> · <?php echo h($ev['venue']); ?></div>
                    <p class="subtitle"><?php echo h($ev['description']); ?></p>
                    <form method="post" class="btn-row">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="event_id" value="<?php echo (int) $ev['id']; ?>">
                        <button type="submit" name="register_event" class="btn small">Register Now</button>
                    </form>
                </li>
                <?php endforeach; ?>
            </ul>
        </article>

        <article class="card">
            <h2>My Registrations &amp; Certificates</h2>
            <?php if (!$regs): ?>
                <p class="subtitle">You have not registered for any events yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl">
                        <thead><tr><th scope="col">Event</th><th scope="col">Date</th><th scope="col">Certificate</th></tr></thead>
                        <tbody>
                        <?php foreach ($regs as $r): ?>
                            <tr>
                                <td><strong><?php echo h($r['title']); ?></strong></td>
                                <td><?php echo $r['event_date'] ? h(date('d M Y', strtotime($r['event_date']))) : '—'; ?></td>
                                <td><span class="badge <?php echo $r['certificate'] === 'issued' ? 'ok' : 'warn'; ?>"><?php echo h(ucfirst($r['certificate'])); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
