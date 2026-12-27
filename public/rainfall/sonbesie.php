<?php
require_once __DIR__ . '/../../app/cors.php';
require_once __DIR__ . '/../../app/observations.php';
require_once __DIR__ . '/../../app/rainfall.php';
require_method(['GET', 'HEAD']);
header('Content-Type: application/json');
date_default_timezone_set('Africa/Johannesburg');
try {
    check_read_rate();
} catch (ObservationError $error) {
    api_error($error->getCode(), $error->getMessage());
}
$file = runtime_file('cache', 'rainfall-sonbesie.json');
if (is_file($file) && time() - filemtime($file) < 300) {
    readfile($file);
    exit;
}
$slot = try_slot('observations', 2);
if (!$slot) busy_response();
$db = (new DatabaseConnector())->getConnection();
$db->exec("SET SESSION time_zone = '+02:00', max_statement_time = 5");
$db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
$json = json_encode(sonbesie_months($db, time()), JSON_THROW_ON_ERROR);
publish_cache($file, $json);
echo $json;
