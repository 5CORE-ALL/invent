const {
    app, BrowserWindow, Tray, Menu, nativeImage, powerMonitor,
    desktopCapturer, screen, ipcMain, shell, systemPreferences, Notification,
} = require('electron');
const path = require('path');
const os = require('os');
const http = require('http');
const crypto = require('crypto');
const { execFile, spawn } = require('child_process');
const { promisify } = require('util');
const axios = require('axios');
const FormData = require('form-data');
const Store = require('electron-store');
const { createSpeedTest } = require('./speed-test');

const execFileAsync = promisify(execFile);
const store = new Store();
const AGENT_VERSION = '1.5.8';
const UPDATE_SNOOZE_MS = 4 * 60 * 60 * 1000;
let updateCheckTimer = null;
let lastUpdatePayload = null;

function argvWantsQuit(argv) {
    return (argv || []).some((arg) => arg === '--quit' || arg === '--quit-for-update');
}

function requestAppQuit(options) {
    app.isQuitting = true;
    if (options && options.disableAutoLaunch) {
        try {
            app.setLoginItemSettings({ openAtLogin: false, name: '5Core Attendance' });
        } catch (_) { /* ignore */ }
    }
    app.quit();
}

const gotTheLock = app.requestSingleInstanceLock();
if (!gotTheLock) {
    app.quit();
} else if (argvWantsQuit(process.argv)) {
    requestAppQuit({ disableAutoLaunch: true });
}

// The same installer must work on machines whose local account name is not HTTP-header safe.
const savedMachineId = store.get('machineId') || `${os.hostname()}-${os.userInfo().username}`.slice(0, 120);
const MACHINE_ID = /^[\x20-\x7e]+$/.test(savedMachineId)
    ? savedMachineId
    : `desktop-${crypto.createHash('sha256').update(savedMachineId).digest('hex')}`;
store.set('machineId', MACHINE_ID);

const IGNORED_PROCESSES = new Set([
    'powershell', 'pwsh', 'cmd', 'conhost', 'windowsterminal',
    'electron', 'searchhost', 'shellexperiencehost', 'applicationframehost',
]);

// Inline script so packaged builds work (PowerShell cannot -File scripts inside app.asar).
const ACTIVE_WINDOW_PS = `
Add-Type @"
using System;
using System.Runtime.InteropServices;
using System.Text;
public class WinForeground {
    [DllImport("user32.dll")] public static extern IntPtr GetForegroundWindow();
    [DllImport("user32.dll", CharSet=CharSet.Unicode)] public static extern int GetWindowText(IntPtr hWnd, StringBuilder text, int count);
    [DllImport("user32.dll")] public static extern uint GetWindowThreadProcessId(IntPtr hWnd, out int processId);
}
"@
$h = [WinForeground]::GetForegroundWindow()
$sb = New-Object System.Text.StringBuilder 512
[void][WinForeground]::GetWindowText($h, $sb, 512)
$processId = 0
[void][WinForeground]::GetWindowThreadProcessId($h, [ref]$processId)
$proc = ''
if ($processId -gt 0) {
    $p = Get-Process -Id $processId -ErrorAction SilentlyContinue
    if ($p) { $proc = $p.ProcessName }
}
Write-Output ($sb.ToString() + '|||' + $proc)
`.trim();

let tray = null;
let win = null;
let heartbeatTimer = null;
let screenshotTimer = null;
let windowPollTimer = null;
let idleCheckTimer = null;
let uiTickTimer = null;
let liveWatchTimer = null;
let liveStreaming = false;
let liveStreamBusy = false;
let liveFrameDelayMs = 200;
let lastLive = { title: '', process: '', app: '' };
let lastKnownWindow = { title: '', process: '' };
let lastSessionStats = { active_seconds: 0, idle_seconds: 0, break_seconds: 0 };
let lastSessionMeta = null;
let lastHeartbeatSentAt = Date.now();
let activityState = 'working';
let localStats = { active: 0, idle: 0, break: 0 };
let dailyStats = { active: 0, idle: 0, break: 0, date: '', date_label: '' };
let sessionStartedAtMs = null;
let apiQueue = Promise.resolve();
let trackingStarting = false;

function enqueueApi(fn) {
    const run = apiQueue.then(() => fn()).catch((e) => { throw e; });
    apiQueue = run.catch(() => {});
    return run;
}

// Clock in / out, break and resume must never wait behind queued heartbeats or a slow
// screenshot upload (that is how Clock Out and Take a Break appeared to do nothing).
// The server keeps max(stored, reported) totals, so overlapping a heartbeat is harmless.
function controlApi(fn) {
    return Promise.resolve().then(() => fn());
}

let heartbeatQueued = false;
let screenshotInFlight = false;

// Local ticker totals survive quitting / crashing the app: on restart the same session resumes
// from max(saved, server) instead of the server total, which lags behind by any unsent time.
const SAVED_TOTALS_KEY = 'sessionTotals';
let lastTotalsSavedAt = 0;

function saveSessionTotals(force = false) {
    if (!lastSessionMeta?.id) return;
    const now = Date.now();
    if (!force && now - lastTotalsSavedAt < 10000) return;
    lastTotalsSavedAt = now;
    store.set(SAVED_TOTALS_KEY, {
        session_id: lastSessionMeta.id,
        active: Math.round(localStats.active),
        idle: Math.round(localStats.idle),
        break: Math.round(localStats.break),
        saved_at: now,
    });
}

function savedTotalsFor(sessionId) {
    const saved = store.get(SAVED_TOTALS_KEY);
    return saved && sessionId && saved.session_id === sessionId ? saved : null;
}

function jsonApi(timeoutMs = 15000) {
    const token = store.get('token');
    return axios.create({
        baseURL: getAgentApiPath(),
        timeout: timeoutMs,
        headers: {
            Authorization: token ? `Bearer ${token}` : undefined,
            'X-Machine-Id': MACHINE_ID,
            'X-Agent-Version': AGENT_VERSION,
            Accept: 'application/json',
            'Content-Type': 'application/json',
        },
    });
}

function uploadApi(timeoutMs = 120000) {
    const token = store.get('token');
    return axios.create({
        baseURL: getAgentApiPath(),
        timeout: timeoutMs,
        maxBodyLength: Infinity,
        maxContentLength: Infinity,
        headers: {
            Authorization: token ? `Bearer ${token}` : undefined,
            'X-Machine-Id': MACHINE_ID,
            Accept: 'application/json',
        },
    });
}

function api() {
    return jsonApi(15000);
}

function isAuthFailure(err) {
    const status = err?.response?.status;
    return status === 401 || status === 403 || err?.response?.data?.force_logout === true;
}

// ---------------------------------------------------------------------------
// Employee camera (opt-in). The camera NEVER starts by itself: only the Enable Camera button
// (renderer -> cameraPrepare -> getUserMedia -> cameraStarted) turns it on, and every path that
// ends attendance, signs out or quits turns it off again. Frames are streamed to the server for
// the President's live page only; nothing is recorded or saved here.
// ---------------------------------------------------------------------------
const CAMERA_PREF_KEY = 'cameraLastPreference'; // display only, never used to auto-start
let cameraArmed = false;  // user clicked Enable Camera and the permission flow is in progress
let cameraActive = false; // camera is live and streaming
let cameraUploadBusy = false;

function stopCamera(reason, { remote = true, userChoice = false } = {}) {
    const was = cameraActive || cameraArmed;
    cameraActive = false;
    cameraArmed = false;
    if (userChoice) store.set(CAMERA_PREF_KEY, 'off');
    if (!was) return;
    if (remote && store.get('token')) {
        // Fire and forget: the server also drops the camera when frames stop arriving.
        jsonApi(5000).post('/camera/stop', {}).catch(() => {});
    }
    if (win && !win.isDestroyed()) {
        try { win.webContents.setBackgroundThrottling?.(true); } catch (_) { /* older electron */ }
        win.webContents.send('camera-stop', { reason: reason || 'stopped' });
    }
}

// Camera policy. When the server says camera_required, the camera must be ON to start the timer
// (clock in / resume) and to keep it running. Only an employee approved by the President / Shobha
// to work with the camera OFF is exempt (the server then sends camera_required: false).
const CAMERA_REQUIRED_MESSAGE = 'Turn on your camera to start the timer. Only your President can approve working with the camera off.';
const CAMERA_GRACE_MS = 60 * 1000; // camera dropped while the timer runs: pause the timer after this
let cameraRequired = false;
let cameraMissingSince = 0;

function setCameraRequired(required) {
    const next = required === true;
    if (next === cameraRequired) return;
    cameraRequired = next;
    if (!cameraRequired) cameraMissingSince = 0;
    if (win && !win.isDestroyed()) {
        win.webContents.send('camera-policy', { required: cameraRequired, message: cameraRequired ? CAMERA_REQUIRED_MESSAGE : '' });
    }
}

function applyCameraAccess(data) {
    if (!data) return;
    if (typeof data.camera_required === 'boolean') setCameraRequired(data.camera_required);
    // The server paused the timer because the camera stayed off (backstop for the local check below).
    if (data.camera_paused === true) applyLocalPause('camera_off');
}

function forceRemoteSignOut(message) {
    stopCamera('signed_out');
    const hadSession = !!(store.get('token') || lastSessionMeta);
    store.delete('token');
    store.delete('user');
    lastSessionMeta = null;
    localStats = { active: 0, idle: 0, break: 0 };
    stopLiveWatchPoll();
    stopTracking();
    updateTray();
    updateTrayTooltip('Signed out');
    if (!hadSession) return;
    const payload = { message: message || 'You were signed out by an administrator.' };
    if (win && !win.isDestroyed()) {
        win.webContents.send('forced-sign-out', payload);
        win.show();
        win.focus();
    }
}

let config = {
    heartbeat_interval_seconds: 15,
    screenshot_interval_seconds: 60,
    idle_threshold_seconds: 30,
    idle_prompt_seconds: 31536000,
    idle_prompt_timeout_seconds: 60,
    screenshots_enabled: true,
    live_watch_enabled: true,
    live_fps: 5,
    live_quality: 55,
    agent_version: AGENT_VERSION,
    download_page_url: '',
    download_url: '',
    update_message: '',
};

function getApiBase() {
    const fromEnv = process.env.FIVECORE_API_URL;
    const fromStore = store.get('apiUrl');
    let base = (fromEnv || fromStore || 'https://inventory.5coremanagement.com').replace(/\/+$/, '');
    base = base.replace(/\/api$/i, '').replace(/\/attendance$/i, '');
    return base;
}

function getAgentApiPath() {
    return `${getApiBase()}/attendance/desktop-api`;
}

