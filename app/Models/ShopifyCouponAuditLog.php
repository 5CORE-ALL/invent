<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopifyCouponAuditLog extends Model
{
    protected $table = 'shopify_coupon_audit_logs';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['ok' => 'boolean', 'dry_run' => 'boolean', 'details' => 'array', 'created_at' => 'datetime'];
}
