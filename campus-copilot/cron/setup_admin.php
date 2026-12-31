<?php
// ============================================================
// Campus Copilot — cron/setup_admin.php (CLI Only)
// Securely sets or resets the seeded administrator's bcrypt
// password without ever storing a default password in SQL.
// Usage: php cron/setup_admin.php "YourStrongPassword123!"
// ============================================================
if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}
require_once __DIR__ . '/../config.php';

$pass = $argv[1] ?? '';
if (strlen($pass) < 8) {
    fwrite(STDERR, "Usage: php cron/setup_admin.php <password-min-8-chars>\n");
    exit(1);
}

$hash = password_hash($pass, PASSWORD_BCRYPT);
$stmt = db()->prepare("UPDATE users SET password_hash = ? WHERE role = 'admin' LIMIT 1");
$stmt->execute([$hash]);
echo "Administrator password updated securely with bcrypt.\n";
