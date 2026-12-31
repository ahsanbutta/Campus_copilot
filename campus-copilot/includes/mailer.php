<?php
// ============================================================
// Campus Copilot — includes/mailer.php
// Sends emails via PHPMailer over SMTP (when installed in
// vendor/autoload.php or lib/PHPMailer/src/) with a clean
// native PHP SMTP fallback. Every email attempt is logged to
// `email_log` in MySQL so the Automation Dashboard shows real stats.
// ============================================================
require_once __DIR__ . '/../config.php';

/**
 * Send an email and record the result in `email_log`.
 *
 * @param PDO         $pdo
 * @param string      $toEmail
 * @param string      $toName
 * @param string      $subject
 * @param string      $bodyText
 * @param string      $jobKey
 * @param int|null    $userId
 * @return array{ok:bool, status:string, error:string}
 */
function sendPortalEmail($pdo, $toEmail, $toName, $subject, $bodyText, $jobKey = 'system', $userId = null)
{
    $status = 'failed';
    $error = '';

    if (empty($toEmail) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid recipient email address.';
        logPortalEmail($pdo, $userId, (string) $toEmail, $jobKey, $subject, 'failed', $error);
        return ['ok' => false, 'status' => 'failed', 'error' => $error];
    }

    if (!defined('SMTP_HOST') || SMTP_HOST === '' || !defined('SMTP_USER') || SMTP_USER === '') {
        $error = 'SMTP not configured in external .env file (set SMTP_HOST, SMTP_USER, SMTP_PASS outside public webroot).';
        logPortalEmail($pdo, $userId, $toEmail, $jobKey, $subject, 'failed', $error);
        return ['ok' => false, 'status' => 'failed', 'error' => $error];
    }

    // 1. Prefer PHPMailer if installed via Composer or lib/PHPMailer
    $autoload = __DIR__ . '/../vendor/autoload.php';
    $manualMailer = __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
    if (file_exists($autoload)) {
        require_once $autoload;
    } elseif (file_exists($manualMailer)) {
        require_once __DIR__ . '/../lib/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/../lib/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../lib/PHPMailer/src/SMTP.php';
    }

    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USER;
            $mail->Password = SMTP_PASS;
            if (SMTP_SECURE === 'ssl') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif (SMTP_SECURE === 'tls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->Port = (int) SMTP_PORT;
            $mail->CharSet = 'UTF-8';
            $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
            $mail->addAddress($toEmail, $toName);
            $mail->Subject = $subject;
            $mail->Body = $bodyText;
            $mail->send();
            $status = 'sent';
        } catch (\Throwable $e) {
            $status = 'failed';
            $error = $e->getMessage();
        }
    } else {
        // 2. Lightweight native PHP SMTP client fallback (zero external dependencies)
        $res = sendViaNativeSmtp($toEmail, $toName, $subject, $bodyText);
        $status = $res['ok'] ? 'sent' : 'failed';
        $error = $res['error'];
    }

    logPortalEmail($pdo, $userId, $toEmail, $jobKey, $subject, $status, $error);
    return ['ok' => $status === 'sent', 'status' => $status, 'error' => $error];
}

function logPortalEmail($pdo, $userId, $toEmail, $jobKey, $subject, $status, $error = '')
{
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO email_log (user_id, recipient_email, job_key, subject, status, error_message)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$userId, $toEmail, $jobKey, $subject, $status, $error !== '' ? substr($error, 0, 500) : null]);
    } catch (Throwable $e) {
        // Never crash caller on logging failure
    }
}

/**
 * Minimal RFC-5321 SMTP client supporting STARTTLS/SSL and AUTH LOGIN.
 */
function sendViaNativeSmtp($toEmail, $toName, $subject, $bodyText)
{
    $host = SMTP_HOST;
    $port = (int) SMTP_PORT;
    $prefix = (SMTP_SECURE === 'ssl') ? 'ssl://' : '';
    $fp = @stream_socket_client($prefix . $host . ':' . $port, $errno, $errstr, 10);
    if (!$fp) {
        return ['ok' => false, 'error' => "SMTP connect failed ({$errno}): {$errstr}"];
    }
    stream_set_timeout($fp, 10);

    $read = function () use ($fp) {
        $resp = '';
        while ($line = fgets($fp, 515)) {
            $resp .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $resp;
    };
    $cmd = function ($c, $expect) use ($fp, $read) {
        fwrite($fp, $c . "\r\n");
        $r = $read();
        return strpos($r, (string) $expect) === 0 ? true : $r;
    };

    $greet = $read();
    if (strpos($greet, '220') !== 0) {
        fclose($fp);
        return ['ok' => false, 'error' => 'SMTP greeting error: ' . trim($greet)];
    }

    $cmd('EHLO campus-copilot.local', 250);
    if (SMTP_SECURE === 'tls') {
        $r = $cmd('STARTTLS', 220);
        if ($r !== true) {
            fclose($fp);
            return ['ok' => false, 'error' => 'STARTTLS failed: ' . trim((string) $r)];
        }
        $tlsMethod = defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')
            ? (STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0))
            : STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (!@stream_socket_enable_crypto($fp, true, $tlsMethod)) {
            fclose($fp);
            return ['ok' => false, 'error' => 'TLS 1.2/1.3 handshake failed. Check SMTP_PORT and SMTP_SECURE.'];
        }
        $cmd('EHLO campus-copilot.local', 250);
    }

    if ($cmd('AUTH LOGIN', 334) !== true || $cmd(base64_encode(SMTP_USER), 334) !== true) {
        fclose($fp);
        return ['ok' => false, 'error' => 'SMTP AUTH LOGIN rejected.'];
    }
    $authRes = $cmd(base64_encode(SMTP_PASS), 235);
    if ($authRes !== true) {
        fclose($fp);
        return ['ok' => false, 'error' => 'SMTP authentication failed: ' . trim((string) $authRes)];
    }

    $cmd('MAIL FROM:<' . MAIL_FROM_EMAIL . '>', 250);
    $rcpt = $cmd('RCPT TO:<' . $toEmail . '>', 250);
    if ($rcpt !== true) {
        fclose($fp);
        return ['ok' => false, 'error' => 'SMTP RCPT rejected: ' . trim((string) $rcpt)];
    }
    $cmd('DATA', 354);

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $msgId = '<' . bin2hex(random_bytes(8)) . '@campus-copilot.local>';
    $headers = "Date: " . date('r') . "\r\n"
        . "Message-ID: {$msgId}\r\n"
        . "From: =?UTF-8?B?" . base64_encode(MAIL_FROM_NAME) . "?= <" . MAIL_FROM_EMAIL . ">\r\n"
        . "To: " . $toName . " <" . $toEmail . ">\r\n"
        . "Subject: " . $encodedSubject . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $safeBody = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $bodyText));
    $safeBody = str_replace("\n", "\r\n", $safeBody);
    fwrite($fp, $headers . $safeBody . "\r\n.\r\n");
    $dataResp = $read();
    $cmd('QUIT', 221);
    fclose($fp);

    if (strpos($dataResp, '250') === 0) {
        return ['ok' => true, 'error' => ''];
    }
    return ['ok' => false, 'error' => 'SMTP DATA error: ' . trim($dataResp)];
}
