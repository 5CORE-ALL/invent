'use strict';
// Pure helpers for the DAR (Daily Activity Report) step of Clock Out. No DOM here so they can be
// unit tested with `node --test`.
(function (root) {
    const MAX_MINUTES = 1440;

    /**
     * Turns the form rows into the payload the server expects.
     * Rows left completely empty are ignored. At least one task is required, every filled row needs
     * a description, and minutes (optional) must be a whole number between 0 and 1440.
     *
     * @param {Array<{task: string, minutes: string|number}>} rows
     * @returns {{ok: true, tasks: Array<{task: string, time_taken: number|null}>} | {ok: false, message: string}}
     */
    function buildDarTasks(rows) {
        const tasks = [];
        for (const row of rows || []) {
            const task = String(row?.task ?? '').trim();
            const rawMinutes = String(row?.minutes ?? '').trim();
            if (!task && !rawMinutes) continue;
            if (!task) return { ok: false, message: 'Describe the task for every time entry.' };

            let time = null;
            if (rawMinutes !== '') {
                time = Number(rawMinutes);
                if (!Number.isFinite(time) || time < 0 || time > MAX_MINUTES || !Number.isInteger(time)) {
                    return { ok: false, message: `Time must be whole minutes between 0 and ${MAX_MINUTES}.` };
                }
            }
            tasks.push({ task, time_taken: time });
        }
        if (!tasks.length) {
            return { ok: false, message: 'Add at least one task, or choose Skip for Today.' };
        }
        return { ok: true, tasks };
    }

    function formatTotalMinutes(rows) {
        let total = 0;
        for (const row of rows || []) {
            const n = parseInt(row?.minutes, 10);
            if (Number.isFinite(n) && n > 0) total += n;
        }
        return `${Math.floor(total / 60)}h ${total % 60}m`;
    }

    const api = { buildDarTasks, formatTotalMinutes, MAX_MINUTES };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    root.DarForm = api;
})(typeof window !== 'undefined' ? window : globalThis);
