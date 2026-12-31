<?php
// ============================================================
// Campus Copilot — api/whatsapp_webhook.php (Stage 3)
// Official Meta WhatsApp Cloud API Webhook:
//   - GET  : Meta webhook hub.challenge verification
//   - POST : Verifies sender phone against opted-in students
//            (`users.whatsapp_phone` + `pref_whatsapp_optin = 1`)
//            before answering:
//              "next lecture", "pending assignments",
//              "attendance", "fee due date"
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/whatsapp.php';
require_once __DIR__ . '/../includes/automation.php';

// ---- 1. Meta Webhook Verification (GET) ----
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = $_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '';
    $token = $_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '';
    $challenge = $_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '';

    if ($mode === 'subscribe' && defined('WHATSAPP_VERIFY_TOKEN') && WHATSAPP_VERIFY_TOKEN !== '' && hash_equals(WHATSAPP_VERIFY_TOKEN, (string) $token)) {
        header('Content-Type: text/plain; charset=utf-8');
        echo $challenge;
        exit;
    }
    http_response_code(403);
    exit('Webhook verification failed.');
}

header('Content-Type: application/json; charset=utf-8');

$rawBody = (string) file_get_contents('php://input');

// Optional Meta X-Hub-Signature-256 verification when WHATSAPP_APP_SECRET is set
if (defined('WHATSAPP_APP_SECRET') && WHATSAPP_APP_SECRET !== '') {
    $sigHeader = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
    $expected = 'sha256=' . hash_hmac('sha256', $rawBody, WHATSAPP_APP_SECRET);
    if ($sigHeader === '' || !hash_equals($expected, $sigHeader)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid webhook signature.']);
        exit;
    }
}

$data = json_decode($rawBody, true);
$msgObj = $data['entry'][0]['changes'][0]['value']['messages'][0] ?? null;

if (!$msgObj || ($msgObj['type'] ?? '') !== 'text') {
    echo json_encode(['status' => 'ignored']);
    exit;
}

$fromRaw = (string) ($msgObj['from'] ?? '');
$fromPhone = normalize_e164_phone($fromRaw);
$text = trim((string) ($msgObj['text']['body'] ?? ''));
$lower = strtolower($text);

if ($fromPhone === '' || $text === '') {
    echo json_encode(['status' => 'ignored']);
    exit;
}

