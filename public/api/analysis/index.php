<?php
require_once __DIR__ . '/../../../app/cors.php';
require_once __DIR__ . '/../../../app/analysis.php';
analytics_api('analysis');
require_method(['GET', 'HEAD']);
$input = $_GET;
$format = $input['format'] ?? 'json';
unset($input['format']);
if (!in_array($format, ['csv', 'json'], true)) api_error(400, 'Use json or csv.');
try {
    check_read_rate();
    $result = weather_analysis($input);
} catch (InvalidArgumentException $e) {
    api_error(400, $e->getMessage());
} catch (ObservationError $e) {
    api_error($e->getCode(), $e->getMessage());
}
if ($format === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return;
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="weather-analysis.csv"');
$out = fopen('php://output', 'wb');
$station = $result['station'];
$rows = $result['periods'];
unset($result['periods'], $result['station']);
foreach ($rows as $index => $row) {
    $row['complete'] = $row['complete'] === null ? 'unknown' : ($row['complete'] ? 'true' : 'false');
    $record = ['station_id' => $station['id'], 'quality' => $station['quality'], 'license' => $station['license']] + $row + $result;
    if (!$index) fputcsv($out, array_keys($record));
    fputcsv($out, array_values($record));
}
