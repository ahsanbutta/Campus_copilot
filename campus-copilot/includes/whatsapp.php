<?php
// ============================================================
// Campus Copilot — includes/whatsapp.php
// Official Meta WhatsApp Cloud API client (template messages).
// Requires explicit student opt-in + E.164 phone number.
// Secrets (WHATSAPP_TOKEN, WHATSAPP_PHONE_ID) are loaded from
// external .env via config.php — never hardcoded.
// ============================================================
require_once __DIR__ . '/../config.php';

function normalize_e164_phone($raw)
{
    $digits = preg_replace('/[^\d+]/', '', trim((string) $raw));
    if ($digits === '') return '';
    if (strpos($digits, '00') === 0) {
        $digits = '+' . substr($digits, 2);
    } elseif ($digits[0] === '0' && strlen($digits) === 11) {
        // Local Pakistan mobile number 03XXXXXXXXX -> +923XXXXXXXXX
        $digits = '+92' . substr($digits, 1);
    } elseif ($digits[0] !== '+') {
        $digits = '+' . $digits;
    }
    return preg_match('/^\+[1-9]\d{9,14}$/', $digits) ? $digits : '';
}

/**
 * Send an approved WhatsApp Cloud API template message.
 *
 * @param string $toPhoneE164   Recipient phone in E.164 format (e.g. +923001234567)
 * @param string $templateName  Approved Meta WhatsApp template name
 * @param array  $bodyParams    Ordered string parameters for template body variables
 * @return array{ok:bool, status:string, error:string}
 */
function sendWhatsAppTemplate($toPhoneE164, $templateName, $bodyParams = [])
{
    $phone = normalize_e164_phone($toPhoneE164);
    if ($phone === '') {
        return ['ok' => false, 'status' => 'failed', 'error' => 'Invalid E.164 WhatsApp phone number.'];
    }
    if (!defined('WHATSAPP_TOKEN') || WHATSAPP_TOKEN === '' || !defined('WHATSAPP_PHONE_ID') || WHATSAPP_PHONE_ID === '') {
        return ['ok' => false, 'status' => 'failed', 'error' => 'WhatsApp Cloud API not configured in external .env (set WHATSAPP_TOKEN and WHATSAPP_PHONE_ID).'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'PHP cURL extension is required for WhatsApp Cloud API.'];
    }

    $params = [];
    foreach ($bodyParams as $val) {
        $params[] = ['type' => 'text', 'text' => substr((string) $val, 0, 200)];
    }

    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => ltrim($phone, '+'),
        'type' => 'template',
        'template' => [
            'name' => $templateName,
            'language' => ['code' => 'en_US'],
        ],
    ];
    if ($params) {
        $payload['template']['components'] = [[
            'type' => 'body',
            'parameters' => $params,
        ]];
    }

    $url = 'https://graph.facebook.com/v25.0/' . rawurlencode(WHATSAPP_PHONE_ID) . '/messages';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . WHATSAPP_TOKEN,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawResp === false) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'WhatsApp network error: ' . $curlErr];
    }
    if ($httpCode >= 200 && $httpCode < 300) {
        return ['ok' => true, 'status' => 'sent', 'error' => ''];
    }
    $decoded = json_decode($rawResp, true);
    $apiCode = $decoded['error']['code'] ?? $httpCode;
    $apiMsg = $decoded['error']['message'] ?? ("HTTP {$httpCode}");
    return ['ok' => false, 'status' => 'failed', 'error' => "WhatsApp API error (code {$apiCode}): {$apiMsg}"];
}

/**
 * Send a free-form WhatsApp Cloud API text reply (permitted inside
 * the 24-hour customer service window after a student messages the bot).
 */
function sendWhatsAppText($toPhoneE164, $textBody)
{
    $phone = normalize_e164_phone($toPhoneE164);
    if ($phone === '') {
        return ['ok' => false, 'status' => 'failed', 'error' => 'Invalid E.164 WhatsApp phone number.'];
    }
    if (!defined('WHATSAPP_TOKEN') || WHATSAPP_TOKEN === '' || !defined('WHATSAPP_PHONE_ID') || WHATSAPP_PHONE_ID === '') {
        return ['ok' => false, 'status' => 'failed', 'error' => 'WhatsApp Cloud API not configured in external .env.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'PHP cURL extension is required.'];
    }

    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => ltrim($phone, '+'),
        'type' => 'text',
        'text' => ['preview_url' => false, 'body' => substr((string) $textBody, 0, 1500)],
    ];
    $url = 'https://graph.facebook.com/v25.0/' . rawurlencode(WHATSAPP_PHONE_ID) . '/messages';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . WHATSAPP_TOKEN,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $rawResp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawResp === false) {
        return ['ok' => false, 'status' => 'failed', 'error' => 'WhatsApp network error: ' . $curlErr];
    }
    if ($httpCode >= 200 && $httpCode < 300) {
        return ['ok' => true, 'status' => 'sent', 'error' => ''];
    }
    $decoded = json_decode($rawResp, true);
    $apiCode = $decoded['error']['code'] ?? $httpCode;
    $apiMsg = $decoded['error']['message'] ?? ("HTTP {$httpCode}");
    return ['ok' => false, 'status' => 'failed', 'error' => "WhatsApp API error (code {$apiCode}): {$apiMsg}"];
}
