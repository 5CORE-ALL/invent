{{--
  Next Gen drawers for /amazon-ads/fbm-targeting.
  Every id, input, button and handler stays, so edit, add, sync and push still work.
  Missing titles is already a right-side panel and is left as it is.
--}}
@if(($aftDrawerPart ?? '') === 'css')
<style>
        @include('partials.amazon-rule-drawers', ['amzDrawerPart' => 'css'])

        .ngx-t-tgt { --a: #1d4ed8; --b: #38bdf8; }
        .ngx-t-neg { --a: #0f766e; --b: #14b8a6; }
        .ngx-t-push { --a: #b45309; --b: #f59e0b; }
        .ngx-t-undo { --a: #be123c; --b: #fb7185; }
        .ngx-t-spec { --a: #047857; --b: #34d399; }
        .ngx-t-kwc { --a: #1d4ed8; --b: #6366f1; }

        .ngx.amz-ng > .modal-dialog {
            position: absolute !important; top: 0 !important; right: 0 !important; bottom: 0 !important; left: auto !important;
            width: min(var(--w, 760px), 100vw) !important; max-width: 100vw !important;
            height: 100% !important; max-height: none !important; min-height: 0 !important; margin: 0 !important;
        }
        .ngx.amz-ng > .modal-dialog > .modal-content {
            height: 100% !important; max-height: none !important; border: 0 !important;
            border-radius: 22px 0 0 22px !important;
        }
        .ngx.amz-ng .ng-title { color: #fff !important; font-size: 18px !important; }
        .ngx.amz-ng .ng-title .fw-normal { font-weight: 600; opacity: .92; }
        .ngx.amz-ng .modal-body { background: none !important; }
        .ngx.amz-ng .ng-card { border: 1.5px solid var(--line) !important; border-radius: 14px !important; background: #fff !important; }
        .ngx.amz-ng .ng-help-pop { font-size: 12px; line-height: 1.55; color: var(--mute); }
        .ngx.amz-ng .modal-footer .btn { margin: 0; }

        #aftTargetsModal.amz-ng { --w: min(920px, 100vw); }
        #aftTargetsModal.amz-ng.is-neg { --a: #0f766e; --b: #14b8a6; }
        #aftTargetsModal.amz-ng .modal-body {
            display: flex !important; flex-direction: column; min-height: 0; overflow: hidden !important;
        }
        #aftTargetsModal.amz-ng .modal-body > #aft-scroll { flex: 1 1 auto !important; min-height: 0; }
        #aftTargetsModal.amz-ng .aft-head { background: color-mix(in srgb, var(--a) 3%, #f8f8fb); }
        #aftTargetsModal.amz-ng #aft-push-campaign {
            flex: none; border: 0; border-radius: 999px; padding: 6px 14px; font-weight: 800;
            background: rgba(255,255,255,.2); color: #fff;
        }
        #aftTargetsModal.amz-ng #aft-push-campaign:hover { background: rgba(255,255,255,.32); color: #fff; }

        #pushKwModal.amz-ng { --w: min(1100px, 96vw); }
        #pushKwModal.amz-ng #pk-table-wrap { max-height: none !important; flex: 1 1 auto !important; min-height: 0; overflow-y: auto; }
        #pushKwModal.amz-ng .modal-body { overflow: hidden !important; }
        #undoPushModal.amz-ng { --w: min(820px, 100vw); }
        #specificModal.amz-ng { --w: min(760px, 100vw); }
        #specificModal.amz-ng #sk-list { max-height: none !important; flex: 1 1 auto !important; min-height: 0; overflow-y: auto; }
        #kwcModal.amz-ng { --w: min(820px, 100vw); }
        #kwcModal.amz-ng #kwc-current, #kwcModal.amz-ng #kwc-results { max-height: 28vh; }

        @media (max-width: 700px) {
            .ngx.amz-ng > .modal-dialog > .modal-content { border-radius: 0 !important; }
        }
</style>
@endif

@if(($aftDrawerPart ?? '') === 'script')
<script>
    (function () {
        if (window.__aftDrawers) return;
        window.__aftDrawers = true;
        const byId = function (id) { return id ? document.getElementById(id) : null; };
        function el(tag, cls, html) {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (html) e.innerHTML = html;
            return e;
        }
        function closeBtn(c) { if (!c) return null; c.className = 'ng-close'; c.innerHTML = '<i class="fas fa-times"></i>'; return c; }
        function main(id) { const b = byId(id); if (b) b.className = 'ng-btn ng-btn-main'; return b; }
        function ghost(id) { const b = byId(id); if (b) b.className = 'ng-btn ng-btn-ghost'; return b; }

        function footer(d) {
            if (!d.foot) {
                d.foot = el('div', 'modal-footer');
                d.content.appendChild(d.foot);
            }
            d.foot.className = 'modal-footer';
            d.status = el('div', 'ng-status');
            d.foot.prepend(d.status);
            let c = d.foot.querySelector('[data-bs-dismiss]');
            if (!c) {
                c = el('button', '', 'Close');
                c.type = 'button';
                c.setAttribute('data-bs-dismiss', 'modal');
                d.status.after(c);
            }
            c.className = 'ng-btn ng-btn-ghost';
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
            if (d.body) d.body.classList.add('modal-body');
            const head = el('div', 'ng-head', '<span class="ng-logo"><i class="fas ' + icon + '"></i></span><div class="ng-titles"></div>');
            old.before(head);
            h.className = 'ng-title';
            const iconInTitle = h.querySelector(':scope > i');
            if (iconInTitle) iconInTitle.remove();
            if (h.firstChild && h.firstChild.nodeType === 3) h.firstChild.textContent = h.firstChild.textContent.replace(/^\s+/, '');
            head.lastChild.appendChild(h);
            if (subText) {
                const s = el('div', 'ng-sub');
                s.textContent = subText;
                head.lastChild.appendChild(s);
            }
            const extra = old.querySelector('#aft-push-campaign');
            if (extra) head.appendChild(extra);
            head.appendChild(closeBtn(close));
            old.remove();
            footer(d);
            return d;
        }
        function run() {
            const targets = frame('aftTargetsModal', 'tgt', 'fa-bullseye', 'Keywords and negative keywords for this campaign');
            if (targets) {
                const msg = byId('aft-modal-msg');
                if (msg) targets.status.appendChild(msg);
            }

            const push = frame('pushKwModal', 'push', 'fa-upload', 'Add missing keywords on the ticked campaigns');
            if (push) {
                help(push, push.body.querySelector(':scope > p'));
                main('pk-confirm');
            }

            const undo = frame('undoPushModal', 'undo', 'fa-undo', 'Archive keywords created by one push');
            if (undo) help(undo, undo.body.querySelector(':scope > p'));

            const spec = frame('specificModal', 'spec', 'fa-key', 'Keywords kept on this campaign only');
            if (spec) {
                help(spec, spec.body.querySelector(':scope > p'));
                const msg = byId('sk-msg');
                if (msg) spec.status.appendChild(msg);
                main('sk-add');
            }

            const kwc = frame('kwcModal', 'kwc', 'fa-link', 'Campaigns that share keywords and negatives');
            if (kwc) {
                help(kwc, kwc.body.querySelector(':scope > p'));
                const msg = byId('kwc-msg');
                if (msg) kwc.status.appendChild(msg);
                ghost('kwc-sync');
                main('kwc-add');
                main('kwc-name-save');
            }
        }

        const later = function () { setTimeout(run, 0); };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', later); else later();
    })();
</script>
@endif