function isIgnoredProcess(name) {
    const n = String(name || '').toLowerCase().replace(/\.exe$/i, '');
    if (!n) return true;
    if (IGNORED_PROCESSES.has(n)) return true;
    return n.includes('5core') || n.includes('attendance');
}

function applyWindowResult(result) {
    const title = String(result?.title || '').trim();
    const process = String(result?.process || '').trim();
    if (!title && !process) {
        return false;
    }
    if (process && !isIgnoredProcess(process)) {
        lastKnownWindow = { title, process };
        lastLive = { title, process, app: process };
        return true;
    }
    // Keep useful titles even when the process is a host/shell we ignore.
    if (title) {
        const keptProcess = (process && !isIgnoredProcess(process))
            ? process
            : (lastKnownWindow.process || '');
        lastKnownWindow = { title, process: keptProcess || process };
        lastLive = {
            title,
            process: keptProcess || process || title,
            app: keptProcess || process || title,
        };
        return true;
    }
    return false;
}

const MAC_ACTIVE_WINDOW_SCRIPT = `
tell application "System Events"
    set frontApp to first application process whose frontmost is true
    set appName to name of frontApp
    set windowTitle to ""
    try
        set windowTitle to name of front window of frontApp
    end try
    return windowTitle & "|||" & appName
end tell
`.trim();

function runOsascript(source) {
    return new Promise((resolve, reject) => {
        const child = spawn('osascript', []);
        const out = [];
        const err = [];
        const timer = setTimeout(() => {
            child.kill('SIGKILL');
            reject(new Error('osascript timeout'));
        }, 5000);
        child.stdout.on('data', (d) => out.push(d));
        child.stderr.on('data', (d) => err.push(d));
        child.on('error', (e) => {
            clearTimeout(timer);
            reject(e);
        });
        child.on('close', (code) => {
            clearTimeout(timer);
            if (code === 0) resolve(Buffer.concat(out).toString('utf8'));
            else reject(new Error(Buffer.concat(err).toString('utf8') || `osascript exited ${code}`));
        });
        child.stdin.end(source);
    });
}

async function getActiveWindow() {
    if (process.platform === 'darwin') {
        try {
            const stdout = await runOsascript(MAC_ACTIVE_WINDOW_SCRIPT);
            const parts = String(stdout || '').trim().split('|||');
            return { title: (parts[0] || '').trim(), process: (parts[1] || '').trim() };
        } catch {
            return { title: lastKnownWindow.title || '', process: lastKnownWindow.process || '' };
        }
    }
    if (process.platform !== 'win32') {
        return { title: '', process: '' };
    }
    try {
        const encoded = Buffer.from(ACTIVE_WINDOW_PS, 'utf16le').toString('base64');
        const { stdout } = await execFileAsync(
            'powershell.exe',
            ['-NoProfile', '-NonInteractive', '-WindowStyle', 'Hidden', '-ExecutionPolicy', 'Bypass', '-EncodedCommand', encoded],
            { timeout: 6000, windowsHide: true }
        );
        const parts = String(stdout || '').trim().split('|||');
        return { title: parts[0] || '', process: parts[1] || '' };
    } catch {
        // Dev / unpacked fallback
        try {
            const script = path.join(__dirname, 'scripts', 'get-active-window.ps1');
            const { stdout } = await execFileAsync(
                'powershell.exe',
                ['-NoProfile', '-NonInteractive', '-WindowStyle', 'Hidden', '-ExecutionPolicy', 'Bypass', '-File', script],
                { timeout: 6000, windowsHide: true }
            );
            const parts = String(stdout || '').trim().split('|||');
            return { title: parts[0] || '', process: parts[1] || '' };
        } catch {
            return { title: lastKnownWindow.title || '', process: lastKnownWindow.process || '' };
        }
    }
}

// ---------------------------------------------------------------------------------------------
// Keystroke / mouse-click counting.
// Only COUNTS are kept: which key was pressed is never read, stored or sent. Counting runs only
// while a session is active (clocked in and not on break), and the counters are reset after
// every heartbeat. Lets the server tell real work (typing, clicking) from a mouse jiggler or other
// input simulator that keeps the OS "not idle" without any real interaction.
// ---------------------------------------------------------------------------------------------
let uIOhook = null;
let inputHookRunning = false;
let inputHookAlive = false;           // set once ANY input event has been seen, proves the hook works
let keystrokeCount = 0;
let mouseClickCount = 0;
const keysDown = new Set();

function loadInputHook() {
    if (uIOhook) return uIOhook;
    try {
        ({ uIOhook } = require('uiohook-napi'));
    } catch (e) {
        console.error('input hook unavailable', e.message);
        uIOhook = null;
    }
    return uIOhook;
}

function sessionCountsInput() {
    return !!lastSessionMeta && lastSessionMeta.status === 'active' && activityState !== 'break';
}

function startInputCounting() {
    if (inputHookRunning) return;
    const hook = loadInputHook();
    if (!hook) return;

    // macOS only delivers global input events to apps trusted for Accessibility. Keep asking
    // until it is granted; a one-time prompt stays denied forever after an update or re-sign.
    if (process.platform === 'darwin') {
        try {
            if (!systemPreferences.isTrustedAccessibilityClient(true)) return;
        } catch {
            return;
        }
    }

    try {
        hook.removeAllListeners();
        hook.on('keydown', (e) => {
            inputHookAlive = true;
            if (!sessionCountsInput()) return;
            // A held key auto-repeats keydown; count each physical press once.
            if (keysDown.has(e.keycode)) return;
            if (keysDown.size > 30) keysDown.clear();
            keysDown.add(e.keycode);
            keystrokeCount += 1;
        });
        hook.on('keyup', (e) => { keysDown.delete(e.keycode); });
        hook.on('mousedown', () => {
            inputHookAlive = true;
            if (sessionCountsInput()) mouseClickCount += 1;
        });
        hook.on('mousemove', () => { inputHookAlive = true; });
        hook.on('wheel', () => { inputHookAlive = true; });
        hook.start();
        inputHookRunning = true;
    } catch (e) {
        console.error('input hook failed to start', e.message);
        inputHookRunning = false;
    }
}

function stopInputCounting() {
    if (!uIOhook || !inputHookRunning) return;
    try {
        uIOhook.stop();
    } catch (e) {
        console.error('input hook failed to stop', e.message);
    }
    uIOhook.removeAllListeners();
    inputHookRunning = false;
    inputHookAlive = false;
    keysDown.clear();
    keystrokeCount = 0;
    mouseClickCount = 0;
}

// Counts since the last heartbeat, or {} when counting is not available on this machine.
function takeInputCounts() {
    if (!inputHookRunning || !inputHookAlive) return {};
    const counts = {
        input_tracked: true,
        keystroke_count: Math.min(9999, keystrokeCount),
        mouse_click_count: Math.min(9999, mouseClickCount),
    };
    keystrokeCount = 0;
    mouseClickCount = 0;
    return counts;
}

// A heartbeat that did not reach the server must not lose its counts.
function restoreInputCounts(counts) {
    if (!counts || !counts.input_tracked) return;
    keystrokeCount += counts.keystroke_count || 0;
    mouseClickCount += counts.mouse_click_count || 0;
}

async function pollActiveWindow() {
    const result = await getActiveWindow();
    if (!applyWindowResult(result) && lastKnownWindow.process) {
        lastLive = { ...lastKnownWindow, app: lastKnownWindow.process };
    }
}

async function captureScreenshot() {
    const displays = screen.getAllDisplays();
    if (!displays.length) return null;

    const minX = Math.min(...displays.map((d) => d.bounds.x));
    const minY = Math.min(...displays.map((d) => d.bounds.y));
    const maxX = Math.max(...displays.map((d) => d.bounds.x + d.bounds.width));
    const maxY = Math.max(...displays.map((d) => d.bounds.y + d.bounds.height));
    const totalW = maxX - minX;
    const totalH = maxY - minY;

    const scale = Math.min(1, 3840 / totalW, 2160 / totalH);
    const outW = Math.max(1, Math.round(totalW * scale));
    const outH = Math.max(1, Math.round(totalH * scale));

    const thumbW = Math.max(...displays.map((d) => d.size.width));
    const thumbH = Math.max(...displays.map((d) => d.size.height));

    const sources = await desktopCapturer.getSources({
        types: ['screen'],
        thumbnailSize: { width: thumbW, height: thumbH },
    });

    const canvas = Buffer.alloc(outW * outH * 4, 15);

    for (const display of displays) {
        const source = sources.find((s) => s.display_id === String(display.id))
            || sources[displays.indexOf(display)];
        if (!source?.thumbnail || source.thumbnail.isEmpty()) continue;

        const bmp = source.thumbnail.toBitmap();
        const sz = source.thumbnail.getSize();
        const dx = Math.round((display.bounds.x - minX) * scale);
        const dy = Math.round((display.bounds.y - minY) * scale);
        const dw = Math.round(display.bounds.width * scale);
        const dh = Math.round(display.bounds.height * scale);
        blitBitmap(canvas, outW, outH, bmp, sz.width, sz.height, dx, dy, dw, dh);
    }

    return nativeImage.createFromBitmap(canvas, { width: outW, height: outH }).toJPEG(75);
}

async function captureLiveFrame() {
    const displays = screen.getAllDisplays();
    const primary = screen.getPrimaryDisplay() || displays[0];
    if (!primary) return null;

    const quality = Math.max(30, Math.min(80, Number(config.live_quality) || 55));
    const maxW = 1280;
    const maxH = 720;
    const scale = Math.min(1, maxW / primary.size.width, maxH / primary.size.height);
    const thumbW = Math.max(320, Math.round(primary.size.width * scale));
    const thumbH = Math.max(180, Math.round(primary.size.height * scale));

    const sources = await desktopCapturer.getSources({
        types: ['screen'],
        thumbnailSize: { width: thumbW, height: thumbH },
    });
    const source = sources.find((s) => s.display_id === String(primary.id)) || sources[0];
    if (!source?.thumbnail || source.thumbnail.isEmpty()) return null;

    return source.thumbnail.toJPEG(quality);
}

