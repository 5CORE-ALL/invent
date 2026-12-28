{{--
  Channels from channel_master (active only) — same list as /all-marketplace-master.
  // Future: Replace with API-based channel fetch
--}}
<form id="followupForm" novalidate class="ai-ng-grid">
    <input type="hidden" name="edit_id" id="edit_id" value="">
    <input type="hidden" name="status" id="followup_status" value="Pending">

    <section class="ai-ng-card ai-ng-wide ai-ng-order">
    <div class="ai-ng-head"><span><i class="mdi mdi-ticket-outline"></i>Ticket info</span></div>
    <div class="row g-2">
        <input type="hidden" name="ticket_id" id="ticket_id" value="">
        <div class="col-md-6 d-none" aria-hidden="true">
            <label class="form-label">Ticket ID</label>
            <input type="text" class="form-control bg-light" id="ticket_id_display" readonly tabindex="-1"
                value="" placeholder="—">
            <small class="text-muted" id="ticket_id_hint">Generated automatically when you save (e.g. TKT-000001).</small>
        </div>
        <x-followup.input-field label="Order ID" name="order_id" wrapperClass="col-sm-6 col-lg-3" placeholder="Enter order ID" />
        <div class="col-sm-6 col-lg-3">
            <label for="sku" class="form-label">SKU</label>
            <input type="text" name="sku" id="sku" class="form-control" list="followup_sku_datalist"
                maxlength="128" placeholder="Type to search product master" autocomplete="off"
                title="Suggestions load from Product Master as you type.">
            <datalist id="followup_sku_datalist"></datalist>
            <div class="invalid-feedback" data-error-for="sku"></div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <label for="channel_master_id" class="form-label">Channel</label>
            <select name="channel_master_id" id="channel_master_id" class="form-select">
                <option value="">— Select —</option>
                @foreach ($channels as $channel)
                    <option value="{{ $channel->id }}">{{ $channel->name }}</option>
                @endforeach
            </select>
            <div class="invalid-feedback d-block" data-error-for="channel_master_id"></div>
        </div>
        <x-followup.input-field label="Customer name" name="customer_name" wrapperClass="col-sm-6 col-lg-3" placeholder="Customer name" />
    </div>
    </section>

    <section class="ai-ng-card ai-ng-issue">
    <div class="ai-ng-head"><span><i class="mdi mdi-message-text-outline"></i>Communication</span></div>
    <div class="row g-2">
        <div class="col-12">
            <label for="comments" class="form-label">Follow up issue</label>
            <textarea name="comments" id="comments" class="form-control" rows="4" placeholder="Describe the follow up issue..."></textarea>
        </div>
        <div class="col-12">
            <label for="reference_link" class="form-label" title="Opens in a new tab">Reference link</label>
            <input type="url" name="reference_link" id="reference_link" class="form-control" placeholder="https://">
            <div class="invalid-feedback d-block" data-error-for="reference_link"></div>
        </div>
    </div>
    </section>

    <section class="ai-ng-card ai-ng-img">
    <div class="ai-ng-head"><span><i class="mdi mdi-image-outline"></i>Image</span><small class="ai-ng-hint" title="Optional — JPG / PNG / WEBP / GIF, must be under 1 MB">Optional · under 1 MB</small></div>
    <div class="row g-2">
        <div class="col-12">
            <label for="followup_image" class="form-label">Attach image</label>
            <input type="file" name="image" id="followup_image"
                   class="form-control"
                   accept="image/png,image/jpeg,image/jpg,image/webp,image/gif">
            <div class="invalid-feedback d-block" data-error-for="image"></div>

            <div id="followup_image_preview_wrap" class="mt-2 d-none">
                <div class="d-flex align-items-center gap-3 p-2 border rounded bg-light">
                    <img id="followup_image_preview"
                         src="" alt="Selected image preview"
                         style="max-width:88px;max-height:88px;object-fit:cover;border-radius:8px;border:1px solid #dee2e6;">
                    <div class="flex-grow-1 small">
                        <div class="text-muted">
                            <span id="followup_image_preview_label">Selected image</span>
                        </div>
                        <div class="text-muted" id="followup_image_preview_meta"></div>
                        <div class="mt-2 d-flex flex-wrap gap-2">
                            <a href="#" id="followup_image_preview_open" target="_blank" rel="noopener"
                               class="btn btn-sm btn-outline-primary d-none">
                                <i class="mdi mdi-open-in-new"></i> Open full size
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="followup_image_remove_btn">
                                <i class="mdi mdi-delete"></i> Remove image
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <label for="followup_image" class="fu-image-empty mt-2">
                <i class="mdi mdi-image-plus-outline"></i>
                <span>Click to choose an image</span>
                <small>JPG, PNG, WEBP or GIF under 1 MB</small>
            </label>
            {{-- Set to "1" by Remove image button when editing an existing image --}}
            <input type="hidden" name="remove_image" id="followup_remove_image" value="">
        </div>
    </div>
    </section>
</form>
