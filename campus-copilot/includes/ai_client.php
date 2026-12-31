<?php
// ============================================================
// Campus Copilot — includes/ai_client.php
// Part 2: Server-side LLM client with real Tool / Function Calling
// against the student's live MySQL data, confirmation-gated write
// actions, daily per-student usage limits, and honest unconfigured
// state (never fakes AI answers).
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/sections.php';
require_once __DIR__ . '/notifications.php';

define('AI_DAILY_LIMIT_PER_STUDENT', 40);

function ai_is_configured()
{
    return AI_API_KEY !== '';
}

function ai_daily_usage_count(PDO $pdo, $userId)
{
    run_portal_migrations($pdo);
    $st = $pdo->prepare("SELECT COUNT(*) FROM ai_usage_logs WHERE user_id = ? AND DATE(created_at) = CURDATE()");
    $st->execute([(int) $userId]);
    return (int) $st->fetchColumn();
}

function ai_log_usage(PDO $pdo, $userId, $mode, $status = 'ok')
{
    try {
        run_portal_migrations($pdo);
        $pdo->prepare("INSERT INTO ai_usage_logs (user_id, mode, model, status) VALUES (?, ?, ?, ?)")
            ->execute([(int) $userId, substr((string) $mode, 0, 40), AI_MODEL, substr((string) $status, 0, 30)]);
    } catch (Throwable $e) {
        // Non-fatal
    }
}

/** Execute a read-only student data tool or queue a confirmation-gated write action */
function ai_execute_tool(PDO $pdo, $userId, $toolName, array $args, &$pendingActionOut)
{
    $uid = (int) $userId;
    $todayNum = (int) date('N');
    $todayDate = date('Y-m-d');

    switch ($toolName) {
        case 'get_today_lectures': {
            $all = get_merged_timetable($pdo, $uid);
            $today = array_values(array_filter($all, fn($r) => (int) $r['day_of_week'] === $todayNum));
            return ['day' => section_day_name($todayNum), 'count' => count($today), 'lectures' => $today];
        }
        case 'get_week_timetable': {
            $all = get_merged_timetable($pdo, $uid);
            return ['count' => count($all), 'lectures' => $all];
        }
        case 'get_pending_assignments': {
            $sec = get_section_assignments_for_user($pdo, $uid);
            $secPending = array_values(array_filter($sec, fn($a) => ($a['student_status'] ?? 'pending') !== 'uploaded'));
            $pSt = $pdo->prepare(
                "SELECT a.id, a.title, a.due_date, a.status, c.code
                 FROM assignments a LEFT JOIN courses c ON a.course_id = c.id
                 WHERE a.user_id = ? AND a.status = 'pending' ORDER BY a.due_date ASC LIMIT 20"
            );
            $pSt->execute([$uid]);
            $pers = $pSt->fetchAll();
            return ['today' => $todayDate, 'section_pending' => $secPending, 'personal_pending' => $pers];
        }
        case 'get_attendance_status': {
            $st = $pdo->prepare(
                "SELECT c.code, c.title,
                        SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) AS present_cnt,
                        COUNT(*) AS total_cnt
                 FROM attendance a
                 LEFT JOIN courses c ON a.course_id = c.id
                 WHERE a.user_id = ?
                 GROUP BY a.course_id, c.code, c.title"
            );
            $st->execute([$uid]);
            $rows = [];
            foreach ($st->fetchAll() as $r) {
                $p = (int) $r['present_cnt'];
                $t = (int) $r['total_cnt'];
                $pct = $t > 0 ? round(($p / $t) * 100, 1) : 100.0;
                // Exact 75% buffer calculation
                $canMiss = $t > 0 ? max(0, (int) floor(($p / 0.75) - $t)) : 0;
                $mustAttend = ($pct < 75.0 && $t > 0) ? (int) ceil((0.75 * $t - $p) / 0.25) : 0;
                $rows[] = [
                    'code' => $r['code'] ?? 'COURSE',
                    'title' => $r['title'] ?? '',
                    'present' => $p,
                    'total' => $t,
                    'percentage' => $pct,
                    'below_75' => $pct < 75.0,
                    'safe_absences_left' => $canMiss,
                    'must_attend_next' => $mustAttend,
                ];
            }
            return ['courses' => $rows];
        }
        case 'get_fee_status': {
            $st = $pdo->prepare("SELECT title, due_date, pay_via, status FROM fees WHERE user_id = ? ORDER BY due_date ASC LIMIT 5");
            $st->execute([$uid]);
            $rows = $st->fetchAll();
            return [
                'fees' => $rows,
                'note' => empty($rows) ? 'No personal fee challan deadlines added yet. Add yours on Fees & Resources.' : 'Verify exact payable amount on cms.mul.edu.pk (never invented).',
                'payment_routes' => ['Meezan Bank', 'Finja', 'Easypaisa'],
                'official_portal' => 'https://cms.mul.edu.pk',
            ];
        }
        case 'get_notifications': {
            $st = $pdo->prepare("SELECT type, title, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
            $st->execute([$uid]);
            return ['notifications' => $st->fetchAll()];
        }
        case 'add_personal_task':
        case 'create_reminder':
        case 'mark_assignment_done': {
            // NEVER execute write actions directly — require on-screen confirmation card!
            $summary = $toolName === 'mark_assignment_done'
                ? 'Mark assignment #' . ((int) ($args['assignment_id'] ?? 0)) . ' as uploaded on CMS'
                : ('Create reminder/task: ' . trim((string) ($args['title'] ?? 'Personal Reminder')));
            $pdo->prepare(
                "INSERT INTO ai_pending_actions (user_id, action_type, payload_json, summary, status)
                 VALUES (?, ?, ?, ?, 'pending')"
            )->execute([$uid, $toolName, json_encode($args), $summary]);
            $actionId = (int) $pdo->lastInsertId();
            $pendingActionOut = [
                'id' => $actionId,
                'action_type' => $toolName,
                'summary' => $summary,
                'payload' => $args,
            ];
            return ['queued_for_confirmation' => true, 'action_id' => $actionId, 'summary' => $summary];
        }
        default:
            return ['error' => 'Unknown tool'];
    }
}

