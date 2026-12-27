<?php
require_once __DIR__ . '/../../../app/cors.php';
$archiveStation = null;
analytics_api('download', $archiveStation);
require_method(['POST']);
require_once __DIR__ . '/utils.php';
header('Cache-Control: no-store');
set_time_limit(300);
$started = microtime(true);

if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    api_error(415, 'Expected application/json.');
}
$body = file_get_contents('php://input', false, null, 0, 4097);
if (strlen($body) > 4096) {
    api_error(413, 'Request too large.');
}
try {
    $request = download_request($body);
    $archiveStation = $request['file'] ?? 'sb';
} catch (InvalidArgumentException $error) {
    api_error(400, $error->getMessage());
}

require_once __DIR__ . '/../../../app/workload.php';
$exportSlot = try_slot('download', 2);
if (!$exportSlot) busy_response();

$email = $request['email'];
$domain = substr(strrchr($email, '@'), 1) . '.';
if (!checkdnsrr($domain, 'MX') && !checkdnsrr($domain, 'A')) {
    api_error(400, 'A valid email domain is required.');
}
if (isset($request['file'])) {
    downloadFile($request['file']);
} else {
    list($start, $end) = reading_range($request, EXPORT_DAYS);
    downloadHistory($start, $end);
}

// A logging failure must never append error text to the ZIP.
unset($request['email']);
try {
    logDownload(microtime(true) - $started, json_encode($request), $email);
} catch (Throwable $error) {
    log_failure($error);
}
