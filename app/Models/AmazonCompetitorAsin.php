<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AmazonCompetitorAsin extends Model
{
    use HasFactory;

    protected $table = 'amazon_competitor_asins';

    protected $fillable = [
        'marketplace',
        'search_query',
        'asin',
        'title',
        'seller_name',
        'price',
        'rating',
        'reviews',
        'sales_rank',
        'sales_rank_category',
        'sales_rank_text',
        'position',
        'image',
        'extracted_old_price',
        'delivery',
        'stock',
        'stock_quantity',
    ];

    protected $casts = [
        'delivery' => 'array',
        'stock_quantity' => 'integer',
        'sales_rank' => 'integer',
    ];
}
