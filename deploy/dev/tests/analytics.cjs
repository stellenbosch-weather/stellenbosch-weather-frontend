const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const read = file => fs.readFileSync(path.resolve(__dirname, '../../../public', file), 'utf8');
for (const page of ['index.html', ...['graphs', 'forecasts', 'about', 'download', 'analysis']
    .map(name => name + '/index.html'), 'api/index.php']) {
    const html = read(page);
    assert.equal(html.split('src="/analytics.js"').length, 2, page);
    assert.doesNotMatch(html, /gtag\(/);
}

let visible, disconnected = false;
const window = {
    IntersectionObserver: class {
        constructor(callback) { visible = callback; }
        observe() {}
        disconnect() { disconnected = true; }
    }
};
const document = {
    referrer: 'https://example.org/private?contact=private',
    createElement: () => ({}),
    head: {appendChild(tag) {
        assert.equal(tag.src, 'https://www.googletagmanager.com/gtag/js?id=G-4DYH19E386');
    }},
    querySelector: selector => selector === '#mcp h2'
};
const location = new URL('https://weather.sun.ac.za/api/?contact=private#private');
vm.runInNewContext(read('analytics.js'), {window, document, URL, location, ...window});
const calls = window.dataLayer;
assert.equal(calls[1][0], 'config');
assert.equal(calls[1][2].page_location, 'https://weather.sun.ac.za/api/');
assert.equal(calls[1][2].page_referrer, 'https://example.org');
assert.equal(calls[2][1], 'api_docs_view');
visible([{isIntersecting: false}]);
assert.equal(calls.length, 3);
visible([{isIntersecting: true}]);
assert.equal(disconnected, true);
assert.equal(calls[3][1], 'mcp_setup_view');

const analytics = window.weatherAnalytics;
const period = {start: '2024-02-01', end: '2024-02-29'};
const report = {
    station: {id: 'rm', name: 'private'}, field: 'Rain_mm', metric: 'observed',
    periods: [period], method: 'private'
};
analytics.analysis(report);
assert.equal(calls.length, 5);
report.periods.push(period);
analytics.analysis(report);
analytics.analysis(report, 'csv');
analytics.analysis(report, 'json');
analytics.graph('RH', 'selection');
analytics.download('sb20102020');
analytics.download('sb', '2024-02-28', '2024-03-05');
assert.deepEqual(Array.from(calls.slice(4), call => call[1]), [
    'weather_analysis', 'weather_analysis', 'weather_comparison',
    'weather_export', 'weather_export', 'weather_graph_view', 'weather_download', 'weather_download'
]);
assert.equal(calls[6][2].history_range, 'month');
assert.equal(calls[7][2].export_format, 'csv');
assert.equal(calls[8][2].export_format, 'json');
assert.equal(calls[9][2].measurement, 'RH');
assert.equal(calls[10][2].station_id, 'sb');
assert.equal(calls[10][2].history_range, 'archive');
assert.equal(calls[11][2].history_range, 'week');
assert.ok(calls.slice(2).every(call => call[2].access_channel === 'web'));
assert.doesNotMatch(JSON.stringify(calls.slice(1)), /private|2024-/);
console.log('GA4 page configuration, visibility, event counts and parameter checks passed.');
