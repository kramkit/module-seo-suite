define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    function csv(text, columns) {
        var i, ch, quoted = false, cell = '', cells = [], rows = [];
        text = text.replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n') + '\n';
        for (i = 0; i < text.length; i++) {
            ch = text[i];
            if (quoted && ch === '"' && text[i + 1] === '"') {
                cell += ch;
                i++;
            } else if (ch === '"') {
                if (!quoted && cell || quoted && !/[,\n]/.test(text[i + 1])) {
                    throw new Error();
                }
                quoted = !quoted;
            } else if (ch === '\n' && quoted || ch === '|') {
                throw new Error();
            } else if (!quoted && (ch === ',' || ch === '\n')) {
                cells.push(cell.replace(/^'(?=['=+@-])/, '').trim());
                cell = '';
                if (ch === '\n') {
                    if (cells.length !== 1 || cells[0]) {
                        if (cells.length !== columns.length) {
                            throw new Error();
                        }
                        rows.push(cells);
                    }
                    cells = [];
                }
            } else {
                cell += ch;
            }
        }
        if (quoted || !rows.length || rows.shift().join(',') !== columns.join(',') || rows.length > 250) {
            throw new Error();
        }
        return rows;
    }

    return function (config, root) {
        var names = {
                source: $t('Source'), target: $t('Target'), status: $t('Redirect code'), phrase: $t('Phrase'),
                priority: $t('Rule weight'), from: $t('From'), until: $t('Until'), enabled: $t('Enabled'),
                scope: $t('Scope'), limit: $t('Limit'), title: $t('Link title'), window: $t('Window'), exclude: $t('Skip on')
            },
            field = document.getElementById(config.field), cols = config.columns,
            box = $('<div>').appendTo(root), actions = $('<div>').appendTo(box),
            scroller = $('<div>').css({overflow: 'auto', maxHeight: '38rem'}).appendTo(box),
            table = $('<table class="data-grid">').appendTo(scroller), head = $('<tr>').appendTo($('<thead>').appendTo(table)),
            body = $('<tbody>').appendTo(table), notice = $('<p role="status">').appendTo(box),
            file = $('<input type="file" accept=".csv,text/csv">').hide().appendTo(root);
        if (!field || !cols.length) {
            return;
        }
        function button(label, callback) {
            $('<button type="button" class="action-default">').text(label).on('click', callback).appendTo(actions);
        }
        function sync() {
            var lines = [];
            body.children().each(function () {
                var values = $(this).find('input[type=text]').map(function () {
                    return this.value.trim();
                }).get();
                if (values.some(Boolean)) {
                    lines.push(values.join(' | '));
                }
            });
            field.value = lines.join('\n');
            $(field).trigger('input');
        }
        function add(values) {
            var row = $('<tr>').appendTo(body);
            $('<input type="checkbox">').attr('aria-label', $t('Select rule')).appendTo($('<td>').appendTo(row));
            cols.forEach(function (name, i) {
                $('<input type="text" class="admin__control-text">').attr('aria-label', names[name] || name)
                    .css('min-width', i < 2 ? '19rem' : '10rem').val(values[i] || '')
                    .on('input', sync).appendTo($('<td>').appendTo(row));
            });
        }
        function disabled() {
            $(root).find('button, input').prop('disabled', field.disabled);
        }
        function render() {
            body.empty();
            field.value.split(/\r?\n/).filter(function (line) {
                return line.trim();
            }).forEach(function (line) {
                add(line.split('|').map(function (cell) { return cell.trim(); }));
            });
            disabled();
        }
        function selected() {
            return body.find('input:checked').closest('tr');
        }
        $('<input type="checkbox">').attr('aria-label', $t('Select all')).on('change', function () {
            body.find(':checkbox').prop('checked', this.checked);
        }).appendTo($('<th class="data-grid-th">').appendTo(head));
        cols.forEach(function (column) {
            $('<th class="data-grid-th">').text(names[column] || column).appendTo(head);
        });
        button($t('Add rule'), function () {
            add([]);
            body.find('input[type=text]').eq(-cols.length).trigger('focus');
        });
        button($t('Remove selected'), function () {
            selected().remove();
            sync();
        });
        if (cols.indexOf('enabled') !== -1) {
            [$t('Disable selected'), $t('Enable selected')].forEach(function (label, state) {
                button(label, function () {
                    selected().find('td:last-child input').val(String(state));
                    sync();
                });
            });
        }
        button($t('Export CSV'), function () {
            var lines = [cols.join(',')], link = document.createElement('a');
            field.value.split(/\r?\n/).filter(Boolean).forEach(function (line) {
                lines.push(line.split('|').map(function (cell) {
                    return '"' + cell.trim().replace(/^(?=['=+@-])/, "'").replace(/"/g, '""') + '"';
                }).join(','));
            });
            link.href = URL.createObjectURL(new Blob([lines.join('\r\n')], {type: 'text/csv;charset=utf-8'}));
            link.download = config.type + '.csv';
            link.click();
            setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
        });
        button($t('Load CSV for review'), function () { file.trigger('click'); });
        file.on('change', async function () {
            var data = this.files[0], previous = field.value, rows;
            this.value = '';
            try {
                if (!data || data.size > 524288) {
                    throw new Error();
                }
                rows = csv(await data.text(), cols);
                if (field.disabled || field.value !== previous) {
                    throw new Error();
                }
                body.empty();
                rows.forEach(add);
                sync();
                notice.text($t('Review imported rows before saving configuration.'));
            } catch (error) {
                notice.text($t('Check the CSV header, row lengths and file size.'));
            }
        });
        $(field).on('change', render);
        new MutationObserver(disabled).observe(field, {attributes: true, attributeFilter: ['disabled']});
        render();
    };
});
