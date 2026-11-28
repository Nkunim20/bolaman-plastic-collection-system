<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class AuditService
{
    public static function log(
        ?int $userId,
        string $action,
        string $entityType,
        int|string|null $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? (PHP_SAPI === 'cli' ? 'CLI' : 'Unknown')), 0, 250);

        Database::execute(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $action,
                $entityType,
                $entityId !== null ? (string) $entityId : null,
                $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                $ip,
                $ua,
            ]
        );
    }

    public static function listLogs(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (!empty($filters['entity_type'])) {
            $where[] = 'a.entity_type = ?';
            $params[] = $filters['entity_type'];
        }
        if (!empty($filters['action'])) {
            $where[] = 'a.action LIKE ?';
            $params[] = '%' . $filters['action'] . '%';
        }
        if (!empty($filters['user_id'])) {
            $where[] = 'a.user_id = ?';
            $params[] = (int) $filters['user_id'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = 'DATE(a.timestamp) >= ?';
            $params[] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'DATE(a.timestamp) <= ?';
            $params[] = $filters['date_to'];
        }
        if (!empty($filters['ops_only'])) {
            $where[] = "a.entity_type IN ('collection_request','collection','delivery','delivery_item','plastic_rate','plastic_category','inventory_batch','transfer','transfer_receipt','collector','aggregator','operational_complaint','payment_dispute','incentive_programme','household_incentive','correction_request','user')";
        }

        $sql = 'SELECT a.*, u.full_name, u.email, r.role_name
                FROM audit_logs a
                LEFT JOIN users u ON u.user_id = a.user_id
                LEFT JOIN roles r ON r.role_id = u.role_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY a.audit_id DESC
                LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        return Database::fetchAll($sql, $params);
    }
}
