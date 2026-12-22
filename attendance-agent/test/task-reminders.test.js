'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

test('remind-the-team popup is wired into clock out', () => {
    const read = (file) => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
    const html = read('renderer/index.html');
    for (const id of ['rmOverlay', 'rmTitle', 'rmText', 'rmList', 'rmNote', 'btnRmSend', 'btnRmSkip', 'btnRmCancel']) {
        assert.ok(html.includes(`id="${id}"`), id);
    }
    const app = read('renderer/app.js');
    assert.match(app, /initReminderPopup\(\);/);
    assert.match(app, /clockOutFromReminders\(\{ task_reminders_seen: true \}\)/);
    // Answers to earlier popups are resent, or the server would ask for them again.
    assert.match(app, /window\.agent\.clockOut\(\{ \.\.\.clockOutSeen \}\)/);
    assert.match(read('preload.js'), /sendTaskReminders/);
    assert.match(read('main.js'), /task_reminders_seen: !!task_reminders_seen/);
});
