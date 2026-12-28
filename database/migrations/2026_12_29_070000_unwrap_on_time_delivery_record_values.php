<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Removes the ="…" wrapper from rows uploaded before the import did so, and re-keys them to match. */
    public function up(): void
    {
        if (! Schema::hasTable('on_time_delivery_records')) {
            return;
        }

        $unwrap = fn (?string $value) => $value === null ? null : preg_replace('/^="(.*)"$/s', '$1', $value);

        DB::table('on_time_delivery_records')
            ->where(fn ($query) => $query->where('order_id', 'like', '="%')
                ->orWhere('sku', 'like', '="%')
                ->orWhere('tracking_id', 'like', '="%'))
            ->chunkById(500, function ($rows) use ($unwrap) {
                foreach ($rows as $row) {
                    $clean = [
                        'order_id' => $unwrap($row->order_id),
                        'sku' => $unwrap($row->sku),
                        'tracking_id' => $unwrap($row->tracking_id),
                    ];
                    $clean['row_key'] = sha1(mb_strtolower($clean['order_id'].'|'.$clean['sku'].'|'.$clean['tracking_id']));
                    $record = DB::table('on_time_delivery_records')->where('id', $row->id);

                    // The same line already stored without the wrapper: keep that one.
                    if (DB::table('on_time_delivery_records')->where('row_key', $clean['row_key'])->where('id', '!=', $row->id)->exists()) {
                        $record->delete();
                    } else {
                        $record->update($clean);
                    }
                }
            });
    }

    public function down(): void
    {
        // The wrapper is not worth restoring.
    }
};
