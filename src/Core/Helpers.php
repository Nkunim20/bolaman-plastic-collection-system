<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Idempotency;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('format_money')) {
    function format_money(float|int|string|null $amount, string $currency = 'GHS'): string
    {
        $val = (float) ($amount ?? 0);
        return $currency . ' ' . number_format($val, 2);
    }
}

if (!function_exists('format_weight')) {
    function format_weight(float|int|string|null $weight, string $unit = 'kg'): string
    {
        $val = (float) ($weight ?? 0);
        return number_format($val, 2) . ' ' . $unit;
    }
}

if (!function_exists('format_datetime')) {
    function format_datetime(?string $dt): string
    {
        if (!$dt) {
            return '—';
        }
        $ts = strtotime($dt);
        return $ts ? date('d M Y, H:i', $ts) : $dt;
    }
}

if (!function_exists('format_date')) {
    function format_date(?string $d): string
    {
        if (!$d) {
            return '—';
        }
        $ts = strtotime($d);
        return $ts ? date('d M Y', $ts) : $d;
    }
}

if (!function_exists('status_badge')) {
    function status_badge(?string $status): string
    {
        $s = strtolower((string) ($status ?? 'unknown'));
        $label = ucwords(str_replace('_', ' ', $s));
        $class = match ($s) {
            'active', 'paid', 'received', 'finalized', 'delivered', 'approved', 'resolved', 'available', 'issued', 'success', 'completed' => 'badge-success',
            'pending', 'pending_review', 'pending_approval', 'pending_verification', 'assigned', 'accepted', 'scheduled', 'weighing', 'processing', 'open', 'draft', 'ready_for_transfer', 'ready_for_dispatch', 'under_review', 'expected' => 'badge-warning',
            'on_the_way', 'collected', 'dispatched', 'partially_received', 'partially_dispatched', 'busy' => 'badge-info',
            'disputed', 'failed', 'rejected', 'suspended', 'cancelled', 'deactivated', 'inactive', 'unavailable', 'expired', 'superseded', 'depleted', 'closed', 'dismissed' => 'badge-danger',
            default => 'badge-neutral',
        };
        return '<span class="badge ' . $class . '">' . e($label) . '</span>';
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('idempotency_field')) {
    function idempotency_field(string $scope = 'form'): string
    {
        return Idempotency::field($scope);
    }
}

if (!function_exists('app_base_path')) {
    /**
     * Detects subdirectory base path automatically (e.g. "/bolaman" under XAMPP Apache, "" under php -S).
     */
    function app_base_path(): string
    {
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server') {
            return '';
        }
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = str_replace('\\', '/', dirname($script));
        if (str_ends_with($dir, '/public')) {
            $dir = substr($dir, 0, -7);
        }
        $dir = rtrim($dir, '/');
        return ($dir === '' || $dir === '.') ? '' : $dir;
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        return app_base_path() . '/' . ltrim($path, '/');
    }
}

if (!function_exists('active_nav')) {
    function active_nav(string $prefix): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = app_base_path();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base)) ?: '/';
        }
        if (str_starts_with($uri, '/public/')) {
            $uri = substr($uri, 7) ?: '/';
        }
        if ($prefix === '/dashboard') {
            return $uri === '/dashboard' || $uri === '/' ? 'active' : '';
        }
        return str_starts_with($uri, $prefix) ? 'active' : '';
    }
}
