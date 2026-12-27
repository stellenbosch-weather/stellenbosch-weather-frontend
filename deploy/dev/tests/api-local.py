"""Local integration tests with the README sample database and PHP with GD, ZIP and pdo_mysql."""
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
    req = urllib.request.Request(base + '/api/' + path, data=body,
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
        return content


with tempfile.TemporaryDirectory() as folder:
    site = pathlib.Path(folder)
    for name in ['app', 'public/api']:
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
    server = subprocess.Popen(['php', '-S', address, '-t', 'public'], cwd=site, env=env)
    try:
        for attempt in range(50):
            try:
                with socket.create_connection(address.split(':')):
                    break
            except OSError:
                time.sleep(.05)
        assert json.loads(request('current/', 500)) == {'error': 'Unable to complete request.'}
        assert 'RuntimeException' in (site / 'var/log/php_errors.log').read_text()
        db = ('host=127.0.0.1\nport=13316\ndatabase=weather_dev\n'
              'username=weather_dev\npassword=local-weather-only\n')
        settings.write_text('[web_read]\n' + db + '[download_log]\n' + db +
                            '[paths]\ndata_dumps=' + folder + '\n')
        settings.chmod(0o600)
        assert json.loads(request('current/', 200))['TimeStamp']
        assert len(json.loads(request('history/?start=1794261600&end=1794347999', 200))) == 1440
        request('history/?start=0&end=700000', 400)
        request('download/', 405)
        request('download/', 413, b' ' * 4097)
        assert json.loads(request('forecast/', 200))['data_source'] == 'cache'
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
        with zipfile.ZipFile(site / 'WeatherMM.zip', 'w') as archive:
            archive.writestr('sample.csv', 'test')
        body = json.dumps(dict(agree='yes', email='test@example.com', file='mm')).encode()
        assert request('download/', 200, body) == (site / 'WeatherMM.zip').read_bytes()
        (site / 'WeatherMM.zip').unlink()
        (site / 'WeatherMM.zip').symlink_to(cache / 'met-no-stellenbosch-forecast.json')
        request('download/', 404, body)
        assert not list((site / 'var/tmp').iterdir())
        assert len((site / 'var/log/php_errors.log').read_text().splitlines()) == 1
        print('Local API checks passed.')
    finally:
        server.terminate()
        server.wait()
