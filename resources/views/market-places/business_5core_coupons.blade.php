@extends('layouts.vertical', ['title' => 'Business 5 Core — Coupons', 'sidenav' => 'condensed', 'skipHighcharts' => true])

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        .b5c-coupon-form .form-label { font-size: 12px; font-weight: 700; color: #475569; }
        #b5cCouponTable td { vertical-align: middle; font-size: 13px; }
    </style>
@endsection

@section('content')
    @include('layouts.shared.page-title', [
        'page_title' => 'Business 5 Core Coupons',
        'sub_title' => 'Create and edit website coupons. Changes are saved on business5core.com. Coupon is quantity 1 only and cannot be combined with volume pricing.',
    ])

    <div class="row">
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body b5c-coupon-form">
                    <h5 class="mb-3" id="b5cCouponFormTitle">New coupon</h5>
                    <form id="b5cCouponForm">
                        <input type="hidden" name="id" id="coupon_id">
                        <div class="mb-2">
                            <label class="form-label" for="coupon_name">Name</label>
                            <input class="form-control" id="coupon_name" name="name" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="coupon_code">Code</label>
                            <input class="form-control" id="coupon_code" name="code" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="coupon_type">Coupon type</label>
                            <select class="form-select" id="coupon_type" name="coupon_type">
                                <option value="percent">Percent off the order</option>
                                <option value="fixed">Fixed amount off the order</option>
                                <option value="free_shipping">Free shipping</option>
                                <option value="shipping_percent">Percent off shipping</option>
                                <option value="shipping_fixed">Fixed amount off shipping</option>
                            </select>
                        </div>
                        <div class="mb-2" id="couponValueWrap">
                            <label class="form-label" for="coupon_value">Value</label>
                            <input class="form-control" id="coupon_value" name="value" type="number" min="0" step="0.01">
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="applies_to">Applies to</label>
                            <select class="form-select" id="applies_to" name="applies_to">
                                <option value="all">All products</option>
                                <option value="products">Selected products</option>
                                <option value="categories">Selected categories</option>
                            </select>
                        </div>
                        <div class="mb-2 d-none" id="productsWrap">
                            <label class="form-label" for="coupon_products">Product SKUs</label>
                            <textarea class="form-control" id="coupon_products" name="products" rows="3" placeholder="One SKU per line"></textarea>
                        </div>
                        <div class="mb-2 d-none" id="categoriesWrap">
                            <label class="form-label" for="coupon_categories">Categories</label>
                            <textarea class="form-control" id="coupon_categories" name="categories" rows="3" placeholder="Category name or id, one per line"></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="exclude_products">Exclude product SKUs</label>
                            <textarea class="form-control" id="exclude_products" name="exclude_products" rows="2"></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="exclude_categories">Exclude categories</label>
                            <textarea class="form-control" id="exclude_categories" name="exclude_categories" rows="2"></textarea>
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="usage_type">Usage</label>
                            <select class="form-select" id="usage_type" name="usage_type">
                                <option value="single">Single use</option>
                                <option value="limited">Multi use, limited</option>
                                <option value="unlimited">Multi use, unlimited</option>
                            </select>
                        </div>
                        <div class="mb-2 d-none" id="usageLimitWrap">
                            <label class="form-label" for="usage_limit">Usage limit</label>
                            <input class="form-control" id="usage_limit" name="usage_limit" type="number" min="1" step="1">
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="once_per_customer" name="once_per_customer" value="1">
                            <label class="form-check-label" for="once_per_customer">Once per customer</label>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-2">
                                <label class="form-label" for="minimum_spend">Minimum spend</label>
                                <input class="form-control" id="minimum_spend" name="minimum_spend" type="number" min="0" step="0.01">
                            </div>
                            <div class="col-6 mb-2">
                                <label class="form-label" for="maximum_spend">Maximum spend</label>
                                <input class="form-control" id="maximum_spend" name="maximum_spend" type="number" min="0" step="0.01">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-2">
                                <label class="form-label" for="start_date">Start date</label>
                                <input class="form-control" id="start_date" name="start_date" type="date">
                            </div>
                            <div class="col-6 mb-2">
                                <label class="form-label" for="end_date">End date</label>
                                <input class="form-control" id="end_date" name="end_date" type="date">
                            </div>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1" checked>
                            <label class="form-check-label" for="is_active">Active</label>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Save coupon</button>
                            <button type="button" class="btn btn-light" id="b5cCouponReset">Clear</button>
                        </div>
                        <div class="small mt-2" id="b5cCouponMessage"></div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm" id="b5cCouponTable">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th>Type</th>
                                    <th>Usage</th>
                                    <th>Used</th>
                                    <th>Status</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr><td colspan="7" class="text-muted">Loading coupons…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const form = document.getElementById('b5cCouponForm');
    const message = document.getElementById('b5cCouponMessage');
    let coupons = [];

    function lines(value) {
        return String(value || '').split(/[\s,]+/).map(function (item) { return item.trim(); }).filter(Boolean);
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (char) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char];
        });
    }

    function showFields() {
        const type = document.getElementById('coupon_type').value;
        const applies = document.getElementById('applies_to').value;
        const usage = document.getElementById('usage_type').value;
        document.getElementById('couponValueWrap').classList.toggle('d-none', type === 'free_shipping');
        document.getElementById('productsWrap').classList.toggle('d-none', applies !== 'products');
        document.getElementById('categoriesWrap').classList.toggle('d-none', applies !== 'categories');
        document.getElementById('usageLimitWrap').classList.toggle('d-none', usage !== 'limited');
    }

    function resetForm() {
        form.reset();
        document.getElementById('coupon_id').value = '';
        document.getElementById('is_active').checked = true;
        document.getElementById('b5cCouponFormTitle').textContent = 'New coupon';
        showFields();
    }

    function fillForm(coupon) {
        document.getElementById('coupon_id').value = coupon.id;
        document.getElementById('coupon_name').value = coupon.name || '';
        document.getElementById('coupon_code').value = coupon.code || '';
        document.getElementById('coupon_type').value = coupon.coupon_type || 'percent';
        document.getElementById('coupon_value').value = coupon.value ?? '';
        document.getElementById('applies_to').value = coupon.applies_to || 'all';
        document.getElementById('coupon_products').value = (coupon.products || []).map(function (row) { return row.sku || row.id; }).join('\n');
        document.getElementById('coupon_categories').value = (coupon.categories || []).map(function (row) { return row.name || row.id; }).join('\n');
        document.getElementById('exclude_products').value = (coupon.exclude_products || []).map(function (row) { return row.sku || row.id; }).join('\n');
        document.getElementById('exclude_categories').value = (coupon.exclude_categories || []).map(function (row) { return row.name || row.id; }).join('\n');
        document.getElementById('usage_type').value = coupon.usage_type || 'unlimited';
        document.getElementById('usage_limit').value = coupon.usage_limit || '';
        document.getElementById('once_per_customer').checked = !!coupon.once_per_customer;
        document.getElementById('minimum_spend').value = coupon.minimum_spend ?? '';
        document.getElementById('maximum_spend').value = coupon.maximum_spend ?? '';
        document.getElementById('start_date').value = (coupon.start_date || '').slice(0, 10);
        document.getElementById('end_date').value = (coupon.end_date || '').slice(0, 10);
        document.getElementById('is_active').checked = !!coupon.is_active;
        document.getElementById('b5cCouponFormTitle').textContent = 'Edit ' + coupon.code;
        showFields();
    }

    function render() {
        const body = document.querySelector('#b5cCouponTable tbody');
        if (!coupons.length) {
            body.innerHTML = '<tr><td colspan="7" class="text-muted">No coupons yet.</td></tr>';
            return;
        }
        body.innerHTML = coupons.map(function (coupon) {
            return '<tr>'
                + '<td>' + escapeHtml(coupon.code) + '</td>'
                + '<td>' + escapeHtml(coupon.name || '') + '</td>'
                + '<td>' + escapeHtml(coupon.coupon_type) + '</td>'
                + '<td>' + escapeHtml(coupon.usage_type) + '</td>'
                + '<td>' + escapeHtml(coupon.used || 0) + '</td>'
                + '<td>' + (coupon.is_active ? 'Active' : 'Inactive') + '</td>'
                + '<td class="text-end">'
                + '<button type="button" class="btn btn-sm btn-outline-primary me-1" data-edit="' + coupon.id + '">Edit</button>'
                + '<button type="button" class="btn btn-sm btn-outline-danger" data-delete="' + coupon.id + '">Delete</button>'
                + '</td></tr>';
        }).join('');
    }

    async function loadCoupons() {
        const response = await fetch('{{ route('business5core.coupons.data') }}', { headers: { 'Accept': 'application/json' } });
        const json = await response.json();
        if (!response.ok) {
            document.querySelector('#b5cCouponTable tbody').innerHTML = '<tr><td colspan="7" class="text-danger">' + (json.message || 'Could not load coupons.') + '</td></tr>';
            return;
        }
        coupons = json.data || [];
        render();
    }

    ['coupon_type', 'applies_to', 'usage_type'].forEach(function (id) {
        document.getElementById(id).addEventListener('change', showFields);
    });
    document.getElementById('b5cCouponReset').addEventListener('click', resetForm);

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        message.textContent = 'Saving…';
        const payload = {
            id: document.getElementById('coupon_id').value || null,
            name: document.getElementById('coupon_name').value,
            code: document.getElementById('coupon_code').value,
            coupon_type: document.getElementById('coupon_type').value,
            value: document.getElementById('coupon_value').value,
            applies_to: document.getElementById('applies_to').value,
            products: lines(document.getElementById('coupon_products').value),
            categories: lines(document.getElementById('coupon_categories').value),
            exclude_products: lines(document.getElementById('exclude_products').value),
            exclude_categories: lines(document.getElementById('exclude_categories').value),
            usage_type: document.getElementById('usage_type').value,
            usage_limit: document.getElementById('usage_limit').value || null,
            once_per_customer: document.getElementById('once_per_customer').checked,
            minimum_spend: document.getElementById('minimum_spend').value || null,
            maximum_spend: document.getElementById('maximum_spend').value || null,
            start_date: document.getElementById('start_date').value || null,
            end_date: document.getElementById('end_date').value || null,
            is_active: document.getElementById('is_active').checked,
        };
        const response = await fetch('{{ route('business5core.coupons.save') }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(payload),
        });
        const json = await response.json();
        if (!response.ok) {
            message.textContent = json.message || 'Coupon was not saved.';
            return;
        }
        message.textContent = 'Saved ' + (json.data && json.data.code ? json.data.code : '');
        resetForm();
        await loadCoupons();
    });

    document.querySelector('#b5cCouponTable').addEventListener('click', async function (event) {
        const editId = event.target.getAttribute('data-edit');
        const deleteId = event.target.getAttribute('data-delete');
        if (editId) {
            const coupon = coupons.find(function (row) { return String(row.id) === String(editId); });
            if (coupon) fillForm(coupon);
        }
        if (deleteId && confirm('Delete this coupon?')) {
            const response = await fetch('{{ url('/business-5core-coupons') }}/' + deleteId, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            const json = await response.json();
            if (!response.ok) {
                message.textContent = json.message || 'Coupon was not deleted.';
                return;
            }
            await loadCoupons();
        }
    });

    showFields();
    loadCoupons();
})();
</script>
@endsection
