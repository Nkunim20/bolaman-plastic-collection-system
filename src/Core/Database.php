<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

class Database
{
    private static ?PDO $pdo = null;
    private static array $config = [];

    public static function configure(array $config): void
    {
        self::$config = $config;
        self::$pdo = null;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        if (empty(self::$config)) {
            self::$config = require dirname(__DIR__, 2) . '/config/database.php';
        }

        $cfg = self::$config;
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['database'],
            $cfg['charset'] ?? 'utf8mb4'
        );

        try {
            self::$pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'",
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }

        return self::$pdo;
    }

    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function fetchColumn(string $sql, array $params = []): mixed
    {
        return self::query($sql, $params)->fetchColumn();
    }

    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    public static function lastInsertId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    /**
     * Execute a callback inside an ACID transaction with automatic rollback.
     * Supports nested calls safely via inTransaction() detection.
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $started = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $started = true;
        }

        try {
            $result = $callback($pdo);
            if ($started && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function generateReference(string $prefix): string
    {
        $date = date('Ymd');
        $rand = strtoupper(bin2hex(random_bytes(3)));
        return sprintf('%s-%s-%s', $prefix, $date, $rand);
    }

    public static function getSetting(string $key, mixed $default = null): mixed
    {
        $row = self::fetch('SELECT setting_value, setting_type FROM system_settings WHERE setting_key = ?', [$key]);
        if (!$row) {
            return $default;
        }
        return match ($row['setting_type']) {
            'bool'    => in_array(strtolower((string) $row['setting_value']), ['1', 'true', 'yes', 'on'], true),
            'int'     => (int) $row['setting_value'],
            'decimal' => (float) $row['setting_value'],
            'json'    => json_decode((string) $row['setting_value'], true) ?? $default,
            default   => (string) $row['setting_value'],
        };
    }

    public static function getAllSettings(): array
    {
        $rows = self::fetchAll('SELECT * FROM system_settings ORDER BY category, setting_key');
        $out = [];
        foreach ($rows as $row) {
            $out[$row['setting_key']] = $row;
        }
        return $out;
    }
}
