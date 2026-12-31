<?php
// ============================================================
// Campus Copilot — includes/notifications.php
// In-app notification helpers (100% English).
// Supports per-student notifications (user_id) and global
// announcements (user_id IS NULL).
// ============================================================

function notifyCreate($pdo, $type, $title, $body, $link = null, $isSample = 0, $userId = null)
{
    $stmt = $pdo->prepare(
        "INSERT INTO notifications (user_id, type, title, body, link, is_read, is_sample)
         VALUES (?, ?, ?, ?, ?, 0, ?)"
    );
    $stmt->execute([$userId, $type, $title, $body, $link, $isSample ? 1 : 0]);
}

function notifyCreateOnceToday($pdo, $type, $title, $body, $link = null, $isSample = 0, $userId = null)
{
    if ($userId === null) {
        $chk = $pdo->prepare(
            "SELECT id FROM notifications
             WHERE type = ? AND title = ? AND user_id IS NULL AND DATE(created_at) = CURDATE()
             LIMIT 1"
        );
        $chk->execute([$type, $title]);
    } else {
        $chk = $pdo->prepare(
            "SELECT id FROM notifications
             WHERE type = ? AND title = ? AND user_id = ? AND DATE(created_at) = CURDATE()
             LIMIT 1"
        );
        $chk->execute([$type, $title, $userId]);
    }
    if ($chk->fetch()) {
        return false;
    }
    notifyCreate($pdo, $type, $title, $body, $link, $isSample, $userId);
    return true;
}

/**
 * Generate 10-minute lecture reminders from ONLY this student's timetable.
 */
function generateLectureReminders($pdo, $userId)
{
    if (!$userId) return;
    $todayNum = (int) date('N');
    if ($todayNum === 7) return;

    $leadStmt = $pdo->prepare("SELECT reminder_lead_minutes FROM users WHERE id = ? LIMIT 1");
    $leadStmt->execute([$userId]);
    $leadMins = max(5, min(60, (int) ($leadStmt->fetchColumn() ?: 10)));

    $stmt = $pdo->prepare(
        "SELECT t.*, c.code, c.title FROM timetable t
         LEFT JOIN courses c ON t.course_id = c.id
         WHERE t.day_of_week = ? AND t.user_id = ?
         ORDER BY t.start_time ASC"
    );
    $stmt->execute([$todayNum, $userId]);
    $now = time();
    $today = date('Y-m-d');

    foreach ($stmt->fetchAll() as $row) {
        $startTs = strtotime($today . ' ' . $row['start_time']);
        $minsUntil = (int) round(($startTs - $now) / 60);
        if ($minsUntil >= 0 && $minsUntil <= $leadMins) {
            $code = $row['code'] ?: 'Class';
            $startShort = substr($row['start_time'], 0, 5);
            // Stable title (without changing minute count) prevents duplicate alerts on every poll
            $title = 'Upcoming Lecture — ' . $code . ' (' . $startShort . ')';
            $body = $code . ($row['title'] ? ' (' . $row['title'] . ')' : '')
                . ' starts at ' . $startShort
                . ' in Room ' . ($row['room'] ?: 'TBA') . '.';
            notifyCreateOnceToday($pdo, 'lecture', $title, $body, 'timetable.php', 0, $userId);
        }
    }
}

/**
 * Attendance warning when a subject drops below 75%.
 */
function generateAttendanceAlert($pdo, $courseCode, $pct, $attended, $total, $userId = null)
{
    if ($total > 0 && $pct < 0.75) {
        $pctDisp = round($pct * 100, 1);
        $title = 'Low Attendance Alert — ' . $courseCode;
        $body = $courseCode . ' attendance is ' . $pctDisp . '% (' . $attended . '/' . $total
            . '), which is below the 75% university attendance requirement.';
        notifyCreateOnceToday($pdo, 'attendance', $title, $body, 'attendance.php', 0, $userId);
    }
}

/**
 * Assignment pending alerts (overdue or due within 3 days).
 */
function generateAssignmentAlerts($pdo, $userId = null)
{
    if (!$userId) return;
    $today = date('Y-m-d');
    $soon = date('Y-m-d', strtotime('+3 days'));
    $stmt = $pdo->prepare(
        "SELECT a.*, c.code FROM assignments a
         LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.user_id = ? AND a.status = 'pending' AND a.due_date IS NOT NULL AND a.due_date <= ?"
    );
    $stmt->execute([(int) $userId, $soon]);
    foreach ($stmt->fetchAll() as $a) {
        $days = (int) round((strtotime($a['due_date']) - strtotime($today)) / 86400);
        if ($days < 0) {
            $title = 'Assignment Overdue — ' . $a['title'];
            $body = $a['title'] . ' was due on ' . date('d-m-Y', strtotime($a['due_date']))
                . ' (' . abs($days) . ' day(s) overdue). Review on the Assignments page.';
        } elseif ($days === 0) {
            $title = 'Assignment Due Today — ' . $a['title'];
            $body = $a['title'] . ' is due today (' . date('d-m-Y', strtotime($a['due_date'])) . '). Submit manually on cms.mul.edu.pk.';
        } else {
            $title = 'Assignment Due Soon — ' . $a['title'];
            $body = $a['title'] . ' is due in ' . $days . ' day(s) (' . date('d-m-Y', strtotime($a['due_date'])) . ').';
        }
        notifyCreateOnceToday($pdo, 'assignment', $title, $body, 'assignments.php', (int) $a['is_sample'], (int) $userId);
    }
}

/**
 * Fee challan reminder (scoped strictly to the logged-in user; never invents an amount).
 */
function generateFeeAlerts($pdo, $userId = null)
{
    if (!$userId) return;
    $today = date('Y-m-d');
    $st = $pdo->prepare("SELECT * FROM fees WHERE user_id = ? AND status = 'unpaid' ORDER BY due_date ASC LIMIT 1");
    $st->execute([(int) $userId]);
    $fee = $st->fetch();
    if (!$fee) return;
    $days = (int) round((strtotime($fee['due_date']) - strtotime($today)) / 86400);
    if ($days <= 15) {
        $title = 'Fee Challan Reminder — Due ' . date('d-m-Y', strtotime($fee['due_date']));
        $body = $fee['title'] . ' is due on ' . date('d-m-Y', strtotime($fee['due_date']))
            . ($days >= 0 ? ' (' . $days . ' day(s) left).' : ' (' . abs($days) . ' day(s) overdue).')
            . ' Check your exact amount on cms.mul.edu.pk. Pay via ' . $fee['pay_via'] . '.';
        notifyCreateOnceToday($pdo, 'fee', $title, $body, 'resources.php', 0, (int) $userId);
    }
}

function unreadNotificationCount($pdo, $userId)
{
    if (!$userId) return 0;
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications WHERE is_read = 0 AND user_id = ?"
    );
    $stmt->execute([(int) $userId]);
    return (int) $stmt->fetchColumn();
}
