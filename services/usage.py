"""Read the private rolling API and MCP counters. Python 2.7 or Python 3."""
from __future__ import print_function

import argparse
import datetime
import json
import os
import time

CACHE = os.path.join(os.path.dirname(os.path.realpath(__file__)), '..', 'var', 'cache')
COUNTS = ('calls', 'errors', 'total_ms', 'success', 'no_data', 'client_error',
          'server_error', 'error', 'rate_limited', 'queued', 'excluded', 'disabled', 'dropped')


def report(cache, today, days, channels, by_station=False, daily=False):
    groups = {}
    for offset in range(days):
        day = today - datetime.timedelta(days=offset)
        for channel in channels:
            path = os.path.join(cache, '%s-metrics-%s.json' % (channel, day.strftime('%w')))
            if not os.path.isfile(path) or os.path.islink(path):
                continue
            with open(path) as handle:
                totals = json.load(handle)
            if totals.pop('utc', None) != day.isoformat():
                continue
            for operation, stats in totals.items():
                # Station rows are subsets of the operation total, never additional calls.
                entries = stats.get('stations', {}).items() if by_station else [('', stats)]
                for station, entry in entries:
                    key = (day.isoformat() if daily else '', channel, operation, station)
                    row = groups.setdefault(key, dict.fromkeys(COUNTS, 0))
                    for field in COUNTS:
                        row[field] += entry.get(field, 0)
                    row['max_ms'] = max(row.get('max_ms', 0), entry.get('max_ms', 0))
    rows = []
    for (date, channel, operation, station), row in sorted(groups.items()):
        row.update(channel=channel, operation=operation)
        if date:
            row['utc'] = date
        if station:
            row['station'] = station
        row['mean_ms'] = round(float(row['total_ms']) / row['calls'], 2)
        # Pre-5.7 MCP totals lack detailed outcomes, maxima and GA queue status.
        row['legacy'] = row['calls'] - sum(row[k] for k in ('queued', 'excluded', 'disabled', 'dropped'))
        if row['legacy']:
            row['max_ms'] = None
        rows.append(row)
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--days', type=int, choices=range(1, 8), default=7, help='UTC days including today')
    parser.add_argument('--channel', choices=['api', 'mcp'])
    parser.add_argument('--by-station', action='store_true', help='Only requests with a known station')
    parser.add_argument('--daily', action='store_true', help='Split totals by UTC date')
    parser.add_argument('--json', action='store_true', help='Include detailed outcome counts')
    args = parser.parse_args()
    today = datetime.date(*time.gmtime()[:3])
    channels = [args.channel] if args.channel else ['api', 'mcp']
    rows = report(CACHE, today, args.days, channels, args.by_station, args.daily)
    if args.json:
        print(json.dumps(rows, sort_keys=True, indent=2))
        return
    print('UTC %s through %s' % (today - datetime.timedelta(days=args.days - 1), today))
    if not rows:
        print('No matching counters.')
        return
    fields = (['utc'] if args.daily else []) + ['channel', 'operation']
    if args.by_station:
        fields.append('station')
    fields += ['calls', 'errors', 'rate_limited', 'mean_ms', 'max_ms',
               'queued', 'excluded', 'disabled', 'dropped', 'legacy']
    table = [fields] + [[str(row[f]) if row[f] is not None else '-' for f in fields] for row in rows]
    widths = [max(map(len, column)) for column in zip(*table)]
    for line in table:
        print('  '.join(value.ljust(width) for value, width in zip(line, widths)).rstrip())


if __name__ == '__main__':
    main()
