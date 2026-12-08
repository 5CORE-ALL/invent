<?php

namespace App\Services\MarketplaceManager;

use App\Services\AmazonSpApiService;
use Illuminate\Support\Facades\Cache;

/**
 * Fields Amazon requires for a product type, beyond the ones the publisher already sends.
 *
 * The Listing Manager shows them on the Product Identifiers tab so they are filled in before Publish, and the values
 * (kept in listing_details.amazon_extra_attributes) are sent along with the listing.
 *
 * Only plain fields are handled here: a single value (text, number, yes/no, or a choice), optionally a list of them.
 * Fields with a nested value (dimensions, weight with a unit, offers, images) are reported as "unsupported".
 */
class AmazonRequiredAttributes
{
    /** Fields the publisher already builds from the draft: never asked for again. */
    private const HANDLED = [
        'item_name', 'brand', 'manufacturer', 'part_number', 'product_description', 'condition_type', 'color',
        'country_of_origin', 'dangerous_goods_regulations', 'supplier_declared_dg_hz_regulation', 'bullet_point',
        'fulfillment_availability', 'purchasable_offer', 'list_price', 'merchant_shipping_group',
        'merchant_suggested_asin', 'externally_assigned_product_identifier',
        'supplier_declared_has_product_identifier_exemption', 'item_package_dimensions', 'item_package_weight',
        'item_dimensions', 'item_weight', 'main_product_image_locator', 'batteries_required',
        'item_length_width_height', 'item_display_dimensions', 'item_display_weight', 'website_shipping_weight',
    ];

    private const VALUE_KEYS = ['value', 'marketplace_id', 'language_tag'];

    private const CACHE_HOURS = 12;

    public function __construct(private AmazonSpApiService $api)
    {
    }

    public static function isHandled(string $key): bool
    {
        return in_array($key, self::HANDLED, true) || preg_match('/^other_product_image_locator_/', $key) === 1;
    }

