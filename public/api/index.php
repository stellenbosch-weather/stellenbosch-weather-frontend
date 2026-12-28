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
            'citation' => $period['origin']['citation'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Stellenbosch University'],
            'license' => $period['license'],
            'spatialCoverage' => ['@type' => 'Place', 'name' => $s['location'] . ', South Africa'],
            'temporalCoverage' => $period['start'] . '/' . ($period['end'] ?? '..'),
            'variableMeasured' => array_column($s['fields'], 'description'),
        ];
        if (isset($period['source_url'])) {
            $dataset['isBasedOn'] = $period['source_url'];
            $dataset['variableMeasured'] = [$s['fields']['Rain_mm']['description']];
        } elseif ($s['id'] === 'elsenburg') {
            $dataset['variableMeasured'] = array_column(array_diff_key($s['fields'], ['Rain_mm' => true]), 'description');
        }
        if (isset($s['source_url'])) {
            unset($dataset['license']);
            $dataset['creator'] = ['@type' => 'Organization', 'name' => $s['name']];
            $dataset['isBasedOn'] = $s['source_url'];
        }
        foreach ($s['access'] as $path) {
            if ($path === '/download/' && !isset($period['archive'])) continue;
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
<meta name="description" content="Explore nine weather stations in and around Stellenbosch. Read Sonbesie observations, find historical archives and check sensor units and coverage.">
<link rel="canonical" href="https://weather.sun.ac.za/api/">
<link rel="stylesheet" href="/site.css">
<link rel="stylesheet" href="/api/guide.css?v=20261227d">
<script defer src="/api/menu.js"></script>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $datasets], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?></script>
</head>
<body>
<div class="site-banner">Stellenbosch Weather</div>
<nav aria-label="Site" class="site-menu">
<button type="button" aria-label="Toggle navigation" aria-expanded="false" aria-controls="site-links" hidden><span></span></button>
<div id="site-links">
    <a href="/">Home</a>
    <a href="/forecasts/">Forecasts</a>
    <a href="/rainfall/">Rainfall</a>
    <a href="/graphs/">Graphs</a>
    <a href="/download/">Download</a>
    <a href="/about/">About</a>
    <span>Location: 33&deg;55'42&quot; S, 18&deg;51'55&quot; E, Elevation: 119m</span>
