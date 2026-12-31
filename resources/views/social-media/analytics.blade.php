@extends('layouts.vertical', ['title' => 'Social Media Analytics'])

@section('css')
    <link rel="stylesheet" href="{{ asset('css/social-accounts.css') }}?v={{ @filemtime(public_path('css/social-accounts.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/social-analytics.css') }}?v={{ @filemtime(public_path('css/social-analytics.css')) }}">
@endsection

@section('content')
@php
    $accountCount = ($report['accounts'] ?? collect())->count();
    // key => [chart heading, what the big number is, icon]
    $tiles = [
        'reach' => ['Reach', 'Total in this period', 'ri-broadcast-line'],
        'engagement' => ['Engagement', 'Total in this period', 'ri-heart-3-line'],
        'followers' => ['Followers', 'Latest count', 'ri-user-heart-line'],
        'posts' => ['Posts published', 'Total in this period', 'ri-quill-pen-line'],
    ];
@endphp

<div class="sma sman">
    <div class="sma-hero">
        <div class="sma-hero-top">
            <h1 class="sma-title">Analytics
                <small>{{ $start->format('j M Y') }} – {{ $end->format('j M Y') }} · {{ number_format($accountCount) }} {{ \Illuminate\Support\Str::plural('account', $accountCount) }}</small>
            </h1>
        </div>
        <div class="sma-nav">@include('social-media._nav')</div>
    </div>

    <div class="sma-panel sman-filters">
        @include('social-media._filters')
    </div>

    @if ($accountCount === 0)
        <div class="sma-empty">
            <i class="ri-filter-off-line"></i>
            <h3>No accounts match these filters</h3>
            <a class="sma-btn" href="{{ route('social-media.analytics') }}">Reset filters</a>
        </div>
    @else
        <div class="sman-grid">
            @foreach ($tiles as $key => [$heading, $hint, $icon])
                @php
                    $card = $report['cards'][$key] ?? [];
                    $available = ($card['availability'] ?? '') === 'available' && ($card['value'] ?? null) !== null;
                    $change = ($card['previous_period']['availability'] ?? '') === 'available' ? (float) $card['previous_period']['value'] : null;
                @endphp
                <section class="sman-card">
                    <header>
                        <span class="sman-icon sman-icon--{{ $key }}"><i class="{{ $icon }}"></i></span>
                        <div>
                            <h2>{{ $heading }}</h2>
                            <p>{{ $hint }}</p>
                        </div>
                        <div class="sman-figure">
                            @if ($available)
                                <b>{{ number_format((float) $card['value']) }}</b>
                            @else
                                <b class="is-missing">Not available</b>
                            @endif
                            @if ($change !== null)
                                <span class="sman-change {{ $change > 0 ? 'is-up' : ($change < 0 ? 'is-down' : '') }}" title="Compared with the previous period">
                                    {{ $change > 0 ? '▲' : ($change < 0 ? '▼' : '') }} {{ number_format(abs($change), 1) }}%
                                </span>
                            @endif
                        </div>
                    </header>
                    <div class="sman-chart" id="sman-{{ $key }}"></div>
                </section>
            @endforeach

            <section class="sman-card sman-card--wide">
                <header>
                    <span class="sman-icon"><i class="ri-bar-chart-grouped-line"></i></span>
                    <div>
                        <h2>Platform performance</h2>
                        <p>Compare the networks on one measure</p>
                    </div>
                    <div class="sman-seg" id="smanMetric" role="group" aria-label="Platform measure">
                        @foreach (['reach' => 'Reach', 'engagement' => 'Engagement', 'followers' => 'Followers', 'posts' => 'Posts'] as $metric => $label)
                            <button type="button" data-metric="{{ $metric }}" class="{{ $loop->first ? 'is-on' : '' }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </header>
                <div class="sman-chart sman-chart--wide" id="sman-platforms"></div>
            </section>
        </div>

        <div class="sman-windows">
            @foreach (['previous_month' => 'Previous month', 'previous_year' => 'Previous year'] as $key => $label)
                @php $has = (bool) ($report['cards'][$key]['available'] ?? false); @endphp
                <div class="sman-window {{ $has ? 'is-ready' : '' }}">
                    <i class="{{ $has ? 'ri-checkbox-circle-fill' : 'ri-time-line' }}"></i>
                    <div>
                        <b>{{ $label }}</b>
                        <span>{{ $has ? 'Historical data exists for this window.' : 'Not enough history to compare yet.' }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@if ($accountCount > 0)
<script>
document.addEventListener('DOMContentLoaded', function () {
    var charts = @json($report['charts'] ?? []);
    var platforms = @json($report['platforms'] ?? []);
    var names = { facebook: 'Facebook', instagram: 'Instagram', linkedin: 'LinkedIn', youtube: 'YouTube', tiktok: 'TikTok', x: 'X', threads: 'Threads' };
    var colors = { reach: '#7c4dff', engagement: '#ff4fa3', followers: '#2ea8e6', posts: '#ff9f2e' };

    function empty(id, message) {
        var el = document.getElementById(id);
        el.innerHTML = '<div class="sman-nodata"><i class="ri-line-chart-line"></i></div>';
        el.firstChild.appendChild(document.createTextNode(message));
    }

    function day(value) {
        var date = new Date(value + 'T00:00:00');
        return isNaN(date) ? value : date.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
    }

    function draw(id, title, categories, values, color, type, format) {
        if (!window.Highcharts) return empty(id, 'The chart library did not load. Refresh the page.');
        Highcharts.chart(id, {
            chart: { type: type, backgroundColor: 'transparent', style: { fontFamily: 'inherit' } },
            title: { text: null },
            exporting: { chartOptions: { title: { text: title } } },
            credits: { enabled: false },
            legend: { enabled: false },
            xAxis: { categories: categories, lineColor: '#ece7ff', tickLength: 0, labels: { formatter: function () { return format(this.value); }, style: { color: '#6f688f' } } },
            yAxis: { title: { text: null }, gridLineColor: '#f0ecff', allowDecimals: false, labels: { style: { color: '#6f688f' } } },
            tooltip: { borderRadius: 12, borderColor: '#ece7ff', headerFormat: '' , pointFormat: '{point.category}<br><b>{point.y:,.0f}</b>' },
            plotOptions: {
                areaspline: {
                    lineWidth: 3,
                    marker: { enabled: values.length <= 31, radius: 3 },
                    fillColor: { linearGradient: { x1: 0, y1: 0, x2: 0, y2: 1 }, stops: [[0, Highcharts.color(color).setOpacity(0.28).get('rgba')], [1, Highcharts.color(color).setOpacity(0).get('rgba')]] }
                },
                column: { borderRadius: 8, borderWidth: 0, maxPointWidth: 56 }
            },
            series: [{ name: title, color: color, data: values }]
        });
    }

    [['reach', 'Reach'], ['engagement', 'Engagement'], ['followers', 'Followers'], ['posts', 'Posts published']].forEach(function (item) {
        var rows = (charts[item[0]] || []).slice().sort(function (a, b) { return a.date < b.date ? -1 : 1; });
        if (!rows.length) return empty('sman-' + item[0], 'No historical data for this period.');
        draw('sman-' + item[0], item[1],
            rows.map(function (p) { return p.date; }),
            rows.map(function (p) { return Number(p.value); }),
            colors[item[0]], item[0] === 'posts' ? 'column' : 'areaspline', day);
    });

    var picker = document.getElementById('smanMetric');
    function drawPlatforms(metric, label) {
        var rows = platforms.filter(function (row) { return row[metric] !== null && row[metric] !== undefined; });
        if (!rows.length) return empty('sman-platforms', 'No stored history for ' + label.toLowerCase() + '.');
        draw('sman-platforms', 'Platforms by ' + label.toLowerCase(),
            rows.map(function (row) { return names[row.platform] || row.platform; }),
            rows.map(function (row) { return Number(row[metric]); }),
            colors[metric], 'column', function (v) { return v; });
    }
    picker.addEventListener('click', function (e) {
        var button = e.target.closest('button');
        if (!button) return;
        picker.querySelectorAll('button').forEach(function (b) {
            b.classList.toggle('is-on', b === button);
            b.setAttribute('aria-pressed', b === button ? 'true' : 'false');
        });
        drawPlatforms(button.dataset.metric, button.textContent.trim());
    });
    drawPlatforms('reach', 'Reach');
});
</script>
@endif
@endsection
