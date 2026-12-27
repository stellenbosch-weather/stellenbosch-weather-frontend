<?php
require_once __DIR__ . '/paths.php';

// Keep the returned handle alive for the duration of the work. Never unlink lock files.
function try_slot($name, $count = 1) {
    for ($i = 0; $i < $count; ++$i) {
        $handle = fopen(runtime_file('cache', "$name-$i.lock"), 'a');
        if (!$handle) {
            throw new RuntimeException('Cannot open work lock');
        }
        if (flock($handle, LOCK_EX | LOCK_NB, $busy)) {
            return $handle;
        }
        fclose($handle);
        if (!$busy) {
            throw new RuntimeException('Cannot lock work slot');
        }
    }
    return false;
}

function busy_response() {
    header('Retry-After: 10');
    api_error(503, 'Temporarily busy. Please retry shortly.');
}

// Check freshness again under the lock in case another request just published.
function refresh_cache($path, $fresh, $refresh) {
    if ($fresh()) return 'cache';
    $slot = try_slot(basename($path));
    clearstatcache(true, $path);
    if ($fresh()) return 'cache';
    if ($slot) {
        try {
            $refresh();
            return 'fresh';
        } catch (Throwable $error) {
            log_failure($error);
        }
    }
    if (is_file($path) && filesize($path) && time() - filemtime($path) <= 86400) {
        header('X-Weather-Cache: stale');
        header('Cache-Control: no-store');
        return 'stale';
    }
    if (!$slot) busy_response();
    api_error(502, 'Weather resource unavailable.');
}

function serve_image($path, $ttl, $render) {
    refresh_cache($path, function () use ($path, $ttl) {
        return is_file($path) && filesize($path) && time() - filemtime($path) < $ttl;
    }, $render);
    header('Content-Type: image/png');
    readfile($path);
}
