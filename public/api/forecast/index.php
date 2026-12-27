<?php

require_once __DIR__ . '/../../../app/cors.php';
analytics_api('forecast');
require_method(['GET', 'HEAD']);
header('Content-Type: application/json');

$cache_file = runtime_file('cache', 'met-no-stellenbosch-forecast.json');

require_once __DIR__ . '/../../../app/workload.php';
$source = refresh_cache($cache_file, function () use ($cache_file) {
    if (!is_file($cache_file)) return false;
    $data = json_decode(file_get_contents($cache_file), true);
    return isset($data['expires']) && time() < strtotime($data['expires'])
        && is_array($data['properties']['timeseries'] ?? null);
}, function () use ($cache_file) {
    // Cache is stale or doesn't exist, fetch new data
    $url = 'https://api.met.no/weatherapi/locationforecast/2.0/complete';
    $opts = [
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'follow_location' => 0,
            'header' => [
                'User-Agent: weather.sun.ac.za',
                'Accept: application/json'
            ]
        ]
    ];

    $context = stream_context_create($opts);

    // Stellenbosch coordinates
    $lat = -33.9321;
    $lon = 18.8602;

    $response = @file_get_contents("$url?lat=$lat&lon=$lon", false, $context, 0, 2097153);

    if ($response !== false && strlen($response) <= 2097152) {
        // Parse headers
        $headers = [];
        foreach ($http_response_header as $header) {
            if (strpos($header, ':') !== false) {
                list($key, $value) = explode(':', $header, 2);
                $headers[strtolower(trim($key))] = trim($value);
            }
        }

        // Decode JSON response
        $data = json_decode($response, true);
        if (!is_array($data['properties']['timeseries'] ?? null)) {
            throw new RuntimeException('Invalid forecast response.');
        }

        // Add header info if available
        if (isset($headers['expires'])) {
            $data['expires'] = $headers['expires'];
        }
        if (isset($headers['last-modified'])) {
            $data['last_modified'] = $headers['last-modified'];
        }

        // Re-encode and cache the response
        $json_response = json_encode($data);
        publish_cache($cache_file, $json_response);

    } else {
        throw new RuntimeException('Forecast unavailable.');
    }
});
$data = json_decode(file_get_contents($cache_file), true);
if (!is_array($data['properties']['timeseries'] ?? null)) {
    api_error(502, 'Forecast unavailable.');
}
$data['data_source'] = $source;
echo json_encode($data, JSON_THROW_ON_ERROR);
