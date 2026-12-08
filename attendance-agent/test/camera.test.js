'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { createCameraController, messageForError } = require('../renderer/camera.js');

function fakeTrack() {
    const listeners = {};
    return {
        stopped: false,
        stop() { this.stopped = true; },
        addEventListener(ev, cb) { listeners[ev] = cb; },
        fire(ev) { if (listeners[ev]) listeners[ev](); },
    };
}

function harness(over = {}) {
    const track = fakeTrack();
    const calls = [];
    const timers = [];
    const agent = {
        cameraPrepare: async () => { calls.push('prepare'); return { ok: true }; },
        cameraStarted: async () => { calls.push('started'); return { ok: true }; },
        cameraAbort: async () => { calls.push('abort'); return { ok: true }; },
        cameraFrame: async (b) => { calls.push('frame'); return { ok: true, delayMs: 350 }; },
        cameraStop: async () => { calls.push('stop'); return { ok: true }; },
        ...over.agent,
    };
    const mediaDevices = {
        getUserMedia: over.getUserMedia || (async (c) => { calls.push('gum:' + JSON.stringify(c)); return { getTracks: () => [track] }; }),
    };
    const states = [];
    const ctl = createCameraController({
        agent,
        mediaDevices,
        captureJpeg: async () => new ArrayBuffer(8),
        onChange: (s) => states.push(s),
        setTimeoutFn: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
        clearTimeoutFn: () => { timers.length = 0; },
    });
    return { ctl, calls, track, timers, states };
}

async function tick(h) { const t = h.timers.shift(); if (t) await t.fn(); }

test('creating the controller never starts the camera', () => {
    const h = harness();
    assert.deepEqual(h.calls, []);
    assert.equal(h.ctl.isActive(), false);
    assert.equal(h.timers.length, 0);
});

test('manual enable: OS permission, video-only getUserMedia, server start, then frames', async () => {
    const h = harness();
    await h.ctl.enable();
    assert.equal(h.ctl.isActive(), true);
    assert.equal(h.calls[0], 'prepare');
    assert.match(h.calls[1], /^gum:/);
    const constraints = JSON.parse(h.calls[1].slice(4));
    assert.equal(constraints.audio, false);
    assert.ok(constraints.video);
    assert.equal(h.calls[2], 'started');
    await tick(h);
    assert.equal(h.calls[3], 'frame');
    assert.equal(h.timers[0].ms, 350, 'next frame uses the server supplied delay');
});

test('denied permission shows a clear message and never reports the camera as started', async () => {
    const err = Object.assign(new Error('x'), { name: 'NotAllowedError' });
    const h = harness({ getUserMedia: async () => { throw err; } });
    await h.ctl.enable();
    assert.equal(h.ctl.isActive(), false);
    assert.match(h.ctl.getState().error, /permission was denied/i);
    assert.ok(h.calls.includes('abort'));
    assert.ok(!h.calls.includes('started'));
});

test('OS level refusal from the main process is shown and getUserMedia is not called', async () => {
    const h = harness({ agent: { cameraPrepare: async () => ({ ok: false, denied: true, message: 'Camera access is blocked.' }) } });
    await h.ctl.enable();
    assert.equal(h.ctl.getState().error, 'Camera access is blocked.');
    assert.ok(!h.calls.some((c) => c.startsWith('gum:')));
});

test('server refusing to start (not clocked in) releases the webcam', async () => {
    const h = harness({ agent: { cameraStarted: async () => ({ ok: false, message: 'Start attendance first.' }) } });
    await h.ctl.enable();
    assert.equal(h.ctl.isActive(), false);
    assert.equal(h.track.stopped, true);
    assert.equal(h.ctl.getState().error, 'Start attendance first.');
});

test('Turn Camera OFF stops tracks, tells the server and sends no more frames', async () => {
    const h = harness();
    await h.ctl.enable();
    await h.ctl.disable();
    assert.equal(h.track.stopped, true);
    assert.equal(h.ctl.isActive(), false);
    assert.equal(h.calls.at(-1), 'stop');
    const before = h.calls.length;
    await tick(h);
    assert.equal(h.calls.length, before);
});

test('main-process stop (clock out, break, sign out, quit) releases the webcam without re-calling stop', async () => {
    const h = harness();
    await h.ctl.enable();
    h.ctl.forceStop();
    assert.equal(h.track.stopped, true);
    assert.equal(h.ctl.isActive(), false);
    assert.ok(!h.calls.includes('stop'));
});

