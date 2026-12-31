<?php
// ============================================================
// Campus Copilot — includes/queue_processor.php
// Part 3: Processes notification_queue with dedupe, retries,
// quiet-hours respect (default 23:00-06:00 Asia/Karachi), and
// honest status reporting (never fakes delivery).
// ============================================================
require_once __DIR__ . '/migrations.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/webpush.php';

function is_in_quiet_hours($quietStart, $quietEnd)
{
    $now = date('H:i:s');
    $s = $quietStart ?: '23:00:00';
    $e = $quietEnd ?: '06:00:00';
    if ($s > $e) {
        // Overnight window (e.g., 23:00 -> 06:00)
        return ($now >= $s || $now < $e);
    }
    return ($now >= $s && $now < $e);
}

function process_notification_queue(PDO $pdo, $limit = 30)
{
    run_portal_migrations($pdo);
    $st = $pdo->prepare(
        "SELECT q.*, u.quiet_start, u.quiet_end, u.whatsapp_opt_in, u.whatsapp_phone
         FROM notification_queue q
         LEFT JOIN users u ON u.id = q.user_id
         WHERE q.status = 'pending' AND q.scheduled_at <= NOW() AND q.attempts < 3
         ORDER BY q.scheduled_at ASC
         LIMIT " . (int) $limit
    );
    $st->execute();
    $rows = $st->fetchAll();

    $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'deferred_quiet' => 0];

    foreach ($rows as $row) {
        $qid = (int) $row['id'];
        $uid = (int) $row['user_id'];
        $channel = $row['channel'];

        // Respect quiet hours for non-urgent messages
        $isUrgent = (stripos($row['subject'], 'Starts in') !== false || stripos($row['subject'], 'Test') !== false);
        if (!$isUrgent && is_in_quiet_hours($row['quiet_start'] ?? '23:00:00', $row['quiet_end'] ?? '06:00:00')) {
            $stats['deferred_quiet']++;
            continue;
        }

        $pdo->prepare("UPDATE notification_queue SET attempts = attempts + 1 WHERE id = ?")->execute([$qid]);

        if ($channel === 'in_app') {
            notifyCreate($pdo, 'announcement', $row['subject'] ?: 'Alert', $row['body'], 'notifications.php', 0, $uid);
            $pdo->prepare("UPDATE notification_queue SET status = 'sent', sent_at = NOW(), error = NULL WHERE id = ?")->execute([$qid]);
            $stats['sent']++;
        } elseif ($channel === 'email') {
            if (SMTP_HOST === '' || SMTP_USER === '' || SMTP_PASS === '') {
                $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = 'SMTP environment variables not configured' WHERE id = ?")->execute([$qid]);
                $stats['skipped']++;
                continue;
            }
            $ok = sendPortalEmail($pdo, $uid, $row['recipient'], $row['subject'], $row['body'], 'queue_email');
            if ($ok) {
                $pdo->prepare("UPDATE notification_queue SET status = 'sent', sent_at = NOW(), error = NULL WHERE id = ?")->execute([$qid]);
                $stats['sent']++;
            } else {
                $pdo->prepare("UPDATE notification_queue SET status = IF(attempts >= 3, 'failed', 'pending'), error = 'SMTP delivery failed; check email_log' WHERE id = ?")->execute([$qid]);
                $stats['failed']++;
            }
        } elseif ($channel === 'whatsapp') {
            if (WHATSAPP_TOKEN === '' || WHATSAPP_PHONE_ID === '') {
                $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = 'WhatsApp Cloud API env vars not configured' WHERE id = ?")->execute([$qid]);
                $stats['skipped']++;
                continue;
            }
            if ((int) ($row['whatsapp_opt_in'] ?? 0) !== 1 || empty($row['whatsapp_phone'])) {
                $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = 'Student has not opted into WhatsApp alerts' WHERE id = ?")->execute([$qid]);
                $stats['skipped']++;
                continue;
            }
            $waRes = function_exists('sendWhatsAppAlert')
                ? sendWhatsAppAlert($pdo, $uid, $row['whatsapp_phone'], $row['body'], WHATSAPP_TEMPLATE_ALERT)
                : ['ok' => false, 'error' => 'WhatsApp helper unavailable'];
            if (!empty($waRes['ok'])) {
                $pdo->prepare("UPDATE notification_queue SET status = 'sent', sent_at = NOW(), error = NULL WHERE id = ?")->execute([$qid]);
                $stats['sent']++;
            } else {
                $err = substr((string) ($waRes['error'] ?? 'WhatsApp API rejected message (check template approval)'), 0, 240);
                $pdo->prepare("UPDATE notification_queue SET status = IF(attempts >= 3, 'failed', 'pending'), error = ? WHERE id = ?")->execute([$err, $qid]);
                $stats['failed']++;
            }
        } elseif ($channel === 'push') {
            if (!webpush_is_configured()) {
                $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = 'VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY not configured in environment' WHERE id = ?")->execute([$qid]);
                $stats['skipped']++;
                continue;
            }
            $subs = get_user_push_subscriptions($pdo, $uid);
            if (empty($subs)) {
                $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = 'Student has no registered push device subscription' WHERE id = ?")->execute([$qid]);
                $stats['skipped']++;
                continue;
            }
            // Honest status: full RFC8291 Web Push encryption requires minishlink/web-push or VAPID signing worker
            $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = 'Push subscription stored; install web-push VAPID sender for background OS delivery' WHERE id = ?")->execute([$qid]);
            $stats['skipped']++;
        }
    }

    return $stats;
}
