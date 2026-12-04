<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VintedSalesData extends Model
{
    protected $table = 'vinted_sales_data';

    protected $fillable = [
        'sale_date',
        'buyer',
        'description',
        'size',
        'quantity',
        'item_price',
        'total',
        'usps_cost',
        'vinted_fee',
        'sku_code',
        'sku_source',
        'pmt_recd_conf',
        'delivery_conf',
        'source',
        'shopify_order_id',
        'shopify_line_item_id',
        'shopify_order_number',
    ];

    protected $casts = [
        'sale_date' => 'date',
        'quantity' => 'integer',
        'item_price' => 'decimal:2',
        'total' => 'decimal:2',
        'usps_cost' => 'decimal:2',
        'vinted_fee' => 'decimal:2',
    ];
}
