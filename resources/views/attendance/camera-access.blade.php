@extends('layouts.vertical', ['title' => $title ?? 'Camera Access'])

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <a href="{{ route('attendance.monitor') }}" class="small text-muted">← Monitor</a>
            <h4 class="mb-0">Camera Access</h4>
            <div class="small text-muted">
                Everyone can use the camera by default. Switch someone off and the <strong>Enable Camera</strong> button
                in their desktop app is disabled (and their camera stops at once). They can still turn their own camera off.
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-success-subtle text-success" id="camAllowedCount"></span>
            <span class="badge bg-danger-subtle text-danger" id="camBlockedCount"></span>
            <input type="search" id="camSearch" class="form-control form-control-sm" style="width:220px" placeholder="Search name or email">
        </div>
    </div>

    <div id="camAlert" class="alert alert-danger py-2 d-none"></div>

    <div class="card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr><th>Employee</th><th>Designation</th><th class="text-center" style="width:260px">Camera access</th></tr>
                </thead>
                <tbody id="camRows">
                @foreach($employees as $e)
                    <tr data-id="{{ $e['id'] }}" data-search="{{ strtolower($e['name'].' '.$e['email'].' '.$e['designation']) }}">
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <img src="{{ $e['avatar_url'] }}" alt="" width="32" height="32" class="rounded-circle" style="object-fit:cover">
                                <div>
                                    <div class="fw-semibold">{{ $e['name'] }}</div>
                                    <div class="small text-muted">{{ $e['email'] }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="small">{{ $e['designation'] ?: '—' }}</td>
                        <td class="text-center">
                            <div class="form-check form-switch d-inline-flex align-items-center gap-2 mb-0">
                                <input class="form-check-input cam-toggle" type="checkbox" role="switch" id="cam{{ $e['id'] }}" data-id="{{ $e['id'] }}" @checked($e['allowed'])>
                                <label class="form-check-label small cam-label" for="cam{{ $e['id'] }}">{{ $e['allowed'] ? 'Allowed' : 'Disabled' }}</label>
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
        document.getElementById('camAllowedCount').textContent = on + ' allowed';
        document.getElementById('camBlockedCount').textContent = (boxes.length - on) + ' disabled';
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
                    body: JSON.stringify({ allowed: wanted }),
                });
                if (!res.ok) throw new Error('Could not save (' + res.status + ')');
                label.textContent = wanted ? 'Allowed' : 'Disabled';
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

    refreshCounts();
})();
</script>
@endsection
