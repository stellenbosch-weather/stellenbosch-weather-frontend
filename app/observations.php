<?php
require_once __DIR__ . '/stations.php';
require_once __DIR__ . '/database-connector.php';
require_once __DIR__ . '/workload.php';

// SQL identifiers are drawn exclusively from these mappings and station_catalogue().
const OBSERVATION_SOURCES = [
    'sb' => ['SB_TMin', 'TimeStamp', 'AirTC_Avg,RH,Rain_1_Tot'],
    'mm' => ['WeatherMM', 'timestamp', 'tempout,outhum,rain'],
    'ee' => ['WeatherEE', 'timestamp', 'tempout,outhum,rain'],
    'mr' => ['Weather_mmroof', 'timestamp', 'tempout,outhum,rain'],
    'dc' => ['Weather_decingel', 'DateTime', 'Temperature,Humidity,Rain'],
    'rm' => ['Weather_rainmeter', 'Datetime', 'Temperature,Humidity,Rain_mm'],
    'tnk' => [null, null, 'Rain_mm'],
    'lcao' => ['LCAO_Monthly', 'MonthStart', 'Rain_mm'],
    'elsenburg' => ['Elsenburg', 'Date', 'AveT,Tx,Tn,Rain'],
];
const PERIODS = [
    'minute' => ['Y-m-d H:i:00', '%Y-%m-%d %H:%i:00', '+1 minute'],
    'hourly' => ['Y-m-d H:00:00', '%Y-%m-%d %H:00:00', '+1 hour'],
    'daily' => ['Y-m-d 00:00:00', '%Y-%m-%d 00:00:00', '+1 day'],
    'monthly' => ['Y-m-01 00:00:00', '%Y-%m-01 00:00:00', '+1 month'],
    'yearly' => ['Y-01-01 00:00:00', '%Y-01-01 00:00:00', '+1 year'],
];

function observation_request($input, $summary) {
    $allowed = ['station', 'fields', 'start', 'end'];
    if ($summary) $allowed[] = 'interval';
    if (array_diff(array_keys($input), $allowed) || array_filter($input, 'is_array')) {
        throw new InvalidArgumentException('Unexpected parameters. Use scalar values.');
    }
    $id = $input['station'] ?? 'sb';
    if (!isset(OBSERVATION_SOURCES[$id])) throw new InvalidArgumentException('Unknown station.');
    $station = array_column(station_catalogue(), null, 'id')[$id];
    $fields = explode(',', $input['fields'] ?? OBSERVATION_SOURCES[$id][2]);
    if (count($fields) > 6 || count(array_unique($fields)) !== count($fields) ||
        array_diff($fields, array_keys($station['fields']))) {
        throw new InvalidArgumentException('Select up to six distinct field names from this station.');
    }
    $dcRain = $id === 'dc' && in_array('Rain_mm', $fields, true);
    if ($dcRain && count($fields) !== 1) {
        throw new InvalidArgumentException('Request monthly DC Rain_mm separately from raw measurements.');
    }
    $interval = $summary ? ($input['interval'] ?? ($id === 'lcao' || $dcRain ? 'monthly' : 'daily')) : 'raw';
    if ($summary && !isset(PERIODS[$interval])) throw new InvalidArgumentException('Unknown interval.');
    $days = $summary || $dcRain || in_array($id, ['elsenburg', 'lcao', 'tnk'], true) ? 366 : HISTORY_DAYS;
    list($from, $to) = reading_range($input, $days, isset(GHCN_ARCHIVES[$id]));
    $start = $from->getTimestamp();
    $end = $to->getTimestamp();
    $cadence = $station['series'][0]['cadence'];
    if ($dcRain) {
        $cadence = 'monthly';
        $station['series'] = [['start' => '2014-04-01', 'end' => '2018-06-01',
            'cadence' => $cadence, 'license' => $station['license']]];
        $station['source_timezone'] = null;
    }
    $ghcn = $id === 'tnk' || ($id === 'elsenburg' && $start < strtotime('1995-09-01'));
    if ($id === 'elsenburg' && $ghcn && $end >= strtotime('1995-09-01')) {
        throw new InvalidArgumentException('Split Elsenburg sources at 1995-09-01 SAST.');
    }
    if (isset(GHCN_ARCHIVES[$id])) {
        $station['series'] = array_values(array_filter($station['series'], function ($period) use ($ghcn) {
            return ($period['license'] === GHCN_LICENSE) === $ghcn;
        }));
        $station['license'] = $station['series'][0]['license'];
    }
    if ($ghcn) {
        if (isset($input['fields']) && $fields !== ['Rain_mm']) {
            throw new InvalidArgumentException('Historical GHCN records have only Rain_mm.');
        }
        $fields = ['Rain_mm'];
    } elseif ($id === 'elsenburg') {
        if (in_array('Rain_mm', $fields, true)) {
            throw new InvalidArgumentException('Use Rain for Elsenburg from September 1995.');
        }
        unset($station['archive']);
        $station['access'] = ['/api/history/', '/api/summary/'];
        $change = strtotime('2012-05-01');
        if ($start < $change && $end >= $change) {
            throw new InvalidArgumentException('Split monthly and daily records at 2012-05-01 SAST.');
        }
        $cadence = $start < $change ? 'monthly' : 'daily';
    }
    if ($summary && (($cadence === 'monthly' && !in_array($interval, ['monthly', 'yearly'], true)) ||
        ($cadence === 'daily' && in_array($interval, ['minute', 'hourly'], true)))) {
        throw new InvalidArgumentException('Interval is finer than the source records.');
    }
    if ($summary && (($interval === 'minute' && $end - $start >= 86400) ||
        ($interval === 'hourly' && $end - $start >= 60 * 86400))) {
        throw new InvalidArgumentException('Use a coarser interval or fewer than 1441 buckets.');
    }
    $station['fields'] = array_intersect_key($station['fields'], array_flip($fields));
    return compact('id', 'station', 'ghcn', 'start', 'end', 'interval', 'cadence');
}

