<?php
// ============================================================
// Campus Copilot — admin/sections.php (Admin / CR Section Manager)
// Add/edit Sections, Section Timetable, and Section Assignments ONCE.
// Every student in that section automatically sees updates and
// receives change notifications + change history.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_admin('../');
$adminId = current_user_id();

require_once __DIR__ . '/../includes/sections.php';

$pdo = db();
run_portal_migrations($pdo);

$msg = '';
$msgError = '';
$selectedSecId = (int) ($_GET['section_id'] ?? $_POST['section_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (isset($_POST['create_section'])) {
        $prog = strtoupper(trim((string) ($_POST['program'] ?? 'BSCS')));
        $sem = max(1, min(12, (int) ($_POST['semester'] ?? 1)));
        $secName = strtoupper(trim((string) ($_POST['section_name'] ?? 'A')));
        $batch = trim((string) ($_POST['batch'] ?? ''));
        $isSample = isset($_POST['is_sample']) ? 1 : 0;
        if ($prog === '' || $secName === '') {
            $msgError = 'Program and Section Name are required.';
        } else {
            $pdo->prepare("INSERT IGNORE INTO sections (program, semester, section_name, batch, is_sample) VALUES (?, ?, ?, ?, ?)")
                ->execute([$prog, $sem, $secName, $batch, $isSample]);
            $msg = "Section {$prog} Sem {$sem} ({$secName}) saved.";
        }
    }

    if (isset($_POST['add_sec_lecture']) && $selectedSecId > 0) {
        $day = $_POST['day_of_week'] ?? 'Monday';
        $start = trim((string) ($_POST['start_time'] ?? '09:00'));
        $end = trim((string) ($_POST['end_time'] ?? '10:30'));
        $code = strtoupper(trim((string) ($_POST['course_code'] ?? '')));
        $cname = trim((string) ($_POST['course_name'] ?? ''));
        $teacher = trim((string) ($_POST['teacher_name'] ?? 'TBA'));
        $room = trim((string) ($_POST['room'] ?? 'TBA'));
        $isSample = isset($_POST['is_sample']) ? 1 : 0;

        if ($code === '' || $cname === '' || $start >= $end) {
            $msgError = 'Course code, name, and valid time range are required.';
        } else {
            $pdo->prepare(
                "INSERT INTO section_timetable (section_id, day_of_week, start_time, end_time, course_code, course_name, teacher_name, room, is_sample, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$selectedSecId, $day, $start, $end, $code, $cname, $teacher, $room, $isSample, $adminId]);
            $lid = (int) $pdo->lastInsertId();
            broadcast_section_change($pdo, $selectedSecId, 'timetable', $lid, 'added', "New lecture: {$code} ({$day} {$start}-{$end}, Room {$room})", $adminId);
            $msg = "Lecture {$code} added to section timetable and section students notified.";
        }
    }

    if (isset($_POST['delete_sec_lecture']) && $selectedSecId > 0) {
        $lid = (int) ($_POST['lecture_id'] ?? 0);
        $pdo->prepare("DELETE FROM section_timetable WHERE id = ? AND section_id = ?")->execute([$lid, $selectedSecId]);
        broadcast_section_change($pdo, $selectedSecId, 'timetable', $lid, 'removed', "A lecture slot was removed from your section timetable.", $adminId);
        $msg = 'Section lecture removed and students notified.';
    }

    if (isset($_POST['add_sec_assignment']) && $selectedSecId > 0) {
        $code = strtoupper(trim((string) ($_POST['course_code'] ?? '')));
        $title = trim((string) ($_POST['title'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        $due = trim((string) ($_POST['due_date'] ?? ''));
        $marks = trim((string) ($_POST['max_marks'] ?? ''));
        $attach = trim((string) ($_POST['attachment_url'] ?? ''));
        $isSample = isset($_POST['is_sample']) ? 1 : 0;

        if ($code === '' || $title === '' || $due === '') {
            $msgError = 'Course code, title, and due date are required.';
        } else {
            $pdo->prepare(
                "INSERT INTO section_assignments (section_id, course_code, title, description, due_date, max_marks, attachment_url, is_sample, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$selectedSecId, $code, $title, $desc, $due, $marks, $attach, $isSample, $adminId]);
            $aid = (int) $pdo->lastInsertId();
            broadcast_section_change($pdo, $selectedSecId, 'assignment', $aid, 'added', "New assignment: [{$code}] {$title} — Due {$due}", $adminId);
            $msg = "Section assignment \"{$title}\" published and all section students notified (in-app + email queue).";
        }
    }
}

$sections = get_all_sections($pdo);
if ($selectedSecId === 0 && !empty($sections)) {
    $selectedSecId = (int) $sections[0]['id'];
}
$secLectures = [];
$secAssignments = [];
$secLogs = [];
if ($selectedSecId > 0) {
    $st1 = $pdo->prepare("SELECT * FROM section_timetable WHERE section_id = ? ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), start_time");
    $st1->execute([$selectedSecId]);
    $secLectures = $st1->fetchAll();

    $st2 = $pdo->prepare("SELECT * FROM section_assignments WHERE section_id = ? ORDER BY due_date ASC");
    $st2->execute([$selectedSecId]);
    $secAssignments = $st2->fetchAll();

    $st3 = $pdo->prepare("SELECT * FROM section_change_log WHERE section_id = ? ORDER BY created_at DESC LIMIT 10");
    $st3->execute([$selectedSecId]);
    $secLogs = $st3->fetchAll();
}

$basePath = '../';
$layout = 'app';
$pageTitle = 'Admin: Sections & Shared Schedules';
$active = 'admin';
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <span class="eyebrow">Administrator · Section-Shared Data</span>
        <h1>Manage Sections, Timetables &amp; Assignments</h1>
        <p class="muted">Enter a section's timetable and assignments once—every student in that section automatically sees them and receives change alerts.</p>
    </div>
    <div class="btn-row">
        <a href="../admin.php" class="btn secondary small">&larr; Admin Panel</a>
        <a href="automation.php" class="btn secondary small">Automation Monitor</a>
        <a href="../import.php" class="btn small">Bulk Import CSV/ICS</a>
    </div>
</div>

<?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
<?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>

<div class="card">
    <form method="get" class="btn-row">
        <label>Active Section:
            <select name="section_id" onchange="this.form.submit()">
                <?php foreach ($sections as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) $s['id'] === $selectedSecId ? 'selected' : ''; ?>>
                        <?php echo h($s['program'] . ' — Semester ' . $s['semester'] . ' — Section ' . $s['section_name'] . ($s['batch'] ? ' (' . $s['batch'] . ')' : '')); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>
</div>

<div class="grid-2">
    <div class="card">
        <h2>Add Section Lecture</h2>
        <form method="post" class="form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="section_id" value="<?php echo (int) $selectedSecId; ?>">
            <label>Day
                <select name="day_of_week">
                    <?php foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $d): ?>
                        <option value="<?php echo $d; ?>"><?php echo $d; ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="form-grid">
                <label>Start Time <input type="time" name="start_time" value="09:00" required></label>
                <label>End Time <input type="time" name="end_time" value="10:30" required></label>
            </div>
            <div class="form-grid">
                <label>Course Code <input type="text" name="course_code" placeholder="e.g., CS101" required></label>
                <label>Room / Lab <input type="text" name="room" placeholder="e.g., Room 204"></label>
            </div>
            <label>Course Name <input type="text" name="course_name" placeholder="Course title" required></label>
            <label>Instructor <input type="text" name="teacher_name" placeholder="Instructor name"></label>
            <label><input type="checkbox" name="is_sample" value="1"> Label as SAMPLE (for unverified demo data)</label>
            <button type="submit" name="add_sec_lecture" class="btn">Add Lecture &amp; Notify Section</button>
        </form>
    </div>

    <div class="card">
        <h2>Publish Section Assignment</h2>
        <form method="post" class="form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="section_id" value="<?php echo (int) $selectedSecId; ?>">
            <div class="form-grid">
                <label>Course Code <input type="text" name="course_code" placeholder="COMP340" required></label>
                <label>Due Date <input type="date" name="due_date" required></label>
            </div>
            <label>Assignment Title <input type="text" name="title" placeholder="Lab Task 4 — REST API" required></label>
            <label>Description <textarea name="description" rows="3" placeholder="Brief instructions or CMS reference..."></textarea></label>
            <div class="form-grid">
                <label>Total Marks <input type="text" name="max_marks" placeholder="10"></label>
                <label>Attachment Link (optional) <input type="url" name="attachment_url" placeholder="https://cms.mul.edu.pk/..."></label>
            </div>
            <label><input type="checkbox" name="is_sample" value="1"> Label as SAMPLE</label>
            <button type="submit" name="add_sec_assignment" class="btn">Publish Assignment &amp; Notify Section</button>
        </form>
    </div>
</div>

<div class="card">
    <h2>Current Section Lectures (<?php echo count($secLectures); ?>)</h2>
    <?php if (empty($secLectures)): ?>
        <p class="muted">No shared lectures added for this section yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th>Day</th><th>Time</th><th>Course</th><th>Teacher</th><th>Room</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($secLectures as $l): ?>
                    <tr>
                        <td><?php echo h($l['day_of_week']); ?></td>
                        <td><?php echo h(substr($l['start_time'], 0, 5) . ' - ' . substr($l['end_time'], 0, 5)); ?></td>
                        <td><strong><?php echo h($l['course_code']); ?></strong> — <?php echo h($l['course_name']); ?> <?php if ($l['is_sample']): ?><span class="badge warn">SAMPLE</span><?php endif; ?></td>
                        <td><?php echo h($l['teacher_name']); ?></td>
                        <td><?php echo h($l['room']); ?></td>
                        <td>
                            <form method="post" class="form-inline" onsubmit="return confirm('Remove lecture?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="section_id" value="<?php echo (int) $selectedSecId; ?>">
                                <input type="hidden" name="lecture_id" value="<?php echo (int) $l['id']; ?>">
                                <button type="submit" name="delete_sec_lecture" class="link-btn">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="grid-2">
    <div class="card">
        <h2>Section Assignments (<?php echo count($secAssignments); ?>)</h2>
        <?php if (empty($secAssignments)): ?>
            <p class="muted">No section assignments published yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Course</th><th>Title</th><th>Due</th><th>Marks</th></tr></thead>
                    <tbody>
                    <?php foreach ($secAssignments as $a): ?>
                        <tr>
                            <td><strong><?php echo h($a['course_code']); ?></strong></td>
                            <td><?php echo h($a['title']); ?> <?php if ($a['is_sample']): ?><span class="badge warn">SAMPLE</span><?php endif; ?></td>
                            <td><?php echo h($a['due_date']); ?></td>
                            <td><?php echo h($a['max_marks'] ?: 'TBA'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Recent Section Change History</h2>
        <?php if (empty($secLogs)): ?>
            <p class="muted">No changes logged yet.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($secLogs as $lg): ?>
                    <li><strong>[<?php echo h($lg['entity_type']); ?>]</strong> <?php echo h($lg['summary']); ?> <span class="muted">(<?php echo h($lg['created_at']); ?>)</span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <h2>Create New Section</h2>
    <form method="post" class="form-grid-3">
        <?php echo csrf_field(); ?>
        <label>Program <input type="text" name="program" placeholder="BSCS" required></label>
        <label>Semester <input type="number" name="semester" min="1" max="12" value="4" required></label>
        <label>Section Name <input type="text" name="section_name" placeholder="C" required></label>
        <label>Batch <input type="text" name="batch" placeholder="2024-2028"></label>
        <label><input type="checkbox" name="is_sample" value="1"> Sample</label>
        <button type="submit" name="create_section" class="btn small">Create Section</button>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
