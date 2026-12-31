<?php
// ============================================================
// Campus Copilot — includes/db_session.php
// MySQL-backed PHP Session Handler for serverless hosting
// (Vercel). Automatically activated when VERCEL=1 or
// DB_SESSIONS=1 so logins persist across serverless requests.
// ============================================================

class DbSessionHandler implements SessionHandlerInterface
{
    private $pdo;
    private $ready = false;

    public function open($path, $name): bool
    {
        try {
            $this->pdo = db();
            if (!$this->ready) {
                $this->pdo->exec(
                    "CREATE TABLE IF NOT EXISTS php_sessions (
                        id VARCHAR(128) NOT NULL PRIMARY KEY,
                        data MEDIUMTEXT NOT NULL,
                        updated_at INT UNSIGNED NOT NULL,
                        INDEX idx_php_sessions_updated (updated_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
                $this->ready = true;
            }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function close(): bool
    {
        return true;
    }

    #[\ReturnTypeWillChange]
    public function read($id)
    {
        if (!$this->pdo) return '';
        try {
            $st = $this->pdo->prepare("SELECT data FROM php_sessions WHERE id = ? LIMIT 1");
            $st->execute([$id]);
            $row = $st->fetchColumn();
            return $row !== false ? (string) $row : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    public function write($id, $data): bool
    {
        if (!$this->pdo) return false;
        try {
            $st = $this->pdo->prepare(
                "INSERT INTO php_sessions (id, data, updated_at) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)"
            );
            return $st->execute([$id, $data, time()]);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function destroy($id): bool
    {
        if (!$this->pdo) return true;
        try {
            $st = $this->pdo->prepare("DELETE FROM php_sessions WHERE id = ?");
            return $st->execute([$id]);
        } catch (Throwable $e) {
            return false;
        }
    }

    #[\ReturnTypeWillChange]
    public function gc($max_lifetime)
    {
        if (!$this->pdo) return 0;
        try {
            $st = $this->pdo->prepare("DELETE FROM php_sessions WHERE updated_at < ?");
            $st->execute([time() - (int) $max_lifetime]);
            return $st->rowCount();
        } catch (Throwable $e) {
            return 0;
        }
    }
}

function register_db_session_handler_if_needed()
{
    static $registered = false;
    if ($registered) return;
    $useDb = getenv('VERCEL') !== false || getenv('DB_SESSIONS') === '1';
    if ($useDb && session_status() !== PHP_SESSION_ACTIVE) {
        try {
            // Verify DB connection before switching session storage so pages never crash on open()
            db();
            session_set_save_handler(new DbSessionHandler(), true);
            $registered = true;
        } catch (Throwable $e) {
            error_log('[CampusCopilot] DB session handler fallback to files: ' . $e->getMessage());
        }
    }
}
