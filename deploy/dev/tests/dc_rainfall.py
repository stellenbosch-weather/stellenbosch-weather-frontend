"""Check the monthly reconstruction without production database access."""
import datetime as dt
import sys
from pathlib import Path
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2]))
from dc_rainfall import monthly, reconstruct


class RainTests(unittest.TestCase):
    def setUp(self):
        start = dt.datetime(2017, 1, 1)
        self.rows = [(start + dt.timedelta(hours=i), 10 if i < 24 else 11.2, 1.2, 1.2)
                     for i in range(31 * 24)]
        self.rows.append((dt.datetime(2017, 1, 31, 23, 59), 11.2, 0, 0))

    def test_counter_spike_and_timezone(self):
        self.rows[20] = (self.rows[20][0], 9999, 9989, 9989)
        lines = ['%s\t%s\t%s\t%s\n' % (stamp-dt.timedelta(hours=2), r, d, h)
                 for stamp,r,d,h in self.rows]
        self.assertEqual(list(monthly(lines)), [('2017-01', 1.2, 'accepted')])

    def test_reject_unreliable_months(self):
        for rows, reason in [
                (self.rows[1:], 'boundary'),
                (self.rows[:-1], 'boundary'),
                (self.rows[:10] + self.rows[200:], 'outage'),
                ([(t, r, None, 0) for t,r,d,h in self.rows], 'unconfirmed gauge'),
                ([(t, 0 if 3 <= t.day <= 4 else r, d, h) for t,r,d,h in self.rows], 'counter decrease'),
                (self.rows[:-1] + [(self.rows[-1][0], 777, 1, 1)], 'unstable boundary')]:
            self.assertEqual(reconstruct('2017-01', rows), (None, reason))


if __name__ == '__main__':
    unittest.main()
