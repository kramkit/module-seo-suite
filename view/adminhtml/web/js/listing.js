define([], function () {
    'use strict';

    return function (config, root) {
        var grid = root.nextElementSibling,
            size = root.querySelector('[data-size]'),
            active;

        function select(trigger) {
            var row = trigger.closest('tr'),
                selected = trigger === active;
            if (active) {
                active.setAttribute('aria-expanded', 'false');
                active.closest('tr').classList.remove('kk-selected');
            }
            active = selected ? null : trigger;
            root.hidden = !active;
            if (active) {
                row.classList.add('kk-selected');
                active.setAttribute('aria-expanded', 'true');
                root.querySelector('[data-url]').textContent = row.dataset.path || row.dataset.kkItem;
                render(row);
                root.scrollIntoView({block: 'nearest'});
            }
        }

        function render(row) {
            root.querySelectorAll('[data-length]').forEach(function (counter) {
                var field = counter.dataset.length,
                    cell = row.querySelector('[data-meta="' + field + '"]'),
                    input = cell.querySelector('textarea'),
                    value = (input ? input.value : cell.textContent).trim().replace(/\s+/gu, ' '),
                    length = Array.from(value).length;
                root.querySelector('[data-copy="' + field + '"]').textContent =
                    value || (field === 'meta_title' ? row.dataset.kkItem : '—');
                counter.querySelector('strong').textContent = length;
                counter.classList.toggle('kk-outside', !length || length < Number(counter.dataset.low) ||
                    length > Number(counter.dataset.high));
            });
        }

        grid.querySelectorAll('[data-open-snippet]').forEach(function (trigger) {
            trigger.hidden = false;
            trigger.addEventListener('click', function () {
                select(trigger);
            });
        });
        grid.addEventListener('input', function (event) {
            var row = event.target.closest('tr[data-kk-item]');
            if (!row || !event.target.matches('textarea')) {
                return;
            }
            if (row.contains(active)) {
                render(row);
            }
            var changed = Array.from(row.querySelectorAll('textarea')).some(function (input) {
                return input.value !== input.defaultValue;
            });
            row.classList.toggle('kk-changed', changed);
        });
        size.addEventListener('click', function () {
            size.setAttribute('aria-pressed', String(root.classList.toggle('kk-mobile')));
        });
        root.querySelector('[data-dismiss]').addEventListener('click', function () {
            var previous = active;
            select(previous);
            previous.focus();
        });
    };
});
