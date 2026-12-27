<?php
require_once __DIR__ . '/observations.php';

// These are full local dates, so the first and last daily summaries are
// comparable and never silently clipped at a time within the day.
function analysis_day($day) {
    if (!is_string($day) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $day)
        || !checkdate((int)substr($day, 5, 2), (int)substr($day, 8), (int)substr($day, 0, 4))) {
        throw new InvalidArgumentException('Use valid SAST calendar dates in YYYY-MM-DD format.');
    }
    return strtotime($day);
}

function analysis_query($station, $field, $start, $end) {
    $from = analysis_day($start);
    $to = analysis_day($end) + 86399;
    $monthly = $station === 'elsenburg' && $from < strtotime('2012-05-01');
    if ($monthly && (date('d', $from) !== '01' || date('d', $to) !== date('t', $to))) {
        throw new InvalidArgumentException('Select whole calendar months for early Elsenburg reports.');
    }
    return observation_request(['station' => $station, 'fields' => $field,
        'start' => $from, 'end' => $to, 'interval' => $monthly ? 'monthly' : 'daily'], true);
}

function analyse_period($q, $field, $metric, $base, $mean) {
    $series = json_decode(observation_json($q), true, 32, JSON_THROW_ON_ERROR);
    $period = [
        'start' => date('Y-m-d', $q['start']), 'end' => date('Y-m-d', $q['end']),
        'generated_at' => $series['generated_at'], 'valid' => 0, 'expected' => 0,
        'coverage_percent' => null, 'complete' => true, 'duplicates' => 0,
        'first_incomplete_date' => null,
        'value' => null, 'min' => null, 'min_date' => null, 'max' => null, 'max_date' => null,
    ];
    $total = 0;
    foreach ($series['data'] as $bucket) {
        $v = $bucket['values'][$field];
        $period['valid'] += $v['valid'];
        $period['duplicates'] += $bucket['duplicates'];
        if ($bucket['expected'] === null) $period['expected'] = null;
        if ($period['expected'] !== null) $period['expected'] += $bucket['expected'];
        // A known gap takes precedence over an uncertain sampling schedule.
        if ($v['complete'] === false) {
            $period['complete'] = false;
            if ($period['first_incomplete_date'] === null) {
                $period['first_incomplete_date'] = substr($bucket['end'], 0, 10);
            }
        } elseif ($v['complete'] === null && $period['complete'] === true) {
            $period['complete'] = null;
        }
        if (!$v['valid'] || $bucket['duplicates']) continue;

        // The daily summary has already applied the station's validity rules.
        if ($metric === 'growing_degree_days') {
            $low = $high = max(0, ($v['min'] + $v['max']) / 2 - $base);
            $total += $low;
        } elseif ($metric === 'solar_energy') {
            $low = $high = $v['mean'] * $v['valid'] / 60000;
            $total += $low;
        } elseif ($mean) {
            $low = $v['min'];
            $high = $v['max'];
            $total += $v['mean'] * $v['valid'];
        } else {
            $low = $high = $v['sum'];
            $total += $low;
        }
        // Strict comparisons retain the earliest date on ties.
        $day = substr($bucket['end'], 0, 10);
        if ($period['min'] === null || $low < $period['min']) {
            $period['min'] = $low;
            $period['min_date'] = $day;
        }
        if ($period['max'] === null || $high > $period['max']) {
            $period['max'] = $high;
            $period['max_date'] = $day;
        }
    }
    if ($period['expected'] && !$period['duplicates'] && $period['valid'] <= $period['expected']) {
        $period['coverage_percent'] = round(100 * $period['valid'] / $period['expected'], 4);
    }
    // Never report a derived total for a partial period, or mix duplicate rows.
    if ($period['duplicates'] || ($metric !== 'observed' && !$period['complete'])) {
        foreach (['min', 'max', 'min_date', 'max_date'] as $key) $period[$key] = null;
    } elseif ($period['valid']) {
        $period['value'] = round($mean ? $total / $period['valid'] : $total, 8);
        $period['min'] = round($period['min'], 8);
        $period['max'] = round($period['max'], 8);
    }
    return $period;
}

