<?php

namespace App\Support\Badges;

use App\Contracts\PageBadgeCalculator;
use App\Http\Controllers\ProductMaster\ForecastAnalysisController;

class PotentialSaleLossBadgeCalculator implements PageBadgeCalculator
{
    public const PAGE_NAME = 'potential-sale-loss';

    public static function pageName(): string
    {
        return self::PAGE_NAME;
    }

    public static function syncBeforeCalculate(): void
    {
        // No pre-sync needed — the forecast rows are built on demand.
    }

    /**
     * @return array<string, float>
     */
    public static function calculate(): array
    {
        return app(ForecastAnalysisController::class)->getPotentialSaleLossBadgeTotals();
    }
}
