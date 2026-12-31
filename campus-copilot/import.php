<?php
// ============================================================
// Campus Copilot — import.php (Part 1B: Smart Import)
// Upload timetable as CSV, ICS, PDF, or Image/Screenshot.
// Always shows an editable Confirmation Screen before saving,
// with automatic duplicate detection.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();

require_once __DIR__ . '/includes/sections.php';
require_once __DIR__ . '/includes/importer.php';

$pdo = db();
run_portal_migrations($pdo);
$canSection = is_admin_or_cr();
$sections = get_all_sections($pdo);
$userSection = get_user_section($pdo, $uid);

$msg = '';
$msgError = '';
$previewItems = [];
$targetScope = 'personal';
$targetSectionId = $userSection ? (int) $userSection['id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    // Step 1: Extract from uploaded file or pasted text -> Preview for confirmation
    if (isset($_POST['extract_timetable'])) {
        $targetScope = ($canSection && ($_POST['scope'] ?? '') === 'section') ? 'section' : 'personal';
        $targetSectionId = (int) ($_POST['section_id'] ?? $targetSectionId);
        $pasted = trim((string) ($_POST['pasted_text'] ?? ''));

        if (!empty($_FILES['import_file']['tmp_name']) && is_uploaded_file($_FILES['import_file']['tmp_name'])) {
            $file = $_FILES['import_file'];
            $size = (int) ($file['size'] ?? 0);
            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            if ($size <= 0 || $size > 5 * 1024 * 1024) {
                $msgError = 'File must be between 1 byte and 5 MB.';
            } else {
                $raw = file_get_contents($file['tmp_name']);
                if ($ext === 'csv' || $ext === 'txt') {
                    $previewItems = parse_timetable_csv($raw);
                    if (empty($previewItems)) {
                        $previewItems = parse_timetable_text($raw);
                    }
                } elseif ($ext === 'ics') {
                    $previewItems = parse_timetable_ics($raw);
                } elseif ($ext === 'pdf') {
                    $pdfText = extract_pdf_text_basic($raw);
                    $previewItems = parse_timetable_text($pdfText);
                    if (empty($previewItems)) {
                        $aiRes = extract_timetable_with_ai($pdfText);
                        if ($aiRes['ok']) {
                            $previewItems = $aiRes['items'];
                        } else {
                            $msgError = $aiRes['error'];
                        }
                    }
                } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                    $mime = $ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg');
                    $aiRes = extract_timetable_with_ai('', base64_encode($raw), $mime);
                    if ($aiRes['ok']) {
                        $previewItems = $aiRes['items'];
                    } else {
                        $msgError = $aiRes['error'];
                    }
                } else {
                    $msgError = 'Unsupported file type. Upload CSV, ICS, PDF, PNG, JPG, or WEBP.';
                }
            }
        } elseif ($pasted !== '') {
            $previewItems = parse_timetable_csv($pasted);
            if (empty($previewItems)) {
                $previewItems = parse_timetable_text($pasted);
            }
        } else {
            $msgError = 'Please upload a timetable file (CSV/ICS/PDF/Image) or paste schedule lines.';
        }

        if ($msgError === '' && empty($previewItems)) {
            $msgError = 'No lectures could be detected. Try CSV format: Day, Start, End, Course Code, Course Name, Teacher, Room.';
        }
    }

    // Step 2: Confirm & Save extracted items with duplicate detection
    if (isset($_POST['confirm_save'])) {
        $targetScope = ($canSection && ($_POST['scope'] ?? '') === 'section') ? 'section' : 'personal';
        $targetSectionId = (int) ($_POST['section_id'] ?? $targetSectionId);
        $days = $_POST['day'] ?? [];
        $starts = $_POST['start'] ?? [];
        $ends = $_POST['end'] ?? [];
        $codes = $_POST['code'] ?? [];
        $names = $_POST['name'] ?? [];
        $teachers = $_POST['teacher'] ?? [];
        $rooms = $_POST['room'] ?? [];
        $keep = $_POST['keep'] ?? [];

        $dayMap = section_day_map();
        $saved = 0;
        $skipped = 0;

        foreach ($days as $i => $dVal) {
            if (!isset($keep[$i])) continue;
            $dayName = normalize_day_name($dVal);
            $dayNum = $dayMap[$dayName] ?? 1;
            $stTime = normalize_time_24($starts[$i] ?? '09:00') . ':00';
            $enTime = normalize_time_24($ends[$i] ?? '10:30') . ':00';
            $code = strtoupper(trim((string) ($codes[$i] ?? 'COURSE')));
            $name = trim((string) ($names[$i] ?? $code));
            $teacher = trim((string) ($teachers[$i] ?? 'TBA'));
            $room = trim((string) ($rooms[$i] ?? 'TBA'));
            if ($stTime >= $enTime) continue;

            if ($targetScope === 'section' && $targetSectionId > 0) {
                $dup = $pdo->prepare(
                    "SELECT COUNT(*) FROM section_timetable
                     WHERE section_id = ? AND day_of_week = ? AND start_time = ? AND course_code = ?"
                );
                $dup->execute([$targetSectionId, $dayName, $stTime, $code]);
                if ((int) $dup->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $pdo->prepare(
                    "INSERT INTO section_timetable (section_id, day_of_week, start_time, end_time, course_code, course_name, teacher_name, room, is_sample, updated_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)"
                )->execute([$targetSectionId, $dayName, $stTime, $enTime, $code, $name, $teacher, $room, $uid]);
                $saved++;
            } else {
                // Ensure course exists or match by code
                $cSt = $pdo->prepare("SELECT id FROM courses WHERE code = ? LIMIT 1");
                $cSt->execute([$code]);
                $cid = (int) $cSt->fetchColumn();
                if ($cid === 0) {
                    $pdo->prepare("INSERT INTO courses (code, title, teacher, credit_hours) VALUES (?, ?, ?, 3)")
                        ->execute([$code, $name, $teacher]);
                    $cid = (int) $pdo->lastInsertId();
                }
                $dup = $pdo->prepare(
                    "SELECT COUNT(*) FROM timetable
                     WHERE user_id = ? AND day_of_week = ? AND start_time = ? AND course_id = ?"
                );
                $dup->execute([$uid, $dayNum, $stTime, $cid]);
                if ((int) $dup->fetchColumn() > 0) {
                    $skipped++;
                    continue;
                }
                $pdo->prepare(
                    "INSERT INTO timetable (user_id, course_id, day_of_week, start_time, end_time, room, is_sample)
                     VALUES (?, ?, ?, ?, ?, ?, 0)"
                )->execute([$uid, $cid, $dayNum, $stTime, $enTime, $room]);
                $saved++;
            }
        }

        if ($targetScope === 'section' && $targetSectionId > 0 && $saved > 0) {
            broadcast_section_change($pdo, $targetSectionId, 'timetable', null, 'import', "Imported {$saved} lecture(s) into the section timetable.", $uid);
        }

        $msg = "Saved {$saved} lecture(s) to " . ($targetScope === 'section' ? 'Section Timetable' : 'your Personal Timetable')
             . ($skipped > 0 ? " ({$skipped} duplicate(s) automatically skipped)." : '.');
    }
}

