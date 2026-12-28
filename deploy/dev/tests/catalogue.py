"""Check the public catalogue, structured data and API contract from the checkout root."""
import json
import re
import subprocess
from pathlib import Path

api = Path('public/api')
spec = json.loads((api / 'openapi.json').read_text())
assert "/analysis/" not in spec["paths"] and not (api / "analysis/index.php").exists()
schemas = spec['components']['schemas']
page = subprocess.check_output(['php', 'public/api/index.php'], text=True)
graph = json.loads(re.search(r'<script type="application/ld\+json">(.*?)</script>', page).group(1))
assert graph['@context'] == 'https://schema.org'
datasets = graph['@graph']
assert len(datasets) == len({d['@id'] for d in datasets}) == 12

source = """require 'app/stations.php'; require 'app/validation.php';
echo json_encode([station_catalogue(),array_keys(ARCHIVES)]);"""
catalogue, archives = json.loads(subprocess.check_output(['php', '-r', source]))
stations = {s['id']: s for s in catalogue}
assert len(catalogue) == 9 and set(stations) == {'sb', 'mm', 'ee', 'dc', 'mr', 'rm', 'elsenburg', 'lcao', 'tnk'}
assert set(stations) == set(schemas['Station']['properties']['id']['enum'])
assert set(archives) == {s['archive'] for s in catalogue if 'archive' in s}
assert set(archives) == set(schemas['Station']['properties']['archive']['enum'])
assert set(stations['sb']['fields']) == set(schemas['Observation']['properties'])
assert 'uncertain' in stations['rm']['quality']
assert stations['dc']['source_timezone'] == 'UTC'
assert [p['cadence'] for p in stations['elsenburg']['series']] == ['daily', 'daily', 'monthly', 'daily']
assert all({'/api/history/', '/api/summary/'} <= set(s['access']) for s in catalogue)
for station in catalogue:
    key = station['id']
    assert f'id="{key}"' in page
    assert set(station) == ({'source_url'} if key == 'lcao' else set()) | set(schemas['Station']['required']) | ({'archive'} if '/download/' in station['access'] else set())
    series = [d for d in datasets if d['url'].endswith('#' + key)]
    assert len(series) == len(station['series'])
    for dataset, period in zip(series, station['series']):
        assert dataset['@type'] == 'Dataset'
        fields = station['fields'].copy()
        if 'source_url' in period:
            assert dataset['license'] == period['license'] == 'https://creativecommons.org/publicdomain/zero/1.0/'
            assert dataset['isBasedOn'] == period['source_url']
            fields = {'Rain_mm': fields['Rain_mm']}
        elif key == 'lcao':
            assert station['license'] is period['license'] is None and 'license' not in dataset
            assert dataset['isBasedOn'] == station['source_url']
            assert dataset['creator']['name'] == station['name']
        else:
            assert dataset['license'] == period['license'] == 'https://weather.sun.ac.za/docs/ODC_PDDL.pdf'
        assert dataset['temporalCoverage'] == period['start'] + '/' + (period['end'] or '..')
        assert station['quality'] in dataset['description']
        legacy = key == 'elsenburg' and 'source_url' not in period
        if legacy:
            del fields['Rain_mm']
        assert len(dataset.get('distribution', [])) == len(station['access']) - int(legacy)
        assert dataset['variableMeasured'] == [f['description'] for f in fields.values()]
download = subprocess.check_output(['php', 'public/download/index.php'], text=True)
assert set(re.findall(r"downloadFile\('([a-z0-9]+)'\)", download)) == set(archives)
assert download.count('data-label="Station"') == 10
assert download.count('id="ghcn"') == 1
assert stations['lcao']['source_url'] in download
assert stations['rm']['accuracy'] == 'Uncertain' and stations['dc']['accuracy'] == 'Low'
assert [p['origin']['provider'] for p in stations['elsenburg']['series']] == [
    'NOAA GHCN-Daily', 'NOAA GHCN-Daily', 'Elsenburg', 'Elsenburg']
registry = json.loads(Path('app/station-registry.json').read_text())
for key, row in registry.items():
    assert set(row) == {'name', 'code', 'location', 'instrument', 'accuracy'}
    assert stations[key]['code'] == row['code']
    assert stations[key]['location'] == row['location']
print('Station catalogue and dataset checks passed.')
