import fcntl
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

here = Path(__file__).resolve()
sys.path[:0] = [str(here.parents[1]), str(here.parents[2])]
import html_import
import monitor
from cleanup import cleanup


class Operations(unittest.TestCase):
    def test_retries(self):
        with patch.object(html_import.urllib2, 'urlopen', side_effect=IOError), \
                patch('html_import.time.sleep') as sleep:
            with self.assertRaises(IOError):
                html_import.fetch('unused', False)
            self.assertEqual([x.args[0] for x in sleep.call_args_list], [1, 2])

    def test_status_and_lock(self):
        with tempfile.TemporaryDirectory() as tmp:
            run = Path(tmp) / 'var/run'
            run.mkdir(parents=True)
            (Path(tmp) / 'var/log').mkdir()
            script = str(Path(tmp) / 'services/sonbesie/TMinHTML.py')
            with patch('html_import.collect', side_effect=IOError) as collect:
                with (run / 'TMin.lock').open('a') as lock:
                    fcntl.flock(lock, fcntl.LOCK_EX)
                    html_import.run(script, 'TMin')
                    collect.assert_not_called()
                with self.assertRaises(IOError):
                    html_import.run(script, 'TMin')
            self.assertEqual(json.loads((run / 'TMin.json').read_text())['failures'], 1)
            with patch('html_import.collect', return_value=(4, 2, '2026-01-01 02:00:00')):
                html_import.run(script, 'TMin')
            state = json.loads((run / 'TMin.json').read_text())
            self.assertEqual((state['inserted'], state['failures']), (2, 0))
            for age, expected in [(0, 0), (300, 1), (900, 2)]:
                self.assertEqual(monitor.check(str(run.parent), 1767225600 + age)['TMin'], expected)

    def test_cleanup_only_expired_workspaces(self):
        with tempfile.TemporaryDirectory() as root:
            tmp = Path(root) / 'tmp'
            expired = tmp / ('weather-' + 'a'*32)
            expired.mkdir(parents=True)
            new = tmp / ('weather-' + 'b'*32)
            new.mkdir()
            link = tmp / ('weather-' + 'c'*32)
            link.symlink_to(new)
            os.utime(expired, (1, 1))
            with patch('builtins.print'):
                cleanup(root)
                self.assertTrue(expired.exists())
                cleanup(root, apply=True)
            self.assertEqual(set(tmp.iterdir()), {new, link})
