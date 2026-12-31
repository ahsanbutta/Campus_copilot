<?php
// ============================================================
// Campus Copilot — docker/init_db.php
// Idempotent database bootstrap for Railway / Render Docker.
// Waits up to 30s for MySQL, then imports database.sql ONLY
// if the `users` table does not exist yet.
// ============================================================
require_once '/var/www/html/config.php';

$maxAttempts = 15;
$pdo = null;
for ($i = 1; $i <= $maxAttempts; $i++) {
    try {
        $pdo = db();
        break;
    } catch (Throwable $e) {
        fwrite(STDOUT, "[init_db] Waiting for MySQL (attempt {$i}/{$maxAttempts}): " . $e->getMessage() . "\n");
        sleep(2);
    }
}

if (!$pdo) {
    fwrite(STDERR, "[init_db] Could not connect to MySQL. Check DB_* or MYSQL* environment variables.\n");
    exit(1);
}

// Check if schema is already imported
$exists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
if ($exists) {
    fwrite(STDOUT, "[init_db] Database already initialized (`users` table exists). Skipping import.\n");
    exit(0);
}

$sqlFile = '/var/www/html/database.sql';
if (!is_file($sqlFile)) {
    fwrite(STDERR, "[init_db] database.sql not found at {$sqlFile}\n");
    exit(1);
}

$sql = file_get_contents($sqlFile);
// Strip CREATE DATABASE and USE statements so import works on any cloud DB name (e.g., `railway`)
$sql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;\s*/im', '', $sql);
$sql = preg_replace('/^\s*USE\s+[^;]*;\s*/im', '', $sql);

try {
    $pdo->exec($sql);
    fwrite(STDOUT, "[init_db] Imported database.sql successfully into `" . DB_NAME . "`.\n");
} catch (Throwable $e) {
    fwrite(STDERR, "[init_db] Import error: " . $e->getMessage() . "\n");
    exit(1);
}
