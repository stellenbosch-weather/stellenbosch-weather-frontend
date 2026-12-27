# API and MCP usage in GA4

The web tag and [server worker](../services/ga4.py) use the existing
Stellenbosch Weather web stream `G-4DYH19E386`. Server delivery is opt-in.
The [frontend events](open-data-roadmap.md#frontend-event-definitions)
continue to work independently.

## Usage dashboard

The [usage overview](https://datastudio.google.com/reporting/86bed072-8380-491d-bca0-b0fd4a0d233a/page/7b5FG)
and [pages and data use](https://datastudio.google.com/reporting/86bed072-8380-491d-bca0-b0fd4a0d233a/page/p_l8zwgg3lae)
connect directly to the Stellenbosch Weather GA4 property (368622654).
Each page defaults to the last 30 days including today. Filters apply to
the current page. Reset filters to recover the full view.

- On the overview, use Access channel to compare web, api and mcp.
  For outside API usage choose api and Weather request source external.
  Clear the source filter for MCP. Read the success slice of Server outcomes
  with the status filter cleared. Discovery and protocol errors contribute
  to overall MCP outcomes. Use the operation table to identify specific tools.
- The station chart includes sb, mm, ee, mr, dc, rm and elsenburg. The
  station control lists values present in GA4 for the selection. A missing
  station does not establish zero use. General page views and setup events
  carry no station ID and disappear when a specific station is selected.
- The second page shows page views by path and device, all event names,
  measurements, analysis methods and export formats. For frontend export
  intent, filter Access channel to web. Use api for server responses.
- At the initial check on 27 December 2026, the connector returned page
  views and other standard GA4 events. Custom events had no report rows yet.
  Recheck All recorded events with filters reset before interpreting empty
  charts. If the weather events remain absent after processing, check GA4
  reporting and the server delivery log separately.

## Interpreting the events

| Event | What to count |
| --- | --- |
| `weather_api_request` | One request to current, history, summary, analysis, stations, download, forecast, moon or earth. Filter `request_source=external` for estimated outside use. |
| `weather_mcp_tool` | One recognized tool invocation. Filter `request_status=success` to rank completed calls. |
| `weather_mcp_discovery` | Initialization, server discovery and tool listings. A listing alone does not show data use. |
| `weather_mcp_error` | Requests rejected before dispatch to a recognized tool or discovery method. No caller-supplied method names are recorded. |

Group event counts by `access_channel` (api or mcp), `operation`, `station_id`
and `request_status`. Outcomes include success, no_data (HTTP 204), client_error,
rate_limited, server_error and error (including MCP tool errors with HTTP 200).
Where applicable, inspect `measurement` (one catalogue key or multiple),
`aggregation`, `analysis_type`, `history_range` (first period, bucketed),
`period_count`, `export_format` and `duration_ms`. See the registered fields below. Some calls, such as listing stations, have no station ID.

Use event counts for demand. A single synthetic client ID represents the
server, so GA user, session, location and engagement reports cannot measure
the number or location of API clients. Do not add frontend clicks to API
counts. A graph or report can generate both events. MCP calls use the same
data code without going through a second HTTP endpoint.

The site is identified using same-origin browser metadata or the public
site's origin or referrer. Site requests for current conditions, forecast,
moon, earth and the catalogue are skipped. Other site operations are marked
`website`. Missing or forged headers can misclassify traffic. External
polling and bots can contribute to counts. Health, HEAD, OPTIONS, MCP
pings and notifications are excluded, as are requests with
`X-Weather-Monitor: 1`, `DNT: 1` or `Sec-GPC: 1`. Requests stopped before
instrumentation, including rejected MCP origins, have no event.

## GA4 custom definitions

Verified on 27 December 2026 in [Stellenbosch Weather - GA4](https://analytics.google.com/analytics/web/#/a103781011p368622654/admin/customdefinitions/hub).
All definitions use event scope. The two numeric metrics are totals.
For mean processing time, divide total duration by the number of server
events in the same selection. Exclude frontend events from that denominator.

| Report name | Event parameter | Dimension or metric unit |
| --- | --- | --- |
| Access channel | `access_channel` | Dimension |
| Weather operation | `operation` | Dimension |
| Weather request source | `request_source` | Dimension |
| Weather request status | `request_status` | Dimension |
| Weather station ID | `station_id` | Dimension |
| Weather measurement | `measurement` | Dimension |
| Weather aggregation | `aggregation` | Dimension |
| Weather history range | `history_range` | Dimension |
| Weather analysis type | `analysis_type` | Dimension |
| Weather export format | `export_format` | Dimension |
| Weather graph source | `graph_source` | Dimension |
| Weather request duration | `duration_ms` | Milliseconds |
| Weather analysis periods | `period_count` | Standard |

## Local operational counters

Run the read-only report from the checkout as the site owner. Production
uses `/usr/bin/python`. Local development can use `python3`. No database,
Google connection, public metrics route or additional cron entry is required.

```sh
python3 services/usage.py
python3 services/usage.py --days 1 --channel api --by-station
python3 services/usage.py --channel mcp --daily
python3 services/usage.py --days 7 --daily --by-station --json
```

The default report combines today and the six preceding UTC days by channel
and operation. Use `--daily` for individual dates. The station report is a
subset with known catalogue IDs. Requests without a station, including
discovery and requests rejected before dispatch, stay in operation totals.
One MCP tool call or API analysis counts once even when it reads several
periods. A rate limit before MCP dispatch appears under `invalid`.

- `calls` counts requests at the instrumented PHP handlers, including site
  polling, health checks, HEAD, monitors, pings and notifications. Preflight
  requests, rejected MCP origins and static files bypass these counters.
- `errors` includes HTTP 4xx, 5xx and application errors returned over
  HTTP 200. `rate_limited` is the HTTP 429 subset. JSON separates
  `client_error`, `server_error`, `rate_limited`, `error`, `success`
  and `no_data` (HTTP 204). Empty downloads do not count as errors.
- `mean_ms` divides total processing milliseconds by calls. `max_ms`
  is the slowest observed request. Both measure PHP handling time up to
  instrumentation, excluding queue and counter writes.
- `queued` counts events appended to the private GA4 spool. `excluded`
  counts intentional exclusions, including opt-outs. `disabled` counts
  eligible calls with no usable secret file. `dropped` counts enqueue
  failures such as a busy or full queue. `legacy` counts older MCP samples
  without detailed outcomes or queue status. Their calls, errors and
  elapsed times contribute to totals. The report leaves maximum latency
  blank for groups that include older samples.

To check collection gaps, compare `queued` with the GA4 event count for the
same channel and operation after processing. Align the GA4 property time
zone with the UTC reporting window and exclude partial days where possible.
Do not compare with all local calls or with frontend events. Queuing does
not establish delivery. Check `var/log/ga4.log` for subsequent batch failures.

The files `var/cache/api-metrics-0.json` through `api-metrics-6.json` and
their `mcp-metrics-` counterparts rotate by UTC weekday on the next write.
The report ignores dates outside the requested window. Updates use private
files, nonblocking locks and atomic replacement. Busy locks and storage
failures can lose samples. No addresses, client IDs, raw parameters,
request bodies or error messages are stored. Keep the lock files in place.

## Enabling delivery on production

1. Review the public API usage notice and applicable privacy and consent
   requirements. The worker sends event time and the bounded fields above.
   It sends no visitor IP, user agent, cookies, email, URLs, raw dates,
   request bodies, search strings or error messages. Google sees the
   worker's network address. Ad personalization and ad user data are denied.
2. In GA4 Admin, open Data streams, select the web stream with measurement
   ID `G-4DYH19E386`, then open Measurement Protocol API secrets and create
   a dedicated secret for the weather server. See Google's
   [setup guide](https://developers.google.com/analytics/devguides/collection/protocol/ga4/sending-events).
   Keep the value out of source control, chat, shell history and logs.
3. After deploying the code, as `weather` in `/home/weather/weather-site`,
   store only the secret in `var/run/ga4.secret` with mode 600. Use the
   existing private var directory. The following Bash commands prompt without
   echoing the value and publish the file only after writing it.

   ```bash
   umask 077
   read -rs -p 'GA4 API secret ' ga4_key && printf '\n'
   test -n "$ga4_key" && printf '%s\n' "$ga4_key" > var/run/ga4.secret.new &&
       chmod 600 var/run/ga4.secret.new && mv var/run/ga4.secret.new var/run/ga4.secret
   unset ga4_key
   /usr/bin/python services/ga4.py --validate
   ```

4. The [validation endpoint](https://developers.google.com/analytics/devguides/collection/protocol/ga4/validating-events)
   checks sample payloads without consuming queued events. It does not
   verify the secret. Enable only the optional GA4 line from
   [crontab.example](../deploy/crontab.example) in the existing crontab.
   The worker needs Python 2.7 or 3, curl with working HTTPS and flock.
5. Request the stations endpoint from an external client and invoke an MCP
   tool. Check that the queue drains, review `var/log/ga4.log` for errors
   and confirm the event names in GA4 reports. A
   [2xx response](https://developers.google.com/analytics/devguides/collection/protocol/ga4/reference)
   confirms transport only. These events do not create artificial sessions
   or engagement time, so they may be absent in Realtime.

## Delivery and testing

PHP appends one line to `var/run/ga4.ndjson` under a nonblocking lock. It
never calls Google. The worker drains under the same lock once a minute,
then sends up to 25 events per HTTPS request outside the lock. Collection
is best effort. Lock contention, a full 128 KiB queue, records older than
71 hours, a worker crash or delivery failures can lose events. Failed
batches and the remaining drained events are discarded to avoid duplicates.
Keep local service counters for operational monitoring.

To disable collection, remove the secret from its configured path, disable
only the GA4 cron entry and revoke the secret in GA4. Clear pending events
before restarting if they should not be sent. The frontend tag is separate.

Run `python3 deploy/dev/tests/ga4_worker.py` for loopback transport checks
and `bash deploy/dev/tests/integration.sh` for HTTP tests on a disposable
database. Both use synthetic secrets and send no production events.
