"""Stateless transport and tool contracts against the local database fixtures."""
import json
import os
import pathlib
import subprocess
import urllib.error
import urllib.request
from urllib.parse import urlsplit


def check_mcp(base, cache, request):
    url = base + '/mcp/'
    version = '2026-07-28'

    def post(method, params=None, status=200, modern=False, override=None, notification=False, raw=None):
        params = dict(params or {})
        body = {'jsonrpc': '2.0', 'method': method, 'params': params}
        if not notification:
            body['id'] = 'test-1'
        headers = {'Accept': 'application/json, text/event-stream', 'Content-Type': 'application/json'}
        if modern:
            params['_meta'] = {'io.modelcontextprotocol/protocolVersion': version,
                               'io.modelcontextprotocol/clientInfo': {'name': 'fixture', 'version': '1'},
                               'io.modelcontextprotocol/clientCapabilities': {}}
            headers.update({'MCP-Protocol-Version': version, 'Mcp-Method': method})
            if method == 'tools/call':
                headers['Mcp-Name'] = params['name']
        headers.update(override or {})
        req = urllib.request.Request(url, data=raw or json.dumps(body).encode(), headers=headers)
        try:
            res = urllib.request.urlopen(req, timeout=15)
        except urllib.error.HTTPError as exc:
            res = exc
        with res:
            payload = res.read()
            assert res.status == status, (status, res.status, payload[:300])
            if status in (202, 403):
                assert not payload
                return
            return json.loads(payload)

    try:
        urllib.request.urlopen(url)
        raise AssertionError('Standalone stream accepted')
    except urllib.error.HTTPError as exc:
        assert exc.code == 405
    post('ping', status=403, override={'Origin': 'https://example.com'})
    post('ping', status=413, raw=b' ' * 16385)
    post('ping', status=415, override={'Content-Type': 'text/plain'})
    assert post('ping', status=400, raw=b'{')['error']['code'] == -32700
    assert post('ping', status=400, raw=b'[]')['error']['code'] == -32600
    assert post('initialize', {'protocolVersion': '2025-11-25'})['result']['protocolVersion'] == '2025-11-25'
    post('notifications/initialized', status=202, notification=True)
    assert post('ping')['result'] == {}
    hello = post('server/discover', modern=True)['result']
    assert version in hello['supportedVersions'] and hello['resultType'] == 'complete'
    assert post('ping', modern=True, override={'Mcp-Method': 'tools/list'}, status=400)['error']['code'] == -32020
    assert post('tools/call', {'name': 'list_stations'}, modern=True,
                override={'Mcp-Name': 'get_current_weather'}, status=400)['error']['code'] == -32020
    assert post('ping', override={'MCP-Protocol-Version': 'unsupported'}, status=400)['error']['code'] == -32022
    assert post('resources/list', modern=True, status=404)['error']['code'] == -32601
    assert post('tools/call', {'name': 'download'})['error']['code'] == -32602
    tools = {item['name']: item for item in post('tools/list', modern=True)['result']['tools']}
    assert len(tools) == 6 and all(item['annotations']['readOnlyHint'] for item in tools.values())

    def call(name, args, error=False):
        result = post('tools/call', {'name': name, 'arguments': args}, modern=True)['result']
        assert result['isError'] == error, result['content'][0]['text'][:250]
        if error:
            return
        output = result['structuredContent']
        assert json.loads(result['content'][0]['text']) == output
        try:
            from jsonschema import Draft202012Validator
        except ImportError:
            return output
        Draft202012Validator(tools[name]['inputSchema']).validate(args)
        Draft202012Validator(tools[name]['outputSchema']).validate(output)
        return output

    assert len(call('list_stations', {})['stations']) == 9
    assert call('list_stations', {'year': 2009, 'measurement': 'tempout'})['stations'][0]['id'] == 'mm'
    assert 'uncertain' in call('get_station_information', {'station_id': 'rm'})['station']['quality']
    assert call('list_measurements', {'station_id': 'sb'})['fields']['Rain_1_Tot']['unit'] == 'mm'
    assert call('get_current_weather', {})['reading'] == json.loads(request('current/', 200))
    for station, field, day in [('sb', 'AirTC_Avg', '2024-02-01'), ('mm', 'tempout', '2011-02-01'),
                                ('ee', 'tempout', '2011-02-01'), ('mr', 'tempout', '2014-06-13'),
                                ('dc', 'Temperature', '2014-02-03'), ('dc', 'Rain_mm', '2017-08-01'), ('rm', 'Rain_mm', '2014-02-03'),
                                ('elsenburg', 'AveT', '2012-05-01'), ('lcao', 'Rain_mm', '2024-02-01'),
                                ('tnk', 'Rain_mm', '1878-10-01'), ('elsenburg', 'Rain_mm', '1903-01-24')]:
        for name in ['get_weather_history', 'get_weather_summary']:
            args = dict(station_id=station, fields=[field], start=day, end=day)
            if station == 'sb' and name == 'get_weather_history':
                args['end'] += 'T01:00:00+02:00'
            output = call(name, args)
            assert output['station']['id'] == station and output['data']
            link = urlsplit(output['source'])
            api = json.loads(request(link.path[len('/api/'):] + '?' + link.query, 200))
            assert output['data'] == api['data'] and output['station'] == api['station']
    missing = dict(station_id='sb', fields=['Rain_1_Tot'], start='2024-09-01', end='2024-09-30', interval='monthly')
    rain = call('get_weather_summary', missing)['data'][0]['values']['Rain_1_Tot']
    assert rain['sum'] is None and rain['complete'] is False and rain['coverage_percent'] == 0
    for extra in [dict(fields=['foo']), dict(station_id='other'), dict(email='test'),
                  dict(start='2024-02-31'), dict(fields=['Date,Time']), dict(fields=[None])]:
        call('get_weather_summary', dict(missing, **extra), True)
    args = dict(station_id='sb', fields=['Rain_1_Tot'], start='2024-02-01', end='2024-02-01')
    times = []
    while True:
        page = call('get_weather_history', args)
        times.extend(row['time'] for row in page['data'])
        if page['next_cursor'] is None:
            break
        args['cursor'] = page['next_cursor']
    assert len(times) == len(set(times)) == 1440
    args = dict(station_id='rm', fields=['Rain_mm'], start='2014-06-01', end='2014-06-01')
    first = call('get_weather_history', args)
    assert first['next_cursor']
    second = call('get_weather_history', dict(args, cursor=first['next_cursor']))
    assert second['next_cursor'] is None
    assert [int(r['values']['Rain_mm']) for r in first['data'] + second['data']] == list(range(1, 1001))
    args = dict(station_id='tnk', fields=['Rain_mm'], interval='yearly', start='1878-01-01', end='1985-12-31')
    century = call('get_weather_summary', args)
    assert len(century['data']) == 108 and century['next_cursor'] is None
    assert century['origin']['provider'] == 'NOAA GHCN-Daily'
    assert 'SF000216550' in century['origin']['url']
    call('get_weather_summary', dict(args, cursor='wrong'), True)
    args['interval'] = 'monthly'
    first = call('get_weather_summary', args)
    assert len(first['data']) > 120 and first['next_cursor']
    second = call('get_weather_summary', dict(args, cursor=first['next_cursor']))
    assert first['data'][-1]['end'][:7] != second['data'][0]['start'][:7]
    assert second['data'][0]['start'].endswith('01T00:00:00+02:00')
    assert 'get_weather_analysis' not in tools
    assert post('tools/call', {'name': 'get_weather_analysis'})['error']['code'] == -32602
    metrics = ''.join(p.read_text() for p in cache.glob('mcp-metrics-*'))
    assert 'get_weather_history' in metrics and 'test-1' not in metrics and '127.0.0.1' not in metrics
    print('Stateless MCP transport and nine-station API parity passed.')
    if os.getenv('MCP_CLIENT_PYTHON'):
        subprocess.run([os.environ['MCP_CLIENT_PYTHON'], str(pathlib.Path(__file__).with_name('mcp_sdk.py')), url], check=True)
