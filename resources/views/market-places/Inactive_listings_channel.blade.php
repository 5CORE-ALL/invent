@extends('layouts.vertical', ['title' => 'Inactive Listing ' . $channelName, 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        .tabulator-paginator label { margin-right: 5px; }
        .badge-mmc-stat {
            font-size: 1.2rem !important;
            line-height: 1.35;
            padding: 0.65rem 1.1rem !important;
            border-radius: 0.35rem !important;
            font-weight: 700;
        }
        .sku-cell {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .copy-sku-btn {
            border: 0;
            background: transparent;
            color: #6c757d;
            padding: 0;
            cursor: pointer;
        }
        .copy-sku-btn:hover { color: #0d6efd; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Inactive Listing ' . $channelName,
        'sub_title'  => '',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-3">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <a href="{{ url('/inactive-listings') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left me-1"></i> Inactive Listings Compliance
                    </a>
                    <span class="badge bg-warning text-dark badge-mmc-stat" title="CP Master child SKUs inactive on this marketplace (0 Inv excluded)">
                        Inactive Child SKUs: <span id="ilc-child-count">0</span>
                    </span>
                    <span class="badge bg-secondary badge-mmc-stat" title="Inactive parent listings">
                        Parent: <span id="ilc-parent-count">0</span>
                    </span>
                    <span class="badge bg-dark badge-mmc-stat" title="All inactive rows on this page">
                        Rows: <span id="ilc-row-count">0</span>
                    </span>
                    <button type="button" id="ilc-sync-btn" class="btn btn-sm btn-primary" title="Pull current marketplace listing statuses and rebuild this page">
                        <i class="fas fa-sync-alt me-1"></i> Sync
                    </button>
                    <span class="text-muted small" id="ilc-sync-meta"></span>
                    <span class="text-muted small">{{ $channelName }} — listed but not live on this marketplace, and Active with stock in CP Master.</span>
                    @if (!empty($listingsUrl))
                        <a href="{{ $listingsUrl }}" class="btn btn-sm btn-outline-primary">Open marketplace listings</a>
                    @endif
                    @if (!empty($plsApi))
                        @if (!empty($plsApi['connected']))
                            <span class="badge bg-success" title="{{ $plsApi['message'] ?? '' }}">API connected{{ !empty($plsApi['shop']) ? ' — '.$plsApi['shop'] : '' }}</span>
                        @else
                            <span class="badge bg-danger" title="{{ $plsApi['message'] ?? '' }}">API off</span>
                        @endif
                    @endif
                    <button type="button" id="ilc-export-btn" class="btn btn-sm btn-success ms-auto" title="Export CSV">
                        <i class="fas fa-file-excel me-1"></i> Export
                    </button>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div class="p-2 bg-light border-bottom d-flex align-items-center flex-wrap gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Inventory filter" id="ilc-inv-filter">
                        <button type="button" class="btn btn-outline-primary active" data-inv="pos" title="Inactive SKUs that have inventory">Inv &gt; 0</button>
                        <button type="button" class="btn btn-outline-primary" data-inv="zero" title="Inactive SKUs with 0 inventory">Inv = 0</button>
                        <button type="button" class="btn btn-outline-primary" data-inv="all" title="All inactive SKUs">All</button>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Type filter" id="ilc-kind-filter">
                        <button type="button" class="btn btn-outline-secondary" data-kind="parent" title="Parent listings only">Parent</button>
                        <button type="button" class="btn btn-outline-secondary" data-kind="child" title="Child SKUs only">Child</button>
                        <button type="button" class="btn btn-outline-secondary active" data-kind="all" title="Parents and children">All</button>
                    </div>
                    <input type="text" id="ilc-search" class="form-control form-control-sm" style="max-width: 420px;" placeholder="Search parent, SKU, or status...">
                </div>
                <div id="ilc-table" style="height: calc(100vh - 300px);"></div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
    let ilcTable = null;
    let ilcInvMode = 'pos';
    let ilcLoadSeq = 0;
    const ilcDataUrl = @json(url('/inactive-listings/channel/' . $channelSlug . '/data'));
    let ilcSyncPolling = false;
    const ilcSyncUrl = @json(route('inactive.listings.sync'));
    const ilcSyncStatusUrl = @json(route('inactive.listings.sync.status'));
    const ilcCsrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function formatIlcSyncTime(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) return '';
        return d.toLocaleString();
    }

    function setIlcSyncMeta(status) {
        const el = document.getElementById('ilc-sync-meta');
        if (!el || !status) return;
        const state = String(status.status || 'idle');
        if (state === 'running') {
            el.textContent = 'Syncing listing statuses…';
            return;
        }
        const when = formatIlcSyncTime(status.finished_at || status.started_at);
        el.textContent = when ? ('Last sync: ' + when) : '';
    }

    function setIlcSyncBusy(busy, label) {
        const $btn = $('#ilc-sync-btn');
        $btn.prop('disabled', busy);
        $btn.html(busy
            ? '<span class="spinner-border spinner-border-sm me-1"></span>' + (label || 'Syncing…')
            : '<i class="fas fa-sync-alt me-1"></i> Sync');
    }

    function pollIlcSync() {
        if (ilcSyncPolling) return;
        ilcSyncPolling = true;
        setIlcSyncBusy(true, 'Syncing…');
        const startedAt = Date.now();
        const timer = setInterval(function() {
            $.getJSON(ilcSyncStatusUrl).done(function(res) {
                const status = (res && res.status) ? res.status : {};
                setIlcSyncMeta(status);
                if (String(status.status || '') === 'running') {
                    return;
                }
                clearInterval(timer);
                ilcSyncPolling = false;
                if (String(status.status || '') === 'failed') {
                    setIlcSyncBusy(false);
                    alert(status.message || 'Sync failed.');
                    return;
                }
                window.location.reload();
            }).fail(function() {
                if (Date.now() - startedAt > 40 * 60 * 1000) {
                    clearInterval(timer);
                    ilcSyncPolling = false;
                    setIlcSyncBusy(false);
                    alert('Sync status check failed. Refresh the page.');
                }
            });
        }, 3000);
    }

    function startIlcSync() {
        setIlcSyncBusy(true, 'Starting…');
        $.ajax({
            url: ilcSyncUrl,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': ilcCsrf },
            dataType: 'json'
        }).done(function(res) {
            const status = (res && res.status) ? res.status : {};
            setIlcSyncMeta(status);
            pollIlcSync();
        }).fail(function(xhr) {
            setIlcSyncBusy(false);
            alert((xhr.responseJSON && xhr.responseJSON.message) || 'Could not start sync.');
        });
    }

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function copySku(btn) {
        const sku = btn.getAttribute('data-sku') || '';
        if (!sku || !navigator.clipboard) return;
        navigator.clipboard.writeText(sku).then(function () {
            btn.classList.add('is-copied');
            setTimeout(function () { btn.classList.remove('is-copied'); }, 800);
        });
    }

    // Parent / Child / All + the search box, applied together.
    let ilcKind = 'all';
    function ilcApplyFilters() {
        if (!ilcTable) return;
        const q = String($('#ilc-search').val() || '').trim().toLowerCase();
        if (!q && ilcKind === 'all') {
            ilcTable.clearFilter(true);
            return;
        }
        ilcTable.setFilter(function (row) {
            const kind = String(row.kind || 'child') === 'parent' ? 'parent' : 'child';
            if (ilcKind !== 'all' && kind !== ilcKind) return false;
            if (!q) return true;
            return String(row.parent || '').toLowerCase().includes(q)
                || String(row.sku || '').toLowerCase().includes(q)
                || String(row.channel_sku || '').toLowerCase().includes(q)
                || String(row.status || '').toLowerCase().includes(q)
                || String(row.state || '').toLowerCase().includes(q)
                || String(row.kind || '').toLowerCase().includes(q);
        });
    }

    function ilcFetch(inv) {
        return $.getJSON(ilcDataUrl, inv === 'zero' ? { inv: 'zero' } : {}).then(function (res) {
            return (res && res.data) ? res.data : [];
        });
    }

    // mode: 'pos' = Inv > 0, 'zero' = Inv = 0, 'all' = both
    function ilcLoad(mode) {
        ilcInvMode = mode;
        const seq = ++ilcLoadSeq;
        const $btns = $('#ilc-inv-filter button');
        $btns.removeClass('active').filter('[data-inv="' + mode + '"]').addClass('active');
        $btns.prop('disabled', true);
        const jobs = mode === 'all' ? [ilcFetch('pos'), ilcFetch('zero')] : [ilcFetch(mode)];
        $.when.apply($, jobs).done(function () {
            if (seq !== ilcLoadSeq) return;
            let rows = [];
            Array.prototype.slice.call(arguments).forEach(function (part) { rows = rows.concat(part || []); });
            if (mode === 'all') {
                const seen = {};
                rows = rows.filter(function (r) {
                    const k = String(r.sku || '').toUpperCase();
                    if (seen[k]) return false;
                    seen[k] = true;
                    return true;
                });
            }
            const child = rows.filter(function (r) { return String(r.kind || '') !== 'parent'; }).length;
            $('#ilc-child-count').text(child.toLocaleString('en-US'));
            $('#ilc-parent-count').text((rows.length - child).toLocaleString('en-US'));
            $('#ilc-row-count').text(rows.length.toLocaleString('en-US'));
            ilcTable.setData(rows);
        }).fail(function () {
            if (seq === ilcLoadSeq) {
                ilcTable.clearData();
                alert('Could not load the SKUs. Refresh the page.');
            }
        }).always(function () {
            if (seq === ilcLoadSeq) $btns.prop('disabled', false);
        });
    }

    $(document).ready(function() {
        ilcTable = new Tabulator("#ilc-table", {
            layout: "fitDataStretch",
            pagination: true,
            paginationSize: 100,
            paginationSizeSelector: [25, 50, 100, 200, 500, true],
            initialSort: [{ column: "parent", dir: "asc" }, { column: "sku", dir: "asc" }],
            placeholder: "No inactive listings for this marketplace.",
            columns: [
                {
                    title: "Parent",
                    field: "parent",
                    minWidth: 180,
                    headerFilter: "input",
                    headerTooltip: "Parent SKU from Product Master",
                },
                {
                    title: "Sku",
                    field: "sku",
                    minWidth: 200,
                    headerFilter: "input",
                    headerTooltip: "Child / variation SKU (or parent placeholder)",
                    formatter: function(cell) {
                        const sku = String(cell.getValue() || '').trim();
                        if (!sku) return '';
                        const safe = escapeHtml(sku);
                        return `<span class="sku-cell"><span>${safe}</span><button type="button" class="copy-sku-btn" data-sku="${safe}" title="Copy SKU" onclick="copySku(this)"><i class="fas fa-copy"></i></button></span>`;
                    },
                },
                {
                    title: "INV",
                    field: "inv",
                    width: 110,
                    hozAlign: "center",
                    sorter: "number",
                    headerTooltip: "Shopify inventory",
                    formatter: function(cell) {
                        return Number(cell.getValue() || 0).toLocaleString('en-US');
                    },
                },
                {
                    title: "Inactive",
                    field: "status",
                    width: 160,
                    hozAlign: "center",
                    headerFilter: "list",
                    headerFilterParams: { values: true, clearable: true },
                    headerTooltip: "Seller-platform listing status (inactive)",
                    formatter: function(cell) {
                        const row = cell.getRow().getData() || {};
                        const v = String(cell.getValue() || row.state || 'Inactive');
                        const lower = v.toLowerCase();
                        let cls = 'bg-dark';
                        if (lower === 'pending') cls = 'bg-warning text-dark';
                        else if (lower.indexOf('mismatch') !== -1) cls = 'bg-danger';
                        else if (lower === 'inactive' || lower === '') cls = 'bg-dark';
                        return `<span class="badge ${cls}">${escapeHtml(v || 'Inactive')}</span>`;
                    },
                },
                {
                    title: @json($channelInvLabel ?? 'Channel Inv'),
                    field: "channel_inv",
                    width: 130,
                    hozAlign: "center",
                    sorter: "number",
                    formatter: function(cell) {
                        return Number(cell.getValue() || 0).toLocaleString('en-US');
                    },
                },
                {
                    title: "Type",
                    field: "kind",
                    width: 110,
                    hozAlign: "center",
                    headerFilter: "list",
                    headerFilterParams: { values: { parent: "Parent", child: "Child" }, clearable: true },
                    formatter: function(cell) {
                        const v = String(cell.getValue() || 'child');
                        if (v === 'parent') {
                            return '<span class="badge bg-dark">Parent</span>';
                        }
                        return '<span class="badge bg-primary">Child</span>';
                    },
                },
            ],
        });

        $('#ilc-sync-btn').on('click', startIlcSync);
        $('#ilc-inv-filter').on('click', 'button', function () {
            const mode = $(this).attr('data-inv');
            if (mode !== ilcInvMode) ilcLoad(mode);
        });
        ilcTable.on('tableBuilt', function () { ilcLoad(ilcInvMode); });
        $.getJSON(ilcSyncStatusUrl).done(function(res) {
            const status = (res && res.status) ? res.status : {};
            setIlcSyncMeta(status);
            if (String(status.status || '') === 'running') {
                pollIlcSync();
            }
        });

        $('#ilc-search').on('input', ilcApplyFilters);
        $('#ilc-kind-filter').on('click', 'button', function () {
            ilcKind = $(this).attr('data-kind');
            $('#ilc-kind-filter button').removeClass('active').filter('[data-kind="' + ilcKind + '"]').addClass('active');
            ilcApplyFilters();
        });

        $('#ilc-export-btn').on('click', function() {
            if (!ilcTable) return;
            const slug = @json($channelSlug);
            const stamp = new Date().toISOString().slice(0, 10);
            ilcTable.download("csv", `inactive_listings_${slug}_${stamp}.csv`, {
                bom: true,
            });
        });
    });
</script>
@endsection
