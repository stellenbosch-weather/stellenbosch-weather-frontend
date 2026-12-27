<?php
function application_root() {
    return dirname(__DIR__);
}

function private_directory($path) {
    $dir = realpath($path);
    $public = realpath(application_root() . '/public');
    if (!$dir || !$public || !is_dir($dir) || strpos($dir . '/', $public . '/') === 0) {
        throw new RuntimeException('Invalid private directory');
    }
    return $dir;
}

function runtime_path($directory) {
    if (!in_array($directory, ['cache', 'log', 'tmp', 'run'], true)) {
        throw new InvalidArgumentException('Invalid runtime directory');
    }
    // The var root itself is a symlink on production.
    $root = private_directory(application_root() . '/var');
    $dir = private_directory($root . '/' . $directory);
    if ($dir !== $root . '/' . $directory) {
        throw new RuntimeException('Invalid runtime subdirectory');
    }
    return $dir;
}

function runtime_file($directory, $name) {
    $path = runtime_path($directory) . '/' . $name;
    if (!preg_match('/^[a-zA-Z0-9_-][a-zA-Z0-9_.-]*$/D', $name) || is_link($path)
        || (file_exists($path) && !is_file($path))) {
        throw new RuntimeException('Invalid runtime file');
    }
    return $path;
}

// One private workspace per request, also cleaned on exit or client disconnect.
function temporary_directory() {
    static $dir;
    if (!isset($dir)) {
        $path = runtime_path('tmp') . '/weather-' . bin2hex(random_bytes(16));
        if (!mkdir($path, 0700)) {
            throw new RuntimeException('Temporary directory unavailable');
        }
        register_shutdown_function(function () use ($path) {
            foreach (glob($path . '/*') as $file) {
                unlink($file);
            }
            rmdir($path);
        });
        $dir = $path;
    }
    return $dir;
}

function publish_cache($path, $bytes) {
    $tmp = temporary_directory() . '/cache';
    if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $path)) {
        throw new RuntimeException('Cache update failed');
    }
}
