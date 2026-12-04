@extends('layouts.vertical', ['title' => 'Amz Ads Audit', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .amz-ads-audit .tabulator .tabulator-header .tabulator-col {
            font-size: 0.8rem;
        }
        .amz-ads-audit .tabulator-row .tabulator-cell {
            font-size: 0.82rem;
        }
        #amz-ads-audit-toolbar {
            display: flex;
            flex-wrap: nowrap !important;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        #amzAdsAuditTypeFilter { flex: 0 0 auto; }
        #amzAdsAuditTypeFilter .btn {
            height: 31px;
            padding: .2rem .45rem;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
        }
        .amz-ads-audit .amz-ads-audit-badge {
            display: inline-flex;
            flex: 0 0 auto;
            align-items: center;
            gap: 0.35rem;
            border-radius: 6px;
            padding: .25rem .4rem;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.2;
            white-space: nowrap;
            color: #fff;
            cursor: pointer;
            user-select: none;
            border: 2px solid transparent;
        }
        .amz-ads-audit .amz-ads-audit-badge:hover {
            filter: brightness(1.08);
        }
        .amz-ads-audit .amz-ads-audit-badge.is-active {
            border-color: #0f172a;
            box-shadow: 0 0 0 2px rgba(15, 23, 42, 0.15);
        }
        .amz-ads-audit .amz-ads-audit-badge-red {
            background-color: #dc2626;
        }
        .amz-ads-audit .amz-ads-audit-badge-green {
            background-color: #16a34a;
        }
        .amz-ads-audit .amz-ads-audit-badge-amber {
            background-color: #d97706;
        }
        .amz-ads-audit .amz-ads-audit-badge .audit-dot {
            cursor: default;
            border-color: rgba(255, 255, 255, 0.6);
        }
        .amz-ads-audit .audit-dot {
            display: inline-block;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            cursor: pointer;
            border: 1px solid rgba(0, 0, 0, 0.15);
            vertical-align: middle;
        }
        .amz-ads-audit .audit-dot-red {
            background-color: #dc2626;
        }
        .amz-ads-audit .audit-dot-green {
            background-color: #16a34a;
        }
        .amz-ads-audit .audit-dot-amber {
            background-color: #d97706;
        }
        .amz-ads-audit .audit-dot-gray {
            background-color: #cbd5e1;
        }
        .amz-ads-audit .audit-history {
            font-size: 0.72rem;
            line-height: 1.3;
            text-align: left;
            white-space: normal;
        }
        .amz-ads-audit .audit-history .hist-row {
            border-bottom: 1px dashed #e9ecef;
            padding: 1px 0;
        }
        .amz-ads-audit .audit-history .hist-fixed-yes {
            color: #16a34a;
            font-weight: 600;
        }
        .amz-ads-audit .audit-history .hist-fixed-no {
            color: #dc2626;
            font-weight: 600;
        }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', ['sub_title' => 'Amz Ads', 'page_title' => 'Amz Ads Audit'])

    <div class="row amz-ads-audit">
        <div class="col-12">
            <div class="card">
                <div class="card-body p-2">
                    <div id="amz-ads-audit-toolbar">
                        <div class="amz-ads-audit-badge amz-ads-audit-badge-red" id="amzAdsAuditPendingWrap" data-status="pending" role="button" tabindex="0" aria-pressed="false" title="Pending: campaigns not audited in the last 30 days. Click to show only these; click again to clear.">
                            <span>Pending</span>
                            <span class="tabular-nums" id="amzAdsAuditPendingValue">0</span>
                        </div>
                        <div class="amz-ads-audit-badge amz-ads-audit-badge-green" id="amzAdsAuditAuditedWrap" data-status="audited" role="button" tabindex="0" aria-pressed="false" title="Audited: campaigns audited in the last 30 days. Click to show only these; click again to clear.">
                            <span>Audited</span>
                            <span class="tabular-nums" id="amzAdsAuditAuditedValue">0</span>
                        </div>
                        <div class="amz-ads-audit-badge amz-ads-audit-badge-green" id="amzAdsAuditGreenWrap" data-status="green" role="button" tabindex="0" aria-pressed="false" title="Green: campaigns that have any audit history. Click to show only these; click again to clear.">
                            <span>Green</span>
                            <span class="tabular-nums" id="amzAdsAuditGreenValue">0</span>
                        </div>
                        <div class="amz-ads-audit-badge amz-ads-audit-badge-amber" id="amzAdsAuditStaleWrap" data-status="stale" role="button" tabindex="0" aria-pressed="false" title="30 days ago: last audit is older than 30 days. Click to show only these; click again to clear.">
                            <span>30 days ago</span>
                            <span class="tabular-nums" id="amzAdsAuditStaleValue">0</span>
                        </div>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Filter by ad type" id="amzAdsAuditTypeFilter">
                            <button type="button" class="btn btn-primary" data-adtype="ALL">All</button>
                            <button type="button" class="btn btn-outline-primary" data-adtype="KW" title="Keyword targeting campaigns">KW</button>
                            <button type="button" class="btn btn-outline-primary" data-adtype="PT" title="Product targeting campaigns (campaign name ends with PT)">PT</button>
                        </div>
                    </div>
                    <div id="amzAdsAuditTable"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Audit submit modal --}}
    <div class="modal fade" id="amzAdsAuditModal" tabindex="-1" aria-labelledby="amzAdsAuditModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title" id="amzAdsAuditModalLabel">Audit Campaign</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2" id="amzAdsAuditModalCampaign"></p>
                    <input type="hidden" id="amzAdsAuditCampaignId">
                    <input type="hidden" id="amzAdsAuditCampaignName">
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="amzAdsAuditFixed">
                        <label class="form-check-label fw-semibold" for="amzAdsAuditFixed">Fixed?</label>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold mb-1" for="amzAdsAuditDetails">Details <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="amzAdsAuditDetails" rows="3" placeholder="What was checked / done?"></textarea>
                    </div>
                    <p class="small text-danger mb-0 d-none" id="amzAdsAuditError"></p>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-sm btn-primary" id="amzAdsAuditSaveBtn">Submit</button>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script')
    <script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
    <script>
        (function () {
            var auditDataUrl = @json(route('amazon.ads.audit.data'));
            var auditSaveUrl = @json(route('amazon.ads.audit.save'));
            var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

            function esc(str) {
                return String(str == null ? '' : str)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }

            function fmtPct(v) {
                if (v === null || v === undefined || v === '') { return '<span class="text-muted">--</span>'; }
                return '<span class="fw-semibold">' + Number(v).toFixed(2) + '%</span>';
            }

            function fmtMoney(v) {
                if (v === null || v === undefined || v === '') { return '<span class="text-muted">--</span>'; }
                return '<span class="fw-semibold">$' + Number(v).toFixed(2) + '</span>';
            }

            function renderHistory(list) {
                if (!list || !list.length) { return '<span class="text-muted">No history</span>'; }
                return '<div class="audit-history">' + list.map(function (h) {
                    var cls = h.fixed ? 'hist-fixed-yes' : 'hist-fixed-no';
                    var txt = h.fixed ? 'Fixed' : 'Not fixed';
                    return '<div class="hist-row"><span class="text-muted">' + esc(h.created_at || '') + '</span> · '
                        + '<span class="' + cls + '">' + txt + '</span> · ' + esc(h.details || '') + '</div>';
                }).join('') + '</div>';
            }

            var table = new Tabulator('#amzAdsAuditTable', {
                ajaxURL: auditDataUrl,
                ajaxResponse: function (url, params, response) {
                    return (response && Array.isArray(response.data)) ? response.data : (response || []);
                },
                height: 'calc(100vh - 170px)',
                layout: 'fitColumns',
                pagination: true,
                paginationSize: 50,
                paginationSizeSelector: [25, 50, 100, 250, 500],
                paginationCounter: 'rows',
                placeholder: 'No campaigns',
                columns: [
                    { title: 'Campaign', field: 'campaign_name', headerFilter: 'input', widthGrow: 3, tooltip: true, formatter: function (c) { return esc(c.getValue()); } },
                    { title: 'SPL30', field: 'spl30', hozAlign: 'center', headerHozAlign: 'center', width: 90, formatter: function (c) { var v = c.getValue(); return (v === null || v === undefined || v === '') ? '<span class="text-muted">--</span>' : '<span class="fw-semibold">' + Number(v).toLocaleString('en-US') + '</span>'; } },
                    { title: 'Cvr', field: 'cvr', hozAlign: 'center', headerHozAlign: 'center', width: 90, formatter: function (c) { return fmtPct(c.getValue()); } },
                    { title: 'CPC L30', field: 'cpc', hozAlign: 'center', headerHozAlign: 'center', width: 100, formatter: function (c) { return fmtMoney(c.getValue()); } },
                    { title: 'ACOS', field: 'acos', hozAlign: 'center', headerHozAlign: 'center', width: 90, formatter: function (c) { return fmtPct(c.getValue()); } },
                    {
                        title: 'Link', field: 'link', headerSort: false, hozAlign: 'center', headerHozAlign: 'center', width: 70,
                        formatter: function (c) {
                            return '<a href="' + esc(c.getValue()) + '" target="_blank" rel="noopener" title="Open in Amz Ads"><i class="fa fa-external-link-alt"></i></a>';
                        }
                    },
                    {
                        title: 'Status', field: 'dot', headerSort: true, hozAlign: 'center', headerHozAlign: 'center', width: 80,
                        formatter: function (c) {
                            var d = c.getData();
                            var cls = d.dot === 'green' ? 'audit-dot-green' : 'audit-dot-red';
                            var title = d.dot === 'green'
                                ? ('Audited ' + (d.latest_audit_at || '') + ' (within 30 days). Click to add an audit.')
                                : 'Not audited in the last 30 days. Click to add an audit.';
                            return '<span class="audit-dot ' + cls + '" title="' + esc(title) + '"></span>';
                        },
                        cellClick: function (e, cell) {
                            openAuditModal(cell.getData());
                        }
                    },
                    {
                        title: 'Green', field: 'green', headerSort: true, hozAlign: 'center', headerHozAlign: 'center', width: 80,
                        formatter: function (c) {
                            var d = c.getData();
                            var hasHistory = d.green === 'green';
                            var cls = hasHistory ? 'audit-dot-green' : 'audit-dot-gray';
                            var title = hasHistory
                                ? ('Has audit history' + (d.latest_audit_at ? (' (last ' + d.latest_audit_at + ')') : '') + '.')
                                : 'No audit history yet.';
                            return '<span class="audit-dot ' + cls + '" title="' + esc(title) + '"></span>';
                        }
                    },
                    {
                        title: '30 days ago', field: 'stale', headerSort: true, hozAlign: 'center', headerHozAlign: 'center', width: 170,
                        formatter: function (c) {
                            var d = c.getData();
                            if (!d.stale) { return '<span class="text-muted">—</span>'; }
                            var when = d.latest_audit_at || '';
                            return '<span class="audit-dot audit-dot-amber" title="' + esc('Last audit ' + when + ' (older than 30 days).') + '"></span>'
                                + (when ? ' <span class="small">' + esc(when) + '</span>' : '');
                        }
                    },
                    { title: 'History', field: 'history', headerSort: false, widthGrow: 3, formatter: function (c) { return renderHistory(c.getValue()); } }
                ]
            });

            var adTypeFilter = 'ALL';
            var statusFilter = '';

            // Classify a campaign from its name: PT = name ends with " PT" (product targeting), else KW.
            function adTypeFromName(name) {
                var n = String(name == null ? '' : name).replace(/\s+/g, ' ').trim().toUpperCase().replace(/\.+$/, '');
                return /\sPT$/.test(n) ? 'PT' : 'KW';
            }

            function rowMatchesAdType(data) {
                if (adTypeFilter === 'ALL') { return true; }
                return adTypeFromName(data.campaign_name) === adTypeFilter;
            }

            function rowMatchesStatus(data) {
                if (!statusFilter) { return true; }
                if (statusFilter === 'pending') { return data.dot !== 'green'; }
                if (statusFilter === 'audited') { return data.dot === 'green'; }
                if (statusFilter === 'green') { return data.green === 'green'; }
                if (statusFilter === 'stale') { return !!data.stale; }
                return true;
            }

            function applyFilters() {
                if (adTypeFilter === 'ALL' && !statusFilter) {
                    // Clears programmatic filters only; the Campaign header filter is unaffected.
                    table.clearFilter();
                } else {
                    table.setFilter(function (data) {
                        return rowMatchesAdType(data) && rowMatchesStatus(data);
                    });
                }
            }

            function syncStatusBadgeState() {
                document.querySelectorAll('.amz-ads-audit-badge[data-status]').forEach(function (el) {
                    var on = el.getAttribute('data-status') === statusFilter;
                    el.classList.toggle('is-active', on);
                    el.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
            }

            function updatePending() {
                // Counts follow All / KW / PT only, so clicking a status badge does not shrink the numbers.
                var rows = table.getData();
                var pending = 0, audited = 0, green = 0, stale = 0;
                rows.forEach(function (r) {
                    if (!r || !rowMatchesAdType(r)) { return; }
                    if (r.dot === 'green') { audited++; } else { pending++; }
                    if (r.green === 'green') { green++; }
                    if (r.stale) { stale++; }
                });
                var pEl = document.getElementById('amzAdsAuditPendingValue');
                if (pEl) { pEl.textContent = Number(pending).toLocaleString('en-US'); }
                var aEl = document.getElementById('amzAdsAuditAuditedValue');
                if (aEl) { aEl.textContent = Number(audited).toLocaleString('en-US'); }
                var gEl = document.getElementById('amzAdsAuditGreenValue');
                if (gEl) { gEl.textContent = Number(green).toLocaleString('en-US'); }
                var sEl = document.getElementById('amzAdsAuditStaleValue');
                if (sEl) { sEl.textContent = Number(stale).toLocaleString('en-US'); }
                syncStatusBadgeState();
            }
            table.on('dataProcessed', updatePending);
            table.on('dataFiltered', updatePending);

            // Ad-type filter (All / KW / PT) derived from the campaign name.
            (function () {
                var wrap = document.getElementById('amzAdsAuditTypeFilter');
                if (!wrap) { return; }
                wrap.addEventListener('click', function (e) {
                    var btn = e.target.closest('button[data-adtype]');
                    if (!btn) { return; }
                    adTypeFilter = btn.getAttribute('data-adtype') || 'ALL';

                    wrap.querySelectorAll('button[data-adtype]').forEach(function (b) {
                        var active = b === btn;
                        b.classList.toggle('btn-primary', active);
                        b.classList.toggle('btn-outline-primary', !active);
                    });

                    applyFilters();
                    updatePending();
                });
            })();

            // Status badges filter the grid (toggle off by clicking the same badge again).
            (function () {
                function setStatus(next) {
                    statusFilter = (statusFilter === next) ? '' : next;
                    applyFilters();
                    updatePending();
                }
                document.querySelectorAll('.amz-ads-audit-badge[data-status]').forEach(function (el) {
                    el.addEventListener('click', function () {
                        setStatus(el.getAttribute('data-status') || '');
                    });
                    el.addEventListener('keydown', function (e) {
                        if (e.key !== 'Enter' && e.key !== ' ') { return; }
                        e.preventDefault();
                        setStatus(el.getAttribute('data-status') || '');
                    });
                });
            })();

            function openAuditModal(row) {
                document.getElementById('amzAdsAuditCampaignId').value = row.campaign_id || '';
                document.getElementById('amzAdsAuditCampaignName').value = row.campaign_name || '';
                document.getElementById('amzAdsAuditModalCampaign').textContent = row.campaign_name || row.campaign_id || '';
                document.getElementById('amzAdsAuditFixed').checked = false;
                document.getElementById('amzAdsAuditDetails').value = '';
                var err = document.getElementById('amzAdsAuditError');
                err.classList.add('d-none');
                err.textContent = '';
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('amzAdsAuditModal')).show();
                }
            }

            document.getElementById('amzAdsAuditSaveBtn').addEventListener('click', function () {
                var btn = this;
                var err = document.getElementById('amzAdsAuditError');
                var cid = document.getElementById('amzAdsAuditCampaignId').value;
                var cname = document.getElementById('amzAdsAuditCampaignName').value;
                var fixed = document.getElementById('amzAdsAuditFixed').checked;
                var details = (document.getElementById('amzAdsAuditDetails').value || '').trim();

                if (!details) {
                    err.textContent = 'Details is required.';
                    err.classList.remove('d-none');
                    return;
                }
                err.classList.add('d-none');
                btn.disabled = true;

                fetch(auditSaveUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ campaign_id: cid, campaign_name: cname, fixed: fixed ? 1 : 0, details: details })
                }).then(function (res) {
                    return res.json().then(function (b) { return { ok: res.ok, body: b }; });
                }).then(function (out) {
                    btn.disabled = false;
                    if (out.ok && out.body && out.body.ok) {
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('amzAdsAuditModal')).hide();
                        table.setData(auditDataUrl).then(function () {
                            applyFilters();
                            updatePending();
                        });
                    } else {
                        var msg = 'Failed to save.';
                        if (out.body && out.body.errors) {
                            msg = Object.values(out.body.errors).map(function (a) { return a.join(' '); }).join(' ');
                        } else if (out.body && out.body.message) {
                            msg = out.body.message;
                        }
                        err.textContent = msg;
                        err.classList.remove('d-none');
                    }
                }).catch(function () {
                    btn.disabled = false;
                    err.textContent = 'Failed to save.';
                    err.classList.remove('d-none');
                });
            });
        })();
    </script>
@endsection
