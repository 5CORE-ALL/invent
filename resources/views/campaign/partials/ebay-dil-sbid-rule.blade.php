@php
    $dilSbidAccount = $account ?? 'eBay';
    $dilSbidListingWise = ! empty($listingWise);
    $dilSbidUnit = $dilSbidListingWise ? 'listing' : 'SKU';
    $dilSbidUnits = $dilSbidListingWise ? 'listings' : 'SKUs';
    $dilSbidEsCeiling = in_array($dilSbidAccount, ['eBay 1', 'eBay 2'], true);
    // GPFT % table (eBay 1 only). Adds its S Bid to the sum like Views / CVR / Sold / Std NPFT %.
    $dilSbidGpft = ! empty($gpft);
    $dilSbidParts = $dilSbidGpft
        ? 'Dil + Views + CVR + eBay Sold + Std NPFT % + GPFT %'
        : 'Dil + Views + CVR + eBay Sold + Std NPFT %';
@endphp
@if(($part ?? 'modal') === 'modal' && ! empty($extended))
@php
    $dsbTables = [
        'views' => ['title' => 'Views', 'hint' => 'eBay views, L30. Each range adds its S Bid.'],
        'cvr' => ['title' => 'CVR %', 'hint' => 'CVR L30 % = eBay L30 sold ÷ Views × 100. Each range adds its S Bid.'],
        'sold' => ['title' => 'eBay Sold', 'hint' => 'eBay L30 units sold. Each range adds its S Bid.'],
        'npft' => ['title' => 'Std NPFT %', 'hint' => 'Std NPFT % from /lmp-overall: ((Std Prc × 0.70 − ship − LP) ÷ Std Prc) × 100. Needs a Std Prc. Each range adds its S Bid.'],
    ];
    if ($dilSbidGpft) {
        $dsbTables['gpft'] = ['title' => 'GPFT %', 'hint' => 'GPFT % = the GPFT% column: ((eBay Prc × take-home − ship − LP) ÷ eBay Prc) × 100. Needs an eBay Prc. Below 0 is outside every range. Each range adds its S Bid.'];
    }
