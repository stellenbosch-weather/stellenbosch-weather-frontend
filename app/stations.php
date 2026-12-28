<?php
require_once __DIR__ . '/archives.php';
const GHCN_LICENSE = 'https://creativecommons.org/publicdomain/zero/1.0/';
const GHCN_SOURCE = 'https://registry.opendata.aws/noaa-ghcn/';

// Provenance belongs to a series. Elsenburg has two independent providers.
function series_origin($station, $ghcn) {
    $id = $station['id'];
    if ($ghcn) {
        $code = basename(GHCN_ARCHIVES[$id], '.zip');
        return [
            'provider' => 'NOAA GHCN-Daily',
            'url' => 'https://noaa-ghcn-pds.s3.amazonaws.com/csv/by_station/' . $code . '.csv',
            'citation' => "Menne et al. (2012), GHCN-Daily, $code, doi:10.7289/V5D21VHZ",
            'retrieved' => '2026-12-28',
            'processing' => 'Rainfall converted to mm. Missing days omitted. Failed values retained only in Reported_mm.',
        ];
    }
    if ($id === 'lcao') {
        return ['provider' => 'La Colline Observatory', 'url' => $station['source_url'],
            'citation' => 'La Colline Observatory, monthly rainfall totals, Stellenbosch',
            'retrieved' => null, 'processing' => 'Monthly totals as published. Check checked_at and provisional on each record. Confirm reuse terms with LCAO.'];
    }
    $provider = $id === 'sb' ? 'Stellenbosch University, Mechanical and Mechatronic Engineering' : $station['name'];
    return ['provider' => $provider, 'url' => null,
        'citation' => $provider . ($id === 'sb' ? ', Sonbesie' : '') . ', weather records via Stellenbosch Weather',
        'retrieved' => null, 'processing' => $id === 'dc' ? 'UTC converted to SAST. Rain_mm is reconstructed from the cumulative counter.' : 'Station records. See quality notes for limitations.'];
}


// Only expose calculations supported by the field definition. Unverified
// counters, compass directions and diagnostic codes still have availability.
function station_statistics($id, $key) {
    $means = [
        'sb' => ['AirTC_Avg', 'RH', 'WS_ms_S_WVT', 'BP_mB_Avg', 'SunWM_Avg',
                 'ShadowbandWM_Avg', 'UVA_Avg', 'UVB_Avg'],
        'dc' => ['Temperature', 'Humidity', 'Barometer', 'WindAvg'],
        'rm' => ['Temperature', 'Humidity'],
        'elsenburg' => ['AveT', 'Tx', 'Tn', 'U2'],
    ];
    if ((in_array($id, ['lcao', 'dc', 'tnk', 'elsenburg'], true) && $key === 'Rain_mm') ||
        ($id === 'sb' && $key === 'Rain_1_Tot') ||
        ($id === 'rm' && in_array($key, ['Rain_mm', 'Tips'], true))) {
        return 'sum';
    }
    $davis = ['tempout', 'outhum', 'dew', 'windspeed', 'bar', 'intemp', 'inhum', 'solarrad'];
    return in_array($key, $means[$id] ?? $davis, true) ? 'min_mean_max' : 'availability';
}

