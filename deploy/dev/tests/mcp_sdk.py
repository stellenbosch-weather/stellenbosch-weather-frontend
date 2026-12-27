"""Optional official client smoke test against the local synthetic station fixtures."""
import asyncio
import sys

from mcp import ClientSession
from mcp.client.streamable_http import streamable_http_client


async def smoke(endpoint):
    async with streamable_http_client(endpoint) as (reader, writer, _):
        async with ClientSession(reader, writer) as client:
            hello = await client.initialize()
            assert hello.serverInfo.name == 'stellenbosch-weather'
            assert len((await client.list_tools()).tools) == 7
            stations = await client.call_tool('list_stations', {'year': 2009, 'measurement': 'temperature'})
            assert {s['id'] for s in stations.structuredContent['stations']} == {'mm', 'elsenburg'}
            historical = await client.call_tool('get_weather_history', {
                'station_id': 'mm', 'start': '2009-06-01', 'end': '2009-06-01', 'fields': ['tempout']})
            assert historical.structuredContent['station']['name'] == 'M&M original'
            assert historical.structuredContent['data'][0]['values']['tempout'] == '16'
            for name in ['get_station_information', 'list_measurements']:
                reply = await client.call_tool(name, {'station_id': 'rm'})
                assert not reply.isError and 'uncertain' in reply.content[0].text
            current = await client.call_tool('get_current_weather', {})
            assert current.structuredContent['station']['id'] == 'sb'
            raw = await client.call_tool('get_weather_history', {
                'station_id': 'dc', 'start': '2014-02-03', 'end': '2014-02-03', 'fields': ['Temperature']})
            assert raw.structuredContent['data'][0]['time'] == '2014-02-03 20:28:55'
            result = await client.call_tool('get_weather_summary', {
                'station_id': 'sb', 'fields': ['Rain_1_Tot'], 'start': '2026-09-01',
                'end': '2026-09-30', 'interval': 'monthly'})
            rain = result.structuredContent['data'][0]['values']['Rain_1_Tot']
            assert rain['complete'] and rain['sum'] == 0
            analysis = await client.call_tool('get_weather_analysis', {
                'station_id': 'sb', 'field': 'AirTC_Avg', 'metric': 'growing_degree_days',
                'base_c': 10, 'start': '2024-02-01', 'end': '2024-02-29'})
            assert analysis.structuredContent['periods'][0]['value'] == 58
            print('Official MCP SDK passed all seven tools with protocol', hello.protocolVersion)


asyncio.run(smoke(sys.argv[1]))
