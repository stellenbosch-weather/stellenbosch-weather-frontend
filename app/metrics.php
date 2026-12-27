<?php
require_once __DIR__ . '/paths.php';

function request_outcome($code, $failed) {
    if ($code === 204) return 'no_data';
    if ($code === 429) return 'rate_limited';
    if ($code >= 500) return 'server_error';
    if ($code >= 400) return 'client_error';
    // JSON-RPC and MCP tool errors can arrive with HTTP 200.
    return $failed ? 'error' : 'success';
}

function increment_metrics(&$stats, $outcome, $ms, $queue) {
    // Older MCP files only have calls, errors and total_ms.
    $stats = $stats ?? [];
    $stats['calls'] = ($stats['calls'] ?? 0) + 1;
    $stats['errors'] = ($stats['errors'] ?? 0) + (int)!in_array($outcome, ['success', 'no_data'], true);
    $stats['total_ms'] = ($stats['total_ms'] ?? 0) + $ms;
    $stats['max_ms'] = max($stats['max_ms'] ?? 0, $ms);
    $stats[$outcome] = ($stats[$outcome] ?? 0) + 1;
    $stats[$queue] = ($stats[$queue] ?? 0) + 1;
}

// Only fixed route/dispatch labels and catalogue IDs reach this function.
// A separate lock inode lets readers see either the old or new complete file.
function record_metrics($channel, $operation, $station, $outcome, $ms, $queue) {
    $now = time();
    $day = gmdate('Y-m-d', $now);
    $base = $channel . '-metrics-' . gmdate('w', $now);
    $lock = @fopen(runtime_file('cache', $base . '.lock'), 'a');
    if (!$lock) return;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) return;
        $path = runtime_file('cache', $base . '.json');
        $totals = is_file($path) ? json_decode(file_get_contents($path), true) : null;
        if (($totals['utc'] ?? null) !== $day) $totals = ['utc' => $day];
        increment_metrics($totals[$operation], $outcome, $ms, $queue);
        if ($station !== null) {
            increment_metrics($totals[$operation]['stations'][$station], $outcome, $ms, $queue);
        }
        $bytes = json_encode($totals, JSON_THROW_ON_ERROR);
        $tmp = runtime_file('cache', $base . '.tmp');
        if (file_put_contents($tmp, $bytes) === strlen($bytes)) rename($tmp, $path);
    } finally {
        fclose($lock);
    }
}
