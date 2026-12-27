#!/bin/bash
# Create an isolated synthetic sample, separate from the developer's existing database.
set -eu
db=$(docker run --rm -d -p 127.0.0.1:13316:3306 \
    -e MARIADB_RANDOM_ROOT_PASSWORD=yes -e MARIADB_DATABASE=weather_dev \
    -e MARIADB_USER=weather_dev -e MARIADB_PASSWORD=local-weather-only mariadb:10.11)
trap 'docker stop "$db" >/dev/null' EXIT
for attempt in {1..60}; do
    if docker exec "$db" healthcheck.sh --connect --innodb_initialized; then break; fi
    sleep 1
done
docker exec -i "$db" mariadb -uweather_dev -plocal-weather-only weather_dev < deploy/dev/tests/fixture.sql
docker exec -i "$db" mariadb -uweather_dev -plocal-weather-only weather_dev < migrations/20261227_lcao_monthly.sql
python3 deploy/dev/tests/lcao_import.py
export WEATHER_STATION_FIXTURES=1
python3 deploy/dev/tests/api-local.py
if [[ "${WEATHER_TEST_PHP73:-}" == 1 ]]; then
    docker run --rm -e WEATHER_STATION_FIXTURES=1 --network host -v "$PWD:/app:ro" -w /app stellenbosch-weather-debug-php73 \
        sh -ec 'php deploy/dev/tests/controls.php; python3 deploy/dev/tests/api-local.py'
fi
