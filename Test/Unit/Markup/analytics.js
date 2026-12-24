'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const handlers = {};
const dataset = {selector: '.cms-content', type: 'cms', entityId: 'cms-4', action: 'click'};
const marker = {dataset};
const window = {dataLayer: [], kramkitAnalyticsConsent: false};
const document = {
    querySelector: () => marker,
    querySelectorAll: () => [marker],
    addEventListener: (type, handler) => { handlers[type] = handler; }
};
class Element {
    closest() {
        return true;
    }
}

const source = fs.readFileSync(path.join(__dirname, '../../../view/frontend/web/js/markup-actions.js'), 'utf8');
vm.runInNewContext(source, {window, document, Element});
handlers.click({isTrusted: true, target: new Element()});
assert.equal(window.dataLayer.length, 0);
window.kramkitAnalyticsConsent = true;
handlers.click({isTrusted: false, target: new Element()});
assert.equal(window.dataLayer.length, 0);
handlers.click({isTrusted: true, target: new Element()});
assert.equal(JSON.stringify(window.dataLayer), '[{"event":"select_content","content_type":"cms","content_id":"cms-4"}]');
