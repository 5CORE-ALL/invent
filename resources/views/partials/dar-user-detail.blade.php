{{--
    One user's last 30 days: DAR filed (left half) next to the tasks they
    completed the same day (right half).

    Open from anywhere with:
        window.DarUserDetail.open({ id, name, avatar, pct, count, target, band })
    or by putting `.ts-dar-view-btn` + data-user-id / data-user-name /
    data-dar-pct / data-dar-count / data-dar-target / data-dar-band on a button.
    Data comes from route('dar.user-detail').
--}}
@once
<style>
    .ts-dar-view-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.45rem;
        height: 1.45rem;
        padding: 0;
        border: 0;
        border-radius: 50%;
        background: rgba(99, 102, 241, 0.14);
        color: #4f46e5;
        font-size: 0.82rem;
        line-height: 1;
        cursor: pointer;
        vertical-align: middle;
        transition: transform .12s ease, box-shadow .12s ease;
    }
    .ts-dar-view-btn:hover { transform: scale(1.12); box-shadow: 0 3px 10px rgba(79, 70, 229, .3); }

    #tsDarDetailModal .modal-content { border: 0; border-radius: 20px; overflow: hidden; box-shadow: 0 24px 60px rgba(31, 41, 90, .28); }
    #tsDarDetailModal .modal-header { background: linear-gradient(135deg, #eef2ff 0%, #e6f7f4 100%); border-bottom: 1px solid #e3e8f5; }
    #tsDarDetailModal .modal-body { background: #fbfcff; padding: 16px 20px; }
    .ts-dd-avatar {
        width: 46px; height: 46px; border-radius: 50%; object-fit: cover; flex: 0 0 auto;
        border: 2px solid #fff; box-shadow: 0 0 0 2px #c7d2fe, 0 4px 10px rgba(99, 102, 241, .25);
    }
    .ts-dd-avatar-fallback {
        display: inline-flex; align-items: center; justify-content: center;
        color: #fff; font-weight: 800; font-size: 16px; background: linear-gradient(135deg, #6366f1, #06b6d4);
    }
    .ts-dd-name { font-size: 15px; font-weight: 800; color: #1f2a44; line-height: 1.2; }
    .ts-dd-score { display: inline-block; margin-top: 3px; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 800; color: #000; }
    .ts-dd-score.is-high { background: #bbf7d0; }
    .ts-dd-score.is-mid  { background: #fef08a; }
    .ts-dd-score.is-low  { background: #fecaca; }
    .ts-dd-day { margin-bottom: 16px; }
    .ts-dd-date {
        display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;
        margin-bottom: 6px;
    }
    .ts-dd-datechip {
        display: inline-block; padding: 4px 12px; border-radius: 10px;
        background: #f4f6fb; color: #3b4466; font-size: 12px; font-weight: 700;
    }
    .ts-dd-spent {
        display: inline-block; padding: 4px 10px; border-radius: 10px;
        background: #ecfeff; color: #0f766e; font-size: 12px; font-weight: 700;
    }
    .ts-dd-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media (max-width: 767px) { .ts-dd-grid { grid-template-columns: 1fr; } }
    .ts-dd-col { background: #fff; border: 1px solid #e3e8f5; border-radius: 14px; padding: 10px 12px; box-shadow: 0 2px 10px rgba(31, 41, 90, .04); }
    .ts-dd-col.is-dar   { border-top: 3px solid #6366f1; }
    .ts-dd-col.is-tasks { border-top: 3px solid #14b8a6; }
    .ts-dd-colhead {
        display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;
        font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; color: #4b5578;
    }
    .ts-dd-colhead b { color: #4f46e5; font-size: 12px; }
    .ts-dd-col.is-tasks .ts-dd-colhead b { color: #0f766e; }
    .ts-dd-item {
        display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;
        padding: 7px 0; border-top: 1px solid #f0f2f8; font-size: 12.5px;
    }
    .ts-dd-colhead + .ts-dd-item { border-top: 0; }
    .ts-dd-text { flex: 1; color: #1f2a44; line-height: 1.4; word-break: break-word; }
    .ts-dd-group {
        display: inline-block; margin-left: 6px; padding: 0 8px; border-radius: 999px;
        background: #f1f5f9; color: #64748b; font-size: 10.5px; font-weight: 600;
    }
    .ts-dd-pill {
        flex: 0 0 auto; min-width: 40px; padding: 2px 10px; text-align: center; border-radius: 999px;
        background: linear-gradient(135deg, #eef2ff, #e0f2fe); border: 1px solid #c7d2fe;
        color: #3730a3; font-size: 12px; font-weight: 700;
    }
    .ts-dd-times { white-space: nowrap; font-weight: 700; color: #0f766e; font-size: 12px; }
    .ts-dd-times small { color: #94a3b8; font-weight: 600; }
    .ts-dd-empty { padding: 10px 0; font-size: 12.5px; color: #94a3b8; font-style: italic; }
    .ts-dd-empty.is-missed-dar { color: #dc2626; font-style: normal; font-weight: 700; }
    .ts-dd-item.is-missed .ts-dd-text,
    .ts-dd-item.is-missed .ts-dd-times,
    .ts-dd-item.is-missed .ts-dd-times small { color: #dc2626; }
    .ts-dd-missed-tag {
        display: inline-block; margin-left: 6px; padding: 0 8px; border-radius: 999px;
        background: #fee2e2; color: #b91c1c; font-size: 10.5px; font-weight: 700;
    }
    .ts-dd-col.is-dar.is-missed { border-top-color: #dc2626; }
</style>

<div class="modal fade" id="tsDarDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3" id="tsDarDetailHead"></div>
                <span class="ms-auto me-3 text-muted small">Last 30 days &middot; DAR (left) vs tasks the same day (right)</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="tsDarDetailBody"></div>
        </div>
    </div>
</div>

<script>
(function () {
    var detailUrl = @json(route('dar.user-detail'));
    var modal = null;
    var token = 0;

    function esc(s) {
        var d = document.createElement('div');
        d.textContent = (s == null ? '' : String(s));
        return d.innerHTML;
    }
    function attr(s) { return esc(s).replace(/"/g, '&quot;'); }
    function hm(mins) {
        var m = Math.round(Number(mins) || 0), h = Math.floor(m / 60), r = m % 60;
        if (h > 0 && r > 0) return h + 'h ' + r + 'm';
        if (h > 0) return h + 'h';
        return r + 'm';
    }
    function minLabel(v) { return (v === null || v === undefined) ? '&mdash;' : esc(hm(v)); }
    function dayLabel(ymd) {
        var m = String(ymd || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (!m) return String(ymd || '');
        var mon = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][parseInt(m[2], 10) - 1] || m[2];
        return m[3] + ' ' + mon;
    }

    window.tsDarDetailAvatarFallback = function (img) {
        var span = document.createElement('span');
        span.className = 'ts-dd-avatar ts-dd-avatar-fallback';
        span.textContent = img.getAttribute('data-initial') || '?';
        img.replaceWith(span);
    };
    function avatarHtml(name, avatar) {
        var initial = esc((name || '?').trim().charAt(0).toUpperCase() || '?');
        if (!avatar) return '<span class="ts-dd-avatar ts-dd-avatar-fallback">' + initial + '</span>';
        return '<img class="ts-dd-avatar" src="' + attr(avatar) + '" alt="' + attr(name) + '" data-initial="' + initial + '" onerror="tsDarDetailAvatarFallback(this)">';
    }

    function renderDay(day) {
        var darMissed = !!day.dar_missed;
        var darHtml = day.dar.length
            ? day.dar.map(function (r) {
                return '<div class="ts-dd-item"><div class="ts-dd-text">' + esc(r.task || '—') + '</div>'
                    + '<span class="ts-dd-pill">' + (r.time_taken === null ? '—' : esc(r.time_taken)) + '</span></div>';
            }).join('')
            : (darMissed
                ? '<div class="ts-dd-empty is-missed-dar">😢 Missed DAR</div>'
                : '<div class="ts-dd-empty"><i class="ri-close-circle-line me-1"></i>' + (day.weekend ? 'Weekend' : (day.logged_in === false ? 'Not logged in' : 'No DAR filed yet')) + '</div>');

        var taskHtml = day.tasks.length
            ? day.tasks.map(function (t) {
                var missed = !!t.missed;
                return '<div class="ts-dd-item' + (missed ? ' is-missed' : '') + '"><div class="ts-dd-text">' + esc(t.title || '—')
                    + (t.group ? '<span class="ts-dd-group">' + esc(t.group) + '</span>' : '')
                    + (missed ? '<span class="ts-dd-missed-tag">Missed</span>' : '') + '</div>'
                    + '<span class="ts-dd-times" title="ATC (actual) / ETC (estimated)">' + minLabel(t.atc) + ' <small>/ ' + minLabel(t.eta) + '</small></span></div>';
            }).join('')
            : '<div class="ts-dd-empty"><i class="ri-subtract-line me-1"></i>No tasks</div>';

        var darTotal = day.dar.reduce(function (s, r) { return s + (Number(r.time_taken) || 0); }, 0);
        var atcTotal = day.tasks.reduce(function (s, t) { return s + (t.missed ? 0 : (Number(t.atc) || 0)); }, 0);
        var darCount = day.dar.length;
        var taskCount = day.tasks.length;
        var spent = Number(day.time_spent) || 0;

        return '<div class="ts-dd-day"><div class="ts-dd-date"><span class="ts-dd-datechip">' + esc(dayLabel(day.date)) + '</span>'
            + '<span class="ts-dd-spent" title="Time spent that day">' + esc(hm(spent)) + ' spent</span></div>'
            + '<div class="ts-dd-grid">'
            +   '<div class="ts-dd-col is-dar' + (darMissed ? ' is-missed' : '') + '"><div class="ts-dd-colhead"><span>' + (darMissed ? 'DAR missed' : 'DAR filed') + '</span><b>' + (darCount ? (darCount + ' · ' + esc(hm(darTotal))) : '') + '</b></div>' + darHtml + '</div>'
            +   '<div class="ts-dd-col is-tasks"><div class="ts-dd-colhead"><span>Tasks that day</span><b>' + (taskCount ? (taskCount + ' · ' + esc(hm(atcTotal))) : '') + '</b></div>' + taskHtml + '</div>'
            + '</div></div>';
    }

    function open(o) {
        var modalEl = document.getElementById('tsDarDetailModal');
        if (!modalEl || !o || !o.id) return;
        if (!modal) modal = bootstrap.Modal.getOrCreateInstance(modalEl);

        var band = o.band === 'high' ? 'high' : (o.band === 'mid' ? 'mid' : 'low');
        document.getElementById('tsDarDetailHead').innerHTML = avatarHtml(o.name, o.avatar)
            + '<div><div class="ts-dd-name">' + esc(o.name || 'Team member') + '</div>'
            + '<span class="ts-dd-score is-' + band + '">DAR ' + (parseInt(o.pct, 10) || 0) + '% &middot; ' + (parseInt(o.count, 10) || 0) + '/' + (parseInt(o.target, 10) || 25) + '</span></div>';

        var body = document.getElementById('tsDarDetailBody');
        body.innerHTML = '<div class="text-center text-muted py-5"><i class="ri-loader-4-line me-2"></i>Loading…</div>';
        modal.show();

        var my = ++token;
        fetch(detailUrl + '?user_id=' + encodeURIComponent(o.id), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        }).then(function (res) {
            if (my !== token) return;
            // The header avatar / score come from the server too, so they match the Summary tab.
            if (res.user) {
                document.getElementById('tsDarDetailHead').innerHTML = avatarHtml(res.user.name, res.user.avatar)
                    + '<div><div class="ts-dd-name">' + esc(res.user.name) + '</div>'
                    + '<span class="ts-dd-score is-' + esc(res.user.dar_band) + '">DAR ' + (Number(res.user.dar_pct) || 0) + '% &middot; ' + res.user.dar_count + '/' + res.user.dar_target + '</span></div>';
            }
            var days = (res.days || []).filter(function (d, i) {
                return i === 0 || d.dar_missed || d.dar.length || d.tasks.length || d.time_spent;
            });
            body.innerHTML = days.length
                ? days.map(renderDay).join('')
                : '<div class="text-center text-muted py-5">No DAR or tasks in the last 30 days.</div>';
        }).catch(function () {
            if (my !== token) return;
            body.innerHTML = '<div class="text-center text-danger py-5">Could not load this user.</div>';
        });
    }

    window.DarUserDetail = { open: open };

    document.addEventListener('click', function (e) {
        var btn = e.target && e.target.closest && e.target.closest('.ts-dar-view-btn');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        open({
            id: btn.getAttribute('data-user-id'),
            name: btn.getAttribute('data-user-name'),
            avatar: btn.getAttribute('data-user-avatar'),
            pct: btn.getAttribute('data-dar-pct'),
            count: btn.getAttribute('data-dar-count'),
            target: btn.getAttribute('data-dar-target'),
            band: btn.getAttribute('data-dar-band')
        });
    });
})();
</script>
@endonce
