@extends('layouts.vertical', ['title' => $title ?? 'Camera Access'])

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <a href="{{ route('attendance.monitor') }}" class="small text-muted">← Monitor</a>
            <h4 class="mb-0">Camera Access</h4>
            <div class="small text-muted">
                The camera must stay <strong>ON</strong> while the timer runs, and the timer will not start unless it is ON.
                Switch someone to <strong>Approved</strong> only if they may work with the camera <strong>OFF</strong>.
                Only you (President / Shobha) can approve that. Once an employee turns their camera on, only you can turn it off
                (<strong>Turn OFF</strong> below, or on their live page).
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-success-subtle text-success" id="camAllowedCount"></span>
            <span class="badge bg-warning-subtle text-warning" id="camBlockedCount"></span>
            <input type="search" id="camSearch" class="form-control form-control-sm" style="width:220px" placeholder="Search name or email">
        </div>
    </div>

    @if(! $requirement_enabled)
    <div class="alert alert-warning py-2">
        The camera requirement is <strong>not switched on yet</strong> on the server (<code>ATTENDANCE_CAMERA_REQUIRED</code>), so nobody is
        forced to use the camera right now. Approvals saved here take effect once it is switched on.
    </div>
    @endif
    <div id="camAlert" class="alert alert-danger py-2 d-none"></div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Employee</th><th>Designation</th><th class="text-center" style="width:300px">Work with camera OFF</th></tr>
                </thead>
                <tbody id="camRows">
                @foreach($employees as $e)
                    <tr data-id="{{ $e['id'] }}" data-search="{{ strtolower($e['name'].' '.$e['email'].' '.$e['designation']) }}">
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <img src="{{ $e['avatar_url'] }}" alt="" width="32" height="32" class="rounded-circle" style="object-fit:cover">
                                <div>
                                    <div class="fw-semibold">{{ $e['name'] }}
                                        <span class="badge bg-success cam-on-badge ms-1" style="{{ $e['camera_on'] ? '' : 'display:none' }}">Camera ON</span>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 ms-1 cam-off-now" style="{{ $e['camera_on'] ? '' : 'display:none' }}">Turn OFF</button>
                                    </div>
                                    <div class="small text-muted">{{ $e['email'] }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="small">{{ $e['designation'] ?: '—' }}</td>
                        <td class="text-center">
                            <div class="form-check form-switch d-inline-flex align-items-center gap-2 mb-0">
                                <input class="form-check-input cam-toggle" type="checkbox" role="switch" id="cam{{ $e['id'] }}" data-id="{{ $e['id'] }}" @checked($e['off_approved'])>
                                <label class="form-check-label small cam-label" for="cam{{ $e['id'] }}">{{ $e['off_approved'] ? 'Approved (camera may be OFF)' : 'Camera required' }}</label>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const base = @json(url('/attendance/camera-access'));
    const alertBox = document.getElementById('camAlert');

    function refreshCounts() {
        const boxes = document.querySelectorAll('.cam-toggle');
        const on = [...boxes].filter(b => b.checked).length;
        document.getElementById('camAllowedCount').textContent = (boxes.length - on) + ' camera required';
        document.getElementById('camBlockedCount').textContent = on + ' approved OFF';
    }

    document.querySelectorAll('.cam-toggle').forEach((box) => {
        box.addEventListener('change', async () => {
            const wanted = box.checked;
            const label = box.closest('td').querySelector('.cam-label');
            box.disabled = true;
            alertBox.classList.add('d-none');
            try {
                const res = await fetch(base + '/' + box.dataset.id, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ approved: wanted }),
                });
                if (!res.ok) throw new Error('Could not save (' + res.status + ')');
                label.textContent = wanted ? 'Approved (camera may be OFF)' : 'Camera required';
            } catch (err) {
                box.checked = !wanted;
                alertBox.textContent = err.message || 'Could not save.';
                alertBox.classList.remove('d-none');
            } finally {
                box.disabled = false;
                refreshCounts();
            }
        });
    });

    document.getElementById('camSearch').addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll('#camRows tr').forEach((tr) => {
            tr.style.display = !q || tr.dataset.search.includes(q) ? '' : 'none';
        });
    });

    const offBase = @json(url('/attendance/live'));
    const rowOf = (id) => document.querySelector('#camRows tr[data-id="' + id + '"]');
    function paintOn(ids) {
        const on = new Set(ids.map(Number));
        document.querySelectorAll('#camRows tr').forEach((tr) => {
            const isOn = on.has(Number(tr.dataset.id));
            tr.querySelector('.cam-on-badge').style.display = isOn ? '' : 'none';
            tr.querySelector('.cam-off-now').style.display = isOn ? '' : 'none';
        });
    }
    document.querySelectorAll('.cam-off-now').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const tr = btn.closest('tr');
            if (!confirm('Turn off ' + tr.querySelector('.fw-semibold').firstChild.textContent.trim() + "'s camera?")) return;
            btn.disabled = true;
            try {
                const res = await fetch(offBase + '/' + tr.dataset.id + '/camera/off', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) throw new Error('Could not turn it off (' + res.status + ')');
                tr.querySelector('.cam-on-badge').style.display = 'none';
                btn.style.display = 'none';
            } catch (err) {
                alertBox.textContent = err.message;
                alertBox.classList.remove('d-none');
            } finally { btn.disabled = false; }
        });
    });
    async function pollOn() {
        try {
            const res = await fetch(@json(route('attendance.camera-access.status')), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (res.ok) paintOn((await res.json()).on || []);
        } catch (_) { /* try again next tick */ }
    }
    setInterval(() => { if (!document.hidden) pollOn(); }, 5000);

    refreshCounts();
})();
</script>
@endsection
