<?php
// ============================================================
// Campus Copilot — cms.php (Phase 4 Upgraded MUL CMS Hub)
// Verified Research Finding: cms.mul.edu.pk has NO official
// public student API. Campus Copilot NEVER asks for or stores
// CMS passwords and NEVER auto-uploads assignments.
// Instead, this page provides:
//   1. Final File Preparation (standardized MUL filename + SHA-256
//      checksum) + one-click link to open cms.mul.edu.pk manually
//   2. Immutable Submission Audit Log (`cms_submissions`)
//   3. One-click official CMS links & safe CSV/TXT data import
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/upload.php';
require_once __DIR__ . '/includes/notifications.php';

$uid = current_user_id();
$user = current_user();
$preselectedReviewId = isset($_GET['review_id']) ? (int) $_GET['review_id'] : 0;

$msg = '';
$msgErr = '';
$courses = [];
$courseByCode = [];
$assignments = [];
$savedReviews = [];
$submissions = [];

try {
    $pdo = db();
    $courses = $pdo->query("SELECT id, code, title FROM courses ORDER BY code ASC")->fetchAll();
    foreach ($courses as $c) {
        $courseByCode[strtoupper($c['code'])] = (int) $c['id'];
    }

    // Prepare Final File Package for Manual CMS Upload (logged with SHA-256)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['prepare_submission'])) {
        require_csrf();
        $asgId = !empty($_POST['assignment_id']) ? (int) $_POST['assignment_id'] : null;
        $revId = !empty($_POST['review_id']) ? (int) $_POST['review_id'] : null;
        $confirmReview = isset($_POST['confirm_reviewed']);

        if (!$confirmReview) {
            $msgErr = 'Please confirm that you have reviewed the final file before preparing your submission package.';
        } else {
            $preparedName = '';
            $sha256 = '';
            $note = '';

            if ($revId) {
                $rStmt = $pdo->prepare("SELECT * FROM assignment_reviews WHERE id = ? AND user_id = ? AND final_text IS NOT NULL LIMIT 1");
                $rStmt->execute([$revId, $uid]);
                $rev = $rStmt->fetch();
                if (!$rev) {
                    $msgErr = 'Selected Assignment Helper review not found or has no saved final version.';
                } else {
                    $cleanRoll = preg_replace('/[^A-Za-z0-9]/', '', $user['roll_no']);
                    $cleanBase = preg_replace('/[^A-Za-z0-9_\-]/', '_', pathinfo($rev['original_filename'], PATHINFO_FILENAME));
                    $preparedName = "Roll{$cleanRoll}_{$cleanBase}_Final.txt";
                    $sha256 = hash('sha256', (string) $rev['final_text']);
                    $note = 'Prepared from Assignment Helper review #' . $revId;
                }
            } elseif (!empty($_FILES['final_file']['name'])) {
                $check = validate_uploaded_file(
                    $_FILES['final_file'],
                    ['pdf', 'docx', 'txt', 'md'],
                    [
                        'application/pdf', 'text/plain', 'text/markdown', 'text/x-markdown',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/zip', 'application/octet-stream',
                    ],
                    5242880
                );
                if (!$check['ok']) {
                    $msgErr = $check['error'];
                } else {
                    $cleanRoll = preg_replace('/[^A-Za-z0-9]/', '', $user['roll_no']);
                    $cleanBase = preg_replace('/[^A-Za-z0-9_\-]/', '_', pathinfo((string) $_FILES['final_file']['name'], PATHINFO_FILENAME));
                    $preparedName = "Roll{$cleanRoll}_{$cleanBase}_Final." . $check['ext'];
                    $sha256 = (string) hash_file('sha256', $_FILES['final_file']['tmp_name']);
                    $note = 'Prepared from student-verified local file (' . round($check['size'] / 1024, 1) . ' KB)';
                }
            } else {
                $msgErr = 'Select a saved Assignment Helper review or choose a finalized file to prepare.';
            }

            if ($msgErr === '' && $preparedName !== '' && $sha256 !== '') {
                $ins = $pdo->prepare(
                    "INSERT INTO cms_submissions (user_id, assignment_id, review_id, prepared_filename, file_sha256, status, cms_url, notes)
                     VALUES (?, ?, ?, ?, ?, 'prepared', 'https://cms.mul.edu.pk', ?)"
                );
                $ins->execute([$uid, $asgId, $revId, $preparedName, $sha256, $note]);
                $msg = "Final package \"{$preparedName}\" prepared (SHA-256 recorded). Upload it manually on cms.mul.edu.pk, then click Confirm Manual Upload below.";
            }
        }
    }

    // Confirm Manual CMS Upload (updates submission audit log + assignment status)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_manual_upload'])) {
        require_csrf();
        $sid = (int) ($_POST['submission_id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM cms_submissions WHERE id = ? AND user_id = ? LIMIT 1");
        $st->execute([$sid, $uid]);
        $sub = $st->fetch();
        if ($sub) {
            $pdo->prepare("UPDATE cms_submissions SET status = 'confirmed_manual', confirmed_at = NOW() WHERE id = ? AND user_id = ?")
                ->execute([$sid, $uid]);
            if (!empty($sub['assignment_id'])) {
                $pdo->prepare("UPDATE assignments SET status = 'submitted' WHERE id = ?")->execute([(int) $sub['assignment_id']]);
            }
            notifyCreate($pdo, 'assignment', 'CMS Submission Confirmed', "Confirmed manual CMS upload for {$sub['prepared_filename']}.", 'cms.php', 0, $uid);
            $msg = "Submission #{$sid} marked as Confirmed Manual Upload on cms.mul.edu.pk.";
        }
    }

    // Import CMS Assignments (paste or safely validated CSV/TXT upload)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_assignments'])) {
        require_csrf();
        $rawText = trim($_POST['cms_assignments'] ?? '');
        if (!empty($_FILES['assignments_file']['name'])) {
            $check = validate_uploaded_file($_FILES['assignments_file']);
            if (!$check['ok']) {
                $msgErr = $check['error'];
            } else {
                $rawText = trim((string) file_get_contents($_FILES['assignments_file']['tmp_name']));
            }
        }
        if ($msgErr === '' && $rawText === '') {
            $msgErr = 'Please paste your CMS assignment lines or upload a CSV/text file.';
        } elseif ($msgErr === '') {
            $lines = preg_split('/\r\n|\r|\n/', $rawText);
            $imported = 0;
            $ins = $pdo->prepare(
                "INSERT INTO assignments (course_id, title, description, total_marks, due_date, status, is_sample)
                 VALUES (?, ?, 'Imported from MUL CMS by student.', ?, ?, 'pending', 0)"
            );
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || stripos($line, 'course_code') === 0) continue;
                $sep = strpos($line, '|') !== false ? '|' : ',';
                $parts = array_map('trim', explode($sep, $line));
                if (count($parts) < 2) continue;
                $code = strtoupper($parts[0]);
                $title = $parts[1];
                $due = isset($parts[2]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[2]) ? $parts[2] : null;
                $marks = isset($parts[3]) && is_numeric($parts[3]) ? (int) $parts[3] : null;
                $cid = $courseByCode[$code] ?? null;
                if ($title !== '') {
                    $ins->execute([$cid, $title, $marks, $due]);
                    $imported++;
                }
            }
            $msg = "Imported {$imported} assignment(s) into Campus Copilot. Automated deadline reminders will now track them.";
        }
    }

    // Import CMS Marks / Results (paste or safely validated CSV/TXT upload)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_marks'])) {
        require_csrf();
        $rawText = trim($_POST['cms_marks'] ?? '');
        if (!empty($_FILES['marks_file']['name'])) {
            $check = validate_uploaded_file($_FILES['marks_file']);
            if (!$check['ok']) {
                $msgErr = $check['error'];
            } else {
                $rawText = trim((string) file_get_contents($_FILES['marks_file']['tmp_name']));
            }
        }
        if ($msgErr === '' && $rawText === '') {
            $msgErr = 'Please paste your CMS marks lines or upload a CSV/text file.';
        } elseif ($msgErr === '') {
            $lines = preg_split('/\r\n|\r|\n/', $rawText);
            $imported = 0;
            $ins = $pdo->prepare(
                "INSERT INTO grades (course_id, assessment, marks_obtained, total_marks, weightage, is_sample)
                 VALUES (?, ?, ?, ?, ?, 0)"
            );
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || stripos($line, 'course_code') === 0) continue;
                $sep = strpos($line, '|') !== false ? '|' : ',';
                $parts = array_map('trim', explode($sep, $line));
                if (count($parts) < 4) continue;
                $code = strtoupper($parts[0]);
                $assessment = $parts[1];
                $obt = is_numeric($parts[2]) ? (float) $parts[2] : null;
                $tot = is_numeric($parts[3]) ? (float) $parts[3] : 100.0;
                $wt = isset($parts[4]) && is_numeric($parts[4]) ? (float) $parts[4] : 10.0;
                $cid = $courseByCode[$code] ?? null;
                if ($cid && $assessment !== '' && $tot > 0) {
                    $ins->execute([$cid, $assessment, $obt, $tot, $wt]);
                    $imported++;
                }
            }
            $msg = "Imported {$imported} assessment mark record(s) into GPA Calculator & Grade Predictor.";
        }
    }

    $assignments = $pdo->query(
        "SELECT a.id, a.title, a.status, c.code FROM assignments a LEFT JOIN courses c ON a.course_id = c.id ORDER BY a.status ASC, a.due_date ASC"
    )->fetchAll();

    $rvStmt = $pdo->prepare(
        "SELECT id, original_filename, assignment_id, updated_at FROM assignment_reviews
         WHERE user_id = ? AND final_text IS NOT NULL ORDER BY updated_at DESC LIMIT 15"
    );
    $rvStmt->execute([$uid]);
    $savedReviews = $rvStmt->fetchAll();

    $sStmt = $pdo->prepare(
        "SELECT s.*, a.title AS asg_title, c.code FROM cms_submissions s
         LEFT JOIN assignments a ON s.assignment_id = a.id
         LEFT JOIN courses c ON a.course_id = c.id
         WHERE s.user_id = ? ORDER BY s.prepared_at DESC LIMIT 20"
    );
    $sStmt->execute([$uid]);
    $submissions = $sStmt->fetchAll();
} catch (PDOException $e) {
    $msgErr = 'Database error: ' . $e->getMessage();
}

