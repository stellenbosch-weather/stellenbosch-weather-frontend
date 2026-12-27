<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
umask(0077);
header_remove('X-Powered-By');
header("Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()");
header("Cache-Control: no-cache");
if (isset($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] === "on") {
    header("Strict-Transport-Security: max-age=86400");
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
header('Vary: Origin');

function api_error($status, $message) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => $message]);
    exit;
}

function log_failure(Throwable $error) {
    // Exception messages and traces may include connection details or user data.
    error_log(sprintf('%s (%s) in %s line %d', get_class($error), $error->getCode(),
        basename($error->getFile()), $error->getLine()));
}

set_exception_handler(function (Throwable $error) {
    log_failure($error);
    if (!headers_sent()) {
        header_remove('Content-Disposition');
        header_remove('Content-Length');
        api_error(500, 'Unable to complete request.');
    }
});

require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/analytics.php';
ini_set('error_log', runtime_file('log', 'php_errors.log'));
set_time_limit(10);
// Preserve stricter hosting limits.
$memory = trim(ini_get('memory_limit'));
if ($memory === '-1' || (preg_match('/^(\d+)([KMG]?)$/i', $memory, $parts)
    && $parts[1] * ['' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper($parts[2])] > 134217728)) {
    ini_set('memory_limit', '128M');
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin === 'https://weather.sun.ac.za' ||
    (PHP_SAPI === 'cli-server' && $origin === 'http://localhost:8082')) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: GET, HEAD, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, MCP-Protocol-Version, Mcp-Method, Mcp-Name');
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function require_method($methods) {
    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        header('Allow: ' . implode(', ', $methods) . ', OPTIONS');
        api_error(405, 'Method not allowed.');
    }
}
