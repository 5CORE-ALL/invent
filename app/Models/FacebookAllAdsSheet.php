<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class FacebookAllAdsSheet extends Model
{
    protected $table = 'facebook_all_ads_sheet';

    protected $fillable = [
        'import_batch_id',
        'source_filename',
        'row_index',
        'row_data',
        'ad_type',
        'ch',
        'b2b_b2c',
        'creator',
        'uploaded_by',
    ];

    /** Built-in Ad Type dropdown values. Extras live in facebook_ad_types. */
    public const AD_TYPES = [
        'GROUP VIDEO',
        'GROUP CAROUSAL',
        'PARENT VIDEO',
        'PARENT CAROUSAL',
        'MUSIC STORE',
        'MUSIC SCHOOL',
        'WHOLESALE',
        'DROPSHIP',
    ];

    /**
     * Built-in types plus any types created from the sheet.
     * Names are stored uppercase (WHOLESALE, DROPSHIP, …).
     */
    public static function allAdTypes(): array
    {
        $custom = [];
        if (Schema::hasTable('facebook_ad_types')) {
            $custom = FacebookAdType::query()->orderBy('name')->pluck('name')->all();
        }

        $seen = [];
        $out  = [];
        foreach (array_merge(self::AD_TYPES, $custom) as $name) {
            $key = mb_strtoupper((string) $name);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $key;
        }

        return $out;
    }

    /**
     * Saved tag, otherwise a B2B / B2C sheet column, otherwise one B2B or
     * B2C token in the campaign name.
     *
     * @param  array<string, mixed>  $rowData
     */
    public static function resolveB2bB2c(?string $stored, array $rowData): ?string
    {
        try {
            $options = FacebookB2bB2cOption::options();
        } catch (\Throwable) {
            $options = FacebookB2bB2cOption::BUILTIN;
        }

        $storedKey = self::normalizeAdTypeName((string) $stored);
        if ($storedKey !== '' && in_array($storedKey, $options, true)) {
            return $storedKey;
        }

        foreach ($rowData as $key => $value) {
            if (! self::isB2bB2cHeader((string) $key)) {
                continue;
            }
            $fromColumn = self::normalizeAdTypeName((string) $value);
            if ($fromColumn !== '' && in_array($fromColumn, $options, true)) {
                return $fromColumn;
            }
        }

        $name = $rowData['Campaign name'] ?? $rowData['Campaign Name'] ?? null;

        return self::b2bTokenInText(is_string($name) ? $name : null, $options);
    }

    public static function b2bSlug(string $name): string
    {
        $slug = strtolower((string) preg_replace('/[^a-z0-9]+/i', '-', trim($name)));

        return trim($slug, '-');
    }

    public static function isB2bB2cHeader(string $key): bool
    {
        $n = strtoupper((string) preg_replace('/[^A-Z0-9]/', '', $key));

        return $n !== '' && str_contains($n, 'B2B') && str_contains($n, 'B2C');
    }

    /**
     * @param  list<string>  $options
     */
    public static function b2bTokenInText(?string $text, array $options): ?string
    {
        $text = self::normalizeAdTypeName((string) $text);
        if ($text === '') {
            return null;
        }

        $hits = [];
        foreach ($options as $opt) {
            $quoted = preg_quote($opt, '/');
            if (preg_match('/(?<![A-Z0-9])'.$quoted.'(?![A-Z0-9])/', $text)) {
                $hits[] = $opt;
            }
        }

        return count($hits) === 1 ? $hits[0] : null;
    }

    /** Uppercase, collapse whitespace. Empty string when the input is blank. */
    public static function normalizeAdTypeName(string $raw): string
    {
        $name = preg_replace('/\s+/u', ' ', trim($raw)) ?? '';

        return mb_strtoupper($name);
    }

    /** Allowed CH (channel) dropdown values shown on the page. */
    public const CH_OPTIONS = [
        'FB',
        'Insta',
        'FB Shop', // shown as "FB Shop In Channel" in the dropdown (ch column is varchar(16))
    ];

    /** Creator dropdown values (who made the ad). */
    public const CREATOR_OPTIONS = ['Mariya', 'Rahul'];

    /**
     * Creator dropdown options with each person's profile photo (from the
     * user table, matched by first name). `avatar` is null when no photo.
     *
     * @return list<array{name: string, avatar: ?string}>
     */
    public static function creatorOptions(): array
    {
        $users = collect();
        try {
            $users = \App\Models\User::query()
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderBy('id')
                ->get(['id', 'name', 'avatar']);
        } catch (\Throwable) {
            // user table unavailable — fall back to names only
        }

        $out = [];
        foreach (self::CREATOR_OPTIONS as $label) {
            $match = $users->first(fn ($u) => strcasecmp(trim($u->name), $label) === 0)
                ?: $users->first(fn ($u) => stripos(trim($u->name), $label) === 0);
            $out[] = [
                'name'   => $label,
                'avatar' => $match && $match->avatar ? asset('storage/' . $match->avatar) : null,
            ];
        }

        return $out;
    }

    protected $casts = [
        'row_data' => 'array',
    ];
}