@endphp
<div class="modal fade is-off dsb-ext" id="dilSbidRuleModal" tabindex="-1" aria-labelledby="dilSbidRuleModalLabel" aria-hidden="true">
    <style>
        #dilSbidRuleModal .modal-dialog { width: calc(100vw - 1.25rem); max-width: calc(100vw - 1.25rem); height: calc(100vh - 1.25rem); max-height: calc(100vh - 1.25rem); margin: 0.625rem auto; }
        #dilSbidRuleModal .modal-content { height: 100%; max-height: 100%; border: 0; border-radius: 16px; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18); }
        #dilSbidRuleModal .modal-header { background: #fff; border-bottom: 1px solid #e8eef5; padding: 12px 18px; }
        #dilSbidRuleModal .modal-title { font-weight: 700; color: #0f172a; }
        #dilSbidRuleModal .modal-body { background: #f4f7fb; padding: 14px 16px 16px; }
        #dilSbidRuleModal .modal-footer { background: #fff; border-top: 1px solid #e8eef5; }
        #dilSbidRuleModal input[type=number]::-webkit-inner-spin-button,
        #dilSbidRuleModal input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        #dilSbidRuleModal input[type=number] { -moz-appearance: textfield; appearance: textfield; }
        #dilSbidRuleModal.is-off .dsb-cols { opacity: 0.55; }
        .dil-sbid-switch .form-check-input { width: 2.4em; height: 1.25em; cursor: pointer; }
        .dil-sbid-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-left: 6px; vertical-align: middle; }
        .dil-sbid-badge { display: inline-block; min-width: 60px; text-align: center; font-weight: 700; font-size: 11px; padding: 4px 6px; border-radius: 8px; }
        .dil-sbid-es { background: #cff4fc; color: #055160; }
        #dilSbidRuleModal .dsb-sub { color: #64748b; font-size: 12px; margin-top: 2px; }
        #dilSbidRuleModal .dsb-notes { color: #64748b; font-size: 12px; margin: 0 0 12px; padding-left: 1.1rem; }
        #dilSbidRuleModal .modal-body { overflow-x: auto; }
        #dilSbidRuleModal .dsb-cols { display: grid; grid-template-columns: repeat({{ $dilSbidGpft ? 9 : 8 }}, minmax(0, 1fr)); gap: 8px; align-items: stretch; width: 100%; min-width: {{ $dilSbidGpft ? 1620 : 1440 }}px; }
        #dilSbidRuleModal .dsb-col { min-width: 0; display: flex; flex-direction: column; border: 1px solid #e6edf5; border-radius: 12px; padding: 8px; background: #fff; }
        #dilSbidRuleModal .dsb-col-sum { border-color: #b6d4fe; box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.08); }
        #dilSbidRuleModal .dsb-title { font-weight: 700; font-size: 13px; margin-bottom: 8px; color: #0f172a; }
        #dilSbidRuleModal .dsb-canvas { position: relative; width: 100%; height: 120px; }
        #dilSbidRuleModal .dsb-canvas canvas { display: block; width: 100% !important; height: 120px !important; }
        #dilSbidRuleModal .dsb-legend { width: 100%; font-size: 11px; margin: 6px 0; color: #334155; }
        #dilSbidRuleModal .dsb-leg-row { display: grid; grid-template-columns: 8px minmax(0, 1fr) auto auto; gap: 4px; align-items: center; padding: 1px 0; }
        #dilSbidRuleModal .dsb-leg-row > span:nth-child(2) { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #dilSbidRuleModal .dsb-swatch { width: 8px; height: 8px; border-radius: 50%; }
        #dilSbidRuleModal .dsb-leg-pct { color: #94a3b8; min-width: 2rem; text-align: right; }
        #dilSbidRuleModal .dsb-col .table { font-size: 11px; margin-bottom: 0; }
        #dilSbidRuleModal .dsb-col .table th, #dilSbidRuleModal .dsb-col .table td { padding: 3px 2px; vertical-align: middle; }
        #dilSbidRuleModal .dsb-col .table thead th { background: #e7f1fb; color: #1e3a5f; font-size: 9px; letter-spacing: 0.02em; text-transform: uppercase; font-weight: 600; text-align: center; }
        #dilSbidRuleModal .dsb-input { width: 100%; min-width: 0; max-width: 44px; margin: 0 auto; text-align: center; font-weight: 600; font-size: 12px; height: 24px; padding: 0 2px; border-radius: 6px; }
        #dilSbidRuleModal td.text-end .dsb-input { margin-right: 0; margin-left: auto; }
        #dilSbidRuleModal .dsb-count { font-weight: 700; text-align: center; white-space: nowrap; }
        #dilSbidRuleModal .dsb-count .dil-sbid-dot { margin-left: 3px; }
        #dilSbidRuleModal .dsb-hist-dot { display: inline-block; width: 9px; height: 9px; min-width: 9px; padding: 0; margin-left: 4px; border: 0; border-radius: 50%; vertical-align: middle; cursor: pointer; background: #9ca3af; }
        #dilSbidRuleModal .dsb-hist-dot.up { background: #22c55e; }
        #dilSbidRuleModal .dsb-hist-dot.down { background: #ef4444; }
        #dilSbidRuleModal .dsb-hist-dot:hover { transform: scale(1.35); }
        #dilSbidRuleModal .dsb-add { margin-top: 6px; width: 100%; border-radius: 8px; border-style: dashed; font-weight: 600; font-size: 12px; padding: 2px 4px; }
        #dilSbidRuleModal .dsb-del { width: 18px; height: 18px; padding: 0; line-height: 1; border-radius: 5px; font-size: 12px; }
        #dilSbidRuleModal .dil-sbid-badge { min-width: 0; width: 44px; font-size: 9px; padding: 3px 0; }
        #dilSbidRuleModal .dsb-sum-total td { font-weight: 700; background: #eef5ff; }
        #dil-sbid-cvr-table .dil-sbid-cvr-input,
        #dil-sbid-view-table .dil-sbid-view-input { width: 100%; max-width: 40px; display: inline-block; padding: 0 2px; }
        #dilSbidRuleModal .dsb-cap { display: flex; align-items: center; gap: 6px; white-space: nowrap; color: #334155; font-size: 12px; font-weight: 600; }
        #dilSbidRuleModal .dsb-cap-input { width: 52px; height: 28px; padding: 0 4px; font-weight: 700; text-align: center; }
    </style>
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fs-6 mb-0" id="dilSbidRuleModalLabel">
                        <i class="fas fa-percent me-2 text-primary"></i>Dil vs SBid
                        <span class="badge bg-secondary ms-2" style="font-size:11px;">{{ $dilSbidAccount }} only</span>
                    </h5>
                    <div class="dsb-sub">S Bid = {{ $dilSbidParts }}, then CVR up / down, then L30 View up / down, then @if($dilSbidEsCeiling) the Min cap. A bid above ES Bid uses ES Bid. @else the Min / Max cap. @endif The last card shows the sum that fills the S BID column.</div>
                </div>
                <div class="dsb-cap ms-3 me-2" title="{{ $dilSbidEsCeiling ? 'The final S Bid never goes below Min. When it is above this listing’s ES Bid, ES Bid is used.' : 'The final S Bid never goes below Min or above Max. eBay only accepts 2–100.' }}">
                    <label class="mb-0" for="dil-sbid-cap-min">Min</label>
                    <input type="number" min="2" max="100" step="0.1" class="form-control form-control-sm dsb-cap-input" id="dil-sbid-cap-min" value="2">
                    @unless($dilSbidEsCeiling)
                    <label class="mb-0" for="dil-sbid-cap-max">Max</label>
                    <input type="number" min="2" max="100" step="0.1" class="form-control form-control-sm dsb-cap-input" id="dil-sbid-cap-max" value="100">
                    @endunless
                </div>
                <div class="form-check form-switch dil-sbid-switch mb-0 me-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="dil-sbid-enabled">
                    <label class="form-check-label small fw-semibold" for="dil-sbid-enabled" id="dil-sbid-enabled-label">Off</label>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small mb-2" id="dil-sbid-mode-note">Off. S Bid is not changed.</p>
                <ul class="dsb-notes">
                    <li>@if($dilSbidListingWise)
                        Count is unique eBay listings (one variation item_id). Dil is family Dil: round(Σ OV L30 sold ÷ Σ Inventory × 100).
                    @else
                        Count is unique SKUs. Dil is CP Master Dil: round(OV L30 sold ÷ Inventory × 100).
                    @endif
                    Inventory 0 and missing data are not counted. First matching range wins in every table. A range that starts where the one above ended is exclusive on From. The last range is open at the top.</li>
                    <li><strong>Dil 0–0</strong> is {{ $dilSbidUnits }} with OV L30 sold = 0. Every Dil slab, including 0–0, uses the S Bid you type. {{ $dilSbidGpft ? 'Views, CVR, eBay Sold, Std NPFT % and GPFT %' : 'Views, CVR, eBay Sold and Std NPFT %' }} each <strong>add</strong> the S Bid of the range the {{ $dilSbidUnit }} falls in. A negative value subtracts. A {{ $dilSbidUnit }} outside every range adds 0.</li>
                    <li>New tables start at 0, so nothing changes until you type an S Bid. L30 View up / down uses the same arrow as the L30 View column (L7 pace vs L30 pace). Its Adj starts at 0. The final bid is rounded to 0.1 and @if($dilSbidEsCeiling) kept at or above Min. When it is above this listing's ES Bid, ES Bid is used. eBay only accepts 2–100. @else kept between the Min and Max caps (those caps cannot go outside 2 and 100, which eBay accepts). @endif</li>
                    <li>Views, CVR and eBay Sold use <code>ebay_metrics</code> L30, same as the server push.
                    @if($dilSbidListingWise)
                        Variation SKUs that share an item_id are summed, then one S Bid is pushed and pulled on that parent listing. C Bid is shown on the parent row and every SKU under that listing.
                    @endif
                    Std NPFT % needs a Std Prc, taken from the Sku Link LMP group when the SKU has none.
                    @if($dilSbidGpft)
                        GPFT % is the GPFT% column ((eBay Prc × take-home − ship − LP) ÷ eBay Prc). The slabs start at 0–10 and the last one is open at the top (> 50). A negative GPFT % or a SKU with no eBay Prc is outside every slab and adds 0.
                    @endif</li>
                    <li>Saved for {{ $dilSbidAccount }} only. eBay 1, eBay 2 and eBay 3 each keep their own tables. They push the new S Bid on their own when the rules change the bid. The switch must be On.</li>
                </ul>
                <div class="dsb-cols">
                    <div class="dsb-col">
                        <div class="dsb-title" title="CP Master Dil. Each slab uses the S Bid you type.">Dil</div>
                        <div class="dsb-canvas"><canvas id="dil-sbid-chart-dil"></canvas></div>
                        <div class="dsb-legend" id="dil-sbid-leg-dil"></div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0" id="dil-sbid-table">
                                <thead>
                                    <tr>
                                        <th class="text-center">From</th>
                                        <th class="text-center">To</th>
                                        <th class="text-center" title="Unique SKUs. 0–0 is OV L30 sold = 0 with Inventory.">Count</th>
                                        <th class="text-end">S Bid</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="dil-sbid-tbody"></tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary dsb-add" id="dil-sbid-add-btn"><i class="fas fa-plus me-1"></i>Add slab</button>
                    </div>
                    @foreach($dsbTables as $dsbKey => $dsbInfo)
                    <div class="dsb-col">
                        <div class="dsb-title" title="{{ $dsbInfo['hint'] }}">{{ $dsbInfo['title'] }}</div>
                        <div class="dsb-canvas"><canvas id="dil-sbid-chart-{{ $dsbKey }}"></canvas></div>
                        <div class="dsb-legend" id="dil-sbid-leg-{{ $dsbKey }}"></div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-center">From</th>
                                        <th class="text-center">To</th>
                                        <th class="text-center" title="Unique SKUs in this range.">Count</th>
                                        <th class="text-end">S Bid</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody class="dil-sbid-x-tbody" id="dil-sbid-x-tbody-{{ $dsbKey }}" data-table="{{ $dsbKey }}"></tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary dsb-add dil-sbid-x-add" data-table="{{ $dsbKey }}"><i class="fas fa-plus me-1"></i>Add range</button>
                    </div>
                    @endforeach
                    <div class="dsb-col">
                        <div class="dsb-title" title="Adjusts the summed S Bid. Down = CVR below the threshold and the arrow is down (CVR L30 under CVR L60). Up = CVR above the threshold and the arrow is up. Flat arrows are left alone.">CVR up / down</div>
                        <div class="dsb-canvas"><canvas id="dil-sbid-chart-over"></canvas></div>
                        <div class="dsb-legend" id="dil-sbid-leg-over"></div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0" id="dil-sbid-cvr-table">
                                <thead>
                                    <tr>
                                        <th>When</th>
                                        <th class="text-center">CVR%</th>
                                        <th class="text-end">Adj S Bid</th>
                                        <th class="text-center" title="Unique SKUs. Down: CVR below the threshold and a down arrow. Up: CVR above the threshold and an up arrow.">Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr data-cvr-dir="down">
                                        <td>Down</td>
                                        <td class="text-center">&lt; <input type="number" min="0" step="0.1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-down-lt" value="7"></td>
                                        <td class="text-end"><input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-down-adj" value="-10"></td>
                                        <td class="dsb-count"><span id="dil-sbid-cvr-down-count">0</span></td>
                                    </tr>
                                    <tr data-cvr-dir="up">
                                        <td>Up</td>
                                        <td class="text-center">&gt; <input type="number" min="0" step="0.1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-up-gt" value="10"></td>
                                        <td class="text-end"><input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-up-adj" value="10"></td>
                                        <td class="dsb-count"><span id="dil-sbid-cvr-up-count">0</span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex gap-1 mt-auto pt-2">
                            <button type="button" class="btn btn-sm btn-outline-primary dsb-add flex-fill mt-0" id="dil-sbid-cvr-add-down" title="Add a Down range. The lowest threshold CVR is under wins."><i class="fas fa-plus me-1"></i>Down range</button>
                            <button type="button" class="btn btn-sm btn-outline-primary dsb-add flex-fill mt-0" id="dil-sbid-cvr-add-up" title="Add an Up range. The highest threshold CVR is over wins."><i class="fas fa-plus me-1"></i>Up range</button>
                        </div>
                    </div>
                    <div class="dsb-col">
                        <div class="dsb-title" title="Adjusts the S Bid after the CVR overlay. Down = L30 views below the threshold and the L30 View arrow is down (L7 pace under L30 pace). Up = L30 views above the threshold and the arrow is up. Flat arrows are left alone.">L30 View up / down</div>
                        <div class="dsb-canvas"><canvas id="dil-sbid-chart-viewover"></canvas></div>
                        <div class="dsb-legend" id="dil-sbid-leg-viewover"></div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0" id="dil-sbid-view-table">
                                <thead>
                                    <tr>
                                        <th>When</th>
                                        <th class="text-center">Views</th>
                                        <th class="text-end">Adj S Bid</th>
                                        <th class="text-center" title="Unique SKUs. Down: L30 views below the threshold and a down arrow. Up: L30 views above the threshold and an up arrow.">Count</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr data-view-dir="down">
                                        <td>Down</td>
                                        <td class="text-center">&lt; <input type="number" min="0" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-down-lt" value="30"></td>
                                        <td class="text-end"><input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-down-adj" value="0"></td>
                                        <td class="dsb-count"><span id="dil-sbid-view-down-count">0</span></td>
                                    </tr>
                                    <tr data-view-dir="up">
                                        <td>Up</td>
                                        <td class="text-center">&gt; <input type="number" min="0" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-up-gt" value="30"></td>
                                        <td class="text-end"><input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-up-adj" value="0"></td>
                                        <td class="dsb-count"><span id="dil-sbid-view-up-count">0</span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex gap-1 mt-auto pt-2">
                            <button type="button" class="btn btn-sm btn-outline-primary dsb-add flex-fill mt-0" id="dil-sbid-view-add-down" title="Add a Down range. The lowest threshold L30 views is under wins."><i class="fas fa-plus me-1"></i>Down range</button>
                            <button type="button" class="btn btn-sm btn-outline-primary dsb-add flex-fill mt-0" id="dil-sbid-view-add-up" title="Add an Up range. The highest threshold L30 views is over wins."><i class="fas fa-plus me-1"></i>Up range</button>
                        </div>
                    </div>
                    <div class="dsb-col dsb-col-sum">
                        <div class="dsb-title" title="{{ $dilSbidParts }}. This sum, after the CVR up / down adjustment, fills the S BID column.">Sum S Bid</div>
                        <div class="dsb-canvas"><canvas id="dil-sbid-chart-sum"></canvas></div>
                        <div class="dsb-legend" id="dil-sbid-leg-sum"></div>
                        <div class="table-responsive" style="max-height: 260px; overflow-y: auto;">
                            <table class="table table-sm table-bordered align-middle mb-0" id="dil-sbid-sum-table">
                                <thead style="position: sticky; top: 0; z-index: 1;">
                                    <tr>
                                        <th title="Final S Bid, rounded to a whole number.">Bid</th>
                                        <th class="text-center" title="Unique SKUs with this final S Bid.">Count</th>
                                        <th class="text-end" title="Share of SKUs that have an S Bid.">%</th>
                                    </tr>
                                </thead>
                                <tbody id="dil-sbid-sum-tbody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <p class="small text-danger mb-0 mt-2 d-none" id="dil-sbid-err"></p>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <span class="small text-muted" id="dil-sbid-status"></span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-warning text-dark dil-sbid-push-btn" title="Push the saved Dil vs SBid rule to listings on this page.">
                        <i class="fas fa-cloud-upload-alt me-1"></i>Push SBID
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="dil-sbid-apply-btn">
                        <i class="fas fa-save me-1"></i>Save and Apply
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@elseif(($part ?? 'modal') === 'modal')
<div class="modal fade is-off" id="dilSbidRuleModal" tabindex="-1" aria-labelledby="dilSbidRuleModalLabel" aria-hidden="true">
    <style>
        #dilSbidRuleModal .modal-dialog { max-width: 760px; }
        #dil-sbid-cvr-table .dil-sbid-cvr-input,
        #dil-sbid-view-table .dil-sbid-view-input { width: 88px; display: inline-block; }
        #dil-sbid-table thead th { background: #e7f1fb; color: #1e3a5f; font-weight: 600; }
        #dilSbidRuleModal input[type=number]::-webkit-inner-spin-button,
        #dilSbidRuleModal input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        #dilSbidRuleModal input[type=number] { -moz-appearance: textfield; appearance: textfield; }
        #dil-sbid-table .form-control { border-radius: 0.55rem; }
        #dilSbidRuleModal.is-off #dil-sbid-table { opacity: 0.55; }
        .dil-sbid-switch .form-check-input { width: 2.4em; height: 1.25em; cursor: pointer; }
        .dil-sbid-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-left: 6px; vertical-align: middle; }
        .dil-sbid-badge { display: inline-block; min-width: 72px; text-align: center; font-weight: 700; font-size: 12px; padding: 4px 8px; border-radius: 8px; }
        .dil-sbid-es { background: #cff4fc; color: #055160; }
        .dil-sbid-off { background: #f8d7da; color: #842029; }
        #dilSbidRuleModal .dsb-cap { display: flex; align-items: center; gap: 6px; white-space: nowrap; color: #334155; font-size: 12px; font-weight: 600; }
        #dilSbidRuleModal .dsb-cap-input { width: 56px; height: 28px; padding: 0 4px; font-weight: 700; text-align: center; }
    </style>
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="dilSbidRuleModalLabel">
                    <i class="fas fa-percent me-2 text-primary"></i>Dil vs SBid
                    <span class="badge bg-secondary ms-2" style="font-size:11px;">{{ $dilSbidAccount }} only</span>
                </h5>
                <div class="dsb-cap ms-auto me-2" title="{{ $dilSbidEsCeiling ? 'The final S Bid never goes below Min. When it is above this listing’s ES Bid, ES Bid is used.' : 'The final S Bid never goes below Min or above Max. eBay only accepts 2–100.' }}">
                    <label class="mb-0 small" for="dil-sbid-cap-min">Min</label>
                    <input type="number" min="2" max="100" step="0.1" class="form-control form-control-sm dsb-cap-input" id="dil-sbid-cap-min" value="2">
                    @unless($dilSbidEsCeiling)
                    <label class="mb-0 small" for="dil-sbid-cap-max">Max</label>
                    <input type="number" min="2" max="100" step="0.1" class="form-control form-control-sm dsb-cap-input" id="dil-sbid-cap-max" value="100">
                    @endunless
                </div>
                <div class="form-check form-switch dil-sbid-switch mb-0 me-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="dil-sbid-enabled">
                    <label class="form-check-label small fw-semibold" for="dil-sbid-enabled" id="dil-sbid-enabled-label">Off</label>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small mb-2" id="dil-sbid-mode-note">Off. S Bid is not changed.</p>
                <ul class="small text-muted mb-3 ps-3">
                    <li>Count is unique SKUs. Dil is CP Master Dil: round(OV L30 sold ÷ Inventory × 100). Inventory 0 and missing data are not counted. First matching slab wins.</li>
                    <li><strong>0–0</strong> is SKUs with <strong>OV L30 sold = 0</strong>.</li>
                    <li>Every slab, including 0–0, uses the <strong>S Bid %</strong> you type on that row.</li>
                    <li><strong>CVR overlay</strong> then adjusts that S Bid, same as Sprc Dil. Down = CVR is below the threshold and the arrow is down (CVR L30 under CVR L60). Up = CVR is above the threshold and the arrow is up. Flat arrows are left alone.</li>
                    <li><strong>L30 View overlay</strong> then adjusts that S Bid. Down = L30 views below the threshold and the L30 View arrow is down (L7 pace under L30 pace). Up = L30 views above the threshold and the arrow is up. Adj starts at 0.</li>
                    @if($dilSbidEsCeiling)
                    <li><strong>Min</strong> then keeps a real S Bid at or above that floor. When the bid is above this listing's <strong>ES Bid</strong>, ES Bid is used. eBay only accepts 2–100. A SKU with no S Bid stays blank.</li>
                    @else
                    <li><strong>Min / Max</strong> then keep a real S Bid inside that range. They cannot go outside 2 and 100, which eBay accepts. A SKU with no S Bid stays blank.</li>
                    @endif
                    <li>Saved for {{ $dilSbidAccount }} only. eBay, eBay 2, and eBay 3 each keep their own slabs.</li>
                    <li>eBay 1 and eBay 2 push the new S Bid on their own when Dil or CVR changes the bid. The switch must be On. eBay 3 stays manual.</li>
                </ul>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0" id="dil-sbid-table">
                        <thead>
                            <tr>
                                <th class="text-center" style="width:110px;">From</th>
                                <th class="text-center" style="width:110px;">To</th>
                                <th class="text-center" style="width:90px;" title="Unique SKUs. 0–0 is OV L30 sold = 0 with Inventory. Each ad for that SKU uses the same slab.">Count</th>
                                <th class="text-end" style="width:140px;">S Bid</th>
                                <th style="width:36px;"></th>
                            </tr>
                        </thead>
                        <tbody id="dil-sbid-tbody"></tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="dil-sbid-add-btn">
                    <i class="fas fa-plus me-1"></i>Add slab
                </button>
                <div class="fw-semibold small mt-3 mb-1">CVR overlay — S Bid</div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0" id="dil-sbid-cvr-table">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th class="text-center">CVR%</th>
                                <th class="text-end">Adj S Bid</th>
                                <th class="text-center" style="width:80px;" title="Unique SKUs. Down: CVR below the threshold and a down arrow. Up: CVR above the threshold and an up arrow.">Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Down</td>
                                <td class="text-center">
                                    &lt;
                                    <input type="number" min="0" step="0.1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-down-lt" value="7">
                                </td>
                                <td class="text-end">
                                    <input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-down-adj" value="-10">
                                </td>
                                <td class="text-center fw-semibold"><span id="dil-sbid-cvr-down-count">0</span></td>
                            </tr>
                            <tr>
                                <td>Up</td>
                                <td class="text-center">
                                    &gt;
                                    <input type="number" min="0" step="0.1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-up-gt" value="10">
                                </td>
                                <td class="text-end">
                                    <input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-cvr-input" id="dil-sbid-cvr-up-adj" value="10">
                                </td>
                                <td class="text-center fw-semibold"><span id="dil-sbid-cvr-up-count">0</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="fw-semibold small mt-3 mb-1">L30 View overlay — S Bid</div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0" id="dil-sbid-view-table">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th class="text-center">Views</th>
                                <th class="text-end">Adj S Bid</th>
                                <th class="text-center" style="width:80px;" title="Unique SKUs. Down: L30 views below the threshold and a down arrow. Up: L30 views above the threshold and an up arrow.">Count</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Down</td>
                                <td class="text-center">
                                    &lt;
                                    <input type="number" min="0" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-down-lt" value="30">
                                </td>
                                <td class="text-end">
                                    <input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-down-adj" value="0">
                                </td>
                                <td class="text-center fw-semibold"><span id="dil-sbid-view-down-count">0</span></td>
                            </tr>
                            <tr>
                                <td>Up</td>
                                <td class="text-center">
                                    &gt;
                                    <input type="number" min="0" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-up-gt" value="30">
                                </td>
                                <td class="text-end">
                                    <input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-view-input" id="dil-sbid-view-up-adj" value="0">
                                </td>
                                <td class="text-center fw-semibold"><span id="dil-sbid-view-up-count">0</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="small text-danger mb-0 mt-2 d-none" id="dil-sbid-err"></p>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <span class="small text-muted" id="dil-sbid-status"></span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-warning text-dark dil-sbid-push-btn" title="Push the saved Dil vs SBid rule to listings on this page.">
                        <i class="fas fa-cloud-upload-alt me-1"></i>Push SBID
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="dil-sbid-apply-btn">
                        <i class="fas fa-save me-1"></i>Save and Apply
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@elseif(($part ?? 'modal') === 'button')
@if(! empty($iconOnly))
<button type="button" class="btn btn-sm btn-warning text-dark pricing-filter-item dil-sbid-push-btn" data-icon-only="1"
    title="Push SBID: push the saved Dil vs SBid rule to listings on this page. Same push as auto-push after Dil / views / CVR change." aria-label="Push SBID">
    <i class="fas fa-cloud-upload-alt"></i>
</button>
@else
<button type="button" class="btn btn-sm btn-warning text-dark pricing-filter-item dil-sbid-push-btn"
    title="Push the saved Dil vs SBid rule to listings on this page. Same push as auto-push after Dil / views / CVR change.">
    <i class="fas fa-cloud-upload-alt me-1"></i>Push SBID
</button>
@endif
@else
const DIL_SBID_GET_URL = @json($getUrl);
const DIL_SBID_SAVE_URL = @json($saveUrl);
const DIL_SBID_APPLY_URL = @json($applyUrl);
const DIL_SBID_DEFAULTS = @json(\App\Support\DilVsSbidRule::defaultSlabs());
const DIL_SBID_CVR_DEFAULTS = @json(\App\Support\DilVsSbidRule::defaultCvr());
const DIL_SBID_VIEW_DEFAULTS = @json(\App\Support\DilVsSbidRule::defaultViewOver());
const DIL_SBID_CAP_DEFAULTS = @json(\App\Support\DilVsSbidRule::defaultCap());
const DIL_SBID_ES_CEILING = @json($dilSbidEsCeiling);
const DIL_SBID_CAP_NOTE = DIL_SBID_ES_CEILING ? 'the Min cap. A bid above ES Bid uses that ES Bid' : 'the Min / Max cap';
const DIL_SBID_COLORS = ['#6f42c1','#3b82f6','#14b8a6','#22c55e','#84cc16','#eab308','#f59e0b','#ea580c','#dc3545','#e83e8c','#7c3aed','#0ea5e9'];
let currentDilSbidSlabs = DIL_SBID_DEFAULTS.map(function(s) { return Object.assign({}, s); });
let currentDilSbidCvr = Object.assign({}, DIL_SBID_CVR_DEFAULTS);
let currentDilSbidView = Object.assign({}, DIL_SBID_VIEW_DEFAULTS);
let currentDilSbidCap = Object.assign({}, DIL_SBID_CAP_DEFAULTS);
var dilSbidEnabled = false;
let dilSbidSaveTimer = null;

// Extended mode (eBay 1 analytics): Views, CVR, eBay Sold and Std NPFT % tables add to the Dil bid.
const DIL_SBID_EXT = @json((bool) ($extended ?? false));
const DIL_SBID_LISTING_WISE = @json((bool) ($listingWise ?? false));
// Daily slab-count history (dot next to each Count + click for a chart). Only pages that pass urls use it (eBay 3).
const DIL_SBID_COUNT_HIST = @json($countHistory ?? null);
const DIL_SBID_TABLE_DEFAULTS = @json(\App\Support\DilVsSbidRule::defaultTables());
// GPFT % table: eBay 1 only. Other accounts keep their saved GPFT table untouched.
const DIL_SBID_GPFT = @json($dilSbidGpft);
const DIL_SBID_EXT_KEYS = DIL_SBID_GPFT ? ['views', 'cvr', 'sold', 'npft', 'gpft'] : ['views', 'cvr', 'sold', 'npft'];
const DIL_SBID_EXT_LABELS = { views: 'Views', cvr: 'CVR', sold: 'eBay Sold', npft: 'Std NPFT', gpft: 'GPFT' };
const DIL_SBID_EXT_STEP = { views: 100, cvr: 5, sold: 10, npft: 10, gpft: 10 };
const DIL_SBID_SUM_COLORS = { dil: '#6f42c1', views: '#3b82f6', cvr: '#14b8a6', sold: '#f59e0b', npft: '#e83e8c', gpft: '#84cc16', sum: '#0d6efd' };
const DIL_SBID_PARTS_TXT = DIL_SBID_GPFT ? 'Dil, Views, CVR, eBay Sold, Std NPFT % and GPFT %' : 'Dil, Views, CVR, eBay Sold and Std NPFT %';
const DIL_SBID_EXTRA_TXT = DIL_SBID_GPFT ? 'Views, CVR, eBay Sold, Std NPFT % and GPFT %' : 'Views, CVR, eBay Sold and Std NPFT %';
const DIL_SBID_SUM_TXT = DIL_SBID_GPFT ? 'Dil + Views + CVR + eBay Sold + Std NPFT % + GPFT %' : 'Dil + Views + CVR + eBay Sold + Std NPFT %';
function dilSbidCloneTables(src) {
    const out = {};
    DIL_SBID_EXT_KEYS.forEach(function(key) {
        const rows = (src && Array.isArray(src[key])) ? src[key] : DIL_SBID_TABLE_DEFAULTS[key];
        out[key] = rows.map(function(r) {
            const bid = parseFloat(r.bid);
            return { min: parseFloat(r.min) || 0, max: parseFloat(r.max) || 0, bid: isFinite(bid) ? bid : 0 };
        });
    });
    return out;
}
let currentDilSbidTables = dilSbidCloneTables(null);
let dilSbidRepaintTimer = null;
const dilSbidCharts = {};

function dilSbidRefreshGrid() {
    dilSbidClearListingCache();
    if (typeof table !== 'undefined' && table && table.redraw) table.redraw(true);
    if (typeof ebayPaintForcePush === 'function') ebayPaintForcePush();
}

function campaignSbid(row) {
    return dilSbidOfRow(row);
}
let dilSbidRollupMemo = {};
let dilSbidListingKeyFn = null;
let dilSbidListingKeySrc = null;
let dilSbidKidsByListing = null;
let dilSbidParentByName = null;
let dilSbidParentCount = 0;
let dilSbidKidsByParent = null;
let dilSbidParentSourceMemo = {};
function dilSbidClearListingCache() {
    dilSbidRollupMemo = {};
    dilSbidListingKeyFn = null;
    dilSbidListingKeySrc = null;
    dilSbidKidsByListing = null;
    dilSbidParentByName = null;
    dilSbidParentCount = 0;
    dilSbidKidsByParent = null;
    dilSbidParentSourceMemo = {};
}
function dilSbidIsParentRow(row) {
    if (!row) return false;
    if (row.is_parent_summary || row.is_parent_row || row.is_parent) return true;
    if (typeof isEbay2TabulatorParentRow === 'function') return isEbay2TabulatorParentRow(row);
    const sku = String(row['(Child) sku'] || row.SKU || row.sku || row.resolved_sku || '').toUpperCase();
    return sku.indexOf('PARENT') !== -1;
}
function dilSbidParentName(row) {
    if (!row) return '';
    const sku = String(row['(Child) sku'] || row.SKU || row.sku || row.resolved_sku || '').trim();
    if (sku.toUpperCase().indexOf('PARENT') !== -1) {
        const fromSku = sku.replace(/^PARENT\s+/i, '').trim();
        if (fromSku) return fromSku.toUpperCase();
    }
    const parent = String(row.Parent || row.parent || '').replace(/^PARENT\s+/i, '').trim();
    return parent ? parent.toUpperCase() : '';
}
function dilSbidParentIndex() {
    if (dilSbidParentByName) return dilSbidParentByName;
    const map = {};
    dilSbidRows().forEach(function(d) {
        if (!dilSbidIsParentRow(d)) return;
        const name = dilSbidParentName(d);
        if (name && !map[name]) map[name] = d;
    });
    dilSbidParentByName = map;
    dilSbidParentCount = 0;
    for (const k in map) {
        if (Object.prototype.hasOwnProperty.call(map, k)) dilSbidParentCount++;
    }
    return map;
}
function dilSbidParentFor(row) {
    if (!DIL_SBID_LISTING_WISE || !row || row._dilSbidRolled) return null;
    const map = dilSbidParentIndex();
    if (!dilSbidParentCount) return null;
    if (dilSbidIsParentRow(row)) return row;
    const name = dilSbidParentName(row);
    return name ? (map[name] || null) : null;
}
function dilSbidNum(v) {
    const n = parseFloat(v);
    return isFinite(n) ? n : 0;
}
function dilSbidKidsOfParent(name) {
    if (!name) return [];
    if (!dilSbidKidsByParent) {
        const map = {};
        dilSbidRows().forEach(function(d) {
            if (!d || dilSbidIsParentRow(d)) return;
            const key = dilSbidParentName(d);
            if (!key) return;
            if (!map[key]) map[key] = [];
            map[key].push(d);
        });
        dilSbidKidsByParent = map;
    }
    return dilSbidKidsByParent[name] || [];
}
function dilSbidAsParentSource(parent) {
    const name = dilSbidParentName(parent);
    if (name && dilSbidParentSourceMemo[name]) return dilSbidParentSourceMemo[name];
    const kids = dilSbidKidsOfParent(name);
    const list = kids.length ? kids : (parent ? [parent] : []);
    let inv = 0, qty = 0, views = 0, l30 = 0, l60 = 0, l7 = 0, stock = 0;
    let clicks = 0, spend = 0, sales = 0;
    let stdSum = 0, stdN = 0, lpSum = 0, shipSum = 0, costN = 0;
    list.forEach(function(d) {
        inv += dilSbidNum(d.INV != null && d.INV !== '' ? d.INV : d.shopify_inv);
        qty += dilSbidNum(d.L30 != null && d.L30 !== '' ? d.L30 : d.shopify_qty);
        views += dilSbidNum(d.views);
        l7 += dilSbidNum(d.l7_views);
        stock += dilSbidNum(d['E Stock']);
        clicks += dilSbidNum(d.rpt_clicks);
        spend += dilSbidNum(d.rpt_spend);
        sales += dilSbidNum(d.rpt_sales);
        l30 += dilSbidNum(d['eBay L30'] != null && d['eBay L30'] !== '' ? d['eBay L30'] : d.ebay_l30);
        l60 += dilSbidNum(d['eBay L60'] != null && d['eBay L60'] !== '' ? d['eBay L60'] : d.ebay_l60);
        const std = parseFloat(d.STANDARD_PRICE);
        if (std > 0) {
            stdSum += std;
            stdN++;
            const lp = parseFloat(d.LP_productmaster);
            const ship = parseFloat(d.Ship_productmaster) || 0;
            if (isFinite(lp) && lp > 0) {
                lpSum += lp;
                shipSum += ship;
                costN++;
            }
        }
    });
    const cvr = views > 0 ? (l30 / views) * 100 : 0;
    const cvr60 = views > 0 ? (l60 / views) * 100 : 0;
    const source = Object.assign({}, parent, {
        _dilSbidRolled: true,
        INV: inv,
        L30: qty,
        ov_l30: qty,
        shopify_inv: inv,
        shopify_qty: qty,
        views: views,
        l7_views: l7,
        'E Stock': stock,
        'eBay L30': l30,
        'eBay L60': l60,
        metric_ebay_l30: l30,
        metric_ebay_l60: l60,
        SCVR: cvr,
        CVR_60: cvr60,
        rpt_clicks: clicks,
        rpt_spend: spend,
        rpt_sales: sales,
        STANDARD_PRICE: stdN ? (stdSum / stdN) : parent.STANDARD_PRICE,
        LP_productmaster: costN ? (lpSum / costN) : parent.LP_productmaster,
        Ship_productmaster: costN ? (shipSum / costN) : parent.Ship_productmaster
    });
    delete source.std_npft;
    if (name) dilSbidParentSourceMemo[name] = source;
    return source;
}
function dilSbidIsChildRow(row) {
    if (typeof chPromoIsChildRow === 'function') return chPromoIsChildRow(row);
    if (typeof isEbay2TabulatorParentRow === 'function' && isEbay2TabulatorParentRow(row)) return false;
    return !!dilSbidSkuKey(row);
}
function dilSbidChildRows() {
    return dilSbidRows().filter(dilSbidIsChildRow);
}
function dilSbidListingKeyer() {
    const src = dilSbidRows();
    if (dilSbidListingKeyFn && dilSbidListingKeySrc === src) return dilSbidListingKeyFn;
    dilSbidListingKeySrc = src;
    if (typeof chPromoVariationKeyFn === 'function') {
        dilSbidListingKeyFn = chPromoVariationKeyFn(src);
    } else {
        dilSbidListingKeyFn = function(d) {
            const itemId = String((d && (d.listing_id || d.eBay_item_id || d.item_id || d.ebay_item_id)) || '').trim();
            return (itemId && itemId !== '0') ? ('item:' + itemId) : '';
        };
    }
    return dilSbidListingKeyFn;
}
function dilSbidListingKey(row) {
    if (!row) return '';
    return String(dilSbidListingKeyer()(row) || '');
}
function dilSbidUnitKey(row) {
    const parent = dilSbidParentFor(row);
    if (parent) {
        const name = dilSbidParentName(parent);
        if (name) return 'parent:' + name;
    }
    return DIL_SBID_LISTING_WISE ? dilSbidListingKey(row) : dilSbidSkuKey(row);
}
function dilSbidKidsFor(listingKey) {
    if (!dilSbidKidsByListing) {
        const rows = dilSbidRows();
        const fallbackKey = function(d) {
            const itemId = String((d && (d.listing_id || d.eBay_item_id || d.item_id || d.ebay_item_id)) || '').trim();
            return (itemId && itemId !== '0') ? ('item:' + itemId) : '';
        };
        // Build the key function once for this snapshot. Calling it through
        // dilSbidListingKey() would copy the whole table again for every row.
        dilSbidListingKeySrc = rows;
        if (typeof chPromoVariationKeyFn === 'function') {
            dilSbidListingKeyFn = chPromoVariationKeyFn(rows);
        } else if (!dilSbidListingKeyFn) {
            dilSbidListingKeyFn = fallbackKey;
        }
        const keyFn = dilSbidListingKeyFn || fallbackKey;
        const map = {};
        rows.forEach(function(d) {
            if (!dilSbidIsChildRow(d)) return;
            const key = String(keyFn(d) || '');
            if (!key) return;
            if (!map[key]) map[key] = [];
            map[key].push(d);
        });
        dilSbidKidsByListing = map;
    }
    return dilSbidKidsByListing[listingKey] || [];
}
function dilSbidRollupRow(listingKey) {
    if (!listingKey) return null;
    if (dilSbidRollupMemo[listingKey]) return dilSbidRollupMemo[listingKey];
    const kids = dilSbidKidsFor(listingKey);
    if (!kids.length) return null;
    let inv = 0, qty = 0, views = 0, l30 = 0, l60 = 0, l7 = 0;
    let stdSum = 0, stdN = 0, lpSum = 0, shipSum = 0, costN = 0;
    kids.forEach(function(d) {
        // INV / OV L30 are per SKU. Views / eBay sold / L7 are listing-level (copied onto each variation).
        inv += (typeof chPromoShopifyInv === 'function') ? chPromoShopifyInv(d) : (Number(d.INV) || Number(d.shopify_inv) || 0);
        qty += (typeof chPromoOvL30 === 'function') ? chPromoOvL30(d) : (Number(d.L30) || Number(d.shopify_qty) || 0);
        views = Math.max(views, parseFloat(d.views) || 0);
        const soldRaw = (d.metric_ebay_l30 != null && d.metric_ebay_l30 !== '') ? d.metric_ebay_l30 : d['eBay L30'];
        const l60Raw = (d.metric_ebay_l60 != null && d.metric_ebay_l60 !== '') ? d.metric_ebay_l60 : d['eBay L60'];
        l30 = Math.max(l30, parseFloat(soldRaw) || 0);
        l60 = Math.max(l60, parseFloat(l60Raw) || 0);
        l7 = Math.max(l7, parseFloat(d.l7_views) || 0);
        const std = parseFloat(d.STANDARD_PRICE);
        if (std > 0) {
            stdSum += std;
            stdN++;
            const lp = parseFloat(d.LP_productmaster);
            const ship = parseFloat(d.Ship_productmaster) || 0;
            if (isFinite(lp) && lp > 0) {
                lpSum += lp;
                shipSum += ship;
                costN++;
            }
        }
    });
    const first = kids[0];
    const rolled = Object.assign({}, first, {
        _dilSbidRolled: true,
        INV: inv,
        L30: qty,
        ov_l30: qty,
        shopify_inv: inv,
        shopify_qty: qty,
        views: views,
        metric_ebay_l30: l30,
        metric_ebay_l60: l60,
        'eBay L30': l30,
        'eBay L60': l60,
        l7_views: l7,
        STANDARD_PRICE: stdN ? (stdSum / stdN) : first.STANDARD_PRICE,
        LP_productmaster: costN ? (lpSum / costN) : first.LP_productmaster,
        Ship_productmaster: costN ? (shipSum / costN) : first.Ship_productmaster,
        listing_id: first.listing_id || first.eBay_item_id || first.item_id,
        eBay_item_id: first.eBay_item_id || first.listing_id || first.item_id
    });
    dilSbidRollupMemo[listingKey] = rolled;
    return rolled;
}
function dilSbidUnitRow(row) {
    if (row && row._dilSbidRolled) return row;
    const parent = dilSbidParentFor(row);
    if (parent) return dilSbidAsParentSource(parent);
    if (!DIL_SBID_LISTING_WISE) return row;
    const key = dilSbidListingKey(row);
    return key ? (dilSbidRollupRow(key) || row) : row;
}
function dilSbidPaintMode() {
    const on = !!dilSbidEnabled;
    const box = document.getElementById('dil-sbid-enabled');
    const label = document.getElementById('dil-sbid-enabled-label');
    const note = document.getElementById('dil-sbid-mode-note');
    const modal = document.getElementById('dilSbidRuleModal');
    if (box) box.checked = on;
    if (label) label.textContent = on ? 'On' : 'Off';
    if (note) {
        note.textContent = on
            ? (DIL_SBID_EXT
                ? (DIL_SBID_LISTING_WISE
                    ? ((dilSbidParentIndex(), dilSbidParentCount)
                        ? 'On. One S Bid per parent. ' + DIL_SBID_PARTS_TXT + ' come from the parent row, then CVR up / down, then L30 View up / down, then ' + DIL_SBID_CAP_NOTE + '. ' + (DIL_SBID_ES_CEILING ? 'When that bid is above a SKU\'s ES Bid, that SKU uses its ES Bid.' : 'Every SKU under that parent shows the same bid.')
                        : 'On. One S Bid per eBay listing: family ' + DIL_SBID_SUM_TXT + ', then CVR up / down, then L30 View up / down, then ' + DIL_SBID_CAP_NOTE + '. Variation SKUs that share an item_id get the same bid. Auto-push runs when Dil / views / CVR / inventory change, and every 30 minutes.')
                    : 'On. S Bid is the sum of ' + DIL_SBID_PARTS_TXT + ', then CVR up / down, then L30 View up / down, then ' + DIL_SBID_CAP_NOTE + '. Auto-push runs when Dil / views / CVR / inventory change, and every 30 minutes.')
                : 'On. S Bid uses these Dil slabs, then the CVR overlay, then the L30 View overlay, then ' + DIL_SBID_CAP_NOTE + '. Auto-push runs when Dil / views / CVR / inventory change, and every 30 minutes.')
            : 'Off. S Bid is not changed.';
        note.className = on ? 'small mb-2 text-success' : 'small mb-2 text-muted';
    }
    if (modal) modal.classList.toggle('is-off', !on);
}

function dilSbidMode(i) {
    return 'dynamic';
}
function dilSbidRound(n) {
    return Math.round((Number(n) || 0) * 100) / 100;
}
function dilSbidContains(dil, slab, prevMax, openTop) {
    const min = parseFloat(slab.min);
    const max = openTop ? Infinity : parseFloat(slab.max);
    if (!isFinite(min) || (!openTop && !isFinite(max))) return false;
    if (Math.abs(min) < 1e-7 && Math.abs(max) < 1e-7) return Math.abs(dil) < 1e-7;
    const sharesEdge = prevMax !== null && Math.abs(min - prevMax) < 0.0001;
    const loOk = sharesEdge ? dil > min : dil >= min;
    return loOk && dil <= max;
}
let dilSbidFlatSrc = null;
let dilSbidFlatLen = -1;
let dilSbidFlatOut = null;
/**
 * Pages with a parent / child tree (eBay 3) keep the SKUs under `_children`. Counts, charts and
 * the S Bid need every row, so walk the tree once per dataset. Flat pages (eBay 1, eBay 2) are returned as is.
 */
function dilSbidFlatten(src) {
    if (!Array.isArray(src)) return [];
    if (dilSbidFlatSrc === src && dilSbidFlatLen === src.length && dilSbidFlatOut) return dilSbidFlatOut;
    let tree = false;
    for (let i = 0; i < src.length; i++) {
        if (src[i] && Array.isArray(src[i]._children) && src[i]._children.length) { tree = true; break; }
    }
    let out = src;
    if (tree) {
        out = [];
        const walk = function(node) {
            if (!node) return;
            out.push(node);
            if (Array.isArray(node._children)) node._children.forEach(walk);
        };
        src.forEach(walk);
    }
    dilSbidFlatSrc = src;
    dilSbidFlatLen = src.length;
    dilSbidFlatOut = out;
    return out;
}
function dilSbidRows() {
    try {
        if (typeof allTableData !== 'undefined' && Array.isArray(allTableData) && allTableData.length) return dilSbidFlatten(allTableData);
        if (typeof table !== 'undefined' && table && typeof table.getData === 'function') return dilSbidFlatten(table.getData() || []);
    } catch (e) {}
    return [];
}
function dilSbidSkuKey(row) {
    if (!row) return '';
    if (row.sku_matched != null && row.sku_matched !== '') {
        if (!(row.sku_matched == 1 || row.sku_matched === true || row.sku_matched === '1')) return '';
        const sku = String(row.resolved_sku || row.sku || '').trim();
        if (!sku || sku.toUpperCase().indexOf('PARENT') !== -1) return '';
        return sku.toUpperCase();
    }
    if (typeof chPromoIsChildRow === 'function' && !chPromoIsChildRow(row)) return '';
    const child = String((typeof chPromoSku === 'function' ? chPromoSku(row) : (row['(Child) sku'] || row.sku || '')) || '').trim();
    if (!child || child.toUpperCase().indexOf('PARENT') !== -1) return '';
    return child.toUpperCase();
}
function dilSbidMetric(row) {
    if (row && row.sku_matched != null && row.sku_matched !== '') {
        const dil = (typeof dilValue === 'function') ? dilValue(row) : null;
        if (dil === null || !isFinite(dil)) return null;
        const raw = row.shopify_qty;
        if (raw === null || raw === undefined || raw === '') return dil;
        const ovl = Number(raw);
        if (!isFinite(ovl)) return dil;
        if (ovl === 0) return 0;
        if (dil === 0) {
            const inv = Number(row.shopify_inv);
            return inv > 0 ? (ovl / inv) * 100 : null;
        }
        return dil;
    }
    if (typeof chPromoShopifyInv === 'function' && typeof chPromoOvL30 === 'function') {
        const inv = chPromoShopifyInv(row);
        if (!(inv > 0)) return null;
        const ovl = chPromoOvL30(row);
        if (!(ovl > 0)) return 0;
        // Same Dil as the raw campaign page: round(OV L30 / Inv × 100). A sale that
        // rounds to 0% stays on the real ratio so it is not treated as 0 sold.
        const rounded = Math.round((ovl / inv) * 100);
        if (rounded === 0) return (ovl / inv) * 100;
        return rounded;
    }
    return null;
}
function dilSbidCvrNow() {
    const num = function(id, fallback) {
        const el = document.getElementById(id);
        const n = el ? parseFloat(el.value) : NaN;
        return isFinite(n) ? n : fallback;
    };
    const prev = currentDilSbidCvr || {};
    let downMore = Array.isArray(prev.down_more) ? prev.down_more : [];
    let upMore = Array.isArray(prev.up_more) ? prev.up_more : [];
    if (DIL_SBID_EXT) {
        // Extra ranges live in the table. It is the source while the modal is built.
        const readMore = function(dir, edgeKey) {
            const out = [];
            document.querySelectorAll('#dil-sbid-cvr-table tr.dil-sbid-cvr-x[data-dir="' + dir + '"]').forEach(function(tr) {
                const edge = parseFloat(tr.querySelector('.dil-sbid-cvr-x-edge').value);
                const adj = parseFloat(tr.querySelector('.dil-sbid-cvr-x-adj').value);
                const item = { adj: isFinite(adj) ? adj : 0 };
                item[edgeKey] = isFinite(edge) ? Math.max(0, edge) : 0;
                out.push(item);
            });
            return out;
        };
        downMore = readMore('down', 'lt');
        upMore = readMore('up', 'gt');
    }
    currentDilSbidCvr = {
        down_lt: Math.max(0, num('dil-sbid-cvr-down-lt', DIL_SBID_CVR_DEFAULTS.down_lt)),
        down_adj: num('dil-sbid-cvr-down-adj', DIL_SBID_CVR_DEFAULTS.down_adj),
        up_gt: Math.max(0, num('dil-sbid-cvr-up-gt', DIL_SBID_CVR_DEFAULTS.up_gt)),
        up_adj: num('dil-sbid-cvr-up-adj', DIL_SBID_CVR_DEFAULTS.up_adj),
        down_more: downMore,
        up_more: upMore
    };
    return currentDilSbidCvr;
}
function dilSbidPaintCvr() {
    const cfg = currentDilSbidCvr || DIL_SBID_CVR_DEFAULTS;
    const set = function(id, value) {
        const el = document.getElementById(id);
        if (el) el.value = value;
    };
    set('dil-sbid-cvr-down-lt', cfg.down_lt);
    set('dil-sbid-cvr-down-adj', cfg.down_adj);
    set('dil-sbid-cvr-up-gt', cfg.up_gt);
    set('dil-sbid-cvr-up-adj', cfg.up_adj);
    if (DIL_SBID_EXT) dilSbidCvrRenderMore();
}
/**
 * Down / Up ranges in match order. Several Down ranges: the lowest threshold CVR is under wins.
 * Several Up ranges: the highest threshold CVR is over wins. id -1 is the main row.
 */
function dilSbidCvrRules(cfg) {
    const down = [{ edge: parseFloat(cfg.down_lt), adj: parseFloat(cfg.down_adj) || 0, id: -1 }];
    (Array.isArray(cfg.down_more) ? cfg.down_more : []).forEach(function(r, i) {
        down.push({ edge: parseFloat(r.lt), adj: parseFloat(r.adj) || 0, id: i });
    });
    const up = [{ edge: parseFloat(cfg.up_gt), adj: parseFloat(cfg.up_adj) || 0, id: -1 }];
    (Array.isArray(cfg.up_more) ? cfg.up_more : []).forEach(function(r, i) {
        up.push({ edge: parseFloat(r.gt), adj: parseFloat(r.adj) || 0, id: i });
    });
    return {
        down: down.filter(function(r) { return isFinite(r.edge); }).sort(function(a, b) { return a.edge - b.edge; }),
        up: up.filter(function(r) { return isFinite(r.edge); }).sort(function(a, b) { return b.edge - a.edge; })
    };
}
/** The Down or Up range this CVR falls in, or null. */
function dilSbidCvrHit(parts, cfg) {
    if (!parts) return null;
    const trend = dilSbidCvrTrend(parts);
    const rules = dilSbidCvrRules(cfg);
    if (trend === 'down') {
        for (let i = 0; i < rules.down.length; i++) {
            if (parts.cvr < rules.down[i].edge) return { dir: 'down', rule: rules.down[i] };
        }
    } else if (trend === 'up') {
        for (let i = 0; i < rules.up.length; i++) {
            if (parts.cvr > rules.up[i].edge) return { dir: 'up', rule: rules.up[i] };
        }
    }
    return null;
}
function dilSbidCvrMoreRow(dir, idx, edge, adj) {
    const sign = dir === 'down' ? '&lt;' : '&gt;';
    return '<tr class="dil-sbid-cvr-x" data-dir="' + dir + '" data-idx="' + idx + '">'
        + '<td>' + (dir === 'down' ? 'Down' : 'Up') + ' <button type="button" class="btn btn-sm btn-outline-danger dsb-del dil-sbid-cvr-x-del" title="Remove range">&times;</button></td>'
        + '<td class="text-center">' + sign + ' <input type="number" min="0" step="0.1" class="form-control form-control-sm text-end dil-sbid-cvr-input dil-sbid-cvr-x-edge" value="' + dilSbidEsc(edge) + '"></td>'
        + '<td class="text-end"><input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-cvr-input dil-sbid-cvr-x-adj" value="' + dilSbidEsc(adj) + '"></td>'
        + '<td class="dsb-count"><span class="dil-sbid-cvr-x-count">0</span></td>'
        + '</tr>';
}
/** Rebuild the extra Down / Up rows under their main row. */
function dilSbidCvrRenderMore() {
    const table = document.getElementById('dil-sbid-cvr-table');
    if (!table) return;
    table.querySelectorAll('tr.dil-sbid-cvr-x').forEach(function(tr) { tr.remove(); });
    const cfg = currentDilSbidCvr || DIL_SBID_CVR_DEFAULTS;
    [['down', 'lt', cfg.down_more], ['up', 'gt', cfg.up_more]].forEach(function(spec) {
        const main = table.querySelector('tr[data-cvr-dir="' + spec[0] + '"]');
        if (!main) return;
        let anchor = main;
        (Array.isArray(spec[2]) ? spec[2] : []).forEach(function(item, i) {
            anchor.insertAdjacentHTML('afterend', dilSbidCvrMoreRow(spec[0], i, item[spec[1]], item.adj));
            anchor = anchor.nextElementSibling;
        });
    });
}
function dilSbidCvrAddMore(dir) {
    const cfg = dilSbidCvrNow();
    if (dir === 'down') {
        const edges = [cfg.down_lt].concat(cfg.down_more.map(function(r) { return r.lt; }));
        cfg.down_more.push({ lt: Math.max(0, dilSbidRound(Math.min.apply(null, edges) - 3)), adj: cfg.down_adj });
    } else {
        const edges = [cfg.up_gt].concat(cfg.up_more.map(function(r) { return r.gt; }));
        cfg.up_more.push({ gt: dilSbidRound(Math.max.apply(null, edges) + 5), adj: cfg.up_adj });
    }
    dilSbidCvrRenderMore();
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
}
function dilSbidCvrDeleteMore(tr) {
    if (!tr) return;
    tr.remove();
    dilSbidCvrNow();
    dilSbidCvrRenderMore();
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
}
function dilSbidCvrParts(row) {
    const views = parseFloat(row && row.views) || 0;
    if (!(views > 0)) return null;
    // Analytics rows carry an orders overlay on eBay L30. S Bid matches the raw
    // campaign page, which uses ebay_metrics L30 and L60.
    if (row && row.metric_ebay_l30 != null && row.metric_ebay_l30 !== '') {
        const l30 = parseFloat(row.metric_ebay_l30) || 0;
        const l60 = parseFloat(row.metric_ebay_l60 != null && row.metric_ebay_l60 !== '' ? row.metric_ebay_l60 : row.ebay_l60) || 0;
        return { cvr: (l30 / views) * 100, cvr60: (l60 / views) * 100 };
    }
    if (row && row['eBay L30'] != null) {
        const cvr = (row.SCVR != null && row.SCVR !== '') ? parseFloat(row.SCVR) : ((parseFloat(row['eBay L30']) || 0) / views) * 100;
        const cvr60 = (row.CVR_60 != null && row.CVR_60 !== '') ? parseFloat(row.CVR_60) : ((parseFloat(row['eBay L60']) || 0) / views) * 100;
        return { cvr: isFinite(cvr) ? cvr : 0, cvr60: isFinite(cvr60) ? cvr60 : 0 };
    }
    const l30 = parseFloat(row && row.ebay_l30) || 0;
    const l60 = parseFloat(row && row.ebay_l60) || 0;
    return { cvr: (l30 / views) * 100, cvr60: (l60 / views) * 100 };
}
function dilSbidCvrTrend(parts) {
    if (!parts) return 'flat';
    const tol = 0.1;
    if (parts.cvr === 0 || parts.cvr < parts.cvr60 - tol) return 'down';
    if (parts.cvr > parts.cvr60 + tol) return 'up';
    return 'flat';
}
function dilSbidApplyCvr(bid, row) {
    const cfg = currentDilSbidCvr || DIL_SBID_CVR_DEFAULTS;
    const parts = dilSbidCvrParts(row);
    const trend = dilSbidCvrTrend(parts);
    let adj = 0;
    let why = '';
    const hit = dilSbidCvrHit(parts, cfg);
    if (hit && hit.dir === 'down') {
        adj = hit.rule.adj;
        why = 'CVR Down < ' + hit.rule.edge + '% and down arrow';
    } else if (hit && hit.dir === 'up') {
        adj = hit.rule.adj;
        why = 'CVR Up > ' + hit.rule.edge + '% and up arrow';
    }
    let next = dilSbidRound(bid + adj);
    if (next < 0) next = 0;
    return { bid: next, adj: adj, why: why };
}
function dilSbidViewNow() {
    const num = function(id, fallback) {
        const el = document.getElementById(id);
        const n = el ? parseFloat(el.value) : NaN;
        return isFinite(n) ? n : fallback;
    };
    const prev = currentDilSbidView || {};
    let downMore = Array.isArray(prev.down_more) ? prev.down_more : [];
    let upMore = Array.isArray(prev.up_more) ? prev.up_more : [];
    if (DIL_SBID_EXT) {
        const readMore = function(dir, edgeKey) {
            const out = [];
            document.querySelectorAll('#dil-sbid-view-table tr.dil-sbid-view-x[data-dir="' + dir + '"]').forEach(function(tr) {
                const edge = parseFloat(tr.querySelector('.dil-sbid-view-x-edge').value);
                const adj = parseFloat(tr.querySelector('.dil-sbid-view-x-adj').value);
                const item = { adj: isFinite(adj) ? adj : 0 };
                item[edgeKey] = isFinite(edge) ? Math.max(0, edge) : 0;
                out.push(item);
            });
            return out;
        };
        downMore = readMore('down', 'lt');
        upMore = readMore('up', 'gt');
    }
    currentDilSbidView = {
        down_lt: Math.max(0, num('dil-sbid-view-down-lt', DIL_SBID_VIEW_DEFAULTS.down_lt)),
        down_adj: num('dil-sbid-view-down-adj', DIL_SBID_VIEW_DEFAULTS.down_adj),
        up_gt: Math.max(0, num('dil-sbid-view-up-gt', DIL_SBID_VIEW_DEFAULTS.up_gt)),
        up_adj: num('dil-sbid-view-up-adj', DIL_SBID_VIEW_DEFAULTS.up_adj),
        down_more: downMore,
        up_more: upMore
    };
    return currentDilSbidView;
}
function dilSbidPaintView() {
    const cfg = currentDilSbidView || DIL_SBID_VIEW_DEFAULTS;
    const set = function(id, value) {
        const el = document.getElementById(id);
        if (el) el.value = value;
    };
    set('dil-sbid-view-down-lt', cfg.down_lt);
    set('dil-sbid-view-down-adj', cfg.down_adj);
    set('dil-sbid-view-up-gt', cfg.up_gt);
    set('dil-sbid-view-up-adj', cfg.up_adj);
    if (DIL_SBID_EXT) dilSbidViewRenderMore();
}
function dilSbidViewParts(row) {
    const views = parseFloat(row && row.views) || 0;
    const l7 = parseFloat(row && row.l7_views) || 0;
    return { views: views, l7: l7 };
}
function dilSbidViewTrend(parts) {
    if (!parts) return 'flat';
    const l30Pace = parts.views / 30;
    const l7Pace = parts.l7 / 7;
    const tol = Math.max(0.05, l30Pace * 0.05);
    if (l7Pace > l30Pace + tol) return 'up';
    if (l7Pace < l30Pace - tol) return 'down';
    return 'flat';
}
function dilSbidViewRules(cfg) {
    const down = [{ edge: parseFloat(cfg.down_lt), adj: parseFloat(cfg.down_adj) || 0, id: -1 }];
    (Array.isArray(cfg.down_more) ? cfg.down_more : []).forEach(function(r, i) {
        down.push({ edge: parseFloat(r.lt), adj: parseFloat(r.adj) || 0, id: i });
    });
    const up = [{ edge: parseFloat(cfg.up_gt), adj: parseFloat(cfg.up_adj) || 0, id: -1 }];
    (Array.isArray(cfg.up_more) ? cfg.up_more : []).forEach(function(r, i) {
        up.push({ edge: parseFloat(r.gt), adj: parseFloat(r.adj) || 0, id: i });
    });
    return {
        down: down.filter(function(r) { return isFinite(r.edge); }).sort(function(a, b) { return a.edge - b.edge; }),
        up: up.filter(function(r) { return isFinite(r.edge); }).sort(function(a, b) { return b.edge - a.edge; })
    };
}
function dilSbidViewHit(parts, cfg) {
    if (!parts) return null;
    const trend = dilSbidViewTrend(parts);
    const rules = dilSbidViewRules(cfg);
    if (trend === 'down') {
        for (let i = 0; i < rules.down.length; i++) {
            if (parts.views < rules.down[i].edge) return { dir: 'down', rule: rules.down[i] };
        }
    } else if (trend === 'up') {
        for (let i = 0; i < rules.up.length; i++) {
            if (parts.views > rules.up[i].edge) return { dir: 'up', rule: rules.up[i] };
        }
    }
    return null;
}
function dilSbidViewMoreRow(dir, idx, edge, adj) {
    const sign = dir === 'down' ? '&lt;' : '&gt;';
    return '<tr class="dil-sbid-view-x" data-dir="' + dir + '" data-idx="' + idx + '">'
        + '<td>' + (dir === 'down' ? 'Down' : 'Up') + ' <button type="button" class="btn btn-sm btn-outline-danger dsb-del dil-sbid-view-x-del" title="Remove range">&times;</button></td>'
        + '<td class="text-center">' + sign + ' <input type="number" min="0" step="1" class="form-control form-control-sm text-end dil-sbid-view-input dil-sbid-view-x-edge" value="' + dilSbidEsc(edge) + '"></td>'
        + '<td class="text-end"><input type="number" step="1" class="form-control form-control-sm text-end dil-sbid-view-input dil-sbid-view-x-adj" value="' + dilSbidEsc(adj) + '"></td>'
        + '<td class="dsb-count"><span class="dil-sbid-view-x-count">0</span></td>'
        + '</tr>';
}
function dilSbidViewRenderMore() {
    const table = document.getElementById('dil-sbid-view-table');
    if (!table) return;
    table.querySelectorAll('tr.dil-sbid-view-x').forEach(function(tr) { tr.remove(); });
    const cfg = currentDilSbidView || DIL_SBID_VIEW_DEFAULTS;
    [['down', 'lt', cfg.down_more], ['up', 'gt', cfg.up_more]].forEach(function(spec) {
        const main = table.querySelector('tr[data-view-dir="' + spec[0] + '"]');
        if (!main) return;
        let anchor = main;
        (Array.isArray(spec[2]) ? spec[2] : []).forEach(function(item, i) {
            anchor.insertAdjacentHTML('afterend', dilSbidViewMoreRow(spec[0], i, item[spec[1]], item.adj));
            anchor = anchor.nextElementSibling;
        });
    });
}
function dilSbidViewAddMore(dir) {
    const cfg = dilSbidViewNow();
    if (dir === 'down') {
        const edges = [cfg.down_lt].concat(cfg.down_more.map(function(r) { return r.lt; }));
        cfg.down_more.push({ lt: Math.max(0, dilSbidRound(Math.min.apply(null, edges) - 10)), adj: cfg.down_adj });
    } else {
        const edges = [cfg.up_gt].concat(cfg.up_more.map(function(r) { return r.gt; }));
        cfg.up_more.push({ gt: dilSbidRound(Math.max.apply(null, edges) + 30), adj: cfg.up_adj });
    }
    dilSbidViewRenderMore();
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
}
function dilSbidViewDeleteMore(tr) {
    if (!tr) return;
    tr.remove();
    dilSbidViewNow();
    dilSbidViewRenderMore();
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
}
function dilSbidApplyView(bid, row) {
    const cfg = currentDilSbidView || DIL_SBID_VIEW_DEFAULTS;
    const parts = dilSbidViewParts(row);
    let adj = 0;
    let why = '';
    const hit = dilSbidViewHit(parts, cfg);
    if (hit && hit.dir === 'down') {
        adj = hit.rule.adj;
        why = 'L30 View Down < ' + hit.rule.edge + ' and down arrow';
    } else if (hit && hit.dir === 'up') {
        adj = hit.rule.adj;
        why = 'L30 View Up > ' + hit.rule.edge + ' and up arrow';
    }
    let next = dilSbidRound(bid + adj);
    if (next < 0) next = 0;
    return { bid: next, adj: adj, why: why };
}
function dilSbidBoundCap(n, fallback) {
    if (!isFinite(n)) return fallback;
    n = Math.round(n * 10) / 10;
    if (n < 2) n = 2;
    if (n > 100) n = 100;
    return n;
}
function dilSbidCapNow(writeBack) {
    const minEl = document.getElementById('dil-sbid-cap-min');
    const maxEl = document.getElementById('dil-sbid-cap-max');
    const fallbackMin = (currentDilSbidCap && currentDilSbidCap.min) || DIL_SBID_CAP_DEFAULTS.min;
    const fallbackMax = (currentDilSbidCap && currentDilSbidCap.max) || DIL_SBID_CAP_DEFAULTS.max;
    let min = dilSbidBoundCap(minEl ? parseFloat(minEl.value) : NaN, fallbackMin);
    let max = dilSbidBoundCap(maxEl ? parseFloat(maxEl.value) : NaN, fallbackMax);
    if (min > max) { const swap = min; min = max; max = swap; }
    currentDilSbidCap = { min: min, max: max };
    if (writeBack) {
        if (minEl) minEl.value = min;
        if (maxEl) maxEl.value = max;
    }
    return currentDilSbidCap;
}
function dilSbidPaintCap() {
    const cap = currentDilSbidCap || DIL_SBID_CAP_DEFAULTS;
    const minEl = document.getElementById('dil-sbid-cap-min');
    const maxEl = document.getElementById('dil-sbid-cap-max');
    if (minEl) minEl.value = cap.min;
    if (maxEl) maxEl.value = cap.max;
}
function dilSbidEsBid(row) {
    const n = parseFloat(row && row.ca_suggested_bid);
    if (!isFinite(n) || n <= 0) return 0;
    return Math.round(n * 10) / 10;
}
/** Keep a real S Bid at or above Min. 0 stays 0 so a missing bid is not invented.
 *  eBay 1 and eBay 2 have no Max: a bid above esBid uses that ES Bid. */
function dilSbidApplyCap(bid, esBid) {
    if (!(bid > 0)) return 0;
    const cap = currentDilSbidCap || DIL_SBID_CAP_DEFAULTS;
    const raw = Math.round((Number(bid) || 0) * 10) / 10;
    let next = raw;
    if (next < cap.min) next = cap.min;
    if (DIL_SBID_ES_CEILING) {
        const es = (isFinite(esBid) && esBid > 0) ? Math.round(esBid * 10) / 10 : 0;
        if (es > 0 && next > es) next = es;
        if (next > 100) next = 100;
        if (next > 0 && next < 2) next = 2;
        return next;
    }
    if (next > cap.max) next = cap.max;
    if (next < 2) next = 2;
    if (next > 100) next = 100;
    return next;
}
/** Dil slab part of the S Bid: the S Bid typed on the slab Dil falls in. */
function dilSbidDilPart(row, dil) {
    let prevMax = null;
    for (let i = 0; i < currentDilSbidSlabs.length; i++) {
        const slab = currentDilSbidSlabs[i];
        const openTop = i === currentDilSbidSlabs.length - 1;
        if (dilSbidContains(dil, slab, prevMax, openTop)) {
            const typed = parseFloat(slab.bid);
            if (!(isFinite(typed) && typed > 0)) {
                const range = dilSbidRound(parseFloat(slab.min)) + '–' + (openTop ? '∞' : dilSbidRound(parseFloat(slab.max)));
                return { bid: 0, color: '#6c757d', title: '', short: 'Slab 0', miss: 'Dil ' + dilSbidRound(dil) + '% is in the Dil slab ' + range + ', which has no S Bid typed. Type an S Bid % on that slab.' };
            }
            return { bid: typed, color: '#0d6efd', title: 'Dil ' + dilSbidRound(dil) + '% → S Bid ' + typed + '%', miss: '' };
        }
        prevMax = parseFloat(slab.max);
    }
    return { bid: 0, color: '#6c757d', title: '', short: 'No slab', miss: 'Dil ' + dilSbidRound(dil) + '% is not inside any Dil slab. Add a slab that covers it.' };
}
/** Index of the first range holding value. The last range is open at the top. -1 when none. */
function dilSbidIndexIn(slabs, value) {
    if (value === null || value === undefined || !isFinite(value)) return -1;
    let prevMax = null;
    for (let i = 0; i < slabs.length; i++) {
        if (dilSbidContains(value, slabs[i], prevMax, i === slabs.length - 1)) return i;
        prevMax = parseFloat(slabs[i].max);
    }
    return -1;
}
/** Std NPFT % as on /lmp-overall: ((Std × 0.70 − ship − LP) / Std) × 100, 2 decimals. Null without a Std Prc. */
function dilSbidStdNpft(row) {
    if (row && Object.prototype.hasOwnProperty.call(row, 'std_npft')) {
        if (row.std_npft === null || row.std_npft === '') return null;
        const preset = parseFloat(row.std_npft);
        return isFinite(preset) ? preset : null;
    }
    const std = parseFloat(row && row.STANDARD_PRICE);
    if (!(std > 0)) return null;
    const lp = parseFloat(row.LP_productmaster);
    const ship = parseFloat(row.Ship_productmaster) || 0;
    const lpVal = (isFinite(lp) && lp > 0) ? lp : 0;
    return Math.round((((std * 0.70 - ship - lpVal) / std) * 100) * 100) / 100;
}
/**
 * GPFT % of a row: the GPFT% column on the eBay 1 grid, or gpft_pct sent with the campaign rows.
 * Null when the row has no eBay price, so a SKU without a price is not counted in the 0–10 slab.
 */
function dilSbidGpft(row) {
    if (!row) return null;
    if (Object.prototype.hasOwnProperty.call(row, 'gpft_pct')) {
        if (row.gpft_pct === null || row.gpft_pct === '') return null;
        const preset = parseFloat(row.gpft_pct);
        return isFinite(preset) ? preset : null;
    }
    const price = parseFloat(row['eBay Price']);
    if (!(price > 0)) return null;
    const v = parseFloat(row['GPFT%']);
    return isFinite(v) ? v : null;
}
/** Value a row is looked up by in each extra table. Null = no data for that table. */
function dilSbidExtValue(key, row) {
    if (!row) return null;
    if (key === 'views') {
        const v = parseFloat(row.views);
        return isFinite(v) ? v : 0;
    }
    if (key === 'cvr') {
        const parts = dilSbidCvrParts(row);
        return parts ? parts.cvr : null;
    }
    if (key === 'sold') {
        // ebay_metrics L30, same as the server push (the E L30 column can prefer live orders).
        const raw = (row.metric_ebay_l30 != null && row.metric_ebay_l30 !== '') ? row.metric_ebay_l30
            : (row['eBay L30'] != null ? row['eBay L30'] : row.ebay_l30);
        const v = parseFloat(raw);
        return isFinite(v) ? v : 0;
    }
    if (key === 'npft') return dilSbidStdNpft(row);
    if (key === 'gpft') return dilSbidGpft(row);
    return null;
}
/** What each extra table adds for this row: { views: {value, idx, bid}, ... }. */
function dilSbidExtBids(row) {
    const out = {};
    DIL_SBID_EXT_KEYS.forEach(function(key) {
        const slabs = currentDilSbidTables[key] || [];
        const value = dilSbidExtValue(key, row);
        const idx = dilSbidIndexIn(slabs, value);
        const bid = idx >= 0 ? (parseFloat(slabs[idx].bid) || 0) : 0;
        out[key] = { value: value, idx: idx, bid: bid };
    });
    return out;
}
function dilSbidOfRow(row, esFrom) {
    const esRow = esFrom || row;
    if (row && !row._dilSbidRolled) {
        const parent = dilSbidParentFor(row);
        if (parent) return dilSbidOfRow(dilSbidAsParentSource(parent), esRow);
    }
    if (DIL_SBID_LISTING_WISE && row && !row._dilSbidRolled) {
        const key = dilSbidListingKey(row);
        if (!key) {
            return { bid: 0, color: '#6c757d', skip: true, off: false, short: 'No listing', title: 'No S Bid: this row has no eBay item_id, so it is not a listing bid.' };
        }
        const rolled = dilSbidRollupRow(key);
        if (!rolled) {
            return { bid: 0, color: '#6c757d', skip: true, off: false, short: 'No listing', title: 'No S Bid: no child SKUs share this eBay listing.' };
        }
        return dilSbidOfRow(rolled, esRow);
    }
    const dil = dilSbidMetric(row);
    if (dil === null || !isFinite(dil)) {
        const invRaw = (row && row.shopify_inv != null && row.shopify_inv !== '') ? row.shopify_inv : (row && row.INV);
        const inv = Number(invRaw);
        if (invRaw != null && invRaw !== '' && isFinite(inv) && inv <= 0) {
            return { bid: 0, color: '#6c757d', skip: true, off: false, short: 'Inv 0', title: 'No S Bid: inventory is 0, so Dil (OV L30 ÷ Inventory) cannot be worked out.' };
        }
        if (!dilSbidSkuKey(row)) {
            return { bid: 0, color: '#6c757d', skip: true, off: false, short: 'No SKU', title: 'No S Bid: this row is a parent or has no matched child SKU.' };
        }
        return { bid: 0, color: '#6c757d', skip: true, off: false, short: 'No Dil', title: 'No S Bid: CP Master Dil is missing for this SKU (no inventory or OV L30 data).' };
    }
    const part = dilSbidDilPart(row, dil);
    const extra = DIL_SBID_EXT ? dilSbidExtBids(row) : null;
    let extraSum = 0;
    const bits = [];
    if (extra) {
        DIL_SBID_EXT_KEYS.forEach(function(key) {
            const b = extra[key].bid;
            if (!b) return;
            extraSum += b;
            bits.push(DIL_SBID_EXT_LABELS[key] + ' ' + (b > 0 ? '+' : '') + dilSbidRound(b));
        });
    }
    const base = dilSbidRound(part.bid + extraSum);
    if (!(base > 0)) {
        const why = part.miss
            ? part.miss + (DIL_SBID_EXT ? ' ' + DIL_SBID_EXTRA_TXT + ' add ' + dilSbidRound(extraSum) + '.' : '')
            : DIL_SBID_PARTS_TXT + ' add up to ' + base + ' or less, so there is no S Bid.';
        return { bid: 0, color: '#6c757d', skip: true, off: false, short: part.short || 'Sum ≤ 0', title: 'No S Bid: ' + why };
    }
    let title = part.title;
    if (bits.length) {
        title = (part.bid > 0 ? part.title + ' ' : 'Dil 0 ') + bits.join(' ') + ' = ' + base + '%';
    }
    const adj = dilSbidApplyCvr(base, row);
    if (adj.why) {
        const sign = adj.adj > 0 ? '+' : '';
        title += ' ' + sign + adj.adj + ' (' + adj.why + ') → ' + adj.bid + '%';
    }
    const viewAdj = dilSbidApplyView(adj.bid, row);
    if (viewAdj.why) {
        const sign = viewAdj.adj > 0 ? '+' : '';
        title += ' ' + sign + viewAdj.adj + ' (' + viewAdj.why + ') → ' + viewAdj.bid + '%';
    }
    const es = dilSbidEsBid(esRow) || dilSbidEsBid(row);
    const capped = dilSbidApplyCap(viewAdj.bid, es);
    if (!(capped > 0)) {
        return { bid: 0, color: '#6c757d', skip: true, off: false, short: 'Sum ≤ 0', title: 'No S Bid: after the overlays the bid is 0 or below.' };
    }
    const tenths = Math.round(viewAdj.bid * 10) / 10;
    if (capped !== tenths) {
        const cap = currentDilSbidCap || DIL_SBID_CAP_DEFAULTS;
        if (DIL_SBID_ES_CEILING && es > 0 && Math.round(Math.max(tenths, cap.min) * 10) / 10 > es) {
            title += ' → ES Bid ' + es + '%';
            if (capped !== es) title += ' (eBay minimum ' + capped + '%)';
        } else if (DIL_SBID_ES_CEILING) {
            title += ' → min ' + capped + '% (min ' + cap.min + ')';
        } else {
            title += ' → cap ' + capped + '% (min ' + cap.min + ' / max ' + cap.max + ')';
        }
    }
    return { bid: capped, color: part.color, skip: false, off: false, title: title };
}
/** S Bid from each Dil vs SBid table. Total is Dil + Views + CVR % + eBay Sold + Std NPFT % (+ GPFT % on eBay 1) + both up/down overlays. */
function dilSbidBreakdown(row) {
    if (row && !row._dilSbidRolled) {
        const parent = dilSbidParentFor(row);
        if (parent) return dilSbidBreakdown(dilSbidAsParentSource(parent));
    }
    if (DIL_SBID_LISTING_WISE && row && !row._dilSbidRolled) {
        const key = dilSbidListingKey(row);
        const rolled = key ? dilSbidRollupRow(key) : null;
        return rolled ? dilSbidBreakdown(rolled) : null;
    }
    const dil = dilSbidMetric(row);
    if (dil === null || !isFinite(dil)) return null;
    const part = dilSbidDilPart(row, dil);
    const extra = DIL_SBID_EXT ? dilSbidExtBids(row) : null;
    const pick = function(key) {
        return (extra && extra[key]) ? (parseFloat(extra[key].bid) || 0) : 0;
    };
    const base = dilSbidRound((parseFloat(part.bid) || 0) + pick('views') + pick('cvr') + pick('sold') + pick('npft') + pick('gpft'));
    const cvrAdj = dilSbidApplyCvr(base, row);
    const viewAdj = dilSbidApplyView(cvrAdj.bid, row);
    const pieces = [
        { key: 'dil', label: 'Dil', bid: parseFloat(part.bid) || 0 },
        { key: 'views', label: 'Views', bid: pick('views') },
        { key: 'cvr', label: 'CVR %', bid: pick('cvr') },
        { key: 'sold', label: 'eBay Sold', bid: pick('sold') },
        { key: 'npft', label: 'Std NPFT %', bid: pick('npft') },
    ].concat(DIL_SBID_GPFT ? [{ key: 'gpft', label: 'GPFT %', bid: pick('gpft') }] : []).concat([
        { key: 'cvrAdj', label: 'CVR up / down', bid: parseFloat(cvrAdj.adj) || 0 },
        { key: 'viewAdj', label: 'L30 View up / down', bid: parseFloat(viewAdj.adj) || 0 },
    ]);
    const byKey = {};
    let total = 0;
    const bits = [];
    pieces.forEach(function(p) {
        const bid = dilSbidRound(p.bid);
        byKey[p.key] = bid;
        total += bid;
        if (bid) bits.push(p.label + ' ' + (bid > 0 ? '+' : '') + bid);
    });
    total = dilSbidRound(total);
    return {
        byKey: byKey,
        discount: total,
        discountTip: bits.length ? (bits.join(', ') + ' = ' + (total > 0 ? '+' : '') + total) : 'No S Bid from these rules',
    };
}
window.dilSbidBreakdown = dilSbidBreakdown;
/**
 * Step by step story of one row's S Bid for the hover box: the data it used and each step of the Dil vs SBid rule.
 * Mirrors dilSbidOfRow. Returns { data: [lines], steps: [lines], result: text } or null.
 */
function dilSbidExplain(row, esFrom) {
    try {
        const esRow = esFrom || row;
        if (row && !row._dilSbidRolled) {
            const parent = dilSbidParentFor(row);
            if (parent) return dilSbidExplain(dilSbidAsParentSource(parent), esRow);
        }
        if (DIL_SBID_LISTING_WISE && row && !row._dilSbidRolled) {
            const key = dilSbidListingKey(row);
            const rolled = key ? dilSbidRollupRow(key) : null;
            return rolled ? dilSbidExplain(rolled, esRow) : null;
        }
        const r = dilSbidRound;
        const num = function(v) { const n = parseFloat(v); return isFinite(n) ? n : null; };
        const range = function(slabs, i) {
            const sl = slabs[i];
            return r(parseFloat(sl.min)) + (i === slabs.length - 1 ? ' and above' : ' to ' + r(parseFloat(sl.max)));
        };
        const sg = function(n) { return (n > 0 ? '+' : '') + r(n); };
        const data = [];
        const steps = [];

        const dil = dilSbidMetric(row);
        const invRaw = (row && row.shopify_inv != null && row.shopify_inv !== '') ? row.shopify_inv : (row && row.INV);
        const ovl = (row && row.shopify_qty != null && row.shopify_qty !== '') ? row.shopify_qty : null;
        if (num(invRaw) !== null) data.push('Inventory (INV): ' + r(num(invRaw)));
        if (ovl !== null && num(ovl) !== null) data.push('OV L30 (units sold in 30 days): ' + r(num(ovl)));
        data.push('Dil % (OV L30 / INV x 100): ' + (dil === null || !isFinite(dil) ? 'not available' : r(dil) + '%'));
        const views = num(row && row.views);
        data.push('Views L30: ' + (views === null ? 'n/a' : r(views)) + (num(row && row.l7_views) !== null ? '   (L7 views: ' + r(num(row.l7_views)) + ')' : ''));
        const cp = dilSbidCvrParts(row);
        data.push('CVR (eBay sold L30 / views): ' + (cp ? r(cp.cvr) + '%   (previous 30 days: ' + r(cp.cvr60) + '%)' : 'n/a (no views)'));
        if (DIL_SBID_EXT) {
            const sold = dilSbidExtValue('sold', row);
            data.push('eBay Sold L30: ' + (sold === null ? 'n/a' : r(sold)));
            const npft = dilSbidExtValue('npft', row);
            data.push('Std NPFT %: ' + (npft === null ? 'n/a' : r(npft) + '%'));
            if (DIL_SBID_GPFT) {
                const gp = dilSbidExtValue('gpft', row);
                data.push('GPFT %: ' + (gp === null ? 'n/a' : r(gp) + '%'));
            }
        }
        const es = dilSbidEsBid(esRow) || dilSbidEsBid(row);
        data.push('ES Bid (eBay suggested): ' + (es > 0 ? es + '%' : 'none'));

        if (dil === null || !isFinite(dil)) {
            steps.push('Dil cannot be worked out (no inventory or OV L30), so there is no S Bid.');
            return { data: data, steps: steps, result: 'No S Bid' };
        }

        // 1. Dil slab
        const part = dilSbidDilPart(row, dil);
        const di = dilSbidIndexIn(currentDilSbidSlabs, dil);
        steps.push('Dil slab: Dil ' + r(dil) + '% falls in the slab ' + (di >= 0 ? range(currentDilSbidSlabs, di) + '%' : '(none)')
            + ' -> S Bid ' + sg(parseFloat(part.bid) || 0) + '%' + (part.miss ? '  [' + part.miss + ']' : ''));
        let base = parseFloat(part.bid) || 0;

        // 2..6 extra tables
        if (DIL_SBID_EXT) {
            const extra = dilSbidExtBids(row);
            DIL_SBID_EXT_KEYS.forEach(function(key) {
                const e = extra[key];
                const slabs = currentDilSbidTables[key] || [];
                const label = DIL_SBID_EXT_LABELS[key];
                if (e.idx >= 0) {
                    steps.push(label + ' table: value ' + r(e.value) + ' falls in ' + range(slabs, e.idx) + ' -> ' + sg(e.bid) + '%');
                } else {
                    steps.push(label + ' table: ' + (e.value === null ? 'no data for this SKU' : 'value ' + r(e.value) + ' is in no range') + ' -> +0%');
                }
                base += e.bid;
            });
        }
        base = r(base);
        steps.push('Add them up: ' + base + '%');

        // CVR up / down
        const adj = dilSbidApplyCvr(base, row);
        steps.push('CVR up / down: ' + (adj.why ? adj.why + ' -> ' + sg(adj.adj) + '% = ' + adj.bid + '%' : 'no CVR rule hit -> no change'));
        // L30 view up / down
        const vAdj = dilSbidApplyView(adj.bid, row);
        steps.push('L30 View up / down: ' + (vAdj.why ? vAdj.why + ' -> ' + sg(vAdj.adj) + '% = ' + vAdj.bid + '%' : 'no view rule hit -> no change'));
        // cap
        const capped = dilSbidApplyCap(vAdj.bid, es);
        const cap = currentDilSbidCap || DIL_SBID_CAP_DEFAULTS;
        const tenths = Math.round(vAdj.bid * 10) / 10;
        steps.push('Cap: ' + (DIL_SBID_ES_CEILING ? 'at least ' + cap.min + '% and not above the ES Bid' + (es > 0 ? ' (' + es + '%)' : '') : 'between ' + cap.min + '% and ' + cap.max + '%')
            + ' -> ' + (capped !== tenths ? tenths + '% becomes ' + capped + '%' : capped + '% (unchanged)'));
        steps.push('Final S Bid: ' + (capped > 0 ? Number(capped).toFixed(1) + '%' : 'none'));
        return { data: data, steps: steps, result: capped > 0 ? 'S Bid ' + Number(capped).toFixed(1) + '%' : 'No S Bid' };
    } catch (e) {
        return null;
    }
}
window.dilSbidExplain = dilSbidExplain;
function dilSbidDiffEsc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
function dilSbidDiffOf(row, key) {
    if (typeof dilSbidBreakdown !== 'function') return null;
    const parts = dilSbidBreakdown(row);
    if (!parts) return null;
    if (key === 'discount') return parts.discount;
    return parts.byKey[key];
}
function dilSbidDiffHtml(n, tip) {
    const title = tip ? (' title="' + dilSbidDiffEsc(tip) + '"') : '';
    if (n === null || !isFinite(n) || n === 0) return '<span class="text-muted"' + title + '>—</span>';
    const color = n < 0 ? '#dc3545' : '#198754';
    const sign = n > 0 ? '+' : '';
    return '<span style="color:' + color + ';font-weight:700;"' + title + '>' + sign + n.toFixed(1) + '</span>';
}
function ebaySbidDiffColumns() {
    const specs = [
        ['Dil', 'dil', 70, 'S Bid from the Dil slab this SKU falls in.'],
        ['Views', 'views', 78, 'S Bid from the Views range this SKU falls in.'],
        ['CVR %', 'cvr', 72, 'S Bid from the CVR % range this SKU falls in.'],
        ['eBay Sold', 'sold', 92, 'S Bid from the eBay Sold range this SKU falls in.'],
        ['Std NPFT %', 'npft', 100, 'S Bid from the Std NPFT % range this SKU falls in.'],
    ].concat(DIL_SBID_GPFT ? [['GPFT %', 'gpft', 80, 'S Bid from the GPFT % slab this SKU falls in.']] : []).concat([
        ['CVR up / down', 'cvrAdj', 118, 'Adj S Bid from CVR up / down.'],
        ['L30 View up / down', 'viewAdj', 140, 'Adj S Bid from L30 View up / down.'],
    ]);
    const cols = specs.map(function(spec) {
        const title = spec[0], key = spec[1], width = spec[2], tip = spec[3];
        return {
            title: title,
            field: 'sbid_diff_' + key,
            width: width,
            hozAlign: 'center',
            headerTooltip: tip,
            sorter: function(a, b, aRow, bRow) {
                return (dilSbidDiffOf(aRow.getData(), key) || 0) - (dilSbidDiffOf(bRow.getData(), key) || 0);
            },
            formatter: function(cell) {
                return dilSbidDiffHtml(dilSbidDiffOf(cell.getRow().getData(), key), tip);
            }
        };
    });
    cols.push({
        title: 'Sum S Bid',
        field: 'sbid_total_discount',
        width: 100,
        hozAlign: 'center',
        headerTooltip: DIL_SBID_SUM_TXT + ' + CVR up / down + L30 View up / down.',
        sorter: function(a, b, aRow, bRow) {
            return (dilSbidDiffOf(aRow.getData(), 'discount') || 0) - (dilSbidDiffOf(bRow.getData(), 'discount') || 0);
        },
        formatter: function(cell) {
            const parts = dilSbidBreakdown(cell.getRow().getData());
            const tip = (parts && parts.discountTip) ? parts.discountTip : 'Sum S Bid';
            return dilSbidDiffHtml(parts ? parts.discount : null, tip);
        }
    });
    return cols;
}
window.ebaySbidDiffColumns = ebaySbidDiffColumns;
function dilSbidEachUnit(fn) {
    const seen = {};
    if (DIL_SBID_LISTING_WISE) dilSbidParentIndex();
    const parentsOn = DIL_SBID_LISTING_WISE && dilSbidParentCount > 0;
    const rows = (DIL_SBID_LISTING_WISE && !parentsOn) ? dilSbidChildRows() : dilSbidRows();
    rows.forEach(function(d) {
        if (parentsOn && !dilSbidIsParentRow(d)) return;
        const key = dilSbidUnitKey(d);
        if (!key || seen[key]) return;
        const unit = dilSbidUnitRow(d);
        if (!unit) return;
        seen[key] = true;
        fn(unit);
    });
}
function dilSbidCounts() {
    const counts = currentDilSbidSlabs.map(function() { return 0; });
    dilSbidEachUnit(function(d) {
        const dil = dilSbidMetric(d);
        if (dil === null || !isFinite(dil)) return;
        let prevMax = null;
        for (let i = 0; i < currentDilSbidSlabs.length; i++) {
            if (dilSbidContains(dil, currentDilSbidSlabs[i], prevMax, i === currentDilSbidSlabs.length - 1)) {
                counts[i]++;
                break;
            }
            prevMax = parseFloat(currentDilSbidSlabs[i].max);
        }
    });
    return counts;
}
function dilSbidCvrCounts() {
    // down / up: SKUs on the main row. downMore / upMore: SKUs on each extra range. A SKU counts once, on the range that wins.
    const counts = { down: 0, up: 0, downMore: [], upMore: [], downTotal: 0, upTotal: 0 };
    const cfg = currentDilSbidCvr || DIL_SBID_CVR_DEFAULTS;
    (cfg.down_more || []).forEach(function() { counts.downMore.push(0); });
    (cfg.up_more || []).forEach(function() { counts.upMore.push(0); });
    dilSbidEachUnit(function(d) {
        const parts = dilSbidCvrParts(d);
        if (!parts) return;
        const hit = dilSbidCvrHit(parts, cfg);
        if (!hit) return;
        if (hit.dir === 'down') {
            counts.downTotal++;
            if (hit.rule.id < 0) counts.down++; else counts.downMore[hit.rule.id]++;
        } else {
            counts.upTotal++;
            if (hit.rule.id < 0) counts.up++; else counts.upMore[hit.rule.id]++;
        }
    });
    return counts;
}
function dilSbidViewCounts() {
    const counts = { down: 0, up: 0, downMore: [], upMore: [], downTotal: 0, upTotal: 0 };
    const cfg = currentDilSbidView || DIL_SBID_VIEW_DEFAULTS;
    (cfg.down_more || []).forEach(function() { counts.downMore.push(0); });
    (cfg.up_more || []).forEach(function() { counts.upMore.push(0); });
    dilSbidEachUnit(function(d) {
        const hit = dilSbidViewHit(dilSbidViewParts(d), cfg);
        if (!hit) return;
        if (hit.dir === 'down') {
            counts.downTotal++;
            if (hit.rule.id < 0) counts.down++; else counts.downMore[hit.rule.id]++;
        } else {
            counts.upTotal++;
            if (hit.rule.id < 0) counts.up++; else counts.upMore[hit.rule.id]++;
        }
    });
    return counts;
}
function dilSbidRead() {
    const rows = [];
    document.querySelectorAll('#dil-sbid-tbody tr').forEach(function(tr, i) {
        const min = parseFloat(tr.querySelector('.dil-sbid-min').value);
        const max = parseFloat(tr.querySelector('.dil-sbid-max').value);
        const bidEl = tr.querySelector('.dil-sbid-bid');
        rows.push({
            min: isFinite(min) ? min : 0,
            max: isFinite(max) ? max : 0,
            mode: dilSbidMode(i),
            bid: bidEl ? parseFloat(bidEl.value) : null
        });
    });
    if (rows.length) currentDilSbidSlabs = rows;
    return currentDilSbidSlabs;
}
function renderDilSbidTable() {
    const tbody = document.getElementById('dil-sbid-tbody');
    if (!tbody) return;
    const counts = dilSbidCounts();
    tbody.innerHTML = '';
    currentDilSbidSlabs.forEach(function(slab, i) {
        const mode = dilSbidMode(i);
        const color = DIL_SBID_COLORS[i % DIL_SBID_COLORS.length];
        let bidCell = '';
        const bid = (slab.bid === null || slab.bid === undefined || slab.bid === '') ? '' : slab.bid;
        bidCell = '<input type="number" min="0" step="0.1" class="form-control form-control-sm text-end fw-semibold dsb-input dil-sbid-bid" value="' + bid + '" title="S Bid % for Dil in this slab">';
        const tr = document.createElement('tr');
        tr.innerHTML = ''
            + '<td><input type="number" step="0.1" class="form-control form-control-sm text-end dsb-input dil-sbid-min" value="' + slab.min + '"></td>'
            + '<td><input type="number" step="0.1" class="form-control form-control-sm text-end dsb-input dil-sbid-max" value="' + slab.max + '"></td>'
            + '<td class="text-center fw-semibold"><span class="dil-sbid-count">' + (counts[i] || 0) + '</span> <span class="dil-sbid-dot" style="background:' + color + '"></span></td>'
            + '<td class="text-end">' + bidCell + '</td>'
            + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 dsb-del dil-sbid-del" data-idx="' + i + '" title="Remove slab">&times;</button></td>';
        tbody.appendChild(tr);
    });
    if (DIL_SBID_EXT) dilSbidExtRenderAll();
    dilSbidPaintCounts();
}

// ── Extended mode: Views / CVR / eBay Sold / Std NPFT % tables, charts, and the sum card ──
function dilSbidModalOpen() {
    const modal = document.getElementById('dilSbidRuleModal');
    return !!(modal && modal.classList.contains('show'));
}
function dilSbidEsc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(ch) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
    });
}
function dilSbidRangeLabel(slab) {
    const a = parseFloat(slab.min);
    const b = parseFloat(slab.max);
    return a === b ? String(a) : (a + '–' + b);
}
/** Unique child SKUs (or listings when listing-wise) that have a CP Master Dil. Same set the Dil counts use. */
function dilSbidEligibleRows() {
    const out = [];
    dilSbidEachUnit(function(d) {
        const dil = dilSbidMetric(d);
        if (dil === null || !isFinite(dil)) return;
        out.push(d);
    });
    return out;
}
function dilSbidExtCounts(key, rows) {
    const slabs = currentDilSbidTables[key] || [];
    const counts = slabs.map(function() { return 0; });
    let outside = 0;
    rows.forEach(function(row) {
        const idx = dilSbidIndexIn(slabs, dilSbidExtValue(key, row));
        if (idx >= 0) counts[idx]++;
        else outside++;
    });
    return { counts: counts, outside: outside };
}
function dilSbidExtRender(key) {
    const tbody = document.getElementById('dil-sbid-x-tbody-' + key);
    if (!tbody) return;
    const slabs = currentDilSbidTables[key] || [];
    tbody.innerHTML = slabs.map(function(slab, i) {
        const color = DIL_SBID_COLORS[i % DIL_SBID_COLORS.length];
        return '<tr>'
            + '<td><input type="number" step="0.1" class="form-control form-control-sm text-end dsb-input dil-sbid-x-min" value="' + dilSbidEsc(slab.min) + '"></td>'
            + '<td><input type="number" step="0.1" class="form-control form-control-sm text-end dsb-input dil-sbid-x-max" value="' + dilSbidEsc(slab.max) + '"></td>'
            + '<td class="dsb-count"><span class="dil-sbid-x-count">0</span><span class="dil-sbid-dot" style="background:' + color + '"></span></td>'
            + '<td class="text-end"><input type="number" step="0.1" class="form-control form-control-sm text-end fw-semibold dsb-input dil-sbid-x-bid" value="' + dilSbidEsc(slab.bid) + '" title="S Bid % added when the SKU is in this range. Negative subtracts."></td>'
            + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger dsb-del dil-sbid-x-del" data-table="' + key + '" data-idx="' + i + '" title="Remove range">&times;</button></td>'
            + '</tr>';
    }).join('');
}
function dilSbidExtRenderAll() {
    DIL_SBID_EXT_KEYS.forEach(function(key) {
        const tbody = document.getElementById('dil-sbid-x-tbody-' + key);
        if (!tbody) return;
        // Do not rebuild a table while someone is typing in it. Only counts change.
        if (tbody.contains(document.activeElement) && tbody.children.length === (currentDilSbidTables[key] || []).length) return;
        dilSbidExtRender(key);
    });
}
function dilSbidExtRead(key) {
    const tbody = document.getElementById('dil-sbid-x-tbody-' + key);
    if (!tbody) return;
    const rows = [];
    tbody.querySelectorAll('tr').forEach(function(tr) {
        const min = parseFloat(tr.querySelector('.dil-sbid-x-min').value);
        const max = parseFloat(tr.querySelector('.dil-sbid-x-max').value);
        const bid = parseFloat(tr.querySelector('.dil-sbid-x-bid').value);
        rows.push({ min: isFinite(min) ? min : 0, max: isFinite(max) ? max : 0, bid: isFinite(bid) ? bid : 0 });
    });
    if (rows.length) currentDilSbidTables[key] = rows;
}
function dilSbidExtAdd(key) {
    dilSbidExtRead(key);
    const slabs = currentDilSbidTables[key];
    const step = DIL_SBID_EXT_STEP[key] || 10;
    const last = slabs[slabs.length - 1];
    if (last && parseFloat(last.max) >= 9999) {
        // Split the open top range so the new range is reachable.
        const cut = dilSbidRound(parseFloat(last.min) + step);
        slabs.splice(slabs.length - 1, 0, { min: last.min, max: cut, bid: 0 });
        last.min = cut;
    } else {
        const top = last ? parseFloat(last.max) : 0;
        slabs.push({ min: top, max: dilSbidRound(top + step), bid: 0 });
    }
    dilSbidExtRender(key);
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
}
function dilSbidExtDelete(key, idx) {
    dilSbidExtRead(key);
    const slabs = currentDilSbidTables[key];
    if (slabs.length <= 1 || !(idx >= 0 && idx < slabs.length)) return;
    slabs.splice(idx, 1);
    dilSbidExtRender(key);
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
}
function dilSbidWithChart(fn) {
    if (window.Chart) { fn(); return; }
    if (typeof window.loadChartJs === 'function') {
        window.loadChartJs().then(fn).catch(function() {});
        return;
    }
    if (!window._dilSbidChartJs) {
        window._dilSbidChartJs = new Promise(function(resolve, reject) {
            const s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js';
            s.onload = resolve;
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }
    window._dilSbidChartJs.then(fn).catch(function() {});
}
function dilSbidPaintLegend(id, slices, total) {
    const el = document.getElementById(id);
    if (!el) return;
    const sum = total != null ? total : slices.reduce(function(t, s) { return t + (s.count || 0); }, 0);
    el.innerHTML = slices.map(function(s) {
        const n = s.count || 0;
        const pct = sum > 0 ? Math.round((n / sum) * 100) : 0;
        return '<div class="dsb-leg-row"><span class="dsb-swatch" style="background:' + s.color + '"></span><span>' + dilSbidEsc(s.label) + '</span><strong>' + n + '</strong><span class="dsb-leg-pct">' + pct + '%</span></div>';
    }).join('');
}
function dilSbidDrawBar(job) {
    const canvas = document.getElementById(job.id);
    if (!canvas || typeof Chart === 'undefined') return;
    const bound = (typeof Chart.getChart === 'function') ? Chart.getChart(canvas) : dilSbidCharts[job.id];
    if (bound) bound.destroy();
    const total = job.total != null ? job.total : job.slices.reduce(function(t, s) { return t + (s.count || 0); }, 0);
    dilSbidCharts[job.id] = new Chart(canvas.getContext('2d'), {
        type: 'bar',
        data: {
            labels: job.slices.map(function(s) { return s.label; }),
            datasets: [{
                data: job.slices.map(function(s) { return s.count || 0; }),
                backgroundColor: job.slices.map(function(s) { return s.color; }),
                borderWidth: 0, borderRadius: 2, borderSkipped: 'bottom',
                barPercentage: 0.78, categoryPercentage: 0.72, maxBarThickness: 42,
            }],
        },
        options: {
            responsive: true, maintainAspectRatio: false, animation: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: function(ctx) {
                const n = Number(ctx.raw) || 0;
                return ' ' + n + ' · ' + (total > 0 ? Math.round((n / total) * 100) : 0) + '%';
            } } } },
            scales: {
                x: { grid: { display: false }, border: { display: true, color: '#111827' }, ticks: { display: false } },
                y: { beginAtZero: true, grid: { display: false }, border: { display: true, color: '#111827' }, ticks: { font: { size: 9 }, precision: 0 } },
            },
        },
    });
}
function dilSbidQueueCharts(jobs) {
    clearTimeout(dilSbidRepaintTimer);
    dilSbidRepaintTimer = setTimeout(function() {
        dilSbidWithChart(function() { jobs.forEach(dilSbidDrawBar); });
    }, 120);
}
/** Per table: SKUs with a non-zero S Bid and the average added. Sum = the final bid that fills S BID. */
function dilSbidSumStats(rows) {
    const keys = ['dil'].concat(DIL_SBID_EXT_KEYS);
    const st = { sum: { n: 0, total: 0 }, byBid: {} };
    keys.forEach(function(k) { st[k] = { n: 0, total: 0 }; });
    rows.forEach(function(row) {
        const part = dilSbidDilPart(row, dilSbidMetric(row));
        if (part.bid !== 0) { st.dil.n++; st.dil.total += part.bid; }
        const extra = dilSbidExtBids(row);
        DIL_SBID_EXT_KEYS.forEach(function(k) {
            if (extra[k].bid) { st[k].n++; st[k].total += extra[k].bid; }
        });
        const res = dilSbidOfRow(row);
        if (!res.skip && res.bid > 0) {
            st.sum.n++; st.sum.total += res.bid;
            const bucket = Math.round(res.bid);
            st.byBid[bucket] = (st.byBid[bucket] || 0) + 1;
        }
    });
    return st;
}
function dilSbidExtPaint() {
    if (!DIL_SBID_EXT || !dilSbidModalOpen()) return;
    const rows = dilSbidEligibleRows();
    const jobs = [];

    // Dil
    const dilCounts = dilSbidCounts();
    const dilSlices = currentDilSbidSlabs.map(function(slab, i) {
        return { label: dilSbidRangeLabel(slab), count: dilCounts[i] || 0, color: DIL_SBID_COLORS[i % DIL_SBID_COLORS.length] };
    });
    dilSlices.push({ label: 'Outside', count: Math.max(0, rows.length - dilCounts.reduce(function(t, n) { return t + n; }, 0)), color: '#adb5bd' });
    dilSbidPaintLegend('dil-sbid-leg-dil', dilSlices);
    jobs.push({ id: 'dil-sbid-chart-dil', slices: dilSlices });

    // Views / CVR / eBay Sold / Std NPFT %
    DIL_SBID_EXT_KEYS.forEach(function(key) {
        const slabs = currentDilSbidTables[key] || [];
        const res = dilSbidExtCounts(key, rows);
        const tbody = document.getElementById('dil-sbid-x-tbody-' + key);
        if (tbody) {
            tbody.querySelectorAll('tr').forEach(function(tr, i) {
                const el = tr.querySelector('.dil-sbid-x-count');
                if (el) {
                    el.textContent = String(res.counts[i] || 0);
                    dilSbidHistDot(el.parentElement, key, slabs[i], res.counts[i] || 0);
                }
            });
        }
        const slices = slabs.map(function(slab, i) {
            return { label: dilSbidRangeLabel(slab), count: res.counts[i] || 0, color: DIL_SBID_COLORS[i % DIL_SBID_COLORS.length] };
        });
        slices.push({ label: key === 'npft' ? 'No Std Prc / outside' : (key === 'gpft' ? 'No Prc / < 0' : 'Outside'), count: res.outside, color: '#adb5bd' });
        dilSbidPaintLegend('dil-sbid-leg-' + key, slices);
        jobs.push({ id: 'dil-sbid-chart-' + key, slices: slices });
    });

    // CVR up / down
    const cvrCounts = dilSbidCvrCounts();
    let withCvr = 0;
    rows.forEach(function(row) { if (dilSbidCvrParts(row)) withCvr++; });
    const overSlices = [
        { label: 'Down', count: cvrCounts.downTotal || 0, color: '#dc3545' },
        { label: 'Flat / no match', count: Math.max(0, withCvr - (cvrCounts.downTotal || 0) - (cvrCounts.upTotal || 0)), color: '#94a3b8' },
        { label: 'Up', count: cvrCounts.upTotal || 0, color: '#198754' },
        { label: 'No views', count: Math.max(0, rows.length - withCvr), color: '#e2e8f0' },
    ];
    dilSbidPaintLegend('dil-sbid-leg-over', overSlices);
    jobs.push({ id: 'dil-sbid-chart-over', slices: overSlices });

    // L30 View up / down
    const viewCounts = dilSbidViewCounts();
    const viewSlices = [
        { label: 'Down', count: viewCounts.downTotal || 0, color: '#dc3545' },
        { label: 'Flat / no match', count: Math.max(0, rows.length - (viewCounts.downTotal || 0) - (viewCounts.upTotal || 0)), color: '#94a3b8' },
        { label: 'Up', count: viewCounts.upTotal || 0, color: '#198754' },
    ];
    dilSbidPaintLegend('dil-sbid-leg-viewover', viewSlices);
    jobs.push({ id: 'dil-sbid-chart-viewover', slices: viewSlices });

    // Sum S Bid
    const st = dilSbidSumStats(rows);
    const sumRows = [
        { key: 'dil', label: 'Dil' },
        { key: 'views', label: DIL_SBID_EXT_LABELS.views },
        { key: 'cvr', label: DIL_SBID_EXT_LABELS.cvr },
        { key: 'sold', label: DIL_SBID_EXT_LABELS.sold },
        { key: 'npft', label: DIL_SBID_EXT_LABELS.npft + ' %' },
    ].concat(DIL_SBID_GPFT ? [{ key: 'gpft', label: DIL_SBID_EXT_LABELS.gpft + ' %' }] : []).concat([
        { key: 'sum', label: 'Sum S Bid' },
    ]);
    // Bid-wise: one row per final S Bid (rounded to a whole number), with SKU count and share.
    const sumBody = document.getElementById('dil-sbid-sum-tbody');
    if (sumBody) {
        const bidTotal = st.sum.n;
        const bids = Object.keys(st.byBid).map(Number).sort(function(a, b) { return a - b; });
        let html = bids.map(function(b) {
            const n = st.byBid[b];
            const pct = bidTotal > 0 ? ((n / bidTotal) * 100).toFixed(1) : '0.0';
            return '<tr><td class="text-center fw-semibold">' + b + '%</td><td class="text-center">' + n + '</td><td class="text-end">' + pct + '%</td></tr>';
        }).join('');
        if (!bids.length) html = '<tr><td colspan="3" class="text-center text-muted">No S Bid</td></tr>';
        else html += '<tr class="dsb-sum-total"><td class="text-center">Total</td><td class="text-center">' + bidTotal + '</td><td class="text-end">100%</td></tr>';
        sumBody.innerHTML = html;
    }
    const sumSlices = sumRows.map(function(r) {
        return { label: r.label, count: st[r.key].n, color: DIL_SBID_SUM_COLORS[r.key] };
    });
    dilSbidPaintLegend('dil-sbid-leg-sum', sumSlices, rows.length);
    jobs.push({ id: 'dil-sbid-chart-sum', slices: sumSlices, total: rows.length });

    dilSbidQueueCharts(jobs);
}
function dilSbidScheduleSave() {
    clearTimeout(dilSbidSaveTimer);
    dilSbidSaveTimer = setTimeout(function() { dilSbidSave(false); }, 500);
}
function dilSbidPaintCounts() {
    const counts = dilSbidCounts();
    document.querySelectorAll('#dil-sbid-tbody tr').forEach(function(tr, i) {
        const el = tr.querySelector('.dil-sbid-count');
        if (el) {
            el.textContent = String(counts[i] || 0);
            dilSbidHistDot(el.parentElement, 'dil', currentDilSbidSlabs[i], counts[i] || 0);
        }
    });
    const cvrCounts = dilSbidCvrCounts();
    const down = document.getElementById('dil-sbid-cvr-down-count');
    const up = document.getElementById('dil-sbid-cvr-up-count');
    if (down) down.textContent = String(cvrCounts.down || 0);
    if (up) up.textContent = String(cvrCounts.up || 0);
    ['down', 'up'].forEach(function(dir) {
        const list = dir === 'down' ? cvrCounts.downMore : cvrCounts.upMore;
        document.querySelectorAll('#dil-sbid-cvr-table tr.dil-sbid-cvr-x[data-dir="' + dir + '"]').forEach(function(tr, i) {
            const el = tr.querySelector('.dil-sbid-cvr-x-count');
            if (el) el.textContent = String((list && list[i]) || 0);
        });
    });
    const viewCounts = dilSbidViewCounts();
    const viewDown = document.getElementById('dil-sbid-view-down-count');
    const viewUp = document.getElementById('dil-sbid-view-up-count');
    if (viewDown) viewDown.textContent = String(viewCounts.down || 0);
    if (viewUp) viewUp.textContent = String(viewCounts.up || 0);
    ['down', 'up'].forEach(function(dir) {
        const list = dir === 'down' ? viewCounts.downMore : viewCounts.upMore;
        document.querySelectorAll('#dil-sbid-view-table tr.dil-sbid-view-x[data-dir="' + dir + '"]').forEach(function(tr, i) {
            const el = tr.querySelector('.dil-sbid-view-x-count');
            if (el) el.textContent = String((list && list[i]) || 0);
        });
    });
    if (DIL_SBID_EXT) dilSbidExtPaint();
}
// ── Daily slab-count history (opt-in via countHistory urls) ──
let dilSbidCountTrend = {};
let dilSbidCountTrendLoaded = false;
let dilSbidHistSnapDone = false;
function dilSbidHistEnabled() {
    return !!(DIL_SBID_COUNT_HIST && DIL_SBID_COUNT_HIST.historyUrl && DIL_SBID_COUNT_HIST.snapshotUrl);
}
/** Stable key for one slab / range: "<table>|<from>|<to>" (table = dil, views, cvr, sold, npft). */
function dilSbidBandKey(table, slab) {
    return table + '|' + dilSbidRound(parseFloat(slab.min)) + '|' + dilSbidRound(parseFloat(slab.max));
}
function dilSbidHistTableLabel(table) {
    return table === 'dil' ? 'Dil' : (DIL_SBID_EXT_LABELS[table] || table);
}
function dilSbidHistLoadTrend() {
    if (!dilSbidHistEnabled() || dilSbidCountTrendLoaded) return;
    dilSbidCountTrendLoaded = true;
    $.get(DIL_SBID_COUNT_HIST.historyUrl, { trend: 1 }).done(function(resp) {
        dilSbidCountTrend = (resp && resp.trend && typeof resp.trend === 'object') ? resp.trend : {};
        if (dilSbidModalOpen()) dilSbidPaintCounts();
    }).fail(function() {
        dilSbidCountTrendLoaded = false;
    });
}
/** Small trend dot after a Count: green = more than the last saved day, red = fewer, grey = same / no history. */
function dilSbidHistDot(td, table, slab, count) {
    if (!dilSbidHistEnabled() || !td || !slab) return;
    const band = dilSbidBandKey(table, slab);
    let dot = td.querySelector('.dsb-hist-dot');
    if (!dot) {
        dot = document.createElement('button');
        dot.type = 'button';
        td.appendChild(dot);
    }
    const prev = dilSbidCountTrend[band];
    let dir = 'none';
    let tip = 'No earlier day saved yet. Click for daily history.';
    if (prev !== undefined && prev !== null && isFinite(Number(prev))) {
        const p = Number(prev);
        dir = count > p ? 'up' : (count < p ? 'down' : 'flat');
        tip = 'Last saved day: ' + p + ' → now ' + count + '. Click for daily history.';
    }
    dot.className = 'dsb-hist-dot ' + dir;
    dot.setAttribute('data-band', band);
    dot.setAttribute('data-label', dilSbidHistTableLabel(table) + ' ' + dilSbidRangeLabel(slab));
    dot.setAttribute('data-count', String(count));
    dot.title = tip;
}
/** Live count for every slab / range, keyed by band. */
function dilSbidHistAllCounts() {
    const out = {};
    const rows = dilSbidEligibleRows();
    const dilCounts = dilSbidCounts();
    currentDilSbidSlabs.forEach(function(slab, i) {
        out[dilSbidBandKey('dil', slab)] = dilCounts[i] || 0;
    });
    if (DIL_SBID_EXT) {
        DIL_SBID_EXT_KEYS.forEach(function(key) {
            const res = dilSbidExtCounts(key, rows);
            (currentDilSbidTables[key] || []).forEach(function(slab, i) {
                out[dilSbidBandKey(key, slab)] = res.counts[i] || 0;
            });
        });
    }
    return out;
}
/** Save today's counts once per page load, after the rule and the grid rows are in. Latest save of the day wins. */
function dilSbidHistSnapshot(tries) {
    if (!dilSbidHistEnabled() || dilSbidHistSnapDone) return;
    tries = tries || 0;
    if (dilSbidEligibleRows().length === 0) {
        if (tries < 30) setTimeout(function() { dilSbidHistSnapshot(tries + 1); }, 2000);
        return;
    }
    dilSbidHistSnapDone = true;
    // Let the grid finish loading all rows before counting.
    setTimeout(function() {
        const counts = dilSbidHistAllCounts();
        $.ajax({
            url: DIL_SBID_COUNT_HIST.snapshotUrl,
            method: 'POST',
            contentType: 'application/json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: JSON.stringify({ counts: counts })
        });
    }, 1500);
}
document.addEventListener('click', function(ev) {
    const dot = ev.target.closest ? ev.target.closest('#dilSbidRuleModal .dsb-hist-dot') : null;
    if (!dot) return;
    ev.preventDefault();
    ev.stopPropagation();
    if (typeof window.dilSbidCountChartHook === 'function') {
        window.dilSbidCountChartHook(dot.getAttribute('data-band'), dot.getAttribute('data-label'), parseInt(dot.getAttribute('data-count'), 10) || 0);
    }
});
function dilSbidSave(thenApply) {
    const errEl = document.getElementById('dil-sbid-err');
    const statusEl = document.getElementById('dil-sbid-status');
    if (errEl) errEl.classList.add('d-none');
    dilSbidRead();
    for (let i = 0; i < currentDilSbidSlabs.length; i++) {
        if (!(parseFloat(currentDilSbidSlabs[i].max) >= parseFloat(currentDilSbidSlabs[i].min))) {
            if (errEl) {
                errEl.textContent = 'Slab ' + (i + 1) + ': To must be at least From';
                errEl.classList.remove('d-none');
            }
            return;
        }
    }
    const cap = dilSbidCapNow(true);
    if (!(cap.min <= cap.max)) {
        if (errEl) {
            errEl.textContent = 'Min bid cap must be at most Max';
            errEl.classList.remove('d-none');
        }
        return;
    }
    const payload = { slabs: currentDilSbidSlabs, enabled: !!dilSbidEnabled, cvr: dilSbidCvrNow(), views_over: dilSbidViewNow(), cap: cap };
    if (DIL_SBID_EXT) {
        DIL_SBID_EXT_KEYS.forEach(function(key) { dilSbidExtRead(key); });
        for (let k = 0; k < DIL_SBID_EXT_KEYS.length; k++) {
            const key = DIL_SBID_EXT_KEYS[k];
            const slabs = currentDilSbidTables[key] || [];
            for (let i = 0; i < slabs.length; i++) {
                if (!(parseFloat(slabs[i].max) >= parseFloat(slabs[i].min))) {
                    if (errEl) {
                        errEl.textContent = DIL_SBID_EXT_LABELS[key] + ' range ' + (i + 1) + ': To must be at least From';
                        errEl.classList.remove('d-none');
                    }
                    return;
                }
            }
        }
        payload.tables = currentDilSbidTables;
    }
    $.ajax({
        url: DIL_SBID_SAVE_URL,
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
        contentType: 'application/json',
        data: JSON.stringify(payload),
        success: function(resp) {
            const before = currentDilSbidSlabs.length;
            if (resp && Array.isArray(resp.slabs) && resp.slabs.length) currentDilSbidSlabs = resp.slabs;
            if (currentDilSbidSlabs.length !== before) renderDilSbidTable();
            dilSbidRefreshGrid();
            dilSbidPaintCounts();
            if (thenApply) dilSbidApply();
            else if (statusEl) statusEl.textContent = 'Saved';
        },
        error: function(xhr) {
            if (errEl) {
                errEl.textContent = (xhr.responseJSON && xhr.responseJSON.error) || 'Could not save';
                errEl.classList.remove('d-none');
            }
        }
    });
}
function dilSbidRowListingId(d) {
    return String((d && (d.listing_id || d.eBay_item_id || d.ebay_item_id || d.item_id)) || '').trim();
}
function dilSbidPaintStatus(resp) {
    if (!resp || !Array.isArray(resp.results)) return;
    const paused = {};
    const running = {};
    const bids = {};
    resp.results.forEach(function(r) {
        if (!r || r.listing_id == null) return;
        const id = String(r.listing_id);
        if (r.status === 'pushed' && r.bid === 'OFF') {
            paused[id] = true;
            return;
        }
        if (r.status !== 'pushed' && r.status !== 'unchanged') return;
        running[id] = true;
        const n = parseFloat(r.bid);
        if (isFinite(n)) bids[id] = n;
    });
    function patchRow(d) {
        if (!d) return null;
        const id = dilSbidRowListingId(d);
        if (!id || (!paused[id] && !running[id] && bids[id] == null)) return null;
        const patch = {};
        if (paused[id]) {
            patch.ca_campaign_status = 'PAUSED';
            patch.campaign_status = 'PAUSED';
        } else if (running[id]) {
            patch.ca_campaign_status = 'RUNNING';
            patch.campaign_status = 'RUNNING';
        }
        if (bids[id] != null) {
            patch.ca_bid_percentage = bids[id];
            patch.bid_percentage = bids[id];
        }
        return Object.keys(patch).length ? patch : null;
    }
    if (typeof table !== 'undefined' && table && typeof table.getRows === 'function') {
        table.getRows().forEach(function(row) {
            const patch = patchRow(row.getData() || {});
            if (patch) row.update(patch);
        });
    }
    if (typeof allTableData !== 'undefined' && Array.isArray(allTableData)) {
        allTableData.forEach(function(d) {
            const patch = patchRow(d);
            if (patch) Object.assign(d, patch);
        });
    }
    if (typeof dilSbidClearListingCache === 'function') dilSbidClearListingCache();
    if (typeof table !== 'undefined' && table && table.redraw) table.redraw(true);
}
function dilSbidPushButtons() {
    return Array.prototype.slice.call(document.querySelectorAll('#dil-sbid-apply-btn, .dil-sbid-push-btn'));
}
function dilSbidSetPushBusy(on, label) {
    dilSbidPushButtons().forEach(function(btn) {
        btn.disabled = !!on;
        if (!btn.classList.contains('dil-sbid-push-btn')) return;
        if (!btn.getAttribute('data-label')) btn.setAttribute('data-label', btn.innerHTML);
        // Icon-only buttons show just the spinner while busy (no text).
        const iconOnly = btn.getAttribute('data-icon-only') === '1';
        btn.innerHTML = on
            ? (iconOnly ? '<i class="fas fa-spinner fa-spin"></i>' : '<i class="fas fa-spinner fa-spin me-1"></i>' + (label || 'Pushing…'))
            : btn.getAttribute('data-label');
    });
}
// The push buttons sit on the page, but the status / error lines live inside the modal. Show the result as a toast too.
function dilSbidNotify(type, msg) {
    try {
        if (typeof window.showToast === 'function') window.showToast(type, String(msg || ''));
    } catch (e) {}
}
function dilSbidApply() {
    const errEl = document.getElementById('dil-sbid-err');
    const statusEl = document.getElementById('dil-sbid-status');
    const ids = [];
    const seenIds = {};
    let alreadyMatching = 0;
    dilSbidRows().forEach(function(d) {
        if (DIL_SBID_LISTING_WISE && !dilSbidIsChildRow(d) && dilSbidListingKey(d)) {
            // Parent rows share the child listing id. Count the listing once from a child.
            return;
        }
        const id = dilSbidRowListingId(d);
        if (!id || seenIds[id]) return;
        seenIds[id] = true;
        // Always send the listing: the server pulls the LIVE C Bid from eBay and compares it with the wanted bid
        // (Ads Rule PMT bid when it is on, else the S Bid). The grid's C Bid is only the last stored pull, and the grid
        // knows only the Dil vs SBid S Bid, so skipping on a local match left stale / PMT-ruled listings unpushed.
        if (false) {
            const res = dilSbidOfRow(d);
            const live = parseFloat(d.ca_bid_percentage != null ? d.ca_bid_percentage : d.bid_percentage);
            const running = String(d.ca_campaign_status || d.campaign_status || '').trim().toUpperCase() === 'RUNNING';
            if (running && res && !res.skip && res.bid > 0 && isFinite(live)
                && Math.round(live * 10) === Math.round(res.bid * 10)) {
                alreadyMatching++;
                return;
            }
        }
        ids.push(String(id));
    });
    if (!ids.length) {
        const msg = alreadyMatching ? ('All ' + alreadyMatching + ' listings already match') : 'No listings loaded';
        if (statusEl) statusEl.textContent = msg;
        dilSbidNotify(alreadyMatching ? 'info' : 'warning', msg);
        return;
    }
    dilSbidSetPushBusy(true, 'Pushing ' + ids.length + '…');
    if (statusEl) statusEl.textContent = 'Applying ' + ids.length + '…';
    dilSbidNotify('info', 'Pushing ' + ids.length + ' listing(s) to eBay…');
    $.ajax({
        url: DIL_SBID_APPLY_URL,
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
        contentType: 'application/json',
        data: JSON.stringify({ listing_ids: ids }),
        timeout: 300000,
        success: function(resp) {
            dilSbidSetPushBusy(false);
            if (resp && resp.error) {
                if (errEl) { errEl.textContent = resp.error; errEl.classList.remove('d-none'); }
                if (statusEl) statusEl.textContent = '';
                dilSbidNotify('error', 'Bid push: ' + resp.error);
                return;
            }
            const s = resp.success || 0, f = resp.failed || 0, sk = resp.skipped || 0;
            dilSbidPaintStatus(resp);
            if (statusEl) statusEl.textContent = 'Applied: ' + s + ' pushed · ' + f + ' failed · ' + sk + ' skipped';
            const rows = Array.isArray(resp.results) ? resp.results : [];
            const firstFail = rows.find(function(r) { return r && r.status === 'failed'; });
            const firstSkip = rows.find(function(r) { return r && r.status === 'skipped'; });
            let note = '';
            if (firstFail) note = ' First failure: ' + (firstFail.listing_id || '') + ' — ' + (firstFail.reason || 'unknown');
            else if (!s && firstSkip) note = ' First skip: ' + (firstSkip.listing_id || '') + ' — ' + (firstSkip.reason || '');
            dilSbidNotify(f ? 'error' : (s ? 'success' : 'warning'),
                'Bid push: ' + s + ' pushed · ' + (resp.unchanged || 0) + ' unchanged · ' + f + ' failed · ' + sk + ' skipped.' + note);
        },
        error: function(xhr) {
            dilSbidSetPushBusy(false);
            const errMsg = (xhr.responseJSON && (xhr.responseJSON.error || xhr.responseJSON.message))
                || (xhr.status ? ('HTTP ' + xhr.status + ' ' + (xhr.statusText || '')) : 'Network error or timeout');
            if (errEl) {
                errEl.textContent = (xhr.responseJSON && xhr.responseJSON.error) || xhr.responseText || 'Apply failed';
                errEl.classList.remove('d-none');
            }
            dilSbidNotify('error', 'Bid push failed: ' + errMsg);
        }
    });
}

