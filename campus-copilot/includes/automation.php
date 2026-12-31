<?php
// ============================================================
// Campus Copilot — includes/automation.php (Phase 2)
// Multi-channel Background Automation Engine:
//   Channels : In-App, Email (SMTP), Official WhatsApp Cloud API
//   Controls : Per-student channel opt-ins, reminder lead time,
//              quiet hours (with automatic deferral), exponential
//              backoff retries (max 3), and strict deduplication.
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/whatsapp.php';

function wasReminderSent($pdo, $reminderKey)
{
    $st = $pdo->prepare("SELECT 1 FROM sent_reminders WHERE reminder_key = ? LIMIT 1");
    $st->execute([$reminderKey]);
    return (bool) $st->fetchColumn();
}

function markReminderSent($pdo, $reminderKey, $jobKey, $userId = null)
{
    $st = $pdo->prepare(
        "INSERT IGNORE INTO sent_reminders (reminder_key, job_key, user_id) VALUES (?, ?, ?)"
    );
    $st->execute([$reminderKey, $jobKey, $userId]);
}

function getActiveStudents($pdo)
{
    return $pdo->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();
}

/**
 * Determine whether current time falls inside a student's quiet hours.
 * Handles overnight wrap-around (e.g. 22:00 -> 07:00).
 * @return array{in_quiet:bool, resume_at:string|null}
 */
function checkQuietHours($user, $nowTs = null)
{
    if (empty($user['quiet_hours_enabled'])) {
        return ['in_quiet' => false, 'resume_at' => null];
    }
    $nowTs = $nowTs ?? time();
    $startStr = substr((string) ($user['quiet_start'] ?? '22:00:00'), 0, 5);
    $endStr = substr((string) ($user['quiet_end'] ?? '07:00:00'), 0, 5);
    $nowStr = date('H:i', $nowTs);

    if ($startStr === $endStr) {
        return ['in_quiet' => false, 'resume_at' => null];
    }

    $inQuiet = false;
    if ($startStr < $endStr) {
        $inQuiet = ($nowStr >= $startStr && $nowStr < $endStr);
        $resumeDate = date('Y-m-d', $nowTs);
    } else {
        // Overnight window (e.g. 22:00 to 07:00)
        $inQuiet = ($nowStr >= $startStr || $nowStr < $endStr);
        $resumeDate = ($nowStr >= $startStr) ? date('Y-m-d', strtotime('+1 day', $nowTs)) : date('Y-m-d', $nowTs);
    }

    return [
        'in_quiet' => $inQuiet,
        'resume_at' => $inQuiet ? ($resumeDate . ' ' . $endStr . ':00') : null,
    ];
}

function logDelivery($pdo, $userId, $jobKey, $channel, $recipient, $subject, $bodyText, $status, $retryCount = 0, $nextRetryAt = null, $error = null, $templateName = null, $templateParams = null)
{
    try {
        $st = $pdo->prepare(
            "INSERT INTO notification_deliveries
             (user_id, job_key, channel, recipient, subject, body_text, template_name, template_params, status, retry_count, max_retries, next_retry_at, error_message)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 3, ?, ?)"
        );
        $st->execute([
            $userId,
            $jobKey,
            $channel,
            $recipient,
            $subject,
            $bodyText,
            $templateName,
            $templateParams !== null ? json_encode($templateParams) : null,
            $status,
            $retryCount,
            $nextRetryAt,
            $error ? substr((string) $error, 0, 500) : null,
        ]);
    } catch (Throwable $e) {
        // Keep automation resilient if logging fails
    }
}

/**
 * Dispatch an alert across all enabled channels for a student:
 *   1. In-App notification (when pref_inapp is enabled)
 *   2. Email via SMTP (when $sendEmail is true; deferred during quiet hours; queued for retry on failure)
 *   3. Official WhatsApp Cloud API template (when student opted in + phone set; deferred during quiet hours; queued for retry)
 *
 * @return array{emails_sent:int, emails_failed:int, whatsapp_sent:int, deferred:int, notifications:int}
 */