function applyLiveWatch(liveWatch) {
    if (liveWatch?.force_logout) {
        forceRemoteSignOut(liveWatch.message);
        return;
    }
    if (config.live_watch_enabled === false) {
        liveStreaming = false;
        return;
    }
    if (!liveWatch) return;
    const fps = Math.max(1, Math.min(8, Number(liveWatch.fps || config.live_fps) || 5));
    liveFrameDelayMs = Math.round(1000 / fps);
    if (liveWatch.quality) {
        config.live_quality = liveWatch.quality;
    }
    // Monitoring only runs on the clock: never stream (or capture) while there is no active
    // session on this machine, even if a viewer is asking for live video.
    const requested = !!liveWatch.requested && isOnDuty();
    if (requested && !liveStreaming) {
        liveStreaming = true;
        sendLiveFrame().catch(() => {});
        sendScreenshot().catch(() => {});
    } else if (!requested && liveStreaming) {
        liveStreaming = false;
        restartScreenshotTimer();
    } else if (!requested) {
        liveStreaming = false;
    }
}

async function pollLiveCommand() {
    if (!store.get('token')) return;
    try {
        const { data } = await jsonApi(8000).get('/live-command', {
            params: { agent_version: AGENT_VERSION },
        });
        if (data?.force_logout) {
            forceRemoteSignOut(data.message);
            return;
        }
        if (data?.config) {
            const previousInterval = Number(config.screenshot_interval_seconds) || 60;
            config = { ...config, ...data.config };
            if ((Number(config.screenshot_interval_seconds) || 60) !== previousInterval) {
                applyScreenshotIntervalFromConfig();
            }
        }
        applyLiveWatch(data?.live_watch);
        applyCameraAccess(data);
    } catch (err) {
        if (isAuthFailure(err)) {
            forceRemoteSignOut(err.response?.data?.message);
        }
    }
}

function isOnDuty() {
    return !!(lastSessionMeta && lastSessionMeta.status === 'active');
}

async function sendLiveFrame() {
    if (!liveStreaming || liveStreamBusy || !store.get('token')) return;
    if (!isOnDuty()) {
        liveStreaming = false;
        return;
    }
    liveStreamBusy = true;
    try {
        const buf = await captureLiveFrame();
        if (buf) {
            const form = new FormData();
            form.append('frame', buf, { filename: 'live.jpg', contentType: 'image/jpeg' });
            form.append('window_title', lastLive.title || '');
            form.append('app_name', lastLive.process || '');
            const { data } = await uploadApi(20000).post('/live-frame', form, { headers: form.getHeaders() });
            applyLiveWatch(data?.live_watch);
        }
    } catch (e) {
        console.error('live frame failed', e.message);
    } finally {
        liveStreamBusy = false;
        if (liveStreaming) {
            setTimeout(() => { sendLiveFrame().catch(() => {}); }, liveFrameDelayMs);
        }
    }
}

function screenshotIntervalMs() {
    // Stored attendance shots stay at the configured cadence. Live view uses /live-frame.
    return Math.max(30000, (Number(config.screenshot_interval_seconds) || 60) * 1000);
}

function restartScreenshotTimer(ms) {
    if (screenshotTimer) { clearInterval(screenshotTimer); screenshotTimer = null; }
    if (!lastSessionMeta || lastSessionMeta.status !== 'active') return;
    const interval = ms || screenshotIntervalMs();
    screenshotTimer = setInterval(() => { sendScreenshot().catch(() => {}); }, interval);
}

function applyScreenshotIntervalFromConfig() {
    if (!screenshotTimer) return;
    restartScreenshotTimer();
}

function startLiveWatchPoll() {
    if (liveWatchTimer) return;
    liveWatchTimer = setInterval(() => { pollLiveCommand().catch(() => {}); }, 1000);
    pollLiveCommand().catch(() => {});
}

function stopLiveWatchPoll() {
    if (liveWatchTimer) { clearInterval(liveWatchTimer); liveWatchTimer = null; }
    liveStreaming = false;
}

function blitBitmap(dst, dstW, dstH, src, srcW, srcH, dx, dy, targetW, targetH) {
    const scaleX = srcW / Math.max(1, targetW);
    const scaleY = srcH / Math.max(1, targetH);
    for (let y = 0; y < targetH; y += 1) {
        for (let x = 0; x < targetW; x += 1) {
            const tx = dx + x;
            const ty = dy + y;
            if (tx < 0 || ty < 0 || tx >= dstW || ty >= dstH) continue;
            const sx = Math.min(srcW - 1, Math.floor(x * scaleX));
            const sy = Math.min(srcH - 1, Math.floor(y * scaleY));
            const si = (sy * srcW + sx) * 4;
            const di = (ty * dstW + tx) * 4;
            dst[di] = src[si];
            dst[di + 1] = src[si + 1];
            dst[di + 2] = src[si + 2];
            dst[di + 3] = 255;
        }
    }
}

function todayPayload() {
    return {
        active_seconds: dailyStats.active,
        idle_seconds: dailyStats.idle,
        break_seconds: dailyStats.break,
        date: dailyStats.date,
        date_label: dailyStats.date_label,
    };
}

function mergeServerStats(data) {
    if (data.active_seconds !== undefined) {
        localStats.active = Math.max(localStats.active, data.active_seconds);
        lastSessionStats.active_seconds = localStats.active;
    }
    if (data.idle_seconds !== undefined) {
        localStats.idle = Math.max(localStats.idle, data.idle_seconds);
        lastSessionStats.idle_seconds = localStats.idle;
    }
    if (data.break_seconds !== undefined) {
        localStats.break = Math.max(localStats.break, data.break_seconds);
        lastSessionStats.break_seconds = localStats.break;
    }
    if (data.activity_state) {
        // Don't let a stale server "working" wipe local idle while the machine is still idle.
        const systemIdle = powerMonitor.getSystemIdleTime();
        const idleAt = config.idle_threshold_seconds || 30;
        if (!(data.activity_state === 'working' && activityState === 'idle' && systemIdle >= idleAt)) {
            activityState = data.activity_state;
        }
    }
    if (data.today) {
        dailyStats.active = Math.max(dailyStats.active, data.today.active_seconds ?? 0);
        dailyStats.idle = Math.max(dailyStats.idle, data.today.idle_seconds ?? 0);
        dailyStats.break = Math.max(dailyStats.break, data.today.break_seconds ?? 0);
        dailyStats.date = data.today.date ?? dailyStats.date;
        dailyStats.date_label = data.today.date_label ?? dailyStats.date_label;
    }
    if (lastSessionMeta) {
        lastSessionMeta = {
            ...lastSessionMeta,
            active_seconds: localStats.active,
            idle_seconds: localStats.idle,
            break_seconds: localStats.break,
            activity_state: activityState,
        };
    }
}

function pushTodayToRenderer() {
    if (!win || win.isDestroyed()) return;
    win.webContents.send('today-update', todayPayload());
}

function pushStatsToUi() {
    if (!win || win.isDestroyed()) return;
    const systemIdle = powerMonitor.getSystemIdleTime();
    win.webContents.send('stats-update', {
        title: lastLive.title,
        process: lastLive.process,
        app: lastLive.process,
        idle_seconds: systemIdle,
        idle_threshold_seconds: config.idle_threshold_seconds || 30,
        activity_state: activityState,
        session: lastSessionMeta,
        active_seconds: localStats.active,
        idle_seconds_total: localStats.idle,
        break_seconds: localStats.break,
        started_at: lastSessionMeta?.started_at,
        today: {
            active_seconds: dailyStats.active,
            idle_seconds: dailyStats.idle,
            break_seconds: dailyStats.break,
            date: dailyStats.date,
            date_label: dailyStats.date_label,
        },
    });
}

function tickLocalStats() {
    if (!lastSessionMeta) return;

    // Re-evaluate idle every second so the timer turns red promptly.
    if (lastSessionMeta.status === 'active' && activityState !== 'break') {
        checkIdleState();
    }

    if (lastSessionMeta.status === 'paused' || activityState === 'break') {
        localStats.break += 1;
        dailyStats.break += 1;
        pushStatsToUi();
        return;
    }

    if (lastSessionMeta.status !== 'active') return;

    if (activityState === 'idle') {
        localStats.idle += 1;
        dailyStats.idle += 1;
    } else {
        localStats.active += 1;
        dailyStats.active += 1;
    }
    saveSessionTotals();
    pushStatsToUi();
}

// The session totals counted by the local one-second ticker. Sent with every heartbeat, pause and
// clock-out; the server keeps max(stored, reported), so a failed, delayed or duplicated request can
// neither lose nor double-count worked time and the stored total matches what the user saw.
function sessionTotals() {
    if (!lastSessionMeta) return {};
    return {
        active_total_seconds: Math.max(0, Math.round(localStats.active)),
        idle_total_seconds: Math.max(0, Math.round(localStats.idle)),
    };
}

function setActivityState(next) {
    if (activityState === next) return;
    activityState = next;
    if (lastSessionMeta) {
        lastSessionMeta.activity_state = next;
    }
    if (next === 'idle') {
        speedTest.stop();
        updateTrayTooltip('IDLE');
    } else if (next === 'working') {
        updateTrayTooltip('Tracking active');
    } else if (next === 'break') {
        updateTrayTooltip('On break');
    }
    sendHeartbeat(true).catch(() => {});
    pushStatsToUi();
    updateTray();
}

/**
 * Idle is shown in the main timer UI only — no separate popup window.
 * When system idle exceeds the threshold, mark idle; when activity returns, resume working.
 */
// ---------------------------------------------------------------------------------------------
// Auto clock-out after a long stretch without keyboard / mouse input.
// The SERVER does the clock-out (on the heartbeat that reports the idle time, backdated to the last
// activity) so it also works if this app misses it; the app warns first and then reflects it.
// Limits come from the server (config.auto_logout_idle_seconds / auto_logout_warn_seconds).
// ---------------------------------------------------------------------------------------------
let autoLogoutWarned = false;
let autoLogoutRequested = false;

function notifyUser(title, body) {
    try {
        if (Notification.isSupported()) new Notification({ title, body }).show();
    } catch (e) {
        console.error('notification failed', e.message);
    }
}

function watchAutoLogout(systemIdle) {
    const limit = Number(config.auto_logout_idle_seconds) || 0;
    if (limit <= 0) {
        autoLogoutWarned = false;
        autoLogoutRequested = false;
        return;
    }
    const warnBefore = Math.max(0, Number(config.auto_logout_warn_seconds) || 0);

    if (systemIdle < limit - warnBefore) {
        autoLogoutWarned = false;
    } else if (systemIdle < limit && !autoLogoutWarned) {
        autoLogoutWarned = true;
        const left = Math.max(1, Math.round(limit - systemIdle));
        notifyUser(
            'Still there?',
            `No activity detected. You will be clocked out in about ${left} seconds. Move the mouse or press a key to stay clocked in.`,
        );
    }

    if (systemIdle < limit) {
        autoLogoutRequested = false;
    } else if (!autoLogoutRequested) {
        // Report right away rather than waiting for the next scheduled heartbeat.
        autoLogoutRequested = true;
        sendHeartbeat(true).catch(() => {});
    }
}

