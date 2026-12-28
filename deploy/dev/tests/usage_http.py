"""Phase 5.7 checks against the disposable HTTP integration site."""
import fcntl
import json
import shutil
import subprocess
import sys
import time
import urllib.error
import urllib.request


def verify_counters(root, site, base, request):
    cache = site / 'var/cache'
    script = site / 'services/usage.py'
    script.parent.mkdir()
    shutil.copyfile(root / 'services/usage.py', script)

    def report(*args):
        return json.loads(subprocess.check_output([sys.executable, str(script), '--json'] + list(args)))

    def lookup(channel, operation):
        return next(r for r in report('--channel', channel) if r['operation'] == operation)

    rows = report()
    for row in rows:
        assert row['calls'] == sum(row[k] for k in ['queued', 'disabled', 'excluded', 'dropped'])
        assert row['calls'] == row['errors'] + row['success'] + row['no_data']
        assert row['errors'] == sum(row[k] for k in ['error', 'client_error', 'server_error', 'rate_limited'])
        assert 0 <= row['mean_ms'] <= row['max_ms'] <= row['total_ms']
    stations = report('--by-station', '--daily')
    for channel in ['api', 'mcp']:
        assert {r['station'] for r in stations if r['channel'] == channel and r['success']} == {
            'sb', 'mm', 'mr', 'dc', 'ee', 'rm', 'elsenburg', 'lcao', 'tnk'}
    catalogue = lookup('api', 'stations')
    assert catalogue['disabled'] >= 2 and catalogue['excluded'] == 4 and catalogue['dropped'] == 2
    assert lookup('api', 'current')['server_error'] >= 1
    assert lookup('api', 'summary')['rate_limited'] == 1
    assert lookup('api', 'download')['no_data'] >= 1
    assert lookup('api', 'health')['excluded'] == 1
    assert lookup('mcp', 'get_weather_summary')['error'] >= 1
    assert lookup('mcp', 'ping')['excluded'] >= 1
    counters = ''.join(p.read_text() for p in cache.glob('*-metrics-*.json'))
    for private in ['fixture-private', 'test-1', '127.0.0.1', 'example.com', 'https:', 'AirTC_Avg']:
        assert private not in counters

    # A contended metrics file must not hold up the request or prevent GA queueing.
    queue = site / 'var/run/ga4.ndjson'
    size = queue.stat().st_size
    with (cache / ('api-metrics-' + time.strftime('%w', time.gmtime()) + '.lock')).open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        request('stations/', 200)
    assert queue.stat().st_size > size and lookup('api', 'stations') == catalogue

    # Tracking remains local when the GA secret disappears. Rate limiting
    # before MCP dispatch must not attribute an unvalidated method to a tool.
    (site / 'var/run/ga4.secret').unlink()
    request('stations/', 200)
    assert lookup('api', 'stations')['disabled'] == catalogue['disabled'] + 1
    counter = next(cache.glob('reads-*.count'))
    if time.time() % 60 > 59:
        time.sleep(1)
    counter.write_text(json.dumps([int(time.time() // 60), 60]))
    req = urllib.request.Request(base + '/mcp/', data=b'{"jsonrpc":"2.0","method":"tools/list","id":1}',
                                 headers={'Content-Type': 'application/json'})
    try:
        urllib.request.urlopen(req)
        raise AssertionError('Expected rate limit')
    except urllib.error.HTTPError as exc:
        assert exc.code == 429
    assert lookup('mcp', 'invalid')['rate_limited'] == 1
    print('Local API and MCP counters, GA queue gaps and station reports passed.')
