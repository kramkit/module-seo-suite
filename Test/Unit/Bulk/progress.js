'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../../../view/adminhtml/web/js/repair-progress.js', 'utf8');

async function test() {
    const listeners = {}, nodes = {'progress': {}, '[data-role="processed"]': {}, '[data-role="counts"]': {}};
    let reloads = 0, requests = 0, tick = null, status = 'applying';
    const panel = {
        dataset: {url: '/test', status},
        isConnected: true,
        querySelector: key => nodes[key]
    };
    const document = {visibilityState: 'hidden', addEventListener(name, fn) { listeners[name] = fn; }};
    const window = {
        location: {reload() { ++reloads; }},
        setTimeout(fn) { tick = fn; },
        clearTimeout() { tick = null; },
        fetch(url) {
            assert.equal(url, '/test');
            ++requests;
            return Promise.resolve({ok: true, json: () => ({
                status, label: '1080 / 1234', counts: '1080 applied', checked: 1080, total: 1234
            })});
        }
    };
    const start = () => vm.runInNewContext(source, {document, window, define: (deps, module) => module()({}, panel)});
    const poll = async () => { tick(); await new Promise(resolve => setImmediate(resolve)); };
    start();
    await poll();
    assert.equal(requests, 0);
    document.visibilityState = 'visible';
    await poll();
    assert.deepEqual(nodes.progress, {max: 1234, value: 1080});
    assert.equal(nodes['[data-role="processed"]'].textContent, '1080 / 1234');
    assert.equal(reloads, 0);
    status = 'applied';
    await poll();
    assert.equal(reloads, 1);
    assert.equal(tick, null);
    start();
    tick();
    listeners.input();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(reloads, 1);
    assert.equal(tick, null);
    console.log('Progress polling, visibility, transitions and unsaved form protection passed.');
}

test().catch(error => { console.error(error); process.exitCode = 1; });
