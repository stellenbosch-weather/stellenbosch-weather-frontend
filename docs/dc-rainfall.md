# Noordwal-Oos rainfall reconstruction

On 27 December 2026 the DC archive contained 1,792,760 records spanning
February 2014 to April 2023, with observations in 71 months. This is a
retired gauge. The rainfall chart, API and MCP share the same
[monthly counter totals](../public/api/dc-rainfall.json). They never replace
Sonbesie or LCAO in the main rainfall table.

## Evidence

Rain is a running counter. RainDay and RainHr repeat values and sometimes
drop within a local day. Summing the readings or every positive change
would include spurious rainfall. On 26 September 2015 at 08:15:59 SAST
the counter jumped from 1,021.2 to 9,984 and returned 48 seconds later.

From 2014 through July 2018, 4,927 of 5,200 positive changes up to 3 units
within 30 minutes were exactly 0.3. RainHr covered 5,193 of those changes.
The daily field rose by the same amount on 5,178 of the 5,200 changes.
From September 2021 onward the daily and hourly fields no longer corroborate
these changes. The counter then remained at zero for extended wet periods.

## Reconstruction

Convert UTC timestamps to SAST before grouping. Require readings within
30 minutes of both month boundaries. Each endpoint must agree with its
adjacent reading. Exclude gaps longer than seven days. Require evidence
of a functioning gauge from simultaneous positive RainDay and RainHr.
This deliberately excludes unverified dry months and biases the retained
sample towards wet months. Reject decreases between the opening counter,
levels persisting at least ten minutes, and the closing counter. Brief
corrupt readings therefore do not add to the result.

Subtract the opening counter from the closing counter once. Use the
recorded scale as inferred mm, with no tuning to LCAO. Short gaps can hide
resets and the near-midnight readings can miss a tip. A complete API month
means one accepted monthly total, without guaranteeing minute coverage
or gauge accuracy.

Of 71 observed months, 24 lacked boundary observations, one had an unstable
endpoint, two had long outages, four had sustained decreases and 14 lacked
a confirmed working gauge. The remaining 26 months span April 2014 to
June 2018. Missing months remain unknown.

## Reproduction

Export this read-only query as tab-separated text without column headings
using a configured database client, then pipe it into
`python3 deploy/dc_rainfall.py`. Review the rejection log on stderr and
compare stdout with the published JSON before replacing it.

```sql
SELECT DateTime, Rain, RainDay, RainHr FROM Weather_decingel ORDER BY DateTime, id;
```

Use `station=dc&fields=Rain_mm` alone on history or summary with inclusive
Unix bounds. Follow next_cursor until null. Month labels use the first day at local
midnight. A yearly sum covers accepted months only. Original Rain, RainDay
and RainHr fields keep their existing behaviour.

## Comparison with La Colline Observatory

The [LCAO reference](https://www.weather.lcao.co.za/index.php/Special_WeatherStatsRainfall)
was used only after selecting the months. The matched totals were 1,044.0 mm
for DC and 1,140.0 mm for LCAO. Mean signed difference was −3.69 mm per
month, median absolute difference 3.8 mm, mean absolute difference 8.51 mm
and Pearson correlation 0.980. This supports approximate comparisons only.
Do not extrapolate to full years or assume the low bias is a calibration factor.

| SAST month | DC total (mm) | LCAO (mm) | DC minus LCAO (mm) |
|---|---:|---:|---:|
| 2014-04 | 40.5 | 28.6 | +11.9 |
| 2014-06 | 162.0 | 209.8 | -47.8 |
| 2014-09 | 29.4 | 30.9 | -1.5 |
| 2015-01 | 14.7 | 18.0 | -3.3 |
| 2015-02 | 6.9 | 6.0 | +0.9 |
| 2015-03 | 3.9 | 2.2 | +1.7 |
| 2015-04 | 5.1 | 8.8 | -3.7 |
| 2015-08 | 42.6 | 43.1 | -0.5 |
| 2015-09 | 30.3 | 22.0 | +8.3 |
| 2015-10 | 5.4 | 6.4 | -1.0 |
| 2016-01 | 15.9 | 0.0 | +15.9 |
| 2016-02 | 10.5 | 0.0 | +10.5 |
| 2016-05 | 26.7 | 18.1 | +8.6 |
| 2016-06 | 88.5 | 104.3 | -15.8 |
| 2016-07 | 100.8 | 104.7 | -3.9 |
| 2017-01 | 15.9 | 13.5 | +2.4 |
| 2017-08 | 66.6 | 69.2 | -2.6 |
| 2017-09 | 20.7 | 26.4 | -5.7 |
| 2017-10 | 33.9 | 36.4 | -2.5 |
| 2017-11 | 45.9 | 46.7 | -0.8 |
| 2017-12 | 22.2 | 20.0 | +2.2 |
| 2018-01 | 7.5 | 7.3 | +0.2 |
| 2018-02 | 21.6 | 30.3 | -8.7 |
| 2018-04 | 52.2 | 63.5 | -11.3 |
| 2018-05 | 45.6 | 80.7 | -35.1 |
| 2018-06 | 128.7 | 143.1 | -14.4 |
