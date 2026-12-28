<?php

require_once __DIR__ . '/../../../app/database-connector.php';
require_once __DIR__ . '/../../../app/cors.php';
analytics_api('history');
require_method(['GET', 'HEAD']);
header('Content-Type: application/json');

if (isset($_GET["station"]) || isset($_GET["fields"])) {
    require_once __DIR__ . "/../../../app/observations.php";
    serve_observations(false);
    return;
}

date_default_timezone_set('Africa/Johannesburg');
$now = time();
try {
    list($from, $to) = reading_range($_GET + ['start' => $now - 86400, 'end' => $now]);
} catch (InvalidArgumentException $error) {
    api_error(400, $error->getMessage());
}
$start = $from->format('Y-m-d H:i:s');
$end = $to->format('Y-m-d H:i:s');

require_once __DIR__ . '/../../../app/workload.php';
$slot = try_slot('observations', 2);
if (!$slot) busy_response();
$db = new DatabaseConnector();
$conn = $db->getConnection();

// The legacy response is a bare array. Stream it without materialising the range.
$conn->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
set_time_limit(0);
$sql = "SELECT * FROM SB_TMin WHERE TimeStamp BETWEEN :start AND :end ORDER BY TimeStamp";
$stmt = $conn->prepare($sql);
$stmt->bindParam(':start', $start);
$stmt->bindParam(':end', $end);
$stmt->execute();

echo '[';
$separator = '';
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $separator, json_encode($row, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    $separator = ',';
}
echo ']';
