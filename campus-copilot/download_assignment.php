<?php
// ============================================================
// Campus Copilot — download_assignment.php
// Streams an explicitly approved assignment draft as PDF or DOCX
// with a professional Minhaj University Lahore cover page.
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
require_once __DIR__ . '/includes/sections.php';
require_once __DIR__ . '/includes/doc_export.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    exit('Invalid export request.');
}

$u = current_user();
$uid = current_user_id();
$format = strtolower(trim((string) ($_POST['format'] ?? 'pdf')));
$subject = trim((string) ($_POST['subject'] ?? 'Assignment'));
$topic = trim((string) ($_POST['topic'] ?? 'Assignment Submission'));
$teacher = trim((string) ($_POST['teacher'] ?? 'TBA'));
$body = trim((string) ($_POST['approved_body'] ?? ''));

if ($body === '') {
    http_response_code(400);
    exit('No approved content provided.');
}

$secLabel = 'BSCS';
try {
    $sec = get_user_section(db(), $uid);
    if ($sec) {
        $secLabel = $sec['program'] . ' — Semester ' . $sec['semester'] . ' — Section ' . $sec['section_name'];
    }
} catch (Throwable $e) {
    // Fallback label
}

$meta = [
    'student_name' => $u['name'] ?? 'Student',
    'roll_no' => $u['roll_no'] ?? '',
    'section' => $secLabel,
    'subject' => $subject,
    'teacher' => $teacher,
    'topic' => $topic,
];

$safeSlug = preg_replace('/[^A-Za-z0-9_\-]+/', '_', ($u['roll_no'] ?? 'MUL') . '_' . $subject . '_' . substr($topic, 0, 24));

if ($format === 'docx') {
    $bin = generate_assignment_docx($meta, $body);
    if ($bin === null) {
        http_response_code(500);
        exit('DOCX export requires PHP ZipArchive extension.');
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $safeSlug . '.docx"');
    header('Content-Length: ' . strlen($bin));
    echo $bin;
    exit;
}

$pdf = generate_assignment_pdf($meta, $body);
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $safeSlug . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
