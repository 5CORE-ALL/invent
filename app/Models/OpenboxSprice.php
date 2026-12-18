<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Edited SPRICE for a row on the Open Box godown page (keyed by UPPER(TRIM(row sku))). */
class OpenboxSprice extends Model
{
    protected $table = 'openbox_sprices';

    protected $fillable = ['sku', 'sprice', 'updated_by'];

    protected $casts = ['sprice' => 'float'];
}
