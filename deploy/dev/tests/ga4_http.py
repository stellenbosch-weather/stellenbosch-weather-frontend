"""Check the isolated site's private event queue, never the user's GA property."""
import fcntl
import json
import os
import urllib.error
import urllib.request


def enable(site, base, request):
    run = site / 'var/run'
    run.mkdir()
    queue = run / 'ga4.ndjson'
    key = run / 'ga4.secret'
    key.write_text('fixture-private')
    key.chmod(0o644)
    request('stations/', 200)
    assert not queue.exists()
    key.chmod(0o600)
    for header, value in [('X-Weather-Monitor', '1'), ('DNT', '1'), ('Sec-GPC', '1'),
                          ('Sec-Fetch-Site', 'same-origin')]:
        req = urllib.request.Request(base + '/api/stations/', headers={header: value})
        with urllib.request.urlopen(req) as res:
            assert res.status == 200
    assert not queue.exists()
    with queue.open('a') as handle:
        fcntl.flock(handle, fcntl.LOCK_EX)
        request('stations/', 200)
        assert queue.stat().st_size == 0
        handle.truncate(131072)
    request('stations/', 200)
    assert queue.stat().st_size == 131072
    queue.unlink()
    request('stations/', 200)
    assert len(queue.read_text().splitlines()) == 1
    request('summary/?station=sb&fields=fixture-private&interval=fixture-private', 400)
    req = urllib.request.Request(base + '/api/history/?start=0&end=700000',
                                 headers={'Referer': 'https://weather.sun.ac.za/fixture-private'})
    try:
        urllib.request.urlopen(req)
    except urllib.error.HTTPError as exc:
        assert exc.code == 400


def verify(site):
    raw = (site / 'var/run/ga4.ndjson').read_text()
    for private in ['fixture-private', '@', '127.0.0.1', 'test-1', '2022-02-', 'foo', 'http:', 'https:']:
        assert private not in raw
    events = [json.loads(line) for line in raw.splitlines()]
    for event in events:
        assert event['params']['duration_ms'] >= 0
        assert event['params']['operation'] not in ['ping', 'notification', 'health']
    def group(name):
        return [e['params'] for e in events if e['name'] == name]
    api = group('weather_api_request')
    tools = group('weather_mcp_tool')
    assert {p['operation'] for p in api} == set('current download earth forecast history moon stations summary'.split())
    assert any(p['request_source'] == 'website' and p['operation'] == 'history' for p in api)
    assert any(p.get('export_format') == 'zip' and p.get('station_id') == 'mm' for p in api)
    assert any(p['request_status'] == 'no_data' for p in api)
    assert any(p['request_status'] == 'server_error' for p in api)
    assert any(p['request_status'] == 'error' for p in tools)
    assert len({p['operation'] for p in tools}) == 6
    for channel in (api, tools):
        assert {p.get('station_id') for p in channel if p['request_status'] == 'success'} >= {
            'sb', 'mm', 'mr', 'dc', 'ee', 'rm', 'elsenburg', 'lcao', 'tnk'}
        assert any(p.get('aggregation') and p.get('measurement') and p.get('history_range') for p in channel)
    expected = ['initialize', 'server/discover', 'tools/list']
    if os.getenv('MCP_CLIENT_PYTHON'):
        expected.extend(['initialize', 'tools/list'])
    assert [p['operation'] for p in group('weather_mcp_discovery')] == expected
    assert group('weather_mcp_error')
    print('GA4 queue, filtering, API and MCP events verified for all nine stations.')
