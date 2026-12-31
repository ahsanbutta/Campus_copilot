<?php
// ============================================================
// Campus Copilot — api/chat.php (Phase 3 ChatGPT-Style API)
// Authenticated, CSRF-protected multi-agent chat with persistent
// threads and live student-specific context (own timetable,
// assignments, attendance, fees). OpenAI key stays server-side.
// ============================================================
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';

$uid = current_user_id();
if (!$uid) {
    http_response_code(401);
    echo json_encode(['error' => 'Please sign in to use Campus Copilot AI Chat.']);
    exit;
}

try {
    $pdo = db();

    // ---- GET: list threads or load messages ----
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? 'threads';
        if ($action === 'messages') {
            $tid = (int) ($_GET['thread_id'] ?? 0);
            $chk = $pdo->prepare("SELECT id, title FROM chat_threads WHERE id = ? AND user_id = ? LIMIT 1");
            $chk->execute([$tid, $uid]);
            $thread = $chk->fetch();
            if (!$thread) {
                http_response_code(404);
                echo json_encode(['error' => 'Thread not found.']);
                exit;
            }
            $mStmt = $pdo->prepare("SELECT id, role, agent, content, created_at FROM chat_messages WHERE thread_id = ? ORDER BY id ASC");
            $mStmt->execute([$tid]);
            echo json_encode(['thread' => $thread, 'messages' => $mStmt->fetchAll()]);
            exit;
        }

        $tStmt = $pdo->prepare("SELECT id, title, updated_at FROM chat_threads WHERE user_id = ? ORDER BY updated_at DESC LIMIT 30");
        $tStmt->execute([$uid]);
        echo json_encode(['threads' => $tStmt->fetchAll()]);
        exit;
    }

    // ---- POST: requires CSRF token ----
    if (!verify_csrf()) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token. Please refresh the page.']);
        exit;
    }

    $input = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $action = (string) ($input['action'] ?? 'send');

    if ($action === 'delete_thread') {
        $tid = (int) ($input['thread_id'] ?? 0);
        $pdo->prepare("DELETE FROM chat_threads WHERE id = ? AND user_id = ?")->execute([$tid, $uid]);
        echo json_encode(['ok' => true]);
        exit;
    }

    $raw = trim((string) ($input['message'] ?? ''));
    $forcedAgent = trim((string) ($input['agent'] ?? ''));
    $threadId = (int) ($input['thread_id'] ?? 0);

    if ($raw === '') {
        echo json_encode(['agent' => 'router', 'reply' => 'Please type a question to get started.']);
        exit;
    }

    // Ensure thread exists & belongs to this student
    $threadTitle = mb_substr($raw, 0, 56, 'UTF-8') . (mb_strlen($raw, 'UTF-8') > 56 ? '…' : '');
    if ($threadId > 0) {
        $chk = $pdo->prepare("SELECT id, title FROM chat_threads WHERE id = ? AND user_id = ? LIMIT 1");
        $chk->execute([$threadId, $uid]);
        $tRow = $chk->fetch();
        if (!$tRow) {
            $threadId = 0;
        } else {
            $threadTitle = $tRow['title'];
        }
    }
    if ($threadId === 0) {
        $insT = $pdo->prepare("INSERT INTO chat_threads (user_id, title) VALUES (?, ?)");
        $insT->execute([$uid, $threadTitle]);
        $threadId = (int) $pdo->lastInsertId();
    }

    // Save user message
    $pdo->prepare("INSERT INTO chat_messages (thread_id, role, agent, content) VALUES (?, 'user', NULL, ?)")
        ->execute([$threadId, $raw]);

    $msg = mb_strtolower($raw, 'UTF-8');

    $hasAny = function ($text, $words) {
        foreach ($words as $w) {
            if (mb_strpos($text, $w, 0, 'UTF-8') !== false) return true;
        }
        return false;
    };

    // Detect Roman Urdu vs English so replies match the student's language
    $isRomanUrdu = $hasAny($msg, [
        'aaj', 'kal', 'kab', 'kitni', 'kitne', 'meri', 'mera', 'mere', 'kaun', 'kaunsi',
        'kahan', 'salam', 'assalam', 'shikayat', 'khaali', 'khali', 'hai', 'hain',
        'karun', 'batao', 'batayein', 'chahiye', 'jama', 'waqt', 'par', 'kya'
    ]);

    // Route to specialist agent (English + Roman Urdu keywords)
    $agent = 'academic';
    if (in_array($forcedAgent, ['academic', 'finance', 'campus', 'study'], true)) {
        $agent = $forcedAgent;
    } elseif ($hasAny($msg, ['fee', 'challan', 'scholarship', 'waiver', 'meezan', 'finja', 'easypaisa', 'tuition', 'fine', 'payment', 'jama', 'wazifa'])) {
        $agent = 'finance';
    } elseif ($hasAny($msg, ['room', 'free room', 'empty room', 'khaali', 'khali', 'event', 'workshop', 'certificate', 'lost', 'found', 'gum', 'wallet', 'complaint', 'shikayat', 'hostel', 'transport'])) {
        $agent = 'campus';
    } elseif ($hasAny($msg, ['quiz', 'explain', 'samjhao', 'notes', 'summary', 'khulasa', 'past paper', 'topic', 'fyp', 'supervisor', 'amdahl', 'flynn', 'gustafson'])) {
        $agent = 'study';
    }

    // Build student's own live data snapshot (used for both local summary & OpenAI server-side context)
    $u = current_user();
    $todayNum = (int) date('N');
    $dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    $ttStmt = $pdo->prepare(
        "SELECT t.day_of_week, t.start_time, t.end_time, t.room, c.code, c.title
         FROM timetable t LEFT JOIN courses c ON t.course_id = c.id
         WHERE t.user_id = ? ORDER BY t.day_of_week ASC, t.start_time ASC"
    );
    $ttStmt->execute([$uid]);
    $myTimetable = $ttStmt->fetchAll();

    $attStmt = $pdo->prepare(
        "SELECT a.attended, a.total, c.code FROM attendance a LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.user_id = ? ORDER BY c.code ASC"
    );
    $attStmt->execute([$uid]);
    $myAttendance = $attStmt->fetchAll();

    $pendingAsgs = $pdo->query(
        "SELECT a.title, a.due_date, a.status, a.is_sample, c.code
         FROM assignments a LEFT JOIN courses c ON a.course_id = c.id
         WHERE a.status = 'pending' ORDER BY a.due_date ASC"
    )->fetchAll();

    $feeRow = $pdo->query("SELECT * FROM fees ORDER BY due_date ASC LIMIT 1")->fetch();

    $reply = '';

    // Deterministic factual answer from student's own data + MySQL
    if ($hasAny($msg, ['my status', 'full status', 'my summary', 'overview', 'briefing', 'everything', 'what do i have', 'my briefing'])) {
        $todayClasses = array_values(array_filter($myTimetable, function ($r) use ($todayNum) { return (int) $r['day_of_week'] === $todayNum; }));
        $lines = ["Personal Academic Briefing for {$u['name']} (Roll #{$u['roll_no']}):"];
        $lines[] = "\n1. Today's Lectures (" . ($dayNames[$todayNum] ?? 'Today') . "):";
        if ($todayClasses) {
            foreach ($todayClasses as $c) {
                $lines[] = "   • " . substr($c['start_time'], 0, 5) . "–" . substr($c['end_time'], 0, 5) . " {$c['code']} (Room {$c['room']})";
            }
        } else {
            $lines[] = "   • None scheduled today" . (!$myTimetable ? " (your timetable is empty — add it on Timetable)." : ".");
        }
        $lines[] = "\n2. Pending Assignments (" . count($pendingAsgs) . "):";
        foreach (array_slice($pendingAsgs, 0, 4) as $a) {
            $lines[] = "   • {$a['title']}" . ($a['is_sample'] ? ' [SAMPLE]' : '') . " — Due: " . ($a['due_date'] ?: 'TBA');
        }
        $lines[] = "\n3. Your Attendance:";
        if ($myAttendance) {
            foreach ($myAttendance as $at) {
                $pct = $at['total'] > 0 ? round(($at['attended'] / $at['total']) * 100, 1) : 0;
                $lines[] = "   • {$at['code']}: {$at['attended']}/{$at['total']} ({$pct}%)" . ($pct < 75 ? ' [Below 75% warning]' : '');
            }
        } else {
            $lines[] = "   • No attendance records logged yet.";
        }
        if ($feeRow) {
            $lines[] = "\n4. Fee Challan: Due " . date('d M Y', strtotime($feeRow['due_date'])) . " (verify exact amount on cms.mul.edu.pk).";
        }
        $reply = implode("\n", $lines);
    } elseif ($agent === 'finance') {
        if ($hasAny($msg, ['scholarship', 'waiver', 'merit', 'need'])) {
            $marks = preg_match('/(\d{2,3})\s*%/', $msg, $m) ? (int) $m[1] : null;
            $rows = $pdo->query("SELECT * FROM scholarships ORDER BY min_marks ASC")->fetchAll();
            $lines = ["Scholarship Options (SAMPLE criteria — verify officially):"];
            foreach ($rows as $s) {
                if ($marks === null || $marks >= (int) $s['min_marks']) {
                    $lines[] = "• {$s['name']} ({$s['provider']}) — min {$s['min_marks']}%, deadline " . date('d M Y', strtotime($s['deadline']));
                }
            }
            $reply = implode("\n", $lines);
        } else {
            if ($feeRow) {
                $days = (int) round((strtotime($feeRow['due_date']) - strtotime(date('Y-m-d'))) / 86400);
                $dueDisp = date('d M Y', strtotime($feeRow['due_date']));
                if ($isRomanUrdu) {
                    $reply = "{$feeRow['title']} ki due date {$dueDisp} hai"
                        . ($days >= 0 ? " ({$days} din baqi hain)." : " (" . abs($days) . " din guzar chuke hain).")
                        . "\nPayment channels: {$feeRow['pay_via']}.\nAsal fee amount cms.mul.edu.pk par check karein — yahan koi amount farz nahi ki gayi.";
                } else {
                    $reply = "{$feeRow['title']} is due on {$dueDisp}"
                        . ($days >= 0 ? " ({$days} days remaining)." : " (" . abs($days) . " days overdue).")
                        . "\nPayment channels: {$feeRow['pay_via']}.\n{$feeRow['amount_note']}";
                }
            } else {
                $reply = $isRomanUrdu ? "Koi fee record nahi mila — cms.mul.edu.pk par check karein." : "No fee challan record found. Please check cms.mul.edu.pk.";
            }
        }
    } elseif ($agent === 'campus') {
        if ($hasAny($msg, ['room', 'free', 'empty', 'khaali', 'khali'])) {
            $rooms = $pdo->query("SELECT room_name, capacity FROM rooms ORDER BY room_name ASC")->fetchAll();
            $lines = [$isRomanUrdu ? "Campus Rooms (SAMPLE schedule data):" : "Campus Rooms (SAMPLE schedule data):"];
            foreach ($rooms as $r) $lines[] = "• {$r['room_name']} (capacity: {$r['capacity']})";
            $lines[] = $isRomanUrdu ? "Kisi khaas waqt ke liye Tools Hub mein Free-Room Finder kholein." : "Open Free-Room Finder in Tools Hub to check a specific time slot.";
            $reply = implode("\n", $lines);
        } elseif ($hasAny($msg, ['event', 'workshop', 'competition'])) {
            $events = $pdo->query("SELECT title, event_date, venue, is_sample FROM events ORDER BY event_date ASC LIMIT 5")->fetchAll();
            $lines = ["Upcoming Campus Events:"];
            foreach ($events as $e) {
                $lines[] = "• {$e['title']}" . ($e['is_sample'] ? ' [SAMPLE]' : '') . " — " . date('d M Y', strtotime($e['event_date'])) . " ({$e['venue']})";
            }
            $reply = implode("\n", $lines);
        } elseif ($hasAny($msg, ['lost', 'found', 'wallet', 'usb'])) {
            $items = $pdo->query("SELECT type, item, location FROM lost_found WHERE status = 'open' ORDER BY date_reported DESC LIMIT 5")->fetchAll();
            $lines = ["Open Lost & Found Listings:"];
            foreach ($items as $it) $lines[] = "• [" . strtoupper($it['type']) . "] {$it['item']} — {$it['location']}";
            $reply = implode("\n", $lines);
        } else {
            $reply = "Submit hostel, transport, or administrative complaints on the Complaints page (Tools Hub). Complaints auto-route to the relevant department with a 3-day SLA and auto-escalate if unresolved.";
        }
    } elseif ($agent === 'study') {
        if ($hasAny($msg, ['fyp', 'project', 'supervisor'])) {
            $ideas = $pdo->query("SELECT title, tech_stack FROM fyp_ideas LIMIT 4")->fetchAll();
            $lines = ["FYP / Semester Project Ideas:"];
            foreach ($ideas as $i) $lines[] = "• {$i['title']} ({$i['tech_stack']})";
            $lines[] = "Open FYP Idea Generator in Tools Hub to match your skills and see verified faculty supervisors.";
            $reply = implode("\n", $lines);
        } elseif ($hasAny($msg, ['quiz', 'amdahl', 'flynn', 'topic', 'past paper'])) {
            $topics = $pdo->query("SELECT t.topic, t.frequency, t.sample_question, c.code FROM topics t LEFT JOIN courses c ON t.course_id = c.id ORDER BY t.frequency DESC")->fetchAll();
            $picked = null;
            foreach ($topics as $t) {
                if (mb_strpos($msg, mb_strtolower($t['topic'], 'UTF-8')) !== false) { $picked = $t; break; }
            }
            if ($picked) {
                $reply = "Study Quiz — {$picked['topic']} ({$picked['code']}, SAMPLE frequency: {$picked['frequency']}x):\nPractice Question: {$picked['sample_question']}\n\nTip: Use the Assignment Helper to review your own drafts with before/after diff suggestions.";
            } else {
                $lines = ["Top Past-Paper Topics (SAMPLE):"];
                foreach (array_slice($topics, 0, 5) as $t) $lines[] = "• {$t['code']} — {$t['topic']} ({$t['frequency']}x)";
                $reply = implode("\n", $lines);
            }
        } else {
            $reply = "I can help with revision quizzes, past-paper topics, FYP ideas, or reviewing your uploaded assignment draft on the Assignment Helper page (grammar, structure, formatting with before/after diff).";
        }
    } else {
        // Academic Agent — answers from student's own timetable, attendance, assignments, courses (English + Roman Urdu)
        if ($hasAny($msg, ['timetable', 'schedule', 'class', 'lecture', 'tomorrow', 'today', 'aaj', 'kal'])) {
            $targetDay = $hasAny($msg, ['tomorrow', 'kal']) ? (int) date('N', strtotime('+1 day')) : $todayNum;
            $dayClasses = array_values(array_filter($myTimetable, function ($r) use ($targetDay) { return (int) $r['day_of_week'] === $targetDay; }));
            if ($dayClasses) {
                $lines = [$isRomanUrdu ? "{$dayNames[$targetDay]} ki aapki classes:" : "Your classes for {$dayNames[$targetDay]}:"];
                foreach ($dayClasses as $r) {
                    $lines[] = "• " . substr($r['start_time'], 0, 5) . "–" . substr($r['end_time'], 0, 5) . " — {$r['code']} ({$r['title']}) in Room {$r['room']}";
                }
                $reply = implode("\n", $lines);
            } else {
                $reply = $isRomanUrdu
                    ? "{$dayNames[$targetDay]} ko aapki koi class darj nahi hai. Timetable page par apna schedule add ya update karein."
                    : "You have no classes recorded for {$dayNames[$targetDay]}. Add or edit your private schedule on the Timetable page.";
            }
        } elseif ($hasAny($msg, ['attendance', '75%', 'absent', 'present', 'hazri'])) {
            if ($myAttendance) {
                $lines = [$isRomanUrdu ? "Aapki Attendance Summary:" : "Your Personal Attendance Standing:"];
                foreach ($myAttendance as $r) {
                    $pct = $r['total'] > 0 ? round(($r['attended'] / $r['total']) * 100, 1) : 0;
                    $lines[] = "• {$r['code']}: {$r['attended']}/{$r['total']} ({$pct}%)" . ($pct < 75 ? ' [Below 75% warning]' : ' [Safe]');
                }
                $reply = implode("\n", $lines);
            } else {
                $reply = $isRomanUrdu
                    ? "Abhi aapki koi attendance record nahi hai. Attendance page par apni lectures Present/Absent mark karein."
                    : "You have not logged any attendance records yet. Mark Present or Absent on the Attendance page.";
            }
        } elseif ($hasAny($msg, ['teacher', 'instructor', 'teaches', 'who', 'kaun', 'ustad', 'sir'])) {
            $courses = $pdo->query("SELECT code, title, teacher FROM courses ORDER BY code ASC")->fetchAll();
            $matched = null;
            foreach ($courses as $c) {
                if (mb_strpos($msg, mb_strtolower($c['code'], 'UTF-8')) !== false) { $matched = $c; break; }
            }
            if ($matched) {
                $tName = $matched['teacher'] ?: 'verify on cms.mul.edu.pk';
                $reply = $isRomanUrdu
                    ? "{$matched['code']} ({$matched['title']}) ke teacher {$tName} hain."
                    : "{$matched['code']} ({$matched['title']}) is taught by {$tName}.";
            } else {
                $lines = [$isRomanUrdu ? "Verified Courses aur Teachers:" : "Verified Courses & Instructors:"];
                foreach ($courses as $c) $lines[] = "• {$c['code']} — {$c['title']} (" . ($c['teacher'] ?: 'Check CMS') . ")";
                $reply = implode("\n", $lines);
            }
        } elseif ($hasAny($msg, ['assignment', 'due', 'deadline', 'submit', 'kab'])) {
            $asgs = $pdo->query(
                "SELECT a.title, a.due_date, a.status, a.is_sample, c.code FROM assignments a LEFT JOIN courses c ON a.course_id = c.id ORDER BY a.status ASC, a.due_date ASC"
            )->fetchAll();
            $lines = [$isRomanUrdu ? "Aapki Assignments:" : "Your Assignments:"];
            foreach ($asgs as $a) {
                $due = $a['due_date'] ? date('d M Y', strtotime($a['due_date'])) : 'TBA';
                $lines[] = "• {$a['title']}" . ($a['is_sample'] ? ' [SAMPLE]' : '') . " — " . ucfirst($a['status']) . " (Due: {$due})";
            }
            $lines[] = $isRomanUrdu
                ? "\nTip: Draft review ke liye Assignment Helper kholein — CMS par upload hamesha khud karein."
                : "\nTip: Upload your draft to Assignment Helper for grammar, structure, and formatting suggestions with before/after diff.";
            $reply = implode("\n", $lines);
        } elseif ($hasAny($msg, ['hello', 'hi', 'hey', 'salam', 'assalam'])) {
            $reply = $isRomanUrdu
                ? "Walaikum Assalam {$u['name']}! Aap mujh se English ya Roman Urdu dono mein apna timetable, attendance, assignments, ya fee due date poochh sakte hain."
                : "Hello {$u['name']}! Ask me in English or Roman Urdu about your timetable, attendance, pending assignments, fee due date, or type \"Give me my full status\" for a personal briefing.";
        } else {
            $faqs = $pdo->query("SELECT answer, keywords FROM faqs")->fetchAll();
            $best = null;
            $bestScore = 0;
            foreach ($faqs as $f) {
                $score = 0;
                foreach (explode(',', strtolower($f['keywords'])) as $kw) {
                    $kw = trim($kw);
                    if ($kw !== '' && mb_strpos($msg, $kw, 0, 'UTF-8') !== false) $score++;
                }
                if ($score > $bestScore) { $bestScore = $score; $best = $f; }
            }
            $reply = $best ? $best['answer'] : "I can answer from your personal timetable, attendance, pending assignments, and fee due date. Try asking \"Give me my full status\" or pick a quick prompt below.";
        }
    }

    // Optional server-side OpenAI polish (API key never leaves the server)
    if (defined('OPENAI_API_KEY') && OPENAI_API_KEY !== '' && function_exists('curl_init')) {
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . OPENAI_API_KEY],
            CURLOPT_POSTFIELDS => json_encode([
                'model' => 'gpt-4o-mini',
                'temperature' => 0.2,
                'messages' => [
                    ['role' => 'system', 'content' => 'You are Campus Copilot for Minhaj University Lahore. Reply in the same language the student used (' . ($isRomanUrdu ? 'Roman Urdu' : 'English') . '). Never invent facts, fee amounts, dates, or teachers.'],
                    ['role' => 'user', 'content' => "Question: {$raw}\n\nVerified answer:\n{$reply}"],
                ],
            ]),
        ]);
        $aiRes = curl_exec($ch);
        curl_close($ch);
        if ($aiRes) {
            $aiData = json_decode($aiRes, true);
            $polished = trim((string) ($aiData['choices'][0]['message']['content'] ?? ''));
            if ($polished !== '') $reply = $polished;
        }
    }

    // Save assistant reply & touch thread timestamp
    $pdo->prepare("INSERT INTO chat_messages (thread_id, role, agent, content) VALUES (?, 'assistant', ?, ?)")
        ->execute([$threadId, $agent, $reply]);
    $pdo->prepare("UPDATE chat_threads SET updated_at = NOW() WHERE id = ?")->execute([$threadId]);

    echo json_encode([
        'thread_id' => $threadId,
        'thread_title' => $threadTitle,
        'agent' => $agent,
        'reply' => $reply,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['agent' => 'router', 'reply' => 'Service error: ' . $e->getMessage()]);
}
