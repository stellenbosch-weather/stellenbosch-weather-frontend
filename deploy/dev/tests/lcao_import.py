"""Exercise the importer only against integration.sh's disposable MariaDB."""
from datetime import date
from decimal import Decimal
from pathlib import Path
import sys

import pymysql

sys.path.insert(0, str(Path(__file__).resolve().parents[3] / 'services'))
import lcao


def row(cells):
    return '<tr>' + ''.join('<td>%s</td>' % v for v in cells) + '</tr>'


def document():
    rows = [row(lcao.HEADER), row(['Year'])]
    for year in range(2004, 2025):
        rows.append(row([year, '1.0'] + ['0.0'] * 11 + ['1.0']))
    rows.append(row([2024] + ['+10.0%'] * 13))
    return ('<table>' + row([lcao.TITLE]) + '</table><table>' + ''.join(rows) + '</table>').encode()


html = document()
today = date(2024, 3, 2)
values = lcao.parse(html, today)
assert min(values) == date(2004, 8, 1) and max(values) == date(2024, 3, 1)
assert values[date(2024, 2, 1)] == 0
for broken in [html[:-10], html.replace(b'Feb', b'Apr'), html.replace(b'2005', b'2006'),
               html.replace(b'1.0', b'0.5', 1), html.replace(b'0.0', b'', 1),
               html.replace(b'1.0', b'0.0'), html.replace(b'2024', b'2025')]:
    try:
        lcao.parse(broken, today)
    except ValueError:
        continue
    raise AssertionError('Accepted invalid table')

with pymysql.connect(host='127.0.0.1', port=13316, database='weather_dev',
                     user='weather_dev', password='local-weather-only') as conn:
    assert lcao.save(conn, values) == len(values)
    assert lcao.save(conn, values) == 0
    feb = date(2024, 2, 1)
    values[feb] = Decimal('12.3')
    assert lcao.save(conn, values) == 1
    try:
        lcao.save(conn, {feb: Decimal('1.1')})
    except ValueError:
        pass
    else:
        raise AssertionError('Accepted missing months')
    # Fail an insert after deactivating the old revision to verify rollback.
    try:
        lcao.save(conn, {**values, feb: None})
    except pymysql.IntegrityError:
        pass
    else:
        raise AssertionError('Expected NOT NULL error')
    with conn.cursor() as cur:
        cur.execute('SELECT Rain_mm, Active FROM LCAO_Monthly WHERE MonthStart=%s ORDER BY Revision', (feb,))
        assert cur.fetchall() == ((0, None), (Decimal('12.3'), 1))
        cur.execute("UPDATE LCAO_Monthly SET CheckedUTC='2024-03-02 09:00:00'")
    conn.commit()
print('LCAO validation, revisions and rollback passed.')
