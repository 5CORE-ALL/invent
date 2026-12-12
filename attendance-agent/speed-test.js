const { randomBytes } = require('node:crypto');
const { performance } = require('node:perf_hooks');

// Only called after a live heartbeat. No independent timer can fire while signed out.
function createSpeedTest(api, isWorking, clock = () => performance.now()) {
    let active = null;
    let session = null;
    let checkAfter = 0;

    function stop() {
        active?.abort();
    }

    async function check(sessionId) {
        if (!sessionId || active || !isWorking(sessionId)) return;
        if (session === sessionId && Date.now() < checkAfter) return;
        session = sessionId;
        active = new AbortController();
        const { signal } = active;
        // Network failures never block attendance or cause a retry on every heartbeat.
        checkAfter = Date.now() + 15 * 60 * 1000;
        try {
            const client = api(60000);
            const post = async (path, body = {}, options = {}) => {
                if (signal.aborted || !isWorking(sessionId)) throw new Error('Not working');
                return client.post(`/speed-test/${path}`, body, { ...options, signal });
            };
            const { data: claim } = await post('claim');
            if (claim.retry_after > 0) {
                checkAfter = Date.now() + claim.retry_after * 1000;
                return;
            }
            const { run_id: run, download_bytes: down, upload_bytes: up } = claim;
            const downloadStreams = Math.min(6, Math.max(1, Number(claim.download_streams) || 1));
            const uploadStreams = Math.min(6, Math.max(1, Number(claim.upload_streams) || 1));
            const legacy = downloadStreams === 1 && uploadStreams === 1;
            if (!run || (legacy && (down !== 2097152 || up !== 524288))) return;
            const fast = (down === 4194304 && up === 1048576) || (down === 16777216 && up === 8388608);
            if (!legacy && (!fast || downloadStreams !== 4 || uploadStreams !== 4)) return;

            const samples = [];
            for (let i = 0; i < 3; i++) {
                const start = clock();
                const response = await post(`${run}/ping`);
                if (!response.data.ok) return;
                samples.push(clock() - start);
            }
            samples.sort((a, b) => a - b);

            const transfer = async (count, path, body, options) => {
                const started = clock();
                const responses = await Promise.all(Array.from({ length: count }, () => post(path, body, options)));
                return { ms: clock() - started, responses };
            };
            const download = await transfer(downloadStreams, `${run}/download?bytes=${down}`, {}, {
                responseType: 'arraybuffer', maxContentLength: down, headers: { 'Accept-Encoding': 'identity' },
            });
            if (download.responses.some(response => response.data.byteLength !== down)) return;

            const payload = randomBytes(up);
            const upload = await transfer(uploadStreams, `${run}/upload`, payload, {
                maxBodyLength: up, headers: { 'Content-Type': 'application/octet-stream' },
            });
            if (upload.responses.some(response => !response.data.ok)) return;

            // One small stream cannot fill a fast link, so remove one round trip from it.
            // Several streams overlap that delay, so their wall-clock total is the throughput.
            const mbps = (bytes, count, ms) => {
                const adjusted = ms - samples[0];
                const single = adjusted > Math.max(1, samples[1] - samples[0]) ? adjusted : ms;
                const elapsed = count > 1 ? ms : single;
                return Number((bytes * count * 8 / elapsed / 1000).toFixed(2));
            };
            const { data } = await post(`${run}/complete`, {
                latency_ms: Number(samples[1].toFixed(2)),
                download_mbps: mbps(down, downloadStreams, download.ms),
                upload_mbps: mbps(up, uploadStreams, upload.ms),
            });
            if (data.retry_after > 0) checkAfter = Date.now() + data.retry_after * 1000;
        } catch (error) {
            if (!signal.aborted && isWorking(sessionId)) console.warn('Speed test deferred:', error.message);
        } finally {
            active = null;
        }
    }

    return { check, stop };
}

module.exports = { createSpeedTest };
