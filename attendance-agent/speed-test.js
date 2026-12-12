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
            const client = api(30000);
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
            if (!run || down !== 2097152 || up !== 524288) return;

            const samples = [];
            for (let i = 0; i < 3; i++) {
                const start = clock();
                const response = await post(`${run}/ping`);
                if (!response.data.ok) return;
                samples.push(clock() - start);
            }
            samples.sort((a, b) => a - b);

            const startDown = clock();
            const download = await post(`${run}/download`, {}, {
                responseType: 'arraybuffer', maxContentLength: down, headers: { 'Accept-Encoding': 'identity' },
            });
            const downloadMs = clock() - startDown;
            if (download.data.byteLength !== down) return;

            const payload = randomBytes(up);
            const startUp = clock();
            const upload = await post(`${run}/upload`, payload, {
                headers: { 'Content-Type': 'application/octet-stream' },
            });
            const uploadMs = clock() - startUp;
            if (!upload.data.ok) return;

            // Estimate transfer time without the shortest measured HTTP round trip.
            // If jitter makes the baseline unusable, report end-to-end throughput.
            const mbps = (bytes, ms) => {
                const adjusted = ms - samples[0];
                const transfer = adjusted > Math.max(1, samples[1] - samples[0]) ? adjusted : ms;
                return Number((bytes * 8 / transfer / 1000).toFixed(2));
            };
            const { data } = await post(`${run}/complete`, {
                latency_ms: Number(samples[1].toFixed(2)),
                download_mbps: mbps(down, downloadMs),
                upload_mbps: mbps(up, uploadMs),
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
