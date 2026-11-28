<?php

namespace App\Services;

use App\Models\MacyDataView;
use App\Models\MacyProduct;
use App\Models\MacysPriceData;
use Illuminate\Database\Eloquent\Model;

/**
 * Macy's percentage-off promotion. Macy's runs on Mirakl like Best Buy, so everything (discount price with start/end dates in
 * one PRI01 price file, S PRC held as hand-set, offers that already carry a discount left alone) is BestBuyPromotionService;
 * this class only points it at Macy's tables, the Macy's API and its marketplace percentage.
 * Only ACTIVE offers (macys_price_data.activated) are promoted. PROMO_* keys live on macy_data_view.value.
 */
class MacysPromotionService extends BestBuyPromotionService
{
    public function __construct(protected MacysApiService $macys)
    {
    }

    protected function api(): object
    {
        return $this->macys;
    }

    protected function viewModel(): string
    {
        return MacyDataView::class;
    }

    protected function priceModel(): string
    {
        return MacysPriceData::class;
    }

    protected function productModel(): string
    {
        return MacyProduct::class;
    }

    protected function priceTable(): string
    {
        return 'macys_price_data';
    }

    protected function productTable(): string
    {
        return 'macy_products';
    }

    protected function marketplaceName(): string
    {
        return 'Macys';
    }

    protected function channelKey(): string
    {
        return 'macys';
    }

    protected function label(): string
    {
        return "Macy's";
    }

    protected function isListed(Model $row): bool
    {
        return filter_var($row->activated ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
