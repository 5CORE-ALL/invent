{{--
  Next Gen drawer for /pricing-by-channel.
  The edit modal id, SKU span, price inputs, Save and Push buttons stay, so those actions still work.
--}}
@if(($pbcDrawerPart ?? '') === 'css')
<style>
        @include('partials.amazon-rule-drawers', ['amzDrawerPart' => 'css'])

        .ngx-t-pbc { --a: #1d4ed8; --b: #38bdf8; }

        .ngx.amz-ng > .modal-dialog {
            position: absolute !important; top: 0 !important; right: 0 !important; bottom: 0 !important; left: auto !important;
            width: min(var(--w, 1080px), 100vw) !important; max-width: 100vw !important;
            height: 100% !important; max-height: none !important; min-height: 0 !important; margin: 0 !important;
        }
        .ngx.amz-ng > .modal-dialog > .modal-content {
            height: 100% !important; max-height: none !important; border: 0 !important;
            border-radius: 22px 0 0 22px !important;
        }
        .ngx.amz-ng .ng-title { color: #fff !important; font-size: 18px !important; }
        .ngx.amz-ng .ng-title .text-primary { color: #fff !important; }
        .ngx.amz-ng .modal-body { background: none !important; }
        .ngx.amz-ng .ng-help-pop { font-size: 12px; line-height: 1.55; color: var(--mute); }

        #pbc-edit-modal.amz-ng { --w: min(1080px, 100vw); }
        #pbc-edit-modal.amz-ng .modal-body { overflow: hidden !important; }
        #pbc-edit-modal.amz-ng .table-responsive {
            flex: 1 1 auto !important; min-height: 0; overflow: auto;
            border: 1.5px solid var(--line); border-radius: 14px; background: #fff;
        }
        #pbc-edit-modal.amz-ng .pbc-edit-table { margin: 0; }
        #pbc-edit-modal.amz-ng .pbc-edit-table thead th {
            position: sticky; top: 0; z-index: 1; background: #f8fafc;
        }
        #pbc-edit-modal.amz-ng .pbc-new-prc { width: 92px; max-width: 92px; margin: 0; }
        #pbc-edit-modal.amz-ng .pbc-save-one,
        #pbc-edit-modal.amz-ng .pbc-push-one {
            border: 0; border-radius: 999px; padding: 4px 12px; font-size: 12px; font-weight: 800;
        }
        #pbc-edit-modal.amz-ng .pbc-save-one { color: #fff; background: linear-gradient(120deg, var(--a), var(--b)); }
        #pbc-edit-modal.amz-ng .pbc-push-one { color: #be123c; background: #fff1f2; }
        #pbc-edit-modal.amz-ng .pbc-save-one:hover { filter: brightness(1.06); color: #fff; }
        #pbc-edit-modal.amz-ng .pbc-push-one:hover { background: #ffe4e6; color: #9f1239; }

        @media (max-width: 700px) {
            .ngx.amz-ng > .modal-dialog > .modal-content { border-radius: 0 !important; }
        }
</style>
@endif

@if(($pbcDrawerPart ?? '') === 'script')
<script>
    (function () {
        if (window.__pbcDrawers) return;
        window.__pbcDrawers = true;
        function el(tag, cls, html) {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (html) e.innerHTML = html;
            return e;
        }
        function run() {
            const m = document.getElementById('pbc-edit-modal');
            if (!m || m.classList.contains('amz-ng')) return;
            const old = m.querySelector('.modal-header');
            const h = old && old.querySelector('.modal-title');
            const close = old && old.querySelector('.btn-close');
            const body = m.querySelector('.modal-body');
            const foot = m.querySelector('.modal-footer');
            if (!h || !close || !body || !foot) return;

            m.classList.add('amz-ng', 'ngx', 'ngx-t-pbc');
            const dialog = m.querySelector('.modal-dialog');
            if (dialog) dialog.className = 'modal-dialog';

            const head = el('div', 'ng-head', '<span class="ng-logo"><i class="fas fa-tags"></i></span><div class="ng-titles"></div>');
            old.before(head);
            h.className = 'ng-title';
            head.lastChild.appendChild(h);
            const sub = el('div', 'ng-sub');
            sub.textContent = 'Suggested price on each channel';
            head.lastChild.appendChild(sub);
            close.className = 'ng-close';
            close.innerHTML = '<i class="fas fa-times"></i>';
            head.appendChild(close);
            old.remove();

            foot.className = 'modal-footer';
            const cancel = foot.querySelector('[data-bs-dismiss]');
            if (cancel) cancel.className = 'ng-btn ng-btn-ghost';

            const note = body.querySelector(':scope > .small.text-muted');
            if (note) {
                const box = el('details', 'ng-help', '<summary>How it works</summary><div class="ng-help-pop"></div>');
                box.lastChild.appendChild(note);
                foot.prepend(box);
                m.addEventListener('click', function (e) { if (box.open && !box.contains(e.target)) box.open = false; });
            }
            m.addEventListener('hidden.bs.modal', function () {
                const help = m.querySelector('details.ng-help');
                if (help) help.open = false;
            });
        }
        const later = function () { setTimeout(run, 0); };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', later); else later();
    })();
</script>
@endif
