<?php
// ============================================================
// Campus Copilot — includes/queue_processor.php
// Hardened notification_queue processor:
//  - NEVER runs DDL migrations during cron runs
//  - Per-channel and per-message try/catch isolation
//  - Explicit batch cap (max 20) & 6.5s time budget (safe for
//    Vercel Hobby 10s serverless timeout)
//  - Honest statuses (sent / failed / skipped) with Meta/SMTP errors
// ============================================================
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
        return ($now >= $s || $now < $e);
    }
    return ($now >= $s && $now < $e);
}

function process_notification_queue(PDO $pdo, $limit = 20, $runStartFloat = null, $maxBudgetSec = 6.5)
{
    $startFloat = $runStartFloat ?? microtime(true);
    $stats = [
        'email_sent' => 0,
        'whatsapp_sent' => 0,
        'push_sent' => 0,
        'in_app_sent' => 0,
        'failed' => 0,
        'skipped' => 0,
        'deferred_quiet' => 0,
        'deferred_budget' => 0,
        'top_errors' => [],
    ];

    try {
        $st = $pdo->prepare(
            "SELECT q.*, u.name AS student_name, u.quiet_start, u.quiet_end, u.pref_whatsapp_optin AS whatsapp_opt_in, u.whatsapp_phone
             FROM notification_queue q
             LEFT JOIN users u ON u.id = q.user_id
             WHERE q.status = 'pending' AND q.scheduled_at <= NOW() AND q.attempts < 3
             ORDER BY q.scheduled_at ASC
             LIMIT " . max(1, min(20, (int) $limit))
        );
        $st->execute();
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        $stats['top_errors'][] = 'Queue read error: ' . substr($e->getMessage(), 0, 180);
        return $stats;
    }

    foreach ($rows as $row) {
        // Respect Vercel 10s limit: leave remaining messages queued for next run
        if ((microtime(true) - $startFloat) >= $maxBudgetSec) {
            $stats['deferred_budget']++;
            break;
        }

        $qid = (int) $row['id'];
        $uid = (int) $row['user_id'];
        $channel = (string) $row['channel'];

        try {
            $isUrgent = (stripos((string) $row['subject'], 'Starts in') !== false || stripos((string) $row['subject'], 'Test') !== false);
            if (!$isUrgent && is_in_quiet_hours($row['quiet_start'] ?? '23:00:00', $row['quiet_end'] ?? '06:00:00')) {
                $stats['deferred_quiet']++;
                continue;
            }

            $pdo->prepare("UPDATE notification_queue SET attempts = attempts + 1 WHERE id = ?")->execute([$qid]);

            if ($channel === 'in_app') {
                notifyCreate($pdo, 'announcement', $row['subject'] ?: 'Alert', $row['body'], 'notifications.php', 0, $uid);
                $pdo->prepare("UPDATE notification_queue SET status = 'sent', sent_at = NOW(), error = NULL WHERE id = ?")->execute([$qid]);
                $stats['in_app_sent']++;
            } elseif ($channel === 'email') {
                if (SMTP_HOST === '' || SMTP_USER === '' || SMTP_PASS === '') {
                    $err = 'SMTP environment variables not configured (SMTP_HOST/SMTP_USER/SMTP_PASS)';
                    $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = ? WHERE id = ?")->execute([$err, $qid]);
                    $stats['skipped']++;
                    continue;
                }
                $mailRes = sendPortalEmail(
                    $pdo,
                    (string) $row['recipient'],
                    (string) ($row['student_name'] ?: 'Student'),
                    (string) $row['subject'],
                    (string) $row['body'],
                    'queue_email',
                    $uid
                );
                if (!empty($mailRes['ok'])) {
                    $pdo->prepare("UPDATE notification_queue SET status = 'sent', sent_at = NOW(), error = NULL WHERE id = ?")->execute([$qid]);
                    $stats['email_sent']++;
                } else {
                    $err = substr((string) ($mailRes['error'] ?? 'SMTP delivery failed'), 0, 240);
                    $pdo->prepare("UPDATE notification_queue SET status = IF(attempts >= 3, 'failed', 'pending'), error = ? WHERE id = ?")->execute([$err, $qid]);
                    $stats['failed']++;
                    if (count($stats['top_errors']) < 5) $stats['top_errors'][] = "email#{$qid}: {$err}";
                }
            } elseif ($channel === 'whatsapp') {
                if (WHATSAPP_TOKEN === '' || WHATSAPP_PHONE_ID === '') {
                    $err = 'WhatsApp Cloud API env vars not configured (WHATSAPP_API_TOKEN/WHATSAPP_PHONE_NUMBER_ID)';
                    $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = ? WHERE id = ?")->execute([$err, $qid]);
                    $stats['skipped']++;
                    continue;
                }
                if ((int) ($row['whatsapp_opt_in'] ?? 0) !== 1 || empty($row['whatsapp_phone'])) {
                    $err = 'Student has not opted into WhatsApp alerts';
                    $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = ? WHERE id = ?")->execute([$err, $qid]);
                    $stats['skipped']++;
                    continue;
                }
                $waRes = sendWhatsAppTemplate((string) $row['whatsapp_phone'], WHATSAPP_TEMPLATE_ALERT, [(string) $row['body']]);
                if (!empty($waRes['ok'])) {
                    $pdo->prepare("UPDATE notification_queue SET status = 'sent', sent_at = NOW(), error = NULL WHERE id = ?")->execute([$qid]);
                    $stats['whatsapp_sent']++;
                } else {
                    $err = substr((string) ($waRes['error'] ?? 'WhatsApp API error (check token/template approval)'), 0, 240);
                    $pdo->prepare("UPDATE notification_queue SET status = IF(attempts >= 3, 'failed', 'pending'), error = ? WHERE id = ?")->execute([$err, $qid]);
                    $stats['failed']++;
                    if (count($stats['top_errors']) < 5) $stats['top_errors'][] = "whatsapp#{$qid}: {$err}";
                }
            } elseif ($channel === 'push') {
                if (!webpush_is_configured()) {
                    $err = 'VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY not configured in environment';
                    $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = ? WHERE id = ?")->execute([$err, $qid]);
                    $stats['skipped']++;
                    continue;
                }
                $subs = get_user_push_subscriptions($pdo, $uid);
                if (empty($subs)) {
                    $err = 'Student has no registered push device subscription';
                    $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = ? WHERE id = ?")->execute([$err, $qid]);
                    $stats['skipped']++;
                    continue;
                }
                $err = 'Push subscription stored; VAPID web-push sender worker required for OS background push';
                $pdo->prepare("UPDATE notification_queue SET status = 'skipped', error = ? WHERE id = ?")->execute([$err, $qid]);
                $stats['skipped']++;
            }
        } catch (Throwable $msgErr) {
            $err = substr($msgErr->getMessage(), 0, 240);
            try {
                $pdo->prepare("UPDATE notification_queue SET status = IF(attempts >= 3, 'failed', 'pending'), error = ? WHERE id = ?")->execute([$err, $qid]);
            } catch (Throwable $ignore) {}
            $stats['failed']++;
            if (count($stats['top_errors']) < 5) $stats['top_errors'][] = "{$channel}#{$qid}: {$err}";
        }
    }

    return $stats;
}
