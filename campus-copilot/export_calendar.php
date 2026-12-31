<?php
// ============================================================
// Campus Copilot — export_calendar.php (Phase 3)
// Exports the logged-in student's weekly lectures, pending
// assignment deadlines, and fee due date as an RFC-5545 .ics
// file compatible with Google Calendar, Apple Calendar & Outlook.
// Usage: export_calendar.php?scope=all|lectures|deadlines
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$uid = current_user_id();
$scope = $_GET['scope'] ?? 'all';
if (!in_array($scope, ['all', 'lectures', 'deadlines'], true)) {
    $scope = 'all';
}

function ics_escape($str)
{
    $str = str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], (string) $str);
    return $str;
}

$byDayMap = [1 => 'MO', 2 => 'TU', 3 => 'WE', 4 => 'TH', 5 => 'FR', 6 => 'SA'];
$pdo = db();
$lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//Campus Copilot//Minhaj University Lahore//EN',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'X-WR-CALNAME:Campus Copilot (MUL)',
    'X-WR-TIMEZONE:Asia/Karachi',
];
$dtStamp = gmdate('Ymd\THis\Z');

// 1. Weekly Timetable Lectures (ONLY this student's private timetable)
if ($scope === 'all' || $scope === 'lectures') {
    $st = $pdo->prepare(
        "SELECT t.*, c.code, c.title, c.teacher FROM timetable t
         LEFT JOIN courses c ON t.course_id = c.id
         WHERE t.user_id = ? ORDER BY t.day_of_week ASC, t.start_time ASC"
    );
    $st->execute([$uid]);
    $todayDow = (int) date('N');
    foreach ($st->fetchAll() as $r) {
        $dow = (int) $r['day_of_week'];
        if (!isset($byDayMap[$dow])) continue;
        $offset = ($dow - $todayDow + 7) % 7;
        $firstDate = date('Ymd', strtotime("+{$offset} days"));
        $startTime = str_replace(':', '', substr($r['start_time'], 0, 8));
        $endTime = str_replace(':', '', substr($r['end_time'], 0, 8));
        $summary = trim(($r['code'] ?: 'Lecture') . ($r['title'] ? ' — ' . $r['title'] : ''));
        $desc = 'Instructor: ' . ($r['teacher'] ?: 'Check CMS');

        $lines[] = 'BEGIN:VEVENT';
        $lines[] = "UID:cc-lec-{$uid}-{$r['id']}@campus-copilot.local";
        $lines[] = "DTSTAMP:{$dtStamp}";
        $lines[] = "DTSTART;TZID=Asia/Karachi:{$firstDate}T{$startTime}";
        $lines[] = "DTEND;TZID=Asia/Karachi:{$firstDate}T{$endTime}";
        $lines[] = "RRULE:FREQ=WEEKLY;BYDAY={$byDayMap[$dow]};COUNT=16";
        $lines[] = 'SUMMARY:' . ics_escape($summary);
        $lines[] = 'LOCATION:' . ics_escape('Room ' . ($r['room'] ?: 'TBA'));
        $lines[] = 'DESCRIPTION:' . ics_escape($desc);
        $lines[] = 'BEGIN:VALARM';
        $lines[] = 'TRIGGER:-PT10M';
        $lines[] = 'ACTION:DISPLAY';
        $lines[] = 'DESCRIPTION:Lecture starts in 10 minutes';
        $lines[] = 'END:VALARM';
        $lines[] = 'END:VEVENT';
    }
}

// 2. Pending Assignment Deadlines + Fee Due Date
if ($scope === 'all' || $scope === 'deadlines') {
    $asgs = $pdo->query(
        "SELECT a.*, c.code FROM assignments a LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.status = 'pending' AND a.due_date IS NOT NULL ORDER BY a.due_date ASC"
    )->fetchAll();
    foreach ($asgs as $a) {
        $dStart = date('Ymd', strtotime($a['due_date']));
        $dEnd = date('Ymd', strtotime($a['due_date'] . ' +1 day'));
        $summary = 'Due: ' . ($a['code'] ? $a['code'] . ' — ' : '') . $a['title'];
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = "UID:cc-asg-{$a['id']}@campus-copilot.local";
        $lines[] = "DTSTAMP:{$dtStamp}";
        $lines[] = "DTSTART;VALUE=DATE:{$dStart}";
        $lines[] = "DTEND;VALUE=DATE:{$dEnd}";
        $lines[] = 'SUMMARY:' . ics_escape($summary);
        $lines[] = 'DESCRIPTION:' . ics_escape(($a['description'] ?: '') . ' Submit manually on cms.mul.edu.pk.');
        $lines[] = 'BEGIN:VALARM';
        $lines[] = 'TRIGGER:-P1D';
        $lines[] = 'ACTION:DISPLAY';
        $lines[] = 'DESCRIPTION:Assignment deadline tomorrow';
        $lines[] = 'END:VALARM';
        $lines[] = 'END:VEVENT';
    }

    $fee = $pdo->query("SELECT * FROM fees WHERE status = 'unpaid' ORDER BY due_date ASC LIMIT 1")->fetch();
    if ($fee && !empty($fee['due_date'])) {
        $fStart = date('Ymd', strtotime($fee['due_date']));
        $fEnd = date('Ymd', strtotime($fee['due_date'] . ' +1 day'));
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = "UID:cc-fee-{$fee['id']}@campus-copilot.local";
        $lines[] = "DTSTAMP:{$dtStamp}";
        $lines[] = "DTSTART;VALUE=DATE:{$fStart}";
        $lines[] = "DTEND;VALUE=DATE:{$fEnd}";
        $lines[] = 'SUMMARY:' . ics_escape('Fee Due: ' . $fee['title']);
        $lines[] = 'DESCRIPTION:' . ics_escape('Verify exact amount on cms.mul.edu.pk. Pay via ' . $fee['pay_via'] . '.');
        $lines[] = 'BEGIN:VALARM';
        $lines[] = 'TRIGGER:-P3D';
        $lines[] = 'ACTION:DISPLAY';
        $lines[] = 'DESCRIPTION:Semester fee challan due in 3 days';
        $lines[] = 'END:VALARM';
        $lines[] = 'END:VEVENT';
    }
}

$lines[] = 'END:VCALENDAR';

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="campus-copilot-' . $scope . '.ics"');
echo implode("\r\n", $lines) . "\r\n";
exit;
