<?php
// File names and column mappings are trusted catalogue configuration, never request parameters.
// Files are ordered by local calendar date. Empty cells mean missing observations.
function csv_observations($q, $file, $dateColumn, $columns, $attributes = []) {
    $path = application_root() . '/resources/' . $file;
    $zip = null;
    if (substr($file, -4) === '.zip') {
        $zip = new ZipArchive();
        $stream = $zip->open($path) === true ? $zip->getStream(basename($file, '.zip') . '.csv') : false;
    } else {
        $stream = fopen($path, 'rb');
    }
    if (!$stream) throw new ObservationError('Observation file unavailable.', 503);
    try {
        $header = fgetcsv($stream);
        $required = array_merge([$dateColumn], array_values($columns), array_values($attributes));
        if (!$header || array_diff($required, $header) || count(array_unique($header)) !== count($header)) {
            throw new ObservationError('Unexpected observation columns.', 503);
        }
        $from = date('Y-m-d', $q['start']);
        $to = date('Y-m-d', $q['end']);
        while (($cells = fgetcsv($stream)) !== false) {
            if (count($cells) !== count($header)) throw new ObservationError('Malformed observation.', 503);
            $row = array_combine($header, $cells);
            $label = $row[$dateColumn];
            if ($label < $from) continue;
            if ($label > $to) break;
            if ($label === $from && strtotime($label) < $q['start']) continue;
            $record = ['time' => $label, 'values' => []];
            foreach ($q['station']['fields'] as $key => $field) {
                $value = $row[$columns[$key]];
                $record['values'][$key] = $value === '' ? null : $value;
            }
            foreach ($attributes as $key => $column) $record[$key] = $row[$column];
            yield $record;
        }
    } finally {
        fclose($stream);
        if ($zip) $zip->close();
    }
}

function dc_months($q) {
    $archive = json_decode(file_get_contents(__DIR__ . '/../public/api/dc-rainfall.json'), true, 8, JSON_THROW_ON_ERROR);
    foreach ($archive as $month => $amount) {
        $label = $month . '-01';
        $time = strtotime($label);
        if ($time < $q['start'] || $time > $q['end']) continue;
        yield ['time' => $label, 'values' => ['Rain_mm' => number_format($amount, 1, '.', '')]];
    }
}

// Stream one calendar bucket at a time, in the same shape as observation_rows().
function file_rows($q, $records) {
    if ($q['interval'] === 'raw') {
        yield from $records;
        return;
    }
    $bucket = null;
    $previous = null;
    foreach ($records as $record) {
        $label = $record['time'];
        $date = date(PERIODS[$q['interval']][0], strtotime($label));
        if (!$bucket || $bucket['bucket'] !== $date) {
            if ($bucket) yield $bucket;
            $bucket = ['bucket' => $date, 'samples' => 0, 'unique_times' => 0];
        }
        ++$bucket['samples'];
        if ($label !== $previous) ++$bucket['unique_times'];
        $previous = $label;
        foreach ($record['values'] as $key => $value) {
            if ($value === null) continue;
            $op = $q['station']['fields'][$key]['statistics'];
            $count = ($bucket["n_$key"] ?? 0) + 1;
            $bucket["n_$key"] = $count;
            if ($count === 1) $bucket["first_$key"] = $label;
            $bucket["last_$key"] = $label;
            if ($op === 'availability') continue;
            if (!is_numeric($value)) throw new ObservationError('Invalid measurement.', 503);
            $bucket["sum_$key"] = ($bucket["sum_$key"] ?? 0) + $value;
            if ($op === 'min_mean_max') {
                $bucket["min_$key"] = min($bucket["min_$key"] ?? $value, $value);
                $bucket["max_$key"] = max($bucket["max_$key"] ?? $value, $value);
                $bucket["mean_$key"] = $bucket["sum_$key"] / $count;
            }
        }
    }
    if ($bucket) yield $bucket;
}

function ghcn_rows($q) {
    return file_rows($q, csv_observations($q, GHCN_ARCHIVES[$q['id']], 'Date', ['Rain_mm' => 'Rain_mm'],
        ['reported_mm' => 'Reported_mm', 'm_flag' => 'M_FLAG', 'q_flag' => 'Q_FLAG', 's_flag' => 'S_FLAG']));
}