    /**
     * The plain fields of a product type (all of them, the required ones flagged) and the required ones that cannot
     * be entered here.
     *
     * @return array{ok: bool, message: string, fields: list<array<string, mixed>>, unsupported: list<string>}
     */
    public function definition(string $productType): array
    {
        $type = strtoupper(trim($productType));
        if (preg_match('/^[A-Z][A-Z0-9_]{1,119}$/', $type) !== 1) {
            return ['ok' => false, 'message' => 'Pick an Amazon product type first.', 'fields' => [], 'unsupported' => []];
        }
        $cacheKey = 'lm:amz-required-attrs:v1:'.$type;
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['fields'])) {
            return $cached;
        }

        $result = $this->api->productTypeSchema($type);
        if (! ($result['success'] ?? false)) {
            return ['ok' => false, 'message' => (string) ($result['message'] ?? 'Could not load the fields.'), 'fields' => [], 'unsupported' => []];
        }
        $parsed = self::parseSchema((array) ($result['schema'] ?? []));
        $parsed['ok'] = true;
        $parsed['message'] = '';
        Cache::put($cacheKey, $parsed, now()->addHours(self::CACHE_HOURS));

        return $parsed;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array{fields: list<array<string, mixed>>, unsupported: list<string>}
     */
    public static function parseSchema(array $schema): array
    {
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $required = array_flip(array_map('strval', (array) ($schema['required'] ?? [])));
        $fields = [];
        $unsupported = [];

        foreach ($properties as $key => $def) {
            $key = (string) $key;
            if (! is_array($def) || self::isHandled($key)) {
                continue;
            }
            $isRequired = isset($required[$key]);
            $title = trim((string) ($def['title'] ?? '')) ?: ucwords(str_replace('_', ' ', $key));
            $field = self::plainField($key, $title, $def, $isRequired);
            if ($field === null) {
                if ($isRequired) {
                    $unsupported[] = $title;
                }

                continue;
            }
            $fields[] = $field;
        }

        return ['fields' => $fields, 'unsupported' => $unsupported];
    }

    /**
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>|null
     */
    private static function plainField(string $key, string $title, array $def, bool $required): ?array
    {
        $items = is_array($def['items'] ?? null) ? $def['items'] : [];
        $itemProps = is_array($items['properties'] ?? null) ? $items['properties'] : [];
        $value = is_array($itemProps['value'] ?? null) ? $itemProps['value'] : null;
        if ($value === null || array_diff(array_keys($itemProps), self::VALUE_KEYS) !== []) {
            return null;
        }
        $type = (string) ($value['type'] ?? 'string');
        if (! in_array($type, ['string', 'integer', 'number', 'boolean'], true)) {
            return null;
        }
        $enum = is_array($value['enum'] ?? null) ? array_values(array_map('strval', $value['enum'])) : [];
        $names = is_array($value['enumNames'] ?? null) ? array_values(array_map('strval', $value['enumNames'])) : [];
        $maxItems = isset($def['maxItems']) ? (int) $def['maxItems'] : 1;
        $description = trim((string) ($def['description'] ?? ''));

        return [
            'key' => $key,
            'title' => $title,
            'description' => mb_substr($description, 0, 300),
            'type' => $type,
            'enum' => count($enum) > 300 ? [] : $enum,
            'enum_names' => count($names) === count($enum) && count($enum) <= 300 ? $names : [],
            'multi' => $maxItems > 1,
            'max_items' => $maxItems > 1 ? $maxItems : 1,
            'lang' => array_key_exists('language_tag', $itemProps),
            'max_length' => isset($value['maxLength']) ? (int) $value['maxLength'] : 0,
            'required' => $required,
        ];
    }

    /**
     * The titles Amazon listed as missing in a publish error: 'Model Number' is required but missing.
     *
     * @return list<string>
     */
    public static function missingTitlesFromError(string $error): array
    {
        if ($error === '' || ! preg_match_all("/['\"]([^'\"]{2,120})['\"]\\s+is required/i", $error, $m)) {
            return [];
        }

        return array_values(array_unique(array_map('trim', $m[1])));
    }

    public static function normalizeTitle(string $title): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $title) ?? '');
    }

    /**
     * The fields to ask for: required ones plus the ones a failed publish named.
     *
     * @param  array<string, mixed>  $definition
     * @return list<array<string, mixed>>
     */
    public static function fieldsToAsk(array $definition, string $lastError = ''): array
    {
        $named = array_flip(array_map([self::class, 'normalizeTitle'], self::missingTitlesFromError($lastError)));
        $out = [];
        foreach ((array) ($definition['fields'] ?? []) as $field) {
            if (! is_array($field)) {
                continue;
            }
            $byError = isset($named[self::normalizeTitle((string) ($field['title'] ?? ''))]);
            if (! ($field['required'] ?? false) && ! $byError) {
                continue;
            }
            $field['from_error'] = $byError;
            $out[] = $field;
        }
        usort($out, static fn ($a, $b) => ((int) ($b['required'] || $b['from_error'])) <=> ((int) ($a['required'] || $a['from_error'])));

        return $out;
    }

    /**
     * Add the values the user entered to the listing attributes. Fields the publisher already set are left alone.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function merge(array $attributes, array $details, string $marketplaceId): array
    {
        $extras = $details['amazon_extra_attributes'] ?? null;
        if (! is_array($extras) || $extras === []) {
            return $attributes;
        }
        $productType = trim((string) ($details['product_type'] ?? $details['category'] ?? $details['primary_category_id'] ?? ''));
        $meta = [];
        try {
            if ($productType !== '') {
                foreach (app(self::class)->definition($productType)['fields'] ?? [] as $field) {
                    $meta[(string) ($field['key'] ?? '')] = $field;
                }
            }
        } catch (\Throwable $e) {
            $meta = [];
        }

        foreach ($extras as $key => $raw) {
            $key = (string) $key;
            if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1 || self::isHandled($key) || isset($attributes[$key])) {
                continue;
            }
            $field = $meta[$key] ?? null;
            $values = self::cleanValues($raw);
            if ($values === []) {
                continue;
            }
            $type = (string) ($field['type'] ?? 'string');
            $multi = (bool) ($field['multi'] ?? false);
            $max = max(1, (int) ($field['max_items'] ?? 1));
            $entries = [];
            foreach ($values as $value) {
                $cast = self::castValue($value, $type);
                if ($cast === null) {
                    continue;
                }
                $entry = ['value' => $cast, 'marketplace_id' => $marketplaceId];
                if ($field !== null && ($field['lang'] ?? false)) {
                    $entry['language_tag'] = 'en_US';
                }
                $entries[] = $entry;
                if (! $multi || count($entries) >= $max) {
                    break;
                }
            }
            if ($entries !== []) {
                $attributes[$key] = $entries;
            }
        }

        return $attributes;
    }

    /**
     * @return list<string>
     */
    private static function cleanValues(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        }
        if (! is_array($raw)) {
            $raw = [$raw];
        }
        $out = [];
        foreach ($raw as $value) {
            if (is_array($value)) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $value = trim((string) $value);
            if ($value !== '') {
                $out[] = $value;
            }
        }

        return $out;
    }

    private static function castValue(string $value, string $type): string|int|float|bool|null
    {
        return match ($type) {
            'integer' => is_numeric($value) ? (int) round((float) $value) : null,
            'number' => is_numeric($value) ? (float) $value : null,
            'boolean' => in_array(strtolower($value), ['1', 'true', 'yes', 'y'], true)
                ? true
                : (in_array(strtolower($value), ['0', 'false', 'no', 'n'], true) ? false : null),
            default => $value,
        };
    }
}
