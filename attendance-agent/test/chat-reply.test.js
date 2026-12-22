'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

test('unread chats popup is wired into clock out', () => {
    const read = (file) => fs.readFileSync(path.join(__dirname, '..', file), 'utf8');
    const html = read('renderer/index.html');
    for (const id of ['chOverlay', 'chTitle', 'chText', 'chList', 'btnChOpen', 'btnChClockOut', 'btnChCancel']) {
        assert.ok(html.includes(`id="${id}"`), id);
    }
    const app = read('renderer/app.js');
    assert.match(app, /initChatPopup\(\);/);
    assert.match(app, /performClockOut\(\{ chat_seen: true \}\)/);
    assert.match(read('preload.js'), /openChat/);
    const main = read('main.js');
    assert.match(main, /chat_seen: !!chat_seen/);
    // The link is built from the configured server and a whole number only.
    assert.match(main, /openExternal\(`\$\{getApiBase\(\)\}\/chat\$\{Number\.isInteger\(id\)/);
});
