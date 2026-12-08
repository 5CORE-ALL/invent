@extends('layouts.vertical', ['title' => 'CP Master', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    @vite(['node_modules/admin-resources/rwd-table/rwd-table.min.css'])
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.dataTables.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">

    <style>
        .table-responsive {
            position: relative;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            max-height: 600px;
            overflow-x: auto;
            overflow-y: auto;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            background-color: white;
        }

        .table-responsive thead th {
            position: sticky;
            top: 0;
            background: linear-gradient(135deg, #2c6ed5 0%, #1a56b7 100%) !important;
            color: white;
            z-index: 15;
            padding: 15px 18px;
            font-weight: 600;
            border-bottom: none;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
            font-size: 13px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            transition: all 0.2s ease;
            text-align: center;
        }

        .table-responsive thead th:hover {
            background: linear-gradient(135deg, #1a56b7 0%, #0a3d8f 100%) !important;
        }

        /* Keep CP$ visible while the rest of the table scrolls horizontally.
           Avoid transition:all on these cells — it breaks position:sticky. */
        #row-callback-datatable th.pm-freeze-cp,
        #row-callback-datatable td.pm-freeze-cp {
            position: sticky;
            left: 0;
            min-width: 92px;
            white-space: nowrap;
            background: #fff !important;
            background-clip: padding-box;
            box-shadow: 2px 0 6px rgba(15, 23, 42, 0.14);
            transition: background-color 0.2s ease, color 0.2s ease !important;
        }

        #row-callback-datatable td.pm-freeze-cp {
            z-index: 5;
        }

        #row-callback-datatable thead th.pm-freeze-cp {
            left: 0 !important;
            z-index: 20 !important;
            background: linear-gradient(135deg, #2c6ed5 0%, #1a56b7 100%) !important;
            color: #fff !important;
            box-shadow: 2px 0 6px rgba(15, 23, 42, 0.18), 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        #row-callback-datatable thead th.pm-freeze-cp:hover {
            background: linear-gradient(135deg, #1a56b7 0%, #0a3d8f 100%) !important;
        }

        #row-callback-datatable tbody tr:nth-child(even) td.pm-freeze-cp {
            background: #f8fafc !important;
        }

        #row-callback-datatable tbody tr.pm-parent-row td.pm-freeze-cp {
            background: #fffef2 !important;
        }

        #row-callback-datatable tbody tr:hover td.pm-freeze-cp {
            background: #e8f0fe !important;
        }

        .table-responsive thead input {
            background-color: rgba(255, 255, 255, 0.9);
            border: none;
            border-radius: 4px;
            color: #333;
            padding: 6px 10px;
            margin-top: 8px;
            font-size: 12px;
            width: 100%;
            transition: all 0.2s;
        }

        .table-responsive thead input:focus {
            background-color: white;
            box-shadow: 0 0 0 2px rgba(26, 86, 183, 0.3);
            outline: none;
        }

        .table-responsive thead input::placeholder {
            color: #8e9ab4;
            font-style: italic;
        }

        .table-responsive thead select.missing-data-filter {
            background-color: rgba(255, 255, 255, 0.9);
            border: 1px solid #ddd;
            border-radius: 4px;
            color: #333;
            transition: all 0.2s;
        }

        .table-responsive thead select.missing-data-filter:focus {
            background-color: white;
            border-color: #1a56b7;
            box-shadow: 0 0 0 2px rgba(26, 86, 183, 0.3);
            outline: none;
        }

        .table-responsive thead select.missing-data-filter option[value="missing"]:checked {
            background-color: #fecaca;
            color: #dc2626;
            font-weight: bold;
        }

        .table-responsive thead select.missing-data-filter[value="missing"] {
            background-color: #fecaca;
            color: #dc2626;
            font-weight: bold;
            border-color: #ef4444;
        }

        .status-badges-full {
            width: 100%;
            flex-wrap: wrap;
        }
        .status-badges-full .status-badge-item {
            flex: 1;
            min-width: 100px;
            padding: 10px 16px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 700;
            color: #000;
            text-align: center;
            white-space: nowrap;
        }
        .status-badges-full .status-badge-item.bg-active { background-color: #bbf7d0; }
        .status-badges-full .status-badge-item.bg-inactive { background-color: #fecaca; }
        .status-badges-full .status-badge-item.bg-dc { background-color: #fecaca; }
        .status-badges-full .status-badge-item.bg-upcoming { background-color: #fefce8; }
        .status-badges-full .status-badge-item.bg-2bdc { background-color: #bfdbfe; }
        .status-badges-full .status-badge-item.bg-zero-inv { 
            background-color: #fed7aa; 
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .status-badges-full .status-badge-item.bg-zero-inv:hover {
            background-color: #fdba74;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .status-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            vertical-align: middle;
        }

        /* Product master — STATUS column (header + cells + filter menu) */
        .table-responsive thead th.pm-status-col {
            background: #284a9e !important;
            color: #fff !important;
            vertical-align: top;
            padding: 10px 8px 8px;
            border-color: rgba(255, 255, 255, 0.12) !important;
            text-transform: none;
        }

        .table-responsive thead th.pm-status-col:hover {
            background: #3257b0 !important;
        }

        .pm-status-header-label {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-align: center;
            color: #fff;
            margin-bottom: 6px;
        }

        /* Clickable column label = sort toggle */
        .pm-sort-label {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            cursor: pointer;
            user-select: none;
        }
        .pm-sort-label .pm-sort-arrow {
            font-size: 9px;
            opacity: 0.55;
        }
        .pm-sort-label:hover .pm-sort-arrow,
        .pm-sort-label.is-active .pm-sort-arrow {
            opacity: 1;
        }
        .pm-sort-label.is-active {
            text-decoration: underline;
        }

        .pm-status-filter-wrap {
            position: relative;
            width: 100%;
        }

        .pm-status-filter-trigger {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 6px 8px;
            font-size: 11px;
            font-weight: 600;
            color: #fff;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.35);
            border-radius: 10px;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .pm-status-filter-trigger:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .pm-status-filter-trigger.pm-status-filter-trigger--alert {
            background: rgba(254, 202, 202, 0.95);
            color: #b91c1c;
            border-color: #ef4444;
        }

        .pm-status-filter-menu {
            display: none;
            list-style: none;
            margin: 0;
            padding: 8px;
            background: rgba(30, 34, 42, 0.88);
            -webkit-backdrop-filter: blur(12px);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.28);
            border-radius: 14px;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.35);
            z-index: 4000;
        }

        .pm-status-filter-wrap.is-open .pm-status-filter-menu {
            display: block;
        }

        .pm-status-filter-item {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 10px 12px;
            margin: 0;
            border: none;
            border-radius: 10px;
            background: transparent;
            color: #fff;
            font-size: 13px;
            font-weight: 500;
            text-align: left;
            cursor: pointer;
            transition: background 0.12s ease;
        }

        .pm-status-filter-item:hover,
        .pm-status-filter-item.is-selected {
            background: #2563eb;
        }

        .pm-status-filter-check {
            display: inline-flex;
            width: 18px;
            height: 18px;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 700;
            color: #fff;
            flex-shrink: 0;
        }

        .pm-status-filter-item-spacer {
            width: 18px;
            flex-shrink: 0;
        }

        .pm-status-marble {
            display: inline-block;
            width: 14px;
            height: 14px;
            border-radius: 50%;
            flex-shrink: 0;
            box-shadow:
                inset 2px 2px 4px rgba(255, 255, 255, 0.55),
                inset -2px -3px 5px rgba(0, 0, 0, 0.35);
            vertical-align: middle;
        }

        .pm-status-marble--active {
            background: radial-gradient(circle at 32% 28%, #bbf7d0, #22c55e 42%, #14532d);
        }

        .pm-status-marble--inactive,
        .pm-status-marble--dc {
            background: radial-gradient(circle at 32% 28%, #fecaca, #ef4444 42%, #7f1d1d);
        }

        .pm-status-marble--upcoming {
            background: radial-gradient(circle at 32% 28%, #fffef2, #eab308 45%, #713f12);
        }

        .pm-status-marble--2bdc {
            background: radial-gradient(circle at 32% 28%, #bfdbfe, #2563eb 45%, #1e3a8a);
        }

        .pm-status-marble--muted {
            background: radial-gradient(circle at 32% 28%, #e5e7eb, #9ca3af 45%, #374151);
        }

        .table-responsive tbody td.pm-status-cell {
            color: #4a5568;
            font-weight: 500;
            text-align: center;
            vertical-align: middle;
        }

        .pm-status-cell-inner {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .pm-status-cell-text {
            line-height: 1.2;
        }

        .table-responsive tbody td {
            padding: 12px 18px;
            vertical-align: middle;
            border-bottom: 1px solid #edf2f9;
            font-size: 13px;
            color: #000;
            transition: all 0.2s ease;
            text-align: center;
        }

        .table-responsive tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }

        .table-responsive tbody tr:hover {
            background-color: #e8f0fe;
        }

        .table-responsive tbody tr:hover td {
            color: #000;
        }

        .table-responsive .text-center {
            text-align: center;
        }

        .table {
            margin-bottom: 0;
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .table-responsive .table {
            table-layout: auto;
            width: 100%;
        }
        .table-responsive .table thead th,
        .table-responsive .table tbody td {
            box-sizing: border-box;
        }

        /* Action-column icons: dark color, no box outline */
        .cp-btn, .lp-btn, .cp-history-btn, .sync-web-price-btn, .edit-btn, .duplicate-btn, .delete-btn {
            border: none !important;
            background: transparent !important;
            box-shadow: none !important;
            color: #222 !important;
            padding: 4px 6px !important;
        }

        .cp-btn:hover, .lp-btn:hover, .cp-history-btn:hover, .sync-web-price-btn:hover, .edit-btn:hover, .duplicate-btn:hover, .delete-btn:hover {
            color: #000 !important;
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            transform: none !important;
        }

        .cp-col-history-dot {
            display: inline-block;
            border: none;
            background: none;
            padding: 0 2px;
            margin-left: 4px;
            vertical-align: middle;
            cursor: pointer;
            line-height: 1;
        }
        .cp-col-history-dot span {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #166534;
        }
        .cp-col-history-dot:hover {
            transform: scale(1.25);
        }

        .form-control {
            border: 2px solid #E2E8F0;
            border-radius: 6px;
            padding: 0.75rem;
        }

        #status {
            display: block !important;
            position: static !important;
            width: 100% !important;
            height: auto !important;
            margin: auto !important;
        }

        .dt-buttons .btn {
            margin-left: 10px;
        }

        .modal-header-gradient {
            background: linear-gradient(135deg, #6B73FF 0%, #000DFF 100%);
            border-bottom: 4px solid #4D55E6;
            padding: 1.5rem;
        }

        .modal-footer-gradient {
            background: linear-gradient(135deg, #F8FAFF 0%, #E6F0FF 100%);
            border-top: 4px solid #E2E8F0;
            padding: 1.5rem;
        }

        .rainbow-loader {
            display: none;
            text-align: center;
            padding: 20px;
        }

        .loading-text {
            margin-top: 10px;
            font-weight: bold;
        }

        .checkbox-column {
            width: 40px;
            text-align: center;
            display: table-cell;
        }

        .select-all-checkbox {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .row-checkbox {
            width: 16px;
            height: 16px;
            cursor: pointer;
            pointer-events: auto !important;
            z-index: 1;
            position: relative;
        }
        
        .checkbox-cell {
            pointer-events: auto !important;
            z-index: 1;
            position: relative;
        }

        /* Keep body-row checkboxes from painting over the sticky header while scrolling */
        #row-callback-datatable thead th.checkbox-column {
            z-index: 25;
        }

        .field-operation {
            padding: 10px;
            border-radius: 6px;
            background-color: #f8f9fa;
            transition: all 0.2s;
        }

        .field-operation:hover {
            background-color: #e9ecef;
        }

        #addFieldBtn {
            border-radius: 20px;
            padding: 6px 15px;
        }

        #applyChangesBtn {
            background: linear-gradient(135deg, #2c6ed5 0%, #1a56b7 100%);
            border: none;
        }

        .remove-field {
            width: 36px;
            height: 36px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 4px;
        }

        .custom-toast {
            z-index: 2000;
            max-width: 400px;
            width: auto;
            min-width: 300px;
            font-size: 16px;
        }
        
        /* Toast styling to ensure visibility */
        .toast-body {
            padding: 12px 15px;
            word-wrap: break-word;
            white-space: normal;
        }

        /* Add to your CSS section */
        .sku-tooltip {
            position: fixed;
            z-index: 200050;
            background: #fff;
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 6px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
            display: none;
            max-width: 540px;
            max-height: 540px;
            /* Don't steal pointer from the cell — avoids show/hide flicker when the popup sits under the cursor */
            pointer-events: none;
        }

        .sku-tooltip img {
            max-width: 520px;
            max-height: 520px;
            border-radius: 6px;
            display: block;
            object-fit: contain;
        }

        .image-hover {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: zoom-in;
        }

        /* Add to your <style> section */
        .custom-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 1000;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08);
            max-height: 180px;
            overflow-y: auto;
            display: none;
        }

        .custom-dropdown .dropdown-item {
            padding: 8px 14px;
            cursor: pointer;
            font-size: 14px;
            color: #333;
        }

        .custom-dropdown .dropdown-item:hover {
            background: #e8f0fe;
            color: #1a56b7;
        }

                 .time-navigation-group {
            margin-left: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            border-radius: 50px;
            overflow: hidden;
            padding: 2px;
            background: #f8f9fa;
            display: inline-flex;
            align-items: center;
        }

        .time-navigation-group button {
            padding: 0;
            border-radius: 50% !important;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 3px;
            transition: all 0.2s ease;
            border: 1px solid #dee2e6;
            background: white;
            cursor: pointer;
        }

        .time-navigation-group button:hover {
            background-color: #f1f3f5 !important;
            transform: scale(1.05);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .time-navigation-group button:active {
            transform: scale(0.95);
        }

        .time-navigation-group button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
            box-shadow: none !important;
        }

        .time-navigation-group button i {
            font-size: 1.1rem;
            transition: transform 0.2s ease;
        }

        /* Play button */
        #play-auto {
            color: #28a745;
        }

        #play-auto:hover {
            background-color: #28a745 !important;
            color: white !important;
        }

        /* Pause button */
        #play-pause {
            color: #ffc107;
            display: none;
        }

        #play-pause:hover {
            background-color: #ffc107 !important;
            color: white !important;
        }

        /* Navigation buttons */
        #play-backward,
        #play-forward {
            color: #007bff;
        }

        #play-backward:hover,
        #play-forward:hover {
            background-color: #007bff !important;
            color: white !important;
        }

        /* Button state colors - must come after hover styles */
        #play-auto.btn-success,
        #play-pause.btn-success {
            background-color: #28a745 !important;
            color: white !important;
        }

        #play-auto.btn-warning,
        #play-pause.btn-warning {
            background-color: #ffc107 !important;
            color: #212529 !important;
        }

        #play-auto.btn-danger,
        #play-pause.btn-danger {
            background-color: #dc3545 !important;
            color: white !important;
        }

        #play-auto.btn-light,
        #play-pause.btn-light {
            background-color: #f8f9fa !important;
            color: #212529 !important;
        }

        /* Ensure hover doesn't override state colors */
        #play-auto.btn-success:hover,
        #play-pause.btn-success:hover {
            background-color: #28a745 !important;
            color: white !important;
        }

        #play-auto.btn-warning:hover,
        #play-pause.btn-warning:hover {
            background-color: #ffc107 !important;
            color: #212529 !important;
        }

        #play-auto.btn-danger:hover,
        #play-pause.btn-danger:hover {
            background-color: #dc3545 !important;
            color: white !important;
        }

        /* Active state styling */
        .time-navigation-group button:focus {
            outline: none;
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.25);
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .time-navigation-group button {
                width: 36px;
                height: 36px;
            }

            .time-navigation-group button i {
                font-size: 1rem;
            }
        }

        /* Add to your CSS file or style section */
        .hide-column {
            display: none !important;
        }

        .dataTables_length,
        .dataTables_filter {
            display: none;
        }

        #play-auto.green-btn {
            background-color: green !important;
            color: white;
        }

        #play-auto.red-btn {
            background-color: red !important;
            color: white;
        }

        th small.badge {
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 12px;
        }

        /* Red M indicator for missing data - now a button */
        .missing-data-indicator {
            display: inline-block;
            color: #dc3545;
            font-weight: bold;
            font-size: 14px;
            background-color: #ffebee;
            padding: 4px 10px;
            border-radius: 4px;
            border: 1px solid #dc3545;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .missing-data-indicator:hover {
            background-color: #dc3545;
            color: white;
            transform: scale(1.1);
            box-shadow: 0 2px 8px rgba(220, 53, 69, 0.3);
        }

        .missing-data-indicator:active {
            transform: scale(0.95);
        }

        .missing-data-cell {
            position: relative;
        }

        /* Verified column – green/red dot dropdown */
        .verified-data-dropdown {
            width: 32px;
            height: 32px;
            min-width: 32px;
            padding: 0;
            border: none;
            border-radius: 0;
            background-color: transparent;
            font-size: 18px;
            line-height: 1;
            cursor: pointer;
            transition: all 0.2s ease;
            text-align: center;
            outline: none;
            appearance: none;
            -webkit-appearance: none;
            background-repeat: no-repeat;
            background-position: center;
        }

        .verified-data-dropdown.not-verified {
            color: #dc3545;
        }

        .verified-data-dropdown.verified {
            color: #28a745;
        }

        .verified-data-dropdown option {
            padding: 8px;
            background: #fff;
            color: #333;
            font-size: 14px;
        }

        .verified-data-dropdown option[value="0"] {
            color: #dc3545;
        }

        .verified-data-dropdown option[value="1"] {
            color: #28a745;
        }

        /* Clickable Parent / SKU count badges (row-type filter) */
        .pm-rowtype-badge {
            cursor: pointer;
            user-select: none;
            border: 2px solid transparent;
            transition: transform .1s ease, box-shadow .1s ease, opacity .1s ease;
        }
        .pm-rowtype-badge:hover { transform: translateY(-1px); box-shadow: 0 2px 6px rgba(0,0,0,.25); }
        .pm-rowtype-badge.is-dimmed { opacity: .45; }
        .pm-rowtype-badge.is-active { border-color: #212529; box-shadow: 0 0 0 2px rgba(33,37,41,.25); }

        /* Column header badges (Parent count, SKU count) – 2x size */
        .column-badge {
            font-size: 2em;
            font-weight: 700;
            line-height: 1;
        }

        /* DIL % — same visual weight as Forecast Analysis DIL column */
        .productmaster-dil-pct {
            font-weight: 700;
            font-size: 0.95rem;
            background: none !important;
            border: none !important;
            padding: 0;
            border-radius: 0;
        }

        /* SKU copy button */
        .sku-copy-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: none;
            border: none;
            padding: 0 0 0 5px;
            cursor: pointer;
            color: #adb5bd;
            font-size: 11px;
            line-height: 1;
            vertical-align: middle;
            opacity: 0;
            transition: opacity 0.15s, color 0.15s;
        }
        td:hover .sku-copy-btn,
        .sku-copy-btn:focus {
            opacity: 1;
        }
        .sku-copy-btn:hover {
            color: #2c6ed5;
        }
        .sku-copy-btn.copied {
            color: #28a745;
            opacity: 1;
        }

        /* Remove black backdrop completely */
        .modal-backdrop {
            display: none !important;
        }
        
        .modal-backdrop.show {
            display: none !important;
        }
        
        .modal.show {
            background-color: transparent !important;
        }

        /* Keep the Export/Import dropdown above the sticky table header (z-index: 10)
           and the status filter menu (z-index: 4000) so it is never hidden behind them. */
        .dropdown-menu.show {
            z-index: 4001;
        }
    </style>
@endsection

