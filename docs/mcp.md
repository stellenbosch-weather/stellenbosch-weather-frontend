# Stellenbosch Weather MCP server

Configure a remote MCP connection with Streamable HTTP, no authentication
and the URL `https://weather.sun.ac.za/mcp/` after deployment. Include the
trailing slash so Apache does not redirect a POST. The [website guide](../public/api/index.php)
includes a September rainfall example. The endpoint provides six read-only
tools. All stations have history and summaries. Only Sonbesie has live data.

The server is back on version 1.0.0. Clients that used `get_weather_analysis`
in 1.1.0 should refresh the tool list and use
`get_weather_history` or `get_weather_summary` for each period. Calculate
derived metrics locally and report the method, units and data coverage.

## Implementation

PHP serves a single JSON response per request. No daemon, session store,
language model or outbound HTTP call is needed. The endpoint handles
[per-request discovery](https://modelcontextprotocol.io/specification/2026-07-28/server/discover)
and the earlier initialization handshake. Standalone SSE streams, uploads,
exports and write actions are outside this server's scope. Browser origins
are restricted to the weather site and the local development origin.

- [Transport](../public/mcp/index.php) and [JSON-RPC dispatch](../app/mcp.php)
  support protocol revisions 2026-07-28, 2025-11-25, 2025-06-18 and 2025-03-26.
- [Tools](../app/mcp-tools.php) use the catalogue's station and field IDs
  and reuse output definitions in the [API specification](../public/api/openapi.json).
  Keep the definition file readable by PHP. Responses include structured
  data and a text representation for older clients.
- History, summaries and current readings use shared PHP queries. Machine
  clients must supply explicit fields and dates for historical tools.
  Dates without times span full SAST days. Offset timestamps have inclusive
  bounds. Query examples and quality guidance are in the API guide.
- For long ranges, repeat the same tool arguments with `cursor` set to
  `next_cursor` until null. Keep the original start and end. For example,
  request `get_weather_summary` with station_id `tnk`, fields `["Rain_mm"]`,
  start `1878-01-01`, end `1985-12-31` and interval `yearly`.
- Cite `origin.citation` and the provider URL where available. The `source`
  link reproduces the HTTP query. Discovery exposes origin per series.
- Request bodies are bounded at 16 KiB. Current and uncached historical
  reads share two work slots. Never ask users to send personal details to tools.

## Local verification

From the repository root, run the commands below with Docker available
and port 13316 free. The environment and test counters stay private.
The normal integration script runs protocol checks without an MCP SDK.
The optional client test uses the official Python package.

```sh
python3 -m venv var/dev/mcp-client
var/dev/mcp-client/bin/pip install 'mcp==1.30.0'
MCP_CLIENT_PYTHON="$PWD/var/dev/mcp-client/bin/python" bash deploy/dev/tests/integration.sh
```

Set `WEATHER_TEST_PHP73=1` as well to repeat the HTTP tests in the local
PHP 7.3 image described in the README. Tests use synthetic data, including
M&M in 2009. The SDK fixture test assumes those data and should stay local.

## Release and operation

1. Follow the repository release procedure. Include the API guide, PHP
   modules, API specification and MCP directory in the same release.
   Verify runtime access to the private cache, log and temporary directories.
2. Check that Apache and PHP-FPM preserve the POST body, Content-Type,
   MCP-Protocol-Version, Mcp-Method and Mcp-Name headers. Run the following
   discovery check from outside the host. Expect a result with tools capability.
   GET returning 405 is intentional.
3. In a fresh remote client list the six tools, look up M&M temperature
   fields in 2009 and compare a monthly Sonbesie summary with its source link.
   Check the quality warning on R-M, and the transition between Elsenburg
   monthly and daily data. Do not assume production rainfall matches test data.
4. Review the [draft registry entry](../deploy/server.json) only after
   public checks. Confirm the publisher controls the proposed domain
   namespace. Follow the [remote registry instructions](https://modelcontextprotocol.io/registry/remote-servers)
   to authenticate and publish an authorised version. Keep its version in
   sync with MCP_INFO. Deploying the website does not register the server.

```sh
curl -fsS https://weather.sun.ac.za/mcp/ \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -H 'MCP-Protocol-Version: 2026-07-28' \
  -H 'Mcp-Method: server/discover' \
  --data '{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientInfo":{"name":"weather-check","version":"1"},"io.modelcontextprotocol/clientCapabilities":{}}}}'
```

Private `var/cache/mcp-metrics-0.json` through `mcp-metrics-6.json` hold
best-effort daily UTC counts by operation, error counts and total elapsed
milliseconds. See the [local usage report](analytics.md#local-operational-counters)
for station breakdowns, latency, rate limits and GA4 queue counts. Files rotate by
weekday on the next request. Busy locks can skip samples. No request bodies,
arguments, client IDs or addresses are stored in these counters. Existing
server access logs follow their own retention policy.
