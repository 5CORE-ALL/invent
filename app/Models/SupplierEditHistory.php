<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One saved edit of a supplier on the Suppliers page: who changed what, and when. */
class SupplierEditHistory extends Model
{
    protected $table = 'supplier_edit_histories';

    protected $fillable = ['supplier_id', 'user_id', 'user_name', 'action', 'changes'];

    protected $casts = [
        'changes' => 'array',
    ];
}
