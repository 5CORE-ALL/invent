{{--
    Damage / issue images of a SKU (uploaded as Image 1 / Image 2 on /customer-care/all-issues), for the QC team.
    Include twice on a page with a Tabulator table keyed by SKU:
        @include('partials.damage-images', ['part' => 'modal'])    once, inside the page body
        @include('partials.damage-images', ['part' => 'script'])   once, inside a <script> tag before the table is built
    Then:  columns: [ ..., window.DamageImages.column() ]   and   window.DamageImages.attach(table);
--}}
@if (($part ?? '') === 'modal')
    <div class="modal fade" id="dmgImgModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="fas fa-camera me-2"></i> Damage images <span id="dmgImgSku" class="ms-2 fw-normal"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="px-3 pt-2 pb-2 border-bottom d-flex flex-wrap align-items-center gap-2" style="background:#fff7ed;">
                    <span id="dmgImgSummary" class="small fw-semibold text-secondary me-auto"></span>
                    <select id="dmgImgIssueFilter" class="form-select form-select-sm" style="width:auto;" title="Show only this issue type"></select>
                    <a id="dmgImgPdf" class="btn btn-sm btn-danger" target="_blank" rel="noopener" href="#">
                        <i class="fas fa-file-pdf me-1"></i> Download PDF
                    </a>
                </div>
                <div class="modal-body" id="dmgImgBody" style="background:#fff;"></div>
                <div class="modal-footer">
                    <small class="text-muted me-auto">Uploaded on All Issues (Image 1 / Image 2). Click a picture to enlarge it.</small>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <div id="dmgImgLight" style="display:none;position:fixed;inset:0;z-index:2000;background:rgba(0,0,0,.88);">
        <button type="button" id="dmgImgLightClose" class="btn btn-light btn-sm" style="position:absolute;top:14px;right:18px;z-index:2;">Close ✕</button>
        <button type="button" id="dmgImgPrev" class="btn btn-light" style="position:absolute;left:14px;top:50%;transform:translateY(-50%);z-index:2;">‹</button>
        <button type="button" id="dmgImgNext" class="btn btn-light" style="position:absolute;right:14px;top:50%;transform:translateY(-50%);z-index:2;">›</button>
        <div style="position:absolute;inset:50px 70px 46px 70px;display:flex;align-items:center;justify-content:center;">
            <img id="dmgImgLightImg" src="" alt="" style="max-width:100%;max-height:100%;object-fit:contain;background:#fff;">
        </div>
        <div id="dmgImgLightCap" style="position:absolute;left:0;right:0;bottom:12px;text-align:center;color:#fff;font-size:13px;"></div>
    </div>
