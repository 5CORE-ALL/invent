/*
 * Employee camera controller (renderer side).
 *
 * The camera is only ever started by enable(), which the Enable Camera button calls. Nothing in
 * this file starts it on load, on login or on a stored preference. Every stop path (button,
 * main-process stop event, unplugged webcam, off-duty answer from the server) ends in stopLocal().
 *
 * Dependencies are injected so the logic can be unit tested without Electron or a webcam.
 */
(function (root) {
    'use strict';

    function messageForError(err) {
        const name = err && err.name;
        if (name === 'NotAllowedError' || name === 'SecurityError' || name === 'PermissionDeniedError') {
            return 'Camera permission was denied. Allow camera access for 5Core Attendance in your system privacy settings, then click Enable Camera again.';
        }
        if (name === 'NotFoundError' || name === 'DevicesNotFoundError' || name === 'OverconstrainedError') {
            return 'No camera was found on this computer.';
        }
        if (name === 'NotReadableError' || name === 'TrackStartError') {
            return 'The camera is being used by another app. Close it and try again.';
        }
        return 'Could not start the camera. Please try again.';
    }

    /**
     * @param {object} deps
     * @param {object} deps.agent        preload API (cameraPrepare/Started/Abort/Frame/Stop)
     * @param {object} deps.mediaDevices navigator.mediaDevices
     * @param {Function} deps.captureJpeg async (stream) => ArrayBuffer | null
     * @param {Function} [deps.onChange] called with { active, busy, error } after every change
     * @param {Function} [deps.setTimeoutFn]
     * @param {Function} [deps.clearTimeoutFn]
     */
    function createCameraController(deps) {
        const agent = deps.agent;
        const setT = deps.setTimeoutFn || setTimeout;
        const clearT = deps.clearTimeoutFn || clearTimeout;
        const notify = deps.onChange || function () {};

        let stream = null;
        let timer = null;
        let active = false;
        let busy = false;
        let error = '';

        function emit() { notify({ active, busy, error }); }

        function stopTracks() {
            if (stream) {
                stream.getTracks().forEach((t) => { try { t.stop(); } catch (_) { /* already stopped */ } });
            }
            stream = null;
        }

        function stopLocal() {
            active = false;
            if (timer) { clearT(timer); timer = null; }
            stopTracks();
            emit();
        }

        async function loop() {
            timer = null;
            if (!active || !stream) return;
            let delay = 500;
            try {
                const bytes = await deps.captureJpeg(stream);
                if (!active) return;
                if (bytes) {
                    const res = await agent.cameraFrame(bytes);
                    if (res && res.stop) { stopLocal(); return; }
                    if (res && res.delayMs) delay = res.delayMs;
                }
            } catch (_) {
                delay = 2000;
            }
            if (active) timer = setT(loop, delay);
        }

        async function enable() {
            if (active || busy) return;
            busy = true;
            error = '';
            emit();
            try {
                const prep = await agent.cameraPrepare();
                if (!prep || !prep.ok) {
                    error = (prep && prep.message) || 'Camera is not available right now.';
                    return;
                }
                try {
                    stream = await deps.mediaDevices.getUserMedia({
                        video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' },
                        audio: false,
                    });
                } catch (err) {
                    await agent.cameraAbort();
                    error = messageForError(err);
                    return;
                }
                const started = await agent.cameraStarted();
                if (!started || !started.ok) {
                    stopTracks();
                    await agent.cameraAbort();
                    error = (started && started.message) || 'Could not start the camera.';
                    return;
                }
                active = true;
                // Unplugged / revoked webcam: shut everything down so the server shows Camera OFF.
                stream.getTracks().forEach((t) => {
                    t.addEventListener('ended', () => { if (active) disable(); });
                });
                timer = setT(loop, 0);
            } finally {
                busy = false;
                emit();
            }
        }

        async function disable() {
            stopLocal();
            try { await agent.cameraStop(); } catch (_) { /* server also times the camera out */ }
        }

        return {
            enable,
            disable,
            /** Main process stopped the camera (clock out, break, sign out, quit...). */
            forceStop() { error = ''; stopLocal(); },
            isActive: () => active,
            getState: () => ({ active, busy, error }),
        };
    }

    const api = { createCameraController, messageForError };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    root.CameraController = api;
})(typeof window !== 'undefined' ? window : globalThis);
