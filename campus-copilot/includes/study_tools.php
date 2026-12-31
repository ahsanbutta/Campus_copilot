<?php
// ============================================================
// Campus Copilot — includes/study_tools.php
// Pure PHP helpers for Notes Explainer + Quiz & Past-Paper Analyzer.
// 100% English output, zero external API required.
// ============================================================

function explainNotes($text)
{
    $clean = trim(preg_replace('/\s+/', ' ', (string) $text));
    if ($clean === '') {
        return ['summary' => [], 'quiz' => []];
    }

    $sentences = preg_split('/(?<=[.!?])\s+/', $clean, -1, PREG_SPLIT_NO_EMPTY);
    $summary = array_slice($sentences, 0, min(5, count($sentences)));

    // Extract candidate keywords (length >= 5, excluding common stopwords)
    $stop = ['which', 'their', 'there', 'about', 'would', 'could', 'should', 'where', 'these', 'those', 'being', 'using', 'under', 'after', 'before', 'between', 'through', 'because', 'while', 'other', 'every', 'first', 'second'];
    preg_match_all('/\b[A-Za-z][A-Za-z0-9\-]{4,}\b/', $clean, $m);
    $freq = [];
    foreach ($m[0] as $w) {
        $lw = strtolower($w);
        if (!in_array($lw, $stop, true)) {
            $freq[$w] = ($freq[$w] ?? 0) + 1;
        }
    }
    arsort($freq);
    $keywords = array_slice(array_keys($freq), 0, 5);

    $quiz = [];
    $templates = [
        'Define "%s" in your own words and explain its role in this topic.',
        'How does "%s" relate to the main concepts described in these notes?',
        'Provide a practical example illustrating "%s".',
        'What problem does "%s" solve, and what are its limitations?',
        'Compare "%s" with an alternative approach mentioned in the lecture.',
    ];
    foreach ($keywords as $idx => $kw) {
        $quiz[] = sprintf($templates[$idx % count($templates)], $kw);
    }
    while (count($quiz) < 5) {
        $n = count($quiz) + 1;
        $quiz[] = "Question {$n}: Summarize the core takeaway from section {$n} of your notes in 2–3 sentences.";
    }

    return ['summary' => $summary, 'quiz' => $quiz];
}
