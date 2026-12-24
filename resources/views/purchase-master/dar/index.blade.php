@extends('layouts.vertical', ['title' => 'DAR', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* ---- Next-gen look: soft card, airy rows, glassy header ---- */













        /* ---- DAR Summary tab ---- */
        #darSummaryTable {
            border: 1px solid #e8ecf4;
            border-radius: 16px;
            overflow: hidden;
            background: #fff;
            box-shadow: 0 8px 30px rgba(31, 41, 90, 0.06);
        }
        #darSummaryTable .tabulator-header {
            background: linear-gradient(135deg, #eef2ff 0%, #e6f7f4 100%);
            border-bottom: 1px solid #e3e8f5;
        }
        #darSummaryTable .tabulator-header .tabulator-col { background: transparent; border-right: 0; }
        #darSummaryTable .tabulator-header .tabulator-col .tabulator-col-content { padding: 10px 6px; }
        #darSummaryTable .tabulator-header .tabulator-col .tabulator-col-title {
            color: #4b5578;
            font-weight: 700;
            font-size: 11.5px;
            letter-spacing: 0.4px;
            white-space: normal;
            text-align: center;
            line-height: 1.2;
        }
        #darSummaryTable .tabulator-header .tabulator-col.dar-col-user .tabulator-col-title {
            text-transform: uppercase;
            letter-spacing: 0.7px;
        }
        #darSummaryTable .tabulator-header .tabulator-col.dar-col-weekend { background: rgba(148, 163, 184, 0.12); }
        #darSummaryTable .tabulator-row { border-bottom: 1px solid #f0f2f8; background: #fff; }
        #darSummaryTable .tabulator-row.tabulator-row-even { background: #fbfcff; }
        #darSummaryTable .tabulator-row:hover { background: #f3f6ff !important; }
        #darSummaryTable .tabulator-cell {
            padding: 6px 4px !important;
            border-right: 0 !important;
            font-size: 13px;
        }
        #darSummaryTable .tabulator-cell.dar-col-user { padding: 8px 14px !important; }
        #darSummaryTable .tabulator-frozen.tabulator-frozen-left {
            border-right: 2px solid #e3e8f5 !important;
            box-shadow: 6px 0 12px rgba(31, 41, 90, 0.05);
        }
        .dar-summary-user { display: flex; align-items: center; gap: 12px; }
        .dar-summary-user .dar-avatar { width: 42px; height: 42px; }
        .dar-summary-name { font-size: 13px; font-weight: 700; color: #1f2a44; line-height: 1.2; }
        .dar-summary-sub { font-size: 11px; color: #6b7390; }
        .dar-score {
            display: inline-flex;
            align-items: center;
            padding: 3px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            color: #000;
        }
        .dar-days-filed { font-size: 13px; color: #6b7390; font-weight: 600; }
        .dar-days-filed strong { color: #1f2a44; font-size: 14px; }
        .dar-score.is-high { background: #bbf7d0; }
        .dar-score.is-mid  { background: #fef08a; }
        .dar-score.is-low  { background: #fecaca; }
        .dar-day {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            font-size: 12px;
        }
        .dar-day.is-filed   { background: #d1fae5; color: #047857; }
        .dar-day.is-missed  { background: #fee2e2; color: #dc2626; }
        .dar-day.is-weekend { background: #f1f5f9; color: #cbd5e1; }
        .dar-summary-legend { display: flex; align-items: center; gap: 16px; font-size: 12px; font-weight: 600; color: #3b4466; flex-wrap: wrap; }
        .dar-dot { display: inline-block; width: 12px; height: 12px; border-radius: 50%; margin-right: 4px; vertical-align: -1px; }
        .dar-dot.is-filed { background: #34d399; }
        .dar-dot.is-missed { background: #f87171; }
        .dar-dot.is-weekend { background: #cbd5e1; }

        .dar-view-btn {
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: linear-gradient(135deg, #eef2ff, #e0f2fe);
            color: #4f46e5;
            font-size: 14px;
            transition: transform 0.12s ease, box-shadow 0.12s ease;
        }
        .dar-view-btn:hover { transform: scale(1.1); box-shadow: 0 4px 12px rgba(79, 70, 229, 0.3); }

        /* User detail modal: two halves per day. */
        #darUserDetailModal .modal-content { border: 0; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 60px rgba(31, 41, 90, 0.28); }
        #darUserDetailModal .modal-header { background: linear-gradient(135deg, #eef2ff 0%, #e6f7f4 100%); border-bottom: 1px solid #e3e8f5; }
        #darUserDetailModal .modal-body { background: #fbfcff; padding: 16px 20px; }
        #darUserDetailHead .dar-avatar { width: 46px; height: 46px; }
        .dar-d-day { margin-bottom: 16px; }
        .dar-d-date { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; }
        .dar-d-spent {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 10px;
            background: #ecfeff;
            color: #0f766e;
            font-size: 12px;
            font-weight: 700;
        }
        .dar-d-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        @media (max-width: 767px) { .dar-d-grid { grid-template-columns: 1fr; } }
        .dar-d-col {
            background: #fff;
            border: 1px solid #e3e8f5;
            border-radius: 14px;
            padding: 10px 12px;
            box-shadow: 0 2px 10px rgba(31, 41, 90, 0.04);
        }
        .dar-d-col.is-dar   { border-top: 3px solid #6366f1; }
        .dar-d-col.is-tasks { border-top: 3px solid #14b8a6; }
        .dar-d-colhead {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #4b5578;
        }
        .dar-d-colhead b { color: #4f46e5; font-size: 12px; }
        .dar-d-col.is-tasks .dar-d-colhead b { color: #0f766e; }
        .dar-d-item {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            padding: 7px 0;
            border-top: 1px solid #f0f2f8;
            font-size: 12.5px;
        }
        .dar-d-item:first-of-type { border-top: 0; }
        .dar-d-text { flex: 1; color: #1f2a44; line-height: 1.4; word-break: break-word; }
        .dar-d-group {
            display: inline-block;
            margin-left: 6px;
            padding: 0 8px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #64748b;
            font-size: 10.5px;
            font-weight: 600;
        }
        .dar-d-times { white-space: nowrap; font-weight: 700; color: #0f766e; font-size: 12px; }
        .dar-d-times small { color: #94a3b8; font-weight: 600; }
        .dar-d-empty { padding: 10px 0; font-size: 12.5px; color: #94a3b8; font-style: italic; }
        .dar-d-empty.is-missed-dar { color: #dc2626; font-style: normal; font-weight: 700; }
        .dar-d-item.is-missed .dar-d-text,
        .dar-d-item.is-missed .dar-d-times,
        .dar-d-item.is-missed .dar-d-times small { color: #dc2626; }
        .dar-d-missed-tag {
            display: inline-block;
            margin-left: 6px;
            padding: 0 8px;
            border-radius: 999px;
            background: #fee2e2;
            color: #b91c1c;
            font-size: 10.5px;
            font-weight: 700;
        }
        .dar-d-col.is-dar.is-missed { border-top-color: #dc2626; }

        /* Block per person per day: the group header acts as the block's title bar. */
        .dar-group {
            display: inline-flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .dar-group-meta {
            font-size: 12px;
            font-weight: 600;
            color: #6b7390 !important;
        }
        .dar-group-total {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 12px;
            border-radius: 999px;
            background: linear-gradient(135deg, #6366f1, #2563eb);
            color: #fff !important;
            font-size: 12px;
            font-weight: 700;
            box-shadow: 0 4px 10px rgba(79, 70, 229, 0.25);
        }

        /* User cell — circular avatar + name. */
        .dar-user-cell {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            max-width: 100%;
        }

        .dar-avatar {
            flex: 0 0 auto;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #fff;
            box-shadow: 0 0 0 2px #c7d2fe, 0 4px 10px rgba(99, 102, 241, 0.25);
            background: #eef2ff;
        }

        .dar-avatar-fallback {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 800;
            font-size: 14px;
            background: linear-gradient(135deg, #6366f1, #06b6d4);
        }

        .dar-user-name {
            font-size: 13px;
            font-weight: 700;
            color: #1f2a44;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .dar-date-chip {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 10px;
            background: #f4f6fb;
            color: #3b4466;
            font-size: 12px;
            font-weight: 700;
        }

        .dar-updated {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            line-height: 1.25;
            font-size: 12px;
            color: #6b7390;
            font-variant-numeric: tabular-nums;
        }
        .dar-updated strong { font-size: 13px; color: #1f2a44; }
        .dar-updated-time { font-size: 11px; }

        /* Time-taken pill — indigo accent. */
        .dar-time-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            min-height: 24px;
            padding: 2px 10px;
            border-radius: 999px;
            background: linear-gradient(135deg, #eef2ff, #e0f2fe);
            color: #3730a3;
            font-weight: 700;
            font-size: 12px;
            border: 1px solid #c7d2fe;
            white-space: nowrap;
        }

        .dar-time-pill.is-empty {
            background: #f8f9fa;
            color: #adb5bd;
            border-style: dashed;
            border-color: #ced4da;
            font-weight: 500;
            font-style: italic;
        }

        /* Task cell — keep readable, allow wrapping. */
        .dar-task-cell {
            font-size: 12px;
            color: #212529;
            line-height: 1.4;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            white-space: normal;
        }

        /* Action buttons. */
        .dar-action-btn {
            background: transparent;
            border: 0;
            width: 32px;
            height: 32px;
            margin: 0 2px;
            cursor: pointer;
            font-size: 13px;
            line-height: 1;
            border-radius: 50%;
            transition: background 0.12s ease, color 0.12s ease, transform 0.12s ease;
        }
        .dar-action-btn.is-edit { color: #0d6efd; }
        .dar-action-btn.is-edit:hover { background: #e7f1ff; transform: scale(1.08); }
        .dar-action-btn.is-delete { color: #dc2626; }
        .dar-action-btn.is-delete:hover { background: #fee2e2; transform: scale(1.08); }

        /* "Total Count / 25" badge above the table. */
        .dar-count-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(238, 242, 255, 0.8);
            backdrop-filter: blur(6px);
            color: #3730a3;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid #c7d2fe;
            white-space: nowrap;
        }
        .dar-count-badge strong { font-weight: 800; }

        /* Blue "DAR" button — matches the topbar DAR button styling. */
        .dar-page-add-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 18px;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(135deg, #6366f1, #2563eb);
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.35);
            transition: filter 0.15s ease, transform 0.12s ease;
        }
        .dar-page-add-btn:hover { filter: brightness(1.08); transform: translateY(-1px); }
        .dar-page-add-btn i { font-size: 15px; }
        .dar-count-pct {
            margin-left: 6px;
            padding: 1px 8px;
            border-radius: 999px;
            background: #3730a3;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
        }
    </style>
@endsection

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-flex align-items-center justify-content-between">
                <h4 class="page-title mb-0">
                    <i class="ri-clipboard-line me-2 text-primary"></i>DAR &mdash; Daily Activity Report
                </h4>
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="javascript:void(0);">Purchase Master</a></li>
                        <li class="breadcrumb-item active">DAR</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <ul class="nav nav-tabs mb-3" id="darTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="dar-summary-tab-btn" data-bs-toggle="tab" data-bs-target="#darSummaryPane" type="button" role="tab" aria-controls="darSummaryPane" aria-selected="true">
                                <i class="fas fa-ranking-star me-1"></i>DAR Summary
                            </button>
                        </li>
                    </ul>
                    <div class="tab-content">
                    {{-- DAR Summary: all active users with their current-month DAR score + this month's filed/missed grid --}}
                    <div class="tab-pane fade show active" id="darSummaryPane" role="tabpanel" aria-labelledby="dar-summary-tab-btn">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 flex-wrap">
                            <div class="dar-summary-legend">
                                <span><i class="dar-dot is-filed"></i> Filed</span>
                                <span><i class="dar-dot is-missed"></i> Missed</span>
                                <span><i class="dar-dot is-weekend"></i> Weekend</span>
                                <span><i class="dar-dot is-weekend"></i> Not logged in</span>
                                <span class="text-muted">Score = counted DAR days this month &divide; 25. Sunday counts only if the user logged in and worked.</span>
                            </div>
                            <span class="dar-count-badge">
                                <i class="fas fa-users me-1"></i>Active users: <strong id="darSummaryCount">0</strong>
                            </span>
                        </div>
                        <div id="darSummaryTable"></div>
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- DAR Summary → magnifier: left half = DAR filed, right half = tasks completed the same day --}}
    <div class="modal fade" id="darUserDetailModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="d-flex align-items-center gap-3" id="darUserDetailHead"></div>
                    <span class="dar-modal-sub ms-auto me-3 text-muted small">This month &middot; DAR (left) vs tasks the same day (right)</span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="darUserDetailBody"></div>
            </div>
        </div>
    </div>

    {{-- The Add / Edit modal now lives in the shared partial
         resources/views/layouts/shared/dar-modal.blade.php (included from the
         layout) so it can also be opened from the topbar on every page. --}}
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-after-vite')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        $(function () {
            const csrf       = $('meta[name="csrf-token"]').attr('content');
            function esc(s) {
                const d = document.createElement('div');
                d.textContent = (s == null ? '' : String(s));
                return d.innerHTML;
            }

            // Minutes → "Xh Ym" (e.g. 135 → "2h 15m", 40 → "40m", 120 → "2h").
            function formatHrsMin(mins) {
                const m = Math.round(Number(mins) || 0);
                const h = Math.floor(m / 60);
                const r = m % 60;
                if (h > 0 && r > 0) return h + 'h ' + r + 'm';
                if (h > 0) return h + 'h';
                return r + 'm';
            }

            // "2026-07-08" → "08 Jul" (drop the year for display).
            function formatDateNoYear(value) {
                const s = (value == null ? '' : String(value)).trim();
                const m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
                if (!m) return esc(s || '\u2014');
                const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                const mon = months[parseInt(m[2], 10) - 1] || m[2];
                return m[3] + ' ' + mon;
            }

            // ---- Column formatters ----
            // Circular avatar; falls back to the user's initial when there is no photo or it fails to load.
            window.darAvatarFallback = function (img) {
                const span = document.createElement('span');
                span.className = 'dar-avatar dar-avatar-fallback';
                span.textContent = img.getAttribute('data-initial') || '?';
                img.replaceWith(span);
            };

            function avatarHtml(name, avatar) {
                const initial = esc((name || '?').trim().charAt(0).toUpperCase() || '?');
                if (!avatar) {
                    return `<span class="dar-avatar dar-avatar-fallback">${initial}</span>`;
                }
                const attr = function (s) { return esc(s).replace(/"/g, '&quot;'); };
                return `<img class="dar-avatar" src="${attr(avatar)}" alt="${attr(name)}" data-initial="${initial}" loading="lazy" onerror="darAvatarFallback(this)">`;
            }

            // ---- DAR Summary tab: all active users, score + this month's grid ----
            const summaryUrl = @json(route('dar.summary'));
            let summaryTable = null;

            // ---- Magnifier: one user's DAR (left half) next to tasks done the same day (right half) ----
            const detailUrl = @json(route('dar.user-detail'));
            let detailModal = null;

            function minLabel(v) {
                return (v === null || v === undefined) ? '&mdash;' : esc(formatHrsMin(v));
            }

            function renderDetailDay(day) {
                const darMissed = !!day.dar_missed;
                const darHtml = day.dar.length
                    ? day.dar.map(function (r) {
                        return `<div class="dar-d-item">
                                    <div class="dar-d-text">${esc(r.task || '—')}</div>
                                    <span class="dar-time-pill">${r.time_taken === null ? '—' : esc(r.time_taken)}</span>
                                </div>`;
                    }).join('')
                    : (darMissed
                        ? '<div class="dar-d-empty is-missed-dar">😢 Missed DAR</div>'
                        : `<div class="dar-d-empty"><i class="fas fa-circle-xmark me-1"></i>${day.weekend ? 'Weekend' : (day.logged_in === false ? 'Not logged in' : 'No DAR filed yet')}</div>`);

                const taskHtml = day.tasks.length
                    ? day.tasks.map(function (t) {
                        const missed = !!t.missed;
                        return `<div class="dar-d-item${missed ? ' is-missed' : ''}">
                                    <div class="dar-d-text">${esc(t.title || '—')}${t.group ? `<span class="dar-d-group">${esc(t.group)}</span>` : ''}${missed ? '<span class="dar-d-missed-tag">Missed</span>' : ''}</div>
                                    <span class="dar-d-times" title="ATC (actual) / ETC (estimated)">${minLabel(t.atc)} <small>/ ${minLabel(t.eta)}</small></span>
                                </div>`;
                    }).join('')
                    : '<div class="dar-d-empty"><i class="fas fa-circle-minus me-1"></i>No tasks</div>';

                const darTotal = day.dar.reduce(function (s, r) { return s + (Number(r.time_taken) || 0); }, 0);
                const atcTotal = day.tasks.reduce(function (s, t) { return s + (t.missed ? 0 : (Number(t.atc) || 0)); }, 0);
                const spent = Number(day.time_spent) || 0;

                return `
                    <div class="dar-d-day">
                        <div class="dar-d-date">
                            <span class="dar-date-chip">${esc(formatDateNoYear(day.date))}</span>
                            <span class="dar-d-spent" title="Time spent that day">${esc(formatHrsMin(spent))} spent</span>
                        </div>
                        <div class="dar-d-grid">
                            <div class="dar-d-col is-dar${darMissed ? ' is-missed' : ''}">
                                <div class="dar-d-colhead"><span>${darMissed ? 'DAR missed' : 'DAR filed'}</span><b>${day.dar.length ? day.dar.length + ' · ' + esc(formatHrsMin(darTotal)) : ''}</b></div>
                                ${darHtml}
                            </div>
                            <div class="dar-d-col is-tasks">
                                <div class="dar-d-colhead"><span>Tasks that day</span><b>${day.tasks.length ? day.tasks.length + ' · ' + esc(formatHrsMin(atcTotal)) : ''}</b></div>
                                ${taskHtml}
                            </div>
                        </div>
                    </div>`;
            }

            function openUserDetail(row) {
                if (!detailModal) {
                    detailModal = new bootstrap.Modal(document.getElementById('darUserDetailModal'));
                }
                const $body = $('#darUserDetailBody');
                $('#darUserDetailHead').html(
                    avatarHtml(row.user_name, row.user_avatar) +
                    `<div><div class="dar-summary-name">${esc(row.user_name)}</div>
                     <span class="dar-score is-${esc(row.dar_band)}">${Number(row.dar_pct) || 0}% &middot; ${row.dar_count}/${row.dar_target}</span></div>`
                );
                $body.html('<div class="text-center text-muted py-5"><i class="fas fa-spinner fa-spin me-2"></i>Loading…</div>');
                detailModal.show();

                $.get(detailUrl, { user_id: row.id }, function (res) {
                    const days = (res.days || []).filter(function (d, i) {
                        return i === 0 || d.dar_missed || d.dar.length || d.tasks.length || d.time_spent;
                    });
                    $body.html(days.length
                        ? days.map(renderDetailDay).join('')
                        : '<div class="text-center text-muted py-5">No DAR or tasks this month.</div>');
                }).fail(function () {
                    $body.html('<div class="text-center text-danger py-5">Could not load this user.</div>');
                });
            }

            function buildSummaryTable(payload) {
                const dayCols = (payload.dates || []).map(function (d) {
                    return {
                        title: `${esc(d.label)}<br><span style="font-weight:500;opacity:.75">${esc(d.dow)}</span>`,
                        field: 'days.' + d.date,
                        width: 52,
                        hozAlign: 'center',
                        vertAlign: 'middle',
                        headerSort: false,
                        cssClass: d.weekend ? 'dar-col-weekend' : '',
                        headerTooltip: d.date,
                            formatter: function (cell) {
                            var row = cell.getRow().getData() || {};
                            var off = row.off_days && row.off_days[d.date];
                            var saturday = d.weekend && !d.sunday;
                            if (cell.getValue() && !saturday && !off) return '<span class="dar-day is-filed"><i class="fas fa-check"></i></span>';
                            return (saturday || off)
                                ? '<span class="dar-day is-weekend">&ndash;</span>'
                                : '<span class="dar-day is-missed"><i class="fas fa-xmark"></i></span>';
                        },
                    };
                });

                summaryTable = new Tabulator('#darSummaryTable', {
                    data: payload.data || [],
                    layout: 'fitData',
                    rowHeight: 62,
                    placeholder: 'No active users.',
                    columns: [
                        {
                            title: 'Image',
                            field: 'user_avatar',
                            frozen: true,
                            width: 80,
                            hozAlign: 'center',
                            vertAlign: 'middle',
                            headerSort: false,
                            cssClass: 'dar-col-user',
                            formatter: function (cell) {
                                const d = cell.getRow().getData();
                                return avatarHtml(d.user_name, d.user_avatar);
                            },
                        },
                        {
                            title: 'User',
                            field: 'user_name',
                            frozen: true,
                            width: 170,
                            hozAlign: 'left',
                            vertAlign: 'middle',
                            headerSort: true,
                            cssClass: 'dar-col-user',
                            formatter: function (cell) {
                                return `<span class="dar-summary-name">${esc(cell.getValue())}</span>`;
                            },
                        },
                        {
                            title: 'DAR %',
                            field: 'dar_pct',
                            frozen: true,
                            width: 90,
                            hozAlign: 'center',
                            vertAlign: 'middle',
                            headerSort: true,
                            sorter: 'number',
                            cssClass: 'dar-col-user',
                            formatter: function (cell) {
                                const d = cell.getRow().getData();
                                return `<span class="dar-score is-${esc(d.dar_band)}" title="${d.dar_count} of ${d.dar_target} DAR days counted this month. Target is 25 days. Sunday counts only if the user logged in and worked.">${Number(d.dar_pct) || 0}%</span>`;
                            },
                        },
                        {
                            title: 'Days Filed',
                            field: 'dar_count',
                            frozen: true,
                            width: 100,
                            hozAlign: 'center',
                            vertAlign: 'middle',
                            headerSort: true,
                            sorter: 'number',
                            cssClass: 'dar-col-user',
                            formatter: function (cell) {
                                const d = cell.getRow().getData();
                                return `<span class="dar-days-filed"><strong>${d.dar_count}</strong> / ${d.dar_target}</span>`;
                            },
                        },
                        {
                            title: 'View',
                            field: '_view',
                            frozen: true,
                            width: 70,
                            hozAlign: 'center',
                            vertAlign: 'middle',
                            headerSort: false,
                            cssClass: 'dar-col-user',
                            formatter: function () {
                                return '<button type="button" class="dar-view-btn" title="View DAR and tasks done, day by day"><i class="fas fa-magnifying-glass"></i></button>';
                            },
                            cellClick: function (e, cell) {
                                openUserDetail(cell.getRow().getData());
                            },
                        },
                    ].concat(dayCols),
                });
            }

            function loadSummary() {
                $.get(summaryUrl, function (res) {
                    $('#darSummaryCount').text((res.data || []).length);
                    if (!summaryTable) {
                        buildSummaryTable(res);
                    } else {
                        summaryTable.setData(res.data || []);
                    }
                });
            }

            // Summary is the page: load it now, and let the shared DAR modal refresh it after saving.
            loadSummary();
            window.__darTable = { replaceData: loadSummary };



        });
    </script>
@endsection
