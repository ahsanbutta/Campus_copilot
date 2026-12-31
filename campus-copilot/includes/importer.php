<?php
// ============================================================
// Campus Copilot — includes/importer.php
// Part 1B: Smart Timetable & Assignment Extraction
// Supports CSV, ICS, PDF text, and Image/Screenshot (via AI API
// when AI_API_KEY is configured). Always returns structured items
// for user confirmation before saving; never auto-saves.
// ============================================================
require_once __DIR__ . '/../config.php';

function normalize_day_name($raw)
{
    $s = strtolower(trim((string) $raw));
    $map = [
        'mon' => 'Monday', 'monday' => 'Monday', '1' => 'Monday', 'mo' => 'Monday',
        'tue' => 'Tuesday', 'tues' => 'Tuesday', 'tuesday' => 'Tuesday', '2' => 'Tuesday', 'tu' => 'Tuesday',
        'wed' => 'Wednesday', 'wednesday' => 'Wednesday', '3' => 'Wednesday', 'we' => 'Wednesday',
        'thu' => 'Thursday', 'thur' => 'Thursday', 'thurs' => 'Thursday', 'thursday' => 'Thursday', '4' => 'Thursday', 'th' => 'Thursday',
        'fri' => 'Friday', 'friday' => 'Friday', '5' => 'Friday', 'fr' => 'Friday',
        'sat' => 'Saturday', 'saturday' => 'Saturday', '6' => 'Saturday', 'sa' => 'Saturday',
    ];
    return $map[$s] ?? 'Monday';
}

function normalize_time_24($raw)
{
    $raw = trim((string) $raw);
    if ($raw === '') return '09:00';
    $ts = strtotime($raw);
    if ($ts !== false) {
        return date('H:i', $ts);
    }
    return '09:00';
}

/** Parse CSV timetable rows: Day, Start, End, Course Code, Course Name, Teacher, Room */
function parse_timetable_csv($content)
{
    $items = [];
    $lines = preg_split('/\r\n|\r|\n/', trim((string) $content));
    foreach ($lines as $idx => $line) {
        if (trim($line) === '') continue;
        $cols = str_getcsv($line);
        if ($idx === 0 && preg_match('/day|course|start/i', implode(' ', $cols))) {
            continue; // skip header row
        }
        if (count($cols) < 4) continue;
        $items[] = [
            'day'     => normalize_day_name($cols[0] ?? 'Monday'),
            'start'   => normalize_time_24($cols[1] ?? '09:00'),
            'end'     => normalize_time_24($cols[2] ?? '10:30'),
            'code'    => strtoupper(trim((string) ($cols[3] ?? 'COURSE'))),
            'name'    => trim((string) ($cols[4] ?? ($cols[3] ?? 'Course'))),
            'teacher' => trim((string) ($cols[5] ?? 'TBA')),
            'room'    => trim((string) ($cols[6] ?? 'TBA')),
        ];
    }
    return $items;
}

/** Parse .ics calendar VEVENT blocks into timetable lectures */
function parse_timetable_ics($content)
{
    $items = [];
    $unfolded = preg_replace("/\r?\n[ \t]/", '', (string) $content);
    if (!preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $unfolded, $matches)) {
        return $items;
    }
    foreach ($matches[1] as $block) {
        $summary = '';
        $location = 'TBA';
        $dtStart = '';
        $dtEnd = '';
        if (preg_match('/SUMMARY[^:]*:(.*)/', $block, $m)) $summary = trim($m[1]);
        if (preg_match('/LOCATION[^:]*:(.*)/', $block, $m)) $location = trim($m[1]);
        if (preg_match('/DTSTART[^:]*:(\d{8}T\d{6})/', $block, $m)) $dtStart = $m[1];
        if (preg_match('/DTEND[^:]*:(\d{8}T\d{6})/', $block, $m)) $dtEnd = $m[1];

        if ($summary === '' || $dtStart === '') continue;
        $tsStart = strtotime($dtStart);
        $tsEnd = $dtEnd !== '' ? strtotime($dtEnd) : ($tsStart + 5400);
        if ($tsStart === false) continue;

        $code = 'COURSE';
        if (preg_match('/\b([A-Z]{2,5}\s?\d{3,4})\b/', strtoupper($summary), $cm)) {
            $code = str_replace(' ', '', $cm[1]);
        }

        $items[] = [
            'day'     => normalize_day_name(date('l', $tsStart)),
            'start'   => date('H:i', $tsStart),
            'end'     => date('H:i', $tsEnd),
            'code'    => $code,
            'name'    => $summary,
            'teacher' => 'TBA',
            'room'    => $location !== '' ? $location : 'TBA',
        ];
    }
    return $items;
}