$layout = 'app';
$pageTitle = 'Smart Import';
$active = 'import';
require_once __DIR__ . '/includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Smart Timetable Import</h1>
        <p class="muted">Upload a timetable as CSV, ICS calendar, PDF, or screenshot. Every extracted lecture is shown for your confirmation before saving, and duplicates are automatically skipped.</p>
    </div>
    <div class="btn-row">
        <a href="timetable.php" class="btn secondary small">View Timetable</a>
        <a href="export_calendar.php" class="btn ghost small">Export .ics</a>
    </div>
</div>

<?php if ($msg): ?><div class="alert ok"><?php echo h($msg); ?></div><?php endif; ?>
<?php if ($msgError): ?><div class="alert error"><?php echo h($msgError); ?></div><?php endif; ?>

<?php if (!empty($previewItems)): ?>
    <div class="card confirm-card">
        <h2>Confirm Extracted Lectures (<?php echo count($previewItems); ?> found)</h2>
        <p class="muted">Review and edit any field below. Uncheck any row you do not want to save. Nothing has been saved yet.</p>
        <form method="post">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="scope" value="<?php echo h($targetScope); ?>">
            <input type="hidden" name="section_id" value="<?php echo (int) $targetSectionId; ?>">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Save</th>
                            <th>Day</th>
                            <th>Start</th>
                            <th>End</th>
                            <th>Code</th>
                            <th>Course Name</th>
                            <th>Teacher</th>
                            <th>Room</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($previewItems as $i => $item): ?>
                            <tr>
                                <td><input type="checkbox" name="keep[<?php echo $i; ?>]" value="1" checked></td>
                                <td><input type="text" name="day[<?php echo $i; ?>]" value="<?php echo h($item['day']); ?>" required></td>
                                <td><input type="time" name="start[<?php echo $i; ?>]" value="<?php echo h($item['start']); ?>" required></td>
                                <td><input type="time" name="end[<?php echo $i; ?>]" value="<?php echo h($item['end']); ?>" required></td>
                                <td><input type="text" name="code[<?php echo $i; ?>]" value="<?php echo h($item['code']); ?>" required></td>
                                <td><input type="text" name="name[<?php echo $i; ?>]" value="<?php echo h($item['name']); ?>"></td>
                                <td><input type="text" name="teacher[<?php echo $i; ?>]" value="<?php echo h($item['teacher']); ?>"></td>
                                <td><input type="text" name="room[<?php echo $i; ?>]" value="<?php echo h($item['room']); ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="btn-row" style="margin-top:1rem">
                <button type="submit" name="confirm_save" class="btn">Confirm &amp; Save Selected Lectures</button>
                <a href="import.php" class="btn ghost">Cancel</a>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <h2>Upload Timetable File</h2>
        <form method="post" enctype="multipart/form-data" class="form">
            <?php echo csrf_field(); ?>
            <?php if ($canSection): ?>
                <label>Import Destination (Admin / CR)
                    <select name="scope">
                        <option value="personal">Personal Timetable (Only Me)</option>
                        <option value="section">Section Timetable (Shared with All Section Students)</option>
                    </select>
                </label>
                <label>Target Section
                    <select name="section_id">
                        <?php foreach ($sections as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) $s['id'] === $targetSectionId ? 'selected' : ''; ?>>
                                <?php echo h($s['program'] . ' — Sem ' . $s['semester'] . ' — Section ' . $s['section_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label>Choose File (CSV, ICS, PDF, PNG, JPG, WEBP — max 5 MB)
                <input type="file" name="import_file" accept=".csv,.ics,.pdf,.png,.jpg,.jpeg,.webp">
            </label>
            <label>Or Paste CSV / Schedule Lines Directly
                <textarea name="pasted_text" rows="5" placeholder="Day,Start,End,Course Code,Course Name,Teacher,Room&#10;Monday,09:00,10:30,COMP340,Web Technologies,Mehroz Khalid,Lab-3"></textarea>
            </label>
            <button type="submit" name="extract_timetable" class="btn">Extract &amp; Preview Lectures</button>
        </form>
    </div>

    <div class="card">
        <h2>Supported Formats &amp; Rules</h2>
        <ul>
            <li><strong>CSV (Works offline, no AI key needed):</strong> Columns <code>Day, Start, End, Course Code, Course Name, Teacher, Room</code>.</li>
            <li><strong>ICS Calendar:</strong> Standard <code>.ics</code> files exported from Google Calendar or Outlook.</li>
            <li><strong>PDF / Screenshot (Image):</strong> Extracts text directly or uses server-side Vision AI when <code>AI_API_KEY</code> is configured.</li>
            <li><strong>Duplicate Protection:</strong> Re-importing the same timetable skips existing slots automatically.</li>
            <li><strong>CMS Privacy:</strong> Never asks for your <code>cms.mul.edu.pk</code> password.</li>
        </ul>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
