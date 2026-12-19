<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopifyCouponItem extends Model
{
    protected $table = 'shopify_coupon_items';

    protected $guarded = [];

    protected $casts = ['verified_at' => 'datetime'];
}
