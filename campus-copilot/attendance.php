<?php
// ============================================================
// Campus Copilot — attendance.php (LMS Workspace)
// Per-lecture Present/Absent marking, per-subject attendance %,
// and automatic warnings whenever attendance drops below 75%.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Attendance';
$active = 'attendance';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/notifications.php';

function attCalcLocal($attended, $total, $target = 0.75)
{
    $pct = $total > 0 ? $attended / $total : 0;
    if ($pct >= $target) {
        $canMiss = (int) floor($attended / $target - $total);
        return ['pct' => $pct, 'canMiss' => max(0, $canMiss), 'need' => 0];
    }
    $need = (int) ceil(($target * $total - $attended) / (1 - $target));
    return ['pct' => $pct, 'canMiss' => 0, 'need' => max(0, $need)];
}

$msg = '';
$msgError = '';
$dbError = '';
$courses = [];
$records = [];
$recentLogs = [];

try {
    $pdo = db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_lecture'])) {
        require_csrf();
        $courseId = (int) $_POST['course_id'];
        $status = $_POST['lecture_status'] ?? '';
        if (!in_array($status, ['present', 'absent'], true)) {
            $msgError = 'Please choose Present or Absent.';
        } else {
            $st = $pdo->prepare("SELECT * FROM attendance WHERE course_id = ? AND user_id = ?");
            $st->execute([$courseId, $uid]);
            $row = $st->fetch();
            if ($row) {
                $attended = (int) $row['attended'] + ($status === 'present' ? 1 : 0);
                $total = (int) $row['total'] + 1;
                $up = $pdo->prepare("UPDATE attendance SET attended = ?, total = ?, is_sample = 0 WHERE course_id = ? AND user_id = ?");
                $up->execute([$attended, $total, $courseId, $uid]);
            } else {
                $attended = $status === 'present' ? 1 : 0;
                $total = 1;
                $ins = $pdo->prepare("INSERT INTO attendance (user_id, course_id, attended, total, is_sample) VALUES (?, ?, ?, ?, 0)");
                $ins->execute([$uid, $courseId, $attended, $total]);
            }
            $log = $pdo->prepare("INSERT INTO attendance_log (user_id, course_id, lecture_date, status) VALUES (?, ?, CURDATE(), ?)");
            $log->execute([$uid, $courseId, $status]);

            $c = $pdo->prepare("SELECT code FROM courses WHERE id = ?");
            $c->execute([$courseId]);
            $code = $c->fetchColumn() ?: 'Course';
            $pct = $total > 0 ? $attended / $total : 0;
            $label = ucfirst($status);
            notifyCreate($pdo, 'attendance', "Marked {$label} — {$code}",
                "{$code} lecture marked {$label} (" . date('d-m-Y') . "). Standing: {$attended}/{$total} (" . round($pct * 100, 1) . "%).",
                'attendance.php', 0, $uid);
            generateAttendanceAlert($pdo, $code, $pct, $attended, $total, $uid);
            $msg = "Marked {$label} for {$code}. Current attendance: {$attended}/{$total} (" . round($pct * 100, 1) . "%).";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_att'])) {
        require_csrf();
        $courseId = (int) $_POST['course_id'];
        $attended = (int) $_POST['attended'];
        $total = (int) $_POST['total'];
        if ($attended < 0 || $total < 0 || $attended > $total) {
            $msgError = 'Attended lectures cannot exceed total lectures or be negative.';
        } else {
            $st = $pdo->prepare("SELECT id FROM attendance WHERE course_id = ? AND user_id = ?");
            $st->execute([$courseId, $uid]);
            if ($st->fetch()) {
                $up = $pdo->prepare("UPDATE attendance SET attended = ?, total = ?, is_sample = 0 WHERE course_id = ? AND user_id = ?");
                $up->execute([$attended, $total, $courseId, $uid]);
            } else {
                $ins = $pdo->prepare("INSERT INTO attendance (user_id, course_id, attended, total, is_sample) VALUES (?, ?, ?, ?, 0)");
                $ins->execute([$uid, $courseId, $attended, $total]);
            }
            $c = $pdo->prepare("SELECT code FROM courses WHERE id = ?");
            $c->execute([$courseId]);
            $code = $c->fetchColumn() ?: 'Course';
            $pct = $total > 0 ? $attended / $total : 0;
            generateAttendanceAlert($pdo, $code, $pct, $attended, $total, $uid);
            $msg = "Saved attendance for {$code}: {$attended}/{$total} (" . round($pct * 100, 1) . "%).";
        }
    }

    $courses = $pdo->query("SELECT id, code, title FROM courses ORDER BY code ASC")->fetchAll();
    $rStmt = $pdo->prepare(
        "SELECT a.*, c.code, c.title FROM attendance a
         LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.user_id = ? ORDER BY c.code ASC"
    );
    $rStmt->execute([$uid]);
    $records = $rStmt->fetchAll();

    $lStmt = $pdo->prepare(
        "SELECT l.*, c.code FROM attendance_log l
         LEFT JOIN courses c ON l.course_id = c.id
         WHERE l.user_id = ? ORDER BY l.created_at DESC LIMIT 10"
    );
    $lStmt->execute([$uid]);
    $recentLogs = $lStmt->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Academic Policy · 75% Minimum</span>
            <h1 class="page-title">Attendance Tracker</h1>
            <p class="subtitle">Mark lectures Present or Absent and monitor your per-subject standing against the 75% threshold.</p>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>Mark Today's Lecture</h2>
            <p class="subtitle">Each check-in updates your subject total and logs a notification in your inbox.</p>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Course
                    <select name="course_id" required>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"><?php echo h($c['code']); ?> — <?php echo h($c['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="btn-row">
                    <button type="submit" name="mark_lecture" value="1" onclick="this.form.lecture_status.value='present'" class="btn">Mark Present</button>
                    <button type="submit" name="mark_lecture" value="1" onclick="this.form.lecture_status.value='absent'" class="btn secondary">Mark Absent</button>
                    <input type="hidden" name="lecture_status" value="present">
                </div>
            </form>
        </article>

        <article class="card">
            <h2>Update Totals Directly</h2>
            <p class="subtitle">Sync existing attended/total counts from CMS for any course.</p>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <label>Course
                    <select name="course_id" required>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"><?php echo h($c['code']); ?> — <?php echo h($c['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="form-grid">
                    <label>Attended <input type="number" name="attended" min="0" required></label>
                    <label>Total Lectures <input type="number" name="total" min="0" required></label>
                </div>
                <button type="submit" name="save_att" class="btn secondary">Save Totals</button>
            </form>
        </article>
    </section>

    <section class="card">
        <h2>Attendance by Subject</h2>
        <?php if (!$records): ?>
            <p class="subtitle">No attendance recorded yet. Use the form above to mark your first lecture.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr><th scope="col">Course</th><th scope="col">Attended / Total</th><th scope="col">Percentage</th><th scope="col">75% Standing</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($records as $r):
                        $calc = attCalcLocal((int) $r['attended'], (int) $r['total']);
                        $pct = round($calc['pct'] * 100, 1);
                        $low = ($r['total'] > 0 && $pct < 75);
                    ?>
                        <tr>
                            <td><strong><?php echo h($r['code']); ?></strong> — <?php echo h($r['title']); ?></td>
                            <td><?php echo (int) $r['attended']; ?> / <?php echo (int) $r['total']; ?></td>
                            <td><strong><?php echo h($pct); ?>%</strong></td>
                            <td>
                                <?php if ($low): ?>
                                    <span class="badge danger">Below 75% Warning</span>
                                    <span class="hint">Attend next <?php echo (int) $calc['need']; ?> lecture(s) in a row to reach 75%.</span>
                                <?php else: ?>
                                    <span class="badge ok">Safe (≥75%)</span>
                                    <span class="hint">Buffer: can miss up to <?php echo (int) $calc['canMiss']; ?> lecture(s).</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($recentLogs): ?>
    <section class="card">
        <h2>Recent Check-In Log</h2>
        <div class="table-wrap">
            <table class="tbl">
                <thead>
                    <tr><th scope="col">Date</th><th scope="col">Course</th><th scope="col">Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($recentLogs as $l): ?>
                    <tr>
                        <td><?php echo h(date('d-m-Y', strtotime($l['lecture_date']))); ?></td>
                        <td><strong><?php echo h($l['code'] ?: 'Course'); ?></strong></td>
                        <td><span class="badge <?php echo $l['status'] === 'present' ? 'ok' : 'danger'; ?>"><?php echo h(ucfirst($l['status'])); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
