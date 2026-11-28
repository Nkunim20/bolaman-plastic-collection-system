<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

class Csrf
{
    private const SESSION_KEY = '_bolaman_csrf_token';

    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION[self::SESSION_KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $submitted): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION[self::SESSION_KEY])) {
            return false;
        }
        if (!is_string($submitted) || $submitted === '') {
            return false;
        }
        return hash_equals((string) $_SESSION[self::SESSION_KEY], $submitted);
    }

    public static function requireValid(?string $submitted): void
    {
        if (!self::verify($submitted)) {
            http_response_code(403);
            throw new RuntimeException('Invalid or expired security token (CSRF). Please refresh the page and try again.');
        }
    }
}
