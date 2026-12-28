"""Build the two fixed CC0 daily archives and the rainfall page from NOAA NODD."""
import calendar
import csv
import datetime
import hashlib
import io
import json
from pathlib import Path
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[1]
STATIONS = {
    'tnk': ('SF000216550', 'Stellenbosch (Tronk)',
            'a0acaca03640092906de3d69a8fd65b176c4690e59964986f1a23f49d98932a5'),
    'elsenburg': ('SF000215910', 'Elsenburg',
                  'ba8805688072681affe335d22801715442252bb543066ad08614ee6b58d61504'),
}


def build(folder, station, name, digest):
    source = (folder / (station + '.csv')).read_bytes()
    if hashlib.sha256(source).hexdigest() != digest:
        raise ValueError('Review changed NOAA snapshot before importing ' + station)
    daily = io.StringIO()
    writer = csv.writer(daily, lineterminator='\n')
    writer.writerow(['Date', 'Rain_mm', 'Reported_mm', 'M_FLAG', 'Q_FLAG', 'S_FLAG'])
    months = {}
    last = ''
    for row in csv.DictReader(io.StringIO(source.decode('ascii'))):
        date = datetime.datetime.strptime(row['DATE'], '%Y%m%d').date().isoformat()
        value = int(row['DATA_VALUE'])
        if (row['ID'] != station or row['ELEMENT'] != 'PRCP' or date <= last or
                value < 0 or row['OBS_TIME'] or row['M_FLAG'] or row['S_FLAG'] != 'I'):
            raise ValueError(row)
        last = date
        flag = row['Q_FLAG']
        mm = f'{value / 10:.1f}'
        writer.writerow([date, '' if flag else mm, mm, row['M_FLAG'], flag, row['S_FLAG']])
        values = months.setdefault(date[:7], [])
        if not flag:
            values.append(value)

    notes = f"""Daily rainfall at {name} ({station})
Derived from NOAA GHCN-Daily, Menne et al. (2012), doi:10.7289/V5D21VHZ
Accessed 2026-12-28 via https://registry.opendata.aws/noaa-ghcn/
https://noaa-ghcn-pds.s3.amazonaws.com/csv/by_station/{station}.csv
CC0 1.0 https://creativecommons.org/publicdomain/zero/1.0/
Calendar dates. Missing dates have no row. Zero is a measured dry day.
Reported_mm converts the original tenths to mm. Rain_mm omits failed quality checks.
M_FLAG measurement, Q_FLAG quality (O climatological outlier), S_FLAG source (I international).
Flag definitions https://www.ncei.noaa.gov/pub/data/ghcn/daily/readme.txt
"""
    archive = io.BytesIO()
    with zipfile.ZipFile(archive, 'w') as output:
        for filename, text in [(station + '.csv', daily.getvalue()), ('README.txt', notes)]:
            output.writestr(zipfile.ZipInfo(filename), text, compress_type=zipfile.ZIP_DEFLATED)
    totals = {}
    for month, values in months.items():
        days = calendar.monthrange(*map(int, month.split('-')))[1]
        totals[month] = dict(value=sum(values) / 10 if values else None, complete=len(values) == days)
    return archive.getvalue(), totals


if __name__ == '__main__':
    folder = Path(sys.argv[1])
    results = {key: build(folder, *info) for key, info in STATIONS.items()}
    for key, (archive, _) in results.items():
        (ROOT / 'resources' / (STATIONS[key][0] + '.zip')).write_bytes(archive)
    with (ROOT / 'public/rainfall/ghcn.json').open('w') as output:
        json.dump({k: v[1] for k, v in results.items()}, output, separators=(',', ':'))
        output.write('\n')