/** The server clocked this user out for inactivity: stop tracking and tell them why. */
function handleAutoClockOut(data) {
    const message = data?.message || 'You were clocked out automatically after a period without activity.';
    lastSessionMeta = null;
    localStats = { active: 0, idle: 0, break: 0 };
    store.delete(SAVED_TOTALS_KEY);
    if (data?.today) {
        dailyStats = {
            active: data.today.active_seconds ?? 0,
            idle: data.today.idle_seconds ?? 0,
            break: data.today.break_seconds ?? 0,
            date: data.today.date ?? '',
            date_label: data.today.date_label ?? '',
        };
    }
    autoLogoutWarned = false;
    autoLogoutRequested = false;
    stopCamera('auto_clock_out');
    stopTracking();
    updateTray();
    updateTrayTooltip('Clocked out (inactive)');
    pushTodayToRenderer();
    pushStatsToUi();
    notifyUser('Clocked out', message);
    if (win && !win.isDestroyed()) {
        win.webContents.send('auto-clock-out', { message });
        win.show();
    }
}

function checkIdleState() {
    if (!lastSessionMeta || lastSessionMeta.status !== 'active') return;
    if (activityState === 'break') return;

    const systemIdle = powerMonitor.getSystemIdleTime();
    watchAutoLogout(systemIdle);
    // v1.3+: use idle_threshold only. (idle_prompt_seconds is legacy for old installs.)
    const idleAt = config.idle_threshold_seconds || 30;

    if (systemIdle >= idleAt) {
        if (activityState === 'working') {
            setActivityState('idle');
        }
        return;
    }

    if (activityState === 'idle') {
        setActivityState('working');
    }
}

function parseVersionParts(version) {
    return String(version || '0')
        .replace(/^v/i, '')
        .split(/[.+-]/)
        .map((part) => parseInt(part, 10) || 0);
}

/** @returns {number} positive if a > b, negative if a < b, 0 if equal */
function compareVersions(a, b) {
    const left = parseVersionParts(a);
    const right = parseVersionParts(b);
    const len = Math.max(left.length, right.length);
    for (let i = 0; i < len; i += 1) {
        const x = left[i] || 0;
        const y = right[i] || 0;
        if (x > y) return 1;
        if (x < y) return -1;
    }
    return 0;
}

function pushUpdateToUi(payload, { forceShow = false } = {}) {
    if (!win || win.isDestroyed()) return;
    lastUpdatePayload = payload;
    // Never cover the pause, resume or clock-out controls during an existing shift.
    const required = !!payload?.required && !lastSessionMeta;
    const duringShift = !!payload?.required && !!lastSessionMeta;
    // Always send — renderer shows a small banner even when the modal is snoozed.
    win.webContents.send('update-available', {
        ...(payload || { available: false }),
        required,
        force_show: required || (forceShow && !duringShift),
        snoozed: duringShift || (!required && !forceShow && !!payload && Date.now() < Number(store.get('updateSnoozeUntil') || 0)),
    });
}

let lastUpdateWindowAt = 0;
const UPDATE_WINDOW_COOLDOWN_MS = 30 * 60 * 1000;

function applyAgentUpdateInfo(update, { forceShow = false, bringToFront = true } = {}) {
    if (!update) {
        pushUpdateToUi(null);
        return null;
    }

    const remoteVersion = update.latest_version || config.agent_version || '';
    if (!remoteVersion || compareVersions(remoteVersion, AGENT_VERSION) <= 0) {
        pushUpdateToUi(null);
        return null;
    }

    if (update.download_page_url) config.download_page_url = update.download_page_url;
    if (update.download_url) config.download_url = update.download_url;
    if (update.message) config.update_message = update.message;
    config.agent_version = remoteVersion;

    const payload = {
        available: true,
        required: update.required === true || (!!config.minimum_agent_version
            && compareVersions(config.minimum_agent_version, AGENT_VERSION) > 0),
        current_version: AGENT_VERSION,
        latest_version: remoteVersion,
        download_page_url: config.download_page_url || `${getApiBase()}/attendance/agent`,
        download_url: config.download_url || `${getApiBase()}/attendance/agent/download`,
        message: config.update_message
            || update.message
            || 'A new version of 5Core Attendance is available. Run the installer to update — no uninstall needed.',
    };

    const snoozeUntil = Number(store.get('updateSnoozeUntil') || 0);
    const snoozed = payload.required ? !!lastSessionMeta : !forceShow && Date.now() < snoozeUntil;
    // Bring the window forward only for callers that are not themselves part of showing the window
    // (showWindow -> fetchSessionState -> applyAgentUpdateInfo -> showWindow looped forever), and
    // at most once per cooldown so a pending update cannot keep stealing focus from other apps.
    if (!snoozed && bringToFront && Date.now() - lastUpdateWindowAt >= UPDATE_WINDOW_COOLDOWN_MS) {
        lastUpdateWindowAt = Date.now();
        showWindow();
    }
    pushUpdateToUi(payload, { forceShow: forceShow || !snoozed });
    updateTrayTooltip(`Update available (v${remoteVersion})`);
    return payload;
}

async function checkForUpdate({ forceShow = false, bringToFront = true } = {}) {
    try {
        if (store.get('token')) {
            await refreshConfig();
            return applyAgentUpdateInfo({
                available: compareVersions(config.agent_version || '', AGENT_VERSION) > 0,
                latest_version: config.agent_version || '',
                download_page_url: config.download_page_url || '',
                download_url: config.download_url || '',
                message: config.update_message || '',
            }, { forceShow, bringToFront });
        }

        if (!getApiBase()) return null;

        const { data } = await axios.get(`${getAgentApiPath()}/ping`, { timeout: 8000 });
        if (data?.version) {
            config.agent_version = data.version;
            config.download_page_url = data.download_page_url || config.download_page_url;
            config.download_url = data.download_url || config.download_url;
            config.update_message = data.update_message || config.update_message;
        }
        return applyAgentUpdateInfo({
            available: compareVersions(data?.version || '', AGENT_VERSION) > 0,
            latest_version: data?.version || '',
            download_page_url: data?.download_page_url || '',
            download_url: data?.download_url || '',
            message: data?.update_message || '',
        }, { forceShow, bringToFront });
    } catch (_) {
        return null;
    }
}

function scheduleUpdateChecks() {
    if (updateCheckTimer) clearInterval(updateCheckTimer);
    updateCheckTimer = setInterval(() => {
        checkForUpdate().catch(() => {});
    }, 6 * 60 * 60 * 1000);
}

const speedTest = createSpeedTest(jsonApi, sessionId =>
    isOnDuty() && lastSessionMeta.id === sessionId && activityState === 'working'
    && powerMonitor.getSystemIdleTime() < (config.idle_threshold_seconds || 30)
);

function stopMonitoring() {
    speedTest.stop();
    if (heartbeatTimer) { clearInterval(heartbeatTimer); heartbeatTimer = null; }
    if (screenshotTimer) { clearInterval(screenshotTimer); screenshotTimer = null; }
    if (windowPollTimer) { clearInterval(windowPollTimer); windowPollTimer = null; }
    if (idleCheckTimer) { clearInterval(idleCheckTimer); idleCheckTimer = null; }
    stopInputCounting();
}

function stopTracking() {
    stopMonitoring();
    if (uiTickTimer) { clearInterval(uiTickTimer); uiTickTimer = null; }
    updateTrayTooltip('Not tracking');
}

async function sendHeartbeat(force = false) {
    if (!store.get('token')) return;
    if (!lastSessionMeta || lastSessionMeta.status !== 'active') return;

    const now = Date.now();
    const elapsed = Math.max(1, Math.min(120, Math.round((now - lastHeartbeatSentAt) / 1000)));
    if (!force && elapsed < 5) return;
    // One heartbeat waiting is enough: it reads the latest state and totals when it runs.
    if (heartbeatQueued) return;
    heartbeatQueued = true;
    lastHeartbeatSentAt = now;

    return enqueueApi(async () => {
        heartbeatQueued = false;
        if (!lastSessionMeta || lastSessionMeta.status !== 'active') return;
        let inputCounts = {};
        try {
            await pollActiveWindow();
            const systemIdle = powerMonitor.getSystemIdleTime();
            const idleAt = config.idle_threshold_seconds || 30;
            const isWorking = activityState === 'working' && systemIdle < idleAt;
            inputCounts = takeInputCounts();

            const { data } = await jsonApi(20000).post('/heartbeat', {
                ...inputCounts,
                is_active: isWorking,
                activity_state: activityState,
                idle_seconds: systemIdle,
                elapsed_seconds: elapsed,
                ...sessionTotals(),
                window_title: lastLive.title,
                app_name: lastLive.process,
                process_name: lastLive.process,
                agent_version: AGENT_VERSION,
            });

            if (data?.force_logout) {
                forceRemoteSignOut(data.message);
                return;
            }
            if (data?.auto_logout) {
                handleAutoClockOut(data);
                return;
            }
            // Clocked out / paused while this heartbeat was in flight.
            if (!lastSessionMeta || lastSessionMeta.status !== 'active') return;

            mergeServerStats(data);
            if (data.config) {
                const previousInterval = Number(config.screenshot_interval_seconds) || 60;
                config = { ...config, ...data.config };
                if ((Number(config.screenshot_interval_seconds) || 60) !== previousInterval) {
                    applyScreenshotIntervalFromConfig();
                }
            }
            applyLiveWatch(data.live_watch);
            applyCameraAccess(data);
            if (data.agent_update) {
                applyAgentUpdateInfo(data.agent_update);
            }
            if (isWorking && data.ok && data.activity_state === 'working' && !data.paused && !data.camera_paused) {
                // Separate from the heartbeat queue so clock actions never wait for the transfer.
                void speedTest.check(data.session_id);
            } else {
                speedTest.stop();
            }
            // Keep local idle in sync when server classifies idle from OS idle time.
            if (data.activity_state === 'idle' && activityState === 'working' && lastSessionMeta?.status === 'active') {
                const systemIdle = powerMonitor.getSystemIdleTime();
                const idleAt = config.idle_threshold_seconds || 30;
                if (systemIdle >= idleAt) {
                    activityState = 'idle';
                    lastSessionMeta.activity_state = 'idle';
                }
            }
            pushStatsToUi();
        } catch (e) {
            restoreInputCounts(inputCounts);
            if (isAuthFailure(e)) {
                forceRemoteSignOut(e.response?.data?.message);
                return;
            }
            console.error('heartbeat failed', e.message);
        }
    });
}

