<?php

declare(strict_types=1);

header_remove('X-Powered-By');

/**
 * Local development router for the static frontend.
 *
 * Usage: php -S localhost:5173 -t frontend frontend/router.php
 *
 * Proxies /api requests to Laravel on 127.0.0.1:8000 so the browser only
 * talks to the same origin. Production uses nginx for the same role.
 */

$frontendRoot = __DIR__;
$backendUrl = 'http://127.0.0.1:8000';

function sendFrontendSecurityHeaders(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

function proxyApiRequest(string $requestUri, string $backendUrl): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $body = file_get_contents('php://input');
    $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $scheme = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? 'application/json');

    $requestHeaders = [
        'Accept: '.$accept,
        'X-Real-IP: '.$clientIp,
        'X-Forwarded-For: '.$clientIp,
        'X-Forwarded-Proto: '.$scheme,
    ];

    if ($contentType !== '') {
        $requestHeaders[] = 'Content-Type: '.$contentType;
    }

    $responseHeaders = [];
    $curl = curl_init($backendUrl.$requestUri);

    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => $requestHeaders,
        CURLOPT_HEADERFUNCTION => function ($curl, string $headerLine) use (&$responseHeaders): int {
            $parts = explode(':', $headerLine, 2);

            if (count($parts) === 2) {
                $name = trim($parts[0]);
                $value = trim($parts[1]);

                if (! in_array(strtolower($name), ['transfer-encoding', 'connection', 'content-length', 'x-powered-by'], true)) {
                    $responseHeaders[] = [$name, $value];
                }
            }

            return strlen($headerLine);
        },
    ]);

    if ($body !== '' && in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }

    $responseBody = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if (PHP_VERSION_ID < 80000) {
        curl_close($curl);
    }

    if ($responseBody === false) {
        http_response_code(502);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['message' => 'Cannot reach backend API.']);

        return;
    }

    http_response_code($status ?: 502);

    foreach ($responseHeaders as [$name, $value]) {
        header($name.': '.$value, false);
    }

    echo $responseBody;
}

$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = (string) (parse_url($requestUri, PHP_URL_PATH) ?: '/');

if ($path === '/api' || str_starts_with($path, '/api/')) {
    proxyApiRequest($requestUri, $backendUrl);

    return true;
}

if (str_contains($path, '..') || preg_match('#/\.#', $path) === 1) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not Found';

    return true;
}

$filePath = $path === '/' ? $frontendRoot.'/index.html' : $frontendRoot.$path;
$realRoot = realpath($frontendRoot);
$realFile = realpath($filePath);

if (
    $realRoot === false ||
    $realFile === false ||
    ! str_starts_with($realFile, $realRoot.DIRECTORY_SEPARATOR) ||
    ! is_file($realFile) ||
    strtolower(pathinfo($realFile, PATHINFO_EXTENSION)) === 'php'
) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not Found';

    return true;
}

sendFrontendSecurityHeaders();

$mimeTypes = [
    'html' => 'text/html; charset=UTF-8',
    'css' => 'text/css; charset=UTF-8',
    'js' => 'text/javascript; charset=UTF-8',
    'json' => 'application/json; charset=UTF-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'ico' => 'image/x-icon',
];

header('Content-Type: '.($mimeTypes[strtolower(pathinfo($realFile, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
header('Cache-Control: no-cache');
header('Content-Length: '.filesize($realFile));

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
    readfile($realFile);
}

return true;
