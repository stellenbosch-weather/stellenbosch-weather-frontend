<?php
const HISTORY_DAYS = 7;
const EXPORT_DAYS = 93;
const GHCN_ARCHIVES = [
    'tnk' => 'SF000216550.zip',
    'elsenburg' => 'SF000215910.zip',
];
const ARCHIVES = GHCN_ARCHIVES + [
    'dc' => 'Weather_decingel.zip',
    'mr' => 'Weather_mmroof.zip',
    'ee' => 'WeatherEE.zip',
    'mm' => 'WeatherMM.zip',
    'sb20102020' => 'SB_TMin_2010-2020.zip'
];

function reading_range($input, $days, $historical = false) {
    $times = [];
    foreach (['start', 'end'] as $key) {
        $value = $input[$key] ?? null;
        if ((!is_string($value) && !is_int($value)) ||
            !preg_match($historical ? '/^-?[0-9]{1,10}$/D' : '/^[0-9]{1,10}$/D', (string)$value)) {
            throw new InvalidArgumentException('Invalid timestamp values provided.');
        }
        $times[] = (int)$value;
    }
    list($start, $end) = $times;
    if ($start > $end) {
        throw new InvalidArgumentException('Start date must be on or before end date.');
    }
    if ($end - $start > $days * 86400) {
        throw new InvalidArgumentException("Choose an ordered range of at most $days days.");
    }
    return [(new DateTime())->setTimestamp($start), (new DateTime())->setTimestamp($end)];
}

function download_request($body) {
    $request = json_decode($body, true, 4);
    if (!is_array($request) || ($request['agree'] ?? null) !== 'yes') {
        throw new InvalidArgumentException('Provide valid JSON and agree to the download terms.');
    }
    $email = $request['email'] ?? null;
    if (!is_string($email) || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('A valid email address is required.');
    }
    if (array_key_exists('file', $request)) {
        if (count($request) !== 3 || !is_string($request['file']) || !isset(ARCHIVES[$request['file']])) {
            throw new InvalidArgumentException('Select one archive.');
        }
    } else {
        reading_range($request, EXPORT_DAYS);
        if (count($request) !== 4) {
            throw new InvalidArgumentException('Unexpected download parameters.');
        }
    }
    return $request;
}
