<?php
// ============================================================
// Campus Copilot — assignments.php (LMS Workspace)
// Due dates + countdowns (days left / due today / overdue).
// Permission-gated workflow:
//   1. Confirm topic + teacher -> Generate AI study draft
//   2. Request upload permission -> Queue (pending_approval)
//   3. Approve in queue -> Ready to upload manually on CMS
//   4. Student uploads manually on cms.mul.edu.pk -> Confirm uploaded
// NEVER auto-uploads anything.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

$layout = 'app';
$pageTitle = 'Assignments';
$active = 'assignments';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/notifications.php';
require_once __DIR__ . '/includes/sections.php';

$msg = '';
$msgError = '';
$dbError = '';
$assignments = [];
$queue = [];
$today = date('Y-m-d');

try {
    $pdo = db();
    generateAssignmentAlerts($pdo, $uid);

    // Step 1: Generate AI draft (requires topic + teacher confirmation + ownership check)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ai_draft'])) {
        require_csrf();
        $aid = (int) $_POST['assignment_id'];
        $confirmTopic = isset($_POST['confirm_topic']);
        $confirmTeacher = isset($_POST['confirm_teacher']);
        if (!$confirmTopic || !$confirmTeacher) {
            $msgError = 'You must confirm both the assignment topic and the instructor before generating an AI study draft.';
        } else {
            $st = $pdo->prepare(
                "SELECT a.*, c.code, c.title AS course_title, c.teacher FROM assignments a
                 LEFT JOIN courses c ON a.course_id = c.id WHERE a.id = ? AND a.user_id = ?"
            );
            $st->execute([$aid, $uid]);
            $row = $st->fetch();
            if (!$row) {
                http_response_code(403);
                $msgError = 'Access denied: assignment not found in your account.';
            } elseif ($row['status'] === 'pending') {
                $draft = "AI STUDY DRAFT — {$row['title']} (" . ($row['code'] ?? 'Course') . ")\n"
                    . "Confirmed Topic: YES | Confirmed Instructor: " . ($row['teacher'] ?: 'Verify on CMS') . "\n"
                    . "Total Marks: " . ($row['total_marks'] ?? 'TBA') . " | Due Date: " . ($row['due_date'] ?: 'TBA') . "\n\n"
                    . "Assignment Brief:\n" . ($row['description'] ?? 'Refer to CMS question paper.') . "\n\n"
                    . "Recommended Solution Outline:\n"
                    . "1. Restate the problem requirements and list key definitions/formulas.\n"
                    . "2. Present step-by-step derivations or structured explanations for each question.\n"
                    . "3. Verify any code or calculations independently before finalizing.\n"
                    . "4. Format with a clean Minhaj University Lahore cover page and export to PDF.\n\n"
                    . "IMPORTANT: This is a study draft only. Never submit an unverified draft as-is, and always upload manually on cms.mul.edu.pk.";
                $up = $pdo->prepare(
                    "UPDATE assignments SET ai_draft = ?, workflow_status = 'draft_ready',
                     teacher_confirmed = 1, topic_confirmed = 1 WHERE id = ? AND user_id = ?"
                );
                $up->execute([$draft, $aid, $uid]);
                $msg = "AI study draft generated for \"{$row['title']}\". Nothing has been uploaded.";
            }
        }
    }

    // Step 2: Request upload permission (ownership verified)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_upload'])) {
        require_csrf();
        $aid = (int) $_POST['assignment_id'];
        $st = $pdo->prepare("SELECT * FROM assignments WHERE id = ? AND user_id = ?");
        $st->execute([$aid, $uid]);
        $row = $st->fetch();
        if (!$row) {
            http_response_code(403);
            $msgError = 'Access denied: assignment not found in your account.';
        } elseif ($row['workflow_status'] === 'none') {
            $msgError = 'Generate and review an AI draft first before requesting upload permission.';
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO upload_queue (user_id, assignment_id, action, status, note)
                 VALUES (?, ?, 'upload_to_cms', 'pending_approval', 'Student requested permission to prepare manual CMS upload.')"
            );
            $ins->execute([$uid, $aid]);
            $msg = 'Upload permission request added to your personal queue below. Approve it when ready.';
        }
    }

    // Step 3: Approve or reject queue item (strictly owned by this student)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['queue_decide'])) {
        require_csrf();
        $qid = (int) $_POST['queue_id'];
        $decision = $_POST['decision'] ?? '';
        if (in_array($decision, ['approved', 'rejected'], true)) {
            $up = $pdo->prepare("UPDATE upload_queue SET status = ?, decided_at = NOW() WHERE id = ? AND user_id = ?");
            $up->execute([$decision, $qid, $uid]);
            if ($up->rowCount() === 0) {
                http_response_code(403);
                $msgError = 'Access denied: queue item not found in your account.';
            } elseif ($decision === 'approved') {
                $qRow = $pdo->prepare("SELECT assignment_id FROM upload_queue WHERE id = ? AND user_id = ?");
                $qRow->execute([$qid, $uid]);
                $aid = (int) $qRow->fetchColumn();
                if ($aid > 0) {
                    $pdo->prepare("UPDATE assignments SET workflow_status = 'ready_to_upload' WHERE id = ? AND user_id = ?")->execute([$aid, $uid]);
                }
                $msg = 'Permission approved. Please upload your finalized file manually on cms.mul.edu.pk, then confirm below.';
            } else {
                $msg = 'Upload permission request rejected.';
            }
        }
    }

    // Step 4: Student confirms manual upload on CMS (strictly owned by this student)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_uploaded'])) {
        require_csrf();
        $aid = (int) $_POST['assignment_id'];
        $upA = $pdo->prepare("UPDATE assignments SET status = 'submitted' WHERE id = ? AND user_id = ?");
        $upA->execute([$aid, $uid]);
        if ($upA->rowCount() === 0) {
            http_response_code(403);
            $msgError = 'Access denied: assignment not found in your account.';
        } else {
            $pdo->prepare("UPDATE upload_queue SET status = 'done_manual', decided_at = NOW() WHERE assignment_id = ? AND user_id = ? AND status = 'approved'")->execute([$aid, $uid]);
            notifyCreate($pdo, 'assignment', 'Assignment Marked Uploaded', 'You confirmed manual submission on cms.mul.edu.pk.', 'assignments.php', 0, $uid);
            $msg = 'Assignment marked as submitted after your manual CMS upload confirmation.';
        }
    }

    // Section Assignment per-student status toggle (private per student)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_sec_assignment'])) {
        require_csrf();
        $said = (int) ($_POST['section_assignment_id'] ?? 0);
        $newStatus = in_array($_POST['student_status'] ?? '', ['pending', 'uploaded'], true) ? $_POST['student_status'] : 'uploaded';
        if ($said > 0) {
            $pdo->prepare(
                "INSERT INTO student_assignment_status (user_id, section_assignment_id, status, uploaded_at)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), uploaded_at = VALUES(uploaded_at)"
            )->execute([$uid, $said, $newStatus, $newStatus === 'uploaded' ? date('Y-m-d H:i:s') : null]);
            $msg = $newStatus === 'uploaded'
                ? 'Section assignment marked as uploaded on cms.mul.edu.pk for your account.'
                : 'Section assignment status reset to pending.';
        }
    }

    $sectionAssignments = get_section_assignments_for_user($pdo, $uid);
    $userSection = get_user_section($pdo, $uid);

    $aSt = $pdo->prepare(
        "SELECT a.*, c.code, c.teacher FROM assignments a
         LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.user_id = ?
         ORDER BY FIELD(a.status, 'pending', 'submitted', 'graded'), a.due_date ASC"
    );
    $aSt->execute([$uid]);
    $assignments = $aSt->fetchAll();

    $qSt = $pdo->prepare(
        "SELECT q.*, a.title AS asg_title, c.code FROM upload_queue q
         LEFT JOIN assignments a ON q.assignment_id = a.id
         LEFT JOIN courses c ON a.course_id = c.id
         WHERE q.user_id = ?
         ORDER BY q.requested_at DESC LIMIT 10"
    );
    $qSt->execute([$uid]);
    $queue = $qSt->fetchAll();
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Permission-Gated Workflow</span>
            <h1 class="page-title">Assignments</h1>
            <p class="subtitle">Track deadlines, generate topic/teacher-confirmed study drafts, and confirm manual uploads on cms.mul.edu.pk.</p>
        </div>
        <div class="page-actions">
            <a href="export_calendar.php?scope=deadlines" class="btn secondary small">Export Deadlines (.ics)</a>
            <a href="assignment_helper.php" class="btn small">AI Assignment Helper</a>
            <a href="cms.php" class="btn secondary small">Import from CMS</a>
            <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="btn secondary small">Open MUL CMS &rarr;</a>
        </div>
    </div>

    <div class="alert warn">
        <strong>Manual Submission Policy:</strong> Campus Copilot never connects to CMS or uploads assignments automatically. Every upload is performed manually by you on <strong>cms.mul.edu.pk</strong>.
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>

    <?php if (!empty($userSection)): ?>
    <section class="card">
        <div class="meta-row">
            <h2>Section Assignments — <?php echo h($userSection['program'] . ' Sem ' . $userSection['semester'] . ' Sec ' . $userSection['section_name']); ?></h2>
            <span class="badge badge-section">Auto-Synced for Your Section</span>
        </div>
        <?php if (empty($sectionAssignments)): ?>
            <p class="muted">No shared section assignments have been posted yet. When your administrator or CR publishes one, it appears here automatically.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Course</th><th>Title</th><th>Due Date</th><th>Your Status</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($sectionAssignments as $sa):
                        $daysLeft = (int) floor((strtotime($sa['due_date']) - strtotime($today)) / 86400);
                        $isDone = ($sa['student_status'] === 'uploaded');
                    ?>
                        <tr>
                            <td><strong><?php echo h($sa['course_code']); ?></strong></td>
                            <td>
                                <?php echo h($sa['title']); ?>
                                <?php if (!empty($sa['is_sample'])): ?><span class="badge warn">SAMPLE</span><?php endif; ?>
                                <?php if (!empty($sa['description'])): ?><div class="muted"><?php echo h($sa['description']); ?></div><?php endif; ?>
                            </td>
                            <td>
                                <?php echo h($sa['due_date']); ?>
                                <?php if (!$isDone): ?>
                                    <span class="badge <?php echo $daysLeft < 0 ? 'bad' : ($daysLeft <= 2 ? 'warn' : 'neutral'); ?>">
                                        <?php echo $daysLeft < 0 ? 'Overdue' : ($daysLeft === 0 ? 'Due Today' : $daysLeft . 'd left'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?php echo $isDone ? 'ok' : 'warn'; ?>"><?php echo $isDone ? 'Uploaded on CMS' : 'Pending'; ?></span></td>
                            <td>
                                <form method="post" class="form-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="section_assignment_id" value="<?php echo (int) $sa['id']; ?>">
                                    <input type="hidden" name="student_status" value="<?php echo $isDone ? 'pending' : 'uploaded'; ?>">
                                    <button type="submit" name="toggle_sec_assignment" class="btn small <?php echo $isDone ? 'ghost' : ''; ?>">
                                        <?php echo $isDone ? 'Reset' : 'Confirm Uploaded on CMS'; ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert error">Database error: <?php echo h($dbError); ?></div><?php endif; ?>

    <section class="card">
        <h2>All Assignments</h2>
        <div class="table-wrap">
            <table class="tbl">
                <thead>
                    <tr><th scope="col">Course</th><th scope="col">Assignment</th><th scope="col">Due Date &amp; Countdown</th><th scope="col">Marks</th><th scope="col">Status</th></tr>
                </thead>
                <tbody>
                <?php foreach ($assignments as $a):
                    $countdown = 'No due date';
                    $badgeCls = 'neutral';
                    if ($a['due_date']) {
                        $days = (int) round((strtotime($a['due_date']) - strtotime($today)) / 86400);
                        $dueStr = date('d M Y', strtotime($a['due_date']));
                        if ($a['status'] !== 'pending') {
                            $countdown = $dueStr;
                            $badgeCls = 'ok';
                        } elseif ($days < 0) {
                            $countdown = $dueStr . ' · ' . abs($days) . ' day(s) overdue';
                            $badgeCls = 'danger';
                        } elseif ($days === 0) {
                            $countdown = $dueStr . ' · Due Today';
                            $badgeCls = 'danger';
                        } else {
                            $countdown = $dueStr . ' · ' . $days . ' day(s) left';
                            $badgeCls = $days <= 3 ? 'warn' : 'neutral';
                        }
                    }
                ?>
                    <tr>
                        <td><strong><?php echo h($a['code'] ?: '—'); ?></strong></td>
                        <td>
                            <strong><?php echo h($a['title']); ?></strong>
                            <?php if ($a['is_sample']): ?> <span class="badge sample">SAMPLE</span><?php endif; ?>
                            <?php if ($a['description']): ?><div class="hint"><?php echo h($a['description']); ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge <?php echo $badgeCls; ?>"><?php echo h($countdown); ?></span></td>
                        <td><?php echo $a['marks_obtained'] !== null ? h($a['marks_obtained']) . ' / ' : ''; ?><?php echo h($a['total_marks'] ?? '—'); ?></td>
                        <td><span class="badge <?php echo $a['status'] === 'pending' ? 'warn' : 'ok'; ?>"><?php echo h(ucfirst($a['status'])); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Pending Assignment Workflow</h2>
        <?php
        $pendingList = array_filter($assignments, function ($x) { return $x['status'] === 'pending'; });
        if (!$pendingList): ?>
            <p class="subtitle">All assignments are currently submitted or graded.</p>
        <?php else: ?>
            <?php foreach ($pendingList as $a): ?>
            <div class="workflow-box">
                <h3><?php echo h($a['code'] ?: 'Course'); ?> — <?php echo h($a['title']); ?> <?php if ($a['is_sample']): ?><span class="badge sample">SAMPLE</span><?php endif; ?></h3>
                <p class="hint">Instructor: <strong><?php echo h($a['teacher'] ?: 'Verify on CMS'); ?></strong> · Workflow stage: <strong><?php echo h(str_replace('_', ' ', ucfirst($a['workflow_status']))); ?></strong></p>

                <?php if ($a['workflow_status'] === 'none'): ?>
                    <form method="post" class="form">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>">
                        <label><input type="checkbox" name="confirm_topic" value="1"> I confirm the assignment topic and requirements match the CMS brief.</label>
                        <label><input type="checkbox" name="confirm_teacher" value="1"> I confirm the course instructor (<?php echo h($a['teacher'] ?: 'verify on CMS'); ?>).</label>
                        <button type="submit" name="ai_draft" class="btn small">Step 1: Generate AI Study Draft</button>
                    </form>
                <?php elseif ($a['workflow_status'] === 'draft_ready'): ?>
                    <details open>
                        <summary>View AI Study Draft (Review &amp; Rewrite Before Submission)</summary>
                        <pre class="summary-box"><?php echo h($a['ai_draft']); ?></pre>
                    </details>
                    <form method="post" class="btn-row">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>">
                        <button type="submit" name="request_upload" class="btn small">Step 2: Give Permission to Upload</button>
                    </form>
                <?php elseif ($a['workflow_status'] === 'ready_to_upload'): ?>
                    <div class="alert info-bar">
                        <span><strong>Ready for Manual Upload:</strong> Upload your finalized PDF on <strong>cms.mul.edu.pk</strong>, then click the confirmation button.</span>
                        <form method="post" class="form-inline">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="assignment_id" value="<?php echo (int) $a['id']; ?>">
                            <button type="submit" name="confirm_uploaded" class="btn small">Step 4: I Uploaded It on CMS</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Upload Permission Queue</h2>
        <?php if (!$queue): ?>
            <p class="subtitle">No permission requests in the queue.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr><th scope="col">Assignment</th><th scope="col">Status</th><th scope="col">Note</th><th scope="col">Action</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($queue as $q): ?>
                        <tr>
                            <td><strong><?php echo h($q['code'] ?: ''); ?></strong> <?php echo h($q['asg_title'] ?: 'Assignment'); ?></td>
                            <td><span class="badge <?php echo $q['status'] === 'pending_approval' ? 'warn' : ($q['status'] === 'rejected' ? 'danger' : 'ok'); ?>"><?php echo h(str_replace('_', ' ', ucfirst($q['status']))); ?></span></td>
                            <td class="hint"><?php echo h($q['note']); ?></td>
                            <td>
                                <?php if ($q['status'] === 'pending_approval'): ?>
                                    <form method="post" class="form-inline">
                            <?php echo csrf_field(); ?>
                                        <input type="hidden" name="queue_id" value="<?php echo (int) $q['id']; ?>">
                                        <input type="hidden" name="decision" value="approved">
                                        <button type="submit" name="queue_decide" class="btn small">Approve</button>
                                    </form>
                                    <form method="post" class="form-inline">
                            <?php echo csrf_field(); ?>
                                        <input type="hidden" name="queue_id" value="<?php echo (int) $q['id']; ?>">
                                        <input type="hidden" name="decision" value="rejected">
                                        <button type="submit" name="queue_decide" class="btn secondary small">Reject</button>
                                    </form>
                                <?php else: ?>
                                    <span class="hint">Decided</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
