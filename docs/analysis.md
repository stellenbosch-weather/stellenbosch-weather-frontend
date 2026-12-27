# Period analysis

The [comparison page](../public/analysis/index.html) uses
`GET /api/analysis/`. Choose a single station, field and inclusive SAST
calendar range. Supply both comparison dates to add a second period.
The HTTP parameter is `station`. MCP uses `station_id` and returns the
same JSON data, including a source URL. HTTP also offers `format=csv`
with one row per period. Blank numeric CSV entries correspond to JSON nulls.

## Comparing observed periods

A researcher might ask which June was warmer on the original M&M roof.
For example, compare June 2009 to June 2010 with the following query.

```sh
curl -fsS 'https://weather.sun.ac.za/api/analysis/?station=mm&field=tempout&start=2009-06-01&end=2009-06-30&compare_start=2010-06-01&compare_end=2010-06-30'
```

Each range may contain up to 366 days. Weight each daily mean by its valid
sample count. The result is a sample mean. Changes in recording interval
can change the weight of different hours or days. Compare minima and maxima
of the observations and keep the first local date on ties. For summed fields
use the sum of available intervals, with extrema of daily sums. Early
Elsenburg analysis uses whole month-end reports. Monthly and daily reports
cannot be compared. R-M readings retain the experimental accuracy warning.

A difference is the second value minus the first, only when both periods
are complete. Totals also require equal durations. Coverage and quality are
independent. Duplicate timestamps suppress the period's numeric statistics.
Unknown sampling schedules leave coverage uncertain. First incomplete dates
refer to an identified gap at daily or month-end resolution.

## Derived metrics

Both require Sonbesie's documented one-minute fields and every minute of
each day. An incomplete period returns null for its derived values. The
timestamp labels assign readings to local days. No interpolation is used.

- **Growing degree days** use `field=AirTC_Avg&metric=growing_degree_days&base_c=10`
  for a 10 °C example. Use the daily high and low of recorded minute means.
  Compute max(0, (high + low) / 2 − base) for each day and sum in °C·day.
  No upper cutoff applies. The caller chooses the base. This is the simple
  [average method described by Utah State University](https://extension.usu.edu/planthealth/research/degree-days).
  Minute means can smooth brief temperature extremes.
- **Solar energy** uses `field=SunWM_Avg&metric=solar_energy`. Each signed
  one-minute mean contributes irradiance × (1/60 hour) / 1000 in kWh/m².
  Preserve negative sensor offsets. Documented instrument changes and
  calibration affect comparability. See the [station sensor notes](../public/docs/Measurement%20description%20-%20Sonbesie%20CR1000.txt)
  and [solar radiation background](https://www.energy.gov/cmei/systems/solar-radiation-basics).
  This measures incident energy per area, without estimating PV output.

## Checks and cost

[Integration checks](../deploy/dev/tests/analysis_api.py) independently
calculate from 2,880 raw fixture readings. Two days with 12 hours each at
500 and 250 W/m² yield 6 and 3 kWh/m², a change of −3. Daily temperatures
from 4 to 20 °C followed by a constant 8 °C yield 2 °C·day at a 10 °C base.

In the saved development sample, all 1,440 rows on 16 September 2026
gave 4.045 °C·day at base 10 and 6.097573 kWh/m² by both calculations.
September rainfall was 41.2 mm across 34,280 of 43,200 minutes. This is a
partial sum. The verified output covers 79.3519% of expected observations.

Each request uses one or two bounded summaries through the existing cache
and database slots. An uncached comparison across 2023 and 2024 took about
one second locally against disposable MariaDB with 525,600 synthetic rows
for 2023 and a partial 2024. Production performance remains unmeasured.

Forecast tools remain outside the station analysis. The [MET Norway terms](https://docs.api.met.no/doc/TermsOfService)
require attribution, a licence link and notice of changes for open data,
as well as identification and caching requirements for clients. A future
forecast tool needs its own provenance and attribution rather than the
station PDDL metadata.
