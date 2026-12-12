'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const { createSpeedTest } = require('../speed-test');

const claim = { run_id: 'run', download_bytes: 2097152, upload_bytes: 524288 };

test('takes the median latency and measures both transfers in decimal Mbps once', async () => {
    const times = [0, 12, 12, 62, 62, 72, 72, 582, 582, 842];
    const calls = [];
    const post = async (path, body, options) => {
        calls.push({ path, body, options });
        if (path.endsWith('/claim')) return { data: claim };
        if (path.includes('/download')) return { data: Buffer.alloc(claim.download_bytes) };
        if (path.endsWith('/complete')) return { data: { retry_after: 1296000 } };
        return { data: { ok: true } };
    };
    const runner = createSpeedTest(() => ({ post }), () => true, () => times.shift());
    await Promise.all([runner.check(1), runner.check(1)]);
    await runner.check(1);
    assert.deepEqual(calls.map(c => c.path), [
        '/speed-test/claim', ...Array(3).fill('/speed-test/run/ping'),
        '/speed-test/run/download?bytes=2097152', '/speed-test/run/upload', '/speed-test/run/complete',
    ]);
    assert.equal(calls[4].options.responseType, 'arraybuffer');
    assert.equal(calls[5].options.headers['Content-Type'], 'application/octet-stream');
    assert.equal(calls[5].body.length, claim.upload_bytes);
    assert.deepEqual(calls[6].body, { download_mbps: 33.55, upload_mbps: 16.78, latency_ms: 12 });
});

test('several streams report their combined wall-clock throughput', async () => {
    let now = 0;
    const fast = {
        run_id: 'run', download_bytes: 4194304, upload_bytes: 1048576, download_streams: 4, upload_streams: 4,
    };
    const post = async path => {
        if (path.endsWith('/claim')) return { data: fast };
        if (path.includes('/download')) return { data: Buffer.alloc(fast.download_bytes) };
        if (path.endsWith('/complete')) return { data: { retry_after: 1296000 } };
        return { data: { ok: true } };
    };
    const calls = [];
    const runner = createSpeedTest(() => ({
        post: async (path, body, options) => {
            calls.push({ path, body });
            return post(path, body, options);
        },
    }), () => true, () => now += 100);
    await runner.check(1);
    assert.equal(calls.filter(call => String(call.path).includes('/download')).length, 4);
    assert.equal(calls.at(-1).body.download_mbps, 1342.18);
    assert.equal(calls.at(-1).body.upload_mbps, 335.54);
});

test('a longer transfer is accepted and timed the same way', async () => {
    let now = 0;
    const full = { run_id: 'run', download_bytes: 16777216, upload_bytes: 8388608, download_streams: 4, upload_streams: 4 };
    const calls = [];
    const runner = createSpeedTest(() => ({
        post: async (path, body) => {
            calls.push({ path, body });
            if (path.endsWith('/claim')) return { data: full };
            if (String(path).includes('/download')) return { data: Buffer.alloc(full.download_bytes) };
            if (path.endsWith('/complete')) return { data: { retry_after: 1296000 } };
            return { data: { ok: true } };
        },
    }), () => true, () => now += 100);
    await runner.check(1);
    assert.equal(calls.at(-1).body.download_mbps, 5368.71);
    assert.equal(calls.at(-1).body.upload_mbps, 2684.35);
});

test('skips idle users, respects the server delay and checks a new session independently', async () => {
    let count = 0;
    const post = async () => {
        count++;
        return { data: { retry_after: 60 } };
    };
    const runner = createSpeedTest(() => ({ post }), id => id !== 1);
    await runner.check(1);
    assert.equal(count, 0);
    await runner.check(2);
    await runner.check(2);
    assert.equal(count, 1);
    await runner.check(3);
    assert.equal(count, 2);
});

test('stopping the session aborts the request and prevents any further transfers', async () => {
    const calls = [];
    const post = async (path, body, { signal }) => {
        calls.push(signal);
        return { data: claim };
    };
    const runner = createSpeedTest(() => ({ post }), () => true);
    const pending = runner.check(5);
    runner.stop();
    await pending;
    assert.equal(calls.length, 1);
    assert.ok(calls[0].aborted);
});

test('a truncated download does not count as a completed test or retry immediately', async () => {
    const paths = [];
    const post = async path => {
        paths.push(path);
        if (path.endsWith('/claim')) return { data: claim };
        if (path.includes('/download')) return { data: Buffer.alloc(1024) };
        return { data: { ok: true } };
    };
    const runner = createSpeedTest(() => ({ post }), () => true);
    await runner.check(1);
    await runner.check(1);
    assert.equal(paths.at(-1), '/speed-test/run/download?bytes=2097152');
    assert.equal(paths.length, 5);
});
