<?php

/**
 * MySQL-backed PHP session handler so sessions persist across stateless container instances.
 */
class HotelMsDbSessionHandler implements SessionHandlerInterface
{
    /** @var mysqli */
    private $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    public function open($savePath, $sessionName): bool
    {
        $sql = "CREATE TABLE IF NOT EXISTS `php_sessions` (
            `id` varchar(128) NOT NULL PRIMARY KEY,
            `data` mediumtext NOT NULL,
            `updated_at` int(10) unsigned NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        return (bool) mysqli_query($this->conn, $sql);
    }

    public function close(): bool
    {
        return true;
    }

    public function read($id): string
    {
        $stmt = mysqli_prepare($this->conn, "SELECT `data` FROM `php_sessions` WHERE `id` = ? LIMIT 1");
        if (!$stmt) {
            return '';
        }
        mysqli_stmt_bind_param($stmt, 's', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_bind_result($stmt, $data);
        $found = mysqli_stmt_fetch($stmt);
        mysqli_stmt_close($stmt);
        return ($found && is_string($data)) ? $data : '';
    }

    public function write($id, $data): bool
    {
        $now = time();
        $stmt = mysqli_prepare(
            $this->conn,
            "INSERT INTO `php_sessions` (`id`, `data`, `updated_at`) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE `data` = VALUES(`data`), `updated_at` = VALUES(`updated_at`)"
        );
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 'ssi', $id, $data, $now);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return (bool) $ok;
    }

    public function destroy($id): bool
    {
        $stmt = mysqli_prepare($this->conn, "DELETE FROM `php_sessions` WHERE `id` = ?");
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 's', $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return (bool) $ok;
    }

    public function gc($maxlifetime): int
    {
        $cutoff = time() - (int) $maxlifetime;
        $stmt = mysqli_prepare($this->conn, "DELETE FROM `php_sessions` WHERE `updated_at` < ?");
        if (!$stmt) {
            return 0;
        }
        mysqli_stmt_bind_param($stmt, 'i', $cutoff);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        return max(0, (int) $affected);
    }
}