@section('content')
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @include('layouts.shared/page-title', [
        'page_title' => 'CP Master',
        'sub_title' => 'Product master Analysis',
    ])

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="col-12 mb-3">
                        <div class="d-flex flex-nowrap align-items-center gap-2" style="overflow-x: auto;">
                            <div class="btn-group time-navigation-group" role="group" aria-label="Parent navigation">
                                <button id="play-backward" class="btn btn-sm btn-light" title="Previous parent">
                                    <i class="fas fa-step-backward"></i>
                                </button>
                                <button id="play-pause" class="btn btn-sm btn-light" title="Show all products" style="display: none;">
                                    <i class="fas fa-pause"></i>
                                </button>
                                <button id="play-auto" class="btn btn-sm btn-light" title="Show all products">
                                    <i class="fas fa-play"></i>
                                </button>
                                <button id="play-forward" class="btn btn-sm btn-light" title="Next parent">
                                    <i class="fas fa-step-forward"></i>
                                </button>
                            </div>
                            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal"
                                data-bs-target="#addProductModal" title="Add product">
                                <i class="fas fa-plus"></i>
                            </button>
                            <div class="btn-group" role="group">
                                <button type="button" id="exportImportDropdown" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="fas fa-file-excel me-1"></i> Export / Import
                                </button>
                                <ul class="dropdown-menu">
                                    <li>
                                        <button type="button" class="dropdown-item" id="downloadExcel">
                                            <i class="fas fa-file-excel me-2 text-success"></i> Export
                                        </button>
                                    </li>
                                    <li>
                                        <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                                            <i class="fas fa-file-upload me-2 text-info"></i> Import
                                        </button>
                                    </li>
                                </ul>
                            </div>
                            <button type="button" class="btn btn-sm btn-success" id="viewArchivedBtn">
                                <i class="fas fa-eye me-1"></i> DC
                            </button>
                            <button type="button" class="btn btn-sm btn-primary" id="cpAllHistoryBtn" title="CP change history for all SKUs">
                                <i class="fas fa-clock-rotate-left me-1"></i> CP History
                            </button>
                            <button type="button" class="btn btn-sm btn-info text-white" id="syncWebsitePricesBtn" title="Pull live prices from business5core.com">
                                <i class="fas fa-sync-alt me-1"></i> Sync website prices
                            </button>
                            <button type="button" class="btn btn-sm btn-warning" id="importFromApiBtn" hidden>
                                <i class="fas fa-cloud-download-alt me-1"></i> Import from API Sheet
                            </button>
                            <input type="text" id="parentSearch" class="form-control form-control-sm" placeholder="Search Parent" style="width: 160px;">
                            <input type="text" id="skuSearch" class="form-control form-control-sm" placeholder="Search SKU" style="width: 160px;">
                            <select id="pmRowTypeSelect" class="form-select form-select-sm" style="width: 130px;" title="Show all rows, only Parent rows, or only SKU rows" aria-label="Row type">
                                <option value="all">All</option>
                                <option value="parent">Parents</option>
                                <option value="sku">SKU</option>
                            </select>
                            <span id="pmParentBadge" class="badge bg-primary pm-rowtype-badge" data-row-type="parent" role="button" tabindex="0" title="Click to show only Parent rows (click again to clear)" style="font-size: 18px; padding: 9px 15px; white-space: nowrap;">Parent 0</span>
                            <span id="pmSkuBadge" class="badge bg-success pm-rowtype-badge" data-row-type="sku" role="button" tabindex="0" title="Click to show only SKU rows (click again to clear)" style="font-size: 18px; padding: 9px 15px; white-space: nowrap;">SKU 0</span>
                        </div>
                    </div>

                    <div class="modal fade" id="archivedProductsModal" tabindex="-1" aria-labelledby="archivedProductsModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                            <div class="modal-content border-0" style="border-radius: 18px; overflow: hidden;">
                            <div class="modal-header bg-primary text-white">
                                <h5 class="modal-title" id="archivedProductsModalLabel">
                                <i class="fas fa-box-archive me-2"></i>Archived Products
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <!-- Search Bar -->
                            <div class="px-4 pt-3 pb-2 bg-light border-bottom">
                                <div class="input-group">
                                    <span class="input-group-text bg-success border-0">
                                        <i class="fas fa-search"></i>
                                    </span>
                                    <input type="text" id="archivedSearch" class="form-control border-0 shadow-none" placeholder="Search by SKU...">
                                </div>
                            </div>
                            <div class="modal-body p-0">
                                <div class="table-responsive">
                                <table class="table table-striped table-hover mb-0" id="archivedProductsTable">
                                    <thead class="table-primary">
                                    <tr>
                                        <th>ID</th>
                                        <th>SKU</th>
                                        {{-- <th>Product Name</th> --}}
                                        <th>Status</th>
                                        <th>Archived By</th>
                                        <th>Archived At</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    <!-- Dynamic rows will load here -->
                                    </tbody>
                                </table>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button class="btn btn-secondary" data-bs-dismiss="modal">
                                <i class="fas fa-times me-1"></i>Close
                                </button>
                            </div>
                            </div>
                        </div>
                    </div>


                    <!-- Missing Images Modal -->
                    <div class="modal fade" id="missingImagesModal" tabindex="-1" aria-labelledby="missingImagesModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
                            <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="missingImagesModalLabel">Products Missing Images</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                    <th>Parent</th>
                                    <th>SKU</th>
                                    <th>Status</th>
                                    {{-- <th>LP</th> --}}
                                    <th>CP$</th>
                                    {{-- <th>INV</th>
                                    <th>OV L30</th> --}}
                                    <th>Image</th>
                                    <th>Dimensions (L×W×H)</th>
                                    <th>eBay 2 Ship</th>
                                    <th>Label Qty</th>
                                    <th>Temu Ship</th>
                                    <th>Unit</th>
                                    <th>UPC</th>
                                    <th title="Minimum Order Quantity">MOQ</th>
                                    </tr>
                                </thead>
                                <tbody id="missingImagesTableBody">
                                    <!-- Rows will be filled dynamically -->
                                </tbody>
                                </table>
                            </div>
                            </div>
                        </div>
                    </div>

                    <!-- Add Product Modal -->
                    @include('partials.product-master.add-product-modal')

                    <!-- Duplicate SKU (single row — not part of Bulk Actions) -->
                    <div class="modal fade" id="duplicateProductModal" tabindex="-1" aria-labelledby="duplicateProductModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header" style="background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%); color: #fff;">
                                    <h5 class="modal-title" id="duplicateProductModalLabel"><i class="bi bi-files me-2"></i>Duplicate SKU</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="text-muted small mb-3">Copy all CP Master fields from <strong id="duplicateSourceSkuDisplay">—</strong> into a new product row.</p>
                                    <input type="hidden" id="duplicateSourceSku" value="">
                                    <input type="hidden" id="duplicateSourceParent" value="">
                                    <div class="mb-3">
                                        <label for="duplicateNewSku" class="form-label fw-semibold">New SKU <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="duplicateNewSku" autocomplete="off" placeholder="Enter a unique SKU">
                                        <div class="invalid-feedback" id="duplicateNewSkuFeedback">SKU is required.</div>
                                    </div>
                                    <div class="mb-2">
                                        <label for="duplicateNewParent" class="form-label fw-semibold">Parent</label>
                                        <input type="text" class="form-control" id="duplicateNewParent" list="parentOptions" placeholder="Parent name (editable)" autocomplete="off">
                                        <div class="form-text">You can use the same parent or enter a new parent name.</div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="button" class="btn btn-primary" id="confirmDuplicateBtn">
                                        <i class="bi bi-check-lg me-1"></i>Create duplicate
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Progress Modal -->
                    <div id="progressModal" class="modal fade" tabindex="-1">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title">Processing Data</h5>
                                </div>
                                <div class="modal-body">
                                    <div id="progress-container" class="mb-3"></div>
                                    <div id="error-container"></div>
                                    <div id="success-alert" class="alert alert-success" style="display:none">
                                        All sheets updated successfully!
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button id="cancelUploadBtn" class="btn btn-secondary">Cancel</button>
                                    <button id="doneBtn" class="btn btn-primary" style="display:none">Done</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Process Selected Modal -->
                    <div class="modal fade" id="processSelectedModal" tabindex="-1"
                        aria-labelledby="processSelectedModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header"
                                    style="background: linear-gradient(135deg, #2c6ed5 0%, #1a56b7 100%); color: white;">
                                    <h5 class="modal-title" id="processSelectedModalLabel">Process Selected Items</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                                        aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p>Selected <span id="selectedItemCount" class="fw-bold">0</span> items. Choose fields
                                        to update:</p>

                                    <div id="fieldOperations">
                                        <div class="field-operation mb-3">
                                            <div class="row g-2 align-items-center">
                                                <div class="col-3">
                                                    <select class="form-select field-selector">
                                                        <option value="">Select Field</option>
                                                        <option value="lp">LP</option>
                                                        <option value="cp">CP</option>
                                                        <option value="frght">FRGHT</option>
                                                        <option value="ship">SHIP</option>
                                                        <option value="temu_ship">TEMU SHIP</option>
                                                        <option value="moq">MOQ</option>
                                                        <option value="ebay2_ship">EBAY2 SHIP</option>
                                                        <option value="label_qty">Label QTY</option>
                                                        <option value="wt_act">WT ACT</option>
                                                        <option value="wt_decl">WT DECL</option>
                                                        <option value="l">Length</option>
                                                        <option value="w">Width</option>
                                                        <option value="h">Height</option>
                                                        <option value="status">Status</option>
                                                    </select>
                                                </div>
                                                <div class="col-3">
                                                    <select class="form-select operation-selector">
                                                        <option value="set">=</option>
                                                        <option value="add">+</option>
                                                        <option value="subtract">-</option>
                                                        <option value="multiply">×</option>
                                                        <option value="divide">÷</option>
                                                    </select>
                                                </div>
                                                <div class="col-4">
                                                    <input type="text" class="form-control field-value"
                                                        placeholder="Enter value">
                                                </div>
                                                <div class="col-2">
                                                    <button type="button" class="btn btn-outline-danger remove-field">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <button id="addFieldBtn" class="btn btn-outline-primary mt-2">
                                        <i class="fas fa-plus"></i> Add Field
                                    </button>

                                    <div class="alert alert-info mt-3">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Changes will be applied to all selected items
                                    </div>

                                    <div id="batchUpdateResult" class="mt-3"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary"
                                        data-bs-dismiss="modal">Cancel</button>
                                    <button type="button" class="btn btn-primary" id="applyChangesBtn">Apply
                                        Changes</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Missing Data Entry Modal -->
                    <div class="modal fade" id="missingDataModal" tabindex="-1" aria-labelledby="missingDataModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header" style="background: linear-gradient(135deg, #dc3545 0%, #c82333 100%); color: white;">
                                    <h5 class="modal-title" id="missingDataModalLabel">
                                        <i class="fas fa-edit me-2"></i>Enter Missing Data
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">SKU:</label>
                                        <p class="form-control-plaintext" id="missingDataSku"></p>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-bold" id="missingDataFieldLabel">Field:</label>
                                        <p class="form-control-plaintext" id="missingDataField"></p>
                                    </div>
                                    <div class="mb-3">
                                        <label for="missingDataValue" class="form-label fw-bold">Enter Value:</label>
                                        <input type="text" class="form-control" id="missingDataValue" placeholder="Enter value here...">
                                        <input type="file" class="form-control" id="missingDataFile" accept="image/*" style="display: none;">
                                        <small class="form-text text-muted" id="missingDataHint"></small>
                                        <div id="missingDataImagePreview" class="mt-2" style="display: none;">
                                            <img id="missingDataPreviewImg" src="" alt="Preview" style="max-width: 200px; max-height: 200px; border-radius: 8px; border: 1px solid #ddd;">
                                        </div>
                                    </div>
                                    <div id="missingDataError" class="alert alert-danger" style="display: none;"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="button" class="btn btn-danger" id="saveMissingDataBtn">
                                        <i class="fas fa-save me-1"></i>Save
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Import Excel Modal (Missing Data Only) -->
                    <div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header" style="background: linear-gradient(135deg, #2c6ed5 0%, #1a56b7 100%); color: white;">
                                    <h5 class="modal-title" id="importExcelModalLabel">
                                        <i class="fas fa-upload me-2"></i>Import Product Master Data
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>
                                        <strong>Instructions:</strong>
                                        <ol class="mb-0 mt-2">
                                            <li>Export the Excel file using the "Export" button</li>
                                            <li>Fill in the missing data (only missing fields will be updated)</li>
                                            <li>Upload the completed file</li>
                                        </ol>
                                    </div>

                                    <div class="mb-3">
                                        <label for="importFile" class="form-label fw-bold">Select Excel File</label>
                                        <input type="file" class="form-control" id="importFile" accept=".xlsx,.xls,.csv">
                                        <div class="form-text">Supported formats: .xlsx, .xls, .csv</div>
                                        <div id="fileError" class="text-danger mt-2" style="display: none;"></div>
                                    </div>

                                    <div id="importProgress" class="progress mb-3" style="display: none;">
                                        <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div>
                                    </div>

                                    <div id="importResult" class="alert" style="display: none;"></div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                    <button type="button" class="btn btn-primary" id="importBtn" disabled>
                                        <i class="fas fa-upload me-2"></i>Import
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bulk Actions Modal (Parent, CP, Unit, MOQ, Status) - same style as Tasks -->
                    <div class="modal fade" id="bulkActionsModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); color: white;">
                                    <h5 class="modal-title">
                                        <i class="fas fa-tasks me-2"></i>Bulk Actions
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="mb-3">
                                        <i class="fas fa-info-circle me-2"></i>
                                        <strong><span id="bulkSelectedCount">0</span> product(s) selected</strong>
                                    </p>
                                    <div class="list-group">
                                        <a href="#" class="list-group-item list-group-item-action" id="bulk-change-parent-btn">
                                            <i class="fas fa-sitemap text-primary me-2"></i>
                                            <strong>Change Parent</strong>
                                            <small class="d-block text-muted">Set the same parent for all selected products</small>
                                        </a>
                                        <a href="#" class="list-group-item list-group-item-action" id="bulk-change-cp-btn">
                                            <i class="fas fa-dollar-sign text-success me-2"></i>
                                            <strong>Change CP (Cost)</strong>
                                            <small class="d-block text-muted">Set cost price for all selected products</small>
                                        </a>
                                        <a href="#" class="list-group-item list-group-item-action" id="bulk-change-unit-btn">
                                            <i class="fas fa-cubes text-info me-2"></i>
                                            <strong>Change Unit</strong>
                                            <small class="d-block text-muted">Set unit (e.g. Pieces, Pair) for all selected products</small>
                                        </a>
                                        <a href="#" class="list-group-item list-group-item-action" id="bulk-change-moq-btn">
                                            <i class="fas fa-sort-numeric-up text-warning me-2"></i>
                                            <strong>Change MOQ</strong>
                                            <small class="d-block text-muted">Set minimum order quantity for all selected products</small>
                                        </a>
                                        <a href="#" class="list-group-item list-group-item-action" id="bulk-change-status-btn">
                                            <i class="fas fa-toggle-on text-secondary me-2"></i>
                                            <strong>Change Status</strong>
                                            <small class="d-block text-muted">Set the same status (Active, Inactive, DC, etc.) for all selected products</small>
                                        </a>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Bulk Update Form Modal (single field value) -->
                    <div class="modal fade" id="bulkUpdateFormModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title" id="bulkUpdateFormModalTitle">Bulk Update</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body" id="bulkUpdateFormModalBody">
                                    <!-- Dynamic content -->
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-primary" id="confirmBulkUpdateFormBtn">
                                        <i class="fas fa-check me-1"></i>Update
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- CP (Cost Price) Manager Modal -->
                    <div class="modal fade" id="cpModal" tabindex="-1" aria-labelledby="cpModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-scrollable" style="max-width: 960px;">
                            <div class="modal-content" style="border:none; border-radius:0; box-shadow:0 10px 30px rgba(0,0,0,0.2);">
                                <div class="modal-header" style="background: linear-gradient(135deg, #6B73FF 0%, #000DFF 100%); border-bottom:4px solid #4D55E6; padding:1.25rem;">
                                    <h5 class="modal-title" id="cpModalLabel" style="color:white; font-weight:800; letter-spacing:0.5px;">
                                        <i class="fas fa-dollar-sign me-2"></i>COST PRICE (CP)
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body" style="background-color:#F8FAFF; padding:1.5rem;">
                                    <input type="hidden" id="cpModalSku">
                                    <input type="hidden" id="cpModalCurrent">

                                    <div id="cpEditSection">
                                    <div class="row mb-3">
                                        <div class="col-md-7">
                                            <label class="form-label fw-bold" style="color:#4A5568;">SKU</label>
                                            <div id="cpModalSkuDisplay" class="form-control"
                                                style="border:2px solid #E2E8F0; border-radius:6px; padding:0.75rem; background-color:#EDF2F7; font-weight:600;">—</div>
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label fw-bold" style="color:#4A5568;">Current CP</label>
                                            <div id="cpModalCurrentDisplay" class="form-control"
                                                style="border:2px solid #E2E8F0; border-radius:6px; padding:0.75rem; background-color:#EDF2F7; font-weight:600;">—</div>
                                        </div>
                                    </div>

                                    <input type="hidden" id="cpModalFreight">
                                    <div id="cpBulkNote" class="alert alert-info py-2 mb-3" style="display:none; font-size:0.9rem;"></div>
                                    <div class="row mb-3">
                                        <div class="col-md-5">
                                            <label for="cpModalInput" class="form-label fw-bold" style="color:#4A5568;">New CP <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" min="0" class="form-control" id="cpModalInput"
                                                placeholder="Enter CP"
                                                style="border:2px solid #E2E8F0; border-radius:6px; padding:0.75rem; background-color:white;">
                                            <div class="invalid-feedback" id="cpModalInputFeedback"></div>
                                        </div>
                                        <div class="col-md-5">
                                            <label for="cpModalLpInput" class="form-label fw-bold" style="color:#4A5568;">New LP</label>
                                            <input type="number" step="0.01" min="0" class="form-control" id="cpModalLpInput"
                                                placeholder="Enter LP"
                                                style="border:2px solid #E2E8F0; border-radius:6px; padding:0.75rem; background-color:white;">
                                            <div class="form-text">Editing either value updates the other. LP = CP + freight.</div>
                                        </div>
                                    </div>

                                    <div class="row mb-3" id="cpReasonWrapper" style="display:none;">
                                        <div class="col-12">
                                            <div class="alert py-2 mb-2" style="font-size:0.9rem; color:#dc3545; background-color:#f8d7da; border:1px solid #f5c2c7;">
                                                <i class="fas fa-exclamation-triangle me-1"></i>
                                                The new CP is <strong>higher</strong> than the current CP on a product being updated. A reason for the increase is mandatory.
                                            </div>
                                            <label for="cpReasonInput" class="form-label fw-bold" style="color:#4A5568;">Reason for increase <span class="text-danger">*</span></label>
                                            <textarea class="form-control" id="cpReasonInput" rows="2"
                                                placeholder="Explain why the cost price is increasing"
                                                style="border:2px solid #E2E8F0; border-radius:6px; padding:0.75rem; background-color:white;"></textarea>
                                            <div class="invalid-feedback" id="cpReasonFeedback"></div>
                                        </div>
                                    </div>

                                    <div class="d-flex gap-2 mb-3">
                                        <button type="button" class="btn btn-primary" id="cpSaveBtn">
                                            <i class="fas fa-save me-1"></i>Save CP & LP
                                        </button>
                                        <button type="button" class="btn btn-outline-secondary" id="cpHistoryBtn">
                                            <i class="fas fa-clock-rotate-left me-1"></i>History
                                        </button>
                                    </div>
                                    </div>

                                    <div id="cpHistorySection" style="display:none;">
                                        <hr>
                                        <h6 class="fw-bold mb-2" style="color:#4A5568;">CP Change History <small class="text-muted">(current → oldest)</small></h6>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered align-middle" style="font-size:0.85rem;">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Date</th>
                                                        <th>Old → New</th>
                                                        <th>Change</th>
                                                        <th>%</th>
                                                        <th>Reason</th>
                                                        <th>User</th>
                                                        <th>Approval</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="cpHistoryBody">
                                                    <tr><td colspan="7" class="text-center text-muted">No history yet.</td></tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal fade" id="cpHistoryChartModal" tabindex="-1" aria-labelledby="cpHistoryChartModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-bottom" style="max-width: none; width: 100%; margin: 0; position: fixed; left: 0; right: 0; bottom: 0;">
                            <div class="modal-content" style="border-radius: 8px 8px 0 0;">
                                <div class="modal-header py-2">
                                    <h6 class="modal-title mb-0" id="cpHistoryChartModalLabel">
                                        <i class="fas fa-chart-line me-1"></i> CP history
                                    </h6>
                                    <div class="d-flex align-items-center gap-2 ms-auto me-2">
                                        <select id="cp-history-chart-range" class="form-select form-select-sm" style="width: 110px;" title="Rolling window">
                                            <option value="365" selected>L365</option>
                                            <option value="90">L90</option>
                                            <option value="60">L60</option>
                                            <option value="30">L30</option>
                                            <option value="7">L7</option>
                                        </select>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                </div>
                                <div class="modal-body p-3">
                                    <div id="cp-history-chart-loading" class="text-center py-4 text-muted" style="display:none;">
                                        <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                                        Loading CP history…
                                    </div>
                                    <div id="cp-history-chart-nodata" class="text-center py-4 text-muted" style="display:none;">
                                        No CP history for this SKU yet.
                                    </div>
                                    <div id="cp-history-chart-container" style="display:none; width: 100%;">
                                        <div id="cp-history-chart" style="min-height: 300px; width: 100%;"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sync website prices modal -->
                    <div class="modal fade" id="syncWebsitePricesModal" tabindex="-1" aria-labelledby="syncWebsitePricesModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                            <div class="modal-content" style="border:none; border-radius:12px; overflow:hidden;">
                                <div class="modal-header" style="background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%);">
                                    <h5 class="modal-title text-white" id="syncWebsitePricesModalLabel">
                                        <i class="fas fa-sync-alt me-2"></i>Sync website prices
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="text-muted mb-3">Pulls live listing prices, views, stock, images, and sold (when the store API sends it) from business5core.com. Matched by SKU.</p>
                                    <div class="input-group mb-3">
                                        <input type="text" id="syncWebsitePricesSku" class="form-control" placeholder="Optional SKU (leave blank to sync all)">
                                        <button type="button" class="btn btn-outline-secondary" id="syncWebsitePricesOneBtn">Sync this SKU</button>
                                        <button type="button" class="btn btn-info text-white" id="syncWebsitePricesAllBtn">Sync all</button>
                                    </div>
                                    <div id="syncWebsitePricesStatus" class="small text-muted mb-2"></div>
                                    <div id="syncWebsitePricesResult" style="display:none;">
                                        <div class="d-flex flex-wrap gap-2 mb-3" id="syncWebsitePricesCounts"></div>
                                        <div id="syncWebsitePricesUnmatchedWrap" style="display:none;">
                                            <div class="fw-semibold mb-1">Unmatched SKUs</div>
                                            <div id="syncWebsitePricesUnmatched" class="border rounded p-2" style="max-height:220px; overflow:auto; font-size:12px; background:#f8fafc;"></div>
                                        </div>
                                        <div id="syncWebsitePricesFailedWrap" class="mt-2" style="display:none;">
                                            <div class="fw-semibold text-danger mb-1">Failed</div>
                                            <div id="syncWebsitePricesFailed" class="border rounded p-2" style="max-height:160px; overflow:auto; font-size:12px; background:#fef2f2;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- All-SKU CP History Modal -->
                    <div class="modal fade" id="cpAllHistoryModal" tabindex="-1" aria-labelledby="cpAllHistoryModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-scrollable" style="max-width: 95%;">
                            <div class="modal-content" style="border:none; border-radius:0; box-shadow:0 10px 30px rgba(0,0,0,0.2);">
                                <div class="modal-header" style="background: linear-gradient(135deg, #6B73FF 0%, #000DFF 100%); border-bottom:4px solid #4D55E6; padding:1.25rem;">
                                    <h5 class="modal-title" id="cpAllHistoryModalLabel" style="color:white; font-weight:800; letter-spacing:0.5px;">
                                        <i class="fas fa-clock-rotate-left me-2"></i>CP CHANGE HISTORY — ALL SKUs
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body" style="background-color:#F8FAFF; padding:1.5rem;">
                                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                        <small class="text-muted">Latest changes on top. Approving an entry archives it.</small>
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="cpShowArchived">
                                                <label class="form-check-label" for="cpShowArchived">Show archived</label>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" id="cpAllHistoryRefresh">
                                                <i class="fas fa-sync-alt me-1"></i>Refresh
                                            </button>
                                        </div>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle" style="font-size:0.85rem;">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Date</th>
                                                    <th>SKU</th>
                                                    <th>Old → New</th>
                                                    <th>Change</th>
                                                    <th>%</th>
                                                    <th>Reason</th>
                                                    <th>User</th>
                                                    <th>Approval</th>
                                                </tr>
                                            </thead>
                                            <tbody id="cpAllHistoryBody">
                                                <tr><td colspan="8" class="text-center text-muted">No history yet.</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <ul class="nav nav-tabs mb-2" id="pmStatusTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link active" data-pm-tab="active" role="tab">Active <span class="badge bg-success ms-1" id="pmTabCountActive">0</span></button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" data-pm-tab="dc" role="tab">DC <span class="badge bg-danger ms-1" id="pmTabCountDc">0</span></button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button type="button" class="nav-link" data-pm-tab="upcoming" role="tab">Coming <span class="badge bg-warning text-dark ms-1" id="pmTabCountUpcoming">0</span></button>
                        </li>
                        <li class="nav-item ms-auto align-self-center">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="pmOpenArchivedBtn" title="Products marked DC are archived here (app + Shopify). Restore brings them back as Active.">
                                <i class="fas fa-box-archive me-1"></i> Archived (DC) / Restore
                            </button>
                        </li>
                    </ul>

                    <div class="table-responsive">
                        <table id="row-callback-datatable" class="table dt-responsive nowrap w-100">
                            <thead>
                                <tr>
                                    <th class="checkbox-column">
                                        <input type="checkbox" class="select-all-checkbox" id="selectAll">
                                    </th>
                                    <th>Img</th>

                                    <th>Parent</th>
                                    <th>SKU</th>
                                    <th>Status</th>
                                    <th>UPC</th>
                                    <th>Inv</th>
                                    <th>L30</th>
                                    <th>DIL</th>
                                    <th>Unit</th>
                                    <th class="pm-freeze-cp">CP$</th>
                                    <th title="Freight">FRG</th>
                                    <th>LP</th>
                                    <th>MSRP</th>
                                    <th>SHIP</th>
                                    <th>TEMU SHIP</th>
                                    <th title="Minimum Order Quantity">MOQ</th>
                                    <th>EBAY2 SHIP</th>
                                    {{-- <th>INITIAL QUANTITY</th> --}}
                                    <th>Label QTY</th>
                                    <th>WT ACT</th>
                                    <th>WT DECL</th>
                                    <th>Length</th>
                                    <th>Width</th>
                                    <th>Height</th>
                                    <th>CBM</th>
                                    <th>Url</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="table-body"></tbody>
                        </table>
                    </div>

                    <div id="rainbow-loader" class="rainbow-loader">
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="wave"></div>
                        <div class="loading-text">Loading Product Master Data...</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div id="skuImageTooltip" class="sku-tooltip"></div>
@endsection

@section('script')
    <script>
        window.userPermissions = @json($permissions ?? []);
        const productPermissions = window.userPermissions['cp_masters'] || [];
        const emailColumnMap = @json($emailColumnMap ?? []);
        const currentUserEmail = @json(auth()->user()->email ?? '');
    </script>
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize with 75% zoom
            document.body.style.zoom = "75%";

            // Store the loaded data globally
            let tableData = [];
            let productMap = new Map(); // Fast lookup by SKU

            function pmSkuKey(sku) {
                return String(sku || '').replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim().toUpperCase();
            }

            function pmSkuCompact(sku) {
                return pmSkuKey(sku).replace(/\s+/g, '');
            }

            function isComboSkuItem(item) {
                const sku = String(item?.SKU || item?.sku || '');
                const parent = String(item?.Parent || item?.parent || '');
                return sku.includes('+') || /combo/i.test(sku) || /combo/i.test(parent);
            }

            function parseComboComponentSkus(sku) {
                if (sku == null || String(sku).trim() === '') return [];
                return String(sku)
                    .split('+')
                    .map(part => part.replace(/\u00a0/g, ' ').trim())
                    .filter(Boolean);
            }

            function findPmProductBySku(sku) {
                const key = pmSkuKey(sku);
                const compact = pmSkuCompact(sku);
                if (!key) return null;
                const mapped = productMap.get(sku) || productMap.get(key);
                if (mapped) return mapped;
                return (tableData || []).find(d => {
                    const other = pmSkuKey(d.SKU || d.sku);
                    return other === key || other.replace(/\s+/g, '') === compact;
                }) || null;
            }

            function itemCbmFromDims(item) {
                if (!item) return null;
                const l = parseFloat(item.l);
                const w = parseFloat(item.w);
                const h = parseFloat(item.h);
                if (![l, w, h].every(n => Number.isFinite(n) && n > 0)) return null;
                return (l * 2.54) * (w * 2.54) * (h * 2.54) / 1000000;
            }

            function resolveComboComponentFreight(item) {
                if (!item || !isComboSkuItem(item)) return null;
                const sku = String(item.SKU || item.sku || '');
                if (sku.toUpperCase().includes('PARENT')) return null;
                const parts = parseComboComponentSkus(sku);
                if (parts.length < 2) return null;
                let totalCbm = 0;
                let found = 0;
                parts.forEach(part => {
                    const cbm = itemCbmFromDims(findPmProductBySku(part));
                    if (cbm != null) {
                        totalCbm += cbm;
                        found++;
                    }
                });
                if (found < 2 || totalCbm <= 0) return null;
                return { cbm: totalCbm, frght: totalCbm * 200, fromCombo: true };
            }

            function resolveItemDimFreight(item) {
                const combo = resolveComboComponentFreight(item);
                if (combo) return combo;
                const own = itemCbmFromDims(item);
                if (own != null) {
                    return { cbm: own, frght: own * 200, fromCombo: false };
                }
                return null;
            }

            function hydrateComboFreightOnTableData() {
                (tableData || []).forEach(item => {
                    const resolved = resolveComboComponentFreight(item);
                    if (!resolved) return;
                    const own = itemCbmFromDims(item);
                    item.cbm = parseFloat(resolved.cbm.toFixed(4));
                    item.frght = parseFloat(resolved.frght.toFixed(2));
                    const cp = parseFloat(item.cp);
                    const storedLp = parseFloat(item.lp);
                    const ownFrght = own != null ? own * 200 : null;
                    const looksAuto = !Number.isFinite(storedLp) || storedLp <= 0
                        || (Number.isFinite(cp) && Math.abs(storedLp - cp) < 0.009)
                        || (ownFrght != null && Number.isFinite(cp) && Math.abs(storedLp - (cp + ownFrght)) < 0.05);
                    if (Number.isFinite(cp) && cp > 0 && looksAuto) {
                        item.lp = parseFloat((cp + resolved.frght).toFixed(2));
                    }
                });
            }
            let productUniqueParents = [];
            let isProductNavigationActive = false;
            let currentProductParentIndex = -1;
            let filteredProductData = [];
            let selectionMode = true; // Selection always on (Multi Add removed)

            // Track selected items with both SKU and ID
            let selectedItems = {}; // Format: { sku: { id: 123, checked: true } }
            
            // Store current filter values globally to preserve them across data reloads
            let currentFilterValues = {};

            // Row-type filter set by the Parent / SKU badges: null | 'parent' | 'sku'
            let pmRowTypeFilter = null;
            function isParentRowItem(item) {
                return !!(item && String(item.SKU || item.sku || '').toUpperCase().includes('PARENT'));
            }
            // Status tabs: 'active' (default) | 'dc' | 'upcoming' (Coming)
            let pmStatusTab = 'active';

            function pmItemStatusKey(item) {
                let raw = item && item.status;
                if ((raw === null || raw === undefined || raw === '') && item && item.Values) {
                    let V = item.Values;
                    if (typeof V === 'string') { try { V = JSON.parse(V); } catch (e) { V = {}; } }
                    raw = V && V.status;
                }
                const s = String(raw || '').trim();
                const lower = s.toLowerCase();
                if (lower === 'active') return 'active';
                if (s.toUpperCase() === 'DC') return 'dc';
                if (lower === 'upcoming') return 'upcoming';
                // Blank / unknown status: show under Active so the row is never hidden from every tab
                // (otherwise the SKU exists but cannot be found, yet "SKU already exists" blocks adding it).
                return 'active';
            }

            // Which tab each parent belongs to is decided by its child SKUs.
            // A parent whose last child was moved away has no status of its own, so it stays on Active.
            function pmParentTabMap(rows) {
                const map = {};
                (rows || []).forEach(item => {
                    if (isParentRowItem(item) || !item.Parent) return;
                    const k = pmItemStatusKey(item);
                    (map[item.Parent] = map[item.Parent] || {})[k] = true;
                });
                return map;
            }

            function pmItemInTab(item, tab, parentMap) {
                if (isParentRowItem(item)) {
                    const kids = parentMap[item.Parent];
                    if (kids) return !!kids[tab];
                    const own = pmItemStatusKey(item);
                    return own === 'other' ? tab === 'active' : own === tab;
                }
                return pmItemStatusKey(item) === tab;
            }

            function applyStatusTabFilter(rows) {
                const parentMap = pmParentTabMap(tableData);
                return (rows || []).filter(item => pmItemInTab(item, pmStatusTab, parentMap));
            }

            function refreshStatusTabs() {
                document.querySelectorAll('#pmStatusTabs [data-pm-tab]').forEach(b => {
                    b.classList.toggle('active', b.getAttribute('data-pm-tab') === pmStatusTab);
                });
                const counts = { active: 0, dc: 0, upcoming: 0 };
                (tableData || []).forEach(item => {
                    if (isParentRowItem(item)) return;
                    const k = pmItemStatusKey(item);
                    if (counts[k] !== undefined) counts[k]++;
                });
                const set = (id, n) => { const el = document.getElementById(id); if (el) el.textContent = n; };
                set('pmTabCountActive', counts.active);
                set('pmTabCountDc', counts.dc);
                set('pmTabCountUpcoming', counts.upcoming);
            }

            function applyRowTypeFilter(rows, rowType) {
                if (rowType === 'parent') return rows.filter(isParentRowItem);
                if (rowType === 'sku') return rows.filter(item => !isParentRowItem(item));
                return rows;
            }
            function refreshRowTypeBadges() {
                const rowTypeSelect = document.getElementById('pmRowTypeSelect');
                if (rowTypeSelect) rowTypeSelect.value = pmRowTypeFilter || 'all';
                document.querySelectorAll('.pm-rowtype-badge').forEach(b => {
                    const t = b.getAttribute('data-row-type');
                    b.classList.toggle('is-active', pmRowTypeFilter === t);
                    b.classList.toggle('is-dimmed', !!pmRowTypeFilter && pmRowTypeFilter !== t);
                });
            }

            // Header sort state: dir 1 = ascending, -1 = descending; col null = default order
            let currentSort = { col: null, dir: 1 };

            function pmRawFieldValue(item, field) {
                if (item[field] !== undefined && item[field] !== null) return item[field];
                let values = item.Values;
                if (typeof values === 'string') {
                    try { values = JSON.parse(values); } catch (e) { values = null; }
                }
                if (values && values[field] !== undefined && values[field] !== null) return values[field];
                return null;
            }

            // Returns a number, a lowercase string, or null (missing -> always sorted last)
            function pmSortValue(item, colName) {
                const field = getFieldNameFromColumn(colName);
                const numericCols = ['Inventory', 'OV L30', 'CP$', 'LP', 'MSRP', 'FRGHT', 'SHIP', 'TEMU SHIP', 'MOQ', 'EBAY2 SHIP',
                    'Label QTY', 'WT ACT', 'WT DECL', 'Length', 'Width', 'Height', 'CBM', 'UPC'];

                if (colName === 'DIL') {
                    const inv = parseFloat(item.shopify_inv);
                    const l30 = parseFloat(item.shopify_quantity);
                    if (!Number.isFinite(inv) || inv === 0 || !Number.isFinite(l30)) return null;
                    return (l30 / inv) * 100;
                }
                if (colName === 'Images' || colName === 'Image') {
                    return pmRawFieldValue(item, 'image_path') ? 1 : 0;
                }
                if (colName === 'Verified') {
                    const v = item.verified_data !== undefined ? item.verified_data : pmRawFieldValue(item, 'verified_data');
                    return (v === 1 || v === true || v === '1') ? 1 : 0;
                }

                let value = pmRawFieldValue(item, field);
                if (['frght', 'cbm'].includes(field)) {
                    const resolved = resolveItemDimFreight(item);
                    if (resolved) value = field === 'frght' ? resolved.frght : resolved.cbm;
                }
                if (value === null || value === undefined || String(value).trim() === '') return null;

                if (numericCols.includes(colName)) {
                    const n = parseFloat(String(value).replace(/,/g, ''));
                    return Number.isFinite(n) ? n : null;
                }
                return normalizeForTextSearch(String(value)).toLowerCase();
            }

            function pmSortItems(items) {
                if (!currentSort.col) return items;
                const col = currentSort.col;
                const dir = currentSort.dir;
                const keyed = items.map((item, idx) => ({ item, idx, key: pmSortValue(item, col) }));
                keyed.sort((a, b) => {
                    const am = a.key === null, bm = b.key === null;
                    if (am && bm) return a.idx - b.idx;
                    if (am) return 1;   // missing values always last
                    if (bm) return -1;
                    let cmp;
                    if (typeof a.key === 'number' && typeof b.key === 'number') cmp = a.key - b.key;
                    else cmp = String(a.key).localeCompare(String(b.key), undefined, { numeric: true, sensitivity: 'base' });
                    return cmp !== 0 ? cmp * dir : a.idx - b.idx;
                });
                return keyed.map(k => k.item);
            }

            function toggleHeaderSort(colName) {
                if (currentSort.col !== colName) currentSort = { col: colName, dir: 1 };
                else if (currentSort.dir === 1) currentSort = { col: colName, dir: -1 };
                else currentSort = { col: null, dir: 1 };
                applyFilters(); // re-filters and re-renders (renderTable applies the sort and rebuilds the header)
            }

            /** NBSP + collapsed whitespace so SKU/parent search matches DB (e.g. Excel/import double spaces, \u00a0). */
            function normalizeForTextSearch(s) {
                if (s == null || s === '') {
                    return '';
                }
                return String(s)
                    .replace(/\u00a0/g, ' ')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .toLowerCase();
            }

            // Get CSRF token from meta tag
            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

            // Show loader immediately
            document.getElementById('rainbow-loader').style.display = 'block';

            // Bind the Excel export via event delegation at the document level so it
            // is guaranteed to work even if a later init function throws (previously the
            // click handler was attached inside initializeTable and could be skipped).
            document.addEventListener('click', function(e) {
                if (e.target.closest('#downloadExcel')) {
                    handleExcelExport();
                }
            });

            // The Export/Import toolbar sits inside a horizontally-scrolling flex row
            // (overflow-x: auto), which clips the absolutely-positioned dropdown menu.
            // Render the menu with Popper's "fixed" strategy so it escapes the overflow
            // container and layers above the sticky table header.
            (function fixExportDropdownClipping() {
                const exportToggle = document.getElementById('exportImportDropdown');
                if (exportToggle && window.bootstrap && bootstrap.Dropdown) {
                    bootstrap.Dropdown.getOrCreateInstance(exportToggle, {
                        popperConfig: (defaultConfig) => ({ ...defaultConfig, strategy: 'fixed' })
                    });
                }
            })();

            // Initialize all components
            initializeTable();

            // Centralized AJAX request function with CSRF protection
            function makeRequest(url, method, data = {}) {
                const headers = {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                };

                // Include CSRF token in request body for POST/PUT/PATCH/DELETE
                if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method.toUpperCase())) {
                    data._token = csrfToken;
                }

                return fetch(url, {
                    method: method,
                    headers: headers,
                    cache: 'no-store',
                    body: method === 'GET' ? null : JSON.stringify(data)
                });
            }

            // Load product data from server
            function loadData(callback) {
                // Preserve current filter values before reloading
                currentFilterValues = {};
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    const columnName = filter.getAttribute('data-column');
                    if (columnName && filter.value !== 'all') {
                        const key = columnName === 'INV' ? 'Inventory' : columnName;
                        currentFilterValues[key] = filter.value;
                    }
                });
                
                // POST so nginx cannot serve a cached GET. Body timestamp keeps each load fresh.
                makeRequest('/product-master-data-view', 'POST', { _ts: Date.now() })
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(`HTTP error! status: ${response.status}`);
                        }
                        return response.json();
                    })
                    .then(response => {
                        if (response && response.data && Array.isArray(response.data)) {
                            tableData = response.data;
                            
                            // Build fast lookup map
                            productMap.clear();
                            tableData.forEach(product => {
                                if (product.SKU) {
                                    productMap.set(product.SKU, product);
                                }
                            });
                            hydrateComboFreightOnTableData();
                            
                            // If callback is provided, use it for custom rendering (e.g., with filters)
                            // Otherwise check if filters are active and apply them
                            if (typeof callback === 'function') {
                                callback();
                            } else {
                                // Check if any filters are active
                                const hasActiveFilters = Object.keys(currentFilterValues).length > 0 || !!pmRowTypeFilter;
                                if (hasActiveFilters) {
                                    // Restore filter values and apply filters
                                    renderTable(tableData);
                                    // Restore filter dropdown values after table is rendered
                                    setTimeout(() => {
                                        document.querySelectorAll('.missing-data-filter').forEach(filter => {
                                            const columnName = filter.getAttribute('data-column');
                                            if (columnName && currentFilterValues[columnName]) {
                                                filter.value = currentFilterValues[columnName];
                                                updateFilterStyling(filter);
                                            }
                                        });
                                        // Apply filters with restored values
                                        applyFilters();
                                    }, 100);
                                } else {
                                    renderTable(tableData);
                                }
                            }
                            updateParentOptions();
                            initProductPlaybackControls();
                            // Add this block to update counts
                            const parentSet = new Set();
                            let skuCount = 0;
                            tableData.forEach(item => {
                                if (item.Parent) parentSet.add(item.Parent);
                                // Only count SKUs that do NOT contain 'PARENT'
                                if (item.SKU && !String(item.SKU).toUpperCase().includes('PARENT'))
                                    skuCount++;
                            });
                            if (document.getElementById('pmParentBadge')) document.getElementById('pmParentBadge').textContent = `Parent ${parentSet.size}`;
                            if (document.getElementById('pmSkuBadge')) document.getElementById('pmSkuBadge').textContent = `SKU ${skuCount}`;
                            setupHeaderColumnSearch();

                        } else {
                            showError('Invalid data format received from server');
                        }
                        document.getElementById('rainbow-loader').style.display = 'none';
                    })
                    .catch(error => {
                        showError('Failed to load product data: ' + error.message);
                        document.getElementById('rainbow-loader').style.display = 'none';
                    });
            }

            /** Match server ordering: parent asc, non-PARENT SKUs before PARENT row, then sku asc */
            function sortTableDataLikeServer() {
                tableData.sort((a, b) => {
                    const pa = String(a.Parent ?? a.parent ?? '');
                    const pb = String(b.Parent ?? b.parent ?? '');
                    const pc = pa.localeCompare(pb, undefined, { sensitivity: 'base' });
                    if (pc !== 0) return pc;
                    const skuA = String(a.SKU ?? a.sku ?? '');
                    const skuB = String(b.SKU ?? b.sku ?? '');
                    const aParent = skuA.toUpperCase().includes('PARENT');
                    const bParent = skuB.toUpperCase().includes('PARENT');
                    if (aParent !== bParent) {
                        return aParent ? 1 : -1;
                    }
                    return skuA.localeCompare(skuB, undefined, { sensitivity: 'base' });
                });
            }

            function upsertProductMasterRow(row, options = {}) {
                if (!row) return;
                const sku = row.SKU || row.sku;
                const id = row.id != null && row.id !== '' ? String(row.id) : '';
                const previousSku = options.previousSku || null;
                const previousId = options.previousId != null && options.previousId !== ''
                    ? String(options.previousId)
                    : '';

                let i = -1;
                if (id) {
                    i = tableData.findIndex(p => p.id != null && String(p.id) === id);
                }
                if (i < 0 && previousId) {
                    i = tableData.findIndex(p => p.id != null && String(p.id) === previousId);
                }
                if (i < 0 && previousSku) {
                    i = tableData.findIndex(p => (p.SKU || p.sku) === previousSku);
                }
                if (i < 0 && sku) {
                    i = tableData.findIndex(p => (p.SKU || p.sku) === sku);
                }

                if (i >= 0) {
                    const oldSku = tableData[i].SKU || tableData[i].sku;
                    const prev = tableData[i];
                    const incoming = { ...row };
                    // Store response can include null L/W/H/FRGHT from the modal.
                    // Never let those overwrite freight already on the row.
                    ['frght', 'frg', 'l', 'w', 'h', 'cbm', 'lp', 'verified_data'].forEach(k => {
                        if (incoming[k] === null || incoming[k] === '' || incoming[k] === undefined) {
                            delete incoming[k];
                        }
                    });
                    if (incoming.Values && typeof incoming.Values === 'object') {
                        incoming.Values = { ...incoming.Values };
                        ['frght', 'frg', 'l', 'w', 'h', 'cbm', 'lp', 'verified_data'].forEach(k => {
                            if (incoming.Values[k] === null || incoming.Values[k] === '') {
                                delete incoming.Values[k];
                            }
                        });
                    }
                    Object.assign(tableData[i], incoming);
                    ['frght', 'frg', 'l', 'w', 'h', 'cbm', 'lp'].forEach(k => {
                        const next = tableData[i][k];
                        if ((next === null || next === '' || next === undefined) && prev[k] != null && prev[k] !== '') {
                            tableData[i][k] = prev[k];
                        }
                    });
                    if (sku) {
                        tableData[i].SKU = sku;
                        tableData[i].sku = sku;
                    }
                    if (id) tableData[i].id = row.id;
                    if (oldSku && sku && oldSku !== sku) {
                        productMap.delete(oldSku);
                    }
                    if (sku) productMap.set(sku, tableData[i]);
                } else if (sku) {
                    // Create only — never invent a second row during edit/update.
                    if (options.updateOnly) return;
                    tableData.push(row);
                    productMap.set(sku, tableData[tableData.length - 1]);
                }
                hydrateComboFreightOnTableData();
            }

            /** After create/update store JSON: merge rows, re-sort, refresh counts and table without refetching */
            function patchTableDataAfterStore(serverJson, options = {}) {
                if (serverJson.parent_row) {
                    upsertProductMasterRow(serverJson.parent_row);
                }
                if (serverJson.archived && serverJson.data) {
                    // Marked DC: the server archived it, so it leaves the list (restore from Archived Products)
                    const archivedSku = serverJson.data.SKU || serverJson.data.sku;
                    const archivedId = serverJson.data.id != null ? String(serverJson.data.id) : '';
                    tableData = tableData.filter(p => !(
                        (archivedId && p.id != null && String(p.id) === archivedId)
                        || (archivedSku && (p.SKU || p.sku) === archivedSku)
                    ));
                    if (archivedSku) productMap.delete(archivedSku);
                } else if (serverJson.data) {
                    upsertProductMasterRow(serverJson.data, options);
                }
                sortTableDataLikeServer();
                const parentSet = new Set();
                let skuCount = 0;
                tableData.forEach(item => {
                    if (item.Parent) parentSet.add(item.Parent);
                    if (item.SKU && !String(item.SKU).toUpperCase().includes('PARENT')) {
                        skuCount++;
                    }
                });
                if (document.getElementById('pmParentBadge')) document.getElementById('pmParentBadge').textContent = `Parent ${parentSet.size}`;
                if (document.getElementById('pmSkuBadge')) document.getElementById('pmSkuBadge').textContent = `SKU ${skuCount}`;
                updateParentOptions();
                initProductPlaybackControls();
                applyFilters();
                setTimeout(() => {
                    setupEditButtons();
                    setupDuplicateButtons();
                    setupDeleteButtons();
                }, 100);
            }

            // Modified renderTable function to respect column permissions
            function renderTable(data) {
                // Status tabs (Active / DC / Coming) decide which rows are listed
                data = applyStatusTabFilter(data);
                refreshStatusTabs();

                const tbody = document.getElementById('table-body');
                tbody.innerHTML = '';

                if (data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="18" class="text-center">No products found</td></tr>';
                    return;
                }

                const hasEditPermission = productPermissions.includes('edit');
                const hasDeletePermission = productPermissions.includes('delete');
                // Use global selectionMode variable instead of checking DOM

                // Get columns to hide for current user
                const hiddenColumns = getUserHiddenColumns();

                // All available columns
                const allColumns = [
                    "Image", "Parent", "SKU", "Status", "UPC", "Inventory", "OV L30", "DIL", "Unit", "CP$",
                    "FRGHT", "LP", "MSRP", "SHIP", "TEMU SHIP", "MOQ", "EBAY2 SHIP", "Label QTY", "WT ACT", "WT DECL", "Length", "Width", "Height",
                    "CBM", "Url", "Verified", "Action"
                ];

                // Filter to get visible columns
                const visibleColumns = allColumns.filter(col => !hiddenColumns.includes(col));

                // Update table header to show only visible columns
                updateTableHeader(hiddenColumns);

                // Combine search results and selected items (if in selection mode)
                let displayItems = [...data];
                if (selectionMode && Object.keys(selectedItems).length > 0) {
                    const selectedItemsList = applyStatusTabFilter(tableData.filter(item => selectedItems[item.SKU]));
                    const combinedItems = [...data];

                    selectedItemsList.forEach(item => {
                        if (!data.some(d => d.SKU === item.SKU)) {
                            combinedItems.push(item);
                        }
                    });

                    displayItems = combinedItems;
                }

                // Header sort (stable; selected rows below still float to the top)
                displayItems = pmSortItems(displayItems);

                // Sort selected items first
                if (selectionMode) {
                    displayItems.sort((a, b) => {
                        const aSelected = selectedItems[a.SKU];
                        const bSelected = selectedItems[b.SKU];
                        if (aSelected && !bSelected) return -1;
                        if (!aSelected && bSelected) return 1;
                        return 0;
                    });
                }

                // Before rendering rows, calculate totals for each parent
                const parentTotals = {};
                data.forEach(item => {
                    if (item.Parent && !String(item.SKU).toUpperCase().includes('PARENT')) {
                        if (!parentTotals[item.Parent]) {
                            parentTotals[item.Parent] = {
                                inv: 0,
                                ovl30: 0
                            };
                        }
                        parentTotals[item.Parent].inv += Number(item.shopify_inv) || 0;
                        parentTotals[item.Parent].ovl30 += Number(item.shopify_quantity) || 0;
                    }
                });

                // Render rows
                displayItems.forEach(item => {
                    const row = document.createElement('tr');

                    // Parent row
                    if (item.SKU && item.SKU.toUpperCase().includes('PARENT')) {
                        row.classList.add('pm-parent-row');
                        row.style.backgroundColor = '#fffef2';
                        row.style.fontWeight = '500';
                        const totals = parentTotals[item.Parent] || {
                            inv: 0,
                            ovl30: 0
                        };

                        // Checkbox for parent row when selection mode is active
                        if (selectionMode) {
                            const isChecked = selectedItems[item.SKU] ? 'checked' : '';
                            const checkboxCell = document.createElement('td');
                            checkboxCell.className = 'checkbox-cell';
                            checkboxCell.style.textAlign = 'center';
                            let itemId = item.id;
                            if (!itemId || itemId === '' || itemId === null || itemId === undefined) {
                                const product = productMap.get(item.SKU);
                                if (product && product.id) itemId = product.id;
                            }
                            const numericId = itemId ? parseInt(itemId, 10) : null;
                            const idValue = (numericId && !isNaN(numericId) && numericId > 0) ? numericId.toString() : '';
                            const checkbox = document.createElement('input');
                            checkbox.type = 'checkbox';
                            checkbox.className = 'row-checkbox';
                            checkbox.setAttribute('data-sku', escapeHtml(item.SKU || ''));
                            checkbox.setAttribute('data-id', idValue);
                            checkbox.style.cursor = 'pointer';
                            checkbox.style.pointerEvents = 'auto';
                            checkbox.disabled = false;
                            if (isChecked) checkbox.checked = true;
                            checkbox.addEventListener('click', function(e) { e.stopPropagation(); });
                            checkboxCell.appendChild(checkbox);
                            row.appendChild(checkboxCell);
                        }

                        visibleColumns.forEach(col => {
                            let cell = document.createElement('td');
                            
                            switch (col) {
                                case "Image":
                                    cell.innerHTML = item.image_path 
                                        ? `<span class="image-hover" data-image="${item.image_path}"><img class="no-img-hover" src="${item.image_path}" style="width:40px;height:40px;object-fit:cover;border-radius:4px;"></span>`
                                        : '-';
                                    break;
                                case "Parent":
                                    cell.textContent = escapeHtml(item.Parent) || '-';
                                    break;
                                case "SKU": {
                                    const skuText = escapeHtml(item.SKU) || '-';
                                    cell.innerHTML = `${skuText}<button class="sku-copy-btn" title="Copy SKU" data-copy-sku="${escapeHtml(item.SKU || '')}"><i class="fas fa-copy"></i></button>`;
                                    break;
                                }
                                case "UPC":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.upc, 0);
                                    break;
                                case "Inventory":
                                    cell.innerHTML = `<b>${totals.inv}</b>`;
                                    break;
                                case "OV L30":
                                    cell.innerHTML = `<b>${totals.ovl30}</b>`;
                                    break;
                                case "DIL": {
                                    const ovl = totals.ovl30 || 0;
                                    const inv = totals.inv || 0;
                                    cell.className = 'text-center';
                                    if (inv === 0) {
                                        cell.innerHTML = '<b>-</b>';
                                    } else {
                                        const ratio = ovl / inv;
                                        const col = getDilTextColor(ratio);
                                        const pct = Math.round(ratio * 100);
                                        cell.innerHTML = `<span class="productmaster-dil-pct" style="color:${col};">${pct}%</span>`;
                                    }
                                    break;
                                }
                                case "Status":
                                    cell.className = 'pm-status-cell';
                                    cell.innerHTML = getStatusCellDisplayHtml(item.status) || '-';
                                    break;
                                case "Unit":
                                    cell.textContent = item.unit || '-';
                                    break;
                                case "LP":
                                    cell.className = 'text-center';
                                    cell.textContent = '-';
                                    break;
                                case "MSRP":
                                    cell.className = 'text-center';
                                    cell.textContent = '-';
                                    break;
                                case "CP$":
                                    cell.className = 'text-center pm-freeze-cp';
                                    cell.innerHTML = `${formatNumber(item.cp, 2)}${cpMasterHistoryDotHtml(item.SKU, item.cp)}`;
                                    break;
                                case "FRGHT":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.frght, 2);
                                    break;
                                case "SHIP":
                                    cell.textContent = escapeHtml(item.ship) || '-';
                                    break;
                                case "TEMU SHIP":
                                    cell.textContent = escapeHtml(item.temu_ship) || '-';
                                    break;
                                case "MOQ":
                                    cell.textContent = escapeHtml(item.moq) || '-';
                                    break;
                                case "EBAY2 SHIP":
                                    cell.textContent = escapeHtml(item.ebay2_ship) || '-';
                                    break;
                                case "Label QTY":
                                    cell.textContent = escapeHtml(item.label_qty) || '0';
                                    break;
                                case "WT ACT":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.wt_act || 0, 2);
                                    break;
                                case "WT DECL":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.wt_decl || 0, 2);
                                    break;
                                case "Length":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.l || 0, 2);
                                    break;
                                case "Width":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.w || 0, 2);
                                    break;
                                case "Height":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.h || 0, 2);
                                    break;
                                case "CBM":
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item.cbm, 4);
                                    break;
                                case "Url":
                                    cell.className = 'text-center';
                                    cell.innerHTML = item.l2_url ?
                                        `<a href="${escapeHtml(item.l2_url)}" target="_blank"><i class="fas fa-external-link-alt"></i></a>` :
                                        '-';
                                    break;
                                case "Verified":
                                    cell.className = 'text-center';
                                    cell.textContent = '-';
                                    break;
                                case "Action":
                                    cell.className = 'text-center';
                                    cell.innerHTML = `
                            <div class="d-inline-flex">
                                ${hasEditPermission ? 
                                    `<button class="btn btn-sm btn-outline-warning edit-btn me-1" data-sku="${escapeHtml(item.SKU)}">
                                                            <i class="bi bi-pencil-square"></i>
                                                        </button>` 
                                    : ''
                                }
                                ${hasDeletePermission ? 
                                    `<button class="btn btn-sm btn-outline-danger delete-btn" data-id="${escapeHtml(item.id)}" data-sku="${escapeHtml(item.SKU)}">
                                                            <i class="bi bi-archive"></i>
                                                        </button>` 
                                    : ''
                                }
                                ${(!hasEditPermission && !hasDeletePermission) ? '-' : ''}
                            </div>
                        `;
                                    break;
                                default:
                                    cell.textContent = '-';
                            }
                            row.appendChild(cell);
                        });

                        tbody.appendChild(row);
                        return;
                    }

                    // Add checkbox cell if selection mode is active
                    if (selectionMode) {
                        const isChecked = selectedItems[item.SKU] ? 'checked' : '';
                        const checkboxCell = document.createElement('td');
                        checkboxCell.className = 'checkbox-cell';
                        checkboxCell.style.textAlign = 'center';
                        
                        // Ensure we have an ID - try multiple sources
                        let itemId = item.id;
                        if (!itemId || itemId === '' || itemId === null || itemId === undefined) {
                            // Try to get from productMap
                            const product = productMap.get(item.SKU);
                            if (product && product.id) {
                                itemId = product.id;
                            }
                        }
                        
                        // Ensure itemId is a valid number, convert to string for data attribute
                        const numericId = itemId ? parseInt(itemId, 10) : null;
                        const idValue = (numericId && !isNaN(numericId) && numericId > 0) ? numericId.toString() : '';
                        
                        // Create checkbox element directly instead of using innerHTML for better event handling
                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.className = 'row-checkbox';
                        checkbox.setAttribute('data-sku', escapeHtml(item.SKU || ''));
                        checkbox.setAttribute('data-id', idValue);
                        checkbox.style.cursor = 'pointer';
                        checkbox.style.pointerEvents = 'auto';
                        checkbox.disabled = false; // Ensure checkbox is not disabled
                        if (isChecked) {
                            checkbox.checked = true;
                        }
                        
                        // Add click handler directly to ensure it works
                        checkbox.addEventListener('click', function(e) {
                            e.stopPropagation();
                        });
                        
                        checkboxCell.appendChild(checkbox);
                        row.appendChild(checkboxCell);
                    }

                    // CBM and FRGHT: combo rows sum component packages; otherwise own L/W/H
                    const resolvedFreight = resolveItemDimFreight(item);
                    let cbm = '';
                    let frght = '';
                    if (resolvedFreight) {
                        cbm = resolvedFreight.cbm.toFixed(4);
                        frght = resolvedFreight.frght.toFixed(2);
                    }

                    // Render only visible columns
                    visibleColumns.forEach(col => {
                        let cell = document.createElement('td');
                        let cellContent = '';
                        let isMissing = false;
                        
                        switch (col) {
                            case "Status":
                                cell.className = 'pm-status-cell';
                                isMissing = isDataMissing(item.status);
                                cellContent = getStatusCellDisplayHtml(item.status);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'status', 'Status');
                                break;
                            case "Image":
                                isMissing = isDataMissing(item.image_path);
                                cellContent = isMissing ? '' : `<span class="image-hover" data-image="${item.image_path}"><img class="no-img-hover" src="${item.image_path}" style="width:40px;height:40px;object-fit:cover;border-radius:4px;"></span>`;
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'image_path', 'Image');
                                break;
                            case "Parent":
                                isMissing = isDataMissing(item.Parent);
                                cellContent = isMissing ? '' : escapeHtml(item.Parent);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'Parent', 'Parent');
                                break;
                            case "SKU":
                                isMissing = isDataMissing(item.SKU);
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'SKU', 'SKU');
                                } else {
                                    const skuHasUrl = !isDataMissing(item.l2_url);
                                    const skuLinkEl = skuHasUrl
                                        ? `<a href="${escapeHtml(item.l2_url)}" target="_blank" class="sku-hover" data-sku="${escapeHtml(item.SKU) || ''}" data-image="${item.image_path ? item.image_path : ''}" style="color:#0a3d91; font-weight:600; text-decoration:none;">${escapeHtml(item.SKU)}</a>`
                                        : `<span class="sku-hover" data-sku="${escapeHtml(item.SKU) || ''}" data-image="${item.image_path ? item.image_path : ''}" style="color:#dc3545; font-weight:600;">${escapeHtml(item.SKU)}</span>`;
                                    cell.innerHTML = `
                                        ${skuLinkEl}<button class="sku-copy-btn" title="Copy SKU" data-copy-sku="${escapeHtml(item.SKU || '')}"><i class="fas fa-copy"></i></button>
                                    `;
                                }
                                break;
                            case "UPC": {
                                cell.className = 'text-center';
                                const upcFormatted = formatNumber(item.upc, 0);
                                const upcAvailable = !isDataMissing(item.upc, true) && upcFormatted !== '-';
                                const upcDotColor = upcAvailable ? '#28a745' : '#dc3545';
                                const upcTitle = upcAvailable ? ('UPC: ' + upcFormatted) : 'No UPC available';
                                cell.innerHTML = `<span title="${escapeHtml(upcTitle)}" style="display:inline-block; width:12px; height:12px; border-radius:50%; background:${upcDotColor}; cursor:pointer;"></span>`;
                                break;
                            }
                            case "Inventory":
                                if (item.shopify_inv === 0 || item.shopify_inv === "0") {
                                    cell.textContent = "0";
                                } else if (item.shopify_inv === null || item.shopify_inv === undefined || item.shopify_inv === "") {
                                    isMissing = true;
                                    cell.innerHTML = '<span class="missing-data-indicator" title="Missing Data">M</span>';
                                } else {
                                    cell.textContent = escapeHtml(item.shopify_inv);
                                }
                                break;
                            case "OV L30":
                                if (item.shopify_quantity === 0 || item.shopify_quantity === "0") {
                                    cell.textContent = "0";
                                } else if (item.shopify_quantity === null || item.shopify_quantity === undefined || item.shopify_quantity === "") {
                                    isMissing = true;
                                    cell.innerHTML = '<span class="missing-data-indicator" title="Missing Data">M</span>';
                                } else {
                                    cell.textContent = escapeHtml(item.shopify_quantity);
                                }
                                break;
                            case "DIL": {
                                const invMissing = item.shopify_inv === null || item.shopify_inv === undefined || item.shopify_inv === "";
                                const ovlMissing = item.shopify_quantity === null || item.shopify_quantity === undefined || item.shopify_quantity === "";
                                if (invMissing || ovlMissing) {
                                    cell.innerHTML = '<span class="missing-data-indicator" title="Missing Data">M</span>';
                                } else {
                                    const inv = Number(item.shopify_inv) || 0;
                                    const ovl = Number(item.shopify_quantity) || 0;
                                    cell.className = 'text-center';
                                    if (inv === 0) {
                                        cell.textContent = '-';
                                    } else {
                                        const ratio = ovl / inv;
                                        const col = getDilTextColor(ratio);
                                        const pct = Math.round(ratio * 100);
                                        cell.innerHTML = `<span class="productmaster-dil-pct" style="color:${col};">${pct}%</span>`;
                                    }
                                }
                                break;
                            }
                            case "STATUS":
                                cell.className = 'pm-status-cell';
                                isMissing = isDataMissing(item.status);
                                cellContent = getStatusCellDisplayHtml(item.status);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'status', 'Status');
                                break;
                            case "Unit": {
                                const isParentUnit = item.SKU && String(item.SKU).toUpperCase().includes('PARENT');
                                if (isParentUnit) {
                                    cell.textContent = '--';
                                    break;
                                }
                                isMissing = isDataMissing(item.unit);
                                cellContent = isMissing ? '' : (String(item.unit).trim().toLowerCase() === 'pieces' ? 'PCs' : item.unit);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'unit', 'Unit');
                                break;
                            }
                            case "LP": {
                                cell.className = 'text-center pm-lp-cell';
                                let displayLp = item.lp;
                                if (resolvedFreight && resolvedFreight.fromCombo) {
                                    const cpNum = parseFloat(item.cp);
                                    const storedLp = parseFloat(item.lp);
                                    if (Number.isFinite(cpNum) && (!Number.isFinite(storedLp) || Math.abs(storedLp - cpNum) < 0.009)) {
                                        displayLp = (cpNum + resolvedFreight.frght).toFixed(2);
                                    }
                                }
                                const isParentLp = item.SKU && String(item.SKU).toUpperCase().includes('PARENT');
                                const lpPen = isParentLp ? '' : `<button type="button" class="btn btn-sm lp-btn ms-1" data-sku="${escapeHtml(item.SKU)}" title="Edit Landed Price (LP)"><i class="bi bi-pencil-square"></i></button>`;
                                isMissing = isDataMissing(displayLp, true);
                                const lpFormatted = formatNumber(displayLp, 2);
                                const lpShown = (isMissing || lpFormatted === '-')
                                    ? '<span class="missing-data-indicator" title="Missing Data">M</span>'
                                    : lpFormatted;
                                cell.innerHTML = `<span class="lp-value">${lpShown}</span>${lpPen}`;
                                break;
                            }
                            case "MSRP": {
                                cell.className = 'text-center';
                                isMissing = isDataMissing(item.msrp, true);
                                const msrpFormatted = formatNumber(item.msrp, 2);
                                if (isMissing || msrpFormatted === '-') {
                                    cell.innerHTML = '<span class="missing-data-indicator" title="Missing Data">M</span>';
                                } else {
                                    cell.textContent = msrpFormatted;
                                }
                                break;
                            }
                            case "CP$": {
                                cell.className = 'text-center pm-freeze-cp';
                                isMissing = isDataMissing(item.cp, true);
                                const cpFormatted = formatNumber(item.cp, 2);
                                const cpValid = !isMissing && cpFormatted !== '-';
                                const cpText = cpValid ? cpFormatted : '<span class="missing-data-indicator" title="Missing Data">M</span>';
                                const isParentCp = item.SKU && String(item.SKU).toUpperCase().includes('PARENT');
                                const cpPen = isParentCp ? '' : `<button type="button" class="btn btn-sm cp-btn ms-1" data-sku="${escapeHtml(item.SKU)}" title="Edit Cost Price (CP)"><i class="bi bi-pencil-square"></i></button>`;
                                cell.innerHTML = `<span class="cp-value">${cpText}</span>${cpMasterHistoryDotHtml(item.SKU, item.cp)}${cpPen}`;
                                break;
                            }
                            case "FRGHT":
                                cell.className = 'text-center';
                                const displayFrght = (frght !== '' && frght != null) ? frght : item.frght;
                                isMissing = isDataMissing(displayFrght, true);
                                if (isMissing) {
                                    cell.innerHTML = '<span class="missing-data-indicator" title="Missing Data">M</span>';
                                } else {
                                    const formatted = (frght !== '' && frght != null) ? frght : formatNumber(item.frght, 2);
                                    if (formatted === '-' || formatted === '') {
                                        cell.innerHTML = '<span class="missing-data-indicator" title="Missing Data">M</span>';
                                    } else {
                                        cell.textContent = formatted;
                                    }
                                }
                                break;
                            case "SHIP":
                                isMissing = isDataMissing(item.ship);
                                cellContent = isMissing ? '' : escapeHtml(item.ship);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'ship', 'SHIP');
                                break;
                            case "TEMU SHIP":
                                isMissing = isDataMissing(item.temu_ship);
                                cellContent = isMissing ? '' : escapeHtml(item.temu_ship);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'temu_ship', 'TEMU SHIP');
                                break;
                            case "MOQ":
                                isMissing = isDataMissing(item.moq);
                                cellContent = isMissing ? '' : escapeHtml(item.moq);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'moq', 'MOQ');
                                break;
                            case "EBAY2 SHIP":
                                isMissing = isDataMissing(item.ebay2_ship);
                                cellContent = isMissing ? '' : escapeHtml(item.ebay2_ship);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'ebay2_ship', 'EBAY2 SHIP');
                                break;
                            case "Label QTY":
                                isMissing = isDataMissing(item.label_qty, true) || (item.label_qty === 0 || item.label_qty === '0');
                                cellContent = isMissing ? '' : escapeHtml(item.label_qty);
                                cell.innerHTML = addMissingIndicator(cellContent, isMissing, item.SKU || '', 'label_qty', 'Label QTY');
                                break;
                            case "WT ACT":
                                cell.className = 'text-center';
                                isMissing = isDataMissing(item.wt_act, true) || (item.wt_act === 0 || item.wt_act === '0');
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'wt_act', 'WT ACT');
                                } else {
                                    const formatted = formatNumber(item.wt_act, 2);
                                    if (formatted === '-') {
                                        cell.innerHTML = createMissingDataButton(item.SKU || '', 'wt_act', 'WT ACT');
                                    } else {
                                        cell.textContent = formatted;
                                    }
                                }
                                break;
                            case "WT DECL":
                                cell.className = 'text-center';
                                isMissing = isDataMissing(item.wt_decl, true) || (item.wt_decl === 0 || item.wt_decl === '0');
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'wt_decl', 'WT DECL');
                                } else {
                                    const formatted = formatNumber(item.wt_decl, 2);
                                    if (formatted === '-') {
                                        cell.innerHTML = createMissingDataButton(item.SKU || '', 'wt_decl', 'WT DECL');
                                    } else {
                                        cell.textContent = formatted;
                                    }
                                }
                                break;
                            case "Length":
                                cell.className = 'text-center';
                                isMissing = isDataMissing(item.l, true) || (item.l === 0 || item.l === '0');
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'l', 'Length');
                                } else {
                                    const formatted = formatNumber(item.l, 2);
                                    if (formatted === '-') {
                                        cell.innerHTML = createMissingDataButton(item.SKU || '', 'l', 'Length');
                                    } else {
                                        cell.textContent = formatted;
                                    }
                                }
                                break;
                            case "Width":
                                cell.className = 'text-center';
                                isMissing = isDataMissing(item.w, true) || (item.w === 0 || item.w === '0');
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'w', 'Width');
                                } else {
                                    const formatted = formatNumber(item.w, 2);
                                    if (formatted === '-') {
                                        cell.innerHTML = createMissingDataButton(item.SKU || '', 'w', 'Width');
                                    } else {
                                        cell.textContent = formatted;
                                    }
                                }
                                break;
                            case "Height":
                                cell.className = 'text-center';
                                isMissing = isDataMissing(item.h, true) || (item.h === 0 || item.h === '0');
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'h', 'Height');
                                } else {
                                    const formatted = formatNumber(item.h, 2);
                                    if (formatted === '-') {
                                        cell.innerHTML = createMissingDataButton(item.SKU || '', 'h', 'Height');
                                    } else {
                                        cell.textContent = formatted;
                                    }
                                }
                                break;
                            case "CBM":
                                cell.className = 'text-center';
                                isMissing = isDataMissing(cbm, true);
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'cbm', 'CBM');
                                } else {
                                    const formatted = cbm || formatNumber(item.cbm, 4);
                                    if (formatted === '-' || formatted === '') {
                                        cell.innerHTML = createMissingDataButton(item.SKU || '', 'cbm', 'CBM');
                                    } else {
                                        cell.textContent = formatted;
                                    }
                                }
                                break;
                            case "Url":
                                cell.className = 'text-center';
                                isMissing = isDataMissing(item.l2_url);
                                if (isMissing) {
                                    cell.innerHTML = createMissingDataButton(item.SKU || '', 'l2_url', 'Url');
                                } else {
                                    cell.innerHTML = `<a href="${escapeHtml(item.l2_url)}" target="_blank"><i class="fas fa-external-link-alt"></i></a>`;
                                }
                                break;
                            case "Verified":
                                cell.className = 'text-center';
                                const isVerified = item.verified_data === 1 || item.verified_data === true || (item.Values && item.Values.verified_data === 1) || (item.Values && item.Values.verified_data === true);
                                const verifiedClass = isVerified ? 'verified' : 'not-verified';
                                const verifiedValue = isVerified ? '1' : '0';
                                cell.innerHTML = `
                                    <select class="verified-data-dropdown ${verifiedClass}" 
                                        data-sku="${escapeHtml(item.SKU)}" title="${isVerified ? 'Verified' : 'Not verified'}">
                                        <option value="0" ${!isVerified ? 'selected' : ''}>🔴</option>
                                        <option value="1" ${isVerified ? 'selected' : ''}>🟢</option>
                                    </select>
                                `;
                                break;
                            case "Action": {
                                cell.className = 'text-center';
                                const isParentPlaceholder = item.SKU && String(item.SKU).toUpperCase().includes('PARENT');
                                cell.innerHTML = `
                        <div class="d-inline-flex">
                            ${!isParentPlaceholder ?
                                `<button type="button" class="btn btn-sm btn-outline-info cp-history-btn me-1" data-sku="${escapeHtml(item.SKU)}" title="CP change history">
                                                        <i class="bi bi-clock-history"></i>
                                                    </button>
                                 <button type="button" class="btn btn-sm btn-outline-info sync-web-price-btn me-1" data-sku="${escapeHtml(item.SKU)}" title="Sync website price">
                                                        <i class="bi bi-currency-dollar"></i>
                                                    </button>`
                                : ''
                            }
                            ${hasEditPermission ? 
                                `<button type="button" class="btn btn-sm btn-outline-warning edit-btn me-1" data-sku="${escapeHtml(item.SKU)}">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </button>` 
                                : ''
                            }
                            ${hasEditPermission && !isParentPlaceholder ? 
                                `<button type="button" class="btn btn-sm btn-outline-secondary duplicate-btn me-1" data-sku="${escapeHtml(item.SKU)}" title="Duplicate as new SKU">
                                                        <i class="bi bi-files"></i>
                                                    </button>` 
                                : ''
                            }
                            ${hasDeletePermission ? 
                                `<button type="button" class="btn btn-sm btn-outline-danger delete-btn" data-id="${escapeHtml(item.id)}" data-sku="${escapeHtml(item.SKU)}">
                                                        <i class="bi bi-archive"></i>
                                                    </button>` 
                                : ''
                            }
                            ${(!hasEditPermission && !hasDeletePermission && isParentPlaceholder) ? '-' : ''}
                        </div>
                    `;
                                break;
                            }
                            default:
                                cell.textContent = '-';
                        }
                        row.appendChild(cell);
                    });

                    tbody.appendChild(row);
                });

                if (hasEditPermission) {
                    setupEditButtons();
                    setupDuplicateButtons();
                    setupDeleteButtons();
                }

                // Setup verified data checkboxes
                setupVerifiedDataCheckboxes();

                // bindRowCheckboxes();
                bindSelectAllCheckbox();

                updateSelectionCount();
                // restoreSelectAllState();
                
                // Convert all missing data indicators to clickable buttons
                convertMissingIndicatorsToButtons();
            }

            // Convert missing data indicators to buttons with proper data attributes
            function convertMissingIndicatorsToButtons() {
                const table = document.getElementById('row-callback-datatable');
                if (!table) return;

                const rows = table.querySelectorAll('tbody tr');
                const headerCells = table.querySelectorAll('thead th');

                rows.forEach((row, rowIndex) => {
                    const cells = row.querySelectorAll('td');
                    const skuCell = Array.from(cells).find(cell => {
                        const span = cell.querySelector('.sku-hover');
                        return span && span.getAttribute('data-sku');
                    });
                    const sku = skuCell ? skuCell.querySelector('.sku-hover')?.getAttribute('data-sku') || '' : '';

                    cells.forEach((cell, cellIndex) => {
                        // Skip checkbox column and action column
                        if (cellIndex === 0 && cell.querySelector('.row-checkbox')) return;
                        if (cell.querySelector('.edit-btn, .duplicate-btn, .delete-btn')) return;

                        const missingIndicator = cell.querySelector('.missing-data-indicator');
                        if (missingIndicator && missingIndicator.tagName === 'SPAN') {
                            // Get column name from header
                            const headerCell = headerCells[cellIndex];
                            let columnName = '';
                            if (headerCell) {
                                const headerText = headerCell.textContent.trim();
                                // Extract column name (remove count and search input)
                                columnName = headerText.split('(')[0].trim();
                                if (!columnName) {
                                    // Try to get from the span inside
                                    const span = headerCell.querySelector('span');
                                    if (span) columnName = span.textContent.trim();
                                }
                            }

                            const fieldName = getFieldNameFromColumn(columnName);
                            const fieldLabel = columnName || fieldName;

                            // Replace span with button
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.className = 'missing-data-indicator';
                            button.title = 'Click to enter missing data';
                            button.setAttribute('data-sku', sku);
                            button.setAttribute('data-field', fieldName);
                            button.setAttribute('data-field-label', fieldLabel);
                            button.textContent = 'M';
                            
                            missingIndicator.replaceWith(button);
                        }
                    });
                });
            }

            // Store reference to clicked button
            let currentMissingDataButton = null;

            // Setup missing data button click handlers
            function setupMissingDataButtons() {
                // Use event delegation for dynamically created buttons
                document.addEventListener('click', function(e) {
                    if (e.target && e.target.classList.contains('missing-data-indicator')) {
                        const button = e.target;
                        const sku = button.getAttribute('data-sku');
                        const field = button.getAttribute('data-field');
                        const fieldLabel = button.getAttribute('data-field-label');

                        if (!sku || !field) {
                            console.error('Missing SKU or field information');
                            return;
                        }

                        // Store button reference
                        currentMissingDataButton = button;

                        // Open modal
                        document.getElementById('missingDataSku').textContent = sku;
                        document.getElementById('missingDataField').textContent = fieldLabel;
                        document.getElementById('missingDataFieldLabel').textContent = fieldLabel;
                        document.getElementById('missingDataValue').value = '';
                        document.getElementById('missingDataFile').value = '';
                        document.getElementById('missingDataError').style.display = 'none';
                        document.getElementById('missingDataImagePreview').style.display = 'none';
                        
                        // Handle image field specially
                        const isImageField = field === 'image_path';
                        const textInput = document.getElementById('missingDataValue');
                        const fileInput = document.getElementById('missingDataFile');
                        
                        if (isImageField) {
                            // Show file input, hide text input
                            textInput.style.display = 'none';
                            fileInput.style.display = 'block';
                            document.getElementById('missingDataHint').textContent = 'Select an image file (max 5MB, JPG, PNG, GIF)';
                            
                            // Add file change listener for preview
                            fileInput.onchange = function(e) {
                                const file = e.target.files[0];
                                const errorDiv = document.getElementById('missingDataError');
                                if (file) {
                                    // Validate file type
                                    if (!file.type.match('image.*')) {
                                        errorDiv.textContent = 'Please select a valid image file';
                                        errorDiv.style.display = 'block';
                                        fileInput.value = '';
                                        document.getElementById('missingDataImagePreview').style.display = 'none';
                                        return;
                                    }
                                    
                                    // Validate file size (5MB)
                                    if (file.size > 5 * 1024 * 1024) {
                                        errorDiv.textContent = 'Image size must be less than 5MB';
                                        errorDiv.style.display = 'block';
                                        fileInput.value = '';
                                        document.getElementById('missingDataImagePreview').style.display = 'none';
                                        return;
                                    }
                                    
                                    // Show preview
                                    const reader = new FileReader();
                                    reader.onload = function(e) {
                                        document.getElementById('missingDataPreviewImg').src = e.target.result;
                                        document.getElementById('missingDataImagePreview').style.display = 'block';
                                        errorDiv.style.display = 'none';
                                    };
                                    reader.readAsDataURL(file);
                                }
                            };
                        } else {
                            // Show text input, hide file input
                            textInput.style.display = 'block';
                            fileInput.style.display = 'none';
                            
                            // Set input type hint
                            const isNumeric = ['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'label_qty', 'moq'].includes(field);
                            if (isNumeric) {
                                textInput.type = 'number';
                                textInput.step = field === 'cbm' ? '0.0001' : (field.includes('wt') || field === 'l' || field === 'w' || field === 'h') ? '0.01' : '0.01';
                                document.getElementById('missingDataHint').textContent = 'Enter a numeric value';
                            } else {
                                textInput.type = 'text';
                                document.getElementById('missingDataHint').textContent = '';
                            }
                        }

                        const modal = new bootstrap.Modal(document.getElementById('missingDataModal'));
                        modal.show();

                        // Focus on input
                        setTimeout(() => {
                            if (isImageField) {
                                fileInput.focus();
                            } else {
                                textInput.focus();
                            }
                        }, 300);
                    }
                });
            }

            // Reset button reference when modal is closed
            const missingDataModal = document.getElementById('missingDataModal');
            if (missingDataModal) {
                missingDataModal.addEventListener('hidden.bs.modal', function() {
                    currentMissingDataButton = null;
                    // Reset form inputs
                    document.getElementById('missingDataValue').value = '';
                    document.getElementById('missingDataFile').value = '';
                    document.getElementById('missingDataImagePreview').style.display = 'none';
                    document.getElementById('missingDataError').style.display = 'none';
                    document.getElementById('missingDataValue').style.display = 'block';
                    document.getElementById('missingDataFile').style.display = 'none';
                });
            }

            // Save missing data
            const saveMissingDataBtn = document.getElementById('saveMissingDataBtn');
            if (saveMissingDataBtn) {
                saveMissingDataBtn.addEventListener('click', async function() {
                    if (!currentMissingDataButton) {
                        showToast('danger', 'Error: Button reference lost. Please try again.');
                    return;
                }

                const sku = document.getElementById('missingDataSku').textContent;
                const field = currentMissingDataButton.getAttribute('data-field');
                const fieldLabel = document.getElementById('missingDataField').textContent;
                const errorDiv = document.getElementById('missingDataError');
                const isImageField = field === 'image_path';
                
                // Validate based on field type
                if (isImageField) {
                    const fileInput = document.getElementById('missingDataFile');
                    const file = fileInput.files[0];
                    
                    if (!file) {
                        errorDiv.textContent = 'Please select an image file';
                        errorDiv.style.display = 'block';
                        return;
                    }
                    
                    // Validate file type
                    if (!file.type.match('image.*')) {
                        errorDiv.textContent = 'Please select a valid image file (JPG, PNG, GIF)';
                        errorDiv.style.display = 'block';
                        return;
                    }
                    
                    // Validate file size (5MB)
                    if (file.size > 5 * 1024 * 1024) {
                        errorDiv.textContent = 'Image size must be less than 5MB';
                        errorDiv.style.display = 'block';
                        return;
                    }
                } else {
                    const value = document.getElementById('missingDataValue').value.trim();
                    
                    if (!value) {
                        errorDiv.textContent = 'Please enter a value';
                        errorDiv.style.display = 'block';
                        return;
                    }
                    
                    // Validate numeric fields
                    const isNumeric = ['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'label_qty', 'moq'].includes(field);
                    if (isNumeric) {
                        const numValue = parseFloat(value);
                        if (isNaN(numValue) || numValue < 0) {
                            errorDiv.textContent = 'Please enter a valid positive number';
                            errorDiv.style.display = 'block';
                            return;
                        }
                    }
                }

                // Disable button and show loading
                this.disabled = true;
                this.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Saving...';

                try {
                    let response;
                    
                    if (isImageField) {
                        // Use FormData for file upload
                        const formData = new FormData();
                        formData.append('sku', sku);
                        formData.append('field', field);
                        formData.append('image', document.getElementById('missingDataFile').files[0]);
                        formData.append('_token', csrfToken);
                        
                        response = await fetch('/product_master/update-field', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: formData
                        });
                    } else {
                        // Use JSON for regular fields
                        const value = document.getElementById('missingDataValue').value.trim();
                        response = await makeRequest('/product_master/update-field', 'POST', {
                            sku: sku,
                            field: field,
                            value: value
                        });
                    }

                    const data = await response.json();

                    if (!response.ok || !data.success) {
                        throw new Error(data.message || 'Failed to save data');
                    }

                    // Show success message
                    showToast('success', `${fieldLabel} saved successfully!`);

                    // Close modal
                    bootstrap.Modal.getInstance(document.getElementById('missingDataModal')).hide();

                    // Get the saved value from response
                    const savedValue = data.data?.value || (isImageField ? data.data?.value : document.getElementById('missingDataValue').value.trim());
                    
                    // Update the cell in the table
                    const cell = currentMissingDataButton.closest('td');
                    if (cell) {
                        // Update cell content based on field type
                        if (field === 'image_path') {
                            cell.innerHTML = `<span class="image-hover" data-image="${savedValue}"><img class="no-img-hover" src="${savedValue}" style="width:40px;height:40px;object-fit:cover;border-radius:4px;"></span>`;
                        } else if (field === 'l2_url') {
                            cell.className = 'text-center';
                            cell.innerHTML = `<a href="${escapeHtml(savedValue)}" target="_blank"><i class="fas fa-external-link-alt"></i></a>`;
                        } else {
                            const isNumeric = ['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'label_qty', 'moq'].includes(field);
                            if (isNumeric) {
                                const decimals = field === 'cbm' ? 4 : (['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h'].includes(field)) ? 2 : 0;
                                cell.textContent = parseFloat(savedValue).toFixed(decimals);
                                if (!cell.className.includes('text-center')) {
                                    cell.className = 'text-center';
                                }
                            } else {
                                cell.textContent = savedValue;
                            }
                        }
                    }

                    // Update the data in tableData
                    const product = productMap.get(sku);
                    if (product) {
                        const isNumeric = ['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'label_qty', 'moq'].includes(field);
                        product[field] = isNumeric ? parseFloat(savedValue) : savedValue;
                        if (field === 'image_path') {
                            product.image_path = savedValue;
                        }
                        // Recalculate derived fields if needed
                        if (field === 'l' || field === 'w' || field === 'h') {
                            // CBM and FRGHT will be recalculated on next render
                        }
                    }

                    // Clear button reference
                    currentMissingDataButton = null;

                    // Update the productMap to keep data in sync
                    if (product) {
                        // Recalculate derived fields if needed
                        if (field === 'l' || field === 'w' || field === 'h') {
                            // CBM and FRGHT will be recalculated on next render if needed
                            const l = parseFloat(product.l) || 0;
                            const w = parseFloat(product.w) || 0;
                            const h = parseFloat(product.h) || 0;
                            if (l > 0 && w > 0 && h > 0) {
                                const cbm = (((l * 2.54) * (w * 2.54) * (h * 2.54)) / 1000000);
                                product.cbm = cbm.toFixed(4);
                                product.frght = (cbm * 200).toFixed(2);
                            }
                        }
                    }
                    
                    // Don't reload data - just update in place

                } catch (error) {
                    errorDiv.textContent = error.message;
                    errorDiv.style.display = 'block';
                } finally {
                    this.disabled = false;
                    this.innerHTML = '<i class="fas fa-save me-1"></i>Save';
                }
                });
            }

            //play button script
            function initProductPlaybackControls() {
                // Collect unique parents
                productUniqueParents = [...new Set(tableData.map(item => item.Parent))];

                // Button handlers
                $('#play-forward').click(productNextParent);
                $('#play-backward').click(productPreviousParent);
                $('#play-pause').click(productStopNavigation);
                $('#play-auto').click(productStartNavigation);

                updateProductButtonStates();
            }

            // Start navigation (Play button)
            function productStartNavigation() {

                if (productUniqueParents.length === 0) return;

                isProductNavigationActive = true;
                currentProductParentIndex = 0;

                showCurrentProductParent();

                // Button states
                $('#play-auto').hide();
                $('#play-pause').show().removeClass('btn-light');

                updateProductButtonStates();
            }

            // Stop navigation (Pause button)
            function productStopNavigation() {
                isProductNavigationActive = false;
                currentProductParentIndex = -1;

                // Reset buttons
                $('#play-pause').hide();
                $('#play-auto')
                    .show()
                    .removeClass('btn-success btn-warning btn-danger')
                    .addClass('btn-light');

                // Show all
                filteredProductData = [...tableData];
                renderTable(filteredProductData);
            }

            // Next parent
            function productNextParent() {
                if (!isProductNavigationActive) return;
                if (currentProductParentIndex >= productUniqueParents.length - 1) return;

                currentProductParentIndex++;
                showCurrentProductParent();
            }

            // Previous parent
            function productPreviousParent() {
                if (!isProductNavigationActive) return;
                if (currentProductParentIndex <= 0) return;

                currentProductParentIndex--;
                showCurrentProductParent();
            }

            // Show selected parent group
            function showCurrentProductParent() {
                if (!isProductNavigationActive || currentProductParentIndex === -1) return;

                const currentParent = productUniqueParents[currentProductParentIndex];

                filteredProductData = tableData.filter(
                    item => item.Parent === currentParent
                );

                renderTable(filteredProductData);
                updateProductButtonStates();
            }

            // Enable/Disable buttons
            function updateProductButtonStates() {
                $('#play-backward').prop(
                    'disabled',
                    !isProductNavigationActive || currentProductParentIndex <= 0
                );

                $('#play-forward').prop(
                    'disabled',
                    !isProductNavigationActive || currentProductParentIndex >= productUniqueParents.length - 1
                );

                // Tooltips
                $('#play-auto').attr(
                    'title',
                    isProductNavigationActive ? 'Show all products' : 'Start parent navigation'
                );

                $('#play-pause').attr('title', 'Stop navigation and show all');
                $('#play-forward').attr('title', 'Next parent');
                $('#play-backward').attr('title', 'Previous parent');

                // Button colors
                if (isProductNavigationActive) {
                    $('#play-forward, #play-backward')
                        .removeClass('btn-light')
                        .addClass('btn-primary');
                } else {
                    $('#play-forward, #play-backward')
                        .removeClass('btn-primary')
                        .addClass('btn-light');
                }
            }



            // Handle Missing Images / Dimensions / CP  on Button Click
            const missingImagesBtn = document.getElementById('missingImagesBtn');
            if (missingImagesBtn) {
                missingImagesBtn.addEventListener('click', function() {
                    if (!Array.isArray(tableData) || tableData.length === 0) {
                        showError('No data loaded yet.');
                    return;
                }

                // Filter SKUs that are missing image OR missing dimension OR missing CP
                const missingData = tableData.filter(item => {
                    const sku = String(item.SKU || '').trim().toUpperCase();
                    const isNotParent = !sku.startsWith('PARENT');

                    // Missing image
                    const hasNoImage = !item.image_path || item.image_path.trim() === '';

                    // Missing or zero dimensions
                    const l = parseFloat(item.l);
                    const w = parseFloat(item.w);
                    const h = parseFloat(item.h);
                    const missingDimensions = (
                        isNaN(l) || isNaN(w) || isNaN(h) || l <= 0 || w <= 0 || h <= 0
                    );

                    // Missing or invalid CP
                    const cpRaw = (item.cp || '').toString().trim();
                    const cpValue = parseFloat(cpRaw);
                    const missingCP = (
                        cpRaw === '' || cpRaw === '-' || isNaN(cpValue) || cpValue <= 0
                    );

                    const missingEbay2Ship = !item.ebay2ship || item.ebay2ship === '-' || item.ebay2ship === '';
                    const missingLabelQty = !item.label_qty || item.label_qty === '-' || item.label_qty === '' || item.label_qty == 0;
                    const missingTemuShip = !item.temu_ship || item.temu_ship === '-' || item.temu_ship === '';
                    const missingUnit = !item.unit || item.unit === '-' || item.unit === '';
                    const missingUPC = !item.upc || item.upc === '-' || item.upc === '';
                    const missingMOQ = !item.moq || item.moq === '-' || item.moq === '' || item.moq == 0;


                    // Include if any missing condition is true (and not a parent SKU)
                    return isNotParent && (hasNoImage || missingDimensions || missingCP || missingEbay2Ship || missingLabelQty || missingTemuShip || missingUnit || missingUPC || missingMOQ);
                });

                const tbody = document.getElementById('missingImagesTableBody');
                tbody.innerHTML = '';

                if (missingData.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="13" class="text-center text-success">All child products have complete data </td></tr>';
                } else {
                    missingData.forEach(item => {
                        const cpRaw = (item.cp || '').toString().trim();
                        const cpValue = parseFloat(cpRaw);
                        const isMissingCP = (cpRaw === '' || cpRaw === '-' || isNaN(cpValue) || cpValue <= 0);

                        const hasImage = item.image_path && item.image_path.trim() !== '';
                        const hasValidDims = (
                            parseFloat(item.l) > 0 && parseFloat(item.w) > 0 && parseFloat(item.h) > 0
                        );

                        const missingEbay2Ship = !item.ebay2ship || item.ebay2ship === '-' || item.ebay2ship === '';
                        const missingLabelQty = !item.label_qty || item.label_qty === '-' || item.label_qty === '' || item.label_qty == 0;
                        const missingTemuShip = !item.temu_ship || item.temu_ship === '-' || item.temu_ship === '';
                        const missingUnit = !item.unit || item.unit === '-' || item.unit === '';
                        const missingUPC = !item.upc || item.upc === '-' || item.upc === '';
                        const missingMOQ = !item.moq || item.moq === '-' || item.moq === '' || item.moq == 0;

                        const tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td>${escapeHtml(item.Parent || '-')}</td>
                            <td>${escapeHtml(item.SKU || '-')}</td>
                            <td>${getStatusDot(item.status)}</td>

                            <td class="${isMissingCP ? 'text-danger fw-bold' : ''}">
                                ${isMissingCP ? 'Missing CP' : formatNumber(item.cp, 2)}
                            </td>

                            <td>${hasImage ? '<span class="text-success">✔</span>' : '<span class="text-danger"> Missing Image</span>'}</td>

                            <td>${hasValidDims 
                                ? `${formatNumber(item.l, 2)} × ${formatNumber(item.w, 2)} × ${formatNumber(item.h, 2)}`
                                : '<span class="text-danger"> Missing Dimensions</span>'}
                            </td>

                            <td>${missingEbay2Ship ? '<span class="text-danger">Missing</span>' : escapeHtml(item.ebay2ship)}</td>
                            <td>${missingLabelQty ? '<span class="text-danger">Missing</span>' : escapeHtml(item.label_qty)}</td>
                            <td>${missingTemuShip ? '<span class="text-danger">Missing</span>' : escapeHtml(item.temu_ship)}</td>
                            <td>${missingUnit ? '<span class="text-danger">Missing</span>' : escapeHtml(item.unit)}</td>
                            <td>${missingUPC ? '<span class="text-danger">Missing</span>' : escapeHtml(item.upc)}</td>
                            <td>${missingMOQ ? '<span class="text-danger">Missing</span>' : escapeHtml(item.moq)}</td>
                        `;
                        tbody.appendChild(tr);
                    });
                }

                // Update modal title with count
                document.getElementById('missingImagesModalLabel').textContent = 
                    `Missing Products Data (${missingData.length})`;

                // Show the modal
                const modal = new bootstrap.Modal(document.getElementById('missingImagesModal'));
                modal.show();
                });
            }


            // Updated function to show all columns except those in the hidden list
            function updateTableHeader(hiddenColumns) {
                const thead = document.querySelector('#row-callback-datatable thead tr');

                // Preserve current search input values so re-rendering header doesn't clear them
                const existingParentVal = document.getElementById('parentSearch')?.value || '';
                const existingSkuVal = document.getElementById('skuSearch')?.value || '';

                // Preserve missing data filter values - use global currentFilterValues if available, otherwise get from DOM
                const existingFilterValues = Object.keys(currentFilterValues).length > 0 ? currentFilterValues : {};
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    const columnName = filter.getAttribute('data-column');
                    if (columnName) {
                        const key = columnName === 'INV' ? 'Inventory' : columnName;
                        if (!existingFilterValues[key]) {
                            existingFilterValues[key] = filter.value;
                        }
                    }
                });
                if (existingFilterValues['INV'] !== undefined && existingFilterValues['Inventory'] === undefined) {
                    existingFilterValues['Inventory'] = existingFilterValues['INV'];
                    delete existingFilterValues['INV'];
                }
                // Update global filter values
                currentFilterValues = {...existingFilterValues};

                // Preserve focus and selection so user's typing isn't interrupted
                const activeEl = document.activeElement;
                const activeId = (activeEl && ['parentSearch', 'skuSearch'].includes(activeEl.id)) ? activeEl.id : null;
                const activeSelectionStart = activeEl && activeId ? activeEl.selectionStart : null;
                const activeSelectionEnd = activeEl && activeId ? activeEl.selectionEnd : null;

                // Store the checkbox column if it exists
                const checkboxTh = thead.querySelector('.checkbox-column');

                // Clear current header
                thead.innerHTML = '';

                // Re-add checkbox column if it exists
                if (checkboxTh) {
                    thead.appendChild(checkboxTh.cloneNode(true));
                }

                // All available columns
                const allColumns = [
                    "Images", "Parent", "SKU", "STATUS", "UPC", "Inventory", "OV L30", "DIL", "Unit", "CP$",
                    "FRGHT", "LP", "MSRP", "SHIP", "TEMU SHIP", "MOQ", "EBAY2 SHIP", "Label QTY", "WT ACT", "WT DECL", "Length", "Width", "Height",
                    "CBM", "Url", "Verified", "Action"
                ];

                // Add only columns that are not in the hidden list
                allColumns.forEach(colName => {
                    if (!hiddenColumns.includes(colName)) {
                        const th = document.createElement('th');

                        // Header = clickable sort label + (where supported) a filter control
                        const headerLabelMap = { 'Inventory': 'Inv', 'Verified': 'Ver', 'OV L30': 'L30', 'Images': 'Img', 'FRGHT': 'FRG' };
                        const headerTitleMap = { 'FRGHT': 'Freight' };
                        const labelText = headerLabelMap[colName] || colName;
                        const sortable = !['Action', 'Url'].includes(colName);
                        const sortActive = currentSort.col === colName;
                        const sortArrow = sortActive ? (currentSort.dir === 1 ? '▲' : '▼') : '⇅';
                        const labelHtml = sortable
                            ? `<div class="pm-sort-label${sortActive ? ' is-active' : ''}" data-sort-col="${escapeHtml(colName)}" role="button" tabindex="0" title="Click to sort">
                                    <span>${escapeHtml(labelText)}</span><span class="pm-sort-arrow" aria-hidden="true">${sortArrow}</span>
                               </div>`
                            : `<div>${escapeHtml(labelText)}</div>`;
                        const filterId = `filter${colName.replace(/\s+/g, '').replace(/[()]/g, '')}`;
                        const savedFilterValue = existingFilterValues && existingFilterValues[colName] ? existingFilterValues[colName] : 'all';

                        if (colName === 'STATUS') {
                            th.className = 'pm-status-col';
                            th.innerHTML = `
                                ${labelHtml}
                                <div class="pm-status-filter-wrap">
                                    <button type="button" class="pm-status-filter-trigger" aria-expanded="false" aria-haspopup="listbox">
                                        <span class="pm-status-filter-trigger-label">${savedFilterValue === 'all' ? 'All' : (pmStatusFilterLabels()[savedFilterValue] || savedFilterValue)}</span>
                                        <span class="pm-status-filter-caret" aria-hidden="true" style="font-size:9px;opacity:0.85;">▼</span>
                                    </button>
                                    <input type="hidden" id="${filterId}" class="missing-data-filter pm-status-filter-hidden" data-column="${colName}" value="${escapeHtml(savedFilterValue)}">
                                    <div class="pm-status-filter-menu" role="listbox">
                                        <button type="button" class="pm-status-filter-item" data-value="all" role="option"><span class="pm-status-filter-check" aria-hidden="true">✓</span><span>All</span></button>
                                        <button type="button" class="pm-status-filter-item" data-value="missing" role="option"><span class="pm-status-filter-item-spacer"></span><span>Missing</span></button>
                                        <button type="button" class="pm-status-filter-item" data-value="active" role="option"><span class="pm-status-marble pm-status-marble--active"></span><span>Active</span></button>
                                        <button type="button" class="pm-status-filter-item" data-value="inactive" role="option"><span class="pm-status-marble pm-status-marble--inactive"></span><span>Inactive</span></button>
                                        <button type="button" class="pm-status-filter-item" data-value="DC" role="option"><span class="pm-status-marble pm-status-marble--dc"></span><span>DC</span></button>
                                        <button type="button" class="pm-status-filter-item" data-value="upcoming" role="option"><span class="pm-status-marble pm-status-marble--upcoming"></span><span>Coming</span></button>
                                        <button type="button" class="pm-status-filter-item" data-value="2BDC" role="option"><span class="pm-status-marble pm-status-marble--2bdc"></span><span>2BDC</span></button>
                                    </div>
                                </div>`;
                        } else if (colName === 'Inventory') {
                            th.innerHTML = `
                                ${labelHtml}
                                <select id="${filterId}" class="form-control form-control-sm mt-1 missing-data-filter" style="font-size: 9px; padding: 2px 4px;" data-column="${colName}">
                                    <option value="all" ${savedFilterValue === 'all' ? 'selected' : ''}>All</option>
                                    <option value="0" ${savedFilterValue === '0' ? 'selected' : ''}>0</option>
                                </select>`;
                        } else if (['Parent', 'SKU', 'DIL', 'Verified', 'Action', 'Url'].includes(colName)) {
                            // Parent/SKU are searched from the toolbar; the rest have no "missing" filter.
                            th.innerHTML = labelHtml;
                        } else {
                            th.innerHTML = `
                                ${labelHtml}
                                <select id="${filterId}" class="form-control form-control-sm mt-1 missing-data-filter" style="font-size: 9px; padding: 2px 4px;" data-column="${colName}">
                                    <option value="all" ${savedFilterValue === 'all' ? 'selected' : ''}>All</option>
                                    <option value="missing" ${savedFilterValue === 'missing' ? 'selected' : ''}>Missing</option>
                                </select>`;
                        }
                        if (headerTitleMap[colName]) th.title = headerTitleMap[colName];

                        if (colName === "MOQ") {
                            th.title = "Minimum Order Quantity";
                        }

                        if (colName === "CP$") {
                            th.classList.add('pm-freeze-cp');
                        }

                        thead.appendChild(th);
                    }
                });

                // Ensure Action column is always visible if user has permissions
                const hasEditPermission = productPermissions.includes('edit');
                const hasDeletePermission = productPermissions.includes('delete');

                if ((hasEditPermission || hasDeletePermission) && !thead.querySelector('th').textContent.includes(
                        "Action")) {
                    let actionExists = false;
                    for (let i = 0; i < thead.children.length; i++) {
                        if (thead.children[i].textContent.trim() === "Action") {
                            actionExists = true;
                            break;
                        }
                    }

                    if (!actionExists) {
                        const actionTh = document.createElement('th');
                        actionTh.textContent = "Action";
                        thead.appendChild(actionTh);
                    }
                }

                // Update parent and SKU counts if they're visible
                const parentCount = document.getElementById('parentCount');
                const skuCount = document.getElementById('skuCount');

                // Restore any preserved search values to inputs that were recreated
                if (document.getElementById('parentSearch')) document.getElementById('parentSearch').value = existingParentVal;
                if (document.getElementById('skuSearch')) document.getElementById('skuSearch').value = existingSkuVal;

                // Restore missing data filter values and apply styling
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    const columnName = filter.getAttribute('data-column');
                    if (columnName && existingFilterValues[columnName]) {
                        filter.value = existingFilterValues[columnName];
                    }
                    // Apply styling based on current value
                    updateFilterStyling(filter);
                });

                // Restore focus and cursor position if applicable
                if (activeId) {
                    const restored = document.getElementById(activeId);
                    if (restored) {
                        restored.focus();
                        try {
                            if (typeof activeSelectionStart === 'number' && typeof activeSelectionEnd === 'number') {
                                restored.setSelectionRange(activeSelectionStart, activeSelectionEnd);
                            }
                        } catch (err) {
                            // ignore (some browsers may throw if input type doesn't support selection)
                        }
                    }
                }

                {
                    const parentSet = new Set();
                    let skuCountNum = 0;
                    tableData.forEach(item => {
                        if (item.Parent) parentSet.add(item.Parent);
                        // Only count SKUs that do NOT contain 'PARENT'
                        if (item.SKU && !String(item.SKU).toUpperCase().includes('PARENT'))
                            skuCountNum++;
                    });

                    if (document.getElementById('pmParentBadge')) document.getElementById('pmParentBadge').textContent = `Parent ${parentSet.size}`;
                    if (document.getElementById('pmSkuBadge')) document.getElementById('pmSkuBadge').textContent = `SKU ${skuCountNum}`;
                }

                updateStatusBadgesBar();

                // Setup missing data filter event listeners
                setupMissingDataFilters();
            }

            function updateStatusBadgesBar() {
                const bar = document.getElementById('statusBadgesBar');
                if (!bar) return;
                const statusCounts = { active: 0, inactive: 0, DC: 0, upcoming: 0, '2BDC': 0, zeroInv: 0 };
                (tableData || []).forEach(item => {
                    const sku = String(item.SKU || item.sku || '').toUpperCase();
                    if (sku.includes('PARENT')) return;
                    
                    // Count zero or null/empty inventory items from shopify_skus.inv
                    const shopifyInv = item.shopify_inv;
                    const inventory = parseFloat(shopifyInv);
                    if (shopifyInv === null || shopifyInv === '' || shopifyInv === undefined || inventory === 0 || isNaN(inventory)) {
                        statusCounts.zeroInv++;
                    }
                    
                    let raw = item.status;
                    if ((raw == null || raw === '') && item.Values) {
                        const V = typeof item.Values === 'string' ? (function(){ try { return JSON.parse(item.Values); } catch(e) { return {}; } })() : item.Values;
                        raw = V && V.status;
                    }
                    const s = String(raw || '').trim();
                    const lower = s.toLowerCase();
                    if (lower === 'active') statusCounts.active++;
                    else if (lower === 'inactive') statusCounts.inactive++;
                    else if (s.toUpperCase() === 'DC') statusCounts.DC++;
                    else if (lower === 'upcoming') statusCounts.upcoming++;
                    else if (s.toUpperCase() === '2BDC') statusCounts['2BDC']++;
                });
                bar.innerHTML = `
                    <span class="status-badge-item bg-active">Active ${statusCounts.active}</span>
                    <span class="status-badge-item bg-inactive">Inactive ${statusCounts.inactive}</span>
                    <span class="status-badge-item bg-dc">DC ${statusCounts.DC}</span>
                    <span class="status-badge-item bg-upcoming">Coming ${statusCounts.upcoming}</span>
                    <span class="status-badge-item bg-2bdc">2BDC ${statusCounts['2BDC']}</span>
                `;
            }

            function pmStatusFilterLabels() {
                return {
                    all: 'All',
                    missing: 'Missing',
                    active: 'Active',
                    inactive: 'Inactive',
                    DC: 'DC',
                    upcoming: 'Coming',
                    '2BDC': '2BDC'
                };
            }

            function getStatusDisplayLabel(raw) {
                const s = String(raw || '').trim();
                if (!s) return '';
                const lower = s.toLowerCase();
                const upper = s.toUpperCase();
                if (lower === 'active') return 'Active';
                if (lower === 'inactive') return 'Inactive';
                if (lower === 'upcoming') return 'Coming';
                if (upper === 'DC') return 'DC';
                if (upper === '2BDC') return '2BDC';
                return s;
            }

            function getStatusMarbleModifier(raw) {
                const s = String(raw || '').trim();
                if (!s) return 'muted';
                const lower = s.toLowerCase();
                const upper = s.toUpperCase();
                if (lower === 'active') return 'active';
                if (lower === 'inactive') return 'inactive';
                if (upper === 'DC') return 'dc';
                if (lower === 'upcoming') return 'upcoming';
                if (upper === '2BDC') return '2bdc';
                return 'muted';
            }

            function getStatusCellDisplayHtml(status) {
                const raw = String(status || '').trim();
                if (!raw) return '';
                const mod = getStatusMarbleModifier(raw);
                const label = escapeHtml(getStatusDisplayLabel(raw));
                return `<span class="pm-status-cell-inner"><span class="pm-status-marble pm-status-marble--${mod}" title="${escapeHtml(raw)}"></span><span class="pm-status-cell-text">${label}</span></span>`;
            }

            function positionPmStatusFilterMenu(wrap) {
                const menu = wrap.querySelector('.pm-status-filter-menu');
                const trigger = wrap.querySelector('.pm-status-filter-trigger');
                if (!menu || !trigger) return;
                const r = trigger.getBoundingClientRect();
                const w = Math.max(r.width, 200);
                menu.style.position = 'fixed';
                menu.style.top = (r.bottom + 4) + 'px';
                menu.style.left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) + 'px';
                menu.style.minWidth = w + 'px';
                menu.style.zIndex = '4000';
            }

            function refreshPmStatusFilterUI() {
                const wrap = document.querySelector('.pm-status-filter-wrap');
                if (!wrap) return;
                const hidden = wrap.querySelector('.pm-status-filter-hidden');
                const trigger = wrap.querySelector('.pm-status-filter-trigger');
                const labelEl = trigger && trigger.querySelector('.pm-status-filter-trigger-label');
                if (!hidden || !trigger || !labelEl) return;
                const v = hidden.value || 'all';
                const map = pmStatusFilterLabels();
                labelEl.textContent = Object.prototype.hasOwnProperty.call(map, v) ? map[v] : v;
                trigger.classList.toggle('pm-status-filter-trigger--alert', v === 'missing');
                wrap.querySelectorAll('.pm-status-filter-item').forEach(btn => {
                    btn.classList.toggle('is-selected', btn.getAttribute('data-value') === v);
                });
            }

            // Update filter styling based on selected value
            function updateFilterStyling(filter) {
                const col = filter.getAttribute('data-column');
                if (filter.classList && filter.classList.contains('pm-status-filter-hidden')) {
                    refreshPmStatusFilterUI();
                    return;
                }
                if (filter.value === 'missing' || (filter.value === '0' && col === 'Inventory')) {
                    filter.style.backgroundColor = '#fecaca';
                    filter.style.color = '#dc2626';
                    filter.style.fontWeight = 'bold';
                    filter.style.borderColor = '#ef4444';
                } else {
                    filter.style.backgroundColor = 'rgba(255, 255, 255, 0.9)';
                    filter.style.color = '#333';
                    filter.style.fontWeight = 'normal';
                    filter.style.borderColor = '#ddd';
                }
            }

            // Setup missing data filter event listeners
            function setupMissingDataFilters() {
                // Apply styling to all existing filters
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    // Apply initial styling
                    updateFilterStyling(filter);
                });
            }

            // Modified row rendering to respect column permissions
            function renderRow(item, allowedColumns, isParent = false) {
                const row = document.createElement('tr');

                if (isParent) {
                    row.style.backgroundColor = '#fffef2';
                    row.style.fontWeight = '500';
                }

                // If in selection mode, add checkbox first (including parent rows)
                if (selectionMode) {
                    const isChecked = selectedItems[item.SKU] ? 'checked' : '';
                    const checkboxCell = document.createElement('td');
                    checkboxCell.className = 'checkbox-cell';
                    checkboxCell.style.textAlign = 'center';
                    
                    // Ensure we have an ID - try multiple sources
                    let itemId = item.id;
                    if (!itemId || itemId === '' || itemId === null || itemId === undefined) {
                        // Try to get from productMap
                        const product = productMap.get(item.SKU);
                        if (product && product.id) {
                            itemId = product.id;
                        }
                    }
                    
                    checkboxCell.innerHTML = `
            <input type="checkbox" class="row-checkbox" 
                data-sku="${escapeHtml(item.SKU || '')}" 
                data-id="${escapeHtml(itemId || '')}" ${isChecked}>
        `;
                    row.appendChild(checkboxCell);
                }

                // Add only allowed columns
                allowedColumns.forEach(colName => {
                    const cell = document.createElement('td');

                    // Add appropriate cell content based on column name
                    switch (colName) {
                        case "Parent":
                            cell.textContent = escapeHtml(item.Parent) || '-';
                            break;

                        case "SKU": {
                            const skuHasUrl2 = !isDataMissing(item.l2_url);
                            cell.innerHTML = skuHasUrl2
                                ? `<a href="${escapeHtml(item.l2_url)}" target="_blank" class="sku-hover" data-sku="${escapeHtml(item.SKU) || ''}" data-image="${item.image_path ? item.image_path : ''}" style="color:#0a3d91; font-weight:600; text-decoration:none;">${escapeHtml(item.SKU) || '-'}</a>`
                                : `<span class="sku-hover" data-sku="${escapeHtml(item.SKU) || ''}" data-image="${item.image_path ? item.image_path : ''}" style="color:#dc3545; font-weight:600;">${escapeHtml(item.SKU) || '-'}</span>`;
                            break;
                        }

                            // Add cases for other columns...

                        case "Action": {
                            cell.className = 'text-center';
                            const isParentPlaceholder = item.SKU && String(item.SKU).toUpperCase().includes('PARENT');
                            cell.innerHTML = `
                    <div class="d-inline-flex">
                        ${!isParentPlaceholder ?
                            `<button type="button" class="btn btn-sm btn-outline-info cp-history-btn me-1" data-sku="${escapeHtml(item.SKU)}" title="CP change history">
                                                                            <i class="bi bi-clock-history"></i>
                                                                        </button>
                             <button type="button" class="btn btn-sm btn-outline-info sync-web-price-btn me-1" data-sku="${escapeHtml(item.SKU)}" title="Sync website price">
                                                                            <i class="bi bi-currency-dollar"></i>
                                                                        </button>`
                            : ''
                        }
                        ${hasEditPermission ? 
                            `<button type="button" class="btn btn-sm btn-outline-warning edit-btn me-1" data-sku="${escapeHtml(item.SKU)}">
                                                                            <i class="bi bi-pencil-square"></i>
                                                                        </button>` 
                            : ''
                        }
                        ${hasEditPermission && !isParentPlaceholder ? 
                            `<button type="button" class="btn btn-sm btn-outline-secondary duplicate-btn me-1" data-sku="${escapeHtml(item.SKU)}" title="Duplicate as new SKU">
                                                                            <i class="bi bi-files"></i>
                                                                        </button>` 
                            : ''
                        }
                        ${hasDeletePermission ? 
                            `<button type="button" class="btn btn-sm btn-outline-danger delete-btn" data-id="${escapeHtml(item.id)}" data-sku="${escapeHtml(item.SKU)}">
                                                                            <i class="bi bi-archive"></i>
                                                                        </button>` 
                            : ''
                        }
                        ${(!hasEditPermission && !hasDeletePermission && isParentPlaceholder) ? '-' : ''}
                    </div>
                `;
                            break;
                        }

                        default:
                            // Handle any other column using the columnDefs mapping
                            if (columnDefs[colName]) {
                                const key = columnDefs[colName].key;
                                // Format based on column type
                                if (["lp", "cp", "frght"].includes(key)) {
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item[key], 2);
                                } else if (["wt_act", "wt_decl", "l", "w", "h"].includes(key)) {
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item[key] || 0, 2);
                                } else if (key === "cbm") {
                                    cell.className = 'text-center';
                                    cell.textContent = formatNumber(item[key], 4);
                                } else if (key === "l2_url") {
                                    cell.className = 'text-center';
                                    cell.innerHTML = item[key] ?
                                        `<a href="${escapeHtml(item[key])}" target="_blank"><i class="fas fa-external-link-alt"></i></a>` :
                                        '-';
                                } else {
                                    cell.textContent = escapeHtml(item[key]) || '-';
                                }
                            }
                            break;
                    }

                    row.appendChild(cell);
                });

                return row;
            }

            // In your initializeTable function, modify:
            function initializeTable() {
                // Get columns to hide
                const hiddenColumns = getUserHiddenColumns();

                // Update header to exclude hidden columns
                updateTableHeader(hiddenColumns);

                // Rest of initialization...
                loadData();
                setupSearch();
                setupHeaderColumnSearch();
                setupImport();
                setupAddProductModal();
                setupProgressModal();
                setupSelectionMode();
                setupBatchProcessing();
                setupBulkActionsModal();
                setupDuplicateProductModal();
                setupMissingDataButtons();
                setupCpManager();
            }

            // ---------------------------------------------------------------
            // CP (Cost Price) manager: edit CP, require reason on increase,
            // view change history (newest first) and approve changes.
            // ---------------------------------------------------------------
            const CP_APPROVER_EMAILS = ['inventory@5core.com', 'president@5core.com', 'mgr-content@5core.com'];
            const canApproveCp = CP_APPROVER_EMAILS.includes(String(currentUserEmail || '').toLowerCase());

            function cpFmt(v) {
                if (v === null || v === undefined || v === '' || isNaN(parseFloat(v))) return '—';
                return parseFloat(v).toFixed(2);
            }

            const cpHistoryChartDataUrl = @json(route('product_master.cp.chart'));
            let cpMasterHistoryChart = null;
            let cpMasterHistoryChartDays = 365;
            let cpMasterHistoryChartSku = '';
            let cpMasterHistoryChartCurrent = '';

            function cpMasterHistoryDotHtml(sku, currentCp) {
                const s = String(sku || '').trim();
                if (!s || s.toUpperCase().includes('PARENT')) {
                    return '';
                }
                const cur = (currentCp !== null && currentCp !== undefined && currentCp !== '' && currentCp !== '-')
                    ? String(currentCp)
                    : '';
                return `<button type="button" class="cp-col-history-dot" data-sku="${escapeHtml(s)}" data-current-cp="${escapeHtml(cur)}" title="View CP history (Rolling L365)"><span></span></button>`;
            }

            function openCpMasterHistoryChart(sku, currentCp) {
                const s = String(sku || '').trim();
                if (!s) {
                    return;
                }
                cpMasterHistoryChartSku = s;
                cpMasterHistoryChartCurrent = currentCp != null ? String(currentCp) : '';
                cpMasterHistoryChartDays = 365;
                const rangeEl = document.getElementById('cp-history-chart-range');
                if (rangeEl) {
                    rangeEl.value = '365';
                }
                const titleEl = document.getElementById('cpHistoryChartModalLabel');
                if (titleEl) {
                    titleEl.innerHTML = `<i class="fas fa-chart-line me-1"></i> CP Master — ${escapeHtml(s)} · Rolling L365`;
                }
                const modalEl = document.getElementById('cpHistoryChartModal');
                if (!modalEl || !window.bootstrap?.Modal) {
                    return;
                }
                if (modalEl.parentElement !== document.body) {
                    document.body.appendChild(modalEl);
                }
                modalEl.addEventListener('shown.bs.modal', function () {
                    try { cpMasterHistoryChart?.reflow(); } catch (e) {}
                }, { once: true });
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                loadCpMasterHistoryChart();
            }

            function loadCpMasterHistoryChart() {
                const loading = document.getElementById('cp-history-chart-loading');
                const container = document.getElementById('cp-history-chart-container');
                const noData = document.getElementById('cp-history-chart-nodata');
                if (loading) loading.style.display = '';
                if (container) container.style.display = 'none';
                if (noData) noData.style.display = 'none';
                if (!cpMasterHistoryChartSku) {
                    if (loading) loading.style.display = 'none';
                    if (noData) noData.style.display = '';
                    return;
                }
                const params = new URLSearchParams({
                    sku: cpMasterHistoryChartSku,
                    days: String(cpMasterHistoryChartDays || 365),
                });
                if (cpMasterHistoryChartCurrent) {
                    params.set('current_cp', String(cpMasterHistoryChartCurrent).replace(/[$,]/g, ''));
                }
                fetch(`${cpHistoryChartDataUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then(r => r.json())
                    .then(response => {
                        if (loading) loading.style.display = 'none';
                        const points = response && response.success && Array.isArray(response.data) ? response.data : [];
                        if (!points.length) {
                            if (noData) noData.style.display = '';
                            return;
                        }
                        if (container) container.style.display = '';
                        renderCpMasterHistoryChart(points);
                    })
                    .catch(() => {
                        if (loading) loading.style.display = 'none';
                        if (noData) noData.style.display = '';
                    });
            }

            function renderCpMasterHistoryChart(points) {
                const el = document.getElementById('cp-history-chart');
                if (!el || typeof Highcharts === 'undefined') {
                    return;
                }
                const categories = points.map(p => p.date);
                const values = points.map(p => {
                    const v = parseFloat(p.value);
                    return Number.isFinite(v) ? Math.round(v * 100) / 100 : null;
                });
                if (cpMasterHistoryChart) {
                    try { cpMasterHistoryChart.destroy(); } catch (e) {}
                    cpMasterHistoryChart = null;
                }
                cpMasterHistoryChart = Highcharts.chart(el, {
                    chart: {
                        type: 'line',
                        height: 300,
                        backgroundColor: 'transparent',
                        spacing: [8, 8, 12, 8],
                        marginRight: 16,
                    },
                    title: { text: null },
                    credits: { enabled: false },
                    xAxis: { categories, tickInterval: Math.max(1, Math.floor(categories.length / 8)) },
                    yAxis: { title: { text: 'CP ($)' } },
                    legend: { enabled: false },
                    tooltip: {
                        pointFormatter: function () {
                            return `<b>$${Number(this.y).toFixed(2)}</b>`;
                        },
                    },
                    plotOptions: {
                        line: {
                            marker: { enabled: true, radius: 3 },
                            color: '#166534',
                            lineWidth: 2,
                            connectNulls: true,
                        },
                    },
                    series: [{ name: 'CP', data: values }],
                });
                requestAnimationFrame(function () {
                    try { cpMasterHistoryChart?.reflow(); } catch (e) {}
                });
            }

            function setupCpManager() {
                if (window.__cpManagerBound) return;
                window.__cpManagerBound = true;

                const csrf = document.querySelector('meta[name="csrf-token"]').content;

                // Open the CP modal (delegated so it works across all render paths).
                document.addEventListener('click', function(e) {
                    const btn = e.target.closest('.cp-btn');
                    if (!btn) return;
                    e.preventDefault();
                    openCpModal(btn.getAttribute('data-sku'), 'cp');
                });

                document.addEventListener('click', function(e) {
                    const btn = e.target.closest('.lp-btn');
                    if (!btn) return;
                    e.preventDefault();
                    openCpModal(btn.getAttribute('data-sku'), 'lp');
                });

                document.addEventListener('click', function(e) {
                    const dot = e.target.closest('.cp-col-history-dot');
                    if (!dot) return;
                    e.preventDefault();
                    e.stopPropagation();
                    openCpMasterHistoryChart(dot.getAttribute('data-sku'), dot.getAttribute('data-current-cp'));
                });

                document.getElementById('cp-history-chart-range')?.addEventListener('change', function () {
                    const days = parseInt(this.value, 10);
                    cpMasterHistoryChartDays = Number.isFinite(days) ? days : 365;
                    const titleEl = document.getElementById('cpHistoryChartModalLabel');
                    if (titleEl && cpMasterHistoryChartSku) {
                        titleEl.innerHTML = `<i class="fas fa-chart-line me-1"></i> CP Master — ${escapeHtml(cpMasterHistoryChartSku)} · Rolling L${cpMasterHistoryChartDays}`;
                    }
                    loadCpMasterHistoryChart();
                });

                // History icon: open the CP modal with the history section expanded.
                document.addEventListener('click', function(e) {
                    const hb = e.target.closest('.cp-history-btn');
                    if (!hb) return;
                    e.preventDefault();
                    const sku = hb.getAttribute('data-sku');
                    openCpModal(sku);
                    // History-only view: hide the edit portion, show just the history.
                    const editSection = document.getElementById('cpEditSection');
                    if (editSection) editSection.style.display = 'none';
                    const section = document.getElementById('cpHistorySection');
                    if (section) section.style.display = 'block';
                    loadCpHistory(sku);
                });

                const inputEl = document.getElementById('cpModalInput');
                if (inputEl) {
                    inputEl.addEventListener('input', syncLpFromCp);
                }
                const lpInputEl = document.getElementById('cpModalLpInput');
                if (lpInputEl) {
                    lpInputEl.addEventListener('input', syncCpFromLp);
                }

                const saveBtn = document.getElementById('cpSaveBtn');
                if (saveBtn) saveBtn.addEventListener('click', saveCp);

                const histBtn = document.getElementById('cpHistoryBtn');
                if (histBtn) histBtn.addEventListener('click', function() {
                    const section = document.getElementById('cpHistorySection');
                    const isHidden = section.style.display === 'none' || !section.style.display;
                    section.style.display = isHidden ? 'block' : 'none';
                    if (isHidden) loadCpHistory(document.getElementById('cpModalSku').value);
                });

                // Approve buttons inside the history table (delegated).
                document.addEventListener('click', function(e) {
                    const ab = e.target.closest('.cp-approve-btn');
                    if (!ab) return;
                    e.preventDefault();
                    approveCp(ab.getAttribute('data-id'), ab);
                });

                // Approve (and archive) buttons inside the all-SKU history table.
                document.addEventListener('click', function(e) {
                    const ab = e.target.closest('.cp-approve-all-btn');
                    if (!ab) return;
                    e.preventDefault();
                    approveCpAll(ab.getAttribute('data-id'), ab);
                });

                // Unarchive buttons inside the all-SKU history table.
                document.addEventListener('click', function(e) {
                    const ub = e.target.closest('.cp-unarchive-all-btn');
                    if (!ub) return;
                    e.preventDefault();
                    unarchiveCpAll(ub.getAttribute('data-id'), ub);
                });

                // Global "CP History" (all SKUs).
                const allBtn = document.getElementById('cpAllHistoryBtn');
                if (allBtn) allBtn.addEventListener('click', function() {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('cpAllHistoryModal')).show();
                    loadAllCpHistory();
                });
                const allRefresh = document.getElementById('cpAllHistoryRefresh');
                if (allRefresh) allRefresh.addEventListener('click', loadAllCpHistory);
                const showArchived = document.getElementById('cpShowArchived');
                if (showArchived) showArchived.addEventListener('change', loadAllCpHistory);
            }

            async function loadAllCpHistory() {
                const body = document.getElementById('cpAllHistoryBody');
                if (!body) return;
                const includeArchived = document.getElementById('cpShowArchived') && document.getElementById('cpShowArchived').checked ? 1 : 0;
                body.innerHTML = '<tr><td colspan="8" class="text-center py-3"><span class="spinner-border spinner-border-sm"></span></td></tr>';
                try {
                    const res = await fetch('/product-master/cp-all-history?include_archived=' + includeArchived, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (!data.success || !Array.isArray(data.history) || data.history.length === 0) {
                        body.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No history yet.</td></tr>';
                        return;
                    }
                    body.innerHTML = data.history.map(renderAllCpHistoryRow).join('');
                } catch (err) {
                    body.innerHTML = '<tr><td colspan="8" class="text-center text-danger">Failed to load history.</td></tr>';
                }
            }

            async function approveCpAll(id, btnEl) {
                if (btnEl) {
                    btnEl.disabled = true;
                    btnEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                }
                try {
                    const res = await fetch('/product-master/cp-approve', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ id: id })
                    });
                    const data = await res.json();
                    if (!res.ok || !data.success) {
                        showToast('danger', data.message || 'Failed to approve.');
                        if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="fas fa-check me-1"></i>Approve'; }
                        return;
                    }
                    showToast('success', data.message || 'Approved and archived.');
                    loadAllCpHistory();
                } catch (err) {
                    showToast('danger', 'Error: ' + err.message);
                    if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="fas fa-check me-1"></i>Approve'; }
                }
            }

            async function unarchiveCpAll(id, btnEl) {
                if (btnEl) {
                    btnEl.disabled = true;
                    btnEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                }
                try {
                    const res = await fetch('/product-master/cp-unarchive', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ id: id })
                    });
                    const data = await res.json();
                    if (!res.ok || !data.success) {
                        showToast('danger', data.message || 'Failed to unarchive.');
                        if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="fas fa-rotate-left me-1"></i>Unarchive'; }
                        return;
                    }
                    showToast('success', data.message || 'Unarchived.');
                    loadAllCpHistory();
                } catch (err) {
                    showToast('danger', 'Error: ' + err.message);
                    if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="fas fa-rotate-left me-1"></i>Unarchive'; }
                }
            }

            function renderAllCpHistoryRow(h) {
                const arrow = h.is_increase
                    ? '<span style="color:#dc3545;font-weight:700;">▲ Increase</span>'
                    : '<span style="color:#198754;font-weight:700;">▼ Lower/First</span>';
                const oldNew = `${cpFmt(h.old_cp)} → <strong>${cpFmt(h.new_cp)}</strong>`;

                let pct;
                const oldVal = parseFloat(h.old_cp);
                const newVal = parseFloat(h.new_cp);
                if (isNaN(oldVal) || oldVal === 0) {
                    pct = '<span class="text-muted">—</span>';
                } else {
                    const change = ((newVal - oldVal) / oldVal) * 100;
                    const color = change > 0 ? '#dc3545' : (change < 0 ? '#198754' : '#6c757d');
                    const sign = change > 0 ? '+' : '';
                    pct = `<span style="color:${color};font-weight:700;">${sign}${change.toFixed(2)}%</span>`;
                }

                const reason = h.reason ? escapeHtml(h.reason) : '<span class="text-muted">—</span>';
                const changedBy = h.changed_by ? escapeHtml(h.changed_by) : '<span class="text-muted">—</span>';

                let approval;
                if (h.approved) {
                    const unarchiveBtn = canApproveCp
                        ? `<div class="mt-1"><button type="button" class="btn btn-sm btn-outline-warning cp-unarchive-all-btn" data-id="${h.id}" title="Move back to pending">
                                    <i class="fas fa-rotate-left me-1"></i>Unarchive</button></div>`
                        : '';
                    approval = `<span class="badge bg-secondary" title="Approved by ${escapeHtml(h.approved_by || '')} on ${escapeHtml(h.approved_at || '')}">
                                    <i class="fas fa-box-archive me-1"></i>Archived</span>
                                <div class="small text-muted mt-1">${escapeHtml(h.approved_by || '')}</div>${unarchiveBtn}`;
                } else if (canApproveCp) {
                    approval = `<button type="button" class="btn btn-sm btn-success cp-approve-all-btn" data-id="${h.id}">
                                    <i class="fas fa-check me-1"></i>Approve</button>`;
                } else {
                    approval = '<span class="badge bg-warning text-dark">Pending</span>';
                }

                return `<tr>
                            <td>${escapeHtml(h.created_at || '—')}</td>
                            <td class="text-nowrap fw-semibold">${escapeHtml(h.sku || '—')}</td>
                            <td class="text-nowrap">${oldNew}</td>
                            <td>${arrow}</td>
                            <td class="text-nowrap">${pct}</td>
                            <td>${reason}</td>
                            <td>${changedBy}</td>
                            <td>${approval}</td>
                        </tr>`;
            }

            let cpLpSyncLock = false;

            function productCpValue(product) {
                if (!product) return null;
                const raw = product.cp ?? (product.Values ? product.Values.cp : null);
                const n = parseFloat(raw);
                return Number.isFinite(n) ? n : null;
            }

            function productLpValue(product) {
                if (!product) return null;
                const raw = product.lp ?? (product.Values ? product.Values.lp : null);
                const n = parseFloat(raw);
                return Number.isFinite(n) ? n : null;
            }

            function rowFreightForProduct(product) {
                if (!product) return 0;
                const resolved = resolveItemDimFreight(product);
                if (resolved && Number.isFinite(parseFloat(resolved.frght))) {
                    return parseFloat(resolved.frght);
                }
                const stored = parseFloat(product.frght);
                return Number.isFinite(stored) ? stored : 0;
            }

            // Checked rows, excluding parent placeholders. When the row being edited
            // is part of the selection, every selected row is a target. Otherwise
            // only that row is updated so unchecked rows stay as they are.
            function cpUpdateTargets(sourceSku) {
                const selected = Object.keys(selectedItems || {}).filter(s =>
                    s && !String(s).toUpperCase().includes('PARENT'));
                if (sourceSku && selected.indexOf(sourceSku) !== -1) {
                    return selected;
                }
                return sourceSku ? [sourceSku] : [];
            }

            function cpIncreaseForTargets(nextCp, targets) {
                const next = parseFloat(nextCp);
                if (!Number.isFinite(next)) return false;
                return (targets || []).some(sku => {
                    const current = productCpValue(productMap.get(sku));
                    return current !== null && next > current + 0.0001;
                });
            }

            function syncLpFromCp() {
                if (cpLpSyncLock) return;
                cpLpSyncLock = true;
                const cp = parseFloat(document.getElementById('cpModalInput').value);
                const frg = parseFloat(document.getElementById('cpModalFreight').value) || 0;
                const lpEl = document.getElementById('cpModalLpInput');
                if (lpEl && Number.isFinite(cp)) {
                    lpEl.value = (cp + frg).toFixed(2);
                }
                cpLpSyncLock = false;
                toggleCpReason();
            }

            function syncCpFromLp() {
                if (cpLpSyncLock) return;
                cpLpSyncLock = true;
                const lp = parseFloat(document.getElementById('cpModalLpInput').value);
                const frg = parseFloat(document.getElementById('cpModalFreight').value) || 0;
                const cpEl = document.getElementById('cpModalInput');
                if (cpEl && Number.isFinite(lp)) {
                    cpEl.value = Math.max(0, lp - frg).toFixed(2);
                }
                cpLpSyncLock = false;
                toggleCpReason();
            }

            function updateCpBulkNote(sourceSku) {
                const note = document.getElementById('cpBulkNote');
                if (!note) return;
                const targets = cpUpdateTargets(sourceSku);
                if (targets.length > 1) {
                    note.style.display = 'block';
                    note.textContent = 'CP and LP will be saved for all ' + targets.length + ' selected products. Unselected rows stay unchanged.';
                } else {
                    note.style.display = 'none';
                    note.textContent = '';
                }
            }

            function findProductRowBySku(sku) {
                const rows = document.querySelectorAll('#table-body tr');
                for (const row of rows) {
                    const el = row.querySelector('.sku-hover');
                    if (el && el.getAttribute('data-sku') === sku) return row;
                }
                return null;
            }

            function cpCellInnerHtml(sku, cp) {
                const formatted = cpFmt(cp);
                const shown = formatted === '—'
                    ? '<span class="missing-data-indicator" title="Missing Data">M</span>'
                    : formatted;
                const pen = `<button type="button" class="btn btn-sm cp-btn ms-1" data-sku="${escapeHtml(sku)}" title="Edit Cost Price (CP)"><i class="bi bi-pencil-square"></i></button>`;
                return `<span class="cp-value">${shown}</span>${cpMasterHistoryDotHtml(sku, cp)}${pen}`;
            }

            function lpCellInnerHtml(sku, lp) {
                const formatted = formatNumber(lp, 2);
                const shown = (formatted === '-' || formatted === '')
                    ? '<span class="missing-data-indicator" title="Missing Data">M</span>'
                    : formatted;
                const pen = `<button type="button" class="btn btn-sm lp-btn ms-1" data-sku="${escapeHtml(sku)}" title="Edit Landed Price (LP)"><i class="bi bi-pencil-square"></i></button>`;
                return `<span class="lp-value">${shown}</span>${pen}`;
            }

            function paintCpLpOnRow(sku, cp, lp) {
                const row = findProductRowBySku(sku);
                if (!row) return;
                const cpCell = row.querySelector('td.pm-freeze-cp');
                if (cpCell && cp !== null && cp !== undefined) {
                    cpCell.innerHTML = cpCellInnerHtml(sku, cp);
                }
                const lpCell = row.querySelector('td.pm-lp-cell');
                if (lpCell && lp !== null && lp !== undefined && lp !== '') {
                    lpCell.innerHTML = lpCellInnerHtml(sku, lp);
                }
            }

            function patchProductCpLp(sku, cp, lp, frght) {
                const apply = (product) => {
                    if (!product) return;
                    if (cp !== null && cp !== undefined) product.cp = cp;
                    if (lp !== null && lp !== undefined) product.lp = lp;
                    if (frght !== null && frght !== undefined) product.frght = frght;
                    if (!product.Values || typeof product.Values === 'string') {
                        try { product.Values = product.Values ? JSON.parse(product.Values) : {}; } catch (e) { product.Values = {}; }
                    }
                    if (cp !== null && cp !== undefined) product.Values.cp = cp;
                    if (lp !== null && lp !== undefined) product.Values.lp = lp;
                    if (frght !== null && frght !== undefined) product.Values.frght = frght;
                };
                apply(productMap.get(sku));
                const idx = tableData.findIndex(p => (p.SKU || p.sku) === sku);
                if (idx !== -1) apply(tableData[idx]);
            }

            function snapshotCpLp(skus) {
                return (skus || []).map(sku => {
                    const product = productMap.get(sku);
                    return {
                        sku: sku,
                        cp: productCpValue(product),
                        lp: productLpValue(product),
                        frght: product ? product.frght : null
                    };
                });
            }

            function restoreCpLpSnapshot(snapshot) {
                (snapshot || []).forEach(row => {
                    patchProductCpLp(row.sku, row.cp, row.lp, row.frght);
                    paintCpLpOnRow(row.sku, row.cp, row.lp);
                });
            }

            function openCpModal(sku, focusField) {
                const product = productMap.get(sku);
                const currentCp = productCpValue(product);
                const currentLp = productLpValue(product);
                const freight = rowFreightForProduct(product);

                document.getElementById('cpModalSku').value = sku || '';
                document.getElementById('cpModalCurrent').value = (currentCp ?? '');
                document.getElementById('cpModalFreight').value = freight;
                document.getElementById('cpModalSkuDisplay').textContent = sku || '—';
                document.getElementById('cpModalCurrentDisplay').textContent = cpFmt(currentCp);

                const input = document.getElementById('cpModalInput');
                input.value = currentCp !== null ? currentCp.toFixed(2) : '';
                input.classList.remove('is-invalid');

                const lpInput = document.getElementById('cpModalLpInput');
                if (lpInput) {
                    if (currentLp !== null) {
                        lpInput.value = currentLp.toFixed(2);
                    } else if (currentCp !== null) {
                        lpInput.value = (currentCp + freight).toFixed(2);
                    } else {
                        lpInput.value = '';
                    }
                }

                document.getElementById('cpReasonInput').value = '';
                document.getElementById('cpReasonInput').classList.remove('is-invalid');
                document.getElementById('cpReasonWrapper').style.display = 'none';

                document.getElementById('cpHistorySection').style.display = 'none';
                document.getElementById('cpEditSection').style.display = 'block';
                updateCpBulkNote(sku);

                bootstrap.Modal.getOrCreateInstance(document.getElementById('cpModal')).show();
                toggleCpReason();
                setTimeout(() => {
                    const focusEl = document.getElementById(focusField === 'lp' ? 'cpModalLpInput' : 'cpModalInput');
                    if (focusEl) focusEl.focus();
                }, 250);
            }

            function toggleCpReason() {
                const sku = document.getElementById('cpModalSku').value;
                const next = document.getElementById('cpModalInput').value;
                const wrapper = document.getElementById('cpReasonWrapper');
                const isIncrease = cpIncreaseForTargets(next, cpUpdateTargets(sku));
                wrapper.style.display = isIncrease ? 'block' : 'none';
            }

            async function saveCp() {
                const sku = document.getElementById('cpModalSku').value;
                const input = document.getElementById('cpModalInput');
                const lpInput = document.getElementById('cpModalLpInput');
                const reasonEl = document.getElementById('cpReasonInput');

                if ((input.value.trim() === '' || isNaN(parseFloat(input.value))) && lpInput && lpInput.value.trim() !== '') {
                    syncCpFromLp();
                }

                const newCp = input.value.trim();

                input.classList.remove('is-invalid');
                reasonEl.classList.remove('is-invalid');

                if (newCp === '' || isNaN(parseFloat(newCp)) || parseFloat(newCp) < 0) {
                    document.getElementById('cpModalInputFeedback').textContent = 'Please enter a valid CP.';
                    input.classList.add('is-invalid');
                    return;
                }

                const targets = cpUpdateTargets(sku);
                const reason = reasonEl.value.trim();

                if (cpIncreaseForTargets(newCp, targets) && reason === '') {
                    document.getElementById('cpReasonWrapper').style.display = 'block';
                    document.getElementById('cpReasonFeedback').textContent = 'A reason is required when the CP increases.';
                    reasonEl.classList.add('is-invalid');
                    return;
                }

                const snapshot = snapshotCpLp(targets);
                const saveBtn = document.getElementById('cpSaveBtn');
                const originalHtml = saveBtn.innerHTML;
                saveBtn.disabled = true;
                saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving...';

                try {
                    const res = await fetch('/product-master/cp-update', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ sku: sku, skus: targets, cp: newCp, reason: reason })
                    });
                    const data = await res.json().catch(() => ({}));

                    if (!res.ok || !data.success) {
                        restoreCpLpSnapshot(snapshot);
                        if (data.requires_reason) {
                            document.getElementById('cpReasonWrapper').style.display = 'block';
                            document.getElementById('cpReasonFeedback').textContent = data.message || 'Reason required.';
                            reasonEl.classList.add('is-invalid');
                        } else {
                            showToast('danger', data.message || 'Failed to update CP.');
                        }
                        return;
                    }

                    const savedRows = Array.isArray(data.rows) && data.rows.length
                        ? data.rows
                        : [{ sku: sku, current_cp: data.current_cp, current_lp: data.current_lp }];
                    savedRows.forEach(row => {
                        patchProductCpLp(row.sku, row.current_cp, row.current_lp, row.frght);
                        paintCpLpOnRow(row.sku, row.current_cp, row.current_lp);
                    });

                    const modalEl = document.getElementById('cpModal');
                    const modalInstance = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                    if (modalInstance) modalInstance.hide();
                    showToast('success', 'Saved.');
                } catch (err) {
                    restoreCpLpSnapshot(snapshot);
                    showToast('danger', 'Error: ' + err.message);
                } finally {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = originalHtml;
                }
            }

            async function loadCpHistory(sku) {
                const body = document.getElementById('cpHistoryBody');
                body.innerHTML = '<tr><td colspan="7" class="text-center py-3"><span class="spinner-border spinner-border-sm"></span></td></tr>';
                try {
                    const res = await fetch('/product-master/cp-history?sku=' + encodeURIComponent(sku), {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    if (!data.success || !Array.isArray(data.history) || data.history.length === 0) {
                        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No history yet.</td></tr>';
                        return;
                    }
                    body.innerHTML = data.history.map(renderCpHistoryRow).join('');
                } catch (err) {
                    body.innerHTML = '<tr><td colspan="7" class="text-center text-danger">Failed to load history.</td></tr>';
                }
            }

            function renderCpHistoryRow(h) {
                const arrow = h.is_increase
                    ? '<span style="color:#dc3545;font-weight:700;">▲ Increase</span>'
                    : '<span style="color:#198754;font-weight:700;">▼ Lower/First</span>';
                const oldNew = `${cpFmt(h.old_cp)} → <strong>${cpFmt(h.new_cp)}</strong>`;

                // % change over the last price (red = up, green = down).
                let pct;
                const oldVal = parseFloat(h.old_cp);
                const newVal = parseFloat(h.new_cp);
                if (isNaN(oldVal) || oldVal === 0) {
                    pct = '<span class="text-muted">—</span>';
                } else {
                    const change = ((newVal - oldVal) / oldVal) * 100;
                    const color = change > 0 ? '#dc3545' : (change < 0 ? '#198754' : '#6c757d');
                    const sign = change > 0 ? '+' : '';
                    pct = `<span style="color:${color};font-weight:700;">${sign}${change.toFixed(2)}%</span>`;
                }
                const reason = h.reason ? escapeHtml(h.reason) : '<span class="text-muted">—</span>';
                const changedBy = h.changed_by ? escapeHtml(h.changed_by) : '<span class="text-muted">—</span>';

                let approval;
                if (h.approved) {
                    approval = `<span class="badge bg-success" title="Approved by ${escapeHtml(h.approved_by || '')} on ${escapeHtml(h.approved_at || '')}">
                                    <i class="fas fa-check me-1"></i>Approved</span>
                                <div class="small text-muted mt-1">${escapeHtml(h.approved_by || '')}</div>`;
                } else if (canApproveCp) {
                    approval = `<button type="button" class="btn btn-sm btn-success cp-approve-btn" data-id="${h.id}">
                                    <i class="fas fa-check me-1"></i>Approve</button>`;
                } else {
                    approval = '<span class="badge bg-secondary">Pending</span>';
                }

                return `<tr>
                            <td>${escapeHtml(h.created_at || '—')}</td>
                            <td class="text-nowrap">${oldNew}</td>
                            <td>${arrow}</td>
                            <td class="text-nowrap">${pct}</td>
                            <td>${reason}</td>
                            <td>${changedBy}</td>
                            <td>${approval}</td>
                        </tr>`;
            }

            async function approveCp(id, btnEl) {
                if (btnEl) {
                    btnEl.disabled = true;
                    btnEl.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
                }
                try {
                    const res = await fetch('/product-master/cp-approve', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ id: id })
                    });
                    const data = await res.json();
                    if (!res.ok || !data.success) {
                        showToast('danger', data.message || 'Failed to approve.');
                        if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="fas fa-check me-1"></i>Approve'; }
                        return;
                    }
                    showToast('success', data.message || 'Approved.');
                    loadCpHistory(document.getElementById('cpModalSku').value);
                } catch (err) {
                    showToast('danger', 'Error: ' + err.message);
                    if (btnEl) { btnEl.disabled = false; btnEl.innerHTML = '<i class="fas fa-check me-1"></i>Approve'; }
                }
            }

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            //archive functionality
            $('#viewArchivedBtn').on('click', function() {
                $.ajax({
                    url: '/product_master/archived',
                    method: 'GET',
                    beforeSend: function() {
                        $('#archivedProductsTable tbody').html(`
                            <tr><td colspan="5" class="text-center py-3">
                                <div class="spinner-border text-primary" role="status"></div>
                            </td></tr>
                        `);
                    },
                    success: function(res) {
                        const tableBody = $('#archivedProductsTable tbody');
                        tableBody.empty();

                        if (res.data.length === 0) {
                            tableBody.append(`
                                <tr><td colspan="5" class="text-center py-3 text-muted">
                                    No archived products found.
                                </td></tr>
                            `);
                            return;
                        }

                        res.data.sort((a, b) => new Date(b.deleted_at) - new Date(a.deleted_at));

                        res.data.forEach(product => {
                            tableBody.append(`
                                <tr>
                                    <td>${product.id}</td>
                                    <td>${product.sku}</td>
                                    <td>${escapeHtml(getStatusDisplayLabel((product.Values && product.Values.status) || '') || '-')}</td>
                                    <td>${product.deleted_by_name || '-'}</td> 
                                    <td>${product.deleted_at ? new Date(product.deleted_at).toLocaleString() : '-'}</td>
                                    <td>
                                        <button class="btn btn-sm btn-success restore-btn" data-id="${product.id}">
                                            <i class="fas fa-undo me-1"></i>Restore
                                        </button>
                                    </td>
                                </tr>
                            `);
                        });

                        // Attach restore button events
                        $('.restore-btn').off('click').on('click', function() {
                            const id = $(this).data('id');
                            $.ajax({
                                url: '/product_master/restore',
                                method: 'POST',
                                data: { ids: [id] },
                                success: function(res) {
                                    if (res.success) {
                                        showToast('success', res.message || 'Product restored successfully!');
                                        $('#viewArchivedBtn').trigger('click'); // reload modal list
                                        loadData(); // reload main table
                                    } else {
                                        showToast('danger', res.message || 'Failed to restore.');
                                    }
                                },
                                error: function() {
                                    showToast('danger', 'Restore failed.');
                                }
                            });
                        });
                    },
                    error: function() {
                        $('#archivedProductsTable tbody').html(`
                            <tr><td colspan="5" class="text-center text-danger py-3">
                                Failed to load archived products.
                            </td></tr>
                        `);
                    }
                });

                const modal = new bootstrap.Modal(document.getElementById('archivedProductsModal'));
                modal.show();
            });

            $('#pmOpenArchivedBtn').on('click', function() {
                $('#viewArchivedBtn').trigger('click');
            });

            // Live search for archived products
            $(document).on('keyup', '#archivedSearch', function() {
                const searchValue = normalizeForTextSearch($(this).val());

                $('#archivedProductsTable tbody tr').each(function() {
                    const sku = normalizeForTextSearch($(this).find('td:nth-child(2)').text());
                    $(this).toggle(sku.includes(searchValue));
                });
            });



            // Global applyFilters function that can be called from anywhere
            function applyFilters() {
                const parentValue = normalizeForTextSearch(document.getElementById('parentSearch')?.value || '');
                const skuValue = normalizeForTextSearch(document.getElementById('skuSearch')?.value || '');
                let filteredData = applyRowTypeFilter([...tableData], pmRowTypeFilter);

                if (parentValue) {
                    filteredData = filteredData.filter(item =>
                        normalizeForTextSearch(item.Parent || item.parent || '').includes(parentValue)
                    );
                }

                if (skuValue) {
                    filteredData = filteredData.filter(item =>
                        normalizeForTextSearch(item.SKU || item.sku || '').includes(skuValue)
                    );
                }

                let excludeParentRowsForColumnFilter = false;
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    if (filter.value === 'missing') {
                        excludeParentRowsForColumnFilter = true;
                    }
                    if (filter.value === '0' && filter.getAttribute('data-column') === 'Inventory') {
                        excludeParentRowsForColumnFilter = true;
                    }
                });

                if (excludeParentRowsForColumnFilter) {
                    filteredData = filteredData.filter(item => {
                        // Exclude parent rows (SKU contains 'PARENT')
                        return !(item.SKU && item.SKU.toUpperCase().includes('PARENT'));
                    });
                }

                // Apply missing data filters for each column
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    const filterValue = filter.value;
                    const columnName = filter.getAttribute('data-column');
                    if (!columnName || filterValue === 'all') return; // Skip if no column name or 'all' selected

                    if (columnName === 'Inventory' && filterValue === '0') {
                        filteredData = filteredData.filter(item => {
                            const v = item.shopify_inv;
                            if (v === null || v === undefined || v === '') return false;
                            return Number(v) === 0;
                        });
                        return;
                    }
                    
                    const fieldName = getFieldNameFromColumn(columnName);
                    
                    // Special handling for STATUS column with specific status values
                    if (columnName === 'STATUS' && filterValue !== 'missing') {
                        // Filter by specific status value
                        filteredData = filteredData.filter(item => {
                            let value = null;
                            
                            // First, try to get value directly from item object
                            if (item[fieldName] !== undefined && item[fieldName] !== null) {
                                value = item[fieldName];
                            } else {
                                // Get from Values JSON if available
                                let values = {};
                                if (item.Values) {
                                    if (Array.isArray(item.Values)) {
                                        values = item.Values;
                                    } else if (typeof item.Values === 'string') {
                                        try {
                                            values = JSON.parse(item.Values);
                                        } catch (e) {
                                            values = {};
                                        }
                                    } else {
                                        values = item.Values;
                                    }
                                }
                                
                                // Try to get from Values JSON
                                if (values[fieldName] !== undefined && values[fieldName] !== null) {
                                    value = values[fieldName];
                                }
                            }
                            
                            // Compare status value (case-insensitive)
                            return value && String(value).toLowerCase() === String(filterValue).toLowerCase();
                        });
                    } else if (filterValue === 'missing') {
                        if (columnName === 'DIL') {
                            filteredData = filteredData.filter(item => {
                                const invMissing = item.shopify_inv === null || item.shopify_inv === undefined || item.shopify_inv === "";
                                const ovlMissing = item.shopify_quantity === null || item.shopify_quantity === undefined || item.shopify_quantity === "";
                                const inv = Number(item.shopify_inv) || 0;
                                return invMissing || ovlMissing || inv === 0;
                            });
                        } else {
                        // Original missing data filter logic
                        filteredData = filteredData.filter(item => {
                            let value = null;
                            
                            // First, try to get value directly from item object
                            if (item[fieldName] !== undefined && item[fieldName] !== null) {
                                value = item[fieldName];
                            } else {
                                // Get from Values JSON if available
                                let values = {};
                                if (item.Values) {
                                    if (Array.isArray(item.Values)) {
                                        values = item.Values;
                                    } else if (typeof item.Values === 'string') {
                                        try {
                                            values = JSON.parse(item.Values);
                                        } catch (e) {
                                            values = {};
                                        }
                                    } else {
                                        values = item.Values;
                                    }
                                }
                                
                                // Try to get from Values JSON
                                if (values[fieldName] !== undefined && values[fieldName] !== null) {
                                    value = values[fieldName];
                                }
                            }

                            if (['frght', 'cbm', 'lp'].includes(fieldName)) {
                                const resolved = resolveItemDimFreight(item);
                                if (resolved) {
                                    if (fieldName === 'frght') value = resolved.frght;
                                    if (fieldName === 'cbm') value = resolved.cbm;
                                    if (fieldName === 'lp' && resolved.fromCombo) {
                                        const cpNum = parseFloat(item.cp);
                                        const storedLp = parseFloat(value);
                                        if (Number.isFinite(cpNum) && (!Number.isFinite(storedLp) || Math.abs(storedLp - cpNum) < 0.009)) {
                                            value = cpNum + resolved.frght;
                                        }
                                    }
                                }
                            }
                            
                            // Determine if numeric based on column
                            const numericColumns = ['LP', 'CP$', 'MSRP', 'FRGHT', 'SHIP', 'TEMU SHIP', 'MOQ', 'EBAY2 SHIP', 'Label QTY', 'WT ACT', 'WT DECL', 'Length', 'Width', 'Height', 'CBM', 'UPC', 'Inventory', 'OV L30'];
                            const isNumeric = numericColumns.includes(columnName);
                            
                            // Special handling for dimensions and weights - treat 0 as missing
                            if (isNumeric && ['l', 'w', 'h', 'wt_act', 'wt_decl', 'label_qty', 'moq'].includes(fieldName)) {
                                const num = parseFloat(value);
                                return isDataMissing(value, true) || (num === 0 || num === '0');
                            }
                            
                            return isDataMissing(value, isNumeric);
                        });
                        }
                    }
                });

                renderTable(filteredData);
            }

            function setupSearch() {

                // Use event delegation so listeners survive header re-rendering
                document.addEventListener('input', debounce(function (e) {
                    const id = e.target && e.target.id;
                    if (!id) return;
                    if (id === 'skuSearch' || id === 'parentSearch') {
                        applyFilters();
                    }
                }, 250));

                // Listen for missing data filter changes
                document.addEventListener('change', function (e) {
                    if (e.target && e.target.classList.contains('missing-data-filter')) {
                        const columnName = e.target.getAttribute('data-column');
                        if (columnName) {
                            // Update global filter values
                            if (e.target.value === 'all') {
                                delete currentFilterValues[columnName];
                            } else {
                                currentFilterValues[columnName] = e.target.value;
                            }
                        }
                        updateFilterStyling(e.target);
                        applyFilters();
                    }
                });

                // Parent / SKU badges: click to show only that row type; click again to clear
                const toggleRowTypeBadge = (badge) => {
                    const t = badge.getAttribute('data-row-type');
                    pmRowTypeFilter = (pmRowTypeFilter === t) ? null : t;
                    refreshRowTypeBadges();
                    applyFilters();
                };
                document.addEventListener('click', function (e) {
                    const badge = e.target.closest ? e.target.closest('.pm-rowtype-badge') : null;
                    if (badge) toggleRowTypeBadge(badge);
                });
                // Active / DC / Coming tabs
                document.querySelectorAll('#pmStatusTabs [data-pm-tab]').forEach(btn => {
                    btn.addEventListener('click', function () {
                        const t = this.getAttribute('data-pm-tab');
                        if (t === pmStatusTab) return;
                        pmStatusTab = t;
                        refreshStatusTabs();
                        applyFilters();
                    });
                });
                // All / Parents / SKU dropdown: the same filter the badges set
                const rowTypeSelect = document.getElementById('pmRowTypeSelect');
                if (rowTypeSelect) {
                    rowTypeSelect.addEventListener('change', function () {
                        pmRowTypeFilter = (this.value === 'parent' || this.value === 'sku') ? this.value : null;
                        refreshRowTypeBadges();
                        applyFilters();
                    });
                }
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Enter' && e.key !== ' ') return;
                    const badge = e.target.closest ? e.target.closest('.pm-rowtype-badge') : null;
                    if (!badge) return;
                    e.preventDefault();
                    toggleRowTypeBadge(badge);
                });

                // Header sort: click (or Enter/Space) on a column label
                document.addEventListener('click', function (e) {
                    const sortEl = e.target.closest ? e.target.closest('.pm-sort-label') : null;
                    if (sortEl) toggleHeaderSort(sortEl.getAttribute('data-sort-col'));
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Enter' && e.key !== ' ') return;
                    const sortEl = e.target.closest ? e.target.closest('.pm-sort-label') : null;
                    if (!sortEl) return;
                    e.preventDefault();
                    toggleHeaderSort(sortEl.getAttribute('data-sort-col'));
                });

                document.addEventListener('click', function (e) {
                    const wrap = e.target.closest('.pm-status-filter-wrap');
                    const item = e.target.closest('.pm-status-filter-item');
                    const trigger = e.target.closest('.pm-status-filter-trigger');

                    if (item && wrap) {
                        e.preventDefault();
                        e.stopPropagation();
                        const val = item.getAttribute('data-value');
                        const hidden = wrap.querySelector('.pm-status-filter-hidden');
                        if (!hidden) return;
                        hidden.value = val;
                        hidden.dispatchEvent(new Event('change', { bubbles: true }));
                        wrap.classList.remove('is-open');
                        const trg = wrap.querySelector('.pm-status-filter-trigger');
                        if (trg) trg.setAttribute('aria-expanded', 'false');
                        refreshPmStatusFilterUI();
                        return;
                    }

                    if (trigger && wrap) {
                        e.preventDefault();
                        e.stopPropagation();
                        const wasOpen = wrap.classList.contains('is-open');
                        document.querySelectorAll('.pm-status-filter-wrap.is-open').forEach(w => {
                            w.classList.remove('is-open');
                            const t = w.querySelector('.pm-status-filter-trigger');
                            if (t) t.setAttribute('aria-expanded', 'false');
                        });
                        if (!wasOpen) {
                            wrap.classList.add('is-open');
                            trigger.setAttribute('aria-expanded', 'true');
                            positionPmStatusFilterMenu(wrap);
                        }
                        return;
                    }

                    if (!wrap) {
                        document.querySelectorAll('.pm-status-filter-wrap.is-open').forEach(w => {
                            w.classList.remove('is-open');
                            const t = w.querySelector('.pm-status-filter-trigger');
                            if (t) t.setAttribute('aria-expanded', 'false');
                        });
                    }
                });

            }

            // Header column search is intentionally a no-op because we handle header inputs
            // via delegated listeners inside setupSearch() above. Keeping this function
            // prevents other code from breaking if it's called elsewhere.
            function setupHeaderColumnSearch() {
                // No-op: listeners are attached by setupSearch using delegation so they
                // survive dynamic header updates.
            }


            // Function to get columns to hide for current user
            function getUserHiddenColumns() {
                // Always hide these columns
                const alwaysHiddenColumns = ['MOQ', 'Url', 'WT ACT', 'WT DECL', 'Width', 'Height', 'Length', 'Label QTY', 'CBM', 'SHIP', 'TEMU SHIP', 'EBAY2 SHIP'];
                
                // Default columns to hide if user has no specific permissions
                const defaultHiddenColumns = [...alwaysHiddenColumns];

                if (currentUserEmail && emailColumnMap[currentUserEmail]) {
                    const userHiddenColumns = (emailColumnMap[currentUserEmail] || []).map(c => c === 'INV' ? 'Inventory' : c);
                    return [...new Set([...alwaysHiddenColumns, ...userHiddenColumns])];
                }

                return defaultHiddenColumns;
            }

            // Loads the SheetJS (XLSX) library on demand if the CDN <script> tag
            // failed to load (ad-blocker, offline, proxy, or stale service-worker
            // cache). Resolves once window.XLSX is available; rejects if every
            // source fails. This prevents the Export button from silently doing
            // nothing when the library is missing.
            let xlsxLoadPromise = null;
            function ensureXlsxLoaded() {
                if (typeof XLSX !== 'undefined') return Promise.resolve();
                if (xlsxLoadPromise) return xlsxLoadPromise;
                const sources = [
                    'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js',
                    'https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js',
                    'https://unpkg.com/xlsx@0.18.5/dist/xlsx.full.min.js'
                ];
                xlsxLoadPromise = new Promise((resolve, reject) => {
                    let i = 0;
                    const tryNext = () => {
                        if (typeof XLSX !== 'undefined') { resolve(); return; }
                        if (i >= sources.length) { reject(new Error('All XLSX sources failed to load')); return; }
                        const url = sources[i++];
                        const s = document.createElement('script');
                        s.src = url;
                        s.async = true;
                        s.onload = () => { (typeof XLSX !== 'undefined') ? resolve() : tryNext(); };
                        s.onerror = () => { s.remove(); tryNext(); };
                        document.head.appendChild(s);
                    };
                    tryNext();
                });
                return xlsxLoadPromise;
            }

            // Excel export: always include EVERY column (weight, dimensions, etc.)
            // even if they are hidden in the UI, so users don't have to fill them
            // in manually before re-importing.
            function handleExcelExport() {
                const downloadExcelBtn = document.getElementById('downloadExcel');
                if (!downloadExcelBtn) return;
                    const allColumns = [
                        "Parent", "SKU", "Inventory", "OV L30", "DIL", "STATUS", "Unit", "LP", "CP$",
                        "FRGHT", "SHIP", "TEMU SHIP", "MOQ", "EBAY2 SHIP", "Label QTY", "WT ACT", "WT DECL", "Length", "Width", "Height",
                        "CBM", "Image", "Url", "Verified", "DC", "Pcs/Box", "B", "H1", "Weight", "MSRP", "MAP", "UPC"
                    ];

                    // Export every column regardless of UI visibility so the file
                    // round-trips cleanly through the bulk-update import flow.
                    const visibleColumns = allColumns;

                    // Column definitions with their data keys
                    const columnDefs = {
                        "Parent": {
                            key: "Parent"
                        },
                        "SKU": {
                            key: "SKU"
                        },
                        "UPC": {
                            key: "upc"
                        },
                        "Inventory": {
                            key: "shopify_inv"
                        },
                        "OV L30": {
                            key: "shopify_quantity"
                        },
                        "STATUS": {
                            key: "status"
                        },
                        "Unit": {
                            key: "unit"
                        },
                        "LP": {
                            key: "lp"
                        },
                        "CP$": {
                            key: "cp"
                        },
                        "FRGHT": {
                            key: "frght"
                        },
                        "SHIP": {
                            key: "ship"
                        },
                        "TEMU SHIP": {
                            key: "temu_ship"
                        },
                        "MOQ": {
                            key: "moq"
                        },
                        "EBAY2 SHIP": {
                            key: "ebay2_ship"
                        },
                        "Label QTY": {
                            key: "label_qty"
                        },
                        "WT ACT": {
                            key: "wt_act"
                        },
                        "WT DECL": {
                            key: "wt_decl"
                        },
                        "Length": {
                            key: "l"
                        },
                        "Width": {
                            key: "w"
                        },
                        "Height": {
                            key: "h"
                        },
                        "CBM": {
                            key: "cbm"
                        },
                        "Image": {
                            key: "image_path"
                        },
                        "Url": {
                            key: "l2_url"
                        },
                        "Verified": {
                            key: "verified_data"
                        },
                        "DC": {
                            key: "dc"
                        },
                        "Pcs/Box": {
                            key: "pcs_per_box"
                        },
                        "B": {
                            key: "b"
                        },
                        "H1": {
                            key: "h1"
                        },
                        "Weight": {
                            key: "weight"
                        },
                        "MSRP": {
                            key: "msrp"
                        },
                        "MAP": {
                            key: "map"
                        }
                    };

                    // Guard: nothing to export until the table data has loaded.
                    if (!Array.isArray(tableData) || tableData.length === 0) {
                        showToast('warning', 'No product data to export yet. Please wait for the table to finish loading, then try again.');
                        return;
                    }

                    // Show loader or indicate download is in progress
                    downloadExcelBtn.innerHTML =
                        '<i class="fas fa-spinner fa-spin"></i> Generating...';
                    downloadExcelBtn.disabled = true;

                    // Make sure the SheetJS (XLSX) library is available before we try
                    // to build the workbook. If the CDN script was blocked/failed, this
                    // loads it on demand (with fallback CDNs) so export keeps working.
                    ensureXlsxLoaded().then(() => {
                    // Use setTimeout to avoid UI freeze for large datasets
                    setTimeout(() => {
                        try {
                            // Create worksheet data array
                            const wsData = [];

                            // Add header row
                            wsData.push(visibleColumns);

                            // Pre-compute per-parent totals (Inventory + OV L30) from child rows
                            const exportParentTotals = {};
                            tableData.forEach(item => {
                                if (item.Parent && !String(item.SKU || '').toUpperCase().includes('PARENT')) {
                                    if (!exportParentTotals[item.Parent]) {
                                        exportParentTotals[item.Parent] = { inv: 0, ovl30: 0 };
                                    }
                                    exportParentTotals[item.Parent].inv   += Number(item.shopify_inv)      || 0;
                                    exportParentTotals[item.Parent].ovl30 += Number(item.shopify_quantity) || 0;
                                }
                            });

                            // Add data rows - include all data including parent rows with computed totals
                            tableData.forEach(item => {
                                const isParentRow = item.SKU && String(item.SKU).toUpperCase().includes('PARENT');
                                const parentTotals = isParentRow
                                    ? (exportParentTotals[item.Parent] || { inv: 0, ovl30: 0 })
                                    : null;

                                const row = [];
                                visibleColumns.forEach(col => {
                                    if (col === 'DIL') {
                                        let dilVal = '';
                                        if (isParentRow) {
                                            const inv = parentTotals.inv;
                                            const ovl = parentTotals.ovl30;
                                            if (inv !== 0) dilVal = `${Math.round((ovl / inv) * 100)}%`;
                                        } else {
                                            const invMissing = item.shopify_inv === null || item.shopify_inv === undefined || item.shopify_inv === '';
                                            const ovlMissing = item.shopify_quantity === null || item.shopify_quantity === undefined || item.shopify_quantity === '';
                                            if (!invMissing && !ovlMissing) {
                                                const inv = Number(item.shopify_inv) || 0;
                                                const ovl = Number(item.shopify_quantity) || 0;
                                                if (inv !== 0) dilVal = `${Math.round((ovl / inv) * 100)}%`;
                                            }
                                        }
                                        row.push(dilVal);
                                        return;
                                    }
                                    // For parent rows use computed totals for Inventory / OV L30
                                    if (isParentRow && col === 'Inventory') {
                                        row.push(parentTotals.inv);
                                        return;
                                    }
                                    if (isParentRow && col === 'OV L30') {
                                        row.push(parentTotals.ovl30);
                                        return;
                                    }
                                    const colDef = columnDefs[col];
                                    if (colDef) {
                                        const key = colDef.key;
                                        let value = '';
                                        
                                        // Check both direct property and Values JSON - direct property takes precedence
                                        if (key === "image_path") {
                                            value = item.image_path || (item.Values && item.Values.image_path) || '';
                                        } else if (key === "verified_data") {
                                            const verified = item.verified_data !== undefined ? item.verified_data : (item.Values && item.Values.verified_data);
                                            value = verified === 1 || verified === true ? 'Yes' : 'No';
                                        } else {
                                            // Check Values JSON only for Values column data
                                            if (item.Values && item.Values[key] !== undefined && item.Values[key] !== null && item.Values[key] !== '') {
                                                value = item.Values[key];
                                            } else if (item[key] !== undefined && item[key] !== null && item[key] !== '') {
                                                value = item[key];
                                            } else {
                                                value = '';
                                            }
                                        }

                                        // Format special columns (numeric fields)
                                        if (["lp", "cp", "frght"].includes(key)) {
                                            value = parseFloat(value) || 0;
                                        } else if (["wt_act", "wt_decl", "l", "w", "h"].includes(key)) {
                                            value = parseFloat(value) || 0;
                                        } else if (key === "cbm") {
                                            value = parseFloat(value) || 0;
                                        }

                                        row.push(value);
                                    } else {
                                        row.push('');
                                    }
                                });
                                wsData.push(row);
                            });

                            // Create workbook and worksheet
                            const wb = XLSX.utils.book_new();
                            const ws = XLSX.utils.aoa_to_sheet(wsData);

                            // Set column widths
                            const wscols = visibleColumns.map(col => {
                                // Adjust width based on column type
                                if (["SKU", "Parent"].includes(col)) {
                                    return {
                                        wch: 20
                                    }; // Wider for text columns
                                } else if (["STATUS", "Unit"].includes(col)) {
                                    return {
                                        wch: 12
                                    };
                                } else if (["Image", "Url"].includes(col)) {
                                    return {
                                        wch: 50
                                    }; // Wider for URL columns
                                } else {
                                    return {
                                        wch: 10
                                    }; // Default width for numeric columns
                                }
                            });
                            ws['!cols'] = wscols;

                            // Style the header row and parent rows
                            const headerRange = XLSX.utils.decode_range(ws['!ref']);
                            for (let R = headerRange.s.r; R <= headerRange.e.r; ++R) {
                                // wsData[0] = headers, wsData[R] = data row for row index R
                                const isHeader = R === 0;
                                const rowData = wsData[R];
                                const skuColIdx = visibleColumns.indexOf('SKU');
                                const rowSku = skuColIdx >= 0 && rowData ? String(rowData[skuColIdx] || '') : '';
                                const isParent = !isHeader && rowSku.toUpperCase().includes('PARENT');

                                for (let C = headerRange.s.c; C <= headerRange.e.c; ++C) {
                                    const cell = XLSX.utils.encode_cell({ r: R, c: C });
                                    if (!ws[cell]) continue;

                                    if (isHeader) {
                                        ws[cell].s = {
                                            fill: { fgColor: { rgb: "2C6ED5" } },
                                            font: { bold: true, color: { rgb: "FFFFFF" } },
                                            alignment: { horizontal: "center" }
                                        };
                                    } else if (isParent) {
                                        ws[cell].s = {
                                            fill: { fgColor: { rgb: "C7D9F8" } },
                                            font: { bold: true, color: { rgb: "0D3B8E" } }
                                        };
                                    }
                                }
                            }

                            // Add the worksheet to the workbook
                            XLSX.utils.book_append_sheet(wb, ws, "Product Master");

                            // Generate Excel file and trigger download
                            XLSX.writeFile(wb, "product_master_export.xlsx");

                            // Show success toast
                            showToast('success', 'Excel file downloaded successfully!');
                        } catch (error) {
                            console.error("Excel export error:", error);
                            showToast('danger', 'Failed to export Excel file. See the browser console for details.');
                        } finally {
                            // Reset button state
                            downloadExcelBtn.innerHTML =
                                '<i class="fas fa-file-excel me-1"></i> Export';
                            downloadExcelBtn.disabled = false;
                        }
                    }, 100); // Small timeout to allow UI to update
                    }).catch((loadErr) => {
                        // XLSX library could not be loaded from any source.
                        console.error('Excel export: XLSX library failed to load.', loadErr);
                        showToast('danger', 'Excel library could not be loaded. Please check your internet connection or ad-blocker, then reload the page.');
                        downloadExcelBtn.innerHTML =
                            '<i class="fas fa-file-excel me-1"></i> Export';
                        downloadExcelBtn.disabled = false;
                    });
            }

            // Setup import functionality (Missing Data Only)
            function setupImport() {
                const importFile = document.getElementById('importFile');
                const importBtn = document.getElementById('importBtn');
                const importModal = document.getElementById('importExcelModal');
                const fileError = document.getElementById('fileError');
                const importProgress = document.getElementById('importProgress');
                const importResult = document.getElementById('importResult');

                // Enable/disable import button based on file selection
                importFile.addEventListener('change', function() {
                    if (this.files && this.files.length > 0) {
                        const file = this.files[0];
                        const fileName = file.name.toLowerCase();
                        const validExtensions = ['.xlsx', '.xls', '.csv'];
                        const isValid = validExtensions.some(ext => fileName.endsWith(ext));

                        if (isValid) {
                            importBtn.disabled = false;
                            fileError.style.display = 'none';
                        } else {
                            importBtn.disabled = true;
                            fileError.textContent = 'Please select a valid Excel file (.xlsx, .xls, or .csv)';
                            fileError.style.display = 'block';
                        }
                    } else {
                        importBtn.disabled = true;
                    }
                });

                // Handle import
                importBtn.addEventListener('click', async function() {
                    const file = importFile.files[0];
                    if (!file) {
                        showToast('danger', 'Please select a file to import');
                        return;
                    }

                    // Disable button and show progress
                    importBtn.disabled = true;
                    importProgress.style.display = 'block';
                    importResult.style.display = 'none';
                    fileError.style.display = 'none';

                    const formData = new FormData();
                    formData.append('excel_file', file);
                    formData.append('_token', csrfToken);

                    try {
                        const response = await fetch('/product-master/import', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken
                            },
                            body: formData
                        });

                        const result = await response.json();

                        // Update progress bar
                        const progressBar = importProgress.querySelector('.progress-bar');
                        progressBar.style.width = '100%';

                        if (response.ok && result.success) {
                            importResult.className = 'alert alert-success';
                            importResult.innerHTML = `
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <i class="fas fa-check-circle me-2"></i>
                                        <strong>Import Successful!</strong><br>
                                        ${result.message || `Successfully imported ${result.imported || 0} records.`}
                                        ${result.errors && result.errors.length > 0 ? `<br><small>Errors: ${result.errors.length}</small>` : ''}
                                    </div>
                                    <button type="button" class="btn btn-sm btn-success ms-3" id="importOkBtn" style="white-space: nowrap;">
                                        <i class="fas fa-check me-1"></i> OK
                                    </button>
                                </div>
                            `;
                            importResult.style.display = 'block';

                            // Reload data after successful import
                            setTimeout(() => {
                                loadData();
                            }, 500);

                            // Handle OK button click
                            const okBtn = document.getElementById('importOkBtn');
                            if (okBtn) {
                                okBtn.addEventListener('click', function() {
                                    const modal = bootstrap.Modal.getInstance(importModal);
                                    if (modal) modal.hide();
                                    // Reset form
                                    importFile.value = '';
                                    importBtn.disabled = true;
                                    importProgress.style.display = 'none';
                                    importResult.style.display = 'none';
                                    progressBar.style.width = '0%';
                                });
                            }
                        } else {
                            importResult.className = 'alert alert-danger';
                            importResult.innerHTML = `
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>Import Failed!</strong><br>
                                ${result.message || 'An error occurred during import.'}
                            `;
                            importResult.style.display = 'block';
                            importBtn.disabled = false;
                        }
                    } catch (error) {
                        console.error('Import error:', error);
                        importResult.className = 'alert alert-danger';
                        importResult.innerHTML = `
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Import Failed!</strong><br>
                            ${error.message || 'An error occurred during import.'}
                        `;
                        importResult.style.display = 'block';
                        importBtn.disabled = false;
                    } finally {
                        // Reset progress bar after a delay
                        setTimeout(() => {
                            const progressBar = importProgress.querySelector('.progress-bar');
                            progressBar.style.width = '0%';
                        }, 2000);
                    }
                });

                // Reset form when modal is closed
                importModal.addEventListener('hidden.bs.modal', function() {
                    importFile.value = '';
                    importBtn.disabled = true;
                    importProgress.style.display = 'none';
                    importResult.style.display = 'none';
                    fileError.style.display = 'none';
                    const progressBar = importProgress.querySelector('.progress-bar');
                    if (progressBar) progressBar.style.width = '0%';
                });
            }

            function setProductModalMode(mode, product = null) {
                const titleEl = document.getElementById('addProductModalLabel');
                const saveBtn = document.getElementById('saveProductBtn');
                if (!saveBtn) return;

                saveBtn.setAttribute('data-mode', mode === 'edit' ? 'edit' : 'create');

                if (mode === 'edit' && product) {
                    if (titleEl) {
                        titleEl.innerHTML = '<i class="fas fa-edit me-2"></i>EDIT PRODUCT LISTING';
                    }
                    saveBtn.innerHTML = '<i class="fas fa-save me-2"></i> Update Product';
                    saveBtn.setAttribute('data-original-id', product.id != null ? String(product.id) : '');
                    saveBtn.setAttribute('data-original-sku', product.SKU || product.sku || '');
                    saveBtn.setAttribute('data-original-parent', product.Parent ?? product.parent ?? '');
                } else {
                    if (titleEl) {
                        titleEl.innerHTML = '<i class="fas fa-plus-circle me-2"></i>ADD NEW PRODUCT LISTING';
                    }
                    saveBtn.innerHTML = '<i class="fas fa-save me-2"></i>Save Product';
                    saveBtn.removeAttribute('data-original-id');
                    saveBtn.removeAttribute('data-original-sku');
                    saveBtn.removeAttribute('data-original-parent');
                }
            }

            async function saveProductFromModal() {
                const modal = document.getElementById('addProductModal');
                const saveBtn = document.getElementById('saveProductBtn');
                if (!saveBtn) return;

                const isEdit = saveBtn.getAttribute('data-mode') === 'edit';
                if (!validateProductForm(isEdit)) return;

                const formData = getFormData();
                const originalId = saveBtn.getAttribute('data-original-id') || '';
                const originalSku = saveBtn.getAttribute('data-original-sku') || '';
                const originalParent = saveBtn.getAttribute('data-original-parent') || '';

                if (isEdit) {
                    formData.append('operation', 'update');
                    formData.append('original_id', originalId);
                    formData.append('original_sku', originalSku);
                    formData.append('original_parent', originalParent);
                } else {
                    formData.append('operation', 'create');
                }

                const originalBtnHtml = saveBtn.innerHTML;
                saveBtn.disabled = true;
                saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Saving…';

                try {
                    const response = await fetch('/product_master/store', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: formData
                    });
                    const data = await response.json().catch(() => ({}));

                    if (!response.ok) {
                        if (response.status === 409 ||
                            (data.message && data.message.includes('already exists')) ||
                            (data.message && data.message.includes('Duplicate entry'))) {
                            showToast('warning', data.message || (isEdit
                                ? 'Another product with this SKU already exists!'
                                : 'This SKU already exists in the database!'));
                            const skuField = document.getElementById('sku');
                            if (skuField) {
                                skuField.classList.add('is-invalid');
                                let feedback = skuField.nextElementSibling;
                                if (!feedback || !feedback.classList.contains('invalid-feedback')) {
                                    feedback = document.createElement('div');
                                    feedback.className = 'invalid-feedback';
                                    skuField.parentNode.appendChild(feedback);
                                }
                                feedback.textContent = 'This SKU already exists. Please use a different SKU.';
                            }
                            return;
                        }
                        throw new Error(data.message || `Server returned status ${response.status}`);
                    }

                    if (isEdit) {
                        showToast('success', `Product ${formData.get('sku')} updated successfully!`);
                        // Snapshot before the table merge. productMap is updated in place,
                        // and the bulk apply must compare the form against the pre-save values.
                        const skuForBulk = formData.get('sku');
                        const liveBeforeSave = productMap.get(skuForBulk);
                        const originalSnapshot = liveBeforeSave
                            ? { ...liveBeforeSave, SKU: liveBeforeSave.SKU || skuForBulk }
                            : null;

                        // Update existing row only (by id) — never insert a second row.
                        patchTableDataAfterStore(data, {
                            previousId: originalId,
                            previousSku: originalSku,
                            updateOnly: true
                        });

                        const selectedSkus = Object.keys(selectedItems || {});
                        if (originalSnapshot && selectedSkus.length > 0) {
                            try {
                                await bulkApplyChangedFieldsToSelected(originalSnapshot, selectedSkus);
                            } catch (bulkErr) {
                                console.error('Bulk apply error:', bulkErr);
                            }
                        }
                    } else {
                        showToast('success', 'Product successfully added to database!');
                        patchTableDataAfterStore(data);
                    }

                    const modalInstance = bootstrap.Modal.getInstance(modal);
                    if (modalInstance) modalInstance.hide();
                    resetProductForm();
                } catch (error) {
                    showAlert('danger', error.message || 'Failed to save product');
                } finally {
                    saveBtn.disabled = false;
                    saveBtn.innerHTML = originalBtnHtml;
                }
            }

            // Initialize the add product modal
            function setupAddProductModal() {
                const modal = document.getElementById('addProductModal');
                const saveBtn = document.getElementById('saveProductBtn');
                const refreshParentsBtn = document.getElementById('refreshParents');

                // Setup event listeners for calculations
                document.getElementById('w')?.addEventListener('input', calculateCBM);
                document.getElementById('l')?.addEventListener('input', calculateCBM);
                document.getElementById('h')?.addEventListener('input', calculateCBM);
                document.getElementById('cp')?.addEventListener('input', calculateLP);
                
                // Add SKU availability check on input
                document.getElementById('sku')?.addEventListener('input', function() {
                    const skuField = this;
                    const sku = skuField.value.trim();
                    const btn = document.getElementById('saveProductBtn');
                    const originalSku = btn ? (btn.getAttribute('data-original-sku') || null) : null;
                    
                    // Only validate if SKU has actual content and isn't a PARENT
                    if (sku && !sku.toUpperCase().includes('PARENT')) {
                        if (!checkSkuAvailability(sku, originalSku)) {
                            showFieldError(skuField, 'This SKU already exists' + describeExistingSku(sku) + '. Please use a different SKU.');
                        } else {
                            clearFieldError(skuField);
                        }
                    }
                });

                if (refreshParentsBtn) refreshParentsBtn.addEventListener('click', updateParentOptions);

                // Add button opens create mode
                document.querySelectorAll('[data-bs-target="#addProductModal"]').forEach(btn => {
                    btn.addEventListener('click', function() {
                        setProductModalMode('create');
                    });
                });

                if (saveBtn) {
                    saveBtn.addEventListener('click', saveProductFromModal);
                }

                modal.addEventListener('hidden.bs.modal', resetProductForm);
            }

            // Image preview on file select
            const productImage = document.getElementById('productImage');
            if (productImage) {
                productImage.addEventListener('change', function(e) {
                const preview = document.getElementById('imagePreview');
                preview.innerHTML = '';
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(ev) {
                        preview.innerHTML =
                            `<img src="${ev.target.result}" alt="Preview" style="max-width:120px;max-height:120px;border-radius:8px;">`;
                    };
                    reader.readAsDataURL(this.files[0]);
                }
                });
            }

            // Calculate CBM based on dimensions
            function calculateCBM() {
                const w = parseFloat(document.getElementById('w')?.value) || 0;
                const l = parseFloat(document.getElementById('l')?.value) || 0;
                const h = parseFloat(document.getElementById('h')?.value) || 0;

                // Convert to cm then to m³ per user formula: ((L*2.54)*(W*2.54)*(H*2.54))/1000000
                let cbm = 0;
                if (w > 0 && l > 0 && h > 0) {
                    cbm = ((l * 2.54) * (w * 2.54) * (h * 2.54)) / 1000000;
                }
                // CBM and FRGHT removed from form; recalc LP from CP + (CBM*200)
                calculateLP();
            }

            // Calculate LP based on CP and FRGHT (FRGHT = CBM * 200; CBM from dimensions)
            function calculateLP() {
                const lpEl = document.getElementById('lp');
                if (!lpEl) return;
                const cp = parseFloat(document.getElementById('cp')?.value) || 0;
                const w = parseFloat(document.getElementById('w')?.value) || 0;
                const l = parseFloat(document.getElementById('l')?.value) || 0;
                const h = parseFloat(document.getElementById('h')?.value) || 0;
                // Modal has no L/W/H — do not rewrite LP to CP-only (that also looks like freight vanished).
                if (!(w > 0 && l > 0 && h > 0)) {
                    return;
                }
                const cbm = ((l * 2.54) * (w * 2.54) * (h * 2.54)) / 1000000;
                lpEl.value = (cp + (cbm * 200)).toFixed(2);
            }
            
            // Function to check if SKU already exists in our data
            // Tells the user which tab / parent the existing SKU lives under, e.g. " (DC tab, parent: X)"
            function describeExistingSku(sku) {
                const found = tableData.find(product => product.SKU === sku);
                if (!found) return '';
                const tabLabels = { active: 'Active', dc: 'DC', upcoming: 'Coming' };
                const bits = [tabLabels[pmItemStatusKey(found)] + ' tab'];
                if (found.Parent) bits.push('parent: ' + found.Parent);
                return ' (' + bits.join(', ') + ')';
            }

            function checkSkuAvailability(sku, originalSku = null) {
                // If we're editing and the SKU hasn't changed, it's available
                if (originalSku && sku === originalSku) {
                    return true;
                }
                
                // Check if SKU exists in current table data
                const exists = tableData.some(product => product.SKU === sku);
                return !exists;
            }

            // Validate the product form
            function validateProductForm(isUpdate = false) {
                const sku = document.getElementById('sku').value;
                // Get original SKU if in edit mode
                const originalSku = isUpdate ? document.getElementById('saveProductBtn').getAttribute('data-original-sku') : null;
                
                // If SKU contains 'PARENT', skip required validation
                if (sku && sku.toUpperCase().includes('PARENT')) {
                    // Clear any previous errors
                    document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
                    document.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
                    document.getElementById('form-errors').innerHTML = '';
                    return true;
                }

                let isValid = true;
                // Only required fields: sku and unit
                const requiredFields = ['sku', 'unit'];
                const numericFields = ['labelQty', 'cp', 'wtAct', 'wtDecl', 'w', 'l', 'h'];
                const skuField = document.getElementById('sku');
                
                // Check if SKU already exists (front-end validation)
                if (sku && !checkSkuAvailability(sku, originalSku)) {
                    showFieldError(skuField, 'This SKU already exists' + describeExistingSku(sku) + '. Please use a different SKU.');
                    isValid = false;
                    
                    // Show toast with more detailed message
                    showToast('warning', `Product with SKU "${sku}" already exists. Please use a different SKU.`);
                }

                requiredFields.forEach(id => {
                    const field = document.getElementById(id);
                    if (!field) return; // Skip if field doesn't exist
                    
                    const fieldValue = field.value ? field.value.trim() : '';
                    
                    // Check if field is empty
                    if (!fieldValue) {
                        let errorMessage = 'This field is required';
                        if (id === 'unit') {
                            errorMessage = 'Please select a unit';
                        }
                        showFieldError(field, errorMessage);
                        isValid = false;
                    } else {
                        clearFieldError(field);
                    }
                });

                // Validate numeric fields only if they have values (optional validation)
                numericFields.forEach(id => {
                    const field = document.getElementById(id);
                    if (!field) return;
                    
                    const fieldValue = field.value ? field.value.trim() : '';
                    
                    // Only validate if field has a value
                    if (fieldValue) {
                        const numValue = parseFloat(fieldValue);
                        if (isNaN(numValue) || numValue < 0) {
                            showFieldError(field, 'Must be a valid positive number');
                            isValid = false;
                        } else {
                            clearFieldError(field);
                        }
                    }
                });

                return isValid;
            }

            // Modify getFormData to use FormData for file upload
            function getFormData() {
                const formElement = document.getElementById('addProductForm');
                const formData = new FormData(formElement);

                // Add all fields as before
                formData.append('parent', document.getElementById('parent').value || '');
                formData.append('sku', document.getElementById('sku').value);

                // Only send fields that exist on the form and have a value.
                // L/W/H (and therefore FRGHT/CBM) are not on this modal — sending
                // null would replace the whole Values JSON and wipe freight.
                const values = {};
                const fieldMap = {
                    lp: 'lp',
                    cp: 'cp',
                    lps: 'lps',
                    ship: 'ship',
                    temu_ship: 'temu_ship',
                    moq: 'moq',
                    ebay2_ship: 'ebay2_ship',
                    label_qty: 'labelQty',
                    wt_act: 'wtAct',
                    wt_decl: 'wtDecl',
                    l: 'l',
                    w: 'w',
                    h: 'h',
                    dc: 'dc',
                    l2_url: 'l2Url',
                    pcs_per_box: 'pcbox',
                    b: 'b',
                    h1: 'h1',
                    weight: 'weight',
                    msrp: 'msrp',
                    map: 'map',
                    status: 'status',
                    unit: 'unit',
                    upc: 'upc',
                };
                Object.entries(fieldMap).forEach(([key, id]) => {
                    const el = document.getElementById(id);
                    if (!el) return;
                    const val = String(el.value ?? '').trim();
                    if (val === '') return;
                    values[key] = val;
                });

                const l = parseFloat(values.l);
                const w = parseFloat(values.w);
                const h = parseFloat(values.h);
                if (l > 0 && w > 0 && h > 0) {
                    const cbm = ((l * 2.54) * (w * 2.54) * (h * 2.54)) / 1000000;
                    values.cbm = cbm.toFixed(4);
                    values.frght = (cbm * 200).toFixed(2);
                } else {
                    delete values.cbm;
                    delete values.frght;
                    delete values.lp;
                }

                formData.append('Values', JSON.stringify(values));
                // The image file is already included by <input name="image">

                return formData;
            }


            // Update parent options in datalist
            function updateParentOptions() {
                const parentOptions = document.getElementById('parentOptions');
                parentOptions.innerHTML = '';

                const parentSKUs = new Set();
                tableData.forEach(item => {
                    // Only add Parent values that do NOT contain 'PARENT'
                    if (item.Parent && !item.Parent.toUpperCase().includes('PARENT')) {
                        parentSKUs.add(item.Parent);
                    }
                });

                parentSKUs.forEach(sku => {
                    const option = document.createElement('option');
                    option.value = sku;
                    parentOptions.appendChild(option);
                });
            }

            // Setup edit buttons
            function setupEditButtons() {
                document.querySelectorAll('.edit-btn').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const sku = this.getAttribute('data-sku');
                        const product = productMap.get(sku); // O(1) lookup instead of O(n) find
                        if (product) {
                            editProduct(product);
                        }
                    });
                });
            }

            function setupDuplicateButtons() {
                document.querySelectorAll('.duplicate-btn').forEach(btn => {
                    btn.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        const sku = this.getAttribute('data-sku');
                        const product = productMap.get(sku);
                        if (!product) {
                            showToast('warning', 'Product not found.');
                            return;
                        }
                        if (String(product.SKU || '').toUpperCase().includes('PARENT')) {
                            return;
                        }
                        const dupSku = document.getElementById('duplicateNewSku');
                        const dupFb = document.getElementById('duplicateNewSkuFeedback');
                        if (dupSku) {
                            dupSku.classList.remove('is-invalid');
                            dupSku.value = '';
                        }
                        if (dupFb) dupFb.textContent = 'SKU is required.';
                        document.getElementById('duplicateSourceSku').value = product.SKU || '';
                        document.getElementById('duplicateSourceParent').value = product.Parent ?? '';
                        document.getElementById('duplicateSourceSkuDisplay').textContent = product.SKU || '—';
                        document.getElementById('duplicateNewParent').value = product.Parent ?? '';
                        const m = document.getElementById('duplicateProductModal');
                        bootstrap.Modal.getOrCreateInstance(m).show();
                        setTimeout(() => {
                            if (dupSku) dupSku.focus();
                        }, 350);
                    });
                });
            }

            function setupDuplicateProductModal() {
                const btn = document.getElementById('confirmDuplicateBtn');
                if (!btn || btn.dataset.duplicateBound === '1') return;
                btn.dataset.duplicateBound = '1';
                btn.addEventListener('click', async function() {
                    const newSkuEl = document.getElementById('duplicateNewSku');
                    const newSku = newSkuEl ? newSkuEl.value.trim() : '';
                    const newParent = document.getElementById('duplicateNewParent') ?
                        document.getElementById('duplicateNewParent').value.trim() : '';
                    const sourceSku = document.getElementById('duplicateSourceSku').value;
                    const sourceParent = document.getElementById('duplicateSourceParent').value;
                    const dupFb = document.getElementById('duplicateNewSkuFeedback');
                    if (!newSku) {
                        if (newSkuEl) newSkuEl.classList.add('is-invalid');
                        if (dupFb) dupFb.textContent = 'Enter a new SKU.';
                        return;
                    }
                    if (newSkuEl) newSkuEl.classList.remove('is-invalid');

                    try {
                        const response = await fetch('/product_master/duplicate', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({
                                source_sku: sourceSku,
                                source_parent: sourceParent || null,
                                new_sku: newSku,
                                new_parent: newParent || null
                            })
                        });
                        const data = await response.json();

                        if (!response.ok) {
                            showToast('warning', data.message || 'Could not create duplicate.');
                            if (response.status === 409 && newSkuEl) {
                                newSkuEl.classList.add('is-invalid');
                                if (dupFb) {
                                    dupFb.textContent = data.message && data.message.includes('SKU') ?
                                        data.message : 'This SKU already exists. Choose another.';
                                }
                            }
                            return;
                        }

                        showToast('success', data.message || 'Product duplicated successfully.');
                        const modalEl = document.getElementById('duplicateProductModal');
                        const inst = bootstrap.Modal.getInstance(modalEl);
                        if (inst) inst.hide();

                        patchTableDataAfterStore(data);
                    } catch (err) {
                        showToast('danger', err.message || 'Duplicate failed');
                    }
                });
            }

            // Apply the fields changed in the edit modal to all selected rows.
            // Only shared, non-identity fields are applied; SKU/Parent/UPC/URL/image are never bulk-copied.
            async function bulkApplyChangedFieldsToSelected(originalProduct, selectedSkus) {
                const fieldDefs = [
                    { key: 'lp', el: 'lp' }, { key: 'cp', el: 'cp' }, { key: 'ship', el: 'ship' },
                    { key: 'temu_ship', el: 'temu_ship' }, { key: 'moq', el: 'moq' }, { key: 'ebay2_ship', el: 'ebay2_ship' },
                    { key: 'label_qty', el: 'labelQty' }, { key: 'wt_act', el: 'wtAct' }, { key: 'wt_decl', el: 'wtDecl' },
                    { key: 'l', el: 'l' }, { key: 'w', el: 'w' }, { key: 'h', el: 'h' },
                    { key: 'dc', el: 'dc' }, { key: 'pcs_per_box', el: 'pcbox' }, { key: 'b', el: 'b' }, { key: 'h1', el: 'h1' },
                    { key: 'weight', el: 'weight' }, { key: 'msrp', el: 'msrp' }, { key: 'map', el: 'map' },
                    { key: 'status', el: 'status' }, { key: 'unit', el: 'unit' }, { key: 'lps', el: 'lps' }
                ];

                // Only fields that were actually changed and are non-empty
                const changed = [];
                fieldDefs.forEach(def => {
                    const elx = document.getElementById(def.el);
                    if (!elx) return;
                    const newVal = (elx.value || '').trim();
                    if (newVal === '') return;
                    const origVal = originalProduct[def.key];
                    const origStr = origVal == null ? '' : String(origVal).trim();
                    if (newVal !== origStr) changed.push({ field: def.key, value: newVal });
                });
                if (changed.length === 0) return;

                const targets = selectedSkus.filter(s =>
                    s !== originalProduct.SKU && !String(s).toUpperCase().includes('PARENT'));
                if (targets.length === 0) return;

                let applied = 0;
                for (const tSku of targets) {
                    for (const ch of changed) {
                        try {
                            await makeRequest('/product_master/update-field', 'POST', { sku: tSku, field: ch.field, value: ch.value });
                        } catch (e) {
                            console.error('Bulk update-field failed', tSku, ch.field, e);
                        }
                    }
                    // Update local caches so the grid reflects the change immediately
                    const prod = productMap.get(tSku);
                    if (prod) {
                        if (!prod.Values || typeof prod.Values === 'string') {
                            try { prod.Values = prod.Values ? JSON.parse(prod.Values) : {}; } catch (e) { prod.Values = {}; }
                        }
                        changed.forEach(ch => { prod[ch.field] = ch.value; prod.Values[ch.field] = ch.value; });
                    }
                    const idx = tableData.findIndex(p => (p.SKU || p.sku) === tSku);
                    if (idx !== -1) {
                        changed.forEach(ch => { tableData[idx][ch.field] = ch.value; });
                    }
                    applied++;
                }

                if (applied > 0) {
                    applyFilters();
                    setTimeout(() => {
                        setupEditButtons();
                        setupDuplicateButtons();
                        setupDeleteButtons();
                    }, 100);
                    showToast('success', `Applied changes to ${applied} selected row(s).`);
                }
            }

            // Edit product
            function editProduct(product) {
                const modalEl = document.getElementById('addProductModal');
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

                setProductModalMode('edit', product);

                // Normalize status value to match select options exactly
                let normalizedStatus = '';
                switch ((product.status || '').toLowerCase()) {
                    case 'active':
                        normalizedStatus = 'active';
                        break;
                    case 'inactive':
                        normalizedStatus = 'inactive';
                        break;
                    case 'dc':
                        normalizedStatus = 'DC';
                        break;
                    case 'upcoming':
                        normalizedStatus = 'upcoming';
                        break;
                    case '2bdc':
                        normalizedStatus = '2BDC';
                        break;
                    default:
                        normalizedStatus = product.status || '';
                        break;
                }

                // Populate form fields (including disabled)
                const fields = {
                    sku: product.SKU || '',
                    parent: product.Parent || '',
                    labelQty: product.label_qty || '1',
                    lp: product.lp || '',
                    cp: product.cp || '',
                    ship: product.ship || '',
                    temu_ship: product.temu_ship || '',
                    moq: product.moq || '',
                    ebay2_ship: product.ebay2_ship || '',
                    wtAct: product.wt_act || '',
                    wtDecl: product.wt_decl || '',
                    w: product.w || '',
                    l: product.l || '',
                    h: product.h || '',
                    l2Url: product.l2_url || '',
                    pcbox: product.pcs_per_box || '',
                    b: product.b || '',
                    h1: product.h1 || '',
                    upc: product.upc || '',
                    unit: product.unit || '',
                    status: normalizedStatus,
                    dc: product.dc || '',
                    weight: product.weight || '',
                    msrp: product.msrp || '',
                    map: product.map || ''
                };

                Object.entries(fields).forEach(([id, value]) => {
                    const element = document.getElementById(id);
                    if (element) element.value = value;
                });

                // Show image preview if image_path exists
                const imagePreview = document.getElementById('imagePreview');
                if (product.image_path) {
                    imagePreview.innerHTML =
                        `<img src="${product.image_path}" alt="Product Image" style="max-width:120px;max-height:120px;border-radius:8px;">`;
                } else {
                    imagePreview.innerHTML = '<span class="text-muted">No image</span>';
                }

                // Calculate derived fields
                calculateCBM();
                calculateLP();
                modal.show();
            }

            // Reset the product form
            function resetProductForm() {
                const form = document.getElementById('addProductForm');
                if (form) form.reset();
                document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
                document.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
                const formErrors = document.getElementById('form-errors');
                if (formErrors) formErrors.innerHTML = '';
                const imagePreview = document.getElementById('imagePreview');
                if (imagePreview) imagePreview.innerHTML = '<span class="text-muted">No image</span>';
                setProductModalMode('create');
            }

            // Initialize progress modal
            function setupProgressModal() {
                const progressModal = new bootstrap.Modal(document.getElementById('progressModal'));
                const cancelUploadBtn = document.getElementById('cancelUploadBtn');
                const doneBtn = document.getElementById('doneBtn');
                let uploadInProgress = false;
                let currentUpload = null;

                cancelUploadBtn.addEventListener('click', function() {
                    if (uploadInProgress && currentUpload) {
                        currentUpload.abort();
                    }
                    progressModal.hide();
                });

                doneBtn.addEventListener('click', function() {
                    progressModal.hide();
                });

                window.showUploadProgress = function(sheets) {
                    const progressContainer = document.getElementById('progress-container');
                    const errorContainer = document.getElementById('error-container');

                    progressContainer.innerHTML = '';
                    errorContainer.innerHTML = '';
                    document.getElementById('success-alert').style.display = 'none';
                    doneBtn.style.display = 'none';
                    cancelUploadBtn.disabled = false;
                    uploadInProgress = true;

                    sheets.forEach(sheet => {
                        progressContainer.innerHTML += `
                            <div class="progress-item mb-3" id="${sheet.id}-container">
                                <h6 class="d-flex align-items-center">
                                    <i class="fas fa-file-excel text-primary me-2"></i>
                                    ${sheet.displayName}
                                    <span id="${sheet.id}-icon" class="ms-auto">
                                        <i class="fas fa-circle-notch fa-spin"></i>
                                    </span>
                                </h6>
                                <div class="progress">
                                    <div id="${sheet.id}-progress" class="progress-bar progress-bar-striped progress-bar-animated" 
                                        role="progressbar" style="width: 0%"></div>
                                </div>
                                <div id="${sheet.id}-status" class="small text-muted mt-1">Initializing...</div>
                                <div id="${sheet.id}-error" class="small text-danger mt-1"></div>
                            </div>
                        `;
                    });

                    progressModal.show();
                };

                window.updateUploadProgress = function(sheetId, progress, status, isSuccess, errorMessage) {
                    const progressEl = document.getElementById(`${sheetId}-progress`);
                    const statusEl = document.getElementById(`${sheetId}-status`);
                    const iconEl = document.getElementById(`${sheetId}-icon`);
                    const errorEl = document.getElementById(`${sheetId}-error`);

                    if (progressEl && statusEl && iconEl) {
                        progressEl.style.width = `${progress}%`;

                        if (isSuccess) {
                            progressEl.classList.remove('progress-bar-animated');
                            progressEl.classList.add('bg-success');
                            statusEl.textContent = status || 'Completed successfully';
                            statusEl.classList.add('text-success');
                            iconEl.innerHTML = '<i class="fas fa-check-circle text-success"></i>';
                        } else if (progress === 100) {
                            progressEl.classList.remove('progress-bar-animated');
                            progressEl.classList.add('bg-danger');
                            statusEl.textContent = status || 'Failed';
                            statusEl.classList.add('text-danger');
                            iconEl.innerHTML = '<i class="fas fa-times-circle text-danger"></i>';

                            if (errorMessage) {
                                errorEl.textContent = errorMessage;
                                document.getElementById('error-container').innerHTML += `
                                    <div class="alert alert-danger py-2 mb-2">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        <strong>${sheetId} Error:</strong> ${errorMessage}
                                    </div>
                                `;
                            }
                        } else {
                            statusEl.textContent = status || 'Processing...';
                        }
                    }
                };

                window.completeUpload = function(successCount, totalCount) {
                    uploadInProgress = false;
                    cancelUploadBtn.disabled = true;

                    if (successCount === totalCount) {
                        document.getElementById('success-alert').style.display = 'block';
                        doneBtn.style.display = 'block';
                    } else {
                        document.getElementById('error-container').innerHTML += `
                            <div class="alert alert-warning mt-3">
                                <i class="fas fa-info-circle me-2"></i>
                                ${successCount}/${totalCount} sheets updated successfully
                            </div>
                        `;
                        doneBtn.style.display = 'block';
                    }
                };
            }

            // Setup selection mode functionality (Multi Add removed – checkboxes always visible)
            function setupSelectionMode() {
                const selectAllCheckbox = document.getElementById('selectAll');
                const selectionActions = document.getElementById('selectionActions');
                const selectionCount = selectionActions ? selectionActions.querySelector('.selection-count') : null;
                const cancelButton = document.getElementById('cancelSelection');

                // Cancel selection – clear selections and hide selection bar only
                if (cancelButton && selectionActions) {
                    cancelButton.addEventListener('click', function() {
                        selectedItems = {};
                        selectionActions.style.display = 'none';
                        updateSelectionCount();
                        const currentFilters = getCurrentFilters();
                        let filteredData = applyFiltersToData(currentFilters);
                        renderTable(filteredData);
                    });
                }

                // Handle individual checkbox clicks - use event delegation
                // Use 'click' event instead of 'change' for better compatibility
                document.addEventListener('click', function(e) {
                    if (e.target && e.target.classList.contains('row-checkbox')) {
                        e.stopPropagation(); // Prevent event bubbling
                        const checkbox = e.target;
                        const sku = checkbox.dataset.sku;
                        let id = checkbox.dataset.id;
                        
                        // Toggle checkbox state manually if needed
                        if (checkbox.type === 'checkbox') {
                            // Let the default behavior handle the toggle
                        }

                        // If ID is missing or empty, try to get it from productMap
                        if (!id || id === '' || id === 'undefined' || id === null || id === undefined) {
                            const product = productMap.get(sku);
                            if (product && product.id) {
                                id = product.id;
                                // Update the checkbox data attribute for future reference
                                e.target.dataset.id = product.id;
                            } else {
                                // If still no ID found, log warning and skip this item
                                console.warn('No ID found for SKU:', sku);
                                e.target.checked = false;
                                return;
                            }
                        }

                        // Ensure ID is a valid number
                        const numericId = parseInt(id, 10);
                        if (isNaN(numericId) || numericId <= 0) {
                            console.warn('Invalid ID for SKU:', sku, 'ID:', id);
                            checkbox.checked = false;
                            return;
                        }

                        // Use setTimeout to ensure checkbox state is updated
                        setTimeout(() => {
                            if (checkbox.checked) {
                                selectedItems[sku] = {
                                    id: numericId,
                                    checked: true
                                };
                            } else {
                                delete selectedItems[sku];
                            }
                            updateSelectionCount();
                        }, 0);

                        // Update "select all" checkbox state will be done in setTimeout above
                        // Update "select all" checkbox state
                        setTimeout(() => {
                            const visibleCheckboxes = document.querySelectorAll('.row-checkbox');
                            const allChecked = Array.from(visibleCheckboxes).every(cb => cb.checked);
                            if (selectAllCheckbox) {
                                selectAllCheckbox.checked = allChecked && visibleCheckboxes.length > 0;
                            }
                        }, 0);
                    }
                });
                
                // Also handle change event as backup
                document.addEventListener('change', function(e) {
                    if (e.target && e.target.classList.contains('row-checkbox')) {
                        e.stopPropagation();
                        const checkbox = e.target;
                        const sku = checkbox.dataset.sku;
                        let id = checkbox.dataset.id;

                        // If ID is missing or empty, try to get it from productMap
                        if (!id || id === '' || id === 'undefined' || id === null || id === undefined) {
                            const product = productMap.get(sku);
                            if (product && product.id) {
                                id = product.id;
                                checkbox.dataset.id = product.id;
                            } else {
                                console.warn('No ID found for SKU:', sku);
                                checkbox.checked = false;
                                return;
                            }
                        }

                        const numericId = parseInt(id, 10);
                        if (isNaN(numericId) || numericId <= 0) {
                            console.warn('Invalid ID for SKU:', sku, 'ID:', id);
                            checkbox.checked = false;
                            return;
                        }

                        if (checkbox.checked) {
                            selectedItems[sku] = {
                                id: numericId,
                                checked: true
                            };
                        } else {
                            delete selectedItems[sku];
                        }

                        updateSelectionCount();

                        const visibleCheckboxes = document.querySelectorAll('.row-checkbox');
                        const allChecked = Array.from(visibleCheckboxes).every(cb => cb.checked);
                        if (selectAllCheckbox) {
                            selectAllCheckbox.checked = allChecked && visibleCheckboxes.length > 0;
                        }
                    }
                });
            }

            function updateSelectionCount() {
                const selectionActions = document.getElementById('selectionActions');
                if (!selectionActions) return;
                const count = Object.keys(selectedItems).length;
                selectionActions.style.display = count > 0 ? 'block' : 'none';
                const selectionCount = selectionActions.querySelector('.selection-count');
                if (selectionCount) {
                    selectionCount.textContent = `${count} items selected`;
                }
            }
            function restoreSelectAllState() {
                const selectAllCheckbox = document.getElementById('selectAll');
                if (!selectAllCheckbox) return;

                const visibleCheckboxes = document.querySelectorAll('.row-checkbox');
                if (visibleCheckboxes.length === 0) {
                    selectAllCheckbox.checked = false;
                    return;
                }

                const allChecked = Array.from(visibleCheckboxes).every(cb => cb.checked);
                selectAllCheckbox.checked = allChecked;
            }

            function bindRowCheckboxes() {
                const checkboxes = document.querySelectorAll('.row-checkbox');
                checkboxes.forEach(checkbox => {
                    const sku = checkbox.dataset.sku;
                    const id = checkbox.dataset.id;

                    // Memory se restore state
                    if (selectedItems[sku]) {
                        checkbox.checked = true;
                    }

                    checkbox.addEventListener('change', function () {
                        if (this.checked) {
                            selectedItems[sku] = { id: id, checked: true };
                        } else {
                            delete selectedItems[sku];
                        }
                        updateSelectionCount();
                    });
                });
            }

            function bindSelectAllCheckbox() {
                const selectAllCheckbox = document.getElementById('selectAll');
                if (!selectAllCheckbox) return;

                selectAllCheckbox.addEventListener('change', function () {
                    // Only affect currently visible (filtered) rows
                    const checkboxes = Array.from(document.querySelectorAll('.row-checkbox'))
                        .filter(cb => {
                            const rowEl = cb.closest('tr');
                            return rowEl && rowEl.offsetParent !== null;
                        });

                    if (this.checked) {
                        checkboxes.forEach(checkbox => {
                            const sku = checkbox.dataset.sku;
                            let id = checkbox.dataset.id;
                            
                            // If ID is missing or empty, try to get it from productMap
                            if (!id || id === '' || id === 'undefined' || id === null || id === undefined) {
                                const product = productMap.get(sku);
                                if (product && product.id) {
                                    id = product.id;
                                    // Update the checkbox data attribute for future reference
                                    checkbox.dataset.id = product.id;
                                } else {
                                    // Skip items without valid IDs
                                    console.warn('Skipping SKU without ID:', sku);
                                    return;
                                }
                            }
                            
                            // Ensure ID is a valid number
                            const numericId = parseInt(id, 10);
                            if (isNaN(numericId) || numericId <= 0) {
                                console.warn('Skipping SKU with invalid ID:', sku, 'ID:', id);
                                return;
                            }
                            
                            checkbox.checked = true;
                            selectedItems[sku] = { id: numericId, checked: true };
                        });
                    } else {
                        checkboxes.forEach(checkbox => {
                            checkbox.checked = false;
                            const sku = checkbox.dataset.sku;
                            delete selectedItems[sku];
                        });
                    }

                    updateSelectionCount();
                });
            }


            // Add checkboxes to existing rows when entering selection mode (including parent rows)
            function addCheckboxesToRows() {
                const rows = document.querySelectorAll('#table-body tr');
                rows.forEach(row => {
                    if (!row.querySelector('.row-checkbox')) {
                        const firstCell = row.cells[0];
                        
                        // Find SKU from the row - try multiple cell positions
                        let sku = '';
                        for (let i = 0; i < row.cells.length; i++) {
                            const cell = row.cells[i];
                            const skuSpan = cell.querySelector('.sku-hover');
                            if (skuSpan) {
                                sku = skuSpan.getAttribute('data-sku') || skuSpan.textContent.trim();
                                break;
                            }
                            // Also check if cell text looks like a SKU (include PARENT rows e.g. "PARENT 10 FR")
                            const cellText = cell.textContent.trim();
                            if (cellText && !cellText.match(/^\d+$/) && cellText.length > 0) {
                                const isLikelySku = !cellText.match(/^[\d.,\s%]+$/);
                                if (isLikelySku && cellText.length > 2) {
                                    sku = cellText;
                                    break;
                                }
                            }
                        }
                        
                        if (!sku) {
                            console.warn('Could not find SKU for row');
                            return;
                        }

                        // Find the item in tableData to get the ID
                        const item = productMap.get(sku); // O(1) lookup
                        let id = item ? item.id : null;
                        
                        // Ensure id is a valid number
                        if (id) {
                            const numericId = parseInt(id, 10);
                            id = (!isNaN(numericId) && numericId > 0) ? numericId.toString() : '';
                        } else {
                            id = '';
                        }

                        const checkboxCell = document.createElement('td');
                        checkboxCell.className = 'checkbox-cell';
                        checkboxCell.style.textAlign = 'center';
                        checkboxCell.style.display = 'table-cell';

                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.className = 'row-checkbox';
                        checkbox.dataset.sku = sku;
                        checkbox.dataset.id = id;
                        checkbox.style.cursor = 'pointer';
                        checkbox.style.pointerEvents = 'auto';
                        checkbox.disabled = false; // Ensure checkbox is not disabled

                        if (selectedItems[sku]) {
                            checkbox.checked = true;
                        }
                        
                        // Add click handler directly to ensure it works
                        checkbox.addEventListener('click', function(e) {
                            e.stopPropagation();
                        });

                        checkboxCell.appendChild(checkbox);
                        row.insertBefore(checkboxCell, firstCell);
                    }
                });
            }

            // Get current filter values
            function getCurrentFilters() {
                return {
                    parent: normalizeForTextSearch(document.getElementById('parentSearch')?.value || ''),
                    sku: normalizeForTextSearch(document.getElementById('skuSearch')?.value || ''),
                    rowType: pmRowTypeFilter,
                    global: ''
                };
            }

            // Apply filters to data
            function applyFiltersToData(filters) {
                let filteredData = applyRowTypeFilter([...tableData], filters.rowType);

                if (filters.parent) {
                    filteredData = filteredData.filter(item =>
                        normalizeForTextSearch(item.Parent || item.parent || '').includes(filters.parent)
                    );
                }

                if (filters.sku) {
                    filteredData = filteredData.filter(item =>
                        normalizeForTextSearch(item.SKU || item.sku || '').includes(filters.sku)
                    );
                }

                if (filters.global) {
                    filteredData = filteredData.filter(item =>
                        Object.values(item).some(value =>
                            String(value).toLowerCase().includes(filters.global)
                        )
                    );
                }

                let excludeParentRowsForColumnFilter = false;
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    if (filter.value === 'missing') {
                        excludeParentRowsForColumnFilter = true;
                    }
                    if (filter.value === '0' && filter.getAttribute('data-column') === 'Inventory') {
                        excludeParentRowsForColumnFilter = true;
                    }
                });

                if (excludeParentRowsForColumnFilter) {
                    filteredData = filteredData.filter(item => {
                        return !(item.SKU && item.SKU.toUpperCase().includes('PARENT'));
                    });
                }

                // Apply column filters (Inventory = 0, missing data, etc.)
                document.querySelectorAll('.missing-data-filter').forEach(filter => {
                    const filterValue = filter.value;
                    const columnName = filter.getAttribute('data-column');
                    if (!columnName || filterValue === 'all') return;

                    if (columnName === 'Inventory' && filterValue === '0') {
                        filteredData = filteredData.filter(item => {
                            const v = item.shopify_inv;
                            if (v === null || v === undefined || v === '') return false;
                            return Number(v) === 0;
                        });
                        return;
                    }

                    if (columnName === 'STATUS' && filterValue !== 'missing') {
                        const fieldName = getFieldNameFromColumn(columnName);
                        filteredData = filteredData.filter(item => {
                            let value = null;
                            if (item[fieldName] !== undefined && item[fieldName] !== null) {
                                value = item[fieldName];
                            } else {
                                let values = {};
                                if (item.Values) {
                                    if (Array.isArray(item.Values)) {
                                        values = item.Values;
                                    } else if (typeof item.Values === 'string') {
                                        try {
                                            values = JSON.parse(item.Values);
                                        } catch (err) {
                                            values = {};
                                        }
                                    } else {
                                        values = item.Values;
                                    }
                                }
                                if (values[fieldName] !== undefined && values[fieldName] !== null) {
                                    value = values[fieldName];
                                }
                            }
                            return value && String(value).toLowerCase() === String(filterValue).toLowerCase();
                        });
                        return;
                    }

                    if (filterValue === 'missing') {
                        if (columnName === 'DIL') {
                            filteredData = filteredData.filter(item => {
                                const invMissing = item.shopify_inv === null || item.shopify_inv === undefined || item.shopify_inv === "";
                                const ovlMissing = item.shopify_quantity === null || item.shopify_quantity === undefined || item.shopify_quantity === "";
                                const inv = Number(item.shopify_inv) || 0;
                                return invMissing || ovlMissing || inv === 0;
                            });
                        } else {
                        const fieldName = getFieldNameFromColumn(columnName);
                        
                        filteredData = filteredData.filter(item => {
                            let value = null;
                            
                            // First, try to get value directly from item object
                            if (item[fieldName] !== undefined && item[fieldName] !== null) {
                                value = item[fieldName];
                            } else {
                                // Get from Values JSON if available
                                let values = {};
                                if (item.Values) {
                                    if (Array.isArray(item.Values)) {
                                        values = item.Values;
                                    } else if (typeof item.Values === 'string') {
                                        try {
                                            values = JSON.parse(item.Values);
                                        } catch (e) {
                                            values = {};
                                        }
                                    } else {
                                        values = item.Values;
                                    }
                                }
                                
                                // Try to get from Values JSON
                                if (values[fieldName] !== undefined && values[fieldName] !== null) {
                                    value = values[fieldName];
                                }
                            }

                            if (['frght', 'cbm', 'lp'].includes(fieldName)) {
                                const resolved = resolveItemDimFreight(item);
                                if (resolved) {
                                    if (fieldName === 'frght') value = resolved.frght;
                                    if (fieldName === 'cbm') value = resolved.cbm;
                                    if (fieldName === 'lp' && resolved.fromCombo) {
                                        const cpNum = parseFloat(item.cp);
                                        const storedLp = parseFloat(value);
                                        if (Number.isFinite(cpNum) && (!Number.isFinite(storedLp) || Math.abs(storedLp - cpNum) < 0.009)) {
                                            value = cpNum + resolved.frght;
                                        }
                                    }
                                }
                            }
                            
                            // Determine if numeric based on column
                            const numericColumns = ['LP', 'CP$', 'MSRP', 'FRGHT', 'SHIP', 'TEMU SHIP', 'MOQ', 'EBAY2 SHIP', 'Label QTY', 'WT ACT', 'WT DECL', 'Length', 'Width', 'Height', 'CBM', 'UPC', 'Inventory', 'OV L30'];
                            const isNumeric = numericColumns.includes(columnName);
                            
                            // Special handling for dimensions and weights - treat 0 as missing
                            if (isNumeric && ['l', 'w', 'h', 'wt_act', 'wt_decl', 'label_qty', 'moq'].includes(fieldName)) {
                                const num = parseFloat(value);
                                return isDataMissing(value, true) || (num === 0 || num === '0');
                            }
                            
                            return isDataMissing(value, isNumeric);
                        });
                        }
                    }
                });

                return filteredData;
            }



            // Handle the batch processing of selected items
            function setupBatchProcessing() {
                const processSelectedModal = new bootstrap.Modal(document.getElementById('processSelectedModal'));
                const addFieldBtn = document.getElementById('addFieldBtn');
                const fieldOperations = document.getElementById('fieldOperations');
                const applyChangesBtn = document.getElementById('applyChangesBtn');
                const selectedItemCount = document.getElementById('selectedItemCount');
                const batchUpdateResult = document.getElementById('batchUpdateResult');

                // List of all available fields
                const allFields = [{
                        value: 'lp',
                        text: 'LP'
                    },
                    {
                        value: 'cp',
                        text: 'CP'
                    },
                    {
                        value: 'frght',
                        text: 'FRGHT'
                    },
                    {
                        value: 'ship',
                        text: 'SHIP'
                    },
                    {
                        value: 'temu_ship',
                        text: 'TEMU SHIP'
                    },
                    {
                        value: 'moq',
                        text: 'MOQ'
                    },
                    {
                        value: 'ebay2_ship',
                        text: 'EBAY2 SHIP'
                    },
                    {
                    },
                    {
                        value: 'label_qty',
                        text: 'Label QTY'
                    },
                    {
                        value: 'wt_act',
                        text: 'WT ACT'
                    },
                    {
                        value: 'wt_decl',
                        text: 'WT DECL'
                    },
                    {
                        value: 'l',
                        text: 'Length'
                    },
                    {
                        value: 'w',
                        text: 'Width'
                    },
                    {
                        value: 'h',
                        text: 'Height'
                    },
                    {
                        value: 'status',
                        text: 'Status'
                    }
                ];

                // Open modal when Process Selected is clicked
                const processSelectedBtn = document.getElementById('processSelected');
                if (processSelectedBtn) {
                    processSelectedBtn.addEventListener('click', function() {
                        const selectedCount = Object.keys(selectedItems).length;
                        if (selectedCount === 0) {
                            alert('No items selected');
                            return;
                        }

                    // Reset the form
                    resetBatchForm();

                    // Update selected count
                    selectedItemCount.textContent = selectedCount;

                    // Show the modal
                    processSelectedModal.show();
                    });
                }

                // Add a new field operation row
                addFieldBtn.addEventListener('click', function() {
                    addFieldRow();
                    updateFieldOptions();
                });

                // Handle remove field button clicks using event delegation
                fieldOperations.addEventListener('change', function(e) {
                    if (e.target.classList.contains('field-selector')) {
                        updateFieldOptions();

                        // If status is selected, change input to dropdown and hide operation
                        const selectedField = e.target.value;
                        const row = e.target.closest('.field-operation');
                        const valueInput = row.querySelector('.field-value');
                        const operationSelector = row.querySelector('.operation-selector');

                        if (selectedField === 'status') {
                            // Replace text input with status dropdown
                            valueInput.outerHTML = `
                            <select class="form-select field-value">
                                <option value="">Select Status</option>
                                <option value="active">🟢 Active</option>
                                <option value="inactive">🔴 Inactive</option>
                                <option value="DC">🔴 DC</option>
                                <option value="upcoming">🟡 Coming</option>
                                <option value="2BDC">🔵 2BDC</option>
                            </select>
                            `;

                            // Hide operation selector for status and set it to "set" (=)
                            operationSelector.style.display = 'none';
                            operationSelector.value = 'set';
                        } else {
                            // For non-status fields, show operation selector
                            operationSelector.style.display = '';

                            // Replace dropdown with text input if it's not status
                            if (valueInput.tagName === 'SELECT' && selectedField !== 'status') {
                                valueInput.outerHTML = `
                                <input type="text" class="form-control field-value" placeholder="Enter value">
                                `;
                            }
                        }
                    }
                });

                // Apply changes to selected items
                applyChangesBtn.addEventListener('click', async function() {
                    // Validate form

                    const operations = getFieldOperations();
                    if (operations.length === 0) {
                        showBatchResult('warning', 'Please select at least one field to update');
                        return;
                    }

                    // Prepare data for update with item IDs
                    // Use the id from selectedItems which was stored when checkbox was checked
                    const itemsWithIssues = [];
                    const items = Object.entries(selectedItems)
                        .map(([sku, item]) => {
                            // Try to get ID from selectedItems first (should already be validated)
                            let id = item.id;
                            
                            // If ID is missing or invalid, try to get it from productMap
                            if (!id || id === '' || id === 'undefined' || id === null || id === undefined) {
                                const product = productMap.get(sku);
                                if (product && product.id) {
                                    id = product.id;
                                } else {
                                    if (!itemsWithIssues.includes(sku)) {
                                        itemsWithIssues.push(sku);
                                    }
                                    return null;
                                }
                            }
                            
                            // If still no ID, try to get it from the checkbox element
                            if (!id || id === '' || id === 'undefined' || id === null || id === undefined) {
                                const checkbox = document.querySelector(`.row-checkbox[data-sku="${sku}"]`);
                                if (checkbox && checkbox.dataset.id && checkbox.dataset.id !== '') {
                                    id = checkbox.dataset.id;
                                } else {
                                    if (!itemsWithIssues.includes(sku)) {
                                        itemsWithIssues.push(sku);
                                    }
                                    return null;
                                }
                            }
                            
                            // Convert to integer if it's a string
                            let numericId = null;
                            if (id !== null && id !== undefined && id !== '') {
                                numericId = parseInt(id, 10);
                                if (isNaN(numericId) || numericId <= 0) {
                                    numericId = null;
                                    if (!itemsWithIssues.includes(sku)) {
                                        itemsWithIssues.push(sku);
                                    }
                                }
                            } else {
                                if (!itemsWithIssues.includes(sku)) {
                                    itemsWithIssues.push(sku);
                                }
                            }
                            
                            // Only return if we have a valid numeric ID
                            if (numericId !== null && !isNaN(numericId) && numericId > 0) {
                                return {
                                    sku: sku,
                                    id: numericId
                                };
                            }
                            return null;
                        })
                        .filter(item => item !== null); // Filter out null items

                    if (items.length === 0) {
                        const errorMsg = itemsWithIssues.length > 0 
                            ? `No valid items selected. The following SKUs are missing IDs: ${itemsWithIssues.slice(0, 5).join(', ')}${itemsWithIssues.length > 5 ? '...' : ''}. Please refresh the page and try again.`
                            : 'No valid items selected. Please ensure all selected items have valid IDs. Try refreshing the page and selecting items again.';
                        showBatchResult('warning', errorMsg);
                        return;
                    }
                    
                    // Log warning if some items were filtered out
                    if (itemsWithIssues.length > 0 && items.length > 0) {
                        console.warn('Some items were filtered out due to missing IDs:', itemsWithIssues);
                    }

                    const updateData = {
                        items: items,
                        operations: operations
                    };

                    // Disable button and show loading
                    applyChangesBtn.disabled = true;
                    applyChangesBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';

                    try {
                        // Send to server
                        const response = await makeRequest('/product-master/batch-update', 'POST',
                            updateData);
                        const result = await response.json();

                        if (!response.ok) {
                            throw new Error(result.message || 'Failed to update products');
                        }



                        // Show success message
                        showBatchResult('success',
                            `Successfully updated ${items.length} products`);

                        // Update local data and visible cells without reloading
                        if (result.data && Array.isArray(result.data)) {
                            // Get the operations that were applied
                            const operations = getFieldOperations();
                            
                            // Update tableData and productMap with returned data
                            result.data.forEach(updatedProduct => {
                                const sku = updatedProduct.SKU;
                                if (!sku) return;
                                
                                const existingIndex = tableData.findIndex(p => p.SKU === sku);
                                if (existingIndex !== -1) {
                                    // Merge updated data
                                    Object.assign(tableData[existingIndex], updatedProduct);
                                }
                                
                                // Update productMap
                                const existing = productMap.get(sku);
                                if (existing) {
                                    Object.assign(existing, updatedProduct);
                                } else {
                                    productMap.set(sku, updatedProduct);
                                }
                                
                                // Update visible table cells for each field that was changed
                                operations.forEach(op => {
                                    const fieldName = op.field;
                                    let newValue = updatedProduct[fieldName];
                                    
                                    // If newValue is not directly in updatedProduct, calculate it
                                    if (newValue === undefined) {
                                        const product = productMap.get(sku);
                                        if (product) {
                                            const currentValue = parseFloat(product[fieldName]) || 0;
                                            const opValue = parseFloat(op.value) || 0;
                                            
                                            switch (op.operation) {
                                                case 'set':
                                                    newValue = opValue;
                                                    break;
                                                case 'add':
                                                    newValue = currentValue + opValue;
                                                    break;
                                                case 'subtract':
                                                    newValue = currentValue - opValue;
                                                    break;
                                                case 'multiply':
                                                    newValue = currentValue * opValue;
                                                    break;
                                                case 'divide':
                                                    newValue = opValue !== 0 ? currentValue / opValue : currentValue;
                                                    break;
                                                default:
                                                    newValue = currentValue;
                                            }
                                            
                                            // Update the product data
                                            product[fieldName] = newValue;
                                        }
                                    }
                                    
                                    // Update the visible cell
                                    if (newValue !== undefined) {
                                        updateTableCellInPlace(sku, fieldName, newValue);
                                    }
                                });
                            });
                            
                            // Reapply filters to maintain filter state and show updated data
                            applyFilters();
                        } else {
                            // If server didn't return updated data, calculate and update from operations
                            const operations = getFieldOperations();
                            items.forEach(item => {
                                const sku = item.sku;
                                const product = productMap.get(sku);
                                if (product) {
                                    operations.forEach(op => {
                                        const fieldName = op.field;
                                        const currentValue = parseFloat(product[fieldName]) || 0;
                                        const opValue = parseFloat(op.value) || 0;
                                        let newValue = currentValue;
                                        
                                        switch (op.operation) {
                                            case 'set':
                                                newValue = opValue;
                                                break;
                                            case 'add':
                                                newValue = currentValue + opValue;
                                                break;
                                            case 'subtract':
                                                newValue = currentValue - opValue;
                                                break;
                                            case 'multiply':
                                                newValue = currentValue * opValue;
                                                break;
                                            case 'divide':
                                                newValue = opValue !== 0 ? currentValue / opValue : currentValue;
                                                break;
                                        }
                                        
                                        // Update product data
                                        product[fieldName] = newValue;
                                        
                                        // Update tableData as well
                                        const existingIndex = tableData.findIndex(p => p.SKU === sku || p.sku === sku);
                                        if (existingIndex !== -1) {
                                            tableData[existingIndex][fieldName] = newValue;
                                        }
                                    });
                                }
                            });
                            
                            // Reapply filters to maintain filter state and show updated data
                            applyFilters();
                        }
                        
                        // Clear selections
                        selectedItems = {};
                        updateSelectionCount();
                        
                        // Close modal after a short delay
                        setTimeout(() => {
                            processSelectedModal.hide();
                            showToast('success', `Successfully updated ${items.length} products`);
                        }, 1500);

                    } catch (error) {
                        console.error("Error during batch update:", error);
                        showBatchResult('danger', `Error: ${error.message}`);
                    } finally {
                        applyChangesBtn.disabled = false;
                        applyChangesBtn.innerHTML = 'Apply Changes';
                    }
                });

                // Helper function to add a new field row
                function addFieldRow() {
                    const row = document.createElement('div');
                    row.className = 'field-operation mb-3';
                    row.innerHTML = `
                        <div class="row g-2 align-items-center">
                            <div class="col-3">
                                <select class="form-select field-selector">
                                    <option value="">Select Field</option>
                                    ${generateFieldOptions([])}
                                </select>
                            </div>
                            <div class="col-3">
                                <select class="form-select operation-selector">
                                    <option value="set">=</option>
                                    <option value="add">+</option>
                                    <option value="subtract">-</option>
                                    <option value="multiply">×</option>
                                    <option value="divide">÷</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <input type="text" class="form-control field-value" placeholder="Enter value">
                            </div>
                            <div class="col-2">
                                <button type="button" class="btn btn-outline-danger remove-field">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    `;
                    fieldOperations.appendChild(row);
                }

                // Helper function to reset the batch form
                function resetBatchForm() {
                    fieldOperations.innerHTML = '';
                    addFieldRow();
                    batchUpdateResult.innerHTML = '';
                }

                // Helper function to get field operations from the form
                function getFieldOperations() {
                    const operations = [];
                    const rows = fieldOperations.querySelectorAll('.field-operation');

                    rows.forEach(row => {
                        const field = row.querySelector('.field-selector').value;
                        const operation = row.querySelector('.operation-selector').value;
                        const value = row.querySelector('.field-value').value;

                        if (field && value) {
                            operations.push({
                                field: field,
                                operation: operation,
                                value: value
                            });
                        }
                    });

                    return operations;
                }

                // Helper function to show result messages
                function showBatchResult(type, message) {
                    batchUpdateResult.innerHTML = `
                        <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                            ${message}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    `;
                }

                // Helper function to generate field options HTML, excluding already selected fields
                function generateFieldOptions(excludeFields) {
                    return allFields
                        .filter(field => !excludeFields.includes(field.value))
                        .map(field => `<option value="${field.value}">${field.text}</option>`)
                        .join('');
                }

                // Helper function to update field options in all selectors
                function updateFieldOptions() {
                    const rows = fieldOperations.querySelectorAll('.field-operation');
                    const selectedFields = getSelectedFields();

                    rows.forEach(row => {
                        const selector = row.querySelector('.field-selector');
                        const currentValue = selector.value;

                        // Get fields to exclude (all selected fields except current one)
                        const fieldsToExclude = selectedFields.filter(field => field !== currentValue);

                        // Store current selection
                        const currentSelection = selector.value;

                        // Update options, excluding already selected fields
                        selector.innerHTML = `
                            <option value="">Select Field</option>
                            ${generateFieldOptions(fieldsToExclude)}
                        `;

                        // Restore current selection
                        selector.value = currentSelection;
                    });

                    // Disable/enable add field button based on available options
                    const unusedFields = allFields.filter(field => !selectedFields.includes(field.value));
                    addFieldBtn.disabled = unusedFields.length === 0;
                }

                // Helper function to get currently selected fields
                function getSelectedFields() {
                    const selectedFields = [];
                    const selectors = fieldOperations.querySelectorAll('.field-selector');

                    selectors.forEach(selector => {
                        if (selector.value) {
                            selectedFields.push(selector.value);
                        }
                    });

                    return selectedFields;
                }
            }

            // Bulk Actions Modal (Parent, CP, Unit, MOQ, Status) - same pattern as Tasks page
            function setupBulkActionsModal() {
                const bulkActionsBtn = document.getElementById('bulkActionsBtn');
                const bulkActionsModal = document.getElementById('bulkActionsModal');
                const bulkSelectedCount = document.getElementById('bulkSelectedCount');
                const bulkUpdateFormModal = document.getElementById('bulkUpdateFormModal');
                const bulkUpdateFormModalTitle = document.getElementById('bulkUpdateFormModalTitle');
                const bulkUpdateFormModalBody = document.getElementById('bulkUpdateFormModalBody');
                const confirmBulkUpdateFormBtn = document.getElementById('confirmBulkUpdateFormBtn');

                if (!bulkActionsBtn || !bulkActionsModal) return;

                function getSelectedItemsForBulk() {
                    const itemsWithIssues = [];
                    const items = Object.entries(selectedItems)
                        .map(([sku, item]) => {
                            let id = item.id;
                            if (!id || id === '' || id === 'undefined' || id === null || id === undefined) {
                                const product = productMap.get(sku);
                                if (product && product.id) id = product.id;
                                else {
                                    if (!itemsWithIssues.includes(sku)) itemsWithIssues.push(sku);
                                    return null;
                                }
                            }
                            if (!id || id === '' || id === 'undefined' || id === null || id === undefined) {
                                const checkbox = document.querySelector(`.row-checkbox[data-sku="${sku}"]`);
                                if (checkbox && checkbox.dataset.id && checkbox.dataset.id !== '') id = checkbox.dataset.id;
                                else {
                                    if (!itemsWithIssues.includes(sku)) itemsWithIssues.push(sku);
                                    return null;
                                }
                            }
                            let numericId = parseInt(id, 10);
                            if (isNaN(numericId) || numericId <= 0) {
                                if (!itemsWithIssues.includes(sku)) itemsWithIssues.push(sku);
                                return null;
                            }
                            return { sku: sku, id: numericId };
                        })
                        .filter(item => item !== null);
                    return { items, itemsWithIssues };
                }

                function showBulkForm(title, bodyHtml, getValue) {
                    bulkUpdateFormModalTitle.textContent = title;
                    bulkUpdateFormModalBody.innerHTML = bodyHtml;
                    const modal = bootstrap.Modal.getOrCreateInstance(bulkUpdateFormModal);
                    modal.show();

                    const once = function() {
                        const value = getValue();
                        if (value === null) return;
                        confirmBulkUpdateFormBtn.removeEventListener('click', once);
                        const { items, itemsWithIssues } = getSelectedItemsForBulk();
                        if (items.length === 0) {
                            alert('No valid products selected. Please refresh and try again.');
                            return;
                        }
                        confirmBulkUpdateFormBtn.disabled = true;
                        confirmBulkUpdateFormBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';
                        makeRequest('/product-master/batch-update', 'POST', {
                            items: items,
                            operations: [{ field: window._bulkActionField, operation: 'set', value: value }]
                        })
                            .then(res => res.json())
                            .then(function(result) {
                                bootstrap.Modal.getInstance(bulkUpdateFormModal).hide();
                                if (result.success) {
                                    if (typeof showToast === 'function') showToast('success', result.message || 'Products updated.');
                                    else alert(result.message || 'Products updated.');
                                    if (typeof loadData === 'function') loadData();
                                } else {
                                    alert(result.message || 'Update failed.');
                                }
                            })
                            .catch(function(err) {
                                console.error(err);
                                alert('Update failed. Please try again.');
                            })
                            .finally(function() {
                                confirmBulkUpdateFormBtn.disabled = false;
                                confirmBulkUpdateFormBtn.innerHTML = '<i class="fas fa-check me-1"></i>Update';
                            });
                    };
                    confirmBulkUpdateFormBtn.replaceWith(confirmBulkUpdateFormBtn.cloneNode(true));
                    document.getElementById('confirmBulkUpdateFormBtn').addEventListener('click', once);
                }

                bulkActionsBtn.addEventListener('click', function() {
                    const count = Object.keys(selectedItems).length;
                    if (count === 0) {
                        alert('Please select one or more products first (use the checkboxes on the left).');
                        return;
                    }
                    if (bulkSelectedCount) bulkSelectedCount.textContent = count;
                    bootstrap.Modal.getOrCreateInstance(bulkActionsModal).show();
                });

                document.getElementById('bulk-change-parent-btn').addEventListener('click', function(e) {
                    e.preventDefault();
                    bootstrap.Modal.getInstance(bulkActionsModal).hide();
                    window._bulkActionField = 'parent';
                    const n = Object.keys(selectedItems).length;
                    showBulkForm('Change Parent', `
                        <p class="mb-3"><strong>Set parent for ${n} product(s):</strong></p>
                        <div class="mb-3">
                            <label for="bulk-parent-input" class="form-label">Parent:</label>
                            <input type="text" class="form-control" id="bulk-parent-input" placeholder="e.g. 10 FR">
                        </div>
                    `, function() {
                        const v = document.getElementById('bulk-parent-input').value.trim();
                        if (v === '') { alert('Please enter a parent value.'); return null; }
                        return v;
                    });
                });

                document.getElementById('bulk-change-cp-btn').addEventListener('click', function(e) {
                    e.preventDefault();
                    bootstrap.Modal.getInstance(bulkActionsModal).hide();
                    window._bulkActionField = 'cp';
                    const n = Object.keys(selectedItems).length;
                    showBulkForm('Change CP (Cost)', `
                        <p class="mb-3"><strong>Set cost for ${n} product(s):</strong></p>
                        <div class="mb-3">
                            <label for="bulk-cp-input" class="form-label">CP (Cost):</label>
                            <input type="text" class="form-control" id="bulk-cp-input" placeholder="e.g. 5.99">
                        </div>
                    `, function() {
                        const v = document.getElementById('bulk-cp-input').value.trim();
                        if (v === '') { alert('Please enter a cost value.'); return null; }
                        return v;
                    });
                });

                document.getElementById('bulk-change-unit-btn').addEventListener('click', function(e) {
                    e.preventDefault();
                    bootstrap.Modal.getInstance(bulkActionsModal).hide();
                    window._bulkActionField = 'unit';
                    const n = Object.keys(selectedItems).length;
                    showBulkForm('Change Unit', `
                        <p class="mb-3"><strong>Set unit for ${n} product(s):</strong></p>
                        <div class="mb-3">
                            <label for="bulk-unit-input" class="form-label">Unit:</label>
                            <input type="text" class="form-control" id="bulk-unit-input" placeholder="e.g. Pieces, Pair">
                        </div>
                    `, function() {
                        const v = document.getElementById('bulk-unit-input').value.trim();
                        if (v === '') { alert('Please enter a unit value.'); return null; }
                        return v;
                    });
                });

                document.getElementById('bulk-change-moq-btn').addEventListener('click', function(e) {
                    e.preventDefault();
                    bootstrap.Modal.getInstance(bulkActionsModal).hide();
                    window._bulkActionField = 'moq';
                    const n = Object.keys(selectedItems).length;
                    showBulkForm('Change MOQ', `
                        <p class="mb-3"><strong>Set MOQ for ${n} product(s):</strong></p>
                        <div class="mb-3">
                            <label for="bulk-moq-input" class="form-label">MOQ (Minimum Order Qty):</label>
                            <input type="text" class="form-control" id="bulk-moq-input" placeholder="e.g. 100">
                        </div>
                    `, function() {
                        const v = document.getElementById('bulk-moq-input').value.trim();
                        if (v === '') { alert('Please enter an MOQ value.'); return null; }
                        return v;
                    });
                });

                document.getElementById('bulk-change-status-btn').addEventListener('click', function(e) {
                    e.preventDefault();
                    bootstrap.Modal.getInstance(bulkActionsModal).hide();
                    window._bulkActionField = 'status';
                    const n = Object.keys(selectedItems).length;
                    showBulkForm('Change Status', `
                        <p class="mb-3"><strong>Set status for ${n} product(s):</strong></p>
                        <div class="mb-3">
                            <label for="bulk-status-select" class="form-label">Status</label>
                            <select class="form-select" id="bulk-status-select">
                                <option value="">Select status…</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="DC">DC</option>
                                <option value="upcoming">Coming</option>
                                <option value="2BDC">2BDC</option>
                            </select>
                        </div>
                    `, function() {
                        const el = document.getElementById('bulk-status-select');
                        const v = el ? el.value.trim() : '';
                        if (v === '') { alert('Please choose a status.'); return null; }
                        return v;
                    });
                });
            }

            function runWebsitePriceSync(sku) {
                const statusEl = document.getElementById('syncWebsitePricesStatus');
                const resultEl = document.getElementById('syncWebsitePricesResult');
                const countsEl = document.getElementById('syncWebsitePricesCounts');
                const unmatchedWrap = document.getElementById('syncWebsitePricesUnmatchedWrap');
                const unmatchedEl = document.getElementById('syncWebsitePricesUnmatched');
                const failedWrap = document.getElementById('syncWebsitePricesFailedWrap');
                const failedEl = document.getElementById('syncWebsitePricesFailed');
                const allBtn = document.getElementById('syncWebsitePricesAllBtn');
                const oneBtn = document.getElementById('syncWebsitePricesOneBtn');

                if (resultEl) resultEl.style.display = 'none';
                if (statusEl) statusEl.textContent = sku
                    ? 'Syncing website price for ' + sku + '…'
                    : 'Syncing all website prices… this may take a minute.';
                if (allBtn) allBtn.disabled = true;
                if (oneBtn) oneBtn.disabled = true;

                return makeRequest('{{ route("product_master.sync_website_prices") }}', 'POST', sku ? { sku: sku } : {})
                    .then(res => res.json().then(body => ({ ok: res.ok, body })))
                    .then(({ ok, body }) => {
                        if (!ok || !body.success) {
                            throw new Error(body.message || 'Website price sync failed');
                        }
                        if (statusEl) {
                            statusEl.textContent = body.message || 'Sync complete.';
                        }
                        if (countsEl) {
                            countsEl.innerHTML = [
                                ['Fetched', body.fetched ?? 0, 'bg-secondary'],
                                ['Stored', body.stored ?? 0, 'bg-primary'],
                                ['Matched', body.matched ?? 0, 'bg-success'],
                                ['Views', body.with_views ?? 0, 'bg-info'],
                                ['Sold', body.with_sold ?? 0, 'bg-dark'],
                                ['Unmatched', body.unmatched_count ?? 0, 'bg-warning text-dark'],
                                ['Failed', body.failed_count ?? 0, 'bg-danger'],
                            ].map(([label, count, cls]) =>
                                `<span class="badge ${cls}" style="font-size:13px; padding:8px 10px;">${label}: ${count}</span>`
                            ).join('');
                        }
                        const unmatched = Array.isArray(body.unmatched) ? body.unmatched : [];
                        if (unmatchedWrap && unmatchedEl) {
                            if (unmatched.length) {
                                unmatchedWrap.style.display = 'block';
                                unmatchedEl.textContent = unmatched.join('\n');
                            } else {
                                unmatchedWrap.style.display = 'none';
                                unmatchedEl.textContent = '';
                            }
                        }
                        const failed = Array.isArray(body.failed) ? body.failed : [];
                        if (failedWrap && failedEl) {
                            if (failed.length) {
                                failedWrap.style.display = 'block';
                                failedEl.textContent = failed.map(f => (f.sku || '(no sku)') + ': ' + (f.error || '')).join('\n');
                            } else {
                                failedWrap.style.display = 'none';
                                failedEl.textContent = '';
                            }
                        }
                        if (resultEl) resultEl.style.display = 'block';
                        loadData();
                    })
                    .catch(err => {
                        if (statusEl) statusEl.textContent = '';
                        alert('Website price sync failed: ' + err.message);
                    })
                    .finally(() => {
                        if (allBtn) allBtn.disabled = false;
                        if (oneBtn) oneBtn.disabled = false;
                    });
            }

            const syncWebsitePricesBtn = document.getElementById('syncWebsitePricesBtn');
            if (syncWebsitePricesBtn) {
                syncWebsitePricesBtn.addEventListener('click', function() {
                    const modalEl = document.getElementById('syncWebsitePricesModal');
                    if (modalEl && window.bootstrap) {
                        bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    }
                });
            }
            document.getElementById('syncWebsitePricesAllBtn')?.addEventListener('click', function() {
                runWebsitePriceSync('');
            });
            document.getElementById('syncWebsitePricesOneBtn')?.addEventListener('click', function() {
                const sku = (document.getElementById('syncWebsitePricesSku')?.value || '').trim();
                if (!sku) {
                    alert('Enter a SKU to sync one listing, or use Sync all.');
                    return;
                }
                runWebsitePriceSync(sku);
            });
            document.addEventListener('click', function(e) {
                const btn = e.target.closest('.sync-web-price-btn');
                if (!btn) return;
                e.preventDefault();
                const sku = (btn.getAttribute('data-sku') || '').trim();
                if (!sku) return;
                const skuInput = document.getElementById('syncWebsitePricesSku');
                if (skuInput) skuInput.value = sku;
                const modalEl = document.getElementById('syncWebsitePricesModal');
                if (modalEl && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
                runWebsitePriceSync(sku);
            });

            // Initialize import from API functionality
            const importFromApiBtn = document.getElementById('importFromApiBtn');
            if (importFromApiBtn) {
                importFromApiBtn.addEventListener('click', function() {
                    const importBtn = this;
                    importBtn.disabled = true;
                    importBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Importing...';

                makeRequest('/product-master-data-view', 'GET')
                    .then(res => {
                        if (!res.ok) {
                            throw new Error(`HTTP error! status: ${res.status}`);
                        }
                        return res.json();
                    })
                    .then(apiResponse => {
                        if (apiResponse && apiResponse.data) {
                            return makeRequest('/product-master/import-from-sheet', 'POST', {
                                data: apiResponse.data
                            });
                        }
                        throw new Error('Failed to fetch API data.');
                    })
                    .then(res => {
                        if (!res.ok) {
                            throw new Error(`HTTP error! status: ${res.status}`);
                        }
                        return res.json();
                    })
                    .then(result => {
                        alert(
                            `Import complete!\nImported: ${result.imported ?? 0}\nErrors: ${result.errors?.length ? result.errors.join('\n') : 'None'}`
                        );
                        loadData(); // Refresh the table after import
                    })
                    .catch(err => {
                        console.error('Import failed:', err);
                        alert('Import failed: ' + err.message);
                    })
                    .finally(() => {
                        importBtn.disabled = false;
                        importBtn.innerHTML =
                            '<i class="fas fa-cloud-download-alt me-1"></i> Import from API Sheet';
                    });
                });
            }

            // Utility functions
            /** DIL % text color — same rules as Forecast Analysis `getDilTextColor` (ov_l30 / inv as decimal). */
            function getDilTextColor(ratio) {
                const percent = parseFloat(ratio) * 100;
                if (isNaN(percent)) return '#6c757d';
                if (percent < 25) return '#dc3545';
                if (percent < 50) return '#1b5e20';
                return '#ad1457';
            }

            function escapeHtml(str) {
                if (!str) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            // Helper function to check if data is missing
            function isDataMissing(value, isNumeric = false) {
                if (value === null || value === undefined) return true;
                
                const strValue = String(value).trim();
                
                // Empty string or dash means missing
                if (strValue === '' || strValue === '-' || strValue === 'null' || strValue === 'undefined') {
                    return true;
                }
                
                // For numeric fields
                if (isNumeric) {
                    const numValue = parseFloat(strValue);
                    // If it's NaN, it's missing
                    if (isNaN(numValue)) return true;
                    // For numeric fields, 0 or negative might be valid depending on context
                    // But we'll consider 0 as potentially missing for dimensions (L, W, H, WT ACT, WT DECL)
                    // For now, treat 0 as valid (not missing) for most numeric fields
                    return false; // If it's a valid number, it's not missing
                }
                
                // For non-numeric fields, empty string already handled above
                return false;
            }

            // Helper function to get field name from column name
            function getFieldNameFromColumn(columnName) {
                const fieldMap = {
                    "Status": "status",
                    "STATUS": "status",
                    "Images": "image_path",
                    "Image": "image_path",
                    "Parent": "Parent",
                    "SKU": "SKU",
                    "UPC": "upc",
                    "Inventory": "shopify_inv",
                    "OV L30": "shopify_quantity",
                    "Unit": "unit",
                    "LP": "lp",
                    "MSRP": "msrp",
                    "CP$": "cp",
                    "FRGHT": "frght",
                    "FRG": "frght",
                    "Freight": "frght",
                    "SHIP": "ship",
                    "TEMU SHIP": "temu_ship",
                    "MOQ": "moq",
                    "EBAY2 SHIP": "ebay2_ship",
                    "Label QTY": "label_qty",
                    "WT ACT": "wt_act",
                    "WT DECL": "wt_decl",
                    "Length": "l",
                    "Width": "w",
                    "Height": "h",
                    "CBM": "cbm",
                    "Url": "l2_url"
                };
                return fieldMap[columnName] || columnName.toLowerCase().replace(/\s+/g, '_');
            }
            
            // Helper function to get column name from field name
            function getColumnNameFromField(fieldName) {
                const columnMap = {
                    "status": "Status",
                    "image_path": "Image",
                    "Parent": "Parent",
                    "SKU": "SKU",
                    "upc": "UPC",
                    "shopify_inv": "Inventory",
                    "shopify_quantity": "OV L30",
                    "unit": "Unit",
                    "lp": "LP",
                    "msrp": "MSRP",
                    "cp": "CP$",
                    "frght": "FRGHT",
                    "ship": "SHIP",
                    "temu_ship": "TEMU SHIP",
                    "moq": "MOQ",
                    "ebay2_ship": "EBAY2 SHIP",
                    "label_qty": "Label QTY",
                    "wt_act": "WT ACT",
                    "wt_decl": "WT DECL",
                    "l": "L",
                    "w": "W",
                    "h": "H",
                    "cbm": "CBM",
                    "l2_url": "Url"
                };
                return columnMap[fieldName] || fieldName;
            }
            
            // Helper function to update a table cell in place
            function updateTableCellInPlace(sku, fieldName, newValue) {
                // Find the row by SKU
                const rows = document.querySelectorAll('#table-body tr');
                let targetRow = null;
                
                for (let row of rows) {
                    const skuCell = row.querySelector('.sku-hover');
                    if (skuCell) {
                        const rowSku = skuCell.getAttribute('data-sku') || skuCell.textContent.trim();
                        if (rowSku === sku) {
                            targetRow = row;
                            break;
                        }
                    }
                }
                
                if (!targetRow) return;
                
                // Get column name from field name
                const columnName = getColumnNameFromField(fieldName);
                
                // Get all header cells to find column index
                const headerRow = document.querySelector('#row-callback-datatable thead tr');
                if (!headerRow) return;
                
                const headerCells = Array.from(headerRow.querySelectorAll('th'));
                let columnIndex = -1;
                
                // Find the column index by matching header text
                headerCells.forEach((th, index) => {
                    const thText = th.textContent.trim();
                    // Remove any extra text like "(0)" from parent count
                    const cleanText = thText.replace(/\s*\(\d+\)\s*$/, '').trim();
                    
                    // Check if this is the column we're looking for
                    if (cleanText === columnName || 
                        thText === columnName ||
                        (columnName === "Status" && (cleanText === "Status" || cleanText === "STATUS")) ||
                        (columnName === "CP$" && (cleanText.includes("CP") || thText.includes("CP"))) ||
                        (columnName === "FRGHT" && (cleanText.includes("FRGHT") || thText.includes("FRGHT"))) ||
                        (columnName === "Label QTY" && (cleanText.includes("Label") || thText.includes("Label"))) ||
                        (columnName === "Image" && (cleanText.includes("Image") || thText.includes("Image"))) ||
                        (columnName === "Images" && (cleanText.includes("Image") || thText.includes("Image")))) {
                        columnIndex = index;
                    }
                });
                
                if (columnIndex === -1) {
                    console.warn(`Column not found for field: ${fieldName}, column: ${columnName}`);
                    return;
                }
                
                // Get the cell at the column index (cells array already includes checkbox column if present)
                const cells = targetRow.querySelectorAll('td');
                const cell = cells[columnIndex];
                
                if (!cell) return;
                
                // Update cell content based on field type
                const isNumeric = ['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h', 'cbm', 'upc', 'label_qty', 'moq'].includes(fieldName);
                
                if (fieldName === 'image_path') {
                    cell.innerHTML = newValue ? `<span class="image-hover" data-image="${newValue}"><img class="no-img-hover" src="${newValue}" style="width:40px;height:40px;object-fit:cover;border-radius:4px;"></span>` : '<span class="missing-data-indicator" title="Missing Data">M</span>';
                } else if (fieldName === 'l2_url') {
                    cell.className = 'text-center';
                    cell.innerHTML = newValue ? `<a href="${escapeHtml(newValue)}" target="_blank"><i class="fas fa-external-link-alt"></i></a>` : createMissingDataButton(sku, 'l2_url', 'Url');
                } else if (isNumeric) {
                    cell.className = fieldName === 'cp' ? 'text-center pm-freeze-cp' : 'text-center';
                    const numValue = parseFloat(newValue);
                    if (isNaN(numValue) || numValue === 0) {
                        cell.innerHTML = createMissingDataButton(sku, fieldName, columnName);
                    } else {
                        const decimals = fieldName === 'cbm' ? 4 : (['lp', 'cp', 'frght', 'wt_act', 'wt_decl', 'l', 'w', 'h'].includes(fieldName)) ? 2 : 0;
                        cell.textContent = numValue.toFixed(decimals);
                    }
                } else {
                    if (!newValue || newValue === '' || newValue === '-') {
                        cell.innerHTML = addMissingIndicator('', true, sku, fieldName, columnName);
                    } else {
                        cell.innerHTML = addMissingIndicator(escapeHtml(newValue), false, sku, fieldName, columnName);
                    }
                }
                
                // If dimensions were updated, recalculate CBM and FRGHT
                if (['l', 'w', 'h'].includes(fieldName)) {
                    const product = productMap.get(sku);
                    if (product) {
                        const l = parseFloat(product.l) || 0;
                        const w = parseFloat(product.w) || 0;
                        const h = parseFloat(product.h) || 0;
                        if (l > 0 && w > 0 && h > 0) {
                            const cbm = (((l * 2.54) * (w * 2.54) * (h * 2.54)) / 1000000);
                            product.cbm = parseFloat(cbm.toFixed(4));
                            product.frght = parseFloat((cbm * 200).toFixed(2));
                            
                            // Update CBM and FRGHT cells
                            updateTableCellInPlace(sku, 'cbm', product.cbm);
                            updateTableCellInPlace(sku, 'frght', product.frght);
                        }
                    }
                }
            }

            // Helper function to create missing data button
            function createMissingDataButton(sku, field, fieldLabel) {
                return `<button type="button" class="missing-data-indicator" 
                    title="Click to enter missing data" 
                    data-sku="${escapeHtml(sku)}" 
                    data-field="${escapeHtml(field)}" 
                    data-field-label="${escapeHtml(fieldLabel)}">
                    M
                </button>`;
            }

            function getStatusDot(status) {
                const inner = getStatusCellDisplayHtml(status);
                if (inner) return inner;
                const title = String(status || '').trim() || '-';
                return `<span class="pm-status-marble pm-status-marble--muted" title="${escapeHtml(title)}"></span>`;
            }

            // Helper function to add missing data indicator
            function addMissingIndicator(content, isMissing, sku = '', field = '', fieldLabel = '') {
                if (isMissing) {
                    return createMissingDataButton(sku, field, fieldLabel);
                }
                return content;
            }

            function formatNumber(num, decimals) {
                if (num === undefined || num === null) return '-';
                const n = parseFloat(num);
                return isNaN(n) ? '-' : n.toFixed(decimals);
            }

            function debounce(func, wait) {
                let timeout;
                return function() {
                    const context = this,
                        args = arguments;
                    clearTimeout(timeout);
                    timeout = setTimeout(() => func.apply(context, args), wait);
                };
            }

            function showError(message) {
                document.getElementById('rainbow-loader').innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        ${escapeHtml(message)}
                    </div>
                `;
            }

            function showAlert(type, message) {
                const alert = document.createElement('div');
                alert.className = `alert alert-${type} alert-dismissible fade show`;
                alert.innerHTML = `
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                `;

                const container = document.getElementById('form-errors');
                container.innerHTML = '';
                container.appendChild(alert);
            }

            function showFieldError(field, message) {
                const formGroup = field.closest('.form-group');
                if (!formGroup) return;

                let errorElement = formGroup.querySelector('.invalid-feedback');
                if (!errorElement) {
                    errorElement = document.createElement('div');
                    errorElement.className = 'invalid-feedback';
                    formGroup.appendChild(errorElement);
                }

                field.classList.add('is-invalid');
                errorElement.textContent = message;
            }

            function clearFieldError(field) {
                const formGroup = field.closest('.form-group');
                if (!formGroup) return;

                const errorElement = formGroup.querySelector('.invalid-feedback');
                if (errorElement) {
                    field.classList.remove('is-invalid');
                    errorElement.textContent = '';
                }
            }

            function setupDeleteButtons() {
                document.querySelectorAll('.delete-btn').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const id = this.getAttribute('data-id');
                        const sku = this.getAttribute('data-sku');
                        // Use Bootstrap modal for confirmation instead of window.confirm
                        const confirmModal = document.createElement('div');
                        confirmModal.innerHTML = `
                            <div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-labelledby="deleteConfirmModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content border-0" style="border-radius: 18px; overflow: hidden;">
                                <div class="modal-header" style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); color: #fff;">
                                    <div class="d-flex align-items-center w-100">
                                    <div class="me-3" style="font-size: 2.5rem;">
                                        <i class="fas fa-exclamation-triangle fa-shake"></i>
                                    </div>
                                    <div>
                                        <h5 class="modal-title mb-0" id="deleteConfirmModalLabel" style="font-weight: 800; letter-spacing: 1px;">
                                        Archive Product?
                                        </h5>
                                    </div>
                                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                </div>
                                <div class="modal-body text-center py-4">
                                    <div class="mb-3" style="font-size: 1.2rem;">
                                    Are you sure you want to <span class="fw-bold text-danger">Archive</span> product<br>
                                    <span class="badge bg-danger fs-6 px-3 py-2 mt-2" style="font-size:1.1rem;">SKU: ${escapeHtml(sku)}</span>?
                                    </div>
                                    
                                </div>
                                <div class="modal-footer justify-content-center" style="background: #fff;">
                                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
                                    <i class="fas fa-times me-1"></i>Cancel
                                    </button>
                                    <button type="button" class="btn btn-danger px-4" id="confirmDeleteBtn">
                                    <i class="fas fa-archive me-1"></i> Archive
                                    </button>
                                </div>
                                </div>
                            </div>
                            </div>
                        `;
                        document.body.appendChild(confirmModal);

                        const modal = new bootstrap.Modal(confirmModal.querySelector(
                            '#deleteConfirmModal'));
                        modal.show();

                        confirmModal.querySelector('#confirmDeleteBtn').addEventListener('click',
                            () => {
                                makeRequest('/product_master/delete', 'DELETE', {
                                        ids: [id]
                                    })
                                    .then(response => response.json())
                                    .then(data => {
                                        if (data.success) {
                                            showToast('success', data.message ||
                                                'Product archived successfully!');
                                            // loadData() will preserve filters automatically
                                            loadData();
                                        } else {
                                            showToast('danger', data.message ||
                                                'Archive failed');
                                        }
                                    })
                                    .catch(() => {
                                        showToast('danger', 'Archive failed');
                                    })
                                    .finally(() => {
                                        modal.hide();
                                        setTimeout(() => confirmModal.remove(), 500);
                                    });
                            });

                        // Remove modal from DOM after hiding
                        confirmModal.querySelectorAll('[data-bs-dismiss="modal"]').forEach(btn => {
                            btn.addEventListener('click', () => setTimeout(() =>
                                confirmModal.remove(), 500));
                        });
                    });
                });
            }

            // Setup verified data dropdowns
            function setupVerifiedDataCheckboxes() {
                // Use event delegation for dynamically created dropdowns
                document.addEventListener('change', function(e) {
                    if (e.target && e.target.classList.contains('verified-data-dropdown')) {
                        const dropdown = e.target;
                        const sku = dropdown.getAttribute('data-sku');
                        const isVerified = parseInt(dropdown.value) === 1;
                        const verifiedValue = isVerified ? 1 : 0;

                        // Update class immediately for visual feedback
                        if (isVerified) {
                            dropdown.classList.remove('not-verified');
                            dropdown.classList.add('verified');
                        } else {
                            dropdown.classList.remove('verified');
                            dropdown.classList.add('not-verified');
                        }

                        // Disable dropdown while saving
                        dropdown.disabled = true;

                        // Send update request
                        makeRequest('/product_master/update-verified', 'POST', {
                            sku: sku,
                            verified_data: verifiedValue
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                // Update local data
                                const product = productMap.get(sku);
                                if (product) {
                                    if (product.Values && typeof product.Values === 'object') {
                                        product.Values.verified_data = verifiedValue;
                                    } else {
                                        if (!product.Values) product.Values = {};
                                        product.Values.verified_data = verifiedValue;
                                    }
                                    product.verified_data = verifiedValue;
                                }
                                
                                // Update tableData
                                const tableItem = tableData.find(item => item.SKU === sku);
                                if (tableItem) {
                                    if (tableItem.Values && typeof tableItem.Values === 'object') {
                                        tableItem.Values.verified_data = verifiedValue;
                                    } else {
                                        if (!tableItem.Values) tableItem.Values = {};
                                        tableItem.Values.verified_data = verifiedValue;
                                    }
                                    tableItem.verified_data = verifiedValue;
                                }
                            } else {
                                // Revert dropdown state on error
                                dropdown.value = isVerified ? '0' : '1';
                                if (isVerified) {
                                    dropdown.classList.remove('verified');
                                    dropdown.classList.add('not-verified');
                                } else {
                                    dropdown.classList.remove('not-verified');
                                    dropdown.classList.add('verified');
                                }
                                showToast('danger', data.message || 'Failed to update verified status');
                            }
                        })
                        .catch(error => {
                            // Revert dropdown state on error
                            dropdown.value = isVerified ? '0' : '1';
                            if (isVerified) {
                                dropdown.classList.remove('verified');
                                dropdown.classList.add('not-verified');
                            } else {
                                dropdown.classList.remove('not-verified');
                                dropdown.classList.add('verified');
                            }
                            showToast('danger', 'Failed to update verified status');
                            console.error('Error updating verified data:', error);
                        })
                        .finally(() => {
                            dropdown.disabled = false;
                        });
                    }
                });
            }

            function showToast(type, message) {
                // Remove any existing toast
                document.querySelectorAll('.custom-toast').forEach(t => t.remove());

                const toast = document.createElement('div');
                toast.className =
                    `custom-toast toast align-items-center text-bg-${type} border-0 show position-fixed bottom-0 start-50 translate-middle-x mb-4`;
                toast.style.zIndex = 2000;
                toast.setAttribute('role', 'alert');
                toast.setAttribute('aria-live', 'assertive');
                toast.setAttribute('aria-atomic', 'true');
                toast.innerHTML = `
                    <div class="d-flex">
                        <div class="toast-body" style="font-size: 15px; padding: 12px 15px;">${escapeHtml(message)}</div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                    </div>
                `;
                
                // Make toast wider to accommodate longer messages and more noticeable
                toast.style.minWidth = '350px';
                toast.style.maxWidth = '450px';
                toast.style.boxShadow = '0 5px 15px rgba(0,0,0,0.3)';
                toast.style.borderRadius = '8px';
                document.body.appendChild(toast);

                setTimeout(() => {
                    toast.classList.remove('show');
                    setTimeout(() => toast.remove(), 500);
                }, 5000);

                toast.querySelector('[data-bs-dismiss="toast"]').onclick = () => {
                    toast.classList.remove('show');
                    setTimeout(() => toast.remove(), 500);
                };
            }

            const tooltipEl = document.getElementById('skuImageTooltip');
            if (tooltipEl && tooltipEl.parentElement !== document.documentElement) {
                // Keep it outside body so 75% body zoom does not offset position:fixed
                document.documentElement.appendChild(tooltipEl);
            }
            let tooltipRAF = null;
            let lastTooltipImageUrl = null;
            function getHoverImageTarget(eventTarget) {
                return eventTarget && eventTarget.closest ? eventTarget.closest('.image-hover') : null;
            }
            function placeSkuTooltip(e) {
                if (!tooltipEl || tooltipEl.style.display !== 'block') return;
                const pad = 16;
                const vw = window.innerWidth;
                const vh = window.innerHeight;
                const pw = tooltipEl.offsetWidth || 320;
                const ph = tooltipEl.offsetHeight || 320;
                let x = e.clientX + pad;
                let y = e.clientY + pad;
                if (x + pw > vw - 8) x = e.clientX - pw - pad;
                if (y + ph > vh - 8) y = e.clientY - ph - pad;
                if (x < 8) x = 8;
                if (y < 8) y = 8;
                tooltipEl.style.left = x + 'px';
                tooltipEl.style.top = y + 'px';
            }
            document.addEventListener('mouseover', function(e) {
                const target = getHoverImageTarget(e.target);
                if (target && tooltipEl) {
                    const image = target.getAttribute('data-image');
                    if (image) {
                        if (lastTooltipImageUrl !== image) {
                            lastTooltipImageUrl = image;
                            tooltipEl.innerHTML = `<img src="${image}" alt="Product Image" class="no-img-hover">`;
                        }
                        tooltipEl.style.display = 'block';
                        placeSkuTooltip(e);
                    } else {
                        lastTooltipImageUrl = null;
                        tooltipEl.style.display = 'none';
                    }
                }
            });
            document.addEventListener('mousemove', function(e) {
                if (!tooltipEl || tooltipEl.style.display !== 'block') return;
                if (tooltipRAF) cancelAnimationFrame(tooltipRAF);
                tooltipRAF = requestAnimationFrame(function() {
                    placeSkuTooltip(e);
                    tooltipRAF = null;
                });
            });
            document.addEventListener('mouseout', function(e) {
                const hoverTarget = getHoverImageTarget(e.target);
                const relatedHoverTarget = e.relatedTarget ? getHoverImageTarget(e.relatedTarget) : null;
                if (hoverTarget && hoverTarget !== relatedHoverTarget && tooltipEl) {
                    lastTooltipImageUrl = null;
                    tooltipEl.style.display = 'none';
                }
            });

            // SKU copy button handler (event delegation)
            document.addEventListener('click', function(e) {
                const btn = e.target.closest('.sku-copy-btn');
                if (!btn) return;
                e.stopPropagation();
                const sku = btn.getAttribute('data-copy-sku');
                if (!sku) return;
                navigator.clipboard.writeText(sku).then(() => {
                    btn.classList.add('copied');
                    const icon = btn.querySelector('i');
                    if (icon) { icon.classList.replace('fa-copy', 'fa-check'); }
                    setTimeout(() => {
                        btn.classList.remove('copied');
                        if (icon) { icon.classList.replace('fa-check', 'fa-copy'); }
                    }, 1500);
                }).catch(() => {
                    // Fallback for older browsers
                    const ta = document.createElement('textarea');
                    ta.value = sku;
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                    btn.classList.add('copied');
                    const icon = btn.querySelector('i');
                    if (icon) { icon.classList.replace('fa-copy', 'fa-check'); }
                    setTimeout(() => {
                        btn.classList.remove('copied');
                        if (icon) { icon.classList.replace('fa-check', 'fa-copy'); }
                    }, 1500);
                });
            });
        });
    </script>
@endsection
