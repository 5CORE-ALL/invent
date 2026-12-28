{{-- CJ Dropshipping: export the ticked SKUs as CJ's own "Create Product" template (same headers, same rules). --}}
<style>
    #cjx { display: none; position: fixed; inset: 0; z-index: 2000; background: rgba(15, 23, 42, .55); }
    #cjx.open { display: flex; align-items: center; justify-content: center; }
    #cjx .cjx-panel { background: #fff; width: 96vw; height: 92vh; border-radius: 8px; display: flex; flex-direction: column; box-shadow: 0 10px 40px rgba(0,0,0,.35); }
    #cjx .cjx-head { padding: 10px 16px; border-bottom: 1px solid #e5e7eb; display: flex; align-items: center; gap: 12px; }
    #cjx .cjx-head h5 { margin: 0; font-size: 16px; }
    #cjx .cjx-head .cjx-sub { color: #6b7280; font-size: 12px; flex: 1; }
    #cjx .cjx-defaults { padding: 8px 16px; border-bottom: 1px solid #e5e7eb; background: #f8fafc; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px 10px; }
    #cjx .cjx-defaults label { font-size: 11px; font-weight: 600; color: #475569; margin: 0; display: block; }
    #cjx .cjx-defaults input { width: 100%; font-size: 12px; padding: 2px 6px; height: 26px; }
    #cjx .cjx-body { flex: 1; overflow: auto; padding: 0 16px 8px; }
    #cjx table { border-collapse: separate; border-spacing: 0; font-size: 12px; width: max-content; min-width: 100%; }
    #cjx th { position: sticky; top: 0; background: #1e293b; color: #fff; padding: 5px 6px; font-weight: 600; white-space: nowrap; z-index: 2; }
    #cjx td { padding: 3px 4px; border-bottom: 1px solid #eef0f3; vertical-align: top; }
    #cjx td input { font-size: 12px; padding: 2px 5px; height: 26px; border: 1px solid #cbd5e1; border-radius: 4px; }
    #cjx td input.bad { border-color: #dc2626; background: #fef2f2; }
    #cjx tr.cjx-bad td:first-child { box-shadow: inset 3px 0 0 #dc2626; }
    #cjx tr.cjx-ok td:first-child { box-shadow: inset 3px 0 0 #16a34a; }
    #cjx .cjx-sku { font-weight: 600; white-space: nowrap; }
    #cjx .cjx-problems { color: #b91c1c; font-size: 11px; max-width: 260px; white-space: normal; }
    #cjx .cjx-warn { color: #b45309; font-size: 11px; }
    #cjx .cjx-foot { padding: 10px 16px; border-top: 1px solid #e5e7eb; display: flex; align-items: center; gap: 8px; }
    #cjx .cjx-msg { flex: 1; font-size: 12px; color: #475569; }
    #cjx .cjx-msg.err { color: #b91c1c; }
</style>

<div id="cjx" role="dialog" aria-modal="true">
    <datalist id="cjx-dl-category"></datalist><datalist id="cjx-dl-package"></datalist><datalist id="cjx-dl-logistics_attribute"></datalist><datalist id="cjx-dl-warehouse"></datalist><datalist id="cjx-dl-material"></datalist>
    <div class="cjx-panel">
        <div class="cjx-head">
            <h5>Export CJ Dropshipping template</h5>
            <span class="cjx-sub">Same file as CJ's "Create Product" template: headers, rules and column order are kept. Title, description, photos, price, stock, weight and size come from the masters; type the rest once and it is remembered per SKU.</span>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="cjx-close">Close</button>
        </div>
        <div class="cjx-defaults">
            <div><label>Category (fills empty rows)</label><input type="text" class="form-control" data-default="category" list="cjx-dl-category" placeholder="e.g. Home, Garden &amp; Furniture - Musical Instruments - Guitars"></div>
            <div><label>HS Code (fills empty rows)</label><input type="text" class="form-control" data-default="hs_code"></div>
            <div><label>Material (fills empty rows)</label><input type="text" class="form-control" data-default="material" placeholder="Metal | Plastic"></div>
            <div style="grid-column: span 2;"><label>New SPU/SKU suffix (only for products that already exist on CJ)</label><input type="text" class="form-control" id="cjx-suffix" placeholder="e.g. -N  =>  SKU becomes SKU-N, so CJ creates a new product and imports the pictures"></div>
            <div><label>Auto List (Enable / Disable)</label><input type="text" class="form-control" data-default="auto_list"></div>
            <div style="grid-column: span 2;"><label>Shipping Template (all SKUs)</label><input type="text" class="form-control" data-default="shipping_template"></div>
            <div><label>Package</label><input type="text" class="form-control" data-default="package" list="cjx-dl-package"></div>
            <div><label>Logistics attribute</label><input type="text" class="form-control" data-default="logistics_attribute" list="cjx-dl-logistics_attribute"></div>
            <div><label>Shipping Warehouse 1</label><input type="text" class="form-control" data-default="warehouse" list="cjx-dl-warehouse"></div>
            <div style="align-self:end;"><button type="button" class="btn btn-sm btn-outline-primary" id="cjx-apply">Apply to empty rows</button></div>
        </div>
        <div class="cjx-body">
            <table>
                <thead>
                <tr>
                    <th>SKU</th><th>Product Name</th><th>Category</th><th>HS Code</th><th>Declared Name</th><th>Declared (CN)</th>
                    <th>Material</th><th>Sales Attr</th><th>Value</th><th>Price $</th><th>Self-pickup $</th><th>Decl. $</th>
                    <th>Stock</th><th>Wt g</th><th>L mm</th><th>W mm</th><th>H mm</th><th>Photos</th>
                </tr>
                </thead>
                <tbody id="cjx-rows"></tbody>
            </table>
        </div>
        <div class="cjx-foot">
            <div class="cjx-msg" id="cjx-msg"></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="cjx-ai" title="Suggests English / Chinese declared name, HS code and material for the empty cells. Please check the HS code.">AI fill empty names / HS</button>
            <button type="button" class="btn btn-sm btn-outline-primary" id="cjx-check">Re-check</button>
            <button type="button" class="btn btn-sm btn-outline-success" id="cjx-valid" title="Leaves out the SKUs that still break a rule">Export valid rows only</button>
            <button type="button" class="btn btn-sm btn-success" id="cjx-download">Download CJ template (.xlsx)</button>
        </div>
    </div>
</div>

<script>
(function () {
    const csrf = '{{ csrf_token() }}';
    const url = {
        prepare: @json(url('listing_cjdropshipping/cj-export/prepare')),
        check: @json(url('listing_cjdropshipping/cj-export/check')),
        suggest: @json(url('listing_cjdropshipping/cj-export/suggest')),
        download: @json(url('listing_cjdropshipping/cj-export/download')),
    };
    const $ = function (id) { return document.getElementById(id); };
    const root = $('cjx');
    let rows = [];
    let busy = false;

    // [field, width px, read-only]
    const cols = [
        ['title', 220], ['category', 230], ['hs_code', 90], ['declared_en', 150], ['declared_cn', 110],
        ['material', 110], ['attr_name', 70], ['attr_value', 90], ['price', 64], ['self_pickup', 70], ['declaration_price', 56],
        ['inventory', 56], ['weight_g', 56], ['length_mm', 54], ['width_mm', 54], ['height_mm', 54],
    ];
    const FIELD_HINT = {
        title: 'Product name', category: 'Category', hs_code: 'HS code', declared_en: 'Declared name', declared_cn: 'Declared name (Chinese)',
        material: 'Material', attr_name: 'Sales attribute', attr_value: 'Attribute value', price: 'Commodity price', self_pickup: 'Self-pickup',
        declaration_price: 'Declaration', inventory: 'Inventory', weight_g: 'Weight', length_mm: 'Length', width_mm: 'Width', height_mm: 'Height',
    };

    function message(text, isError) {
        const el = $('cjx-msg');
        el.textContent = text || '';
        el.classList.toggle('err', !!isError);
    }

    function setBusy(on) {
        busy = on;
        ['cjx-ai', 'cjx-check', 'cjx-valid', 'cjx-download', 'cjx-apply'].forEach(function (id) { $(id).disabled = on; });
    }

    function defaults() {
        const out = {};
        Array.prototype.forEach.call(root.querySelectorAll('[data-default]'), function (i) { out[i.getAttribute('data-default')] = i.value.trim(); });
        return out;
    }

    // CJ's own lists from the template (Category List, Logistics Info, Shipping Warehouse): choices for the boxes.
    function fillOptions(o) {
        if (!o) return;
        const put = function (id, values) {
            const dl = $('cjx-dl-' + id);
            if (!dl) return;
            dl.innerHTML = '';
            (values || []).forEach(function (v) { const op = document.createElement('option'); op.value = v; dl.appendChild(op); });
        };
        put('category', o.categories);
        put('package', o.packaging);
        put('logistics_attribute', o.logistics_attributes);
        put('warehouse', o.warehouses);
        put('material', o.materials);
        const mat = root.querySelector('[data-default="material"]');
        if (mat && o.materials) mat.placeholder = o.materials.join(' | ');
    }
    function fillDefaults(d) {
        Array.prototype.forEach.call(root.querySelectorAll('[data-default]'), function (i) {
            const k = i.getAttribute('data-default');
            if (d && d[k] !== undefined) i.value = d[k];
        });
    }

    function payloadRows() {
        return rows.map(function (r) {
            const o = { sku: r.sku };
            cols.forEach(function (c) { o[c[0]] = r[c[0]] === undefined || r[c[0]] === null ? '' : r[c[0]]; });
            return o;
        });
    }

    function badFields(r) {
        // Which boxes to colour red, from the problem texts.
        const bad = {};
        const map = [
            [/category/i, 'category'], [/product name/i, 'title'], [/hs code/i, 'hs_code'], [/\(chinese\)/i, 'declared_cn'],
            [/\(english\)/i, 'declared_en'], [/material/i, 'material'], [/sales attribute/i, 'attr_name'], [/attribute value/i, 'attr_value'],
            [/commodity price/i, 'price'], [/self-pickup/i, 'self_pickup'], [/declaration price/i, 'declaration_price'],
            [/inventory/i, 'inventory'], [/weight/i, 'weight_g'], [/length/i, 'length_mm'], [/width/i, 'width_mm'], [/height/i, 'height_mm'],
        ];
        (r.problems || []).forEach(function (p) { map.forEach(function (m) { if (m[0].test(p)) bad[m[1]] = true; }); });
        return bad;
    }

    function render() {
        const body = $('cjx-rows');
        const holder = root.querySelector('.cjx-body');
        const top = holder.scrollTop, left = holder.scrollLeft;
        body.innerHTML = '';
        let okCount = 0;
        rows.forEach(function (r, idx) {
            const tr = document.createElement('tr');
            const ok = !(r.problems && r.problems.length);
            if (ok) okCount++;
            tr.className = ok ? 'cjx-ok' : 'cjx-bad';
            const bad = badFields(r);

            const first = document.createElement('td');
            const sku = document.createElement('div');
            sku.className = 'cjx-sku';
            sku.textContent = r.sku;
            first.appendChild(sku);
            if (!ok) {
                const pr = document.createElement('div');
                pr.className = 'cjx-problems';
                pr.textContent = r.problems.join('; ');
                first.appendChild(pr);
            }
            if (r.listed_on_cj) {
                const w = document.createElement('div');
                w.className = 'cjx-warn';
                w.textContent = 'Already marked Listed - CJ rejects a repeated SPU (fill the new SPU/SKU suffix above to create it again)';
                first.appendChild(w);
            }
            tr.appendChild(first);

            cols.forEach(function (c) {
                const td = document.createElement('td');
                const input = document.createElement('input');
                input.type = 'text';
                input.style.width = c[1] + 'px';
                input.value = r[c[0]] === undefined || r[c[0]] === null ? '' : r[c[0]];
                input.title = FIELD_HINT[c[0]] || c[0];
                if (c[0] === 'category') input.setAttribute('list', 'cjx-dl-category');
                if (bad[c[0]]) input.classList.add('bad');
                input.addEventListener('input', function () { rows[idx][c[0]] = input.value; });
                td.appendChild(input);
                tr.appendChild(td);
            });
            const photos = document.createElement('td');
            photos.textContent = String(r.image_count || 0);
            photos.title = r.first_image || 'No usable photo';
            if (!r.image_count) photos.style.color = '#dc2626';
            tr.appendChild(photos);
            body.appendChild(tr);
        });
        holder.scrollTop = top;
        holder.scrollLeft = left;
        message(okCount + ' of ' + rows.length + ' SKU(s) follow every rule of the template.' + (okCount < rows.length ? ' Red rows need a fix (or leave them out with "Export valid rows only").' : ''), false);
    }

    function post(endpoint, data) {
        return fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body: JSON.stringify(data),
        });
    }

    function failText(res, json) {
        if (json && json.message) return json.message;
        if (json && json.errors) return Object.values(json.errors).join(' ');
        return 'Request failed (' + res.status + ').';
    }

    function open() {
        const skus = typeof window.sheetSelectedSkus === 'function' ? window.sheetSelectedSkus() : [];
        if (!skus.length) { alert('Tick the SKUs to export first (first column).'); return; }
        root.classList.add('open');
        rows = [];
        $('cjx-rows').innerHTML = '';
        message('Loading ' + skus.length + ' SKU(s) from the masters...', false);
        setBusy(true);
        post(url.prepare, { skus: skus })
            .then(function (res) { return res.json().then(function (j) { return { res: res, j: j }; }); })
            .then(function (x) {
                if (!x.res.ok || !x.j.success) { message(failText(x.res, x.j), true); return; }
                rows = x.j.rows;
                fillDefaults(x.j.defaults);
                fillOptions(x.j.options);
                render();
            })
            .catch(function () { message('Could not load the SKUs.', true); })
            .then(function () { setBusy(false); });
    }

    function applyDefaults() {
        const d = defaults();
        rows.forEach(function (r) {
            ['category', 'hs_code', 'material'].forEach(function (k) {
                if (d[k] && !String(r[k] || '').trim()) r[k] = d[k];
            });
        });
        recheck();
    }

    function recheck() {
        if (busy || !rows.length) return Promise.resolve();
        setBusy(true);
        return post(url.check, { rows: payloadRows(), defaults: defaults() })
            .then(function (res) { return res.json().then(function (j) { return { res: res, j: j }; }); })
            .then(function (x) {
                if (!x.res.ok || !x.j.success) { message(failText(x.res, x.j), true); return; }
                rows = x.j.rows;
                render();
            })
            .catch(function () { message('Could not re-check.', true); })
            .then(function () { setBusy(false); });
    }

    function suggest() {
        if (busy || !rows.length) return;
        const need = rows.filter(function (r) { return !r.declared_en || !r.declared_cn || !r.hs_code || !r.material; });
        if (!need.length) { message('Nothing to fill: every SKU already has names, HS code and material.', false); return; }
        setBusy(true);
        message('Asking AI for ' + need.length + ' SKU(s)... this can take a minute.', false);
        post(url.suggest, { rows: payloadRows().filter(function (p) { return need.some(function (n) { return n.sku === p.sku; }); }), defaults: defaults() })
            .then(function (res) { return res.json().then(function (j) { return { res: res, j: j }; }); })
            .then(function (x) {
                if (!x.res.ok || !x.j.success) { message(failText(x.res, x.j), true); return null; }
                rows.forEach(function (r) {
                    const s = x.j.items[r.sku];
                    if (!s) return;
                    ['declared_en', 'declared_cn', 'hs_code', 'material'].forEach(function (k) {
                        if (!String(r[k] || '').trim() && s[k]) r[k] = s[k];
                    });
                });
                return true;
            })
            .catch(function () { message('AI request failed.', true); return null; })
            .then(function (ok) {
                setBusy(false);
                if (ok) { return recheck().then(function () { message('AI filled the empty cells. Please check the HS codes (hsbianma.com) before uploading to CJ.', false); }); }
            });
    }

    function download(skipInvalid) {
        if (busy || !rows.length) return;
        setBusy(true);
        message('Building the file...', false);
        post(url.download, { rows: payloadRows(), defaults: defaults(), skip_invalid: skipInvalid ? 1 : 0, spu_suffix: ($('cjx-suffix').value || '').trim() })
            .then(function (res) {
                const type = res.headers.get('Content-Type') || '';
                if (res.ok && type.indexOf('json') === -1) {
                    const exported = res.headers.get('X-Exported-Rows');
                    const skipped = res.headers.get('X-Skipped-Rows');
                    return res.blob().then(function (blob) {
                        const a = document.createElement('a');
                        a.href = URL.createObjectURL(blob);
                        a.download = 'cj-create-product-' + new Date().toISOString().slice(0, 19).replace(/[-:T]/g, '') + '.xlsx';
                        document.body.appendChild(a);
                        a.click();
                        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
                        message('Downloaded ' + exported + ' SKU(s)' + (Number(skipped) ? ' (' + skipped + ' left out because they break a rule)' : '') + '. Upload this file on the CJ seller portal.', false);
                    });
                }
                return res.json().then(function (j) {
                    if (j && j.rows) { rows = j.rows; render(); }
                    message(failText(res, j), true);
                });
            })
            .catch(function () { message('Could not build the file.', true); })
            .then(function () { setBusy(false); });
    }

    document.addEventListener('click', function (e) {
        if (e.target && e.target.id === 'cj-export-btn') open();
    });
    $('cjx-close').addEventListener('click', function () { root.classList.remove('open'); });
    $('cjx-apply').addEventListener('click', applyDefaults);
    $('cjx-check').addEventListener('click', recheck);
    $('cjx-ai').addEventListener('click', suggest);
    $('cjx-valid').addEventListener('click', function () { download(true); });
    $('cjx-download').addEventListener('click', function () { download(false); });
})();
</script>
