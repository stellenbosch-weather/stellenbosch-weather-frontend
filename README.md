# Stellenbosch Weather

See the [open data and MCP roadmap](docs/open-data-roadmap.md) for station data access, dataset discovery and [MCP server setup](docs/mcp.md).

Canonical GitHub repository: `https://github.com/stellenbosch-weather/stellenbosch-weather-frontend.git`. The repository name is historical; this checkout contains the complete frontend, API, and collectors.

One checkout contains the public website and PHP API, scheduled weather collectors, textures, icons, and the xplanet executable. Apache serves only `public/`. The `app/`, `services/`, `resources/`, `bin/`, and `deploy/` directories must remain outside the document root.

## Layout and local setup

`public/api/` holds the existing URL entry points. `app/` holds shared PHP code. `services/` holds importers and shell wrappers. `resources/` holds image textures. `bin/xplanet` is the bundled Linux x86-64 executable. `migrations/` contains historical SQL changes. `settings.conf` and `var/` are ignored local state in the checkout root.

For local development, copy `settings.conf.template` to `settings.conf`, fill in the existing database and Sonbesie settings, and set `[paths] data_dumps` to the historical ZIP directory. Create `var/log`, `var/cache`, `var/run`, and `var/tmp` with permissions appropriate for the local PHP and collector users. Do not put credentials in `public/` or Git.

Scheduled HTML collectors use Python 2.7 or Python 3 with a working MySQLdb driver. The wrappers use `${WEATHER_PYTHON:-python}`. The verified production interpreter is `/usr/bin/python` (Python 2.7.5 with MySQLdb), as shown in `deploy/crontab.example`. The PakBus and SAURAN utilities have separate optional dependencies and are not needed for the scheduled HTML collectors. The older `*Dat.py` utilities retain historical absolute input paths and are manual, unsupported tools, not part of the scheduled deployment.

## Deployment

The intended checkout is `/home/weather/weather-site`. If it was initially cloned from a local Git bundle, replace that temporary `origin` with the canonical GitHub remote using `git remote set-url origin git@github.com:stellenbosch-weather/stellenbosch-weather-frontend.git`, then `git fetch origin`. Keep the existing private `/home/weather/settings.conf` and `/home/weather/data-dumps`. Create `/home/weather/var/{log,cache,run,tmp}`. Link `weather-site/settings.conf` to `../settings.conf` and `weather-site/var` to `../var`. Configure Apache's served path as `/home/weather/public_html`, linked to `weather-site/public`, only after confirming symlink handling, `open_basedir`, and access under the web PHP user. Do not guess ownership or use world-writable permissions.

Use `deploy/crontab.example` to replace only the three weather import entries, retaining unrelated jobs. Set `WEATHER_PYTHON` to the verified interpreter, for example by adding an assignment at the top of the user's crontab. Confirm the server's cron timezone keeps the intended Africa/Johannesburg schedule.

Before cutover, compare production files, hidden files, and revisions with this checkout. The observed PHP FPM setup has no OPcache but has a 120-second realpath cache. Immediately after the first `public_html` directory-to-symlink change, some API image routes and current data briefly returned HTTP 500; repeated requests later returned 200 without code changes. Arrange a PHP FPM reload with the hosting administrator for a clean switch, or plan for that cache interval as a maintenance period and verify every API route before declaring the deployment healthy. Back up the existing served directory and crontab. Pause old weather cron entries and wait for active imports to finish before switching the served path and enabling new entries. Smoke-test current, history, forecast, downloads, moon, and earth endpoints through Apache. Confirm imports advance database timestamps and logs appear in `/home/weather/var/log`. On failure, pause the new entries, wait for active jobs, restore the old served path and cron entries, and verify recovery. Leave old checkouts intact until verification is complete.

For later updates, pause collectors, check out one tested tag, account for opcode cache behavior, smoke-test, and resume collectors. An in-place Git checkout changes files over time, so use a short maintenance window. Rollback restores code and scheduling; it does not rewind data.

## Checks and maintenance

