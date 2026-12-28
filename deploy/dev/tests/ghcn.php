<?php
// Compare all fixed-date summaries against the rainfall page without a database.
require_once __DIR__ . '/../../../app/validation.php';
require_once __DIR__ . '/../../../app/observations.php';
date_default_timezone_set('Etc/GMT-2');
$page = json_decode(file_get_contents(__DIR__ . '/../../../public/rainfall/ghcn.json'), true, 8, JSON_THROW_ON_ERROR);
foreach (['tnk' => [1878, 1985, 1265], 'elsenburg' => [1903, 1989, 836]] as $id => $limits) {
    list($first, $last, $months) = $limits;
    $count = 0;
    for ($year = $first; $year <= $last; ++$year) {
        $q = observation_request(['station' => $id, 'interval' => 'monthly',
            'start' => strtotime("$year-01-01"), 'end' => strtotime("$year-12-31 23:59:59")], true);
        foreach (summary_periods($q, ghcn_rows($q)) as $period) {
            $key = substr($period['start'], 0, 7);
            $rain = $period['values']['Rain_mm'];
            $row = $page[$id][$key] ?? ['value' => null, 'complete' => false];
            if ($rain['complete'] !== $row['complete'] || $rain['sum'] !== $row['value']) {
                throw new RuntimeException("Mismatch for $id $key");
            }
            if ($period['samples']) ++$count;
        }
    }
    if ($count !== $months || count($page[$id]) !== $count) throw new RuntimeException("Missing months for $id");
    echo "$id $count months verified\n";
}