function observation_rows($db, $q) {
    list($table, $column) = OBSERVATION_SOURCES[$q['id']];
    $fields = $q['station']['fields'];
    $stamp = "`$column`";
    // Leave the filtered column bare for range indexes. DC stores UTC DATETIME.
    $offset = $q['id'] === 'dc' ? 7200 : 0;
    $local = $offset ? "DATE_ADD($stamp, INTERVAL 2 HOUR)" : $stamp;
    $bounds = [date('Y-m-d H:i:s', $q['start'] - $offset), date('Y-m-d H:i:s', $q['end'] - $offset)];
    $filter = "FROM `$table` WHERE $stamp BETWEEN ? AND ?";
    $lcao = $q['id'] === 'lcao';
    if ($lcao) {
        $filter .= ' AND Active=1';
        // A failed refresh across month-end must leave the last partial total provisional.
        $checked = "DATE_FORMAT(CheckedUTC, '%Y-%m-%dT%H:%i:%sZ')";
        $provisional = 'DATE_ADD(CheckedUTC, INTERVAL 2 HOUR) < DATE_ADD(MonthStart, INTERVAL 1 MONTH)';
    }
    if ($q['interval'] === 'raw') {
        $columns = '`' . implode('`,`', array_keys($fields)) . '`';
        if ($lcao) $columns .= ", ($provisional) AS provisional, $checked AS checked_at";
        $order = in_array($q['id'], ['sb', 'elsenburg', 'lcao'], true) ? $stamp : "$stamp, ID";
        $sql = "SELECT $local AS observed, $columns $filter ORDER BY $order LIMIT 11001";
    } else {
        $format = PERIODS[$q['interval']][1];
        $select = ["DATE_FORMAT($local, '$format') AS bucket", 'COUNT(*) AS samples',
            "COUNT(DISTINCT $stamp) AS unique_times"];
        if ($lcao) $select[] = "MAX($provisional) AS provisional, MIN($checked) AS checked_at";
        if ($q['cadence'] === 'variable') {
            $select[] = 'MIN(arcint) AS shortest, MAX(arcint) AS longest, COUNT(arcint) AS intervals';
        }
        foreach ($fields as $key => $field) {
            $name = "`$key`";
            $value = $name;
            if (in_array($key, ['Humidity', 'RH', 'outhum', 'inhum'], true)) {
                $value = "IF($name BETWEEN 0 AND 100, $name, NULL)";
            }
            $select[] = "COUNT($value) AS `n_$key`";
            $select[] = "MIN(IF($value IS NULL,NULL,$local)) AS `first_$key`";
            $select[] = "MAX(IF($value IS NULL,NULL,$local)) AS `last_$key`";
            if ($field['statistics'] === 'sum') {
                $select[] = "SUM(CAST($value AS DECIMAL(20,8))) AS `sum_$key`";
            } elseif ($field['statistics'] === 'min_mean_max') {
                $select[] = "MIN($value) AS `min_$key`, AVG($value) AS `mean_$key`, MAX($value) AS `max_$key`";
            }
        }
        $sql = 'SELECT ' . implode(', ', $select) . " $filter GROUP BY bucket ORDER BY bucket";
    }
    // Two Davis tables use TIMESTAMP. Match the local wall clock of the archives.
    $db->exec("SET SESSION time_zone = '+02:00', max_statement_time = 5");
    $stmt = $db->prepare($sql);
    $stmt->execute($bounds);
    return $stmt;
}