</div>
</nav>
<main>
<h1>Weather data and API</h1>
<p>Explore nine stations in and around Stellenbosch, South Africa.</p>
<nav aria-label="On this page"><a href="#observations">Read observations</a><a href="#analysis">Summaries</a><a href="#stations">Stations and fields</a>
<a href="#mcp">Connect an AI assistant</a><a href="#exports">Bulk downloads</a><a href="/api/openapi.json">OpenAPI JSON</a></nav>
<section id="observations">
<h2>Read Sonbesie observations</h2>
<p>Use HTTPS GET without an API key. <a href="/api/current/">Current conditions</a> returns
the latest minute recorded on the Civil Engineering roof. Check <code>TimeStamp</code> for freshness.
If the current route returns <code>false</code>, the table has no records.
Only Sonbesie offers current conditions. All nine stations offer history and summaries.</p>
<pre><code>curl -fsS https://weather.sun.ac.za/api/current/</code></pre>
<p>In the history example below, <code>"TimeStamp":"2026-10-14 14:00:00"</code> and <code>"AirTC_Avg":"19.33"</code>
mean a one-minute average air temperature of 19.33 °C at 14:00 South African Standard Time
(Africa/Johannesburg, UTC+02:00). Parse numeric strings only after checking for null.</p>
<h3>Choose a time range</h3>
<p><a href="/api/history/">History</a> returns an array in time order, defaulting to the last 24 hours.
Pass both bounds as Unix seconds. This example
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
<h2>History and summaries for all nine stations</h2>
<p>For comparisons and derived metrics, retrieve each period separately and calculate results locally. Check coverage and units first.</p>
<p>Choose a <a href="#stations">station ID and fields</a>. Adding <code>station</code> or
<code>fields</code> to history switches from the original array to an object containing
station metadata, units, quality notes and a <code>data</code> array. Supply both Unix
bounds. Select distinct comma-separated, case-sensitive field names. Omit fields for
a small station-specific selection. Sonbesie is the default.</p>
<p>For example, get November 2026 rainfall and mean temperature at Sonbesie.</p>
<pre><code>curl -fsS 'https://weather.sun.ac.za/api/summary/?station=sb&amp;fields=Rain_1_Tot,AirTC_Avg&amp;interval=monthly&amp;start=1793484000&amp;end=1796075999'</code></pre>
<p>Use <code>interval</code> to group by local calendar periods. Choose <code>minute</code>, <code>hourly</code>, <code>daily</code> (default),
<code>monthly</code> or <code>yearly</code>.
The first and last periods are clipped to your request. All observation times use SAST,
including converted Noordwal-Oos readings. Elsenburg uses calendar dates at local midnight.
Select its monthly records by month-end date and split requests at 1 May 2012.
Elsenburg summaries cannot be finer than the source.</p>
<h3>Historical rainfall from NOAA</h3>
<p>Query <code>tnk</code> (1878–1985) or <code>elsenburg</code> (1903–1950 and 1968–1989) for
<code>Rain_mm</code>. Use signed Unix seconds for dates before 1970 and fixed UTC+02:00 midnight
for these calendar dates. Split Elsenburg requests at
1 September 1995 and 1 May 2012. Use <code>Rain</code> for the university records from 1995.</p>
<p>History includes <code>reported_mm</code> and NOAA measurement, quality and source flags
(<code>m_flag</code>, <code>q_flag</code>, <code>s_flag</code>). Failed checks yield null rainfall
and incomplete summaries. Missing dates have no history row.</p>
<p>TNK stands for Tronk (jail). The <a href="https://maps.app.goo.gl/xPp8GS5YiEg1ycKB7">Muller Street prison</a>
is a likely later site. The <a href="https://www.stellenboschheritage.co.za/property/theological-seminary">earlier jail by the Drostdy</a>
was demolished in 1905. The gauge location across the full record remains uncertain.</p>
<h3>La Colline Observatory rainfall</h3>
<p>Use <code>station=lcao</code> and <code>fields=Rain_mm</code> for
<a href="https://www.weather.lcao.co.za/index.php/Special_WeatherStatsRainfall">La Colline Observatory (LCAO)</a>
monthly totals in mm. We check the full table daily. Select months by their first day at midnight SAST.
Summaries support monthly (default) and yearly totals.
A <code>provisional</code> total includes a month still open at the last successful check (<code>checked_at</code> in UTC).
These are separate measurements from Sonbesie.</p>
<pre><code>curl -fsS 'https://weather.sun.ac.za/api/history/?station=lcao&amp;fields=Rain_mm&amp;start=1793484000&amp;end=1796075999'</code></pre>
<h3>DC rainfall totals</h3>
<p>Request <code>station=dc</code> with <code>fields=Rain_mm</code> alone for
<a href="/api/dc-rainfall.json">26 reconstructed monthly totals</a> from Noordwal-Oos.
These are differences between cumulative readings near the start and end of each local month.
The millimetre scale is inferred. Unreliable months and unconfirmed dry months are omitted.
Coverage measures available monthly totals. History uses first-of-month dates.
Summaries are monthly by default or yearly. The original <code>Rain</code>, <code>RainDay</code>
and <code>RainHr</code> counters are unchanged and should never be summed.</p>
<h3>Check the result before using it</h3>
<ul>
<li>Read <code>data[].values</code> for each requested field. Raw values are strings or null.
Summaries include the first and last usable timestamps and <code>valid</code> counts.
The summary skips nulls and rejects humidity outside 0–100 for RH, Humidity, outhum and inhum.
Other suspect or placeholder readings may remain.</li>
<li>Use <code>sum</code> for Sonbesie or R-M interval rain and LCAO or reconstructed DC monthly rain. A partial sum covers only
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
<h3>Long queries and citations</h3>
<p>Station history and summaries accept multi-year ranges. When <code>next_cursor</code> is present
and non-null, repeat the same request with <code>cursor</code> set to that value. Append each
page’s data in order. Keep the original bounds and continue until the cursor is null.
The latest reading refers to the returned page. Respect <code>Retry-After</code> on 503.</p>
<p>Credit the provider using <code>origin.citation</code> and link to <code>origin.url</code>
where available. Check the series licence and processing notes before reuse.</p>
<p>For example, request annual TNK rainfall for 1878–1985. Check completeness before comparing years.</p>
<pre><code>curl -fsS 'https://weather.sun.ac.za/api/summary/?station=tnk&amp;fields=Rain_mm&amp;interval=yearly&amp;start=<?= strtotime('1878-01-01 00:00:00 +0200') ?>&amp;end=<?= strtotime('1985-12-31 23:59:59 +0200') ?>'</code></pre>
</section>
<section id="stations">
<h2>Stations and fields</h2>
<p><a href="/api/stations/">GET /api/stations/</a> lists all nine stations. Expand a station for field names,
units and quality notes. Dates mark recorded coverage and may include gaps. Davis recording intervals vary. Check each record’s arcint field.
A dash means the unit
is unverified or inapplicable. A listed field may be missing for some or all observations.</p>
<?php foreach ($stations as $s): ?>
<details id="<?= escape($s['id']) ?>" <?= $s['id'] === 'sb' ? 'open' : '' ?>>
<summary><strong><?= escape($s['name']) ?></strong> <code><?= escape($s['id']) ?></code>
<span><?= substr($s['series'][0]['start'], 0, 4) ?>–<?= substr(end($s['series'])['end'] ?? '', 0, 4) ?: 'present' ?>
 · <?= $s['id'] === 'sb' ? 'Live and historical' : 'Historical' ?></span></summary>
