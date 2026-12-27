"""Rebuild historical DC monthly rainfall from UTC readings sorted by DateTime, id.

Input is tab-separated DateTime, Rain, RainDay, RainHr. No reference station
is used to choose months or scale the results. See docs/dc-rainfall.md.
"""
import calendar
import datetime as dt
import itertools
import json
import math
import sys


def reconstruct(month, readings):
    start = dt.datetime.strptime(month, '%Y-%m')
    end = start + dt.timedelta(days=calendar.monthrange(start.year, start.month)[1])
    rows = [(stamp, rain) for stamp, rain, _, _ in readings if rain is not None]
    if not rows:
        return None, 'missing'
    first, opening = rows[0]
    last, closing = rows[-1]
    if first - start > dt.timedelta(minutes=30) or end - last > dt.timedelta(minutes=30):
        return None, 'boundary'
    if rows[1][1] != opening or rows[-2][1] != closing:
        return None, 'unstable boundary'
    if any(b[0] - a[0] > dt.timedelta(days=7) for a, b in zip(rows, rows[1:])):
        return None, 'outage'
    if not any(day is not None and hour is not None and day > 0 and hour > 0
               for _, _, day, hour in readings):
        return None, 'unconfirmed gauge'
    # Compare the two endpoints and sustained intermediate counter levels.
    # A transient corrupt packet followed by a return must not add rainfall.
    previous = opening
    for level, run in itertools.groupby(rows, key=lambda r: r[1]):
        group = list(run)
        if group[-1][0] - group[0][0] >= dt.timedelta(minutes=10):
            if level < previous:
                return None, 'counter decrease'
            previous = level
    if closing < previous or opening < 0:
        return None, 'counter decrease'
    return round(closing - opening, 1), 'accepted'


def records(lines):
    def number(value):
        if value in ('None', 'NULL', r'\N', ''):
            return None
        result = float(value)
        if not math.isfinite(result):
            raise ValueError('Invalid counter value')
        return result

    previous = None
    for line in lines:
        stamp, rain, day, hour = line.rstrip('\n').split('\t')
        local = dt.datetime.fromisoformat(stamp) + dt.timedelta(hours=2)
        if previous and local < previous:
            raise ValueError('Input must be in time order')
        previous = local
        yield local, number(rain), number(day), number(hour)


def monthly(lines):
    for period, rows in itertools.groupby(records(lines), key=lambda r: (r[0].year, r[0].month)):
        month = '%04d-%02d' % period
        amount, reason = reconstruct(month, list(rows))
        yield month, amount, reason


if __name__ == '__main__':
    data = {}
    for month, amount, reason in monthly(sys.stdin):
        print(month, reason, file=sys.stderr)
        if amount is not None:
            data[month] = amount
    print(json.dumps(data, indent=2))
