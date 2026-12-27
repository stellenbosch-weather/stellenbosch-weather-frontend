const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const root = path.resolve(__dirname, '../../../public');
const moment = require(path.join(root, 'libraries/moment.2.30.1.min.js'));

function load(page) {
    const ctx = vm.createContext({
        moment,
        window: { setInterval() {} },
        document: { getElementById: () => ({ addEventListener() {} }) },
        bootstrap: { Modal: function () {} },
        jQuery: () => ({ ready() {} })
    });
    for (const script of ['station-time.js', page]) {
        vm.runInContext(fs.readFileSync(path.join(root, script), 'utf8'), ctx);
    }
    return ctx;
}

const home = load('index.js');
const forecast = load('forecasts/index.js');
for (const zone of ['Africa/Johannesburg', 'Asia/Tokyo', 'America/New_York', 'Asia/Kolkata']) {
    process.env.TZ = zone;
    const now = moment('2026-12-27T15:15:00Z');
    assert.equal(home.isWeatherStationOffline('2026-12-27 17:14:00', now), false, zone);
    assert.equal(home.isWeatherStationOffline('2026-12-27 16:14:00', now), true, zone);
    assert.equal(home.readingTime('2026-12-27 17:14:00').toISOString(), '2026-12-27T15:14:00.000Z');
    assert.equal(forecast.formatTime('2026-12-31T22:00:00Z'), '01/01 00:00', zone);
}
const data = { next_6_hours: { details: { precipitation_amount: 2.9 } } };
assert.equal(forecast.precipitation(data), '2.9 mm / 6 h');
data.next_1_hours = { details: { precipitation_amount: 0 } };
assert.equal(forecast.precipitation(data), '0.0 mm / 1 h');
assert.equal(forecast.precipitation({}), '—');
assert.equal(home.measurement('31.34'), '31.3');
assert.equal(home.measurement(null), '—');
console.log('Station time, freshness, precision and forecast intervals passed.');
