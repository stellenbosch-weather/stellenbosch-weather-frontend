# Stellenbosch Weather open data and MCP roadmap

**Status** — Phases 1–3 deployed in `354fa34` on 27 December 2026. Phase 4 is included in version 1.1.0. Phases 5.1–5.2 are live. Phases 5.3–5.4 are live in `cf2734e`. Phase 5.5 definitions were verified in GA4 on 27 December 2026.

Make it easy for researchers, developers and AI assistants to find, understand
and reuse station observations. A useful test question is “How much rain fell
in Stellenbosch last September, and how complete were the readings?”

Check off items as they land. Link the relevant changes and verification results
under each phase. Record decisions at the end so future contributors can see
why the plan changed. Proposed URLs and tools below are design targets.

## Approach

Keep the public HTTP API useful on its own. Dataset metadata helps people find
the station through search engines. OpenAPI helps software use the endpoints.
A Model Context Protocol (MCP) server lets connected assistants discover and
call tools without knowing the station's column names. Registry publication
can help people find the server, but clients still need to connect to it.

Keep measurement definitions, validation, calculations and quality checks in
one shared data layer. The website and MCP adapter should use the same results.
The assistant supplies the AI model. The station supplies observations and
reproducible calculations.

## Legacy station inventory

Read-only production checks on 27 December 2026 confirmed these four datasets
listed on the download page. Dates are the first and last recorded timestamps
expressed in SAST. They do not imply continuous coverage. Proposed IDs reuse
the download archive keys.

| ID | Station | Source table | Recorded dates | Stored time |
| --- | --- | --- | --- | --- |
| `mm` | M&M solar lab roof, original | `WeatherMM` | 2008-09-03 to 2013-07-26 | Local |
| `ee` | Elektries en Elektronies | `WeatherEE` | 2010-04-01 to 2013-08-19 | Local |
| `mr` | M&M solar lab roof, replacement | `Weather_mmroof` | 2014-05-13 to 2016-05-27 | Local |
| `dc` | Noordwal-Oos | `Weather_decingel` | 2014-02-03 to 2023-04-14 | UTC |

Two further datasets are approved for inclusion under the conditions in the
[legacy data review](legacy-data-review.md). Use `rm` for the experimental
rainmeter and `elsenburg` for the professional station's research data.

Use `sb` for Sonbesie. Its 2010–2020 ZIP is an export of the same station.
Keep overlapping stations and replacement instruments separate. Never fill
gaps or extend a station series silently with observations from another site.

## Phase 1 — Make the dataset discoverable

- [x] Publish a station catalogue at `/api/stations/` with IDs, operating
  dates, available fields, cadence, quality notes and archive links. Carry
  forward the download page warnings about Noordwal-Oos sensor accuracy and
  E&E reception gaps. Expose only approved public metadata fields.
- [x] [Inspect R-M and Elsenburg coverage, fields and quality](legacy-data-review.md).
- [x] Record maintainer approval for R-M with an accuracy warning and
  continued publication of Elsenburg under PDDL v1.0.
- [x] Include station-specific notices in catalogue entries, the API guide
  and the download page. Test that both monthly and daily
  Elsenburg data retain the PDDL label.
- [x] Document Elsenburg's
  monthly and daily series separately.
- [x] Inventory the existing current, history, forecast and download routes.
  Verify examples against actual responses. Document the seven-day history
  limit and the separate bulk download process.
- [x] Build a measurement dictionary from sensor documentation and collector
  code. Include field names, units, sampling intervals, aggregation rules,
  missing values, known changes over time and verified date coverage.
- [x] Replace the placeholder at `/api/` with a guide linked from the site.
  Include runnable examples, Unix seconds, local time in Africa/Johannesburg,
  range boundaries, errors, data quality guidance and licence information.
- [x] Publish and validate `/api/openapi.json`. Check example responses against
  the schemas and preserve existing client behaviour.
