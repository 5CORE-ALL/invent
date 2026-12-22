'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { buildDarTasks, formatTotalMinutes, pickDarAlert, DAR_ALERTS } = require('../renderer/dar.js');

test('requires at least one task', () => {
    const r = buildDarTasks([{ task: '  ', minutes: '' }, { task: '', minutes: '' }]);
    assert.equal(r.ok, false);
    assert.match(r.message, /cannot clock out without a DAR/);
});

test('the alert changes tone every time', () => {
    let last = '';
    for (let i = 0; i < 100; i++) {
        const alert = pickDarAlert(last);
        assert.notEqual(alert.tone, last);
        assert.ok(DAR_ALERTS[alert.tone] && alert.badge && alert.title && alert.text);
        last = alert.tone;
    }
});

test('ignores empty rows and trims tasks', () => {
    const r = buildDarTasks([{ task: '  Fixed listing  ', minutes: '30' }, { task: '', minutes: '' }, { task: 'Calls', minutes: '' }]);
    assert.deepEqual(r, {
        ok: true,
        tasks: [{ task: 'Fixed listing', time_taken: 30 }, { task: 'Calls', time_taken: null }],
    });
});

test('time without a task is rejected', () => {
    assert.equal(buildDarTasks([{ task: '', minutes: '15' }]).ok, false);
});

test('minutes must be whole numbers within a day', () => {
    for (const bad of ['-5', '1.5', 'abc', '1441']) {
        assert.equal(buildDarTasks([{ task: 'x', minutes: bad }]).ok, false, bad);
    }
    assert.equal(buildDarTasks([{ task: 'x', minutes: '0' }]).ok, true);
    assert.equal(buildDarTasks([{ task: 'x', minutes: '1440' }]).ok, true);
});

test('total is formatted as hours and minutes', () => {
    assert.equal(formatTotalMinutes([{ minutes: '45' }, { minutes: '30' }, { minutes: '' }, { minutes: '-4' }]), '1h 15m');
    assert.equal(formatTotalMinutes([]), '0h 0m');
});

test('clock out UI is wired to the DAR flow', () => {
    const app = fs.readFileSync(path.join(__dirname, '../renderer/app.js'), 'utf8');
    const html = fs.readFileSync(path.join(__dirname, '../renderer/index.html'), 'utf8');
    const main = fs.readFileSync(path.join(__dirname, '../main.js'), 'utf8');
    assert.match(app, /\$\('btnClockOut'\)\.onclick = \(\) => startClockOutFlow\(\)/);
    assert.doesNotMatch(app, /await window\.agent\.clockOut\(\);\s*await refresh\(\);\s*};/);
    for (const id of ['darOverlay', 'darCard', 'darBadge', 'darTitle', 'darAlertText', 'btnDarSubmit', 'btnDarCancel']) {
        assert.ok(html.includes(`id="${id}"`), id);
    }
    assert.doesNotMatch(html + app + main, /btnDarSkip|darSkip/);
    // The tray menu must not clock out behind the DAR dialog's back.
    assert.doesNotMatch(main, /label: 'Clock Out',\s*click: async \(\) => \{\s*await api\(\)\.post\('\/clock-out'/);
    assert.match(main, /request-clock-out/);
});