function dispatchStudentAlert($pdo, $user, $jobKey, $notifType, $subject, $bodyText, $link, $sendEmail, $waTemplate = null, $waParams = [])
{
    $uid = (int) $user['id'];
    $counts = ['emails_sent' => 0, 'emails_failed' => 0, 'whatsapp_sent' => 0, 'deferred' => 0, 'notifications' => 0];
    $quiet = checkQuietHours($user);

    // 1. In-App notification (always quiet/non-intrusive)
    if (!isset($user['pref_inapp']) || !empty($user['pref_inapp'])) {
        notifyCreate($pdo, $notifType, $subject, $bodyText, $link, 0, $uid);
        logDelivery($pdo, $uid, $jobKey, 'in_app', $user['email'], $subject, $bodyText, 'sent');
        $counts['notifications']++;
    }

    // 2. Email channel
    if ($sendEmail && !empty($user['email'])) {
        if ($quiet['in_quiet']) {
            logDelivery($pdo, $uid, $jobKey, 'email', $user['email'], $subject, $bodyText, 'deferred', 0, $quiet['resume_at'], 'Deferred until quiet hours end.');
            $counts['deferred']++;
        } else {
            $res = sendPortalEmail($pdo, $user['email'], $user['name'], $subject, $bodyText, $jobKey, $uid);
            if ($res['ok']) {
                logDelivery($pdo, $uid, $jobKey, 'email', $user['email'], $subject, $bodyText, 'sent');
                $counts['emails_sent']++;
            } else {
                $nextRetry = date('Y-m-d H:i:s', time() + 300); // 5-min backoff
                logDelivery($pdo, $uid, $jobKey, 'email', $user['email'], $subject, $bodyText, 'retrying', 1, $nextRetry, $res['error']);
                $counts['emails_failed']++;
            }
        }
    }

    // 3. Official WhatsApp Cloud API channel (strict opt-in)
    if (!empty($user['pref_whatsapp_optin']) && !empty($user['whatsapp_phone'])) {
        $tpl = $waTemplate ?: (defined('WHATSAPP_TEMPLATE_ALERT') ? WHATSAPP_TEMPLATE_ALERT : 'campus_general_alert');
        $params = $waParams ?: [$user['name'], $subject];
        if ($quiet['in_quiet']) {
            logDelivery($pdo, $uid, $jobKey, 'whatsapp', $user['whatsapp_phone'], $subject, $bodyText, 'deferred', 0, $quiet['resume_at'], 'Deferred until quiet hours end.', $tpl, $params);
            $counts['deferred']++;
        } else {
            $wRes = sendWhatsAppTemplate($user['whatsapp_phone'], $tpl, $params);
            if ($wRes['ok']) {
                logDelivery($pdo, $uid, $jobKey, 'whatsapp', $user['whatsapp_phone'], $subject, $bodyText, 'sent', 0, null, null, $tpl, $params);
                $counts['whatsapp_sent']++;
            } else {
                $nextRetry = date('Y-m-d H:i:s', time() + 300);
                logDelivery($pdo, $uid, $jobKey, 'whatsapp', $user['whatsapp_phone'], $subject, $bodyText, 'retrying', 1, $nextRetry, $wRes['error'], $tpl, $params);
            }
        }
    }

    return $counts;
}

/**
 * Run a single automation job by key.
 */
