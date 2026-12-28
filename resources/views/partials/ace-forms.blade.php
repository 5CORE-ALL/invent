{{-- CL, Update and Update Reports inside the ATE create / edit forms. --}}
<style>
    .acef-bar { display: flex; flex-wrap: wrap; gap: 8px; }
    .acef-btn { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #dbe3f3; background: #fff; border-radius: 8px; padding: 4px 10px; font-size: .8rem; font-weight: 700; color: #334155; }
    .acef-btn:hover, .acef-btn.is-open { border-color: #6366f1; background: #eef2ff; }
    .acef-btn .mdi-magnify { font-size: 20px; line-height: 1; }
    .acef-panel { margin-top: 8px; border: 1px solid #dbe3f3; border-radius: 10px; background: #fff; overflow: hidden; }
    .acef-head { display: flex; align-items: center; gap: 8px; padding: 6px 10px; font-weight: 700; font-size: .85rem; }
    .acef-head .acef-tools { margin-left: auto; display: flex; gap: 6px; align-items: center; }
    .acef-head .btn { padding: 0 6px; line-height: 1.6; }
    .acef-body { padding: 10px; max-height: 420px; overflow: auto; }
    .acef-hl { background: #ffe566; color: #000; padding: 1px 6px; border-radius: 4px; }
    .acef-q { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px; margin-bottom: 8px; background: #f8f9fa; }
</style>
<script>
window.AceFormsUi = window.AceFormsUi || (function () {
    var BASE = @json(url('/ace'));
    var CSRF = @json(csrf_token());
    var KINDS = {
        checklist: { label: 'CL', title: 'Checklist Questionnaire', suffix: ' Checklist', on: '#c4a000', head: 'background:linear-gradient(135deg,#c4a000,#e0c040);color:#222;', empty: 'No checklist form is attached yet.' },
        update: { label: 'Update', title: 'Update', suffix: ' Update', on: '#198754', head: 'background:linear-gradient(135deg,#198754,#4cc38a);color:#fff;', empty: 'No update structure is attached yet.' }
    };
    var seq = 0;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function qid() { return 'q_' + Math.random().toString(36).slice(2, 10); }
    function clone(o) { return o ? JSON.parse(JSON.stringify(o)) : null; }
    function api(url, body) {
        var o = { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF } };
        if (body) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
        return fetch(url, o).then(function (r) { return r.json().catch(function () { return {}; }).then(function (d) { d._ok = r.ok; return d; }); });
    }
    function parseCsv(text) {
        var rows = [], row = [], cell = '', q = false;
        text = text.replace(/^\uFEFF/, '');
        for (var i = 0; i < text.length; i++) {
            var c = text[i];
            if (q) {
                if (c === '"' && text[i + 1] === '"') { cell += '"'; i++; }
                else if (c === '"') q = false;
                else cell += c;
            } else if (c === '"') q = true;
            else if (c === ',') { row.push(cell); cell = ''; }
            else if (c === '\n' || c === '\r') {
                if (c === '\r' && text[i + 1] === '\n') i++;
                row.push(cell); rows.push(row); row = []; cell = '';
            } else cell += c;
        }
        if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
        return rows.filter(function (r) { return r.some(function (v) { return v.trim() !== ''; }); });
    }
    function csvCell(v) { v = String(v == null ? '' : v); return /[",\r\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }

    function reportsHtml(subs) {
        if (!subs.length) return '<div class="text-muted small">No update reports yet.</div>';
        return subs.map(function (s, i) {
            var items = (s.answers || []).map(function (a) {
                var v;
                if (a.type === 'checkbox') {
                    var ans = a.value || {}, yes = typeof ans === 'object' ? !!ans.answer : !!ans;
                    var acts = typeof ans === 'object' ? (Array.isArray(ans.actions) ? ans.actions : (ans.action ? [ans.action] : [])) : [];
                    var cor = typeof ans === 'object' ? (ans.corrective_action || '') : '';
                    v = '<span class="acef-hl"><i class="mdi ' + (yes ? 'mdi-check-circle' : 'mdi-close-circle') + '" style="color:' + (yes ? '#198754' : '#dc3545') + '"></i> ' + (yes ? 'Yes' : 'No') + '</span>';
                    if (!yes && (acts.length || cor)) {
                        v += '<ul class="mb-0 mt-1 ps-3 small">' + acts.map(function (x, n) {
                            return '<li><span class="text-muted">Action' + (acts.length > 1 ? ' ' + (n + 1) : '') + ':</span> <span class="acef-hl">' + esc(x) + '</span></li>';
                        }).join('') + (cor ? '<li><span class="text-muted">Corrective action:</span> <span class="acef-hl">' + esc(cor) + '</span></li>' : '') + '</ul>';
                    }
                } else v = '<span class="acef-hl">' + esc(a.value || '—') + '</span>';
                return '<li class="mb-1"><span class="text-muted">' + esc(a.label) + ':</span> ' + v + '</li>';
            }).join('');
            return '<div class="border rounded p-2 mb-2 small"><div class="d-flex justify-content-between"><strong>#' + (subs.length - i) + '</strong><span class="text-muted">' + esc(s.submitted_at) + '</span></div>' +
                '<div class="mb-1">By: ' + esc(s.submitted_by) + ' · Submission ID: ' + esc(s.id) + '</div><ul class="mb-0 ps-3">' + items + '</ul></div>';
        }).join('');
    }

    function mount(root, getTitle) {
        var uid = 'acef' + (++seq);
        var st = {};
        root.innerHTML = '<div class="acef-bar"></div><div class="acef-panel d-none"></div>';
        var bar = root.querySelector('.acef-bar'), panel = root.querySelector('.acef-panel');
        function el(sel) { return panel.querySelector(sel); }
        function all(sel) { return Array.prototype.slice.call(panel.querySelectorAll(sel)); }
        function has(k) { return !!(st.forms[k] && st.forms[k].questions && st.forms[k].questions.length); }

        function drawBar() {
            function btn(k, label, color, tip) {
                return '<button type="button" class="acef-btn' + (st.open === k ? ' is-open' : '') + '" data-acef-open="' + k + '" title="' + esc(tip) + '">' +
                    '<i class="mdi mdi-magnify" style="color:' + color + '"></i>' + label + '</button>';
            }
            var cl = st.saved.checklist && st.saved.checklist.cl_id;
            bar.innerHTML =
                btn('checklist', 'CL' + (cl ? ' <span class="fw-normal text-muted">' + esc(cl) + '</span>' : ''), has('checklist') ? KINDS.checklist.on : '#dc3545', has('checklist') ? 'Open checklist form' : 'No checklist form attached — click to open') +
                btn('update', 'Update', has('update') ? KINDS.update.on : '#dc3545', has('update') ? 'Open update form' : 'No update structure — click to create') +
                btn('reports', 'Update Reports' + (st.reports ? ' (' + st.reports + ')' : ''), st.reports ? '#198754' : '#dc3545', st.reports ? 'View update reports (' + st.reports + ')' : 'No update reports yet');
        }

        function canFill(k) { return !!(st.ruleId && st.saved[k] && !st.dirty[k]); }

        function collect() {
            if (!st.open || st.open === 'reports' || st.mode !== 'edit' || !el('.acef-title')) return;
            var qs = all('.acef-edit').map(function (r) {
                return { id: r.getAttribute('data-q'), type: r.getAttribute('data-t'), label: r.querySelector('.acef-label').value.trim(), required: r.querySelector('.acef-req').checked };
            });
            st.draft = { title: el('.acef-title').value.trim(), questions: qs };
        }
        function keepDraft() {
            collect();
            if (!st.draft) return;
            var qs = st.draft.questions.filter(function (q) { return q.label; });
            if (qs.length) {
                st.forms[st.open] = { title: st.draft.title, questions: qs };
                st.dirty[st.open] = true;
            }
            st.draft = null;
        }
        function msg(t, ok) { var m = el('.acef-msg'); if (m) { m.textContent = t || ''; m.className = 'acef-msg small mt-2 ' + (ok ? 'text-success' : 'text-danger'); } }

        function editHtml(d) {
            return '<label class="form-label small fw-bold mb-1">Form title</label>' +
                '<input type="text" class="form-control form-control-sm mb-2 acef-title" maxlength="255" value="' + esc(d.title) + '">' +
                '<div class="acef-list">' + d.questions.map(qHtml).join('') + '</div>' +
                '<div class="d-flex flex-wrap gap-2">' +
                '<button type="button" class="btn btn-sm btn-outline-primary" data-acef="add-checkbox"><i class="mdi mdi-checkbox-marked-outline me-1"></i>Add Yes/No</button>' +
                '<button type="button" class="btn btn-sm btn-outline-secondary" data-acef="add-text"><i class="mdi mdi-text me-1"></i>Add text</button>' +
                '<button type="button" class="btn btn-sm btn-success ms-auto" data-acef="keep"><i class="mdi mdi-content-save me-1"></i>Save form</button></div>' +
                '<div class="small text-muted mt-2">The form is stored when you save this ATE rule.</div>';
        }
        function qHtml(q) {
            var id = uid + '_r_' + q.id;
            return '<div class="acef-q acef-edit" data-q="' + esc(q.id) + '" data-t="' + esc(q.type) + '">' +
                '<div class="d-flex justify-content-between align-items-center mb-1"><span class="badge bg-secondary">' + (q.type === 'checkbox' ? 'Yes/No' : 'text') + '</span>' +
                '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-acef="del-q" title="Remove">&times;</button></div>' +
                '<input type="text" class="form-control form-control-sm mb-1 acef-label" maxlength="1000" placeholder="Question label" value="' + esc(q.label) + '">' +
                (q.type === 'checkbox' ? '<div class="small text-muted mb-1">Answer: Yes / No. If No — Action &amp; Corrective action (min. one required).</div>' : '') +
                '<div class="form-check"><input class="form-check-input acef-req" type="checkbox" id="' + esc(id) + '"' + (q.required ? ' checked' : '') + '><label class="form-check-label small" for="' + esc(id) + '">Required</label></div></div>';
        }
        function fillHtml(k) {
            if (!has(k)) return '<div class="alert alert-warning mb-0 small">' + KINDS[k].empty + (st.manage ? '' : ' Only Senior and Director roles can create one.') + '</div>';
            var html = st.forms[k].questions.map(function (q, i) {
                var n = uid + '_' + i;
                var h = '<div class="acef-q acef-fill" data-q="' + esc(q.id) + '"><div class="fw-semibold mb-2">' + (i + 1) + '. ' + esc(q.label) + (q.required ? ' <span class="text-danger">*</span>' : '') + '</div>';
                if (q.type === 'checkbox') {
                    h += '<div class="d-flex gap-3 mb-1">' + ['yes', 'no'].map(function (v) {
                        return '<div class="form-check"><input class="form-check-input acef-yn" type="radio" name="' + n + '" id="' + n + v + '" value="' + v + '"><label class="form-check-label" for="' + n + v + '">' + (v === 'yes' ? 'Yes' : 'No') + '</label></div>';
                    }).join('') + '</div>' +
                        '<div class="acef-no d-none border-top pt-2 mt-1"><div class="small text-muted mb-2">If No — fill at least one of the fields below <span class="text-danger">*</span></div>' +
                        '<div class="d-flex justify-content-between align-items-center mb-1"><span class="small fw-semibold">Action</span><button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-acef="add-act">+</button></div>' +
                        '<div class="acef-acts mb-2"><input type="text" class="form-control form-control-sm mb-1 acef-act" placeholder="Action"></div>' +
                        '<span class="small fw-semibold">Corrective action</span><input type="text" class="form-control form-control-sm acef-cor" placeholder="Corrective action"></div>';
                } else h += '<input type="text" class="form-control form-control-sm acef-ans" placeholder="Enter answer">';
                return h + '</div>';
            }).join('');
            return html + (canFill(k)
                ? '<div class="text-end"><button type="button" class="btn btn-sm btn-primary" data-acef="submit"><i class="mdi mdi-send me-1"></i>Submit</button></div>'
                : '<div class="small text-muted">Save the ATE rule to submit answers to this form.</div>');
        }

        function draw() {
            drawBar();
            if (!st.open) { panel.classList.add('d-none'); panel.innerHTML = ''; return; }
            panel.classList.remove('d-none');
            var close = '<button type="button" class="btn btn-sm btn-light" data-acef="close" title="Close">&times;</button>';
            if (st.open === 'reports') {
                panel.innerHTML = '<div class="acef-head" style="background:linear-gradient(135deg,#495057,#6c757d);color:#fff;"><i class="mdi mdi-history"></i>Update Reports<span class="acef-tools">' + close + '</span></div><div class="acef-body"></div>';
                var body = el('.acef-body');
                if (!st.ruleId || !st.saved.update) { body.innerHTML = reportsHtml([]); return; }
                body.innerHTML = '<div class="text-muted small">Loading…</div>';
                api(BASE + '/' + st.ruleId + '/update-reports').then(function (d) {
                    if (!d._ok) { body.innerHTML = '<div class="text-danger small">' + esc(d.message || 'Failed to load update reports') + '</div>'; return; }
                    body.innerHTML = reportsHtml(d.submissions || []);
                }).catch(function () { body.innerHTML = '<div class="text-danger small">Failed to load update reports</div>'; });
                return;
            }
            var k = st.open, K = KINDS[k];
            var tools = '<button type="button" class="btn btn-sm btn-light" data-acef="dl" title="Download template"><i class="mdi mdi-download"></i></button>' +
                (st.manage ? '<button type="button" class="btn btn-sm btn-light" data-acef="ul" title="Upload template data"><i class="mdi mdi-upload"></i></button><input type="file" class="d-none acef-file" accept=".csv,.txt,text/csv">' : '') + close;
            var modes = st.manage ? '<div class="mb-2"><div class="btn-group btn-group-sm">' +
                '<button type="button" class="btn btn-outline-dark' + (st.mode === 'fill' ? ' active' : '') + '" data-acef="fill">Fill</button>' +
                '<button type="button" class="btn btn-outline-dark' + (st.mode === 'edit' ? ' active' : '') + '" data-acef="edit">Edit form</button></div></div>' : '';
            var content;
            if (st.mode === 'edit') {
                st.draft = st.draft || clone(st.forms[k]) || { title: ((getTitle() || 'ATE') + K.suffix).slice(0, 255), questions: [] };
                content = editHtml(st.draft);
            } else content = fillHtml(k);
            panel.innerHTML = '<div class="acef-head" style="' + K.head + '"><i class="mdi mdi-magnify"></i>' + K.title + '<span class="acef-tools">' + tools + '</span></div>' +
                '<div class="acef-body">' + modes + content + '<div class="acef-msg small mt-2"></div></div>';
        }

        function leave() {
            if (st.mode === 'edit' && st.touched) keepDraft();
            st.draft = null; st.touched = false;
        }
        function open(k) {
            var same = st.open === k;
            leave();
            st.open = same ? null : k;
            st.mode = st.open && st.open !== 'reports' && st.manage && !has(st.open) ? 'edit' : 'fill';
            draw();
        }

        function submit(btn) {
            var k = st.open, answers = {}, missing = null;
            var rows = all('.acef-fill');
            st.forms[k].questions.forEach(function (q, i) {
                var r = rows[i];
                if (q.type === 'checkbox') {
                    var yn = r.querySelector('.acef-yn:checked');
                    if (!yn) { missing = missing || 'Select Yes or No for: ' + q.label; return; }
                    var yes = yn.value === 'yes';
                    var acts = Array.prototype.map.call(r.querySelectorAll('.acef-act'), function (x) { return x.value.trim(); }).filter(Boolean);
                    var cor = r.querySelector('.acef-cor').value.trim();
                    if (!yes && !acts.length && !cor) { missing = missing || 'For "' + q.label + '", enter Action or Corrective action (minimum one)'; return; }
                    answers[q.id] = { answer: yes, actions: yes ? [] : acts, action: yes ? '' : (acts[0] || ''), corrective_action: yes ? '' : cor };
                } else {
                    answers[q.id] = r.querySelector('.acef-ans').value.trim();
                    if (q.required && !answers[q.id]) missing = missing || 'Please complete required field: ' + q.label;
                }
            });
            if (missing) return msg(missing);
            btn.disabled = true;
            api(BASE + '/' + st.ruleId + '/forms/' + k + '/submit', { answers: answers }).then(function (d) {
                if (!d._ok) { msg(d.message || 'Submit failed'); btn.disabled = false; return; }
                if (k === 'update') st.reports = d.submission_count || st.reports + 1;
                draw();
                msg(d.message || 'Submitted.', true);
            }).catch(function () { msg('Submit failed'); btn.disabled = false; });
        }

        root.addEventListener('click', function (e) {
            var o = e.target.closest('[data-acef-open]');
            if (o) return open(o.getAttribute('data-acef-open'));
            var b = e.target.closest('[data-acef]');
            if (!b) return;
            var a = b.getAttribute('data-acef');
            if (a === 'close') return open(st.open);
            if (a === 'edit') { if (st.mode !== 'edit') { st.mode = 'edit'; st.draft = null; draw(); } return; }
            if (a === 'fill') { leave(); st.mode = 'fill'; draw(); return; }
            if (a === 'add-checkbox' || a === 'add-text') {
                el('.acef-list').insertAdjacentHTML('beforeend', qHtml({ id: qid(), type: a === 'add-checkbox' ? 'checkbox' : 'text', label: '', required: false }));
                el('.acef-list').lastElementChild.querySelector('.acef-label').focus();
                st.touched = true; return;
            }
            if (a === 'del-q') { b.closest('.acef-edit').remove(); st.touched = true; return; }
            if (a === 'keep') {
                collect();
                if (!st.draft.questions.some(function (q) { return q.label; })) return msg('Add at least one question with a label.');
                keepDraft(); st.touched = false; st.mode = 'fill'; draw();
                msg('Form ready. Save the ATE rule to store it.', true); return;
            }
            if (a === 'add-act') { b.closest('.acef-no').querySelector('.acef-acts').insertAdjacentHTML('beforeend', '<input type="text" class="form-control form-control-sm mb-1 acef-act" placeholder="Action">'); return; }
            if (a === 'submit') return submit(b);
            if (a === 'ul') return el('.acef-file').click();
            if (a === 'dl') {
                collect();
                var f = st.draft || st.forms[st.open];
                var qs = f && f.questions.length ? f.questions : [{ type: 'checkbox', label: 'Example yes/no question' }, { type: 'text', label: 'Example text question' }];
                var csv = '\uFEFF' + ['type,label,required'].concat(qs.map(function (q) { return [q.type, csvCell(q.label), q.required ? 1 : 0].join(','); })).join('\n');
                var link = document.createElement('a');
                link.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
                link.download = st.open + '-template.csv';
                link.click();
                setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
            }
        });
        root.addEventListener('input', function (e) {
            if (st.mode === 'edit' && e.target.closest('.acef-body')) st.touched = true;
        });
        root.addEventListener('change', function (e) {
            var t = e.target;
            if (t.classList.contains('acef-req')) st.touched = true;
            if (t.classList.contains('acef-yn')) t.closest('.acef-fill').querySelector('.acef-no').classList.toggle('d-none', t.value !== 'no');
            if (t.classList.contains('acef-file') && t.files[0]) {
                var file = t.files[0]; t.value = '';
                if (!/\.(csv|txt)$/i.test(file.name)) return msg('Upload a CSV template (type,label,required).');
                file.text().then(function (text) {
                    var rows = parseCsv(text);
                    if (!rows.length) return msg('The template file is empty.');
                    var head = rows[0].map(function (h) { return h.trim().toLowerCase(); });
                    var li = head.indexOf('label'), ti = head.indexOf('type'), ri = head.indexOf('required');
                    if (li < 0) return msg('Template must include a label column. Use type,label,required.');
                    var qs = rows.slice(1).map(function (r) {
                        var ty = ti >= 0 ? String(r[ti] || '').trim().toLowerCase() : 'text';
                        var rq = ri >= 0 ? String(r[ri] || '').trim().toLowerCase() : '';
                        return { id: qid(), label: String(r[li] || '').trim().slice(0, 1000),
                            type: ['checkbox', 'yes/no', 'yesno', 'yn', 'boolean'].indexOf(ty) >= 0 ? 'checkbox' : 'text',
                            required: ['1', 'true', 'yes', 'y', 'required'].indexOf(rq) >= 0 };
                    }).filter(function (q) { return q.label; });
                    if (!qs.length) return msg('No questions found in the template. Add rows with a label.');
                    collect();
                    var title = (st.draft && st.draft.title) || (st.forms[st.open] && st.forms[st.open].title) || ((getTitle() || 'ATE') + KINDS[st.open].suffix).slice(0, 255);
                    st.mode = 'edit'; st.draft = { title: title, questions: qs }; st.touched = true;
                    draw();
                    msg('Template loaded. Click Save form to keep it.', true);
                });
            }
        });

        function load(ruleId, forms, manage) {
            forms = forms || {};
            st = { ruleId: ruleId || null, manage: !!manage, open: null, mode: 'fill', draft: null, touched: false,
                saved: { checklist: clone(forms.checklist), update: clone(forms.update) },
                forms: { checklist: clone(forms.checklist), update: clone(forms.update) },
                dirty: {}, reports: forms.update_reports || 0 };
            draw();
        }
        load(null, null, false);

        return {
            load: load,
            open: function (k) { if (st.open !== k) open(k); },
            value: function () {
                if (st.mode === 'edit' && st.touched) { keepDraft(); st.touched = false; st.mode = 'fill'; draw(); }
                var out = {};
                Object.keys(st.dirty).forEach(function (k) {
                    var title = st.forms[k].title, sfx = KINDS[k].suffix;
                    if ((!title || title === 'ATE' + sfx) && getTitle()) title = (getTitle() + sfx).slice(0, 255);
                    out[k] = { title: title, questions: st.forms[k].questions };
                });
                return Object.keys(out).length ? out : null;
            }
        };
    }
    return { mount: mount };
})();
</script>