test('server answering stop (attendance ended) shuts the camera down', async () => {
    const h = harness({ agent: { cameraFrame: async () => ({ ok: true, stop: true }) } });
    await h.ctl.enable();
    await tick(h);
    assert.equal(h.ctl.isActive(), false);
    assert.equal(h.track.stopped, true);
});

test('network failure while sending a frame keeps the camera on and retries later', async () => {
    let n = 0;
    const h = harness({ agent: { cameraFrame: async () => { n += 1; if (n === 1) throw new Error('offline'); return { ok: true, delayMs: 350 }; } } });
    await h.ctl.enable();
    await tick(h);
    assert.equal(h.ctl.isActive(), true);
    assert.equal(h.timers[0].ms, 2000);
    await tick(h);
    assert.equal(h.timers[0].ms, 350);
});

test('unplugging the webcam turns everything off', async () => {
    const h = harness();
    await h.ctl.enable();
    h.track.fire('ended');
    await new Promise((r) => setImmediate(r));
    assert.equal(h.ctl.isActive(), false);
    assert.ok(h.calls.includes('stop'));
});

test('error messages', () => {
    assert.match(messageForError({ name: 'NotFoundError' }), /No camera/);
    assert.match(messageForError({ name: 'NotReadableError' }), /another app/);
    assert.match(messageForError({ name: 'Other' }), /Could not start/);
});

// Static guards on the Electron main / renderer sources (no Electron needed).
const read = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');

test('main process never starts the camera by itself', () => {
    const main = read('main.js');
    assert.ok(!/getUserMedia/.test(main.replace(/\/\/.*$/gm, '')), 'webcam is only opened by the renderer');
    // The server start call exists only inside the cameraStarted IPC handler (user initiated).
    const matches = main.match(/post\('\/camera\/start'/g) || [];
    assert.equal(matches.length, 2); // cameraStarted + reconnect inside cameraFrame
    assert.ok(/ipcMain\.handle\('cameraStarted'/.test(main));
    // cameraArmed / cameraActive are only ever switched on inside the user-initiated IPC handlers.
    assert.equal((main.match(/cameraArmed = true/g) || []).length, 1);
    assert.equal((main.match(/cameraActive = true/g) || []).length, 1);
});

test('every attendance-ending path stops the camera', () => {
    const main = read('main.js');
    for (const reason of ['signed_out', 'clock_out', 'auto_clock_out', 'app_quit', 'window_reloaded']) {
        assert.ok(main.includes(`stopCamera('${reason}'`), `missing stopCamera('${reason}')`);
    }
    // Pausing (manual break, or the camera-required auto pause) goes through applyLocalPause.
    assert.ok(/function applyLocalPause\(reason\) \{\s*stopCamera\(reason === 'camera_off' \? 'camera_off' : 'break'\)/.test(main), 'pause stops the camera');
    assert.ok(/ipcMain\.handle\('pause'[\s\S]{0,300}applyLocalPause\('break'\)/.test(main));
});

test('renderer only offers the camera while attendance is active and never auto-enables', () => {
    const app = read('renderer/app.js');
    assert.ok(/state\.session\?\.status === 'active'[\s\S]*cameraCard/.test(app) || /onDuty = state\.session\?\.status === 'active'/.test(app));
    const enableCalls = app.match(/\.enable\(\)/g) || [];
    assert.equal(enableCalls.length, 1, 'enable() is only called from the button handler');
    assert.ok(/btnCameraOn'\)\.onclick[\s\S]{0,200}enable\(\)/.test(app));
});

test('camera-required policy: timer cannot start/resume without the camera and pauses if it drops', () => {
    const main = read('main.js');
    // Clock in / resume are refused locally (and by the server) while the camera is required but OFF.
    assert.ok(/ipcMain\.handle\('clockIn'[\s\S]{0,260}cameraRequired && !cameraActive/.test(main));
    assert.ok(/ipcMain\.handle\('resume'[\s\S]{0,160}cameraRequired && !cameraActive/.test(main));
    // The camera may be enabled before clocking in only when it is required.
    assert.ok(/!isOnDuty\(\) && !cameraRequired/.test(main));
    // Missing camera while the timer runs: warn, then pause after the grace period.
    assert.ok(/CAMERA_GRACE_MS/.test(main) && /enforceCameraRequirement/.test(main) && /applyLocalPause\('camera_off'\)/.test(main));
    // The employee has no way to turn the camera off themselves.
    const app = read('renderer/app.js');
    assert.ok(/\$\('btnCameraOff'\)\.style\.display = 'none'/.test(app));
});
