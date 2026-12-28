"""Export only reviewed public station metadata. Run from the project root."""
from __future__ import print_function
import json
import sys
sys.path.insert(0, 'services')
from settings_loader import load_settings
try:
    import MySQLdb as driver
except ImportError:
    import pymysql as driver

codes = {'S-B': 'sb', 'M&M': 'mm', 'M-R': 'mr', 'D-C': 'dc', 'E&E': 'ee', 'R-M': 'rm'}
config = load_settings()
db = driver.connect(host=config.get('database', 'host'), port=config.getint('database', 'port'),
                    user=config.get('database', 'username'), passwd=config.get('database', 'password'),
                    db=config.get('database', 'database'), charset='utf8mb4', connect_timeout=5)
try:
    cur = db.cursor()
    cur.execute('SELECT ShortName, FullName, StationType, Location, Accuracy FROM WeatherStations '
                'WHERE ShortName IN (%s,%s,%s,%s,%s,%s)', tuple(codes))
    stations = {}
    for code, name, instrument, location, accuracy in cur:
        key = codes[code]
        if key in stations or not all([name, instrument, location, accuracy]):
            raise ValueError('Duplicate or incomplete registry entry')
        stations[key] = dict(code=code, name=name, instrument=instrument, location=location, accuracy=accuracy)
    if len(stations) != len(codes):
        raise ValueError('Missing station')
    print(json.dumps(stations, sort_keys=True, indent=2, separators=(',', ': ')))
finally:
    db.close()
