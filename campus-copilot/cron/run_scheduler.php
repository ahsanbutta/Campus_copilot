<?php
// ============================================================
// Campus Copilot — cron/run_scheduler.php
// Master background scheduler script (run every 1 minute via
// Windows Task Scheduler on XAMPP or cron on live hosting).
// CLI usage: php cron/run_scheduler.php
// ============================================================
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

require_once __DIR__ . '/../includes/automation.php';

try {
    $pdo = db();
    $results = runDueAutomationJobs($pdo);
    echo '[' . date('Y-m-d H:i:s') . '] Scheduler ran ' . count($results) . " due job(s).\n";
    foreach ($results as $r) {
        echo "  - {$r['job']}: {$r['status']}\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] Error: ' . $e->getMessage() . "\n");
    exit(1);
}
