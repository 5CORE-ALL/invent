<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacebookCampaignSheetTag extends Model
{
    protected $table = 'facebook_campaign_sheet_tags';

    protected $fillable = ['campaign_id', 'tag_id'];
}
