"""Private cron check. Emit only state transitions to cron mail."""
from __future__ import print_function
import calendar
import json
import os
import sys
import time

ROOT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'var')
LIMITS = {'TMin': (300, 900), 'THour': (5400, 10800),
          'Thermocouple': (5400, 10800), 'TDay': (93600, 172800)}


def level(value, warning, critical):
    return 2 if value >= critical else 1 if value >= warning else 0


def check(root, now):
    result = {}
    for name, limits in LIMITS.items():
        try:
            path = os.path.join(root, 'run', name)
            with open(path + '.json') as handle:
                state = json.load(handle)
            active = state.get('pending_until', 0) > now
            # The station records SAST throughout the year.
            latest = calendar.timegm(time.strptime(state['latest'][:19], '%Y-%m-%d %H:%M:%S')) - 7200
            age = now - min(latest, state['success'])
            result[name] = max(2 if latest > now + 60 else level(age, *limits),
                               level(state['failures'] - int(active), 3, 10))
        except (IOError, KeyError, ValueError, TypeError):
            result[name] = 2
    space = os.statvfs(root)
    used = space.f_blocks - space.f_bfree
    result['disk'] = level(100.0 * used / max(1, used + space.f_bavail), 80, 90)
    return result


if __name__ == '__main__':
    result = check(ROOT, time.time())
    path = os.path.join(ROOT, 'run', 'monitor.json')
    previous = {}
    if os.path.exists(path):
        with open(path) as handle:
            previous = json.load(handle)
    for name, severity in sorted(result.items()):
        if '--check' in sys.argv or severity != previous.get(name, 0):
            print('Weather %s %s' % (name, ['OK', 'WARNING', 'CRITICAL'][severity]))
    if '--check' not in sys.argv:
        with open(path + '.tmp', 'w') as handle:
            json.dump(result, handle)
        os.rename(path + '.tmp', path)
    sys.exit(max(result.values()))
