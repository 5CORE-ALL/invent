{{--
    Shared body + footer of the Add / Edit supplier modals (next-gen layout).
    Expects: $categories, and $supplier (null when adding a new one).
    Field names / ids are what the page JS and SupplierController::postSupplier rely on — keep them.
--}}
@php
    $s = $supplier ?? null;
    $isEdit = (bool) $s;
    $typeOptions = ['Supplier', 'Forwarders', 'Photographer'];
    $selectedCats = $isEdit
        ? collect(explode(',', $s->category_id ?? ''))->filter()->map(fn ($id) => (int) trim($id))->filter()->toArray()
        : [];
    $waDigits = $isEdit ? preg_replace('/\D/', '', (string) $s->whatsapp) : '';
    $waValue = $waDigits !== '' ? '+' . $waDigits : '';
    $wechatValue = $isEdit ? ($supplierWechat ?? (string) $s->wechat) : '';
    $val = fn (string $f) => $isEdit ? ($s->{$f} ?? '') : '';
@endphp

<div class="modal-body sup-body">
    <div class="sup-card sup-card--blue">
        <div class="sup-card-title"><span class="sup-chip"><i class="mdi mdi-card-account-details-outline"></i></span> Basic information <span class="sup-zh">基本信息</span></div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="sup-label">Type <span class="sup-req">*</span></label>
                <div class="sup-input"><i class="mdi mdi-shape-outline"></i>
                    <select name="type" class="form-select" required>
                        <option value="">Select type</option>
                        @foreach($typeOptions as $type)
                            <option value="{{ $type }}" {{ $isEdit && $s->type == $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="col-md-8">
                <label class="sup-label">Category ( Main Items ) <span class="sup-req">*</span></label>
                <select name="category_id[]" class="form-select select2" data-placeholder="Select category" multiple required @if($isEdit) id="categorySelect{{ $s->id }}" @endif>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" {{ in_array((int) $category->id, $selectedCats) ? 'selected' : '' }}>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="sup-label">Supplier name <span class="sup-req">*</span></label>
                <div class="sup-input"><i class="mdi mdi-account-outline"></i>
                    <input type="text" name="name" class="form-control" placeholder="Supplier name" value="{{ $val('name') }}" required>
                </div>
            </div>
            <div class="col-md-6">
                <label class="sup-label">Company name</label>
                <div class="sup-input"><i class="mdi mdi-domain"></i>
                    <input type="text" name="company" class="form-control" placeholder="Company name" value="{{ $val('company') }}">
                </div>
            </div>
        </div>
    </div>

    <div class="sup-card sup-card--green">
        <div class="sup-card-title"><span class="sup-chip"><i class="mdi mdi-phone-in-talk-outline"></i></span> Contact <span class="sup-zh">联系方式</span></div>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="sup-label">Email address <span class="sup-req">*</span></label>
                <div class="sup-input"><i class="mdi mdi-email-outline"></i>
                    <input type="email" name="email" class="form-control" placeholder="name@company.com" value="{{ $val('email') }}" required>
                </div>
            </div>
            <div class="col-md-6">
                <div class="row g-2">
                    <div class="col-4">
                        <label class="sup-label">Prefix</label>
                        <div class="sup-input"><i class="mdi mdi-plus"></i>
                            <input type="text" name="country_code" class="form-control" placeholder="+86" value="{{ $val('country_code') }}">
                        </div>
                    </div>
                    <div class="col-8">
                        <label class="sup-label">Phone</label>
                        <div class="sup-input"><i class="mdi mdi-phone-outline"></i>
                            <input type="text" name="phone" class="form-control" placeholder="Phone number" value="{{ $val('phone') }}">
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <label class="sup-label">WhatsApp</label>
                <div class="sup-input"><i class="mdi mdi-whatsapp"></i>
                    <input type="text" name="whatsapp" class="form-control" placeholder="e.g. +8613924469339" value="{{ $waValue }}" data-plus-prefix="1">
                </div>
            </div>
            <div class="col-md-4">
                <label class="sup-label">WeChat ID</label>
                <div class="sup-input"><i class="mdi mdi-wechat"></i>
                    <input type="text" name="wechat" class="form-control" placeholder="e.g. +8613924469339" value="{{ $wechatValue }}" data-cn-prefix="1">
                </div>
            </div>
            <div class="col-md-4">
                <label class="sup-label">QQ</label>
                <div class="sup-input"><i class="mdi mdi-chat-processing-outline"></i>
                    <input type="text" name="qq" class="form-control" placeholder="QQ ID" value="{{ $val('qq') }}">
                </div>
            </div>
        </div>
    </div>

    <div class="sup-card sup-card--orange">
        <div class="sup-card-title"><span class="sup-chip"><i class="mdi mdi-web"></i></span> Online presence <span class="sup-zh">线上店铺</span></div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="sup-label">Alibaba profile</label>
                <div class="sup-input"><i class="mdi mdi-storefront-outline"></i>
                    <input type="text" name="alibaba" class="form-control" placeholder="https://…alibaba.com" value="{{ $val('alibaba') }}">
                </div>
            </div>
            <div class="col-md-4">
                <label class="sup-label">1688</label>
                <div class="sup-input"><i class="mdi mdi-link-variant"></i>
                    <input type="text" name="link_1688" class="form-control" placeholder="1688 profile / URL" value="{{ $val('link_1688') }}">
                </div>
            </div>
            <div class="col-md-4">
                <label class="sup-label">Website</label>
                <div class="sup-input"><i class="mdi mdi-earth"></i>
                    <input type="text" name="website" class="form-control" placeholder="https://" value="{{ $val('website') }}">
                </div>
            </div>
        </div>
    </div>

    <div class="sup-card sup-card--violet">
        <div class="sup-card-title"><span class="sup-chip"><i class="mdi mdi-map-marker-outline"></i></span> Location, bank &amp; notes <span class="sup-zh">地址、银行及备注</span></div>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="sup-label">City</label>
                <div class="sup-input"><i class="mdi mdi-city-variant-outline"></i>
                    <input type="text" name="city" class="form-control" placeholder="City" value="{{ $val('city') }}">
                </div>
            </div>
            <div class="col-md-4">
                <label class="sup-label">Zone</label>
                <div class="sup-input"><i class="mdi mdi-map-outline"></i>
                    <select name="zone" class="form-select">
                        <option value="">Select zone</option>
                        @foreach(['GHZ', 'Ningbo', 'Tianjin'] as $zone)
                            <option value="{{ $zone }}" {{ $isEdit && ($s->zone ?? '') == $zone ? 'selected' : '' }}>{{ $zone }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="col-md-4">
                <label class="sup-label">Others</label>
                <div class="sup-input"><i class="mdi mdi-text-short"></i>
                    <input type="text" name="others" class="form-control" placeholder="Other details" value="{{ $val('others') }}">
                </div>
            </div>
            <div class="col-12">
                <label class="sup-label">Address</label>
                <div class="sup-input"><i class="mdi mdi-home-map-marker"></i>
                    <input type="text" name="address" class="form-control" placeholder="Full address" value="{{ $val('address') }}">
                </div>
            </div>
            <div class="col-12">
                <label class="sup-label">Bank details</label>
                <div class="sup-input sup-input--area"><i class="mdi mdi-bank-outline"></i>
                    <textarea name="bank_details" class="form-control" rows="3" placeholder="Bank name, address, account, SWIFT…">{{ $val('bank_details') }}</textarea>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal-footer sup-footer">
    <span class="sup-footnote"><span class="sup-req">*</span> Required fields <span class="sup-zh">必填项</span></span>
    <button type="button" class="btn sup-btn sup-btn--ghost" data-bs-dismiss="modal">Cancel <span class="sup-zh">取消</span></button>
    <button type="submit" class="btn sup-btn sup-btn--primary">
        <i class="mdi mdi-rocket-launch-outline me-1"></i>{{ $isEdit ? 'Save changes' : 'Save supplier' }} <span class="sup-zh-btn">保存</span>
    </button>
</div>
