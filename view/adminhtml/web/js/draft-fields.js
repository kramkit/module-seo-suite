define([], function () {
    'use strict';

    return function (config, form) {
        var entity = form.elements.namedItem('type'),
            fields = form.elements.namedItem('field'),
            summary = fields.querySelector('[value="short_description"]');

        function sync() {
            var disabled = entity.value !== 'product';
            if (disabled && summary.selected) {
                fields.value = 'description';
            }
            summary.hidden = summary.disabled = disabled;
        }

        entity.addEventListener('change', sync);
        window.addEventListener('pageshow', sync);
        sync();
    };
});