- [x] Add Schema.org Dataset JSON-LD to the dataset landing page. Include the
  publisher, location, coverage, variables, update frequency, dataset-specific terms
  and access options. Distinguish station observations from external forecasts.
- [x] Evaluate an optional `/llms.txt` index linking to the canonical documentation.

**Done when** a new user can find the dataset from the home page, fetch a
reading and interpret its units and timestamp using only the published guide.
Validate the structured metadata and OpenAPI document.

The [guide](../public/api/index.php) and [catalogue](../public/api/stations/index.php)
share [station metadata](../app/stations.php). Unconfirmed units are null.
Run `python3 deploy/dev/tests/catalogue.py` to check all seven stations
and eight datasets. The [OpenAPI document](../public/api/openapi.json)
was validated against public current, history and forecast examples and
the local catalogue. The local integration suite checked downloads.
Phase 2 adds observation access for all seven catalogue entries.

## Phase 2 — Make analysis reliable and affordable

- [x] Check the R-M stored conversion and carry its research warning through
  history and summaries. Physical calibration remains unverified.
- [x] Support explicit station IDs on history and summary queries with a
  fixed mapping to source tables. Preserve existing Sonbesie defaults and
  response formats. Reject unknown IDs and unsupported measurements. Keep
  retired stations out of current conditions.
- [x] Review units, missing values, sampling intervals and rain counters.
  Withhold totals when counter semantics are uncertain. Compare samples with archive exports. Test
  that the first D-C reading at 18:28:55 UTC on 2014-02-03 appears at
  20:28:55 SAST and that local timestamps receive no additional offset.
  Test local midnight boundaries and overlapping stations independently.
- [x] Add field selection and hourly, daily, monthly and yearly summaries.
  Define which operations make sense for each measurement. Sum interval rain
  totals and document how averages and extrema are computed.
- [x] Report observation time, source, units, period boundaries, expected and
  valid sample counts, coverage and freshness. Distinguish zero rain from
  missing data and flag incomplete periods.
- [x] Expose available date ranges and gaps by measurement. Report first
  and last usable observations within each requested period.
- [x] Bound date ranges, response sizes, execution time and request rates.
  Measure query cost under concurrent requests. Cache common results and
  precompute expensive summaries where needed. Plan for corrected readings.
- [x] Extend the guide, OpenAPI schemas and automated tests. Cover local
  midnight, adjacent periods, leap days, gaps, duplicate timestamps, stale
  readings and periods with no valid data.

**Done when** a monthly rainfall query returns a compact total and coverage
that agree with an independent calculation from a known sample. Verify that
oversized requests fail predictably and record measured resource use.

### Implementation and checks on 27 December 2026

The [observation service](../app/observations.php) powers station-aware
history and calendar summaries. Existing calls without station or fields
retain their original format. The [guide](../public/api/index.php) links to
working queries for each series. Only Sonbesie supplies current conditions.

- Compared the five existing ZIP samples with production readings over
  read-only SSH. Davis examples include 1, 10 and 15 minute intervals.
  M-R archive ID 6786 matches the 13 June 2014 database observation.
  D-C source times are UTC. The two Davis TIMESTAMP tables require a
  SAST database session. R-M and Elsenburg have no existing ZIPs.
- All 574 wet R-M rows match 1.51 mm per tip. Sum recorded interval rain
  only for R-M and Sonbesie. The remaining rain fields supply raw values
  and availability until their interval and reset rules are established.
  Unknown units and uncertain coverage remain null. R-M and D-C timing
  is irregular. Review R-M scan cost on the host before considering an index.
- [Integration tests](../deploy/dev/tests/observations.py) on disposable
  MariaDB 10.11 passed with local PHP and PHP 7.3. February 2024 synthetic
  rainfall was 1,044 mm over 41,760 valid minutes, matching an independent
  sum. Two simultaneous uncached requests over 525,600 synthetic readings
  took 1.23–1.50 seconds locally. Yearly and monthly JSON responses were
  1,520 and 6,137 bytes respectively. Production timings remain unknown.
