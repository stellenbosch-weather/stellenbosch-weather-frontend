<?php
require_once __DIR__ . '/paths.php';
require_once __DIR__ . '/stations.php';

// Only the cron worker reads the secret or contacts Google.
function analytics_enabled() {
    if (in_array($_SERVER['REQUEST_METHOD'], ['HEAD', 'OPTIONS'], true) ||
        ($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1' ||
        ($_SERVER['HTTP_X_WEATHER_MONITOR'] ?? '') === '1') return false;
    try {
        $path = runtime_file('run', 'ga4.secret');
        return is_file($path) && (fileperms($path) & 0077) === 0 && filesize($path) > 0;
    } catch (Throwable $ignored) {
        return false;
    }
}

function analytics_site_request() {
    return ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' ||
        ($_SERVER['HTTP_ORIGIN'] ?? '') === 'https://weather.sun.ac.za' ||
        strpos($_SERVER['HTTP_REFERER'] ?? '', 'https://weather.sun.ac.za/') === 0;
}

function analytics_enqueue($name, $params, $failed = false) {
    $code = http_response_code();
    $status = $failed ? 'error' : 'success';
    if ($code === 204) $status = 'no_data';
    elseif ($code === 429) $status = 'rate_limited';
    elseif ($code >= 500) $status = 'server_error';
    elseif ($code >= 400) $status = 'client_error';
    $params['request_status'] = $status;
    $params['duration_ms'] = max(0, (int)round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000));
    $record = ['timestamp_micros' => (int)(microtime(true) * 1000000), 'name' => $name, 'params' => $params];
    $stream = @fopen(runtime_file('run', 'ga4.ndjson'), 'ab');
    if (!$stream) return;
    try {
        // Drop on contention or backlog. Never wait for the worker or fill the disk.
        if (!flock($stream, LOCK_EX | LOCK_NB)) return;
        $line = json_encode($record, JSON_THROW_ON_ERROR) . "\n";
        if (fstat($stream)['size'] + strlen($line) <= 131072) fwrite($stream, $line);
    } finally {
        fclose($stream);
    }
}

// Never copy a request, arbitrary field name, search string, date or error into the queue.
function analytics_dimensions($operation, $station, $input, $failed = false) {
    $params = [];
    $catalogue = array_column(station_catalogue(), null, 'id');
    if (!is_string($station) || !isset($catalogue[$station])) return $params;
    $params['station_id'] = $station;
    if (in_array($operation, ['analysis', 'get_weather_analysis'], true)) {
        $fields = [$input['field'] ?? null];
        $metric = $input['metric'] ?? 'observed';
        if (in_array($metric, ['observed', 'solar_energy', 'growing_degree_days'], true)) {
            $params['analysis_type'] = $metric;
        }
        $params['period_count'] = isset($input['compare_start']) ? 2 : 1;
    } elseif (in_array($operation, ['history', 'summary', 'get_weather_history', 'get_weather_summary'], true)) {
        $fields = $input['fields'] ?? [];
        if (is_string($fields)) $fields = explode(',', $fields, 7);
        if (in_array($operation, ['summary', 'get_weather_summary'], true)) {
            $interval = $input['interval'] ?? 'daily';
            if (in_array($interval, ['minute', 'hourly', 'daily', 'monthly', 'yearly'], true)) {
                $params['aggregation'] = $interval;
            }
        }
    } else {
        return $params;
    }
    // Interpret only validated bounds. MCP also supports offset timestamps.
    if (!$failed && http_response_code() === 200 && isset($input['start'], $input['end'])) {
        if (in_array($operation, ['analysis', 'get_weather_analysis'], true)) {
            $seconds = strtotime($input['end']) - strtotime($input['start']) + 86400;
        } elseif (in_array($operation, ['get_weather_summary', 'get_weather_history'], true)) {
            $seconds = mcp_bound($input['end'], true) - mcp_bound($input['start'], false);
        } else {
            $seconds = (int)$input['end'] - (int)$input['start'];
        }
        foreach (['day' => 1, 'week' => 7, 'month' => 31, 'year' => 366] as $label => $days) {
            if ($seconds <= $days * 86400) {
                $params['history_range'] = $label;
                break;
            }
        }
    }
    if (is_array($fields) && count($fields) <= 6 && $fields) {
        foreach ($fields as $field) {
            if (!is_string($field) || !isset($catalogue[$station]['fields'][$field])) return $params;
        }
        $params['measurement'] = count($fields) === 1 ? $field : 'multiple';
    }
    return $params;
}

function analytics_api($operation, &$archive = null) {
    if (!analytics_enabled()) return;
    $site = analytics_site_request();
    if ($site && in_array($operation, ['current', 'forecast', 'moon', 'earth', 'stations'], true)) return;
    register_shutdown_function(function () use ($operation, $site, &$archive) {
        try {
            $params = ['access_channel' => 'api', 'operation' => $operation,
                'request_source' => $site ? 'website' : 'external'];
            $station = null;
            if (in_array($operation, ['current', 'history', 'summary', 'analysis'], true)) {
                $station = $_GET['station'] ?? ($operation === 'analysis' ? null : 'sb');
            }
            if ($operation === 'analysis' && in_array($_GET['format'] ?? 'json', ['csv', 'json'], true)) {
                $params['export_format'] = $_GET['format'] ?? 'json';
            }
            if ($operation === 'download') {
                $station = $archive === 'sb20102020' ? 'sb' : $archive;
                $params['export_format'] = 'zip';
            }
            $params += analytics_dimensions($operation, $station, $_GET);
            analytics_enqueue('weather_api_request', $params);
        } catch (Throwable $ignored) {
            // Analytics must not change the response, including streamed files.
        }
    });
}

function analytics_mcp($metric, $args, $failed) {
    if (!analytics_enabled() || in_array($metric, ['notification', 'ping'], true)) return;
    try {
        $discovery = in_array($metric, ['initialize', 'server/discover', 'tools/list'], true);
        $params = ['access_channel' => 'mcp', 'operation' => $metric];
        if ($metric === 'invalid') {
            analytics_enqueue('weather_mcp_error', $params, true);
        } elseif ($discovery) {
            analytics_enqueue('weather_mcp_discovery', $params, $failed);
        } else {
            // mcp_dispatch assigns a tool label only after matching the server registry.
            $station = $metric === 'get_current_weather' ? 'sb' : ($args['station_id'] ?? null);
            $params += analytics_dimensions($metric, $station, $args, $failed);
            analytics_enqueue('weather_mcp_tool', $params, $failed);
        }
    } catch (Throwable $ignored) {
        // Existing local counters remain independent of GA.
    }
}