function ai_tool_definitions()
{
    return [
        ['type' => 'function', 'function' => ['name' => 'get_today_lectures', 'description' => "Get the student's lectures scheduled for today (section + personal).", 'parameters' => ['type' => 'object', 'properties' => (object) []]]],
        ['type' => 'function', 'function' => ['name' => 'get_week_timetable', 'description' => "Get the student's full Monday-Saturday weekly timetable.", 'parameters' => ['type' => 'object', 'properties' => (object) []]]],
        ['type' => 'function', 'function' => ['name' => 'get_pending_assignments', 'description' => "Get the student's pending section and course assignments with due dates.", 'parameters' => ['type' => 'object', 'properties' => (object) []]]],
        ['type' => 'function', 'function' => ['name' => 'get_attendance_status', 'description' => "Get the student's per-course attendance percentage and 75% safe buffer.", 'parameters' => ['type' => 'object', 'properties' => (object) []]]],
        ['type' => 'function', 'function' => ['name' => 'get_fee_status', 'description' => 'Get verified university fee challan due date and payment routes.', 'parameters' => ['type' => 'object', 'properties' => (object) []]]],
        ['type' => 'function', 'function' => ['name' => 'get_notifications', 'description' => 'Get recent in-app notifications for the student.', 'parameters' => ['type' => 'object', 'properties' => (object) []]]],
        ['type' => 'function', 'function' => [
            'name' => 'create_reminder',
            'description' => 'Propose creating a personal reminder/task (requires student confirmation card).',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Short reminder title'],
                    'details' => ['type' => 'string', 'description' => 'Reminder details or due date'],
                ],
                'required' => ['title'],
            ],
        ]],
        ['type' => 'function', 'function' => [
            'name' => 'mark_assignment_done',
            'description' => 'Propose marking a section assignment as uploaded on CMS (requires student confirmation card).',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'assignment_id' => ['type' => 'integer', 'description' => 'Section assignment ID'],
                ],
                'required' => ['assignment_id'],
            ],
        ]],
    ];
}

