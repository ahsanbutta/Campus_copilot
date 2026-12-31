<?php
// ============================================================
// Campus Copilot — includes/ai_helper.php (Phase 3)
// Server-side-only AI helper for:
//   1. Extracting plain text safely from .txt, .md, and .docx
//   2. Generating Grammar, Structure, and Formatting edit
//      suggestions (OpenAI when OPENAI_API_KEY is set in external
//      .env, or smart deterministic offline analyzer otherwise)
//   3. Applying ONLY the student's accepted suggestions cleanly
// ============================================================
require_once __DIR__ . '/../config.php';

/**
 * Safely extract plain text from an uploaded .txt, .md, or .docx file.
 */
function extract_assignment_text($tmpPath, $ext)
{
    $ext = strtolower($ext);
    if ($ext === 'txt' || $ext === 'md') {
        $text = (string) file_get_contents($tmpPath);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text); // strip UTF-8 BOM
        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }
    if ($ext === 'docx' && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($tmpPath) === true) {
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            if ($xml !== false) {
                $xml = str_replace(['</w:p>', '</w:tr>', '<w:br/>'], "\n", $xml);
                $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                $text = preg_replace("/\n{3,}/", "\n\n", $text);
                return trim($text);
            }
        }
    }
    return '';
}

/**
 * Generate structured grammar, structure, and formatting suggestions.
 * Each suggestion: ['id'=>int, 'category'=>'grammar'|'structure'|'formatting', 'original'=>string, 'suggested'=>string, 'reason'=>string]
 */
function analyze_assignment_text($text)
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));
    if ($text === '') return [];

    // 1. If server-side OPENAI_API_KEY is configured in .env, use OpenAI JSON mode
    if (defined('OPENAI_API_KEY') && OPENAI_API_KEY !== '' && function_exists('curl_init')) {
        $ai = call_openai_assignment_review($text);
        if ($ai !== null && count($ai) > 0) {
            return $ai;
        }
    }

    // 2. Deterministic offline academic writing analyzer (zero external API needed)
    $suggestions = [];
    $nextId = 1;
    $add = function ($cat, $orig, $sugg, $reason) use (&$suggestions, &$nextId) {
        if ($orig === $sugg || trim($orig) === '') return;
        foreach ($suggestions as $existing) {
            if ($existing['original'] === $orig) return;
        }
        $suggestions[] = [
            'id' => $nextId++,
            'category' => $cat,
            'original' => $orig,
            'suggested' => $sugg,
            'reason' => $reason,
        ];
    };

    $lines = explode("\n", $text);

    // Formatting: multiple spaces or trailing whitespace
    foreach ($lines as $line) {
        if (preg_match('/ {2,}/', $line)) {
            $fixed = preg_replace('/ {2,}/', ' ', trim($line));
            $add('formatting', $line, $fixed, 'Remove extra consecutive spaces for clean academic formatting.');
        }
    }

    // Formatting: inconsistent bullet markers (* or -- -> -)
    foreach ($lines as $line) {
        if (preg_match('/^\s*(\*|--)\s+(.+)$/', $line, $m)) {
            $add('formatting', $line, '- ' . trim($m[2]), 'Standardize bullet list markers to consistent "- " formatting.');
        }
    }

    // Grammar: common typos & informal contractions in academic writing
    $typoMap = [
        '/\bteh\b/i' => ['the', 'Correct spelling typo ("teh" -> "the").'],
        '/\brecieve\b/i' => ['receive', 'Correct spelling ("recieve" -> "receive").'],
        '/\bseperate\b/i' => ['separate', 'Correct spelling ("seperate" -> "separate").'],
        '/\boccured\b/i' => ['occurred', 'Correct spelling ("occured" -> "occurred").'],
        '/\bdont\b/i' => ['do not', 'Use formal academic phrasing ("dont" -> "do not").'],
        '/\bcant\b/i' => ['cannot', 'Use formal academic phrasing ("cant" -> "cannot").'],
        '/\bwont\b/i' => ['will not', 'Use formal academic phrasing ("wont" -> "will not").'],
        '/\bi\b/' => ['I', 'Capitalize the first-person pronoun "I".'],
    ];

    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === '') continue;

        // Repeated adjacent words (e.g., "the the", "is is")
        if (preg_match('/\b([a-zA-Z]+)\s+\1\b/i', $line, $m)) {
            $fixed = preg_replace('/\b([a-zA-Z]+)\s+\1\b/i', '$1', $line, 1);
            $add('grammar', $line, $fixed, 'Remove accidental duplicate word ("' . $m[0] . '").');
        }

        // Typo/contraction fixes per line
        $lineFixed = $line;
        $reasons = [];
        foreach ($typoMap as $pattern => [$rep, $why]) {
            if (preg_match($pattern, $lineFixed)) {
                $lineFixed = preg_replace($pattern, $rep, $lineFixed);
                $reasons[] = $why;
            }
        }
        if ($lineFixed !== $line) {
            $add('grammar', $line, $lineFixed, implode(' ', array_unique($reasons)));
        }

        // Sentence capitalization & ending punctuation on prose lines (> 25 chars, not heading/list)
        if (strlen($trim) >= 25 && !preg_match('/^(#|-|\d+\.)/', $trim)) {
            $fixed = $trim;
            $whyParts = [];
            if (preg_match('/^[a-z]/', $fixed)) {
                $fixed = ucfirst($fixed);
                $whyParts[] = 'Capitalize the beginning of the sentence.';
            }
            if (!preg_match('/[.!?:]$/', $fixed)) {
                $fixed .= '.';
                $whyParts[] = 'Add closing punctuation at the end of the paragraph.';
            }
            if ($fixed !== $trim) {
                $add('grammar', $trim, $fixed, implode(' ', $whyParts));
            }
        }
    }

    // Structure: check if document lacks a clear heading on line 1
    $firstLine = trim($lines[0] ?? '');
    if ($firstLine !== '' && !preg_match('/^#\s+/', $firstLine) && strlen($firstLine) < 90) {
        $add('structure', $firstLine, '# ' . ucfirst($firstLine), 'Format the opening title as a clear top-level heading for better document structure.');
    }

    // Structure: split overly long paragraphs (> 75 words) into two focused paragraphs
    $paragraphs = preg_split("/\n{2,}/", $text);
    foreach ($paragraphs as $para) {
        $pTrim = trim($para);
        if (str_word_count($pTrim) > 75) {
            $sents = preg_split('/(?<=[.!?])\s+/', $pTrim);
            if (count($sents) >= 4) {
                $mid = (int) floor(count($sents) / 2);
                $split = implode(' ', array_slice($sents, 0, $mid)) . "\n\n" . implode(' ', array_slice($sents, $mid));
                $add('structure', $pTrim, $split, 'Break this long paragraph (' . str_word_count($pTrim) . ' words) into two shorter paragraphs to improve readability.');
            }
        }
    }

    // If text is already very clean, still give a helpful structural polish suggestion if no conclusion heading exists
    if (!$suggestions && stripos($text, 'conclusion') === false) {
        $lastLine = trim(end($lines));
        if ($lastLine !== '') {
            $add('structure', $lastLine, $lastLine . "\n\n## Conclusion\nSummarize the key findings and results in 2–3 concise sentences.", 'Add a dedicated Conclusion section to strengthen academic structure.');
        }
    }

    return array_slice($suggestions, 0, 12);
}

