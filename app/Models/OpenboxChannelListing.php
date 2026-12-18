<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which marketplaces an Open Box row is listed on (checkbox columns on the Open Box godown page). */
class OpenboxChannelListing extends Model
{
    public const CHANNELS = ['ebay', 'reverb', 'vinted', 'depop'];

    protected $table = 'openbox_channel_listings';

    protected $fillable = ['sku', 'ebay', 'reverb', 'vinted', 'depop', 'updated_by'];

    protected $casts = [
        'ebay' => 'boolean',
        'reverb' => 'boolean',
        'vinted' => 'boolean',
        'depop' => 'boolean',
    ];
}
