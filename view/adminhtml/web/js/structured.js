define(['mage/translate'], function ($t) {
    'use strict';

    return function (config, mount) {
        var source = document.getElementById(config.field),
            example = document.createElement('button'),
            status = document.createElement('p');

        if (!source) {
            return;
        }

        function refresh() {
            var rules, items;

            example.disabled = source.disabled || source.readOnly || Boolean(source.value.trim());
            status.textContent = '';
            if (!source.value.trim()) {
                return;
            }
            try {
                rules = JSON.parse(source.value);
                if (!rules || typeof rules !== 'object' || Array.isArray(rules)) {
                    throw new Error();
                }
                items = Object.keys(rules).map(function (name) {
                    var rule = rules[name], parts = [name, rule.types.join(', ')];

                    if (rule.paths) {
                        parts.push(rule.paths.join(', '));
                    }
                    if (rule.node) {
                        parts.push((rule.replace ? $t('Replace') : $t('Add')) + ' ' + rule.node['@type']);
                    }
                    if (rule.speakable) {
                        parts.push(rule.speakable.join(', '));
                    }
                    return parts.join(' · ');
                });
                status.textContent = items.join('\n');
            } catch (error) {
                status.textContent = $t('Check the JSON and the page types for each rule.');
            }
        }

        mount.classList.add('kk-structured');
        example.type = 'button';
        example.className = 'action-secondary';
        example.textContent = $t('Insert an article example');
        example.addEventListener('click', function () {
            if (source.disabled || source.readOnly || source.value.trim()) {
                return;
            }
            source.value = JSON.stringify({
                guide: {
                    types: ['cms'],
                    paths: ['/guides/*'],
                    node: {'@type': 'Article', headline: '{{title}}', url: '{{url}}'},
                    speakable: ['h1', '.intro']
                }
            }, null, 2);
            source.dispatchEvent(new Event('input', {bubbles: true}));
            source.dispatchEvent(new Event('change', {bubbles: true}));
            source.focus();
        });
        status.setAttribute('aria-live', 'polite');
        mount.append(example, status);
        source.addEventListener('input', refresh);
        source.addEventListener('change', refresh);
        new MutationObserver(refresh).observe(source, {attributes: true, attributeFilter: ['disabled', 'readonly']});
        refresh();
    };
});
