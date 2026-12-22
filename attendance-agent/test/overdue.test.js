'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { OVERDUE_ALERTS, pickOverdueAlert, formatFigure } = require('../renderer/overdue.js');

test('the alert changes kind every time', () => {
    let last = '';
    for (let i = 0; i < 100; i++) {
        const alert = pickOverdueAlert(last);
        assert.notEqual(alert.kind, last);
        assert.ok(OVERDUE_ALERTS[alert.kind] && alert.badge && alert.title && alert.text);
        last = alert.kind;
    }
});

test('a missing figure is a dash, zero stays zero', () => {
    assert.equal(formatFigure(null, ' / 5'), '—');
    assert.equal(formatFigure(undefined), '—');
    assert.equal(formatFigure(0), '0');
    assert.equal(formatFigure(3.5, ' / 5'), '3.5 / 5');
});

test('overdue popup is wired into clock out', () => {
    const read = (file) => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
    const html = read('renderer/index.html');
    for (const id of ['odOverlay', 'odCurrent', 'odAverage', 'odDaysLate', 'odScore', 'odAccept', 'btnOdCancel']) {
        assert.ok(html.includes(`id="${id}"`), id);
    }
    assert.match(html, /id="btnOdSubmit" disabled/); // nothing to submit until the box is ticked
    assert.match(html, /overdue\.js/);
    assert.match(read('renderer/app.js'), /initOverduePopup\(\);/);
    assert.match(read('preload.js'), /overdueDeclare/);
    assert.match(read('main.js'), /\/overdue\/declare/);
});
