<?php
// ============================================================
// Campus Copilot — planner.php (Student Tool)
// Date-Sheet Study Planner: add exam dates & topics, get a
// structured day-by-day revision schedule.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'Date-Sheet Study Planner';
$active = 'planner';
require_once __DIR__ . '/includes/header.php';

$msg = '';
$dbError = '';
$courses = [];
$exams = [];
$plan = [];

try {
    $pdo = db();
    $courses = $pdo->query("SELECT id, code, title FROM courses ORDER BY code ASC")->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_exam'])) {
        require_csrf();
        $cid = $_POST['course_id'] !== '' ? (int) $_POST['course_id'] : null;
        $title = trim($_POST['exam_title'] ?? '');
        $date = trim($_POST['exam_date'] ?? '');
        $topics = trim($_POST['topics'] ?? '');
        if ($title !== '' && $date !== '') {
            $ins = $pdo->prepare("INSERT INTO exams (course_id, exam_title, exam_date, topics, is_sample) VALUES (?, ?, ?, ?, 0)");
            $ins->execute([$cid, $title, $date, $topics]);
            $msg = 'Exam added to your date sheet.';
        }
    }

    $exams = $pdo->query(
        "SELECT e.*, c.code FROM exams e LEFT JOIN courses c ON e.course_id = c.id ORDER BY e.exam_date ASC"
    )->fetchAll();

    $today = date('Y-m-d');
    foreach ($exams as $ex) {
        if ($ex['exam_date'] < $today) continue;
        $daysLeft = max(1, (int) round((strtotime($ex['exam_date']) - strtotime($today)) / 86400));
        $topicList = array_values(array_filter(array_map('trim', explode(',', (string) $ex['topics']))));
        if (!$topicList) $topicList = ['Full Syllabus Review'];
        $perDay = max(1, (int) ceil(count($topicList) / min($daysLeft, 7)));
        $chunks = array_chunk($topicList, $perDay);
        foreach ($chunks as $i => $chunk) {
            $studyDate = date('Y-m-d', strtotime("+{$i} days"));
            if ($studyDate <= $ex['exam_date']) {
                $plan[] = [
                    'date' => $studyDate,
                    'exam' => $ex['exam_title'],
                    'topics' => implode(', ', $chunk),
                    'is_sample' => (int) $ex['is_sample'],
                ];
            }
        }
    }
    usort($plan, function ($a, $b) { return strcmp($a['date'], $b['date']); });
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Study</span>
            <h1 class="page-title">Date-Sheet Study Planner</h1>
            <p class="subtitle">Enter your official exam dates and topics to generate a balanced day-by-day revision plan.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Add Exam to Date Sheet</h2>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Course
                    <select name="course_id">
                        <option value="">General</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"><?php echo h($c['code']); ?> — <?php echo h($c['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Exam Title <input type="text" name="exam_title" placeholder="e.g., COMP340 Final Exam" required></label>
                <label>Exam Date <input type="date" name="exam_date" required></label>
                <label>Topics (comma-separated) <textarea name="topics" rows="3" placeholder="Amdahl Law, Flynn Taxonomy, Load Balancing"></textarea></label>
                <button type="submit" name="add_exam" class="btn">Add Exam</button>
            </form>
        </article>

        <article class="card">
            <h2>Upcoming Exams</h2>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th scope="col">Exam</th><th scope="col">Date</th><th scope="col">Topics</th></tr></thead>
                    <tbody>
                    <?php foreach ($exams as $ex): ?>
                        <tr>
                            <td><strong><?php echo h($ex['exam_title']); ?></strong> <?php if ($ex['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?></td>
                            <td><?php echo h(date('d M Y', strtotime($ex['exam_date']))); ?></td>
                            <td class="hint"><?php echo h($ex['topics'] ?: '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </article>
    </section>

    <section class="card">
        <h2>Generated Day-by-Day Revision Schedule</h2>
        <?php if (!$plan): ?>
            <p class="subtitle">Add upcoming exam dates above to build your study schedule.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th scope="col">Study Date</th><th scope="col">Exam</th><th scope="col">Focus Topics</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($plan, 0, 14) as $p): ?>
                        <tr>
                            <td><strong><?php echo h(date('D, d M Y', strtotime($p['date']))); ?></strong></td>
                            <td><?php echo h($p['exam']); ?> <?php if ($p['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?></td>
                            <td><?php echo h($p['topics']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
