<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One sale line of the Depop sales/fees export uploaded on /depop-ads. */
class DepopAdsSheetRow extends Model
{
    protected $table = 'depop_ads_sheet_rows';

    protected $guarded = ['id'];
}