@else
window.DamageImages = (function () {
    let counts = null;       // SKU (upper) -> {issues, orders, images}; null until loaded
    let tableRef = null;
    let flat = [];           // every picture shown in the gallery, for the enlarged view
    let flatAt = 0;
    let currentSku = '';
    let lastData = null;

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function cellHtml(d) {
        if (d.is_parent || d.isParent) return '<span class="text-muted small">—</span>';
        if (!counts) return '<span class="text-muted small">…</span>';
        const sku = String(d.SKU || d.sku || '').trim().toUpperCase();
        const c = counts[sku];
        if (!c || !c.images) return '<span class="text-muted small">—</span>';
        return '<button type="button" class="btn btn-sm btn-link p-0 dmg-img-btn" title="' + esc(c.images + ' image(s) from ' + (c.orders || c.issues) + ' order(s) — click to view') + '">'
            + '<i class="fas fa-camera" style="font-size:16px;color:#dc3545;"></i> '
            + '<span class="badge bg-danger" style="font-size:10px;">' + c.images + '</span></button>';
    }

    // Counts arrived after the table was drawn: refresh only this column's on-screen cells.
    // (A full table.redraw(true) rebuilds every column and row, which froze the page.)
    function refreshCells() {
        if (!tableRef) return;
        try {
            const col = tableRef.getColumn('dmg_images');
            if (!col) return;
            col.getCells().forEach(function (c) {
                const el = c.getElement();
                if (el) el.innerHTML = cellHtml(c.getRow().getData() || {});
            });
        } catch (e) { /* column hidden or not rendered yet: formatter will use counts when it renders */ }
    }

    function column() {
        return {
            title: 'Dmg Img',
            field: 'dmg_images',
            hozAlign: 'center',
            vertAlign: 'middle',
            width: 70,
            minWidth: 56,
            headerSort: false,
            download: false,
            headerTooltip: 'Damage / issue pictures uploaded on All Issues, by SKU (click to view all, or download a PDF)',
            formatter: function (cell) {
                return cellHtml(cell.getRow().getData() || {});
            },
            cellClick: function (e, cell) {
                if (!e.target.closest('.dmg-img-btn')) return;
                e.stopPropagation();
                const d = cell.getRow().getData() || {};
                open(String(d.SKU || d.sku || '').trim());
            },
        };
    }

    function attach(table) {
        tableRef = table;
        fetch('{{ route('forecast.analysis.damage.images.counts') }}', {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                counts = (res && res.success && res.data) ? res.data : {};
                refreshCells();
            })
            .catch(function () {
                counts = {};
                refreshCells();
            });
    }

    function render() {
        const body = document.getElementById('dmgImgBody');
        if (!lastData) return;
        const filter = document.getElementById('dmgImgIssueFilter').value;
        const entries = (lastData.entries || []).filter(function (e) { return !filter || e.issue === filter; });
        flat = [];
        if (!entries.length) {
            body.innerHTML = '<div class="text-center text-muted py-5"><i class="fas fa-image fa-2x mb-2"></i><div>No images uploaded for this SKU on All Issues.</div></div>';
            return;
        }
        body.innerHTML = entries.map(function (e) {
            const thumbs = e.images.map(function (img) {
                const idx = flat.length;
                flat.push({ url: img.url, cap: 'Order ' + (e.order || '—') + ' · ' + img.label + (e.issue ? ' · ' + e.issue : '') });
                return '<a href="' + esc(img.url) + '" class="dmg-img-thumb" data-i="' + idx + '" style="display:block;">'
                    + '<img src="' + esc(img.url) + '" loading="lazy" alt="" style="width:170px;height:170px;object-fit:cover;border:1px solid #d1d5db;border-radius:4px;background:#f3f4f6;cursor:zoom-in;" '
                    + 'onerror="this.style.opacity=.25;this.title=\'Image file not found\'"></a>';
            }).join('');
            const meta = [e.marketplace, e.date, e.by ? 'by ' + e.by : ''].filter(Boolean).map(esc).join(' · ');
            const detail = [e.detail, e.notes].filter(Boolean).map(esc).join('<br>');
            return '<div class="border rounded mb-3">'
                + '<div class="px-3 py-2 d-flex flex-wrap align-items-center gap-2" style="background:#f3f4f6;border-bottom:1px solid #e5e7eb;">'
                + '<b>Order ' + esc(e.order || '—') + '</b>'
                + (e.issue ? '<span class="badge" style="background:#fef3c7;color:#92400e;">' + esc(e.issue) + '</span>' : '')
                + (e.archived ? '<span class="badge bg-secondary">archived</span>' : '')
                + '<span class="small text-muted">' + meta + '</span></div>'
                + (detail ? '<div class="px-3 pt-2 small text-secondary">' + detail + '</div>' : '')
                + '<div class="p-3 d-flex flex-wrap gap-3">' + thumbs + '</div></div>';
        }).join('');
    }

    function open(sku) {
        if (!sku) return;
        currentSku = sku;
        lastData = null;
        document.getElementById('dmgImgSku').textContent = '( ' + sku + ' )';
        document.getElementById('dmgImgSummary').textContent = 'Loading…';
        document.getElementById('dmgImgPdf').href = '{{ route('forecast.analysis.damage.images.pdf') }}?sku=' + encodeURIComponent(sku);
        document.getElementById('dmgImgIssueFilter').innerHTML = '<option value="">All issues</option>';
        document.getElementById('dmgImgBody').innerHTML = '<div class="text-center py-5"><div class="spinner-border text-danger" role="status"></div></div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('dmgImgModal')).show();
        fetch('{{ route('forecast.analysis.damage.images') }}?sku=' + encodeURIComponent(sku), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.success) throw new Error((res && res.message) || 'load failed');
                if (currentSku !== sku) return;
                lastData = res;
                document.getElementById('dmgImgSummary').textContent =
                    res.images + ' image' + (res.images === 1 ? '' : 's') + ' · ' + res.orders + ' order' + (res.orders === 1 ? '' : 's') + ' · ' + res.issues + ' issue' + (res.issues === 1 ? '' : 's');
                const kinds = Array.from(new Set((res.entries || []).map(function (e) { return e.issue; }).filter(Boolean))).sort();
                document.getElementById('dmgImgIssueFilter').innerHTML = '<option value="">All issues</option>'
                    + kinds.map(function (k) { return '<option value="' + esc(k) + '">' + esc(k) + '</option>'; }).join('');
                render();
            })
            .catch(function (err) {
                document.getElementById('dmgImgSummary').textContent = '';
                document.getElementById('dmgImgBody').innerHTML = '<div class="alert alert-danger">Could not load the images: ' + esc(err.message || 'error') + '</div>';
            });
    }

    function showLight(i) {
        if (!flat.length) return;
        flatAt = (i + flat.length) % flat.length;
        const it = flat[flatAt];
        document.getElementById('dmgImgLightImg').src = it.url;
        document.getElementById('dmgImgLightCap').textContent = it.cap + '  (' + (flatAt + 1) + ' / ' + flat.length + ')';
        document.getElementById('dmgImgLight').style.display = 'block';
    }
    function hideLight() { document.getElementById('dmgImgLight').style.display = 'none'; }

    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('dmgImgIssueFilter')?.addEventListener('change', render);
        document.getElementById('dmgImgBody')?.addEventListener('click', function (e) {
            const a = e.target.closest('.dmg-img-thumb');
            if (!a) return;
            e.preventDefault();
            showLight(parseInt(a.getAttribute('data-i'), 10) || 0);
        });
        document.getElementById('dmgImgLightClose')?.addEventListener('click', hideLight);
        document.getElementById('dmgImgPrev')?.addEventListener('click', function () { showLight(flatAt - 1); });
        document.getElementById('dmgImgNext')?.addEventListener('click', function () { showLight(flatAt + 1); });
        document.getElementById('dmgImgLight')?.addEventListener('click', function (e) { if (e.target === this) hideLight(); });
        document.addEventListener('keydown', function (e) {
            if (document.getElementById('dmgImgLight')?.style.display !== 'block') return;
            if (e.key === 'Escape') { hideLight(); e.stopPropagation(); }
            else if (e.key === 'ArrowLeft') showLight(flatAt - 1);
            else if (e.key === 'ArrowRight') showLight(flatAt + 1);
        }, true);
    });

    return { column: column, attach: attach, open: open };
})();
@endif
