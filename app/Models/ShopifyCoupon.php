<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A REAL Shopify discount code (customer types the code at checkout). Not a price reduction. */
class ShopifyCoupon extends Model
{
    protected $table = 'shopify_coupons';

    protected $guarded = [];

    protected $casts = [
        'percentage' => 'float',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'usage_checked_at' => 'datetime',
        'auto_deactivated_at' => 'datetime',
        'auto_deactivated_ends_at' => 'datetime',
        'applies_once_per_customer' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ShopifyCouponItem::class, 'shopify_coupon_id');
    }
}