- Cache hits bypass the two database slots. With both occupied, an uncached
  request returned 503. Rate limits returned 429. No precomputed tables or
  production database changes were needed for these tests.

## Phase 3 — Publish a read-only MCP server

- [x] Implement a stateless PHP adapter on the existing runtime. Test PHP 7.3.
- [x] Verify POST and metadata headers through production Apache and PHP-FPM
  on deployment. Confirm hosting support if the proxy blocks the endpoint.
- [x] Prototype a stateless Streamable HTTP endpoint at `/mcp/`. Start with
  anonymous, bounded access to public station observations.
- [x] Implement the six tools below with explicit input and output schemas,
  concise descriptions, units, source links and actionable errors.
- [x] Allow only predefined operations and measurements. Exclude arbitrary
  SQL, shell commands, file paths, remote URLs, collector controls and private
  records. Apply the API's resource limits to MCP calls as well.
- [x] Keep bulk exports on the existing download page. Preserve the email
  and agreement requirements. Never accept terms on a user's behalf.
- [x] Accept `station_id` for station information, measurements, history and
  summaries. Include station ID and quality notes in results. Test that a
  request for 2009 discovers M&M and attributes its observations correctly.
- [x] Test with an MCP client, compare results with the HTTP API and document
  connection steps. Monitor latency, errors and usage without retaining
  unnecessary personal data.
- [x] Link the setup guide from the API page and prepare registry metadata.
- [x] After deployment, run the public smoke checks, verify the domain
  namespace and publish the registry entry with authorisation.

| Proposed tool | Initial scope |
| --- | --- |
| `list_stations` | Discover active and retired stations by date and measurement |
| `get_station_information` | Location, timezone, provenance and licence |
| `list_measurements` | Definitions, units, coverage and supported operations |
| `get_current_weather` | Latest observations, timestamp and freshness |
| `get_weather_history` | Selected measurements over a bounded period |
| `get_weather_summary` | Aggregates and completeness for a requested period |

**Done when** a connected assistant can answer the September rainfall question
with the correct year, units, coverage and source in a small response. Confirm
that missing observations produce a qualified answer and that the public
setup instructions work from a fresh client.

### Phase 3 verification

