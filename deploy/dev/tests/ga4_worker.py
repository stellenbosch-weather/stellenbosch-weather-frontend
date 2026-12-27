"""Exercise real curl with a local HTTP stand-in and a temporary private spool."""
import http.server
import json
import pathlib
import sys
import tempfile
import threading
import time
from unittest import mock

root = pathlib.Path(__file__).resolve().parents[3]
sys.path.insert(0, str(root / 'services'))
import ga4

requests = []


class Collector(http.server.BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_POST(self):
        assert self.headers['Content-Type'] == 'application/json'
        data = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        requests.append((self.path, data))
        if self.path.startswith('/debug/'):
            self.send_response(200)
            self.end_headers()
            self.wfile.write(b'{"validationMessages":[]}')
        else:
            self.send_response(self.server.status)
            self.end_headers()


with tempfile.TemporaryDirectory() as tmp, http.server.HTTPServer(('127.0.0.1', 0), Collector) as server:
    server.status = 204
    threading.Thread(target=server.serve_forever, daemon=True).start()
    ga4.RUN = tmp
    key = pathlib.Path(tmp) / 'ga4.secret'
    key.write_text('fixture-private')
    key.chmod(0o600)
    queue = pathlib.Path(tmp) / 'ga4.ndjson'
    event = {'name': 'weather_api_request', 'params': {'access_channel': 'api', 'operation': 'history'},
             'timestamp_micros': int(time.time() * 1000000)}
    line = json.dumps(event) + '\n'
    queue.write_text('broken\n{"timestamp_micros":0}\n' + line * 26)
    real_popen = ga4.subprocess.Popen

    def local_curl(args, **kwargs):
        assert 'fixture-private' not in str(args)
        proc = real_popen(args, **kwargs)
        communicate = proc.communicate

        def redirect(config):
            prefix = b'url = "https://www.google-analytics.com/'
            assert config.startswith(prefix)
            return communicate(config.replace(prefix, ('url = "http://127.0.0.1:%d/' % server.server_port).encode()))
        proc.communicate = redirect
        return proc

    with mock.patch.object(ga4.subprocess, 'Popen', local_curl):
        sys.argv = ['ga4.py', '--validate']
        ga4.main()
        assert requests[0][0].startswith('/debug/mp/collect?')
        assert requests[0][1]['validation_behavior'] == 'ENFORCE_RECOMMENDATIONS'
        sys.argv = ['ga4.py']
        ga4.main()
        assert [len(r['events']) for _, r in requests[1:]] == [25, 1]
        for path, body in requests[1:]:
            assert path == '/mp/collect?measurement_id=G-4DYH19E386&api_secret=fixture-private'
            assert body['events'][0] == event and body['client_id'] == ga4.CLIENT_ID
        ga4.main()
        assert len(requests) == 3 and queue.read_bytes() == b''
        server.status = 503
        queue.write_text(line)
        try:
            ga4.main()
            raise AssertionError('Delivery failure was ignored')
        except SystemExit as exc:
            assert 'Dropped 1' in str(exc) and 'fixture-private' not in str(exc)
        assert queue.read_bytes() == b'' and len(requests) == 4
    server.shutdown()
print('GA4 worker validation, batching, expiry and delivery failure checks passed.')