function station_catalogue() {
    $davis = [
        'tempout' => ['Outdoor temperature', '°C'],
        'hitemp' => ['Interval maximum temperature', '°C'],
        'lowtemp' => ['Interval minimum temperature', '°C'],
        'outhum' => ['Outdoor relative humidity', '%'],
        'dew' => ['Dew point', '°C'],
        'windspeed' => ['Wind speed', 'km/h'],
        'direction' => ['Wind direction', 'compass point'],
        'windrun' => ['Wind run', 'km'],
        'hispeed' => ['Peak wind speed', 'km/h'],
        'hidir' => ['Peak wind direction', 'compass point'],
        'windchill' => ['Wind chill', '°C'],
        'heatindex' => ['Heat index', '°C'],
        'bar' => ['Barometric pressure', 'hPa'],
        'rain' => ['Rainfall', 'mm'],
        'rainrate' => ['Rain rate', 'mm/h'],
        'heatDD' => ['Heating degree days', '°C·day'],
        'coolDD' => ['Cooling degree days', '°C·day'],
        'intemp' => ['Indoor temperature', '°C'],
        'inhum' => ['Indoor humidity', '%'],
        'indew' => ['Indoor dew point', '°C'],
        'inheat' => ['Indoor heat index', '°C'],
        'inemc' => ['Indoor equilibrium moisture content', null],
        'inairdensity' => ['Indoor air density', null],
        'windsamp' => ['Wind samples per interval', 'count'],
        'windtx' => ['Wind transmitter channel', null],
        'ISSrecept' => ['Wireless reception', '%'],
        'arcint' => ['Archive interval', 'min'],
    ];
    $solar = [
        'THSWindex' => ['Temperature, humidity, sun and wind index', '°C'],
        'solarrad' => ['Solar irradiance', 'W/m²'],
        'solarenergy' => ['Solar energy', 'Ly'],
        'hisolarrad' => ['Peak solar radiation', null],
        'UV' => ['UV index', 'index'],
        'UVdose' => ['UV dose', 'MED'],
        'hiUV' => ['Peak UV index', 'index'],
        'ET' => ['Evapotranspiration', 'mm'],
    ];
    $thw = ['Temperature, humidity and wind index', '°C'];
    $registry = json_decode(file_get_contents(__DIR__ . '/station-registry.json'), true, 8, JSON_THROW_ON_ERROR);
    $interval = 'Read arcint for each record. Davis archives include 1, 10 and 15 minute intervals.';
    $stations = [
        'sb' => [
            'comment' => 'Solar and weather sensors.',
            'series' => [['2010-05-24', null, 'minute']],
            'archive' => 'sb20102020',
            'quality' => 'Sun and shadow sensors changed from CMP6 to CMP11 on 6 February 2012. Rainfall is reliable from the first recorded rain measurements in October 2026. Earlier records lack rainfall. Verify the scale of tracker and shadow channels before comparing irradiance.',
            'fields' => [
                'Date' => ['Local sample date', 'YYYY-MM-DD'],
                'Time' => ['Local sample time', 'HH:MM:SS'],
                'TimeStamp' => ['Local date and time', 'YYYY-MM-DD HH:MM:SS'],
                'Record' => ['Logger counter, resets on reprogramming', null],
                'AirTC_Avg' => ['Mean air temperature', '°C'],
                'RH' => ['Relative humidity sample', '%'],
                'WS_ms_S_WVT' => ['Mean wind speed', 'm/s'],
                'WindDir_D1_WVT' => ['Mean wind direction', '°'],
                'WindDir_SD1_WVT' => ['Wind direction standard deviation', '°'],
                'BP_mB_Avg' => ['Mean barometric pressure', 'hPa'],
                'Rain_1_Tot' => ['Rain during this minute', 'mm'],
                'Rain_1_Accumulated' => ['Accumulated rain, reset period unverified', 'mm'],
                'TrackerWM_Avg' => ['Mean direct irradiance, tracker 1', null],
                'Tracker2WM_Avg' => ['Mean direct irradiance, tracker 2', null],
                'ShadowWM_Avg' => ['Mean shaded irradiance', null],
                'SunWM_Avg' => ['Mean global irradiance', 'W/m²'],
                'ShadowbandWM_Avg' => ['Mean shadowband irradiance', 'W/m²'],
                'DNICalc_Avg' => ['Calculated direct normal irradiance', null],
                'UVA_Avg' => ['Mean ultraviolet A irradiance', 'W/m²'],
                'UVB_Avg' => ['Mean ultraviolet B irradiance', 'W/m²'],
                'BattV_Min' => ['Minimum battery voltage', 'V'],
                'Batt24V_Min' => ['Minimum 24 V supply voltage', 'V'],
            ],
        ],
        'mm' => [
            'name' => 'M&M original', 'comment' => 'Extra solar and UV sensors.',
            'series' => [['2008-09-03', '2013-07-26', 'variable']],
            'archive' => 'mm', 'quality' => $interval . ' Includes solar and UV sensors.',
            'fields' => $davis + $solar + ['THW' => $thw],
        ],
        'ee' => [
            'comment' => 'No solar sensor. Intermittent reception.',
            'series' => [['2010-04-01', '2013-08-19', 'variable']],
            'archive' => 'ee', 'quality' => 'Intermittent wireless reception. No solar sensor. ' . $interval,
            'fields' => $davis + ['THWindex' => $thw],
        ],
        'mr' => [
            'name' => 'M&M replacement', 'comment' => 'Replacement weather station.',
            'series' => [['2014-05-13', '2016-05-27', 'variable']],
            'archive' => 'mr', 'quality' => 'Separate instrument from M&M original. ' . $interval,
            'fields' => $davis + $solar + ['THWindex' => $thw,
                'temp2nd' => ['Secondary temperature', null], 'hum2nd' => ['Secondary humidity', null]],
        ],
        'dc' => [
            'accuracy' => 'Low', 'comment' => 'Inadequate radiation shielding may bias temperature.',
            'series' => [['2014-02-03', '2023-04-14', 'approximately one minute']],
            'archive' => 'dc',
            'quality' => 'Low accuracy. Inadequate radiation shielding may bias temperature. Source timestamps use UTC. Rain_mm is an approximate monthly reconstruction from the cumulative Rain counter. Request it alone. Units are inferred. Missing or unreliable months are omitted. Raw counter fields are unchanged.',
            'fields' => [
                'Humidity' => ['Humidity', null], 'CanadianHumidityIndex' => ['Humidity index', null],
                'Temperature' => ['Air temperature', null], 'ApparentTemp' => ['Apparent temperature', null],
                'USAHeatIndex' => ['Heat index', null], 'DewPoint' => ['Dew point', null],
                'Barometer' => ['Pressure', null], 'BarometerTrend' => ['Pressure trend', null],
                'WindAvg' => ['Average wind speed', null], 'WindGust' => ['Wind gust', null],
                'WindDir' => ['Wind direction', null], 'WindChill' => ['Wind chill', null],
                'Rain_mm' => ['Monthly rainfall from the Rain counter, first day of month in SAST', 'mm'],
                'Rain' => ['Rain counter', null], 'RainHr' => ['Hourly rain', null],
                'RainDay' => ['Daily rain', null], 'SolarRad' => ['Solar radiation', null],
                'UV' => ['Ultraviolet reading', null],
            ],
        ],
        'rm' => [
            'name' => 'R-M research rainmeter', 'instrument' => 'Custom hand-calibrated gauge',
            'accuracy' => 'Uncertain', 'comment' => 'Experimental station with gaps and duplicate timestamps.',
            'series' => [['2014-01-08', '2015-02-11', 'approximately one minute']],
            'quality' => 'Experimental research station. Accuracy is uncertain. There are long gaps, duplicate timestamps and suspect temperature and humidity values. The radiation shield changed on 20 March 2014. Stored rain equals 1.51 mm per tip. Physical calibration is unverified.',
            'fields' => [
                'Tips' => ['Tips in the preceding minute', 'count'],
                'Rain_mm' => ['Recorded interval rain', 'mm'],
                'Rate' => ['Tip rate', 'tips/h'], 'Rate_mm_h' => ['Rain intensity', 'mm/h'],
                'Temperature' => ['Temperature', null], 'RawHumidity' => ['Raw humidity signal', null],
                'Humidity' => ['Humidity', null],
            ],
        ],
        'lcao' => [
            'code' => 'LCAO', 'accuracy' => 'Unknown', 'comment' => 'Monthly rainfall. The current month is provisional.',
            'name' => 'La Colline Observatory (LCAO)', 'location' => 'La Colline, Stellenbosch',
            'instrument' => 'Manual rain gauge',
            'source_url' => 'https://www.weather.lcao.co.za/index.php/Special_WeatherStatsRainfall',
            'series' => [['2004-08-01', null, 'monthly']],
            'quality' => 'Monthly rainfall supplied by La Colline Observatory. Dates label the first day of each month. Open months are provisional. January to July 2004 lack confirmed coverage. Credit LCAO and check reuse terms with the observatory.',
            'fields' => ['Rain_mm' => ['Monthly rainfall', 'mm']],
        ],
        'tnk' => [
            'code' => 'TNK', 'accuracy' => 'Unknown', 'comment' => 'Daily rainfall.',
            'name' => 'Stellenbosch (TNK)', 'location' => 'Stellenbosch, Western Cape (33.93° S, 18.87° E, 122 m)',
            'instrument' => 'Rain gauge', 'archive' => 'tnk',
            'series' => [['1878-10-01', '1985-12-31', 'daily']],
            'quality' => 'TNK means Tronk (jail). NOAA GHCN-Daily SF000216550 coordinates are approximate. The exact gauge site and any moves are unverified. Missing dates are omitted.',
            'fields' => ['Rain_mm' => ['Daily rainfall', 'mm']],
        ],
        'elsenburg' => [
            'code' => 'Elsenburg', 'accuracy' => 'Unknown', 'comment' => 'Monthly through April 2012, then daily.',
            'archive' => 'elsenburg',
            'name' => 'Elsenburg', 'location' => 'Elsenburg, Western Cape',
            'instrument' => 'Professional agricultural weather station',
            'series' => [['1903-01-01', '1950-12-31', 'daily'], ['1968-01-01', '1989-08-31', 'daily'],
                         ['1995-09-30', '2012-04-30', 'monthly'], ['2012-05-01', '2014-06-30', 'daily']],
            'quality' => 'NOAA GHCN-Daily SF000215910 provides Rain_mm only through August 1989. The flagged 24 January 1903 value is excluded. From September 1995 use Rain. Monthly records use month-end dates. April 1998, December 1999 through March 2001 and September 2013 are missing. Some zeros may be placeholders. Units and aggregation methods need confirmation.',
            'fields' => [
                'Rain_mm' => ['Daily rainfall (NOAA only, through August 1989)', 'mm'],
                'Tx' => ['Maximum temperature statistic', null], 'Tn' => ['Minimum temperature statistic', null],
                'AveT' => ['Average temperature', null], 'Rain' => ['Rainfall', null],
                'Rs' => ['Solar radiation', null], 'U2' => ['Wind speed', null],
                'RHx' => ['Maximum humidity', null], 'RHn' => ['Minimum humidity', null],
                'AveRH' => ['Average humidity', null], 'ET0' => ['Reference evapotranspiration', null],
                'HU' => ['Heat units', null], 'CU' => ['Chill units', null], 'DPCU' => ['Chill index', null],
                'VP' => ['Vapour pressure', null], 'SVP' => ['Saturation vapour pressure', null],
                'VPD' => ['Vapour pressure deficit', null], 'FD' => ['Unverified flag', null],
                'UMax' => ['Wind field, all zeros', null], 'UHr' => ['Wind field, all zeros', null],
                'Batt' => ['Battery field, all zeros', null],
            ],
        ],
    ];
    $catalogue = [];
    foreach ($stations as $id => $station) {
        // Reviewed public corrections take precedence over historical registry ratings.
        $station += $registry[$id] ?? [];
        $station['id'] = $id;
        $pddl = 'https://weather.sun.ac.za/docs/ODC_PDDL.pdf';
        $station['license'] = in_array($id, ['lcao', 'elsenburg'], true) ? null : ($id === 'tnk' ? GHCN_LICENSE : $pddl);
        $station['source_timezone'] = $id === 'dc' ? 'UTC' : (in_array($id, ['elsenburg', 'lcao', 'tnk'], true) ? null : 'Africa/Johannesburg');
        $station['access'] = isset($station['archive']) ? ['/download/'] : [];
        $station['access'][] = '/api/history/';
        $station['access'][] = '/api/summary/';
        if ($id === 'sb') $station['access'][] = '/api/current/';
        foreach ($station['series'] as &$series) {
            list($start, $end, $cadence) = $series;
            $ghcn = $id === 'tnk' || ($id === 'elsenburg' && $start < '1995-09-01');
            $license = $ghcn ? GHCN_LICENSE : ($id === 'elsenburg' ? $pddl : $station['license']);
            $series = compact('start', 'end', 'cadence', 'license');
            $series['origin'] = series_origin($station, $ghcn);
            if (isset($station['archive']) && ($id !== 'elsenburg' || $ghcn)) {
                $series['archive'] = $station['archive'];
            }
            if ($ghcn) $series['source_url'] = GHCN_SOURCE;
        }
        unset($series);
        foreach ($station['fields'] as $key => $pair) {
            $station['fields'][$key] = ['description' => $pair[0], 'unit' => $pair[1],
                'statistics' => station_statistics($id, $key)];
        }
        $catalogue[] = $station;
    }
    return $catalogue;
}
