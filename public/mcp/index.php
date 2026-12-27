<?php
// Reject untrusted browser origins before the shared OPTIONS handler runs.
$origin = $_SERVER['HTTP_ORIGIN'] ?? null;
if ($origin !== null && $origin !== 'https://weather.sun.ac.za' &&
    !(PHP_SAPI === 'cli-server' && $origin === 'http://localhost:8082')) {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../../app/cors.php';
require_once __DIR__ . '/../../app/mcp.php';
date_default_timezone_set('Africa/Johannesburg');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
$started = microtime(true);
$metric = 'invalid';
$id = null;
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST, OPTIONS');
        $reply = rpc_error(null, -32600, 'Use Streamable HTTP POST.', 405);
    } elseif (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        $reply = rpc_error(null, -32600, 'Expected application/json.', 415);
    } elseif (strlen($body = file_get_contents('php://input', false, null, 0, 16385)) > 16384) {
        $reply = rpc_error(null, -32600, 'Maximum request size is 16 KiB.', 413);
    } else {
        $request = json_decode($body, false, 24);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $reply = rpc_error(null, -32700, 'Parse error.', 400);
        } else {
            if (is_string($request->id ?? null) || is_int($request->id ?? null)) $id = $request->id;
            check_read_rate();
            $reply = mcp_dispatch($request, $metric);
        }
    }
} catch (ObservationError $e) {
    $reply = rpc_error($id, -32000, $e->getMessage(), $e->getCode());
} catch (Throwable $e) {
    log_failure($e);
    $reply = rpc_error($id, -32603, 'Weather service unavailable. Retry later.', 500);
}
if ($reply !== null) echo json_encode($reply, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$failed = isset($reply['error']) || !empty($reply['result']->isError);
analytics_mcp($metric, (array)($request->params->arguments ?? []), $failed);
try {
    mcp_metric($metric, $failed, microtime(true) - $started);
} catch (Throwable $e) {
    log_failure($e);
}
