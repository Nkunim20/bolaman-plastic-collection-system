<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

class NotificationService
{
    public static function notify(
        int $userId,
        string $title,
        string $message,
        string $type = 'info',
        ?string $entityType = null,
        ?int $entityId = null
    ): void {
        Database::execute(
            'INSERT INTO notifications (user_id, title, message, notification_type, entity_type, entity_id)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $title, $message, $type, $entityType, $entityId]
        );
    }

    public static function notifyRole(
        string $roleName,
        string $title,
        string $message,
        string $type = 'info',
        ?string $entityType = null,
        ?int $entityId = null
    ): void {
        $users = Database::fetchAll(
            'SELECT u.user_id
             FROM users u
             INNER JOIN roles r ON r.role_id = u.role_id
             WHERE r.role_name = ? AND u.account_status = "active"',
            [$roleName]
        );
        foreach ($users as $u) {
            self::notify((int) $u['user_id'], $title, $message, $type, $entityType, $entityId);
        }
    }

    public static function forUser(int $userId, int $limit = 40): array
    {
        return Database::fetchAll(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT ' . (int) $limit,
            [$userId]
        );
    }

    public static function markRead(int $userId, int $notificationId): void
    {
        Database::execute(
            'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?',
            [$notificationId, $userId]
        );
    }

    public static function markAllRead(int $userId): void
    {
        Database::execute('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$userId]);
    }
}
