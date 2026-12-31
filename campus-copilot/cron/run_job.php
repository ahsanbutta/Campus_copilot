<?php
// ============================================================
// Campus Copilot — cron/run_job.php (CLI Only)
// Runs a single automation job with error isolation & exit codes.
// Usage: php cron/run_job.php <job_key>
// ============================================================
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}
require_once __DIR__ . '/../includes/automation.php';

$jobKey = $argv[1] ?? '';
if ($jobKey === '') {
    fwrite(STDERR, "Usage: php cron/run_job.php <job_key>\n");
    exit(1);
}

try {
    $res = runAutomationJob(db(), $jobKey, true);
    echo '[' . date('Y-m-d H:i:s') . "] {$res['job']} => {$res['status']}\n";
    if (!empty($res['error'])) {
        fwrite(STDERR, "  Error: {$res['error']}\n");
        exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] Fatal error: ' . $e->getMessage() . "\n");
    exit(1);
}
