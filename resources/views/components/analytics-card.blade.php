@props(['title', 'wide' => false])

@pushOnce('analytics-card-styles')
    <style>
        /* Each marketplace supplies only the metric groups it supports. */
        #analytics-cards {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            width: 100%;
            min-width: 0;
            flex: 0 0 100%;
            order: -1;
        }
        #analytics-cards .analytics-card {
            flex: 1 1 calc(25% - 6px);
            min-width: 0;
            display: grid;
            grid-template-rows: auto 1fr;
            grid-template-columns: minmax(0, 1fr);
            gap: 4px;
            padding: 7px;
            border: 1px solid #facc15;
            border-radius: 10px;
            background: #fef9c3;
            box-shadow: 0 1px 2px rgb(15 23 42 / 6%);
        }
        #analytics-cards .analytics-card__title {
            color: #854d0e;
            font-size: 10px;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: .04em;
            text-transform: uppercase;
        }
        #analytics-cards .analytics-card__badges {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            grid-auto-rows: 1fr;
            gap: 4px;
        }
        #analytics-cards .analytics-card__badges > :is(.badge, .summary-chart-badge, .summary-badge-only):not(.d-none) {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 3px;
            min-width: 0;
            min-height: 24px;
            padding: 3px 4px !important;
            border-radius: 5px;
            font-size: 11px !important;
            font-weight: 700;
            line-height: 1.15;
            text-align: center;
            white-space: normal;
            overflow-wrap: anywhere;
        }
        #analytics-cards .analytics-card__badges > .badge.d-none { display: none !important; }
        /* Fill an odd final row without counting helper badges, scripts or chart modals. */
        :not(.amz-sum-grid) > #analytics-cards .analytics-card:not(.analytics-card--wide) .analytics-card__badges
            > :nth-child(odd of .badge:not(.d-none)):nth-last-child(1 of .badge:not(.d-none)) {
            grid-column: 1 / -1;
        }
        #analytics-cards .analytics-card--wide { flex: 2 1 calc(50% - 6px); }
        #analytics-cards .analytics-card--wide .analytics-card__badges {
            grid-template-columns: repeat(var(--wide-columns, 4), minmax(0, 1fr));
        }
        @media (max-width: 1199.98px) {
            #analytics-cards .analytics-card { flex-basis: calc(50% - 6px); }
            #analytics-cards .analytics-card--wide { flex-basis: 100%; }
        }
        @media (max-width: 679.98px) {
            #analytics-cards .analytics-card { flex-basis: 100%; }
            #analytics-cards .analytics-card--wide .analytics-card__badges {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
@endPushOnce

<section {{ $attributes->class(['analytics-card', 'analytics-card--wide' => $wide]) }} aria-label="{{ $title }}">
    <div class="analytics-card__title">{{ $title }}</div>
    <div class="analytics-card__badges">{{ $slot }}</div>
</section>
