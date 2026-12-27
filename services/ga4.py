"""Drain best-effort weather events outside PHP. Compatible with Python 2.7 and 3."""
from __future__ import print_function

import argparse
import fcntl
import json
import os
import re
import stat
import subprocess
import sys
import time

RUN = os.path.realpath(os.path.join(os.path.dirname(__file__), '..', 'var', 'run'))
MEASUREMENT_ID = 'G-4DYH19E386'
# One synthetic sender. API traffic should not create a new visitor per request.
CLIENT_ID = '4100361271.1798329600'


def secret():
    path = os.path.join(RUN, 'ga4.secret')
    info = os.lstat(path)
    if not stat.S_ISREG(info.st_mode) or info.st_mode & 0o077:
        raise ValueError('Unsafe secret permissions')
    with open(path, 'rb') as handle:
        value = handle.read(256).strip().decode('ascii')
    if not re.match(r'^[A-Za-z0-9_-]{1,128}\Z', value):
        raise ValueError('Invalid secret')
    return value


def drain():
    # Same inode and lock as the PHP appenders. Release before parsing or sending.
    path = os.path.join(RUN, 'ga4.ndjson')
    with os.fdopen(os.open(path, os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW, 0o600), 'r+b') as handle:
        fcntl.flock(handle, fcntl.LOCK_EX)
        lines = handle.read(131072).splitlines()
        handle.truncate(0)
    events = []
    cutoff = int((time.time() - 71 * 3600) * 1000000)
    for line in lines:
        try:
            event = json.loads(line.decode('ascii'))
            if event['timestamp_micros'] > cutoff:
                events.append(event)
        except (ValueError, TypeError, KeyError):
            continue  # A writer may have been interrupted mid-record.
    return events


def post(key, events, validate=False):
    endpoint = 'debug/mp/collect' if validate else 'mp/collect'
    url = 'https://www.google-analytics.com/%s?measurement_id=%s&api_secret=%s' % (
        endpoint, MEASUREMENT_ID, key)
    body = {'client_id': CLIENT_ID, 'events': events,
            'consent': {'ad_user_data': 'DENIED', 'ad_personalization': 'DENIED'}}
    if validate:
        body['validation_behavior'] = 'ENFORCE_RECOMMENDATIONS'
    # Use the host's TLS stack even on legacy Python. Keep credentials out of
    # command lines, environment variables, error output and temporary files.
    config = 'url = %s\ndata-binary = %s\n' % (json.dumps(url), json.dumps(json.dumps(body)))
    proc = subprocess.Popen(['curl', '-q', '--silent', '--connect-timeout', '3', '--max-time', '6',
                             '-H', 'Content-Type: application/json', '-w', '\\n%{http_code}', '-K', '-'],
                            stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    output, _ = proc.communicate(config.encode('ascii'))
    response, _, code = output.rpartition(b'\n')
    if proc.returncode or not code.startswith(b'2'):
        return False
    return not validate or json.loads(response.decode('utf8'))['validationMessages'] == []


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--validate', action='store_true', help='Validate synthetic events without consuming the queue')
    args = parser.parse_args()
    key = secret()
    if args.validate:
        events = [{'name': name, 'params': {'access_channel': channel, 'operation': op,
                                            'request_status': 'success', 'duration_ms': 5}}
                  for name, channel, op in [('weather_api_request', 'api', 'history'),
                                            ('weather_mcp_tool', 'mcp', 'list_stations'),
                                            ('weather_mcp_discovery', 'mcp', 'initialize')]]
        if not post(key, events, True):
            sys.exit('GA4 validation failed')
        print('GA4 validation passed')
        return
    events = drain()
    for i in range(0, len(events), 25):
        if not post(key, events[i:i + 25]):
            sys.exit('GA4 delivery failed. Dropped %d events.' % (len(events) - i))


if __name__ == '__main__':
    try:
        main()
    except (IOError, OSError, ValueError, KeyError, TypeError):
        sys.exit('GA4 configuration, queue or delivery error')
