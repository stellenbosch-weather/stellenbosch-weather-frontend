/* global moment */
// SAST is UTC+2 year-round. Forecasts include an offset, station readings do not.
function stationTime(instant) {
    return moment(instant).utcOffset(120);
}

function readingTime(timestamp) {
    return moment.parseZone(timestamp + '+02:00', 'YYYY-MM-DD HH:mm:ssZ', true);
}

function stationTooltip(items) {
    return items.length ? stationTime(items[0].parsed.x).format('ddd DD/MM HH:mm [SAST]') : '';
}