The [server](../public/mcp/index.php) uses PHP and the same data access
functions as the JSON routes. See [operator notes](mcp.md) for tests and release
steps. The official Python MCP SDK 1.30.0 exercised all six tools with the
2025-11-25 protocol. The HTTP suite exercised 2026-07-28 requests and
compared raw records and summaries for all seven stations with the JSON API
under both PHP 7.3 and local PHP. Synthetic September cases distinguished
a complete dry month from an empty month. Public API and MCP checks agreed for all seven stations on 27 December.
[Registry version 1.0.0](https://registry.modelcontextprotocol.io/v0.1/servers/za.ac.sun.weather%2Fstellenbosch-weather/versions/1.0.0)
was published after domain verification.

## Phase 4 — Expand based on demand

- [x] Review usage, feedback, data quality and serving cost.
- [x] Implement period comparisons and observed extremes for all seven
  stations. Add compact JSON and CSV reports and a [comparison form](../public/analysis/index.html).
- [x] Add solar energy and growing degree days for Sonbesie, with explicit
  assumptions and independent checks. See [analysis methods](analysis.md).
- [x] Expose the same results through [HTTP](../public/api/analysis/index.php)
  and MCP `get_weather_analysis`. Update the guide, schemas and tests.
- [ ] Revisit priorities once there is usage beyond launch checks. Review
  any requests for additional sensor mappings or forecast tools.

The first review on 27 December found no open GitHub issues. Aggregate
production counters showed 10 summaries (232 ms total) and 8 history calls
(82 ms total), matching the launch checks. They do not establish user demand.
The whole server cache occupied 4.3 MiB. No billing data was available.
The first additions address the comparison, climate and solar questions
already identified in this roadmap. No new scheduled work or external API
requests are required. Before releasing the 1.1.0 registry update verify
the analysis routes and seventh MCP tool against the deployed site.

## Phase 5 — Measure demand across the website, API and MCP

Use the existing GA4 property to compare feature use across all seven stations.
Count successful operations separately from discovery and setup. Exclude
automated checks and background polling from demand estimates.

- [x] **5.1** Share [one Google tag](../public/analytics.js) across the five
  existing pages, the analysis form and API guide using measurement ID
  `G-4DYH19E386`. Strip query strings and fragments from the configured page
  location and reduce the referrer to its origin.
- [x] **5.2** Record the frontend events below with `access_channel=web`.
- [x] **5.3** Add a shared [server-side GA4 Measurement Protocol client](analytics.md).
  Keep its secret outside the web root, review privacy and consent, and
  ensure delivery failures cannot block weather requests.
- [x] **5.4** Track API operations and MCP tool calls by channel, station,
  operation and outcome. Separate discovery, site traffic and external
  use. Avoid counting shared backend work twice.
- [x] **5.5** Register [11 event-scoped dimensions and two metrics](analytics.md#ga4-custom-definitions)
  and verify their parameter names, scopes and units in GA4 Admin.
- [ ] Check populated reports by station, measurement, channel and feature
  once GA4 processes new events.
- [x] **5.6** Build the [two-page Data Studio dashboard](analytics.md#usage-dashboard)
  for activity trends, feature use, exports and outcome percentages.
  Verified standard GA4 data and both pages in viewer mode on 27 December 2026.
- [x] **5.7** Extend [local operational counters](analytics.md#local-operational-counters)
  for volume, latency, failures, rate limits and GA4 queue outcomes.
  Covers all seven stations with a seven-day UTC reporting window.
- [ ] Compare local queued counts with processed GA4 events
  over matching dates to assess collection gaps.

### Frontend event definitions

| Event | When it counts |
| --- | --- |
| `weather_graph_view` | Each series displayed on a nonempty history load, newly checked measurement or home temperature chart. Use `graph_source` to distinguish `history`, `selection` and `home`. |
| `weather_analysis` | A report renders, including reports with incomplete coverage. |
| `weather_comparison` | A two-period report renders. This is a subset of analyses. |
| `weather_export` | A user clicks CSV or JSON on a report. This measures intent. |
| `weather_download` | A nonempty ZIP response reaches the browser and saving starts. Disk writes cannot be confirmed. |
| `api_docs_view` | The API guide loads, once per page. |
| `mcp_setup_view` | The setup heading enters the viewport, once per page in browsers with IntersectionObserver. |

Use catalogue `station_id` and `measurement`, calculation `analysis_type`
and `export_format` where applicable. The inclusive first period or download
range determines `history_range` (up to 1, 7, 31 or 366 days, then
`multi_year`, or `archive` for fixed ZIPs). Keep emails, raw dates, free
text, request bodies and URLs out of custom event parameters.

Run `node deploy/dev/tests/analytics.cjs` locally. After deployment, verify
one page view per navigation and the events above in GA4 DebugView. Review
automatic enhanced measurement separately. Browser blocking can reduce
counts. Guide and setup views alone cannot establish actual API or MCP use.

## Decisions to record

| Open question | Resolve by |
| --- | --- |
| Which measurements and historical periods have verified definitions and coverage? | Phase 1 |
| What coverage thresholds and query limits are appropriate for each operation? | Phase 2 |
| Where will the adapter run, and who will maintain it and the registry entry? | Phase 3 |
| Should automated bulk exports have a separate access process? | Before expanding download access |

## References

- [Project setup, API controls and test procedures](../README.md)
- [Google dataset discovery guidance](https://developers.google.com/search/docs/appearance/structured-data/dataset)
- [MCP server concepts](https://modelcontextprotocol.io/docs/learn/server-concepts)
- [MCP Registry](https://modelcontextprotocol.io/registry/about)
