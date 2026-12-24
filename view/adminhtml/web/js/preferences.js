define([], function () {
    'use strict';

    return function (options, root) {
        var search = root.querySelector('input'),
            results = root.querySelector('#kk-matches'),
            empty = root.querySelector('[data-empty]'),
            tabs = Array.from(root.querySelectorAll('[data-groups]')),
            groups = [],
            fields = [];

        function fold(text) {
            return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        }

        document.querySelectorAll('fieldset[id^="kramkit_seo_"]').forEach(function (set) {
            var wrap = set.closest('.section-config'),
                header = document.getElementById(set.id + '-head'),
                name = set.id.slice('kramkit_seo_'.length);
            if (!wrap || !header) {
                return;
            }
            groups.push({key: name, wrap: wrap});
            set.querySelectorAll('tr[id^="row_kramkit_seo_"]').forEach(function (row) {
                var caption = row.querySelector('td.label label'),
                    help = row.querySelector('.note'),
                    label;
                if (!caption) {
                    return;
                }
                label = header.textContent.trim() + '  /  ' + caption.textContent.trim();
                fields.push({
                    label: label, row: row, set: set, header: header, wrap: wrap,
                    caption: fold(caption.textContent),
                    text: fold([label, row.id.slice(4), help ? help.textContent : ''].join(' '))
                });
            });
        });
        if (!fields.length) {
            return;
        }
        function show(tab) {
            var selected = tab.dataset.groups.split(' ');
            tabs.forEach(function (button) {
                button.setAttribute('aria-pressed', String(button === tab));
            });
            groups.forEach(function (group) {
                group.wrap.classList.toggle('kk-away', selected[0] !== '*' && !selected.includes(group.key));
            });
        }
        function reset() {
            search.value = '';
            results.replaceChildren();
            empty.hidden = true;
        }
        function reveal(field) {
            show(tabs.find(function (tab) {
                return tab.dataset.groups.split(' ').includes(field.set.id.slice('kramkit_seo_'.length));
            }) || tabs[tabs.length - 1]);
            if (field.header.getAttribute('aria-expanded') === 'false' ||
                !field.set.getClientRects().length) {
                field.header.click();
            }
            window.setTimeout(function () {
                var target = field.row.getClientRects().length ? field.row : field.header;
                target.setAttribute('tabindex', '-1');
                target.focus({preventScroll: true});
                target.scrollIntoView({block: 'center'});
            }, 260);
        }
        tabs.forEach(function (tab) {
            tab.hidden = !groups.some(function (group) {
                return tab.dataset.groups === '*' || tab.dataset.groups.split(' ').includes(group.key);
            });
            tab.addEventListener('click', function () {
                reset();
                show(tab);
            });
        });
        root.querySelector('[data-clear]').addEventListener('click', function () {
            reset();
            search.focus();
        });
        search.addEventListener('input', function () {
            var value = fold(search.value),
                terms = value.split(/\s+/);
            results.replaceChildren();
            if (value) {
                fields.filter(function (field) {
                    return terms.every(function (term) {
                        return field.text.includes(term);
                    });
                }).sort(function (a, b) {
                    return Number(b.caption.includes(value)) - Number(a.caption.includes(value));
                }).forEach(function (field) {
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = field.label;
                    // Keep focus in the search box until the choice is committed.
                    button.addEventListener('mousedown', function (event) {
                        event.preventDefault();
                    });
                    button.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        reveal(field);
                        reset();
                    });
                    results.appendChild(button);
                });
            }
            empty.hidden = !value || results.childElementCount > 0;
        });
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                reset();
            }
            if (event.key === 'Enter' && results.firstElementChild) {
                event.preventDefault();
                results.firstElementChild.click();
            }
        });
        root.hidden = false;
        show(location.hash ? tabs[tabs.length - 1] : tabs.find(function (tab) { return !tab.hidden; }));
        // Reveal all sections for native Magento validation, without changing any field values.
        var form = groups[0].wrap.closest('form');
        if (form) {
            function revealAll() {
                show(tabs[tabs.length - 1]);
            }
            form.addEventListener('invalid', revealAll, true);
            form.addEventListener('submit', revealAll, true);
            document.addEventListener('click', function (event) {
                if (event.target.closest('#save, .save.primary, [data-ui-id="page-actions-toolbar-save-button"]')) {
                    revealAll();
                }
            }, true);
        }
    };
});
