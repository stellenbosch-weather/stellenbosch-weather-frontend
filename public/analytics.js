'use strict';

(() => {
    const property = 'G-4DYH19E386';
    window.dataLayer = window.dataLayer || [];
    function gtag() { window.dataLayer.push(arguments); }
    window.gtag = gtag;
    gtag('js', new Date());
    gtag('config', property, {
        page_location: location.origin + location.pathname,
        page_referrer: document.referrer ? new URL(document.referrer).origin : ''
    });
    const tag = document.createElement('script');
    tag.async = true;
    tag.src = 'https://www.googletagmanager.com/gtag/js?id=' + property;
    document.head.appendChild(tag);

    // Pass only catalogue identifiers and fixed categories to GA, never a form or URL.
    function track(event, params = {}) {
        gtag('event', event, {access_channel: 'web', ...params});
    }

    function range(start, end) {
        const days = (Date.parse(end) - Date.parse(start)) / 86400000 + 1;
        if (days <= 1) return 'day';
        if (days <= 7) return 'week';
        if (days <= 31) return 'month';
        if (days <= 366) return 'year';
        return 'multi_year';
    }

    window.weatherAnalytics = {
        graph(measurement, source) {
            track('weather_graph_view', {station_id: 'sb', measurement, graph_source: source, history_range: 'day'});
        },
        analysis({station, field, metric, periods}, format) {
            const params = {
                station_id: station.id, measurement: field, analysis_type: metric,
                history_range: range(periods[0].start, periods[0].end)
            };
            if (format) {
                track('weather_export', {...params, export_format: format});
                return;
            }
            track('weather_analysis', params);
            if (periods.length === 2) track('weather_comparison', params);
        },
        download(station, start, end) {
            track('weather_download', {
                station_id: station === 'sb20102020' ? 'sb' : station,
                export_format: 'zip', history_range: start ? range(start, end) : 'archive'
            });
        }
    };

    const setup = document.querySelector('#mcp h2');
    if (setup) {
        track('api_docs_view');
        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver(entries => {
                if (entries.some(entry => entry.isIntersecting)) {
                    observer.disconnect();
                    track('mcp_setup_view');
                }
            });
            observer.observe(setup);
        }
    }
})();
