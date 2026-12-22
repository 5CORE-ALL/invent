const $ = (id) => document.getElementById(id);

const views = { setup: $('setupView'), login: $('loginView'), dash: $('dashView') };

let state = {
    session: null,
    sessionStartedAtMs: 0,
    sessionActive: 0,
    sessionIdle: 0,
    sessionBreak: 0,
    daily: { active: 0, idle: 0, break: 0, date: '', date_label: '' },
    activityState: 'off',
};

let sessionFrozenSeconds = null;
let localTick = null;
let midnightTimer = null;

function showView(name) {
    Object.values(views).forEach((v) => v.classList.remove('active'));
    views[name]?.classList.add('active');
    if (name !== 'dash') {
        setLoginPill(false, 'Logged off');
        closeDarDialog(); // signed out / forced out while the DAR dialog was open
        closeOverduePopup();
        closeDoneTasksPopup();
        closeReminderPopup();
        closeChatPopup();
        closeAssignPopup();
        closeStartWorkPopup();
    }
}

// tone: 'working' (green), 'idle' (amber), anything else (red: break / off duty / logged off)
function setLoginPill(on, label, tone) {
    const pill = $('loginPill');
    const text = $('loginPillText');
    if (!pill || !text) return;
    const resolvedTone = tone || (on ? 'working' : 'off');
    pill.classList.toggle('logged-in', resolvedTone === 'working');
    pill.classList.toggle('logged-idle', resolvedTone === 'idle');
    pill.classList.toggle('logged-off', resolvedTone !== 'working' && resolvedTone !== 'idle');
    text.textContent = label || (on ? 'Working' : 'Logged off');
}

// Same rule as the tray icon in main.js: green only while actively working.
function presenceForState() {
    if (!state.session) return { on: false, tone: 'off', label: 'Off duty' };
    if (state.session.status === 'paused' || state.activityState === 'break') {
        return { on: false, tone: 'off', label: 'On break' };
    }
    if (state.session.status === 'active') {
        if (state.activityState === 'idle') return { on: true, tone: 'idle', label: 'Idle' };
        return { on: true, tone: 'working', label: 'Working' };
    }
    return { on: false, tone: 'off', label: 'Off duty' };
}

function showError(el, msg) {
    if (!msg) { el.classList.remove('show'); el.textContent = ''; return; }
    el.textContent = msg;
    el.classList.add('show');
}

