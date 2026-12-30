{{-- Button and right-side drawer of Decrease Rule / Increase Rule. Included by channel-price-rule and amazon-decrease-rule, which set $rp, $modalId, $isInc, $Word, $word. Part: priceRuleUiPart = button | modal. --}}
@php
    $prTheme = $isInc ? 'inc' : 'dec';
    $prIcon = $isInc ? 'fa-arrow-up' : 'fa-arrow-down';
@endphp
@if($priceRuleUiPart === 'button')
                    <button type="button" class="btn btn-sm amz-ng-btn amz-ng-{{ $prTheme }}" id="{{ $rp }}-rule-btn"
                        title="Rules: up to 4 column conditions, a CVR trend and a {{ $word }} %. SKUs that match a rule get S PRC = Price {{ $isInc ? 'plus' : 'minus' }} the {{ $word }}.">
                        <i class="fas {{ $prIcon }}"></i> {{ $Word }} Rule
                        <span class="badge" id="{{ $rp }}-rule-count" style="display:none;">0</span>
                    </button>
@endif
@if($priceRuleUiPart === 'modal')
    @once
    <style>
        @include('partials.amazon-rule-drawers', ['amzDrawerPart' => 'css'])
        .amz-ng-btn.btn .badge { margin: 0 !important; padding: 3px 7px; border-radius: 99px; background: rgba(255,255,255,.25) !important; color: #fff !important; font-size: 10.5px; }
        .amz-ng-dec { --a: #e11d48; --b: #f97316; }
        .amz-ng-inc { --a: #059669; --b: #3b82f6; }
        .ng-pr.amz-ng { --w: min(1240px, 97vw); --h: clamp(24px, 3.4vh, 30px); }
        .ng-pr.amz-ng .ng-table { table-layout: fixed; }
        .ng-pr.amz-ng .ng-table td { padding: 6px 5px; }
        .ng-pr.amz-ng .ng-table .form-control, .ng-pr.amz-ng .ng-table .form-select { width: 100%; min-width: 0; max-width: none; margin: 0; font-size: 12px; }
        .ng-pr.amz-ng .ng-table .form-select { padding: 0 22px 0 8px; background-position: right 7px center; background-size: 12px; }
        .ng-pr.amz-ng .ng-table.no-trend :is(th, td):nth-child(6) { display: none; }
        .ng-pr.amz-ng :is(.amz-dec-cond, .amz-inc-cond) { display: flex; flex-direction: column; gap: 3px; }
        .ng-pr.amz-ng :is(.amz-dec-range, .amz-inc-range) { display: flex; gap: 3px; }
        .ng-pr.amz-ng .ng-table :is(.amz-dec-range, .amz-inc-range) input { width: 50%; padding: 0 2px; }
        .ng-pr.amz-ng .ng-table :is(td:first-child, td:nth-child(8), td:last-child) { text-align: center !important; }
        .ng-pr.amz-ng .ng-table td:first-child { color: var(--acc); font-weight: 800; }
        .ng-pr.amz-ng .ng-table tbody tr:first-child td { border-top: 0; }
        .ng-pr.amz-ng .input-group { flex-wrap: nowrap; }
        .ng-pr.amz-ng .input-group .form-control { border-radius: 9px 0 0 9px; }
        .ng-pr.amz-ng .input-group-text { height: var(--h); padding: 0 8px; border: 1.5px solid var(--line); border-left: 0; border-radius: 0 9px 9px 0; background: var(--soft); color: var(--acc); font-weight: 800; }
        .ng-pr.amz-ng :is(.amz-dec-count, .amz-inc-count) { display: inline-block; min-width: 38px; padding: 2px 9px; border-radius: 99px; background: var(--soft); color: var(--acc); font-weight: 800; }
        .ng-pr.amz-ng .amz-gz-del { width: 26px; height: 26px; padding: 0; border: 0; border-radius: 50%; background: none; color: #a3a2b5; font-size: 12px; }
        .ng-pr.amz-ng .amz-gz-del:hover { background: #fee2e2; color: #dc2626; }
        .ng-pr.amz-ng .ng-pr-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
        .ng-pr.amz-ng .ng-pr-bar .form-check { min-height: 0; font-size: 12.5px; }
        .ng-pr.amz-ng .ng-pr-why .input-group { max-width: 380px; }
        .ng-pr.amz-ng .ng-pr-why .ng-btn { padding: 0 14px; border-radius: 0 9px 9px 0; font-size: 12.5px; }
        .ng-pr.amz-ng .ng-pr-out { margin-top: 8px; font-size: 12px; }
        .ng-pr.amz-ng .ng-pr-out:empty { display: none; }
        @media (max-width: 1000px) { .ng-pr.amz-ng .ng-table { min-width: 960px; } }
        .ng-pr.amz-ng .form-check-input:checked { background-color: #22c55e; border-color: #22c55e; }
        .ng-pr.amz-ng .ng-row { flex-wrap: wrap; }
        .ng-pr.amz-ng .ng-help-pop { font-size: 12px; line-height: 1.55; color: var(--mute); }
    </style>
    <script>
        document.addEventListener('click', function(e) {
            document.querySelectorAll('.ng-pr details.ng-help[open]').forEach(function(x) { if (!x.contains(e.target)) x.open = false; });
        });
        document.addEventListener('hidden.bs.modal', function(e) {
            if (e.target.classList && e.target.classList.contains('ng-pr')) e.target.querySelector('details.ng-help').open = false;
        });
    </script>
    @include('partials.rule-drawers-extra')
    @endonce
    <div class="modal fade amz-ng amz-ng-{{ $prTheme }} ng-pr" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Label" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="ng-head">
                    <span class="ng-logo"><i class="fas {{ $prIcon }}"></i></span>
                    <div class="ng-titles">
                        <h5 class="ng-title" id="{{ $modalId }}Label">{{ $Word }} Rule</h5>
                        <div class="ng-sub">SKUs that match a rule get S PRC = Price {{ $isInc ? 'plus' : 'minus' }} the %. The first matching rule from the top wins.</div>
                    </div>
                    <button type="button" class="ng-close" data-bs-dismiss="modal" aria-label="Close"><i class="fas fa-times"></i></button>
                </div>
                <div class="modal-body">
                    <div class="ng-card table-responsive">
                        <table class="ng-table" id="{{ $rp }}-table">
                            <thead>
                                <tr>
                                    <th style="width:4%;text-align:center;">#</th>
                                    <th style="width:16%;">Condition 1</th>
                                    <th style="width:16%;">Condition 2</th>
                                    <th style="width:16%;">Condition 3</th>
                                    <th style="width:16%;">Condition 4</th>
                                    <th style="width:10%;" title="CVR L30 vs the prior period L31-L60 (same as the CVR trend filter, within 0.1% counts as Same)">CVR trend</th>
                                    <th style="width:10%;text-align:center;">{{ $Word }} %</th>
                                    <th style="width:8%;text-align:center;">SKUs</th>
                                    <th style="width:4%;"></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="ng-pr-bar">
                        <button type="button" class="ng-add" id="{{ $rp }}-add"><i class="fas fa-plus"></i> Add rule</button>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $rp }}-only-shown" checked>
                            <label class="form-check-label fw-semibold" for="{{ $rp }}-only-shown">Only the SKUs shown in the table (respects your filters)</label>
                        </div>
                    </div>
                    <div class="ng-card ng-pr-why" id="{{ $rp }}-why-box">
                        <div class="ng-row">
                            <label class="ng-label" for="{{ $rp }}-why-sku">Why is a SKU filled or skipped?</label>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control" id="{{ $rp }}-why-sku" placeholder="Type a SKU, e.g. CONGO 2 BLU" autocomplete="off">
                                <button type="button" class="ng-btn ng-btn-ghost" id="{{ $rp }}-why-btn">Check</button>
                            </div>
                        </div>
                        <div id="{{ $rp }}-why-out" class="ng-pr-out"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <details class="ng-help">
                        <summary>How it works</summary>
                        <div class="ng-help-pop" id="{{ $rp }}-note">A SKU matches a rule when it meets every condition you filled in (From / To are both inclusive, a blank side means no limit). The first matching rule from the top is used. Counts are child SKUs with INV &gt; 0 and a Price (clearance SKUs included). A rule with no condition filled in is ignored, so it can never match every SKU by accident. "Save &amp; fill S PRC" overwrites the S PRC of every matching SKU with Price {{ $isInc ? 'plus' : 'minus' }} the {{ $word }} %, rounded to a retail ending, and it never ends {{ $isInc ? 'below' : 'above' }} the current Price.</div>
                    </details>
                    <div class="ng-status"></div>
                    <button type="button" class="ng-btn ng-btn-ghost" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="ng-btn ng-btn-ghost" id="{{ $rp }}-save">Save rules</button>
                    <button type="button" class="ng-btn ng-btn-main" id="{{ $rp }}-save-fill">Save &amp; fill S PRC</button>
                </div>
            </div>
        </div>
    </div>
@endif
