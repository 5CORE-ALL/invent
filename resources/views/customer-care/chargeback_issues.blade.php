@extends('layouts.vertical', ['title' => 'CC Chargeback', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">

    <style>
        .tabulator-col .tabulator-col-sorter {
            display: none !important;
        }

        .tabulator .tabulator-header .tabulator-col .tabulator-col-content .tabulator-col-title {
            writing-mode: vertical-rl;
            text-orientation: mixed;
            white-space: nowrap;
            transform: rotate(180deg);
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 600;
        }

        .tabulator .tabulator-header .tabulator-col {
            height: 80px !important;
        }

        .tabulator .tabulator-header .tabulator-col.tabulator-sortable .tabulator-col-title {
            padding-right: 0px !important;
        }

        .tabulator-paginator label {
            margin-right: 5px;
        }

        .sku-thumb {
            width: 36px;
            height: 36px;
            object-fit: contain;
            border-radius: 3px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
        }

        .sku-thumb-placeholder {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f0f0f0;
            border-radius: 3px;
            color: #adb5bd;
        }

        .issue-loss-input {
            width: 100%;
            max-width: 5.5rem;
            font-size: 0.8125rem;
            padding: 0.15rem 0.3rem;
            text-align: right;
        }

        .cb-image-preview img {
            max-height: 70px;
            max-width: 120px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #dee2e6;
        }

        .cb-img-upload {
            border: 0;
            background: transparent;
            color: #2563eb;
            padding: 0 2px;
            cursor: pointer;
            font-size: 16px;
            line-height: 1;
        }

        .issue-img-thumb {
            max-height: 36px;
            max-width: 54px;
            object-fit: cover;
            border-radius: 4px;
            vertical-align: middle;
            border: 1px solid #dee2e6;
        }

        .what-happened-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            background-color: #dc3545;
            vertical-align: middle;
        }

        .what-happened-dot-damaged {
            background-color: #b8860b;
        }

        .status-dot-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            vertical-align: middle;
            cursor: help;
        }

        .status-dot-missing {
            background-color: #dc3545;
        }

        .status-dot-available {
            background-color: #198754;
        }

        #chargeback-tabulator .tabulator-cell {
            position: relative;
        }

        /* Tracking cells reveal full value on hover */
        #chargeback-tabulator .tabulator-cell:hover:has(.tracking-cell) {
            overflow: visible;
            z-index: 30;
        }

        .tracking-cell {
            white-space: nowrap;
            cursor: default;
        }

        .tracking-dot {
            font-size: 1.1em;
            color: #6c757d;
        }

        .tracking-full {
            display: none;
            background: #fff;
            padding: 0 4px;
            box-shadow: 1px 0 2px rgba(0, 0, 0, 0.08);
        }

        .copy-tracking-btn,
        .copy-order-btn {
            color: #0d6efd;
            font-size: 0.8rem;
            line-height: 1;
            padding: 0 2px;
            border: none;
            background: none;
            cursor: pointer;
        }

        .copy-tracking-btn {
            display: none;
        }

        .tracking-cell:hover .tracking-dot {
            display: none;
        }

        .tracking-cell:hover .tracking-full,
        .tracking-cell:hover .copy-tracking-btn {
            display: inline;
        }

        .copy-order-btn.copied,
        .copy-tracking-btn.copied {
            color: #198754;
        }

        .issue-link-icon {
            color: #0d6efd;
            line-height: 1;
            padding: 2px 4px;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .issue-link-icon:hover {
            color: #0a58ca;
            background: rgba(13, 110, 253, 0.1);
        }

        /* Resolved: click the dot. Green = resolved, red = not resolved. */
        .cb-resolved-dot {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
            padding: 0;
            border: none;
            background: transparent;
            border-radius: 50%;
            cursor: pointer;
        }

        .cb-resolved-dot::before {
            content: '';
            width: 14px;
            height: 14px;
            border-radius: 50%;
            display: block;
            box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.9), 0 0 0 3px currentColor;
        }

        .cb-resolved-dot.cb-resolved-yes { color: #198754; }
        .cb-resolved-dot.cb-resolved-yes::before { background-color: #198754; }
        .cb-resolved-dot.cb-resolved-no { color: #dc3545; }
        .cb-resolved-dot.cb-resolved-no::before { background-color: #dc3545; }

        .cb-resolved-dot:hover { background: rgba(0, 0, 0, 0.06); }

        .cb-resolved-dot:disabled {
            opacity: 0.5;
            cursor: wait;
        }
        .cb-row-btn {
            border: none;
            background: transparent;
            padding: 1px 5px;
            cursor: pointer;
            color: #2563eb;
        }

        .cb-row-btn.cb-danger {
            color: #dc2626;
        }

        .cb-case-block {
            background: #f8fafc;
        }

        /* Keep header + footer pinned; scroll the long form (form wraps those
           sections, so Bootstrap's modal-dialog-scrollable alone is not enough). */
        #cb-issue-modal .modal-dialog {
            width: calc(100% - 2rem);
            min-height: 0;
        }

        #cb-issue-modal .modal-content,
        #cb-issue-modal #cb-issue-form {
            display: flex;
            flex-direction: column;
            max-height: calc(100vh - 1.5rem);
            min-height: 0;
            overflow: hidden;
        }

        #cb-issue-modal .modal-header,
        #cb-issue-modal .modal-footer {
            flex-shrink: 0;
        }

        #cb-issue-modal .modal-body {
            flex: 1 1 auto;
            min-height: 0;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }

        @include('customer-care.partials.dispatch-nextgen-modal', ['ngPart' => 'css', 'ngScope' => '#cb-issue-modal.ai-ng'])
        #cb-issue-modal.ai-ng .cb-case-block { background: transparent; }
        #cb-issue-modal.ai-ng .cb-dept { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 11px; font-weight: 600; color: #94a3b8; text-transform: uppercase; }
        #cb-issue-modal.ai-ng .cb-dept input { width: 92px; border: 1px solid #e2e8f0; border-radius: 999px; background: #eef2f7; color: #475569; font-size: 11px; font-weight: 600; text-align: center; padding: 2px 6px; opacity: 1; }
        #cb-issue-modal.ai-ng .cb-case-block + .cb-case-block { margin-top: 14px; padding-top: 12px; border-top: 2px dashed #cbd5e1; }
        #cb-issue-modal.ai-ng .cb-case-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
        #cb-issue-modal.ai-ng #cb-cases-container:has(> .cb-case-block:only-child) .cb-case-head { display: none; }
        #cb-issue-modal.ai-ng .cb-case-label {
            margin: 0; padding: 3px 12px; border-radius: 999px; background: #e0e7ff; color: #3730a3;
            font-size: 12px; font-weight: 700;
        }
        #cb-issue-modal.ai-ng .cb-remove-case {
            border-radius: 999px; font-size: 12px; font-weight: 600; padding: 2px 12px;
            border: 1px solid #fecdd3; background: #fff1f2; color: #e11d48;
        }
        #cb-issue-modal.ai-ng .cb-remove-case:hover { background: #e11d48; border-color: #e11d48; color: #fff; }
        #cb-issue-modal.ai-ng .cb-image-preview:empty { display: none; }
        #cb-issue-modal.ai-ng .cb-image-preview:not(:empty) { display: flex; align-items: center; gap: 8px; font-size: 11px; }
        #cb-issue-modal.ai-ng .cb-image-preview img { max-height: 36px; max-width: 60px; border-radius: 8px; }
        #cb-issue-modal.ai-ng #cb-add-case {
            border-radius: 999px; font-size: 12px; padding: 6px 14px;
            border: 1px solid #c7d7fe; background: #eef4ff; color: #1d4ed8;
        }
        #cb-issue-modal.ai-ng #cb-add-case:hover { background: #2563eb; border-color: #2563eb; color: #fff; }
        #cb-issue-modal.ai-ng #cb-multi-hint { margin: 0 auto 0 4px; font-size: 11px; color: #94a3b8; }
        @media (max-width: 575.98px) {
            #cb-issue-modal.ai-ng #cb-multi-hint { display: none; }
            #cb-issue-modal.ai-ng #cb-add-case { margin-right: auto; padding: 6px 10px; }
            #cb-issue-modal.ai-ng .modal-footer .btn { padding-left: 12px; padding-right: 12px; }
        }
    </style>
