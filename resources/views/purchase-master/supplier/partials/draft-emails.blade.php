{{--
    Draft emails (saved subject + message templates, send / copy / attach form) — shared by the
    Suppliers page and the MFRG In Progress page.
    Vars:   $triggerId  id of the button that opens the modal (default: supplier-drafts-btn)
    Needs:  window.SupplierSelection.ids() -> ids of the suppliers currently ticked on the page.
--}}
<style>
        /* Draft emails: borderless View / Send / Copy + Edit / Delete icons */
        .sdm-actions { display: flex; align-items: flex-start; gap: 2px; flex: 0 0 auto; }
        .sdm-act { display: inline-flex; flex-direction: column; align-items: center; gap: 1px; min-width: 52px; padding: 4px 8px; border: 0 !important; outline: 0; background: transparent; border-radius: 8px; font-size: .74rem; font-weight: 600; line-height: 1.2; cursor: pointer; box-shadow: none !important; }
        .sdm-act i { font-size: 1.15rem; line-height: 1; }
        .sdm-act:hover { background: rgba(100, 116, 139, .12); }
        .sdm-act:disabled { opacity: .6; cursor: default; }
        .sdm-act-view { color: #3bafda; } .sdm-act-view.is-on { background: rgba(59, 175, 218, .16); }
        .sdm-act-send { color: #4a81d4; } .sdm-act-send.is-on { background: rgba(74, 129, 212, .16); }
        .sdm-act-copy { color: #6c757d; }
        .sdm-ico { border: 0 !important; outline: 0; background: transparent; padding: 4px 5px; border-radius: 6px; font-size: 1rem; line-height: 1; cursor: pointer; box-shadow: none !important; }
        .sdm-ico:hover { background: rgba(100, 116, 139, .12); }
        .sdm-ico-edit { color: #1abc9c; } .sdm-ico-del { color: #e74c3c; }
        #sdmProgress .progress { height: 10px; background: #dbeafe; }
        #sdmProgress .progress-bar { background: #3b82f6; transition: width .25s ease; }
        #sdmProgress.is-done .progress-bar { background: #22c55e; }
        #sdmProgress.is-fail .progress-bar { background: #ef4444; }
</style>

{{-- Draft emails: saved subject + message templates for emailing suppliers --}}
<div class="modal fade" id="supplierDraftsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="mdi mdi-email-open-outline me-1"></i>Draft emails</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger py-2 d-none" id="sdmError"></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <label class="small fw-semibold mb-0 d-none" for="sdmSupplier">Fill in for:</label>
                    <select id="sdmSupplier" class="form-select form-select-sm d-none" style="max-width: 260px;">
                        <option value="">— Select a supplier —</option>
                    </select>
                    <label class="small fw-semibold mb-0 ms-2" for="sdmSender"><i class="mdi mdi-email-fast-outline"></i> Send from:</label>
                    <select id="sdmSender" class="form-select form-select-sm" style="max-width: 280px;"></select>
                    <button type="button" class="btn btn-primary btn-sm ms-auto" id="sdmAddToggle"><i class="mdi mdi-plus"></i> Add</button>
                </div>
                <div class="small text-muted mb-2" id="sdmHelp">
                    Tick a supplier in the table to fill in the placeholders, then press <b>Send</b> to email it straight from the system (no mail app opens) or <b>Copy</b> to copy it.
                    On any draft use <b>Attach form</b> to add a one-time form link the supplier can fill in only once (answers appear under <b>Form responses</b>).
                </div>
                <div class="alert alert-success py-2 mb-2 d-none" id="sdmBulk">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <i class="mdi mdi-email-multiple-outline fs-5"></i>
                        <div class="flex-grow-1">
                            <b id="sdmBulkCount">0</b> suppliers are selected in the table. <b>Send</b> emails the chosen draft to
                            <u>each of them separately</u> (one personal email per supplier; <code>{supplier}</code> and <code>{company}</code> are filled in for each).
                        </div>
                    </div>
                </div>
                <div class="d-none mb-2" id="sdmProgress" role="status" aria-live="polite">
                    <div class="d-flex justify-content-between small fw-semibold mb-1">
                        <span id="sdmProgressLabel">Sending</span>
                        <span id="sdmProgressPct">0%</span>
                    </div>
                    <div class="progress">
                        <div class="progress-bar" id="sdmProgressBar" style="width:0%"></div>
                    </div>
                </div>
                <div class="d-none mb-2" id="sdmResult"></div>
                <div class="border rounded p-2 bg-light mb-2 d-none" id="sdmForm">
                    <input type="hidden" id="sdmId">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Subject name *</label>
                        <input type="text" id="sdmSubject" class="form-control form-control-sm" maxlength="255" placeholder="Email subject">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold mb-0">Email *</label>
                        <textarea id="sdmBody" class="form-control form-control-sm" rows="9" maxlength="10000" placeholder="Email message"></textarea>
                    </div>
                    <div class="small text-muted mb-2">Placeholders: <span id="sdmPlaceholders"></span></div>
                    <div class="d-flex gap-1">
                        <button type="button" class="btn btn-sm btn-success" id="sdmSave">Save</button>
                        <button type="button" class="btn btn-sm btn-light" id="sdmCancel">Cancel</button>
                    </div>
                </div>
                <div id="sdmList" class="list-group"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

{{-- Draft emails (saved subject + message templates for suppliers) --}}
    <script>
    (function () {
        const urls = {
            list: @json(route('supplier.drafts')),
            save: @json(route('supplier.drafts.save')),
            del: @json(route('supplier.drafts.delete')),
            send: @json(route('supplier.drafts.send')),
            link: @json(route('supplier.forms.link')),
            attach: @json(route('supplier.drafts.form')),
            suppliers: @json(route('supplier.list.json')),
        };
        const csrf = @json(csrf_token());
        const senderName = @json(trim((string) (auth()->user()->name ?? '')) ?: '5Core Purchase');

        const modalEl = document.getElementById('supplierDraftsModal');
        const errEl = document.getElementById('sdmError');
        const listEl = document.getElementById('sdmList');
        const formEl = document.getElementById('sdmForm');
        const supplierSel = document.getElementById('sdmSupplier');
        let rows = [];
        const expanded = new Set(); // ids of drafts whose full text is shown
        let suppliers = [];
        let suppliersLoaded = false;
        let senders = [];
        let defaultSender = '';
        const bulkEl = document.getElementById('sdmBulk');
        const resultEl = document.getElementById('sdmResult');
        const progressEl = document.getElementById('sdmProgress');
        const sendProgress = { done: 0, total: 0, failed: 0, visual: 0 };
        let sendProgressTimer = null;
        function paintSendProgress() {
            const real = sendProgress.total ? Math.min(100, Math.round((sendProgress.done / sendProgress.total) * 100)) : 0;
            const pct = Math.max(real, sendProgress.visual);
            const finished = sendProgress.total > 0 && sendProgress.done >= sendProgress.total;
            progressEl.classList.remove('d-none', 'is-done', 'is-fail');
            if (sendProgress.failed) progressEl.classList.add('is-fail');
            else if (finished) progressEl.classList.add('is-done');
            document.getElementById('sdmProgressLabel').textContent = finished
                ? ('Sent ' + sendProgress.done + ' / ' + sendProgress.total)
                : ('Sending ' + sendProgress.done + ' / ' + sendProgress.total);
            document.getElementById('sdmProgressPct').textContent = pct + '%';
            document.getElementById('sdmProgressBar').style.width = pct + '%';
        }
        function setSendProgress(done, total, failed) {
            sendProgress.done = done;
            sendProgress.total = total;
            sendProgress.failed = failed;
            const real = total ? Math.min(100, Math.round((done / total) * 100)) : 0;
            sendProgress.visual = real;
            paintSendProgress();
        }
        function beginSendProgress(total) {
            clearInterval(sendProgressTimer);
            sendProgress.done = 0;
            sendProgress.total = total;
            sendProgress.failed = 0;
            sendProgress.visual = 0;
            paintSendProgress();
            // The request itself has no byte progress, so the bar inches forward while each batch is in flight.
            sendProgressTimer = setInterval(function () {
                if (sendProgress.total > 0 && sendProgress.done >= sendProgress.total) return;
                const real = sendProgress.total ? Math.round((sendProgress.done / sendProgress.total) * 100) : 0;
                const cap = Math.min(90, real + 18);
                if (sendProgress.visual < cap) {
                    sendProgress.visual = Math.min(cap, sendProgress.visual + 3);
                    paintSendProgress();
                }
            }, 400);
        }
        function endSendProgress() {
            clearInterval(sendProgressTimer);
            sendProgressTimer = null;
        }
        const senderSel = document.getElementById('sdmSender');
        const attachByDraft = new Map(); // draft id -> form key attached to that draft (saved on the server)
        const attachFlash = new Map();   // draft id -> 'saved' | 'saving' | 'error' (small status next to the dropdown)
        let formsList = [];
        const attachKey = d => attachByDraft.get(d.id) || '';
        const formTitle = k => { const f = formsList.find(x => x.key === k); return f ? f.title + ' · ' + f.zh : ''; };
        const LINK_PREVIEW = '🔗 [personal form link]';
        const editing = new Map(); // draft id -> { subject, body } while it is being edited inline

        // Supplier a single-recipient action (Email / Copy) is for: the one ticked row, else "Fill in for"
        function targetSupplierId() {
            const ids = selectedIds();
            if (ids.length === 1) return ids[0];
            const s = currentSupplier();
            return s ? Number(s.id) : 0;
        }
        const FORM_INTRO = '\n\nPlease fill in this form (it can be submitted only once):\n';
        // Subject + body with placeholders filled in; creates the supplier's personal form link when a form is attached.
        async function compose(d, supplierObj) {
            const subject = fill(d.subject, supplierObj);
            let body = fill(d.body, supplierObj);
            const formKey = attachKey(d);
            if (!formKey) return { subject: subject, body: body.replace(/\{form_link\}/g, '') };
            // personal link for this supplier; with nobody picked a general one-time link is made
            const sid = supplierObj ? Number(supplierObj.id) : targetSupplierId();
            const j = await api(urls.link, 'POST', { supplier_id: sid || null, form_key: formKey });
            body = /\{form_link\}/.test(body) ? body.replace(/\{form_link\}/g, j.url) : body.replace(/\s+$/, '') + FORM_INTRO + j.url;
            return { subject: subject, body: body };
        }

        // Suppliers ticked in the main table (checkbox column)
        function selectedIds() {
            return (window.SupplierSelection ? window.SupplierSelection.ids() : []).map(Number).filter(Boolean);
        }
        function isBulk() { return selectedIds().length >= 2; }
        function refreshBulk() {
            const n = selectedIds().length;
            const bulk = n >= 2;
            bulkEl.classList.toggle('d-none', !bulk);
            document.getElementById('sdmBulkCount').textContent = n;
            document.getElementById('sdmHelp').classList.toggle('d-none', bulk);
            supplierSel.disabled = bulk;
            if (bulk) supplierSel.value = '';
        }

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        function showErr(msg) {
            errEl.textContent = msg || '';
            errEl.classList.toggle('d-none', !msg);
        }
        async function api(url, method, body) {
            const opts = { method: method || 'GET', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf } };
            if (body !== undefined) {
                opts.headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify(body);
            }
            const res = await fetch(url, opts);
            const json = await res.json().catch(() => ({}));
            if (!res.ok || json.success === false) {
                let msg = json.message || 'Request failed.';
                if (json.errors) msg = Object.values(json.errors).flat().join(' ');
                throw new Error(msg);
            }
            return json;
        }

        // Replace {placeholders} using the supplier chosen in the dropdown (left as-is when none is chosen).
        function currentSupplier() {
            return suppliers.find(s => String(s.id) === supplierSel.value) || null;
        }
        function fill(text, supplierOverride) {
            const s = supplierOverride || currentSupplier();
            const map = {
                supplier: s ? (s.name || '') : null,
                company: s ? (s.company || s.name || '') : null,
                email: s ? (s.email || '') : null,
                sender: senderName,
            };
            return String(text || '').replace(/\{(supplier|company|email|sender)\}/g, function (m, k) {
                return map[k] === null || map[k] === undefined ? m : map[k];
            });
        }

        function render() {
            if (!rows.length) {
                listEl.innerHTML = '<div class="list-group-item text-muted">No drafts yet.</div>';
                return;
            }
            const bulk = isBulk();
            listEl.innerHTML = rows.map(function (d) {
                const open = expanded.has(d.id);
                const fk = attachKey(d);
                const previewBody = (function () {
                    let b = fill(d.body);
                    if (!fk) return b;
                    return /\{form_link\}/.test(b) ? b.replace(/\{form_link\}/g, LINK_PREVIEW) : b.replace(/\s+$/, '') + FORM_INTRO + LINK_PREVIEW;
                })();
                const attachRow =
                    '<div class="d-flex flex-wrap align-items-center gap-2 mt-2 sdm-attach-row">' +
                        '<span class="small fw-semibold text-nowrap"><i class="mdi mdi-paperclip"></i> Attach form:</span>' +
                        '<select class="form-select form-select-sm sdm-attach" data-id="' + d.id + '" style="max-width:300px" title="The supplier gets a personal link and can fill the form only once">' +
                            '<option value="">— No form —</option>' +
                            formsList.map(f => '<option value="' + esc(f.key) + '"' + (f.key === fk ? ' selected' : '') + '>' + esc(f.title) + ' · ' + esc(f.zh) + '</option>').join('') +
                        '</select>' +
                        (attachFlash.get(d.id) === 'saving' ? '<span class="small text-muted"><span class="spinner-border spinner-border-sm"></span> Saving…</span>'
                            : attachFlash.get(d.id) === 'saved' ? '<span class="badge bg-success"><i class="mdi mdi-check"></i> Saved</span>'
                            : attachFlash.get(d.id) === 'error' ? '<span class="badge bg-danger">Not saved</span>'
                            : '') +
                        (fk ? '<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="mdi mdi-link-variant"></i> one-time link will be added</span>' : '') +
                    '</div>';
                return '<div class="list-group-item" data-id="' + d.id + '">' +
                    '<div class="d-flex align-items-start gap-2">' +
                    '<div class="flex-grow-1" style="min-width:0">' +
                    '<div class="fw-semibold">' + esc(fill(d.subject)) + (d.builtin ? ' <span class="badge bg-secondary">Default</span>' : '') + '</div>' +
                    (open && editing.has(d.id)
                        ? '<div class="mt-1">' +
                            '<input type="text" class="form-control form-control-sm mb-1 sdm-ed-subject" data-id="' + d.id + '" maxlength="255" placeholder="Subject" value="' + esc(editing.get(d.id).subject) + '">' +
                            '<textarea class="form-control form-control-sm sdm-ed-body" data-id="' + d.id + '" rows="10" maxlength="10000" placeholder="Email message">' + esc(editing.get(d.id).body) + '</textarea>' +
                            '<div class="small text-muted mt-1">' + (d.builtin ? '<b>Save</b> replaces this default with your own editable version. ' : '') +
                                'Placeholders: <code>{supplier}</code> <code>{company}</code> <code>{email}</code> <code>{sender}</code> <code>{form_link}</code></div>' +
                            '<div class="d-flex gap-1 mt-1">' +
                                '<button type="button" class="btn btn-sm btn-success sdm-save-inline" data-id="' + d.id + '"><i class="mdi mdi-content-save-outline"></i> Save</button>' +
                                '<button type="button" class="btn btn-sm btn-light sdm-cancel-inline" data-id="' + d.id + '">Cancel</button>' +
                            '</div></div>'
                        : open
                        ? '<div class="small border rounded bg-light p-2 mt-1" style="white-space:pre-wrap;">' + esc(previewBody) + '</div>' +
                            '<div class="mt-1"><button type="button" class="btn btn-sm btn-outline-secondary sdm-edit-inline" data-id="' + d.id + '"><i class="mdi mdi-pencil"></i> Edit</button></div>'
                        : '<div class="small text-muted" style="white-space:pre-wrap;max-height:4.5em;overflow:hidden;">' + esc(previewBody) + '</div>') +
                    attachRow +
                    '</div>' +
                    '<div class="sdm-actions">' +
                    '<button type="button" class="sdm-act sdm-act-view' + (open ? ' is-on' : '') + ' sdm-view" data-id="' + d.id + '" title="' + (open ? 'Hide full draft' : 'View full draft') + '">' +
                        '<i class="mdi ' + (open ? 'mdi-eye-off-outline' : 'mdi-eye-outline') + '"></i><span>View</span></button>' +
                    (bulk
                        ? '<button type="button" class="sdm-act sdm-act-send is-on sdm-mail" data-id="' + d.id + '" title="Send a separate email to each of the ' + selectedIds().length + ' selected suppliers"><i class="mdi mdi-send"></i><span>Send to ' + selectedIds().length + '</span></button>'
                        : '<button type="button" class="sdm-act sdm-act-send sdm-mail" data-id="' + d.id + '" title="Send this email to the supplier"><i class="mdi mdi-send"></i><span>Send</span></button>') +
                    '<button type="button" class="sdm-act sdm-act-copy sdm-copy" data-id="' + d.id + '" title="Copy subject and message"><i class="mdi mdi-content-copy"></i><span>Copy</span></button>' +
                    '<button type="button" class="sdm-ico sdm-ico-edit sdm-edit" data-id="' + d.id + '" title="' + (d.builtin ? 'Edit (saves your own version in place of this default)' : 'Edit') + '"><i class="mdi mdi-pencil"></i></button>' +
                    '<button type="button" class="sdm-ico sdm-ico-del sdm-del" data-id="' + d.id + '" title="' + (d.builtin ? 'Delete (removes this default from this page)' : 'Delete') + '"><i class="mdi mdi-delete"></i></button>' +
                    '</div>' +
                    '</div></div>';
            }).join('');
        }
        function apply(j) {
            rows = j.drafts || [];
            // the attached form of every draft is stored on the server
            attachByDraft.clear();
            rows.forEach(function (d) { if (d.form_key) attachByDraft.set(d.id, d.form_key); });
            if (j.senders) {
                senders = j.senders;
                defaultSender = j.default_sender || '';
                const keep = senderSel.value;
                senderSel.innerHTML = senders.map(x => '<option value="' + esc(x.key) + '">' + esc(x.email) + '</option>').join('');
                senderSel.value = keep && senders.some(x => x.key === keep) ? keep : (defaultSender || (senders[0] ? senders[0].key : ''));
            }
            if (j.forms) {
                formsList = j.forms;
            }
            if (j.placeholders) document.getElementById('sdmPlaceholders').innerHTML = j.placeholders.map(p => '<code>{' + p + '}</code>').join(' ');
            render();
        }
        let replaceDefaultId = null;   // when editing a built-in default: its id (it is replaced by the saved copy)
        let replaceFormKey = null;
        function openForm(d) {
            replaceDefaultId = d && d.builtin ? d.id : null;
            replaceFormKey = d && d.builtin ? (attachKey(d) || null) : null;
            document.getElementById('sdmId').value = d && !d.builtin ? d.id : '';
            document.getElementById('sdmSubject').value = d ? d.subject : '';
            document.getElementById('sdmBody').value = d ? d.body : '';
            formEl.classList.remove('d-none');
            document.getElementById('sdmSubject').focus();
        }
        async function loadSuppliers() {
            if (suppliersLoaded) return;
            try {
                const j = await api(urls.suppliers);
                suppliers = j.suppliers || [];
                suppliersLoaded = true;
                supplierSel.innerHTML = '<option value="">— Select a supplier —</option>' +
                    suppliers.map(s => '<option value="' + s.id + '">' + esc(s.name) + '</option>').join('');
            } catch (err) { /* placeholders just stay unfilled */ }
        }
        async function open() {
            showErr('');
            resultEl.classList.add('d-none');
            endSendProgress();
            progressEl.classList.add('d-none');
            refreshBulk();
            formEl.classList.add('d-none');
            listEl.innerHTML = '<div class="list-group-item text-muted">Loading…</div>';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            loadSuppliers().then(function () {
                const ids = selectedIds();
                if (ids.length === 1 && Array.from(supplierSel.options).some(o => o.value === String(ids[0]))) {
                    supplierSel.value = String(ids[0]);
                    render();
                }
            });
            try { apply(await api(urls.list)); } catch (err) { showErr(err.message); listEl.innerHTML = ''; }
        }

        const triggerBtn = document.getElementById(@json($triggerId ?? 'supplier-drafts-btn'));
        if (triggerBtn) triggerBtn.addEventListener('click', open);
        supplierSel.addEventListener('change', render);
        document.getElementById('sdmAddToggle').addEventListener('click', function () { openForm(null); });
        document.getElementById('sdmCancel').addEventListener('click', function () { formEl.classList.add('d-none'); });
        document.getElementById('sdmSave').addEventListener('click', async function () {
            showErr('');
            const subject = document.getElementById('sdmSubject').value.trim();
            const body = document.getElementById('sdmBody').value;
            if (!subject || !body.trim()) { showErr('Enter the subject name and the email.'); return; }
            try {
                apply(await api(urls.save, 'POST', { id: document.getElementById('sdmId').value || null, subject: subject, body: body, replace_default: replaceDefaultId, form_key: replaceFormKey }));
                replaceDefaultId = null; replaceFormKey = null;
                formEl.classList.add('d-none');
            } catch (err) { showErr(err.message); }
        });
        listEl.addEventListener('input', function (e) {
            const sub = e.target.closest('.sdm-ed-subject');
            const body = e.target.closest('.sdm-ed-body');
            const el = sub || body;
            if (!el) return;
            const ed = editing.get(Number(el.dataset.id));
            if (ed) ed[sub ? 'subject' : 'body'] = el.value;
        });
        listEl.addEventListener('change', function (e) {
            const sel = e.target.closest('.sdm-attach');
            if (!sel) return;
            const id = Number(sel.dataset.id);
            if (sel.value) attachByDraft.set(id, sel.value); else attachByDraft.delete(id);
            attachFlash.set(id, 'saving');
            render();
            showErr('');
            // save the choice so it is still attached next time
            api(urls.attach, 'POST', { draft_id: id, form_key: sel.value || null }).then(function () {
                attachFlash.set(id, 'saved');
            }).catch(function (err) {
                attachFlash.set(id, 'error');
                showErr(err.message);
            }).then(function () {
                render();
                setTimeout(function () { attachFlash.delete(id); render(); }, 2200);
            });
        });
        listEl.addEventListener('click', async function (e) {
            const find = btn => rows.find(d => d.id === Number(btn.dataset.id));
            const edit = e.target.closest('.sdm-edit');
            if (edit) { openForm(find(edit)); return; }
            const editInline = e.target.closest('.sdm-edit-inline');
            if (editInline) {
                const d = find(editInline);
                editing.set(d.id, { subject: d.subject, body: d.body });
                render();
                return;
            }
            const cancelInline = e.target.closest('.sdm-cancel-inline');
            if (cancelInline) { editing.delete(Number(cancelInline.dataset.id)); render(); return; }
            const saveInline = e.target.closest('.sdm-save-inline');
            if (saveInline) {
                const id = Number(saveInline.dataset.id);
                const d = rows.find(x => x.id === id);
                const ed = editing.get(id);
                const subject = (ed.subject || '').trim();
                if (!subject || !(ed.body || '').trim()) { showErr('Enter the subject name and the email.'); return; }
                showErr('');
                saveInline.disabled = true;
                try {
                    // defaults are read-only, so saving one stores a new editable draft
                    apply(await api(urls.save, 'POST', { id: d.builtin ? null : id, subject: subject, body: ed.body, form_key: attachKey(d) || null, replace_default: d.builtin ? id : null }));
                    editing.delete(id);
                    expanded.delete(id);
                    render();
                } catch (err) { showErr(err.message); saveInline.disabled = false; }
                return;
            }
            const view = e.target.closest('.sdm-view');
            if (view) {
                const id = Number(view.dataset.id);
                if (expanded.has(id)) expanded.delete(id); else expanded.add(id);
                render();
                return;
            }
            const mail = e.target.closest('.sdm-mail');
            if (mail) {
                const d = find(mail);
                const bulk = isBulk();
                const ids = bulk ? selectedIds() : [targetSupplierId()].filter(Boolean);
                if (!ids.length) { showErr('Tick a supplier in the table first.'); return; }
                const from = senderSel.options[senderSel.selectedIndex] ? senderSel.options[senderSel.selectedIndex].textContent : '';
                const formName = attachKey(d) ? formTitle(attachKey(d)) : '';
                const who = bulk ? ids.length + ' separate emails (one per selected supplier)'
                    : 'an email to ' + ((suppliers.find(x => Number(x.id) === ids[0]) || {}).name || 'the supplier');
                if (!confirm('Send "' + d.subject.replace(/\{[a-z_]+\}/g, '…') + '" as ' + who +
                    (from ? ' from ' + from : '') + (formName ? '\nwith a personal one-time form link: ' + formName : '') + '?')) return;
                showErr('');
                resultEl.classList.add('d-none');
                const orig = mail.innerHTML;
                mail.disabled = true;
                beginSendProgress(ids.length);
                try {
                    // No limit on how many suppliers: they are sent in batches of 25 (no timeouts), with the bar moving after each batch.
                    const j = { sent: 0, failed: 0, results: [], from: '' };
                    const BATCH = 25;
                    for (let i = 0; i < ids.length; i += BATCH) {
                        const part = await api(urls.send, 'POST', { draft_id: d.id, supplier_ids: ids.slice(i, i + BATCH), sender: senderSel.value, form_key: attachKey(d) || null });
                        j.sent += part.sent || 0;
                        j.failed += part.failed || 0;
                        j.results = j.results.concat(part.results || []);
                        j.from = part.from || j.from;
                        setSendProgress(Math.min(i + BATCH, ids.length), ids.length, j.failed);
                    }
                    const lines = (j.results || []).map(r =>
                        '<li class="' + (r.ok ? 'text-success' : 'text-danger') + '"><i class="mdi ' + (r.ok ? 'mdi-check-circle' : 'mdi-alert-circle') + '"></i> <b>' + esc(r.supplier) + '</b>' +
                        (r.email ? ' — ' + esc(r.email) : '') + (r.ok ? '' : ' — ' + esc(r.message || 'failed')) + '</li>').join('');
                    resultEl.className = 'alert ' + (j.failed ? 'alert-warning' : 'alert-success') + ' py-2 mb-2';
                    resultEl.innerHTML = '<div class="fw-semibold mb-1">Sent ' + j.sent + ' email' + (j.sent === 1 ? '' : 's') + (j.failed ? ', ' + j.failed + ' failed' : '') +
                        ' (from ' + esc(j.from) + ')</div><ul class="list-unstyled mb-0 small">' + lines + '</ul>';
                    resultEl.scrollIntoView({ block: 'nearest' });
                } catch (err) { showErr(err.message); }
                finally {
                    mail.disabled = false;
                    mail.innerHTML = orig;
                    endSendProgress();
                    if (sendProgress.total > 0) paintSendProgress();
                }
                return;
            }
            const copy = e.target.closest('.sdm-copy');
            if (copy) {
                const d = find(copy);
                try {
                    let text;
                    if (isBulk() && attachKey(d)) {
                        // several suppliers ticked: one block per supplier, each with its own form link
                        const blocks = [];
                        for (const id of selectedIds()) {
                            const sup = suppliers.find(x => Number(x.id) === id);
                            if (!sup) continue;
                            const c = await compose(d, sup);
                            blocks.push('===== ' + sup.name + (sup.email ? ' <' + sup.email + '>' : '') + ' =====\nSubject: ' + c.subject + '\n\n' + c.body);
                        }
                        text = blocks.join('\n\n\n');
                    } else {
                        const c = await compose(d);
                        text = 'Subject: ' + c.subject + '\n\n' + c.body;
                    }
                    await navigator.clipboard.writeText(text);
                    copy.innerHTML = '<i class="mdi mdi-check"></i> Copied';
                    setTimeout(render, 1200);
                } catch (err) { showErr(err.message || 'Could not copy to the clipboard.'); }
                return;
            }
            const del = e.target.closest('.sdm-del');
            if (!del) return;
            const delDraft = find(del);
            if (!confirm(delDraft && delDraft.builtin ? 'Remove this default draft from this page?' : 'Delete this draft email?')) return;
            showErr('');
            try { apply(await api(urls.del, 'POST', { id: Number(del.dataset.id) })); }
            catch (err) { showErr(err.message); }
        });
    })();
    </script>
