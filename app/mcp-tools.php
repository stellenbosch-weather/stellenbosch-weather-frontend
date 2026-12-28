<?php
require_once __DIR__ . '/observations.php';
require_once __DIR__ . '/current.php';

const WEATHER_URL = 'https://weather.sun.ac.za';
const MCP_DATES = '^([0-9]{4}-[0-9]{2}-[0-9]{2})(T[0-9]{2}:[0-9]{2}:[0-9]{2}(Z|[+-][0-9]{2}:[0-9]{2}))?$';

function mcp_object($properties, $required = null) {
    return ['type' => 'object', 'properties' => (object)$properties,
        'required' => $required ?? array_keys($properties), 'additionalProperties' => false];
}

// Tool schemas must stand alone, including nested station and statistic definitions.
function mcp_schema($node, $schemas) {
    if (is_object($node)) return (object)mcp_schema((array)$node, $schemas);
    if (!is_array($node)) return $node;
    if (isset($node['$ref'])) return mcp_schema($schemas[basename($node['$ref'])], $schemas);
    foreach ($node as $key => $value) $node[$key] = mcp_schema($value, $schemas);
    return $node;
}

function weather_tools() {
    $spec = json_decode(file_get_contents(__DIR__ . '/../public/api/openapi.json'), true, 64, JSON_THROW_ON_ERROR);
    $schemas = $spec['components']['schemas'];
    $station = $schemas['Station'];
    $id = $station['properties']['id'];
    $text = ['type' => 'string'];
    $source = ['source' => $text];
    $date = $text + ['pattern' => MCP_DATES, 'description' => 'Inclusive YYYY-MM-DD in South Africa or ISO timestamp with seconds and offset.'];
    $query = ['station_id' => $id, 'start' => $date, 'end' => $date,
        'cursor' => $text + ['description' => 'Repeat the same query with next_cursor until null.'],
        'fields' => ['type' => 'array', 'items' => $text, 'minItems' => 1,
            'uniqueItems' => true, 'description' => 'Exact names from list_measurements.']];
    $required = ['station_id', 'start', 'end', 'fields'];
    $tools = [];
    $add = function ($name, $description, $input, $output) use (&$tools, $source, $schemas) {
        $output['properties'] = (array)$output['properties'] + $source;
        if (!in_array('source', $output['required'], true)) $output['required'][] = 'source';
        $tools[$name] = ['name' => $name, 'description' => $description, 'inputSchema' => $input,
            'outputSchema' => mcp_schema($output, $schemas),
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false,
                'idempotentHint' => true, 'openWorldHint' => false]];
    };
    $brief = array_intersect_key($station['properties'], array_flip(['id', 'name', 'location', 'series', 'quality']));
    $add('list_stations', 'Find stations by calendar year and measurement name or description. Coverage can have gaps. Never combine stations silently.',
        mcp_object(['year' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999],
            'measurement' => $text + ['minLength' => 1]], []),
        mcp_object(['stations' => ['type' => 'array', 'items' => mcp_object($brief)]]));
    $select = mcp_object(['station_id' => $id]);
    $add('get_station_information', 'Get station location, instrument, date ranges, quality, licence and access links. Bulk exports require the download form.',
        $select, mcp_object(['station' => $station, 'downloads' => $text]));
    $add('list_measurements', 'List exact fields, units and statistics for one station. A null unit is unknown or inapplicable. Availability fields have no derived totals.',
        $select, mcp_object(['station_id' => $id, 'quality' => $text, 'fields' => $station['properties']['fields'],
            'series' => $station['properties']['series']]));
    $add('get_current_weather', 'Latest Sonbesie observation only, with local daily extrema and rain. Always report observation time and flag stale data.',
        mcp_object([], []), mcp_object(['station' => $station, 'timezone' => $text,
            'age_seconds' => ['type' => 'integer'], 'stale' => ['type' => 'boolean'],
            'reading' => ['type' => 'object', 'additionalProperties' => ['type' => ['string', 'number', 'null']]],
            'daily_units' => ['type' => 'object', 'additionalProperties' => $text]]));
    $add('get_weather_history', 'Read observations in SAST. Cite origin and follow next_cursor until null. Use summaries for aggregates.',
        mcp_object($query, $required), $schemas['RawSeries']);
    $query['interval'] = $schemas['SummarySeries']['properties']['interval'];
    $add('get_weather_summary', 'Summarise any date range. Cite origin and follow next_cursor until null. Report valid counts and coverage. Null is unknown, never zero. Sum sb Rain_1_Tot, rm Rain_mm or Tips, and Rain_mm for tnk, pre-1995 elsenburg, lcao or dc. Request dc Rain_mm alone. LCAO and reconstructed DC totals use month starts and monthly or yearly intervals. Split Elsenburg at 1995-09-01 and 2012-05-01.',
        mcp_object($query, $required), $schemas['SummarySeries']);
    return $tools;
}

