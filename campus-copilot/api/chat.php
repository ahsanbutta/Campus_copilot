<?php
// ============================================================
// Campus Copilot — api/chat.php (Part 2: Real Tool-Calling AI API)
// Authenticated, CSRF-protected AI assistant with persistent
// threads, server-side LLM tool calling over real student data,
// confirmation-gated write actions, daily quotas, and honest
// unconfigured state when AI_API_KEY is not set.
// ============================================================
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ai_client.php';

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
            echo json_encode(['thread' => $thread, 'messages' => $mStmt->fetchAll(), 'ai_configured' => ai_is_configured()]);
            exit;
        }

        $tStmt = $pdo->prepare("SELECT id, title, updated_at FROM chat_threads WHERE user_id = ? ORDER BY updated_at DESC LIMIT 30");
        $tStmt->execute([$uid]);
        echo json_encode(['threads' => $tStmt->fetchAll(), 'ai_configured' => ai_is_configured()]);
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
    $forcedAgent = strtolower(trim((string) ($input['agent'] ?? 'general')));
    if (!in_array($forcedAgent, ['academic', 'finance', 'campus', 'study', 'general'], true)) {
        $forcedAgent = 'general';
    }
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
        if (!$tRow) $threadId = 0;
    }
    if ($threadId === 0) {
        $pdo->prepare("INSERT INTO chat_threads (user_id, title) VALUES (?, ?)")->execute([$uid, $threadTitle]);
        $threadId = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare("UPDATE chat_threads SET updated_at = NOW() WHERE id = ?")->execute([$threadId]);
    }

    // Load recent thread history for context
    $hStmt = $pdo->prepare("SELECT role, content FROM chat_messages WHERE thread_id = ? ORDER BY id DESC LIMIT 8");
    $hStmt->execute([$threadId]);
    $history = array_reverse($hStmt->fetchAll());

    // Store user message
    $pdo->prepare("INSERT INTO chat_messages (thread_id, role, agent, content) VALUES (?, 'user', '', ?)")
        ->execute([$threadId, $raw]);

    // Call real server-side tool-calling AI (returns honest unconfigured state if AI_API_KEY is empty)
    $res = ai_chat_complete($pdo, $uid, $raw, $forcedAgent, $history);

    $agentLabel = $res['agent'] ?? 'AI Assistant';
    $replyText = $res['reply'] ?? 'No response generated.';

    $pdo->prepare("INSERT INTO chat_messages (thread_id, role, agent, content) VALUES (?, 'assistant', ?, ?)")
        ->execute([$threadId, $agentLabel, $replyText]);

    echo json_encode([
        'ok' => $res['ok'] ?? true,
        'configured' => $res['configured'] ?? ai_is_configured(),
        'thread_id' => $threadId,
        'thread_title' => $threadTitle,
        'agent' => $agentLabel,
        'reply' => $replyText,
        'pending_action' => $res['pending_action'] ?? null,
        'remaining_today' => $res['remaining_today'] ?? null,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'AI Chat service error. Please try again.']);
}
