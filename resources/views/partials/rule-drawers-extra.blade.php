{{--
  Gives the remaining rule windows of the analytics pages the shared right-side drawer look (partials.amazon-rule-drawers).
  Loaded once per page by partials.price-rule-drawer. Only the frame and styling change: every id, input, button and
  handler stays as it is, so saving and applying work exactly as before.
--}}
@php
    $ngxFamily = <<<'CSS'
        .ngx-zs.amz-ng .P-hero { flex: none; flex-wrap: nowrap; gap: 10px; padding: var(--pad) 18px; background: var(--grad); animation: none; overflow: hidden; }
        .ngx-zs.amz-ng .P-hero::before { display: none; }
        .ngx-zs.amz-ng .P-hero::after { content: ""; position: absolute; inset: auto; right: -50px; top: -130px; width: 240px; height: 240px; border-radius: 50%; background: rgba(255,255,255,.12); animation: none; pointer-events: none; }
        .ngx-zs.amz-ng .P-hero-text { flex: 1 1 auto; }
        .ngx-zs.amz-ng .P-hero .modal-title { display: inline-block; vertical-align: middle; margin: 0 8px 0 0; color: #fff; font-size: 18px; font-weight: 800; letter-spacing: -.3px; line-height: 1.25; text-shadow: none; }
        .ngx-zs.amz-ng .P-mkt { vertical-align: middle; gap: 5px; margin: 0; padding: 2px 9px 2px 3px; font-size: 11.5px; color: var(--acc); box-shadow: none; }
        .ngx-zs.amz-ng .P-mkt img { width: 18px; height: 18px; }
        .ngx-zs.amz-ng .P-mkt i { margin-left: 6px !important; }
        .ngx-zs.amz-ng .P-sub { margin-top: 1px; font-size: 12px; }
        .ngx-zs.amz-ng .P-power { flex: none; flex-direction: row-reverse; gap: 8px; min-height: 0; margin: 0; padding: 5px 8px 5px 12px; border: 0; background: rgba(255,255,255,.18); backdrop-filter: none; }
        .ngx-zs.amz-ng .P-power label { font-size: 12.5px; font-weight: 700; }
        .ngx-zs.amz-ng .P-power label .fa-bolt { display: none; }
        .ngx-zs.amz-ng .P-power .form-check-input { float: none; width: 38px; height: 21px; margin: 0; border: 0; background-color: rgba(255,255,255,.4); }
        .ngx-zs.amz-ng .P-power .form-check-input:checked { background-color: #22c55e; box-shadow: none; }
        .ngx-zs.amz-ng .P-state { padding: 2px 8px; font-size: 10.5px; background: rgba(0,0,0,.2); }

        .ngx-zs.amz-ng .P-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13px; }
        .ngx-zs.amz-ng .P-table thead th { position: static !important; padding: 0 6px 5px; border: 0; background: transparent !important; box-shadow: none; font-size: 10.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #8b8aa0; white-space: nowrap; }
        .ngx-zs.amz-ng .P-table tbody tr, .ngx-zs.amz-ng .P-table tbody tr:hover { background: none; box-shadow: none; transform: none; }
        .ngx-zs.amz-ng .P-table tbody td { padding: 4px 6px; border: 0; border-top: 1px solid var(--line); border-radius: 0; white-space: nowrap; }
        .ngx-zs.amz-ng .P-table tbody td:first-child { border-left: 3px solid var(--c, var(--acc)); padding-left: 8px; }
        .ngx-zs.amz-ng .P-input { width: 84px !important; height: var(--h); padding: 0 6px; border: 1.5px solid var(--line); border-radius: 9px; background-color: #fcfcfe; color: var(--ink); font-size: 13px; font-weight: 700; text-align: center; }
        .ngx-zs.amz-ng .P-input:focus { outline: 0; border-color: var(--acc); box-shadow: 0 0 0 3px color-mix(in srgb, var(--a) 16%, transparent); }
        .ngx-zs.amz-ng .P-count { gap: 6px; min-width: 44px; justify-content: center; padding: 2px 10px; font-size: 13px; color: var(--acc); background: var(--soft); box-shadow: none; }
        .ngx-zs.amz-ng .P-pct { align-items: stretch; border: 1.5px solid var(--line); border-radius: 9px; }
        .ngx-zs.amz-ng .P-pct:focus-within { border-color: var(--acc); box-shadow: 0 0 0 3px color-mix(in srgb, var(--a) 16%, transparent); }
        .ngx-zs.amz-ng .P-pct input { height: calc(var(--h) - 3px); padding: 0 4px; outline: 0; border-radius: 0; color: var(--ink); font-size: 13px; }
        .ngx-zs.amz-ng .P-pct span { display: grid; place-items: center; padding: 0 9px; border-left: 1.5px solid var(--line); background: var(--soft); color: var(--acc); }
        .ngx-zs.amz-ng .P-code { padding: 2px 10px; border: 1px dashed #d6d5e2; border-radius: 99px; font-size: 11.5px; letter-spacing: .03em; }
        .ngx-zs.amz-ng .P-code.is-on { border: 1px solid transparent; color: var(--acc); background: var(--soft); box-shadow: none; }
        .ngx-zs.amz-ng .P-del { width: 24px; height: 24px; padding: 0; background: none; color: #a3a2b5; font-size: 17px; font-weight: 500; }
        .ngx-zs.amz-ng .P-del:hover { background: #fee2e2; color: #dc2626; transform: none; }
        .ngx-zs.amz-ng .P-add { align-self: flex-start; padding: 3px 12px; border: 1.5px dashed color-mix(in srgb, var(--a) 40%, #fff); background: var(--soft); color: var(--acc); font-size: 12px; font-weight: 700; box-shadow: none; }
        .ngx-zs.amz-ng .P-add:hover { border-style: solid; color: var(--acc); transform: none; }
        .ngx-zs.amz-ng .P-add[id$="-apply"] { padding: 5px 20px; border: 0; color: #fff; background: var(--grad); font-size: 13px; font-weight: 800; box-shadow: 0 6px 16px color-mix(in srgb, var(--a) 32%, transparent); }
        .ngx-zs.amz-ng .P-add[id$="-apply"]:hover { color: #fff; filter: brightness(1.08); }

        .ngx-zs.amz-ng :is(.P-scope, .P-auto, .P-run) { margin: 0; padding: calc(var(--pad) + 2px) 12px; border: 1.5px solid var(--line); border-radius: 14px; background: #fff; box-shadow: none; font-size: 13px; }
        .ngx-zs.amz-ng .P-run { padding: 0; }
        .ngx-zs.amz-ng :is(.P-scope-head, .P-auto-row, .P-run-head) b { color: var(--ink); font-weight: 800; }
        .ngx-zs.amz-ng :is(.P-scope-head, .P-auto-row) > i, .ngx-zs.amz-ng .P-scope-top > i, .ngx-zs.amz-ng :is(.P-scope-head, .P-auto-row) b i { color: var(--acc); }
        .ngx-zs.amz-ng .P-scope-top { flex: 1 1 auto; }
        .ngx-zs.amz-ng .P-scope-modes { flex: 0 1 auto; }
        .ngx-zs.amz-ng .P-scope-head label { font-size: 12.5px; font-weight: 600; color: var(--ink); }
        .ngx-zs.amz-ng .P-scope-count { font-size: 11.5px; }
        .ngx-zs.amz-ng .P-scope-count:not(.dirty) { color: var(--acc); background: var(--soft); }
        .ngx-zs.amz-ng .P-scope-body { margin-top: 8px; }
        .ngx-zs.amz-ng .P-scope-tools input[type=search] { height: var(--h); padding: 0 10px; border: 1.5px solid var(--line); border-radius: 9px; font-size: 12.5px; }
        .ngx-zs.amz-ng :is(.P-sku-list, .P-paste, .P-run-list) { border: 1.5px solid var(--line); border-radius: 10px; background: #fcfcfe; }
        .ngx-zs.amz-ng .P-sku-list { max-height: 170px; }
        .ngx-zs.amz-ng :is(.P-scope-note, .P-auto-last, .P-run-stamp) { font-size: 11.5px; color: var(--mute); }
        .ngx-zs.amz-ng .P-scope-note { margin-top: 4px; }
        .ngx-zs.amz-ng .P-mini { padding: 4px 12px; color: var(--acc); background: var(--soft); font-size: 12px; font-weight: 700; }
        .ngx-zs.amz-ng .P-mini:hover { background: color-mix(in srgb, var(--a) 16%, #fff); }
        .ngx-zs.amz-ng .P-prev { border: 0; background: var(--soft); color: var(--ink); font-size: 12px; }
        .ngx-zs.amz-ng .P-run-head { padding: calc(var(--pad) + 2px) 12px; color: var(--ink); background: #fff; }
        .ngx-zs.amz-ng .P-run-head:hover { background: var(--soft); }
        .ngx-zs.amz-ng :is(.P-run-sum, .P-run-caret) { color: var(--mute); font-size: 12px; font-weight: 600; opacity: 1; }
        .ngx-zs.amz-ng .P-run-body { padding: 4px 12px 10px; }
        .ngx-zs.amz-ng .P-run-camp .code { background: var(--grad); }
        .ngx-zs.amz-ng .P-status { margin: 0; font-size: 12px; font-weight: 600; color: var(--mute); }
        .ngx-zs.amz-ng .P-status::before { flex: none; width: 7px; height: 7px; background: var(--acc); animation: none; }
        .ngx-zs.amz-ng .P-status:empty { display: none; }
        .ngx-zs.amz-ng .P-hist { margin: 0; }
        .ngx-zs.amz-ng .P-hist.show { position: absolute; z-index: 20; left: 18px; right: 18px; bottom: 60px; padding: 12px 16px; border: 1.5px solid var(--line); border-radius: 16px; box-shadow: 0 16px 50px rgba(20,16,60,.3); }
        .ngx-zs.amz-ng .P-hist-title { color: var(--ink); font-size: 14px; }
        .ngx-zs.amz-ng .P-hist-title small, .ngx-zs.amz-ng :is(.P-empty, .P-sku-more) { color: var(--mute); }
        .ngx-zs.amz-ng .P-hist select { border: 1.5px solid var(--line); border-radius: 9px; }
        .ngx-zs.amz-ng .P-hist .P-x, .ngx-zs.amz-ng .P-chip:not(.up):not(.down) { background: var(--soft); color: var(--acc); }
        .ngx-zs.amz-ng .P-svg { max-height: 230px; }
        @media (max-width: 700px) {
            .ngx-zs.amz-ng .P-hero { flex-wrap: wrap; padding-left: 12px; padding-right: 12px; }
            .ngx-zs.amz-ng .P-sub { display: none; }
        }
    CSS;
    $ngxFamilyCss = '';
    foreach (['mzs', 'aezs', 'ttzs', 'el30cpn'] as $ngxP) {
        $ngxFamilyCss .= str_replace('.P-', '.' . $ngxP . '-', $ngxFamily) . "\n";
    }
@endphp
<style>
        .ngx-t-rule { --a: #4f2fe0; --b: #2563eb; }
        .ngx-t-multi { --a: #be185d; --b: #ec4899; }
        .ngx-t-promo { --a: #0e7490; --b: #06b6d4; }
        .ngx-t-zero { --a: #7c3aed; --b: #db2777; }
        .ngx-t-coupon { --a: #c2410c; --b: #e11d48; }
        .ngx-t-flash { --a: #b45309; --b: #eab308; }
        .ngx-t-recom { --a: #a16207; --b: #f59e0b; }
        .ngx-t-match { --a: #be123c; --b: #f43f5e; }
        .ngx-t-bump { --a: #c2410c; --b: #fb923c; }
        .ngx-t-sale { --a: #15803d; --b: #22c55e; }

        /* Toolbar buttons */
        .ngx-btn.amz-ng-btn.btn { display: inline-flex; color: #fff; border: 0; border-radius: 999px !important; background: linear-gradient(120deg, var(--a), var(--b)); }
        .ngx-btn.amz-ng-btn.btn > i { margin: 0 !important; }
        .ngx-btn.amz-ng-btn.btn.btn-outline-secondary { --a: #64748b; --b: #94a3b8; }
        #bsd-open-btn.ngx-btn.is-active { --a: #15803d; --b: #22c55e; }
        #bsd-open-btn.ngx-btn.is-inactive { --a: #b91c1c; --b: #ef4444; }
        #bsd-open-btn.ngx-btn.is-none { --a: #64748b; --b: #94a3b8; }
        #reverb-s-bump-menu-btn.ngx-btn { --a: #c2410c; --b: #fb923c; background: linear-gradient(120deg, var(--a), var(--b)); border-radius: 999px !important; }

        /* Shared frame */
        .ngx.amz-ng > .modal-dialog { position: absolute; top: 0; right: 0; bottom: 0; width: min(var(--w, 640px), 100vw); max-width: 100vw; height: 100%; max-height: none; }
        .ngx.amz-ng > .modal-dialog > .modal-content { height: 100%; max-height: none; border: 0; border-radius: 22px 0 0 22px; }
        .ngx.amz-ng .modal-body { background: none; }
        .ngx.amz-ng .modal-body > * { margin-top: 0 !important; margin-bottom: 0 !important; }
        .ngx.amz-ng .modal-body > .row { margin-left: calc(var(--bs-gutter-x) * -.5); margin-right: calc(var(--bs-gutter-x) * -.5); margin-top: calc(var(--bs-gutter-y) * -1) !important; }
        .ngx.amz-ng .ng-card { border: 1.5px solid var(--line) !important; border-radius: 14px !important; padding: var(--pad) 12px !important; background: #fff !important; }
        .ngx.amz-ng .ng-title .badge { vertical-align: middle; font-size: 12px; border-radius: 99px; background: rgba(255,255,255,.25) !important; }
        .ngx.amz-ng .ng-help-pop { max-height: 60vh; overflow-y: auto; font-size: 12px; line-height: 1.55; color: var(--mute); }
        .ngx.amz-ng .ng-help-pop > * { display: block; margin: 0 0 6px !important; padding: 0 !important; border: 0 !important; background: none !important; color: var(--mute) !important; font-size: 12px !important; }
        .ngx.amz-ng .ng-help-pop > :last-child { margin-bottom: 0 !important; }
        .ngx.amz-ng .ng-help-pop .fa-lightbulb { display: none; }
        .ngx.amz-ng .ngx-formula { font-weight: 800; color: var(--acc) !important; }
        .ngx.amz-ng .ng-status > * { margin: 0 !important; font-size: 12px; }
        .ngx.amz-ng .modal-footer { flex-wrap: wrap; }
        .ngx.amz-ng .modal-footer .ng-status { flex-basis: 80px; }
        .ngx.amz-ng .ng-btn i { margin-right: 4px !important; font-size: 11px; }
        .ngx.amz-ng .ng-add i { margin-right: 4px !important; }
        .ngx.amz-ng input[type=checkbox]:not(.form-check-input), .ngx.amz-ng input[type=radio], .ngx.amz-ng input[type=range] { accent-color: var(--acc); }
        .ngx.amz-ng .form-check-input:checked { background-color: var(--acc); border-color: var(--acc); }
        .ngx.amz-ng .form-range::-webkit-slider-thumb { background-color: var(--acc); }
        .ngx.amz-ng .form-range::-moz-range-thumb { background-color: var(--acc); }
        .ngx.amz-ng .form-label { display: block; margin-bottom: 2px !important; font-size: 11.5px; font-weight: 700 !important; color: var(--ink); }
        .ngx.amz-ng .form-check { min-height: 0; }
        .ngx.amz-ng .form-check-label { font-size: 12.5px; }
        .ngx.amz-ng .small { font-size: 12.5px; }
        .ngx.amz-ng .badge { border-radius: 99px; }
        .ngx.amz-ng .badge.bg-secondary, .ngx.amz-ng .badge.bg-dark { background: var(--soft) !important; color: var(--acc); }
        .ngx.amz-ng .ng-table { font-size: 12.5px !important; }
        .ngx.amz-ng .ng-table td { padding: 5px 6px; }
        .ngx.amz-ng .ng-table tbody tr:first-child td { border-top: 0; }
        .ngx.amz-ng .ng-table td.text-end .form-control { margin: 0 0 0 auto; }
        .ngx.amz-ng .ng-table .btn { padding: 3px 12px; border: 0; border-radius: 99px; font-size: 12px; font-weight: 700; }
        .ngx.amz-ng .ng-table .btn[class*="btn-outline"] { background: var(--soft); color: var(--acc); }
        .ngx.amz-ng .ng-table .btn[class*="btn-outline"]:hover { background: color-mix(in srgb, var(--a) 16%, #fff); }
        .ngx.amz-ng .ng-table :is(.btn-primary, .btn-success, .btn-danger, .btn-warning) { background: var(--grad); color: #fff; }
        .ngx.amz-ng .ngx-empty:empty { display: none; }
        .ngx.amz-ng .ngx-split { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: var(--gap); align-items: start; }

        /* 0 Sold and coupon windows */
        .ngx-zs.amz-ng { --w: 760px; }
        .ngx-zs.amz-ng :is(.el30-slab-dot, .mzs-slab-dot, .aezs-slab-dot, .ttzs-slab-dot) { width: 11px; height: 11px; border-width: 1.5px; }
        .ngx-zs.amz-ng .ng-head .form-check-input:checked { background-color: #22c55e; }
{!! $ngxFamilyCss !!}

        /* Amazon Multi Buy and Buy Get % */
        #amzMultiBuyModal.ngx { --w: 540px; --h: 38px; }
        #amzMultiBuyModal .amz-mb-card { display: flex; align-items: center; gap: 12px; padding: 12px 14px !important; }
        #amzMultiBuyModal .amz-mb-card > .ng-grow { flex: 1 1 auto; min-width: 0; }
        #amzMultiBuyModal .ngx-qty { flex: none; display: grid; place-items: center; width: 40px; height: 40px; border-radius: 12px; background: var(--soft); color: var(--acc); font-size: 18px; font-weight: 800; }
        #amzMultiBuyModal .amz-mb-title { margin: 0; font-size: 14px; font-weight: 800; color: var(--ink); }
        #amzMultiBuyModal .amz-mb-hint { margin: 0; font-size: 11.5px; letter-spacing: 0; text-transform: none; color: var(--mute); }
        #amzMultiBuyModal .input-group { flex: 0 0 150px; width: 150px; }
        #amzMultiBuyModal .input-group .form-control { border-radius: 10px 0 0 10px; font-size: 16px; }
        #amzMultiBuyModal .input-group-text { height: var(--h); padding: 0 12px; border: 1.5px solid var(--line); border-left: 0; border-radius: 0 10px 10px 0; background: var(--soft); color: var(--acc); font-weight: 800; }
        #amzMultiBuyModal .ng-btn-ghost { padding: 7px 14px; }
        #amzMultiBuyModal .ng-btn-main { padding: 7px 18px; }
        #amzBasketPromoModal.ngx { --w: 1000px; --h: 32px; }
        #amzBasketPromoModal .ng-table td { white-space: normal; }
        #amzBasketPromoModal .ng-card > .ng-btn { margin: 0; }
        #amzBasketPromoModal .modal-body .ng-btn { padding: 6px 16px; font-size: 12.5px; }

        /* Temu */
        #tl-modal.ngx { --w: 720px; }
        #tl-modal .ng-status { order: -1; flex: 1 0 100%; }
        #tl-modal .ng-status:has(> :empty) { display: none; }
        #tl-modal .ng-help { margin-right: auto; }
        #tl-modal .ng-help-pop { bottom: 84px; }
        #tl-modal .ng-table td { padding: 3px 6px; }
        #tl-modal .ng-table .form-control { margin: 0; }
        #tl-modal .ng-table td.text-end .form-control { margin-left: auto; }
        #tl-modal .tl-count { display: inline-block; min-width: 38px; padding: 3px 9px; background: var(--soft) !important; color: var(--acc) !important; font-size: 12.5px; font-weight: 800; }
        #tl-modal .ng-table .tl-remove { width: 24px; height: 24px; padding: 0; background: none; color: #a3a2b5; font-size: 11px; }
        #tl-modal .ng-table .tl-remove:hover { background: #fee2e2; color: #dc2626; }
        #tl-modal .ng-add { align-self: center; }
        #tl-modal .ng-btn-ghost { padding: 7px 14px; }
        #tl-modal .ng-btn-main { padding: 7px 18px; }
        #ntoMatchPriceModal.ngx { --w: 760px; }
        :is(#ntoRecomModal, #ntoTargetModal, #ntoPriceAlertModal).ngx { --w: min(1180px, 97vw); }
        #ntoRecomModal .ngx-split { align-items: stretch; }
        #ntoRecomModal .ngx-split .col-md-3 { width: 25%; }
        #ntoRecomModal #nto-rc-counts td { padding-top: 2px; padding-bottom: 2px; }
        #nto-rc-totals { justify-content: flex-start; }
        #ntoRecomModal .modal-body .ng-btn { padding: 5px 14px; font-size: 12.5px; }
        #ntoTargetModal .modal-body .ng-btn, #ntoPriceAlertModal .modal-body .ng-btn { padding: 5px 14px; font-size: 12.5px; }
        #ntoTargetModal .ng-table th[style] { background: var(--soft) !important; color: var(--acc); }
        :is(#ntoRecomModal, #ntoTargetModal, #ntoPriceAlertModal) .ng-table > thead > tr > th { position: sticky !important; top: calc(var(--pad) * -1) !important; background-color: #fff !important; padding-top: 4px; }
        :is(#ntoRecomModal, #ntoTargetModal, #ntoPriceAlertModal) .modal-body > .table-responsive { flex: 1 1 200px; min-height: 200px; }

        :is(#ntoRecomModal, #ntoTargetModal, #ntoPriceAlertModal) .ng-table th { white-space: normal; vertical-align: bottom; letter-spacing: .02em; }
        #ntoPriceAlertModal .ng-table td:last-child { white-space: normal; min-width: 180px; }
        #ntoPriceAlertModal .ng-table td[style] { min-width: 96px !important; }

        /* Temu Big Sale panel */
        #bsd-panel.ngx { --ink: #1c1b2e; --mute: #6b6a80; --acc: var(--a); --line: color-mix(in srgb, var(--a) 13%, #ececf2); --soft: color-mix(in srgb, var(--a) 9%, #fff); --grad: linear-gradient(120deg, var(--a), var(--b)); --h: 32px; --pad: 10px; border-radius: 22px 0 0 22px; background: color-mix(in srgb, var(--a) 3%, #f8f8fb); color: var(--ink); box-shadow: -24px 0 70px rgba(20, 16, 60, .35); }
        #bsd-panel.ngx .bsd-head { position: relative; overflow: hidden; gap: 10px; padding: 10px 18px; background: var(--grad); }
        #bsd-panel.ngx .bsd-head::after { content: ""; position: absolute; right: -50px; top: -130px; width: 240px; height: 240px; border-radius: 50%; background: rgba(255,255,255,.12); pointer-events: none; }
        #bsd-panel.ngx .bsd-head > * { position: relative; z-index: 1; }
        #bsd-panel.ngx .bsd-head > i { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 11px; background: rgba(255,255,255,.2); font-size: 14px; }
        #bsd-panel.ngx .bsd-title { font-size: 18px; font-weight: 800; letter-spacing: -.3px; }
        #bsd-panel.ngx #bsd-min-info { font-size: 12px; }
        #bsd-panel.ngx .bsd-hbtn { flex: none; width: 30px; height: 30px; border-radius: 50%; }
        #bsd-panel.ngx.is-min { border-radius: 16px; }
        #bsd-panel.ngx.is-min .bsd-head { padding: 8px 12px; }
        #bsd-panel.ngx.is-min .bsd-title { font-size: 13px; }
        #bsd-panel.ngx .bsd-body { gap: 10px; padding: 12px 18px; }
        #bsd-panel.ngx .bsd-body > *, #bsd-panel.ngx .bsd-temu > * { margin: 0 !important; }
        #bsd-panel.ngx .bsd-temu { gap: 10px; }
        #bsd-panel.ngx .bsd-body > p { font-size: 12px; color: var(--mute) !important; }
        #bsd-panel.ngx .bsd-fields { padding: 10px 12px; border: 1.5px solid var(--line); border-radius: 14px; background: #fff; }
        #bsd-panel.ngx label { font-size: 11.5px; font-weight: 700 !important; }
        #bsd-panel.ngx :is(.form-control, .form-select) { height: 32px; border: 1.5px solid var(--line); border-radius: 9px; background-color: #fcfcfe; font-size: 13px; font-weight: 700; box-shadow: none; }
        #bsd-panel.ngx :is(.form-control, .form-select):focus { border-color: var(--acc); box-shadow: 0 0 0 3px color-mix(in srgb, var(--a) 16%, transparent); }
        #bsd-panel.ngx .btn-group { gap: 4px; }
        #bsd-panel.ngx .btn { border: 0; border-radius: 999px !important; padding: 6px 16px; font-size: 13px; font-weight: 800; background: var(--soft); color: var(--acc); white-space: nowrap; }
        #bsd-panel.ngx .btn:hover { background: color-mix(in srgb, var(--a) 16%, #fff); color: var(--acc); }
        #bsd-panel.ngx .btn.bsd-period { padding: 6px 11px; font-size: 12px; font-weight: 700; }
        #bsd-panel.ngx .btn.bsd-period.active, #bsd-panel.ngx :is(#bsd-apply-btn, #bsd-temu-send-btn) { background: var(--grad); color: #fff; }
        #bsd-panel.ngx :is(#bsd-apply-btn, #bsd-temu-send-btn) { padding: 7px 22px; box-shadow: 0 6px 16px color-mix(in srgb, var(--a) 32%, transparent); }
        #bsd-panel.ngx #bsd-stop-btn { background: #fee2e2; color: #dc2626; }
        #bsd-panel.ngx .badge { border-radius: 99px; }
        #bsd-panel.ngx #bsd-sel-count { background: var(--soft) !important; color: var(--acc); }
        #bsd-panel.ngx .alert { border: 0; border-radius: 14px; background: var(--soft); color: var(--ink); font-size: 12px; }
        #bsd-panel.ngx .bsd-preview-wrap { border: 1.5px solid var(--line); border-radius: 14px; background: #fff; }
        #bsd-panel.ngx .bsd-preview th { padding: 8px 10px; border: 0; background-color: #fff !important; color: #8b8aa0 !important; font-size: 10.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
        #bsd-panel.ngx .bsd-preview td { padding: 5px 10px; border-color: var(--line); }
        #bsd-panel.ngx #bsd-status:empty { display: none; }
        #bsd-panel.ngx .bsd-foot { flex-wrap: wrap; padding: 10px 18px; border-top: 1.5px solid var(--line); background: #fff; }

        /* Reverb */
        #reverbDilVsSBumpModal.ngx { --w: 600px; --h: clamp(22px, 3.1vh, 28px); }
        #reverbDilVsSBumpModal .ng-table td { padding: 2px 6px; }
        #reverbDilVsSBumpModal .ng-btn-ghost { padding: 7px 14px; }

        /* Rule Book (shared layout modal). Presentation mode stays full screen. */
        #ruleBookModal.ngx-rb { --a: #0f766e; --b: #2563eb; --line: #dfe9ec; --soft: #e8f2f3; --grad: linear-gradient(120deg, var(--a), var(--b)); overflow: hidden; }
        #ruleBookModal.ngx-rb > .modal-dialog { position: absolute; top: 0; right: 0; bottom: 0; width: min(680px, 100vw); max-width: 100vw; height: 100%; min-height: 0; margin: 0; transform: translateX(100%); transition: transform .32s cubic-bezier(.22, 1, .36, 1); }
        #ruleBookModal.ngx-rb.show > .modal-dialog { transform: none; }
        #ruleBookModal.ngx-rb.rb-playing > .modal-dialog { width: 100vw; }
        #ruleBookModal.ngx-rb > .modal-dialog > .modal-content { height: 100%; max-height: none; border-radius: 22px 0 0 22px; background: #f6f9fa; box-shadow: -24px 0 70px rgba(20, 16, 60, .35) !important; }
        #ruleBookModal.ngx-rb.rb-playing > .modal-dialog > .modal-content { border-radius: 0; }
        #ruleBookModal.ngx-rb .modal-header { position: relative; overflow: hidden; gap: 10px; padding: 10px 18px; background: var(--grad); }
        #ruleBookModal.ngx-rb .modal-header::after { content: ""; position: absolute; right: -50px; top: -130px; width: 240px; height: 240px; border-radius: 50%; background: rgba(255,255,255,.12); pointer-events: none; }
        #ruleBookModal.ngx-rb .modal-header > * { position: relative; z-index: 1; }
        #ruleBookModal.ngx-rb .rb-head-icon { width: 34px; height: 34px; border-radius: 11px; font-size: 17px; }
        #ruleBookModal.ngx-rb .modal-title { color: #fff; font-size: 18px; font-weight: 800 !important; letter-spacing: -.3px; }
        #ruleBookModal.ngx-rb .rb-btn { height: 30px; font-size: 12.5px; }
        #ruleBookModal.ngx-rb .rb-btn.rb-add { width: 30px; }
        #ruleBookModal.ngx-rb .btn-close { width: 30px; height: 30px; margin: 0; padding: 0; border-radius: 50%; background-color: rgba(0,0,0,.2); background-size: 10px; opacity: 1; }
        #ruleBookModal.ngx-rb .modal-body { padding: 12px 18px; }
        #ruleBookModal.ngx-rb .rb-card { gap: 12px; margin-bottom: 8px; padding: 10px 12px; border: 1.5px solid var(--line); border-radius: 14px; box-shadow: none; }
        #ruleBookModal.ngx-rb .rb-num { width: 32px; height: 32px; border-radius: 10px; background: var(--soft); color: var(--a); font-weight: 800; }
        #ruleBookModal.ngx-rb .rb-title { font-size: 14px; color: #1c1b2e; }
        #ruleBookModal.ngx-rb .rb-body { font-size: 13px; line-height: 1.5; color: #55546a; }
        #ruleBookModal.ngx-rb .rb-actions button { width: 28px; height: 28px; border-radius: 50%; background: var(--soft); color: var(--a); }
        #ruleBookModal.ngx-rb .rb-form { padding: 14px; border: 1.5px solid var(--line); border-radius: 14px; }
        #ruleBookModal.ngx-rb .form-control { border: 1.5px solid var(--line); border-radius: 10px; background-color: #fcfcfe; font-size: 13.5px; box-shadow: none; }
        #ruleBookModal.ngx-rb .form-control:focus { border-color: var(--a); box-shadow: 0 0 0 3px rgba(15,118,110,.15); }
        #ruleBookModal.ngx-rb .rb-form .btn { border: 0; border-radius: 999px; padding: 7px 20px; font-size: 13px; font-weight: 800; }
        #ruleBookModal.ngx-rb #rbFormCancel { background: var(--soft); color: var(--a); }
        #ruleBookModal.ngx-rb #rbFormSave { background: var(--grad); color: #fff; box-shadow: 0 6px 16px rgba(15,118,110,.3); }
        @media (max-width: 700px) { #ruleBookModal.ngx-rb > .modal-dialog > .modal-content { border-radius: 0; } }

        @media (max-width: 1000px) { .ngx.amz-ng .ngx-split { grid-template-columns: 1fr; } }
        @media (max-width: 700px) { .ngx.amz-ng > .modal-dialog > .modal-content, #bsd-panel.ngx { border-radius: 0; } }
</style>
<script>
    (function() {
        if (window.__ngxDrawers) return;
        window.__ngxDrawers = true;
        const byId = function(id) { return id ? document.getElementById(id) : null; };
        const all = function(root, sel) { return Array.from(root.querySelectorAll(sel)); };
        const text = function(e) { return e ? e.textContent.replace(/\s+/g, ' ').trim() : ''; };
        function el(tag, cls, html) {
            const e = document.createElement(tag);
            if (cls) e.className = cls;
            if (html) e.innerHTML = html;
            return e;
        }
        function cls(e, c) { if (e) e.className = c; return e; }
        function safe(fn) { try { fn(); } catch (err) { console.warn('Rule drawer:', err); } }

        function pill(id, theme) {
            const b = byId(id);
            if (!b) return;
            b.classList.remove('btn-info', 'btn-success', 'btn-outline-success', 'btn-warning', 'btn-danger', 'btn-outline-danger');
            b.classList.add('amz-ng-btn', 'ngx-btn', 'ngx-t-' + theme);
            ['width', 'color', 'font-weight', 'background', 'background-color', 'border-color'].forEach(function(p) { b.style.removeProperty(p); });
            if (b.style.display === 'inline-block') b.style.removeProperty('display');
        }
        function main(id) { return cls(byId(id), 'ng-btn ng-btn-main'); }
        function ghost(id) { return cls(byId(id), 'ng-btn ng-btn-ghost'); }
        function add(id) { const b = byId(id); return b ? cls(b, 'ng-add' + (b.classList.contains('d-none') ? ' d-none' : '')) : null; }
        function card(e) { if (e) { e.classList.remove('border', 'rounded', 'p-2', 'bg-light'); e.classList.add('ng-card'); } return e; }
        function closeBtn(c) { cls(c, 'ng-close').innerHTML = '<i class="fas fa-times"></i>'; return c; }

        function footer(d) {
            if (!d.foot) {
                d.foot = el('div', 'modal-footer');
                d.content.appendChild(d.foot);
            }
            cls(d.foot, 'modal-footer');
            d.status = el('div', 'ng-status');
            d.foot.prepend(d.status);
            let c = d.foot.querySelector('[data-bs-dismiss]');
            if (!c) {
                c = el('button', '', 'Close');
                c.type = 'button';
                c.setAttribute('data-bs-dismiss', 'modal');
                d.status.after(c);
            }
            cls(c, 'ng-btn ng-btn-ghost');
            d.m.addEventListener('hidden.bs.modal', function() { if (d.help) d.help.open = false; });
            d.m.addEventListener('click', function(e) { if (d.help && d.help.open && !d.help.contains(e.target)) d.help.open = false; });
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

        /** Standard Bootstrap modal to drawer. */
        function drawer(btnId, modalId, theme, icon, title, sub) {
            const m = byId(modalId);
            if (!m || m.classList.contains('amz-ng')) return null;
            const old = m.querySelector('.modal-header');
            const h = old && old.querySelector('.modal-title');
            const close = old && old.querySelector('.btn-close');
            if (!h || !close) return null;
            pill(btnId, theme);
            m.classList.remove('dpm');
            m.classList.add('amz-ng', 'ngx', 'ngx-t-' + theme);
            const d = { m: m, content: m.querySelector('.modal-content'), body: m.querySelector('.modal-body'), foot: m.querySelector('.modal-footer') };
            cls(m.querySelector('.modal-dialog'), 'modal-dialog');
            cls(d.body, 'modal-body').removeAttribute('style');
            const head = el('div', 'ng-head', '<span class="ng-logo"><i class="fas ' + icon + '"></i></span><div class="ng-titles"></div>');
            const titles = head.lastChild;
            const s = el('div', 'ng-sub');
            s.textContent = sub;
            old.before(head);
            cls(h, 'ng-title');
            if (title) h.textContent = title;
            else { const i = h.querySelector(':scope > i'); if (i) i.remove(); }
            titles.append(h, s);
            head.appendChild(closeBtn(close));
            old.remove();
            all(d.body, 'table').forEach(function(t) {
                cls(t, 'ng-table');
                cls(t.tHead, '');
                if (t.parentNode.classList.contains('table-responsive')) card(t.parentNode);
                else { const w = el('div', 'ng-card table-responsive'); t.before(w); w.appendChild(t); }
            });
            footer(d);
            return d;
        }
        function wrapRow(row) {
            if (!row) return null;
            const w = el('div', 'ng-card');
            row.before(w);
            row.classList.remove('mb-2', 'mt-2', 'mb-3');
            w.appendChild(row);
            return w;
        }

        /* 0 Sold discounts and EL30 coupons */
        function zeroSold(m, p) {
            const hero = m.querySelector('.' + p + '-hero');
            const close = hero && hero.querySelector('.btn-close');
            const body = m.querySelector('.modal-body');
            if (!close || !body || m.classList.contains('amz-ng')) return;
            const coupon = p === 'el30cpn';
            const theme = coupon ? 'coupon' : 'zero';
            pill(m.id.replace(/-modal$/, '-btn'), theme);
            m.classList.add('amz-ng', 'ngx', 'ngx-zs', 'ngx-t-' + theme);
            cls(m.querySelector('.modal-dialog'), 'modal-dialog');
            const d = { m: m, content: cls(m.querySelector('.modal-content'), 'modal-content'), body: body, foot: null };
            const logo = el('span', 'ng-logo', '<i class="fas ' + (coupon ? 'fa-ticket-alt' : 'fa-tags') + '"></i>');
            const gif = hero.querySelector('.' + p + '-gif');
            if (gif) gif.replaceWith(logo); else hero.prepend(logo);
            const title = hero.querySelector('.modal-title');
            const mkt = hero.querySelector('.' + p + '-mkt');
            if (title && mkt) title.after(mkt);
            closeBtn(close);
            footer(d);
            const f = hero.querySelector('.' + p + '-formula');
            if (f) help(d, cls(f, 'ngx-formula'));
            help(d, body.querySelector('.' + p + '-note'));
            help(d, body.querySelector('.' + p + '-auto > .' + p + '-scope-note'));
            card(body.querySelector('.table-responsive'));
            const st = body.querySelector('.' + p + '-status');
            if (st) d.status.appendChild(st);
            const hist = body.querySelector('.' + p + '-hist');
            if (hist) body.after(hist);
        }

        function run() {
            ['mzs', 'aezs', 'ttzs', 'el30cpn'].forEach(function(p) {
                all(document, '.modal.' + p).forEach(function(m) { safe(function() { zeroSold(m, p); }); });
            });

            safe(function() { pill('amz-cvr-rule-btn', 'rule'); });
            safe(function() { const rb = byId('ruleBookModal'); if (rb) rb.classList.add('ngx-rb'); });

            safe(function() {
                const d = drawer('amz-multi-buy-btn', 'amzMultiBuyModal', 'multi', 'fa-tags', 'Amazon Multi Buy', 'Discount % when a buyer takes 2, 3 or 4 of the same SKU');
                if (!d) return;
                const row = d.body.querySelector('.row');
                all(row, '.amz-mb-card').forEach(function(c) {
                    const input = c.querySelector('input');
                    const title = c.querySelector('.amz-mb-title');
                    const hint = c.querySelector('.amz-mb-hint');
                    const q = el('span', 'ngx-qty', input.id.slice(-1));
                    q.setAttribute('aria-hidden', 'true');
                    input.setAttribute('aria-label', text(title) + ' discount %');
                    hint.textContent = 'Default ' + input.defaultValue + '%';
                    const box = el('div', 'ng-grow');
                    box.append(title, hint);
                    c.prepend(q, box);
                    row.before(card(c));
                });
                row.remove();
                help(d, d.body.querySelector(':scope > .text-muted'));
                d.body.appendChild(add('amz-multi-buy-reset'));
                status(d, 'amz-multi-buy-status');
                status(d, 'amz-multi-buy-error');
                ghost('amz-multi-buy-save-only');
                main('amz-multi-buy-save');
            });

            safe(function() {
                const d = drawer('amz-basket-promo-btn', 'amzBasketPromoModal', 'promo', 'fa-gift', 'Amazon Buy Get %', 'Live from Amazon. Create or edit these in Seller Central.');
                if (!d) return;
                const b = byId('amz-basket-promo-btn');
                if (b && b.querySelector('i')) b.querySelector('i').className = 'fas fa-gift';
                card(d.body.firstElementChild);
                ghost('amz-bp-sku-check');
                ghost('amz-bp-refresh');
                byId('amz-bp-sku-result').classList.add('ngx-empty');
                d.foot.appendChild(main('amz-bp-refresh'));
                status(d, 'amz-bp-status');
            });

            safe(function() {
                const d = drawer('tl-open-btn', 'tl-modal', 'flash', 'fa-bolt', 'Temu 1 PRMT Lightning', 'Lightning deals by Dil slab');
                if (!d) return;
                help(d, d.body.querySelector(':scope > p'));
                help(d, d.body.querySelector(':scope > .alert'));
                add('tl-add-row');
                add('tl-restore');
                const hr = d.body.querySelector('hr');
                if (hr) hr.remove();
                const deals = byId('tl-deals');
                deals.classList.add('ngx-empty');
                wrapRow(add('tl-load-deals').parentNode).appendChild(deals);
                status(d, 'tl-status');
                ghost('tl-sheet');
                main('tl-save-apply');
            });

            safe(function() {
                const p = byId('bsd-panel');
                if (!p) return;
                pill('bsd-open-btn', 'sale');
                p.classList.add('ngx', 'ngx-t-sale');
            });

            safe(function() {
                const d = drawer('newtemuone-match-price-btn', 'ntoMatchPriceModal', 'match', 'fa-equals', 'Match Price', 'Set Temu S PRC to another channel\'s price');
                if (!d) return;
                help(d, d.body.firstElementChild);
                status(d, 'nto-mp-status');
            });

            safe(function() {
                const d = drawer('newtemuone-recom-btn', 'ntoRecomModal', 'recom', 'fa-bolt', 'Recom rules', 'Push Recom B Prc for SKUs that meet every rule');
                if (!d) return;
                help(d, d.body.firstElementChild);
                const form = wrapRow(d.body.querySelector(':scope > .row'));
                const counts = byId('nto-rc-counts').closest('.ng-card');
                const split = el('div', 'ngx-split');
                form.before(split);
                split.append(form, counts);
                byId('nto-rc-totals').classList.add('ngx-empty');
                byId('nto-rc-more').classList.add('ngx-empty');
                ghost('nto-rc-target');
                ghost('nto-rc-refresh');
                ghost('nto-rc-apply');
                d.foot.append(ghost('nto-rc-save'), main('nto-rc-push'));
            });

            safe(function() {
                const d = drawer(null, 'ntoTargetModal', 'recom', 'fa-bullseye', 'Target NROI %', 'Find the Recom B Prc that reaches your target');
                if (!d) return;
                help(d, d.body.firstElementChild);
                wrapRow(d.body.querySelector(':scope > .row'));
                byId('nto-tg-summary').classList.add('ngx-empty');
                byId('nto-tg-more').classList.add('ngx-empty');
                d.foot.append(ghost('nto-tg-reset'), main('nto-tg-fill'));
            });

            safe(function() {
                const d = drawer('newtemuone-price-alert-open-btn', 'ntoPriceAlertModal', 'match', 'fa-exclamation-triangle', '', 'Edit S PRC or match it to eBay S PRC');
                if (!d) return;
                help(d, d.body.querySelector(':scope > .small.text-muted'));
                wrapRow(byId('nto-pa-source').parentNode);
                status(d, 'nto-pa-status');
                d.foot.appendChild(main('nto-pa-match-btn'));
            });

            safe(function() {
                const d = drawer('reverb-s-bump-menu-btn', 'reverbDilVsSBumpModal', 'bump', 'fa-sliders-h', 'Sold vs Bump', 'Map Sold (RV L30) slabs to S Bump%');
                if (!d) return;
                help(d, d.body.querySelector(':scope > p'));
                card(d.body.querySelector(':scope > .border'));
                status(d, 'reverb-dil-s-bump-status');
                d.body.appendChild(add('reverb-s-bump-checklist-preset-btn'));
                main('reverb-dil-s-bump-apply-btn');
            });
        }
        // Run after the page's own ready handlers, so every listener is bound first.
        const later = function() { setTimeout(run, 0); };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', later); else later();
    })();
</script>
