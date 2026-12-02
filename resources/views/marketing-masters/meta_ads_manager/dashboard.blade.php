@extends('layouts.vertical', ['title' => 'Meta Ads Manager - Dashboard', 'mode' => $mode ?? '', 'demo' => $demo ?? ''])

@section('css')
    @vite(['node_modules/admin-resources/rwd-table/rwd-table.min.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.css">
    <style>
        .mad-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .35rem;
            margin-bottom: .35rem;
        }
        .mad-toolbar .form-control,
        .mad-toolbar .btn { flex: 0 0 auto; height: 31px; font-size: 12px; padding: .2rem .45rem; white-space: nowrap; }
        .mad-toolbar select.form-control { width: auto !important; max-width: 220px; }
        .mad-toolbar input[type="date"] { width: 128px; }
        .mad-kpi {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            flex: 0 0 auto;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            padding: .25rem .45rem;
            border-radius: 6px;
            white-space: nowrap;
        }
        .mad-chg {
            background: rgba(255,255,255,.88);
            border-radius: 4px;
            padding: 0 .25rem;
            font-size: 11px;
            font-weight: 700;
        }
        .mad-good { color: #166534; }
        .mad-bad { color: #b91c1c; }
    </style>
@endsection

@section('content')
    @include('layouts.shared/page-title', ['sub_title' => 'Marketing Masters', 'page_title' => 'Meta Ads Manager - Dashboard'])
    <div class="px-2 py-1">
    <form method="GET" action="{{ route('meta.ads.manager.dashboard') }}" id="filterForm" class="mad-toolbar">
        <select name="ad_account_id" class="form-control form-control-sm" title="Ad Account" onchange="document.getElementById('filterForm').submit()">
            <option value="">All Accounts</option>
            @foreach($adAccounts as $account)
                <option value="{{ $account->id }}" {{ $selectedAdAccountId == $account->id ? 'selected' : '' }}>
                    {{ $account->name }}
                </option>
            @endforeach
        </select>
        <input type="date" name="date_start" class="form-control form-control-sm" title="Date Start" value="{{ $dateStart }}" onchange="document.getElementById('filterForm').submit()">
        <input type="date" name="date_end" class="form-control form-control-sm" title="Date End" value="{{ $dateEnd }}" onchange="document.getElementById('filterForm').submit()">
        <button type="submit" class="btn btn-sm btn-primary" title="Apply filters">Apply</button>

        <span class="mad-kpi" style="background:#ef4444;" title="Spend vs previous period">
            Spend ${{ number_format($currentKPIs['spend'], 2) }}
            <span class="mad-chg {{ $changes['spend'] >= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['spend'] >= 0 ? '▲' : '▼' }} {{ abs($changes['spend']) }}%</span>
        </span>
        <span class="mad-kpi" style="background:#4c7ed8;" title="Impressions vs previous period">
            Impr {{ number_format($currentKPIs['impressions']) }}
            <span class="mad-chg {{ $changes['impressions'] >= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['impressions'] >= 0 ? '▲' : '▼' }} {{ abs($changes['impressions']) }}%</span>
        </span>
        <span class="mad-kpi" style="background:#f59e0b;color:#000;" title="Clicks vs previous period">
            Clicks {{ number_format($currentKPIs['clicks']) }}
            <span class="mad-chg {{ $changes['clicks'] >= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['clicks'] >= 0 ? '▲' : '▼' }} {{ abs($changes['clicks']) }}%</span>
        </span>
        <span class="mad-kpi" style="background:#0891b2;" title="CTR vs previous period">
            CTR {{ number_format($currentKPIs['ctr'], 2) }}%
            <span class="mad-chg {{ $changes['ctr'] >= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['ctr'] >= 0 ? '▲' : '▼' }} {{ abs($changes['ctr']) }}%</span>
        </span>
        <span class="mad-kpi" style="background:#ea580c;" title="CPC vs previous period. Lower is better.">
            CPC ${{ number_format($currentKPIs['cpc'], 2) }}
            <span class="mad-chg {{ $changes['cpc'] <= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['cpc'] <= 0 ? '▼' : '▲' }} {{ abs($changes['cpc']) }}%</span>
        </span>
        <span class="mad-kpi" style="background:#8b5cf6;" title="CPM vs previous period. Lower is better.">
            CPM ${{ number_format($currentKPIs['cpm'], 2) }}
            <span class="mad-chg {{ $changes['cpm'] <= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['cpm'] <= 0 ? '▼' : '▲' }} {{ abs($changes['cpm']) }}%</span>
        </span>
        <span class="mad-kpi" style="background:#16a34a;" title="ROAS vs previous period">
            ROAS {{ number_format($currentKPIs['purchase_roas'], 2) }}
            <span class="mad-chg {{ $changes['purchase_roas'] >= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['purchase_roas'] >= 0 ? '▲' : '▼' }} {{ abs($changes['purchase_roas']) }}%</span>
        </span>
        <span class="mad-kpi" style="background:#db2777;" title="CPA vs previous period. Lower is better.">
            CPA ${{ number_format($currentKPIs['cpa'], 2) }}
            <span class="mad-chg {{ $changes['cpa'] <= 0 ? 'mad-good' : 'mad-bad' }}">{{ $changes['cpa'] <= 0 ? '▼' : '▲' }} {{ abs($changes['cpa']) }}%</span>
        </span>

        <a href="{{ route('meta.ads.manager.accounts') }}" class="btn btn-sm btn-primary">Accounts</a>
        <a href="{{ route('meta.ads.manager.campaigns') }}" class="btn btn-sm btn-primary">Campaigns</a>
        <a href="{{ route('meta.ads.manager.adsets') }}" class="btn btn-sm btn-primary">Ad Sets</a>
        <a href="{{ route('meta.ads.manager.ads') }}" class="btn btn-sm btn-primary">Ads</a>
        <a href="{{ route('meta.ads.manager.automation') }}" class="btn btn-sm btn-info">Rules</a>
        <a href="{{ route('meta.ads.manager.logs') }}" class="btn btn-sm btn-secondary">Logs</a>
    </form>
    </div>
@endsection

@section('script')
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/momentjs/latest/moment.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/daterangepicker/daterangepicker.min.js"></script>
@endsection

