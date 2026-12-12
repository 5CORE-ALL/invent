@extends('layouts.vertical', ['title' => 'Tiktok 1 shop GMV', 'sidenav' => 'condensed'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <style>
        /* one compact row (scrolls sideways on very narrow screens instead of wrapping to a 2nd row) */
        .tt-summary-row { flex-wrap: nowrap; white-space: nowrap; gap: .3rem !important; overflow-x: auto; }
        .tt-summary-row .badge {
            flex: 0 0 auto; font-weight: bold; color: #fff;
            font-size: .68rem !important;
            padding: .35rem .45rem !important;
        }
        .tt-summary-row .btn { flex: 0 0 auto; padding: .15rem .4rem; }
        .tt-summary-row input.form-control { flex: 0 1 140px !important; min-width: 90px; width: auto !important; }
        .tt-summary-row .badge.bg-warning { color: #000; }
        /* ── Summary cards: Yesterday | L30 Enabled | L30 All | Projected (same look as /facebook-all-ads-sheet) ── */
        .ttc-cards { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: .5rem; align-items: start; }
        .ttc-card { grid-column: span 3; min-width: 0; border-radius: 12px; padding: .55rem .6rem .65rem;
            background: #fef9c3; border: 1px solid #facc15; box-shadow: 0 1px 2px rgba(15, 23, 42, .06); }
        .ttc-card--enabled { background: #dcfce7; border-color: #4ade80; }
        .ttc-card--enabled .ttc-card-title { color: #166534; }
        .ttc-card-title { font-size: .68rem; font-weight: 800; letter-spacing: .04em; text-transform: uppercase;
            line-height: 1; margin: 0 0 .35rem; color: #854d0e; }
        .ttc-tiles { display: grid; gap: .4rem; align-items: stretch; grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .ttc-tile { display: inline-flex; flex-wrap: wrap; align-items: center; justify-content: center; text-align: center;
            column-gap: 4px; width: 100%; min-width: 0; min-height: 36px; box-sizing: border-box; overflow-wrap: anywhere;
            font-size: clamp(.68rem, .62vw + .28rem, .78rem); font-weight: 700; line-height: 1.25;
            padding: .3rem .4rem; border-radius: .375rem; background: #fff; color: #111827; border: 1px solid #e5e7eb; }
        .ttc-tile > .ttc-val { font-size: 1.08em; font-weight: 800; white-space: nowrap; }
        .ttc-tile--count  { background: #475569; color: #fff; border-color: #334155; }
        .ttc-tile--active { background: #16a34a; color: #fff; border-color: #15803d; }
        .ttc-tile--ads { grid-column: 1 / -1; background: #e0f2fe; color: #075985; border-color: #7dd3fc; }
        .ttc-tile.ttc-cmp-better { background: #22c55e; color: #052e16; border-color: #16a34a; }
        .ttc-tile.ttc-cmp-worse  { background: #ef4444; color: #fff; border-color: #dc2626; }
        #tt-hist-modal.modal { --tz-modal-width: 100%; --tz-modal-margin: 0.5rem 0; padding-left: 0 !important; padding-right: 0 !important; }
        #tt-hist-modal .modal-dialog { width: 100% !important; max-width: none !important; margin: 0.5rem 0 0 0 !important; }
        #tt-hist-modal .modal-content { border-radius: 0; width: 100%; max-width: 100%; }
        .ttc-tile.ttc-hist { cursor: pointer; }
        .ttc-tile.ttc-hist:hover { box-shadow: 0 2px 6px rgba(15, 23, 42, .2); }
        .ttc-tile .summary-trend-dot.same-updated { background: #eab308 !important; }
        @media (max-width: 1399.98px) { .ttc-card { grid-column: span 6; } }
        @media (max-width: 991.98px)  { .ttc-card { grid-column: span 12; } }
        @media (max-width: 575.98px)  { .ttc-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Tiktok 1 shop GMV',
        'sub_title'  => 'Campaign performance from TikTok Ads Manager',
    ])

    <div class="row">
        <div class="card shadow-sm">
            <div class="card-body py-2">
                {{-- data-tcb-toolbar: the Columns button joins this row (right after the Sbgt Rule button) --}}
                <div class="d-flex align-items-center gap-2 tt-summary-row" data-tcb-toolbar>
                    <div class="btn-group" role="group" id="tt-range" style="flex:0 0 auto;">
                        <button type="button" class="btn btn-sm btn-primary" data-range="L30">L30</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-range="L7">L7</button>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-range="L1">L1</button>
                    </div>
                    <span class="badge bg-primary fs-6 p-2" id="tt-b-campaigns">CAMPAIGNS: 0</span>
                    <span class="badge bg-info fs-6 p-2" id="tt-b-cost">COST: $0.00</span>
                    <span class="badge bg-success fs-6 p-2" id="tt-b-growth">GROWTH INVESTMENT: $0.00</span>
                    <span class="badge bg-secondary fs-6 p-2" id="tt-b-orders">SKU ORDERS: 0</span>
                    <span class="badge bg-dark fs-6 p-2" id="tt-b-rev">GROSS REVENUE: $0.00</span>
                    <span class="badge bg-danger fs-6 p-2" id="tt-b-acos">ACOS: -</span>
                    <span class="badge bg-warning fs-6 p-2" id="tt-b-roi">ROI: -</span>
                    <span class="text-muted ms-1" id="tt-period-icon" data-bs-toggle="tooltip" title="" style="cursor:help;">
                        <i class="fas fa-circle-info"></i>
                    </span>
                    <input type="text" id="tt-f-name" class="form-control form-control-sm ms-2"
                           placeholder="Campaign name…" autocomplete="off">
                    <input type="text" id="tt-f-id" class="form-control form-control-sm"
                           placeholder="Campaign ID…" autocomplete="off">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="tt-csv" title="Export CSV">
                        <i class="fas fa-file-export"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="tt-rule-btn" title="Sbgt rule: L30 ACOS % + spend → suggested budget">
                        <i class="fas fa-sliders-h me-1"></i>Sbgt Rule
                    </button>
                    {{-- Visible only while the Sbgt rule is ON. Queues Sbgt as the TikTok daily budget of every campaign where it differs. --}}
                    <button type="button" class="btn btn-sm btn-success d-none" id="tt-push-all" title="Push Sbgt to TikTok as the daily budget of every listed campaign where it differs">
                        <i class="fas fa-upload me-1"></i>Push Sbgt <span class="badge bg-light text-dark ms-1" id="tt-push-all-n">0</span>
                    </button>
                    {{-- Auto Push: while ON, every 30 min the server queues Sbgt as the TikTok daily budget (needs the Sbgt rule ON). Default OFF. --}}
                    <div class="form-check form-switch mb-0 ms-1 d-flex align-items-center gap-2" title="While ON, Sbgt is pushed to TikTok as the daily budget automatically (every 30 min). Needs the Sbgt rule ON.">
                        <input class="form-check-input" type="checkbox" role="switch" id="tt-auto-push" @checked($autoPushOn ?? false)>
                        <label class="form-check-label fw-bold small mb-0" for="tt-auto-push">Auto Push
                            <span id="tt-auto-push-txt" class="badge {{ ($autoPushOn ?? false) ? 'bg-success' : 'bg-secondary' }}">{{ ($autoPushOn ?? false) ? 'ON' : 'OFF' }}</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="card-body py-1 border-top">
                <div class="ttc-cards" id="tt-cards"></div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div id="tt-table" style="height: max(360px, calc(100vh - 470px));"></div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="tt-camp-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:96vw;">
            <div class="modal-content" style="height:92vh;">
                <div class="modal-header py-2">
                    <div>
                        <h6 class="modal-title mb-1" id="tt-camp-title">Campaign</h6>
                        <div class="d-flex flex-wrap gap-1" id="tt-camp-badges"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" style="min-height:0;">
                    <div id="tt-camp-creatives" style="height:calc(92vh - 120px);"></div>
                </div>
            </div>
        </div>
    </div>
    {{-- Rolling history of one summary badge (click a badge) — same modal as /facebook-all-ads-sheet --}}
    <div class="modal fade p-0" id="tt-hist-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog shadow-none m-0 mx-0">
            <div class="modal-content">
                <div class="modal-header py-2" style="background:#0d6efd;color:#fff;">
                    <h6 class="modal-title fw-bold">
                        <i class="fas fa-chart-line me-1"></i>
                        <span id="tt-hist-title">Trend</span>
                    </h6>
                    <div class="ms-auto d-flex align-items-center gap-2">
                        <select id="tt-hist-range" class="form-select form-select-sm" style="width:120px;">
                            <option value="7">7 Days</option>
                            <option value="30" selected>30 Days</option>
                            <option value="31">31 Days</option>
                            <option value="32">32 Days</option>
                            <option value="35">35 Days</option>
                            <option value="60">60 Days</option>
                            <option value="90">90 Days</option>
                            <option value="0">Lifetime</option>
                        </select>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                </div>
                <div class="modal-body p-0">
                    <div class="d-flex">
                        <div style="flex:1; min-height:300px; padding:8px;">
                            <canvas id="tt-hist-canvas"></canvas>
                            <p class="text-center text-muted small mb-0 d-none" id="tt-hist-empty">
                                No history available for this metric in the selected window.
                            </p>
                        </div>
                        <div style="width:120px; border-left:1px solid #dee2e6; padding:14px 10px; text-align:center; font-family:'Inter',system-ui,sans-serif;">
                            <div class="small text-uppercase fw-bold" style="color:#dc3545;">Highest</div>
                            <div class="fs-5 fw-bold" id="tt-hist-hi">—</div>
                            <hr class="my-2">
                            <div class="small text-uppercase fw-bold" style="color:#6c757d;">Median</div>
                            <div class="fs-5 fw-bold" id="tt-hist-med">—</div>
                            <hr class="my-2">
                            <div class="small text-uppercase fw-bold" style="color:#198754;">Lowest</div>
                            <div class="fs-5 fw-bold" id="tt-hist-lo">—</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="tt-video-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="tt-video-modal-title">Creative</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="tt-video-detail"></div>
            </div>
        </div>
    </div>
    {{-- Sbgt rule editor (same layout as /facebook-all-ads-sheet). Stored in the TikTok table `tiktok_sbgt_rules`
         (key "tiktok_dashboard"); it computes the suggested budget shown in the Sbgt column; budgets are pushed only via the Push buttons. --}}
    <div class="modal fade" id="tt-rule-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header" style="background:linear-gradient(135deg,#1877f2,#0d5cb6);color:#fff;">
                    <h5 class="modal-title"><i class="fas fa-sliders-h me-2"></i>Sbgt Rule — L30 ACOS % + Spend → Suggested Budget</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="tt-rule-on">
                        <label class="form-check-label fw-bold" for="tt-rule-on">Rule <span id="tt-rule-on-txt" class="badge bg-secondary">OFF</span></label>
                        <span class="small text-muted ms-2">When off, the Sbgt column is hidden and no budget is suggested. Click <em>Save Rule</em> to apply.</span>
                    </div>
                    <p class="small text-muted mb-3">
                        Each row is a band. Pick <strong>&gt;</strong>, <strong>&gt;=</strong>, <strong>&lt;</strong>, <strong>&lt;=</strong>, or <strong>=</strong>
                        on ACOS From, ACOS To, and Spend. Rows are checked <strong>top to bottom</strong>; the first band whose three
                        comparisons all match the campaign gets its Sbgt. <strong>ACOS</strong> = L30 cost ÷ L30 gross revenue and
                        <strong>Spend</strong> = L30 cost (TikTok has no lifetime numbers). <strong>Sbgt 0</strong> means "pause".
                        Use <code>9999</code> with <code>&lt;=</code> on ACOS <em>To</em> for a catch-all.
                        This rule only <strong>suggests</strong> a budget. Nothing is pushed automatically: use the <em>Push</em> column button (one campaign) or <em>Push Sbgt</em> (all listed) to queue Sbgt as the TikTok daily budget.
                    </p>
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:40px;">#</th>
                                <th style="width:110px;">ACOS%</th>
                                <th style="min-width:180px;">ACOS From (%)</th>
                                <th style="min-width:180px;">ACOS To (%)</th>
                                <th style="min-width:170px;" title="L30 spend (cost)">Spend</th>
                                <th style="width:90px;">Sbgt</th>
                                <th style="width:120px;"></th>
                            </tr>
                        </thead>
                        <tbody id="tt-rule-body"></tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="tt-rule-add"><i class="fas fa-plus me-1"></i>Add band</button>
                    <p class="small text-danger mb-0 mt-2 d-none" id="tt-rule-err"></p>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-primary" id="tt-rule-save"><i class="fas fa-save me-1"></i>Save Rule</button>
                </div>
            </div>
        </div>
    </div>
@include('partials.tabulator-column-box-auto')
@endsection

@section('script-bottom')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    // Campaigns come straight from the /tiktok-gmv-max-campaigns page's data endpoint.
    const DATA_URL = "{{ route('tiktok.gmv.max.campaigns.data') }}";
    const CREATIVES_URL = "{{ route('tiktok.dashboard.creatives') }}";
    const RULE_URL = "{{ route('tiktok.dashboard.rule.get') }}";
    const RULE_SAVE_URL = "{{ route('tiktok.dashboard.rule.save') }}";
    const TONES_URL = "{{ route('tiktok.dashboard.badge.tones') }}";
    const HIST_URL = "{{ route('tiktok.dashboard.badge.history') }}";
    // Budget pushes go through the GMV Max push queue (TikTok blocks the server IP, so a GitHub job applies them within ~5 min).
    const PUSH_BUDGETS_URL = "{{ route('tiktok.gmv.max.campaigns.push.budgets') }}";
    const PUSH_LOG_URL = "{{ route('tiktok.gmv.max.campaigns.push.log') }}";
    const AUTO_PUSH_URL = "{{ route('tiktok.dashboard.auto.push') }}";
    const CSRF = "{{ csrf_token() }}";

    function money(n) { return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function moneyCell(cell) {
        const v = cell.getValue();
        return (v === null || v === undefined || v === '') ? '' : money(v);
    }
    function wholeMoneyCell(cell) {
        const v = cell.getValue();
        return (v === null || v === undefined || v === '') ? '' : '$' + Math.round(Number(v)).toLocaleString('en-US');
    }
    function numCol(title, field, width, fmt) {
        return { title: title, field: field, width: width, hozAlign: 'center', headerHozAlign: 'center', sorter: 'number',
                 headerSortStartingDir: 'desc', formatter: fmt };
    }
    function intCell(c) {
        const v = c.getValue();
        return (v === null || v === undefined || v === '') ? '' : Number(v).toLocaleString('en-US');
    }

    $(document).ready(function() {
        let range = 'L30';
        let view = 'campaigns';
        const summaries = {};
        let crTable = null;
        let crRows = [];
        const crCache = {};
        let campTable = null;

        // Modals live at <body> level so they stack above the page, and the video-details
        // modal can open on top of the campaign modal.
        $('#tt-camp-modal, #tt-video-modal').appendTo('body');
        $('#tt-video-modal').on('show.bs.modal', function() {
            const m = this;
            setTimeout(function() { $(m).css('z-index', 1070); $('.modal-backdrop').last().css('z-index', 1065); }, 0);
        });

        function renderBadges() {
            const cur = summaries[view];
            if (!cur) { return; }
            const s = cur.s, resp = cur.resp;
            const creatives = view === 'creatives';
            $('#tt-b-campaigns').text((creatives ? 'CREATIVES: ' : 'CAMPAIGNS: ') + Number(creatives ? s.creatives : s.campaigns || 0).toLocaleString('en-US'));
            $('#tt-b-cost').text('COST: ' + money(s.cost));
            $('#tt-b-growth').text('GROWTH INVESTMENT: ' + money(s.growth_investment)).toggle(!creatives && Number(s.growth_investment || 0) > 0);
            $('#tt-b-orders').text('SKU ORDERS: ' + Number(s.sku_orders || 0).toLocaleString('en-US'));
            $('#tt-b-rev').text('GROSS REVENUE: ' + money(s.gross_revenue));
            $('#tt-b-acos').text('ACOS: ' + (Number(s.gross_revenue) > 0 ? (Number(s.cost) / Number(s.gross_revenue) * 100).toFixed(2) + '%' : '-'));
            $('#tt-b-roi').text('ROI: ' + (s.roi == null ? '-' : Number(s.roi).toFixed(2)));
            const p = (resp && resp.period_start) ? (resp.period_start + ' → ' + resp.period_end) : '';
            const f = (resp && resp.fetched_at) ? ('  ·  fetched ' + resp.fetched_at + ' UTC') : '';
            const tip = p ? ('Period ' + p + f) : 'No data yet for ' + range;
            const icon = document.getElementById('tt-period-icon');
            icon.setAttribute('title', tip);
            icon.setAttribute('data-bs-original-title', tip);
        }

        function esc(x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function(m) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]; }); }
        function detailRows(pairs) {
            return pairs.map(function(p) {
                const empty = (p[1] == null || p[1] === '');
                return '<tr><th class="text-muted fw-normal" style="width:42%;">' + esc(p[0]) + '</th><td class="fw-semibold">' + (empty ? '<span class="text-muted">&mdash;</span>' : esc(p[1])) + '</td></tr>';
            }).join('');
        }
        $(document).on('click', '.tt-detail', function() {
            const id = String($(this).data('id'));
            const rows = (crCache[range] || crRows || []);
            const d = rows.filter(function(r) { return String(r.item_id) === id; });
            if (!d.length) { return; }
            // the same video can sit under more than one campaign: show every campaign it belongs to
            const r = d[0];
            const m2 = function(v) { return (v == null || v === '') ? null : money(v); };
            const n2 = function(v) { return (v == null || v === '') ? null : Number(v).toLocaleString('en-US'); };
            const p2 = function(v) { return (v == null || v === '') ? null : Number(v).toFixed(2) + '%'; };
            const acos = Number(r.gross_revenue) > 0 ? (Number(r.cost) / Number(r.gross_revenue) * 100).toFixed(2) + '%' : null;
            let html = '<h6 class="mb-1">Creative</h6><table class="table table-sm mb-3"><tbody>' + detailRows([
                ['Video ID', r.item_id],
                ['Time posted', r.time_posted], ['Type', r.content_type], ['Delivery status', r.status],
                ['Authorization', r.authorization_type]
            ]) + '</tbody></table>';
            d.forEach(function(x) {
                html += '<h6 class="mb-1">Campaign' + (d.length > 1 ? ' ' + esc(x.campaign_id) : '') + '</h6><table class="table table-sm mb-3"><tbody>' + detailRows([
                    ['Campaign name', x.campaign_name], ['Campaign ID', x.campaign_id], ['Campaign status', x.campaign_status]
                ]) + '</tbody></table>';
                html += '<div class="row"><div class="col-md-6"><h6 class="mb-1">Performance (' + esc(range) + ')</h6><table class="table table-sm mb-3"><tbody>' + detailRows([
                    ['Cost', m2(x.cost)], ['SKU orders', n2(x.sku_orders)], ['Cost per order', m2(x.cost_per_order)],
                    ['Gross revenue', m2(x.gross_revenue)], ['ROI', x.roi == null ? null : Number(x.roi).toFixed(2)],
                    ['ACOS', (Number(x.gross_revenue) > 0 ? (Number(x.cost) / Number(x.gross_revenue) * 100).toFixed(2) + '%' : null)],
                    ['Impressions', n2(x.impressions)], ['Clicks', n2(x.clicks)], ['Click rate', p2(x.click_rate)], ['Conversion rate', p2(x.conversion_rate)]
                ]) + '</tbody></table></div><div class="col-md-6"><h6 class="mb-1">Video view rates</h6><table class="table table-sm mb-3"><tbody>' + detailRows([
                    ['2-second', p2(x.view_rate_2s)], ['6-second', p2(x.view_rate_6s)], ['25%', p2(x.view_rate_25)],
                    ['50%', p2(x.view_rate_50)], ['75%', p2(x.view_rate_75)], ['100%', p2(x.view_rate_100)]
                ]) + '</tbody></table></div></div>';
            });
            $('#tt-video-modal-title').text('Video ' + id);
            $('#tt-video-detail').html(html);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('tt-video-modal')).show();
        });

        $(document).on('click', '.tt-copy', function() {
            const btn = this, text = String($(btn).data('copy'));
            const done = function() {
                const $i = $(btn).find('i');
                $i.attr('class', 'fas fa-check text-success');
                setTimeout(function() { $i.attr('class', 'far fa-copy'); }, 1200);
            };
            const legacy = function() {
                const ta = document.createElement('textarea');
                ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(ta); done();
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done, legacy);
            } else {
                legacy();
            }
        });

        function loadCreatives(cb) {
            if (crCache[range]) { cb(crCache[range]); return; }
            $.getJSON(CREATIVES_URL, { range: range }).done(function(resp) {
                crCache[range] = (resp && resp.data) ? resp.data : [];
                cb(crCache[range]);
            }).fail(function() { cb([]); });
        }
        $(document).on('click', '.tt-camp-open', function() {
            const cid = String($(this).data('id'));
            const camp = table.getData().filter(function(r) { return String(r.campaign_id) === cid; })[0] || {};
            $('#tt-camp-title').text((camp.campaign_name || 'Campaign') + '  ·  ' + cid + '  ·  ' + range);
            $('#tt-camp-badges').html('<span class="badge bg-secondary">Loading creatives…</span>');
            const el = document.getElementById('tt-camp-modal');
            const modal = bootstrap.Modal.getOrCreateInstance(el);
            loadCreatives(function(all) {
                const rows = all.filter(function(r) { return String(r.campaign_id) === cid; });
                const sum = function(f) { return rows.reduce(function(a, r) { return a + Number(r[f] || 0); }, 0); };
                const cost = sum('cost'), rev = sum('gross_revenue'), cOrders = sum('sku_orders');
                // Badges 1-6 are the CAMPAIGN totals, the same numbers as this campaign's row in the table.
                // The "CREATIVES ..." badges are sums of the video rows below: TikTok attributes only part of a
                // campaign's cost / orders / revenue to individual videos, so those are always lower.
                const campCost = Number(camp.cost || 0), campRev = Number(camp.gross_revenue || 0), campOrders = Number(camp.sku_orders || 0);
                const tipC = 'Campaign total (same as the table row)', tipV = 'Sum of the creative (video) rows below - TikTok attributes only part of the campaign to videos';
                $('#tt-camp-badges').html(
                    '<span class="badge bg-primary" title="Videos plus product-card rows (orders not tied to a video)">CREATIVES: ' + rows.length + '</span>' +
                    '<span class="badge bg-success" title="' + tipC + '">CAMPAIGN COST: ' + money(campCost) + '</span>' +
                    '<span class="badge bg-secondary" title="' + tipC + '">CAMPAIGN ORDERS: ' + campOrders.toLocaleString('en-US') + '</span>' +
                    '<span class="badge bg-dark" title="' + tipC + '">CAMPAIGN REVENUE: ' + money(campRev) + '</span>' +
                    '<span class="badge bg-danger" title="' + tipC + ': cost ÷ gross revenue">ACOS: ' + (campRev > 0 ? (campCost / campRev * 100).toFixed(2) + '%' : '-') + '</span>' +
                    '<span class="badge bg-warning text-dark" title="' + tipC + ': gross revenue ÷ cost">ROI: ' + (campCost > 0 ? (campRev / campCost).toFixed(2) : '-') + '</span>' +
                    '<span class="badge bg-info" title="' + tipV + '">CREATIVES COST: ' + money(cost) + '</span>' +
                    '<span class="badge bg-light text-dark border" title="Campaign cost TikTok does not assign to a specific video">NOT ATTRIBUTED: ' + money(Math.max(0, campCost - cost)) + '</span>' +
                    '<span class="badge bg-info" title="' + tipV + '">CREATIVES ORDERS: ' + cOrders.toLocaleString('en-US') + '</span>' +
                    '<span class="badge bg-info" title="' + tipV + '">CREATIVES REVENUE: ' + money(rev) + '</span>' +
                    '<span class="badge bg-light text-dark border">Campaign budget: ' + (camp.budget == null ? '-' : money(camp.budget)) + '</span>'
                );
                const build = function() {
                    if (campTable) { campTable.destroy(); campTable = null; }
                    campTable = new Tabulator('#tt-camp-creatives', {
                        data: rows,
                        layout: 'fitColumns',
                        height: 'calc(92vh - 120px)',
                        pagination: true,
                        paginationSize: 50,
                        paginationSizeSelector: [25, 50, 100, 250],
                        initialSort: [{ column: 'cost', dir: 'desc' }],
                        placeholder: 'No creatives for this campaign in ' + range + '.',
                        // fit every column inside the modal (no horizontal scroll): drop fixed widths, let them share the space
                        columns: creativeColumns().filter(function(c) { return c.field !== 'campaign_id' && c.field !== 'campaign_name'; }).map(function(c) {
                            if (c.title === 'Details') { return Object.assign({}, c, { width: 100 }); }
                            const w = c.width || 100;
                            const o = Object.assign({}, c, { minWidth: 60, widthGrow: w / 100 });
                            delete o.width;
                            return o;
                        }),
                    });
                };
                if (el.classList.contains('show')) { build(); }
                else { $(el).one('shown.bs.modal', build); modal.show(); }
            });
        });

        function pctCell(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(2) + '%'; }
        function statusDot(c) {
            const v = c.getValue();
            if (v == null || v === '') { return ''; }
            const u = String(v).toUpperCase();
            // TikTok creative_delivery_status: DELIVERING, LEARNING, IN_QUEUE, NOT_DELIVERYING (sic), REJECTED, UNAVAILABLE, AUTHORIZATION_NEEDED
            let color = '#ffc107';
            if (u.indexOf('NOT_') === 0 || u === 'REJECTED' || u.indexOf('DISABLE') !== -1 || u.indexOf('PAUSE') !== -1 || u.indexOf('DELETE') !== -1 || u.indexOf('EXCLUDE') !== -1) {
                color = '#dc3545';
            } else if (u === 'DELIVERING' || u.indexOf('ENABLE') !== -1 || u.indexOf('ACTIVE') !== -1) {
                color = '#28a745';
            } else if (u === 'UNAVAILABLE') {
                color = '#6c757d';
            }
            return '<span title="' + String(v).replace(/[<>"&]/g, '') + '" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' + color + ';"></span>';
        }

        function creativeColumns() {
            return [
                    { title: 'Details', field: 'item_id', width: 110, headerSort: false, hozAlign: 'center', headerHozAlign: 'center',
                      formatter: function(c) {
                          const id = String(c.getValue() || '');
                          if (!id) { return ''; }
                          if (id.charAt(0) === '-') { return '<span class="badge bg-light text-dark border" title="Orders TikTok does not tie to a specific video (product card / shop tab)">Product card</span>'; }
                          const num = id.replace(/[^0-9]/g, '');
                          return '<button type="button" class="btn btn-sm btn-outline-primary tt-detail" data-id="' + num + '" title="Show this video\'s data"><i class="fas fa-eye"></i></button> ' +
                                 '<a class="btn btn-sm btn-outline-danger" href="https://www.tiktok.com/@/video/' + num + '" target="_blank" rel="noopener" title="Open video on tiktok.com (needs access to TikTok)"><i class="fas fa-play"></i></a>';
                      } },
                    { title: 'Video ID', field: 'item_id', width: 170, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center',
                      formatter: function(c) { const v = String(c.getValue() == null ? '' : c.getValue()); return v.charAt(0) === '-' ? '<span class="text-muted">No video (product card)</span>' : v; } },
                    { title: 'Campaign ID', field: 'campaign_id', width: 170, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center' },
                    { title: 'Campaign name', field: 'campaign_name', minWidth: 200, sorter: 'string', tooltip: true, hozAlign: 'center', headerHozAlign: 'center' },
                    { title: 'Status', field: 'status', width: 80, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center', formatter: statusDot },
                    numCol('Cost', 'cost', 110, moneyCell),
                    numCol('SKU orders', 'sku_orders', 110, intCell),
                    numCol('Cost per order', 'cost_per_order', 130, moneyCell),
                    numCol('Gross revenue', 'gross_revenue', 130, moneyCell),
                    numCol('ROI', 'roi', 90, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(2); }),
                    numCol('Impressions', 'impressions', 120, intCell),
                    numCol('Clicks', 'clicks', 100, intCell),
                    numCol('Click rate', 'click_rate', 110, pctCell),
                    numCol('Conversion rate', 'conversion_rate', 140, pctCell),
            ];
        }

        // ── Summary cards (Yesterday | L30 Enabled | L30 All | Projected) ──────────────
        // Always built from the L1 / L7 / L30 campaign data, whatever range button is active.
        // Impressions / clicks / CTR / CVR are video-level (creatives report) so they are partial vs. campaign totals.
        (function() {
            const usd = function(v) { return '$' + Math.round(v).toLocaleString('en-US'); };
            const int = function(v) { return Math.round(v).toLocaleString('en-US'); };
            const pct = function(v) { return v == null ? '—' : v.toFixed(1) + '%'; };
            const fmt = { bgt: usd, spend: usd, sales: usd, cps: function(v) { return v == null ? '—' : '$' + v.toFixed(2); },
                          ads_pct: function(v) { return v == null ? '—' : v.toFixed(2) + '%'; },
                          impr: int, clicks: int, sold: int, n: int, active: int, cvr: pct, acos: pct, ctr: pct };
            const tips = {
                ads_pct: 'L30 ad spend ÷ total TikTok Shop L30 sales × 100. Used for NPFT% in TikTok Analytics.',
                bgt: 'Sum of daily budgets of the enabled campaigns', cvr: 'CVR% = video-attributed orders ÷ video clicks',
                acos: 'ACOS% = spend ÷ sales', ctr: 'CTR% = video clicks ÷ video impressions', impr: 'Impressions (video level)',
                clicks: 'Clicks (video level)', sold: 'SKU orders', sales: 'Gross revenue', spend: 'Cost', cps: 'CPS = spend ÷ sold',
                n: 'Campaigns', active: 'Enabled campaigns'
            };
            function agg(rows) {
                const a = { n: rows.length, active: 0, bgt: 0, spend: 0, sales: 0, sold: 0, impr: 0, clicks: 0, cOrders: 0 };
                rows.forEach(function(r) {
                    if (String(r.status || '').toUpperCase() === 'ENABLE') { a.active++; a.bgt += Number(r.budget || 0); }
                    a.spend += Number(r.cost || 0); a.sales += Number(r.gross_revenue || 0); a.sold += Number(r.sku_orders || 0);
                    a.impr += Number(r.impressions || 0); a.clicks += Number(r.clicks || 0); a.cOrders += Number(r.creative_orders || 0);
                });
                a.acos = a.sales > 0 ? a.spend / a.sales * 100 : null;
                a.ctr = a.impr > 0 ? a.clicks / a.impr * 100 : null;
                a.cvr = a.clicks > 0 ? a.cOrders / a.clicks * 100 : null;
                a.cps = a.sold > 0 ? a.spend / a.sold : null;
                return a;
            }
            // Higher is better for everything except ACOS and CPS (same rule as the Meta page).
            const higherBetter = { bgt: true, cvr: true, acos: false, ctr: true, impr: true, clicks: true, sold: true, sales: true, spend: true, cps: false };
            function tile(key, label, value, cls, title, base, card) {
                const f = fmt[key] || String;
                const shown = (value == null || isNaN(value)) ? '—' : f(value);
                // green = better than the L30 reference, red = worse (Yesterday vs L30 per-day pace, Projected vs L30)
                let cmp = '';
                if (base != null && value != null && isFinite(base) && isFinite(value) && Math.abs(value - base) > 1e-9 && key in higherBetter) {
                    cmp = (higherBetter[key] ? value > base : value < base) ? ' ttc-cmp-better' : ' ttc-cmp-worse';
                }
                const hist = card ? ' data-card="' + card + '" data-metric="' + key + '" data-label="' + esc(label) + '" data-val="' + ((value == null || isNaN(value)) ? '' : value) + '"' : '';
                const dot = card ? '<span class="summary-trend-dot none"></span>' : '';
                return '<span class="ttc-tile ' + (card ? 'ttc-hist ' : '') + (cls || '') + cmp + '"' + hist + ' title="' + esc((title || tips[key] || '') + (cmp ? (cmp.indexOf('better') > -1 ? ' · better than L30' : ' · worse than L30') : '')) + '">' + dot + esc(label) + ':<span class="ttc-val">' + esc(shown) + '</span></span>';
            }
            function card(title, tileHtml, cls, tip) {
                return '<div class="ttc-card ' + (cls || '') + '"><div class="ttc-card-title" title="' + esc(tip || '') + '">' + esc(title) + '</div><div class="ttc-tiles">' + tileHtml + '</div></div>';
            }
            // ── Rolling-history dot on every badge ───────────────────────────────────────
            // The server saves each badge's value once a day (page load + scheduled command). The dot compares
            // the live value with the previous saved day: green = better, red = worse, yellow = same value but
            // the card's data was refreshed, grey = nothing changed / no earlier snapshot. Click a badge for
            // its rolling-history chart. ACOS, Ads% and CPS are "lower is better".
            const lowerBetter = { acos: true, ads_pct: true, cps: true };
            const cardNames = { y: 'Yesterday', e: 'Enabled', a: 'All', p: 'Projected' };
            function epsFor(key) { return (key === 'cvr' || key === 'acos' || key === 'ctr') ? 0.05 : (key === 'cps' || key === 'ads_pct' ? 0.005 : 0.5); }
            let tones = null;
            function paintDots() {
                if (!tones) { return; }
                $('#tt-cards .ttc-hist').each(function() {
                    const $t = $(this), card = $t.data('card'), key = $t.data('metric'), raw = $t.attr('data-val');
                    const $dot = $t.children('.summary-trend-dot').first();
                    const prev = (tones.prev[card] || {})[key];
                    const cur = raw === '' ? null : Number(raw);
                    if (prev == null || cur == null || !isFinite(cur)) {
                        $dot.attr('class', 'summary-trend-dot none').attr('title', tones.prev_date ? 'No comparable value on ' + tones.prev_date + '. Click for rolling history.' : 'No earlier snapshot yet — history starts with the next daily snapshot. Click for rolling history.');
                        return;
                    }
                    const diff = cur - prev, eps = epsFor(key);
                    let cls = diff > eps ? 'up' : (diff < -eps ? 'down' : 'same');
                    if (lowerBetter[key] && cls !== 'same') { cls = cls === 'up' ? 'down' : 'up'; }
                    if (cls === 'same') {
                        const moved = Object.keys((tones.current[card] || {})).some(function(k) {
                            const a = tones.current[card][k], b = (tones.prev[card] || {})[k];
                            return a != null && b != null && Math.abs(a - b) > 0.5;
                        });
                        cls = moved ? 'same-updated' : 'flat';
                    }
                    const f = fmt[key] || String;
                    const word = { up: 'Better', down: 'Worse', 'same-updated': 'Same value, data refreshed', flat: 'No change' }[cls];
                    $dot.attr('class', 'summary-trend-dot ' + cls)
                        .attr('title', word + ' vs ' + tones.prev_date + ' (' + f(prev) + ' → ' + f(cur) + '). Click for rolling history.');
                });
            }
            function loadBadgeTones() {
                $.getJSON(TONES_URL).done(function(r) {
                    if (!r || !r.success) return;
                    tones = r;
                    // Only the server has total shop sales, including non-ad orders.
                    const ads = r.current.a.ads_pct;
                    $('#tt-cards .ttc-tile--ads').attr('data-val', ads ?? '').children('.ttc-val').text(fmt.ads_pct(ads));
                    paintDots();
                });
            }
            // chart
            let histChart = null, histReq = 0, histCur = null;
            const histModalEl = document.getElementById('tt-hist-modal');
            $(histModalEl).appendTo('body');
            function histStat(id, v, key) {
                const el = document.getElementById(id);
                if (!el) { return; }
                el.textContent = v == null ? '—' : (fmt[key] || String)(v);
                // same colour rule as the Meta chart side panel
                el.style.color = (v === 0) ? '#198754' : (v > 0 ? '#dc3545' : '#6c757d');
            }
            function loadHist() {
                if (!histCur) { return; }
                const days = parseInt($('#tt-hist-range').val(), 10);
                const req = ++histReq;
                $('#tt-hist-title').text(cardNames[histCur.card] + ' ' + histCur.label + ' (' + (days > 0 ? 'Rolling L' + days : 'Lifetime') + ')');
                if (histChart) { histChart.destroy(); histChart = null; }
                $('#tt-hist-canvas').hide();
                $('#tt-hist-empty').text('Loading…').removeClass('d-none');
                ['tt-hist-hi', 'tt-hist-med', 'tt-hist-lo'].forEach(function(id) { $('#' + id).text('—').css('color', ''); });
                $.getJSON(HIST_URL, { card: histCur.card, metric: histCur.key, days: days }).done(function(r) {
                    if (req !== histReq) { return; }
                    renderHist((r && r.data) || [], histCur.key);
                }).fail(function() { if (req === histReq) { $('#tt-hist-empty').text('Could not load history — please retry.'); } });
            }
            // Same chart as the Meta badge history: grey line, green / red / grey dots vs the previous day,
            // value label over every dot, dashed median line, Highest / Median / Lowest side panel.
            function renderHist(data, key) {
                const canvas = document.getElementById('tt-hist-canvas');
                if (!data.length) {
                    $(canvas).hide();
                    $('#tt-hist-empty').text('No history available for this metric in the selected window.').removeClass('d-none');
                    return;
                }
                $(canvas).show();
                $('#tt-hist-empty').addClass('d-none');
                const f = fmt[key] || String;
                const labels = data.map(function(d) { return d.date; });
                const values = data.map(function(d) { return Number(d.value) || 0; });
                const dataMin = Math.min.apply(null, values), dataMax = Math.max.apply(null, values);
                const sorted = values.slice().sort(function(a, b) { return a - b; }), mid = Math.floor(sorted.length / 2);
                const median = sorted.length % 2 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                const range = (dataMax - dataMin) || 1;
                const yMin = Math.max(0, dataMin - range * 0.1), yMax = dataMax + range * 0.1;
                histStat('tt-hist-hi', dataMax, key); histStat('tt-hist-med', median, key); histStat('tt-hist-lo', dataMin, key);
                const gray = '#6c757d', green = '#28a745', red = '#dc3545';
                const inv = !!lowerBetter[key];
                const dotColors = values.map(function(v, i) {
                    if (i === 0) { return gray; }
                    if (v === values[i - 1]) { return gray; }
                    return ((v > values[i - 1]) !== inv) ? green : red;
                });
                const medianLine = { id: 'medianLine', afterDraw: function(chart) {
                    const y = chart.scales.y.getPixelForValue(median), x = chart.scales.x, ctx = chart.ctx;
                    ctx.save(); ctx.setLineDash([6, 4]); ctx.strokeStyle = gray; ctx.lineWidth = 1.2;
                    ctx.beginPath(); ctx.moveTo(x.left, y); ctx.lineTo(x.right, y); ctx.stroke(); ctx.restore();
                } };
                const labelColors = values.map(function(v) { return v === 0 ? '#198754' : (v > 0 ? '#dc3545' : gray); });
                const valueLabels = { id: 'valueLabels', afterDatasetsDraw: function(chart) {
                    const meta = chart.getDatasetMeta(0), ctx = chart.ctx;
                    ctx.save(); ctx.font = 'bold 11px Inter, system-ui, sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
                    meta.data.forEach(function(pt, i) {
                        ctx.fillStyle = labelColors[i];
                        ctx.fillText(f(values[i]), pt.x, pt.y + ((i % 2 === 0) ? -10 : -20));
                    });
                    ctx.restore();
                } };
                histChart = new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: { labels: labels, datasets: [{ label: histCur.label, data: values,
                        backgroundColor: 'rgba(108,117,125,0.08)', borderColor: '#adb5bd', borderWidth: 1.5, fill: true, tension: 0.3,
                        pointRadius: 3, pointHoverRadius: 5, pointBackgroundColor: dotColors, pointBorderColor: dotColors }] },
                    options: { responsive: true, maintainAspectRatio: false,
                        layout: { padding: { top: 24, right: 16, bottom: 12, left: 16 } },
                        plugins: { legend: { display: false }, tooltip: { callbacks: { label: function(c) { return f(c.parsed.y); } } } },
                        scales: { y: { min: yMin, max: yMax, ticks: { callback: function(v) { return f(v); } } },
                                  x: { ticks: { autoSkip: false, maxRotation: 60, minRotation: 45 } } } },
                    plugins: [medianLine, valueLabels]
                });
            }
            $(document).on('click', '#tt-cards .ttc-hist', function() {
                histCur = { card: String($(this).data('card')), key: String($(this).data('metric')), label: String($(this).data('label')) };
                loadHist();
                bootstrap.Modal.getOrCreateInstance(histModalEl).show();
            });
            $('#tt-hist-range').on('change', loadHist);
            const period = [['bgt', 'BGT'], ['cvr', 'CVR%'], ['acos', 'ACOS%'], ['ctr', 'CTR%'], ['impr', 'IMPR'],
                            ['clicks', 'CLICKS'], ['sold', 'SOLD'], ['sales', 'SALES'], ['spend', 'SPEND'], ['cps', 'CPS']];
            const l30 = [['impr', 'Impr'], ['clicks', 'Clicks'], ['spend', 'Spend'], ['sales', 'Sales'], ['sold', 'Sold'],
                         ['acos', 'Acos%'], ['ctr', 'CTR'], ['cvr', 'CVR%'], ['cps', 'CPS']];
            function render(d) {
                const y = agg(d.L1 || []), a = agg(d.L30 || []), e = agg((d.L30 || []).filter(function(r) { return String(r.status || '').toUpperCase() === 'ENABLE'; }));
                const w = agg(d.L7 || []), k = 30 / 7;
                const p = Object.assign({}, w, { spend: w.spend * k, sales: w.sales * k, sold: w.sold * k, impr: w.impr * k, clicks: w.clicks * k, bgt: w.bgt * 30 });
                // references: L30 per-day pace for Yesterday, L30 totals for Projected
                const perDay = Object.assign({}, a, { spend: a.spend / 30, sales: a.sales / 30, sold: a.sold / 30, impr: a.impr / 30, clicks: a.clicks / 30 });
                const month = Object.assign({}, a, { bgt: a.bgt * 30 });
                let html = '';
                html += card('Yesterday (L1)', period.map(function(t) { return tile(t[0], 'Y ' + t[1], y[t[0]], '', 'Yesterday · ' + tips[t[0]], perDay[t[0]], 'y'); }).join(''), '', 'Yesterday = the L1 report · colours compare with the L30 per-day pace');
                html += card('L30 Enabled', tile('active', 'Count', e.n, 'ttc-tile--active', 'Enabled campaigns with spend in the last 30 days', null, 'e')
                    + tile('bgt', 'BGT', e.bgt, '', '', null, 'e') + l30.map(function(t) { return tile(t[0], t[1], e[t[0]], '', '', null, 'e'); }).join(''), 'ttc-card--enabled', 'Only the enabled campaigns');
                html += card('L30 All', tile('n', 'Count', a.n, 'ttc-tile--count', '', null, 'a') + tile('active', 'Active', a.active, 'ttc-tile--active', '', null, 'a')
                    + l30.map(function(t) { return tile(t[0], t[1], a[t[0]], '', '', null, 'a'); }).join('') + tile('bgt', 'BGT', a.bgt, '', '', null, 'a')
                    + tile('ads_pct', 'Ads%', null, 'ttc-tile--ads', '', null, 'a'), '', 'All campaigns with spend in the last 30 days');
                html += card('Projected · L7 ÷ 7 × 30', period.map(function(t) {
                    return tile(t[0], t[1], p[t[0]], '', t[0] === 'bgt' ? 'Enabled daily budgets × 30' : (tips[t[0]] + ' · projected = L7 ÷ 7 × 30'), month[t[0]], 'p');
                }).join(''), '', 'Projected = last 7 days ÷ 7 × 30 · colours compare with L30');
                $('#tt-cards').html(html);
                loadBadgeTones();
            }
            const got = {};
            ['L1', 'L7', 'L30'].forEach(function(rg) {
                $.getJSON(DATA_URL, { range: rg }).done(function(resp) { got[rg] = (resp && resp.data) || []; })
                    .fail(function() { got[rg] = []; })
                    .always(function() { if (got.L1 && got.L7 && got.L30) { render(got); } });
            });
        })();

        // ── Sbgt rule editor ───────────────────────────────────────────────────────────
        (function() {
            const OPS = ['>', '>=', '<', '<=', '='];
            const modalEl = document.getElementById('tt-rule-modal');
            $(modalEl).appendTo('body');
            // same palette as the Acos column: 0-10 magenta, 10-20 green, 20-30 light blue, 30-40 yellow, >40 red
            function acosColor(p) { return p <= 10 ? '#ec4899' : p <= 20 ? '#22c55e' : p <= 30 ? '#93c5fd' : p <= 40 ? '#facc15' : '#dc2626'; }
            function bandColor(from, to) { const hi = to < 9000 ? to : from + 10; return acosColor((from + hi) / 2); }
            function pillText(c) { return (c === '#facc15' || c === '#93c5fd') ? '#111' : '#fff'; }
            function opSel(k, val) {
                return '<select class="form-select form-select-sm" data-k="' + k + '" style="max-width:70px;">' + OPS.map(function(o) {
                    return '<option value="' + o + '"' + (o === val ? ' selected' : '') + '>' + o.replace('>', '&gt;').replace('<', '&lt;') + '</option>';
                }).join('') + '</select>';
            }
            function rowHtml(b, i, n) {
                const col = b.color || bandColor(Number(b.acos_from) || 0, Number(b.acos_to) || 9999);
                const lbl = b.label || (Number(b.sbgt) <= 0 ? 'Pause' : 'Band');
                return '<tr>' +
                    '<td class="text-muted small">' + (i + 1) + '</td>' +
                    '<td><input type="text" class="form-control form-control-sm fw-bold text-center" data-k="label" value="' + esc(lbl) + '" style="background:' + col + ';color:' + pillText(col) + ';border:0;"></td>' +
                    '<td><div class="d-flex gap-1">' + opSel('acos_from_op', b.acos_from_op) + '<input type="number" step="any" class="form-control form-control-sm" data-k="acos_from" value="' + esc(b.acos_from) + '"></div></td>' +
                    '<td><div class="d-flex gap-1">' + opSel('acos_to_op', b.acos_to_op) + '<input type="number" step="any" class="form-control form-control-sm" data-k="acos_to" value="' + esc(b.acos_to) + '"></div></td>' +
                    '<td><div class="d-flex gap-1">' + opSel('spend_op', b.spend_op) + '<input type="number" step="any" class="form-control form-control-sm" data-k="spend_from" value="' + esc(b.spend_from) + '"></div></td>' +
                    '<td><input type="number" min="0" step="1" class="form-control form-control-sm" data-k="sbgt" value="' + esc(b.sbgt) + '"></td>' +
                    '<td class="text-nowrap"><button type="button" class="btn btn-sm btn-outline-secondary tt-rule-up" ' + (i === 0 ? 'disabled' : '') + '><i class="fas fa-arrow-up"></i></button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-secondary tt-rule-down" ' + (i === n - 1 ? 'disabled' : '') + '><i class="fas fa-arrow-down"></i></button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-danger tt-rule-del"><i class="fas fa-trash"></i></button></td></tr>';
            }
            function draw(bands) { $('#tt-rule-body').html(bands.map(function(b, i) { return rowHtml(b, i, bands.length); }).join('')); }
            function readBands() {
                return $('#tt-rule-body tr').map(function() {
                    const g = function(k) { return $(this).find('[data-k="' + k + '"]').val(); }.bind(this);
                    return { label: g('label'), acos_from_op: g('acos_from_op'), acos_from: parseFloat(g('acos_from')) || 0,
                             acos_to_op: g('acos_to_op'), acos_to: g('acos_to') === '' ? 9999 : parseFloat(g('acos_to')),
                             spend_op: g('spend_op'), spend_from: parseFloat(g('spend_from')) || 0, sbgt: parseInt(g('sbgt'), 10) || 0 };
                }).get();
            }
            function setOn(on) { $('#tt-rule-on').prop('checked', !!on); $('#tt-rule-on-txt').text(on ? 'ON' : 'OFF').toggleClass('bg-success', !!on).toggleClass('bg-secondary', !on); }
            $('#tt-rule-on').on('change', function() { setOn(this.checked); });
            function showErr(msg) { $('#tt-rule-err').text(msg || '').toggleClass('d-none', !msg); }
            $('#tt-rule-btn').on('click', function() {
                showErr('');
                $.getJSON(RULE_URL).done(function(r) { draw((r && r.bands) || []); setOn(r && r.enabled); })
                    .fail(function() { draw([]); showErr('Could not load the rule.'); });
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
            $('#tt-rule-add').on('click', function() {
                const b = readBands();
                b.push({ label: 'Band', acos_from_op: '>=', acos_from: 0, acos_to_op: '<=', acos_to: 9999, spend_op: '>=', spend_from: 0, sbgt: 1 });
                draw(b);
            });
            $('#tt-rule-body').on('click', '.tt-rule-del', function() { const b = readBands(); b.splice($(this).closest('tr').index(), 1); draw(b); })
                .on('click', '.tt-rule-up', function() { const b = readBands(), i = $(this).closest('tr').index(); if (i > 0) { b.splice(i - 1, 0, b.splice(i, 1)[0]); draw(b); } })
                .on('click', '.tt-rule-down', function() { const b = readBands(), i = $(this).closest('tr').index(); if (i < b.length - 1) { b.splice(i + 1, 0, b.splice(i, 1)[0]); draw(b); } });
            $('#tt-rule-save').on('click', function() {
                const btn = $(this).prop('disabled', true);
                showErr('');
                $.ajax({ url: RULE_SAVE_URL, method: 'POST', contentType: 'application/json', headers: { 'X-CSRF-TOKEN': CSRF },
                         data: JSON.stringify({ bands: readBands(), enabled: $('#tt-rule-on').prop('checked') }) })
                    .done(function(r) { draw((r && r.rule && r.rule.bands) || readBands()); setOn(r && r.rule && r.rule.enabled); table.setData(); })
                    .fail(function(x) { showErr((x.responseJSON && (x.responseJSON.error || x.responseJSON.message)) || 'Could not save the rule.'); })
                    .always(function() { btn.prop('disabled', false); });
            });
        })();

        let sbgtOn = false;   // the Sbgt rule is OFF until it is switched on in the rule modal

        // A campaign can be pushed when it has a Sbgt of at least $1 (TikTok's minimum), differs from the current budget and is not disabled/deleted.
        function sbgtPushable(d) {
            if (!d || d.sbgt == null || d.sbgt === '' || !/^\d{5,25}$/.test(String(d.campaign_id || ''))) { return false; }
            if (Number(d.sbgt) < 1) { return false; }
            if (/DISABLE|DELETE|PAUSE/i.test(String(d.status || ''))) { return false; }
            return Math.abs(Number(d.sbgt) - Number(d.budget || 0)) >= 0.005;
        }
        function pushToast(msg, ok) {
            const el = $('<div class="alert alert-' + (ok ? 'success' : 'danger') + ' shadow" role="alert" style="position:fixed;top:70px;right:20px;z-index:2000;max-width:420px;"></div>').text(msg);
            $('body').append(el);
            setTimeout(function() { el.fadeOut(300, function() { el.remove(); }); }, ok ? 6000 : 10000);
        }
        function queueBudgets(items, done) {
            $.ajax({ url: PUSH_BUDGETS_URL, method: 'POST', contentType: 'application/json', headers: { 'X-CSRF-TOKEN': CSRF },
                     data: JSON.stringify({ items: items }) })
                .done(function(r) { done(r); })
                .fail(function(x) { done(x.responseJSON || { success: false, queued: 0, refused: items.length, results: [], message: 'Request failed (' + x.status + ')' }); });
        }
        function refreshPushAll() {
            const n = sbgtOn ? table.getData('active').filter(sbgtPushable).length : 0;
            $('#tt-push-all-n').text(n);
            $('#tt-push-all').toggleClass('d-none', !sbgtOn).prop('disabled', n === 0);
        }
        function reportPush(r, total) {
            const refused = (r.results || []).filter(function(x) { return !x.ok; });
            let msg = (r.queued || 0) + ' of ' + total + ' budget(s) queued for TikTok (applied within ~5 minutes; Cp Bgt updates after the next campaign sync).';
            if (refused.length) { msg += ' Refused ' + refused.length + ': ' + refused.slice(0, 3).map(function(x) { return x.campaign_id + ' - ' + (x.message || 'refused'); }).join('; '); }
            if (!r.queued && r.message) { msg = r.message; }
            pushToast(msg, (r.queued || 0) > 0 && !refused.length);
        }
        $(document).on('click', '.tt-push-one', function() {
            const btn = $(this), id = String(btn.data('id')), bgt = Number(btn.data('bgt'));
            if (!confirm('Push $' + bgt + ' as the TikTok daily budget of campaign ' + id + '?')) { return; }
            btn.prop('disabled', true);
            queueBudgets([{ campaign_id: id, budget: bgt }], function(r) {
                reportPush(r, 1);
                if (r.queued) { btn.removeClass('btn-success').addClass('btn-secondary').attr('title', 'Queued - TikTok applies it within ~5 minutes').html('<i class="fas fa-check"></i>'); }
                else { btn.prop('disabled', false); }
            });
        });
        $('#tt-push-all').on('click', function() {
            const rows = table.getData('active').filter(sbgtPushable);
            if (!rows.length) { return; }
            if (!confirm('Push Sbgt as the TikTok daily budget of ' + rows.length + ' campaign(s)? (Sbgt 0 / disabled campaigns / campaigns already at Sbgt are skipped.)')) { return; }
            const btn = $(this).prop('disabled', true);
            queueBudgets(rows.map(function(d) { return { campaign_id: String(d.campaign_id), budget: Number(d.sbgt) }; }), function(r) {
                reportPush(r, rows.length);
                refreshPushAll();
                btn.prop('disabled', false);
            });
        });

        // Auto Push switch (default OFF). Server refuses ON while the Sbgt rule is OFF; the checkbox then flips back.
        $('#tt-auto-push').on('change', function() {
            const box = $(this), on = box.prop('checked');
            if (on && !confirm('Turn Auto Push ON?\n\nEvery 30 minutes the server will set the TikTok daily budget of each campaign to its Sbgt (campaigns at Sbgt, disabled ones and Sbgt 0 are skipped). Budgets are applied by TikTok within ~5 minutes of being queued.')) {
                box.prop('checked', false);
                return;
            }
            box.prop('disabled', true);
            $.ajax({ url: AUTO_PUSH_URL, method: 'POST', contentType: 'application/json', headers: { 'X-CSRF-TOKEN': CSRF }, data: JSON.stringify({ enabled: on }) })
                .done(function(r) {
                    const now = !!(r && r.enabled);
                    box.prop('checked', now);
                    $('#tt-auto-push-txt').text(now ? 'ON' : 'OFF').toggleClass('bg-success', now).toggleClass('bg-secondary', !now);
                    pushToast('Auto Push is ' + (now ? 'ON - Sbgt will be pushed to TikTok every 30 minutes.' : 'OFF.'), true);
                })
                .fail(function(x) {
                    box.prop('checked', !on);
                    pushToast((x.responseJSON && (x.responseJSON.error || x.responseJSON.message)) || 'Could not change the switch.', false);
                })
                .always(function() { box.prop('disabled', false); });
        });

        const table = new Tabulator('#tt-table', {
            ajaxURL: DATA_URL,
            ajaxParams: function() { return { range: range }; },
            ajaxResponse: function(_u, _p, resp) {
                const s = Object.assign({}, (resp && resp.sums) || {});
                s.growth_investment = ((resp && resp.data) || []).reduce(function(a, r) { return a + Number(r.growth_investment || 0); }, 0);
                sbgtOn = !!(resp && resp.sbgt_enabled);
                summaries.campaigns = { s: s, resp: resp };
                if (view === 'campaigns') { renderBadges(); }
                // the Cost column is gone, so keep the highest-spend-first order by sorting the data itself
                const rows = (resp && resp.data) ? resp.data.slice() : [];
                rows.sort(function(a, b) { return Number(b.cost || 0) - Number(a.cost || 0); });
                return rows;
            },
            layout: 'fitData',   // columns hug their content (no stretching of the spare screen width between them)
            pagination: true,
            paginationSize: 50,
            paginationSizeSelector: [25, 50, 100, 250],
            placeholder: 'No TikTok campaign data yet.',
            columns: [
                { title: '', field: 'campaign_id', width: 56, headerSort: false, hozAlign: 'center', headerHozAlign: 'center', frozen: true,
                  formatter: function(c) {
                      const id = String(c.getValue() || '').replace(/[^0-9]/g, '');
                      return id ? '<button type="button" class="btn btn-sm btn-outline-primary tt-camp-open" data-id="' + id + '" title="Show this campaign\'s creatives"><i class="fas fa-plus"></i></button>' : '';
                  } },
                { title: 'Campaign ID', field: 'campaign_id', width: 100, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center',
                  formatter: function(c) {
                      const id = String(c.getValue() || '').replace(/[^0-9A-Za-z_-]/g, '');
                      return id ? '<button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none border-0 shadow-none tt-copy" data-copy="' + id + '" title="Copy campaign ID ' + id + '"><i class="far fa-copy"></i></button>' : '';
                  } },
                { title: 'Campaign name', field: 'campaign_name', width: 270, sorter: 'string', tooltip: true, hozAlign: 'center', headerHozAlign: 'center' },
                numCol('Cp Bgt', 'budget', 125, wholeMoneyCell),
                { title: 'Sbgt', field: 'sbgt', width: 80, visible: false, sorter: 'number', hozAlign: 'center', headerHozAlign: 'center', headerSortStartingDir: 'desc',
                  headerTooltip: 'Suggested daily budget from the Sbgt rule (L30 ACOS + spend). Click "Sbgt Rule" to edit it.',
                  formatter: function(c) {
                      const v = c.getValue();
                      if (v == null || v === '') { return ''; }
                      const col = c.getRow().getData().sbgt_color || '#6c757d';
                      const dark = (col === '#facc15' || col === '#93c5fd') ? '#111' : '#fff';
                      return '<span style="display:inline-block;min-width:46px;padding:2px 6px;border-radius:4px;font-weight:700;background:' + col + ';color:' + dark + ';">' + (Number(v) <= 0 ? 'Pause' : '$' + Number(v)) + '</span>';
                  } },
                { title: 'Push', field: 'sbgt_push', width: 70, visible: false, headerSort: false, hozAlign: 'center', headerHozAlign: 'center',
                  headerTooltip: 'Queue Sbgt as this campaign\'s TikTok daily budget',
                  formatter: function(c) {
                      const d = c.getRow().getData();
                      if (!sbgtPushable(d)) { return Number(d.sbgt) === 0 && d.sbgt != null && d.sbgt !== '' ? '<span class="text-muted small" title="Sbgt 0 = pause; TikTok budgets must be at least $1, so it is not pushed">—</span>' : ''; }
                      return '<button type="button" class="btn btn-sm btn-success tt-push-one" data-id="' + String(d.campaign_id).replace(/[^0-9]/g, '') + '" data-bgt="' + Number(d.sbgt) + '" title="Push $' + Number(d.sbgt) + ' as the daily budget (now $' + Number(d.budget || 0) + ')"><i class="fas fa-upload"></i></button>';
                  } },
                Object.assign(numCol('L30 Spend', 'l30_spend', 100, moneyCell), { headerTooltip: 'Spend (cost) of the last 30 days, whichever range is selected' }),
                numCol('SKU orders', 'sku_orders', 100, intCell),
                numCol('Cost per order', 'cost_per_order', 120, wholeMoneyCell),
                numCol('Gross revenue', 'gross_revenue', 120, wholeMoneyCell),
                numCol('ROI', 'roi', 65, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(1); }),
                numCol('ACOS', 'acos', 75, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Math.round(Number(v)) + '%'; }),
                numCol('Impressions', 'impressions', 110, intCell),
                numCol('Clicks', 'clicks', 75, intCell),
                Object.assign(numCol('CVR %', 'cvr', 85, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(2) + '%'; }),
                    { headerTooltip: 'Creative orders ÷ creative clicks (video-level data)' }),
                // Lifetime = every day since the campaign started (range LT, pulled by the sync job), whatever range button is active
                Object.assign(numCol('LT Cost', 'lt_cost', 100, wholeMoneyCell), { headerTooltip: 'Lifetime cost (all days since the campaign started)' }),
                Object.assign(numCol('LT SKU orders', 'lt_sku_orders', 115, intCell), { headerTooltip: 'Lifetime SKU orders' }),
                Object.assign(numCol('LT Gross revenue', 'lt_gross_revenue', 130, wholeMoneyCell), { headerTooltip: 'Lifetime gross revenue' }),
                Object.assign(numCol('LT ROI', 'lt_roi', 80, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Number(v).toFixed(1); }),
                    { headerTooltip: 'Lifetime gross revenue ÷ lifetime cost' }),
                Object.assign(numCol('LT ACOS', 'lt_acos', 85, function(c) { const v = c.getValue(); return (v == null || v === '') ? '' : Math.round(Number(v)) + '%'; }),
                    { headerTooltip: 'Lifetime cost ÷ lifetime gross revenue' }),
                { title: 'Status', field: 'status', width: 65, sorter: 'string', hozAlign: 'center', headerHozAlign: 'center',
                  formatter: function(c) {
                      const v = c.getValue();
                      if (v == null || v === '') { return ''; }
                      const u = String(v).toUpperCase();
                      let color = '#ffc107';
                      if (u.indexOf('DISABLE') !== -1 || u.indexOf('PAUSE') !== -1 || u.indexOf('DELETE') !== -1) {
                          color = '#dc3545';
                      } else if (u.indexOf('ENABLE') !== -1 || u.indexOf('ACTIVE') !== -1) {
                          color = '#28a745';
                      }
                      return '<span title="' + String(v).replace(/[<>"&]/g, '') + '" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' + color + ';"></span>';
                  } },
            ],
        });

        // show the Sbgt column only while the rule is ON
        table.on('dataLoaded', function() {
            try { if (sbgtOn) { table.showColumn('sbgt'); table.showColumn('sbgt_push'); } else { table.hideColumn('sbgt'); table.hideColumn('sbgt_push'); } } catch (e) { /* column not ready yet */ }
            refreshPushAll();
        });

        $('#tt-range button').on('click', function() {
            range = $(this).data('range');
            $('#tt-range button').removeClass('btn-primary').addClass('btn-outline-primary');
            $(this).removeClass('btn-outline-primary').addClass('btn-primary');
            table.setData(DATA_URL, { range: range });
        });

        function applyFilters() {
            const name = $('#tt-f-name').val().trim().toLowerCase();
            const id = $('#tt-f-id').val().trim();
            table.clearFilter(true);
            if (!name && !id) { return; }
            table.setFilter(function(row) {
                if (name && !String(row.campaign_name || '').toLowerCase().includes(name)) return false;
                if (id && !String(row.campaign_id || '').includes(id)) return false;
                return true;
            });
        }
        $('#tt-f-name, #tt-f-id').on('input', applyFilters);
        $('#tt-csv').on('click', function() {
            table.download('csv', 'tiktok_dashboard_' + range + '.csv');
        });
    });
</script>
@endsection
