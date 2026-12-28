{{-- Next-gen Add / Edit form (opt-in via $nextGenModal). Matches the All Issues form. --}}
@if (($ngPart ?? 'body') === 'css')
        @php($ngScope = $ngScope ?? '#ordersOnHoldIssueModal.ai-ng')
        {{ $ngScope }} .modal-dialog {
            max-width: 1240px !important;
            max-height: calc(100vh - 1.5rem) !important;
            height: auto !important;
            margin: 0.75rem auto !important;
        }
        {{ $ngScope }} .modal-content {
            max-height: calc(100vh - 1.5rem) !important;
            height: auto !important;
            background: #f3f6fb !important;
            border: 0 !important;
            border-radius: 18px !important;
            box-shadow: 0 24px 60px rgba(15, 23, 42, .28) !important;
        }
        {{ $ngScope }} .modal-body {
            padding: 12px 14px !important;
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }
        {{ $ngScope }} .modal-body::-webkit-scrollbar { width: 8px; }
        {{ $ngScope }} .modal-body::-webkit-scrollbar-track { background: transparent; }
        {{ $ngScope }} .modal-body::-webkit-scrollbar-thumb { background-color: #cbd5e1; border: 0; }
        body.genz-ui {{ $ngScope }} .modal-body { scrollbar-color: #cbd5e1 transparent; }
        body.genz-ui {{ $ngScope }} .modal-body::-webkit-scrollbar-thumb { background-color: #cbd5e1; }
        body.genz-ui {{ $ngScope }} .modal-body::-webkit-scrollbar-track { background: transparent; }
        {{ $ngScope }} .ai-ng-header {
            background: linear-gradient(120deg, #0ea5a4 0%, #2563eb 60%, #6d28d9 100%);
            color: #fff; border: 0; padding: 10px 16px; gap: 10px; align-items: center;
        }
        {{ $ngScope }} .ai-ng-icon {
            width: 32px; height: 32px; border-radius: 10px; background: rgba(255, 255, 255, .2);
            display: inline-flex; align-items: center; justify-content: center; font-size: 16px;
        }
        {{ $ngScope }} .ai-ng-header .modal-title { color: #fff; font-weight: 700; font-size: 16px; }
        {{ $ngScope }} .ai-ng-header .btn-close {
            margin: 0 0 0 auto; padding: 8px; border-radius: 9px;
            background-color: rgba(255, 255, 255, .18); opacity: .9; box-shadow: none;
        }
        {{ $ngScope }} .ai-ng-grid {
            display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; align-items: start;
        }
        {{ $ngScope }} .ai-ng-col { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
        {{ $ngScope }} .ai-ng-card {
            background: #fff; border: 1px solid #e5eaf3; border-radius: 14px;
            padding: 10px 12px 12px; box-shadow: 0 2px 10px rgba(30, 41, 90, .05); min-width: 0;
        }
        {{ $ngScope }} .ai-ng-wide { grid-column: 1 / -1; }
        {{ $ngScope }} .ai-ng-head {
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
            margin-bottom: 8px; min-height: 24px;
        }
        {{ $ngScope }} .ai-ng-head > span {
            display: inline-flex; align-items: center; gap: 7px;
            font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #1e293b;
        }
        {{ $ngScope }} .ai-ng-head > span i {
            width: 24px; height: 24px; border-radius: 8px; background: #e8f0ff; color: #2563eb;
            display: inline-flex; align-items: center; justify-content: center; font-size: 12px;
        }
        {{ $ngScope }} .ai-ng-issue .ai-ng-head > span i { background: #fff1e6; color: #ea580c; }
        {{ $ngScope }} .ai-ng-action .ai-ng-head > span i { background: #e6f7f1; color: #059669; }
        {{ $ngScope }} .ai-ng-ship .ai-ng-head > span i { background: #f1ebff; color: #7c3aed; }
        {{ $ngScope }} .ai-ng-img .ai-ng-head > span i { background: #fde8f3; color: #db2777; }
        {{ $ngScope }} .ai-ng-cause .ai-ng-head > span i { background: #e0f5f7; color: #0e7490; }
        {{ $ngScope }} .ai-ng-pack .ai-ng-head > span i { background: #fef9c3; color: #a16207; }
        {{ $ngScope }} .ai-ng-claim .ai-ng-head > span i { background: #fef3c7; color: #b45309; }
        {{ $ngScope }} .ai-ng-claim:not(:has(> .row > div:not(.d-none))) { display: none; }
        {{ $ngScope }} #hold_issue_claimable_remark_wrap { position: relative; }
        {{ $ngScope }} #hold_issue_claimable_remark_count { position: absolute; top: 1px; right: 4px; font-size: 11px; color: #94a3b8 !important; }
        {{ $ngScope }} .ai-ng-col > .ai-ng-ship { order: 1; }
        {{ $ngScope }} .ai-ng-col > .ai-ng-claim { order: 2; }
        {{ $ngScope }} .ai-ng-hint { font-size: 11px; color: #94a3b8; }
        {{ $ngScope }} .ai-ng-edit-hint { display: none; font-size: 11px; font-weight: 600; color: #0e7490; }
        {{ $ngScope }}[data-root-cause-locked="1"] .ai-ng-edit-hint { display: inline; }
        {{ $ngScope }}[data-root-cause-locked="1"] .ai-ng-cause { border-color: #67c3cf; box-shadow: 0 0 0 3px rgba(14, 165, 164, .1); }
        {{ $ngScope }}[data-root-cause-locked="1"] .ai-ng-img .ai-ng-hint,
        {{ $ngScope }}[data-root-cause-locked="1"] #btn-add-sku-row { display: none; }
        {{ $ngScope }} .form-label {
            font-size: 11px !important; font-weight: 600; letter-spacing: .04em; text-transform: uppercase;
            color: #64748b; margin-bottom: 4px !important;
        }
        {{ $ngScope }} .form-control,
        {{ $ngScope }} .form-select {
            min-height: 34px; font-size: 13px; border: 1px solid #dbe2ee; border-radius: 10px;
            background-color: #f8fafc; color: #0f172a; padding-top: 6px; padding-bottom: 6px;
            transition: border-color .15s, box-shadow .15s, background-color .15s;
        }
        {{ $ngScope }} .form-control:focus,
        {{ $ngScope }} .form-select:focus {
            background-color: #fff; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, .14);
        }
        {{ $ngScope }} .form-control:disabled,
        {{ $ngScope }} .form-control[readonly],
        {{ $ngScope }} .form-control.rc-locked,
        {{ $ngScope }} .form-select:disabled,
        {{ $ngScope }} .form-select.rc-locked {
            background-color: #eef2f7; color: #475569; box-shadow: none; border-color: #e2e8f0;
        }
        {{ $ngScope }} input[type=file].form-control { padding-top: 0; padding-bottom: 0; line-height: 32px; }
        {{ $ngScope }} input[type=file].form-control::file-selector-button {
            margin-top: 0; margin-bottom: 0; padding-top: 0; padding-bottom: 0; line-height: 32px;
            background: #eef2f7; color: #334155; font-weight: 600; border-right: 1px solid #dbe2ee;
        }
        {{ $ngScope }} .row.align-items-end { align-items: flex-start !important; }
        {{ $ngScope }} .issue-modal-thumb { max-height: 36px; border-radius: 8px; }
        {{ $ngScope }} .sku-image-preview { width: 40px !important; height: 40px !important; border-radius: 8px; padding: 2px; }
        {{ $ngScope }} #btn-add-sku-row {
            border-radius: 999px; font-size: 12px; font-weight: 600; padding: 3px 12px;
            border: 1px solid #c7d7fe; background: #eef4ff; color: #1d4ed8;
        }
        {{ $ngScope }} #btn-add-sku-row:hover { background: #2563eb; border-color: #2563eb; color: #fff; }
        {{ $ngScope }} #extra-sku-rows-container:empty { display: none; }
        {{ $ngScope }} #extra-sku-rows-container { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(340px, 100%), 1fr)); gap: 8px; }
        {{ $ngScope }} .extra-sku-row {
            border: 1px dashed #cbd5e1 !important; border-radius: 10px !important; background: #fff;
            margin-bottom: 0 !important; padding-right: 28px !important;
        }
        {{ $ngScope }} .extra-sku-row .col-md-8 { flex: 0 0 auto; width: 66.6667%; }
        {{ $ngScope }} .extra-sku-row .col-md-4 { flex: 0 0 auto; width: 33.3333%; }
        {{ $ngScope }} #hold_issue_department_menu { border-radius: 12px; box-shadow: 0 12px 30px rgba(15, 23, 42, .15); }
        {{ $ngScope }} #departmentOtherNoteWrap { position: relative; }
        {{ $ngScope }} #departmentOtherNoteWrap .form-text { position: absolute; top: 1px; right: 4px; margin: 0; font-size: 11px; color: #94a3b8; }
        {{ $ngScope }} #ordersOnHoldIssueAlert { border-radius: 10px; font-size: 13px; padding: 8px 12px; margin-bottom: 8px !important; }
        {{ $ngScope }} .modal-footer {
            background: #fff; border-top: 1px solid #e5eaf3; padding: 8px 14px; gap: 6px;
        }
        {{ $ngScope }} .btn:hover, {{ $ngScope }} .btn:active { transform: none; filter: none; }
        {{ $ngScope }} .modal-footer .btn { border-radius: 10px; font-weight: 600; padding: 7px 20px; margin: 0; }
        {{ $ngScope }} .modal-footer .btn-light { background: #f1f5f9; border: 1px solid #e2e8f0; color: #334155; box-shadow: none; }
        {{ $ngScope }} .modal-footer .btn-primary {
            border: 0; background: linear-gradient(120deg, #0ea5a4, #2563eb); color: #fff;
            box-shadow: 0 6px 14px rgba(37, 99, 235, .25);
        }
        @media (max-width: 991.98px) {
            {{ $ngScope }} .ai-ng-grid { grid-template-columns: minmax(0, 1fr); }
            {{ $ngScope }} .ai-ng-col { display: contents; }
            {{ $ngScope }} .ai-ng-order { order: 0; }
            {{ $ngScope }} .ai-ng-issue { order: 1; }
            {{ $ngScope }} .ai-ng-action { order: 2; }
            {{ $ngScope }} .ai-ng-col > .ai-ng-claim { order: 3; }
            {{ $ngScope }} .ai-ng-cause { order: 3; }
            {{ $ngScope }} .ai-ng-col > .ai-ng-ship { order: 4; }
            {{ $ngScope }} .ai-ng-pack { order: 5; }
            {{ $ngScope }} .ai-ng-img { order: 6; }
        }
        @media (max-width: 575.98px) {
            {{ $ngScope }} .modal-dialog { width: calc(100% - .75rem) !important; }
            {{ $ngScope }} .modal-body { padding: 10px !important; }
            {{ $ngScope }} .ai-ng-card { padding: 10px; }
        }
@else
                        <?php
                            $ngLinkReadOnly = (bool) (($rootCauseOnlyEdit ?? false) || ($showAllIssuesLinkFields ?? false));
                            $ngExtras = (bool) ($showDispatchExtras ?? false);
                            $ngLinks = $ngExtras || (bool) ($showAllIssuesLinkFields ?? false);
                            $ngOrderId = !$ngExtras && (bool) ($showOrderIdField ?? false);
                            $ngLoss = $ngExtras && !($hideLossDollarInput ?? false);
                            $ngDept = !($hideDepartmentFieldInModal ?? false);
                            $ngShipOnlyRepl = !$ngLinks && !($showCarrierColumn ?? false);
                        ?>
                        <div class="ai-ng-grid">
                        <section class="ai-ng-card ai-ng-wide ai-ng-order">
                            <div class="ai-ng-head"><span><i class="bi bi-box-seam"></i>Order</span>@if ($ngExtras)<button type="button" class="btn btn-sm btn-outline-primary" id="btn-add-sku-row" title="Multiple SKUs for the same order are grouped and counted as 1 error."><i class="bi bi-plus-circle me-1"></i>Add Another SKU</button>@endif</div>
                            <div class="row g-2">
                            <div class="col-12 {{ ($ngExtras || $ngOrderId) ? 'col-lg-4' : 'col-lg-6' }}" id="sku-rows-wrapper">
                                <div class="sku-entry-row" data-row-index="0">
                                    <div class="row g-2 align-items-start">
                                        <div class="col-8">
                                            <label for="hold_issue_sku" class="form-label">SKU <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control sku-entry-input"
                                                id="hold_issue_sku" name="sku" list="hold_issue_sku_datalist"
                                                placeholder="Search SKU" required autocomplete="off">
                                            <datalist id="hold_issue_sku_datalist"></datalist>
                                            <div class="mt-1 d-none" id="hold_issue_sku_image_wrap">
                                                <img src="" alt="SKU Image" id="hold_issue_sku_image"
                                                    class="sku-image-preview">
                                            </div>
                                        </div>
                                        <div style="display:none;">
                                            <input type="number" class="form-control sku-entry-qty" id="hold_issue_qty"
                                                name="qty" value="0" readonly>
                                        </div>
                                        <div class="col-4">
                                            <label for="hold_issue_order_qty" class="form-label">QTY</label>
                                            <input type="number" class="form-control sku-entry-order-qty"
                                                id="hold_issue_order_qty" name="order_qty" min="0" step="1"
                                                placeholder="Qty">
                                        </div>
                                        <div style="display:none;">
                                            <input type="text" class="form-control sku-entry-parent"
                                                id="hold_issue_parent" name="parent" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            @if ($ngExtras)
                            <div class="{{ $ngLoss ? 'col-sm-6 col-lg-3' : 'col-sm-6 col-lg-4' }}">
                                <label for="hold_issue_order_number" class="form-label">Order Number</label>
                                <input type="text" class="form-control" id="hold_issue_order_number"
                                    name="order_number" placeholder="Enter order number">
                            </div>
                            @elseif ($ngOrderId)
                            <div class="col-sm-6 col-lg-4">
                                <label for="hold_issue_order_number" class="form-label">{{ $orderIdFieldLabel ?? 'Order ID' }}</label>
                                <input type="text" class="form-control" id="hold_issue_order_number"
                                    name="order_number" placeholder="Enter order ID">
                            </div>
                            @endif
                            <div class="{{ $ngLoss ? 'col-7 col-sm-4 col-lg-3' : (($ngExtras || $ngOrderId) ? 'col-sm-6 col-lg-4' : 'col-12 col-lg-6') }}">
                                <label for="hold_issue_marketplace_1" class="form-label">MKT</label>
                                <input type="text" class="form-control" id="hold_issue_marketplace_1"
                                    name="marketplace_1" list="hold_issue_marketplace_datalist"
                                    placeholder="Select Marketplace">
                                <datalist id="hold_issue_marketplace_datalist">
                                    @foreach ($marketplaces ?? collect() as $marketplace)
                                        <option value="{{ $marketplace }}"></option>
                                    @endforeach
                                </datalist>
                            </div>
                            @if ($ngExtras && !$ngLoss)
                            <input type="hidden" id="hold_issue_total_loss" name="total_loss" value="">
                            @elseif ($ngLoss)
                            <div class="col-5 col-sm-2 col-lg-2">
                                <label for="hold_issue_total_loss" class="form-label">Loss $</label>
                                <input type="number" class="form-control" id="hold_issue_total_loss"
                                    name="total_loss" step="0.01" placeholder="0.00">
                            </div>
                            @endif
                            @if ($ngExtras)
                            <div class="col-12" id="extra-sku-rows-container"></div>
                            @endif
                            </div>
                        </section>

                        <div class="ai-ng-col">
                        <section class="ai-ng-card ai-ng-issue">
                            <div class="ai-ng-head"><span><i class="bi bi-exclamation-diamond"></i>Issue</span></div>
                            <div class="row g-2">
                            <div class="col-12">
                                <label for="hold_issue_what_happened" class="form-label">Issue?</label>
                                <input type="text" class="form-control" id="hold_issue_what_happened"
                                    name="what_happened" maxlength="100" placeholder="e.g. 0 Stock, Damaged">
                            </div>
                            </div>
                        </section>

                        <section class="ai-ng-card ai-ng-action">
                            <div class="ai-ng-head"><span><i class="bi bi-lightning-charge"></i>Action</span></div>
                            <div class="row g-2">
                            <div class="{{ ($hideActionRemark ?? false) ? 'col-12' : 'col-sm-6' }}">
                                <label for="hold_issue_action_1" class="form-label">Action</label>
                                <input type="text" class="form-control" id="hold_issue_action_1" name="action_1"
                                    list="hold_issue_action_datalist" placeholder="Type or select action..."
                                    autocomplete="off">
                                <datalist id="hold_issue_action_datalist">
                                    <option value="Offer Customer Alterntive / Updgrade"></option>
                                    <option value="Upgraded + Stock Alternate"></option>
                                    <option value="Alternate Sent + Stock Alternate"></option>
                                    <option value="Sent Wrong Item + Stock Outgoing"></option>
                                    <option value="Cancelled"></option>
                                    <option value="Refund"></option>
                                    <option value="RTS"></option>
                                    <option value="NA"></option>
                                    <option value="Other"></option>
                                </datalist>
                            </div>
                            @if ($hideActionRemark ?? false)
                            <input type="hidden" id="hold_issue_action_1_remark" name="action_1_remark" value="">
                            @else
                            <div class="col-sm-6" id="action1RemarkWrap">
                                <label for="hold_issue_action_1_remark" class="form-label">Action Remark
                                    <span id="action1RemarkRequiredStar" class="text-danger d-none"
                                        aria-hidden="true">*</span></label>
                                <input type="text" class="form-control" id="hold_issue_action_1_remark"
                                    name="action_1_remark" placeholder="Write action remark...">
                            </div>
                            @endif
                            @if ($ngShipOnlyRepl)
                            <div class="col-12">
                                <label for="hold_issue_replacement_tracking" class="form-label">Replacement Tracking Number</label>
                                <input type="text" class="form-control" id="hold_issue_replacement_tracking"
                                    name="replacement_tracking" maxlength="50" placeholder="Optional tracking number">
                            </div>
                            @endif
                            </div>
                        </section>

                        @if ($ngExtras)
                        <section class="ai-ng-card ai-ng-img">
                            <div class="ai-ng-head"><span><i class="bi bi-images"></i>Images</span><small class="ai-ng-hint" title="Attach screenshots or image files. You can also paste an image from the clipboard (Ctrl/Cmd+V) while this dialog is focused — it fills Image 1, then Image 2.">Paste with Ctrl/Cmd+V</small></div>
                            <div class="row g-2">
                            <div class="col-sm-6">
                                <label for="hold_issue_image_1" class="form-label">Image 1</label>
                                <input type="file" accept="image/*" class="form-control" id="hold_issue_image_1"
                                    autocomplete="off">
                                <div id="hold_issue_image_1_existing" class="mt-1 d-none small"></div>
                            </div>
                            <div class="col-sm-6">
                                <label for="hold_issue_image_2" class="form-label">Image 2</label>
                                <input type="file" accept="image/*" class="form-control" id="hold_issue_image_2"
                                    autocomplete="off">
                                <div id="hold_issue_image_2_existing" class="mt-1 d-none small"></div>
                            </div>
                            </div>
                        </section>
                        @elseif ($ngLinks)
                        <section class="ai-ng-card ai-ng-img">
                            <div class="ai-ng-head"><span><i class="bi bi-images"></i>Images</span><small class="ai-ng-hint">From All Issues</small></div>
                            <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label">Image 1</label>
                                <div id="hold_issue_image_1_view" class="small text-muted">—</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Image 2</label>
                                <div id="hold_issue_image_2_view" class="small text-muted">—</div>
                            </div>
                            </div>
                        </section>
                        @endif
                        </div>

                        <div class="ai-ng-col">
                        @php($ngAmp = ($claimAmountsInModal ?? false) && ($showAmpUsdColumn ?? false))
                        @php($ngRec = ($claimAmountsInModal ?? false) && ($showAmtRecColumn ?? false))
                        @php($ngClaimNote = ($showClaimableRemarkColumn ?? false) && ($claimableRemarkInModal ?? false))
                        @php($ngClaims = $ngAmp || $ngRec || $ngClaimNote)
                        @php($ngCausePair = $ngClaims || ($ngDept && !$ngShipOnlyRepl))
                        @unless ($ngShipOnlyRepl)
                        <section class="ai-ng-card ai-ng-ship">
                            <div class="ai-ng-head"><span><i class="bi bi-truck"></i>Shipping</span>@if ($ngLinkReadOnly)<small class="ai-ng-hint">Tracking ID &amp; Link from All Issues</small>@endif</div>
                            <div class="row g-2">
                            @if ($showCarrierColumn ?? false)
                            <div class="col-sm-4">
                                <label for="hold_issue_issue_carrier" class="form-label">Carrier</label>
                                <select class="form-select" id="hold_issue_issue_carrier" name="issue_carrier">
                                    <option value="">— Select carrier —</option>
                                    <option value="USPS">USPS</option>
                                    <option value="FEDEX">FEDEX</option>
                                    <option value="GOFO">GOFO</option>
                                    <option value="UPS">UPS</option>
                                </select>
                            </div>
                            @endif
                            @if ($ngLinks)
                            <div class="{{ ($showCarrierColumn ?? false) ? 'col-sm-8' : 'col-sm-6' }}">
                                <label for="hold_issue_tracking_number" class="form-label">Tracking ID</label>
                                <input type="text" class="form-control" id="hold_issue_tracking_number"
                                    name="tracking_number" maxlength="50" placeholder="Tracking ID for this claim"
                                    @if ($ngLinkReadOnly) readonly data-always-readonly="1" @endif>
                            </div>
                            @endif
                            <div class="col-sm-6">
                                <label for="hold_issue_replacement_tracking" class="form-label">Replacement Tracking Number</label>
                                <input type="text" class="form-control" id="hold_issue_replacement_tracking"
                                    name="replacement_tracking" maxlength="50" placeholder="Optional tracking number">
                            </div>
                            @if ($ngLinks)
                            <div class="{{ ($showCarrierColumn ?? false) ? 'col-sm-6' : 'col-12' }}">
                                <label for="hold_issue_issue_link" class="form-label">Link</label>
                                <input type="text" class="form-control" id="hold_issue_issue_link"
                                    name="issue_link" maxlength="500"
                                    placeholder="https://… or paste any reference URL" autocomplete="off"
                                    inputmode="url"
                                    @if ($ngLinkReadOnly) readonly data-always-readonly="1" @endif>
                            </div>
                            @endif
                            </div>
                        </section>
                        @endunless

                        @if ($ngClaims)
                        <section class="ai-ng-card ai-ng-claim">
                            <div class="ai-ng-head"><span><i class="bi bi-cash-coin"></i>Claim</span></div>
                            <div class="row g-2">
                            @if ($ngAmp)
                            <div class="col-6 d-none" id="hold_issue_amp_usd_wrap">
                                <label for="hold_issue_amp_usd" class="form-label">AMT $</label>
                                <input type="text" class="form-control" id="hold_issue_amp_usd" maxlength="6"
                                    inputmode="text" autocomplete="off" placeholder="Claim amount">
                            </div>
                            @endif
                            @if ($ngRec)
                            <div class="col-6 d-none" id="hold_issue_amt_rec_wrap">
                                <label for="hold_issue_amt_rec" class="form-label">Amt Rec</label>
                                <input type="text" class="form-control" id="hold_issue_amt_rec" maxlength="6"
                                    inputmode="text" autocomplete="off" placeholder="Amount received">
                            </div>
                            @endif
                            @if ($ngClaimNote)
                            <div class="col-12 d-none" id="hold_issue_claimable_remark_wrap">
                                <label for="hold_issue_claimable_remark" class="form-label">Notes
                                    <span class="text-muted small fw-normal">(why not claimable, 50 words max)</span></label>
                                <textarea class="form-control" id="hold_issue_claimable_remark" rows="2"
                                    placeholder="Why not claimable?" aria-label="Not claimable reason"></textarea>
                                <div class="text-end small text-muted" id="hold_issue_claimable_remark_count">0/50</div>
                            </div>
                            @endif
                            </div>
                        </section>
                        </div>
                        @endif

                        <section class="ai-ng-card ai-ng-cause {{ $ngClaims ? 'ai-ng-wide' : '' }}">
                            <div class="ai-ng-head"><span><i class="bi bi-search"></i>{{ $ngDept ? 'Cause & Owner' : 'Root Cause' }}</span><small class="ai-ng-edit-hint">{{ $ngLoss ? 'Edit these fields or Loss $' : 'Only root cause fields can be edited' }}</small></div>
                            <div class="row g-2">
                            @if (!($hideDepartmentFieldInModal ?? false))
                                <div class="col-12">
                                    <label for="hold_issue_department" class="form-label">Department <span
                                            class="text-danger">*</span></label>
                                    @if (!empty($lockedDepartment ?? null))
                                        <input type="hidden" name="department[]" value="{{ $lockedDepartment }}">
                                    @endif
                                    @if (empty($lockedDepartment ?? null))
                                        <div class="dropdown qc-dept-multiselect" id="hold_issue_department_ui">
                                            <button
                                                class="form-select text-start d-flex align-items-center justify-content-between"
                                                type="button" id="hold_issue_department_toggle" title="Click to select one or more departments."
                                                data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                                aria-expanded="false">
                                                <span id="hold_issue_department_label"
                                                    class="text-truncate text-muted">Select department(s)</span>
                                            </button>
                                            <div class="dropdown-menu p-2 w-100" id="hold_issue_department_menu"
                                                style="max-height:240px;overflow:auto;"></div>
                                        </div>
                                    @endif
                                    <select
                                        class="form-select @if (empty($lockedDepartment ?? null)) d-none @endif"
                                        id="hold_issue_department"
                                        @if (empty($lockedDepartment ?? null)) name="department[]" multiple size="5" @else disabled aria-readonly="true" @endif>
                                        <option value="Dispatch" @selected(!empty($lockedDepartment ?? null))>Dispatch</option>
                                        <option value="Shipping">Shipping</option>
                                        <option value="Listing">Listing</option>
                                        <option value="Label">Label</option>
                                        {{-- Display labels for carrier departments; `value=` stays the
                                             same so saved rows and department filters continue to match. --}}
                                        <option value="Carrier">Carrier Claims</option>
                                        <option value="Carrier Issue">Carrier Scan Issue</option>
                                        <option value="Customer Care">Customer Care</option>
                                        <option value="Pricing">Pricing</option>
                                        <option value="QC">QC</option>
                                        <option value="Packaging">Packaging</option>
                                        <option value="Chargeback">Chargeback</option>
                                        <option value="Orders on Hold">Orders on Hold</option>
                                        <option value="Mapping / Software">Mapping / Software</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>

                                <div class="col-12 d-none" id="departmentOtherNoteWrap">
                                    <label for="hold_issue_department_other_note" class="form-label">
                                        Other — Responsible Dept Notes <span class="text-danger">*</span>
                                    </label>
                                    <textarea class="form-control" id="hold_issue_department_other_note"
                                        name="department_other_note" rows="2" maxlength="255"
                                        placeholder="Describe the special case / responsible dept..."></textarea>
                                    <div class="form-text text-end small">
                                        <span id="departmentOtherNoteCharCount">0</span> / 255
                                    </div>
                                </div>
                            @endif
                            <div class="{{ $ngCausePair ? 'col-sm-6' : 'col-12' }}">
                                <label for="hold_issue_text" class="form-label">Root Cause Found
                                    @if ($requireRootCauseFound ?? true)
                                        <span class="text-danger">*</span>
                                    @endif
                                </label>
                                <input type="text" class="form-control" id="hold_issue_text" name="issue"
                                    list="hold_issue_root_cause_found_datalist" placeholder="Type or select root cause..."
                                    autocomplete="off" @if ($requireRootCauseFound ?? true) required @endif>
                                <datalist id="hold_issue_root_cause_found_datalist"></datalist>
                            </div>
                            <div class="col-12 d-none {{ $ngCausePair ? 'order-1' : '' }}" id="rootCauseRemarkWrap">
                                <label for="hold_issue_remark" class="form-label">Root Cause Remark <span
                                        class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="hold_issue_remark" name="issue_remark"
                                    placeholder="Write remark for Other">
                            </div>
                            <div class="{{ $ngCausePair ? 'col-sm-6' : 'col-12' }}">
                                <label for="hold_issue_c_action_1" class="form-label">Root Cause Fixed</label>
                                <input type="text" class="form-control" id="hold_issue_c_action_1" name="c_action_1"
                                    list="hold_issue_root_cause_fixed_datalist" placeholder="Type or select fix..."
                                    autocomplete="off">
                                <datalist id="hold_issue_root_cause_fixed_datalist"></datalist>
                            </div>
                            <div class="col-12 d-none {{ $ngCausePair ? 'order-2' : '' }}" id="cAction1RemarkWrap">
                                <label for="hold_issue_c_action_1_remark" class="form-label">Root Cause Fixed Remark <span
                                        class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="hold_issue_c_action_1_remark"
                                    name="c_action_1_remark" placeholder="Write remark for Other">
                            </div>
                            </div>
                        </section>
                        @unless ($ngClaims)
                        </div>
                        @endunless

                        @if (!($hideRootCauseAndInstructionsCtnColumns ?? false))
                        <section class="ai-ng-card ai-ng-wide ai-ng-pack">
                            <div class="ai-ng-head"><span><i class="bi bi-clipboard-check"></i>Packaging &amp; QC Enhance</span></div>
                            <div class="row g-2">
                            <div class="col-lg-4">
                                <label for="hold_issue_ctn_pkg" class="form-label">CTN Pkg</label>
                                <input type="hidden" id="hold_issue_product_master_id" value="">
                                <input type="text" class="form-control" id="hold_issue_ctn_pkg"
                                    name="ctn_pkg" maxlength="100"
                                    placeholder="CTN packaging instructions (max 100)"
                                    autocomplete="off" title="">
                            </div>
                            <div class="col-lg-8">
                                <label for="hold_issue_instruction_pkg" class="form-label">Instruction PKG</label>
                                <textarea class="form-control" id="hold_issue_instruction_pkg"
                                    name="instruction_pkg" rows="1" maxlength="2000"
                                    placeholder="Item packaging instructions (max 2000)"
                                    autocomplete="off" title=""></textarea>
                            </div>
                            <div class="col-sm-4">
                                <label for="hold_issue_qc_enhance_issue" class="form-label">QC Enhance — Issue</label>
                                <input type="text" class="form-control" id="hold_issue_qc_enhance_issue"
                                    name="qc_enhance_issue" maxlength="2000"
                                    placeholder="Issue (from Quality Enhance)"
                                    autocomplete="off" title="">
                            </div>
                            <div class="col-sm-4">
                                <label for="hold_issue_qc_enhance_action_req" class="form-label">QC Enhance — Action Req</label>
                                <input type="text" class="form-control" id="hold_issue_qc_enhance_action_req"
                                    name="qc_enhance_action_req" maxlength="2000"
                                    placeholder="Action required"
                                    autocomplete="off" title="">
                            </div>
                            <div class="col-sm-4">
                                <label for="hold_issue_qc_enhance_status_remark" class="form-label">QC Enhance — Status Remark</label>
                                <input type="text" class="form-control" id="hold_issue_qc_enhance_status_remark"
                                    name="qc_enhance_status_remark" maxlength="2000"
                                    placeholder="Status / remark"
                                    autocomplete="off" title="">
                            </div>
                            </div>
                        </section>
                        @endif
                        </div>
@endif
