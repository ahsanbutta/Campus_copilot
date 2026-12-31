<?php
// ============================================================
// Campus Copilot — lostfound.php (Student Tool)
// Campus Lost & Found Board.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Lost & Found Board';
$active = 'lostfound';
require_once __DIR__ . '/includes/header.php';

$msg = '';
$dbError = '';
$items = [];

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['post_item'])) {
        require_csrf();
        $type = $_POST['type'] === 'found' ? 'found' : 'lost';
        $item = trim($_POST['item'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $loc = trim($_POST['location'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        if ($item !== '') {
            $ins = $pdo->prepare(
                "INSERT INTO lost_found (type, item, description, location, contact, date_reported, status, is_sample)
                 VALUES (?, ?, ?, ?, ?, CURDATE(), 'open', 0)"
            );
            $ins->execute([$type, $item, $desc, $loc, $contact]);
            $msg = 'Your Lost & Found listing has been posted.';
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resolve_item'])) {
        require_csrf();
        $pdo->prepare("UPDATE lost_found SET status = 'resolved' WHERE id = ?")->execute([(int) $_POST['item_id']]);
        $msg = 'Item marked as resolved.';
    }
    $items = $pdo->query("SELECT * FROM lost_found ORDER BY status ASC, date_reported DESC")->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Campus</span>
            <h1 class="page-title">Lost &amp; Found Board</h1>
            <p class="subtitle">Report lost belongings or list found campus items so students can reconnect quickly.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Post a Lost or Found Item</h2>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <div class="form-grid">
                    <label>Report Type
                        <select name="type">
                            <option value="lost">Lost Item</option>
                            <option value="found">Found Item</option>
                        </select>
                    </label>
                    <label>Item Name <input type="text" name="item" placeholder="e.g., Scientific Calculator" required></label>
                </div>
                <label>Description <textarea name="description" rows="3" placeholder="Color, distinguishing marks, or contents..."></textarea></label>
                <div class="form-grid">
                    <label>Campus Location <input type="text" name="location" placeholder="e.g., Library 2nd Floor"></label>
                    <label>Contact Info <input type="text" name="contact" placeholder="University email or desk location"></label>
                </div>
                <button type="submit" name="post_item" class="btn">Post Listing</button>
            </form>
        </article>

        <article class="card">
            <h2>Active &amp; Recent Listings</h2>
            <ul class="list">
                <?php foreach ($items as $it): ?>
                <li>
                    <span class="badge <?php echo $it['type'] === 'lost' ? 'danger' : 'ok'; ?>"><?php echo h(strtoupper($it['type'])); ?></span>
                    <?php if ($it['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?>
                    <strong><?php echo h($it['item']); ?></strong>
                    <div class="subtitle"><?php echo h($it['description']); ?></div>
                    <div class="hint">
                        Location: <?php echo h($it['location'] ?: '—'); ?> · Contact: <?php echo h($it['contact'] ?: '—'); ?> · <?php echo h(date('d M Y', strtotime($it['date_reported']))); ?>
                    </div>
                    <?php if ($it['status'] === 'open'): ?>
                        <form method="post" class="btn-row">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="item_id" value="<?php echo (int) $it['id']; ?>">
                            <button type="submit" name="resolve_item" class="btn secondary small">Mark Resolved</button>
                        </form>
                    <?php else: ?>
                        <span class="badge neutral">Resolved</span>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