$layout = 'app';
$pageTitle = 'MUL CMS Hub';
$active = 'cms';
require_once __DIR__ . '/includes/header.php';
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">Minhaj University Lahore · cms.mul.edu.pk</span>
            <h1 class="page-title">MUL CMS Hub &amp; Submission Log</h1>
            <p class="subtitle">Prepare verified final files, open official CMS pages for manual upload, and maintain an immutable submission log.</p>
        </div>
        <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="btn small">Open cms.mul.edu.pk &rarr;</a>
    </div>

    <div class="alert warn">
        <strong>Verified API Research &amp; Security Policy:</strong> Minhaj University Lahore's CMS (<code>cms.mul.edu.pk</code>) does <strong>not</strong> offer an official public student API. Campus Copilot therefore <strong>never asks for or stores your CMS password</strong> and <strong>never submits files automatically</strong>. Prepare your reviewed final file below, upload it yourself on <code>cms.mul.edu.pk</code>, and record your confirmation in the Submission Audit Log.
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($msgErr): ?><div class="alert error"><?php echo h($msgErr); ?></div><?php endif; ?>

    <!-- Phase 4: Final File Preparation & Manual Upload Confirmation -->
    <section class="grid-2" id="prepare-submission">
        <article class="card">
            <h2>Prepare Final File for Manual CMS Upload</h2>
            <p class="subtitle">Generates a standardized filename + SHA-256 integrity checksum and logs the package before you upload on CMS.</p>
            <form method="post" enctype="multipart/form-data" class="form">
                <?php echo csrf_field(); ?>
                <label>Assignment
                    <select name="assignment_id">
                        <option value="">General / Unlinked Submission</option>
                        <?php foreach ($assignments as $a): ?>
                            <option value="<?php echo (int) $a['id']; ?>"><?php echo h(($a['code'] ? $a['code'] . ' — ' : '') . $a['title']); ?> (<?php echo h(ucfirst($a['status'])); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Use Saved Assignment Helper Draft (optional)
                    <select name="review_id">
                        <option value="">— Or upload a local finalized file below —</option>
                        <?php foreach ($savedReviews as $rv): ?>
                            <option value="<?php echo (int) $rv['id']; ?>" <?php echo (int) $rv['id'] === $preselectedReviewId ? 'selected' : ''; ?>>
                                #<?php echo (int) $rv['id']; ?> — <?php echo h($rv['original_filename']); ?> (saved <?php echo h(date('d M, H:i', strtotime($rv['updated_at']))); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Or Select Local Finalized File (.pdf, .docx, .txt, .md — max 5 MB)
                    <input type="file" name="final_file" accept=".pdf,.docx,.txt,.md">
                </label>
                <label>
                    <input type="checkbox" name="confirm_reviewed" value="1" required>
                    I have reviewed this final file and understand I will upload it manually on cms.mul.edu.pk.
                </label>
                <button type="submit" name="prepare_submission" class="btn">Prepare Final Package</button>
            </form>
        </article>

        <article class="card">
            <h2>One-Click Official CMS Pages (New Tab)</h2>
            <div class="grid-2">
                <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="card tool-card">
                    <span class="badge neutral">Portal</span>
                    <h3>CMS Login</h3>
                    <p>Sign in directly on cms.mul.edu.pk.</p>
                </a>
                <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="card tool-card">
                    <span class="badge neutral">Upload</span>
                    <h3>CMS Assignments</h3>
                    <p>Upload your prepared final file manually.</p>
                </a>
                <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="card tool-card">
                    <span class="badge neutral">Finance</span>
                    <h3>Fee Challan</h3>
                    <p>Verify exact fee amount &amp; upload receipt.</p>
                </a>
                <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="card tool-card">
                    <span class="badge neutral">Notices</span>
                    <h3>CMS Notifications</h3>
                    <p>Read official university notices.</p>
                </a>
            </div>
        </article>
    </section>

    <section class="card">
        <h2>Submission Audit Log</h2>
        <?php if (!$submissions): ?>
            <p class="subtitle">No prepared or confirmed submissions yet. Prepare a final file above to start your audit log.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th scope="col">Assignment</th>
                            <th scope="col">Prepared Filename</th>
                            <th scope="col">SHA-256 Checksum</th>
                            <th scope="col">Status</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($submissions as $s): ?>
                        <tr>
                            <td><strong><?php echo h($s['code'] ?: ''); ?></strong> <?php echo h($s['asg_title'] ?: 'Standalone'); ?></td>
                            <td>
                                <strong><?php echo h($s['prepared_filename']); ?></strong>
                                <?php if ($s['notes']): ?><div class="hint"><?php echo h($s['notes']); ?></div><?php endif; ?>
                            </td>
                            <td><code><?php echo h(substr($s['file_sha256'], 0, 16)); ?>…</code></td>
                            <td>
                                <span class="badge <?php echo $s['status'] === 'confirmed_manual' ? 'ok' : 'warn'; ?>">
                                    <?php echo $s['status'] === 'confirmed_manual' ? 'Confirmed Manual' : 'Prepared'; ?>
                                </span>
                                <div class="hint"><?php echo h(date('d M Y, H:i', strtotime($s['confirmed_at'] ?: $s['prepared_at']))); ?></div>
                            </td>
                            <td>
                                <?php if (!empty($s['review_id'])): ?>
                                    <a href="assignment_helper.php?download=<?php echo (int) $s['review_id']; ?>" class="btn secondary small">Download</a>
                                <?php endif; ?>
                                <?php if ($s['status'] === 'prepared'): ?>
                                    <a href="<?php echo h($s['cms_url']); ?>" target="_blank" rel="noopener" class="btn secondary small">Open CMS</a>
                                    <form method="post" class="form-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="submission_id" value="<?php echo (int) $s['id']; ?>">
                                        <button type="submit" name="confirm_manual_upload" class="btn small">Confirm Manual Upload</button>
                                    </form>
                                <?php else: ?>
                                    <span class="hint">Logged</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="grid-2">
        <article class="card">
            <h2>Import CMS Assignments</h2>
            <p class="subtitle">Format: <code>COURSE_CODE | Title | YYYY-MM-DD | Total Marks</code></p>
            <form method="post" enctype="multipart/form-data" class="form">
                <?php echo csrf_field(); ?>
                <label>Paste Assignment List (one per line)
                    <textarea name="cms_assignments" rows="4" placeholder="COMP340 | Assignment 4 - MPI Basics | 2026-12-28 | 20"></textarea>
                </label>
                <label>Or Upload CSV / TXT File (optional, max 2 MB)
                    <input type="file" name="assignments_file" accept=".csv,.txt">
                </label>
                <button type="submit" name="import_assignments" class="btn secondary">Import Assignments</button>
            </form>
        </article>

        <article class="card">
            <h2>Import CMS Marks / Results</h2>
            <p class="subtitle">Format: <code>COURSE_CODE | Assessment | Obtained | Total | Weightage%</code></p>
            <form method="post" enctype="multipart/form-data" class="form">
                <?php echo csrf_field(); ?>
                <label>Paste Marks List (one per line)
                    <textarea name="cms_marks" rows="4" placeholder="COMP336 | Quiz 2 | 9 | 10 | 10"></textarea>
                </label>
                <label>Or Upload CSV / TXT File (optional, max 2 MB)
                    <input type="file" name="marks_file" accept=".csv,.txt">
                </label>
                <button type="submit" name="import_marks" class="btn secondary">Import Marks</button>
            </form>
        </article>
    </section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
