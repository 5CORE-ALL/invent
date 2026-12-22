'use strict';
// Pure helpers for the DAR (Daily Activity Report) step of Clock Out. No DOM here so they can be
// unit tested with `node --test`.
(function (root) {
    const MAX_MINUTES = 1440;

    // The alert shown when Clock Out is pressed without a DAR. Edit the wording here.
    const DAR_ALERTS = {
        polite: {
            badge: '🙏 Polite reminder',
            messages: [
                { title: 'Could you file your DAR, please?', text: 'Before you head out, kindly share what you worked on today.' },
                { title: 'One small request before you go', text: 'Please take a minute to fill in your Daily Activity Report.' },
                { title: 'Thank you for today!', text: 'May we have your DAR before you clock out?' },
            ],
        },
        motivate: {
            badge: '🚀 Stay motivated',
            messages: [
                { title: 'Show what you achieved today!', text: 'Your effort deserves to be seen. File your DAR and finish strong.' },
                { title: 'Consistency gets rewarded', text: 'A DAR score above 90% keeps promotions and incentives within reach.' },
                { title: 'One minute to close the day like a pro', text: 'Small habits build big careers. Write your DAR now.' },
            ],
        },
        friendly: {
            badge: '😊 Friendly nudge',
            messages: [
                { title: 'Hey, not so fast!', text: "Your DAR is still waiting. Fill it in and you're free to go." },
                { title: 'Almost done for the day', text: 'Just one thing left: tell us what you got done.' },
                { title: 'Your future self says thanks', text: "Write today's work down while it's still fresh." },
            ],
        },
        strict: {
            badge: '⛔ Strict warning',
            messages: [
                { title: 'No DAR, no clock out.', text: 'Submitting your Daily Activity Report is mandatory. File it now.' },
                { title: 'Your DAR is pending!', text: 'You cannot clock out until today’s report is submitted.' },
                { title: 'Action required', text: 'An unfiled DAR is not acceptable. Complete it before leaving.' },
            ],
        },
    };

    /**
     * A random alert, never in the same tone as the previous one.
     *
     * @param {string} [lastTone]
     * @param {() => number} [random]
     * @returns {{tone: string, badge: string, title: string, text: string}}
     */
    function pickDarAlert(lastTone, random = Math.random) {
        const pick = (list) => list[Math.floor(random() * list.length)];
        const tone = pick(Object.keys(DAR_ALERTS).filter((t) => t !== lastTone));
        return { tone, badge: DAR_ALERTS[tone].badge, ...pick(DAR_ALERTS[tone].messages) };
    }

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
            return { ok: false, message: 'Add at least one task. You cannot clock out without a DAR.' };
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

    const api = { buildDarTasks, formatTotalMinutes, pickDarAlert, DAR_ALERTS, MAX_MINUTES };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    root.DarForm = api;
})(typeof window !== 'undefined' ? window : globalThis);
