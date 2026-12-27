<?php
/**
 * sun/earth-mollweide.php
 *
 * Generates a day/night (terminator) view of Earth in Mollweide projection using xplanet.
 */

require_once __DIR__ . '/../../../app/cors.php';
analytics_api('earth');
require_method(['GET', 'HEAD']);

include_once __DIR__ . '/functions.php';

$useCache = true;
$cacheTtlSeconds = 60 * 60; // 1 hour
$cacheFile = runtime_file('cache', 'earth-mollweide-daynight.png');

require_once __DIR__ . '/../../../app/workload.php';
serve_image($cacheFile, $cacheTtlSeconds, function () use ($cacheFile, $useCache, $cacheTtlSeconds) {
    // Fetch live cloud overlay from https://github.com/matteason/live-cloud-maps
    $cloudUrl = 'https://clouds.matteason.co.uk/images/2048x1024/clouds-alpha.png';
    $cloudFile = runtime_file('cache', 'clouds_alpha_2048x1024.png');
    if (!fetch_clouds($useCache, $cloudUrl, $cloudFile, $cacheTtlSeconds)) {
        throw new RuntimeException("Failed to fetch cloud map");
    }

    // Load earth day/night textures
    $earthDayTexturePath = __DIR__ . '/../../../resources/2k_earth_daymap.jpg';
    if (!file_exists($earthDayTexturePath)) {
        throw new RuntimeException("Missing earth day texture");
    }
    $earthNightTexturePath = __DIR__ . '/../../../resources/2k_earth_nightmap.jpg';
    if (!file_exists($earthNightTexturePath)) {
        throw new RuntimeException("Missing earth night texture");
    }

    $earthWithOverlay = apply_cloud_overlay($earthDayTexturePath, $earthNightTexturePath, $cloudFile);

    // File to render result to
    $tmpOutPng = temporary_directory() . '/render.png';
    $tmpCfg = temporary_directory() . '/xplanet.cfg';

    $cfg =
        "[default]\n" .
        "label=false\n" .
        "background=black\n" .
        "\n" .
        "[earth]\n" .
        "map=" . $earthWithOverlay['day'] . "\n" .
        "night_map=" . $earthWithOverlay['night'] . "\n";

    if (@file_put_contents($tmpCfg, $cfg) === false) {
        throw new RuntimeException("Failed to write temp config file");
    }

    // Anything other than a square makes xplanet stretch the image
    $geometry = '1600x1600';

    $cmd =
        escapeshellarg(__DIR__ . '/../../../bin/xplanet') .
        ' -num_times 1' .
        ' -config ' . escapeshellarg($tmpCfg) .
        ' -body earth' .
        ' -projection mollweide' .
        ' -geometry ' . escapeshellarg($geometry) .
        ' -quality 95' .
        ' -background black' .
        ' -output ' . escapeshellarg($tmpOutPng) .
        ' 2>&1';

    $out = array();
    $exitCode = 0;
    @exec('/usr/bin/timeout -k 2 20 ' . $cmd, $out, $exitCode);

    if ($exitCode !== 0 || !is_file($tmpOutPng) || !filesize($tmpOutPng)) {
        throw new RuntimeException('Image rendering failed', $exitCode);
    }

    crop_image($tmpOutPng);

    // Atomically update cache
    if (!rename($tmpOutPng, $cacheFile)) {
        throw new RuntimeException('Image cache update failed');
    }

});
