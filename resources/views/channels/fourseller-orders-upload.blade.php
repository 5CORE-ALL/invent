@extends('layouts.vertical', ['title' => '4Seller Orders Upload'])

@section('css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f5f7fa !important; }

        .fs-panel { background:#fff; border:1px solid #e2e8f0; border-radius:12px; box-shadow:0 1px 3px rgba(15,23,42,.06); padding:.5rem .75rem; margin-bottom:.5rem; }
        .fs-title { font-size:.8rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:#1e3a8a; white-space:nowrap; }
        .fs-filters { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem; }
        .fs-filters label { display:flex; align-items:center; gap:.3rem; margin:0; font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:#475569; white-space:nowrap; }
        .fs-filters input[type=date] { width:128px; }
        .fs-panel input.form-control-sm, .fs-panel select.form-select-sm { height:28px; font-size:.78rem; padding-top:.1rem; padding-bottom:.1rem; }
        .fs-panel .btn-sm { font-size:.78rem; padding:.15rem .6rem; white-space:nowrap; }

        /* Summary blocks - same look as the Active Channel dashboard */
        .fs-summary { display:grid; grid-template-columns: minmax(0,1fr) minmax(0,2fr) minmax(0,1.4fr); gap:.5rem; margin-bottom:.5rem; }
        @media (max-width: 992px) { .fs-summary { grid-template-columns: 1fr; } }
        .fs-block { border-radius:12px; padding:.5rem .6rem .6rem; background:#fef9c3; border:1px solid #facc15; box-shadow:0 1px 2px rgba(15,23,42,.06); min-width:0; }
        .fs-block-title { font-size:.68rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; line-height:1; margin:0 0 .35rem; color:#854d0e; }
        .fs-badge-row { display:flex; flex-wrap:wrap; gap:.3rem; }
        .fs-badge-row .badge { flex:1 1 0; min-width:0; min-height:31px; display:inline-flex; align-items:center; justify-content:center; gap:.3rem; padding:.1rem .4rem !important; font-size:.86rem !important; font-weight:700; border-radius:.375rem; white-space:nowrap; cursor:default; }
        .fs-badge-row .badge small { font-size:.62rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; opacity:.8; }

        /* Table - light blue header like Active Channel */
        .fs-table-wrap { background:#fff; border:1px solid #e2e8f0; border-radius:10px; overflow:auto; }
        .fs-table { width:100%; border-collapse:collapse; font-size:11.5px; color:#334155; }
        .fs-table thead th { position:sticky; top:0; background:#dbeafe; color:#0f172a; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.02em; padding:6px 8px; text-align:left; white-space:nowrap; border-bottom:1px solid #93c5fd; }
        .fs-table tbody td { padding:4px 8px; white-space:nowrap; border-bottom:1px solid #eef2f7; }
        .fs-table tbody tr:nth-child(odd) td { background:#f4f8fc; }
        .fs-table tbody tr:hover td { background:#e0edff; }
        .fs-table .num { text-align:right; font-variant-numeric:tabular-nums; }
        .fs-pager { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.5rem; margin-top:.5rem; }
        .fs-pager .pagination { margin:0; }
        .fs-perpage label { display:flex; align-items:center; gap:.4rem; margin:0; font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:#475569; white-space:nowrap; }
        .fs-perpage select { height:28px; font-size:.78rem; padding-top:.1rem; padding-bottom:.1rem; }
        .fs-chip { display:inline-block; padding:1px 8px; border-radius:999px; font-size:10.5px; font-weight:700; background:#e2e8f0; color:#334155; }
        .fs-chip.shipped { background:#dcfce7; color:#166534; }
        .fs-chip.cancelled, .fs-chip.canceled { background:#fee2e2; color:#991b1b; }
        .fs-chip.pending, .fs-chip.unshipped { background:#fef9c3; color:#854d0e; }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', [
        'page_title' => '4Seller Orders Upload',
        'sub_title' => 'Channels',
    ])

    @if ($errors->any())
        <div class="alert alert-danger py-1 px-2 mb-2 small">{{ $errors->first() }}</div>
    @endif

    <div class="fs-panel">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#fsUploadModal"><i class="fa-solid fa-cloud-arrow-up me-1"></i>Upload orders</button>
            <form method="GET" class="fs-filters border-start ps-3 mb-0">
                <label>From <input type="date" name="from" value="{{ $filters['from'] }}" class="form-control form-control-sm"></label>
                <label>To <input type="date" name="to" value="{{ $filters['to'] }}" class="form-control form-control-sm"></label>
                <label>Shop
                    <select name="shop" class="form-select form-select-sm" style="width:110px;">
                        <option value="">All</option>
                        @foreach ($shops as $s)
                            <option value="{{ $s }}" @selected($filters['shop'] === $s)>{{ $s }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Status
                    <select name="status" class="form-select form-select-sm" style="width:100px;">
                        <option value="">All</option>
                        @foreach ($statuses as $s)
                            <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ $s }}</option>
                        @endforeach
                    </select>
                </label>
                <input type="hidden" name="per_page" value="{{ $perPage }}">
                <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                <a href="{{ route('fourseller.orders.upload') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </form>
        </div>
    </div>

    @php
        $t = $totals;
        $m = fn ($n) => '$'.number_format((float) $n, 2);
        $diff = (float) $t->ship_rec - (float) $t->ship_spent;
        $b = fn ($k, $val, $cls, $tip = '', $text = '') => '<span class="badge '.$cls.'" style="'.($text ? 'color:'.$text.';' : '').'"'.($tip ? ' title="'.e($tip).'"' : '').'><small>'.e($k).'</small>'.$val.'</span>';
    @endphp
    <div class="fs-summary">
        <div class="fs-block">
            <div class="fs-block-title">Ord</div>
            <div class="fs-badge-row">
                {!! $b('Ord', number_format($t->orders), 'bg-info', 'Orders', 'black') !!}
                {!! $b('Rows', number_format($rows), 'bg-info', 'Ord lines uploaded', 'black') !!}
                {!! $b('Units', number_format($t->units), 'bg-info', '', 'black') !!}
            </div>
        </div>
        <div class="fs-block">
            <div class="fs-block-title">Sales</div>
            <div class="fs-badge-row">
                {!! $b('Ord total', $m($t->order_total), 'bg-success', 'Sum of order totals, once per order.', 'black') !!}
                {!! $b('Subtotal', $m($t->subtotal), 'bg-success', '', 'black') !!}
                {!! $b('Tax', $m($t->tax), 'bg-success', '', 'black') !!}
                {!! $b('Discount', $m($t->discount), 'bg-success', '', 'black') !!}
            </div>
        </div>
        <div class="fs-block">
            <div class="fs-block-title">Shipping spent</div>
            <div class="fs-badge-row">
                {!! $b('Ship rec', $m($t->ship_rec), 'bg-primary', 'Shipping the buyer paid (once per order).', 'white') !!}
                {!! $b('Ship spent', $m($t->ship_spent), 'bg-primary', 'Logistics shipping fee (once per order).', 'white') !!}
                {!! $b('Diff', $m($diff), $diff < 0 ? 'bg-danger' : 'bg-success', 'Ship rec minus ship spent.', $diff < 0 ? 'white' : 'black') !!}
            </div>
        </div>
    </div>

    <div class="fs-table-wrap">
        <table class="fs-table">
            <thead>
                <tr>
                    <th>Platform</th><th>Shop</th><th title="Order number">Ord</th><th>Status</th><th>SKU</th>
                    <th class="num">Qty</th><th class="num">Total</th><th>Tracking</th><th>Created</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recent as $o)
                    <tr>
                        <td>{{ $o->platform }}</td>
                        <td>{{ $o->shop_name }}</td>
                        <td>{{ $o->order_number }}</td>
                        <td>@if ($o->platform_order_status)<span class="fs-chip {{ strtolower($o->platform_order_status) }}">{{ $o->platform_order_status }}</span>@endif</td>
                        <td>{{ $o->shop_sku }}</td>
                        <td class="num">{{ $o->quantity }}</td>
                        <td class="num">{{ $o->order_total !== null ? number_format((float) $o->order_total, 2) : '' }} {{ $o->currency }}</td>
                        <td>{{ $o->tracking_no }}</td>
                        <td>{{ $o->create_time }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-3">No orders uploaded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="fs-pager">
        <div class="small text-muted">
            @if ($recent->total() > 0)
                Showing {{ number_format($recent->firstItem()) }}-{{ number_format($recent->lastItem()) }} of {{ number_format($recent->total()) }} rows
            @endif
        </div>
        <div>{{ $recent->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        <form method="GET" class="fs-perpage mb-0">
            @foreach (['from', 'to', 'shop', 'status'] as $k)
                @if (! empty($filters[$k]))<input type="hidden" name="{{ $k }}" value="{{ $filters[$k] }}">@endif
            @endforeach
            <label>Rows per page
                <select name="per_page" class="form-select form-select-sm" style="width:80px;" onchange="this.form.submit()">
                    @foreach ($perPageOptions as $n)
                        <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                    @endforeach
                </select>
            </label>
        </form>
    </div>
@endsection

@section('modal')
    <div class="modal fade" id="fsUploadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fs-title mb-0"><i class="fa-solid fa-cloud-arrow-up me-1"></i>Upload 4Seller orders</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="fsUploadForm" class="mb-0">
                    <div class="modal-body">
                        <label class="form-label small mb-1">4Seller order export (.txt, .tsv, .csv, .xlsx)</label>
                        <input type="file" id="fsFile" class="form-control form-control-sm" accept=".txt,.tsv,.csv,.xlsx,.xls" required>
                        <div class="small text-muted mt-1">Re-uploading the same orders updates them; nothing is duplicated.</div>
                        <div id="fsProgressWrap" class="mt-3 d-none">
                            <div class="progress" style="height: 16px;">
                                <div id="fsBar" class="progress-bar progress-bar-striped progress-bar-animated small" role="progressbar" style="width: 0%">0%</div>
                            </div>
                            <div id="fsStatus" class="small text-muted mt-1"></div>
                        </div>
                        <div id="fsResult"></div>
                    </div>
                    <div class="modal-footer py-2">
                        <a href="{{ route('fourseller.orders.upload.template') }}" class="btn btn-sm btn-outline-secondary me-auto"><i class="fa-solid fa-download me-1"></i>Format</a>
                        <button type="button" class="btn btn-sm btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" id="fsBtn" class="btn btn-sm btn-primary"><i class="fa-solid fa-upload me-1"></i>Upload</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const CHUNK = 200;
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const form = document.getElementById('fsUploadForm');
            const btn = document.getElementById('fsBtn');
            const bar = document.getElementById('fsBar');
            const wrap = document.getElementById('fsProgressWrap');
            const status = document.getElementById('fsStatus');
            const result = document.getElementById('fsResult');

            function setProgress(pct, text) {
                pct = Math.max(0, Math.min(100, Math.round(pct)));
                bar.style.width = pct + '%';
                bar.textContent = pct + '%';
                status.textContent = text || '';
            }

            function fail(msg) {
                bar.classList.remove('progress-bar-animated');
                bar.classList.add('bg-danger');
                result.innerHTML = '<div class="alert alert-danger py-1 px-2 mt-1 mb-0 small"></div>';
                result.firstChild.textContent = msg;
                btn.disabled = false;
            }

            async function post(url, body, isForm) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: Object.assign({ 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
                        isForm ? {} : { 'Content-Type': 'application/json' }),
                    body: isForm ? body : JSON.stringify(body),
                });
                let json = {};
                try { json = await res.json(); } catch (e) {}
                if (!res.ok) {
                    const first = json.errors ? Object.values(json.errors)[0][0] : null;
                    throw new Error(first || json.message || ('Request failed (' + res.status + ')'));
                }
                return json;
            }

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const file = document.getElementById('fsFile').files[0];
                if (!file) return;

                btn.disabled = true;
                result.innerHTML = '';
                bar.classList.remove('bg-danger');
                bar.classList.add('progress-bar-animated');
                wrap.classList.remove('d-none');
                setProgress(0, 'Uploading and reading ' + file.name + '...');

                try {
                    const fd = new FormData();
                    fd.append('file', file);
                    const prep = await post(@json(route('fourseller.orders.upload.prepare')), fd, true);

                    let offset = 0, created = 0, updated = 0;
                    if (prep.total === 0) {
                        setProgress(100, 'No rows to import.');
                    }
                    while (prep.total > 0) {
                        const r = await post(@json(route('fourseller.orders.upload.chunk')),
                            { token: prep.token, offset: offset, limit: CHUNK });
                        created += r.created;
                        updated += r.updated;
                        offset = r.next_offset;
                        setProgress(offset / prep.total * 100,
                            offset + ' / ' + prep.total + ' rows (' + created + ' new, ' + updated + ' updated)');
                        if (r.done) break;
                        if (r.processed === 0) throw new Error('Import stopped unexpectedly at row ' + offset + '.');
                    }

                    bar.classList.remove('progress-bar-animated');
                    bar.classList.add('bg-success');
                    const box = document.createElement('div');
                    box.className = 'alert alert-success py-1 px-2 mt-1 mb-0 small';
                    box.textContent = 'Done: ' + prep.total + ' rows imported (' + created + ' new, ' + updated +
                        ' updated), ' + prep.skipped + ' skipped.';
                    (prep.errors || []).forEach(function (m) {
                        const d = document.createElement('div');
                        d.className = 'small text-danger';
                        d.textContent = m;
                        box.appendChild(d);
                    });
                    result.appendChild(box);
                    btn.disabled = false;
                    setTimeout(function () { location.reload(); }, 2500);
                } catch (err) {
                    fail(err.message);
                }
            });
        });
    </script>
@endsection
