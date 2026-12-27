<?php
require_once __DIR__ . '/paths.php';

function moon_xplanet($date, $options) {
    $cmd = 'TZ=UTC LC_ALL=C /usr/bin/timeout -k 2 20 ' .
        escapeshellarg(application_root() . '/bin/xplanet') .
        ' -num_times 1 -body moon -date ' . escapeshellarg($date) .
        ' -config ' . escapeshellarg(temporary_directory() . '/moon.cfg') .
        ' -output ' . escapeshellarg(temporary_directory() . (isset($options['verbosity']) ? '/probe.png' : '/moon.png'));
    foreach ($options as $key => $value) {
        $cmd .= ' -' . $key . ' ' . escapeshellarg($value);
    }
    exec($cmd . ' 2>&1', $lines, $status);
    if ($status !== 0) {
        throw new RuntimeException('Moon rendering failed', $status);
    }
    return implode("\n", $lines);
}

function moon_vector($report, $name) {
    if (!preg_match('/^' . $name . ' XYZ += +([-0-9.]+) +([-0-9.]+) +([-0-9.]+)$/m', $report, $m)) {
        throw new RuntimeException('Missing lunar geometry');
    }
    return array_map('floatval', array_slice($m, 1));
}

function moon_view($date) {
    // Origin files use Earth radii and UTC. Match the homepage's Stellenbosch location.
    $origin = temporary_directory() . '/observer.txt';
    if (file_put_contents($origin, "$date 1 -33.9326 18.8644\n") === false) {
        throw new RuntimeException('Cannot write lunar observer');
    }
    // Xplanet 1.3.1 reports the sub-observer point in the final two Moon columns.
    $probe = ['origin' => 'earth', 'geometry' => '128x128', 'verbosity' => '3'];
    $center = moon_xplanet($date, $probe);
    $site = moon_xplanet($date, $probe + ['origin_file' => $origin]);
    if (!preg_match('/^ *Moon +(?:[-0-9.]+ +){6}([-0-9.]+) +([-0-9.]+) *$/m', $site, $m)) {
        throw new RuntimeException('Missing lunar observer coordinates');
    }

    $subtract = function ($a, $b) {
        return [$a[0]-$b[0], $a[1]-$b[1], $a[2]-$b[2]];
    };
    $cross = function ($a, $b) {
        return [$a[1]*$b[2]-$a[2]*$b[1], $a[2]*$b[0]-$a[0]*$b[2], $a[0]*$b[1]-$a[1]*$b[0]];
    };
    $dot = function ($a, $b) {
        return $a[0]*$b[0] + $a[1]*$b[1] + $a[2]*$b[2];
    };
    $observer = moon_vector($site, 'origin');
    $zenith = $subtract($observer, moon_vector($center, 'origin'));
    $look = $subtract(moon_vector($site, 'target'), $observer);
    $pole = moon_vector($site, 'up');

    // Project lunar north onto a horizon-level camera. Xplanet rotates counterclockwise.
    $right = $cross($look, $zenith);
    $up = $cross($right, $look);
    $angle = atan2($dot($pole, $right) * sqrt($dot($look, $look)), $dot($pole, $up));
    return ['latitude' => $m[1], 'longitude' => $m[2], 'rotate' => sprintf('%.5F', -rad2deg($angle))];
}

function render_moon($timestamp, $destination) {
    $dir = temporary_directory();
    $texture = application_root() . '/resources/lroc_color_2k.jpg';
    // The airless Moon has a sharp terminator and very little reflected earthlight.
    $config = "[moon]\nmap=$texture\ntwilight=0.5\nshade=2\n";
    if (!is_file($texture) || file_put_contents("$dir/moon.cfg", $config) === false) {
        throw new RuntimeException('Moon image preparation failed');
    }
    $date = gmdate('Ymd.His', $timestamp);
    $view = moon_view($date);
    // Render only the Moon, even when Earth would occult it below the horizon.
    moon_xplanet($date, ['geometry' => '1024x1024', 'projection' => 'orthographic', 'starfreq' => '0'] + $view);
    if (!is_file("$dir/moon.png") || !filesize("$dir/moon.png") || !rename("$dir/moon.png", $destination)) {
        throw new RuntimeException('Moon image cache update failed');
    }
}