async function sendScreenshot() {
    if (!store.get('token') || !config.screenshots_enabled) return;
    if (!lastSessionMeta || lastSessionMeta.status !== 'active') return;
    // Own lane: a slow upload must not hold up heartbeats or clock actions.
    if (screenshotInFlight) return;
    screenshotInFlight = true;

    return (async () => {
        try {
            await pollActiveWindow();
            const buf = await captureScreenshot();
            if (!buf) return;
            const idle = powerMonitor.getSystemIdleTime();
            const form = new FormData();
            form.append('screenshot', buf, { filename: 'screen.jpg', contentType: 'image/jpeg' });
            form.append('window_title', lastLive.title);
            form.append('app_name', lastLive.process);
            form.append('idle_seconds', String(idle));
            form.append('activity_state', activityState);
            await uploadApi(120000).post('/screenshot', form, { headers: form.getHeaders() });
        } catch (e) {
            console.error('screenshot failed', e.message);
        } finally {
            screenshotInFlight = false;
        }
    })();
}

async function refreshConfig() {
    try {
        const { data } = await enqueueApi(() => jsonApi(10000).get('/config'));
        if (data.config) config = { ...config, ...data.config };
        return data?.config || null;
    } catch (_) {
        return null;
    }
}

function resetLocalStats(session, today) {
    // Same session still running (window re-opened, resume, periodic refresh): the server total lags
    // behind the local ticker by whatever is still pending, so never let it pull the timer backwards.
    const sameSession = !!(session && lastSessionMeta && session.id && session.id === lastSessionMeta.id);
    lastSessionMeta = session;
    if (session?.started_at) {
        sessionStartedAtMs = new Date(session.started_at).getTime();
    }
    const keep = (local, server) => (sameSession ? Math.max(local, server) : server);
    localStats.active = keep(localStats.active, session?.active_seconds || 0);
    localStats.idle = keep(localStats.idle, session?.idle_seconds || 0);
    localStats.break = keep(localStats.break, session?.break_seconds || 0);

    // App was restarted mid-session: pick up the ticker totals saved before it quit.
    const restored = { active: 0, idle: 0, break: 0 };
    const saved = sameSession ? null : savedTotalsFor(session?.id);
    if (saved) {
        const wallSeconds = sessionStartedAtMs ? Math.max(0, (Date.now() - sessionStartedAtMs) / 1000) : Infinity;
        for (const k of ['active', 'idle', 'break']) {
            const value = Math.min(Number(saved[k]) || 0, wallSeconds);
            if (value > localStats[k]) {
                restored[k] = value - localStats[k];
                localStats[k] = value;
            }
        }
    } else if (!session?.id) {
        store.delete(SAVED_TOTALS_KEY);
    }

    if (today != null) {
        const sameDay = sameSession && dailyStats.date && dailyStats.date === (today.date ?? '');
        dailyStats = {
            active: sameDay ? Math.max(dailyStats.active, today.active_seconds ?? 0) : (today.active_seconds ?? 0) + restored.active,
            idle: sameDay ? Math.max(dailyStats.idle, today.idle_seconds ?? 0) : (today.idle_seconds ?? 0) + restored.idle,
            break: sameDay ? Math.max(dailyStats.break, today.break_seconds ?? 0) : (today.break_seconds ?? 0) + restored.break,
            date: today.date ?? '',
            date_label: today.date_label ?? '',
        };
    }
    saveSessionTotals(true);
    if (!session) {
        activityState = 'off';
    } else {
        activityState = session.activity_state
            || (session.status === 'paused' ? 'break' : 'working');
    }
    if (!isOnDuty()) {
        liveStreaming = false;
    }
    lastHeartbeatSentAt = Date.now();
}

function startTracking() {
    if (trackingStarting || heartbeatTimer) return;
    trackingStarting = true;
    stopTracking();
    trackingStarting = false;

    refreshConfig().catch(() => {});

    const hb = (config.heartbeat_interval_seconds || 15) * 1000;

    pollActiveWindow().catch(() => {});
    windowPollTimer = setInterval(() => { pollActiveWindow().catch(() => {}); }, 3000);
    heartbeatTimer = setInterval(() => { sendHeartbeat().catch(() => {}); }, hb);
    restartScreenshotTimer();
    idleCheckTimer = setInterval(checkIdleState, 2000);
    uiTickTimer = setInterval(tickLocalStats, 1000);
    startInputCounting();

    setTimeout(() => { sendHeartbeat(true).catch(() => {}); }, 1500);
    setTimeout(() => { sendScreenshot().catch(() => {}); }, 800);

    startLiveWatchPoll();
    updateTrayTooltip('Tracking active');
}

async function fetchSessionState() {
    if (!store.get('token')) {
        return { loggedIn: false };
    }
    try {
        const { data } = await enqueueApi(() => jsonApi(15000).get('/status', {
            params: { agent_version: AGENT_VERSION },
        }));
        if (!data || typeof data !== 'object') {
            throw new Error('Server returned an invalid response. Check the server URL.');
        }
        const session = data.session ?? null;
        if (data.today != null) {
            resetLocalStats(session, data.today);
        } else {
            resetLocalStats(session, null);
        }
        if (data.config) config = { ...config, ...data.config };
        applyLiveWatch(data.live_watch);
        applyCameraAccess(data);
        startLiveWatchPoll();
        if (session?.status === 'active') {
            startTracking();
        } else {
            stopTracking();
        }
        const today = todayPayload();
        pushTodayToRenderer();
        pushStatsToUi();
        if (data.agent_update) {
            applyAgentUpdateInfo(data.agent_update, { forceShow: true, bringToFront: false });
        } else {
            checkForUpdate({ forceShow: true, bringToFront: false }).catch(() => {});
        }
        updateTray();
        return {
            loggedIn: true,
            user: store.get('user'),
            session,
            today,
            live: { ...lastLive, today },
            config: data.config || config,
            agent_version: AGENT_VERSION,
        };
    } catch (err) {
        const status = err.response?.status;
        const message = err.response?.data?.message
            || (status === 401 ? 'Session expired. Please sign in again.' : null)
            || (err.code === 'ECONNREFUSED' ? 'Cannot reach server. Is Laravel running?' : null)
            || err.message
            || 'Could not load session';
        if (status === 401 || status === 403 || err.response?.data?.force_logout) {
            forceRemoteSignOut(message);
            return { loggedIn: false, error: message };
        }
        const today = todayPayload();
        return {
            loggedIn: !!store.get('token'),
            user: store.get('user'),
            session: lastSessionMeta,
            today,
            live: { ...lastLive, today },
            error: message,
        };
    }
}

function isLoggedIn() {
    return !!store.get('token');
}

function isClockOn() {
    const status = lastSessionMeta?.status;
    return isLoggedIn() && (status === 'active' || status === 'paused');
}

// Green means "being tracked right now": only an active session that is not on break.
// Break, clocked out and signed out are all red; idle-on-the-clock is amber.
function statusPresence() {
    if (!isLoggedIn()) {
        return { on: false, tone: 'off', label: 'Logged off' };
    }
    const status = lastSessionMeta?.status;
    if (status === 'paused' || (status === 'active' && activityState === 'break')) {
        return { on: false, tone: 'off', label: 'On break' };
    }
    if (status === 'active') {
        if (activityState === 'idle') {
            return { on: true, tone: 'idle', label: 'Idle' };
        }
        return { on: true, tone: 'working', label: 'Working' };
    }

    return { on: false, tone: 'off', label: 'Off duty' };
}

function makeStatusCircleIcon(rgb, size) {
    const buf = Buffer.alloc(size * size * 4, 0);
    const cx = (size - 1) / 2;
    const cy = (size - 1) / 2;
    const radius = size * 0.42;
    const inner = Math.max(1, radius - Math.max(1, size * 0.08));
    const [r, g, b] = rgb;
    for (let y = 0; y < size; y += 1) {
        for (let x = 0; x < size; x += 1) {
            const dx = x - cx;
            const dy = y - cy;
            const dist = Math.sqrt((dx * dx) + (dy * dy));
            let alpha = 0;
            if (dist <= inner) {
                alpha = 255;
            } else if (dist <= radius) {
                alpha = Math.round(255 * (1 - ((dist - inner) / (radius - inner))));
            }
            if (!alpha) {
                continue;
            }
            const i = ((y * size) + x) * 4;
            buf[i] = b;
            buf[i + 1] = g;
            buf[i + 2] = r;
            buf[i + 3] = alpha;
        }
    }

    return nativeImage.createFromBitmap(buf, { width: size, height: size });
}

function statusIconColor() {
    const tone = statusPresence().tone;
    if (tone === 'working') return [34, 197, 94];
    if (tone === 'idle') return [245, 158, 11];
    return [239, 68, 68];
}

function applyLoginStatusVisuals() {
    const presence = statusPresence();
    const color = statusIconColor();
    const trayIcon = makeStatusCircleIcon(color, 16);
    const overlayIcon = makeStatusCircleIcon(color, 32);

    if (tray) {
        tray.setImage(trayIcon);
    }
    if (win && !win.isDestroyed()) {
        win.setTitle(`5Core Attendance — ${presence.label}`);
        try {
            win.setOverlayIcon(overlayIcon, presence.label);
        } catch (_) { /* overlay is Windows-only */ }
        win.webContents.send('login-status', {
            loggedIn: isLoggedIn(),
            clockOn: presence.on,
            tone: presence.tone,
            label: presence.label,
            user: store.get('user') || null,
        });
    }
}

function updateTrayTooltip(text) {
    if (!tray) {
        return;
    }
    const user = store.get('user');
    const name = user?.name || '5Core Attendance';
    const presence = statusPresence();
    const extra = text && text !== presence.label ? ` · ${text}` : '';
    tray.setToolTip(`${name} — ${presence.label}${extra}`);
}

