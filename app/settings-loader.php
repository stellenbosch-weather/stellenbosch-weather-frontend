<?php
require_once __DIR__ . '/paths.php';

function loadSettings() {
    $webPath = getenv('WEATHER_WEB_SETTINGS');
    $path = $webPath === false ? application_root() . '/settings.conf' : $webPath;
    if (substr($path, 0, 1) !== '/') {
        throw new RuntimeException('Expected an absolute configuration path');
    }
    $resolved = realpath($path);
    if (!$resolved || !is_file($resolved)) {
        throw new RuntimeException('No settings.conf found at ' . $path);
    }
    private_directory(dirname($resolved));
    if ($webPath !== false && (fileperms($resolved) & 0007)) {
        throw new RuntimeException('Web settings must be private');
    }
    $settings = @parse_ini_file($resolved, true);
    if ($settings === false) {
        throw new RuntimeException('Unable to parse settings file: ' . $path);
    }
    if ($webPath !== false && !isset($settings['web_read'], $settings['download_log'])) {
        throw new RuntimeException('Both web database roles are required');
    }
    return $settings;
}
