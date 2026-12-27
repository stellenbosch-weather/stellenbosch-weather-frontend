"""Run externally with Python 3 to verify TLS and advancing readings."""
import datetime
import json
import socket
import ssl
import time
import urllib.request

HOST = 'weather.sun.ac.za'


def current():
    request = urllib.request.Request('https://' + HOST + '/api/current/', headers={'X-Weather-Monitor': '1'})
    with urllib.request.urlopen(request, timeout=15) as response:
        stamp = json.load(response)['TimeStamp']
    reading = datetime.datetime.fromisoformat(stamp).replace(
        tzinfo=datetime.timezone(datetime.timedelta(hours=2)))
    if not -60 <= time.time() - reading.timestamp() < 300:
        raise SystemExit('Current weather timestamp outside freshness range')
    return reading


if __name__ == '__main__':
    with socket.create_connection((HOST, 443), timeout=15) as sock:
        with ssl.create_default_context().wrap_socket(sock, server_hostname=HOST) as tls:
            remaining = ssl.cert_time_to_seconds(tls.getpeercert()['notAfter']) - time.time()
    first = current()
    time.sleep(90)
    if current() <= first:
        raise SystemExit('Minute readings failed to advance')
    if remaining < 30 * 86400:
        severity = 'CRITICAL' if remaining < 7 * 86400 else 'WARNING'
        raise SystemExit('%s certificate expires in %d days' % (severity, remaining // 86400))
    print('TLS and current readings OK')
