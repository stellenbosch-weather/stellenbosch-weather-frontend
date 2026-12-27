# Stellenbosch rainfall reference and gap filling

Proposed on 27 December 2026. Start with a local /rainfall/ page showing
La Colline Observatory (LCAO) as the historical reference alongside trusted
Sonbesie observations. Release comparisons first. Add a separate estimated
series only where the source can cover a missing period exactly. Rainfall
can vary across Stellenbosch even when both gauges are working perfectly.

## 1. Establish the source and scope

- The [LCAO rainfall table](https://www.weather.lcao.co.za/index.php/Special_WeatherStatsRainfall)
  contains 23 year rows from 2004 through 2026. In the snapshot checked,
  all 23 sums of the twelve monthly cells matched the displayed annual
  totals to 0.1 mm. This checks arithmetic only. January through July 2004
  show zero before the first positive month. Hold those cells as unconfirmed
  until LCAO verifies coverage. Mark the open month and year provisional.
- [Station history](https://www.weather.lcao.co.za/index.php/History)
  describes daily hand readings and problems with early station data.
  Ask which early rain records survived independently. The
  [historical graph](https://www.weather.lcao.co.za/index.php/Historic_Rainfall)
  also uses GHCN for 1880–1985. Keep that separate from LCAO measurements.
- Use LCAO's published monthly totals. Confirm automated retrieval,
  attribution and API redistribution terms before public rollout. The
  station carries its source URL and a null licence pending confirmation.

## 2. Mirror LCAO as the eighth station

The [import procedure](../README.md#lcao-monthly-rainfall) checks the
entire archive daily. Each accepted change creates a revision. A failed
fetch, validation or database transaction leaves prior data available.
The original station and Sonbesie observations remain separate.

Use `station=lcao&fields=Rain_mm` on history and summary, or the equivalent
MCP tools. Dates identify calendar months by their first day in SAST.
Exclude January–July 2004 until confirmed and ignore future placeholders.
Display the last successful check and flag provisional totals. Compare
closed months only. Historical totals can still be revised.

## 3. Define trusted Sonbesie coverage

Trust Sonbesie rainfall from the first recorded rain measurement in
October 2026. Treat the commissioning month as partial if coverage starts
after midnight on 1 October. Exclude earlier local gauges from the default
comparison and estimates. Preserve their raw history.

Sum only valid, unique SB_TMin.Rain_1_Tot intervals in mm. Confirm whether
timestamps label interval starts or ends before grouping. Use Africa/Johannesburg
time and half-open windows. Check expected versus valid minutes (1,440 for
a full day), duplicates, nulls and sensor faults. Check whether an independent
complete logger hour or day can recover missing transmissions before using
LCAO. Use one complete local total per window, never overlapping sums.

## 4. Compare and fill at compatible resolutions

Keep three distinct outputs — observed Sonbesie, LCAO reference and optional
estimate. Compare only complete, trusted pairs for the same calendar month.

| Situation | Page behaviour |
| --- | --- |
| Before trusted local coverage | Show LCAO history alone. Leave Sonbesie unavailable. |
| Complete trusted local month, including 0 mm | Retain the local total even if LCAO differs. |
| Incomplete local month, closed LCAO month | Show the local subtotal and use the entire LCAO month once in the estimate. |
| Both incomplete or period still open | Show available subtotals and leave the estimate unknown. |

Never add a partial local month to the reference total or distribute a
monthly estimate over missing days or hours. Report the contribution of
each station to annual estimates. Recompute when local readings arrive
or LCAO revises data.

Before enabling fills, simulate gaps on complete overlapping periods.
Report mean signed difference, mean absolute error, and sample size by season. Review the results with
the station operator. Keep comparison only where overlap is insufficient
or the proxy is unsuitable. Avoid automatic bias correction.

## 5. Deliver and verify

- Use the existing station history and summary endpoints for each series.
  Keep estimates separate from station readings and download archives.
- Build /rainfall/ with a year-by-month table in mm, annual totals,
  paired bars and a Sonbesie daily drill-down. Default to observed
  and reference values. Label provisional, missing and estimated values
  in text. Show coverage, latest observation and last successful sync.
- Put linked credit beside the chart and table, including on mobile.
  Suggested wording is “Reference rainfall measured by La Colline
  Observatory (LCAO), Stellenbosch. Estimated periods use LCAO readings
  from a separate site.” Include source, terms and per-period flags in
  any approved exports. Link back to the original table.
- After verification, switch Rainfall links in public/index.html, about,
  download, forecasts, graphs and public/api/index.php to /rainfall/.
- Test with fixtures for early zeros, duplicate year percentage rows,
  broken markup, corrections, stale data, leap days, reading boundaries,
  genuine dry days, partial outages and late recovery. Verify annual
  sums, source labels, no double counting and unchanged raw responses.
  Release behind a switch. Roll back by disabling the importer and
  restoring the external links without modifying local observations.
