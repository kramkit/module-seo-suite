define([], function () {
    'use strict';

    return function (config, panel) {
        var changed = false,
            timer,
            meter = panel.querySelector('progress');

        function stop() {
            changed = true;
            window.clearTimeout(timer);
        }

        function schedule() {
            if (!changed && panel.isConnected) {
                timer = window.setTimeout(refresh, 5000);
            }
        }

        function refresh() {
            if (document.visibilityState !== 'visible') {
                schedule();
                return;
            }
            window.fetch(panel.dataset.url, {credentials: 'same-origin', cache: 'no-store'})
                .then(function (response) {
                    if (!response.ok || response.redirected) {
                        stop();
                        return null;
                    }
                    return response.json();
                })
                .then(function (data) {
                    if (!data || changed || !data.status) {
                        return;
                    }
                    if (data.status !== panel.dataset.status) {
                        stop();
                        window.location.reload();
                        return;
                    }
                    panel.querySelector('[data-role="processed"]').textContent = data.label;
                    panel.querySelector('[data-role="counts"]').textContent = data.counts;
                    if (meter && data.total > 0) {
                        meter.max = data.total;
                        meter.value = Math.min(data.checked, data.total);
                    }
                })
                .then(schedule, schedule);
        }

        ['input', 'change', 'submit'].forEach(function (event) {
            document.addEventListener(event, stop, {once: true});
        });
        schedule();
    };
});
