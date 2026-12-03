@extends('layouts.vertical', ['title' => '4Seller Orders Upload'])

@section('content')
    <div class="container-fluid py-3">
        <h4 class="mb-3">4Seller Orders Upload</h4>

        @if ($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif


        <div class="card mb-4">
            <div class="card-body">
                <form id="fsUploadForm" class="row g-2 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label">4Seller order export (.txt, .tsv, .csv, .xlsx)</label>
                        <input type="file" id="fsFile" class="form-control" accept=".txt,.tsv,.csv,.xlsx,.xls" required>
                    </div>
                    <div class="col-auto">
                        <button type="submit" id="fsBtn" class="btn btn-primary">Upload</button>
                        <a href="{{ route('fourseller.orders.upload.template') }}" class="btn btn-outline-secondary">Download format</a>
                    </div>
                </form>
                <div id="fsProgressWrap" class="mt-3 d-none">
                    <div class="progress" style="height: 22px;">
                        <div id="fsBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%">0%</div>
                    </div>
                    <div id="fsStatus" class="small mt-1 text-muted"></div>
                </div>
                <div id="fsResult" class="mt-2"></div>
                <div class="text-muted small mt-2">Re-uploading the same orders updates them; nothing is duplicated.</div>
            </div>
        </div>

        <h6>Latest rows ({{ number_format($total) }} total)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>Platform</th><th>Shop</th><th>Order</th><th>Status</th><th>SKU</th>
                        <th>Qty</th><th>Total</th><th>Tracking</th><th>Created</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recent as $o)
                        <tr>
                            <td>{{ $o->platform }}</td>
                            <td>{{ $o->shop_name }}</td>
                            <td>{{ $o->order_number }}</td>
                            <td>{{ $o->platform_order_status }}</td>
                            <td>{{ $o->shop_sku }}</td>
                            <td>{{ $o->quantity }}</td>
                            <td>{{ $o->order_total }} {{ $o->currency }}</td>
                            <td>{{ $o->tracking_no }}</td>
                            <td>{{ $o->create_time }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted">No orders uploaded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@section('script')
    <script>
        (function () {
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
                result.innerHTML = '<div class="alert alert-danger mb-0"></div>';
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
                    box.className = 'alert alert-success mb-0';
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
        })();
    </script>
@endsection
