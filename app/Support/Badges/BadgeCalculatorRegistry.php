<?php

namespace App\Support\Badges;

use App\Contracts\PageBadgeCalculator;

class BadgeCalculatorRegistry
{
    /**
     * Register every page badge calculator here. Add a new class when a page
     * needs its toolbar badges snapshotted into badges_data.
     *
     * @return list<class-string<PageBadgeCalculator>>
     */
    public static function all(): array
    {
        return [
            OnSeaTransitBadgeCalculator::class,
            ForecastAnalysisBadgeCalculator::class,
            PotentialSaleLossBadgeCalculator::class,
            AllMarketplaceMasterBadgeCalculator::class,
            VideoMasterBadgeCalculator::class,
            VideosMasterBadgeCalculator::class,
            RawImagesBadgeCalculator::class,
            RawImagesBatchCooBadgeCalculator::class,
            RawImagesHero2BadgeCalculator::class,
            VideoAdsMasterBadgeCalculator::class,
            CustomerCareBadgeCalculator::class,
            AccountHealthBadgeCalculator::class,
            InventoryVerifyBadgeCalculator::class,
            PurchaseContractBadgeCalculator::class,
            ComplianceMasterBadgeCalculator::class,
            LmpMissingBadgeCalculator::class,
        ];
    }

    /**
     * @return class-string<PageBadgeCalculator>|null
     */
    public static function find(string $pageName): ?string
    {
        foreach (self::all() as $calculatorClass) {
            if ($calculatorClass::pageName() === $pageName) {
                return $calculatorClass;
            }
        }

        return null;
    }
}
