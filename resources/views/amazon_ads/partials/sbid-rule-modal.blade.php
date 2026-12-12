<style>
        #amazonAdsSbidRuleModal .modal-dialog {
            width: min(1440px, calc(100vw - 1.25rem));
            max-width: calc(100vw - 1.25rem);
            margin: 0.625rem auto;
        }
        #amazonAdsSbidRuleModal .modal-content {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18);
        }
        #amazonAdsSbidRuleModal .modal-header {
            background: #fff;
            border-bottom: 1px solid #e8eef5;
            padding: 14px 18px;
        }
        #amazonAdsSbidRuleModal .modal-title { font-weight: 700; color: #0f172a; letter-spacing: -0.01em; }
        #amazonAdsSbidRuleModal .amz-sbid-sub { color: #64748b; font-size: 12px; font-weight: 500; margin-top: 2px; }
        #amazonAdsSbidRuleModal .modal-body { background: #f4f7fb; padding: 14px 16px 16px; }
        #amazonAdsSbidRuleModal .modal-footer { background: #fff; border-top: 1px solid #e8eef5; padding: 10px 16px; }
        #amazonAdsSbidRuleModal .amz-sbid-thresholds {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 12px;
            padding: 10px 14px;
            border: 1px solid #e6edf5;
            border-radius: 14px;
            background: #fff;
            font-size: 13px;
            color: #334155;
        }
        #amazonAdsSbidRuleModal .amz-sbid-thresholds label { font-weight: 600; margin: 0; }
        #amazonAdsSbidRuleModal .amz-sbid-thresholds .form-control {
            width: 88px;
            min-width: 88px;
            max-width: 88px;
        }
        #amazonAdsSbidRuleModal .amz-sbid-cols {
            display: flex;
            gap: 12px;
            align-items: stretch;
        }
        #amazonAdsSbidRuleModal .amz-sbid-col {
            flex: 1 1 0;
            min-width: 0;
            display: flex;
            flex-direction: column;
            border: 1px solid #e6edf5;
            border-radius: 14px;
            padding: 12px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        #amazonAdsSbidRuleModal .amz-sbid-col-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            position: sticky;
            top: 0;
            z-index: 2;
            margin: -12px -12px 10px;
            padding: 10px 12px;
            background: #fff;
            border-bottom: 1px solid #e8eef5;
            border-radius: 14px 14px 0 0;
        }
        #amazonAdsSbidRuleModal .amz-sbid-title { font-weight: 700; font-size: 14px; color: #0f172a; letter-spacing: -0.01em; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-col-head,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-col-head,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-col-head { justify-content: center; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-title,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-title,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-title {
            color: #fff;
            padding: 4px 12px;
            border-radius: 8px;
            text-align: center;
        }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-title { background: #991b1b; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-title { background: #dc2626; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-title { background: #ec4899; }
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="vlow"] .amz-sbid-min-btn,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="below"] .amz-sbid-min-btn,
        #amazonAdsSbidRuleModal .amz-sbid-col[data-amz-sbid-panel="above"] .amz-sbid-min-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
        }
        #amazonAdsSbidRuleModal .amz-sbid-min-btn { border: 0; background: #f1f5f9; color: #334155; width: 22px; height: 22px; border-radius: 6px; padding: 0; line-height: 1; font-weight: 700; flex-shrink: 0; }
        #amazonAdsSbidRuleModal .amz-sbid-min-btn:hover { background: #e2e8f0; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min { flex: 0 0 40px; padding: 10px 4px; cursor: pointer; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min > :not(.amz-sbid-col-head) { display: none !important; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min .amz-sbid-col-head { flex-direction: column; justify-content: flex-start; height: 100%; margin: 0; padding: 0; gap: 10px; position: static; border: 0; border-radius: 0; background: transparent; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min .amz-sbid-min-btn { position: static; transform: none; }
        #amazonAdsSbidRuleModal .amz-sbid-col.is-min .amz-sbid-title { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; }
        #amazonAdsSbidRuleModal .amz-sbid-chart-canvas { position: relative; width: 100%; height: 150px; }
        #amazonAdsSbidRuleModal .amz-sbid-chart-canvas canvas { display: block; width: 100% !important; height: 150px !important; }
        #amazonAdsSbidRuleModal .amz-sbid-legend { font-size: 12px; margin-top: 8px; color: #334155; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-row {
            display: grid;
            grid-template-columns: 8px minmax(0, 1fr) auto auto 8px;
            gap: 6px;
            align-items: center;
            padding: 2px 0;
        }
        #amazonAdsSbidRuleModal .amz-sbid-leg-head {
            display: grid;
            grid-template-columns: 8px minmax(0, 1fr) auto auto 8px;
            gap: 6px;
            align-items: center;
            padding: 0 0 4px;
            color: #94a3b8;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        #amazonAdsSbidRuleModal .amz-sbid-leg-head span:nth-child(3),
        #amazonAdsSbidRuleModal .amz-sbid-leg-head span:nth-child(4) { text-align: right; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-row strong { font-variant-numeric: tabular-nums; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-pct { color: #94a3b8; font-variant-numeric: tabular-nums; min-width: 2.2rem; text-align: right; }
        #amazonAdsSbidRuleModal .amz-sbid-leg-total { margin-top: 4px; padding-top: 6px; border-top: 1px solid #e2e8f0; font-weight: 700; color: #0f172a; }
        #amazonAdsSbidRuleModal .amz-sbid-sum-all { margin-left: auto; font-weight: 700; color: #0f172a; }
        #amazonAdsSbidRuleModal .amz-sbid-swatch { width: 8px; height: 8px; border-radius: 50%; }
        #amazonAdsSbidRuleModal .amz-sbid-fields { margin-top: 10px; }
        #amazonAdsSbidRuleModal .amz-sbid-field {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 6px 0;
            border-top: 1px solid #eef2f7;
            font-size: 12px;
            color: #334155;
        }
        #amazonAdsSbidRuleModal .amz-sbid-field .form-control { width: 88px; min-width: 88px; max-width: 88px; text-align: right; }
        #amazonAdsSbidRuleModal .amz-sbid-note { margin-top: auto; padding-top: 10px; color: #64748b; font-size: 12px; }
        #amazonAdsSbidRuleModal #amazonAdsSbidRuleSaveBtn { border-radius: 8px; font-weight: 600; padding: 6px 14px; }
        @media (max-width: 960px) {
            #amazonAdsSbidRuleModal .amz-sbid-cols { flex-wrap: wrap; }
            #amazonAdsSbidRuleModal .amz-sbid-col:not(.is-min) { flex-basis: calc(50% - 6px); }
        }
        @media (max-width: 560px) {
            #amazonAdsSbidRuleModal .amz-sbid-col:not(.is-min) { flex-basis: 100%; }
            #amazonAdsSbidRuleModal .amz-sbid-thresholds { display: grid; grid-template-columns: 1fr auto; gap: 8px; }
            #amazonAdsSbidRuleModal .amz-sbid-thresholds > span { grid-column: 1 / -1; margin: 0; }
        }
