# Stellenbosch Weather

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

Run `python3 -m unittest discover -s services/sonbesie/tests -q` for the collector regression suite. Run `php -l` on PHP files using the confirmed server-compatible PHP version. Verify `bin/xplanet --version` on the server and test execution through PHP. Confirm a plain clone has no Git submodules or gitlinks. Check `git status --short` after normal operation; it should be clean.

Keep logs outside Git. `deploy/logrotate.conf` rotates `/home/weather/var/log/*.log` daily, retains 14 compressed copies, and uses `copytruncate` for cron redirection. The example crontab runs `/usr/sbin/logrotate` as `weather` with state in `/home/weather/var/run/logrotate.status`. Review old files in `/home/weather/services` separately before deleting or archiving them. The two rain migrations in `migrations/` are not repeatable; inspect the database columns before applying either, and do not run migrations during the repository cutover.

See `deploy/import-history.md` for the history graph, source revisions, and the redacted older-site import.

The observed server baseline is RHEL 7.9, Apache 2.4.34, PHP 5.4.16 CLI, PHP 7.3.33 FPM under `weather`, Python 2.7.5, and Git 1.8.3.1. Web PHP can read the existing private configuration and dumps and execute the current xplanet binary; symlink serving and the new checkout context remain to be checked.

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

## Web API controls

The API targets PHP 7.3 or later. It uses native MySQL prepared statements,
returns JSON errors, and logs exceptions without their arguments or messages
in `var/log/php_errors.log`. Keep FPM display_errors off and log_errors on
for startup failures too. The shared debug flag no longer enables web output.
Only serve `public/`. The HTML pages include referrer and basic content policies.
An administrator can include `deploy/static-headers.conf` in the Apache virtual
host for additional HTML response headers. It requires mod_headers.

History accepts up to seven days. Downloads require an application/json POST
of at most 4096 bytes with agreement and email, plus either an archive ID or
a range of at most 93 days. Times are Unix seconds. Split longer exports into
separate requests. Keep archive files as regular files under the configured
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
