{{--
    Temu 1 / 2 / 3 listing pages: when a publish is stopped because required category attributes have no data
    (Power Mode, Battery Properties ...), ask the user to pick / type them, save them on the SKU in Product Master
    and publish again.

    Use:  window.TemuMissingAttrs.handle(xhr, retry, { hideModal: 'modalId', title: 'PARENT', onSuccess(resp), onError(msg) })
    returns true when the answer asked for attributes (the window is then shown), false for any other error.
    retry() must return the jqXHR of the same publish request.
--}}
<script>
    window.TemuMissingAttrs = window.TemuMissingAttrs || (function () {
        const SAVE_URL = @json(url('/listing-temu-attributes/save'));
        const CSRF = @json(csrf_token());
        const MODAL_ID = 'temuMissingAttrModal';
        let ctx = null;

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        function ensureModal() {
            if (document.getElementById(MODAL_ID)) return document.getElementById(MODAL_ID);
            const el = document.createElement('div');
            el.className = 'modal fade';
            el.id = MODAL_ID;
            el.tabIndex = -1;
            el.setAttribute('aria-hidden', 'true');
            el.innerHTML =
                '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">' +
                '<div class="modal-header"><h5 class="modal-title">Fill the missing attributes</h5>' +
                '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>' +
                '<div class="modal-body">' +
                '<p class="text-muted small mb-2" id="tmaNote"></p>' +
                '<div id="tmaBody"></div>' +
                '<div class="text-danger small mt-2" id="tmaError"></div>' +
                '</div>' +
                '<div class="modal-footer">' +
                '<button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>' +
                '<button type="button" class="btn btn-primary" id="tmaSave"><i class="fas fa-cloud-upload-alt"></i> Save and publish again</button>' +
                '</div></div></div>';
            document.body.appendChild(el);
            el.querySelector('#tmaSave').addEventListener('click', save);
            return el;
        }

        function show(el) {
            if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).show();
            else if (window.jQuery) window.jQuery(el).modal('show');
        }

        function hide(id) {
            const el = typeof id === 'string' ? document.getElementById(id) : id;
            if (!el) return;
            if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).hide();
            else if (window.jQuery) window.jQuery(el).modal('hide');
        }

        function render(list) {
            const bySku = {};
            list.forEach(function (a) { (bySku[a.sku] = bySku[a.sku] || []).push(a); });
            let html = '';
            Object.keys(bySku).forEach(function (sku) {
                html += '<div class="mb-3"><div class="fw-semibold mb-2">' + esc(sku) + '</div>';
                bySku[sku].forEach(function (a, i) {
                    const id = 'tma_' + btoa(unescape(encodeURIComponent(sku + '|' + a.name))).replace(/[^a-z0-9]/gi, '').slice(0, 24) + i;
                    const need = a.sensitive;
                    html += '<div class="row g-2 align-items-center mb-2">' +
                        '<label class="col-sm-5 col-form-label" for="' + id + '">' + esc(a.name) +
                        (need ? ' <span class="badge bg-danger">required</span>' : ' <span class="badge bg-secondary">optional</span>') +
                        (a.hint ? '<div class="text-muted" style="font-size:11px;font-weight:normal;line-height:1.3;">' + esc(a.hint) + '</div>' : '') +
                        '</label><div class="col-sm-7">';
                    if (a.control === 'select' && (a.options || []).length) {
                        html += '<select class="form-select form-select-sm" id="' + id + '" data-sku="' + esc(sku) + '" data-name="' + esc(a.name) + '" data-required="' + (need ? 1 : 0) + '">' +
                            '<option value="">Select…</option>' +
                            a.options.map(function (o) {
                                const ov = (o && typeof o === 'object') ? o.value : o;
                                const ol = (o && typeof o === 'object') ? (o.label || o.value) : o;
                                return '<option value="' + esc(ov) + '">' + esc(ol) + '</option>';
                            }).join('') +
                            '</select>';
                    } else {
                        html += '<input type="text" class="form-control form-control-sm" id="' + id + '" data-sku="' + esc(sku) + '" data-name="' + esc(a.name) + '" data-required="' + (need ? 1 : 0) + '" maxlength="200" placeholder="Type the value' + (a.unit ? ' (' + esc(a.unit) + ')' : '') + '">';
                    }
                    html += '</div></div>';
                });
                html += '</div>';
            });
            document.getElementById('tmaBody').innerHTML = html;
        }

        function collect() {
            const bySku = {};
            let missing = 0;
            document.querySelectorAll('#tmaBody [data-name]').forEach(function (f) {
                const v = String(f.value || '').trim();
                if (v === '') {
                    if (f.getAttribute('data-required') === '1') missing++;
                    f.classList.toggle('is-invalid', f.getAttribute('data-required') === '1');
                    return;
                }
                f.classList.remove('is-invalid');
                (bySku[f.getAttribute('data-sku')] = bySku[f.getAttribute('data-sku')] || {})[f.getAttribute('data-name')] = v;
            });
            return { bySku: bySku, missing: missing };
        }

        function post(sku, values) {
            return window.jQuery.ajax({
                url: (ctx && ctx.opts && ctx.opts.saveUrl) || SAVE_URL, type: 'POST', contentType: 'application/json', dataType: 'json',
                data: JSON.stringify({ sku: sku, values: values }),
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            });
        }

        function errText(xhr) {
            if (xhr && xhr.responseJSON && xhr.responseJSON.message) return xhr.responseJSON.message;
            if (xhr && xhr.status === 419) return 'Session expired. Refresh the page and try again.';
            return 'Publish failed.';
        }

        function save() {
            if (!ctx) return;
            const err = document.getElementById('tmaError');
            err.textContent = '';
            const got = collect();
            if (got.missing > 0) {
                err.textContent = 'Fill the required attributes (marked red) first. Nothing is guessed.';
                return;
            }
            const skus = Object.keys(got.bySku);
            if (!skus.length) {
                err.textContent = 'Pick or type at least one value.';
                return;
            }
            const btn = document.getElementById('tmaSave');
            const label = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving and publishing';
            const current = ctx;
            Promise.all(skus.map(function (s) { return post(s, got.bySku[s]); })).then(function () {
                return current.retry();
            }).then(function (resp) {
                hide(MODAL_ID);
                ctx = null;
                if (current.opts.onSuccess) current.opts.onSuccess(resp);
            }).catch(function (xhr) {
                btn.disabled = false;
                btn.innerHTML = label;
                const body = xhr && xhr.responseJSON;
                if (body && Array.isArray(body.missing_attributes) && body.missing_attributes.length) {
                    // The answers opened more attributes (for example the ones under the Power Mode just chosen).
                    render(body.missing_attributes);
                    document.getElementById('tmaNote').textContent = 'Saved. ' + ((current.opts && current.opts.channelLabel) || 'Temu') + ' now needs these as well:';
                    return;
                }
                hide(MODAL_ID);
                ctx = null;
                if (current.opts.onError) current.opts.onError(errText(xhr));
            });
        }

        function handle(xhr, retry, opts) {
            const body = xhr && xhr.responseJSON;
            const list = body && Array.isArray(body.missing_attributes) ? body.missing_attributes : [];
            if (!list.length || !window.bootstrap) return false;
            opts = opts || {};
            ctx = { retry: function () { return new Promise(function (resolve, reject) { retry().done(resolve).fail(reject); }); }, opts: opts };
            const el = ensureModal();
            render(list);
            document.getElementById('tmaError').textContent = '';
            document.getElementById('tmaNote').textContent = (opts.title ? opts.title + ': ' : '') + (opts.note ||
                ((opts.channelLabel || 'Temu') + ' requires these attributes for this category and nothing is stored for them on the SKU. ' +
                'Pick the right value (not guessed, to avoid a wrong compliance claim). It is saved on the SKU and the listing is published again.'));
            const btn = document.getElementById('tmaSave');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-cloud-upload-alt"></i> Save and publish again';
            if (opts.hideModal) hide(opts.hideModal);
            setTimeout(function () { show(el); }, opts.hideModal ? 400 : 0);
            return true;
        }

        return { handle: handle };
    })();
</script>