function weather_analysis($input) {
    date_default_timezone_set('Africa/Johannesburg');
    $allowed = ['station', 'field', 'metric', 'base_c', 'start', 'end', 'compare_start', 'compare_end'];
    if (array_diff(array_keys($input), $allowed) || array_filter($input, 'is_array')) {
        throw new InvalidArgumentException('Unexpected analysis parameters.');
    }
    $id = $input['station'] ?? '';
    $field = $input['field'] ?? '';
    $metric = $input['metric'] ?? 'observed';
    if (!isset(OBSERVATION_SOURCES[$id]) || strpos($field, ',') !== false) {
        throw new InvalidArgumentException('Choose one station and one field.');
    }
    $query = analysis_query($id, $field, $input['start'] ?? null, $input['end'] ?? null);
    $station = $query['station'];
    $definition = $station['fields'][$field];
    $mean = $definition['statistics'] === 'min_mean_max';
    $unit = $definition['unit'];
    $base = null;
    if (isset($input['base_c']) && $metric !== 'growing_degree_days') {
        throw new InvalidArgumentException('base_c applies only to growing degree days.');
    }
    if ($metric === 'observed' && $definition['statistics'] !== 'availability') {
        $method = $mean ? 'Sample-weighted mean and observed extrema.' : 'Sum of recorded intervals and extrema of daily sums.';
    } elseif ($metric === 'solar_energy' && $id === 'sb' && $field === 'SunWM_Avg') {
        $method = 'Sum of signed minute mean global irradiance divided by 60000. Extrema are daily totals.';
        $unit = 'kWh/m²';
        $mean = false;
    } elseif ($metric === 'growing_degree_days' && $id === 'sb' && $field === 'AirTC_Avg') {
        if (!is_numeric($input['base_c'] ?? null) || !is_finite((float)$input['base_c']) ||
            $input['base_c'] < -50 || $input['base_c'] > 60) {
            throw new InvalidArgumentException('Specify a base_c temperature between -50 and 60 °C.');
        }
        $base = (float)$input['base_c'];
        $method = 'Sum of max(0, (daily high + daily low) / 2 - base_c) without upper cutoff. Extrema are daily totals.';
        $unit = '°C·day';
        $mean = false;
    } else {
        throw new InvalidArgumentException('Unsupported metric or field. Use observed for statistical fields, or sb SunWM_Avg for solar_energy and sb AirTC_Avg for growing_degree_days.');
    }
    $queries = [$query];
    if (isset($input['compare_start']) || isset($input['compare_end'])) {
        $second = analysis_query($id, $field, $input['compare_start'] ?? null, $input['compare_end'] ?? null);
        if ($second['cadence'] !== $query['cadence']) {
            throw new InvalidArgumentException('Compare the same reporting cadence. Keep daily and monthly Elsenburg separate.');
        }
        $queries[] = $second;
    }
    $periods = [];
    foreach ($queries as $q) $periods[] = analyse_period($q, $field, $metric, $base, $mean);
    $difference = null;
    $warning = null;
    foreach ($periods as $period) {
        if ($period['complete'] !== true) {
            $warning = 'Coverage is incomplete or unknown. Observed statistics describe available data only. Derived totals require complete periods.';
        }
    }
    if (count($periods) === 2 && !$warning) {
        if (!$mean && $periods[0]['expected'] !== $periods[1]['expected']) {
            $warning = 'Totals span unequal periods. No difference calculated.';
        } else {
            $difference = round($periods[1]['value'] - $periods[0]['value'], 8);
        }
    }
    return ['station' => $station, 'field' => $field, 'metric' => $metric, 'base_c' => $base,
        'method' => $method, 'unit' => $unit, 'timezone' => 'Africa/Johannesburg', 'cadence' => $query['cadence'],
        'periods' => $periods, 'difference' => $difference, 'warning' => $warning,
        'source' => 'https://weather.sun.ac.za/api/analysis/?' . http_build_query($input)];
}
