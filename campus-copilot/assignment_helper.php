<?php
// ============================================================
// Campus Copilot — assignment_helper.php (Phase 3)
// Permission-Gated AI Assignment Helper:
//   1. Upload .txt, .md, or .docx (strict MIME/size validation)
//      + explicit student permission checkbox
//   2. AI suggests edits to Grammar, Structure, and Formatting
//      (API key stays strictly server-side; works offline too)
//   3. Interactive Before / After comparison per suggestion
//   4. Saves ONLY the changes the student accepts + safe download
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/upload.php';
require_once __DIR__ . '/includes/ai_helper.php';

$uid = current_user_id();
$msg = '';
$msgErr = '';
$activeReview = null;
$recentReviews = [];
$assignments = [];

try {
    $pdo = db();

    // Download revised file (strictly owned by logged-in student)
    if (isset($_GET['download'])) {
        $rid = (int) $_GET['download'];
        $st = $pdo->prepare("SELECT original_filename, final_text FROM assignment_reviews WHERE id = ? AND user_id = ? LIMIT 1");
        $st->execute([$rid, $uid]);
        $rev = $st->fetch();
        if ($rev && $rev['final_text'] !== null) {
            $base = preg_replace('/[^A-Za-z0-9_\-]/', '_', pathinfo($rev['original_filename'], PATHINFO_FILENAME));
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $base . '_revised.txt"');
            echo $rev['final_text'];
            exit;
        }
        http_response_code(404);
        exit('Revised file not found.');
    }

    // Step 1: Upload file + explicit permission -> generate suggestions
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['analyze_upload'])) {
        require_csrf();
        $permission = isset($_POST['grant_permission']);
        $asgId = !empty($_POST['assignment_id']) ? (int) $_POST['assignment_id'] : null;

        if (!$permission) {
            $msgErr = 'You must check the permission box before Campus Copilot can analyze your assignment file.';
        } else {
            $allowedExts = ['txt', 'md', 'docx'];
            $allowedMimes = [
                'text/plain', 'text/markdown', 'text/x-markdown',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip', 'application/octet-stream',
            ];
            $check = validate_uploaded_file($_FILES['assignment_file'] ?? null, $allowedExts, $allowedMimes, 2097152);
            if (!$check['ok']) {
                $msgErr = $check['error'];
            } else {
                $extracted = extract_assignment_text($_FILES['assignment_file']['tmp_name'], $check['ext']);
                if ($extracted === '') {
                    $msgErr = 'Could not extract readable text from the uploaded file.';
                } else {
                    $suggestions = analyze_assignment_text($extracted);
                    $origName = basename((string) $_FILES['assignment_file']['name']);
                    $ins = $pdo->prepare(
                        "INSERT INTO assignment_reviews
                         (user_id, assignment_id, original_filename, original_text, suggestions_json, permission_granted)
                         VALUES (?, ?, ?, ?, ?, 1)"
                    );
                    $ins->execute([$uid, $asgId, $origName, $extracted, json_encode($suggestions)]);
                    $newId = (int) $pdo->lastInsertId();
                    // Persist uploaded binary privately in hosted TiDB Cloud (survives Vercel serverless cold starts)
                    try {
                        $rawBin = @file_get_contents($_FILES['assignment_file']['tmp_name']);
                        if ($rawBin !== false && strlen($rawBin) <= 2097152) {
                            $pdo->prepare("INSERT INTO file_blobs (user_id, review_id, filename, mime_type, content, size_bytes) VALUES (?, ?, ?, ?, ?, ?)")
                                ->execute([$uid, $newId, $origName, $check['mime'] ?? 'application/octet-stream', $rawBin, strlen($rawBin)]);
                        }
                    } catch (Throwable $blobErr) {
                        // Non-fatal if file_blobs not migrated yet
                    }
                    header('Location: assignment_helper.php?review=' . $newId . '&msg=' . urlencode('Analysis complete: ' . count($suggestions) . ' suggestion(s) ready for your review.'));
                    exit;
                }
            }
        }
    }

    // Step 2: Save ONLY the accepted changes
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_accepted'])) {
        require_csrf();
        $rid = (int) ($_POST['review_id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM assignment_reviews WHERE id = ? AND user_id = ? LIMIT 1");
        $st->execute([$rid, $uid]);
        $rev = $st->fetch();
        if (!$rev) {
            $msgErr = 'Review session not found.';
        } else {
            $suggestions = json_decode((string) $rev['suggestions_json'], true) ?: [];
            $acceptedIds = array_map('intval', $_POST['accept_ids'] ?? []);
            $finalText = apply_accepted_suggestions($rev['original_text'], $suggestions, $acceptedIds);
            $pdo->prepare(
                "UPDATE assignment_reviews SET accepted_ids_json = ?, final_text = ? WHERE id = ? AND user_id = ?"
            )->execute([json_encode($acceptedIds), $finalText, $rid, $uid]);
            header('Location: assignment_helper.php?review=' . $rid . '&msg=' . urlencode('Saved ' . count($acceptedIds) . ' accepted edit(s). Rejected suggestions were left untouched.'));
            exit;
        }
    }

    if (isset($_GET['msg'])) {
        $msg = (string) $_GET['msg'];
    }

    $assignments = $pdo->query(
        "SELECT a.id, a.title, c.code FROM assignments a LEFT JOIN courses c ON a.course_id = c.id ORDER BY a.due_date ASC"
    )->fetchAll();

    $rStmt = $pdo->prepare(
        "SELECT id, original_filename, final_text IS NOT NULL AS has_saved, created_at
         FROM assignment_reviews WHERE user_id = ? ORDER BY created_at DESC LIMIT 10"
    );
    $rStmt->execute([$uid]);
    $recentReviews = $rStmt->fetchAll();

    if (isset($_GET['review'])) {
        $aStmt = $pdo->prepare("SELECT * FROM assignment_reviews WHERE id = ? AND user_id = ? LIMIT 1");
        $aStmt->execute([(int) $_GET['review'], $uid]);
        $activeReview = $aStmt->fetch() ?: null;
    }
} catch (PDOException $e) {
    $msgErr = 'Database error: ' . $e->getMessage();
}

