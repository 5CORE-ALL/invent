'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

test('assign tasks popup is wired into clock out', () => {
    const read = (file) => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
    const html = read('renderer/index.html');
    for (const id of ['atOverlay', 'atTitle', 'atText', 'btnAtOpen', 'btnAtClockOut', 'btnAtCancel']) {
        assert.ok(html.includes(`id="${id}"`), id);
    }
    const app = read('renderer/app.js');
    assert.match(app, /initAssignPopup\(\);/);
    assert.match(app, /performClockOut\(\{ assign_task_seen: true \}\)/);
    assert.match(read('preload.js'), /openAssignTask/);
    const main = read('main.js');
    assert.match(main, /assign_task_seen: !!assign_task_seen/);
    // The link is built from the configured server, never taken from a response.
    assert.match(main, /openExternal\(`\$\{getApiBase\(\)\}\/tasks\/create`\)/);
});
