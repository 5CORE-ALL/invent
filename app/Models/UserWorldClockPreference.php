<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which office clocks a user has chosen to show in the top bar.
 */
class UserWorldClockPreference extends Model
{
    public const TABLE = 'user_world_clock_preferences';

    /** Clock keys, in the order the top bar shows them. */
    public const CLOCKS = ['wc-ca', 'wc-in', 'wc-oh', 'wc-cn'];

    /** Order Fulfillment pages run on Ohio time, so they keep their own selection. */
    public const SCOPE_DEFAULT = 'default';

    public const SCOPE_FULFILLMENT = 'fulfillment';

    private const COLUMNS = [
        self::SCOPE_DEFAULT => 'clocks',
        self::SCOPE_FULFILLMENT => 'fulfillment_clocks',
    ];

    protected $table = self::TABLE;

    protected $fillable = ['user_id', 'clocks', 'fulfillment_clocks'];

    protected $casts = [
        'clocks' => 'array',
        'fulfillment_clocks' => 'array',
    ];

    /** The single definition of the table: the migration calls this too, so a missing table heals itself. */
    public static function ensureTable(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->json('clocks')->nullable();
            $table->json('fulfillment_clocks')->nullable();
            $table->timestamps();
        });
    }

    public static function scopes(): array
    {
        return array_keys(self::COLUMNS);
    }

    /**
     * @return list<string> Empty when the user has not saved a selection.
     */
    public static function clocksFor(int $userId, string $scope = self::SCOPE_DEFAULT): array
    {
        try {
            $pref = self::query()->where('user_id', $userId)->first();
        } catch (\Throwable $e) {
            // The top bar is on every page; a missing table must not break it.
            return [];
        }

        return $pref ? self::normalize($pref->{self::COLUMNS[$scope]} ?? []) : [];
    }

    /**
     * @return list<string>
     */
    public static function saveFor(int $userId, array $clocks, string $scope = self::SCOPE_DEFAULT): array
    {
        self::ensureTable();
        $clocks = self::normalize($clocks);

        self::query()->updateOrCreate(['user_id' => $userId], [self::COLUMNS[$scope] => $clocks]);

        return $clocks;
    }

    /**
     * @return list<string>
     */
    private static function normalize(mixed $clocks): array
    {
        return is_array($clocks) ? array_values(array_intersect(self::CLOCKS, $clocks)) : [];
    }
}
