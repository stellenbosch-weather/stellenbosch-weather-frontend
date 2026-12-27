# Additional historical weather datasets

Read-only production review, 27 December 2026. Neither table appears in the
public archive list. The project maintainer confirmed the publication
conditions below on 27 December 2026. Access is implemented locally for both stations.

## R-M (Weather_rainmeter)

The maintainer approved public distribution of this research project with
an accuracy warning. Suggested wording for users follows.

> R-M was an experimental, hand-calibrated weather station. Measurement
> accuracy is uncertain. The record includes gaps and suspect temperature
> and humidity readings. Check data quality before using these observations.

The station catalogue describes a custom, hand-calibrated gauge
at the satellite ground station on the sixth floor of Electronic Engineering.
It rates accuracy as acceptable and records a radiation shield replacement
on 20 March 2014. Keep it separate from E&E.

- 456,295 rows from 8 January 2014 16:12:14 to 11 February 2015 18:00:03
  local time. There are 456,294 unique timestamps and 359 represented dates.
- In ID order, 453,976 intervals lasted 59–61 seconds. There were 127 gaps
  over an hour and 17 non-increasing timestamps. The largest gap in time
  order runs from 14 October to 2 November 2014. Retain IDs internally for
  tie-breaking. Report coverage and avoid treating gaps as dry weather.
- The schema identifies Tips as tips in the previous minute. Of 574 wet
  rows, 573 have one tip (1.51 mm) and one has two (3.02 mm). All stored wet records match
  this conversion. Physical gauge calibration remains unverified. Rate and Rate_mm_h have
  only 563 non-null readings each. Preserve nulls and verify the rate method.
- Temperature ranges from −0.188 to 63.938. Four humidity values exceed
  100 and one is null. Flag suspect readings and confirm units. Keep
  RawHumidity for diagnostics.
- Datetime has no index. Benchmark bounded queries on a local copy and
  consider an indexed serving copy or precomputed summaries before launch.

## Elsenburg

The maintainer identified the source as a high-quality professional weather
station at Elsenburg. The data were supplied for research and published
under the Open Data Commons Public Domain Dedication and License (PDDL)
v1.0 for many years on earlier versions of the site. The maintainer confirmed
that the same PDDL terms should continue across all interfaces.

The date-keyed table contains 945 rows, 944 with measurements. Use separate
monthly and daily series with explicit period boundaries.

| Period | Observed pattern | Missing data |
| --- | --- | --- |
| September 1995 through April 2012 | 183 month-end records | April 1998 and December 1999 through March 2001 |
| May 2012 through June 2014 | 761 populated daily records | All September 2013 observations are missing. The 30 September row contains only a date. |

The columns cover apparent temperature extrema and averages, rainfall,
humidity, radiation, wind, evapotranspiration, heat and chill indices,
vapour pressure and diagnostics. Obtain the original field definitions,
units, daily cutoff and monthly aggregation rules. UMax, UHr and Batt
are zero throughout the populated rows. AveRH is zero for every monthly
record. Treat possible placeholders per field and period, preserving valid
zeros such as dry days.

[Appendix 2 of a published study](https://stud.epsilon.slu.se/6299/1/aslund_i_131202.pdf#page=87)
lists monthly averages and totals for Elsenburg station 30189. September
1995 matches the database for temperature, rainfall, humidity and wind,
but HU differs (49.27 in the report versus 56.26 in the database).
The report is a comparison source. Verify the station number and calculation
methods before citing them as metadata for both periods. Avoid
presenting monthly averages of daily highs as extreme temperatures.

## Acceptance checks for both interfaces

- Show the R-M warning and Elsenburg PDDL terms in the catalogue,
  API and MCP results, and download page and exported metadata. Keep notices
  attached to summaries. Check that both Elsenburg series carry the PDDL label.
- Use the same approved station and field mappings for HTTP and MCP.
- Return source, resolution, time convention, coverage and quality flags.
- Test missing periods, duplicate times, unsupported resolutions and null
  rates. Never infer daily observations from monthly data or silently
  substitute these stations for Sonbesie.