function buildTrayMenu() {
    return Menu.buildFromTemplate([
        { label: statusPresence().label, enabled: false },
        { type: 'separator' },
        { label: 'Open Dashboard', click: () => showWindow() },
        { type: 'separator' },
        {
            label: 'Clock In',
            click: async () => {
                // Done tasks to check first: the window shows the reminder and clocks in from there.
                if ((await startWorkCheck()).done_tasks) {
                    showWindow();
                    const ask = () => {
                        if (win && !win.isDestroyed()) win.webContents.send('request-clock-in');
                    };
                    if (win.webContents.isLoading()) win.webContents.once('did-finish-load', ask);
                    else ask();
                    return;
                }
                try {
                    const { data } = await api().post('/clock-in', { work_location: 'wfh' });
                    resetLocalStats(data.session, data.today);
                    startTracking();
                    updateTray();
                    pushStatsToUi();
                } catch (err) {
                    if (err.response?.data?.agent_update) {
                        applyAgentUpdateInfo(err.response.data.agent_update, { forceShow: true });
                    }
                    if (isAuthFailure(err)) {
                        forceRemoteSignOut(err.response?.data?.message);
                    } else if (err.response?.data?.message && Notification.isSupported()) {
                        // e.g. "You can't clock in right now. Your shift is 10:00 AM – 07:00 PM (IST)…"
                        new Notification({ title: 'Clock in not allowed', body: String(err.response.data.message) }).show();
                    }
                }
            },
        },
        {
            label: 'Clock Out',
            // Same flow as the dashboard button: the window asks for the DAR first, then clocks out.
            click: () => {
                showWindow();
                const ask = () => {
                    if (win && !win.isDestroyed()) win.webContents.send('request-clock-out');
                };
                if (win.webContents.isLoading()) win.webContents.once('did-finish-load', ask);
                else ask();
            },
        },
        { label: 'Take a Break', click: async () => { await api().post('/pause', sessionTotals()); activityState = 'break'; stopTracking(); updateTray(); } },
        { label: 'Resume Work', click: async () => { await api().post('/resume'); activityState = 'working'; startTracking(); updateTray(); } },
        { type: 'separator' },
        { label: 'Open Web Portal', click: () => shell.openExternal(`${getApiBase()}/attendance`) },
        {
            label: 'Check for Updates',
            click: () => {
                showWindow();
                checkForUpdate({ forceShow: true }).catch(() => {});
            },
        },
        { type: 'separator' },
        {
            label: 'Sign Out',
            click: async () => {
                store.delete('token');
                store.delete('user');
                lastSessionMeta = null;
                activityState = 'off';
                stopLiveWatchPoll();
                stopTracking();
                showWindow();
                updateTray();
            },
        },
        { label: 'Quit', click: () => { app.isQuitting = true; app.quit(); } },
    ]);
}

function updateTray() {
    applyLoginStatusVisuals();
    if (!tray) {
        return;
    }
    tray.setContextMenu(buildTrayMenu());
    if (!isLoggedIn()) {
        updateTrayTooltip('Sign in to start');
    } else if (lastSessionMeta?.status === 'active') {
        updateTrayTooltip(activityState === 'idle' ? 'IDLE' : 'Tracking');
    } else if (lastSessionMeta?.status === 'paused' || activityState === 'break') {
        updateTrayTooltip('On break');
    } else {
        updateTrayTooltip('Clock in to start');
    }
}

function showWindow() {
    if (!win) createWindow();
    const open = async () => {
        if (store.get('token')) {
            const state = await fetchSessionState().catch(() => null);
            if (state && !state.loggedIn) {
                if (win && !win.isDestroyed()) {
                    win.show();
                    win.focus();
                    win.webContents.send('app-show');
                }
                return;
            }
            pushTodayToRenderer();
            pushStatsToUi();
        }
        if (win && !win.isDestroyed()) {
            win.show();
            win.focus();
            win.webContents.send('app-show');
        }
    };
    if (win.webContents.isLoading()) {
        win.webContents.once('did-finish-load', () => { open().catch(() => {}); });
    } else {
        open().catch(() => {});
    }
}

function enableAutoLaunch() {
    const settings = {
        openAtLogin: true,
        openAsHidden: true,
        name: '5Core Attendance',
    };
    if (!app.isPackaged) {
        settings.path = process.execPath;
        settings.args = [path.resolve(__dirname)];
    }
    app.setLoginItemSettings(settings);
    store.set('autoLaunch', true);
}

function getTrayIcon() {
    const candidates = [
        path.join(__dirname, 'assets', 'icon-16.png'),
        path.join(__dirname, 'assets', 'tray-icon.png'),
        path.join(__dirname, 'assets', 'icon-32.png'),
        path.join(__dirname, 'assets', 'icon.png'),
        path.join(__dirname, 'assets', 'icon.ico'),
    ];
    for (const iconPath of candidates) {
        try {
            let image = nativeImage.createFromPath(iconPath);
            if (image.isEmpty()) continue;
            if (process.platform === 'win32') {
                const size = image.getSize();
                if (size.width !== 16 || size.height !== 16) {
                    image = image.resize({ width: 16, height: 16, quality: 'best' });
                }
            }
            return image;
        } catch {
            // try next
        }
    }
    // 16x16 blue/purple gradient circle (valid PNG)
    return nativeImage.createFromDataURL(
        'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAAA0klEQVR42mNgGAWjYBSMglEw'
        + 'CkbBKBgFgwHUgP///2f4//8/AwMDA8P///8ZGBgYGP7//8/w58+f/3///mX4+/cvw9+//x'
        + 'j+/fvH8O/fP4Z///4x/Pv3j+Hvnz8Mf/78Yfjz5w/Dnz9/GP78+cPw58+f/3///mX4+/cv'
        + 'w9+//xn+/fvH8O/fP4Z///4x/Pv3j+Hvnz8Mf/78Yfjz5w/Dnz9/GP78+cPw58+f/3//'
        + '/mX4+/cvw9+//xn+/fvH8O/fP4Z///4x/Pv3j+Hvnz8Mf/78Yfjz5w/Dnz9/GAUAAAD/'
        + 'SZIL7gAAAABJRU5ErkJggg=='
    );
}

function createWindow() {
    win = new BrowserWindow({
        width: 560,
        height: 620,
        minWidth: 520,
        minHeight: 520,
        maxHeight: 520,
        show: false,
        resizable: false,
        frame: true,
        autoHideMenuBar: true,
        title: '5Core Attendance',
        icon: path.join(__dirname, 'assets', 'icon.png'),
        webPreferences: {
            preload: path.join(__dirname, 'preload.js'),
            contextIsolation: true,
            nodeIntegration: false,
        },
    });
    // Camera access is granted only while the employee's Enable Camera flow is running
    // (video only, never audio). Other permissions keep Electron's previous default (allowed).
    win.webContents.session.setPermissionRequestHandler((_wc, permission, callback, details) => {
        if (permission === 'media') {
            const types = Array.isArray(details?.mediaTypes) ? details.mediaTypes : [];
            const videoOnly = types.length > 0 && types.every((t) => t === 'video');
            callback(cameraArmed && videoOnly);
            return;
        }
        callback(true);
    });
    win.loadFile(path.join(__dirname, 'renderer', 'index.html'));
    win.webContents.on('did-finish-load', () => {
        // A (re)loaded page has no camera stream, so a stale "on" flag must not survive it.
        stopCamera('window_reloaded');
        applyLoginStatusVisuals();
    });
    win.webContents.on('render-process-gone', () => stopCamera('renderer_gone'));
    let lastCloseAttempt = 0;
    win.on('close', (e) => {
        if (app.isQuitting) {
            return;
        }
        // NSIS / Task Manager send WM_CLOSE. Hiding to tray makes the
        // installer think the app never died and loop "cannot be closed".
        // On macOS, closing the window only hides it to the menu bar / Dock.
        if (process.platform === 'win32') {
            const now = Date.now();
            if (now - lastCloseAttempt < 4000) {
                requestAppQuit();
                return;
            }
            lastCloseAttempt = now;
        }
        e.preventDefault();
        win.hide();
    });
}

function createTray() {
    const icon = makeStatusCircleIcon(statusIconColor(), 16);
    tray = new Tray(icon);
    tray.on('double-click', showWindow);
    tray.on('click', () => showWindow());
    updateTray();
}

// --- IPC ---

ipcMain.handle('getSetup', () => {
    const apiUrl = getApiBase();
    const configured = !!(store.get('apiUrl') || process.env.FIVECORE_API_URL || store.get('token'));
    return { apiUrl, configured };
});

ipcMain.handle('saveSetup', async (_e, { apiUrl }) => {
    const url = String(apiUrl || '').trim().replace(/\/+$/, '').replace(/\/api$/i, '').replace(/\/attendance$/i, '');
    if (!url || !/^https?:\/\//i.test(url)) {
        return { ok: false, message: 'Enter a valid URL starting with http:// or https://' };
    }
    try {
        const { data } = await axios.get(`${url}/attendance/desktop-api/ping`, {
            timeout: 10000,
            headers: { Accept: 'application/json' },
            validateStatus: (s) => s < 500,
        });
        if (!data?.ok) {
            return { ok: false, message: 'Server responded but attendance API not found. Deploy latest code.' };
        }
    } catch (err) {
        const status = err.response?.status;
        const serverMsg = err.response?.data?.message;
        if (status === 404) {
            return { ok: false, message: 'Attendance API not found (404). Use base URL only, e.g. http://127.0.0.1:8000' };
        }
        if (status === 401) {
            return { ok: false, message: serverMsg || 'Server returned Unauthenticated (401). Restart Laravel after updating routes.' };
        }
        return { ok: false, message: err.code === 'ECONNREFUSED' ? 'Cannot reach server. Is Laravel running?' : (serverMsg || err.message || 'Connection failed') };
    }
    store.set('apiUrl', url);
    enableAutoLaunch();
    setTimeout(() => { checkForUpdate({ forceShow: true }).catch(() => {}); }, 300);
    return { ok: true };
});

function applyLoginSuccess(data) {
    store.set('token', data.token);
    store.set('user', data.user);
    store.set('device', data.device);
    if (data.config) config = { ...config, ...data.config };
    enableAutoLaunch();
    updateTray();
    updateTrayTooltip('Signed in — clock in to start');
    startLiveWatchPoll();
    showWindow();
    fetchSessionState().catch(() => {});
    checkForUpdate({ forceShow: true }).catch(() => {});
}

ipcMain.handle('login', async (_e, { email, password }) => {
    try {
        const { data } = await axios.post(`${getAgentApiPath()}/login`, {
            email, password,
            machine_id: MACHINE_ID,
            device_name: os.hostname(),
            os_name: process.platform,
            os_version: os.release(),
            agent_version: AGENT_VERSION,
        }, { timeout: 20000 });
        applyLoginSuccess(data);
        return { ok: true, user: data.user };
    } catch (err) {
        const msg = err.response?.data?.message
            || err.response?.data?.errors?.email?.[0]
            || (err.response?.status === 404 ? 'Login API not found (404). Re-save server URL on setup screen.' : null)
            || (err.code === 'ECONNREFUSED' ? 'Cannot reach server. Check the URL.' : err.message);
        return { ok: false, message: msg };
    }
});