try {
    $pdo = db();

    // STRICT SENDER VERIFICATION: Must match a registered, opted-in student
    $uStmt = $pdo->prepare(
        "SELECT * FROM users WHERE whatsapp_phone = ? AND pref_whatsapp_optin = 1 LIMIT 1"
    );
    $uStmt->execute([$fromPhone]);
    $student = $uStmt->fetch();

    if (!$student) {
        $unverifiedReply = "Campus Copilot: Your number ({$fromPhone}) is not verified or opted in. Sign in to Campus Copilot -> Profile, add your phone number, and enable WhatsApp opt-in first.";
        $sendRes = sendWhatsAppText($fromPhone, $unverifiedReply);
        logDelivery($pdo, null, 'whatsapp_assistant', 'whatsapp', $fromPhone, 'Unverified sender blocked', $unverifiedReply, $sendRes['ok'] ? 'sent' : 'failed', 0, null, $sendRes['error']);
        echo json_encode(['status' => 'unverified_sender', 'reply_preview' => $unverifiedReply]);
        exit;
    }

    $uid = (int) $student['id'];
    $reply = '';

    if (strpos($lower, 'next lecture') !== false || strpos($lower, 'lecture') !== false || strpos($lower, 'class') !== false) {
        $todayNum = (int) date('N');
        $nowTime = date('H:i:s');
        $st = $pdo->prepare(
            "SELECT t.start_time, t.end_time, t.room, c.code, c.title
             FROM timetable t LEFT JOIN courses c ON t.course_id = c.id
             WHERE t.user_id = ? AND t.day_of_week = ? AND t.end_time > ?
             ORDER BY t.start_time ASC LIMIT 1"
        );
        $st->execute([$uid, $todayNum, $nowTime]);
        $lec = $st->fetch();
        if ($lec) {
            $tag = ($lec['start_time'] <= $nowTime) ? 'In Progress' : 'Next Lecture';
            $reply = "{$tag}: {$lec['code']}" . ($lec['title'] ? " ({$lec['title']})" : '')
                . "\nTime: " . substr($lec['start_time'], 0, 5) . " - " . substr($lec['end_time'], 0, 5)
                . "\nRoom: " . ($lec['room'] ?: 'TBA');
        } else {
            $reply = "No remaining lectures scheduled for today in your Campus Copilot timetable.";
        }
    } elseif (strpos($lower, 'pending assignment') !== false || strpos($lower, 'assignment') !== false || strpos($lower, 'deadline') !== false) {
        $rows = $pdo->query(
            "SELECT a.title, a.due_date, c.code FROM assignments a
             LEFT JOIN courses c ON a.course_id = c.id
             WHERE a.status = 'pending' ORDER BY a.due_date ASC LIMIT 5"
        )->fetchAll();
        if ($rows) {
            $lines = ["Pending Assignments:"];
            foreach ($rows as $a) {
                $due = $a['due_date'] ? date('d M Y', strtotime($a['due_date'])) : 'TBA';
                $lines[] = "- " . ($a['code'] ? "{$a['code']}: " : '') . "{$a['title']} (Due: {$due})";
            }
            $lines[] = "Upload manually on cms.mul.edu.pk.";
            $reply = implode("\n", $lines);
        } else {
            $reply = "All assignments are currently submitted or graded.";
        }
    } elseif (strpos($lower, 'attendance') !== false) {
        $st = $pdo->prepare(
            "SELECT a.attended, a.total, c.code FROM attendance a
             LEFT JOIN courses c ON a.course_id = c.id
             WHERE a.user_id = ? AND a.total > 0 ORDER BY c.code ASC"
        );
        $st->execute([$uid]);
        $rows = $st->fetchAll();
        if ($rows) {
            $lines = ["Your Attendance Standing:"];
            foreach ($rows as $r) {
                $pct = round(($r['attended'] / $r['total']) * 100, 1);
                $flag = $pct < 75 ? ' [Below 75%!]' : ' [OK]';
                $lines[] = "- {$r['code']}: {$r['attended']}/{$r['total']} ({$pct}%){$flag}";
            }
            $reply = implode("\n", $lines);
        } else {
            $reply = "No attendance records logged yet. Mark lectures on the Attendance page.";
        }
    } elseif (strpos($lower, 'fee') !== false || strpos($lower, 'challan') !== false) {
        $fee = $pdo->query("SELECT * FROM fees WHERE status = 'unpaid' ORDER BY due_date ASC LIMIT 1")->fetch();
        if ($fee) {
            $days = (int) round((strtotime($fee['due_date']) - strtotime(date('Y-m-d'))) / 86400);
            $reply = "{$fee['title']} Due Date: " . date('d M Y', strtotime($fee['due_date']))
                . ($days >= 0 ? " ({$days} days left)" : " (" . abs($days) . " days overdue)")
                . "\nPay via: {$fee['pay_via']}\nVerify exact amount on cms.mul.edu.pk.";
        } else {
            $reply = "No unpaid fee challan due dates found.";
        }
    } else {
        $reply = "Hello {$student['name']}! Reply with one of:\n- next lecture\n- pending assignments\n- attendance\n- fee due date";
    }

    $sendRes = sendWhatsAppText($fromPhone, $reply);
    logDelivery($pdo, $uid, 'whatsapp_assistant', 'whatsapp', $fromPhone, 'WhatsApp Assistant Reply', $reply, $sendRes['ok'] ? 'sent' : 'failed', 0, null, $sendRes['error']);

    echo json_encode([
        'status' => 'handled',
        'verified_student' => $student['name'],
        'reply_preview' => $reply,
        'delivery_status' => $sendRes['status'],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
