"""Check the isolated site's private event queue, never the user's GA property."""
import fcntl
import json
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
    request('analysis/?station=sb&field=fixture-private&metric=fixture-private', 400)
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
    assert {p['operation'] for p in api} == set('analysis current download earth forecast history moon stations summary'.split())
    assert any(p['request_source'] == 'website' and p['operation'] == 'history' for p in api)
    assert any(p.get('export_format') == 'zip' and p.get('station_id') == 'mm' for p in api)
    assert any(p['request_status'] == 'no_data' for p in api)
    assert any(p['request_status'] == 'server_error' for p in api)
    assert any(p['request_status'] == 'error' for p in tools)
    assert len({p['operation'] for p in tools}) == 7
    for channel in (api, tools):
        assert {p.get('station_id') for p in channel if p['request_status'] == 'success'} >= {
            'sb', 'mm', 'mr', 'dc', 'ee', 'rm', 'elsenburg'}
        assert any(p.get('analysis_type') == 'solar_energy' and p['measurement'] == 'SunWM_Avg'
                   and p['period_count'] == 2 and p['history_range'] == 'day' for p in channel)
    assert len(group('weather_mcp_discovery')) == 3
    assert group('weather_mcp_error')
    print('GA4 queue, filtering, API and MCP events verified for all seven stations.')
