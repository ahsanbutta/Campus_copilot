<?php
// ============================================================
// Campus Copilot — gpa.php (Student Tool)
// GPA Calculator & Final Exam Grade Predictor.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();

$layout = 'app';
$pageTitle = 'GPA Calculator & Grade Predictor';
$active = 'gpa';
require_once __DIR__ . '/includes/header.php';

function scoreToGpa($pct)
{
    if ($pct >= 85) return ['A', 4.00];
    if ($pct >= 80) return ['A-', 3.70];
    if ($pct >= 75) return ['B+', 3.30];
    if ($pct >= 70) return ['B', 3.00];
    if ($pct >= 65) return ['B-', 2.70];
    if ($pct >= 60) return ['C+', 2.30];
    if ($pct >= 55) return ['C', 2.00];
    if ($pct >= 50) return ['D', 1.50];
    return ['F', 0.00];
}

$msg = '';
$dbError = '';
$courses = [];
$selectedCourseId = isset($_GET['course_id']) ? (int) $_GET['course_id'] : 0;
$rows = [];
$earnedWeight = 0.0;
$completedWeight = 0.0;
$finalWeight = 0.0;
$finalTotal = 100.0;

try {
    $pdo = db();
    $courses = $pdo->query("SELECT id, code, title FROM courses ORDER BY code ASC")->fetchAll();
    if ($selectedCourseId === 0 && $courses) {
        $selectedCourseId = (int) $courses[0]['id'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_grade'])) {
        require_csrf();
        $cid = (int) $_POST['course_id'];
        $assessment = trim($_POST['assessment'] ?? '');
        $obt = $_POST['marks_obtained'] !== '' ? (float) $_POST['marks_obtained'] : null;
        $tot = (float) $_POST['total_marks'];
        $wt = (float) $_POST['weightage'];
        if ($assessment !== '' && $tot > 0 && $wt > 0) {
            $ins = $pdo->prepare(
                "INSERT INTO grades (course_id, assessment, marks_obtained, total_marks, weightage, is_sample)
                 VALUES (?, ?, ?, ?, ?, 0)"
            );
            $ins->execute([$cid, $assessment, $obt, $tot, $wt]);
            $selectedCourseId = $cid;
            $msg = 'Assessment score saved.';
        }
    }

    $st = $pdo->prepare("SELECT * FROM grades WHERE course_id = ? ORDER BY id ASC");
    $st->execute([$selectedCourseId]);
    $rows = $st->fetchAll();

    foreach ($rows as $r) {
        if ($r['marks_obtained'] !== null && (float) $r['total_marks'] > 0) {
            $earnedWeight += ((float) $r['marks_obtained'] / (float) $r['total_marks']) * (float) $r['weightage'];
            $completedWeight += (float) $r['weightage'];
        } elseif (strtolower($r['assessment']) === 'final') {
            $finalWeight = (float) $r['weightage'];
            $finalTotal = (float) $r['total_marks'] ?: 100.0;
        }
    }
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

$currentPct = $completedWeight > 0 ? round(($earnedWeight / $completedWeight) * 100, 1) : 0;
[$letter, $gpaVal] = scoreToGpa($currentPct);
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Tools Hub · Academic</span>
            <h1 class="page-title">GPA Calculator &amp; Grade Predictor</h1>
            <p class="subtitle">Track weighted assessments and compute the exact final-exam score needed for your target grade.</p>
        </div>
        <a href="tools.php" class="btn secondary small">&larr; Back to Tools Hub</a>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="card">
        <form method="get" class="form">
            <div class="form-grid">
                <label>Select Course
                    <select name="course_id" onchange="this.form.submit()">
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) $c['id'] === $selectedCourseId ? 'selected' : ''; ?>>
                                <?php echo h($c['code']); ?> — <?php echo h($c['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
        </form>
    </section>

    <section class="grid-2">
        <article class="card">
            <h2>Current Standing</h2>
            <p class="big"><?php echo h($currentPct); ?>% &middot; Grade <?php echo h($letter); ?> (<?php echo number_format($gpaVal, 2); ?> GPA)</p>
            <p class="subtitle">Earned <strong><?php echo round($earnedWeight, 2); ?></strong> weighted points out of <strong><?php echo round($completedWeight, 2); ?>%</strong> completed weightage.</p>
            <?php if ($finalWeight > 0): ?>
                <h3>Final Exam Grade Predictor (Final Weight: <?php echo (float) $finalWeight; ?>%)</h3>
                <ul class="list">
                    <?php foreach (['A (85%)' => 85, 'A- (80%)' => 80, 'B+ (75%)' => 75, 'B (70%)' => 70] as $lbl => $target):
                        $neededWeight = $target - $earnedWeight;
                        $neededFinalMarks = ($neededWeight / $finalWeight) * $finalTotal;
                    ?>
                        <li>
                            <strong><?php echo h($lbl); ?>:</strong>
                            <?php if ($neededFinalMarks <= 0): ?>
                                <span class="badge ok">Already Secured</span>
                            <?php elseif ($neededFinalMarks > $finalTotal): ?>
                                <span class="badge danger">Not mathematically reachable (needs <?php echo round($neededFinalMarks, 1); ?>/<?php echo (int) $finalTotal; ?>)</span>
                            <?php else: ?>
                                Need <strong><?php echo round($neededFinalMarks, 1); ?> / <?php echo (int) $finalTotal; ?></strong> in the final exam.
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>

        <article class="card">
            <h2>Add Assessment Score</h2>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="course_id" value="<?php echo (int) $selectedCourseId; ?>">
                <label>Assessment Name <input type="text" name="assessment" placeholder="e.g., Midterm, Quiz 1, Final" required></label>
                <div class="form-grid-3">
                    <label>Obtained (optional) <input type="number" step="0.5" name="marks_obtained"></label>
                    <label>Total Marks <input type="number" step="0.5" name="total_marks" value="100" required></label>
                    <label>Weightage (%) <input type="number" step="0.5" name="weightage" value="20" required></label>
                </div>
                <button type="submit" name="add_grade" class="btn">Save Assessment</button>
            </form>
        </article>
    </section>

    <section class="card">
        <h2>Recorded Assessments</h2>
        <?php if (!$rows): ?>
            <p class="subtitle">No assessments recorded for this course yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th scope="col">Assessment</th><th scope="col">Marks</th><th scope="col">Weightage</th><th scope="col">Weighted Earned</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r):
                        $wEarned = ($r['marks_obtained'] !== null && $r['total_marks'] > 0)
                            ? round(($r['marks_obtained'] / $r['total_marks']) * $r['weightage'], 2) : null;
                    ?>
                        <tr>
                            <td><?php echo h(ucfirst($r['assessment'])); ?> <?php if ($r['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?></td>
                            <td><?php echo $r['marks_obtained'] !== null ? h($r['marks_obtained']) . ' / ' . h($r['total_marks']) : 'Pending / ' . h($r['total_marks']); ?></td>
                            <td><?php echo h($r['weightage']); ?>%</td>
                            <td><?php echo $wEarned !== null ? h($wEarned) . '%' : '—'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
