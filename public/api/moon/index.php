<?php

require_once __DIR__ . '/../../../app/cors.php';
analytics_api('moon');
require_method(['GET', 'HEAD']);

require_once __DIR__ . '/../../../app/workload.php';
require_once __DIR__ . '/../../../app/moon.php';

$cacheFile = runtime_file('cache', 'moon-stellenbosch.png');
serve_image($cacheFile, 5 * 60, function () use ($cacheFile) {
    render_moon(time(), $cacheFile);
});
