<?php
declare(strict_types=1);

namespace App\Core;

class Response
{
    public static function render(string $view, array $data = [], string $layout = 'layouts/app'): void
    {
        $viewsDir = dirname(__DIR__) . '/Views/';
        $viewFile = $viewsDir . ltrim($view, '/') . '.php';
        if (!is_file($viewFile)) {
            http_response_code(500);
            echo 'View not found: ' . e($view);
            return;
        }

        $currentUser = null;
        $unreadNotifications = 0;
        $currency = 'GHS';
        try {
            $currentUser = Auth::user();
            if ($currentUser) {
                $unreadNotifications = (int) Database::fetchColumn(
                    'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0',
                    [$currentUser['user_id']]
                );
            }
            $currency = (string) Database::getSetting('default_currency', 'GHS');
        } catch (\Throwable) {
            // Allow graceful error-page rendering even if DB is temporarily offline
        }

        $flashes = Auth::consumeFlashes();
        $data['currentUser'] = $currentUser;
        $data['flashes'] = $flashes;
        $data['unreadNotifications'] = $unreadNotifications;
        $data['appConfig'] = require dirname(__DIR__, 2) . '/config/app.php';
        $data['currency'] = $currency;

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        if ($layout === '') {
            echo self::rewriteBaseUrls($content);
            return;
        }

        $layoutFile = $viewsDir . ltrim($layout, '/') . '.php';
        if (!is_file($layoutFile)) {
            echo self::rewriteBaseUrls($content);
            return;
        }

        ob_start();
        require $layoutFile;
        echo self::rewriteBaseUrls((string) ob_get_clean());
    }

    private static function rewriteBaseUrls(string $html): string
    {
        $base = app_base_path();
        if ($base === '') {
            return $html;
        }
        // Prefix root-relative href, action, src, and return_to values when hosted in a subdirectory (e.g. /bolaman)
        $escapedBase = preg_quote($base, '#');
        $html = (string) preg_replace(
            '#\b(href|action|src)=("|\')/(?!' . ltrim($escapedBase, '/') . '(?:/|"|\')|/)([^"\']*)\2#i',
            '$1=$2' . $base . '/$3$2',
            $html
        );
        return $html;
    }

    public static function redirect(string $path): never
    {
        $base = app_base_path();
        if ($base !== '' && str_starts_with($path, '/') && !str_starts_with($path, $base . '/') && $path !== $base) {
            $path = $base . $path;
        }
        header('Location: ' . $path);
        exit;
    }

    public static function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function csv(string $filename, array $headers, array $rows): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"');
        $out = fopen('php://output', 'w');
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    public static function forbidden(string $message = 'You do not have permission to access this resource.'): void
    {
        http_response_code(403);
        self::render('partials/error', [
            'pageTitle' => '403 Access Denied',
            'code'      => 403,
            'message'   => $message,
        ], Auth::check() ? 'layouts/app' : 'layouts/auth');
    }

    public static function notFound(string $message = 'The requested page or record could not be found.'): void
    {
        http_response_code(404);
        self::render('partials/error', [
            'pageTitle' => '404 Not Found',
            'code'      => 404,
            'message'   => $message,
        ], Auth::check() ? 'layouts/app' : 'layouts/auth');
    }
}
