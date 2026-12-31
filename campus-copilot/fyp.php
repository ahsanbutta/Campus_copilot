<?php
// ============================================================
// Campus Copilot — fyp.php (Student Tool)
// FYP Idea Generator & Faculty Supervisor Directory.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'FYP Idea Generator';
$active = 'fyp';
require_once __DIR__ . '/includes/header.php';

$query = trim($_GET['q'] ?? '');
$ideas = [];
$supervisors = [];
$dbError = '';

try {
    $pdo = db();
    if ($query !== '') {
        $like = '%' . $query . '%';
        $st = $pdo->prepare(
            "SELECT * FROM fyp_ideas WHERE title LIKE ? OR description LIKE ? OR skills LIKE ? OR category LIKE ?"
        );
        $st->execute([$like, $like, $like, $like]);
        $ideas = $st->fetchAll();
    } else {
        $ideas = $pdo->query("SELECT * FROM fyp_ideas ORDER BY id ASC")->fetchAll();
    }
    $supervisors = $pdo->query("SELECT * FROM supervisors ORDER BY is_sample ASC, name ASC")->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Projects</span>
            <h1 class="page-title">FYP Idea Generator</h1>
            <p class="subtitle">Filter Final Year Project ideas by skills or domain and browse verified department faculty.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="card">
        <form method="get" class="form">
            <div class="form-grid">
                <label>Filter by Skill, Tech Stack, or Domain
                    <input type="text" name="q" value="<?php echo h($query); ?>" placeholder="e.g., AI, PHP, Web, Analytics">
                </label>
            </div>
            <div class="btn-row">
                <button type="submit" class="btn small">Find Matching Ideas</button>
                <?php if ($query !== ''): ?><a href="fyp.php" class="btn secondary small">Reset</a><?php endif; ?>
            </div>
        </form>
    </section>

    <section class="grid-2">
        <article class="card">
            <h2>Project Ideas</h2>
            <?php if (!$ideas): ?>
                <p class="subtitle">No ideas matched "<?php echo h($query); ?>". Try a broader keyword.</p>
            <?php else: ?>
                <?php foreach ($ideas as $idea): ?>
                    <div class="idea">
                        <h3><?php echo h($idea['title']); ?> <span class="badge neutral"><?php echo h($idea['category']); ?></span></h3>
                        <p class="subtitle"><?php echo h($idea['description']); ?></p>
                        <p class="hint"><strong>Skills:</strong> <?php echo h($idea['skills']); ?> · <strong>Stack:</strong> <?php echo h($idea['tech_stack']); ?></p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </article>

        <article class="card">
            <h2>Faculty Supervisors</h2>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th scope="col">Name</th><th scope="col">Area / Course</th></tr></thead>
                    <tbody>
                    <?php foreach ($supervisors as $s): ?>
                        <tr>
                            <td><strong><?php echo h($s['name']); ?></strong> <?php if ($s['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?></td>
                            <td class="hint"><?php echo h($s['expertise']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
