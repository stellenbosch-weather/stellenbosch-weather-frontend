"""Daily LCAO monthly rainfall mirror. Compatible with Python 2.7 and 3."""
from __future__ import print_function

import argparse
from contextlib import closing
import datetime
from decimal import Decimal
import re
import subprocess

try:
    from html.parser import HTMLParser
except ImportError:
    from HTMLParser import HTMLParser

URL = 'https://www.weather.lcao.co.za/index.php/Special_WeatherStatsRainfall'
HEADER = 'Month Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec Total'.split()
TITLE = 'Rainfall : Totals per month (mm)'


class Tables(HTMLParser):
    def __init__(self):
        HTMLParser.__init__(self)
        self.tables = []
        self.table = self.row = self.cell = None

    def handle_starttag(self, tag, attrs):
        if tag == 'table':
            self.table = []
        elif tag == 'tr' and self.table is not None:
            self.row = []
        elif tag in ('td', 'th') and self.row is not None:
            self.cell = []

    def handle_data(self, text):
        if self.cell is not None:
            self.cell.append(text)

    def handle_endtag(self, tag):
        if tag in ('td', 'th') and self.cell is not None:
            self.row.append(''.join(self.cell).strip())
            self.cell = None
        elif tag == 'tr' and self.row is not None:
            self.table.append(self.row)
            self.row = None
        elif tag == 'table' and self.table is not None:
            self.tables.append(self.table)
            self.table = None


def parse(document, today):
    parser = Tables()
    parser.feed(document.decode('utf-8'))
    parser.close()
    matches = [table for table in parser.tables if table and table[0] == HEADER]
    if [[TITLE]] not in parser.tables or len(matches) != 1:
        raise ValueError('Missing or ambiguous LCAO rainfall table')
    result = {}
    years = set()
    for row in matches[0][1:]:
        if not row or row[0] in ('Year', '', 'Month average', 'Month average total'):
            continue
        if len(row) != 14 or not re.match(r'^[0-9]{4}$', row[0]):
            raise ValueError('Unexpected rainfall row')
        if any(v.endswith('%') for v in row[1:]) and all(not v or v.endswith('%') for v in row[1:]):
            continue
        year = int(row[0])
        if year in years or not all(re.match(r'^[0-9]{1,5}\.[0-9]$', v) for v in row[1:]):
            raise ValueError('Duplicate year or invalid amount in %d' % year)
        years.add(year)
        amounts = [Decimal(v) for v in row[1:]]
        if sum(amounts[:-1]) != amounts[-1] or (year < today.year and not amounts[-1]):
            raise ValueError('Invalid annual total for %d' % year)
        for month, value in enumerate(amounts[:-1], 1):
            label = datetime.date(year, month, 1)
            if value >= 10000 or (label > today and value):
                raise ValueError('Unexpected rainfall for %s' % label)
            # Leading zeros before the first documented reading lack coverage.
            if datetime.date(2004, 8, 1) <= label <= today:
                result[label] = value
    if years != set(range(2004, today.year + 1)):
        raise ValueError('Incomplete or unexpected year range')
    return result


def save(conn, values):
    """Publish the full validated batch atomically, retaining superseded amounts."""
    try:
        with closing(conn.cursor()) as cur:
            cur.execute('SELECT MonthStart, Rain_mm FROM LCAO_Monthly WHERE Active=1 FOR UPDATE')
            old = dict(cur.fetchall())
            if set(old).difference(values):
                raise ValueError('Source lost previously stored months')
            changes = [(day, value) for day, value in sorted(values.items()) if old.get(day) != value]
            for day, value in changes:
                if day in old:
                    cur.execute('UPDATE LCAO_Monthly SET Active=NULL WHERE MonthStart=%s AND Active=1', (day,))
                cur.execute('INSERT INTO LCAO_Monthly (MonthStart, Rain_mm, ImportedUTC, CheckedUTC) '
                            'VALUES (%s, %s, UTC_TIMESTAMP(), UTC_TIMESTAMP())', (day, value))
            cur.execute('UPDATE LCAO_Monthly SET CheckedUTC=UTC_TIMESTAMP() WHERE Active=1')
        conn.commit()
        return len(changes)
    except Exception:
        conn.rollback()
        raise


def main():
    args = argparse.ArgumentParser(description=__doc__)
    args.add_argument('--dry-run', action='store_true', help='fetch and validate without database access')
    options = args.parse_args()
    # Use system curl for certificate verification even on Python 2.7.5.
    document = subprocess.check_output(['curl', '-fsS', '--max-time', '45', '--max-filesize', '1048576', URL])
    now = (datetime.datetime.now(datetime.timezone.utc).replace(tzinfo=None)
           if hasattr(datetime, 'timezone') else datetime.datetime.utcnow())
    values = parse(document, (now + datetime.timedelta(hours=2)).date())
    print('%s UTC: validated %d LCAO months through %s' % (now, len(values), max(values)))
    if options.dry_run:
        return
    from settings_loader import load_settings
    try:
        import MySQLdb as driver
    except ImportError:
        import pymysql as driver
    config = load_settings()
    with closing(driver.connect(host=config.get('database', 'host'), port=config.getint('database', 'port'),
                                user=config.get('database', 'username'), passwd=config.get('database', 'password'),
                                db=config.get('database', 'database'), connect_timeout=5)) as conn:
        conn.autocommit(False)
        print('New or revised months: %d' % save(conn, values))


if __name__ == '__main__':
    main()