<div>
<?php if (isset($s['source_url'])): ?>
<p>Source <a href="<?= escape($s['source_url']) ?>"><?= escape($s['name']) ?></a></p>
<?php endif ?>
<p><?= escape($s['location']) ?> · <?= escape($s['instrument']) ?></p>
<?php foreach ($s['series'] as $period): ?>
<p><?= escape($period['start']) ?> to <?= escape($period['end'] ?? 'present') ?> · <?= escape($period['cadence']) ?>
<?php if (isset($period['source_url'])): ?>
 · <a href="<?= escape($period['source_url']) ?>">NOAA GHCN-Daily</a> · <a href="<?= escape($period['license']) ?>">CC0</a>
<?php elseif ($s['id'] === 'elsenburg'): ?> · PDDL v1.0<?php endif ?>
 · Source time zone <?= escape($s['source_timezone'] ?? '— calendar dates') ?></p>
<p><?= escape($period['origin']['citation']) ?>
<?php if ($period['origin']['url']): ?>
 · <a href="<?= escape($period['origin']['url']) ?>">Original source</a>
<?php endif ?></p>
<p><a href="<?= escape(example_path('/api/history/', $s, $period)) ?>">First day of records</a>
 · <a href="<?= escape(example_path('/api/summary/', $s, $period)) ?>">Summary for that date</a></p>
<?php endforeach ?>
<p class="note"><?= escape($s['quality']) ?></p>
<?php if (isset($s['archive'])): ?>
<p><a href="/download/#archives">Request ZIP</a> · Archive ID <code><?= escape($s['archive']) ?></code>
<?= $s['id'] === 'sb' ? '(2010–2020)' : (in_array($s['id'], ['tnk', 'elsenburg'], true) ? '(NOAA rainfall only)' : '') ?></p>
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
<p class="note">How much rain did Sonbesie record in November 2026? Include the number of valid
minutes, any gaps and a link to the readings.</p>
<p>The assistant can call <code>get_weather_summary</code> with these arguments.</p>
<pre><code>{
  "station_id": "sb",
  "fields": ["Rain_1_Tot"],
  "start": "2026-11-01",
  "end": "2026-11-30",
  "interval": "monthly"
}</code></pre>
<p>Dates include the whole local day. For shorter windows use timestamps such as
<code>2014-02-03T20:28:55+02:00</code>. Missing measurements cannot establish zero rainfall.</p>
<ul>
<li>Start with <code>list_stations</code> to filter by year or measurement. Check
<code>get_station_information</code> for site conditions and <code>list_measurements</code>
for field names and units.</li>
<li>Use <code>get_current_weather</code> for Sonbesie. Check the reading time and stale flag.</li>
<li>Use <code>get_weather_history</code> for observations or <code>get_weather_summary</code>
for calendar periods. Follow <code>next_cursor</code> as described above.</li>
<li>Cite the original provider in <code>origin</code>. The <code>source</code> link reproduces
the API query.</li>
</ul>
<p>The MCP server cannot submit forms or accept terms.
Use the <a href="/download/">download page</a> for bulk exports.</p>
</section>
<section id="exports">
<h2>Bulk downloads and terms</h2>
<p>Stellenbosch University publishes its seven station datasets under
<a href="/docs/ODC_PDDL.pdf">Open Data Commons PDDL v1.0 (PDF)</a>. Attribution is appreciated.
Historical TNK and pre-1995 Elsenburg rainfall are derived from <a href="https://registry.opendata.aws/noaa-ghcn/">NOAA GHCN-Daily (CC0 1.0)</a>. LCAO rainfall and the external forecast are separate. Check reuse terms with their providers. Check quality and completeness before using the data.</p>
<p>Use the <a href="/download/">download form</a> for a Sonbesie CSV in a ZIP or a fixed station archive.
The form requires an email address and agreement to the terms. The server logs the email, IP address and request.</p>
<p>After agreeing, POST up to 4096 bytes of <code>application/json</code> to <code>/api/download/</code>.
Send <code>email</code>, <code>agree</code> set to <code>"yes"</code> and either a <code>file</code>
archive ID or inclusive <code>start</code> and <code>end</code> Unix seconds.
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
