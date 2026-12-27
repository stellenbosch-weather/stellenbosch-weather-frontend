<?php

require_once __DIR__ . '/../../../app/cors.php';
analytics_api('moon');
require_method(['GET', 'HEAD']);

$cacheTtlSeconds = 15 * 60; // 15 minutes
$cacheFile = runtime_file('cache', 'moon-current-phase-xplanet.png');

require_once __DIR__ . '/../../../app/workload.php';
serve_image($cacheFile, $cacheTtlSeconds, function () use ($cacheFile) {
    $texturePath = __DIR__ . '/../../../resources/lroc_color_2k.jpg';
    if (!file_exists($texturePath)) {
        throw new RuntimeException('Image preparation failed');
    }

    $tmpOutPng = temporary_directory() . '/render.png';
    $tmpCfg = temporary_directory() . '/xplanet.cfg';

    $geometry = '1024x1024';
    $cfg =
        "[default]\n" .
        "background=black\n" .
        "\n" .
        "[moon]\n" .
        "map=" . $texturePath . "\n";

    if (@file_put_contents($tmpCfg, $cfg) === false) {
        throw new RuntimeException('Image preparation failed');
    }

    $cmd =
        escapeshellarg(__DIR__ . '/../../../bin/xplanet') .
        ' -num_times 1' .
        ' -config ' . escapeshellarg($tmpCfg) .
        ' -geometry ' . escapeshellarg($geometry) .
        ' -projection orthographic' .
        ' -body moon' .
        ' -origin earth' .
        ' -output ' . escapeshellarg($tmpOutPng) .
        ' -background black' .
        ' -latitude -34' .
        ' -longitude 19' .
        ' 2>&1';

    $out = array();
    $exitCode = 0;
    @exec('/usr/bin/timeout -k 2 20 ' . $cmd, $out, $exitCode);

    if ($exitCode !== 0 || !is_file($tmpOutPng) || !filesize($tmpOutPng)) {
        throw new RuntimeException('Image rendering failed', $exitCode);
    }

    $img = @imagecreatefrompng($tmpOutPng);
    if ($img !== false) {
        $rotated = imagerotate($img, 180, 0);
        if ($rotated !== false) {
            imagepng($rotated, $tmpOutPng);
            imagedestroy($rotated);
        }
        imagedestroy($img);
    }


    if (!rename($tmpOutPng, $cacheFile)) {
        throw new RuntimeException('Image cache update failed');
    }
});
