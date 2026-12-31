<?php
// ============================================================
// Campus Copilot — includes/webpush.php
// Part 3: Web Push (VAPID) helper & honest delivery status.
// Never fakes delivery if VAPID keys or subscription are missing.
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/migrations.php';

function webpush_is_configured()
{
    return VAPID_PUBLIC_KEY !== '' && VAPID_PRIVATE_KEY !== '';
}

function get_user_push_subscriptions(PDO $pdo, $userId)
{
    run_portal_migrations($pdo);
    $st = $pdo->prepare("SELECT * FROM push_subscriptions WHERE user_id = ? ORDER BY created_at DESC");
    $st->execute([(int) $userId]);
    return $st->fetchAll();
}

function queue_notification_item(PDO $pdo, $userId, $channel, $recipient, $subject, $body, $dedupeKey, $scheduledAt = null)
{
    run_portal_migrations($pdo);
    $sched = $scheduledAt ?: date('Y-m-d H:i:s');
    $st = $pdo->prepare(
        "INSERT IGNORE INTO notification_queue
         (user_id, channel, recipient, subject, body, dedupe_key, status, scheduled_at)
         VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)"
    );
    $st->execute([(int) $userId, $channel, (string) $recipient, (string) $subject, (string) $body, substr((string) $dedupeKey, 0, 190), $sched]);
    return $st->rowCount() > 0;
}
