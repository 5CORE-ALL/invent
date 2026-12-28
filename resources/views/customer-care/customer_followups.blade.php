@extends('layouts.vertical', ['title' => 'Follow Up CC', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        /*
         * IMPORTANT: do NOT set `overflow-x: auto` (or any other non-visible
         * overflow) on this wrapper. Doing so turns it into a CSS *scroll
         * container*, which then becomes the containing block for the sticky
         * <th> cells inside the table. The result is that `top: 70px` on the
         * sticky header resolves against the top of this wrapper instead of
         * the viewport — the blue header row visually "floats" in the middle
         * of the table (just below the first data row) rather than docking
         * under the topbar. The page-level horizontal scrollbar handles any
         * overflow naturally for the rare cases where the table doesn't fit
         * the viewport, and `.followup-table-shell { min-width: 980px }`
         * still keeps the layout readable on narrow screens.
         */
        .followup-table-outer {
            overflow-x: visible;
        }

        .followup-table-shell {
            min-width: 980px;
        }

        /*
         * Table grows to its natural height; the page (window) is the scroll port.
         * Earlier this was a fixed-height scroll box with `max-height: min(70vh, …)`,
         * but that left a big blank gap below the card whenever the result set was
         * short (the .content-page min-height keeps the page tall regardless).
         * The header below still uses `position: sticky` — sticky resolves against
         * the nearest scrolling ancestor, which is now <html>, so column headers stay
         * visible while you scroll the page; `top` is set to the topbar height so the
         * sticky header docks just below the (also-sticky) topbar instead of sliding
         * underneath it.
         */
        .followup-table-scroll {
            border: 1px solid #dee2e6;
        }

        .followup-table-scroll table {
            table-layout: fixed;
            width: 100%;
            min-width: 980px;
            margin-bottom: 0;
            --followup-table-fs: calc(1rem - 1pt);
            font-size: var(--followup-table-fs);
            line-height: 1.5;
        }

        .followup-table-scroll table.table thead tr {
            background: #2c6ed5;
        }

        .followup-table-scroll table.table thead th.followup-sku-col,
        .followup-table-scroll table.table tbody td.followup-sku-col {
            font-size: calc(var(--followup-table-fs) - 1pt);
        }

        .followup-table-scroll table.table thead th {
            position: sticky;
            top: var(--ct-topbar-height, 70px);
            z-index: 6;
            background: #2c6ed5 !important;
            color: #fff !important;
            font-weight: 600;
            font-size: var(--followup-table-fs);
            line-height: 1.45;
            padding: 12px 10px;
            border: 1px solid #1a56b7;
            vertical-align: middle;
            text-align: center !important;
            white-space: nowrap;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .followup-table-scroll table.table thead th.followup-sortable {
            cursor: pointer;
            user-select: none;
        }

        .followup-table-scroll table.table thead th.followup-sortable:hover {
            background: #245fbd !important;
        }

        .followup-sort-icon {
            display: inline-block;
            margin-left: 4px;
            font-size: 0.75em;
            opacity: 0.55;
        }

        th.followup-sort-asc .followup-sort-icon,
        th.followup-sort-desc .followup-sort-icon {
            opacity: 1;
        }

        .followup-notes-cell {
            white-space: pre-wrap;
            word-break: break-word;
            vertical-align: top;
            text-align: center;
            font-size: var(--followup-table-fs);
            line-height: 1.5;
        }

        .followup-table-scroll table.table tbody td {
            padding: 10px;
            vertical-align: top;
            word-break: break-word;
            text-align: center !important;
            font-size: var(--followup-table-fs);
            line-height: 1.5;
        }

        .followup-status-dot {
            display: inline-block;
            width: 0.65rem;
            height: 0.65rem;
            border-radius: 50%;
            vertical-align: middle;
            box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.06);
        }

        .followup-inline-status-trigger {
            cursor: pointer;
            line-height: 1;
        }

        .followup-inline-status-trigger:focus {
            outline: 2px solid rgba(44, 110, 213, 0.45);
            outline-offset: 2px;
        }

        .followup-table-scroll table.table tbody td.followup-status-cell {
            padding: 8px 4px;
            vertical-align: middle;
        }

        .followup-inline-status-select {
            min-width: 6.5rem;
            max-width: 100%;
        }

        .followup-table-scroll table.table tbody td.followup-dt-cell,
        .followup-table-scroll table.table tbody td.followup-readonly-date {
            padding: 6px 8px;
            vertical-align: middle;
        }

        .followup-resolved-by {
            display: block;
            margin-top: 1px;
            font-size: 0.68rem;
            line-height: 1.2;
            color: #6c757d;
            font-weight: 500;
        }

        .followup-table-scroll table.table .followup-inline-dt {
            font-size: var(--followup-table-fs);
            line-height: 1.4;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            box-sizing: border-box;
        }

        .followup-table-scroll table.table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        tr.followup-row-overdue { background-color: rgba(220, 53, 69, 0.12) !important; }
        tr.followup-row-overdue:hover { background-color: rgba(220, 53, 69, 0.2) !important; }
        .stat-card { border-radius: 0.5rem; border: 1px solid #e9ecef; }

        .followup-table-scroll table.table thead th.followup-link-col,
        .followup-table-scroll table.table tbody td.followup-ref-link-cell {
            width: 3.25rem;
            min-width: 3.25rem;
            max-width: 4rem;
            padding-left: 6px;
            padding-right: 6px;
            vertical-align: middle;
        }

        .followup-ref-link-cell a {
            font-size: 1.15rem;
            color: #2c6ed5;
        }

        .followup-table-scroll table.table thead th.followup-actions-col,
        .followup-table-scroll table.table tbody td.followup-actions-col {
            width: 11rem;
            min-width: 11rem;
            max-width: 11rem;
            box-sizing: border-box;
            vertical-align: middle;
        }

        .followup-actions-col .followup-actions-btns {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.25rem;
            flex-wrap: nowrap;
        }

        .followup-table-scroll table.table thead th.followup-sl-col,
        .followup-table-scroll table.table tbody td.followup-sl-col {
            width: 3.25rem;
            min-width: 2.75rem;
            max-width: 3.5rem;
            padding-left: 4px;
            padding-right: 4px;
            vertical-align: middle;
            font-weight: 600;
            color: #495057;
        }

        .followup-table-scroll table.table tbody td.order-num-cell {
            word-break: normal;
            overflow: visible;
            text-align: center !important;
        }

        .followup-table-scroll table.table tbody td.followup-customer-cell {
            white-space: normal;
            line-height: 1.35;
        }

        .order-num-wrap {
            position: relative;
            display: inline-block;
            vertical-align: middle;
            max-width: 100%;
        }

        .order-num-cell {
            white-space: nowrap;
        }

        .order-num-flyout {
            position: absolute;
            left: 50%;
            top: calc(100% + 6px);
            transform: translateX(-50%);
            z-index: 20;
            min-width: max(100%, 10rem);
            max-width: min(42ch, 90vw);
            padding: 6px 10px;
            font-size: 0.8125rem;
            line-height: 1.35;
            text-align: left;
            color: #212529;
            background: #fff;
            border: 1px solid #ced4da;
            border-radius: 0.35rem;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
            white-space: normal;
            word-break: break-all;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.15s ease, visibility 0.15s ease;
        }

        .order-num-wrap:hover .order-num-flyout {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .copy-order-btn {
            color: #0d6efd;
            font-size: 0.8rem;
            line-height: 1;
            padding: 0 2px;
            border: none;
            background: none;
            cursor: pointer;
            vertical-align: middle;
            transition: color 0.15s;
        }

        .copy-order-btn:hover {
            color: #0a58ca;
        }

        .copy-order-btn.copied {
            color: #198754;
        }

        /*
         * Toolbar: one typographic scale, light surfaces + dark text, label row then control row
         * so every block lines up on the same baseline (do not reintroduce colored badges/buttons here).
         */
        .followup-toolbar.card {
            background: #fff;
            border-color: #dee2e6 !important;
        }

        .followup-toolbar-row {
            display: flex;
            flex-wrap: nowrap;
            align-items: flex-end;
            gap: 0.5rem;
        }

        @media (min-width: 768px) {
            .followup-toolbar-row {
                gap: 0.75rem;
            }
        }

        .followup-toolbar-item {
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
        }

        .followup-toolbar-label {
            font-size: 0.6875rem;
            line-height: 1.15;
            min-height: 1.05rem;
            margin-bottom: 0.2rem;
            color: #5c636a;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            white-space: nowrap;
        }

        .followup-toolbar-value,
        .followup-toolbar .form-control,
        .followup-toolbar .form-select {
            font-size: 0.875rem;
            line-height: 1.25;
            color: #212529;
        }

        .followup-toolbar .stat-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 2.75rem;
            min-height: 2.125rem;
            padding: 0.2rem 0.55rem;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            font-weight: 600;
        }

        .followup-toolbar .form-control,
        .followup-toolbar .form-select {
            min-height: 2.125rem;
            background: #f8f9fa;
            border-color: #ced4da;
        }

        .followup-toolbar .btn-toolbar-add {
            min-height: 2.125rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #212529;
            background: #f8f9fa;
            border: 1px solid #ced4da;
        }

        .followup-toolbar .btn-toolbar-add:hover {
            color: #212529;
            background: #e9ecef;
            border-color: #adb5bd;
        }

        /*
         * Executive column: shows the *original* assignee (the user who
         * created the ticket); the full edit history is exposed only via
         * the hover tooltip. The dotted underline + cursor:help signals
         * that there's more info on hover, similar to native abbr UX.
         */
        .followup-executive-cell .followup-executive-name {
            cursor: help;
            border-bottom: 1px dotted #6c757d;
            padding-bottom: 1px;
        }
        .followup-executive-cell .followup-executive-history-icon {
            margin-left: 0.25rem;
            color: #6c757d;
            font-size: 0.85em;
            vertical-align: middle;
        }
        /* Bootstrap tooltip override for the history popup: left-align rows
           and give it a bit more breathing room than the default. */
        .tooltip.followup-executive-tooltip .tooltip-inner {
            text-align: left;
            max-width: 320px;
            padding: 8px 10px;
            font-size: 0.78rem;
            line-height: 1.4;
        }
        .tooltip.followup-executive-tooltip .followup-executive-history-title {
            font-weight: 600;
            margin-bottom: 4px;
            display: block;
        }
        .tooltip.followup-executive-tooltip .followup-executive-history-row {
            display: block;
        }
        .tooltip.followup-executive-tooltip .followup-executive-history-row + .followup-executive-history-row {
            margin-top: 2px;
        }
        .tooltip.followup-executive-tooltip .followup-executive-history-action {
            text-transform: capitalize;
            font-weight: 600;
        }
        .tooltip.followup-executive-tooltip .followup-executive-history-when {
            color: #cfd4da;
            font-size: 0.72rem;
        }

        @include('customer-care.partials.dispatch-nextgen-modal', ['ngPart' => 'css', 'ngScope' => '#followupModal.ai-ng'])
        #followupModal.ai-ng .modal-dialog { width: calc(100% - 2rem); max-width: 1100px !important; }
        #followupModal.ai-ng .ai-ng-grid { align-items: stretch; }
        #followupModal.ai-ng .invalid-feedback:empty { display: none !important; }
        #followupModal.ai-ng .invalid-feedback { font-size: 11px; }
        #followupModal.ai-ng .form-control.is-invalid,
        #followupModal.ai-ng .form-select.is-invalid { border-color: #dc3545; }
        #followupModal.ai-ng #formAlert { border-radius: 10px; font-size: 13px; padding: 8px 12px; margin-bottom: 8px; }
        #followupModal.ai-ng .fu-image-empty {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px;
            min-height: 112px; margin-bottom: 0; border: 1.5px dashed #cbd5e1; border-radius: 12px;
            background: #f8fafc; color: #64748b; font-size: 12px; font-weight: 600; cursor: pointer;
        }
        #followupModal.ai-ng .fu-image-empty i { font-size: 26px; color: #db2777; line-height: 1; }
        #followupModal.ai-ng .fu-image-empty small { font-size: 11px; font-weight: 400; color: #94a3b8; }
        #followupModal.ai-ng .fu-image-empty:hover { border-color: #2563eb; background: #eef4ff; }
        #followupModal.ai-ng #followup_image_preview_wrap:not(.d-none) + .fu-image-empty { display: none; }
        @media (max-width: 991.98px) { #followupModal.ai-ng .fu-image-empty { display: none; } }
        #followupModal.ai-ng #followup_image_preview_wrap > div { border-color: #e5eaf3 !important; border-radius: 12px !important; background: #f8fafc !important; }
        #followupModal.ai-ng #followup_image_preview_wrap .btn { border-radius: 999px; font-size: 12px; font-weight: 600; padding: 2px 12px; }
        #followupModal.ai-ng #followup_image_preview_open { border: 1px solid #c7d7fe; background: #eef4ff; color: #1d4ed8; }
        #followupModal.ai-ng #followup_image_preview_open:hover { background: #2563eb; border-color: #2563eb; color: #fff; }
        #followupModal.ai-ng #followup_image_remove_btn { border: 1px solid #fecdd3; background: #fff1f2; color: #e11d48; }
        #followupModal.ai-ng #followup_image_remove_btn:hover { background: #e11d48; border-color: #e11d48; color: #fff; }
    </style>
@endsection

@section('content')
    {{--
        Channel integration: channel_master (active), same as /all-marketplace-master.
        // TODO: Fetch channels via API endpoint
        Dummy fallback when empty: Amz, Flipkart, Shopify, Website, WhatsApp (id 0 — stored as null in DB).

        // TODO: Replace static data with API integration (table loaded via AJAX from followups/data).
    --}}

    <div class="container-fluid">
        {{-- Title, stats, TAT, search, status, Add — one horizontal strip (scrolls on small screens) --}}
        <div class="card mb-3 shadow-sm followup-toolbar border">
            <div class="card-body py-2 px-2 px-md-3">
                <div class="followup-toolbar-row overflow-x-auto pb-1">
                    <div class="followup-toolbar-item flex-shrink-0">
                        <div class="followup-toolbar-label" aria-hidden="true">&nbsp;</div>
                        <div class="followup-toolbar-value fw-semibold text-nowrap">Follow Up CC</div>
                    </div>
                    <div class="followup-toolbar-item flex-shrink-0">
                        <div class="followup-toolbar-label">Pending</div>
                        <div class="followup-toolbar-value stat-chip text-nowrap" id="statPending">—</div>
                    </div>
                    <div class="followup-toolbar-item flex-shrink-0">
                        <div class="followup-toolbar-label">Escalations</div>
                        <div class="followup-toolbar-value stat-chip text-nowrap" id="statEscalations">—</div>
                    </div>
                    <div class="followup-toolbar-item flex-shrink-0"
                        title="Average time from ticket created to Resolved. New resolves use exact time; older Resolved rows may use backfilled times."
                        id="tatBadge">
                        <div class="followup-toolbar-label">TAT</div>
                        <div class="followup-toolbar-value stat-chip text-nowrap"><span id="tatValue">—</span></div>
                    </div>
                    <div class="followup-toolbar-item flex-grow-1 flex-shrink-1" style="min-width: 11rem;">
                        <label class="followup-toolbar-label mb-0 d-block" for="filterSearch">Search</label>
                        <input type="text" class="form-control" id="filterSearch"
                            placeholder="Order ID, SKU, channel, customer, issue…"
                            autocomplete="off">
                    </div>
                    <div class="d-none" aria-hidden="true">
                        <select class="form-select" id="filterChannel" tabindex="-1">
                            <option value="">All</option>
                            @foreach ($channels as $ch)
                                @if ($ch->id)
                                    <option value="{{ $ch->id }}">{{ $ch->name }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="followup-toolbar-item flex-shrink-0" style="min-width: 9rem;">
                        <label class="followup-toolbar-label mb-0 d-block" for="filterStatus">Status</label>
                        <select class="form-select" id="filterStatus">
                            <option value="all" selected>All</option>
                            <option value="Pending">Pending</option>
                            <option value="Resolved">Resolved</option>
                            <option value="Escalated">Escalated</option>
                        </select>
                    </div>
                    <div class="followup-toolbar-item flex-shrink-0 ms-md-auto">
                        <div class="followup-toolbar-label" aria-hidden="true">&nbsp;</div>
                        <button type="button" class="btn btn-toolbar-add text-nowrap px-3" id="btnAddFollowup"
                            data-bs-toggle="modal" data-bs-target="#followupModal">
                            <i class="mdi mdi-plus me-1"></i> Add Followup
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="followup-table-outer">
                <div class="followup-table-shell">
                    <div class="followup-table-scroll">
                        <table class="table table-hover mb-0 align-middle">
                            <colgroup>
                                <col style="width:3.2%"><col style="width:5%"><col style="width:7.2%"><col
                                    style="width:25%"><col style="width:7.5%"><col style="width:8.8%"><col
                                    style="width:4.5%"><col
                                    style="width:7%"><col style="width:7%"><col style="width:7%"><col style="width:7%"><col
                                    style="width:3.5%"><col
                                    style="width:11rem">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col" class="followup-sl-col followup-sortable" data-sort-key="id" title="Sort">SL NO</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="order_id" title="Sort">Ord</th>
                                    <th scope="col" class="followup-sku-col followup-sortable" data-sort-key="sku" title="Sort">SKU</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="notes" title="Sort">Follow up issue</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="channel_name" title="Sort">Channel</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="customer_name" title="Sort">Customer</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="status" title="Sort">Status</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="followup_sort" title="Sort">Date</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="next_followup_at" title="Sort">Next</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="resolved_sort" title="Sort">Resolved Date</th>
                                    <th scope="col" class="followup-sortable" data-sort-key="executive" title="Sort">Executive</th>
                                    <th scope="col" class="followup-link-col followup-sortable" data-sort-key="reference_link" title="Sort">Link</th>
                                    <th scope="col" class="followup-actions-col">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="followupTableBody">
                                <tr>
                                    <td colspan="13" class="text-center py-4 text-muted">Loading…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Add / Edit modal --}}
    <div class="modal fade ai-ng" id="followupModal" tabindex="-1" aria-labelledby="followupModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header ai-ng-header">
                    <span class="ai-ng-icon"><i class="mdi mdi-clipboard-text-clock-outline"></i></span>
                    <h5 class="modal-title" id="followupModalLabel">Add Followup</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="formAlert" class="alert alert-danger d-none" role="alert"></div>
                    @include('customer-care.partials.followup-modal-form')
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="btnSaveFollowup">Save</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('script')
    <script>
        (function() {
            {{-- Relative URLs so AJAX hits the same host/port as the page (APP_URL often mismatches artisan serve / XAMPP). --}}
            const dataUrl = @json(route('customer.care.followups.data', [], false));
            const storeUrl = @json(route('customer.care.followups.store', [], false));
            const followupBase = @json(route('customer.care.followups', [], false));
            const skuSearchUrl = @json(route('customer.care.followups.skus', [], false));
            const canDeleteFollowups = @json($canDeleteFollowups ?? false);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            function escapeHtml(s) {
                if (s == null) return '';
                const d = document.createElement('div');
                d.textContent = s;
                return d.innerHTML;
            }

            function escapeAttr(s) {
                return String(s ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/"/g, '&quot;')
                    .replace(/</g, '&lt;');
            }

            /** Customer column: max 15 characters per line; longer text wraps with &lt;br&gt;. */
            function customerNameCellHtml(raw) {
                const trimmed = raw == null ? '' : String(raw).trim();
                if (trimmed === '') {
                    return '<td class="followup-customer-cell text-muted">—</td>';
                }
                const lines = [];
                for (let i = 0; i < trimmed.length; i += 15) {
                    lines.push(escapeHtml(trimmed.slice(i, i + 15)));
                }
                return '<td class="followup-customer-cell">' + lines.join('<br>') + '</td>';
            }

            function notesCellHtml(raw) {
                if (raw == null || String(raw).trim() === '') {
                    return '<td class="followup-notes-cell text-muted">—</td>';
                }
                const t = String(raw);
                return '<td class="followup-notes-cell">' + escapeHtml(t) + '</td>';
            }

            /** Ord: clipboard (like all-issues) + hover flyout so the column width stays fixed. */
            function orderIdCellHtml(row) {
                const raw = row.order_id;
                const trimmed = raw == null ? '' : String(raw).trim();
                const missing = trimmed === '' || trimmed === '—';
                if (missing) {
                    return '<td class="order-num-cell text-muted">—</td>';
                }
                return '<td class="order-num-cell">' +
                    '<div class="order-num-wrap">' +
                    '<button type="button" class="copy-order-btn" data-copy="' + escapeAttr(trimmed) +
                    '" title="' + escapeAttr(trimmed) + '"><i class="bi bi-clipboard"></i></button>' +
                    '<span class="order-num-flyout">' + escapeHtml(trimmed) + '</span></div></td>';
            }

            /** Scheduled date/time text only (non-editable in grid; edit via modal). */
            function followupDateDisplayCellHtml(row) {
                const raw = row.followup_display;
                const t = raw != null && String(raw).trim() !== '' ? String(raw) : '—';
                return '<td class="followup-readonly-date">' + escapeHtml(t) + '</td>';
            }

            /** Resolved/closing date column. Shows when it was marked done, and who did it. */
            function resolvedDateCellHtml(row) {
                const raw = row.resolved_display;
                if (row.status !== 'Resolved' || raw == null || String(raw).trim() === '') {
                    return '<td class="followup-readonly-date text-muted">—</td>';
                }
                const by = row.resolved_by != null ? String(row.resolved_by).trim() : '';
                const title = by !== ''
                    ? ('Marked done by ' + by + ' on ' + raw)
                    : ('Closed on ' + raw);
                const byHtml = by !== ''
                    ? '<span class="followup-resolved-by">by ' + escapeHtml(by) + '</span>'
                    : '';
                return '<td class="followup-readonly-date text-success" title="' + escapeAttr(title) +
                    '"><i class="bi bi-check2-circle"></i> ' + escapeHtml(raw) + byHtml + '</td>';
            }

            function nextFollowupAtCellHtml(row) {
                const v = escapeAttr(row.next_followup_at || '');
                return '<td class="followup-dt-cell">' +
                    '<input type="datetime-local" class="form-control form-control-sm followup-inline-dt" ' +
                    'step="60" autocomplete="off" data-id="' + row.id +
                    '" data-field="next_followup_at" value="' + v + '" title="Next follow-up date & time">' +
                    '</td>';
            }

            /** Reference URL + attachment thumbnail. Both icons open in new tabs. */
            function referenceLinkCellHtml(row) {
                const raw = row.reference_link;
                const trimmed = raw != null ? String(raw).trim() : '';
                const imageUrl = row && row.image_url ? String(row.image_url).trim() : '';

                let html = '';
                if (trimmed) {
                    const safe = escapeAttr(trimmed);
                    html += '<a href="' + safe + '" target="_blank" rel="noopener noreferrer" title="Open reference link">' +
                        '<i class="bi bi-link-45deg" aria-hidden="true"></i>' +
                        '<span class="visually-hidden">Open link</span>' +
                        '</a>';
                }
                if (imageUrl) {
                    const safeImg = escapeAttr(imageUrl);
                    html += (html ? '<span class="ms-1"></span>' : '') +
                        '<a href="' + safeImg + '" target="_blank" rel="noopener noreferrer" ' +
                        'class="followup-image-thumb-link" title="Open attached image">' +
                        '<img src="' + safeImg + '" alt="Attachment" ' +
                        'style="width:24px;height:24px;object-fit:cover;border-radius:4px;border:1px solid #dee2e6;vertical-align:middle;">' +
                        '</a>';
                }

                if (!html) {
                    return '<td class="followup-ref-link-cell text-muted">--</td>';
                }
                return '<td class="followup-ref-link-cell">' + html + '</td>';
            }

            let skuSearchTimer = null;

            async function refreshSkuDatalist(query) {
                const dl = document.getElementById('followup_sku_datalist');
                if (!dl) return;
                const q = (query || '').trim();
                if (q.length < 1) {
                    dl.innerHTML = '';
                    return;
                }
                try {
                    const res = await fetch(skuSearchUrl + '?q=' + encodeURIComponent(q), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const j = await res.json();
                    const list = j.skus || [];
                    dl.innerHTML = list.map(s => {
                        const sku = s.sku != null ? String(s.sku) : '';
                        const parent = s.parent != null ? String(s.parent) : '';
                        const label = parent ? (parent + ' · ' + sku) : sku;
                        return '<option value="' + escapeAttr(sku) + '" label="' + escapeAttr(label) +
                            '"></option>';
                    }).join('');
                } catch (err) {
                    dl.innerHTML = '';
                }
            }

            function bindSkuProductMasterAutocomplete() {
                const inp = document.getElementById('sku');
                if (!inp || inp.dataset.pmSkuBound === '1') return;
                inp.dataset.pmSkuBound = '1';
                inp.addEventListener('input', () => {
                    clearTimeout(skuSearchTimer);
                    skuSearchTimer = setTimeout(() => refreshSkuDatalist(inp.value), 220);
                });
                inp.addEventListener('focus', () => {
                    clearTimeout(skuSearchTimer);
                    refreshSkuDatalist(inp.value);
                });
            }

            bindSkuProductMasterAutocomplete();

            function statusDotHtml(status) {
                const s = status == null ? '' : String(status);
                let color = '#6c757d';
                let label = s || '—';
                if (s === 'Pending') color = '#dc3545';
                else if (s === 'Escalated') color = '#6f42c1';
                else if (s === 'Resolved') color = '#198754';
                return '<span class="followup-status-dot" style="background-color:' + color +
                    '" title="' + escapeAttr(label) + '" role="img" aria-label="' + escapeAttr('Status: ' + label) +
                    '"></span>';
            }

            function statusCellHtml(row) {
                const id = row.id;
                const st = row.status == null ? '' : String(row.status);
                const dot = statusDotHtml(st);
                return '<td class="followup-status-cell text-center">' +
                    '<button type="button" class="btn btn-link p-0 align-middle text-decoration-none followup-inline-status-trigger" ' +
                    'data-id="' + escapeAttr(String(id)) + '" data-status="' + escapeAttr(st) +
                    '" title="Change status" aria-label="Change status">' + dot + '</button></td>';
            }

            /**
             * Executive cell.
             *
             * Shows the *original* executive — the name snapshot taken when
             * the ticket was created (`row.executive`, sourced from
             * `original_executive` on the server). This name is stable: it
             * does not flip to whoever edited the ticket later. The full
             * edit history is exposed via the hover tooltip.
             *
             * The tooltip is HTML so we can format the rows; we therefore
             * have to escape every untrusted string ourselves. Action
             * labels are friendly copy ("Created", "Edited", "Marked done");
             * unknown actions fall through unchanged.
             */
            function executiveActionLabel(entry) {
                const action = String(entry?.action || '').toLowerCase();
                const status = entry?.status != null ? String(entry.status).trim() : '';
                if (entry?.marked_done || action === 'resolved') {
                    return 'Marked done';
                }
                switch (action) {
                    case 'created':        return 'Created';
                    case 'updated':        return 'Edited';
                    case 'status_changed': return status !== '' ? ('Marked ' + status) : 'Status changed';
                    default:               return action || '';
                }
            }

            function executiveCellHtml(row) {
                const name = row && row.executive != null && String(row.executive).trim() !== ''
                    ? String(row.executive)
                    : '—';
                const history = Array.isArray(row?.executive_history) ? row.executive_history : [];

                if (!history.length) {
                    return '<td class="followup-executive-cell">' + escapeHtml(name) + '</td>';
                }

                const rows = history.map(function (h) {
                    const who   = escapeHtml(h?.name || '');
                    const what  = escapeHtml(executiveActionLabel(h));
                    const when  = h?.at_label ? escapeHtml(h.at_label) : '';
                    return '<span class="followup-executive-history-row">' +
                        '<span class="followup-executive-history-action">' + (what || 'Edit') + '</span>' +
                        ' by ' + (who || '<em>unknown</em>') +
                        (when ? ' <span class="followup-executive-history-when">' + when + '</span>' : '') +
                        '</span>';
                }).join('');

                const tooltipHtml = '<span class="followup-executive-history-title">History</span>' + rows;
                const titleAttr = escapeAttr(tooltipHtml);

                return '<td class="followup-executive-cell">' +
                    '<span class="followup-executive-name" ' +
                    'data-bs-toggle="tooltip" data-bs-html="true" ' +
                    'data-bs-custom-class="followup-executive-tooltip" ' +
                    'data-bs-placement="left" ' +
                    'title="' + titleAttr + '">' +
                    escapeHtml(name) +
                    '</span>' +
                    '<i class="mdi mdi-history followup-executive-history-icon" aria-hidden="true"></i>' +
                    '</td>';
            }

            function buildQuery() {
                const p = new URLSearchParams();
                const s = document.getElementById('filterSearch').value.trim();
                if (s) p.set('search', s);
                const ch = document.getElementById('filterChannel').value;
                if (ch) p.set('channel_id', ch);
                p.set('status', document.getElementById('filterStatus').value);
                return p.toString();
            }

            /**
             * Tear down tooltips owned by the followup table before we wipe the tbody.
             *
             * Two problems this fixes:
             *
             *  1. Re-rendering the tbody destroys the trigger elements, but any tooltip
             *     popup currently shown is appended to <body> by Bootstrap. With the
             *     trigger gone, the mouseleave that would hide+remove the popup never
             *     fires, so the .tooltip element stays in <body> at an absolute
             *     position. document.body grows to enclose it, which is exactly the
             *     "huge blank scrollable space below the page" symptom users see right
             *     after picking a status (either the toolbar filter or the inline dot).
             *
             *  2. The previous code called `new bootstrap.Tooltip(el)` on every
             *     [data-bs-toggle="tooltip"] on the page on every refresh, stacking
             *     duplicate instances on the topbar / sidebar nodes that aren't even
             *     ours. Now we only touch nodes inside the followup table.
             */
            function teardownFollowupTooltips() {
                const tbody = document.getElementById('followupTableBody');
                if (tbody) {
                    tbody.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
                        const inst = bootstrap.Tooltip.getInstance(el);
                        if (inst) inst.dispose();
                    });
                }
                // Sweep orphan tooltip popups: only remove ones whose trigger
                // (the element referencing them via aria-describedby) no longer
                // exists. Topbar / sidebar tooltips are kept intact.
                document.querySelectorAll('body > .tooltip').forEach(node => {
                    const id = node.getAttribute('id');
                    if (!id) { node.remove(); return; }
                    const trigger = document.querySelector('[aria-describedby="' + id + '"]');
                    if (!trigger) node.remove();
                });
            }

            async function loadTable() {
                const tbody = document.getElementById('followupTableBody');
                teardownFollowupTooltips();
                try {
                    const res = await fetch(dataUrl + '?' + buildQuery(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const json = await res.json();
                    if (!json.data) throw new Error('Invalid response');

                    document.getElementById('statPending').textContent = json.stats?.pending ?? '—';
                    document.getElementById('statEscalations').textContent = json.stats?.escalations ?? '—';
                    const tatEl = document.getElementById('tatValue');
                    if (tatEl) tatEl.textContent = json.stats?.tat_avg_label ?? '—';

                    followupRows = json.data;
                    renderFollowupRows();
                } catch (e) {
                    tbody.innerHTML =
                        '<tr><td colspan="13" class="text-center text-danger py-4">Failed to load data.</td></tr>';
                }
            }

            let followupRows = [];
            let followupSort = { key: null, dir: 'asc' };

            function followupSortValue(row, key) {
                const v = row[key];
                if (v === null || v === undefined) return '';
                const s = String(v).trim();
                return s === '—' ? '' : s;
            }

            function sortedFollowupRows() {
                if (!followupSort.key) return followupRows;
                const key = followupSort.key;
                const mul = followupSort.dir === 'desc' ? -1 : 1;
                return followupRows.slice().sort((a, b) => {
                    const av = followupSortValue(a, key);
                    const bv = followupSortValue(b, key);
                    if (av === '' && bv === '') return 0;
                    if (av === '') return 1;
                    if (bv === '') return -1;
                    return av.localeCompare(bv, undefined, { numeric: true, sensitivity: 'base' }) * mul;
                });
            }

            function updateFollowupSortHeaders() {
                document.querySelectorAll('th.followup-sortable').forEach(th => {
                    const active = th.dataset.sortKey === followupSort.key;
                    th.classList.toggle('followup-sort-asc', active && followupSort.dir === 'asc');
                    th.classList.toggle('followup-sort-desc', active && followupSort.dir === 'desc');
                    let icon = th.querySelector('.followup-sort-icon');
                    if (!icon) {
                        icon = document.createElement('span');
                        icon.className = 'followup-sort-icon';
                        th.appendChild(icon);
                    }
                    icon.textContent = active ? (followupSort.dir === 'asc' ? '▲' : '▼') : '⇅';
                });
            }

            document.querySelectorAll('th.followup-sortable').forEach(th => {
                th.addEventListener('click', () => {
                    const key = th.dataset.sortKey;
                    if (followupSort.key !== key) {
                        followupSort = { key, dir: 'asc' };
                    } else if (followupSort.dir === 'asc') {
                        followupSort.dir = 'desc';
                    } else {
                        followupSort = { key: null, dir: 'asc' };
                    }
                    updateFollowupSortHeaders();
                    teardownFollowupTooltips();
                    renderFollowupRows();
                });
            });
            updateFollowupSortHeaders();

            function renderFollowupRows() {
                const tbody = document.getElementById('followupTableBody');
                if (!followupRows.length) {
                    tbody.innerHTML =
                        '<tr><td colspan="13" class="text-center py-4 text-muted">No records match filters.</td></tr>';
                    return;
                }

                tbody.innerHTML = sortedFollowupRows().map((row, index) => {
                        const overdue = row.overdue ? ' followup-row-overdue' : '';
                        return '<tr class="' + overdue.trim() + '" data-id="' + row.id + '">' +
                            '<td class="followup-sl-col">' + (index + 1) + '</td>' +
                            orderIdCellHtml(row) +
                            '<td class="followup-sku-col">' + escapeHtml(row.sku) + '</td>' +
                            notesCellHtml(row.notes) +
                            '<td>' + escapeHtml(row.channel_name) + '</td>' +
                            customerNameCellHtml(row.customer_name) +
                            statusCellHtml(row) +
                            followupDateDisplayCellHtml(row) +
                            nextFollowupAtCellHtml(row) +
                            resolvedDateCellHtml(row) +
                            executiveCellHtml(row) +
                            referenceLinkCellHtml(row) +
                            '<td class="text-nowrap text-center followup-actions-col">' +
                            '<div class="followup-actions-btns">' +
                            '<button type="button" class="btn btn-sm btn-outline-primary btn-edit" data-id="' +
                            row.id +
                            '" data-bs-toggle="tooltip" title="Edit"><i class="mdi mdi-pencil"></i></button>' +
                            (canDeleteFollowups ?
                                '<button type="button" class="btn btn-sm btn-outline-danger btn-del" data-id="' +
                                row.id +
                                '" data-bs-toggle="tooltip" title="Delete"><i class="mdi mdi-delete"></i></button>' :
                                '') +
                            '</div></td></tr>';
                }).join('');

                tbody.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
                    if (!bootstrap.Tooltip.getInstance(el)) new bootstrap.Tooltip(el);
                });
            }

            function clearFormErrors() {
                document.querySelectorAll('[data-error-for]').forEach(el => {
                    el.textContent = '';
                    el.classList.remove('d-block');
                });
                document.querySelectorAll('#followupForm .is-invalid').forEach(el => el.classList.remove(
                    'is-invalid'));
                document.getElementById('formAlert').classList.add('d-none');
            }

            function showErrors(err) {
                clearFormErrors();
                const alert = document.getElementById('formAlert');
                if (err.message && typeof err.errors !== 'object') {
                    alert.textContent = err.message;
                    alert.classList.remove('d-none');
                    return;
                }
                if (err.errors) {
                    for (const [k, msgs] of Object.entries(err.errors)) {
                        const el = document.querySelector('[data-error-for="' + k + '"]');
                        const inp = document.getElementById(k) || document.querySelector('[name="' + k + '"]');
                        if (inp) inp.classList.add('is-invalid');
                        if (el) {
                            el.textContent = (msgs || []).join(' ');
                            el.classList.add('d-block');
                        }
                    }
                    alert.textContent = err.message || 'Please fix the highlighted fields.';
                    alert.classList.remove('d-none');
                }
            }

            // Hard upper bound, mirrors the server-side `max:1024` rule. 1 MB minus a small
            // margin so we reject *before* the multipart envelope pushes the request over.
            const FOLLOWUP_IMAGE_MAX_BYTES = 1024 * 1024;
            const FOLLOWUP_IMAGE_ACCEPT = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp', 'image/gif'];

            /**
             * Build a multipart payload from the modal form. We use FormData
             * (not JSON) so the optional image upload comes along for the ride.
             * `_method` is appended by the caller for edits because PHP can't
             * read PUT request bodies that contain files.
             */
            function buildFollowupFormData() {
                const form = document.getElementById('followupForm');
                const src = new FormData(form);

                const fd = new FormData();
                const fields = [
                    'ticket_id', 'order_id', 'sku', 'channel_master_id',
                    'customer_name', 'status', 'comments', 'reference_link',
                    'remove_image',
                ];
                fields.forEach(name => {
                    const v = src.get(name);
                    if (v !== null && v !== undefined) {
                        fd.append(name, v);
                    }
                });

                const fileInput = document.getElementById('followup_image');
                if (fileInput && fileInput.files && fileInput.files[0]) {
                    fd.append('image', fileInput.files[0]);
                }

                return fd;
            }

            function followupImageError(msg) {
                const el = document.querySelector('[data-error-for="image"]');
                if (!el) return;
                el.textContent = msg || '';
                el.classList.toggle('d-block', !!msg);
            }

            function setFollowupImagePreview({ src, label, meta, allowOpen }) {
                const wrap = document.getElementById('followup_image_preview_wrap');
                const img = document.getElementById('followup_image_preview');
                const open = document.getElementById('followup_image_preview_open');
                const lbl = document.getElementById('followup_image_preview_label');
                const m = document.getElementById('followup_image_preview_meta');
                if (!wrap || !img) return;

                if (!src) {
                    wrap.classList.add('d-none');
                    img.removeAttribute('src');
                    if (open) {
                        open.href = '#';
                        open.classList.add('d-none');
                    }
                    if (lbl) lbl.textContent = 'Selected image';
                    if (m) m.textContent = '';
                    return;
                }

                img.src = src;
                if (lbl) lbl.textContent = label || 'Selected image';
                if (m) m.textContent = meta || '';
                if (open) {
                    if (allowOpen) {
                        open.href = src;
                        open.classList.remove('d-none');
                    } else {
                        open.href = '#';
                        open.classList.add('d-none');
                    }
                }
                wrap.classList.remove('d-none');
            }

            function clearFollowupImageState({ keepFile = false } = {}) {
                const fileInput = document.getElementById('followup_image');
                if (fileInput && !keepFile) fileInput.value = '';
                const removeFlag = document.getElementById('followup_remove_image');
                if (removeFlag) removeFlag.value = '';
                followupImageError('');
                setFollowupImagePreview({ src: '' });
            }

            function formatBytes(bytes) {
                if (!bytes && bytes !== 0) return '';
                if (bytes < 1024) return bytes + ' B';
                if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
                return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
            }

            const followupImageInput = document.getElementById('followup_image');
            if (followupImageInput) {
                followupImageInput.addEventListener('change', () => {
                    followupImageError('');
                    const file = followupImageInput.files && followupImageInput.files[0];
                    if (!file) {
                        // Cleared via OS dialog: keep any existing-image preview visible only if
                        // an image was already attached on the server (preview src starts with /storage).
                        const img = document.getElementById('followup_image_preview');
                        if (!img || !img.src || img.src === window.location.href + '#' || img.src.startsWith('blob:')) {
                            setFollowupImagePreview({ src: '' });
                        }
                        return;
                    }

                    if (FOLLOWUP_IMAGE_ACCEPT.indexOf(file.type) === -1) {
                        followupImageError('Only JPG, PNG, WEBP or GIF images are allowed.');
                        followupImageInput.value = '';
                        setFollowupImagePreview({ src: '' });
                        return;
                    }
                    if (file.size > FOLLOWUP_IMAGE_MAX_BYTES) {
                        followupImageError('Image must be under 1 MB. Selected file is ' + formatBytes(file.size) + '.');
                        followupImageInput.value = '';
                        setFollowupImagePreview({ src: '' });
                        return;
                    }

                    // New selection overrides any "remove existing" intent.
                    const removeFlag = document.getElementById('followup_remove_image');
                    if (removeFlag) removeFlag.value = '';

                    const url = URL.createObjectURL(file);
                    setFollowupImagePreview({
                        src: url,
                        label: file.name,
                        meta: formatBytes(file.size) + ' · ' + (file.type || 'image'),
                        allowOpen: true,
                    });
                });
            }

            const followupImageRemoveBtn = document.getElementById('followup_image_remove_btn');
            if (followupImageRemoveBtn) {
                followupImageRemoveBtn.addEventListener('click', () => {
                    const fileInput = document.getElementById('followup_image');
                    if (fileInput) fileInput.value = '';
                    const removeFlag = document.getElementById('followup_remove_image');
                    if (removeFlag) removeFlag.value = '1';
                    followupImageError('');
                    setFollowupImagePreview({ src: '' });
                });
            }

            let followupSearchDebounce = null;
            const filterSearchInput = document.getElementById('filterSearch');
            if (filterSearchInput) {
                filterSearchInput.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        clearTimeout(followupSearchDebounce);
                        loadTable();
                    }
                });
                filterSearchInput.addEventListener('input', () => {
                    clearTimeout(followupSearchDebounce);
                    followupSearchDebounce = setTimeout(() => loadTable(), 320);
                });
            }

            document.getElementById('filterStatus').addEventListener('change', loadTable);

            document.getElementById('btnAddFollowup').addEventListener('click', () => {
                document.getElementById('followupModalLabel').textContent = 'Add Followup';
                document.getElementById('edit_id').value = '';
                document.getElementById('followupForm').reset();
                document.getElementById('ticket_id_display').value = '';
                document.getElementById('ticket_id').value = '';
                document.getElementById('ticket_id_hint').textContent =
                    'Generated automatically when you save (e.g. TKT-000001).';
                document.getElementById('ticket_id_hint').classList.remove('d-none');
                clearFollowupImageState();
                clearFormErrors();
            });

            document.getElementById('btnSaveFollowup').addEventListener('click', async () => {
                clearFormErrors();
                const form = document.getElementById('followupForm');
                if (!form.checkValidity()) {
                    form.reportValidity();
                    return;
                }

                // Re-check the image client-side; the input's `change` handler caught it
                // earlier but a paste-into-form or multiple selections can still slip
                // through. The server enforces `max:1024` (KB) regardless.
                const fileInput = document.getElementById('followup_image');
                if (fileInput && fileInput.files && fileInput.files[0]) {
                    const f = fileInput.files[0];
                    if (FOLLOWUP_IMAGE_ACCEPT.indexOf(f.type) === -1) {
                        followupImageError('Only JPG, PNG, WEBP or GIF images are allowed.');
                        return;
                    }
                    if (f.size > FOLLOWUP_IMAGE_MAX_BYTES) {
                        followupImageError('Image must be under 1 MB. Selected file is ' + formatBytes(f.size) + '.');
                        return;
                    }
                }

                const id = document.getElementById('edit_id').value;
                const fd = buildFollowupFormData();
                if (!id) {
                    fd.delete('ticket_id');
                } else {
                    // PHP can't parse multipart bodies on PUT; spoof the method.
                    fd.append('_method', 'PUT');
                }
                const url = id ? followupBase + '/' + id : storeUrl;
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                            // NOTE: do not set Content-Type — the browser sets the
                            // multipart boundary header for FormData automatically.
                        },
                        body: fd
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        showErrors({
                            message: data.message || 'Validation failed',
                            errors: data.errors || {}
                        });
                        return;
                    }
                    bootstrap.Modal.getInstance(document.getElementById('followupModal')).hide();
                    loadTable();
                } catch (e) {
                    document.getElementById('formAlert').textContent = 'Network error.';
                    document.getElementById('formAlert').classList.remove('d-none');
                }
            });

            document.getElementById('followupTableBody').addEventListener('change', async (e) => {
                const statusSel = e.target.closest('.followup-inline-status-select');
                if (statusSel && !statusSel.disabled) {
                    const id = statusSel.getAttribute('data-id');
                    if (!id) return;
                    statusSel.disabled = true;
                    try {
                        const res = await fetch(followupBase + '/' + id + '/inline-status', {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrf,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({ status: statusSel.value })
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            alert(data.message || (data.errors ? Object.values(data.errors).flat().join(' ') :
                                'Could not save status.'));
                        }
                        await loadTable();
                    } catch (err) {
                        alert('Network error while saving status.');
                        await loadTable();
                    }
                    return;
                }
                const inp = e.target.closest('.followup-inline-dt');
                if (!inp || inp.disabled) return;
                const id = inp.getAttribute('data-id');
                const field = inp.getAttribute('data-field');
                if (!id || field !== 'next_followup_at') return;
                const body = { next_followup_at: inp.value || null };
                inp.disabled = true;
                try {
                    const res = await fetch(followupBase + '/' + id + '/inline-dates', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify(body)
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        const msg = data.message || (data.errors ? Object.values(data.errors).flat().join(' ') :
                            'Could not save date.');
                        alert(msg);
                    }
                    await loadTable();
                } catch (err) {
                    alert('Network error while saving date.');
                    await loadTable();
                }
            });

            document.getElementById('followupTableBody').addEventListener('click', async (e) => {
                const statusTrig = e.target.closest('.followup-inline-status-trigger');
                if (statusTrig) {
                    e.preventDefault();
                    const td = statusTrig.closest('td');
                    const id = statusTrig.getAttribute('data-id');
                    const rawSt = statusTrig.getAttribute('data-status') || '';
                    const statuses = ['Pending', 'Resolved', 'Escalated'];
                    const cur = statuses.includes(rawSt) ? rawSt : 'Pending';
                    td.innerHTML =
                        '<select class="form-select form-select-sm followup-inline-status-select" data-id="' +
                        escapeAttr(id) + '" aria-label="Status">' +
                        statuses.map(v =>
                            '<option value="' + escapeAttr(v) + '"' + (v === cur ? ' selected' : '') + '>' +
                            escapeHtml(v) + '</option>').join('') +
                        '</select>';
                    const sel = td.querySelector('select');
                    sel.focus();
                    let saved = false;
                    sel.addEventListener('change', () => {
                        saved = true;
                    }, { once: true });
                    sel.addEventListener('blur', () => {
                        setTimeout(() => {
                            if (!saved) {
                                loadTable();
                            }
                        }, 180);
                    }, { once: true });
                    return;
                }
                const copyOrderBtn = e.target.closest('.copy-order-btn');
                if (copyOrderBtn) {
                    e.preventDefault();
                    const text = copyOrderBtn.getAttribute('data-copy') || '';
                    try {
                        await navigator.clipboard.writeText(text);
                        copyOrderBtn.classList.add('copied');
                        copyOrderBtn.innerHTML = '<i class="bi bi-clipboard-check"></i>';
                        setTimeout(() => {
                            copyOrderBtn.classList.remove('copied');
                            copyOrderBtn.innerHTML = '<i class="bi bi-clipboard"></i>';
                        }, 1500);
                    } catch (err) {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    }
                    return;
                }
                const btn = e.target.closest('button');
                if (!btn) return;
                const id = btn.dataset.id;
                if (btn.classList.contains('btn-del')) {
                    if (!confirm('Delete this follow-up? Use this for wrong or duplicate entries.')) return;
                    const delRes = await fetch(followupBase + '/' + id, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const delJson = await delRes.json().catch(() => ({}));
                    if (!delRes.ok || delJson.success === false) {
                        alert(delJson.message || 'Could not delete this follow-up.');
                        return;
                    }
                    loadTable();
                    return;
                }
                if (btn.classList.contains('btn-edit')) {
                    const res = await fetch(followupBase + '/' + id, {
                        headers: {
                            'Accept': 'application/json'
                        }
                    });
                    const d = await res.json();
                    document.getElementById('followupModalLabel').textContent = 'Edit Followup';
                    document.getElementById('edit_id').value = d.id;
                    document.getElementById('ticket_id').value = d.ticket_id;
                    document.getElementById('ticket_id_display').value = d.ticket_id;
                    document.getElementById('ticket_id_hint').textContent = 'Ticket ID cannot be changed.';
                    document.getElementById('ticket_id_hint').classList.remove('d-none');
                    document.getElementById('order_id').value = d.order_id || '';
                    document.getElementById('sku').value = d.sku || '';
                    document.getElementById('channel_master_id').value = d.channel_master_id || '';
                    document.getElementById('customer_name').value = d.customer_name;
                    document.getElementById('followup_status').value = d.status;
                    document.getElementById('comments').value = d.comments || '';
                    document.getElementById('reference_link').value = d.reference_link || '';
                    clearFollowupImageState();
                    if (d.image_url) {
                        // Show the existing server-stored image; user can replace by
                        // picking a new file or remove via the trash button.
                        setFollowupImagePreview({
                            src: d.image_url,
                            label: 'Current attachment',
                            meta: 'Pick a new file to replace, or click Remove image to detach.',
                            allowOpen: true,
                        });
                    }
                    clearFormErrors();
                    new bootstrap.Modal(document.getElementById('followupModal')).show();
                }
            });

            loadTable();

            // TODO: Replace static data with API integration (single endpoint for list + stats).
            // TODO: Fetch channels via API endpoint for the Channel dropdown refresh.
        })();
    </script>
    {{--
    Sample $channels in controller:
        $channels = \App\Models\ChannelMaster::whereRaw('LOWER(TRIM(status)) = ?', ['active'])->orderBy('type')->orderBy('id')->get(['id','channel']);
    Dummy row shape from /customer-care/followups/data:
        {"id":1,"ticket_id":"TKT-DEMO-001","order_id":"ORD-1001","channel_name":"Amz",
         "customecr_name":"Sample Customer","status":"Pending",
         "followup_display":"05 Apr 10:00",
         "next_followup":"03-18-2026 10:00","next_followup_at":"2026-03-18T10:00",
         "executive":"Executive A","reference_link":"https://...","overdue":false}
    --}}
@endsection