$.get(DIL_SBID_GET_URL, function(data) {
    if (data && Array.isArray(data.slabs) && data.slabs.length) {
        currentDilSbidSlabs = data.slabs.filter(function(s) { return s && s.mode !== 'auto_off'; });
    }
    dilSbidEnabled = !!(data && data.enabled);
    if (data && data.cvr) currentDilSbidCvr = Object.assign({}, DIL_SBID_CVR_DEFAULTS, data.cvr);
    currentDilSbidView = Object.assign({}, DIL_SBID_VIEW_DEFAULTS, (data && data.views_over) || {});
    currentDilSbidView.down_more = (currentDilSbidView.down_more || []).slice();
    currentDilSbidView.up_more = (currentDilSbidView.up_more || []).slice();
    currentDilSbidCap = Object.assign({}, DIL_SBID_CAP_DEFAULTS, (data && data.cap) || {});
    if (DIL_SBID_EXT) currentDilSbidTables = dilSbidCloneTables(data && data.tables);
    dilSbidPaintCvr();
    dilSbidPaintView();
    dilSbidPaintCap();
    dilSbidPaintMode();
    renderDilSbidTable();
    dilSbidRefreshGrid();
    dilSbidHistLoadTrend();
    dilSbidHistSnapshot();
});
document.getElementById('dil-sbid-enabled').addEventListener('change', function() {
    dilSbidEnabled = !!this.checked;
    dilSbidPaintMode();
    dilSbidRefreshGrid();
    clearTimeout(dilSbidSaveTimer);
    dilSbidSave(false);
});
document.getElementById('dilSbidRuleModal').addEventListener('show.bs.modal', function() {
    renderDilSbidTable();
});
document.getElementById('dilSbidRuleModal').addEventListener('shown.bs.modal', function() {
    if (DIL_SBID_EXT) dilSbidExtPaint();
});
if (DIL_SBID_EXT) {
    document.querySelectorAll('#dilSbidRuleModal .dil-sbid-x-tbody').forEach(function(tbody) {
        const key = tbody.getAttribute('data-table');
        tbody.addEventListener('input', function() {
            dilSbidExtRead(key);
            dilSbidPaintCounts();
            dilSbidRefreshGrid();
            dilSbidScheduleSave();
        });
        tbody.addEventListener('click', function(ev) {
            const btn = ev.target.closest('.dil-sbid-x-del');
            if (!btn) return;
            dilSbidExtDelete(key, parseInt(btn.getAttribute('data-idx'), 10));
        });
    });
    document.querySelectorAll('#dilSbidRuleModal .dil-sbid-x-add').forEach(function(btn) {
        btn.addEventListener('click', function() { dilSbidExtAdd(btn.getAttribute('data-table')); });
    });
    document.getElementById('dil-sbid-cvr-add-down').addEventListener('click', function() { dilSbidCvrAddMore('down'); });
    document.getElementById('dil-sbid-cvr-add-up').addEventListener('click', function() { dilSbidCvrAddMore('up'); });
    document.getElementById('dil-sbid-cvr-table').addEventListener('click', function(ev) {
        const btn = ev.target.closest('.dil-sbid-cvr-x-del');
        if (btn) dilSbidCvrDeleteMore(btn.closest('tr'));
    });
    document.getElementById('dil-sbid-view-add-down').addEventListener('click', function() { dilSbidViewAddMore('down'); });
    document.getElementById('dil-sbid-view-add-up').addEventListener('click', function() { dilSbidViewAddMore('up'); });
    document.getElementById('dil-sbid-view-table').addEventListener('click', function(ev) {
        const btn = ev.target.closest('.dil-sbid-view-x-del');
        if (btn) dilSbidViewDeleteMore(btn.closest('tr'));
    });
}
document.getElementById('dil-sbid-tbody').addEventListener('input', function() {
    dilSbidRead();
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
});
document.getElementById('dil-sbid-tbody').addEventListener('click', function(ev) {
    const btn = ev.target.closest('.dil-sbid-del');
    if (!btn) return;
    dilSbidRead();
    if (currentDilSbidSlabs.length <= 1) return;
    currentDilSbidSlabs.splice(parseInt(btn.getAttribute('data-idx'), 10), 1);
    renderDilSbidTable();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
});
document.getElementById('dil-sbid-add-btn').addEventListener('click', function() {
    dilSbidRead();
    let next = 0;
    currentDilSbidSlabs.forEach(function(s) {
        const max = parseFloat(s.max);
        if (isFinite(max) && max > next && max < 9999) next = max;
    });
    const max = next >= 100 ? 9999 : dilSbidRound(next + 10);
    currentDilSbidSlabs.push({ min: next, max: max, mode: 'dynamic', bid: '' });
    renderDilSbidTable();
    dilSbidScheduleSave();
});
document.getElementById('dil-sbid-apply-btn').addEventListener('click', function() {
    clearTimeout(dilSbidSaveTimer);
    dilSbidSave(true);
    // Save and Apply closes the modal at once; the rules are saved by the server.
    var dilSbidModalEl = document.getElementById('dilSbidRuleModal');
    if (dilSbidModalEl && window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(dilSbidModalEl).hide();
});
document.querySelectorAll('.dil-sbid-push-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        clearTimeout(dilSbidSaveTimer);
        dilSbidApply();
    });
});
document.getElementById('dil-sbid-cvr-table').addEventListener('input', function() {
    dilSbidCvrNow();
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
});
document.getElementById('dil-sbid-view-table').addEventListener('input', function() {
    dilSbidViewNow();
    dilSbidPaintCounts();
    dilSbidRefreshGrid();
    dilSbidScheduleSave();
});
['dil-sbid-cap-min', 'dil-sbid-cap-max'].forEach(function(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('input', function() {
        dilSbidCapNow(false);
        dilSbidRefreshGrid();
        dilSbidScheduleSave();
    });
    el.addEventListener('blur', function() {
        dilSbidCapNow(true);
        dilSbidRefreshGrid();
    });
});
@endif
