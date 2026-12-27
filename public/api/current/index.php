<?php

require_once __DIR__ . '/../../../app/database-connector.php';
require_once __DIR__ . '/../../../app/cors.php';
analytics_api('current');
require_method(['GET', 'HEAD']);
header('Content-Type: application/json');
if (isset($_GET["station"]) && $_GET["station"] !== "sb") {
    api_error(400, "Current observations are available only for Sonbesie.");
}

require_once __DIR__ . '/../../../app/current.php';
$db = new DatabaseConnector();
echo json_encode(current_conditions($db->getConnection()), JSON_THROW_ON_ERROR);
