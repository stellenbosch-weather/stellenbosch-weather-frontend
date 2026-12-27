# API and MCP usage in GA4

The web tag and [server worker](../services/ga4.py) use the existing
Stellenbosch Weather web stream `G-4DYH19E386`. Server delivery is opt-in.
The [frontend events](open-data-roadmap.md#frontend-event-definitions)
continue to work independently.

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
`period_count`, `export_format` and `duration_ms`. Register reporting fields
in Phase 5.5. Some calls, such as listing stations, have no station ID.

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