/** Lightweight pure-PHP PDF readable text extractor (for text-based PDFs) */
function extract_pdf_text_basic($binary)
{
    $text = '';
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', (string) $binary, $streams)) {
        foreach ($streams[1] as $s) {
            $decoded = @gzuncompress($s);
            if ($decoded === false) $decoded = $s;
            if (preg_match_all('/\(([^()]{1,200})\)\s*Tj/s', $decoded, $tj)) {
                $text .= implode(' ', $tj[1]) . "\n";
            }
        }
    }
    return trim(preg_replace('/[^\x20-\x7E\n\r\t]/', ' ', $text));
}

/** Heuristic text parser for pasted/PDF timetable lines */
function parse_timetable_text($text)
{
    $items = [];
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
        if (preg_match('/\b(Mon(?:day)?|Tue(?:sday)?|Wed(?:nesday)?|Thu(?:rsday)?|Fri(?:day)?|Sat(?:urday)?)\b/i', $line, $dm)
            && preg_match('/(\d{1,2}:\d{2}\s*(?:AM|PM)?)\s*[-–to]+\s*(\d{1,2}:\d{2}\s*(?:AM|PM)?)/i', $line, $tm)) {
            $code = 'COURSE';
            if (preg_match('/\b([A-Z]{2,5}\s?\d{3,4})\b/', strtoupper($line), $cm)) {
                $code = str_replace(' ', '', $cm[1]);
            }
            $room = 'TBA';
            if (preg_match('/\b(Room\s*[A-Z0-9\-]+|Lab\s*[A-Z0-9\-]+)\b/i', $line, $rm)) {
                $room = trim($rm[1]);
            }
            $items[] = [
                'day'     => normalize_day_name($dm[1]),
                'start'   => normalize_time_24($tm[1]),
                'end'     => normalize_time_24($tm[2]),
                'code'    => $code,
                'name'    => trim(substr($line, 0, 80)),
                'teacher' => 'TBA',
                'room'    => $room,
            ];
        }
    }
    return $items;
}

/** Optional Vision/LLM extraction when AI_API_KEY is configured */
function extract_timetable_with_ai($rawText, $imageBase64 = '', $imageMime = 'image/png')
{
    if (AI_API_KEY === '') {
        return ['ok' => false, 'error' => 'AI_API_KEY is not configured. Use CSV/ICS import or ask your administrator to configure AI_API_KEY for image/PDF AI extraction.', 'items' => []];
    }
    $content = [
        ['type' => 'text', 'text' => 'Extract university timetable lectures into strict JSON array: [{"day":"Monday","start":"09:00","end":"10:30","code":"COMP340","name":"Web Technologies","teacher":"Name or TBA","room":"Room or TBA"}]. Return ONLY valid JSON array, no markdown.' . ($rawText !== '' ? "\n\nText:\n" . substr($rawText, 0, 6000) : '')],
    ];
    if ($imageBase64 !== '') {
        $content[] = ['type' => 'image_url', 'image_url' => ['url' => "data:{$imageMime};base64,{$imageBase64}"]];
    }
    $payload = json_encode([
        'model' => AI_MODEL,
        'messages' => [['role' => 'user', 'content' => $content]],
        'temperature' => 0.1,
    ]);
    $ch = curl_init(AI_BASE_URL . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . AI_API_KEY,
        ],
        CURLOPT_POSTFIELDS => $payload,
    ]);
    $resp = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode < 200 || $httpCode >= 300 || !$resp) {
        return ['ok' => false, 'error' => "AI extraction request failed (HTTP {$httpCode}).", 'items' => []];
    }
    $json = json_decode($resp, true);
    $txt = trim((string) ($json['choices'][0]['message']['content'] ?? ''));
    $txt = preg_replace('/^```json\s*|\s*```$/i', '', $txt);
    $arr = json_decode($txt, true);
    if (!is_array($arr)) {
        return ['ok' => false, 'error' => 'AI returned unexpected format. Try CSV or ICS import.', 'items' => []];
    }
    $clean = [];
    foreach ($arr as $row) {
        if (!is_array($row)) continue;
        $clean[] = [
            'day'     => normalize_day_name($row['day'] ?? 'Monday'),
            'start'   => normalize_time_24($row['start'] ?? '09:00'),
            'end'     => normalize_time_24($row['end'] ?? '10:30'),
            'code'    => strtoupper(trim((string) ($row['code'] ?? 'COURSE'))),
            'name'    => trim((string) ($row['name'] ?? 'Course')),
            'teacher' => trim((string) ($row['teacher'] ?? 'TBA')),
            'room'    => trim((string) ($row['room'] ?? 'TBA')),
        ];
    }
    return ['ok' => true, 'error' => '', 'items' => $clean];
}
