"""Station-aware endpoints against the disposable MariaDB fixtures."""
import concurrent.futures
import fcntl
import socket
import subprocess
import datetime as dt
import json
import urllib.request
import urllib.parse
import time


def check_observations(request, base, site, env):
    def epoch(date):
        return int(dt.datetime.fromisoformat(date + 'T00:00:00+02:00').timestamp())

    def read(station, fields, day, interval='daily', days=1, status=200):
        route = 'summary/' if interval else 'history/'
        params = dict(station=station, fields=fields, start=epoch(day), end=epoch(day) + 86400 * days - 1)
        if interval:
            params['interval'] = interval
        return json.loads(request(route + '?' + urllib.parse.urlencode(params), status))

    request('current/?station=rm', 400)
    request('summary/', 400)
    assert len(json.loads(request('summary/?fields=AirTC_Avg&start=0&end=31708800', 200))['data']) == 368
    assert len(json.loads(request('summary/?fields=AirTC_Avg&start=0&end=86400&interval=minute', 200))['data']) == 1441
    request('history/?station[]=mm&start=0&end=1', 400)
    request('history/?station=mm&fields=tempout&start=0&end=604801', 200)
    for station, fields in [('x', 'tempout'), ('mm', 'Rain_mm'), ('ee', 'tempout,tempout')]:
        read(station, fields, '2011-02-01', status=400)
    for station, expected, temperature in [('mm', 144, 19), ('ee', 1440, 25), ('mr', 96, 7.7)]:
        day = '2014-06-13' if station == 'mr' else '2011-02-01'
        bucket = read(station, 'tempout', day)['data'][0]
        assert bucket['expected'] == expected and abs(bucket['values']['tempout']['mean'] - temperature) < .001
        assert not bucket['values']['tempout']['complete']
        assert read(station, 'tempout', day, None)['data'][0]['time'].startswith(day)
    dc = read('dc', 'Temperature,Rain', '2014-02-03', None)
    assert dc['data'][0]['time'] == '2014-02-03 20:28:55'
    assert len(dc['data']) == 2
    assert dc['age_seconds_at_generation'] > 86400
    assert dc['latest_in_range'] == '2014-02-03 23:59:55'
    dc_raw = dc
    dc_rain = read('dc', 'Rain_mm', '2017-01-01', None, 365)
    assert dc_rain['cadence'] == 'monthly' and len(dc_rain['data']) == 6
    assert dc_rain['data'][1] == {'time':'2017-08-01', 'values':{'Rain_mm':'66.6'}}
    assert dc_rain['station']['fields']['Rain_mm']['unit'] == 'mm'
    assert dc_rain['age_seconds_at_generation'] is None
    estimates = read('dc', 'Rain_mm', '2017-01-01', 'monthly', 365)['data']
    assert estimates[1]['values']['Rain_mm']['sum'] is None
    assert estimates[7]['values']['Rain_mm']['sum'] == 66.6
    annual_dc = read('dc', 'Rain_mm', '2017-01-01', 'yearly', 365)['data'][0]
    assert annual_dc['expected'] == 12 and annual_dc['samples'] == 6
    assert annual_dc['values']['Rain_mm']['sum'] == 205.2 and not annual_dc['values']['Rain_mm']['complete']
    read('dc', 'Rain_mm', '2017-01-01', 'daily', status=400)
    read('dc', 'Rain_mm,Rain', '2017-01-01', None, status=400)
    dc = read('dc', 'Temperature,Rain', '2014-02-03', days=2)['data']
    assert [b['samples'] for b in dc] == [2, 1]
    assert 'sum' not in dc[0]['values']['Rain']
    rm = read('rm', 'Rain_mm,Humidity', '2014-02-03', days=2)
    assert 'uncertain' in rm['station']['quality']
    assert rm['data'][0]['duplicates'] == 1 and rm['data'][0]['values']['Rain_mm']['sum'] is None
    assert rm['data'][0]['values']['Humidity']['valid'] == 1
    assert abs(rm['data'][1]['values']['Rain_mm']['sum'] - 1.51) < .001
    long_series = read('sb', 'AirTC_Avg', '2022-12-31', 'yearly', 368)
    assert [r['samples'] for r in long_series['data']] == [0, 525600, 0]
    assert long_series['next_cursor'] is None
    assert len(read('tnk', 'Rain_mm', '1878-10-01', None, 365*35)['data']) > 11000
    early = read('tnk', 'Rain_mm', '1878-10-01', 'monthly', 31)
    assert early['data'][0]['values']['Rain_mm']['sum'] == 111.2
    assert early['data'][0]['expected'] == 31 and early['timezone'] == '+02:00'
    assert read('tnk', 'Rain_mm', '1954-07-01', 'monthly', 31)['data'][0]['samples'] == 0
    flagged = read('elsenburg', 'Rain_mm', '1903-01-24', None)['data'][0]
    assert flagged['q_flag'] == 'O' and flagged['reported_mm'] == '253.9' and flagged['values']['Rain_mm'] is None
    january = read('elsenburg', 'Rain_mm', '1903-01-01', 'monthly', 31)['data'][0]['values']['Rain_mm']
    assert january['valid'] == 30 and not january['complete'] and january['sum'] == 193.8
    read('elsenburg', 'AveT', '1903-01-01', status=400)
    read('elsenburg', 'Rain_mm', '2012-05-01', status=400)
    read('elsenburg', 'AveT', '2012-04-01', status=400)
    read('elsenburg', 'AveT', '2012-04-30', 'monthly', 2, 400)
    e = read('elsenburg', 'AveT', '2012-04-01', 'monthly', 30)
    assert e['cadence'] == 'monthly' and e['data'][0]['expected'] == 1
    assert e['data'][0]['values']['AveT']['complete']
    assert read('elsenburg', 'AveT', '2012-05-01', None)['data'][0]['time'] == '2012-05-01'
    missing = read('elsenburg', 'AveT', '2013-09-01', 'monthly', 30)['data'][0]
    assert missing['expected'] == 30 and missing['values']['AveT']['mean'] is None
    assert missing['values']['AveT']['coverage_percent'] == 0
    read('lcao', 'Rain_mm', '2024-02-01', 'daily', status=400)
    lcao = read('lcao', 'Rain_mm', '2024-01-01', None, 91)
    assert lcao['age_seconds_at_generation'] is None and lcao['station']['license'] is None
    assert [r['values']['Rain_mm'] for r in lcao['data']] == ['1.0', '12.3', '0.0']
    assert [r['provisional'] for r in lcao['data']] == [False, False, True]
    months = read('lcao', 'Rain_mm', '2024-02-01', 'monthly', 90)['data']
    assert months[0]['values']['Rain_mm']['complete'] and months[0]['samples'] == 1
    assert months[1]['provisional'] and not months[1]['values']['Rain_mm']['complete']
    assert months[2]['values']['Rain_mm']['sum'] is None
    annual = read('lcao', 'Rain_mm', '2024-01-01', 'yearly', 366)
    period = annual['data'][0]
    assert period['checked_at'] == lcao['data'][0]['checked_at'] == '2024-03-02T09:00:00Z'
    assert period['expected'] == 12 and period['samples'] == 3 and period['provisional']
    assert period['values']['Rain_mm']['sum'] == 13.3
    sb = read('sb', 'Rain_1_Tot', '2024-02-01', 'monthly', 29)
    rain = sb['data'][0]['values']['Rain_1_Tot']
    assert rain['sum'] == sum(.25 for i in range(29*1440) if i % 10 == 0)
    assert rain['valid'] == 41760 and rain['coverage_percent'] == 100
    cache = site / 'var/cache'
    with (cache / 'observations-0.lock').open('a') as a, (cache / 'observations-1.lock').open('a') as b:
        for handle in (a, b):
            fcntl.flock(handle, fcntl.LOCK_EX)
        assert read('sb', 'Rain_1_Tot', '2024-02-01', 'monthly', 29) == sb
        read('sb', 'Rain_1_Tot', '2024-02-02', status=503)
    # Apply the contract to representative real HTTP responses when jsonschema is installed.
    try:
        from jsonschema import Draft202012Validator
    except ImportError:
        pass
    else:
        doc = json.loads((site / 'public/api/openapi.json').read_text())
        for route, response in [('history', lcao), ('summary', annual), ('history', dc_raw), ('history', dc_rain), ('summary', sb), ('summary', rm), ('summary', e)]:
            schema = doc['paths']['/' + route + '/']['get']['responses']['200']['content']['application/json']['schema']
            Draft202012Validator(dict(schema, components=doc['components'])).validate(response)
    assert read('sb', 'Rain_1_Tot', '2024-03-01', 'hourly')['data'][0]['values']['Rain_1_Tot']['sum'] is None
    assert read('sb', 'Rain_1_Tot', '2026-08-01', 'minute')['data'][0]['values']['Rain_1_Tot']['sum'] == 0
    start = time.monotonic()
    year = read('sb', 'Rain_1_Tot,AirTC_Avg', '2026-01-01', 'yearly', 365)
    assert year['data'][0]['expected'] == 525600 and year['data'][0]['samples'] == 91981
    print('Station checks passed. Year query %.3fs, %d JSON bytes' %
          (time.monotonic() - start, len(json.dumps(year))))


    # Separate PHP workers share the same cache, work slots and MariaDB.
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        address = '127.0.0.1:%d' % sock.getsockname()[1]
    worker = subprocess.Popen(['php', '-S', address, '-t', 'public'], cwd=site, env=env)
    try:
        for attempt in range(50):
            try:
                with socket.create_connection(address.split(':')):
                    break
            except OSError:
                time.sleep(.05)

        def measure(host, interval):
            query = urllib.parse.urlencode(dict(station='sb', fields='Rain_1_Tot,AirTC_Avg',
                start=epoch('2023-01-01'), end=epoch('2024-01-01')-1, interval=interval))
            begin = time.monotonic()
            with urllib.request.urlopen(host + '/api/summary/?' + query, timeout=15) as response:
                payload = response.read()
                assert 'X-Weather-Cache' not in response.headers
            buckets = json.loads(payload)['data']
            assert sum(b['samples'] for b in buckets) == 525600
            assert all(b['values']['Rain_1_Tot']['complete'] for b in buckets)
            return (interval, round(time.monotonic()-begin, 3), len(payload))

        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            runs = [pool.submit(measure, base, 'yearly'),
                    pool.submit(measure, 'http://' + address, 'monthly')]
            print('Concurrent full year (interval, seconds, bytes)', [r.result() for r in runs])
    finally:
        worker.terminate()
        worker.wait()