@endsection

@section('script')
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            'use strict';

            const DEPARTMENT = 'Chargeback';
            const CSRF = @json(csrf_token());
            const URLS = {
                list: @json(route('customer.care.dispatch.issues.list.index')),
                store: @json(route('customer.care.dispatch.issues.list.store')),
                updateBase: @json(route('customer.care.dispatch.issues.list.index', [], false)),
                skuDetails: @json(route('customer.care.dispatch.issues.sku.details')),
                archiveBase: @json(url('/customer-care/all-issues/issues')),
                resolvedBase: @json(url('/customer-care/all-issues/issues')),
                dropdownOptions: @json(route('customer.care.dispatch.issues.dropdown.options.index')),
                l30Issues: @json(route('customer.care.dispatch.issues.l30.issues')),
                l30Loss: @json(route('customer.care.dispatch.issues.l30.loss')),
                colVisGet: @json(route('tabulator.column.visibility.user.get')),
                colVisSet: @json(route('tabulator.column.visibility.user.set')),
            };
            const COLVIS_CHANNEL = 'chargeback_issues';

            const money = function (n) {
                const v = Number(n) || 0;
                return '$' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            };

            const jsonHeaders = {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': CSRF,
            };

            const editableFields = [
                'sku', 'parent', 'qty', 'order_qty', 'order_number', 'marketplace_1', 'marketplace_2',
                'what_happened', 'issue', 'issue_remark', 'action_1', 'action_1_remark', 'replacement_tracking',
                'c_action_1', 'c_action_1_remark', 'tracking_number', 'refund_amount', 'total_loss',
                'issue_link', 'close_note',
            ];

            function buildPayload(data) {
                const payload = { department: [DEPARTMENT] };
                editableFields.forEach(function (key) {
                    let val = data[key];
                    if (val === undefined) val = null;
                    if (typeof val === 'string') val = val.trim();
                    payload[key] = val === '' ? null : val;
                });
                payload.sku = (payload.sku ?? '').toString();
                payload.qty = data.qty === null || data.qty === undefined || data.qty === '' ? 0 : Number(data.qty);
                return payload;
            }

            async function persistRow(rowData) {
                const id = rowData.id;
                const isUpdate = !!id;
                const url = isUpdate ? (URLS.updateBase + '/' + id) : URLS.store;
                // Multipart so the optional images can travel with the fields.
                // Laravel reads PUT through POST + _method; null values are omitted.
                const payload = buildPayload(rowData);
                const fd = new FormData();
                if (isUpdate) fd.append('_method', 'PUT');
                Object.keys(payload).forEach(function (key) {
                    const v = payload[key];
                    if (key === 'department' && Array.isArray(v)) {
                        v.forEach(function (d) { fd.append('department[]', d); });
                        return;
                    }
                    if (v === undefined || v === null || typeof v === 'object') return;
                    fd.append(key, String(v));
                });
                if (rowData._image_1) fd.append('image_1', rowData._image_1);
                if (rowData._image_2) fd.append('image_2', rowData._image_2);
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': CSRF,
                    },
                    body: fd,
                });
                if (!res.ok) {
                    let msg = 'Save failed (' + res.status + ').';
                    try {
                        const err = await res.json();
                        if (err && err.message) msg = err.message;
                        if (err && err.errors && typeof err.errors === 'object') {
                            const firstKey = Object.keys(err.errors)[0];
                            const firstErr = firstKey ? err.errors[firstKey]?.[0] : null;
                            if (firstErr) msg = firstErr;
                        }
                    } catch (e) { /* ignore */ }
                    throw new Error(msg);
                }
                return res.json();
            }

            // ---- cell helpers (mirror the All Issues page) ----
            function escapeHtml(value) {
                const el = document.createElement('div');
                el.textContent = String(value ?? '');
                return el.innerHTML;
            }

            function escAttr(value) {
                return String(value ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
            }

            function statusDot(has, tip) {
                const cls = has ? 'status-dot-available' : 'status-dot-missing';
                const t = String(tip ?? '').trim() || (has ? '' : 'No data');
                const title = t ? ' title="' + escAttr(t) + '"' : '';
                return '<span class="status-dot-indicator ' + cls + '"' + title + '></span>';
            }

            function dash(v) {
                const t = String(v ?? '').trim();
                return t === '' ? '—' : escapeHtml(t);
            }

            const fmtImage = function (cell) {
                const url = cell.getValue();
                return url
                    ? '<img src="' + escAttr(url) + '" class="sku-thumb" alt="">'
                    : '<span class="sku-thumb-placeholder"><i class="bi bi-image"></i></span>';
            };

            const fmtSku = function (cell) {
                const d = cell.getData();
                const badge = d.group_id
                    ? ' <span class="badge bg-warning text-dark" style="font-size:.7rem;" title="Grouped entry">G</span>'
                    : '';
                return '<span title="' + escAttr(d.sku) + '">' + escapeHtml(d.sku) + '</span>' + badge;
            };

            const fmtOrderNum = function (cell) {
                const v = String(cell.getValue() || '').trim();
                if (!v) return '—';
                return '<button class="copy-order-btn" data-copy="' + escAttr(v) +
                    '" title="' + escAttr(v) + '"><i class="bi bi-clipboard"></i></button>';
            };

            function parseLossInput(raw) {
                const t = String(raw ?? '').trim().replace(/[$,]/g, '');
                if (t === '') return null;
                const n = parseFloat(t);
                return isNaN(n) ? null : Math.round(n * 100) / 100;
            }

            function formatLossInputValue(n) {
                if (n == null || n === '' || isNaN(parseFloat(n))) return '';
                return String(Math.round(parseFloat(n)));
            }

            function lossInputDisplayValue(d) {
                const tl = d?.total_loss;
                if (tl != null && tl !== '' && !isNaN(parseFloat(tl))) {
                    return formatLossInputValue(tl);
                }
                return '';
            }

            const fmtLoss = function (cell) {
                const d = cell.getData();
                const v = lossInputDisplayValue(d);
                return '<input type="number" step="0.01" class="form-control form-control-sm issue-loss-input" ' +
                    'value="' + escAttr(v) + '" data-original="' + escAttr(v) + '" ' +
                    'data-issue-id="' + escAttr(String(d.id)) + '" inputmode="decimal" ' +
                    'autocomplete="off" aria-label="Loss $">';
            };

            async function saveTotalLossFromInput(input) {
                const id = input.getAttribute('data-issue-id');
                if (!id) return;
                const parsed = parseLossInput(input.value);
                const newDisplay = parsed == null ? '' : formatLossInputValue(parsed);
                const original = input.getAttribute('data-original') || '';
                if (newDisplay === original) {
                    input.value = original;
                    return;
                }
                try {
                    const res = await fetch(URLS.updateBase + '/' + encodeURIComponent(id) + '/total-loss', {
                        method: 'PATCH',
                        headers: jsonHeaders,
                        body: JSON.stringify({ total_loss: parsed }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || 'Save failed');
                    const saved = data.total_loss != null ? data.total_loss : null;
                    const row = table ? table.getRow(id) : null;
                    if (row) {
                        row.update({ total_loss: saved });
                    }
                    if (typeof updateDataBadges === 'function' && table) {
                        updateDataBadges(table.getData());
                    }
                    if (typeof computeL30Badges === 'function' && table) {
                        computeL30Badges(table.getData());
                    }
                    if (!row) {
                        input.value = newDisplay;
                        input.setAttribute('data-original', newDisplay);
                    }
                } catch (e) {
                    alert(e.message || 'Could not save Loss $');
                    input.value = original;
                }
            }

            const fmtWhatHappened = function (cell) {
                const t = String(cell.getValue() || '').trim();
                if (!t) return '—';
                if (t.toLowerCase() === '0 stock') return '<span class="what-happened-dot" title="0 Stock"></span>';
                if (t.toLowerCase() === 'damaged') return '<span class="what-happened-dot what-happened-dot-damaged" title="Damaged"></span>';
                return escapeHtml(t);
            };

            const fmtAction = function (cell) {
                const d = cell.getData();
                const a = String(d.action_1 || '').trim();
                const r = String(d.action_1_remark || '').trim();
                if (!a) return r ? escapeHtml(r) : '—';
                return r ? escapeHtml(a + ': ' + r) : escapeHtml(a);
            };

            const fmtTracking = function (cell) {
                const t = String(cell.getValue() || '').trim();
                if (!t) return '—';
                return '<span class="tracking-cell"><span class="tracking-dot">•</span>' +
                    '<span class="tracking-full">' + escapeHtml(t) + '</span>' +
                    '<button class="copy-tracking-btn" data-copy="' + escAttr(t) +
                    '" title="Copy tracking"><i class="bi bi-clipboard"></i></button></span>';
            };

            const fmtIssueImg = function (cell) {
                const u = String(cell.getValue() || '').trim();
                const slot = cell.getField() === 'image_2_url' ? 'image_2' : 'image_1';
                const btn = '<button type="button" class="cb-img-upload" data-slot="' + slot + '" title="' +
                    (u ? 'Replace image' : 'Upload image') + '"><i class="bi ' +
                    (u ? 'bi-arrow-repeat' : 'bi-cloud-arrow-up-fill') + '"></i></button>';
                if (!u) return btn;
                return '<a href="' + escAttr(u) + '" target="_blank" rel="noopener"><img src="' + escAttr(u) +
                    '" class="issue-img-thumb" loading="lazy" alt=""></a>' + btn;
            };

            const fmtLink = function (cell) {
                const t = String(cell.getValue() || '').trim();
                if (!t) return '—';
                let href = t;
                if (!/^https?:\/\//i.test(t)) href = (/^\/\//.test(t) ? 'https:' : 'https://') + t;
                return '<a href="' + escAttr(href) + '" target="_blank" rel="noopener noreferrer" class="issue-link-icon" title="' +
                    escAttr(t) + '"><i class="bi bi-link-45deg fs-5"></i></a>';
            };

            const fmtRootCause = function (cell) {
                const d = cell.getData();
                const root = String(d.issue || '').trim();
                const rmk = String(d.issue_remark || '').trim();
                const tip = (!root && !rmk) ? 'No data' : (!root ? rmk : (rmk ? root + ': ' + rmk : root));
                return statusDot(!!(root || rmk), tip);
            };

            const fmtRootCauseFixed = function (cell) {
                const d = cell.getData();
                const fx = String(d.c_action_1 || '').trim();
                const rmk = String(d.c_action_1_remark || '').trim();
                const tip = (!fx && !rmk) ? 'No data' : (!fx ? rmk : (rmk ? fx + ': ' + rmk : fx));
                return statusDot(!!(fx || rmk), tip);
            };

            const fmtCtn = function () {
                return statusDot(false, 'No matching product_master row');
            };

            const fmtCreatedAt = function (cell) {
                const d = cell.getData();
                const disp = String(d.created_at_display || '').trim();
                if (!disp) return '';
                const raw = d.created_at ? new Date(String(d.created_at).replace(' ', 'T')) : null;
                const stale = raw && !isNaN(raw.getTime()) && (Date.now() - raw.getTime()) > 14 * 24 * 60 * 60 * 1000;
                return stale ? '<span class="text-danger">' + escapeHtml(disp) + '</span>' : escapeHtml(disp);
            };

            const fmtResolved = function (cell) {
                const d = cell.getData();
                const yes = d.resolved === 'yes';
                return '<button type="button" class="cb-resolved-dot ' + (yes ? 'cb-resolved-yes' : 'cb-resolved-no') + '" ' +
                    'data-issue-id="' + escAttr(String(d.id)) + '" data-resolved="' + (yes ? 'yes' : 'no') + '" ' +
                    'title="' + (yes ? 'Resolved (click to mark not resolved)' : 'Not resolved (click to mark resolved)') + '" ' +
                    'aria-label="' + (yes ? 'Resolved' : 'Not resolved') + '"></button>';
            };

            async function toggleResolvedFromDot(btn) {
                const id = btn.getAttribute('data-issue-id');
                if (!id) return;
                const next = btn.getAttribute('data-resolved') === 'yes' ? 'no' : 'yes';
                btn.disabled = true;
                try {
                    const res = await fetch(URLS.resolvedBase + '/' + encodeURIComponent(id) + '/resolved', {
                        method: 'PATCH',
                        headers: jsonHeaders,
                        body: JSON.stringify({ resolved: next }),
                    });
                    const data = await res.json().catch(function () { return {}; });
                    if (!res.ok) throw new Error(data.message || 'Save failed');
                    const row = table ? table.getRow(id) : null;
                    if (row) row.update({ resolved: next });
                } catch (e) {
                    alert(e.message || 'Could not save Resolved');
                } finally {
                    btn.disabled = false;
                }
            }
            const fmtActions = function () {
                return '<div><button type="button" class="cb-row-btn cb-edit" title="Edit"><i class="bi bi-pencil-fill"></i></button>' +
                    '<button type="button" class="cb-row-btn cb-danger cb-archive" title="Archive"><i class="bi bi-archive-fill"></i></button></div>';
            };

            let table;

            document.addEventListener('DOMContentLoaded', function () {
                table = new Tabulator('#chargeback-tabulator', {
                    layout: 'fitDataStretch',
                    height: '100%',
                    placeholder: 'No chargeback issues yet.',
                    index: 'id',
                    pagination: true,
                    paginationSize: 100,
                    paginationSizeSelector: [25, 50, 100, 200],
                    paginationCounter: 'rows',
                    reactiveData: false,
                    columnDefaults: { tooltip: true },
                    columns: [
                        { title: '#', field: 'id', width: 55 },
                        { title: '', field: 'image_url', width: 56, formatter: fmtImage, headerSort: false },
                        { title: 'SKU', field: 'sku', width: 120, formatter: fmtSku },
                        { title: 'Ord', field: 'order_number', width: 60, formatter: fmtOrderNum, hozAlign: 'center' },
                        { title: 'Loss $', field: 'total_loss', width: 90, formatter: fmtLoss, tooltip: false, headerSort: false },
                        { title: 'QTY', field: 'order_qty', width: 60, formatter: function (c) { return dash(c.getValue()); } },
                        { title: 'MKT', field: 'marketplace_1', width: 90, formatter: function (c) { return dash(c.getValue()); } },
                        { title: 'Issue?', field: 'what_happened', width: 60, formatter: fmtWhatHappened, hozAlign: 'center' },
                        { title: 'Action', field: 'action_1', width: 120, formatter: fmtAction },
                        { title: 'Tracking', field: 'tracking_number', width: 80, formatter: fmtTracking, hozAlign: 'center' },
                        { title: 'Track R', field: 'replacement_tracking', width: 80, formatter: fmtTracking, hozAlign: 'center' },
                        { title: 'Img 1', field: 'image_1_url', width: 80, formatter: fmtIssueImg, headerSort: false, hozAlign: 'center' },
                        { title: 'Img 2', field: 'image_2_url', width: 80, formatter: fmtIssueImg, headerSort: false, hozAlign: 'center' },
                        { title: 'Link', field: 'issue_link', width: 50, formatter: fmtLink, headerSort: false, hozAlign: 'center' },
                        { title: 'Root Cause Found', field: 'issue', width: 60, formatter: fmtRootCause, hozAlign: 'center' },
                        { title: 'Instructions CTN', field: '_ctn', width: 60, formatter: fmtCtn, headerSort: false, hozAlign: 'center' },
                        { title: 'Root Cause Fixed', field: 'c_action_1', width: 60, formatter: fmtRootCauseFixed, hozAlign: 'center' },
                        { title: 'Resolved', field: 'resolved', width: 60, formatter: fmtResolved, tooltip: false, hozAlign: 'center' },
                        { title: 'Dept', field: 'department', width: 90, formatter: function (c) { return dash(c.getValue()); } },
                        { title: 'Close', field: '_actions', width: 70, formatter: fmtActions, headerSort: false, hozAlign: 'center', frozen: true },
                        { title: 'Created By', field: 'created_by', width: 100, formatter: function (c) { return dash(c.getValue()); } },
                        { title: 'Created At', field: 'created_at_display', width: 120, formatter: fmtCreatedAt },
                    ],
                });

                table.on('cellClick', function (e, cell) {
                    const copyBtn = e.target.closest('.copy-order-btn, .copy-tracking-btn');
                    if (copyBtn) {
                        const text = copyBtn.getAttribute('data-copy') || '';
                        if (navigator.clipboard) {
                            navigator.clipboard.writeText(text).then(function () {
                                copyBtn.classList.add('copied');
                                copyBtn.innerHTML = '<i class="bi bi-clipboard-check"></i>';
                                setTimeout(function () {
                                    copyBtn.classList.remove('copied');
                                    copyBtn.innerHTML = '<i class="bi bi-clipboard"></i>';
                                }, 1200);
                            });
                        }
                        return;
                    }
                    const upBtn = e.target.closest('.cb-img-upload');
                    if (upBtn) {
                        e.preventDefault();
                        uploadImageForRow(cell.getRow().getData(), upBtn.getAttribute('data-slot'));
                        return;
                    }
                    if (cell.getField() !== '_actions') return;
                    const target = e.target.closest('button');
                    if (!target) return;
                    const data = cell.getRow().getData();
                    if (target.classList.contains('cb-edit')) {
                        openModal(data);
                    } else if (target.classList.contains('cb-archive')) {
                        archiveRow(data.id);
                    }
                });

                table.on('tableBuilt', function () {
                    loadColumnVisibility();
                    refreshAll();
                    loadDropdownOptions('root_cause_found', 'cb-root-cause-found-datalist');
                    loadDropdownOptions('root_cause_fixed', 'cb-root-cause-fixed-datalist');
                });

                wireUi();
            });

            // Pick an image and save it onto an existing row (slot = image_1 | image_2).
            function uploadImageForRow(rowData, slot) {
                const input = document.createElement('input');
                input.type = 'file';
                input.accept = 'image/jpeg,image/png,image/gif,image/webp';
                input.addEventListener('change', async function () {
                    const file = input.files && input.files[0];
                    if (!file) return;
                    if (file.size > 10 * 1024 * 1024) {
                        alert('Image must be 10 MB or smaller.');
                        return;
                    }
                    try {
                        const payload = Object.assign({}, rowData);
                        payload['_' + slot] = file;
                        await persistRow(payload);
                        refreshAll();
                    } catch (err) {
                        alert(err.message || 'Image upload failed.');
                    }
                });
                input.click();
            }

            function buildColumnsMenu() {
                const menu = document.getElementById('cb-columns-menu');
                if (!menu) return;
                const labels = { image_url: 'Image', _ctn: 'Instructions CTN', _actions: 'Close' };
                menu.innerHTML = '';
                table.getColumns().forEach(function (col) {
                    const field = col.getField();
                    if (!field) return;
                    const def = col.getDefinition();
                    const title = labels[field] || (def.title && def.title.trim() ? def.title : field);
                    const id = 'cb-col-' + field;
                    const wrap = document.createElement('div');
                    wrap.className = 'form-check';
                    wrap.innerHTML = '<input class="form-check-input" type="checkbox" id="' + id + '"' +
                        (col.isVisible() ? ' checked' : '') + '>' +
                        '<label class="form-check-label" for="' + id + '">' + escapeHtml(title) + '</label>';
                    const input = wrap.querySelector('input');
                    input.addEventListener('change', function () {
                        if (this.checked) { col.show(); } else { col.hide(); }
                        saveColumnVisibility();
                    });
                    menu.appendChild(wrap);
                });
            }

            async function loadColumnVisibility() {
                try {
                    const res = await fetch(URLS.colVisGet + '?channel=' + encodeURIComponent(COLVIS_CHANNEL), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const map = await res.json();
                    if (map && typeof map === 'object') {
                        table.getColumns().forEach(function (col) {
                            const f = col.getField();
                            if (!f || !(f in map)) return;
                            if (map[f]) { col.show(); } else { col.hide(); }
                        });
                    }
                } catch (e) { /* ignore */ }
                buildColumnsMenu();
            }

            async function saveColumnVisibility() {
                const visibility = {};
                table.getColumns().forEach(function (col) {
                    const f = col.getField();
                    if (f) visibility[f] = col.isVisible();
                });
                try {
                    await fetch(URLS.colVisSet, {
                        method: 'POST',
                        headers: jsonHeaders,
                        body: JSON.stringify({ channel: COLVIS_CHANNEL, visibility: visibility }),
                    });
                } catch (e) { /* ignore */ }
            }

            async function loadData() {
                try {
                    const res = await fetch(URLS.list + '?department=' + encodeURIComponent(DEPARTMENT), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const json = await res.json();
                    const rows = Array.isArray(json && json.data) ? json.data : [];
                    table.replaceData(rows);
                    updateDataBadges(rows);
                    computeL30Badges(rows);
                } catch (e) {
                    console.error('Failed to load chargeback issues', e);
                }
            }

            function setBadge(id, value) {
                const el = document.getElementById(id);
                if (el) el.textContent = value;
            }

            function updateDataBadges(rows) {
                let totalLoss = 0;
                let totalRefund = 0;
                rows.forEach(function (r) {
                    totalLoss += Number(r.total_loss) || 0;
                    totalRefund += Number(r.refund_amount) || 0;
                });
                setBadge('cb-stat-total', rows.length.toLocaleString());
                setBadge('cb-stat-loss', money(totalLoss));
                setBadge('cb-stat-refund', money(totalRefund));
            }

            function computeL30Badges(rows) {
                const cutoff = new Date();
                cutoff.setHours(0, 0, 0, 0);
                cutoff.setDate(cutoff.getDate() - 29);
                let issues = 0;
                let loss = 0;
                rows.forEach(function (r) {
                    const raw = r.created_at;
                    if (!raw) return;
                    const d = new Date(String(raw).replace(' ', 'T'));
                    if (isNaN(d.getTime()) || d < cutoff) return;
                    issues++;
                    loss += Number(r.total_loss) || 0;
                });
                setBadge('cb-stat-l30-issues', issues.toLocaleString());
                setBadge('cb-stat-l30-loss', money(loss));
            }

            function refreshAll() {
                loadData();
            }

            async function archiveRow(id) {
                if (!id || !confirm('Archive this issue?')) return;
                try {
                    const res = await fetch(URLS.archiveBase + '/' + id + '/archive', {
                        method: 'POST',
                        headers: jsonHeaders,
                        body: '{}',
                    });
                    if (!res.ok) {
                        const err = await res.json().catch(function () { return {}; });
                        throw new Error(err.message || 'Archive failed (' + res.status + ').');
                    }
                    refreshAll();
                } catch (e) {
                    alert(e.message || 'Archive failed.');
                }
            }

            // ---- Modal handling ----
            const modalFields = [
                'sku', 'parent', 'qty', 'order_qty', 'order_number', 'marketplace_1', 'marketplace_2',
                'what_happened', 'issue', 'issue_remark', 'action_1', 'action_1_remark', 'replacement_tracking',
                'c_action_1', 'c_action_1_remark', 'tracking_number', 'refund_amount', 'total_loss',
                'issue_link', 'close_note',
            ];
            let modal;

            function caseBlocks() {
                return Array.from(document.querySelectorAll('#cb-cases-container .cb-case-block'));
            }

            function renumberChargebackCases() {
                const blocks = caseBlocks();
                blocks.forEach(function (block, i) {
                    const label = block.querySelector('.cb-case-label');
                    if (label) label.textContent = 'Case ' + (i + 1);
                    const removeBtn = block.querySelector('.cb-remove-case');
                    if (removeBtn) removeBtn.classList.toggle('d-none', blocks.length < 2);
                });
            }

            function resetChargebackCases() {
                const container = document.getElementById('cb-cases-container');
                const first = container && container.querySelector('.cb-case-block');
                if (!container || !first) return;
                caseBlocks().slice(1).forEach(function (block) { block.remove(); });
                first.querySelectorAll('[data-field]').forEach(function (el) { el.value = ''; });
                clearImageInputs(first);
                renumberChargebackCases();
            }

            function clearImageInputs(block) {
                block.querySelectorAll('.cb-image-input').forEach(function (el) { el.value = ''; });
                block.querySelectorAll('.cb-image-preview').forEach(function (el) { el.innerHTML = ''; });
            }

            function addChargebackCase() {
                const container = document.getElementById('cb-cases-container');
                const first = container && container.querySelector('.cb-case-block');
                if (!container || !first) return;
                const clone = first.cloneNode(true);
                clone.querySelectorAll('[id]').forEach(function (el) { el.removeAttribute('id'); });
                clone.querySelectorAll('[data-field]').forEach(function (el) { el.value = ''; });
                clearImageInputs(clone);
                const removeBtn = clone.querySelector('.cb-remove-case');
                if (removeBtn) removeBtn.classList.remove('d-none');
                container.appendChild(clone);
                renumberChargebackCases();
                const sku = clone.querySelector('[data-field="sku"]');
                if (sku) sku.focus();
            }

            function readCaseBlock(block) {
                const data = {};
                modalFields.forEach(function (f) {
                    const el = block.querySelector('[data-field="' + f + '"]');
                    data[f] = el ? el.value : null;
                });
                ['image_1', 'image_2'].forEach(function (name) {
                    const input = block.querySelector('.cb-image-input[data-image="' + name + '"]');
                    data['_' + name] = input && input.files && input.files[0] ? input.files[0] : null;
                });
                return data;
            }

            function renderImagePreview(block, name, url, isNew) {
                const box = block.querySelector('.cb-image-preview[data-preview="' + name + '"]');
                if (!box) return;
                box.innerHTML = url
                    ? '<a href="' + escAttr(url) + '" target="_blank" rel="noopener"><img src="' + escAttr(url) +
                        '" alt="Image"></a><div class="text-muted">' +
                        (isNew ? 'New image, saved when you click Save.' : 'Current image. Choose a file to replace it.') + '</div>'
                    : '';
            }

            function collectChargebackCases() {
                return caseBlocks().map(readCaseBlock).filter(function (data) {
                    return modalFields.some(function (f) {
                        const v = data[f];
                        return v !== null && v !== undefined && String(v).trim() !== '';
                    });
                });
            }

            function setMultiCaseUi(isEdit) {
                const addBtn = document.getElementById('cb-add-case');
                const hint = document.getElementById('cb-multi-hint');
                if (addBtn) addBtn.classList.toggle('d-none', !!isEdit);
                if (hint) hint.classList.toggle('d-none', !!isEdit);
            }

            function openModal(data) {
                const form = document.getElementById('cb-issue-form');
                form.reset();
                resetChargebackCases();
                document.getElementById('cb-id').value = (data && data.id) || '';
                document.getElementById('cb-issue-modal-title').textContent = data && data.id
                    ? 'Edit Chargeback Issue #' + data.id
                    : 'Add Chargeback Issue';
                setMultiCaseUi(!!(data && data.id));
                if (data) {
                    const first = document.querySelector('#cb-cases-container .cb-case-block');
                    modalFields.forEach(function (f) {
                        const el = first ? first.querySelector('[data-field="' + f + '"]') : document.getElementById('cb-' + f);
                        if (el) el.value = data[f] === null || data[f] === undefined ? '' : data[f];
                    });
                    if (first) {
                        renderImagePreview(first, 'image_1', data.image_1_url || null);
                        renderImagePreview(first, 'image_2', data.image_2_url || null);
                    }
                }
                modal.show();
            }

            function wireUi() {
                modal = new bootstrap.Modal(document.getElementById('cb-issue-modal'));
                const form = document.getElementById('cb-issue-form');

                document.getElementById('cb-add').addEventListener('click', function () { openModal(null); });
                document.getElementById('cb-refresh').addEventListener('click', refreshAll);
                document.getElementById('cb-add-case').addEventListener('click', addChargebackCase);
                document.getElementById('cb-cases-container').addEventListener('change', function (ev) {
                    const input = ev.target.closest('.cb-image-input');
                    if (!input) return;
                    const block = input.closest('.cb-case-block');
                    const file = input.files && input.files[0];
                    if (file && file.size > 10 * 1024 * 1024) {
                        alert('Image must be 10 MB or smaller.');
                        input.value = '';
                        renderImagePreview(block, input.getAttribute('data-image'), null);
                        return;
                    }
                    renderImagePreview(block, input.getAttribute('data-image'), file ? URL.createObjectURL(file) : null, true);
                });
                document.getElementById('cb-cases-container').addEventListener('click', function (ev) {
                    const btn = ev.target.closest('.cb-remove-case');
                    if (!btn) return;
                    const block = btn.closest('.cb-case-block');
                    if (!block || caseBlocks().length < 2) return;
                    block.remove();
                    renumberChargebackCases();
                });

                document.getElementById('chargeback-tabulator')?.addEventListener('focusout', function (e) {
                    const inp = e.target.closest('.issue-loss-input');
                    if (inp) saveTotalLossFromInput(inp);
                });
                document.getElementById('chargeback-tabulator')?.addEventListener('click', function (e) {
                    const dot = e.target.closest('.cb-resolved-dot');
                    if (dot) toggleResolvedFromDot(dot);
                });                document.getElementById('chargeback-tabulator')?.addEventListener('keydown', function (e) {
                    const inp = e.target.closest('.issue-loss-input');
                    if (inp && e.key === 'Enter') {
                        e.preventDefault();
                        inp.blur();
                    }
                });

                document.getElementById('cb-search').addEventListener('input', function () {
                    const term = this.value.trim().toLowerCase();
                    if (!term) {
                        table.clearFilter(false);
                        return;
                    }
                    table.setFilter(function (row) {
                        return Object.values(row).some(function (v) {
                            return v !== null && v !== undefined && String(v).toLowerCase().includes(term);
                        });
                    });
                });

                form.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    const editId = document.getElementById('cb-id').value || null;
                    const cases = collectChargebackCases();
                    if (!cases.length) { alert('Enter at least one case with a SKU.'); return; }
                    for (let i = 0; i < cases.length; i++) {
                        if (!cases[i].sku || !String(cases[i].sku).trim()) {
                            alert('SKU is required on Case ' + (i + 1) + '.');
                            return;
                        }
                        if (cases[i].qty === '' || cases[i].qty === null) {
                            alert('QTY is required on Case ' + (i + 1) + '.');
                            return;
                        }
                        if (!cases[i].order_number || !String(cases[i].order_number).trim()) {
                            alert('Order # is required on Case ' + (i + 1) + '.');
                            return;
                        }
                    }

                    const btn = document.getElementById('cb-save-btn');
                    btn.disabled = true;
                    const originalLabel = btn.textContent;
                    try {
                        if (editId) {
                            cases[0].id = editId;
                            await persistRow(cases[0]);
                        } else {
                            for (let i = 0; i < cases.length; i++) {
                                btn.textContent = cases.length > 1
                                    ? ('Saving ' + (i + 1) + ' of ' + cases.length + '…')
                                    : originalLabel;
                                await persistRow(cases[i]);
                            }
                        }
                        modal.hide();
                        refreshAll();
                    } catch (err) {
                        alert(err.message || 'Save failed.');
                    } finally {
                        btn.disabled = false;
                        btn.textContent = originalLabel;
                    }
                });

                document.getElementById('cb-cases-container').addEventListener('blur', async function (ev) {
                    const skuEl = ev.target.closest('[data-field="sku"]');
                    if (!skuEl) return;
                    const block = skuEl.closest('.cb-case-block');
                    const sku = skuEl.value.trim();
                    if (!sku || !block) return;
                    try {
                        const res = await fetch(URLS.skuDetails + '?sku=' + encodeURIComponent(sku), {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        });
                        const info = await res.json();
                        if (info && info.found) {
                            const parentEl = block.querySelector('[data-field="parent"]');
                            const qtyEl = block.querySelector('[data-field="qty"]');
                            if (parentEl && !parentEl.value && info.parent) {
                                parentEl.value = info.parent;
                            }
                            if (qtyEl && !qtyEl.value && info.qty !== undefined && info.qty !== null) {
                                qtyEl.value = info.qty;
                            }
                        }
                    } catch (e) { /* ignore lookup errors */ }
                }, true);
            }

            async function loadDropdownOptions(fieldType, datalistId) {
                try {
                    const res = await fetch(URLS.dropdownOptions + '?field_type=' + encodeURIComponent(fieldType), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const json = await res.json();
                    const opts = Array.isArray(json && json.data) ? json.data : [];
                    const dl = document.getElementById(datalistId);
                    if (dl) {
                        dl.innerHTML = opts.map(function (o) {
                            return '<option value="' + String(o).replace(/"/g, '&quot;') + '"></option>';
                        }).join('');
                    }
                } catch (e) { /* ignore */ }
            }
        })();
    </script>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'CC Chargeback',
        'sub_title' => 'Customer Care',
    ])

    <div class="toast-container"></div>
    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                <div class="d-flex flex-nowrap align-items-center gap-2" style="overflow-x:auto;">
                    <button type="button" class="btn btn-sm btn-primary flex-shrink-0" id="cb-add">
                        <i class="fa-solid fa-plus"></i> Add Issue
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" id="cb-refresh" title="Refresh" aria-label="Refresh">
                        <i class="fa-solid fa-rotate"></i>
                    </button>
                    <div class="dropdown flex-shrink-0">
                        <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" id="cb-columns-btn"
                            data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Columns" aria-label="Columns">
                            <i class="fa-solid fa-table-columns"></i>
                        </button>
                        <div class="dropdown-menu p-2" id="cb-columns-menu" style="max-height: 60vh; overflow-y: auto; min-width: 220px;">
                        </div>
                    </div>
                    <span class="badge flex-shrink-0" style="color:#1e1b4b;font-weight:700;background:#c7d2fe;font-size:12px;"
                        title="Total active chargeback issues">Total <span id="cb-stat-total">…</span></span>
                    <span class="badge flex-shrink-0" style="color:#7c2d12;font-weight:700;background:#fed7aa;font-size:12px;"
                        title="Issues created in the last 30 days">L30 <span id="cb-stat-l30-issues">…</span></span>
                    <span class="badge flex-shrink-0" style="color:#7f1d1d;font-weight:700;background:#fecaca;font-size:12px;"
                        title="Total loss in the last 30 days">L30 Loss <span id="cb-stat-l30-loss">…</span></span>
                    <span class="badge flex-shrink-0" style="color:#581c87;font-weight:700;background:#f5d0fe;font-size:12px;"
                        title="Total loss across all chargeback issues">Loss <span id="cb-stat-loss">…</span></span>
                    <span class="badge flex-shrink-0" style="color:#064e3b;font-weight:700;background:#a7f3d0;font-size:12px;"
                        title="Total refund amount across all chargeback issues">Refund <span id="cb-stat-refund">…</span></span>
                    <input type="text" id="cb-search" class="form-control form-control-sm flex-shrink-0" style="width:160px;"
                        placeholder="Search" title="Search all columns. Same records as All Issues, filtered to the Chargeback department.">
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="chargeback-table-wrapper" style="height: calc(100vh - 150px); display: flex; flex-direction: column;">
                    <div id="chargeback-tabulator" style="flex: 1;"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Add / Edit modal --}}
    <div class="modal fade ai-ng" id="cb-issue-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <form id="cb-issue-form" novalidate>
                    <div class="modal-header ai-ng-header">
                        <span class="ai-ng-icon"><i class="bi bi-clipboard2-pulse"></i></span>
                        <h5 class="modal-title" id="cb-issue-modal-title">Add Chargeback Issue</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="cb-id" name="id">
                        <div id="cb-cases-container">
                            <div class="cb-case-block">
                                <div class="cb-case-head">
                                    <h6 class="cb-case-label">Case 1</h6>
                                    <button type="button" class="btn btn-sm cb-remove-case d-none">Remove</button>
                                </div>
                        <div class="ai-ng-grid">
                        <section class="ai-ng-card ai-ng-wide ai-ng-order">
                            <div class="ai-ng-head"><span><i class="bi bi-box-seam"></i>Order</span><label class="cb-dept" title="Department">Dept <input type="text" value="Chargeback" disabled aria-label="Department"></label></div>
                            <div class="row g-2">
                            <div class="col-sm-6 col-lg-4">
                                <label class="form-label">SKU <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="cb-sku" name="sku" data-field="sku">
                            </div>
                            <div class="col-sm-6 col-lg-4">
                                <label class="form-label">Parent</label>
                                <input type="text" class="form-control" id="cb-parent" name="parent" data-field="parent">
                            </div>
                            <div class="col-6 col-lg-2">
                                <label class="form-label">QTY <span class="text-danger">*</span></label>
                                <input type="number" step="any" class="form-control" id="cb-qty" name="qty" data-field="qty">
                            </div>
                            <div class="col-6 col-lg-2">
                                <label class="form-label">Order QTY</label>
                                <input type="text" class="form-control" id="cb-order_qty" name="order_qty" data-field="order_qty">
                            </div>
                            <div class="col-sm-6 col-lg-4">
                                <label class="form-label">Order # <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="cb-order_number" name="order_number" data-field="order_number">
                            </div>
                            <div class="col-6 col-sm-3 col-lg-2">
                                <label class="form-label">Marketplace 1</label>
                                <input type="text" class="form-control" id="cb-marketplace_1" name="marketplace_1" data-field="marketplace_1" list="cb-marketplace-datalist">
                            </div>
                            <div class="col-6 col-sm-3 col-lg-2">
                                <label class="form-label">Marketplace 2</label>
                                <input type="text" class="form-control" id="cb-marketplace_2" name="marketplace_2" data-field="marketplace_2" list="cb-marketplace-datalist">
                            </div>
                            <div class="col-6 col-sm-6 col-lg-2">
                                <label class="form-label">Refund Amount</label>
                                <input type="number" step="any" class="form-control" id="cb-refund_amount" name="refund_amount" data-field="refund_amount">
                            </div>
                            <div class="col-6 col-sm-6 col-lg-2">
                                <label class="form-label">Total Loss</label>
                                <input type="number" step="any" class="form-control" id="cb-total_loss" name="total_loss" data-field="total_loss">
                            </div>
                            </div>
                        </section>
                        <div class="ai-ng-col">
                        <section class="ai-ng-card ai-ng-issue">
                            <div class="ai-ng-head"><span><i class="bi bi-exclamation-diamond"></i>Issue</span></div>
                            <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label">What Happened</label>
                                <input type="text" class="form-control" id="cb-what_happened" name="what_happened" data-field="what_happened">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Close Note</label>
                                <input type="text" class="form-control" id="cb-close_note" name="close_note" data-field="close_note">
                            </div>
                            </div>
                        </section>
                        <section class="ai-ng-card ai-ng-action">
                            <div class="ai-ng-head"><span><i class="bi bi-lightning-charge"></i>Action</span></div>
                            <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label">Action 1</label>
                                <input type="text" class="form-control" id="cb-action_1" name="action_1" data-field="action_1">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Action 1 Remark</label>
                                <input type="text" class="form-control" id="cb-action_1_remark" name="action_1_remark" data-field="action_1_remark">
                            </div>
                            </div>
                        </section>
                        <section class="ai-ng-card ai-ng-img">
                            <div class="ai-ng-head"><span><i class="bi bi-images"></i>Images</span></div>
                            <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label">Image 1</label>
                                <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control cb-image-input" data-image="image_1">
                                <div class="cb-image-preview mt-1 small" data-preview="image_1"></div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Image 2</label>
                                <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control cb-image-input" data-image="image_2">
                                <div class="cb-image-preview mt-1 small" data-preview="image_2"></div>
                            </div>
                            </div>
                        </section>
                        </div>
                        <div class="ai-ng-col">
                        <section class="ai-ng-card ai-ng-cause">
                            <div class="ai-ng-head"><span><i class="bi bi-search"></i>Root Cause</span></div>
                            <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label">Root Cause Found</label>
                                <input type="text" class="form-control" id="cb-issue" name="issue" data-field="issue" list="cb-root-cause-found-datalist">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Issue Remark</label>
                                <input type="text" class="form-control" id="cb-issue_remark" name="issue_remark" data-field="issue_remark">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Root Cause Fixed</label>
                                <input type="text" class="form-control" id="cb-c_action_1" name="c_action_1" data-field="c_action_1" list="cb-root-cause-fixed-datalist">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Root Cause Fixed Remark</label>
                                <input type="text" class="form-control" id="cb-c_action_1_remark" name="c_action_1_remark" data-field="c_action_1_remark">
                            </div>
                            </div>
                        </section>
                        <section class="ai-ng-card ai-ng-ship">
                            <div class="ai-ng-head"><span><i class="bi bi-truck"></i>Shipping</span></div>
                            <div class="row g-2">
                            <div class="col-sm-6">
                                <label class="form-label">Tracking #</label>
                                <input type="text" class="form-control" id="cb-tracking_number" name="tracking_number" data-field="tracking_number">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label">Replacement Tracking</label>
                                <input type="text" class="form-control" id="cb-replacement_tracking" name="replacement_tracking" data-field="replacement_tracking">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Issue Link</label>
                                <input type="url" class="form-control" id="cb-issue_link" name="issue_link" data-field="issue_link">
                            </div>
                            </div>
                        </section>
                        </div>
                        </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm" id="cb-add-case" title="Add one block per chargeback case to save several issues at once.">
                            <i class="fa-solid fa-plus me-1"></i> Add another case
                        </button>
                        <p id="cb-multi-hint">Save several issues at once</p>
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="cb-save-btn">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <datalist id="cb-marketplace-datalist">
        @foreach (($marketplaces ?? collect()) as $mp)
            <option value="{{ $mp }}"></option>
        @endforeach
    </datalist>
    <datalist id="cb-root-cause-found-datalist"></datalist>
    <datalist id="cb-root-cause-fixed-datalist"></datalist>
@endsection
