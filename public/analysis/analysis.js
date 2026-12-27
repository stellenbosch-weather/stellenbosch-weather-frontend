'use strict';

const form = document.querySelector('#analysis');
const controls = form.elements;
const statusLine = document.querySelector('#status');
const compare = document.querySelector('#compare');
const second = document.querySelector('#second');
const result = document.querySelector('#result');
const button = form.querySelector('button');
const quality = document.querySelector('#quality');
let stations;
let pending;

function selectedStation() {
    return stations.find(station => station.id === controls.station.value);
}

function configureStation() {
    const station = selectedStation();
    controls.field.replaceChildren();
    for (const [key, field] of Object.entries(station.fields)) {
        if (field.statistics === 'availability') continue;
        const label = field.description + (field.unit ? ' (' + field.unit + ')' : '');
        controls.field.add(new Option(label, key));
    }
    const series = station.series;
    const coverage = series.map(s => s.start + ' to ' + (s.end || 'present') + ' · ' + s.cadence);
    document.querySelector('#coverage').textContent = coverage.join(' / ');
    quality.textContent = station.quality;
    quality.hidden = false;

    // Suggest the month before the last recorded date, using UTC arithmetic
    // on date labels so the browser's own timezone cannot change a boundary.
    const today = new Date(Date.now() + 7200000).toISOString().slice(0, 10);
    const end = series[series.length - 1].end || today;
    const [year, month] = end.split('-').map(Number);
    const day = (offset, n) => new Date(Date.UTC(year, month - 1 + offset, n)).toISOString().slice(0, 10);
    for (const input of form.querySelectorAll('input[type=date]')) {
        input.min = station.id === 'elsenburg' ? series[0].start.slice(0, 8) + '01' : series[0].start;
        input.max = end;
    }
    controls.start.value = day(-1, 1);
    controls.end.value = day(0, 0);
    controls.compare_start.value = day(-2, 1);
    controls.compare_end.value = day(-1, 0);
    configureField();
}

function configureField() {
    const key = controls.field.value;
    const stats = selectedStation().fields[key].statistics;
    controls.metric.replaceChildren(new Option(stats === 'sum' ? 'Recorded total' : 'Mean and extremes', 'observed'));
    if (key === 'AirTC_Avg') controls.metric.add(new Option('Growing degree days', 'growing_degree_days'));
    if (key === 'SunWM_Avg') controls.metric.add(new Option('Solar energy', 'solar_energy'));
    configureMetric();
}

function configureMetric() {
    const metric = controls.metric.value;
    controls.base_c.disabled = metric !== 'growing_degree_days';
    controls.base_c.parentElement.hidden = controls.base_c.disabled;
    document.querySelector('#method').textContent = {
        observed: 'Extremes use recorded samples for means and daily totals for sums. Ties use the earliest date.',
        growing_degree_days: 'Choose the base for your crop. Daily highs and lows come from minute averages. All minutes are required.',
        solar_energy: 'Total incident solar energy in kWh/m² from signed minute averages. All minutes are required.'
    }[metric];
}

function add(parent, tag, text) {
    const element = document.createElement(tag);
    element.textContent = text;
    parent.append(element);
    return element;
}

function display(data, url) {
    result.replaceChildren();
    const unit = data.unit || '(unit unverified)';
    const value = n => n === null ? 'Unavailable' : Number(n.toFixed(4)) + ' ' + unit;
    add(result, 'h2', data.station.name + ' · ' + controls.metric.selectedOptions[0].text);
    add(result, 'p', data.method);
    if (data.warning) add(result, 'p', data.warning).className = 'note';
    const cards = add(result, 'div', '');
    if (data.periods.length === 2) cards.className = 'grid';
    for (const period of data.periods) {
        const card = add(cards, 'article', '');
        add(card, 'h3', period.start + ' to ' + period.end);
        add(card, 'strong', value(period.value));
        for (const key of ['min', 'max']) {
            if (period[key] !== null) {
                add(card, 'p', (key === 'min' ? 'Low ' : 'High ') + value(period[key]) + ' on ' + period[key + '_date']);
            }
        }
        const coverage = period.coverage_percent === null ? 'Unknown coverage' : period.coverage_percent + '% coverage';
        add(card, 'p', coverage + ' · ' + period.valid + ' valid readings');
        if (period.first_incomplete_date) add(card, 'p', 'First incomplete period · ' + period.first_incomplete_date);
        if (period.duplicates) add(card, 'p', 'Duplicate timestamps prevent reliable totals and extremes.');
    }
    if (data.difference !== null) add(result, 'p', 'Second minus first · ' + value(data.difference));
    const links = add(result, 'nav', '');
    for (const [format, label] of [['csv', 'Download CSV'], ['json', 'Open JSON']]) {
        const link = add(links, 'a', label);
        link.href = format === 'csv' ? url + '&format=csv' : url;
        link.addEventListener('click', () => window.weatherAnalytics?.analysis(data, format));
    }
    result.hidden = false;
    window.weatherAnalytics?.analysis(data);
}

controls.station.addEventListener('change', configureStation);
controls.field.addEventListener('change', configureField);
controls.metric.addEventListener('change', configureMetric);
compare.addEventListener('change', () => { second.hidden = second.disabled = !compare.checked; });
form.addEventListener('input', () => {
    if (pending) pending.abort();
    result.hidden = true;
    statusLine.textContent = '';
});
form.addEventListener('submit', async event => {
    event.preventDefault();
    const url = '/api/analysis/?' + new URLSearchParams(new FormData(form));
    pending = new AbortController();
    button.disabled = true;
    result.hidden = true;
    statusLine.textContent = 'Reading observations…';
    try {
        const response = await fetch(url, {signal: pending.signal});
        const data = await response.json();
        if (!response.ok) {
            statusLine.textContent = data.error;
            return;
        }
        display(data, url);
        statusLine.textContent = 'Results ready.';
    } catch (error) {
        if (error.name !== 'AbortError') statusLine.textContent = 'Could not load observations. Please retry.';
    } finally {
        button.disabled = false;
        pending = null;
    }
});

fetch('/api/stations/').then(response => response.json()).then(data => {
    stations = data;
    for (const station of stations) controls.station.add(new Option(station.name, station.id));
    configureStation();
    form.hidden = false;
}).catch(() => { statusLine.textContent = 'Could not load the station catalogue. Please reload.'; });