// Google requires desktop apps to authenticate via the system browser (embedded
// webviews are blocked), so we spin up a one-shot local server and capture the
// authorization code Google redirects back to via a loopback URI (RFC 8252).
function createLoopbackServer(expectedState) {
    let resolveCode;
    let rejectCode;
    const codePromise = new Promise((resolve, reject) => {
        resolveCode = resolve;
        rejectCode = reject;
    });

    const server = http.createServer((req, res) => {
        let parsed;
        try {
            parsed = new URL(req.url, 'http://127.0.0.1');
        } catch {
            res.writeHead(400);
            res.end();
            return;
        }
        if (parsed.pathname !== '/callback') {
            res.writeHead(404);
            res.end();
            return;
        }
        const code = parsed.searchParams.get('code');
        const state = parsed.searchParams.get('state');
        const error = parsed.searchParams.get('error');
        const ok = !error && code && state === expectedState;
        res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        res.end(
            '<html><body style="font-family:sans-serif;text-align:center;padding-top:80px">'
            + `<h2>${ok ? 'Signed in ✓' : 'Sign-in failed'}</h2>`
            + '<p>You can close this window and return to 5Core Attendance.</p>'
            + '</body></html>'
        );
        if (ok) {
            resolveCode(code);
        } else {
            rejectCode(new Error(error || 'Google sign-in was interrupted. Please try again.'));
        }
    });

    const listen = new Promise((resolve, reject) => {
        server.on('error', reject);
        server.listen(0, '127.0.0.1', () => resolve(server.address().port));
    });

    return { server, listen, codePromise };
}

ipcMain.handle('googleLogin', async () => {
    let server;
    try {
        const state = crypto.randomBytes(16).toString('hex');
        const loopback = createLoopbackServer(state);
        server = loopback.server;
        const port = await loopback.listen;
        const redirectUri = `http://127.0.0.1:${port}/callback`;

        // Open portal Google sign-in in the system browser (same OAuth as web login).
        // Google redirects back to the portal, which then sends a one-time code to this loopback.
        const authUrl = new URL(`${getApiBase()}/attendance/desktop-google`);
        authUrl.searchParams.set('redirect_uri', redirectUri);
        authUrl.searchParams.set('state', state);

        await shell.openExternal(authUrl.toString());

        const timeout = new Promise((_, reject) => {
            setTimeout(() => reject(new Error('Sign-in timed out. Please try again.')), 180000);
        });
        const code = await Promise.race([loopback.codePromise, timeout]);

        const { data } = await axios.post(`${getAgentApiPath()}/google-login`, {
            code,
            redirect_uri: redirectUri,
            machine_id: MACHINE_ID,
            device_name: os.hostname(),
            os_name: process.platform,
            os_version: os.release(),
            agent_version: AGENT_VERSION,
        }, { timeout: 20000 });

        applyLoginSuccess(data);
        return { ok: true, user: data.user };
    } catch (err) {
        const msg = err.response?.data?.message
            || err.response?.data?.errors?.email?.[0]
            || err.response?.data?.errors?.redirect_uri?.[0]
            || (err.code === 'ECONNREFUSED' ? 'Cannot reach server. Check the URL.' : err.message);
        return { ok: false, message: msg || 'Google sign-in failed.' };
    } finally {
        if (server) {
            try { server.close(); } catch { /* already closed */ }
        }
    }
});

ipcMain.handle('signOut', async () => {
    stopCamera('signed_out');
    store.delete('token');
    store.delete('user');
    lastSessionMeta = null;
    activityState = 'off';
    stopLiveWatchPoll();
    stopTracking();
    updateTray();
    return { ok: true };
});

ipcMain.handle('getState', async () => fetchSessionState());

// Asked before Clock In. A short wait, and any failure just means no reminder.
async function startWorkCheck() {
    try {
        const { data } = await jsonApi(8000).get('/start-work/check');
        return { ok: true, done_tasks: data.done_tasks || null };
    } catch (_) {
        return { ok: false, done_tasks: null };
    }
}

ipcMain.handle('startWorkCheck', startWorkCheck);

ipcMain.handle('clockIn', async (_e, { work_location } = {}) => {
    // The timer does not start unless the camera is ON (unless the President approved working without it).
    if (cameraRequired && !cameraActive) {
        return { ok: false, camera_required: true, message: CAMERA_REQUIRED_MESSAGE };
    }
    try {
        const { data } = await controlApi(() =>
            jsonApi(20000).post('/clock-in', { work_location: work_location || 'wfh' })
        );
        resetLocalStats(data.session, data.today);
        activityState = 'working';
        startTracking();
        updateTray();
        pushTodayToRenderer();
        pushStatsToUi();
        return { ok: true, session: data.session };
    } catch (err) {
        if (isAuthFailure(err)) {
            forceRemoteSignOut(err.response?.data?.message);
        }
        if (err.response?.data?.agent_update) {
            applyAgentUpdateInfo(err.response.data.agent_update, { forceShow: true });
        }
        const msg = err.response?.data?.message || err.message || 'Clock in failed';
        return { ok: false, message: msg };
    }
});

ipcMain.handle('clockOut', async (_e, { done_tasks_seen, task_reminders_seen, chat_seen, assign_task_seen } = {}) => {
    try {
        const { data } = await controlApi(() => jsonApi(20000).post('/clock-out', {
            ...sessionTotals(),
            done_tasks_seen: !!done_tasks_seen,
            task_reminders_seen: !!task_reminders_seen,
            chat_seen: !!chat_seen,
            assign_task_seen: !!assign_task_seen,
        }));
        stopCamera('clock_out');
        lastSessionMeta = null;
        localStats = { active: 0, idle: 0, break: 0 };
        store.delete(SAVED_TOTALS_KEY);
        if (data?.today) {
            dailyStats = {
                active: data.today.active_seconds ?? 0,
                idle: data.today.idle_seconds ?? 0,
                break: data.today.break_seconds ?? 0,
                date: data.today.date ?? '',
                date_label: data.today.date_label ?? '',
            };
        }
        stopTracking();
        updateTray();
        pushTodayToRenderer();
        pushStatsToUi();
        return { ok: true, today: todayPayload() };
    } catch (err) {
        // The server refuses to clock out until today's DAR is filed.
        if (err.response?.data?.dar_required) {
            return { ok: false, dar_required: true, message: err.response.data.message };
        }
        // ...and, with overdue tasks, until the declaration is submitted.
        if (err.response?.data?.overdue_required) {
            const { message, overdue } = err.response.data;
            return { ok: false, overdue_required: true, overdue, message };
        }
        if (err.response?.data?.done_tasks_required) {
            const { message, done_tasks } = err.response.data;
            return { ok: false, done_tasks_required: true, done_tasks, message };
        }
        if (err.response?.data?.task_reminders_required) {
            const { message, task_reminders } = err.response.data;
            return { ok: false, task_reminders_required: true, task_reminders, message };
        }
        if (err.response?.data?.chat_required) {
            const { message, chat_replies } = err.response.data;
            return { ok: false, chat_required: true, chat_replies, message };
        }
        if (err.response?.data?.assign_task_required) {
            const { message, assign_task } = err.response.data;
            return { ok: false, assign_task_required: true, assign_task, message };
        }
        return { ok: false, message: err.response?.data?.message || err.message || 'Clock out failed' };
    }
});

// ---- DAR (Daily Activity Report) step of the Clock Out flow ----
function darErrorMessage(err, fallback) {
    if (isAuthFailure(err)) {
        forceRemoteSignOut(err.response?.data?.message);
    }
    const data = err.response?.data;
    const firstValidation = data?.errors ? Object.values(data.errors).flat()[0] : null;
    if (err.response) return firstValidation || data?.message || fallback;
    return 'Could not reach the server. Check your internet connection and try again.';
}

ipcMain.handle('darStatus', async () => {
    try {
        const { data } = await controlApi(() => jsonApi(15000).get('/dar/status'));
        return {
            ok: true,
            filed: !!data.filed,
            satisfied: !!data.satisfied,
            overdue: data.overdue || null,
            done_tasks: data.done_tasks || null,
            task_reminders: data.task_reminders || null,
            chat_replies: data.chat_replies || null,
            assign_task: data.assign_task || null,
        };
    } catch (err) {
        return { ok: false, message: darErrorMessage(err, 'Could not check your DAR.') };
    }
});

// The Task Manager filtered to the Done tasks this person assigned, in the system browser.
ipcMain.handle('openDoneTasks', async () => {
    await shell.openExternal(`${getApiBase()}/tasks?review_done=1`);
    return { ok: true };
});

// 5Core Chat in the system browser, on one chat when given its number.
ipcMain.handle('openChat', async (_e, channelId) => {
    const id = Number(channelId);
    await shell.openExternal(`${getApiBase()}/chat${Number.isInteger(id) && id > 0 ? `?channel=${id}` : ''}`);
    return { ok: true };
});

// The Task Manager's new-task page, in the system browser.
ipcMain.handle('openAssignTask', async () => {
    await shell.openExternal(`${getApiBase()}/tasks/create`);
    return { ok: true };
});

ipcMain.handle('sendTaskReminders', async (_e, { note } = {}) => {
    try {
        // One chat message per colleague, so a long list needs more than the usual timeout.
        const { data } = await controlApi(() => jsonApi(60000).post('/tasks/remind', { note: String(note || '') }));
        return { ok: true, sent: data.sent, failed: data.failed, task_reminders: data.task_reminders || null };
    } catch (err) {
        return { ok: false, message: darErrorMessage(err, 'Could not send the messages.') };
    }
});

ipcMain.handle('overdueDeclare', async () => {
    try {
        await controlApi(() => jsonApi(20000).post('/overdue/declare', { accepted: true }));
        return { ok: true };
    } catch (err) {
        return { ok: false, message: darErrorMessage(err, 'Could not submit your declaration.') };
    }
});

ipcMain.handle('darSubmit', async (_e, { tasks } = {}) => {
    try {
        await controlApi(() => jsonApi(20000).post('/dar', { tasks: Array.isArray(tasks) ? tasks : [] }));
        return { ok: true };
    } catch (err) {
        return { ok: false, message: darErrorMessage(err, 'Could not save your DAR.') };
    }
});

// Local side of a pause (the server already paused the session, or this app just did).
function applyLocalPause(reason) {
    stopCamera(reason === 'camera_off' ? 'camera_off' : 'break');
    cameraMissingSince = 0;
    activityState = 'break';
    if (lastSessionMeta) {
        lastSessionMeta = { ...lastSessionMeta, status: 'paused', activity_state: 'break' };
    }
    stopMonitoring();
    if (!uiTickTimer) uiTickTimer = setInterval(tickLocalStats, 1000);
    updateTray();
    pushStatsToUi();
    if (reason === 'camera_off' && win && !win.isDestroyed()) {
        win.webContents.send('camera-required-paused', { message: 'Your timer was paused because your camera was off. Turn the camera on, then press Resume.' });
        showWindow();
    }
}

