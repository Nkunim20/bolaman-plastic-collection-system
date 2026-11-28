<?php
declare(strict_types=1);

namespace App\Core;

class Auth
{
    private static ?array $cachedUser = null;

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
            return;
        }
        $cfg = require dirname(__DIR__, 2) . '/config/app.php';
        session_name($cfg['session_name'] ?? 'BOLAMAN_PCMS_SESS');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        session_set_cookie_params([
            'lifetime' => (int) ($cfg['session_lifetime'] ?? 7200),
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
        session_start();
    }

    public static function attempt(string $identity, string $password): array
    {
        $identity = trim($identity);
        $user = Database::fetch(
            'SELECT u.*, r.role_name, r.display_name AS role_display_name
             FROM users u
             INNER JOIN roles r ON r.role_id = u.role_id
             WHERE u.email = ? OR u.username = ?
             LIMIT 1',
            [$identity, $identity]
        );

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'Invalid email/username or password.'];
        }

        if ($user['account_status'] !== 'active') {
            $statusMsg = match ($user['account_status']) {
                'pending_verification' => 'Your account is pending verification by Bolaman operations.',
                'suspended'            => 'Your account has been suspended. Please contact Bolaman administration.',
                'deactivated'          => 'This account has been deactivated.',
                default                => 'This account is not active.',
            };
            return ['ok' => false, 'error' => $statusMsg];
        }

        self::loginUser($user);
        Database::execute('UPDATE users SET last_login_at = NOW() WHERE user_id = ?', [$user['user_id']]);
        return ['ok' => true, 'user' => self::user()];
    }

    public static function loginUser(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['bolaman_user_id'] = (int) $user['user_id'];
            $_SESSION['bolaman_logged_in_at'] = time();
        }
        self::$cachedUser = self::loadFullUser((int) $user['user_id']);
    }

    public static function setTestUser(?int $userId): void
    {
        self::$cachedUser = $userId ? self::loadFullUser($userId) : null;
    }

    public static function logout(): void
    {
        self::$cachedUser = null;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
            }
            session_destroy();
        }
    }

    public static function user(): ?array
    {
        if (self::$cachedUser !== null) {
            return self::$cachedUser;
        }
        $userId = $_SESSION['bolaman_user_id'] ?? null;
        if (!$userId) {
            return null;
        }
        $user = self::loadFullUser((int) $userId);
        // Re-validate account_status on every request so deactivated/suspended accounts lose access immediately
        if (!$user || $user['account_status'] !== 'active') {
            self::logout();
            return null;
        }
        self::$cachedUser = $user;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['user_id'] : null;
    }

    public static function role(): ?string
    {
        $u = self::user();
        return $u ? (string) $u['role_name'] : null;
    }

    public static function loadFullUser(int $userId): ?array
    {
        $user = Database::fetch(
            'SELECT u.user_id, u.full_name, u.email, u.username, u.phone, u.role_id, u.account_status,
                    u.created_at, u.last_login_at, r.role_name, r.display_name AS role_display_name
             FROM users u
             INNER JOIN roles r ON r.role_id = u.role_id
             WHERE u.user_id = ?
             LIMIT 1',
            [$userId]
        );
        if (!$user) {
            return null;
        }

        // Attach role-specific profile IDs
        $user['household_id'] = null;
        $user['collector_id'] = null;
        $user['aggregator_id'] = null;
        $user['recycling_plant_id'] = null;

        switch ($user['role_name']) {
            case 'household':
                $user['household_id'] = Database::fetchColumn('SELECT household_id FROM households WHERE user_id = ?', [$userId]) ?: null;
                break;
            case 'collector':
                $user['collector_id'] = Database::fetchColumn('SELECT collector_id FROM collectors WHERE user_id = ?', [$userId]) ?: null;
                break;
            case 'aggregator':
                $user['aggregator_id'] = Database::fetchColumn('SELECT aggregator_id FROM aggregators WHERE user_id = ?', [$userId]) ?: null;
                break;
            case 'recycling_plant':
                $user['recycling_plant_id'] = Database::fetchColumn('SELECT recycling_plant_id FROM recycling_plants WHERE user_id = ?', [$userId]) ?: null;
                break;
        }

        // Load DB role permissions
        $perms = Database::fetchAll(
            'SELECT p.permission_key
             FROM role_permissions rp
             INNER JOIN permissions p ON p.permission_id = rp.permission_id
             WHERE rp.role_id = ?',
            [$user['role_id']]
        );
        $user['permissions'] = array_column($perms, 'permission_key');
        return $user;
    }

    public static function flash(string $type, string $message): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_bolaman_flashes'][] = ['type' => $type, 'message' => $message];
        }
    }

    public static function consumeFlashes(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }
        $flashes = $_SESSION['_bolaman_flashes'] ?? [];
        unset($_SESSION['_bolaman_flashes']);
        return $flashes;
    }
}