function formatHms(seconds) {
    const s = Math.max(0, Math.floor(seconds || 0));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const sec = s % 60;
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}`;
}

function sessionElapsed() {
    if (!state.session) return 0;
    if (state.session.status === 'paused' || state.activityState === 'break') {
        return sessionFrozenSeconds ?? (state.sessionActive + state.sessionIdle);
    }
    return state.sessionActive + state.sessionIdle;
}

function currentStatusLabel() {
    const status = state.session?.status || 'off';
    if (!state.session || status === 'off') return { cls: 'status-off', text: 'Off duty' };
    if (status === 'paused' || state.activityState === 'break') {
        return { cls: 'status-paused', text: 'On break' };
    }
    if (state.activityState === 'idle') {
        return { cls: 'status-idle', text: 'IDLE' };
    }
    return { cls: 'status-active', text: 'Active — working' };
}

function applyDailyFromToday(today) {
    if (today == null) return;
    state.daily = {
        active: Number(today.active_seconds ?? 0),
        idle: Number(today.idle_seconds ?? 0),
        break: Number(today.break_seconds ?? 0),
        date: today.date ?? state.daily.date ?? '',
        date_label: today.date_label ?? state.daily.date_label ?? '',
    };
    renderDailyDom();
}

function renderDailyDom() {
    if ($('todayDate')) {
        $('todayDate').textContent = state.daily.date_label || '—';
    }
    if ($('dailyActive')) $('dailyActive').textContent = formatHms(state.daily.active);
    if ($('dailyIdle')) $('dailyIdle').textContent = formatHms(state.daily.idle);
    if ($('dailyBreak')) $('dailyBreak').textContent = formatHms(state.daily.break);
}


// ---- Employee camera (opt-in, manual only) ----
let cameraController = null;
let cameraNotice = ''; // e.g. "Your President turned your camera off." until the next Enable click
// true when this employee must keep the camera ON to run the timer (not approved to work with it OFF).
let cameraPolicy = { required: false, message: '' };

async function captureCameraJpeg(stream) {
    const video = captureCameraJpeg.video || (captureCameraJpeg.video = document.createElement('video'));
    const canvas = captureCameraJpeg.canvas || (captureCameraJpeg.canvas = document.createElement('canvas'));
    if (video.srcObject !== stream) {
        video.muted = true;
        video.playsInline = true;
        video.srcObject = stream;
        await video.play().catch(() => {});
    }
    if (!video.videoWidth || !video.videoHeight) return null;
    canvas.width = 320;
    canvas.height = Math.round(320 * video.videoHeight / video.videoWidth);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.6));
    return blob ? blob.arrayBuffer() : null;
}

function renderCamera(cam) {
    const card = $('cameraCard');
    if (!card) return;
    const onDuty = state.session?.status === 'active';
    // Optional camera: only while attendance runs. Required camera: always (it must be ON before the timer starts).
    card.style.display = (onDuty || cameraPolicy.required) ? 'block' : 'none';
    const active = !!cam?.active;
    const busy = !!cam?.busy;
    $('cameraStatus').classList.toggle('camera-on', active);
    $('cameraStatus').classList.toggle('camera-off', !active);
    $('cameraStatusText').textContent = active
        ? 'Camera ON'
        : (busy ? 'Starting camera…' : (cameraPolicy.required ? 'Camera OFF — required' : 'Camera OFF'));
    $('btnCameraOn').style.display = active ? 'none' : 'inline-flex';
    $('btnCameraOn').disabled = busy;
    // Once the camera is ON only the President can turn it off, so the employee gets no OFF button.
    $('btnCameraOff').style.display = 'none';
    // The timer cannot start (or restart after a break) without the camera when it is required.
    const blocked = cameraPolicy.required && !active;
    const clockIn = $('btnClockIn');
    const resume = $('btnResume');
    if (clockIn) { clockIn.classList.toggle('btn-needs-camera', blocked); clockIn.title = blocked ? cameraPolicy.message : ''; }
    if (resume) { resume.classList.toggle('btn-needs-camera', blocked); resume.title = blocked ? cameraPolicy.message : ''; }
    if (active) cameraNotice = '';
    showError($('cameraError'), cam?.error || cameraNotice || '');
}

function ensureCameraController() {
    if (cameraController || !window.CameraController) return cameraController;
    cameraController = window.CameraController.createCameraController({
        agent: window.agent,
        mediaDevices: navigator.mediaDevices,
        captureJpeg: captureCameraJpeg,
        onChange: renderCamera,
    });
    return cameraController;
}

async function paintCameraHint() {
    // Remembered preference is shown as text only. It never starts the camera.
    try {
        const s = await window.agent.cameraGetState();
        if (s && typeof s.required === 'boolean') {
            cameraPolicy = { required: s.required, message: s.message || '' };
            renderCamera(cameraController?.getState());
        }
        if ($('cameraHint')) {
            $('cameraHint').textContent = cameraPolicy.required
                ? 'Camera required: turn it on to start the timer and keep it on while you work. Only your President can see it. Nothing is recorded. Only your President can approve working with the camera off.'
                : (s?.lastPreference === 'on'
                    ? 'You had your camera on last time. It stays OFF until you click Enable Camera. Only your President can see it and, once ON, only your President can turn it off. Nothing is recorded.'
                    : 'Optional. Only your President can see it, only while it is ON. Nothing is recorded. Once ON, only your President can turn it off (it also ends when you clock out or take a break).');
        }
    } catch (_) { /* hint only */ }
}

function syncCameraWithSession() {
    // Attendance is not running (clocked out, on break, signed out): the camera must be off.
    // (A camera-required employee switches the camera on before clocking in, so it stays on then.)
    if (state.session?.status !== 'active' && !cameraPolicy.required && cameraController?.isActive()) {
        cameraController.forceStop();
    }
    renderCamera(cameraController?.getState());
}

let lastSystemIdleSeconds = 0;
let idleThresholdSeconds = 30;

function applyUi(live) {
    if (live?.idle_threshold_seconds !== undefined) {
        idleThresholdSeconds = Math.max(5, Number(live.idle_threshold_seconds) || 30);
    }
    if (live?.idle_seconds !== undefined) {
        lastSystemIdleSeconds = Math.max(0, Number(live.idle_seconds) || 0);
    }
    if (live?.activity_state) state.activityState = live.activity_state;
    if (live?.today) {
        applyDailyFromToday({
            active_seconds: Math.max(state.daily.active, Number(live.today.active_seconds ?? 0)),
            idle_seconds: Math.max(state.daily.idle, Number(live.today.idle_seconds ?? 0)),
            break_seconds: Math.max(state.daily.break, Number(live.today.break_seconds ?? 0)),
            date_label: live.today.date_label ?? state.daily.date_label,
            date: live.today.date ?? state.daily.date,
        });
    }
    if (live?.active_seconds !== undefined && state.session
        && state.session.status !== 'paused' && state.activityState !== 'break') {
        state.sessionActive = live.active_seconds;
    }
    if (live?.idle_seconds_total !== undefined && state.session
        && state.session.status !== 'paused' && state.activityState !== 'break') {
        state.sessionIdle = live.idle_seconds_total;
    }
    if (live?.break_seconds !== undefined && state.session) {
        state.sessionBreak = live.break_seconds;
    }
    if (live?.session) {
        const wasBreak = state.session?.status === 'paused' || state.activityState === 'break';
        state.session = { ...state.session, ...live.session };
        if (live.session.started_at) {
            state.sessionStartedAtMs = new Date(live.session.started_at).getTime();
        }
        const nowBreak = live.session.status === 'paused' || live.session.activity_state === 'break';
        if (nowBreak && !wasBreak) {
            sessionFrozenSeconds = state.sessionActive + state.sessionIdle;
        } else if (!nowBreak && wasBreak) {
            sessionFrozenSeconds = null;
        }
    }

    const onBreak = state.session?.status === 'paused' || state.activityState === 'break';
    if (onBreak && sessionFrozenSeconds === null && state.session) {
        sessionFrozenSeconds = state.sessionActive + state.sessionIdle;
    }

    // Prefer activity_state; also turn red from system idle so the UI can't lag behind.
    const isIdle = !!state.session
        && state.session.status === 'active'
        && !onBreak
        && (state.activityState === 'idle' || lastSystemIdleSeconds >= idleThresholdSeconds);

    if (isIdle && state.activityState !== 'idle') {
        state.activityState = 'idle';
    }

    const { cls, text } = isIdle
        ? { cls: 'status-idle', text: 'IDLE' }
        : currentStatusLabel();
    const badge = $('statusBadge');
    badge.className = `status-badge ${cls}`;
    $('statusText').textContent = text;

    $('sessionTimer').textContent = state.session ? formatHms(sessionElapsed()) : '00:00:00';
    $('heroCard')?.classList.toggle('is-idle', isIdle);
    $('sessionRow')?.classList.toggle('is-idle', isIdle);
    $('sessionRow')?.classList.toggle('frozen', onBreak);
    $('idleStatBox')?.classList.toggle('is-idle', isIdle);
    if (onBreak) {
        if ($('sessionLabel')) $('sessionLabel').textContent = 'Session paused';
    } else if (isIdle) {
        if ($('sessionLabel')) $('sessionLabel').textContent = 'IDLE';
    } else if ($('sessionLabel')) {
        $('sessionLabel').textContent = 'Current session';
    }
    renderDailyDom();

    $('activeStatBox')?.classList.toggle('stat-live', state.session?.status === 'active' && !isIdle && !onBreak);
    $('idleStatBox')?.classList.toggle('stat-live', isIdle);
    $('breakStatBox')?.classList.toggle('stat-live', onBreak);

    const clockedIn = state.session && (state.session.status === 'active' || state.session.status === 'paused');
    const presence = presenceForState();
    setLoginPill(presence.on, presence.label, presence.tone);
    $('actionsZone')?.classList.toggle('actions-bottom', clockedIn);
    $('clockInWrap').style.display = clockedIn ? 'none' : 'flex';
    $('activeActions').style.display = clockedIn ? 'flex' : 'none';
    $('btnClockOut').style.display = clockedIn ? 'inline-flex' : 'none';
    $('btnPause').style.display = state.session?.status === 'active' ? 'inline-flex' : 'none';
    $('btnResume').style.display = state.session?.status === 'paused' ? 'inline-flex' : 'none';
    syncCameraWithSession();
}

function syncFromServer({ session, today, live }) {
    state.session = session ? { ...session } : null;
    state.sessionStartedAtMs = session?.started_at ? new Date(session.started_at).getTime() : 0;
    state.sessionActive = session?.active_seconds ?? 0;
    state.sessionIdle = session?.idle_seconds ?? 0;
    state.sessionBreak = session?.break_seconds ?? 0;
    state.activityState = session?.activity_state
        || (session?.status === 'paused' ? 'break' : session ? 'working' : 'off');

    if (session?.status === 'paused') {
        sessionFrozenSeconds = (session.active_seconds ?? 0) + (session.idle_seconds ?? 0);
        stopLocalTick();
    } else if (session?.status === 'active') {
        sessionFrozenSeconds = null;
        startLocalTick();
    } else {
        sessionFrozenSeconds = null;
        stopLocalTick();
    }

    // The "clocked out for inactivity" notice goes away once the person is clocked in again.
    if (session?.status === 'active' && $('idleNotice')) {
        showError($('idleNotice'), '');
    }

    if (today != null) {
        applyDailyFromToday(today);
    }

    applyUi({ ...(live || {}), today: today ?? undefined });
    scheduleMidnightRefresh();
}

function startLocalTick() {
    if (localTick) return;
    localTick = setInterval(() => applyUi(null), 1000);
}

function stopLocalTick() {
    if (localTick) { clearInterval(localTick); localTick = null; }
}

function scheduleMidnightRefresh() {
    if (midnightTimer) clearTimeout(midnightTimer);
    const now = new Date();
    const next = new Date(now);
    next.setHours(24, 0, 0, 0);
    const ms = next - now;
    midnightTimer = setTimeout(() => {
        state.daily = { active: 0, idle: 0, break: 0, date: '', date_label: '' };
        refresh().catch(() => {});
    }, ms + 500);
}

async function refresh(opts = {}) {
    const setup = await window.agent.getSetup();
    if (!setup.configured) {
        $('apiUrl').value = setup.apiUrl || '';
        showView('setup');
        return;
    }

    const res = await window.agent.getState();
    if (!res.loggedIn) {
        syncFromServer({ session: null, today: null });
        showView('login');
        if (res.error) showError($('loginError'), res.error);
        return;
    }

    $('userName').textContent = res.user?.name || opts.user?.name || 'Employee';
    $('userEmail').textContent = res.user?.email || opts.user?.email || '';
    syncFromServer({ session: res.session, today: res.today, live: res.live || {} });
    // Clocked out in the meantime (auto clock-out, another device): the DAR dialog has nothing to finish.
    if (dar.open && !dar.busy && !isClockedIn()) closeDarDialog();
    if (od.open && !od.busy && !isClockedIn()) closeOverduePopup();
    if (dtp.open && !dtp.busy && !isClockedIn()) closeDoneTasksPopup();
    if (rm.open && !rm.busy && !isClockedIn()) closeReminderPopup();
    if (chp.open && !chp.busy && !isClockedIn()) closeChatPopup();
    if (atp.open && !atp.busy && !isClockedIn()) closeAssignPopup();
    if (swp.open && isClockedIn()) closeStartWorkPopup(); // clocked in some other way meanwhile
    renderDailyDom();
    showView('dash');
    showError($('loginError'), '');
}

function showUpdateOverlay(payload) {
    const overlay = $('updateOverlay');
    const banner = $('updateBanner');
    if (!payload || payload.available === false || !payload.latest_version) {
        overlay?.classList.add('hidden');
        overlay?.setAttribute('aria-hidden', 'true');
        banner?.classList.add('hidden');
        return;
    }

    if ($('btnUpdateLater')) $('btnUpdateLater').hidden = payload.required === true;
    if ($('updateCurrent')) $('updateCurrent').textContent = `v${payload.current_version || '—'}`;
    if ($('updateLatest')) $('updateLatest').textContent = `v${payload.latest_version || '—'}`;
    if ($('updateMessage') && payload.message) $('updateMessage').textContent = payload.message;
    if ($('updateHint') && window.agent && typeof window.agent.getAgentVersion === 'function') {
        window.agent.getAgentVersion().then((info) => {
            if (info && info.platform === 'darwin' && $('updateHint')) {
                $('updateHint').textContent = 'Open the downloaded disk image and drag 5Core Attendance into Applications, replacing the old app. Login and settings stay saved.';
            }
        }).catch(() => {});
    }
    if ($('updateBannerVersions')) {
        $('updateBannerVersions').textContent = `v${payload.current_version || '—'} → v${payload.latest_version}`;
    }

    // Small banner always stays visible while an update exists.
    banner?.classList.remove('hidden');

    const showModal = payload.force_show === true || payload.snoozed === false;
    if (showModal && !payload.snoozed) {
        overlay?.classList.remove('hidden');
        overlay?.setAttribute('aria-hidden', 'false');
    } else {
        overlay?.classList.add('hidden');
        overlay?.setAttribute('aria-hidden', 'true');
    }
}

// ---------------------------------------------------------------------------
// Clock Out flow: DAR (Daily Activity Report) first.
//   DAR already filed today -> plain confirm, then clock out
//   otherwise -> DAR alert popup: Submit & Clock Out | Cancel (stays clocked in)
// Then, with overdue tasks: overdue popup -> tick the declaration -> Submit & Clock Out (once a day).
// Then, with Done tasks they assigned: done-tasks popup -> open them, or clock out.
// Then, with colleagues still to finish their tasks: reminder popup -> send to all, or clock out.
// Then, with unread chat messages: chat popup -> open them and reply, or clock out.
// Then, with no task assigned today: assign-task popup -> open Task Manager, or clock out.
// The server enforces the same rules, so Clock Out does not work without them.
// ---------------------------------------------------------------------------
let clockOutFlowBusy = false;
let darDraft = [{ task: '', minutes: '' }]; // survives Cancel so nothing typed is lost
const dar = { open: false, busy: false, saved: false, tone: '' };

function isClockedIn() {
    return !!state.session && (state.session.status === 'active' || state.session.status === 'paused');
}

function readDarRows() {
    return Array.from($('darRows').querySelectorAll('.dar-row')).map((row) => ({
        task: row.querySelector('textarea').value,
        minutes: row.querySelector('input').value,
    }));
}

function updateDarTotal() {
    darDraft = readDarRows();
    $('darTotal').textContent = `Total: ${window.DarForm.formatTotalMinutes(darDraft)}`;
}

function refreshDarRowControls() {
    const rows = $('darRows').querySelectorAll('.dar-row');
    rows.forEach((row) => {
        row.querySelector('.dar-row-remove').disabled = dar.busy || dar.saved || rows.length <= 1;
    });
}

function addDarRow(data = {}) {
    const row = document.createElement('div');
    row.className = 'dar-row';

    const task = document.createElement('textarea');
    task.rows = 2;
    task.maxLength = 2000;
    task.placeholder = 'What did you work on?';
    task.value = data.task || '';

    const minutes = document.createElement('input');
    minutes.type = 'number';
    minutes.min = '0';
    minutes.max = String(window.DarForm.MAX_MINUTES);
    minutes.step = '1';
    minutes.placeholder = 'Min';
    minutes.title = 'Time taken, in minutes';
    minutes.value = data.minutes ?? '';

    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'dar-row-remove';
    remove.title = 'Remove this task';
    remove.textContent = '×';
    remove.onclick = () => {
        row.remove();
        refreshDarRowControls();
        updateDarTotal();
    };

    row.append(task, minutes, remove);
    row.addEventListener('input', updateDarTotal);
    $('darRows').appendChild(row);
    refreshDarRowControls();
    return task;
}

function setDarBusy(busy) {
    dar.busy = busy;
    const locked = busy || dar.saved;
    $('darRows').querySelectorAll('textarea, input').forEach((el) => { el.disabled = locked; });
    $('btnDarAdd').disabled = locked;
    $('btnDarSubmit').disabled = busy;
    $('btnDarCancel').disabled = busy;
    refreshDarRowControls();
}

function showDarAlert() {
    const alertMsg = window.DarForm.pickDarAlert(dar.tone);
    dar.tone = alertMsg.tone;
    $('darCard').dataset.tone = alertMsg.tone;
    $('darBadge').textContent = alertMsg.badge;
    $('darTitle').textContent = alertMsg.title;
    $('darAlertText').textContent = alertMsg.text;
}

function openDarDialog(notice) {
    dar.open = true;
    dar.saved = false;
    $('darRows').textContent = '';
    (darDraft.length ? darDraft : [{}]).forEach((d) => addDarRow(d));
    updateDarTotal();
    $('btnDarSubmit').textContent = 'Submit & Clock Out';
    $('darMessage').textContent = "What did you work on today? Submit your DAR and we'll clock you out.";
    showError($('darError'), notice || '');
    showDarAlert();
    setDarBusy(false);
    $('darOverlay').classList.remove('hidden');
    $('darOverlay').setAttribute('aria-hidden', 'false');
    const firstEmpty = Array.from($('darRows').querySelectorAll('textarea')).find((t) => !t.value) || $('darRows').querySelector('textarea');
    firstEmpty?.focus();
}

function closeDarDialog() {
    dar.open = false;
    dar.busy = false;
    $('darOverlay').classList.add('hidden');
    $('darOverlay').setAttribute('aria-hidden', 'true');
}

// Popups already answered in this Clock Out attempt: the server asks again unless every request says so.
let clockOutSeen = {};

// Ends the session. Returns the agent's result; the dashboard is refreshed either way.
async function performClockOut(options) {
    Object.assign(clockOutSeen, options);
    let r;
    try {
        r = await window.agent.clockOut({ ...clockOutSeen });
    } catch (err) {
        r = { ok: false, message: err?.message || 'Clock out failed.' };
    }
    await refresh().catch(() => {});
    return r || { ok: false, message: 'Clock out failed.' };
}

// Opens whichever popup the server says is still outstanding. False when it was not one of those.
function openNextPopup(r) {
    if (r.dar_required) openDarDialog(r.message);
    else if (r.overdue_required) openOverduePopup(r.overdue);
    else if (r.done_tasks_required) openDoneTasksPopup(r.done_tasks);
    else if (r.task_reminders_required) openReminderPopup(r.task_reminders);
    else if (r.chat_required) openChatPopup(r.chat_replies);
    else if (r.assign_task_required) openAssignPopup(r.assign_task);
    else return false;
    return true;
}

const POPUP_FLAGS = ['dar_required', 'overdue_required', 'done_tasks_required', 'task_reminders_required', 'chat_required', 'assign_task_required'];

// True when the server is asking for a popup other than the one (`own`) that is already open.
function otherPopupDue(r, own) {
    return POPUP_FLAGS.some((flag) => flag !== own && r[flag]);
}

async function startClockOutFlow() {
    if (clockOutFlowBusy || dar.open || od.open || dtp.open || rm.open || chp.open || atp.open || !isClockedIn()) return;
    clockOutFlowBusy = true;
    clockOutSeen = {};
    const btn = $('btnClockOut');
    btn.disabled = true;
    try {
        const st = await window.agent.darStatus();
        if (st?.ok && st.satisfied) {
            // DAR already filed today: only the task popups may be left.
            if (st.overdue) { openOverduePopup(st.overdue); return; }
            if (st.done_tasks) { openDoneTasksPopup(st.done_tasks); return; }
            if (st.task_reminders) { openReminderPopup(st.task_reminders); return; }
            if (st.chat_replies) { openChatPopup(st.chat_replies); return; }
            if (st.assign_task) { openAssignPopup(st.assign_task); return; }
            if (!confirm('Clock out and stop tracking?')) return;
            const r = await performClockOut();
            if (r.ok || openNextPopup(r)) return;
            alert(r.message || 'Clock out failed.');
            return;
        }
        // Not filed yet (or the status could not be read: the server decides at clock-out).
        openDarDialog(st?.ok ? '' : (st?.message || ''));
    } finally {
        btn.disabled = false;
        clockOutFlowBusy = false;
    }
}

// After a successful DAR save: clock out, or explain what is left to do.
async function finishDarAndClockOut({ errorEl, retryLabel }) {
    const r = await performClockOut();
    if (r.ok || otherPopupDue(r, 'dar_required')) {
        darDraft = [{ task: '', minutes: '' }];
        closeDarDialog();
        if (!r.ok) openNextPopup(r);
        return;
    }
    setDarBusy(false);
    showError(errorEl, r.message || 'Clock out failed. Please try again.');
    if (retryLabel) $('btnDarSubmit').textContent = retryLabel;
}

async function onDarSubmit() {
    if (dar.busy) return;
    showError($('darError'), '');

    if (!dar.saved) {
        const built = window.DarForm.buildDarTasks(readDarRows());
        if (!built.ok) { showError($('darError'), built.message); return; }
        setDarBusy(true);
        $('btnDarSubmit').textContent = 'Saving DAR…';
        const saved = await window.agent.darSubmit({ tasks: built.tasks });
        if (!saved?.ok) {
            setDarBusy(false);
            $('btnDarSubmit').textContent = 'Submit & Clock Out';
            showError($('darError'), saved?.message || 'Could not save your DAR. Please try again.');
            return;
        }
        dar.saved = true; // never submit the same DAR twice if clock out has to be retried
        $('darMessage').textContent = 'Your DAR is saved.';
    } else {
        setDarBusy(true);
    }

    $('btnDarSubmit').textContent = 'Clocking out…';
    await finishDarAndClockOut({ errorEl: $('darError'), retryLabel: 'Retry Clock Out' });
}

// ---- Overdue tasks popup -------------------------------------------------
const od = { open: false, busy: false, kind: '' };

function setOverdueBusy(busy) {
    od.busy = busy;
    $('odAccept').disabled = busy;
    $('btnOdCancel').disabled = busy;
    $('btnOdSubmit').disabled = busy || !$('odAccept').checked;
}

function openOverduePopup(figures) {
    const { pickOverdueAlert, formatFigure } = window.OverduePopup;
    const alertMsg = pickOverdueAlert(od.kind);
    od.kind = alertMsg.kind;
    od.open = true;
    $('odCard').dataset.tone = alertMsg.kind;
    $('odBadge').textContent = alertMsg.badge;
    $('odTitle').textContent = alertMsg.title;
    $('odAlertText').textContent = alertMsg.text;
    $('odCurrent').textContent = formatFigure(figures?.current);
    $('odAverage').textContent = formatFigure(figures?.average);
    $('odDaysLate').textContent = formatFigure(figures?.days_late);
    $('odScore').textContent = formatFigure(figures?.score, ' / 5');
    if (figures?.declaration) $('odDeclaration').textContent = figures.declaration;
    $('odAccept').checked = false; // ticked afresh every time
    $('btnOdSubmit').textContent = 'Submit & Clock Out';
    showError($('odError'), '');
    setOverdueBusy(false);
    $('odOverlay').classList.remove('hidden');
    $('odOverlay').setAttribute('aria-hidden', 'false');
    $('odAccept').focus();
}

function closeOverduePopup() {
    od.open = false;
    od.busy = false;
    $('odOverlay').classList.add('hidden');
    $('odOverlay').setAttribute('aria-hidden', 'true');
}

async function onOverdueSubmit() {
    if (od.busy || !$('odAccept').checked) return;
    showError($('odError'), '');
    setOverdueBusy(true);
    $('btnOdSubmit').textContent = 'Submitting…';

    let r = await window.agent.overdueDeclare();
    if (r?.ok) {
        $('btnOdSubmit').textContent = 'Clocking out…';
        r = await performClockOut();
        if (r.ok) { closeOverduePopup(); return; }
        if (otherPopupDue(r, 'overdue_required')) { closeOverduePopup(); openNextPopup(r); return; }
    }

    $('btnOdSubmit').textContent = 'Submit & Clock Out';
    setOverdueBusy(false);
    showError($('odError'), r?.message || 'Could not submit. Please try again.');
}

function initOverduePopup() {
    $('odAccept').onchange = () => { $('btnOdSubmit').disabled = od.busy || !$('odAccept').checked; };
    $('btnOdSubmit').onclick = onOverdueSubmit;
    $('btnOdCancel').onclick = () => { if (!od.busy) closeOverduePopup(); };
    document.addEventListener('keydown', (e) => {
        if (od.open && !od.busy && e.key === 'Escape') closeOverduePopup();
    });
}

// ---- Done tasks popup ----------------------------------------------------
const dtp = { open: false, busy: false };

function renderDoneTasks(info) {
    const count = Number(info?.count) || 0;
    const tasks = count === 1 ? 'done task' : 'done tasks';
    $('dtTitle').textContent = `${count} ${tasks} waiting for you`;
    $('dtText').textContent = info?.must_clear
        ? 'Tasks you assigned are marked Done. Check them and clear them before you clock out.'
        : 'Tasks you assigned are marked Done. Please check them and clear them.';
    $('btnDtClockOut').textContent = info?.must_clear ? "I've cleared them — Clock Out" : 'Clock Out';
}

function setDoneTasksBusy(busy) {
    dtp.busy = busy;
    ['btnDtOpen', 'btnDtClockOut', 'btnDtCancel'].forEach((id) => { $(id).disabled = busy; });
}

function openDoneTasksPopup(info) {
    dtp.open = true;
    renderDoneTasks(info);
    showError($('dtError'), '');
    setDoneTasksBusy(false);
    $('dtOverlay').classList.remove('hidden');
    $('dtOverlay').setAttribute('aria-hidden', 'false');
    $('btnDtOpen').focus();
}

function closeDoneTasksPopup() {
    dtp.open = false;
    dtp.busy = false;
    $('dtOverlay').classList.add('hidden');
    $('dtOverlay').setAttribute('aria-hidden', 'true');
}

async function onDoneTasksClockOut() {
    if (dtp.busy) return;
    showError($('dtError'), '');
    setDoneTasksBusy(true);
    const r = await performClockOut({ done_tasks_seen: true });
    if (r.ok) { closeDoneTasksPopup(); return; }
    if (otherPopupDue(r, 'done_tasks_required')) { closeDoneTasksPopup(); openNextPopup(r); return; }
    setDoneTasksBusy(false);
    if (r.done_tasks_required) renderDoneTasks(r.done_tasks);
    showError($('dtError'), r.message || 'Clock out failed. Please try again.');
}

function initDoneTasksPopup() {
    $('btnDtOpen').onclick = () => window.agent.openDoneTasks();
    $('btnDtClockOut').onclick = onDoneTasksClockOut;
    $('btnDtCancel').onclick = () => { if (!dtp.busy) closeDoneTasksPopup(); };
    document.addEventListener('keydown', (e) => {
        if (dtp.open && !dtp.busy && e.key === 'Escape') closeDoneTasksPopup();
    });
}

// ---- Remind the team popup -----------------------------------------------
const rm = { open: false, busy: false };

function renderReminders(info) {
    const people = Number(info?.people) || 0;
    const tasks = Number(info?.tasks) || 0;
    $('rmTitle').textContent = `${people} ${people === 1 ? 'person has' : 'people have'} pending tasks`;
    $('rmText').textContent = `${tasks} ${tasks === 1 ? 'task' : 'tasks'} you assigned ${tasks === 1 ? 'is' : 'are'} not finished. `
        + 'Send everyone a chat message to complete them.';
    $('rmList').textContent = '';
    (info?.recipients || []).forEach((person) => {
        const row = document.createElement('li');
        const name = document.createElement('span');
        const count = document.createElement('span');
        name.textContent = person.name;
        count.textContent = `${person.tasks} ${person.tasks === 1 ? 'task' : 'tasks'}`;
        row.append(name, count);
        $('rmList').appendChild(row);
    });
    $('btnRmSkip').hidden = !!info?.must_send;
}

function setReminderBusy(busy) {
    rm.busy = busy;
    ['rmNote', 'btnRmSend', 'btnRmSkip', 'btnRmCancel'].forEach((id) => { $(id).disabled = busy; });
}

function openReminderPopup(info) {
    rm.open = true;
    renderReminders(info);
    $('btnRmSend').textContent = 'Send to All & Clock Out';
    showError($('rmError'), '');
    setReminderBusy(false);
    $('rmOverlay').classList.remove('hidden');
    $('rmOverlay').setAttribute('aria-hidden', 'false');
    $('btnRmSend').focus();
}

function closeReminderPopup() {
    rm.open = false;
    rm.busy = false;
    $('rmOverlay').classList.add('hidden');
    $('rmOverlay').setAttribute('aria-hidden', 'true');
}

function showReminderFailure(message) {
    $('btnRmSend').textContent = 'Send to All & Clock Out';
    setReminderBusy(false);
    showError($('rmError'), message);
}

async function clockOutFromReminders(options) {
    const r = await performClockOut(options);
    if (r.ok) { closeReminderPopup(); return; }
    if (otherPopupDue(r, 'task_reminders_required')) { closeReminderPopup(); openNextPopup(r); return; }
    if (r.task_reminders_required) renderReminders(r.task_reminders);
    showReminderFailure(r.message || 'Clock out failed. Please try again.');
}

async function onReminderSend() {
    if (rm.busy) return;
    showError($('rmError'), '');
    setReminderBusy(true);
    $('btnRmSend').textContent = 'Sending…';

    const sent = await window.agent.sendTaskReminders({ note: $('rmNote').value });
    if (!sent?.ok) { showReminderFailure(sent?.message || 'Could not send the messages. Please try again.'); return; }
    if (sent.failed > 0) {
        if (sent.task_reminders) renderReminders(sent.task_reminders);
        showReminderFailure(`${sent.failed} message(s) could not be sent. Please try again.`);
        return;
    }
    $('btnRmSend').textContent = 'Clocking out…';
    await clockOutFromReminders();
}

async function onReminderSkip() {
    if (rm.busy) return;
    showError($('rmError'), '');
    setReminderBusy(true);
    await clockOutFromReminders({ task_reminders_seen: true });
}

function initReminderPopup() {
    $('btnRmSend').onclick = onReminderSend;
    $('btnRmSkip').onclick = onReminderSkip;
    $('btnRmCancel').onclick = () => { if (!rm.busy) closeReminderPopup(); };
    document.addEventListener('keydown', (e) => {
        if (rm.open && !rm.busy && e.key === 'Escape') closeReminderPopup();
    });
}

// ---- Unread chats popup ----------------------------------------------------
const chp = { open: false, busy: false };

function renderChats(info) {
    const chats = Number(info?.chats) || 0;
    const messages = Number(info?.messages) || 0;
    $('chTitle').textContent = chats
        ? `${chats} ${chats === 1 ? 'chat is' : 'chats are'} waiting for your reply`
        : 'All caught up';
    $('chText').textContent = chats
        ? `You have ${messages} unread ${messages === 1 ? 'message' : 'messages'}. Please reply to them all.`
        : 'You have no unread chat messages. You can clock out.';
    $('chList').textContent = '';
    (info?.list || []).forEach((chat) => {
        const row = document.createElement('li');
        const link = document.createElement('button');
        const name = document.createElement('span');
        const count = document.createElement('span');
        link.type = 'button';
        name.textContent = chat.name;
        count.textContent = `${chat.unread} unread · Reply ↗`;
        link.append(name, count);
        link.onclick = () => window.agent.openChat(chat.id);
        row.appendChild(link);
        $('chList').appendChild(row);
    });
    $('chList').hidden = !chats;
    $('btnChClockOut').textContent = info?.must_clear ? "I've replied — Clock Out" : 'Clock Out';
}

function setChatBusy(busy) {
    chp.busy = busy;
    ['btnChOpen', 'btnChClockOut', 'btnChCancel'].forEach((id) => { $(id).disabled = busy; });
    $('chList').querySelectorAll('button').forEach((el) => { el.disabled = busy; });
}

function openChatPopup(info) {
    chp.open = true;
    renderChats(info);
    showError($('chError'), '');
    setChatBusy(false);
    $('chOverlay').classList.remove('hidden');
    $('chOverlay').setAttribute('aria-hidden', 'false');
    $('btnChOpen').focus();
}

function closeChatPopup() {
    chp.open = false;
    chp.busy = false;
    $('chOverlay').classList.add('hidden');
    $('chOverlay').setAttribute('aria-hidden', 'true');
}

// Back from replying in the browser: show what is still unread.
async function refreshChatPopup() {
    if (!chp.open || chp.busy) return;
    const st = await window.agent.darStatus();
    if (st?.ok && chp.open && !chp.busy) renderChats(st.chat_replies);
}

async function onChatClockOut() {
    if (chp.busy) return;
    showError($('chError'), '');
    setChatBusy(true);
    const r = await performClockOut({ chat_seen: true });
    if (r.ok) { closeChatPopup(); return; }
    if (otherPopupDue(r, 'chat_required')) {
        closeChatPopup();
        openNextPopup(r);
        return;
    }
    setChatBusy(false);
    if (r.chat_required) renderChats(r.chat_replies);
    showError($('chError'), r.message || 'Clock out failed. Please try again.');
}

function initChatPopup() {
    $('btnChOpen').onclick = () => window.agent.openChat();
    $('btnChClockOut').onclick = onChatClockOut;
    $('btnChCancel').onclick = () => { if (!chp.busy) closeChatPopup(); };
    window.addEventListener('focus', () => { refreshChatPopup().catch(() => {}); });
    document.addEventListener('keydown', (e) => {
        if (chp.open && !chp.busy && e.key === 'Escape') closeChatPopup();
    });
}

// ---- Assign tasks popup ----------------------------------------------------
const atp = { open: false, busy: false };

function renderAssign(info) {
    const due = !!info;
    $('atTitle').textContent = due ? 'Did you forget to assign a task?' : 'Task assigned';
    $('atText').textContent = due
        ? 'You have not assigned any task today. If your team needs work for tomorrow, assign it in Task Manager now.'
            + (info.last_assigned ? ` You last assigned one on ${info.last_assigned}.` : '')
        : 'You have assigned a task today. You can clock out.';
    $('btnAtClockOut').textContent = due ? 'Nothing to assign — Clock Out' : 'Clock Out';
}

function setAssignBusy(busy) {
    atp.busy = busy;
    ['btnAtOpen', 'btnAtClockOut', 'btnAtCancel'].forEach((id) => { $(id).disabled = busy; });
}

function openAssignPopup(info) {
    atp.open = true;
    renderAssign(info);
    showError($('atError'), '');
    setAssignBusy(false);
    $('atOverlay').classList.remove('hidden');
    $('atOverlay').setAttribute('aria-hidden', 'false');
    $('btnAtOpen').focus();
}

function closeAssignPopup() {
    atp.open = false;
    atp.busy = false;
    $('atOverlay').classList.add('hidden');
    $('atOverlay').setAttribute('aria-hidden', 'true');
}

// Back from the Task Manager: say so if a task has now been assigned.
async function refreshAssignPopup() {
    if (!atp.open || atp.busy) return;
    const st = await window.agent.darStatus();
    if (st?.ok && atp.open && !atp.busy) renderAssign(st.assign_task);
}

async function onAssignClockOut() {
    if (atp.busy) return;
    showError($('atError'), '');
    setAssignBusy(true);
    const r = await performClockOut({ assign_task_seen: true });
    if (r.ok) { closeAssignPopup(); return; }
    if (otherPopupDue(r, 'assign_task_required')) { closeAssignPopup(); openNextPopup(r); return; }
    setAssignBusy(false);
    showError($('atError'), r.message || 'Clock out failed. Please try again.');
}

function initAssignPopup() {
    $('btnAtOpen').onclick = () => window.agent.openAssignTask();
    $('btnAtClockOut').onclick = onAssignClockOut;
    $('btnAtCancel').onclick = () => { if (!atp.busy) closeAssignPopup(); };
    window.addEventListener('focus', () => { refreshAssignPopup().catch(() => {}); });
    document.addEventListener('keydown', (e) => {
        if (atp.open && !atp.busy && e.key === 'Escape') closeAssignPopup();
    });
}

// ---- Clock In: check Done tasks before starting work -------------------------
const swp = { open: false, busy: false };

function renderStartWork(info) {
    const count = Number(info?.count) || 0;
    $('swTitle').textContent = count
        ? `${count} done ${count === 1 ? 'task' : 'tasks'} to check`
        : 'All clear';
    $('swText').textContent = count
        ? 'Tasks you assigned are marked Done. Check them and delete them before you start work.'
        : 'No done tasks are left to check. Start your work.';
    $('btnSwOpen').hidden = !count;
}

function openStartWorkPopup(info) {
    swp.open = true;
    renderStartWork(info);
    $('swOverlay').classList.remove('hidden');
    $('swOverlay').setAttribute('aria-hidden', 'false');
    $(info ? 'btnSwOpen' : 'btnSwStart').focus();
}

function closeStartWorkPopup() {
    swp.open = false;
    $('swOverlay').classList.add('hidden');
    $('swOverlay').setAttribute('aria-hidden', 'true');
}

async function performClockIn() {
    $('btnClockIn').disabled = true;
    const r = await window.agent.clockIn();
    $('btnClockIn').disabled = false;
    if (!r.ok) {
        if (r.camera_required) { cameraNotice = r.message || cameraPolicy.message; renderCamera(cameraController?.getState()); }
        alert(r.message || 'Clock in failed.');
        return;
    }
    await refresh();
}

// Reminds first; if the check cannot be made, clock in goes straight ahead.
async function startClockInFlow() {
    if (swp.busy || swp.open || isClockedIn()) return;
    swp.busy = true;
    $('btnClockIn').disabled = true;
    let check = null;
    try {
        check = await window.agent.startWorkCheck();
    } catch (_) { /* never hold up the start of a shift */ }
    swp.busy = false;
    $('btnClockIn').disabled = false;
    if (check?.done_tasks) openStartWorkPopup(check.done_tasks);
    else await performClockIn();
}

// Back from the Task Manager: show what is still left.
async function refreshStartWorkPopup() {
    if (!swp.open) return;
    const check = await window.agent.startWorkCheck();
    if (check?.ok && swp.open) renderStartWork(check.done_tasks);
}

function initStartWorkPopup() {
    $('btnSwOpen').onclick = () => window.agent.openDoneTasks();
    $('btnSwStart').onclick = async () => { closeStartWorkPopup(); await performClockIn(); };
    $('btnSwCancel').onclick = closeStartWorkPopup;
    window.addEventListener('focus', () => { refreshStartWorkPopup().catch(() => {}); });
    document.addEventListener('keydown', (e) => {
        if (swp.open && e.key === 'Escape') closeStartWorkPopup();
    });
}

function initDarDialog() {
    $('btnDarAdd').onclick = () => { addDarRow({}).focus(); updateDarTotal(); };
    $('btnDarSubmit').onclick = onDarSubmit;
    $('btnDarCancel').onclick = () => { if (!dar.busy) closeDarDialog(); };

    document.addEventListener('keydown', (e) => {
        if (!dar.open || dar.busy) return;
        if (e.key === 'Escape') {
            closeDarDialog();
        } else if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) {
            onDarSubmit();
        }
    });
}

async function paintAgentVersion() {
    if (!window.agent?.getAgentVersion || !$('agentVersionLabel')) return;
    try {
        const info = await window.agent.getAgentVersion();
        const current = info?.current || info?.latest;
        if (current) $('agentVersionLabel').textContent = `v${current}`;
    } catch (_) { /* keep build fallback */ }
}

async function init() {
    await paintAgentVersion();
    if (typeof window.agent.onToday === 'function') {
        window.agent.onToday((today) => applyDailyFromToday(today));
    }

    if (typeof window.agent.onStats === 'function') {
        window.agent.onStats((live) => {
            if (live?.today) applyDailyFromToday(live.today);
            if (!views.dash.classList.contains('active')) return;
            applyUi(live);
        });
    }

    if (typeof window.agent.onSessionPaused === 'function') {
        window.agent.onSessionPaused(() => refresh().catch(() => {}));
    }

    if (typeof window.agent.onShow === 'function') {
        window.agent.onShow(() => refresh().catch(() => {}));
    }

    if (typeof window.agent.onUpdateAvailable === 'function') {
        window.agent.onUpdateAvailable((payload) => showUpdateOverlay(payload));
    }

    if (typeof window.agent.onForcedSignOut === 'function') {
        window.agent.onForcedSignOut((payload) => {
            syncFromServer({ session: null, today: null });
            showView('login');
            showError($('loginError'), payload?.message || 'You were signed out by an administrator.');
        });
    }

    if (typeof window.agent.onAutoClockOut === 'function') {
        window.agent.onAutoClockOut(async (payload) => {
            await refresh().catch(() => {});
            showError($('idleNotice'), payload?.message || 'You were clocked out automatically after a period without activity.');
        });
    }

    if (typeof window.agent.onLoginStatus === 'function') {
        window.agent.onLoginStatus((payload) => {
            setLoginPill(!!payload?.clockOn, payload?.label, payload?.tone);
        });
    }

    const openUpdate = async (btn) => {
        if (btn) btn.disabled = true;
        try {
            await window.agent.openUpdateDownload();
        } finally {
            if (btn) btn.disabled = false;
        }
    };
    if ($('btnUpdateNow')) {
        $('btnUpdateNow').onclick = () => openUpdate($('btnUpdateNow'));
    }
    if ($('btnUpdateBanner')) {
        $('btnUpdateBanner').onclick = () => openUpdate($('btnUpdateBanner'));
    }
    if ($('btnUpdateLater')) {
        $('btnUpdateLater').onclick = async () => {
            await window.agent.snoozeUpdate();
        };
    }

    $('btnSaveSetup').onclick = async () => {
        const url = $('apiUrl').value.trim();
        if (!url) { showError($('setupError'), 'Please enter the server URL.'); return; }
        $('btnSaveSetup').disabled = true;
        const r = await window.agent.saveSetup({ apiUrl: url });
        $('btnSaveSetup').disabled = false;
        if (!r.ok) { showError($('setupError'), r.message || 'Could not save.'); return; }
        showError($('setupError'), '');
        await refresh();
    };

    $('btnLogin').onclick = async () => {
        showError($('loginError'), '');
        $('btnLogin').disabled = true;
        $('btnLogin').textContent = 'Signing in…';
        try {
            const r = await window.agent.login({
                email: $('email').value.trim(),
                password: $('password').value,
            });
            if (!r.ok) {
                showError($('loginError'), r.message || 'Login failed.');
                return;
            }
            $('userName').textContent = r.user?.name || 'Employee';
            $('userEmail').textContent = r.user?.email || '';
            showView('dash');
            await refresh({ user: r.user });
        } catch (err) {
            showError($('loginError'), err?.message || 'Sign in failed.');
        } finally {
            $('btnLogin').disabled = false;
            $('btnLogin').textContent = 'Sign In';
        }
    };

    $('btnGoogleLogin').onclick = async () => {
        showError($('loginError'), '');
        $('btnGoogleLogin').disabled = true;
        $('btnGoogleLoginLabel').textContent = 'Waiting for Google sign-in…';
        try {
            const r = await window.agent.googleLogin();
            if (!r.ok) {
                showError($('loginError'), r.message || 'Google sign-in failed.');
                return;
            }
            $('userName').textContent = r.user?.name || 'Employee';
            $('userEmail').textContent = r.user?.email || '';
            showView('dash');
            await refresh({ user: r.user });
        } catch (err) {
            showError($('loginError'), err?.message || 'Google sign-in failed.');
        } finally {
            $('btnGoogleLogin').disabled = false;
            $('btnGoogleLoginLabel').textContent = 'Sign in with Google';
        }
    };

    $('btnChangeServer').onclick = async () => {
        await window.agent.signOut();
        $('apiUrl').value = (await window.agent.getSetup()).apiUrl || '';
        showView('setup');
    };

    $('btnSignOut').onclick = async () => {
        if (!confirm('Sign out of 5Core Attendance?')) return;
        await window.agent.signOut();
        $('password').value = '';
        await refresh();
    };

    initStartWorkPopup();
    $('btnClockIn').onclick = () => startClockInFlow();
    if (typeof window.agent.onRequestClockIn === 'function') {
        // Tray menu "Clock In" when there are Done tasks to check: same reminder as the button.
        window.agent.onRequestClockIn(async () => {
            await refresh().catch(() => {});
            startClockInFlow();
        });
    }

    initDarDialog();
    initOverduePopup();
    initDoneTasksPopup();
    initReminderPopup();
    initChatPopup();
    initAssignPopup();
    $('btnClockOut').onclick = () => startClockOutFlow();
    if (typeof window.agent.onRequestClockOut === 'function') {
        // Tray menu "Clock Out": same DAR-first flow as the button.
        window.agent.onRequestClockOut(async () => {
            await refresh().catch(() => {});
            startClockOutFlow();
        });
    }

    $('btnPause').onclick = async () => {
        await window.agent.pause();
        await refresh();
    };

    $('btnResume').onclick = async () => {
        const r = await window.agent.resume();
        if (r && !r.ok && r.camera_required) {
            cameraNotice = r.message || cameraPolicy.message;
            renderCamera(cameraController?.getState());
            alert(cameraNotice);
            return;
        }
        await refresh();
    };

    ensureCameraController();
    if (typeof window.agent.onCameraPolicy === 'function') {
        window.agent.onCameraPolicy((data) => {
            cameraPolicy = { required: !!data?.required, message: data?.message || '' };
            renderCamera(cameraController?.getState());
            paintCameraHint();
        });
    }
    if (typeof window.agent.onCameraRequiredWarning === 'function') {
        window.agent.onCameraRequiredWarning((data) => {
            cameraNotice = data?.message || 'Your camera is OFF. Turn it on or your timer will pause.';
            renderCamera(cameraController?.getState());
        });
    }
    if (typeof window.agent.onCameraRequiredPaused === 'function') {
        window.agent.onCameraRequiredPaused(async (data) => {
            cameraNotice = data?.message || 'Your timer was paused because your camera was off.';
            await refresh();
            renderCamera(cameraController?.getState());
        });
    }
    if (typeof window.agent.onCameraStop === 'function') {
        window.agent.onCameraStop((data) => {
            cameraController?.forceStop();
            paintCameraHint();
            cameraNotice = data?.reason === 'president' ? 'Your President turned your camera off.' : '';
            renderCamera(cameraController?.getState());
        });
    }
    $('btnCameraOn').onclick = async () => {
        cameraNotice = '';
        const c = ensureCameraController();
        if (!c) return;
        await c.enable();
        paintCameraHint();
    };
    $('btnCameraOff').onclick = async () => {
        await cameraController?.disable();
        paintCameraHint();
    };
    paintCameraHint();

    $('btnMinimize').onclick = () => window.agent.minimizeToTray();

    await refresh();
}

init().catch((err) => {
    console.error('init failed', err);
    const loginError = document.getElementById('loginError');
    if (loginError) {
        loginError.textContent = 'App failed to start. Please restart the app.';
        loginError.classList.add('show');
    }
});
