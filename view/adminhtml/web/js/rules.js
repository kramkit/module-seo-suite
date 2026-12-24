define(['jquery', 'mage/translate', 'mage/validation'], function ($, $t) {
    'use strict';

    function el(tag, text, className) {
        var node = document.createElement(tag);
        if (text) {
            node.textContent = text;
        }
        if (className) {
            node.className = className;
        }
        return node;
    }

    function button(title, action) {
        var node = el('button', title, 'action-secondary');
        node.type = 'button';
        node.addEventListener('click', action);
        return node;
    }

    var conditionFields = {
            sku: $t('Product SKU'), id: $t('Entity ID'), set: $t('Attribute set ID'),
            category: $t('Assigned category ID'), store: $t('Store view ID'), path: $t('URL path'),
            attribute: $t('Public product attribute'), price: $t('Catalog base price')
        },
        operators = {
            eq: $t('Is equal to'), neq: $t('Is different from'), starts: $t('Starts with'), contains: $t('Contains'),
            gte: $t('Is at least'), lte: $t('Is at most'), gt: $t('Is greater than'), lt: $t('Is less than')
        },
        conditionOperators = {
            sku: ['eq', 'neq', 'starts', 'contains'], id: ['eq', 'neq'], set: ['eq', 'neq'],
            category: ['eq', 'neq'], store: ['eq', 'neq'], path: ['eq', 'neq', 'starts'],
            attribute: ['eq', 'neq', 'starts', 'contains', 'gte', 'lte', 'gt', 'lt'],
            price: ['eq', 'neq', 'gte', 'lte', 'gt', 'lt']
        },
        conditionLimit = 24,
        orderedOperators = ['gt', 'gte', 'lt', 'lte'],
        hintId = 0,
        outputs = ['title', 'description', 'h1', 'keywords', 'body', 'short', 'alt', 'gallery',
            'cms_block', 'url_key', 'canonical', 'robots', 'product_schema'];

    function labelledSelect(label, choices) {
        var wrapper = el('label', label),
            input = el('select', '', 'admin__control-select');
        wrapper.appendChild(input);
        fill(input, choices);
        return wrapper;
    }

    function fill(select, choices) {
        select.replaceChildren();
        choices.forEach(function (choice) {
            var option = el('option', choice[1]);
            option.value = choice[0];
            select.appendChild(option);
        });
    }

    function supportsCondition(field, type) {
        if (['attribute', 'price'].includes(field)) {
            return type === 'product';
        }
        if (['landing', 'brand', 'search'].includes(type)) {
            return ['store', 'path'].includes(field);
        }
        if (field === 'sku') {
            return ['', 'product'].includes(type);
        }
        return !['set', 'category'].includes(field) || ['', 'product', 'category', 'filtered'].includes(type);
    }

    function validAttributeCode(code) {
        return typeof code === 'string' && /^[a-z][a-z0-9_]{0,59}$/.test(code);
    }

    function validAttributeTerm(term, attributes) {
        var metadata;
        if (!validAttributeCode(term.code) || typeof term.value !== 'string' ||
            /^ *$/.test(term.value) || /[\x00-\x1f\x7f]/.test(term.value) ||
            new TextEncoder().encode(term.value).length > 255) {
            return false;
        }
        metadata = attributes && attributes.get(term.code);
        if (!metadata) {
            return true;
        }
        if (Array.isArray(metadata.operators) && !metadata.operators.includes(term.op)) {
            return false;
        }
        if (['select', 'multiselect'].includes(metadata.input)) {
            return /^[1-9]\d{0,9}$/.test(term.value);
        }
        if (metadata.input === 'boolean') {
            return /^[01]$/.test(term.value);
        }
        if (orderedOperators.includes(term.op) || ['decimal', 'price'].includes(metadata.input)) {
            return /^-?\d{1,8}(?:\.\d{1,6})?$/.test(term.value);
        }
        return true;
    }

    function validConditions(group, type, attributes) {
        return group && Object.keys(group).length === 2 && ['all', 'any'].includes(group.match) &&
            Array.isArray(group.terms) && group.terms.length > 0 && group.terms.length <= conditionLimit &&
            group.terms.every(function (term) {
                if (!term || Object.keys(term).length !== (term.field === 'attribute' ? 4 : 3) ||
                    !Object.hasOwn(term, 'value') ||
                    !Object.hasOwn(conditionOperators, term.field) || !conditionOperators[term.field].includes(term.op)) {
                    return false;
                }
                if (!supportsCondition(term.field, type)) {
                    return false;
                }
                if (term.field === 'attribute') {
                    return validAttributeTerm(term, attributes);
                }
                if (term.field === 'price') {
                    return typeof term.value === 'string' && /^\d{1,8}(?:\.\d{1,6})?$/.test(term.value);
                }
                if (term.field === 'sku') {
                    return typeof term.value === 'string' && term.value.trim().length > 0 && term.value.length <= 255;
                }
                if (term.field === 'path') {
                    return typeof term.value === 'string' && /^\/(?!\/)[^?#\s]*$/u.test(term.value) &&
                        term.value.length <= 2048;
                }
                return Number.isInteger(term.value) && term.value > 0 && term.value <= 4294967295;
            });
    }

    function conditionGroup(item, pageType, attributes) {
        var panel = el('details', '', 'kk-conditions'),
            terms = el('div'),
            termRows = new Map(),
            mode = labelledSelect($t('Matching conditions'), [['all', $t('Match all')], ['any', $t('Match any')]]),
            choices = mode.querySelector('select'),
            add = button($t('Add condition'), function () {
                appendTerm({field: supportsCondition('id', pageType) ? 'id' : 'store', op: 'eq', value: ''}).focus();
                panel.dispatchEvent(new Event('input', {bubbles: true}));
            });

        function appendTerm(term) {
            var row = el('p'),
                fieldLabel = labelledSelect($t('Condition field'), []),
                attributeLabel = el('label', attributes.size ? $t('Attribute') : $t('Attribute code')),
                attribute = attributes.size ? el('select', '', 'admin__control-select') :
                    el('input', '', 'admin__control-text'),
                comparisonLabel = labelledSelect($t('Comparison'), []),
                valueWrapper = el('span'),
                valueLabel = el('label', $t('Condition value')),
                field = fieldLabel.querySelector('select'),
                comparison = comparisonLabel.querySelector('select'),
                value = el('input', '', 'admin__control-text'),
                choice = el('select', '', 'admin__control-select'),
                hint = el('small'),
                chosenField = term.field,
                remove = button($t('Remove condition'), function () {
                    termRows.delete(row);
                    row.remove();
                    add.disabled = false;
                    add.focus();
                    panel.dispatchEvent(new Event('input', {bubbles: true}));
                });

            function updateFieldChoices() {
                fill(field, Object.entries(conditionFields).filter(function (choice) {
                    return choice[0] === chosenField || supportsCondition(choice[0], pageType);
                }));
                field.value = chosenField;
            }

            function updateComparison(preserveComparison) {
                var metadata = chosenField === 'attribute' ? attributes.get(attribute.value) : null,
                    supported = metadata && Array.isArray(metadata.operators) ?
                        conditionOperators.attribute.filter(function (op) { return metadata.operators.includes(op); }) :
                        conditionOperators[chosenField],
                    old = comparison.value || term.op;

                if (preserveComparison && !supported.includes(old)) {
                    supported = supported.concat(old);
                }
                fill(comparison, supported.map(function (op) { return [op, operators[op]]; }));
                comparison.value = supported.includes(old) ? old : supported[0];
                updateValueHint();
            }

            function updateValueHint() {
                var metadata = chosenField === 'attribute' ? attributes.get(attribute.value) : null;
                var options = metadata && metadata.choices;

                if (metadata && metadata.input === 'boolean') {
                    options = [['1', $t('Yes')], ['0', $t('No')]];
                }
                choice.hidden = !options;
                value.hidden = Boolean(options);
                if (options) {
                    var items = [['', $t('Select')]].concat(options);
                    if (value.value && !items.some(function (pair) { return pair[0] === value.value; })) {
                        items.push([value.value, '#' + value.value]);
                    }
                    fill(choice, items);
                    choice.value = value.value;
                }
                attributeLabel.hidden = chosenField !== 'attribute';
                value.inputMode = chosenField === 'price' ? 'decimal' : 'numeric';
                hint.textContent = '';
                if (chosenField === 'price') {
                    hint.textContent = $t('Enter the catalog price before discounts, using a decimal point if needed.');
                } else if (['sku', 'path', 'attribute'].includes(chosenField)) {
                    value.inputMode = 'text';
                    if (metadata && ['select', 'multiselect'].includes(metadata.input)) {
                        hint.textContent = $t('Enter one option ID.');
                        value.inputMode = 'numeric';
                    }
                    if (metadata && metadata.input === 'boolean') {
                        hint.textContent = $t('Enter 1 for Yes or 0 for No.');
                        value.inputMode = 'numeric';
                    } else if (chosenField === 'attribute' &&
                        (orderedOperators.includes(comparison.value) || (metadata && ['decimal', 'price'].includes(metadata.input)))) {
                        hint.textContent = $t('Enter a number using a decimal point if needed.');
                        value.inputMode = 'decimal';
                    }
                }
                if (['attribute', 'price'].includes(chosenField) && pageType !== 'product') {
                    hint.textContent = $t('Choose Product page as the page type to use this condition.');
                }
                hint.hidden = hint.textContent === '' || Boolean(options && pageType === 'product');
            }

            function changeField() {
                var previous = chosenField;
                if (field.value !== previous) {
                    chosenField = field.value;
                    if (chosenField === 'attribute' || previous === 'attribute') {
                        value.value = '';
                    }
                    if (!supportsCondition(previous, pageType)) {
                        updateFieldChoices();
                    }
                    updateComparison(false);
                }
            }

            if (attributes.size) {
                var attributeChoices = [['', $t('Select an attribute')]];
                attributes.forEach(function (metadata, code) {
                    attributeChoices.push([code, metadata.label === code ? code : metadata.label + ' (' + code + ')']);
                });
                if (term.code && !attributes.has(term.code)) {
                    attributeChoices.push([term.code, term.code]);
                }
                fill(attribute, attributeChoices);
            } else {
                attribute.type = 'text';
                attribute.maxLength = 60;
            }
            attribute.value = term.code || '';
            attributeLabel.appendChild(attribute);

            value.type = 'text';
            value.maxLength = 2048;
            value.value = term.value;
            hint.id = 'kk-condition-hint-' + (++hintId);
            value.setAttribute('aria-describedby', hint.id);
            choice.setAttribute('aria-describedby', hint.id);
            choice.addEventListener('input', function () { value.value = choice.value; });
            choice.addEventListener('change', function () { value.value = choice.value; });
            valueLabel.append(value, choice);
            valueWrapper.append(valueLabel, hint);
            updateFieldChoices();
            updateComparison(true);
            field.addEventListener('input', changeField);
            field.addEventListener('change', changeField);
            comparison.addEventListener('input', updateValueHint);
            comparison.addEventListener('change', updateValueHint);
            if (attributes.size) {
                var previousAttribute = attribute.value;
                function changeAttribute() {
                    if (previousAttribute !== attribute.value) {
                        var previous = attributes.get(previousAttribute), next = attributes.get(attribute.value);
                        previousAttribute = attribute.value;
                        if ([previous, next].some(function (entry) {
                            return entry && ['select', 'multiselect', 'boolean'].includes(entry.input);
                        })) {
                            value.value = '';
                        }
                    }
                    updateComparison(false);
                }
                attribute.addEventListener('input', changeAttribute);
                attribute.addEventListener('change', changeAttribute);
            }
            row.append(fieldLabel, attributeLabel, comparisonLabel, valueWrapper, remove);
            terms.appendChild(row);
            termRows.set(row, {
                updateType: function () {
                    updateFieldChoices();
                    updateComparison(true);
                },
                read: function () {
                    var raw = value.value,
                        result = {field: chosenField, op: comparison.value, value: raw};
                    if (chosenField === 'attribute') {
                        result.code = attribute.value.trim();
                    } else if (chosenField !== 'price') {
                        raw = raw.trim();
                        result.value = ['sku', 'path'].includes(chosenField) ? raw : (/^\d+$/.test(raw) ? Number(raw) : '');
                    }
                    return result;
                }
            });
            add.disabled = terms.childElementCount >= conditionLimit;
            return field;
        }

        panel.append(el('summary', $t('Matching conditions')), mode, terms, add);
        choices.value = item ? item.match : 'all';
        if (item) {
            item.terms.forEach(appendTerm);
            panel.open = true;
        }

        return {
            element: panel,
            updateType: function (type) {
                if (pageType !== type) {
                    pageType = type;
                    termRows.forEach(function (term) { term.updateType(); });
                }
            },
            read: function () {
                if (!terms.childElementCount) {
                    return null;
                }
                return {
                    match: choices.value,
                    terms: Array.from(termRows.values(), function (term) { return term.read(); })
                };
            }
        };
    }

    function validFilters(value) {
        return value && typeof value === 'object' && !Array.isArray(value) &&
            Object.keys(value).length > 0 && Object.values(value).every(function (item) {
                return typeof item === 'string' || Number.isInteger(item);
            });
    }

    function signature(rule) {
        var selectors = ['ids', 'sets', 'categories'].map(function (field) {
                return Array.isArray(rule[field]) ? rule[field].map(String).sort() : [];
            }),
            filters = validFilters(rule.filters) ? Object.entries(rule.filters).sort() : [],
            conditions = rule.conditions && validConditions(rule.conditions, rule.type || '') ?
                [rule.conditions.match, rule.conditions.terms.map(function (term) {
                    return JSON.stringify([term.field, term.code || '', term.op, term.value]);
                }).sort()] : [];

        return JSON.stringify([rule.type || '', rule.path || '', selectors, filters, conditions]);
    }

    function conflicts(rules) {
        var outputsBySelectors = new Map();
        return rules.some(function (rule) {
            var key = signature(rule),
                written = outputsBySelectors.get(key) || new Set(),
                fields = outputs.filter(function (name) { return Object.hasOwn(rule, name); });

            if (fields.some(function (name) { return written.has(name); })) {
                return true;
            }
            fields.forEach(function (name) { written.add(name); });
            outputsBySelectors.set(key, written);
            return false;
        });
    }

    return function (config, root) {
        var labels = {
                product: $t('Product page'), category: $t('Category'), cms: $t('CMS Page'), home: $t('Home Page'),
                filtered: $t('Filtered category'), search: $t('Search'), landing: $t('Campaign page'), brand: $t('Brand'),
                replace: $t('Replace existing'), missing: $t('Fill gaps'), enable: $t('Turn on'), disable: $t('Disable')
            },
            source = document.getElementById(config.field),
            attributes = new Map((config.attributes || []).map(function (metadata) {
                return [metadata.code, metadata];
            })),
            rows = el('div'),
            groups = new WeakMap(),
            message = el('p', '', 'message message-error'),
            conflict = el('p', $t('Rules with the same conditions set the same field. Priority and list order decide which value is used.'),
                'message message-warning'),
            controls = el('fieldset', '', 'admin__fieldset'),
            advanced = el('details'),
            add = button($t('Add Rule'), function () {
                append({type: 'product', mode: 'missing'});
                sync();
            });

        if (!source) {
            return;
        }

        function sync() {
            var list = [], valid = true, conditionsValid = true;
            if (source.disabled) {
                return;
            }
            Array.from(rows.children).forEach(function (row) {
                var rule = {}, group = groups.get(row).read();
                row.querySelectorAll('[data-key]').forEach(function (input) {
                    var key = input.dataset.key, value = input.value.trim();
                    if (input.disabled) {
                        return;
                    }
                    if (input.type === 'checkbox') {
                        if (input.checked) {
                            rule[key] = true;
                        }
                    } else if (value !== '') {
                        if (['ids', 'sets', 'categories'].includes(key)) {
                            rule[key] = value.split(/[,\s]+/).map(Number);
                        } else if (key === 'filters') {
                            try {
                                rule[key] = JSON.parse(value);
                            } catch (error) {
                                // Keep the input editable. A string also fails server-side validation.
                                rule[key] = value;
                            }
                            valid = valid && validFilters(rule[key]);
                        } else {
                            rule[key] = key === 'priority' ? Number(value) : value;
                        }
                    }
                });

                if (group) {
                    rule.conditions = group;
                    conditionsValid = conditionsValid && validConditions(group, rule.type || '', attributes);
                }
                list.push(rule);
            });
            source.value = list.length ? JSON.stringify(list, null, 2) : '';
            source.dispatchEvent(new Event('change', {bubbles: true}));
            message.textContent = valid ? '' : $t('Check the filter JSON before saving.');
            if (!conditionsValid) {
                message.textContent = $t('Check the matching conditions before saving.');
            }
            message.hidden = valid && conditionsValid;
            conflict.hidden = !conflicts(list);
            source.setCustomValidity(message.textContent);
            source.dispatchEvent(new Event('kk-rules-changed', {bubbles: true}));
        }

        function append(item) {
            var row = el('details', '', 'kk-rule'), summary = el('summary'), body = el('div', '', 'kk-rule-inputs'),
                conditions = el('details'), optional = el('details'), target = body,
                group = conditionGroup(item.conditions, item.type || '', attributes);
            conditions.appendChild(el('summary', $t('Conditions')));
            optional.appendChild(el('summary', $t('More options')));
            row.open = true;
            function updateFields() {
                var type = row.querySelector('[data-key="type"]').value,
                    specificPath = ['landing', 'brand'].includes(type),
                    unavailable = specificPath ? ['ids', 'sets', 'categories', 'filters', 'cron', 'body', 'url_key'] : [];

                if (type !== 'product') {
                    unavailable.push('gallery', 'product_schema');
                    if (type) {
                        unavailable.push('short', 'alt');
                    }
                }
                if (type === 'search') {
                    unavailable.push('cms_block');
                }
                row.querySelectorAll('[data-key]').forEach(function (input) {
                    var skip = unavailable.includes(input.dataset.key);
                    input.disabled = skip;
                    input.closest('p').hidden = skip;
                });
                conditions.hidden = specificPath;
                row.querySelector('[data-key="path"]').required = specificPath;
                group.updateType(type);
            }
            function updateTitle() {
                var get = function (key) {
                    return row.querySelector('[data-key="' + key + '"]').value;
                };
                summary.textContent = (labels[get('type')] || $t('All pages')) + ' · ' +
                    (get('path') || get('title') || get('h1') || $t('Page rule'));
            }
            function field(key, label, values) {
                var wrapper = el('p'), name = el('label', label + ' '), input;
                if (Array.isArray(values)) {
                    input = el('select', '', 'admin__control-select');
                    values.forEach(function (value) {
                        var option = el('option', labels[value] || value || $t('Any'));
                        option.value = value;
                        input.appendChild(option);
                    });
                } else {
                    input = el('input', '', 'admin__control-text');
                    input.type = values || 'text';
                }
                input.dataset.key = key;
                if (key === 'cron') {
                    input.checked = item[key] === true;
                } else if (item[key] !== undefined) {
                    input.value = key === 'filters' ? JSON.stringify(item[key]) : item[key];
                }
                name.appendChild(input);
                wrapper.appendChild(name);
                target.appendChild(wrapper);
                if (target !== body && item[key] !== undefined && item[key] !== '') {
                    target.open = true;
                }
            }
            row.append(summary, body);
            field('type', $t('Page type'), ['', 'product', 'category', 'filtered', 'cms', 'home', 'search', 'landing', 'brand']);
            field('mode', $t('Write mode'), ['replace', 'missing']);
            field('path', $t('Exact path'));
            body.appendChild(conditions);
            target = conditions;
            field('priority', $t('Rule weight'), 'number');
            field('ids', $t('Entity IDs'));
            field('sets', $t('Attribute set IDs'));
            field('categories', $t('Category IDs'));
            field('filters', $t('Exact filters (JSON)'));
            target = body;
            body.appendChild(group.element);
            groups.set(row, group);
            field('title', $t('Search result title'));
            field('description', $t('Search snippet text'));
            field('h1', $t('Heading shown on the page'));
            body.appendChild(optional);
            target = optional;
            field('keywords', $t('Keyword list'));
            field('body', $t('Full description'));
            field('short', $t('Product summary'));
            field('alt', $t('Image Label'));
            field('gallery', $t('Product Gallery Label Template'));
            field('cms_block', $t('CMS Block Identifier'));
            field('url_key', $t('URL slug'));
            field('canonical', $t('Canonical URL'));
            field('robots', $t('Meta Robots'), ['', 'INDEX,FOLLOW', 'INDEX,NOFOLLOW', 'NOINDEX,FOLLOW', 'NOINDEX,NOFOLLOW']);
            field('product_schema', $t('Product JSON-LD Override'), ['', 'enable', 'disable']);
            field('cron', $t('Include in scheduled updates'), 'checkbox');
            body.appendChild(button($t('Remove Rule'), function () {
                row.remove();
                sync();
            }));
            row.addEventListener('input', function () {
                updateFields();
                updateTitle();
                sync();
            });
            row.addEventListener('change', function (event) {
                if (event.target.tagName === 'SELECT') {
                    updateFields();
                    updateTitle();
                    sync();
                }
            });
            rows.appendChild(row);
            updateFields();
            updateTitle();
            return row;
        }
        function read() {
            try {
                var data = JSON.parse(source.value.trim() || '[]');
                if (!Array.isArray(data) || data.some(function (item) {
                    return !item || typeof item !== 'object' || Array.isArray(item) ||
                        ('filters' in item && !validFilters(item.filters)) ||
                        ('conditions' in item && !validConditions(item.conditions, item.type || ''));
                })) {
                    throw new Error();
                }
                rows.replaceChildren();
                data.forEach(function (item) {
                    append(item).open = false;
                });
                message.hidden = true;
                conflict.hidden = !conflicts(data);
                source.setCustomValidity('');
                controls.disabled = source.disabled;
            } catch (error) {
                message.textContent = $t('Correct the JSON to enable the editor.');
                conflict.hidden = true;
                message.hidden = false;
                source.setCustomValidity(message.textContent);
                controls.disabled = true;
                advanced.open = true;
            }
        }
        message.setAttribute('role', 'alert');
        conflict.setAttribute('role', 'status');
        conflict.hidden = true;
        controls.classList.add('kk-rule-editor');
        controls.append(rows, add);
        advanced.appendChild(el('summary', $t('Advanced JSON')));
        root.append(message, conflict, controls, advanced);
        advanced.appendChild(source);
        source.addEventListener('input', read);
        new MutationObserver(read).observe(source, {attributes: true, attributeFilter: ['disabled']});
        if (source.form) {
            function blocked() {
                return !source.disabled && !message.hidden;
            }
            function guard(event) {
                if (blocked()) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    $(source.form).trigger('invalid-form', [{errorList: [{element: source}]}]);
                    message.setAttribute('tabindex', '-1');
                    message.focus();
                    message.scrollIntoView({block: 'center'});
                }
            }
            $.validator.addMethod('kk-rule-format', function (value, element) {
                return !element.validity.customError;
            }, $t('Check the filter JSON before saving.'));
            source.classList.add('kk-rule-format');
            source.form.addEventListener('submit', guard, true);
            document.addEventListener('click', function (event) {
                if (event.target.closest('#save, .save.primary, [data-ui-id="page-actions-toolbar-save-button"]')) {
                    guard(event);
                }
            }, true);
        }
        read();
    };
});