ipcMain.handle('pause', async () => {
    try {
        await controlApi(() => jsonApi(15000).post('/pause', sessionTotals()));
        applyLocalPause('break');
        return { ok: true, session: lastSessionMeta };
    } catch (err) {
        return { ok: false, message: err.message };
    }
});
ipcMain.handle('resume', async () => {
    if (cameraRequired && !cameraActive) {
        return { ok: false, camera_required: true, message: CAMERA_REQUIRED_MESSAGE };
    }
    try {
        const { data } = await controlApi(() => jsonApi(15000).post('/resume'));
        activityState = 'working';
        if (lastSessionMeta) {
            lastSessionMeta = { ...lastSessionMeta, status: 'active', activity_state: 'working' };
        }
        if (data.session) {
            resetLocalStats(data.session, data.today);
        }
        startTracking();
        updateTray();
        pushStatsToUi();
        return { ok: true, session: lastSessionMeta };
    } catch (err) {
        return { ok: false, message: err.message };
    }
});

// --- Employee camera IPC ---

ipcMain.handle('cameraGetState', () => ({
    ok: true,
    active: cameraActive,
    required: cameraRequired,
    message: cameraRequired ? CAMERA_REQUIRED_MESSAGE : '',
    onDuty: isOnDuty(),
    // Display only ("last time you had it on"); never used to start the camera.
    lastPreference: store.get(CAMERA_PREF_KEY) === 'on' ? 'on' : 'off',
}));

// Step 1: the employee clicked Enable Camera. Check duty status and ask the OS for access.
ipcMain.handle('cameraPrepare', async () => {
    if (!store.get('token')) return { ok: false, message: 'Sign in first.' };
    // Camera-required employees switch the camera on BEFORE clocking in; everyone else only while on the clock.
    if (!isOnDuty() && !cameraRequired) {
        return { ok: false, message: 'Start attendance (clock in, not on break) before enabling the camera.' };
    }
    if (process.platform === 'darwin' && systemPreferences?.getMediaAccessStatus) {
        const status = systemPreferences.getMediaAccessStatus('camera');
        if (status === 'denied' || status === 'restricted') {
            return {
                ok: false,
                denied: true,
                message: 'Camera access is blocked. Open System Settings > Privacy & Security > Camera, allow 5Core Attendance, then try again.',
            };
        }
        if (status !== 'granted') {
            let granted = false;
            try { granted = await systemPreferences.askForMediaAccess('camera'); } catch (_) { granted = false; }
            if (!granted) {
                return {
                    ok: false,
                    denied: true,
                    message: 'Camera permission was not allowed. Allow 5Core Attendance in System Settings > Privacy & Security > Camera, then try again.',
                };
            }
        }
    }
    cameraArmed = true;
    return { ok: true };
});

// Step 2: the renderer got a webcam stream. Tell the server the camera is ON.
ipcMain.handle('cameraStarted', async () => {
    if (!cameraArmed) return { ok: false, message: 'Camera request expired. Click Enable Camera again.' };
    try {
        await jsonApi(10000).post('/camera/start', {});
    } catch (err) {
        cameraArmed = false;
        if (isAuthFailure(err) && err.response?.data?.force_logout) {
            forceRemoteSignOut(err.response?.data?.message);
        }
        return { ok: false, message: err.response?.data?.message || 'Could not reach the server to start the camera.' };
    }
    cameraActive = true;
    store.set(CAMERA_PREF_KEY, 'on');
    try { win?.webContents.setBackgroundThrottling?.(false); } catch (_) { /* older electron */ }
    return { ok: true };
});

// Step 1/2 failed in the renderer (permission denied, no webcam...).
ipcMain.handle('cameraAbort', () => {
    cameraArmed = false;
    return { ok: true };
});

// One JPEG frame from the renderer. Network trouble is tolerated: the renderer simply keeps going
// and the server re-creates the camera state when the connection returns.
ipcMain.handle('cameraFrame', async (_e, bytes) => {
    if (!cameraActive) return { ok: true, stop: true };
    if (cameraUploadBusy) return { ok: true, skipped: true, delayMs: 250 };
    cameraUploadBusy = true;
    try {
        const form = new FormData();
        form.append('frame', Buffer.from(bytes), { filename: 'camera.jpg', contentType: 'image/jpeg' });
        const { data } = await uploadApi(10000).post('/camera/frame', form, { headers: form.getHeaders() });
        if (data?.stop) {
            // reason 'president': the President turned the camera off (employees cannot end it themselves).
            stopCamera(data.reason === 'president' ? 'president' : 'off_duty', { remote: false });
            return { ok: true, stop: true };
        }
        if (data?.camera_on === false) {
            // The server forgot the camera (long network gap). The employee still has it on locally,
            // so re-announce it; stop() above is the only thing that can end it.
            await jsonApi(8000).post('/camera/start', {});
        }
        return { ok: true, delayMs: data?.viewer_active ? 350 : 1500 };
    } catch (err) {
        const status = err?.response?.status;
        if (status === 401 || err?.response?.data?.force_logout) {
            forceRemoteSignOut(err.response?.data?.message);
            return { ok: true, stop: true };
        }
        if (status === 403) {
            stopCamera('not_allowed', { remote: false });
            return { ok: true, stop: true };
        }
        return { ok: false, retry: true, delayMs: 2000 };
    } finally {
        cameraUploadBusy = false;
    }
});

ipcMain.handle('cameraStop', () => {
    stopCamera('user', { userChoice: true });
    return { ok: true };
});

ipcMain.handle('minimizeToTray', () => {
    if (win) win.hide();
});

ipcMain.handle('openPortal', () => {
    shell.openExternal(`${getApiBase()}/attendance`);
});

ipcMain.handle('openUpdateDownload', async () => {
    const page = config.download_page_url || `${getApiBase()}/attendance/agent`;
    await shell.openExternal(page);
    return { ok: true };
});

ipcMain.handle('snoozeUpdate', () => {
    if (lastUpdatePayload?.required) return { ok: false };
    store.set('updateSnoozeUntil', Date.now() + UPDATE_SNOOZE_MS);
    if (lastUpdatePayload) {
        pushUpdateToUi(lastUpdatePayload, { forceShow: false });
    } else {
        pushUpdateToUi(null);
    }
    updateTrayTooltip(lastSessionMeta?.status === 'active' ? 'Tracking active' : 'Running');
    return { ok: true };
});

ipcMain.handle('getAgentVersion', () => ({
    current: AGENT_VERSION,
    latest: config.agent_version || AGENT_VERSION,
    platform: process.platform,
}));

function installMacMenu() {
    if (process.platform !== 'darwin') return;
    const template = [
        {
            label: app.name,
            submenu: [
                { role: 'about' },
                { type: 'separator' },
                { role: 'hide' },
                { role: 'hideOthers' },
                { role: 'unhide' },
                { type: 'separator' },
                { label: 'Quit', accelerator: 'Command+Q', click: () => { app.isQuitting = true; app.quit(); } },
            ],
        },
        {
            label: 'Edit',
            submenu: [
                { role: 'undo' },
                { role: 'redo' },
                { type: 'separator' },
                { role: 'cut' },
                { role: 'copy' },
                { role: 'paste' },
                { role: 'selectAll' },
            ],
        },
        {
            label: 'Window',
            submenu: [
                { role: 'minimize' },
                { label: 'Show 5Core Attendance', click: () => showWindow() },
            ],
        },
    ];
    Menu.setApplicationMenu(Menu.buildFromTemplate(template));
}

app.on('second-instance', (_event, argv) => {
        if (argvWantsQuit(argv)) {
        requestAppQuit({ disableAutoLaunch: true });
        return;
    }
    showWindow();
    checkForUpdate({ forceShow: true }).catch(() => {});
});

app.whenReady().then(async () => {
        if (app.isQuitting || argvWantsQuit(process.argv)) {
        requestAppQuit({ disableAutoLaunch: true });
        return;
    }
    enableAutoLaunch();
    installMacMenu();
    createTray();
    createWindow();
    scheduleUpdateChecks();

    await new Promise((resolve) => {
        if (!win || win.isDestroyed()) {
            resolve();
            return;
        }
        if (win.webContents.isLoading()) {
            win.webContents.once('did-finish-load', resolve);
        } else {
            resolve();
        }
    });

    if (store.get('token')) {
        startLiveWatchPoll();
        await fetchSessionState().catch(() => {});
        pushTodayToRenderer();
        pushStatsToUi();
    }

    const update = await checkForUpdate({ forceShow: true }).catch(() => null);
    // Keep window visible when an update is available so the popup is seen.
    if (!update && win && !win.isDestroyed()) {
        win.hide();
    }
});

// While the timer runs a camera-required employee must keep the camera ON: warn once, then pause the
// timer if it is still off after the grace period. (The server enforces the same rule as a backstop.)
async function enforceCameraRequirement() {
    if (!cameraRequired || !isOnDuty() || cameraActive) {
        cameraMissingSince = 0;
        return;
    }
    if (cameraArmed) return; // the employee is in the middle of switching it on
    const now = Date.now();
    if (!cameraMissingSince) {
        cameraMissingSince = now;
        if (win && !win.isDestroyed()) {
            win.webContents.send('camera-required-warning', {
                seconds: Math.round(CAMERA_GRACE_MS / 1000),
                message: `Your camera is OFF. Turn it on within ${Math.round(CAMERA_GRACE_MS / 1000)} seconds or your timer will pause.`,
            });
        }
        showWindow();
        return;
    }
    if (now - cameraMissingSince < CAMERA_GRACE_MS) return;
    cameraMissingSince = 0;
    try {
        await controlApi(() => jsonApi(15000).post('/pause', sessionTotals()));
        applyLocalPause('camera_off');
    } catch (_) { /* try again at the next warning */ }
}
setInterval(() => { enforceCameraRequirement().catch(() => {}); }, 5000);

app.on('before-quit', () => { app.isQuitting = true; stopCamera('app_quit'); stopLiveWatchPoll(); stopTracking(); });
app.on('session-end', () => { app.isQuitting = true; });
app.on('window-all-closed', (e) => {
    if (!app.isQuitting) {
        e.preventDefault();
    }
});

app.on('activate', () => {
    if (app.isQuitting) return;
    showWindow();
});