function call_openai_assignment_review($text)
{
    $clipped = mb_substr($text, 0, 6000, 'UTF-8');
    $payload = [
        'model' => 'gpt-4o-mini',
        'temperature' => 0.2,
        'response_format' => ['type' => 'json_object'],
        'messages' => [
            [
                'role' => 'system',
                'content' => 'You are an academic writing editor for Minhaj University Lahore. Return a JSON object {"suggestions":[{"category":"grammar|structure|formatting","original":"exact substring from input","suggested":"improved replacement","reason":"brief explanation"}]}. Maximum 10 concrete edits. Every "original" must match an exact substring in the student text.'
            ],
            ['role' => 'user', 'content' => $clipped],
        ],
    ];
    $ch = curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . OPENAI_API_KEY,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    if (!$res) return null;
    $data = json_decode($res, true);
    $jsonStr = $data['choices'][0]['message']['content'] ?? '';
    $parsed = json_decode($jsonStr, true);
    if (empty($parsed['suggestions']) || !is_array($parsed['suggestions'])) return null;

    $out = [];
    $id = 1;
    foreach ($parsed['suggestions'] as $s) {
        $cat = in_array($s['category'] ?? '', ['grammar', 'structure', 'formatting'], true) ? $s['category'] : 'grammar';
        $orig = (string) ($s['original'] ?? '');
        $sugg = (string) ($s['suggested'] ?? '');
        $reason = (string) ($s['reason'] ?? 'Suggested improvement.');
        if ($orig !== '' && $sugg !== '' && $orig !== $sugg && strpos($text, $orig) !== false) {
            $out[] = ['id' => $id++, 'category' => $cat, 'original' => $orig, 'suggested' => $sugg, 'reason' => $reason];
        }
    }
    return $out;
}

/**
 * Apply ONLY the student's accepted suggestion IDs to the original text.
 */
function apply_accepted_suggestions($originalText, $suggestions, $acceptedIds)
{
    $acceptedMap = array_flip(array_map('intval', $acceptedIds));
    $result = str_replace(["\r\n", "\r"], "\n", (string) $originalText);
    foreach ($suggestions as $s) {
        if (isset($acceptedMap[(int) $s['id']])) {
            $pos = strpos($result, $s['original']);
            if ($pos !== false) {
                $result = substr_replace($result, $s['suggested'], $pos, strlen($s['original']));
            }
        }
    }
    return $result;
}