Run `python3 services/usage.py` for seven days of [private API and MCP counters](docs/analytics.md#local-operational-counters). Add `--by-station` to see station-specific traffic.

Run `python3 -m unittest discover -s services/sonbesie/tests -q` for the collector regression suite. Run `php -l` on PHP files using the confirmed server-compatible PHP version. Verify `bin/xplanet --version` on the server and test execution through PHP. Confirm a plain clone has no Git submodules or gitlinks. Check `git status --short` after normal operation; it should be clean.

Keep logs outside Git. `deploy/logrotate.conf` rotates `/home/weather/var/log/*.log` daily, retains 14 compressed copies, and uses `copytruncate` for cron redirection. The example crontab runs `/usr/sbin/logrotate` as `weather` with state in `/home/weather/var/run/logrotate.status`. Review old files in `/home/weather/services` separately before deleting or archiving them. The two October 2026 Sonbesie rain migrations in `migrations/` are not repeatable; inspect the database columns before applying either, and do not run migrations during the repository cutover.

See `deploy/import-history.md` for the history graph, source revisions, and the redacted older-site import.

The observed server baseline is RHEL 7.9, Apache 2.4.34, PHP 5.4.16 CLI, PHP 7.3.33 FPM under `weather`, Python 2.7.5, and Git 1.8.3.1. Web PHP can read the existing private configuration and dumps and execute the current xplanet binary; symlink serving and the new checkout context remain to be checked.

## LCAO monthly rainfall

Station `lcao` mirrors [La Colline Observatory](https://www.weather.lcao.co.za/index.php/Special_WeatherStatsRainfall).
Confirm automated access and redistribution terms with LCAO before publication.
The university PDDL does not cover this external series. See the
[rainfall plan](docs/rainfall-plan.md) for coverage and comparison rules.

1. Run `python3 services/lcao.py --dry-run` to fetch and validate the table
   without database access. Production uses the same script with
   `/usr/bin/python`, system curl and MySQLdb.
2. Apply only `migrations/20261227_lcao_monthly.sql` once before enabling
   the API changes. The importer needs SELECT, INSERT and UPDATE on
   `LCAO_Monthly`. The web reader needs SELECT.
3. Run `/usr/bin/python services/lcao.py` for the initial import. Check
   `SELECT COUNT(*), MIN(MonthStart), MAX(MonthStart), MAX(CheckedUTC) FROM LCAO_Monthly WHERE Active=1;`
   and compare a closed month with the source.
4. Add the LCAO line from `deploy/crontab.example` to the installed crontab
   with WEATHER_PYTHON defined. It runs at 10:17 SAST daily. Check
   `~/var/log/lcao.log` and CheckedUTC after the next run. A failed check
   leaves the last accepted values and check time in place. For corrections
   inspect all revisions for the month ordered by Revision. Only Active=1
   contributes to queries. Disable the LCAO job independently if needed.

## Local download debugging

The November 2026 investigation uses an isolated Docker container named
`stellenbosch-weather-dev-db`, MariaDB 10.11, published only at
`127.0.0.1:13316`. Production runs MariaDB 10.5.22. The local database and user
are `weather_dev`; the development-only password is `local-weather-only`.
`settings.conf` contains only these local credentials. Start the existing
container with `docker start stellenbosch-weather-dev-db`; stop it with
`docker stop stellenbosch-weather-dev-db`. No collectors are scheduled locally.

Ignored `var/dev/schema.sql` contains the production definitions of `SB_TMin`
and `weatheDataDownload`. `var/dev/weather-data.sql` contains 105,893 public
weather readings, exported without table locks for August 1–November 11, 2026.
The actual sample starts August 19 at 02:00 and ends November 11 at 15:51 SAST.
The MyISAM source is live, so this is a debugging sample, not a transactional
backup. No production download-log rows or credentials were copied.

To create a fresh local container and import the saved sample, from this checkout:

```sh
docker run -d --name stellenbosch-weather-dev-db -p 127.0.0.1:13316:3306 -e MARIADB_RANDOM_ROOT_PASSWORD=yes -e MARIADB_DATABASE=weather_dev -e MARIADB_USER=weather_dev -e MARIADB_PASSWORD=local-weather-only mariadb:10.11
docker exec -i stellenbosch-weather-dev-db mariadb -uweather_dev -plocal-weather-only weather_dev < var/dev/schema.sql
docker exec -i stellenbosch-weather-dev-db mariadb -uweather_dev -plocal-weather-only weather_dev < var/dev/weather-data.sql
php -S 127.0.0.1:8082 -t public
```

The local server uses installed PHP 8.3 with `pdo_mysql` and `zip`. Historical
archive ZIPs were not installed in `data_dumps`; the sample supports database
features and recent-data downloads. Forecasts still use the external service.

Reproduce the production PHP 7.3 query memory failure, then compare streaming:

```sh
docker build -t stellenbosch-weather-debug-php73 -f deploy/dev/Dockerfile.php73 deploy/dev
docker run --rm --network host -v "$PWD:/app:ro" -w /app stellenbosch-weather-debug-php73 php -d memory_limit=256M deploy/dev/probe-download.php
docker run --rm --network host -v "$PWD:/app:ro" -w /app stellenbosch-weather-debug-php73 php -d memory_limit=256M deploy/dev/probe-download.php --stream
php -d memory_limit=128M deploy/dev/export-download.php > var/dev/manual-export.zip
```

The buffered PHP 7.3 query exhausts 256 MiB; streaming returns all 90,541
August–October readings at 2 MiB peak allocation. PHP 8.3's original complete
export succeeds at about 146 MiB, so PHP 8 alone hides this failure. The corrected
PHP 8.3 complete ZIP also uses 2 MiB and its CSV is byte-for-byte identical to
the original successful export. The PHP 7.3 image now runs the full API
suite below, including ZIP and GD. Production code hashes matched the checkout
before the local fix. The production FPM error log requires administrator access.

## Station observations

HTTP API and MCP version 1.0.0 provide observations and summaries. For each
period, fetch readings from `/api/history/` or aggregates from `/api/summary/`.
Check units, coverage and missing values before calculating differences locally.

The [API guide](public/api/index.php) and [OpenAPI specification](public/api/openapi.json)
describe history and summaries. Station definitions and permitted statistics
live in `app/stations.php`. Keep the source mappings in `app/observations.php`
aligned. Run `python3 deploy/dev/tests/catalogue.py` and
`bash deploy/dev/tests/integration.sh` from the project root. The latter
requires PyMySQL and uses disposable fixtures for all nine stations. Install Python jsonschema
4.18+ for additional response validation. The local README sample contains
only Sonbesie and the download log.

Before rollout, verify SELECT access for each mapped table with the web
reader and support for the MariaDB session settings. No write permissions
on observation tables are needed. The station-aware routes share two query
slots and a five-second SQL statement timeout. Sonbesie summaries scan calendar
windows. Legacy Sonbesie arrays stream directly. Station history and summaries
return a nullable `next_cursor`. Repeat the original request with `cursor` set
to that value until it is null. Data pages target 4 MiB over HTTP and 48 KiB
over MCP. No fixed field count, date span or per-client read quota applies.

### Station metadata

The download page, API, JSON-LD and MCP use `station_catalogue()`. A reviewed
snapshot of the public columns of six WeatherStations rows lives in
`app/station-registry.json`. Refresh from the project root with
`ssh weather@www1.sun.ac.za 'cd weather-site && python -' < deploy/station-registry.py > /tmp/stations.json`.
Review the diff before replacing the snapshot. Never export the full table.
The snapshot keeps file-backed queries independent of database availability.
Reviewed quality corrections, field mappings and external series live in
`app/stations.php`. Series carry original citations and licences. Unknown
source URLs and retrieval dates are null. For LCAO see each record’s checked_at.

`app/file-observations.php` reads date-ordered CSV files and same-basename
CSV members of ZIP files in resources. Configure trusted file and column names
in code. Empty values are missing. File summaries and SQL summaries share
the same calendar, duplicate and coverage checks.

The summary cache has 256 slots of at most 256 KiB of JSON each under
`var/cache`. Entries expire after 60 seconds for recent queries or 15 minutes
for older ones. After data corrections allow that interval for cached results
to expire, or bump the cache key version in `serve_observations` for immediate
invalidation. The same directory holds work locks.

## Web API controls

See [API and MCP usage analytics](docs/analytics.md) for the optional GA4 worker, private configuration, event definitions and tests.

The API targets PHP 7.3 or later. It uses native MySQL prepared statements,
returns JSON errors, and logs exceptions without their arguments or messages
in `var/log/php_errors.log`. Keep FPM display_errors off and log_errors on
for startup failures too. The shared debug flag no longer enables web output.
Only serve `public/`. The HTML pages include referrer and basic content policies.
Additional browser headers use `public/.htaccess` with mod_headers and
AllowOverride FileInfo. See the rollout checks below before deployment.

Downloads require an application/json POST of at most 4096 bytes with
agreement and email, plus either an archive ID or inclusive Unix bounds.
Large exports use temporary disk space for both the CSV and ZIP.
Keep archive files as regular files under the configured
private directory. Keep var/log, var/cache and var/tmp as real directories
under the private var root, which can itself be a symlink. Allow PHP to write
only runtime data. Each export or render creates a temporary directory with
mode 0700. The forecast and cloud clients require direct HTTPS responses.

### Database accounts

Without extra settings PHP uses the existing [database] section. To separate
credentials, provision a SELECT-only account on SB_TMin and an INSERT-only
account on weatheDataDownload. Set WEATHER_WEB_SETTINGS in the PHP-FPM pool
to the absolute path of a private INI file outside the checkout (mode 0600).
Use [web_read] and [download_log] instead of [database]. Each section needs
host, port, database, username and password as in settings.conf.template.
Include [paths] data_dumps too. An explicitly selected file requires both
roles and never falls back to the collector settings. Separate operating
system accounts and permissions are needed to prevent PHP from reading
collector credentials. No account or grant changes happen automatically.

### Local regression checks

Run `php deploy/dev/tests/controls.php` and both Node scripts in
`deploy/dev/tests/`. With the local sample container running, run
`python3 deploy/dev/tests/api-local.py`. It creates a temporary site on
loopback, uses the sample database only, inserts test download log entries,
and requires DNS for example.com, PHP GD, ZIP, pdo_mysql and working xplanet.
It uses local forecast and cloud fixtures. The suite checks both one-day and
three-month ZIP downloads. The legacy image uses the Debian archive for
Bullseye security packages and is for local compatibility testing only.
For the PHP 7.3.33 run on Linux, start the sample database
as described above and run these commands from the checkout root.

```sh
docker build -t stellenbosch-weather-debug-php73 -f deploy/dev/Dockerfile.php73 deploy/dev
docker run --rm --network host -v "$PWD:/app:ro" -w /app stellenbosch-weather-debug-php73 \
  sh -ec 'php -v; php deploy/dev/tests/controls.php; python3 deploy/dev/tests/api-local.py'
```

The test server listens on loopback only. The checkout stays read-only and
the suite writes its fixtures and generated files under the container's /tmp.
Stop the sample database afterwards if you started it for this run.

## Hardening rollout and verification

Use the workspace deployment instructions. Pause the three collectors and let
old processes finish before changing from PID files to advisory locks. Keep
the existing public_html symlink. These changes do not switch deployment
layouts, change database grants or install cron entries.

- Verify Apache permits `FileInfo` overrides in public/ or ignores .htaccess
  altogether. A restricted override list may cause HTTP 500. Check HTML,
  JavaScript and an API route immediately after rollout. If overrides are
  disabled, the administrator can use deploy/static-headers.conf instead.
  With mod_headers enabled expect a one-hour static asset lifetime, HTML
  revalidation and a report-only CSP for review in browser developer tools.
  HTTPS responses advertise one day of HSTS for this host only. Check for
  existing host-level policies before rollout. Run `bash deploy/dev/tests/headers.sh`
  locally with Apache 2.4 on Debian/Ubuntu and port 19873 free.
- PHP caps memory at 128 MiB when the host allows more. Verify
  /usr/bin/timeout is available to FPM for the 20-second xplanet deadline.
  Two concurrent downloads are allowed per shared cache directory. Each
  forecast or image has one refresh slot. During refresh or failure a cached
  result up to 24 hours old carries X-Weather-Cache: stale and no-store.
  Forecast JSON also reports data_source=stale. A busy resource with no
  fallback returns 503 with Retry-After. Leave lock files in var/cache and
  var/run in place. Per-client request limits require a host or proxy policy.
- GET /api/health/ returns status and age_seconds from SB_TMin in SAST.
  Warning starts at five minutes. Missing readings, timestamps over a minute
  ahead or readings at least 15 minutes old return critical and HTTP 503.
  Database errors use the standard generic 500 response.
- Each scheduled collector writes var/run/{TMin,THour,Thermocouple,TDay}.json
  with last attempt, success, latest reading, insert count and failure count.
  Timeouts in seconds can be overridden via WEATHER_DB_TIMEOUT (connect, 5),
  WEATHER_HTTP_TIMEOUT (10), WEATHER_DEADLINE (45 for minutes, 180 otherwise),
  WEATHER_CATCHUP_TIMEOUT (90) and WEATHER_CATCHUP_DEADLINE (600 from the
  catch-up decision). Requests above five records (65 for Thermocouple) or
  explicit --records use catch-up settings. Network reads retry twice with
  one and two seconds of backoff. The process deadline covers database waits.
- After all four jobs have completed, run `python services/monitor.py --check`.
  Exit codes 0, 1 and 2 denote healthy, warning and critical. See
  services/monitor.py for age limits. Other thresholds are 80/90 percent
  disk utilisation and 3/10 consecutive failed attempts. Verify cron mail
  delivery before enabling the commented five-minute job in deploy/crontab.example.
  Scheduled checks print changes and recoveries. The external GitHub monitor
  runs manually or every six hours when repository variable WEATHER_MONITOR
  is true. It checks TLS expiry and two public readings 90 seconds apart.
  Configure GitHub Actions failure notifications for the operator.
- `python services/cleanup.py` previews abandoned workspaces. Enable the
  example cron line with --apply to remove only matching workspaces and
  files older than 24 hours. Download records in `weatheDataDownload` are
  kept indefinitely. Cleanup never accesses the database or historical archives.

GitHub Actions runs checks on pushes and pull requests. Reproduce the
integration job with `bash deploy/dev/tests/integration.sh` with port 13316
free. It creates and stops a disposable MariaDB container using synthetic
data. Set WEATHER_TEST_PHP73=1 to also test with the local PHP 7.3 image.
Dependabot checks pip and Actions weekly. Update chart script versions and
SHA-384 integrity attributes together on all pages that include them.

## Historical daily rainfall

The fixed [NOAA GHCN-Daily distribution on AWS](https://registry.opendata.aws/noaa-ghcn/)
is published by NOAA NODD under CC0 1.0. This is the source of the TNK
and historical Elsenburg archives. The university's Elsenburg records
from September 1995 retain their PDDL terms. Read the licence per series.

Rebuild the reviewed 2026-12-28 snapshot from the project root with Python 3.
The importer checks SHA-256 digests before writing either station. If NOAA
revises the files, compare the observations, coverage and flags before
updating the expected digests and access date.

```sh
folder=$(mktemp -d)
for id in SF000215910 SF000216550; do
    curl -fsSL "https://noaa-ghcn-pds.s3.amazonaws.com/csv/by_station/$id.csv" -o "$folder/$id.csv"
done
python3 deploy/import-ghcn.py "$folder"
php deploy/dev/tests/ghcn.php
node deploy/dev/tests/rainfall.cjs
```

Keep both ZIPs under resources/ and public/rainfall/ghcn.json together.
PHP reads the ZIPs directly for history, summaries and bulk downloads.
No migration, cron job or copy to data-dumps is needed. Each CSV retains
reported rainfall and NOAA flags. Only readings with an empty quality
flag contribute to sums. January 1903 at Elsenburg is incomplete because
24 January failed the climatological outlier check. The rainfall table
prefers TNK for the historical period and uses complete Elsenburg months
where TNK is absent. Use the individual stations for climate analysis.

### TNK location

TNK means Tronk (jail). NOAA lists 33.93° S, 18.87° E and 122 m.
The [Stellenbosch Heritage Foundation](https://www.stellenboschheritage.co.za/property/theological-seminary)
dates demolition of the jail adjoining the seminary to 1905.
[National Archives record ZA SAB URU_1253_79_1](https://www.nationalarchives.gov.za/search-the-collections?field_end_date_date=&field_start_date_date=&items_per_page=10&page=798541&search_api_views_fulltext=&search_api_views_fulltext_op=AND)
identifies the new gaol block between Ryneveld, Muller and Andringa streets.
The catalogue entry is undated. The [present prison](https://maps.app.goo.gl/xPp8GS5YiEg1ycKB7)
fits that description. Neither source documents the gauge installation
or any moves over 1878–1985. Keep the NOAA coordinates approximate.
