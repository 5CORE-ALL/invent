{{--
  Next Gen drawers for /amazon-ads/categories.
  Every id, input, button and handler stays, so Save and Upload still work.
--}}
@if(($adsCatDrawerPart ?? '') === 'css')
<style>
        @include('partials.amazon-rule-drawers', ['amzDrawerPart' => 'css'])

        .ngx-t-cat { --a: #1d4ed8; --b: #38bdf8; }
        .ngx-t-bulk { --a: #0f766e; --b: #14b8a6; }

        #adsCategoryAddBtn.amz-ng-btn, #adsCategoryBulkBtn.amz-ng-btn {
            display: inline-flex; color: #fff !important; border: 0 !important;
            background: linear-gradient(120deg, var(--a), var(--b)) !important;
        }
        #adsCategoryAddBtn.amz-ng-btn { width: 31px; padding: 0; justify-content: center; }
        #adsCategoryAddBtn.amz-ng-btn > i, #adsCategoryBulkBtn.amz-ng-btn > i { margin: 0 !important; }
        #adsCategoryBulkBtn.amz-ng-btn { padding: 0 12px 0 5px; }

        .ngx.amz-ng > .modal-dialog {
            position: absolute !important; top: 0 !important; right: 0 !important; bottom: 0 !important;
            width: min(var(--w, 520px), 100vw) !important; max-width: 100vw !important;
            height: 100% !important; max-height: none !important; min-height: 0 !important; margin: 0 !important;
        }
        .ngx.amz-ng > .modal-dialog > .modal-content {
            height: 100% !important; max-height: none !important; border: 0 !important;
            border-radius: 22px 0 0 22px !important;
        }
        .ngx.amz-ng .ng-title { color: #fff !important; font-size: 18px !important; }
        .ngx.amz-ng .modal-body { background: none !important; }
        .ngx.amz-ng .ng-card { border: 1.5px solid var(--line) !important; border-radius: 14px !important; background: #fff !important; }
        .ngx.amz-ng .form-label { font-size: 12.5px; font-weight: 800; color: var(--ink); }
        .ngx.amz-ng .ng-help-pop { font-size: 12px; line-height: 1.55; color: var(--mute); }
        #adsCategoryModal.amz-ng, #adsCategoryBulkModal.amz-ng { --w: min(520px, 100vw); }
        #adsCategoryBulkModal.amz-ng .ng-card a.ng-add {
            display: inline-flex; align-items: center; margin-bottom: 10px; text-decoration: none;
        }
        #adsCategoryBulkModal.amz-ng .ng-card .form-label { display: block; }
        @media (max-width: 700px) {
            .ngx.amz-ng > .modal-dialog > .modal-content { border-radius: 0 !important; }
        }
</style>
@endif

@if(($adsCatDrawerPart ?? '') === 'script')
<script>
    (function () {
        if (window.__adsCatDrawers) return;
        window.__adsCatDrawers = true;
        const byId = function (id) { return id ? document.getElementById(id) : null; };
        function el(tag, cls, html) {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (html) e.innerHTML = html;
            return e;
        }
        function pill(id, theme) {
            const b = byId(id);
            if (!b) return;
            b.classList.remove('btn-primary', 'btn-outline-primary', 'btn-outline-secondary');
            b.classList.add('amz-ng-btn', 'ngx-t-' + theme);
        }
        function closeBtn(c) { if (!c) return null; c.className = 'ng-close'; c.innerHTML = '<i class="fas fa-times"></i>'; return c; }

        function frame(modalId, theme, icon, subText) {
            const m = byId(modalId);
            if (!m || m.classList.contains('amz-ng')) return null;
            const old = m.querySelector('.modal-header');
            const h = old && old.querySelector('.modal-title');
            const close = old && old.querySelector('.btn-close');
            if (!h || !close) return null;
            m.classList.add('amz-ng', 'ngx', 'ngx-t-' + theme);
            const dialog = m.querySelector('.modal-dialog');
            if (dialog) dialog.className = 'modal-dialog';
            const d = { m: m, content: m.querySelector('.modal-content'), body: m.querySelector('.modal-body'), foot: m.querySelector('.modal-footer') };
            if (d.body) d.body.className = 'modal-body';
            const head = el('div', 'ng-head', '<span class="ng-logo"><i class="fas ' + icon + '"></i></span><div class="ng-titles"></div>');
            old.before(head);
            h.className = 'ng-title';
            head.lastChild.appendChild(h);
            if (subText) {
                const s = el('div', 'ng-sub');
                s.textContent = subText;
                head.lastChild.appendChild(s);
            }
            head.appendChild(closeBtn(close));
            old.remove();
            if (d.foot) {
                d.foot.className = 'modal-footer';
                d.status = el('div', 'ng-status');
                d.foot.prepend(d.status);
                const cancel = d.foot.querySelector('[data-bs-dismiss]');
                if (cancel) cancel.className = 'ng-btn ng-btn-ghost';
            }
            d.m.addEventListener('hidden.bs.modal', function () {
                const help = d.m.querySelector('details.ng-help');
                if (help) help.open = false;
            });
            return d;
        }
        function help(d, node) {
            if (!d || !node || !d.foot) return;
            const box = el('details', 'ng-help', '<summary>How it works</summary><div class="ng-help-pop"></div>');
            box.lastChild.appendChild(node);
            d.foot.prepend(box);
            d.m.addEventListener('click', function (e) { if (box.open && !box.contains(e.target)) box.open = false; });
        }
        function run() {
            pill('adsCategoryAddBtn', 'cat');
            pill('adsCategoryBulkBtn', 'bulk');

            const add = frame('adsCategoryModal', 'cat', 'fa-plus', 'Name used on Amazon Ads campaigns');
            if (add) {
                const card = el('div', 'ng-card');
                const label = add.body.querySelector('label');
                const input = byId('adsCategoryInput');
                const err = byId('adsCategoryError');
                if (label) card.appendChild(label);
                if (input) card.appendChild(input);
                if (err) add.status.appendChild(err);
                add.body.appendChild(card);
                const save = byId('adsCategorySaveBtn');
                if (save) save.className = 'ng-btn ng-btn-main';
            }

            const bulk = frame('adsCategoryBulkModal', 'bulk', 'fa-file-import', 'Add many category names from a CSV');
            if (bulk) {
                help(bulk, bulk.body.querySelector(':scope > p.small.text-muted'));
                const card = el('div', 'ng-card');
                const link = bulk.body.querySelector('a');
                const label = bulk.body.querySelector('label');
                const file = byId('adsCategoryFile');
                const msg = byId('adsCategoryBulkMsg');
                if (link) {
                    link.className = 'ng-add';
                    card.appendChild(link);
                }
                if (label) card.appendChild(label);
                if (file) card.appendChild(file);
                if (msg) bulk.status.appendChild(msg);
                bulk.body.appendChild(card);
                const upload = byId('adsCategoryUploadBtn');
                if (upload) upload.className = 'ng-btn ng-btn-main';
            }
        }

        const later = function () { setTimeout(run, 0); };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', later); else later();
    })();
</script>
@endif
