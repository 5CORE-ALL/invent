'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

test('done tasks popup is wired into clock out', () => {
    const read = (file) => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
    const html = read('renderer/index.html');
    for (const id of ['dtOverlay', 'dtTitle', 'dtText', 'btnDtOpen', 'btnDtClockOut', 'btnDtCancel']) {
        assert.ok(html.includes(`id="${id}"`), id);
    }
    const app = read('renderer/app.js');
    assert.match(app, /initDoneTasksPopup\(\);/);
    assert.match(app, /performClockOut\(\{ done_tasks_seen: true \}\)/);
    assert.match(read('preload.js'), /openDoneTasks/);
    // The link is built from the configured server, never taken from a response.
    assert.match(read('main.js'), /openExternal\(`\$\{getApiBase\(\)\}\/tasks\?review_done=1`\)/);
});
