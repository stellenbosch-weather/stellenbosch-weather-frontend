"""One-off read-only export of retired gauges. Run from the checkout root."""
from __future__ import print_function
import json
import sys
import MySQLdb

sys.path.insert(0, 'services')
from settings_loader import load_settings

config = load_settings()
db = MySQLdb.connect(host=config.get('database', 'host'), port=config.getint('database', 'port'),
                     user=config.get('database', 'username'), passwd=config.get('database', 'password'),
                     db=config.get('database', 'database'))
cur = db.cursor()
cur.execute("SET SESSION time_zone = '+02:00', max_statement_time = 45")
cur.execute("START TRANSACTION READ ONLY")
archive = {}
for station, table, stamp, field in [
        ('elsenburg', 'Elsenburg', 'Date', 'Rain'),
        ('mm', 'WeatherMM', 'timestamp', 'rain'),
        ('ee', 'WeatherEE', 'timestamp', 'rain'),
        ('mr', 'Weather_mmroof', 'timestamp', 'rain'),
        ('rm', 'Weather_rainmeter', 'Datetime', 'Rain_mm')]:
    metric = 'ROUND(SUM({0}), 2)'.format(field)
    coverage = ('SUM(IF(rain IS NULL, 0, arcint))' if station in ('mm', 'ee', 'mr')
                else 'COUNT({0})'.format(field))
    cur.execute("""SELECT DATE_FORMAT({stamp}, '%Y-%m'), {metric}, {coverage},
        COUNT(DISTINCT IF({field} IS NULL, NULL, DATE({stamp}))),
        COUNT(*) - COUNT(DISTINCT {stamp}), MIN({field})
        FROM {table} GROUP BY 1 ORDER BY 1""".format(
            stamp=stamp, field=field, table=table, metric=metric, coverage=coverage))
    archive[station] = {}
    for month, amount, samples, days, duplicates, low in cur.fetchall():
        valid = low is not None and low >= 0 and not duplicates
        archive[station][month] = dict(value=float(amount) if valid else None,
                                       coverage=int(samples or 0), days=int(days))
db.close()
print(json.dumps(archive, sort_keys=True, separators=(',', ':')))
