<?php
require_once __DIR__ . '/../../../app/cors.php';
require_once __DIR__ . '/../../../app/database-connector.php';
analytics_api('health');
require_method(['GET', 'HEAD']);
header('Content-Type: application/json');
header('Cache-Control: no-store');

$db = new DatabaseConnector();
$latest = $db->getConnection()->query('SELECT MAX(TimeStamp) FROM SB_TMin')->fetchColumn();
$age = $latest ? time() - (new DateTimeImmutable($latest, new DateTimeZone('Africa/Johannesburg')))->getTimestamp() : null;
$status = ($age === null || $age < -60 || $age >= 900) ? 'critical' : ($age >= 300 ? 'warning' : 'ok');
if ($status === 'critical') http_response_code(503);
echo json_encode(['status' => $status, 'age_seconds' => $age]);
