<?php
// ============================================================
// Campus Copilot — timetable.php (LMS Workspace)
// Private per-student weekly timetable (Monday–Saturday),
// today's lectures, and live "In Progress / Next Lecture" status.
// New students start with an empty timetable and an add prompt.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Timetable';
$active = 'timetable';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/notifications.php';
require_once __DIR__ . '/includes/sections.php';

$msg = '';
$msgError = '';
$dayNames = [
    1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday',
    4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
];
$todayNum = (int) date('N');
$nowTime = date('H:i:s');
$editLecture = null;
$courses = [];
$rows = [];
$todayLectures = [];
$nowLecture = null;
$nextLecture = null;
$nextMins = null;
$dbError = '';

try {
    $pdo = db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_lecture'])) {
        require_csrf();
        $courseId = (int) $_POST['course_id'];
        $day = (int) $_POST['day_of_week'];
        $start = trim($_POST['start_time']);
        $end = trim($_POST['end_time']);
        $room = trim($_POST['room']);
        if ($day < 1 || $day > 6 || $start === '' || $end === '' || $start >= $end) {
            $msgError = 'Please select a valid day (Monday–Saturday) and ensure End Time is after Start Time.';
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO timetable (user_id, course_id, day_of_week, start_time, end_time, room, is_sample)
                 VALUES (?, ?, ?, ?, ?, ?, 0)"
            );
            $ins->execute([$uid, $courseId, $day, $start, $end, $room !== '' ? $room : 'TBA']);
            $msg = 'Lecture added to your personal timetable.';
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_lecture'])) {
        require_csrf();
        $lecId = (int) $_POST['lecture_id'];
        $courseId = (int) $_POST['course_id'];
        $day = (int) $_POST['day_of_week'];
        $start = trim($_POST['start_time']);
        $end = trim($_POST['end_time']);
        $room = trim($_POST['room']);
        if ($day < 1 || $day > 6 || $start === '' || $end === '' || $start >= $end) {
            $msgError = 'Please enter a valid day and time range.';
        } else {
            $up = $pdo->prepare(
                "UPDATE timetable SET course_id = ?, day_of_week = ?, start_time = ?, end_time = ?, room = ?
                 WHERE id = ? AND user_id = ?"
            );
            $up->execute([$courseId, $day, $start, $end, $room !== '' ? $room : 'TBA', $lecId, $uid]);
            $msg = $up->rowCount() > 0 ? 'Lecture updated.' : 'Lecture not found in your timetable.';
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_lecture'])) {
        require_csrf();
        $del = $pdo->prepare("DELETE FROM timetable WHERE id = ? AND user_id = ?");
        $del->execute([(int) $_POST['lecture_id'], $uid]);
        $msg = $del->rowCount() > 0 ? 'Lecture removed from your timetable.' : 'Lecture not found.';
    }

    if (isset($_GET['edit'])) {
        $eStmt = $pdo->prepare("SELECT * FROM timetable WHERE id = ? AND user_id = ? LIMIT 1");
        $eStmt->execute([(int) $_GET['edit'], $uid]);
        $editLecture = $eStmt->fetch();
        if (!$editLecture) {
            http_response_code(403);
            $msgError = 'Access denied (403): You can only view or edit lectures in your own timetable.';
        }
    }

    generateLectureReminders($pdo, $uid);

    $courses = $pdo->query("SELECT id, code, title FROM courses ORDER BY code ASC")->fetchAll();
    $userSection = get_user_section($pdo, $uid);
    $rows = get_merged_timetable($pdo, $uid);

    foreach ($rows as $r) {
        if ((int) $r['day_of_week'] === $todayNum) {
            $todayLectures[] = $r;
            if ($r['start_time'] <= $nowTime && $nowTime < $r['end_time']) {
                $nowLecture = $r;
            } elseif ($r['start_time'] > $nowTime && $nextLecture === null) {
                $nextLecture = $r;
                $nextMins = (int) round((strtotime(date('Y-m-d') . ' ' . $r['start_time']) - time()) / 60);
            }
        }
    }
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

$byDay = [];
foreach ($rows as $r) {
    $byDay[(int) $r['day_of_week']][] = $r;
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Private Weekly Schedule</span>
            <h1 class="page-title">My Timetable</h1>
            <p class="subtitle">Monday to Saturday view. Only your own lectures appear here — never shared with other students.</p>
        </div>
        <div class="page-actions">
            <a href="import.php" class="btn secondary small">Smart Import</a>
            <a href="export_calendar.php?scope=lectures" class="btn secondary small">Export .ics</a>
            <a href="#add-lecture-form" class="btn small">Add Personal Lecture</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <?php if (!$rows): ?>
        <section class="card spotlight-card">
            <div>
                <span class="eyebrow">Empty Timetable</span>
                <h2>Add Your Personal Timetable</h2>
                <p class="subtitle">Your schedule is currently empty. Add your real Monday–Saturday lectures below using your official department timetable so your Dashboard and 10-minute lecture reminders stay accurate.</p>
            </div>
            <a href="#add-lecture-form" class="btn small">Add First Lecture &rarr;</a>
        </section>
    <?php else: ?>
        <section class="card <?php echo $nowLecture ? 'now-card' : 'spotlight-card'; ?>">
            <div>
                <span class="eyebrow">Today · <?php echo h($dayNames[$todayNum] ?? 'Today'); ?></span>
                <?php if ($nowLecture): ?>
                    <h2>Lecture in Progress: <?php echo h($nowLecture['code']); ?> — <?php echo h($nowLecture['title']); ?></h2>
                    <p class="subtitle"><span class="badge ok">In Progress</span> <?php echo h(substr($nowLecture['start_time'], 0, 5)); ?> – <?php echo h(substr($nowLecture['end_time'], 0, 5)); ?> · Room <?php echo h($nowLecture['room']); ?></p>
                <?php elseif ($nextLecture): ?>
                    <h2>Next Lecture: <?php echo h($nextLecture['code']); ?> — <?php echo h($nextLecture['title']); ?></h2>
                    <p class="subtitle">Starts at <strong><?php echo h(substr($nextLecture['start_time'], 0, 5)); ?></strong><?php if ($nextMins !== null && $nextMins >= 0): ?> (in <?php echo (int) $nextMins; ?> min)<?php endif; ?> · Room <?php echo h($nextLecture['room']); ?></p>
                <?php else: ?>
                    <h2>No Remaining Lectures Today</h2>
                    <p class="subtitle"><?php echo $todayLectures ? 'All scheduled classes for today have finished.' : 'No classes scheduled for today.'; ?></p>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($todayLectures): ?>
        <section class="card">
            <h2>Today's Lectures (<?php echo h($dayNames[$todayNum]); ?>)</h2>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr><th scope="col">Time</th><th scope="col">Course</th><th scope="col">Instructor</th><th scope="col">Room</th><th scope="col">Status</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($todayLectures as $lec):
                        $isNow = ($lec['start_time'] <= $nowTime && $nowTime < $lec['end_time']);
                        $isDone = ($lec['end_time'] <= $nowTime);
                    ?>
                        <tr class="<?php echo $isNow ? 'row-now' : ($isDone ? 'row-done' : ''); ?>">
                            <td><?php echo h(substr($lec['start_time'], 0, 5)); ?> – <?php echo h(substr($lec['end_time'], 0, 5)); ?></td>
                            <td><strong><?php echo h($lec['code']); ?></strong> — <?php echo h($lec['title']); ?></td>
                            <td><?php echo h($lec['teacher'] ?: 'Check CMS'); ?></td>
                            <td><?php echo h($lec['room']); ?></td>
                            <td>
                                <?php if ($isNow): ?><span class="badge ok">In Progress</span>
                                <?php elseif ($isDone): ?><span class="badge neutral">Completed</span>
                                <?php else: ?><span class="badge warn">Upcoming</span><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>

        <section class="card">
            <h2>Full Week View (Monday – Saturday)</h2>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Course</th><th scope="col">Room</th><th scope="col">Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php for ($d = 1; $d <= 6; $d++): ?>
                        <?php if (empty($byDay[$d])): ?>
                            <tr>
                                <td><strong><?php echo h($dayNames[$d]); ?></strong></td>
                                <td colspan="4" class="hint">No lectures scheduled.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($byDay[$d] as $idx => $lec): ?>
                            <tr>
                                <td><?php echo $idx === 0 ? '<strong>' . h($dayNames[$d]) . '</strong>' : ''; ?></td>
                                <td><?php echo h(substr($lec['start_time'], 0, 5)); ?> – <?php echo h(substr($lec['end_time'], 0, 5)); ?></td>
                                <td><strong><?php echo h($lec['code']); ?></strong> — <?php echo h($lec['title']); ?>
                                    <?php if (($lec['source'] ?? 'personal') === 'section'): ?>
                                        <span class="badge badge-section">Section</span>
                                    <?php else: ?>
                                        <span class="badge badge-personal">Personal</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo h($lec['room']); ?></td>
                                <td>
                                    <?php if (($lec['source'] ?? 'personal') === 'section'): ?>
                                        <span class="hint">Shared by Section</span>
                                    <?php else: ?>
                                        <a href="timetable.php?edit=<?php echo (int) $lec['id']; ?>#add-lecture-form">Edit</a> ·
                                        <form method="post" class="form-inline" onsubmit="return confirm('Remove this lecture?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="lecture_id" value="<?php echo (int) $lec['id']; ?>">
                                            <button type="submit" name="delete_lecture" class="link-btn">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <section class="card" id="add-lecture-form">
        <h2><?php echo $editLecture ? 'Edit Lecture' : 'Add a Lecture to Your Timetable'; ?></h2>
        <form method="post" class="form">
            <?php echo csrf_field(); ?>
            <?php if ($editLecture): ?>
                <input type="hidden" name="lecture_id" value="<?php echo (int) $editLecture['id']; ?>">
            <?php endif; ?>
            <div class="form-grid">
                <label>Course
                    <select name="course_id" required>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo ($editLecture && (int) $editLecture['course_id'] === (int) $c['id']) ? 'selected' : ''; ?>>
                                <?php echo h($c['code']); ?> — <?php echo h($c['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Day (Monday – Saturday)
                    <select name="day_of_week" required>
                        <?php for ($d = 1; $d <= 6; $d++): ?>
                            <option value="<?php echo $d; ?>" <?php echo ($editLecture && (int) $editLecture['day_of_week'] === $d) ? 'selected' : ''; ?>>
                                <?php echo h($dayNames[$d]); ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </label>
            </div>
            <div class="form-grid-3">
                <label>Start Time
                    <input type="time" name="start_time" value="<?php echo h($editLecture ? substr($editLecture['start_time'], 0, 5) : '09:00'); ?>" required>
                </label>
                <label>End Time
                    <input type="time" name="end_time" value="<?php echo h($editLecture ? substr($editLecture['end_time'], 0, 5) : '10:30'); ?>" required>
                </label>
                <label>Room / Lab
                    <input type="text" name="room" value="<?php echo h($editLecture['room'] ?? ''); ?>" placeholder="e.g., Room 204 or CS Lab 1">
                </label>
            </div>
            <div class="btn-row">
                <button type="submit" name="<?php echo $editLecture ? 'update_lecture' : 'add_lecture'; ?>" class="btn">
                    <?php echo $editLecture ? 'Save Changes' : 'Add Lecture'; ?>
                </button>
                <?php if ($editLecture): ?>
                    <a href="timetable.php" class="btn secondary small">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
