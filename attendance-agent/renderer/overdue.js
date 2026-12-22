'use strict';
// The overdue-tasks popup of Clock Out: its wording and helpers. No DOM here so it can be unit
// tested with `node --test`.
(function (root) {
    // Edit the wording here.
    const OVERDUE_ALERTS = {
        benefit: {
            badge: '🏆 What you gain',
            messages: [
                { title: 'Zero overdue puts you ahead', text: 'People who finish on time are first in line for promotions and incentives.' },
                { title: 'Clear them and earn trust', text: 'An on-time record gets you bigger responsibilities and better rewards.' },
                { title: 'A clean list, a calm morning', text: 'Fix your overdue tasks and start tomorrow with no pressure.' },
            ],
        },
        loss: {
            badge: '📉 What you lose',
            messages: [
                { title: 'Overdue tasks are costing you', text: 'They pull down your score and can cost you incentives.' },
                { title: 'Your next promotion is slipping', text: 'Every overdue task weakens your case for a raise or a promotion.' },
                { title: 'Your team is waiting', text: 'Delayed work holds others back and damages your reputation.' },
            ],
        },
        risk: {
            badge: '⚠️ Your job is at risk',
            messages: [
                { title: 'This can put your job at risk', text: 'Repeated overdue tasks are treated as poor performance.' },
                { title: 'Serious warning', text: 'If overdue tasks keep piling up, your position in the company may be at risk.' },
                { title: 'Act before it is too late', text: 'Continued delays can lead to a performance review and can cost you your job.' },
            ],
        },
    };

    /**
     * A random alert, never of the same kind as the previous one.
     *
     * @param {string} [lastKind]
     * @param {() => number} [random]
     * @returns {{kind: string, badge: string, title: string, text: string}}
     */
    function pickOverdueAlert(lastKind, random = Math.random) {
        const pick = (list) => list[Math.floor(random() * list.length)];
        const kind = pick(Object.keys(OVERDUE_ALERTS).filter((k) => k !== lastKind));
        return { kind, badge: OVERDUE_ALERTS[kind].badge, ...pick(OVERDUE_ALERTS[kind].messages) };
    }

    /** A figure for display; a missing one shows as a dash, never as 0. */
    function formatFigure(value, suffix = '') {
        return value === null || value === undefined || value === '' ? '—' : `${value}${suffix}`;
    }

    const api = { OVERDUE_ALERTS, pickOverdueAlert, formatFigure };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    root.OverduePopup = api;
})(typeof window !== 'undefined' ? window : globalThis);
