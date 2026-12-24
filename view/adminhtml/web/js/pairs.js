define([], function () {
    'use strict';

    return function (config, root) {
        var source = root.querySelector('textarea'),
            entries = root.querySelector('[data-items]'),
            add = root.querySelector('[data-add]'),
            template = root.querySelector('template'),
            lines = source.value.trim().split(/\r?\n/).filter(Boolean);

        if (!template.content || lines.some(function (line) {
            return !/^[1-9]\d*:[1-9]\d*:\d+:[01]$/.test(line);
        })) {
            return;
        }

        function refresh() {
            source.value = Array.from(entries.children).map(function (row) {
                var values = [];
                row.querySelectorAll('input[list]').forEach(function (input) {
                    var option = input.list && Array.from(input.list.options).find(function (item) {
                        return item.value === input.value;
                    });
                    input.nextElementSibling.textContent = option ? option.label : '';
                    values.push(input.value);
                });
                values.push(row.querySelector('[data-order]').value, row.querySelector('[data-active]').checked ? 1 : 0);
                return values.join(':');
            }).join('\n');
        }

        function append(values) {
            var row = template.content.firstElementChild.cloneNode(true);
            row.querySelector('[data-question]').value = values[0];
            row.querySelector('[data-answer]').value = values[1];
            row.querySelector('[data-order]').value = values[2];
            row.querySelector('[data-active]').checked = values[3] === '1';
            row.querySelector('[data-remove]').addEventListener('click', function () {
                row.remove();
                refresh();
                add.focus();
            });
            entries.appendChild(row);
            return row;
        }

        lines.forEach(function (line) {
            append(line.split(':'));
        });
        add.addEventListener('click', function () {
            append(['', '', '0', '1']).querySelector('[data-question]').focus();
            refresh();
        });
        entries.addEventListener('input', refresh);
        entries.addEventListener('change', refresh);
        source.form.addEventListener('submit', refresh, true);
        refresh();
        source.hidden = true;
        root.querySelector('[data-notation]').hidden = true;
        add.hidden = false;
    };
});
