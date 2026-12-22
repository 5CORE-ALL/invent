'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

test('done tasks reminder is wired into clock in', () => {
    const read = (file) => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
    const html = read('renderer/index.html');
    for (const id of ['swOverlay', 'swTitle', 'swText', 'btnSwOpen', 'btnSwStart', 'btnSwCancel']) {
        assert.ok(html.includes(`id="${id}"`), id);
    }
    const app = read('renderer/app.js');
    assert.match(app, /initStartWorkPopup\(\);/);
    assert.match(app, /\$\('btnClockIn'\)\.onclick = \(\) => startClockInFlow\(\);/);
    assert.match(read('preload.js'), /startWorkCheck/);
    assert.match(read('preload.js'), /onRequestClockIn/);
    // The tray menu asks too.
    assert.match(read('main.js'), /send\('request-clock-in'\)/);
});
