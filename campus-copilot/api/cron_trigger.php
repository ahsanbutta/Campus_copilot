<?php
// ============================================================
// Campus Copilot — api/cron_trigger.php
// Secret-protected HTTP scheduler endpoint for free external
// cron services (e.g., cron-job.org) when hosted on Vercel.
//
// Usage:
//   GET /api/cron_trigger.php?key=<CRON_SECRET>
//   GET /api/cron_trigger.php?key=<CRON_SECRET>&init=1  (one-time DB import)
// ============================================================
require_once __DIR__ . '/../includes/automation.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

$secret = CRON_SECRET;
$provided = (string) ($_GET['key'] ?? $_SERVER['HTTP_X_CRON_KEY'] ?? '');

if ($secret === '' || $provided === '' || !hash_equals($secret, $provided)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized: invalid or missing CRON_SECRET']);
    exit;
}

try {
    if (isset($_GET['diag']) && $_GET['diag'] === '1') {
        $diag = [
            'ok' => false,
            'db_host' => DB_HOST,
            'db_port' => DB_PORT,
            'db_name' => DB_NAME,
            'db_user' => DB_USER,
            'db_pass_set' => DB_PASS !== '',
            'db_ssl' => DB_SSL,
        ];
        try {
            $pdo = db();
            $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            $diag['ok'] = true;
            $diag['tables_count'] = count($tables);
        } catch (Throwable $dbErr) {
            $diag['error'] = $dbErr->getMessage();
        }
        echo json_encode($diag);
        exit;
    }

    $pdo = db();

    // Non-destructive schema migration (?migrate=1)
    if (isset($_GET['migrate']) && $_GET['migrate'] === '1') {
        require_once __DIR__ . '/../includes/migrations.php';
        $applied = run_portal_migrations($pdo);
        echo json_encode(['ok' => true, 'migrated' => $applied]);
        exit;
    }

    // Safe Part 1 cleanup: removes ONLY unowned/seeded rows (preserves all real users & user-owned data)
    if (isset($_GET['cleanup']) && $_GET['cleanup'] === '1') {
        require_once __DIR__ . '/../includes/migrations.php';
        run_portal_migrations($pdo);

        $tablesToAudit = [
            'assignments', 'upload_queue', 'fees', 'grades', 'complaints',
            'courses', 'section_courses', 'exams', 'notifications',
            'announcements', 'course_resources', 'rooms', 'scholarships',
            'events', 'lost_found', 'cms_submissions', 'assignment_reviews',
        ];
        $before = [];
        foreach ($tablesToAudit as $t) {
            try {
                $before[$t] = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
            } catch (Throwable $e) {
                $before[$t] = -1;
            }
        }

        // Delete ONLY seeded/unowned rows (user_id IS NULL) or SAMPLE rows; keep all real user-owned data
        foreach (['assignments', 'upload_queue', 'fees', 'grades', 'complaints', 'courses', 'exams', 'lost_found', 'notifications'] as $priv) {
            try {
                $pdo->exec("DELETE FROM `{$priv}` WHERE user_id IS NULL");
            } catch (Throwable $e) {}
        }
        foreach (['section_courses', 'announcements', 'course_resources', 'rooms', 'scholarships', 'events'] as $seedTbl) {
            try {
                $pdo->exec("DELETE FROM `{$seedTbl}`");
            } catch (Throwable $e) {}
        }
        // Scrub Roll050_COMP340 example from seeded article if present
        try {
            $pdo->exec("UPDATE articles SET content_html = REPLACE(content_html, 'Roll050_COMP340_Assignment1.pdf', 'Roll101_CS101_Assignment1.pdf')");
        } catch (Throwable $e) {}

        $after = [];
        foreach ($tablesToAudit as $t) {
            try {
                $after[$t] = (int) $pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
            } catch (Throwable $e) {
                $after[$t] = -1;
            }
        }
        echo json_encode(['ok' => true, 'before' => $before, 'after' => $after]);
        exit;
    }

    // Optional one-time database schema bootstrap (?init=1)
    if (isset($_GET['init']) && $_GET['init'] === '1') {
        $exists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
        if ($exists) {
            echo json_encode(['ok' => true, 'init' => 'already_initialized']);
            exit;
        }
        $sqlFile = dirname(__DIR__) . '/database.sql';
        if (!is_file($sqlFile)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'database.sql not found']);
            exit;
        }
        $sql = file_get_contents($sqlFile);
        $sql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;\s*/im', '', $sql);
        $sql = preg_replace('/^\s*USE\s+[^;]*;\s*/im', '', $sql);

        // Execute statement-by-statement for full TiDB Cloud / managed MySQL compatibility
        $statements = [];
        $buf = '';
        $inSingle = false;
        $inDouble = false;
        $lines = preg_split('/\r\n|\r|\n/', $sql);
        foreach ($lines as $line) {
            $trimmed = ltrim($line);
            if (!$inSingle && !$inDouble && ($trimmed === '' || strpos($trimmed, '--') === 0 || strpos($trimmed, '#') === 0)) {
                continue;
            }
            $len = strlen($line);
            for ($i = 0; $i < $len; $i++) {
                $ch = $line[$i];
                $prev = $i > 0 ? $line[$i - 1] : '';
                if ($ch === "'" && !$inDouble && $prev !== '\\') {
                    $inSingle = !$inSingle;
                } elseif ($ch === '"' && !$inSingle && $prev !== '\\') {
                    $inDouble = !$inDouble;
                }
                if ($ch === ';' && !$inSingle && !$inDouble) {
                    $stmt = trim($buf);
                    if ($stmt !== '') {
                        $statements[] = $stmt;
                    }
                    $buf = '';
                } else {
                    $buf .= $ch;
                }
            }
            $buf .= "\n";
        }
        if (trim($buf) !== '') {
            $statements[] = trim($buf);
        }

        $executed = 0;
        foreach ($statements as $stmt) {
            $pdo->exec($stmt);
            $executed++;
        }
        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode([
            'ok' => true,
            'init' => 'imported_database_sql',
            'statements_executed' => $executed,
            'tables_count' => count($tables),
        ]);
        exit;
    }

    $results = runDueAutomationJobs($pdo);
    require_once __DIR__ . '/../includes/queue_processor.php';
    $queueStats = process_notification_queue($pdo, 30);
    echo json_encode([
        'ok' => true,
        'timestamp' => date('Y-m-d H:i:s'),
        'jobs_ran' => count($results),
        'queue_processed' => $queueStats,
        'results' => $results,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
