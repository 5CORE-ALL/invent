<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Temu's parentOrderTime is when the buyer started the order (added to cart / checkout). The order is only paid
 * and eligible to ship once Temu moves it from PENDING to UN_SHIPPING (awaiting shipment), sometimes over an hour
 * later. That moment is saved once in awaiting_at and is what the Order Fulfillment pages show as the order time.
 */
final class TemuOrderAwaitingTime
{
    private const STATUS_UN_SHIPPING = 2;

    /** @var array<string, bool> */
    private static array $hasColumn = [];

    /**
     * Moment this sync sees the order awaiting shipment: Temu's updateTime when it is a sensible time
     * (not before the order was placed, not in the future), otherwise now.
     *
     * @param  array<string, mixed>  $parentMap
     */
    public static function candidate(mixed $parentStatus, array $parentMap): ?Carbon
    {
        if ((int) $parentStatus !== self::STATUS_UN_SHIPPING) {
            return null;
        }

        $placed = self::ts($parentMap['parentOrderTime'] ?? null);
        $updated = self::ts($parentMap['updateTime'] ?? null);
        $now = Carbon::now('America/Los_Angeles');

        if ($updated !== null && $updated->lte($now->copy()->addMinutes(2)) && ($placed === null || $updated->gte($placed))) {
            return $updated;
        }

        return $now;
    }

    /**
     * Save one Temu order line. awaiting_at is written once and never overwritten.
     *
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $record
     */
    public static function upsert(string $modelClass, string $orderSn, array $record, ?Carbon $awaiting): Model
    {
        /** @var Model $model */
        $model = $modelClass::query()->firstOrNew(['order_sn' => $orderSn]);
        $model->fill($record);
        if ($awaiting !== null && empty($model->awaiting_at) && self::hasColumn($model->getTable())) {
            $model->awaiting_at = $awaiting;
        }
        $model->save();

        return $model;
    }

    private static function hasColumn(string $table): bool
    {
        if (! isset(self::$hasColumn[$table])) {
            try {
                self::$hasColumn[$table] = Schema::hasColumn($table, 'awaiting_at');
            } catch (\Throwable) {
                self::$hasColumn[$table] = false;
            }
        }

        return self::$hasColumn[$table];
    }

    private static function ts(mixed $ts): ?Carbon
    {
        if (empty($ts) || ! is_numeric($ts)) {
            return null;
        }
        $ts = (int) $ts;
        if ($ts <= 0) {
            return null;
        }
        if ($ts > 9999999999) {
            $ts = (int) ($ts / 1000);
        }
        try {
            return Carbon::createFromTimestamp($ts, 'America/Los_Angeles');
        } catch (\Throwable) {
            return null;
        }
    }
}
