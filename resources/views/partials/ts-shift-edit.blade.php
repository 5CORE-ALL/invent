{{-- Task Summary: per-person shift timing editor (president@5core.com only; enforced server-side too). --}}
<style>
    .ts-shift-btn { border: 0; background: transparent; padding: .05rem .3rem; font-size: .8rem; border-radius: .25rem; color: inherit; cursor: pointer; }
    .ts-shift-btn:hover, .ts-shift-btn:focus-visible { background: #f1f5f9; color: #2563eb; }
    .ts-shift-pop { position: absolute; z-index: 2100; background: #fff; border: 1px solid #cbd5e1; border-radius: .5rem; box-shadow: 0 8px 24px rgba(15, 23, 42, .18); padding: .6rem .7rem; width: 15rem; }
    .ts-shift-pop[hidden] { display: none; }
    .ts-shift-pop .ts-shift-title { font-size: .78rem; font-weight: 600; margin-bottom: .4rem; color: #334155; }
    .ts-shift-pop .ts-shift-row { display: flex; align-items: center; gap: .4rem; margin-bottom: .35rem; font-size: .8rem; }
    .ts-shift-pop .ts-shift-row label { width: 2.4rem; margin: 0; color: #64748b; }
    .ts-shift-pop input[type="time"] { flex: 1; font-size: .85rem; padding: .1rem .3rem; border: 1px solid #cbd5e1; border-radius: .25rem; }
    .ts-shift-pop .ts-shift-actions { display: flex; gap: .35rem; justify-content: flex-end; margin-top: .45rem; }
    .ts-shift-pop .ts-shift-err { color: #dc2626; font-size: .75rem; min-height: 1rem; }
    .ts-shift-pop.is-saving { opacity: .6; pointer-events: none; }
</style>
<script>
(function () {
    var URL_SHIFT = @json(route('tasks.users.shift'));
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrf = csrfMeta ? csrfMeta.getAttribute('content') : @json(csrf_token());

    var pop = document.createElement('div');
    pop.className = 'ts-shift-pop';
    pop.hidden = true;
    pop.innerHTML =
        '<div class="ts-shift-title"></div>' +
        '<div class="ts-shift-row"><label for="ts-shift-start">Start</label><input type="time" id="ts-shift-start"></div>' +
        '<div class="ts-shift-row"><label for="ts-shift-end">End</label><input type="time" id="ts-shift-end"></div>' +
        '<div class="ts-shift-err" role="alert"></div>' +
        '<div class="ts-shift-actions">' +
            '<button type="button" class="btn btn-sm btn-light ts-shift-clear">Clear</button>' +
            '<button type="button" class="btn btn-sm btn-light ts-shift-cancel">Cancel</button>' +
            '<button type="button" class="btn btn-sm btn-primary ts-shift-save">Save</button>' +
        '</div>';
    document.body.appendChild(pop);

    var titleEl = pop.querySelector('.ts-shift-title');
    var startEl = pop.querySelector('#ts-shift-start');
    var endEl = pop.querySelector('#ts-shift-end');
    var errEl = pop.querySelector('.ts-shift-err');
    var current = null; // the open .ts-shift-btn

    function close() { pop.hidden = true; current = null; errEl.textContent = ''; }

    function open(btn) {
        current = btn;
        titleEl.textContent = 'Timing — ' + (btn.getAttribute('data-user-name') || '');
        startEl.value = btn.getAttribute('data-shift-start') || '';
        endEl.value = btn.getAttribute('data-shift-end') || '';
        errEl.textContent = '';
        pop.hidden = false;
        var r = btn.getBoundingClientRect();
        var left = Math.max(8, Math.min(r.left + window.scrollX, window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 8));
        pop.style.left = left + 'px';
        pop.style.top = (r.bottom + window.scrollY + 4) + 'px';
        startEl.focus();
    }

    function applyToRow(btn, start, end) {
        var label = (start && end) ? (start + '–' + end) : 'Set';
        btn.textContent = label;
        btn.setAttribute('data-shift-start', start || '');
        btn.setAttribute('data-shift-end', end || '');
        var tr = btn.closest('tr.task-summary-row');
        if (tr) tr.setAttribute('data-sort-shift', (start && end) ? (start + '-' + end) : '~');
    }

    function save(start, end) {
        if (!current) return;
        var btn = current;
        pop.classList.add('is-saving');
        fetch(URL_SHIFT, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ user_id: parseInt(btn.getAttribute('data-user-id'), 10), shift_start: start, shift_end: end })
        }).then(function (r) {
            return r.json().then(function (j) {
                if (!r.ok || j.success === false) {
                    var f = j.errors ? Object.values(j.errors)[0][0] : null;
                    throw new Error(f || j.message || 'Request failed');
                }
                return j;
            });
        }).then(function (j) {
            applyToRow(btn, (j.user && j.user.shift_start) || '', (j.user && j.user.shift_end) || '');
            close();
        }).catch(function (err) {
            errEl.textContent = err.message || 'Could not save';
        }).then(function () { pop.classList.remove('is-saving'); });
    }

    pop.querySelector('.ts-shift-save').addEventListener('click', function () {
        if (!startEl.value || !endEl.value) { errEl.textContent = 'Set both start and end time (or use Clear).'; return; }
        save(startEl.value, endEl.value);
    });
    pop.querySelector('.ts-shift-clear').addEventListener('click', function () { save('', ''); });
    pop.querySelector('.ts-shift-cancel').addEventListener('click', close);

    document.addEventListener('click', function (e) {
        var b = e.target && e.target.closest && e.target.closest('.ts-shift-btn');
        if (b) {
            e.preventDefault(); e.stopPropagation();
            if (current === b && !pop.hidden) { close(); } else { open(b); }
            return;
        }
        if (!pop.hidden && !pop.contains(e.target)) close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !pop.hidden) close(); });
})();
</script>