function expected_samples($q, $row, $start, $end) {
    switch ($q['cadence']) {
        case 'monthly':
            $first = $q['id'] !== 'elsenburg';
            $advance = $first ? '+1 month' : 'last day of next month';
            $day = strtotime(date($first ? 'Y-m-01' : 'Y-m-t', $start));
            if ($day < $start) $day = strtotime($advance, $day);
            $count = 0;
            while ($day <= $end) {
                ++$count;
                $day = strtotime($advance, $day);
            }
            return $count;
        case 'daily':
            $step = 86400;
            break;
        case 'minute':
            $step = 60;
            break;
        case 'variable':
            // Infer the nominal schedule only for whole days of a single cadence.
            if (!$row || $row['intervals'] !== $row['samples'] || $row['shortest'] !== $row['longest']
                || $row['shortest'] <= 0 || date('His', $start) !== '000000'
                || date('His', $end) !== '235959' || 1440 % (int)$row['shortest']) return null;
            $step = 60 * $row['shortest'];
            break;
        default:
            return null;
    }
    // Local midnight is the origin, including for date-only records.
    return (int)(floor(($end + 7200) / $step) - floor(($start + 7199) / $step));
}

// Feed the same period and coverage calculations as the database-backed stations.
function dc_rain_rows($q) {
    $archive = json_decode(file_get_contents(__DIR__ . '/../public/api/dc-rainfall.json'), true, 8, JSON_THROW_ON_ERROR);
    $buckets = [];
    foreach ($archive as $month => $amount) {
        $label = $month . '-01';
        $time = strtotime($label);
        if ($time < $q['start'] || $time > $q['end']) continue;
        if ($q['interval'] === 'raw') {
            yield ['time' => $label, 'values' => ['Rain_mm' => number_format($amount, 1, '.', '')]];
            continue;
        }
        $date = date(PERIODS[$q['interval']][0], $time);
        if (!isset($buckets[$date])) {
            $buckets[$date] = ['bucket' => $date, 'samples' => 0, 'sum_Rain_mm' => 0,
                'first_Rain_mm' => $label];
        }
        $bucket = &$buckets[$date];
        $bucket['unique_times'] = $bucket['n_Rain_mm'] = ++$bucket['samples'];
        $bucket['sum_Rain_mm'] += $amount;
        $bucket['last_Rain_mm'] = $label;
        unset($bucket);
    }
    yield from $buckets;
}

