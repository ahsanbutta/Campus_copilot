<?php
// ============================================================
// Campus Copilot — api/push_subscribe.php
// Saves or removes a student's Web Push (PWA) subscription.
// ============================================================
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/webpush.php';

header('Content-Type: application/json; charset=utf-8');

if (!current_user()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Authentication required']);
    exit;
}

$uid = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'ok' => true,
        'configured' => webpush_is_configured(),
        'vapid_public_key' => VAPID_PUBLIC_KEY,
        'subscriptions_count' => count(get_user_push_subscriptions(db(), $uid)),
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
$action = (string) ($input['action'] ?? 'subscribe');
$endpoint = trim((string) ($input['endpoint'] ?? ''));

try {
    $pdo = db();
    run_portal_migrations($pdo);

    if ($action === 'unsubscribe') {
        if ($endpoint !== '') {
            $pdo->prepare("DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?")->execute([$uid, $endpoint]);
        } else {
            $pdo->prepare("DELETE FROM push_subscriptions WHERE user_id = ?")->execute([$uid]);
        }
        echo json_encode(['ok' => true, 'message' => 'Push notifications disabled for this device.']);
        exit;
    }

    $p256dh = trim((string) ($input['keys']['p256dh'] ?? $input['p256dh'] ?? ''));
    $authKey = trim((string) ($input['keys']['auth'] ?? $input['auth_key'] ?? ''));
    if ($endpoint === '' || $p256dh === '' || $authKey === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Incomplete push subscription payload.']);
        exit;
    }

    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    $pdo->prepare(
        "INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth_key, user_agent)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth_key = VALUES(auth_key), user_agent = VALUES(user_agent)"
    )->execute([$uid, $endpoint, $p256dh, $authKey, $ua]);

    echo json_encode(['ok' => true, 'message' => 'Push notifications enabled for this device.']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not save push subscription.']);
}
