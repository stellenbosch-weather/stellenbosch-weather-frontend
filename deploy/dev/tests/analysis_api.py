"""Validate full-day analysis against independent calculations from raw fixture data."""
import csv
import datetime as dt
import io
import json
import pathlib
import time
from urllib.parse import urlencode


def check_analysis(request):
    spec = json.loads((pathlib.Path(__file__).resolve().parents[3] / 'public/api/openapi.json').read_text())

    def analyse(status=200, **changes):
        params = dict(station='sb', field='AirTC_Avg', start='2022-02-01', end='2022-02-02')
        params.update(changes)
        data = request('analysis/?' + urlencode(params), status)
        if params.get('format') == 'csv':
            return list(csv.DictReader(io.StringIO(data.decode())))
        result = json.loads(data)
        if status == 200:
            try:
                from jsonschema import Draft202012Validator
            except ImportError:
                return result
            Draft202012Validator({'$ref': '#/components/schemas/Analysis',
                                  'components': spec['components']}).validate(result)
        return result

    start = int(dt.datetime.fromisoformat('2022-02-01T00:00:00+02:00').timestamp())
    readings = json.loads(request('history/?station=sb&fields=AirTC_Avg,SunWM_Avg&start=%s&end=%s' %
                                  (start, start + 2879 * 60), 200))['data']
    temperatures = [float(row['values']['AirTC_Avg']) for row in readings]
    irradiation = sum(float(row['values']['SunWM_Avg']) / 60000 for row in readings)
    obs = analyse()['periods'][0]
    assert obs['valid'] == 2880 and obs['coverage_percent'] == 100
    assert abs(obs['value'] - sum(temperatures) / len(temperatures)) < 1e-7
    assert obs['min'] == min(temperatures) and obs['max'] == max(temperatures)
    assert obs['min_date'] == obs['max_date'] == '2022-02-01'
    gdd = dict(metric='growing_degree_days', base_c=10)
    days = [temperatures[:1440], temperatures[1440:]]
    expected = sum(max(0, (min(day) + max(day))/2 - 10) for day in days)
    assert analyse(**gdd)['periods'][0]['value'] == expected == 2
    solar = dict(field='SunWM_Avg', metric='solar_energy')
    energy = analyse(**solar)
    assert energy['unit'] == 'kWh/m²' and abs(energy['periods'][0]['value'] - irradiation) < 1e-7
    compare = dict(end='2022-02-01', compare_start='2022-02-02', compare_end='2022-02-02')
    assert analyse(**solar, **compare)['difference'] == -3
    rows = analyse(format='csv', **solar, **compare)
    assert len(rows) == 2 and float(rows[1]['difference']) == -3 and rows[0]['unit'] == 'kWh/m²'
    assert analyse(**solar, compare_start='2022-02-02', compare_end='2022-02-02')['difference'] is None
    partial = analyse(**solar, end='2022-02-03')
    assert partial['warning'] and partial['periods'][0]['value'] is None
    assert partial['periods'][0]['max_date'] is None
    assert partial['periods'][0]['first_incomplete_date'] == '2022-02-03'
    assert analyse(station='rm', field='Rain_mm', start='2014-02-03', end='2014-02-04')['periods'][0]['value'] is None
    assert analyse(station='dc', field='Temperature', start='2014-02-03',
                   end='2014-02-04')['periods'][0]['min_date'] == '2014-02-04'
    for id_, day in [('mm','2011-02-01'), ('mr','2014-06-13'), ('ee','2011-02-01')]:
        assert analyse(station=id_, field='tempout', start=day, end=day)['periods'][0]['max_date'] == day
    monthly = dict(station='elsenburg', field='AveT', start='2012-04-01', end='2012-04-30')
    assert analyse(**monthly)['periods'][0]['max_date'] == '2012-04-30'
    analyse(400, **monthly, compare_start='2012-05-01', compare_end='2012-05-31')
    for changes in [dict(start='2022-02-30'), dict(compare_start='2022-02-01'), dict(field='RH,AirTC_Avg'),
                    dict(base_c=3), dict(metric='growing_degree_days'), dict(metric='solar_energy'),
                    dict(format='xml'), dict(field='Rain_1_Accumulated'), dict(station='other'),
                    dict(end='2024-02-01'), dict(metric='growing_degree_days', base_c='NaN')]:
        analyse(400, **changes)
    t = time.monotonic()
    result = analyse(start='2023-01-01', end='2023-12-31', compare_start='2024-01-01',
                     compare_end='2024-12-31')
    assert result['periods'][0]['valid'] == 525600 and result['difference'] is None
    print('Analysis passed. Two-year comparison %.3fs, %d JSON bytes' %
          (time.monotonic() - t, len(json.dumps(result))))
