<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; background: #0b1220; color: #e2e8f0; font-family: Inter, system-ui, -apple-system, sans-serif; }
        body { display: flex; flex-direction: column; }
        .lv-bar {
            display: flex; align-items: center; justify-content: space-between; gap: 1rem;
            padding: .7rem 1rem; background: #111827; border-bottom: 1px solid #1f2937;
        }
        .lv-who { min-width: 0; }
        .lv-name { font-weight: 700; font-size: .98rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .lv-meta { font-size: .75rem; color: #94a3b8; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .lv-actions { display: flex; align-items: center; gap: .75rem; flex-shrink: 0; }
        .lv-rec {
            display: inline-flex; align-items: center; gap: .4rem;
            font-size: .72rem; font-weight: 700; letter-spacing: .04em; color: #fecaca;
            background: rgba(239, 68, 68, .14); border: 1px solid rgba(239, 68, 68, .35);
            border-radius: 999px; padding: .25rem .65rem;
        }
        .lv-rec-dot {
            width: 8px; height: 8px; border-radius: 50%; background: #ef4444;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, .25); animation: lvPulse 1.2s infinite;
        }
        .lv-timer { font-variant-numeric: tabular-nums; font-weight: 700; color: #f8fafc; min-width: 4.2rem; text-align: right; }
        .lv-stage { flex: 1; display: flex; align-items: center; justify-content: center; position: relative; overflow: hidden; background: #020617; }
        .lv-stage video, .lv-stage canvas { max-width: 100%; max-height: 100%; object-fit: contain; display: none; background: #000; }
        .lv-stage video.is-on, .lv-stage canvas.is-on { display: block; width: 100%; height: 100%; }
        .lv-wait {
            position: absolute; inset: 0; display: flex; flex-direction: column;
            align-items: center; justify-content: center; text-align: center; padding: 2rem; gap: .5rem;
        }
        .lv-wait h2 { margin: 0; font-size: 1.05rem; }
        .lv-wait p { margin: 0; color: #94a3b8; font-size: .85rem; max-width: 30rem; line-height: 1.45; }
        .lv-spin {
            width: 28px; height: 28px; border: 3px solid #334155; border-top-color: #38bdf8;
            border-radius: 50%; animation: lvSpin .8s linear infinite; margin-bottom: .6rem;
        }
        .lv-foot { padding: .45rem 1rem; font-size: .72rem; color: #64748b; border-top: 1px solid #1f2937; background: #0f172a; }
        @keyframes lvPulse { 50% { opacity: .35; } }
        @keyframes lvSpin { to { transform: rotate(360deg); } }
        /* Floating employee webcam box (President only). Lives inside the stage, never over the header / footer. */
        .cam-box {
            position: absolute; z-index: 5; display: flex; flex-direction: column;
            background: #0f172a; border: 1px solid #334155; border-radius: 12px; overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .55); user-select: none; touch-action: none;
        }
        .cam-head {
            display: flex; align-items: center; gap: .4rem; padding: .35rem .5rem;
            background: #111827; cursor: grab; min-height: 2rem;
        }
        .cam-head:active { cursor: grabbing; }
        .cam-name { flex: 1; min-width: 0; font-size: .75rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .cam-badge {
            display: inline-flex; align-items: center; gap: .3rem; flex-shrink: 0;
            font-size: .62rem; font-weight: 700; letter-spacing: .03em; color: #94a3b8;
        }
        .cam-badge::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: #64748b; }
        .cam-box[data-state="on"] .cam-badge { color: #86efac; }
        .cam-box[data-state="on"] .cam-badge::before { background: #22c55e; box-shadow: 0 0 0 3px rgba(34, 197, 94, .25); }
        .cam-box[data-state="connecting"] .cam-badge { color: #fcd34d; }
        .cam-box[data-state="connecting"] .cam-badge::before { background: #f59e0b; animation: lvPulse 1.2s infinite; }
        .cam-btn {
            flex-shrink: 0; width: 1.35rem; height: 1.35rem; padding: 0; border: 0; border-radius: 6px;
            background: #1f2937; color: #e2e8f0; font-size: .85rem; line-height: 1; cursor: pointer;
        }
        .cam-btn:hover { background: #334155; }
        .cam-body { position: relative; width: 100%; aspect-ratio: 4 / 3; background: #020617; }
        .cam-feed { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; display: none; background: #000; }
        .cam-box[data-state="on"] .cam-feed { display: block; }
        .cam-off {
            position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center;
            justify-content: center; gap: .4rem; font-size: .72rem; color: #94a3b8;
        }
        .cam-box[data-state="on"] .cam-off { display: none; }
        .cam-avatar { width: 38%; max-width: 96px; aspect-ratio: 1; border-radius: 50%; object-fit: cover; background: #1f2937; }
        .cam-resize {
            position: absolute; left: 0; bottom: 0; width: 18px; height: 18px; cursor: nesw-resize; z-index: 2;
            background: linear-gradient(45deg, transparent 50%, rgba(148, 163, 184, .8) 50%, rgba(148, 163, 184, .8) 58%, transparent 58%, transparent 72%, rgba(148, 163, 184, .8) 72%, rgba(148, 163, 184, .8) 80%, transparent 80%);
            transform: scaleX(-1);
        }
        .cam-box.is-min .cam-body, .cam-box.is-min .cam-resize { display: none; }
    </style>
</head>
<body>
    <div class="lv-bar">
        <div class="lv-who">
            <div class="lv-name">{{ $employee->name }}</div>
            <div class="lv-meta" id="liveMeta">Starting live video…</div>
        </div>
        <div class="lv-actions">
            <span class="lv-rec" id="recBadge"><span class="lv-rec-dot"></span> REC</span>
            <span class="lv-timer" id="liveTimer">00:00</span>
        </div>
    </div>
    <div class="lv-stage">
        <div class="lv-wait" id="liveWait">
            <div class="lv-spin"></div>
            <h2 id="waitTitle">Connecting live video</h2>
            <p id="waitText">Waiting for the employee desktop app to start sending the screen. This is a live stream, not a saved screenshot.</p>
        </div>
        <video id="liveVideo" autoplay muted playsinline></video>
        <canvas id="liveCanvas"></canvas>
        @if (! empty($camera))
        <div class="cam-box" id="camBox" data-state="off" aria-label="Employee camera">
            <div class="cam-head" id="camHead">
                <span class="cam-name">{{ $employee->name }}</span>
                <span class="cam-badge" id="camBadge">Camera OFF</span>
                <button type="button" class="cam-btn cam-off-btn" id="camTurnOff" title="Turn the employee's camera off" style="display:none;width:auto;padding:0 8px">Turn OFF</button>
                <button type="button" class="cam-btn" id="camMin" title="Minimize camera" aria-label="Minimize camera">&minus;</button>
            </div>
            <div class="cam-body">
                <img class="cam-feed" id="camFeed" alt="{{ $employee->name }} camera">
                <div class="cam-off">
                    <img class="cam-avatar" id="camAvatar" src="{{ $camera['avatar_url'] }}" alt="{{ $employee->name }}">
                    <span id="camOffText">Camera OFF</span>
                </div>
            </div>
            <div class="cam-resize" id="camResize" title="Drag to resize"></div>
        </div>
        @endif
    </div>
    <div class="lv-foot">Live video and recording run only while this window is open. Close the window to stop.</div>

    <script>
    (function () {
        const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const startUrl = @json($start_url);
        const defaultWaitTitle = @json($wait_title ?? 'Desktop app is not streaming yet');
        const defaultWaitText = @json($wait_text ?? 'Ask the employee to restart 5Core Attendance while this window stays open, or install the latest app from /attendance/agent.');
        let waitTitleCopy = defaultWaitTitle;
        let waitTextCopy = defaultWaitText;
        const video = document.getElementById('liveVideo');
        const canvas = document.getElementById('liveCanvas');
        const ctx = canvas.getContext('2d');
        const wait = document.getElementById('liveWait');
        const waitTitle = document.getElementById('waitTitle');
        const waitText = document.getElementById('waitText');
        const metaEl = document.getElementById('liveMeta');
        const timerEl = document.getElementById('liveTimer');
        const loader = new Image();
        let urls = null;
        let pollTimer = null;
        let pingTimer = null;
        let startedAt = Date.now();
        let firstFrameAt = 0;
        let lastObjectUrl = null;
        let shuttingDown = false;
        let recorder = null;
        let recChunks = [];
        let recMime = '';
        let recPromise = null;
        let videoBound = false;

        function headers(json) {
            const h = { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' };
            if (json) h.Accept = 'application/json';
            return h;
        }

        // ---- Employee camera box (President only; separate from the screen video and never recorded) ----
        const camCfg = @json($camera ?? null);
        let camStopped = false;
        let camObjectUrl = null;
        let camTimer = null;
        const camBox = document.getElementById('camBox');
        if (camCfg && camBox) {
            const stage = camBox.parentElement;
            const camFeed = document.getElementById('camFeed');
            const camBadge = document.getElementById('camBadge');
            const camOffText = document.getElementById('camOffText');
            const camAvatar = document.getElementById('camAvatar');
            const camMin = document.getElementById('camMin');
            const camTurnOff = document.getElementById('camTurnOff');
            const camHead = document.getElementById('camHead');
            const camResize = document.getElementById('camResize');
            const LS_KEY = 'attendanceLiveCamBox';
            const MIN_W = 150;
            const fallbackAvatar = 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><rect width="96" height="96" fill="#1f2937"/><circle cx="48" cy="36" r="16" fill="#64748b"/><path d="M16 88c2-18 16-28 32-28s30 10 32 28z" fill="#64748b"/></svg>');
            camAvatar.addEventListener('error', function () { camAvatar.src = fallbackAvatar; });

            let box = { x: null, y: 12, w: Math.min(240, Math.max(MIN_W, Math.round(stage.clientWidth * 0.22))), min: false };
            try { Object.assign(box, JSON.parse(localStorage.getItem(LS_KEY) || '{}')); } catch (_) {}

            function maxW() { return Math.max(MIN_W, Math.min(480, Math.round(stage.clientWidth * 0.5))); }
            function applyBox() {
                box.w = Math.max(MIN_W, Math.min(maxW(), Number(box.w) || 240));
                camBox.style.width = box.w + 'px';
                camBox.classList.toggle('is-min', !!box.min);
                camMin.innerHTML = box.min ? '&#9633;' : '&minus;';
                camMin.title = box.min ? 'Restore camera' : 'Minimize camera';
                camMin.setAttribute('aria-label', camMin.title);
                // Clamp inside the stage so it can never cover the header bar or footer.
                const bw = camBox.offsetWidth, bh = camBox.offsetHeight;
                if (box.x === null) box.x = stage.clientWidth - bw - 12;
                box.x = Math.max(0, Math.min(stage.clientWidth - bw, box.x));
                box.y = Math.max(0, Math.min(Math.max(0, stage.clientHeight - bh), box.y));
                camBox.style.left = box.x + 'px';
                camBox.style.top = box.y + 'px';
            }
            function saveBox() { try { localStorage.setItem(LS_KEY, JSON.stringify(box)); } catch (_) {} }

            camMin.addEventListener('click', function () { box.min = !box.min; applyBox(); saveBox(); });
            window.addEventListener('resize', applyBox);

            let drag = null;
            camHead.addEventListener('pointerdown', function (e) {
                if (e.target.closest('button')) return;
                drag = { dx: e.clientX - box.x, dy: e.clientY - box.y };
                camHead.setPointerCapture(e.pointerId);
            });
            camHead.addEventListener('pointermove', function (e) {
                if (!drag) return;
                box.x = e.clientX - drag.dx;
                box.y = e.clientY - drag.dy;
                applyBox();
            });
            function endDrag() { if (drag) { drag = null; saveBox(); } }
            camHead.addEventListener('pointerup', endDrag);
            camHead.addEventListener('pointercancel', endDrag);

            let size = null;
            camResize.addEventListener('pointerdown', function (e) {
                size = { right: box.x + camBox.offsetWidth };
                camResize.setPointerCapture(e.pointerId);
                e.preventDefault();
            });
            camResize.addEventListener('pointermove', function (e) {
                if (!size) return;
                const stageLeft = stage.getBoundingClientRect().left;
                box.w = Math.max(MIN_W, Math.min(maxW(), size.right - (e.clientX - stageLeft)));
                box.x = size.right - box.w;
                applyBox();
            });
            function endSize() { if (size) { size = null; saveBox(); } }
            camResize.addEventListener('pointerup', endSize);
            camResize.addEventListener('pointercancel', endSize);

            // Once the employee switched it ON, only the President can turn it off (here).
            camTurnOff.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
            camTurnOff.addEventListener('click', async function () {
                if (!confirm('Turn off ' + @json($employee->name) + "'s camera?")) return;
                camTurnOff.disabled = true;
                try {
                    await fetch(camCfg.off_url, { method: 'POST', headers: headers(true), credentials: 'same-origin' });
                    setCamState('off');
                } catch (_) { /* the next poll shows the real state */ }
                camTurnOff.disabled = false;
            });

            function setCamState(next) {
                camTurnOff.style.display = next === 'off' ? 'none' : '';
                if (camBox.dataset.state === next) return;
                camBox.dataset.state = next;
                camBadge.textContent = next === 'on' ? 'Camera ON' : (next === 'connecting' ? 'Connecting…' : 'Camera OFF');
                camOffText.textContent = next === 'connecting' ? 'Waiting for camera…' : 'Camera OFF';
                if (next !== 'on') {
                    camFeed.removeAttribute('src');
                    if (camObjectUrl) { URL.revokeObjectURL(camObjectUrl); camObjectUrl = null; }
                }
            }

            async function camPoll() {
                if (camStopped) return;
                let delay = 2000;
                try {
                    const r = await fetch(camCfg.url, { headers: headers(false), cache: 'no-store', credentials: 'same-origin' });
                    if (r.status === 403) { camBox.style.display = 'none'; camStopped = true; return; }
                    const state = (r.headers.get('X-Camera-State') || 'off').toLowerCase();
                    if (r.status === 200 && state === 'on') {
                        const blob = await r.blob();
                        if (blob.size) {
                            const url = URL.createObjectURL(blob);
                            camFeed.src = url;
                            if (camObjectUrl) URL.revokeObjectURL(camObjectUrl);
                            camObjectUrl = url;
                            setCamState('on');
                            delay = 300;
                        }
                    } else if (state === 'connecting') {
                        setCamState('connecting');
                        delay = 500;
                    } else {
                        setCamState('off');
                    }
                } catch (_) {
                    // Network blip on the viewer side: keep what is shown and retry.
                }
                camTimer = setTimeout(camPoll, delay);
            }

            applyBox();
            camPoll();
        }

        function setWait(title, text, show) {
            waitTitle.textContent = title;
            waitText.textContent = text;
            wait.style.display = show ? 'flex' : 'none';
        }

        function formatClock(ms) {
            const s = Math.max(0, Math.floor(ms / 1000));
            const m = Math.floor(s / 60);
            return String(m).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
        }

        setInterval(function () {
            timerEl.textContent = formatClock(Date.now() - startedAt);
        }, 1000);

        function bindVideo() {
            if (videoBound) return;
            try {
                const stream = canvas.captureStream(8);
                video.srcObject = stream;
                // The canvas is only an off-screen frame buffer; show just the <video>
                // so the same stream is not rendered twice (split side by side).
                video.classList.add('is-on');
                canvas.classList.remove('is-on');
                video.play().catch(function () {});
                videoBound = true;
                startRecorder(stream);
            } catch (_) {
                // captureStream unsupported: fall back to showing the canvas alone.
                video.classList.remove('is-on');
                canvas.classList.add('is-on');
                videoBound = true;
            }
        }

        function pickRecorderMime() {
            const types = ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'];
            if (typeof MediaRecorder === 'undefined') return '';
            return types.find(function (t) { return MediaRecorder.isTypeSupported(t); }) || '';
        }

        function startRecorder(stream) {
            if (recorder || typeof MediaRecorder === 'undefined') return;
            recMime = pickRecorderMime();
            try {
                recorder = recMime
                    ? new MediaRecorder(stream, { mimeType: recMime, videoBitsPerSecond: 1200000 })
                    : new MediaRecorder(stream);
                recChunks = [];
                recorder.ondataavailable = function (e) {
                    if (e.data && e.data.size) recChunks.push(e.data);
                };
                recorder.start(2000);
            } catch (_) {
                recorder = null;
            }
        }

        function stopRecorder() {
            if (recPromise) return recPromise;
            recPromise = new Promise(function (resolve) {
                if (!recorder || recorder.state === 'inactive') {
                    resolve(recChunks.length ? new Blob(recChunks, { type: recMime || 'video/webm' }) : null);
                    return;
                }
                recorder.onstop = function () {
                    resolve(recChunks.length ? new Blob(recChunks, { type: recorder.mimeType || recMime || 'video/webm' }) : null);
                };
                try { recorder.requestData(); } catch (_) {}
                recorder.stop();
            });
            return recPromise;
        }

        function paintFrame(hideWait) {
            if (!loader.naturalWidth) return;
            if (canvas.width !== loader.naturalWidth || canvas.height !== loader.naturalHeight) {
                canvas.width = loader.naturalWidth;
                canvas.height = loader.naturalHeight;
            }
            ctx.drawImage(loader, 0, 0, canvas.width, canvas.height);
            bindVideo();
            if (hideWait) setWait('', '', false);
        }

        async function pullFrame() {
            if (!urls || shuttingDown) return;
            try {
                const r = await fetch(urls.frame, {
                    headers: headers(false),
                    cache: 'no-store',
                    credentials: 'same-origin',
                });
                if (r.status === 204 || !r.ok) {
                    if (!firstFrameAt && Date.now() - startedAt > 8000) {
                        setWait(waitTitleCopy, waitTextCopy, true);
                    }
                    return;
                }
                const type = (r.headers.get('Content-Type') || '').toLowerCase();
                if (type && type.indexOf('image/') !== 0) return;
                const blob = await r.blob();
                if (!blob.size) return;
                if (lastObjectUrl) URL.revokeObjectURL(lastObjectUrl);
                lastObjectUrl = URL.createObjectURL(blob);
                const source = (r.headers.get('X-Live-Source') || 'live').toLowerCase();
                const isLive = source === 'live';
                loader.onload = function () { paintFrame(isLive); };
                loader.src = lastObjectUrl;
                if (isLive) {
                    firstFrameAt = firstFrameAt || Date.now();
                } else if (!firstFrameAt && Date.now() - startedAt > 8000) {
                    setWait(waitTitleCopy, waitTextCopy, true);
                }
                const title = r.headers.get('X-Live-Window-Title') || '';
                const app = r.headers.get('X-Live-App-Name') || '';
                metaEl.textContent = [isLive ? 'Live video' : 'Last screen (waiting for live)', app, title].filter(Boolean).join(' — ');
            } catch (_) {}
        }

        async function ping() {
            if (!urls || shuttingDown) return;
            try {
                await fetch(urls.ping, { method: 'POST', headers: headers(true), credentials: 'same-origin' });
            } catch (_) {}
        }

        function beaconStop() {
            if (!urls) return;
            const body = new URLSearchParams();
            body.set('_token', csrf);
            body.set('reason', 'viewer_closed');
            try {
                navigator.sendBeacon(urls.stop, body);
            } catch (_) {
                fetch(urls.stop, {
                    method: 'POST',
                    headers: Object.assign(headers(true), { 'Content-Type': 'application/x-www-form-urlencoded' }),
                    body: body.toString(),
                    keepalive: true,
                    credentials: 'same-origin',
                }).catch(function () {});
            }
        }

        async function uploadRecording(blob) {
            if (!urls || !blob || blob.size < 1000) return;
            const form = new FormData();
            form.append('_token', csrf);
            form.append('recording', blob, 'live.webm');
            try {
                await fetch(urls.recording, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: form,
                    keepalive: true,
                    credentials: 'same-origin',
                });
            } catch (_) {}
        }

        async function shutdown() {
            if (shuttingDown) return;
            shuttingDown = true;
            camStopped = true;
            if (camTimer) clearTimeout(camTimer);
            if (camObjectUrl) { URL.revokeObjectURL(camObjectUrl); camObjectUrl = null; }
            if (pollTimer) clearInterval(pollTimer);
            if (pingTimer) clearInterval(pingTimer);
            beaconStop();
            const blob = await stopRecorder();
            await uploadRecording(blob);
        }

        async function start() {
            const r = await fetch(startUrl, { method: 'POST', headers: headers(true), credentials: 'same-origin' });
            if (!r.ok) {
                let message = 'You may not have access, or live watch is disabled.';
                let title = 'Cannot start live video';
                try {
                    const err = await r.json();
                    if (err && err.message) message = err.message;
                    if (err && err.off_duty) title = 'Off duty';
                } catch (_) {}
                setWait(title, message, true);
                return;
            }
            const data = await r.json();
            urls = data.urls;
            if (data.wait_title) waitTitleCopy = data.wait_title;
            if (data.wait_text) waitTextCopy = data.wait_text;
            startedAt = Date.now();
            setWait('Connecting live video', 'Asking the desktop app to stream this screen now. Recording starts when video appears.', true);
            pollTimer = setInterval(pullFrame, 200);
            pingTimer = setInterval(ping, 4000);
            pullFrame();
            ping();
        }

        window.addEventListener('pagehide', function () { shutdown(); });
        window.addEventListener('beforeunload', function () { shutdown(); });
        start().catch(function () {
            setWait('Cannot start live video', 'The live session could not be created. Refresh and try again.', true);
        });
    })();
    </script>
</body>
</html>
