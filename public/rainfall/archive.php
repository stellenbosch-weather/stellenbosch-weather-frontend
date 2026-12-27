<?php
// Read the complete monthly reference in one request for the year-by-month table.
require_once __DIR__ . '/../../app/cors.php';
require_once __DIR__ . '/../../app/observations.php';
require_method(['GET', 'HEAD']);
header('Content-Type: application/json');
try {
    check_read_rate();
} catch (ObservationError $error) {
    api_error($error->getCode(), $error->getMessage());
}
$slot = try_slot('observations', 2);
if (!$slot) busy_response();
date_default_timezone_set('Africa/Johannesburg');
$query = ['id' => 'lcao', 'interval' => 'raw', 'start' => strtotime('2004-08-01'),
    'end' => time(), 'station' => ['fields' => ['Rain_mm' => []]]];
$stmt = observation_rows((new DatabaseConnector())->getConnection(), $query);
echo json_encode(iterator_to_array(raw_observations($stmt)), JSON_THROW_ON_ERROR);
