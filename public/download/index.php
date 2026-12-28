<?php
require_once __DIR__ . '/../../app/stations.php';
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Referrer-Policy: strict-origin-when-cross-origin');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=86400');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
header('Cache-Control: no-cache');
function h($text) {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta http-equiv="Content-Security-Policy" content="base-uri 'self'; object-src 'none'">
    <script defer src="/analytics.js"></script>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/x-icon" href="/favicon.ico">

    <title>Download · Stellenbosch Weather</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="/site.css">
    <style>
        @media (max-width: 991px) {
            .archives, .archives tbody, .archives tr { display: block }
            .archives tr:first-child { display: none }
            .archives tr { margin-bottom: 1rem; border: 1px solid var(--bs-border-color) }
            .archives td { display: grid; grid-template-columns: 6rem 1fr; gap: .5rem; border-width: 0 0 1px }
            .archives td::before { content: attr(data-label); font-weight: 500; color: var(--bs-secondary-color) }
            .archives td:first-child { background: var(--bs-tertiary-bg) }
        }
    </style>
</head>
<body>
<div class="site-banner">Stellenbosch Weather</div>

<nav aria-label="Site" class="navbar navbar-expand-lg bg-body-tertiary">
    <div class="container-fluid">
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent"
                aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarSupportedContent">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="/">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/forecasts/">Forecasts</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/rainfall/">Rainfall</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/graphs/">Graphs</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" aria-current="page" href="/download/">Download</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/about/">About</a>
                </li>
            </ul>
            <span class="navbar-text ms-auto">
                Location: 33&deg;55'42&quot; S, 18&deg;51'55&quot; E, Elevation: 119m
            </span>
        </div>
    </div>
</nav>

<div id="liveAlertPlaceholder"></div>
<!--<div class="alert alert-danger alert-dismissible fade show" role="alert">-->
<!--    An error occurred.-->
<!--    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>-->
<!--</div>-->

<div class="container" id="downloadContainer">
    <div class="row">
        <div class="col">
            <h1>Download</h1>

            <div>
                Download historical weather observations.
            </div>

        </div>
    </div>
    <div class="row mt-3">
        <div class="col">
            <h2>Disclaimer</h2>

            Data may be downloaded free of charge, subject to the conditions of use listed below:

            <ul>
                <li>Except for the NOAA archives below, these downloads are made available under the <br>
                    <b>Open Data Commons Public Domain Dedication and License (PDDL) v1.0</b> <br>
                    for which the full text can be found
                    <a href="http://opendatacommons.org/licenses/pddl/1.0/" target="_blank">here</a>
                    or <a href="/docs/ODC_PDDL.pdf" target="_blank">here</a>
                <li>The accuracy and completeness of the data cannot be guaranteed. It is the responsibility of the
                    person downloading the data to ensure that the data quality is managed correctly. A guide on
                    checking data quality can be found <a href="/docs/SAURAN%20Quality%20Checking%20Data.zip"
                                                          target="_blank">here</a>.
                <li>Those making use of the data do so entirely at their own risk.
                <li>With respect to information from this website, neither the University of Stellenbosch nor any of
                    its partners, station owners or administrators, makes any warranty, express or implied, including
                    the warranty of fitness for a particular purpose, or assumes any legal liability or responsibility
                    for the accuracy, completeness, or usefulness of any such information.
                <li>Although it is not legally necessary to attribute the University of Stellenbosch, it will be
                    appreciated.

            </ul>
        </div>
    </div>
    <div class="row mt-3">
        <div class="col">
            <h2>Acknowledge disclaimer</h2>

            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="acceptTerms" id="acceptTermsYes">
                <label class="form-check-label" for="acceptTermsYes">
                    I agree to these terms
                </label>
            </div>

            <div class="mb-3">
                <label for="email" class="form-label">Email address</label>
                <input type="email" required maxlength="254" pattern=".+@.+[.].+" autocomplete="email" class="form-control" id="email">
                <div class="invalid-feedback">Enter a valid email address, such as name@example.com.</div>
                <small class="form-text">We keep download records indefinitely, including your email address, IPv4 address when available, and the data range or archive requested.</small>
            </div>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col">
            <h2>Sonbesie</h2>
            There are large gaps in the Sonbesie data, especially in 2024 and 2025.
            Downloading data from the Sonbesie can cause a significant load on the database.

            <div class="mb-3">
                <label for="startDate" class="form-label">Start Date</label>
                <input type="date" class="form-control" id="startDate" required>
            </div>

            <div class="mb-3">
                <label for="endDate" class="form-label">End Date</label>
                <input type="date" class="form-control" id="endDate" required>
            </div>

            <div class="d-flex align-items-center">
                <button type="button" class="btn btn-primary" disabled data-download onclick="downloadHistory()">Download History</button>
                <div class="spinner-border ms-1 d-none" role="status" id="downloadHistorySpinner">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <span class="ms-1 d-none" id="downloadHistoryText">Downloading</span>
            </div>
        </div>
    </div>


    <div class="row mt-5 mb-5">
        <div class="col">
            <h2 id="archives">Legacy data sets</h2>
            <p>See the <a href="/api/#stations">station catalogue</a> for units and quality notes.</p>
            <div class="spinner-border ms-1 d-none" role="status" id="downloadFileSpinner">
                <span class="visually-hidden">Loading...</span>
            </div>
            <span class="ms-1 d-none" id="downloadFileText">Downloading</span>

            <div class="table-responsive" role="region" aria-label="Legacy weather data sets" tabindex="0">
            <table class="table table-bordered archives">
                <!--table headings-->
                <tr>
                    <th>Short Name</th>
                    <th>Full Name</th>
                    <th>Station type</th>
                    <th>Accuracy</th>
                    <th>Comment</th>
                    <th>Location</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Access</th>
                </tr>
<?php
$stations = array_column(station_catalogue(), null, 'id');
// Keep independent sources separate, but show gaps within one archive in a single row.
$groups = [];
$order = ['sb', 'lcao', 'dc', 'mr', 'ee', 'mm', 'rm', 'tnk', 'elsenburg'];
foreach (array_unique(array_merge($order, array_keys($stations))) as $id) {
    foreach ($stations[$id]['series'] as $period) {
        $noaa = $period['license'] === GHCN_LICENSE;
        $groups[$noaa ? 1 : 0][$id][] = $period;
    }
}
foreach ($groups as $noaa => $group):
    foreach ($group as $id => $periods):
        $s = $stations[$id];
        $first = $periods[0];
        $last = end($periods);
        $origin = $first['origin'];
        $archive = $first['archive'] ?? null;
        $colour = ['Very Good' => 'green', 'Low' => 'red'][$s['accuracy']] ?? 'inherit';
?>
                <tr<?= $id === 'tnk' ? ' id="ghcn"' : '' ?>>
                    <td data-label="Station"><strong><?= h($s['code']) ?></strong></td>
                    <td data-label="Name"><?= h($s['name']) ?></td>
                    <td data-label="Instrument"><?= h($s['instrument']) ?></td>
                    <td data-label="Accuracy" style="color: <?= $colour ?>"><?= h($s['accuracy']) ?></td>
                    <td data-label="Comment"><div>
<?php if ($noaa): ?>
                        Daily rainfall · <a href="<?= h($first['source_url']) ?>"><?= h($origin['provider']) ?></a>
                        · <a href="<?= h($first['license']) ?>">CC0 1.0</a>
<?php if (count($periods) > 1): ?>
                        <?= implode(' and ', array_map(function ($p) {
                            return substr($p['start'], 0, 4) . '–' . substr($p['end'], 0, 4);
                        }, $periods)) ?>
<?php endif ?>
<?php else: ?>
                        <?= h($s['comment']) ?>
<?php if (!$archive && $first['license']): ?>
                        <a href="/docs/ODC_PDDL.pdf">PDDL v1.0</a>
<?php endif ?>
<?php endif ?>
                    </div></td>
                    <td data-label="Location"><?= h($s['location']) ?></td>
                    <td data-label="From"><?= h($first['start']) ?></td>
                    <td data-label="To"><?= h($last['end'] ?? 'Present') ?></td>
                    <td data-label="Access">
<?php if ($archive): ?>
                        <button type="button" class="btn btn-primary" disabled data-download
                            onclick="downloadFile('<?= h($archive) ?>')" aria-label="Download <?= h($s['name']) ?><?= $noaa ? ' daily rainfall' : '' ?>"><?= $id === 'sb' ? '2010–2020' : 'Download' ?></button>
<?php elseif ($origin['url']): ?>
                        <a href="<?= h($origin['url']) ?>">Rainfall table</a>
<?php else: ?>
                        <a href="/api/#<?= h($id) ?>">Data API</a>
<?php endif ?>
                    </td>
                </tr>
<?php endforeach; endforeach ?>
            </table>
            </div>
        </div>
    </div>

</div>


<!-- Include Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI"
        crossorigin="anonymous"></script>

<script src="/libraries/moment.2.30.1.min.js"></script>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"
        integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="/libraries/jquery.timeago.min.js"></script>

<script src="/libraries/suncalc.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.6.4/dist/chart.umd.min.js"
        integrity="sha384-QNblkbyxBIEDBeWMlGbRmPym07awAt0w3j/IL6gBfgQ85NJYarUUYonyyUpT8zPS" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-moment@1.0.1/dist/chartjs-adapter-moment.min.js"
        integrity="sha384-s5cwu7c1MxOfC90RGRDWeB53/7VpDTxXi0YxKJF5y9oKA99+UYxMk0qvlqso188s" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-annotation@3.0.1/dist/chartjs-plugin-annotation.min.js"
        integrity="sha384-oNtu+d18330MVFpltUTve1DatxCkkctlpA2AC3GulbVFOSqhHdDat3qHse/Lbuek" crossorigin="anonymous"></script>

<script src="index.js?v=20261227d"></script>
</body>
</html>