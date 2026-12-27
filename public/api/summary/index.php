<?php
require_once __DIR__ . '/../../../app/cors.php';
require_once __DIR__ . '/../../../app/observations.php';
analytics_api('summary');
require_method(['GET', 'HEAD']);
header('Content-Type: application/json; charset=utf-8');
serve_observations(true);