// Read the same normalized, date-ordered CSV that the download form delivers.
function ghcn_rows($q) {
    $file = GHCN_ARCHIVES[$q['id']];
    $zip = new ZipArchive();
    if ($zip->open(application_root() . '/resources/' . $file) !== true ||
        !($stream = $zip->getStream(basename($file, '.zip') . '.csv'))) {
        throw new ObservationError('Rainfall archive unavailable.', 503);
    }
    $from = date('Y-m-d', $q['start']);
    $to = date('Y-m-d', $q['end']);
    $buckets = [];
    try {
        fgets($stream);
        while (($line = fgets($stream)) !== false) {
            $label = substr($line, 0, 10);
            if ($label < $from) continue;
            if ($label > $to) break;
            if (strtotime($label) < $q['start']) continue;
            list(, $rain, $reported, $measurement, $quality, $source) = explode(',', rtrim($line));
            if ($q['interval'] === 'raw') {
                yield ['time' => $label, 'values' => ['Rain_mm' => $rain === '' ? null : $rain],
                    'reported_mm' => $reported, 'm_flag' => $measurement, 'q_flag' => $quality, 's_flag' => $source];
                continue;
            }
            $date = date(PERIODS[$q['interval']][0], strtotime($label));
            if (!isset($buckets[$date])) {
                $buckets[$date] = ['bucket' => $date, 'samples' => 0, 'n_Rain_mm' => 0, 'sum_Rain_mm' => 0];
            }
            $bucket = &$buckets[$date];
            $bucket['unique_times'] = ++$bucket['samples'];
            if ($rain !== '') {
                if (!$bucket['n_Rain_mm']++) $bucket['first_Rain_mm'] = $label;
                $bucket['sum_Rain_mm'] += $rain;
                $bucket['last_Rain_mm'] = $label;
            }
            unset($bucket);
        }
    } finally {
        fclose($stream);
        $zip->close();
    }
    yield from $buckets;
}

function database_summary_rows($stmt) {
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) yield $row;
}

function summary_periods($q, $rows) {
    list($format, , $advance) = PERIODS[$q['interval']];
    $cursor = strtotime(date($format, $q['start']));
    $row = $rows->current();
    while ($cursor <= $q['end']) {
        $next = strtotime($advance, $cursor);
        $start = max($q['start'], $cursor);
        $end = min($q['end'], $next - 1);
        $data = [];
        if ($row && $row['bucket'] === date('Y-m-d H:i:s', $cursor)) {
            $data = $row;
            $rows->next();
            $row = $rows->current();
        }
        $samples = (int)($data['samples'] ?? 0);
        $duplicates = $samples - (int)($data['unique_times'] ?? 0);
        $expected = expected_samples($q, $data, $start, $end);
        $values = [];
        foreach ($q['station']['fields'] as $key => $field) {
            $valid = (int)($data["n_$key"] ?? 0);
            $known = $expected && !$duplicates && $samples <= $expected;
            $item = [
                'valid' => $valid,
                'first' => $data["first_$key"] ?? null,
                'last' => $data["last_$key"] ?? null,
                'coverage_percent' => $known ? round(100 * $valid / $expected, 4) : null,
                'complete' => $known ? $valid === $expected : ($duplicates || !$valid || $valid < $samples ? false : null),
            ];
            if (!empty($data['provisional'])) $item['complete'] = false;
            $ops = ['sum' => ['sum'], 'min_mean_max' => ['min','mean','max'], 'availability' => []];
            foreach ($ops[$field['statistics']] as $op) {
                $item[$op] = $valid && !$duplicates ? round((float)$data[$op . '_' . $key], 8) : null;
            }
            $values[$key] = $item;
        }
        $period = ['start' => date('c', $start), 'end' => date('c', $end), 'samples' => $samples,
            'duplicates' => $duplicates, 'expected' => $expected, 'values' => $values];
        if (isset($data['provisional'])) {
            $period['provisional'] = (bool)$data['provisional'];
            $period['checked_at'] = $data['checked_at'];
        }
        yield $period;
        $cursor = $next;
    }
}

function raw_observations($stmt) {
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $timestamp = $row['observed'];
        $record = ['time' => $timestamp];
        if (isset($row['provisional'])) {
            $record['provisional'] = (bool)$row['provisional'];
            $record['checked_at'] = $row['checked_at'];
        }
        unset($row['observed'], $row['provisional'], $row['checked_at']);
        yield $record + ['values' => $row];
    }
}

class ObservationError extends RuntimeException {}

function observation_busy() {
    header('Retry-After: 10');
    throw new ObservationError('Temporarily busy. Retry in ten seconds.', 503);
}

// Limit the number of files even with many distinct queries or clients.
function check_read_rate() {
    $bucket = substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''), 0, 3);
    $handle = fopen(runtime_file('cache', "reads-$bucket.count"), 'c+');
    if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) observation_busy();
    $minute = intdiv(time(), 60);
    $previous = json_decode(stream_get_contents($handle), true);
    $count = ($previous[0] ?? null) === $minute ? $previous[1] : 0;
    if ($count >= 60) {
        header('Retry-After: ' . (60 - time() % 60));
        throw new ObservationError('Too many observation requests. Retry next minute.', 429);
    }
    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, json_encode([$minute, $count + 1]));
    fclose($handle);
}

