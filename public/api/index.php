<?php
require_once __DIR__ . '/../../app/stations.php';
$stations = station_catalogue();
$base = 'https://weather.sun.ac.za';
function escape($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
function example_path($path, $station, $period) {
    if ($path === '/api/current/') return $path;
    $start = strtotime($period['start'] . ' 00:00:00 +0200');
    $params = ['station' => $station['id'], 'start' => $start, 'end' => $start + 86399];
    if ($path === '/api/summary/') {
        $params['interval'] = $period['cadence'] === 'monthly' ? 'monthly' : 'daily';
    }
    return $path . '?' . http_build_query($params);
}
$datasets = [];
foreach ($stations as $s) {
    foreach ($s['series'] as $period) {
        $url = $base . '/api/#' . $s['id'];
        $dataset = [
            '@type' => 'Dataset',
            '@id' => $url . '-' . $period['start'],
            'url' => $url,
            'name' => $s['name'] . ' weather observations (' . $period['cadence'] . ')',
            'description' => $s['instrument'] . ' at ' . $s['location'] . '. Recording interval — ' . $period['cadence'] . '. ' . $s['quality'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Stellenbosch University'],
            'license' => $period['license'],
            'spatialCoverage' => ['@type' => 'Place', 'name' => $s['location'] . ', South Africa'],
            'temporalCoverage' => $period['start'] . '/' . ($period['end'] ?? '..'),
            'variableMeasured' => array_column($s['fields'], 'description'),
        ];
        foreach ($s['access'] as $path) {
            $dataset['distribution'][] = $path === '/download/'
                ? ['@type' => 'DataDownload', 'url' => $base . $path, 'encodingFormat' => 'application/zip',
                   'description' => 'Request archive ' . $s['archive'] . ' using the download form.']
                : ['@type' => 'DataDownload', 'contentUrl' => $base . example_path($path, $s, $period), 'encodingFormat' => 'application/json'];
        }
        $datasets[] = $dataset;
    }
}
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://www.googletagmanager.com; connect-src 'self' https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com; img-src 'self' https://*.google-analytics.com https://www.googletagmanager.com; base-uri 'self'; object-src 'none'; frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script defer src="/analytics.js"></script>
<title>Weather data and API · Stellenbosch Weather</title>
<meta name="description" content="Explore seven weather stations in and around Stellenbosch. Read Sonbesie observations, find historical archives and check sensor units and coverage.">
<link rel="canonical" href="https://weather.sun.ac.za/api/">
<link rel="stylesheet" href="/api/guide.css">
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $datasets], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?></script>
</head>
<body>
<header>
<nav aria-label="Site">
    <a href="/">Home</a>
    <a href="/forecasts/">Forecasts</a>
    <a href="/graphs/">Graphs</a>
    <a href="/analysis/">Analyse</a>
    <a href="/download/">Download</a>
    <a href="http://www.weather.lcao.co.za/index.php/Special_WeatherStatsRainfall" target="_blank" rel="noopener">Rainfall</a>
    <a href="/api/" aria-current="page">Data API</a>
    <a href="/about/">About</a>
</nav>
<h1>Weather data and API</h1>
<p>Explore seven stations in and around Stellenbosch, South Africa.</p></header>
<main>
<nav aria-label="On this page"><a href="#observations">Read observations</a><a href="#analysis">Summaries</a><a href="#compare">Compare periods</a><a href="#stations">Stations and fields</a>
<a href="#mcp">Connect an AI assistant</a><a href="#exports">Bulk downloads</a><a href="/api/openapi.json">OpenAPI JSON</a></nav>
<section id="observations">
<h2>Read Sonbesie observations</h2>
<p>Use HTTPS GET without an API key. <a href="/api/current/">Current conditions</a> returns
the latest minute recorded on the Civil Engineering roof. Check <code>TimeStamp</code> for freshness.
If the current route returns <code>false</code>, the table has no records.
Only Sonbesie offers current conditions. All seven stations offer history and summaries.</p>
<pre><code>curl -fsS https://weather.sun.ac.za/api/current/</code></pre>
<p>In the history example below, <code>"TimeStamp":"2026-10-14 14:00:00"</code> and <code>"AirTC_Avg":"19.33"</code>
mean a one-minute average air temperature of 19.33 °C at 14:00 South African Standard Time
(Africa/Johannesburg, UTC+02:00). Parse numeric strings only after checking for null.</p>
<h3>Choose a time range</h3>
<p><a href="/api/history/">History</a> returns an array in time order, defaulting to the last 24 hours.
Pass both bounds as Unix seconds, up to 604800 seconds (seven days) apart. This example
requests 14:00 through 14:05 SAST on 14 October 2026.</p>
<pre><code>curl -fsS 'https://weather.sun.ac.za/api/history/?start=1791979200&amp;end=1791979500'</code></pre>
<p>Both time bounds are inclusive, so six readings are possible. Advance the next start by one
second to avoid counting a boundary twice. An empty array means no readings. Missing minutes
and nulls are unknown. Never count them as dry weather.</p>
<p>Sum <code>Rain_1_Tot</code> for interval rainfall. Do not sum cumulative readings, rates or
wind directions. Use circular statistics for directions. Report the number of valid samples
alongside any mean or total.</p>
<p>Current conditions also include today's <code>min_temp</code> and <code>max_temp</code> in °C,
<code>min_temp_time</code> and <code>max_temp_time</code> in local time, and <code>rain_today</code>
as a number in mm since local midnight. These can be null. Today's totals may have gaps.</p>
<h3>Forecasts</h3>
<p><a href="/api/forecast/">GET /api/forecast/</a> returns a separate MET Norway forecast.
Read <code>properties.timeseries</code> for predicted values, <code>properties.meta.units</code>
for units and <code>data_source</code> for cache status. Times ending in Z use UTC.</p>
</section>
<section id="analysis">
<h2>History and summaries for all seven stations</h2>
<p>Choose a <a href="#stations">station ID and fields</a>. Adding <code>station</code> or
<code>fields</code> to history switches from the original array to an object containing
station metadata, units, quality notes and a <code>data</code> array. Supply both Unix
bounds. Select up to six comma-separated, case-sensitive field names. Omit fields for
a small station-specific selection. Sonbesie is the default.</p>
<p>For example, get November 2026 rainfall and mean temperature at Sonbesie.</p>
<pre><code>curl -fsS 'https://weather.sun.ac.za/api/summary/?station=sb&amp;fields=Rain_1_Tot,AirTC_Avg&amp;interval=monthly&amp;start=1793484000&amp;end=1796075999'</code></pre>
<p>Use <code>interval</code> to group by local calendar periods. Choose <code>minute</code>
(less than 24 hours), <code>hourly</code> (less than 60 days), <code>daily</code> (default),
<code>monthly</code> or <code>yearly</code>. Summaries allow up to 366 days between bounds.
The first and last periods are clipped to your request. All observation times use SAST,
including converted Noordwal-Oos readings. Elsenburg uses calendar dates at local midnight.
Select its monthly records by month-end date and split requests at 1 May 2012.
Elsenburg history allows 366 days. Its summaries cannot be finer than the source.</p>
<h3>Check the result before using it</h3>
<ul>
<li>Read <code>data[].values</code> for each requested field. Raw values are strings or null.
Summaries include the first and last usable timestamps and <code>valid</code> counts.
The summary skips nulls and rejects humidity outside 0–100 for RH, Humidity, outhum and inhum.
Other suspect or placeholder readings may remain.</li>
<li>Use <code>sum</code> for recorded Sonbesie or R-M interval rain. A partial sum covers only
available readings. For fields marked “min mean max”, each valid sample carries equal weight.
Fields marked “availability” provide counts and dates only. This avoids summing counters or
averaging directions. Statistics are withheld for duplicate timestamps.</li>
<li>Empty periods expose gaps. Compare <code>valid</code> with <code>expected</code> and
check <code>coverage_percent</code> and <code>complete</code>. Null means uncertain.
Davis expectations are estimates for whole days with one consistent archive interval.
Irregular clocks have no assumed sample count. Coverage measures presence, not sensor accuracy.</li>
<li><code>latest_in_range</code> identifies the last returned record or latest usable summary
value in the requested window. Compare with <code>generated_at</code> and
<code>age_seconds_at_generation</code> (null for date-only or empty results).
Cached summaries may be one minute old for recent data or 15 minutes for older periods.</li>
</ul>
<p>Station queries allow 60 requests per minute per client address bucket, two concurrent
database reads, 11,000 rows and 4 MiB of data per response. Shorten the range on 413 or
timeout. Respect <code>Retry-After</code> on 429 or 503.</p>
</section>
<section id="compare">
<h2>Compare periods and find extremes</h2>
<p><a href="/analysis/">Use the analysis form</a> or call <code>GET /api/analysis/</code>.
Choose one <code>station</code> and one <code>field</code> marked “min mean max” or “sum”.
Supply <code>start</code> and <code>end</code> as inclusive YYYY-MM-DD dates in SAST.
Add <code>compare_start</code> and <code>compare_end</code> for a second period.
Each period allows 366 days. Use whole months for Elsenburg before May 2012
and keep monthly and daily records separate.</p>
<pre><code>curl -fsS 'https://weather.sun.ac.za/api/analysis/?station=mm&amp;field=tempout&amp;start=2009-06-01&amp;end=2009-06-30&amp;compare_start=2010-06-01&amp;compare_end=2010-06-30'</code></pre>
<p>JSON is the default. Add <code>format=csv</code> for one row per period, including units,
station warnings and coverage. This export contains statistics only. Raw bulk data
remain on the <a href="/download/">download page</a>.</p>
<h3>Choose a metric</h3>
<ul>
<li><code>observed</code> (default) reports the sample-weighted mean and the smallest and
largest recorded values. Sum fields report the total and lowest and highest daily sums.
Dates show the first occurrence of ties. A monthly extreme refers to the month-end record.
Changing sample intervals can affect the mean.</li>
<li><code>solar_energy</code> requires Sonbesie <code>SunWM_Avg</code>. Divide the sum
of signed one-minute irradiance averages in W/m² by 60,000 to obtain kWh/m².
This is incident energy per area. Panel efficiency and output are outside this calculation.</li>
<li><code>growing_degree_days</code> requires Sonbesie <code>AirTC_Avg</code> and an
explicit <code>base_c</code> between −50 and 60 °C. For each day average the highest and lowest
minute temperatures, subtract the base and replace negative results with zero.
Sum the daily values without an upper cutoff. The appropriate base depends on the crop.</li>
</ul>
<p>Both derived metrics require all 1,440 readings per day and report extremes of daily
totals. Time labels determine the local day. No missing readings are interpolated.
The <code>first_incomplete_date</code> identifies the first day or month-end with a known gap.
The <code>difference</code> is the second value minus the first. It is null if coverage
is unknown or incomplete or if totals span unequal lengths. Duplicate timestamps
suppress statistics. Check the station notes for sensor limitations even at full coverage.</p>
</section>
<section id="stations">
<h2>Stations and fields</h2>
<p><a href="/api/stations/">GET /api/stations/</a> lists all seven stations. Expand a station for field names,
units and quality notes. Dates mark recorded coverage and may include gaps. Davis recording intervals vary. Check each record’s arcint field.
A dash means the unit
is unverified or inapplicable. A listed field may be missing for some or all observations.</p>
<?php foreach ($stations as $s): ?>
<details id="<?= escape($s['id']) ?>" <?= $s['id'] === 'sb' ? 'open' : '' ?>>
<summary><strong><?= escape($s['name']) ?></strong> <code><?= escape($s['id']) ?></code>
<span><?= substr($s['series'][0]['start'], 0, 4) ?>–<?= substr(end($s['series'])['end'] ?? '', 0, 4) ?: 'present' ?>
 · <?= $s['id'] === 'sb' ? 'Live and historical' : 'Historical' ?></span></summary>
<div>
<p><?= escape($s['location']) ?> · <?= escape($s['instrument']) ?></p>
<?php foreach ($s['series'] as $period): ?>
<p><?= escape($period['start']) ?> to <?= escape($period['end'] ?? 'present') ?> · <?= escape($period['cadence']) ?>
 · Source time zone <?= escape($s['source_timezone'] ?? '— calendar dates') ?></p>
<p><a href="<?= escape(example_path('/api/history/', $s, $period)) ?>">First day of records</a>
 · <a href="<?= escape(example_path('/api/summary/', $s, $period)) ?>">Summary for that date</a></p>
<?php endforeach ?>
<p class="note"><?= escape($s['quality']) ?></p>
<?php if (isset($s['archive'])): ?>
<p><a href="/download/#archives">Request ZIP</a> · Archive ID <code><?= escape($s['archive']) ?></code>
<?= $s['id'] === 'sb' ? '(2010–2020)' : '' ?></p>
<?php endif ?>
<table><caption><?= escape($s['name']) ?> measurement dictionary</caption>
<thead><tr><th>Field</th><th>Meaning</th><th>Unit</th></tr></thead>
<tbody>
<?php foreach ($s['fields'] as $key => $field): ?>
<tr><th scope="row"><code><?= escape($key) ?></code></th><td><?= escape($field['description']) ?><br><small><?= escape(str_replace('_', ' ', $field['statistics'])) ?></small></td><td><?= escape($field['unit'] ?? '—') ?></td></tr>
<?php endforeach ?>
</tbody></table>
</div></details>
<?php endforeach ?>
<p>See the original <a href="/docs/Measurement%20description%20-%20Sonbesie%20CR1000.txt">Sonbesie</a>
and <a href="/docs/Measurement%20description%20-%20Davis%20Vantage%20Pro.txt">Davis</a> sensor notes
and the <a href="/docs/SAURAN%20Quality%20Checking%20Data.zip">quality checking guide (ZIP)</a>.</p>
</section>
<section id="mcp">
<h2>Connect an AI assistant</h2>
<p>In an MCP client that supports remote servers, add a server called
<strong>Stellenbosch Weather</strong>. Choose <strong>Streamable HTTP</strong>,
use the URL below including the final slash and select no authentication.</p>
<pre><code>https://weather.sun.ac.za/mcp/</code></pre>
<p>Connect from a desktop or server client. Opening the URL in a browser sends a GET
request and returns 405. The server accepts read-only MCP requests by POST.</p>
<h3>Try a question</h3>
<p class="note">How much rain did Sonbesie record in September 2026? Include the number of valid
minutes, any gaps and a link to the readings.</p>
<p>The assistant can call <code>get_weather_summary</code> with these arguments.</p>
<pre><code>{
  "station_id": "sb",
  "fields": ["Rain_1_Tot"],
  "start": "2026-09-01",
  "end": "2026-09-30",
  "interval": "monthly"
}</code></pre>
<p>Dates include the whole local day. For shorter windows use timestamps such as
<code>2014-02-03T20:28:55+02:00</code>. Missing measurements cannot establish zero rainfall.</p>
<ul>
<li>Start with <code>list_stations</code> to filter by year or measurement. Check
<code>get_station_information</code> for site conditions and <code>list_measurements</code>
for field names and units.</li>
<li>Use <code>get_current_weather</code> for Sonbesie. Check the reading time and stale flag.</li>
<li>Use <code>get_weather_analysis</code> with <code>station_id</code>, <code>field</code>
and whole local dates to <a href="#compare">compare periods and calculate derived metrics</a>.</li>
<li>For any of the seven stations use <code>get_weather_history</code> for up to 240 records
or <code>get_weather_summary</code> for up to 120 periods. Select one to six fields.
For large results, shorten the range or group by a longer interval.</li>
</ul>
<p>The server shares the station API's request budget and limits each query result to 48 KiB
before adding the source link and MCP formatting. It cannot submit forms or accept terms.
Use the <a href="/download/">download page</a> for bulk exports.</p>
</section>
<section id="exports">
<h2>Bulk downloads and terms</h2>
<p>Stellenbosch University publishes these station datasets under
<a href="/docs/ODC_PDDL.pdf">Open Data Commons PDDL v1.0 (PDF)</a>. Attribution is appreciated.
The external forecast is separate. Check quality and completeness before using the data.</p>
<p>Use the <a href="/download/">download form</a> for a Sonbesie CSV in a ZIP or a fixed station archive.
The form requires an email address and agreement to the terms. The server logs the email, IP address and request.</p>
<p>After agreeing, POST up to 4096 bytes of <code>application/json</code> to <code>/api/download/</code>.
Send <code>email</code>, <code>agree</code> set to <code>"yes"</code> and either a <code>file</code>
archive ID or inclusive <code>start</code> and <code>end</code> Unix seconds up to 93 days apart.
Only Sonbesie supports date ranges. A 204 response means no data.</p>
<h3>Handling errors</h3>
<p>Check the HTTP status before reading JSON or saving a ZIP. Errors include an <code>error</code> message.
Check parameters on 400, archive availability on 404, method on 405, body size on 413 and content type
on 415. For 503 respect <code>Retry-After</code>. For other server failures retry later.
Use a server-side client for cross-origin requests.</p>
</section>
<section id="usage">
<h2>API and MCP usage statistics</h2>
<p>To understand which features people use, we may send the operation, station,
measurement, time-range category, outcome and processing time to Google Analytics.
These server events use a shared service identifier. They exclude your IP address,
email, search text, requested dates and request body. Send <code>DNT: 1</code>
or <code>Sec-GPC: 1</code> to opt out of these server events.
Website analytics and the download form are separate.</p>
</section>
</main></body></html>
