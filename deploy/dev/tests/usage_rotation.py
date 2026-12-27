"""Exercise the weekday rollover and upgrade from the original MCP format."""
import datetime
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import time

root = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(root / 'services'))
from usage import report

with tempfile.TemporaryDirectory() as tmp:
    site = Path(tmp)
    cache = site / 'var/cache'
    cache.mkdir(parents=True)
    (site / 'public').mkdir()
    (site / 'app').mkdir()
    for module in ['metrics.php', 'paths.php']:
        shutil.copy(root / 'app' / module, site / 'app')
    today = datetime.date(*time.gmtime()[:3])
    slot = today.strftime('%w')
    legacy = dict(calls=3, errors=1, total_ms=90)
    current = cache / ('mcp-metrics-' + slot + '.json')
    current.write_text(json.dumps(dict(utc=today.isoformat(), tools=legacy)))
    previous = today - datetime.timedelta(days=1)
    (cache / ('mcp-metrics-' + previous.strftime('%w') + '.json')).write_text(
        json.dumps(dict(utc=previous.isoformat(), tools=legacy)))
    stale = today - datetime.timedelta(days=7)
    (cache / ('api-metrics-' + slot + '.json')).write_text(json.dumps(dict(utc=stale.isoformat(), old=legacy)))
    assert not report(cache, today, 7, ['api'])
    subprocess.run(['php', '-r', """
        require 'app/metrics.php';
        umask(0077);
        record_metrics('mcp', 'tools', null, 'success', 20, 'disabled');
        record_metrics('api', 'history', 'sb', 'success', 10, 'queued');
        record_metrics('api', 'history', 'rm', 'rate_limited', 30, 'dropped');
    """], cwd=site, check=True)
    row, = report(cache, today, 7, ['mcp'])
    assert row['calls'] == 7 and row['legacy'] == 6 and row['errors'] == 2
    assert row['mean_ms'] == 28.57 and row['max_ms'] is None
    assert len(report(cache, today, 7, ['mcp'], daily=True)) == 2
    row, = report(cache, today, 1, ['api'])
    assert row['calls'] == 2 and row['mean_ms'] == 20 and row['max_ms'] == 30
    assert row['errors'] == row['rate_limited'] == row['dropped'] == row['queued'] == 1
    assert len(report(cache, today, 7, ['api'], by_station=True)) == 2
    assert not list(cache.glob('*.tmp'))
    assert current.stat().st_mode & 0o077 == 0
print('Private counter rotation, legacy MCP compatibility and weighted latency checks passed.')
