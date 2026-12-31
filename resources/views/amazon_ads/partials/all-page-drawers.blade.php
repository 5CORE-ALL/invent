{{--
  Next Gen drawers for /amazon-ads/all only.
  Shared BGT and SBID partials stay unchanged so eBay KW Promoted keeps its own look.
  Every id, input, button and handler stays, so Save and Apply still work.
  The CPC history chart is left as the Active Channel chart.
--}}
@if(($amzAllDrawerPart ?? '') === 'css')
<style>
        @include('partials.amazon-rule-drawers', ['amzDrawerPart' => 'css'])

        .ngx-t-bgt { --a: #0f766e; --b: #14b8a6; }
        .ngx-t-cap { --a: #b45309; --b: #f59e0b; }
        .ngx-t-sbid { --a: #1d4ed8; --b: #38bdf8; }
        .ngx-t-hl { --a: #6d28d9; --b: #a855f7; }
        .ngx-t-pause { --a: #be123c; --b: #f43f5e; }
        .ngx-t-info { --a: #0e7490; --b: #06b6d4; }
        .ngx-t-task { --a: #4338ca; --b: #6366f1; }

        #amazonAdsBgtRulesBtn.amz-ng-btn, #amazonAdsBgtCapRulesBtn.amz-ng-btn,
        #amazonAdsSbidRuleBtn.amz-ng-btn, #amazonAdsSbgtHlRulesBtn.amz-ng-btn,
        #amazonAdsPrRuleBtn.amz-ng-btn, #amazonAdsU7PieOpenBtn.amz-ng-btn {
            display: inline-flex; color: #fff !important; border: 0 !important;
            background: linear-gradient(120deg, var(--a), var(--b)) !important;
        }
        #amazonAdsBgtRulesBtn.amz-ng-btn::before,
        #amazonAdsBgtCapRulesBtn.amz-ng-btn::before,
        #amazonAdsSbidRuleBtn.amz-ng-btn::before,
        #amazonAdsSbgtHlRulesBtn.amz-ng-btn::before,
        #amazonAdsPrRuleBtn.amz-ng-btn::before {
            display: inline-grid; place-items: center; width: 21px; height: 21px; border-radius: 50%;
            background: rgba(255,255,255,.22); font-family: "Font Awesome 6 Free"; font-weight: 900;
            font-size: 10.5px; color: #fff;
        }
        #amazonAdsBgtRulesBtn.amz-ng-btn::before { content: "\f201"; }
        #amazonAdsBgtCapRulesBtn.amz-ng-btn::before { content: "\f0d6"; }
        #amazonAdsSbidRuleBtn.amz-ng-btn::before { content: "\f155"; }
        #amazonAdsSbgtHlRulesBtn.amz-ng-btn::before { content: "\f005"; }
        #amazonAdsPrRuleBtn.amz-ng-btn::before { content: "\f04c"; }
        #amazonAdsU7PieOpenBtn.amz-ng-btn { width: 31px; padding: 0; justify-content: center; }
        #amazonAdsU7PieOpenBtn.amz-ng-btn > i { margin: 0 !important; }

        .ngx.amz-ng > .modal-dialog {
            position: absolute !important; top: 0 !important; right: 0 !important; bottom: 0 !important;
            width: min(var(--w, 640px), 100vw) !important; max-width: 100vw !important;
            height: 100% !important; max-height: none !important; min-height: 0 !important; margin: 0 !important;
        }
        .ngx.amz-ng > .modal-dialog > .modal-content {
            height: 100% !important; max-height: none !important; border: 0 !important;
            border-radius: 22px 0 0 22px !important;
        }
        .ngx.amz-ng .ng-title { color: #fff !important; font-size: 18px !important; }
        .ngx.amz-ng .ng-sub, .ngx.amz-ng .amz-bgt-sub, .ngx.amz-ng .amz-sbid-sub {
            color: #fff !important; font-size: 12px !important; font-weight: 500; opacity: .92;
            white-space: normal; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
            max-width: none;
        }
        .ngx.amz-ng .modal-body { background: none !important; }
        .ngx.amz-ng .ng-card { border: 1.5px solid var(--line) !important; border-radius: 14px !important; background: #fff !important; }
        .ngx.amz-ng .modal-footer .btn { margin: 0; }
        .ngx.amz-ng .ng-help-pop { font-size: 12px; line-height: 1.55; color: var(--mute); }
        .ngx.amz-ng .ng-help-pop .amz-sbid-sub,
        .ngx.amz-ng .ng-help-pop .amz-bgt-sub {
            color: var(--mute) !important; opacity: 1; display: block; -webkit-line-clamp: unset; overflow: visible;
        }

        #amazonAdsBgtRulesModal.amz-ng { --w: 98vw; }
        #amazonAdsBgtRulesModal.amz-ng.amz-bgt-mode-hl { --a: #6d28d9; --b: #a855f7; }
        #amazonAdsBgtRulesModal.amz-ng .modal-body { overflow: auto !important; padding: 12px !important; }
        #amazonAdsBgtRulesModal.amz-ng .amz-bgt-col {
            border: 1.5px solid var(--line) !important; border-radius: 14px !important; border-top: 3px solid var(--a) !important;
        }
        #amazonAdsBgtRulesModal.amz-ng .amz-bgt-add { border-radius: 999px; }
        #amazonAdsBgtRulesModal.amz-ng #amazonAdsBgtSaveApplyBtn { border-radius: 999px !important; padding: 7px 26px !important; }
        #amazonAdsBgtRulesModal.amz-ng .amz-auto-sync-btn { border-radius: 999px; }

        #amazonAdsSbidRuleModal.amz-ng { --w: min(1440px, 98vw); --h: clamp(26px, 3.4vh, 32px); }
        #amazonAdsSbidRuleModal.amz-ng .modal-body {
            display: flex !important; flex-direction: column; gap: var(--gap);
            overflow: hidden !important; padding: var(--gap) 18px !important;
        }
        #amazonAdsSbidRuleModal.amz-ng .modal-body > .amz-sbid-thresholds { flex: none; }
        #amazonAdsSbidRuleModal.amz-ng .modal-body > .amz-sbid-cols { flex: 1 1 auto !important; min-height: 0; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-thresholds {
            display: flex; align-items: center; flex-wrap: wrap; gap: 8px 12px;
            margin: 0; padding: var(--pad) 12px;
            border: 1.5px solid var(--line) !important; border-radius: 14px !important; background: #fff !important;
            font-size: 12.5px; color: var(--ink);
        }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-thresholds label { font-size: 12.5px; font-weight: 800; color: var(--ink); }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-thresholds .form-control { width: 72px; min-width: 72px; max-width: 72px; text-align: center; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-thresholds .text-muted { font-size: 12px; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-sum-all {
            margin-left: auto; padding: 3px 10px; border-radius: 999px;
            background: var(--soft); color: var(--acc); font-size: 12.5px; font-weight: 800;
        }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-cols { display: flex; gap: 10px; align-items: stretch; min-height: 0; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-col {
            flex: 1 1 0; min-width: 0; min-height: 0; overflow: auto;
            padding: 10px; border: 1.5px solid var(--line) !important; border-radius: 14px !important;
            background: #fff !important; box-shadow: none;
        }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-col-head {
            margin: -10px -10px 8px; padding: 8px 10px;
            background: var(--soft); border-bottom: 1.5px solid var(--line); border-radius: 14px 14px 0 0;
        }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-title { font-size: 12.5px; font-weight: 800; letter-spacing: -.2px; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-title,
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-title,
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-title {
            border-radius: 999px; padding: 3px 12px; font-size: 12px;
        }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-min-btn {
            width: 22px; height: 22px; border-radius: 50%; background: #fff; color: var(--acc); font-weight: 800;
        }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-min-btn:hover { background: color-mix(in srgb, var(--a) 16%, #fff); }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-chart-canvas,
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-chart-canvas canvas { height: 120px !important; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-legend { margin-top: 6px; font-size: 12px; color: var(--ink); }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-leg-head { color: #8b8aa0; font-size: 10.5px; font-weight: 800; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-leg-total { border-top-color: var(--line); color: var(--ink); }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-fields { margin-top: 8px; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-field {
            padding: 4px 0; border-top: 1px solid var(--line); font-size: 12.5px; font-weight: 700; color: var(--ink);
        }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-field .form-control { width: 76px; min-width: 76px; max-width: 76px; text-align: center; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-note { margin-top: auto; padding-top: 8px; color: var(--mute); font-size: 12px; }
        #amazonAdsSbidRuleModal.amz-ng .amz-sbid-col.is-min { flex: 0 0 40px; background: var(--soft) !important; }
        @media (max-width: 960px) {
            #amazonAdsSbidRuleModal.amz-ng .modal-body { overflow: auto !important; }
            #amazonAdsSbidRuleModal.amz-ng .modal-body > .amz-sbid-cols { flex: none !important; }
            #amazonAdsSbidRuleModal.amz-ng .amz-sbid-cols { flex-wrap: wrap; }
            #amazonAdsSbidRuleModal.amz-ng .amz-sbid-col:not(.is-min) { flex: 1 1 calc(50% - 6px); overflow: visible; }
        }

        #amazonAdsBgtCapModal.amz-ng { --w: min(860px, 100vw); }
        #amazonAdsPrRuleModal.amz-ng { --w: min(680px, 100vw); }
        #amzSbgtBreakdownModal.amz-ng { --w: min(980px, 100vw); }
        #amazonAdsU7PieModal.amz-ng, #amazonAdsU7HistoryModal.amz-ng { --w: min(760px, 100vw); }
        #amazonAdsLRangeModal.amz-ng { --w: min(640px, 100vw); }
        #amazonAdsAuditModal.amz-ng { --w: min(760px, 100vw); }
        #amazonAdsCampaignSkusModal.amz-ng { --w: min(980px, 100vw); }
        #amazonAdsSkuLmpModal.amz-ng { --w: min(820px, 100vw); }
        #amzTaskModal.amz-ng { --w: min(520px, 100vw); }

        #amazonAdsBgtCapModal.amz-ng .table { margin-bottom: 0; }
        #amazonAdsBgtCapModal.amz-ng .input-group-text { border: 1.5px solid var(--line); background: var(--soft); color: var(--acc); font-weight: 700; }
        #amazonAdsPrRuleModal.amz-ng .form-check-input { cursor: pointer; }
        #amzTaskModal.amz-ng .modal-content > form { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; }
        #amzTaskModal.amz-ng .modal-body { flex: 1 1 auto; }

        @media (max-width: 700px) {
            .ngx.amz-ng > .modal-dialog > .modal-content { border-radius: 0 !important; }
        }
</style>
@endif

@if(($amzAllDrawerPart ?? '') === 'script')
<script>
    (function () {
        if (window.__amzAllDrawers) return;
        window.__amzAllDrawers = true;
        const byId = function (id) { return id ? document.getElementById(id) : null; };
        const all = function (root, sel) { return Array.from((root || document).querySelectorAll(sel)); };
        function el(tag, cls, html) {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (html) e.innerHTML = html;
            return e;
        }
        function safe(fn) { try { fn(); } catch (err) { console.warn('Amazon Ads drawer:', err); } }

        function pill(id, theme) {
            const b = byId(id);
            if (!b) return;
            b.classList.remove('btn-info', 'btn-success', 'btn-outline-success', 'btn-warning', 'btn-danger', 'btn-outline-danger', 'btn-outline-primary', 'btn-primary', 'btn-outline-secondary', 'text-white', 'text-dark');
            b.classList.add('amz-ng-btn', 'ngx-t-' + theme);
        }
        function restylePause() {
            const b = byId('amazonAdsPrRuleBtn');
            if (!b) return;
            if (b.classList.contains('amz-ng-btn') && !b.classList.contains('btn-danger') && !b.classList.contains('btn-outline-danger') && !b.classList.contains('text-white')) return;
            pill('amazonAdsPrRuleBtn', 'pause');
        }
        function main(id) { const b = byId(id); if (b) b.className = 'ng-btn ng-btn-main'; return b; }
        function ghost(id) { const b = byId(id); if (b) b.className = 'ng-btn ng-btn-ghost'; return b; }
        function closeBtn(c) { if (!c) return null; c.className = 'ng-close'; c.innerHTML = '<i class="fas fa-times"></i>'; return c; }
        function card(e) { if (e) { e.classList.remove('border', 'rounded', 'p-2', 'bg-light', 'mb-2'); e.classList.add('ng-card'); } return e; }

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
            d.m.addEventListener('hidden.bs.modal', function () { if (d.help) d.help.open = false; });
            d.m.addEventListener('click', function (e) { if (d.help && d.help.open && !d.help.contains(e.target)) d.help.open = false; });
        }
        function help(d, node) {
            if (!node) return;
            if (!d.help) {
                d.help = el('details', 'ng-help', '<summary>How it works</summary><div class="ng-help-pop"></div>');
                d.foot.prepend(d.help);
            }
            d.help.lastChild.appendChild(node);
        }
        function status(d, id) { const s = byId(id); if (s) d.status.appendChild(s); }

        function frame(modalId, theme, icon, subText) {
            const m = byId(modalId);
            if (!m || m.id === 'amazonAdsCpcAvgHistoryModal' || m.classList.contains('amz-ng')) return null;
            const old = m.querySelector('.modal-header');
            const h = old && old.querySelector('.modal-title');
            const close = old && old.querySelector('.btn-close');
            if (!h || !close) return null;
            m.classList.add('amz-ng', 'ngx', 'ngx-t-' + theme);
            const dialog = m.querySelector('.modal-dialog');
            if (dialog) dialog.className = 'modal-dialog';
            const d = { m: m, content: m.querySelector('.modal-content'), body: m.querySelector('.modal-body'), foot: m.querySelector('.modal-footer') };
            if (d.body) { d.body.className = 'modal-body'; d.body.removeAttribute('style'); }
            const head = el('div', 'ng-head', '<span class="ng-logo"><i class="fas ' + icon + '"></i></span><div class="ng-titles"></div>');
            const titles = head.lastChild;
            const existingSub = old.querySelector('.amz-bgt-sub, .amz-sbid-sub, .small.text-muted, [id$="ModalSub"], [id$="Campaign"]');
            old.before(head);
            h.className = 'ng-title';
            const iconInTitle = h.querySelector(':scope > i');
            if (iconInTitle) iconInTitle.remove();
            titles.appendChild(h);
            if (existingSub) {
                existingSub.classList.add('ng-sub');
                titles.appendChild(existingSub);
            } else if (subText) {
                const s = el('div', 'ng-sub');
                s.textContent = subText;
                titles.appendChild(s);
            }
            head.appendChild(closeBtn(close));
            old.remove();
            footer(d);
            return d;
        }

        function run() {
            pill('amazonAdsBgtRulesBtn', 'bgt');
            pill('amazonAdsBgtCapRulesBtn', 'cap');
            pill('amazonAdsSbidRuleBtn', 'sbid');
            pill('amazonAdsSbgtHlRulesBtn', 'hl');
            restylePause();
            pill('amazonAdsU7PieOpenBtn', 'info');

            const pauseBtn = byId('amazonAdsPrRuleBtn');
            if (pauseBtn && !pauseBtn.__ngxWatch) {
                pauseBtn.__ngxWatch = true;
                new MutationObserver(restylePause).observe(pauseBtn, { attributes: true, attributeFilter: ['class'], childList: true });
            }

            safe(function () {
                const d = frame('amazonAdsBgtRulesModal', 'bgt', 'fa-chart-line', '');
                if (!d) return;
                all(d.m, '.amz-bgt-add').forEach(function (b) { b.classList.add('ng-add'); });
                const auto = byId('amazonAdsAutoPushPullBtn');
                if (auto) auto.classList.add('ng-btn', 'ng-btn-ghost');
                main('amazonAdsBgtSaveApplyBtn');
                status(d, 'amz-bgt-status');
            });

            safe(function () {
                const d = frame('amazonAdsSbidRuleModal', 'sbid', 'fa-dollar-sign', '');
                if (!d) return;
                card(d.body.querySelector('.amz-sbid-thresholds'));
                const sub = d.m.querySelector('.amz-sbid-sub');
                if (sub) {
                    sub.classList.remove('ng-sub');
                    help(d, sub);
                    const short = el('div', 'ng-sub');
                    short.textContent = 'Suggested bid from utilization and CPC';
                    d.m.querySelector('.ng-titles').appendChild(short);
                }
                main('amazonAdsSbidRuleSaveBtn');
                status(d, 'amazonAdsSbidRuleModalError');
            });

            safe(function () {
                const d = frame('amazonAdsBgtCapModal', 'cap', 'fa-money-bill', 'Cap SBGT when ACOS, Dil%, reviews or price need a lower budget');
                if (!d) return;
                const intro = d.body.querySelector(':scope > .d-flex');
                const sw = byId('amazonAdsBgtCapEnabled');
                const swLabel = sw && sw.parentNode ? sw.parentNode.querySelector('label') : null;
                if (sw && intro) {
                    const wrap = el('div', 'sprice-rule-sw-single form-check form-switch');
                    wrap.appendChild(sw);
                    if (swLabel) wrap.appendChild(swLabel);
                    d.m.querySelector('.ng-head').insertBefore(wrap, d.m.querySelector('.ng-close'));
                    help(d, intro.querySelector('p'));
                    intro.remove();
                }
                const capTable = d.body.querySelector('.table');
                if (capTable) {
                    const wrap = el('div', 'ng-card table-responsive');
                    capTable.before(wrap);
                    wrap.appendChild(capTable);
                }
                ['amazonAdsBgtCapDilCard', 'amazonAdsBgtCapRevLowCard', 'amazonAdsBgtCapRevMidCard', 'amazonAdsBgtCapPriceCard'].forEach(function (id) { card(byId(id)); });
                main('amazonAdsBgtCapSaveBtn');
                status(d, 'amazonAdsBgtCapError');
                status(d, 'amazonAdsBgtCapOk');
            });

            safe(function () {
                const d = frame('amazonAdsPrRuleModal', 'pause', 'fa-pause', 'Auto-pause Dil% and red KW / PT / HL ACOS ads');
                if (!d) return;
                help(d, d.body.querySelector(':scope > p.small.text-muted'));
                all(d.body, ':scope > .border.rounded').forEach(card);
                ghost('amazonAdsPrRuleSaveBtn');
                main('amazonAdsPrRuleApplyBtn');
                status(d, 'amazonAdsPrRuleModalError');
                status(d, 'amazonAdsPrRuleModalOk');
            });

            safe(function () {
                const d = frame('amzSbgtBreakdownModal', 'bgt', 'fa-layer-group', '');
                if (!d) return;
            });
            safe(function () {
                const d = frame('amazonAdsU7PieModal', 'info', 'fa-chart-pie', 'Row counts by U7% band');
                if (!d) return;
                help(d, d.body.querySelector(':scope > p.small.text-muted'));
            });
            safe(function () {
                const d = frame('amazonAdsU7HistoryModal', 'info', 'fa-table', '');
                if (!d) return;
                help(d, byId('amazonAdsU7HistoryModalSub'));
            });
            safe(function () {
                const d = frame('amazonAdsLRangeModal', 'info', 'fa-chart-bar', '');
                if (!d) return;
                help(d, byId('amazonAdsLRangeModalSub'));
            });
            safe(function () {
                const d = frame('amazonAdsAuditModal', 'info', 'fa-robot', '');
                if (!d) return;
                help(d, byId('amazonAdsAuditModalSub'));
            });
            safe(function () {
                const d = frame('amazonAdsCampaignSkusModal', 'info', 'fa-boxes', '');
                if (!d) return;
                help(d, byId('amazonAdsCampaignSkusModalSub'));
                ghost('amazonAdsSbAdAddBtn');
            });
            safe(function () {
                const d = frame('amazonAdsSkuLmpModal', 'info', 'fa-tags', '');
                if (!d) return;
                help(d, byId('amazonAdsSkuLmpModalSub'));
            });
            safe(function () {
                const d = frame('amzTaskModal', 'task', 'fa-tasks', 'Assign a task from this campaign');
                if (!d) return;
                main('amz-task-assign');
            });
        }

        const later = function () { setTimeout(run, 0); };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', later); else later();
    })();
</script>
@endif