function runAutomationJob($pdo, $jobKey, $force = false)
{
    $jStmt = $pdo->prepare("SELECT * FROM automation_jobs WHERE job_key = ? LIMIT 1");
    $jStmt->execute([$jobKey]);
    $job = $jStmt->fetch();
    if (!$job) {
        return ['job' => $jobKey, 'emails_sent' => 0, 'emails_failed' => 0, 'notifications' => 0, 'status' => 'Unknown job'];
    }
    if (!$force && empty($job['is_enabled'])) {
        return ['job' => $jobKey, 'emails_sent' => 0, 'emails_failed' => 0, 'notifications' => 0, 'status' => 'Paused (disabled)'];
    }

    $sent = 0;
    $failed = 0;
    $waSent = 0;
    $deferred = 0;
    $notifs = 0;
    $today = date('Y-m-d');
    $users = getActiveStudents($pdo);

    $merge = function ($c) use (&$sent, &$failed, &$waSent, &$deferred, &$notifs) {
        $sent += $c['emails_sent'];
        $failed += $c['emails_failed'];
        $waSent += $c['whatsapp_sent'];
        $deferred += $c['deferred'];
        $notifs += $c['notifications'];
    };

    if ($jobKey === 'lecture_reminders') {
        $todayNum = (int) date('N');
        if ($todayNum !== 7) {
            $now = time();
            $st = $pdo->prepare(
                "SELECT t.*, c.code, c.title, u.id AS uid, u.name, u.email,
                        u.pref_email_lectures, u.pref_inapp, u.pref_whatsapp_optin, u.whatsapp_phone,
                        u.reminder_lead_minutes, u.quiet_hours_enabled, u.quiet_start, u.quiet_end
                 FROM timetable t
                 JOIN users u ON t.user_id = u.id
                 LEFT JOIN courses c ON t.course_id = c.id
                 WHERE t.day_of_week = ?"
            );
            $st->execute([$todayNum]);
            foreach ($st->fetchAll() as $row) {
                $lead = max(5, min(60, (int) ($row['reminder_lead_minutes'] ?? 10)));
                $startTs = strtotime($today . ' ' . $row['start_time']);
                $mins = (int) round(($startTs - $now) / 60);
                if ($mins >= 0 && $mins <= $lead) {
                    $key = "lec:{$row['uid']}:{$row['id']}:{$today}";
                    if (wasReminderSent($pdo, $key)) continue;
                    markReminderSent($pdo, $key, $jobKey, (int) $row['uid']);

                    $code = $row['code'] ?: 'Class';
                    $startShort = substr($row['start_time'], 0, 5);
                    $room = $row['room'] ?: 'TBA';
                    $subject = "Your lecture {$code} starts in {$mins} minutes";
                    $body = "Hello {$row['name']},\n\n"
                        . "Reminder: Your lecture {$code}" . ($row['title'] ? " ({$row['title']})" : '')
                        . " starts at {$startShort} in Room {$room}.\n\n— Campus Copilot (Minhaj University Lahore)";
                    $uObj = [
                        'id' => $row['uid'], 'name' => $row['name'], 'email' => $row['email'],
                        'pref_inapp' => $row['pref_inapp'], 'pref_whatsapp_optin' => $row['pref_whatsapp_optin'],
                        'whatsapp_phone' => $row['whatsapp_phone'], 'quiet_hours_enabled' => $row['quiet_hours_enabled'],
                        'quiet_start' => $row['quiet_start'], 'quiet_end' => $row['quiet_end'],
                    ];
                    $tpl = defined('WHATSAPP_TEMPLATE_LECTURE') ? WHATSAPP_TEMPLATE_LECTURE : 'campus_lecture_reminder';
                    $merge(dispatchStudentAlert(
                        $pdo, $uObj, $jobKey, 'lecture', $subject, $body, 'timetable.php',
                        !empty($row['pref_email_lectures']), $tpl, [$row['name'], $code, $startShort, $room]
                    ));
                }
            }
        }
    } elseif ($jobKey === 'assignment_alerts') {
        $asgs = $pdo->query(
            "SELECT a.*, c.code FROM assignments a LEFT JOIN courses c ON a.course_id = c.id
             WHERE a.status = 'pending' AND a.is_sample = 0"
        )->fetchAll();
        foreach ($asgs as $a) {
            $days = $a['due_date'] ? (int) round((strtotime($a['due_date']) - strtotime($today)) / 86400) : null;
            foreach ($users as $u) {
                $newKey = "asg_new:{$u['id']}:{$a['id']}";
                if (!wasReminderSent($pdo, $newKey)) {
                    markReminderSent($pdo, $newKey, $jobKey, (int) $u['id']);
                    $dueTxt = $a['due_date'] ? date('d M Y', strtotime($a['due_date'])) : 'Check CMS';
                    $subject = "New Assignment: {$a['title']}";
                    $body = "Hello {$u['name']},\n\nA new assignment is listed in Campus Copilot:\n"
                        . "Course: " . ($a['code'] ?: 'General') . "\nTitle: {$a['title']}\nDue Date: {$dueTxt}\n\n"
                        . "Review details on the Assignments page and submit manually on cms.mul.edu.pk.\n\n— Campus Copilot";
                    $merge(dispatchStudentAlert($pdo, $u, $jobKey, 'assignment', $subject, $body, 'assignments.php', !empty($u['pref_email_assignments'])));
                }
                if ($days !== null && in_array($days, [3, 1, 0], true)) {
                    $dueKey = "asg_due:{$u['id']}:{$a['id']}:{$days}d";
                    if (wasReminderSent($pdo, $dueKey)) continue;
                    markReminderSent($pdo, $dueKey, $jobKey, (int) $u['id']);
                    $when = $days === 0 ? 'today' : "in {$days} day(s)";
                    $subject = "Assignment Deadline ({$when}): {$a['title']}";
                    $body = "Hello {$u['name']},\n\nReminder: \"{$a['title']}\" is due {$when} (" . date('d M Y', strtotime($a['due_date'])) . ").\n"
                        . "Upload your finalized work manually on cms.mul.edu.pk.\n\n— Campus Copilot";
                    $merge(dispatchStudentAlert($pdo, $u, $jobKey, 'assignment', $subject, $body, 'assignments.php', !empty($u['pref_email_assignments'])));
                }
            }
        }
    } elseif ($jobKey === 'fee_reminders') {
        $fees = $pdo->query("SELECT * FROM fees WHERE status = 'unpaid'")->fetchAll();
        foreach ($fees as $f) {
            $days = (int) round((strtotime($f['due_date']) - strtotime($today)) / 86400);
            if (!in_array($days, [7, 3, 1, 0], true)) continue;
            $when = $days === 0 ? 'today' : "in {$days} day(s)";
            foreach ($users as $u) {
                $key = "fee:{$u['id']}:{$f['id']}:{$days}d";
                if (wasReminderSent($pdo, $key)) continue;
                markReminderSent($pdo, $key, $jobKey, (int) $u['id']);
                $subject = "Fee Challan Due {$when} (" . date('d M Y', strtotime($f['due_date'])) . ")";
                $body = "Hello {$u['name']},\n\nYour {$f['title']} is due {$when} (" . date('d M Y', strtotime($f['due_date'])) . ").\n"
                    . "Payment channels: {$f['pay_via']}.\n"
                    . "Verify your exact payable amount on cms.mul.edu.pk and upload the paid challan receipt on CMS.\n\n— Campus Copilot";
                $merge(dispatchStudentAlert($pdo, $u, $jobKey, 'fee', $subject, $body, 'resources.php', !empty($u['pref_email_fees'])));
            }
        }
    } elseif ($jobKey === 'attendance_warnings') {
        $rows = $pdo->query(
            "SELECT a.*, c.code, u.id AS uid, u.name, u.email,
                    u.pref_inapp, u.pref_whatsapp_optin, u.whatsapp_phone,
                    u.quiet_hours_enabled, u.quiet_start, u.quiet_end
             FROM attendance a
             JOIN users u ON a.user_id = u.id
             LEFT JOIN courses c ON a.course_id = c.id
             WHERE a.total > 0 AND (a.attended / a.total) < 0.75"
        )->fetchAll();
        foreach ($rows as $r) {
            $key = "att_low:{$r['uid']}:{$r['course_id']}:{$today}";
            if (wasReminderSent($pdo, $key)) continue;
            markReminderSent($pdo, $key, $jobKey, (int) $r['uid']);
            $pct = round(($r['attended'] / $r['total']) * 100, 1);
            $code = $r['code'] ?: 'Course';
            $subject = "Low Attendance Warning: {$code} ({$pct}%)";
            $body = "Hello {$r['name']},\n\nYour attendance in {$code} is currently {$pct}% ({$r['attended']}/{$r['total']}), below the 75% university requirement.\n"
                . "Monitor your standing on the Attendance page.\n\n— Campus Copilot";
            $uObj = [
                'id' => $r['uid'], 'name' => $r['name'], 'email' => $r['email'],
                'pref_inapp' => $r['pref_inapp'], 'pref_whatsapp_optin' => $r['pref_whatsapp_optin'],
                'whatsapp_phone' => $r['whatsapp_phone'], 'quiet_hours_enabled' => $r['quiet_hours_enabled'],
                'quiet_start' => $r['quiet_start'], 'quiet_end' => $r['quiet_end'],
            ];
            $merge(dispatchStudentAlert($pdo, $uObj, $jobKey, 'attendance', $subject, $body, 'attendance.php', true));
        }
    } elseif ($jobKey === 'daily_digest') {
        $todayNum = (int) date('N');
        $pendingAsgs = $pdo->query("SELECT title, due_date FROM assignments WHERE status = 'pending' ORDER BY due_date ASC LIMIT 5")->fetchAll();
        $fee = $pdo->query("SELECT title, due_date FROM fees WHERE status = 'unpaid' ORDER BY due_date ASC LIMIT 1")->fetch();
        $ann = $pdo->query("SELECT title FROM announcements ORDER BY created_at DESC LIMIT 3")->fetchAll();
        $resList = $pdo->query("SELECT title FROM course_resources WHERE is_sample = 0 ORDER BY id DESC LIMIT 3")->fetchAll();

        foreach ($users as $u) {
            $key = "digest:{$u['id']}:{$today}";
            if (wasReminderSent($pdo, $key)) continue;
            markReminderSent($pdo, $key, $jobKey, (int) $u['id']);

            $lStmt = $pdo->prepare(
                "SELECT t.start_time, t.room, c.code FROM timetable t LEFT JOIN courses c ON t.course_id = c.id
                 WHERE t.user_id = ? AND t.day_of_week = ? ORDER BY t.start_time ASC"
            );
            $lStmt->execute([$u['id'], $todayNum]);
            $lecs = $lStmt->fetchAll();

            $lines = ["Good morning {$u['name']},\nHere is your Campus Copilot Daily Digest for " . date('l, d M Y') . ":\n", "TODAY'S LECTURES:"];
            if ($lecs) {
                foreach ($lecs as $l) $lines[] = "- " . substr($l['start_time'], 0, 5) . " {$l['code']} (Room {$l['room']})";
            } else {
                $lines[] = "- No lectures scheduled today.";
            }
            $lines[] = "\nPENDING ASSIGNMENTS:";
            if ($pendingAsgs) {
                foreach ($pendingAsgs as $pa) $lines[] = "- {$pa['title']} (Due: " . ($pa['due_date'] ?: 'TBA') . ")";
            } else {
                $lines[] = "- None pending.";
            }
            if ($fee) $lines[] = "\nFEE STATUS:\n- {$fee['title']} due " . date('d M Y', strtotime($fee['due_date'])) . " (check exact amount on cms.mul.edu.pk).";
            if ($ann) { $lines[] = "\nRECENT ANNOUNCEMENTS:"; foreach ($ann as $an) $lines[] = "- {$an['title']}"; }
            if ($resList) { $lines[] = "\nLATEST RESOURCES:"; foreach ($resList as $rl) $lines[] = "- {$rl['title']}"; }
            $lines[] = "\n— Campus Copilot (Minhaj University Lahore)";
            $subject = "Daily Campus Digest — " . date('d M Y');
            $uNoInApp = $u;
            $uNoInApp['pref_inapp'] = 0; // digest is email/whatsapp summary
            $merge(dispatchStudentAlert($pdo, $uNoInApp, $jobKey, 'system', $subject, implode("\n", $lines), 'digest.php', !empty($u['pref_email_digest'])));
        }
    } elseif ($jobKey === 'resource_alerts') {
        $resources = $pdo->query(
            "SELECT r.*, c.code FROM course_resources r LEFT JOIN courses c ON r.course_id = c.id WHERE r.is_sample = 0"
        )->fetchAll();
        foreach ($resources as $r) {
            foreach ($users as $u) {
                $key = "res_new:{$u['id']}:{$r['id']}";
                if (wasReminderSent($pdo, $key)) continue;
                markReminderSent($pdo, $key, $jobKey, (int) $u['id']);
                $subject = "New Course Resource Available: {$r['title']}";
                $body = "Hello {$u['name']},\n\nNew course material is available:\nCourse: "
                    . ($r['code'] ?: 'General') . "\nTitle: {$r['title']}\nSource: {$r['source']}\n\n— Campus Copilot";
                $merge(dispatchStudentAlert($pdo, $u, $jobKey, 'system', $subject, $body, 'resources.php', true));
            }
        }
    } elseif ($jobKey === 'complaint_escalation') {
        $stale = $pdo->query("SELECT * FROM complaints WHERE status = 'open' AND created_at < NOW() - INTERVAL 3 DAY")->fetchAll();
        foreach ($stale as $c) {
            $key = "cmp_esc:{$c['id']}";
            if (wasReminderSent($pdo, $key)) continue;
            markReminderSent($pdo, $key, $jobKey, null);
            $nextDept = $c['department'] . ' → Senior Administration (Escalated)';
            $pdo->prepare("UPDATE complaints SET status = 'escalated', department = ? WHERE id = ?")->execute([$nextDept, (int) $c['id']]);
            $uStmt = $pdo->prepare("SELECT * FROM users WHERE roll_no = ? LIMIT 1");
            $uStmt->execute([$c['roll_no']]);
            $student = $uStmt->fetch();
            if ($student) {
                $subject = "Complaint Escalated (3-Day SLA): {$c['title']}";
                $body = "Hello {$student['name']},\n\nYour complaint \"{$c['title']}\" exceeded the 3-day SLA and has been escalated to {$nextDept}.\n\n— Campus Copilot";
                $merge(dispatchStudentAlert($pdo, $student, $jobKey, 'complaint', $subject, $body, 'complaints.php', true));
            }
        }
    } elseif ($jobKey === 'retry_deliveries') {
        $due = $pdo->query(
            "SELECT d.*, u.name AS user_name, u.quiet_hours_enabled, u.quiet_start, u.quiet_end
             FROM notification_deliveries d
             LEFT JOIN users u ON d.user_id = u.id
             WHERE d.status IN ('retrying','deferred')
               AND d.retry_count < d.max_retries
               AND (d.next_retry_at IS NULL OR d.next_retry_at <= NOW())
             ORDER BY d.id ASC LIMIT 30"
        )->fetchAll();

        foreach ($due as $d) {
            if (!empty($d['quiet_hours_enabled'])) {
                $q = checkQuietHours($d);
                if ($q['in_quiet']) {
                    $pdo->prepare("UPDATE notification_deliveries SET next_retry_at = ? WHERE id = ?")
                        ->execute([$q['resume_at'], (int) $d['id']]);
                    $deferred++;
                    continue;
                }
            }

            $ok = false;
            $err = '';
            if ($d['channel'] === 'email') {
                $r = sendPortalEmail($pdo, $d['recipient'], $d['user_name'] ?: 'Student', $d['subject'], $d['body_text'], $d['job_key'], $d['user_id']);
                $ok = $r['ok'];
                $err = $r['error'];
                if ($ok) $sent++; else $failed++;
            } elseif ($d['channel'] === 'whatsapp') {
                $params = $d['template_params'] ? (json_decode($d['template_params'], true) ?: []) : [];
                $r = sendWhatsAppTemplate($d['recipient'], $d['template_name'] ?: 'campus_general_alert', $params);
                $ok = $r['ok'];
                $err = $r['error'];
                if ($ok) $waSent++; else $failed++;
            }

            if ($ok) {
                $pdo->prepare("UPDATE notification_deliveries SET status = 'sent', next_retry_at = NULL, error_message = NULL WHERE id = ?")
                    ->execute([(int) $d['id']]);
            } else {
                $newRetries = (int) $d['retry_count'] + 1;
                $maxRetries = (int) $d['max_retries'];
                if ($newRetries >= $maxRetries) {
                    $pdo->prepare("UPDATE notification_deliveries SET status = 'failed', retry_count = ?, next_retry_at = NULL, error_message = ? WHERE id = ?")
                        ->execute([$newRetries, substr($err, 0, 500), (int) $d['id']]);
                } else {
                    // Exponential backoff: 5 min -> 15 min -> 45 min
                    $backoffSec = (int) (300 * pow(3, $newRetries - 1));
                    $nextAt = date('Y-m-d H:i:s', time() + $backoffSec);
                    $pdo->prepare("UPDATE notification_deliveries SET status = 'retrying', retry_count = ?, next_retry_at = ?, error_message = ? WHERE id = ?")
                        ->execute([$newRetries, $nextAt, substr($err, 0, 500), (int) $d['id']]);
                }
            }
        }
    }

    $interval = max(1, (int) $job['interval_minutes']);
    $lastErr = null;
    if ($failed > 0) {
        $eStmt = $pdo->prepare("SELECT error_message FROM notification_deliveries WHERE job_key = ? AND error_message IS NOT NULL ORDER BY id DESC LIMIT 1");
        $eStmt->execute([$jobKey]);
        $lastErr = $eStmt->fetchColumn() ?: 'One or more external deliveries failed (see Delivery Log).';
    }
    $statusText = "Completed: {$sent} email, {$waSent} WhatsApp, {$failed} failed/retrying, {$deferred} deferred, {$notifs} in-app";
    $up = $pdo->prepare(
        "UPDATE automation_jobs
         SET last_run_at = NOW(),
             next_run_at = DATE_ADD(NOW(), INTERVAL ? MINUTE),
             emails_sent_total = emails_sent_total + ?,
             last_status = ?,
             last_error = ?
         WHERE job_key = ?"
    );
    $up->execute([$interval, $sent, $statusText, $lastErr, $jobKey]);

    return [
        'job' => $jobKey,
        'emails_sent' => $sent,
        'emails_failed' => $failed,
        'whatsapp_sent' => $waSent,
        'deferred' => $deferred,
        'notifications' => $notifs,
        'status' => $statusText,
        'error' => $lastErr,
    ];
}

function runDueAutomationJobs($pdo)
{
    $jobs = $pdo->query(
        "SELECT job_key, interval_minutes FROM automation_jobs
         WHERE is_enabled = 1 AND (next_run_at IS NULL OR next_run_at <= NOW())"
    )->fetchAll();

    $results = [];
    foreach ($jobs as $j) {
        if ($j['job_key'] === 'daily_digest' && (int) date('G') < 7) {
            continue;
        }
        try {
            $results[] = runAutomationJob($pdo, $j['job_key'], false);
        } catch (Throwable $e) {
            $err = substr($e->getMessage(), 0, 500);
            $pdo->prepare("UPDATE automation_jobs SET last_run_at = NOW(), last_status = 'Error', last_error = ? WHERE job_key = ?")
                ->execute([$err, $j['job_key']]);
            $results[] = ['job' => $j['job_key'], 'status' => 'Error: ' . $err, 'error' => $err];
        }
    }
    return $results;
}
