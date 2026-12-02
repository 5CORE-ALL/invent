@php
    $badgePrefix = $badgePrefix ?? 'eca';
    $badgesUrl = $badgesUrl ?? '';
    $storeSalesTitle = $storeSalesTitle ?? 'eBay L30 store sales';
@endphp

@unless(! empty($inline))
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
@endunless
        <div class="{{ ! empty($inline) ? 'eca-badge-inline' : 'd-flex flex-wrap align-items-center gap-2 overflow-x-auto py-1' }}">
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--spend">SPEND: <span id="{{ $badgePrefix }}-badge-spend">$0</span></span>
            @if (! empty($showYSpendBadges))
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--yspend" id="{{ $badgePrefix }}-badge-yspend-wrap"
                  title="Sum of yesterday's ad spend: keyword CPC fees plus promoted listing fees. Each campaign and listing is counted once.">Y SPEND: <span id="{{ $badgePrefix }}-badge-yspend">$0</span></span>
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--yads" id="{{ $badgePrefix }}-badge-yads-wrap"
                  title="Y Ads% = Y Spend ÷ Y Sales. Y Sales is yesterday's eBay store sales, the same number as the Y Sales badge on /ebay/daily-sales.">Y ADS%: <span id="{{ $badgePrefix }}-badge-yads">0%</span></span>
            @endif
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--clicks">CLICKS: <span id="{{ $badgePrefix }}-badge-clicks">0</span></span>
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--sold">SOLD: <span id="{{ $badgePrefix }}-badge-sold">0</span></span>
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--sales">ADS SALES: <span id="{{ $badgePrefix }}-badge-sales">$0</span></span>
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--cvr">CVR: <span id="{{ $badgePrefix }}-badge-cvr">0%</span></span>
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--acos">ACOS: <span id="{{ $badgePrefix }}-badge-acos">0%</span></span>
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--tcos">TCOS: <span id="{{ $badgePrefix }}-badge-tcos">0%</span></span>
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--ssales" title="{{ $storeSalesTitle }}">S SALES: <span id="{{ $badgePrefix }}-badge-ssales">$0</span></span>
            @if (! empty($showCbidNullBadge))
            <span class="ebay-ca-stat-badge ebay-ca-stat-badge--cbidnull ebay-ca-stat-badge-link" id="{{ $badgePrefix }}-badge-cbidnull-wrap"
                  role="button" tabindex="0" aria-pressed="false"
                  title="Missing ads: not in any campaign, inventory &gt; 0, SKU matched, and price is set. Click to show only those rows.">
                MISSING: <span id="{{ $badgePrefix }}-badge-cbidnull">0</span>
            </span>
            @endif
        </div>
@unless(! empty($inline))
    </div>
</div>
@endunless

<style>
    .eca-badge-inline { display: contents; }
    .ebay-ca-stat-badge {
        display: inline-flex;
        align-items: center;
        flex: 0 0 auto;
        color: #fff;
        font-size: 12px;
        font-weight: 700;
        padding: .25rem .4rem;
        border-radius: 6px;
        white-space: nowrap;
        line-height: 1.2;
    }
    .ebay-ca-stat-badge--spend  { background: #ef4444; }
    .ebay-ca-stat-badge--yspend { background: #be123c; }
    .ebay-ca-stat-badge--yads   { background: #9d174d; }
    .ebay-ca-stat-badge--clicks { background: #4c7ed8; }
    .ebay-ca-stat-badge--sold   { background: #f59e0b; }
    .ebay-ca-stat-badge--sales  { background: #16a34a; }
    .ebay-ca-stat-badge--cvr    { background: #db2777; }
    .ebay-ca-stat-badge--acos   { background: #ea580c; }
    .ebay-ca-stat-badge--tcos   { background: #7c3aed; }
    .ebay-ca-stat-badge--ssales { background: #0d9488; }
    .ebay-ca-stat-badge--cbidnull { background: #dc2626; }
    .ebay-ca-stat-badge-link { cursor: pointer; user-select: none; }
    .ebay-ca-stat-badge-link:hover { filter: brightness(1.08); }
    .ebay-ca-stat-badge-link.is-on { outline: 2px solid #111827; outline-offset: 2px; }
</style>

<script>
    window.loadEbayCampaignAdsStatBadges = window.loadEbayCampaignAdsStatBadges || function (url, prefix) {
        if (!url || !prefix) return;

        $.get(url)
            .done(function (m) {
                if (!m) return;
                const spend = Number(m.spend || 0);
                const clicks = Number(m.clicks || 0);
                const sold = Number(m.sold || 0);
                const sales = Number(m.sales || 0);
                const cvr = Number(m.cvr || 0);
                const acos = Number(m.acos || 0);
                const tcos = Number(m.tcos || 0);
                const netSales = Number(m.net_sales || 0);

                $('#' + prefix + '-badge-spend').text('$' + Math.round(spend).toLocaleString());
                $('#' + prefix + '-badge-clicks').text(Math.round(clicks).toLocaleString());
                $('#' + prefix + '-badge-sold').text(Math.round(sold).toLocaleString());
                $('#' + prefix + '-badge-sales').text('$' + Math.round(sales).toLocaleString());
                $('#' + prefix + '-badge-cvr').text(cvr.toFixed(1) + '%');
                $('#' + prefix + '-badge-acos').text(Math.round(acos) + '%');
                $('#' + prefix + '-badge-tcos').text(Math.round(tcos) + '%');
                $('#' + prefix + '-badge-ssales').text('$' + netSales.toLocaleString('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                }));
                const ySpendEl = $('#' + prefix + '-badge-yspend');
                if (ySpendEl.length && m.y_spend != null) {
                    ySpendEl.text('$' + Math.round(Number(m.y_spend)).toLocaleString());
                }
                const yAdsEl = $('#' + prefix + '-badge-yads');
                if (yAdsEl.length && m.y_ads_percent != null) {
                    yAdsEl.text((Math.round(Number(m.y_ads_percent) * 10) / 10).toFixed(1) + '%');
                    const ySales = Number(m.y_sales || 0);
                    $('#' + prefix + '-badge-yads-wrap').attr('title',
                        'Y Ads% = Y Spend $' + Math.round(Number(m.y_spend || 0)).toLocaleString()
                        + ' ÷ Y Sales $' + ySales.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                        + '. Y Sales is yesterday\'s eBay store sales, the same number as the Y Sales badge on /ebay/daily-sales.');
                }
                const cbidEl = $('#' + prefix + '-badge-cbidnull');
                if (cbidEl.length) {
                    cbidEl.text(Math.round(Number(m.missing_ads || m.cbid_null || 0)).toLocaleString());
                }
            })
            .fail(function () {
                $('#' + prefix + '-badge-spend').text('—');
            });
    };
</script>
