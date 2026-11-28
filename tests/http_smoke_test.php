<?php
declare(strict_types=1);

/**
 * Live HTTP Smoke Test across all 7 user roles, dashboards, and RBAC protections.
 * Expects PHP built-in server running on http://127.0.0.1:8095
 */

$base = $argv[1] ?? 'http://127.0.0.1:8095';
$basePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
$passed = 0;
$failed = 0;

function httpReq(string $method, string $url, array $post = [], string &$cookieHeader = ''): array
{
    $headers = [];
    if ($cookieHeader !== '') {
        $headers[] = 'Cookie: ' . $cookieHeader;
    }
    $content = '';
    if ($method === 'POST') {
        $content = http_build_query($post);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }

    $ctx = stream_context_create([
        'http' => [
            'method'          => $method,
            'header'          => implode("\r\n", $headers),
            'content'         => $content,
            'follow_location' => 0,
            'ignore_errors'   => true,
            'timeout'         => 10,
        ],
    ]);

    $body = @file_get_contents($url, false, $ctx);
    $respHeaders = $http_response_header ?? [];
    $status = 0;
    $location = '';
    $cookies = [];
    if ($cookieHeader !== '') {
        foreach (explode('; ', $cookieHeader) as $part) {
            if (str_contains($part, '=')) {
                [$ck, $cv] = explode('=', $part, 2);
                $cookies[$ck] = $cv;
            }
        }
    }

    foreach ($respHeaders as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
            $status = (int) $m[1];
        } elseif (stripos($h, 'Location:') === 0) {
            $location = trim(substr($h, 9));
        } elseif (stripos($h, 'Set-Cookie:') === 0) {
            $raw = trim(substr($h, 11));
            $pair = explode(';', $raw, 2)[0];
            if (str_contains($pair, '=')) {
                [$ck, $cv] = explode('=', $pair, 2);
                $cookies[trim($ck)] = trim($cv);
            }
        }
    }

    $pairs = [];
    foreach ($cookies as $k => $v) {
        $pairs[] = "{$k}={$v}";
    }
    $cookieHeader = implode('; ', $pairs);

    return ['status' => $status, 'location' => $location, 'body' => (string) $body];
}

function extractCsrf(string $html): string
{
    return preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function check(bool $ok, string $label): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function loginAs(string $base, string $email): string
{
    global $basePath;
    $cookie = '';
    $loginPage = httpReq('GET', $base . '/login', [], $cookie);
    $csrf = extractCsrf($loginPage['body']);
    $res = httpReq('POST', $base . '/login', [
        '_csrf_token' => $csrf,
        'identity'    => $email,
        'password'    => 'Bolaman@2026',
    ], $cookie);
    check($res['status'] === 302 && $res['location'] === $basePath . '/dashboard', "Login redirect for {$email}");
    return $cookie;
}

echo "=== Bolaman Live HTTP Smoke Test ===\n";

$c = '';
$r = httpReq('GET', $base . '/login', [], $c);
check($r['status'] === 200 && str_contains($r['body'], 'Bolaman') && str_contains($r['body'], 'password-toggle-btn'), 'GET /login renders cleanly with show/hide password toggle');

$r = httpReq('GET', $base . '/register', [], $c);
check($r['status'] === 200 && str_contains($r['body'], 'Household Self-Registration') && substr_count($r['body'], 'password-toggle-btn') >= 2, 'GET /register renders cleanly with show/hide password toggles & strength meter');

$r = httpReq('GET', $base . '/assets/css/app.css', [], $c);
check($r['status'] === 200 && str_contains($r['body'], '--emerald-800'), 'Static CSS asset served');

$r = httpReq('GET', $base . '/guide/download', [], $c);
check($r['status'] === 200 && str_starts_with($r['body'], 'PK'), 'GET /guide/download serves valid downloadable .docx');

$roleRoutes = [
    'household@bolaman.com'  => ['/dashboard', '/household/requests', '/guidelines', '/household/incentives', '/household/complaints', '/profile', '/notifications'],
    'collector@bolaman.com'  => ['/dashboard', '/collector/assignments', '/collector/payments', '/pricing'],
    'aggregator@bolaman.com' => ['/dashboard', '/aggregation/deliveries', '/inventory', '/pricing', '/reports'],
    'plant@bolaman.com'      => ['/dashboard', '/plant/transfers', '/transfers/1/confirmation'],
    'finance@bolaman.com'    => ['/dashboard', '/finance/payments', '/payments/1', '/pricing', '/reports'],
    'ops@bolaman.com'        => ['/dashboard', '/ops/requests', '/ops/facilities', '/ops/disputes', '/ops/incentives', '/pricing', '/users', '/admin/settings', '/admin/audit-logs', '/reports'],
    'admin@bolaman.com'      => ['/dashboard', '/users', '/admin/settings', '/admin/audit-logs', '/admin/backups', '/reports'],
];

foreach ($roleRoutes as $email => $routes) {
    $cookie = loginAs($base, $email);
    foreach ($routes as $path) {
        $resp = httpReq('GET', $base . $path, [], $cookie);
        $clean = $resp['status'] === 200
            && !str_contains($resp['body'], 'Fatal error')
            && !str_contains($resp['body'], 'Warning:')
            && !str_contains($resp['body'], 'Undefined ');
        check($clean, "{$email} GET {$path} -> HTTP {$resp['status']}");
    }
}

// Verify HTTP 403 RBAC enforcement on web routes
$hhCookie = loginAs($base, 'household@bolaman.com');
$deny1 = httpReq('GET', $base . '/users', [], $hhCookie);
check($deny1['status'] === 403, 'RBAC HTTP 403: Household blocked from /users');

$deny2 = httpReq('GET', $base . '/requests/2', [], $hhCookie); // Request #2 belongs to household2!
check($deny2['status'] === 403, 'RBAC HTTP 403: Household #1 blocked from viewing Household #2 request (/requests/2)');

$opsCookie = loginAs($base, 'ops@bolaman.com');
$deny3 = httpReq('GET', $base . '/admin/backups', [], $opsCookie);
check($deny3['status'] === 403, 'RBAC HTTP 403: Head of Operations blocked from Admin-only /admin/backups');

echo "\n=== HTTP SMOKE SUMMARY: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
