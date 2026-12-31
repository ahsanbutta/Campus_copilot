<?php
// ============================================================
// Campus Copilot — api/notifications.php (Phase 2)
// Live AJAX polling endpoint for unread count, browser push/alarm
// flags, quiet hours status, and newly arrived alerts.
// ============================================================
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';
require_once __DIR__ . '/../includes/automation.php';

$uid = current_user_id();
if (!$uid) {
    echo json_encode(['unread' => 0, 'alarm_enabled' => false, 'push_enabled' => false, 'in_quiet' => false, 'alerts' => []]);
    exit;
}

$sinceId = isset($_GET['since_id']) ? (int) $_GET['since_id'] : 0;

try {
    $pdo = db();
    generateLectureReminders($pdo, $uid);

    $unread = unreadNotificationCount($pdo, $uid);

    $pStmt = $pdo->prepare(
        "SELECT pref_alarm_sound, pref_browser_push, quiet_hours_enabled, quiet_start, quiet_end
         FROM users WHERE id = ? LIMIT 1"
    );
    $pStmt->execute([$uid]);
    $prefs = $pStmt->fetch() ?: [];
    $quiet = checkQuietHours($prefs);

    $alarmEnabled = !empty($prefs['pref_alarm_sound']) && !$quiet['in_quiet'];
    $pushEnabled = !empty($prefs['pref_browser_push']) && !$quiet['in_quiet'];

    $aStmt = $pdo->prepare(
        "SELECT id, type, title, body, link FROM notifications
         WHERE is_read = 0 AND (user_id = ? OR user_id IS NULL)
           AND type IN ('lecture','assignment','announcement','attendance','fee')
           AND id > ?
         ORDER BY id DESC LIMIT 5"
    );
    $aStmt->execute([$uid, $sinceId]);
    $alerts = $aStmt->fetchAll();

    $maxIdStmt = $pdo->prepare("SELECT COALESCE(MAX(id), 0) FROM notifications WHERE (user_id = ? OR user_id IS NULL)");
    $maxIdStmt->execute([$uid]);
    $latestId = (int) $maxIdStmt->fetchColumn();

    echo json_encode([
        'unread' => $unread,
        'alarm_enabled' => $alarmEnabled,
        'push_enabled' => $pushEnabled,
        'in_quiet' => $quiet['in_quiet'],
        'latest_id' => $latestId,
        'alerts' => $alerts,
    ]);
} catch (Throwable $e) {
    echo json_encode(['unread' => 0, 'alarm_enabled' => false, 'push_enabled' => false, 'in_quiet' => false, 'latest_id' => $sinceId, 'alerts' => []]);
}
