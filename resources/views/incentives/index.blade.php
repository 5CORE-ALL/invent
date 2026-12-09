@extends('layouts.vertical', ['title' => 'Incentives', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
<style>
    .inc-hero {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 1rem;
    }
    .inc-hero h4 { margin: 0; font-weight: 800; color: #0f172a; }
    .inc-hero .inc-des { color: #64748b; margin-top: 0.2rem; }
    .inc-total-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        background: #15803d;
        color: #fff;
        border-radius: 999px;
        padding: 0.45rem 0.55rem 0.45rem 0.85rem;
        font-weight: 800;
        font-size: 1.05rem;
        line-height: 1;
        box-shadow: 0 0 0 2px rgba(21, 128, 61, 0.15);
    }
    .inc-total-pill span {
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fcd34d;
        border-radius: 999px;
        padding: 0.28rem 0.65rem;
        font-size: 0.95rem;
    }
    .inc-card {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        background: #fff;
        padding: 1rem 1.1rem 1.15rem;
    }
    .inc-sum-card { padding: 0.35rem 0.5rem; }
    .inc-sum-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 0.92rem; }
    .inc-sum-table th {
        padding: 0.75rem 0.85rem;
        border-bottom: 1px solid #e2e8f0;
        color: #64748b;
        font-size: 0.7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        white-space: nowrap;
    }
    .inc-sum-table td { padding: 0.8rem 0.85rem; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .inc-sum-table tbody tr:last-child td { border-bottom: 0; }
    .inc-sum-row { cursor: pointer; transition: background 0.12s; }
    .inc-sum-row:hover, .inc-sum-row:focus { background: #f8fafc; outline: none; }
    .inc-sum-n { width: 1%; color: #94a3b8; font-variant-numeric: tabular-nums; }
    .inc-sum-name { font-weight: 800; color: #0f172a; }
    .inc-sum-amt { font-weight: 800; color: #15803d; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .inc-sum-days { margin-left: 0.4rem; color: #64748b; font-size: 0.8rem; font-weight: 700; }
    .inc-sum-days.inc-cutoff-hot { color: #dc2626; }
    .inc-sum-act { width: 1%; text-align: right; white-space: nowrap; }
    .inc-sum-badge {
        display: inline-block;
        padding: 0.12rem 0.55rem;
        margin-right: 0.25rem;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 800;
        border: 1px solid transparent;
    }
    .inc-sum-badge.is-pending { background: #fffbeb; color: #92400e; border-color: #fde68a; }
    .inc-sum-badge.is-ok { background: #ecfdf5; color: #166534; border-color: #bbf7d0; }
    .inc-sum-badge.is-hot { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
    .inc-sum-row.has-request { background: #fffbeb; }
    .inc-sum-row.has-request:hover { background: #fef3c7; }
    .inc-req-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        margin: 0.1rem 0.3rem 0.1rem 0;
        padding: 0.22rem 0.7rem;
        border: 1px solid #fcd34d;
        border-radius: 999px;
        background: #f59e0b;
        color: #fff;
        font-size: 0.78rem;
        font-weight: 800;
        line-height: 1.2;
        white-space: nowrap;
        animation: inc-blink 1.1s ease-in-out infinite;
    }
    button.inc-req-chip { cursor: pointer; }
    .inc-req-chip.is-claim { background: #16a34a; border-color: #86efac; }
    .inc-req-chip.is-help { background: #2563eb; border-color: #93c5fd; }
    .inc-req-chip.is-end { background: #e11d48; border-color: #fda4af; }
    @keyframes inc-blink {
        0%, 100% { opacity: 1; box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.55); }
        50% { opacity: 0.55; box-shadow: 0 0 0 6px rgba(245, 158, 11, 0); }
    }
    @media (prefers-reduced-motion: reduce) { .inc-req-chip { animation: none; } }
    .inc-um .modal-content { border: 0; border-radius: 20px; box-shadow: 0 30px 80px rgba(2, 6, 23, 0.35); }
    .inc-um .modal-header { align-items: flex-start; padding: 1rem 1.25rem; border-bottom: 1px solid #eef2f7; }
    .inc-um .modal-body { padding: 1rem 1.25rem 1.25rem; }
    .inc-um .inc-person-head { margin-bottom: 0; }
    .inc-person-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
        margin-bottom: 0.75rem;
    }
    .inc-person-head h5 { margin: 0; font-weight: 800; color: #0f172a; }
    .inc-person-head .inc-des { color: #64748b; font-size: 0.85rem; }
    .inc-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
    .inc-table th, .inc-table td {
        border: 1px solid #fde68a;
        padding: 0.55rem 0.6rem;
        vertical-align: top;
    }
    .inc-table thead th {
        background: #fffbeb;
        color: #92400e;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        font-weight: 800;
        white-space: nowrap;
    }
    .inc-table .inc-amt {
        font-weight: 800;
        color: #15803d;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .inc-table .inc-days {
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .inc-table tfoot td {
        background: #ecfdf5;
        font-weight: 800;
        color: #166534;
        border-top: 2px solid #86efac;
    }
    .inc-table tr.is-cutoff td { background: #fef2f2; }
    .inc-table tr.is-inactive { opacity: 0.55; }
    .inc-cutoff-hot { color: #dc2626; font-weight: 800; }
    .inc-countdown {
        display: inline-block;
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fcd34d;
        border-radius: 999px;
        padding: 0.12em 0.55em;
        font-weight: 800;
        white-space: nowrap;
    }
    .inc-actions { white-space: nowrap; text-align: center; width: 1%; }
    .inc-action-btns {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.35rem;
    }
    .inc-action-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        padding: 0;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #fff;
        color: #0f172a;
        text-decoration: none;
        line-height: 1;
        font-size: 1rem;
    }
    .inc-action-btn:hover {
        background: #ecfdf5;
        color: #15803d;
        border-color: #86efac;
    }
    .inc-edit-col { white-space: nowrap; text-align: center; width: 1%; }
    .inc-sel-col { width: 1%; text-align: center; vertical-align: middle; }
    .inc-sel-col input { width: 1.15rem; height: 1.15rem; cursor: pointer; }
    .inc-transfer {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.65rem;
        margin-bottom: 0.85rem;
        padding: 0.65rem 0.85rem;
        border-radius: 16px;
        border: 1px solid #c7d2fe;
        background: linear-gradient(135deg, #eef2ff, #f5f3ff);
    }
    .inc-transfer-count { font-weight: 700; color: #3730a3; white-space: nowrap; }
    .inc-transfer-to { max-width: 280px; border-radius: 10px; }
    .inc-transfer-fresh { display: inline-flex; align-items: center; gap: 0.4rem; margin: 0; font-weight: 700; font-size: 0.84rem; color: #0f172a; cursor: pointer; }
    .inc-transfer-fresh input { width: 1rem; height: 1rem; }
    .inc-row.is-locked input:disabled,
    .inc-row.is-locked textarea:disabled { background: #f8fafc; color: #475569; cursor: not-allowed; }
    .inc-row.is-locked { opacity: 0.85; }
    .inc-row.is-editing { background: #f0fdf4; }
    .inc-row-edit.is-on { background: #dcfce7; color: #15803d; border-color: #86efac; cursor: default; }
    .inc-action-btn.is-extend:hover {
        background: #fffbeb;
        color: #92400e;
        border-color: #fde68a;
    }
    .inc-extend-btn {
        white-space: nowrap;
        font-weight: 800;
    }
    .inc-request-badge {
        display: inline-block;
        background: #fef3c7;
        color: #92400e;
        border: 1px solid #fcd34d;
        border-radius: 999px;
        padding: 0.2em 0.6em;
        font-size: 0.72rem;
        font-weight: 800;
        white-space: nowrap;
    }
    .inc-request-badge.is-claimed {
        background: #ecfdf5;
        color: #166534;
        border-color: #86efac;
    }
    .inc-retry-check {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        margin: 0.85rem 0 0;
        font-weight: 700;
        color: #0f172a;
    }
    .inc-retry-check input { width: 1.05rem; height: 1.05rem; }
    .inc-review-btns {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        flex-wrap: wrap;
        justify-content: center;
    }
    .inc-pending-card {
        border: 1px solid #fde68a;
        background: #fffbeb;
        border-radius: 14px;
        padding: 1rem 1.1rem;
        margin-bottom: 1rem;
    }
    .inc-nx .modal-dialog { max-width: 560px; }
    .inc-nx-sheet {
        border: 0;
        border-radius: 22px;
        overflow: hidden;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.22);
    }
    .inc-nx-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 1rem;
        padding: 1.15rem 1.25rem 0.9rem;
        background: linear-gradient(135deg, #0f172a, #1e293b);
        color: #fff;
    }
    .inc-nx-kicker {
        font-size: 0.68rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #fcd34d;
    }
    .inc-nx-head h5 { margin: 0.15rem 0 0; font-weight: 800; color: #fff; }
    .inc-nx-close {
        width: 34px;
        height: 34px;
        border: 0;
        border-radius: 10px;
        background: rgba(255,255,255,0.12);
        color: #fff;
        font-size: 1.25rem;
        line-height: 1;
    }
    .inc-nx-body { padding: 1.1rem 1.25rem 0.4rem; background: #f8fafc; }
    .inc-nx-who {
        margin: 0 0 0.85rem;
        padding: 0.7rem 0.85rem;
        border-radius: 14px;
        background: #fff;
        border: 1px solid #e2e8f0;
        color: #0f172a;
        font-weight: 800;
    }
    .inc-nx-choices {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.55rem;
        margin-bottom: 0.75rem;
    }
    .inc-nx-choice {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
        min-height: 108px;
        margin: 0;
        padding: 0.75rem 0.7rem;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        background: #fff;
        cursor: pointer;
        color: #0f172a;
    }
    .inc-nx-choice input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }
    .inc-nx-choice strong { display: block; font-size: 0.86rem; }
    .inc-nx-choice small { display: block; color: #64748b; font-weight: 600; line-height: 1.25; }
    .inc-nx-ico {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 10px;
        background: #f1f5f9;
        color: #334155;
        font-size: 1.05rem;
    }
    .inc-nx-choice.is-extend:has(input:checked) { border-color: #f59e0b; background: #fffbeb; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.18); }
    .inc-nx-choice.is-extend:has(input:checked) .inc-nx-ico { background: #f59e0b; color: #fff; }
    .inc-nx-choice.is-help:has(input:checked) { border-color: #2563eb; background: #eff6ff; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.16); }
    .inc-nx-choice.is-help:has(input:checked) .inc-nx-ico { background: #2563eb; color: #fff; }
    .inc-nx-choice.is-end:has(input:checked) { border-color: #e11d48; background: #fff1f2; box-shadow: 0 0 0 3px rgba(225, 29, 72, 0.14); }
    .inc-nx-choice.is-end:has(input:checked) .inc-nx-ico { background: #e11d48; color: #fff; }
    .inc-nx-note { min-height: 2.4em; margin: 0 0 0.85rem; color: #64748b; font-size: 0.84rem; }
    .inc-nx-field { margin-bottom: 0.85rem; }
    .inc-nx-field label {
        display: block;
        margin-bottom: 0.35rem;
        font-size: 0.75rem;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #475569;
    }
    .inc-nx-field input,
    .inc-nx-field textarea,
    .inc-nx-field select {
        width: 100%;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #fff;
        padding: 0.7rem 0.8rem;
        color: #0f172a;
    }
    .inc-nx-field textarea { min-height: 110px; resize: vertical; }
    .inc-nx-field input:focus,
    .inc-nx-field textarea:focus,
    .inc-nx-field select:focus {
        outline: none;
        border-color: #f59e0b;
        box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.18);
    }
    .inc-nx-foot {
        display: flex;
        justify-content: flex-end;
        gap: 0.55rem;
        padding: 0.85rem 1.25rem 1.15rem;
        background: #fff;
        border-top: 1px solid #e2e8f0;
    }
    .inc-nx-cancel,
    .inc-nx-submit {
        border: 0;
        border-radius: 12px;
        padding: 0.7rem 1rem;
        font-weight: 800;
    }
    .inc-nx-cancel { background: #f1f5f9; color: #334155; }
    .inc-nx-submit { background: #d97706; color: #fff; }
    .inc-nx-sheet[data-kind="help"] .inc-nx-submit { background: #2563eb; }
    .inc-nx-sheet[data-kind="approve"] .inc-nx-submit { background: #16a34a; }
    .inc-nx-sheet[data-kind="end"] .inc-nx-submit { background: #e11d48; }
    @media (max-width: 575.98px) {
        .inc-nx-choices { grid-template-columns: 1fr; }
        .inc-nx-choice { min-height: 0; flex-direction: row; align-items: center; }
    }
    /* ---- Next-gen modal skin ---- */
    .modal-backdrop.show { backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); background: #0b1220; opacity: 0.55; }
    .inc-nx.fade .modal-dialog { transform: translateY(18px) scale(0.97); transition: transform 0.28s cubic-bezier(.2,.9,.3,1.15), opacity 0.2s; }
    .inc-nx.show .modal-dialog { transform: none; }
    .inc-nx .modal-dialog { max-width: 520px; }
    .inc-nx-sheet {
        border-radius: 26px;
        background: #fff;
        box-shadow: 0 30px 80px rgba(2, 6, 23, 0.38), 0 0 0 1px rgba(255, 255, 255, 0.06);
    }
    .inc-nx-head {
        position: relative;
        padding: 1.3rem 1.4rem 1.15rem;
        background:
            radial-gradient(120% 140% at 100% 0%, rgba(99, 102, 241, 0.55) 0%, transparent 55%),
            radial-gradient(90% 120% at 0% 100%, rgba(16, 185, 129, 0.35) 0%, transparent 60%),
            linear-gradient(135deg, #0b1220, #111c33);
    }
    .inc-nx-kicker {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.18rem 0.6rem;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.16);
        color: #e0e7ff;
        letter-spacing: 0.1em;
    }
    .inc-nx-kicker::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: #34d399; box-shadow: 0 0 8px #34d399; }
    .inc-nx-head h5 { margin-top: 0.5rem; font-size: 1.3rem; letter-spacing: -0.01em; }
    .inc-nx-close { transition: background 0.15s, transform 0.15s; }
    .inc-nx-close:hover { background: rgba(255, 255, 255, 0.24); transform: rotate(90deg); }
    .inc-nx-body { padding: 1.2rem 1.4rem 0.5rem; background: linear-gradient(180deg, #f8fafc, #f1f5f9); }
    .inc-nx-hero {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        margin-bottom: 1rem;
        padding: 0.9rem 1rem;
        border-radius: 20px;
        background: #fff;
        border: 1px solid #e8edf5;
        box-shadow: 0 6px 20px rgba(15, 23, 42, 0.06);
    }
    .inc-nx-avatar {
        flex: 0 0 auto;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 46px;
        height: 46px;
        border-radius: 15px;
        background: linear-gradient(135deg, #6366f1, #8b5cf6);
        color: #fff;
        font-weight: 800;
        font-size: 1.1rem;
        box-shadow: 0 8px 18px rgba(99, 102, 241, 0.35);
    }
    .inc-nx-hero-text { min-width: 0; flex: 1 1 auto; }
    .inc-nx-hero-name { font-weight: 800; color: #0f172a; line-height: 1.2; }
    .inc-nx-hero-target { color: #64748b; font-size: 0.82rem; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .inc-nx-hero-amt {
        flex: 0 0 auto;
        padding: 0.3rem 0.7rem;
        border-radius: 12px;
        background: linear-gradient(135deg, #ecfdf5, #d1fae5);
        color: #047857;
        font-weight: 800;
        font-size: 1.05rem;
        border: 1px solid #a7f3d0;
    }
    .inc-nx-choices { grid-template-columns: repeat(auto-fit, minmax(0, 1fr)); gap: 0.6rem; }
    #inc-claim-review-form .inc-nx-choice,
    #inc-claim-form .inc-nx-choice { min-height: 0; flex-direction: row; align-items: center; gap: 0.65rem; }
    #inc-claim-form .inc-nx-choices { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    #inc-claim-form .inc-nx-choice.is-extend:has(input:checked) { border-color: #10b981; background: #ecfdf5; box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.14); }
    #inc-claim-form .inc-nx-choice.is-extend:has(input:checked) .inc-nx-ico { background: #10b981; color: #fff; }
    #inc-claim-form .inc-nx-choice.is-help:has(input:checked) { border-color: #6366f1; background: #eef2ff; box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.14); }
    #inc-claim-form .inc-nx-choice.is-help:has(input:checked) .inc-nx-ico { background: #6366f1; color: #fff; }
    .inc-claim-note-box { margin: 0 0 0.85rem; padding: 0.7rem 0.85rem; border-radius: 14px; background: #fff; border: 1.5px dashed #cbd5e1; font-size: 0.85rem; color: #334155; white-space: pre-wrap; word-break: break-word; }
    .inc-claim-note-box small { display: block; margin-bottom: 0.2rem; font-size: 0.68rem; letter-spacing: 0.08em; text-transform: uppercase; font-weight: 800; color: #64748b; }
    .inc-nx-choice {
        padding: 0.8rem 0.85rem;
        border: 1.5px solid #e2e8f0;
        border-radius: 18px;
        transition: transform 0.15s, box-shadow 0.15s, border-color 0.15s, background 0.15s;
    }
    .inc-nx-choice:hover { transform: translateY(-2px); box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08); }
    .inc-nx-ico { flex: 0 0 auto; width: 36px; height: 36px; border-radius: 12px; transition: background 0.15s, color 0.15s; }
    #inc-claim-review-form .inc-nx-choice.is-extend:has(input:checked) { border-color: #10b981; background: #ecfdf5; box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.14); }
    #inc-claim-review-form .inc-nx-choice.is-extend:has(input:checked) .inc-nx-ico { background: #10b981; }
    .inc-nx-note { min-height: 0; padding: 0.15rem 0.2rem; font-size: 0.8rem; }
    .inc-nx-field label { font-size: 0.68rem; letter-spacing: 0.08em; color: #64748b; }
    .inc-nx-field input,
    .inc-nx-field textarea,
    .inc-nx-field select {
        border: 1.5px solid #e2e8f0;
        border-radius: 14px;
        transition: border-color 0.15s, box-shadow 0.15s;
    }
    .inc-nx-field input:focus,
    .inc-nx-field textarea:focus,
    .inc-nx-field select:focus { border-color: #6366f1; box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.16); }
    .inc-nx-money { position: relative; }
    .inc-nx-money > span {
        position: absolute;
        left: 0.95rem;
        top: 50%;
        transform: translateY(-50%);
        font-weight: 800;
        font-size: 1.15rem;
        color: #64748b;
        pointer-events: none;
    }
    .inc-nx-money input { padding-left: 2.1rem; font-size: 1.35rem; font-weight: 800; letter-spacing: -0.01em; }
    .inc-nx-hint { margin: 0.35rem 0 0; font-size: 0.74rem; color: #94a3b8; font-weight: 600; }
    .inc-nx-foot { padding: 0.95rem 1.4rem 1.25rem; border-top: 1px solid #eef2f7; }
    .inc-nx-cancel, .inc-nx-submit { border-radius: 14px; padding: 0.75rem 1.15rem; transition: transform 0.15s, box-shadow 0.15s, filter 0.15s; }
    .inc-nx-cancel:hover { background: #e2e8f0; }
    .inc-nx-submit { background: linear-gradient(135deg, #f59e0b, #d97706); box-shadow: 0 10px 22px rgba(217, 119, 6, 0.32); }
    .inc-nx-submit:hover { transform: translateY(-1px); filter: brightness(1.05); }
    .inc-nx-sheet[data-kind="help"] .inc-nx-submit { background: linear-gradient(135deg, #3b82f6, #2563eb); box-shadow: 0 10px 22px rgba(37, 99, 235, 0.32); }
    .inc-nx-sheet[data-kind="approve"] .inc-nx-submit { background: linear-gradient(135deg, #10b981, #059669); box-shadow: 0 10px 22px rgba(5, 150, 105, 0.34); }
    .inc-nx-sheet[data-kind="end"] .inc-nx-submit { background: linear-gradient(135deg, #f43f5e, #e11d48); box-shadow: 0 10px 22px rgba(225, 29, 72, 0.32); }
    @media (max-width: 575.98px) { .inc-nx-hero-amt { font-size: 0.95rem; } }
    .inc-pending-card h5 {
        margin: 0 0 0.65rem;
        font-weight: 800;
        color: #92400e;
    }
    .inc-pending-list {
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
    }
    .inc-pending-item {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
        background: #fff;
        border: 1px solid #fde68a;
        border-radius: 10px;
        padding: 0.7rem 0.8rem;
    }
    .inc-pending-item p { margin: 0; }
    #inc-search { max-width: 420px; }
    .inc-hist-month { border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 0.8rem; overflow: hidden; background: #fff; }
    .inc-hist-month > summary { list-style: none; cursor: pointer; display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem 1rem; padding: 0.7rem 0.9rem; background: #f8fafc; font-weight: 700; }
    .inc-hist-month > summary::-webkit-details-marker { display: none; }
    .inc-hist-month > summary .inc-hist-sum { margin-left: auto; display: flex; gap: 0.5rem; flex-wrap: wrap; font-weight: 600; font-size: 0.8rem; }
    .inc-hist-pill { border-radius: 999px; padding: 0.15rem 0.6rem; background: #e2e8f0; color: #334155; }
    .inc-hist-pill.is-paid { background: #d1fae5; color: #047857; }
    .inc-hist-pill.is-miss { background: #fee2e2; color: #b91c1c; }
    .inc-hist-item { padding: 0.7rem 0.9rem; border-top: 1px solid #eef2f7; }
    .inc-hist-item .inc-hist-row { display: flex; flex-wrap: wrap; gap: 0.4rem 1rem; align-items: baseline; }
    .inc-hist-status { font-size: 0.72rem; font-weight: 800; padding: 0.12rem 0.55rem; border-radius: 999px; background: #e0e7ff; color: #3730a3; }
    .inc-hist-status.s-paid { background: #d1fae5; color: #047857; }
    .inc-hist-status.s-cutoff, .inc-hist-status.s-deleted { background: #fee2e2; color: #b91c1c; }
    .inc-hist-status.s-off, .inc-hist-status.s-ended { background: #e2e8f0; color: #475569; }
    .inc-hist-status.s-achieved { background: #fef3c7; color: #b45309; }
    .inc-hist-events { margin: 0.45rem 0 0; padding-left: 1.1rem; font-size: 0.78rem; color: #64748b; }
</style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Incentives',
        'sub_title' => 'Tasks',
    ])

    @php
        $cutoffInput = function ($value) {
            $s = trim((string) $value);
            if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $s, $m)) {
                return $m[1];
            }
            return '';
        };
        $cutoffLabel = function ($value) use ($cutoffInput) {
            $iso = $cutoffInput($value);
            if ($iso === '') {
                return $value ? (string) $value : '—';
            }
            try {
                return \Carbon\Carbon::parse($iso)->format('j M Y');
            } catch (\Throwable $e) {
                return $iso;
            }
        };
        $isActive = function ($value) {
            if (is_bool($value)) {
                return $value;
            }
            $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            return $parsed === null ? true : $parsed;
        };
        $rupee = function ($amount) {
            $n = is_numeric($amount) ? (float) $amount : 0;
            return '₹'.number_format($n, 0);
        };
        $businessToday = \App\Support\TaskBusinessTime::incentiveToday()->toDateString();
        $daysLeft = function ($value) use ($cutoffInput, $businessToday) {
            $iso = $cutoffInput($value);
            if ($iso === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $businessToday)) {
                return null;
            }
            $start = strtotime($businessToday.' 00:00:00');
            $end = strtotime($iso.' 00:00:00');
            if ($start === false || $end === false) {
                return null;
            }
            return (int) round(($end - $start) / 86400);
        };
        $daysLeftText = function ($days) {
            if ($days === null) {
                return '—';
            }
            if ($days < 0) {
                $n = abs($days);
                return $n.' day'.($n === 1 ? '' : 's').' over';
            }
            if ($days === 0) {
                return 'Today';
            }
            if ($days === 1) {
                return '1 day';
            }
            return $days.' days';
        };
        $daysLeftHtml = function ($days) use ($daysLeftText) {
            $text = $daysLeftText($days);
            if ($days !== null && $days > 1) {
                return '<span class="inc-countdown">'.e($text).'</span>';
            }
            return e($text);
        };
        $withIncentive = collect($people)->filter(fn ($person) => count($person['items'] ?? []) > 0)->count();
        $viewerId = (int) ($viewerId ?? auth()->id());
        $extendRequests = $extendRequests ?? [];
        $canApproveClaims = ! empty($canApproveClaims);
        $visibleRequests = array_values(array_filter($extendRequests, function ($req) use ($canApproveClaims) {
            return ($req['request_type'] ?? '') !== 'claim' || $canApproveClaims;
        }));
    @endphp

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            <div class="fw-bold mb-1">{{ ($errors->has('decision') || $errors->has('review_note') || $errors->has('retry_cutoff_date')) ? 'Could not review this request.' : (($errors->has('new_title') || $errors->has('new_amount') || $errors->has('new_cutoff') || $errors->has('new_reason')) ? 'Could not send your incentive request.' : 'Could not save incentives.') }}</div>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="inc-hero">
        <div>
            <h4>Incentives</h4>
            <div class="inc-des">{{ $withIncentive }} of {{ count($people) }} {{ count($people) === 1 ? 'person' : 'people' }} with an incentive</div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @if (! $canApproveClaims)
                <button type="button" class="btn btn-success fw-bold" data-bs-toggle="modal" data-bs-target="#inc-new-modal">
                    <i class="ri-add-circle-line" aria-hidden="true"></i> Request new incentive
                </button>
            @endif
            <div class="inc-total-pill" title="Active incentive total">
                ₹
                <span id="inc-total-pill">{{ $rupee($total) }}</span>
            </div>
        </div>
    </div>

    @if ($canViewAll && ! ($canEdit && (int) $editUserId > 0))
        <div class="inc-card mb-3">
            <label for="inc-search" class="form-label fw-bold mb-1">Quick search</label>
            <input type="search" id="inc-search" class="form-control" placeholder="Search by name" autocomplete="off">
            <div class="text-muted small mt-2" id="inc-search-count"></div>
        </div>
    @endif

    @if (count($alerts) && ! session()->hasOldInput())
        <div class="alert alert-danger">
            @if ($canEdit)
                <form method="post" action="{{ route('incentives.alerts.clear') }}" class="float-end ms-3">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-light border">Clear</button>
                </form>
            @endif
            @foreach ($alerts as $alert)
                <div>{{ $alert }}</div>
            @endforeach
        </div>
    @endif

    @php
        $reqByUser = collect($visibleRequests)->groupBy(fn ($r) => (int) ($r['user_id'] ?? 0));
    @endphp

    <div class="inc-card inc-sum-card">
        @if (count($people) === 0)
            <p class="text-muted mb-0">No incentives assigned yet.</p>
        @else
            <div class="table-responsive">
                <table class="inc-sum-table">
                    <thead>
                        <tr>
                            <th class="inc-sum-n">#</th>
                            <th>Name</th>
                            <th>Role</th>
                            <th class="text-end">Targets</th>
                            <th class="text-end">Incentive</th>
                            <th>Next cutoff</th>
                            <th>Status</th>
                            <th>Requests</th>
                            <th class="inc-sum-act"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($people as $sIdx => $sp)
                            @php
                                $sItems = collect($sp['items'] ?? []);
                                $sActive = $sItems->filter(fn ($r) => $isActive($r['is_active'] ?? true));
                                $sTotal = $sActive->sum(fn ($r) => is_numeric($r['amount'] ?? null) ? (float) $r['amount'] : 0);
                                $sOpen = $sActive->filter(fn ($r) => empty($r['is_achieved']));
                                $sNext = null;
                                $sNextIso = '';
                                foreach ($sOpen as $r) {
                                    $d = $daysLeft($r['additional_condition'] ?? '');
                                    if ($d !== null && ($sNext === null || $d < $sNext)) {
                                        $sNext = $d;
                                        $sNextIso = $r['additional_condition'] ?? '';
                                    }
                                }
                                $sAchieved = $sActive->filter(fn ($r) => ! empty($r['is_achieved']))->count();
                                $sPending = $sActive->filter(fn ($r) => ! empty($r['pending_extend']) || ! empty($r['pending_claim']))->count();
                                $sHot = $sNext !== null && $sNext <= 1;
                                $sReqs = $reqByUser->get((int) $sp['id'], collect());
                            @endphp
                            <tr class="inc-sum-row {{ $sReqs->isNotEmpty() ? 'has-request' : '' }}" data-search="{{ mb_strtolower($sp['name']) }}" data-bs-toggle="modal" data-bs-target="#inc-modal-{{ $sp['id'] }}" tabindex="0" role="button">
                                <td class="inc-sum-n">{{ $sIdx + 1 }}</td>
                                <td class="inc-sum-name">{{ $sp['name'] }}</td>
                                <td class="text-muted">{{ ($sp['designation'] ?? '') ?: '—' }}</td>
                                <td class="text-end">{{ $sActive->count() }}</td>
                                <td class="text-end inc-sum-amt">{{ $sTotal > 0 ? $rupee($sTotal) : '—' }}</td>
                                <td>
                                    @if ($sNext === null)
                                        <span class="text-muted">—</span>
                                    @else
                                        <span class="{{ $sHot ? 'inc-cutoff-hot' : '' }}">{{ $cutoffLabel($sNextIso) }}</span>
                                        <span class="inc-sum-days {{ $sHot ? 'inc-cutoff-hot' : '' }}">{{ $daysLeftText($sNext) }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($sPending > 0 && $sReqs->isEmpty())
                                        <span class="inc-sum-badge is-pending">{{ $sPending }} pending</span>
                                    @endif
                                    @if ($sAchieved > 0)
                                        <span class="inc-sum-badge is-ok">{{ $sAchieved }} achieved</span>
                                    @endif
                                    @if ($sHot)
                                        <span class="inc-sum-badge is-hot">Cutoff</span>
                                    @endif
                                </td>
                                <td>
                                    @foreach ($sReqs as $req)
                                        @php $rType = (string) ($req['request_type'] ?? 'extend'); @endphp
                                        @if ($rType === 'claim')
                                            <button type="button"
                                                class="inc-req-chip is-claim inc-claim-review"
                                                title="{{ $req['title'] ?? '' }} · review claim"
                                                data-bs-toggle="modal"
                                                data-bs-target="#inc-claim-review-modal"
                                                data-id="{{ $req['id'] }}"
                                                data-name="{{ $req['user_name'] ?? '' }}"
                                                data-title="{{ $req['title'] ?? '' }}"
                                                data-amount="{{ isset($req['amount']) ? $rupee($req['amount']) : '' }}"
                                                data-amount-raw="{{ isset($req['amount']) && is_numeric($req['amount']) ? (float) $req['amount'] : '' }}"
                                                data-full-amount="{{ isset($req['incentive_amount']) && is_numeric($req['incentive_amount']) ? $rupee($req['incentive_amount']) : '' }}"
                                                data-note="{{ $req['claim_note'] ?? '' }}"
                                                data-cutoff="">
                                                <i class="ri-hand-coin-line" aria-hidden="true"></i> Claim {{ isset($req['amount']) && $req['amount'] !== null ? $rupee($req['amount']) : '' }}
                                            </button>
                                        @else
                                            <span class="inc-req-chip is-{{ $rType }}" title="{{ ($req['title'] ?? '') . (!empty($req['reason']) ? ' · '.$req['reason'] : '') }}">
                                                {{ $rType === 'help' ? 'Help' : ($rType === 'end' ? 'End' : 'Extend') }}
                                            </span>
                                        @endif
                                    @endforeach
                                </td>
                                <td class="inc-sum-act text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-secondary inc-hist-open" data-user-id="{{ $sp['id'] }}" data-user-name="{{ $sp['name'] }}" title="Month-by-month incentive history"><i class="ri-history-line" aria-hidden="true"></i> History</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary">View</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div id="inc-people">
        @foreach ($people as $person)
            @php
                $editing = $canEdit && (int) $editUserId === (int) $person['id'];
                // While one person's card is being edited, hide everyone else's.
                if ($canEdit && (int) $editUserId > 0 && ! $editing) {
                    continue;
                }
                $rows = $person['items'];
                // Rows the editor had unlocked (or added) when validation failed; everything else stays locked.
                $unlockedIds = [];
                $unlockRowId = $editing ? (int) request()->query('row_id', 0) : 0;
                if ($editing && (int) old('user_id') === (int) $person['id'] && is_array(old('items'))) {
                    $oldById = [];
                    $oldNew = [];
                    foreach (old('items') as $oldRow) {
                        if (! empty($oldRow['id'])) {
                            $oldById[(int) $oldRow['id']] = $oldRow;
                        } else {
                            $oldNew[] = $oldRow;
                        }
                    }
                    $rows = [];
                    foreach ($person['items'] as $savedRow) {
                        $sid = (int) ($savedRow['id'] ?? 0);
                        if ($sid && isset($oldById[$sid])) {
                            $rows[] = array_merge($savedRow, $oldById[$sid]);
                            $unlockedIds[$sid] = true;
                        } else {
                            $rows[] = $savedRow;
                        }
                    }
                    foreach ($oldNew as $oldRow) {
                        $rows[] = $oldRow;
                    }
                }
                if ($unlockRowId > 0) {
                    $unlockedIds[$unlockRowId] = true;
                }
                $activeRows = array_values(array_filter($rows, fn ($row) => $isActive($row['is_active'] ?? true)));
                if ($editing && $rows === [] && ! (is_array(old('items')) && (int) old('user_id') === (int) $person['id'])) {
                    $rows = [[
                        'id' => null,
                        'title' => '',
                        'amount' => null,
                        'body' => '',
                        'additional_condition' => \Carbon\Carbon::parse($defaultCutoff)->endOfMonth()->toDateString(),
                        'is_active' => true,
                    ]];
                }
                $shown = $editing ? $rows : $activeRows;
                $canRequest = (int) $viewerId === (int) $person['id'];
                $showActions = true;
                $personTotal = 0;
                foreach ($shown as $row) {
                    if (! $isActive($row['is_active'] ?? true)) {
                        continue;
                    }
                    $personTotal += is_numeric($row['amount'] ?? null) ? (float) $row['amount'] : 0;
                }
            @endphp
            <div class="modal fade inc-um" id="inc-modal-{{ $person['id'] }}" tabindex="-1" aria-hidden="true" data-auto="{{ $editing ? '1' : '0' }}">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <section class="modal-content inc-person" id="inc-user-{{ $person['id'] }}" data-search="{{ mb_strtolower($person['name']) }}">
                <div class="inc-person-head modal-header">
                    <div>
                        <h5>{{ $person['name'] }}</h5>
                        @if (!empty($person['designation']))
                            <div class="inc-des">{{ $person['designation'] }}</div>
                        @endif
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="inc-total-pill">₹<span class="inc-person-total">{{ $rupee($personTotal) }}</span></span>
                        @if ($canEdit && ! $editing)
                            <a class="btn btn-sm btn-outline-success" href="{{ route('incentives.index', ['user_id' => $person['id']]).'#inc-user-'.$person['id'] }}">Edit</a>
                        @endif
                        <button type="button" class="btn-close ms-1" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body">

                @if ($editing)
                    @php $transferTargets = collect($people)->filter(fn ($p) => (int) $p['id'] !== (int) $person['id'])->sortBy('name')->values(); @endphp
                    <form method="post" action="{{ route('incentives.transfer') }}" class="inc-transfer" id="inc-transfer-{{ $person['id'] }}" data-from="{{ $person['name'] }}">
                        @csrf
                        <input type="hidden" name="from_user_id" value="{{ $person['id'] }}">
                        <div class="inc-transfer-count"><i class="ri-checkbox-multiple-line"></i> <b class="inc-transfer-n">0</b> selected</div>
                        <select name="to_user_id" class="form-select form-select-sm inc-transfer-to" required>
                            <option value="">Transfer to next user…</option>
                            @foreach ($transferTargets as $target)
                                <option value="{{ $target['id'] }}">{{ $target['name'] }}@if (!empty($target['designation'])) · {{ $target['designation'] }}@endif</option>
                            @endforeach
                        </select>
                        <label class="inc-transfer-fresh" title="Resets achieved/claimed status and sets the cutoff to the end of next month, so the next user starts new.">
                            <input type="checkbox" name="fresh" value="1" checked>
                            <span>Start new for next user</span>
                        </label>
                        <button type="submit" class="btn btn-sm btn-primary inc-transfer-btn" disabled>Transfer</button>
                    </form>
                    <form method="post" action="{{ route('incentives.update') }}" class="inc-form">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $person['id'] }}">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-muted small fw-bold text-uppercase">Edit incentives</span>
                            <button type="button" class="btn btn-sm btn-outline-success inc-add-row">Add row</button>
                        </div>
                        <div class="table-responsive">
                            <table class="inc-table">
                                <thead>
                                    <tr>
                                        <th class="inc-sel-col"><input type="checkbox" class="form-check-input inc-select-all" title="Select all saved rows" aria-label="Select all rows"></th>
                                        <th>Target</th>
                                        <th>Incentive</th>
                                        <th>Condition</th>
                                        <th>CutOff Date</th>
                                        <th>Days Left</th>
                                        <th class="inc-edit-col">Edit</th>
                                    </tr>
                                </thead>
                                <tbody class="inc-rows">
                                    @foreach ($rows as $idx => $row)
                                        @php
                                            $activeOn = $isActive($row['is_active'] ?? true);
                                            $cutoff = $cutoffInput($row['additional_condition'] ?? '') ?: $defaultCutoff;
                                            $left = $daysLeft($cutoff);
                                            // Saved rows stay locked (and are not submitted) until their Edit button is used.
                                            $locked = ! empty($row['id']) && ! isset($unlockedIds[(int) $row['id']]);
                                            $dis = $locked ? 'disabled' : '';
                                        @endphp
                                        <tr class="inc-row {{ $activeOn ? '' : 'is-inactive' }} {{ $locked ? 'is-locked' : (! empty($row['id']) ? 'is-editing' : '') }}" data-idx="{{ $idx }}" data-saved="{{ ! empty($row['id']) ? '1' : '0' }}">
                                            <td class="inc-sel-col">
                                                @if (!empty($row['id']))
                                                    <input type="checkbox" class="form-check-input inc-select" form="inc-transfer-{{ $person['id'] }}" name="ids[]" value="{{ $row['id'] }}" aria-label="Select row for transfer">
                                                @endif
                                            </td>
                                            <td>
                                                @if (!empty($row['id']))
                                                    <input type="hidden" name="items[{{ $idx }}][id]" value="{{ $row['id'] }}" {{ $dis }}>
                                                @endif
                                                <input type="text" class="form-control form-control-sm" name="items[{{ $idx }}][title]" maxlength="200" placeholder="Target" value="{{ $row['title'] ?? '' }}" {{ $dis }} {{ ! $locked && ! empty($row['id']) ? 'required' : '' }}>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control form-control-sm inc-amount" name="items[{{ $idx }}][amount]" min="0" step="1" placeholder="₹" value="{{ isset($row['amount']) && $row['amount'] !== '' && $row['amount'] !== null ? $row['amount'] : '' }}" {{ $dis }}>
                                            </td>
                                            <td>
                                                <textarea class="form-control form-control-sm" name="items[{{ $idx }}][body]" rows="2" maxlength="5000" placeholder="Condition" {{ $dis }}>{{ $row['body'] ?? '' }}</textarea>
                                            </td>
                                            <td>
                                                <input type="month" class="form-control form-control-sm inc-month" value="{{ substr($cutoff, 0, 7) }}" title="Pick the month; the cutoff date is set automatically to the last day of it" {{ $dis }}>
                                                <input type="hidden" class="inc-cutoff" name="items[{{ $idx }}][additional_condition]" value="{{ $cutoff }}" {{ $dis }}>
                                                <div class="small text-muted inc-cutoff-label">Cutoff: {{ $cutoffLabel($cutoff) }}</div>
                                                <div class="form-check mt-1">
                                                    <input type="hidden" name="items[{{ $idx }}][is_active]" value="0" {{ $dis }}>
                                                    <input class="form-check-input inc-active" type="checkbox" name="items[{{ $idx }}][is_active]" value="1" id="inc-active-{{ $person['id'] }}-{{ $idx }}" {{ $activeOn ? 'checked' : '' }} {{ $dis }}>
                                                    <label class="form-check-label small" for="inc-active-{{ $person['id'] }}-{{ $idx }}">Active</label>
                                                </div>
                                                <div class="form-check mt-1" title="Tick when the target is achieved. The user gets a congratulations message in chat asking them to claim it.">
                                                    <input type="hidden" name="items[{{ $idx }}][is_achieved]" value="0" {{ $dis }}>
                                                    <input class="form-check-input inc-achieved" type="checkbox" name="items[{{ $idx }}][is_achieved]" value="1" id="inc-achieved-{{ $person['id'] }}-{{ $idx }}" {{ ! empty($row['is_achieved']) ? 'checked' : '' }} {{ $dis }}>
                                                    <label class="form-check-label small" for="inc-achieved-{{ $person['id'] }}-{{ $idx }}">Achieved</label>
                                                </div>
                                            </td>
                                            <td class="inc-days {{ $left !== null && $left <= 1 ? 'inc-cutoff-hot' : '' }}">{!! $daysLeftHtml($left) !!}</td>
                                            <td class="inc-edit-col">
                                                @if (!empty($row['id']))
                                                    <button type="button" class="inc-action-btn inc-row-edit {{ $locked ? '' : 'is-on' }}" title="{{ $locked ? 'Edit this row' : 'Editing this row' }}" aria-label="Edit this row" {{ $locked ? '' : 'disabled' }}>
                                                        <i class="ri-pencil-line" aria-hidden="true"></i>
                                                    </button>
                                                @else
                                                    <button type="button" class="btn btn-sm btn-outline-danger inc-remove" aria-label="Remove row">&times;</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td></td>
                                        <td>Total</td>
                                        <td class="inc-amt inc-edit-total">{{ $rupee($personTotal) }}</td>
                                        <td colspan="4"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <div class="d-flex gap-2 mt-3">
                            <button type="submit" class="btn btn-success">Save incentives</button>
                            <a class="btn btn-light" href="{{ route('incentives.index').'#inc-user-'.$person['id'] }}">Cancel</a>
                        </div>
                        <p class="text-muted small mt-2 mb-0">Click the pencil in the Edit column to edit a row. Only the rows you edit are saved; other rows stay untouched. Blank new rows are skipped.</p>
                    </form>
                @elseif (count($shown) === 0)
                    <p class="text-muted mb-0">No incentives assigned yet.</p>
                @else
                    <div class="table-responsive">
                        <table class="inc-table">
                            <thead>
                                <tr>
                                    <th>Target</th>
                                    <th>Incentive</th>
                                    <th>Condition</th>
                                    <th>CutOff Date</th>
                                    <th>Days Left</th>
                                    @if ($showActions)
                                        <th>Action</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($shown as $row)
                                    @php
                                        $iso = $cutoffInput($row['additional_condition'] ?? '');
                                        $left = $daysLeft($iso);
                                        $achieved = ! empty($row['is_achieved']);
                                        $hot = ! $achieved && $left !== null && $left <= 1;
                                        $pending = $row['pending_extend'] ?? null;
                                        $claim = $row['pending_claim'] ?? null;
                                        $claimed = ! empty($row['is_claimed']);
                                        $claimAmount = is_numeric($row['amount'] ?? null) ? (float) $row['amount'] : 0;
                                    @endphp
                                    <tr class="{{ $hot ? 'is-cutoff' : '' }}">
                                        <td>{{ $row['title'] ?: '—' }}@if ($achieved) <span class="badge bg-success ms-1">Achieved</span>@endif</td>
                                        <td class="inc-amt">{{ $row['amount'] !== null && $row['amount'] !== '' ? $rupee($row['amount']) : '—' }}</td>
                                        <td>{!! nl2br(e($row['body'] ?: '—')) !!}</td>
                                        <td class="{{ $hot ? 'inc-cutoff-hot' : '' }}">{{ $cutoffLabel($row['additional_condition'] ?? '') }}</td>
                                        <td class="inc-days {{ $hot ? 'inc-cutoff-hot' : '' }}">{!! $daysLeftHtml($left) !!}</td>
                                        @if ($showActions)
                                            <td class="inc-actions">
                                                <div class="inc-action-btns">
                                                    @if ($canEdit)
                                                        <a class="inc-action-btn" href="{{ route('incentives.index', array_filter(['user_id' => $person['id'], 'row_id' => $row['id'] ?? null])).'#inc-user-'.$person['id'] }}" title="Edit this row" aria-label="Edit incentive">
                                                            <i class="ri-pencil-line" aria-hidden="true"></i>
                                                        </a>
                                                        @if (! empty($row['id']))
                                                            <form method="post" action="{{ route('incentives.destroy', ['id' => $row['id']]) }}" class="inc-delete-form d-inline">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="inc-action-btn text-danger" title="Delete" aria-label="Delete incentive">
                                                                    <i class="ri-delete-bin-line" aria-hidden="true"></i>
                                                                </button>
                                                            </form>
                                                        @endif
                                                    @endif
                                                    @if (! empty($pending))
                                                        <span class="inc-request-badge" title="{{ !empty($pending['reason']) ? $pending['reason'] : 'Waiting for approval' }}">
                                                            @if (($pending['request_type'] ?? '') === 'help')
                                                                Need help
                                                            @elseif (($pending['request_type'] ?? '') === 'end')
                                                                Request to end
                                                            @else
                                                                Requested {{ $cutoffLabel($pending['requested_cutoff'] ?? '') }}
                                                            @endif
                                                        </span>
                                                        @if ($canEdit && (! $canRequest || $canApproveClaims))
                                                            <div class="inc-review-btns">
                                                                <form method="post" action="{{ route('incentives.extend.review') }}">
                                                                    @csrf
                                                                    <input type="hidden" name="id" value="{{ $pending['id'] }}">
                                                                    <input type="hidden" name="decision" value="approve">
                                                                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                                                </form>
                                                                <form method="post" action="{{ route('incentives.extend.review') }}" class="inc-deny-form">
                                                                    @csrf
                                                                    <input type="hidden" name="id" value="{{ $pending['id'] }}">
                                                                    <input type="hidden" name="decision" value="deny">
                                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Deny</button>
                                                                </form>
                                                            </div>
                                                        @endif
                                                    @elseif (! empty($row['id']) && ! $achieved && ($canRequest || $canEdit))
                                                        <button type="button"
                                                            class="btn btn-sm btn-outline-warning inc-extend-btn inc-extend-date"
                                                            title="{{ $canEdit ? 'Extend cutoff date' : 'Request a later cutoff date' }}"
                                                            data-id="{{ $row['id'] }}"
                                                            data-name="{{ $person['name'] }}"
                                                            data-title="{{ $row['title'] ?? '' }}"
                                                            data-cutoff="{{ $iso }}"
                                                            data-direct="{{ $canEdit && (! $canRequest || $canApproveClaims) ? '1' : '0' }}"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#inc-extend-modal">
                                                            Extend
                                                        </button>
                                                    @endif
                                                    @if ($claimed)
                                                        <span class="inc-request-badge is-claimed">Claimed</span>
                                                    @elseif (! empty($claim))
                                                        @php
                                                            $pendingClaimAmount = isset($claim['claim_amount']) && is_numeric($claim['claim_amount']) ? (float) $claim['claim_amount'] : $claimAmount;
                                                            $pendingClaimNote = (string) ($claim['claim_note'] ?? '');
                                                        @endphp
                                                        <span class="inc-request-badge" title="{{ 'Waiting for president@5core.com' . ($pendingClaimNote !== '' ? ' · Note: '.$pendingClaimNote : '') }}">Claim sent {{ $rupee($pendingClaimAmount) }}{{ $pendingClaimAmount < $claimAmount ? ' (partial)' : '' }}</span>
                                                        @if ($canApproveClaims)
                                                            <button type="button"
                                                                class="btn btn-sm btn-primary inc-claim-review"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#inc-claim-review-modal"
                                                                data-id="{{ $claim['id'] }}"
                                                                data-name="{{ $person['name'] }}"
                                                                data-title="{{ $row['title'] ?? '' }}"
                                                                data-amount="{{ $rupee($pendingClaimAmount) }}"
                                                                data-amount-raw="{{ $pendingClaimAmount }}"
                                                                data-full-amount="{{ $rupee($claimAmount) }}"
                                                                data-note="{{ $pendingClaimNote }}"
                                                                data-cutoff="{{ $iso }}">
                                                                Review
                                                            </button>
                                                        @endif
                                                    @elseif ($canRequest && ! empty($row['id']) && $claimAmount > 0)
                                                        @if (! empty($row['claim_denial_reason']))
                                                            <span class="inc-request-badge" title="{{ $row['claim_denial_reason'] }}">Denied</span>
                                                        @endif
                                                        <button type="button"
                                                            class="btn btn-sm btn-success inc-extend-btn inc-claim-open"
                                                            title="Send a claim to president@5core.com"
                                                            data-id="{{ $row['id'] }}"
                                                            data-name="{{ $person['name'] }}"
                                                            data-title="{{ $row['title'] ?? '' }}"
                                                            data-amount="{{ $rupee($claimAmount) }}"
                                                            data-amount-raw="{{ $claimAmount }}"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#inc-claim-modal">Claim</button>
                                                    @endif
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td>Total</td>
                                    <td class="inc-amt">{{ $rupee($personTotal) }}</td>
                                    <td colspan="{{ $showActions ? 4 : 3 }}"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
                </div>
            </section>
            </div>
            </div>
        @endforeach
    </div>
    <p class="text-muted small d-none mt-3 mb-0" id="inc-search-empty">No matching people.</p>
    <p class="text-muted small mt-3 mb-0">Incentives are managed by president@5core.com and software5@5core.com. Days Left counts from today (California time, {{ \App\Support\TaskBusinessTime::incentiveToday()->format('j M Y') }}) to the cutoff date.</p>

    <div class="modal fade" id="inc-history-modal" tabindex="-1" aria-labelledby="inc-history-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="inc-history-title">Incentive history</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="inc-history-body"></div>
            </div>
        </div>
    </div>

    <div class="modal fade inc-nx" id="inc-extend-modal" tabindex="-1" aria-labelledby="inc-extend-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="{{ route('incentives.extend') }}" class="modal-content inc-nx-sheet" data-kind="extend">
                @csrf
                <input type="hidden" name="id" id="inc-extend-id">
                <div class="inc-nx-head">
                    <div>
                        <div class="inc-nx-kicker">Incentive</div>
                        <h5 id="inc-extend-title">Make a request</h5>
                    </div>
                    <button type="button" class="inc-nx-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="inc-nx-body">
                    <p class="inc-nx-who" id="inc-extend-summary"></p>
                    <div class="inc-nx-choices" role="radiogroup" aria-label="Request type">
                        <label class="inc-nx-choice is-extend">
                            <input type="radio" name="request_type" value="extend" checked>
                            <span class="inc-nx-ico"><i class="ri-calendar-event-line"></i></span>
                            <span><strong>Extend date</strong><small>Ask for a later cutoff</small></span>
                        </label>
                        <label class="inc-nx-choice is-help">
                            <input type="radio" name="request_type" value="help">
                            <span class="inc-nx-ico"><i class="ri-lifebuoy-line"></i></span>
                            <span><strong>Need Help</strong><small>Help to achieve it</small></span>
                        </label>
                        <label class="inc-nx-choice is-end">
                            <input type="radio" name="request_type" value="end">
                            <span class="inc-nx-ico"><i class="ri-close-circle-line"></i></span>
                            <span><strong>Request to End</strong><small>Ask to close it</small></span>
                        </label>
                    </div>
                    <p class="inc-nx-note" id="inc-option-note">Extend date asks for a later cutoff. Add a reason if you want.</p>
                    <div class="inc-nx-field" id="inc-extend-date-wrap">
                        <label for="inc-extend-date">New cutoff date</label>
                        <input type="date" name="additional_condition" id="inc-extend-date" min="{{ $businessToday }}">
                    </div>
                    <div class="inc-nx-field">
                        <label for="inc-extend-reason">Reason</label>
                        <textarea name="reason" id="inc-extend-reason" maxlength="1000" placeholder="Why does this cutoff need more time?"></textarea>
                    </div>
                </div>
                <div class="inc-nx-foot">
                    <button type="button" class="inc-nx-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="inc-nx-submit" id="inc-extend-submit">Make request</button>
                </div>
            </form>
        </div>
    </div>

    @if (! $canApproveClaims)
    <div class="modal fade inc-nx" id="inc-new-modal" tabindex="-1" aria-labelledby="inc-new-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="{{ route('incentives.request.new') }}" class="modal-content inc-nx-sheet" data-kind="approve">
                @csrf
                <div class="inc-nx-head">
                    <div>
                        <div class="inc-nx-kicker">Incentive</div>
                        <h5 id="inc-new-title">Request new incentive</h5>
                    </div>
                    <button type="button" class="inc-nx-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="inc-nx-body">
                    <p class="inc-nx-note">This request is sent to president@5core.com.</p>
                    <div class="inc-nx-field">
                        <label for="inc-new-title-field">Target / what you will achieve</label>
                        <input type="text" name="new_title" id="inc-new-title-field" maxlength="200" required value="{{ old('new_title') }}" placeholder="e.g. Reduce dispatch errors below 1%">
                    </div>
                    <div class="inc-nx-field">
                        <label for="inc-new-amount-field">Incentive amount you expect (optional)</label>
                        <div class="inc-nx-money">
                            <span>₹</span>
                            <input type="number" name="new_amount" id="inc-new-amount-field" min="0" step="any" placeholder="0" value="{{ old('new_amount') }}">
                        </div>
                    </div>
                    <div class="inc-nx-field">
                        <label for="inc-new-cutoff-field">Cutoff date you need (optional)</label>
                        <input type="date" name="new_cutoff" id="inc-new-cutoff-field" min="{{ $businessToday }}" value="{{ old('new_cutoff') }}">
                    </div>
                    <div class="inc-nx-field">
                        <label for="inc-new-reason-field">Details (optional)</label>
                        <textarea name="new_reason" id="inc-new-reason-field" maxlength="2000" placeholder="Explain how you will achieve it and why it deserves an incentive">{{ old('new_reason') }}</textarea>
                    </div>
                </div>
                <div class="inc-nx-foot">
                    <button type="button" class="inc-nx-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="inc-nx-submit">Send request</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <div class="modal fade inc-nx" id="inc-claim-modal" tabindex="-1" aria-labelledby="inc-claim-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="{{ route('incentives.claim') }}" class="modal-content inc-nx-sheet" id="inc-claim-form" data-kind="approve">
                @csrf
                <input type="hidden" name="id" id="inc-claim-id">
                <div class="inc-nx-head">
                    <div>
                        <div class="inc-nx-kicker">Incentive</div>
                        <h5 id="inc-claim-title">Claim incentive</h5>
                    </div>
                    <button type="button" class="inc-nx-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="inc-nx-body">
                    <div class="inc-nx-hero">
                        <div class="inc-nx-avatar" id="inc-claim-avatar">?</div>
                        <div class="inc-nx-hero-text">
                            <div class="inc-nx-hero-name" id="inc-claim-name">Incentive</div>
                            <div class="inc-nx-hero-target" id="inc-claim-target"></div>
                        </div>
                        <div class="inc-nx-hero-amt" id="inc-claim-full-amt" title="Full incentive amount"></div>
                    </div>
                    <div class="inc-nx-choices" role="radiogroup" aria-label="Claim type">
                        <label class="inc-nx-choice is-extend">
                            <input type="radio" name="claim_type" value="full" checked>
                            <span class="inc-nx-ico"><i class="ri-hand-coin-line"></i></span>
                            <span><strong>Claim full</strong><small>The whole incentive</small></span>
                        </label>
                        <label class="inc-nx-choice is-help">
                            <input type="radio" name="claim_type" value="partial">
                            <span class="inc-nx-ico"><i class="ri-pie-chart-2-line"></i></span>
                            <span><strong>Claim amount</strong><small>Enter a part of it</small></span>
                        </label>
                    </div>
                    <div class="inc-nx-field d-none" id="inc-claim-amount-field-wrap">
                        <label for="inc-claim-amount-field">Amount to claim</label>
                        <div class="inc-nx-money">
                            <span>₹</span>
                            <input type="number" name="claim_amount" id="inc-claim-amount-field" min="0.01" step="any" placeholder="0" value="{{ old('claim_amount') }}">
                        </div>
                        <p class="inc-nx-hint" id="inc-claim-amount-hint">Cannot be more than the full incentive.</p>
                    </div>
                    <div class="inc-nx-field">
                        <label for="inc-claim-note-field">Notes (optional)</label>
                        <textarea name="claim_note" id="inc-claim-note-field" maxlength="1000" placeholder="Add a note for president@5core.com (e.g. what was achieved, proof, why this amount)"></textarea>
                    </div>
                </div>
                <div class="inc-nx-foot">
                    <button type="button" class="inc-nx-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="inc-nx-submit" id="inc-claim-submit">Send claim</button>
                </div>
            </form>
        </div>
    </div>

    @if ($canApproveClaims)
        <div class="modal fade inc-nx" id="inc-claim-review-modal" tabindex="-1" aria-labelledby="inc-claim-review-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="post" action="{{ route('incentives.extend.review') }}" class="modal-content inc-nx-sheet" id="inc-claim-review-form" data-kind="approve">
                    @csrf
                    <input type="hidden" name="id" id="inc-claim-review-id">
                    <div class="inc-nx-head">
                        <div>
                            <div class="inc-nx-kicker">Claim</div>
                            <h5 id="inc-claim-review-title">Review claim</h5>
                        </div>
                        <button type="button" class="inc-nx-close" data-bs-dismiss="modal" aria-label="Close">&times;</button>
                    </div>
                    <div class="inc-nx-body">
                        <div class="inc-nx-hero">
                            <div class="inc-nx-avatar" id="inc-claim-review-avatar">?</div>
                            <div class="inc-nx-hero-text">
                                <div class="inc-nx-hero-name" id="inc-claim-review-name">Incentive claim</div>
                                <div class="inc-nx-hero-target" id="inc-claim-review-target"></div>
                            </div>
                            <div class="inc-nx-hero-amt" id="inc-claim-review-claimed" title="Claimed amount"></div>
                        </div>
                        <div class="inc-claim-note-box d-none" id="inc-claim-review-user-note"><small>Note from requester</small><span id="inc-claim-review-user-note-text"></span></div>
                        <div class="inc-nx-choices" role="radiogroup" aria-label="Decision">
                            <label class="inc-nx-choice is-extend">
                                <input type="radio" name="decision" value="approve" checked>
                                <span class="inc-nx-ico"><i class="ri-check-line"></i></span>
                                <span><strong>Approve</strong><small>Add to salary incentive</small></span>
                            </label>
                            <label class="inc-nx-choice is-end">
                                <input type="radio" name="decision" value="deny">
                                <span class="inc-nx-ico"><i class="ri-close-line"></i></span>
                                <span><strong>Deny</strong><small>Send a reason back</small></span>
                            </label>
                        </div>
                        <div class="inc-nx-field" id="inc-claim-amount-wrap">
                            <label for="inc-claim-amount">Approve amount</label>
                            <div class="inc-nx-money">
                                <span>₹</span>
                                <input type="number" name="approve_amount" id="inc-claim-amount" min="0.01" step="any" placeholder="0">
                            </div>
                            <p class="inc-nx-hint" id="inc-claim-review-hint">Editable. Defaults to the claimed amount.</p>
                        </div>
                        <p class="inc-nx-note" id="inc-claim-review-note">Approve adds this amount to the Incentive column on the salary page.</p>
                        <div class="inc-nx-field d-none" id="inc-claim-deny-wrap">
                            <label for="inc-claim-review-note-input">Reason for denial</label>
                            <textarea name="review_note" id="inc-claim-review-note-input" maxlength="1000" placeholder="Why is this claim denied?"></textarea>
                        </div>
                        <label class="inc-retry-check d-none" id="inc-claim-retry-wrap">
                            <input type="checkbox" name="retry_cutoff" id="inc-claim-retry" value="1">
                            <span>Retry with a new cutoff date</span>
                        </label>
                        <div class="inc-nx-field d-none" id="inc-claim-retry-date-wrap">
                            <label for="inc-claim-retry-date">New cutoff date</label>
                            <input type="date" name="retry_cutoff_date" id="inc-claim-retry-date" min="{{ $businessToday }}">
                        </div>
                    </div>
                    <div class="inc-nx-foot">
                        <button type="button" class="inc-nx-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="inc-nx-submit" id="inc-claim-review-submit">Approve and add to incentive</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($canEdit)
        <template id="inc-row-template">
            <tr class="inc-row">
                <td class="inc-sel-col"></td>
                <td>
                    <input type="text" class="form-control form-control-sm" data-name="title" maxlength="200" placeholder="Target">
                </td>
                <td>
                    <input type="number" class="form-control form-control-sm inc-amount" data-name="amount" min="0" step="1" placeholder="₹">
                </td>
                <td>
                    <textarea class="form-control form-control-sm" data-name="body" rows="2" maxlength="5000" placeholder="Condition"></textarea>
                </td>
                <td>
                    @php $newCutoff = \Carbon\Carbon::parse($defaultCutoff)->endOfMonth()->toDateString(); @endphp
                    <input type="month" class="form-control form-control-sm inc-month" value="{{ substr($newCutoff, 0, 7) }}" title="Pick the month; the cutoff date is set automatically to the last day of it">
                    <input type="hidden" class="inc-cutoff" data-name="additional_condition" value="{{ $newCutoff }}">
                    <div class="small text-muted inc-cutoff-label">Cutoff: {{ $cutoffLabel($newCutoff) }}</div>
                    <div class="form-check mt-1">
                        <input type="hidden" data-name="is_active" value="0">
                        <input class="form-check-input inc-active" type="checkbox" data-name="is_active" value="1" checked>
                        <label class="form-check-label small">Active</label>
                    </div>
                    <div class="form-check mt-1" title="Tick when the target is achieved. The user gets a congratulations message in chat asking them to claim it.">
                        <input type="hidden" data-name="is_achieved" value="0">
                        <input class="form-check-input inc-achieved" type="checkbox" data-name="is_achieved" value="1">
                        <label class="form-check-label small">Achieved</label>
                    </div>
                </td>
                <td class="inc-days">—</td>
                <td class="inc-edit-col">
                    <button type="button" class="btn btn-sm btn-outline-danger inc-remove" aria-label="Remove row">&times;</button>
                </td>
            </tr>
        </template>
    @endif
@endsection

@section('script')
@if ($errors->has('new_title') || $errors->has('new_amount') || $errors->has('new_cutoff') || $errors->has('new_reason'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('inc-new-modal');
    if (el && window.bootstrap) { new bootstrap.Modal(el).show(); }
});
</script>
@endif
<script>
// Month-by-month incentive history (every row incl. inactive / paid / closed / deleted).
(function () {
    var URL_HISTORY = @json(route('incentives.history'));
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function rupee(n) { return '₹' + (Number(n) || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 }); }

    function render(data) {
        if (!data.success) return '<div class="alert alert-danger mb-0">' + esc(data.message || 'Could not load history.') + '</div>';
        var months = data.months || [];
        if (!months.length) return '<p class="text-muted mb-0">No incentive history yet.</p>';
        var html = '<div class="mb-3 small text-muted">Total paid so far: <b>' + rupee(data.totals && data.totals.paid) + '</b>'
            + (data.log_ready ? '' : ' · <span class="text-warning">Detailed change log starts after the next <code>php artisan migrate</code>.</span>') + '</div>';
        months.forEach(function (m, i) {
            html += '<details class="inc-hist-month"' + (i === 0 ? ' open' : '') + '><summary><span>' + esc(m.label) + '</span>'
                + '<span class="text-muted fw-normal small">' + m.count + (m.count === 1 ? ' incentive' : ' incentives') + '</span>'
                + '<span class="inc-hist-sum">'
                + '<span class="inc-hist-pill">Set ' + rupee(m.set_amount) + '</span>'
                + (m.paid_amount > 0 ? '<span class="inc-hist-pill is-paid">Paid ' + rupee(m.paid_amount) + '</span>' : '')
                + (m.missed_amount > 0 ? '<span class="inc-hist-pill is-miss">Closed unpaid ' + rupee(m.missed_amount) + '</span>' : '')
                + (m.accepted > 0 ? '<span class="inc-hist-pill is-paid">' + m.accepted + ' accepted</span>' : '')
                + (m.rejected > 0 ? '<span class="inc-hist-pill is-miss">' + m.rejected + ' rejected</span>' : '')
                + '</span></summary>';
            (m.items || []).forEach(function (it) {
                html += '<div class="inc-hist-item"><div class="inc-hist-row">'
                    + '<b>' + esc(it.title || '—') + '</b>'
                    + '<span>' + (it.amount === null ? '—' : rupee(it.amount)) + '</span>'
                    + '<span class="text-muted small">Cutoff ' + esc(it.cutoff_label) + '</span>'
                    + '<span class="inc-hist-status s-' + esc(it.status_key) + '">' + esc(it.status) + '</span>'
                    + (it.claim ? '<span class="inc-hist-status s-' + (it.claim.outcome_key === 'accepted' ? 'paid' : (it.claim.outcome_key === 'rejected' ? 'cutoff' : 'achieved')) + '" title="' + esc(it.claim.on) + '">Claim ' + esc(it.claim.outcome.toLowerCase())
                        + (it.claim.outcome_key === 'pending' && it.claim.waiting_days !== null ? ' · waiting ' + it.claim.waiting_days + ' days' : '')
                        + (it.claim.by ? ' · by ' + esc(it.claim.by) : '') + '</span>' : '')
                    + (it.paid_amount ? '<span class="text-success small fw-bold">Paid ' + rupee(it.paid_amount) + '</span>' : '')
                    + '</div>';
                if ((it.requests || []).length) {
                    html += '<ul class="inc-hist-events">';
                    it.requests.forEach(function (r) {
                        html += '<li><span class="inc-hist-status s-' + (r.outcome_key === 'accepted' ? 'paid' : (r.outcome_key === 'rejected' ? 'cutoff' : 'achieved')) + '">' + esc(r.outcome) + '</span> '
                            + '<b>' + esc(r.type_label) + '</b> requested ' + esc(r.requested_on)
                            + (r.requested_cutoff ? ' (new cutoff ' + esc(r.requested_cutoff) + ')' : '')
                            + (r.reviewed_on ? ' · ' + esc(r.outcome.toLowerCase()) + ' ' + esc(r.reviewed_on) + (r.reviewed_by ? ' by ' + esc(r.reviewed_by) : '') : ' · waiting for review')
                            + (r.reason ? ' — reason: ' + esc(r.reason) : '')
                            + (r.note ? ' — note: ' + esc(r.note) : '') + '</li>';
                    });
                    html += '</ul>';
                }
                if ((it.events || []).length) {
                    html += '<ul class="inc-hist-events">';
                    it.events.forEach(function (e) {
                        html += '<li><b>' + esc(e.label) + '</b> · ' + esc(e.at) + (e.by ? ' · ' + esc(e.by) : '') + (e.detail ? ' — ' + esc(e.detail) : '') + '</li>';
                    });
                    html += '</ul>';
                } else if (it.created_at) {
                    html += '<ul class="inc-hist-events"><li>Added ' + esc(it.created_at) + (it.updated_at ? ' · last updated ' + esc(it.updated_at) : '') + '</li></ul>';
                }
                html += '</div>';
            });
            html += '</details>';
        });
        return html;
    }

    document.querySelectorAll('.inc-hist-open').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
            ev.stopPropagation(); // do not also open the person's card behind it
            var uid = btn.getAttribute('data-user-id');
            var name = btn.getAttribute('data-user-name') || '';
            var modalEl = document.getElementById('inc-history-modal');
            var body = document.getElementById('inc-history-body');
            document.getElementById('inc-history-title').textContent = 'Incentive history' + (name ? ' · ' + name : '');
            body.innerHTML = '<p class="text-muted mb-0">Loading…</p>';
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
            fetch(URL_HISTORY + '?user_id=' + encodeURIComponent(uid), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { body.innerHTML = render(d); })
                .catch(function () { body.innerHTML = '<div class="alert alert-danger mb-0">Could not load history.</div>'; });
        });
        btn.addEventListener('keydown', function (ev) { ev.stopPropagation(); });
    });
})();
</script>
<script>
(function () {
    var businessToday = @json($businessToday);

    function daysLeft(iso) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(iso || '') || !/^\d{4}-\d{2}-\d{2}$/.test(businessToday)) return null;
        var start = Date.parse(businessToday + 'T00:00:00');
        var end = Date.parse(iso + 'T00:00:00');
        if (isNaN(start) || isNaN(end)) return null;
        return Math.round((end - start) / 86400000);
    }
    function daysLeftText(days) {
        if (days === null) return '—';
        if (days < 0) {
            var n = Math.abs(days);
            return n + (n === 1 ? ' day over' : ' days over');
        }
        if (days === 0) return 'Today';
        if (days === 1) return '1 day';
        return days + ' days';
    }
    function paintDays(cell, iso) {
        if (!cell) return;
        var days = daysLeft(iso);
        var text = daysLeftText(days);
        if (days !== null && days > 1) {
            cell.innerHTML = '<span class="inc-countdown"></span>';
            cell.querySelector('.inc-countdown').textContent = text;
        } else {
            cell.textContent = text;
        }
        cell.classList.toggle('inc-cutoff-hot', days !== null && days <= 1);
    }
    function rupee(n) {
        return '₹' + Math.round(n || 0).toLocaleString('en-IN');
    }

    var search = document.getElementById('inc-search');
    var cards = document.querySelectorAll('.inc-sum-row');
    var empty = document.getElementById('inc-search-empty');
    var count = document.getElementById('inc-search-count');
    function applySearch() {
        if (!search) return;
        var q = (search.value || '').trim().toLowerCase();
        var shown = 0;
        cards.forEach(function (card) {
            var hay = (card.getAttribute('data-search') || '').toLowerCase();
            var on = !q || hay.indexOf(q) !== -1;
            card.classList.toggle('d-none', !on);
            if (on) shown++;
        });
        if (count) count.textContent = q ? ('Showing ' + shown + ' of ' + cards.length) : '';
        if (empty) empty.classList.toggle('d-none', shown !== 0);
    }
    if (search) search.addEventListener('input', applySearch);

    // Summary rows open that user's modal (Enter/Space also work for keyboard users).
    document.querySelectorAll('.inc-sum-row').forEach(function (row) {
        row.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); row.click(); }
        });
    });

    // Open the user's modal after a redirect (#inc-user-ID) or while editing.
    function openUserModal(id) {
        var el = document.getElementById('inc-modal-' + id);
        if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
    }
    var hashMatch = /^#inc-user-(\d+)$/.exec(window.location.hash || '');
    var autoModal = document.querySelector('.inc-um[data-auto="1"]');
    window.addEventListener('load', function () {
        if (autoModal && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(autoModal).show();
        } else if (hashMatch) {
            openUserModal(hashMatch[1]);
        }
    });

    // Extend / claim popups replace the user modal; bring it back when they are dismissed.
    var returnTo = null;
    ['inc-extend-modal', 'inc-claim-modal', 'inc-claim-review-modal'].forEach(function (mid) {
        var m = document.getElementById(mid);
        if (!m) return;
        m.addEventListener('show.bs.modal', function (e) {
            var trigger = e.relatedTarget;
            var host = trigger && trigger.closest ? trigger.closest('.inc-um') : null;
            if (host) returnTo = host;
        });
        m.addEventListener('hidden.bs.modal', function () {
            if (returnTo && window.bootstrap) {
                var el = returnTo;
                returnTo = null;
                bootstrap.Modal.getOrCreateInstance(el).show();
            }
        });
    });

    var extendModal = document.getElementById('inc-extend-modal');
    if (extendModal) {
        extendModal.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            if (!btn) return;
            var id = btn.getAttribute('data-id') || '';
            var name = btn.getAttribute('data-name') || '';
            var title = btn.getAttribute('data-title') || '';
            var cutoff = btn.getAttribute('data-cutoff') || '';
            applyDirectly = btn.getAttribute('data-direct') === '1';
            var idInput = document.getElementById('inc-extend-id');
            var dateInput = document.getElementById('inc-extend-date');
            var reasonInput = document.getElementById('inc-extend-reason');
            var summary = document.getElementById('inc-extend-summary');
            if (idInput) idInput.value = id;
            if (dateInput) {
                dateInput.value = cutoff && cutoff >= businessToday ? cutoff : businessToday;
                dateInput.min = businessToday;
            }
            if (reasonInput) reasonInput.value = '';
            if (summary) {
                summary.textContent = [name, title].filter(Boolean).join(' · ') || 'Incentive request';
            }
            var extendChoice = extendModal.querySelector('input[name="request_type"][value="extend"]');
            if (extendChoice) extendChoice.checked = true;
            syncRequestOption(extendModal);
        });
    }
    // true only when the viewer can approve this incentive themselves (not their own request)
    var applyDirectly = false;
    function syncRequestOption(modal) {
        if (!modal) return;
        var picked = modal.querySelector('input[name="request_type"]:checked');
        var type = picked ? picked.value : 'extend';
        var dateWrap = modal.querySelector('[id$="extend-date-wrap"], #inc-extend-date-wrap');
        var dateInput = modal.querySelector('#inc-extend-date');
        var reason = modal.querySelector('#inc-extend-reason');
        var note = modal.querySelector('#inc-option-note');
        var submit = modal.querySelector('#inc-extend-submit');
        var showDate = type === 'extend';
        if (dateWrap) dateWrap.classList.toggle('d-none', !showDate);
        if (dateInput) dateInput.required = showDate;
        if (reason) {
            reason.required = type !== 'extend';
            reason.placeholder = type === 'help'
                ? 'What help do you need to achieve this incentive?'
                : (type === 'end' ? 'Why should this incentive end?' : 'Why does this cutoff need more time?');
        }
        if (note) {
            note.textContent = type === 'help'
                ? 'Need Help asks president@5core.com or software5@5core.com for help to achieve this incentive.'
                : (type === 'end'
                    ? 'Request to End asks them to close this incentive.'
                    : 'Extend date asks for a later cutoff. Add a reason if you want.');
        }
        var sheet = modal.querySelector('.inc-nx-sheet');
        if (sheet) sheet.setAttribute('data-kind', type);
        if (submit) {
            submit.textContent = 'Make request';
        }
        if (note && applyDirectly && type !== 'help') {
            note.textContent += ' You can approve incentives yourself, so this is applied right away.';
        }
    }
    if (extendModal) {
        extendModal.addEventListener('change', function (e) {
            if (e.target && e.target.name === 'request_type') syncRequestOption(extendModal);
        });
    }
    var claimModal = document.getElementById('inc-claim-modal');
    var claimFullRaw = 0;
    function syncClaimForm() {
        if (!claimModal) return;
        var picked = claimModal.querySelector('input[name="claim_type"]:checked');
        var partial = !!picked && picked.value === 'partial';
        var wrap = document.getElementById('inc-claim-amount-field-wrap');
        var input = document.getElementById('inc-claim-amount-field');
        var submit = document.getElementById('inc-claim-submit');
        if (wrap) wrap.classList.toggle('d-none', !partial);
        if (input) {
            input.disabled = !partial;
            input.required = partial;
            input.max = claimFullRaw > 0 ? String(claimFullRaw) : '';
        }
        if (submit) submit.textContent = partial ? 'Send partial claim' : 'Send full claim';
    }
    if (claimModal) {
        claimModal.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            if (!btn) return;
            var personName = btn.getAttribute('data-name') || '';
            claimFullRaw = parseFloat(btn.getAttribute('data-amount-raw') || '0') || 0;
            document.getElementById('inc-claim-id').value = btn.getAttribute('data-id') || '';
            document.getElementById('inc-claim-name').textContent = personName || 'Incentive';
            document.getElementById('inc-claim-target').textContent = btn.getAttribute('data-title') || '';
            document.getElementById('inc-claim-full-amt').textContent = btn.getAttribute('data-amount') || '';
            document.getElementById('inc-claim-avatar').textContent = (personName.trim().charAt(0) || '?').toUpperCase();
            document.getElementById('inc-claim-note-field').value = '';
            document.getElementById('inc-claim-amount-field').value = '';
            var hint = document.getElementById('inc-claim-amount-hint');
            if (hint) hint.textContent = 'Cannot be more than the full incentive (' + (btn.getAttribute('data-amount') || '') + ').';
            var full = claimModal.querySelector('input[name="claim_type"][value="full"]');
            if (full) full.checked = true;
            syncClaimForm();
        });
        claimModal.addEventListener('change', function (e) {
            if (e.target && e.target.name === 'claim_type') {
                syncClaimForm();
                var input = document.getElementById('inc-claim-amount-field');
                if (e.target.value === 'partial' && input) input.focus();
            }
        });
    }

    var claimReview = document.getElementById('inc-claim-review-modal');
    function syncClaimReview() {
        if (!claimReview) return;
        var decision = claimReview.querySelector('input[name="decision"]:checked');
        var deny = decision && decision.value === 'deny';
        var denyWrap = document.getElementById('inc-claim-deny-wrap');
        var note = document.getElementById('inc-claim-review-note-input');
        var retryWrap = document.getElementById('inc-claim-retry-wrap');
        var retry = document.getElementById('inc-claim-retry');
        var dateWrap = document.getElementById('inc-claim-retry-date-wrap');
        var dateInput = document.getElementById('inc-claim-retry-date');
        var help = document.getElementById('inc-claim-review-note');
        var submit = document.getElementById('inc-claim-review-submit');
        var sheet = document.getElementById('inc-claim-review-form');
        var amountWrap = document.getElementById('inc-claim-amount-wrap');
        var amountInput = document.getElementById('inc-claim-amount');
        if (amountWrap) amountWrap.classList.toggle('d-none', !!deny);
        if (amountInput) {
            amountInput.disabled = !!deny;
            amountInput.required = !deny;
        }
        if (denyWrap) denyWrap.classList.toggle('d-none', !deny);
        if (retryWrap) retryWrap.classList.toggle('d-none', !deny);
        if (note) note.required = !!deny;
        if (!deny && retry) retry.checked = false;
        var showDate = !!deny && !!(retry && retry.checked);
        if (dateWrap) dateWrap.classList.toggle('d-none', !showDate);
        if (dateInput) dateInput.required = showDate;
        if (help) {
            help.textContent = deny
                ? 'Deny sends your reason back. Tick retry to give a new cutoff date.'
                : 'Approve adds this amount to the Incentive column on the salary page.';
        }
        if (sheet) sheet.setAttribute('data-kind', deny ? 'end' : 'approve');
        if (submit) submit.textContent = deny ? 'Deny claim' : 'Approve and add to incentive';
    }
    if (claimReview) {
        claimReview.addEventListener('show.bs.modal', function (e) {
            var btn = e.relatedTarget;
            if (!btn) return;
            var idInput = document.getElementById('inc-claim-review-id');
            var heroName = document.getElementById('inc-claim-review-name');
            var heroTarget = document.getElementById('inc-claim-review-target');
            var heroAmt = document.getElementById('inc-claim-review-claimed');
            var heroAvatar = document.getElementById('inc-claim-review-avatar');
            var note = document.getElementById('inc-claim-review-note-input');
            var retry = document.getElementById('inc-claim-retry');
            var dateInput = document.getElementById('inc-claim-retry-date');
            var approve = claimReview.querySelector('input[name="decision"][value="approve"]');
            if (idInput) idInput.value = btn.getAttribute('data-id') || '';
            var personName = btn.getAttribute('data-name') || '';
            if (heroName) heroName.textContent = personName || 'Incentive claim';
            if (heroTarget) heroTarget.textContent = btn.getAttribute('data-title') || '';
            if (heroAmt) heroAmt.textContent = btn.getAttribute('data-amount') || '';
            if (heroAvatar) heroAvatar.textContent = (personName.trim().charAt(0) || '?').toUpperCase();
            if (note) note.value = '';
            var amountField = document.getElementById('inc-claim-amount');
            if (amountField) amountField.value = btn.getAttribute('data-amount-raw') || '';
            var userNote = (btn.getAttribute('data-note') || '').trim();
            var userNoteBox = document.getElementById('inc-claim-review-user-note');
            var userNoteText = document.getElementById('inc-claim-review-user-note-text');
            if (userNoteText) userNoteText.textContent = userNote;
            if (userNoteBox) userNoteBox.classList.toggle('d-none', userNote === '');
            var reviewHint = document.getElementById('inc-claim-review-hint');
            var fullAmt = btn.getAttribute('data-full-amount') || '';
            if (reviewHint) {
                reviewHint.textContent = fullAmt && fullAmt !== (btn.getAttribute('data-amount') || '')
                    ? 'Partial claim (full incentive is ' + fullAmt + '). Editable.'
                    : 'Editable. Defaults to the claimed amount.';
            }
            if (retry) retry.checked = false;
            if (dateInput) {
                var cutoff = btn.getAttribute('data-cutoff') || '';
                dateInput.value = cutoff && cutoff >= businessToday ? cutoff : businessToday;
                dateInput.min = businessToday;
            }
            if (approve) approve.checked = true;
            syncClaimReview();
        });
        claimReview.addEventListener('change', function (e) {
            if (!e.target) return;
            if (e.target.name === 'decision' || e.target.id === 'inc-claim-retry') syncClaimReview();
        });
    }

    document.querySelectorAll('.inc-deny-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm('Deny this extend request?')) e.preventDefault();
        });
    });
    document.querySelectorAll('.inc-delete-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm('Delete this incentive? This cannot be undone.')) e.preventDefault();
        });
    });

    document.querySelectorAll('.inc-transfer').forEach(function (tform) {
        var card = tform.closest('.inc-person');
        if (!card) return;
        var countEl = tform.querySelector('.inc-transfer-n');
        var btn = tform.querySelector('.inc-transfer-btn');
        var toSel = tform.querySelector('.inc-transfer-to');
        var all = card.querySelector('.inc-select-all');
        function boxes() { return card.querySelectorAll('.inc-select'); }
        function sync() {
            var list = boxes();
            var n = 0;
            list.forEach(function (b) { if (b.checked) n++; });
            if (countEl) countEl.textContent = String(n);
            if (btn) btn.disabled = n === 0;
            if (all) {
                all.checked = list.length > 0 && n === list.length;
                all.indeterminate = n > 0 && n < list.length;
            }
        }
        card.addEventListener('change', function (e) {
            if (e.target.classList.contains('inc-select')) sync();
            if (e.target.classList.contains('inc-select-all')) {
                boxes().forEach(function (b) { b.checked = e.target.checked; });
                sync();
            }
        });
        tform.addEventListener('submit', function (e) {
            var n = parseInt(countEl ? countEl.textContent : '0', 10) || 0;
            var who = toSel && toSel.selectedIndex > 0 ? toSel.options[toSel.selectedIndex].text : '';
            var fresh = tform.querySelector('[name="fresh"]');
            var msg = 'Transfer ' + n + ' incentive' + (n === 1 ? '' : 's') + ' from ' + (tform.getAttribute('data-from') || 'this user') + ' to ' + who + '?'
                + (fresh && fresh.checked ? '\n\nThey will start new: achieved/claimed status and request history reset, cutoff set to the end of next month.' : '');
            if (!n || !window.confirm(msg)) e.preventDefault();
        });
        sync();
    });

    document.querySelectorAll('.inc-form').forEach(function (form) {
        var rows = form.querySelector('.inc-rows');
        var template = document.getElementById('inc-row-template');
        var nextIdx = 0;
        rows.querySelectorAll('.inc-row').forEach(function (row) {
            var n = parseInt(row.getAttribute('data-idx'), 10);
            if (!isNaN(n) && n >= nextIdx) nextIdx = n + 1;
        });
        function refreshTotal() {
            var sum = 0;
            rows.querySelectorAll('.inc-row').forEach(function (row) {
                var active = row.querySelector('.inc-active');
                if (active && !active.checked) {
                    row.classList.add('is-inactive');
                    return;
                }
                row.classList.remove('is-inactive');
                var amount = row.querySelector('.inc-amount');
                var n = amount && amount.value !== '' ? parseFloat(amount.value) : 0;
                if (!isNaN(n)) sum += n;
            });
            var label = rupee(sum);
            var cell = form.querySelector('.inc-edit-total');
            var pill = form.closest('.inc-person') && form.closest('.inc-person').querySelector('.inc-person-total');
            if (cell) cell.textContent = label;
            if (pill) pill.textContent = label;
        }
        function nameRow(row, idx) {
            row.querySelectorAll('[data-name]').forEach(function (input) {
                input.name = 'items[' + idx + '][' + input.getAttribute('data-name') + ']';
            });
            var box = row.querySelector('.inc-active');
            var label = row.querySelector('.form-check-label');
            var id = 'inc-active-new-' + idx;
            if (box) box.id = id;
            if (label) label.setAttribute('for', id);
        }
        form.querySelector('.inc-add-row').addEventListener('click', function () {
            if (rows.querySelectorAll('.inc-row').length >= 25) return;
            var node = template.content.firstElementChild.cloneNode(true);
            node.setAttribute('data-idx', String(nextIdx));
            nameRow(node, nextIdx++);
            rows.appendChild(node);
            var cutoff = node.querySelector('.inc-cutoff');
            paintDays(node.querySelector('.inc-days'), cutoff ? cutoff.value : '');
            var title = node.querySelector('[data-name="title"]');
            if (title) title.focus();
            refreshTotal();
        });
        rows.addEventListener('click', function (e) {
            var editBtn = e.target.closest('.inc-row-edit');
            if (editBtn) {
                var lockedRow = editBtn.closest('.inc-row');
                if (lockedRow) {
                    lockedRow.querySelectorAll('input, textarea').forEach(function (el) { el.disabled = false; });
                    lockedRow.classList.remove('is-locked');
                    lockedRow.classList.add('is-editing');
                    var t = lockedRow.querySelector('[name$="[title]"]');
                    if (t) { t.required = true; t.focus(); }
                }
                editBtn.disabled = true;
                editBtn.classList.add('is-on');
                editBtn.title = 'Editing this row';
                refreshTotal();
                return;
            }
            var btn = e.target.closest('.inc-remove');
            if (!btn) return;
            var row = btn.closest('.inc-row');
            if (row) row.remove();
            refreshTotal();
        });
        var monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        function applyMonth(monthInput) {
            var m = /^(\d{4})-(\d{2})$/.exec(monthInput.value || '');
            var row = monthInput.closest('tr');
            if (!m || !row) return;
            var y = parseInt(m[1], 10), mo = parseInt(m[2], 10);
            var lastDay = new Date(y, mo, 0).getDate();
            var iso = m[1] + '-' + m[2] + '-' + String(lastDay).padStart(2, '0');
            var hidden = row.querySelector('.inc-cutoff');
            if (hidden) hidden.value = iso;
            var label = row.querySelector('.inc-cutoff-label');
            if (label) label.textContent = 'Cutoff: ' + lastDay + ' ' + monthNames[mo - 1] + ' ' + y;
            paintDays(row.querySelector('.inc-days'), iso);
        }
        rows.addEventListener('input', function (e) {
            if (e.target.classList.contains('inc-month')) applyMonth(e.target);
            if (e.target.classList.contains('inc-amount')) refreshTotal();
            if (e.target.classList.contains('inc-cutoff')) {
                paintDays(e.target.closest('tr').querySelector('.inc-days'), e.target.value);
            }
        });
        rows.addEventListener('change', function (e) {
            if (e.target.classList.contains('inc-month')) applyMonth(e.target);
            if (e.target.classList.contains('inc-active') || e.target.classList.contains('inc-amount')) refreshTotal();
            if (e.target.classList.contains('inc-cutoff')) {
                paintDays(e.target.closest('tr').querySelector('.inc-days'), e.target.value);
            }
        });
    });
})();
</script>
@endsection
