{{--
  Channel-independent Dil vs PRMT / CVR vs CPN + PRMT% / CPN% / Appr / DSC% / Push Prc / sprice ?
  Data stored on each channel's *_data_view.value with Amazon-format keys
  (PEF_PRMT_PCT, PEF_CPN_PCT, PEF_DSC_PCT, PEF_APPR, PUSH_PRC_STATUS, PUSH_PRC_VALUE, PUSH_PRC_PUSHED_AT).
  eBay1 → ebay_data_view  |  eBay2 → ebay_two_data_views  |  eBay3 → ebay3_data_view
  Include: css | buttons | modals | script | all  + channelPromoChannel key.
--}}
@php
    $channelPromoPart = $channelPromoPart ?? 'all';
    $channelPromoChannel = $channelPromoChannel ?? 'ebay1';
    // CVR vs CPN / CVR Disc button, modal, and column are off on every channel page.
    $channelPromoHideCvrCpn = true;
    $channelPromoHidePushCpn = !empty($channelPromoHidePushCpn);
    $channelPromoShowZeroSoldRules = !empty($channelPromoShowZeroSoldRules);
    $channelPromoShowGtSoldRules = !empty($channelPromoShowGtSoldRules);
    $channelPromoUsesSprcDil = in_array($channelPromoChannel, ['ebay1', 'ebay2', 'ebay3', 'temu', 'temu2', 'temu3', 'macys', 'macy', 'purchasing_power', 'wayfair', 'reverb', 'doba', 'doba_withoutship', 'aliexpress', 'shein', 'faire', 'tiktok', 'tiktok2', 'shopify_b2c', 'shopify_b2b', 'bestbuy', 'newegg', 'topdawg', 'fb_marketplace', 'pls', 'mercari_wship', 'mercari_woship', 'depop', 'vinted', 'instagram', 'alibaba'], true);
    $channelPromoShowSaleUi = in_array($channelPromoChannel, ['ebay1', 'ebay2', 'ebay3'], true);
    $channelPromoShowZeroSoldDilRule = !$channelPromoUsesSprcDil;
    $channelPromoZeroSoldDilColorSlabs = true;
    $channelPromoShowCvrUpDn = in_array($channelPromoChannel, ['temu', 'temu2', 'temu3'], true) && empty($channelPromoUsesSprcDil);
    $channelPromoZeroSoldMinRoi = $channelPromoChannel === 'shopify_b2c';
    $channelPromoZeroSoldSoldLabel = $channelPromoChannel === 'shopify_b2c' ? 'B2C L30' : 'L30';
    $channelPromoHideDilPrmt = in_array($channelPromoChannel, ['shopify_b2c', 'shopify_b2b', 'macys', 'macy', 'purchasing_power', 'wayfair', 'reverb', 'doba', 'doba_withoutship', 'aliexpress', 'shein', 'faire', 'tiktok', 'tiktok2', 'bestbuy', 'newegg', 'topdawg', 'fb_marketplace', 'pls', 'depop', 'vinted', 'instagram', 'alibaba'], true);
    $channelPromoUsesAmazonDilPrmt = in_array($channelPromoChannel, ['tiktok', 'tiktok2', 'fb_marketplace'], true);
    $channelPromoUsesAmazonCvrDisc = false;
    $channelPromoPageReloadPushEnabled = \App\Http\Controllers\MarketPlace\ChannelPromoPricingController::isPageReloadPushEnabled($channelPromoChannel);
    // Wayfair never pushes by itself from the page. The server pushes once a day (12:00 AM PT)
    // and the "Push now" button pushes on demand.
    $channelPromoManualPushOnly = strtolower((string) $channelPromoChannel) === 'wayfair';
    if ($channelPromoManualPushOnly) {
        $channelPromoPageReloadPushEnabled = false;
    }
    $channelPromoIgnoreNegSnroi = \App\Http\Controllers\MarketPlace\ChannelPromoPricingController::ignoreNegativeSnroiPush($channelPromoChannel);
    $channelPromoTakehome = ($channelPromoPart === 'script' || $channelPromoPart === 'all')
        ? \App\Models\MarketplacePercentage::takeHomeForPromoChannel($channelPromoChannel)
        : 1.0;
@endphp

@if($channelPromoPart === 'css' || $channelPromoPart === 'all')
        @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'css'])
        @include('partials.channel-ship-slabs', ['channelShipPart' => 'css'])
        /* Dil vs PRMT / CVR vs CPN — channel promo (ch-promo-*) */
        .ch-pef-promo-cell {
            font-size: inherit;
            font-weight: 600;
            color: #64748b;
        }
        .ch-pef-promo-cell.has-val { color: #0f172a; }
        .tabulator-row .tabulator-cell[tabulator-field="prmt_pct"] {
            cursor: default !important;
        }
        .tabulator-row .tabulator-cell[tabulator-field="prmt_pct"],
        .tabulator-row .tabulator-cell[tabulator-field="zero_sold_prmt"],
        .tabulator-row .tabulator-cell[tabulator-field="gt_sold_pct"],
        .tabulator-row .tabulator-cell[tabulator-field="sale_event"],
        .tabulator-row .tabulator-cell[tabulator-field="push_prmt"],
        .tabulator-row .tabulator-cell[tabulator-field="cpn_pct"],
        .tabulator-row .tabulator-cell[tabulator-field="zero_sold"],
        .tabulator-row .tabulator-cell[tabulator-field="push_cpn"],
        .tabulator-row .tabulator-cell[tabulator-field="push_std_prc"],
        .tabulator-row .tabulator-cell[tabulator-field="dsc"],
        .tabulator-row .tabulator-cell[tabulator-field="appr"] {
            padding: 2px 4px !important;
        }
        @keyframes ch-promo-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        .ebay-push-std-prc-btn .fa-spinner,
        .ch-promo-push-prc-btn .fa-spinner,
        .ch-promo-sale-event-btn .fa-spinner,
        .ch-promo-push-prmt-btn .fa-spinner,
        .ch-promo-push-cpn-col-btn .fa-spinner,
        .ch-promo-push-cpn-queue-btn .fa-spinner {
            display: inline-block !important;
            animation: ch-promo-spin 0.75s linear infinite !important;
        }
        .ch-promo-col-del {
            border: none;
            background: none;
            cursor: pointer;
            color: #dc3545;
            padding: 0;
            line-height: 1;
            margin-left: 3px;
            font-size: 11px;
            vertical-align: middle;
        }
        .ch-promo-col-del:hover,
        .ch-promo-col-del:focus {
            color: #a71d2a;
        }
        .ch-promo-header-with-del {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
            line-height: 1.15;
        }
        #ch-promo-dil-prmt-table .ch-promo-dil-prmt-input,
        #ch-promo-zero-sold-prmt-table .ch-promo-dil-prmt-input,
        #ch-promo-dil-sgroi-table .ch-promo-dil-sgroi-input,
        #ch-promo-gt-sold-prc-table .ch-promo-gt-sold-pct-input,
        #ch-promo-cvr-cpn-table .ch-promo-cvr-cpn-input,
        #ch-promo-prmt-menu-btn,
        #ch-promo-dil-vs-prmt-btn,
        #ch-promo-dil-vs-sgroi-btn {
            background: #198754;
            border-color: #198754;
            color: #fff;
        }
        #ch-promo-prmt-menu-btn:hover,
        #ch-promo-prmt-menu-btn:focus,
        #ch-promo-prmt-menu-btn.show,
        #ch-promo-dil-vs-prmt-btn:hover,
        #ch-promo-dil-vs-prmt-btn:focus,
        #ch-promo-dil-vs-sgroi-btn:hover,
        #ch-promo-dil-vs-sgroi-btn:focus,
        #ch-promo-zero-sold-menu-btn:hover,
        #ch-promo-zero-sold-menu-btn:focus,
        #ch-promo-zero-sold-menu-btn.show {
            background: #157347;
            border-color: #146c43;
            color: #fff;
        }
        #ch-promo-zero-sold-menu-btn {
            background: #198754;
            border-color: #198754;
            color: #fff;
        }
        #ch-promo-gt-sold-rule-btn {
            background: #4f46e5;
            border-color: #4f46e5;
            color: #fff;
        }
        #ch-promo-gt-sold-rule-btn:hover,
        #ch-promo-gt-sold-rule-btn:focus {
            background: #4338ca;
            border-color: #4338ca;
            color: #fff;
        }
        #ch-promo-gt-sold-prc-table .ch-promo-gt-sold-dir-select {
            min-width: 108px;
        }
        .ch-cvr-discount-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 3px;
            color: #20c997;
            font-weight: 700;
            font-size: 12px;
            line-height: 1.2;
            white-space: nowrap;
        }
        .ch-cvr-discount-badge.is-zero {
            color: #adb5bd;
            font-weight: 600;
        }
        #ch-promo-cpn-menu-btn,
        #ch-promo-cvr-vs-cpn-btn {
            background: #20c997;
            border-color: #20c997;
            color: #fff;
        }
        #ch-promo-cpn-menu-btn:hover,
        #ch-promo-cpn-menu-btn:focus,
        #ch-promo-cpn-menu-btn.show,
        #ch-promo-cvr-vs-cpn-btn:hover,
        #ch-promo-cvr-vs-cpn-btn:focus {
            background: #1aa179;
            border-color: #1aa179;
            color: #fff;
        }
        #ch-promo-zero-sold-vs-dil-btn {
            background: #e83e8c;
            border-color: #e83e8c;
            color: #fff;
        }
        #ch-promo-zero-sold-vs-dil-btn:hover,
        #ch-promo-zero-sold-vs-dil-btn:focus {
            background: #d63384;
            border-color: #d63384;
            color: #fff;
        }
        .ch-zero-sold-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 12px;
            line-height: 1.2;
            white-space: nowrap;
        }
        .ch-zero-sold-badge.is-empty {
            color: #adb5bd;
            font-weight: 600;
        }
        #ch-promo-sprice-recalc-btn {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }
        #ch-promo-sprice-recalc-btn:hover,
        #ch-promo-sprice-recalc-btn:focus {
            background: #0b5ed7;
            border-color: #0a58ca;
            color: #fff;
        }
        #ch-promo-sprice-recalc-btn:disabled,
        #ch-promo-sprice-vs-tpromo-btn:disabled {
            opacity: 0.65;
        }
        @if(!empty($channelPromoShowCvrUpDn))
        @include('partials.cvr-up-dn', ['cvrUpDnPart' => 'css', 'cvrUpDnChannel' => $channelPromoChannel])
        @endif
        .ch-promo-reload-push-switch {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 0 0 auto;
            white-space: nowrap;
            padding: 4px 10px 4px 12px;
            border: 1px solid #86efac;
            border-radius: 999px;
            background: #f0fdf4;
            font-size: 12px;
            font-weight: 700;
            color: #15803d;
            line-height: 1.2;
            cursor: pointer;
            user-select: none;
            margin: 0;
        }
        .ch-promo-reload-push-switch.is-off {
            border-color: #cbd5e1;
            background: #f8fafc;
            color: #64748b;
        }
        .ch-promo-reload-push-switch .ch-promo-reload-push-text {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .ch-promo-reload-push-switch .ch-promo-reload-push-state {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #16a34a;
        }
        .ch-promo-reload-push-switch.is-off .ch-promo-reload-push-state {
            color: #94a3b8;
        }
        .ch-promo-reload-push-switch > input[type="checkbox"] {
            appearance: none;
            -webkit-appearance: none;
            position: relative !important;
            float: none !important;
            left: auto !important;
            margin: 0 !important;
            flex: 0 0 36px;
            width: 36px;
            height: 20px;
            border: 0;
            border-radius: 999px;
            background: #86efac;
            box-shadow: inset 0 0 0 1px #4ade80;
            cursor: pointer;
        }
        .ch-promo-reload-push-switch.is-off > input[type="checkbox"] {
            background: #cbd5e1;
            box-shadow: inset 0 0 0 1px #94a3b8;
        }
        .ch-promo-reload-push-switch > input[type="checkbox"]::after {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .25);
            transition: left .15s ease;
        }
        .ch-promo-reload-push-switch > input[type="checkbox"]:checked::after {
            left: 18px;
        }
        .ch-promo-reload-push-cluster {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 1 1 auto;
            min-width: 0;
            max-width: 100%;
        }
        .ch-promo-reload-push-progress {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex: 1 1 180px;
            min-width: 160px;
            max-width: 460px;
            padding: 4px 10px;
            border: 1px solid #bfdbfe;
            border-radius: 999px;
            background: #eff6ff;
            font-size: 11px;
            font-weight: 700;
            color: #1d4ed8;
            line-height: 1.2;
        }
        .ch-promo-reload-push-progress.is-busy {
            border-color: #93c5fd;
        }
        .ch-promo-reload-push-progress.is-done {
            border-color: #86efac;
            background: #f0fdf4;
            color: #15803d;
        }
        .ch-promo-reload-push-progress.is-fail {
            border-color: #fcd34d;
            background: #fffbeb;
            color: #b45309;
        }
        .ch-promo-reload-push-progress-track {
            flex: 1 1 72px;
            height: 8px;
            min-width: 64px;
            border-radius: 999px;
            background: #bfdbfe;
            overflow: hidden;
        }
        .ch-promo-reload-push-progress-track > span {
            display: block;
            height: 100%;
            width: 0;
            background: #3b82f6;
            border-radius: 999px;
            transition: width .25s ease;
        }
        .ch-promo-reload-push-progress.is-done .ch-promo-reload-push-progress-track > span {
            background: #22c55e;
        }
        .ch-promo-reload-push-progress.is-fail .ch-promo-reload-push-progress-track > span {
            background: linear-gradient(90deg, #22c55e 70%, #f59e0b 100%);
        }
        .ch-promo-reload-push-progress-pct {
            flex: 0 0 auto;
            min-width: 2.4em;
            text-align: right;
        }
        .ch-promo-reload-push-progress-msg {
            flex: 0 1 auto;
            min-width: 0;
            max-width: 16rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-weight: 600;
            color: #64748b;
        }
        .ch-promo-reload-push-progress.is-done .ch-promo-reload-push-progress-msg {
            color: #15803d;
        }
        .ch-promo-reload-push-progress-cancel {
            display: none;
            flex: 0 0 auto;
            padding: 0 6px;
            border: 1px solid #fca5a5;
            border-radius: 999px;
            background: #fff;
            color: #dc2626;
            font-size: 10px;
            font-weight: 800;
            line-height: 16px;
            cursor: pointer;
        }
        .ch-promo-reload-push-progress.is-busy .ch-promo-reload-push-progress-cancel {
            display: inline-block;
        }
        #ch-promo-sprice-vs-tpromo-btn {
            background: #0d6efd;
            border-color: #0d6efd;
            color: #fff;
        }
        #ch-promo-sprice-vs-tpromo-btn:hover,
        #ch-promo-sprice-vs-tpromo-btn:focus {
            background: #0b5ed7;
            border-color: #0a58ca;
            color: #fff;
        }
        #ch-promo-sprice-vs-tpromo-del-btn {
            background: #dc3545;
            border-color: #dc3545;
            color: #fff;
        }
        #ch-promo-sprice-vs-tpromo-del-btn:hover,
        #ch-promo-sprice-vs-tpromo-del-btn:focus {
            background: #bb2d3b;
            border-color: #b02a37;
            color: #fff;
        }
        #ch-promo-sprice-vs-tpromo-del-btn:disabled {
            opacity: 0.65;
        }
        #ch-promo-zero-sold-vs-dil-btn {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }
        #ch-promo-zero-sold-vs-dil-btn:hover,
        #ch-promo-zero-sold-vs-dil-btn:focus {
            background: #0d9488;
            border-color: #0f766e;
            color: #fff;
        }
        #ch-promo-zero-sold-vs-dil-btn:disabled {
            opacity: 0.65;
        }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-wrap {
            display: flex;
            align-items: center;
            gap: 14px;
            margin: 0 0 10px;
            padding: 8px 10px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
        }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-canvas-wrap {
            width: 148px;
            height: 148px;
            flex: 0 0 148px;
        }
        #chPromoZeroSoldVsDilModal #ch-promo-zs-pie-legend {
            flex: 1 1 auto;
            min-width: 0;
        }
        #ch-promo-zero-sold-dil-table .ch-promo-zero-sold-dil-roi-input {
            max-width: 90px;
            margin-left: auto;
            text-align: right;
            font-weight: 600;
        }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            line-height: 1.35;
            padding: 3px 0;
        }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-swatch {
            width: 10px;
            height: 10px;
            border-radius: 2px;
            flex: 0 0 10px;
        }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-name { flex: 1 1 auto; font-weight: 600; color: #334155; }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-count { font-weight: 700; min-width: 28px; text-align: right; }
        #chPromoZeroSoldVsDilModal .ch-zs-pie-pct { color: #64748b; min-width: 28px; text-align: right; }
        #chPromoZeroSoldVsDilModal .ch-zs-hist-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            border: none;
            padding: 0;
            cursor: pointer;
            flex: 0 0 8px;
            box-shadow: 0 0 0 1px rgba(15, 23, 42, 0.12);
        }
        #chPromoZeroSoldVsDilModal .ch-zs-hist-dot:hover { transform: scale(1.35); }
        #chPromoZeroSoldVsDilModal .ch-zs-hist-wrap {
            display: none;
            margin: 0 0 10px;
            padding: 6px 8px 4px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #fff;
        }
        #chPromoZeroSoldVsDilModal .ch-zs-hist-wrap.is-open { display: block; }
        #chPromoZeroSoldVsDilModal .ch-zs-hist-canvas-wrap { height: 160px; }
        #ch-promo-push-prc-progress {
            display: none;
            width: 100%;
            min-width: 220px;
            max-width: 420px;
            margin: 4px 0 0;
            padding: 6px 10px;
            border: 1px solid #ffe08a;
            border-radius: 8px;
            background: #fffbeb;
        }
        #ch-promo-push-prc-progress.active {
            display: block;
            position: fixed;
            right: 16px;
            bottom: 16px;
            z-index: 10850;
            min-width: 300px;
            max-width: 440px;
            margin: 0;
            padding: 12px 14px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18);
        }
        #ch-promo-push-prc-progress.done {
            border-color: #86efac;
            background: #f0fdf4;
        }
        #ch-promo-push-prc-progress .ch-promo-push-prc-progress-head {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 4px;
            font-size: 13px;
            font-weight: 700;
            color: #b45309;
        }
        #ch-promo-push-prc-progress.done .ch-promo-push-prc-progress-head {
            color: #15803d;
        }
        #ch-promo-push-prc-progress-spin {
            display: none;
            color: #f59e0b;
        }
        #ch-promo-push-prc-progress.active:not(.done) #ch-promo-push-prc-progress-spin {
            display: inline-block;
        }
        #ch-promo-push-prc-progress .ch-promo-push-prc-progress-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 6px;
            font-size: 12px;
            line-height: 1.2;
        }
        #ch-promo-push-prc-progress-pct {
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: #b45309;
            margin-left: auto;
            min-width: 2.5em;
            text-align: right;
        }
        #ch-promo-push-prc-progress.done #ch-promo-push-prc-progress-pct {
            color: #15803d;
        }
        #ch-promo-push-prc-progress-msg {
            color: #64748b;
            flex: 1;
            text-align: left;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #ch-promo-push-prc-progress .ch-promo-push-prc-bar {
            height: 10px;
            border-radius: 999px;
            background: #fde68a;
            overflow: hidden;
        }
        #ch-promo-push-prc-progress.done .ch-promo-push-prc-bar {
            background: #bbf7d0;
        }
        #ch-promo-push-prc-progress .ch-promo-push-prc-bar > span {
            display: block;
            height: 100%;
            width: 0%;
            min-width: 0;
            background: #f59e0b;
            transition: width 0.25s ease, background 0.25s ease;
            border-radius: 999px;
        }
        #ch-promo-push-prc-progress.active:not(.done) .ch-promo-push-prc-bar > span {
            min-width: 8%;
            animation: chPromoPushBarPulse 1.2s ease-in-out infinite;
        }
        @keyframes chPromoPushBarPulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }
        #ch-promo-push-prc-progress.done .ch-promo-push-prc-bar > span {
            background: #22c55e;
            animation: none;
            min-width: 0;
        }
        #ch-promo-push-prc-progress.has-fail.done .ch-promo-push-prc-bar > span {
            background: linear-gradient(90deg, #22c55e 70%, #f59e0b 100%);
        }
        #chPromoCvrVsCpnModal .modal-content {
            background: #f3e8ff;
            border-color: #e9d5ff;
        }
        #chPromoCvrVsCpnModal .modal-header,
        #chPromoCvrVsCpnModal .modal-footer {
            background: #f3e8ff;
            border-color: #e9d5ff;
        }
        #chPromoCvrVsCpnModal .modal-body {
            background: #f3e8ff;
        }
        #chPromoCvrVsCpnModal .table {
            background: #fff;
        }
        #chPromoCvrVsCpnModal .table thead.table-light th {
            background: #ede9fe;
        }
        /* Analytics tables: show full cell values; scroll horizontally instead of "…" */
        .tabulator .tabulator-tableholder {
            overflow-x: auto !important;
        }
        .tabulator .tabulator-row .tabulator-cell {
            white-space: nowrap !important;
            text-overflow: clip !important;
        }
        @include('partials.analytics-column-visibility', ['colVisPart' => 'css'])
        @unless(strtolower((string) ($channelPromoChannel ?? 'ebay1')) === 'ebay2op')
        @push('page-title-after')
            <div class="ch-promo-reload-push-cluster" id="ch-promo-reload-push-cluster">
                @if($channelPromoManualPushOnly)
                <button type="button" class="btn btn-sm btn-primary" id="ch-promo-manual-push-btn"
                    title="Push every S PRC that differs from the current Price now. The same push also runs automatically once a day at 12:00 AM PT. Price edits and page reloads never push by themselves.">
                    <i class="fas fa-paper-plane"></i> Push now
                </button>
                <span class="small text-muted text-nowrap" id="ch-promo-daily-push-note"
                    title="Automatic push: once a day at 12:00 AM Pacific Time">Auto: daily 12:00 AM PT</span>
                @else
                <label class="ch-promo-reload-push-switch{{ $channelPromoPageReloadPushEnabled ? '' : ' is-off' }}"
                    id="ch-promo-reload-push-wrap"
                    title="When ON, changing a price auto-pushes only those edited SKUs, then pulls live Price for those SKUs only. When OFF, price edits only save. Reload never pushes the whole catalog. Daily cron still pushes either way.">
                    <span class="ch-promo-reload-push-text">
                        Push on reload
                        <span class="ch-promo-reload-push-state" id="ch-promo-reload-push-label">{{ $channelPromoPageReloadPushEnabled ? 'On' : 'Off' }}</span>
                    </span>
                    <input type="checkbox" role="switch" id="ch-promo-reload-push-switch"
                        {{ $channelPromoPageReloadPushEnabled ? 'checked' : '' }}>
                </label>
                @endif
                <div id="ch-promo-reload-push-progress" class="ch-promo-reload-push-progress"
                    aria-live="polite" title="S PRC push progress">
                    <div class="ch-promo-reload-push-progress-track">
                        <span id="ch-promo-reload-push-progress-bar"></span>
                    </div>
                    <span class="ch-promo-reload-push-progress-pct" id="ch-promo-reload-push-progress-pct">0%</span>
                    <span class="ch-promo-reload-push-progress-msg" id="ch-promo-reload-push-progress-msg">Ready</span>
                    <button type="button" class="ch-promo-reload-push-progress-cancel" id="ch-promo-reload-push-progress-cancel">Cancel</button>
                </div>
            </div>
        @endpush
        @endunless
@endif

@if($channelPromoPart === 'buttons' || $channelPromoPart === 'all')
                    @include('partials.sprice-lmp-cap-script')
                    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'buttons'])
                    @include('partials.channel-ship-slabs', ['channelShipPart' => 'buttons'])
                    @unless(in_array($channelPromoChannel, ['macys', 'macy']))
                    @unless((!empty($channelPromoUsesSprcDil) && empty($channelPromoShowSaleUi)) || !empty($channelPromoHideDilPrmt))
                    <div class="btn-group">
                        <button type="button" class="btn btn-sm" id="ch-promo-dil-vs-prmt-btn"
                            title="Shared Dil vs PRMT (0.01–3 … 21–24, 24–25). PRMT% auto-applies when Dil slab changes. Save updates all marketplaces.">
                            <i class="fas fa-sliders-h"></i> {{ $channelPromoChannel === 'aliexpress' ? 'PRMT%' : 'Prmt%' }}
                            <span class="badge bg-light text-dark ms-1" id="ch-promo-prmt-applied-badge"
                                title="SKUs with PRMT% applied / total SKUs">…</span>
                        </button>
                        @if(in_array($channelPromoChannel, ['ebay1', 'ebay2', 'ebay2op', 'ebay3'], true))
                        <button type="button" class="btn btn-sm dropdown-toggle dropdown-toggle-split" id="ch-promo-prmt-menu-btn"
                            data-bs-toggle="dropdown" aria-expanded="false" title="More Prmt% actions">
                            <span class="visually-hidden">More</span>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="ch-promo-prmt-menu-btn">
                            <li>
                                <a class="dropdown-item text-danger" href="#" id="ch-promo-end-sales-btn">
                                    <i class="fas fa-ban me-1"></i> End all sales
                                </a>
                            </li>
                        </ul>
                        @endif
                    </div>
                    @endunless
                    @if(in_array($channelPromoChannel, ['aliexpress', 'shein'], true) && empty($channelPromoUsesSprcDil))
                    <button type="button" class="btn btn-sm" id="ch-promo-dil-vs-sgroi-btn"
                        title="Same Dil slabs as Dil vs PRMT. Maps Dil% to Target SGROI%. S PRC auto-updates so SGROI equals the target when AL30 &gt; 0. If AL30 = 0, use 0 Sold.">
                        <i class="fas fa-sliders-h"></i> SGROI
                    </button>
                    @endif
                    @endunless
                    @if($channelPromoShowZeroSoldRules)
                    <div class="btn-group">
                        <button type="button" class="btn btn-sm dropdown-toggle" id="ch-promo-zero-sold-menu-btn"
                            data-bs-toggle="dropdown" aria-expanded="false"
                            title="{{ in_array($channelPromoChannel, ['macys', 'macy']) ? '0 Sold: apply Amazon Price to S PRC' : '0 Sold Dil color rules + apply/push Prmt%' }}">
                            <i class="fas fa-sliders-h"></i> 0 Sold
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="ch-promo-zero-sold-menu-btn">
                            <li>
                                <a class="dropdown-item" href="#" id="ch-promo-zero-sold-rules-btn">
                                    @if(in_array($channelPromoChannel, ['macys', 'macy']))
                                    <i class="fas fa-sliders-h me-1 text-success"></i> Apply Amazon Price…
                                    @else
                                    <i class="fas fa-sliders-h me-1 text-success"></i> Dil Color vs PRMT…
                                    @endif
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="#" id="ch-promo-push-zero-sold-btn">
                                    @if(in_array($channelPromoChannel, ['macys', 'macy']))
                                    <i class="fas fa-upload me-1 text-success"></i> Push Price
                                    @else
                                    <i class="fas fa-upload me-1 text-success"></i> Push Prmt%
                                    @endif
                                </a>
                            </li>
                        </ul>
                    </div>
                    @endif
                    @if($channelPromoShowGtSoldRules)
                    <button type="button" class="btn btn-sm" id="ch-promo-gt-sold-rule-btn"
                        title=">0 Sold Dil color rules: add or subtract % from Std Prc → S PRC. Save, Apply, or Push from the modal.">
                        <i class="fas fa-sliders-h"></i> &gt;0 Sold Rule
                    </button>
                    @endif
                    @unless($channelPromoHideCvrCpn)
                    <div class="btn-group">
                        <button type="button" class="btn btn-sm" id="ch-promo-cvr-vs-cpn-btn"
                            title="{{ $channelPromoUsesAmazonCvrDisc ? 'CVR Disc. column rules — same slabs as /amazon-tabulator-view' : 'Map CVR% slabs to CPN%. CPN% auto-applies when CVR slab changes (no coupon push).' }}">
                            {{ $channelPromoUsesAmazonCvrDisc ? 'CVR Disc' : 'CVR%' }}
                        </button>
                        @if(in_array($channelPromoChannel, ['ebay1', 'ebay2', 'ebay2op', 'ebay3'], true))
                        <button type="button" class="btn btn-sm dropdown-toggle dropdown-toggle-split" id="ch-promo-cpn-menu-btn"
                            data-bs-toggle="dropdown" aria-expanded="false" title="More CVR% actions">
                            <span class="visually-hidden">More</span>
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="ch-promo-cpn-menu-btn">
                            <li>
                                <a class="dropdown-item text-danger" href="#" id="ch-promo-end-coupons-btn">
                                    <i class="fas fa-ban me-1"></i> End all coupons
                                </a>
                            </li>
                        </ul>
                        @endif
                    </div>
                    @endunless
                    @if(!empty($channelPromoShowCvrUpDn))
                    @include('partials.cvr-up-dn', ['cvrUpDnPart' => 'buttons', 'cvrUpDnChannel' => $channelPromoChannel])
                    @endif
                    @if($channelPromoShowZeroSoldDilRule)
                    <button type="button" class="btn btn-sm" id="ch-promo-zero-sold-vs-dil-btn"
                        title="{{ $channelPromoZeroSoldMinRoi
                            ? '0 Sold ('.$channelPromoZeroSoldSoldLabel.' = 0, INV > 0): same as Temu — min Target GROI, or Min ROI% if higher. S PRC auto-applies on load and when slabs / Min ROI change (same as Amazon).'
                            : '0 Sold: Dil color (Red / Green / Pink) → Target GROI%. This page has its own rule table. Apply sets S PRC so SGROI equals the target when 0 sold.' }}">
                        0 Sold
                    </button>
                    @endif
                    @unless(in_array($channelPromoChannel, ['macys', 'macy']))
                    @if(in_array($channelPromoChannel, ['ebay1', 'ebay2', 'ebay2op', 'ebay3']))
                    @unless(in_array($channelPromoChannel, ['ebay1', 'ebay2', 'ebay3'], true))
                    <div class="btn-group" role="group">
                    <button type="button" class="btn btn-sm" id="ch-promo-sprice-vs-tpromo-btn"
                        title="Autofill S PRC = Std × (1 − T Promo/100). T Promo = PRMT% + CPN% + CVR Up/Dn. Selected SKUs if checked; otherwise all visible. Skips INV = 0. No marketplace push. S PRC ≥ LMP is capped at LMP and keeps a red triangle after push.">
                        Sprice vs T promo
                    </button>
                    <button type="button" class="btn btn-sm" id="ch-promo-sprice-vs-tpromo-del-btn"
                        title="Clear S PRC filled by Sprice vs T promo. Selected SKUs if checked; otherwise all visible. No marketplace push.">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                    </div>
                    @endunless
                    @endif
                    @endunless
                    <div id="ch-promo-push-prc-progress" aria-live="polite" title="Push progress">
                        <div class="ch-promo-push-prc-progress-head">
                            <i class="fas fa-spinner fa-spin" id="ch-promo-push-prc-progress-spin"></i>
                            <span id="ch-promo-push-prc-progress-title">Pushing</span>
                            <span id="ch-promo-push-prc-progress-pct">0%</span>
                        </div>
                        <div class="ch-promo-push-prc-progress-meta">
                            <span id="ch-promo-push-prc-progress-msg">Ready</span>
                            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" id="ch-promo-push-prc-cancel-btn"
                                style="display:none;font-size:11px;line-height:1.2;" title="Cancel remaining Push Prc">
                                Cancel
                            </button>
                        </div>
                        <div class="ch-promo-push-prc-bar"><span id="ch-promo-push-prc-progress-bar"></span></div>
                    </div>
@endif

@if($channelPromoPart === 'modals' || $channelPromoPart === 'all')
    @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'modals'])
    @include('partials.channel-ship-slabs', ['channelShipPart' => 'modals'])

    @unless($channelPromoHideCvrCpn)
    <div class="modal fade" id="chPromoCvrVsCpnModal" tabindex="-1" aria-labelledby="chPromoCvrVsCpnModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6" id="chPromoCvrVsCpnModalLabel">
                        {{ $channelPromoUsesAmazonCvrDisc ? 'CVR Disc rules' : 'CVR%' }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2" id="ch-promo-cvr-cpn-help">
                        @if($channelPromoUsesAmazonCvrDisc)
                            Same CVR Disc map as <strong>/amazon-tabulator-view</strong>:
                            <strong>0.01–1% → 9</strong> down to <strong>&gt; 7% → 0</strong> (no 0% slab).
                            Map CVR% slabs to <strong>CVR Disc.</strong> %.
                            <strong>INV = 0</strong> or <strong>CVR = 0%</strong> forces Disc% to <strong>0</strong>.
                            <strong>Apply</strong> saves rules and refreshes the CVR Disc. column
                            (all SKUs — no sold filter).
                            If discounted S PRC is <strong>below Amz price</strong>, S PRC is raised to A Price (Amz label).
                        @elseif(in_array($channelPromoChannel, ['ebay1', 'ebay2op', 'ebay2', 'ebay3'], true))
                            Map CVR% slabs to <strong>CPN %</strong> (no 0% slab).
                            Change a slab to autofill rows below by <strong>−1</strong> each (min 0).
                            <strong>Save Rule</strong> stores the slabs.
                            <strong>CPN% auto-applies when CVR slab changes</strong>
                            on SKUs with <strong>eBay sale (E L30) &gt; 0</strong>
                            (database only — no eBay coupon).
                        @elseif($channelPromoChannel === 'aliexpress')
                            Map CVR% slabs to <strong>CPN %</strong> (no 0% slab).
                            Change a slab to autofill rows below by <strong>−1</strong> each (min 0).
                            <strong>Save Rule</strong> stores the slabs.
                            <strong>cvr %</strong> live-fills from each SKU’s AliExpress CVR
                            (orders ÷ views). <strong>AL30 = 0</strong>, <strong>INV = 0</strong>,
                            or <strong>CVR = 0%</strong> → CPN is <strong>0</strong>
                            (database only — no marketplace coupon).
                        @else
                            Map CVR% slabs to <strong>CPN %</strong> (no 0% slab).
                            Change a slab to autofill rows below by <strong>−1</strong> each (min 0).
                            <strong>Save Rule</strong> stores the slabs.
                            <strong>CPN% auto-applies when CVR slab changes</strong>
                            (database only — no eBay coupon).
                        @endif
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="ch-promo-cvr-cpn-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:55%;">CVR%</th>
                                    <th style="width:45%;" class="text-end">{{ $channelPromoUsesAmazonCvrDisc ? 'Disc %' : 'CPN %' }}</th>
                                </tr>
                            </thead>
                            <tbody id="ch-promo-cvr-cpn-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2" id="ch-promo-cvr-cpn-status"></div>
                </div>
                <div class="modal-footer py-2 flex-wrap gap-1">
                    @unless($channelPromoUsesAmazonCvrDisc)
                    <button type="button" class="btn btn-sm btn-primary" id="ch-promo-cvr-cpn-save-btn"
                        title="Save CVR→CPN slab values. CPN% also auto-applies when CVR slab changes.">
                        <i class="fas fa-save me-1"></i>Save Rule
                    </button>
                    @endunless
                    @if($channelPromoUsesAmazonCvrDisc)
                    <button type="button" class="btn btn-sm btn-primary" id="ch-promo-cvr-cpn-apply-btn"
                        title="Save CVR Disc rules and refresh the CVR Disc. column (INV = 0 → 0%). Same slabs as /amazon-tabulator-view.">
                        Apply
                    </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endunless

    @if(!empty($channelPromoShowCvrUpDn))
    @include('partials.cvr-up-dn', ['cvrUpDnPart' => 'modals', 'cvrUpDnChannel' => $channelPromoChannel])
    @endif

    @unless((!empty($channelPromoUsesSprcDil) && empty($channelPromoShowSaleUi)) || !empty($channelPromoHideDilPrmt))
    @include('partials.dil-prmt-modal-style')
    <div class="modal fade dpm" id="chPromoDilVsPrmtModal" tabindex="-1" aria-labelledby="chPromoDilVsPrmtModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6" id="chPromoDilVsPrmtModalLabel">
                        <i class="fas fa-sliders-h me-1"></i> Dil vs PRMT
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2" id="ch-promo-dil-prmt-help">
                        Shared Dil vs PRMT for <strong>all marketplaces</strong>:
                        <strong>0.01–3%</strong> … <strong>21–24%</strong>, then <strong>24–25%</strong>
                        (Dil 0% uses the first row). Save on any page updates every page.
                        Changing any slab fills <strong>PRMT %</strong>.
                        <strong>PRMT% auto-applies when Dil slab changes</strong>.
                        <strong>Save &amp; Apply</strong> stores the slabs and applies PRMT% to selected (or visible) SKUs.
                        If <strong>INV = 0</strong>, PRMT% is <strong>0</strong>.
                        @if($channelPromoChannel === 'shopify_b2c')
                        If discounted S PRC is <strong>below Amz price</strong>, S PRC is raised to A Price (Amz label).
                        @endif
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="ch-promo-dil-prmt-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:50%;">Dil%</th>
                                    <th style="width:18%;" class="text-center" title="SKUs currently getting this row's PRMT %">Count</th>
                                    <th style="width:32%;" class="text-end">PRMT %</th>
                                </tr>
                            </thead>
                            <tbody id="ch-promo-dil-prmt-tbody"></tbody>
                        </table>
                    </div>
                    <div class="mt-2 d-flex align-items-center gap-2 flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-success" id="ch-promo-dil-prmt-add-row-btn"
                            title="Add an extra Dil% range → PRMT% row (applies to all marketplaces; overrides built-in slabs where ranges overlap)">
                            <i class="fas fa-plus me-1"></i>Add more row
                        </button>
                        <span class="badge bg-secondary" id="ch-promo-dil-prmt-row-count" title="Number of rows">0 rows</span>
                        <span class="small text-muted" id="ch-promo-dil-prmt-count-total"></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="ch-promo-dil-prmt-restore-btn"
                            title="Bring back deleted rows">
                            <i class="fas fa-undo me-1"></i>Restore <span class="ch-promo-dil-prmt-deleted-count">0</span> deleted
                        </button>
                    </div>
                    <div class="small text-muted mt-2" id="ch-promo-dil-prmt-status"></div>
                </div>
                <div class="modal-footer py-2 flex-wrap gap-1">
                    <button type="button" class="btn btn-sm btn-primary" id="ch-promo-dil-prmt-apply-btn"
                        title="Save Dil→PRMT slabs, then apply PRMT% — selected rows if checked, otherwise all visible SKUs in the table (no E L30 condition).">
                        <i class="fas fa-save me-1"></i>Save &amp; Apply
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endunless

    @if(in_array($channelPromoChannel, ['aliexpress', 'shein'], true) && empty($channelPromoUsesSprcDil))
    <div class="modal fade" id="chPromoDilVsSgroiModal" tabindex="-1" aria-labelledby="chPromoDilVsSgroiModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6" id="chPromoDilVsSgroiModalLabel">
                        <i class="fas fa-sliders-h me-1"></i> Dil vs Target SGROI
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2" id="ch-promo-dil-sgroi-help">
                        Same Dil slabs as <strong>Dil vs PRMT</strong>. Map Dil% to <strong>Target SGROI%</strong>.
                        Dil is <strong>SKU-wise</strong> (OV L30 ÷ INV).
                        Changing any slab number fills the <strong>Target SGROI%</strong> column.
                        <strong>S PRC auto-applies</strong> so <strong>SGROI = Target</strong>
                        (<code>S PRC = (LP × (1 + SGROI%/100) + Ship) / margin</code>)
                        on selected or visible SKUs with <strong>AL30 &gt; 0</strong> only.
                        If <strong>AL30 = 0</strong>, this rule is skipped (use <strong>0 Sold</strong>).
                        <strong>Save Rule</strong> stores the slabs.
                        If <strong>INV is 0</strong>, this rule is skipped.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="ch-promo-dil-sgroi-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:55%;">Dil%</th>
                                    <th style="width:45%;" class="text-end">Target SGROI%</th>
                                </tr>
                            </thead>
                            <tbody id="ch-promo-dil-sgroi-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2" id="ch-promo-dil-sgroi-status"></div>
                </div>
                <div class="modal-footer py-2 flex-wrap gap-1">
                    <button type="button" class="btn btn-sm btn-primary" id="ch-promo-dil-sgroi-apply-btn"
                        title="Save Dil→Target SGROI slabs. S PRC also auto-applies when Dil slab changes.">
                        <i class="fas fa-save me-1"></i>Save Rule
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($channelPromoShowZeroSoldDilRule)
    <div class="modal fade" id="chPromoZeroSoldVsDilModal" tabindex="-1" aria-labelledby="chPromoZeroSoldVsDilModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6" id="chPromoZeroSoldVsDilModalLabel">
                        <i class="fas fa-sliders-h me-1"></i> 0 Sold
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <div class="ch-zs-pie-wrap">
                        <div class="ch-zs-pie-canvas-wrap">
                            <canvas id="ch-promo-zs-pie"></canvas>
                        </div>
                        <div id="ch-promo-zs-pie-legend"></div>
                    </div>
                    <div class="ch-zs-hist-wrap" id="ch-promo-zs-hist-wrap">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="small fw-semibold" id="ch-promo-zs-hist-title">Sold history</span>
                            <button type="button" class="btn-close" id="ch-promo-zs-hist-close" aria-label="Close history" style="font-size:10px;"></button>
                        </div>
                        <div class="ch-zs-hist-canvas-wrap">
                            <canvas id="ch-promo-zs-hist"></canvas>
                        </div>
                    </div>
                    <p class="small text-muted mb-2" id="ch-promo-zero-sold-dil-help">
                        @if(!empty($channelPromoZeroSoldMinRoi))
                        Same 0 Sold rule as Temu:
                        when <strong>{{ $channelPromoZeroSoldSoldLabel }} = 0</strong> and <strong>INV &gt; 0</strong>,
                        take the <strong>minimum Target GROI from the slabs</strong>
                        (lowest GROI% in this table — not the Dil-matching color).
                        <strong>Min ROI%</strong> (optional) raises the target when it is higher than that min GROI.
                        <strong>S PRC auto-applies</strong> on page load and when a slab or Min ROI% changes
                        (same as Amazon Sprc Dil), so <strong>SROI = the chosen target</strong>
                        (<code id="ch-promo-zero-sold-dil-formula">S PRC = (LP × (1 + target%/100) + Ship) / margin</code>).
                        <strong>Apply</strong> also saves the table.
                        <span id="ch-promo-zero-sold-dil-owner-line" class="d-none">This page has its own rule table.</span>
                        <span id="ch-promo-zero-sold-dil-gate" class="d-none">{{ $channelPromoZeroSoldSoldLabel }} = 0</span>
                        @else
                        Map <strong>Dil color</strong> to <strong>Target GROI%</strong>
                        (<strong style="color:#a00211;">Red &lt;25% → 50</strong>,
                        <strong style="color:#28a745;">Green 25–50% → 60</strong>,
                        <strong style="color:#e83e8c;">Pink 50%+ → 70</strong> first time).
                        <span id="ch-promo-zero-sold-dil-owner-line">This page has its own rule table.</span>
                        When <strong id="ch-promo-zero-sold-dil-gate">0 Sold</strong>,
                        <strong>Apply</strong> sets <strong>S PRC</strong> so
                        <strong>SGROI = Target GROI%</strong>
                        (<code id="ch-promo-zero-sold-dil-formula">S PRC = (LP × (1 + GROI%/100) + Ship) / margin</code>).
                        @endif
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="ch-promo-zero-sold-dil-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:55%;">Dil Color</th>
                                    <th style="width:45%;" class="text-end">Target GROI%</th>
                                </tr>
                            </thead>
                            <tbody id="ch-promo-zero-sold-dil-tbody"></tbody>
                        </table>
                    </div>
                    @if(!empty($channelPromoZeroSoldMinRoi))
                    <div class="d-flex align-items-center gap-2 mt-2" id="ch-promo-zero-sold-min-roi-wrap">
                        <label for="ch-promo-zero-sold-min-roi" class="small fw-semibold mb-0 text-nowrap">Min ROI%</label>
                        <input type="number" id="ch-promo-zero-sold-min-roi" class="form-control form-control-sm"
                            min="0" step="0.1" value="" placeholder="optional" style="width:90px;"
                            title="Optional floor. 0 Sold S PRC uses the higher of min Target GROI and this Min ROI%.">
                        <span class="small text-muted">Blank or 0 = min Target GROI only (Temu). If higher than min GROI, this ROI is used.</span>
                    </div>
                    @endif
                    <div class="small text-muted mt-2" id="ch-promo-zero-sold-dil-status"></div>
                    <div class="small fw-semibold mt-1" id="ch-promo-zero-sold-dil-progress" style="display:none;"></div>
                </div>
                <div class="modal-footer py-2 flex-wrap gap-1">
                    <button type="button" class="btn btn-sm btn-primary" id="ch-promo-zero-sold-dil-apply-btn"
                        title="{{ !empty($channelPromoZeroSoldMinRoi)
                            ? 'Save 0 Sold slabs / Min ROI. S PRC also auto-applies on load and when values change.'
                            : 'Save Dil color → Target GROI% and write S PRC on 0 Sold SKUs' }}">
                        <i class="fas fa-save me-1"></i> Apply
                    </button>
                    @if($channelPromoChannel === 'aliexpress')
                    <button type="button" class="btn btn-sm btn-warning" id="ch-promo-zero-sold-dil-pause-btn"
                        title="Pause Autopopulate" disabled>
                        <i class="fas fa-pause me-1"></i> Pause
                    </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($channelPromoShowZeroSoldRules)
    <div class="modal fade" id="chPromoZeroSoldPrmtModal" tabindex="-1" aria-labelledby="chPromoZeroSoldPrmtModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6" id="chPromoZeroSoldPrmtModalLabel">
                        @if(in_array($channelPromoChannel, ['macys', 'macy']))
                        <i class="fas fa-sliders-h me-1"></i> 0 Sold Rule
                        @else
                        <i class="fas fa-sliders-h me-1"></i> Dil Color vs PRMT
                        @endif
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    @if(in_array($channelPromoChannel, ['macys', 'macy']))
                    <p class="small text-muted mb-2">
                        For <strong>0 Sold</strong> only (<strong>MC L30 = 0</strong>).
                        <strong>Apply</strong> copies <strong>Amazon Price (A Price)</strong> onto
                        <strong>S PRC</strong> for each selected or visible 0 Sold SKU.
                        Skips <strong>INV = 0</strong> and missing A Price.
                        <strong>Push</strong> applies A Price, then sends S PRC to Macy.
                    </p>
                    <div class="small text-muted mt-2" id="ch-promo-zero-sold-prmt-status">
                        Apply Amazon Price to S PRC.
                    </div>
                    @else
                    <p class="small text-muted mb-2">
                        Rules for <strong>0 Sold</strong> only (<strong>RV L30 = 0</strong>), by Dil color:
                        <strong style="color:#a00211;">Red &lt;25%</strong>,
                        <strong style="color:#28a745;">Green 25–50%</strong>,
                        <strong style="color:#e83e8c;">Pink 50%+</strong>.
                        <strong>Apply</strong> writes <strong>PRMT %</strong> on each selected or visible 0 Sold SKU.
                        If <strong>INV = 0</strong>, PRMT% is <strong>0</strong>.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="ch-promo-zero-sold-prmt-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:55%;">Dil Color</th>
                                    <th style="width:45%;" class="text-end">PRMT %</th>
                                </tr>
                            </thead>
                            <tbody id="ch-promo-zero-sold-prmt-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2" id="ch-promo-zero-sold-prmt-status"></div>
                    @endif
                </div>
                <div class="modal-footer py-2 flex-wrap gap-1">
                    <button type="button" class="btn btn-sm btn-primary" id="ch-promo-zero-sold-prmt-apply-btn"
                        title="{{ in_array($channelPromoChannel, ['macys', 'macy']) ? 'Apply Amazon Price to S PRC for 0 Sold rows' : 'Save 0 Sold Dil-color rules, then apply PRMT% to 0 Sold rows' }}">
                        Apply
                    </button>
                    @if(in_array($channelPromoChannel, ['macys', 'macy']))
                    <button type="button" class="btn btn-sm btn-warning" id="ch-promo-zero-sold-amz-push-btn"
                        title="Apply Amazon Price to S PRC, then push to Macy">
                        <i class="fas fa-upload me-1"></i> Push
                    </button>
                    @endif
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($channelPromoShowGtSoldRules)
    <div class="modal fade" id="chPromoGtSoldPrcModal" tabindex="-1" aria-labelledby="chPromoGtSoldPrcModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-md">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6" id="chPromoGtSoldPrcModalLabel">
                        <i class="fas fa-sliders-h me-1"></i> &gt;0 Sold Rule
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-2">
                    <p class="small text-muted mb-2">
                        Rules for <strong>&gt;0 Sold</strong> only, by Dil color:
                        <strong style="color:#a00211;">Red Dil &lt;25% → Amazon Price (A Price)</strong>,
                        <strong style="color:#28a745;">Green Dil 25–50%</strong>,
                        <strong style="color:#e83e8c;">Pink Dil 50%+</strong>.
                        Green / Pink use <strong>%</strong> added to or subtracted from <strong>Std Prc</strong>
                        (<strong>S PRC = Std × (1 ± %/100)</strong>).
                        <strong>Save Rule</strong> stores Green / Pink.
                        <strong>Apply</strong> writes S PRC (no marketplace push).
                        <strong>Push</strong> sends S PRC to the channel.
                        If <strong>INV = 0</strong>, the row is skipped.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0" id="ch-promo-gt-sold-prc-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:38%;">Dil Color</th>
                                    <th style="width:28%;">From Std Prc</th>
                                    <th style="width:20%;" class="text-end">% of Std</th>
                                    <th style="width:14%;" class="text-end">Rule</th>
                                </tr>
                            </thead>
                            <tbody id="ch-promo-gt-sold-prc-tbody"></tbody>
                        </table>
                    </div>
                    <div class="small text-muted mt-2" id="ch-promo-gt-sold-prc-status"></div>
                </div>
                <div class="modal-footer py-2 flex-wrap gap-1">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="ch-promo-gt-sold-prc-save-btn"
                        title="Save Dil-color % and Increase/Decrease rules only">
                        Save Rule
                    </button>
                    <button type="button" class="btn btn-sm btn-primary" id="ch-promo-gt-sold-prc-apply-btn"
                        title="Save rules and set S PRC = Std ± % for selected or visible >0 Sold rows">
                        Apply
                    </button>
                    <button type="button" class="btn btn-sm btn-warning" id="ch-promo-gt-sold-prc-push-btn"
                        title="Apply S PRC from Std ± %, then push price to the marketplace">
                        <i class="fas fa-upload me-1"></i> Push
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
@endif

@if($channelPromoPart === 'script' || $channelPromoPart === 'all')

        // ==================== Channel PEF Promo (channel_promo_pricing) ====================
        @include('partials.tabulator-column-autofit')
        @include('partials.analytics-column-visibility', ['colVisPart' => 'script'])

        const CHANNEL_PROMO_CHANNEL = @json($channelPromoChannel ?? 'ebay1');
        function chPromoUsesSprcDilInsteadOfPrmt() {
            return CHANNEL_PROMO_CHANNEL === 'ebay1'
                || CHANNEL_PROMO_CHANNEL === 'ebay2'
                || CHANNEL_PROMO_CHANNEL === 'ebay3'
                || CHANNEL_PROMO_CHANNEL === 'temu'
                || CHANNEL_PROMO_CHANNEL === 'temu2'
                || CHANNEL_PROMO_CHANNEL === 'temu3'
                || CHANNEL_PROMO_CHANNEL === 'macys'
                || CHANNEL_PROMO_CHANNEL === 'macy'
                || CHANNEL_PROMO_CHANNEL === 'purchasing_power'
                || CHANNEL_PROMO_CHANNEL === 'wayfair'
                || CHANNEL_PROMO_CHANNEL === 'reverb'
                || CHANNEL_PROMO_CHANNEL === 'doba'
                || CHANNEL_PROMO_CHANNEL === 'doba_withoutship'
                || CHANNEL_PROMO_CHANNEL === 'aliexpress'
                || CHANNEL_PROMO_CHANNEL === 'shein'
                || CHANNEL_PROMO_CHANNEL === 'faire'
                || CHANNEL_PROMO_CHANNEL === 'tiktok'
                || CHANNEL_PROMO_CHANNEL === 'tiktok2'
                || CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                || CHANNEL_PROMO_CHANNEL === 'bestbuy'
                || CHANNEL_PROMO_CHANNEL === 'newegg'
                || CHANNEL_PROMO_CHANNEL === 'topdawg'
                || CHANNEL_PROMO_CHANNEL === 'fb_marketplace'
                || CHANNEL_PROMO_CHANNEL === 'walmart'
                || CHANNEL_PROMO_CHANNEL === 'shopify_b2b'
                || CHANNEL_PROMO_CHANNEL === 'pls'
                || CHANNEL_PROMO_CHANNEL === 'depop'
                || CHANNEL_PROMO_CHANNEL === 'vinted'
                || CHANNEL_PROMO_CHANNEL === 'instagram'
                || CHANNEL_PROMO_CHANNEL === 'mercari_wship'
                || CHANNEL_PROMO_CHANNEL === 'mercari_woship'
                || CHANNEL_PROMO_CHANNEL === 'ebay2op';
        }
        const CHANNEL_PROMO_HIDE_DIL_PRMT = @json(!empty($channelPromoHideDilPrmt));
        /** eBay 1/2/3: Prmt% rules + PRMT% column + markdown sale push are shown; S PRC stays on Sprc Dil. */
        function chPromoEbaySaleUi() {
            return CHANNEL_PROMO_CHANNEL === 'ebay1'
                || CHANNEL_PROMO_CHANNEL === 'ebay2'
                || CHANNEL_PROMO_CHANNEL === 'ebay3';
        }
        function chPromoHideDilPrmt() {
            return !!CHANNEL_PROMO_HIDE_DIL_PRMT
                || (chPromoUsesSprcDilInsteadOfPrmt() && !chPromoEbaySaleUi());
        }
        const CHANNEL_PROMO_TAKEHOME = {{ (float) ($channelPromoTakehome ?? 1) }};
        let chPromoPageReloadPushEnabled = @json($channelPromoPageReloadPushEnabled ?? true);
        let chPromoIgnoreNegSnroi = @json((bool) $channelPromoIgnoreNegSnroi);
        const CHANNEL_PROMO_HIDE_CVR_CPN = @json($channelPromoHideCvrCpn);
        const CHANNEL_PROMO_HIDE_PUSH_CPN = @json($channelPromoHidePushCpn);
        const CHANNEL_PROMO_USES_AMAZON_CVR_DISC = @json($channelPromoUsesAmazonCvrDisc ?? false);
        const CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES = @json($channelPromoShowZeroSoldRules);
        const CHANNEL_PROMO_SHOW_GT_SOLD_RULES = @json($channelPromoShowGtSoldRules);
        const CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE = @json($channelPromoShowZeroSoldDilRule);
        const CHANNEL_PROMO_ZERO_SOLD_DIL_COLOR_SLABS = @json($channelPromoZeroSoldDilColorSlabs);
        const CHANNEL_PROMO_ZERO_SOLD_MIN_ROI = @json(!empty($channelPromoZeroSoldMinRoi));
        function chPromoIsMacysPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'macys' || CHANNEL_PROMO_CHANNEL === 'macy';
        }
        function chPromoIsPurchasingPowerPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'purchasing_power';
        }
        function chPromoIsWayfairPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'wayfair';
        }
        function chPromoIsDobaPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'doba';
        }
        function chPromoIsDobaWithoutshipPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'doba_withoutship';
        }
        function chPromoIsAliexpressPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'aliexpress';
        }
        function chPromoIsSheinPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'shein';
        }
        function chPromoIsBestbuyPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'bestbuy';
        }
        function chPromoIsNeweggPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'newegg';
        }
        function chPromoUsesSprcDilOnlySprice() {
            return chPromoIsMacysPromoChannel()
                || chPromoIsPurchasingPowerPromoChannel()
                || chPromoIsWayfairPromoChannel()
                || chPromoIsDobaPromoChannel()
                || chPromoIsDobaWithoutshipPromoChannel()
                || chPromoIsAliexpressPromoChannel()
                || chPromoIsSheinPromoChannel()
                || chPromoIsBestbuyPromoChannel()
                || chPromoIsNeweggPromoChannel();
        }
        function chPromoZeroSoldUsesTemuMinRoi() {
            return !!CHANNEL_PROMO_ZERO_SOLD_MIN_ROI;
        }
        const CHANNEL_PROMO_CFG = {
            ebay1: {
                label: 'eBay',
                saveSpriceUrl: '/ebay-one/save-sprice',
                pushPriceUrl: null, // eBay price push removed
                priceField: 'eBay Price',
                cvrField: 'SCVR',
                dilField: 'E Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                saveSpriceMode: 'sku',
            },
            ebay2: {
                label: 'eBay2',
                saveSpriceUrl: '/save-ebay2-sprice',
                pushPriceUrl: null, // eBay price push removed
                priceField: 'eBay Price',
                cvrField: 'SCVR',
                dilField: 'E Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                saveSpriceMode: 'sku',
            },
            ebay2op: {
                label: 'eBay2 OP',
                saveSpriceUrl: '/save-ebay2-sprice',
                pushPriceUrl: null, // eBay price push removed
                priceField: 'eBay Price',
                cvrField: 'SCVR',
                dilField: 'E Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                saveSpriceMode: 'sku',
            },
            ebay3: {
                label: 'eBay3',
                saveSpriceUrl: '/ebay3/save-sprice',
                pushPriceUrl: null, // eBay price push removed
                priceField: 'eBay Price',
                cvrField: 'SCVR',
                dilField: 'E Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                saveSpriceMode: 'sku',
            },
            shopify_b2c: {
                label: 'Shopify B2C',
                saveSpriceUrl: '/shopify/save-sprice',
                saveSpriceBatchUrl: '/shopify/save-sprice',
                pushPriceUrl: '/push-shopify-b2c-price',
                priceField: 'Price',
                cvrField: 'CVR%',
                dilField: 'DIL%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'B2B L30',
                soldFieldLabel: 'B2C L30',
                saveSpriceMode: 'sku',
            },
            shopify_b2b: {
                label: 'Shopify B2B',
                saveSpriceUrl: '/shopify-b2b/save-sprice',
                saveSpriceBatchUrl: '/shopify-b2b/save-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'Price',
                cvrField: 'CVR%',
                dilField: 'DIL%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'B2B L30',
                soldFieldLabel: 'B2B L30',
                saveSpriceMode: 'updates',
            },
            macys: {
                label: 'Macys',
                saveSpriceUrl: '/macys-save-sprice-tabulator',
                saveSpriceBatchUrl: '/macys-save-sprice-batch',
                pushPriceUrl: '/macys-push-price',
                priceField: 'MC Price',
                dilField: 'MC Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'MC L30',
                soldFieldLabel: 'MC L30',
                saveSpriceMode: 'sku',
            },
            bestbuy: {
                label: 'Best Buy',
                saveSpriceUrl: '/bestbuy-save-sprice',
                saveSpriceBatchUrl: '/bestbuy-save-sprice',
                pushPriceUrl: null,
                priceField: 'BB Price',
                dilField: 'BB Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'BB L30',
                soldFieldLabel: 'BB L30',
                saveSpriceMode: 'sku',
            },
            reverb: {
                label: 'Reverb',
                saveSpriceUrl: '/reverb-save-sprice',
                saveSpriceBatchUrl: '/reverb-save-sprice',
                pushPriceUrl: null,
                priceField: 'RV Price',
                cvrField: 'CVR',
                dilField: 'RV Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'RV L30',
                soldFieldLabel: 'RV L30',
                saveSpriceMode: 'updates',
            },
            walmart: {
                label: 'Walmart',
                saveSpriceUrl: '/save-walmart-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'price',
                cvrField: 'CVR_L30',
                dilField: 'E Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'W_L30',
                soldFieldLabel: 'W L30',
                saveSpriceMode: 'sku',
            },
            wayfair: {
                label: 'Wayfair',
                saveSpriceUrl: '/wayfair/pricing-save-sprice',
                saveSpriceBatchUrl: '/wayfair/pricing-save-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'price',
                dilField: 'dil_percent',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'A L30',
                saveSpriceMode: 'updates',
            },
            temu: {
                label: 'Temu',
                saveSpriceUrl: '/temu-pricing/save-sprice',
                saveSpriceBatchUrl: '/temu-pricing/save-sprice-batch',
                pushPriceUrl: '/temu/push-price',
                priceField: 'temu_price',
                cvrField: 'cvr_30',
                dilField: 'dil_percent',
                invField: 'inventory',
                skuField: 'sku',
                soldField: 'temu_l30',
                soldFieldLabel: 'Temu L30',
                saveSpriceMode: 'sku',
            },
            temu2: {
                label: 'Temu 2',
                saveSpriceUrl: '/temu2-pricing/save-sprice',
                saveSpriceBatchUrl: '/temu2-pricing/save-sprice-batch',
                pushPriceUrl: '/temu2/push-price',
                priceField: 'temu_price',
                cvrField: 'cvr_percent',
                dilField: 'dil_percent',
                invField: 'inventory',
                skuField: 'sku',
                soldField: 'temu_l30',
                saveSpriceMode: 'sku',
            },
            temu3: {
                label: 'Temu 3',
                saveSpriceUrl: '/temu3-pricing/save-sprice',
                saveSpriceBatchUrl: '/temu3-pricing/save-sprice-batch',
                pushPriceUrl: '/temu3/push-price',
                priceField: 'temu_price',
                cvrField: 'cvr_percent',
                dilField: 'dil_percent',
                invField: 'inventory',
                skuField: 'sku',
                soldField: 'temu_l30',
                saveSpriceMode: 'sku',
            },
            doba: {
                label: 'Doba',
                saveSpriceUrl: '/doba/save-sprice',
                saveSpriceBatchUrl: '/doba/save-sprice',
                pushPriceUrl: '/doba/push-price',
                priceField: 'doba Price',
                dilField: 'Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'doba L30',
                soldFieldLabel: 'Doba L30',
                saveSpriceMode: 'sku',
            },
            doba_withoutship: {
                label: 'Doba (no ship)',
                saveSpriceUrl: '/doba/save-sprice-withoutship',
                saveSpriceBatchUrl: '/doba/save-sprice-withoutship',
                pushPriceUrl: '/doba/push-price',
                priceField: 'self_pick_price',
                dilField: 'Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'doba L30',
                soldFieldLabel: 'Doba L30',
                saveSpriceMode: 'sku',
            },
            tiktok: {
                label: 'TikTok',
                saveSpriceUrl: '/tiktok-save-sprice',
                saveSpriceBatchUrl: '/tiktok-save-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'TT Price',
                cvrField: 'CVR%',
                dilField: 'TT Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'TT L30',
                soldFieldLabel: 'TT L30',
                saveSpriceMode: 'sku',
            },
            tiktok2: {
                label: 'TikTok 2',
                saveSpriceUrl: '/tiktok-2-save-sprice',
                saveSpriceBatchUrl: '/tiktok-2-save-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'TT Price',
                cvrField: 'CVR%',
                dilField: 'TT Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'TT L30',
                soldFieldLabel: 'TT L30',
                saveSpriceMode: 'sku',
            },
            topdawg: {
                label: 'TopDawg',
                saveSpriceUrl: '/topdawg-save-sprice',
                saveSpriceBatchUrl: '/topdawg-save-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'TD Price',
                cvrField: 'CVR%',
                dilField: 'Dil',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'TD L30',
                soldFieldLabel: 'TD L30',
                saveSpriceMode: 'updates',
            },
            purchasing_power: {
                label: 'Purchasing Power',
                saveSpriceUrl: '/pp-save-sprice-tabulator',
                saveSpriceBatchUrl: '/pp-save-sprice-batch',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'PP Price',
                dilField: 'PP Dil%',
                invField: 'INV',
                skuField: '(Child) sku',
                soldField: 'PP L30',
                soldFieldLabel: 'PP L30',
                saveSpriceMode: 'sku',
            },
            aliexpress: {
                label: 'AliExpress',
                saveSpriceUrl: '/aliexpress/save-sprice',
                saveSpriceBatchUrl: '/aliexpress/save-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'price',
                dilField: 'dil_percent',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'AL30',
                saveSpriceMode: 'updates',
            },
            shein: {
                label: 'Shein',
                saveSpriceUrl: '/shein/save-sprice',
                saveSpriceBatchUrl: '/shein/save-sprice',
                pushPriceUrl: '/shein/pricing-push-price',
                priceField: 'special_offer',
                dilField: 'dil_percent',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'AL30',
                saveSpriceMode: 'updates',
            },
            newegg: {
                label: 'Newegg',
                saveSpriceUrl: '/newegg-pricing-save-sprice',
                saveSpriceBatchUrl: '/newegg-pricing-save-sprice-bulk',
                pushPriceUrl: '/newegg-pricing-push',
                priceField: 'price',
                cvrField: 'cvr',
                dilField: 'dil',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'l30',
                soldFieldLabel: 'L30',
                saveSpriceMode: 'sku',
            },
            faire: {
                label: 'Faire',
                saveSpriceUrl: '/faire/pricing-save-sprice',
                saveSpriceBatchUrl: '/faire/pricing-save-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'price',
                cvrField: 'cvr',
                dilField: 'dil_percent',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'AL30',
                saveSpriceMode: 'updates',
            },
            pls: {
                label: 'PLS',
                saveSpriceUrl: '/save-pls-sprice',
                pushPriceUrl: '/cvr-master-push-price',
                priceField: 'price',
                cvrField: 'CVR%',
                dilField: 'dil_pct',
                invField: 'inventory',
                skuField: 'sku',
                soldField: 'pls_l30',
                saveSpriceMode: 'sku',
            },
            mercari_wship: {
                label: 'Mercari w Ship',
                saveSpriceUrl: '/mercari-with-ship-tabulator/save-status',
                saveSpriceBatchUrl: '/mercari-with-ship-tabulator/save-status',
                pushPriceUrl: null,
                priceField: 'price',
                cvrField: 'CVR%',
                dilField: 'Dil%',
                invField: 'INV',
                skuField: 'sku',
                soldField: 'sold',
                saveSpriceMode: 'sku',
            },
            mercari_woship: {
                label: 'Mercari w/o Ship',
                saveSpriceUrl: '/mercari-without-ship-tabulator/save-status',
                saveSpriceBatchUrl: '/mercari-without-ship-tabulator/save-status',
                pushPriceUrl: null,
                priceField: 'price',
                cvrField: 'CVR%',
                dilField: 'Dil%',
                invField: 'INV',
                skuField: 'sku',
                soldField: 'sold',
                saveSpriceMode: 'sku',
            },
            fb_marketplace: {
                label: 'FB Marketplace',
                saveSpriceUrl: '/fb-marketplace-tabulator/save-sprice',
                saveSpriceBatchUrl: '/fb-marketplace-tabulator/save-sprice',
                pushPriceUrl: null,
                priceField: 'price',
                cvrField: 'CVR%',
                dilField: 'Dil',
                invField: 'INV',
                skuField: 'sku',
                soldField: 'sold',
                soldFieldLabel: 'FB L30',
                saveSpriceMode: 'sku',
            },
            vinted: {
                label: 'Vinted',
                saveSpriceUrl: '/vinted/analytics/save-sprice',
                saveSpriceBatchUrl: '/vinted/analytics/save-sprice',
                pushPriceUrl: null,
                priceField: 'price',
                cvrField: 'cvr',
                dilField: 'dil_percent',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'V L30',
                saveSpriceMode: 'updates',
            },
            instagram: {
                label: 'Instagram Shop',
                saveSpriceUrl: '/instagram/analytics/save-sprice',
                saveSpriceBatchUrl: '/instagram/analytics/save-sprice',
                pushPriceUrl: null,
                priceField: 'price',
                cvrField: 'cvr',
                dilField: 'dil_percent',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'I L30',
                saveSpriceMode: 'updates',
            },
            depop: {
                label: 'Depop',
                saveSpriceUrl: '/depop/pricing/save-sprice',
                saveSpriceBatchUrl: '/depop/pricing/save-sprice',
                pushPriceUrl: null,
                priceField: 'price',
                cvrField: 'cvr',
                dilField: 'dil_percent',
                invField: 'inv',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'D L30',
                saveSpriceMode: 'updates',
            },
            alibaba: {
                label: 'Alibaba',
                saveSpriceUrl: '/alibaba-analytics/save-sprice',
                saveSpriceBatchUrl: '/alibaba-analytics/save-sprice',
                pushPriceUrl: '/alibaba-analytics/push-price',
                priceField: 'price',
                cvrField: 'cvr',
                dilField: 'dil_percent',
                invField: 'INV',
                skuField: 'sku',
                soldField: 'al30',
                soldFieldLabel: 'AB L30',
                saveSpriceMode: 'updates',
            },
        };
        CHANNEL_PROMO_CFG.macy = CHANNEL_PROMO_CFG.macys;
        const chPromoCfg = CHANNEL_PROMO_CFG[CHANNEL_PROMO_CHANNEL] || {};
        const CH_PROMO_SAVE_URL = '/channel-promo-pricing/save';
        const CH_PROMO_RULES_BASE = '/channel-promo-pricing/' + encodeURIComponent(CHANNEL_PROMO_CHANNEL);
        /** eBay 2 / 3 use eBay 1's 0 Sold Dil→GROI table (same Apply path). */
        function chPromoSharesEbay1ZeroSoldRules() {
            return chPromoIsEbayChannel();
        }
        function chPromoZeroSoldRulesUrl() {
            const ch = chPromoSharesEbay1ZeroSoldRules() ? 'ebay1' : CHANNEL_PROMO_CHANNEL;
            return '/channel-promo-pricing/' + encodeURIComponent(ch) + '/zero-sold-prc';
        }
        const CH_PROMO_EBAY1_COUPON_URL = '/pricing-errors-fix-ebay1-coupon';
        const CH_PROMO_EBAY1_PROMOTION_URL = '/pricing-errors-fix-ebay1-promotion';

        function chPromoPushPrcHasSaleCoupon() {
            return CHANNEL_PROMO_CHANNEL === 'ebay1';
        }
        /** eBay1 PRMT% → markdown sale event (item_price_markdown) is enabled. */
        function chPromoEbay1CreateSaleEvents() {
            return true;
        }

        /** eBay1: create/add markdown sale event from PRMT%. 0 removes SKU. */
        function syncEbay1Promotion(sku, percent) {
            if (!chPromoEbay1CreateSaleEvents()) {
                return Promise.resolve({
                    ok: true,
                    skipped: true,
                    message: 'Sale event create is disabled',
                    promotion_id: null,
                    percent: percent != null ? Number(percent) : null,
                });
            }
            return new Promise(function(resolve) {
                $.ajax({
                    url: CH_PROMO_EBAY1_PROMOTION_URL,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                    data: { sku: sku, percent: percent, channel: CHANNEL_PROMO_CHANNEL, _token: chPromoCsrf() },
                }).done(function(res) {
                    resolve({
                        ok: !!(res && res.success),
                        message: (res && res.message) || '',
                        promotion_id: (res && res.promotion_id) || null,
                        percent: (res && res.percent != null) ? Number(res.percent) : null,
                    });
                }).fail(function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message)
                        || 'eBay1 sale event API error';
                    resolve({ ok: false, message: msg, promotion_id: null, percent: null });
                });
            });
        }

        function chPromoPrmtInt(d) {
            return Math.round(Math.max(0, Number(d && (d.prmt_pct != null ? d.prmt_pct : d._prmt_pct_applied)) || 0));
        }
        function chPromoLastSalePct(d) {
            return Math.round(Math.max(0, Number(d && d.PEF_SALE_PCT) || 0));
        }
        /** True when PRMT% should be synced to a 7-day sale (new, changed, remove, or last error). */
        function chPromoSaleNeedsPush(d) {
            const prmt = chPromoPrmtInt(d);
            if (prmt > 0 && (prmt < 5 || prmt > 80)) return false;
            if (String((d && d.PUSH_SALE_STATUS) || '') === 'error') return true;
            const last = chPromoLastSalePct(d);
            if (prmt === 0) return last >= 5;
            return last !== prmt;
        }
        async function pushChannelSaleEventOne(row, opts) {
            opts = opts || {};
            const silent = !!opts.silent;
            if (!chPromoEbay1CreateSaleEvents()) {
                if (!silent) chPromoToast('info', 'Sale event create is disabled — PRMT% column only');
                return { ok: true, skipped: true };
            }
            const d = row.getData() || {};
            const sku = chPromoSku(d);
            const prmt = chPromoPrmtInt(d);
            if (!sku || !chPromoIsChildRow(d)) {
                if (!silent) chPromoToast('error', 'SKU required');
                return { ok: false, skipped: true };
            }
            if (prmt > 0 && (prmt < 5 || prmt > 80)) {
                if (!silent) chPromoToast('error', 'PRMT% must be 5–80 (or 0 to remove from sales)');
                return { ok: false, skipped: true };
            }
            if (prmt === 0 && chPromoLastSalePct(d) < 5 && String(d.PUSH_SALE_STATUS || '') !== 'error') {
                if (!silent) chPromoToast('info', 'Set PRMT% first, then click Sale Event');
                return { ok: true, skipped: true };
            }
            row.update({ PUSH_SALE_STATUS: 'processing' });
            if (!silent) {
                clearTimeout(setChPromoPushPrcProgress._hideTimer);
                setChPromoPushPrcProgress({
                    active: true, done: 0, total: 1, ok: 0, fail: 0, pct: 20,
                    title: 'Pushing',
                    msg: sku + (prmt > 0 ? (' · ' + prmt + '% sale event') : ' · removing from sale'),
                });
            }
            const api = await syncEbay1Promotion(sku, prmt);
            if (api.ok) {
                const applied = prmt > 0 ? prmt : 0;
                row.update({
                    PUSH_SALE_STATUS: 'pushed',
                    PEF_SALE_PCT: applied,
                    PEF_PRMT_PROMOTION_ID: api.promotion_id || (applied ? d.PEF_PRMT_PROMOTION_ID : null),
                });
                if (!silent) {
                    setChPromoPushPrcProgress({
                        active: false, done: 1, total: 1, ok: 1, fail: 0, pct: 100,
                        title: 'Pushed',
                        msg: sku + (applied ? (' · ' + applied + '% sale') : ' · removed from sale'),
                    });
                    chPromoToast('success', api.message || (
                        applied
                            ? ('SKU on ' + applied + '% sale event (7 days)')
                            : 'SKU removed from sale events'
                    ));
                }
                return { ok: true };
            }
            row.update({ PUSH_SALE_STATUS: 'error' });
            if (!silent) {
                setChPromoPushPrcProgress({
                    active: false, done: 1, total: 1, ok: 0, fail: 1, pct: 100,
                    title: 'Push failed',
                    msg: sku + ' · ' + (api.message || 'sale event failed'),
                });
                chPromoToast('error', api.message || ('Sale Event failed for ' + sku));
            }
            return { ok: false };
        }

        function chPromoHeaderWithDelete(label, pushClass, delClass, pushTitle, delTitle) {
            return '<span class="ch-promo-header-with-del">'
                + '<button type="button" class="btn btn-sm p-0 ' + pushClass + '" title="' + chPromoEscAttr(pushTitle) + '" '
                + 'style="border:none;background:none;cursor:pointer;color:#000;font-weight:700;font-size:11px;line-height:1.15;padding:0;">'
                + chPromoEscAttr(label) + '</button>'
                + '<button type="button" class="ch-promo-col-del ' + delClass + '" title="' + chPromoEscAttr(delTitle) + '">'
                + '<i class="fa-solid fa-xmark"></i></button></span>';
        }
        function chPromoDeleteIconBtn(cls, sku, title) {
            return '<button type="button" class="ch-promo-col-del ' + cls + '" data-sku="'
                + chPromoEscAttr(sku) + '" title="' + chPromoEscAttr(title) + '">'
                + '<i class="fa-solid fa-xmark"></i></button>';
        }
        function chPromoCollectDeleteTargets(isEligible) {
            let targets = collectChPromoSelectedRows();
            let scope = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                scope = 'visible';
            }
            return {
                scope: scope,
                rows: targets.filter(function(t) { return chPromoIsChildRow(t.d) && isEligible(t.d); }),
            };
        }

        async function deleteChannelSaleEventOne(row, opts) {
            opts = opts || {};
            const d = row.getData() || {};
            const sku = chPromoSku(d);
            if (!sku) return { ok: false };
            row.update({ PUSH_SALE_STATUS: 'processing' });
            const api = await syncEbay1Promotion(sku, 0);
            if (api.ok) {
                row.update({
                    PUSH_SALE_STATUS: null,
                    PEF_SALE_PCT: 0,
                    PEF_PRMT_PROMOTION_ID: null,
                    sale_event: null,
                });
                try { row.reformat(); } catch (e) { /* ignore */ }
                if (!opts.silent) chPromoToast('success', api.message || ('Removed ' + sku + ' from sale events'));
                return { ok: true };
            }
            row.update({ PUSH_SALE_STATUS: 'error' });
            if (!opts.silent) chPromoToast('error', api.message || ('Could not remove ' + sku + ' from sale'));
            return { ok: false };
        }
        async function bulkDeleteChannelSaleEvent() {
            const pack = chPromoCollectDeleteTargets(function(d) {
                return chPromoLastSalePct(d) >= 5 || String(d.PUSH_SALE_STATUS || '') === 'pushed';
            });
            if (!pack.rows.length) {
                chPromoToast('info', 'No SKUs on a sale event to remove');
                return;
            }
            if (!confirm('Remove ' + pack.rows.length + ' ' + pack.scope + ' SKU(s) from eBay sale events?\n\nPRMT% stays. This calls the Sale Event remove function.')) return;
            let ok = 0;
            let fail = 0;
            for (let i = 0; i < pack.rows.length; i++) {
                const r = await deleteChannelSaleEventOne(pack.rows[i].row, { silent: true });
                if (r.ok) ok++; else fail++;
            }
            chPromoToast(fail && !ok ? 'error' : 'success', 'Sale Event delete: ' + ok + ' removed' + (fail ? (', ' + fail + ' failed') : ''));
        }

        async function deleteChannelCpnOne(row, opts) {
            opts = opts || {};
            const d = row.getData() || {};
            const sku = chPromoSku(d);
            if (!sku) return { ok: false };
            row.update({ PUSH_CPN_STATUS: 'processing' });
            const api = await syncEbay1CodedCoupon(sku, 0);
            if (api.ok) {
                row.update({
                    PUSH_CPN_STATUS: null,
                    PEF_COUPON_PCT: 0,
                    PEF_COUPON_CODE: null,
                    coupon_code: null,
                    PEF_COUPON_PROMOTION_ID: null,
                    push_cpn: null,
                });
                try { row.reformat(); } catch (e) { /* ignore */ }
                if (!opts.silent) chPromoToast('success', api.message || ('Removed ' + sku + ' from coupons'));
                return { ok: true };
            }
            row.update({ PUSH_CPN_STATUS: 'error' });
            if (!opts.silent) chPromoToast('error', api.message || ('Could not remove ' + sku + ' from coupon'));
            return { ok: false };
        }
        async function bulkDeleteChannelCpn() {
            const pack = chPromoCollectDeleteTargets(function(d) {
                return chPromoLastCouponPct(d) >= 5 || String(d.PUSH_CPN_STATUS || '') === 'pushed';
            });
            if (!pack.rows.length) {
                chPromoToast('info', 'No SKUs on a coupon to remove');
                return;
            }
            if (!confirm('Remove ' + pack.rows.length + ' ' + pack.scope + ' SKU(s) from eBay coupons?\n\nCPN% stays. This calls the Push CPN remove function.')) return;
            let ok = 0;
            let fail = 0;
            for (let i = 0; i < pack.rows.length; i++) {
                const r = await deleteChannelCpnOne(pack.rows[i].row, { silent: true });
                if (r.ok) ok++; else fail++;
            }
            chPromoToast(fail && !ok ? 'error' : 'success', 'Push CPN delete: ' + ok + ' removed' + (fail ? (', ' + fail + ' failed') : ''));
        }

        function deleteChannelStdPrcStatusOne(row, opts) {
            opts = opts || {};
            const d = row.getData() || {};
            const sku = chPromoSku(d);
            if (!sku) return Promise.resolve({ ok: false });
            return saveChannelPromoFields(sku, {
                push_std_prc_status: '',
                push_std_prc_value: 0,
                push_std_prc_pushed_at: '',
            }).then(function() {
                row.update({
                    PUSH_STD_PRC_STATUS: null,
                    PUSH_STD_PRC_VALUE: null,
                    push_std_prc: null,
                });
                try { row.reformat(); } catch (e) { /* ignore */ }
                if (!opts.silent) chPromoToast('success', 'Cleared Push Std Prc for ' + sku);
                return { ok: true };
            }).fail(function(xhr) {
                if (!opts.silent) {
                    chPromoToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not clear Push Std Prc');
                }
                return { ok: false };
            });
        }
        async function bulkDeleteChannelStdPrcStatus() {
            const pack = chPromoCollectDeleteTargets(function(d) {
                return String(d.PUSH_STD_PRC_STATUS || '') === 'pushed' || chPromoStdPrcLastPushed(d) > 0;
            });
            if (!pack.rows.length) {
                chPromoToast('info', 'No Push Std Prc checkmarks to clear');
                return;
            }
            if (!confirm('Clear Push Std Prc status for ' + pack.rows.length + ' ' + pack.scope + ' SKU(s)?\n\nDoes not change eBay price. Green checks become the upload icon again.')) return;
            let ok = 0;
            let fail = 0;
            for (let i = 0; i < pack.rows.length; i++) {
                const r = await deleteChannelStdPrcStatusOne(pack.rows[i].row, { silent: true });
                if (r && r.ok) ok++; else fail++;
            }
            chPromoToast(fail && !ok ? 'error' : 'success', 'Push Std Prc delete: ' + ok + ' cleared' + (fail ? (', ' + fail + ' failed') : ''));
        }
        function hideChannelPushCpnColumn() {
            if (typeof table === 'undefined' || !table) return;
            if (!confirm('Hide the Push CPN column?')) return;
            try { table.hideColumn('push_cpn'); } catch (e) { /* ignore */ }
            if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
            chPromoToast('success', 'Push CPN column hidden');
        }
        function hideChannelPushStdPrcColumn() {
            if (typeof table === 'undefined' || !table) return;
            if (!confirm('Hide the Push Std Prc column?')) return;
            try { table.hideColumn('push_std_prc'); } catch (e) { /* ignore */ }
            if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
            if (typeof chPromoToast === 'function') chPromoToast('success', 'Push Std Prc column hidden');
        }
        function hideChannelPushPrcColumn() {
            if (typeof table === 'undefined' || !table) return;
            if (!confirm('Hide the Push Prc column?')) return;
            try { table.hideColumn('push_prc'); } catch (e) { /* ignore */ }
            if (typeof saveColumnVisibilityToServer === 'function') saveColumnVisibilityToServer();
            if (typeof chPromoToast === 'function') chPromoToast('success', 'Push Prc column hidden');
        }

        let chPromoSaleEventBusy = false;
        async function bulkPushChannelSaleEvent() {
            if (!chPromoEbay1CreateSaleEvents() || CHANNEL_PROMO_CHANNEL !== 'ebay1') {
                chPromoToast('info', 'Sale event create is disabled — change Dil vs PRMT numbers to fill the PRMT% column');
                return;
            }
            if (chPromoSaleEventBusy) {
                chPromoToast('info', 'Sale Event already running');
                return;
            }
            let targets = collectChPromoSelectedRows();
            let scopeLabel = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                scopeLabel = 'visible';
            }
            const eligible = targets.filter(function(t) { return chPromoSaleNeedsPush(t.d); });
            const skipped = targets.length - eligible.length;
            if (!eligible.length) {
                chPromoToast('info', skipped
                    ? ('No sale-event changes (' + skipped + ' already on matching % or PRMT% not 5–80)')
                    : 'No SKUs for Sale Event');
                return;
            }
            if (!confirm(
                'Push Sale Event for ' + eligible.length + ' ' + scopeLabel + ' SKU(s)?\n\n'
                + 'Creates a 7-day sale at that PRMT% if needed, then adds the SKU.\n'
                + 'If PRMT% changed, the SKU is removed from the old % sale first.\n'
                + (skipped ? skipped + ' already on the matching sale will be skipped.' : '')
            )) return;
            chPromoSaleEventBusy = true;
            let ok = 0, fail = 0, done = 0;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            setChPromoPushPrcProgress({
                active: true, done: 0, total: eligible.length, ok: 0, fail: 0, pct: 5,
                title: 'Pushing',
                msg: 'Starting ' + eligible.length + ' sale event(s)…',
            });
            try {
                await chPromoMapLimit(eligible, 3, async function(item) {
                    const sku = chPromoSku(item.d);
                    const res = await pushChannelSaleEventOne(item.row, { silent: true });
                    if (res && res.ok && !res.skipped) ok++;
                    else if (!(res && res.skipped)) fail++;
                    done++;
                    setChPromoPushPrcProgress({
                        active: true, done: done, total: eligible.length, ok: ok, fail: fail,
                        title: 'Pushing',
                        msg: sku + ' · sale event',
                    });
                });
            } finally {
                chPromoSaleEventBusy = false;
                setChPromoPushPrcProgress({
                    active: false, done: eligible.length, total: eligible.length, ok: ok, fail: fail, pct: 100,
                    title: fail && !ok ? 'Push failed' : 'Pushed',
                    msg: ok + ' ok' + (fail ? (' · ' + fail + ' failed') : ''),
                });
            }
            chPromoToast(
                fail && !ok ? 'error' : 'success',
                'Sale Event: ' + ok + ' ok' + (fail ? (' / ' + fail + ' fail') : '')
                + (skipped ? ('; skipped ' + skipped) : '')
            );
            if (typeof table !== 'undefined' && table) table.redraw(true);
        }

        function chPromoPushPrmtCollectEligible() {
            const seen = new Set();
            const out = [];
            function addListing(parentD) {
                const children = chPromoListingChildren(parentD);
                const prmt = chPromoParentPrmt(parentD, children);
                const seed = children.find(function(t) {
                    return String((t.d && (t.d.eBay_item_id || t.d.item_id)) || '').trim();
                }) || children[0];
                if (!seed) return;
                const k = chPromoSkuKey(chPromoSku(seed.d));
                if (!k || seen.has(k)) return;
                seen.add(k);
                out.push({ row: seed.row, d: seed.d, prmt: prmt });
            }
            const selectedParents = collectChPromoSelectedParentRows();
            if (selectedParents.length) {
                selectedParents.forEach(function(p) { addListing(p.d); });
                return out;
            }
            const selectedKids = collectChPromoSelectedRows();
            if (selectedKids.length) {
                selectedKids.forEach(function(t) { addListing(t.d); });
                return out;
            }
            let hadParent = false;
            chPromoEachTableRow(function(row, d) {
                if (chPromoIsParentRow(d)) {
                    hadParent = true;
                    addListing(d);
                }
            });
            if (hadParent) return out;
            chPromoEachTableRow(function(row, d) {
                if (chPromoIsChildRow(d)) addListing(d);
            });
            return out;
        }
        /** Same live spinner as Push Prc / Push Std Prc (Tabulator does not always redraw from status-only fields). */
        function chPromoPaintPushSpinner(btn, title) {
            if (!btn) return;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin" style="font-size:14px;"></i>';
            btn.style.color = '#ffc107';
            if (title) btn.title = title;
        }
        function chPromoRefreshPushCell(row, field, btnSelector, statusKey, title) {
            if (!row) return;
            try {
                const cell = row.getCell && row.getCell(field);
                if (cell && typeof cell.reformat === 'function') cell.reformat();
            } catch (e) { /* ignore */ }
            try {
                const d = row.getData() || {};
                if (String(d[statusKey] || '') !== 'processing') return;
                const el = (row.getElement && row.getElement()) || null;
                const btn = el && el.querySelector && el.querySelector(btnSelector);
                chPromoPaintPushSpinner(btn, title);
            } catch (e) { /* ignore */ }
        }
        /** Walk every table row (all pages + tree children). table.getRows() is current page only. */
        function chPromoEachTableRow(fn) {
            if (typeof table === 'undefined' || !table || typeof fn !== 'function') return;
            const seen = new Set();
            function walk(row) {
                if (!row || seen.has(row)) return;
                seen.add(row);
                try { fn(row, row.getData() || {}); } catch (e) { /* ignore */ }
                if (typeof row.getTreeChildren === 'function') {
                    (row.getTreeChildren() || []).forEach(walk);
                }
            }
            let rows = [];
            try { rows = table.getRows() || []; } catch (e) { rows = []; }
            if (!rows.length) {
                try { rows = table.getRows('active') || []; } catch (e) { rows = []; }
            }
            rows.forEach(walk);
        }
        function chPromoPatchRowData(row, patch) {
            if (!patch || typeof patch !== 'object') return;
            if (typeof window.chPushSafeRowUpdate === 'function') {
                window.chPushSafeRowUpdate(row, patch);
                return;
            }
            try {
                const d = (row && typeof row.getData === 'function') ? row.getData() : null;
                if (d && typeof d === 'object') Object.assign(d, patch);
            } catch (e) { /* ignore */ }
        }
        let chPromoPrmtTaskSig = '';
        function applyChannelPushPrmtTaskStatusesToTable(tasks) {
            if (typeof table === 'undefined' || !table || !Array.isArray(tasks)) return;
            chPromoPushPrmtLastTasks = tasks;
            // Polled every second: skip when nothing changed (avoids needless re-render / scroll jumps).
            const sig = tasks.length + '|' + tasks.map(function(t) {
                return (t && t.sku ? t.sku : '') + ':' + (t && t.status ? t.status : '');
            }).join(',');
            if (sig === chPromoPrmtTaskSig) return;
            chPromoPrmtTaskSig = sig;
            // Keep the user's horizontal / vertical scroll across the re-render below.
            let holder = null;
            let keepLeft = 0;
            let keepTop = 0;
            try {
                holder = table.element && table.element.querySelector('.tabulator-tableholder');
                if (holder) { keepLeft = holder.scrollLeft; keepTop = holder.scrollTop; }
            } catch (e) { holder = null; }
            const bySku = {};
            tasks.forEach(function(t) {
                if (t && t.sku) bySku[chPromoSkuKey(t.sku)] = t;
            });
            chPromoEachTableRow(function(row, d) {
                if (!chPromoIsChildRow(d)) return;
                const t = bySku[chPromoSkuKey(chPromoSku(d))];
                if (!t) return;
                const st = String(t.status || '');
                if (st === 'ok') {
                    const pct = t.prmt != null ? Math.round(Number(t.prmt) || 0) : chPromoPrmtInt(d);
                    const patch = {
                        PUSH_SALE_STATUS: 'pushed',
                        PEF_SALE_PCT: pct > 0 ? pct : 0,
                        PEF_PRMT_PROMOTION_ID: t.promotion_id || d.PEF_PRMT_PROMOTION_ID || null,
                        push_prmt: 'pushed',
                    };
                    row.update(patch);
                    const parent = chPromoParentName(d).toUpperCase();
                    const itemId = String(d.eBay_item_id || d.item_id || '').trim();
                    chPromoEachTableRow(function(r2, d2) {
                        if (r2 === row) return;
                        const sameItem = itemId && String(d2.eBay_item_id || d2.item_id || '').trim() === itemId;
                        const sameParent = parent && chPromoParentName(d2).toUpperCase() === parent;
                        if (!sameItem && !sameParent) return;
                        r2.update(patch);
                    });
                } else if (st === 'failed') {
                    row.update({ PUSH_SALE_STATUS: 'error', push_prmt: 'error' });
                } else if (st === 'pushing' || st === 'pending' || st === 'queued') {
                    row.update({ PUSH_SALE_STATUS: 'processing', push_prmt: 'processing' });
                }
            });
            try { table.redraw(true); } catch (e) { /* ignore */ }
            chPromoEachTableRow(function(row, d) {
                if (String(d.PUSH_SALE_STATUS || '') === 'processing') {
                    chPromoRefreshPushCell(row, 'push_prmt', '.ch-promo-push-prmt-btn', 'PUSH_SALE_STATUS', 'Pushing PRMT%…');
                }
            });
            chPromoSyncParentPushButtons('prmt');
            if (holder) {
                const restore = function() {
                    try { holder.scrollLeft = keepLeft; holder.scrollTop = keepTop; } catch (e) { /* ignore */ }
                };
                restore();
                requestAnimationFrame(restore);
            }
        }
        function stopChannelPushPrmtPoll() {
            if (chPromoPushPrmtPollTimer) {
                clearInterval(chPromoPushPrmtPollTimer);
                chPromoPushPrmtPollTimer = null;
            }
        }
        function pollChannelPushPrmtStatus() {
            if (!chPromoPushPrmtQueueEnabled) return;
            $.ajax({
                url: CH_PROMO_PUSH_PRMT_QUEUE_URL + '/status',
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                timeout: 20000,
            }).done(function(resp) {
                if (!resp) return;
                const active = !!resp.active;
                const applied = chPromoApplyQueuedPushStatus('prmt', chPromoPushPrmtWatching, resp, 'Pushing PRMT%');
                chPromoPushPrmtWatching = applied.watching;
                applyChannelPushPrmtTaskStatusesToTable(resp.tasks || []);
                if (!active) {
                    stopChannelPushPrmtPoll();
                    const toastKey = applied.jobStatus + '|' + applied.ok + '|' + applied.fail + '|' + applied.total;
                    if (applied.shouldToast && toastKey !== chPromoPushPrmtLastToastKey) {
                        chPromoPushPrmtLastToastKey = toastKey;
                        chPromoToast(
                            applied.fail && !applied.ok ? 'error' : 'success',
                            resp.message || ('Push PRMT%: ' + applied.ok + ' ok' + (applied.fail ? (', ' + applied.fail + ' failed') : ''))
                        );
                    }
                }
            });
        }
        function startChannelPushPrmtPoll() {
            stopChannelPushPrmtPoll();
            chPromoPushPrmtPollTimer = setInterval(pollChannelPushPrmtStatus, 1000);
            pollChannelPushPrmtStatus();
        }
        function cancelChannelPushPrmtJob() {
            if (!confirm('Cancel remaining Push PRMT% jobs?')) return;
            $.ajax({
                url: CH_PROMO_PUSH_PRMT_QUEUE_URL + '/cancel',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: { _token: chPromoCsrf() },
            }).done(function(resp) {
                chPromoToast('success', (resp && resp.message) || 'Push PRMT% cancelled');
                pollChannelPushPrmtStatus();
            }).fail(function(xhr) {
                chPromoToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Cancel failed');
            });
        }
        /** Queue SKUs in chunks of 25; worker processes 10 at a time. */
        async function queueChannelPushPrmtItems(items) {
            if (!items || !items.length) {
                chPromoToast('error', 'Nothing to queue');
                return;
            }
            chPromoPushPrmtWatching = true;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            setChPromoPushPrcProgress({
                active: true, done: 0, total: items.length, ok: 0, fail: 0, pct: 5,
                cancelable: true, title: 'Pushing PRMT%',
                msg: 'Queuing ' + items.length + ' SKU(s) in chunks of ' + CH_PROMO_PUSH_PRMT_CHUNK + '…',
            });
            const chunks = [];
            for (let i = 0; i < items.length; i += CH_PROMO_PUSH_PRMT_CHUNK) {
                chunks.push(items.slice(i, i + CH_PROMO_PUSH_PRMT_CHUNK));
            }
            try {
                for (let c = 0; c < chunks.length; c++) {
                    await $.ajax({
                        url: CH_PROMO_PUSH_PRMT_QUEUE_URL,
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                        data: { _token: chPromoCsrf(), items: chunks[c] },
                        timeout: 60000,
                    });
                    setChPromoPushPrcProgress({
                        active: true, done: 0, total: items.length, pct: Math.min(15, Math.round(((c + 1) / chunks.length) * 12)),
                        cancelable: true, title: 'Pushing PRMT%',
                        msg: 'Queued chunk ' + (c + 1) + '/' + chunks.length,
                    });
                }
                chPromoToast('success', 'Queued ' + items.length + ' Push PRMT% job(s) in ' + chunks.length + ' chunk(s)');
                startChannelPushPrmtPoll();
            } catch (xhr) {
                const msg = (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not queue Push PRMT%';
                chPromoToast('error', msg);
                setChPromoPushPrcProgress({ active: false, done: 0, total: 0, msg: msg });
                // Job may already be running/finished — keep polling so spinners clear.
                startChannelPushPrmtPoll();
            }
        }
        function queueChannelPushPrmtRows(rows) {
            const items = [];
            rows.forEach(function(item) {
                const d = item.d || item.row.getData();
                if (chPromoIsParentRow(d)) return;
                const sku = chPromoSku(d);
                const prmt = item.prmt != null ? item.prmt : chPromoPrmtInt(d);
                if (!sku) return;
                item.row.update({ PUSH_SALE_STATUS: 'processing', push_prmt: 'processing' });
                chPromoRefreshPushCell(item.row, 'push_prmt', '.ch-promo-push-prmt-btn', 'PUSH_SALE_STATUS', 'Pushing PRMT%…');
                items.push({ sku: sku, prmt: prmt });
            });
            if (typeof table !== 'undefined' && table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
            return queueChannelPushPrmtItems(items);
        }
        function chPromoFindParentRowForChild(d) {
            const parent = chPromoParentName(d).toUpperCase();
            const itemId = String((d && (d.eBay_item_id || d.item_id || d.ebay_item_id)) || '').trim();
            let found = null;
            chPromoEachTableRow(function(row, pd) {
                if (found || !chPromoIsParentRow(pd)) return;
                const sameItem = itemId && String(pd.eBay_item_id || pd.item_id || pd.ebay_item_id || '').trim() === itemId;
                const sameParent = parent && chPromoParentName(pd).toUpperCase() === parent;
                if (sameItem || sameParent) found = row;
            });
            return found;
        }
        function pushChannelPrmtFromChild(row) {
            const d = row.getData() || {};
            const parentRow = chPromoFindParentRowForChild(d);
            if (parentRow) {
                pushChannelPrmtFromParent(parentRow);
                return;
            }
            const sku = chPromoSku(d);
            const prmt = chPromoPrmtInt(d);
            if (!sku) {
                chPromoToast('error', 'SKU required');
                return;
            }
            if (prmt > 0 && (prmt < 5 || prmt > 80)) {
                chPromoToast('error', 'PRMT% must be 5–80 (or 0 to remove from sales)');
                return;
            }
            if (prmt === 0 && chPromoLastSalePct(d) < 5 && String(d.PUSH_SALE_STATUS || '') !== 'error') {
                chPromoToast('info', 'Set PRMT% first, then Push PRmt %');
                return;
            }
            if (!confirm(
                'Queue Push PRMT% for ' + sku + '?\n\n'
                + (prmt > 0
                    ? ('7-day ' + prmt + '% markdown for this listing.')
                    : 'Remove this listing from sale events.')
            )) {
                return;
            }
            queueChannelPushPrmtRows([{ row: row, d: d, prmt: prmt }]);
        }
        function pushChannelPrmtQueued(row) {
            const d = row.getData() || {};
            if (chPromoIsParentRow(d)) {
                pushChannelPrmtFromParent(row);
                return;
            }
            pushChannelPrmtFromChild(row);
        }
        function pushChannelPrmtFromParent(row) {
            const d = row.getData() || {};
            const children = chPromoListingChildren(d);
            const parentName = chPromoParentName(d) || chPromoSku(d) || 'this listing';
            if (!children.length) {
                chPromoToast('error', 'No child SKUs on ' + parentName);
                return;
            }
            const prmt = chPromoParentPrmt(d, children);
            if (prmt > 0 && (prmt < 5 || prmt > 80)) {
                chPromoToast('error', 'PRMT% must be 5–80 (or 0 to remove from sales)');
                return;
            }
            if (prmt === 0 && !children.some(function(t) { return chPromoLastSalePct(t.d) >= 5 || chPromoLastSalePct(d) >= 5; })
                && String(d.PUSH_SALE_STATUS || '') !== 'error') {
                chPromoToast('info', 'Set parent PRMT% first, then Push PRmt %');
                return;
            }
            const seed = children.find(function(t) {
                return String((t.d && (t.d.eBay_item_id || t.d.item_id)) || '').trim();
            }) || children[0];
            const seedSku = chPromoSku(seed.d);
            if (!seedSku) {
                chPromoToast('error', 'No child SKU with an eBay listing id on ' + parentName);
                return;
            }
            if (!confirm(
                'Queue Push PRMT% for listing ' + parentName + '?\n\n'
                + (prmt > 0
                    ? ('7-day ' + prmt + '% markdown for all ' + children.length + ' variation(s).')
                    : 'Remove this listing from sale events.')
                + '\nOne eBay job — the sale applies to every child on the item id.'
            )) {
                return;
            }
            row.update({ PUSH_SALE_STATUS: 'processing', push_prmt: 'processing' });
            chPromoRefreshPushCell(row, 'push_prmt', '.ch-promo-push-prmt-btn', 'PUSH_SALE_STATUS', 'Pushing PRMT%…');
            seed.row.update({ PUSH_SALE_STATUS: 'processing', push_prmt: 'processing' });
            queueChannelPushPrmtItems([{ sku: seedSku, prmt: prmt }]);
        }
        function bulkPushChannelPrmtQueued() {
            if (!chPromoPushPrmtQueueEnabled) {
                chPromoToast('error', 'Push PRMT% queue is eBay 1 / 2 / 3 only');
                return;
            }
            const eligible = chPromoPushPrmtCollectEligible();
            if (!eligible.length) {
                chPromoToast('info', 'No SKUs with PRMT% changes to push');
                return;
            }
            if (!confirm(
                'Queue Push PRMT% for ' + eligible.length + ' SKU(s)?\n\n'
                + 'Same as eBay 1 Sale Event: 7-day markdown at PRMT%.\n'
                + 'Queued in chunks of ' + CH_PROMO_PUSH_PRMT_CHUNK + '; worker processes 10 at a time.\n'
                + 'Safe to refresh — progress continues.'
            )) {
                eligible.forEach(function(t) {
                    chPromoRefreshPushCell(t.row, 'push_prmt', '.ch-promo-push-prmt-btn', 'PUSH_SALE_STATUS', 'Pushing PRMT%…');
                });
                return;
            }
            queueChannelPushPrmtRows(eligible);
        }

        function channelPromoPushPrmtColumn() {
            return {
                title: 'Push PRmt %',
                field: 'push_prmt',
                width: 72,
                hozAlign: 'center',
                vertAlign: 'middle',
                headerSort: false,
                headerTooltip: 'Push PRMT% — 7-day markdown for the listing. Click the icon on a SKU or parent. Click header to bulk selected (or visible) rows.',
                titleFormatter: function() {
                    return '<button type="button" class="btn btn-sm p-0 ch-promo-push-prmt-header-btn" '
                        + 'title="Bulk queue Push PRMT% for selected (or visible) listings" '
                        + 'style="border:none;background:none;cursor:pointer;color:#000;'
                        + 'font-weight:700;font-size:11px;line-height:1.15;padding:0;">'
                        + 'Push PRmt %</button>';
                },
                headerClick: function(e) {
                    if (e.target.closest('.ch-promo-push-prmt-header-btn')) {
                        e.stopPropagation();
                        e.preventDefault();
                        bulkPushChannelPrmtQueued();
                        return false;
                    }
                },
                formatter: function(cell) {
                    const d = cell.getRow().getData() || {};
                    const isParent = chPromoIsParentRow(d);
                    if (!isParent && !chPromoIsChildRow(d)) return '';
                    const children = isParent ? chPromoListingChildren(d) : [];
                    const sku = chPromoSku(d);
                    const prmt = isParent ? chPromoParentPrmt(d, children) : chPromoPrmtInt(d);
                    const last = isParent && children.length
                        ? Math.max.apply(null, children.map(function(t) { return chPromoLastSalePct(t.d); }).concat([chPromoLastSalePct(d)]))
                        : chPromoLastSalePct(d);
                    const status = String(d.PUSH_SALE_STATUS || '')
                        || (isParent ? chPromoParentPushStatus(children, 'PUSH_SALE_STATUS') : '');
                    const needs = isParent
                        ? (children.some(function(t) { return chPromoSaleNeedsPush(t.d); })
                            || (children.length === 0 && chPromoSaleNeedsPush(d)))
                        : chPromoSaleNeedsPush(d);
                    if (prmt > 0 && (prmt < 5 || prmt > 80)) {
                        return '<span style="color:#adb5bd;" title="eBay sale % must be 5–80">—</span>';
                    }
                    if (prmt === 0 && last < 5 && status !== 'error') {
                        return '<span style="color:#adb5bd;" title="Set PRMT% then click to queue a 7-day sale">—</span>';
                    }
                    let icon = '<i class="fas fa-upload"></i>';
                    let color = '#FF9900';
                    let tip = prmt > 0
                        ? (isParent
                            ? ('Queue 7-day ' + prmt + '% sale for this listing (' + children.length + ' SKU)')
                            : ('Queue 7-day ' + prmt + '% sale for this listing'))
                        : 'Queue remove this listing from sale events';
                    if (status === 'processing') {
                        icon = '<i class="fas fa-spinner fa-spin" style="font-size:14px;"></i>';
                        color = '#ffc107';
                        tip = 'Pushing PRMT%…';
                    } else if (status === 'error') {
                        icon = '<i class="fa-solid fa-xmark"></i>';
                        color = '#dc3545';
                        tip = 'Last Push PRMT% failed — click to retry';
                    } else if (!needs) {
                        icon = '<i class="fa-solid fa-check-double"></i>';
                        color = '#28a745';
                        tip = 'Listing on ' + last + '% sale event — click to queue again';
                    } else if (last >= 5 && prmt > 0 && last !== prmt) {
                        tip = 'PRMT% changed ' + last + '% → ' + prmt + '% — click to queue listing';
                    } else if (prmt === 0 && last >= 5) {
                        icon = '<i class="fa-solid fa-xmark"></i>';
                        color = '#dc3545';
                        tip = 'PRMT% is 0 — click to queue remove from ' + last + '% sale';
                    }
                    return '<button type="button" class="btn btn-sm p-0 ch-promo-push-prmt-btn" '
                        + 'data-sku="' + chPromoEscAttr(sku) + '" '
                        + 'title="' + chPromoEscAttr(tip) + '" '
                        + 'style="border:none;background:none;cursor:pointer;color:' + color
                        + ';padding:0;line-height:1;vertical-align:middle;">'
                        + icon + '</button>';
                },
                cellClick: function(e, cell) {
                    const btn = e.target.closest('.ch-promo-push-prmt-btn');
                    if (!btn) return;
                    e.stopPropagation();
                    e.preventDefault();
                    const d = cell.getRow().getData() || {};
                    if (String(d.PUSH_SALE_STATUS || '') === 'processing') return false;
                    const selectedParents = collectChPromoSelectedParentRows();
                    const selectedKids = collectChPromoSelectedRows();
                    const clickedKey = chPromoSkuKey(chPromoSku(d));
                    if (chPromoIsParentRow(d)
                        && selectedParents.length > 1
                        && selectedParents.some(function(t) {
                            return chPromoSkuKey(chPromoSku(t.d)) === clickedKey;
                        })) {
                        chPromoPaintPushSpinner(btn, 'Pushing PRMT%…');
                        bulkPushChannelPrmtQueued();
                        return false;
                    }
                    if (chPromoIsChildRow(d)
                        && selectedKids.length > 1
                        && selectedKids.some(function(t) {
                            return chPromoSkuKey(chPromoSku(t.d)) === clickedKey;
                        })) {
                        chPromoPaintPushSpinner(btn, 'Pushing PRMT%…');
                        bulkPushChannelPrmtQueued();
                        return false;
                    }
                    chPromoPaintPushSpinner(btn, 'Pushing PRMT%…');
                    pushChannelPrmtQueued(cell.getRow());
                    return false;
                },
            };
        }

        function chPromoPushCpnCollectEligible() {
            const seen = new Set();
            const out = [];
            function addChildren(parentD) {
                chPromoListingChildren(parentD).forEach(function(t) {
                    const k = chPromoSkuKey(chPromoSku(t.d));
                    if (!k || seen.has(k) || !chPromoCpnNeedsPush(t.d)) return;
                    seen.add(k);
                    out.push(t);
                });
            }
            const selectedParents = collectChPromoSelectedParentRows();
            if (selectedParents.length) {
                selectedParents.forEach(function(p) { addChildren(p.d); });
                return out;
            }
            const selectedKids = collectChPromoSelectedRows();
            if (selectedKids.length) {
                selectedKids.forEach(function(t) { addChildren(t.d); });
                return out;
            }
            let hadParent = false;
            chPromoEachTableRow(function(row, d) {
                if (chPromoIsParentRow(d)) {
                    hadParent = true;
                    addChildren(d);
                }
            });
            if (hadParent) return out;
            chPromoEachTableRow(function(row, d) {
                if (chPromoIsChildRow(d)) addChildren(d);
            });
            return out;
        }
        function applyChannelPushCpnTaskStatusesToTable(tasks) {
            if (typeof table === 'undefined' || !table || !Array.isArray(tasks)) return;
            const bySku = {};
            tasks.forEach(function(t) {
                if (t && t.sku) bySku[String(t.sku).toUpperCase()] = t;
            });
            chPromoEachTableRow(function(row, d) {
                if (!chPromoIsChildRow(d)) return;
                const sku = chPromoSku(d).toUpperCase();
                const t = bySku[sku];
                if (!t) return;
                const st = String(t.status || '');
                if (st === 'ok') {
                    const pct = t.cpn != null ? Math.round(Number(t.cpn) || 0) : chPromoCpnInt(d);
                    const code = t.coupon_code || (pct > 0 ? ('SAVE' + String(pct).padStart(2, '0') + 'PCT') : null);
                    row.update({
                        PUSH_CPN_STATUS: 'pushed',
                        PEF_COUPON_PCT: pct > 0 ? pct : 0,
                        PEF_COUPON_CODE: pct > 0 ? code : null,
                        coupon_code: pct > 0 ? code : null,
                        push_cpn: 'pushed',
                    });
                } else if (st === 'failed') {
                    row.update({ PUSH_CPN_STATUS: 'error', push_cpn: 'error' });
                } else if (st === 'pushing' || st === 'pending' || st === 'queued') {
                    row.update({ PUSH_CPN_STATUS: 'processing', push_cpn: 'processing' });
                }
                chPromoRefreshPushCell(
                    row,
                    'push_cpn',
                    '.ch-promo-push-cpn-queue-btn, .ch-promo-push-cpn-col-btn',
                    'PUSH_CPN_STATUS',
                    'Pushing CPN%…'
                );
            });
            try { table.redraw(true); } catch (e) { /* ignore */ }
            chPromoSyncParentPushButtons('cpn');
        }
        function stopChannelPushCpnPoll() {
            if (chPromoPushCpnPollTimer) {
                clearInterval(chPromoPushCpnPollTimer);
                chPromoPushCpnPollTimer = null;
            }
        }
        function pollChannelPushCpnStatus() {
            if (!chPromoPushCpnQueueEnabled) return;
            $.ajax({
                url: CH_PROMO_PUSH_CPN_QUEUE_URL + '/status',
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                timeout: 20000,
            }).done(function(resp) {
                if (!resp) return;
                const active = !!resp.active;
                const applied = chPromoApplyQueuedPushStatus('cpn', chPromoPushCpnWatching, resp, 'Pushing CPN%');
                chPromoPushCpnWatching = applied.watching;
                applyChannelPushCpnTaskStatusesToTable(resp.tasks || []);
                if (!active) {
                    stopChannelPushCpnPoll();
                    const toastKey = applied.jobStatus + '|' + applied.ok + '|' + applied.fail + '|' + applied.total;
                    if (applied.shouldToast && toastKey !== chPromoPushCpnLastToastKey) {
                        chPromoPushCpnLastToastKey = toastKey;
                        chPromoToast(
                            applied.fail && !applied.ok ? 'error' : 'success',
                            resp.message || ('Push CPN%: ' + applied.ok + ' ok' + (applied.fail ? (', ' + applied.fail + ' failed') : ''))
                        );
                    }
                }
            });
        }
        function startChannelPushCpnPoll() {
            stopChannelPushCpnPoll();
            chPromoPushCpnPollTimer = setInterval(pollChannelPushCpnStatus, 1000);
            pollChannelPushCpnStatus();
        }
        function cancelChannelPushCpnJob() {
            if (!confirm('Cancel remaining Push CPN% jobs?')) return;
            $.ajax({
                url: CH_PROMO_PUSH_CPN_QUEUE_URL + '/cancel',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: { _token: chPromoCsrf() },
            }).done(function(resp) {
                chPromoToast('success', (resp && resp.message) || 'Push CPN% cancelled');
                pollChannelPushCpnStatus();
            }).fail(function(xhr) {
                chPromoToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Cancel failed');
            });
        }
        /** Queue SKUs in chunks of 25; worker processes 10 at a time. */
        async function queueChannelPushCpnItems(items) {
            if (!items || !items.length) {
                chPromoToast('error', 'Nothing to queue');
                return;
            }
            chPromoPushCpnWatching = true;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            setChPromoPushPrcProgress({
                active: true, done: 0, total: items.length, ok: 0, fail: 0, pct: 5,
                cancelable: true, title: 'Pushing CPN%',
                msg: 'Queuing ' + items.length + ' SKU(s) in chunks of ' + CH_PROMO_PUSH_CPN_CHUNK + '…',
            });
            const chunks = [];
            for (let i = 0; i < items.length; i += CH_PROMO_PUSH_CPN_CHUNK) {
                chunks.push(items.slice(i, i + CH_PROMO_PUSH_CPN_CHUNK));
            }
            try {
                for (let c = 0; c < chunks.length; c++) {
                    await $.ajax({
                        url: CH_PROMO_PUSH_CPN_QUEUE_URL,
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                        data: { _token: chPromoCsrf(), items: chunks[c] },
                        timeout: 60000,
                    });
                    setChPromoPushPrcProgress({
                        active: true, done: 0, total: items.length, pct: Math.min(15, Math.round(((c + 1) / chunks.length) * 12)),
                        cancelable: true, title: 'Pushing CPN%',
                        msg: 'Queued chunk ' + (c + 1) + '/' + chunks.length,
                    });
                }
                chPromoToast('success', 'Queued ' + items.length + ' Push CPN% job(s) in ' + chunks.length + ' chunk(s)');
                startChannelPushCpnPoll();
            } catch (xhr) {
                const msg = (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'Could not queue Push CPN%';
                chPromoToast('error', msg);
                setChPromoPushPrcProgress({ active: false, done: 0, total: 0, msg: msg });
            }
        }
        function queueChannelPushCpnRows(rows) {
            const items = [];
            rows.forEach(function(item) {
                const d = item.d || item.row.getData();
                if (chPromoIsParentRow(d)) return;
                const sku = chPromoSku(d);
                const cpn = chPromoCpnInt(d);
                if (!sku) return;
                item.row.update({ PUSH_CPN_STATUS: 'processing', push_cpn: 'processing' });
                chPromoRefreshPushCell(
                    item.row,
                    'push_cpn',
                    '.ch-promo-push-cpn-queue-btn, .ch-promo-push-cpn-col-btn',
                    'PUSH_CPN_STATUS',
                    'Pushing CPN%…'
                );
                items.push({ sku: sku, cpn: cpn });
            });
            if (typeof table !== 'undefined' && table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
            return queueChannelPushCpnItems(items);
        }
        function pushChannelCpnFromChild(row) {
            const d = row.getData() || {};
            const parentRow = chPromoFindParentRowForChild(d);
            if (parentRow) {
                pushChannelCpnFromParent(parentRow);
                return;
            }
            if (!chPromoCpnNeedsPush(d) && String(d.PUSH_CPN_STATUS || '') !== 'error') {
                chPromoToast('info', 'SKU already on matching coupon');
                return;
            }
            const sku = chPromoSku(d);
            const cpn = chPromoCpnInt(d);
            if (!sku) {
                chPromoToast('error', 'SKU required');
                return;
            }
            if (cpn > 0 && (cpn < 5 || cpn > 80)) {
                chPromoToast('error', 'CPN% must be 5–80 (or 0 to remove from coupons)');
                return;
            }
            if (!confirm(
                'Queue Push CPN% for ' + sku + '?\n\n'
                + (cpn > 0
                    ? ('Public coded coupon SAVE' + String(cpn).padStart(2, '0') + 'PCT at ' + cpn + '%.')
                    : 'Remove this listing from coupon campaigns.')
            )) {
                return;
            }
            queueChannelPushCpnRows([{ row: row, d: d }]);
        }
        function pushChannelCpnQueued(row) {
            const d = row.getData() || {};
            if (chPromoIsParentRow(d)) {
                pushChannelCpnFromParent(row);
                return;
            }
            pushChannelCpnFromChild(row);
        }
        function pushChannelCpnFromParent(row) {
            const d = row.getData() || {};
            const children = chPromoListingChildren(d);
            const parentName = chPromoParentName(d) || chPromoSku(d) || 'this listing';
            if (!children.length) {
                chPromoToast('error', 'No child SKUs on ' + parentName);
                return;
            }
            const cpn = chPromoParentCpn(d, children);
            if (cpn > 0 && (cpn < 5 || cpn > 80)) {
                chPromoToast('error', 'CPN% must be 5–80 (or 0 to remove from coupons)');
                return;
            }
            const eligible = children.filter(function(t) {
                return chPromoCpnNeedsPush(t.d) || String(t.d.PUSH_CPN_STATUS || '') === 'error';
            });
            if (!eligible.length) {
                chPromoToast('info', 'Listing already on matching coupon for ' + parentName);
                return;
            }
            if (!confirm(
                'Queue Push CPN% for ' + eligible.length + ' SKU(s) on ' + parentName + '?\n\n'
                + (cpn > 0
                    ? ('Public coded coupon SAVE' + String(cpn).padStart(2, '0') + 'PCT at ' + cpn + '%.')
                    : 'Remove this listing from coupon campaigns.')
                + '\nRuns in the background in chunks — safe to refresh.'
            )) {
                return;
            }
            row.update({ PUSH_CPN_STATUS: 'processing', push_cpn: 'processing' });
            chPromoRefreshPushCell(row, 'push_cpn', '.ch-promo-push-cpn-queue-btn, .ch-promo-push-cpn-col-btn', 'PUSH_CPN_STATUS', 'Pushing CPN%…');
            queueChannelPushCpnRows(eligible);
        }
        function bulkPushChannelCpnQueued() {
            if (!chPromoPushCpnQueueEnabled) {
                chPromoToast('error', 'Push CPN% queue is eBay 2 / eBay 3 only');
                return;
            }
            const eligible = chPromoPushCpnCollectEligible();
            if (!eligible.length) {
                chPromoToast('info', 'No SKUs with CPN% changes to push');
                return;
            }
            if (!confirm(
                'Queue Push CPN% for ' + eligible.length + ' SKU(s)?\n\n'
                + 'Same as eBay 1 Push CPN: public coded coupon SAVE{nn}PCT at CPN%.\n'
                + 'Queued in chunks of ' + CH_PROMO_PUSH_CPN_CHUNK + '; worker processes 10 at a time.\n'
                + 'Safe to refresh — progress continues.'
            )) {
                eligible.forEach(function(t) {
                    chPromoRefreshPushCell(t.row, 'push_cpn', '.ch-promo-push-cpn-queue-btn, .ch-promo-push-cpn-col-btn', 'PUSH_CPN_STATUS', 'Pushing CPN%…');
                });
                return;
            }
            queueChannelPushCpnRows(eligible);
        }

        function channelPromoPushCpnColumn() {
            return {
                title: 'Push CPN %',
                field: 'push_cpn',
                width: 72,
                hozAlign: 'center',
                vertAlign: 'middle',
                headerSort: false,
                headerTooltip: 'Push CPN% from the parent row — coded coupon for the whole listing. Click header to bulk selected (or visible) parents.',
                titleFormatter: function() {
                    return '<button type="button" class="btn btn-sm p-0 ch-promo-push-cpn-queue-header-btn" '
                        + 'title="Bulk queue Push CPN% for selected (or visible) parent listings" '
                        + 'style="border:none;background:none;cursor:pointer;color:#000;'
                        + 'font-weight:700;font-size:11px;line-height:1.15;padding:0;">'
                        + 'Push CPN %</button>';
                },
                headerClick: function(e) {
                    if (e.target.closest('.ch-promo-push-cpn-queue-header-btn')) {
                        e.stopPropagation();
                        e.preventDefault();
                        bulkPushChannelCpnQueued();
                        return false;
                    }
                },
                formatter: function(cell) {
                    const d = cell.getRow().getData() || {};
                    const isParent = chPromoIsParentRow(d);
                    if (!isParent && !chPromoIsChildRow(d)) return '';
                    const children = isParent ? chPromoListingChildren(d) : [];
                    const sku = chPromoSku(d);
                    const cpn = isParent ? chPromoParentCpn(d, children) : chPromoCpnInt(d);
                    const last = isParent && children.length
                        ? Math.max.apply(null, children.map(function(t) { return chPromoLastCouponPct(t.d); }).concat([chPromoLastCouponPct(d)]))
                        : chPromoLastCouponPct(d);
                    const status = String(d.PUSH_CPN_STATUS || '')
                        || (isParent ? chPromoParentPushStatus(children, 'PUSH_CPN_STATUS') : '');
                    const code = d.PEF_COUPON_CODE || d.coupon_code
                        || (children[0] && (children[0].d.PEF_COUPON_CODE || children[0].d.coupon_code)) || '';
                    const needs = isParent
                        ? (children.some(function(t) { return chPromoCpnNeedsPush(t.d); })
                            || (children.length === 0 && chPromoCpnNeedsPush(d)))
                        : chPromoCpnNeedsPush(d);
                    if (cpn > 0 && (cpn < 5 || cpn > 80)) {
                        return '<span style="color:#adb5bd;" title="eBay coupon % must be 5–80">—</span>';
                    }
                    if (cpn === 0 && last < 5 && status !== 'error') {
                        return '<span style="color:#adb5bd;" title="Set CPN% then click to queue a coded coupon">—</span>';
                    }
                    let icon = '<i class="fas fa-upload"></i>';
                    let color = '#FF9900';
                    let tip = cpn > 0
                        ? ('Queue ' + cpn + '% public coupon for this listing (' + children.length + ' SKU)')
                        : 'Queue remove this listing from coupons';
                    if (status === 'processing') {
                        icon = '<i class="fas fa-spinner fa-spin" style="font-size:14px;"></i>';
                        color = '#ffc107';
                        tip = 'Pushing CPN%…';
                    } else if (status === 'error') {
                        icon = '<i class="fa-solid fa-xmark"></i>';
                        color = '#dc3545';
                        tip = 'Last Push CPN% failed — click to retry';
                    } else if (!needs) {
                        icon = '<i class="fa-solid fa-check-double"></i>';
                        color = '#28a745';
                        tip = 'Listing on ' + last + '% coupon'
                            + (code ? (' (' + code + ')') : '')
                            + ' — click to queue again';
                    } else if (last >= 5 && cpn > 0 && last !== cpn) {
                        tip = 'CPN% changed ' + last + '% → ' + cpn + '% — click to queue listing';
                    } else if (cpn === 0 && last >= 5) {
                        icon = '<i class="fa-solid fa-xmark"></i>';
                        color = '#dc3545';
                        tip = 'CPN% is 0 — click to queue remove from ' + last + '% coupon';
                    }
                    return '<button type="button" class="btn btn-sm p-0 ch-promo-push-cpn-queue-btn" '
                        + 'data-sku="' + chPromoEscAttr(sku) + '" '
                        + 'title="' + chPromoEscAttr(tip) + '" '
                        + 'style="border:none;background:none;cursor:pointer;color:' + color
                        + ';padding:0;line-height:1;vertical-align:middle;">'
                        + icon + '</button>';
                },
                cellClick: function(e, cell) {
                    const btn = e.target.closest('.ch-promo-push-cpn-queue-btn');
                    if (!btn) return;
                    e.stopPropagation();
                    e.preventDefault();
                    const d = cell.getRow().getData() || {};
                    if (String(d.PUSH_CPN_STATUS || '') === 'processing') return false;
                    const selectedParents = collectChPromoSelectedParentRows();
                    const selectedKids = collectChPromoSelectedRows();
                    const clickedKey = chPromoSkuKey(chPromoSku(d));
                    if (chPromoIsParentRow(d)
                        && selectedParents.length > 1
                        && selectedParents.some(function(t) {
                            return chPromoSkuKey(chPromoSku(t.d)) === clickedKey;
                        })) {
                        chPromoPaintPushSpinner(btn, 'Pushing CPN%…');
                        bulkPushChannelCpnQueued();
                        return false;
                    }
                    if (chPromoIsChildRow(d)
                        && selectedKids.length > 1
                        && selectedKids.some(function(t) {
                            return chPromoSkuKey(chPromoSku(t.d)) === clickedKey;
                        })) {
                        chPromoPaintPushSpinner(btn, 'Pushing CPN%…');
                        bulkPushChannelCpnQueued();
                        return false;
                    }
                    chPromoPaintPushSpinner(btn, 'Pushing CPN%…');
                    pushChannelCpnQueued(cell.getRow());
                    return false;
                },
            };
        }

        /** eBay1: push CPN% to public coded coupon (create or add SKU to same-% campaign). */
        function syncEbay1CodedCoupon(sku, percent) {
            return new Promise(function(resolve) {
                $.ajax({
                    url: CH_PROMO_EBAY1_COUPON_URL,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                    data: { sku: sku, percent: percent, _token: chPromoCsrf() },
                }).done(function(res) {
                    resolve({
                        ok: !!(res && res.success),
                        message: (res && res.message) || '',
                        coupon_code: (res && res.coupon_code) || null,
                        promotion_id: (res && res.promotion_id) || null,
                    });
                }).fail(function(xhr) {
                    const msg = (xhr.responseJSON && xhr.responseJSON.message)
                        || 'eBay1 coupon API error';
                    resolve({ ok: false, message: msg, coupon_code: null, promotion_id: null });
                });
            });
        }

        function chPromoCpnInt(d) {
            return Math.round(Math.max(0, Number(d && (d.cpn_pct != null ? d.cpn_pct : d._cpn_pct_applied)) || 0));
        }
        /** PRMT% used in S PRC (Dil vs PRMT slab on eBay / AliExpress / Shein). */
        function chPromoEbayPrmtUsed(d) {
            if (chPromoHideDilPrmt()) return 0;
            if (chPromoIsEbayChannel()
                && typeof chPromoIsZeroSoldRow === 'function'
                && chPromoIsZeroSoldRow(d)) {
                return 0;
            }
            let prmt = Math.max(0, Number(d && (d.prmt_pct != null && d.prmt_pct !== ''
                ? d.prmt_pct : d._prmt_pct_applied)) || 0);
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                && typeof chPromoIsZeroSoldRow === 'function'
                && chPromoIsZeroSoldRow(d)) {
                if (typeof chPromoKeepZeroSoldPrcSprice === 'function' && chPromoKeepZeroSoldPrcSprice(d)) {
                    return chPromoRound2(prmt);
                }
                return 0;
            }
            if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                && typeof chPromoHasSaleQty === 'function'
                && !chPromoHasSaleQty(d)) {
                if (typeof chPromoKeepZeroSoldPrcSprice === 'function' && chPromoKeepZeroSoldPrcSprice(d)) {
                    return chPromoRound2(prmt);
                }
                return 0;
            }
            const zeroSoldRoi = !!(d && (d.ZERO_SOLD_PRC_APPLIED === true || d.ZERO_SOLD_PRC_APPLIED === 1
                || d.ZERO_SOLD_PRC_APPLIED === '1' || d.ZERO_SOLD_PRC_APPLIED === 'true'
                || Number(d.PEF_PRMT_PCT) > 0 || Number(d.PEF_CPN_PCT) > 0));
            if (!zeroSoldRoi && chPromoUsesLiveDilPrmtSlabs()) {
                const slab = typeof chPromoEbaySlabPrmt === 'function' ? chPromoEbaySlabPrmt(d) : null;
                if (slab != null) prmt = slab;
            }
            return chPromoRound2(prmt);
        }
        /** cvr % / CPN% / CVR Disc used in S PRC. */
        function chPromoEbayCpnUsed(d) {
            if (CHANNEL_PROMO_HIDE_CVR_CPN) return 0;
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                && typeof chPromoIsZeroSoldRow === 'function'
                && chPromoIsZeroSoldRow(d)) {
                if (typeof chPromoKeepZeroSoldPrcSprice === 'function' && chPromoKeepZeroSoldPrcSprice(d)) {
                    return chPromoRound2(Number(d && (d.cpn_pct != null && d.cpn_pct !== ''
                        ? d.cpn_pct : d._cpn_pct_applied)) || 0);
                }
                return 0;
            }
            if (chPromoUsesAmazonCvrDisc()) {
                return chPromoRound2(chPromoCvrDiscForRow(d) || 0);
            }
            if (chPromoUsesLiveCvrCpnSlabs() && typeof chPromoEbaySlabCpn === 'function') {
                const slab = chPromoEbaySlabCpn(d);
                if (slab != null) return chPromoRound2(slab);
            }
            let cpn = Math.max(0, Number(d && (d.cpn_pct != null && d.cpn_pct !== ''
                ? d.cpn_pct : d._cpn_pct_applied)) || 0);
            return chPromoRound2(cpn);
        }
        /** PRMT% + CPN% + CVR Up/Dn (T Promo / T Discounts). */
        function chPromoTPromoPct(d) {
            const adj = (typeof computeCvrUpDnPct === 'function') ? (Number(computeCvrUpDnPct(d)) || 0) : 0;
            return chPromoRound2(chPromoEbayPrmtUsed(d) + chPromoEbayCpnUsed(d) + adj);
        }
        function chPromoCvrUpDnEnabled() {
            return CHANNEL_PROMO_CHANNEL === 'temu'
                || CHANNEL_PROMO_CHANNEL === 'temu2'
                || CHANNEL_PROMO_CHANNEL === 'temu3';
        }
        function chPromoLastCouponPct(d) {
            return Math.round(Math.max(0, Number(d && d.PEF_COUPON_PCT) || 0));
        }
        /** True when CPN% should be synced to a public coded coupon (new, changed, remove, or last error). */
        function chPromoCpnNeedsPush(d) {
            const cpn = chPromoCpnInt(d);
            if (cpn > 0 && (cpn < 5 || cpn > 80)) return false;
            if (String((d && d.PUSH_CPN_STATUS) || '') === 'error') return true;
            const last = chPromoLastCouponPct(d);
            if (cpn === 0) return last >= 5;
            return last !== cpn;
        }
        async function pushChannelCpnOne(row, opts) {
            opts = opts || {};
            const silent = !!opts.silent;
            const d = row.getData() || {};
            const sku = chPromoSku(d);
            const cpn = chPromoCpnInt(d);
            if (chPromoPushCpnQueueEnabled) {
                if (!sku || !chPromoIsChildRow(d)) {
                    if (!silent) chPromoToast('error', 'SKU required');
                    return { ok: false, skipped: true };
                }
                if (cpn > 0 && (cpn < 5 || cpn > 80)) {
                    if (!silent) chPromoToast('error', 'CPN% must be 5–80 (or 0 to clear)');
                    return { ok: false, skipped: true };
                }
                if (cpn === 0 && chPromoLastCouponPct(d) < 5 && String(d.PUSH_CPN_STATUS || '') !== 'error') {
                    if (!silent) chPromoToast('info', 'Set CPN% first, then click Push CPN');
                    return { ok: true, skipped: true };
                }
                return queueChannelPushCpnRows([{ row: row, d: d }]).then(function() {
                    return { ok: true };
                }).catch(function() {
                    return { ok: false };
                });
            }
            if (!sku || !chPromoIsChildRow(d)) {
                if (!silent) chPromoToast('error', 'SKU required');
                return { ok: false, skipped: true };
            }
            if (cpn > 0 && (cpn < 5 || cpn > 80)) {
                if (!silent) chPromoToast('error', 'CPN% must be 5–80 (or 0 to remove from coupons)');
                return { ok: false, skipped: true };
            }
            if (cpn === 0 && chPromoLastCouponPct(d) < 5 && String(d.PUSH_CPN_STATUS || '') !== 'error') {
                if (!silent) chPromoToast('info', 'Set CPN% first, then click Push CPN');
                return { ok: true, skipped: true };
            }
            row.update({ PUSH_CPN_STATUS: 'processing' });
            if (!silent) {
                clearTimeout(setChPromoPushPrcProgress._hideTimer);
                setChPromoPushPrcProgress({
                    active: true, done: 0, total: 1, ok: 0, fail: 0, pct: 20,
                    title: 'Pushing',
                    msg: sku + (cpn > 0 ? (' · ' + cpn + '% coupon') : ' · removing from coupon'),
                });
            }
            const api = await syncEbay1CodedCoupon(sku, cpn);
            if (api.ok) {
                const applied = cpn > 0 ? cpn : 0;
                const code = api.coupon_code || d.PEF_COUPON_CODE || d.coupon_code || null;
                row.update({
                    PUSH_CPN_STATUS: 'pushed',
                    PEF_COUPON_PCT: applied,
                    PEF_COUPON_CODE: applied ? code : null,
                    coupon_code: applied ? code : null,
                    PEF_COUPON_PROMOTION_ID: api.promotion_id || (applied ? d.PEF_COUPON_PROMOTION_ID : null),
                });
                if (!silent) {
                    setChPromoPushPrcProgress({
                        active: false, done: 1, total: 1, ok: 1, fail: 0, pct: 100,
                        title: 'Pushed',
                        msg: sku + (applied ? (' · ' + (code || (applied + '% coupon'))) : ' · removed from coupon'),
                    });
                    chPromoToast('success', api.message || (
                        applied
                            ? ('SKU on ' + (code || (applied + '% coupon')))
                            : 'SKU removed from coupons'
                    ));
                }
                return { ok: true, coupon_code: code };
            }
            row.update({ PUSH_CPN_STATUS: 'error' });
            if (!silent) {
                setChPromoPushPrcProgress({
                    active: false, done: 1, total: 1, ok: 0, fail: 1, pct: 100,
                    title: 'Push failed',
                    msg: sku + ' · ' + (api.message || 'coupon failed'),
                });
                chPromoToast('error', api.message || ('Push CPN failed for ' + sku));
            }
            return { ok: false };
        }
        let chPromoPushCpnBusy = false;
        async function bulkPushChannelCpn() {
            if (chPromoPushCpnQueueEnabled) {
                let targets = collectChPromoSelectedRows();
                let scopeLabel = 'selected';
                if (!targets.length) {
                    targets = collectChPromoVisibleRows();
                    scopeLabel = 'visible';
                }
                const eligible = targets.filter(function(t) {
                    return chPromoIsChildRow(t.d) && chPromoCpnNeedsPush(t.d);
                });
                const skipped = targets.length - eligible.length;
                if (!eligible.length) {
                    chPromoToast('info', skipped
                        ? ('No CPN changes (' + skipped + ' already pushed or CPN% not 5–80)')
                        : 'No SKUs for Push CPN');
                    return;
                }
                if (!confirm(
                    'Queue Push CPN for ' + eligible.length + ' ' + scopeLabel + ' SKU(s)?\n\n'
                    + (CHANNEL_PROMO_CHANNEL === 'temu'
                        ? 'Saves CPN% and pushes S PRC to Temu in the background (chunks of '
                            + CH_PROMO_PUSH_CPN_CHUNK + ').\n'
                        : 'Creates/adds the public coded coupon in the background.\n')
                    + (skipped ? skipped + ' already matching will be skipped.' : '')
                )) return;
                return queueChannelPushCpnRows(eligible);
            }
            if (CHANNEL_PROMO_CHANNEL !== 'ebay1') {
                chPromoToast('error', 'Push CPN is eBay1 only');
                return;
            }
            if (chPromoPushCpnBusy) {
                chPromoToast('info', 'Push CPN already running');
                return;
            }
            let targets = collectChPromoSelectedRows();
            let scopeLabel = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                scopeLabel = 'visible';
            }
            const eligible = targets.filter(function(t) { return chPromoCpnNeedsPush(t.d); });
            const skipped = targets.length - eligible.length;
            if (!eligible.length) {
                chPromoToast('info', skipped
                    ? ('No coupon changes (' + skipped + ' already on matching % or CPN% not 5–80)')
                    : 'No SKUs for Push CPN');
                return;
            }
            if (!confirm(
                'Push CPN for ' + eligible.length + ' ' + scopeLabel + ' SKU(s)?\n\n'
                + 'Creates the public coded coupon for that CPN% if it does not exist (SAVE{nn}PCT), then adds the SKU.\n'
                + 'If CPN% changed, the SKU is removed from the old % coupon first.\n'
                + (skipped ? skipped + ' already on the matching coupon will be skipped.' : '')
            )) return;
            chPromoPushCpnBusy = true;
            let ok = 0, fail = 0, done = 0;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            setChPromoPushPrcProgress({
                active: true, done: 0, total: eligible.length, ok: 0, fail: 0, pct: 5,
                title: 'Pushing',
                msg: 'Starting ' + eligible.length + ' coupon(s)…',
            });
            try {
                await chPromoMapLimit(eligible, 3, async function(item) {
                    const sku = chPromoSku(item.d);
                    const res = await pushChannelCpnOne(item.row, { silent: true });
                    if (res && res.ok && !res.skipped) ok++;
                    else if (!(res && res.skipped)) fail++;
                    done++;
                    setChPromoPushPrcProgress({
                        active: true, done: done, total: eligible.length, ok: ok, fail: fail,
                        title: 'Pushing',
                        msg: sku + ' · coupon',
                    });
                });
            } finally {
                chPromoPushCpnBusy = false;
                setChPromoPushPrcProgress({
                    active: false, done: eligible.length, total: eligible.length, ok: ok, fail: fail, pct: 100,
                    title: fail && !ok ? 'Push failed' : 'Pushed',
                    msg: ok + ' ok' + (fail ? (' · ' + fail + ' failed') : ''),
                });
            }
            chPromoToast(
                fail && !ok ? 'error' : 'success',
                'Push CPN: ' + ok + ' ok' + (fail ? (' / ' + fail + ' fail') : '')
                + (skipped ? ('; skipped ' + skipped) : '')
            );
            if (typeof table !== 'undefined' && table) table.redraw(true);
        }

        async function chPromoMapLimit(items, limit, fn, onProgress) {
            const n = Math.max(1, Number(limit) || 8);
            let i = 0;
            let done = 0;
            const total = items.length;
            async function worker() {
                while (i < items.length) {
                    const idx = i++;
                    await fn(items[idx], idx);
                    done++;
                    if (typeof onProgress === 'function') {
                        onProgress(done, total);
                    }
                }
            }
            const workers = [];
            for (let w = 0; w < Math.min(n, items.length || 1); w++) workers.push(worker());
            await Promise.all(workers);
        }

        function chPromoSetApplyBtnProgress($btn, done, total, label) {
            if (!$btn || !$btn.length) return;
            const t = Math.max(0, Number(total) || 0);
            const d = Math.max(0, Math.min(Number(done) || 0, t || Number(done) || 0));
            const pct = t > 0 ? Math.round((d / t) * 100) : 0;
            const text = t > 0
                ? ((label || 'Applying') + '… ' + d + '/' + t + ' (' + pct + '%)')
                : ((label || 'Applying') + '…');
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>' + text);
            const $status = $('#ch-promo-dil-prmt-status');
            if ($status.length) $status.text(text);
        }

        const CH_PEF_SKIP_DIL_EQ_ZERO = false;
        const CH_PEF_DIL_PRMT_DEFAULTS_EBAY = (function() {
            const rules = [];
            let prmt = 12;
            for (let min = 0; min < 24; min += 3) {
                const max = min + 3;
                rules.push({
                    key: min + '-' + max,
                    label: min + '–' + max + '%',
                    prmt: prmt
                });
                prmt -= 1;
            }
            rules.push({ key: '24-25', label: '24–25%', prmt: 1 });
            return rules;
        })();
        const CH_PEF_DIL_PRMT_DEFAULTS_FULL = CH_PEF_DIL_PRMT_DEFAULTS_EBAY;
        const CH_PEF_USES_AMAZON_DIL_SLABS = CHANNEL_PROMO_CHANNEL === 'tiktok'
            || CHANNEL_PROMO_CHANNEL === 'tiktok2';
        const CH_PEF_USES_EBAY_FINE_DIL = true;
        const CH_PEF_DIL_PRMT_DEFAULTS_ZERO_SOLD = [
            { key: '0-sold-red', label: '0 Sold · Red (<25%)', prmt: 10 },
            { key: '0-sold-green', label: '0 Sold · Green (25–50%)', prmt: 8 },
            { key: '0-sold-pink', label: '0 Sold · Pink (50%+)', prmt: 3 },
        ];
        const CH_PEF_DIL_PRMT_DEFAULTS_REVERB_SLABS = [
            { key: '0-20', label: CHANNEL_PROMO_CHANNEL === 'reverb' ? '0.1–20%' : '0–20%', prmt: 10 },
            { key: '20-40', label: '20–40%', prmt: 8 },
            { key: '40-60', label: '40–60%', prmt: 5 },
            { key: '60-80', label: '60–80%', prmt: 3 },
            { key: '80-100', label: '80–100%', prmt: 1 },
            { key: 'gt-100', label: '> 100%', prmt: 0 },
        ];
        const CH_PEF_DIL_PRMT_DEFAULTS_REVERB = CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES
            ? CH_PEF_DIL_PRMT_DEFAULTS_ZERO_SOLD.concat(CH_PEF_DIL_PRMT_DEFAULTS_REVERB_SLABS)
            : CH_PEF_DIL_PRMT_DEFAULTS_REVERB_SLABS;
        const CH_PEF_USES_REVERB_SLABS = false;
        const CH_PEF_DIL_PRMT_DEFAULTS = CH_PEF_USES_REVERB_SLABS
            ? CH_PEF_DIL_PRMT_DEFAULTS_REVERB
            : (CH_PEF_USES_EBAY_FINE_DIL ? CH_PEF_DIL_PRMT_DEFAULTS_EBAY : CH_PEF_DIL_PRMT_DEFAULTS_FULL);
        const CH_PEF_CVR_CPN_DEFAULTS_ALL = [
            { key: '0.01-1', label: '0.01–1%', cpn: 9 },
            { key: '1-1.5', label: '1–1.5%', cpn: 8 },
            { key: '1.5-2', label: '1.5–2%', cpn: 7 },
            { key: '2-3', label: '2–3%', cpn: 6 },
            { key: '3-4', label: '3–4%', cpn: 5 },
            { key: '4-5', label: '4–5%', cpn: 4 },
            { key: '5-6', label: '5–6%', cpn: 3 },
            { key: '6-6.5', label: '6–6.5%', cpn: 2 },
            { key: '6.5-7', label: '6.5–7%', cpn: 1 },
            { key: 'gt-7', label: '> 7%', cpn: 0 },
        ];
        const CH_PEF_CVR_CPN_SKIP_ZERO = true;
        const CH_PEF_CVR_CPN_DEFAULTS = CH_PEF_CVR_CPN_DEFAULTS_ALL;

        let chPromoDilPrmtRules = CH_PEF_DIL_PRMT_DEFAULTS.map(function(r) { return Object.assign({}, r); });
        let chPromoCvrCpnRules = CH_PEF_CVR_CPN_DEFAULTS.map(function(r) { return Object.assign({}, r); });
        const CH_PEF_ZERO_SOLD_DIL_DEFAULTS = [
            { key: 'red', label: 'Red Dil (<25%)', groi: 50 },
            { key: 'green', label: 'Green Dil (25–50%)', groi: 60 },
            { key: 'pink', label: 'Pink Dil (50%+)', groi: 70 },
        ];
        let chPromoZeroSoldDilRules = CH_PEF_ZERO_SOLD_DIL_DEFAULTS.map(function(r) { return Object.assign({}, r); });
        let chPromoZeroSoldMinRoi = 0;
        const CH_PEF_DIL_SGROI_DEFAULTS = (function() {
            const rules = [];
            let sgroi = 70;
            for (let min = 0; min < 24; min += 3) {
                const max = min + 3;
                rules.push({
                    key: min + '-' + max,
                    label: min === 0 ? '0.01–3%' : (min + '–' + max + '%'),
                    sgroi: sgroi
                });
                sgroi -= 1;
            }
            rules.push({ key: '24-25', label: '24–25%', sgroi: sgroi });
            return rules;
        })();
        let chPromoDilSgroiRules = CH_PEF_DIL_SGROI_DEFAULTS.map(function(r) { return Object.assign({}, r); });
        let chPromoZeroSoldDilRun = {
            active: false,
            paused: false,
            jobs: [],
            index: 0,
            ok: 0,
            fail: 0,
            skipped: 0,
            label: '',
        };
        const CH_PEF_GT_SOLD_PRC_DEFAULTS = [
            { key: 'gt-sold-red', label: 'Red Dil (<25%)', pct: 0, dir: 'increase' },
            { key: 'gt-sold-green', label: 'Green Dil (25–50%)', pct: 0, dir: 'increase' },
            { key: 'gt-sold-pink', label: 'Pink Dil (50%+)', pct: 0, dir: 'increase' },
        ];
        let chPromoGtSoldPrcRules = CH_PEF_GT_SOLD_PRC_DEFAULTS.map(function(r) { return Object.assign({}, r); });
        let chPromoPushPrcCancel = false;
        let chPromoPushPrcPollTimer = null;
        let chPromoPushPrcLastToastKey = '';
        let chPromoPushPrcWatching = false;
        let chPromoPushPrmtWatching = false;
        let chPromoPushCpnWatching = false;

        function chPromoPushAckKey(kind, jobId) {
            return 'chPromoPushAck:' + CHANNEL_PROMO_CHANNEL + ':' + kind + ':' + String(jobId || '');
        }
        function chPromoPushIsAcked(kind, jobId) {
            if (!jobId) return false;
            try { return sessionStorage.getItem(chPromoPushAckKey(kind, jobId)) === '1'; } catch (e) { return false; }
        }
        function chPromoPushAck(kind, jobId) {
            if (!jobId) return;
            try { sessionStorage.setItem(chPromoPushAckKey(kind, jobId), '1'); } catch (e) { /* ignore */ }
        }

        /**
         * Show the push popup only while a job is running, or when this tab
         * watched it finish. A completed job on page reload stays hidden.
         */
        function chPromoApplyQueuedPushStatus(kind, watching, resp, activeTitle) {
            const active = !!resp.active;
            const total = Number(resp.total) || 0;
            const done = Number(resp.done_count) || 0;
            const ok = Number(resp.ok_count) || 0;
            const fail = Number(resp.fail_count) || 0;
            const pct = Number(resp.pct) || 0;
            const jobStatus = resp.job && resp.job.status ? String(resp.job.status) : 'idle';
            const jobId = resp.job && resp.job.id ? String(resp.job.id) : '';
            const finished = !active && total > 0;
            const acked = chPromoPushIsAcked(kind, jobId);
            let nextWatching = watching;
            let shouldToast = false;

            if (active) {
                nextWatching = true;
                setChPromoPushPrcProgress({
                    active: true, done: done, total: total, ok: ok, fail: fail, pct: pct,
                    cancelable: true, title: activeTitle,
                    msg: resp.message || (resp.job && resp.job.last_message) || '',
                });
            } else if (finished && watching && !acked) {
                setChPromoPushPrcProgress({
                    active: false, done: done, total: total, ok: ok, fail: fail, pct: pct,
                    cancelable: false,
                    msg: resp.message || (resp.job && resp.job.last_message) || '',
                });
                chPromoPushAck(kind, jobId);
                nextWatching = false;
                shouldToast = (jobStatus === 'completed' || jobStatus === 'failed' || jobStatus === 'stopped');
            } else if (finished) {
                chPromoPushAck(kind, jobId);
                nextWatching = false;
            }

            return {
                watching: nextWatching,
                shouldToast: shouldToast,
                jobStatus: jobStatus,
                ok: ok,
                fail: fail,
                total: total,
            };
        }
        const CH_PROMO_PUSH_QUEUE_CHANNELS = []; // Push Prc queue removed
        const chPromoPushQueueEnabled = CH_PROMO_PUSH_QUEUE_CHANNELS.indexOf(CHANNEL_PROMO_CHANNEL) !== -1;
        const CH_PROMO_PUSH_QUEUE_URL = '/channel-push-prc/' + encodeURIComponent(CHANNEL_PROMO_CHANNEL);
        @include('partials.channel-push-sprice-queue', ['channelPushSpriceChannel' => $channelPromoChannel])
        @include('partials.temu-listing-autopush', ['channelPromoChannel' => $channelPromoChannel])
        const CH_PROMO_PUSH_PRMT_QUEUE_CHANNELS = ['ebay1', 'ebay2', 'ebay2op', 'ebay3'];
        const chPromoPushPrmtQueueEnabled = CH_PROMO_PUSH_PRMT_QUEUE_CHANNELS.indexOf(CHANNEL_PROMO_CHANNEL) !== -1;
        const CH_PROMO_PUSH_PRMT_QUEUE_URL = '/channel-push-prmt/' + encodeURIComponent(CHANNEL_PROMO_CHANNEL);
        const CH_PROMO_PUSH_PRMT_CHUNK = 25;
        let chPromoPushPrmtPollTimer = null;
        let chPromoPushPrmtLastToastKey = '';
        let chPromoPushPrmtLastTasks = [];
        const CH_PROMO_PUSH_CPN_QUEUE_CHANNELS = ['ebay2', 'ebay2op', 'ebay3', 'temu'];
        const chPromoPushCpnQueueEnabled = CH_PROMO_PUSH_CPN_QUEUE_CHANNELS.indexOf(CHANNEL_PROMO_CHANNEL) !== -1;
        const CH_PROMO_PUSH_CPN_QUEUE_URL = '/channel-push-cpn/' + encodeURIComponent(CHANNEL_PROMO_CHANNEL);
        const CH_PROMO_PUSH_CPN_CHUNK = 25;
        let chPromoPushCpnPollTimer = null;
        let chPromoPushCpnLastToastKey = '';

        function chPromoCsrf() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        }
        function chPromoLmp(d) {
            if (typeof ebayEffectiveLmp === 'function') {
                const n = Number(ebayEffectiveLmp(d));
                if (isFinite(n) && n > 0) return n;
            }
            if (typeof aeEffectiveLmp === 'function') {
                const n = Number(aeEffectiveLmp(d));
                if (isFinite(n) && n > 0) return n;
            }
            if (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function') {
                const entries = d && Array.isArray(d.lmp_entries) ? d.lmp_entries : [];
                const n = Number(LmpIgnore.effectiveLmp(d));
                // Entries are the source of truth. A 0 here means every competitor
                // is ignored — do not fall through to a stale lmp_price.
                if (entries.length) return (isFinite(n) && n > 0) ? n : 0;
                if (isFinite(n) && n > 0) return n;
            }
            if (window.SpriceLmpCap && typeof SpriceLmpCap.lmpOf === 'function') {
                const n = Number(SpriceLmpCap.lmpOf(d));
                return isFinite(n) && n > 0 ? n : 0;
            }
            if (!d) return 0;
            const fields = ['lmp_price', 'lmp', 'LMP', 'LMP 1', 'lmp_1'];
            for (let i = 0; i < fields.length; i++) {
                const n = Number(d[fields[i]]);
                if (isFinite(n) && n > 0) return n;
            }
            return 0;
        }
        /** SGROI at a candidate S PRC — same shape as /ebay-tabulator-view S GROI. */
        function chPromoSgroiAtPrice(d, price) {
            const sprice = Number(price);
            const lp = (typeof chPromoLp === 'function')
                ? chPromoLp(d)
                : parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp));
            if (!(sprice > 0) || !(lp > 0)) return null;
            const ship = (typeof chPromoShipCost === 'function')
                ? chPromoShipCost(d)
                : (parseFloat(d && (d.Ship_productmaster != null ? d.Ship_productmaster : d.ship)) || 0);
            const margin = (typeof chPromoTakehomeMargin === 'function')
                ? chPromoTakehomeMargin(d)
                : 1;
            return ((sprice * margin - lp - ship) / lp) * 100;
        }
        /** SNROI% at a push price. Below 0 is a loss after ads. */
        function chPromoSnroiAtPrice(d, price) {
            const sprice = Number(price);
            const lp = (typeof chPromoLp === 'function')
                ? chPromoLp(d)
                : parseFloat(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp));
            if (!(sprice > 0) || !(lp > 0)) return null;
            // Same list as NegativeSnroiPushGuard::excludeShip. These pages' SNROI has no Ship, so a row
            // with a Ship value was judged negative here and its push was silently dropped.
            const noShip = ['wayfair', 'doba_withoutship', 'faire', 'topdawg', 'fb_marketplace',
                'shopify_b2b', 'mercari_woship', 'depop', 'instagram', 'alibaba', 'vinted'].indexOf(CHANNEL_PROMO_CHANNEL) !== -1;
            const ship = noShip ? 0 : ((typeof chPromoShipCost === 'function')
                ? (Number(chPromoShipCost(d)) || 0)
                : (parseFloat(d && (d.Ship_productmaster != null ? d.Ship_productmaster : d.ship)) || 0));
            const margin = (typeof chPromoTakehomeMargin === 'function')
                ? chPromoTakehomeMargin(d)
                : 0.80;
            const ads = (typeof chPromoAdsFrac === 'function') ? (Number(chPromoAdsFrac()) || 0) : 0;
            const net = (sprice * margin) - ship - lp - (sprice * ads);
            return (net / lp) * 100;
        }
        function chPromoSnroiPushBlocked(d, price) {
            if (!chPromoIgnoreNegSnroi) return false;
            const n = chPromoSnroiAtPrice(d, price);
            return n != null && n < 0;
        }
        window.chPromoSnroiPushBlocked = chPromoSnroiPushBlocked;
        /**
         * Amazon LMP cap: LMP is lower than S PRC, and SNROI at that LMP is ≥ 20%.
         * Used for eBay 1–3 so S PRC becomes LMP the same way as /amazon-tabulator-view.
         */
        function chPromoEbayShouldCapToLmp(d, sprice) {
            const lmp = chPromoLmp(d);
            const s = Number(sprice);
            if (!(lmp > 0) || !(s > 0) || s + 0.0001 < lmp) return false;
            const sgroiAtLmp = chPromoSgroiAtPrice(d, lmp);
            if (sgroiAtLmp != null && sgroiAtLmp < 20) return false;
            return true;
        }
        function chPromoIsTiktokPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'tiktok' || CHANNEL_PROMO_CHANNEL === 'tiktok2';
        }
        function chPromoShouldCapSpriceToLmp(d) {
            // Faire: CVR / PRMT / 0 Sold only — never LMP, eBay, or Amazon cap.
            if (typeof chPromoIsFairePromoChannel === 'function'
                ? chPromoIsFairePromoChannel()
                : CHANNEL_PROMO_CHANNEL === 'faire') {
                return false;
            }
            // TikTok / FB Marketplace / Doba / Shopify B2B: persist the rule discount. No LMP cap.
            if (chPromoIsTiktokPromoChannel() || CHANNEL_PROMO_CHANNEL === 'fb_marketplace'
                || chPromoIsDobaPromoChannel() || chPromoIsDobaWithoutshipPromoChannel()
                || CHANNEL_PROMO_CHANNEL === 'topdawg'
                || CHANNEL_PROMO_CHANNEL === 'shopify_b2b') {
                return false;
            }
            if (!d) return true;
            // eBay / Shein match Amazon: 0 Sold Dil prices still LMP-cap when SNROI at LMP ≥ 20%.
            if (chPromoIsEbayChannel()) return true;
            if (typeof chPromoIsSheinPromoChannel === 'function'
                ? chPromoIsSheinPromoChannel()
                : CHANNEL_PROMO_CHANNEL === 'shein') {
                return true;
            }
            // Best Buy: always LMP-cap (including 0 Sold). Amz floor must not skip this.
            if (typeof chPromoIsBestbuyPromoChannel === 'function'
                ? chPromoIsBestbuyPromoChannel()
                : CHANNEL_PROMO_CHANNEL === 'bestbuy') {
                return true;
            }
            // Shopify B2C: same as Temu — LMP cap applies, including 0 Sold. No eBay price.
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c') return true;
            // 0 Sold (AL30 = 0): keep Target GROI% S PRC — do not cap at LMP.
            return !(typeof chPromoIsZeroSoldRow === 'function' && chPromoIsZeroSoldRow(d));
        }
        /** Real Std Prc only. Listing price is not a stand-in when Std is blank. */
        function chPromoStdCeiling(d) {
            const raw = d && (d.STANDARD_PRICE != null && d.STANDARD_PRICE !== ''
                ? d.STANDARD_PRICE
                : (d.standard_price != null && d.standard_price !== ''
                    ? d.standard_price
                    : d.std_price));
            const std = Number(raw);
            return (isFinite(std) && std > 0) ? chPromoRound2(std) : 0;
        }
        /** Std Prc is the maximum when LMP is missing, or when LMP is above Std. */
        function chPromoCapToStdWhenNoLmp(d, sprice) {
            const s = chPromoRound2(sprice);
            if (!(s > 0) || !d) return s;
            const std = chPromoStdCeiling(d);
            if (!(std > 0) || s + 0.0001 <= std) return s;
            const lmp = chPromoLmp(d);
            if (lmp > 0 && lmp + 0.0001 <= std) return s;
            return std;
        }
        function chPromoCapSpriceToLmp(d, sprice, extra) {
            extra = extra || {};
            if (extra.skip_lmp_cap) {
                return chPromoRound2(sprice);
            }
            if (!chPromoShouldCapSpriceToLmp(d)) {
                // TikTok, Faire, Doba, TopDawg, FB, Shopify B2B: push the S PRC
                // cell. Do not swap it for Standard — that leaves the blue badge up.
                return chPromoRound2(sprice);
            }
            if (chPromoIsEbayChannel()) {
                if (typeof ebayCapSpriceToLmp === 'function') return ebayCapSpriceToLmp(d, sprice);
                if (typeof ebay2CapSpriceToLmp === 'function') return ebay2CapSpriceToLmp(d, sprice);
                if (typeof ebay3CapSpriceToLmp === 'function') return ebay3CapSpriceToLmp(d, sprice);
                if (!chPromoEbayShouldCapToLmp(d, sprice)) return chPromoCapToStdWhenNoLmp(d, sprice);
                const ebayLmp = chPromoLmp(d);
                return ebayLmp > 0 ? chPromoRound2(ebayLmp) : chPromoCapToStdWhenNoLmp(d, sprice);
            }
            if (typeof chPromoIsSheinPromoChannel === 'function'
                ? chPromoIsSheinPromoChannel()
                : CHANNEL_PROMO_CHANNEL === 'shein') {
                if (!chPromoEbayShouldCapToLmp(d, sprice)) return chPromoCapToStdWhenNoLmp(d, sprice);
                const sheinLmp = (typeof sheinEffectiveLmp === 'function')
                    ? sheinEffectiveLmp(d)
                    : chPromoLmp(d);
                return sheinLmp > 0 ? chPromoRound2(sheinLmp) : chPromoCapToStdWhenNoLmp(d, sprice);
            }
            const getLmp = (typeof aeEffectiveLmp === 'function')
                ? aeEffectiveLmp
                : ((typeof sheinEffectiveLmp === 'function')
                    ? sheinEffectiveLmp
                    : ((typeof ebayEffectiveLmp === 'function')
                        ? ebayEffectiveLmp
                        : (window.LmpIgnore && typeof LmpIgnore.effectiveLmp === 'function'
                            ? function(row) { return LmpIgnore.effectiveLmp(row); }
                            : undefined)));
            if (window.SpriceLmpCap) {
                const capped = SpriceLmpCap.prepare(d, sprice, getLmp);
                // Best Buy: LMP below A Price does not replace S PRC. Keep Amazon.
                if (typeof chPromoIsBestbuyPromoChannel === 'function'
                    ? chPromoIsBestbuyPromoChannel()
                    : CHANNEL_PROMO_CHANNEL === 'bestbuy') {
                    const amz = chPromoRound2(chPromoAmazonPrice(d));
                    if (amz > 0 && capped > 0 && capped + 0.0001 < amz) {
                        return chPromoCapToStdWhenNoLmp(d, amz);
                    }
                }
                return capped;
            }
            const lmp = chPromoLmp(d);
            let s = chPromoRound2(sprice);
            if (lmp > 0 && s + 0.0001 >= lmp) s = chPromoRound2(lmp);
            if (chPromoIsBestbuyPromoChannel()) {
                const amz = chPromoRound2(chPromoAmazonPrice(d));
                if (amz > 0 && s > 0 && s + 0.0001 < amz) s = amz;
            }
            return chPromoCapToStdWhenNoLmp(d, s);
        }
        /** Discounted or LMP-capped value that must be persisted after a wipe. */
        function chPromoFinalSpriceToSave(d, fill, extra) {
            extra = extra || {};
            const requested = Number(fill);
            if (!(requested > 0)) return 0;
            const finish = function(price) {
                let n = chPromoRound2(price);
                if (!(n > 0)) return 0;
                if (!extra.skip_lmp_cap) n = chPromoCapToStdWhenNoLmp(d, n);
                return chPromoRoundChannelSprice(n);
            };
            if (d && chPromoIsTemuPromoChannel()) {
                const zeroSold = typeof chPromoTemuZeroSoldSprice === 'function'
                    ? Number(chPromoTemuZeroSoldSprice(d))
                    : 0;
                if (zeroSold > 0) return finish(zeroSold);
                if (typeof temuPrepareSpriceForSave === 'function') {
                    const v = Number(temuPrepareSpriceForSave(d, fill, extra));
                    return v > 0 ? finish(v) : 0;
                }
            }
            if (d && chPromoIsFairePromoChannel()) {
                const zeroSold = typeof chPromoTemuZeroSoldSprice === 'function'
                    ? Number(chPromoTemuZeroSoldSprice(d))
                    : 0;
                if (zeroSold > 0) return finish(zeroSold);
                if (typeof window.frRuleSprice === 'function') {
                    const opts = Object.assign({}, extra, {
                        candidate: requested,
                        use_passed_as_discounted: extra.use_passed_as_discounted === true || requested > 0,
                    });
                    const v = Number(window.frRuleSprice(d, opts));
                    if (v > 0) return finish(v);
                }
                return finish(requested);
            }
            if (d && (CHANNEL_PROMO_CHANNEL === 'shopify_b2c' || CHANNEL_PROMO_CHANNEL === 'newegg')) {
                const raw = chPromoRound2(fill);
                const amzKeep = chPromoRound2(chPromoAmazonPrice(d));
                if (raw > 0 && amzKeep > 0 && raw > amzKeep) return finish(raw);
            }
            const skipCap = extra.skip_lmp_cap || !chPromoShouldCapSpriceToLmp(d);
            const afterAmz = d ? chPromoCapSpriceToAmz(d, fill) : chPromoRound2(fill);
            const capped = skipCap
                ? chPromoRound2(afterAmz)
                : (d ? chPromoCapSpriceToLmp(d, afterAmz, extra) : chPromoRound2(afterAmz));
            const out = d ? chPromoFloorShopifySpriceToAmz(d, capped) : capped;
            return finish(out);
        }
        function chPromoWipeSpriceRow(row) {
            if (!row || typeof row.update !== 'function') return;
            row.update(Object.assign(chPromoSpricePatch(0), {
                has_custom_sprice: false,
                SGPFT: 0,
                sgpft: 0,
                SGROI: 0,
                sgroi: 0,
                SROI: 0,
                sroi: 0,
                SNROI: 0,
                snroi: 0,
                SPFT: 0,
                spft: 0,
                'Spft%': 0,
                s_self_pick: 0,
            }));
            try { row.reformat(); } catch (e) { /* ignore */ }
        }
        function chPromoSkipPersistSpriceZero() {
            return typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel();
        }
        let chPromoSpriceSaveGate = Promise.resolve();
        function chPromoEnqueueSpriceSave(run) {
            const dfd = $.Deferred();
            const next = chPromoSpriceSaveGate.catch(function() { /* isolate */ }).then(function() {
                return Promise.resolve(run()).then(function(res) {
                    dfd.resolve(res);
                    return res;
                }, function(err) {
                    dfd.reject(err);
                    throw err;
                });
            });
            chPromoSpriceSaveGate = next.catch(function() { /* isolate */ });
            return dfd.promise();
        }
        window.chPromoEnqueueSpriceSave = chPromoEnqueueSpriceSave;
        window.chPromoSkipPersistSpriceZero = chPromoSkipPersistSpriceZero;
        /**
         * Write the final S PRC (and the S GPFT / S ROI it gives) back into the grid rows.
         * updates: [{ sku, sprice }] where sprice is already the final value that gets saved.
         */
        function chPromoPaintSpriceRows(updates, findRowFn, styles) {
            if (!updates || !updates.length) return;
            const find = typeof findRowFn === 'function' ? findRowFn : function(sku) {
                if (typeof table === 'undefined' || !table || typeof table.searchRows !== 'function') return null;
                const rows = table.searchRows('(Child) sku', '=', sku);
                return rows && rows.length ? rows[0] : null;
            };
            updates.forEach(function(u) {
                const price = Number(u && u.sprice);
                if (!(price > 0)) return;
                const row = find(u.sku);
                if (!row || typeof row.update !== 'function') return;
                const data = row.getData() || {};
                const lp = (typeof ebayDgLp === 'function') ? ebayDgLp(data) : (parseFloat(data.LP_productmaster) || 0);
                const ship = (typeof ebayDgShip === 'function') ? ebayDgShip(data) : (parseFloat(data.Ship_productmaster) || 0);
                const margin = (typeof ebayDilTakehomeMargin === 'function') ? ebayDilTakehomeMargin(data) : 0.80;
                const ads = (typeof ebayDilAdsPct === 'function') ? (Number(ebayDilAdsPct()) || 0) : 0;
                const gross = (price * margin) - ship - lp;
                const sgpft = (gross / price) * 100;
                const sgroi = lp > 0 ? (gross / lp) * 100 : 0;
                const snroi = lp > 0 ? ((gross - (price * ads / 100)) / lp) * 100 : 0;
                const patch = Object.assign(chPromoSpricePatch(price), {
                    SGPFT: sgpft,
                    sgpft: sgpft,
                    SPFT: sgpft,
                    spft: sgpft,
                    SGROI: sgroi,
                    sgroi: sgroi,
                    SROI: sgroi,
                    sroi: sgroi,
                    SNROI: snroi,
                    snroi: snroi,
                });
                // A row that only uses one style (e.g. lower-case sprice / sgpft) gets only that style back.
                let style = styles && styles[u.sku];
                // The grid's own S PRC column decides when the row carries both styles.
                if (typeof table !== 'undefined' && table && typeof table.getColumn === 'function') {
                    try {
                        const colUpper = !!table.getColumn('SPRICE');
                        const colLower = !!table.getColumn('sprice');
                        if (colUpper && !colLower) style = 'upper';
                        else if (colLower && !colUpper) style = 'lower';
                    } catch (e) { /* keep the row's own style */ }
                }
                if (style === 'upper' || style === 'lower') {
                    Object.keys(patch).forEach(function(k) {
                        if (k.indexOf('_') !== -1) return; // has_custom_sprice, calc_price, AMZ_SUGG_APPLIED: keep
                        const isUpper = (k === k.toUpperCase());
                        if (style === 'upper' && !isUpper) delete patch[k];
                        if (style === 'lower' && isUpper) delete patch[k];
                    });
                }
                row.update(patch);
                try { row.reformat(); } catch (e) { /* ignore */ }
            });
        }
        window.chPromoPaintSpriceRows = chPromoPaintSpriceRows;
        /**
         * Page-level batch saves: wipe SPRICE=0, then POST the discounted / LMP-capped fills.
         * continueFn(cappedUpdates) runs the existing save body.
         */
        function chPromoBatchClearThenSave(updates, continueFn, opts) {
            opts = opts || {};
            if (!updates || !updates.length) return;
            function findRow(sku) {
                if (typeof table === 'undefined' || !table) return null;
                if (typeof table.searchRows === 'function') {
                    try {
                        const rows = table.searchRows('(Child) sku', '=', sku);
                        if (rows && rows.length) return rows[0];
                    } catch (e) { /* fall through */ }
                }
                let found = null;
                if (typeof table.getRows === 'function') {
                    table.getRows().forEach(function(r) {
                        const d = r.getData() || {};
                        if ((d['(Child) sku'] || d.sku) === sku) found = r;
                    });
                }
                return found;
            }
            const capped = updates.map(function(u) {
                const next = Object.assign({}, u);
                const row = findRow(next.sku);
                if (Number(next.sprice) > 0) {
                    next.sprice = chPromoFinalSpriceToSave(row ? row.getData() : {}, next.sprice);
                }
                return next;
            });
            const fills = capped.filter(function(u) { return Number(u.sprice) > 0; });
            if (opts.clearFirst === false || chPromoSkipPersistSpriceZero() || !fills.length) {
                continueFn(capped);
                return;
            }
            // Remember which field style each row uses (SPRICE… or sprice…) so the repaint writes only that one.
            const spriceStyles = {};
            fills.forEach(function(u) {
                const row = findRow(u.sku);
                if (!row) return;
                const d = row.getData() || {};
                const hasUpper = d.SPRICE !== undefined;
                const hasLower = d.sprice !== undefined;
                spriceStyles[u.sku] = (hasUpper && !hasLower) ? 'upper' : ((hasLower && !hasUpper) ? 'lower' : 'both');
            });
            fills.forEach(function(u) {
                const row = findRow(u.sku);
                if (row) chPromoWipeSpriceRow(row);
            });
            // The wipe above blanked each row in the grid. Paint the final (already capped) value right back so
            // S PRC and its SGPFT / SROI show at once, without waiting for a refresh. A page opts in with { paint: true }.
            if (opts.paint === true) chPromoPaintSpriceRows(fills, findRow, spriceStyles);
            const zeros = fills.map(function(u) { return { sku: u.sku, sprice: 0 }; });
            const wipe = typeof opts.wipeFn === 'function'
                ? opts.wipeFn(zeros)
                : $.Deferred().resolve().promise();
            Promise.resolve(wipe).then(function() { continueFn(capped); }, function() { continueFn(capped); });
        }
        window.chPromoFinalSpriceToSave = chPromoFinalSpriceToSave;
        window.chPromoWipeSpriceRow = chPromoWipeSpriceRow;
        window.chPromoBatchClearThenSave = chPromoBatchClearThenSave;
        /** Below A Price, raise S PRC to Amz. Shopify B2C keeps Sprc Dil when it is above A Price. */
        function chPromoUsesAmzSpriceFloor() {
            return CHANNEL_PROMO_CHANNEL === 'newegg'
                || CHANNEL_PROMO_CHANNEL === 'macys'
                || CHANNEL_PROMO_CHANNEL === 'macy'
                || CHANNEL_PROMO_CHANNEL === 'purchasing_power'
                || CHANNEL_PROMO_CHANNEL === 'bestbuy'
                || CHANNEL_PROMO_CHANNEL === 'shopify_b2c';
        }
        function chPromoFloorShopifySpriceToAmz(d, sprice) {
            if (!chPromoUsesAmzSpriceFloor()) return chPromoRound2(sprice);
            const s = chPromoRound2(sprice);
            const amz = chPromoRound2(chPromoAmazonPrice(d));
            if (s > 0 && amz > 0 && s < amz) return amz;
            return s;
        }
        /** Shopify B2C no longer caps a higher Sprc Dil down to A Price. */
        function chPromoUsesAmzSpriceCap() {
            return false;
        }
        function chPromoCapSpriceToAmz(d, sprice) {
            if (!chPromoUsesAmzSpriceCap()) return chPromoRound2(sprice);
            const s = chPromoRound2(sprice);
            const amz = chPromoRound2(chPromoAmazonPrice(d));
            if (s > 0 && amz > 0 && s > amz) return amz;
            return s;
        }
        function chPromoRowDataFromExtra(extra) {
            extra = extra || {};
            if (extra.row && typeof extra.row.getData === 'function') return extra.row.getData();
            if (extra.row && typeof extra.row === 'object' && !extra.row.getData) return extra.row;
            if (extra.rowData) return extra.rowData;
            return null;
        }
        function chPromoRound2(n) {
            return Math.round((Number(n) || 0) * 100) / 100;
        }
        /** FB Marketplace S PRC uses the nearest whole dollar (66.66 → 67). */
        function chPromoRoundChannelSprice(n) {
            const x = Number(n);
            if (!(x > 0)) return 0;
            if (CHANNEL_PROMO_CHANNEL === 'fb_marketplace') return Math.round(x);
            return chPromoRound2(x);
        }
        function chPromoToast(type, msg) {
            const kinds = ['success', 'error', 'info', 'warning', 'danger'];
            const kind = kinds.indexOf(String(type)) !== -1 ? String(type) : 'info';
            const text = (msg == null || msg === '') ? String(type || '') : String(msg);
            if (typeof showToast === 'function') {
                let src = '';
                try { src = Function.prototype.toString.call(showToast); } catch (e) { src = ''; }
                const dual = src.indexOf('String(a)') !== -1;
                const messageFirst = !dual && /showToast\s*\(\s*(message|msg)\b/.test(src);
                try {
                    if (messageFirst) showToast(text, kind);
                    else showToast(kind, text);
                } catch (e) {
                    try { showToast(text, kind); } catch (e2) { /* ignore */ }
                }
            } else if (typeof toast === 'function') toast(text, kind);
            else console.log(kind, text);
        }
        function chPromoSku(d) {
            const f = chPromoCfg.skuField || '(Child) sku';
            return String((d && (d[f] || d['(Child) sku'] || d.sku)) || '').trim();
        }
        function chPromoSkuKey(sku) {
            return String(sku == null ? '' : sku).trim().toUpperCase();
        }
        function chPromoIsChildRow(d) {
            return !!(d && !d.is_parent_summary && !d.is_parent && chPromoSku(d) && String(chPromoSku(d)).indexOf('PARENT') === -1);
        }
        function chPromoIsEndedListing(d) {
            if (!d || !chPromoIsChildRow(d)) return false;
            if (d.listing_ended === true || d.listing_ended === 1 || d.listing_ended === '1') return true;
            const raw = String(d.listing_status || '').trim().toUpperCase();
            return raw === 'ENDED' || raw === 'INACTIVE' || raw === 'UNSOLD'
                || raw === 'COMPLETED' || raw === 'SOLD';
        }
        function chPromoIsParentRow(d) {
            if (!d) return false;
            if (d.is_parent_summary || d.is_parent_row || d.is_parent) return true;
            if (d.Parent && String(d.Parent).toUpperCase().startsWith('PARENT')) return true;
            const sku = chPromoSku(d);
            return !!(sku && String(sku).toUpperCase().indexOf('PARENT') !== -1);
        }
        /** Child SKUs that share this parent / variation listing. */
        function chPromoListingChildren(parentD) {
            const parent = chPromoParentName(parentD).toUpperCase();
            const itemId = String((parentD && (parentD.eBay_item_id || parentD.item_id)) || '').trim();
            const out = [];
            const seen = new Set();
            chPromoEachTableRow(function(row, d) {
                if (!chPromoIsChildRow(d)) return;
                const sameItem = itemId && String(d.eBay_item_id || d.item_id || '').trim() === itemId;
                const sameParent = parent && chPromoParentName(d).toUpperCase() === parent;
                if (!sameItem && !sameParent) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku || seen.has(sku)) return;
                seen.add(sku);
                out.push({ row: row, d: d });
            });
            return out;
        }
        function chPromoParentPrmt(d, children) {
            const p = chPromoPrmtInt(d);
            if (p > 0) return p;
            if (children && children[0]) return chPromoPrmtInt(children[0].d);
            return 0;
        }
        function chPromoParentCpn(d, children) {
            const p = chPromoCpnInt(d);
            if (p > 0) return p;
            if (children && children[0]) return chPromoCpnInt(children[0].d);
            return 0;
        }
        function chPromoParentPushStatus(children, statusKey) {
            let processing = 0;
            let error = 0;
            let pushed = 0;
            (children || []).forEach(function(t) {
                const st = String((t.d && t.d[statusKey]) || '');
                if (st === 'processing') processing++;
                else if (st === 'error') error++;
                else if (st === 'pushed') pushed++;
            });
            if (processing) return 'processing';
            if (pushed) return 'pushed';
            if (error) return 'error';
            return '';
        }
        function chPromoSyncParentPushButtons(kind) {
            const statusKey = kind === 'cpn' ? 'PUSH_CPN_STATUS' : 'PUSH_SALE_STATUS';
            const field = kind === 'cpn' ? 'push_cpn' : 'push_prmt';
            const btn = kind === 'cpn'
                ? '.ch-promo-push-cpn-queue-btn, .ch-promo-push-cpn-col-btn'
                : '.ch-promo-push-prmt-btn';
            const title = kind === 'cpn' ? 'Pushing CPN%…' : 'Pushing PRMT%…';
            chPromoEachTableRow(function(row, d) {
                if (!chPromoIsParentRow(d)) return;
                const children = chPromoListingChildren(d);
                const st = chPromoParentPushStatus(children, statusKey) || String(d[statusKey] || '');
                if (!st) return;
                const patch = {};
                patch[statusKey] = st;
                patch[field] = st;
                if (st === 'pushed' && kind === 'prmt') {
                    patch.PEF_SALE_PCT = chPromoParentPrmt(d, children);
                }
                if (st === 'pushed' && kind === 'cpn') {
                    patch.PEF_COUPON_PCT = chPromoParentCpn(d, children);
                }
                row.update(patch);
                if (st === 'processing') chPromoRefreshPushCell(row, field, btn, statusKey, title);
            });
        }
        function chPromoEbayStockQty(d) {
            const raw = d && (d['eBay Stock'] != null && d['eBay Stock'] !== ''
                ? d['eBay Stock']
                : d['E Stock']);
            const n = Number(raw);
            return isFinite(n) && n > 0 ? n : 0;
        }
        function chPromoInv(d) {
            return Number(d[chPromoCfg.invField || 'INV']) || Number(d.INV) || Number(d.inventory) || Number(d.inv) || 0;
        }
        function chPromoPrice(d) {
            const f = chPromoCfg.priceField;
            let p = f ? Number(d[f]) : NaN;
            if (isFinite(p) && p > 0) return p;
            // Macys: sheet field (MC Price) only — never fall back to a generic/product price.
            if (CHANNEL_PROMO_CHANNEL === 'macys' || CHANNEL_PROMO_CHANNEL === 'macy') {
                return 0;
            }
            p = Number(d.price);
            if (isFinite(p) && p > 0) return p;
            return 0;
        }
        function chPromoGetSprice(d) {
            let s = Number(d.SPRICE);
            if (isFinite(s) && s > 0) return s;
            s = Number(d.sprice);
            if (isFinite(s) && s > 0) return s;
            return 0;
        }
        /**
         * eBay 1/2/3 badge: remember the S PRC the SERVER saved when the rows were loaded. The page
         * overwrites row.SPRICE with its own calculation, but the server (runner / blue push) only ever
         * pushes the saved rule price, so the blue badge has to be judged on that saved price.
         */
        function chPromoCaptureServerSprice(rows) {
            (function walk(list) {
                (list || []).forEach(function(d) {
                    if (!d) return;
                    const n = Number(d.SPRICE);
                    d.SPRICE_SERVER = (isFinite(n) && n > 0) ? Math.round(n * 100) / 100 : 0;
                    if (Array.isArray(d._children)) walk(d._children);
                });
            })(rows);
        }
        window.chPromoCaptureServerSprice = chPromoCaptureServerSprice;
        /** Keep in-memory SPRICE / sprice equal to the visible rule price. */
        function chPromoWriteStoredSprice(d, live) {
            if (!d || !(live > 0)) return;
            const patch = chPromoSpricePatch(live);
            Object.assign(d, patch);
            const sku = chPromoSku(d);
            if (sku && typeof chPromoPatchDatasetSprice === 'function') {
                chPromoPatchDatasetSprice(sku, patch);
            }
        }
        /** Rule S PRC from Dil/cvr/0 Sold. Used only by Apply (clear, then save).
         *  Does not write into SPRICE — an unsaved row stays empty, not a live guess. */
        function chPromoLiveSprice(d) {
            if (!d || !chPromoIsChildRow(d)) return 0;
            const zeroSold = typeof chPromoZeroSoldRuleSprice === 'function' ? chPromoZeroSoldRuleSprice(d) : 0;
            if (typeof chPromoUsesSprcDilOnlySprice === 'function' && chPromoUsesSprcDilOnlySprice()) {
                return zeroSold > 0 ? chPromoFloorShopifySpriceToAmz(d, chPromoCapSpriceToLmp(d, zeroSold)) : 0;
            }
            const dilSgroi = (!zeroSold && typeof chPromoDilSgroiRuleSprice === 'function')
                ? chPromoDilSgroiRuleSprice(d)
                : 0;
            const start = zeroSold > 0
                ? zeroSold
                : (dilSgroi > 0
                    ? dilSgroi
                    : (chPromoUsesPrmtCpnDiscountedStart()
                        ? chPromoTemuDiscountedStart(d)
                        : chPromoFloorShopifySpriceToAmz(d, chPromoSpriceFromStdTPromo(d) || 0)));
            const live = (zeroSold > 0 || dilSgroi > 0)
                ? (zeroSold > 0 ? zeroSold : dilSgroi)
                : chPromoResolveTemuSprice(d, start, { use_passed_as_discounted: start > 0 });
            if (!(live > 0)) return 0;
            return chPromoIsFairePromoChannel()
                ? chPromoRound2(live)
                : chPromoFloorShopifySpriceToAmz(d, chPromoCapSpriceToLmp(d, live));
        }
        /** Cell / S GPFT / S GROI / SNROI: saved SPRICE only. Dil stays in Sprc Dil / Apply. */
        function chPromoTableSprice(d) {
            if (!d) return 0;
            const saved = chPromoGetSprice(d);
            return saved > 0 ? chPromoRound2(saved) : 0;
        }
        /** Cell / S GPFT / S GROI: saved SPRICE only. No live fallback. */
        function chPromoSavedOrLiveSprice(d) {
            return chPromoTableSprice(d);
        }
        function chPromoSpricePatch(val) {
            const n = Number(val);
            const patch = { SPRICE: val, sprice: val };
            // Keep S PRC visible even when it equals listing price (ebay formatter hides matches)
            if (isFinite(n) && n > 0) patch.has_custom_sprice = true;
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c') patch.AMZ_SUGG_APPLIED = false;
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2b') {
                patch.calc_price = (isFinite(n) && n > 0) ? n : 0;
            }
            return patch;
        }
        function chPromoStdBase(d) {
            const raw = d && (d.STANDARD_PRICE != null && d.STANDARD_PRICE !== ''
                ? d.STANDARD_PRICE
                : d.standard_price);
            const std = Number(raw);
            if (isFinite(std) && std > 0) return chPromoRound2(std);
            // Amazon Std is the only list price. Never fall back to the live listing
            // (Temu Full / R Price was copying the listing onto S PRC when Std was missing).
            if (chPromoIsEbayChannel()
                || (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel())
                || CHANNEL_PROMO_CHANNEL === 'temu'
                || CHANNEL_PROMO_CHANNEL === 'temu2'
                || CHANNEL_PROMO_CHANNEL === 'temu3'
                || CHANNEL_PROMO_CHANNEL === 'alibaba'
                || CHANNEL_PROMO_CHANNEL === 'faire') {
                return 0;
            }
            const price = chPromoPrice(d);
            return price > 0 ? chPromoRound2(price) : 0;
        }
        let chPromoListingDilCache = null;
        let chPromoListingDilSrc = null;
        function chPromoInvalidateListingDilCache(opts) {
            opts = opts || {};
            chPromoListingDilCache = null;
            chPromoListingDilSrc = null;
            if (opts.skipApply) return;
            if (typeof chPromoScheduleZeroSoldDilAutoApply === 'function') {
                chPromoScheduleZeroSoldDilAutoApply();
            }
            if (typeof chPromoScheduleDilPrmtAutoApply === 'function') {
                chPromoScheduleDilPrmtAutoApply();
            }
            if (typeof chPromoScheduleDilSgroiAutoApply === 'function') {
                chPromoScheduleDilSgroiAutoApply();
            }
        }
        function chPromoOvL30(d) {
            if (!d) return 0;
            // /pls-pricing rows carry OV L30 as `l30`. Without this the page read Dil as 0 for every SKU, priced
            // everything from the 0–0 slab and queued ~500 pushes on each open, fighting the server (true Dil).
            const raw = (CHANNEL_PROMO_CHANNEL === 'pls' && d.l30 != null && d.l30 !== '') ? d.l30
                : (d.ov_l30 != null && d.ov_l30 !== '' ? d.ov_l30
                    : (d.L30 != null && d.L30 !== '' ? d.L30
                        : (d['L30'] != null && d['L30'] !== '' ? d['L30'] : d.ovl30)));
            const n = Number(raw);
            return isFinite(n) && n > 0 ? n : 0;
        }
        function chPromoShopifyInv(d) {
            if (!d) return 0;
            let raw;
            if (CHANNEL_PROMO_CHANNEL === 'doba' || CHANNEL_PROMO_CHANNEL === 'doba_withoutship') {
                raw = d.shopify_inv;
            } else if (d.INV != null && d.INV !== '') {
                raw = d.INV;
            } else if (d.inv != null && d.inv !== '') {
                raw = d.inv;
            } else {
                raw = d.inventory;
            }
            const n = Number(raw);
            return isFinite(n) && n > 0 ? n : 0;
        }
        function chPromoSkuDil(d) {
            const inv = chPromoShopifyInv(d);
            if (!(inv > 0)) return 0;
            return (chPromoOvL30(d) / inv) * 100;
        }
        function chPromoListingDilMap() {
            const src = (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length)
                ? allTableData
                : null;
            if (chPromoListingDilCache && chPromoListingDilSrc === src) return chPromoListingDilCache;
            const dataset = chPromoPromoDataset();
            const keyOf = chPromoVariationKeyFn(dataset);
            chPromoListingDilSrc = src;
            chPromoListingDilCache = {
                keyOf: keyOf,
                byKey: chPromoParentDilByKey(dataset, keyOf),
            };
            return chPromoListingDilCache;
        }
        /** Listing Dil = Σ OV L30 ÷ Σ INV by variation item id (same as Dil vs PRMT Apply). */
        function chPromoListingDil(d) {
            if (!d) return 0;
            const cache = chPromoListingDilMap();
            const k = cache.keyOf(d);
            const agg = k ? cache.byKey[k] : null;
            if (agg) return agg.inv > 0 ? agg.dil : 0;
            return chPromoSkuDil(d);
        }
        function chPromoDil(d) {
            // Every page: Dil = OV L30 ÷ Shopify INV, per SKU. Exact 0 stays in the 0–0 slab.
            return chPromoSkuDil(d);
        }
        function chPromoIsEbayChannel() {
            return String(CHANNEL_PROMO_CHANNEL).indexOf('ebay') === 0;
        }
        /** AliExpress / Shein analytics: 0-sold Target GROI% / marketplace_percentages (no LMP cap). */
        function chPromoIsAeStyleSpriceChannel() {
            return CHANNEL_PROMO_CHANNEL === 'aliexpress' || CHANNEL_PROMO_CHANNEL === 'shein';
        }
        function chPromoUsesAmazonDilPrmtSlabs() {
            return !!CH_PEF_USES_AMAZON_DIL_SLABS;
        }
        function chPromoUsesAmazonCvrDisc() {
            return !!CHANNEL_PROMO_USES_AMAZON_CVR_DISC;
        }
        /** Live PRMT% from Dil slabs (eBay / AE / Shein / Newegg / TikTok Amazon map). */
        function chPromoUsesLiveDilPrmtSlabs() {
            if (chPromoHideDilPrmt()) return false;
            return chPromoIsEbayChannel()
                || CHANNEL_PROMO_CHANNEL === 'aliexpress'
                || CHANNEL_PROMO_CHANNEL === 'shein'
                || CHANNEL_PROMO_CHANNEL === 'newegg'
                || chPromoUsesAmazonDilPrmtSlabs();
        }
        /** Live cvr % from CVR vs CPN slabs (eBay / Newegg / AliExpress). Amazon CVR Disc has its own column path. */
        function chPromoUsesLiveCvrCpnSlabs() {
            if (CHANNEL_PROMO_HIDE_CVR_CPN) return false;
            return (chPromoIsEbayChannel()
                || CHANNEL_PROMO_CHANNEL === 'newegg'
                || CHANNEL_PROMO_CHANNEL === 'tiktok'
                || CHANNEL_PROMO_CHANNEL === 'tiktok2'
                || CHANNEL_PROMO_CHANNEL === 'fb_marketplace'
                || (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()))
                && !chPromoUsesAmazonCvrDisc();
        }
        function chPromoHasSaleQty(d) {
            if (chPromoIsEbayChannel()) return chPromoEbayListingSaleQty(d) > 0;
            if (CHANNEL_PROMO_CHANNEL === 'aliexpress' || CHANNEL_PROMO_CHANNEL === 'shein') {
                return (Number(d && (d.al30 != null ? d.al30 : d.AL30)) || 0) > 0;
            }
            const f = chPromoCfg.soldField;
            if (f) return (Number(d && d[f]) || 0) > 0;
            return true;
        }
        function chPromoSaleGateLabel() {
            if (chPromoIsEbayChannel()) return 'eBay sale (E L30) > 0';
            if (chPromoCfg.soldField) return chPromoSoldFieldLabel() + ' > 0';
            return '';
        }
        function chPromoLivePrice(d) {
            return chPromoRound2(chPromoPrice(d));
        }
        function chPromoOvl30(d) {
            return Number(d && (d.L30 != null ? d.L30 : d['eBay L30']))
                || Number(d && d.ov_l30)
                || Number(d && d.ovl30)
                || 0;
        }
        function chPromoParentName(d) {
            const raw = (d && d.Parent != null && String(d.Parent).trim() !== '')
                ? d.Parent
                : (d && d.parent);
            return String(raw || '').trim().replace(/^PARENT\s+/i, '').trim();
        }
        /** Variation listing key: shared eBay item_id, else Parent. Same sale hits every child. */
        function chPromoVariationKeyFn(dataset) {
            const parentToItem = {};
            (dataset || []).forEach(function(d) {
                if (!d || !chPromoIsChildRow(d)) return;
                const parent = chPromoParentName(d).toUpperCase();
                const itemId = String(d.eBay_item_id || d.item_id || d.ebay_item_id || '').trim();
                if (parent && itemId && itemId !== '0') parentToItem[parent] = parentToItem[parent] || itemId;
            });
            return function keyOf(d) {
                if (!d) return '';
                const itemId = String(d.eBay_item_id || d.item_id || d.ebay_item_id || '').trim();
                if (itemId && itemId !== '0') return 'item:' + itemId;
                const parent = chPromoParentName(d).toUpperCase();
                if (parent && parentToItem[parent]) return 'item:' + parentToItem[parent];
                if (parent) return 'parent:' + parent;
                const sku = chPromoSku(d);
                return sku ? 'sku:' + chPromoSkuKey(sku) : '';
            };
        }
        function chPromoFlattenPromoRows(rows) {
            const out = [];
            const seen = new Set();
            function walk(d) {
                if (!d || typeof d !== 'object') return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (sku) {
                    if (seen.has(sku)) {
                        const kids = d._children;
                        if (Array.isArray(kids)) kids.forEach(walk);
                        return;
                    }
                    seen.add(sku);
                }
                out.push(d);
                const kids = d._children;
                if (Array.isArray(kids)) kids.forEach(walk);
            }
            (rows || []).forEach(walk);
            return out;
        }
        function chPromoPromoDataset() {
            let raw;
            if (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) {
                raw = allTableData;
            } else {
                raw = [];
                chPromoEachTableRow(function(row, d) { raw.push(d); });
            }
            return chPromoFlattenPromoRows(raw);
        }
        /** Parent/listing Dil = Σ OV L30 / Σ INV (same formula as the Dil column). */
        function chPromoParentDilByKey(dataset, keyOf) {
            const sums = {};
            (dataset || []).forEach(function(d) {
                if (!d || !chPromoIsChildRow(d)) return;
                const key = keyOf(d);
                if (!key) return;
                if (!sums[key]) sums[key] = { inv: 0, l30: 0 };
                sums[key].inv += chPromoInv(d);
                sums[key].l30 += chPromoOvl30(d);
            });
            const out = {};
            Object.keys(sums).forEach(function(key) {
                const inv = sums[key].inv;
                out[key] = { dil: inv > 0 ? (sums[key].l30 / inv) * 100 : 0, inv: inv };
            });
            return out;
        }
        function chPromoCvr(d) {
            if (!d) return 0;
            if (CHANNEL_PROMO_CHANNEL === 'fb_marketplace') {
                let fbCvr = Number(d['CVR%'] != null ? d['CVR%'] : d.cvr);
                if (isFinite(fbCvr) && fbCvr >= 0) return fbCvr;
                const views = Number(d.views) || 0;
                const sold = Number(d.sold) || 0;
                return views > 0 ? chPromoRound2((sold / views) * 100) : 0;
            }
            if (CHANNEL_PROMO_CHANNEL === 'aliexpress') {
                let aeCvr = Number(d.cvr);
                if (isFinite(aeCvr) && aeCvr > 0) return aeCvr;
                const views = Number(d.views) || 0;
                const orders = Number(d.output_order) || 0;
                return views > 0 ? chPromoRound2((orders / views) * 100) : 0;
            }
            if (CHANNEL_PROMO_CHANNEL === 'shein') {
                let sheinCvr = Number(d.cvr);
                if (isFinite(sheinCvr) && sheinCvr >= 0) return sheinCvr;
                const views = Number(d.views) || 0;
                const sold = Number(d.al30 != null ? d.al30 : d.AL30) || 0;
                return views > 0 ? chPromoRound2((sold / views) * 100) : 0;
            }
            const f = chPromoCfg.cvrField;
            let cvr = Number(f ? d[f] : NaN);
            if (isFinite(cvr) && cvr >= 0) return cvr;
            cvr = Number(d.cvr);
            if (isFinite(cvr) && cvr >= 0) return cvr;
            cvr = Number(d.CVR_L30);
            if (isFinite(cvr) && cvr >= 0) return cvr;
            cvr = Number(d['CVR%']);
            if (isFinite(cvr) && cvr >= 0) return cvr;
            cvr = Number(d.SCVR);
            if (isFinite(cvr) && cvr >= 0) return cvr;
            cvr = Number(d.CVR);
            if (isFinite(cvr) && cvr >= 0) return cvr;
            const views = Number(d.Views || d.Sess30 || d.views || d.t_views || 0) || 0;
            const l30 = Number(d['RV L30'] || d['eBay L30'] || d['B2B L30'] || d['MC L30']
                || d['W_L30'] || d['TT L30'] || d.L30 || d.l30 || 0) || 0;
            if (views > 0) return chPromoRound2((l30 / views) * 100);
            const sold = Number((chPromoCfg.soldField && d[chPromoCfg.soldField]) || d.al30 || d.sold || 0) || 0;
            const ov = chPromoOvl30(d);
            return ov > 0 ? chPromoRound2((sold / ov) * 100) : 0;
        }
        function parseChPromoPercentAmount(raw) {
            const s = String(raw == null ? '' : raw).trim();
            if (!s) return null;
            const num = parseFloat(s.replace(/[%$,\s]/g, '').replace(',', '.'));
            if (!isFinite(num) || num === 0) return null;
            return { type: 'percent', value: Math.abs(num) };
        }
        function parseChPromoPercentAllowZero(raw) {
            const s = String(raw == null ? '' : raw).trim();
            if (s === '') return null;
            const num = parseFloat(s.replace(/[%$,\s]/g, '').replace(',', '.'));
            if (!isFinite(num) || num < 0) return null;
            return { type: 'percent', value: Math.abs(num) };
        }
        function chPromoTemuSpriceFromStdPrmtCpn(d, overrides) {
            const std = chPromoStdBase(d);
            if (!(std > 0)) return null;
            const prmt = overrides && overrides.prmt != null
                ? Math.max(0, Number(overrides.prmt) || 0)
                : Math.max(0, Number(d.prmt_pct != null ? d.prmt_pct : d._prmt_pct_applied) || 0);
            const cpn = overrides && overrides.cpn != null
                ? Math.max(0, Number(overrides.cpn) || 0)
                : Math.max(0, Number(d.cpn_pct != null ? d.cpn_pct : d._cpn_pct_applied) || 0);
            const adj = (typeof computeCvrUpDnPct === 'function') ? (Number(computeCvrUpDnPct(d)) || 0) : 0;
            const totalDisc = Math.min(99.99, Math.max(0, prmt + cpn + adj));
            const price = totalDisc > 0
                ? chPromoRound2(std * (1 - (totalDisc / 100)))
                : chPromoRound2(std);
            return price >= 0.01 ? price : null;
        }
        function chPromoReverbComboEnabled() {
            return !!CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES;
        }
        /** S PRC = Std × (1 − (PRMT% + CPN%)/100) — Temu, Faire, and Reverb coupon. */
        function chPromoPrmtCpnComboEnabled() {
            return CHANNEL_PROMO_CHANNEL === 'temu'
                || CHANNEL_PROMO_CHANNEL === 'temu2'
                || CHANNEL_PROMO_CHANNEL === 'temu3'
                || CHANNEL_PROMO_CHANNEL === 'faire'
                || (CHANNEL_PROMO_CHANNEL === 'reverb' && !CHANNEL_PROMO_HIDE_CVR_CPN);
        }
        function chPromoZeroSoldPrmtInt(d) {
            return Math.max(0, Number(d && (d.zero_sold_prmt != null && d.zero_sold_prmt !== ''
                ? d.zero_sold_prmt : d._zero_sold_prmt_applied)) || 0);
        }
        function chPromoKeepZeroSoldPrcSprice(d) {
            if (CHANNEL_PROMO_CHANNEL === 'reverb') return false;
            return !!(d && (d.ZERO_SOLD_PRC_APPLIED === true || d.ZERO_SOLD_PRC_APPLIED === 1
                || d.ZERO_SOLD_PRC_APPLIED === '1' || d.ZERO_SOLD_PRC_APPLIED === 'true'));
        }
        function chPromoIsTemuPromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'temu' || CHANNEL_PROMO_CHANNEL === 'temu2' || CHANNEL_PROMO_CHANNEL === 'temu3';
        }
        function chPromoIsFairePromoChannel() {
            return CHANNEL_PROMO_CHANNEL === 'faire';
        }
        /** Temu / Faire: 0 Sold Dil→GROI, else Std × (1 − T Promo). Faire never applies EB/Amz/LMP caps. */
        function chPromoUsesPrmtCpnDiscountedStart() {
            return chPromoIsTemuPromoChannel() || chPromoIsFairePromoChannel();
        }
        /** Persist SPRICE = 0, then insert the discounted or LMP-capped price — all marketplace blades. */
        function chPromoShouldPersistClearThenSprice() {
            return true;
        }
        /** Temu discounted start: 0 Sold Dil→Target GROI%, else Std × (1 − T Promo). Never stored S PRC. */
        function chPromoTemuDiscountedStart(d) {
            const zeroSold = typeof chPromoTemuZeroSoldSprice === 'function'
                ? Number(chPromoTemuZeroSoldSprice(d))
                : 0;
            if (zeroSold > 0) return chPromoRound2(zeroSold);
            if (typeof chPromoTemuSpriceFromStdPrmtCpn === 'function') {
                const combo = Number(chPromoTemuSpriceFromStdPrmtCpn(d));
                if (combo > 0) return chPromoRound2(combo);
            }
            if (typeof chPromoSpriceFromStdTPromo === 'function') {
                const calc = Number(chPromoSpriceFromStdTPromo(d, { skip_lmp_cap: true }));
                if (calc > 0) return chPromoRound2(calc);
            }
            return 0;
        }
        /** Temu: 0 Sold Dil→Target GROI%, else min(Discounted, eBay, Amz, displayed LMP). Faire: same rules, no caps. */
        function chPromoResolveTemuSprice(d, sprice, extra) {
            extra = extra || {};
            if (d && chPromoUsesPrmtCpnDiscountedStart()) {
                const zeroSold = typeof chPromoTemuZeroSoldSprice === 'function'
                    ? Number(chPromoTemuZeroSoldSprice(d))
                    : 0;
                if (zeroSold > 0) return chPromoRound2(zeroSold);
            }
            if (d && chPromoIsFairePromoChannel()) {
                const start = (extra.use_passed_as_discounted && Number(sprice) > 0)
                    ? Number(sprice)
                    : (chPromoTemuDiscountedStart(d) || Number(sprice) || 0);
                return start > 0 ? chPromoRound2(start) : 0;
            }
            if (d && typeof temuPrepareSpriceForSave === 'function' && chPromoIsTemuPromoChannel()) {
                const start = (extra.use_passed_as_discounted && Number(sprice) > 0)
                    ? Number(sprice)
                    : (chPromoTemuDiscountedStart(d) || Number(sprice) || 0);
                const opts = Object.assign({}, extra, {
                    use_passed_as_discounted: extra.use_passed_as_discounted === true || start > 0,
                });
                const v = Number(temuPrepareSpriceForSave(d, start, opts));
                if (v > 0) return chPromoRound2(v);
            }
            const n = chPromoRound2(sprice);
            if (typeof temuClampSpriceBand2699 === 'function') {
                const clamped = Number(temuClampSpriceBand2699(n));
                if (clamped > 0) return chPromoRound2(clamped);
            }
            return n;
        }
        /** Temu discount apply: wipe stored S PRC, then save Discounted → lowest of EB / Amz / LMP. */
        function chPromoClearThenRuleTemuSprice(row, candidate) {
            if (!row || !chPromoIsTemuPromoChannel()) {
                const n = Number(candidate);
                return (isFinite(n) && n > 0) ? chPromoRound2(n) : 0;
            }
            if (typeof temuClearAndPrepareSprice === 'function') {
                const v = Number(temuClearAndPrepareSprice(row, candidate));
                if (v > 0) return chPromoRound2(v);
            }
            try {
                row.update({ sprice: null, SPRICE: null });
            } catch (e) { /* ignore */ }
            const d = (typeof row.getData === 'function' ? row.getData() : row) || {};
            const passed = Number(candidate);
            return chPromoResolveTemuSprice(d, passed, { use_passed_as_discounted: passed > 0 });
        }
        /** Temu / Faire 0 Sold Dil→Target GROI% owns S PRC. Dil/PRMT/CPN must not overwrite it. */
        function chPromoTemuZeroSoldOwnsSprice(d) {
            if (typeof chPromoUsesSprcDilInsteadOfPrmt === 'function' && chPromoUsesSprcDilInsteadOfPrmt()) {
                return false;
            }
            return chPromoUsesPrmtCpnDiscountedStart()
                && typeof chPromoIsZeroSoldRow === 'function'
                && chPromoIsZeroSoldRow(d);
        }
        /** Uncapped 0 Sold Dil→Target GROI% S PRC, or 0 if the row is not 0-sold. */
        function chPromoTemuZeroSoldSprice(d) {
            if (!chPromoTemuZeroSoldOwnsSprice(d)) return 0;
            const n = typeof chPromoZeroSoldRuleSprice === 'function'
                ? Number(chPromoZeroSoldRuleSprice(d))
                : 0;
            return (isFinite(n) && n > 0) ? chPromoRound2(n) : 0;
        }
        function chPromoReverbSpriceFromStdBothPrmt(d, overrides) {
            const std = chPromoStdBase(d);
            if (!(std > 0)) return null;
            const prmt = overrides && overrides.prmt != null
                ? Math.max(0, Number(overrides.prmt) || 0)
                : Math.max(0, Number(d.prmt_pct != null ? d.prmt_pct : d._prmt_pct_applied) || 0);
            const zeroSold = overrides && overrides.zeroSold != null
                ? Math.max(0, Number(overrides.zeroSold) || 0)
                : chPromoZeroSoldPrmtInt(d);
            const totalDisc = Math.min(99.99, prmt + zeroSold);
            const price = totalDisc > 0
                ? chPromoRound2(std * (1 - (totalDisc / 100)))
                : chPromoRound2(std);
            return price >= 0.01 ? price : null;
        }
        function applyChPromoToSpriceBase(base, promo) {
            if (!(base > 0) || !promo) return null;
            const next = base * (1 - (promo.value / 100));
            return Math.max(0.01, chPromoRound2(next));
        }
        function getChPromoDiscountBase(d, appliedKey) {
            let base = chPromoGetSprice(d) > 0 ? chPromoGetSprice(d) : chPromoPrice(d);
            const prev = Number(d[appliedKey] || 0) || 0;
            if (prev > 0 && prev < 100) base = base / (1 - (prev / 100));
            return chPromoRound2(base);
        }
        function fmtChPromoCell(value, placeholder) {
            if (value === null || value === undefined || value === '') {
                return '<span class="ch-pef-promo-cell">' + placeholder + '</span>';
            }
            return '<span class="ch-pef-promo-cell has-val">' + String(value) + '</span>';
        }
        function chPromoEscAttr(s) {
            if (typeof escAttr === 'function') return escAttr(s);
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }
        function chPromoHistoryDotHtml(sku, metric, pct) {
            if (!sku) return '';
            const n = Number(pct);
            const has = isFinite(n) && n > 0;
            let color = '#adb5bd';
            let label = metric;
            if (metric === 'cpn') { color = has ? '#20c997' : '#adb5bd'; label = 'CPN%'; }
            else if (metric === 'prmt') { color = has ? '#0d6efd' : '#adb5bd'; label = 'PRMT%'; }
            else if (metric === 'push_prc') { color = has ? '#FF9900' : '#adb5bd'; label = 'Push Prc'; }
            const tip = label
                + (has ? (metric === 'push_prc' ? (' = $' + Number(n).toFixed(2)) : (' = ' + n + '%')) : '')
                + ' — click for daily history (PDT)';
            return '<button type="button" class="btn btn-sm p-0 view-sku-chart ch-pef-hist-dot align-middle" '
                + 'data-sku="' + chPromoEscAttr(sku) + '" data-metric="' + chPromoEscAttr(metric) + '" '
                + 'title="' + chPromoEscAttr(tip) + '" '
                + 'style="border:none;background:none;cursor:pointer;padding:0;line-height:1;vertical-align:middle;">'
                + '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;'
                + 'background:' + color + ';flex-shrink:0;"></span></button>';
        }

        function saveChannelPromoFields(sku, fields) {
            const payload = Object.assign({
                channel: CHANNEL_PROMO_CHANNEL,
                sku: sku,
                _token: chPromoCsrf(),
            }, fields || {});
            return $.ajax({
                url: CH_PROMO_SAVE_URL,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: payload,
            });
        }

        function saveChannelSprice(sku, sprice, silent, extra) {
            extra = extra || {};
            const rowData = chPromoRowDataFromExtra(extra);
            const requested = Number(sprice);
            let val;
            if (!(requested > 0)) {
                // Persist a real clear. Temu prepare would otherwise rewrite Std × promo.
                val = 0;
            } else if (rowData && typeof temuPrepareSpriceForSave === 'function'
                && (CHANNEL_PROMO_CHANNEL === 'temu' || CHANNEL_PROMO_CHANNEL === 'temu2' || CHANNEL_PROMO_CHANNEL === 'temu3')) {
                val = temuPrepareSpriceForSave(rowData, sprice);
            } else {
                if (rowData && (CHANNEL_PROMO_CHANNEL === 'shopify_b2c' || CHANNEL_PROMO_CHANNEL === 'newegg')) {
                    const rawKeep = chPromoRound2(sprice);
                    const amzKeep = chPromoRound2(chPromoAmazonPrice(rowData));
                    if (rawKeep > 0 && amzKeep > 0 && rawKeep > amzKeep) {
                        val = rawKeep;
                    }
                }
                if (!(val > 0)) {
                    val = extra.skip_lmp_cap || !chPromoShouldCapSpriceToLmp(rowData)
                        ? chPromoRound2(sprice)
                        : (rowData ? chPromoCapSpriceToLmp(rowData, sprice, extra) : chPromoRound2(sprice));
                    if (rowData) val = chPromoCapSpriceToAmz(rowData, val);
                    if (rowData) val = chPromoFloorShopifySpriceToAmz(rowData, val);
                    if (val > 0) val = chPromoRoundChannelSprice(val);
                }
            }
            if (!sku || !chPromoCfg.saveSpriceUrl) {
                return $.Deferred().reject().promise();
            }
            if (!(val > 0) && chPromoSkipPersistSpriceZero()) {
                return $.Deferred().resolve({ skipped_zero: true }).promise();
            }
            let data;
            if (chPromoCfg.saveSpriceMode === 'updates') {
                data = { updates: [{ sku: sku, sprice: val }], _token: chPromoCsrf() };
            } else {
                data = { sku: sku, sprice: val, _token: chPromoCsrf() };
            }
            const temuListingPush = chPromoIsTemuPromoChannel()
                && typeof enqueueTemuListingPushAfterSave === 'function';
            const queueEnabled = chPromoEbayStdMinusPrmtCpnEnabled()
                && (temuListingPush || typeof enqueueChannelPushSpriceAfterSave === 'function')
                && (typeof chPromoPageReloadPushAllowed !== 'function' || chPromoPageReloadPushAllowed());
            if (queueEnabled || extra.skip_push) data.skip_push = 1;
            return chPromoEnqueueSpriceSave(function() {
                return $.ajax({
                    url: chPromoCfg.saveSpriceUrl,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                    data: data,
                }).done(function() {
                    let shouldQueue = false;
                    if (queueEnabled) {
                        if (extra.queue_push === true) shouldQueue = true;
                        else if (extra.queue_push === false) shouldQueue = false;
                        else shouldQueue = extra.skip_push !== true;
                    }
                    if (shouldQueue && val > 0) {
                        if (temuListingPush) {
                            shouldQueue = enqueueTemuListingPushAfterSave(sku, val, extra.row || null) !== false;
                        } else {
                            shouldQueue = enqueueChannelPushSpriceAfterSave(sku, val, extra.row || null) !== false;
                        }
                    } else if (!(val > 0)) {
                        shouldQueue = false;
                    }
                    if (!silent) chPromoToast('success', shouldQueue ? 'S PRC saved — push queued' : 'S PRC updated');
                }).fail(function() {
                    if (!silent) chPromoToast('error', 'Failed to save S PRC');
                });
            });
        }

        /** Persist promo % first (so refresh keeps PRMT/CPN), then optional S PRC. Returns a Promise. */
        function saveChannelSpriceAndPromo(row, sprice, silent, extra) {
            extra = extra || {};
            const d = row.getData();
            const sku = chPromoSku(d);
            const requested = Number(sprice);
            const val = !(requested > 0)
                ? 0
                : ((typeof temuPrepareSpriceForSave === 'function'
                    && (CHANNEL_PROMO_CHANNEL === 'temu' || CHANNEL_PROMO_CHANNEL === 'temu2' || CHANNEL_PROMO_CHANNEL === 'temu3'))
                    ? temuPrepareSpriceForSave(d, sprice)
                    : chPromoFloorShopifySpriceToAmz(
                        d,
                        extra.skip_lmp_cap || !chPromoShouldCapSpriceToLmp(d)
                            ? chPromoRound2(sprice)
                            : chPromoCapSpriceToLmp(d, sprice, extra)
                    ));
            extra.row = extra.row || row;
            if (!sku) return Promise.resolve(null);
            if (val > 0) {
                row.update(chPromoSpricePatch(val));
                try { row.reformat(); } catch (e) { /* ignore */ }
                if (typeof window.temuSyncSpriceUi === 'function') {
                    window.temuSyncSpriceUi(sku, val, row);
                }
            } else if (!chPromoSkipPersistSpriceZero()) {
                row.update(chPromoSpricePatch(0));
                try { row.reformat(); } catch (e) { /* ignore */ }
            }
            const promoFields = {};
            if (extra.prmt_pct !== undefined && extra.prmt_pct !== null) {
                promoFields.prmt_pct = Number(extra.prmt_pct) || 0;
            }
            if (extra.zero_sold_prmt !== undefined && extra.zero_sold_prmt !== null) {
                promoFields.zero_sold_prmt = Number(extra.zero_sold_prmt) || 0;
            }
            if (extra.cpn_pct !== undefined && extra.cpn_pct !== null) {
                promoFields.cpn_pct = Number(extra.cpn_pct) || 0;
            }
            if (extra.dsc !== undefined && extra.dsc !== null) {
                promoFields.dsc = Number(extra.dsc) || 0;
            }
            if (extra.appr !== undefined) {
                promoFields.appr = extra.appr ? 1 : 0;
            }

            const applyPromoPres = function(pres, updates) {
                if (pres) {
                    if (pres.prmt_pct !== undefined && pres.prmt_pct !== null) {
                        updates.prmt_pct = String(pres.prmt_pct);
                        updates._prmt_pct_applied = Number(pres.prmt_pct) || 0;
                        updates.PEF_PRMT_PCT = Number(pres.prmt_pct) || 0;
                    }
                    if (pres.zero_sold_prmt !== undefined && pres.zero_sold_prmt !== null) {
                        updates.zero_sold_prmt = String(pres.zero_sold_prmt);
                        updates._zero_sold_prmt_applied = Number(pres.zero_sold_prmt) || 0;
                    }
                    if (pres.cpn_pct !== undefined && pres.cpn_pct !== null) {
                        updates.cpn_pct = String(pres.cpn_pct);
                        updates._cpn_pct_applied = Number(pres.cpn_pct) || 0;
                        updates.PEF_CPN_PCT = Number(pres.cpn_pct) || 0;
                    }
                    if (pres.dsc !== undefined && pres.dsc !== null) {
                        updates.dsc = String(pres.dsc);
                        updates._dsc_applied = Number(pres.dsc) || 0;
                    }
                    if (pres.appr !== undefined) updates.appr = !!pres.appr;
                } else {
                    if (promoFields.prmt_pct !== undefined) {
                        updates.prmt_pct = String(promoFields.prmt_pct);
                        updates._prmt_pct_applied = Number(promoFields.prmt_pct) || 0;
                        updates.PEF_PRMT_PCT = Number(promoFields.prmt_pct) || 0;
                    }
                    if (promoFields.zero_sold_prmt !== undefined) {
                        updates.zero_sold_prmt = String(promoFields.zero_sold_prmt);
                        updates._zero_sold_prmt_applied = Number(promoFields.zero_sold_prmt) || 0;
                    }
                    if (promoFields.cpn_pct !== undefined) {
                        updates.cpn_pct = String(promoFields.cpn_pct);
                        updates._cpn_pct_applied = Number(promoFields.cpn_pct) || 0;
                        updates.PEF_CPN_PCT = Number(promoFields.cpn_pct) || 0;
                    }
                    if (promoFields.dsc !== undefined) {
                        updates.dsc = String(promoFields.dsc);
                        updates._dsc_applied = Number(promoFields.dsc) || 0;
                    }
                    if (promoFields.appr !== undefined) updates.appr = !!promoFields.appr;
                }
            };

            return new Promise(function(resolve) {
                const afterPromo = function(pres) {
                    const updates = {};
                    applyPromoPres(pres, updates);
                    const finish = function(response) {
                        if (response) {
                            if (response.data !== undefined) Object.assign(updates, chPromoSpricePatch(response.data));
                            if (response.sgpft_percent !== undefined) updates.SGPFT = response.sgpft_percent;
                            if (response.spft_percent !== undefined) {
                                updates['Spft%'] = response.spft_percent;
                                updates.SPFT = response.spft_percent;
                                updates.SNPFT = response.spft_percent;
                            }
                            if (response.sroi_percent !== undefined) updates.SROI = response.sroi_percent;
                            if (response.sgroi_percent !== undefined) updates.SGROI = response.sgroi_percent;
                            if (response.snroi_percent !== undefined) updates.SNROI = response.snroi_percent;
                            if (response.sroi_percent !== undefined) updates.sroi_percent = response.sroi_percent;
                            if (response.sgprft_percent !== undefined) updates.sgprft_percent = response.sgprft_percent;
                            if (response.sgpft_percent !== undefined && updates.sgprft_percent == null) {
                                updates.sgprft_percent = response.sgpft_percent;
                            }
                            if (response.spft_percent !== undefined) updates.spft_percent = response.spft_percent;
                        }
                        if (Object.keys(updates).length) row.update(updates);
                        if (typeof applyTemuSpriceRelatedToRow === 'function' && val > 0) {
                            applyTemuSpriceRelatedToRow(row, val, response);
                        } else {
                            try { row.reformat(); } catch (e) { /* ignore */ }
                        }
                        if (!silent) chPromoToast('success', 'S PRC / promo updated');
                        resolve(pres || response || null);
                    };
                    if (chPromoCfg.saveSpriceUrl && (val > 0 || (!(requested > 0) && !chPromoSkipPersistSpriceZero()))) {
                        saveChannelSprice(sku, val, true, extra).done(finish).fail(function() {
                            if (!silent) chPromoToast('error', 'Failed to save S PRC');
                            finish(null);
                        });
                    } else {
                        finish(null);
                    }
                };

                if (Object.keys(promoFields).length) {
                    saveChannelPromoFields(sku, promoFields)
                        .done(function(pres) { afterPromo(pres); })
                        .fail(function() {
                            if (!silent) chPromoToast('error', 'Promo save failed');
                            // Still keep UI values and try S PRC
                            afterPromo(null);
                        });
                } else if (chPromoCfg.saveSpriceUrl && (val > 0 || !(requested > 0))) {
                    afterPromo(null);
                } else {
                    resolve(null);
                }
            });
        }

        /** Wipe stored S PRC (persist 0), then insert the discounted or LMP-capped price. */
        function chPromoPersistClearThenSprice(row, fill, silent, extra) {
            extra = extra || {};
            extra.row = extra.row || row;
            const d = (row && typeof row.getData === 'function')
                ? (row.getData() || {})
                : (extra.rowData || {});
            const sku = chPromoSku(d) || extra.sku || '';
            if (!sku) return Promise.resolve(null);
            extra.sku = sku;
            extra.rowData = extra.rowData || d;
            fill = chPromoFinalSpriceToSave(d, fill, extra);
            if (!(Number(fill) > 0)) {
                return Promise.resolve(null);
            }
            if (chPromoSkipPersistSpriceZero()) {
                if (row && typeof row.update === 'function') {
                    chPromoWipeSpriceRow(row);
                    row.update(chPromoSpricePatch(fill));
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
                if (row && typeof row.getData === 'function') {
                    return Promise.resolve(saveChannelSpriceAndPromo(row, fill, silent, extra));
                }
                return Promise.resolve(saveChannelSprice(sku, fill, silent, extra));
            }
            chPromoWipeSpriceRow(row);
            const wipeExtra = Object.assign({}, extra, { skip_push: true, queue_push: false, row: row });
            const afterWipe = function() {
                if (row && typeof row.getData === 'function') {
                    return Promise.resolve(saveChannelSpriceAndPromo(row, fill, silent, extra));
                }
                if (!(Number(fill) > 0)) return Promise.resolve(null);
                return Promise.resolve(saveChannelSprice(sku, fill, silent, extra));
            };
            return Promise.resolve(saveChannelSprice(sku, 0, true, wipeExtra)).then(afterWipe, afterWipe);
        }

        function collectChPromoSelectedRows() {
            if (typeof table === 'undefined' || !table) return [];
            // Merge selectedSkus + selectedRows + checked DOM boxes (eBay uses selectedSkus;
            // Amazon aliases both). Match case-insensitively like other ebay bulk actions.
            const keys = new Set();
            function addSku(s) {
                const k = chPromoSkuKey(s);
                if (k) keys.add(k);
            }
            if (typeof selectedSkus !== 'undefined' && selectedSkus && selectedSkus.forEach) {
                selectedSkus.forEach(addSku);
            }
            if (typeof selectedRows !== 'undefined' && selectedRows && selectedRows.forEach) {
                selectedRows.forEach(addSku);
            }
            try {
                document.querySelectorAll('.sku-select-checkbox:checked, .ae-sku-chk:checked, .shein-sku-chk:checked').forEach(function(el) {
                    addSku(el.getAttribute('data-sku') || (el.dataset && el.dataset.sku) || '');
                });
            } catch (e) { /* ignore */ }
            if (!keys.size) return [];
            return table.getRows().filter(function(row) {
                const d = row.getData();
                return chPromoIsChildRow(d) && keys.has(chPromoSkuKey(chPromoSku(d)));
            }).map(function(row) {
                return { row: row, d: row.getData() };
            });
        }
        function collectChPromoSelectedParentRows() {
            if (typeof table === 'undefined' || !table) return [];
            const keys = new Set();
            function addSku(s) {
                const k = chPromoSkuKey(s);
                if (k) keys.add(k);
            }
            if (typeof selectedSkus !== 'undefined' && selectedSkus && selectedSkus.forEach) {
                selectedSkus.forEach(addSku);
            }
            try {
                document.querySelectorAll('.sku-select-checkbox:checked').forEach(function(el) {
                    addSku(el.getAttribute('data-sku') || (el.dataset && el.dataset.sku) || '');
                });
            } catch (e) { /* ignore */ }
            if (!keys.size) return [];
            const out = [];
            chPromoEachTableRow(function(row, d) {
                if (!chPromoIsParentRow(d)) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                const parent = chPromoSkuKey(chPromoParentName(d));
                if (keys.has(sku) || (parent && (keys.has(parent) || keys.has('PARENT ' + parent)))) {
                    out.push({ row: row, d: d });
                }
            });
            return out;
        }
        function collectChPromoVisibleRows() {
            if (typeof table === 'undefined' || !table) return [];
            const out = [];
            const seen = new Set();
            function addRow(row) {
                if (!row || typeof row.getData !== 'function') return;
                const d = row.getData();
                if (chPromoIsChildRow(d)) {
                    const k = chPromoSkuKey(chPromoSku(d));
                    if (k && !seen.has(k)) {
                        seen.add(k);
                        out.push({ row: row, d: d });
                    }
                }
                if (typeof row.getTreeChildren === 'function') {
                    const kids = row.getTreeChildren() || [];
                    for (let i = 0; i < kids.length; i++) addRow(kids[i]);
                }
            }
            const roots = table.getRows('active') || [];
            for (let i = 0; i < roots.length; i++) addRow(roots[i]);
            // View=Parent hides children. Apply still needs those SKUs.
            if (!out.length) {
                const visibleParents = new Set();
                for (let i = 0; i < roots.length; i++) {
                    const d = roots[i] && typeof roots[i].getData === 'function' ? roots[i].getData() : null;
                    if (!d || !chPromoIsParentRow(d)) continue;
                    const p = chPromoParentName(d).toUpperCase();
                    if (p) visibleParents.add(p);
                }
                if (visibleParents.size) {
                    chPromoEachTableRow(function(row, d) {
                        if (!chPromoIsChildRow(d)) return;
                        const p = chPromoParentName(d).toUpperCase();
                        if (p && visibleParents.has(p)) addRow(row);
                    });
                }
            }
            return out;
        }

        /** User-added Dil vs PRMT rows ("Add more row"): custom-N with min ≤ Dil < max. Wins over built-in slabs. */
        function chPromoCustomDilSlabKey(n) {
            if (!isFinite(n)) return null;
            for (let i = 0; i < chPromoDilPrmtRules.length; i++) {
                const r = chPromoDilPrmtRules[i];
                if (!r || String(r.key).indexOf('custom-') !== 0) continue;
                if (r.min == null || r.max == null || r.min === '' || r.max === '') continue;
                const lo = Number(r.min);
                const hi = Number(r.max);
                // From = To (e.g. 0–0) means exactly that Dil value.
                if (isFinite(lo) && isFinite(hi) && hi >= lo && n >= lo && (hi === lo ? n <= hi : n < hi)) return r.key;
            }
            return null;
        }
        function chPromoDilSlabKey(dil) {
            const n = Number(dil);
            if (CH_PEF_USES_REVERB_SLABS) {
                if (!isFinite(n) || n < 0) {
                    return CHANNEL_PROMO_CHANNEL === 'reverb' ? 'lt-0.1' : '0-20';
                }
                if (n > 100) return 'gt-100';
                if (n >= 80) return '80-100';
                if (n >= 60) return '60-80';
                if (n >= 40) return '40-60';
                if (n >= 20) return '20-40';
                // Reverb first slab starts at 0.1% — Dil 0% does not get PRMT.
                if (CHANNEL_PROMO_CHANNEL === 'reverb' && n < 0.1) return 'lt-0.1';
                return '0-20';
            }
            const customKey = chPromoCustomDilSlabKey(n);
            if (customKey) return customKey;
            if (!isFinite(n)) return 'none';
            // Built-in slabs match by their (editable) Dil% range: min ≤ Dil < max. Last slab (24-25) includes max.
            for (let i = 0; i < chPromoDilPrmtRules.length; i++) {
                const r = chPromoDilPrmtRules[i];
                if (!r) continue;
                const range = chPromoBuiltinDilRange(r);
                if (!range) continue;
                // Last slab (24-25) includes its upper bound; From = To (e.g. 0–0) means exactly that Dil.
                const inclusiveMax = r.key === '24-25' || range.max === range.min;
                if (n >= range.min && (n < range.max || (inclusiveMax && n <= range.max))) return r.key;
            }
            return n > 25 ? 'gt-25' : 'none';
        }
        /** Dil% range of a built-in slab: edited min/max, else parsed from its key ("3-6"; first slab starts at 0, so Dil 0% is covered). */
        function chPromoBuiltinDilRange(r) {
            const key = String(r.key || '');
            if (key.indexOf('custom-') === 0 || r.deleted) return null;
            const m = /^(\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)$/.exec(key);
            if (!m || chPromoIsZeroSoldRuleKey(key)) return null;
            let lo = parseFloat(m[1]);
            let hi = parseFloat(m[2]);
            if (r.min != null && r.min !== '' && isFinite(Number(r.min))) lo = Number(r.min);
            // Legacy saved default 0.01 for the first slab → starts at 0 so Dil 0% is covered.
            if (key === '0-3' && Math.abs(lo - 0.01) < 0.0001) lo = 0;
            if (r.max != null && r.max !== '' && isFinite(Number(r.max))) hi = Number(r.max);
            if (!(hi >= lo)) return null;
            return { min: lo, max: hi };
        }
        function chPromoPrmtForRuleKey(key) {
            const rule = chPromoDilPrmtRules.find(function(r) { return r.key === key; });
            if (!rule) return 0;
            const n = Number(rule.prmt);
            return isFinite(n) && n >= 0 ? n : 0;
        }
        function chPromoPrmtForDil(dil) {
            return chPromoPrmtForRuleKey(chPromoDilSlabKey(dil));
        }
        function chPromoDilSgroiEnabled() {
            if (typeof chPromoUsesSprcDilInsteadOfPrmt === 'function' && chPromoUsesSprcDilInsteadOfPrmt()) {
                return false;
            }
            return typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel();
        }
        function chPromoSgroiForRuleKey(key) {
            const rule = chPromoDilSgroiRules.find(function(r) { return r.key === key; });
            if (!rule) return null;
            const n = Number(rule.sgroi);
            return isFinite(n) ? n : null;
        }
        /** Dil slab → Target SGROI% for sold SKUs (AL30 > 0, INV > 0). */
        function chPromoDilSgroiForRow(d) {
            if (!chPromoDilSgroiEnabled() || !d || !chPromoIsChildRow(d)) return null;
            if (chPromoInv(d) <= 0) return null;
            if (typeof chPromoIsZeroSoldRow === 'function' && chPromoIsZeroSoldRow(d)) return null;
            if (typeof chPromoHasSaleQty === 'function' && !chPromoHasSaleQty(d)) return null;
            return chPromoSgroiForRuleKey(chPromoDilSlabKey(chPromoDil(d)));
        }
        function chPromoDilSgroiRuleSprice(d) {
            const roi = chPromoDilSgroiForRow(d);
            if (roi == null) return 0;
            const target = typeof chPromoSpriceFromTargetRoi === 'function'
                ? chPromoSpriceFromTargetRoi(d, roi)
                : 0;
            return (target > 0) ? chPromoRound2(target) : 0;
        }
        /** PRMT% the Dil vs PRMT slabs produce for this row (listing Dil on eBay). */
        function chPromoEbaySlabPrmt(d) {
            if (!d || d.is_parent_summary) return null;
            if (!chPromoIsChildRow(d)) return null;
            if (chPromoInv(d) === 0 && !chPromoIsEbayChannel()) return 0;
            if (chPromoDilPrmtSaleGated() && chPromoIsEbayChannel()
                && typeof chPromoIsZeroSoldRow === 'function'
                && chPromoIsZeroSoldRow(d)) {
                return 0;
            }
            if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                && typeof chPromoHasSaleQty === 'function'
                && !chPromoHasSaleQty(d)) {
                return null;
            }
            // eBay: one markdown sale per listing → same listing-wise Dil (Σ OV L30 ÷ Σ INV by item id)
            // that Save & Apply uses, so every variation (e.g. CAPO AL BLACK) carries the same PRMT%
            // the Push PRmt % button sends (parent PRMT or first child).
            if (chPromoIsEbayChannel()) {
                const agg = chPromoListingDilAgg(d);
                if (agg) return agg.inv > 0 ? chPromoPrmtForDil(agg.dil) : 0;
                if (chPromoInv(d) === 0) return 0;
            }
            return chPromoPrmtForDil(chPromoDil(d));
        }
        /** Listing aggregate { dil, inv } for the row's variation item id, or null. */
        function chPromoListingDilAgg(d) {
            if (!d) return null;
            try {
                const cache = chPromoListingDilMap();
                const k = cache.keyOf(d);
                return k ? (cache.byKey[k] || null) : null;
            } catch (e) {
                return null;
            }
        }
        /** cvr % the CVR vs CPN slabs produce for this row. INV=0 or CVR=0 (no 0% slab) → 0. */
        function chPromoEbaySlabCpn(d) {
            if (!d || d.is_parent_summary) return null;
            if (!chPromoIsChildRow(d)) return null;
            if (chPromoInv(d) === 0) return 0;
            if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                && typeof chPromoHasSaleQty === 'function'
                && !chPromoHasSaleQty(d)) {
                return 0;
            }
            return chPromoCpnForCvr(chPromoCvr(d));
        }
        function chPromoSyncEbayCpnColumnFromSlabs() {
            if (!chPromoUsesLiveCvrCpnSlabs()) return;
            if (typeof table === 'undefined' || !table) return;
            const blocked = typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                chPromoEachTableRow(function(row, d) {
                    if (!chPromoIsChildRow(d)) return;
                    if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                        && typeof chPromoHasSaleQty === 'function'
                        && !chPromoHasSaleQty(d)) {
                        const leftover = Number(d.cpn_pct != null && d.cpn_pct !== ''
                            ? d.cpn_pct : d._cpn_pct_applied);
                        if (isFinite(leftover) && leftover > 0) {
                            chPromoPatchRowData(row, {
                                cpn_pct: '0',
                                _cpn_pct_applied: 0,
                                PEF_CPN_PCT: 0,
                            });
                        }
                        return;
                    }
                    const cpn = chPromoEbaySlabCpn(d);
                    if (cpn == null) return;
                    const current = Number(d.cpn_pct != null && d.cpn_pct !== ''
                        ? d.cpn_pct : d._cpn_pct_applied);
                    if (isFinite(current) && current === cpn) return;
                    chPromoPatchRowData(row, { cpn_pct: String(cpn), _cpn_pct_applied: cpn, PEF_CPN_PCT: cpn });
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
        }
        function chPromoSyncEbayPrmtColumnFromSlabs() {
            // Live-fill PRMT% from Dil slabs (no row selection required).
            if (!chPromoUsesLiveDilPrmtSlabs()) {
                return;
            }
            if (typeof table === 'undefined' || !table) return;
            chPromoInvalidateListingDilCache({ skipApply: true });
            const blocked = typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                chPromoEachTableRow(function(row, d) {
                    if (!chPromoIsChildRow(d)) return;
                    if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                        && typeof chPromoHasSaleQty === 'function'
                        && !chPromoHasSaleQty(d)) {
                        if (typeof chPromoKeepZeroSoldPrcSprice === 'function' && chPromoKeepZeroSoldPrcSprice(d)) {
                            return;
                        }
                        const leftover = Number(d.prmt_pct != null && d.prmt_pct !== ''
                            ? d.prmt_pct : d._prmt_pct_applied);
                        if (isFinite(leftover) && leftover > 0) {
                            chPromoPatchRowData(row, {
                                prmt_pct: '0',
                                _prmt_pct_applied: 0,
                                PEF_PRMT_PCT: 0,
                            });
                        }
                        return;
                    }
                    const prmt = chPromoEbaySlabPrmt(d);
                    if (prmt == null) return;
                    const current = Number(d.prmt_pct != null && d.prmt_pct !== ''
                        ? d.prmt_pct : d._prmt_pct_applied);
                    if (isFinite(current) && current === prmt) return;
                    chPromoPatchRowData(row, { prmt_pct: String(prmt), _prmt_pct_applied: prmt });
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            chPromoScheduleBadgeRefresh();
        }
        function chPromoDilColorBand(dil) {
            const n = Number(dil);
            if (!isFinite(n) || n < 25) return 'red';
            if (n < 50) return 'green';
            return 'pink';
        }
        function chPromoDilColorHex(band) {
            if (band === 'red') return '#a00211';
            if (band === 'green') return '#28a745';
            if (band === 'pink') return '#e83e8c';
            return '#6c757d';
        }
        function chPromoSoldFieldLabel() {
            return chPromoCfg.soldFieldLabel || chPromoCfg.soldField || 'L30';
        }
        /** eBay units sold (E L30). Dil vs PRMT / CVR vs CPN Apply only write SKUs with sale > 0. */
        function chPromoEbaySaleQty(d) {
            return Number(d && (d['eBay L30'] != null ? d['eBay L30'] : (d.ebay_l30 || d['E L30']))) || 0;
        }
        /**
         * Listing-level E L30: own qty, else max among the same eBay item_id / Parent.
         * Variation children often have 0 on the SKU row while the listing sold.
         */
        function chPromoEbayListingSaleQty(d) {
            const own = chPromoEbaySaleQty(d);
            if (own > 0) return own;
            const itemId = String((d && (d.eBay_item_id || d.item_id || d.ebay_item_id)) || '').trim();
            const parent = chPromoParentName(d).toUpperCase();
            if (!itemId && !parent) return 0;
            let max = 0;
            const dataset = chPromoPromoDataset();
            for (let i = 0; i < dataset.length; i++) {
                const row = dataset[i];
                if (!row) continue;
                const sameItem = itemId && itemId !== '0'
                    && String(row.eBay_item_id || row.item_id || row.ebay_item_id || '').trim() === itemId;
                const sameParent = parent && chPromoParentName(row).toUpperCase() === parent;
                if (!sameItem && !sameParent) continue;
                const q = chPromoEbaySaleQty(row);
                if (q > max) max = q;
            }
            return max;
        }
        function chPromoLp(d) {
            const lp = Number(d && (
                d.LP_productmaster != null ? d.LP_productmaster
                : (d.LP != null ? d.LP : d.lp)
            ));
            return (isFinite(lp) && lp > 0) ? lp : 0;
        }
        function chPromoShipCost(d) {
            if (CHANNEL_PROMO_CHANNEL === 'depop'
                || CHANNEL_PROMO_CHANNEL === 'vinted'
                || CHANNEL_PROMO_CHANNEL === 'instagram') return 0;
            if (chPromoIsTemuPromoChannel()) {
                const temuShip = Number(d && (d.temu_ship != null ? d.temu_ship : d.temuShip));
                return isFinite(temuShip) && temuShip > 0 ? temuShip : 0;
            }
            const raw = d && (
                d.Ship_productmaster != null && d.Ship_productmaster !== ''
                    ? d.Ship_productmaster
                    : (d.ebay2_ship != null
                        ? d.ebay2_ship
                        : (d.Ship != null ? d.Ship : d.ship))
            );
            const n = Number(raw);
            return isFinite(n) && n > 0 ? n : 0;
        }
        function chPromoTakehomeMargin(d) {
            let raw = Number(d && d._margin);
            if (isFinite(raw) && raw > 0) return raw > 1 ? (raw / 100) : raw;
            raw = Number(d && d.percentage);
            if (isFinite(raw) && raw > 0) return raw > 1 ? (raw / 100) : raw;
            raw = Number(d && d.factor);
            if (isFinite(raw) && raw > 0) return raw > 1 ? (raw / 100) : raw;
            if (typeof getRowMarginFactor === 'function') {
                try {
                    raw = Number(getRowMarginFactor(d));
                    if (isFinite(raw) && raw > 0) return raw > 1 ? (raw / 100) : raw;
                } catch (e) { /* next */ }
            }
            if (typeof getMacysMargin === 'function') {
                try {
                    raw = Number(getMacysMargin(d));
                    if (isFinite(raw) && raw > 0) return raw > 1 ? (raw / 100) : raw;
                } catch (e) { /* next */ }
            }
            if (typeof reverbTakeRate === 'function') {
                try {
                    raw = Number(reverbTakeRate(d));
                    if (isFinite(raw) && raw > 0) return raw > 1 ? (raw / 100) : raw;
                } catch (e) { /* next */ }
            }
            const globals = [];
            if (typeof CHANNEL_PROMO_TAKEHOME !== 'undefined') globals.push(CHANNEL_PROMO_TAKEHOME);
            if (typeof EBAY_TAKEHOME !== 'undefined') globals.push(EBAY_TAKEHOME);
            if (typeof EBAY2_TAKEHOME !== 'undefined') globals.push(EBAY2_TAKEHOME);
            if (typeof EBAY3_TAKEHOME !== 'undefined') globals.push(EBAY3_TAKEHOME);
            if (typeof EBAY2OP_TAKEHOME !== 'undefined') globals.push(EBAY2OP_TAKEHOME);
            if (typeof MARKETPLACE_PERCENTAGE !== 'undefined') globals.push(MARKETPLACE_PERCENTAGE);
            if (typeof MACYS_DEFAULT_MARGIN !== 'undefined') globals.push(MACYS_DEFAULT_MARGIN);
            if (typeof TEMU_MARGIN !== 'undefined') globals.push(TEMU_MARGIN);
            if (typeof DEFAULT_TIKTOK_MARGIN_FACTOR !== 'undefined') globals.push(DEFAULT_TIKTOK_MARGIN_FACTOR);
            if (typeof TD_PERCENTAGE !== 'undefined') globals.push(TD_PERCENTAGE);
            for (let i = 0; i < globals.length; i++) {
                const t = Number(globals[i]);
                if (isFinite(t) && t > 0) return t > 1 ? (t / 100) : t;
            }
            return 1;
        }
        /** 0 Sold S PRC / SGPFT / SGROI take-home from marketplace_percentages (row._margin). */
        function chPromoZeroSoldTakehomeMargin(d) {
            return chPromoTakehomeMargin(d);
        }
        function chPromoAdsFrac(d) {
            const ch = (typeof CHANNEL_PROMO_CHANNEL !== 'undefined') ? CHANNEL_PROMO_CHANNEL : '';
            let raw = 0;
            // A page whose SNROI% column uses its own Ads% (Shopify B2C TCOS, TikTok listing TACOS%) sets this hook,
            // so the SNROI Cap judges the same Ads% the column shows.
            if (typeof window.CH_PROMO_ADS_FN === 'function') {
                try {
                    const hooked = Number(window.CH_PROMO_ADS_FN(d));
                    if (isFinite(hooked)) return hooked > 0 ? hooked / 100 : 0;
                } catch (eHook) { /* fall through to the channel constants */ }
            }
            try {
                if (ch === 'ebay1' && typeof EBAY_CHANNEL_ADS_PCT !== 'undefined') raw = EBAY_CHANNEL_ADS_PCT;
                else if (ch === 'ebay2' && typeof EBAY2_CHANNEL_ADS_PCT !== 'undefined') raw = EBAY2_CHANNEL_ADS_PCT;
                else if (ch === 'ebay3' && typeof EBAY3_CHANNEL_ADS_PCT !== 'undefined') raw = EBAY3_CHANNEL_ADS_PCT;
                else if (ch === 'amazon' && typeof AMAZON_CHANNEL_ADS_PCT !== 'undefined') raw = AMAZON_CHANNEL_ADS_PCT;
                else if (ch === 'reverb' && typeof REVERB_CHANNEL_ADS_PCT !== 'undefined') raw = REVERB_CHANNEL_ADS_PCT;
                else if (typeof EBAY_CHANNEL_ADS_PCT !== 'undefined') raw = EBAY_CHANNEL_ADS_PCT;
                else if (typeof EBAY2_CHANNEL_ADS_PCT !== 'undefined') raw = EBAY2_CHANNEL_ADS_PCT;
                else if (typeof EBAY3_CHANNEL_ADS_PCT !== 'undefined') raw = EBAY3_CHANNEL_ADS_PCT;
            } catch (e) { raw = 0; }
            const n = parseFloat(raw);
            return (isFinite(n) && n > 0) ? n / 100 : 0;
        }
        function chPromoRoiForZeroSoldDil(dil) {
            const key = chPromoDilColorBand(dil);
            const rule = chPromoZeroSoldDilRules.find(function(r) { return r.key === key; });
            const n = rule ? Number(rule.groi) : 0;
            return isFinite(n) ? n : 0;
        }
        /** Lowest Target GROI% in the 0 Sold table (Temu-style). */
        function chPromoZeroSoldMinGroiFromSlabs() {
            let min = null;
            (chPromoZeroSoldDilRules || []).forEach(function(r) {
                const g = Number(r && r.groi);
                if (!isFinite(g)) return;
                if (min === null || g < min) min = g;
            });
            return min;
        }
        function chPromoZeroSoldReadMinRoi() {
            const $inp = $('#ch-promo-zero-sold-min-roi');
            if ($inp.length) {
                const raw = $inp.val();
                if (raw !== '' && raw != null) {
                    const n = Number(raw);
                    if (isFinite(n) && n > 0) return n;
                }
            }
            const stored = Number(chPromoZeroSoldMinRoi);
            return (isFinite(stored) && stored > 0) ? stored : 0;
        }
        function chPromoZeroSoldTemuStyleTarget() {
            const minGroi = chPromoZeroSoldMinGroiFromSlabs();
            const minRoi = chPromoZeroSoldReadMinRoi();
            if (minGroi == null && !(minRoi > 0)) return null;
            return Math.max(minGroi == null ? 0 : minGroi, minRoi > 0 ? minRoi : 0);
        }
        /** Same Dil as eBay 1 / Dil vs PRMT: listing Dil (Σ OV L30 ÷ Σ INV). */
        function chPromoZeroSoldDilPct(d) {
            return chPromoDil(d);
        }
        function chPromoZeroSoldGroiForRow(d) {
            if (!chPromoIsZeroSoldRow(d)) return null;
            if (typeof chPromoZeroSoldUsesTemuMinRoi === 'function' && chPromoZeroSoldUsesTemuMinRoi()) {
                return chPromoZeroSoldTemuStyleTarget();
            }
            return chPromoRoiForZeroSoldDil(chPromoZeroSoldDilPct(d));
        }
        /**
         * When S PRC is the 0 Sold rule price, show the Dil target (50/60/70).
         * $0.01 rounding on tiny LP can compute 71 for a 70 target — that is not a different rule.
         */
        function chPromoZeroSoldDisplayGroi(d) {
            if (!CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE) return null;
            if (!d || typeof chPromoIsZeroSoldRow !== 'function' || !chPromoIsZeroSoldRow(d)) return null;
            if (!(chPromoLp(d) > 0)) return null;
            const roi = chPromoZeroSoldGroiForRow(d);
            if (roi == null || !isFinite(Number(roi))) return null;
            const rule = typeof chPromoZeroSoldRuleSprice === 'function' ? chPromoZeroSoldRuleSprice(d) : 0;
            if (!(rule > 0)) return null;
            let used = 0;
            if (typeof chPromoLiveSprice === 'function') used = Number(chPromoLiveSprice(d)) || 0;
            if (!(used > 0) && typeof chPromoGetSprice === 'function') used = Number(chPromoGetSprice(d)) || 0;
            if (!(used > 0)) return null;
            if (typeof chPromoNearlyEqual === 'function' && !chPromoNearlyEqual(used, rule)) return null;
            return Number(roi);
        }
        /** S PRC from the 0 Sold Dil→Target GROI% rule. 0 if the row is not 0-sold or cannot be priced. */
        function chPromoZeroSoldRuleSprice(d) {
            if (!CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE) return 0;
            if (!d || typeof chPromoIsZeroSoldRow !== 'function' || !chPromoIsZeroSoldRow(d)) return 0;
            if (!(chPromoLp(d) > 0)) return 0;
            const roi = typeof chPromoZeroSoldGroiForRow === 'function'
                ? chPromoZeroSoldGroiForRow(d)
                : chPromoRoiForZeroSoldDil(chPromoDil(d));
            if (roi == null) return 0;
            const target = chPromoSpriceFromTargetRoi(d, roi);
            return (target > 0) ? chPromoRound2(target) : 0;
        }
        /**
         * Temu SGROI% at a candidate S PRC — same as /temu-decrease:
         *   SGROI = ((S R Price × 0.95) − temu_ship − LP) / LP × 100
         */
        function chPromoTemuSgroiAtSprice(d, sprice) {
            if (typeof temuSpriceCalcParts === 'function') {
                const p = temuSpriceCalcParts(d, sprice);
                return p && p.sgroi != null && isFinite(p.sgroi) ? p.sgroi : null;
            }
            const lp = chPromoLp(d);
            if (!(lp > 0)) return null;
            if (typeof temu2SpftDollars === 'function') {
                const spft = temu2SpftDollars(d, sprice);
                return spft == null ? null : (spft / lp) * 100;
            }
            const ship = chPromoShipCost(d);
            const s = Number(sprice);
            if (!(s > 0)) return null;
            let sR = 0;
            if (typeof temuSRPriceFromRow === 'function') {
                sR = Number(temuSRPriceFromRow(d, s)) || 0;
            } else if (typeof temu2SRPriceFromRow === 'function') {
                sR = Number(temu2SRPriceFromRow(d, s)) || 0;
            } else {
                const mult = 1.1364;
                const candidates = [(s - 2.99) / mult, s / mult];
                let best = 0;
                let bestErr = Infinity;
                candidates.forEach(function(base) {
                    if (!(base > 0)) return;
                    let full = base * mult;
                    if (full <= 26.99) full += 2.99;
                    const err = Math.abs(full - s);
                    if (err < bestErr - 1e-6) {
                        bestErr = err;
                        best = base;
                    } else if (Math.abs(err - bestErr) <= 1e-6 && base > best) {
                        best = base;
                    }
                });
                sR = (best > 0 && bestErr <= 0.05) ? (best <= 26.99 ? best + 2.99 : best) : 0;
            }
            if (!(sR > 0)) return null;
            return ((sR * 0.95 - ship - lp) / lp) * 100;
        }
        /**
         * SGROI% from a Full Temu Price by inverting it — never reuse listing R / Full.
         * Sprc Dil / 0 Sold must price the candidate, not the live listing.
         */
        function chPromoTemuInvertSgroiAtSprice(sprice, lp, ship) {
            const s = Number(sprice);
            const cost = Number(lp);
            const shipN = Number(ship);
            if (!(s > 0) || !(cost > 0) || !isFinite(s) || !isFinite(cost)) return null;
            const shipUse = isFinite(shipN) && shipN > 0 ? shipN : 0;
            const mult = 1.1364;
            const candidates = [(s - 2.99) / mult, s / mult];
            let best = 0;
            let bestErr = Infinity;
            candidates.forEach(function(base) {
                if (!(base > 0)) return;
                let full = base * mult;
                if (full <= 26.99) full += 2.99;
                const err = Math.abs(full - s);
                if (err < bestErr - 1e-6) {
                    bestErr = err;
                    best = base;
                } else if (Math.abs(err - bestErr) <= 1e-6 && base > best) {
                    best = base;
                }
            });
            if (!(best > 0) || bestErr > 0.05) return null;
            const sR = best <= 26.99 ? best + 2.99 : best;
            return ((sR * 0.95 - shipUse - cost) / cost) * 100;
        }
        /** Back-solve S PRC so the on-page Temu SGROI% column equals Target GROI%. */
        function chPromoTemuSpriceFromTargetGroi(d, roiPct) {
            const lp = chPromoLp(d);
            if (!(lp > 0)) return 0;
            const ship = chPromoShipCost(d);
            const roi = isFinite(Number(roiPct)) ? Number(roiPct) : 0;
            // Temu 3: SNROI = (S PRC × 0.88 × margin − ship − LP − S PRC × Ads%) / LP
            if (typeof temuSpriceCalcParts === 'function') {
                const margin = (typeof temuSpriceMargin === 'function') ? temuSpriceMargin(d) : 0;
                const rate = (typeof TEMU2_S_RECOVERY_RATE === 'number' && TEMU2_S_RECOVERY_RATE > 0)
                    ? TEMU2_S_RECOVERY_RATE : 0.88;
                const ads = (typeof temuAdsPercentForNet === 'function')
                    ? (parseFloat(temuAdsPercentForNet()) || 0) : 0;
                const denom = (rate * margin) - (ads / 100);
                if (margin > 0 && rate > 0 && denom > 0) {
                    let out = (lp * (1 + roi / 100) + ship) / denom;
                    if (isFinite(out) && out > 0) {
                        out = chPromoRound2(out);
                        if (typeof temuClampSpriceBand2699 === 'function') {
                            out = chPromoRound2(temuClampSpriceBand2699(out));
                        }
                        return out;
                    }
                }
            }
            const targetSR = (lp * (1 + roi / 100) + ship) / 0.95;
            if (!(targetSR > 0) || !isFinite(targetSR)) return 0;
            let seed = targetSR;
            // targetSR is S R Price: +$2.99 only when that R Price is ≤ $26.99.
            const base = targetSR > 26.99 ? targetSR : Math.max(0.01, targetSR - 2.99);
            if (typeof temuFullPriceFromBase === 'function') {
                const full = temuFullPriceFromBase(base);
                if (full > 0) seed = full;
            } else if (typeof temu2FullPriceFromBase === 'function') {
                const full = temu2FullPriceFromBase(base);
                if (full > 0) seed = full;
            } else {
                let full = base * 1.1364;
                if (full <= 26.99) full += 2.99;
                seed = full;
            }
            seed = chPromoRound2(seed);
            const seedSgroi = chPromoTemuInvertSgroiAtSprice(seed, lp, ship);
            if (seedSgroi != null && Math.abs(seedSgroi - roi) <= 1.5) {
                return seed;
            }
            let lo = Math.max(0.01, seed * 0.35);
            let hi = Math.max(seed * 2.8, seed + 20);
            for (let expand = 0; expand < 10; expand++) {
                const gLo = chPromoTemuInvertSgroiAtSprice(lo, lp, ship);
                const gHi = chPromoTemuInvertSgroiAtSprice(hi, lp, ship);
                if (gLo == null || gHi == null) break;
                if (gLo <= roi && roi <= gHi) break;
                if (roi < gLo) {
                    hi = lo;
                    lo = Math.max(0.01, lo * 0.5);
                } else {
                    lo = hi;
                    hi = hi * 1.8;
                }
            }
            let best = seed;
            let bestErr = Infinity;
            for (let i = 0; i < 40; i++) {
                const mid = (lo + hi) / 2;
                const g = chPromoTemuInvertSgroiAtSprice(mid, lp, ship);
                if (g == null) break;
                const err = Math.abs(g - roi);
                if (err < bestErr) {
                    bestErr = err;
                    best = mid;
                }
                if (g < roi) lo = mid;
                else hi = mid;
            }
            let out = (isFinite(best) && best > 0) ? chPromoRound2(best) : 0;
            if (out > 0 && typeof temuClampSpriceBand2699 === 'function') {
                out = chPromoRound2(temuClampSpriceBand2699(out));
            }
            return out;
        }
        /** Back-solve S PRC so Target % lands. NROI pages include Ads%; Ads%=0 → GROI. Temu uses S R × 0.95. */
        function chPromoSpriceFromTargetRoi(d, roiPct) {
            const lp = chPromoLp(d);
            if (!(lp > 0)) return 0;
            if (chPromoIsTemuPromoChannel()) {
                return chPromoTemuSpriceFromTargetGroi(d, roiPct);
            }
            const margin = chPromoZeroSoldTakehomeMargin(d);
            if (!(margin > 0)) return 0;
            const roi = isFinite(Number(roiPct)) ? Number(roiPct) : 0;
            if (CHANNEL_PROMO_CHANNEL === 'doba_withoutship') {
                const ads = (typeof ebayDilAdsPct === 'function') ? (parseFloat(ebayDilAdsPct()) || 0) : 0;
                const denom = margin - (ads / 100);
                if (denom > 0) {
                    const price = (lp * (1 + roi / 100)) / denom;
                    if (isFinite(price) && price > 0) return chPromoRound2(price);
                }
                const copied = Number(d && (d.doba_tabulator_s_pick != null
                    ? d.doba_tabulator_s_pick
                    : d.DOBA_TABULATOR_S_PICK)) || 0;
                return copied > 0 ? chPromoRound2(copied) : 0;
            }
            const ship = (CHANNEL_PROMO_CHANNEL === 'faire'
                || CHANNEL_PROMO_CHANNEL === 'wayfair'
                || CHANNEL_PROMO_CHANNEL === 'topdawg'
                || CHANNEL_PROMO_CHANNEL === 'fb_marketplace'
                || CHANNEL_PROMO_CHANNEL === 'mercari_woship'
                || CHANNEL_PROMO_CHANNEL === 'depop'
                || CHANNEL_PROMO_CHANNEL === 'vinted'
                || CHANNEL_PROMO_CHANNEL === 'instagram')
                ? 0
                : chPromoShipCost(d);
            // Target NROI pages (eBay 1–3, etc.): include Ads% so SNROI = target.
            // Ads% = 0 → same $ as the old GROI invert.
            const ads = (typeof ebayDilTargetsNroi === 'function' && ebayDilTargetsNroi()
                && typeof ebayDilAdsPct === 'function')
                ? (parseFloat(ebayDilAdsPct()) || 0)
                : 0;
            const denom = margin - (ads / 100);
            if (!(denom > 0)) return 0;
            const price = (lp * (1 + roi / 100) + ship) / denom;
            return (isFinite(price) && price > 0) ? chPromoRoundChannelSprice(price) : 0;
        }
        function chPromoPatchDatasetSprice(sku, updates) {
            const key = chPromoSkuKey(sku);
            if (!key || !updates) return;
            const extra = (typeof window !== 'undefined' && Array.isArray(window.allTableData))
                ? window.allTableData
                : ((typeof allTableData !== 'undefined' && Array.isArray(allTableData)) ? allTableData : []);
            extra.forEach(function(r) {
                if (!r) return;
                if (chPromoSkuKey(chPromoSku(r)) === key) Object.assign(r, updates);
            });
        }
        function chPromoApplySpriceSavePatch(row, fill, saveRes, sku) {
            const updates = Object.assign({}, chPromoSpricePatch(fill));
            if (saveRes && (saveRes.sgpft_percent !== undefined || saveRes.sroi_percent !== undefined
                || saveRes.snroi_percent !== undefined || saveRes.spft !== undefined)) {
                updates.SGPFT = saveRes.sgpft_percent;
                updates['Spft%'] = saveRes.spft_percent;
                updates.SPFT = saveRes.spft_percent;
                updates.SNPFT = saveRes.spft_percent;
                updates.SROI = saveRes.sroi_percent;
                updates.sroi = saveRes.sroi_percent;
                updates.SGROI = saveRes.sgroi_percent;
                updates.SNROI = saveRes.snroi_percent != null ? saveRes.snroi_percent : saveRes.sroi_percent;
                updates.sroi_percent = saveRes.sroi_percent;
                if (saveRes.sgpft_percent !== undefined) {
                    updates.sgpft = saveRes.sgpft_percent;
                    updates.spft = saveRes.sgpft_percent;
                } else if (saveRes.spft !== undefined) {
                    updates.spft = saveRes.spft;
                    if (updates.SGPFT == null) updates.SGPFT = saveRes.spft;
                    if (updates.sgpft == null) updates.sgpft = saveRes.spft;
                }
                updates.sgprft_percent = saveRes.sgprft_percent != null ? saveRes.sgprft_percent : saveRes.sgpft_percent;
                updates.spft_percent = saveRes.spft_percent != null ? saveRes.spft_percent : saveRes.spft;
                if (saveRes.sroi !== undefined && updates.sroi == null) {
                    updates.sroi = saveRes.sroi;
                    updates.SROI = saveRes.sroi;
                }
            }
            if (saveRes && saveRes.ebay_price != null) {
                const live = parseFloat(saveRes.ebay_price);
                if (isFinite(live) && live > 0) {
                    updates['eBay Price'] = live;
                }
            }
            // Local cannot revise eBay. Match Price to the saved calc so the blue
            // triangle can clear on this page (production still uses live Price).
            if (window._chPushSpriceLiveAllowed === false && fill > 0 && updates['eBay Price'] == null) {
                updates['eBay Price'] = fill;
            }
            if (saveRes && chPromoIsEbayChannel()) {
                updates.SPRICE_SERVER = fill > 0 ? chPromoRound2(fill) : 0;
            }
            if (saveRes && saveRes.SPRICE_STATUS) {
                updates.SPRICE_STATUS = saveRes.SPRICE_STATUS;
            } else if (saveRes && saveRes.price_push_success) {
                updates.SPRICE_STATUS = 'pushed';
            } else if (window._chPushSpriceLiveAllowed === false && fill > 0) {
                updates.SPRICE_STATUS = 'saved';
            }
            const shopifyPushed = CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                && fill > 0
                && (
                    updates.SPRICE_STATUS === 'pushed'
                    || !!(saveRes && saveRes.shopify_push && saveRes.shopify_push.ok)
                    || !!(saveRes && saveRes.price_push_success)
                );
            if (shopifyPushed && updates.Price == null) {
                updates.Price = fill;
            }
            if (fill > 0 && updates.sroi == null && updates.SROI == null && row && typeof row.getData === 'function') {
                const d = row.getData() || {};
                const lp = chPromoLp(d);
                const ship = chPromoShipCost(d);
                const margin = chPromoTakehomeMargin(d);
                if (lp > 0) {
                    const sroi = Math.round(((fill * margin - lp - ship) / lp) * 100);
                    const sgpft = fill > 0 ? Math.round(((fill * margin - lp - ship) / fill) * 100) : 0;
                    updates.sroi = sroi;
                    updates.SROI = sroi;
                    updates.sgpft = sgpft;
                    updates.SGPFT = sgpft;
                    updates.spft = sgpft;
                    updates.SPFT = sgpft;
                }
            }
            if (row && typeof row.update === 'function') {
                try { row.update(updates); } catch (e) { /* ignore */ }
                if (shopifyPushed && typeof window.shopifyB2cApplyLivePriceToRow === 'function') {
                    window.shopifyB2cApplyLivePriceToRow(row, fill, {
                        SPRICE_STATUS: updates.SPRICE_STATUS || 'pushed'
                    });
                } else {
                    try { row.reformat(); } catch (e) { /* ignore */ }
                }
            }
            const skuKey = sku || (row && typeof row.getData === 'function'
                ? chPromoSku(row.getData() || {})
                : '');
            if (skuKey) chPromoPatchDatasetSprice(skuKey, updates);
        }
        function chPromoReverbSoldQty(d) {
            const f = chPromoCfg.soldField;
            if (f) return Number(d && d[f]) || 0;
            return Number(d && (d['RV L30'] != null ? d['RV L30'] : d.RV_L30)) || 0;
        }
        function chPromoIsZeroSoldRow(d) {
            if (!d || d.is_parent_summary || !chPromoIsChildRow(d) || d.is_parent) return false;
            const inv = (CHANNEL_PROMO_CHANNEL === 'doba' || CHANNEL_PROMO_CHANNEL === 'doba_withoutship')
                ? (Number(d.shopify_inv) || 0)
                : chPromoInv(d);
            const ebayStock = chPromoIsEbayChannel() ? chPromoEbayStockQty(d) : 0;
            const isMercari = CHANNEL_PROMO_CHANNEL === 'mercari_wship'
                || CHANNEL_PROMO_CHANNEL === 'mercari_woship';
            // Mercari Dil is 0% when INV is 0; still treat L30 = 0 as 0 Sold.
            if (!(inv > 0) && !(ebayStock > 0) && !isMercari) return false;
            if (chPromoIsEbayChannel()) {
                return !(chPromoEbaySaleQty(d) > 0);
            }
            if (CHANNEL_PROMO_CHANNEL === 'aliexpress'
                || CHANNEL_PROMO_CHANNEL === 'shein'
                || (chPromoCfg && chPromoCfg.soldField)) {
                return !chPromoHasSaleQty(d);
            }
            if (CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES) {
                return chPromoReverbSoldQty(d) <= 0;
            }
            const q = Number(d && (d.L30 != null ? d.L30 : (d.l30 != null ? d.l30 : d.sold))) || 0;
            return !(q > 0);
        }
        function chPromoZeroSoldUsesAmazonPrice() {
            return false;
        }
        function chPromoAmazonPrice(d) {
            return Number(d && (d['A Price'] != null ? d['A Price'] : (d.a_price || d.amazon_price))) || 0;
        }
        async function applyChPromoZeroSoldAmazonToTargets(targets, label, opts) {
            opts = opts || {};
            const soldLabel = chPromoSoldFieldLabel();
            const applyTargets = (targets || []).filter(function(item) {
                const d = (item.row && item.row.getData()) || item.d || {};
                return chPromoIsChildRow(d)
                    && chPromoReverbSoldQty(d) <= 0
                    && chPromoInv(d) > 0
                    && chPromoAmazonPrice(d) > 0;
            });
            if (!applyTargets.length) {
                chPromoToast('error', 'No 0 Sold rows (' + soldLabel + ' = 0) with Amazon Price and INV > 0');
                return [];
            }
            const jobs = [];
            const blocked = typeof table !== 'undefined' && table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                applyTargets.forEach(function(item) {
                    const d = item.row.getData() || {};
                    const sku = chPromoSku(d);
                    const amazonPrice = chPromoRound2(chPromoAmazonPrice(d));
                    if (!sku || !(amazonPrice > 0)) return;
                    const patch = Object.assign(
                        chPromoSpricePatch(amazonPrice),
                        chPromoGtSoldMetricsPatch(amazonPrice, d),
                        { SPRICE_STATUS: 'applied' }
                    );
                    item.row.update(patch);
                    jobs.push({ row: item.row, sku: sku, price: amazonPrice });
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            if (!jobs.length) {
                chPromoToast('error', 'No 0 Sold Amazon prices to apply');
                return [];
            }
            const updates = jobs.map(function(j) { return { sku: j.sku, sprice: j.price }; });
            try {
                if (chPromoCfg.saveSpriceBatchUrl) {
                    await saveChannelSpriceBatch(updates, {
                        skip_push: true,
                        queue_push: typeof chPromoPageReloadPushAllowed === 'function' && chPromoPageReloadPushAllowed(),
                    });
                } else {
                    await chPromoMapLimit(jobs, 8, async function(job) {
                        await Promise.resolve(saveChannelSprice(job.sku, job.price, true, {
                            skip_push: true,
                            queue_push: typeof chPromoPageReloadPushAllowed === 'function' && chPromoPageReloadPushAllowed(),
                            row: job.row,
                        }));
                    });
                }
            } catch (e) {
                chPromoToast('error', 'Failed to save S PRC');
                return jobs;
            }
            if (!opts.silentToast) {
                chPromoToast(
                    'success',
                    '0 Sold Rule (' + label + '): Amazon Price → S PRC on ' + jobs.length + ' SKU(s).'
                );
            }
            $('#ch-promo-zero-sold-prmt-status').text('Applied Amazon Price to S PRC for ' + jobs.length + ' SKU(s).');
            if (opts.push && jobs.length) {
                await pushChPromoGtSoldPrices(jobs);
            }
            return jobs;
        }
        async function saveAndApplyChPromoZeroSoldAmazon(opts) {
            opts = opts || {};
            const selected = collectChPromoSelectedRows();
            let targets = selected;
            let label = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                label = 'all visible';
                if (!targets.length) {
                    chPromoToast('error', 'No rows to apply');
                    return;
                }
                if (!opts.push && !confirm('No rows selected — apply Amazon Price to S PRC for visible 0 Sold row(s)?')) {
                    return;
                }
            }
            if (opts.push) {
                if (!confirm(
                    'Apply Amazon Price to S PRC and push to '
                    + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL)
                    + ' for ' + label + ' 0 Sold SKU(s)?'
                )) return;
            }
            const $btn = $(opts.push
                ? '#ch-promo-zero-sold-amz-push-btn, #ch-promo-push-zero-sold-btn, #ch-promo-zero-sold-menu-btn'
                : '#ch-promo-zero-sold-prmt-apply-btn');
            const html = $btn.first().html();
            $btn.prop('disabled', true);
            $('#ch-promo-zero-sold-prmt-apply-btn').html('<i class="fas fa-spinner fa-spin"></i> Applying…');
            try {
                await applyChPromoZeroSoldAmazonToTargets(targets, label, {
                    silentToast: !!opts.push,
                    push: !!opts.push,
                });
            } catch (xhr) {
                chPromoToast('error', 'Apply failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            } finally {
                $btn.prop('disabled', false);
                $('#ch-promo-zero-sold-prmt-apply-btn').html('Apply');
                $('#ch-promo-zero-sold-amz-push-btn').html('<i class="fas fa-upload me-1"></i> Push');
            }
        }
        function chPromoIsZeroSoldRuleKey(key) {
            return String(key || '').indexOf('0-sold-') === 0;
        }
        function chPromoPrmtForZeroSoldRow(d) {
            if (chPromoInv(d) === 0) return 0;
            return chPromoPrmtForRuleKey('0-sold-' + chPromoDilColorBand(chPromoDil(d)));
        }
        function chPromoPrmtForRow(d) {
            if (chPromoInv(d) === 0) return 0;
            if (chPromoIsZeroSoldRow(d)) return chPromoPrmtForZeroSoldRow(d);
            if (CHANNEL_PROMO_CHANNEL === 'reverb' && chPromoReverbSoldQty(d) <= 0) return 0;
            return chPromoPrmtForDil(chPromoDil(d));
        }
        function chPromoCvrSlabKey(cvr) {
            const n = Number(cvr);
            if (!isFinite(n) || n <= 0) return 'eq-0';
            if (n > 7) return 'gt-7';
            if (n >= 6.5) return '6.5-7';
            if (n >= 6) return '6-6.5';
            if (n >= 5) return '5-6';
            if (n >= 4) return '4-5';
            if (n >= 3) return '3-4';
            if (n >= 2) return '2-3';
            if (n >= 1.5) return '1.5-2';
            if (n >= 1) return '1-1.5';
            return '0.01-1';
        }
        function chPromoCpnForCvr(cvr) {
            const key = chPromoCvrSlabKey(cvr);
            const rule = chPromoCvrCpnRules.find(function(r) { return r.key === key; });
            if (!rule) return 0;
            const n = Number(rule.cpn != null ? rule.cpn : rule.disc);
            return isFinite(n) && n >= 0 ? n : 0;
        }
        /**
         * Shopify B2C / Newegg: promo S PRC = Std × (1 − (PRMT+CVR Disc)/100) is below Amz (A Price).
         * Shown / saved S PRC is raised to Amz (Amz label).
         */
        function chPromoShopifyPromoBlockedByAmz(d) {
            if (!chPromoUsesAmzSpriceFloor()) return false;
            if (!d || d.is_parent_summary || !chPromoIsChildRow(d)) return false;
            const amz = chPromoAmazonPrice(d);
            if (!(amz > 0)) return false;
            const std = typeof chPromoStdBase === 'function' ? chPromoStdBase(d) : 0;
            if (!(std > 0)) return false;
            const prmt = chPromoInv(d) === 0 ? 0 : chPromoPrmtForDil(chPromoDil(d));
            const cpn = chPromoInv(d) === 0 ? 0 : chPromoCpnForCvr(chPromoCvr(d));
            const t = Math.min(99.99, Math.max(0, (Number(prmt) || 0) + (Number(cpn) || 0)));
            if (!(t > 0)) return false;
            const sprice = chPromoRound2(std * (1 - t / 100));
            return sprice > 0 && sprice < amz;
        }
        /** Live CVR Disc. % (same as /amazon-tabulator-view). INV=0 → 0. */
        function chPromoCvrDiscForRow(d) {
            if (!d || d.is_parent_summary || !chPromoIsChildRow(d)) return null;
            if (chPromoInv(d) === 0) return 0;
            return chPromoCpnForCvr(chPromoCvr(d));
        }
        function fmtChPromoCvrDiscBadge(pct) {
            const n = Number(pct);
            if (!isFinite(n) || n <= 0) {
                return '<span class="ch-cvr-discount-badge is-zero" title="No CVR Disc">—</span>';
            }
            return '<span class="ch-cvr-discount-badge" title="CVR Disc rule → ' + n + '%">'
                + n + '%</span>';
        }
        function chPromoSyncCvrDiscColumnFromSlabs() {
            if (!chPromoUsesAmazonCvrDisc()) return;
            if (typeof table === 'undefined' || !table) return;
            const blocked = typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                chPromoEachTableRow(function(row, d) {
                    if (!chPromoIsChildRow(d)) return;
                    const disc = chPromoCvrDiscForRow(d);
                    if (disc == null) return;
                    const current = Number(d.cpn_pct != null && d.cpn_pct !== ''
                        ? d.cpn_pct : d._cpn_pct_applied);
                    if (isFinite(current) && current === disc) return;
                    row.update({
                        cpn_pct: String(disc),
                        _cpn_pct_applied: disc,
                    });
                });
            } finally {
                if (blocked) table.restoreRedraw();
            }
            try { table.redraw(true); } catch (e) { /* ignore */ }
        }

        function cascadeChPromoDilPrmtFromFirst() {
            const $rows = $('#ch-promo-dil-prmt-tbody tr').not('.ch-promo-dil-prmt-custom-row');
            if (!$rows.length) return;
            const firstVal = parseFloat($rows.eq(0).find('.ch-promo-dil-prmt-input').val());
            if (!isFinite(firstVal)) return;
            $rows.each(function(i) {
                const prmt = Math.max(0, firstVal - i);
                const $inp = $(this).find('.ch-promo-dil-prmt-input');
                if (i > 0) $inp.val(prmt);
                const key = String($(this).attr('data-key') || '');
                const rule = chPromoDilPrmtRules.find(function(r) { return r.key === key; });
                if (rule) rule.prmt = prmt;
            });
        }
        /** Any Dil vs PRMT number change: update in-memory slabs and refill PRMT% (no sale event). */
        function chPromoOnDilPrmtNumberChanged(inputEl) {
            const first = $('#ch-promo-dil-prmt-tbody .ch-promo-dil-prmt-input').get(0);
            if (inputEl === first) {
                cascadeChPromoDilPrmtFromFirst();
            } else {
                readChPromoDilPrmtRulesFromModal();
            }
            chPromoSyncEbayPrmtColumnFromSlabs();
            if (typeof chPromoScheduleDilPrmtAutoApply === 'function') {
                chPromoScheduleDilPrmtAutoApply({ force: true, saveRules: true });
            }
        }
        function renderChPromoDilPrmtModalTable() {
            const $tb = $('#ch-promo-dil-prmt-tbody').empty();
            let visibleIdx = 0;
            let rowNo = 0;
            let deletedCount = 0;
            chPromoDilPrmtRules.forEach(function(r, idx) {
                if (chPromoIsZeroSoldRuleKey(r.key)) return;
                if (r.deleted) { deletedCount++; return; }
                rowNo++;
                const prmt = isFinite(Number(r.prmt)) ? Number(r.prmt) : 0;
                const isCustom = String(r.key).indexOf('custom-') === 0;
                const range = isCustom
                    ? { min: r.min, max: r.max }
                    : (chPromoBuiltinDilRange(r) || { min: '', max: '' });
                const lo = (range.min != null && range.min !== '' && isFinite(Number(range.min))) ? Number(range.min) : '';
                const hi = (range.max != null && range.max !== '' && isFinite(Number(range.max))) ? Number(range.max) : '';
                const rangeCell = '<td><div class="d-flex align-items-center gap-1">'
                    + '<span class="text-muted small ch-promo-dil-prmt-rowno" style="min-width:20px;">' + rowNo + '.</span>'
                    + '<input type="number" class="form-control form-control-sm ch-promo-dil-prmt-range" data-bound="min" '
                    + 'min="0" step="0.1" style="width:78px;" value="' + lo + '" title="Dil% from (inclusive)">'
                    + '<span>–</span>'
                    + '<input type="number" class="form-control form-control-sm ch-promo-dil-prmt-range" data-bound="max" '
                    + 'min="0" step="0.1" style="width:78px;" value="' + hi + '" title="Dil% to (exclusive)">'
                    + '<span>%</span>'
                    + '<button type="button" class="btn btn-sm btn-outline-danger ms-auto ch-promo-dil-prmt-remove-row" title="Delete this row">'
                    + '<i class="fas fa-trash"></i></button>'
                    + '</div></td>';
                const countCell = '<td class="text-center"><span class="badge bg-info text-dark ch-promo-dil-prmt-count" '
                    + 'title="SKUs currently getting this row\'s PRMT %">…</span></td>';
                if (isCustom) {
                    $tb.append(
                        '<tr class="ch-promo-dil-prmt-custom-row" data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                        + rangeCell
                        + countCell
                        + '<td class="text-end">'
                        + '<input type="number" class="form-control form-control-sm ch-promo-dil-prmt-input" '
                        + 'min="0" step="0.1" value="' + prmt + '" data-idx="' + idx + '">'
                        + '</td></tr>'
                    );
                    return;
                }
                const first = visibleIdx === 0;
                $tb.append(
                    '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                    + rangeCell
                    + countCell
                    + '<td class="text-end">'
                    + '<input type="number" class="form-control form-control-sm ch-promo-dil-prmt-input" '
                    + 'min="0" step="0.1" value="' + prmt + '" data-idx="' + idx + '"'
                    + (first ? ' title="Changing this sets following slabs to −1 each, minimum 0"' : '')
                    + '>'
                    + '</td></tr>'
                );
                visibleIdx++;
            });
            $('#ch-promo-dil-prmt-row-count').text(rowNo + (rowNo === 1 ? ' row' : ' rows'));
            $('#ch-promo-dil-prmt-restore-btn')
                .toggleClass('d-none', deletedCount === 0)
                .find('.ch-promo-dil-prmt-deleted-count').text(deletedCount);
            chPromoRefreshDilPrmtCounts();
        }
        /**
         * How many SKUs each Dil vs PRMT row currently applies to (unique SKU, child rows, INV > 0,
         * and E L30 > 0 where the apply is sale-gated — same rules as Apply).
         */
        function chPromoDilPrmtSlabCounts() {
            const counts = { total: 0, none: 0 };
            const seen = new Set();
            function consider(d) {
                if (!d || !chPromoDilPrmtEligible(d)) return;
                if (chPromoInv(d) <= 0) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku || seen.has(sku)) return;
                seen.add(sku);
                const key = chPromoDilSlabKey(chPromoDil(d));
                const hit = chPromoDilPrmtRules.some(function(r) { return r.key === key && !r.deleted; });
                counts.total++;
                if (!hit) { counts.none++; return; }
                counts[key] = (counts[key] || 0) + 1;
            }
            if (typeof table !== 'undefined' && table && typeof chPromoEachTableRow === 'function') {
                chPromoEachTableRow(function(row, d) { consider(d); });
            }
            chPromoDilPrmtDatasetRows().forEach(consider);
            return counts;
        }
        /** Toolbar "Prmt%" badge: SKUs with PRMT% > 0 applied / total SKUs in the table. */
        function chPromoRefreshPrmtAppliedBadge() {
            const $b = $('#ch-promo-prmt-applied-badge');
            if (!$b.length) return;
            const seen = new Set();
            let applied = 0;
            let total = 0;
            function consider(d) {
                if (!d || !chPromoIsChildRow(d)) return;
                const k = chPromoSkuKey(chPromoSku(d));
                if (!k || seen.has(k)) return;
                seen.add(k);
                total++;
                if (chPromoPrmtInt(d) > 0) applied++;
            }
            try {
                if (typeof table !== 'undefined' && table && typeof chPromoEachTableRow === 'function') {
                    chPromoEachTableRow(function(row, d) { consider(d); });
                }
                chPromoDilPrmtDatasetRows().forEach(consider);
            } catch (e) { /* ignore */ }
            if (!total) return;
            $b.text(applied + '/' + total)
                .attr('title', applied + ' of ' + total + ' SKUs have PRMT% applied');
        }
        let chPromoPrmtBadgeTimer = null;
        function chPromoScheduleBadgeRefresh() {
            clearTimeout(chPromoPrmtBadgeTimer);
            chPromoPrmtBadgeTimer = setTimeout(chPromoRefreshPrmtAppliedBadge, 400);
        }
        // `table` is a let/const declared later in this script — touching it (even via typeof) before
        // then throws "Cannot access 'table' before initialization", so defer and guard with try/catch.
        function bindPrmtAppliedBadge() {
            let t = null;
            try { t = (typeof table !== 'undefined') ? table : null; } catch (e) { t = null; }
            if (!t || !t.on) {
                setTimeout(bindPrmtAppliedBadge, 500);
                return;
            }
            if (t._chPromoPrmtBadgeBound) return;
            t._chPromoPrmtBadgeBound = true;
            try { t.on('dataLoaded', function() { chPromoPrmtTaskSig = ''; }); } catch (e) { /* ignore */ }
            ['dataLoaded', 'renderComplete', 'cellEdited', 'rowUpdated'].forEach(function(ev) {
                try { t.on(ev, chPromoScheduleBadgeRefresh); } catch (e) { /* ignore */ }
            });
            chPromoScheduleBadgeRefresh();
        }
        setTimeout(bindPrmtAppliedBadge, 0);
        function chPromoRefreshDilPrmtCounts() {
            chPromoScheduleBadgeRefresh();
            const $rows = $('#ch-promo-dil-prmt-tbody tr');
            if (!$rows.length) return;
            let counts;
            try { counts = chPromoDilPrmtSlabCounts(); } catch (e) { counts = null; }
            $rows.each(function() {
                const key = String($(this).attr('data-key') || '');
                $(this).find('.ch-promo-dil-prmt-count').text(counts ? (counts[key] || 0) : '–');
            });
            $('#ch-promo-dil-prmt-count-total').text(counts
                ? ('Applied SKUs: ' + (counts.total - counts.none) + ' of ' + counts.total
                    + (counts.none ? (' (' + counts.none + ' outside all ranges)') : ''))
                : '');
        }
        function renderChPromoZeroSoldPrmtModalTable() {
            const $tb = $('#ch-promo-zero-sold-prmt-tbody').empty();
            if (!$tb.length) return;
            const soldColor = {
                '0-sold-red': '#a00211',
                '0-sold-green': '#28a745',
                '0-sold-pink': '#e83e8c',
            };
            chPromoDilPrmtRules.forEach(function(r, idx) {
                if (!chPromoIsZeroSoldRuleKey(r.key)) return;
                const prmt = isFinite(Number(r.prmt)) ? Number(r.prmt) : 0;
                const hex = soldColor[r.key] || '#212529';
                $tb.append(
                    '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                    + '<td><span style="color:' + hex + ';font-weight:600;">' + String(r.label || r.key) + '</span></td>'
                    + '<td class="text-end">'
                    + '<input type="number" class="form-control form-control-sm ch-promo-dil-prmt-input" '
                    + 'min="0" step="0.1" value="' + prmt + '" data-idx="' + idx + '">'
                    + '</td></tr>'
                );
            });
        }
        function readChPromoDilPrmtRulesFromModal() {
            $('#ch-promo-dil-prmt-tbody tr, #ch-promo-zero-sold-prmt-tbody tr').each(function() {
                const key = String($(this).attr('data-key') || '');
                const val = parseFloat($(this).find('.ch-promo-dil-prmt-input').val());
                const rule = chPromoDilPrmtRules.find(function(r) { return r.key === key; });
                if (!rule) return;
                rule.prmt = (isFinite(val) && val >= 0) ? val : 0;
                const $lo = $(this).find('.ch-promo-dil-prmt-range[data-bound="min"]');
                if ($lo.length) {
                    const lo = parseFloat($lo.val());
                    const hi = parseFloat($(this).find('.ch-promo-dil-prmt-range[data-bound="max"]').val());
                    rule.min = isFinite(lo) ? Math.max(0, lo) : null;
                    rule.max = isFinite(hi) ? hi : null;
                    if (isFinite(rule.min) && isFinite(rule.max) && rule.max >= rule.min) {
                        rule.label = chPromoFmtDilBound(rule.min) + '–' + chPromoFmtDilBound(rule.max) + '%';
                    }
                }
            });
            return chPromoDilPrmtRules.map(function(r) {
                const out = { key: r.key, label: r.label, prmt: Number(r.prmt) || 0 };
                const isCustom = String(r.key).indexOf('custom-') === 0;
                if (isCustom) {
                    out.min = r.min;
                    out.max = r.max;
                } else {
                    const range = chPromoBuiltinDilRange(r);
                    if (range) {
                        out.min = range.min;
                        out.max = range.max;
                    }
                    out.deleted = !!r.deleted;
                }
                return out;
            });
        }
        function chPromoFmtDilBound(n) {
            return String(Math.round(Number(n) * 100) / 100);
        }
        /** "Add more row": append a custom Dil range → PRMT% row (starts right after the last range). */
        function chPromoAddDilPrmtRow() {
            readChPromoDilPrmtRulesFromModal();
            let customCount = 0;
            let start = 25;
            chPromoDilPrmtRules.forEach(function(r) {
                if (String(r.key).indexOf('custom-') !== 0) return;
                customCount++;
                if (isFinite(Number(r.max))) start = Math.max(start, Number(r.max));
            });
            if (customCount >= 30) {
                chPromoToast('error', 'Maximum 30 extra rows');
                return;
            }
            const lo = start;
            const hi = start + 5;
            chPromoDilPrmtRules.push({
                key: 'custom-' + Date.now().toString(36) + Math.floor(Math.random() * 1296).toString(36),
                label: chPromoFmtDilBound(lo) + '–' + chPromoFmtDilBound(hi) + '%',
                min: lo,
                max: hi,
                prmt: 0,
            });
            renderChPromoDilPrmtModalTable();
            const $last = $('#ch-promo-dil-prmt-tbody tr.ch-promo-dil-prmt-custom-row').last();
            $last.find('.ch-promo-dil-prmt-range[data-bound="min"]').trigger('focus').trigger('select');
            $('#ch-promo-dil-prmt-status').text('Row added — set Dil% range and PRMT %, then Save & Apply.');
        }
        /** Delete a row: added rows are removed; built-in rows are marked deleted (restorable) and get no PRMT. */
        function chPromoRemoveDilPrmtRow(key) {
            readChPromoDilPrmtRulesFromModal();
            const rule = chPromoDilPrmtRules.find(function(r) { return r.key === key; });
            if (!rule) return;
            if (!window.confirm('Delete the ' + String(rule.label || rule.key) + ' row?')) return;
            if (String(key).indexOf('custom-') === 0) {
                chPromoDilPrmtRules = chPromoDilPrmtRules.filter(function(r) { return r.key !== key; });
            } else {
                rule.deleted = true;
            }
            renderChPromoDilPrmtModalTable();
            $('#ch-promo-dil-prmt-status').text('Row deleted.');
            chPromoSyncEbayPrmtColumnFromSlabs();
            if (typeof chPromoScheduleDilPrmtAutoApply === 'function') {
                chPromoScheduleDilPrmtAutoApply({ force: true, saveRules: true });
            }
        }
        function chPromoRestoreDeletedDilPrmtRows() {
            readChPromoDilPrmtRulesFromModal();
            chPromoDilPrmtRules.forEach(function(r) { if (r.deleted) r.deleted = false; });
            renderChPromoDilPrmtModalTable();
            $('#ch-promo-dil-prmt-status').text('Deleted rows restored.');
            chPromoSyncEbayPrmtColumnFromSlabs();
            if (typeof chPromoScheduleDilPrmtAutoApply === 'function') {
                chPromoScheduleDilPrmtAutoApply({ force: true, saveRules: true });
            }
        }
        /** Range edit on a custom row: refill PRMT% column, auto-apply only when the range is valid. */
        function chPromoOnDilPrmtRangeChanged() {
            readChPromoDilPrmtRulesFromModal();
            let bad = false;
            $('#ch-promo-dil-prmt-tbody tr').each(function() {
                const lo = parseFloat($(this).find('.ch-promo-dil-prmt-range[data-bound="min"]').val());
                const hi = parseFloat($(this).find('.ch-promo-dil-prmt-range[data-bound="max"]').val());
                if (!isFinite(lo) || !isFinite(hi) || lo < 0 || hi < lo) bad = true;
            });
            chPromoRefreshDilPrmtCounts();
            if (bad) {
                $('#ch-promo-dil-prmt-status').text('Each row needs a valid Dil% range (From ≥ 0 and To ≥ From; From = To means exactly that Dil, e.g. 0–0).');
                return;
            }
            chPromoSyncEbayPrmtColumnFromSlabs();
            if (typeof chPromoScheduleDilPrmtAutoApply === 'function') {
                chPromoScheduleDilPrmtAutoApply({ force: true, saveRules: true });
            }
        }
        async function loadChPromoDilPrmtRules() {
            $('#ch-promo-dil-prmt-status').text('Loading…');
            try {
                const res = await $.ajax({
                    url: CH_PROMO_RULES_BASE + '/dil-prmt',
                    method: 'GET',
                    dataType: 'json',
                });
                if (res && Array.isArray(res.rules) && res.rules.length) {
                    chPromoDilPrmtRules = res.rules.map(function(r) { return Object.assign({}, r); });
                }
                if (typeof CH_PEF_SKIP_DIL_EQ_ZERO !== 'undefined' && CH_PEF_SKIP_DIL_EQ_ZERO) {
                    chPromoDilPrmtRules = chPromoDilPrmtRules.filter(function(r) {
                        return r && r.key !== 'eq-0';
                    });
                }
                if (!CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES) {
                    chPromoDilPrmtRules = chPromoDilPrmtRules.filter(function(r) {
                        return !chPromoIsZeroSoldRuleKey(r.key);
                    });
                }
                if (CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES) {
                    const have = {};
                    chPromoDilPrmtRules.forEach(function(r) { have[r.key] = true; });
                    CH_PEF_DIL_PRMT_DEFAULTS_REVERB.forEach(function(d) {
                        if (!have[d.key]) chPromoDilPrmtRules.push(Object.assign({}, d));
                    });
                }
                renderChPromoDilPrmtModalTable();
                renderChPromoZeroSoldPrmtModalTable();
                const defaultMsg = 'Using first-time defaults (0.01–3 … 21–24, 24–25). Save & Apply stores slabs and applies PRMT%. PRMT% auto-applies when Dil slab changes.';
                $('#ch-promo-dil-prmt-status').text(res && res.is_default
                    ? defaultMsg
                    : 'Loaded shared Dil vs PRMT rules (all marketplaces).');
                $('#ch-promo-zero-sold-prmt-status').text(res && res.is_default
                    ? 'Using first-time defaults (0 Sold Red / Green / Pink). Apply to save & apply.'
                    : 'Loaded saved 0 Sold Dil color rules.');
                chPromoSyncEbayPrmtColumnFromSlabs();
                if (typeof chPromoScheduleDilPrmtAutoApply === 'function'
                    && typeof chPromoUsesAmazonStyleRuleApply === 'function'
                    && !chPromoUsesAmazonStyleRuleApply()) {
                    chPromoScheduleDilPrmtAutoApply();
                }
                if (typeof chPromoMarkEbaySpriceRuleReady === 'function') {
                    chPromoMarkEbaySpriceRuleReady('dil');
                }
                if (typeof updateSummary === 'function') updateSummary();
            } catch (e) {
                renderChPromoDilPrmtModalTable();
                renderChPromoZeroSoldPrmtModalTable();
                $('#ch-promo-dil-prmt-status').text('Could not load saved rules — showing defaults.');
                $('#ch-promo-zero-sold-prmt-status').text('Could not load saved rules — showing defaults.');
                chPromoSyncEbayPrmtColumnFromSlabs();
                if (typeof chPromoScheduleDilPrmtAutoApply === 'function'
                    && typeof chPromoUsesAmazonStyleRuleApply === 'function'
                    && !chPromoUsesAmazonStyleRuleApply()) {
                    chPromoScheduleDilPrmtAutoApply();
                }
                if (typeof chPromoMarkEbaySpriceRuleReady === 'function') {
                    chPromoMarkEbaySpriceRuleReady('dil');
                }
                if (typeof updateSummary === 'function') updateSummary();
            }
        }
        function saveChPromoDilPrmtRules(opts) {
            opts = opts || {};
            const rules = readChPromoDilPrmtRulesFromModal();
            return $.ajax({
                url: CH_PROMO_RULES_BASE + '/dil-prmt',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': chPromoCsrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                contentType: 'application/json',
                data: JSON.stringify({ rules: rules, _token: chPromoCsrf() }),
            }).then(function(res) {
                if (res && Array.isArray(res.rules)) {
                    chPromoDilPrmtRules = res.rules.map(function(r) { return Object.assign({}, r); });
                    if (!opts.silent) {
                        renderChPromoDilPrmtModalTable();
                        renderChPromoZeroSoldPrmtModalTable();
                    }
                }
                if (!opts.silent) {
                    $('#ch-promo-dil-prmt-status').text('Saved.');
                    $('#ch-promo-zero-sold-prmt-status').text('Saved.');
                }
                if (!opts.fromAutoApply && typeof chPromoScheduleDilPrmtAutoApply === 'function') {
                    chPromoScheduleDilPrmtAutoApply({ force: true });
                }
                return res;
            });
        }

        function cascadeChPromoDilSgroiFromFirst() {
            const $rows = $('#ch-promo-dil-sgroi-tbody tr');
            if (!$rows.length) return;
            const firstVal = parseFloat($rows.eq(0).find('.ch-promo-dil-sgroi-input').val());
            if (!isFinite(firstVal)) return;
            $rows.each(function(i) {
                const sgroi = firstVal - i;
                const $inp = $(this).find('.ch-promo-dil-sgroi-input');
                if (i > 0) $inp.val(sgroi);
                const key = String($(this).attr('data-key') || '');
                const rule = chPromoDilSgroiRules.find(function(r) { return r.key === key; });
                if (rule) rule.sgroi = sgroi;
            });
        }
        function chPromoOnDilSgroiNumberChanged(inputEl) {
            const first = $('#ch-promo-dil-sgroi-tbody .ch-promo-dil-sgroi-input').get(0);
            if (inputEl === first) {
                cascadeChPromoDilSgroiFromFirst();
            } else {
                readChPromoDilSgroiRulesFromModal();
            }
            if (typeof table !== 'undefined' && table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
            if (typeof chPromoScheduleDilSgroiAutoApply === 'function') {
                chPromoScheduleDilSgroiAutoApply({ force: true, saveRules: true });
            }
        }
        function renderChPromoDilSgroiModalTable() {
            const $tb = $('#ch-promo-dil-sgroi-tbody');
            if (!$tb.length) return;
            $tb.empty();
            chPromoDilSgroiRules.forEach(function(r, idx) {
                const sgroi = isFinite(Number(r.sgroi)) ? Number(r.sgroi) : 0;
                const first = idx === 0;
                $tb.append(
                    '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                    + '<td>' + String(r.label || r.key) + '</td>'
                    + '<td class="text-end">'
                    + '<input type="number" class="form-control form-control-sm ch-promo-dil-sgroi-input" '
                    + 'step="0.1" value="' + sgroi + '" data-idx="' + idx + '"'
                    + (first ? ' title="Changing this sets following slabs to −1 each"' : '')
                    + '>'
                    + '</td></tr>'
                );
            });
        }
        function readChPromoDilSgroiRulesFromModal() {
            $('#ch-promo-dil-sgroi-tbody tr').each(function() {
                const key = String($(this).attr('data-key') || '');
                const val = parseFloat($(this).find('.ch-promo-dil-sgroi-input').val());
                const rule = chPromoDilSgroiRules.find(function(r) { return r.key === key; });
                if (!rule) return;
                rule.sgroi = isFinite(val) ? val : 0;
            });
            return chPromoDilSgroiRules.map(function(r) {
                return { key: r.key, label: r.label, sgroi: Number(r.sgroi) || 0 };
            });
        }
        async function loadChPromoDilSgroiRules() {
            if (!chPromoDilSgroiEnabled() || !$('#ch-promo-dil-sgroi-tbody').length) return;
            $('#ch-promo-dil-sgroi-status').text('Loading…');
            try {
                const res = await $.ajax({
                    url: CH_PROMO_RULES_BASE + '/dil-sgroi',
                    method: 'GET',
                    dataType: 'json',
                });
                if (res && Array.isArray(res.rules) && res.rules.length) {
                    chPromoDilSgroiRules = res.rules.map(function(r) { return Object.assign({}, r); });
                }
                renderChPromoDilSgroiModalTable();
                $('#ch-promo-dil-sgroi-status').text(res && res.is_default
                    ? 'Using first-time defaults (70, then −1 each Dil slab). Save Rule stores slabs. S PRC auto-applies when Dil slab changes.'
                    : 'Loaded Dil vs Target SGROI rules for this page.');
                if (typeof table !== 'undefined' && table) {
                    try { table.redraw(true); } catch (e) { /* ignore */ }
                }
                if (typeof chPromoScheduleDilSgroiAutoApply === 'function') {
                    chPromoScheduleDilSgroiAutoApply();
                }
                if (typeof updateSummary === 'function') updateSummary();
            } catch (e) {
                renderChPromoDilSgroiModalTable();
                $('#ch-promo-dil-sgroi-status').text('Could not load saved rules — showing defaults.');
                if (typeof chPromoScheduleDilSgroiAutoApply === 'function') {
                    chPromoScheduleDilSgroiAutoApply();
                }
            }
        }
        function saveChPromoDilSgroiRules(opts) {
            opts = opts || {};
            const rules = readChPromoDilSgroiRulesFromModal();
            return $.ajax({
                url: CH_PROMO_RULES_BASE + '/dil-sgroi',
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': chPromoCsrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                contentType: 'application/json',
                data: JSON.stringify({ rules: rules, _token: chPromoCsrf() }),
            }).then(function(res) {
                if (res && Array.isArray(res.rules)) {
                    chPromoDilSgroiRules = res.rules.map(function(r) { return Object.assign({}, r); });
                    if (!opts.silent) renderChPromoDilSgroiModalTable();
                }
                if (!opts.silent) $('#ch-promo-dil-sgroi-status').text('Saved.');
                if (!opts.fromAutoApply && typeof chPromoScheduleDilSgroiAutoApply === 'function') {
                    chPromoScheduleDilSgroiAutoApply({ force: true });
                }
                return res;
            });
        }
        async function saveChPromoDilSgroiRulesOnly() {
            const $btn = $('#ch-promo-dil-sgroi-apply-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving…');
            try {
                await saveChPromoDilSgroiRules();
                chPromoToast('success', 'Dil vs Target SGROI rules saved');
            } catch (xhr) {
                chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            } finally {
                $btn.prop('disabled', false).html(html);
            }
        }

        let chPromoDilSgroiLastSlab = {};
        let chPromoDilSgroiAutoTimer = null;
        let chPromoDilSgroiAutoBusy = false;
        let chPromoDilSgroiAutoPending = null;
        let chPromoDilSgroiAutoSaveTimer = null;
        function chPromoDilSgroiSlabStoreKey() {
            return 'chPromoDilSgroiSlab:' + CHANNEL_PROMO_CHANNEL;
        }
        function chPromoLoadDilSgroiLastSlabs() {
            try {
                const raw = localStorage.getItem(chPromoDilSgroiSlabStoreKey());
                const obj = raw ? JSON.parse(raw) : {};
                chPromoDilSgroiLastSlab = (obj && typeof obj === 'object') ? obj : {};
            } catch (e) {
                chPromoDilSgroiLastSlab = {};
            }
        }
        function chPromoSaveDilSgroiLastSlabs() {
            try {
                localStorage.setItem(chPromoDilSgroiSlabStoreKey(), JSON.stringify(chPromoDilSgroiLastSlab));
            } catch (e) { /* ignore quota */ }
        }
        function chPromoStampDilSgroiLastSlabs(items) {
            (items || []).forEach(function(item) {
                const d = (item && (item.d || (item.row && item.row.getData()))) || {};
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku) return;
                chPromoDilSgroiLastSlab[sku] = chPromoDilSlabKey(chPromoDil(d));
            });
            chPromoSaveDilSgroiLastSlabs();
        }
        function chPromoDilSgroiEligible(d) {
            return chPromoDilSgroiForRow(d) != null;
        }
        function chPromoCollectDilSgroiAutoTargets(forceAll) {
            const seen = new Set();
            const out = [];
            function consider(row, d) {
                if (!chPromoDilSgroiEligible(d)) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku || seen.has(sku)) return;
                seen.add(sku);
                const slab = chPromoDilSlabKey(chPromoDil(d));
                const prev = chPromoDilSgroiLastSlab[sku];
                if (!forceAll && prev && prev === slab) return;
                out.push({ row: row, d: d });
            }
            if (typeof table !== 'undefined' && table && typeof chPromoEachTableRow === 'function') {
                chPromoEachTableRow(function(row, d) { consider(row, d); });
            }
            chPromoDilPrmtDatasetRows().forEach(function(d) {
                if (!d) return;
                consider(chPromoDilPrmtRowAdapter(d), d);
            });
            chPromoSaveDilSgroiLastSlabs();
            return out;
        }
        function chPromoScheduleDilSgroiAutoApply(opts) {
            if (window.CH_STD_SERVER_OWNED === true) return;
            opts = opts || {};
            if (!chPromoDilSgroiEnabled()) return;
            if (!Object.keys(chPromoDilSgroiLastSlab).length) chPromoLoadDilSgroiLastSlabs();
            if (opts.saveRules) {
                clearTimeout(chPromoDilSgroiAutoSaveTimer);
                chPromoDilSgroiAutoSaveTimer = setTimeout(function() {
                    Promise.resolve(saveChPromoDilSgroiRules({ silent: true, fromAutoApply: true }))
                        .catch(function() { /* keep applying */ });
                }, 600);
            }
            if (chPromoDilSgroiAutoBusy) {
                chPromoDilSgroiAutoPending = opts;
                return;
            }
            clearTimeout(chPromoDilSgroiAutoTimer);
            chPromoDilSgroiAutoTimer = setTimeout(function() {
                chPromoRunDilSgroiAutoApply(opts);
            }, opts.force ? 300 : 500);
        }
        async function applyChPromoDilSgroiToTargets(targets, label, opts) {
            opts = opts || {};
            const silent = !!opts.silent;
            readChPromoDilSgroiRulesFromModal();
            if (!targets.length) {
                if (!silent) chPromoToast('error', 'No sold rows (AL30 > 0, INV > 0) to apply Dil vs Target SGROI');
                return;
            }
            const jobs = [];
            let filled = 0;
            let skipped = 0;
            const blocked = typeof table !== 'undefined' && table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                for (let i = 0; i < targets.length; i++) {
                    const item = targets[i];
                    const d = item.row.getData();
                    const roi = chPromoDilSgroiForRow(d);
                    const target = (roi != null) ? chPromoSpriceFromTargetRoi(d, roi) : 0;
                    if (!(target > 0)) { skipped++; continue; }
                    const fill = chPromoFinalSpriceToSave(d, target);
                    if (!(fill > 0)) { skipped++; continue; }
                    const prev = chPromoGetSprice(d);
                    const patch = Object.assign(chPromoSpricePatch(fill), {
                        DIL_SGROI_APPLIED: true,
                        DIL_SGROI_TARGET: roi,
                    });
                    item.row.update(patch);
                    filled++;
                    if (!chPromoNearlyEqual(prev, fill)) {
                        jobs.push({ row: item.row, sku: chPromoSku(d), price: fill, sgroi: roi });
                    }
                }
            } finally {
                if (blocked) table.restoreRedraw();
            }
            if (jobs.length) {
                await chPromoMapLimit(jobs, 8, async function(job) {
                    if (!job.sku) return;
                    try {
                        if (chPromoShouldPersistClearThenSprice()) {
                            await chPromoPersistClearThenSprice(job.row, job.price, true, {
                                row: job.row,
                                sku: job.sku,
                            });
                        } else {
                            await saveChannelSpriceAndPromo(job.row, job.price, true, {
                                row: job.row,
                                sku: job.sku,
                            });
                        }
                    } catch (e) { /* keep going */ }
                });
            }
            chPromoStampDilSgroiLastSlabs(targets);
            if (silent) {
                if (filled || jobs.length) {
                    chPromoToast(
                        'success',
                        'Dil vs Target SGROI: Dil slab changed → S PRC updated on '
                            + (jobs.length || filled) + ' SKU(s).'
                    );
                }
                if (typeof table !== 'undefined' && table) {
                    try { table.redraw(true); } catch (e) { /* ignore */ }
                }
                return;
            }
            chPromoToast(
                filled ? 'success' : 'error',
                'Dil vs Target SGROI (' + label + '): S PRC from Target SGROI → ' + filled + ' SKU(s)'
                    + (skipped ? ('; skipped ' + skipped) : '') + '.'
            );
            if (typeof table !== 'undefined' && table) {
                try { table.redraw(true); } catch (e) { /* ignore */ }
            }
        }
        async function chPromoRunDilSgroiAutoApply(opts) {
            opts = opts || {};
            if (!chPromoDilSgroiEnabled()) return;
            if (chPromoDilSgroiAutoBusy) {
                chPromoDilSgroiAutoPending = opts;
                return;
            }
            if ((typeof table === 'undefined' || !table) && !chPromoDilPrmtDatasetRows().length) return;
            const targets = chPromoCollectDilSgroiAutoTargets(!!opts.force);
            if (!targets.length) {
                if (chPromoDilSgroiAutoPending) {
                    const next = chPromoDilSgroiAutoPending;
                    chPromoDilSgroiAutoPending = null;
                    chPromoScheduleDilSgroiAutoApply(next);
                }
                return;
            }
            chPromoDilSgroiAutoBusy = true;
            try {
                await applyChPromoDilSgroiToTargets(targets, 'dil-change', { silent: true });
            } catch (e) {
                /* next Dil change retries */
            } finally {
                chPromoDilSgroiAutoBusy = false;
                if (chPromoDilSgroiAutoPending) {
                    const next = chPromoDilSgroiAutoPending;
                    chPromoDilSgroiAutoPending = null;
                    chPromoScheduleDilSgroiAutoApply(next);
                }
            }
        }

        function cascadeChPromoCvrCpnFromInput(inputEl) {
            const $inputs = $('#ch-promo-cvr-cpn-tbody .ch-promo-cvr-cpn-input');
            const start = $inputs.index(inputEl);
            if (start < 0) return;
            const startVal = parseFloat($(inputEl).val());
            if (!isFinite(startVal)) return;
            $inputs.each(function(i) {
                if (i < start) return;
                const cpn = Math.max(0, startVal - (i - start));
                $(this).val(cpn);
                const key = String($(this).closest('tr').attr('data-key') || '');
                const rule = chPromoCvrCpnRules.find(function(r) { return r.key === key; });
                if (rule) rule.cpn = cpn;
            });
            if (chPromoUsesLiveCvrCpnSlabs()) chPromoSyncEbayCpnColumnFromSlabs();
            else if (chPromoUsesAmazonCvrDisc()) chPromoSyncCvrDiscColumnFromSlabs();
            if (typeof chPromoScheduleCvrCpnAutoApply === 'function') {
                chPromoScheduleCvrCpnAutoApply({ force: true, saveRules: true });
            }
        }
        function renderChPromoCvrCpnModalTable() {
            const $tb = $('#ch-promo-cvr-cpn-tbody').empty();
            chPromoCvrCpnRules.forEach(function(r, idx) {
                const cpn = isFinite(Number(r.cpn)) ? Number(r.cpn) : 0;
                $tb.append(
                    '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                    + '<td>' + String(r.label || r.key) + '</td>'
                    + '<td class="text-end">'
                    + '<input type="number" class="form-control form-control-sm ch-promo-cvr-cpn-input" '
                    + 'min="0" step="0.1" value="' + cpn + '" data-idx="' + idx + '">'
                    + '</td></tr>'
                );
            });
        }
        function readChPromoCvrCpnRulesFromModal() {
            $('#ch-promo-cvr-cpn-tbody tr').each(function() {
                const key = String($(this).attr('data-key') || '');
                const val = parseFloat($(this).find('.ch-promo-cvr-cpn-input').val());
                const rule = chPromoCvrCpnRules.find(function(r) { return r.key === key; });
                if (!rule) return;
                rule.cpn = (isFinite(val) && val >= 0) ? val : 0;
            });
            return chPromoCvrCpnRules.map(function(r) {
                return { key: r.key, label: r.label, cpn: Number(r.cpn) || 0 };
            });
        }
        async function loadChPromoCvrCpnRules() {
            $('#ch-promo-cvr-cpn-status').text('Loading…');
            try {
                const res = await $.ajax({
                    url: CH_PROMO_RULES_BASE + '/cvr-cpn',
                    method: 'GET',
                    dataType: 'json',
                });
                if (res && Array.isArray(res.rules) && res.rules.length) {
                    chPromoCvrCpnRules = res.rules.map(function(r) {
                        const cpn = r.cpn != null ? r.cpn : r.disc;
                        return Object.assign({}, r, { cpn: Number(cpn) || 0 });
                    });
                    if (CH_PEF_CVR_CPN_SKIP_ZERO) {
                        chPromoCvrCpnRules = chPromoCvrCpnRules.filter(function(r) { return r.key !== 'eq-0'; });
                    }
                }
                renderChPromoCvrCpnModalTable();
                $('#ch-promo-cvr-cpn-status').text(res && res.is_default
                    ? (chPromoUsesAmazonCvrDisc()
                        ? 'Using Amazon CVR Disc defaults (0.01–1% → 9 … > 7% → 0, no 0% slab). Apply to save.'
                        : 'Using first-time defaults (0.01–1% → 9 … > 7% → 0, no 0% slab). Save Rule to store. CPN% auto-applies when CVR slab changes.')
                    : (chPromoUsesAmazonCvrDisc()
                        ? 'Loaded saved CVR Disc rules (same slabs as /amazon-tabulator-view).'
                        : 'Loaded saved CVR vs CPN rules for ' + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL) + '.'));
                if (chPromoUsesAmazonCvrDisc()) chPromoSyncCvrDiscColumnFromSlabs();
                else if (chPromoUsesLiveCvrCpnSlabs()) chPromoSyncEbayCpnColumnFromSlabs();
                if (typeof chPromoScheduleCvrCpnAutoApply === 'function'
                    && typeof chPromoUsesAmazonStyleRuleApply === 'function'
                    && !chPromoUsesAmazonStyleRuleApply()) {
                    chPromoScheduleCvrCpnAutoApply();
                }
                if (typeof chPromoMarkEbaySpriceRuleReady === 'function') {
                    chPromoMarkEbaySpriceRuleReady('cvr');
                }
                if (typeof updateSummary === 'function') updateSummary();
            } catch (e) {
                renderChPromoCvrCpnModalTable();
                $('#ch-promo-cvr-cpn-status').text('Could not load saved rules — showing defaults.');
                if (typeof chPromoMarkEbaySpriceRuleReady === 'function') {
                    chPromoMarkEbaySpriceRuleReady('cvr');
                }
            }
        }
        function saveChPromoCvrCpnRules(opts) {
            opts = opts || {};
            const rules = readChPromoCvrCpnRulesFromModal();
            return $.ajax({
                url: CH_PROMO_RULES_BASE + '/cvr-cpn',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: { rules: rules, _token: chPromoCsrf() },
            }).then(function(res) {
                if (res && Array.isArray(res.rules)) {
                    chPromoCvrCpnRules = res.rules.map(function(r) {
                        const cpn = r.cpn != null ? r.cpn : r.disc;
                        return Object.assign({}, r, { cpn: Number(cpn) || 0 });
                    });
                    if (CH_PEF_CVR_CPN_SKIP_ZERO) {
                        chPromoCvrCpnRules = chPromoCvrCpnRules.filter(function(r) { return r.key !== 'eq-0'; });
                    }
                    if (!opts.silent) renderChPromoCvrCpnModalTable();
                }
                if (!opts.silent) $('#ch-promo-cvr-cpn-status').text('Saved.');
                if (chPromoUsesAmazonCvrDisc()) chPromoSyncCvrDiscColumnFromSlabs();
                else if (chPromoUsesLiveCvrCpnSlabs()) chPromoSyncEbayCpnColumnFromSlabs();
                if (!opts.fromAutoApply && typeof chPromoScheduleCvrCpnAutoApply === 'function') {
                    chPromoScheduleCvrCpnAutoApply({ force: true });
                }
                return res;
            });
        }

        function chPromoIsGtSoldRow(d) {
            return !!CHANNEL_PROMO_SHOW_GT_SOLD_RULES && chPromoReverbSoldQty(d) > 0;
        }
        function chPromoGtSoldRuleForRow(d) {
            if (!chPromoIsGtSoldRow(d) || chPromoInv(d) === 0) return null;
            const key = 'gt-sold-' + chPromoDilColorBand(chPromoDil(d));
            return chPromoGtSoldPrcRules.find(function(r) { return r.key === key; }) || null;
        }
        function chPromoGtSoldIsAmazonRule(rule) {
            return !!(rule && String(rule.key || '') === 'gt-sold-red');
        }
        function chPromoGtSoldSpriceFromStd(d, rule) {
            if (!rule) return null;
            if (chPromoGtSoldIsAmazonRule(rule)) {
                const amazon = chPromoAmazonPrice(d);
                return amazon > 0 ? chPromoRound2(amazon) : null;
            }
            const std = chPromoStdBase(d);
            if (!(std > 0)) return null;
            const pct = Math.max(0, Number(rule.pct) || 0);
            const dir = String(rule.dir || 'increase') === 'decrease' ? 'decrease' : 'increase';
            let price = dir === 'decrease'
                ? chPromoRound2(std * (1 - (pct / 100)))
                : chPromoRound2(std * (1 + (pct / 100)));
            if (!(price >= 0.01)) price = 0.01;
            return price;
        }
        function chPromoGtSoldMetricsPatch(sprice, d) {
            const lp = Number(d && (d.LP_productmaster != null ? d.LP_productmaster : d.lp)) || 0;
            const ship = Number(d && (d.Ship_productmaster != null ? d.Ship_productmaster : d.ship)) || 0;
            const margin = 0.80;
            const sgpft = sprice > 0 ? chPromoRound2(((sprice * margin - ship - lp) / sprice) * 100) : 0;
            const sroi = lp > 0 ? chPromoRound2(((sprice * margin - lp - ship) / lp) * 100) : 0;
            return { SGPFT: sgpft, SPFT: sgpft, SROI: sroi };
        }
        function chPromoRedrawGtSoldColumn() {
            if (typeof table === 'undefined' || !table) return;
            try { table.redraw(true); } catch (e) { /* ignore */ }
        }
        function renderChPromoGtSoldPrcModalTable() {
            const $tb = $('#ch-promo-gt-sold-prc-tbody').empty();
            if (!$tb.length) return;
            const colors = {
                'gt-sold-red': '#a00211',
                'gt-sold-green': '#28a745',
                'gt-sold-pink': '#e83e8c',
            };
            chPromoGtSoldPrcRules.forEach(function(r, idx) {
                const pct = isFinite(Number(r.pct)) ? Number(r.pct) : 0;
                const dir = String(r.dir || 'increase') === 'decrease' ? 'decrease' : 'increase';
                const hex = colors[r.key] || '#212529';
                const isAmz = chPromoGtSoldIsAmazonRule(r);
                const sign = dir === 'decrease' ? '−' : '+';
                if (isAmz) {
                    $tb.append(
                        '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '" data-amazon="1">'
                        + '<td><span style="color:' + hex + ';font-weight:600;">' + String(r.label || r.key) + '</span></td>'
                        + '<td><span class="small fw-semibold">Amazon Price</span></td>'
                        + '<td class="text-end text-muted">—</td>'
                        + '<td class="text-end ch-promo-gt-sold-rule-preview" style="font-weight:600;color:' + hex + ';">A Price</td></tr>'
                    );
                    return;
                }
                $tb.append(
                    '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                    + '<td><span style="color:' + hex + ';font-weight:600;">' + String(r.label || r.key) + '</span></td>'
                    + '<td><select class="form-select form-select-sm ch-promo-gt-sold-dir-select" data-idx="' + idx + '">'
                    + '<option value="increase"' + (dir === 'increase' ? ' selected' : '') + '>Increase</option>'
                    + '<option value="decrease"' + (dir === 'decrease' ? ' selected' : '') + '>Decrease</option>'
                    + '</select></td>'
                    + '<td class="text-end">'
                    + '<input type="number" class="form-control form-control-sm ch-promo-gt-sold-pct-input" '
                    + 'min="0" step="0.1" value="' + pct + '" data-idx="' + idx + '">'
                    + '</td>'
                    + '<td class="text-end ch-promo-gt-sold-rule-preview" style="font-weight:600;color:' + hex + ';">'
                    + sign + pct + '%</td></tr>'
                );
            });
        }
        function chPromoRefreshGtSoldRulePreviews() {
            $('#ch-promo-gt-sold-prc-tbody tr').each(function() {
                if ($(this).attr('data-amazon') === '1') {
                    $(this).find('.ch-promo-gt-sold-rule-preview').text('A Price');
                    return;
                }
                const dir = String($(this).find('.ch-promo-gt-sold-dir-select').val() || 'increase');
                const pct = parseFloat($(this).find('.ch-promo-gt-sold-pct-input').val());
                const n = (isFinite(pct) && pct >= 0) ? pct : 0;
                const sign = dir === 'decrease' ? '−' : '+';
                $(this).find('.ch-promo-gt-sold-rule-preview').text(sign + n + '%');
            });
        }
        function readChPromoGtSoldPrcRulesFromModal() {
            $('#ch-promo-gt-sold-prc-tbody tr').each(function() {
                const key = String($(this).attr('data-key') || '');
                const rule = chPromoGtSoldPrcRules.find(function(r) { return r.key === key; });
                if (!rule) return;
                if ($(this).attr('data-amazon') === '1' || chPromoGtSoldIsAmazonRule(rule)) {
                    rule.pct = 0;
                    rule.dir = 'increase';
                    return;
                }
                const pct = parseFloat($(this).find('.ch-promo-gt-sold-pct-input').val());
                const dir = String($(this).find('.ch-promo-gt-sold-dir-select').val() || 'increase');
                rule.pct = (isFinite(pct) && pct >= 0) ? pct : 0;
                rule.dir = dir === 'decrease' ? 'decrease' : 'increase';
            });
            return chPromoGtSoldPrcRules.map(function(r) {
                return {
                    key: r.key,
                    label: r.label,
                    pct: Number(r.pct) || 0,
                    dir: r.dir === 'decrease' ? 'decrease' : 'increase',
                };
            });
        }
        async function loadChPromoGtSoldPrcRules() {
            $('#ch-promo-gt-sold-prc-status').text('Loading…');
            try {
                const res = await $.ajax({
                    url: CH_PROMO_RULES_BASE + '/gt-sold-prc',
                    method: 'GET',
                    dataType: 'json',
                });
                if (res && Array.isArray(res.rules) && res.rules.length) {
                    chPromoGtSoldPrcRules = res.rules.map(function(r) {
                        return {
                            key: r.key,
                            label: r.label,
                            pct: Number(r.pct) || 0,
                            dir: String(r.dir || 'increase') === 'decrease' ? 'decrease' : 'increase',
                        };
                    });
                }
                renderChPromoGtSoldPrcModalTable();
                $('#ch-promo-gt-sold-prc-status').text(res && res.is_default
                    ? 'Using first-time defaults (0%). Set % and Increase/Decrease, then Save Rule or Apply.'
                    : 'Loaded saved >0 Sold Dil color rules.');
                chPromoRedrawGtSoldColumn();
            } catch (e) {
                renderChPromoGtSoldPrcModalTable();
                $('#ch-promo-gt-sold-prc-status').text('Could not load saved rules — showing defaults.');
            }
        }
        function saveChPromoGtSoldPrcRules() {
            const rules = readChPromoGtSoldPrcRulesFromModal();
            return $.ajax({
                url: CH_PROMO_RULES_BASE + '/gt-sold-prc',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: { rules: rules, _token: chPromoCsrf() },
            }).then(function(res) {
                if (res && Array.isArray(res.rules)) {
                    chPromoGtSoldPrcRules = res.rules.map(function(r) {
                        return {
                            key: r.key,
                            label: r.label,
                            pct: Number(r.pct) || 0,
                            dir: String(r.dir || 'increase') === 'decrease' ? 'decrease' : 'increase',
                        };
                    });
                    renderChPromoGtSoldPrcModalTable();
                }
                $('#ch-promo-gt-sold-prc-status').text('Saved.');
                chPromoRedrawGtSoldColumn();
                return res;
            });
        }
        function saveChannelSpriceBatch(updates, extra) {
            extra = extra || {};
            const url = chPromoCfg.saveSpriceBatchUrl;
            if (!url || !updates.length) return Promise.resolve(null);
            const data = { updates: updates, _token: chPromoCsrf() };
            const queueEnabled = chPromoEbayStdMinusPrmtCpnEnabled()
                && typeof enqueueChannelPushSprice === 'function';
            if (queueEnabled || extra.skip_push) data.skip_push = 1;
            return $.ajax({
                url: url,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: data,
            }).done(function() {
                const shouldQueue = extra.queue_push === true
                    || (extra.queue_push !== false
                        && typeof chPromoPageReloadPushAllowed === 'function'
                        && chPromoPageReloadPushAllowed());
                if (!shouldQueue) return;
                updates.forEach(function(u) {
                    if (!u || !u.sku) return;
                    if (chPromoIsTemuPromoChannel() && typeof enqueueTemuListingPushAfterSave === 'function') {
                        enqueueTemuListingPushAfterSave(u.sku, u.sprice, null);
                    } else if (typeof enqueueChannelPushSpriceAfterSave === 'function') {
                        enqueueChannelPushSpriceAfterSave(u.sku, u.sprice, null);
                    }
                });
            });
        }
        function collectChPromoGtSoldTargets() {
            let targets = collectChPromoSelectedRows();
            let label = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                label = 'all visible';
            }
            const soldLabel = chPromoSoldFieldLabel();
            targets = targets.filter(function(item) {
                const d = (item.row && item.row.getData()) || item.d || {};
                return chPromoIsChildRow(d) && chPromoReverbSoldQty(d) > 0;
            });
            return { targets: targets, label: label, soldLabel: soldLabel };
        }
        async function applyChPromoGtSoldPrcToTargets(targets, label, opts) {
            opts = opts || {};
            readChPromoGtSoldPrcRulesFromModal();
            if (!targets.length) {
                chPromoToast('error', 'No >0 Sold rows to apply');
                return [];
            }
            const jobs = [];
            let skipped = 0;
            let filled = 0;
            const blocked = typeof table !== 'undefined' && table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                for (let i = 0; i < targets.length; i++) {
                    const item = targets[i];
                    const d = item.row.getData() || {};
                    if (!chPromoIsChildRow(d)) { skipped++; continue; }
                    if (chPromoInv(d) === 0) { skipped++; continue; }
                    const rule = chPromoGtSoldRuleForRow(d);
                    const useAmz = chPromoGtSoldIsAmazonRule(rule);
                    const newPrice = chPromoFloorShopifySpriceToAmz(d, chPromoGtSoldSpriceFromStd(d, rule));
                    const sku = chPromoSku(d);
                    if (!(newPrice > 0) || !sku) { skipped++; continue; }
                    const pct = useAmz ? 0 : (rule ? (Number(rule.pct) || 0) : 0);
                    const dir = useAmz ? 'amazon' : (rule && rule.dir === 'decrease' ? 'decrease' : 'increase');
                    const patch = Object.assign(
                        chPromoSpricePatch(newPrice),
                        chPromoGtSoldMetricsPatch(newPrice, d),
                        {
                            gt_sold_pct: pct,
                            gt_sold_dir: dir,
                            SPRICE_STATUS: 'applied',
                        }
                    );
                    item.row.update(patch);
                    filled++;
                    jobs.push({ row: item.row, sku: sku, price: newPrice, pct: pct, dir: dir });
                }
            } finally {
                if (blocked) table.restoreRedraw();
            }
            if (!jobs.length) {
                chPromoToast('error', '>0 Sold Rule (' + label + '): no rows with Std Prc / Amazon Price and INV > 0');
                return [];
            }
            const updates = jobs.map(function(j) { return { sku: j.sku, sprice: j.price }; });
            try {
                if (chPromoCfg.saveSpriceBatchUrl) {
                    await saveChannelSpriceBatch(updates, {
                        skip_push: true,
                        queue_push: typeof chPromoPageReloadPushAllowed === 'function' && chPromoPageReloadPushAllowed(),
                    });
                } else {
                    await chPromoMapLimit(jobs, 8, async function(job) {
                        await Promise.resolve(saveChannelSprice(job.sku, job.price, true, {
                            skip_push: true,
                            queue_push: typeof chPromoPageReloadPushAllowed === 'function' && chPromoPageReloadPushAllowed(),
                            row: job.row,
                        }));
                    });
                }
            } catch (e) {
                chPromoToast('error', 'Failed to save S PRC');
                return jobs;
            }
            if (!opts.silentToast) {
                chPromoToast(
                    'success',
                    '>0 Sold Rule (' + label + '): Red Dil → Amazon Price; Green/Pink → Std ± % → '
                    + filled + ' row(s)'
                    + (skipped ? ('; skipped ' + skipped) : '') + '.'
                );
            }
            return jobs;
        }
        async function pushChPromoGtSoldPrices(jobs) {
            if (!jobs.length) {
                chPromoToast('error', 'No prices to push');
                return;
            }
            if (!chPromoCfg.pushPriceUrl) {
                chPromoToast('error', 'Push not configured');
                return;
            }
            chPromoPushPrcCancel = false;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            const total = jobs.length;
            let ok = 0;
            let fail = 0;
            const okSkus = [];
            setChPromoPushPrcProgress({
                active: true, done: 0, total: total, ok: 0, fail: 0,
                cancelable: true, title: 'Pushing',
                msg: 'Starting…',
            });
            for (let i = 0; i < jobs.length; i++) {
                if (chPromoPushPrcCancel) break;
                const job = jobs[i];
                setChPromoPushPrcProgress({
                    active: true, done: i, total: total, ok: ok, fail: fail,
                    pct: Math.round((i / total) * 100),
                    cancelable: true, title: 'Pushing',
                    msg: job.sku + ' → $' + Number(job.price).toFixed(2),
                });
                try {
                    const res = await pushChannelPriceAjax(job.sku, job.price);
                    const pushed = !!(res && (res.success || (res.shopify_push && res.shopify_push.ok)));
                    if (pushed) {
                        ok++;
                        okSkus.push(job.sku);
                        if (typeof window.shopifyB2cApplyLivePriceToRow === 'function'
                            && CHANNEL_PROMO_CHANNEL === 'shopify_b2c') {
                            window.shopifyB2cApplyLivePriceToRow(job.row, job.price, { SPRICE_STATUS: 'pushed' });
                        } else {
                            const pushed = Number(job.price);
                            const patch = {
                                SPRICE_STATUS: 'pushed',
                                SPRICE_PUSHED_VALUE: pushed,
                            };
                            if (CHANNEL_PROMO_CHANNEL === 'aliexpress' && pushed > 0) {
                                patch.price = pushed;
                                patch.sprice = pushed;
                            }
                            if (CHANNEL_PROMO_CHANNEL === 'alibaba' && pushed > 0) {
                                patch.price = pushed;
                                patch.sku_price = pushed;
                            }
                            if (CHANNEL_PROMO_CHANNEL === 'shein' && pushed > 0) {
                                patch.special_offer = pushed;
                                patch.calc_price = pushed;
                                patch.sprice = pushed;
                                patch.is_missing_shein = false;
                                patch.missing = '';
                            }
                            if (typeof window.aeApplyPushPatchToSku === 'function' && CHANNEL_PROMO_CHANNEL === 'aliexpress') {
                                window.aeApplyPushPatchToSku(job.sku, patch);
                            } else {
                                job.row.update(patch);
                                try { if (job.row.reformat) job.row.reformat(); } catch (e) { /* ignore */ }
                            }
                        }
                    } else {
                        fail++;
                        job.row.update({ SPRICE_STATUS: 'error' });
                    }
                } catch (e) {
                    fail++;
                    job.row.update({ SPRICE_STATUS: 'error' });
                }
            }
            setChPromoPushPrcProgress({
                active: false, done: total, total: total, ok: ok, fail: fail, pct: 100,
                title: fail && !ok ? 'Push failed' : 'Pushed',
                msg: ok + ' ok' + (fail ? (' · ' + fail + ' failed') : '')
                    + (chPromoPushPrcCancel ? ' (cancelled)' : ''),
            });
            chPromoToast(
                fail && !ok ? 'error' : 'success',
                '>0 Sold Push: ' + ok + ' ok' + (fail ? (', ' + fail + ' failed') : '')
            );
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                && okSkus.length
                && typeof window.shopifyB2cPullAfterPush === 'function') {
                window.shopifyB2cPullAfterPush(okSkus);
            }
        }
        async function saveAndApplyChPromoGtSoldPrc(opts) {
            opts = opts || {};
            const collected = collectChPromoGtSoldTargets();
            let targets = collected.targets;
            let label = collected.label;
            if (!targets.length) {
                chPromoToast('error', 'No >0 Sold rows (' + collected.soldLabel + ' > 0) to apply');
                return;
            }
            if (label === 'all visible' && !opts.push) {
                if (!confirm('No rows selected — save rules and apply Std ± % to ' + targets.length + ' visible >0 Sold row(s)?')) {
                    return;
                }
            }
            if (opts.push) {
                if (!confirm(
                    'Apply Std ± % and push price to ' + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL)
                    + ' for ' + targets.length + ' ' + label + ' >0 Sold SKU(s)?'
                )) return;
            }
            const $btn = $(opts.push ? '#ch-promo-gt-sold-prc-push-btn' : '#ch-promo-gt-sold-prc-apply-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> ' + (opts.push ? 'Pushing…' : 'Applying…'));
            try {
                await saveChPromoGtSoldPrcRules();
                const jobs = await applyChPromoGtSoldPrcToTargets(targets, label, { silentToast: !!opts.push });
                if (opts.push && jobs.length) {
                    await pushChPromoGtSoldPrices(jobs);
                }
            } catch (xhr) {
                chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            } finally {
                $btn.prop('disabled', false).html(html);
            }
        }

        async function saveAndApplyChPromoDilPrmt() {
            const $btn = $('#ch-promo-dil-prmt-apply-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying…');
            try {
                await saveChPromoDilPrmtRules();
            } catch (xhr) {
                $btn.prop('disabled', false).html(html);
                chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
                return;
            }

            let targets = collectChPromoSelectedRows();
            let label = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                label = 'all visible';
            }
            if (chPromoDilPrmtSaleGated()) {
                targets = targets.filter(function(t) {
                    const d = (t.d || (t.row && t.row.getData())) || {};
                    return chPromoHasSaleQty(d);
                });
            }
            if (!targets.length) {
                $btn.prop('disabled', false).html(html);
                chPromoToast(
                    'success',
                    chPromoDilPrmtSaleGated()
                        ? ('Rules saved. No rows with ' + chPromoSaleGateLabel() + ' to apply.')
                        : 'Rules saved. No SKUs to apply.'
                );
                chPromoSyncEbayPrmtColumnFromSlabs();
                return;
            }
            if (label === 'all visible') {
                if (!confirm(
                    'No rows selected — apply Dil→PRMT % to '
                    + targets.length + ' visible SKU(s)'
                    + (chPromoDilPrmtSaleGated() ? (' with ' + chPromoSaleGateLabel()) : '')
                    + '?'
                )) {
                    $btn.prop('disabled', false).html(html);
                    return;
                }
            }
            try {
                await applyChPromoDilPrmtToTargets(targets, label);
                // eBay: push every applied SKU's PRMT% as a markdown sale (not only the ones whose % changed).
                await chPromoPushAllPrmtAfterApply(targets);
            } catch (xhr) {
                chPromoToast('error', 'Apply failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            } finally {
                $btn.prop('disabled', false).html(html);
            }
        }

        /**
         * After Save & Apply on eBay 1/2/3: queue Push PRMT% for EVERY applied SKU.
         * eBay only accepts 5–80%, so 1–4% rows are counted and skipped; 0% only removes SKUs that are on a sale.
         */
        async function chPromoPushAllPrmtAfterApply(targets) {
            if (!chPromoPushPrmtQueueEnabled) return;
            // eBay allows ONE markdown sale per listing, and variation listings (eBay 2/3) hold many child SKUs.
            // So push once per listing (item id, else parent name), using a seed child that has the item id.
            const groups = {};
            const order = [];
            (targets || []).forEach(function(t) {
                const row = t && t.row;
                if (!row || typeof row.getData !== 'function' || typeof row.update !== 'function') return;
                const d = row.getData() || {};
                if (!chPromoIsChildRow(d)) return;
                const sku = chPromoSku(d);
                if (!sku || !chPromoSkuKey(sku)) return;
                const itemId = String(d.eBay_item_id || d.item_id || d.ebay_item_id || '').trim();
                const parent = chPromoParentName(d).toUpperCase();
                const gk = itemId ? ('i:' + itemId) : (parent ? ('p:' + parent) : ('s:' + chPromoSkuKey(sku)));
                if (!groups[gk]) { groups[gk] = []; order.push(gk); }
                groups[gk].push({ row: row, d: d });
            });
            const rows = [];
            let belowMin = 0;
            order.forEach(function(gk) {
                const kids = groups[gk];
                const seed = kids.find(function(t) {
                    return String(t.d.eBay_item_id || t.d.item_id || t.d.ebay_item_id || '').trim();
                }) || kids[0];
                // Listing PRMT% = highest % among its children (they normally all match: listing-level Dil).
                let prmt = 0;
                kids.forEach(function(t) { prmt = Math.max(prmt, chPromoPrmtInt(t.d)); });
                if (prmt > 0 && (prmt < 5 || prmt > 80)) { belowMin++; return; }
                if (prmt === 0) {
                    const onSale = kids.some(function(t) {
                        return chPromoLastSalePct(t.d) >= 5 || String(t.d.PUSH_SALE_STATUS || '') === 'error';
                    });
                    if (!onSale) return;
                }
                rows.push({ row: seed.row, d: seed.d, prmt: prmt });
            });
            if (belowMin) {
                chPromoToast('info', belowMin + ' listing(s) have PRMT% 1–4 (eBay needs 5–80) — not pushed');
            }
            if (!rows.length) return;
            await queueChannelPushPrmtRows(rows);
        }

        async function saveChPromoDilPrmtRulesOnly() {
            const $btn = $('#ch-promo-dil-prmt-apply-btn');
            const html = $btn.length ? $btn.html() : '';
            if ($btn.length) $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving…');
            try {
                await saveChPromoDilPrmtRules();
                chPromoToast('success', 'Dil vs PRMT rules saved');
            } catch (xhr) {
                chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            } finally {
                if ($btn.length) $btn.prop('disabled', false).html(html || '<i class="fas fa-save me-1"></i>Save Rule');
            }
        }

        async function saveChPromoCvrCpnRulesOnly() {
            const $btn = $('#ch-promo-cvr-cpn-save-btn');
            const html = $btn.length ? $btn.html() : '';
            if ($btn.length) $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Saving…');
            try {
                await saveChPromoCvrCpnRules();
                chPromoToast('success', 'CVR vs CPN rules saved');
            } catch (xhr) {
                chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            } finally {
                if ($btn.length) $btn.prop('disabled', false).html(html || '<i class="fas fa-save me-1"></i>Save Rule');
            }
        }
        async function saveAndApplyChPromoCvrCpn() {
            const $btn = $('#ch-promo-cvr-cpn-apply-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying…');
            try {
                await saveChPromoCvrCpnRules();
            } catch (xhr) {
                $btn.prop('disabled', false).html(html);
                chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
                return;
            }

            let targets = collectChPromoSelectedRows();
            let label = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                label = 'all visible';
            }
            if (chPromoSaleGatedApply() && !chPromoUsesAmazonCvrDisc()) {
                targets = targets.filter(function(t) {
                    const d = (t.d || (t.row && t.row.getData())) || {};
                    return chPromoHasSaleQty(d);
                });
            }
            if (chPromoUsesAmazonCvrDisc()) {
                chPromoSyncCvrDiscColumnFromSlabs();
                $('#ch-promo-cvr-cpn-status').text('Saved. CVR Disc. column updated.');
                chPromoToast('success', 'CVR Disc rules saved');
                if (typeof table !== 'undefined' && table) {
                    try { table.getColumn('cpn_pct') && table.redraw(true); } catch (e) { /* ignore */ }
                }
                const modalEl = document.getElementById('chPromoCvrVsCpnModal');
                if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                $btn.prop('disabled', false).html(html);
                return;
            }
            if (!targets.length) {
                $btn.prop('disabled', false).html(html);
                chPromoToast(
                    'success',
                    (chPromoSaleGatedApply())
                        ? ('Rules saved. No rows with ' + chPromoSaleGateLabel() + ' to apply.')
                        : 'Rules saved. No SKUs to apply.'
                );
                return;
            }
            if (label === 'all visible') {
                if (!confirm(
                    'No rows selected — apply CVR→CPN % to '
                    + targets.length + ' visible row(s)'
                    + ((chPromoSaleGatedApply())
                        ? (' with ' + chPromoSaleGateLabel()) : '')
                    + '?'
                )) {
                    $btn.prop('disabled', false).html(html);
                    return;
                }
            }
            try {
                await applyChPromoCvrCpnToTargets(targets, label);
            } catch (xhr) {
                chPromoToast('error', 'Apply failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
            } finally {
                $btn.prop('disabled', false).html(html);
            }
        }

        function renderChPromoZeroSoldDilModalTable() {
            const $tb = $('#ch-promo-zero-sold-dil-tbody').empty();
            chPromoZeroSoldDilRules.forEach(function(r, idx) {
                const groi = isFinite(Number(r.groi)) ? Number(r.groi) : 0;
                let labelHtml = String(r.label || r.key);
                const hex = chPromoDilColorHex(r.key);
                labelHtml = '<span style="color:' + hex + ';font-weight:700;">'
                    + '<i class="fas fa-circle me-1" style="font-size:0.65em;"></i>'
                    + String(r.label || r.key) + '</span>';
                $tb.append(
                    '<tr data-key="' + String(r.key).replace(/"/g, '&quot;') + '">'
                    + '<td>' + labelHtml + '</td>'
                    + '<td class="text-end">'
                    + '<input type="number" class="form-control form-control-sm ch-promo-zero-sold-dil-roi-input" '
                    + 'step="0.1" value="' + groi + '" data-idx="' + idx + '" title="Target GROI% for this Dil color">'
                    + '</td></tr>'
                );
            });
        }
        function readChPromoZeroSoldDilRulesFromModal() {
            $('#ch-promo-zero-sold-dil-tbody tr').each(function() {
                const key = String($(this).attr('data-key') || '');
                const val = parseFloat($(this).find('.ch-promo-zero-sold-dil-roi-input').val());
                const rule = chPromoZeroSoldDilRules.find(function(r) { return r.key === key; });
                if (!rule) return;
                rule.groi = isFinite(val) ? val : 0;
            });
            return chPromoZeroSoldDilRules.map(function(r) {
                return { key: r.key, label: r.label, groi: Number(r.groi) || 0 };
            });
        }
        function chPromoSyncZeroSoldDilHelp() {
            const owner = (chPromoCfg && chPromoCfg.label) ? chPromoCfg.label : 'This page';
            const $ownerLine = $('#ch-promo-zero-sold-dil-owner-line');
            if ($ownerLine.length) {
                $ownerLine.text(chPromoSharesEbay1ZeroSoldRules()
                    ? 'Uses the same 0 Sold table as eBay 1.'
                    : (owner + ' has its own rule table.'));
            }
            $('#ch-promo-zero-sold-dil-gate').text(chPromoZeroSoldGateLabel());
            const $formula = $('#ch-promo-zero-sold-dil-formula');
            if (!$formula.length) return;
            if (chPromoIsTemuPromoChannel()) {
                $formula.text('SGROI = (S R Price × 0.95 − Temu Ship − LP) / LP; Apply back-solves S PRC so SGROI = Target');
            } else if (typeof chPromoZeroSoldUsesTemuMinRoi === 'function' && chPromoZeroSoldUsesTemuMinRoi()) {
                const m = chPromoZeroSoldTakehomeMargin({});
                $formula.text('S PRC = (LP × (1 + target%/100) + Ship) / ' + (m > 0 ? m.toFixed(2) : 'margin'));
            } else if (CHANNEL_PROMO_CHANNEL === 'aliexpress' || CHANNEL_PROMO_CHANNEL === 'shein'
                || chPromoIsEbayChannel()) {
                const m = chPromoTakehomeMargin({});
                $formula.text('S PRC = (LP × (1 + GROI%/100) + Ship) / ' + (m > 0 ? m.toFixed(2) : 'margin')
                    + ' (marketplace_percentages)');
            }
        }
        const CH_ZS_BANDS = [
            { key: 'zero', label: '0 Sold', color: '#e83e8c' },
            { key: 'sold', label: 'Sold', color: '#28a745' },
        ];
        let chPromoZsPieChart = null;
        let chPromoZsHistChart = null;
        let chPromoZsLiveCounts = { zero: 0, sold: 0 };
        function chPromoZsSoldAxisLabel() {
            if (chPromoIsEbayChannel()) return 'E L30';
            if (CHANNEL_PROMO_CHANNEL === 'aliexpress' || CHANNEL_PROMO_CHANNEL === 'shein') return 'AL30';
            return chPromoSoldFieldLabel() || 'L30';
        }
        function chPromoZsHistKey() {
            return 'ch_zero_sold_hist_' + String(CHANNEL_PROMO_CHANNEL || 'channel');
        }
        function chPromoZsWithChart(fn) {
            if (typeof Chart !== 'undefined') { fn(); return; }
            if (typeof loadChartJs === 'function') {
                loadChartJs().then(fn).catch(function() {});
                return;
            }
            const s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js';
            s.onload = fn;
            document.head.appendChild(s);
        }
        function chPromoZsCollectCounts() {
            const counts = { zero: 0, sold: 0 };
            const seen = new Set();
            function consider(d) {
                if (!d || !chPromoIsChildRow(d) || chPromoInv(d) <= 0) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (sku) {
                    if (seen.has(sku)) return;
                    seen.add(sku);
                }
                if (chPromoIsZeroSoldRow(d)) counts.zero++;
                else counts.sold++;
            }
            chPromoEachTableRow(function(row, d) { consider(d); });
            return counts;
        }
        function chPromoZsSnapLocal(counts) {
            try {
                const key = chPromoZsHistKey();
                const today = new Date().toISOString().slice(0, 10);
                let hist = {};
                try { hist = JSON.parse(localStorage.getItem(key) || '{}') || {}; } catch (e) { hist = {}; }
                hist[today] = counts;
                const keys = Object.keys(hist).sort();
                while (keys.length > 90) delete hist[keys.shift()];
                localStorage.setItem(key, JSON.stringify(hist));
            } catch (e) { /* ignore */ }
        }
        function chPromoZsLocalHistory() {
            try {
                const hist = JSON.parse(localStorage.getItem(chPromoZsHistKey()) || '{}') || {};
                return Object.keys(hist).sort().map(function(date) {
                    const row = hist[date] || {};
                    return {
                        date: date,
                        label: date.slice(5),
                        zero: Number(row.zero) || 0,
                        sold: Number(row.sold) || 0,
                    };
                });
            } catch (e) {
                return [];
            }
        }
        function renderChPromoZeroSoldPie() {
            chPromoZsLiveCounts = chPromoZsCollectCounts();
            chPromoZsSnapLocal(chPromoZsLiveCounts);
            const total = chPromoZsLiveCounts.zero + chPromoZsLiveCounts.sold;
            const legend = document.getElementById('ch-promo-zs-pie-legend');
            if (legend) {
                legend.innerHTML = '<div class="ch-zs-pie-row" style="color:#94a3b8;font-size:10px;font-weight:600;">'
                    + '<span class="ch-zs-pie-swatch" style="visibility:hidden;"></span>'
                    + '<span class="ch-zs-pie-name">' + chPromoZsSoldAxisLabel() + '</span>'
                    + '<span class="ch-zs-pie-count">count</span>'
                    + '<span class="ch-zs-pie-pct">of total</span>'
                    + '<span class="ch-zs-hist-dot" style="visibility:hidden;"></span>'
                    + '</div>'
                    + CH_ZS_BANDS.map(function(b) {
                        const n = chPromoZsLiveCounts[b.key] || 0;
                        const pct = total > 0 ? Math.round((n / total) * 100) : 0;
                        return '<div class="ch-zs-pie-row">'
                            + '<span class="ch-zs-pie-swatch" style="background:' + b.color + ';"></span>'
                            + '<span class="ch-zs-pie-name">' + b.label + '</span>'
                            + '<span class="ch-zs-pie-count">' + n + '</span>'
                            + '<span class="ch-zs-pie-pct" title="' + pct + ' of total">' + pct + '</span>'
                            + '<button type="button" class="ch-zs-hist-dot" data-band="' + b.key + '" '
                            + 'style="background:' + b.color + ';" title="' + b.label + ' daily history"></button>'
                            + '</div>';
                    }).join('');
            }
            chPromoZsWithChart(function() {
                const canvas = document.getElementById('ch-promo-zs-pie');
                if (!canvas || typeof Chart === 'undefined') return;
                if (chPromoZsPieChart) {
                    chPromoZsPieChart.destroy();
                    chPromoZsPieChart = null;
                }
                chPromoZsPieChart = new Chart(canvas.getContext('2d'), {
                    type: 'pie',
                    data: {
                        labels: CH_ZS_BANDS.map(function(b) { return b.label; }),
                        datasets: [{
                            data: CH_ZS_BANDS.map(function(b) { return chPromoZsLiveCounts[b.key] || 0; }),
                            backgroundColor: CH_ZS_BANDS.map(function(b) { return b.color; }),
                            borderColor: '#fff',
                            borderWidth: 1,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(ctx) {
                                        const n = Number(ctx.raw) || 0;
                                        const pct = total > 0 ? Math.round((n / total) * 100) : 0;
                                        return ' ' + n + '  ·  ' + pct + ' of total';
                                    },
                                },
                            },
                        },
                    },
                });
            });
        }
        function chPromoZsDrawHist(band, rows) {
            const spec = CH_ZS_BANDS.find(function(b) { return b.key === band; }) || CH_ZS_BANDS[0];
            $('#ch-promo-zs-hist-title').text(spec.label + ' count');
            $('#ch-promo-zs-hist-wrap').addClass('is-open');
            chPromoZsWithChart(function() {
                const canvas = document.getElementById('ch-promo-zs-hist');
                if (!canvas || typeof Chart === 'undefined') return;
                if (chPromoZsHistChart) {
                    chPromoZsHistChart.destroy();
                    chPromoZsHistChart = null;
                }
                chPromoZsHistChart = new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: rows.map(function(r) { return r.label || r.date; }),
                        datasets: [{
                            data: rows.map(function(r) { return Number(r[band]) || 0; }),
                            borderColor: spec.color,
                            backgroundColor: spec.color + '22',
                            fill: true,
                            tension: 0.3,
                            borderWidth: 1.5,
                            pointRadius: 3,
                            pointHoverRadius: 5,
                            pointBackgroundColor: spec.color,
                            pointBorderColor: spec.color,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, ticks: { font: { size: 9 }, precision: 0 } },
                            x: { ticks: { maxRotation: 45, minRotation: 45, font: { size: 9 } } },
                        },
                    },
                });
            });
        }
        function chPromoZsBadgeHistoryUrl() {
            if (CHANNEL_PROMO_CHANNEL === 'ebay1') return '/ebay-badge-chart-data';
            if (CHANNEL_PROMO_CHANNEL === 'ebay3') return '/ebay3-badge-chart-data';
            if (CHANNEL_PROMO_CHANNEL === 'tiktok' || CHANNEL_PROMO_CHANNEL === 'tiktok2') {
                return CHANNEL_PROMO_CHANNEL === 'tiktok2' ? '/tiktok-2-badge-chart-data' : '/tiktok-badge-chart-data';
            }
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c') return '/shopify-b2c-badge-chart-data';
            if (CHANNEL_PROMO_CHANNEL === 'aliexpress') return '/aliexpress/badge-chart-data';
            if (CHANNEL_PROMO_CHANNEL === 'shein') return '/shein/badge-chart-data';
            if (CHANNEL_PROMO_CHANNEL === 'faire') return '/faire/badge-chart-data';
            if (CHANNEL_PROMO_CHANNEL === 'wayfair') return '/wayfair/badge-chart-data';
            return '';
        }
        function chPromoZsOpenHist(band) {
            const applyToday = function(rows) {
                const list = (rows || []).slice();
                const today = new Date().toISOString().slice(0, 10);
                const todayShort = today.slice(5);
                const rec = {
                    date: today,
                    label: todayShort,
                    zero: chPromoZsLiveCounts.zero,
                    sold: chPromoZsLiveCounts.sold,
                };
                const last = list[list.length - 1];
                const isToday = last && (
                    last.date === today
                    || last.date === todayShort
                    || last.label === todayShort
                );
                if (isToday) {
                    last.zero = rec.zero;
                    last.sold = rec.sold;
                } else {
                    list.push(rec);
                }
                return list;
            };
            const url = chPromoZsBadgeHistoryUrl();
            const metric = band === 'sold' ? 'sold_count' : 'zero_sold_count';
            if (!url) {
                chPromoZsDrawHist(band, applyToday(chPromoZsLocalHistory()));
                return;
            }
            $.ajax({
                url: url,
                method: 'GET',
                data: { metric: metric, days: 30 },
            }).done(function(res) {
                const src = (res && res.success && Array.isArray(res.data)) ? res.data : [];
                if (!src.length) {
                    chPromoZsDrawHist(band, applyToday(chPromoZsLocalHistory()));
                    return;
                }
                const rows = src.map(function(r) {
                    const date = r.full_date || r.date || '';
                    const rec = { date: date, label: r.date || (date ? String(date).slice(5) : ''), zero: 0, sold: 0 };
                    rec[band] = Number(r.value) || 0;
                    return rec;
                }).filter(function(r) { return r.date; });
                chPromoZsDrawHist(band, applyToday(rows));
            }).fail(function() {
                chPromoZsDrawHist(band, applyToday(chPromoZsLocalHistory()));
            });
        }
        async function loadChPromoZeroSoldDilRules() {
            chPromoSyncZeroSoldDilHelp();
            $('#ch-promo-zero-sold-dil-status').text('Loading…');
            try {
                const res = await $.ajax({
                    url: chPromoZeroSoldRulesUrl(),
                    method: 'GET',
                    dataType: 'json',
                });
                if (res && Array.isArray(res.rules) && res.rules.length) {
                    chPromoZeroSoldDilRules = res.rules.map(function(r) { return Object.assign({}, r); });
                }
                if (chPromoZeroSoldUsesTemuMinRoi()) {
                    const minRoi = Number(res && res.min_roi);
                    chPromoZeroSoldMinRoi = (isFinite(minRoi) && minRoi > 0) ? minRoi : 0;
                    const $minRoi = $('#ch-promo-zero-sold-min-roi');
                    if ($minRoi.length) $minRoi.val(chPromoZeroSoldMinRoi > 0 ? chPromoZeroSoldMinRoi : '');
                }
                renderChPromoZeroSoldDilModalTable();
                const rulesOwner = chPromoSharesEbay1ZeroSoldRules()
                    ? 'eBay 1'
                    : (chPromoCfg.label || CHANNEL_PROMO_CHANNEL);
                $('#ch-promo-zero-sold-dil-status').text(res && res.is_default
                    ? 'Using first-time defaults (Red 50 / Green 60 / Pink 70). Apply to save this page’s table.'
                    : 'Loaded saved 0 Sold rules for ' + rulesOwner + '.');
                chPromoScheduleZeroSoldDilAutoApply(chPromoZeroSoldUsesTemuMinRoi() ? { force: true } : {});
                if (typeof chPromoMarkEbaySpriceRuleReady === 'function') {
                    chPromoMarkEbaySpriceRuleReady('zeroSold');
                }
            } catch (e) {
                renderChPromoZeroSoldDilModalTable();
                $('#ch-promo-zero-sold-dil-status').text('Could not load saved rules — showing defaults.');
                if (typeof chPromoMarkEbaySpriceRuleReady === 'function') {
                    chPromoMarkEbaySpriceRuleReady('zeroSold');
                }
            }
        }
        function saveChPromoZeroSoldDilRules() {
            const rules = readChPromoZeroSoldDilRulesFromModal();
            const payload = { rules: rules, _token: chPromoCsrf() };
            if (chPromoZeroSoldUsesTemuMinRoi()) {
                payload.min_roi = chPromoZeroSoldReadMinRoi();
                chPromoZeroSoldMinRoi = payload.min_roi;
            }
            return $.ajax({
                url: chPromoZeroSoldRulesUrl(),
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: payload,
            }).then(function(res) {
                if (res && Array.isArray(res.rules)) {
                    chPromoZeroSoldDilRules = res.rules.map(function(r) { return Object.assign({}, r); });
                    renderChPromoZeroSoldDilModalTable();
                }
                if (chPromoZeroSoldUsesTemuMinRoi() && res && res.min_roi != null) {
                    const minRoi = Number(res.min_roi);
                    chPromoZeroSoldMinRoi = (isFinite(minRoi) && minRoi > 0) ? minRoi : 0;
                    const $minRoi = $('#ch-promo-zero-sold-min-roi');
                    if ($minRoi.length) $minRoi.val(chPromoZeroSoldMinRoi > 0 ? chPromoZeroSoldMinRoi : '');
                }
                $('#ch-promo-zero-sold-dil-status').text('Saved.');
                chPromoScheduleZeroSoldDilAutoApply({ force: true });
                return res;
            });
        }
        function chPromoZeroSoldGateLabel() {
            if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()) return 'AL30 = 0';
            if (chPromoIsEbayChannel()) return 'E L30 = 0';
            if (chPromoCfg.soldField) return chPromoSoldFieldLabel() + ' = 0';
            return '0 Sold';
        }
        /** Saved PRMT% / cvr% (not Dil live-slab). Dil display does not count as "existed". */
        function chPromoPrmtAndCvrBothZero(d) {
            const savedPrmt = Number(d && (d.PEF_PRMT_PCT != null && d.PEF_PRMT_PCT !== ''
                ? d.PEF_PRMT_PCT : d._saved_prmt_pct));
            const savedCvr = Number(d && (d.PEF_CPN_PCT != null && d.PEF_CPN_PCT !== ''
                ? d.PEF_CPN_PCT : (d._cpn_pct_applied != null ? d._cpn_pct_applied : d.cpn_pct)));
            const prmt = isFinite(savedPrmt) ? Math.max(0, savedPrmt) : 0;
            const cvr = isFinite(savedCvr) ? Math.max(0, savedCvr) : 0;
            return !(prmt > 0) && !(cvr > 0);
        }
        /**
         * Encode 0 sold vs ROI target price as PRMT% + cvr% off Std.
         * PRMT gets the Dil vs PRMT slab (capped); remainder goes to cvr%.
         */
        function chPromoZeroSoldRoiAsPrmtCvr(d, targetSprice) {
            const target = chPromoRound2(targetSprice);
            if (!(target > 0)) return null;
            const std = chPromoStdBase(d);
            if (!(std > 0)) return null;
            if (target >= std) {
                return { prmt: 0, cpn: 0, sprice: std };
            }
            const total = Math.min(99.99, Math.max(0, chPromoRound2((1 - (target / std)) * 100)));
            let prmt = 0;
            if (typeof chPromoPrmtForDil === 'function') {
                const slab = chPromoPrmtForDil(chPromoDil(d));
                if (slab != null) prmt = Math.min(total, Math.max(0, Number(slab) || 0));
            }
            prmt = chPromoRound2(prmt);
            let cpn = chPromoRound2(Math.max(0, total - prmt));
            if (prmt + cpn > 99.99) cpn = chPromoRound2(Math.max(0, 99.99 - prmt));
            const fromStd = chPromoRound2(std * (1 - ((prmt + cpn) / 100)));
            return {
                prmt: prmt,
                cpn: cpn,
                sprice: fromStd >= 0.01 ? fromStd : target,
            };
        }
        function chPromoIsAeZeroSoldRoiRow(d) {
            return typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                && chPromoIsChildRow(d)
                && !d.is_parent
                && typeof chPromoHasSaleQty === 'function'
                && !chPromoHasSaleQty(d)
                && chPromoInv(d) > 0
                && chPromoLp(d) > 0
                && chPromoStdBase(d) > 0;
        }
        /** 0-sold S PRC from Std − PRMT − cvr (Target ROI chooses the discount). Never uses live Price. */
        function chPromoAeZeroSoldStdSprice(d) {
            if (!chPromoIsAeZeroSoldRoiRow(d)) return 0;
            const roi = chPromoRoiForZeroSoldDil(chPromoDil(d));
            const target = chPromoSpriceFromTargetRoi(d, roi);
            if (!(target > 0)) return 0;
            const encoded = chPromoZeroSoldRoiAsPrmtCvr(d, target);
            return encoded && encoded.sprice > 0 ? encoded.sprice : 0;
        }
        function collectChPromoZeroSoldDilTargets() {
            let targets = collectChPromoSelectedRows();
            let label = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                label = 'all visible';
            }
            const ready = targets.filter(function(t) {
                const d = (t.d || (t.row && t.row.getData())) || {};
                if (!chPromoIsZeroSoldRow(d)
                    || !(chPromoLp(d) > 0)
                    || (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel() && !(chPromoStdBase(d) > 0))) {
                    return false;
                }
                return true;
            });
            return { targets: ready, label: label, selectedCount: targets.length };
        }
        function chPromoZeroSoldDilSetProgress(text, show) {
            const $p = $('#ch-promo-zero-sold-dil-progress');
            if (!$p.length) return;
            if (show === false) {
                $p.hide().text('');
                return;
            }
            $p.show().text(text || '');
        }
        function chPromoZeroSoldDilSetRunUi(state) {
            const $apply = $('#ch-promo-zero-sold-dil-apply-btn');
            const $pause = $('#ch-promo-zero-sold-dil-pause-btn');
            if (state === 'running') {
                $apply.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Running…');
                $pause.prop('disabled', false).html('<i class="fas fa-pause me-1"></i> Pause');
                $('#ch-promo-zero-sold-dil-save-btn').prop('disabled', true);
            } else if (state === 'paused') {
                $apply.prop('disabled', false).html('<i class="fas fa-play me-1"></i> Resume');
                $pause.prop('disabled', true).html('<i class="fas fa-pause me-1"></i> Paused');
                $('#ch-promo-zero-sold-dil-save-btn').prop('disabled', false);
            } else {
                $apply.prop('disabled', false).html('<i class="fas fa-save me-1"></i> Apply');
                $pause.prop('disabled', true).html('<i class="fas fa-pause me-1"></i> Pause');
                $('#ch-promo-zero-sold-dil-save-btn').prop('disabled', false);
            }
        }
        async function chPromoZeroSoldDilProcessNext() {
            const run = chPromoZeroSoldDilRun;
            if (!run.active) return;
            if (run.paused) {
                chPromoZeroSoldDilSetRunUi('paused');
                chPromoZeroSoldDilSetProgress(
                    'Paused at ' + run.index + '/' + run.jobs.length
                    + ' (ok ' + run.ok + ', fail ' + run.fail + '). Click Resume to continue.'
                );
                return;
            }
            if (run.index >= run.jobs.length) {
                run.active = false;
                chPromoZeroSoldDilSetRunUi('idle');
                if (typeof table !== 'undefined' && table) table.redraw(true);
                chPromoZeroSoldDilSetProgress('', false);
                const title = '0 Sold';
                chPromoToast(
                    run.fail && !run.ok ? 'error' : 'success',
                    title + ' (' + run.label + '): S PRC from Target GROI% → ' + run.ok + ' row(s)'
                        + (run.fail ? (', ' + run.fail + ' failed') : '')
                        + (run.skipped ? (', ' + run.skipped + ' skipped') : '') + '.'
                );
                $('#ch-promo-zero-sold-dil-status').text(
                    'Done: ' + run.ok + ' saved'
                    + (run.fail ? (', ' + run.fail + ' failed') : '')
                    + (run.skipped ? (', ' + run.skipped + ' skipped') : '') + '.'
                );
                return;
            }
            const job = run.jobs[run.index];
            chPromoZeroSoldDilSetProgress(
                'Autopopulating ' + (run.index + 1) + '/' + run.jobs.length
                + ' — ' + (job.sku || '') + ' → $' + Number(job.price).toFixed(2)
                + ' (PRMT ' + job.prmt + '% + cvr ' + job.cpn + '% · Target ROI ' + Math.round(job.roi) + '%)'
            );
            try {
                const extra = {
                    skip_push: true,
                    queue_push: typeof chPromoPageReloadPushAllowed === 'function' && chPromoPageReloadPushAllowed(),
                    skip_lmp_cap: !(chPromoIsEbayChannel() || (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel())),
                    prmt_pct: job.prmt,
                    cpn_pct: job.cpn,
                };
                if (job.row && typeof job.row.update === 'function' && !chPromoSkipPersistSpriceZero()) {
                    job.row.update(chPromoSpricePatch(0));
                }
                extra.sku = job.sku;
                extra.row = job.row;
                extra.rowData = job.row && typeof job.row.getData === 'function' ? job.row.getData() : extra.rowData;
                const saveRes = chPromoShouldPersistClearThenSprice()
                    ? await chPromoPersistClearThenSprice(job.row, job.price, true, extra)
                    : (job.row
                        ? await Promise.resolve(saveChannelSpriceAndPromo(job.row, job.price, true, extra))
                        : await Promise.resolve(saveChannelSprice(job.sku, job.price, true, extra)));
                const stored = job.row ? chPromoGetSprice(job.row.getData()) : job.price;
                chPromoApplySpriceSavePatch(job.row, stored > 0 ? stored : job.price, saveRes);
                run.ok++;
            } catch (e) {
                chPromoApplySpriceSavePatch(job.row, job.price, null);
                run.fail++;
            }
            run.index++;
            setTimeout(function() { chPromoZeroSoldDilProcessNext(); }, 40);
        }
        let chPromoZeroSoldLastDilBand = {};
        let chPromoZeroSoldDilAutoTimer = null;
        let chPromoZeroSoldDilAutoBusy = false;
        let chPromoZeroSoldDilAutoPending = null;
        function chPromoZeroSoldDilBandStoreKey() {
            return 'chPromoZeroSoldDilBand:' + CHANNEL_PROMO_CHANNEL;
        }
        function chPromoLoadZeroSoldLastDilBands() {
            try {
                const raw = localStorage.getItem(chPromoZeroSoldDilBandStoreKey());
                const obj = raw ? JSON.parse(raw) : {};
                chPromoZeroSoldLastDilBand = (obj && typeof obj === 'object') ? obj : {};
            } catch (e) {
                chPromoZeroSoldLastDilBand = {};
            }
        }
        function chPromoSaveZeroSoldLastDilBands() {
            try {
                localStorage.setItem(chPromoZeroSoldDilBandStoreKey(), JSON.stringify(chPromoZeroSoldLastDilBand));
            } catch (e) { /* ignore quota */ }
        }
        function chPromoZeroSoldDilEligible(d) {
            if (!d || !chPromoIsZeroSoldRow(d)) return false;
            if (!(chPromoLp(d) > 0)) return false;
            if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel() && !(chPromoStdBase(d) > 0)) return false;
            return true;
        }
        function chPromoZeroSoldDilRowAdapter(d) {
            return {
                getData: function() { return d; },
                update: function(patch) {
                    Object.assign(d, patch || {});
                    if (typeof chPromoPatchDatasetSprice === 'function') {
                        chPromoPatchDatasetSprice(chPromoSku(d), patch);
                    }
                },
                reformat: function() {},
            };
        }
        function chPromoCollectZeroSoldDilAutoTargets(forceAll) {
            const seen = new Set();
            const out = [];
            function consider(row, d) {
                if (!chPromoZeroSoldDilEligible(d)) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku || seen.has(sku)) return;
                seen.add(sku);
                const band = chPromoDilColorBand(chPromoZeroSoldDilPct(d));
                const roi = typeof chPromoZeroSoldGroiForRow === 'function'
                    ? chPromoZeroSoldGroiForRow(d)
                    : chPromoRoiForZeroSoldDil(chPromoZeroSoldDilPct(d));
                const target = chPromoSpriceFromTargetRoi(d, roi);
                if (!(target > 0)) return;
                const current = chPromoGetSprice(d);
                if (!forceAll && chPromoNearlyEqual(current, target)) {
                    chPromoZeroSoldLastDilBand[sku] = band;
                    return;
                }
                out.push({ row: row, d: d });
            }
            if (typeof table !== 'undefined' && table && typeof chPromoEachTableRow === 'function') {
                chPromoEachTableRow(function(row, d) { consider(row, d); });
            }
            const extra = (typeof window !== 'undefined' && Array.isArray(window.allTableData) && window.allTableData.length)
                ? window.allTableData
                : ((typeof allTableData !== 'undefined' && Array.isArray(allTableData)) ? allTableData : []);
            extra.forEach(function(d) {
                if (!d) return;
                consider(chPromoZeroSoldDilRowAdapter(d), d);
            });
            chPromoSaveZeroSoldLastDilBands();
            return out;
        }
        function chPromoScheduleZeroSoldDilAutoApply(opts) {
            if (window.CH_STD_SERVER_OWNED === true) return;
            opts = opts || {};
            if (!CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE) return;
            if (CHANNEL_PROMO_CHANNEL === 'aliexpress' && chPromoZeroSoldDilRun && chPromoZeroSoldDilRun.active) return;
            if (!Object.keys(chPromoZeroSoldLastDilBand).length) chPromoLoadZeroSoldLastDilBands();
            if (chPromoZeroSoldDilAutoBusy) {
                chPromoZeroSoldDilAutoPending = opts;
                return;
            }
            clearTimeout(chPromoZeroSoldDilAutoTimer);
            chPromoZeroSoldDilAutoTimer = setTimeout(function() {
                chPromoRunZeroSoldDilAutoApply(opts);
            }, opts.force ? 250 : 500);
        }
        async function chPromoRunZeroSoldDilAutoApply(opts) {
            opts = opts || {};
            if (!CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE) return;
            if (chPromoZeroSoldDilAutoBusy) {
                chPromoZeroSoldDilAutoPending = opts;
                return;
            }
            if ((typeof table === 'undefined' || !table)
                && !(typeof window !== 'undefined' && Array.isArray(window.allTableData) && window.allTableData.length)) {
                return;
            }
            if (chPromoZeroSoldDilRun && chPromoZeroSoldDilRun.active) return;
            const targets = chPromoCollectZeroSoldDilAutoTargets(!!opts.force);
            if (!targets.length) {
                if (chPromoZeroSoldDilAutoPending) {
                    const next = chPromoZeroSoldDilAutoPending;
                    chPromoZeroSoldDilAutoPending = null;
                    chPromoScheduleZeroSoldDilAutoApply(next);
                }
                return;
            }
            chPromoZeroSoldDilAutoBusy = true;
            try {
                await applyChPromoZeroSoldDilToTargets(targets, 'dil-change', { silent: true });
            } catch (e) {
                /* keep last-band map; next Dil change retries */
            } finally {
                chPromoZeroSoldDilAutoBusy = false;
                if (chPromoZeroSoldDilAutoPending) {
                    const next = chPromoZeroSoldDilAutoPending;
                    chPromoZeroSoldDilAutoPending = null;
                    chPromoScheduleZeroSoldDilAutoApply(next);
                }
            }
        }

        async function applyChPromoZeroSoldDilToTargets(targets, label, opts) {
            opts = opts || {};
            const silent = !!opts.silent;
            readChPromoZeroSoldDilRulesFromModal();
            if (!targets.length) {
                if (!silent) {
                    chPromoToast('error', 'No 0 Sold rows (' + chPromoZeroSoldGateLabel() + ', INV > 0, LP > 0) to price');
                }
                return;
            }
            const jobs = [];
            let skipped = 0;
            const blocked = typeof table !== 'undefined' && table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                for (let i = 0; i < targets.length; i++) {
                    const item = targets[i];
                    const d = item.row.getData();
                    if (!chPromoIsZeroSoldRow(d)) {
                        skipped++;
                        continue;
                    }
                    const roi = chPromoZeroSoldGroiForRow(d);
                    const target = chPromoSpriceFromTargetRoi(d, roi);
                    if (!(target > 0)) { skipped++; continue; }
                    if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel() && !(chPromoStdBase(d) > 0)) {
                        skipped++;
                        continue;
                    }
                    const encoded = (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                        && typeof chPromoZeroSoldRoiAsPrmtCvr === 'function')
                        ? chPromoZeroSoldRoiAsPrmtCvr(d, target)
                        : { prmt: 0, cpn: 0, sprice: target };
                    const fill = chPromoFinalSpriceToSave(d, target);
                    const prmt = encoded ? (Number(encoded.prmt) || 0) : 0;
                    const cpn = encoded ? (Number(encoded.cpn) || 0) : 0;
                    const dilBand = chPromoDilColorBand(chPromoZeroSoldDilPct(d));
                    const zsMargin = chPromoZeroSoldTakehomeMargin(d);
                    const zsShip = chPromoIsFairePromoChannel() ? 0 : chPromoShipCost(d);
                    const sgpft = fill > 0
                        ? Math.round(((fill * zsMargin - chPromoLp(d) - zsShip) / fill) * 100)
                        : 0;
                    const sroi = chPromoLp(d) > 0
                        ? Math.round(((fill * zsMargin - chPromoLp(d) - zsShip) / chPromoLp(d)) * 100)
                        : 0;
                    const temuMetrics = (chPromoIsTemuPromoChannel()
                        && typeof temuSpriceRelatedMetrics === 'function')
                        ? (temuSpriceRelatedMetrics(d, fill) || {})
                        : {};
                    const sgroiVal = temuMetrics.sgroi_percent != null
                        ? temuMetrics.sgroi_percent
                        : (chPromoIsTemuPromoChannel() ? chPromoTemuSgroiAtSprice(d, fill) : roi);
                    const zeroSoldFlags = {
                        ZERO_SOLD_PRC_APPLIED: true,
                        ZERO_SOLD_PRC_GROI: roi,
                        ZERO_SOLD_PRC_DIL_BAND: dilBand,
                        prmt_pct: String(prmt),
                        _prmt_pct_applied: prmt,
                        PEF_PRMT_PCT: prmt,
                        cpn_pct: String(cpn),
                        _cpn_pct_applied: cpn,
                        PEF_CPN_PCT: cpn,
                    };
                    item.row.update(Object.assign({}, zeroSoldFlags, chPromoSpricePatch(0)));
                    item.row.update(Object.assign({
                        sgpft: temuMetrics.sgprft_percent != null ? temuMetrics.sgprft_percent : sgpft,
                        SGPFT: temuMetrics.sgprft_percent != null ? temuMetrics.sgprft_percent : sgpft,
                        sroi: temuMetrics.sroi_percent != null ? temuMetrics.sroi_percent : sroi,
                        SROI: temuMetrics.sroi_percent != null ? temuMetrics.sroi_percent : sroi,
                        sgroi_percent: sgroiVal,
                        SGROI: sgroiVal,
                    }, zeroSoldFlags, chPromoSpricePatch(fill), temuMetrics));
                    jobs.push({
                        row: item.row,
                        sku: chPromoSku(d),
                        price: fill,
                        roi: roi,
                        prmt: prmt,
                        cpn: cpn,
                        band: dilBand,
                    });
                }
            } finally {
                if (blocked) table.restoreRedraw();
            }
            if (!jobs.length) {
                if (!silent) {
                    chPromoToast('error', 'No 0 Sold rows could be priced (need LP, take-home margin, and Target ROI)');
                }
                return;
            }

            // AliExpress: sequential apply with Pause/Resume
            if (CHANNEL_PROMO_CHANNEL === 'aliexpress' && !silent) {
                chPromoZeroSoldDilRun = {
                    active: true,
                    paused: false,
                    jobs: jobs,
                    index: 0,
                    ok: 0,
                    fail: 0,
                    skipped: skipped,
                    label: label,
                };
                chPromoZeroSoldDilSetRunUi('running');
                chPromoZeroSoldDilProcessNext();
                return;
            }

            let ok = 0;
            let fail = 0;
            const conc = (CHANNEL_PROMO_CHANNEL === 'ebay3') ? 12 : 8;
            await chPromoMapLimit(jobs, conc, async function(job) {
                try {
                    const extra = {
                        skip_push: true,
                        queue_push: typeof chPromoPageReloadPushAllowed === 'function' && chPromoPageReloadPushAllowed(),
                        skip_lmp_cap: !(chPromoIsEbayChannel() || (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel())),
                        prmt_pct: job.prmt,
                        cpn_pct: job.cpn,
                    };
                    if (job.row && typeof job.row.update === 'function') {
                        job.row.update(chPromoSpricePatch(0));
                    }
                    extra.sku = job.sku;
                    extra.row = job.row;
                    extra.rowData = job.row && typeof job.row.getData === 'function' ? job.row.getData() : extra.rowData;
                    const saveRes = chPromoShouldPersistClearThenSprice()
                        ? await chPromoPersistClearThenSprice(job.row, job.price, true, extra)
                        : (job.row
                            ? await Promise.resolve(saveChannelSpriceAndPromo(job.row, job.price, true, extra))
                            : await Promise.resolve(saveChannelSprice(job.sku, job.price, true, extra)));
                    const stored = job.row ? chPromoGetSprice(job.row.getData()) : job.price;
                    chPromoApplySpriceSavePatch(job.row, stored > 0 ? stored : job.price, saveRes);
                    const skuKey = chPromoSkuKey(job.sku);
                    if (skuKey && job.band) chPromoZeroSoldLastDilBand[skuKey] = job.band;
                    ok++;
                } catch (e) {
                    chPromoApplySpriceSavePatch(job.row, job.price, null);
                    fail++;
                }
            });
            chPromoSaveZeroSoldLastDilBands();
            if (typeof table !== 'undefined' && table) table.redraw(true);
            if (silent) {
                if (ok) {
                    chPromoToast(
                        fail && !ok ? 'error' : 'success',
                        '0 Sold: S PRC autofilled from 0 Sold rule on ' + ok + ' SKU(s)'
                            + (fail ? (', ' + fail + ' failed') : '') + '.'
                    );
                }
                chPromoOverwriteStoredSpriceFromRules({ silent: true, force: true });
                return;
            }
            chPromoToast(
                fail && !ok ? 'error' : 'success',
                '0 Sold (' + label + '): S PRC from Dil→Target GROI% → ' + ok + ' row(s)'
                    + (fail ? (', ' + fail + ' failed') : '')
                    + (skipped ? (', ' + skipped + ' skipped') : '') + '.'
            );
            chPromoOverwriteStoredSpriceFromRules({ silent: true, force: true });
        }
        async function saveAndApplyChPromoZeroSoldDil() {
            const run = chPromoZeroSoldDilRun;
            if (run.active && run.paused) {
                run.paused = false;
                chPromoZeroSoldDilSetRunUi('running');
                chPromoZeroSoldDilProcessNext();
                return;
            }
            if (run.active && !run.paused) return;

            const collected = collectChPromoZeroSoldDilTargets();
            const targets = collected.targets;
            const label = collected.label;
            if (!targets.length) {
                chPromoToast('error', collected.selectedCount > 0
                    ? ('Selected rows are not eligible (need ' + chPromoZeroSoldGateLabel()
                        + ', INV > 0, LP > 0)')
                    : ('No 0 Sold rows (' + chPromoZeroSoldGateLabel()
                        + ', INV > 0, LP > 0) to price'));
                return;
            }
            if (label === 'all visible') {
                const action = 'set S PRC';
                if (!confirm(
                    'No rows selected — save rules and ' + action + ' from Dil→Target ROI% on '
                    + targets.length + ' visible 0 Sold row(s) (' + chPromoZeroSoldGateLabel() + ')?'
                )) {
                    return;
                }
            }
            const $btn = $('#ch-promo-zero-sold-dil-apply-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving…');
            try {
                await saveChPromoZeroSoldDilRules();
                await applyChPromoZeroSoldDilToTargets(targets, label);
            } catch (xhr) {
                chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
                chPromoZeroSoldDilSetRunUi('idle');
            } finally {
                if (!chPromoZeroSoldDilRun.active) {
                    $btn.prop('disabled', false).html(html);
                }
            }
        }
        function pauseChPromoZeroSoldDilRun() {
            if (!chPromoZeroSoldDilRun.active || chPromoZeroSoldDilRun.paused) return;
            chPromoZeroSoldDilRun.paused = true;
            chPromoZeroSoldDilSetRunUi('paused');
            chPromoZeroSoldDilSetProgress(
                'Pausing… will stop after the current SKU.'
            );
        }

        function chPromoNearlyEqual(a, b) {
            return Math.abs(Number(a) - Number(b)) < 0.005;
        }

        async function applyChPromoDilPrmtToTargets(targets, label, opts) {
            if (chPromoHideDilPrmt()) return;
            opts = opts || {};
            const silent = !!opts.silent;
            readChPromoDilPrmtRulesFromModal();
            if (!targets.length) {
                if (!silent) chPromoToast('error', 'No rows to apply');
                return;
            }
            const ebay1PrmtOnly = chPromoEbayStdMinusPrmtCpnEnabled();
            const ebayParentDil = chPromoIsEbayChannel();
            let applyTargets = targets.slice();
            let prmtForRow = chPromoPrmtForRow;
            let listingCount = 0;
            if ((CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES || CHANNEL_PROMO_CHANNEL === 'reverb') && !ebayParentDil) {
                const soldLabel = chPromoSoldFieldLabel();
                if (opts.zeroSoldOnly) {
                    applyTargets = applyTargets.filter(function(item) {
                        return chPromoReverbSoldQty(item.row.getData()) <= 0;
                    });
                    prmtForRow = chPromoPrmtForZeroSoldRow;
                    if (!applyTargets.length) {
                        if (!silent) chPromoToast('error', 'No 0 Sold rows (' + soldLabel + ' = 0) to apply');
                        return;
                    }
                } else {
                    applyTargets = applyTargets.filter(function(item) {
                        return chPromoReverbSoldQty(item.row.getData()) > 0;
                    });
                    prmtForRow = function(d) {
                        return chPromoInv(d) === 0 ? 0 : chPromoPrmtForDil(chPromoDil(d));
                    };
                    if (!applyTargets.length) {
                        if (!silent) chPromoToast('error', 'No sold rows (' + soldLabel + ' > 0) to apply Dil vs PRMT');
                        return;
                    }
                }
            }
            if (!ebayParentDil && !opts.zeroSoldOnly) {
                if (chPromoDilPrmtSaleGated() && !chPromoUsesAmazonDilPrmtSlabs()) {
                    const soldLabel = chPromoSoldFieldLabel();
                    applyTargets = applyTargets.filter(function(item) {
                        const d = (item.d || (item.row && item.row.getData())) || {};
                        return chPromoIsChildRow(d) && chPromoHasSaleQty(d);
                    });
                    if (!applyTargets.length) {
                        if (!silent) chPromoToast('error', 'No sold rows (' + soldLabel + ' > 0) to apply Dil vs PRMT');
                        return;
                    }
                } else {
                    applyTargets = applyTargets.filter(function(item) {
                        const d = (item.d || (item.row && item.row.getData())) || {};
                        if (!chPromoIsChildRow(d)) return false;
                        if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                            && typeof chPromoIsZeroSoldRow === 'function'
                            && chPromoIsZeroSoldRow(d)) {
                            return false;
                        }
                        return true;
                    });
                    if (!applyTargets.length) {
                        if (!silent) {
                            chPromoToast('error', CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                                ? 'No >0 Sold SKUs to apply Dil vs PRMT (0 Sold uses the 0 Sold rules)'
                                : 'No SKUs to apply Dil vs PRMT');
                        }
                        return;
                    }
                }
                prmtForRow = function(d) {
                    if (chPromoInv(d) === 0) return 0;
                    return chPromoPrmtForDil(chPromoDil(d));
                };
            }
            if (ebayParentDil) {
                chPromoInvalidateListingDilCache();
                const dataset = chPromoPromoDataset();
                const keyOf = chPromoVariationKeyFn(dataset);
                const parentDil = chPromoParentDilByKey(dataset, keyOf);
                const keys = new Set();
                applyTargets = targets.filter(function(item) {
                    const d = (item.d || (item.row && item.row.getData())) || {};
                    if (!chPromoIsChildRow(d)) return false;
                    if (chPromoDilPrmtSaleGated()) {
                        if (typeof chPromoIsZeroSoldRow === 'function' && chPromoIsZeroSoldRow(d)) return false;
                        if (chPromoEbayListingSaleQty(d) <= 0) return false;
                    }
                    const k = keyOf(d);
                    if (k) keys.add(k);
                    return true;
                });
                if (!applyTargets.length) {
                    if (!silent) chPromoToast('error', 'No SKUs to apply');
                    return;
                }
                listingCount = keys.size;
                const prmtByKey = {};
                keys.forEach(function(k) {
                    const agg = parentDil[k] || { dil: 0, inv: 0 };
                    prmtByKey[k] = agg.inv <= 0 ? 0 : chPromoPrmtForDil(agg.dil);
                });
                prmtForRow = function(d) {
                    const k = keyOf(d);
                    return Object.prototype.hasOwnProperty.call(prmtByKey, k)
                        ? prmtByKey[k]
                        : 0;
                };
            }
            const jobs = [];
            let skipped = 0;
            let filled = 0;
            const $progressBtn = opts.$btn || null;
            const applyTotal = applyTargets.length;
            const blocked = typeof table !== 'undefined' && table && typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            try {
                for (let i = 0; i < applyTargets.length; i++) {
                    const item = applyTargets[i];
                    const d = item.row.getData();
                    const isParent = !!(item.isParent || chPromoIsParentRow(d));
                    if (isParent || !chPromoIsChildRow(d)) { skipped++; continue; }
                    const prmt = prmtForRow(d);
                    const sku = chPromoSku(d);
                    const prevPrmt = opts.zeroSoldOnly
                        ? chPromoZeroSoldPrmtInt(d)
                        : (Number(d.prmt_pct != null ? d.prmt_pct : d._prmt_pct_applied) || 0);
                    const prevSprice = chPromoGetSprice(d);
                    let newPrice = 0;
                    let skipSprice = true;
                    let patch = opts.zeroSoldOnly
                        ? { zero_sold_prmt: String(prmt), _zero_sold_prmt_applied: prmt }
                        : { prmt_pct: String(prmt), _prmt_pct_applied: prmt };

                    if (isParent) {
                        item.row.update(patch);
                        if (prmt > 0) filled++;
                        else skipped++;
                        if (sku && !chPromoNearlyEqual(prevPrmt, prmt)) {
                            jobs.push({
                                row: item.row,
                                sku: sku,
                                prmt: prmt,
                                price: 0,
                                skipSprice: true,
                            });
                        }
                        if ($progressBtn && (i % 20 === 0 || i === applyTotal - 1)) {
                            chPromoSetApplyBtnProgress($progressBtn, i + 1, applyTotal, 'Applying');
                        }
                        continue;
                    }

                    if (chPromoPrmtCpnComboEnabled()) {
                        if (chPromoTemuZeroSoldOwnsSprice(d) || chPromoKeepZeroSoldPrcSprice(d)) {
                            // 0 Sold Target GROI% owns S PRC. PRMT% stays independent.
                            skipSprice = true;
                        } else {
                            // Wipe old S PRC first, then Std × (1 − (PRMT% + CPN%)/100) + caps
                            item.row.update(Object.assign({}, patch, chPromoSpricePatch(0)));
                            newPrice = chPromoTemuSpriceFromStdPrmtCpn(item.row.getData(), { prmt: prmt });
                            if (newPrice > 0 && chPromoIsTemuPromoChannel()) {
                                newPrice = chPromoClearThenRuleTemuSprice(item.row, newPrice);
                            }
                            if (newPrice > 0) {
                                Object.assign(patch, chPromoSpricePatch(newPrice));
                                skipSprice = false;
                            }
                        }
                    } else if (ebay1PrmtOnly) {
                        if (typeof chPromoUsesSprcDilInsteadOfPrmt === 'function' && chPromoUsesSprcDilInsteadOfPrmt()) {
                            skipSprice = true;
                        } else if (typeof chPromoIsZeroSoldRow === 'function' && chPromoIsZeroSoldRow(d)) {
                            skipSprice = true;
                        } else if (typeof chPromoDilSgroiRuleSprice === 'function' && chPromoDilSgroiRuleSprice(d) > 0) {
                            skipSprice = true;
                        } else if (chPromoInv(d) > 0) {
                            newPrice = chPromoSpriceFromStdPrmtCpnWith(d, { prmt: prmt });
                            if (newPrice > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                                newPrice = chPromoFinalSpriceToSave(d, newPrice);
                            }
                            if (newPrice > 0) {
                                Object.assign(patch, chPromoSpricePatch(newPrice));
                                skipSprice = false;
                            }
                        }
                    } else if (chPromoReverbComboEnabled()) {
                        if (chPromoKeepZeroSoldPrcSprice(d)) {
                            // 0 Sold Prc Rule owns SPRICE (Target SGROI). PRMT% stays independent.
                            skipSprice = true;
                        } else {
                            newPrice = chPromoReverbSpriceFromStdBothPrmt(d, opts.zeroSoldOnly
                                ? { zeroSold: prmt }
                                : { prmt: prmt });
                            if (newPrice > 0) {
                                Object.assign(patch, chPromoSpricePatch(newPrice));
                                skipSprice = false;
                            }
                        }
                    } else if (prmt > 0) {
                        const promo = { type: 'percent', value: prmt };
                        const base = getChPromoDiscountBase(d, '_prmt_pct_applied');
                        newPrice = applyChPromoToSpriceBase(base, promo);
                        if (base > 0 && newPrice > 0) {
                            Object.assign(patch, chPromoSpricePatch(newPrice));
                            skipSprice = false;
                        } else {
                            newPrice = 0;
                        }
                    }

                    item.row.update(patch);
                    if (prmt > 0) filled++;
                    else skipped++;
                    const prmtSame = chPromoNearlyEqual(prevPrmt, prmt);
                    const spriceSame = skipSprice || chPromoNearlyEqual(prevSprice, newPrice);
                    if (!prmtSame || !spriceSame) {
                        jobs.push({
                            row: item.row,
                            sku: sku,
                            prmt: prmt,
                            price: skipSprice ? 0 : newPrice,
                            skipSprice: skipSprice,
                        });
                    }
                    if ($progressBtn && (i % 20 === 0 || i === applyTotal - 1)) {
                        chPromoSetApplyBtnProgress($progressBtn, i + 1, applyTotal, 'Applying');
                    }
                }
            } finally {
                if (blocked) table.restoreRedraw();
            }

            const conc = (CHANNEL_PROMO_CHANNEL === 'ebay3') ? 12 : 8;
            if (opts.persist === false) {
                if (typeof table !== 'undefined' && table) table.redraw(true);
                return;
            }
            if ($progressBtn && jobs.length) {
                chPromoSetApplyBtnProgress($progressBtn, 0, jobs.length, 'Saving');
            }
            await chPromoMapLimit(jobs, conc, async function(job) {
                if (!job.sku) return;
                const extra = opts.zeroSoldOnly
                    ? { zero_sold_prmt: job.prmt }
                    : { prmt_pct: job.prmt };
                try {
                    if (job.skipSprice) {
                        await Promise.resolve(saveChannelPromoFields(job.sku, extra));
                        return;
                    }
                    extra.row = job.row;
                    extra.sku = job.sku;
                    if (chPromoShouldPersistClearThenSprice()) {
                        await chPromoPersistClearThenSprice(job.row, job.price, true, extra);
                    } else {
                        await saveChannelSpriceAndPromo(job.row, job.price, true, extra);
                    }
                } catch (e) { /* keep going */ }
            }, function(done, total) {
                if ($progressBtn) chPromoSetApplyBtnProgress($progressBtn, done, total, 'Saving');
            });

            if (!opts.zeroSoldOnly && typeof chPromoStampDilLastSlabs === 'function') {
                chPromoStampDilLastSlabs(applyTargets);
            }
            if (silent) {
                if (!opts.zeroSoldOnly && (filled || jobs.length)) {
                    chPromoToast(
                        'success',
                        'Dil vs PRMT: Dil slab changed → PRMT% updated on ' + (jobs.length || applyTargets.length) + ' SKU(s).'
                    );
                }
            if (typeof window.temuRedrawPricingNow === 'function') {
                window.temuRedrawPricingNow();
            } else if (typeof table !== 'undefined' && table) {
                table.redraw(true);
            }
            chPromoOverwriteStoredSpriceFromRules({ silent: true, force: true });
            return;
            }
            chPromoToast(
                (filled ? 'success' : 'error'),
                (opts.zeroSoldOnly ? '0 Sold Dil Color' : 'Dil vs PRMT') + ' (' + label + '): '
                    + (opts.zeroSoldOnly ? '0 Sold PRMT%' : 'PRMT %') + ' → ' + filled + ' SKU(s)'
                    + (ebayParentDil && listingCount
                        ? (' from ' + listingCount + ' listing Dil' + (listingCount === 1 ? '' : 's'))
                        : '')
                    + (skipped ? ('; skipped ' + skipped) : '')
                    + (ebay1PrmtOnly ? ' (S PRC = Std − PRMT% − CPN%)' : '')
                    + (chPromoPrmtCpnComboEnabled()
                        ? ' (S PRC = Std − (PRMT% + CPN%))'
                        : '')
                    + (chPromoReverbComboEnabled()
                        ? ' (S PRC = Std − (PRMT% + 0 Sold PRMT%))'
                        : '') + '.'
            );
            if (typeof window.temuRedrawPricingNow === 'function') {
                window.temuRedrawPricingNow();
            } else if (typeof table !== 'undefined' && table) {
                table.redraw(true);
            }
            chPromoOverwriteStoredSpriceFromRules({ silent: true, force: true });
        }

        let chPromoDilLastSlab = {};
        let chPromoDilPrmtAutoTimer = null;
        let chPromoDilPrmtAutoBusy = false;
        let chPromoDilPrmtAutoPending = null;
        let chPromoDilPrmtAutoSaveTimer = null;
        function chPromoDilSlabStoreKey() {
            return 'chPromoDilPrmtSlab:' + CHANNEL_PROMO_CHANNEL;
        }
        function chPromoLoadDilLastSlabs() {
            try {
                const raw = localStorage.getItem(chPromoDilSlabStoreKey());
                const obj = raw ? JSON.parse(raw) : {};
                chPromoDilLastSlab = (obj && typeof obj === 'object') ? obj : {};
            } catch (e) {
                chPromoDilLastSlab = {};
            }
        }
        function chPromoSaveDilLastSlabs() {
            try {
                localStorage.setItem(chPromoDilSlabStoreKey(), JSON.stringify(chPromoDilLastSlab));
            } catch (e) { /* ignore quota */ }
        }
        function chPromoStampDilLastSlabs(items) {
            (items || []).forEach(function(item) {
                const d = (item && (item.d || (item.row && item.row.getData()))) || {};
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku) return;
                chPromoDilLastSlab[sku] = chPromoDilSlabKey(chPromoDil(d));
            });
            chPromoSaveDilLastSlabs();
        }
        function chPromoDilPrmtEligible(d) {
            if (!d || !chPromoIsChildRow(d)) return false;
            if (chPromoDilPrmtSaleGated() && chPromoIsEbayChannel()
                && typeof chPromoIsZeroSoldRow === 'function'
                && chPromoIsZeroSoldRow(d)) {
                return false;
            }
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                && typeof chPromoIsZeroSoldRow === 'function'
                && chPromoIsZeroSoldRow(d)) {
                return false;
            }
            if (chPromoDilPrmtSaleGated() && !chPromoUsesAmazonDilPrmtSlabs()
                && typeof chPromoHasSaleQty === 'function' && !chPromoHasSaleQty(d)) {
                return false;
            }
            return true;
        }
        function chPromoDilPrmtDatasetRows() {
            if (typeof window !== 'undefined' && Array.isArray(window.allTableData) && window.allTableData.length) {
                return window.allTableData;
            }
            if (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) {
                return allTableData;
            }
            return [];
        }
        function chPromoDilPrmtRowAdapter(d) {
            return {
                getData: function() { return d; },
                update: function(patch) {
                    Object.assign(d, patch || {});
                    if (typeof chPromoPatchDatasetSprice === 'function') {
                        chPromoPatchDatasetSprice(chPromoSku(d), patch);
                    }
                },
                reformat: function() {},
            };
        }
        function chPromoCollectDilPrmtAutoTargets(forceAll) {
            const seen = new Set();
            const out = [];
            function consider(row, d) {
                if (!chPromoDilPrmtEligible(d)) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku || seen.has(sku)) return;
                seen.add(sku);
                const slab = chPromoDilSlabKey(chPromoDil(d));
                const prev = chPromoDilLastSlab[sku];
                if (!forceAll && prev && prev === slab) return;
                out.push({ row: row, d: d });
            }
            if (typeof table !== 'undefined' && table && typeof chPromoEachTableRow === 'function') {
                chPromoEachTableRow(function(row, d) { consider(row, d); });
            }
            chPromoDilPrmtDatasetRows().forEach(function(d) {
                if (!d) return;
                consider(chPromoDilPrmtRowAdapter(d), d);
            });
            chPromoSaveDilLastSlabs();
            return out;
        }
        function chPromoScheduleDilPrmtAutoApply(opts) {
            if (window.CH_STD_SERVER_OWNED === true) return;
            if (chPromoHideDilPrmt()) return;
            if (chPromoUsesSprcDilInsteadOfPrmt()) return;
            opts = opts || {};
            if (!Object.keys(chPromoDilLastSlab).length) chPromoLoadDilLastSlabs();
            if (opts.saveRules) {
                clearTimeout(chPromoDilPrmtAutoSaveTimer);
                chPromoDilPrmtAutoSaveTimer = setTimeout(function() {
                    Promise.resolve(saveChPromoDilPrmtRules({ silent: true, fromAutoApply: true }))
                        .catch(function() { /* keep applying */ });
                }, 600);
            }
            if (chPromoDilPrmtAutoBusy) {
                chPromoDilPrmtAutoPending = opts;
                return;
            }
            clearTimeout(chPromoDilPrmtAutoTimer);
            chPromoDilPrmtAutoTimer = setTimeout(function() {
                chPromoRunDilPrmtAutoApply(opts);
            }, opts.force ? 300 : 500);
        }
        async function chPromoRunDilPrmtAutoApply(opts) {
            if (chPromoHideDilPrmt()) return;
            opts = opts || {};
            if (chPromoDilPrmtAutoBusy) {
                chPromoDilPrmtAutoPending = opts;
                return;
            }
            if ((typeof table === 'undefined' || !table) && !chPromoDilPrmtDatasetRows().length) return;
            const targets = chPromoCollectDilPrmtAutoTargets(!!opts.force);
            if (!targets.length) {
                if (chPromoDilPrmtAutoPending) {
                    const next = chPromoDilPrmtAutoPending;
                    chPromoDilPrmtAutoPending = null;
                    chPromoScheduleDilPrmtAutoApply(next);
                }
                return;
            }
            chPromoDilPrmtAutoBusy = true;
            try {
                await applyChPromoDilPrmtToTargets(targets, 'dil-change', { silent: true, persist: opts.persist !== false });
            } catch (e) {
                /* next Dil change retries */
            } finally {
                chPromoDilPrmtAutoBusy = false;
                if (chPromoDilPrmtAutoPending) {
                    const next = chPromoDilPrmtAutoPending;
                    chPromoDilPrmtAutoPending = null;
                    chPromoScheduleDilPrmtAutoApply(next);
                }
            }
        }

        let chPromoCvrLastSlab = {};
        let chPromoCvrCpnAutoTimer = null;
        let chPromoCvrCpnAutoBusy = false;
        let chPromoCvrCpnAutoPending = null;
        let chPromoCvrCpnAutoSaveTimer = null;
        function chPromoCvrSlabStoreKey() {
            return 'chPromoCvrCpnSlab:' + CHANNEL_PROMO_CHANNEL;
        }
        function chPromoLoadCvrLastSlabs() {
            try {
                const raw = localStorage.getItem(chPromoCvrSlabStoreKey());
                const obj = raw ? JSON.parse(raw) : {};
                chPromoCvrLastSlab = (obj && typeof obj === 'object') ? obj : {};
            } catch (e) {
                chPromoCvrLastSlab = {};
            }
        }
        function chPromoSaveCvrLastSlabs() {
            try {
                localStorage.setItem(chPromoCvrSlabStoreKey(), JSON.stringify(chPromoCvrLastSlab));
            } catch (e) { /* ignore quota */ }
        }
        function chPromoCvrCpnEligible(d) {
            if (!d || !chPromoIsChildRow(d)) return false;
            if (chPromoUsesAmazonCvrDisc()) return false;
            if (chPromoSaleGatedApply() && typeof chPromoHasSaleQty === 'function' && !chPromoHasSaleQty(d)) {
                return false;
            }
            return true;
        }
        function chPromoCvrDatasetRows() {
            if (typeof window !== 'undefined' && Array.isArray(window.allTableData) && window.allTableData.length) {
                return window.allTableData;
            }
            if (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) {
                return allTableData;
            }
            return [];
        }
        function chPromoCvrRowAdapter(d) {
            return {
                getData: function() { return d; },
                update: function(patch) {
                    Object.assign(d, patch || {});
                    if (typeof chPromoPatchDatasetSprice === 'function') {
                        chPromoPatchDatasetSprice(chPromoSku(d), patch);
                    }
                },
                reformat: function() {},
            };
        }
        function chPromoCollectCvrCpnAutoTargets(forceAll) {
            const seen = new Set();
            const out = [];
            function consider(row, d) {
                if (!chPromoCvrCpnEligible(d)) return;
                const sku = chPromoSkuKey(chPromoSku(d));
                if (!sku || seen.has(sku)) return;
                seen.add(sku);
                const slab = chPromoCvrSlabKey(chPromoCvr(d));
                const prev = chPromoCvrLastSlab[sku];
                if (!forceAll && prev && prev === slab) {
                    if (chPromoUsesLiveCvrCpnSlabs()) {
                        const expected = typeof chPromoEbaySlabCpn === 'function'
                            ? chPromoEbaySlabCpn(d)
                            : (chPromoInv(d) === 0 ? 0 : chPromoCpnForCvr(chPromoCvr(d)));
                        const current = Number(d.cpn_pct != null && d.cpn_pct !== ''
                            ? d.cpn_pct : d._cpn_pct_applied);
                        if (expected != null && isFinite(current) && current === expected) return;
                    } else {
                        return;
                    }
                }
                out.push({ row: row, d: d });
            }
            if (typeof table !== 'undefined' && table && typeof chPromoEachTableRow === 'function') {
                chPromoEachTableRow(function(row, d) { consider(row, d); });
            }
            chPromoCvrDatasetRows().forEach(function(d) {
                if (!d) return;
                consider(chPromoCvrRowAdapter(d), d);
            });
            chPromoSaveCvrLastSlabs();
            return out;
        }
        function chPromoScheduleCvrCpnAutoApply(opts) {
            if (window.CH_STD_SERVER_OWNED === true) return;
            opts = opts || {};
            if (CHANNEL_PROMO_HIDE_CVR_CPN || chPromoUsesAmazonCvrDisc()) return;
            if (!Object.keys(chPromoCvrLastSlab).length) chPromoLoadCvrLastSlabs();
            if (opts.saveRules) {
                clearTimeout(chPromoCvrCpnAutoSaveTimer);
                chPromoCvrCpnAutoSaveTimer = setTimeout(function() {
                    Promise.resolve(saveChPromoCvrCpnRules({ silent: true, fromAutoApply: true }))
                        .catch(function() { /* keep applying */ });
                }, 600);
            }
            if (chPromoCvrCpnAutoBusy) {
                chPromoCvrCpnAutoPending = opts;
                return;
            }
            clearTimeout(chPromoCvrCpnAutoTimer);
            chPromoCvrCpnAutoTimer = setTimeout(function() {
                chPromoRunCvrCpnAutoApply(opts);
            }, opts.force ? 300 : 500);
        }
        async function chPromoRunCvrCpnAutoApply(opts) {
            opts = opts || {};
            if (chPromoCvrCpnAutoBusy) {
                chPromoCvrCpnAutoPending = opts;
                return;
            }
            if ((typeof table === 'undefined' || !table) && !chPromoCvrDatasetRows().length) return;
            const targets = chPromoCollectCvrCpnAutoTargets(!!opts.force);
            if (!targets.length) {
                if (chPromoCvrCpnAutoPending) {
                    const next = chPromoCvrCpnAutoPending;
                    chPromoCvrCpnAutoPending = null;
                    chPromoScheduleCvrCpnAutoApply(next);
                }
                return;
            }
            chPromoCvrCpnAutoBusy = true;
            try {
                await applyChPromoCvrCpnToTargets(targets, 'cvr-change', { silent: true, persist: opts.persist !== false });
            } catch (e) {
                /* next CVR change retries */
            } finally {
                chPromoCvrCpnAutoBusy = false;
                if (chPromoCvrCpnAutoPending) {
                    const next = chPromoCvrCpnAutoPending;
                    chPromoCvrCpnAutoPending = null;
                    chPromoScheduleCvrCpnAutoApply(next);
                }
            }
        }

        async function applyChPromoCvrCpnToTargets(targets, label, opts) {
            if (CHANNEL_PROMO_HIDE_CVR_CPN) return;
            opts = opts || {};
            const silent = !!opts.silent;
            readChPromoCvrCpnRulesFromModal();
            if (!targets.length) {
                if (!silent) chPromoToast('error', 'No rows to apply');
                return;
            }
            if (chPromoSaleGatedApply() && !chPromoUsesAmazonCvrDisc()) {
                targets = targets.filter(function(item) {
                    const d = (item.d || (item.row && item.row.getData())) || {};
                    return chPromoIsChildRow(d) && chPromoHasSaleQty(d);
                });
                if (!targets.length) {
                    if (!silent) chPromoToast('error', 'No rows with ' + chPromoSaleGateLabel() + ' to apply');
                    return;
                }
            }
            const ebay1 = chPromoEbayStdMinusPrmtCpnEnabled();
            const sprcDilOwnsSprice = typeof chPromoUsesSprcDilInsteadOfPrmt === 'function'
                && chPromoUsesSprcDilInsteadOfPrmt();
            const jobs = [];
            let skipped = 0;
            for (let i = 0; i < targets.length; i++) {
                const item = targets[i];
                const d = item.row.getData();
                if (!chPromoIsChildRow(d)) { skipped++; continue; }
                const cvr = chPromoCvr(d);
                let cpn = chPromoInv(d) === 0 ? 0 : chPromoCpnForCvr(cvr);
                if (chPromoUsesLiveCvrCpnSlabs() && typeof chPromoEbaySlabCpn === 'function') {
                    const slab = chPromoEbaySlabCpn(d);
                    if (slab != null) cpn = slab;
                }
                const sku = chPromoSku(d);
                if (!(cpn > 0)) {
                    if (chPromoPrmtCpnComboEnabled()) {
                        if (chPromoTemuZeroSoldOwnsSprice(d) || chPromoKeepZeroSoldPrcSprice(d)) {
                            item.row.update({ cpn_pct: String(cpn), _cpn_pct_applied: 0 });
                            jobs.push({ row: item.row, sku: sku, cpn: cpn, price: 0, skipSprice: true });
                    } else {
                        item.row.update(Object.assign({
                            cpn_pct: String(cpn),
                            _cpn_pct_applied: 0,
                        }, chPromoSpricePatch(0)));
                        let newPrice = chPromoTemuSpriceFromStdPrmtCpn(item.row.getData(), { cpn: 0 });
                        if (newPrice > 0 && chPromoIsTemuPromoChannel()) {
                            newPrice = chPromoClearThenRuleTemuSprice(item.row, newPrice);
                        }
                        if (newPrice > 0) {
                            item.row.update(Object.assign({
                                cpn_pct: String(cpn),
                                _cpn_pct_applied: 0,
                            }, chPromoSpricePatch(newPrice)));
                            jobs.push({ row: item.row, sku: sku, cpn: cpn, price: newPrice, skipSprice: false });
                        } else {
                            item.row.update({ cpn_pct: String(cpn), _cpn_pct_applied: 0 });
                            jobs.push({ row: item.row, sku: sku, cpn: cpn, price: 0, skipSprice: false });
                        }
                    }
                    } else if (ebay1) {
                        let newPrice = 0;
                        const patch = { cpn_pct: String(cpn), _cpn_pct_applied: 0 };
                        if (!sprcDilOwnsSprice) {
                            newPrice = chPromoSpriceFromStdPrmtCpnWith(d, { cpn: 0 });
                            if (newPrice > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                                newPrice = chPromoFinalSpriceToSave(d, newPrice);
                            }
                            if (newPrice > 0) Object.assign(patch, chPromoSpricePatch(newPrice));
                        }
                        item.row.update(patch);
                        jobs.push({ row: item.row, sku: sku, cpn: cpn, price: newPrice, skipSprice: sprcDilOwnsSprice || !(newPrice > 0) });
                    } else {
                        item.row.update({ cpn_pct: String(cpn), _cpn_pct_applied: 0 });
                        jobs.push({ row: item.row, sku: sku, cpn: cpn, price: 0, skipSprice: ebay1 });
                    }
                    skipped++;
                    continue;
                }
                if (ebay1) {
                    let newPrice = 0;
                    const patch = { cpn_pct: String(cpn), _cpn_pct_applied: cpn };
                    if (!sprcDilOwnsSprice) {
                        newPrice = chPromoSpriceFromStdPrmtCpnWith(d, { cpn: cpn });
                        if (newPrice > 0 && typeof chPromoFinalSpriceToSave === 'function') {
                            newPrice = chPromoFinalSpriceToSave(d, newPrice);
                        }
                        if (newPrice > 0) Object.assign(patch, chPromoSpricePatch(newPrice));
                    }
                    item.row.update(patch);
                    jobs.push({ row: item.row, sku: sku, cpn: cpn, price: newPrice, skipSprice: sprcDilOwnsSprice || !(newPrice > 0) });
                } else if (chPromoPrmtCpnComboEnabled()) {
                    if (chPromoTemuZeroSoldOwnsSprice(d) || chPromoKeepZeroSoldPrcSprice(d)) {
                        item.row.update({ cpn_pct: String(cpn), _cpn_pct_applied: cpn });
                        jobs.push({ row: item.row, sku: sku, cpn: cpn, price: 0, skipSprice: true });
                    } else {
                        item.row.update(Object.assign({
                            cpn_pct: String(cpn),
                            _cpn_pct_applied: cpn,
                        }, chPromoSpricePatch(0)));
                        let newPrice = chPromoTemuSpriceFromStdPrmtCpn(item.row.getData(), { cpn: cpn });
                        if (newPrice > 0 && chPromoIsTemuPromoChannel()) {
                            newPrice = chPromoClearThenRuleTemuSprice(item.row, newPrice);
                        }
                        if (newPrice > 0) {
                            item.row.update(Object.assign({
                                cpn_pct: String(cpn),
                                _cpn_pct_applied: cpn,
                            }, chPromoSpricePatch(newPrice)));
                            jobs.push({ row: item.row, sku: sku, cpn: cpn, price: newPrice, skipSprice: false });
                        } else {
                            item.row.update({ cpn_pct: String(cpn), _cpn_pct_applied: cpn });
                            jobs.push({ row: item.row, sku: sku, cpn: cpn, price: 0, skipSprice: false });
                        }
                    }
                } else {
                    const promo = { type: 'percent', value: cpn };
                    const base = getChPromoDiscountBase(d, '_cpn_pct_applied');
                    const newPrice = applyChPromoToSpriceBase(base, promo);
                    if (!(base > 0) || !(newPrice > 0)) {
                        item.row.update({ cpn_pct: String(cpn), _cpn_pct_applied: cpn });
                        jobs.push({ row: item.row, sku: sku, cpn: cpn, price: 0, skipSprice: false });
                    } else {
                        item.row.update(Object.assign({
                            cpn_pct: String(cpn),
                            _cpn_pct_applied: cpn,
                        }, chPromoSpricePatch(newPrice)));
                        jobs.push({ row: item.row, sku: sku, cpn: cpn, price: newPrice, skipSprice: false });
                    }
                }
            }
            if (typeof table !== 'undefined' && table) table.redraw(true);

            if (opts.persist === false) {
                return;
            }

            await chPromoMapLimit(jobs, 8, async function(job) {
                if (!job.sku) return;
                try {
                    if (job.skipSprice) {
                        await Promise.resolve(saveChannelPromoFields(job.sku, { cpn_pct: job.cpn }));
                        return;
                    }
                    const extra = { cpn_pct: job.cpn, row: job.row, sku: job.sku };
                    if (chPromoShouldPersistClearThenSprice()) {
                        await chPromoPersistClearThenSprice(job.row, job.price, true, extra);
                    } else {
                        await saveChannelSpriceAndPromo(job.row, job.price, true, extra);
                    }
                } catch (e) { /* keep going */ }
            });

            const ok = jobs.filter(function(j) { return Number(j.cpn) > 0; }).length;
            jobs.forEach(function(job) {
                const skuKey = chPromoSkuKey(job.sku);
                if (!skuKey || !job.row) return;
                const d = job.row.getData() || {};
                chPromoCvrLastSlab[skuKey] = chPromoCvrSlabKey(chPromoCvr(d));
            });
            chPromoSaveCvrLastSlabs();
            if (silent) {
                if (ok || jobs.length) {
                    chPromoToast(
                        ok ? 'success' : 'success',
                        'CVR%: slab changed → CPN% updated on ' + jobs.length + ' SKU(s).'
                    );
                }
                chPromoOverwriteStoredSpriceFromRules({ silent: true, force: true });
                return;
            }
            chPromoToast(
                (ok ? 'success' : 'error'),
                'CVR vs CPN (' + label + '): CPN % → ' + ok + ' row(s)'
                    + (skipped ? ('; skipped ' + skipped) : '')
                    + (ebay1 ? ' (saved locally — use Push CPN% to create eBay coupons)' : '')
                    + '.'
            );
            chPromoOverwriteStoredSpriceFromRules({ silent: true, force: true });
        }

        async function pushEbay1CodedCouponsForTargets(targets) {
            if (CHANNEL_PROMO_HIDE_CVR_CPN) return;
            const jobs = [];
            targets.forEach(function(t) {
                const d = t.row.getData();
                if (!chPromoIsChildRow(d)) return;
                const sku = chPromoSku(d);
                if (!sku) return;
                const cpn = Math.max(0, Number(d.cpn_pct != null ? d.cpn_pct : d._cpn_pct_applied) || 0);
                jobs.push({ row: t.row, sku: sku, cpn: cpn });
            });
            let ok = 0;
            let fail = 0;
            await chPromoMapLimit(jobs, 3, async function(job) {
                const api = await syncEbay1CodedCoupon(job.sku, job.cpn);
                if (api.ok) {
                    ok++;
                    if (api.coupon_code) {
                        job.row.update({ PEF_COUPON_CODE: api.coupon_code, coupon_code: api.coupon_code });
                    }
                } else {
                    fail++;
                }
            });
            chPromoToast(
                fail && !ok ? 'error' : 'success',
                'eBay public coupon: ' + ok + ' ok' + (fail ? (' / ' + fail + ' fail') : '')
            );
            if (typeof table !== 'undefined' && table) table.redraw(true);
        }

        function chPromoLmpDiffPct(d) {
            const price = chPromoPrice(d);
            const lmp = chPromoLmp(d);
            if (!(price > 0) || !(lmp > 0) || !(price > lmp)) return null;
            return chPromoRound2(((price - lmp) / price) * 100);
        }
        /** DSC % display = PRMT % + CPN % (same row). */
        function chPromoDscSumPct(d) {
            const prmt = Math.max(0, Number(d.prmt_pct != null ? d.prmt_pct : d._prmt_pct_applied) || 0);
            const cpn = Math.max(0, Number(d.cpn_pct != null ? d.cpn_pct : d._cpn_pct_applied) || 0);
            return chPromoRound2(Math.min(99.99, prmt + cpn));
        }
        function clearChPromoApprDiscount(row, opts) {
            opts = opts || {};
            const d = row.getData();
            const prev = Number(d._dsc_applied) || 0;
            const patch = {
                appr: false,
                _appr_lmp: null,
                dsc: '',
                _dsc_applied: 0,
            };
            if (prev > 0 && prev < 100 && chPromoGetSprice(d) > 0) {
                Object.assign(patch, chPromoSpricePatch(chPromoRound2(chPromoGetSprice(d) / (1 - (prev / 100)))));
            }
            row.update(patch);
            if (opts.save) {
                const sprice = patch.SPRICE != null ? Number(patch.SPRICE) : chPromoGetSprice(row.getData());
                saveChannelSpriceAndPromo(row, sprice, true, { dsc: 0, appr: false });
            }
            if (opts.redraw && typeof table !== 'undefined' && table) table.redraw(true);
        }
        function applyChPromoApprDiscount(row) {
            const d = row.getData();
            const pct = chPromoLmpDiffPct(d);
            const lmp = chPromoLmp(d);
            if (!(pct > 0) || !(lmp > 0)) {
                row.update({ appr: false, _appr_lmp: null });
                chPromoToast('error', 'Appr needs Price > LMP');
                if (typeof table !== 'undefined' && table) table.redraw(true);
                return false;
            }
            const base = getChPromoDiscountBase(d, '_dsc_applied');
            if (!(base > 0)) {
                row.update({ appr: false, _appr_lmp: null });
                chPromoToast('error', 'No S PRC/Price to discount');
                if (typeof table !== 'undefined' && table) table.redraw(true);
                return false;
            }
            if (pct >= 100) {
                row.update({ appr: false, _appr_lmp: null });
                chPromoToast('error', 'Appr DSC % out of range');
                if (typeof table !== 'undefined' && table) table.redraw(true);
                return false;
            }
            let newPrice = applyChPromoToSpriceBase(base, { type: 'percent', value: pct });
            if (!(newPrice > 0)) {
                row.update({ appr: false, _appr_lmp: null });
                chPromoToast('error', 'No S PRC/Price to discount');
                if (typeof table !== 'undefined' && table) table.redraw(true);
                return false;
            }
            newPrice = chPromoCapSpriceToLmp(d, newPrice);
            row.update(Object.assign({
                appr: true,
                _appr_lmp: chPromoRound2(lmp),
                dsc: String(pct),
                _dsc_applied: pct,
            }, chPromoSpricePatch(newPrice)));
            const extra = { dsc: pct, appr: true, row: row };
            if (chPromoShouldPersistClearThenSprice()) {
                chPromoPersistClearThenSprice(row, newPrice, true, extra);
            } else {
                saveChannelSpriceAndPromo(row, newPrice, true, extra);
            }
            if (typeof table !== 'undefined' && table) table.redraw(true);
            return true;
        }

        async function applyChPromoFromCell(cell, kind) {
            const fieldMeta = {
                prmt: { field: 'prmt_pct', appliedKey: '_prmt_pct_applied', label: 'PRMT %', allowZero: true },
                cpn: { field: 'cpn_pct', appliedKey: '_cpn_pct_applied', label: 'CPN %', allowZero: true },
                dsc: { field: 'dsc', appliedKey: '_dsc_applied', label: 'DSC %', allowZero: false },
            }[kind];
            if (!fieldMeta) return;
            const editedRow = cell.getRow();
            const raw = cell.getValue();
            const promo = fieldMeta.allowZero
                ? parseChPromoPercentAllowZero(raw)
                : parseChPromoPercentAmount(raw);
            if (!promo) {
                if (String(raw == null ? '' : raw).trim() !== '') {
                    chPromoToast('error', 'Enter ' + fieldMeta.label + ' (e.g. 10)');
                }
                return;
            }
            let targets = [{ row: editedRow, d: editedRow.getData() }];
            const selected = collectChPromoSelectedRows();
            const editedSku = chPromoSku(editedRow.getData());
            if (selected.length > 1 && selected.some(function(t) { return chPromoSku(t.d) === editedSku; })) {
                targets = selected;
            }
            const displayVal = String(promo.value);
            let ok = 0;
            let skipped = 0;
            for (let i = 0; i < targets.length; i++) {
                const item = targets[i];
                const d = item.row.getData();
                if (!chPromoIsChildRow(d)) { skipped++; continue; }
                if (!(promo.value > 0)) {
                    const patch = {};
                    patch[fieldMeta.field] = '0';
                    patch[fieldMeta.appliedKey] = 0;
                    if (kind === 'dsc') {
                        patch.appr = false;
                        patch._appr_lmp = null;
                    }
                    // Cleared PRMT/CPN on Temu → wipe S PRC, then Std − remaining % + caps
                    if ((kind === 'prmt' || kind === 'cpn') && chPromoPrmtCpnComboEnabled()
                        && !chPromoTemuZeroSoldOwnsSprice(d) && !chPromoKeepZeroSoldPrcSprice(d)) {
                        item.row.update(patch);
                        const recalc = chPromoTemuSpriceFromStdPrmtCpn(item.row.getData(), kind === 'prmt' ? { prmt: 0 } : { cpn: 0 });
                        const ruled = chPromoIsTemuPromoChannel()
                            ? chPromoClearThenRuleTemuSprice(item.row, recalc)
                            : recalc;
                        if (ruled > 0) Object.assign(patch, chPromoSpricePatch(ruled));
                    } else if (kind === 'prmt' && chPromoReverbComboEnabled() && !chPromoKeepZeroSoldPrcSprice(d)) {
                        const recalc = chPromoReverbSpriceFromStdBothPrmt(d, { prmt: 0 });
                        if (recalc > 0) Object.assign(patch, chPromoSpricePatch(recalc));
                    } else if ((kind === 'prmt' || kind === 'cpn') && chPromoEbayStdMinusPrmtCpnEnabled()) {
                        item.row.update(Object.assign({}, patch, chPromoSpricePatch(0)));
                        const recalc = chPromoSpriceFromStdPrmtCpnWith(
                            item.row.getData(),
                            kind === 'prmt' ? { prmt: 0 } : { cpn: 0 }
                        );
                        if (recalc > 0) Object.assign(patch, chPromoSpricePatch(recalc));
                    }
                    item.row.update(patch);
                    const extra = {};
                    if (kind === 'prmt') extra.prmt_pct = 0;
                    if (kind === 'cpn') extra.cpn_pct = 0;
                    if (kind === 'dsc') { extra.dsc = 0; extra.appr = false; }
                    const savePrice = ((kind === 'prmt' || kind === 'cpn') && patch.SPRICE != null && (
                        chPromoEbayStdMinusPrmtCpnEnabled()
                        || chPromoPrmtCpnComboEnabled()
                        || chPromoReverbComboEnabled()
                    ))
                        ? Number(patch.SPRICE)
                        : chPromoGetSprice(d);
                    extra.row = item.row;
                    extra.sku = chPromoSku(d);
                    if (chPromoShouldPersistClearThenSprice()) {
                        await chPromoPersistClearThenSprice(item.row, savePrice, true, extra);
                    } else {
                        await saveChannelSpriceAndPromo(item.row, savePrice, true, extra);
                    }
                    skipped++;
                    continue;
                }
                // eBay: S PRC = Std × (1 − (PRMT% + CPN%)/100)
                // Temu: S PRC = Std × (1 − (PRMT% + CPN%)/100)
                let base;
                let newPrice;
                if (chPromoEbayStdMinusPrmtCpnEnabled() && (kind === 'prmt' || kind === 'cpn')) {
                    const wipePatch = {};
                    wipePatch[fieldMeta.field] = displayVal;
                    wipePatch[fieldMeta.appliedKey] = promo.value;
                    item.row.update(Object.assign({}, wipePatch, chPromoSpricePatch(0)));
                    base = chPromoStdBase(item.row.getData());
                    newPrice = chPromoSpriceFromStdPrmtCpnWith(
                        item.row.getData(),
                        kind === 'prmt' ? { prmt: promo.value } : { cpn: promo.value }
                    );
                } else if (chPromoPrmtCpnComboEnabled() && (kind === 'prmt' || kind === 'cpn')
                    && (chPromoTemuZeroSoldOwnsSprice(d) || chPromoKeepZeroSoldPrcSprice(d))) {
                    // Keep Target-SGROI SPRICE; only store PRMT%/CPN%.
                    base = 0;
                    newPrice = null;
                } else if (chPromoPrmtCpnComboEnabled() && (kind === 'prmt' || kind === 'cpn')) {
                    base = chPromoStdBase(d);
                    newPrice = chPromoTemuSpriceFromStdPrmtCpn(d, kind === 'prmt'
                        ? { prmt: promo.value }
                        : { cpn: promo.value });
                } else if (chPromoReverbComboEnabled() && kind === 'prmt' && chPromoKeepZeroSoldPrcSprice(d)) {
                    // Keep Target-SGROI SPRICE; only store PRMT%.
                    base = 0;
                    newPrice = null;
                } else if (chPromoReverbComboEnabled() && kind === 'prmt') {
                    base = chPromoStdBase(d);
                    newPrice = chPromoReverbSpriceFromStdBothPrmt(d, { prmt: promo.value });
                } else {
                    base = getChPromoDiscountBase(d, fieldMeta.appliedKey);
                    newPrice = applyChPromoToSpriceBase(base, promo);
                }
                const extra = {};
                if (kind === 'prmt') extra.prmt_pct = promo.value;
                if (kind === 'cpn') extra.cpn_pct = promo.value;
                if (kind === 'dsc') { extra.dsc = promo.value; extra.appr = false; }
                if (!(base > 0) || !(newPrice > 0)) {
                    // Still persist the % on refresh even if S PRC cannot be discounted
                    const patchOnly = {};
                    patchOnly[fieldMeta.field] = displayVal;
                    patchOnly[fieldMeta.appliedKey] = promo.value;
                    if (kind === 'dsc') {
                        patchOnly.appr = false;
                        patchOnly._appr_lmp = null;
                    }
                    item.row.update(patchOnly);
                    extra.row = item.row;
                    extra.sku = chPromoSku(d);
                    if (chPromoShouldPersistClearThenSprice()) {
                        await chPromoPersistClearThenSprice(item.row, 0, true, extra);
                    } else {
                        await saveChannelSpriceAndPromo(item.row, 0, true, extra);
                    }
                    ok++;
                    continue;
                }
                const patch = {};
                patch[fieldMeta.field] = displayVal;
                patch[fieldMeta.appliedKey] = promo.value;
                if (kind === 'dsc') {
                    patch.appr = false;
                    patch._appr_lmp = null;
                }
                item.row.update(patch);
                if (chPromoIsTemuPromoChannel()) {
                    newPrice = chPromoClearThenRuleTemuSprice(item.row, newPrice);
                } else {
                    newPrice = chPromoCapSpriceToLmp(item.row.getData(), newPrice);
                }
                item.row.update(Object.assign({}, chPromoSpricePatch(newPrice), patch));
                extra.row = item.row;
                extra.sku = chPromoSku(item.row.getData());
                if (chPromoShouldPersistClearThenSprice()) {
                    await chPromoPersistClearThenSprice(item.row, newPrice, true, extra);
                } else {
                    await saveChannelSpriceAndPromo(item.row, newPrice, true, extra);
                }
                ok++;
            }
            chPromoToast(
                ok ? 'success' : 'error',
                fieldMeta.label + ' → ' + ok + ' row(s)' + (skipped ? ('; skipped ' + skipped) : '')
            );
            if (typeof window.temuRedrawPricingNow === 'function') {
                window.temuRedrawPricingNow();
            } else if (typeof table !== 'undefined' && table) {
                table.redraw(true);
            }
        }

        function computeChannelPushPrcPlan(d) {
            const stdRaw = Number(d.STANDARD_PRICE) || Number(d.standard_price) || 0;
            const zeroSoldGroi = (chPromoIsEbayChannel() && typeof chPromoZeroSoldRuleSprice === 'function')
                ? Number(chPromoZeroSoldRuleSprice(d)) || 0
                : 0;
            if (!(stdRaw > 0) && !(zeroSoldGroi > 0)) return null;
            const std = stdRaw > 0 ? chPromoRound2(stdRaw) : chPromoRound2(zeroSoldGroi);
            if (zeroSoldGroi > 0) {
                const sale = chPromoRound2(zeroSoldGroi);
                return {
                    std: std,
                    sale: sale,
                    max: std > 0 ? chPromoRound2(std * 1.10) : sale,
                    min: sale,
                    business: sale,
                    prmt: 0,
                    zeroSold: sale,
                    totalDisc: 0,
                    cpn: Math.max(0, Number(d.cpn_pct != null ? d.cpn_pct : d._cpn_pct_applied) || 0),
                    effective: sale,
                };
            }
            const prmt = Math.max(0, Number(d.prmt_pct != null ? d.prmt_pct : d._prmt_pct_applied) || 0);
            const cpn = Math.max(0, Number(d.cpn_pct != null ? d.cpn_pct : d._cpn_pct_applied) || 0);
            const zeroSold = chPromoReverbComboEnabled() ? chPromoZeroSoldPrmtInt(d) : 0;
            const temuCombo = chPromoPrmtCpnComboEnabled();
            const reverbCombo = chPromoReverbComboEnabled();
            const totalDisc = Math.min(99.99, temuCombo ? (prmt + cpn) : (reverbCombo ? (prmt + zeroSold) : prmt));
            let sale = null;
            if (totalDisc > 0 && totalDisc < 100) {
                sale = chPromoRound2(std * (1 - (totalDisc / 100)));
                if (!(sale >= 0.01) || sale >= std) sale = null;
            }
            const saleBase = sale != null ? sale : std;
            const max = chPromoRound2(std * 1.10);
            const min = chPromoRound2(Math.max(0.01, saleBase * 0.95));
            const business = chPromoRound2(Math.max(0.01, saleBase * 0.95));
            // Listing push = Std Prc. Sale = PRMT% event. Coupon = CPN% campaign.
            return {
                std: std,
                sale: sale,
                max: max,
                min: min,
                business: business,
                prmt: prmt,
                zeroSold: zeroSold,
                totalDisc: totalDisc,
                cpn: cpn,
                effective: std,
            };
        }

        function chPromoPlanSaleSprice(plan) {
            if (!plan) return 0;
            if (plan.sale != null && plan.sale > 0) return plan.sale;
            return plan.std > 0 ? plan.std : 0;
        }

        function chPromoPushPrcStepsText(plan) {
            if (!plan || !(plan.std > 0)) return '';
            let text = '1) Push Std Prc $' + plan.std.toFixed(2) + ' as listing price';
            if (chPromoPushPrcHasSaleCoupon()) {
                text += '\n2) Coupon campaign from CPN% ' + plan.cpn + '%'
                    + (plan.cpn <= 0 ? ' (remove if any)' : '');
            }
            return text;
        }

        function applyChannelPushPrcToSpriceRow(row, plan, saveRes) {
            const listing = plan.std;
            const updates = {
                PUSH_PRC_VALUE: listing,
                prmt_pct: String(plan.prmt),
                cpn_pct: String(plan.cpn),
                _prmt_pct_applied: plan.prmt,
                _cpn_pct_applied: plan.cpn,
            };
            if (saveRes && saveRes.sgpft_percent !== undefined) updates.SGPFT = saveRes.sgpft_percent;
            if (saveRes && saveRes.spft_percent !== undefined) updates['Spft%'] = saveRes.spft_percent;
            if (saveRes && saveRes.sroi_percent !== undefined) updates.SROI = saveRes.sroi_percent;
            if (saveRes && saveRes.sgroi_percent !== undefined) updates.SGROI = saveRes.sgroi_percent;
            row.update(updates);
            try { row.reformat(); } catch (e) { /* ignore */ }
        }

        function setChPromoPushPrcProgress(opts) {
            opts = opts || {};
            const $box = $('#ch-promo-push-prc-progress');
            if (!$box.length) return;
            const total = Number(opts.total) || 0;
            const done = Number(opts.done) || 0;
            const ok = Number(opts.ok) || 0;
            const fail = Number(opts.fail) || 0;
            const active = !!opts.active;
            const pct = (opts.pct != null)
                ? Math.min(100, Number(opts.pct) || 0)
                : (total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0);
            const finished = !active && total > 0 && (done >= total || pct >= 100);
            const cancelable = opts.cancelable != null ? !!opts.cancelable : false;
            const title = opts.title
                || (finished ? (fail && !ok ? 'Push failed' : 'Pushed') : 'Pushing');

            if (active || finished) $box.addClass('active');
            else $box.removeClass('active');

            $box.toggleClass('done', finished || (!active && pct >= 100));
            $box.toggleClass('has-fail', fail > 0);

            $('#ch-promo-push-prc-progress-title').text(title);
            $('#ch-promo-push-prc-progress-pct').text(pct + '%');
            $('#ch-promo-push-prc-progress-bar').css('width', pct + '%');
            $('#ch-promo-push-prc-cancel-btn').toggle(!!cancelable && !!active);

            let msg = opts.msg || '';
            if (!msg && total) {
                msg = done + '/' + total + ' · ' + ok + ' ok'
                    + (fail ? (' · ' + fail + ' failed') : '');
            }
            $('#ch-promo-push-prc-progress-msg').text(msg || 'Ready');

            if (finished) {
                clearTimeout(setChPromoPushPrcProgress._hideTimer);
                setChPromoPushPrcProgress._hideTimer = setTimeout(function() {
                    if (!$box.hasClass('done')) return;
                    $box.removeClass('active done has-fail');
                    $('#ch-promo-push-prc-progress-bar').css('width', '0%');
                    $('#ch-promo-push-prc-progress-pct').text('0%');
                    $('#ch-promo-push-prc-progress-msg').text('Ready');
                    $('#ch-promo-push-prc-progress-title').text('Pushing');
                    $('#ch-promo-push-prc-cancel-btn').hide();
                }, 8000);
            }
        }

        function pushChannelPriceAjax(sku, price) {
            if (!chPromoCfg.pushPriceUrl) {
                return $.Deferred().reject({
                    skipped: true,
                    message: 'Push not configured',
                    responseJSON: { success: false, message: 'Push not configured' },
                }).promise();
            }
            const data = { sku: sku, _token: chPromoCsrf() };
            // /doba_withoutship → Doba Pick Up only (selfPickAnticipatedIncome), never Delivery.
            if (CHANNEL_PROMO_CHANNEL === 'doba_withoutship') {
                data.mode = 'pickup';
                data.self_pick_price = price;
            } else {
                data.price = price;
            }
            if (String(chPromoCfg.pushPriceUrl || '').indexOf('cvr-master-push-price') !== -1) {
                const cvrMarket = {
                    shopify_b2b: 'shopifyb2b',
                    shopify_b2c: 'shopify',
                    purchasing_power: 'purchasingpower',
                    macy: 'macys',
                    doba_withoutship: 'doba_withoutship',
                }[CHANNEL_PROMO_CHANNEL] || CHANNEL_PROMO_CHANNEL;
                data.marketplace = cvrMarket;
            }
            return $.ajax({
                url: chPromoCfg.pushPriceUrl,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: data,
            }).then(function(res) {
                if (!res || res.success === false || res.skipped) {
                    return $.Deferred().reject({
                        responseJSON: res || { success: false, message: 'Push failed' },
                        message: (res && (res.error || res.message)) || 'Push failed',
                    }).promise();
                }
                return res;
            });
        }

        function planToChannelPushPrcQueueItem(d, plan) {
            return {
                sku: chPromoSku(d),
                std: plan.std,
                sale: plan.sale,
                max: plan.max,
                min: plan.min,
                business: plan.business,
                effective: plan.effective,
                prmt: plan.prmt,
                cpn: plan.cpn,
                cvr_disc: 0,
            };
        }

        function applyChannelPushPrcTaskStatusesToTable(tasks) {
            if (typeof table === 'undefined' || !table || !Array.isArray(tasks)) return;
            const bySku = {};
            tasks.forEach(function(t) {
                if (t && t.sku) bySku[String(t.sku).toUpperCase()] = t;
            });
            table.getRows().forEach(function(row) {
                const d = row.getData();
                if (!chPromoIsChildRow(d)) return;
                const sku = chPromoSku(d).toUpperCase();
                const t = bySku[sku];
                if (!t) return;
                const st = String(t.status || '');
                if (st === 'ok') {
                    row.update({
                        PUSH_PRC_STATUS: 'pushed',
                        PUSH_PRC_VALUE: t.std != null ? t.std : (t.effective != null ? t.effective : d.PUSH_PRC_VALUE),
                        push_prc: 'pushed',
                    });
                } else if (st === 'failed') {
                    row.update({ PUSH_PRC_STATUS: 'error', push_prc: 'error' });
                } else if (st === 'pushing' || st === 'pending' || st === 'queued') {
                    row.update({ PUSH_PRC_STATUS: 'processing', push_prc: 'processing' });
                }
                chPromoRefreshPushCell(row, 'push_prc', '.ch-promo-push-prc-btn', 'PUSH_PRC_STATUS', 'Pushing Std → coupon…');
            });
            try { table.redraw(true); } catch (e) { /* ignore */ }
            table.getRows().forEach(function(row) {
                const d = row.getData() || {};
                if (String(d.PUSH_PRC_STATUS || '') === 'processing') {
                    chPromoRefreshPushCell(row, 'push_prc', '.ch-promo-push-prc-btn', 'PUSH_PRC_STATUS', 'Pushing Std → coupon…');
                }
            });
        }

        function stopChannelPushPrcPoll() {
            if (chPromoPushPrcPollTimer) {
                clearInterval(chPromoPushPrcPollTimer);
                chPromoPushPrcPollTimer = null;
            }
        }

        function pollChannelPushPrcStatus() {
            if (!chPromoPushQueueEnabled) return;
            $.ajax({
                url: CH_PROMO_PUSH_QUEUE_URL + '/status',
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                timeout: 20000,
            }).done(function(resp) {
                if (!resp) return;
                const active = !!resp.active;
                const applied = chPromoApplyQueuedPushStatus('prc', chPromoPushPrcWatching, resp, 'Pushing');
                chPromoPushPrcWatching = applied.watching;
                applyChannelPushPrcTaskStatusesToTable(resp.tasks || []);

                if (!active) {
                    stopChannelPushPrcPoll();
                    const toastKey = applied.jobStatus + '|' + applied.ok + '|' + applied.fail + '|' + applied.total;
                    if (applied.shouldToast && toastKey !== chPromoPushPrcLastToastKey) {
                        chPromoPushPrcLastToastKey = toastKey;
                        chPromoToast(
                            applied.fail && !applied.ok ? 'error' : 'success',
                            resp.message || ('Push Prc: ' + applied.ok + ' ok' + (applied.fail ? (', ' + applied.fail + ' failed') : ''))
                        );
                    }
                }
            }).fail(function() {
                // Keep polling — worker may still be fine
            });
        }

        function startChannelPushPrcPoll() {
            stopChannelPushPrcPoll();
            chPromoPushPrcPollTimer = setInterval(pollChannelPushPrcStatus, 1000);
            pollChannelPushPrcStatus();
        }

        /** Queue SKUs for background Push Prc (append-safe while a job is running). */
        function queueChannelPushPrcItems(items) {
            if (!items || !items.length) {
                chPromoToast('error', 'Nothing to queue');
                return Promise.resolve(null);
            }
            chPromoPushPrcWatching = true;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            setChPromoPushPrcProgress({
                active: true,
                done: 0,
                total: items.length,
                ok: 0,
                fail: 0,
                pct: 5,
                cancelable: true,
                title: 'Pushing',
                msg: 'Queuing ' + items.length + ' SKU(s)…',
            });

            return $.ajax({
                url: CH_PROMO_PUSH_QUEUE_URL,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: {
                    _token: chPromoCsrf(),
                    items: items,
                },
                timeout: 60000,
            }).done(function(resp) {
                chPromoToast(
                    'success',
                    (resp && resp.message)
                        || ('Queued ' + items.length + ' Push Prc job(s) — safe to refresh')
                );
                if (resp) {
                    setChPromoPushPrcProgress({
                        active: !!resp.active,
                        done: Number(resp.done_count) || 0,
                        total: Number(resp.total) || items.length,
                        ok: Number(resp.ok_count) || 0,
                        fail: Number(resp.fail_count) || 0,
                        pct: Number(resp.pct) || 0,
                        cancelable: !!resp.active,
                        title: 'Pushing',
                        msg: resp.message || '',
                    });
                }
                startChannelPushPrcPoll();
            }).fail(function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message)
                    || 'Could not queue Push Prc';
                chPromoToast('error', msg);
                setChPromoPushPrcProgress({ active: false, done: 0, total: 0, msg: msg });
            });
        }

        function cancelChannelPushPrcJob() {
            if (!confirm('Cancel remaining Push Prc jobs?')) return;
            $.ajax({
                url: CH_PROMO_PUSH_QUEUE_URL + '/cancel',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: { _token: chPromoCsrf() },
            }).done(function(resp) {
                chPromoToast('success', (resp && resp.message) || 'Push Prc cancelled');
                pollChannelPushPrcStatus();
            }).fail(function(xhr) {
                chPromoToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Cancel failed');
            });
        }

        /** Fallback for channels without background queue. */
        function runChannelPushPrcSequential(ready) {
            chPromoPushPrcCancel = false;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            let ok = 0;
            let fail = 0;
            let i = 0;
            const total = ready.length;
            const okSkus = [];
            setChPromoPushPrcProgress({
                active: true, done: 0, total: total, ok: 0, fail: 0,
                cancelable: true, title: 'Pushing',
                msg: 'Starting…',
            });

            function finish() {
                setChPromoPushPrcProgress({
                    active: false, done: total, total: total, ok: ok, fail: fail, pct: 100,
                    title: fail && !ok ? 'Push failed' : 'Pushed',
                    msg: ok + ' ok' + (fail ? (' · ' + fail + ' failed') : '')
                        + (chPromoPushPrcCancel ? ' (cancelled)' : ''),
                });
                if (typeof table !== 'undefined' && table) {
                    try { table.redraw(true); } catch (e) { /* ignore */ }
                }
                let toastMsg = 'Push Prc: ' + ok + ' ok' + (fail ? (', ' + fail + ' failed') : '');
                if (!chPromoCfg.pushPriceUrl) toastMsg += ' — Push not configured';
                chPromoToast(fail && !ok ? 'error' : 'success', toastMsg);
                if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                    && okSkus.length
                    && typeof window.shopifyB2cPullAfterPush === 'function') {
                    window.shopifyB2cPullAfterPush(okSkus);
                }
            }

            async function next() {
                if (chPromoPushPrcCancel || i >= ready.length) {
                    finish();
                    return;
                }
                const item = ready[i++];
                const d = item.row.getData();
                const sku = chPromoSku(d);
                const plan = item.plan || computeChannelPushPrcPlan(d);
                const listing = plan && plan.std > 0 ? plan.std : 0;
                const steps = chPromoPushPrcHasSaleCoupon() ? 2 : 1;
                function skuStepPct(stepDone) {
                    const per = 100 / total;
                    return Math.min(99, Math.round(((i - 1) + (stepDone / steps)) * per));
                }
                setChPromoPushPrcProgress({
                    active: true, done: i - 1, total: total, ok: ok, fail: fail,
                    pct: skuStepPct(0),
                    cancelable: true, title: 'Pushing',
                    msg: sku + (steps > 1 ? ' · 1/' + steps + ' listing price' : ' · pushing listing'),
                });
                if (!sku || !plan || !(listing > 0)) {
                    fail++;
                    item.row.update({ PUSH_PRC_STATUS: 'error' });
                    next();
                    return;
                }
                item.row.update({ PUSH_PRC_STATUS: 'processing' });
                applyChannelPushPrcToSpriceRow(item.row, plan, null);

                try {
                    await Promise.resolve(saveChannelPromoFields(sku, {
                        prmt_pct: plan.prmt,
                        cpn_pct: plan.cpn,
                        record_push_prc: 1,
                        push_prc_value: listing,
                    }));
                    if (!chPromoCfg.pushPriceUrl) {
                        throw new Error('Push not configured');
                    }
                    await Promise.resolve(pushChannelPriceAjax(sku, listing));
                    if (chPromoPushPrcHasSaleCoupon()) {
                        setChPromoPushPrcProgress({
                            active: true, done: i - 1, total: total, ok: ok, fail: fail,
                            pct: skuStepPct(1),
                            cancelable: true, title: 'Pushing',
                            msg: sku + ' · 2/2 coupon',
                        });
                        const stepErr = [];
                        const cpnRes = await syncEbay1CodedCoupon(sku, plan.cpn);
                        if (!cpnRes.ok) stepErr.push('Coupon: ' + (cpnRes.message || 'failed'));
                        if (stepErr.length) throw new Error(stepErr.join(' | '));
                        item.row.update({
                            PUSH_PRC_STATUS: 'pushed',
                            PUSH_PRC_VALUE: listing,
                            PUSH_CPN_STATUS: 'pushed',
                            PEF_COUPON_PCT: plan.cpn > 0 ? Math.round(plan.cpn) : 0,
                            PEF_COUPON_CODE: cpnRes.coupon_code || item.row.getData().PEF_COUPON_CODE,
                            coupon_code: cpnRes.coupon_code || item.row.getData().coupon_code,
                            PEF_COUPON_PROMOTION_ID: cpnRes.promotion_id || item.row.getData().PEF_COUPON_PROMOTION_ID,
                        });
                    } else {
                        item.row.update({ PUSH_PRC_STATUS: 'pushed', PUSH_PRC_VALUE: listing });
                    }
                    ok++;
                    okSkus.push(sku);
                } catch (e) {
                    item.row.update({ PUSH_PRC_STATUS: 'error' });
                    fail++;
                    const msg = (e && e.message)
                        || (e && e.responseJSON && e.responseJSON.message)
                        || 'Push failed';
                    if (total === 1) chPromoToast('error', sku + ': ' + msg);
                }
                setChPromoPushPrcProgress({
                    active: true, done: i, total: total, ok: ok, fail: fail,
                    pct: Math.min(100, Math.round((i / total) * 100)),
                    cancelable: true, title: 'Pushing',
                    msg: sku,
                });
                next();
            }
            next();
        }

        /** Page S PRC helpers (Dil-first). Used by Push Prc and the shared S PRC queue. */
        function chPromoPageDisplayedSprice(d) {
            if (!d) return 0;
            const names = [
                'shopifyB2bDisplayedSprice', 'shopifyB2cShownSprice',
                'ebayDisplayedSprice', 'ebay2DisplayedSprice', 'ebay3DisplayedSprice',
                'aeVisibleSprice', 'aePushablePrice', 'sheinVisibleSprice', 'neShownSprice',
                'macysDisplayedSprice', 'fbMpDisplayedSprice',
                'temuDisplayedSprice', 'frPushSprice', 'bestbuyDisplayedSprice',
                'wayfairRowSpriceForAlert', 'reverbRowSpriceForAlert',
                'tdDisplayedSprice', 'ppDisplayedSprice', 'ppPushPriceValue', 'ttDisplayedSprice',
                'dobaDisplayedSprice'
            ];
            for (let i = 0; i < names.length; i++) {
                const fn = (typeof window !== 'undefined') ? window[names[i]] : null;
                if (typeof fn !== 'function') continue;
                try {
                    const shown = Number(fn(d)) || 0;
                    if (shown > 0) return chPromoRound2(shown);
                } catch (e) { /* ignore */ }
            }
            return 0;
        }
        function chPromoPriceIsSprcDil(d, price) {
            if (!(price > 0) || typeof ebaySprcDilForRow !== 'function') return false;
            const dil = Number(ebaySprcDilForRow(d)) || 0;
            return dil > 0 && Math.abs(price - dil) < 0.005;
        }
        /**
         * What Push Prc sends. With both switches off this is the saved S PRC (a CVR-only price still wins when that rule is on).
         * With a switch on, it is the live rule price. Alibaba reads window.abPushPrice on /alibaba-analytics.
         */
        function chPromoPushSpriceAmount(d) {
            if (CHANNEL_PROMO_CHANNEL === 'alibaba') {
                if (typeof window.abPushPrice === 'function') {
                    const shown = Number(window.abPushPrice(d)) || 0;
                    if (shown > 0) return shown;
                }
            }
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') {
                const cvr = (typeof window.ebayCvrOnlyRowPrice === 'function') ? chPromoRound2(Number(window.ebayCvrOnlyRowPrice(d)) || 0) : 0;
                if (cvr > 0) return cvr;
                let saved = 0;
                if (d && d.SPRICE_SERVER != null && d.SPRICE_SERVER !== '') saved = parseFloat(d.SPRICE_SERVER) || 0;
                if (!(saved > 0)) saved = parseFloat(d && (d.SPRICE != null ? d.SPRICE : d.sprice)) || 0;
                return saved > 0 ? Math.round(saved * 100) / 100 : 0;
            }
            if (CHANNEL_PROMO_CHANNEL === 'alibaba') {
                const saved = parseFloat(d && (d.SPRICE != null ? d.SPRICE : d.sprice)) || 0;
                return saved > 0 ? Math.round(saved * 100) / 100 : 0;
            }
            return chPromoRuleSpriceAmount(d);
        }
        /** The S PRC rule price itself (the ON S PRC rule), before any channel-specific deduction. */
        function chPromoRuleSpriceAmount(d) {
            if (!d) return 0;
            // Sprc Dil and Std prc vs dil both OFF: no old rule price. Only the CVR Price Rule's own price (off Std Prc) is sent.
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'none') {
                return (typeof window.ebayCvrOnlyRowPrice === 'function') ? chPromoRound2(Number(window.ebayCvrOnlyRowPrice(d)) || 0) : 0;
            }
            // eBay 1 / 2 / 3 CVR Price Rule ON: Push Prc sends the very S PRC the cell shows (the rule's % is already in it).
            const cvrShownFn = CHANNEL_PROMO_CHANNEL === 'ebay1' ? window.ebayDisplayedSprice : (CHANNEL_PROMO_CHANNEL === 'ebay2' ? window.ebay2DisplayedSprice : (CHANNEL_PROMO_CHANNEL === 'ebay3' ? window.ebay3DisplayedSprice : null));
            if (typeof cvrShownFn === 'function' && typeof window.ebayCvrRuleIsOn === 'function' && window.ebayCvrRuleIsOn()) {
                const cvrShown = Number(cvrShownFn(d)) || 0;
                if (cvrShown > 0) return chPromoRound2(cvrShown);
            }
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil') {
                if (CHANNEL_PROMO_CHANNEL === 'shopify_b2b' && typeof window.shopifyB2bDisplayedSprice === 'function') {
                    const b2bShown = Number(window.shopifyB2bDisplayedSprice(d)) || 0;
                    return b2bShown > 0 ? chPromoRound2(b2bShown) : 0;
                }
                // eBay 1 / 2 / 3 with the CVR up / down rule hitting this SKU: send the S PRC the page shows (LMP cap, Std Prc maximum, then the rule).
                if (typeof window.ebayLmpCvrDiscPct === 'function' && Math.abs(Number(window.ebayLmpCvrDiscPct(d)) || 0) >= 0.01) {
                    const shownFnNames = ['ebayDisplayedSprice', 'ebay2DisplayedSprice', 'ebay3DisplayedSprice'];
                    for (let i = 0; i < shownFnNames.length; i++) {
                        const fn = window[shownFnNames[i]];
                        if (typeof fn !== 'function') continue;
                        const ruleShown = Number(fn(d)) || 0;
                        if (ruleShown > 0) return chPromoRound2(ruleShown);
                    }
                }
                if (typeof ebaySprcDilForRow === 'function') {
                    const dilShown = Number(ebaySprcDilForRow(d)) || 0;
                    return dilShown > 0 ? chPromoRound2(dilShown) : 0;
                }
            }
            if (typeof window.chStdPriceForRow === 'function') {
                const stdRule = Number(window.chStdPriceForRow(d)) || 0;
                if (stdRule > 0) return chPromoRound2(stdRule);
            }
            const shownFns = [
                typeof ebayDisplayedSprice === 'function' ? ebayDisplayedSprice : null,
                typeof ebay2DisplayedSprice === 'function' ? ebay2DisplayedSprice : null,
                typeof ebay3DisplayedSprice === 'function' ? ebay3DisplayedSprice : null,
                typeof chPromoPageDisplayedSprice === 'function' ? chPromoPageDisplayedSprice : null,
            ];
            for (let i = 0; i < shownFns.length; i++) {
                if (!shownFns[i]) continue;
                const shown = Number(shownFns[i](d)) || 0;
                if (shown > 0 && !chPromoPriceIsSprcDil(d, shown)) return chPromoRound2(shown);
            }
            let p = chPromoGetSprice(d);
            if (chPromoPriceIsSprcDil(d, p)) p = 0;
            p = chPromoRound2(p);
            if (p > 0 && chPromoShouldCapSpriceToLmp(d)) {
                if (typeof chPromoCapSpriceToLmp === 'function') {
                    p = chPromoCapSpriceToLmp(d, p);
                } else if (window.SpriceLmpCap) {
                    const cap = SpriceLmpCap.apply(d, p);
                    if (cap && cap.shown > 0) p = chPromoRound2(cap.shown);
                }
            }
            return p > 0 ? p : 0;
        }

        function chPromoQueueSpricePushes(ready) {
            const items = [];
            (ready || []).forEach(function(r) {
                const d = r.row.getData();
                const sku = chPromoSku(d);
                const price = r.price > 0 ? chPromoRound2(r.price) : chPromoPushSpriceAmount(d);
                if (!sku || !(price > 0)) return;
                const patch = {
                    PUSH_PRC_STATUS: 'processing',
                    SPRICE_STATUS: 'queued',
                    push_prc: 'processing',
                    PUSH_PRC_VALUE: price,
                };
                if (typeof window.chPushSafeRowUpdate === 'function') {
                    window.chPushSafeRowUpdate(r.row, patch);
                } else {
                    try {
                        const d = r.row.getData();
                        if (d) Object.assign(d, patch);
                    } catch (e) { /* ignore */ }
                }
                chPromoRefreshPushCell(r.row, 'push_prc', '.ch-promo-push-prc-btn', 'PUSH_PRC_STATUS', 'Pushing S PRC…');
                items.push({ sku: sku, price: price, row: r.row });
            });
            if (!items.length) {
                chPromoToast('error', 'S PRC required');
                return false;
            }
            if (typeof enqueueChannelPushSpriceClient === 'function') {
                const n = enqueueChannelPushSpriceClient(items, { force: true });
                if (n > 0) return true;
                if (window._chPushSpriceLiveAllowed === false) return false;
            }
            if (typeof enqueueChannelPushSprice === 'function') {
                enqueueChannelPushSprice(items, { exclusive: true, immediate: true });
                return true;
            }
            chPromoToast('error', 'S PRC push is not available');
            return false;
        }

        function pushChannelStdPrcWithPromos($btn, row) {
            const selected = collectChPromoSelectedRows();
            const clickedKey = chPromoSkuKey(chPromoSku(row.getData()));
            const clickedSelected = selected.some(function(t) {
                return chPromoSkuKey(chPromoSku(t.d)) === clickedKey;
            });
            if (selected.length > 1 && clickedSelected) {
                bulkPushChannelPrcSelected();
                return;
            }

            const d = row.getData();
            const sku = chPromoSku(d);
            const price = chPromoPushSpriceAmount(d);
            if (!sku || !(price > 0)) {
                chPromoToast('error', 'S PRC required — Push Prc sends S PRC to the live listing');
                return;
            }
            if (!confirm('Push S PRC $' + price.toFixed(2) + ' to ' + ((chPromoCfg && chPromoCfg.label) || 'the listing') + ' for ' + sku + '?')) {
                return;
            }
            chPromoQueueSpricePushes([{ row: row, price: price }]);
        }

        function bulkPushChannelPrcSelected() {
            if (typeof table === 'undefined' || !table) {
                chPromoToast('error', 'Load data first');
                return;
            }
            const targets = collectChPromoSelectedRows();
            if (!targets.length) {
                chPromoToast('error', 'Select one or more SKUs first');
                return;
            }
            const ready = [];
            targets.forEach(function(t) {
                const price = chPromoPushSpriceAmount(t.row.getData());
                if (price > 0) ready.push({ row: t.row, price: price });
            });
            const skipped = targets.length - ready.length;
            if (!ready.length) {
                chPromoToast('error', 'Selected SKUs need S PRC');
                return;
            }
            if (!confirm(
                'Push S PRC to ' + ((chPromoCfg && chPromoCfg.label) || 'the listing') + ' for ' + ready.length + ' selected SKU(s)?'
                + (skipped ? ('\n(' + skipped + ' skipped — no S PRC)') : '')
            )) return;
            chPromoQueueSpricePushes(ready);
        }

        /**
         * Manual S PRC push (toolbar "Push Prc" button, always visible).
         *  - SKUs selected    -> pushes the selected SKUs.
         *  - nothing selected -> pushes ALL SKUs in the current view (respects the active filters/search), after a stronger confirm.
         * Pushes the S PRC each SKU shows in the grid (chPromoPushSpriceAmount: rules, CVR price rule, LMP cap already applied)
         * through the same S PRC queue as the Push Prc column (always sent, even when Price already equals S PRC).
         * Skipped: no S PRC, INV = 0. The queue still drops negative-SNROI rows and warns about them.
         */
        function bulkPushChannelSpriceManual() {
            if (typeof table === 'undefined' || !table) {
                chPromoToast('error', 'Load data first');
                return;
            }
            let targets = collectChPromoSelectedRows();
            const pushAll = !targets.length;
            if (pushAll) targets = collectChPromoVisibleRows();
            if (!targets.length) {
                chPromoToast('error', 'No SKUs to push');
                return;
            }
            const ready = [];
            let noInv = 0;
            let noSprice = 0;
            targets.forEach(function(t) {
                const d = t.row.getData();
                if (!(chPromoInv(d) > 0)) {
                    noInv++;
                    return;
                }
                const price = chPromoPushSpriceAmount(d);
                if (!(price > 0)) {
                    noSprice++;
                    return;
                }
                ready.push({ row: t.row, price: price });
            });
            if (!ready.length) {
                const why = [];
                if (noSprice) why.push(noSprice + ' with no S PRC');
                if (noInv) why.push(noInv + ' with INV = 0');
                chPromoToast('error', 'Nothing to push (' + (why.join(', ') || 'no eligible SKUs') + ')');
                return;
            }
            const label = (chPromoCfg && chPromoCfg.label) || 'the listing';
            const skippedLines = [];
            if (noSprice) skippedLines.push(noSprice + ' skipped: no S PRC');
            if (noInv) skippedLines.push(noInv + ' skipped: INV = 0');
            if (!confirm(
                (pushAll
                    ? ('Nothing is selected, so this will push ALL ' + ready.length + ' SKU(s) in the current view to ' + label + '.\n\nContinue?')
                    : ('Push S PRC to ' + label + ' for ' + ready.length + ' selected SKU(s)?'))
                + (skippedLines.length ? ('\n\n' + skippedLines.join('\n')) : '')
                + '\n\nPushes the S PRC shown in the grid, even if Price already equals it. Runs in the background.'
            )) return;
            chPromoQueueSpricePushes(ready);
        }
        window.bulkPushChannelSpriceManual = bulkPushChannelSpriceManual;
        $(document).off('click.chmanualsprc', '#ch-manual-sprice-push-btn')
            .on('click.chmanualsprc', '#ch-manual-sprice-push-btn', function(e) {
                e.preventDefault();
                bulkPushChannelSpriceManual();
            });

        function clearAndAutopopulateChannelSprice() {
            if (typeof table === 'undefined' || !table) {
                chPromoToast('error', 'Load data first');
                return;
            }
            let targets = collectChPromoSelectedRows();
            let scopeLabel = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                scopeLabel = 'all visible';
            }
            let skippedInv = 0;
            const ready = targets.filter(function(t) {
                if (chPromoInv(t.d) === 0) {
                    skippedInv++;
                    return false;
                }
                const plan = computeChannelPushPrcPlan(t.d);
                return plan && plan.std > 0;
            });
            if (!ready.length) {
                chPromoToast(
                    'error',
                    skippedInv
                        ? 'No rows to refill (skipped ' + skippedInv + ' with INV = 0)'
                        : 'No rows with Std Prc to refill'
                );
                return;
            }
            const temuCombo = chPromoPrmtCpnComboEnabled();
            const reverbCombo = chPromoReverbComboEnabled();
            if (!confirm(
                'Clear S PRC and refill for ' + ready.length + ' ' + scopeLabel + ' SKU(s)?'
                + (skippedInv ? ('\n(Skip ' + skippedInv + ' with INV = 0)') : '')
                + '\n\nFormula (no marketplace push):\n'
                + (temuCombo || chPromoEbayStdMinusPrmtCpnEnabled()
                    ? 'S PRC = Std × (1 − (PRMT% + CPN%)/100)\n'
                    : (reverbCombo
                        ? 'S PRC = Std × (1 − (PRMT% + 0 Sold PRMT%)/100)\n'
                        : 'S PRC = Std × (1 − PRMT%/100)\n'))
                + 'If no discount → S PRC = Std'
            )) return;

            const $btn = $('#ch-promo-sprice-recalc-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>…');

            ready.forEach(function(t) {
                t.row.update(Object.assign({
                    SGPFT: 0,
                    'Spft%': 0,
                    SROI: 0,
                    SGROI: 0,
                    has_custom_sprice: false,
                    SPRICE_STATUS: null,
                }, chPromoSpricePatch(0)));
            });
            if (table) table.redraw(true);

            let ok = 0;
            let fail = 0;
            let i = 0;
            function next() {
                if (i >= ready.length) {
                    $btn.prop('disabled', false).html(html);
                    if (table) table.redraw(true);
                    chPromoToast(
                        fail && !ok ? 'error' : 'success',
                        'sprice ?: '
                            + ok + ' filled'
                            + (fail ? (', ' + fail + ' failed') : '')
                            + (skippedInv ? (', ' + skippedInv + ' skipped INV=0') : '')
                    );
                    return;
                }
                const item = ready[i++];
                const rowData = item.row.getData();
                const plan = computeChannelPushPrcPlan(rowData);
                $btn.html('<i class="fas fa-spinner fa-spin"></i> ' + i + '/' + ready.length);
                const fill = chPromoResolveTemuSprice(rowData, chPromoFloorShopifySpriceToAmz(rowData, (chPromoTemuZeroSoldOwnsSprice(rowData) || chPromoKeepZeroSoldPrcSprice(rowData))
                    ? (chPromoZeroSoldRuleSprice(rowData) || chPromoGetSprice(rowData) || 0)
                    : (chPromoPrmtCpnComboEnabled()
                        ? (chPromoTemuSpriceFromStdPrmtCpn(rowData) || 0)
                        : (chPromoReverbComboEnabled()
                            ? (chPromoReverbSpriceFromStdBothPrmt(rowData) || 0)
                            : (chPromoEbayStdMinusPrmtCpnEnabled()
                                ? (chPromoSpriceFromStdTPromo(rowData) || 0)
                                : chPromoPlanSaleSprice(plan))))));
                if (!plan || !(fill > 0)) {
                    fail++;
                    next();
                    return;
                }
                const sku = chPromoSku(item.d);
                const persistFill = function(saveRes) {
                    const refillPatch = {
                        prmt_pct: String(plan.prmt),
                        cpn_pct: String(plan.cpn),
                        _prmt_pct_applied: plan.prmt,
                        _cpn_pct_applied: plan.cpn,
                    };
                    if (chPromoReverbComboEnabled()) {
                        refillPatch.zero_sold_prmt = plan.zeroSold != null ? String(plan.zeroSold) : '';
                        refillPatch._zero_sold_prmt_applied = plan.zeroSold || 0;
                    }
                    item.row.update(Object.assign(refillPatch, chPromoSpricePatch(fill)));
                    if (saveRes && (saveRes.sgpft_percent !== undefined || saveRes.sgprft_percent !== undefined || saveRes.sroi_percent !== undefined)) {
                        item.row.update({
                            SGPFT: saveRes.sgpft_percent,
                            'Spft%': saveRes.spft_percent,
                            SPFT: saveRes.spft_percent,
                            SNPFT: saveRes.spft_percent,
                            SROI: saveRes.sroi_percent,
                            SGROI: saveRes.sgroi_percent,
                            SNROI: saveRes.snroi_percent,
                            sroi_percent: saveRes.sroi_percent,
                            sgprft_percent: saveRes.sgprft_percent != null ? saveRes.sgprft_percent : saveRes.sgpft_percent,
                            spft_percent: saveRes.spft_percent,
                        });
                    }
                    if (typeof applyTemuSpriceRelatedToRow === 'function') {
                        applyTemuSpriceRelatedToRow(item.row, fill, saveRes);
                    } else {
                        try { item.row.reformat(); } catch (e) { /* ignore */ }
                    }
                    const promoSave = { prmt_pct: plan.prmt, cpn_pct: plan.cpn };
                    if (chPromoReverbComboEnabled()) promoSave.zero_sold_prmt = plan.zeroSold || 0;
                    saveChannelPromoFields(sku, promoSave).always(function() {
                        ok++;
                        next();
                    });
                };
                const persistFail = function() {
                    item.row.update(chPromoSpricePatch(fill));
                    if (typeof applyTemuSpriceRelatedToRow === 'function') {
                        applyTemuSpriceRelatedToRow(item.row, fill, null);
                    }
                    fail++;
                    next();
                };
                const extra = { row: item.row, sku: sku };
                if (chPromoShouldPersistClearThenSprice()) {
                    chPromoPersistClearThenSprice(item.row, fill, true, extra).then(persistFill, persistFail);
                } else {
                    saveChannelSprice(sku, fill, true, extra).done(persistFill).fail(persistFail);
                }
            }
            next();
        }

        function postChannelEndPromo(url, confirmText, $trigger) {
            if (!confirm(confirmText)) return;
            const $btn = $trigger && $trigger.length ? $trigger : $();
            const html = $btn.html();
            $btn.prop('disabled', true);
            $.ajax({
                url: url,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: { _token: chPromoCsrf() },
            }).done(function(res) {
                chPromoToast((res && res.success) ? 'success' : 'error', (res && res.message) || 'Done');
            }).fail(function(xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Request failed';
                chPromoToast('error', msg);
            }).always(function() {
                if ($btn.length) $btn.prop('disabled', false).html(html);
            });
        }

        function endAllChannelSales() {
            postChannelEndPromo(
                '/channel-end-sales/' + encodeURIComponent(CHANNEL_PROMO_CHANNEL),
                'End ALL active markdown sale events on ' + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL)
                    + '?\n\nThis sets each sale endDate to now. Listings return to list price.\nNo S PRC or marketplace price push.',
                $('#ch-promo-prmt-menu-btn')
            );
        }

        function endAllChannelCoupons() {
            postChannelEndPromo(
                '/channel-end-coupons/' + encodeURIComponent(CHANNEL_PROMO_CHANNEL),
                'End ALL active coded coupons on ' + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL)
                    + '?\n\nThis pauses every running coupon. No S PRC or marketplace price push.',
                $('#ch-promo-cpn-menu-btn')
            );
        }

        function chPromoEbayStdMinusPrmtCpnEnabled() {
            return true;
        }
        /** Dil→PRMT / CVR→CPN Apply: gate to sold > 0 (eBay E L30, AliExpress / Shein AL30). */
        /** Dil→PRMT Apply covers the whole table (no E L30 / sold > 0 gate). CVR→CPN still uses chPromoSaleGatedApply(). */
        function chPromoDilPrmtSaleGated() {
            return false;
        }
        function chPromoSaleGatedApply() {
            return true;
        }

        /** True when this channel must not copy Amazon Std onto S PRC / Price with no promo. */
        function chPromoKeepLivePriceWhenNoPromo() {
            return typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel();
        }

        /**
         * S PRC = Std × (1 − (PRMT% + CPN%)/100).
         * If both % are 0: eBay-style channels use Std; AliExpress keeps the live listing Price
         * (Std is Amazon's shared list price — do not overwrite AE Price when no promo/coupon exists).
         */
        function chPromoSpriceFromStdTPromo(d, extra) {
            extra = extra || {};
            const finish = function(p) {
                if (!(p >= 0.01)) return 0;
                let out = (extra.skip_lmp_cap || chPromoIsFairePromoChannel())
                    ? chPromoRound2(p)
                    : chPromoCapSpriceToLmp(d, p, extra);
                if (!extra.skip_amz_floor) out = chPromoFloorShopifySpriceToAmz(d, out);
                return chPromoRoundChannelSprice(out);
            };
            if (typeof chPromoZeroSoldRuleSprice === 'function') {
                const zeroSold = chPromoZeroSoldRuleSprice(d);
                if (zeroSold > 0) return finish(zeroSold);
            }
            // AliExpress 0-sold: discount Std (not live Price) so SROI ≈ Target ROI%.
            let price = 0;
            if (typeof chPromoAeZeroSoldStdSprice === 'function') {
                const fromStd = chPromoAeZeroSoldStdSprice(d);
                if (fromStd > 0) price = fromStd;
            }
            if (!(price > 0)) {
                const t = Math.min(99.99, Math.max(0, chPromoTPromoPct(d)));
                if (t > 0) {
                    const std = chPromoStdBase(d);
                    if (std > 0) {
                        price = chPromoRound2(std * (1 - t / 100));
                    } else if (chPromoKeepLivePriceWhenNoPromo()) {
                        const live = chPromoPrice(d) || chPromoGetSprice(d);
                        if (!(live > 0)) return 0;
                        price = chPromoRound2(live * (1 - t / 100));
                    } else {
                        return 0;
                    }
                } else if (chPromoKeepLivePriceWhenNoPromo()) {
                    const live = chPromoPrice(d);
                    if (live > 0) price = chPromoRound2(live);
                    else {
                        const existing = chPromoGetSprice(d);
                        price = existing > 0 ? chPromoRound2(existing) : 0;
                    }
                } else {
                    const std = chPromoStdBase(d);
                    if (!(std > 0)) return 0;
                    price = chPromoRound2(std);
                }
            }
            return finish(price);
        }

        /** Recalc S PRC from current Std / PRMT% / cvr%. AliExpress with no promo keeps live Price. */
        function applyChannelSpriceFromStdChange(row, opts) {
            if (window.CH_STD_SERVER_OWNED === true) return;
            opts = opts || {};
            if (!chPromoEbayStdMinusPrmtCpnEnabled() || !row) return null;
            const d = row.getData();
            if (!chPromoIsChildRow(d)) return null;
            const zeroSold = typeof chPromoZeroSoldRuleSprice === 'function' ? chPromoZeroSoldRuleSprice(d) : 0;
            const start = zeroSold > 0
                ? zeroSold
                : (chPromoUsesPrmtCpnDiscountedStart()
                    ? chPromoTemuDiscountedStart(d)
                    : chPromoFloorShopifySpriceToAmz(d, chPromoSpriceFromStdTPromo(d)));
            let fill = zeroSold > 0
                ? zeroSold
                : chPromoResolveTemuSprice(d, start, { use_passed_as_discounted: start > 0 });
            if (fill > 0) fill = chPromoFinalSpriceToSave(d, fill);
            const sku = chPromoSku(d);
            if (!sku || !(fill > 0)) return null;
            const current = chPromoRound2(chPromoGetSprice(d));
            const hadValue = current > 0;
            if (hadValue && current === fill && opts.persist === false) return null;
            if (chPromoShouldPersistClearThenSprice() && opts.persist !== false
                && !chPromoSkipPersistSpriceZero()) {
                row.update(chPromoSpricePatch(0));
            } else {
                row.update(chPromoSpricePatch(fill));
            }
            try { row.reformat(); } catch (e) { /* ignore */ }
            if (opts.persist === false) return { sku: sku, price: fill, row: row };
            const live = chPromoLivePrice(d);
            let alreadyLive = live > 0 && chPromoNearlyEqual(fill, live);
            if (chPromoIsTemuPromoChannel() && typeof temuListingNeedsPush === 'function') {
                alreadyLive = !temuListingNeedsPush(d, fill);
            }
            if (hadValue && current === fill && alreadyLive) return { sku: sku, price: fill, row: row };
            const extra = {
                skip_push: opts.skip_push === true || alreadyLive,
                queue_push: opts.skip_push !== true && !alreadyLive
                    && (typeof chPromoPageReloadPushAllowed !== 'function' || chPromoPageReloadPushAllowed()),
                row: row,
                sku: sku,
            };
            if (chPromoShouldPersistClearThenSprice()) {
                if (!chPromoSkipPersistSpriceZero()) row.update(chPromoSpricePatch(0));
                chPromoPersistClearThenSprice(row, fill, true, extra).then(function(saveRes) {
                    chPromoApplySpriceSavePatch(row, fill, saveRes);
                }).catch(function() {
                    chPromoApplySpriceSavePatch(row, fill, null);
                });
            } else {
                saveChannelSprice(sku, fill, true, extra).done(function(saveRes) {
                    chPromoApplySpriceSavePatch(row, fill, saveRes);
                }).fail(function() {
                    chPromoApplySpriceSavePatch(row, fill, null);
                });
            }
            return { sku: sku, price: fill, row: row };
        }

        function chPromoSpriceFromStdPrmtCpnWith(d, override) {
            override = override || {};
            const tmp = Object.assign({}, d);
            if (override.prmt != null) {
                tmp.prmt_pct = override.prmt;
                tmp._prmt_pct_applied = override.prmt;
            }
            if (override.cpn != null) {
                tmp.cpn_pct = override.cpn;
                tmp._cpn_pct_applied = override.cpn;
            }
            return chPromoSpriceFromStdTPromo(tmp);
        }

        let chPromoEbaySpriceAutoBusy = false;
        /** Fill / correct S PRC from Std − PRMT% − CPN%. AliExpress with both % 0 keeps live Price. */
        function autopopulateEbaySpriceFromStdPrmtCpn(opts) {
            opts = opts || {};
            if (window.CH_STD_SERVER_OWNED === true) return;
            if (!chPromoEbayStdMinusPrmtCpnEnabled()) return;
            if (typeof table === 'undefined' || !table) return;
            if (chPromoEbaySpriceAutoBusy) return;
            const persist = opts.persist !== false;
            const silent = opts.silent !== false;
            const overwrite = opts.overwrite !== false;
            const forceSkipPush = opts.skip_push === true;
            const jobs = [];
            const blocked = typeof table.blockRedraw === 'function';
            if (blocked) table.blockRedraw();
            const queuedKeys = new Set();
            const livePushOn = window._chPushSpriceLiveAllowed !== false;
            function considerRow(row, d) {
                if (!chPromoIsChildRow(d)) return;
                if (chPromoIsEndedListing(d)) return;
                const sku = chPromoSku(d);
                const key = chPromoSkuKey(sku);
                if (!sku || !key || queuedKeys.has(key)) return;
                const zeroSold = typeof chPromoZeroSoldRuleSprice === 'function' ? chPromoZeroSoldRuleSprice(d) : 0;
                const dilSgroi = (!zeroSold && typeof chPromoDilSgroiRuleSprice === 'function')
                    ? chPromoDilSgroiRuleSprice(d)
                    : 0;
                const start = zeroSold > 0
                    ? zeroSold
                    : (dilSgroi > 0
                        ? dilSgroi
                        : (chPromoUsesPrmtCpnDiscountedStart()
                            ? chPromoTemuDiscountedStart(d)
                            : chPromoFloorShopifySpriceToAmz(d, chPromoSpriceFromStdTPromo(d))));
                const fill = (zeroSold > 0 || dilSgroi > 0)
                    ? (zeroSold > 0 ? zeroSold : dilSgroi)
                    : chPromoResolveTemuSprice(d, start, { use_passed_as_discounted: start > 0 });
                if (!(fill > 0)) return;
                const finalFill = (typeof chPromoFinalSpriceToSave === 'function')
                    ? chPromoFinalSpriceToSave(d, fill)
                    : fill;
                const current = chPromoGetSprice(d);
                const live = chPromoLivePrice(d);
                const prmt = chPromoEbayPrmtUsed(d);
                const cpn = chPromoEbayCpnUsed(d);
                const needsFill = !!opts.force
                    || !(current > 0)
                    || (overwrite && !chPromoNearlyEqual(current, finalFill));
                const needsPush = !forceSkipPush && livePushOn && current > 0 && live > 0 && (
                    (chPromoIsTemuPromoChannel() && typeof temuListingNeedsPush === 'function')
                        ? temuListingNeedsPush(d, current)
                        : !chPromoNearlyEqual(current, live)
                );
                if (!needsFill && !needsPush) return;
                queuedKeys.add(key);
                const patch = Object.assign(chPromoSpricePatch(finalFill), {
                    prmt_pct: String(prmt),
                    _prmt_pct_applied: prmt,
                    cpn_pct: String(cpn),
                    _cpn_pct_applied: cpn,
                });
                if (!livePushOn) patch['eBay Price'] = finalFill;
                if (row && typeof row.update === 'function') {
                    row.update(patch);
                } else if (d) {
                    Object.assign(d, patch);
                }
                chPromoPatchDatasetSprice(sku, patch);
                jobs.push({
                    row: row || null,
                    sku: sku,
                    price: finalFill,
                    prmt: prmt,
                    cpn: cpn,
                    skip_push: !needsPush,
                });
            }
            try {
                chPromoEachTableRow(function(row, d) { considerRow(row, d); });
                const extra = chPromoPromoDataset();
                if (extra.length) {
                    const rowBySku = {};
                    chPromoEachTableRow(function(row, d) {
                        const k = chPromoSkuKey(chPromoSku(d));
                        if (k) rowBySku[k] = row;
                    });
                    extra.forEach(function(d) {
                        considerRow(rowBySku[chPromoSkuKey(chPromoSku(d))] || null, d);
                    });
                }
            } finally {
                if (blocked) table.restoreRedraw();
            }
            if (!jobs.length) return;
            try { table.redraw(true); } catch (e) { /* ignore */ }
            if (typeof updateSummary === 'function') {
                try { updateSummary(); } catch (e) { /* ignore */ }
            }
            if (!persist) {
                if (!silent) chPromoToast('success', 'S PRC = Std − PRMT% − CPN% → ' + jobs.length + ' SKU(s)');
                return;
            }
            chPromoEbaySpriceAutoBusy = true;
            const pushCount = jobs.filter(function(j) { return !j.skip_push; }).length;
            if (chPromoIsTemuPromoChannel() && typeof enqueueTemuListingPushAfterSave === 'function') {
                jobs.filter(function(j) { return !j.skip_push; }).forEach(function(j) {
                    enqueueTemuListingPushAfterSave(j.sku, j.price, j.row);
                });
            } else if (livePushOn && pushCount && typeof enqueueChannelPushSprice === 'function') {
                enqueueChannelPushSprice(
                    jobs.filter(function(j) { return !j.skip_push; })
                        .map(function(j) { return { sku: j.sku, price: j.price }; }),
                    { silent: true }
                );
            }
            const conc = pushCount ? 3 : ((CHANNEL_PROMO_CHANNEL === 'ebay3') ? 12 : 8);
            if (pushCount && silent) {
                chPromoToast('success', 'S PRC queued: ' + pushCount + ' SKU(s) — page close OK');
            }
            chPromoMapLimit(jobs, conc, async function(job) {
                try {
                    const extra = {
                        skip_push: true,
                        queue_push: false,
                        row: job.row,
                        sku: job.sku,
                        prmt_pct: job.prmt,
                        cpn_pct: job.cpn,
                    };
                    let saveRes;
                    if (chPromoShouldPersistClearThenSprice()) {
                        extra.rowData = job.row && typeof job.row.getData === 'function' ? job.row.getData() : extra.rowData;
                        saveRes = await chPromoPersistClearThenSprice(job.row, job.price, true, extra);
                    } else if (job.row) {
                        saveRes = await Promise.resolve(saveChannelSpriceAndPromo(job.row, job.price, true, extra));
                    } else {
                        await Promise.resolve(saveChannelPromoFields(job.sku, {
                            prmt_pct: job.prmt,
                            cpn_pct: job.cpn,
                        })).catch(function() { /* still save S PRC */ });
                        saveRes = await Promise.resolve(saveChannelSprice(job.sku, job.price, true, extra));
                    }
                    chPromoApplySpriceSavePatch(job.row, job.price, saveRes, job.sku);
                } catch (e) {
                    chPromoApplySpriceSavePatch(job.row, job.price, null, job.sku);
                }
            }).then(function() {
                chPromoEbaySpriceAutoBusy = false;
                if (!silent) {
                    chPromoToast('success', 'S PRC = Std − PRMT% − CPN% → ' + jobs.length + ' SKU(s)');
                } else if (pushCount) {
                    chPromoToast('success', 'S PRC queued for ' + pushCount + ' SKU(s) — page close OK');
                } else if (jobs.length) {
                    chPromoToast(
                        'success',
                        window._chPushSpriceLiveAllowed === false
                            ? ('S PRC saved for ' + jobs.length + ' SKU(s) — local Price matched (eBay not revised)')
                            : ('S PRC saved for ' + jobs.length + ' SKU(s)')
                    );
                }
                try { if (typeof table !== 'undefined' && table) table.redraw(true); } catch (e) { /* ignore */ }
                if (typeof updateSummary === 'function') updateSummary();
            }).catch(function() {
                chPromoEbaySpriceAutoBusy = false;
            });
        }

        let chPromoEbaySpriceRulesReady = {
            dil: !!CHANNEL_PROMO_HIDE_DIL_PRMT,
            cvr: !!CHANNEL_PROMO_HIDE_CVR_CPN,
            zeroSold: !CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE,
        };
        /**
         * A page that prices clearance SKUs from the Clearance Target NROI% (CH_CLEARANCE_KEEPS_RULES) must not queue a push
         * before the clearance list is loaded: until then every clearance SKU is priced by the normal rule, shows blue,
         * is pushed at that price, and flips to the clearance price once the list arrives.
         */
        let chPromoClearanceWaitGaveUp = false;
        function chPromoClearanceListReady() {
            if (window.CH_CLEARANCE_KEEPS_RULES !== true || chPromoClearanceWaitGaveUp) return true;
            if (typeof window.chStdClearanceReady !== 'function') return true;
            return !!window.chStdClearanceReady();
        }
        setTimeout(function chPromoWaitForClearanceList(tries) {
            if (window.CH_CLEARANCE_KEEPS_RULES !== true) return;
            if (typeof window.chStdLoadClearance === 'function') {
                window.chStdLoadClearance().always(function() {
                    if (typeof chPromoTryQueueAfterSlabs === 'function') chPromoTryQueueAfterSlabs();
                });
                return;
            }
            if ((tries || 0) < 40) setTimeout(function() { chPromoWaitForClearanceList((tries || 0) + 1); }, 250);
        }, 0);
        function chPromoEbaySpriceSlabsReady() {
            return chPromoClearanceListReady()
                && !!chPromoEbaySpriceRulesReady.dil
                && (!!CHANNEL_PROMO_HIDE_CVR_CPN || !!chPromoEbaySpriceRulesReady.cvr)
                && (!CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE || !!chPromoEbaySpriceRulesReady.zeroSold);
        }
        window.chPromoEbaySpriceSlabsReady = chPromoEbaySpriceSlabsReady;
        function chPromoMarkEbaySpriceRuleReady(kind) {
            if (kind === 'dil') chPromoEbaySpriceRulesReady.dil = true;
            if (kind === 'cvr') chPromoEbaySpriceRulesReady.cvr = true;
            if (kind === 'zeroSold') chPromoEbaySpriceRulesReady.zeroSold = true;
            chPromoTryQueueAfterSlabs();
        }
        setTimeout(function() {
            if (chPromoEbaySpriceSlabsReady()) return;
            // The clearance list is a single request: after 4 s stop waiting for it so a dead endpoint cannot block pushes forever.
            chPromoClearanceWaitGaveUp = true;
            chPromoEbaySpriceRulesReady.dil = true;
            chPromoEbaySpriceRulesReady.cvr = true;
            chPromoEbaySpriceRulesReady.zeroSold = true;
            chPromoTryQueueAfterSlabs();
        }, 4000);
        /** Calc + store S PRC after Dil/CVR slabs load (Amazon-style). Live push stays off on local. */
        /** Wayfair: pushes are allowed only while a "Push now" run is active (see chPromoStartManualPush). */
        let chPromoManualPushUntil = 0;
        function chPromoPageReloadPushAllowed() {
            if (Date.now() < chPromoManualPushUntil) return true;
            return chPromoPageReloadPushEnabled !== false;
        }
        window.chPromoPageReloadPushAllowed = chPromoPageReloadPushAllowed;
        /** Lets a manual push button run even while "Push on reload" is Off. ms = 0 closes the window again. */
        window.chPromoAllowManualPush = function(ms) {
            chPromoManualPushUntil = ms > 0 ? Date.now() + ms : 0;
        };
        function chPromoStartManualPush() {
            const $btn = $('#ch-promo-manual-push-btn');
            if (!$btn.length || $btn.prop('disabled')) return;
            const tbl = chPromoSafeTable();
            if (typeof window.scanAndQueueChannelPushSprice !== 'function' || (!tbl && !(window.allTableData && window.allTableData.length))) {
                if (typeof chPromoToast === 'function') chPromoToast('error', 'Table is still loading. Try again in a moment.');
                return;
            }
            if (!confirm('Push every S PRC that differs from the current Price now?')) return;
            const startedAt = Date.now();
            chPromoManualPushUntil = startedAt + 10 * 60 * 1000;
            window._chPushSpriceLeftoverPasses = 0;
            $btn.prop('disabled', true);
            window.scanAndQueueChannelPushSprice(tbl, { catalog: true, once: false, silent: false });
            // Pushing is allowed only for this run: close the window once the progress bar goes idle.
            const timer = setInterval(function() {
                const busy = $('#ch-promo-reload-push-progress').hasClass('is-busy');
                if ((!busy && Date.now() - startedAt > 15000) || Date.now() > chPromoManualPushUntil) {
                    clearInterval(timer);
                    chPromoManualPushUntil = 0;
                    $btn.prop('disabled', false);
                }
            }, 1000);
        }
        $(document).on('click', '#ch-promo-manual-push-btn', chPromoStartManualPush);
        function syncChPromoReloadPushSwitchUi() {
            const on = chPromoPageReloadPushAllowed();
            const $wrap = $('#ch-promo-reload-push-wrap');
            const $sw = $('#ch-promo-reload-push-switch');
            $wrap.toggleClass('is-off', !on);
            $('#ch-promo-reload-push-label').text(on ? 'On' : 'Off');
            if ($sw.length && $sw.prop('checked') !== on) $sw.prop('checked', on);
        }
        function saveChPromoPageReloadPush(enabled) {
            chPromoPageReloadPushEnabled = !!enabled;
            syncChPromoReloadPushSwitchUi();
            return $.ajax({
                url: CH_PROMO_RULES_BASE + '/page-reload-push',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': chPromoCsrf(), 'Accept': 'application/json' },
                data: { _token: chPromoCsrf(), enabled: enabled ? 1 : 0 },
            });
        }
        function chPromoSafeTable() {
            try {
                if (typeof table !== 'undefined' && table) return table;
            } catch (e) { /* TDZ before let table */ }
            return (typeof window !== 'undefined' && window.table) ? window.table : null;
        }
        function chPromoEbayBlueFn() {
            if (CHANNEL_PROMO_CHANNEL === 'ebay2') return window.ebay2HasBlueTriangle;
            if (CHANNEL_PROMO_CHANNEL === 'ebay3') return window.ebay3HasBlueTriangle;
            return window.ebay1HasBlueTriangle;
        }
        function chPromoEbayBlueCount() {
            const fn = chPromoEbayBlueFn();
            if (typeof fn !== 'function') return -1;
            let rows = (window.allTableData && window.allTableData.length)
                ? window.allTableData
                : [];
            if (!rows.length) {
                const tbl = chPromoSafeTable();
                if (tbl && typeof tbl.getData === 'function') {
                    try { rows = tbl.getData() || []; } catch (e) { rows = []; }
                }
            }
            if (!rows.length) return -1;
            let n = 0;
            rows.forEach(function(d) { if (fn(d)) n++; });
            return n;
        }
        function chPromoEbayBlueRowsReady() {
            const extraN = (window.allTableData && window.allTableData.length) || 0;
            const tbl = chPromoSafeTable();
            const n = (tbl && typeof tbl.getDataCount === 'function') ? tbl.getDataCount() : 0;
            return (n > 0 || extraN > 0) && typeof chPromoEbayBlueFn() === 'function';
        }
        /** Same as Amazon: queue blue SKUs (INV > 0, saved S PRC ≠ Price) for the server push when Push on reload is On. */
        function chPromoEbayPushLeftoverBlues() {
            if (!chPromoPageReloadPushAllowed()) return;
            if (typeof window.chPushSpriceScheduleLeftover === 'function') window.chPushSpriceScheduleLeftover(2000);
        }
        window.chPromoEbayPushLeftoverBlues = chPromoEbayPushLeftoverBlues;
        function chPromoTryEbayBluePush() {
            chPromoEbayPushLeftoverBlues();
        }
        window.chPromoTryEbayBluePush = chPromoTryEbayBluePush;
        function chPromoQueueReloadSpricePush(opts) {
            opts = opts || {};
            if (!chPromoPageReloadPushAllowed()) return;
            if (/^(ebay1|ebay2|ebay3)$/.test(CHANNEL_PROMO_CHANNEL)) {
                chPromoTryEbayBluePush();
                return;
            }
            const scan = (typeof scanAndQueueChannelPushSprice === 'function')
                ? scanAndQueueChannelPushSprice
                : (window.scanAndQueueChannelPushSprice || null);
            if (typeof scan !== 'function') return;
            const delay = opts.delay != null ? opts.delay : 0;
            const run = function() {
                const tbl = chPromoSafeTable();
                const extra = (window.aeFullTableData && window.aeFullTableData.length)
                    ? window.aeFullTableData
                    : (window.allTableData || []);
                if (!tbl && !(extra && extra.length)) {
                    if ((opts.retry || 0) < 10) {
                        setTimeout(function() {
                            chPromoQueueReloadSpricePush(Object.assign({}, opts, {
                                delay: 400,
                                retry: (opts.retry || 0) + 1,
                            }));
                        }, 400);
                    }
                    return;
                }
                scan(tbl, {
                    once: false,
                    silent: false,
                    catalog: true,
                });
            };
            if (delay > 0) setTimeout(run, delay);
            else run();
        }
        const CH_PROMO_RULE_SPRICE_CLEAR_KEY = 'chPromoRuleSpriceClearedOnce:v2:' + CHANNEL_PROMO_CHANNEL;
        function chPromoShouldClearStoredOnce() {
            try { return !localStorage.getItem(CH_PROMO_RULE_SPRICE_CLEAR_KEY); }
            catch (e) { return true; }
        }
        function chPromoMarkStoredClearedOnce() {
            try { localStorage.setItem(CH_PROMO_RULE_SPRICE_CLEAR_KEY, '1'); }
            catch (e) { /* ignore */ }
        }
        function chPromoOverwriteStoredSpriceFromRules(extra) {
            extra = extra || {};
            autopopulateEbaySpriceFromStdPrmtCpn(Object.assign({
                overwrite: true,
                persist: true,
                silent: extra.silent !== false,
                force: !!extra.force,
                skip_push: extra.skip_push != null ? extra.skip_push : true,
            }, extra));
        }
        let chPromoAllEbayRulesBusy = false;
        let chPromoB2cApplyTimer = null;
        let chPromoB2cApplyRunning = false;
        let chPromoB2cApplyAgain = false;
        let chPromoB2cApplyWaits = 0;
        function chPromoUsesAmazonStyleRuleApply() {
            return chPromoIsEbayChannel() || CHANNEL_PROMO_CHANNEL === 'shopify_b2c';
        }
        /** Live Dil S PRC for Shopify B2C. Same dollar the S PRC cell paints. */
        function chPromoB2cLiveSprice(d) {
            if (!d) return 0;
            if (typeof window.spriceActiveRule === 'function' && window.spriceActiveRule() === 'dil') {
                if (typeof ebaySprcDilForRow === 'function') {
                    const dil = Number(ebaySprcDilForRow(d)) || 0;
                    return dil > 0 ? chPromoRound2(dil) : 0;
                }
                return 0;
            }
            if (typeof window.chStdPriceForRow === 'function') {
                const stdRule = Number(window.chStdPriceForRow(d)) || 0;
                if (stdRule > 0) return chPromoRound2(stdRule);
            }
            return 0;
        }
        function chPromoCollectB2cRuleSpriceJobs() {
            const jobs = [];
            const seen = {};
            function consider(row, d) {
                if (!d) return;
                if (typeof isShopifyB2cParentRow === 'function' && isShopifyB2cParentRow(d)) return;
                const sku = (typeof chPromoSku === 'function')
                    ? chPromoSku(d)
                    : String(d['(Child) sku'] || d.sku || '').trim();
                const key = String(sku || '').toUpperCase();
                if (!sku || seen[key] || key.indexOf('PARENT') !== -1) return;
                if (!(parseFloat(d.INV != null ? d.INV : d.inv) > 0)) return;
                const price = chPromoB2cLiveSprice(d);
                if (!(price > 0)) return;
                const stored = chPromoRound2(d.SPRICE != null ? d.SPRICE : d.sprice);
                const amzSugg = (typeof shopifyB2cShowAmzLabel === 'function')
                    ? !!shopifyB2cShowAmzLabel(d)
                    : false;
                const storedFlag = (typeof shopifyB2cIsAmzSuggApplied === 'function')
                    ? !!shopifyB2cIsAmzSuggApplied(d)
                    : false;
                const samePrice = (typeof shopifyB2cCents === 'function')
                    ? shopifyB2cCents(stored) === shopifyB2cCents(price)
                    : stored === price;
                if (samePrice && storedFlag === amzSugg) return;
                seen[key] = true;
                jobs.push({ row: row, sku: sku, sprice: price, amz_sugg: amzSugg ? 1 : 0 });
            }
            if (typeof ebaySprcDilEachCatalogRow === 'function') {
                ebaySprcDilEachCatalogRow(function(row, d) { consider(row, d); });
            }
            return jobs;
        }
        function chPromoWriteB2cCellSpriceOnRows(jobs) {
            const tbl = chPromoSafeTable();
            const blocked = tbl && typeof tbl.blockRedraw === 'function';
            if (blocked) tbl.blockRedraw();
            try {
                (jobs || []).forEach(function(job) {
                    if (!job || !job.row || typeof job.row.update !== 'function' || !(job.sprice > 0)) return;
                    const patch = (typeof chPromoSpricePatch === 'function')
                        ? chPromoSpricePatch(job.sprice)
                        : { SPRICE: job.sprice, sprice: job.sprice, has_custom_sprice: true };
                    patch.AMZ_SUGG_APPLIED = !!job.amz_sugg;
                    job.row.update(patch);
                });
            } finally {
                if (blocked) tbl.restoreRedraw();
            }
        }
        async function chPromoB2cSaveChunks(updates) {
            const size = 150;
            for (let i = 0; i < updates.length; i += size) {
                await saveChannelSpriceBatch(updates.slice(i, i + size), {
                    skip_push: true,
                    queue_push: false,
                });
            }
        }
        function chPromoB2cStartAutopush() {
            if (typeof chPromoPageReloadPushAllowed === 'function' && !chPromoPageReloadPushAllowed()) return;
            const scan = (typeof scanAndQueueChannelPushSprice === 'function')
                ? scanAndQueueChannelPushSprice
                : (window.scanAndQueueChannelPushSprice || null);
            if (typeof scan !== 'function') return;
            scan(chPromoSafeTable(), { catalog: true, once: false, silent: false });
        }
        /** Same as Amazon: save the live rule S PRC in the background, then start Push on reload. */
        async function chPromoRunB2cRuleSpriceThenPush() {
            if (CHANNEL_PROMO_CHANNEL !== 'shopify_b2c') return;
            if (chPromoB2cApplyRunning) {
                chPromoB2cApplyAgain = true;
                return;
            }
            chPromoB2cApplyRunning = true;
            try {
                const jobs = chPromoCollectB2cRuleSpriceJobs();
                if (jobs.length) {
                    chPromoWriteB2cCellSpriceOnRows(jobs);
                    await chPromoB2cSaveChunks(jobs);
                    if (typeof ebayDgRefreshVisibleRows === 'function') {
                        try { ebayDgRefreshVisibleRows(); } catch (e) { /* ignore */ }
                    }
                }
                chPromoB2cStartAutopush();
            } catch (e) {
                chPromoToast('error', 'S PRC apply failed — push not started');
            } finally {
                chPromoB2cApplyRunning = false;
                if (chPromoB2cApplyAgain) {
                    chPromoB2cApplyAgain = false;
                    chPromoScheduleB2cRuleSpriceThenPush({ delay: 400 });
                }
            }
        }
        function chPromoScheduleB2cRuleSpriceThenPush() {
            return;
            if (CHANNEL_PROMO_CHANNEL !== 'shopify_b2c') return;
            opts = opts || {};
            const delay = opts.delay != null ? opts.delay : 500;
            clearTimeout(chPromoB2cApplyTimer);
            chPromoB2cApplyTimer = setTimeout(function() {
                if (!chPromoEbaySpriceSlabsReady() || !window._ebayDilRulesLoaded) {
                    if (chPromoB2cApplyWaits++ < 40) {
                        chPromoScheduleB2cRuleSpriceThenPush({ delay: 400 });
                    }
                    return;
                }
                const tbl = chPromoSafeTable();
                const n = tbl && typeof tbl.getDataCount === 'function' ? tbl.getDataCount() : 0;
                let extraN = 0;
                try {
                    extraN = Array.isArray(window.allTableData) ? window.allTableData.length : 0;
                } catch (e) { extraN = 0; }
                if (!(n > 0) && !(extraN > 0)) {
                    if (chPromoB2cApplyWaits++ < 40) {
                        chPromoScheduleB2cRuleSpriceThenPush({ delay: 400 });
                    }
                    return;
                }
                chPromoB2cApplyWaits = 0;
                chPromoRunB2cRuleSpriceThenPush();
            }, delay);
        }
        window.chPromoScheduleB2cRuleSpriceThenPush = chPromoScheduleB2cRuleSpriceThenPush;
        window.chPromoB2cRuleApplyRunning = function() { return chPromoB2cApplyRunning; };
        /** eBay page load: sync Dil/CVR slabs only. Shopify B2C calculates S PRC in the background, then pushes. */
        async function chPromoRunAllEbayRulesOnLoad() {
            if (!chPromoUsesAmazonStyleRuleApply() || chPromoAllEbayRulesBusy) return;
            if (CHANNEL_PROMO_CHANNEL === 'shopify_b2c') {
                chPromoScheduleB2cRuleSpriceThenPush({ delay: 400 });
                return;
            }
            chPromoAllEbayRulesBusy = true;
            try {
                if (typeof chPromoSyncEbayPrmtColumnFromSlabs === 'function') {
                    chPromoSyncEbayPrmtColumnFromSlabs();
                }
                if (typeof chPromoSyncEbayCpnColumnFromSlabs === 'function') {
                    chPromoSyncEbayCpnColumnFromSlabs();
                }
                if (chPromoShouldClearStoredOnce()) chPromoMarkStoredClearedOnce();
                // Paint columns only. row.update() on the full catalog kills Tabulator's
                // renderer (blank body, headers still show).
            } finally {
                chPromoAllEbayRulesBusy = false;
            }
        }
        function chPromoTryQueueAfterSlabs() {
            if (!chPromoEbayStdMinusPrmtCpnEnabled()) return;
            if (!chPromoEbaySpriceSlabsReady()) return;
            if (window._chPushSpriceSlabsQueued) return;
            const tbl = chPromoSafeTable();
            if (!tbl) {
                setTimeout(chPromoTryQueueAfterSlabs, 400);
                return;
            }
            const n = (typeof tbl.getDataCount === 'function') ? tbl.getDataCount() : 0;
            let extraN = 0;
            try {
                extraN = (typeof window !== 'undefined' && Array.isArray(window.allTableData))
                    ? window.allTableData.length
                    : ((typeof allTableData !== 'undefined' && Array.isArray(allTableData))
                        ? allTableData.length
                        : 0);
            } catch (e) {
                extraN = 0;
            }
            if (!(n > 0) && !(extraN > 0)) {
                setTimeout(chPromoTryQueueAfterSlabs, 400);
                return;
            }
            window._chPushSpriceSlabsQueued = true;
            if (typeof chPromoSyncEbayPrmtColumnFromSlabs === 'function') {
                chPromoSyncEbayPrmtColumnFromSlabs();
            }
            if (typeof chPromoSyncEbayCpnColumnFromSlabs === 'function') {
                chPromoSyncEbayCpnColumnFromSlabs();
            }
            if (chPromoUsesAmazonStyleRuleApply()) {
                chPromoRunAllEbayRulesOnLoad();
                if (/^(ebay1|ebay2|ebay3)$/.test(CHANNEL_PROMO_CHANNEL)) {
                    chPromoTryEbayBluePush();
                }
                return;
            }
            if (chPromoIsTiktokPromoChannel() || CHANNEL_PROMO_CHANNEL === 'fb_marketplace') {
                if (typeof ebayScheduleSprcDilAutoApply === 'function') {
                    ebayScheduleSprcDilAutoApply();
                }
                return;
            }
            if (typeof chPromoUsesSprcDilOnlySprice === 'function' && chPromoUsesSprcDilOnlySprice()) {
                if (typeof ebayScheduleSprcDilAutoApply === 'function') {
                    ebayScheduleSprcDilAutoApply();
                }
                return;
            }
            if (typeof chPromoScheduleCvrCpnAutoApply === 'function') {
                chPromoScheduleCvrCpnAutoApply();
            }
            if (typeof chPromoScheduleZeroSoldDilAutoApply === 'function') {
                chPromoScheduleZeroSoldDilAutoApply();
            }
            if (typeof chPromoSyncCvrDiscColumnFromSlabs === 'function') {
                chPromoSyncCvrDiscColumnFromSlabs();
            }
            if (chPromoShouldClearStoredOnce()) chPromoMarkStoredClearedOnce();
        }
        function bindEbaySpriceAutofill() {
            if (!chPromoEbayStdMinusPrmtCpnEnabled()) return;
            const tbl = chPromoSafeTable();
            if (!tbl || !tbl.on) {
                setTimeout(bindEbaySpriceAutofill, 400);
                return;
            }
            if (tbl._chPromoSpriceAutofillBound) return;
            tbl._chPromoSpriceAutofillBound = true;
            function runPageLoadSpriceQueue() {
                // Wait for Dil vs PRMT / CVR vs CPN slabs — otherwise fill = Std and the
                // blue-triangle SKUs (Std − slabs) are never queued.
                if (!chPromoEbaySpriceSlabsReady()) {
                    chPromoTryQueueAfterSlabs();
                    return;
                }
                chPromoTryQueueAfterSlabs();
            }
            tbl.on('dataLoaded', function() {
                chPromoSyncEbayPrmtColumnFromSlabs();
                chPromoSyncEbayCpnColumnFromSlabs();
                runPageLoadSpriceQueue();
            });
            try {
                if ((typeof tbl.getDataCount === 'function' ? tbl.getDataCount() : 0) > 0) {
                    chPromoSyncEbayPrmtColumnFromSlabs();
                    chPromoSyncEbayCpnColumnFromSlabs();
                    runPageLoadSpriceQueue();
                }
            } catch (e) { /* wait for dataLoaded */ }
        }

        function fillSpriceFromTPromo() {
            if (CHANNEL_PROMO_CHANNEL === 'ebay1' || CHANNEL_PROMO_CHANNEL === 'ebay2' || CHANNEL_PROMO_CHANNEL === 'ebay3') return;
            if (typeof table === 'undefined' || !table) {
                chPromoToast('error', 'Load data first');
                return;
            }
            let targets = collectChPromoSelectedRows();
            let scopeLabel = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                scopeLabel = 'all visible';
            }
            let skippedInv = 0;
            let skippedStd = 0;
            const ready = targets.filter(function(t) {
                if (chPromoInv(t.d) === 0) {
                    skippedInv++;
                    return false;
                }
                if (!(chPromoStdBase(t.d) > 0)) {
                    skippedStd++;
                    return false;
                }
                return true;
            });
            if (!ready.length) {
                chPromoToast(
                    'error',
                    skippedInv || skippedStd
                        ? ('No rows to fill (skipped '
                            + (skippedInv ? (skippedInv + ' INV=0') : '')
                            + (skippedInv && skippedStd ? ', ' : '')
                            + (skippedStd ? (skippedStd + ' no Std') : '')
                            + ')')
                        : 'No SKUs to fill'
                );
                return;
            }
            if (!confirm(
                'Autofill S PRC from Std − T Promo for ' + ready.length + ' ' + scopeLabel + ' SKU(s)?'
                + ((skippedInv || skippedStd)
                    ? ('\n(Skip '
                        + (skippedInv ? (skippedInv + ' INV=0') : '')
                        + (skippedInv && skippedStd ? ', ' : '')
                        + (skippedStd ? (skippedStd + ' no Std') : '')
                        + ')')
                    : '')
                + '\n\nS PRC = Std × (1 − T Promo/100)'
                + '\nT Promo = PRMT% + CPN% + CVR Up/Dn'
                + '\nIf T Promo is 0 → S PRC = Std'
                + '\nS PRC > LMP shows a red triangle. No marketplace push.'
            )) return;

            const $btn = $('#ch-promo-sprice-vs-tpromo-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>…');

            let ok = 0;
            let fail = 0;
            let aboveLmp = 0;
            let i = 0;
            function next() {
                if (i >= ready.length) {
                    $btn.prop('disabled', false).html(html);
                    if (table) table.redraw(true);
                    chPromoToast(
                        fail && !ok ? 'error' : 'success',
                        'Sprice vs T promo: ' + ok + ' filled'
                            + (aboveLmp ? (', ' + aboveLmp + ' above LMP') : '')
                            + (fail ? (', ' + fail + ' failed') : '')
                            + (skippedInv ? (', ' + skippedInv + ' skipped INV=0') : '')
                    );
                    return;
                }
                const item = ready[i++];
                const rowData = item.row.getData();
                const start = chPromoUsesPrmtCpnDiscountedStart()
                    ? chPromoTemuDiscountedStart(rowData)
                    : chPromoFloorShopifySpriceToAmz(rowData, chPromoSpriceFromStdTPromo(rowData));
                const fill = chPromoResolveTemuSprice(rowData, start, { use_passed_as_discounted: start > 0 });
                $btn.html('<i class="fas fa-spinner fa-spin"></i> ' + i + '/' + ready.length);
                if (!(fill > 0)) {
                    fail++;
                    next();
                    return;
                }
                const sku = chPromoSku(item.d);
                const lmp = chPromoLmp(rowData);
                if (lmp > 0 && fill > lmp) aboveLmp++;
                saveChannelSprice(sku, fill, true)
                    .done(function(saveRes) {
                        item.row.update(chPromoSpricePatch(fill));
                        if (saveRes && (saveRes.sgpft_percent !== undefined || saveRes.sroi_percent !== undefined)) {
                            item.row.update({
                                SGPFT: saveRes.sgpft_percent,
                                'Spft%': saveRes.spft_percent,
                                SPFT: saveRes.spft_percent,
                                SNPFT: saveRes.spft_percent,
                                SROI: saveRes.sroi_percent,
                                SGROI: saveRes.sgroi_percent,
                                SNROI: saveRes.snroi_percent,
                                sroi_percent: saveRes.sroi_percent,
                                sgprft_percent: saveRes.sgprft_percent != null ? saveRes.sgprft_percent : saveRes.sgpft_percent,
                                spft_percent: saveRes.spft_percent,
                            });
                        }
                        try { item.row.reformat(); } catch (e) { /* ignore */ }
                        ok++;
                        next();
                    })
                    .fail(function() {
                        item.row.update(chPromoSpricePatch(fill));
                        try { item.row.reformat(); } catch (e) { /* ignore */ }
                        fail++;
                        next();
                    });
            }
            next();
        }

        function clearSpriceFromTPromo() {
            if (CHANNEL_PROMO_CHANNEL === 'ebay1' || CHANNEL_PROMO_CHANNEL === 'ebay2' || CHANNEL_PROMO_CHANNEL === 'ebay3') return;
            if (typeof table === 'undefined' || !table) {
                chPromoToast('error', 'Load data first');
                return;
            }
            let targets = collectChPromoSelectedRows();
            let scopeLabel = 'selected';
            if (!targets.length) {
                targets = collectChPromoVisibleRows();
                scopeLabel = 'all visible';
            }
            const ready = targets.filter(function(t) {
                return chPromoIsChildRow(t.d) && chPromoGetSprice(t.d) > 0;
            });
            if (!ready.length) {
                chPromoToast('info', 'No S PRC values to clear');
                return;
            }
            if (!confirm(
                'Clear S PRC for ' + ready.length + ' ' + scopeLabel + ' SKU(s)?\n\n'
                + 'This undoes Sprice vs T promo (Std − T Promo).\n'
                + 'PRMT% / CPN% stay. No marketplace push.'
            )) return;

            const $btn = $('#ch-promo-sprice-vs-tpromo-del-btn');
            const html = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

            let ok = 0;
            let fail = 0;
            let i = 0;
            function next() {
                if (i >= ready.length) {
                    $btn.prop('disabled', false).html(html);
                    if (table) table.redraw(true);
                    chPromoToast(
                        fail && !ok ? 'error' : 'success',
                        'Sprice vs T promo delete: ' + ok + ' cleared'
                            + (fail ? (', ' + fail + ' failed') : '')
                    );
                    return;
                }
                const item = ready[i++];
                const sku = chPromoSku(item.d);
                $btn.html('<i class="fas fa-spinner fa-spin"></i> ' + i + '/' + ready.length);
                saveChannelSprice(sku, 0, true)
                    .done(function() {
                        item.row.update(Object.assign({
                            SGPFT: null,
                            'Spft%': null,
                            SPFT: null,
                            SNPFT: null,
                            SROI: null,
                            SGROI: null,
                            SNROI: null,
                            has_custom_sprice: false,
                            SPRICE_STATUS: null,
                        }, chPromoSpricePatch(0)));
                        try { item.row.reformat(); } catch (e) { /* ignore */ }
                        ok++;
                        next();
                    })
                    .fail(function() {
                        fail++;
                        next();
                    });
            }
            next();
        }

        function chPromoStdPrcRound2(n) {
            const v = Number(n);
            return isFinite(v) ? Math.round(v * 100) / 100 : 0;
        }
        function chPromoStdPrcCurrent(d) {
            return chPromoStdPrcRound2(d && (d.STANDARD_PRICE != null ? d.STANDARD_PRICE : d.standard_price));
        }
        function chPromoStdPrcLastPushed(d) {
            return chPromoStdPrcRound2(d && d.PUSH_STD_PRC_VALUE);
        }
        function chPromoStdPrcIsChild(d) {
            if (!d || d.is_parent_summary || d.is_parent_row) return false;
            if (String(d.Parent || '').toUpperCase().startsWith('PARENT')) return false;
            return !!chPromoSku(d);
        }
        function chPromoStdPrcNeedsPush(d) {
            const std = chPromoStdPrcCurrent(d);
            if (!(std > 0)) return false;
            if (String(d.PUSH_STD_PRC_STATUS || '') === 'error') return true;
            const last = chPromoStdPrcLastPushed(d);
            if (!(last > 0)) return true;
            return last.toFixed(2) !== std.toFixed(2);
        }
        function chPromoStdPrcToast(type, msg) {
            if (typeof showToast !== 'function') {
                console.log(type, msg);
                return;
            }
            if (CHANNEL_PROMO_CHANNEL === 'ebay1') showToast(type, msg);
            else showToast(msg, type);
        }
        function chPromoPushStdPrcCollectTargets() {
            if (typeof collectChPromoSelectedRows === 'function') {
                const selected = collectChPromoSelectedRows();
                if (selected.length) return selected;
                if (typeof collectChPromoVisibleRows === 'function') {
                    return collectChPromoVisibleRows();
                }
            }
            if (typeof table === 'undefined' || !table) return [];
            return (table.getRows('active') || []).filter(function(row) {
                const d = row.getData();
                return chPromoStdPrcIsChild(d);
            }).map(function(row) {
                return { row: row, d: row.getData() };
            });
        }
        function chPromoRefreshPushStdPrcCell(row) {
            chPromoRefreshPushCell(row, 'push_std_prc', '.ebay-push-std-prc-btn', 'PUSH_STD_PRC_STATUS', 'Pushing Std Prc to eBay…');
        }
        function chPromoPaintPushStdPrcSpinner(btn) {
            chPromoPaintPushSpinner(btn, 'Pushing Std Prc to eBay…');
        }
        async function chPromoPushStdPrcOne(row, opts) {
            opts = opts || {};
            const silent = !!opts.silent;
            const force = !!opts.force;
            const d = row.getData() || {};
            const sku = chPromoSku(d);
            const std = chPromoStdPrcCurrent(d);
            if (!sku || !(std > 0)) {
                if (!silent) chPromoStdPrcToast('error', 'Std Prc required');
                chPromoRefreshPushStdPrcCell(row);
                return { ok: false, skipped: true };
            }
            if (!force && !chPromoStdPrcNeedsPush(d)) {
                if (!silent) chPromoStdPrcToast('info', 'Std Prc unchanged since last push for ' + sku);
                chPromoRefreshPushStdPrcCell(row);
                return { ok: true, skipped: true };
            }
            row.update({ PUSH_STD_PRC_STATUS: 'processing', push_std_prc: 'processing' });
            chPromoRefreshPushStdPrcCell(row);
            if (!silent) {
                clearTimeout(setChPromoPushPrcProgress._hideTimer);
                setChPromoPushPrcProgress({
                    active: true, done: 0, total: 1, ok: 0, fail: 0, pct: 20,
                    title: 'Pushing',
                    msg: sku + ' · Std $' + std.toFixed(2),
                });
            }
            try {
                const ajax = (typeof pushChannelPriceAjax === 'function')
                    ? pushChannelPriceAjax(sku, std)
                    : $.ajax({
                        url: chPromoCfg.pushPriceUrl || '/push-price-not-configured',
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': chPromoCsrf() },
                        data: CHANNEL_PROMO_CHANNEL === 'doba_withoutship'
                            ? { sku: sku, mode: 'pickup', self_pick_price: std, _token: chPromoCsrf() }
                            : { sku: sku, price: std, _token: chPromoCsrf() }
                    });
                const response = await Promise.resolve(ajax);
                if (response && response.errors && response.errors.length) {
                    throw new Error(response.errors[0].message || 'API error');
                }
                if (response && response.success === false) {
                    throw new Error(response.message || 'API error');
                }
                row.update({
                    PUSH_STD_PRC_STATUS: 'pushed',
                    PUSH_STD_PRC_VALUE: std,
                    'eBay Price': std,
                    push_std_prc: 'pushed'
                });
                chPromoRefreshPushStdPrcCell(row);
                try {
                    await Promise.resolve(saveChannelPromoFields(sku, {
                        record_push_std_prc: 1,
                        push_std_prc_value: std
                    }));
                } catch (saveErr) {
                    console.warn('Push Std Prc listing ok, but last-push record failed', sku, saveErr);
                }
                if (!silent) {
                    setChPromoPushPrcProgress({
                        active: false, done: 1, total: 1, ok: 1, fail: 0, pct: 100,
                        title: 'Pushed',
                        msg: sku + ' · Std $' + std.toFixed(2),
                    });
                    chPromoStdPrcToast('success', 'Std Prc $' + std.toFixed(2) + ' pushed to eBay for ' + sku);
                }
                return { ok: true };
            } catch (e) {
                row.update({ PUSH_STD_PRC_STATUS: 'error', push_std_prc: 'error' });
                chPromoRefreshPushStdPrcCell(row);
                if (!silent) {
                    const msg = (e && e.responseJSON && (e.responseJSON.message || (e.responseJSON.errors && e.responseJSON.errors[0] && e.responseJSON.errors[0].message)))
                        || (e && e.message)
                        || 'Failed to push Std Prc';
                    setChPromoPushPrcProgress({
                        active: false, done: 1, total: 1, ok: 0, fail: 1, pct: 100,
                        title: 'Push failed',
                        msg: sku + ' · ' + msg,
                    });
                    chPromoStdPrcToast('error', msg + ' (' + sku + ')');
                }
                return { ok: false };
            }
        }
        let chPromoPushStdPrcBusy = false;
        async function chPromoBulkPushStdPrcChanged() {
            if (chPromoPushStdPrcBusy) {
                chPromoStdPrcToast('info', 'Push Std Prc already running');
                return;
            }
            const all = chPromoPushStdPrcCollectTargets();
            const targets = all.filter(function(t) { return chPromoStdPrcNeedsPush(t.d); });
            const skipped = all.length - targets.length;
            if (!targets.length) {
                chPromoStdPrcToast('info', skipped
                    ? ('No Std Prc changes since last push (' + skipped + ' unchanged)')
                    : 'No SKUs to push');
                all.forEach(function(t) { chPromoRefreshPushStdPrcCell(t.row); });
                return;
            }
            if (!confirm(
                'Push Std Prc to eBay for ' + targets.length + ' SKU(s) changed since last push'
                + (skipped ? (' (' + skipped + ' unchanged skipped)') : '') + '?'
            )) {
                all.forEach(function(t) { chPromoRefreshPushStdPrcCell(t.row); });
                return;
            }
            chPromoPushStdPrcBusy = true;
            targets.forEach(function(t) {
                t.row.update({ PUSH_STD_PRC_STATUS: 'processing', push_std_prc: 'processing' });
                chPromoRefreshPushStdPrcCell(t.row);
            });
            let ok = 0, fail = 0;
            clearTimeout(setChPromoPushPrcProgress._hideTimer);
            setChPromoPushPrcProgress({
                active: true, done: 0, total: targets.length, ok: 0, fail: 0, pct: 5,
                title: 'Pushing',
                msg: 'Starting ' + targets.length + ' Std Prc…',
            });
            try {
                for (let i = 0; i < targets.length; i++) {
                    const sku = chPromoSku(targets[i].d);
                    setChPromoPushPrcProgress({
                        active: true, done: i, total: targets.length, ok: ok, fail: fail,
                        title: 'Pushing',
                        msg: sku + ' · Std Prc',
                    });
                    const res = await chPromoPushStdPrcOne(targets[i].row, { silent: true });
                    if (res && res.ok && !res.skipped) ok++;
                    else if (!(res && res.skipped)) fail++;
                }
            } finally {
                chPromoPushStdPrcBusy = false;
                setChPromoPushPrcProgress({
                    active: false, done: targets.length, total: targets.length, ok: ok, fail: fail, pct: 100,
                    title: fail && !ok ? 'Push failed' : 'Pushed',
                    msg: ok + ' ok' + (fail ? (' · ' + fail + ' failed') : ''),
                });
            }
            chPromoStdPrcToast(fail ? 'error' : 'success',
                'Push Std Prc: ' + ok + ' pushed'
                + (fail ? (', ' + fail + ' failed') : '')
                + (skipped ? (', ' + skipped + ' unchanged skipped') : ''));
        }

        /** Push Std Prc column — same as eBay 1. Place after STANDARD_PRICE. */
        function channelPromoPushStdPrcColumn() {
            return {
                title: 'Push Std Prc',
                field: 'push_std_prc',
                width: 72,
                hozAlign: 'center',
                vertAlign: 'middle',
                headerSort: false,
                headerTooltip: 'Push Std Prc — send Std to the live eBay listing price. Only SKUs whose Std changed since the last push are sent. Click this header to bulk selected (or visible) SKUs.',
                titleFormatter: function() {
                    return chPromoHeaderWithDelete(
                        'Push Std Prc',
                        'ebay-push-std-prc-header-btn',
                        'ebay-push-std-prc-header-del',
                        'Bulk Push Std Prc for selected SKUs whose Std changed since last push',
                        'Hide the Push Std Prc column'
                    );
                },
                headerClick: function(e) {
                    if (e.target.closest('.ebay-push-std-prc-header-del')) {
                        e.stopPropagation();
                        e.preventDefault();
                        hideChannelPushStdPrcColumn();
                        return false;
                    }
                    if (e.target.closest('.ebay-push-std-prc-header-btn')) {
                        e.stopPropagation();
                        e.preventDefault();
                        chPromoBulkPushStdPrcChanged();
                        return false;
                    }
                },
                formatter: function(cell) {
                    const d = cell.getRow().getData() || {};
                    if (!chPromoStdPrcIsChild(d)) return '';
                    const sku = chPromoSku(d);
                    const std = chPromoStdPrcCurrent(d);
                    if (!(std > 0)) {
                        return '<span style="color:#adb5bd;" title="Std Prc required">—</span>';
                    }
                    const status = String(d.PUSH_STD_PRC_STATUS || '');
                    const last = chPromoStdPrcLastPushed(d);
                    const needs = chPromoStdPrcNeedsPush(d);
                    let icon = '<i class="fas fa-upload"></i>';
                    let color = '#FF9900';
                    let tip = 'Push Std $' + std.toFixed(2) + ' to eBay Price';
                    if (status === 'processing') {
                        icon = '<i class="fas fa-spinner fa-spin" style="font-size:14px;"></i>';
                        color = '#ffc107';
                        tip = 'Pushing Std Prc to eBay…';
                    } else if (status === 'error') {
                        icon = '<i class="fa-solid fa-xmark"></i>';
                        color = '#dc3545';
                        tip = 'Last Push Std Prc failed — click to retry';
                    } else if (!needs) {
                        icon = '<i class="fa-solid fa-check-double"></i>';
                        color = '#28a745';
                        tip = 'Already pushed $' + last.toFixed(2)
                            + ' — click to push Std to eBay Price again';
                    } else if (last > 0) {
                        tip = 'Std changed $' + last.toFixed(2) + ' → $' + std.toFixed(2)
                            + ' — click to push to eBay Price';
                    }
                    const canDel = status === 'pushed' || last > 0;
                    return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:2px;">'
                        + '<button type="button" class="btn btn-sm p-0 ebay-push-std-prc-btn" '
                        + 'data-sku="' + chPromoEscAttr(sku) + '" '
                        + 'data-price="' + std.toFixed(2) + '" '
                        + 'title="' + chPromoEscAttr(tip) + '" '
                        + 'style="border:none;background:none;cursor:pointer;color:' + color
                        + ';padding:0;line-height:1;vertical-align:middle;">'
                        + icon + '</button>'
                        + (canDel && status !== 'processing'
                            ? chPromoDeleteIconBtn('ebay-push-std-prc-del', sku, 'Clear this Push Std Prc checkmark')
                            : '')
                        + '</span>';
                },
                cellClick: function(e, cell) {
                    const del = e.target.closest('.ebay-push-std-prc-del');
                    if (del) {
                        e.stopPropagation();
                        e.preventDefault();
                        deleteChannelStdPrcStatusOne(cell.getRow());
                        return false;
                    }
                    const btn = e.target.closest('.ebay-push-std-prc-btn');
                    if (!btn) return;
                    e.stopPropagation();
                    e.preventDefault();
                    if (btn.disabled) return false;
                    const d = cell.getRow().getData() || {};
                    if (String(d.PUSH_STD_PRC_STATUS || '') === 'processing') return false;
                    const selected = collectChPromoSelectedRows();
                    const clickedKey = chPromoSkuKey(chPromoSku(d));
                    if (selected.length > 1 && selected.some(function(t) {
                        return chPromoSkuKey(chPromoSku(t.d)) === clickedKey;
                    })) {
                        chPromoPaintPushStdPrcSpinner(btn);
                        chPromoBulkPushStdPrcChanged();
                        return false;
                    }
                    chPromoPaintPushStdPrcSpinner(btn);
                    chPromoPushStdPrcOne(cell.getRow(), { force: true });
                    return false;
                },
            };
        }

        /** Push Prc — S PRC only to the live listing. Select rows, then header or cell push. */
        function channelPromoPushPrcColumn() {
            return {
                title: 'Push Prc',
                field: 'push_prc',
                width: 96,
                hozAlign: 'center',
                vertAlign: 'middle',
                headerSort: true,
                headerTooltip: 'Push Prc — send S PRC to the live ' + ((chPromoCfg && chPromoCfg.label) || 'listing') + '. Select SKUs and click this header (or a selected cell) to bulk push.',
                sorter: function(a, b, aRow, bRow) {
                    return chPromoPushSpriceAmount(aRow.getData()) - chPromoPushSpriceAmount(bRow.getData());
                },
                titleFormatter: function() {
                    return chPromoHeaderWithDelete(
                        'Push Prc',
                        'ch-promo-push-prc-header-btn',
                        'ch-promo-push-prc-header-del',
                        'Bulk Push S PRC for selected SKUs',
                        'Hide the Push Prc column'
                    );
                },
                headerClick: function(e) {
                    if (e.target.closest('.ch-promo-push-prc-header-del')) {
                        e.stopPropagation();
                        e.preventDefault();
                        hideChannelPushPrcColumn();
                        return false;
                    }
                    if (e.target.closest('.ch-promo-push-prc-header-btn')) {
                        e.stopPropagation();
                        e.preventDefault();
                        bulkPushChannelPrcSelected();
                        return false;
                    }
                },
                formatter: function(cell) {
                    const d = cell.getRow().getData() || {};
                    if (typeof chStdIsParentRow === 'function' && chStdIsParentRow(d)) {
                        const avg = (typeof chStdFamilyAvg === 'function')
                            ? chStdFamilyAvg(d, function(kid) { return chPromoPushSpriceAmount(kid); })
                            : null;
                        if (avg === null || !(avg > 0)) return '';
                        const n = (typeof chStdFamilyKids === 'function') ? chStdFamilyKids(d).length : 0;
                        return '<span style="font-weight:600;" title="Average of ' + n + ' SKUs">$' + avg.toFixed(2) + '</span>';
                    }
                    if (!chPromoIsChildRow(d)) return '';
                    const sku = chPromoSku(d);
                    const price = chPromoPushSpriceAmount(d);
                    const status = String(d.PUSH_PRC_STATUS || d.SPRICE_STATUS || '');
                    const histVal = d.PUSH_PRC_VALUE != null ? d.PUSH_PRC_VALUE : price;
                    const dot = chPromoHistoryDotHtml(sku, 'push_prc', histVal);
                    if (!(price > 0)) {
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">'
                            + dot + '<span style="color:#adb5bd;" title="S PRC required">—</span></span>';
                    }
                    const place = (chPromoCfg && chPromoCfg.label) || 'listing';
                    const live = (typeof chPromoLivePrice === 'function') ? chPromoLivePrice(d) : 0;
                    const alreadyLive = live > 0 && typeof chPromoNearlyEqual === 'function' && chPromoNearlyEqual(price, live);
                    let icon = '<i class="fas fa-upload"></i>';
                    let color = '#FF9900';
                    let tip = 'Push S PRC $' + price.toFixed(2) + ' to ' + place;
                    if (status === 'processing' || status === 'queued') {
                        icon = '<i class="fas fa-spinner fa-spin" style="font-size:14px;"></i>';
                        color = '#ffc107';
                        tip = 'Pushing S PRC…';
                    } else if (status === 'error' && !((CHANNEL_PROMO_CHANNEL === 'alibaba' || CHANNEL_PROMO_CHANNEL === 'ebay2' || CHANNEL_PROMO_CHANNEL === 'ebay3' || CHANNEL_PROMO_CHANNEL === 'shopify_b2b') && alreadyLive)) {
                        // eBay 2 / 3: a stale error from an old failed push must not show once the live Price already equals S PRC.
                        icon = '<i class="fa-solid fa-xmark"></i>';
                        color = '#dc3545';
                        const failWhy = String(d.PUSH_PRC_ERROR || '').trim();
                        tip = failWhy
                            ? ('Not pushed: ' + failWhy + (d.PUSH_PRC_ERROR_AT ? ' (' + d.PUSH_PRC_ERROR_AT + ')' : '') + ' — click to retry')
                            : 'Last S PRC push failed (reason not recorded) — click to retry';
                    } else if (status === 'pushed' || ((CHANNEL_PROMO_CHANNEL === 'alibaba' || CHANNEL_PROMO_CHANNEL === 'ebay2' || CHANNEL_PROMO_CHANNEL === 'ebay3' || CHANNEL_PROMO_CHANNEL === 'shopify_b2b') && alreadyLive)) {
                        icon = '<i class="fa-solid fa-check-double"></i>';
                        color = '#28a745';
                        const last = Number(d.PUSH_PRC_VALUE) || price;
                        tip = alreadyLive
                            ? ('Listing price matches S PRC $' + price.toFixed(2) + ' — click to push again')
                            : ('Pushed S PRC $' + Number(last).toFixed(2) + ' — click to push again');
                    }
                    return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:4px;">'
                        + dot
                        + '<span style="font-weight:600;font-size:11px;color:#212529;">$'
                        + price.toFixed(2) + '</span>'
                        + '<button type="button" class="btn btn-sm p-0 ch-promo-push-prc-btn" '
                        + 'data-sku="' + chPromoEscAttr(sku) + '" '
                        + 'data-price="' + price.toFixed(2) + '" '
                        + 'title="' + chPromoEscAttr(tip) + '" '
                        + 'style="border:none;background:none;cursor:pointer;color:' + color
                        + ';padding:0;line-height:1;vertical-align:middle;">'
                        + icon + '</button></span>';
                },
                cellClick: function(e, cell) {
                    if (e.target.closest('.view-sku-chart') || e.target.closest('.ch-pef-hist-dot')) {
                        e.stopPropagation();
                        return false;
                    }
                    const btn = e.target.closest('.ch-promo-push-prc-btn');
                    if (!btn) return;
                    e.stopPropagation();
                    e.preventDefault();
                    if (btn.disabled) return false;
                    const d = cell.getRow().getData() || {};
                    const st = String(d.PUSH_PRC_STATUS || d.SPRICE_STATUS || '');
                    if (st === 'processing' || st === 'queued') return false;
                    pushChannelStdPrcWithPromos($(btn), cell.getRow());
                    return false;
                },
            };
        }

        function channelPromoPricingColumns() {
            const cols = [
                {
                    title: 'PRMT %',
                    field: 'prmt_pct',
                    width: 72,
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    headerSort: true,
                    sorter: function(a, b, aRow, bRow) {
                        const valOf = function(row) {
                            const d = (row && row.getData) ? (row.getData() || {}) : {};
                            if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                                && typeof chPromoHasSaleQty === 'function'
                                && !chPromoHasSaleQty(d)
                                && !(typeof chPromoKeepZeroSoldPrcSprice === 'function' && chPromoKeepZeroSoldPrcSprice(d))) {
                                return 0;
                            }
                            if (chPromoUsesLiveDilPrmtSlabs()) {
                                const slab = chPromoEbaySlabPrmt(d);
                                if (slab != null) return Number(slab) || 0;
                            }
                            return Number(d.prmt_pct != null && d.prmt_pct !== ''
                                ? d.prmt_pct : d._prmt_pct_applied) || 0;
                        };
                        return valOf(aRow) - valOf(bRow);
                    },
                    editable: false,
                    headerTooltip: 'Read-only. % less on S PRC. Shared Dil vs PRMT: 0.01–3% → 12 … 21–24% → 5, 24–25% → 1. INV=0 → 0.'
                        + (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                            ? ' If discounted S PRC is below Amz, S PRC is raised to A Price (Amz label).'
                            : ' Same table on every marketplace page.')
                        + ' Click the dot for PDT daily history.',
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (d.is_parent_summary) return '';
                        const sku = chPromoSku(d);
                        let val = cell.getValue();
                        let tip = '';
                        if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                            && typeof chPromoHasSaleQty === 'function'
                            && !chPromoHasSaleQty(d)) {
                            if (typeof chPromoKeepZeroSoldPrcSprice === 'function' && chPromoKeepZeroSoldPrcSprice(d)) {
                                tip = '0 sold vs ROI (AL30 = 0)';
                            } else {
                                val = 0;
                                tip = 'Dil vs PRMT skipped — AL30 = 0 (use 0 sold vs ROI)';
                            }
                        } else if (chPromoUsesLiveDilPrmtSlabs()) {
                            const slab = chPromoEbaySlabPrmt(d);
                            if (slab != null) {
                                val = slab;
                                const dil = chPromoDil(d);
                                const key = chPromoDilSlabKey(dil);
                                tip = 'Dil ' + (isFinite(dil) ? (Math.round(dil * 10) / 10) : 0)
                                    + '% → ' + key + ' slab → PRMT ' + slab;
                                if (typeof chPromoShopifyPromoBlockedByAmz === 'function'
                                    && chPromoShopifyPromoBlockedByAmz(d)) {
                                    tip += ' (S PRC below Amz — raised to A Price)';
                                }
                            }
                        }
                        const dot = chPromoHistoryDotHtml(sku, 'prmt', val);
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:3px;"'
                            + (tip ? (' title="' + chPromoEscAttr(tip) + '"') : '') + '>'
                            + dot + fmtChPromoCell(val, '%') + '</span>';
                    },
                    cellClick: function(e) {
                        const el = e.target.closest('.view-sku-chart') || e.target.closest('.ch-pef-hist-dot');
                        if (!el) return;
                        e.stopPropagation();
                        e.preventDefault();
                        if (typeof openEbaySkuHistoryChart === 'function') {
                            openEbaySkuHistoryChart(el.getAttribute('data-sku'), el.getAttribute('data-metric') || 'prmt');
                        }
                        return false;
                    },
                },
                ...(CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES && !chPromoZeroSoldUsesAmazonPrice() ? [{
                    title: '0 Sold PRMT%',
                    field: 'zero_sold_prmt',
                    width: 64,
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    headerSort: true,
                    sorter: 'number',
                    headerTooltip: '0 Sold Dil color PRMT% (' + chPromoSoldFieldLabel() + ' = 0). Red <25%, Green 25–50%, Pink 50%+.',
                    editable: function(cell) {
                        const d = cell.getRow().getData() || {};
                        return chPromoIsChildRow(d) && chPromoIsZeroSoldRow(d) && chPromoInv(d) > 0;
                    },
                    editor: 'input',
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (d.is_parent_summary || !chPromoIsZeroSoldRow(d)) return '';
                        if (chPromoInv(d) === 0) {
                            return '<span style="color:#6c757d;">0</span>';
                        }
                        const band = chPromoDilColorBand(chPromoDil(d));
                        const hex = chPromoDilColorHex(band);
                        let val = cell.getValue();
                        if (val === null || val === undefined || val === '') {
                            val = (d._zero_sold_prmt_applied != null && d._zero_sold_prmt_applied !== '')
                                ? d._zero_sold_prmt_applied
                                : '';
                        }
                        const n = Number(val);
                        const shown = isFinite(n) ? String(n) : '';
                        const label = band === 'red' ? 'Red' : (band === 'green' ? 'Green' : 'Pink');
                        return '<span class="ch-pef-promo-cell has-val" style="color:' + hex
                            + ';font-weight:600;" title="0 Sold · ' + label + ' Dil color">'
                            + (shown === '' ? '—' : shown) + '</span>';
                    },
                    cellEdited: function(cell) {
                        const row = cell.getRow();
                        const d = row.getData() || {};
                        if (!chPromoIsZeroSoldRow(d)) return;
                        const promo = parseChPromoPercentAllowZero(cell.getValue());
                        if (!promo) {
                            if (String(cell.getValue() == null ? '' : cell.getValue()).trim() !== '') {
                                chPromoToast('error', 'Enter 0 Sold PRMT% (e.g. 10)');
                            }
                            return;
                        }
                        const zeroSold = promo.value;
                        const newPrice = chPromoKeepZeroSoldPrcSprice(d)
                            ? 0
                            : chPromoReverbSpriceFromStdBothPrmt(d, { zeroSold: zeroSold });
                        const patch = {
                            zero_sold_prmt: String(zeroSold),
                            _zero_sold_prmt_applied: zeroSold,
                        };
                        if (newPrice > 0) Object.assign(patch, chPromoSpricePatch(newPrice));
                        row.update(patch);
                        saveChannelSpriceAndPromo(row, newPrice || 0, true, { zero_sold_prmt: zeroSold });
                    },
                }] : []),
                ...(CHANNEL_PROMO_SHOW_GT_SOLD_RULES ? [{
                    title: '>0 Sold %',
                    field: 'gt_sold_pct',
                    width: 72,
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    headerSort: true,
                    headerTooltip: '>0 Sold Dil color (' + chPromoSoldFieldLabel()
                        + ' > 0). Red <25% → Amazon Price. Green / Pink → Increase or Decrease from Std.',
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (d.is_parent_summary || !chPromoIsGtSoldRow(d)) return '';
                        if (chPromoInv(d) === 0) {
                            return '<span style="color:#6c757d;">0</span>';
                        }
                        const rule = chPromoGtSoldRuleForRow(d);
                        if (!rule) return '';
                        const band = chPromoDilColorBand(chPromoDil(d));
                        const hex = chPromoDilColorHex(band);
                        const label = band === 'red' ? 'Red' : (band === 'green' ? 'Green' : 'Pink');
                        if (chPromoGtSoldIsAmazonRule(rule)) {
                            return '<span class="ch-pef-promo-cell has-val" style="color:' + hex
                                + ';font-weight:600;" title=">0 Sold · Red Dil <25% → Amazon Price">A Price</span>';
                        }
                        const pct = Number(rule.pct) || 0;
                        const sign = rule.dir === 'decrease' ? '−' : '+';
                        return '<span class="ch-pef-promo-cell has-val" style="color:' + hex
                            + ';font-weight:600;" title=">0 Sold · ' + label + ' Dil · '
                            + (rule.dir === 'decrease' ? 'Decrease' : 'Increase') + ' ' + pct
                            + '% from Std Prc">'
                            + sign + pct + '%</span>';
                    },
                }] : []),
                ...((CHANNEL_PROMO_CHANNEL === 'ebay2op' || chPromoEbaySaleUi())
                    ? [channelPromoPushPrmtColumn()]
                    : []),
                ...(CHANNEL_PROMO_HIDE_CVR_CPN ? [] : [{
                    title: chPromoUsesAmazonCvrDisc() ? 'CVR Disc.' : 'cvr %',
                    field: 'cpn_pct',
                    width: chPromoUsesAmazonCvrDisc() ? 64 : 70,
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    headerSort: true,
                    sorter: chPromoUsesAmazonCvrDisc()
                        ? function(a, b, aRow, bRow) {
                            const av = chPromoCvrDiscForRow(aRow.getData()) || 0;
                            const bv = chPromoCvrDiscForRow(bRow.getData()) || 0;
                            return av - bv;
                        }
                        : function(a, b, aRow, bRow) {
                            const valOf = function(row) {
                                const d = (row && row.getData) ? (row.getData() || {}) : {};
                                if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                                    && typeof chPromoHasSaleQty === 'function'
                                    && !chPromoHasSaleQty(d)) {
                                    return 0;
                                }
                                if (chPromoUsesLiveCvrCpnSlabs()) {
                                    const slab = chPromoEbaySlabCpn(d);
                                    if (slab != null) return Number(slab) || 0;
                                }
                                return Number(d.cpn_pct != null && d.cpn_pct !== ''
                                    ? d.cpn_pct : d._cpn_pct_applied) || 0;
                            };
                            return valOf(aRow) - valOf(bRow);
                        },
                    editable: function(cell) {
                        if (chPromoUsesAmazonCvrDisc() || chPromoUsesLiveCvrCpnSlabs()) return false;
                        return chPromoIsChildRow(cell.getRow().getData());
                    },
                    editor: (chPromoUsesAmazonCvrDisc() || chPromoUsesLiveCvrCpnSlabs()) ? undefined : 'input',
                    headerTooltip: chPromoUsesAmazonCvrDisc()
                        ? ('CVR Disc. — same rules as /amazon-tabulator-view. INV=0 → 0%. Read-only.'
                            + (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                                ? ' If discounted S PRC is below Amz, S PRC is raised to A Price (Amz label).'
                                : ''))
                        : (chPromoUsesLiveCvrCpnSlabs()
                            ? 'Live from CVR vs CPN slabs (0.01–1% → 9 … > 7% → 0). Not editable. INV=0 / AL30=0 / CVR=0 → 0. Dot = PDT daily history.'
                            : 'Live from CVR vs CPN (0.01–1% → 9 … > 7% → 0). No 0% CVR slab. INV=0 → 0. Dot = PDT daily history.'),
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (d.is_parent_summary || !chPromoIsChildRow(d)) return '';
                        if (chPromoUsesAmazonCvrDisc()) {
                            const pct = chPromoCvrDiscForRow(d);
                            const cvr = chPromoCvr(d);
                            const base = Number(d.STANDARD_PRICE) > 0
                                ? Number(d.STANDARD_PRICE)
                                : (Number(d.Price) || Number(d.price) || 0);
                            const dollars = (pct > 0 && base > 0) ? chPromoRound2(base * (pct / 100)) : 0;
                            let tip = 'CVR ' + (isFinite(cvr) ? Number(cvr).toFixed(1) : '0') + '%'
                                + ' → discount ' + (pct || 0) + '%'
                                + (dollars > 0 ? (' ≈ $' + dollars.toFixed(2) + ' off Std/Price') : '');
                            if (typeof chPromoShopifyPromoBlockedByAmz === 'function'
                                && chPromoShopifyPromoBlockedByAmz(d)) {
                                tip += ' (S PRC below Amz — raised to A Price)';
                            }
                            return '<span title="' + chPromoEscAttr(tip) + '">'
                                + fmtChPromoCvrDiscBadge(pct) + '</span>';
                        }
                        const sku = chPromoSku(d);
                        let val = cell.getValue();
                        let tip = '';
                        if (typeof chPromoIsAeStyleSpriceChannel === 'function' && chPromoIsAeStyleSpriceChannel()
                            && typeof chPromoHasSaleQty === 'function'
                            && !chPromoHasSaleQty(d)) {
                            val = 0;
                            tip = 'CVR vs CPN skipped — AL30 = 0';
                        } else if (chPromoUsesLiveCvrCpnSlabs()) {
                            const slab = chPromoEbaySlabCpn(d);
                            if (slab != null) {
                                val = slab;
                                const cvr = chPromoCvr(d);
                                const key = chPromoCvrSlabKey(cvr);
                                tip = 'CVR ' + (isFinite(cvr) ? (Math.round(cvr * 100) / 100) : 0)
                                    + '% → ' + key + ' slab → cvr % ' + slab;
                            }
                        }
                        const shown = (val === null || val === undefined || val === '') ? 0 : val;
                        const dot = chPromoHistoryDotHtml(sku, 'cpn', shown);
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:3px;"'
                            + (tip ? (' title="' + chPromoEscAttr(tip) + '"') : '') + '>'
                            + dot + fmtChPromoCell(shown, '%') + '</span>';
                    },
                    cellClick: function(e) {
                        const el = e.target.closest('.view-sku-chart') || e.target.closest('.ch-pef-hist-dot');
                        if (!el) return;
                        e.stopPropagation();
                        e.preventDefault();
                        if (typeof openEbaySkuHistoryChart === 'function') {
                            openEbaySkuHistoryChart(el.getAttribute('data-sku'), el.getAttribute('data-metric') || 'cpn');
                        }
                        return false;
                    },
                    cellEdited: function(cell) {
                        if (chPromoUsesAmazonCvrDisc() || chPromoUsesLiveCvrCpnSlabs()) return;
                        applyChPromoFromCell(cell, 'cpn');
                    },
                }]),
                ...(chPromoCvrUpDnEnabled() && typeof cvrUpDnColumn === 'function' ? [cvrUpDnColumn()] : []),
                ...(chPromoCvrUpDnEnabled() && typeof tDiscountsColumn === 'function'
                    ? [tDiscountsColumn(function(d) { return chPromoTPromoPct(d); })]
                    : []),
                ...(!CHANNEL_PROMO_HIDE_CVR_CPN && CHANNEL_PROMO_CHANNEL === 'ebay2op'
                    ? [channelPromoPushCpnColumn()]
                    : []),
                ...(!CHANNEL_PROMO_HIDE_PUSH_CPN && CHANNEL_PROMO_CHANNEL === 'temu' ? [{
                    title: 'Push CPN',
                    field: 'push_cpn',
                    width: 72,
                    hozAlign: 'center',
                    vertAlign: 'middle',
                    headerSort: true,
                    headerTooltip: CHANNEL_PROMO_CHANNEL === 'temu'
                        ? 'Push CPN — queue this CPN% (bulk from header). Worker saves coupon % and pushes S PRC to Temu.'
                        : 'Push CPN — create the public coded coupon for this CPN% if needed, then add this SKU. If CPN% changed, removes from the old coupon first. Click header to bulk selected (or visible) SKUs.',
                    titleFormatter: function() {
                        return chPromoHeaderWithDelete(
                            'Push CPN',
                            'ch-promo-push-cpn-header-btn',
                            'ch-promo-push-cpn-header-del',
                            'Bulk Push CPN for selected SKUs whose CPN% changed',
                            'Hide the Push CPN column'
                        );
                    },
                    headerClick: function(e) {
                        if (e.target.closest('.ch-promo-push-cpn-header-del')) {
                            e.stopPropagation();
                            e.preventDefault();
                            hideChannelPushCpnColumn();
                            return false;
                        }
                        if (e.target.closest('.ch-promo-push-cpn-header-btn')) {
                            e.stopPropagation();
                            e.preventDefault();
                            bulkPushChannelCpn();
                            return false;
                        }
                    },
                    formatter: function(cell) {
                        const d = cell.getRow().getData() || {};
                        if (!chPromoIsChildRow(d)) return '';
                        const sku = chPromoSku(d);
                        const cpn = chPromoCpnInt(d);
                        const last = chPromoLastCouponPct(d);
                        const status = String(d.PUSH_CPN_STATUS || '');
                        const code = d.PEF_COUPON_CODE || d.coupon_code || '';
                        if (cpn > 0 && (cpn < 5 || cpn > 80)) {
                            return '<span style="color:#adb5bd;" title="CPN% must be 5–80">—</span>';
                        }
                        if (cpn === 0 && last < 5 && status !== 'error') {
                            return '<span style="color:#adb5bd;" title="Set CPN% then click to push">—</span>';
                        }
                        let icon = '<i class="fas fa-upload"></i>';
                        let color = '#FF9900';
                        let tip = cpn > 0
                            ? (CHANNEL_PROMO_CHANNEL === 'temu'
                                ? ('Queue ' + cpn + '% CPN and push S PRC for this SKU')
                                : ('Push ' + cpn + '% public coupon (SAVE' + String(cpn).padStart(2, '0') + 'PCT) for this SKU'))
                            : (CHANNEL_PROMO_CHANNEL === 'temu' ? 'Clear pushed CPN% for this SKU' : 'Remove this SKU from coupons');
                        if (status === 'processing') {
                            icon = '<i class="fas fa-spinner fa-spin"></i>';
                            color = '#ffc107';
                            tip = 'Pushing coupon…';
                        } else if (status === 'error') {
                            icon = '<i class="fa-solid fa-xmark"></i>';
                            color = '#dc3545';
                            tip = 'Last Push CPN failed — click to retry';
                        } else if (!chPromoCpnNeedsPush(d)) {
                            icon = '<i class="fa-solid fa-check-double"></i>';
                            color = '#28a745';
                            tip = 'On ' + last + '% coupon'
                                + (code ? (' (' + code + ')') : '')
                                + ' — click to push again';
                        } else if (last >= 5 && cpn > 0 && last !== cpn) {
                            tip = 'CPN% changed ' + last + '% → ' + cpn
                                + '% — click to remove from old coupon and push to ' + cpn + '%';
                        } else if (cpn === 0 && last >= 5) {
                            icon = '<i class="fa-solid fa-xmark"></i>';
                            color = '#dc3545';
                            tip = 'CPN% is 0 — click to remove from ' + last + '% coupon';
                        }
                        const onCpn = last >= 5 || status === 'pushed';
                        return '<span style="display:inline-flex;align-items:center;justify-content:center;gap:2px;">'
                            + '<button type="button" class="btn btn-sm p-0 ch-promo-push-cpn-col-btn" '
                            + 'data-sku="' + chPromoEscAttr(sku) + '" '
                            + 'title="' + chPromoEscAttr(tip) + '" '
                            + 'style="border:none;background:none;cursor:pointer;color:' + color
                            + ';padding:0;line-height:1;vertical-align:middle;">'
                            + icon + '</button>'
                            + (onCpn && status !== 'processing'
                                ? chPromoDeleteIconBtn('ch-promo-push-cpn-del', sku, 'Remove this SKU from coupons')
                                : '')
                            + '</span>';
                    },
                    cellClick: function(e, cell) {
                        const del = e.target.closest('.ch-promo-push-cpn-del');
                        if (del) {
                            e.stopPropagation();
                            e.preventDefault();
                            deleteChannelCpnOne(cell.getRow());
                            return false;
                        }
                        const btn = e.target.closest('.ch-promo-push-cpn-col-btn');
                        if (!btn) return;
                        e.stopPropagation();
                        e.preventDefault();
                        if (btn.disabled) return false;
                        const d = cell.getRow().getData() || {};
                        if (String(d.PUSH_CPN_STATUS || '') === 'processing') return false;
                        const selected = collectChPromoSelectedRows();
                        const clickedKey = chPromoSkuKey(chPromoSku(d));
                        if (selected.length > 1 && selected.some(function(t) {
                            return chPromoSkuKey(chPromoSku(t.d)) === clickedKey;
                        })) {
                            bulkPushChannelCpn();
                            return false;
                        }
                        pushChannelCpnOne(cell.getRow());
                        return false;
                    },
                }] : []),
                ...((['ebay1', 'ebay2', 'ebay3'].indexOf(CHANNEL_PROMO_CHANNEL) !== -1)
                    ? [channelPromoPushPrcColumn()] : []),
            ];
            if (chPromoHideDilPrmt() || chPromoUsesSprcDilInsteadOfPrmt()) {
                return cols.filter(function(c) {
                    if (!c) return false;
                    if (c.field === 'prmt_pct' && chPromoHideDilPrmt()) return false;
                    if (!chPromoUsesSprcDilInsteadOfPrmt()) return true;
                    if (c.field === 'push_prmt') return chPromoEbaySaleUi();
                    return c.field !== 'cvr_up_dn'
                        && c.field !== 't_discounts'
                        && c.field !== 'zero_sold_prmt'
                        && c.field !== 'gt_sold_pct';
                });
            }
            return cols;
        }

        function initChannelPromoPricingUi() {
            syncChPromoReloadPushSwitchUi();
            $('#ch-promo-reload-push-switch').off('change.chpromoReload').on('change.chpromoReload', function() {
                const on = !!this.checked;
                const prev = chPromoPageReloadPushAllowed();
                saveChPromoPageReloadPush(on)
                    .done(function() {
                        chPromoToast(
                            'success',
                            on
                                ? 'Auto-push on — only SKUs whose saved S PRC ≠ Price are queued.'
                                : 'Auto-push off — price edits only save. Daily cron still pushes.'
                        );
                        if (!on) return;
                        window._chPromoServerBluePushStarted = false;
                        window._chPromoEbayBlueScanStarted = false;
                        window._chPromoEbayLeftoverCleared = false;
                        window._chPromoEbayBlueLeftoverPasses = 0;
                        window._chPromoEbayBlueLeftoverLastN = undefined;
                        if (typeof chPromoIsTemuPromoChannel === 'function'
                            && chPromoIsTemuPromoChannel()
                            && typeof scanAndQueueTemuListingPush === 'function') {
                            scanAndQueueTemuListingPush(chPromoSafeTable());
                        } else {
                            chPromoQueueReloadSpricePush({ delay: 0 });
                        }
                    })
                    .fail(function(xhr) {
                        chPromoPageReloadPushEnabled = prev;
                        syncChPromoReloadPushSwitchUi();
                        chPromoToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save reload-push switch');
                    });
            });
            if (!chPromoHideDilPrmt() && typeof loadChPromoDilPrmtRules === 'function') {
                chPromoLoadDilLastSlabs();
                Promise.resolve(loadChPromoDilPrmtRules()).catch(function() { /* defaults */ });
            } else if (chPromoHideDilPrmt() && typeof chPromoMarkEbaySpriceRuleReady === 'function') {
                chPromoMarkEbaySpriceRuleReady('dil');
            }
            if (typeof loadChPromoDilSgroiRules === 'function' && chPromoDilSgroiEnabled()) {
                chPromoLoadDilSgroiLastSlabs();
                Promise.resolve(loadChPromoDilSgroiRules()).catch(function() { /* defaults */ });
            }
            if (CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE && typeof loadChPromoZeroSoldDilRules === 'function') {
                chPromoLoadZeroSoldLastDilBands();
                Promise.resolve(loadChPromoZeroSoldDilRules()).then(function() {
                    if (typeof table !== 'undefined' && table) {
                        try { table.redraw(true); } catch (e) { /* ignore */ }
                    }
                    chPromoScheduleZeroSoldDilAutoApply(
                        chPromoZeroSoldUsesTemuMinRoi() ? { force: true } : {}
                    );
                }).catch(function() { /* defaults */ });
            }
            if (!CHANNEL_PROMO_HIDE_CVR_CPN && typeof loadChPromoCvrCpnRules === 'function') {
                chPromoLoadCvrLastSlabs();
                Promise.resolve(loadChPromoCvrCpnRules()).catch(function() { /* defaults */ });
            }

            $('#ch-promo-push-prc-cancel-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                if (chPromoPushPrmtPollTimer) {
                    cancelChannelPushPrmtJob();
                    return;
                }
                if (chPromoPushCpnPollTimer) {
                    cancelChannelPushCpnJob();
                    return;
                }
                if (chPromoPushQueueEnabled) {
                    cancelChannelPushPrcJob();
                    return;
                }
                if (!confirm('Cancel remaining Push Prc?')) return;
                chPromoPushPrcCancel = true;
                chPromoToast('success', 'Push Prc cancel requested');
            });

            // Resume background Push Prc progress after refresh (eBay queue)
            if (chPromoPushQueueEnabled) {
                pollChannelPushPrcStatus();
                $.ajax({
                    url: CH_PROMO_PUSH_QUEUE_URL + '/status',
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    timeout: 15000,
                }).done(function(resp) {
                    if (resp && resp.active) startChannelPushPrcPoll();
                });
            }

            if (chPromoPushPrmtQueueEnabled) {
                pollChannelPushPrmtStatus();
                $.ajax({
                    url: CH_PROMO_PUSH_PRMT_QUEUE_URL + '/status',
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    timeout: 15000,
                }).done(function(resp) {
                    if (resp && resp.active) startChannelPushPrmtPoll();
                    else if (resp && resp.tasks && resp.tasks.length) {
                        applyChannelPushPrmtTaskStatusesToTable(resp.tasks);
                    }
                });
                (function bindPrmtStatusReplay() {
                    if (typeof table === 'undefined' || !table || !table.on) {
                        setTimeout(bindPrmtStatusReplay, 400);
                        return;
                    }
                    if (table._chPromoPrmtReplayBound) return;
                    table._chPromoPrmtReplayBound = true;
                    table.on('dataLoaded', function() {
                        if (chPromoPushPrmtLastTasks && chPromoPushPrmtLastTasks.length) {
                            applyChannelPushPrmtTaskStatusesToTable(chPromoPushPrmtLastTasks);
                        } else {
                            pollChannelPushPrmtStatus();
                        }
                    });
                    table.on('renderComplete', function() {
                        if (!chPromoPushPrmtLastTasks || !chPromoPushPrmtLastTasks.length) return;
                        chPromoEachTableRow(function(row, d) {
                            if (String(d.PUSH_SALE_STATUS || '') === 'processing') {
                                chPromoRefreshPushCell(row, 'push_prmt', '.ch-promo-push-prmt-btn', 'PUSH_SALE_STATUS', 'Pushing PRMT%…');
                            }
                        });
                    });
                })();
            }

            if (chPromoPushCpnQueueEnabled) {
                pollChannelPushCpnStatus();
                $.ajax({
                    url: CH_PROMO_PUSH_CPN_QUEUE_URL + '/status',
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    timeout: 15000,
                }).done(function(resp) {
                    if (resp && resp.active) startChannelPushCpnPoll();
                });
            }

            if (!chPromoHideDilPrmt()) $('#ch-promo-dil-vs-prmt-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                const modalEl = document.getElementById('chPromoDilVsPrmtModal');
                if (!modalEl) return;
                if (chPromoIsEbayChannel()) {
                    const help = document.getElementById('ch-promo-dil-prmt-help');
                    if (help) {
                        help.innerHTML = 'Shared Dil vs PRMT (<strong>all marketplaces</strong>): '
                            + '<strong>0.01–3%</strong> … <strong>21–24%</strong>, then <strong>24–25%</strong> '
                            + '(Dil 0% uses the first row). Save on this page updates every marketplace. '
                            + 'On eBay, Dil is <strong>listing-wise</strong> '
                            + '(Σ OV L30 ÷ Σ INV by variation item id). Changing <strong>any</strong> slab number '
                            + 'immediately fills the <strong>PRMT %</strong> column. '
                            + '<strong>PRMT% auto-applies when Dil slab changes</strong> on <strong>all SKUs in the table</strong> '
                            + '(no E L30 condition). '
                            + '<strong>Save &amp; Apply</strong> stores the slabs and applies PRMT% to selected (or all visible) SKUs. '
                            + 'If the listing’s total INV is 0, SKU PRMT% is <strong>0</strong>.';
                    }
                } else if (chPromoUsesAmazonDilPrmtSlabs()) {
                    const help = document.getElementById('ch-promo-dil-prmt-help');
                    if (help) {
                        help.innerHTML = 'Shared Dil vs PRMT (<strong>all marketplaces</strong>): '
                            + '<strong>0.01–3%</strong> … <strong>21–24%</strong>, then <strong>24–25%</strong>. '
                            + 'Save on this page updates every marketplace. Dil is <strong>SKU-wise</strong> (OV L30 ÷ INV). '
                            + '<strong>PRMT% auto-applies when Dil slab changes</strong> on selected or visible SKUs. '
                            + '<strong>Save Rule</strong> stores the slabs. '
                            + 'If <strong>INV = 0</strong>, PRMT% is <strong>0</strong>.'
                            + (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                                ? ' If discounted S PRC is <strong>below Amz price</strong>, S PRC is raised to A Price (Amz label).'
                                : '');
                    }
                } else if (CHANNEL_PROMO_CHANNEL === 'temu' || CHANNEL_PROMO_CHANNEL === 'temu2' || CHANNEL_PROMO_CHANNEL === 'temu3') {
                    const help = document.getElementById('ch-promo-dil-prmt-help');
                    if (help) {
                        help.innerHTML = 'Map Dil% slabs to PRMT%. On Temu, Dil is <strong>SKU-wise</strong> '
                            + '(OV L30 ÷ INV). <strong>PRMT% auto-applies when Dil slab changes</strong> '
                            + 'on each SKU — parent rows are not changed. '
                            + '<strong>Save Rule</strong> stores the slabs. '
                            + 'If INV is 0, PRMT% is <strong>0</strong>.';
                    }
                } else if (CHANNEL_PROMO_CHANNEL === 'aliexpress' || CHANNEL_PROMO_CHANNEL === 'shein') {
                    const help = document.getElementById('ch-promo-dil-prmt-help');
                    if (help) {
                        help.innerHTML = 'Map Dil% slabs to PRMT%. Dil is <strong>SKU-wise</strong> '
                            + '(OV L30 ÷ INV). Changing any slab number fills the <strong>PRMT %</strong> column. '
                            + '<strong>PRMT% auto-applies when Dil slab changes</strong> on '
                            + '<strong>selected or visible SKUs</strong>'
                            + (CHANNEL_PROMO_CHANNEL === 'aliexpress'
                                ? ' with <strong>AL30 &gt; 0</strong> only. If <strong>AL30 = 0</strong>, this rule is skipped (use <strong>0 sold vs ROI</strong>).'
                                : ' (no AL30 filter — row checkboxes not required).')
                            + ' <strong>S PRC for sold SKUs comes from <em>Dil vs Target SGROI</em></strong> (the SGROI button), not from this PRMT% table. '
                            + '<strong>Save Rule</strong> stores the slabs. If INV is 0, PRMT% is <strong>0</strong>.';
                    }
                } else if (CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES) {
                    const help = document.getElementById('ch-promo-dil-prmt-help');
                    if (help) {
                        help.innerHTML = 'Map Dil% slabs to PRMT% for <strong>sold</strong> SKUs ('
                            + chPromoSoldFieldLabel() + ' &gt; 0). '
                            + 'Dil is SKU-wise (OV L30 ÷ INV). <strong>0 Sold</strong> uses the separate '
                            + '<strong>0 Sold</strong> button'
                            + (chPromoZeroSoldUsesAmazonPrice()
                                ? ' (Apply Amazon Price to S PRC)'
                                : ' (Dil Color Red / Green / Pink)')
                            + '. '
                            + '<strong>PRMT% auto-applies when Dil slab changes</strong> on each sold SKU. '
                            + '<strong>Save Rule</strong> stores the slabs. '
                            + 'If INV is 0, PRMT% is <strong>0</strong>.';
                    }
                } else if (CHANNEL_PROMO_CHANNEL === 'reverb') {
                    const help = document.getElementById('ch-promo-dil-prmt-help');
                    if (help) {
                        help.innerHTML = 'Shared Dil vs PRMT (<strong>0.01–3%</strong> … <strong>24–25%</strong>) — same table as /ebay-tabulator-view. '
                            + 'Dil is SKU-wise (OV L30 ÷ INV). '
                            + '<strong>PRMT% auto-applies when Dil slab changes</strong> '
                            + 'on SKUs with <strong>RV L30 &gt; 0</strong>. '
                            + '<strong>Save Rule</strong> stores the slabs. '
                            + 'S PRC = Std × (1 − (PRMT% + cvr%)/100), then auto-pushes when it differs from Price. '
                            + 'If INV is 0, PRMT% is <strong>0</strong>.';
                    }
                }
                renderChPromoDilPrmtModalTable();
                loadChPromoDilPrmtRules();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });

            $('#ch-promo-push-prmt-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                if (typeof table === 'undefined' || !table) {
                    chPromoToast('error', 'Load data first');
                    return;
                }
                const selected = collectChPromoSelectedRows();
                let targets = selected;
                let scopeLabel = 'selected';
                if (!targets.length) {
                    targets = collectChPromoVisibleRows();
                    scopeLabel = 'all visible';
                }
                if (!targets.length) {
                    chPromoToast('error', 'No rows to push');
                    return;
                }
                if (!confirm(
                    'Apply Dil→PRMT and save for ' + targets.length + ' ' + scopeLabel + ' SKU(s) on '
                    + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL) + '?'
                )) return;

                const $btn = $('#ch-promo-prmt-menu-btn');
                const html = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>…');
                Promise.resolve(applyChPromoDilPrmtToTargets(targets, scopeLabel)).finally(function() {
                    $btn.prop('disabled', false).html(html);
                });
            });

            $('#ch-promo-dil-prmt-apply-btn').off('click.chpromo').on('click.chpromo', saveAndApplyChPromoDilPrmt);
            $(document).off('input.chPromoDilCascade change.chPromoDilCascade', '#ch-promo-dil-prmt-tbody .ch-promo-dil-prmt-input')
                .on('input.chPromoDilCascade change.chPromoDilCascade', '#ch-promo-dil-prmt-tbody .ch-promo-dil-prmt-input', function() {
                    chPromoOnDilPrmtNumberChanged(this);
                });
            $('#ch-promo-dil-prmt-add-row-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                chPromoAddDilPrmtRow();
            });
            $('#chPromoDilVsPrmtModal').off('shown.bs.modal.chpromoCount').on('shown.bs.modal.chpromoCount', function() {
                chPromoRefreshDilPrmtCounts();
            });
            $('#ch-promo-dil-prmt-restore-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                chPromoRestoreDeletedDilPrmtRows();
            });
            $(document).off('click.chPromoDilRemoveRow', '#ch-promo-dil-prmt-tbody .ch-promo-dil-prmt-remove-row')
                .on('click.chPromoDilRemoveRow', '#ch-promo-dil-prmt-tbody .ch-promo-dil-prmt-remove-row', function(e) {
                    e.preventDefault();
                    chPromoRemoveDilPrmtRow(String($(this).closest('tr').attr('data-key') || ''));
                });
            $(document).off('change.chPromoDilRange', '#ch-promo-dil-prmt-tbody .ch-promo-dil-prmt-range')
                .on('change.chPromoDilRange', '#ch-promo-dil-prmt-tbody .ch-promo-dil-prmt-range', function() {
                    chPromoOnDilPrmtRangeChanged();
                });

            $('#ch-promo-dil-vs-sgroi-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                const modalEl = document.getElementById('chPromoDilVsSgroiModal');
                if (!modalEl) return;
                renderChPromoDilSgroiModalTable();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
            $('#ch-promo-dil-sgroi-apply-btn').off('click.chpromo').on('click.chpromo', saveChPromoDilSgroiRulesOnly);
            $(document).off('input.chPromoDilSgroiCascade change.chPromoDilSgroiCascade', '#ch-promo-dil-sgroi-tbody .ch-promo-dil-sgroi-input')
                .on('input.chPromoDilSgroiCascade change.chPromoDilSgroiCascade', '#ch-promo-dil-sgroi-tbody .ch-promo-dil-sgroi-input', function() {
                    chPromoOnDilSgroiNumberChanged(this);
                });

            if (CHANNEL_PROMO_SHOW_ZERO_SOLD_RULES) {
                $('#ch-promo-zero-sold-rules-btn').off('click.chpromo').on('click.chpromo', function(e) {
                    e.preventDefault();
                    const modalEl = document.getElementById('chPromoZeroSoldPrmtModal');
                    if (!modalEl) return;
                    if (!chPromoZeroSoldUsesAmazonPrice()) {
                        renderChPromoZeroSoldPrmtModalTable();
                        loadChPromoDilPrmtRules();
                    } else {
                        $('#ch-promo-zero-sold-prmt-status').text('Apply Amazon Price to S PRC.');
                    }
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                });

                $('#ch-promo-zero-sold-prmt-apply-btn').off('click.chpromo').on('click.chpromo', async function() {
                    if (chPromoZeroSoldUsesAmazonPrice()) {
                        await saveAndApplyChPromoZeroSoldAmazon({ push: false });
                        return;
                    }
                    const selected = collectChPromoSelectedRows();
                    let targets = selected;
                    let label = 'selected';
                    if (!targets.length) {
                        targets = collectChPromoVisibleRows();
                        label = 'all visible';
                        if (!targets.length) {
                            chPromoToast('error', 'No rows to apply');
                            return;
                        }
                        if (!confirm('No rows selected — save 0 Sold Dil color rules and apply PRMT% to visible 0 Sold row(s)?')) {
                            return;
                        }
                    }
                    const $btn = $('#ch-promo-zero-sold-prmt-apply-btn');
                    const html = $btn.html();
                    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Applying…');
                    try {
                        await saveChPromoDilPrmtRules();
                        await applyChPromoDilPrmtToTargets(targets, label, { zeroSoldOnly: true });
                    } catch (xhr) {
                        chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
                    } finally {
                        $btn.prop('disabled', false).html(html);
                    }
                });

                $('#ch-promo-zero-sold-amz-push-btn').off('click.chpromo').on('click.chpromo', function() {
                    saveAndApplyChPromoZeroSoldAmazon({ push: true });
                });

                $('#ch-promo-push-zero-sold-btn').off('click.chpromo').on('click.chpromo', function(e) {
                    e.preventDefault();
                    if (typeof table === 'undefined' || !table) {
                        chPromoToast('error', 'Load data first');
                        return;
                    }
                    if (chPromoZeroSoldUsesAmazonPrice()) {
                        saveAndApplyChPromoZeroSoldAmazon({ push: true });
                        return;
                    }
                    const selected = collectChPromoSelectedRows();
                    let targets = selected;
                    let scopeLabel = 'selected';
                    if (!targets.length) {
                        targets = collectChPromoVisibleRows();
                        scopeLabel = 'all visible';
                    }
                    if (!targets.length) {
                        chPromoToast('error', 'No rows to push');
                        return;
                    }
                    if (!confirm(
                        'Apply 0 Sold Dil color → PRMT and save for ' + scopeLabel + ' 0 Sold SKU(s) on '
                        + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL) + '?'
                    )) return;

                    const $btn = $('#ch-promo-zero-sold-menu-btn');
                    const html = $btn.html();
                    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>…');
                    Promise.resolve(applyChPromoDilPrmtToTargets(targets, scopeLabel, { zeroSoldOnly: true })).finally(function() {
                        $btn.prop('disabled', false).html(html);
                    });
                });
            }

            if (CHANNEL_PROMO_SHOW_GT_SOLD_RULES) {
                loadChPromoGtSoldPrcRules();
                $('#ch-promo-gt-sold-rule-btn').off('click.chpromo').on('click.chpromo', function(e) {
                    e.preventDefault();
                    const modalEl = document.getElementById('chPromoGtSoldPrcModal');
                    if (!modalEl) return;
                    renderChPromoGtSoldPrcModalTable();
                    loadChPromoGtSoldPrcRules();
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                });
                $('#ch-promo-gt-sold-prc-save-btn').off('click.chpromo').on('click.chpromo', async function() {
                    const $btn = $(this);
                    const html = $btn.html();
                    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving…');
                    try {
                        await saveChPromoGtSoldPrcRules();
                        chPromoToast('success', '>0 Sold rules saved');
                    } catch (xhr) {
                        chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
                    } finally {
                        $btn.prop('disabled', false).html(html);
                    }
                });
                $('#ch-promo-gt-sold-prc-apply-btn').off('click.chpromo').on('click.chpromo', function() {
                    saveAndApplyChPromoGtSoldPrc({ push: false });
                });
                $('#ch-promo-gt-sold-prc-push-btn').off('click.chpromo').on('click.chpromo', function() {
                    saveAndApplyChPromoGtSoldPrc({ push: true });
                });
                $(document).off('input.chpromoGtSold change.chpromoGtSold', '#ch-promo-gt-sold-prc-table .ch-promo-gt-sold-pct-input, #ch-promo-gt-sold-prc-table .ch-promo-gt-sold-dir-select')
                    .on('input.chpromoGtSold change.chpromoGtSold', '#ch-promo-gt-sold-prc-table .ch-promo-gt-sold-pct-input, #ch-promo-gt-sold-prc-table .ch-promo-gt-sold-dir-select', function() {
                        chPromoRefreshGtSoldRulePreviews();
                    });
            }

            if (!CHANNEL_PROMO_HIDE_CVR_CPN) $('#ch-promo-cvr-vs-cpn-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                const modalEl = document.getElementById('chPromoCvrVsCpnModal');
                if (!modalEl) return;
                if (CHANNEL_PROMO_CHANNEL === 'reverb') {
                    const help = document.getElementById('ch-promo-cvr-cpn-help');
                    if (help) {
                        help.innerHTML = 'Map CVR% slabs to <strong>cvr %</strong> (same as /ebay-tabulator-view). '
                            + '<strong>cvr % auto-applies when CVR slab changes</strong> on SKUs with '
                            + '<strong>RV L30 &gt; 0</strong>. '
                            + 'S PRC = Std × (1 − (PRMT% + cvr%)/100), then auto-pushes when it differs from Price.';
                    }
                } else if (chPromoIsEbayChannel()) {
                    const help = document.getElementById('ch-promo-cvr-cpn-help');
                    if (help) {
                        help.innerHTML = 'Map CVR% slabs to <strong>CPN %</strong>. '
                            + (CH_PEF_CVR_CPN_SKIP_ZERO ? 'There is no <strong>0%</strong> CVR slab. ' : '')
                            + 'Change a slab to autofill rows below by <strong>−1</strong> each (min 0). '
                            + '<strong>Save Rule</strong> stores the slabs. '
                            + '<strong>CPN% auto-applies when CVR slab changes</strong> on SKUs with '
                            + '<strong>eBay sale (E L30) &gt; 0</strong> (database only — no eBay coupon).';
                    }
                } else if (CHANNEL_PROMO_CHANNEL === 'aliexpress') {
                    const help = document.getElementById('ch-promo-cvr-cpn-help');
                    if (help) {
                        help.innerHTML = 'Map CVR% slabs to <strong>CPN %</strong> (no 0% slab). '
                            + 'Change a slab to autofill rows below by <strong>−1</strong> each (min 0). '
                            + '<strong>Save Rule</strong> stores the slabs. '
                            + '<strong>cvr %</strong> live-fills from each SKU’s AliExpress CVR '
                            + '(orders ÷ views). <strong>AL30 = 0</strong>, <strong>INV = 0</strong>, '
                            + 'or <strong>CVR = 0%</strong> → CPN is <strong>0</strong> '
                            + '(database only — no marketplace coupon).';
                    }
                } else if (chPromoUsesAmazonCvrDisc()) {
                    const help = document.getElementById('ch-promo-cvr-cpn-help');
                    if (help) {
                        help.innerHTML = 'Same CVR Disc map as <strong>/amazon-tabulator-view</strong>: '
                            + '<strong>0.01–1% → 9</strong> … '
                            + '<strong>6.5–7% → 1</strong>, <strong>&gt; 7% → 0</strong> (no 0% slab). '
                            + '<strong>INV = 0</strong> or <strong>CVR = 0%</strong> → Disc% is <strong>0</strong>. '
                            + '<strong>Apply</strong> saves rules and refreshes the <strong>CVR Disc.</strong> column '
                            + '(all SKUs — no sold filter). '
                            + 'S PRC = Std × (1 − (PRMT% + CVR Disc%)/100).'
                            + (CHANNEL_PROMO_CHANNEL === 'shopify_b2c'
                                ? ' If that S PRC is <strong>below Amz price</strong>, it is raised to A Price (Amz label).'
                                : '');
                    }
                }
                renderChPromoCvrCpnModalTable();
                loadChPromoCvrCpnRules();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });

            if (!CHANNEL_PROMO_HIDE_CVR_CPN) $('#ch-promo-push-cpn-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                if (typeof table === 'undefined' || !table) {
                    chPromoToast('error', 'Load data first');
                    return;
                }
                const selected = collectChPromoSelectedRows();
                let targets = selected;
                let scopeLabel = 'selected';
                if (!targets.length) {
                    targets = collectChPromoVisibleRows();
                    scopeLabel = 'all visible';
                }
                if (!targets.length) {
                    chPromoToast('error', 'No rows to push');
                    return;
                }
                if (!confirm(
                    'Apply CVR→CPN and save for ' + targets.length + ' ' + scopeLabel + ' SKU(s) on '
                    + (chPromoCfg.label || CHANNEL_PROMO_CHANNEL) + '?'
                    + (CHANNEL_PROMO_CHANNEL === 'ebay1'
                        ? '\n\neBay1: pushes a PUBLIC coded coupon (code SAVE{nn}PCT), starts now, 30 days.\n'
                            + 'Same CPN% reuses the existing campaign and adds the SKU.'
                        : (CHANNEL_PROMO_CHANNEL === 'reverb'
                            ? '\n\nS PRC = Std × (1 − (PRMT% + CPN%)/100). No Reverb marketplace coupon push.'
                            : ''))
                )) return;

                const $btn = $('#ch-promo-cpn-menu-btn');
                const html = $btn.html();
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>…');
                Promise.resolve(applyChPromoCvrCpnToTargets(targets, scopeLabel))
                    .then(function() {
                        if (CHANNEL_PROMO_CHANNEL === 'ebay1') {
                            return pushEbay1CodedCouponsForTargets(targets);
                        }
                        if (chPromoPushCpnQueueEnabled) {
                            const eligible = targets.filter(function(t) {
                                return chPromoIsChildRow(t.d) && chPromoCpnNeedsPush(t.d);
                            });
                            if (!eligible.length) return;
                            return queueChannelPushCpnRows(eligible);
                        }
                    })
                    .finally(function() {
                        $btn.prop('disabled', false).html(html);
                    });
            });

            if (!CHANNEL_PROMO_HIDE_CVR_CPN) {
                $('#ch-promo-cvr-cpn-save-btn').off('click.chpromo').on('click.chpromo', saveChPromoCvrCpnRulesOnly);
                if (chPromoUsesAmazonCvrDisc()) {
                    $('#ch-promo-cvr-cpn-apply-btn').off('click.chpromo').on('click.chpromo', saveAndApplyChPromoCvrCpn);
                }
                $(document).off('input.chPromoCvrCascade change.chPromoCvrCascade', '#ch-promo-cvr-cpn-tbody .ch-promo-cvr-cpn-input');
                if (!chPromoUsesAmazonCvrDisc()) {
                    $(document).on('input.chPromoCvrCascade change.chPromoCvrCascade', '#ch-promo-cvr-cpn-tbody .ch-promo-cvr-cpn-input', function() {
                        cascadeChPromoCvrCpnFromInput(this);
                    });
                }
            }

            $(document).off('change.chpromo', '.ch-pef-appr-cb').on('change.chpromo', '.ch-pef-appr-cb', function() {
                if (typeof table === 'undefined' || !table) return;
                const sku = String($(this).attr('data-sku') || '');
                if (!sku) return;
                const row = table.getRows().find(function(r) {
                    return chPromoSku(r.getData()) === sku;
                });
                if (!row) return;
                if ($(this).is(':checked')) {
                    applyChPromoApprDiscount(row);
                } else {
                    clearChPromoApprDiscount(row, { save: true, redraw: true });
                }
            });

            $(document).off('click.chpromo', '.ch-promo-push-prc-btn').on('click.chpromo', '.ch-promo-push-prc-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                if (typeof table === 'undefined' || !table) return;
                const $btn = $(this);
                if ($btn.prop('disabled')) return;
                const sku = String($btn.attr('data-sku') || '');
                const row = table.getRows().find(function(r) {
                    return chPromoSkuKey(chPromoSku(r.getData())) === chPromoSkuKey(sku);
                });
                if (!row) {
                    chPromoToast('error', 'Row not found');
                    return;
                }
                // Multi-select → bulk (same as Amazon Push Prc column)
                pushChannelStdPrcWithPromos($btn, row);
            });

            $(document).off('click.chpromo', '.ch-promo-push-prc-header-btn').on('click.chpromo', '.ch-promo-push-prc-header-btn', function(e) {
                e.preventDefault();
                e.stopPropagation();
                bulkPushChannelPrcSelected();
            });

            $('#ch-promo-sprice-recalc-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                clearAndAutopopulateChannelSprice();
            });
            if (CHANNEL_PROMO_CHANNEL !== 'ebay1' && CHANNEL_PROMO_CHANNEL !== 'ebay2' && CHANNEL_PROMO_CHANNEL !== 'ebay3') {
                $('#ch-promo-sprice-vs-tpromo-btn').off('click.chpromo').on('click.chpromo', function(e) {
                    e.preventDefault();
                    fillSpriceFromTPromo();
                });
                $('#ch-promo-sprice-vs-tpromo-del-btn').off('click.chpromo').on('click.chpromo', function(e) {
                    e.preventDefault();
                    clearSpriceFromTPromo();
                });
            }
            $('#ch-promo-end-sales-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                endAllChannelSales();
            });
            $('#ch-promo-end-coupons-btn').off('click.chpromo').on('click.chpromo', function(e) {
                e.preventDefault();
                endAllChannelCoupons();
            });
            if (CHANNEL_PROMO_SHOW_ZERO_SOLD_DIL_RULE) {
                $('#ch-promo-zero-sold-vs-dil-btn').off('click.chpromo').on('click.chpromo', function(e) {
                    e.preventDefault();
                    const modalEl = document.getElementById('chPromoZeroSoldVsDilModal');
                    if (!modalEl) return;
                    renderChPromoZeroSoldDilModalTable();
                    loadChPromoZeroSoldDilRules();
                    chPromoZeroSoldDilSetRunUi('idle');
                    chPromoZeroSoldDilSetProgress('', false);
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                });
                $('#chPromoZeroSoldVsDilModal').off('shown.bs.modal.chpromozs').on('shown.bs.modal.chpromozs', function() {
                    renderChPromoZeroSoldPie();
                });
                $('#chPromoZeroSoldVsDilModal').off('hidden.bs.modal.chpromozs').on('hidden.bs.modal.chpromozs', function() {
                    $('#ch-promo-zs-hist-wrap').removeClass('is-open');
                    if (chPromoZsPieChart) { chPromoZsPieChart.destroy(); chPromoZsPieChart = null; }
                    if (chPromoZsHistChart) { chPromoZsHistChart.destroy(); chPromoZsHistChart = null; }
                });
                $(document).off('click.chpromozs', '.ch-zs-hist-dot').on('click.chpromozs', '.ch-zs-hist-dot', function() {
                    chPromoZsOpenHist($(this).data('band') || 'zero');
                });
                $('#ch-promo-zs-hist-close').off('click.chpromozs').on('click.chpromozs', function() {
                    $('#ch-promo-zs-hist-wrap').removeClass('is-open');
                });
                $('#ch-promo-zero-sold-dil-apply-btn').off('click.chpromo').on('click.chpromo', saveAndApplyChPromoZeroSoldDil);
                $(document).off('input.chPromoZeroSoldDilAuto change.chPromoZeroSoldDilAuto', '#ch-promo-zero-sold-dil-tbody .ch-promo-zero-sold-dil-roi-input');
                $(document).on('input.chPromoZeroSoldDilAuto change.chPromoZeroSoldDilAuto', '#ch-promo-zero-sold-dil-tbody .ch-promo-zero-sold-dil-roi-input', function() {
                    readChPromoZeroSoldDilRulesFromModal();
                    chPromoScheduleZeroSoldDilAutoApply({ force: true });
                });
                $(document).off('input.chPromoZeroSoldMinRoiAuto change.chPromoZeroSoldMinRoiAuto', '#ch-promo-zero-sold-min-roi');
                $(document).on('input.chPromoZeroSoldMinRoiAuto change.chPromoZeroSoldMinRoiAuto', '#ch-promo-zero-sold-min-roi', function() {
                    chPromoZeroSoldMinRoi = chPromoZeroSoldReadMinRoi();
                    chPromoScheduleZeroSoldDilAutoApply({ force: true });
                });
                $('#ch-promo-zero-sold-dil-save-btn').off('click.chpromo').on('click.chpromo', async function(e) {
                    e.preventDefault();
                    const $btn = $(this);
                    const html = $btn.html();
                    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving…');
                    try {
                        await saveChPromoZeroSoldDilRules();
                        if (typeof table !== 'undefined' && table) {
                            try { table.redraw(true); } catch (err) { /* ignore */ }
                        }
                        chPromoToast('success', '0 Sold rules saved for this page.');
                    } catch (xhr) {
                        chPromoToast('error', 'Save failed: ' + ((xhr && xhr.responseJSON && xhr.responseJSON.message) || 'error'));
                    } finally {
                        $btn.prop('disabled', false).html(html);
                    }
                });
                $('#ch-promo-zero-sold-dil-pause-btn').off('click.chpromo').on('click.chpromo', function(e) {
                    e.preventDefault();
                    pauseChPromoZeroSoldDilRun();
                });
            }
            bindEbaySpriceAutofill();
            if (chPromoPrmtCpnComboEnabled() || chPromoEbayStdMinusPrmtCpnEnabled()) {
                $('#ch-promo-sprice-recalc-btn').attr(
                    'title',
                    (CHANNEL_PROMO_CHANNEL === 'shopify_b2c')
                        ? 'Clear S PRC, then refill: S PRC = Std × (1 − (PRMT% + CVR Disc%)/100) — same as /amazon-tabulator-view. If that S PRC is below Amz price, it is raised to A Price (Amz label). Auto-pushes when it differs from live Price. Skips INV = 0.'
                        : (CHANNEL_PROMO_CHANNEL === 'reverb'
                            ? 'Clear S PRC, then refill: S PRC = Std × (1 − (PRMT% + cvr%)/100). Auto-pushes when it differs from live Price. Skips INV = 0.'
                            : 'Clear S PRC, then refill: S PRC = Std × (1 − (PRMT% + CPN%)/100). If both % are 0, S PRC = Std. No marketplace push. Skips INV = 0.')
                );
            } else if (chPromoReverbComboEnabled()) {
                $('#ch-promo-sprice-recalc-btn').attr(
                    'title',
                    '> 0 Sprice Vs Dil Rule: S PRC = Std × (1 − (PRMT% + 0 Sold PRMT%)/100) for RV L30 > 0 (first slab 0.1–20%). If both % are 0, S PRC = Std. No marketplace push. Skips INV = 0.'
                );
            }
        }

        // Export + auto-init
        window.channelPromoPricingColumns = channelPromoPricingColumns;
        window.channelPromoAnalyticsColumns = function() {
            const hide = {
                push_prmt: 1,
                push_std_prc: 1,
                push_prc: 1,
                dsc_pct: 1,
                dsc: 1,
                appr: 1,
            };
            if (CHANNEL_PROMO_HIDE_PUSH_CPN || CHANNEL_PROMO_CHANNEL !== 'temu') hide.push_cpn = 1;
            if (chPromoHideDilPrmt()) hide.prmt_pct = 1;
            if (CHANNEL_PROMO_HIDE_CVR_CPN) hide.cpn_pct = 1;
            if (chPromoUsesSprcDilInsteadOfPrmt()) {
                hide.prmt_pct = 1;
                hide.cvr_up_dn = 1;
                hide.t_discounts = 1;
                hide.zero_sold_prmt = 1;
                hide.gt_sold_pct = 1;
                hide.push_prmt = 1;
            }
            return (channelPromoPricingColumns() || []).filter(function(c) {
                return c && !hide[c.field];
            });
        };
        window.channelPromoPushPrmtColumn = channelPromoPushPrmtColumn;
        window.channelPromoPushCpnColumn = channelPromoPushCpnColumn;
        window.channelPromoPushStdPrcColumn = channelPromoPushStdPrcColumn;
        window.channelPromoPushPrcColumn = channelPromoPushPrcColumn;
        window.hideChannelPushPrcColumn = hideChannelPushPrcColumn;
        window.chPromoHeaderWithDelete = chPromoHeaderWithDelete;
        window.chPromoDeleteIconBtn = chPromoDeleteIconBtn;
        window.deleteChannelSaleEventOne = deleteChannelSaleEventOne;
        window.bulkDeleteChannelSaleEvent = bulkDeleteChannelSaleEvent;
        window.deleteChannelCpnOne = deleteChannelCpnOne;
        window.bulkDeleteChannelCpn = bulkDeleteChannelCpn;
        window.deleteChannelStdPrcStatusOne = deleteChannelStdPrcStatusOne;
        window.bulkDeleteChannelStdPrcStatus = bulkDeleteChannelStdPrcStatus;
        window.hideChannelPushStdPrcColumn = hideChannelPushStdPrcColumn;
        window.hideChannelPushCpnColumn = hideChannelPushCpnColumn;
        window.chPromoTemuSpriceFromStdPrmtCpn = chPromoTemuSpriceFromStdPrmtCpn;
        window.chPromoIsEndedListing = chPromoIsEndedListing;
        window.chPromoSpriceFromStdTPromo = chPromoSpriceFromStdTPromo;
        window.chPromoLiveSprice = chPromoLiveSprice;
        window.chPromoTableSprice = chPromoTableSprice;
        window.chPromoSavedOrLiveSprice = chPromoSavedOrLiveSprice;
        window.chPromoPushSpriceAmount = chPromoPushSpriceAmount;
        window.chPromoRuleSpriceAmount = chPromoRuleSpriceAmount;
        window.chPromoQueueReloadSpricePush = chPromoQueueReloadSpricePush;
        window.chPromoPageDisplayedSprice = chPromoPageDisplayedSprice;
        window.chPromoDilSgroiRuleSprice = chPromoDilSgroiRuleSprice;
        window.chPromoDilSgroiForRow = chPromoDilSgroiForRow;
        window.chPromoOverwriteStoredSpriceFromRules = chPromoOverwriteStoredSpriceFromRules;
        window.applyChannelSpriceFromStdChange = applyChannelSpriceFromStdChange;
        window.chPromoPersistClearThenSprice = chPromoPersistClearThenSprice;
        window.chPromoSpriceFromStdPrmtCpnWith = chPromoSpriceFromStdPrmtCpnWith;
        window.chPromoEbayStdMinusPrmtCpnEnabled = chPromoEbayStdMinusPrmtCpnEnabled;
        window.autopopulateEbaySpriceFromStdPrmtCpn = autopopulateEbaySpriceFromStdPrmtCpn;
        window.chPromoPrmtCpnComboEnabled = chPromoPrmtCpnComboEnabled;
        window.chPromoIsFairePromoChannel = chPromoIsFairePromoChannel;
        window.chPromoUsesPrmtCpnDiscountedStart = chPromoUsesPrmtCpnDiscountedStart;
        window.chPromoPlanSaleSprice = chPromoPlanSaleSprice;
        window.chPromoPaintPushStdPrcSpinner = chPromoPaintPushStdPrcSpinner;
        window.chPromoRefreshPushStdPrcCell = chPromoRefreshPushStdPrcCell;
        window.computeChannelPushPrcPlan = computeChannelPushPrcPlan;
        window.chPromoPrmtForRow = chPromoPrmtForRow;
        window.chPromoEbaySlabPrmt = chPromoEbaySlabPrmt;
        window.chPromoEbaySlabCpn = chPromoEbaySlabCpn;
        window.chPromoSyncEbayCpnColumnFromSlabs = chPromoSyncEbayCpnColumnFromSlabs;
        window.chPromoCvrDiscForRow = chPromoCvrDiscForRow;
        window.chPromoShopifyPromoBlockedByAmz = chPromoShopifyPromoBlockedByAmz;
        window.chPromoFloorShopifySpriceToAmz = chPromoFloorShopifySpriceToAmz;
        window.chPromoCapSpriceToAmz = chPromoCapSpriceToAmz;
        window.chPromoStdBase = chPromoStdBase;
        window.chPromoSyncEbayPrmtColumnFromSlabs = chPromoSyncEbayPrmtColumnFromSlabs;
        window.chPromoDilColorBand = chPromoDilColorBand;
        window.chPromoZeroSoldGroiForRow = chPromoZeroSoldGroiForRow;
        window.chPromoZeroSoldDisplayGroi = chPromoZeroSoldDisplayGroi;
        window.chPromoZeroSoldRuleSprice = chPromoZeroSoldRuleSprice;
        window.chPromoTemuZeroSoldOwnsSprice = chPromoTemuZeroSoldOwnsSprice;
        window.chPromoTemuZeroSoldSprice = chPromoTemuZeroSoldSprice;
        window.chPromoIsZeroSoldRow = chPromoIsZeroSoldRow;
        window.chPromoLmp = chPromoLmp;
        window.chPromoSgroiAtPrice = chPromoSgroiAtPrice;
        window.chPromoEbayShouldCapToLmp = chPromoEbayShouldCapToLmp;
        window.chPromoCapSpriceToLmp = chPromoCapSpriceToLmp;
        window.chPromoShouldCapSpriceToLmp = chPromoShouldCapSpriceToLmp;
        window.chPromoZeroSoldTakehomeMargin = chPromoZeroSoldTakehomeMargin;
        window.chPromoListingDil = chPromoListingDil;
        window.chPromoInvalidateListingDilCache = chPromoInvalidateListingDilCache;
        window.saveAndApplyChPromoZeroSoldAmazon = saveAndApplyChPromoZeroSoldAmazon;
        window.chPromoScheduleZeroSoldDilAutoApply = chPromoScheduleZeroSoldDilAutoApply;
        window.chPromoScheduleCvrCpnAutoApply = chPromoScheduleCvrCpnAutoApply;
        window.chPromoScheduleDilPrmtAutoApply = chPromoScheduleDilPrmtAutoApply;
        window.initChannelPromoPricingUi = initChannelPromoPricingUi;
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function() { initChannelPromoPricingUi(); });
        } else {
            initChannelPromoPricingUi();
        }

        @if(!empty($channelPromoShowCvrUpDn))
        @include('partials.cvr-up-dn', ['cvrUpDnPart' => 'script', 'cvrUpDnChannel' => $channelPromoChannel])
        @endif
        @include('partials.channel-std-prc-vs-dil', ['channelStdPrcPart' => 'script'])
        @include('partials.channel-ship-slabs', ['channelShipPart' => 'script'])
@endif
