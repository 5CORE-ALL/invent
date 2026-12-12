<style>
        #amazonAdsBgtRulesModal .modal-dialog {
            width: calc(100vw - 0.75rem);
            max-width: calc(100vw - 0.75rem);
            height: calc(100vh - 0.75rem);
            max-height: calc(100vh - 0.75rem);
            margin: 0.375rem auto;
        }
        #amazonAdsBgtRulesModal .modal-content {
            height: 100%;
            max-height: 100%;
            display: flex;
            flex-direction: column;
            border: 0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18);
        }
        #amazonAdsBgtRulesModal .modal-header {
            background: #fff;
            border-bottom: 1px solid #e8eef5;
            padding: 8px 12px;
            flex: 0 0 auto;
        }
        #amazonAdsBgtRulesModal .modal-title { font-weight: 700; color: #0f172a; letter-spacing: -0.01em; }
        #amazonAdsBgtRulesModal.amz-bgt-mode-hl .modal-header { border-top: 4px solid #7c3aed; }
        #amazonAdsBgtRulesModal.amz-bgt-mode-hl .modal-title { color: #5b21b6; }
        #amazonAdsBgtRulesModal .amz-bgt-sub {
            color: #64748b;
            font-size: 11px;
            font-weight: 500;
            margin-top: 1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: calc(100vw - 5rem);
        }
        #amazonAdsBgtRulesModal .modal-body {
            background: #f4f7fb;
            overflow-x: hidden;
            overflow-y: auto;
            padding: 8px;
            flex: 1 1 auto;
            min-height: 0;
            display: flex;
            flex-direction: column;
        }
        #amazonAdsBgtRulesModal .modal-footer {
            background: #fff;
            border-top: 1px solid #e8eef5;
            padding: 6px 12px;
            flex: 0 0 auto;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar {
            flex: 0 0 auto;
            align-self: stretch;
            width: 100%;
            max-width: none;
            flex-direction: column;
            align-items: stretch;
            gap: 10px;
            margin-bottom: 8px;
            padding: 12px 14px 14px;
            overflow: visible;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-col-head { margin: 0; flex: 0 0 auto; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-title { font-size: 16px; }
        #amazonAdsBgtRulesModal .amz-bgt-sum-sub { color: #64748b; font-size: 12px; font-weight: 500; margin-top: 1px; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badges { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge {
            display: flex; flex-direction: column; justify-content: center; min-width: 92px;
            padding: 8px 12px; border-radius: 10px; background: #fff;
            border: 1px solid #e8eef5; border-left: 4px solid var(--bgt-c, #64748b); line-height: 1.15;
        }
        #amazonAdsBgtRulesModal .amz-bgt-budget-amt { font-size: 16px; font-weight: 800; color: #0f172a; font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-n { margin-top: 3px; font-size: 13px; font-weight: 700; color: #334155; font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-day { margin-top: 2px; font-size: 11px; font-weight: 600; color: #64748b; font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total {
            min-width: 148px; background: #0f766e; border: 0; margin-left: auto;
        }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total .amz-bgt-budget-amt { font-size: 12px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #ccfbf1; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total .amz-bgt-budget-n { font-size: 22px; color: #fff; }
        #amazonAdsBgtRulesModal .amz-bgt-budget-badge--total .amz-bgt-budget-day { color: #ccfbf1; }
        #amazonAdsBgtRulesModal .amz-bgt-sum-body {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            align-items: stretch;
            min-width: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart {
            flex: 1 1 auto;
            flex-direction: column;
            align-items: stretch;
            gap: 8px;
            margin: 0;
            min-width: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart-canvas { flex: 0 0 180px; width: 100%; height: 180px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart-canvas,
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-chart-canvas canvas { height: 180px !important; flex-basis: 180px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-legend {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            margin: 0;
            flex: 0 0 auto;
            font-size: 13px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-row {
            display: inline-flex;
            width: auto;
            gap: 6px;
            align-items: center;
            background: #f8fafc;
            border: 1px solid #e8eef5;
            border-radius: 999px;
            padding: 4px 10px;
            font-size: 13px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-row strong { font-size: 14px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-total {
            border-top: 0;
            margin: 0;
            padding: 4px 10px;
            background: #0f172a;
            color: #fff;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-leg-total .amz-bgt-leg-pct { color: #cbd5e1; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-swatch { width: 10px; height: 10px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .table-responsive { flex: 1 1 300px; width: auto; min-width: 280px; max-width: 420px; overflow: visible; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table {
            display: table;
            width: 100%;
            height: 100%;
            border: 1px solid #e8eef5;
            border-radius: 10px;
            overflow: hidden;
            font-size: 14px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table thead { display: table-header-group; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tbody { display: table-row-group; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr { display: table-row; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table th,
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td {
            display: table-cell;
            padding: 7px 12px;
            font-size: 14px;
            line-height: 1.3;
            border-color: #eef2f7;
            background: #fff;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table thead th { font-size: 11px; padding: 8px 12px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td:first-child { font-weight: 600; color: #0f172a; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr.fw-semibold td { background: #eff6ff; font-size: 15px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min {
            flex: 0 0 auto;
            flex-direction: row;
            width: 100%;
            height: auto;
            min-width: 0;
            padding: 6px 8px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min .amz-bgt-col-head { flex-direction: row; height: auto; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min .amz-bgt-title { writing-mode: horizontal-tb; transform: none; font-size: 12px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar.is-min .amz-bgt-sum-sub { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-cols {
            display: flex;
            flex-wrap: wrap;
            align-items: stretch;
            align-content: flex-start;
            gap: 8px;
            width: 100%;
            min-width: 0;
            min-height: 0;
            flex: 0 0 auto;
            overflow: visible;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col {
            flex: 1 1 calc((100% - 24px) / 4);
            max-width: calc((100% - 24px) / 4);
            min-width: 0;
            min-height: 0;
            display: flex;
            flex-direction: column;
            border: 1px solid #e6edf5;
            border-radius: 10px;
            padding: 8px;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
            overflow: auto;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col-head { display: flex; align-items: center; justify-content: space-between; gap: 4px; margin-bottom: 4px; }
        #amazonAdsBgtRulesModal .amz-bgt-title {
            font-weight: 700;
            font-size: 12px;
            color: #0f172a;
            letter-spacing: -0.01em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        #amazonAdsBgtRulesModal .amz-bgt-head-actions { display: flex; align-items: center; gap: 4px; flex-shrink: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-min-btn,
        #amazonAdsBgtRulesModal .amz-bgt-exp-btn { border: 0; background: #f1f5f9; color: #334155; width: 22px; height: 22px; border-radius: 6px; padding: 0; line-height: 1; font-weight: 700; flex-shrink: 0; font-size: 13px; }
        #amazonAdsBgtRulesModal .amz-bgt-min-btn:hover,
        #amazonAdsBgtRulesModal .amz-bgt-exp-btn:hover { background: #e2e8f0; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-exp-btn { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-cols.is-expanded .amz-bgt-col:not(.is-max) { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-max { flex: 1 1 100%; min-width: 0; max-width: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-max .amz-bgt-chart-canvas { height: 220px; flex: 0 0 220px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-max .amz-bgt-chart-canvas canvas { height: 220px !important; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min { flex: 0 0 40px; width: 40px; max-width: 40px; min-width: 40px; padding: 10px 4px; cursor: pointer; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min > :not(.amz-bgt-col-head) { display: none !important; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-col-head { flex-direction: column; justify-content: flex-start; height: 100%; margin: 0; gap: 10px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-title { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; }
        #amazonAdsBgtRulesModal .amz-bgt-chart { display: flex; flex-direction: column; margin-bottom: 4px; flex: 0 0 auto; }
        #amazonAdsBgtRulesModal .amz-bgt-chart-canvas { position: relative; width: 100%; height: 64px; flex: 0 0 64px; }
        #amazonAdsBgtRulesModal .amz-bgt-chart-canvas canvas { display: block; width: 100% !important; height: 64px !important; }
        #amazonAdsBgtRulesModal .amz-bgt-legend { width: 100%; font-size: 10px; margin-top: 2px; color: #334155; line-height: 1.2; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-row {
            display: grid;
            grid-template-columns: 8px minmax(0, 1fr) auto auto 8px;
            gap: 4px;
            align-items: center;
            padding: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-leg-row strong { font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-row.text-muted > span { grid-column: 1 / -1; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-total { font-weight: 700; border-top: 1px solid #e2e8f0; margin-top: 2px; padding-top: 2px; }
        #amazonAdsBgtRulesModal .amz-bgt-count-total td { font-weight: 700; background: #f8fafc; }
        #amazonAdsBgtRulesModal .amz-bgt-leg-pct { color: #94a3b8; font-variant-numeric: tabular-nums; min-width: 2.2rem; text-align: right; }
        #amazonAdsBgtRulesModal .amz-bgt-swatch { width: 8px; height: 8px; border-radius: 50%; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table { font-size: 11px; margin-bottom: 0; border-color: #e8eef5; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            border-color: #e8eef5;
            white-space: nowrap;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table th,
        #amazonAdsBgtRulesModal .amz-bgt-col .table td { padding: 1px 3px; border-color: #eef2f7; vertical-align: middle; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) th:first-child,
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) td:first-child { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-sum-table tr.fw-semibold { background: #f8fafc; }
        #amazonAdsBgtRulesModal .amz-bgt-col .form-control-sm {
            padding: 0 2px;
            font-size: 11px;
            min-width: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
            box-shadow: none;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .form-control-sm:focus {
            border: 0;
            background: transparent;
            box-shadow: none;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger {
            border: 0;
            background: transparent;
            box-shadow: none;
            padding: 0;
            line-height: 1;
            font-size: 0.8em;
            border-radius: 0;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:hover,
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:focus,
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:disabled {
            border: 0;
            background: transparent;
            box-shadow: none;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:disabled { opacity: 0.35; }
        #amazonAdsBgtRulesModal .amz-bgt-add,
        #amazonAdsBgtRulesModal .amz-bgt-save {
            width: 100%;
            border-radius: 6px;
            font-weight: 600;
            padding: 3px 8px;
            font-size: 12px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-add { margin-top: auto; border-style: dashed; }
        #amazonAdsBgtRulesModal .amz-auto-sync-btn {
            border-radius: 999px;
            font-weight: 700;
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            color: #64748b;
            min-width: 168px;
        }
        #amazonAdsBgtRulesModal .amz-auto-sync-btn.is-on {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }
        #amazonAdsBgtRulesModal #amazonAdsBgtSaveApplyBtn {
            font-weight: 700;
            border-radius: 8px;
            padding: 6px 16px;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table-responsive { margin-bottom: 0; flex: 1 1 auto; min-height: 0; overflow: auto; }
        /* BGT Rules modal polish: three roomy cards per row, readable tables, compact Sum. */
        #amazonAdsBgtRulesModal .modal-header { padding: 12px 18px; }
        #amazonAdsBgtRulesModal .modal-title { font-size: 17px !important; }
        #amazonAdsBgtRulesModal .modal-body { padding: 12px; gap: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-cols { gap: 12px; }
        #amazonAdsBgtRulesModal .amz-bgt-col {
            flex: 1 1 calc((100% - 24px) / 3);
            max-width: calc((100% - 24px) / 3);
            min-width: 300px;
            padding: 10px 14px 14px;
            border-radius: 12px;
            border: 1px solid #e3eaf3;
            border-top: 3px solid #0f766e;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
        }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar { border-top-color: #0f172a; margin-bottom: 12px; gap: 10px; }
        @media (max-width: 1100px) {
            #amazonAdsBgtRulesModal .amz-bgt-col { flex-basis: calc((100% - 12px) / 2); max-width: calc((100% - 12px) / 2); }
        }
        @media (max-width: 720px) {
            #amazonAdsBgtRulesModal .amz-bgt-col { flex-basis: 100%; max-width: 100%; min-width: 0; }
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols {
            flex-wrap: nowrap;
            /* Every card is as tall as the tallest one; each shows its whole table, no inner scrollbar. */
            align-items: stretch;
            overflow-x: auto;
            overflow-y: visible;
            padding-bottom: 10px;
            scroll-snap-type: x proximity;
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col {
            flex: 0 0 340px;
            width: 340px;
            min-width: 340px;
            max-width: 340px;
            scroll-snap-align: start;
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) { height: auto; overflow: visible; }
        /* Card header on one line: title on the left, the count badges (they change with the data) in the middle,
           expand / minimize on the right. */
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head {
            display: grid;
            grid-template-columns: minmax(0, auto) minmax(0, 1fr) auto;
            align-items: center;
            column-gap: 8px;
            flex-wrap: nowrap;
            white-space: nowrap;
        }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head > .amz-bgt-title { grid-column: 1; justify-self: start; min-width: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head > .amz-bgt-count-badges { grid-column: 2; justify-self: center; margin: 0; flex-wrap: nowrap; min-width: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) > .amz-bgt-col-head > .amz-bgt-head-actions { grid-column: 3; justify-self: end; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) .amz-bgt-count-badge { font-size: 11px; padding: 3px 7px; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) .table-responsive { flex: 1 1 auto; overflow: visible; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col:not(.is-min) .amz-bgt-add { margin-top: 8px; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col.is-min { flex: 0 0 40px; width: 40px; min-width: 40px; max-width: 40px; }
        #amazonAdsBgtRulesModal .amz-bgt-cols > .amz-bgt-col.is-max { flex: 1 0 100%; width: auto; min-width: 100%; max-width: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col-head { padding-bottom: 8px; margin-bottom: 8px; border-bottom: 1px solid #eef2f7; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-col-head { border-bottom: 0; padding-bottom: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-title { font-size: 14px; }
        #amazonAdsBgtRulesModal .amz-bgt-min-btn,
        #amazonAdsBgtRulesModal .amz-bgt-exp-btn { width: 26px; height: 26px; border-radius: 8px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) { font-size: 13px; width: 100%; border-collapse: separate; border-spacing: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) thead th {
            font-size: 10px; padding: 7px 8px; background: #f1f5f9; border-color: #e6edf5; text-align: left;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) thead th.text-center { text-align: center; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) td { padding: 4px 6px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) tbody tr:hover td { background: #f8fafc; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) .form-control-sm {
            padding: 4px 8px; font-size: 13px; border: 1px solid #e2e8f0; border-radius: 6px; background: #fff; color: #0f172a;
        }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) .form-control-sm:focus {
            border-color: #0f766e; background: #fff; box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.15);
        }
        #amazonAdsBgtRulesModal .amz-bgt-col td.amz-bgt-cnt { width: 64px; font-size: 13px; font-weight: 700; color: #0f766e; font-variant-numeric: tabular-nums; background: #f0fdfa; }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger { color: #ef4444; font-size: 0.9em; padding: 5px 7px; border-radius: 6px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .btn-outline-danger:hover:not(:disabled) { background: #fef2f2; color: #dc2626; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table-responsive { margin-bottom: 10px; }
        #amazonAdsBgtRulesModal .amz-bgt-add { padding: 6px 10px; font-size: 13px; border-radius: 8px; border-width: 1.5px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table { height: auto; font-size: 13px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table th,
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td { padding: 5px 12px; font-size: 13px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table td.text-end { font-variant-numeric: tabular-nums; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr.amz-bgt-count-total td { background: #f1f5f9; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .amz-bgt-sum-table tr.fw-semibold td { background: #0f766e; color: #fff; font-size: 14px; }
        #amazonAdsBgtRulesModal .amz-bgt-col.amz-bgt-sumbar .table-responsive { flex: 0 1 380px; min-width: 260px; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badges { display: inline-flex; align-items: center; gap: 4px; margin: 0 auto 0 8px; flex-shrink: 0; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badge { background: #0f766e; color: #fff; font-size: 12px; font-weight: 700; line-height: 1; padding: 4px 9px; border-radius: 999px; font-variant-numeric: tabular-nums; white-space: nowrap; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badge.is-partial { background: #f59e0b; }
        #amazonAdsBgtRulesModal .amz-bgt-count-badge.is-nomatch { background: #e2e8f0; color: #475569; }
        #amazonAdsBgtRulesModal .amz-bgt-col.is-min .amz-bgt-count-badges { display: none; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) tfoot td { background: #f1f5f9; border-top: 2px solid #cbd5e1; font-weight: 700; padding: 5px 6px; }
        #amazonAdsBgtRulesModal .amz-bgt-col .table:not(.amz-bgt-sum-table) tfoot td.amz-bgt-foot-label { text-align: left; padding-left: 10px; color: #475569; font-size: 12px; text-transform: uppercase; letter-spacing: 0.03em; }
        #amazonAdsBgtRulesModal .amz-bgt-col td.amz-bgt-cnt-sum { background: #ccfbf1; font-size: 14px; }
</style>
    <div class="modal fade" id="amazonAdsBgtRulesModal" tabindex="-1" aria-labelledby="amazonAdsBgtRulesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fs-6 mb-0" id="amazonAdsBgtRulesModalLabel">BGT Rules</h5>
                        @if (!empty($ebayBgt))
                        <div class="amz-bgt-sub" id="amazonAdsBgtRulesModalSub">eBay 2 uses L30 ACOS, L30 CVR and inventory Dil for SBGT, then applies its own BGT CAP. Save and apply updates the shared Amazon bands.</div>
                        @else
                        <div class="amz-bgt-sub" id="amazonAdsBgtRulesModalSub">SBGT = Bgt Views + Bgt Cvr + BGT ACOS + BGT PRC + Bgt Reviews + Bgt Dil + Bgt GPFT + Bgt FLAG. Save and apply writes every rule, then refreshes the page. Auto Push &amp; Pull, when on, pulls live Amazon BGT and BID and pushes only mismatches.</div>
                        @endif
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="amz-bgt-col amz-bgt-sumbar" data-amz-bgt-panel="sum">
                            <div class="amz-bgt-col-head">
                                <div>
                                    <div class="amz-bgt-title" title="{{ !empty($ebayBgt) ? 'Suggested eBay 2 budgets after any enabled caps.' : 'SBGT = Bgt Views + Bgt Cvr + BGT ACOS + BGT PRC + Bgt Reviews + Bgt Dil + Bgt GPFT + Bgt FLAG. The total is floored. A total of 0 pauses the campaign.' }}">Sum</div>
                                    <div class="amz-bgt-sum-sub">Each badge is one daily budget: campaign count, and what that group costs per day. Daily budget is the sum.</div>
                                </div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-min-btn" title="Minimize Sum" aria-label="Minimize Sum">−</button></span>
                            </div>
                            <div class="amz-bgt-budget-badges" id="amz-bgt-budget-badges"></div>
                        </div>
                    <div class="amz-bgt-cols">
                        <div class="amz-bgt-col" data-amz-bgt-panel="acos">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive L30 ACOS% range. Use 9999 on To for the highest band. A $0 here is added as zero.{{ empty($ebayBgt) ? ' The campaign pauses only when the six-part SBGT total is $0.' : '' }}">BGT Vs ACOS</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs ACOS" aria-label="Minimize BGT Vs ACOS">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>SBGT</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtRuleAddBandBtn">Add band</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtRuleModalError" role="alert"></p>
                        </div>

                        @empty($ebayBgt)
                        <div class="amz-bgt-col" data-amz-bgt-panel="views">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Amz page View L7 (parent Sess7). 0 is allowed for From and Bgt Views.">BGT Vs VIEWS</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs VIEWS" aria-label="Minimize BGT Vs VIEWS">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtViewsRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtViewsRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtViewsRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtViewsRuleModalError" role="alert"></p>
                        </div>
                        @endempty

                        <div class="amz-bgt-col" data-amz-bgt-panel="cvr">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="{{ !empty($ebayBgt) ? 'Inclusive L30 campaign CVR (sold ÷ clicks × 100).' : 'Inclusive Amz page CVR L30 (parent A L30 ÷ Sess30 × 100).' }} 0 is allowed for From and Bgt Cvr.">BGT Vs CVR</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs CVR" aria-label="Minimize BGT Vs CVR">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtCvrRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtCvrRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtCvrRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtCvrRuleModalError" role="alert"></p>
                        </div>

                        @empty($ebayBgt)
                        <div class="amz-bgt-col" data-amz-bgt-panel="prc">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Price range (Amz list, else LMP). 0 is allowed for From and Bgt Prc.">BGT PRC</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT PRC" aria-label="Minimize BGT PRC">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtPrcRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtPrcRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtPrcRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtPrcRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="reviews">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Reviews star range, same rating as the Reviews column.">BGT Vs REVIEWS</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs REVIEWS" aria-label="Minimize BGT Vs REVIEWS">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtReviewsRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Cap BGT</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtReviewsRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtReviewsRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtReviewsRuleModalError" role="alert"></p>
                        </div>
                        @endempty

                        <div class="amz-bgt-col" data-amz-bgt-panel="dil">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Dil% (ovl30 ÷ Inv × 100). Defaults: Pink 50%+, Green 25–50, Red under 25. 0 is allowed for From and Bgt Dil.">BGT Vs Dil</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs Dil" aria-label="Minimize BGT Vs Dil">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtDilRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From</th>
                                            <th>To</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtDilRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtDilRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtDilRuleModalError" role="alert"></p>
                        </div>

                        @empty($ebayBgt)
                        <div class="amz-bgt-col" data-amz-bgt-panel="gpft">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Inclusive Avg GPFT % of the campaign's SKU(s) (the GPFT column, same as /amazon-tabulator-view; a PARENT campaign uses the average of its child SKUs). First matching slab wins, top to bottom. Negative From, To, and Bgt are allowed. Default budgets are 0 until you set them.">BGT Vs GPFT%</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs GPFT%" aria-label="Minimize BGT Vs GPFT%">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtGpftRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>From %</th>
                                            <th>To %</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtGpftRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtGpftRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtGpftRuleModalError" role="alert"></p>
                        </div>

                        <div class="amz-bgt-col" data-amz-bgt-panel="flag">
                            <div class="amz-bgt-col-head">
                                <div class="amz-bgt-title" title="Only campaigns with a green flag (L30 spend and L30 ACOS% below GPFT%, the Flag column). The slab input is the gap = GPFT% − ACOS% in percentage points. First matching slab wins, top to bottom. Negative From, To, and Bgt are allowed. Default budgets are 0 until you set them. Campaigns without a flag get nothing from this rule.">BGT Vs FLAG</div>
                                <span class="amz-bgt-head-actions"><button type="button" class="amz-bgt-exp-btn" title="Expand" aria-label="Expand">⤢</button><button type="button" class="amz-bgt-min-btn" title="Minimize BGT Vs FLAG" aria-label="Minimize BGT Vs FLAG">−</button></span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered align-middle mb-0" id="amazonAdsBgtFlagRuleTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th title="Gap = GPFT% − ACOS% (percentage points)">From %</th>
                                            <th>To %</th>
                                            <th>Bgt</th>
                                            <th class="text-center">Count</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="amazonAdsBgtFlagRuleBandsBody"></tbody>
                                </table>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-primary amz-bgt-add" id="amazonAdsBgtFlagRuleAddBandBtn">Add slab</button>
                            <p class="small text-danger mb-0 mt-2 d-none" id="amazonAdsBgtFlagRuleModalError" role="alert"></p>
                        </div>
                        @endempty
                        </div>
                    </div>
                <div class="modal-footer">
                    <div class="small text-muted me-auto" id="amz-bgt-status"></div>
                    @empty($ebayBgt)
                    <button type="button" class="btn btn-sm amz-auto-sync-btn" id="amazonAdsAutoPushPullBtn" aria-pressed="false" title="When on, each page load pulls live Amazon BGT and BID and pushes only values that differ. SBGT 0 pauses.">Auto Push &amp; Pull: OFF</button>
                    @endempty
                    <button type="button" class="btn btn-sm btn-primary" id="amazonAdsBgtSaveApplyBtn">Save and apply</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
