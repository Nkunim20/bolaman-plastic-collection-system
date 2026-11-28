<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

class Idempotency
{
    public static function generate(string $scope = 'form'): string
    {
        return $scope . '_' . bin2hex(random_bytes(16));
    }

    public static function field(string $scope = 'form'): string
    {
        return '<input type="hidden" name="_idempotency_token" value="' . e(self::generate($scope)) . '">';
    }

    /**
     * Atomically claims a submission token inside the database.
     * Throws RuntimeException if the same token was already processed (preventing duplicate submissions).
     */
    public static function claim(int $userId, string $scope, ?string $token): void
    {
        if ($token === null || trim($token) === '') {
            return; // Optional for CLI tests unless explicitly supplied
        }
        $token = mb_substr(trim($token), 0, 120);

        // Prune expired tokens lazily
        Database::execute('DELETE FROM idempotency_tokens WHERE expires_at < NOW()');

        $existing = Database::fetch('SELECT token_key FROM idempotency_tokens WHERE token_key = ?', [$token]);
        if ($existing) {
            throw new RuntimeException('Duplicate submission detected. This action has already been processed.');
        }

        try {
            Database::execute(
                'INSERT INTO idempotency_tokens (token_key, user_id, action_scope, expires_at)
                 VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 6 HOUR))',
                [$token, $userId, $scope]
            );
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new RuntimeException('Duplicate submission detected. This action has already been processed.');
            }
            throw $e;
        }
    }
}
