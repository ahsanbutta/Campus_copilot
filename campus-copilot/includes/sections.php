<?php
// ============================================================
// Campus Copilot — includes/sections.php
// Part 1A: Section-shared lectures, assignments, announcements,
// change history, and automatic student merging.
// ============================================================
require_once __DIR__ . '/migrations.php';
require_once __DIR__ . '/notifications.php';

function section_day_map()
{
    return [
        'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3,
        'Thursday' => 4, 'Friday' => 5, 'Saturday' => 6,
    ];
}

function section_day_name($num)
{
    $map = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    return $map[(int) $num] ?? 'Monday';
}

function get_all_sections(PDO $pdo)
{
    run_portal_migrations($pdo);
    return $pdo->query("SELECT * FROM sections ORDER BY program ASC, semester ASC, section_name ASC")->fetchAll();
}

function get_user_section(PDO $pdo, $userId)
{
    run_portal_migrations($pdo);
    $st = $pdo->prepare(
        "SELECT s.* FROM users u
         INNER JOIN sections s ON s.id = u.section_id
         WHERE u.id = ? LIMIT 1"
    );
    $st->execute([(int) $userId]);
    return $st->fetch() ?: null;
}

/**
 * Returns merged weekly timetable for a student:
 * - Section lectures (source='section') from section_timetable
 * - Personal lectures (source='personal') from timetable
 */
function get_merged_timetable(PDO $pdo, $userId)
{
    run_portal_migrations($pdo);
    $rows = [];
    $dayMap = section_day_map();

    // 1. Section-shared timetable
    $sec = get_user_section($pdo, $userId);
    if ($sec) {
        $st = $pdo->prepare(
            "SELECT id, day_of_week, start_time, end_time, course_code, course_name, teacher_name, room, is_sample
             FROM section_timetable
             WHERE section_id = ?
             ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), start_time ASC"
        );
        $st->execute([(int) $sec['id']]);
        foreach ($st->fetchAll() as $r) {
            $rows[] = [
                'id' => (int) $r['id'],
                'source' => 'section',
                'day_of_week' => $dayMap[$r['day_of_week']] ?? 1,
                'day_name' => $r['day_of_week'],
                'start_time' => $r['start_time'],
                'end_time' => $r['end_time'],
                'code' => $r['course_code'],
                'title' => $r['course_name'],
                'teacher' => $r['teacher_name'],
                'room' => $r['room'],
                'is_sample' => (int) $r['is_sample'],
            ];
        }
    }

    // 2. Student's personal timetable
    $st2 = $pdo->prepare(
        "SELECT t.*, c.code, c.title, c.teacher FROM timetable t
         LEFT JOIN courses c ON t.course_id = c.id
         WHERE t.user_id = ?
         ORDER BY t.day_of_week ASC, t.start_time ASC"
    );
    $st2->execute([(int) $userId]);
    foreach ($st2->fetchAll() as $r) {
        $rows[] = [
            'id' => (int) $r['id'],
            'source' => 'personal',
            'day_of_week' => (int) $r['day_of_week'],
            'day_name' => section_day_name($r['day_of_week']),
            'start_time' => $r['start_time'],
            'end_time' => $r['end_time'],
            'code' => $r['code'] ?? 'COURSE',
            'title' => $r['title'] ?? 'Personal Lecture',
            'teacher' => $r['teacher'] ?? 'TBA',
            'room' => $r['room'] ?? 'TBA',
            'is_sample' => (int) ($r['is_sample'] ?? 0),
        ];
    }

    usort($rows, function ($a, $b) {
        if ($a['day_of_week'] !== $b['day_of_week']) {
            return $a['day_of_week'] <=> $b['day_of_week'];
        }
        return strcmp($a['start_time'], $b['start_time']);
    });

    return $rows;
}

/**
 * Returns section-shared assignments for a student with their private completion status.
 */
function get_section_assignments_for_user(PDO $pdo, $userId)
{
    run_portal_migrations($pdo);
    $sec = get_user_section($pdo, $userId);
    if (!$sec) return [];

    $st = $pdo->prepare(
        "SELECT sa.*, COALESCE(sas.status, 'pending') AS student_status,
                sas.uploaded_at, sas.marks_obtained
         FROM section_assignments sa
         LEFT JOIN student_assignment_status sas
           ON sas.section_assignment_id = sa.id AND sas.user_id = ?
         WHERE sa.section_id = ?
         ORDER BY sa.due_date ASC, sa.id DESC"
    );
    $st->execute([(int) $userId, (int) $sec['id']]);
    return $st->fetchAll();
}

/**
 * Logs a section change and notifies all students in that section (in-app + email queue).
 */
function broadcast_section_change(PDO $pdo, $sectionId, $entityType, $entityId, $action, $summary, $changedBy)
{
    run_portal_migrations($pdo);
    $pdo->prepare(
        "INSERT INTO section_change_log (section_id, entity_type, entity_id, action, summary, changed_by)
         VALUES (?, ?, ?, ?, ?, ?)"
    )->execute([(int) $sectionId, $entityType, $entityId ? (int) $entityId : null, $action, $summary, $changedBy ? (int) $changedBy : null]);

    $st = $pdo->prepare("SELECT id, name, email, pref_email_assignments, pref_email_lectures FROM users WHERE section_id = ?");
    $st->execute([(int) $sectionId]);
    $students = $st->fetchAll();
    $link = $entityType === 'timetable' ? 'timetable.php' : 'assignments.php';
    $title = 'Section Update: ' . ucfirst($entityType);

    $qIns = $pdo->prepare(
        "INSERT IGNORE INTO notification_queue (user_id, channel, recipient, subject, body, dedupe_key, status, scheduled_at)
         VALUES (?, 'email', ?, ?, ?, ?, 'pending', NOW())"
    );

    foreach ($students as $stu) {
        $sid = (int) $stu['id'];
        notifyCreate($pdo, 'announcement', $title, $summary, $link, 0, $sid);
        $wantsEmail = $entityType === 'timetable' ? (int) ($stu['pref_email_lectures'] ?? 1) : (int) ($stu['pref_email_assignments'] ?? 1);
        if ($wantsEmail && !empty($stu['email'])) {
            $dedupe = "sec_chg:{$sectionId}:{$entityType}:{$entityId}:{$action}:{$sid}:" . date('YmdHi');
            $qIns->execute([$sid, $stu['email'], "[Campus Copilot] {$title}", $summary, $dedupe]);
        }
    }
}
