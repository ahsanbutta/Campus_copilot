<?php
// ============================================================
// Campus Copilot — admin.php (Protected Admin Panel)
// Reachable ONLY after admin login (admin/login.php).
// Never linked publicly in navigation, menus, or footer.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notifications.php';
require_once __DIR__ . '/includes/automation.php';

require_admin();

$adminUser = current_user();
$msg = '';
$dbError = '';

try {
    $pdo = db();
    $pdo->exec("UPDATE complaints SET status = 'escalated' WHERE status = 'open' AND created_at < NOW() - INTERVAL 3 DAY");

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'announce_add') {
            $title = trim($_POST['title'] ?? '');
            $body = trim($_POST['body'] ?? '');
            if ($title !== '' && $body !== '') {
                $pdo->prepare("INSERT INTO announcements (title, body) VALUES (?, ?)")->execute([$title, $body]);
                notifyCreate($pdo, 'announcement', $title, $body, 'notifications.php', 0, null);
                $msg = 'Announcement published — students see it on Dashboard and in Notifications Inbox.';
            }
        } elseif ($action === 'announce_del') {
            $pdo->prepare("DELETE FROM announcements WHERE id = ?")->execute([(int) $_POST['id']]);
            $msg = 'Announcement deleted.';
        } elseif ($action === 'faq_add' || $action === 'faq_edit') {
            if ($action === 'faq_edit') {
                $pdo->prepare("UPDATE faqs SET question=?, answer=?, keywords=?, category=? WHERE id=?")
                    ->execute([trim($_POST['question']), trim($_POST['answer']), trim($_POST['keywords']), trim($_POST['category']), (int) $_POST['id']]);
                $msg = 'FAQ updated.';
            } else {
                $pdo->prepare("INSERT INTO faqs (question, answer, keywords, category) VALUES (?,?,?,?)")
                    ->execute([trim($_POST['question']), trim($_POST['answer']), trim($_POST['keywords']), trim($_POST['category'])]);
                $msg = 'FAQ added.';
            }
        } elseif ($action === 'faq_del') {
            $pdo->prepare("DELETE FROM faqs WHERE id = ?")->execute([(int) $_POST['id']]);
            $msg = 'FAQ deleted.';
        } elseif ($action === 'asg_add' || $action === 'asg_edit') {
            $courseId = $_POST['course_id'] !== '' ? (int) $_POST['course_id'] : null;
            $due = $_POST['due_date'] !== '' ? $_POST['due_date'] : null;
            $marks = $_POST['total_marks'] !== '' ? (int) $_POST['total_marks'] : null;
            if ($action === 'asg_edit') {
                $pdo->prepare("UPDATE assignments SET course_id=?, title=?, description=?, total_marks=?, due_date=?, status=? WHERE id=?")
                    ->execute([$courseId, trim($_POST['title']), trim($_POST['description']), $marks, $due, $_POST['status'], (int) $_POST['id']]);
                $msg = 'Assignment updated.';
            } else {
                $pdo->prepare("INSERT INTO assignments (course_id, title, description, total_marks, due_date, status, is_sample) VALUES (?,?,?,?,?,?,0)")
                    ->execute([$courseId, trim($_POST['title']), trim($_POST['description']), $marks, $due, $_POST['status']]);
                runAutomationJob($pdo, 'assignment_alerts', false);
                $msg = 'Assignment added and student notification job triggered.';
            }
        } elseif ($action === 'asg_del') {
            $pdo->prepare("DELETE FROM assignments WHERE id = ?")->execute([(int) $_POST['id']]);
            $msg = 'Assignment deleted.';
        } elseif ($action === 'res_add') {
            $courseId = $_POST['course_id'] !== '' ? (int) $_POST['course_id'] : null;
            $rTitle = trim($_POST['title'] ?? '');
            $rKind = in_array($_POST['kind'] ?? '', ['question_paper', 'notes', 'challan', 'other'], true) ? $_POST['kind'] : 'notes';
            $rSource = trim($_POST['source'] ?? 'CMS — cms.mul.edu.pk');
            $rNote = trim($_POST['note'] ?? '');
            if ($rTitle !== '') {
                $pdo->prepare(
                    "INSERT INTO course_resources (course_id, title, kind, source, file_path, note, is_sample)
                     VALUES (?, ?, ?, ?, NULL, ?, 0)"
                )->execute([$courseId, $rTitle, $rKind, $rSource, $rNote]);
                runAutomationJob($pdo, 'resource_alerts', false);
                $msg = 'Resource added and new-resource student alert job triggered.';
            }
        } elseif ($action === 'res_del') {
            $pdo->prepare("DELETE FROM course_resources WHERE id = ?")->execute([(int) $_POST['id']]);
            $msg = 'Resource deleted.';
        }
        header('Location: admin.php?msg=' . urlencode($msg));
        exit;
    }

    if (isset($_GET['msg'])) {
        $msg = $_GET['msg'];
    }

    $riskAttendance = $pdo->query(
        "SELECT a.attended, a.total, c.code, u.name AS student_name, u.roll_no
         FROM attendance a
         LEFT JOIN courses c ON a.course_id = c.id
         LEFT JOIN users u ON a.user_id = u.id
         WHERE a.total > 0 AND (a.attended / a.total) < 0.75"
    )->fetchAll();

    $riskGrades = $pdo->query(
        "SELECT g.*, c.code FROM grades g LEFT JOIN courses c ON g.course_id = c.id
         WHERE g.marks_obtained IS NOT NULL AND g.total_marks > 0
         AND (g.marks_obtained / g.total_marks) < 0.5"
    )->fetchAll();

    $statsMap = [];
    foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM assignments GROUP BY status")->fetchAll() as $s) {
        $statsMap[$s['status']] = (int) $s['n'];
    }

    $complaintStats = $pdo->query("SELECT status, COUNT(*) AS n FROM complaints GROUP BY status")->fetchAll();
    $announcements = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 5")->fetchAll();
    $faqs = $pdo->query("SELECT * FROM faqs ORDER BY id ASC")->fetchAll();
    $assignments = $pdo->query(
        "SELECT a.*, c.code FROM assignments a LEFT JOIN courses c ON a.course_id = c.id ORDER BY a.due_date ASC"
    )->fetchAll();
    $courses = $pdo->query("SELECT * FROM courses ORDER BY code ASC")->fetchAll();
    $resources = $pdo->query(
        "SELECT r.*, c.code FROM course_resources r LEFT JOIN courses c ON r.course_id = c.id ORDER BY r.id DESC"
    )->fetchAll();
    $autoJobs = $pdo->query(
        "SELECT job_key, title, is_enabled, last_run_at, emails_sent_total FROM automation_jobs ORDER BY id ASC"
    )->fetchAll();

    $editFaq = null;
    if (isset($_GET['edit_faq'])) {
        $st = $pdo->prepare("SELECT * FROM faqs WHERE id = ?");
        $st->execute([(int) $_GET['edit_faq']]);
        $editFaq = $st->fetch();
    }
    $editAsg = null;
    if (isset($_GET['edit_asg'])) {
        $st = $pdo->prepare("SELECT * FROM assignments WHERE id = ?");
        $st->execute([(int) $_GET['edit_asg']]);
        $editAsg = $st->fetch();
    }
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

