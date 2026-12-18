<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** Audit trail for rows on the Open Box godown page (shown via the dot in the USER column). */
class OpenboxInventoryLog extends Model
{
    protected $table = 'openbox_inventory_logs';

    protected $fillable = [
        'sku', 'source', 'row_id', 'action',
        'old_qty', 'new_qty', 'old_reason', 'new_reason', 'user_name',
    ];

    /** Never lets a logging problem break the actual inventory change. */
    public static function record(
        string $sku,
        string $action,
        ?int $oldQty,
        ?int $newQty,
        ?string $oldReason = null,
        ?string $newReason = null,
        ?string $source = null,
        ?int $rowId = null,
        ?string $userName = null
    ): void {
        try {
            if (! Schema::hasTable('openbox_inventory_logs')) {
                return;
            }

            static::create([
                'sku' => strtoupper(trim($sku)),
                'source' => $source,
                'row_id' => $rowId,
                'action' => $action,
                'old_qty' => $oldQty,
                'new_qty' => $newQty,
                'old_reason' => $oldReason !== null ? mb_substr($oldReason, 0, 1000) : null,
                'new_reason' => $newReason !== null ? mb_substr($newReason, 0, 1000) : null,
                'user_name' => $userName ?? (Auth::user()->name ?? 'N/A'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('OpenboxInventoryLog failed', ['error' => $e->getMessage()]);
        }
    }
}
