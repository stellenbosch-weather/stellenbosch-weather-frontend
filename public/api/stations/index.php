<?php
require_once __DIR__ . '/../../../app/cors.php';
require_once __DIR__ . '/../../../app/stations.php';
analytics_api('stations');
require_method(['GET', 'HEAD']);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(station_catalogue(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
