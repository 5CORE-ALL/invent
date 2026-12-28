@extends('layouts.vertical', ['title' => $pageTitle ?? 'QC PKG issues', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@php
    // Marketplace name -> logo URL (MKT column logo mode). Keys are lowercase letters/digits only.
    $marketplaceLogoMap = [];
    if ($marketplaceLogoOnly ?? false) {
        $mkNorm = fn (string $v) => preg_replace('/[^a-z0-9]+/', '', strtolower($v));
        foreach (\App\Services\MarketplaceManager\MarketplaceManagerRegistry::channels() as $mkCh) {
            if (empty($mkCh['logo'])) { continue; }
            $mkUrl = asset($mkCh['logo']);
            foreach (array_merge([$mkCh['label'] ?? '', $mkCh['slug'] ?? '', $mkCh['short'] ?? ''], $mkCh['mp_channel_keys'] ?? []) as $mkName) {
                $mkKey = $mkNorm((string) $mkName);
                if ($mkKey !== '' && !isset($marketplaceLogoMap[$mkKey])) { $marketplaceLogoMap[$mkKey] = $mkUrl; }
            }
        }
        // Names used on issue boards that the registry does not carry (or carries with a number).
        foreach ([
            'ebay' => 'images/marketplaces/ebay.png',
            'walmart' => 'uploads/walmart.png',
            'shopify' => 'uploads/shopify.png',
            'tiktok' => 'uploads/tiktok.png',
            'wayfair' => 'uploads/wayfair.png',
            'macys' => 'uploads/macy.png',
            'macy' => 'uploads/macy.png',
            'bestbuy' => 'uploads/bestbuy.jpeg',
        ] as $mkName => $mkPath) {
            $marketplaceLogoMap[$mkName] = asset($mkPath);
        }
    }    $woOrderId = (bool) ($showOrderIdField ?? false);
    $hideActionRemarkFlag = (bool) ($hideActionRemark ?? false);
    $showLossColumn = (bool) ($showLossColumn ?? (($showDispatchExtras ?? false) || ($showOrderIdField ?? false)));
    $lossColspanExtra = ($showLossColumn && !($showDispatchExtras ?? false)) ? 1 : 0;
    $importCsvHeaders = $woOrderId
        ? ['sku', 'order_number', 'qty', 'order_qty', 'parent', 'marketplace_1', 'what_happened', 'action_1']
        : ['sku', 'qty', 'order_qty', 'parent', 'marketplace_1', 'what_happened', 'action_1'];
    if (!$hideActionRemarkFlag) {
        $importCsvHeaders[] = 'action_1_remark';
    }
    $tailFromReplacement = [
        'replacement_tracking',
        'issue',
        'issue_remark',
        'c_action_1',
        'c_action_1_remark',
        'department',
    ];
    if ($showDispatchExtras ?? false) {
        $tailFromReplacement = array_merge(['tracking_number', 'issue_link'], $tailFromReplacement);
    }
    $importCsvHeaders = array_merge($importCsvHeaders, $tailFromReplacement);

    $importCsvSampleRow = $woOrderId
        ? ['SAMPLE-SKU-001', '112-1234567-8901234', '5', '2', 'PARENT-001', 'Amz', 'Damaged', 'Cancelled']
        : ['SAMPLE-SKU-001', '5', '2', 'PARENT-001', 'Amz', 'Damaged', 'Cancelled'];
    if (!$hideActionRemarkFlag) {
        $importCsvSampleRow[] = '';
    }
    $sampleTail = ['TRK123', 'Quality Issue', '', 'Fixed', '', 'Dispatch'];
    if ($showDispatchExtras ?? false) {
        $sampleTail = array_merge(['1Z999AA10123456784', 'https://example.com'], $sampleTail);
    }
    $importCsvSampleRow = array_merge($importCsvSampleRow, $sampleTail);

    // Carrier / Claims columns that exist on the dispatch_issue_issues table.
    // Append them to the sample CSV whenever the corresponding column is shown
    // on the page (e.g. /customer-care/carrier-and-claim) so the downloaded
    // sample matches the actual table layout.
    $extraClaimColumns = [];
    $extraClaimSample  = [];
    if ($showCarrierColumn ?? false) {
        $extraClaimColumns[] = 'issue_carrier';
        $extraClaimSample[]  = 'USPS';
    }
    if ($showClaimableColumn ?? false) {
        $extraClaimColumns[] = 'claimable';
        $extraClaimSample[]  = 'yes';
    }
    if ($showClaimableRemarkColumn ?? false) {
        $extraClaimColumns[] = 'claimable_remark';
        $extraClaimSample[]  = 'Past filing window';
    }
    if ($showClaimFiledColumn ?? false) {
        $extraClaimColumns[] = 'claim_filed';
        $extraClaimSample[]  = 'no'; // yes / no
    }
    if ($showAmpUsdColumn ?? false) {
        $extraClaimColumns[] = 'amp_usd';
        $extraClaimSample[]  = '0.00';
    }
    if ($showAmtRecColumn ?? false) {
        $extraClaimColumns[] = 'amt_rec';
        $extraClaimSample[]  = '0.00';
    }
    if ($showClaimReceivedColumn ?? false) {
        $extraClaimColumns[] = 'claim_received';
        $extraClaimSample[]  = 'no'; // yes / no
    }
    if (!empty($extraClaimColumns)) {
        $importCsvHeaders   = array_merge($importCsvHeaders, $extraClaimColumns);
        $importCsvSampleRow = array_merge($importCsvSampleRow, $extraClaimSample);
    }
@endphp

@section('css')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <style>
        /* ---------------------------------------------------------------
           Add/Edit Issue modal: lock to the viewport with a real flex
           layout so the form body is the only thing that scrolls — the
           Save button (footer) and header always stay visible.

           Mirrors the working layout used on /customer-care/all-issues
           (#ordersOnHoldIssueModal block in all_issues.blade.php), with
           one extra rule: this partial wraps body+footer in a <form>, so
           the form must also be a flex column to forward height down.
           --------------------------------------------------------------- */
        #ordersOnHoldIssueModal {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            width: 100% !important;
            height: 100vh !important;
            overflow: hidden !important;
            z-index: 1060 !important;
        }
        #ordersOnHoldIssueModal .modal-dialog {
            max-width: 800px !important;
            width: calc(100% - 2rem) !important;
            max-height: calc(100vh - 1rem) !important;
            height: calc(100vh - 1rem) !important;
            margin: 0.5rem auto !important;
            display: flex !important;
            align-items: stretch !important;
        }
        #ordersOnHoldIssueModal .modal-content {
            max-height: 100% !important;
            height: 100% !important;
            display: flex !important;
            flex-direction: column !important;
            overflow: hidden !important;
            background: #fff !important;
        }
        #ordersOnHoldIssueModal .modal-header,
        #ordersOnHoldIssueModal .modal-footer {
            flex: 0 0 auto !important;
        }
        #ordersOnHoldIssueModal #ordersOnHoldIssueForm {
            flex: 1 1 auto !important;
            display: flex !important;
            flex-direction: column !important;
            min-height: 0 !important;
            margin: 0 !important;
        }
        #ordersOnHoldIssueModal .modal-body {
            flex: 1 1 auto !important;
            overflow-y: auto !important;
            min-height: 0 !important;
            /* Visible default-thickness scrollbar (Firefox) */
            scrollbar-width: auto;
            scrollbar-color: #6c757d #f1f3f5;
        }
        /* Visible scrollbar (WebKit / Blink) */
        #ordersOnHoldIssueModal .modal-body::-webkit-scrollbar {
            width: 14px;
        }
        #ordersOnHoldIssueModal .modal-body::-webkit-scrollbar-track {
            background: #f1f3f5;
            border-radius: 8px;
        }
        #ordersOnHoldIssueModal .modal-body::-webkit-scrollbar-thumb {
            background-color: #adb5bd;
            border: 3px solid #f1f3f5;
            border-radius: 8px;
        }
        #ordersOnHoldIssueModal .modal-body::-webkit-scrollbar-thumb:hover {
            background-color: #6c757d;
        }
        @if ($nextGenModal ?? false)
            @include('customer-care.partials.dispatch-nextgen-modal', ['ngPart' => 'css'])
        @endif

        /* Details column: small teal magnifier button (read-only modal opener). */
        .qc-details-btn {
            border: none;
            background: transparent;
            padding: 1px 4px;
            cursor: pointer;
            color: #0d9488;
        }
        .qc-details-btn:hover {
            color: #115e59;
            background: rgba(13, 148, 136, 0.12);
            border-radius: 4px;
        }

        /* Row history column: purple clock button (read-only audit modal). */
        .qc-row-history-btn {
            border: none;
            background: transparent;
            padding: 1px 4px;
            cursor: pointer;
            color: #7c3aed;
        }
        .qc-row-history-btn:hover {
            color: #5b21b6;
            background: rgba(124, 58, 237, 0.12);
            border-radius: 4px;
        }

        /* Row history modal — compact table of edit events for one issue. */
        #rowHistoryModal .ai-history-table-wrap {
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            overflow: auto;
            background: #fff;
        }
        #rowHistoryModal table.ai-history-table {
            width: 100%;
            margin-bottom: 0;
            font-size: 0.78rem;
            border-collapse: separate;
            border-spacing: 0;
        }
        #rowHistoryModal table.ai-history-table thead th {
            position: sticky;
            top: 0;
            z-index: 1;
            background: #f8fafc;
            color: #475569;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            font-size: 0.68rem;
            padding: 0.45rem 0.55rem;
            border-bottom: 1px solid #e5e7eb;
            white-space: nowrap;
        }
        #rowHistoryModal table.ai-history-table tbody td {
            padding: 0.42rem 0.55rem;
            border-bottom: 1px solid #f3f4f6;
            vertical-align: top;
            max-width: 220px;
            word-break: break-word;
        }
        #rowHistoryModal table.ai-history-table tbody tr:last-child td {
            border-bottom: none;
        }
        #rowHistoryModal table.ai-history-table tbody td.empty {
            color: #9ca3af;
        }
        #rowHistoryModal .ai-history-badge {
            display: inline-block;
            padding: 0.15rem 0.45rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 600;
            white-space: nowrap;
        }
        #rowHistoryModal .ai-history-badge.event-created  { background: #dcfce7; color: #166534; }
        #rowHistoryModal .ai-history-badge.event-updated  { background: #dbeafe; color: #1e40af; }
        #rowHistoryModal .ai-history-badge.event-archived { background: #fee2e2; color: #991b1b; }
        #rowHistoryModal .ai-history-badge.event-default  { background: #f3f4f6; color: #374151; }
        #rowHistoryModal .ai-history-claim-dates {
            display: flex;
            flex-wrap: wrap;
            gap: 10px 18px;
            margin: 0 0 12px;
            padding: 8px 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font-size: 12px;
        }
        #rowHistoryModal .ai-history-claim-dates strong {
            color: #334155;
        }
        #rowHistoryModal .ai-history-empty {
            text-align: center;
            color: #6b7280;
            padding: 2rem 1rem;
        }
        #rowHistoryModal .modal-dialog {
            max-width: min(960px, 96vw);
        }

        /* Read-only "Details" modal grid */
        #qcDetailsModal .ai-detail-section {
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            padding: 0.75rem 1rem;
            margin-bottom: 0.75rem;
            background: #fff;
        }
        #qcDetailsModal .ai-detail-section-title {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6b7280;
            font-weight: 700;
            margin-bottom: 0.5rem;
            border-bottom: 1px solid #f3f4f6;
            padding-bottom: 0.35rem;
        }
        #qcDetailsModal .ai-detail-row {
            display: flex;
            gap: 0.75rem;
            padding: 0.35rem 0;
            border-bottom: 1px dashed #f3f4f6;
            font-size: 0.92rem;
            line-height: 1.35;
        }
        #qcDetailsModal .ai-detail-row:last-child { border-bottom: none; }
        #qcDetailsModal .ai-detail-label {
            flex: 0 0 38%;
            color: #6b7280;
            font-weight: 600;
        }
        #qcDetailsModal .ai-detail-value {
            flex: 1 1 auto;
            color: #111827;
            word-break: break-word;
        }
        #qcDetailsModal .ai-detail-value.empty {
            color: #9ca3af;
            font-style: italic;
        }
        #qcDetailsModal .ai-detail-thumb {
            max-width: 140px;
            max-height: 140px;
            object-fit: contain;
            border: 1px solid #e5e7eb;
            border-radius: 0.375rem;
            background: #fff;
            padding: 2px;
        }

        .orders-hold-table {
            table-layout: auto;
            width: 100%;
            font-size: 12px;
            border: 1px solid #dee2e6;
            border-collapse: collapse;
        }

        .orders-hold-table-wrap {
            overflow-x: auto;
            width: 100%;
        }

        /* Frozen header: the table area scrolls up and down inside its own box, so the column titles stay in view. */
        .orders-hold-scroll {
            max-height: calc(100vh - 210px);
            overflow-y: auto;
        }
        .orders-hold-scroll .orders-hold-table thead th {
            position: sticky;
            top: 0;
            z-index: 4;
        }
        .orders-hold-scroll .orders-hold-table thead .qc-frozen-right {
            z-index: 5;
        }

        .orders-hold-table th,
        .orders-hold-table td {
            padding: 0.45rem 0.4rem;
            border: 1px solid #dee2e6;
            text-align: center;
        }

        .orders-hold-table th {
            white-space: nowrap;
            vertical-align: middle;
        }

        .orders-hold-table td {
            word-break: break-word;
            white-space: normal;
            vertical-align: top;
        }

        .orders-hold-col-idx {
            width: 4%;
        }

        .orders-hold-col-sku {
            width: 9%;
            max-width: {{ (int) ($skuColumnMaxPx ?? 80) }}px;
        }

        .orders-hold-col-img {
            width: 42px;
            min-width: 42px;
            padding: 2px !important;
        }

        .sku-thumb {
            width: 36px;
            height: 36px;
            object-fit: contain;
            border-radius: 3px;
            background: #f8f9fa;
            border: 1px solid #dee2e6;
        }

        .sku-thumb-placeholder {
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #f0f0f0;
            border-radius: 3px;
            color: #adb5bd;
            font-size: 16px;
        }

        .sku-cell {
            display: block;
            max-width: {{ (int) ($skuColumnMaxPx ?? 80) }}px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            cursor: default;
            transition: max-width 0.2s ease;
        }

        td:hover .sku-cell {
            max-width: {{ max((int) ($skuColumnMaxPx ?? 80) + 220, 300) }}px;
            overflow: visible;
            white-space: normal;
            word-break: break-all;
        }

        /* Body cells: room for dot + input + copy; header shrinks to stacked label */
        .orders-hold-table td.qc-ctn-instr-cell {
            min-width: 140px;
            max-width: 220px;
        }

        .orders-hold-table th.qc-ctn-instr-cell {
            width: 1%;
            min-width: 0;
            max-width: 5.5rem;
            white-space: normal;
            line-height: 1.2;
            vertical-align: middle;
            padding-left: 0.3rem;
            padding-right: 0.3rem;
        }

        .qc-ctn-instr-wrap .qc-ctn-instructions-input {
            min-width: 90px;
            max-width: 160px;
            font-size: 12px;
        }

        .qc-ctn-instr-wrap .qc-copy-ctn-instr {
            flex-shrink: 0;
            padding: 0 1px !important;
            min-width: 0;
            width: 1.1rem;
            height: 1.1rem;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #ced4da;
            border-radius: 2px;
            background: #fff;
            color: #6c757d;
        }

        .qc-ctn-instr-wrap .qc-copy-ctn-instr:hover {
            color: #0d6efd;
            border-color: #0d6efd;
        }

        .qc-ctn-instr-wrap .qc-copy-ctn-instr i {
            font-size: 0.55rem;
            line-height: 1;
        }

        .orders-hold-col-date {
            min-width: 75px;
            width: 7%;
            white-space: nowrap;
        }

        .orders-hold-col-qty {
            width: 5%;
        }

        .orders-hold-loss-cell {
            white-space: nowrap;
        }

        .orders-hold-table th.orders-hold-loss-cell,
        .orders-hold-table td.orders-hold-loss-cell {
            width: 1%;
            min-width: 5.5rem;
            max-width: 7rem;
            vertical-align: middle;
        }

        .form-control.rc-locked,
        .form-select.rc-locked {
            background-color: #e9ecef;
            cursor: not-allowed;
        }

        .orders-hold-table .issue-loss-input {
            max-width: 6.5rem;
            min-width: 4.5rem;
            width: 100%;
            text-align: right;
            padding-left: 0.35rem;
            padding-right: 0.35rem;
        }

        .orders-hold-col-parent {
            width: 10%;
        }

        .orders-hold-col-dept {
            width: 7%;
            min-width: 70px;
        }

        /* ── Department / Carrier dropdown filters ───────────────── */
        #dept-filter-select,
        #carrier-filter-select,
        #claimable-filter-select,
        #claim-filed-filter-select,
        #claim-received-filter-select {
            font-size: 12px;
            padding: 2px 8px;
            height: 28px;
            min-width: 130px;
            border-radius: 0.375rem;
            border: 1px solid #dee2e6;
            cursor: pointer;
        }

        #claimable-filter-select,
        #claim-filed-filter-select,
        #claim-received-filter-select {
            min-width: 8.25rem;
        }

        th.claim-dot-filter-th {
            cursor: pointer;
            user-select: none;
        }

        th.claim-dot-filter-th .claim-dot-filter-hint {
            display: block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            margin: 3px auto 0;
            background: #adb5bd;
        }

        th.claim-dot-filter-th.is-filter-green {
            color: #198754;
        }

        th.claim-dot-filter-th.is-filter-red {
            color: #dc3545;
        }

        th.claim-dot-filter-th.is-filter-green .claim-dot-filter-hint {
            background: #198754;
        }

        th.claim-dot-filter-th.is-filter-red .claim-dot-filter-hint {
            background: #dc3545;
        }

        .orders-hold-col-mp {
            width: 8%;
        }

        /* Root Cause Found / Fixed: status dots only — keep column as narrow as the header */
        .orders-hold-table th.orders-hold-col-root-status {
            width: 1%;
            min-width: 0;
            max-width: 4.75rem;
            white-space: normal;
            line-height: 1.2;
            vertical-align: middle;
            padding-left: 0.3rem;
            padding-right: 0.3rem;
        }

        .orders-hold-table td.orders-hold-col-root-status {
            width: 1%;
            min-width: 2.25rem;
            max-width: 3.25rem;
        }

        .orders-hold-table th.orders-hold-col-claim-filed,
        .orders-hold-table td.orders-hold-col-claim-filed {
            width: 1%;
            min-width: 2.5rem;
            max-width: 3.5rem;
            vertical-align: middle;
        }

        .claim-filed-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            line-height: 0;
        }

        .claim-filed-dot--off {
            background: #dc3545;
        }

        .claim-filed-dot--on {
            background: #198754;
        }

        .orders-hold-table th.orders-hold-col-claimable,
        .orders-hold-table td.orders-hold-col-claimable {
            width: 1%;
            min-width: 2.75rem;
            max-width: 3.75rem;
            vertical-align: middle;
        }

        .claimable-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            line-height: 0;
        }

        .claimable-dot--off {
            background: #dc3545;
        }

        .claimable-dot--on {
            background: #198754;
        }

        .orders-hold-table th.orders-hold-col-amp-usd,
        .orders-hold-table td.orders-hold-col-amp-usd {
            width: 1%;
            min-width: 6.25rem;
            max-width: 8rem;
            vertical-align: middle;
        }

        .orders-hold-table .carrier-amp-usd-input {
            max-width: 7.5rem;
            min-width: 5.5rem;
            width: 100%;
        }

        /* Amt Rec column mirrors AMT $ — without these rules the column
           collapses to near-zero width and the input becomes too small to
           click/edit (looks "not editable"). */
        .orders-hold-table th.orders-hold-col-amt-rec,
        .orders-hold-table td.orders-hold-col-amt-rec {
            width: 1%;
            min-width: 6.25rem;
            max-width: 8rem;
            vertical-align: middle;
        }

        .orders-hold-table .carrier-amt-rec-input {
            max-width: 7.5rem;
            min-width: 5.5rem;
            width: 100%;
        }

        .orders-hold-table th.orders-hold-col-claimable-remark,
        .orders-hold-table td.orders-hold-col-claimable-remark {
            width: 1%;
            min-width: 10.5rem;
            max-width: 14rem;
            vertical-align: middle;
        }

        .orders-hold-table .carrier-claimable-remark-input {
            min-width: 9.5rem;
            width: 100%;
            min-height: 2.4rem;
            max-height: 4.6rem;
            font-size: 11px;
            line-height: 1.25;
            resize: vertical;
        }

        .orders-hold-table .carrier-claimable-remark-input.is-incomplete {
            border-color: #e05252;
        }

        .orders-hold-table .claimable-remark-count {
            font-size: 10px;
            line-height: 1;
            color: #6c757d;
            margin-top: 2px;
            text-align: right;
        }

        .orders-hold-table th.orders-hold-col-claim-received,
        .orders-hold-table td.orders-hold-col-claim-received {
            width: 1%;
            min-width: 2.5rem;
            max-width: 3.5rem;
            vertical-align: middle;
        }

        .claim-received-dot {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            line-height: 0;
        }

        .claim-received-dot--off {
            background: #dc3545;
        }

        .claim-received-dot--on {
            background: #198754;
        }

        /* Recd requested, waiting for the president's approval */
        .claim-received-dot--pending {
            background: #f59f00;
        }

        .claim-recd-btn.is-locked {
            cursor: not-allowed;
        }

        .claim-recd-btn.is-locked .claim-received-dot {
            opacity: .85;
        }

        /* Summary badges open a pop-up with the claims behind the number */
        .claims-badge-click {
            cursor: pointer;
        }

        .claims-badge-click:focus-visible {
            outline: 2px solid #7c5cff;
            outline-offset: 2px;
        }

        #claimsBadgeModal .cbm-meta {
            font-size: 12px;
            color: #6f6b8d;
        }

        #claimsBadgeModal .cbm-total {
            font-weight: 800;
        }

        #claimsBadgeModal table {
            font-size: 12.5px;
        }

        #claimsBadgeModal thead th {
            position: sticky;
            top: 0;
            background: #f5f2ff;
            white-space: nowrap;
            z-index: 1;
        }

        #claimsBadgeModal .cbm-scroll {
            max-height: 46vh;
            overflow: auto;
            border: 1px solid #ece7ff;
            border-radius: 12px;
        }

        #claimsBadgeModal .cbm-pill {
            display: inline-block;
            padding: 1px 8px;
            border-radius: 999px;
            background: #fff1c4;
            color: #7a4d00;
            font-size: 11px;
            font-weight: 700;
        }

        .orders-hold-table th.orders-hold-col-carrier,
        .orders-hold-table td.orders-hold-col-carrier {
            width: 1%;
            min-width: 8.25rem;
            max-width: 10.5rem;
            vertical-align: middle;
        }

        .orders-hold-table .mkt-logo-img {
            height: 26px;
            width: auto;
            max-width: 64px;
            object-fit: contain;
            display: inline-block;
            vertical-align: middle;
        }
        .orders-hold-table .carrier-logo-cell {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            white-space: nowrap;
        }
        .orders-hold-table .carrier-logo-img {
            height: 28px;
            width: auto;
            max-width: 84px;
            object-fit: contain;
            flex: 0 0 auto;
        }
        .orders-hold-table .carrier-logo-name {
            font-weight: 600;
            font-size: 0.8125rem;
        }
        .orders-hold-table .carrier-issue-carrier-select {
            width: 100%;
            font-size: 0.8125rem;
            padding-top: 0.15rem;
            padding-bottom: 0.15rem;
        }

        /* Frozen right-hand columns (History + Created By): stay visible while the table scrolls sideways. */
        .orders-hold-table .qc-frozen-right {
            position: sticky;
            background-color: #fff;
            z-index: 2;
            box-sizing: border-box;
        }
        .orders-hold-table thead .qc-frozen-right {
            background-color: #f8f9fa;
            z-index: 3;
        }
        .orders-hold-table .qc-frozen-created-by {
            right: 0;
            width: 96px;
            min-width: 96px;
            max-width: 96px;
        }
        .orders-hold-table .qc-frozen-history {
            right: 96px;
            width: 56px;
            min-width: 56px;
            max-width: 56px;
            box-shadow: -3px 0 4px -2px rgba(0, 0, 0, 0.18);
        }
        .orders-hold-table tbody tr:hover .qc-frozen-right {
            background-color: #eef2f7;
        }
        .orders-hold-col-created-by {
            width: 8%;
            min-width: 90px;
        }

        /* Combined "Created By" cell: name on top, short date below.
           Used when $mergeCreatedAtIntoCreatedBy flag is on (Carrier Claims,
           Carrier Scan Issues). Hover tooltip on the cell shows the full
           timestamp. */
        .orders-hold-table .created-by-combo {
            display: flex;
            flex-direction: column;
            gap: 1px;
            line-height: 1.15;
        }
        .orders-hold-table .created-by-combo .created-by-name {
            font-weight: 600;
        }
        .orders-hold-table .created-by-combo .created-by-date {
            font-size: 0.78rem;
            color: #6c757d;
        }
        .orders-hold-table .created-by-combo .created-by-date.is-stale {
            color: #dc3545;
        }

        .orders-hold-col-created-at {
            width: 60px;
            min-width: 60px;
            max-width: 80px;
            white-space: nowrap;
            text-align: center;
        }
        /* Tighter cell padding so the short "21 JUN" label sits comfortably
           in the narrowed column without forcing a line-break. */
        .orders-hold-table td.orders-hold-col-created-at,
        .orders-hold-table th.orders-hold-col-created-at {
            padding-left: 0.3rem;
            padding-right: 0.3rem;
        }

        .orders-hold-col-action {
            width: 9%;
        }

        /* Dispatch issues: Action column wider; long text wraps (max 2 lines) */
        .orders-hold-table th.dispatch-action-col {
            min-width: 150px;
            max-width: 280px;
            width: 14%;
            white-space: normal;
            line-height: 1.25;
            vertical-align: middle;
            text-align: left;
        }

        .orders-hold-table td.dispatch-action-cell {
            min-width: 150px;
            max-width: 280px;
            vertical-align: top;
            text-align: left;
        }

        .orders-hold-table td.dispatch-action-cell .action-cell-wrap {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
            line-height: 1.35;
            text-align: left;
            min-width: 0;
            width: 100%;
        }

        /* Dispatch issues: Issue? column — same layout as Action */
        .orders-hold-table th.dispatch-what-col {
            min-width: 150px;
            max-width: 280px;
            width: 14%;
            white-space: normal;
            line-height: 1.25;
            vertical-align: middle;
            text-align: left;
        }

        .orders-hold-table td.dispatch-what-cell {
            min-width: 150px;
            max-width: 280px;
            vertical-align: top;
            text-align: left;
        }

        .orders-hold-table td.dispatch-what-cell .what-cell-wrap {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
            line-height: 1.35;
            text-align: left;
            min-width: 0;
            width: 100%;
        }

        .order-num-cell {
            white-space: nowrap;
            position: relative;
        }

        .order-num-short {
            display: inline-block;
            max-width: 0;
            overflow: hidden;
            vertical-align: bottom;
            white-space: nowrap;
            opacity: 0;
            transition: max-width 0.25s ease, opacity 0.2s ease;
        }

        .order-num-cell:hover .order-num-short {
            max-width: 30ch;
            opacity: 1;
        }

        @if ($orderNumberIconOnly ?? false)
        /* Icon-only Ord: keep clipboard; never reveal order # inline on hover. */
        .order-num-short {
            display: none !important;
        }

        .order-num-cell:hover .order-num-short {
            max-width: 0;
            opacity: 0;
        }
        @endif

        .copy-order-btn {
            color: #0d6efd;
            font-size: 0.8rem;
            line-height: 1;
            padding: 0 2px;
            border: none;
            background: none;
            cursor: pointer;
            vertical-align: middle;
            transition: color 0.15s;
        }

        .copy-order-btn:hover {
            color: #0a58ca;
        }

        .copy-order-btn.copied {
            color: #198754;
        }

        /* ── Tracking(R) cell ─────────────────────────────────────── */
        .tracking-cell {
            white-space: nowrap;
            cursor: default;
        }

        .tracking-dot {
            font-size: 1.1em;
            color: #6c757d;
            letter-spacing: 0;
        }

        .tracking-full {
            display: none;
            font-size: 0.8em;
            vertical-align: middle;
        }

        .copy-tracking-btn {
            display: none;
            color: #0d6efd;
            font-size: 0.75rem;
            line-height: 1;
            padding: 0 2px;
            border: none;
            background: none;
            cursor: pointer;
            vertical-align: middle;
        }

        .copy-tracking-btn:hover {
            color: #0a58ca;
        }

        .copy-tracking-btn.copied {
            color: #198754;
        }

        .tracking-dot-mark {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            line-height: 0;
            vertical-align: middle;
        }

        .tracking-dot-mark--green {
            background: #198754;
        }

        .tracking-dot-mark--red {
            background: #dc3545;
        }

        .tracking-cell:hover .tracking-dot {
            display: none;
        }

        .tracking-cell:hover .tracking-full {
            display: inline;
        }

        .tracking-cell:hover .copy-tracking-btn {
            display: inline;
        }

        .issue-attach-cell {
            padding: 4px 2px !important;
        }

        .issue-img-thumb {
            max-height: 42px;
            max-width: 60px;
            object-fit: cover;
            border-radius: 4px;
            vertical-align: middle;
            border: 1px solid #dee2e6;
        }

        .issue-modal-thumb {
            max-height: 48px;
            max-width: 72px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #dee2e6;
            vertical-align: middle;
        }

        .issue-link-cell {
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
            width: 2.25rem;
            max-width: 2.25rem;
            padding-left: 4px !important;
            padding-right: 4px !important;
        }

        .issue-link-cell .issue-link-icon {
            color: #0d6efd;
            line-height: 1;
            padding: 4px 6px;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .issue-link-cell .issue-link-icon:hover {
            color: #0a58ca;
            background: rgba(13, 110, 253, 0.1);
        }

        .orders-hold-col-what {
            width: 5%;
        }

        .orders-hold-col-close {
            width: 7%;
            min-width: 80px;
            text-align: center;
        }

        .hold-action-btn {
            width: 20px;
            height: 20px;
            padding: 0;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            flex: 0 0 20px;
            line-height: 1;
            border: 0 !important;
            background: transparent !important;
            box-shadow: none !important;
            border-radius: 0;
        }

        .hold-action-btn i {
            font-size: 16px;
            line-height: 1;
        }

        .hold-edit-btn {
            color: #0dcaf0 !important;
        }

        .hold-archive-btn {
            color: #dc3545 !important;
        }

        .hold-close-actions {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin: 0 auto;
            width: fit-content;
            max-width: 100%;
        }

        .qc-row-history-cell .hold-close-actions {
            margin-top: 6px;
        }

        .orders-hold-close-cell {
            padding: 0.3rem 0.25rem !important;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
            overflow: hidden;
        }

        .what-happened-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            background-color: #dc3545;
            vertical-align: middle;
        }

        .what-happened-dot-damaged {
            background-color: #b8860b;
        }

        /* Root Cause / Instructions CTN: magnifying glass — green = has data, red = empty; full text on hover */
        .status-dot-indicator {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            line-height: 1;
            vertical-align: middle;
            flex-shrink: 0;
            cursor: help;
        }

        .status-dot-missing {
            color: #dc3545;
        }

        .status-dot-available {
            color: #198754;
        }

        .qc-ctn-instr-wrap .status-dot-indicator {
            margin-right: 2px;
        }

        .qc-item-pkg-cell,
        .qc-enhance-cell {
            min-width: 52px;
            white-space: nowrap;
        }

        /* Autofit: full left-to-right width; narrow cols hug content; values centered. */
        .orders-hold-table.orders-hold-table--autofit {
            width: 100%;
            max-width: 100%;
            table-layout: auto;
        }

        .orders-hold-table.orders-hold-table--autofit th,
        .orders-hold-table.orders-hold-table--autofit td {
            text-align: center !important;
            vertical-align: middle !important;
            width: 1%;
            min-width: 0;
            max-width: none;
            white-space: nowrap;
            padding: 0.35rem 0.4rem;
        }

        /* Let SKU + Issue absorb remaining horizontal space */
        .orders-hold-table.orders-hold-table--autofit th.orders-hold-col-sku,
        .orders-hold-table.orders-hold-table--autofit td.orders-hold-col-sku,
        .orders-hold-table.orders-hold-table--autofit th.orders-hold-col-what,
        .orders-hold-table.orders-hold-table--autofit td.orders-hold-col-what,
        .orders-hold-table.orders-hold-table--autofit th.dispatch-what-col,
        .orders-hold-table.orders-hold-table--autofit td.dispatch-what-cell {
            width: auto !important;
            white-space: normal;
            min-width: 4.5rem;
            line-height: 1.25;
        }

        .orders-hold-table.orders-hold-table--autofit th.orders-hold-col-action,
        .orders-hold-table.orders-hold-table--autofit td.orders-hold-col-action,
        .orders-hold-table.orders-hold-table--autofit th.dispatch-action-col,
        .orders-hold-table.orders-hold-table--autofit td.dispatch-action-cell {
            white-space: normal;
            min-width: 3rem;
            line-height: 1.25;
        }

        .orders-hold-table.orders-hold-table--autofit .sku-cell {
            display: inline-block;
            max-width: 100%;
            margin: 0 auto;
            text-align: center;
            vertical-align: middle;
            white-space: normal;
            word-break: break-word;
        }

        .orders-hold-table.orders-hold-table--autofit .created-by-combo {
            align-items: center;
        }

        .orders-hold-table.orders-hold-table--autofit td.qc-ctn-instr-cell,
        .orders-hold-table.orders-hold-table--autofit th.qc-ctn-instr-cell,
        .orders-hold-table.orders-hold-table--autofit td.qc-item-pkg-cell,
        .orders-hold-table.orders-hold-table--autofit th.qc-item-pkg-cell,
        .orders-hold-table.orders-hold-table--autofit td.qc-enhance-cell,
        .orders-hold-table.orders-hold-table--autofit th.qc-enhance-cell,
        .orders-hold-table.orders-hold-table--autofit td.orders-hold-col-root-status,
        .orders-hold-table.orders-hold-table--autofit th.orders-hold-col-root-status {
            width: 1% !important;
            min-width: 0;
            max-width: 4.25rem;
            white-space: normal;
            line-height: 1.15;
            padding-left: 0.25rem;
            padding-right: 0.25rem;
        }

        .orders-hold-table.orders-hold-table--autofit .orders-hold-col-img {
            width: 42px !important;
            min-width: 42px;
            max-width: 42px;
        }

        .orders-hold-table.orders-hold-table--autofit .orders-hold-col-close {
            width: 1% !important;
            min-width: 3.25rem;
            white-space: nowrap;
        }

        .orders-hold-table.orders-hold-table--autofit .orders-hold-close-cell {
            white-space: nowrap;
        }

        .orders-hold-table.orders-hold-table--autofit .what-cell-wrap,
        .orders-hold-table.orders-hold-table--autofit .action-cell-wrap {
            text-align: center !important;
            margin: 0 auto;
            width: 100%;
        }

        /* Autofit must not resize the frozen right-hand columns (sticky offsets depend on these widths). */
        .orders-hold-table.orders-hold-table--autofit th.qc-frozen-created-by,
        .orders-hold-table.orders-hold-table--autofit td.qc-frozen-created-by {
            width: 96px !important;
            min-width: 96px;
            max-width: 96px;
        }
        .orders-hold-table.orders-hold-table--autofit th.qc-frozen-history,
        .orders-hold-table.orders-hold-table--autofit td.qc-frozen-history {
            width: 56px !important;
            min-width: 56px;
            max-width: 56px;
        }
        /* Issue? column kept narrow (opt-in: $issueColumnNarrow); long text wraps onto extra lines. */
        .orders-hold-table.orders-hold-table--issue-narrow th.orders-hold-col-what,
        .orders-hold-table.orders-hold-table--issue-narrow td.orders-hold-col-what,
        .orders-hold-table.orders-hold-table--issue-narrow th.dispatch-what-col,
        .orders-hold-table.orders-hold-table--issue-narrow td.dispatch-what-cell,
        .orders-hold-table.orders-hold-table--issue-narrow.orders-hold-table--autofit th.orders-hold-col-what,
        .orders-hold-table.orders-hold-table--issue-narrow.orders-hold-table--autofit td.orders-hold-col-what,
        .orders-hold-table.orders-hold-table--issue-narrow.orders-hold-table--autofit th.dispatch-what-col,
        .orders-hold-table.orders-hold-table--issue-narrow.orders-hold-table--autofit td.dispatch-what-cell {
            width: 150px !important;
            min-width: 120px;
            max-width: 150px !important;
            white-space: normal !important;
            word-break: break-word;
            line-height: 1.2;
        }
        .orders-hold-table.orders-hold-table--issue-narrow td.dispatch-what-cell .what-cell-wrap {
            max-width: 100%;
            white-space: normal;
        }
        /* SKU column at half width (opt-in: $skuColumnHalfWidth). */
        .orders-hold-table.orders-hold-table--sku-half th.orders-hold-col-sku,
        .orders-hold-table.orders-hold-table--sku-half td.orders-hold-col-sku,
        .orders-hold-table.orders-hold-table--sku-half.orders-hold-table--autofit th.orders-hold-col-sku,
        .orders-hold-table.orders-hold-table--sku-half.orders-hold-table--autofit td.orders-hold-col-sku {
            width: 100px !important;
            min-width: 100px;
            max-width: 100px;
            white-space: normal;
            word-break: break-word;
        }
        .sku-image-preview {
            width: 88px;
            height: 88px;
            object-fit: contain;
            border: 1px solid #dee2e6;
            border-radius: 0.375rem;
            background: #fff;
            padding: 4px;
        }

        .action-icon-hints {
            margin-top: 6px;
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            color: #6c757d;
            font-size: 12px;
        }

        .action-icon-hints i {
            font-size: 15px;
            vertical-align: middle;
            margin-right: 4px;
        }

        /* ── L30 Loss Badge ───────────────────────────────────────── */
        .l30-badge,
        .l30-issues-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 0.4rem;
            cursor: pointer;
            user-select: none;
            border: 1.5px solid;
            background: #fff;
            white-space: nowrap;
            transition: box-shadow 0.15s;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            line-height: 1;
            text-align: center;
            min-width: 0;
        }

        .l30-badge {
            border-color: #e05252;
            color: #c0392b;
        }

        .l30-badge:hover {
            box-shadow: 0 2px 8px rgba(224, 82, 82, .2);
        }

        /* All-time loss: solid red so it stands apart from the L30 badge. Not clickable. */
        .l30-badge.alltime-loss-badge {
            background: #dc3545;
            border-color: #b02a37;
            color: #fff;
            cursor: default;
        }

        .l30-issues-badge {
            border-color: #4a9e6b;
            color: #27693e;
        }

        .l30-issues-badge:hover {
            box-shadow: 0 2px 8px rgba(74, 158, 107, .2);
        }

        #l30-sparkline-container,
        #l30-issues-sparkline-container {
            display: none;
        }

        /* ── Period filter pills ──────────────────────────────────── */
        .l30-period-pills {
            display: none;
        }

        .l30-period-pill {
            display: none;
        }

        /* Toolbar: full width; primary (buttons) left, secondary (badges) uses remaining space */
        .issues-toolbar-header .issues-toolbar-actions {
            width: 100%;
        }

        .issues-toolbar-header .issues-toolbar-actions-primary {
            flex: 0 1 auto;
        }

        .issues-toolbar-header .issues-toolbar-actions-secondary {
            flex: 1 1 auto;
            min-width: 0;
            justify-content: flex-end;
        }

        @media (min-width: 1200px) {
            .issues-toolbar-header .issues-toolbar-actions-secondary--claims {
                justify-content: space-between;
            }

            .carrier-claims-summary-wrap.carrier-claims-summary--fill {
                display: flex !important;
                flex-wrap: nowrap;
                flex: 1 1 auto;
                align-items: stretch;
                gap: 0.6rem !important;
                min-width: 0;
                margin-inline-end: 0 !important;
            }

            .carrier-claims-summary-wrap.carrier-claims-summary--fill .carrier-claims-summary-badge {
                flex: 1 1 0;
                min-width: 0;
                max-width: none;
                text-align: center;
            }

            .carrier-claims-summary-wrap.carrier-claims-summary--fill .carrier-claims-summary-line,
            .carrier-claims-summary-wrap.carrier-claims-summary--fill .fw-semibold {
                text-align: center;
            }
        }

        .issues-toolbar-header .issues-toolbar-actions .btn {
            white-space: nowrap;
        }

        .issues-toolbar-header .issues-toolbar-actions .l30-badge,
        .issues-toolbar-header .issues-toolbar-actions .l30-issues-badge {
            max-width: 100%;
        }

        .issues-toolbar-header .issues-toolbar-actions #dept-filter-select,
        .issues-toolbar-header .issues-toolbar-actions #carrier-filter-select,
        .issues-toolbar-header .issues-toolbar-actions #claimable-filter-select,
        .issues-toolbar-header .issues-toolbar-actions #claim-filed-filter-select,
        .issues-toolbar-header .issues-toolbar-actions #claim-received-filter-select {
            width: auto;
            max-width: min(220px, 100%);
            min-width: 8rem;
        }

        .issues-toolbar-dates {
            flex: 0 0 auto;
        }

        .issues-toolbar-dates .form-control {
            width: 9.25rem;
        }

        /* ── Quick-search input (Carrier Claims and similar pages) ───── */
        .issues-toolbar-search {
            flex: 1 1 220px;
            min-width: 200px;
            max-width: 360px;
        }

        .issues-toolbar-search .input-group-text {
            background: #fff;
            border-right: 0;
            color: #6c757d;
        }

        .issues-toolbar-search .form-control {
            border-left: 0;
        }

        .issues-toolbar-search .form-control:focus {
            box-shadow: none;
            border-color: #ced4da;
        }

        .issues-toolbar-search .input-group:focus-within {
            box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.15);
            border-radius: 0.25rem;
        }

        .carrier-claims-summary-wrap {
            gap: 0.42rem 0.6rem !important;
        }

        .carrier-claims-summary-badge {
            padding: 0.42rem 0.78rem;
            font-weight: normal;
            line-height: 1.35;
            border: 1px solid rgba(0, 0, 0, 0.08);
            max-width: 100%;
            /* Bootstrap .badge sets light text; force readable dark text on pastel backgrounds */
            --bs-badge-color: #212529;
        }

        .carrier-claims-summary--notfiled {
            background: #fdecea !important;
            color: #842029 !important;
            border-color: #f5c2c7;
            --bs-badge-color: #842029;
        }

        .carrier-claims-summary--incentive {
            background: #fff3d6 !important;
            color: #7a4d00 !important;
            border-color: #ffd98a;
            --bs-badge-color: #7a4d00;
        }
        .missing-count {
            display: block;
            width: fit-content;
            min-width: 20px;
            margin: 3px auto 0;
            padding: 0 7px;
            border-radius: 999px;
            background: #dc3545;
            color: #fff;
            font-size: 0.66rem;
            font-weight: 800;
            line-height: 1.5;
            letter-spacing: 0;
            text-transform: none;
        }
        .missing-mark {
            display: inline-block;
            min-width: 22px;
            padding: 0 8px;
            border-radius: 8px;
            background: #ffe3e8;
            color: #dc3545;
            font-weight: 800;
            line-height: 1.5;
        }
        .incentive-history-dot {
            display: inline-block;
            width: 11px;
            height: 11px;
            padding: 0;
            margin-left: 4px;
            border-radius: 50%;
            border: 2px solid #fff;
            background: #adb5bd;
            box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.15);
            cursor: pointer;
            vertical-align: middle;
        }
        .incentive-history-dot.has-history { background: #7c5cff; }
        .incentive-history-dot:hover { transform: scale(1.25); }
        .incentive-history-panel {
            position: fixed;
            z-index: 2000;
            width: 280px;
            max-height: 320px;
            overflow: auto;
            padding: 10px 12px;
            background: #fff;
            border: 1px solid #e5e0ff;
            border-radius: 16px;
            box-shadow: 0 18px 40px -16px rgba(60, 40, 140, 0.45);
            font-size: 12.5px;
            color: #1d1b3a;
        }
        .incentive-history-panel .ihp-title { font-weight: 800; margin-bottom: 2px; }
        .incentive-history-panel .ihp-sub { color: #6f6b8d; font-size: 11px; margin-bottom: 8px; }
        .incentive-history-panel .ihp-row { display: flex; justify-content: space-between; gap: 8px; padding: 5px 0; border-top: 1px dashed #ece7ff; }
        .incentive-history-panel .ihp-row b { color: #05694b; }
        .incentive-history-panel .ihp-empty { color: #6f6b8d; padding: 6px 0; }
        .carrier-claims-summary--filed {
            background: #e7f5ff !important;
            color: #0c5460 !important;
            border-color: #b8daff;
            --bs-badge-color: #0c5460;
        }

        .carrier-claims-summary--pending {
            background: #fff8e6 !important;
            color: #856404 !important;
            border-color: #ffeeba;
            --bs-badge-color: #856404;
        }

        .carrier-claims-summary--received {
            background: #e8f5e9 !important;
            color: #1e4620 !important;
            border-color: #c3e6cb;
            --bs-badge-color: #1e4620;
        }

        .carrier-claims-summary-badge .carrier-claims-summary-line,
        .carrier-claims-summary-badge .fw-semibold {
            color: inherit !important;
        }

        .carrier-claims-summary-line {
            font-size: 0.96rem;
            font-variant-numeric: tabular-nums;
        }

        .carrier-claims-summary-badge .fw-semibold.small {
            font-size: 1.05rem;
        }

        .issues-toolbar-actions-secondary #hold_issue_total_count {
            font-size: 1.05rem;
            padding: 0.42rem 0.65rem;
        }

        /* toolbarOneLine: every toolbar control on one scrolling row. */
        .issues-toolbar--oneline {
            overflow-x: auto;
            padding-top: 0.4rem !important;
            padding-bottom: 0.4rem !important;
        }
        .issues-toolbar--oneline .row,
        .issues-toolbar--oneline .issues-toolbar-actions,
        .issues-toolbar--oneline .issues-toolbar-actions-primary,
        .issues-toolbar--oneline .issues-toolbar-actions-secondary,
        .issues-toolbar--oneline .issues-toolbar-dates {
            flex-wrap: nowrap !important;
        }

        .issues-toolbar--oneline .issues-toolbar-actions {
            flex-direction: row !important;
            align-items: center !important;
            gap: 0.4rem !important;
        }

        .issues-toolbar--oneline .issues-toolbar-actions-primary,
        .issues-toolbar--oneline .issues-toolbar-actions-secondary {
            gap: 0.35rem !important;
        }

        .issues-toolbar--oneline .issues-toolbar-actions-primary {
            flex: 0 0 auto;
        }

        .issues-toolbar--oneline .issues-toolbar-actions-secondary {
            flex: 0 0 auto;
            min-width: max-content;
            justify-content: flex-start;
        }

        .issues-toolbar--oneline .carrier-claims-summary-wrap.carrier-claims-summary--fill {
            display: flex !important;
            flex: 0 0 auto !important;
            flex-wrap: nowrap !important;
            min-width: max-content;
            width: auto;
            align-items: center;
            gap: 0.35rem !important;
        }

        .issues-toolbar--oneline .carrier-claims-summary-wrap.carrier-claims-summary--fill .carrier-claims-summary-badge {
            flex: 0 0 auto !important;
            min-width: max-content;
            max-width: none;
            padding: 0.2rem 0.55rem;
            white-space: nowrap !important;
            line-height: 1.2;
            text-align: center;
        }

        .issues-toolbar--oneline .carrier-claims-summary-badge .d-block {
            display: inline !important;
        }

        .issues-toolbar--oneline .carrier-claims-summary-badge .fw-semibold.small {
            font-size: 0.72rem;
        }

        .issues-toolbar--oneline .carrier-claims-summary-badge .fw-semibold.small::after {
            content: ' ';
        }

        .issues-toolbar--oneline .carrier-claims-summary-line {
            font-size: 0.78rem;
        }

        .issues-toolbar--oneline .issues-toolbar-actions .form-select,
        .issues-toolbar--oneline .issues-toolbar-actions #carrier-filter-select,
        .issues-toolbar--oneline .issues-toolbar-actions #claimable-filter-select,
        .issues-toolbar--oneline .issues-toolbar-actions #claim-filed-filter-select,
        .issues-toolbar--oneline .issues-toolbar-actions #claim-received-filter-select {
            min-width: 0;
            width: auto;
            max-width: 130px;
            font-size: 0.75rem;
            padding-left: 0.4rem;
            padding-right: 1.5rem;
        }

        .issues-toolbar--oneline .issues-toolbar-search {
            flex: 0 1 150px;
            min-width: 110px;
            max-width: 170px;
        }

        .issues-toolbar--oneline .l30-badge,
        .issues-toolbar--oneline .l30-issues-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.45rem;
            white-space: nowrap;
        }

        .issues-toolbar--oneline #hold_issue_total_count {
            font-size: 0.85rem !important;
            padding: 0.3rem 0.5rem !important;
        }
        .orders-hold-scroll--oneline {
            max-height: calc(100vh - 170px);
        }

        /* toolbarTwoRows: buttons, loss badges, and filters on row 1. Search and claim totals on row 2. */
        .issues-toolbar--tworows {
            padding-top: 0.4rem !important;
            padding-bottom: 0.4rem !important;
        }
        .issues-toolbar--tworows .issues-toolbar-actions {
            display: flex !important;
            flex-direction: column !important;
            flex-wrap: nowrap !important;
            align-items: stretch !important;
            gap: 6px !important;
        }
        .issues-toolbar--tworows .issues-toolbar-actions-primary,
        .issues-toolbar--tworows .issues-toolbar-row2 {
            display: flex !important;
            flex-direction: row !important;
            flex-wrap: nowrap !important;
            align-items: center !important;
            gap: 6px !important;
            overflow-x: auto;
        }
        .issues-toolbar--tworows .issues-toolbar-actions .form-select,
        .issues-toolbar--tworows .issues-toolbar-search {
            height: 31px;
            font-size: 12px;
        }
        .issues-toolbar--tworows .issues-toolbar-actions .form-select {
            width: auto;
            max-width: 132px;
            flex: 0 0 auto;
        }
        .issues-toolbar--tworows .issues-toolbar-search {
            flex: 0 1 180px;
            min-width: 140px;
            max-width: 220px;
        }
        .issues-toolbar--tworows .issues-toolbar-actions-secondary {
            flex: 0 0 auto !important;
            min-width: max-content;
            justify-content: flex-start !important;
        }
        .issues-toolbar--tworows .carrier-claims-summary-wrap.carrier-claims-summary--fill {
            display: flex !important;
            flex: 0 0 auto !important;
            flex-wrap: nowrap !important;
            min-width: max-content;
            width: auto;
            align-items: center;
            gap: 0.35rem !important;
        }
        .issues-toolbar--tworows .carrier-claims-summary-wrap.carrier-claims-summary--fill .carrier-claims-summary-badge {
            flex: 0 0 auto !important;
            min-width: max-content;
            max-width: none;
            padding: 0.2rem 0.55rem;
            white-space: nowrap !important;
            line-height: 1.2;
        }
        .issues-toolbar--tworows .carrier-claims-summary-badge .d-block {
            display: inline !important;
        }
        .issues-toolbar--tworows .carrier-claims-summary-badge .fw-semibold.small::after {
            content: ' ';
        }
        .orders-hold-scroll--tworows {
            max-height: calc(100vh - 200px);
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

        /* Metric history modals — full width (theme uses --tz-modal-width / --tz-modal-margin) */
        #l30LossModal.modal,
        #l30IssuesModal.modal {
            --tz-modal-width: 100%;
            --tz-modal-margin: 0.5rem 0;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        #l30LossModal .modal-dialog,
        #l30IssuesModal .modal-dialog {
            width: 100% !important;
            max-width: none !important;
            margin: 0.5rem 0 0 0 !important;
        }
        #l30LossModal .modal-content,
        #l30IssuesModal .modal-content {
            border-radius: 0;
            width: 100%;
            max-width: 100%;
        }
        @if ($genzUi ?? false)
        /* ====================================================================
           GEN-Z UI (opt-in via $genzUi). Everything is scoped to body.genz-ui
           so other boards are untouched. Soft gradients, glass cards, big
           radii, pill buttons, pastel chips, bouncy hovers.
           ==================================================================== */
        body.genz-ui {
            --gz-violet: #7c5cff;
            --gz-violet-2: #a78bfa;
            --gz-pink: #ff5fa2;
            --gz-mint: #1fd3a0;
            --gz-sun: #ffc94d;
            --gz-sky: #4cc9f0;
            --gz-ink: #1d1b3a;
            --gz-muted: #6f6b8d;
            --gz-line: #ece7ff;
            --gz-glass: rgba(255, 255, 255, 0.82);
            --gz-shadow: 0 10px 30px -12px rgba(124, 92, 255, 0.35);
            font-family: 'Plus Jakarta Sans', 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif;
            color: var(--gz-ink);
            background: linear-gradient(135deg, #f1ecff 0%, #ffeef6 48%, #e6fbf3 100%) fixed !important;
        }
        body.genz-ui .content-page,
        body.genz-ui .content,
        body.genz-ui #wrapper,
        body.genz-ui .wrapper {
            background: transparent !important;
        }

        /* page title */
        body.genz-ui .page-title-box .page-title {
            font-weight: 800;
            letter-spacing: -0.02em;
            background: linear-gradient(90deg, var(--gz-violet), var(--gz-pink));
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        body.genz-ui .page-title-box .breadcrumb-item a { color: var(--gz-muted); }
        body.genz-ui .page-title-box .breadcrumb-item.active { color: var(--gz-violet); font-weight: 700; }

        /* cards */
        body.genz-ui .card {
            border: 1px solid rgba(255, 255, 255, 0.9);
            border-radius: 24px;
            background: var(--gz-glass);
            -webkit-backdrop-filter: blur(14px);
            backdrop-filter: blur(14px);
            box-shadow: var(--gz-shadow);
            overflow: hidden;
        }
        body.genz-ui .card-header {
            background: transparent;
            border-bottom: 1px dashed var(--gz-line) !important;
        }

        /* buttons (toolbar + modals) */
        body.genz-ui .issues-toolbar-header .btn,
        body.genz-ui .modal .btn {
            border-radius: 999px;
            font-weight: 700;
            border-width: 0;
            transition: transform .15s ease, box-shadow .15s ease, filter .15s ease;
        }
        body.genz-ui .issues-toolbar-header .btn:hover,
        body.genz-ui .modal .btn:hover {
            transform: translateY(-2px) scale(1.04);
            filter: saturate(1.15);
        }
        body.genz-ui .issues-toolbar-header .btn:active,
        body.genz-ui .modal .btn:active { transform: scale(.96); }
        body.genz-ui .issues-toolbar-header .btn-primary,
        body.genz-ui .modal .btn-primary {
            background: linear-gradient(135deg, var(--gz-violet), var(--gz-pink));
            color: #fff;
            box-shadow: 0 8px 18px -8px rgba(255, 95, 162, 0.7);
        }
        body.genz-ui .issues-toolbar-header .btn-success,
        body.genz-ui .modal .btn-success {
            background: linear-gradient(135deg, var(--gz-mint), #7be495);
            color: #053b2c;
            box-shadow: 0 8px 18px -8px rgba(31, 211, 160, 0.7);
        }
        body.genz-ui .issues-toolbar-header .btn-warning {
            background: linear-gradient(135deg, var(--gz-sun), #ff9f6b);
            color: #4a2a00;
        }
        body.genz-ui .issues-toolbar-header .btn-outline-secondary,
        body.genz-ui .issues-toolbar-header .btn-outline-info,
        body.genz-ui .modal .btn-secondary,
        body.genz-ui .modal .btn-light,
        body.genz-ui .modal .btn-outline-secondary {
            background: #f3efff;
            color: var(--gz-violet);
            box-shadow: inset 0 0 0 1.5px var(--gz-line);
        }
        body.genz-ui .modal .btn-danger,
        body.genz-ui .modal .btn-outline-danger {
            background: #ffe6ee;
            color: #d61f5a;
        }

        /* inputs */
        body.genz-ui .form-control,
        body.genz-ui .form-select,
        body.genz-ui .input-group-text {
            border: 1.5px solid var(--gz-line);
            border-radius: 14px;
            background-color: #fff;
            color: var(--gz-ink);
            transition: box-shadow .15s ease, border-color .15s ease;
        }
        body.genz-ui .form-control:focus,
        body.genz-ui .form-select:focus {
            border-color: var(--gz-violet-2);
            box-shadow: 0 0 0 4px rgba(124, 92, 255, 0.16);
        }
        body.genz-ui .issues-toolbar-search .input-group { border-radius: 999px; overflow: hidden; }
        body.genz-ui .issues-toolbar-search .input-group-text { border-radius: 999px 0 0 999px; background: #f3efff; color: var(--gz-violet); }
        body.genz-ui .issues-toolbar-search .form-control { border-radius: 0 999px 999px 0; }
        body.genz-ui .issues-toolbar-header .form-select { border-radius: 999px; font-weight: 600; }
        body.genz-ui .form-label { font-weight: 700; font-size: 0.8rem; color: var(--gz-ink); letter-spacing: .01em; }

        /* chips: loss badges + claims summary */
        body.genz-ui .l30-badge,
        body.genz-ui .l30-issues-badge {
            border: 0 !important;
            border-radius: 999px !important;
            font-weight: 800;
            box-shadow: 0 8px 18px -10px rgba(0, 0, 0, 0.35);
            transition: transform .15s ease;
        }
        body.genz-ui .l30-badge:hover,
        body.genz-ui .l30-issues-badge:hover { transform: translateY(-2px) scale(1.04); }
        body.genz-ui .l30-badge.alltime-loss-badge {
            background: linear-gradient(135deg, #ff4d6d, #ff8fa3) !important;
            color: #fff !important;
        }
        body.genz-ui .carrier-claims-summary-badge {
            border: 0 !important;
            border-radius: 18px !important;
            padding: 0.4rem 0.8rem !important;
            box-shadow: 0 8px 18px -12px rgba(29, 27, 58, 0.45);
            transition: transform .15s ease;
        }
        body.genz-ui .carrier-claims-summary-badge:hover { transform: translateY(-2px); }
        body.genz-ui .carrier-claims-summary--notfiled { background: linear-gradient(135deg, #ffe0e8, #ffd0dc) !important; color: #b3123f !important; }
        body.genz-ui .carrier-claims-summary--incentive { background: linear-gradient(135deg, #ffe9b8, #ffd0a0) !important; color: #7a3d00 !important; }
        body.genz-ui .incentive-history-panel { border-radius: 20px; border: 1px solid rgba(255,255,255,.9); box-shadow: 0 24px 50px -20px rgba(124,92,255,.55); }
        body.genz-ui .carrier-claims-summary--filed { background: linear-gradient(135deg, #dcd4ff, #e9e4ff) !important; color: #4a2fc9 !important; }
        body.genz-ui .carrier-claims-summary--pending { background: linear-gradient(135deg, #fff1c4, #ffe29a) !important; color: #7a4d00 !important; }
        body.genz-ui .carrier-claims-summary--received { background: linear-gradient(135deg, #c9f7e6, #a6f0d0) !important; color: #05694b !important; }
        body.genz-ui .carrier-claims-summary-badge .fw-semibold.small {
            text-transform: uppercase;
            letter-spacing: .06em;
            font-size: .62rem !important;
        }
        body.genz-ui #hold_issue_total_count { border-radius: 999px; background: #f3efff !important; color: var(--gz-violet) !important; font-weight: 800; }

        /* table */
        body.genz-ui .table-responsive { border-radius: 0 0 24px 24px; }
        body.genz-ui .orders-hold-table {
            --bs-table-striped-bg: rgba(124, 92, 255, 0.035);
            --bs-table-hover-bg: rgba(124, 92, 255, 0.09);
            border: 0;
            font-size: 12.5px;
        }
        body.genz-ui .orders-hold-table th,
        body.genz-ui .orders-hold-table td {
            border: 0;
            border-bottom: 1px solid var(--gz-line);
        }
        body.genz-ui .orders-hold-table thead th {
            background: linear-gradient(180deg, #f5f1ff, #ece6ff) !important;
            color: var(--gz-violet);
            font-size: 0.68rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .07em;
            border-bottom: 2px solid #ddd3ff;
        }
        body.genz-ui .orders-hold-table tbody tr { transition: background-color .12s ease; }
        body.genz-ui .orders-hold-table tbody td { color: var(--gz-ink); }
        body.genz-ui .orders-hold-table .qc-frozen-right { background-color: #fff; }
        body.genz-ui .orders-hold-table thead .qc-frozen-right { background: #ece6ff !important; }
        body.genz-ui .orders-hold-table tbody tr:hover .qc-frozen-right { background-color: #f1ecff; }
        body.genz-ui .sku-thumb,
        body.genz-ui .sku-thumb-placeholder { border-radius: 12px; border: 2px solid #fff; box-shadow: 0 6px 14px -8px rgba(29, 27, 58, 0.5); }
        body.genz-ui .mkt-logo-img,
        body.genz-ui .carrier-logo-img { filter: drop-shadow(0 2px 3px rgba(29, 27, 58, 0.12)); transition: transform .15s ease; }
        body.genz-ui .orders-hold-table tbody tr:hover .mkt-logo-img,
        body.genz-ui .orders-hold-table tbody tr:hover .carrier-logo-img { transform: scale(1.12); }
        body.genz-ui .claimable-dot,
        body.genz-ui .claim-filed-dot,
        body.genz-ui .claim-received-dot,
        body.genz-ui .tracking-dot-mark { box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.9), 0 3px 8px -2px rgba(29, 27, 58, 0.35); }
        body.genz-ui .qc-row-history-btn { transition: transform .15s ease; }
        body.genz-ui .qc-row-history-btn:hover { transform: scale(1.25) rotate(-8deg); }

        /* modals */
        body.genz-ui .modal-backdrop.show { opacity: 1; background: rgba(29, 27, 58, 0.38); -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); }
        body.genz-ui .modal-content {
            border: 1px solid rgba(255, 255, 255, 0.9) !important;
            border-radius: 28px !important;
            background: rgba(255, 255, 255, 0.94) !important;
            -webkit-backdrop-filter: blur(18px);
            backdrop-filter: blur(18px);
            box-shadow: 0 30px 70px -25px rgba(124, 92, 255, 0.55) !important;
            overflow: hidden;
        }
        body.genz-ui #ordersOnHoldIssueModal .modal-content { background: rgba(255, 255, 255, 0.96) !important; }
        body.genz-ui .modal-header {
            border-bottom: 0;
            padding: 1.1rem 1.4rem;
            background: linear-gradient(135deg, #f1ecff, #ffeaf4);
        }
        body.genz-ui .modal-title { font-weight: 800; letter-spacing: -0.01em; color: var(--gz-ink); }
        body.genz-ui .modal-header .btn-close { background-color: #fff; border-radius: 999px; opacity: 1; padding: .55rem; box-shadow: 0 4px 10px -4px rgba(29, 27, 58, .35); }
        body.genz-ui .modal-body { padding: 1.25rem 1.4rem; }
        body.genz-ui .modal-footer { border-top: 1px dashed var(--gz-line); background: rgba(247, 244, 255, 0.7); }
        body.genz-ui #ordersOnHoldIssueModal .modal-body::-webkit-scrollbar-thumb { background-color: var(--gz-violet-2); border-radius: 999px; }
        body.genz-ui #ordersOnHoldIssueModal .modal-body::-webkit-scrollbar-track { background: #f3efff; border-radius: 999px; }
        body.genz-ui #ordersOnHoldIssueModal .modal-body { scrollbar-color: var(--gz-violet-2) #f3efff; }
        body.genz-ui #rowHistoryModal .ai-history-table-wrap { border-radius: 18px; border-color: var(--gz-line); }
        body.genz-ui #rowHistoryModal table.ai-history-table thead th { background: #f1ecff; color: var(--gz-violet); }
        body.genz-ui #rowHistoryModal .ai-history-badge { box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .04); }

        /* soft scrollbars on the table */
        body.genz-ui .table-responsive { scrollbar-color: var(--gz-violet-2) transparent; }
        body.genz-ui .table-responsive::-webkit-scrollbar { height: 10px; }
        body.genz-ui .table-responsive::-webkit-scrollbar-thumb { background: var(--gz-violet-2); border-radius: 999px; }

        @media (prefers-reduced-motion: reduce) {
            body.genz-ui *, body.genz-ui *::before, body.genz-ui *::after { transition: none !important; animation: none !important; }
        }
        @endif        @if (!empty($showMonthlyReport))
            @include('partials.issue-board-report', ['ibrPart' => 'css', 'ibrDepts' => $monthlyReportDepts ?? []])
        @endif
    </style>
@endsection

@section('content')
    @if ($genzUi ?? false)
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <script>document.body.classList.add('genz-ui');</script>
    @endif
    @if (!empty($sopUrl ?? null))
        @push('page-title-after')
            <a href="{{ $sopUrl }}" target="_blank" rel="noopener noreferrer" title="Open SOP" aria-label="Open SOP"
                style="display:inline-flex;align-items:center;justify-content:center;line-height:1;text-decoration:none;">
                <img src="{{ asset('assets/images/task-sop-icon.png') }}" alt="SOP" style="width:36px;height:36px;display:block;">
            </a>
        @endpush
    @endif
    @include('layouts.shared.page-title', [
        'page_title' => $pageTitle ?? 'QC PKG issues',
        'sub_title' => 'Customer Care',
    ])

    <div class="row">
        <div class="col-12">
            @if (!($hideIntroBanner ?? false))
                <div class="card">
                    <div class="card-body">
                        <p class="text-muted mb-0">
                            {{ $introText ?? 'Use Add QC & Packing Issue to record SKU issues. SKU lookup auto-fills Parent and available QTY.' }}
                        </p>
                    </div>
                </div>
            @endif

            <div class="card mt-3">
                <div class="card-header issues-toolbar-header @if ($toolbarTwoRows ?? false) issues-toolbar--tworows @elseif ($toolbarOneLine ?? false) issues-toolbar--oneline @endif py-2 border-bottom">
                    <div class="row g-2 g-md-3 align-items-center">
                        @if (($recordsTitle ?? null) !== '')
                            <div class="col-12 col-xl-auto">
                                <h5 class="mb-0">{{ $recordsTitle ?? 'QC And Packing Records' }}</h5>
                            </div>
                        @endif
                        <div class="col-12 @if (($recordsTitle ?? null) !== '') col-xl @else col-xl-12 @endif">
                            <div
                                class="issues-toolbar-actions d-flex flex-column flex-xl-row flex-wrap align-items-stretch align-items-xl-center gap-2 gap-xl-3">
                                <div class="issues-toolbar-actions-primary d-flex flex-wrap align-items-center gap-2">
                                    @if ($rowCountLeft ?? false)
                                        {{-- Row count at the far left of the toolbar (rowCountLeft). --}}
                                        <span class="badge bg-light text-dark align-self-center flex-shrink-0"
                                            id="hold_issue_total_count" title="Rows" style="font-size:1.05rem;padding:.42rem .65rem;">0</span>
                                    @endif
                                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" @if ($iconOnlyToolbarButtons ?? false) title="{{ $addIssueButtonText ?? 'Add issue' }}" aria-label="{{ $addIssueButtonText ?? 'Add issue' }}" @endif
                                        data-bs-target="#ordersOnHoldIssueModal">
                                        <i class="bi bi-plus-lg @if (!($iconOnlyToolbarButtons ?? false)) me-1 @endif"></i>
                                        @if (!($iconOnlyToolbarButtons ?? false)){{ $addIssueButtonText ?? 'Add QC & Packing Issue' }}@endif
                                    </button>
                                    @if (!($hideHistoryButton ?? false))
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnShowHistory" @if ($iconOnlyToolbarButtons ?? false) title="History" aria-label="History" @endif>
                                        <i class="bi bi-clock-history @if (!($iconOnlyToolbarButtons ?? false)) me-1 @endif"></i>@if (!($iconOnlyToolbarButtons ?? false)) History @endif
                                    </button>
                                    @endif
                                    @if (!empty($showMonthlyReport))
                                        <button type="button" class="btn btn-warning btn-sm" id="ibr-btn-month">
                                            <i class="bi bi-graph-up me-1"></i> Monthly Report &amp; Graph
                                        </button>
                                    @endif
                                    <button type="button" class="btn btn-success btn-sm" id="btnExportCsv" @if ($iconOnlyToolbarButtons ?? false) title="Export CSV" aria-label="Export CSV" @endif>
                                        <i class="bi bi-file-earmark-spreadsheet @if (!($iconOnlyToolbarButtons ?? false)) me-1 @endif"></i>@if (!($iconOnlyToolbarButtons ?? false)) Export CSV @endif
                                    </button>
                                    @if (empty($hideImportCsv))
                                        <button type="button" class="btn btn-outline-info btn-sm" id="btnImportCsv" @if ($iconOnlyToolbarButtons ?? false) title="Import CSV" aria-label="Import CSV" @endif>
                                            <i class="bi bi-upload @if (!($iconOnlyToolbarButtons ?? false)) me-1 @endif"></i>@if (!($iconOnlyToolbarButtons ?? false)) Import CSV @endif
                                        </button>
                                    @endif
                                    @if ($showDispatchExtras ?? false)
                                        <div id="alltime-loss-badge" class="l30-badge alltime-loss-badge"
                                            title="All-time loss: Amazon price × qty of every issue on this board (ignores the filters)">
                                            <i class="bi bi-graph-down-arrow"></i>
                                            All time: <span id="alltime-loss-total">…</span>
                                        </div>
                                        <div id="l30-loss-badge" class="l30-badge" role="button" data-bs-toggle="modal"
                                            data-bs-target="#l30LossModal" title="Last 30 Days Loss — click for detail">
                                            <i class="bi bi-graph-down-arrow"></i>
                                            L30 Loss: <span id="l30-badge-total">…</span>
                                        </div>
                                        <div id="l30-issues-badge" class="l30-issues-badge" role="button"
                                            data-bs-toggle="modal" data-bs-target="#l30IssuesModal"
                                            title="Last 30 Days Issues — click for detail">
                                            <i class="bi bi-exclamation-circle"></i>
                                            <span id="l30-issues-badge-label">L30</span> Issues: <span
                                                id="l30-issues-badge-total">…</span>
                                        </div>
                                    @endif
                                    @if ($showDispatchExtras ?? false)
                                        @if (!($hideDepartmentColumnAndFilter ?? false))
                                            @if (!empty($lockedDepartment ?? null))
                                                <span class="text-muted small text-nowrap">Dept:
                                                    <strong>{{ $lockedDepartment }}</strong></span>
                                            @else
                                                <select id="dept-filter-select" class="form-select form-select-sm">
                                                    <option value="">All Departments</option>
                                                </select>
                                            @endif
                                        @endif
                                    @endif
                                    @if ($showCarrierColumn ?? false)
                                        <select id="carrier-filter-select" class="form-select form-select-sm"
                                            aria-label="Filter by carrier" title="Filter by carrier">
                                            <option value="">All Carriers</option>
                                        </select>
                                    @endif
                                    @if ($showClaimableColumn ?? false)
                                        <select id="claimable-filter-select" class="form-select form-select-sm"
                                            data-claim-dot-filter="claimable"
                                            aria-label="Filter claimable green or red"
                                            title="Filter Claimable: green or red">
                                            <option value="">Claimable: All</option>
                                            <option value="green">Claimable: Green</option>
                                            <option value="red">Claimable: Red</option>
                                        </select>
                                    @endif
                                    @if ($showClaimFiledColumn ?? false)
                                        <select id="claim-filed-filter-select" class="form-select form-select-sm"
                                            data-claim-dot-filter="claim_filed"
                                            aria-label="Filter claim filed green or red"
                                            title="Filter Claim Filed: green or red">
                                            <option value="">Filed: All</option>
                                            <option value="green">Filed: Green</option>
                                            <option value="red">Filed: Red</option>
                                        </select>
                                    @endif
                                    @if ($showClaimReceivedColumn ?? false)
                                        <select id="claim-received-filter-select" class="form-select form-select-sm"
                                            data-claim-dot-filter="claim_received"
                                            aria-label="Filter claim received green or red"
                                            title="Filter Claim Recd: green or red">
                                            <option value="">Recd: All</option>
                                            <option value="green">Recd: Green</option>
                                            <option value="red">Recd: Red</option>
                                        </select>
                                    @endif
                                    @if ($showDateRangeFilter ?? false)
                                        <div class="issues-toolbar-dates d-flex flex-wrap align-items-center gap-1"
                                            title="Filter by created date">
                                            @if ($showPeriodFilter ?? false)
                                                <select id="issues-period-select" class="form-select form-select-sm"
                                                    style="width:auto" aria-label="Period" title="Period">
                                                    <option value="30">L30</option>
                                                    <option value="60">L60</option>
                                                    <option value="90">L90</option>
                                                    <option value="all">All time</option>
                                                    <option value="custom" hidden>Custom</option>
                                                </select>
                                            @endif
                                            {{-- hideDateInputs: the L30/L60/L90 picker drives the dates; the inputs stay in the DOM (hidden) for the filter code. --}}
                                            <div class="d-flex align-items-center gap-1 @if ($hideDateInputs ?? false) d-none @endif">
                                            <label class="small text-muted mb-0 text-nowrap"
                                                for="issues-date-from">From</label>
                                            <input type="date" id="issues-date-from"
                                                class="form-control form-control-sm" aria-label="From date">
                                            <label class="small text-muted mb-0 text-nowrap"
                                                for="issues-date-to">Till</label>
                                            <input type="date" id="issues-date-to"
                                                class="form-control form-control-sm" aria-label="Till date">
                                            <button type="button" class="btn btn-outline-secondary btn-sm px-2"
                                                id="issues-date-clear" title="Clear date filter"
                                                aria-label="Clear date filter">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                                @if ($toolbarTwoRows ?? false)
                                    <div class="issues-toolbar-row2">
                                @endif
                                {{-- Search bar defaults to ON for every page that includes this
                                     template (c-care issues, label issues, listing issues, other
                                     issues, dispatch, dispatch issues, qc-and-packing direct, …).
                                     A wrapper can opt out by passing showSearchBar => false. --}}
                                @if ($showSearchBar ?? true)
                                    <div class="issues-toolbar-search">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text" id="issues-search-icon">
                                                <i class="bi bi-search"></i>
                                            </span>
                                            <input type="search" id="issues-search-input"
                                                class="form-control"
                                                placeholder="{{ $searchBarPlaceholder ?? 'Search SKU, order, tracking, carrier…' }}"
                                                aria-label="Search records" aria-describedby="issues-search-icon"
                                                autocomplete="off">
                                        </div>
                                    </div>
                                @endif
                                <div
                                    class="issues-toolbar-actions-secondary d-flex flex-wrap align-items-center gap-2 ms-xl-auto flex-xl-grow-1 min-w-0 @if ($showClaimsSummaryBadges ?? false) issues-toolbar-actions-secondary--claims @endif">
                                    @if ($showClaimsSummaryBadges ?? false)
                                        <div
                                            class="d-flex flex-wrap align-items-stretch gap-2 carrier-claims-summary-wrap carrier-claims-summary--fill flex-grow-1">
                                            <span
                                                class="badge carrier-claims-summary-badge carrier-claims-summary--notfiled text-wrap text-start claims-badge-click"
                                                role="button" tabindex="0" data-claims-badge="notfiled"
                                                title="Claimable cases whose claim is not filed yet (non-claimable cases are not counted). Click to see them.">
                                                <span class="d-block fw-semibold small">Not Filed</span>
                                                <span class="d-block carrier-claims-summary-line"><span
                                                        id="carrierClaimsNotFiledCount">0</span> · $<span
                                                        id="carrierClaimsNotFiledAmount">0</span></span>
                                            </span>
                                            <span
                                                class="badge carrier-claims-summary-badge carrier-claims-summary--filed text-wrap text-start claims-badge-click"
                                                role="button" tabindex="0" data-claims-badge="filed" title="Click to see the filed claims">
                                                <span class="d-block fw-semibold small">Claims Filed</span>
                                                <span class="d-block carrier-claims-summary-line"><span
                                                        id="carrierClaimsFiledCount">0</span> · $<span
                                                        id="carrierClaimsFiledAmount">0</span></span>
                                            </span>
                                            <span
                                                class="badge carrier-claims-summary-badge carrier-claims-summary--pending text-wrap text-start claims-badge-click"
                                                role="button" tabindex="0" data-claims-badge="pending" title="Click to see the claims filed and not received yet">
                                                <span class="d-block fw-semibold small">Pending Claims</span>
                                                <span class="d-block carrier-claims-summary-line"><span
                                                        id="carrierClaimsPendingCount">0</span> · $<span
                                                        id="carrierClaimsPendingAmount">0</span></span>
                                            </span>
                                            <span
                                                class="badge carrier-claims-summary-badge carrier-claims-summary--received text-wrap text-start claims-badge-click"
                                                role="button" tabindex="0" data-claims-badge="received"
                                                title="Claims received (history, by the day they were received). Click to see them.">
                                                <span class="d-block fw-semibold small">Claims Recd</span>
                                                <span class="d-block carrier-claims-summary-line"><span
                                                        id="carrierClaimsReceivedCount">0</span> · $<span
                                                        id="carrierClaimsReceivedAmount">0</span></span>
                                            </span>
                                            @if (!empty($incentiveHistoryUrl ?? null))
                                                <span
                                                    class="badge carrier-claims-summary-badge carrier-claims-summary--incentive text-wrap text-start claims-badge-click"
                                                    role="button" tabindex="0" id="carrierIncentiveBadge" data-claims-badge="incentive"
                                                    title="Incentive = claim received amount x 1, by the day the claim was received. Click to see who claimed and how much.">
                                                    <span class="d-block fw-semibold small">Incentive
                                                        <button type="button" class="incentive-history-dot" id="incentiveHistoryDot"
                                                            title="History: L30 received amount saved on the 1st of every month"
                                                            aria-label="Incentive history"></button></span>
                                                    <span class="d-block carrier-claims-summary-line">&#8377;<span
                                                            id="carrierIncentiveAmount">0</span></span>
                                                </span>
                                            @endif                                        </div>
                                    @endif
                                    @if (!($rowCountLeft ?? false))
                                        <span class="badge bg-light text-dark align-self-center flex-shrink-0"
                                            id="hold_issue_total_count">0</span>
                                    @endif
                                </div>
                                @if ($toolbarTwoRows ?? false)
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                @if ($showDispatchExtras ?? false)
                    <div id="dept-filter-bar" style="display:none;"></div>
                @endif
                <div class="card-body p-0">
                    <div class="table-responsive orders-hold-scroll @if ($toolbarOneLine ?? false) orders-hold-scroll--oneline @endif @if ($toolbarTwoRows ?? false) orders-hold-scroll--tworows @endif">
                        <table class="table table-striped table-hover table-sm mb-0 orders-hold-table{{ ($autofitTableColumns ?? false) ? ' orders-hold-table--autofit' : '' }}{{ ($skuColumnHalfWidth ?? false) ? ' orders-hold-table--sku-half' : '' }}{{ ($issueColumnNarrow ?? false) ? ' orders-hold-table--issue-narrow' : '' }}">
                            <thead class="table-light">
                                <tr>
                                    @if (!($hideIdColumn ?? false)) <th class="orders-hold-col-idx">#</th> @endif
                                    <th class="orders-hold-col-img"></th>
                                    <th class="orders-hold-col-sku">SKU</th>
                                    @if ($showDispatchExtras ?? false)
                                        <th class="orders-hold-col-action">Ord</th>
                                    @elseif($showOrderIdField ?? false)
                                        <th class="orders-hold-col-action">{{ $orderIdFieldLabel ?? 'Order ID' }}</th>
                                    @endif
                                    @if ($showLossColumn)
                                        <th class="orders-hold-loss-cell">Loss $</th>
                                    @endif
                                    <th class="orders-hold-col-qty">QTY</th>
                                    <th class="orders-hold-col-mp">MKT</th>
                                    <th
                                        class="orders-hold-col-what @if ($showDispatchExtras ?? false) dispatch-what-col @endif">
                                        Issue?</th>
                                    @if (!($hideActionColumn ?? false))
                                    <th
                                        class="orders-hold-col-action @if ($showDispatchExtras ?? false) dispatch-action-col @endif">
                                        Action</th>
                                    @endif
                                    @if (($showCarrierColumn ?? false) && ($carrierColumnAfterAction ?? false))
                                        <th class="orders-hold-col-carrier">Carrier</th>
                                    @endif
                                    @if ($showClaimTrackingColumn ?? false)
                                        <th class="orders-hold-col-action">Tracking</th>
                                    @endif
                                    @if ($showLabelDateColumn ?? false)
                                        <th class="orders-hold-col-action text-center" title="When the shipping label was created">Label<br>Date</th>
                                    @endif
                                    {{-- Read-only "view all column data" magnifier; opens a modal
                                         showing every relevant field for the row. --}}
                                    @if ($showDetailsColumn ?? false)
                                        <th class="orders-hold-col-action text-center">Details</th>
                                    @endif
                                    @if (($showRowHistoryColumn ?? false) && !($historyBeforeCreatedBy ?? false))
                                        <th class="orders-hold-col-action text-center">History</th>
                                    @endif
                                    {{-- Carrier column stays visible when $showCarrierColumn is set.
                                         Tracking / Track R / Img / Link can be hidden as a group
                                         via $hideCarrierTrackingMediaColumns (Carrier boards). --}}
                                    @if (($showCarrierColumn ?? false) && !($carrierColumnAfterAction ?? false))
                                        <th class="orders-hold-col-carrier">Carrier</th>
                                    @endif
                                    @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                                        <th class="orders-hold-col-action">Tracking</th>
                                    @endif
                                    @if (!($hideCarrierTrackingMediaColumns ?? false))
                                        <th class="orders-hold-col-action">Track R</th>
                                    @endif
                                    @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                                        <th class="orders-hold-col-action">Img 1</th>
                                        <th class="orders-hold-col-action">Img 2</th>
                                        <th class="orders-hold-col-action">Link</th>
                                    @endif
                                    @if ($createdAtColumnAfterTrack ?? false)
                                        @if (!($mergeCreatedAtIntoCreatedBy ?? false))
                                            <th class="orders-hold-col-created-at">Created At</th>
                                        @endif
                                        @if ($showClaimableColumn ?? false)
                                            <th class="orders-hold-col-claimable text-center claim-dot-filter-th"
                                                data-claim-dot-filter="claimable"
                                                title="Click to filter green or red">Claim<br>able<span
                                                    class="claim-dot-filter-hint" aria-hidden="true"></span></th>
                                        @endif
                                        @if (($showClaimableRemarkColumn ?? false) && !($claimableRemarkInModal ?? false))
                                            <th class="orders-hold-col-claimable-remark text-center"
                                                title="Why this case is not claimable (50 words max)">Notes</th>
                                        @endif
                                        @if ($showClaimFiledColumn ?? false)
                                            <th class="orders-hold-col-claim-filed text-center claim-dot-filter-th"
                                                data-claim-dot-filter="claim_filed"
                                                title="Click to filter green or red">Claim<br>Filed<span
                                                    class="claim-dot-filter-hint" aria-hidden="true"></span></th>
                                        @endif
                                        @if ($showAmpUsdColumn ?? false)
                                            <th class="orders-hold-col-amp-usd text-center">AMT<br>$</th>
                                        @endif
                                        @if ($showAmtRecColumn ?? false)
                                            <th class="orders-hold-col-amt-rec text-center">Amt<br>Rec</th>
                                        @endif
                                        @if ($showClaimReceivedColumn ?? false)
                                            <th class="orders-hold-col-claim-received text-center claim-dot-filter-th"
                                                data-claim-dot-filter="claim_received"
                                                title="Click to filter green or red">Claim<br>Recd<span
                                                    class="claim-dot-filter-hint" aria-hidden="true"></span></th>
                                        @endif
                                    @endif
                                    @if (!($hideRootCauseAndInstructionsCtnColumns ?? false))
                                        <th class="orders-hold-col-root-status">Root Cause<br>Found</th>
                                        <th class="qc-ctn-instr-cell text-center">CTN<br>Pkg</th>
                                        <th class="qc-item-pkg-cell text-center">item<br>pkg</th>
                                        <th class="qc-enhance-cell text-center" title="QC Enhance">QC<br>Enhance</th>
                                        <th class="orders-hold-col-root-status">Root Cause<br>Fixed</th>
                                    @endif
                                    @if (!($hideDepartmentColumnAndFilter ?? false))
                                        <th class="orders-hold-col-dept">Dept</th>
                                    @endif
                                    @if (!($hideCloseColumn ?? false))
                                        <th class="orders-hold-col-close">Close</th>
                                    @endif
                                    @if (($showRowHistoryColumn ?? false) && ($historyBeforeCreatedBy ?? false))
                                        <th class="orders-hold-col-action text-center qc-frozen-right qc-frozen-history">History</th>
                                    @endif
                                    <th class="orders-hold-col-created-by{{ ($historyBeforeCreatedBy ?? false) ? ' qc-frozen-right qc-frozen-created-by' : '' }}">Created By</th>
                                    {{-- Optional Dept column rendered AFTER Created By
                                         (used by /customer-care/carrier-and-claim where
                                         the original Dept column is hidden). --}}
                                    @if ($showDepartmentColumnAfterCreatedBy ?? false)
                                        <th class="orders-hold-col-dept">Dept</th>
                                    @endif
                                    @if (!($createdAtColumnAfterTrack ?? false))
                                        @if (!($mergeCreatedAtIntoCreatedBy ?? false))
                                            <th class="orders-hold-col-created-at">Created At</th>
                                        @endif
                                        @if ($showClaimableColumn ?? false)
                                            <th class="orders-hold-col-claimable text-center claim-dot-filter-th"
                                                data-claim-dot-filter="claimable"
                                                title="Click to filter green or red">Claim<br>able<span
                                                    class="claim-dot-filter-hint" aria-hidden="true"></span></th>
                                        @endif
                                        @if (($showClaimableRemarkColumn ?? false) && !($claimableRemarkInModal ?? false))
                                            <th class="orders-hold-col-claimable-remark text-center"
                                                title="Why this case is not claimable (50 words max)">Notes</th>
                                        @endif
                                        @if ($showClaimFiledColumn ?? false)
                                            <th class="orders-hold-col-claim-filed text-center claim-dot-filter-th"
                                                data-claim-dot-filter="claim_filed"
                                                title="Click to filter green or red">Claim<br>Filed<span
                                                    class="claim-dot-filter-hint" aria-hidden="true"></span></th>
                                        @endif
                                        @if ($showAmpUsdColumn ?? false)
                                            <th class="orders-hold-col-amp-usd text-center">AMT<br>$</th>
                                        @endif
                                        @if ($showAmtRecColumn ?? false)
                                            <th class="orders-hold-col-amt-rec text-center">Amt<br>Rec</th>
                                        @endif
                                        @if ($showClaimReceivedColumn ?? false)
                                            <th class="orders-hold-col-claim-received text-center claim-dot-filter-th"
                                                data-claim-dot-filter="claim_received"
                                                title="Click to filter green or red">Claim<br>Recd<span
                                                    class="claim-dot-filter-hint" aria-hidden="true"></span></th>
                                        @endif
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="hold_issue_table_body">
                                <tr id="hold_issue_empty_row">
                                    <td colspan="{{ ($showDispatchExtras ?? false ? 24 : ($showOrderIdField ?? false ? 19 : 18)) + $lossColspanExtra - ($hideDepartmentColumnAndFilter ?? false ? 1 : 0) - ($hideRootCauseAndInstructionsCtnColumns ?? false ? 5 : 0) + ($showClaimableColumn ?? false ? 1 : 0) + ($showClaimableRemarkColumn ?? false ? 1 : 0) + ($showClaimFiledColumn ?? false ? 1 : 0) + ($showAmpUsdColumn ?? false ? 1 : 0) + ($showAmtRecColumn ?? false ? 1 : 0) + ($showClaimReceivedColumn ?? false ? 1 : 0) + ($showCarrierColumn ?? false ? 1 : 0) + ($showClaimTrackingColumn ?? false ? 1 : 0) + ($showDepartmentColumnAfterCreatedBy ?? false ? 1 : 0) + ($showDetailsColumn ?? false ? 1 : 0) + ($showRowHistoryColumn ?? false ? 1 : 0) - ($hideCarrierTrackingMediaColumns ?? false ? ($showDispatchExtras ?? false ? 5 : 1) : 0) - ($mergeCreatedAtIntoCreatedBy ?? false ? 1 : 0) - ($hideCloseColumn ?? false ? 1 : 0) - ($hideIdColumn ?? false ? 1 : 0) }}"
                                        class="text-center text-muted py-4">No records found.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card mt-3 d-none" id="holdIssueHistoryCard">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h5 class="mb-0">Order History</h5>
                    <span class="badge bg-light text-dark" id="hold_issue_history_total_count">0</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover table-sm mb-0 orders-hold-table{{ ($autofitTableColumns ?? false) ? ' orders-hold-table--autofit' : '' }}">
                            <thead class="table-light">
                                <tr>
                                    <th class="orders-hold-col-idx">#</th>
                                    <th class="orders-hold-col-img"></th>
                                    <th class="orders-hold-col-sku">SKU</th>
                                    @if ($showOrderIdField ?? false)
                                        <th class="orders-hold-col-action">{{ $orderIdFieldLabel ?? 'Order ID' }}</th>
                                    @endif
                                    <th class="orders-hold-col-qty">QTY</th>
                                    <th class="orders-hold-col-mp">MKT</th>
                                    <th
                                        class="orders-hold-col-what @if ($showDispatchExtras ?? false) dispatch-what-col @endif">
                                        Issue?</th>
                                    <th class="orders-hold-col-action">Action</th>
                                    @if ($showClaimTrackingColumn ?? false)
                                        <th class="orders-hold-col-action">Tracking</th>
                                    @endif
                                    @if ($showDetailsColumn ?? false)
                                        <th class="orders-hold-col-action text-center">Details</th>
                                    @endif
                                    @if ($showRowHistoryColumn ?? false)
                                        <th class="orders-hold-col-action text-center">History</th>
                                    @endif
                                    @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                                        <th class="orders-hold-col-action">Tracking</th>
                                    @endif
                                    @if (!($hideCarrierTrackingMediaColumns ?? false))
                                        <th class="orders-hold-col-action">Track R</th>
                                    @endif
                                    @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                                        <th class="orders-hold-col-action">Img 1</th>
                                        <th class="orders-hold-col-action">Img 2</th>
                                        <th class="orders-hold-col-action">Link</th>
                                    @endif
                                    @if (($createdAtColumnAfterTrack ?? false) && !($mergeCreatedAtIntoCreatedBy ?? false))
                                        <th class="orders-hold-col-created-at">Logged At</th>
                                    @endif
                                    @if (!($hideRootCauseAndInstructionsCtnColumns ?? false))
                                        <th class="orders-hold-col-root-status">Root Cause<br>Found</th>
                                        <th class="qc-ctn-instr-cell text-center">CTN<br>Pkg</th>
                                        <th class="qc-item-pkg-cell text-center">item<br>pkg</th>
                                        <th class="qc-enhance-cell text-center" title="QC Enhance">QC<br>Enhance</th>
                                        <th class="orders-hold-col-root-status">Root Cause<br>Fixed</th>
                                    @endif
                                    @if (!($hideDepartmentColumnAndFilter ?? false))
                                        <th class="orders-hold-col-dept">Dept</th>
                                    @endif
                                    @if ($showClaimFiledColumn ?? false)
                                        <th class="orders-hold-col-claim-filed text-center">Claim<br>Filed</th>
                                    @endif
                                    @if ($showClaimReceivedColumn ?? false)
                                        <th class="orders-hold-col-claim-received text-center">Claim<br>Recd</th>
                                    @endif
                                    @if (!($hideCloseColumn ?? false))
                                        <th class="orders-hold-col-action">Close</th>
                                    @endif
                                    <th class="orders-hold-col-action">Event</th>
                                    <th class="orders-hold-col-created-by">Created By</th>
                                    {{-- See main table: optional Dept column after Created By. --}}
                                    @if ($showDepartmentColumnAfterCreatedBy ?? false)
                                        <th class="orders-hold-col-dept">Dept</th>
                                    @endif
                                    @if (!($createdAtColumnAfterTrack ?? false) && !($mergeCreatedAtIntoCreatedBy ?? false))
                                        <th class="orders-hold-col-created-at">Logged At</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="hold_issue_history_table_body">
                                <tr id="hold_issue_history_empty_row">
                                    <td colspan="{{ ($showOrderIdField ?? false ? 20 : 19) + ($showDispatchExtras ?? false ? 4 : 0) - ($hideDepartmentColumnAndFilter ?? false ? 1 : 0) - ($hideRootCauseAndInstructionsCtnColumns ?? false ? 5 : 0) + ($showDepartmentColumnAfterCreatedBy ?? false ? 1 : 0) + ($showDetailsColumn ?? false ? 1 : 0) + ($showRowHistoryColumn ?? false ? 1 : 0) + ($showClaimFiledColumn ?? false ? 1 : 0) + ($showClaimReceivedColumn ?? false ? 1 : 0) + ($showClaimTrackingColumn ?? false ? 1 : 0) - ($hideCarrierTrackingMediaColumns ?? false ? ($showDispatchExtras ?? false ? 5 : 1) : 0) - ($mergeCreatedAtIntoCreatedBy ?? false ? 1 : 0) - ($hideCloseColumn ?? false ? 1 : 0) }}"
                                        class="text-center text-muted py-4">No history found.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Read-only Details Modal (opened by the Details column magnifier) ── --}}
    @if ($showDetailsColumn ?? false)
        <div class="modal fade" id="qcDetailsModal" tabindex="-1" aria-hidden="true" aria-labelledby="qcDetailsModalLabel">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="qcDetailsModalLabel">
                            <i class="bi bi-search me-2"></i>Issue details
                            <span class="text-muted small ms-1" id="qcDetailsModalSubtitle"></span>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="qcDetailsModalBody">
                        {{-- Populated dynamically by openQcDetailsModal() --}}
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showRowHistoryColumn ?? false)
        {{-- Per-row edit history modal (audit log for one issue + dept-split siblings). --}}
        <div class="modal fade" id="rowHistoryModal" tabindex="-1" aria-hidden="true" aria-labelledby="rowHistoryModalLabel">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="rowHistoryModalLabel">
                            <i class="bi bi-clock-history me-2"></i>Issue history
                            <span class="text-muted small ms-1" id="rowHistoryModalSubtitle"></span>
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="rowHistoryModalBody">
                        <div class="ai-history-empty">
                            <div class="spinner-border spinner-border-sm" role="status"></div>
                            <span class="ms-2">Loading history…</span>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <span class="text-muted small me-auto" id="rowHistoryModalCount"></span>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showClaimsSummaryBadges ?? false)
        {{-- Claims badge pop-up: Not Filed / Claims Filed / Pending / Claims Recd / Incentive, only that badge's data. --}}
        <div class="modal fade" id="claimsBadgeModal" tabindex="-1" aria-hidden="true" aria-labelledby="claimsBadgeModalLabel">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="claimsBadgeModalLabel">Claims</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="d-flex flex-wrap align-items-end gap-2 mb-2 d-none" id="cbmRange">
                            <div>
                                <label class="form-label small mb-0" for="cbmFrom">From</label>
                                <input type="date" id="cbmFrom" class="form-control form-control-sm">
                            </div>
                            <div>
                                <label class="form-label small mb-0" for="cbmTo">Till</label>
                                <input type="date" id="cbmTo" class="form-control form-control-sm">
                            </div>
                            <button type="button" class="btn btn-sm btn-primary" id="cbmApply">Show</button>
                            <div class="btn-group btn-group-sm" role="group" aria-label="Quick range">
                                <button type="button" class="btn btn-outline-secondary" data-cbm-days="30">L30</button>
                                <button type="button" class="btn btn-outline-secondary" data-cbm-days="60">L60</button>
                                <button type="button" class="btn btn-outline-secondary" data-cbm-days="90">L90</button>
                                <button type="button" class="btn btn-outline-secondary" data-cbm-days="all">All time</button>
                            </div>
                        </div>
                        <div class="cbm-meta mb-2" id="cbmMeta"></div>
                        <div id="cbmBody">
                            <div class="text-muted small"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <span class="cbm-total me-auto" id="cbmTotal"></span>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ── Import CSV Modal ── --}}
    <div class="modal fade" id="importCsvModal" tabindex="-1" aria-labelledby="importCsvModalLabel"
        aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="importCsvModalLabel"><i class="bi bi-upload me-2"></i>Import CSV</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="importCsvAlert" class="d-none mb-3"></div>
                    {{-- Build the CSV header sample as a single string in PHP. Using
                         inline `@if (cond) ... @endif` directives here was breaking
                         Blade's compileStatements regex because the literal
                         `@if (...)`/`@endif` substrings collided with real directives
                         elsewhere in this file (notably the modal's #sku-rows-wrapper
                         and #ordersOnHoldIssueModal blocks), causing Blade's
                         `replaceFirstStatement` strpos to swap the wrong occurrence
                         and leave the real directives as literal text in the output. --}}
                    @php
                        $csvActionRemarkPart   = ($hideActionRemark ?? false) ? '' : ', action_1_remark';
                        $csvDispatchExtrasPart = ($showDispatchExtras ?? false) ? ', tracking_number, issue_link' : '';
                        $csvOrderNumberPart    = ($showOrderIdField ?? false)   ? 'sku, order_number (or order id / order_id), qty, order_qty, parent, marketplace_1,'
                                                                                : 'sku, qty, order_qty, parent, marketplace_1,';
                        $csvClaimsTail = '';
                        if ($showCarrierColumn ?? false)        { $csvClaimsTail .= ', issue_carrier'; }
                        if ($showClaimableColumn ?? false)      { $csvClaimsTail .= ', claimable'; }
                        if ($showClaimableRemarkColumn ?? false) { $csvClaimsTail .= ', claimable_remark'; }
                        if ($showClaimFiledColumn ?? false)     { $csvClaimsTail .= ', claim_filed'; }
                        if ($showAmpUsdColumn ?? false)         { $csvClaimsTail .= ', amp_usd'; }
                        if ($showAmtRecColumn ?? false)         { $csvClaimsTail .= ', amt_rec'; }
                        if ($showClaimReceivedColumn ?? false)  { $csvClaimsTail .= ', claim_received'; }
                        $csvSampleHeaders = $csvOrderNumberPart
                            . ' what_happened, action_1' . $csvActionRemarkPart
                            . $csvDispatchExtrasPart
                            . ', replacement_tracking, issue, issue_remark, c_action_1, c_action_1_remark, department'
                            . $csvClaimsTail;
                    @endphp
                    <p class="text-muted small mb-2">
                        Upload a CSV file with the following columns (header row required):<br>
                        <code>{{ $csvSampleHeaders }}</code>
                    </p>
                    <p class="text-muted small mb-3">
                        Required: <strong>sku</strong>, <strong>qty</strong>@if ($requireRootCauseFound ?? true), <strong>issue</strong> (Root Cause Found)@endif,
                        <strong>department</strong>. Use multiple departments separated by <strong>|</strong> or
                        <strong>,</strong> (e.g. <code>Dispatch|QC</code>). Other columns are optional.
                    </p>
                    <div class="mb-3">
                        <label for="importCsvFile" class="form-label">CSV File</label>
                        <input type="file" class="form-control" id="importCsvFile" accept=".csv,.txt">
                    </div>
                    <div id="importCsvProgress" class="d-none">
                        <div class="progress mb-2">
                            <div class="progress-bar progress-bar-striped progress-bar-animated bg-info"
                                style="width:100%"></div>
                        </div>
                        <p class="text-muted small text-center">Uploading…</p>
                    </div>
                    <div id="importCsvErrors" class="d-none">
                        <p class="fw-semibold small mb-1 text-warning">Skipped rows:</p>
                        <ul id="importCsvErrorList" class="small text-warning mb-0"
                            style="max-height:160px;overflow-y:auto;"></ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="#" id="importCsvSampleLink" class="btn btn-sm btn-outline-secondary me-auto">
                        <i class="bi bi-download me-1"></i> Download Sample
                    </a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-info" id="importCsvSubmitBtn">
                        <i class="bi bi-upload me-1"></i> Import
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade @if ($nextGenModal ?? false) ai-ng @endif" id="ordersOnHoldIssueModal" tabindex="-1" aria-labelledby="ordersOnHoldIssueModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                @if ($nextGenModal ?? false)
                <div class="modal-header ai-ng-header">
                    <span class="ai-ng-icon"><i class="bi bi-clipboard2-pulse"></i></span>
                    <h5 class="modal-title" id="ordersOnHoldIssueModalLabel">{{ $modalTitle ?? 'QC And Packing Issue' }}
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                @else
                <div class="modal-header">
                    <h5 class="modal-title" id="ordersOnHoldIssueModalLabel">{{ $modalTitle ?? 'QC And Packing Issue' }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                @endif
                <form id="ordersOnHoldIssueForm" autocomplete="off">
                    <div class="modal-body">
                        <div id="ordersOnHoldIssueAlert" class="alert alert-danger d-none mb-3" role="alert"></div>

                        @if ($nextGenModal ?? false)
                        @include('customer-care.partials.dispatch-nextgen-modal')
                        @else
                        <div class="row g-3">
                            {{-- ── SKU Row 1 (always shown) ── --}}
                            <div class="col-12" id="sku-rows-wrapper">
                                <div class="sku-entry-row" data-row-index="0">
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-8">
                                            <label class="form-label">SKU <span class="text-danger">*</span></label>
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
                                        <div class="col-md-4">
                                            <label class="form-label">QTY</label>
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
                                @if ($showDispatchExtras ?? false)
                                    {{-- Extra SKU rows container (dispatch issues only) --}}
                                    <div id="extra-sku-rows-container" class="mt-2"></div>
                                    <button type="button" class="btn btn-sm btn-outline-primary mt-2"
                                        id="btn-add-sku-row">
                                        <i class="bi bi-plus-circle me-1"></i> Add Another SKU
                                    </button>
                                    <div class="mt-1">
                                        <small class="text-muted">Multiple SKUs for the same order are grouped and counted
                                            as <strong>1 error</strong>.</small>
                                    </div>
                                @endif
                            </div>

                            @if ($showDispatchExtras ?? false)
                                <div class="@if ($hideLossDollarInput ?? false) col-12 @else col-md-6 @endif">
                                    <label for="hold_issue_order_number" class="form-label">Order Number</label>
                                    <input type="text" class="form-control" id="hold_issue_order_number"
                                        name="order_number" placeholder="Enter order number">
                                </div>
                                @if ($hideLossDollarInput ?? false)
                                    <input type="hidden" id="hold_issue_total_loss" name="total_loss" value="">
                                @else
                                    <div class="col-md-6">
                                        <label for="hold_issue_total_loss" class="form-label">Loss $</label>
                                        <input type="number" class="form-control" id="hold_issue_total_loss"
                                            name="total_loss" step="0.01" placeholder="0.00">
                                    </div>
                                @endif
                            @elseif($showOrderIdField ?? false)
                                <div class="col-md-6">
                                    <label for="hold_issue_order_number"
                                        class="form-label">{{ $orderIdFieldLabel ?? 'Order ID' }}</label>
                                    <input type="text" class="form-control" id="hold_issue_order_number"
                                        name="order_number" placeholder="Enter order ID">
                                </div>
                            @endif

                            <div class="col-md-6">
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

                            <div class="col-md-6">
                                <label for="hold_issue_what_happened" class="form-label">Issue?</label>
                                <input type="text" class="form-control" id="hold_issue_what_happened"
                                    name="what_happened" maxlength="100" placeholder="e.g. 0 Stock, Damaged">
                            </div>

                            <div class="col-md-6">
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

                            @unless ($hideActionRemark ?? false)
                                <div class="col-md-6" id="action1RemarkWrap">
                                    <label for="hold_issue_action_1_remark" class="form-label">Action Remark
                                        <span id="action1RemarkRequiredStar" class="text-danger d-none"
                                            aria-hidden="true">*</span></label>
                                    <input type="text" class="form-control" id="hold_issue_action_1_remark"
                                        name="action_1_remark" placeholder="Write action remark...">
                                </div>
                            @else
                                <input type="hidden" id="hold_issue_action_1_remark" name="action_1_remark" value="">
                            @endunless

                            @if (($showDispatchExtras ?? false) || ($showAllIssuesLinkFields ?? false))
                                @php($linkFieldsReadOnly = (bool) (($rootCauseOnlyEdit ?? false) || ($showAllIssuesLinkFields ?? false)))
                                <div class="col-md-6">
                                    <label for="hold_issue_tracking_number" class="form-label">Tracking ID
                                        @if ($linkFieldsReadOnly)
                                            <span class="text-muted small fw-normal">(from All Issues)</span>
                                        @endif
                                    </label>
                                    <input type="text" class="form-control" id="hold_issue_tracking_number"
                                        name="tracking_number" maxlength="50" placeholder="Tracking ID for this claim"
                                        @if ($linkFieldsReadOnly) readonly data-always-readonly="1" @endif>
                                </div>
                                <div class="col-md-6">
                                    <label for="hold_issue_issue_link" class="form-label">Link
                                        @if ($linkFieldsReadOnly)
                                            <span class="text-muted small fw-normal">(from All Issues)</span>
                                        @endif
                                    </label>
                                    <input type="text" class="form-control" id="hold_issue_issue_link"
                                        name="issue_link" maxlength="500"
                                        placeholder="https://… or paste any reference URL" autocomplete="off"
                                        inputmode="url"
                                        @if ($linkFieldsReadOnly) readonly data-always-readonly="1" @endif>
                                </div>
                                @if (($showAllIssuesLinkFields ?? false) && !($showDispatchExtras ?? false))
                                    {{-- Read-only Image 1 / Image 2, taken from All Issues by order number. --}}
                                    <div class="col-md-6">
                                        <label class="form-label">Image 1 <span class="text-muted small fw-normal">(from All Issues)</span></label>
                                        <div id="hold_issue_image_1_view" class="small text-muted">—</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Image 2 <span class="text-muted small fw-normal">(from All Issues)</span></label>
                                        <div id="hold_issue_image_2_view" class="small text-muted">—</div>
                                    </div>
                                @endif
                            @endif

                            <div class="col-md-6">
                                <label for="hold_issue_replacement_tracking" class="form-label">Replacement Tracking
                                    Number</label>
                                <input type="text" class="form-control" id="hold_issue_replacement_tracking"
                                    name="replacement_tracking" maxlength="50" placeholder="Optional tracking number">
                            </div>

                            @if (!($hideRootCauseAndInstructionsCtnColumns ?? false))
                                <div class="col-md-6">
                                    <label for="hold_issue_ctn_pkg" class="form-label">CTN Pkg</label>
                                    <input type="hidden" id="hold_issue_product_master_id" value="">
                                    <input type="text" class="form-control" id="hold_issue_ctn_pkg"
                                        name="ctn_pkg" maxlength="100"
                                        placeholder="CTN packaging instructions (max 100)"
                                        autocomplete="off" title="">
                                </div>
                                <div class="col-md-6">
                                    <label for="hold_issue_instruction_pkg" class="form-label">Instruction PKG</label>
                                    <textarea class="form-control" id="hold_issue_instruction_pkg"
                                        name="instruction_pkg" rows="2" maxlength="2000"
                                        placeholder="Item packaging instructions (max 2000)"
                                        autocomplete="off" title=""></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label for="hold_issue_qc_enhance_issue" class="form-label">QC Enhance — Issue</label>
                                    <input type="text" class="form-control" id="hold_issue_qc_enhance_issue"
                                        name="qc_enhance_issue" maxlength="2000"
                                        placeholder="Issue (from Quality Enhance)"
                                        autocomplete="off" title="">
                                </div>
                                <div class="col-md-4">
                                    <label for="hold_issue_qc_enhance_action_req" class="form-label">QC Enhance — Action Req</label>
                                    <input type="text" class="form-control" id="hold_issue_qc_enhance_action_req"
                                        name="qc_enhance_action_req" maxlength="2000"
                                        placeholder="Action required"
                                        autocomplete="off" title="">
                                </div>
                                <div class="col-md-4">
                                    <label for="hold_issue_qc_enhance_status_remark" class="form-label">QC Enhance — Status Remark</label>
                                    <input type="text" class="form-control" id="hold_issue_qc_enhance_status_remark"
                                        name="qc_enhance_status_remark" maxlength="2000"
                                        placeholder="Status / remark"
                                        autocomplete="off" title="">
                                </div>
                            @endif

                            @if ($showCarrierColumn ?? false)
                                {{-- Carrier dropdown — same options as the inline cell editor on the
                                     Carrier Claims / Carrier Scan Issues boards. Backed by the
                                     `issue_carrier` column on dispatch_issue_issues. --}}
                                <div class="col-md-6">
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

                            @if (($claimAmountsInModal ?? false) && ($showAmpUsdColumn ?? false))
                                <div class="col-md-6 d-none" id="hold_issue_amp_usd_wrap">
                                    <label for="hold_issue_amp_usd" class="form-label">AMT $</label>
                                    <input type="text" class="form-control" id="hold_issue_amp_usd" maxlength="6"
                                        inputmode="text" autocomplete="off" placeholder="Claim amount">
                                </div>
                            @endif
                            @if (($claimAmountsInModal ?? false) && ($showAmtRecColumn ?? false))
                                <div class="col-md-6 d-none" id="hold_issue_amt_rec_wrap">
                                    <label for="hold_issue_amt_rec" class="form-label">Amt Rec</label>
                                    <input type="text" class="form-control" id="hold_issue_amt_rec" maxlength="6"
                                        inputmode="text" autocomplete="off" placeholder="Amount received">
                                </div>
                            @endif
                            @if (($showClaimableRemarkColumn ?? false) && ($claimableRemarkInModal ?? false))
                                {{-- Notes: why this case is not claimable (50 words max). Shown when editing an existing issue. --}}
                                <div class="col-12 d-none" id="hold_issue_claimable_remark_wrap">
                                    <label for="hold_issue_claimable_remark" class="form-label">Notes
                                        <span class="text-muted small fw-normal">(why not claimable, 50 words max)</span></label>
                                    <textarea class="form-control" id="hold_issue_claimable_remark" rows="2"
                                        placeholder="Why not claimable?" aria-label="Not claimable reason"></textarea>
                                    <div class="text-end small text-muted" id="hold_issue_claimable_remark_count">0/50</div>
                                </div>
                            @endif
                            <div class="col-md-6">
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

                            <div class="col-12 d-none" id="rootCauseRemarkWrap">
                                <label for="hold_issue_remark" class="form-label">Root Cause Remark <span
                                        class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="hold_issue_remark" name="issue_remark"
                                    placeholder="Write remark for Other">
                            </div>

                            @if ($showDispatchExtras ?? false)
                                <div class="col-md-6">
                                    <label for="hold_issue_image_1" class="form-label">Image 1</label>
                                    <input type="file" accept="image/*" class="form-control" id="hold_issue_image_1"
                                        autocomplete="off">
                                    <div id="hold_issue_image_1_existing" class="mt-1 d-none small"></div>
                                </div>
                                <div class="col-md-6">
                                    <label for="hold_issue_image_2" class="form-label">Image 2</label>
                                    <input type="file" accept="image/*" class="form-control" id="hold_issue_image_2"
                                        autocomplete="off">
                                    <div id="hold_issue_image_2_existing" class="mt-1 d-none small"></div>
                                </div>
                                <div class="col-12">
                                    <p class="text-muted small mb-0">Attach screenshots or image files. You can also paste
                                        an image from the clipboard (Ctrl/Cmd+V) while this dialog is focused — it fills
                                        Image 1, then Image 2.</p>
                                </div>
                            @endif

                            <div class="col-md-6">
                                <label for="hold_issue_c_action_1" class="form-label">Root Cause Fixed</label>
                                <input type="text" class="form-control" id="hold_issue_c_action_1" name="c_action_1"
                                    list="hold_issue_root_cause_fixed_datalist" placeholder="Type or select fix..."
                                    autocomplete="off">
                                <datalist id="hold_issue_root_cause_fixed_datalist"></datalist>
                            </div>

                            @if (!($hideDepartmentFieldInModal ?? false))
                                <div class="col-md-6">
                                    <label for="hold_issue_department" class="form-label">Department <span
                                            class="text-danger">*</span></label>
                                    @if (!empty($lockedDepartment ?? null))
                                        <input type="hidden" name="department[]" value="{{ $lockedDepartment }}">
                                    @endif
                                    @if (empty($lockedDepartment ?? null))
                                        <div class="dropdown qc-dept-multiselect" id="hold_issue_department_ui">
                                            <button
                                                class="form-select text-start d-flex align-items-center justify-content-between"
                                                type="button" id="hold_issue_department_toggle"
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
                                    @if (empty($lockedDepartment ?? null))
                                        <div class="form-text">Click to select one or more departments.</div>
                                    @endif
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

                            <div class="col-12 d-none" id="cAction1RemarkWrap">
                                <label for="hold_issue_c_action_1_remark" class="form-label">Root Cause Fixed Remark <span
                                        class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="hold_issue_c_action_1_remark"
                                    name="c_action_1_remark" placeholder="Write remark for Other">
                            </div>

                        </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if ($showDispatchExtras ?? false)
        {{-- ── L30 Loss Modal ───────────────────────────────────────────────── --}}
        <div class="modal fade p-0" id="l30LossModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog shadow-none m-0 mx-0">
                <div class="modal-content" style="overflow: hidden;">
                    <div class="modal-header bg-info text-white py-1 px-3">
                        <h6 class="modal-title mb-0" style="font-size:13px;">
                            <i class="bi bi-graph-down-arrow me-1"></i>
                            L30 Loss
                            <small id="l30-modal-range" style="font-size:10px;opacity:.8;"></small>
                        </h6>
                        <button type="button" class="btn-close btn-close-white" style="font-size:10px;"
                            data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-2">
                        <div class="text-muted small px-1 mb-1">
                            Each point is the trailing L30 loss total ending that day (not that day's loss).
                        </div>
                        <div style="height:240px;display:flex;align-items:stretch;">
                            <div style="flex:1;min-width:0;position:relative;">
                                <canvas id="l30LossLineChart"></canvas>
                            </div>
                            <div
                                style="width:100px;display:flex;flex-direction:column;justify-content:center;gap:8px;padding:6px 8px;border-left:1px solid #e9ecef;background:#f8f9fa;border-radius:0 4px 4px 0;">
                                <div style="text-align:center;">
                                    <div
                                        style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#dc3545;margin-bottom:1px;">
                                        Highest</div>
                                    <div id="l30-loss-highest" style="font-size:13px;font-weight:700;color:#dc3545;">-
                                    </div>
                                </div>
                                <div
                                    style="text-align:center;border-top:1px dashed #adb5bd;border-bottom:1px dashed #adb5bd;padding:4px 0;">
                                    <div
                                        style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;margin-bottom:1px;">
                                        Median</div>
                                    <div id="l30-loss-median" style="font-size:13px;font-weight:700;color:#6c757d;">-
                                    </div>
                                </div>
                                <div style="text-align:center;">
                                    <div
                                        style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#198754;margin-bottom:1px;">
                                        Lowest</div>
                                    <div id="l30-loss-lowest" style="font-size:13px;font-weight:700;color:#198754;">-
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ── L30 Issues Modal ─────────────────────────────────────────────── --}}
        <div class="modal fade p-0" id="l30IssuesModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog shadow-none m-0 mx-0">
                <div class="modal-content" style="overflow: hidden;">
                    <div class="modal-header bg-info text-white py-1 px-3">
                        <h6 class="modal-title mb-0" style="font-size:13px;">
                            <i class="bi bi-exclamation-circle me-1"></i>
                            L30 Issues
                            <small id="l30-issues-modal-range" style="font-size:10px;opacity:.8;"></small>
                        </h6>
                        <button type="button" class="btn-close btn-close-white" style="font-size:10px;"
                            data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-2">
                        <div class="text-muted small px-1 mb-1">
                            Each point is the trailing L30 total ending that day (not that day's count).
                        </div>
                        <div style="height:240px;display:flex;align-items:stretch;">
                            <div style="flex:1;min-width:0;position:relative;">
                                <canvas id="l30IssuesLineChart"></canvas>
                            </div>
                            <div
                                style="width:100px;display:flex;flex-direction:column;justify-content:center;gap:8px;padding:6px 8px;border-left:1px solid #e9ecef;background:#f8f9fa;border-radius:0 4px 4px 0;">
                                <div style="text-align:center;">
                                    <div
                                        style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#dc3545;margin-bottom:1px;">
                                        Highest</div>
                                    <div id="l30-issues-highest" style="font-size:13px;font-weight:700;color:#dc3545;">-
                                    </div>
                                </div>
                                <div
                                    style="text-align:center;border-top:1px dashed #adb5bd;border-bottom:1px dashed #adb5bd;padding:4px 0;">
                                    <div
                                        style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6c757d;margin-bottom:1px;">
                                        Median</div>
                                    <div id="l30-issues-median" style="font-size:13px;font-weight:700;color:#6c757d;">-
                                    </div>
                                </div>
                                <div style="text-align:center;">
                                    <div
                                        style="font-size:8px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#198754;margin-bottom:1px;">
                                        Lowest</div>
                                    <div id="l30-issues-lowest" style="font-size:13px;font-weight:700;color:#198754;">-
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if (!empty($showMonthlyReport))
        @include('partials.issue-board-report', ['ibrPart' => 'html', 'ibrDepts' => $monthlyReportDepts ?? []])
    @endif

@endsection

@section('script')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    @if (!empty($showMonthlyReport))
        <script>
            @include('partials.issue-board-report', ['ibrPart' => 'js', 'ibrDepts' => $monthlyReportDepts ?? [], 'ibrTitle' => $monthlyReportTitle ?? null])
        </script>
    @endif
    <script>
        (function() {
            const skuSearchUrl = @json(route('customer.care.followups.skus'));
            const currentUserEmail = @json(auth()->user()?->email ?? '');
            const skuDetailsUrl = @json($skuDetailsUrl ?? route('customer.care.qc.and.packing.sku.details'));
            const recordsListUrl = @json($recordsListUrl ?? route('customer.care.qc.and.packing.issues.index'));
            const recordsStoreUrl = @json($recordsStoreUrl ?? route('customer.care.qc.and.packing.issues.store'));
            const recordsUpdateBaseUrl = @json($recordsUpdateBaseUrl ?? url('/customer-care/qc-and-packing/issues'));
            const historyListUrl = @json($historyListUrl ?? route('customer.care.qc.and.packing.history.index'));
            const dropdownOptionsListUrl = @json($dropdownOptionsListUrl ?? route('customer.care.qc.and.packing.dropdown.options.index'));
            const dropdownOptionsStoreUrl = @json($dropdownOptionsStoreUrl ?? route('customer.care.qc.and.packing.dropdown.options.store'));
            const dropdownOptionsDeleteUrl = @json($dropdownOptionsDeleteUrl ?? route('customer.care.qc.and.packing.dropdown.options.delete'));
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const hideActionRemark = @json((bool) ($hideActionRemark ?? false));
            const requireRootCauseFound = @json((bool) ($requireRootCauseFound ?? true));
            const showRowHistoryColumn = @json((bool) ($showRowHistoryColumn ?? false));
            const historyBeforeCreatedBy = @json((bool) ($historyBeforeCreatedBy ?? false));
            const hideCloseColumn = @json((bool) ($hideCloseColumn ?? false));
            const oldestFirstOrder = @json((bool) ($oldestFirst ?? false));
            const hideGroupBadge = @json((bool) ($hideGroupBadge ?? false));
            const lossReadOnly = @json((bool) ($lossReadOnly ?? false));
            const showClaimDatesInHistory = @json((bool) (($showClaimFiledColumn ?? false) || ($showClaimReceivedColumn ?? false)));
            const rowHistoryBaseUrl = @json($rowHistoryBaseUrl ?? url('/customer-care/all-issues/issues'));
            const singleEntryIssueBoard = @json((bool) ($singleEntryIssueBoard ?? false));
            // Boards where only Root Cause Found / Root Cause Fixed can be edited on existing rows.
            const rootCauseOnlyEdit = @json((bool) ($rootCauseOnlyEdit ?? false));
            // Boards that limit editing of existing rows to some people hide the pencil for everyone else.
            const canEditRows = @json((bool) ($canEditRows ?? true));

            const skuInput = document.getElementById('hold_issue_sku');
            const skuDatalist = document.getElementById('hold_issue_sku_datalist');
            const skuImageWrap = document.getElementById('hold_issue_sku_image_wrap');
            const skuImage = document.getElementById('hold_issue_sku_image');
            const qtyInput = document.getElementById('hold_issue_qty');
            const orderQtyInput = document.getElementById('hold_issue_order_qty');
            const parentInput = document.getElementById('hold_issue_parent');
            const marketplace1Input = document.getElementById('hold_issue_marketplace_1');
            const whatHappenedInput = document.getElementById('hold_issue_what_happened');
            const issueInput = document.getElementById('hold_issue_text');
            const issueRemarkInput = document.getElementById('hold_issue_remark');
            const rootCauseRemarkWrap = document.getElementById('rootCauseRemarkWrap');
            const addRootCauseFoundOptionBtn = document.getElementById('add-root-cause-found-option');
            const deleteRootCauseFoundOptionBtn = document.getElementById('delete-root-cause-found-option');
            const action1Input = document.getElementById('hold_issue_action_1');
            const action1RemarkInput = document.getElementById('hold_issue_action_1_remark');
            const action1RemarkWrap = document.getElementById('action1RemarkWrap');
            const trackingNumberInput = document.getElementById('hold_issue_tracking_number');
            const issueLinkInput = document.getElementById('hold_issue_issue_link');
            const replacementTrackingInput = document.getElementById('hold_issue_replacement_tracking');
            const ctnPkgInput = document.getElementById('hold_issue_ctn_pkg');
            const instructionPkgInput = document.getElementById('hold_issue_instruction_pkg');
            const qcEnhanceIssueInput = document.getElementById('hold_issue_qc_enhance_issue');
            const qcEnhanceActionReqInput = document.getElementById('hold_issue_qc_enhance_action_req');
            const qcEnhanceStatusRemarkInput = document.getElementById('hold_issue_qc_enhance_status_remark');
            const productMasterIdInput = document.getElementById('hold_issue_product_master_id');
            const cAction1Input = document.getElementById('hold_issue_c_action_1');
            const cAction1RemarkInput = document.getElementById('hold_issue_c_action_1_remark');
            const departmentInput = document.getElementById('hold_issue_department');
            const departmentOtherNoteWrap = document.getElementById('departmentOtherNoteWrap');
            const departmentOtherNoteInput = document.getElementById('hold_issue_department_other_note');
            const departmentOtherNoteCharCount = document.getElementById('departmentOtherNoteCharCount');
            const cAction1RemarkWrap = document.getElementById('cAction1RemarkWrap');
            const addRootCauseFixedOptionBtn = document.getElementById('add-root-cause-fixed-option');
            const deleteRootCauseFixedOptionBtn = document.getElementById('delete-root-cause-fixed-option');
            const form = document.getElementById('ordersOnHoldIssueForm');
            const alertBox = document.getElementById('ordersOnHoldIssueAlert');
            const tableBody = document.getElementById('hold_issue_table_body');
            const emptyRow = document.getElementById('hold_issue_empty_row');
            const totalCountEl = document.getElementById('hold_issue_total_count');
            const historyTotalCountEl = document.getElementById('hold_issue_history_total_count');
            const modalEl = document.getElementById('ordersOnHoldIssueModal');
            const historyTableBody = document.getElementById('hold_issue_history_table_body');
            const historyEmptyRow = document.getElementById('hold_issue_history_empty_row');
            const historyCard = document.getElementById('holdIssueHistoryCard');
            const btnShowHistory = document.getElementById('btnShowHistory');

            const lockedDepartment = @json($lockedDepartment ?? null);
            const defaultDepartmentFilter = @json($defaultDepartmentFilter ?? null);
            const hideDepartmentColumnAndFilter = @json((bool) ($hideDepartmentColumnAndFilter ?? false));
            const showDispatchExtras = @json((bool) ($showDispatchExtras ?? false));
            const showLossColumn = @json((bool) $showLossColumn);
            const showClaimFiledColumn = @json((bool) ($showClaimFiledColumn ?? false));
            const showClaimableColumn = @json((bool) ($showClaimableColumn ?? false));
            const showClaimableRemarkColumn = @json((bool) ($showClaimableRemarkColumn ?? false));
            const claimableRemarkInModal = @json((bool) (($showClaimableRemarkColumn ?? false) && ($claimableRemarkInModal ?? false)));
            const showAmpUsdColumn = @json((bool) ($showAmpUsdColumn ?? false));
            const showAmtRecColumn = @json((bool) ($showAmtRecColumn ?? false));
            // AMT $ / Amt Rec are read-only in the table and edited from the edit modal.
            // Empty data shows as a red dash on boards that opt in ($highlightMissing).
            const highlightMissing = @json((bool) ($highlightMissing ?? false));
            function missingMark() {
                return highlightMissing ? '<span class="missing-mark" title="Data missing">—</span>' : '—';
            }
            const claimAmountsInModal = @json((bool) (($claimAmountsInModal ?? false) && (($showAmpUsdColumn ?? false) || ($showAmtRecColumn ?? false))));
            const showClaimReceivedColumn = @json((bool) ($showClaimReceivedColumn ?? false));
            const showCarrierColumn = @json((bool) ($showCarrierColumn ?? false));
            const showClaimTrackingColumn = @json((bool) ($showClaimTrackingColumn ?? false));
            const showLabelDateColumn = @json((bool) ($showLabelDateColumn ?? false));
            // Missing tracking numbers are filled in automatically from the Order Fulfillment page.
            const autoFetchTracking = @json((bool) ($autoFetchTracking ?? false));
            const hideReplacementTrackingOnBoard = @json((bool) ($hideReplacementTrackingOnBoard ?? false));
            const claimsStatsUrl = @json($claimsStatsUrl ?? null);
            const claimsLedgerUrl = @json($claimsLedgerUrl ?? null);
            let ledgerState = '';
            let ledgerKey = '';
            let ledgerSeq = 0;
            let ledgerTimer = null;
            const PRESIDENT_EMAIL = @json(\App\Services\CustomerCare\CarrierClaimLedger::PRESIDENT_EMAIL);
            const IS_PRESIDENT = @json(\App\Services\CustomerCare\CarrierClaimLedger::isPresident(auth()->user()));
            const showClaimsSummaryBadges = @json((bool) ($showClaimsSummaryBadges ?? false));
            const showDateRangeFilter = @json((bool) ($showDateRangeFilter ?? false));
            let activeDateFrom = '';
            let activeDateTo = '';
            const issueCarrierOptions = ['USPS', 'UPS', 'FEDEX', 'GOFO'];
            const CARRIER_FILTER_EMPTY = '__empty__';
            let skuTimer = null;
            let holdIssueRows = [];
            let holdIssueHistoryRows = [];
            let editingIssueId = null;
            let activeDeptFilter = lockedDepartment || defaultDepartmentFilter || null;
            let activeCarrierFilter = null;
            let activeClaimableFilter = null;
            let activeClaimFiledFilter = null;
            let activeClaimReceivedFilter = null;

            if (modalEl && showDispatchExtras) {
                modalEl.addEventListener('paste', function(pe) {
                    if (modalEl.dataset.rootCauseLocked === '1') return;
                    const items = pe.clipboardData && pe.clipboardData.items;
                    if (!items) return;
                    for (let i = 0; i < items.length; i++) {
                        if (items[i].type.indexOf('image') === -1) continue;
                        const file = items[i].getAsFile();
                        if (!file) continue;
                        const inp1 = document.getElementById('hold_issue_image_1');
                        const inp2 = document.getElementById('hold_issue_image_2');
                        if (!inp1 || !inp2) return;
                        const dt = new DataTransfer();
                        dt.items.add(file);
                        if (!inp1.files || inp1.files.length === 0) {
                            inp1.files = dt.files;
                        } else if (!inp2.files || inp2.files.length === 0) {
                            inp2.files = dt.files;
                        } else {
                            return;
                        }
                        pe.preventDefault();
                        return;
                    }
                });
            }

            function parseDepartmentList(val) {
                if (val == null || val === '') return [];
                if (Array.isArray(val)) return val.map(x => String(x).trim()).filter(Boolean);
                const s = String(val).trim();
                if (!s) return [];
                if (s.startsWith('[')) {
                    try {
                        const j = JSON.parse(s);
                        return Array.isArray(j) ? j.map(x => String(x).trim()).filter(Boolean) : [];
                    } catch (e) {
                        return [];
                    }
                }
                return [s];
            }

            function rowDepartments(r) {
                if (Array.isArray(r.departments) && r.departments.length) return r.departments;
                return parseDepartmentList(r.department);
            }

            function canonicalDepartmentValue(name) {
                const t = String(name ?? '').trim();
                const map = {
                    'Carrier Claims': 'Carrier',
                    'Carrier Scan Issue': 'Carrier Issue',
                    'Carrier Scan Issues': 'Carrier Issue',
                    'Carrier Claim Issues': 'Carrier Issue',
                    'Carrier Claim': 'Carrier',
                    'Carrier and Claim': 'Carrier',
                    'Carriers Claims': 'Carrier',
                };
                return map[t] || t;
            }

            function rowDepartmentValues(r) {
                return rowDepartments(r).map(canonicalDepartmentValue).filter(Boolean);
            }

            const DEPARTMENT_DISPLAY_LABELS = {
                'Carrier': 'Carrier Claims',
                'Carrier Issue': 'Carrier Scan Issue',
                'Carrier and Claim': 'Carrier Claims',
                'Carriers Claims': 'Carrier Claims',
            };

            function formatDepartmentLabel(name) {
                const t = String(name ?? '').trim();
                return DEPARTMENT_DISPLAY_LABELS[t] || t;
            }

            function formatDepartmentsDisplay(row) {
                const raw = rowDepartmentValues(row);
                const labels = raw.map(formatDepartmentLabel).filter(Boolean);
                if (labels.length) return labels.join(', ');
                const fallback = String(row?.department ?? '').trim();
                return fallback ? formatDepartmentLabel(canonicalDepartmentValue(fallback)) : '—';
            }

            function getDepartmentPayload() {
                if (lockedDepartment) return [lockedDepartment];
                if (!departmentInput) return [];
                return Array.from(departmentInput.selectedOptions || []).map(o => o.value.trim()).filter(Boolean);
            }

            function departmentSelectionIncludesOther() {
                return getDepartmentPayload().some(d => String(d).trim() === 'Other');
            }

            function toggleDepartmentOtherNoteField() {
                const isOther = departmentSelectionIncludesOther();
                if (departmentOtherNoteWrap) {
                    departmentOtherNoteWrap.classList.toggle('d-none', !isOther);
                }
                if (departmentOtherNoteInput) {
                    departmentOtherNoteInput.required = isOther;
                    if (!isOther) {
                        departmentOtherNoteInput.value = '';
                        if (departmentOtherNoteCharCount) departmentOtherNoteCharCount.textContent = '0';
                    }
                }
            }

            function setDepartmentMultiSelect(record) {
                if (!departmentInput) return;
                const depts = rowDepartmentValues(record);
                Array.from(departmentInput.options).forEach(o => {
                    o.selected = depts.includes(o.value);
                });
                syncDepartmentDropdown();
                toggleDepartmentOtherNoteField();
            }

            function clearDepartmentMultiSelect() {
                if (!departmentInput || lockedDepartment) return;
                Array.from(departmentInput.options).forEach(o => {
                    o.selected = false;
                });
                syncDepartmentDropdown();
                toggleDepartmentOtherNoteField();
            }

            function updateDepartmentLabel() {
                const label = document.getElementById('hold_issue_department_label');
                if (!label || !departmentInput) return;
                const selected = Array.from(departmentInput.selectedOptions)
                    .map(o => o.textContent.trim())
                    .filter(Boolean);
                if (!selected.length) {
                    label.textContent = 'Select department(s)';
                    label.classList.add('text-muted');
                } else {
                    label.textContent = selected.join(', ');
                    label.classList.remove('text-muted');
                }
            }

            function syncDepartmentDropdown() {
                const menu = document.getElementById('hold_issue_department_menu');
                if (!menu || !departmentInput) {
                    updateDepartmentLabel();
                    return;
                }
                const selected = Array.from(departmentInput.selectedOptions).map(o => o.value);
                menu.querySelectorAll('.qc-dept-checkbox').forEach(cb => {
                    cb.checked = selected.includes(cb.value);
                });
                updateDepartmentLabel();
            }

            function buildDepartmentDropdown() {
                if (!departmentInput || lockedDepartment) return;
                const menu = document.getElementById('hold_issue_department_menu');
                if (!menu) return;
                menu.innerHTML = Array.from(departmentInput.options).map(o =>
                    '<label class="dropdown-item d-flex align-items-center gap-2 px-2 py-1 mb-0" style="cursor:pointer;">' +
                    '<input type="checkbox" class="form-check-input m-0 qc-dept-checkbox" value="' + escAttr(o
                        .value) + '">' +
                    '<span>' + escapeHtml(o.textContent) + '</span></label>'
                ).join('');
                menu.querySelectorAll('.qc-dept-checkbox').forEach(cb => {
                    cb.addEventListener('change', () => {
                        const opt = Array.from(departmentInput.options).find(o => o.value === cb.value);
                        if (opt) opt.selected = cb.checked;
                        updateDepartmentLabel();
                        toggleDepartmentOtherNoteField();
                    });
                });
                syncDepartmentDropdown();
                toggleDepartmentOtherNoteField();
            }

            function rowMatchesActiveDeptFilter(r) {
                if (!activeDeptFilter) return true;
                const needle = String(activeDeptFilter).trim().toLowerCase();
                return rowDepartments(r).some(d => String(d).trim().toLowerCase() === needle);
            }

            function rowCarrierValue(r) {
                return String(r?.issue_carrier ?? '').trim().toUpperCase();
            }

            function rowMatchesActiveCarrierFilter(r) {
                if (!activeCarrierFilter) return true;
                const v = rowCarrierValue(r);
                if (activeCarrierFilter === CARRIER_FILTER_EMPTY) return v === '';
                return v === String(activeCarrierFilter).trim().toUpperCase();
            }

            function rowIsClaimable(r) {
                return r?.claimable !== false && r?.claimable !== 0 && r?.claimable !== '0';
            }

            function rowIsClaimFiled(r) {
                return !!r?.claim_filed;
            }

            function rowIsClaimReceived(r) {
                return !!r?.claim_received;
            }

            function rowMatchesClaimDotFilter(isGreen, filter) {
                if (!filter) return true;
                return filter === 'green' ? !!isGreen : !isGreen;
            }

            function rowMatchesActiveClaimDotFilters(r) {
                return rowMatchesClaimDotFilter(rowIsClaimable(r), activeClaimableFilter) &&
                    rowMatchesClaimDotFilter(rowIsClaimFiled(r), activeClaimFiledFilter) &&
                    rowMatchesClaimDotFilter(rowIsClaimReceived(r), activeClaimReceivedFilter);
            }

            function getClaimDotFilterState(key) {
                if (key === 'claimable') return activeClaimableFilter;
                if (key === 'claim_filed') return activeClaimFiledFilter;
                if (key === 'claim_received') return activeClaimReceivedFilter;
                return null;
            }

            function setClaimDotFilterState(key, value) {
                const next = value || null;
                if (key === 'claimable') activeClaimableFilter = next;
                else if (key === 'claim_filed') activeClaimFiledFilter = next;
                else if (key === 'claim_received') activeClaimReceivedFilter = next;
                syncClaimDotFilterUi();
                renderRows();
            }

            function cycleClaimDotFilter(key) {
                const cur = getClaimDotFilterState(key);
                const next = !cur ? 'green' : (cur === 'green' ? 'red' : null);
                setClaimDotFilterState(key, next);
            }

            function claimDotFilterTitle(val) {
                if (val === 'green') return 'Showing green only — click for red';
                if (val === 'red') return 'Showing red only — click to show all';
                return 'Click to filter green or red';
            }

            function syncClaimDotFilterUi() {
                const map = {
                    claimable: activeClaimableFilter,
                    claim_filed: activeClaimFiledFilter,
                    claim_received: activeClaimReceivedFilter,
                };
                Object.keys(map).forEach((key) => {
                    const val = map[key] || '';
                    document.querySelectorAll('th[data-claim-dot-filter="' + key + '"]').forEach((th) => {
                        th.classList.toggle('is-filter-green', val === 'green');
                        th.classList.toggle('is-filter-red', val === 'red');
                        th.title = claimDotFilterTitle(val);
                    });
                    const sel = document.querySelector('select[data-claim-dot-filter="' + key + '"]');
                    if (sel && sel.value !== val) {
                        sel.value = val;
                    }
                });
            }

            function anyClaimDotFilterActive() {
                return !!(activeClaimableFilter || activeClaimFiledFilter || activeClaimReceivedFilter);
            }

            // Quick-search query (lowercased). Empty string = no search filter.
            let activeSearchQuery = '';

            function rowSearchHaystack(r) {
                if (!r) return '';
                const depts = Array.isArray(r.departments) ? r.departments.join(' ') : '';
                const parts = [
                    r.id, r.issue_ref, r.orders_on_hold_issue_id, r.product_master_id,
                    r.sku, r.parent, r.order_number, r.order_qty,
                    r.tracking_number, hideReplacementTrackingOnBoard ? '' : r.replacement_tracking, r.issue_carrier,
                    r.what_happened, r.action_1, r.action_1_remark,
                    r.c_action_1, r.c_action_1_remark,
                    r.issue, r.issue_remark,
                    r.marketplace_1, r.department, depts,
                    r.amp_usd, r.amt_rec, r.claimable_remark, r.total_loss, r.amz_price, r.amz_loss,
                    r.created_by, r.close_note, r.event_type,
                    r.issue_link
                ];
                return parts.map(v => String(v ?? '').toLowerCase()).join(' | ');
            }

            function rowMatchesSearchQuery(r) {
                if (!activeSearchQuery) return true;
                return rowSearchHaystack(r).includes(activeSearchQuery);
            }

            function dateRangeIsActive() {
                return !!(activeDateFrom || activeDateTo);
            }

            // Calendar day of the row in the same format the table shows
            // (created_at_display is d-m-Y in the app timezone).
            function rowCreatedYmd(r) {
                const display = String(r?.created_at || '').trim();
                let m = display.match(/^(\d{1,2})-(\d{1,2})-(\d{4})/);
                if (m) {
                    return m[3] + '-' + String(m[2]).padStart(2, '0') + '-' + String(m[1]).padStart(2, '0');
                }
                const raw = String(r?.created_at_raw || '').trim();
                m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
                if (m) {
                    return m[1] + '-' + m[2] + '-' + m[3];
                }
                return '';
            }

            function rowMatchesDateRange(r) {
                if (!dateRangeIsActive()) return true;
                const ymd = rowCreatedYmd(r);
                if (!ymd) return false;
                if (activeDateFrom && ymd < activeDateFrom) return false;
                if (activeDateTo && ymd > activeDateTo) return false;
                return true;
            }

            function getFilteredRows() {
                let rows = holdIssueRows;
                if (activeDeptFilter) rows = rows.filter(rowMatchesActiveDeptFilter);
                if (activeCarrierFilter) rows = rows.filter(rowMatchesActiveCarrierFilter);
                if (activeSearchQuery) rows = rows.filter(rowMatchesSearchQuery);
                if (anyClaimDotFilterActive()) rows = rows.filter(rowMatchesActiveClaimDotFilters);
                if (dateRangeIsActive()) rows = rows.filter(rowMatchesDateRange);
                return rows;
            }

            function buildDeptFilters() {
                const sel = document.getElementById('dept-filter-select');
                if (!sel) return;
                const counts = {};
                holdIssueRows.forEach(r => {
                    rowDepartments(r).forEach(d => {
                        if (d) counts[d] = (counts[d] || 0) + 1;
                    });
                });
                if (defaultDepartmentFilter && !Object.prototype.hasOwnProperty.call(counts, defaultDepartmentFilter)) {
                    counts[defaultDepartmentFilter] = 0;
                }
                const depts = Object.keys(counts).sort();
                const prev = sel.value !== '' ? sel.value : (activeDeptFilter || '');
                sel.innerHTML = '<option value="">All Departments (' + holdIssueRows.length + ')</option>';
                depts.forEach(d => {
                    const opt = document.createElement('option');
                    opt.value = d;
                    opt.textContent = d + ' (' + counts[d] + ')';
                    if (d === prev) opt.selected = true;
                    sel.appendChild(opt);
                });
                if (prev && !Object.prototype.hasOwnProperty.call(counts, prev)) {
                    activeDeptFilter = null;
                    sel.value = '';
                } else if (prev) {
                    activeDeptFilter = prev;
                    sel.value = prev;
                }
            }

            function buildCarrierFilters() {
                const sel = document.getElementById('carrier-filter-select');
                if (!sel || !showCarrierColumn) return;
                const counts = {};
                let emptyCount = 0;
                holdIssueRows.forEach(r => {
                    const v = rowCarrierValue(r);
                    if (!v) {
                        emptyCount += 1;
                        return;
                    }
                    counts[v] = (counts[v] || 0) + 1;
                });
                // Always list the allow-listed carriers so the filter stays
                // discoverable even when a carrier has zero matching rows.
                issueCarrierOptions.forEach(c => {
                    if (!Object.prototype.hasOwnProperty.call(counts, c)) counts[c] = 0;
                });
                const carriers = Object.keys(counts).sort((a, b) => {
                    const ai = issueCarrierOptions.indexOf(a);
                    const bi = issueCarrierOptions.indexOf(b);
                    if (ai !== -1 || bi !== -1) {
                        return (ai === -1 ? 999 : ai) - (bi === -1 ? 999 : bi);
                    }
                    return a.localeCompare(b);
                });
                const prev = sel.value !== '' ? sel.value : (activeCarrierFilter || '');
                sel.innerHTML = '<option value="">All Carriers (' + holdIssueRows.length + ')</option>';
                carriers.forEach(c => {
                    const opt = document.createElement('option');
                    opt.value = c;
                    opt.textContent = c + ' (' + counts[c] + ')';
                    if (c === prev) opt.selected = true;
                    sel.appendChild(opt);
                });
                const emptyOpt = document.createElement('option');
                emptyOpt.value = CARRIER_FILTER_EMPTY;
                emptyOpt.textContent = '— Unset (' + emptyCount + ')';
                if (prev === CARRIER_FILTER_EMPTY) emptyOpt.selected = true;
                sel.appendChild(emptyOpt);

                const known = Object.prototype.hasOwnProperty.call(counts, prev) || prev === CARRIER_FILTER_EMPTY;
                if (prev && !known) {
                    activeCarrierFilter = null;
                    sel.value = '';
                } else if (prev) {
                    activeCarrierFilter = prev;
                    sel.value = prev;
                } else {
                    activeCarrierFilter = null;
                    sel.value = '';
                }
            }

            document.getElementById('dept-filter-select')?.addEventListener('change', (e) => {
                activeDeptFilter = e.target.value || null;
                renderRows();
                loadL30Loss();
                loadL30Issues();
            });

            document.getElementById('carrier-filter-select')?.addEventListener('change', (e) => {
                activeCarrierFilter = e.target.value || null;
                renderRows();
            });

            function claimDotFilterLabels(key) {
                if (key === 'claimable') return { all: 'Claimable: All', green: 'Claimable: Green', red: 'Claimable: Red' };
                if (key === 'claim_filed') return { all: 'Filed: All', green: 'Filed: Green', red: 'Filed: Red' };
                return { all: 'Recd: All', green: 'Recd: Green', red: 'Recd: Red' };
            }

            function rowMatchesClaimDotKey(r, key) {
                if (key === 'claimable') return rowIsClaimable(r);
                if (key === 'claim_filed') return rowIsClaimFiled(r);
                return rowIsClaimReceived(r);
            }

            function buildClaimDotFilters() {
                ['claimable', 'claim_filed', 'claim_received'].forEach((key) => {
                    const sel = document.querySelector('select[data-claim-dot-filter="' + key + '"]');
                    if (!sel) return;
                    let greenCount = 0;
                    let redCount = 0;
                    holdIssueRows.forEach((r) => {
                        if (rowMatchesClaimDotKey(r, key)) greenCount += 1;
                        else redCount += 1;
                    });
                    const labels = claimDotFilterLabels(key);
                    const prev = sel.value !== '' ? sel.value : (getClaimDotFilterState(key) || '');
                    sel.innerHTML = '';
                    [
                        { value: '', label: labels.all + ' (' + holdIssueRows.length + ')' },
                        { value: 'green', label: labels.green + ' (' + greenCount + ')' },
                        { value: 'red', label: labels.red + ' (' + redCount + ')' },
                    ].forEach((optDef) => {
                        const opt = document.createElement('option');
                        opt.value = optDef.value;
                        opt.textContent = optDef.label;
                        if (optDef.value === prev) opt.selected = true;
                        sel.appendChild(opt);
                    });
                    sel.value = prev;
                });
                syncClaimDotFilterUi();
            }

            document.querySelectorAll('select[data-claim-dot-filter]').forEach((sel) => {
                sel.addEventListener('change', (e) => {
                    setClaimDotFilterState(e.target.getAttribute('data-claim-dot-filter'), e.target.value || null);
                });
            });

            document.querySelectorAll('th[data-claim-dot-filter]').forEach((th) => {
                th.addEventListener('click', () => {
                    cycleClaimDotFilter(th.getAttribute('data-claim-dot-filter'));
                });
            });

            // Quick-search: debounced filter across SKU / order / tracking /
            // carrier / created-by / issue / action / marketplace / amounts.
            (function setupIssuesSearch() {
                const searchInput = document.getElementById('issues-search-input');
                if (!searchInput) return;
                let searchTimer = null;
                searchInput.addEventListener('input', (e) => {
                    const next = String(e.target.value || '').trim().toLowerCase();
                    if (searchTimer) clearTimeout(searchTimer);
                    searchTimer = setTimeout(() => {
                        if (next === activeSearchQuery) return;
                        activeSearchQuery = next;
                        renderRows();
                    }, 120);
                });
                searchInput.addEventListener('search', () => {
                    const next = String(searchInput.value || '').trim().toLowerCase();
                    if (next === activeSearchQuery) return;
                    activeSearchQuery = next;
                    renderRows();
                });
            })();

            (function setupDateRangeFilter() {
                if (!showDateRangeFilter) return;
                const fromEl = document.getElementById('issues-date-from');
                const toEl = document.getElementById('issues-date-to');
                const clearBtn = document.getElementById('issues-date-clear');
                if (!fromEl || !toEl) return;

                function syncBounds() {
                    toEl.min = fromEl.value || '';
                    fromEl.max = toEl.value || '';
                }

                function applyDateInputs() {
                    activeDateFrom = fromEl.value || '';
                    activeDateTo = toEl.value || '';
                    syncBounds();
                    renderRows();
                }

                const periodEl = document.getElementById('issues-period-select');

                function ymdDaysAgo(days) {
                    const d = new Date();
                    d.setDate(d.getDate() - days);
                    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' +
                        String(d.getDate()).padStart(2, '0');
                }

                // L30 / L60 / L90 = created in the last N days up to today; All time = no date limit.
                function applyPeriod(value) {
                    fromEl.value = value === 'all' || value === 'custom' ? '' : ymdDaysAgo(parseInt(value, 10));
                    toEl.value = '';
                    if (periodEl) periodEl.value = value;
                    applyDateInputs();
                }

                fromEl.addEventListener('change', () => {
                    if (periodEl) periodEl.value = 'custom';
                    applyDateInputs();
                });
                toEl.addEventListener('change', () => {
                    if (periodEl) periodEl.value = 'custom';
                    applyDateInputs();
                });
                clearBtn?.addEventListener('click', () => {
                    if (periodEl) {
                        applyPeriod('all');
                        return;
                    }
                    fromEl.value = '';
                    toEl.value = '';
                    applyDateInputs();
                });
                if (periodEl) {
                    periodEl.addEventListener('change', () => applyPeriod(periodEl.value));
                    // Default period (L30) is in force before the first rows load.
                    const initial = @json((string) ($defaultPeriodDays ?? '30'));
                    fromEl.value = initial === 'all' ? '' : ymdDaysAgo(parseInt(initial, 10) || 30);
                    periodEl.value = initial === 'all' ? 'all' : String(parseInt(initial, 10) || 30);
                    activeDateFrom = fromEl.value || '';
                    syncBounds();
                }
            })();

            function escAttr(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/"/g, '&quot;')
                    .replace(/</g, '&lt;');
            }

            function showAlert(message, type = 'danger') {
                alertBox.textContent = message;
                alertBox.classList.remove('alert-danger', 'alert-success');
                alertBox.classList.add(type === 'success' ? 'alert-success' : 'alert-danger');
                alertBox.classList.remove('d-none');
            }

            function hideAlert() {
                alertBox.classList.add('d-none');
                alertBox.textContent = '';
            }

            function escapeHtml(value) {
                const el = document.createElement('div');
                el.textContent = String(value ?? '');
                return el.innerHTML;
            }

            // Loss $ — editable override stored as total_loss. Until a value
            // is saved, the cell shows the Amazon listing price (same as
            // /customer-care/all-issues). Hover tooltip still shows
            // price × qty = derived total when Amz price exists.
            function lossQtyForRow(row) {
                const orderQty = row?.order_qty;
                const qty = row?.qty;
                if (orderQty != null && orderQty !== '' && !isNaN(parseFloat(orderQty)) && parseFloat(orderQty) > 0) {
                    return parseFloat(orderQty);
                }
                if (qty != null && qty !== '' && !isNaN(parseFloat(qty)) && parseFloat(qty) > 0) {
                    return parseFloat(qty);
                }
                return null;
            }

            function parseLossInput(raw) {
                const t = String(raw ?? '').trim().replace(/[$,]/g, '');
                if (t === '') return null;
                const n = parseFloat(t);
                return isNaN(n) ? null : Math.round(n * 100) / 100;
            }

            function formatLossInputValue(n) {
                if (n == null || n === '' || isNaN(parseFloat(n))) return '';
                return String(Math.round(parseFloat(n)));
            }

            function lossInputDisplayValue(row) {
                const tl = row?.total_loss;
                if (tl != null && tl !== '' && !isNaN(parseFloat(tl))) {
                    return formatLossInputValue(tl);
                }
                const price = row?.amz_price;
                if (price != null && price !== '' && !isNaN(parseFloat(price))) {
                    return formatLossInputValue(price);
                }
                return '';
            }

            function lossCellDisplay(row) {
                const v = lossInputDisplayValue(row);
                return v === '' ? '—' : ('$' + Number(v).toLocaleString());
            }

            function lossCellTooltip(row) {
                const tl = row?.total_loss;
                const hasOverride = tl != null && tl !== '' && !isNaN(parseFloat(tl));
                const price = row?.amz_price;
                if (hasOverride) {
                    const parts = ['Loss $' + Number(tl).toFixed(2)];
                    if (price != null && price !== '' && !isNaN(parseFloat(price))) {
                        parts.push('(Amz $' + Number(price).toFixed(2) + ')');
                    }
                    return parts.join(' ');
                }
                if (price == null || price === '' || isNaN(parseFloat(price))) {
                    return 'Click to enter Loss $';
                }
                const loss = row?.amz_loss;
                const lossQty = lossQtyForRow(row);
                const parts = ['Amz price $' + Number(price).toFixed(2)];
                if (lossQty != null) {
                    parts.push('× qty ' + lossQty);
                }
                if (loss != null && !isNaN(parseFloat(loss))) {
                    parts.push('= total loss $' + Number(loss).toFixed(2));
                }
                return parts.join(' ');
            }

            function lossDetailsDisplay(row) {
                const tl = row?.total_loss;
                if (tl != null && tl !== '' && !isNaN(parseFloat(tl))) {
                    return '$' + Math.round(parseFloat(tl)).toLocaleString();
                }
                const price = row?.amz_price;
                const lossTotal = row?.amz_loss;
                if (price != null && price !== '' && !isNaN(parseFloat(price))) {
                    return '$' + Math.round(Number(price)).toLocaleString() +
                        (lossTotal != null && !isNaN(parseFloat(lossTotal))
                            ? '  (total loss $' + Math.round(Number(lossTotal)).toLocaleString() + ')'
                            : '');
                }
                return '';
            }

            function lossCellHtml(row) {
                if (lossReadOnly) {
                    // Autofilled from the Amazon price: shown as plain text, not an input.
                    const shown = lossCellDisplay(row);
                    return '<td class="orders-hold-loss-cell text-center" title="' +
                        escAttr(lossCellTooltip(row).replace('Click to enter Loss $', 'No Amazon price on file')) + '">' +
                        (shown === '—' ? missingMark() : escapeHtml(shown)) + '</td>';
                }
                const v = lossInputDisplayValue(row);
                return '<td class="orders-hold-loss-cell" title="' + escAttr(lossCellTooltip(row)) + '">' +
                    '<input type="number" step="0.01" class="form-control form-control-sm issue-loss-input" ' +
                    'value="' + escAttr(v) + '" data-original="' + escAttr(v) + '" ' +
                    'data-issue-id="' + escAttr(String(row.id)) + '" inputmode="decimal" ' +
                    'autocomplete="off" aria-label="Loss $">' +
                    '</td>';
            }

            async function saveTotalLossFromInput(input) {
                if (!showLossColumn) return;
                const id = input.getAttribute('data-issue-id');
                if (!id) return;
                const parsed = parseLossInput(input.value);
                const newDisplay = parsed == null ? '' : formatLossInputValue(parsed);
                const original = input.getAttribute('data-original') || '';
                if (newDisplay === original) {
                    input.value = original;
                    return;
                }
                const r = holdIssueRows.find(x => String(x.id) === String(id));
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/total-loss', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            total_loss: parsed
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Save failed');
                    }
                    if (r) {
                        r.total_loss = data.total_loss != null ? data.total_loss : null;
                    }
                    const next = lossInputDisplayValue(r || {
                        total_loss: data.total_loss,
                        amz_price: r?.amz_price
                    });
                    input.value = next;
                    input.setAttribute('data-original', next);
                    input.closest('td')?.setAttribute('title', lossCellTooltip(r || {}));
                } catch (e) {
                    alert(e.message || 'Could not save Loss $');
                    input.value = original;
                }
            }

            /**
             * Combined "Created By" cell: stacks the user name (top) with the
             * short "21 JUN" date label (bottom). Hover tooltip shows the full
             * timestamp, mirroring the all-issues page UX. Used when
             * $mergeCreatedAtIntoCreatedBy is true.
             */
            function combinedCreatedByCellHtml(row, dateField) {
                const name = String(row?.created_by ?? '').trim() || '—';
                const raw = String(row?.[dateField] ?? '').trim();
                const MONTH_NAMES = ['JAN','FEB','MAR','APR','MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC'];

                let day = null, monthIdx = null, year = null, hour = 0, minute = 0;
                if (raw) {
                    let m = raw.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{2,4})(?:\s+(\d{1,2}):(\d{2})(?::\d{2})?)?$/);
                    if (m) {
                        day = parseInt(m[1], 10);
                        monthIdx = parseInt(m[2], 10) - 1;
                        year = parseInt(m[3], 10);
                        hour = m[4] ? parseInt(m[4], 10) : 0;
                        minute = m[5] ? parseInt(m[5], 10) : 0;
                        if (year < 100) year += 2000;
                    } else {
                        m = raw.match(/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](\d{1,2}):(\d{2}))?/);
                        if (m) {
                            year = parseInt(m[1], 10);
                            monthIdx = parseInt(m[2], 10) - 1;
                            day = parseInt(m[3], 10);
                            hour = m[4] ? parseInt(m[4], 10) : 0;
                            minute = m[5] ? parseInt(m[5], 10) : 0;
                        }
                    }
                }

                let shortLabel = '';
                let isStale = false;
                if (day !== null && monthIdx !== null && monthIdx >= 0 && monthIdx <= 11) {
                    shortLabel = day + ' ' + MONTH_NAMES[monthIdx];
                    const dt = new Date(year, monthIdx, day, hour, minute, 0);
                    if (!Number.isNaN(dt.getTime())) {
                        isStale = (Date.now() - dt.getTime()) > 14 * 24 * 60 * 60 * 1000;
                    }
                }

                const dateHtml = shortLabel
                    ? '<div class="created-by-date' + (isStale ? ' is-stale' : '') + '">' +
                        escapeHtml(shortLabel) + '</div>'
                    : '';

                const titleParts = [];
                if (name && name !== '—') titleParts.push(name);
                if (raw) titleParts.push(raw);
                const titleAttr = titleParts.length
                    ? ' title="' + escAttr(titleParts.join(' · ')) + '"'
                    : '';

                return '<td class="orders-hold-col-created-by' + (historyBeforeCreatedBy ? ' qc-frozen-right qc-frozen-created-by' : '') + '"' + titleAttr + '>' +
                    '<div class="created-by-combo">' +
                    '<div class="created-by-name">' + escapeHtml(name) + '</div>' +
                    dateHtml +
                    '</div>' +
                    '</td>';
            }

            /**
             * Created At / Logged At table cell:
             *   • Short label  → "21 JUN" (day + uppercase 3-letter month).
             *   • Tooltip      → full original timestamp ("21-06-2026 04:07")
             *                    so users can still see the precise time on hover.
             *   • Stale rows   → red text if the timestamp is older than 14 days.
             *
             * Accepts either ISO ("2026-06-21 04:07[:ss]") or the legacy display
             * format ("21-06-2026 04:07[:ss]") that the server currently emits.
             */
            function issueRecordDateTdHtml(dateStr) {
                const raw = String(dateStr ?? '').trim();
                if (!raw) {
                    return '<td></td>';
                }

                // Try to find a Date from either format. We prefer regex so that
                // we don't depend on browser locale parsing.
                const MONTH_NAMES = ['JAN','FEB','MAR','APR','MAY','JUN','JUL','AUG','SEP','OCT','NOV','DEC'];
                let day = null, monthIdx = null, year = null, hour = 0, minute = 0;
                let m = raw.match(/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{2,4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$/);
                if (m) {
                    day      = parseInt(m[1], 10);
                    monthIdx = parseInt(m[2], 10) - 1;
                    year     = parseInt(m[3], 10);
                    hour     = m[4] ? parseInt(m[4], 10) : 0;
                    minute   = m[5] ? parseInt(m[5], 10) : 0;
                    if (year < 100) year += 2000;
                } else {
                    m = raw.match(/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?/);
                    if (m) {
                        year     = parseInt(m[1], 10);
                        monthIdx = parseInt(m[2], 10) - 1;
                        day      = parseInt(m[3], 10);
                        hour     = m[4] ? parseInt(m[4], 10) : 0;
                        minute   = m[5] ? parseInt(m[5], 10) : 0;
                    }
                }
                if (day === null || monthIdx === null || monthIdx < 0 || monthIdx > 11) {
                    return '<td class="orders-hold-col-created-at" title="' + escAttr(raw) + '">' +
                        escapeHtml(raw) + '</td>';
                }

                const dt = new Date(year, monthIdx, day, hour, minute, 0);
                const stale = !Number.isNaN(dt.getTime())
                    && (Date.now() - dt.getTime()) > 14 * 24 * 60 * 60 * 1000;
                const cls = 'orders-hold-col-created-at' + (stale ? ' text-danger' : '');
                const shortLabel = day + ' ' + MONTH_NAMES[monthIdx];
                return '<td class="' + cls + '" title="' + escAttr(raw) + '">' +
                    escapeHtml(shortLabel) +
                    '</td>';
            }

            // MKT column: logo only (name in the tooltip); falls back to the name when no logo is known.
            const marketplaceLogoOnly = @json((bool) ($marketplaceLogoOnly ?? false));
            const MARKETPLACE_LOGOS = @json($marketplaceLogoMap);

            function marketplaceLogoCellHtml(row) {
                const name = String(row.marketplace_1 ?? '').trim();
                if (!name) return '<td class="text-center">' + missingMark() + '</td>';
                const logo = MARKETPLACE_LOGOS[name.toLowerCase().replace(/[^a-z0-9]+/g, '')];
                if (!logo) return '<td title="' + escAttr(name) + '">' + escapeHtml(name) + '</td>';
                return '<td class="text-center" title="' + escAttr(name) + '">' +
                    '<img src="' + escAttr(logo) + '" alt="' + escAttr(name) + '" class="mkt-logo-img"></td>';
            }
            // Incentive: the badge (and its dot) open the pop-up with who claimed and how much; the monthly snapshots are listed there.
            const incentiveHistoryUrl = @json($incentiveHistoryUrl ?? null);
            document.getElementById('incentiveHistoryDot')?.addEventListener('click', (ev) => {
                ev.stopPropagation();
                openClaimsBadgeModal('incentive');
            });            // Carrier logos are saved locally in public/images/carriers (fetched once from the internet).
            const CARRIER_LOGOS = {
                USPS: @json(asset('images/carriers/usps.png')),
                FEDEX: @json(asset('images/carriers/fedex.png')),
                UPS: @json(asset('images/carriers/ups.png')),
                GOFO: @json(asset('images/carriers/gofo.png')),
            };
            const carrierLogoReadOnly = @json((bool) ($carrierLogoReadOnly ?? false));

            function carrierLogoCellHtml(row) {
                const v = String(row.issue_carrier ?? '').trim();
                if (!v) return '<td class="orders-hold-col-carrier text-center">' + missingMark() + '</td>';
                const logo = CARRIER_LOGOS[v.toUpperCase()];
                return '<td class="orders-hold-col-carrier text-center" title="' + escAttr(v) + '">' +
                    '<span class="carrier-logo-cell">' +
                    (logo ? '<img src="' + escAttr(logo) + '" alt="' + escAttr(v) + '" class="carrier-logo-img">' :
                        '<span class="carrier-logo-name">' + escapeHtml(v) + '</span>') +
                    '</span></td>';
            }

            function carrierSelectCellHtml(row) {
                if (carrierLogoReadOnly) return carrierLogoCellHtml(row);
                const v = String(row.issue_carrier ?? '').trim();
                let html = '<td class="orders-hold-col-carrier">' +
                    '<select class="form-select form-select-sm carrier-issue-carrier-select" data-issue-id="' + escAttr(
                        String(row.id)) + '" aria-label="Carrier">';
                html += '<option value=""' + (v === '' ? ' selected' : '') + '>—</option>';
                issueCarrierOptions.forEach((opt) => {
                    html += '<option value="' + escAttr(opt) + '"' + (v === opt ? ' selected' : '') + '>' +
                        escapeHtml(opt) + '</option>';
                });
                html += '</select></td>';
                return html;
            }

            async function saveIssueCarrierFromSelect(sel) {
                if (!showCarrierColumn) return;
                const id = sel.getAttribute('data-issue-id');
                if (!id) return;
                let newV = String(sel.value || '').trim();
                if (newV !== '' && issueCarrierOptions.indexOf(newV) === -1) {
                    newV = '';
                    sel.value = '';
                }
                const r = holdIssueRows.find(x => String(x.id) === String(id));
                const prev = r ? String(r.issue_carrier ?? '').trim() : '';
                if (newV === prev) return;
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) +
                    '/issue-carrier', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            issue_carrier: newV.length ? newV : null
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Save failed');
                    }
                    if (r) {
                        r.issue_carrier = newV;
                    }
                    buildCarrierFilters();
                    if (activeCarrierFilter) renderRows();
                } catch (e) {
                    alert(e.message || 'Could not save carrier');
                    sel.value = prev;
                }
            }

            function claimFiledCellHtml(row) {
                const filed = !!row.claim_filed;
                const dotClass = filed ? 'claim-filed-dot claim-filed-dot--on' : 'claim-filed-dot claim-filed-dot--off';
                return '<td class="text-center orders-hold-col-claim-filed">' +
                    '<button type="button" class="btn btn-link p-0 border-0 claim-filed-toggle" ' +
                    'data-issue-id="' + escAttr(String(row.id)) + '" data-claim-filed="' + (filed ? '1' : '0') + '" ' +
                    'title="' + escAttr(filed
                        ? ('Claim filed' + (row.claim_filed_at_display ? (' · ' + row.claim_filed_at_display) : '') + ' — click to mark as not filed')
                        : 'Not filed — click when claim is filed') + '">' +
                    '<span class="' + dotClass + '" aria-hidden="true"></span>' +
                    '</button></td>';
            }

            function claimableCellHtml(row) {
                const claimable = row.claimable !== false && row.claimable !== 0 && row.claimable !== '0';
                const dotClass = claimable ? 'claimable-dot claimable-dot--on' : 'claimable-dot claimable-dot--off';
                return '<td class="text-center orders-hold-col-claimable">' +
                    '<button type="button" class="btn btn-link p-0 border-0 claimable-toggle" ' +
                    'data-issue-id="' + escAttr(String(row.id)) + '" data-claimable="' + (claimable ? '1' : '0') +
                    '" title="' + escAttr(claimable ? 'Claimable — click to mark as not claimable' :
                        'Not claimable — click to mark as claimable') + '">' +
                    '<span class="' + dotClass + '" aria-hidden="true"></span>' +
                    '</button></td>';
            }

            const CLAIMABLE_REMARK_MAX_WORDS = 50;

            function countWords(value) {
                const t = String(value ?? '').trim();
                if (!t) return 0;
                return t.split(/\s+/).filter(Boolean).length;
            }

            function clampWords(value, maxWords) {
                const t = String(value ?? '').trim().replace(/\s+/g, ' ');
                if (!t) return '';
                const words = t.split(/\s+/).filter(Boolean);
                return words.length <= maxWords ? t : words.slice(0, maxWords).join(' ');
            }

            function claimableRemarkCellHtml(row) {
                const v = clampWords(String(row.claimable_remark ?? ''), CLAIMABLE_REMARK_MAX_WORDS);
                const words = countWords(v);
                const needReason = !rowIsClaimable(row) && words === 0;
                return '<td class="orders-hold-col-claimable-remark">' +
                    '<textarea class="form-control form-control-sm carrier-claimable-remark-input' +
                    (needReason ? ' is-incomplete' : '') + '" rows="2" ' +
                    'data-issue-id="' + escAttr(String(row.id)) + '" ' +
                    'placeholder="Why not claimable?" ' +
                    'title="Reason this case is not claimable (50 words max)" ' +
                    'aria-label="Not claimable reason">' + escapeHtml(v) + '</textarea>' +
                    '<div class="claimable-remark-count">' + words + '/' + CLAIMABLE_REMARK_MAX_WORDS + '</div>' +
                    '</td>';
            }

            function syncClaimableRemarkCount(textarea) {
                if (!textarea) return;
                const words = countWords(textarea.value);
                const countEl = textarea.parentElement
                    ? textarea.parentElement.querySelector('.claimable-remark-count')
                    : null;
                if (countEl) {
                    countEl.textContent = words + '/' + CLAIMABLE_REMARK_MAX_WORDS;
                }
                const id = textarea.getAttribute('data-issue-id');
                const r = holdIssueRows.find(x => String(x.id) === String(id));
                const claimable = r ? rowIsClaimable(r) : true;
                textarea.classList.toggle('is-incomplete', !claimable && words === 0);
            }

            async function saveClaimableRemarkFromInput(input) {
                if (!showClaimableRemarkColumn) return;
                const id = input.getAttribute('data-issue-id');
                if (!id) return;
                let newV = clampWords(input.value, CLAIMABLE_REMARK_MAX_WORDS);
                if (input.value !== newV) {
                    input.value = newV;
                }
                syncClaimableRemarkCount(input);
                const r = holdIssueRows.find(x => String(x.id) === String(id));
                const prev = r ? clampWords(String(r.claimable_remark ?? ''), CLAIMABLE_REMARK_MAX_WORDS) : '';
                if (newV === prev) return;
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) +
                        '/claimable-remark', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            claimable_remark: newV.length ? newV : null
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Save failed');
                    }
                    if (r) {
                        r.claimable_remark = data.claimable_remark ?? newV;
                    }
                    if (data.claimable_remark != null && String(data.claimable_remark) !== newV) {
                        input.value = String(data.claimable_remark);
                        syncClaimableRemarkCount(input);
                    }
                } catch (e) {
                    alert(e.message || 'Could not save notes');
                    input.value = prev;
                    syncClaimableRemarkCount(input);
                }
            }

            function ampUsdCellHtml(row) {
                const v = String(row.amp_usd ?? '').slice(0, 6);
                if (claimAmountsInModal) {
                    return '<td class="orders-hold-col-amp-usd text-center">' + (v ? escapeHtml(v) : missingMark()) + '</td>';
                }
                return '<td class="orders-hold-col-amp-usd">' +
                    '<input type="text" class="form-control form-control-sm carrier-amp-usd-input" maxlength="6" ' +
                    'value="' + escAttr(v) + '" data-issue-id="' + escAttr(String(row.id)) + '" ' +
                    'inputmode="text" autocomplete="off" aria-label="AMT USD">' +
                    '</td>';
            }

            async function saveAmpUsdFromInput(input) {
                if (!showAmpUsdColumn) return;
                const id = input.getAttribute('data-issue-id');
                if (!id) return;
                let newV = String(input.value || '').trim().slice(0, 6);
                if (input.value !== newV) {
                    input.value = newV;
                }
                const r = holdIssueRows.find(x => String(x.id) === String(id));
                const prev = r ? String(r.amp_usd ?? '').trim().slice(0, 6) : '';
                if (newV === prev) return;
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/amp-usd', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            amp_usd: newV.length ? newV : null
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Save failed');
                    }
                    if (r) {
                        r.amp_usd = newV;
                    }
                    loadClaimsStats();
                } catch (e) {
                    alert(e.message || 'Could not save AMT $');
                    input.value = prev;
                }
            }

            // ── "Amt Rec" (Amount Received): mirrors AMT $ ─────────────────────
            function amtRecCellHtml(row) {
                const v = String(row.amt_rec ?? '').slice(0, 6);
                if (claimAmountsInModal) {
                    return '<td class="orders-hold-col-amt-rec text-center">' + (v ? escapeHtml(v) : (row.claim_received ? missingMark() : '<span class="text-muted">—</span>')) + '</td>';
                }
                return '<td class="orders-hold-col-amt-rec">' +
                    '<input type="text" class="form-control form-control-sm carrier-amt-rec-input" maxlength="6" ' +
                    'value="' + escAttr(v) + '" data-issue-id="' + escAttr(String(row.id)) + '" ' +
                    'inputmode="text" autocomplete="off" aria-label="Amt Rec">' +
                    '</td>';
            }

            async function saveAmtRecFromInput(input) {
                if (!showAmtRecColumn) return;
                const id = input.getAttribute('data-issue-id');
                if (!id) return;
                let newV = String(input.value || '').trim().slice(0, 6);
                if (input.value !== newV) {
                    input.value = newV;
                }
                const r = holdIssueRows.find(x => String(x.id) === String(id));
                const prev = r ? String(r.amt_rec ?? '').trim().slice(0, 6) : '';
                if (newV === prev) return;
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/amt-rec', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            amt_rec: newV.length ? newV : null
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Save failed');
                    }
                    if (r) {
                        r.amt_rec = newV;
                    }
                } catch (e) {
                    alert(e.message || 'Could not save Amt Rec');
                    input.value = prev;
                }
            }

            function formatClaimsMoney(n) {
                const num = Number(n);
                if (Number.isNaN(num)) {
                    return '0';
                }
                return num.toLocaleString('en-US', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 0
                });
            }

            // Incentive (rupees) = claim received amount x INCENTIVE_RATE; follows whatever filters are active.
            const INCENTIVE_RATE = 1;

            function applyClaimsSummaryNumbers(filed, pending, received, notFiled) {
                const apply = (idCount, idAmt, bucket) => {
                    const elC = document.getElementById(idCount);
                    const elA = document.getElementById(idAmt);
                    if (elC) {
                        elC.textContent = String(bucket?.count ?? 0);
                    }
                    if (elA) {
                        elA.textContent = formatClaimsMoney(bucket?.amount ?? 0);
                    }
                };
                apply('carrierClaimsNotFiledCount', 'carrierClaimsNotFiledAmount', notFiled);
                apply('carrierClaimsFiledCount', 'carrierClaimsFiledAmount', filed);
                apply('carrierClaimsPendingCount', 'carrierClaimsPendingAmount', pending);
                // Claims Recd and Incentive come from the permanent ledger (by the day the claim was received), so a
                // received claim never drops out when the table filters or its created date change. The rows are only
                // the fallback when the ledger cannot be read.
                if (claimsLedgerUrl && ledgerState !== 'failed') {
                    scheduleLedgerBadges(false);
                    return;
                }
                apply('carrierClaimsReceivedCount', 'carrierClaimsReceivedAmount', received);
                const incEl = document.getElementById('carrierIncentiveAmount');
                if (incEl) {
                    // Incentive = the Claims Recd amount (Amt Rec), so the two boxes always match.
                    const incBase = received?.amount;
                    incEl.textContent = Math.round((Number(incBase) || 0) * INCENTIVE_RATE).toLocaleString('en-IN');
                }
            }

            function parseAmpUsdAmount(raw) {
                const s = String(raw ?? '').replace(/[^0-9.\-]/g, '');
                if (s === '' || s === '.' || s === '-') return 0;
                const v = parseFloat(s);
                return Number.isFinite(v) ? Math.round(v * 100) / 100 : 0;
            }

            const NOT_FILED_VALUE_PER_CLAIM = 90;

            function claimsSummaryFromRows(rows) {
                let filedC = 0;
                let filedA = 0;
                let pendingC = 0;
                let pendingA = 0;
                let receivedC = 0;
                let receivedA = 0;
                let receivedIncBase = 0;
                let notFiledC = 0;
                (rows || []).forEach((r) => {
                    const amt = parseAmpUsdAmount(r.amp_usd);
                    // Not Filed: claim not filed yet AND the case is claimable (non-claimable cases are not counted).
                    if (!r.claim_filed && rowIsClaimable(r)) {
                        notFiledC += 1;
                    }
                    if (r.claim_filed) {
                        filedC += 1;
                        filedA += amt;
                    }
                    if (r.claim_filed && !r.claim_received) {
                        pendingC += 1;
                        pendingA += amt;
                    }
                    if (r.claim_received) {
                        receivedC += 1;
                        // Recd box = amount actually received (Amt Rec column); Incentive keeps using AMT $.
                        receivedA += parseAmpUsdAmount(r.amt_rec);
                        receivedIncBase += amt;
                    }
                });
                return {
                    // Not Filed is valued at a flat $90 per claim, not at the AMT $ column.
                    notFiled: { count: notFiledC, amount: notFiledC * NOT_FILED_VALUE_PER_CLAIM },
                    filed: { count: filedC, amount: filedA },
                    pending: { count: pendingC, amount: pendingA },
                    received: { count: receivedC, amount: receivedA, incentive_base: receivedIncBase },
                };
            }

            // Red count under each column title = how many of the rows currently shown have that data missing.
            const MISSING_RULES = {
                'sku': (r) => !String(r.sku ?? '').trim(),
                'ord': (r) => !String(r.order_number ?? '').trim(),
                'loss$': (r) => lossCellDisplay(r) === '\u2014',
                'qty': (r) => r.order_qty == null || r.order_qty === '',
                'mkt': (r) => !String(r.marketplace_1 ?? '').trim(),
                'issue?': (r) => !String(r.what_happened ?? '').trim(),
                'carrier': (r) => !String(r.issue_carrier ?? '').trim(),
                'tracking': (r) => !String(r.tracking_number ?? '').trim(),
                'labeldate': (r) => !String(r.label_date_display ?? '').trim(),
                'amt$': (r) => !String(r.amp_usd ?? '').trim(),
                'amtrec': (r) => !!r.claim_received && !String(r.amt_rec ?? '').trim(),
                'createdby': (r) => !String(r.created_by ?? '').trim(),
            };
            let missingHeaderCells = null;

            function updateMissingCounts(rows) {
                if (!highlightMissing) return;
                const table = tableBody ? tableBody.closest('table') : null;
                if (!table) return;
                if (missingHeaderCells === null) {
                    missingHeaderCells = [];
                    table.querySelectorAll('thead th').forEach((th) => {
                        const key = (th.textContent || '').replace(/\s+/g, '').toLowerCase();
                        if (!MISSING_RULES[key]) return;
                        const badge = document.createElement('span');
                        badge.className = 'missing-count d-none';
                        th.appendChild(badge);
                        missingHeaderCells.push({ key, badge });
                    });
                }
                const list = rows || [];
                missingHeaderCells.forEach(({ key, badge }) => {
                    let n = 0;
                    for (let i = 0; i < list.length; i++) {
                        if (MISSING_RULES[key](list[i])) n++;
                    }
                    badge.textContent = String(n);
                    badge.title = n + ' row' + (n === 1 ? '' : 's') + ' with missing data';
                    badge.classList.toggle('d-none', n === 0);
                });
            }
            function refreshDateFilteredClaimsSummary(rows) {
                // The Filed / Pending / Recd boxes always total exactly the rows left after every filter
                // (period, carrier, claimable / filed / recd, search) — same rows as the table and the count.
                updateMissingCounts(rows);
                if (!showClaimsSummaryBadges || !holdIssueRows.length) return;
                const summary = claimsSummaryFromRows(rows);
                applyClaimsSummaryNumbers(summary.filed, summary.pending, summary.received, summary.notFiled);
            }

            async function loadClaimsStats() {
                if (!showClaimsSummaryBadges || !claimsStatsUrl) {
                    return;
                }
                if (holdIssueRows.length) {
                    refreshDateFilteredClaimsSummary(getFilteredRows());
                    return;
                }
                try {
                    const res = await fetch(claimsStatsUrl, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    const data = await res.json().catch(() => null);
                    if (!res.ok || !data) {
                        return;
                    }
                    const f = data.filed || {};
                    const p = data.pending || {};
                    const r = data.received || {};
                    applyClaimsSummaryNumbers(
                        { count: f.count, amount: f.amount },
                        { count: p.count, amount: p.amount },
                        { count: r.count, amount: r.amount, incentive_base: r.incentive_base }
                    );
                } catch (e) {
                    /* silent */ }
            }

            // Claim Recd dot: red = not received (click to request), amber = waiting for the president, green = received.
            // A green dot is locked: only the president can switch it off, so it cannot flip back to red by a stray click.
            function claimReceivedCellHtml(row) {
                const received = !!row.claim_received;
                const pending = !received && row.claim_recd_status === 'pending';
                let dotClass;
                let title;
                let action = '';
                if (received) {
                    dotClass = 'claim-received-dot claim-received-dot--on';
                    title = 'Claim Recd' + (row.claim_received_at_display ? (' · ' + row.claim_received_at_display) : '') +
                        (row.claim_recd_approved_by ? (' · approved by ' + row.claim_recd_approved_by) : '') +
                        (IS_PRESIDENT ? ' — click to switch off' : ' — locked, only ' + PRESIDENT_EMAIL + ' can switch it off');
                    if (IS_PRESIDENT) action = 'revert';
                } else if (pending) {
                    dotClass = 'claim-received-dot claim-received-dot--pending';
                    title = 'Claim Recd requested' + (row.claim_recd_by ? (' by ' + row.claim_recd_by) : '') +
                        (row.claim_recd_requested_at_display ? (' · ' + row.claim_recd_requested_at_display) : '') +
                        ' — waiting for approval by ' + PRESIDENT_EMAIL + (IS_PRESIDENT ? ' (click to approve or reject)' : '');
                    if (IS_PRESIDENT) action = 'decide';
                } else {
                    dotClass = 'claim-received-dot claim-received-dot--off';
                    title = 'Not Recd — click when the claim is received (needs approval by ' + PRESIDENT_EMAIL + ')';
                    action = 'request';
                }
                return '<td class="text-center orders-hold-col-claim-received">' +
                    '<button type="button" class="btn btn-link p-0 border-0 claim-recd-btn' + (action ? '' : ' is-locked') + '" ' +
                    'data-issue-id="' + escAttr(String(row.id)) + '" data-action="' + action + '" ' +
                    (action ? '' : 'aria-disabled="true" ') +
                    'title="' + escAttr(title) + '">' +
                    '<span class="' + dotClass + '" aria-hidden="true"></span>' +
                    '</button></td>';
            }

            // One step of the Recd flow: request (anybody) / approve / reject / revert (president only).
            async function sendClaimRecdAction(id, action) {
                const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/claim-received', {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ action: action }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw new Error(data.message || 'Update failed');
                }
                const r = holdIssueRows.find(x => String(x.id) === String(id));
                if (r) {
                    r.claim_received = !!data.claim_received;
                    r.claim_received_at = data.claim_received_at || null;
                    r.claim_received_at_display = data.claim_received_at_display || null;
                    r.claim_recd_status = data.claim_recd_status || '';
                    r.claim_recd_by = data.claim_recd_by || null;
                    r.claim_recd_requested_at_display = data.claim_recd_requested_at_display || null;
                    r.claim_recd_approved_by = data.claim_recd_approved_by || null;
                }
                return { data, row: r };
            }

            async function patchClaimReceivedToggle(btn) {
                const id = btn.getAttribute('data-issue-id');
                let action = btn.getAttribute('data-action') || '';
                if (!action) {
                    alert('This claim is locked. Only ' + PRESIDENT_EMAIL + ' can change it.');
                    return;
                }
                const r0 = holdIssueRows.find(x => String(x.id) === String(id));
                const label = r0 ? (String(r0.sku || '') + (r0.order_number ? ' · ' + r0.order_number : '')) : ('#' + id);
                if (action === 'request') {
                    if (!window.confirm('Mark the claim for ' + label + ' as received?\n\nIt is sent to ' + PRESIDENT_EMAIL + ' for approval and stays locked: you cannot switch it back.')) return;
                } else if (action === 'decide') {
                    if (window.confirm('Approve the claim for ' + label + ' as received?\n\nOK = approve (counts in Claims Recd and Incentive)\nCancel = do not approve')) {
                        action = 'approve';
                    } else if (window.confirm('Reject the request for ' + label + ' instead?\n\nIt goes back to red and can be requested again.')) {
                        action = 'reject';
                    } else {
                        return;
                    }
                } else if (action === 'revert') {
                    if (!window.confirm('Switch the received claim for ' + label + ' off?\n\nIt stays in the history, but stops counting in Claims Recd and Incentive.')) return;
                }
                try {
                    const { row } = await sendClaimRecdAction(id, action);
                    const td = btn.closest('td');
                    if (td && row) {
                        td.innerHTML = claimReceivedCellHtml(row).replace(/^<td[^>]*>/, '').replace(/<\/td>$/, '');
                    }
                    ledgerKey = '';
                    loadClaimsStats();
                    buildClaimDotFilters();
                    if (anyClaimDotFilterActive()) renderRows();
                } catch (e) {
                    alert(e.message || 'Could not update Claim Recd');
                }
            }

            // ── Claims Recd and Incentive badges: totals from the permanent ledger ──
            function ledgerQuery(from, to, carrier) {
                const p = new URLSearchParams();
                if (from) p.set('from', from);
                if (to) p.set('to', to);
                if (carrier) p.set('carrier', carrier);
                return p.toString();
            }

            function scheduleLedgerBadges(force) {
                clearTimeout(ledgerTimer);
                ledgerTimer = setTimeout(() => loadLedgerBadges(force), 250);
            }

            async function loadLedgerBadges(force) {
                if (!claimsLedgerUrl || !showClaimsSummaryBadges) return;
                const qs = ledgerQuery(activeDateFrom, activeDateTo, activeCarrierFilter);
                if (!force && qs === ledgerKey && ledgerState === 'ok') return;
                ledgerKey = qs;
                const seq = ++ledgerSeq;
                try {
                    const res = await fetch(claimsLedgerUrl + (claimsLedgerUrl.indexOf('?') === -1 ? '?' : '&') + qs, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const data = await res.json().catch(() => null);
                    if (seq !== ledgerSeq) return;
                    if (!res.ok || !data || !data.totals) throw new Error('ledger');
                    ledgerState = 'ok';
                    const set = (id, text) => { const el = document.getElementById(id); if (el) el.textContent = text; };
                    set('carrierClaimsReceivedCount', String(data.totals.count || 0));
                    set('carrierClaimsReceivedAmount', formatClaimsMoney(data.totals.amount || 0));
                    set('carrierIncentiveAmount', Math.round(Number(data.totals.incentive) || 0).toLocaleString('en-IN'));
                } catch (e) {
                    if (seq !== ledgerSeq) return;
                    // The ledger could not be read: show the numbers worked out from the rows instead.
                    ledgerState = 'failed';
                    refreshDateFilteredClaimsSummary(getFilteredRows());
                }
            }

            // ── Badge pop-up: only that badge's data, with the page filters (or its own date range for Recd / Incentive) ──
            const CBM_TITLES = {
                notfiled: 'Not Filed — claimable cases whose claim is not filed yet',
                filed: 'Claims Filed',
                pending: 'Pending Claims — filed, not received yet',
                received: 'Claims Recd — history of received claims',
                incentive: 'Incentive — who claimed and how much',
            };
            let cbmType = '';
            let cbmModal = null;

            function cbmYmd(d) {
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            }

            function cbmDmy(ymd) {
                const m = String(ymd || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
                return m ? (m[3] + '-' + m[2] + '-' + m[1]) : String(ymd || '');
            }

            function cbmFiltersText() {
                const parts = [];
                parts.push(activeCarrierFilter ? (activeCarrierFilter === CARRIER_FILTER_EMPTY ? 'Carrier: unset' : 'Carrier: ' + activeCarrierFilter) : 'All carriers');
                if (activeDateFrom || activeDateTo) {
                    parts.push('Created ' + (activeDateFrom ? cbmDmy(activeDateFrom) : '…') + ' to ' + (activeDateTo ? cbmDmy(activeDateTo) : '…'));
                } else {
                    parts.push('All time');
                }
                if (activeSearchQuery) parts.push('Search: "' + activeSearchQuery + '"');
                if (activeClaimableFilter) parts.push('Claimable: ' + activeClaimableFilter);
                if (activeClaimFiledFilter) parts.push('Filed: ' + activeClaimFiledFilter);
                if (activeClaimReceivedFilter) parts.push('Recd: ' + activeClaimReceivedFilter);
                return parts.join(' · ');
            }

            function cbmMoney(n) {
                return '$' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
            }

            function cbmRupees(n) {
                return '\u20B9' + (Math.round((Number(n) || 0) * 100) / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 });
            }

            function cbmTable(headers, rowsHtml, empty) {
                if (!rowsHtml.length) return '<div class="text-muted small p-3">' + escapeHtml(empty) + '</div>';
                return '<div class="cbm-scroll"><table class="table table-sm table-hover align-middle mb-0"><thead><tr>' +
                    headers.map(h => '<th>' + escapeHtml(h) + '</th>').join('') + '</tr></thead><tbody>' +
                    rowsHtml.join('') + '</tbody></table></div>';
            }

            // Not Filed / Claims Filed / Pending: the rows behind the number, exactly as the badge counted them.
            function renderCbmRows(type) {
                let rows = getFilteredRows();
                if (type === 'notfiled') rows = rows.filter(r => !r.claim_filed && rowIsClaimable(r));
                else if (type === 'filed') rows = rows.filter(r => !!r.claim_filed);
                else rows = rows.filter(r => !!r.claim_filed && !r.claim_received);
                let total = 0;
                const html = rows.map(r => {
                    const amt = type === 'notfiled' ? NOT_FILED_VALUE_PER_CLAIM : parseAmpUsdAmount(r.amp_usd);
                    total += amt;
                    return '<tr><td>' + escapeHtml(r.sku || '') + '</td><td>' + escapeHtml(r.order_number || '') + '</td><td>' +
                        escapeHtml(r.marketplace_1 || '') + '</td><td>' + escapeHtml(r.issue_carrier || '') + '</td><td>' +
                        escapeHtml(r.what_happened || '') + '</td><td class="text-end">' + escapeHtml(cbmMoney(amt)) + '</td><td>' +
                        escapeHtml(r.claim_filed_at_display || '') + '</td><td>' + escapeHtml(r.created_by || '') + '</td><td>' +
                        escapeHtml(r.created_at || '') + '</td></tr>';
                });
                document.getElementById('cbmMeta').textContent = cbmFiltersText();
                document.getElementById('cbmBody').innerHTML = cbmTable(
                    ['SKU', 'Order', 'MKT', 'Carrier', 'Issue', type === 'notfiled' ? 'Value (flat)' : 'AMT $', 'Filed on', 'Created by', 'Created'],
                    html, 'No claims in this group for the current filters.');
                document.getElementById('cbmTotal').textContent = rows.length + ' claim' + (rows.length === 1 ? '' : 's') + ' · ' + cbmMoney(total);
            }

            function cbmApplyDefaultRange() {
                // Same dates as the page (L30 / L60 / L90 / All time), but by the day the claim was RECEIVED.
                document.getElementById('cbmFrom').value = activeDateFrom || '';
                document.getElementById('cbmTo').value = activeDateTo || '';
            }

            async function loadCbmLedger() {
                const body = document.getElementById('cbmBody');
                body.innerHTML = '<div class="text-muted small"><span class="spinner-border spinner-border-sm me-2"></span>Loading…</div>';
                const from = document.getElementById('cbmFrom').value;
                const to = document.getElementById('cbmTo').value;
                const type = cbmType;
                let data = null;
                try {
                    const res = await fetch(claimsLedgerUrl + (claimsLedgerUrl.indexOf('?') === -1 ? '?' : '&') + ledgerQuery(from, to, activeCarrierFilter), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    data = await res.json().catch(() => null);
                    if (!res.ok || !data) throw new Error('Could not load the history.');
                } catch (e) {
                    body.innerHTML = '<div class="alert alert-danger small mb-0">' + escapeHtml(e.message || 'Could not load the history.') + '</div>';
                    return;
                }
                if (type !== cbmType) return;
                const range = (from || to) ? ((from ? cbmDmy(from) : 'the beginning') + ' to ' + (to ? cbmDmy(to) : 'today')) : 'all time';
                document.getElementById('cbmMeta').textContent = 'Claims received ' + range + ' · ' +
                    (activeCarrierFilter ? (activeCarrierFilter === CARRIER_FILTER_EMPTY ? 'carrier unset' : activeCarrierFilter) : 'all carriers') +
                    ' · kept as history, not tied to the table filters or the issue date';
                const t = data.totals || { count: 0, amount: 0, incentive: 0, by_user: [] };
                let html = '';

                if ((data.pending || []).length) {
                    html += '<div class="fw-bold small mb-1">Waiting for approval by ' + escapeHtml(data.president_email || PRESIDENT_EMAIL) + ' <span class="cbm-pill">' + data.pending.length + '</span></div>';
                    html += cbmTable(['SKU', 'Order', 'Carrier', 'Requested by', 'Requested', IS_PRESIDENT ? 'Decision' : ''],
                        data.pending.map(p => '<tr><td>' + escapeHtml(p.sku || '') + '</td><td>' + escapeHtml(p.order_number || '') + '</td><td>' +
                            escapeHtml(p.carrier || '') + '</td><td>' + escapeHtml(p.claimed_by || '') + '</td><td>' + escapeHtml(p.requested_at || '') + '</td><td>' +
                            (IS_PRESIDENT
                                ? '<button type="button" class="btn btn-sm btn-success py-0 me-1" data-cbm-decide="approve" data-issue-id="' + escAttr(String(p.issue_id)) + '">Approve</button>' +
                                  '<button type="button" class="btn btn-sm btn-outline-danger py-0" data-cbm-decide="reject" data-issue-id="' + escAttr(String(p.issue_id)) + '">Reject</button>'
                                : '') + '</td></tr>'), '');
                    html += '<div class="mb-3"></div>';
                }

                if (type === 'incentive') {
                    html += '<div class="fw-bold small mb-1">Per person (rate: \u20B9' + escapeHtml(String(data.rate ?? 1)) + ' per received claim dollar)</div>';
                    html += cbmTable(['Claimed by', 'Claims', 'Amount received', 'Incentive'],
                        (t.by_user || []).map(u => '<tr><td>' + escapeHtml(u.name) + '</td><td>' + u.count + '</td><td>' + escapeHtml(cbmMoney(u.amount)) +
                            '</td><td class="fw-bold">' + escapeHtml(cbmRupees(u.incentive)) + '</td></tr>'),
                        'No claim was received in this period.');
                    html += '<div class="mb-3"></div><div class="fw-bold small mb-1">Every claim</div>';
                }
                html += cbmTable(
                    type === 'incentive'
                        ? ['Received on', 'Claimed by', 'SKU', 'Order', 'Amount received', 'Incentive']
                        : ['Received on', 'SKU', 'Order', 'MKT', 'Carrier', 'Amount received', 'Claimed by', 'Approved by'],
                    (data.entries || []).map(e => type === 'incentive'
                        ? '<tr><td>' + escapeHtml(e.received_at || '') + '</td><td>' + escapeHtml(e.claimed_by || '') + '</td><td>' + escapeHtml(e.sku || '') +
                          '</td><td>' + escapeHtml(e.order_number || '') + '</td><td>' + escapeHtml(cbmMoney(e.amount)) + '</td><td class="fw-bold">' + escapeHtml(cbmRupees(e.incentive)) + '</td></tr>'
                        : '<tr><td>' + escapeHtml(e.received_at || '') + '</td><td>' + escapeHtml(e.sku || '') + '</td><td>' + escapeHtml(e.order_number || '') +
                          '</td><td>' + escapeHtml(e.marketplace || '') + '</td><td>' + escapeHtml(e.carrier || '') + '</td><td>' +
                          (Number(e.amount) > 0 ? escapeHtml(cbmMoney(e.amount)) : '<span class="text-danger" title="Amt Rec is empty">—</span>') +
                          '</td><td>' + escapeHtml(e.claimed_by || '') + '</td><td>' + escapeHtml(e.approved_by || '') + '</td></tr>'),
                    'No claim was received in this period.');

                body.innerHTML = html + '<div id="cbmSnapshots"></div>';
                document.getElementById('cbmTotal').textContent = t.count + ' claim' + (t.count === 1 ? '' : 's') + ' · ' + cbmMoney(t.amount) +
                    (type === 'incentive' ? ' · Incentive ' + cbmRupees(t.incentive) : '');

                if (type === 'incentive' && incentiveHistoryUrl) loadCbmSnapshots();
            }

            // The monthly snapshots saved on the 1st of every month (older history, kept as it was).
            async function loadCbmSnapshots() {
                const holder = document.getElementById('cbmSnapshots');
                if (!holder) return;
                try {
                    const res = await fetch(incentiveHistoryUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const data = await res.json().catch(() => null);
                    const list = res.ok && data && Array.isArray(data.history) ? data.history : [];
                    if (!list.length || !document.getElementById('cbmSnapshots')) return;
                    holder.innerHTML = '<div class="mb-3"></div><div class="fw-bold small mb-1">Monthly snapshots (saved on the 1st of every month)</div>' +
                        cbmTable(['Date', 'L30 claims', 'Incentive'], list.map(h => '<tr><td>' + escapeHtml(cbmDmy(h.date)) + '</td><td>' +
                            Number(h.count || 0) + '</td><td>' + escapeHtml(cbmRupees(h.incentive)) + '</td></tr>'), '');
                } catch (e) { /* the snapshots are optional */ }
            }

            function openClaimsBadgeModal(type) {
                const modalEl = document.getElementById('claimsBadgeModal');
                if (!modalEl || !CBM_TITLES[type]) return;
                cbmType = type;
                document.getElementById('claimsBadgeModalLabel').textContent = CBM_TITLES[type];
                const ledgerView = type === 'received' || type === 'incentive';
                document.getElementById('cbmRange').classList.toggle('d-none', !ledgerView);
                document.getElementById('cbmTotal').textContent = '';
                cbmModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                cbmModal.show();
                if (ledgerView && claimsLedgerUrl) {
                    cbmApplyDefaultRange();
                    loadCbmLedger();
                } else {
                    document.getElementById('cbmRange').classList.add('d-none');
                    renderCbmRows(ledgerView ? 'filed' : type);
                }
            }

            (function bindClaimsBadgeModal() {
                document.querySelectorAll('[data-claims-badge]').forEach((el) => {
                    el.addEventListener('click', () => openClaimsBadgeModal(el.getAttribute('data-claims-badge')));
                    el.addEventListener('keydown', (ev) => {
                        if (ev.key === 'Enter' || ev.key === ' ') {
                            ev.preventDefault();
                            openClaimsBadgeModal(el.getAttribute('data-claims-badge'));
                        }
                    });
                });
                document.getElementById('cbmApply')?.addEventListener('click', () => loadCbmLedger());
                document.querySelectorAll('[data-cbm-days]').forEach((b) => {
                    b.addEventListener('click', () => {
                        const d = b.getAttribute('data-cbm-days');
                        if (d === 'all') {
                            document.getElementById('cbmFrom').value = '';
                            document.getElementById('cbmTo').value = '';
                        } else {
                            const to = new Date();
                            const from = new Date();
                            from.setDate(from.getDate() - parseInt(d, 10));
                            document.getElementById('cbmFrom').value = cbmYmd(from);
                            document.getElementById('cbmTo').value = cbmYmd(to);
                        }
                        loadCbmLedger();
                    });
                });
                document.getElementById('cbmBody')?.addEventListener('click', async (ev) => {
                    const btn = ev.target.closest('[data-cbm-decide]');
                    if (!btn) return;
                    const action = btn.getAttribute('data-cbm-decide');
                    const id = btn.getAttribute('data-issue-id');
                    if (!window.confirm((action === 'approve' ? 'Approve' : 'Reject') + ' this Claim Recd request?')) return;
                    btn.disabled = true;
                    try {
                        await sendClaimRecdAction(id, action);
                        ledgerKey = '';
                        loadClaimsStats();
                        renderRows();
                        loadCbmLedger();
                    } catch (e) {
                        btn.disabled = false;
                        alert(e.message || 'Could not update the claim');
                    }
                });
            })();

            async function patchClaimFiledToggle(btn) {
                const id = btn.getAttribute('data-issue-id');
                const current = btn.getAttribute('data-claim-filed') === '1';
                const next = !current;
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/claim-filed', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            claim_filed: next
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Update failed');
                    }
                    btn.setAttribute('data-claim-filed', next ? '1' : '0');
                    const dot = btn.querySelector('.claim-filed-dot');
                    if (dot) {
                        dot.classList.toggle('claim-filed-dot--on', next);
                        dot.classList.toggle('claim-filed-dot--off', !next);
                    }
                    const r = holdIssueRows.find(x => String(x.id) === String(id));
                    if (r) {
                        r.claim_filed = next;
                        r.claim_filed_at = data.claim_filed_at || null;
                        r.claim_filed_at_display = data.claim_filed_at_display || null;
                    }
                    btn.title = next
                        ? ('Claim filed' + (data.claim_filed_at_display ? (' · ' + data.claim_filed_at_display) : '') + ' — click to mark as not filed')
                        : 'Not filed — click when claim is filed';
                    loadClaimsStats();
                    buildClaimDotFilters();
                    if (anyClaimDotFilterActive()) renderRows();
                } catch (e) {
                    alert(e.message || 'Could not update claim status');
                }
            }

            async function patchClaimableToggle(btn) {
                const id = btn.getAttribute('data-issue-id');
                const current = btn.getAttribute('data-claimable') === '1';
                const next = !current;
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(id) + '/claimable', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            claimable: next
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Update failed');
                    }
                    btn.setAttribute('data-claimable', next ? '1' : '0');
                    const dot = btn.querySelector('.claimable-dot');
                    if (dot) {
                        dot.classList.toggle('claimable-dot--on', next);
                        dot.classList.toggle('claimable-dot--off', !next);
                    }
                    btn.title = next ? 'Claimable — click to mark as not claimable' :
                        'Not claimable — click to mark as claimable';
                    const r = holdIssueRows.find(x => String(x.id) === String(id));
                    if (r) {
                        r.claimable = next;
                    }
                    const remarkTa = tableBody.querySelector(
                        '.carrier-claimable-remark-input[data-issue-id="' + String(id) + '"]'
                    );
                    if (remarkTa) {
                        syncClaimableRemarkCount(remarkTa);
                    }
                    buildClaimDotFilters();
                    if (anyClaimDotFilterActive()) renderRows();
                } catch (e) {
                    alert(e.message || 'Could not update claimable status');
                }
            }

            function statusDotCellHtml(isAvailable, tooltipText) {
                const cls = isAvailable ? 'status-dot-available' : 'status-dot-missing';
                const tip = String(tooltipText ?? '').trim();
                const titleVal = tip || (!isAvailable ? 'No data' : '');
                const titleAttr = titleVal ? ' title="' + escAttr(titleVal) + '"' : '';
                const aria = isAvailable ? 'Has data' : 'No data';
                return '<i class="bi bi-search status-dot-indicator ' + cls + '"' + titleAttr +
                    ' role="img" aria-label="' + escAttr(aria) + '"></i>';
            }

            /** CTN Pkg — magnifying glass only; edit via modal CTN Pkg field. */
            function qcCtnInstrCell(row, listKind) {
                const pid = row.product_master_id;
                const instrRaw = String(row.ctn_instructions || '');
                const instr = instrRaw.trim();
                let tip;
                if (!pid) {
                    tip = 'No matching product_master row';
                } else {
                    tip = instr.length > 0 ? instrRaw : 'No instructions';
                }
                const has = !!(pid && instr.length > 0);
                const iconHtml = statusDotCellHtml(has, tip);
                return '<td class="qc-ctn-instr-cell text-center">' + iconHtml + '</td>';
            }

            /** item pkg — same source as /dim-wt-master (instructions_item_pkg table). */
            function qcItemPkgCell(row) {
                const raw = row.instructions_item_pkg != null ? String(row.instructions_item_pkg).trim() : '';
                const has = raw !== '';
                const iconHtml = statusDotCellHtml(has, has ? raw : 'No instructions available');
                return '<td class="qc-item-pkg-cell text-center">' + iconHtml + '</td>';
            }

            /** QC Enhance — same source as /quality-enhance/list (quality_enhance.values). */
            function qcEnhanceTooltip(row) {
                const issue = row.qc_enhance_issue != null ? String(row.qc_enhance_issue).trim() : '';
                const actionReq = row.qc_enhance_action_req != null ? String(row.qc_enhance_action_req).trim() : '';
                const statusRemark = row.qc_enhance_status_remark != null ? String(row.qc_enhance_status_remark).trim() : '';
                const parts = [];
                if (issue) parts.push('Issue: ' + issue);
                if (actionReq) parts.push('Action Req: ' + actionReq);
                if (statusRemark) parts.push('Status Remark: ' + statusRemark);
                return parts.join('\n');
            }

            function qcEnhanceCell(row) {
                const tip = qcEnhanceTooltip(row);
                const has = tip !== '';
                const iconHtml = statusDotCellHtml(has, has ? tip : 'No QC Enhance data');
                return '<td class="qc-enhance-cell text-center">' + iconHtml + '</td>';
            }

            function syncModalClaimableRemarkCount() {
                const ta = document.getElementById('hold_issue_claimable_remark');
                const cnt = document.getElementById('hold_issue_claimable_remark_count');
                if (ta && cnt) cnt.textContent = countWords(ta.value) + '/' + CLAIMABLE_REMARK_MAX_WORDS;
            }

            function setModalClaimableRemark(record) {
                if (!claimableRemarkInModal) return;
                const wrap = document.getElementById('hold_issue_claimable_remark_wrap');
                const ta = document.getElementById('hold_issue_claimable_remark');
                if (!wrap || !ta) return;
                if (record) {
                    ta.value = clampWords(String(record.claimable_remark ?? ''), CLAIMABLE_REMARK_MAX_WORDS);
                    wrap.classList.remove('d-none');
                } else {
                    ta.value = '';
                    wrap.classList.add('d-none');
                }
                syncModalClaimableRemarkCount();
            }

            function setModalClaimAmounts(record) {
                if (!claimAmountsInModal) return;
                [['hold_issue_amp_usd', 'amp_usd'], ['hold_issue_amt_rec', 'amt_rec']].forEach(([id, key]) => {
                    const inp = document.getElementById(id);
                    const wrap = document.getElementById(id + '_wrap');
                    if (!inp || !wrap) return;
                    inp.value = record ? String(record[key] ?? '').slice(0, 6) : '';
                    wrap.classList.toggle('d-none', !record);
                });
            }

            async function saveClaimAmountsFromModal() {
                if (!claimAmountsInModal || editingIssueId === null) return;
                const r = holdIssueRows.find(x => String(x.id) === String(editingIssueId));
                const fields = [['hold_issue_amp_usd', 'amp_usd', '/amp-usd'], ['hold_issue_amt_rec', 'amt_rec', '/amt-rec']];
                let changed = false;
                for (const [id, key, path] of fields) {
                    const inp = document.getElementById(id);
                    if (!inp) continue;
                    const newV = String(inp.value || '').trim().slice(0, 6);
                    const prev = r ? String(r[key] ?? '').trim().slice(0, 6) : '';
                    if (newV === prev) continue;
                    try {
                        const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(editingIssueId) + path, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ [key]: newV.length ? newV : null }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) throw new Error(data.message || 'Save failed');
                        if (r) r[key] = newV;
                        changed = true;
                    } catch (e) {
                        showAlert(e.message || 'Could not save claim amount');
                    }
                }
                if (changed) loadClaimsStats();
            }
            async function saveClaimableRemarkFromModal() {
                if (!claimableRemarkInModal || editingIssueId === null) return;
                const ta = document.getElementById('hold_issue_claimable_remark');
                if (!ta) return;
                const newV = clampWords(ta.value, CLAIMABLE_REMARK_MAX_WORDS);
                const r = holdIssueRows.find(x => String(x.id) === String(editingIssueId));
                const prev = r ? clampWords(String(r.claimable_remark ?? ''), CLAIMABLE_REMARK_MAX_WORDS) : '';
                if (newV === prev) return;
                try {
                    const res = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(editingIssueId) +
                        '/claimable-remark', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ claimable_remark: newV.length ? newV : null }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(data.message || 'Save failed');
                    if (r) r.claimable_remark = data.claimable_remark ?? newV;
                } catch (e) {
                    showAlert(e.message || 'Could not save notes');
                }
            }

            document.addEventListener('input', (event) => {
                if (!claimableRemarkInModal) return;
                const ta = event.target.closest('#hold_issue_claimable_remark');
                if (!ta) return;
                if (countWords(ta.value) > CLAIMABLE_REMARK_MAX_WORDS) {
                    ta.value = clampWords(ta.value, CLAIMABLE_REMARK_MAX_WORDS);
                }
                syncModalClaimableRemarkCount();
            });
            async function saveCtnPkgFromModal() {
                if (!ctnPkgInput) return;
                const productId = productMasterIdInput ? parseInt(productMasterIdInput.value, 10) : NaN;
                const sku = (skuInput?.value || '').trim();
                const parent = (parentInput?.value || '').trim();
                const newV = (ctnPkgInput.value || '').trim().slice(0, 100);
                if (!sku || Number.isNaN(productId) || productId <= 0) return;
                try {
                    const res = await fetch('/dim-wt-master/update', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            product_id: productId,
                            sku: sku,
                            parent: parent || '',
                            ctn_instructions: newV.length ? newV : null,
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'Failed to save CTN PKG');
                    }
                    ctnPkgInput.title = newV.length ? newV : 'No instructions';
                } catch (e) {
                    console.error(e);
                    showAlert(e.message || 'Issue saved, but CTN PKG could not be updated.');
                }
            }

            async function saveInstructionPkgFromModal() {
                if (!instructionPkgInput) return;
                const productId = productMasterIdInput ? parseInt(productMasterIdInput.value, 10) : NaN;
                const sku = (skuInput?.value || '').trim();
                const newV = (instructionPkgInput.value || '').trim().slice(0, 2000);
                if (!sku || Number.isNaN(productId) || productId <= 0) return;
                try {
                    const res = await fetch('/instructions-item-pkg/update', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            product_id: productId,
                            sku: sku,
                            instructions: newV,
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || data.success === false) {
                        throw new Error(data.message || 'Failed to save Instruction PKG');
                    }
                    instructionPkgInput.title = newV.length ? newV : 'No instructions';
                } catch (e) {
                    console.error(e);
                    showAlert(e.message || 'Issue saved, but Instruction PKG could not be updated.');
                }
            }

            async function saveQcEnhanceFromModal() {
                if (!qcEnhanceIssueInput && !qcEnhanceActionReqInput && !qcEnhanceStatusRemarkInput) return;
                const sku = (skuInput?.value || '').trim();
                if (!sku) return;
                const issue = (qcEnhanceIssueInput?.value || '').trim().slice(0, 2000);
                const actionReq = (qcEnhanceActionReqInput?.value || '').trim().slice(0, 2000);
                const statusRemark = (qcEnhanceStatusRemarkInput?.value || '').trim().slice(0, 2000);
                try {
                    const res = await fetch('/quality-enhance/upsert-by-sku', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            sku: sku,
                            issue: issue,
                            action_req: actionReq,
                            status_remark: statusRemark,
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || data.success === false) {
                        throw new Error(data.message || 'Failed to save QC Enhance');
                    }
                    const tipParts = [];
                    if (issue) tipParts.push('Issue: ' + issue);
                    if (actionReq) tipParts.push('Action Req: ' + actionReq);
                    if (statusRemark) tipParts.push('Status Remark: ' + statusRemark);
                    const tip = tipParts.join('\n') || 'No QC Enhance data';
                    if (qcEnhanceIssueInput) qcEnhanceIssueInput.title = tip;
                    if (qcEnhanceActionReqInput) qcEnhanceActionReqInput.title = tip;
                    if (qcEnhanceStatusRemarkInput) qcEnhanceStatusRemarkInput.title = tip;
                } catch (e) {
                    console.error(e);
                    showAlert(e.message || 'Issue saved, but QC Enhance could not be updated.');
                }
            }

            async function saveQcCtnInstructionsFromInput(input) {
                const productId = input.getAttribute('data-product-id');
                const sku = input.getAttribute('data-sku') || '';
                const parent = input.getAttribute('data-parent') || '';
                const listKind = input.getAttribute('data-ctn-list') || 'main';
                const rowId = parseInt(input.getAttribute('data-ctn-row-id'), 10);
                if (!productId || Number.isNaN(rowId)) return;
                const newV = input.value.trim().slice(0, 100);
                let prev = '';
                if (listKind === 'history') {
                    const r = holdIssueHistoryRows.find(x => x.id === rowId);
                    prev = r ? String(r.ctn_instructions || '').trim().slice(0, 100) : '';
                } else {
                    const r = holdIssueRows.find(x => x.id === rowId);
                    prev = r ? String(r.ctn_instructions || '').trim().slice(0, 100) : '';
                }
                if (newV === prev) return;
                try {
                    const res = await fetch('/dim-wt-master/update', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            product_id: parseInt(productId, 10),
                            sku: sku,
                            parent: parent || '',
                            ctn_instructions: newV.length ? newV : null,
                        }),
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        throw new Error(data.message || 'Save failed');
                    }
                    if (listKind === 'history') {
                        const r = holdIssueHistoryRows.find(x => x.id === rowId);
                        if (r) r.ctn_instructions = newV;
                    } else {
                        const r = holdIssueRows.find(x => x.id === rowId);
                        if (r) r.ctn_instructions = newV;
                    }
                    const wrap = input.closest('.qc-ctn-instr-wrap');
                    const dot = wrap && wrap.querySelector('.status-dot-indicator');
                    if (dot) {
                        const has = newV.length > 0;
                        dot.classList.toggle('status-dot-available', has);
                        dot.classList.toggle('status-dot-missing', !has);
                        dot.setAttribute('title', has ? newV : 'No instructions');
                        dot.setAttribute('aria-label', has ? 'Has data' : 'No data');
                    }
                    input.title = newV.length > 0 ? newV : 'No instructions';
                } catch (e) {
                    alert(e.message || 'Could not save Instructions CTN');
                    const r = listKind === 'history' ?
                        holdIssueHistoryRows.find(x => x.id === rowId) :
                        holdIssueRows.find(x => x.id === rowId);
                    input.value = r ? String(r.ctn_instructions || '') : '';
                    input.title = (input.value || '').trim() ? input.value : 'No instructions';
                }
            }

            function copyQcCtnInstrFromButton(btn) {
                const wrap = btn.closest('.qc-ctn-instr-wrap');
                const inp = wrap && wrap.querySelector('.qc-ctn-instructions-input');
                const text = (inp && inp.value) ? String(inp.value).trim() : '';
                if (!text) return;
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(() => {
                        btn.classList.add('copied');
                        const ic = btn.querySelector('i');
                        if (ic) ic.className = 'bi bi-clipboard-check';
                        setTimeout(() => {
                            btn.classList.remove('copied');
                            if (ic) ic.className = 'bi bi-clipboard';
                        }, 1500);
                    }).catch(() => {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        try {
                            document.execCommand('copy');
                        } catch (err) {}
                        document.body.removeChild(ta);
                    });
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    document.body.appendChild(ta);
                    ta.select();
                    try {
                        document.execCommand('copy');
                    } catch (err2) {}
                    document.body.removeChild(ta);
                }
            }

            function getStaticOptionValues(selectEl) {
                // No longer used (inputs with datalist don't need static option tracking)
                return [];
            }

            function mergeUniqueOptions(baseOptions, dynamicOptions) {
                const set = new Set();
                const merged = [];
                [...baseOptions, ...dynamicOptions].forEach((value) => {
                    const v = String(value || '').trim();
                    if (!v || set.has(v.toLowerCase())) return;
                    set.add(v.toLowerCase());
                    merged.push(v);
                });
                return merged;
            }

            function rebuildDatalistOptions(datalistId, options) {
                const dl = document.getElementById(datalistId);
                if (!dl) return;
                dl.innerHTML = options.map(v => `<option value="${escAttr(v)}"></option>`).join('');
            }

            async function fetchDropdownOptions(fieldType) {
                try {
                    const response = await fetch(
                        `${dropdownOptionsListUrl}?field_type=${encodeURIComponent(fieldType)}`, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                    const data = await response.json();
                    if (!response.ok) {
                        return [];
                    }
                    return Array.isArray(data?.data) ? data.data : [];
                } catch (error) {
                    return [];
                }
            }

            async function postDropdownOption(url, payload) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(payload),
                });
                const data = await response.json();
                return {
                    response,
                    data
                };
            }

            function trackingCellHtml(value) {
                const text = String(value || '').trim();
                if (!text) return '—';
                return '<span class="tracking-cell">' +
                    '<span class="tracking-dot">•</span>' +
                    '<span class="tracking-full">' + escapeHtml(text) + '</span>' +
                    '<button class="copy-tracking-btn" data-copy="' + escAttr(text) +
                    '" title="Copy tracking"><i class="bi bi-clipboard"></i></button>' +
                    '</span>';
            }

            // Carrier Claims Tracking column: green dot = tracking on file (hover shows it, clipboard copies it), red dot = no tracking.
            // Label Date: when the shipping label was created (looked up server-side from the Veeqo shipment).
            function labelDateCellHtml(row) {
                const short = String(row?.label_date_display ?? '').trim();
                if (!short) {
                    return '<td class="text-center" title="No label found for this tracking / order">' + missingMark() + '</td>';
                }
                return '<td class="text-center text-nowrap" title="Label created ' + escAttr(row.label_date_full || short) + '">' +
                    escapeHtml(short) + '</td>';
            }
            function trackingDotCellHtml(value) {
                const text = String(value || '').trim();
                if (!text) {
                    return '<span class="tracking-dot-mark tracking-dot-mark--red" title="No tracking"></span>';
                }
                return '<span class="tracking-cell" title="' + escAttr(text) + '">' +
                    '<span class="tracking-dot tracking-dot-mark tracking-dot-mark--green"></span>' +
                    '<span class="tracking-full">' + escapeHtml(text) + '</span>' +
                    '<button class="copy-tracking-btn" data-copy="' + escAttr(text) +
                    '" title="Copy tracking"><i class="bi bi-clipboard"></i></button>' +
                    '</span>';
            }

            function linkHrefFromText(text) {
                const t = String(text || '').trim();
                if (!t) return '';
                if (/^https?:\/\//i.test(t)) return t;
                if (/^\/\//.test(t)) return 'https:' + t;
                return 'https://' + t;
            }

            function linkCellHtml(issueLink) {
                const text = String(issueLink || '').trim();
                if (!text) return '<td class="issue-link-cell">—</td>';
                const href = linkHrefFromText(text);
                return '<td class="issue-link-cell">' +
                    '<a href="' + escAttr(href) +
                    '" target="_blank" rel="noopener noreferrer" class="issue-link-icon" ' +
                    'title="' + escAttr(text) + '" aria-label="Open link">' +
                    '<i class="bi bi-link-45deg fs-5" aria-hidden="true"></i>' +
                    '</a></td>';
            }

            function issueImageThumbCell(imageUrl) {
                const u = String(imageUrl || '').trim();
                if (!u) return '—';
                return '<a href="' + escAttr(u) + '" target="_blank" rel="noopener" class="d-inline-block">' +
                    '<img src="' + escAttr(u) + '" alt="" class="issue-img-thumb" loading="lazy"></a>';
            }

            function fillIssueFormData(fd, payload, isMultiSku) {
                for (const k of Object.keys(payload)) {
                    if (k === 'skus') continue;
                    const v = payload[k];
                    if (k === 'department' && Array.isArray(v)) {
                        v.forEach(d => fd.append('department[]', d));
                        continue;
                    }
                    if (k === 'single_entry_board') {
                        if (v) fd.append('single_entry_board', '1');
                        continue;
                    }
                    if (v === undefined || v === null) continue;
                    if (typeof v === 'object') continue;
                    fd.append(k, String(v));
                }
                if (isMultiSku && Array.isArray(payload.skus)) {
                    payload.skus.forEach((row, i) => {
                        fd.append('skus[' + i + '][sku]', row.sku ?? '');
                        fd.append('skus[' + i + '][qty]', String(row.qty ?? 0));
                        fd.append('skus[' + i + '][order_qty]', row.order_qty == null || row.order_qty === '' ?
                            '' : String(row.order_qty));
                        fd.append('skus[' + i + '][parent]', row.parent ?? '');
                    });
                }
                const img1 = document.getElementById('hold_issue_image_1');
                const img2 = document.getElementById('hold_issue_image_2');
                if (img1 && img1.files && img1.files[0]) fd.append('image_1', img1.files[0]);
                if (img2 && img2.files && img2.files[0]) fd.append('image_2', img2.files[0]);
            }

            function whatHappenedDotHtml(value) {
                const text = String(value || '').trim();
                if (!text) return missingMark();
                if (text.toLowerCase() === '0 stock') {
                    return '<span class="what-happened-dot" title="0 Stock"></span>';
                }
                if (text.toLowerCase() === 'damaged') {
                    return '<span class="what-happened-dot what-happened-dot-damaged" title="Damaged"></span>';
                }
                return escapeHtml(text);
            }

            function action1DisplayHtml(value, remark) {
                const action = String(value || '').trim();
                const rmk = String(remark || '').trim();
                if (!action) return rmk ? escapeHtml(rmk) : '—';
                return rmk ? escapeHtml(action + ': ' + rmk) : escapeHtml(action);
            }

            // ---------------------------------------------------------------
            // "Details" column: read-only modal showing all column data for a
            // row. Magnifier rendered per row, click handler bound on table
            // body. Same pattern as /customer-care/all-issues.
            // ---------------------------------------------------------------
            function qcDetailsCellHtml(row) {
                const id = row?.id != null ? String(row.id) : '';
                return '<td class="orders-hold-col-action text-center">' +
                    '<button type="button" class="qc-details-btn" data-id="' + escAttr(id) +
                    '" title="View all column data for this row" aria-label="View details">' +
                    '<i class="bi bi-search"></i></button></td>';
            }

            function qcRowActionButtonsHtml(row) {
                return '<div class="hold-close-actions">' +
                    (canEditRows
                        ? '<button type="button" class="btn btn-sm hold-action-btn hold-edit-btn" data-id="' + row.id +
                            '" title="Edit"><i class="bi bi-pencil-fill"></i></button>'
                        : '') +
                    '<br>' +
                    (currentUserEmail === 'president@5core.com'
                        ? '<button type="button" class="btn btn-sm hold-action-btn hold-archive-btn" data-id="' +
                            row.id + '" title="Archive"><i class="bi bi-archive-fill"></i></button>'
                        : '') +
                    '</div>';
            }

            function qcRowHistoryCellHtml(row) {
                const id = row?.id != null ? String(row.id) : '';
                return '<td class="orders-hold-col-action text-center qc-row-history-cell' + (historyBeforeCreatedBy ? ' qc-frozen-right qc-frozen-history' : '') + '">' +
                    '<button type="button" class="qc-row-history-btn" data-id="' + escAttr(id) +
                    '" title="View this issue\'s edit history" aria-label="View history">' +
                    '<i class="bi bi-clock-history"></i></button>' +
                    (hideCloseColumn ? qcRowActionButtonsHtml(row) : '') +
                    '</td>';
            }

            function rowHistoryBadge(eventType) {
                const t = String(eventType || '').toLowerCase().trim();
                let cls = 'event-default';
                if (t === 'created') cls = 'event-created';
                else if (t === 'updated') cls = 'event-updated';
                else if (t === 'archived') cls = 'event-archived';
                const label = t ? t.charAt(0).toUpperCase() + t.slice(1) : '—';
                return '<span class="ai-history-badge ' + cls + '">' + escapeHtml(label) + '</span>';
            }

            function rowHistoryCell(raw) {
                const t = String(raw ?? '').trim();
                if (t === '') return '<td class="empty">—</td>';
                return '<td>' + escapeHtml(t) + '</td>';
            }

            function claimDatesSummaryHtml(meta) {
                if (!showClaimDatesInHistory) return '';
                const filedDate = meta && meta.claim_filed
                    ? (meta.claim_filed_at_display || 'Yes')
                    : '—';
                const recdDate = meta && meta.claim_received
                    ? (meta.claim_received_at_display || 'Yes')
                    : '—';
                return '<div class="ai-history-claim-dates">' +
                    '<span><strong>Claim filed:</strong> ' + escapeHtml(filedDate) + '</span>' +
                    '<span><strong>Claim received:</strong> ' + escapeHtml(recdDate) + '</span>' +
                    '</div>';
            }

            function renderRowHistoryBody(rows, meta) {
                if (!Array.isArray(rows) || rows.length === 0) {
                    return claimDatesSummaryHtml(meta) +
                        '<div class="ai-history-empty">No history found for this issue.</div>';
                }

                const headers = [
                    'When', 'Event', 'Ref', 'By', 'Dept',
                    'Issue?', 'Action', 'Root Cause', 'RC Fixed',
                    'QTY', 'MKT', showClaimTrackingColumn ? 'Tracking ID' : 'Tracking',
                ];
                if (!hideReplacementTrackingOnBoard) {
                    headers.push('Replacement Tracking ID');
                }
                if (showClaimDatesInHistory) {
                    headers.push('Claim Filed', 'Claim Recd');
                }
                if (!hideCloseColumn) {
                    headers.push('Close Note');
                }
                const thead =
                    '<thead><tr>' +
                    headers.map(function(h) { return '<th>' + escapeHtml(h) + '</th>'; }).join('') +
                    '</tr></thead>';

                const tbody = '<tbody>' + rows.map(function(r) {
                    const ref = r.issue_ref || (r.orders_on_hold_issue_id != null ? String(r.orders_on_hold_issue_id) : '');
                    const deptList = (Array.isArray(r.departments) && r.departments.length)
                        ? r.departments
                        : parseDepartmentList(r.department);
                    const depts = deptList.map(formatDepartmentLabel).join(', ');

                    const action = String(r.action_1 || '').trim();
                    const actionRemark = String(r.action_1_remark || '').trim();
                    const actionDisplay = action
                        ? (actionRemark ? action + ' — ' + actionRemark : action)
                        : actionRemark;

                    const rootCause = String(r.issue || '').trim();
                    const rootCauseRemark = String(r.issue_remark || '').trim();
                    const rootCauseDisplay = rootCause
                        ? (rootCauseRemark ? rootCause + ' — ' + rootCauseRemark : rootCause)
                        : rootCauseRemark;

                    const ca = String(r.c_action_1 || '').trim();
                    const car = String(r.c_action_1_remark || '').trim();
                    const cActionDisplay = ca ? (car ? ca + ' — ' + car : ca) : car;

                    const qty = (r.order_qty != null && r.order_qty !== '') ? r.order_qty : (r.qty || '');

                    return '<tr>' +
                        rowHistoryCell(r.logged_at_display) +
                        '<td>' + rowHistoryBadge(r.event_type) + '</td>' +
                        rowHistoryCell(ref) +
                        rowHistoryCell(r.created_by) +
                        rowHistoryCell(depts) +
                        rowHistoryCell(r.what_happened) +
                        rowHistoryCell(actionDisplay) +
                        rowHistoryCell(rootCauseDisplay) +
                        rowHistoryCell(cActionDisplay) +
                        rowHistoryCell(qty) +
                        rowHistoryCell(r.marketplace_1) +
                        rowHistoryCell(r.tracking_number) +
                        (hideReplacementTrackingOnBoard ? '' : rowHistoryCell(r.replacement_tracking)) +
                        (showClaimDatesInHistory
                            ? claimHistoryDateCell(r.claim_filed, r.claim_filed_at_display)
                            : '') +
                        (showClaimDatesInHistory
                            ? claimHistoryDateCell(r.claim_received, r.claim_received_at_display)
                            : '') +
                        (hideCloseColumn ? '' : rowHistoryCell(r.close_note)) +
                        '</tr>';
                }).join('') + '</tbody>';

                return claimDatesSummaryHtml(meta) + '<div class="ai-history-table-wrap"><table class="ai-history-table">' +
                    thead + tbody + '</table></div>';
            }

            function claimHistoryDateCell(flag, dateDisplay) {
                if (!flag) return rowHistoryCell('—');
                const date = String(dateDisplay || '').trim();
                return rowHistoryCell(date ? ('Yes · ' + date) : 'Yes');
            }

            async function openRowHistoryModal(rowData) {
                if (!showRowHistoryColumn || !rowData || rowData.id == null) return;
                const id = rowData.id;

                const subtitleParts = [];
                if (rowData.sku) subtitleParts.push(String(rowData.sku));
                if (rowData.order_number) subtitleParts.push('Ord #' + String(rowData.order_number));
                subtitleParts.push('Row #' + String(id));
                const subEl = document.getElementById('rowHistoryModalSubtitle');
                if (subEl) subEl.textContent = subtitleParts.join('  ·  ');

                const body = document.getElementById('rowHistoryModalBody');
                if (body) {
                    body.innerHTML =
                        '<div class="ai-history-empty">' +
                        '<div class="spinner-border spinner-border-sm" role="status"></div>' +
                        '<span class="ms-2">Loading history…</span>' +
                        '</div>';
                }
                const countEl = document.getElementById('rowHistoryModalCount');
                if (countEl) countEl.textContent = '';

                const el = document.getElementById('rowHistoryModal');
                if (el) bootstrap.Modal.getOrCreateInstance(el).show();

                try {
                    const historyUrl = rowHistoryBaseUrl + '/' + encodeURIComponent(id) + '/history' +
                        (singleEntryIssueBoard ? '?scope=row' : '');
                    const res = await fetch(historyUrl, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });
                    if (!res.ok) {
                        throw new Error('HTTP ' + res.status);
                    }
                    const json = await res.json();
                    const rows = Array.isArray(json?.data) ? json.data : [];
                    const totalRaw = Number(json?.total_raw ?? rows.length);
                    const hidden = Math.max(0, totalRaw - rows.length);
                    if (body) body.innerHTML = renderRowHistoryBody(rows, json || {});
                    if (countEl) {
                        const base = rows.length === 1 ? '1 change' : (rows.length + ' changes');
                        countEl.textContent = hidden > 0
                            ? (base + '  ·  ' + hidden + ' duplicate ' + (hidden === 1 ? 'revision' : 'revisions') + ' hidden')
                            : base;
                    }
                } catch (err) {
                    if (body) {
                        body.innerHTML = '<div class="ai-history-empty text-danger">' +
                            'Failed to load history: ' + escapeHtml(String(err && err.message ? err.message : err)) +
                            '</div>';
                    }
                }
            }

            function qcDetailsRowHtml(label, valueHtml, isEmpty) {
                const valueClass = 'ai-detail-value' + (isEmpty ? ' empty' : '');
                const inner = isEmpty ? '—' : valueHtml;
                return '<div class="ai-detail-row">' +
                    '<div class="ai-detail-label">' + escapeHtml(label) + '</div>' +
                    '<div class="' + valueClass + '">' + inner + '</div>' +
                    '</div>';
            }

            function qcDetailsTextRow(label, raw) {
                const t = String(raw ?? '').trim();
                return qcDetailsRowHtml(label, escapeHtml(t), t === '');
            }

            function qcDetailsTrackingRow(label, raw) {
                const t = String(raw ?? '').trim();
                if (!t) return qcDetailsRowHtml(label, '', true);
                const html = '<span class="tracking-cell" style="display:inline-flex;align-items:center;gap:6px;">' +
                    escapeHtml(t) +
                    '<button class="copy-tracking-btn" data-copy="' + escAttr(t) +
                    '" title="Copy tracking"><i class="bi bi-clipboard"></i></button>' +
                    '</span>';
                return qcDetailsRowHtml(label, html, false);
            }

            function qcDetailsImageRow(label, url) {
                const u = String(url ?? '').trim();
                if (!u) return qcDetailsRowHtml(label, '', true);
                const html = '<a href="' + escAttr(u) + '" target="_blank" rel="noopener">' +
                    '<img src="' + escAttr(u) + '" class="ai-detail-thumb" loading="lazy" alt="">' +
                    '</a>';
                return qcDetailsRowHtml(label, html, false);
            }

            function qcDetailsLinkRow(label, raw) {
                const t = String(raw ?? '').trim();
                if (!t) return qcDetailsRowHtml(label, '', true);
                let href = t;
                if (!/^https?:\/\//i.test(t)) {
                    href = /^\/\//.test(t) ? 'https:' + t : 'https://' + t;
                }
                const html = '<a href="' + escAttr(href) + '" target="_blank" rel="noopener noreferrer">' +
                    escapeHtml(t) + '</a>';
                return qcDetailsRowHtml(label, html, false);
            }

            function qcDetailsStatusRow(label, value, remark) {
                const v = String(value ?? '').trim();
                const r = String(remark ?? '').trim();
                if (!v && !r) return qcDetailsRowHtml(label, '', true);
                const text = v ? (r ? v + ' — ' + r : v) : r;
                return qcDetailsRowHtml(label, escapeHtml(text), false);
            }

            function renderQcDetailsBody(d) {
                if (!d) return '<div class="text-muted">No data.</div>';
                const departments = (Array.isArray(d.departments) && d.departments.length)
                    ? d.departments.map(formatDepartmentLabel).join(', ')
                    : (d.department ? formatDepartmentLabel(d.department) : '');
                const totalLossDisplay = lossDetailsDisplay(d);
                const action = String(d.action_1 || '').trim();
                const actionRemark = String(d.action_1_remark || '').trim();
                const actionDisplay = action
                    ? (actionRemark ? action + ' — ' + actionRemark : action)
                    : actionRemark;

                const sections = [];

                sections.push(
                    '<div class="ai-detail-section">' +
                    '<div class="ai-detail-section-title">Order</div>' +
                    qcDetailsTextRow('SKU', d.sku) +
                    qcDetailsTextRow('Parent', d.parent) +
                    qcDetailsTextRow('Order #', d.order_number) +
                    qcDetailsTextRow('QTY', d.order_qty != null && d.order_qty !== '' ? d.order_qty : d.qty) +
                    qcDetailsTextRow('Marketplace', d.marketplace_1) +
                    qcDetailsRowHtml('Loss $', escapeHtml(totalLossDisplay), totalLossDisplay === '') +
                    '</div>'
                );

                sections.push(
                    '<div class="ai-detail-section">' +
                    '<div class="ai-detail-section-title">Issue</div>' +
                    qcDetailsTextRow('Issue?', d.what_happened) +
                    qcDetailsRowHtml('Action', escapeHtml(actionDisplay), actionDisplay === '') +
                    qcDetailsStatusRow('Root Cause Found', d.issue, d.issue_remark) +
                    qcDetailsStatusRow('Root Cause Fixed', d.c_action_1, d.c_action_1_remark) +
                    qcDetailsTextRow('CTN Pkg', d.ctn_instructions) +
                    qcDetailsTextRow('item pkg', d.instructions_item_pkg) +
                    qcDetailsTextRow('QC Enhance — Issue', d.qc_enhance_issue) +
                    qcDetailsTextRow('QC Enhance — Action Req', d.qc_enhance_action_req) +
                    qcDetailsTextRow('QC Enhance — Status Remark', d.qc_enhance_status_remark) +
                    '</div>'
                );

                sections.push(
                    '<div class="ai-detail-section">' +
                    '<div class="ai-detail-section-title">Tracking &amp; media</div>' +
                    qcDetailsTextRow('Carrier', d.issue_carrier) +
                    qcDetailsTrackingRow('Tracking ID', d.tracking_number) +
                    @if (!($hideReplacementTrackingOnBoard ?? false))
                    qcDetailsTrackingRow('Replacement Tracking ID', d.replacement_tracking) +
                    @endif
                    qcDetailsImageRow('SKU image', d.image_url) +
                    qcDetailsImageRow('Img 1', d.image_1_url) +
                    qcDetailsImageRow('Img 2', d.image_2_url) +
                    qcDetailsLinkRow('Link', d.issue_link) +
                    '</div>'
                );

                // Claims section only when relevant fields are populated.
                const claimsRows = [];
                if (typeof d.claimable !== 'undefined') {
                    const isClaimable = d.claimable !== false && d.claimable !== 0 && d.claimable !== '0';
                    claimsRows.push(qcDetailsTextRow('Claimable', isClaimable ? 'Yes' : 'No'));
                }
                if (d.claimable_remark != null && String(d.claimable_remark).trim() !== '') {
                    claimsRows.push(qcDetailsTextRow('Not claimable reason', d.claimable_remark));
                }
                if (typeof d.claim_filed !== 'undefined') {
                    claimsRows.push(qcDetailsTextRow(
                        'Claim filed',
                        d.claim_filed
                            ? (d.claim_filed_at_display ? ('Yes · ' + d.claim_filed_at_display) : 'Yes')
                            : 'No'
                    ));
                }
                if (d.amp_usd != null && String(d.amp_usd).trim() !== '') {
                    claimsRows.push(qcDetailsTextRow('AMT $', d.amp_usd));
                }
                if (d.amt_rec != null && String(d.amt_rec).trim() !== '') {
                    claimsRows.push(qcDetailsTextRow('Amt Rec', d.amt_rec));
                }
                if (typeof d.claim_received !== 'undefined') {
                    claimsRows.push(qcDetailsTextRow(
                        'Claim received',
                        d.claim_received
                            ? (d.claim_received_at_display ? ('Yes · ' + d.claim_received_at_display) : 'Yes')
                            : 'No'
                    ));
                }
                if (claimsRows.length) {
                    sections.push(
                        '<div class="ai-detail-section">' +
                        '<div class="ai-detail-section-title">Claims</div>' +
                        claimsRows.join('') +
                        '</div>'
                    );
                }

                sections.push(
                    '<div class="ai-detail-section">' +
                    '<div class="ai-detail-section-title">Department &amp; audit</div>' +
                    qcDetailsTextRow('Department', departments) +
                    qcDetailsTextRow('Created by', d.created_by) +
                    qcDetailsTextRow('Created at', d.created_at) +
                    qcDetailsTextRow('Logged at', d.logged_at) +
                    qcDetailsTextRow('Close note', d.close_note) +
                    qcDetailsTextRow('Event', d.event_type) +
                    '</div>'
                );

                return sections.join('');
            }

            function openQcDetailsModal(record) {
                if (!record) return;
                const modalEl = document.getElementById('qcDetailsModal');
                if (!modalEl) return;
                const subtitleParts = [];
                if (record.sku) subtitleParts.push(String(record.sku));
                if (record.order_number) subtitleParts.push('Ord #' + String(record.order_number));
                if (record.id != null) subtitleParts.push('Row #' + String(record.id));
                const subEl = document.getElementById('qcDetailsModalSubtitle');
                if (subEl) subEl.textContent = subtitleParts.join('  ·  ');
                const body = document.getElementById('qcDetailsModalBody');
                if (body) body.innerHTML = renderQcDetailsBody(record);
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }

            function rootCauseDisplayHtml(value, remark) {
                const root = String(value || '').trim();
                const rmk = String(remark || '').trim();
                const has = !!(root || rmk);
                let tip = '';
                if (!root && !rmk) tip = 'No data';
                else if (!root) tip = rmk;
                else tip = rmk ? root + ': ' + rmk : root;
                return statusDotCellHtml(has, tip);
            }

            function rootCauseFixedDisplayHtml(value, remark) {
                const fixed = String(value || '').trim();
                const rmk = String(remark || '').trim();
                const has = !!(fixed || rmk);
                let tip = '';
                if (!fixed && !rmk) tip = 'No data';
                else if (!fixed) tip = rmk;
                else tip = rmk ? fixed + ': ' + rmk : fixed;
                return statusDotCellHtml(has, tip);
            }

            function resetSkuImage() {
                if (!skuImage || !skuImageWrap) return;
                skuImage.setAttribute('src', '');
                skuImageWrap.classList.add('d-none');
            }

            function setSkuImage(url) {
                if (!skuImage || !skuImageWrap) return;
                const u = String(url || '').trim();
                if (!u) {
                    resetSkuImage();
                    return;
                }
                skuImage.setAttribute('src', u);
                skuImageWrap.classList.remove('d-none');
            }

            function toggleRootCauseRemarkField() {
                const selected = String(issueInput?.value || '').trim();
                const isOther = selected === 'Other';
                if (rootCauseRemarkWrap) {
                    rootCauseRemarkWrap.classList.toggle('d-none', !isOther);
                }
                if (issueRemarkInput) {
                    issueRemarkInput.required = isOther;
                    if (!isOther) issueRemarkInput.value = '';
                }
            }

            function toggleAction1RemarkField() {
                if (hideActionRemark) return;
                const selected = String(action1Input?.value || '').trim();
                const isOther = selected === 'Other';
                const star = document.getElementById('action1RemarkRequiredStar');
                if (star) {
                    star.classList.toggle('d-none', !isOther);
                }
                if (action1RemarkInput) {
                    action1RemarkInput.required = isOther;
                    if (!isOther) {
                        action1RemarkInput.setCustomValidity('');
                    }
                }
            }

            function toggleCAction1RemarkField() {
                const selected = String(cAction1Input?.value || '').trim();
                const isOther = selected === 'Other';
                if (cAction1RemarkWrap) {
                    cAction1RemarkWrap.classList.toggle('d-none', !isOther);
                }
                if (cAction1RemarkInput) {
                    cAction1RemarkInput.required = isOther;
                    if (!isOther) cAction1RemarkInput.value = '';
                }
            }

            async function addRootCauseOption(inputEl, fieldType, datalistId) {
                const newOption = prompt('Enter new option');
                const value = String(newOption || '').trim();
                if (!value) return;

                try {
                    const {
                        response,
                        data
                    } = await postDropdownOption(dropdownOptionsStoreUrl, {
                        field_type: fieldType,
                        option_value: value,
                    });
                    if (!response.ok) {
                        showAlert(data?.message || 'Unable to add option.');
                        return;
                    }
                    // Add to datalist immediately
                    const dl = document.getElementById(datalistId);
                    if (dl && !Array.from(dl.options).some(o => o.value === value)) {
                        const opt = document.createElement('option');
                        opt.value = value;
                        dl.appendChild(opt);
                    }
                    inputEl.value = value;
                    inputEl.dispatchEvent(new Event('input', {
                        bubbles: true
                    }));
                } catch (error) {
                    showAlert('Unable to add option.');
                }
            }

            async function deleteRootCauseOption(inputEl, fieldType, datalistId) {
                const selected = String(inputEl?.value || '').trim();
                if (!selected) {
                    showAlert('Please type the value to delete first.');
                    return;
                }
                if (!confirm(`Delete "${selected}" from suggestions?`)) {
                    return;
                }

                try {
                    const {
                        response,
                        data
                    } = await postDropdownOption(dropdownOptionsDeleteUrl, {
                        field_type: fieldType,
                        option_value: selected,
                    });
                    if (!response.ok) {
                        showAlert(data?.message || 'Unable to delete option.');
                        return;
                    }
                    // Remove from datalist
                    const dl = document.getElementById(datalistId);
                    if (dl) {
                        const opt = Array.from(dl.options).find(o => o.value === selected);
                        if (opt) opt.remove();
                    }
                    inputEl.value = '';
                    inputEl.dispatchEvent(new Event('input', {
                        bubbles: true
                    }));
                } catch (error) {
                    showAlert('Unable to delete option.');
                }
            }

            async function initializeDynamicRootCauseOptions() {
                const issueDynamic = await fetchDropdownOptions('root_cause_found');
                rebuildDatalistOptions('hold_issue_root_cause_found_datalist', issueDynamic);

                const fixedDynamic = await fetchDropdownOptions('root_cause_fixed');
                rebuildDatalistOptions('hold_issue_root_cause_fixed_datalist', fixedDynamic);
            }

            function updateTotalCount() {
                const filtered = getFilteredRows();
                const seenGroups = new Set();
                let errorCount = 0;
                filtered.forEach(r => {
                    if (r.group_id) {
                        if (!seenGroups.has(r.group_id)) {
                            seenGroups.add(r.group_id);
                            errorCount++;
                        }
                    } else {
                        errorCount++;
                    }
                });
                totalCountEl.textContent = String(errorCount);
                // "All time" loss badge: every row on this board (filters ignored), Amazon price x qty.
                const allTimeLossEl = document.getElementById('alltime-loss-total');
                if (allTimeLossEl && holdIssueRows.length) {
                    let allTimeLoss = 0;
                    holdIssueRows.forEach(r => {
                        const v = parseFloat(r.amz_loss);
                        if (Number.isFinite(v)) allTimeLoss += v;
                    });
                    allTimeLossEl.textContent = '$' + Math.round(allTimeLoss).toLocaleString('en-US');
                }
            }

            function renderRows() {
                if (!tableBody) return;
                const filtered = getFilteredRows();

                if (!filtered.length) {
                    if (emptyRow) {
                        tableBody.innerHTML = emptyRow.outerHTML;
                        const nextEmpty = document.getElementById('hold_issue_empty_row');
                        if (nextEmpty) nextEmpty.classList.remove('d-none');
                    } else {
                        tableBody.innerHTML = '';
                    }
                    updateTotalCount();
                    refreshDateFilteredClaimsSummary(filtered);
                    return;
                }

                if (emptyRow) emptyRow.classList.add('d-none');

                const dataRowsHtml = filtered.map((row, index) => {
                    const buttonsHtml = qcRowActionButtonsHtml(row);
                    // Group badge: show small colored pill for multi-SKU groups
                    const groupBadge = (row.group_id && !hideGroupBadge) ?
                        '<span class="badge bg-warning text-dark ms-1" style="font-size:0.7rem;" title="Grouped entry (1 error)">G</span>' :
                        '';
                    return '<tr>' +
                        @if (!($hideIdColumn ?? false)) '<td>' + escapeHtml(row.id) + '</td>' + @endif
                        '<td class="orders-hold-col-img">' + (row.image_url ? '<img src="' + escAttr(row
                                .image_url) + '" class="sku-thumb" alt="">' :
                            '<span class="sku-thumb-placeholder"><i class="bi bi-image"></i></span>') +
                        '</td>' +
                        '<td class="orders-hold-col-sku" title="' + escAttr(row.sku) + '"><span class="sku-cell">' + escapeHtml(row.sku) +
                        '</span>' + groupBadge + '</td>' +
                        @if ($showDispatchExtras ?? false)
                            '<td class="order-num-cell">' + (row.order_number ?
                                '<button class="copy-order-btn" data-copy="' + escAttr(row.order_number) +
                                '" title="' + escAttr(row.order_number) +
                                '"><i class="bi bi-clipboard"></i></button>' +
                                @if ($orderNumberIconOnly ?? false)
                                ''
                                @else
                                '<span class="order-num-short">' + escapeHtml(row.order_number) + '</span>'
                                @endif
                                : missingMark()) + '</td>' +
                            @if ($showLossColumn)
                            lossCellHtml(row) +
                            @endif
                        @elseif ($showOrderIdField ?? false)
                            '<td class="order-num-cell">' + (row.order_number ?
                                '<button class="copy-order-btn" data-copy="' + escAttr(row.order_number) +
                                '" title="' + escAttr(row.order_number) +
                                '"><i class="bi bi-clipboard"></i></button>' +
                                @if ($orderNumberIconOnly ?? false)
                                ''
                                @else
                                '<span class="order-num-short">' + escapeHtml(row.order_number) + '</span>'
                                @endif
                                : missingMark()) + '</td>' +
                            @if ($showLossColumn)
                            lossCellHtml(row) +
                            @endif
                        @elseif ($showLossColumn)
                            lossCellHtml(row) +
                        @endif
                    '<td>' + (row.order_qty != null && row.order_qty !== '' ? escapeHtml(row.order_qty) : missingMark()) +
                    '</td>' +
                    (marketplaceLogoOnly ? marketplaceLogoCellHtml(row) : '<td>' + (row.marketplace_1 ? escapeHtml(row.marketplace_1) : missingMark()) + '</td>') +
                        @if ($showDispatchExtras ?? false)
                            '<td class="dispatch-what-cell"><span class="what-cell-wrap">' + whatHappenedDotHtml
                                (row.what_happened) + '</span></td>' +
                        @else
                            '<td class="orders-hold-col-what">' + whatHappenedDotHtml(row.what_happened) + '</td>' +
                        @endif
                    @if ($hideActionColumn ?? false)
                        ''  +
                    @elseif ($showDispatchExtras ?? false)
                        '<td class="dispatch-action-cell"><span class="action-cell-wrap">' + action1DisplayHtml(
                                row.action_1, hideActionRemark ? '' : row.action_1_remark) + '</span></td>' +
                    @else
                        '<td class="orders-hold-col-action">' + action1DisplayHtml(row.action_1, hideActionRemark ? '' : row.action_1_remark) +
                            '</td>' +
                    @endif
                    @if (($showCarrierColumn ?? false) && ($carrierColumnAfterAction ?? false))
                        carrierSelectCellHtml(row) +
                    @endif
                    @if ($showClaimTrackingColumn ?? false)
                        '<td class="text-center">' + trackingDotCellHtml(row.tracking_number) + '</td>' +
                    @endif
                    @if ($showLabelDateColumn ?? false)
                        labelDateCellHtml(row) +
                    @endif
                    @if ($showDetailsColumn ?? false)
                        qcDetailsCellHtml(row) +
                    @endif
                    @if (($showRowHistoryColumn ?? false) && !($historyBeforeCreatedBy ?? false))
                        qcRowHistoryCellHtml(row) +
                    @endif
                    @if (($showCarrierColumn ?? false) && !($carrierColumnAfterAction ?? false))
                        carrierSelectCellHtml(row) +
                    @endif
                    @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                        '<td>' + trackingCellHtml(row.tracking_number) + '</td>' +
                    @endif
                    @if (!($hideCarrierTrackingMediaColumns ?? false))
                        '<td>' + trackingCellHtml(row.replacement_tracking) + '</td>' +
                    @endif
                        @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                            '<td class="issue-attach-cell">' + issueImageThumbCell(row.image_1_url) + '</td>' +
                                '<td class="issue-attach-cell">' + issueImageThumbCell(row.image_2_url) +
                                '</td>' +
                                linkCellHtml(row.issue_link) +
                        @endif
                    @if (($createdAtColumnAfterTrack ?? false) && !($mergeCreatedAtIntoCreatedBy ?? false))
                        issueRecordDateTdHtml(row.created_at) +
                    @endif
                    @if (($showClaimableColumn ?? false) && ($createdAtColumnAfterTrack ?? false))
                        claimableCellHtml(row) +
                    @endif
                    @if (($showClaimableRemarkColumn ?? false) && !($claimableRemarkInModal ?? false) && ($createdAtColumnAfterTrack ?? false))
                        claimableRemarkCellHtml(row) +
                    @endif
                    @if (($showClaimFiledColumn ?? false) && ($createdAtColumnAfterTrack ?? false))
                        claimFiledCellHtml(row) +
                    @endif
                    @if (($showAmpUsdColumn ?? false) && ($createdAtColumnAfterTrack ?? false))
                        ampUsdCellHtml(row) +
                    @endif
                    @if (($showAmtRecColumn ?? false) && ($createdAtColumnAfterTrack ?? false))
                        amtRecCellHtml(row) +
                    @endif
                    @if (($showClaimReceivedColumn ?? false) && ($createdAtColumnAfterTrack ?? false))
                        claimReceivedCellHtml(row) +
                    @endif
                    @if (!($hideRootCauseAndInstructionsCtnColumns ?? false))
                        '<td class="orders-hold-col-root-status text-center">' +
                        rootCauseDisplayHtml(row.issue, row.issue_remark) + '</td>' +
                            qcCtnInstrCell(row, 'main') +
                            qcItemPkgCell(row) +
                            qcEnhanceCell(row) +
                            '<td class="orders-hold-col-root-status text-center">' +
                            rootCauseFixedDisplayHtml(row.c_action_1, row.c_action_1_remark) + '</td>' +
                    @endif
                    @if (!($hideDepartmentColumnAndFilter ?? false))
                        '<td>' + escapeHtml(formatDepartmentsDisplay(row)) + '</td>' +
                    @endif
                    (hideCloseColumn ? '' : '<td class="orders-hold-close-cell">' + buttonsHtml + '</td>') +
                        @if (($showRowHistoryColumn ?? false) && ($historyBeforeCreatedBy ?? false))
                            qcRowHistoryCellHtml(row) +
                        @endif
                        @if ($mergeCreatedAtIntoCreatedBy ?? false)
                            combinedCreatedByCellHtml(row, 'created_at') +
                        @else
                            '<td' + (historyBeforeCreatedBy ? ' class="qc-frozen-right qc-frozen-created-by"' : '') + '>' + escapeHtml(row.created_by) + '</td>' +
                        @endif
                        @if ($showDepartmentColumnAfterCreatedBy ?? false)
                            '<td>' + escapeHtml(formatDepartmentsDisplay(row)) + '</td>' +
                        @endif
                        @if (!($createdAtColumnAfterTrack ?? false) && !($mergeCreatedAtIntoCreatedBy ?? false))
                            issueRecordDateTdHtml(row.created_at) +
                        @endif
                    @if (($showClaimableColumn ?? false) && !($createdAtColumnAfterTrack ?? false))
                        claimableCellHtml(row) +
                    @endif
                    @if (($showClaimableRemarkColumn ?? false) && !($claimableRemarkInModal ?? false) && !($createdAtColumnAfterTrack ?? false))
                        claimableRemarkCellHtml(row) +
                    @endif
                    @if (($showClaimFiledColumn ?? false) && !($createdAtColumnAfterTrack ?? false))
                        claimFiledCellHtml(row) +
                    @endif
                    @if (($showAmpUsdColumn ?? false) && !($createdAtColumnAfterTrack ?? false))
                        ampUsdCellHtml(row) +
                    @endif
                    @if (($showAmtRecColumn ?? false) && !($createdAtColumnAfterTrack ?? false))
                        amtRecCellHtml(row) +
                    @endif
                    @if (($showClaimReceivedColumn ?? false) && !($createdAtColumnAfterTrack ?? false))
                        claimReceivedCellHtml(row) +
                    @endif
                    '</tr>';
                }).join('');

                tableBody.innerHTML = (emptyRow ? emptyRow.outerHTML : '') + dataRowsHtml;
                const nextEmpty = document.getElementById('hold_issue_empty_row');
                if (nextEmpty && holdIssueRows.length) nextEmpty.classList.add('d-none');
                updateTotalCount();
                refreshDateFilteredClaimsSummary(filtered);
            }

            function updateHistoryTotalCount() {
                if (historyTotalCountEl) {
                    historyTotalCountEl.textContent = String(holdIssueHistoryRows.length);
                }
            }

            function renderHistoryRows() {
                if (!historyTableBody) return;

                if (!holdIssueHistoryRows.length) {
                    if (historyEmptyRow) historyEmptyRow.classList.remove('d-none');
                    updateHistoryTotalCount();
                    return;
                }

                if (historyEmptyRow) historyEmptyRow.classList.add('d-none');

                const dataRowsHtml = holdIssueHistoryRows.map((row, index) => {
                    return '<tr>' +
                        '<td>' + escapeHtml(row.issue_ref || row.orders_on_hold_issue_id || row.id) + '</td>' +
                        '<td class="orders-hold-col-img">' + (row.image_url ? '<img src="' + escAttr(row
                                .image_url) + '" class="sku-thumb" alt="">' :
                            '<span class="sku-thumb-placeholder"><i class="bi bi-image"></i></span>') +
                        '</td>' +
                        '<td class="orders-hold-col-sku" title="' + escAttr(row.sku) + '"><span class="sku-cell">' + escapeHtml(row.sku) +
                        '</span></td>' +
                        @if ($showOrderIdField ?? false)
                            '<td class="order-num-cell">' + (row.order_number ?
                                '<button class="copy-order-btn" data-copy="' + escAttr(row.order_number) +
                                '" title="' + escAttr(row.order_number) +
                                '"><i class="bi bi-clipboard"></i></button><span class="order-num-short">' +
                                escapeHtml(row.order_number) + '</span>' : '—') + '</td>' +
                        @endif
                    '<td>' + (row.order_qty != null && row.order_qty !== '' ? escapeHtml(row.order_qty) : '—') +
                    '</td>' +
                    '<td>' + escapeHtml(row.marketplace_1 || '—') + '</td>' +
                        @if ($showDispatchExtras ?? false)
                            '<td class="dispatch-what-cell"><span class="what-cell-wrap">' + whatHappenedDotHtml
                                (row.what_happened) + '</span></td>' +
                        @else
                            '<td class="orders-hold-col-what">' + whatHappenedDotHtml(row.what_happened) + '</td>' +
                        @endif
                    '<td class="orders-hold-col-action">' + action1DisplayHtml(row.action_1, hideActionRemark ? '' : row.action_1_remark) +
                        '</td>' +
                        @if ($showClaimTrackingColumn ?? false)
                            '<td class="text-center">' + trackingDotCellHtml(row.tracking_number) + '</td>' +
                        @endif
                        @if ($showDetailsColumn ?? false)
                            qcDetailsCellHtml(row) +
                        @endif
                        @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                            '<td>' + trackingCellHtml(row.tracking_number) + '</td>' +
                        @endif
                        @if (!($hideCarrierTrackingMediaColumns ?? false))
                    '<td>' + trackingCellHtml(row.replacement_tracking) + '</td>' +
                        @endif
                        @if (($showDispatchExtras ?? false) && !($hideCarrierTrackingMediaColumns ?? false))
                            '<td class="issue-attach-cell">' + issueImageThumbCell(row.image_1_url) + '</td>' +
                                '<td class="issue-attach-cell">' + issueImageThumbCell(row.image_2_url) +
                                '</td>' +
                                linkCellHtml(row.issue_link) +
                        @endif
                    @if (($createdAtColumnAfterTrack ?? false) && !($mergeCreatedAtIntoCreatedBy ?? false))
                        issueRecordDateTdHtml(row.logged_at) +
                    @endif
                    @if (!($hideRootCauseAndInstructionsCtnColumns ?? false))
                        '<td class="orders-hold-col-root-status text-center">' +
                        rootCauseDisplayHtml(row.issue, row.issue_remark) + '</td>' +
                            qcCtnInstrCell(row, 'history') +
                            qcItemPkgCell(row) +
                            qcEnhanceCell(row) +
                            '<td class="orders-hold-col-root-status text-center">' +
                            rootCauseFixedDisplayHtml(row.c_action_1, row.c_action_1_remark) + '</td>' +
                    @endif
                    @if (!($hideDepartmentColumnAndFilter ?? false))
                        '<td>' + escapeHtml(formatDepartmentsDisplay(row)) + '</td>' +
                    @endif
                    @if ($showClaimFiledColumn ?? false)
                        claimHistoryDateCell(row.claim_filed, row.claim_filed_at_display) +
                    @endif
                    @if ($showClaimReceivedColumn ?? false)
                        claimHistoryDateCell(row.claim_received, row.claim_received_at_display) +
                    @endif
                    (hideCloseColumn ? '' : '<td>' + escapeHtml(row.close_note) + '</td>') +
                        '<td>' + escapeHtml(row.event_type) + '</td>' +
                        @if ($mergeCreatedAtIntoCreatedBy ?? false)
                            combinedCreatedByCellHtml(row, 'logged_at') +
                        @else
                            '<td>' + escapeHtml(row.created_by) + '</td>' +
                        @endif
                        @if ($showDepartmentColumnAfterCreatedBy ?? false)
                            '<td>' + escapeHtml(formatDepartmentsDisplay(row)) + '</td>' +
                        @endif
                        @if (!($createdAtColumnAfterTrack ?? false) && !($mergeCreatedAtIntoCreatedBy ?? false))
                            issueRecordDateTdHtml(row.logged_at) +
                        @endif
                    '</tr>';
                }).join('');

                historyTableBody.innerHTML = (historyEmptyRow ? historyEmptyRow.outerHTML : '') + dataRowsHtml;
                const nextEmpty = document.getElementById('hold_issue_history_empty_row');
                if (nextEmpty && holdIssueHistoryRows.length) nextEmpty.classList.add('d-none');
                updateHistoryTotalCount();
            }

            function normalizeRecord(row) {
                return {
                    id: row?.id ?? null,
                    sku: row?.sku ?? '',
                    image_url: row?.image_url ?? null,
                    qty: row?.qty ?? 0,
                    order_qty: row?.order_qty ?? '',
                    parent: row?.parent ?? '',
                    group_id: row?.group_id ?? null,
                    marketplace_1: row?.marketplace_1 ?? '',
                    what_happened: row?.what_happened ?? '',
                    issue: row?.issue ?? '',
                    issue_remark: row?.issue_remark ?? '',
                    action_1: row?.action_1 ?? '',
                    action_1_remark: row?.action_1_remark ?? '',
                    tracking_number: row?.tracking_number ?? '',
                    issue_link: row?.issue_link ?? '',
                    replacement_tracking: row?.replacement_tracking ?? '',
                    image_1_url: row?.image_1_url ?? null,
                    image_2_url: row?.image_2_url ?? null,
                    c_action_1: row?.c_action_1 ?? '',
                    c_action_1_remark: row?.c_action_1_remark ?? '',
                    close_note: row?.close_note ?? '',
                    department: row?.department ?? '',
                    departments: Array.isArray(row?.departments) ? row.departments : parseDepartmentList(row
                        ?.department),
                    department_other_note: row?.department_other_note ?? '',
                    created_by: row?.created_by ?? 'System',
                    created_at: row?.created_at_display ?? row?.created_at ?? '',
                    created_at_raw: row?.created_at ?? '',
                    order_number: row?.order_number ?? '',
                    total_loss: row?.total_loss ?? null,
                    amz_price: row?.amz_price ?? null,
                    amz_loss: row?.amz_loss ?? null,
                    product_master_id: row?.product_master_id ?? null,
                    ctn_instructions: row?.ctn_instructions ?? '',
                    instructions_item_pkg: row?.instructions_item_pkg ?? '',
                    qc_enhance_issue: row?.qc_enhance_issue ?? '',
                    qc_enhance_action_req: row?.qc_enhance_action_req ?? '',
                    qc_enhance_status_remark: row?.qc_enhance_status_remark ?? '',
                    claim_filed: !!row?.claim_filed,
                    claim_filed_at: row?.claim_filed_at ?? null,
                    claim_filed_at_display: row?.claim_filed_at_display ?? null,
                    claimable: row?.claimable === undefined || row?.claimable === null ? true : !!row.claimable,
                    claimable_remark: row?.claimable_remark != null ? String(row.claimable_remark) : '',
                    amp_usd: row?.amp_usd != null && row?.amp_usd !== '' ? String(row.amp_usd).slice(0, 6) : '',
                    amt_rec: row?.amt_rec != null && row?.amt_rec !== '' ? String(row.amt_rec).slice(0, 6) : '',
                    claim_received: !!row?.claim_received,
                    claim_received_at: row?.claim_received_at ?? null,
                    claim_received_at_display: row?.claim_received_at_display ?? null,
                    issue_carrier: row?.issue_carrier != null && row?.issue_carrier !== '' ? String(row.issue_carrier)
                        .trim() : '',
                    label_date: row?.label_date ?? null,
                    label_date_display: row?.label_date_display ?? null,
                    label_date_full: row?.label_date_full ?? null,
                };
            }

            function normalizeHistoryRecord(row) {
                return {
                    id: row?.id ?? null,
                    orders_on_hold_issue_id: row?.orders_on_hold_issue_id ?? null,
                    revision_no: row?.revision_no ?? null,
                    issue_ref: row?.issue_ref ?? null,
                    event_type: row?.event_type ?? '',
                    sku: row?.sku ?? '',
                    image_url: row?.image_url ?? null,
                    qty: row?.qty ?? 0,
                    order_qty: row?.order_qty ?? '',
                    parent: row?.parent ?? '',
                    marketplace_1: row?.marketplace_1 ?? '',
                    what_happened: row?.what_happened ?? '',
                    issue: row?.issue ?? '',
                    issue_remark: row?.issue_remark ?? '',
                    action_1: row?.action_1 ?? '',
                    action_1_remark: row?.action_1_remark ?? '',
                    tracking_number: row?.tracking_number ?? '',
                    issue_link: row?.issue_link ?? '',
                    replacement_tracking: row?.replacement_tracking ?? '',
                    image_1_url: row?.image_1_url ?? null,
                    image_2_url: row?.image_2_url ?? null,
                    c_action_1: row?.c_action_1 ?? '',
                    c_action_1_remark: row?.c_action_1_remark ?? '',
                    close_note: row?.close_note ?? '',
                    department: row?.department ?? '',
                    departments: Array.isArray(row?.departments) ? row.departments : parseDepartmentList(row
                        ?.department),
                    created_by: row?.created_by ?? 'System',
                    logged_at: row?.logged_at_display ?? row?.logged_at ?? '',
                    order_number: row?.order_number ?? '',
                    product_master_id: row?.product_master_id ?? null,
                    ctn_instructions: row?.ctn_instructions ?? '',
                    instructions_item_pkg: row?.instructions_item_pkg ?? '',
                    qc_enhance_issue: row?.qc_enhance_issue ?? '',
                    qc_enhance_action_req: row?.qc_enhance_action_req ?? '',
                    qc_enhance_status_remark: row?.qc_enhance_status_remark ?? '',
                    claimable: row?.claimable === undefined || row?.claimable === null ? true : !!row.claimable,
                    claimable_remark: row?.claimable_remark != null ? String(row.claimable_remark) : '',
                    claim_filed: !!row?.claim_filed,
                    claim_filed_at: row?.claim_filed_at ?? null,
                    claim_filed_at_display: row?.claim_filed_at_display ?? null,
                    claim_received: !!row?.claim_received,
                    claim_received_at: row?.claim_received_at ?? null,
                    claim_received_at_display: row?.claim_received_at_display ?? null,
                };
            }

            async function loadHoldIssueRows() {
                try {
                    let listUrl = recordsListUrl;
                    if (lockedDepartment) {
                        listUrl += (listUrl.indexOf('?') >= 0 ? '&' : '?') +
                            'department=' + encodeURIComponent(lockedDepartment);
                    }
                    if (autoFetchTracking) {
                        listUrl += (listUrl.indexOf('?') >= 0 ? '&' : '?') + 'fetch_tracking=1';
                    }
                    if (showLabelDateColumn) {
                        listUrl += (listUrl.indexOf('?') >= 0 ? '&' : '?') + 'label_date=1';
                    }
                    const response = await fetch(listUrl, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });
                    const data = await response.json();
                    holdIssueRows = Array.isArray(data?.data) ? data.data.map(normalizeRecord) : [];
                    holdIssueRows.sort(function (a, b) {
                        const da = Date.parse(String(a.created_at_raw || '').replace(' ', 'T'));
                        const db = Date.parse(String(b.created_at_raw || '').replace(' ', 'T'));
                        const ta = isNaN(da) ? 0 : da;
                        const tb = isNaN(db) ? 0 : db;
                        // Boards with $oldestFirst (Carrier Claims) list the oldest issue on top.
                        if (tb !== ta) return oldestFirstOrder ? ta - tb : tb - ta;
                        return oldestFirstOrder ?
                            (Number(a.id) || 0) - (Number(b.id) || 0) :
                            (Number(b.id) || 0) - (Number(a.id) || 0);
                    });
                    buildDeptFilters();
                    buildCarrierFilters();
                    buildClaimDotFilters();
                    renderRows();
                    loadClaimsStats();
                } catch (error) {
                    holdIssueRows = [];
                    buildDeptFilters();
                    buildCarrierFilters();
                    buildClaimDotFilters();
                    renderRows();
                    loadClaimsStats();
                }
            }

            async function loadHoldIssueHistoryRows() {
                try {
                    const response = await fetch(historyListUrl, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        }
                    });
                    const data = await response.json();
                    holdIssueHistoryRows = Array.isArray(data?.data) ? data.data.map(normalizeHistoryRecord) : [];
                    renderHistoryRows();
                } catch (error) {
                    holdIssueHistoryRows = [];
                    renderHistoryRows();
                }
            }

            function resetForm() {
                form.reset();
                editingIssueId = null;
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.textContent = 'Save';
                qtyInput.value = '';
                orderQtyInput.value = '';
                parentInput.value = '';
                resetSkuImage();
                marketplace1Input.value = '';
                whatHappenedInput.value = '';
                @if (($showDispatchExtras ?? false) || ($showOrderIdField ?? false))
                    if (document.getElementById('hold_issue_order_number')) document.getElementById(
                        'hold_issue_order_number').value = '';
                @endif
                @if ($showDispatchExtras ?? false)
                    if (document.getElementById('hold_issue_total_loss')) document.getElementById(
                        'hold_issue_total_loss').value = '';
                    // Clear all extra SKU rows
                    const extraContainer = document.getElementById('extra-sku-rows-container');
                    if (extraContainer) extraContainer.innerHTML = '';
                @endif
                issueRemarkInput.value = '';
                toggleRootCauseRemarkField();
                action1Input.value = '';
                if (action1RemarkInput) action1RemarkInput.value = '';
                toggleAction1RemarkField();
                if (trackingNumberInput) trackingNumberInput.value = '';
                setModalClaimableRemark(null);
                setModalClaimAmounts(null);
                if (issueLinkInput) issueLinkInput.value = '';
                replacementTrackingInput.value = '';
                if (ctnPkgInput) {
                    ctnPkgInput.value = '';
                    ctnPkgInput.title = 'No instructions';
                }
                if (instructionPkgInput) {
                    instructionPkgInput.value = '';
                    instructionPkgInput.title = 'No instructions';
                }
                if (qcEnhanceIssueInput) {
                    qcEnhanceIssueInput.value = '';
                    qcEnhanceIssueInput.title = 'No QC Enhance data';
                }
                if (qcEnhanceActionReqInput) {
                    qcEnhanceActionReqInput.value = '';
                    qcEnhanceActionReqInput.title = 'No QC Enhance data';
                }
                if (qcEnhanceStatusRemarkInput) {
                    qcEnhanceStatusRemarkInput.value = '';
                    qcEnhanceStatusRemarkInput.title = 'No QC Enhance data';
                }
                if (productMasterIdInput) productMasterIdInput.value = '';
                {
                    const carrierSel = document.getElementById('hold_issue_issue_carrier');
                    if (carrierSel) carrierSel.value = '';
                }
                @if ($showDispatchExtras ?? false)
                    (function() {
                        const hi1 = document.getElementById('hold_issue_image_1');
                        const hi2 = document.getElementById('hold_issue_image_2');
                        if (hi1) hi1.value = '';
                        if (hi2) hi2.value = '';
                        ['hold_issue_image_1_existing', 'hold_issue_image_2_existing'].forEach(function(id) {
                            const el = document.getElementById(id);
                            if (el) {
                                el.classList.add('d-none');
                                el.innerHTML = '';
                            }
                        });
                    })();
                @endif
                cAction1Input.value = '';
                cAction1RemarkInput.value = '';
                if (departmentInput) {
                    if (lockedDepartment) {
                        Array.from(departmentInput.options).forEach(o => {
                            o.selected = o.value === lockedDepartment;
                        });
                    } else {
                        clearDepartmentMultiSelect();
                    }
                }
                toggleCAction1RemarkField();
                hideAlert();
                renderReadOnlyIssueImages(null);
                applyRootCauseOnlyLock(false);
            }

            // Read-only Image 1 / Image 2 (from All Issues) on boards without their own image upload.
            function renderReadOnlyIssueImages(record) {
                [1, 2].forEach(function(n) {
                    const el = document.getElementById('hold_issue_image_' + n + '_view');
                    if (!el) return;
                    const url = record ? record['image_' + n + '_url'] : null;
                    if (url) {
                        el.classList.remove('text-muted');
                        el.innerHTML = '<a href="' + escAttr(url) + '" target="_blank" rel="noopener"><img src="' +
                            escAttr(url) + '" class="issue-modal-thumb" alt="Image ' + n + '"></a>';
                    } else {
                        el.classList.add('text-muted');
                        el.textContent = '—';
                    }
                });
            }

            // Edit mode on root-cause-only boards: everything except Root Cause Found / Fixed is read-only.
            const ROOT_CAUSE_EDITABLE_IDS = [
                'hold_issue_total_loss',
                'hold_issue_text', 'hold_issue_remark', 'hold_issue_c_action_1', 'hold_issue_c_action_1_remark',
                'add-root-cause-found-option', 'delete-root-cause-found-option',
                'add-root-cause-fixed-option', 'delete-root-cause-fixed-option',
            ];
            const TEXTUAL_INPUT_TYPES = ['text', 'number', 'search', 'email', 'url', 'tel', 'date'];

            function applyRootCauseOnlyLock(locked) {
                if (!rootCauseOnlyEdit || !form) return;
                if (modalEl) modalEl.dataset.rootCauseLocked = locked ? '1' : '0';
                form.querySelectorAll('input, select, textarea, button').forEach(function(el) {
                    if (ROOT_CAUSE_EDITABLE_IDS.indexOf(el.id) !== -1) return;
                    if (el.dataset.alwaysReadonly === '1') return;
                    if (el.type === 'hidden' || el.type === 'submit') return;
                    if (el.hasAttribute('data-bs-dismiss') || el.classList.contains('btn-close')) return;
                    const textual = el.tagName === 'TEXTAREA' ||
                        (el.tagName === 'INPUT' && TEXTUAL_INPUT_TYPES.indexOf(el.type) !== -1);
                    if (locked) {
                        if (textual) {
                            if (!el.readOnly) { el.readOnly = true; el.dataset.rcLocked = 'ro'; }
                        } else if (!el.disabled) {
                            el.disabled = true;
                            el.dataset.rcLocked = 'dis';
                        }
                        el.classList.add('rc-locked');
                    } else {
                        if (el.dataset.rcLocked === 'ro') el.readOnly = false;
                        else if (el.dataset.rcLocked === 'dis') el.disabled = false;
                        delete el.dataset.rcLocked;
                        el.classList.remove('rc-locked');
                    }
                });
            }

            function getRecordById(id) {
                const normalizedId = Number(id);
                return holdIssueRows.find(r => Number(r.id) === normalizedId) || null;
            }

            function openEditModal(record) {
                if (!record) return;
                editingIssueId = Number(record.id);

                skuInput.value = record.sku || '';
                qtyInput.value = record.qty ?? '';
                orderQtyInput.value = record.order_qty ?? '';
                parentInput.value = record.parent || '';
                marketplace1Input.value = record.marketplace_1 || '';
                whatHappenedInput.value = record.what_happened || '';
                issueInput.value = record.issue || '';
                @if (($showDispatchExtras ?? false) || ($showOrderIdField ?? false))
                    if (document.getElementById('hold_issue_order_number')) document.getElementById(
                        'hold_issue_order_number').value = record.order_number || '';
                @endif
                @if ($showDispatchExtras ?? false)
                    if (document.getElementById('hold_issue_total_loss')) {
                        const tl = record.total_loss;
                        document.getElementById('hold_issue_total_loss').value = (tl != null && tl !== '') ?
                            String(Math.round(parseFloat(tl))) :
                            '';
                    }
                @endif
                issueRemarkInput.value = record.issue_remark || '';
                toggleRootCauseRemarkField();
                action1Input.value = record.action_1 || '';
                if (action1RemarkInput) {
                    action1RemarkInput.value = hideActionRemark ? '' : (record.action_1_remark || '');
                }
                toggleAction1RemarkField();
                if (trackingNumberInput) trackingNumberInput.value = record.tracking_number || '';
                setModalClaimableRemark(record);
                setModalClaimAmounts(record);
                if (issueLinkInput) issueLinkInput.value = record.issue_link || '';
                replacementTrackingInput.value = record.replacement_tracking || '';
                if (productMasterIdInput) {
                    productMasterIdInput.value = record.product_master_id != null ? String(record.product_master_id) : '';
                }
                if (ctnPkgInput) {
                    const ctnVal = record.ctn_instructions != null ? String(record.ctn_instructions) : '';
                    ctnPkgInput.value = ctnVal;
                    ctnPkgInput.title = ctnVal.trim() ? ctnVal : 'No instructions';
                }
                if (instructionPkgInput) {
                    const pkgVal = record.instructions_item_pkg != null ? String(record.instructions_item_pkg) : '';
                    instructionPkgInput.value = pkgVal;
                    instructionPkgInput.title = pkgVal.trim() ? pkgVal : 'No instructions';
                }
                {
                    const qeIssue = record.qc_enhance_issue != null ? String(record.qc_enhance_issue) : '';
                    const qeAction = record.qc_enhance_action_req != null ? String(record.qc_enhance_action_req) : '';
                    const qeRemark = record.qc_enhance_status_remark != null ? String(record.qc_enhance_status_remark) : '';
                    const tipParts = [];
                    if (qeIssue.trim()) tipParts.push('Issue: ' + qeIssue.trim());
                    if (qeAction.trim()) tipParts.push('Action Req: ' + qeAction.trim());
                    if (qeRemark.trim()) tipParts.push('Status Remark: ' + qeRemark.trim());
                    const tip = tipParts.join('\n') || 'No QC Enhance data';
                    if (qcEnhanceIssueInput) {
                        qcEnhanceIssueInput.value = qeIssue;
                        qcEnhanceIssueInput.title = tip;
                    }
                    if (qcEnhanceActionReqInput) {
                        qcEnhanceActionReqInput.value = qeAction;
                        qcEnhanceActionReqInput.title = tip;
                    }
                    if (qcEnhanceStatusRemarkInput) {
                        qcEnhanceStatusRemarkInput.value = qeRemark;
                        qcEnhanceStatusRemarkInput.title = tip;
                    }
                }
                {
                    const carrierSel = document.getElementById('hold_issue_issue_carrier');
                    if (carrierSel) {
                        const v = String(record.issue_carrier || '').toUpperCase();
                        // Pre-select if it matches one of the dropdown options;
                        // otherwise clear (e.g. legacy stored values).
                        const allowed = ['USPS', 'FEDEX', 'GOFO', 'UPS'];
                        carrierSel.value = allowed.indexOf(v) > -1 ? v : '';
                    }
                }
                @if ($showDispatchExtras ?? false)
                    (function() {
                        const hi1 = document.getElementById('hold_issue_image_1');
                        const hi2 = document.getElementById('hold_issue_image_2');
                        const e1 = document.getElementById('hold_issue_image_1_existing');
                        const e2 = document.getElementById('hold_issue_image_2_existing');
                        if (hi1) hi1.value = '';
                        if (hi2) hi2.value = '';
                        if (e1 && e2) {
                            if (record.image_1_url) {
                                e1.innerHTML = '<span class="text-muted small me-1">Current:</span><a href="' +
                                    escAttr(record.image_1_url) + '" target="_blank" rel="noopener"><img src="' +
                                    escAttr(record.image_1_url) + '" class="issue-modal-thumb" alt="Preview"></a>';
                                e1.classList.remove('d-none');
                            } else {
                                e1.innerHTML = '';
                                e1.classList.add('d-none');
                            }
                            if (record.image_2_url) {
                                e2.innerHTML = '<span class="text-muted small me-1">Current:</span><a href="' +
                                    escAttr(record.image_2_url) + '" target="_blank" rel="noopener"><img src="' +
                                    escAttr(record.image_2_url) + '" class="issue-modal-thumb" alt="Preview"></a>';
                                e2.classList.remove('d-none');
                            } else {
                                e2.innerHTML = '';
                                e2.classList.add('d-none');
                            }
                        }
                    })();
                @endif
                cAction1Input.value = record.c_action_1 || '';
                cAction1RemarkInput.value = record.c_action_1_remark || '';
                // For dept-split groups: pre-select ALL departments in the group
                // (same group_id + same SKU) so saving without changes preserves them.
                let editDepts = rowDepartmentValues(record);
                if (record.group_id) {
                    const set = new Set();
                    holdIssueRows.forEach(function(r) {
                        if (r.group_id === record.group_id && r.sku === record.sku) {
                            rowDepartmentValues(r).forEach(function(d) {
                                set.add(d);
                            });
                        }
                    });
                    if (set.size) editDepts = Array.from(set);
                }
                setDepartmentMultiSelect({
                    departments: editDepts
                });
                let deptOtherNote = String(record.department_other_note || '').trim();
                if (!deptOtherNote && record.group_id) {
                    holdIssueRows.forEach(function(r) {
                        if (r.group_id === record.group_id && r.sku === record.sku) {
                            const n = String(r.department_other_note || '').trim();
                            if (n) deptOtherNote = n;
                        }
                    });
                }
                if (departmentOtherNoteInput) {
                    departmentOtherNoteInput.value = deptOtherNote;
                    if (departmentOtherNoteCharCount) {
                        departmentOtherNoteCharCount.textContent = String(deptOtherNote.length);
                    }
                }
                toggleDepartmentOtherNoteField();
                toggleCAction1RemarkField();
                hideAlert();

                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.textContent = 'Update';
                renderReadOnlyIssueImages(record);
                applyRootCauseOnlyLock(true);

                const modalInstance = window.bootstrap?.Modal?.getOrCreateInstance(modalEl);
                if (modalInstance) modalInstance.show();
            }

            async function archiveRecord(recordId) {
                if (!confirm('Archive this record?')) return;
                try {
                    const response = await fetch(recordsUpdateBaseUrl + '/' + encodeURIComponent(recordId) +
                        '/archive', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                        });
                    const data = await response.json();
                    if (!response.ok) {
                        showAlert(data?.message || 'Unable to archive record.');
                        return;
                    }
                    holdIssueRows = holdIssueRows.filter(r => Number(r.id) !== Number(recordId));
                    buildDeptFilters();
                    buildCarrierFilters();
                    buildClaimDotFilters();
                    renderRows();
                    loadHoldIssueHistoryRows();
                    showAlert(data?.message || 'Hold issue archived successfully.', 'success');
                } catch (error) {
                    showAlert('Unable to archive record. Please try again.');
                }
            }

            async function refreshSkuSuggestions(query) {
                const q = String(query || '').trim();
                if (q.length < 1) {
                    skuDatalist.innerHTML = '';
                    return;
                }

                try {
                    const response = await fetch(skuSearchUrl + '?q=' + encodeURIComponent(q), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await response.json();
                    const list = Array.isArray(data?.skus) ? data.skus : [];

                    skuDatalist.innerHTML = list.map(item => {
                        const sku = item?.sku ?? '';
                        const parent = item?.parent ?? '';
                        const label = parent ? (parent + ' · ' + sku) : sku;
                        return '<option value="' + escAttr(sku) + '" label="' + escAttr(label) +
                            '"></option>';
                    }).join('');
                } catch (e) {
                    skuDatalist.innerHTML = '';
                }
            }

            async function fillSkuDetails() {
                const sku = skuInput.value.trim();
                qtyInput.value = '';
                parentInput.value = '';
                resetSkuImage();
                if (ctnPkgInput) {
                    ctnPkgInput.value = '';
                    ctnPkgInput.title = 'No instructions';
                }
                if (instructionPkgInput) {
                    instructionPkgInput.value = '';
                    instructionPkgInput.title = 'No instructions';
                }
                if (qcEnhanceIssueInput) {
                    qcEnhanceIssueInput.value = '';
                    qcEnhanceIssueInput.title = 'No QC Enhance data';
                }
                if (qcEnhanceActionReqInput) {
                    qcEnhanceActionReqInput.value = '';
                    qcEnhanceActionReqInput.title = 'No QC Enhance data';
                }
                if (qcEnhanceStatusRemarkInput) {
                    qcEnhanceStatusRemarkInput.value = '';
                    qcEnhanceStatusRemarkInput.title = 'No QC Enhance data';
                }
                if (productMasterIdInput) productMasterIdInput.value = '';

                if (!sku) return;

                try {
                    const response = await fetch(skuDetailsUrl + '?sku=' + encodeURIComponent(sku), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const data = await response.json();

                    if (!response.ok || !data.found) {
                        return;
                    }

                    qtyInput.value = data.qty ?? 0;
                    parentInput.value = data.parent ?? '';
                    setSkuImage(data.image_url ?? '');
                    if (productMasterIdInput) {
                        productMasterIdInput.value = data.product_master_id ? String(data.product_master_id) : '';
                    }
                    if (ctnPkgInput) {
                        const ctnVal = data.ctn_instructions != null ? String(data.ctn_instructions) : '';
                        ctnPkgInput.value = ctnVal;
                        ctnPkgInput.title = ctnVal.trim() ? ctnVal : 'No instructions';
                    }
                    if (instructionPkgInput) {
                        const pkgVal = data.instructions_item_pkg != null ? String(data.instructions_item_pkg) : '';
                        instructionPkgInput.value = pkgVal;
                        instructionPkgInput.title = pkgVal.trim() ? pkgVal : 'No instructions';
                    }
                    {
                        const qeIssue = data.qc_enhance_issue != null ? String(data.qc_enhance_issue) : '';
                        const qeAction = data.qc_enhance_action_req != null ? String(data.qc_enhance_action_req) : '';
                        const qeRemark = data.qc_enhance_status_remark != null ? String(data.qc_enhance_status_remark) : '';
                        const tipParts = [];
                        if (qeIssue.trim()) tipParts.push('Issue: ' + qeIssue.trim());
                        if (qeAction.trim()) tipParts.push('Action Req: ' + qeAction.trim());
                        if (qeRemark.trim()) tipParts.push('Status Remark: ' + qeRemark.trim());
                        const tip = tipParts.join('\n') || 'No QC Enhance data';
                        if (qcEnhanceIssueInput) {
                            qcEnhanceIssueInput.value = qeIssue;
                            qcEnhanceIssueInput.title = tip;
                        }
                        if (qcEnhanceActionReqInput) {
                            qcEnhanceActionReqInput.value = qeAction;
                            qcEnhanceActionReqInput.title = tip;
                        }
                        if (qcEnhanceStatusRemarkInput) {
                            qcEnhanceStatusRemarkInput.value = qeRemark;
                            qcEnhanceStatusRemarkInput.title = tip;
                        }
                    }
                } catch (e) {
                    // Keep inputs blank on request errors.
                }
            }

            skuInput.addEventListener('input', () => {
                clearTimeout(skuTimer);
                skuTimer = setTimeout(() => refreshSkuSuggestions(skuInput.value), 220);
            });

            skuInput.addEventListener('focus', () => {
                clearTimeout(skuTimer);
                refreshSkuSuggestions(skuInput.value);
            });

            skuInput.addEventListener('change', fillSkuDetails);
            skuInput.addEventListener('blur', fillSkuDetails);

            issueInput.addEventListener('input', toggleRootCauseRemarkField);
            addRootCauseFoundOptionBtn?.addEventListener('click', function() {
                addRootCauseOption(issueInput, 'root_cause_found', 'hold_issue_root_cause_found_datalist');
            });
            deleteRootCauseFoundOptionBtn?.addEventListener('click', function() {
                deleteRootCauseOption(issueInput, 'root_cause_found', 'hold_issue_root_cause_found_datalist');
            });

            action1Input.addEventListener('input', toggleAction1RemarkField);
            action1Input.addEventListener('change', toggleAction1RemarkField);

            cAction1Input.addEventListener('input', toggleCAction1RemarkField);
            cAction1Input.addEventListener('change', toggleCAction1RemarkField);
            addRootCauseFixedOptionBtn?.addEventListener('click', function() {
                addRootCauseOption(cAction1Input, 'root_cause_fixed', 'hold_issue_root_cause_fixed_datalist');
            });
            deleteRootCauseFixedOptionBtn?.addEventListener('click', function() {
                deleteRootCauseOption(cAction1Input, 'root_cause_fixed',
                'hold_issue_root_cause_fixed_datalist');
            });

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                hideAlert();

                // Guard against double-submission (e.g. double-clicking "Save")
                // that would otherwise create the same record twice.
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn && submitBtn.disabled) {
                    return;
                }

                const sku = skuInput.value.trim();
                const issue = issueInput.value.trim();

                if (!sku) {
                    showAlert('SKU is required.');
                    skuInput.focus();
                    return;
                }
                if (requireRootCauseFound && !issue) {
                    showAlert('Root Cause Found is required.');
                    issueInput.focus();
                    return;
                }
                if (!hideActionRemark && action1Input.value.trim() === 'Other' && action1RemarkInput &&
                    action1RemarkInput.value.trim() === '') {
                    showAlert('Please enter Action remark when Action is Other.');
                    action1RemarkInput.focus();
                    return;
                }
                if (issueInput.value.trim() === 'Other' && issueRemarkInput.value.trim() === '') {
                    showAlert('Please enter Root Cause remark for Other.');
                    issueRemarkInput.focus();
                    return;
                }
                if (cAction1Input.value.trim() === 'Other' && cAction1RemarkInput.value.trim() === '') {
                    showAlert('Please enter Root Cause Fixed remark for Other.');
                    cAction1RemarkInput.focus();
                    return;
                }
                const deptPayload = getDepartmentPayload();
                if (!deptPayload.length) {
                    showAlert('Select at least one department.');
                    if (departmentInput) departmentInput.focus();
                    return;
                }
                const deptOtherNoteVal = (departmentOtherNoteInput?.value || '').trim();
                if (deptPayload.includes('Other') && deptOtherNoteVal === '') {
                    showAlert('Please enter Responsible Dept notes when Other is selected.');
                    departmentOtherNoteInput?.focus();
                    return;
                }

                const originalSubmitLabel = submitBtn ? submitBtn.textContent : '';
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Saving...';
                }

                try {
                    // ── Collect extra SKU rows (dispatch issues only) ──────────────────
                    const extraSkuRows = document.querySelectorAll(
                        '#extra-sku-rows-container .extra-sku-row');
                    const isMultiSku = extraSkuRows.length > 0;

                    const sharedFields = {
                        issue: issue,
                        @if (($showDispatchExtras ?? false) || ($showOrderIdField ?? false))
                            order_number: (document.getElementById('hold_issue_order_number')?.value ||
                                '').trim(),
                        @endif
                        @if (($showDispatchExtras ?? false) && !($hideLossDollarInput ?? false))
                            total_loss: document.getElementById('hold_issue_total_loss')?.value || '',
                        @endif
                        marketplace_1: marketplace1Input.value.trim(),
                        what_happened: whatHappenedInput.value.trim(),
                        issue_remark: issueRemarkInput.value.trim(),
                        action_1: action1Input.value.trim(),
                        action_1_remark: hideActionRemark ? '' : (action1RemarkInput?.value || '')
                        .trim(),
                        @if ($showDispatchExtras ?? false)
                            tracking_number: (trackingNumberInput?.value || '').trim(),
                            issue_link: (issueLinkInput?.value || '').trim(),
                        @endif
                        replacement_tracking: replacementTrackingInput.value.trim(),
                        c_action_1: cAction1Input.value.trim(),
                        c_action_1_remark: cAction1RemarkInput.value.trim(),
                        department: deptPayload,
                        department_other_note: deptPayload.includes('Other') ? deptOtherNoteVal : '',
                        @if ($showCarrierColumn ?? false)
                            issue_carrier: (function() {
                                const el = document.getElementById('hold_issue_issue_carrier');
                                const v = el ? String(el.value || '').trim() : '';
                                return v.length ? v : '';
                            })(),
                        @endif
                    };
                    if (singleEntryIssueBoard) {
                        sharedFields.single_entry_board = true;
                    }

                    let payload;
                    if (isMultiSku) {
                        // Collect all SKUs into the skus[] array
                        const skus = [{
                            sku: sku,
                            qty: qtyInput.value === '' ? 0 : Number(qtyInput.value),
                            order_qty: orderQtyInput.value === '' ? null : Number(orderQtyInput
                                .value),
                            parent: parentInput.value.trim(),
                        }];
                        extraSkuRows.forEach(rowEl => {
                            const skuVal = rowEl.querySelector('.extra-sku-input')?.value?.trim() ||
                                '';
                            if (skuVal) {
                                skus.push({
                                    sku: skuVal,
                                    qty: Number(rowEl.querySelector('.extra-sku-qty')
                                        ?.value || 0),
                                    order_qty: rowEl.querySelector('.extra-sku-order-qty')
                                        ?.value !== '' ?
                                        Number(rowEl.querySelector('.extra-sku-order-qty')
                                            ?.value) :
                                        null,
                                    parent: rowEl.querySelector('.extra-sku-parent')?.value
                                        ?.trim() || '',
                                });
                            }
                        });
                        payload = {
                            ...sharedFields,
                            skus
                        };
                    } else {
                        payload = {
                            sku: sku,
                            qty: qtyInput.value === '' ? 0 : Number(qtyInput.value),
                            order_qty: orderQtyInput.value === '' ? null : Number(orderQtyInput.value),
                            parent: parentInput.value.trim(),
                            ...sharedFields,
                        };
                    }

                    const isEdit = editingIssueId !== null;
                    const targetUrl = isEdit ?
                        recordsUpdateBaseUrl + '/' + encodeURIComponent(editingIssueId) :
                        recordsStoreUrl;

                    let response;
                    if (showDispatchExtras) {
                        const fd = new FormData();
                        if (isEdit) fd.append('_method', 'PUT');
                        fillIssueFormData(fd, payload, isMultiSku);
                        response = await fetch(targetUrl, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: fd,
                        });
                    } else {
                        response = await fetch(targetUrl, {
                            method: isEdit ? 'PUT' : 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrfToken,
                            },
                            body: JSON.stringify(payload),
                        });
                    }

                    const data = await response.json();

                    if (!response.ok) {
                        if (data?.errors && typeof data.errors === 'object') {
                            const firstKey = Object.keys(data.errors)[0];
                            const firstError = firstKey ? data.errors[firstKey]?.[0] : null;
                            showAlert(firstError || data?.message || 'Unable to save hold issue.');
                            return;
                        }
                        showAlert(data?.message || 'Unable to save hold issue.');
                        return;
                    }

                    // Persist CTN PKG + Instruction PKG + QC Enhance (same sources as table columns)
                    await saveCtnPkgFromModal();
                    await saveInstructionPkgFromModal();
                    await saveQcEnhanceFromModal();
                    await saveClaimableRemarkFromModal();
                    await saveClaimAmountsFromModal();

                    // Reload so instruction columns reflect saved values
                    await loadHoldIssueRows();
                    loadHoldIssueHistoryRows();
                    showAlert(data?.message || (isEdit ? 'Hold issue updated successfully.' :
                        'Hold issue saved successfully.'), 'success');

                    const modalInstance = window.bootstrap?.Modal?.getInstance(modalEl);
                    if (modalInstance) {
                        setTimeout(() => {
                            modalInstance.hide();
                        }, 250);
                    }
                } catch (error) {
                    showAlert('Unable to save hold issue. Please try again.');
                } finally {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = originalSubmitLabel || 'Save';
                    }
                }
            });

            tableBody.addEventListener('focusout', (event) => {
                const instrInp = event.target.closest('.qc-ctn-instructions-input');
                if (instrInp && tableBody.contains(instrInp)) {
                    saveQcCtnInstructionsFromInput(instrInp);
                }
                const ampInp = event.target.closest('.carrier-amp-usd-input');
                if (ampInp && tableBody.contains(ampInp) && showAmpUsdColumn) {
                    saveAmpUsdFromInput(ampInp);
                }
                const amtRecInp = event.target.closest('.carrier-amt-rec-input');
                if (amtRecInp && tableBody.contains(amtRecInp) && showAmtRecColumn) {
                    saveAmtRecFromInput(amtRecInp);
                }
                const remarkInp = event.target.closest('.carrier-claimable-remark-input');
                if (remarkInp && tableBody.contains(remarkInp) && showClaimableRemarkColumn) {
                    saveClaimableRemarkFromInput(remarkInp);
                }
                const lossInp = event.target.closest('.issue-loss-input');
                if (lossInp && tableBody.contains(lossInp) && showLossColumn) {
                    saveTotalLossFromInput(lossInp);
                }
            });

            tableBody.addEventListener('input', (event) => {
                const remarkInp = event.target.closest('.carrier-claimable-remark-input');
                if (!remarkInp || !tableBody.contains(remarkInp) || !showClaimableRemarkColumn) return;
                if (countWords(remarkInp.value) > CLAIMABLE_REMARK_MAX_WORDS) {
                    remarkInp.value = clampWords(remarkInp.value, CLAIMABLE_REMARK_MAX_WORDS);
                }
                syncClaimableRemarkCount(remarkInp);
            });

            tableBody.addEventListener('keydown', (event) => {
                const remarkInp = event.target.closest('.carrier-claimable-remark-input');
                if (remarkInp && tableBody.contains(remarkInp) && showClaimableRemarkColumn) {
                    if (event.key === 'Enter' && !event.shiftKey) {
                        event.preventDefault();
                        remarkInp.blur();
                    }
                    return;
                }
                const lossInp = event.target.closest('.issue-loss-input');
                if (lossInp && tableBody.contains(lossInp) && showLossColumn && event.key === 'Enter') {
                    event.preventDefault();
                    lossInp.blur();
                }
            });

            tableBody.addEventListener('change', (event) => {
                const carrierSel = event.target.closest('.carrier-issue-carrier-select');
                if (carrierSel && tableBody.contains(carrierSel) && showCarrierColumn) {
                    saveIssueCarrierFromSelect(carrierSel);
                }
            });

            historyTableBody?.addEventListener('focusout', (event) => {
                const instrInp = event.target.closest('.qc-ctn-instructions-input');
                if (instrInp && historyTableBody.contains(instrInp)) {
                    saveQcCtnInstructionsFromInput(instrInp);
                }
            });

            historyTableBody?.addEventListener('click', (event) => {
                const qcCopyHist = event.target.closest('.qc-copy-ctn-instr');
                if (qcCopyHist && historyTableBody.contains(qcCopyHist)) {
                    copyQcCtnInstrFromButton(qcCopyHist);
                    return;
                }

                const detailsBtn = event.target.closest('.qc-details-btn');
                if (detailsBtn && historyTableBody.contains(detailsBtn)) {
                    event.preventDefault();
                    const id = detailsBtn.getAttribute('data-id');
                    const record = (Array.isArray(holdIssueHistoryRows) ? holdIssueHistoryRows : [])
                        .find(r => String(r?.id ?? '') === String(id));
                    openQcDetailsModal(record);
                }
            });

            tableBody.addEventListener('click', (event) => {
                const qcCopyCtn = event.target.closest('.qc-copy-ctn-instr');
                if (qcCopyCtn && tableBody.contains(qcCopyCtn)) {
                    copyQcCtnInstrFromButton(qcCopyCtn);
                    return;
                }

                const detailsBtn = event.target.closest('.qc-details-btn');
                if (detailsBtn && tableBody.contains(detailsBtn)) {
                    event.preventDefault();
                    const record = getRecordById(detailsBtn.getAttribute('data-id'));
                    openQcDetailsModal(record);
                    return;
                }

                const historyBtn = event.target.closest('.qc-row-history-btn');
                if (historyBtn && tableBody.contains(historyBtn) && showRowHistoryColumn) {
                    event.preventDefault();
                    const record = getRecordById(historyBtn.getAttribute('data-id'));
                    openRowHistoryModal(record);
                    return;
                }

                const recdBtn = event.target.closest('.claim-recd-btn');
                if (recdBtn && tableBody.contains(recdBtn) && showClaimReceivedColumn) {
                    event.preventDefault();
                    patchClaimReceivedToggle(recdBtn);
                    return;
                }

                const claimBtn = event.target.closest('.claim-filed-toggle');
                if (claimBtn && tableBody.contains(claimBtn) && showClaimFiledColumn) {
                    event.preventDefault();
                    patchClaimFiledToggle(claimBtn);
                    return;
                }

                const claimableBtn = event.target.closest('.claimable-toggle');
                if (claimableBtn && tableBody.contains(claimableBtn) && showClaimableColumn) {
                    event.preventDefault();
                    patchClaimableToggle(claimableBtn);
                    return;
                }

                const editBtn = event.target.closest('.hold-edit-btn');
                if (editBtn) {
                    const record = getRecordById(editBtn.getAttribute('data-id'));
                    openEditModal(record);
                    return;
                }

                const archiveBtn = event.target.closest('.hold-archive-btn');
                if (archiveBtn) {
                    archiveRecord(archiveBtn.getAttribute('data-id'));
                }

                const copyBtn = event.target.closest('.copy-order-btn');
                if (copyBtn) {
                    const text = copyBtn.getAttribute('data-copy') || '';
                    navigator.clipboard.writeText(text).then(() => {
                        copyBtn.classList.add('copied');
                        copyBtn.innerHTML = '<i class="bi bi-clipboard-check"></i>';
                        setTimeout(() => {
                            copyBtn.classList.remove('copied');
                            copyBtn.innerHTML = '<i class="bi bi-clipboard"></i>';
                        }, 1500);
                    }).catch(() => {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    });
                }

                const copyTrackBtn = event.target.closest('.copy-tracking-btn');
                if (copyTrackBtn) {
                    const text = copyTrackBtn.getAttribute('data-copy') || '';
                    navigator.clipboard.writeText(text).then(() => {
                        copyTrackBtn.classList.add('copied');
                        copyTrackBtn.innerHTML = '<i class="bi bi-clipboard-check"></i>';
                        setTimeout(() => {
                            copyTrackBtn.classList.remove('copied');
                            copyTrackBtn.innerHTML = '<i class="bi bi-clipboard"></i>';
                        }, 1500);
                    }).catch(() => {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    });
                }
            });

            btnShowHistory?.addEventListener('click', () => {
                historyCard.classList.remove('d-none');
                loadHoldIssueHistoryRows();
                historyCard.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            });

            document.getElementById('btnExportCsv').addEventListener('click', () => {
                function csvEscape(val) {
                    const str = String(val ?? '').replace(/"/g, '""');
                    return /[",\n\r]/.test(str) ? `"${str}"` : str;
                }

                function buildCsv(headers, rows) {
                    const lines = [headers.map(csvEscape).join(',')];
                    rows.forEach(r => lines.push(r.map(csvEscape).join(',')));
                    return lines.join('\r\n');
                }

                function downloadCsv(content, filename) {
                    const blob = new Blob([content], {
                        type: 'text/csv;charset=utf-8;'
                    });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = filename;
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    URL.revokeObjectURL(url);
                }

                const exportIncludeOrderId = @json((bool) (($showOrderIdField ?? false) || ($showDispatchExtras ?? false)));
                const exportOrderIdLabel = @json(
                    ($showDispatchExtras ?? false) ? 'Order Number' : ($orderIdFieldLabel ?? 'Order ID')
                );
                const activeHeaders = ['#', 'SKU'];
                if (exportIncludeOrderId) {
                    activeHeaders.push(exportOrderIdLabel);
                }
                activeHeaders.push('Order QTY', 'MKT', 'Issue?', 'Action');
                if (!hideActionRemark) {
                    activeHeaders.push('Action Remark');
                }
                if (showDispatchExtras) {
                    activeHeaders.push(showClaimTrackingColumn ? 'Tracking ID' : 'Tracking', 'Link');
                }
                if (!hideReplacementTrackingOnBoard) {
                    activeHeaders.push('Replacement Tracking ID');
                }
                activeHeaders.push('Root Cause Found', 'Root Cause Remark', 'Root Cause Fixed',
                    'Root Cause Fixed Remark');
                if (!hideDepartmentColumnAndFilter) {
                    activeHeaders.push('Dept');
                }
                activeHeaders.push('Created By', 'Created At');
                if (showClaimableRemarkColumn) {
                    activeHeaders.push('Not claimable reason');
                }
                const exportSource = (showDateRangeFilter && dateRangeIsActive())
                    ? getFilteredRows()
                    : holdIssueRows;
                const activeData = exportSource.map(r => {
                    const row = [r.id, r.sku];
                    if (exportIncludeOrderId) {
                        row.push(r.order_number || '');
                    }
                    row.push(r.order_qty, r.marketplace_1, r.what_happened, r.action_1);
                    if (!hideActionRemark) {
                        row.push(r.action_1_remark);
                    }
                    if (showDispatchExtras) {
                        row.push(r.tracking_number || '');
                        row.push(r.issue_link || '');
                    }
                    if (!hideReplacementTrackingOnBoard) {
                        row.push(r.replacement_tracking);
                    }
                    row.push(
                        r.issue, r.issue_remark, r.c_action_1, r.c_action_1_remark
                    );
                    if (!hideDepartmentColumnAndFilter) {
                        row.push(r.department || '');
                    }
                    row.push(r.created_by, r.created_at);
                    if (showClaimableRemarkColumn) {
                        row.push(r.claimable_remark || '');
                    }
                    return row;
                });

                const pageTitle = document.querySelector(
                        'h4.page-title, h1.page-title, .page-title h4, .page-title h1')?.textContent?.trim() ||
                    document.title || 'export';
                const safeTitle = pageTitle.replace(/[^a-z0-9_\-]/gi, '_').toLowerCase();
                const dateStr = new Date().toISOString().slice(0, 10);

                downloadCsv(buildCsv(activeHeaders, activeData), `${safeTitle}_active_${dateStr}.csv`);
            });

            document.getElementById('btnImportCsv')?.addEventListener('click', () => {
                document.getElementById('importCsvFile').value = '';
                document.getElementById('importCsvAlert').className = 'd-none mb-3';
                document.getElementById('importCsvAlert').innerHTML = '';
                document.getElementById('importCsvProgress').classList.add('d-none');
                document.getElementById('importCsvErrors').classList.add('d-none');
                document.getElementById('importCsvErrorList').innerHTML = '';
                new bootstrap.Modal(document.getElementById('importCsvModal')).show();
            });

            document.getElementById('importCsvSampleLink').addEventListener('click', (e) => {
                e.preventDefault();
                const headers = @json($importCsvHeaders);
                const sample = @json($importCsvSampleRow);
                const csv = [headers.join(','), sample.join(',')].join('\r\n');
                const blob = new Blob([csv], {
                    type: 'text/csv;charset=utf-8;'
                });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'import_sample.csv';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(url);
            });

            document.getElementById('importCsvSubmitBtn').addEventListener('click', async () => {
                const fileInput = document.getElementById('importCsvFile');
                const alertEl = document.getElementById('importCsvAlert');
                const progressEl = document.getElementById('importCsvProgress');
                const errorsEl = document.getElementById('importCsvErrors');
                const errList = document.getElementById('importCsvErrorList');

                if (!fileInput.files.length) {
                    alertEl.className = 'alert alert-warning mb-3';
                    alertEl.textContent = 'Please select a CSV file.';
                    return;
                }

                const importUrl = '{{ $importUrl ?? '' }}';
                if (!importUrl) {
                    alertEl.className = 'alert alert-danger mb-3';
                    alertEl.textContent = 'Import URL is not configured for this page.';
                    return;
                }

                const formData = new FormData();
                formData.append('file', fileInput.files[0]);
                formData.append('_token', document.querySelector('meta[name="csrf-token"]').content);

                alertEl.className = 'd-none mb-3';
                progressEl.classList.remove('d-none');
                errorsEl.classList.add('d-none');
                document.getElementById('importCsvSubmitBtn').disabled = true;

                try {
                    const res = await fetch(importUrl, {
                        method: 'POST',
                        body: formData
                    });
                    const data = await res.json();
                    progressEl.classList.add('d-none');

                    if (res.ok) {
                        alertEl.className = 'alert alert-success mb-3';
                        alertEl.textContent = data.message || 'Import complete.';
                        if (data.errors && data.errors.length) {
                            errList.innerHTML = data.errors.map(e => `<li>${e}</li>`).join('');
                            errorsEl.classList.remove('d-none');
                        }
                        await loadHoldIssueRows();
                    } else {
                        alertEl.className = 'alert alert-danger mb-3';
                        alertEl.textContent = data.message || 'Import failed.';
                    }
                } catch (err) {
                    progressEl.classList.add('d-none');
                    alertEl.className = 'alert alert-danger mb-3';
                    alertEl.textContent = 'Network error. Please try again.';
                } finally {
                    document.getElementById('importCsvSubmitBtn').disabled = false;
                }
            });

            // ── Multi-SKU: Add Another SKU row (dispatch issues only) ────────────
            const btnAddSkuRow = document.getElementById('btn-add-sku-row');
            if (btnAddSkuRow) {
                btnAddSkuRow.addEventListener('click', function() {
                    const container = document.getElementById('extra-sku-rows-container');
                    if (!container) return;

                    const rowEl = document.createElement('div');
                    rowEl.className = 'extra-sku-row border rounded p-2 mb-2 position-relative';
                    rowEl.innerHTML = `
                        <button type="button" class="btn-close position-absolute top-0 end-0 m-1 remove-extra-sku-row"
                            style="font-size:0.65rem;" title="Remove this SKU"></button>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-8">
                                <label class="form-label small mb-1">SKU <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm extra-sku-input"
                                    list="hold_issue_sku_datalist" placeholder="Search SKU" autocomplete="off">
                                <div class="mt-1 d-none extra-sku-image-wrap">
                                    <img src="" class="sku-image-preview" style="width:52px;height:52px;">
                                </div>
                            </div>
                            <div style="display:none;">
                                <input type="number" class="form-control form-control-sm extra-sku-qty" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">QTY</label>
                                <input type="number" class="form-control form-control-sm extra-sku-order-qty" min="0" step="1" placeholder="Qty">
                            </div>
                            <div style="display:none;">
                                <input type="text" class="form-control form-control-sm extra-sku-parent" readonly>
                            </div>
                        </div>`;
                    container.appendChild(rowEl);

                    // Wire up SKU lookup for this new row
                    const skuInput = rowEl.querySelector('.extra-sku-input');
                    const qtyInp = rowEl.querySelector('.extra-sku-qty');
                    const parentInp = rowEl.querySelector('.extra-sku-parent');
                    const imgWrap = rowEl.querySelector('.extra-sku-image-wrap');
                    const imgEl = imgWrap?.querySelector('img');

                    let timer = null;
                    async function fetchAndFill(skuVal) {
                        const s = String(skuVal || '').trim();
                        qtyInp.value = '';
                        parentInp.value = '';
                        if (imgWrap) imgWrap.classList.add('d-none');
                        if (!s) return;
                        try {
                            const res = await fetch(skuDetailsUrl + '?sku=' + encodeURIComponent(s), {
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                }
                            });
                            const d = await res.json();
                            if (d.found) {
                                qtyInp.value = d.qty ?? 0;
                                parentInp.value = d.parent ?? '';
                                if (d.image_url && imgEl && imgWrap) {
                                    imgEl.src = d.image_url;
                                    imgWrap.classList.remove('d-none');
                                }
                            }
                        } catch (e) {
                            /* ignore */ }
                    }
                    skuInput.addEventListener('input', () => {
                        clearTimeout(timer);
                        timer = setTimeout(() => refreshSkuSuggestions(skuInput.value), 220);
                    });
                    skuInput.addEventListener('change', () => fetchAndFill(skuInput.value));
                    skuInput.addEventListener('blur', () => fetchAndFill(skuInput.value));
                    skuInput.focus();
                });

                // Remove a row when × is clicked
                document.getElementById('extra-sku-rows-container')?.addEventListener('click', function(e) {
                    const removeBtn = e.target.closest('.remove-extra-sku-row');
                    if (removeBtn) {
                        removeBtn.closest('.extra-sku-row')?.remove();
                    }
                });
            }

            modalEl.addEventListener('hidden.bs.modal', resetForm);
            buildDepartmentDropdown();
            if (departmentOtherNoteInput) {
                departmentOtherNoteInput.addEventListener('input', function () {
                    if (departmentOtherNoteCharCount) {
                        departmentOtherNoteCharCount.textContent = String(
                            departmentOtherNoteInput.value.length
                        );
                    }
                });
            }
            initializeDynamicRootCauseOptions();
            toggleRootCauseRemarkField();
            toggleAction1RemarkField();
            toggleCAction1RemarkField();
            toggleDepartmentOtherNoteField();
            renderRows();
            renderHistoryRows();
            loadHoldIssueRows();

            @if ($showDispatchExtras ?? false)
                // ── L30 Loss Badge ────────────────────────────────────────────────────
                const l30LossUrl = @json(route('customer.care.dispatch.issues.l30.loss'));
                let l30Data = null;
                let l30SparkChart = null;
                let l30FullChart = null;

                async function loadL30Loss() {
                    try {
                        let url = l30LossUrl;
                        if (activeDeptFilter) url += '?department=' + encodeURIComponent(activeDeptFilter);
                        const res = await fetch(url, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                        });
                        if (!res.ok) return;
                        const json = await res.json();
                        l30Data = json;

                        const totalEl = document.getElementById('l30-badge-total');
                        if (totalEl) {
                            totalEl.textContent = '$' + Math.round(json.total || 0);
                        }
                        renderL30Sparkline(json.daily || []);
                    } catch (e) {
                        /* silent */ }
                }

                function renderL30Sparkline(daily) {
                    /* sparklines hidden */ }

                function _l30CalcStats(vals) {
                    const sorted = [...vals].sort((a, b) => a - b);
                    const mid = Math.floor(sorted.length / 2);
                    const median = sorted.length % 2 !== 0 ? sorted[mid] : (sorted[mid - 1] + sorted[mid]) / 2;
                    return {
                        min: sorted[0] ?? 0,
                        max: sorted[sorted.length - 1] ?? 0,
                        median
                    };
                }

                const _medianLinePlugin = {
                    id: 'l30MedianLine',
                    afterDraw(chart) {
                        const median = chart._l30Median;
                        if (median == null) return;
                        const yScale = chart.scales.y,
                            xScale = chart.scales.x,
                            ctx = chart.ctx;
                        const yPixel = yScale.getPixelForValue(median);
                        ctx.save();
                        ctx.setLineDash([6, 4]);
                        ctx.strokeStyle = '#6c757d';
                        ctx.lineWidth = 1.2;
                        ctx.beginPath();
                        ctx.moveTo(xScale.left, yPixel);
                        ctx.lineTo(xScale.right, yPixel);
                        ctx.stroke();
                        ctx.restore();
                    }
                };

                function _makeValueLabelsPlugin(vals, fmt) {
                    return {
                        id: 'l30ValueLabels',
                        afterDatasetsDraw(chart) {
                            const meta = chart.getDatasetMeta(0);
                            const ctx = chart.ctx;
                            ctx.save();
                            ctx.font = 'bold 10px Inter,system-ui,sans-serif';
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'bottom';
                            meta.data.forEach((pt, i) => {
                                const v = vals[i];
                                const color = i === 0 ? '#6c757d' : v > vals[i - 1] ? '#28a745' : v < vals[i -
                                    1] ? '#dc3545' : '#6c757d';
                                ctx.fillStyle = color;
                                const offsetY = (i % 2 === 0) ? -10 : -20;
                                ctx.fillText(fmt(v), pt.x, pt.y + offsetY);
                            });
                            ctx.restore();
                        }
                    };
                }

                function _buildLineChart(canvasId, labels, vals, fmt, color, lineChart) {
                    const canvas = document.getElementById(canvasId);
                    if (!canvas) return null;
                    if (lineChart) {
                        lineChart.destroy();
                        lineChart = null;
                    }
                    const {
                        min,
                        max,
                        median
                    } = _l30CalcStats(vals);
                    const range = max - min || 1;
                    const dotColors = vals.map((v, i) => i === 0 ? '#6c757d' : v > vals[i - 1] ? '#28a745' : v < vals[
                        i - 1] ? '#dc3545' : '#6c757d');
                    const chart = new Chart(canvas.getContext('2d'), {
                        type: 'line',
                        data: {
                            labels,
                            datasets: [{
                                data: vals,
                                backgroundColor: color + '18',
                                borderColor: '#adb5bd',
                                borderWidth: 1.5,
                                fill: true,
                                tension: 0.3,
                                pointRadius: 3,
                                pointHoverRadius: 5,
                                pointBackgroundColor: dotColors,
                                pointBorderColor: dotColors,
                                pointBorderWidth: 1.5
                            }]
                        },
                        plugins: [_medianLinePlugin, _makeValueLabelsPlugin(vals, fmt)],
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            layout: {
                                padding: {
                                    top: 28,
                                    left: 2,
                                    right: 2,
                                    bottom: 2
                                }
                            },
                            plugins: {
                                legend: {
                                    display: false
                                },
                                tooltip: {
                                    titleFont: {
                                        size: 10
                                    },
                                    bodyFont: {
                                        size: 10
                                    },
                                    padding: 6,
                                    callbacks: {
                                        label: ctx => {
                                            const parts = ['Value: ' + fmt(ctx.raw)];
                                            if (ctx.dataIndex > 0) {
                                                const diff = ctx.raw - vals[ctx.dataIndex - 1];
                                                parts.push('vs Yesterday: ' + (diff > 0 ? '▲' : diff < 0 ?
                                                    '▼' : '▬') + ' ' + fmt(Math.abs(diff)));
                                            }
                                            return parts;
                                        }
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    min: Math.max(0, min - range * 0.1),
                                    max: max + range * 0.1,
                                    ticks: {
                                        font: {
                                            size: 9
                                        },
                                        callback: v => fmt(v)
                                    }
                                },
                                x: {
                                    ticks: {
                                        maxRotation: 45,
                                        minRotation: 45,
                                        font: {
                                            size: 8
                                        },
                                        autoSkip: labels.length > 20,
                                        maxTicksLimit: 31
                                    }
                                }
                            }
                        }
                    });
                    chart._l30Median = median;
                    return chart;
                }

                function renderL30FullChart(daily) {
                    const labels = daily.map(d => d.date);
                    const vals = daily.map(d => parseFloat(d.loss) || 0);
                    const fmt = v => '$' + Math.round(v).toLocaleString('en-US');
                    l30FullChart = _buildLineChart('l30LossLineChart', labels, vals, fmt, '#dc3545', l30FullChart);
                    if (l30FullChart) {
                        const {
                            min,
                            max,
                            median
                        } = _l30CalcStats(vals);
                        document.getElementById('l30-loss-highest').textContent = fmt(max);
                        document.getElementById('l30-loss-median').textContent = fmt(median);
                        document.getElementById('l30-loss-lowest').textContent = fmt(min);
                    }
                }

                function renderL30Table(daily) {
                    /* removed */ }

                loadL30Loss();

                document.getElementById('l30LossModal')?.addEventListener('show.bs.modal', () => {
                    const daily = l30Data?.daily || [];
                    const rangeEl = document.getElementById('l30-modal-range');
                    if (rangeEl && l30Data) rangeEl.textContent = ' (' + l30Data.from + ' → ' + l30Data.to +
                    ')';
                    renderL30FullChart(daily);
                });

                // ── L30 Issues Badge ──────────────────────────────────────────────────
                // Graph points are rolling L30 totals (not that day's issue count).
                const l30IssuesUrl = @json(route('customer.care.dispatch.issues.l30.issues'));
                let l30IssuesData = null;
                let l30IssuesFullChart = null;
                let l30IssuesDays = 30;

                function renderL30IssuesFullChart(series) {
                    const labels = series.map(d => d.date);
                    const vals = series.map(d => d.count);
                    const fmt = v => Math.round(v).toLocaleString('en-US');
                    l30IssuesFullChart = _buildLineChart('l30IssuesLineChart', labels, vals, fmt, '#0d6efd',
                        l30IssuesFullChart);
                    if (l30IssuesFullChart) {
                        const {
                            min,
                            max,
                            median
                        } = _l30CalcStats(vals);
                        document.getElementById('l30-issues-highest').textContent = fmt(max);
                        document.getElementById('l30-issues-median').textContent = fmt(median);
                        document.getElementById('l30-issues-lowest').textContent = fmt(min);
                    }
                }

                async function loadL30Issues() {
                    try {
                        let url = l30IssuesUrl + '?days=' + l30IssuesDays;
                        if (activeDeptFilter) url += '&department=' + encodeURIComponent(activeDeptFilter);
                        const res = await fetch(url, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                        });
                        if (!res.ok) return;
                        const json = await res.json();
                        l30IssuesData = json;

                        const totalEl = document.getElementById('l30-issues-badge-total');
                        if (totalEl) totalEl.textContent = json.total || 0;
                        const labelEl = document.getElementById('l30-issues-badge-label');
                        if (labelEl) labelEl.textContent = 'L' + l30IssuesDays;
                    } catch (e) {
                        /* silent */ }
                }

                loadL30Issues();

                document.getElementById('l30IssuesModal')?.addEventListener('show.bs.modal', () => {
                    const series = l30IssuesData?.daily || [];
                    const rangeEl = document.getElementById('l30-issues-modal-range');
                    if (rangeEl && l30IssuesData) {
                        rangeEl.textContent = ' (' + l30IssuesData.from + ' → ' + l30IssuesData.to + ')';
                    }
                    renderL30IssuesFullChart(series);
                });
            @endif

            // ── Auto-scroll modal when tabbing through fields ─────────────────────
            const modal = document.getElementById('ordersOnHoldIssueModal');
            const modalBody = modal?.querySelector('.modal-body');

            if (modal && modalBody) {
                // Add focus listener to all form inputs in the modal
                modal.addEventListener('focusin', (event) => {
                    const target = event.target;
                    if (target && (target.tagName === 'INPUT' || target.tagName === 'SELECT' || target
                            .tagName === 'TEXTAREA')) {
                        // Small delay to ensure the field is focused
                        setTimeout(() => {
                            const rect = target.getBoundingClientRect();
                            const modalBodyRect = modalBody.getBoundingClientRect();

                            // Check if element is not fully visible in modal body
                            if (rect.bottom > modalBodyRect.bottom || rect.top < modalBodyRect.top) {
                                // Calculate scroll position to center the element
                                const elementTop = target.offsetTop;
                                const elementHeight = target.offsetHeight;
                                const modalBodyHeight = modalBody.clientHeight;

                                // Scroll to show the element with some padding
                                const scrollTo = elementTop - (modalBodyHeight / 2) + (elementHeight /
                                    2);
                                modalBody.scrollTo({
                                    top: Math.max(0, scrollTo),
                                    behavior: 'smooth'
                                });
                            }
                        }, 50);
                    }
                });
            }

            @if (!empty($showMonthlyReport))
            if (window.IssueBoardReport) {
                window.IssueBoardReport.init({
                    getRows: function () {
                        return holdIssueRows.map(function (r) {
                            const tl = r.total_loss;
                            const hasLoss = tl != null && tl !== '' && !isNaN(parseFloat(tl));
                            const price = r.amz_price;
                            const loss = hasLoss ? parseFloat(tl) : ((price != null && price !== '' && !isNaN(parseFloat(price))) ? parseFloat(price) : 0);
                            return Object.assign({}, r, {
                                created_at: r.created_at_raw || r.created_at,
                                total_loss: loss,
                            });
                        });
                    }
                });
            }
            @endif
        })();
    </script>
@endsection