</style>
<div class="modal fade" id="amazonAdsSbidRuleModal" tabindex="-1" aria-labelledby="amazonAdsSbidRuleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fs-6 mb-0" id="amazonAdsSbidRuleModalLabel">SBID Rule</h5>
                    @if (!empty($ebaySbid))
                    <div class="amz-sbid-sub">This rule applies only to eBay 2. When UB7 and UB1 are both below Low %, use the first available CPC from L1, L2 or L7, then the fallback. eBay has no lifetime Avg CPC. When both exceed High %, use L1 CPC.</div>
                    @else
                    <div class="amz-sbid-sub">Both U7% and U1% below the first threshold use the &lt; Utilized box; both below Low % (but not both below the first threshold) use the second box. Each box uses its CPC multipliers (an L1 or L7 CPC under ${{ number_format(\App\Services\Amazon\AmazonBidUtilizationService::LOW_CPC_THRESHOLD, 2) }} gets +${{ number_format(\App\Services\Amazon\AmazonBidUtilizationService::LOW_CPC_FLAT_ADD, 2) }} instead of the multiplier). If L1, L2, and L7 CPC are missing and Avg CPC exists, SBID = Avg CPC + the box add-on; otherwise the box fallback is used. Both above the high threshold use × L1 CPC. Everything else shows —.</div>
                    @endif
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="amz-sbid-thresholds">
                    <label for="amazonAdsSbidRuleUtilVlow">Very low %</label>
                    <input type="number" step="0.1" class="form-control form-control-sm" id="amazonAdsSbidRuleUtilVlow" name="util_vlow" required title="Both U7% and U1% below this use the first (&lt; Utilized) box. Must be below Low %.">
                    <label for="amazonAdsSbidRuleUtilLow">Low %</label>
                    <input type="number" step="0.1" class="form-control form-control-sm" id="amazonAdsSbidRuleUtilLow" name="util_low" required title="Both U7% and U1% must be below this">
                    <label for="amazonAdsSbidRuleUtilHigh">High %</label>
                    <input type="number" step="0.1" class="form-control form-control-sm" id="amazonAdsSbidRuleUtilHigh" name="util_high" required title="Both U7% and U1% must be above this">
                    <span class="text-muted">Counts include all campaigns matching the current filters.</span>
                    <span class="amz-sbid-sum-all">Sum of counts: <span id="amazonAdsSbidSumAll">0</span></span>
                </div>
                <div class="amz-sbid-cols">
                    <div class="amz-sbid-col" data-amz-sbid-panel="vlow">
                        <div class="amz-sbid-col-head">
                            <div class="amz-sbid-title" id="amzSbidTitleVlow" title="Both U7% and U1% are below the Very low % threshold">&#60; Utilized 30</div>
                            <button type="button" class="amz-sbid-min-btn" title="Minimize < Utilized 30" aria-label="Minimize < Utilized 30">−</button>
                        </div>
                        <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-vlow"></canvas></div>
                        <div class="amz-sbid-legend" id="amz-sbid-leg-vlow"></div>
                        <div class="amz-sbid-fields">
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleVlowMultL1">× L1 CPC</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowMultL1" name="vlow_mult_l1" required>
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleVlowMultL2">× L2 CPC</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowMultL2" name="vlow_mult_l2" required>
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleVlowMultL7">× L7 CPC</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowMultL7" name="vlow_mult_l7" required>
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleVlowAvgCpcAdd">Avg CPC +</label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowAvgCpcAdd" name="vlow_avg_cpc_add" required title="Added to Avg CPC when L1, L2, and L7 CPC are missing">
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleVlowFallback">Fallback</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleVlowFallback" name="vlow_fallback" required title="Used when L1, L2, and L7 CPC are missing and Avg CPC is missing">
                            </div>
                        </div>
                    </div>
                    <div class="amz-sbid-col" data-amz-sbid-panel="below">
                        <div class="amz-sbid-col-head">
                            <div class="amz-sbid-title" id="amzSbidTitleBelow" title="Both U7% and U1% are below the Low % threshold, but not both below the Very low % threshold">30 to 66 Utilized</div>
                            <button type="button" class="amz-sbid-min-btn" title="Minimize 30 to 66 Utilized" aria-label="Minimize 30 to 66 Utilized">−</button>
                        </div>
                        <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-below"></canvas></div>
                        <div class="amz-sbid-legend" id="amz-sbid-leg-below"></div>
                        <div class="amz-sbid-fields">
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleLowMultL1">× L1 CPC</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleLowMultL1" name="both_low_mult_l1" required>
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleLowMultL2">× L2 CPC</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleLowMultL2" name="both_low_mult_l2" required>
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleLowMultL7">× L7 CPC</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleLowMultL7" name="both_low_mult_l7" required>
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleAvgCpcAdd">Avg CPC +</label>
                                <input type="number" step="0.01" min="0" class="form-control form-control-sm" id="amazonAdsSbidRuleAvgCpcAdd" name="avg_cpc_add" required title="Added to Avg CPC when L1, L2, and L7 CPC are missing">
                            </div>
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleBothLowFallback">Fallback</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleBothLowFallback" name="both_low_fallback" required title="Used when L1, L2, and L7 CPC are missing and Avg CPC is missing">
                            </div>
                        </div>
                    </div>
                    <div class="amz-sbid-col" data-amz-sbid-panel="mid">
                        <div class="amz-sbid-col-head">
                            <div class="amz-sbid-title" title="U7% and U1% are not both below the low threshold and not both above the high threshold">Between</div>
                            <button type="button" class="amz-sbid-min-btn" title="Minimize Between" aria-label="Minimize Between">−</button>
                        </div>
                        <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-mid"></canvas></div>
                        <div class="amz-sbid-legend" id="amz-sbid-leg-mid"></div>
                        <div class="amz-sbid-note">SBID shows — for these campaigns.</div>
                    </div>
                    <div class="amz-sbid-col" data-amz-sbid-panel="above">
                        <div class="amz-sbid-col-head">
                            <div class="amz-sbid-title" id="amzSbidTitleAbove" title="Both utilization values are above the High % threshold">&#62; 99% Utilized</div>
                            <button type="button" class="amz-sbid-min-btn" title="Minimize > 99% Utilized" aria-label="Minimize > 99% Utilized">−</button>
                        </div>
                        <div class="amz-sbid-chart-canvas"><canvas id="amz-sbid-chart-above"></canvas></div>
                        <div class="amz-sbid-legend" id="amz-sbid-leg-above"></div>
                        <div class="amz-sbid-fields">
                            <div class="amz-sbid-field">
                                <label class="mb-0" for="amazonAdsSbidRuleHighMultL1">× L1 CPC</label>
                                <input type="number" step="0.01" class="form-control form-control-sm" id="amazonAdsSbidRuleHighMultL1" name="both_high_mult_l1" required>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <div class="small text-danger me-auto d-none" id="amazonAdsSbidRuleModalError" role="alert"></div>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-sm btn-primary" id="amazonAdsSbidRuleSaveBtn">Save &amp; refresh grid</button>
            </div>
        </div>
    </div>
</div>
