define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    var fields = {
            title: $t('Search result title'), description: $t('Description'), h1: $t('Heading'),
            keywords: $t('Meta keywords'), robots: $t('Meta Robots'), canonical: $t('Canonical URL'),
            product_schema: $t('Product JSON-LD'), cms_block: $t('CMS block')
        },
        reasons = {
            filled: $t('Existing text kept'), empty: $t('Template returned no text'),
            override: $t('Page override takes priority'), suppressed: $t('Canonical link suppressed')
        },
        notices = {
            overlap: $t('Overlapping rules'), blocked: $t('Rule skipped'), noindex: $t('New NOINDEX'),
            canonical: $t('Canonical URL changed'), duplicate: $t('Duplicate title'),
            duplicate_description: $t('Duplicate description'), duplicate_h1: $t('Duplicate heading')
        },
        duplicateFields = ['title', 'description', 'h1'],
        pageTypes = {
            product: $t('Product page'), category: $t('Category'), cms: $t('CMS Page')
        };

    function node(tag, text, css) {
        var item = document.createElement(tag);

        item.textContent = text || '';
        if (css) {
            item.className = css;
        }
        return item;
    }

    function button(label, click) {
        var item = node('button', label, 'action-secondary');

        item.type = 'button';
        item.addEventListener('click', click);
        return item;
    }

    function select(items) {
        var list = node('select', '', 'admin__control-select');

        items.forEach(function (item) {
            var option = node('option', item.name);
            option.value = item.id;
            list.appendChild(option);
        });
        return list;
    }

    function label(text, control) {
        var wrapper = node('label', text);
        wrapper.appendChild(control);
        return wrapper;
    }

    function memberLink(member, preview) {
        var values = [pageTypes[member.type], member.id, member.path],
            link = $t('Preview %1 #%2 · %3').replace(/%([123])/g, function (placeholder, number) {
                return values[number - 1];
            });

        return button(link, function () {
            preview(member);
        });
    }

    function show(row, source, openMembers, preview) {
        var card = node('details', '', 'kk-impact-card'),
            summary = node('summary', '#' + row.id + ' · ' + row.path),
            changed = row.changes.length;

        summary.appendChild(node('span', changed ? $t('%1 changes').replace('%1', changed) : $t('Unchanged')));
        row.warnings.filter(function (flag) {
            return Object.prototype.hasOwnProperty.call(notices, flag);
        }).forEach(function (flag) {
            summary.appendChild(node('span', notices[flag], 'kk-impact-note'));
        });
        card.appendChild(summary);
        Object.keys(fields).forEach(function (key) {
            var positions = row.claims[key] || [], box, heading, old, proposed, reason;

            if (!positions.length && !row.changes.includes(key)) {
                return;
            }
            box = node('div', '', 'kk-impact-field');
            heading = node('strong', fields[key]);
            positions.forEach(function (position, index) {
                var target = button('#' + position, function () {
                    var rule = source.closest('td').querySelectorAll('details.kk-rule')[position - 1];

                    if (rule) {
                        rule.open = true;
                        rule.querySelector('summary').focus();
                        rule.scrollIntoView({block: 'center'});
                    }
                });
                target.title = $t('Open rule %1').replace('%1', position);
                target.setAttribute('aria-label', target.title);
                if (index === 0 && !row.blocked[key]) {
                    target.classList.add('kk-winner');
                }
                heading.appendChild(target);
            });
            box.appendChild(heading);
            reason = reasons[row.blocked[key]];
            if (reason) {
                box.appendChild(node('small', reason));
            }
            old = node('p', row.before[key] || '—');
            old.prepend(node('small', $t('Current Value')));
            box.appendChild(old);
            if (row.changes.includes(key)) {
                proposed = node('p', row.after[key] || '—', 'kk-proposed');
                proposed.prepend(node('small', $t('Proposed Value')));
                box.appendChild(proposed);
            }
            card.appendChild(box);
        });
        if (card.children.length === 1) {
            card.appendChild(node('p', $t('No matching metadata rules.')));
        }
        duplicateFields.forEach(function (field) {
            var match = row.matches && row.matches[field], box, members;

            if (!match) {
                return;
            }
            box = node('div', '', 'kk-impact-match');
            box.append(node('strong', fields[field]), node('p', $t('%1 pages share this value').replace('%1', match.count)));
            members = node('ul', '', 'kk-impact-duplicates-list');
            match.peers.forEach(function (peer) {
                var item = node('li');

                item.appendChild(memberLink(peer, preview));
                members.appendChild(item);
            });
            box.append(members, button($t('View matching pages'), function () {
                openMembers(field, {group: match.group, value: row.after[field]}, 0, []);
            }));
            card.appendChild(box);
        });
        return card;
    }

    function csvCell(value) {
        var text = String(value == null ? '' : value);

        if (/^[\t\r\n]|^[\s\u0000-\u001f]*[=+\-@＝＋－＠]/u.test(text)) {
            text = "'" + text;
        }
        return '"' + text.replace(/"/g, '""') + '"';
    }

    function download(rows, store, type) {
        var lines = [['store_id', 'page_type', 'id', 'path', 'field', 'saved', 'draft', 'rule_order', 'blocked',
                'warnings', 'duplicate_page_count', 'duplicate_group']],
            file;

        rows.forEach(function (row) {
            Object.keys(row.after).forEach(function (field) {
                var match = row.matches && row.matches[field];

                lines.push([store, type, row.id, row.path, field, row.before[field], row.after[field],
                    (row.claims[field] || []).join(' '), row.blocked[field], row.warnings.join(' '),
                    match && match.count, match && match.group]);
            });
        });
        file = new Blob(['\uFEFF' + lines.map(function (line) {
            return line.map(csvCell).join(',');
        }).join('\r\n')], {type: 'text/csv;charset=utf-8'});
        saveFile(file, 'rule-preview-' + store + '-' + type + '.csv');
    }

    function saveFile(file, filename) {
        var link = node('a'), url = URL.createObjectURL(file);

        link.download = filename;
        link.href = url;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }

    return function (config, root) {
        var source = document.getElementById(config.field),
            panel = node('details', '', 'kk-impact'),
            controls = node('div', '', 'kk-impact-controls'),
            store = select(config.stores),
            kind = select(Object.keys(pageTypes).map(function (type) { return {id: type, name: pageTypes[type]}; })),
            ids = node('input', '', 'admin__control-text'),
            run = button($t('Compare rules'), compare),
            cancel = button($t('Cancel scan'), function () {
                reset();
                feedback.textContent = $t('Catalog scan canceled.');
                run.focus();
            }),
            feedback = node('p'), results = node('div'),
            catalog = node('section', '', 'kk-impact-catalog'), drilldown = node('section', '', 'kk-impact-drilldown'),
            preview = node('section', '', 'kk-impact-preview'),
            error = $t('Could not compare rules. Check the store configuration and try again.'),
            job, pending;

        if (!source) {
            return;
        }

        function busy(active) {
            run.disabled = active;
            cancel.hidden = !active || !job || job.done;
            if (active) {
                results.setAttribute('aria-busy', 'true');
            } else {
                results.removeAttribute('aria-busy');
            }
        }

        function stopRequest() {
            var previous = pending;

            pending = null;
            // Let start return its token so a canceled scan can be released by the server.
            if (previous && previous.phase !== 'start') {
                previous.xhr.abort();
            }
        }

        function send(data) {
            return $.ajax({url: config.url, type: 'POST', dataType: 'json', data: data});
        }

        function stopJob(previous, token) {
            if (token) {
                send($.extend({}, previous.params, {phase: 'cancel', token: token}));
            }
        }

        function reset() {
            var previous = job;

            stopRequest();
            job = null;
            busy(false);
            if (previous) {
                stopJob(previous, previous.token);
            }
            [catalog, drilldown, preview].forEach(function (section) { section.replaceChildren(); });
            feedback.textContent = '';
        }

        function selectionChanged() {
            if (job && !job.done) {
                return;
            }
            if (pending && pending.phase === 'page') {
                stopRequest();
                busy(false);
            }
            preview.replaceChildren();
            if (!pending) {
                feedback.textContent = '';
            }
        }

        function reject(current, data) {
            if (!current.done || (data && data.expired)) {
                reset();
            }
            feedback.textContent = data && data.message || error;
            busy(false);
        }

        function request(phase, params, receive) {
            var current = job, active = {phase: phase},
                data = $.extend({}, current.params, {phase: phase, token: current.token}, params);

            stopRequest();
            busy(true);
            pending = active;
            active.xhr = send(data).done(function (response) {
                if (active !== pending) {
                    if (phase === 'start' && response && response.success) {
                        stopJob(current, response.token);
                    }
                    return;
                }
                pending = null;
                if (current.params.rules !== source.value || current.params.store !== store.value) {
                    current.token = current.token || (response && response.token);
                    reset();
                    return;
                }
                if (!response || !response.success) {
                    reject(current, response);
                    return;
                }
                if (phase !== 'start' && phase !== 'step') {
                    busy(false);
                    feedback.textContent = '';
                }
                receive(response);
            }).fail(function () {
                if (active === pending) {
                    pending = null;
                    reject(current);
                }
            });
        }

        function compare() {
            if (pending) {
                return;
            }
            if (source.validity.customError) {
                feedback.textContent = source.validationMessage;
                return;
            }
            if (job && job.done && job.params.rules === source.value && job.params.store === store.value) {
                load(0, []);
                return;
            }
            reset();
            job = {
                params: {form_key: window.FORM_KEY, store: store.value, type: kind.value, ids: ids.value,
                    after: 0, rules: source.value, isAjax: 1},
                token: '', done: false
            };
            feedback.textContent = $t('Checking pages…');
            request('start', {}, scan);
        }

        function scan(data) {
            var message;

            job.token = data.token || job.token;
            job.done = data.done;
            if (!job.token) {
                reject(job);
                return;
            }
            if (job.done) {
                load(0, []);
                return;
            }
            message = $t('Scanning store view · %1 pages checked').replace('%1', data.checked);
            if (feedback.textContent !== message) {
                feedback.textContent = message;
            }
            request('step', {}, scan);
        }

        function title(text) {
            var heading = node('h3', text);

            heading.tabIndex = -1;
            return heading;
        }

        function navigation(label, cursor, history, next, loadPage) {
            var actions = node('nav', '', 'kk-impact-actions kk-impact-navigation');

            actions.setAttribute('aria-label', label);
            if (history.length) {
                actions.appendChild(button($t('Previous'), function () {
                    loadPage(history[history.length - 1], history.slice(0, -1));
                }));
            }
            if (next) {
                actions.appendChild(button($t('Next'), function () { loadPage(next, history.concat(cursor)); }));
            }
            return actions;
        }

        function exportCatalog() {
            var current = job, controller = new AbortController(), active = {phase: 'export', xhr: controller},
                data = $.extend({}, current.params, {phase: 'export', token: current.token});

            stopRequest();
            pending = active;
            busy(true);
            window.fetch(config.url, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                body: new URLSearchParams(data), headers: {'X-Requested-With': 'XMLHttpRequest'}
            }).then(function (response) {
                if (response.ok && /^text\/csv\b/i.test(response.headers.get('Content-Type') || '')) {
                    return response.blob();
                }
                return response.json().then(function (message) { throw message; });
            }).then(function (file) {
                if (active === pending) {
                    pending = null;
                    busy(false);
                    feedback.textContent = '';
                    saveFile(file, 'duplicate-pages-' + current.params.store + '.csv');
                }
            }).catch(function (failure) {
                if (active === pending) {
                    pending = null;
                    reject(current, failure && failure.success === false ? failure : null);
                }
            });
        }

        function renderCatalog(data) {
            var heading = title($t('Duplicate metadata in this store view')), columns = node('ul', '', 'kk-impact-totals');

            duplicateFields.forEach(function (field) {
                var totals = data.totals[field], item = node('li'),
                    counts = $t('%1 groups · %2 pages').replace('%1', totals.groups).replace('%2', totals.pages);

                if (totals.groups) {
                    item.appendChild(button(fields[field], function () { openGroups(field, 0, []); }));
                } else {
                    item.appendChild(node('strong', fields[field]));
                }
                item.appendChild(node('span', counts));
                columns.appendChild(item);
            });
            catalog.append(heading, node('p', $t('%1 visible pages scanned').replace('%1', data.checked)), columns);
            catalog.appendChild(button($t('Scan again'), function () {
                reset();
                compare();
            }));
            if (duplicateFields.some(function (field) { return data.totals[field].groups; })) {
                catalog.appendChild(button($t('Export all duplicates (CSV)'), exportCatalog));
                if (config.repairUrl) {
                    var link = node('a', $t('Review duplicates with saved rules'), 'action-secondary'),
                        target = new URL(config.repairUrl, window.location.href);

                    target.searchParams.set('store', job.params.store);
                    target.searchParams.set('repair', '1');
                    target.searchParams.set('source', 'effective');
                    link.href = target.href;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    catalog.appendChild(link);
                }
            }
            return heading;
        }

        function renderPage(data, cursor, history, type) {
            var heading = title($t('Page results')), cards = node('div'),
                actions = navigation($t('Page results'), cursor, history, data.next, load),
                changed = data.rows.filter(function (row) { return row.changes.length; }).length,
                warnings = data.rows.filter(function (row) { return row.warnings.length; }).length,
                checked = $t('%1 checked · %2 changed · %3 to review')
                    .replace('%1', data.rows.length).replace('%2', changed).replace('%3', warnings);

            preview.replaceChildren(heading, node('p', checked));
            if (!data.enabled) {
                preview.appendChild(node('p', $t('Storefront SEO is off. This preview assumes it is on.')));
            }
            if (data.missing.length) {
                preview.appendChild(node('p', $t('Unavailable IDs in this view: %1').replace('%1', data.missing.join(', '))));
            }
            if (data.rows.length) {
                actions.appendChild(button($t('Export CSV'), function () {
                    download(data.rows, store.value, type);
                }));
            }
            data.rows.forEach(function (row) { cards.appendChild(show(row, source, openMembers, previewMember)); });
            preview.append(actions, cards);
            return heading;
        }

        function load(cursor, history) {
            var type = kind.value;

            feedback.textContent = $t('Checking pages…');
            request('page', {after: cursor, type: type, ids: ids.value}, function (data) {
                var overview = catalog.children.length ? null : renderCatalog(data),
                    heading = renderPage(data, cursor, history, type);

                (overview || heading).focus();
            });
        }

        function previewMember(member) {
            kind.value = member.type;
            ids.value = member.id;
            preview.replaceChildren();
            load(0, []);
        }

        function openGroups(field, offset, history) {
            feedback.textContent = $t('Loading duplicate groups…');
            request('groups', {field: field, offset: offset}, function (data) {
                var heading = title($t('Duplicate groups for %1').replace('%1', fields[field])),
                    list = node('ul', '', 'kk-impact-duplicates-list'),
                    actions = navigation(heading.textContent, offset, history, data.more && offset + data.groups.length,
                        function (next, back) { openGroups(field, next, back); });

                data.groups.forEach(function (group) {
                    var item = node('li'), open = button(group.value, function () {
                        openMembers(field, group, 0, [], function () { openGroups(field, offset, history); });
                    });

                    item.append(open, node('span', $t('%1 pages share this value').replace('%1', group.count)));
                    list.appendChild(item);
                });
                drilldown.replaceChildren(heading, list, actions);
                heading.focus();
            });
        }

        function openMembers(field, group, offset, history, backToGroups) {
            var back = backToGroups || function () { openGroups(field, 0, []); };

            feedback.textContent = $t('Loading matching pages…');
            request('members', {field: field, group: group.group, offset: offset}, function (data) {
                var heading = title($t('Matching pages for %1').replace('%1', fields[field])),
                    list = node('ul', '', 'kk-impact-duplicates-list'),
                    actions = navigation(heading.textContent, offset, history, data.more && offset + data.members.length,
                        function (next, previous) { openMembers(field, group, next, previous, back); });

                data.members.forEach(function (member) {
                    var item = node('li');

                    item.appendChild(memberLink(member, previewMember));
                    list.appendChild(item);
                });
                drilldown.replaceChildren(heading, node('p', group.value), button($t('Back to groups'), back), list, actions);
                heading.focus();
            });
        }

        ids.type = 'text';
        ids.maxLength = 512;
        ids.placeholder = $t('Optional, up to %1 IDs').replace('%1', config.size);
        ids.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                compare();
            }
        });
        controls.append(label($t('Selected store view'), store), label($t('Page type'), kind), label($t('Entity IDs'), ids));
        feedback.setAttribute('role', 'status');
        cancel.hidden = true;
        results.append(catalog, drilldown, preview);
        panel.append(node('summary', $t('Preview rule impact')),
            node('p', $t('Compare this rule list with saved rules on visible pages. Other settings use saved values.') + ' ' +
                $t('Duplicate checks cover all visible pages in the selected store view.')),
            controls, run, cancel, feedback, results);
        root.appendChild(panel);
        [store, source].forEach(function (field) {
            field.addEventListener('input', reset);
            field.addEventListener('change', reset);
        });
        [ids, kind].forEach(function (field) {
            field.addEventListener('input', selectionChanged);
            field.addEventListener('change', selectionChanged);
        });
        source.addEventListener('kk-rules-changed', reset);
        new MutationObserver(reset).observe(source, {attributes: true, attributeFilter: ['disabled']});
    };
});
