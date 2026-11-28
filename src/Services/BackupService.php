<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AccessDeniedException;
use App\Core\Database;
use RuntimeException;

class BackupService
{
    /**
     * Generates a complete SQL dump of the Bolaman database using PDO (portable across XAMPP/AMPPS/MySQL/MariaDB).
     */
    public static function createSqlBackup(array $actor, string $notes = ''): array
    {
        if ($actor['role_name'] !== 'admin') {
            throw new AccessDeniedException('Only a System Administrator can create database backups.');
        }

        $appCfg = require dirname(__DIR__, 2) . '/config/app.php';
        $backupDir = $appCfg['backup_path'];
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0750, true);
        }

        $filename = 'bolaman_backup_' . date('Ymd_His') . '.sql';
        $fullPath = $backupDir . DIRECTORY_SEPARATOR . $filename;

        $pdo = Database::pdo();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

        $fh = fopen($fullPath, 'wb');
        if ($fh === false) {
            throw new RuntimeException('Unable to open backup file for writing.');
        }

        fwrite($fh, "-- Bolaman Plastic Collection Management System SQL Backup\n");
        fwrite($fh, "-- Generated: " . date('Y-m-d H:i:s T') . "\n");
        fwrite($fh, "-- Created by: {$actor['full_name']} ({$actor['email']})\n\n");
        fwrite($fh, "SET FOREIGN_KEY_CHECKS = 0;\nSET NAMES utf8mb4;\n\n");

        foreach ($tables as $table) {
            $createRow = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(\PDO::FETCH_ASSOC);
            $createSql = $createRow['Create Table'] ?? '';
            fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n{$createSql};\n\n");

            $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(\PDO::FETCH_ASSOC);
            if (!empty($rows)) {
                $cols = array_map(static fn($c) => "`{$c}`", array_keys($rows[0]));
                $colSql = implode(', ', $cols);
                foreach ($rows as $row) {
                    $vals = array_map(static function ($v) use ($pdo) {
                        return $v === null ? 'NULL' : $pdo->quote((string) $v);
                    }, array_values($row));
                    fwrite($fh, "INSERT INTO `{$table}` ({$colSql}) VALUES (" . implode(', ', $vals) . ");\n");
                }
                fwrite($fh, "\n");
            }
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($fh);

        $size = (int) filesize($fullPath);

        Database::execute(
            'INSERT INTO backup_logs (filename, file_size_bytes, backup_type, status, created_by, notes)
             VALUES (?, ?, "sql_dump", "success", ?, ?)',
            [$filename, $size, (int) $actor['user_id'], trim($notes) ?: 'Manual Admin SQL backup']
        );
        $backupId = Database::lastInsertId();

        AuditService::log((int) $actor['user_id'], 'database_backup_created', 'backup', $backupId, null, [
            'filename'        => $filename,
            'file_size_bytes' => $size,
        ]);

        return ['backup_id' => $backupId, 'filename' => $filename, 'size' => $size];
    }

    public static function listBackups(): array
    {
        return Database::fetchAll(
            'SELECT b.*, u.full_name AS created_by_name
             FROM backup_logs b
             LEFT JOIN users u ON u.user_id = b.created_by
             ORDER BY b.backup_id DESC LIMIT 30'
        );
    }
}
