<?php
// Logger timestamps end the interval. Midnight closes the preceding SAST day.
function rain_month($start, $end, $daily, $minutes, $closed) {
    $covered = [];
    foreach ($daily as $stamp => $amount) {
        if ($amount !== null && $amount >= 0) $covered[substr($stamp, 0, 10)] = (float)$amount;
    }
    $expected = (int)(($end - $start) / 86400);
    if ($closed && count($covered) === $expected) {
        return ['value' => round(array_sum($covered), 2), 'complete' => true, 'method' => 'daily'];
    }

    $first = $previous = $last = null;
    $reset = false;
    $days = [];
    $lastStamp = $date = null;
    $opening = date('Y-m-d H:i:s', $start);
    $closing = date('Y-m-d H:i:s', $end);
    foreach ($minutes as $row) {
        $stamp = $row['TimeStamp'];
        $counter = $row['Rain_1_Accumulated'];
        if ($counter !== null) {
            $counter = (float)$counter;
            if ($counter < 0 || ($previous !== null && $counter < $previous)) $reset = true;
            $previous = $counter;
            if ($stamp === $opening) $first = $counter;
            if ($stamp === $closing) $last = $counter;
        }
        if ($stamp === $opening) continue;
        if ($date !== substr($stamp, 0, 10)) {
            $date = substr($stamp, 0, 10);
            $tomorrow = date('Y-m-d', strtotime($date . ' +1 day'));
        }
        $day = substr($stamp, 11) === '00:00:00' ? $date : $tomorrow;
        $value = $row['Rain_1_Tot'];
        if ($value !== null && $value >= 0 && $lastStamp !== $stamp) {
            if (!isset($days[$day])) $days[$day] = ['count' => 0, 'sum' => 0];
            ++$days[$day]['count'];
            $days[$day]['sum'] += $value;
        }
        $lastStamp = $stamp;
    }
    $partial = 0;
    foreach ($days as $day => $info) {
        if (isset($covered[$day])) continue;
        if ($info['count'] === 1440) $covered[$day] = $info['sum'];
        else $partial += $info['sum'];
    }
    $sum = round(array_sum($covered) + $partial, 2);
    $complete = $closed && count($covered) === $expected;
    // A counter can bridge gaps without a reset at the start of the month.
    if ($closed && !$complete && !$reset && $first !== null && $last !== null &&
        round($last - $first, 2) >= $sum) {
        return ['value' => round($last - $first, 2), 'complete' => true, 'method' => 'counter'];
    }
    return ['value' => $covered || $days ? $sum : null, 'complete' => $complete,
            'method' => $complete ? 'intervals' : 'partial'];
}

function sonbesie_months($db, $now) {
    $result = [];
    $daily = $db->prepare("SELECT TimeStamp, IF(COUNT(*)=1, MAX(Rain_1_Tot), NULL)
        FROM SB_TDaily WHERE TimeStamp > ? AND TimeStamp <= ? AND TIME(TimeStamp)='00:00:00'
        GROUP BY TimeStamp");
    $minutes = $db->prepare("SELECT TimeStamp, Rain_1_Tot, Rain_1_Accumulated
        FROM SB_TMin WHERE TimeStamp BETWEEN ? AND ? ORDER BY TimeStamp");
    for ($start = strtotime('2026-10-01'); $start <= $now; $start = $end) {
        $end = strtotime('+1 month', $start);
        $bounds = [date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', min($end, $now))];
        $daily->execute($bounds);
        $totals = $daily->fetchAll(PDO::FETCH_KEY_PAIR);
        $stream = (function () use ($minutes, $bounds) {
            $minutes->execute($bounds);
            while ($row = $minutes->fetch(PDO::FETCH_ASSOC)) yield $row;
        })();
        $result[date('Y-m', $start)] = rain_month($start, $end, $totals, $stream, $end <= $now);
    }
    return $result;
}