$layout = 'app';
$pageTitle = 'Assignment Helper';
$active = 'assignment_helper';
require_once __DIR__ . '/includes/header.php';
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">AI Writing Editor · Grammar · Structure · Formatting</span>
            <h1 class="page-title">Assignment Helper</h1>
            <p class="subtitle">Upload your draft with explicit permission, review before/after suggestions, and save only the edits you accept.</p>
        </div>
        <div class="page-actions">
            <a href="assignments.php" class="btn secondary small">&larr; Assignments</a>
            <a href="chat.php" class="btn secondary small">AI Chat</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
    <?php if ($msgErr): ?><div class="alert error"><?php echo h($msgErr); ?></div><?php endif; ?>

    <section class="grid-2">
        <article class="card">
            <h2>1. Upload Draft &amp; Grant Permission</h2>
            <p class="subtitle">Supported formats: <code>.txt</code>, <code>.md</code>, or <code>.docx</code> (max 2 MB). API keys stay strictly on the server.</p>
            <form method="post" enctype="multipart/form-data" class="form">
                <?php echo csrf_field(); ?>
                <label>Link to Assignment (optional)
                    <select name="assignment_id">
                        <option value="">General / Standalone Draft</option>
                        <?php foreach ($assignments as $a): ?>
                            <option value="<?php echo (int) $a['id']; ?>"><?php echo h(($a['code'] ? $a['code'] . ' — ' : '') . $a['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Upload Assignment File (.txt, .md, .docx)
                    <input type="file" name="assignment_file" accept=".txt,.md,.docx" required>
                </label>
                <label>
                    <input type="checkbox" name="grant_permission" value="1" required>
                    I grant Campus Copilot permission to analyze this file and suggest grammar, structure, and formatting improvements (no changes are saved until I accept them).
                </label>
                <button type="submit" name="analyze_upload" class="btn">Analyze Draft &amp; Suggest Edits</button>
            </form>
        </article>

        <article class="card">
            <h2>Recent Review Sessions</h2>
            <?php if (!$recentReviews): ?>
                <p class="subtitle">No assignment drafts reviewed yet. Upload a file on the left to start.</p>
            <?php else: ?>
                <ul class="list">
                    <?php foreach ($recentReviews as $rr): ?>
                    <li>
                        <a href="assignment_helper.php?review=<?php echo (int) $rr['id']; ?>"><strong><?php echo h($rr['original_filename']); ?></strong></a>
                        <span class="badge <?php echo !empty($rr['has_saved']) ? 'ok' : 'warn'; ?>"><?php echo !empty($rr['has_saved']) ? 'Saved' : 'Pending Review'; ?></span>
                        <div class="hint"><?php echo h(date('d M Y, H:i', strtotime($rr['created_at']))); ?></div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </article>
    </section>

    <?php if ($activeReview):
        $suggestions = json_decode((string) $activeReview['suggestions_json'], true) ?: [];
        $acceptedIds = json_decode((string) ($activeReview['accepted_ids_json'] ?? '[]'), true) ?: [];
        $acceptedMap = array_flip(array_map('intval', $acceptedIds));
    ?>
    <section class="card">
        <div class="page-head">
            <div>
                <span class="eyebrow">Before / After Review</span>
                <h2>Suggestions for <?php echo h($activeReview['original_filename']); ?></h2>
                <p class="subtitle">Check only the suggestions you want to apply. Unchecked edits will be rejected and left untouched.</p>
            </div>
            <?php if ($activeReview['final_text'] !== null): ?>
                <div class="page-actions">
                    <a href="assignment_helper.php?download=<?php echo (int) $activeReview['id']; ?>" class="btn secondary small">Download Revised File</a>
                    <a href="cms.php?review_id=<?php echo (int) $activeReview['id']; ?>#prepare-submission" class="btn small">Prepare for CMS Upload &rarr;</a>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$suggestions): ?>
            <div class="alert ok">No grammar, structure, or formatting issues were found in this draft.</div>
        <?php else: ?>
            <form method="post" class="form">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="review_id" value="<?php echo (int) $activeReview['id']; ?>">

                <?php foreach ($suggestions as $s):
                    $sid = (int) $s['id'];
                    $checked = $activeReview['final_text'] === null ? true : isset($acceptedMap[$sid]);
                    $catCls = $s['category'] === 'grammar' ? 'danger' : ($s['category'] === 'structure' ? 'warn' : 'neutral');
                ?>
                <div class="diff-card">
                    <div class="diff-card-head">
                        <label class="diff-check-label">
                            <input type="checkbox" name="accept_ids[]" value="<?php echo $sid; ?>" <?php echo $checked ? 'checked' : ''; ?>>
                            <span>Accept Edit #<?php echo $sid; ?></span>
                        </label>
                        <span class="badge <?php echo $catCls; ?>"><?php echo h(ucfirst($s['category'])); ?></span>
                    </div>
                    <p class="hint"><?php echo h($s['reason']); ?></p>
                    <div class="diff-grid">
                        <div class="diff-pane diff-before">
                            <span class="diff-pane-label">Before (Original)</span>
                            <pre><?php echo h($s['original']); ?></pre>
                        </div>
                        <div class="diff-pane diff-after">
                            <span class="diff-pane-label">After (Suggested)</span>
                            <pre><?php echo h($s['suggested']); ?></pre>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="btn-row">
                    <button type="submit" name="save_accepted" class="btn">Save Accepted Changes Only</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <?php if ($activeReview['final_text'] !== null): ?>
    <section class="card confirm-card">
        <h2>Your Approved File Is Ready — Upload on CMS Yourself</h2>
        <p class="muted">Download your formatted PDF or DOCX with a Minhaj University Lahore cover page, then upload it manually on <strong>cms.mul.edu.pk</strong>. Campus Copilot never asks for your CMS password and never auto-submits.</p>
        <form method="post" action="download_assignment.php" class="form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="approved_body" value="<?php echo h($activeReview['final_text']); ?>">
            <div class="form-grid-3">
                <label>Course / Subject
                    <input type="text" name="subject" value="<?php echo h($activeReview['course_code'] ?? ''); ?>" placeholder="e.g., CS101" required>
                </label>
                <label>Topic / Title
                    <input type="text" name="topic" value="<?php echo h(pathinfo($activeReview['original_filename'], PATHINFO_FILENAME)); ?>" required>
                </label>
                <label>Instructor
                    <input type="text" name="teacher" placeholder="Instructor name" value="">
                </label>
            </div>
            <div class="btn-row">
                <button type="submit" name="format" value="pdf" class="btn">Download Final PDF (Cover Page)</button>
                <button type="submit" name="format" value="docx" class="btn secondary">Download Final DOCX (Cover Page)</button>
                <a href="https://cms.mul.edu.pk" target="_blank" rel="noopener" class="btn ghost">Open cms.mul.edu.pk &rarr;</a>
                <a href="cms.php?review_id=<?php echo (int) $activeReview['id']; ?>#prepare-submission" class="btn ghost">Log Submission</a>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="page-head">
            <div>
                <h2>Full Document Comparison (Original vs. Saved Final)</h2>
                <p class="subtitle">Only the suggestions you checked were applied.</p>
            </div>
            <a href="assignment_helper.php?download=<?php echo (int) $activeReview['id']; ?>" class="btn small">Download Plain Text</a>
        </div>
        <div class="diff-grid">
            <div class="diff-pane diff-before">
                <span class="diff-pane-label">Original Uploaded File</span>
                <pre><?php echo h($activeReview['original_text']); ?></pre>
            </div>
            <div class="diff-pane diff-after">
                <span class="diff-pane-label">Final Saved Version (Accepted Edits Only)</span>
                <pre><?php echo h($activeReview['final_text']); ?></pre>
            </div>
        </div>
    </section>
    <?php endif; ?>
    <?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
