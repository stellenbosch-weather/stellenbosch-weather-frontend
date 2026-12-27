<?php
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__, 3) . '/app/moon.php';

// Sample the rendered disc, including the sign of rotation relative to a level camera.
foreach ([
    ['2026-12-27 23:30 +0200', 0.795, 123],
    ['2026-12-28 04:34 +0200', 0.781, 69],
    ['2026-12-27 17:29 +0200', 0.821, 107], // Below the horizon
    ['2026-12-24 03:28 +0200', 0.998, null], // Full Moon
] as list($time, $fraction, $direction)) {
    $path = temporary_directory() . '/result.png';
    render_moon(strtotime($time), $path);
    $image = imagecreatefrompng($path);
    if (!$image || imagesx($image) !== 1024 || imagesy($image) !== 1024) {
        throw new RuntimeException("Invalid Moon image at $time");
    }
    $lit = $right = $up = 0;
    for ($y = 0; $y < 1024; $y += 4) {
        for ($x = 0; $x < 1024; $x += 4) {
            if (((imagecolorat($image, $x, $y) >> 8) & 255) > 15) {
                ++$lit;
                $right += $x - 511.5;
                $up += 511.5 - $y;
            }
        }
    }
    imagedestroy($image);
    $measured = $lit * 16 / (M_PI * (1024 * 0.45) ** 2);
    $angle = rad2deg(atan2($right, $up));
    if (abs($measured - $fraction) > 0.015 || ($direction !== null && abs($angle - $direction) > 2)) {
        throw new RuntimeException("Unexpected Moon at $time ($measured lit, $angle degrees)");
    }
}
