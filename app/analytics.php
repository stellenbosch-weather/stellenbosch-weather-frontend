<?php
require_once __DIR__ . '/metrics.php';
require_once __DIR__ . '/stations.php';

// Only the cron worker reads the secret or contacts Google.
function analytics_excluded() {
    return in_array($_SERVER['REQUEST_METHOD'], ['HEAD', 'OPTIONS'], true) ||
        ($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1' ||
        ($_SERVER['HTTP_X_WEATHER_MONITOR'] ?? '') === '1';
}

function analytics_enabled() {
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

function analytics_enqueue($name, $params) {
    $record = ['timestamp_micros' => (int)(microtime(true) * 1000000), 'name' => $name, 'params' => $params];
    $stream = @fopen(runtime_file('run', 'ga4.ndjson'), 'ab');
    if (!$stream) return false;
    try {
        // Drop on contention or backlog. Never wait for the worker or fill the disk.
        if (!flock($stream, LOCK_EX | LOCK_NB)) return false;
        $line = json_encode($record, JSON_THROW_ON_ERROR) . "\n";
        return fstat($stream)['size'] + strlen($line) <= 131072 && fwrite($stream, $line) === strlen($line);
    } finally {
        fclose($stream);
    }
}

// Never copy a request, arbitrary field name, search string, date or error into the queue.
function analytics_dimensions($operation, $station, $input, $catalogue, $failed) {
    $params = [];
    if ($station === null) return $params;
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

// Record one outcome at the public boundary, never in shared weather queries.
function analytics_record($event, $params, $station, $input, $failed = false) {
    $outcome = request_outcome(http_response_code(), $failed);
    $ms = max(0, (int)round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000));
    $catalogue = is_string($station) ? array_column(station_catalogue(), null, 'id') : [];
    if (!is_string($station) || !isset($catalogue[$station])) {
        $station = null;
    }
    $queue = 'excluded';
    if ($event !== null && !analytics_excluded()) {
        $queue = 'disabled';
        if (analytics_enabled()) {
            $queue = 'dropped';
            try {
                $params['request_status'] = $outcome;
                $params['duration_ms'] = $ms;
                $params += analytics_dimensions($params['operation'], $station, $input, $catalogue, $failed);
                if (analytics_enqueue($event, $params)) $queue = 'queued';
            } catch (Throwable $ignored) {
                // A GA4 failure must still be visible in local totals.
            }
        }
    }
    try {
        record_metrics($params['access_channel'], $params['operation'], $station, $outcome, $ms, $queue);
    } catch (Throwable $ignored) {
        // Never change API responses or append diagnostics to downloads.
    }
}

function analytics_api($operation, &$archive = null) {
    register_shutdown_function(function () use ($operation, &$archive) {
        $site = analytics_site_request();
        $poll = $site && in_array($operation, ['current', 'forecast', 'moon', 'earth', 'stations'], true);
        $event = $poll || $operation === 'health' ? null : 'weather_api_request';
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
        analytics_record($event, $params, $station, $_GET);
    });
}

function analytics_mcp($metric, $args, $failed) {
    $params = ['access_channel' => 'mcp', 'operation' => $metric];
    $station = null;
    if (in_array($metric, ['notification', 'ping'], true)) {
        $event = null;
    } elseif ($metric === 'invalid') {
        $event = 'weather_mcp_error';
    } elseif (in_array($metric, ['initialize', 'server/discover', 'tools/list'], true)) {
        $event = 'weather_mcp_discovery';
    } else {
        // mcp_dispatch only assigns names from the tool registry.
        $event = 'weather_mcp_tool';
        $station = $metric === 'get_current_weather' ? 'sb' : ($args['station_id'] ?? null);
    }
    analytics_record($event, $params, $station, $args, $failed);
}