$layout = 'app';
$pageTitle = 'Admin Panel';
$active = 'admin';
require_once __DIR__ . '/includes/header.php';
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Administration</span>
            <h1 class="page-title">Admin Panel</h1>
            <p class="subtitle">Signed in as <?php echo h($adminUser['name']); ?> (<?php echo h($adminUser['email']); ?>)</p>
        </div>
        <div class="page-actions">
            <a href="admin/sections.php" class="btn small">Manage Sections</a>
            <a href="admin/automation.php" class="btn secondary small">Automation Monitor</a>
            <a href="dashboard.php" class="btn secondary small">Student View</a>
            <form method="post" action="logout.php" class="form-inline">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn small">Sign Out</button>
            </form>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($dbError): ?>
        <div class="alert error">Database error: <?php echo h($dbError); ?></div>
    <?php else: ?>

    <section class="cards">
        <div class="card">
            <h2>At-Risk Students</h2>
            <h3>Attendance Below 75%</h3>
            <?php if ($riskAttendance): ?>
                <ul class="list">
                <?php foreach ($riskAttendance as $r): ?>
                    <li>
                        <strong><?php echo h($r['code'] ?? 'Course'); ?></strong>
                        <?php if (!empty($r['student_name'])): ?> — <?php echo h($r['student_name']); ?> (Roll <?php echo h($r['roll_no']); ?>)<?php endif; ?>
                        <span class="badge danger"><?php echo round($r['attended'] / $r['total'] * 100, 1); ?>%</span>
                        <small>(<?php echo (int) $r['attended']; ?>/<?php echo (int) $r['total']; ?>)</small>
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php else: ?><p class="hint">No students currently below 75% attendance.</p><?php endif; ?>

            <h3>Failing Marks (Below 50%)</h3>
            <?php if ($riskGrades): ?>
                <ul class="list">
                <?php foreach ($riskGrades as $g): ?>
                    <li><?php echo h($g['code']); ?> — <?php echo h($g['assessment']); ?>: <strong><?php echo h($g['marks_obtained']); ?>/<?php echo h($g['total_marks']); ?></strong></li>
                <?php endforeach; ?>
                </ul>
            <?php else: ?><p class="hint">No failing marks recorded.</p><?php endif; ?>
        </div>

        <div class="card">
            <h2>Submission &amp; Complaint Stats</h2>
            <div class="stat-list">
                <div><span>Pending Assignments</span><strong><?php echo (int) ($statsMap['pending'] ?? 0); ?></strong></div>
                <div><span>Submitted Assignments</span><strong><?php echo (int) ($statsMap['submitted'] ?? 0); ?></strong></div>
                <div><span>Graded Assignments</span><strong><?php echo (int) ($statsMap['graded'] ?? 0); ?></strong></div>
            </div>
            <h3>Complaints Overview</h3>
            <?php if ($complaintStats): ?>
                <div class="stat-list">
                <?php foreach ($complaintStats as $c): ?>
                    <div><span><?php echo h(ucfirst($c['status'])); ?></span><strong><?php echo (int) $c['n']; ?></strong></div>
                <?php endforeach; ?>
                </div>
            <?php else: ?><p class="hint">No complaints logged.</p><?php endif; ?>
            <p><a href="complaints.php">Manage complaints &rarr;</a></p>
        </div>

        <div class="card">
            <h2>Announcements Composer</h2>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="announce_add">
                <label>Title <input type="text" name="title" required></label>
                <label>Message <textarea name="body" rows="3" required></textarea></label>
                <button type="submit" class="btn">Publish Announcement</button>
            </form>
            <?php if ($announcements): ?>
                <h3>Recent Announcements</h3>
                <ul class="list">
                <?php foreach ($announcements as $an): ?>
                    <li>
                        <strong><?php echo h($an['title']); ?></strong>
                        <small class="hint">(<?php echo h(date('d-m-Y', strtotime($an['created_at']))); ?>)</small>
                        <form method="post" class="form-inline" onsubmit="return confirm('Delete this announcement?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="announce_del">
                            <input type="hidden" name="id" value="<?php echo (int) $an['id']; ?>">
                            <button type="submit" class="link-btn">Delete</button>
                        </form>
                    </li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="page-head">
            <div><h2>Automation Job Status</h2></div>
            <a href="admin/automation.php" class="btn secondary small">Open Admin Monitor &amp; Run Tests &rarr;</a>
        </div>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th scope="col">Job</th><th scope="col">State</th><th scope="col">Last Run</th><th scope="col">Emails Sent</th></tr></thead>
                <tbody>
                <?php foreach ($autoJobs as $aj): ?>
                    <tr>
                        <td><strong><?php echo h($aj['title']); ?></strong></td>
                        <td><span class="badge <?php echo !empty($aj['is_enabled']) ? 'ok' : 'warn'; ?>"><?php echo !empty($aj['is_enabled']) ? 'Enabled' : 'Paused'; ?></span></td>
                        <td><?php echo $aj['last_run_at'] ? h(date('d M Y, H:i', strtotime($aj['last_run_at']))) : 'Never'; ?></td>
                        <td><strong><?php echo (int) $aj['emails_sent_total']; ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Course Resource Management (Triggers Student Alert Emails)</h2>
        <form method="post" class="form">
                <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="res_add">
            <div class="form-grid-3">
                <label>Course
                    <select name="course_id">
                        <option value="">General</option>
                        <?php foreach ($courses as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>"><?php echo h($c['code']); ?> — <?php echo h($c['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Resource Title <input type="text" name="title" placeholder="e.g., COMP340 Week 9 Slides" required></label>
                <label>Type
                    <select name="kind">
                        <option value="notes">Notes / Slides</option>
                        <option value="question_paper">Past Paper / Question Paper</option>
                        <option value="challan">Challan</option>
                        <option value="other">Other</option>
                    </select>
                </label>
            </div>
            <div class="form-grid">
                <label>Source <input type="text" name="source" value="CMS — cms.mul.edu.pk"></label>
                <label>Note <input type="text" name="note" placeholder="Download from CMS under course materials"></label>
            </div>
            <button type="submit" class="btn small">Add Resource &amp; Notify Students</button>
        </form>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th scope="col">Course</th><th scope="col">Title</th><th scope="col">Type</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($resources as $r): ?>
                    <tr>
                        <td><strong><?php echo h($r['code'] ?: 'General'); ?></strong></td>
                        <td><?php echo h($r['title']); ?> <?php if ($r['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?></td>
                        <td><span class="badge neutral"><?php echo h($r['kind']); ?></span></td>
                        <td>
                            <form method="post" class="form-inline" onsubmit="return confirm('Delete this resource?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="res_del">
                                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                                <button type="submit" class="link-btn">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>FAQs (AI Knowledge Base)</h2>
        <form method="post" class="form">
                <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="<?php echo $editFaq ? 'faq_edit' : 'faq_add'; ?>">
            <?php if ($editFaq): ?><input type="hidden" name="id" value="<?php echo (int) $editFaq['id']; ?>"><?php endif; ?>
            <div class="form-grid">
                <label>Question <input type="text" name="question" value="<?php echo h($editFaq['question'] ?? ''); ?>" required></label>
                <label>Category <input type="text" name="category" value="<?php echo h($editFaq['category'] ?? 'general'); ?>"></label>
            </div>
            <label>Answer <textarea name="answer" rows="2" required><?php echo h($editFaq['answer'] ?? ''); ?></textarea></label>
            <label>Keywords (comma-separated) <input type="text" name="keywords" value="<?php echo h($editFaq['keywords'] ?? ''); ?>" required></label>
            <div class="btn-row">
                <button type="submit" class="btn"><?php echo $editFaq ? 'Update FAQ' : 'Add FAQ'; ?></button>
                <?php if ($editFaq): ?><a href="admin.php" class="btn secondary small">Cancel</a><?php endif; ?>
            </div>
        </form>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th scope="col">Question</th><th scope="col">Category</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($faqs as $f): ?>
                <tr>
                    <td><?php echo h($f['question']); ?></td>
                    <td><span class="badge neutral"><?php echo h($f['category']); ?></span></td>
                    <td>
                        <a href="admin.php?edit_faq=<?php echo (int) $f['id']; ?>">Edit</a> ·
                        <form method="post" class="form-inline" onsubmit="return confirm('Delete this FAQ?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="faq_del">
                            <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
                            <button type="submit" class="link-btn">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Assignment Management (Triggers Student Alert Emails on Add)</h2>
        <form method="post" class="form">
                <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="<?php echo $editAsg ? 'asg_edit' : 'asg_add'; ?>">
            <?php if ($editAsg): ?><input type="hidden" name="id" value="<?php echo (int) $editAsg['id']; ?>"><?php endif; ?>
            <div class="form-grid">
                <label>Course
                    <select name="course_id">
                        <option value="">—</option>
                        <?php foreach ($courses as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo ($editAsg && $editAsg['course_id'] == $c['id']) ? 'selected' : ''; ?>><?php echo h($c['code']); ?> — <?php echo h($c['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Title <input type="text" name="title" value="<?php echo h($editAsg['title'] ?? ''); ?>" required></label>
            </div>
            <label>Description <textarea name="description" rows="2"><?php echo h($editAsg['description'] ?? ''); ?></textarea></label>
            <div class="form-grid-3">
                <label>Total Marks <input type="number" name="total_marks" value="<?php echo h($editAsg['total_marks'] ?? ''); ?>"></label>
                <label>Due Date <input type="date" name="due_date" value="<?php echo h($editAsg['due_date'] ?? ''); ?>"></label>
                <label>Status
                    <select name="status">
                        <?php foreach (['pending', 'submitted', 'graded'] as $s): ?>
                        <option value="<?php echo $s; ?>" <?php echo ($editAsg && $editAsg['status'] === $s) ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="btn-row">
                <button type="submit" class="btn"><?php echo $editAsg ? 'Update Assignment' : 'Add Assignment & Notify Students'; ?></button>
                <?php if ($editAsg): ?><a href="admin.php" class="btn secondary small">Cancel</a><?php endif; ?>
            </div>
        </form>
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th scope="col">Assignment</th><th scope="col">Course</th><th scope="col">Due Date</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($assignments as $a): ?>
                <tr>
                    <td><?php echo h($a['title']); ?><?php if ($a['is_sample']): ?> <span class="badge sample">SAMPLE</span><?php endif; ?></td>
                    <td><?php echo h($a['code'] ?? '—'); ?></td>
                    <td><?php echo $a['due_date'] ? h(date('d-m-Y', strtotime($a['due_date']))) : '—'; ?></td>
                    <td><span class="badge <?php echo $a['status'] === 'pending' ? 'warn' : 'ok'; ?>"><?php echo h(ucfirst($a['status'])); ?></span></td>
                    <td>
                        <a href="admin.php?edit_asg=<?php echo (int) $a['id']; ?>">Edit</a> ·
                        <form method="post" class="form-inline" onsubmit="return confirm('Delete this assignment?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="asg_del">
                            <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                            <button type="submit" class="link-btn">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
