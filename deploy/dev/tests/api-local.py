"""Local integration tests with the README sample database and PHP with GD, ZIP and pdo_mysql."""
import fcntl
import hashlib
import io
import json
import os
import pathlib
import shutil
import socket
import subprocess
import sys
import struct
import tempfile
import time
import urllib.error
import urllib.request
import zipfile

root = pathlib.Path(__file__).resolve().parents[3]


def request(path, status, body=None):
    url = base + (path if path.startswith('/') else '/api/' + path)
    req = urllib.request.Request(url, data=body,
                                 headers={'Content-Type': 'application/json'})
    try:
        response = urllib.request.urlopen(req, timeout=30)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        content = response.read()
        assert response.status == status, (path, response.status, content[:100])
        assert response.headers['X-Content-Type-Options'] == 'nosniff'
        assert response.headers['X-Frame-Options'] == 'DENY'
        assert "default-src 'none'" in response.headers['Content-Security-Policy']
        assert 'camera=()' in response.headers['Permissions-Policy']
        if status == 503 and path != 'health/':
            assert response.headers['Retry-After'] == '10'
        return content


with tempfile.TemporaryDirectory() as folder:
    site = pathlib.Path(folder)
    for name in ['app', 'public/api', 'public/mcp', 'public/rainfall']:
        shutil.copytree(root / name, site / name)
    for name in ['resources', 'bin']:
        (site / name).symlink_to(root / name)
    for name in ['cache', 'log', 'tmp']:
        (site / 'var' / name).mkdir(parents=True)
    cache = site / 'var/cache'
    (cache / 'met-no-stellenbosch-forecast.json').write_text(json.dumps({
        'expires': 'tomorrow', 'properties': {'timeseries': []}}))
    subprocess.run(['php', '-r', '$img=imagecreatetruecolor(2048,1024); imagefill($img,0,0,0xffffff); imagepng($img,$argv[1]);',
                    str(cache / 'clouds_alpha_2048x1024.png')], check=True)
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        address = '127.0.0.1:%d' % sock.getsockname()[1]
    base = 'http://' + address
    settings = site / 'web.ini'
    env = dict(os.environ, WEATHER_WEB_SETTINGS=str(settings))
    server = subprocess.Popen(['php', '-d', 'memory_limit=128M', '-d', 'output_buffering=On',
                               '-S', address, '-t', 'public'], cwd=site, env=env)
    try:
        for attempt in range(50):
            try:
                with socket.create_connection(address.split(':')):
                    break
            except OSError:
                time.sleep(.05)
        assert len(json.loads(request('stations/', 200))) == 9
        request('stations/', 405, b'{}')
        assert json.loads(request('current/', 500)) == {'error': 'Unable to complete request.'}
        assert 'RuntimeException' in (site / 'var/log/php_errors.log').read_text()
        db = ('host=127.0.0.1\nport=13316\ndatabase=weather_dev\n'
              'username=weather_dev\npassword=local-weather-only\n')
        settings.write_text('[web_read]\n' + db + '[download_log]\n' + db +
                            '[paths]\ndata_dumps=' + folder + '\n')
        settings.chmod(0o600)
        assert json.loads(request('current/', 200))['TimeStamp']
        if os.getenv('WEATHER_STATION_FIXTURES'):
            archive = json.loads(request('/rainfall/archive.php', 200))
            assert archive[-2]['values']['Rain_mm'] == '12.3'
            assert archive[-1]['provisional'] and archive[-1]['checked_at'] == '2024-03-02T09:00:00Z'
            rain = json.loads(request('/rainfall/sonbesie.php', 200))
            if '2026-11' in rain and time.time() >= 1796076000:
                assert rain['2026-11'] == dict(value=3, complete=True, method='daily')
            import ga4_http
            ga4_http.enable(site, base, request)
            from mcp_http import check_mcp
            check_mcp(base, cache, request)
            # Isolate the rate budget of the two test suites.
            for counter in cache.glob('reads-*.count'):
                counter.unlink()
            from observations import check_observations
            check_observations(request, base, site, env)
        assert json.loads(request('health/', 503))['status'] == 'critical'
        assert len(json.loads(request('history/?start=1794261600&end=1794347999', 200))) == 1440
        request('history/?start=0&end=700000', 400)
        request('download/', 405)
        request('download/', 413, b' ' * 4097)
        assert json.loads(request('forecast/', 200))['data_source'] == 'cache'
        forecast = cache / 'met-no-stellenbosch-forecast.json'
        forecast.write_text(json.dumps({'expires': 'yesterday', 'properties': {'timeseries': []}}))
        with (cache / (forecast.name + '-0.lock')).open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            assert json.loads(request('forecast/', 200))['data_source'] == 'stale'
            os.utime(forecast, (1, 1))
            request('forecast/', 503)
        with (cache / 'download-0.lock').open('a') as first, (cache / 'download-1.lock').open('a') as second:
            fcntl.flock(first, fcntl.LOCK_EX)
            fcntl.flock(second, fcntl.LOCK_EX)
            request('download/', 503, json.dumps(dict(agree='yes', email='test@example.com', file='mm')).encode())
        for image in ['moon/', 'earth/']:
            png = request(image, 200)
            if image == 'moon/':
                assert struct.unpack('>II', png[16:24]) == (1024, 1024)
            assert png.startswith(b'\x89PNG\r\n\x1a\n')
        subprocess.run([sys.executable, str(root / 'deploy/dev/tests/download-api.py'), base], check=True)
        # Exercise the original three-month memory regression through the HTTP endpoint.
        body = json.dumps(dict(agree='yes', email='test@example.com',
                               start=1785535200, end=1793483999)).encode()
        with zipfile.ZipFile(io.BytesIO(request('download/', 200, body))) as export:
            name = 'weather_data_sb_1785535200_1793483999.csv'
            assert export.namelist() == [name]
            digest = hashlib.sha256()
            with export.open(name) as csv:
                lines = 0
                for line in csv:
                    lines += 1
                    digest.update(line)
            assert lines == 90542  # header plus one row per reading
            print('Three-month export passed, CSV SHA-256:', digest.hexdigest())
        for station, code, count in [('tnk', 'SF000216550', 38506), ('elsenburg', 'SF000215910', 25446)]:
            body = json.dumps(dict(agree='yes', email='test@example.com', file=station)).encode()
            with zipfile.ZipFile(io.BytesIO(request('download/', 200, body))) as archive:
                assert b'CC0' in archive.read('README.txt')
                rows = archive.read(code + '.csv').splitlines()
                assert len(rows) == count + 1
                if station == 'elsenburg':
                    assert rows[24] == b'1903-01-24,,253.9,,O,I'
        # Read-only archive larger than the PHP memory limit, with output buffering enabled.
        large = site / 'SB_TMin_2010-2020.zip'
        with zipfile.ZipFile(large, 'w') as archive:
            with archive.open('sample.csv', 'w') as csv:
                for _ in range(174):
                    csv.write(b'1,2,3,4\n' * 131072)
        large.chmod(0o400)
        body = json.dumps(dict(agree='yes', email='test@example.com', file='sb20102020')).encode()
        req = urllib.request.Request(base + '/api/download/', data=body,
                                     headers={'Content-Type': 'application/json'})
        with urllib.request.urlopen(req, timeout=60) as response, large.open('rb') as expected:
            assert response.status == 200 and response.headers.get_filename() == large.name
            assert int(response.headers['Content-Length']) == large.stat().st_size
            for block in iter(lambda: expected.read(1048576), b''):
                assert response.read(len(block)) == block
            assert not response.read(1)
        print('Large read-only ZIP matched with PHP buffering enabled.')
        with zipfile.ZipFile(site / 'WeatherMM.zip', 'w') as archive:
            archive.writestr('sample.csv', 'test')
        body = json.dumps(dict(agree='yes', email='test@example.com', file='mm')).encode()
        assert request('download/', 200, body) == (site / 'WeatherMM.zip').read_bytes()
        (site / 'WeatherMM.zip').unlink()
        (site / 'WeatherMM.zip').symlink_to(cache / 'met-no-stellenbosch-forecast.json')
        request('download/', 404, body)
        assert not list((site / 'var/tmp').iterdir())
        assert len((site / 'var/log/php_errors.log').read_text().splitlines()) == 1
        if os.getenv('WEATHER_STATION_FIXTURES'):
            ga4_http.verify(site)
            from usage_http import verify_counters
            verify_counters(root, site, base, request)
        print('Local API checks passed.')
    finally:
        server.terminate()
        server.wait()
