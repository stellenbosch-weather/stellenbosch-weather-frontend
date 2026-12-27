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
    list($from, $to) = reading_range($_GET + ['start' => $now - 86400, 'end' => $now], HISTORY_DAYS);
} catch (InvalidArgumentException $error) {
    api_error(400, $error->getMessage());
}
$start = $from->format('Y-m-d H:i:s');
$end = $to->format('Y-m-d H:i:s');

$db = new DatabaseConnector();
$conn = $db->getConnection();

$sql = "SELECT * FROM SB_TMin WHERE TimeStamp BETWEEN :start AND :end ORDER BY TimeStamp";
$stmt = $conn->prepare($sql);
$stmt->bindParam(':start', $start);
$stmt->bindParam(':end', $end);
$stmt->execute();

$result = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode($result, JSON_THROW_ON_ERROR);
