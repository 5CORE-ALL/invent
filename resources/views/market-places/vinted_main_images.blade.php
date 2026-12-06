@extends('layouts.vertical', ['title' => 'Vinted Main Image', 'sidenav' => 'condensed'])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link href="https://unpkg.com/tabulator-tables@6.3.1/dist/css/tabulator.min.css" rel="stylesheet">
    <style>
        .tabulator { border: 1px solid #dee2e6; border-radius: 8px; font-size: 12px; }
        .tabulator .tabulator-header { background: #f8f9fa; border-bottom: 1px solid #dee2e6; }
        .vmi-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
        .vmi-toolbar input[type=search] { width: 240px; }
        .vmi-thumb { width: 54px; height: 54px; object-fit: contain; background: #f1f3f5; border: 1px solid #dee2e6; border-radius: 6px; cursor: zoom-in; }
        .vmi-ref { opacity: .75; }
        .vmi-none { display: inline-flex; width: 54px; height: 54px; align-items: center; justify-content: center; border: 1px dashed #adb5bd; border-radius: 6px; color: #adb5bd; font-size: 10px; }
        .tabulator-row .tabulator-cell { vertical-align: middle; }
        .vmi-act { display: flex; gap: 4px; align-items: center; height: 100%; }
        .vmi-job { margin-bottom: 10px; padding: 8px 12px; border-radius: 8px; background: #f8f9fa; border: 1px solid #dee2e6; font-size: 12px; white-space: pre-line; }
        .vmi-job[hidden] { display: none; }
        .vmi-job .vmi-bar { height: 6px; background: #e9ecef; border-radius: 3px; margin-top: 6px; overflow: hidden; }
        .vmi-job .vmi-bar span { display: block; height: 100%; width: 0; background: #198754; transition: width .2s; }
        #vmiPreview { position: fixed; inset: 0; background: rgba(0,0,0,.75); z-index: 2000; display: flex; align-items: center; justify-content: center; flex-direction: column; gap: 10px; cursor: zoom-out; }
        #vmiPreview[hidden] { display: none; }
        #vmiPreview img { max-width: 90vw; max-height: 85vh; background: #fff; border-radius: 8px; }
        #vmiPreview span { color: #fff; font-size: 13px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Vinted Main Image',
        'sub_title'  => 'The main product image of every SKU for Vinted. Upload one image per SKU (or many at once, named SKU.jpg), and download them to list on Vinted.',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 mb-2" id="vmiBadges">
                        <span class="badge bg-dark fs-6 p-2" id="vmiBadgeAll" title="SKUs in the table">SKUs: 0</span>
                        <span class="badge bg-success fs-6 p-2" id="vmiBadgeHave" style="cursor:pointer" title="Click: only SKUs that have a Vinted main image">With image: 0</span>
                        <span class="badge bg-danger fs-6 p-2" id="vmiBadgeMissing" style="cursor:pointer" title="Click: only SKUs without a Vinted main image">Missing: 0</span>
                    </div>

                    <div class="vmi-toolbar">
                        <input type="search" id="vmiSearch" class="form-control form-control-sm" placeholder="Search SKU or parent…" autocomplete="off">
                        <select id="vmiFilter" class="form-select form-select-sm" style="width:auto">
                            <option value="all">All</option>
                            <option value="have">With image</option>
                            <option value="missing">Missing image</option>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="vmiRefresh" title="Reload the table"><i class="fas fa-sync-alt"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="vmiImport" title="Import SKUs: bring every Product Master SKU into the table (this also happens each time the page opens)"><i class="fas fa-download"></i> Import all SKUs</button>
                        <button type="button" class="btn btn-sm btn-primary" id="vmiBulk" title="Bulk upload: pick many images at once. Each file is matched to the SKU that is its file name (SKU.jpg). An image already there is replaced."><i class="fas fa-upload"></i> Bulk upload</button>
                        <input type="file" id="vmiBulkFile" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple hidden>
                        <button type="button" class="btn btn-sm btn-success" id="vmiZip" title="Download the images of the ticked rows in one ZIP (every image when no row is ticked). Each file is named after its SKU."><i class="fas fa-file-archive"></i> Download ZIP</button>
                    </div>

                    <div class="vmi-job" id="vmiJob" hidden><div id="vmiJobText"></div><div class="vmi-bar"><span id="vmiJobBar"></span></div></div>

                    <div id="vmi-table"></div>
                </div>
            </div>
        </div>
    </div>

    <input type="file" id="vmiRowFile" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden>
    <div id="vmiPreview" hidden><img alt="Vinted main image"><span></span></div>
@endsection

@section('script-bottom')
<script src="https://unpkg.com/tabulator-tables@6.3.1/dist/js/tabulator.min.js"></script>
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const URLS = {
        data: @json(route('vinted.main.images.data')),
        importSkus: @json(route('vinted.main.images.import')),
        upload: @json(route('vinted.main.images.upload')),
        bulk: @json(route('vinted.main.images.bulk')),
        del: @json(route('vinted.main.images.delete')),
        zip: @json(route('vinted.main.images.zip')),
        download: @json(url('/vinted/main-images/download')),
    };
    let table = null;
    let rows = [];
    let filterMode = 'all';
    let uploadSku = null;
    const esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); };
    const kb = function (n) { return n ? (n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB') : ''; };

    function job(text, pct) {
        const box = document.getElementById('vmiJob');
        box.hidden = false;
        document.getElementById('vmiJobText').textContent = text;
        document.getElementById('vmiJobBar').style.width = Math.max(0, Math.min(100, pct || 0)) + '%';
    }

    async function api(url, opts) {
        const res = await fetch(url, Object.assign({ headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }, opts || {}));
        const json = await res.json().catch(function () { return {}; });
        if (!res.ok || json.success === false || json.status === 500) {
            const first = json.errors ? Object.values(json.errors).flat()[0] : '';
            throw new Error(json.message || first || ('Request failed (' + res.status + ')'));
        }
        return json;
    }

    function badges() {
        const have = rows.filter(function (r) { return r.has_image; }).length;
        document.getElementById('vmiBadgeAll').textContent = 'SKUs: ' + rows.length.toLocaleString();
        document.getElementById('vmiBadgeHave').textContent = 'With image: ' + have.toLocaleString();
        document.getElementById('vmiBadgeMissing').textContent = 'Missing: ' + (rows.length - have).toLocaleString();
    }

    function applyFilters() {
        if (!table) return;
        const q = document.getElementById('vmiSearch').value.trim().toLowerCase();
        table.setFilter(function (row) {
            if (filterMode === 'have' && !row.has_image) return false;
            if (filterMode === 'missing' && row.has_image) return false;
            if (q && (String(row.sku).toLowerCase().indexOf(q) === -1 && String(row.parent).toLowerCase().indexOf(q) === -1)) return false;
            return true;
        });
    }

    function preview(url, text) {
        const box = document.getElementById('vmiPreview');
        box.querySelector('img').src = url;
        box.querySelector('span').textContent = text || '';
        box.hidden = false;
    }
    document.getElementById('vmiPreview').addEventListener('click', function () { this.hidden = true; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') document.getElementById('vmiPreview').hidden = true; });

    function thumb(url, cls, text) {
        if (!url) return '<span class="vmi-none">none</span>';
        return '<img class="vmi-thumb ' + cls + '" loading="lazy" src="' + esc(url) + '" data-full="' + esc(url) + '" data-text="' + esc(text) + '" alt="">';
    }

    function build() {
        table = new Tabulator('#vmi-table', {
            data: rows,
            index: 'sku',
            layout: 'fitColumns',
            height: '72vh',
            rowHeight: 62,
            selectableRows: true,
            placeholder: 'No SKU',
            columns: [
                { formatter: 'rowSelection', titleFormatter: 'rowSelection', hozAlign: 'center', headerSort: false, width: 40, cssClass: 'text-center' },
                { title: 'Parent', field: 'parent', width: 150, sorter: 'string' },
                { title: 'SKU', field: 'sku', minWidth: 190, sorter: 'string', formatter: function (c) { return '<b>' + esc(c.getValue()) + '</b>'; } },
                { title: 'Vinted main image', field: 'url', width: 130, hozAlign: 'center', headerSort: false, formatter: function (c) { const d = c.getRow().getData(); return thumb(d.url, '', d.sku); } },
                { title: 'Product Master image', field: 'ref_image', width: 130, hozAlign: 'center', headerSort: false, formatter: function (c) { const d = c.getRow().getData(); return thumb(d.ref_image, 'vmi-ref', d.sku + ' (Product Master image)'); } },
                { title: 'Size', field: 'width', width: 120, sorter: 'number', formatter: function (c) { const d = c.getRow().getData(); return d.has_image ? esc(d.width + ' × ' + d.height) + '<br><small class="text-muted">' + esc(kb(d.file_size)) + '</small>' : ''; } },
                { title: 'File', field: 'file_name', minWidth: 140, sorter: 'string', formatter: function (c) { return esc(c.getValue()); } },
                { title: 'Uploaded', field: 'uploaded_at', width: 150, sorter: 'string', formatter: function (c) { const d = c.getRow().getData(); return d.has_image ? esc(d.uploaded_at) + '<br><small class="text-muted">' + esc(d.uploaded_by) + '</small>' : ''; } },
                {
                    title: 'Actions', field: 'id', width: 190, headerSort: false, formatter: function (c) {
                        const d = c.getRow().getData();
                        let h = '<div class="vmi-act"><button type="button" class="btn btn-sm btn-primary" data-act="upload" title="' + (d.has_image ? 'Replace the image' : 'Upload the image') + '"><i class="fas fa-upload"></i> ' + (d.has_image ? 'Replace' : 'Upload') + '</button>';
                        if (d.has_image) {
                            h += '<a class="btn btn-sm btn-outline-success" href="' + URLS.download + '/' + d.id + '" title="Download the image"><i class="fas fa-download"></i></a>';
                            h += '<button type="button" class="btn btn-sm btn-outline-danger" data-act="delete" title="Remove the image"><i class="fas fa-trash-alt"></i></button>';
                        }
                        return h + '</div>';
                    },
                    cellClick: function (e, cell) {
                        const btn = e.target.closest('[data-act]');
                        if (!btn) return;
                        const d = cell.getRow().getData();
                        if (btn.dataset.act === 'upload') { uploadSku = d.sku; const f = document.getElementById('vmiRowFile'); f.value = ''; f.click(); }
                        if (btn.dataset.act === 'delete') removeImage(d);
                    },
                },
            ],
        });
        table.on('cellClick', function (e) {
            const img = e.target.closest ? e.target.closest('img.vmi-thumb') : null;
            if (img) preview(img.dataset.full, img.dataset.text);
        });
    }

    function patchRow(sku, patch) {
        const r = rows.find(function (x) { return x.sku === sku; });
        if (r) Object.assign(r, patch);
        if (table) {
            table.updateData([Object.assign({ sku: sku }, patch)]);
            const tableRow = table.getRow(sku);
            if (tableRow) tableRow.reformat();
        }
        badges();
        applyFilters();
    }

    async function load() {
        job('Loading the SKUs…', 10);
        const json = await api(URLS.data);
        rows = json.data || [];
        badges();
        if (table) table.setData(rows); else build();
        applyFilters();
        document.getElementById('vmiJob').hidden = true;
        if (json.added) {
            job(json.added + ' new SKU' + (json.added === 1 ? '' : 's') + ' imported from Product Master.', 100);
            setTimeout(function () { document.getElementById('vmiJob').hidden = true; }, 4000);
        }
    }

    async function uploadOne(sku, file) {
        const form = new FormData();
        form.append('sku', sku);
        form.append('file', file);
        job('Uploading ' + file.name + ' for ' + sku + '…', 50);
        try {
            const json = await api(URLS.upload, { method: 'POST', body: form });
            patchRow(sku, Object.assign({ has_image: true }, json.image));
            job('Saved the image of ' + sku + '.', 100);
        } catch (e) {
            job('Upload failed for ' + sku + ': ' + e.message, 100);
        }
    }

    async function removeImage(d) {
        if (!window.confirm('Remove the Vinted main image of ' + d.sku + '?')) return;
        try {
            await api(URLS.del, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ id: d.id }) });
            patchRow(d.sku, { has_image: false, url: '', file_name: '', file_size: null, width: null, height: null, uploaded_by: '', uploaded_at: '' });
            job('Removed the image of ' + d.sku + '.', 100);
        } catch (e) {
            job('Could not remove: ' + e.message, 100);
        }
    }

    document.getElementById('vmiRowFile').addEventListener('change', function () {
        if (this.files && this.files[0] && uploadSku) uploadOne(uploadSku, this.files[0]);
    });

    // Bulk upload: files are sent in small groups (about 6 MB each) so no request is too big.
    document.getElementById('vmiBulk').addEventListener('click', function () { const f = document.getElementById('vmiBulkFile'); f.value = ''; f.click(); });
    document.getElementById('vmiBulkFile').addEventListener('change', async function () {
        const files = Array.from(this.files || []);
        if (!files.length) return;
        if (!window.confirm('Upload ' + files.length + ' image' + (files.length === 1 ? '' : 's') + '?\n\nEach file goes to the SKU that is its file name (SKU.jpg). An image already on a SKU is replaced.')) return;
        const groups = [];
        let cur = [], size = 0;
        files.forEach(function (f) {
            if (cur.length && (cur.length >= 10 || size + f.size > 6 * 1024 * 1024)) { groups.push(cur); cur = []; size = 0; }
            cur.push(f); size += f.size;
        });
        if (cur.length) groups.push(cur);
        let done = 0, saved = 0;
        const problems = [];
        for (const group of groups) {
            const form = new FormData();
            group.forEach(function (f) { form.append('files[]', f); });
            job('Uploading ' + done + ' / ' + files.length + '…', done / files.length * 100);
            try {
                const json = await api(URLS.bulk, { method: 'POST', body: form });
                saved += (json.saved || []).length;
                (json.problems || []).forEach(function (p) { problems.push(p); });
            } catch (e) {
                group.forEach(function (f) { problems.push(f.name + ': ' + e.message); });
            }
            done += group.length;
        }
        await load();
        job('Bulk upload finished: ' + saved + ' saved, ' + problems.length + ' not saved.' + (problems.length ? '\n' + problems.slice(0, 10).join('\n') + (problems.length > 10 ? '\n… and ' + (problems.length - 10) + ' more' : '') : ''), 100);
    });

    document.getElementById('vmiImport').addEventListener('click', async function () {
        try {
            const json = await api(URLS.importSkus, { method: 'POST' });
            await load();
            job(json.added + ' new SKU' + (json.added === 1 ? '' : 's') + ' imported; ' + json.total + ' in total.', 100);
        } catch (e) { job('Import failed: ' + e.message, 100); }
    });

    document.getElementById('vmiZip').addEventListener('click', function () {
        const picked = table ? table.getSelectedData().filter(function (r) { return r.has_image && r.id; }) : [];
        const withImages = rows.filter(function (r) { return r.has_image; }).length;
        if (!withImages) { job('There is no image to download yet.', 100); return; }
        window.location.href = URLS.zip + (picked.length ? '?ids=' + picked.map(function (r) { return r.id; }).join(',') : '');
    });

    document.getElementById('vmiRefresh').addEventListener('click', function () { load().catch(function (e) { job(e.message, 100); }); });
    document.getElementById('vmiSearch').addEventListener('input', applyFilters);
    document.getElementById('vmiFilter').addEventListener('change', function () { filterMode = this.value; applyFilters(); });
    document.getElementById('vmiBadgeHave').addEventListener('click', function () { filterMode = 'have'; document.getElementById('vmiFilter').value = 'have'; applyFilters(); });
    document.getElementById('vmiBadgeMissing').addEventListener('click', function () { filterMode = 'missing'; document.getElementById('vmiFilter').value = 'missing'; applyFilters(); });

    load().catch(function (e) { job('Could not load: ' + e.message, 100); });
})();
</script>
@endsection
