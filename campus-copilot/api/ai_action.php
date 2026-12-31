<?php
// ============================================================
// Campus Copilot — api/ai_action.php
// Executes or cancels a confirmation-gated AI write action.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/migrations.php';
require_once __DIR__ . '/../includes/notifications.php';

header('Content-Type: application/json; charset=utf-8');

if (!current_user()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$uid = current_user_id();
$actionId = (int) ($_POST['action_id'] ?? 0);
$decision = $_POST['decision'] ?? '';

if ($actionId <= 0 || !in_array($decision, ['confirm', 'cancel'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid action request']);
    exit;
}

try {
    $pdo = db();
    run_portal_migrations($pdo);
    $st = $pdo->prepare("SELECT * FROM ai_pending_actions WHERE id = ? AND user_id = ? AND status = 'pending' LIMIT 1");
    $st->execute([$actionId, $uid]);
    $row = $st->fetch();
    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Pending action not found or already resolved']);
        exit;
    }

    if ($decision === 'cancel') {
        $pdo->prepare("UPDATE ai_pending_actions SET status = 'cancelled' WHERE id = ?")->execute([$actionId]);
        echo json_encode(['ok' => true, 'message' => 'Action cancelled.']);
        exit;
    }

    $payload = json_decode((string) $row['payload_json'], true) ?: [];
    if ($row['action_type'] === 'create_reminder' || $row['action_type'] === 'add_personal_task') {
        $title = trim((string) ($payload['title'] ?? 'Personal Reminder'));
        $details = trim((string) ($payload['details'] ?? 'Created via Campus Copilot AI Assistant.'));
        notifyCreate($pdo, 'announcement', $title, $details, 'notifications.php', 0, $uid);
    } elseif ($row['action_type'] === 'mark_assignment_done') {
        $said = (int) ($payload['assignment_id'] ?? 0);
        if ($said > 0) {
            $pdo->prepare(
                "INSERT INTO student_assignment_status (user_id, section_assignment_id, status, uploaded_at)
                 VALUES (?, ?, 'uploaded', NOW())
                 ON DUPLICATE KEY UPDATE status = 'uploaded', uploaded_at = NOW()"
            )->execute([$uid, $said]);
        }
    }

    $pdo->prepare("UPDATE ai_pending_actions SET status = 'confirmed' WHERE id = ?")->execute([$actionId]);
    echo json_encode(['ok' => true, 'message' => 'Confirmed and executed: ' . $row['summary']]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not execute action.']);
}
