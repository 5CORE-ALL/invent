{{-- Background S PRC → live eBay listing price. Survives page close. --}}
@php
    $channelPushSpriceChannel = $channelPushSpriceChannel ?? ($channelPromoChannel ?? 'ebay1');
@endphp
        (function(global) {
            const CH_PUSH_SPRICE_CHANNEL = @json($channelPushSpriceChannel);
            const CH_PUSH_SPRICE_LIVE = @json(\App\Services\Support\ChannelPushSpriceRunner::livePushAllowed());
            const CH_PUSH_SPRICE_URL = '/channel-push-sprice/' + encodeURIComponent(CH_PUSH_SPRICE_CHANNEL);
            global._chPushSpriceLiveAllowed = CH_PUSH_SPRICE_LIVE;
            const CH_PUSH_SPRICE_SAVE = ({
                ebay1: '/ebay-one/save-sprice',
                ebay2: '/save-ebay2-sprice',
                ebay2op: '/save-ebay2-sprice',
                ebay3: '/ebay3/save-sprice',
                shopify_b2c: '/shopify/save-sprice',
                shopify_b2b: '/shopify-b2b/save-sprice',
                reverb: '/reverb-save-sprice',
                macys: '/macys-save-sprice-tabulator',
                macy: '/macys-save-sprice-tabulator',
                bestbuy: '/bestbuy-save-sprice',
                walmart: '/save-walmart-sprice',
                wayfair: '/wayfair/pricing-save-sprice',
                temu: '/temu-pricing/save-sprice',
                temu2: '/temu2-pricing/save-sprice',
                temu3: '/temu3-pricing/save-sprice',
                doba: '/doba/save-sprice',
                doba_withoutship: '/doba/save-sprice-withoutship',
                tiktok: '/tiktok-save-sprice',
                tiktok2: '/tiktok-2-save-sprice',
                topdawg: '/topdawg-save-sprice',
                purchasing_power: '/pp-save-sprice-tabulator',
                aliexpress: '/aliexpress/save-sprice',
                shein: '/shein/save-sprice',
                newegg: '/newegg-pricing-save-sprice',
                faire: '/faire/pricing-save-sprice',
                pls: '/save-pls-sprice',
                vinted: '/vinted/analytics/save-sprice',
                instagram: '/instagram/analytics/save-sprice',
                depop: '/depop/pricing/save-sprice',
                alibaba: '/alibaba-analytics/save-sprice',
                mercari_wship: '/mercari-with-ship-tabulator/save-status',
                mercari_woship: '/mercari-without-ship-tabulator/save-status',
            })[CH_PUSH_SPRICE_CHANNEL] || '';
            const CH_PUSH_SPRICE_PRICE_FIELD = ({
                ebay1: 'eBay Price',
                ebay2: 'eBay Price',
                ebay2op: 'eBay Price',
                ebay3: 'eBay Price',
                shopify_b2c: 'Price',
                shopify_b2b: 'Price',
                reverb: 'RV Price',
                macys: 'MC Price',
                macy: 'MC Price',
                bestbuy: 'BB Price',
                walmart: 'price',
                wayfair: 'price',
                temu: 'temu_price',
                temu2: 'temu_price',
                temu3: 'temu_price',
                doba: 'doba Price',
                doba_withoutship: 'self_pick_price',
                tiktok: 'TT Price',
                tiktok2: 'TT Price',
                topdawg: 'TD Price',
                purchasing_power: 'PP Price',
                aliexpress: 'price',
                shein: 'special_offer',
                newegg: 'price',
                faire: 'price',
                pls: 'price',
                mercari_wship: 'price',
                mercari_woship: 'price',
                fb_marketplace: 'price',
                vinted: 'price',
                instagram: 'price',
                depop: 'price',
                alibaba: 'price',
            })[CH_PUSH_SPRICE_CHANNEL] || 'Price';
            const CH_PUSH_SPRICE_CAN_LIVE = ({
                ebay1: 1, ebay2: 1, ebay2op: 1, ebay3: 1,
                shopify_b2c: 1, shopify_b2b: 1,
                reverb: 1, macys: 1, macy: 1, bestbuy: 1, walmart: 1,
                temu: 1, temu2: 1, temu3: 1, doba: 1, doba_withoutship: 1,
                tiktok: 1, tiktok2: 1, topdawg: 1, purchasing_power: 1,
                faire: 1, pls: 1, newegg: 1, wayfair: 1, aliexpress: 1, shein: 1, alibaba: 1,
            })[CH_PUSH_SPRICE_CHANNEL] === 1;
            global.chManualPricePushAllowed = () => CH_PUSH_SPRICE_LIVE && CH_PUSH_SPRICE_CAN_LIVE && CH_PUSH_SPRICE_CHANNEL !== 'ebay2op';
            global.chManualPricePushBusy = () => chPushSpriceFlushing || chPushSpriceExpecting;
            const CH_PUSH_SPRICE_STAGED = CH_PUSH_SPRICE_CHANNEL === 'wayfair';
            const CH_PUSH_SPRICE_DONE = CH_PUSH_SPRICE_STAGED ? 'S PRC saved for upload' : 'S PRC pushed';
            // Shein / Alibaba review changes; Wayfair only stages a file. Never paint these as live.
            // It only moves when a live pull / sync reads the new price.
            const CH_PUSH_SPRICE_UNDER_REVIEW = CH_PUSH_SPRICE_STAGED || /^(shein|alibaba)$/.test(CH_PUSH_SPRICE_CHANNEL);
            function chPushStripPriceKeys(patch) {
                if (!patch || !CH_PUSH_SPRICE_UNDER_REVIEW) return patch;
                [CH_PUSH_SPRICE_PRICE_FIELD, 'eBay Price', 'price', 'special_offer', 'sku_price', 'base_price', 'temu_price'].forEach(function(k) {
                    delete patch[k];
                });
                return patch;
            }
            const CH_PUSH_SPRICE_CAN_PULL = /^(ebay1|ebay2|ebay2op|ebay3|shopify_b2b|shopify_b2c|tiktok|tiktok2|doba|doba_withoutship|topdawg|alibaba|shein)$/.test(CH_PUSH_SPRICE_CHANNEL);
            const CH_PUSH_SPRICE_IS_SHEIN = CH_PUSH_SPRICE_CHANNEL === 'shein';
            const CH_PUSH_SPRICE_IS_TIKTOK = /^(tiktok|tiktok2)$/.test(CH_PUSH_SPRICE_CHANNEL);
            const CH_PUSH_SPRICE_IS_MACYS = /^(macys|macy)$/.test(CH_PUSH_SPRICE_CHANNEL);
            const CH_PUSH_SPRICE_IS_BESTBUY = CH_PUSH_SPRICE_CHANNEL === 'bestbuy';
            const CH_PUSH_SPRICE_IS_TOPDAWG = CH_PUSH_SPRICE_CHANNEL === 'topdawg';
            const CH_PUSH_SPRICE_PULL_DELAY_MS = CH_PUSH_SPRICE_IS_TIKTOK ? 1500 : (CH_PUSH_SPRICE_IS_TOPDAWG ? 800 : 0);
            const CH_PUSH_SPRICE_CHUNK = 200;
            const CH_PUSH_SPRICE_PUSH_URL = ''; // eBay price push endpoints were removed
            const CH_PUSH_SPRICE_CLIENT_MAX = 2;
            let chPushSpriceBuf = {};
            // SKU|price already sent to the server queue by an auto push (reload scan / after save) this page load.
            // The scan re-runs while the job works; a SKU pushed a moment ago still looks blue until its Price is
            // patched, and without this memory it was queued again (a 224-SKU change became a 679-SKU push).
            let chPushSpriceSent = {};
            function chPushSpriceSentKey(sku, price) {
                return String(sku || '').trim().toUpperCase() + '|' + (Math.round((Number(price) || 0) * 100) / 100).toFixed(2);
            }
            function chPushSpriceWasSent(sku, price) {
                return !!chPushSpriceSent[chPushSpriceSentKey(sku, price)];
            }
            let chPushSpriceTimer = null;
            let chPushSpricePollTimer = null;
            let chPushSpriceLastToastKey = '';
            // True once THIS page load queued a push or saw one running. A job that finished before the page was
            // opened (the old "S PRC push done: 0 ok, 1 failed.") is not toasted again on every reload.
            let chPushSpriceLiveRun = false;
            let chPushSpricePulledKey = '';
            let chPushSpriceFlushing = false;
            let chPushSpriceExclusive = false;
            let chPushSpriceReplacePending = false;
            let chPushSpriceExpecting = false;
            let chPushSpriceExpectMisses = 0;
            let chPushClientQ = [];
            let chPushClientInflight = 0;
            let chPushClientDone = 0;
            let chPushClientOk = 0;
            let chPushClientFail = 0;
            let chPushClientTotal = 0;
            let chPushClientCancelled = false;
            let chPushClientTokenDead = false;
            let chPushClientTokenDeadNotified = false;
            const chPushClientPushed = new Set();
            let chPushClientOkSkus = [];

            function chPushSpriceCsrf() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            }
            function chPushSafeRowUpdate(row, patch) {
                if (!patch || typeof patch !== 'object') return;
                // Never call Tabulator row.update()/reformat() from the push pump.
                // Those re-render after filters/redraw and crash Renderer.js
                // (undefined.add / undefined.delete).
                try {
                    const d = (row && typeof row.getData === 'function') ? row.getData() : null;
                    if (d && typeof d === 'object') Object.assign(d, patch);
                } catch (e) { /* ignore */ }
            }
            global.chPushSafeRowUpdate = chPushSafeRowUpdate;
            function chPushSpriceRound2(n) {
                return Math.round((Number(n) || 0) * 100) / 100;
            }
            function chPushSpriceAmazonPrice(d) {
                if (!d) return 0;
                return chPushSpriceRound2(d['A Price'] != null ? d['A Price'] : (d.a_price || d.amazon_price));
            }
            function chPushIsNeweggIncrease(d, price) {
                return CH_PUSH_SPRICE_CHANNEL === 'newegg' && typeof global.neIsSavedIncrease === 'function'
                    && global.neIsSavedIncrease(d, price);
            }
            function chPushSpriceCapMacysToAmz(d, price) {
                if (CH_PUSH_SPRICE_CHANNEL !== 'macys' && CH_PUSH_SPRICE_CHANNEL !== 'macy'
                    && (CH_PUSH_SPRICE_CHANNEL !== 'newegg' || chPushIsNeweggIncrease(d, price))) {
                    return chPushSpriceRound2(price);
                }
                const p = chPushSpriceRound2(price);
                const amz = chPushSpriceAmazonPrice(d);
                if (p > 0 && amz > 0 && p < amz) return amz;
                return p;
            }
            function chPushSpriceNearlyEqual(a, b) {
                return Math.abs(Number(a) - Number(b)) < 0.005;
            }
            function chPushSpriceToast(type, msg) {
                // chPromoToast knows each page's showToast argument order. Calling showToast(type, msg) directly
                // printed just the type word ("warning") on pages whose showToast is (message, type).
                if (typeof chPromoToast === 'function') {
                    chPromoToast(type, msg);
                } else if (typeof showToast === 'function') {
                    try { showToast(msg, type); } catch (e) { showToast(type, msg); }
                } else {
                    console.log(type, msg);
                }
            }
            function chPushSpriceUsesClientPump() {
                return !!CH_PUSH_SPRICE_PUSH_URL;
            }
            /**
             * eBay 1/2/3 queue the saved S PRC on the server runner (same as Amazon Push Prc).
             * The runner only pushes a price equal to the S PRC saved for that SKU.
             */
            function chPushSpriceServerOnly() {
                // A page can set window.CH_PUSH_SPRICE_SERVER_ONLY = true: the headless server job (pls:push-blue-prices
                // etc.) owns every push, the page never queues one on open or on its own rule maths.
                return global.CH_PUSH_SPRICE_SERVER_ONLY === true;
            }
            function chPushClientBusy() {
                return chPushClientInflight > 0 || chPushClientQ.length > 0;
            }
            function chPushClientSetProgress(active) {
                const total = chPushClientTotal;
                const done = chPushClientDone;
                const pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
                setChannelPushSpriceProgress({
                    active: !!active,
                    done: done,
                    total: total,
                    ok: chPushClientOk,
                    fail: chPushClientFail,
                    pct: pct,
                    title: CH_PUSH_SPRICE_CHANNEL.toUpperCase() + ' listing',
                    msg: active ? (done + ' / ' + total) : undefined,
                });
            }
            function cancelChannelPushSpriceClient() {
                chPushClientQ = [];
                chPushClientCancelled = true;
                chPushClientSetProgress(chPushClientInflight > 0);
                if (chPushClientOkSkus.length) {
                    const toPull = chPushClientOkSkus.slice();
                    chPushClientOkSkus = [];
                    chPushSpricePullAfterPush(toPull);
                }
                if (!chPushClientInflight) {
                    chPushClientDone = 0;
                    chPushClientOk = 0;
                    chPushClientFail = 0;
                    chPushClientTotal = 0;
                    setChannelPushSpriceProgress({
                        active: false,
                        done: 0,
                        total: 0,
                        pct: 0,
                        msg: 'Cancelled',
                    });
                }
            }
            /** Drop leftover catalog jobs without a confirm. Page reload then queues the blue-triangle set. */
            function chPushSpriceCancelSilent() {
                stopChannelPushSpricePoll();
                chPushSpriceSent = {};
                chPushSpriceExpecting = false;
                chPushSpriceExpectMisses = 0;
                if (chPushSpriceUsesClientPump()) cancelChannelPushSpriceClient();
                chPushClientCancelled = false;
                return $.ajax({
                    url: CH_PUSH_SPRICE_URL + '/cancel',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': chPushSpriceCsrf(), 'Accept': 'application/json' },
                    data: { _token: chPushSpriceCsrf() },
                });
            }
            function chPushSpriceCancelQueued() {
                if (chPushSpriceUsesClientPump() && (chPushClientBusy() || chPushClientCancelled)) {
                    if (!confirm('Cancel remaining listing pushes? Already-pushed SKUs stay on the marketplace.')) return;
                    cancelChannelPushSpriceClient();
                    return;
                }
                if (!confirm('Cancel remaining S PRC pushes? Already-queued SKUs that finished stay on the marketplace.')) return;
                $.ajax({
                    url: CH_PUSH_SPRICE_URL + '/cancel',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': chPushSpriceCsrf(), 'Accept': 'application/json' },
                    data: { _token: chPushSpriceCsrf() },
                }).done(function(resp) {
                    chPushSpriceToast('success', (resp && resp.message) || 'S PRC push cancelled');
                    pollChannelPushSpriceStatus();
                }).fail(function(xhr) {
                    chPushSpriceToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Cancel failed');
                });
            }
            function chPushSpriceHasInlineProgress() {
                return !!document.getElementById('ch-promo-reload-push-progress');
            }
            function chPushSpriceBindCancel(id) {
                const el = document.getElementById(id);
                if (!el || el.dataset.bound === '1') return;
                el.dataset.bound = '1';
                el.addEventListener('click', chPushSpriceCancelQueued);
            }
            function chPushSpriceEnsureBox() {
                chPushSpriceBindCancel('ch-promo-reload-push-progress-cancel');
                if (chPushSpriceHasInlineProgress()) return;
                if (document.getElementById('ch-promo-push-sprice-progress')) return;
                const style = document.createElement('style');
                style.textContent = ''
                    + '#ch-promo-push-sprice-progress{display:none;position:fixed;right:16px;bottom:86px;z-index:10860;'
                    + 'min-width:300px;max-width:440px;padding:12px 14px;border:1px solid #bfdbfe;border-radius:8px;'
                    + 'background:#eff6ff;box-shadow:0 10px 28px rgba(15,23,42,.18);font-size:13px}'
                    + '#ch-promo-push-sprice-progress.active{display:block}'
                    + '#ch-promo-push-sprice-progress.done{border-color:#86efac;background:#f0fdf4}'
                    + '#ch-promo-push-sprice-progress .head{display:flex;align-items:center;gap:8px;margin-bottom:4px;font-weight:700;color:#1d4ed8}'
                    + '#ch-promo-push-sprice-progress.done .head{color:#15803d}'
                    + '#ch-promo-push-sprice-progress .meta{display:flex;align-items:center;gap:8px;margin-bottom:6px;font-size:12px;color:#64748b}'
                    + '#ch-promo-push-sprice-progress .bar{height:10px;border-radius:999px;background:#bfdbfe;overflow:hidden}'
                    + '#ch-promo-push-sprice-progress .bar>span{display:block;height:100%;width:0;background:#3b82f6;border-radius:999px;transition:width .25s ease}'
                    + '#ch-promo-push-sprice-progress.done .bar>span{background:#22c55e}'
                    + '#ch-promo-push-sprice-progress.has-fail.done .bar>span{background:linear-gradient(90deg,#22c55e 70%,#f59e0b 100%)}';
                document.head.appendChild(style);
                const box = document.createElement('div');
                box.id = 'ch-promo-push-sprice-progress';
                box.setAttribute('aria-live', 'polite');
                box.innerHTML = ''
                    + '<div class="head"><i class="fas fa-spinner fa-spin"></i>'
                    + '<span id="ch-promo-push-sprice-title">S PRC queue</span>'
                    + '<span id="ch-promo-push-sprice-pct" style="margin-left:auto">0%</span></div>'
                    + '<div class="meta"><span id="ch-promo-push-sprice-msg">Ready</span>'
                    + '<button type="button" id="ch-promo-push-sprice-cancel" class="btn btn-sm btn-outline-danger py-0 px-1"'
                    + ' style="display:none;font-size:11px;line-height:1.2;">Cancel</button></div>'
                    + '<div class="bar"><span id="ch-promo-push-sprice-bar"></span></div>';
                document.body.appendChild(box);
                chPushSpriceBindCancel('ch-promo-push-sprice-cancel');
            }
            function setChannelPushSpriceProgress(opts) {
                opts = opts || {};
                chPushSpriceEnsureBox();
                const total = Number(opts.total) || 0;
                const done = Number(opts.done) || 0;
                const ok = Number(opts.ok) || 0;
                const fail = Number(opts.fail) || 0;
                const active = !!opts.active;
                const pct = (opts.pct != null)
                    ? Math.min(100, Number(opts.pct) || 0)
                    : (total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0);
                const finished = !active && total > 0 && (done >= total || pct >= 100);
                let msg;
                if (active) {
                    msg = total
                        ? (done + ' / ' + total + ' · ' + ok + ' ok' + (fail ? (' · ' + fail + ' failed') : ''))
                        : 'Starting…';
                } else if (finished) {
                    msg = (opts.msg && String(opts.msg).trim())
                        ? String(opts.msg)
                        : (done + ' / ' + total + ' · ' + ok + ' ok' + (fail ? (' · ' + fail + ' failed') : ''));
                } else {
                    msg = opts.msg || 'Ready';
                }
                const $inline = $('#ch-promo-reload-push-progress');
                if ($inline.length) {
                    $inline.toggleClass('is-busy', !!active);
                    $inline.toggleClass('is-done', finished || (!active && pct >= 100));
                    $inline.toggleClass('is-fail', fail > 0);
                    $('#ch-promo-reload-push-progress-pct').text(pct + '%');
                    $('#ch-promo-reload-push-progress-bar').css('width', pct + '%');
                    $('#ch-promo-reload-push-progress-msg').text(msg);
                    if (finished) {
                        clearTimeout(setChannelPushSpriceProgress._inlineHideTimer);
                        setChannelPushSpriceProgress._inlineHideTimer = setTimeout(function() {
                            if (!$inline.hasClass('is-done')) return;
                            $inline.removeClass('is-busy is-done is-fail');
                            $('#ch-promo-reload-push-progress-pct').text('0%');
                            $('#ch-promo-reload-push-progress-bar').css('width', '0%');
                            $('#ch-promo-reload-push-progress-msg').text('Ready');
                        }, 10000);
                    }
                    return;
                }
                const $box = $('#ch-promo-push-sprice-progress');
                if (!$box.length) return;
                if (active || finished) $box.addClass('active');
                else $box.removeClass('active');
                $box.toggleClass('done', finished || (!active && pct >= 100));
                $box.toggleClass('has-fail', fail > 0);
                $('#ch-promo-push-sprice-title').text(opts.title || (finished ? (fail && !ok ? 'S PRC failed' : CH_PUSH_SPRICE_DONE) : 'S PRC queue'));
                $('#ch-promo-push-sprice-pct').text(pct + '%');
                $('#ch-promo-push-sprice-bar').css('width', pct + '%');
                $('#ch-promo-push-sprice-cancel').toggle(!!active);
                $('#ch-promo-push-sprice-msg').text(msg);
                if (finished) {
                    clearTimeout(setChannelPushSpriceProgress._hideTimer);
                    setChannelPushSpriceProgress._hideTimer = setTimeout(function() {
                        if (!$box.hasClass('done')) return;
                        $box.removeClass('active done has-fail');
                    }, 10000);
                }
            }
            function chPushSpriceAutoPushAllowed() {
                if (typeof global.chPromoPageReloadPushAllowed === 'function') {
                    return global.chPromoPageReloadPushAllowed();
                }
                const sw = document.getElementById('ch-promo-reload-push-switch');
                if (sw) return !!sw.checked;
                return true;
            }
            function chPushPaintRowColumns(row) {
                if (!row || typeof row.getCell !== 'function') return;
                ['push_price', 'push_status', 'push_prc', 'SPRICE', 'price', 'TT Price', 'eBay Price', 'groi', 'gpft', 'profit'].forEach(function(field) {
                    let cell;
                    try { cell = row.getCell(field); } catch (e) { return; }
                    if (!cell || typeof cell.getElement !== 'function' || typeof cell.getColumn !== 'function') return;
                    const el = cell.getElement();
                    const col = cell.getColumn();
                    const def = col && typeof col.getDefinition === 'function' ? col.getDefinition() : null;
                    if (!el || !def || typeof def.formatter !== 'function') return;
                    let html = '';
                    try { html = def.formatter(cell); } catch (e) { return; }
                    if (html == null) html = '';
                    const next = String(html);
                    if (el.innerHTML !== next) el.innerHTML = next;
                });
            }
            function applyChannelPushSpriceTasks(tasks) {
                if (typeof table === 'undefined' || !table || !Array.isArray(tasks)) return;
                const bySku = {};
                tasks.forEach(function(t) {
                    if (!t || !t.sku) return;
                    const key = String(t.sku).toUpperCase();
                    // A SKU queued twice: the pushed (ok) task is the live Price; a later pending copy must not hide it.
                    const prev = bySku[key];
                    if (prev && String(prev.status) === 'ok' && String(t.status) !== 'ok') return;
                    bySku[key] = t;
                });
                if (!Object.keys(bySku).length) return;
                function patchRecord(d, t) {
                    if (!d || !t) return false;
                    const st = String(t.status || '');
                    const pushed = Number(t.price);
                    const pulled = Number(t.ebay_price != null ? t.ebay_price : 0);
                    // TopDawg Price is the site cost. S PRC stays in SPRICE until the site matches.
                    const live = (st === 'ok' && pushed > 0) ? pushed : (pulled > 0 ? pulled : pushed);
                    const pushedMark = live;
                    const patch = {};
                    let priceChanged = false;
                    if (st === 'ok' && CH_PUSH_SPRICE_STAGED) {
                        for (const key of ['SPRICE_STATUS', 'push_status', 'PUSH_PRC_STATUS', 'push_prc']) {
                            if (d[key] !== 'saved') patch[key] = 'saved';
                        }
                        if (d.PUSH_PRC_ERROR) patch.PUSH_PRC_ERROR = '';
                    } else if (st === 'ok') {
                        if (d.SPRICE_STATUS !== 'pushed') patch.SPRICE_STATUS = 'pushed';
                        if (d.push_status !== 'pushed') patch.push_status = 'pushed';
                        if (d.PUSH_PRC_STATUS !== 'pushed') patch.PUSH_PRC_STATUS = 'pushed';
                        if (d.push_prc !== 'pushed') patch.push_prc = 'pushed';
                        if (d.PUSH_PRC_ERROR) patch.PUSH_PRC_ERROR = '';
                        if (pushedMark > 0 && !chPushSpriceNearlyEqual(d.SPRICE_PUSHED_VALUE, pushedMark)) {
                            patch.SPRICE_PUSHED_VALUE = pushedMark;
                        }
                        if (live > 0 && !chPushSpriceNearlyEqual(d[CH_PUSH_SPRICE_PRICE_FIELD], live)) {
                            patch[CH_PUSH_SPRICE_PRICE_FIELD] = live;
                            patch['eBay Price'] = live;
                            if (CH_PUSH_SPRICE_PRICE_FIELD !== 'price') patch.price = live;
                            priceChanged = true;
                        }
                        if ((CH_PUSH_SPRICE_CHANNEL === 'temu' || CH_PUSH_SPRICE_CHANNEL === 'temu2' || CH_PUSH_SPRICE_CHANNEL === 'temu3')
                            && live > 0
                            && typeof temuPushBaseFromSprice === 'function') {
                            const base = temuPushBaseFromSprice(live);
                            if (base > 0 && !chPushSpriceNearlyEqual(d.base_price, base)) {
                                patch.base_price = base;
                                patch.temu_price = base <= 26.99 ? +(base + 2.99).toFixed(2) : base;
                                if (typeof temu2FullPriceFromBase === 'function') {
                                    patch.temu_price_display = +temu2FullPriceFromBase(base).toFixed(2);
                                    // /temu3-decrease keeps Price (S PRC equivalent of the base) in temu_price, like /new-temuone.
                                    if (window.TEMU_PRICE_IS_S_PRC_EQUIV) patch.temu_price = patch.temu_price_display;
                                }
                                patch.push_status = 'pushed';
                                priceChanged = true;
                            }
                        }
                        if (CH_PUSH_SPRICE_CHANNEL === 'alibaba' && live > 0) {
                            patch.sku_price = live;
                            if (t.price_pulling === false) {
                                if (d._price_pulling) patch._price_pulling = false;
                            } else if (CH_PUSH_SPRICE_CAN_PULL && !d._price_pulling) {
                                patch._price_pulling = true;
                            }
                        }
                    } else if (st === 'failed') {
                        if (d.SPRICE_STATUS !== 'error') patch.SPRICE_STATUS = 'error';
                        if (d.push_status !== 'error') patch.push_status = 'error';
                        if (d.PUSH_PRC_STATUS !== 'error') patch.PUSH_PRC_STATUS = 'error';
                        if (d.push_prc !== 'error') patch.push_prc = 'error';
                        if (d._price_pulling) patch._price_pulling = false;
                        // Why it was not pushed: shown on the red X of Push Prc.
                        const failMsg = String(t.error || t.message || 'Push failed');
                        if (d.PUSH_PRC_ERROR !== failMsg) patch.PUSH_PRC_ERROR = failMsg;
                        const err = String(t.error || t.message || '').toLowerCase();
                        if (err.indexOf('291') !== -1 || err.indexOf('ended listing') !== -1) {
                            if (d.listing_status !== 'ENDED') patch.listing_status = 'ENDED';
                            if (!d.listing_ended) patch.listing_ended = true;
                        }
                    } else if (st === 'pushing') {
                        if (d.SPRICE_STATUS !== 'processing') patch.SPRICE_STATUS = 'processing';
                        if (d.push_status !== 'pushing') patch.push_status = 'pushing';
                    } else if (st === 'pending' || st === 'queued') {
                        if (d.SPRICE_STATUS !== 'queued') patch.SPRICE_STATUS = 'queued';
                        if (d.push_status !== 'queued') patch.push_status = 'queued';
                    } else {
                        return false;
                    }
                    // On Shein a live read-back (t.live_pull) is the one thing allowed to move the Price column; a push result must not.
                    if (!(t.live_pull && CH_PUSH_SPRICE_IS_SHEIN)) {
                        chPushStripPriceKeys(patch);
                        if (CH_PUSH_SPRICE_UNDER_REVIEW) priceChanged = false;
                    }
                    const keys = Object.keys(patch);
                    if (!keys.length) return null;
                    Object.assign(d, patch);
                    return { kind: priceChanged ? 'price' : 'status', patch: patch };
                }
                let priceChanged = 0;
                let rows = [];
                try { rows = table.getRows() || []; } catch (e) { rows = []; }
                rows.forEach(function walk(row) {
                    const d = row.getData() || {};
                    const sku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim().toUpperCase();
                    const t = sku ? bySku[sku] : null;
                    if (t) {
                        const result = patchRecord(d, t);
                        if (result) {
                            if (result.kind === 'price') priceChanged++;
                            if (CH_PUSH_SPRICE_CHANNEL === 'aliexpress' && typeof window.aeApplyPushPatchToSku === 'function') {
                                window.aeApplyPushPatchToSku(t.sku, result.patch);
                            }
                            if (CH_PUSH_SPRICE_CHANNEL === 'shein' && typeof window.sheinApplyPushPatchToSku === 'function') {
                                window.sheinApplyPushPatchToSku(t.sku, result.patch, { live: !!t.live_pull });
                            }
                            if (CH_PUSH_SPRICE_CHANNEL === 'shopify_b2c' && result.kind === 'price'
                                && typeof global.shopifyB2cApplyLivePriceToRow === 'function') {
                                const livePrice = Number(t.price || t.ebay_price) || 0;
                                if (livePrice > 0) {
                                    global.shopifyB2cApplyLivePriceToRow(row, livePrice, { SPRICE_STATUS: 'pushed' });
                                }
                            }
                            if (CH_PUSH_SPRICE_IS_MACYS && result.kind === 'price'
                                && typeof global.macysApplyLivePriceToRow === 'function') {
                                const livePrice = Number((result.patch && (result.patch['MC Price'] || result.patch.price))
                                    || t.ebay_price || t.price) || 0;
                                if (livePrice > 0) global.macysApplyLivePriceToRow(row, livePrice);
                            }
                            if (CH_PUSH_SPRICE_IS_BESTBUY && result.kind === 'price'
                                && typeof global.bestbuyApplyLivePriceToRow === 'function') {
                                const livePrice = Number((result.patch && (result.patch['BB Price'] || result.patch.price))
                                    || t.price) || 0;
                                if (livePrice > 0) global.bestbuyApplyLivePriceToRow(row, livePrice);
                            }
                            if (CH_PUSH_SPRICE_CHANNEL === 'alibaba' && typeof window.abApplyPushPatch === 'function') {
                                window.abApplyPushPatch(t.sku, result.patch);
                            }
                            chPushPaintRowColumns(row);
                        }
                    }
                    if (typeof row.getTreeChildren === 'function') {
                        (row.getTreeChildren() || []).forEach(walk);
                    }
                });
                const extra = (typeof window !== 'undefined' && Array.isArray(window.allTableData))
                    ? window.allTableData
                    : [];
                extra.forEach(function walkData(d) {
                    const sku = String((d && (d['(Child) sku'] || d.SKU || d.sku)) || '').trim().toUpperCase();
                    const t = sku ? bySku[sku] : null;
                    if (t) patchRecord(d, t);
                    if (d && Array.isArray(d._children)) d._children.forEach(walkData);
                });
                if (priceChanged && typeof window.ttRefreshBlueBadge === 'function') {
                    try { window.ttRefreshBlueBadge(); } catch (e) { /* ignore */ }
                }
                if ((priceChanged || Object.keys(bySku).length) && typeof updateSummary === 'function') {
                    clearTimeout(applyChannelPushSpriceTasks._sumTimer);
                    applyChannelPushSpriceTasks._sumTimer = setTimeout(function() {
                        try { updateSummary(); } catch (e) { /* ignore */ }
                    }, 400);
                }
            }
            function chPushSpriceOkSkus(tasks) {
                const out = [];
                const seen = {};
                (tasks || []).forEach(function(t) {
                    if (!t || String(t.status) !== 'ok') return;
                    const sku = String(t.sku || '').trim();
                    const key = sku.toUpperCase();
                    if (!sku || seen[key]) return;
                    seen[key] = true;
                    out.push(sku);
                });
                return out;
            }
            function applyChannelPushSpricePullResults(results, expectedBySku, applyStale) {
                if (!Array.isArray(results) || !results.length) return [];
                const stale = [];
                const tasks = [];
                results.forEach(function(r) {
                    if (!r || !r.success || !(Number(r.price) > 0) || r.skipped) return;
                    const live = Number(r.price);
                    const key = String(r.sku || '').toUpperCase();
                    const expected = expectedBySku && key ? Number(expectedBySku[key]) : 0;
                    if (!applyStale && expected > 0 && Math.abs(live - expected) > 0.05) {
                        stale.push(r.sku);
                        if (!CH_PUSH_SPRICE_IS_TIKTOK) return;
                    }
                    tasks.push({ sku: r.sku, status: 'ok', ebay_price: live, price: live, price_pulling: false, live_pull: true });
                });
                if (tasks.length) {
                    applyChannelPushSpriceTasks(tasks);
                    if (CH_PUSH_SPRICE_CHANNEL === 'shopify_b2c'
                        && typeof global.shopifyB2cApplyLivePriceToRow === 'function') {
                        tasks.forEach(function(t) {
                            if (!t || String(t.status) !== 'ok' || !(Number(t.price) > 0)) return;
                            const row = chPushSpriceFindRowBySku(t.sku);
                            if (row) global.shopifyB2cApplyLivePriceToRow(row, t.price, { SPRICE_STATUS: 'pushed' });
                        });
                    }
                    if (CH_PUSH_SPRICE_IS_MACYS && typeof global.macysApplyLivePriceToRow === 'function') {
                        tasks.forEach(function(t) {
                            if (!t || String(t.status) !== 'ok' || !(Number(t.price) > 0)) return;
                            const row = chPushSpriceFindRowBySku(t.sku);
                            if (row) global.macysApplyLivePriceToRow(row, t.price);
                        });
                    }
                    if (CH_PUSH_SPRICE_IS_BESTBUY && typeof global.bestbuyApplyLivePriceToRow === 'function') {
                        tasks.forEach(function(t) {
                            if (!t || String(t.status) !== 'ok' || !(Number(t.price) > 0)) return;
                            const row = chPushSpriceFindRowBySku(t.sku);
                            if (row) global.bestbuyApplyLivePriceToRow(row, t.price);
                        });
                    }
                }
                return stale;
            }
            function chPushSpriceExpectedBySku(skus) {
                const out = {};
                (skus || []).forEach(function(sku) {
                    const row = typeof chPushSpriceFindRowBySku === 'function'
                        ? chPushSpriceFindRowBySku(sku)
                        : null;
                    const d = row && typeof row.getData === 'function' ? (row.getData() || {}) : {};
                    let expected = Number(d.SPRICE_PUSHED_VALUE || d.PUSH_PRC_VALUE || 0);
                    if (CH_PUSH_SPRICE_IS_MACYS && typeof macysCappedPushPrice === 'function') {
                        const capped = Number(macysCappedPushPrice(d)) || 0;
                        if (capped > 0) expected = capped;
                    }
                    if (!(expected > 0)) expected = Number(d.SPRICE || d.sprice || 0);
                    if (expected > 0) out[String(sku).toUpperCase()] = expected;
                });
                return out;
            }
            // eBay 1 / 2 / 3 tabulator views: after S PRC pushes finish, the server truncates that channel's metrics
            // table (ebay_metrics / ebay_2_metrics / ebay_3_metrics) and re-pulls every listing (new prices) from eBay
            // in the background; when it is done the table reloads. The old rows stay on screen meanwhile (the pull
            // takes minutes), so the table is never blank.
            const CH_PUSH_FRESH_EBAY = /^(ebay1|ebay2|ebay3)$/.test(CH_PUSH_SPRICE_CHANNEL);
            const CH_PUSH_FRESH_LABEL = ({ ebay1: 'eBay 1', ebay2: 'eBay 2', ebay3: 'eBay 3' })[CH_PUSH_SPRICE_CHANNEL] || 'eBay';
            const CH_PUSH_FRESH_TABLE = ({ ebay1: 'ebay_metrics', ebay2: 'ebay_2_metrics', ebay3: 'ebay_3_metrics' })[CH_PUSH_SPRICE_CHANNEL] || '';
            let chPushFreshBusy = false;
            let chPushFreshAgain = false;
            function chPushFreshReloadTable() {
                const tbl = (typeof table !== 'undefined' && table) ? table : null;
                if (!tbl || typeof tbl.replaceData !== 'function') return null;
                // eBay 2 builds its feed URL (filters) in ebay2TableDataUrl(); eBay 1 / 3 re-fetch their ajaxURL.
                return (CH_PUSH_SPRICE_CHANNEL === 'ebay2' && typeof ebay2TableDataUrl === 'function')
                    ? tbl.replaceData(ebay2TableDataUrl())
                    : tbl.replaceData();
            }
            function chPushFreshFinish(ok, msg, onFail) {
                chPushFreshBusy = false;
                if (ok) {
                    const done = function() {
                        chPushSpriceToast('success', msg || (CH_PUSH_FRESH_LABEL + ' listings refreshed with new prices'));
                    };
                    const p = chPushFreshReloadTable();
                    if (p && typeof p.then === 'function') p.then(done, done); else done();
                } else {
                    chPushSpriceToast('error', msg || (CH_PUSH_FRESH_LABEL + ' refresh failed'));
                    if (typeof onFail === 'function') onFail();
                }
                if (chPushFreshAgain) {
                    chPushFreshAgain = false;
                    // Another push finished while this run was in progress: it may have missed that price, run once more.
                    setTimeout(function() { chPushFreshRefresh(onFail); }, 500);
                }
            }
            function chPushFreshPoll(onFail) {
                const startedAt = Date.now();
                const timer = setInterval(function() {
                    if (Date.now() - startedAt > 45 * 60 * 1000) {
                        clearInterval(timer);
                        chPushFreshFinish(false, CH_PUSH_FRESH_LABEL + ' refresh timed out', onFail);
                        return;
                    }
                    $.ajax({
                        url: '/ebay-refresh-metrics/' + encodeURIComponent(CH_PUSH_SPRICE_CHANNEL) + '/status',
                        method: 'GET',
                        headers: { 'Accept': 'application/json' },
                        timeout: 20000,
                    }).done(function(st) {
                        if (!st || st.running) return;
                        clearInterval(timer);
                        chPushFreshFinish(st.state === 'done', st.message, onFail);
                    });
                }, 5000);
            }
            function chPushFreshRefresh(onFail) {
                if (chPushFreshBusy) {
                    chPushFreshAgain = true;
                    return;
                }
                chPushFreshBusy = true;
                chPushFreshAgain = false;
                chPushSpriceToast('success', 'Price updated. Truncating ' + CH_PUSH_FRESH_TABLE + ' and pulling new listing prices…');
                $.ajax({
                    url: '/ebay-refresh-metrics/' + encodeURIComponent(CH_PUSH_SPRICE_CHANNEL),
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': chPushSpriceCsrf(), 'Accept': 'application/json' },
                    data: { _token: chPushSpriceCsrf() },
                    timeout: 30000,
                }).done(function() {
                    chPushFreshPoll(onFail);
                }).fail(function(xhr) {
                    chPushFreshFinish(false, (xhr.responseJSON && xhr.responseJSON.message) || ('Could not start the ' + CH_PUSH_FRESH_LABEL + ' refresh'), onFail);
                });
            }
            function chPushSpricePullAfterPush(skus, opts) {
                if (!skus || !skus.length) return;
                if (!CH_PUSH_SPRICE_CAN_PULL) return;
                // If the fresh refresh cannot start / fails, fall back to the per-SKU live price pull below.
                if (CH_PUSH_FRESH_EBAY && !(opts && opts.skipFresh)) {
                    chPushFreshRefresh(function() {
                        chPushSpricePullAfterPush(skus, { skipFresh: true });
                    });
                    return;
                }
                clearTimeout(chPushSpricePullAfterPush._t);
                const n = skus.length;
                const expectedBySku = chPushSpriceExpectedBySku(skus);
                // Shein reviews a price change, so the live price keeps the old value for minutes: keep re-reading
                // (about 10 min) until it shows the pushed price instead of giving up after 6 seconds.
                const retryMs = CH_PUSH_SPRICE_IS_SHEIN
                    ? [0, 20000, 60000, 60000, 120000, 120000, 180000, 180000]
                    : [0, 2000, 4000];
                function finishPulling(list) {
                    (list || []).forEach(function(sku) {
                        const row = typeof chPushSpriceFindRowBySku === 'function'
                            ? chPushSpriceFindRowBySku(sku)
                            : null;
                        if (row) {
                            chPushSafeRowUpdate(row, { _price_pulling: false });
                            chPushPaintRowColumns(row);
                        }
                        if (CH_PUSH_SPRICE_CHANNEL === 'alibaba' && typeof window.abApplyPushPatch === 'function') {
                            window.abApplyPushPatch(sku, { _price_pulling: false });
                        }
                    });
                }
                function runPull(attempt, pending) {
                    if (!pending || !pending.length) return;
                    $.ajax({
                        url: CH_PUSH_SPRICE_URL + '/pull',
                        method: 'POST',
                        contentType: 'application/json',
                        headers: { 'X-CSRF-TOKEN': chPushSpriceCsrf(), 'Accept': 'application/json' },
                        data: JSON.stringify({
                            _token: chPushSpriceCsrf(),
                            skus: pending,
                            expected: expectedBySku,
                        }),
                        timeout: 300000,
                    }).done(function(resp) {
                        const results = resp && Array.isArray(resp.results) ? resp.results : [];
                        const lastTry = attempt + 1 >= retryMs.length;
                        const stale = applyChannelPushSpricePullResults(results, expectedBySku, lastTry && CH_PUSH_SPRICE_IS_TIKTOK);
                        const pulled = Number(resp && resp.ok_count) || 0;
                        const skipped = Number(resp && resp.skip_count) || 0;
                        const failed = [];
                        const seen = {};
                        stale.forEach(function(sku) { seen[String(sku).toUpperCase()] = true; });
                        pending.forEach(function(sku) {
                            const key = String(sku || '').toUpperCase();
                            if (!key || seen[key]) return;
                            const row = (results || []).find(function(r) {
                                return r && String(r.sku || '').toUpperCase() === key;
                            });
                            if (!row || !row.success) {
                                seen[key] = true;
                                failed.push(sku);
                            }
                        });
                        const retry = stale.concat(failed);
                        if (retry.length && attempt + 1 < retryMs.length) {
                            chPushSpricePullAfterPush._t = setTimeout(function() {
                                runPull(attempt + 1, retry);
                            }, retryMs[attempt + 1]);
                            return;
                        }
                        finishPulling(pending);
                        if (typeof global.chPromoEbayPushLeftoverBlues === 'function') {
                            setTimeout(global.chPromoEbayPushLeftoverBlues, 1200);
                        }
                        if (pulled > 0 && !retry.length) {
                            chPushSpriceToast('success', 'Pulled live Price for ' + pulled + ' SKU(s)');
                        } else if (retry.length) {
                            chPushSpriceToast('success', 'Pushed ' + n + ' SKU(s) — live Price still catching up');
                        } else if (!skipped) {
                            chPushSpriceToast('error', (resp && resp.message) || 'Live Price pull failed');
                        }
                    }).fail(function(xhr) {
                        if (attempt + 1 < retryMs.length) {
                            chPushSpricePullAfterPush._t = setTimeout(function() {
                                runPull(attempt + 1, pending);
                            }, retryMs[attempt + 1]);
                            return;
                        }
                        finishPulling(pending);
                        chPushSpriceToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Live Price pull failed');
                    });
                }
                chPushSpriceToast('success', 'Pulling live Price for ' + n + ' SKU(s)…');
                chPushSpricePullAfterPush._t = setTimeout(function() {
                    runPull(0, skus.slice());
                }, CH_PUSH_SPRICE_PULL_DELAY_MS);
            }
            function stopChannelPushSpricePoll() {
                if (chPushSpricePollTimer) {
                    clearInterval(chPushSpricePollTimer);
                    chPushSpricePollTimer = null;
                }
            }
            function pollChannelPushSpriceStatus() {
                $.ajax({
                    url: CH_PUSH_SPRICE_URL + '/status',
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    timeout: 20000,
                }).done(function(resp) {
                    if (!resp) return;
                    if (resp.scanning && !resp.active) {
                        chPushSpriceExpectMisses = 0;
                        setChannelPushSpriceProgress({
                            active: true,
                            done: 0,
                            total: Number(resp.total) || 0,
                            pct: 0,
                            msg: resp.message || 'Scanning blue SKUs…',
                        });
                        return;
                    }
                    if (chPushSpriceExpecting && !resp.active && !(Number(resp.total) > 0)) {
                        if (resp.scan_message) {
                            chPushSpriceExpecting = false;
                            chPushSpriceExpectMisses = 0;
                            setChannelPushSpriceProgress({ active: false, msg: resp.scan_message });
                            stopChannelPushSpricePoll();
                            return;
                        }
                        chPushSpriceExpectMisses = (chPushSpriceExpectMisses || 0) + 1;
                        if (chPushSpriceExpectMisses < 120) return;
                        chPushSpriceExpecting = false;
                        chPushSpriceExpectMisses = 0;
                        setChannelPushSpriceProgress({ active: false, msg: 'Push did not start' });
                        stopChannelPushSpricePoll();
                        return;
                    }
                    chPushSpriceExpectMisses = 0;
                    const active = !!resp.active;
                    if (active) chPushSpriceLiveRun = true;
                    applyChannelPushSpriceTasks(resp.tasks || []);
                    setChannelPushSpriceProgress({
                        active: active,
                        done: Number(resp.done_count) || 0,
                        total: Number(resp.total) || 0,
                        ok: Number(resp.ok_count) || 0,
                        fail: Number(resp.fail_count) || 0,
                        pct: Number(resp.pct) || 0,
                        title: active ? 'S PRC queue' : ((Number(resp.fail_count) || 0) && !(Number(resp.ok_count) || 0) ? 'S PRC failed' : CH_PUSH_SPRICE_DONE),
                        msg: active ? '' : (resp.message || ''),
                    });
                    if (!active) {
                        stopChannelPushSpricePoll();
                        const finishedTasks = resp.tasks || [];
                        setTimeout(function() {
                            applyChannelPushSpriceTasks(finishedTasks);
                        }, 700);
                        const jobStatus = resp.job && resp.job.status ? String(resp.job.status) : '';
                        const toastKey = jobStatus + '|' + resp.ok_count + '|' + resp.fail_count + '|' + resp.total;
                        if (toastKey !== chPushSpriceLastToastKey && (Number(resp.total) || 0) > 0) {
                            chPushSpriceLastToastKey = toastKey;
                            if (chPushSpriceLiveRun) chPushSpriceToast(
                                (Number(resp.fail_count) || 0) && !(Number(resp.ok_count) || 0) ? 'error' : 'success',
                                resp.message || ('S PRC: ' + (resp.ok_count || 0) + ' ok')
                            );
                        }
                        if (jobStatus === 'completed' && (Number(resp.ok_count) || 0) > 0 && toastKey !== chPushSpricePulledKey) {
                            chPushSpricePulledKey = toastKey;
                            chPushSpricePullAfterPush(chPushSpriceOkSkus(resp.tasks || []));
                        }
                        chPushSpriceScheduleLeftover(1500);
                    }
                });
            }
            function startChannelPushSpricePoll() {
                stopChannelPushSpricePoll();
                chPushSpricePollTimer = setInterval(pollChannelPushSpriceStatus, 1500);
                pollChannelPushSpriceStatus();
            }
            global.chPushSpriceMarkExpecting = function() {
                chPushSpriceLiveRun = true;
                chPushSpriceExpecting = true;
                chPushSpriceExpectMisses = 0;
            };
            global.chPushSpriceClearExpecting = function() {
                chPushSpriceExpecting = false;
                chPushSpriceExpectMisses = 0;
            };
            function postChannelPushSpriceItems(items, opts) {
                opts = opts || {};
                if (!items || !items.length) return $.Deferred().resolve(null).promise();
                const progressTotal = Number(opts.progressTotal) > 0 ? Number(opts.progressTotal) : items.length;
                setChannelPushSpriceProgress({
                    active: true,
                    done: Number(opts.progressDone) || 0,
                    total: progressTotal,
                    ok: 0,
                    fail: 0,
                    pct: 0,
                    title: 'S PRC queue',
                });
                const payload = { _token: chPushSpriceCsrf(), items: items };
                if (opts.replacePending) {
                    payload.replace_pending = 1;
                    payload.source = 'catalog';
                } else if (opts.exclusive) {
                    payload.exclusive = 1;
                    payload.source = 'after_save';
                }
                return $.ajax({
                    url: CH_PUSH_SPRICE_URL,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': chPushSpriceCsrf(), 'Accept': 'application/json' },
                    // A catalog replacement is one request, even for hundreds of Faire SKUs.
                    ...(CH_PUSH_SPRICE_CHANNEL === 'faire'
                        ? { contentType: 'application/json', data: JSON.stringify(payload) }
                        : { data: payload }),
                    timeout: 60000,
                }).done(function(resp) {
                    chPushSpriceExpecting = false;
                    startChannelPushSpricePoll();
                    if (resp) {
                        setChannelPushSpriceProgress({
                            active: !!resp.active,
                            done: Number(resp.done_count) || 0,
                            total: Number(resp.total) || progressTotal,
                            ok: Number(resp.ok_count) || 0,
                            fail: Number(resp.fail_count) || 0,
                            pct: Number(resp.pct) || 0,
                            title: 'S PRC queue',
                        });
                    }
                }).fail(function(xhr) {
                    chPushSpriceExpecting = false;
                    // Never reached the server queue: allow the next scan to send these again.
                    items.forEach(function(it) {
                        if (it) delete chPushSpriceSent[chPushSpriceSentKey(it.sku, it.price)];
                    });
                    chPushSpriceToast('error', (xhr.responseJSON && xhr.responseJSON.message) || 'Could not queue S PRC');
                });
            }
            function flushChannelPushSprice() {
                if (chPushSpriceFlushing) {
                    chPushSpriceTimer = setTimeout(flushChannelPushSprice, 250);
                    return;
                }
                const keys = Object.keys(chPushSpriceBuf);
                if (!keys.length) return;
                const items = keys.map(function(k) { return chPushSpriceBuf[k]; });
                const exclusive = chPushSpriceExclusive;
                const replacePending = chPushSpriceReplacePending;
                chPushSpriceBuf = {};
                chPushSpriceExclusive = false;
                chPushSpriceReplacePending = false;
                chPushSpriceFlushing = true;
                let i = 0;
                // Catalog replace must POST the full set first. A 200-SKU first
                // chunk was showing 200 while the blue badge was 849.
                const chunkSize = replacePending ? items.length : CH_PUSH_SPRICE_CHUNK;
                function nextChunk() {
                    if (i >= items.length) {
                        chPushSpriceFlushing = false;
                        return;
                    }
                    const start = i;
                    const chunk = items.slice(i, i + chunkSize);
                    i += chunk.length;
                    postChannelPushSpriceItems(chunk, {
                        exclusive: exclusive && !replacePending,
                        replacePending: replacePending && start === 0,
                        progressTotal: items.length,
                        progressDone: start,
                    }).always(nextChunk);
                }
                nextChunk();
            }
            function enqueueChannelPushSprice(items, opts) {
                opts = opts || {};
                if (Array.isArray(items) && typeof global.chPromoSnroiPushBlocked === 'function') {
                    const beforeN = items.length;
                    items = items.filter(function(item) {
                        if (!item) return false;
                        const row = typeof chPushSpriceFindRowBySku === 'function' ? chPushSpriceFindRowBySku(item.sku) : null;
                        const d = (row && typeof row.getData === 'function') ? (row.getData() || {}) : {};
                        const blocked = global.chPromoSnroiPushBlocked(d, item.price);
                        if (blocked && row) {
                            // Row was marked queued before this filter ran; clear it so the spinner doesn't stick.
                            try {
                                chPushSafeRowUpdate(row, { PUSH_PRC_STATUS: 'saved', SPRICE_STATUS: 'saved', push_prc: 'saved' });
                                if (typeof chPushPaintRowColumns === 'function') chPushPaintRowColumns(row);
                            } catch (e) { /* ignore */ }
                        }
                        return !blocked;
                    });
                    const droppedN = beforeN - items.length;
                    if (droppedN > 0 && !opts.silent) {
                        chPushSpriceToast('warning', droppedN + ' SKU(s) not pushed: SNROI is negative at that S PRC');
                    }
                }
                if (!CH_PUSH_SPRICE_LIVE) {
                    if (!opts.silent) {
                        chPushSpriceToast('error', 'Live S PRC push is disabled on this environment');
                    }
                    return;
                }
                if (!CH_PUSH_SPRICE_CAN_LIVE) {
                    if (!opts.silent) {
                        chPushSpriceToast('error', 'Live S PRC push is not available for this channel');
                    }
                    return;
                }
                if (opts.exclusive) chPushSpriceExclusive = true;
                if (opts.replacePending) chPushSpriceReplacePending = true;
                if (!items || !items.length) return;
                items.forEach(function(item) {
                    if (!item) return;
                    const sku = String(item.sku || '').trim();
                    const price = chPushSpriceRound2(item.price);
                    if (!sku || !(price > 0) || sku.toUpperCase().indexOf('PARENT') !== -1) return;
                    const key = sku.toUpperCase();
                    // A manual Push Prc click (no onlyChanged) always goes through. Auto pushes are skipped when
                    // this exact SKU + price was already sent this page load, and the server drops SKUs whose
                    // stored Price already equals the S PRC.
                    const prev = chPushSpriceBuf[key];
                    const changedOnly = !!opts.onlyChanged && (!prev || prev.only_changed === 1);
                    if (opts.onlyChanged) {
                        if (chPushSpriceWasSent(sku, price)) return;
                        chPushSpriceSent[chPushSpriceSentKey(sku, price)] = true;
                    }
                    chPushSpriceBuf[key] = { sku: sku, price: price, only_changed: changedOnly ? 1 : 0 };
                });
                const n = Object.keys(chPushSpriceBuf).length;
                if (!n) return;
                chPushSpriceLiveRun = true;
                chPushSpriceExpecting = true;
                if (!opts.silent) {
                    setChannelPushSpriceProgress({
                        active: true,
                        done: 0,
                        total: n,
                        ok: 0,
                        fail: 0,
                        pct: 0,
                        title: 'S PRC queue',
                    });
                }
                clearTimeout(chPushSpriceTimer);
                chPushSpriceTimer = setTimeout(flushChannelPushSprice, opts.immediate ? 0 : 180);
            }
            function chPushSpriceDataForSku(sku, row) {
                if (row && typeof row.getData === 'function') {
                    const fromRow = row.getData() || {};
                    if (fromRow['(Child) sku'] || fromRow.SKU || fromRow.sku) return fromRow;
                }
                if (row && (row['(Child) sku'] || row.SKU || row.sku)) return row;
                const want = String(sku || '').trim().toUpperCase();
                if (!want) return {};
                const foundRow = chPushSpriceFindRowBySku(want);
                if (foundRow && typeof foundRow.getData === 'function') return foundRow.getData() || {};
                let found = null;
                const walk = function(arr) {
                    if (found || !Array.isArray(arr)) return;
                    for (let i = 0; i < arr.length; i++) {
                        const item = arr[i];
                        if (!item) continue;
                        const s = String(item['(Child) sku'] || item.SKU || item.sku || '').trim().toUpperCase();
                        if (s === want) { found = item; return; }
                        if (Array.isArray(item._children)) walk(item._children);
                    }
                };
                try { if (typeof allTableData !== 'undefined') walk(allTableData); } catch (e) { /* TDZ */ }
                if (!found && global.allTableData) walk(global.allTableData);
                return found || {};
            }
            function enqueueChannelPushSpriceAfterSave(sku, price, row, opts) {
                if (chPushSpriceServerOnly()) return false;
                opts = opts || {};
                const isTemu = CH_PUSH_SPRICE_CHANNEL === 'temu' || CH_PUSH_SPRICE_CHANNEL === 'temu2' || CH_PUSH_SPRICE_CHANNEL === 'temu3';
                const force = opts.force === true || (isTemu && opts.force !== false);
                const d = chPushSpriceDataForSku(sku, row);
                let p = chPushSpriceRound2(price);
                if (!force && !chPushIsNeweggIncrease(d, p)) {
                    if (typeof chPromoCapSpriceToLmp === 'function') p = chPromoCapSpriceToLmp(d, p);
                    else if (window.SpriceLmpCap && d) p = SpriceLmpCap.prepare(d, p);
                    if (typeof chPromoFloorShopifySpriceToAmz === 'function') {
                        p = chPromoFloorShopifySpriceToAmz(d, p);
                    }
                }
                p = chPushSpriceCapMacysToAmz(d, p);
                if (!sku || !(p > 0)) return false;
                if (String(sku).toUpperCase().indexOf('PARENT') !== -1) return false;
                // Blue badge is only in-stock rows. Out-of-stock SKUs were filling a 2,400 push.
                if (!force && (CH_PUSH_SPRICE_CHANNEL === 'tiktok' || CH_PUSH_SPRICE_CHANNEL === 'tiktok2')) {
                    if (!(parseFloat(d && d.INV) > 0)) return false;
                }
                if (chPushSpriceRowBlocked(d)) return false;
                if (!CH_PUSH_SPRICE_CAN_LIVE) return false;
                if (!chPushSpriceAutoPushAllowed()) {
                    try {
                        const status = String(d.SPRICE_STATUS || '');
                        if (status === 'queued' || status === 'processing') {
                            chPushSafeRowUpdate(row, { SPRICE_STATUS: 'saved' });
                        }
                    } catch (e) { /* ignore */ }
                    return false;
                }
                if (typeof global.chPromoSnroiPushBlocked === 'function' && global.chPromoSnroiPushBlocked(d, p)) {
                    return false;
                }
                if (!force) {
                    const live = chPushSpriceLiveFromRow(d);
                    // Same as scanAndQueue / other analytics pages: only queue a
                    // listed SKU whose live Price differs from S PRC. Missing
                    // (live = 0) and already-matching prices are skipped.
                    if (!(live > 0) || chPushSpriceNearlyEqual(p, live)) return false;
                    if (chPushSpriceAlreadyPushedToSaved(d, p)) return false;
                    if (typeof chPromoIsEndedListing === 'function' && chPromoIsEndedListing(d)) return false;
                    // Same SKU + price already sent to the queue this page load: do not queue it again.
                    if (chPushSpriceWasSent(sku, p)) return false;
                }
                try {
                    chPushSafeRowUpdate(row, { SPRICE_STATUS: 'queued', push_status: 'queued' });
                } catch (e) { /* ignore */ }
                if (chPushSpriceUsesClientPump()) {
                    enqueueChannelPushSpriceClient([{ sku: sku, price: p, row: row }]);
                    return true;
                }
                enqueueChannelPushSprice([{ sku: sku, price: p }], {
                    exclusive: true,
                    onlyChanged: !force,
                    immediate: opts.immediate !== false,
                });
                return true;
            }
            function chPushSpriceFindRowBySku(sku) {
                const want = String(sku || '').trim().toUpperCase();
                if (!want) return null;
                let found = null;
                try {
                    const tbl = (typeof table !== 'undefined' && table) ? table : null;
                    if (tbl) {
                        chPushSpriceWalkRows(tbl, function(row, d) {
                            if (found || !d) return;
                            const s = String(d['(Child) sku'] || d.SKU || d.sku || '').trim().toUpperCase();
                            if (s === want) found = row;
                        });
                    }
                } catch (e) { /* ignore */ }
                return found;
            }
            function chPushClientPatchDatasets(sku, patch) {
                const want = String(sku || '').trim().toUpperCase();
                if (!want || !patch) return;
                const walk = function(arr) {
                    if (!Array.isArray(arr)) return;
                    arr.forEach(function(row) {
                        if (!row) return;
                        const s = String(row['(Child) sku'] || row.SKU || row.sku || '').trim().toUpperCase();
                        if (s === want) Object.assign(row, patch);
                        if (Array.isArray(row._children)) walk(row._children);
                    });
                };
                try {
                    if (typeof allTableData !== 'undefined') walk(allTableData);
                } catch (e) { /* ignore */ }
                if (global.allTableData) walk(global.allTableData);
            }
            function chPushClientApplyResult(item, ok, livePrice, errMsg) {
                const live = chPushSpriceRound2(livePrice != null ? livePrice : item.price);
                const patch = {};
                if (ok && CH_PUSH_SPRICE_STAGED) {
                    patch.SPRICE_STATUS = patch.push_status = patch.PUSH_PRC_STATUS = patch.push_prc = 'saved';
                    patch.PUSH_PRC_ERROR = '';
                } else if (ok) {
                    patch.SPRICE_STATUS = 'pushed';
                    patch.push_status = 'pushed';
                    patch.PUSH_PRC_STATUS = 'pushed';
                    patch.push_prc = 'pushed';
                    if (live > 0) {
                        patch[CH_PUSH_SPRICE_PRICE_FIELD] = live;
                        patch['eBay Price'] = live;
                        if (CH_PUSH_SPRICE_PRICE_FIELD !== 'price') patch.price = live;
                        patch.PUSH_PRC_VALUE = live;
                        patch.SPRICE_PUSHED_VALUE = live;
                        if (CH_PUSH_SPRICE_CHANNEL === 'alibaba') {
                            patch.sku_price = live;
                            patch._price_pulling = !!CH_PUSH_SPRICE_CAN_PULL;
                        }
                    }
                } else {
                    patch.SPRICE_STATUS = 'error';
                    patch.push_status = 'error';
                    patch.PUSH_PRC_STATUS = 'error';
                    patch.push_prc = 'error';
                    patch.PUSH_PRC_ERROR = String(errMsg || 'Push failed');
                    const err = String(errMsg || '').toLowerCase();
                    if (err.indexOf('291') !== -1 || err.indexOf('ended listing') !== -1) {
                        patch.listing_status = 'ENDED';
                        patch.listing_ended = true;
                    }
                }
                chPushStripPriceKeys(patch);
                const row = item.row;
                const d = (row && typeof row.getData === 'function') ? (row.getData() || {}) : (item.data || {});
                if (typeof window.aeApplyPushPatchToSku === 'function' && CH_PUSH_SPRICE_CHANNEL === 'aliexpress') {
                    window.aeApplyPushPatchToSku(item.sku, patch);
                    chPushClientPatchDatasets(item.sku, patch);
                    return;
                }
                if (typeof window.sheinApplyPushPatchToSku === 'function' && CH_PUSH_SPRICE_CHANNEL === 'shein') {
                    window.sheinApplyPushPatchToSku(item.sku, patch);
                    chPushClientPatchDatasets(item.sku, patch);
                    return;
                }
                if (ok && CH_PUSH_SPRICE_CHANNEL === 'shopify_b2c'
                    && live > 0
                    && row
                    && typeof global.shopifyB2cApplyLivePriceToRow === 'function') {
                    global.shopifyB2cApplyLivePriceToRow(row, live, { SPRICE_STATUS: 'pushed' });
                } else if (row && typeof row.update === 'function') {
                    chPushSafeRowUpdate(row, patch);
                } else if (d) {
                    Object.assign(d, patch);
                }
                if (CH_PUSH_SPRICE_CHANNEL === 'alibaba' && typeof window.abApplyPushPatch === 'function') {
                    window.abApplyPushPatch(item.sku, patch);
                }
                chPushClientPatchDatasets(item.sku, patch);
                chPushPaintRowColumns(row);
                if (typeof updateSummary === 'function') {
                    clearTimeout(chPushClientApplyResult._sumTimer);
                    chPushClientApplyResult._sumTimer = setTimeout(function() {
                        try { updateSummary(); } catch (e) { /* ignore */ }
                    }, 400);
                }
            }
            function enqueueChannelPushSpriceClient(items, opts) {
                if (chPushSpriceServerOnly()) return 0;
                opts = opts || {};
                if (!CH_PUSH_SPRICE_LIVE) {
                    chPushSpriceToast('error', 'Live S PRC push is disabled on this environment');
                    return 0;
                }
                if (!chPushSpriceUsesClientPump()) return 0;
                if (opts.replacePending) {
                    chPushClientQ = [];
                }
                let n = 0;
                (items || []).forEach(function(item) {
                    if (!item) return;
                    const sku = String(item.sku || '').trim();
                    const price = chPushSpriceRound2(item.price);
                    if (!sku || !(price > 0) || sku.toUpperCase().indexOf('PARENT') !== -1) return;
                    const key = sku.toUpperCase();
                    const dedupe = key + '|' + price.toFixed(2);
                    if (opts.force) chPushClientPushed.delete(dedupe);
                    if (chPushClientPushed.has(dedupe)) return;
                    chPushClientQ = chPushClientQ.filter(function(it) {
                        return String(it.sku).toUpperCase() !== key;
                    });
                    const row = (item.row && typeof item.row.getData === 'function')
                        ? item.row
                        : chPushSpriceFindRowBySku(sku);
                    const d = (row && typeof row.getData === 'function')
                        ? (row.getData() || {})
                        : (item.data || {});
                    if (d && chPushSpriceRowBlocked(d)) return;
                    chPushClientQ.push({ sku: sku, price: price, row: row, data: d });
                    n++;
                });
                if (!n && !chPushClientBusy()) return 0;
                chPushClientCancelled = false;
                chPushClientTokenDead = false;
                chPushClientTokenDeadNotified = false;
                chPushClientTotal = chPushClientDone + chPushClientQ.length + chPushClientInflight;
                chPushClientSetProgress(true);
                chPushClientPump();
                return n;
            }
            function chPushSpriceResponseMessage(resp) {
                if (!resp) return 'Push failed';
                if (resp.message) return String(resp.message);
                const errs = resp.errors;
                if (Array.isArray(errs) && errs.length && errs[0]) {
                    return String(errs[0].message || errs[0].LongMessage || errs[0].ShortMessage || 'Push failed');
                }
                return 'Push failed';
            }
            function chPushSpriceStopForDeadToken(msg) {
                const s = String(msg || '').toLowerCase();
                const dead = s.indexOf('refresh token expired') !== -1 || s.indexOf('invalid_grant') !== -1;
                if (!dead) return false;
                chPushClientQ = [];
                chPushClientCancelled = true;
                chPushClientTokenDead = true;
                if (!chPushClientTokenDeadNotified) {
                    chPushClientTokenDeadNotified = true;
                    chPushSpriceToast('error', 'eBay refresh token expired. Price push stopped until a new refresh token is saved.');
                }
                setChannelPushSpriceProgress({
                    active: false,
                    done: chPushClientDone,
                    total: chPushClientTotal,
                    fail: chPushClientFail + 1,
                    pct: 0,
                    msg: 'Refresh token expired',
                });
                return true;
            }
            function chPushClientPump() {
                if (chPushClientCancelled) return;
                while (chPushClientInflight < CH_PUSH_SPRICE_CLIENT_MAX && chPushClientQ.length) {
                    const item = chPushClientQ.shift();
                    chPushClientInflight++;
                    chPushSafeRowUpdate(item.row, { SPRICE_STATUS: 'queued', push_status: 'queued' });
                    chPushClientSetProgress(true);
                    $.ajax({
                        url: CH_PUSH_SPRICE_PUSH_URL,
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': chPushSpriceCsrf(), 'Accept': 'application/json' },
                        data: {
                            _token: chPushSpriceCsrf(),
                            sku: String(item.sku || '').trim(),
                            price: Number(item.price).toFixed(2),
                        },
                    }).done(function(resp) {
                        if (resp && resp.success) {
                            chPushClientOk++;
                            const live = resp.ebay_price != null ? resp.ebay_price
                                : (resp.price != null ? resp.price : item.price);
                            chPushClientPushed.add(String(item.sku).toUpperCase() + '|' + Number(item.price).toFixed(2));
                            if (chPushClientOkSkus.indexOf(item.sku) === -1) {
                                chPushClientOkSkus.push(item.sku);
                            }
                            chPushClientApplyResult(item, true, live, null);
                        } else {
                            const msg = chPushSpriceResponseMessage(resp);
                            if (chPushSpriceStopForDeadToken(msg)) return;
                            chPushClientFail++;
                            chPushClientApplyResult(item, false, null, msg);
                        }
                    }).fail(function(xhr) {
                        const msg = chPushSpriceResponseMessage(xhr && xhr.responseJSON);
                        if (chPushSpriceStopForDeadToken(msg)) return;
                        chPushClientFail++;
                        chPushClientApplyResult(item, false, null, msg);
                    }).always(function() {
                        chPushClientDone++;
                        chPushClientInflight--;
                        if (chPushClientTokenDead) {
                            if (!chPushClientInflight) {
                                setChannelPushSpriceProgress({
                                    active: false,
                                    done: chPushClientDone,
                                    total: chPushClientTotal,
                                    fail: 1,
                                    pct: 0,
                                    msg: 'Refresh token expired',
                                });
                            }
                            return;
                        }
                        const busy = chPushClientBusy();
                        chPushClientSetProgress(busy);
                        if (!busy) {
                            if (chPushClientOk > 0) {
                                chPushSpriceToast(
                                    'success',
                                    'S PRC: ' + chPushClientOk + ' ok'
                                    + (chPushClientFail ? (' · ' + chPushClientFail + ' failed') : '')
                                );
                                if (chPushClientOkSkus.length) {
                                    const toPull = chPushClientOkSkus.slice();
                                    chPushClientOkSkus = [];
                                    chPushSpricePullAfterPush(toPull);
                                }
                            } else if (chPushClientFail > 0) {
                                chPushSpriceToast('error', 'S PRC: ' + chPushClientFail + ' failed');
                            }
                            setTimeout(function() {
                                if (chPushClientBusy()) return;
                                chPushClientDone = 0;
                                chPushClientOk = 0;
                                chPushClientFail = 0;
                                chPushClientTotal = 0;
                            }, 12000);
                            if (typeof global.chPromoEbayPushLeftoverBlues === 'function') {
                                setTimeout(global.chPromoEbayPushLeftoverBlues, 1500);
                            }
                        } else {
                            setTimeout(chPushClientPump, 200);
                        }
                    });
                }
            }
            function chPushSpriceIsChild(d) {
                if (!d || d.is_parent_summary || d.is_parent_row || d.is_parent) return false;
                const sku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
                return !!sku && sku.toUpperCase().indexOf('PARENT') === -1;
            }
            function chPushSpriceWalkRows(tbl, fn) {
                if (!tbl) return;
                const seen = new Set();
                function walk(row) {
                    if (!row || seen.has(row) || typeof row.getData !== 'function') return;
                    seen.add(row);
                    fn(row, row.getData() || {});
                    if (typeof row.getTreeChildren === 'function') {
                        (row.getTreeChildren() || []).forEach(walk);
                    }
                }
                let rows = [];
                try { rows = tbl.getRows() || []; } catch (e) { rows = []; }
                if (!rows.length) {
                    try { rows = tbl.getRows('active') || []; } catch (e) { rows = []; }
                }
                rows.forEach(walk);
            }
            function chPushSpriceDatasetRows() {
                let raw = [];
                try {
                    if (Array.isArray(global.aeFullTableData) && global.aeFullTableData.length) {
                        raw = global.aeFullTableData;
                    }
                } catch (e) { /* ignore */ }
                try {
                    if (!raw.length && Array.isArray(global.allTableData) && global.allTableData.length) {
                        raw = global.allTableData;
                    }
                } catch (e) { /* ignore */ }
                if (!raw.length) {
                    try {
                        if (typeof aeFullTableData !== 'undefined' && Array.isArray(aeFullTableData) && aeFullTableData.length) {
                            raw = aeFullTableData;
                        }
                    } catch (e) { /* TDZ */ }
                }
                if (!raw.length) {
                    try {
                        if (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) {
                            raw = allTableData;
                        }
                    } catch (e) { /* TDZ before let allTableData */ }
                }
                if (!raw.length) return [];
                const flat = [];
                const seen = new Set();
                function walk(d) {
                    if (!d || typeof d !== 'object') return;
                    const sku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim().toUpperCase();
                    if (sku) {
                        if (seen.has(sku)) return;
                        seen.add(sku);
                    }
                    flat.push(d);
                    const kids = d._children;
                    if (Array.isArray(kids) && kids.length) {
                        kids.forEach(walk);
                    }
                }
                raw.forEach(walk);
                return flat;
            }
            function chPushSpricePageHasBlueTriangle(d) {
                const named = {
                    shopify_b2c: 'shopifyB2cHasBlueTriangle',
                    shopify_b2b: 'shopifyB2bHasBlueTriangle',
                    ebay1: 'ebay1HasBlueTriangle',
                    ebay2: 'ebay2HasBlueTriangle',
                    ebay3: 'ebay3HasBlueTriangle',
                    walmart: 'walmartHasBlueTriangle',
                    tiktok: 'ttHasBlueTriangle',
                    tiktok2: 'ttHasBlueTriangle',
                    reverb: 'reverbHasBlueTriangle',
                    doba: 'dobaHasBlueTriangle',
                    doba_withoutship: 'dobaWithoutshipHasBlueTriangle',
                    macys: 'macysHasBlueTriangle',
                    macy: 'macysHasBlueTriangle',
                    bestbuy: 'bestbuyHasBlueTriangle',
                    purchasing_power: 'ppHasBlueTriangle',
                    newegg: 'neHasBlueTriangle',
                    shein: 'sheinHasBlueTriangle',
                    mercari_wship: 'mercWsHasBlueTriangle',
                    mercari_woship: 'mercWosHasBlueTriangle',
                    topdawg: 'tdHasBlueTriangle',
                    fb_marketplace: 'fbMpHasBlueTriangle',
                    temu: 'temuHasBlueTriangle',
                    temu2: 'temuHasBlueTriangle',
                    temu3: 'temu2HasBlueTriangle',
                    aliexpress: 'aeHasBlueTriangle',
                    alibaba: 'abHasBlueTriangle',
                    vinted: 'dpHasBlueTriangle',
                    instagram: 'dpHasBlueTriangle',
                    wayfair: 'wayfairHasBlueTriangle',
                    pls: 'plsHasBlueTriangle',
                    faire: 'frHasBlueTriangle',
                    depop: 'dpHasBlueTriangle',
                };
                const fn = global[named[CH_PUSH_SPRICE_CHANNEL]];
                if (typeof fn === 'function') return !!fn(d);
                if (!chPushSpriceIsChild(d)) return false;
                if (!(parseFloat(d && (d.INV != null ? d.INV : d.inv)) > 0)) return false;
                const saved = chPushSpriceSavedFromRow(d);
                const live = chPushSpriceLiveFromRow(d);
                return saved > 0 && live > 0 && !chPushSpriceNearlyEqual(saved, live);
            }
            function chPushSpriceRowBlocked(d, manual = false) {
                if (!d) return true;
                if (CH_PUSH_SPRICE_CHANNEL === 'topdawg' && d.SPRICE_CLEARED) return true;
                if (!manual && !chPushSpricePageHasBlueTriangle(d)) return true;
                if (typeof chPromoIsEndedListing === 'function' && chPromoIsEndedListing(d)) return true;
                const flag = String(d.live_inactive || d.listing_status || '').toLowerCase();
                if (['inactive', 'offline', 'ended', 'disabled'].indexOf(flag) !== -1) return true;
                if (d.is_pp_inactive === true || d.is_missing_pp === true) return true;
                if (d.is_bb_inactive === true || d.is_missing_bb === true) return true;
                if (typeof isPpListed === 'function' && CH_PUSH_SPRICE_CHANNEL === 'purchasing_power' && !isPpListed(d)) return true;
                if (typeof isBbListed === 'function' && CH_PUSH_SPRICE_CHANNEL === 'bestbuy' && !isBbListed(d)) return true;
                if (typeof isMacysListed === 'function' && (CH_PUSH_SPRICE_CHANNEL === 'macys' || CH_PUSH_SPRICE_CHANNEL === 'macy') && !isMacysListed(d)) return true;
                if (d.is_missing_macy === true) return true;
                // Shein: a row that is not on Shein (no skuCode: renamed / delisted SKU) cannot be pushed.
                if (CH_PUSH_SPRICE_CHANNEL === 'shein' && (d.is_missing_shein === true || String(d.missing || '').toUpperCase() === 'M')) return true;
                return false;
            }
            function chPushSpriceAlreadyPushedToSaved(d, saved) {
                const status = String(d && (d.SPRICE_STATUS || d.push_status) || '').toLowerCase();
                if (status !== 'pushed') return false;
                const pushed = chPushSpriceRound2(
                    d && (d.SPRICE_PUSHED_VALUE != null ? d.SPRICE_PUSHED_VALUE : d.CHANNEL_PUSHED_PRICE)
                );
                return pushed > 0 && chPushSpriceNearlyEqual(pushed, saved);
            }
            function chPushSpriceLiveFromRow(d) {
                if (!d) return 0;
                const raw = d[CH_PUSH_SPRICE_PRICE_FIELD] != null && d[CH_PUSH_SPRICE_PRICE_FIELD] !== ''
                    ? d[CH_PUSH_SPRICE_PRICE_FIELD]
                    : (d.ebay_price != null && d.ebay_price !== ''
                        ? d.ebay_price
                        : (d.Price != null ? d.Price : 0));
                return chPushSpriceRound2(raw);
            }
            function chPushSpriceDilIsOn() {
                return typeof global.spriceActiveRule === 'function' && global.spriceActiveRule() === 'dil';
            }
            function chPushSpriceSavedFromRow(d) {
                // Alibaba pushes the saved S PRC (Ship already taken off). Rules off does not zero it:
                // a manual push still sends that price when it differs from the live Price.
                if (CH_PUSH_SPRICE_CHANNEL === 'alibaba') {
                    if (typeof global.abPushPrice === 'function') {
                        const shown = chPushSpriceRound2(global.abPushPrice(d));
                        if (shown > 0) return shown;
                    }
                    return chPushSpriceRound2(d && (d.SPRICE != null ? d.SPRICE : d.sprice));
                }
                // Shopify B2C: S PRC is owned by the server (Std prc vs dil + LMP / Amz cap, saved on the row).
                // Queue and SNROI-check exactly the S PRC the cell shows, not a fresh client-side rule price.
                if (CH_PUSH_SPRICE_CHANNEL === 'shopify_b2c' && typeof global.shopifyB2cShownSprice === 'function') {
                    const shownB2c = chPushSpriceRound2(global.shopifyB2cShownSprice(d));
                    if (shownB2c > 0) return shownB2c;
                }
                if (/^(ebay1|ebay2|ebay3)$/.test(CH_PUSH_SPRICE_CHANNEL)) {
                    // Saved S PRC is what the blue badge compares and the only price the server will push.
                    if (d && d.SPRICE_SERVER !== undefined) {
                        const savedServer = chPushSpriceRound2(d.SPRICE_SERVER);
                        if (savedServer > 0) return savedServer;
                    }
                    const pageFn = CH_PUSH_SPRICE_CHANNEL === 'ebay2'
                        ? global.ebay2DisplayedSprice
                        : (CH_PUSH_SPRICE_CHANNEL === 'ebay3'
                            ? global.ebay3DisplayedSprice
                            : global.ebayDisplayedSprice);
                    if (typeof pageFn === 'function') {
                        const shown = chPushSpriceRound2(pageFn(d));
                        if (shown > 0) return shown;
                    }
                }
                if (typeof chPromoPushSpriceAmount === 'function') {
                    const shown = chPushSpriceRound2(chPromoPushSpriceAmount(d));
                    if (shown > 0) return shown;
                }
                const pageShown = [
                    'shopifyB2bDisplayedSprice',
                    'shopifyB2cDisplayedSprice',
                    'ebay3DisplayedSprice',
                    'ebay2DisplayedSprice',
                    'ebayDisplayedSprice',
                ];
                const dilOn = chPushSpriceDilIsOn();
                for (let i = 0; i < pageShown.length; i++) {
                    const fn = global[pageShown[i]];
                    if (typeof fn !== 'function') continue;
                    const shown = chPushSpriceRound2(fn(d));
                    if (!(shown > 0)) continue;
                    if (!dilOn && typeof global.ebaySprcDilForRow === 'function') {
                        const dil = chPushSpriceRound2(global.ebaySprcDilForRow(d));
                        if (dil > 0 && Math.abs(shown - dil) < 0.005) continue;
                    }
                    return shown;
                }
                let saved = 0;
                if (typeof chPromoSavedOrLiveSprice === 'function') {
                    saved = chPushSpriceRound2(chPromoSavedOrLiveSprice(d));
                }
                if (!(saved > 0)) {
                    saved = chPushSpriceRound2(d && (d.SPRICE != null ? d.SPRICE : d.sprice));
                }
                if (!dilOn && saved > 0 && typeof global.ebaySprcDilForRow === 'function') {
                    const dil = chPushSpriceRound2(global.ebaySprcDilForRow(d));
                    if (dil > 0 && Math.abs(saved - dil) < 0.005) return 0;
                }
                return saved;
            }
            function chPushSpriceFillFromRow(d) {
                return chPushSpriceSavedFromRow(d);
            }
            function scanAndQueueChannelPushSprice(tbl, opts) {
                if (chPushSpriceServerOnly()) return;
                opts = opts || {};
                // Catalog catch-up is opt-in ({ catalog: true }). Only saved S PRC ≠ live Price.
                if (!opts.catalog) return;
                if (opts.once !== false && opts.silent && window._chPushSpricePageChecked) return;
                if (opts.once !== false && opts.silent) window._chPushSpricePageChecked = true;
                if (!chPushSpriceAutoPushAllowed()) return;
                if (chPushSpriceUsesClientPump() && chPushClientBusy() && !opts.catalog) return;
                if (typeof global.chPromoEbaySpriceSlabsReady === 'function' && !global.chPromoEbaySpriceSlabsReady()) {
                    const slabRetry = opts.slabRetry || 0;
                    if (slabRetry < 12) {
                        setTimeout(function() {
                            scanAndQueueChannelPushSprice(tbl, Object.assign({}, opts, { slabRetry: slabRetry + 1 }));
                        }, 400);
                    }
                    return;
                }
                if (!CH_PUSH_SPRICE_LIVE) {
                    if (!opts.silent) {
                        chPushSpriceToast('error', 'Live S PRC push is disabled on this environment');
                    }
                    return;
                }
                if (!tbl) {
                    try {
                        if (typeof table !== 'undefined' && table) tbl = table;
                    } catch (e) { /* TDZ */ }
                }
                const extra = chPushSpriceDatasetRows();
                if (!tbl && !extra.length) return;
                const jobs = [];
                const seen = new Set();
                // Blue SKUs that are not queued, so the bar can say why the badge count is higher than the queue.
                const waitingPushed = [];
                let sentThisLoad = 0;
                // Blue SKUs eBay has no live listing for (status MISSING / NOT_LISTED): a price push can never reach them.
                let notListed = 0;
                function consider(row, d) {
                    if (!chPushSpriceIsChild(d)) return;
                    if (chPushSpriceRowBlocked(d)) return;
                    const sku = String(d['(Child) sku'] || d.SKU || d.sku || '').trim();
                    const key = sku.toUpperCase();
                    if (!sku || seen.has(key)) return;
                    seen.add(key);
                    if (['MISSING', 'NOT_LISTED'].indexOf(String(d.listing_status || '').trim().toUpperCase()) !== -1) {
                        notListed++;
                        return;
                    }
                    let saved = chPushSpriceSavedFromRow(d);
                    saved = chPushSpriceCapMacysToAmz(d, saved);
                    if (!(saved > 0)) return;
                    const live = chPushSpriceLiveFromRow(d);
                    if (!(live > 0) || chPushSpriceNearlyEqual(saved, live)) return;
                    // TopDawg (and other review-queue channels) accept a push with
                    // 200 "submitted for review" while live Price stays old. Do not
                    // re-queue the same S PRC or reload keeps sending 21/30 forever.
                    // A manual Push now still sends it: the person asked for every S PRC that differs from Price,
                    // including when Sprc Dil and Std prc vs dil are both off.
                    if (!opts.manual && chPushSpriceAlreadyPushedToSaved(d, saved)) {
                        // Blue badge still counts it: the marketplace has the push but its live Price is not read back yet.
                        waitingPushed.push(sku);
                        return;
                    }
                    // Already sent at this S PRC this page load (the job is still working through it).
                    if (!opts.manual && chPushSpriceWasSent(sku, saved)) {
                        sentThisLoad++;
                        return;
                    }
                    jobs.push({ sku: sku, price: saved, row: row, data: d });
                }
                if (tbl) chPushSpriceWalkRows(tbl, consider);
                extra.forEach(function(d) { if (d) consider(null, d); });
                if (!jobs.length) {
                    // Everything blue was already sent and the server job is still pushing it: leave the bar alone.
                    if (chPushSpricePollTimer || chPushSpriceFlushing || chPushClientBusy()) return;
                    const retry = opts.retry || 0;
                    if (opts.catalog && retry < 6) {
                        setTimeout(function() {
                            scanAndQueueChannelPushSprice(tbl, Object.assign({}, opts, { retry: retry + 1 }));
                        }, 700);
                        return;
                    }
                    window._chPromoEbayBlueScanStarted = false;
                    const stillLoading = !chPushSpriceDatasetRows().length;
                    if (stillLoading) {
                        if ((window._chPushSpriceLeftoverPasses || 0) > 0) {
                            window._chPushSpriceLeftoverPasses -= 1;
                        }
                        if (!opts.silent) {
                            setChannelPushSpriceProgress({
                                active: true,
                                done: 0,
                                total: 0,
                                pct: 0,
                                msg: 'Starting…',
                            });
                        }
                        chPushSpriceScheduleLeftover(2000);
                        return;
                    }
                    // Nothing new to queue, but blue SKUs remain: they were already pushed at this S PRC and the
                    // marketplace live Price (the Price column) has not caught up. Read the live Price back instead of
                    // leaving them blue until the next daily sync, at most once per SKU set every 10 minutes.
                    if (waitingPushed.length && CH_PUSH_SPRICE_CAN_PULL && !chPushClientBusy()) {
                        const pullKey = waitingPushed.slice().sort().join('|');
                        const last = window._chPushSpriceWaitingPull || { key: '', at: 0 };
                        if (last.key !== pullKey || Date.now() - last.at > 10 * 60 * 1000) {
                            window._chPushSpriceWaitingPull = { key: pullKey, at: Date.now() };
                            chPushSpricePullAfterPush(waitingPushed.slice(0, 60));
                        }
                    }
                    if (!opts.silent) {
                        const why = [];
                        if (waitingPushed.length) why.push(waitingPushed.length + ' pushed, waiting for the marketplace Price');
                        if (sentThisLoad) why.push(sentThisLoad + ' sent, still processing');
                        if (notListed) why.push(notListed + ' not listed on eBay (cannot be pushed)');
                        setChannelPushSpriceProgress({
                            active: false,
                            done: 0,
                            total: 0,
                            pct: 0,
                            msg: why.length ? ('No new S PRC to push · ' + why.join(' · ')) : 'No S PRC to push',
                        });
                    }
                    return;
                }
                if (chPushSpriceUsesClientPump()) {
                    enqueueChannelPushSpriceClient(jobs, {
                        replacePending: CH_PUSH_SPRICE_CHANNEL === 'ebay1'
                            || CH_PUSH_SPRICE_CHANNEL === 'ebay2'
                            || CH_PUSH_SPRICE_CHANNEL === 'ebay3',
                    });
                } else {
                    enqueueChannelPushSprice(jobs, {
                        onlyChanged: true,
                        silent: !!opts.silent,
                        replacePending: CH_PUSH_SPRICE_CHANNEL === 'shopify_b2c'
                            || CH_PUSH_SPRICE_CHANNEL === 'shopify_b2b',
                    });
                }
            }
            function chPushSpriceCountBlues() {
                let n = 0;
                chPushSpriceDatasetRows().forEach(function(d) {
                    if (!chPushSpriceIsChild(d)) return;
                    if (chPushSpricePageHasBlueTriangle(d)) n++;
                });
                return n;
            }
            function chPushSpriceAnyBusy() {
                if (chPushSpriceUsesClientPump() && chPushClientBusy()) return true;
                if (chPushSpriceFlushing) return true;
                // Same as Amazon: while a server job is polling, do not re-append the same blues.
                if (chPushSpricePollTimer && /^(ebay1|ebay2|ebay3)$/.test(CH_PUSH_SPRICE_CHANNEL)) return true;
                return false;
            }
            function chPushSpricePushLeftoverBlues() {
                if (!chPushSpriceAutoPushAllowed()) return;
                if (chPushSpriceAnyBusy()) return;
                const n = chPushSpriceCountBlues();
                if (!(n > 0)) {
                    window._chPushSpriceLeftoverLastN = 0;
                    return;
                }
                if (n !== window._chPushSpriceLeftoverLastN) {
                    window._chPushSpriceLeftoverLastN = n;
                    window._chPushSpriceLeftoverPasses = 0;
                }
                if ((window._chPushSpriceLeftoverPasses || 0) >= 12) return;
                window._chPushSpriceLeftoverPasses = (window._chPushSpriceLeftoverPasses || 0) + 1;
                let tbl = null;
                try {
                    if (typeof table !== 'undefined' && table) tbl = table;
                } catch (e) { /* TDZ */ }
                scanAndQueueChannelPushSprice(tbl, { once: false, silent: false, catalog: true });
            }
            function chPushSpriceScheduleLeftover(delayMs) {
                clearTimeout(window._chPushSpriceLeftoverTimer);
                window._chPushSpriceLeftoverTimer = setTimeout(chPushSpricePushLeftoverBlues, delayMs || 2000);
            }
            function chPushSpriceWatchBlueBadges() {
                document.querySelectorAll('[id$="-blue-triangle-badge"]').forEach(function(el) {
                    if (el._chPushBlueWatch) return;
                    el._chPushBlueWatch = true;
                    const obs = new MutationObserver(function() {
                        const n = parseInt(String(el.textContent || '').replace(/[^\d]/g, ''), 10) || 0;
                        if (n > 0) chPushSpriceScheduleLeftover(2000);
                    });
                    obs.observe(el, { childList: true, characterData: true, subtree: true });
                });
            }
            setTimeout(chPushSpriceWatchBlueBadges, 800);
            setInterval(chPushSpriceWatchBlueBadges, 4000);

            global.enqueueChannelPushSprice = enqueueChannelPushSprice;
            global.chManualPriceRowBlocked = d => chPushSpriceRowBlocked(d, true);
            global.enqueueChannelPushSpriceAfterSave = enqueueChannelPushSpriceAfterSave;
            global.enqueueChannelPushSpriceClient = enqueueChannelPushSpriceClient;
            global.chPushSpricePullAfterPush = chPushSpricePullAfterPush;
            global.chPushSpriceAutoPushAllowed = chPushSpriceAutoPushAllowed;
            global.scanAndQueueChannelPushSprice = scanAndQueueChannelPushSprice;
            global.startChannelPushSpricePoll = startChannelPushSpricePoll;
            global.setChannelPushSpriceProgress = setChannelPushSpriceProgress;
            global.chPushSpriceCancelSilent = chPushSpriceCancelSilent;
            global.chPushSpriceClientBusy = chPushClientBusy;
            global.chPushSpricePushLeftoverBlues = chPushSpricePushLeftoverBlues;
            global.chPushSpriceScheduleLeftover = chPushSpriceScheduleLeftover;
            global._chPushSpriceChannel = CH_PUSH_SPRICE_CHANNEL;

            if (CH_PUSH_SPRICE_LIVE) {
                $.ajax({
                    url: CH_PUSH_SPRICE_URL + '/status',
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    timeout: 15000,
                }).done(function(resp) {
                    window._chPromoEbayLeftoverStatus = resp || null;
                    if (resp && resp.active) startChannelPushSpricePoll();
                }).fail(function() {
                    window._chPromoEbayLeftoverStatus = null;
                });
            } else {
                window._chPromoEbayLeftoverStatus = null;
            }
        })(window);
