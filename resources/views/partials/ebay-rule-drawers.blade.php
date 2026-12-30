{{--
  /ebay-tabulator-view, /ebay2-tabulator-view, /ebay3-tabulator-view /shopify-b2c-pricing and /shopify-b2b-pricing: gives Std prc vs dil, Ship, Prmt%, Sprc Dil, CVR Price Rule, Ads Rule PMT and Multi Buy the same buttons and
  right-side drawers as /amazon-tabulator-view. The shared partials keep their markup and ids (other pages use them);
  this layer rearranges that markup in the browser. channel-std-prc-vs-dil loads this layer on its own.
  A page that passes 'ruleDrawers' => true to the shared partials includes this layer itself.
  Parts: css, script. ebayDrawerPriceRules => true also converts Decrease Rule and Increase Rule.
--}}
@if(($ebayDrawerPart ?? '') === 'css')
        @include('partials.amazon-rule-drawers', ['amzDrawerPart' => 'css'])
        .amz-ng-rule { --a: #4f2fe0; --b: #2563eb; }
        .amz-ng-btn.btn .badge { margin: 0 !important; padding: 3px 7px; border-radius: 99px; background: rgba(255,255,255,.25) !important; color: #fff !important; font-size: 10.5px; }
        #ch-promo-dil-vs-prmt-btn.amz-ng-btn.btn, #ch-promo-dil-vs-prmt-btn.amz-ng-btn.btn:hover, #ch-promo-dil-vs-prmt-btn.amz-ng-btn.btn:focus, #ch-promo-zero-sold-vs-dil-btn.amz-ng-btn.btn, #ch-promo-zero-sold-vs-dil-btn.amz-ng-btn.btn:hover, #ch-promo-zero-sold-vs-dil-btn.amz-ng-btn.btn:focus { background: linear-gradient(90deg, var(--a), var(--b)); border-radius: 999px; }
        #ch-promo-dil-vs-prmt-btn.amz-ng-btn.btn:has(+ #ch-promo-prmt-menu-btn) { border-radius: 999px 0 0 999px; padding-right: 6px; }
        #ch-promo-prmt-menu-btn, #ch-promo-prmt-menu-btn:hover, #ch-promo-prmt-menu-btn:focus, #ch-promo-prmt-menu-btn.show { height: 31px; padding: 0 11px 0 6px; border: 0; border-left: 1px solid rgba(255,255,255,.35); border-radius: 0 999px 999px 0; background: #14b8a6; color: #fff; }
        .amz-ng .ebay-dg-hist-dot, .amz-ng .ch-sp-hist-dot { display: inline-block; vertical-align: middle; flex: 0 0 9px; width: 9px; height: 9px; padding: 0; border: 0; border-radius: 50%; cursor: pointer; box-shadow: 0 0 0 2px #fff, 0 0 0 3px rgba(20,16,60,.14); }
        .amz-ng .ebay-dg-hist-dot:hover, .amz-ng .ch-sp-hist-dot:hover { transform: scale(1.35); }
        .amz-ng .ch-sp-del, .amz-ng .ebay-dil-groi-row-del, .amz-ng .ebay-cvr-groi-del, .amz-ng .ebay-age-adj-del, .amz-ng .ch-promo-dil-prmt-remove-row { width: 22px; height: 22px; padding: 0; border: 0; border-radius: 50%; background: none; color: #a3a2b5; font-size: 16px; line-height: 1; vertical-align: middle; cursor: pointer; }
        .amz-ng .ch-sp-del:hover, .amz-ng .ebay-dil-groi-row-del:hover, .amz-ng .ebay-cvr-groi-del:hover, .amz-ng .ebay-age-adj-del:hover, .amz-ng .ch-promo-dil-prmt-remove-row:hover { background: #fee2e2; color: #dc2626; }
        .amz-ng .ng-help-pop { max-height: 70vh; overflow-y: auto; font-size: 12px; line-height: 1.55; color: var(--mute); }
        .amz-ng .ng-help-pop p { margin: 0; font-size: 12px; }
        .amz-ng .ng-card { box-shadow: 0 1px 3px rgba(30,20,80,.05); }
        .amz-ng .ng-stacks { display: flex; gap: var(--gap); align-items: flex-start; }
        .amz-ng .ng-stack { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; gap: var(--gap); }
        .amz-ng .form-check-input:checked { background-color: #22c55e; border-color: #22c55e; }

        /* Ship */
        #chShipSlabModal { --w: 1320px; }
        #chShipSlabModal .ch-ship-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--gap); }
        #chShipSlabModal .ch-ship-pie { display: flex; gap: 14px; align-items: center; margin-bottom: var(--gap); }
        #chShipSlabModal .ch-ship-pie-canvas { --s: clamp(64px, 11vh, 104px); position: relative; width: var(--s); height: var(--s); flex: 0 0 var(--s); }
        #chShipSlabModal .ch-ship-pie-legend { display: none; }
        #chShipSlabModal .ng-ship-name { font-size: 11px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: var(--mute); }
        #chShipSlabModal .ch-ship-total { font-size: 24px; font-weight: 800; letter-spacing: -.5px; line-height: 1.2; color: var(--acc); }
        #chShipSlabModal .ch-ship-total span { display: block; font-size: 12.5px; font-weight: 600; letter-spacing: 0; color: var(--mute); }
        #chShipSlabModal .ng-table { font-size: 12px; line-height: 1.25; }
        #chShipSlabModal .ng-table td { padding: clamp(2px, .45vh, 6px) 3px; }
        #chShipSlabModal .ng-table th { padding: 0 3px 5px; letter-spacing: .02em; }
        #chShipSlabModal .ng-table tbody tr:last-child td { font-weight: 800; background: var(--soft); }
        #chShipSlabModal .ng-table tr.text-muted td { opacity: .6; }
        #chShipSlabModal .ch-ship-swatch { display: inline-block; width: 8px; height: 8px; margin-right: 7px; border-radius: 50%; background: #e5e7eb; }
        #chShipSlabModal .ng-share { color: var(--mute); }

        /* Prmt% */
        #chPromoDilVsPrmtModal { --w: 580px; }
        #chPromoDilVsPrmtModal .ng-table td { padding-top: clamp(2px, .5vh, 5px); padding-bottom: clamp(2px, .5vh, 5px); }
        #chPromoDilVsPrmtModal .ng-table .form-control { margin: 0; }
        #chPromoDilVsPrmtModal .ch-promo-dil-prmt-rowno { min-width: 24px !important; font-weight: 700; }
        #chPromoDilVsPrmtModal .ch-promo-dil-prmt-custom-row .ch-promo-dil-prmt-rowno { color: #7c3aed !important; }
        #chPromoDilVsPrmtModal .ch-promo-dil-prmt-remove-row { font-size: 11px; }
        #chPromoDilVsPrmtModal .ch-promo-dil-prmt-count { padding: 0; background: none !important; color: var(--ink) !important; font-size: 13px; font-weight: 800; }
        #chPromoDilVsPrmtModal #ch-promo-dil-prmt-table .ch-promo-dil-prmt-input { margin: 0 auto; border-color: var(--line); background: #fcfcfe; color: var(--ink); }
        #chPromoDilVsPrmtModal #ch-promo-dil-prmt-table .ch-promo-dil-prmt-input:focus { border-color: var(--acc); background: #fff; }
        #chPromoDilVsPrmtModal #ch-promo-dil-prmt-row-count { padding: 4px 10px; border-radius: 99px; background: var(--soft) !important; color: var(--acc) !important; }
        #chPromoDilVsPrmtModal .ng-add { align-self: center; }
        #chPromoDilVsPrmtModal #ch-promo-dil-prmt-count-total { font-size: 12px; }

        /* 0 Sold (Walmart, eBay 2 OP) */
        #chPromoZeroSoldVsDilModal { --w: 580px; }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-wrap { margin: 0; padding: 10px 14px; border: 1.5px solid var(--line); border-radius: 14px; background: #fff; }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-canvas-wrap { width: 110px; height: 110px; flex-basis: 110px; }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-swatch { border-radius: 50%; }
        #chPromoZeroSoldVsDilModal .ch-zs-hist-wrap.is-open { margin: 0; padding: 12px 16px; border: 1.5px solid var(--line); border-radius: 16px; }
        #chPromoZeroSoldVsDilModal .ch-zs-hist-canvas-wrap { height: 200px; }
        #chPromoZeroSoldVsDilModal .ng-table td { padding: 6px; }
        #chPromoZeroSoldVsDilModal #ch-promo-zero-sold-dil-table .form-control { margin: 0 0 0 auto; text-align: center; }

        /* Std prc vs dil */
        #chStdPrcModal { --w: min(1500px, 97vw); --h: clamp(18px, 2.5vh, 24px); --gap: clamp(5px, .9vh, 10px); }
        #chStdPrcModal .modal-body { padding: calc(var(--gap) - 2px) 14px; }
        #chStdPrcModal .ch-sp-margins { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--gap); }
        #chStdPrcModal .ch-sp-margins.ng-four { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        #chStdPrcModal .ch-sp-margin > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 4px 8px; }
        #chStdPrcModal .ch-sp-margin > div > div:first-child { font-size: 10.5px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        #chStdPrcModal .ch-sp-margin strong { font-size: 17px; font-weight: 800; line-height: 1.15; letter-spacing: -.3px; white-space: nowrap; }
        #chStdPrcModal .ch-sp-sales-lbl { margin-right: 5px; font-size: 11px; font-weight: 700; letter-spacing: 0; color: var(--mute); }
        #chStdPrcModal .ch-sp-margin-badges { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(6, auto); gap: 4px; }
        #chStdPrcModal .ch-sp-margin-badges .badge { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1px; padding: 3px 5px; border: 0 !important; border-radius: 9px; }
        #chStdPrcModal .ch-sp-margin-badges .bg-secondary-subtle { background: #f4f3f8 !important; color: var(--ink) !important; }
        #chStdPrcModal .ch-sp-badge-lbl { font-size: 9px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; opacity: .65; }
        #chStdPrcModal .ch-sp-badge-val { font-size: 12px; font-weight: 800; }
        #chStdPrcModal .ch-sp-col { display: flex; flex-direction: column; gap: 4px; padding: calc(var(--pad) - 1px) 9px; }
        #chStdPrcModal .ch-sp-col-head { display: flex; align-items: center; gap: 4px; min-height: 22px; }
        #chStdPrcModal .ch-sp-pie-title { flex: 1 1 auto; font-size: 13px; font-weight: 800; white-space: nowrap; }
        #chStdPrcModal .ch-sp-pie-title[title] { cursor: help; }
        #chStdPrcModal .ch-sp-add { align-self: center; padding: 1px 8px; font-size: 11px; }
        #chStdPrcModal .ch-sp-min-btn { flex: none; width: 22px; height: 22px; padding: 0; border: 0; border-radius: 50%; background: #f1f1f6; color: #55546a; line-height: 1; font-weight: 700; }
        #chStdPrcModal .ch-sp-min-btn:hover { background: #e3e3ee; }
        #chStdPrcModal .ch-sp-col.is-min { cursor: pointer; }
        #chStdPrcModal .ch-sp-col.is-min > :not(.ch-sp-col-head), #chStdPrcModal .ch-sp-col.is-min .ch-sp-add { display: none !important; }
        #chStdPrcModal .ng-dist { display: flex; gap: 2px; height: 6px; border-radius: 99px; overflow: hidden; background: #f0f0f5; }
        #chStdPrcModal .ng-dist i { flex-basis: 0; min-width: 2px; }
        #chStdPrcModal .ch-sp-pie-legend { order: 9; display: flex; flex-wrap: wrap; gap: 4px; }
        #chStdPrcModal .ch-sp-pie-legend:empty { display: none; }
        #chStdPrcModal .ch-sp-leg-row { display: inline-flex; align-items: center; gap: 6px; padding: 1px 9px; border-radius: 99px; background: #f4f3f8; font-size: 11px; font-weight: 600; white-space: nowrap; }
        #chStdPrcModal .ch-sp-leg-pct { display: inline-block; min-width: 28px; font-size: 11px; font-weight: 600; color: var(--mute); }
        #chStdPrcModal .ng-table { font-size: 12px; }
        #chStdPrcModal .ng-table th { padding: 0 2px 3px; font-size: 9.5px; letter-spacing: .03em; }
        #chStdPrcModal .ng-table td { padding: 1px 2px; }
        #chStdPrcModal .ch-sp-col:not([data-ch-sp-panel="all"]):not([data-ch-sp-panel="cvr"]) .ng-table :is(th, td), #chStdPrcModal #ch-sp-cvr-table :is(th, td):not(:first-child) { text-align: center !important; }
        #chStdPrcModal .ch-sp-input { display: inline-block; width: 52px; min-width: 0; max-width: 52px; margin: 0; padding: 0 2px; border-radius: 7px; font-size: 12px; text-align: center; }
        #chStdPrcModal .ch-sp-count { font-weight: 800; }
        #chStdPrcModal td .ch-sp-hist-dot { margin-right: 4px; }
        #chStdPrcModal .ng-n { display: inline-block; min-width: 24px; text-align: right; }
        #chStdPrcModal .ch-sp-col-head .ch-sp-pie-legend { order: 0; flex-wrap: nowrap; }
        #chStdPrcModal .ch-sp-col-head .ch-sp-leg-row { gap: 4px; padding: 2px 7px; font-size: 10.5px; }
        #chStdPrcModal .ch-sp-col-head .ch-sp-leg-pct { display: none; }
       #chStdPrcModal .ch-sp-col.is-min .ch-sp-pie-legend { display: none !important; }
        #chStdPrcModal td .ch-sp-leg-pct { margin-left: 3px; text-align: right; }
        #chStdPrcModal .ch-sp-del { width: 18px; height: 18px; }
        #chStdPrcModal .ch-sp-cvr-thresh { display: inline-flex; align-items: center; gap: 4px; color: var(--mute); font-weight: 700; }
        #chStdPrcModal .ch-sp-when { font-weight: 800; color: #64748b; }
        #chStdPrcModal .ch-sp-when-down2 { color: #9f1239; }
        #chStdPrcModal .ch-sp-when-down { color: #dc3545; }
        #chStdPrcModal .ch-sp-when-up { color: #198754; }
        #chStdPrcModal .ch-sp-when-up2 { color: #14532d; }
        /* The MOQ column only repeats From and To. */
        #chStdPrcModal [data-ch-sp-panel="moqm"] .ng-table :is(th, td):nth-child(3) { display: none; }
        /* The ROI table has seven columns, so its column is a little wider and its cells tighter. */
        #chStdPrcModal .ng-stack:has(> [data-ch-sp-panel="roi"]) { flex-grow: 1.15; }
        #chStdPrcModal [data-ch-sp-panel="roi"] .ng-table :is(th, td) { padding-left: 1px; padding-right: 1px; }
        #chStdPrcModal [data-ch-sp-panel="roi"] .ch-sp-input { width: 40px; padding: 0; font-size: 11.5px; }
        #chStdPrcModal [data-ch-sp-panel="roi"] td .ch-sp-leg-pct { display: none; }
        #chStdPrcModal [data-ch-sp-panel="roi"] .ch-sp-del { width: 16px; }
        #chStdPrcModal .ng-opts { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 2px 8px; border-radius: 9px; background: var(--soft); font-size: 11.5px; font-weight: 700; }
        #chStdPrcModal .ng-opts label { font-size: 11.5px; }
        #chStdPrcModal .ng-opts .ch-sp-input { background: #fff; }
        #chStdPrcModal .ng-opts-head { gap: 4px; padding: 1px 2px 1px 7px; }
        #chStdPrcModal .ng-opts-head label { font-size: 10.5px; }
        #chStdPrcModal .ng-opts-head .ch-sp-input { width: 32px; height: 18px; }
        #chStdPrcModal .ch-sp-col.is-min .ng-opts { display: none !important; }
        /* All discounts: one line per discount type, then a chip per total Disc % */
        #chStdPrcModal [data-ch-sp-panel="all"] .ch-sp-pie-legend { order: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1px 14px; }
        #chStdPrcModal [data-ch-sp-panel="all"] .ch-sp-leg-row { padding: 0 2px; background: none; }
        #chStdPrcModal [data-ch-sp-panel="all"] .ch-sp-leg-row > span:nth-child(2) { flex: 1; }
        #chStdPrcModal [data-ch-sp-panel="all"] .ch-sp-leg-pct { min-width: 40px; text-align: right; }
        #chStdPrcModal [data-ch-sp-panel="all"] .ng-table, #chStdPrcModal [data-ch-sp-panel="all"] thead, #chStdPrcModal [data-ch-sp-panel="all"] thead tr { display: block; }
        #chStdPrcModal [data-ch-sp-panel="all"] thead th { display: inline; padding-right: 0; }
        #chStdPrcModal [data-ch-sp-panel="all"] thead th::after { content: " · "; }
        #chStdPrcModal [data-ch-sp-panel="all"] thead th:last-child::after { content: ""; }
        #chStdPrcModal #ch-sp-all-tbody { display: grid; grid-template-columns: repeat(auto-fill, minmax(74px, 1fr)); gap: 3px; max-height: clamp(64px, 15vh, 170px); overflow-y: auto; margin-top: 3px; }
        #chStdPrcModal #ch-sp-all-tbody tr { display: flex; justify-content: space-between; padding: 0 4px; border-radius: 6px; background: #f4f3f8; font-size: 11px; }
        #chStdPrcModal #ch-sp-all-tbody td { border: 0; padding: 1px 2px; }
        #chStdPrcModal #ch-sp-all-tbody td:last-child { font-weight: 800; }
        #chStdPrcModal #ch-sp-all-tbody tr.fw-semibold { order: -1; grid-column: 1 / -1; background: var(--soft); font-weight: 800; }

        /* Sprc Dil */
        #ebayDilGroiModal { --w: min(1400px, 97vw); --h: clamp(20px, 2.9vh, 27px); }
        #ebayDilGroiModal .ebay-dg-pies { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--gap); }
        #ebayDilGroiModal .ebay-dg-pies.ng-one { grid-template-columns: 1fr; }
        #ebayDilGroiModal .ebay-dg-pies.ng-one .ebay-dg-pie-legend { grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); }
        #ebayDilGroiModal .ebay-dg-pie-wrap { display: flex; align-items: center; gap: 12px; }
        #ebayDilGroiModal .ebay-dg-pie-canvas-wrap { --s: clamp(60px, 9.5vh, 88px); position: relative; width: var(--s); height: var(--s); flex: 0 0 var(--s); }
        #ebayDilGroiModal .ebay-dg-pie-legend { flex: 1 1 auto; min-width: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1px 18px; }
        #ebayDilGroiModal .ebay-dg-pie-row { display: flex; align-items: center; gap: 7px; font-size: 11px; line-height: 1.35; white-space: nowrap; }
        #ebayDilGroiModal .ebay-dg-pie-row:first-child { grid-column: 1 / -1; }
        #ebayDilGroiModal .ebay-dg-pie-row:first-child > :not(.ebay-dg-pie-name), #ebayDilGroiModal .ebay-dg-pie-swatch { display: none; }
        #ebayDilGroiModal .ebay-dg-pie-row:first-child .ebay-dg-pie-name { font-size: 10.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #8b8aa0; }
        #ebayDilGroiModal .ebay-dg-pie-row .ebay-dg-hist-dot { order: -1; }
        #ebayDilGroiModal .ebay-dg-pie-name { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; font-weight: 600; }
        #ebayDilGroiModal .ebay-dg-pie-count { font-weight: 800; min-width: 24px; text-align: right; }
        #ebayDilGroiModal .ebay-dg-pie-pct { color: var(--mute); min-width: 28px; text-align: right; }
        #ebayDilGroiModal .ebay-dg-pie-pct::after { content: "%"; }
        #ebayDilGroiModal .ebay-dg-card { display: flex; flex-direction: column; gap: 6px; }
        #ebayDilGroiModal .ebay-dg-card > * { margin: 0 !important; }
        #ebayDilGroiModal .ebay-dg-card-title, #ebayDilGroiModal .ebay-dg-rules-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 31px; padding-bottom: 6px; border-bottom: 1px solid var(--line); font-size: 13px; font-weight: 800; }
        #ebayDilGroiModal .ebay-dg-add-btn { align-self: center; padding: 2px 11px; }
        #ebayDilGroiModal .ng-info { margin-left: 5px; color: #a3a2b5; font-size: 11.5px; cursor: help; }
        #ebayDilGroiModal .ng-table { font-size: 12px; }
        #ebayDilGroiModal .ng-table th { width: auto !important; padding: 0 3px 4px; font-size: 9.5px; letter-spacing: .03em; }
        #ebayDilGroiModal .ng-table td { padding: 2px 3px; }
        #ebayDilGroiModal .ng-table tbody tr:first-child td { border-top: 0; }
        #ebayDilGroiModal .ng-table :is(th, td) { text-align: center !important; }
        #ebayDilGroiModal .ng-table .form-control { display: inline-block; width: 64px; max-width: 64px; margin: 0; padding: 0 3px; font-size: 12px; vertical-align: middle; }
        #ebayDilGroiModal .ng-table .form-select { width: 72px; padding: 0 20px 0 7px; background-position: right 5px center; background-size: 11px; font-size: 12px; }
        #ebayDilGroiModal #ebay-cvr-groi-table .form-control { width: 52px; }
        #ebayDilGroiModal .ebay-dg-count { font-weight: 800; }
        #ebayDilGroiModal #ebay-dil-groi-table .ebay-dg-count { cursor: pointer; }
        #ebayDilGroiModal .ebay-dg-count .ebay-dg-hist-dot { margin-left: 7px; }
        #ebayDilGroiModal .ebay-dg-card .small { font-size: 11.5px; }
        #ebayDilGroiModal .ebay-dg-card > .d-flex { gap: 2px 12px !important; }
        #ebayDilGroiModal .ebay-dg-card > .d-flex .form-check { min-height: 0; }
        #ebayDilGroiModal #ebay-dg-clearance-block { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 10px; border-radius: 10px; background: #fff0f2; }
        #ebayDilGroiModal #ebay-dg-clearance-block > span:first-child { display: none; }
        #ebayDilGroiModal :is(.ebay-dg-clearance-count, .ebay-dg-clearance-inv, .ebay-dg-clearance-nroi) { color: #d11a3a; font-size: 15px; }
        #ebayDilGroiModal .ebay-dg-clearance-groi { width: 72px !important; background: #fff; text-align: center; }
        #ebayDilGroiModal .ebay-dg-diffrow { line-height: 2.3; }
        #ebayDilGroiModal .ebay-dg-diffrow .form-control { width: 60px !important; margin: 0 3px; text-align: center; }
        #ebayDilGroiModal .ng-help-pop { max-width: none; }
        #ebayDilGroiModal .ng-help .ebay-dg-rules { columns: 3 280px; column-gap: 28px; }
        #ebayDilGroiModal .ebay-dg-rules li { break-inside: avoid; margin-bottom: 6px; line-height: 1.45; }
        #ebayDilGroiModal .ebay-dg-rules li strong:first-child { color: var(--acc); }

        /* CVR Price Rule */
        #ebayCvrRuleModal { --w: 760px; }
        #ebayCvrRuleModal .ng-caps .mb-2 { margin-bottom: 4px !important; }
        #ebayCvrRuleModal .modal-body > .ng-card { margin: 0 !important; border: 1.5px solid var(--line) !important; border-radius: 14px !important; padding: var(--pad) 12px !important; }
        #ebayCvrRuleModal .ng-card > .text-muted, #ebayCvrRuleModal #ebay-cvr-onoff-box .text-muted { font-size: 11.5px !important; }
        #ebayCvrRuleModal .form-label { font-size: 11.5px; }
        #ebayCvrRuleModal .ng-table td { padding: clamp(2px, .5vh, 5px) 6px; white-space: normal; }
        #ebayCvrRuleModal .ng-table .form-control { max-width: none; margin: 0; }
        #ebayCvrRuleModal .ng-table td.text-end { color: var(--ink) !important; font-weight: 800; }
        #ebayCvrRuleModal .input-group .form-control { border-radius: 9px 0 0 9px; text-align: center; }
        #ebayCvrRuleModal .input-group-text { height: var(--h); padding: 0 9px; border: 1.5px solid var(--line); border-left: 0; border-radius: 0 9px 9px 0; background: var(--soft); color: var(--acc); font-weight: 800; }
        #ebayCvrRuleModal .ebay-cvr-pink-above { margin: 0 3px; }
        #ebayCvrRuleModal .ng-caps { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--gap); }
        #ebayCvrRuleModal .ng-caps > .ng-card { margin: 0 !important; border: 1.5px solid var(--line) !important; border-radius: 14px !important; padding: var(--pad) 12px !important; }
        #ebayCvrRuleModal #ebay-cvr-rule-note { margin-top: 6px; }
        #ebayCvrRuleModal #ebay-cvr-rule-table th:first-child { width: 46% !important; }
        #ebayCvrRuleModal #ebay-cvr-rule-table th:nth-child(3) { width: 20% !important; }

        /* Ads Rule PMT */
        .amz-ng-ads { --a: #0e7490; --b: #06b6d4; }
        .amz-ng-multi { --a: #be185d; --b: #ec4899; }
        #adsRulePmtModal { --w: min(1320px, 97vw); --h: clamp(22px, 3.2vh, 28px); }
        #adsRulePmtModal .modal-body { overflow: hidden; }
        #adsRulePmtModal .arp-pause { border: 1.5px solid var(--line); border-radius: 14px; overflow: hidden; }
        #adsRulePmtModal .arp-pause-head { gap: 10px; padding: 6px 12px; background: #fff; }
        #adsRulePmtModal .arp-pause-head .fw-bold { font-size: 13px; font-weight: 800 !important; }
        #adsRulePmtModal .arp-pause-icon { width: 24px; height: 24px; background: var(--soft); color: var(--acc); font-size: 10px; }
        #adsRulePmtModal .arp-muted { color: var(--mute); }
        #adsRulePmtModal .arp-pause-body { max-height: 27vh; padding: 6px 12px 8px; border-top: 1px solid var(--line); }
        #adsRulePmtModal .arp-pause-table { margin-bottom: 6px !important; }
        #adsRulePmtModal .arp-pause-table td { padding: 2px 5px; }
        #adsRulePmtModal .arp-pause-table .form-control { max-width: none; margin: 0; }
        #adsRulePmtModal .arp-pause-table .badge { padding: 4px 10px; border-radius: 99px; background: var(--soft) !important; color: var(--acc) !important; font-weight: 800; }
        #adsRulePmtModal .pz-del { width: 24px; height: 24px; padding: 0; border: 0; border-radius: 50%; background: none; color: #a3a2b5; font-size: 11px; }
        #adsRulePmtModal .pz-del:hover:not(:disabled) { background: #fee2e2; color: #dc2626; }
        #adsRulePmtModal .arp-body { flex: 1 1 auto; grid-template-columns: 320px minmax(0, 1fr); gap: var(--gap); padding: 0; background: none; }
        #adsRulePmtModal .arp-rules, #adsRulePmtModal .arp-cats { padding: var(--pad) 12px; border: 1.5px solid var(--line); border-radius: 14px; }
        #adsRulePmtModal .arp-section-title { margin-bottom: 6px; font-size: 13px; font-weight: 800; letter-spacing: 0; text-transform: none; color: var(--ink); }
        #adsRulePmtModal .arp-mode-note { margin-bottom: 8px; padding: 5px 10px; border-radius: 10px; }
        #adsRulePmtModal .arp-rule-list { gap: 6px; }
        #adsRulePmtModal .arp-rule { grid-template-columns: 24px 1fr auto; gap: 9px; padding: 7px 9px; border: 1.5px solid var(--line); border-radius: 12px; background: #fcfcfe; }
        #adsRulePmtModal .arp-rule-num { width: 24px; height: 24px; font-weight: 800; }
        #adsRulePmtModal .arp-rule-cond { font-size: 12px; font-weight: 700; color: var(--ink); }
        #adsRulePmtModal .arp-rule-bid { border-radius: 8px; background: var(--soft); color: var(--acc); font-size: 10.5px; font-weight: 700; }
        #adsRulePmtModal .arp-rule-count { min-width: 40px; padding: 0; border: 0; background: none; text-align: right; font-weight: 800; color: var(--ink); }
        #adsRulePmtModal .arp-rule.is-click:hover, #adsRulePmtModal .arp-rule.is-active { box-shadow: none; border-color: var(--acc); }
        #adsRulePmtModal .arp-rule.is-active { background: var(--soft); }
        #adsRulePmtModal .arp-rule-total { margin-top: 0; padding: 7px 12px; border-radius: 12px; background: var(--grad); font-weight: 800; }
        #adsRulePmtModal .arp-toolbar { gap: 8px; margin-bottom: 8px; }
        #adsRulePmtModal .arp-search { flex: 1 1 150px; max-width: 220px; }
        #adsRulePmtModal .arp-search input { padding-left: 28px; }
        #adsRulePmtModal .arp-filter { flex: 0 1 170px; }
        #adsRulePmtModal .arp-bulk { flex: 0 1 270px; width: auto; flex-wrap: nowrap; }
        #adsRulePmtModal .arp-bulk .form-control { min-width: 0; font-size: 12px; }
        #adsRulePmtModal #ads-rule-pmt-apply-all { padding: 0 12px; border-radius: 0 9px 9px 0; font-size: 12px; }
        #adsRulePmtModal #ads-rule-pmt-bench-fill { align-self: center; }
        #adsRulePmtModal .arp-summary { flex: none; margin: 0; padding: 3px 11px; background: var(--soft); color: var(--acc); font-size: 11.5px; font-weight: 800; white-space: nowrap; }
        #adsRulePmtModal .arp-summary:empty, #adsRulePmtModal #ads-rule-pmt-bench-status:empty { display: none; }
        #adsRulePmtModal .arp-table-wrap { border: 0; border-radius: 0; }
        #adsRulePmtModal .arp-table thead th { padding: 5px 6px; background: #fff; color: #8b8aa0; font-size: 10.5px; letter-spacing: .05em; border-bottom: 0; }
        #adsRulePmtModal .arp-table th.arp-sortable:hover { background: #fff; color: var(--acc); }
        #adsRulePmtModal .arp-table th.arp-sortable .arp-sort-ind { color: var(--acc); }
        #adsRulePmtModal .arp-table :is(th, td):not(:first-child) { text-align: center; }
        #adsRulePmtModal .arp-table td { padding: 2px 6px; font-size: 12.5px; }
        #adsRulePmtModal .arp-table td:first-child { font-weight: 600; white-space: normal; }
        #adsRulePmtModal .arp-table tbody tr:hover { background: var(--soft); }
        #adsRulePmtModal .arp-table input.arp-bench { background: #dcfce7; border-color: #86efac; }
        #adsRulePmtModal .arp-table input.arp-default { background: #fef3c7; border-color: #fcd34d; }
        #adsRulePmtModal .ng-status > *, #multiBuyModal .ng-status > * { margin: 0 !important; font-size: 12px; }

        /* Multi Buy */
        #multiBuyModal { --w: 540px; --h: 38px; }
        #multiBuyModal .mb-buy-card > .ng-grow { flex: 1 1 auto; min-width: 0; }
        #multiBuyModal .mb-buy-card { display: flex; align-items: center; gap: 12px; padding: 12px 14px; }
        #multiBuyModal .ng-mb-qty { flex: none; display: grid; place-items: center; width: 40px; height: 40px; border-radius: 12px; background: var(--soft); color: var(--acc); font-size: 18px; font-weight: 800; }
        #multiBuyModal .mb-buy-title { margin: 0; font-size: 14px; font-weight: 800; color: var(--ink); }
        #multiBuyModal .mb-buy-hint { margin: 0; font-size: 11.5px; letter-spacing: 0; text-transform: none; color: var(--mute); }
        #multiBuyModal .input-group { flex: 0 0 150px; width: 150px; }
        #multiBuyModal .input-group .form-control { border-radius: 10px 0 0 10px; font-size: 16px; }
        #multiBuyModal .input-group-text { height: var(--h); padding: 0 12px; border: 1.5px solid var(--line); border-left: 0; border-radius: 0 10px 10px 0; background: var(--soft); color: var(--acc); font-weight: 800; }
        #multiBuyModal .ng-mb-note { margin: 0; font-size: 12px; line-height: 1.5; color: var(--mute); }
        #multiBuyModal #multi-buy-reset { margin-top: 4px; }
        #multiBuyModal #multi-buy-warning { margin: 0 !important; border-radius: 12px !important; font-size: 12px; }
        #multiBuyModal .ng-btn-ghost { padding: 7px 16px; }
        #multiBuyModal .ng-btn-main { padding: 7px 20px; }
        @media (max-width: 900px) {
            #adsRulePmtModal .modal-body { overflow-y: auto; }
            #adsRulePmtModal .arp-body { flex: none; grid-template-columns: 1fr; overflow: visible; }
        }

        /* Category */
        .amz-ng-cat { --a: #b45309; --b: #eab308; }
        #ebayCatModal { --w: 640px; --h: 36px; }
        #ebayCatModal .modal-body { overflow: hidden; }
        #ebay-cat-add-menu { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; gap: var(--gap); }
        #ebay-cat-add-info { flex: none; padding: 9px 12px; border-radius: 12px; background: var(--soft); color: var(--acc); font-size: 13px; font-weight: 800; }
        #ebay-cat-add-info:has(.text-danger) { background: #fff0f2; }
        #ebayCatModal .ng-cat-search { position: relative; flex: none; }
        #ebayCatModal .ng-cat-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #a3a2b5; font-size: 12px; }
        #ebayCatModal #ebay-cat-add-search { padding-left: 32px; background: #fff; }
        #ebay-cat-add-list { flex: 1 1 auto; min-height: 0; overflow-y: auto; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-content: start; gap: 4px 8px; }
        #ebay-cat-add-list > div { grid-column: 1 / -1; padding: 8px; }
        #ebay-cat-add-list .dropdown-divider { display: none; }
        #ebayCatModal .ebay-cat-add-item { min-height: 30px; padding: 5px 10px !important; border-radius: 9px !important; background: #f6f6f9; color: var(--ink); font-size: 12.5px; font-weight: 600; line-height: 1.25; white-space: normal; }
        #ebayCatModal .ebay-cat-add-item:hover:not(:disabled), #ebayCatModal .ebay-cat-add-item:focus-visible { background: var(--soft); color: var(--acc); box-shadow: inset 0 0 0 1.5px var(--acc); }
        #ebayCatModal .ebay-cat-add-item:disabled { opacity: 1; color: #8b8aa0; cursor: not-allowed; }
        #ebayCatModal .ebay-cat-add-item[data-category=""] { order: -1; grid-column: 1 / -1; background: #fff0f2; font-weight: 800; text-align: center; }
        #ebayCatModal .ebay-cat-add-item[data-category=""]:hover:not(:disabled) { background: #fee2e2; box-shadow: inset 0 0 0 1.5px #dc2626; }
        @media (max-width: 560px) { #ebay-cat-add-list { grid-template-columns: 1fr; } }

        /* Decrease Rule / Increase Rule */
        .amz-ng-dec { --a: #e11d48; --b: #f97316; }
        .amz-ng-inc { --a: #059669; --b: #3b82f6; }
        .ng-pr { --w: min(1240px, 97vw); --h: clamp(24px, 3.4vh, 30px); }
        .ng-pr .ng-table { table-layout: fixed; }
        .ng-pr .ng-table td { padding: 6px 5px; }
        .ng-pr .ng-table .form-control, .ng-pr .ng-table .form-select { width: 100%; min-width: 0; max-width: none; margin: 0; font-size: 12px; }
        .ng-pr .ng-table .form-select { padding: 0 22px 0 8px; background-position: right 7px center; background-size: 12px; }
        .ng-pr .ng-table.no-trend :is(th, td):nth-child(6) { display: none; }
        .ng-pr :is(.amz-dec-cond, .amz-inc-cond) { display: flex; flex-direction: column; gap: 3px; }
        .ng-pr :is(.amz-dec-range, .amz-inc-range) { display: flex; gap: 3px; }
        .ng-pr .ng-table :is(.amz-dec-range, .amz-inc-range) input { width: 50%; padding: 0 2px; }
        .ng-pr .ng-table :is(td:first-child, td:nth-child(8), td:last-child) { text-align: center !important; }
        .ng-pr .ng-table td:first-child { color: var(--acc); font-weight: 800; }
        .ng-pr .input-group { flex-wrap: nowrap; }
        .ng-pr .input-group .form-control { border-radius: 9px 0 0 9px; }
        .ng-pr .input-group-text { height: var(--h); padding: 0 8px; border: 1.5px solid var(--line); border-left: 0; border-radius: 0 9px 9px 0; background: var(--soft); color: var(--acc); font-weight: 800; }
        .ng-pr :is(.amz-dec-count, .amz-inc-count) { display: inline-block; min-width: 38px; padding: 2px 9px; border-radius: 99px; background: var(--soft); color: var(--acc); font-weight: 800; }
        .ng-pr .amz-gz-del { width: 26px; height: 26px; padding: 0; border: 0; border-radius: 50%; background: none; color: #a3a2b5; font-size: 12px; }
        .ng-pr .amz-gz-del:hover { background: #fee2e2; color: #dc2626; }
        .ng-pr .ng-pr-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
        .ng-pr .ng-pr-bar .form-check { min-height: 0; font-size: 12.5px; }
        .ng-pr .ng-pr-why .input-group { max-width: 380px; }
        .ng-pr .ng-pr-why .ng-btn { padding: 0 14px; border-radius: 0 9px 9px 0; font-size: 12.5px; }
        .ng-pr .ng-pr-out { margin-top: 8px; font-size: 12px; }
        .ng-pr .ng-pr-out:empty { display: none; }
        @media (max-width: 1000px) { .ng-pr .ng-table { min-width: 960px; } }

        @media (max-width: 1400px) {
            #chStdPrcModal .ch-sp-input { width: 44px; }
            #chStdPrcModal .ch-sp-col { padding-left: 6px; padding-right: 6px; }
            #chStdPrcModal .ch-sp-pie-title { font-size: 12px; }
            #chStdPrcModal .ch-sp-add { padding: 1px 6px; font-size: 10.5px; }
            #chStdPrcModal [data-ch-sp-panel="all"] .ch-sp-pie-legend { column-gap: 8px; }
            #chStdPrcModal [data-ch-sp-panel="all"] .ch-sp-leg-row { gap: 4px; font-size: 10.5px; }
            #chStdPrcModal [data-ch-sp-panel="all"] .ch-sp-leg-pct { min-width: 34px; font-size: 10.5px; }
            #chStdPrcModal #ch-sp-all-tbody { grid-template-columns: repeat(auto-fill, minmax(64px, 1fr)); }
            #chStdPrcModal .ch-sp-margin-badges .badge { padding: 2px 3px; }
            #chStdPrcModal .ch-sp-badge-val { font-size: 11.5px; }
        }
        @media (max-width: 1100px) {
            #chShipSlabModal .ch-ship-cols, #chStdPrcModal .ch-sp-margins, #chStdPrcModal .ch-sp-margins.ng-four { grid-template-columns: 1fr; }
            #chStdPrcModal, #ebayDilGroiModal { --w: 100vw; }
        }
        @media (max-width: 800px) {
            #ebayDilGroiModal .ebay-dg-pies, #ebayCvrRuleModal .ng-caps { grid-template-columns: 1fr; }
            #ebayDilGroiModal .modal-footer { flex-wrap: wrap; }
        }
@endif

@if(($ebayDrawerPart ?? '') === 'script')
        @include('partials.amazon-rule-drawers', ['amzDrawerPart' => 'script'])
        (function() {
            const byId = function(id) { return document.getElementById(id); };
            const all = function(root, sel) { return Array.from(root.querySelectorAll(sel)); };
            function el(tag, cls, html) {
                const e = document.createElement(tag);
                if (cls) e.className = cls;
                if (html) e.innerHTML = html;
                return e;
            }
            function cls(e, c) { if (e) e.className = c; return e; }
            function text(e) { return e ? e.textContent.replace(/\s+/g, ' ').trim() : ''; }

            /** Turn a Bootstrap modal into a right-side drawer. Returns its parts. */
            function drawer(btnId, modalId, theme, icon, title, sub) {
                const m = byId(modalId);
                if (!m) return null;
                const b = byId(btnId);
                if (b) {
                    b.classList.remove('btn-info');
                    b.classList.add('amz-ng-btn', 'amz-ng-' + theme);
                    b.removeAttribute('style');
                    if (!b.querySelector(':scope > i')) b.prepend(el('i', 'fas ' + icon));
                }
                m.classList.add('amz-ng', 'amz-ng-' + theme);
                const d = { m: m, content: m.querySelector('.modal-content'), body: m.querySelector('.modal-body'), foot: m.querySelector('.modal-footer') };
                cls(m.querySelector('.modal-dialog'), 'modal-dialog');
                cls(d.body, 'modal-body');
                const old = m.querySelector('.modal-header');
                const h = old.querySelector('.modal-title');
                d.old = old;
                d.head = el('div', 'ng-head', '<span class="ng-logo"><i class="fas ' + icon + '"></i></span><div class="ng-titles"></div>');
                d.titles = d.head.lastChild;
                d.sub = el('div', 'ng-sub');
                d.sub.textContent = sub;
                old.before(d.head);
                all(old, ':scope > *').forEach(function(c) {
                    if (c === h || c.contains(h)) return;
                    if (c.classList.contains('btn-close')) { cls(c, 'ng-close').innerHTML = '<i class="fas fa-times"></i>'; d.close = c; }
                    d.head.appendChild(c);
                });
                d.title = cls(h, 'ng-title');
                d.title.textContent = title;
                d.titles.append(d.title, d.sub);
                old.remove();
                all(m, 'table').forEach(function(t) { cls(t, 'ng-table'); cls(t.tHead, ''); });
                if (d.foot) {
                    cls(d.foot, 'modal-footer');
                    d.status = el('div', 'ng-status');
                    d.foot.prepend(d.status);
                    const btns = all(d.foot, '.btn');
                    btns.forEach(function(x, i) { cls(x, 'ng-btn ' + (i === btns.length - 1 ? 'ng-btn-main' : 'ng-btn-ghost')); });
                    if (!d.foot.querySelector('[data-bs-dismiss]')) {
                        const c = el('button', 'ng-btn ng-btn-ghost', 'Close');
                        c.type = 'button';
                        c.setAttribute('data-bs-dismiss', 'modal');
                        d.status.after(c);
                    }
                }
                return d;
            }
            function help(d, node, label) {
                if (!node) return;
                const det = el('details', 'ng-help', '<summary></summary><div class="ng-help-pop"></div>');
                det.firstChild.textContent = label || 'How it works';
                det.lastChild.appendChild(node);
                d.foot.prepend(det);
                d.m.addEventListener('hidden.bs.modal', function() { det.open = false; });
                d.m.addEventListener('click', function(e) { if (det.open && !det.contains(e.target)) det.open = false; });
            }
            function helpList(d, sentences) {
                const ul = el('ul');
                sentences.forEach(function(s) { const li = el('li'); li.textContent = s; ul.appendChild(li); });
                help(d, ul);
            }
            function sentences(s) { return s.split(/\.\s+(?=[A-Z0-9])/).map(function(x) { return x.replace(/\.?$/, '.'); }); }
            function status(d, id) { const s = byId(id); if (s) d.status.appendChild(cls(s, '')); }
            function hist(d, id) {
                const w = byId(id);
                if (!w) return;
                w.classList.add('ng-hist');
                cls(w.firstElementChild.firstElementChild, 'ng-label');
                w.lastElementChild.classList.add('ng-hist-canvas');
                d.body.after(w);
            }
            function card(e) { if (e) e.classList.add('ng-card'); return e; }

            /** Deal cards into columns once, as evenly as possible. Cards keep their column afterwards. */
            function stacker(wrap, cards, minW, maxCols) {
                let cols = 0;
                wrap.classList.add('ng-stacks');
                return function() {
                    if (!wrap.clientWidth) return;
                    const n = Math.max(1, Math.min(maxCols, cards.length, Math.floor((wrap.clientWidth + 10) / minW)));
                    if (n === cols) return;
                    cols = n;
                    const focused = wrap.contains(document.activeElement) ? document.activeElement : null;
                    const stacks = [], heights = [];
                    for (let i = 0; i < n; i++) { stacks.push(el('div', 'ng-stack')); heights.push(0); }
                    const rest = all(wrap, ':scope > *').filter(function(c) { return cards.indexOf(c) < 0 && !c.classList.contains('ng-stack'); });
                    wrap.replaceChildren.apply(wrap, stacks.concat(rest));
                    cards.forEach(function(c, i) { stacks[i % n].appendChild(c); });
                    // Measure at full height so a minimized card lands where it would when open.
                    const sizes = cards.map(function(c) {
                        const min = c.classList.contains('is-min');
                        c.classList.remove('is-min');
                        const h = c.offsetHeight + 10;
                        if (min) c.classList.add('is-min');
                        return h;
                    });
                    const order = cards.map(function(c, i) { return i; }).sort(function(a, b) { return sizes[b] - sizes[a]; });
                    const pick = [];
                    order.forEach(function(i) { const k = heights.indexOf(Math.min.apply(null, heights)); pick[i] = k; heights[k] += sizes[i]; });
                    let best = pick.slice(), bestMax = Math.max.apply(null, heights), budget = 20000;
                    heights.fill(0);
                    (function search(j, max) {
                        if (max >= bestMax || --budget < 0) return;
                        if (j === order.length) { bestMax = max; best = pick.slice(); return; }
                        const i = order[j];
                        for (let k = 0; k < n; k++) {
                            const empty = heights[k] === 0;
                            heights[k] += sizes[i]; pick[i] = k;
                            search(j + 1, Math.max(max, heights[k]));
                            heights[k] -= sizes[i];
                            if (empty) break;
                        }
                    })(0, 0);
                    // Left to right by each column's first card, top to bottom in the original order.
                    const groups = stacks.map(function(s, k) { return cards.filter(function(c, i) { return best[i] === k; }); })
                        .filter(function(g) { return g.length; })
                        .sort(function(a, b) { return cards.indexOf(a[0]) - cards.indexOf(b[0]); });
                    groups.forEach(function(g, k) { g.forEach(function(c) { stacks[k].appendChild(c); }); });
                    if (focused) focused.focus({ preventScroll: true });
                };
            }
            function after(name, fn) {
                const orig = window[name];
                if (typeof orig !== 'function') return;
                window[name] = function() { const r = orig.apply(this, arguments); fn.apply(this, arguments); return r; };
            }

            /* ---------- Ship ---------- */
            (function() {
                const d = drawer('ch-ship-slab-btn', 'chShipSlabModal', 'ship', 'fa-truck', 'Ship', '');
                if (!d) return;
                const intro = d.body.querySelector('p');
                d.sub.append.apply(d.sub, Array.from(intro.childNodes));
                intro.remove();
                all(d.m, '.ch-ship-col').forEach(function(col) {
                    card(col);
                    const name = col.children[0], total = col.children[1], pie = col.children[2];
                    cls(name, 'ng-ship-name').removeAttribute('style');
                    const box = el('div');
                    box.append(name, total);
                    pie.appendChild(box);
                    const th = el('th', 'text-end', 'Share');
                    col.querySelector('thead tr').appendChild(th);
                });
                after('chShipRefresh', function() {
                    ['ov', 'al', 'inv'].forEach(function(k) {
                        const leg = {};
                        all(byId('ch-ship-leg-' + k), '.ch-ship-leg-row').forEach(function(r) {
                            leg[r.children[1].textContent] = { color: r.children[0].style.background, pct: r.children[3].textContent };
                        });
                        all(byId('ch-ship-' + k + '-tbody'), 'tr').forEach(function(tr) {
                            const td = el('td', 'text-end ng-share');
                            if (!tr.classList.contains('fw-semibold')) {
                                const s = leg[tr.cells[0].textContent];
                                const sw = el('span', 'ch-ship-swatch');
                                if (s) sw.style.background = s.color;
                                tr.cells[0].prepend(sw);
                                td.textContent = s ? s.pct : '—';
                            }
                            tr.appendChild(td);
                        });
                        const t = byId('ch-ship-' + k + '-total');
                        const p = /^(.+) units · (.+) ship$/.exec(t.textContent);
                        if (p) {
                            const u = el('span');
                            u.textContent = 'ship for ' + p[1] + ' units';
                            t.textContent = p[2];
                            t.appendChild(u);
                        }
                    });
                });
            })();

            /* ---------- Prmt% ---------- */
            (function() {
                // Walmart and eBay 2 OP show this button without a click handler. Leave it as it was.
                if (typeof chPromoHideDilPrmt === 'function' && chPromoHideDilPrmt()) return;
                const d = drawer('ch-promo-dil-vs-prmt-btn', 'chPromoDilVsPrmtModal', 'cvr', 'fa-percent', 'Dil vs PRMT', 'Shared by all marketplaces. Save on any page updates every page.');
                if (!d) return;
                const icon = byId('ch-promo-dil-vs-prmt-btn').querySelector('i');
                if (icon) icon.className = 'fas fa-percent';
                help(d, cls(byId('ch-promo-dil-prmt-help'), ''));
                status(d, 'ch-promo-dil-prmt-status');
                card(d.body.querySelector('.table-responsive'));
                const add = cls(byId('ch-promo-dil-prmt-add-row-btn'), 'ng-add');
                add.parentNode.classList.remove('mt-2');
                cls(byId('ch-promo-dil-prmt-restore-btn'), 'ng-add d-none');
                d.m.querySelector('thead th:last-child').className = 'text-center';
            })();

            /* ---------- 0 Sold ---------- */
            (function() {
                const d = drawer('ch-promo-zero-sold-vs-dil-btn', 'chPromoZeroSoldVsDilModal', 'rev', 'fa-ban', '0 Sold', 'Dil color vs Target GROI% for SKUs with no sales.');
                if (!d) return;
                help(d, cls(byId('ch-promo-zero-sold-dil-help'), ''));
                hist(d, 'ch-promo-zs-hist-wrap');
                status(d, 'ch-promo-zero-sold-dil-status');
                toStatus(d, 'ch-promo-zero-sold-dil-progress');
                card(d.body.querySelector('.table-responsive'));
            })();

            /* ---------- Std prc vs dil ---------- */
            (function() {
                const m = byId('chStdPrcModal');
                if (!m) return;
                const lines = sentences(text(m.querySelector('.ch-sp-sub')));
                const d = drawer('ch-std-prc-btn', 'chStdPrcModal', 'std', 'fa-tags', 'Std prc vs dil', lines[0].replace(/\.$/, ''));
                all(m, '[data-ch-sp-panel="snroicap"] > .small').forEach(function(x) { lines.push(text(x)); x.remove(); });
                lines.push('Click a colored dot for daily history. Hover a panel title for details about that rule.');
                helpList(d, lines);
                status(d, 'ch-sp-status');
                hist(d, 'ch-sp-hist-wrap');
                all(m, '.ch-sp-margin').forEach(card);
                if (all(m, '.ch-sp-margin').length > 3) {
                    m.querySelector('.ch-sp-margins').classList.add('ng-four');
                    all(m, '.ch-sp-margin > div > div:first-child').forEach(function(l) {
                        if (!l.title) l.title = text(l);
                        l.textContent = text(l).replace('Projected with ', 'Proj. ').replace(' Sales Data', '');
                    });
                }
                const panels = all(m, '.ch-sp-col').filter(function(p) { return p.style.display !== 'none'; });
                panels.forEach(function(p) {
                    card(p);
                    const head = p.querySelector('.ch-sp-col-head');
                    const cv = p.querySelector('.ch-sp-pie-canvas');
                    const bar = el('div', 'ng-dist');
                    bar.id = cv.firstElementChild.id;
                    cv.replaceWith(bar);
                    const leg = p.querySelector('.ch-sp-pie-legend');
                    if (p.querySelector('tbody') && p.getAttribute('data-ch-sp-panel') !== 'all') head.insertBefore(leg, head.lastElementChild);
                    const add = p.querySelector('.ch-sp-add');
                    if (add) {
                        add.title = text(add);
                        add.setAttribute('aria-label', add.title);
                        cls(add, 'ng-add ch-sp-add').innerHTML = '<i class="fas fa-plus"></i> Add';
                        head.insertBefore(add, head.lastElementChild);
                    }
                    const opts = p.querySelector(':scope > .d-flex');
                    if (opts) cls(opts, 'ng-opts');
                    if (opts && opts.querySelector('#ch-sp-review-max')) {
                        opts.firstElementChild.title = 'Max reviews';
                        opts.firstElementChild.textContent = 'Max';
                        opts.classList.add('ng-opts-head');
                        head.insertBefore(opts, leg);
                    }
                    all(p, 'th').forEach(function(th) {
                        if (th.textContent === 'Cap SNROI %') { th.title = th.textContent; th.textContent = 'Cap %'; }
                        if (p.getAttribute('data-ch-sp-panel') === 'all') th.textContent = th.cellIndex ? 'SKUs' : 'Total Disc %';
                    });
                });
                const zs = byId('ch-sp-zs-count');
                if (zs) zs.parentNode.style.display = 'none'; // The legend below shows the same count.
                const layout = stacker(m.querySelector('.ch-sp-cols'), panels, 295, 4);

                chStdLegend = function(sel, slices, counts, chart, money) {
                    const box = document.querySelector(sel);
                    const total = slices.reduce(function(sum, s) { return sum + (counts[s.key] || 0); }, 0);
                    const cells = box ? all(box.closest('.ch-sp-col'), 'tbody .ch-sp-count') : [];
                    let html = '';
                    slices.forEach(function(s, i) {
                        const n = counts[s.key] || 0;
                        chStdHistLive[chart + ':' + s.key] = money ? Math.round(Number(money[s.key]) || 0) : n;
                        if (chart === 'all' && s.key === 'roi' && !chStdUsesRoi()) return;
                        const third = '<span class="ch-sp-leg-pct">' + (money ? chStdMoney(money[s.key]) : (total > 0 ? Math.round((n / total) * 100) : 0) + '%') + '</span>';
                        const dot = '<button type="button" class="ch-sp-hist-dot" data-chart="' + chStdEsc(chart) + '" data-band="' + chStdEsc(s.key) + '" data-label="' + chStdEsc(s.label) + '" data-color="' + chStdEsc(s.color) + '" style="background:' + s.color + ';" title="' + chStdEsc(s.label) + ' daily history"></button>';
                        if (i < cells.length) cells[i].innerHTML = dot + '<span class="ng-n">' + n + '</span>' + third;
                        else html += '<div class="ch-sp-leg-row"' + (money ? '' : ' title="' + chStdEsc(s.label) + ': ' + n + ' · ' + (total > 0 ? Math.round((n / total) * 100) : 0) + '%"') + '>' + dot + '<span>' + chStdEsc(s.label) + '</span><strong>' + n + '</strong>' + third + '</div>';
                    });
                    if (box) box.innerHTML = html;
                };
                chStdDrawBars = function(jobs) {
                    jobs.forEach(function(job) {
                        const bar = byId(job.id);
                        if (!bar) return;
                        const total = job.slices.reduce(function(sum, s) { return sum + Math.max(0, job.counts[s.key] || 0); }, 0);
                        bar.innerHTML = job.slices.map(function(s) {
                            const n = job.counts[s.key] || 0;
                            return n > 0 ? '<i style="flex-grow:' + n + ';background:' + s.color + '" title="' + chStdEsc(s.label) + ': ' + n + ' · ' + Math.round((n / total) * 100) + '%"></i>' : '';
                        }).join('');
                    });
                };
                after('chStdRefresh', layout);
                m.addEventListener('shown.bs.modal', function() { setTimeout(layout, 0); });
                window.addEventListener('resize', layout);
            })();

            /* ---------- Sprc Dil ---------- */
            (function() {
                const m = byId('ebayDilGroiModal');
                if (!m) return;
                const master = m.querySelector('.modal-title a');
                const d = drawer('ebay-dil-groi-btn', 'ebayDilGroiModal', 'dil', 'fa-sliders-h', 'Sprc Dil', 'Dil vs Target SNROI');
                if (master) { cls(master, 'ng-link').innerHTML = 'Master <i class="fas fa-external-link-alt ms-1" style="font-size:10px;"></i>'; d.titles.after(master); }
                hist(d, 'ebay-dg-hist-wrap');
                status(d, 'ebay-dil-groi-model-note');
                status(d, 'ebay-dil-groi-status');
                all(m, '.ebay-dg-pie-wrap').forEach(card);
                if (all(m, '.ebay-dg-pie-wrap').length === 1) m.querySelector('.ebay-dg-pies').classList.add('ng-one');
                const rules = m.querySelector('.ebay-dg-rules');
                help(d, cls(rules, 'ebay-dg-rules'), 'Rules');

                // Each rule gets its own card.
                const grid = m.querySelector('.ebay-dg-grid');
                const nodes = [];
                const collect = function(x) {
                    if (x.classList.contains('ebay-dg-clearance-wrap')) nodes.push.apply(nodes, Array.from(x.children));
                    else nodes.push(x);
                };
                if (grid) {
                    all(grid, '.ebay-dg-card').forEach(function(c) { Array.from(c.children).forEach(collect); });
                } else {
                    // Pages with the single-list layout: the Diff inputs sit inside the written rules.
                    const panel = m.querySelector('.ebay-dg-panel-tables');
                    nodes.push(cls(panel.querySelector('.ebay-dg-panel-head'), 'ebay-dg-card-title'));
                    Array.from(panel.querySelector('.ebay-dg-panel-body').children).forEach(collect);
                    const diff = rules && rules.querySelector('.ebay-diff-adj-input');
                    if (diff) {
                        const li = diff.closest('li');
                        const row = el('div', 'small ebay-dg-diffrow');
                        while (li.firstChild) row.appendChild(li.firstChild);
                        nodes.push(el('div', 'ebay-dg-rules-title', 'Diff rule'), row);
                        li.innerHTML = '<strong>When</strong> the <strong>Diff</strong> column is above the threshold in the <strong>Diff rule</strong> box: add its points to the Target SNROI.';
                    }
                }
                const cards = [];
                let cur = null, title = null;
                nodes.forEach(function(x) {
                    if (x.matches('.ebay-dg-card-title, .ebay-dg-rules-title')) {
                        cur = el('div', 'ebay-dg-card ng-card');
                        cards.push(cur);
                        title = x;
                        x.classList.remove('d-flex', 'justify-content-between', 'align-items-center');
                        let label = x.querySelector(':scope > span');
                        if (!label) { label = el('span'); x.prepend(label); while (label.nextSibling) label.appendChild(label.nextSibling); }
                        const ic = label.querySelector('i');
                        if (ic) ic.remove();
                        const full = text(label);
                        label.textContent = full.split(' — ')[0];
                        if (label.textContent !== full) x.title = full + (x.title ? '. ' + x.title : '');
                        if (full === 'Ageing Rule') label.textContent = 'Ageing Rule (days)';
                    }
                    if (!cur) return;
                    const add = x.matches('button') ? x : (x === title ? x.querySelector('button') : null);
                    if (add) {
                        add.title = text(add);
                        add.setAttribute('aria-label', add.title);
                        cls(add, 'ng-add ebay-dg-add-btn').innerHTML = '<i class="fas fa-plus"></i> Add';
                        title.appendChild(add);
                        if (add === x) return;
                    }
                    if (x.matches('.small.text-muted')) {
                        const info = el('i', 'fas fa-info-circle ng-info');
                        info.title = text(x);
                        title.firstElementChild.appendChild(info);
                        if (rules) { const li = el('li'); li.innerHTML = '<strong>' + text(title.firstElementChild) + ':</strong> ' + x.innerHTML; rules.appendChild(li); }
                        return;
                    }
                    cur.appendChild(x);
                });
                cls(byId('ebay-dg-clearance-block'), '');
                cards.forEach(function(c) { all(c, 'th').forEach(function(th) {
                    const short = { 'Target SNROI%': 'SNROI%', 'CVR% From': 'From', 'CVR% To': 'To', 'LMP reduce %': 'Reduce %', 'Adj SNROI': 'Adj', 'From (days)': 'From', 'To (days)': 'To' }[text(th)];
                    if (short) { if (!th.title) th.title = text(th); th.textContent = short; }
                }); });
                const cols = m.querySelector('.ebay-dg-cols');
                const wrap = el('div', 'ebay-dg-grid');
                cards.forEach(function(c) { wrap.appendChild(c); });
                cols.replaceWith(wrap);
                // Pages with fewer rules use a narrower drawer.
                const maxCols = cards.length <= 4 ? 2 : 3;
                if (maxCols === 2) m.style.setProperty('--w', '1000px');
                const layout = stacker(wrap, cards, 390, maxCols);
                m.addEventListener('shown.bs.modal', function() { setTimeout(layout, 0); });
                window.addEventListener('resize', layout);
            })();

            /* ---------- CVR Price Rule ---------- */
            (function() {
                const m = byId('ebayCvrRuleModal');
                if (!m) return;
                const intro = text(m.querySelector('.modal-header .text-muted'));
                const d = drawer('ebay-cvr-rule-btn', 'ebayCvrRuleModal', 'rule', 'fa-chart-line', 'CVR Price Rule', 'Price change % by how CVR L30 compares with LT O CVR.');
                helpList(d, sentences(intro));
                d.foot.querySelector('.ng-help-pop').appendChild(byId('ebay-cvr-rule-note'));
                ['ebay-cvr-onoff-box', 'ebay-cvr-band-box', 'ebay-cvr-cap-box', 'ebay-cvr-ucap-box'].forEach(function(id) { card(byId(id)); });
                const t = byId('ebay-cvr-rule-table');
                const w = el('div', 'ng-card');
                t.before(w);
                w.appendChild(t);
                const caps = el('div', 'ng-caps');
                w.after(caps);
                ['ebay-cvr-cap-box', 'ebay-cvr-ucap-box'].forEach(function(id) { if (byId(id)) caps.appendChild(byId(id)); });
            })();

            /** The Ads Rule PMT and Multi Buy windows have their own frame. Give them the standard one drawer() expects. */
            function reframe(id) {
                const m = byId(id);
                if (!m) return null;
                const c = cls(m.querySelector('.modal-content'), 'modal-content');
                c.removeAttribute('style');
                const h = cls(c.querySelector('.arp-header'), 'modal-header');
                h.removeAttribute('style');
                const t = h.querySelector('h5');
                const sub = text(h.querySelector('.arp-subtitle'));
                t.classList.add('modal-title');
                const sw = h.querySelector('.arp-switch');
                if (sw) h.prepend(cls(sw, 'form-check form-switch sprice-rule-sw-single'));
                h.appendChild(h.querySelector('.btn-close'));
                const foot = cls(c.querySelector('.arp-footer'), 'modal-footer');
                const body = el('div', 'modal-body');
                h.after(body);
                while (body.nextElementSibling && body.nextElementSibling !== foot) body.appendChild(body.nextElementSibling);
                return { m: m, body: body, sub: sub };
            }
            function toStatus(d, id) { const s = byId(id); if (s) d.status.appendChild(s); }

            /* ---------- Ads Rule PMT ---------- */
            (function() {
                const f = reframe('adsRulePmtModal');
                if (!f) return;
                const d = drawer('ads-rule-pmt-btn', 'adsRulePmtModal', 'ads', 'fa-bullhorn', 'Ads Rule PMT', f.sub);
                byId('ads-rule-pmt-btn').classList.remove('btn-primary');
                const note = f.m.querySelector('#arp-pause-head .me-auto > .arp-muted');
                const saved = byId('arp-pause-add').nextElementSibling;
                helpList(d, sentences(text(note)).concat([text(saved)]));
                note.remove();
                saved.remove();
                cls(byId('arp-pause-add'), 'ng-add').removeAttribute('style');
                byId('arp-pause-rows').closest('table').classList.add('arp-pause-table');
                f.m.querySelector('#ads-rule-pmt-body').closest('table').classList.add('arp-table');
                cls(byId('ads-rule-pmt-apply-all'), 'ng-btn ng-btn-ghost');
                cls(byId('ads-rule-pmt-bench-fill'), 'ng-add');
                d.status.after(byId('ads-rule-pmt-summary'));
                toStatus(d, 'ads-rule-pmt-bench-status');
                toStatus(d, 'ads-rule-pmt-error');
            })();

            /* ---------- Multi Buy ---------- */
            (function() {
                const f = reframe('multiBuyModal');
                if (!f) return;
                const d = drawer('multi-buy-btn', 'multiBuyModal', 'multi', 'fa-tags', 'Multi Buy Rule', f.sub);
                byId('multi-buy-btn').classList.remove('btn-success');
                const inner = f.body.firstElementChild;
                all(inner, '.mb-buy-card').forEach(function(c) {
                    const input = c.querySelector('input');
                    const title = c.querySelector('.mb-buy-title');
                    const hint = c.querySelector('.mb-buy-hint');
                    const qty = el('span', 'ng-mb-qty');
                    qty.textContent = input.id.slice(-1);
                    qty.setAttribute('aria-hidden', 'true');
                    input.setAttribute('aria-label', text(title) + ' discount %');
                    hint.textContent = 'Default ' + input.getAttribute('data-default') + '%';
                    const box = el('div', 'ng-grow');
                    box.append(title, hint);
                    c.prepend(qty, box);
                    f.body.appendChild(card(c));
                });
                f.body.appendChild(cls(inner.querySelector('.text-muted'), 'ng-mb-note'));
                f.body.appendChild(byId('multi-buy-warning'));
                f.body.appendChild(cls(byId('multi-buy-reset'), 'ng-add'));
                toStatus(d, 'multi-buy-status');
                toStatus(d, 'multi-buy-error');
                inner.remove();
            })();

            /* ---------- Category: the dropdown becomes a drawer ---------- */
            (function() {
                const b = byId('ebay-cat-add-btn'), menu = byId('ebay-cat-add-menu');
                if (!b || !menu) return;
                b.removeAttribute('data-bs-toggle');
                b.removeAttribute('data-bs-auto-close');
                b.removeAttribute('aria-expanded');
                b.classList.remove('btn-warning', 'fw-bold');
                const m = el('div', 'modal fade', '<div class="modal-dialog"><div class="modal-content">'
                    + '<div class="modal-header"><h5 class="modal-title" id="ebayCatModalLabel"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>'
                    + '<div class="modal-body"></div>'
                    + '<div class="modal-footer"><button type="button" class="btn" data-bs-dismiss="modal">Close</button></div></div></div>');
                m.id = 'ebayCatModal';
                m.tabIndex = -1;
                m.setAttribute('aria-hidden', 'true');
                m.setAttribute('aria-labelledby', 'ebayCatModalLabel');
                document.body.appendChild(m);
                const d = drawer('ebay-cat-add-btn', 'ebayCatModal', 'cat', 'fa-plus', 'Category', 'Set the category of the ticked SKUs. PMT BID follows it.');
                d.status.textContent = 'Click a category to save it on the ticked SKUs.';
                cls(menu, '').removeAttribute('style');
                cls(byId('ebay-cat-add-info'), '');
                const search = cls(byId('ebay-cat-add-search'), 'form-control');
                const box = el('div', 'ng-cat-search', '<i class="fas fa-search"></i>');
                search.before(box);
                box.appendChild(search);
                card(byId('ebay-cat-add-list'));
                d.body.appendChild(menu);
                const modal = function() { return bootstrap.Modal.getOrCreateInstance(m); };
                b.ebayCatClose = function() { modal().hide(); };
                b.addEventListener('click', function() {
                    b.dispatchEvent(new Event('show.bs.dropdown')); // fills the list
                    modal().show();
                });
                m.addEventListener('shown.bs.modal', function() { search.focus(); });
            })();
@if(!empty($ebayDrawerPriceRules))

            /* ---------- Decrease Rule / Increase Rule ---------- */
            [['dec', 'amzDecRuleModal', 'Decrease', 'fa-arrow-down', 'minus'], ['inc', 'amzIncRuleModal', 'Increase', 'fa-arrow-up', 'plus']].forEach(function(r) {
                const id = function(k) { return byId('amz-' + r[0] + '-' + k); };
                const m = byId(r[1]), b = id('rule-btn');
                if (!m || !b) return;
                const style = m.previousElementSibling;
                if (style && style.tagName === 'STYLE') style.remove();
                b.firstChild.textContent = ' ' + r[2] + ' Rule ';
                const h = cls(m.querySelector('.amz-gz-head'), 'modal-header');
                const t = cls(h.querySelector('h5'), 'modal-title');
                const close = h.querySelector('.btn-close');
                h.replaceChildren(t, close);
                all(m, '.modal-footer button').forEach(function(x) { x.classList.add('btn'); });
                id('save-fill').textContent = 'Save & fill S PRC';
                const d = drawer(b.id, r[1], r[0], r[3], r[2] + ' Rule', 'SKUs that match a rule get S PRC = Price ' + r[4] + ' the %. The first matching rule from the top wins.');
                m.classList.add('ng-pr');
                const table = id('table');
                const wrap = el('div', 'ng-card table-responsive');
                table.before(wrap);
                wrap.appendChild(table);
                const bar = el('div', 'ng-pr-bar');
                wrap.after(bar);
                const add = cls(id('add'), 'ng-add');
                add.innerHTML = '<i class="fas fa-plus"></i> Add rule';
                const only = cls(id('only-shown').parentNode, 'form-check form-switch');
                only.querySelector('label').removeAttribute('style');
                bar.append(add, only);
                const why = cls(id('why-box'), 'ng-card ng-pr-why');
                const row = el('div', 'ng-row');
                row.style.flexWrap = 'wrap';
                const label = cls(why.firstElementChild, 'ng-label');
                label.removeAttribute('style');
                label.textContent = 'Why is a SKU filled or skipped?';
                const group = why.querySelector('.input-group');
                group.removeAttribute('style');
                id('why-sku').removeAttribute('style');
                cls(id('why-btn'), 'ng-btn ng-btn-ghost').removeAttribute('style');
                row.append(label, group);
                why.prepend(row);
                cls(id('why-out'), 'ng-pr-out').removeAttribute('style');
                const note = cls(id('note'), '');
                note.removeAttribute('style');
                const old = note.parentNode;
                help(d, note);
                old.remove();
            });
@endif
        })();
@endif
