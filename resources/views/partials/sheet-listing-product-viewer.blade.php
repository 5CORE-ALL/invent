{{--
    Read-only, readable view of a SKU's Listing Manager data (same source as /listing-manager).
    window.openSheetProductViewer(sku) opens it. Every field, every tab has a Copy button.
--}}
<style>
    #spv-overlay { position: fixed; inset: 0; z-index: 2100; background: rgba(15, 23, 42, .55); display: none; align-items: center; justify-content: center; }
    #spv-overlay.is-open { display: flex; }
    #spv-box { background: #fff; width: min(1100px, 96vw); height: 92vh; border-radius: 10px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 20px 50px rgba(0, 0, 0, .35); }
    #spv-head { flex: 0 0 auto; display: flex; align-items: center; gap: 10px; padding: 10px 16px; border-bottom: 1px solid #e5e7eb; }
    #spv-head h5 { margin: 0; font-size: 16px; flex: 1 1 auto; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #spv-close { border: 0; background: transparent; font-size: 26px; line-height: 1; cursor: pointer; color: #6b7280; }
    #spv-tabs { flex: 0 0 auto; min-height: 42px; display: flex; gap: 0; border-bottom: 1px solid #e5e7eb; padding: 0 10px; overflow-x: auto; }
    .spv-tab { border: 0; background: transparent; padding: 10px 14px; font-size: 13px; font-weight: 600; color: #6b7280; border-bottom: 2px solid transparent; white-space: nowrap; cursor: pointer; }
    .spv-tab.active { color: #0a58ca; border-bottom-color: #0a58ca; }
    #spv-body { flex: 1 1 0; min-height: 0; overflow: auto; padding: 14px 18px; }
    .spv-pane { display: none; }
    .spv-pane.active { display: block; }
    .spv-pane-bar { display: flex; justify-content: flex-end; margin-bottom: 8px; }
    .spv-row { display: grid; grid-template-columns: 190px 1fr auto; gap: 10px; align-items: start; padding: 8px 0; border-bottom: 1px solid #f1f3f5; }
    .spv-row .k { font-size: 12px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .02em; padding-top: 2px; }
    .spv-row .v { font-size: 14px; white-space: pre-wrap; word-break: break-word; line-height: 1.45; }
    .spv-row .v.is-empty { color: #adb5bd; }
    .spv-count { font-size: 11px; color: #6b7280; margin-left: 6px; }
    .spv-copy { border: 1px solid #ced4da; background: #fff; color: #374151; border-radius: 6px; font-size: 12px; padding: 3px 10px; cursor: pointer; white-space: nowrap; }
    .spv-copy:hover { background: #f1f5f9; }
    .spv-copy.done { background: #198754; border-color: #198754; color: #fff; }
    .spv-copy-tab { border-color: #0a58ca; color: #0a58ca; font-weight: 600; }
    .spv-images { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 12px; }
    .spv-img-card { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px; display: flex; flex-direction: column; gap: 6px; }
    .spv-img-card img { width: 100%; height: 160px; object-fit: contain; background: #f8f9fa; border-radius: 6px; }
    .spv-img-card .u { font-size: 11px; color: #6b7280; word-break: break-all; max-height: 3.6em; overflow: hidden; }
    .spv-empty { color: #6c757d; padding: 20px 0; }
    .spv-html { border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px; max-height: 320px; overflow: auto; font-size: 13px; position: relative; isolation: isolate; }
    .spv-html img { max-width: 100%; height: auto; }
    .spv-html * { max-width: 100%; }
    #spv-toast { position: fixed; bottom: 22px; left: 50%; transform: translateX(-50%); background: #198754; color: #fff; padding: 6px 16px; border-radius: 20px; font-size: 13px; z-index: 2200; display: none; }
</style>

<div id="spv-overlay" role="dialog" aria-modal="true">
    <div id="spv-box">
        <div id="spv-head">
            <h5 id="spv-title">Listing</h5>
            <button type="button" id="spv-close" aria-label="Close">&times;</button>
        </div>
        <div id="spv-tabs"></div>
        <div id="spv-body"></div>
    </div>
</div>
<div id="spv-toast">Copied</div>

<script>
(function () {
    var DATA_URL = @json(url('/listing-manager/product'));
    var TABS = [
        ['info', 'Product Info'], ['title', 'Title'], ['bullets', 'Bullet'], ['description', 'Description'],
        ['images', 'Images'], ['variations', 'Variations'], ['metafields', 'MetaFields'], ['listings', 'Listings']
    ];
    var copyStore = [];
    var tabText = {};
    var loadToken = 0;

    function $(id) { return document.getElementById(id); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function htmlToText(html) {
        var s = String(html || '');
        if (!s.trim()) return '';
        s = s.replace(/<\s*br\s*\/?>/gi, '\n').replace(/<\/(p|div|h[1-6]|li|tr)>/gi, '\n').replace(/<li[^>]*>/gi, '- ');
        var d = document.createElement('div');
        d.innerHTML = s;
        return (d.textContent || '').replace(/\n{3,}/g, '\n\n').trim();
    }
    // Preview only: drop scripts, styles, frames and inline handlers so the markup cannot touch the popup.
    function safeHtml(html) {
        return String(html || '')
            .replace(/<\s*(script|style|iframe|object|embed|link|meta)[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/gi, '')
            .replace(/<\s*(script|style|iframe|object|embed|link|meta)[^>]*\/?>/gi, '')
            .replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '');
    }
    function money(v) {
        if (v == null || v === '') return '';
        var n = Number(v);
        return isFinite(n) ? '$' + n.toFixed(2) : String(v);
    }
    function copyText(text, btn) {
        function done() {
            if (btn) {
                var old = btn.textContent;
                btn.classList.add('done');
                btn.textContent = 'Copied';
                setTimeout(function () { btn.classList.remove('done'); btn.textContent = old; }, 1200);
            }
            var t = $('spv-toast');
            t.style.display = 'block';
            clearTimeout(copyText._t);
            copyText._t = setTimeout(function () { t.style.display = 'none'; }, 1200);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, function () { fallback(); });
        } else {
            fallback();
        }
        function fallback() {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;opacity:0;';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
            done();
        }
    }

    // One labelled row with its own Copy button; also collected into the tab's "copy all" text.
    function row(tab, label, value, extra) {
        var text = String(value == null ? '' : value);
        var empty = text.trim() === '';
        var html = '<div class="spv-row"><div class="k">' + esc(label) + '</div>'
            + '<div class="v' + (empty ? ' is-empty' : '') + '">' + (empty ? '—' : esc(text))
            + (extra ? '<span class="spv-count">' + esc(extra) + '</span>' : '') + '</div>';
        if (empty) {
            html += '<span></span></div>';
        } else {
            copyStore.push(text);
            html += '<button type="button" class="spv-copy" data-i="' + (copyStore.length - 1) + '">Copy</button></div>';
            tabText[tab].push(label + ': ' + text);
        }
        return html;
    }
    function tabBar(tab) {
        return '<div class="spv-pane-bar"><button type="button" class="spv-copy spv-copy-tab" data-tab="' + tab + '">Copy whole tab</button></div>';
    }

    function build(p) {
        copyStore = [];
        tabText = {};
        TABS.forEach(function (t) { tabText[t[0]] = []; });
        var mc = p.master_content || {};
        var panes = {};

        // Product Info
        var info = [
            ['Product Name', p.title], ['Status', p.status || 'ACTIVE'], ['SKU', p.sku], ['UPC', p.upc],
            ['Manufacturer Part Number', p.mpn], ['ASIN', p.asin], ['Vendor / Brand', p.vendor], ['Manufacturer', p.manufacturer],
            ['Parent', p.parent], ['Product Type', p.product_type], ['Tags', p.tags], ['Collection', p.collections],
            ['Price', money(p.price)], ['Sale Price', money(p.sale_price)], ['MSRP', money(p.msrp)],
            ['Shopify INV', p.quantity != null ? String(p.quantity) : ''], ['Condition', p.condition],
            ['Package Weight', p.package_weight], ['Package Dimensions', p.package_dimensions],
            ['Store product URL', p.store_url], ['SEO Description', p.seo_description], ['Meta Title', p.meta_title],
            ['Short Description', p.short_description], ['Last Modified', p.updated_at]
        ];
        panes.info = info.map(function (r) { return row('info', r[0], r[1]); }).join('');

        // Title
        var titles = Array.isArray(mc.titles) ? mc.titles.slice() : [];
        var vt = String(mc.variation_title || '').trim();
        if (vt) titles.push({ label: 'Variation Master', value: vt });
        var titleHtml = '';
        var anyTitle = false;
        titles.forEach(function (t) {
            var v = String(t.value || '').trim();
            if (v) anyTitle = true;
            titleHtml += row('title', t.label || t.key || 'Title', v, v ? v.length + ' chars' : '');
        });
        if (!anyTitle && p.title) titleHtml += row('title', 'Title', p.title, String(p.title).length + ' chars');
        panes.title = titleHtml || '<div class="spv-empty">No titles.</div>';

        // Bullets
        var bullets = Array.isArray(mc.bullets) ? mc.bullets : [];
        var bhtml = '';
        for (var i = 0; i < 5; i++) {
            var b = String(bullets[i] || '').replace(/^\s*\d+\s*[\.\)\-:]\s*/, '').trim();
            bhtml += row('bullets', 'Bullet ' + (i + 1), b, b ? b.length + ' chars' : '');
        }
        panes.bullets = bhtml;

        // Description
        var descText = String(mc.description_text != null ? mc.description_text : (mc.description || '')).trim();
        if (!descText) descText = htmlToText(p.description);
        var descHtml = String(p.description || '').trim();
        var aplus = String(mc.description_aplus || '').trim();
        var dhtml = row('description', 'Description (text)', descText, descText ? descText.length + ' chars' : '');
        dhtml += row('description', 'Description (HTML)', descHtml);
        dhtml += row('description', 'A+ Content (text)', htmlToText(aplus));
        if (descHtml) {
            dhtml += '<div class="k" style="margin:10px 0 4px;font-size:12px;font-weight:700;color:#6b7280">PREVIEW</div><div class="spv-html">' + safeHtml(descHtml) + '</div>';
        }
        panes.description = dhtml;

        // Images
        var imgs = (p.images || p.amazon_images || []).slice();
        if (p.hero_image && imgs.indexOf(p.hero_image) === -1) imgs.unshift(p.hero_image);
        imgs = imgs.filter(function (u, idx) { return u && imgs.indexOf(u) === idx; });
        if (imgs.length) {
            var ihtml = '<div class="spv-images">';
            imgs.forEach(function (u, idx) {
                copyStore.push(u);
                tabText.images.push('Image ' + (idx + 1) + ': ' + u);
                ihtml += '<div class="spv-img-card"><img src="' + esc(u) + '" alt="" loading="lazy">'
                    + '<div class="u">' + esc(u) + '</div>'
                    + '<div style="display:flex;gap:6px"><button type="button" class="spv-copy" style="flex:1" data-i="' + (copyStore.length - 1) + '">Copy URL' + (idx === 0 ? ' (hero)' : '') + '</button>'
                    + '<button type="button" class="spv-copy" style="flex:1" data-img="' + (copyStore.length - 1) + '">Copy Image</button></div></div>';
            });
            panes.images = ihtml + '</div>';
        } else {
            panes.images = '<div class="spv-empty">No images.</div>';
        }

        // Variations
        var vars = p.variations || [];
        panes.variations = vars.length ? vars.map(function (v) {
            var parts = [v.sku, v.variation_label, v.title, v.asin, v.quantity, money(v.price)].map(function (x) { return x == null ? '' : String(x); });
            var line = parts.join('\t');
            copyStore.push(line);
            tabText.variations.push(parts.filter(Boolean).join(' | '));
            return '<div class="spv-row"><div class="k">' + esc(v.sku || '') + '</div><div class="v">'
                + esc([v.variation_label, v.title].filter(Boolean).join(' — ')) + '\nASIN: ' + esc(v.asin || '—') + '  ·  Qty: '
                + esc(v.quantity != null ? v.quantity : '—') + '  ·  Price: ' + esc(money(v.price) || '—') + '</div>'
                + '<button type="button" class="spv-copy" data-i="' + (copyStore.length - 1) + '">Copy</button></div>';
        }).join('') : '<div class="spv-empty">No variations.</div>';

        // Metafields
        var meta = p.metafields || [];
        panes.metafields = meta.length ? meta.map(function (m) { return row('metafields', m.name || '', m.value); }).join('') : '<div class="spv-empty">No metafields.</div>';

        // Listings
        var listed = p.listed_on || [];
        panes.listings = listed.length ? listed.map(function (r) {
            var text = [r.product_name || p.title || '', 'Qty: ' + (r.qty != null ? r.qty : '—'), 'Price: ' + (money(r.price) || '—'), 'Status: ' + (r.status || 'ACTIVE')].join('\n');
            return row('listings', r.channel || 'Channel', text);
        }).join('') : '<div class="spv-empty">Not listed on any channel yet.</div>';

        $('spv-tabs').innerHTML = TABS.map(function (t, idx) {
            return '<button type="button" class="spv-tab' + (idx === 0 ? ' active' : '') + '" data-pane="' + t[0] + '">' + t[1] + '</button>';
        }).join('');
        $('spv-body').innerHTML = TABS.map(function (t, idx) {
            return '<div class="spv-pane' + (idx === 0 ? ' active' : '') + '" data-pane="' + t[0] + '">' + tabBar(t[0]) + panes[t[0]] + '</div>';
        }).join('');
    }

    function setPane(name) {
        Array.prototype.forEach.call(document.querySelectorAll('#spv-tabs .spv-tab'), function (b) { b.classList.toggle('active', b.getAttribute('data-pane') === name); });
        Array.prototype.forEach.call(document.querySelectorAll('#spv-body .spv-pane'), function (d) { d.classList.toggle('active', d.getAttribute('data-pane') === name); });
    }

    // Puts the picture itself on the clipboard (as PNG) so it can be pasted into chats, docs or listing forms.
    function copyImage(url, btn) {
        var old = btn.textContent;
        function flash(text, ok) {
            btn.textContent = text;
            btn.classList.toggle('done', !!ok);
            setTimeout(function () { btn.textContent = old; btn.classList.remove('done'); }, ok ? 1200 : 2200);
        }
        if (!navigator.clipboard || !window.ClipboardItem || !window.isSecureContext) {
            flash('Not supported', false);
            return;
        }
        btn.disabled = true;
        btn.textContent = 'Copying…';
        var pngBlob = fetch(url, { mode: 'cors', credentials: 'omit' })
            .then(function (r) { if (!r.ok) throw new Error('http'); return r.blob(); })
            .then(function (blob) { return createImageBitmap(blob); })
            .then(function (bmp) {
                var c = document.createElement('canvas');
                c.width = bmp.width;
                c.height = bmp.height;
                c.getContext('2d').drawImage(bmp, 0, 0);
                return new Promise(function (resolve, reject) {
                    c.toBlob(function (b) { b ? resolve(b) : reject(new Error('png')); }, 'image/png');
                });
            });
        navigator.clipboard.write([new ClipboardItem({ 'image/png': pngBlob })])
            .then(function () { btn.disabled = false; flash('Copied', true); })
            .catch(function () { btn.disabled = false; flash('Failed', false); });
    }

    function close() { $('spv-overlay').classList.remove('is-open'); }

    window.openSheetProductViewer = function (sku) {
        sku = String(sku || '').trim();
        if (!sku) return;
        var token = ++loadToken;
        $('spv-title').textContent = sku;
        $('spv-tabs').innerHTML = '';
        $('spv-body').innerHTML = '<div class="spv-empty">Loading listing data…</div>';
        $('spv-overlay').classList.add('is-open');
        fetch(DATA_URL + '?sku=' + encodeURIComponent(sku), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
            .then(function (res) {
                if (token !== loadToken) return;
                if (!res.ok || !res.data || !res.data.success || !res.data.product) {
                    $('spv-body').innerHTML = '<div class="spv-empty">' + esc((res.data && res.data.message) || 'Could not load the listing data.') + '</div>';
                    return;
                }
                var p = res.data.product;
                $('spv-title').textContent = (p.sku || sku) + (p.title ? ' — ' + p.title : '');
                build(p);
            })
            .catch(function () {
                if (token !== loadToken) return;
                $('spv-body').innerHTML = '<div class="spv-empty">Could not load the listing data.</div>';
            });
    };

    document.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;
        if (t.closest('#spv-close') || t === $('spv-overlay')) { close(); return; }
        var tab = t.closest('.spv-tab');
        if (tab) { setPane(tab.getAttribute('data-pane')); return; }
        var copy = t.closest('.spv-copy');
        if (!copy) return;
        if (copy.hasAttribute('data-img')) {
            copyImage(copyStore[Number(copy.getAttribute('data-img'))] || '', copy);
            return;
        }
        if (copy.hasAttribute('data-tab')) {
            var lines = tabText[copy.getAttribute('data-tab')] || [];
            copyText(lines.join('\n'), copy);
        } else {
            copyText(copyStore[Number(copy.getAttribute('data-i'))] || '', copy);
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && $('spv-overlay').classList.contains('is-open')) close();
    });
})();
</script>