function mcp_bound($value, $end) {
    if (!preg_match('/' . MCP_DATES . '/D', $value)) throw new InvalidArgumentException('Use YYYY-MM-DD or ISO timestamps with seconds and an offset.');
    if (strlen($value) === 10) $value .= $end ? 'T23:59:59+02:00' : 'T00:00:00+02:00';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count'])) ||
        !preg_match('/(Z|[+-](?:0[0-9]|1[0-4]):[0-5][0-9])$/D', $value)) {
        throw new InvalidArgumentException('Invalid calendar date, time or offset.');
    }
    return $date->getTimestamp();
}

function mcp_validate_arguments($args, $schema) {
    $properties = (array)$schema['properties'];
    if (array_diff_key($args, $properties) || array_diff($schema['required'], array_keys($args))) {
        throw new InvalidArgumentException('Check the required and allowed arguments in tools/list.');
    }
    foreach ($args as $key => $value) {
        $rule = $properties[$key];
        if (isset($rule['enum']) && !in_array($value, $rule['enum'], true)) {
            throw new InvalidArgumentException("Invalid $key. Choose " . implode(', ', $rule['enum']) . '.');
        }
        if ($rule['type'] === 'number' && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException("Provide a number for $key.");
        }
        if ($rule['type'] === 'integer' && (!is_int($value) || $value < $rule['minimum'] || $value > $rule['maximum'])) {
            throw new InvalidArgumentException("Invalid $key range.");
        }
        if ($rule['type'] === 'string' && (!is_string($value) || trim($value) === '' ||
            (isset($rule['maxLength']) && preg_match_all('/./us', $value) > $rule['maxLength']))) {
            throw new InvalidArgumentException("Invalid $key string.");
        }
        if ($rule['type'] === 'array') {
            if (!is_array($value) || !$value) {
                throw new InvalidArgumentException('Select at least one field.');
            }
            foreach ($value as $field) {
                if (!is_string($field) || strpos($field, ',') !== false) throw new InvalidArgumentException('Use individual field names.');
            }
        }
    }
}

function mcp_weather_result($name, $args) {
    $stations = array_column(station_catalogue(), null, 'id');
    $station = $stations[$args['station_id'] ?? 'sb'];
    $source = WEATHER_URL . '/api/#' . $station['id'];
    if ($name === 'list_stations') {
        $matches = [];
        foreach ($stations as $s) {
            if (isset($args['year'])) {
                $year = $args['year'];
                if (!array_filter($s['series'], function ($period) use ($year) {
                    return $year >= (int)substr($period['start'], 0, 4)
                        && $year <= (int)substr($period['end'] ?? date('Y-m-d'), 0, 4);
                })) continue;
            }
            if (isset($args['measurement'])) {
                $found = false;
                foreach ($s['fields'] as $key => $field) {
                    if (stripos($key . ' ' . $field['description'], trim($args['measurement'])) !== false) $found = true;
                }
                if (!$found) continue;
            }
            $matches[] = array_intersect_key($s, array_flip(['id', 'name', 'location', 'series', 'quality']));
        }
        return ['stations' => $matches, 'source' => WEATHER_URL . '/api/stations/'];
    }
    if ($name === 'get_station_information') {
        return ['station' => $station, 'downloads' => $station['source_url'] ?? (isset($station['archive']) ? WEATHER_URL . '/download/#archives' : $source), 'source' => $source];
    }
    if ($name === 'list_measurements') {
        return ['station_id' => $station['id'], 'quality' => $station['quality'], 'fields' => $station['fields'],
            'series' => $station['series'], 'source' => $source];
    }
    if ($name === 'get_current_weather') {
        $slot = try_slot('observations', 2);
        if (!$slot) observation_busy();
        $db = (new DatabaseConnector())->getConnection();
        $db->exec('SET SESSION max_statement_time = 5');
        $reading = current_conditions($db);
        if (!$reading) throw new ObservationError('No current Sonbesie observation available.', 404);
        $age = time() - strtotime($reading['TimeStamp']);
        $daily = ['min_temp' => '°C', 'max_temp' => '°C', 'min_temp_time' => 'SAST',
            'max_temp_time' => 'SAST', 'rain_today' => 'mm'];
        return ['station' => $station, 'timezone' => 'Africa/Johannesburg', 'age_seconds' => $age,
            'stale' => $age >= 300 || $age < -60, 'reading' => array_intersect_key($reading, $station['fields'] + $daily),
            'daily_units' => $daily, 'source' => WEATHER_URL . '/api/current/'];
    }
    $summary = $name === 'get_weather_summary';
    $input = ['station' => $station['id'], 'fields' => implode(',', $args['fields']),
        'start' => mcp_bound($args['start'], false), 'end' => mcp_bound($args['end'], true)];
    if ($summary && isset($args['interval'])) $input['interval'] = $args['interval'];
    if (isset($args['cursor'])) $input['cursor'] = $args['cursor'];
    $query = observation_request($input, $summary);
    $json = observation_json($query, 49152);
    $result = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    $result['source'] = WEATHER_URL . ($summary ? '/api/summary/?' : '/api/history/?') . http_build_query($input);
    return $result;
}
