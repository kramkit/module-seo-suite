(function () {
    'use strict';

    const marker = document.querySelector('[data-kramkit-seo-actions]');
    if (!marker || marker.dataset.ready === '1') {
        return;
    }

    const selector = marker.dataset.selector;
    const type = marker.dataset.type;
    const id = marker.dataset.entityId;
    const action = marker.dataset.action;
    if (!selector || !type || !id || !['click', 'view'].includes(action)) {
        return;
    }

    let targets;
    try {
        targets = document.querySelectorAll(selector);
    } catch {
        return;
    }
    if (!targets.length) {
        return;
    }
    marker.dataset.ready = '1';

    const consentGranted = () => window.kramkitAnalyticsConsent === true;
    const emit = (event) => {
        if (!consentGranted() || !Array.isArray(window.dataLayer)) {
            return false;
        }

        window.dataLayer.push({event, content_type: type, content_id: id});
        return true;
    };

    if (action === 'click') {
        document.addEventListener('click', (event) => {
            if (event.isTrusted && event.target instanceof Element && event.target.closest(selector)) {
                emit('select_content');
            }
        }, {passive: true});
        return;
    }

    if (!('IntersectionObserver' in window)) {
        return;
    }

    let observer = null;
    let emitted = false;
    const refresh = () => {
        if (observer) {
            observer.disconnect();
            observer = null;
        }
        if (emitted || !consentGranted()) {
            return;
        }

        observer = new IntersectionObserver((entries) => {
            if (!emitted && entries.some((entry) => entry.isIntersecting && entry.intersectionRatio >= 0.5)) {
                emitted = emit('kramkit_content_view');
                if (emitted) {
                    observer.disconnect();
                }
            }
        }, {threshold: 0.5});

        targets.forEach((target) => observer.observe(target));
    };

    window.addEventListener('kramkit:analytics-consent', refresh);
    refresh();
}());
