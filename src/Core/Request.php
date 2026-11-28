<?php
declare(strict_types=1);

namespace App\Core;

class Request
{
    public string $method;
    public string $path;
    public array $query;
    public array $post;

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $base = app_base_path();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }
        if (str_starts_with($path, '/public/')) {
            $path = substr($path, 7) ?: '/';
        } elseif ($path === '/public') {
            $path = '/';
        }
        $this->path = rtrim($path, '/') ?: '/';
        $this->query = $_GET ?? [];
        $this->post = $_POST ?? [];
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->post)) {
            $val = $this->post[$key];
            return is_string($val) ? trim($val) : $val;
        }
        if (array_key_exists($key, $this->query)) {
            $val = $this->query[$key];
            return is_string($val) ? trim($val) : $val;
        }
        return $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        if (!array_key_exists($key, $this->query)) {
            return $default;
        }
        $val = $this->query[$key];
        return is_string($val) ? trim($val) : $val;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        if (!array_key_exists($key, $this->post)) {
            return $default;
        }
        $val = $this->post[$key];
        return is_string($val) ? trim($val) : $val;
    }

    public function int(string $key, int $default = 0): int
    {
        $val = $this->input($key);
        return is_numeric($val) ? (int) $val : $default;
    }

    public function float(string $key, float $default = 0.0): float
    {
        $val = $this->input($key);
        return is_numeric($val) ? (float) $val : $default;
    }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function userAgent(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI'), 0, 250);
    }
}