function ai_chat_complete(PDO $pdo, $userId, $userMessage, $mode = 'general', array $history = [])
{
    if (!ai_is_configured()) {
        return [
            'ok' => true,
            'configured' => false,
            'agent' => ucfirst($mode) . ' Assistant',
            'reply' => "AI Assistant is not configured yet.\n\nTo enable the live tool-calling AI assistant, an administrator must set `AI_API_KEY` (and optionally `AI_MODEL` and `AI_BASE_URL`) in the server environment variables. Campus Copilot never fakes AI responses when no AI key is configured.",
            'pending_action' => null,
        ];
    }

    $used = ai_daily_usage_count($pdo, $userId);
    if ($used >= AI_DAILY_LIMIT_PER_STUDENT) {
        return [
            'ok' => false,
            'configured' => true,
            'agent' => 'Usage Guard',
            'reply' => 'You have reached your daily AI assistant limit (' . AI_DAILY_LIMIT_PER_STUDENT . ' requests/day). Please try again tomorrow.',
            'pending_action' => null,
        ];
    }

    $modeInstructions = [
        'academic' => 'Focus on lectures, timetables, attendance 75% buffers, and assignments.',
        'finance'  => 'Focus on fee challan deadlines and payment routes. Never invent a fee amount.',
        'campus'   => 'Focus on campus life, notifications, and university guidance.',
        'study'    => 'Focus on study planning, exam preparation, and assignment outlines.',
        'general'  => 'Help the student across academics, attendance, fees, and study planning.',
    ];
    $sysPrompt = "You are Campus Copilot, an English-only AI academic assistant for Minhaj University Lahore students. "
        . "Always reply in clear, concise English. Use the provided tools to answer from the student's real database records. "
        . "Never invent timetables, fee amounts, teachers, or deadlines. Never ask for or accept CMS passwords. "
        . "For write actions (reminders, marking assignments done), call the tool so the UI displays a confirmation card. "
        . "Today in Asia/Karachi is " . date('l, Y-m-d H:i') . ". "
        . ($modeInstructions[$mode] ?? $modeInstructions['general']);

    $messages = [['role' => 'system', 'content' => $sysPrompt]];
    foreach (array_slice($history, -8) as $h) {
        if (!empty($h['role']) && isset($h['content'])) {
            $messages[] = ['role' => $h['role'] === 'assistant' ? 'assistant' : 'user', 'content' => (string) $h['content']];
        }
    }
    $messages[] = ['role' => 'user', 'content' => (string) $userMessage];

    $pendingAction = null;
    $tools = ai_tool_definitions();

    // Up to 2 tool-calling rounds
    for ($round = 0; $round < 3; $round++) {
        $payload = json_encode([
            'model' => AI_MODEL,
            'messages' => $messages,
            'tools' => $tools,
            'tool_choice' => 'auto',
            'temperature' => 0.3,
        ]);
        $ch = curl_init(AI_BASE_URL . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . AI_API_KEY,
            ],
            CURLOPT_POSTFIELDS => $payload,
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode < 200 || $httpCode >= 300 || !$resp) {
            ai_log_usage($pdo, $userId, $mode, 'http_' . $httpCode);
            return [
                'ok' => false,
                'configured' => true,
                'agent' => 'AI Service',
                'reply' => "The AI service returned HTTP {$httpCode}. Please verify AI_API_KEY, AI_MODEL, and billing quota in server settings.",
                'pending_action' => null,
            ];
        }

        $data = json_decode($resp, true);
        $choiceMsg = $data['choices'][0]['message'] ?? null;
        if (!$choiceMsg) break;

        if (!empty($choiceMsg['tool_calls'])) {
            $messages[] = $choiceMsg;
            foreach ($choiceMsg['tool_calls'] as $tc) {
                $fnName = $tc['function']['name'] ?? '';
                $fnArgs = json_decode((string) ($tc['function']['arguments'] ?? '{}'), true) ?: [];
                $result = ai_execute_tool($pdo, $userId, $fnName, $fnArgs, $pendingAction);
                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $tc['id'],
                    'content' => json_encode($result),
                ];
            }
            continue;
        }

        $replyText = trim((string) ($choiceMsg['content'] ?? ''));
        ai_log_usage($pdo, $userId, $mode, 'ok');
        return [
            'ok' => true,
            'configured' => true,
            'agent' => ucfirst($mode) . ' AI Agent',
            'reply' => $replyText !== '' ? $replyText : 'I checked your records, please ask a follow-up question.',
            'pending_action' => $pendingAction,
            'remaining_today' => max(0, AI_DAILY_LIMIT_PER_STUDENT - ($used + 1)),
        ];
    }

    ai_log_usage($pdo, $userId, $mode, 'empty');
    return [
        'ok' => false,
        'configured' => true,
        'agent' => 'AI Service',
        'reply' => 'Could not complete the AI response. Please try again.',
        'pending_action' => $pendingAction,
    ];
}