function serve_observations($summary) {
    date_default_timezone_set('Africa/Johannesburg');
    try {
        $q = observation_request($_GET, $summary);
        check_read_rate();
        echo observation_json($q);
    } catch (InvalidArgumentException $e) {
        api_error(400, $e->getMessage());
    } catch (ObservationError $e) {
        api_error($e->getCode(), $e->getMessage());
    }
}

// Callers validate the query and charge the shared rate limit before entering.
function observation_json($q, $maxRows = 11000, $maxBytes = 4194304) {
    // GHCN labels are calendar days. Historical civil offsets (including DST)
    // would shift midnight away from the API's fixed SAST date convention.
    $zone = date_default_timezone_get();
    if ($q['ghcn']) date_default_timezone_set('Etc/GMT-2');
    try {
        return render_observations($q, $maxRows, $maxBytes);
    } finally {
        date_default_timezone_set($zone);
    }
}

function render_observations($q, $maxRows, $maxBytes) {
    $summary = $q['interval'] !== 'raw';
    $key = hash('sha256', 'v1' . json_encode($q, JSON_THROW_ON_ERROR));
    $file = runtime_file('cache', 'summary-' . substr($key, 0, 2) . '.json');
    $ttl = $q['end'] > time() - 86400 ? 60 : 900;
    if ($summary && is_file($file) && time() - filemtime($file) < $ttl) {
        $cached = file_get_contents($file);
        if (substr($cached, 0, 64) === $key) {
            header('X-Weather-Cache: hit');
            $body = substr($cached, 64);
            if (strlen($body) > $maxBytes ||
                ($maxRows < 1441 && count(json_decode($body, true, 32, JSON_THROW_ON_ERROR)['data']) > $maxRows)) {
                throw new ObservationError('Use fewer fields, a shorter range or a coarser interval.', 413);
            }
            return $body;
        }
    }
    $slot = try_slot('observations', 2);
    if (!$slot) observation_busy();
    try {
        if ($q['ghcn']) {
            $rows = ghcn_rows($q);
        } elseif ($q['id'] === 'dc' && $q['cadence'] === 'monthly') {
            $rows = dc_rain_rows($q);
        } else {
            $db = (new DatabaseConnector())->getConnection();
            $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            $stmt = observation_rows($db, $q);
            $rows = $summary ? database_summary_rows($stmt) : raw_observations($stmt);
        }
        if ($summary) $rows = summary_periods($q, $rows);
        $content = '';
        $latest = null;
        foreach ($rows as $i => $row) {
            if ($summary) {
                // Different fields can end at different times in a bucket.
                $latest = max($latest, ...array_column($row['values'], 'last'));
            } else {
                $latest = $row['time'];
            }
            $content .= ($i ? ',' : '') . json_encode($row, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($i >= $maxRows || strlen($content) > $maxBytes) {
                throw new ObservationError('Use fewer fields, a shorter range or a coarser interval.', 413);
            }
        }
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) == 1969) {
            header('Retry-After: 10');
            throw new ObservationError('Query timed out. Request a smaller time range.', 503);
        }
        throw $e;
    }
    $metadata = ['station' => $q['station'], 'timezone' => $q['ghcn'] ? '+02:00' : 'Africa/Johannesburg',
        'start' => date('c', $q['start']), 'end' => date('c', $q['end']),
        'cadence' => $q['cadence'], 'interval' => $q['interval'], 'generated_at' => date('c'),
        'latest_in_range' => $latest,
        'age_seconds_at_generation' => $latest === null || $q['station']['source_timezone'] === null ? null : time() - strtotime($latest)];
    $body = substr(json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), 0, -1)
        . ',"data":[' . $content . ']}';
    if (strlen($body) > $maxBytes) {
        throw new ObservationError('Use fewer fields, a shorter range or a coarser interval.', 413);
    }
    if ($summary && strlen($body) <= 262144) publish_cache($file, $key . $body);
    return $body;
}
