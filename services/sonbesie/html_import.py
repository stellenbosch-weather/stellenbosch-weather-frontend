"""Scheduled Sonbesie HTML imports, compatible with the production Python 2.7."""
from contextlib import closing
import datetime
import errno
import fcntl
import json
import os
import signal
import time
try:
    import urllib.request as urllib2
except ImportError:
    import urllib2

from import_progress import progress, stage
from tmin_html import parse_tmin_html

# Seconds per record for each logger table.
INTERVALS = {'TMin': 60, 'THour': 3600, 'TDaily': 86400, 'Thermocouple': 60}


def seconds(key, default):
    value = int(os.environ.get('WEATHER_' + key, default))
    if value < 1:
        raise ValueError(key + ' must be positive')
    return value


def fetch(url, catchup):
    timeout = seconds('CATCHUP_TIMEOUT', 90) if catchup else seconds('HTTP_TIMEOUT', 10)
    for attempt in range(3):
        try:
            with closing(urllib2.urlopen(url, timeout=timeout)) as response:
                return response.read()
        except IOError:
            if attempt == 2:
                raise
            time.sleep(2 ** attempt)


def collect(name, requested):
    from settings_loader import load_settings
    try:
        import MySQLdb as driver
    except ImportError:
        import pymysql as driver
    config = load_settings()
    interval = INTERVALS[name]
    table = 'SB_' + name
    with stage('Connecting to database for ' + table):
        conn = driver.connect(host=config.get('database', 'host'),
                              user=config.get('database', 'username'),
                              passwd=config.get('database', 'password'),
                              db=config.get('database', 'database'),
                              connect_timeout=seconds('DB_TIMEOUT', 5),
                              port=config.getint('database', 'port')
                              if config.has_option('database', 'port') else 3306)
    with closing(conn), closing(conn.cursor()) as cursor:
        conn.autocommit(True)
        with stage('Checking latest stored timestamp for ' + table):
            field = 'Date' if name == 'TDaily' else 'TimeStamp'
            cursor.execute('SELECT MAX(%s) FROM %s' % (field, table))
            last = cursor.fetchone()[0]
        now = datetime.date.today() if name == 'TDaily' else datetime.datetime.now()
        records = requested or (max(1, int((now - last).total_seconds() / interval) + 1)
                                if last else 1)
        catchup = requested is not None or records > (65 if name == 'Thermocouple' else 5)
        if catchup:
            signal.alarm(seconds('CATCHUP_DEADLINE', 600))
        url = 'http://%s/?command=TableDisplay&table=%s&records=%d' % (
            config.get('sonbesie', 'address'), name, records)
        with stage('Downloading ' + url):
            document = fetch(url, catchup)
        progress('Downloaded %d bytes; parsing HTML' % len(document))
        with stage('Parsing ' + table):
            columns, rows = parse_tmin_html(document)
        fields = ['Date', 'Time'] + columns
        insert = 'INSERT INTO `%s` (`%s`) VALUES (%s)' % (
            table, '`, `'.join(fields), ', '.join(['%s'] * len(fields)))
        inserted = 0
        with stage('Importing records into ' + table):
            for count, values in enumerate(rows, 1):
                cursor.execute('SELECT 1 FROM `' + table + '` WHERE TimeStamp = %s LIMIT 1',
                               (values[0],))
                if cursor.fetchone() is None:
                    cursor.execute(insert, values[0].split() + values)
                    inserted += 1
                if count == 1 or count % 100 == 0 or count == len(rows):
                    progress('%s: processed %d/%d records; inserted %d, skipped %d' %
                             (table, count, len(rows), inserted, count - inserted))
            conn.commit()
        cursor.execute('SELECT MAX(TimeStamp) FROM ' + table)
        latest = cursor.fetchone()[0]
        return len(rows), inserted, str(latest)


def run(script, name, requested=None):
    root = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(script))))
    base = 'TDay' if name == 'TDaily' else name
    path = os.path.join(root, 'var', 'run', base)
    with open(path + '.lock', 'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except IOError as exc:
            if exc.errno not in (errno.EAGAIN, errno.EACCES):
                raise
            progress(base + ' already running')
            return

        # Mark the attempt before starting. Even a hard SIGALRM leaves a failure count.
        status = {'failures': 0}
        if os.path.exists(path + '.json'):
            with open(path + '.json') as handle:
                status = json.load(handle)

        def save():
            with open(path + '.tmp', 'w') as handle:
                json.dump(status, handle)
            os.rename(path + '.tmp', path + '.json')

        status['failures'] += 1
        status['attempt'] = int(time.time())
        deadline = seconds('DEADLINE', 45 if name == 'TMin' else 180)
        state_end = status['attempt'] + deadline
        status['pending_until'] = state_end + seconds('CATCHUP_DEADLINE', 600)
        save()
        signal.alarm(deadline)
        try:
            count, inserted, latest = collect(name, requested)
            status.update(success=int(time.time()), failures=0, inserted=inserted, latest=latest)
            summary = 'SB_%s: complete; processed %d, inserted %d, skipped %d' % (
                name, count, inserted, count - inserted)
            progress(summary)
            with open(os.path.join(root, 'var', 'log', base + '.log'), 'a') as log:
                log.write(time.strftime('%Y-%m-%d %H:%M:%S') + ' ' + summary + '\n')
        finally:
            signal.alarm(0)
            status.pop('pending_until', None)
            save()
