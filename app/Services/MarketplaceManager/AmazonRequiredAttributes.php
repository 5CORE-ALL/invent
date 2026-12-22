<?php

namespace App\Services\MarketplaceManager;

use App\Services\AmazonSpApiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Fields Amazon requires for a product type, beyond the ones the publisher already sends.
 *
 * The Listing Manager asks for them before Publish (Product Identifiers tab, and a pop-up when something is still
 * blank). The values are kept in listing_details.amazon_extra_attributes, are read from / written to the Amz Data page
 * (amz1_item_specifics: the values held per SKU, columns named like the product type's fields), and are sent with the
 * listing.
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
        'item_depth_width_height',
    ];

    private const VALUE_KEYS = ['value', 'marketplace_id', 'language_tag'];

    /**
     * Fields whose value is not a single plain value, when Amazon's field list could not be read:
     * 'measure' = number + unit (250 watts), 'typed' = number + type (2 Count).
     */
    private const FALLBACK_SHAPES = [
        'unit_count' => 'typed',
        'speaker_maximum_output_power' => 'measure',
    ];

    private const UNIT_WORDS = [
        'w' => 'watts', 'watt' => 'watts', 'kw' => 'kilowatts', 'mw' => 'milliwatts',
        'v' => 'volts', 'a' => 'amps', 'hz' => 'hertz', 'khz' => 'kilohertz',
    ];

    private const CACHE_HOURS = 12;

    private const CACHE_PREFIX = 'lm:amz-required-attrs:v6:';

    public const AMZ_TABLE = 'amz1_item_specifics';

    public function __construct(private AmazonSpApiService $api)
    {
    }

    public static function isHandled(string $key): bool
    {
        return in_array($key, self::HANDLED, true) || preg_match('/^other_product_image_locator_/', $key) === 1;
    }

    /**
     * The plain fields of a product type (all of them, the required ones flagged) and the required ones that cannot
     * be entered here. The fields Amz Data holds for the type fill in what Amazon's field list did not give.
     *
     * @return array{ok: bool, message: string, fields: list<array<string, mixed>>, unsupported: list<string>}
     */
    public function definition(string $productType): array
    {
        $type = strtoupper(trim($productType));
        if (preg_match('/^[A-Z][A-Z0-9_]{1,119}$/', $type) !== 1) {
            return ['ok' => false, 'message' => 'Pick an Amazon product type first.', 'fields' => [], 'unsupported' => []];
        }
        $cacheKey = self::CACHE_PREFIX.$type;
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['fields'])) {
            return $cached;
        }

        $fields = [];
        $unsupported = [];
        $props = [];
        $message = '';
        $ok = false;
        $result = $this->api->productTypeSchema($type);
        if ($result['success'] ?? false) {
            $parsed = self::parseSchema((array) ($result['schema'] ?? []));
            $fields = $parsed['fields'];
            $unsupported = $parsed['unsupported'];
            $props = array_map('strval', array_keys((array) ($result['schema']['properties'] ?? [])));
            $ok = true;
        } else {
            $message = (string) ($result['message'] ?? 'Could not load the fields.');
        }

        // Amz Data: the fields it holds for this product type (stored when its tab was opened).
        try {
            $have = array_flip(array_map(static fn ($f) => (string) $f['key'], $fields));
            foreach (Amz1DataService::cachedColumns($type)['columns'] as $column) {
                $key = (string) ($column['key'] ?? '');
                if ($key === '' || isset($have[$key]) || self::isHandled($key)) {
                    continue;
                }
                $fields[] = [
                    'key' => $key,
                    'title' => (string) ($column['title'] ?? ucwords(str_replace('_', ' ', $key))),
                    'description' => '',
                    'type' => (string) ($column['type'] ?? 'string'),
                    'enum' => array_values(array_map('strval', (array) ($column['enum'] ?? []))),
                    'enum_names' => [],
                    'multi' => (bool) ($column['multi'] ?? false),
                    'max_items' => ! empty($column['multi']) ? 5 : 1,
                    'lang' => (bool) ($column['lang'] ?? false),
                    'max_length' => 0,
                    'required' => (bool) ($column['required'] ?? false),
                ];
            }
        } catch (\Throwable $e) {
            // Amz Data not available: the Amazon list alone is used.
        }

        if (! $ok && $fields !== []) {
            $ok = true;
            $message = '';
        }
        $out = ['ok' => $ok, 'message' => $message, 'fields' => $fields, 'unsupported' => $unsupported, 'props' => $props];
        if ($ok) {
            Cache::put($cacheKey, $out, now()->addHours(self::CACHE_HOURS));
        }

        return $out;
    }

    /** The stored field list of a type, without asking Amazon. */
    public static function cachedDefinition(string $productType): ?array
    {
        $cached = Cache::get(self::CACHE_PREFIX.strtoupper(trim($productType)));

        return is_array($cached) && isset($cached['fields']) ? $cached : null;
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
                // A field made of several parts (cable: type + length ...): each part is asked for on its own,
                // with the choices Amazon lists for it.
                $parts = self::groupFields($key, $title, $def, $isRequired);
                if ($parts !== []) {
                    foreach ($parts as $part) {
                        $fields[] = $part;
                    }

                    continue;
                }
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
        if ($value === null) {
            return null;
        }
        // A value with one companion: a unit (250 watts) or a type (2 Count). Anything bigger is not handled.
        $extra = array_values(array_diff(array_keys($itemProps), self::VALUE_KEYS));
        $shape = '';
        $units = [];
        $typeEnum = [];
        if ($extra === ['unit'] && is_array($itemProps['unit'])) {
            $shape = 'measure';
            $units = is_array($itemProps['unit']['enum'] ?? null) ? array_values(array_map('strval', $itemProps['unit']['enum'])) : [];
        } elseif ($extra === ['type'] && is_array($itemProps['type']) && is_array($itemProps['type']['properties']['value'] ?? null)) {
            $shape = 'typed';
            $typeValue = $itemProps['type']['properties']['value'];
            $typeEnum = is_array($typeValue['enum'] ?? null) ? array_values(array_map('strval', $typeValue['enum'])) : [];
        } elseif ($extra !== []) {
            return null;
        }
        $type = (string) ($value['type'] ?? 'string');
        if (! in_array($type, ['string', 'integer', 'number', 'boolean'], true)) {
            return null;
        }
        [$enum, $names] = self::enumFrom($value);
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
            'shape' => $shape,
            'units' => $units,
            'type_enum' => $typeEnum,
        ];
    }

    /**
     * The value of one part of a multi-part field: a plain value, or {value, unit, language_tag}, alone or in a list.
     *
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>|null
     */
    private static function leafOf(array $def): ?array
    {
        $array = false;
        if (($def['type'] ?? '') === 'array' && is_array($def['items'] ?? null)) {
            $array = true;
            $def = $def['items'];
        }
        $object = false;
        $hasUnit = false;
        $units = [];
        $unitNames = [];
        $lang = false;
        $valueKey = 'value';
        $value = $def;
        if (is_array($def['properties'] ?? null)) {
            $props = $def['properties'];
            $valueKey = is_array($props['value'] ?? null) ? 'value' : (is_array($props['decimal_value'] ?? null) ? 'decimal_value' : '');
            if ($valueKey === '') {
                return null;
            }
            if (array_diff(array_keys($props), [$valueKey, 'unit', 'string_value', 'language_tag', 'marketplace_id']) !== []) {
                return null;
            }
            $object = true;
            $value = $props[$valueKey];
            $lang = array_key_exists('language_tag', $props);
            if (is_array($props['unit'] ?? null)) {
                $hasUnit = true;
                [$units, $unitNames] = self::enumFrom($props['unit']);
            }
        }
        $type = (string) ($value['type'] ?? 'string');
        if (! in_array($type, ['string', 'integer', 'number', 'boolean'], true)) {
            return null;
        }
        [$enum, $names] = self::enumFrom($value);

        return [
            'array' => $array,
            'object' => $object,
            'value_key' => $valueKey,
            'has_unit' => $hasUnit,
            'units' => $units,
            'unit_names' => $unitNames,
            'lang' => $lang,
            'type' => $type,
            'enum' => count($enum) > 300 ? [] : $enum,
            'enum_names' => count($names) === count($enum) && count($enum) <= 300 ? $names : [],
            'max_length' => isset($value['maxLength']) ? (int) $value['maxLength'] : 0,
        ];
    }

    /**
     * The choices Amazon lists for a value: "enum", or the enum inside "anyOf" (suggested choices next to free text).
     *
     * @param  array<string, mixed>  $value
     * @return array{0: list<string>, 1: list<string>}  values, readable names
     */
    private static function enumFrom(array $value): array
    {
        $enum = is_array($value['enum'] ?? null) ? $value['enum'] : [];
        $names = is_array($value['enumNames'] ?? null) ? $value['enumNames'] : [];
        if ($enum === [] && is_array($value['anyOf'] ?? null)) {
            foreach ($value['anyOf'] as $option) {
                if (is_array($option) && is_array($option['enum'] ?? null) && $option['enum'] !== []) {
                    $enum = $option['enum'];
                    $names = is_array($option['enumNames'] ?? null) ? $option['enumNames'] : [];
                    break;
                }
            }
        }

        // Yes/No choices come as booleans: false must not turn into an empty value.
        $text = static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;

        return [array_values(array_map($text, $enum)), array_values(array_map('strval', $names))];
    }

    /**
     * The parts of a field that is made of several (e.g. cable = type + length with a unit), one entry per part,
     * a part with a unit as two (the number and the unit). Keys look like cable__type.
     *
     * @param  array<string, mixed>  $def
     * @return list<array<string, mixed>>
     */
    private static function groupFields(string $key, string $title, array $def, bool $parentRequired): array
    {
        $items = is_array($def['items'] ?? null) ? $def['items'] : [];
        $props = is_array($items['properties'] ?? null) ? $items['properties'] : [];
        if ($props === []) {
            return [];
        }
        $itemRequired = array_flip(array_map('strval', (array) ($items['required'] ?? [])));
        $hasMarketplace = array_key_exists('marketplace_id', $props);
        $out = [];
        foreach ($props as $sub => $subDef) {
            $sub = (string) $sub;
            if (in_array($sub, self::VALUE_KEYS, true) || ! is_array($subDef) || preg_match('/^[a-z][a-z0-9_]*$/', $sub) !== 1) {
                continue;
            }
            $leaf = self::leafOf($subDef);
            if ($leaf === null) {
                continue;
            }
            $subTitle = trim((string) ($subDef['title'] ?? '')) ?: ucwords(str_replace('_', ' ', $sub));
            $needed = isset($itemRequired[$sub]);
            $base = [
                'key' => $key.'__'.$sub,
                'title' => $subTitle,
                'description' => mb_substr(trim((string) ($subDef['description'] ?? '')), 0, 300),
                'type' => $leaf['type'],
                'enum' => $leaf['enum'],
                'enum_names' => $leaf['enum_names'],
                'multi' => false,
                'max_items' => 1,
                'lang' => false,
                'max_length' => $leaf['max_length'],
                'required' => $parentRequired && $needed,
                'sub_required' => $needed,
                'group' => $key,
                'group_title' => $title,
                'group_marketplace' => $hasMarketplace,
                'sub' => $sub,
                'part' => 'value',
                'leaf_array' => $leaf['array'],
                'leaf_object' => $leaf['object'],
                'value_key' => $leaf['value_key'],
                'leaf_lang' => $leaf['lang'],
                'has_unit' => $leaf['has_unit'],
            ];
            $out[] = $base;
            if ($leaf['has_unit']) {
                $out[] = array_merge($base, [
                    'key' => $key.'__'.$sub.'__unit',
                    'title' => $subTitle.' Unit',
                    'description' => '',
                    'type' => 'string',
                    'enum' => count($leaf['units']) > 300 ? [] : $leaf['units'],
                    'enum_names' => count($leaf['unit_names']) === count($leaf['units']) ? $leaf['unit_names'] : [],
                    'max_length' => 0,
                    'part' => 'unit',
                ]);
            }
        }

        return $out;
    }

    /**
     * The parts of a multi-part field that a "'Cable Length Unit' is required" message is about: the field named by
     * the attribute Amazon gave, or the one the title starts with.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private static function groupFieldsFor(array $fields, string $key, string $title): array
    {
        $groups = [];
        foreach ($fields as $f) {
            if (is_array($f) && ! empty($f['group'])) {
                $groups[(string) $f['group']][] = $f;
            }
        }
        $normalized = self::normalizeTitle($title);
        $best = '';
        foreach (array_keys($groups) as $group) {
            $groupNorm = self::normalizeTitle($group);
            $hit = $group === $key || (strlen($groupNorm) >= 4 && str_starts_with($normalized, $groupNorm));
            if ($hit && strlen($group) > strlen($best)) {
                $best = $group;
            }
        }
        if ($best === '') {
            return [];
        }
        $groupWords = preg_split('/[^a-z0-9]+/', strtolower((string) ($groups[$best][0]['group_title'] ?? $best))) ?: [];
        $words = array_values(array_diff(array_filter(preg_split('/[^a-z0-9]+/', strtolower($title)) ?: []), $groupWords));
        $pick = [];
        foreach ($groups[$best] as $f) {
            $own = preg_split('/[^a-z0-9]+/', strtolower((string) ($f['title'] ?? ''))) ?: [];
            if (! empty($f['sub_required']) || array_intersect($words, $own) !== []) {
                $pick[] = $f;
            }
        }

        if ($pick === []) {
            $pick = array_slice($groups[$best], 0, 6);
        }
        // A number without its unit (or the unit without the number) is no use: they are asked together.
        $subs = [];
        foreach ($pick as $f) {
            $subs[(string) ($f['sub'] ?? '')] = true;
        }
        $out = [];
        foreach ($groups[$best] as $f) {
            if (isset($subs[(string) ($f['sub'] ?? '')])) {
                $out[] = $f;
            }
        }

        return $out;
    }

    /**
     * One of $enum for a word the user typed ("w" => watts); with no word, the preferred one, else the first.
     *
     * @param  list<string>  $enum
     * @param  list<string>  $prefer
     */
    private static function pickChoice(string $word, array $enum, array $prefer): string
    {
        $word = strtolower(trim($word, " \t."));
        if ($word !== '') {
            $word = self::UNIT_WORDS[$word] ?? $word;
            foreach ($enum as $option) {
                if (strtolower($option) === $word) {
                    return $option;
                }
            }
            foreach ($enum as $option) {
                if (str_starts_with(strtolower($option), $word)) {
                    return $option;
                }
            }

            return $enum === [] ? $word : '';
        }
        foreach ($prefer as $want) {
            foreach ($enum as $option) {
                if (strtolower($option) === strtolower($want)) {
                    return $option;
                }
            }
        }

        return $enum[0] ?? ($prefer[0] ?? '');
    }

    /**
     * The nested value Amazon wants for a number + unit / number + type field, from what the user typed ("250", "250 W").
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>|null
     */
    private static function compositeEntry(string $shape, array $field, string $text, string $marketplaceId): ?array
    {
        if (preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*(\D.*)?$/u', $text, $m) !== 1) {
            return null;
        }
        $number = (float) str_replace(',', '.', $m[1]);
        $word = trim((string) ($m[2] ?? ''));
        if ($shape === 'measure') {
            $unit = self::pickChoice($word, array_values(array_map('strval', (array) ($field['units'] ?? []))), ['watts']);
            if ($unit === '') {
                return null;
            }

            return ['value' => $number, 'unit' => $unit, 'marketplace_id' => $marketplaceId];
        }
        $type = self::pickChoice($word, array_values(array_map('strval', (array) ($field['type_enum'] ?? []))), ['Count']);

        return [
            'value' => floor($number) === $number ? (int) $number : $number,
            'type' => ['value' => $type !== '' ? $type : 'Count', 'language_tag' => 'en_US'],
            'marketplace_id' => $marketplaceId,
        ];
    }

    /**
     * A field Amazon named in an error but whose definition could not be read: a best guess from its name.
     *
     * @return array<string, mixed>
     */
    public static function guessField(string $key, string $title = ''): array
    {
        $title = $title !== '' ? $title : ucwords(str_replace('_', ' ', $key));
        $count = preg_match('/number of|count|quantity/i', $title) === 1;
        $choice = preg_match('/\b(type|technology|size|unit|shape|style|finish|material)\b/i', $title) === 1;

        return [
            'key' => $key,
            'title' => $title,
            'description' => 'Amazon named this field in the last publish error.',
            'type' => $count ? 'integer' : 'string',
            'enum' => [],
            'enum_names' => [],
            'multi' => false,
            'max_items' => 1,
            'lang' => ! $count && ! $choice,
            'max_length' => 0,
            'required' => true,
            'guessed' => true,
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

    private static function snake(string $title): string
    {
        return trim(strtolower(preg_replace('/[^a-z0-9]+/i', '_', $title) ?? ''), '_');
    }

    /** Same as normalizeTitle, without a plural "s": "Special Features" and special_feature are the same field. */
    public static function looseKey(string $name): string
    {
        $key = self::normalizeTitle($name);

        return strlen($key) > 4 ? rtrim($key, 's') : $key;
    }

    // ---- Attribute names Amazon gave in its own error messages ----

    private static function issueKeysCache(string $productType): string
    {
        return 'lm:amz-issue-keys:v1:'.strtoupper(trim($productType));
    }

    /** The title inside "'Special Features' is required but missing". */
    public static function titleFromMessage(string $message): string
    {
        return preg_match("/['\"]([^'\"]{2,120})['\"]\\s+is required/i", $message, $m) === 1 ? trim($m[1]) : '';
    }

    /**
     * Remember which attribute Amazon meant by a title in an error (issues carry attributeNames).
     *
     * @param  list<array{message: string, attributes: list<string>}>  $issues
     */
    public static function rememberIssueKeys(string $productType, array $issues): void
    {
        if (trim($productType) === '') {
            return;
        }
        $known = self::issueKeys($productType);
        foreach ($issues as $issue) {
            $title = self::titleFromMessage((string) ($issue['message'] ?? ''));
            $attribute = (string) (($issue['attributes'] ?? [])[0] ?? '');
            if ($title !== '' && preg_match('/^[a-z][a-z0-9_]*$/', $attribute) === 1) {
                $known[self::normalizeTitle($title)] = $attribute;
            }
        }
        Cache::forever(self::issueKeysCache($productType), $known);
    }

    /** @return array<string, string> normalized title => attribute name */
    public static function issueKeys(string $productType): array
    {
        $cached = trim($productType) !== '' ? Cache::get(self::issueKeysCache($productType)) : null;

        return is_array($cached) ? $cached : [];
    }

    /**
     * The fields to ask for: required ones plus the ones a failed publish named (a named field the definition does not
     * hold is added as a guess, so it can still be filled in).
     *
     * @param  array<string, mixed>  $definition
     * @return list<array<string, mixed>>
     */
    public static function fieldsToAsk(array $definition, string $lastError = '', string $productType = ''): array
    {
        $titles = self::missingTitlesFromError($lastError);
        $named = [];
        foreach ($titles as $title) {
            $named[self::normalizeTitle($title)] = $title;
        }
        $issueKeys = self::issueKeys($productType);
        $matched = [];
        $out = [];
        foreach ((array) ($definition['fields'] ?? []) as $field) {
            if (! is_array($field)) {
                continue;
            }
            // Which named title is this field? Same title or key, the same without a plural, or the attribute Amazon named.
            $hit = null;
            foreach ($named as $normalized => $title) {
                if (self::normalizeTitle((string) ($field['title'] ?? '')) === $normalized
                    || self::normalizeTitle((string) ($field['key'] ?? '')) === $normalized
                    || self::looseKey((string) ($field['title'] ?? '')) === self::looseKey($title)
                    || self::looseKey((string) ($field['key'] ?? '')) === self::looseKey($title)
                    || (isset($issueKeys[$normalized]) && $issueKeys[$normalized] === ($field['key'] ?? null))
                    // "Speaker Maximum Output Power Unit" / "Unit Count Type" name a part of a number + unit / type field.
                    || (! empty($field['shape'])
                        && self::looseKey((string) ($field['title'] ?? '')) === self::looseKey((string) preg_replace('/\s+(unit|type)$/i', '', $title)))) {
                    $hit = $normalized;
                    break;
                }
            }
            $byError = $hit !== null;
            if ($byError) {
                $matched[$hit] = true;
            }
            if (! ($field['required'] ?? false) && ! $byError) {
                continue;
            }
            $field['from_error'] = $byError;
            $out[] = $field;
        }
        foreach ($named as $normalized => $title) {
            $key = $issueKeys[$normalized] ?? self::snake($title);
            if (isset($matched[$normalized]) || $key === '' || self::isHandled($key)) {
                continue;
            }
            // "Item depth Unit" is a part of the item size the publisher builds from the package size.
            if (preg_match('/^item[\s_]*(depth|width|height|length)/i', $title) === 1) {
                continue;
            }
            // A part of a multi-part field (cable type, cable length unit): ask for it with Amazon's own choices.
            $parts = self::groupFieldsFor((array) ($definition['fields'] ?? []), $key, $title);
            if ($parts !== []) {
                $have = array_column($out, 'key');
                foreach ($parts as $part) {
                    if (! in_array($part['key'], $have, true)) {
                        $part['from_error'] = true;
                        $out[] = $part;
                    }
                }

                continue;
            }
            $guess = self::guessField($key, $title);
            $guess['from_error'] = true;
            $out[] = $guess;
        }
        // A number and its unit are asked together.
        $haveKeys = array_column($out, 'key');
        foreach ($out as $asked) {
            if (empty($asked['group']) || empty($asked['has_unit'])) {
                continue;
            }
            foreach ((array) ($definition['fields'] ?? []) as $field) {
                if (is_array($field) && ($field['group'] ?? null) === $asked['group'] && ($field['sub'] ?? null) === $asked['sub'] && ! in_array($field['key'], $haveKeys, true)) {
                    $field['from_error'] = true;
                    $out[] = $field;
                    $haveKeys[] = $field['key'];
                }
            }
        }
        usort($out, static fn ($a, $b) => ((int) (($b['required'] ?? false) || ($b['from_error'] ?? false))) <=> ((int) (($a['required'] ?? false) || ($a['from_error'] ?? false))));

        return $out;
    }

    // ---- Publish window: ask for what Amazon said is missing, keep the answers, publish again ----

    private const ASKED_CACHE = 'lm:amz-asked:v1:';

    /**
     * Questions for the fields Amazon named as missing in a publish error, in the shape the "fill the missing
     * attributes" window takes. Empty when the error is not a "required but missing" one.
     *
     * @return list<array<string, mixed>>
     */
    public function asksFromError(string $sku, string $productType, string $error): array
    {
        if (self::missingTitlesFromError($error) === []) {
            return [];
        }
        $fields = self::fieldsToAsk($this->definition($productType), $error, $productType);
        $asks = [];
        $asked = [];
        foreach ($fields as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '' || empty($field['from_error'])) {
                continue;
            }
            $title = (string) ($field['title'] ?? $key);
            $enum = array_values(array_map('strval', (array) ($field['enum'] ?? [])));
            if ($enum === [] && (($field['type'] ?? '') === 'boolean')) {
                $field['enum'] = $enum = ['true', 'false'];
                $field['enum_names'] = ['Yes', 'No'];
            }
            $hint = mb_substr((string) ($field['description'] ?? ''), 0, 200);
            $shape = (string) ($field['shape'] ?? self::FALLBACK_SHAPES[$key] ?? '');
            if ($shape === 'measure') {
                $unitList = array_values(array_map('strval', (array) ($field['units'] ?? [])));
                $hint = 'A number, e.g. 250 (unit: '.(self::pickChoice('', $unitList, ['watts']) ?: 'as Amazon lists').').';
            } elseif ($shape === 'typed') {
                $hint = 'A number, e.g. 2.';
            }
            $asks[] = [
                'sku' => $sku,
                'name' => $title,
                'sensitive' => true,
                'control' => $enum !== [] ? 'select' : 'text',
                'options' => self::labelledOptions($enum, array_values(array_map('strval', (array) ($field['enum_names'] ?? [])))),
                'hint' => $hint,
                'unit' => '',
            ];
            $asked[$key] = $title;
        }
        if ($asks !== []) {
            Cache::put(self::ASKED_CACHE.self::amzSkuKey($sku), [
                'type' => strtoupper(trim($productType)),
                'fields' => $asked,
            ], now()->addHours(12));
        }

        return $asks;
    }

    /**
     * Choices for the window: plain values, or value + label when Amazon gives readable names.
     *
     * @param  list<string>  $enum
     * @param  list<string>  $names
     * @return list<string|array{value: string, label: string}>
     */
    private static function labelledOptions(array $enum, array $names): array
    {
        if ($names === [] || count($names) !== count($enum)) {
            return $enum;
        }
        $out = [];
        foreach ($enum as $i => $value) {
            $out[] = ['value' => $value, 'label' => $names[$i] !== '' ? $names[$i] : $value];
        }

        return $out;
    }

    /**
     * Keep the answers from the window on the Amz Data page (where the publish reads them back).
     *
     * @param  array<string, mixed>  $values  field title => value
     * @return int number of values kept, -1 when nothing was asked for this SKU lately
     */
    public function saveAnswers(string $sku, array $values): int
    {
        $asked = Cache::get(self::ASKED_CACHE.self::amzSkuKey($sku));
        if (! is_array($asked) || empty($asked['type']) || ! is_array($asked['fields'] ?? null)) {
            return -1;
        }
        $byTitle = [];
        foreach ($asked['fields'] as $key => $title) {
            $byTitle[self::normalizeTitle((string) $title)] = (string) $key;
        }
        $extras = [];
        foreach ($values as $name => $value) {
            $key = $byTitle[self::normalizeTitle((string) $name)] ?? null;
            $text = is_scalar($value) ? trim((string) $value) : '';
            if ($key !== null && $text !== '') {
                $extras[$key] = $text;
            }
        }
        if ($extras === []) {
            return 0;
        }
        $this->definition((string) $asked['type']); // cached definition gives the stored column titles
        self::rememberInAmzData($sku, (string) $asked['type'], $extras);

        return count($extras);
    }

    /**
     * Values to send with the listing for the fields asked before (also those the product type's field list does not hold).
     *
     * @return array<string, string|list<string>>
     */
    public static function askedExtras(string $sku): array
    {
        $asked = Cache::get(self::ASKED_CACHE.self::amzSkuKey($sku));
        if (! is_array($asked) || ! is_array($asked['fields'] ?? null)) {
            return [];
        }
        $fields = [];
        foreach ($asked['fields'] as $key => $title) {
            $fields[] = self::guessField((string) $key, (string) $title);
        }

        return self::amzValuesForFields($sku, $fields);
    }

    // ---- Amz Data (amz1_item_specifics) ----

    private static function amzSkuKey(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    private static function isBlankValue(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['', 'does not apply', 'not applicable', '—', '-'], true);
    }

    /**
     * What Amz Data holds for a SKU: column name (normalized) => value.
     *
     * @return array<string, string>
     */
    public static function amzDataValues(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return [];
        }
        try {
            if (! Schema::hasTable(self::AMZ_TABLE)) {
                return [];
            }
            $row = DB::table(self::AMZ_TABLE)->where('sku', self::amzSkuKey($sku))->first();
        } catch (\Throwable $e) {
            return [];
        }
        $decoded = $row ? json_decode((string) $row->specifics, true) : [];
        $out = [];
        foreach (is_array($decoded) ? $decoded : [] as $name => $value) {
            $name = (string) $name;
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($name === '' || str_starts_with($name, '__') || self::isBlankValue($value)) {
                continue;
            }
            $out[self::normalizeTitle($name)] = $value;
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $amz
     * @param  array<string, mixed>  $field
     */
    public static function amzValueFor(array $amz, array $field): string
    {
        foreach ([(string) ($field['title'] ?? ''), (string) ($field['key'] ?? '')] as $name) {
            $k = self::normalizeTitle($name);
            if ($k !== '' && isset($amz[$k])) {
                return $amz[$k];
            }
        }

        return '';
    }

    /**
     * Amz Data values for the fields to ask for, as the editor holds them (a list for multi-value fields).
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, string|list<string>>
     */
    public static function amzValuesForFields(string $sku, array $fields): array
    {
        $amz = self::amzDataValues($sku);
        $out = [];
        foreach ($fields as $field) {
            $text = self::amzValueFor($amz, $field);
            if ($text === '') {
                continue;
            }
            $out[(string) $field['key']] = ! empty($field['multi'])
                ? array_values(array_filter(array_map('trim', explode(';', $text)), static fn ($v) => $v !== ''))
                : $text;
        }

        return $out;
    }

    /**
     * Keep the values entered in the Listing Manager on the Amz Data page too (never blanks a value).
     *
     * @param  array<string, mixed>  $extras
     */
    public static function rememberInAmzData(string $sku, string $productType, array $extras): void
    {
        $sku = trim($sku);
        $type = strtoupper(trim($productType));
        if ($sku === '' || $extras === [] || preg_match('/^[A-Z][A-Z0-9_]{1,119}$/', $type) !== 1) {
            return;
        }
        try {
            if (! Schema::hasTable(self::AMZ_TABLE)) {
                return;
            }
            $titles = [];
            foreach ((array) (self::cachedDefinition($type)['fields'] ?? []) as $field) {
                $titles[(string) ($field['key'] ?? '')] = (string) ($field['title'] ?? '');
            }
            $key = self::amzSkuKey($sku);
            $row = DB::table(self::AMZ_TABLE)->where('sku', $key)->first();
            $stored = $row ? json_decode((string) $row->specifics, true) : [];
            $stored = is_array($stored) ? $stored : [];
            $changed = false;
            foreach ($extras as $attr => $raw) {
                $attr = (string) $attr;
                $values = self::cleanValues($raw);
                if ($values === [] || preg_match('/^[a-z][a-z0-9_]*$/', $attr) !== 1 || self::isHandled($attr)) {
                    continue;
                }
                $title = ($titles[$attr] ?? '') !== '' ? $titles[$attr] : ucwords(str_replace('_', ' ', $attr));
                $target = $title;
                foreach (array_keys($stored) as $existing) {
                    if (self::normalizeTitle((string) $existing) === self::normalizeTitle($title)) {
                        $target = (string) $existing;
                        break;
                    }
                }
                $text = implode('; ', $values);
                if (($stored[$target] ?? null) !== $text) {
                    $stored[$target] = $text;
                    $changed = true;
                }
            }
            if (! $changed) {
                return;
            }
            $payload = ['specifics' => json_encode($stored, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
            if ($row) {
                DB::table(self::AMZ_TABLE)->where('sku', $key)->update($payload);
            } else {
                DB::table(self::AMZ_TABLE)->insert($payload + ['sku' => $key, 'category_path' => $type, 'created_at' => now()]);
            }
        } catch (\Throwable $e) {
            Log::warning('AmazonRequiredAttributes: could not store the values in Amz Data', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    // ---- Publish ----

    /**
     * Add the values the user entered to the listing attributes. A required field left blank takes the value Amz Data
     * holds for the SKU. Fields the publisher already set are left alone.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function merge(array $attributes, array $details, string $marketplaceId, string $sku = ''): array
    {
        $extras = is_array($details['amazon_extra_attributes'] ?? null) ? $details['amazon_extra_attributes'] : [];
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

        // An entry made under a guessed name goes to the attribute Amazon really means (same name without a plural,
        // or the attribute Amazon named in an error).
        $realKeys = array_values(self::issueKeys($productType));
        $resolved = [];
        foreach ($extras as $key => $raw) {
            $key = (string) $key;
            if (! isset($meta[$key])) {
                foreach (array_keys($meta) as $metaKey) {
                    if (self::looseKey((string) $metaKey) === self::looseKey($key) || self::looseKey((string) ($meta[$metaKey]['title'] ?? '')) === self::looseKey($key)) {
                        $key = (string) $metaKey;
                        break;
                    }
                }
                if (! isset($meta[$key])) {
                    foreach ($realKeys as $realKey) {
                        if (self::looseKey($realKey) === self::looseKey($key)) {
                            $key = $realKey;
                            break;
                        }
                    }
                }
            }
            if (! isset($resolved[$key]) || self::cleanValues($resolved[$key]) === []) {
                $resolved[$key] = $raw;
            }
        }
        $extras = $resolved;

        // Amz Data holds the values of the SKU: every field it has a value for goes with the listing, unless the
        // draft already set it.
        if ($sku !== '' && $meta !== []) {
            $amz = self::amzDataValues($sku);
            foreach ($meta as $key => $field) {
                if (self::isHandled($key) || isset($attributes[$key]) || self::cleanValues($extras[$key] ?? null) !== []) {
                    continue;
                }
                $text = self::amzValueFor($amz, $field);
                if ($text === '') {
                    continue;
                }
                $enum = array_map('strtolower', array_map('strval', (array) ($field['enum'] ?? [])));
                $parts = ! empty($field['multi']) ? array_map('trim', explode(';', $text)) : [$text];
                if ($enum !== []) {
                    $parts = array_values(array_filter($parts, static fn ($p) => in_array(strtolower($p), $enum, true)));
                }
                if ($parts !== []) {
                    $extras[$key] = $parts;
                }
            }
        }
        if ($extras === []) {
            return $attributes;
        }

        // Parts of a multi-part field (cable__type, cable__length_longer_edge + __unit) are put back together.
        $groups = [];
        foreach ($extras as $key => $raw) {
            $part = $meta[(string) $key] ?? null;
            if (! is_array($part) || empty($part['group'])) {
                continue;
            }
            unset($extras[$key]);
            $values = self::cleanValues($raw);
            if ($values !== []) {
                $groups[(string) $part['group']][(string) $part['sub']][(string) ($part['part'] ?? 'value')] = ['field' => $part, 'value' => $values[0]];
            }
        }
        foreach ($groups as $group => $subs) {
            if (isset($attributes[$group]) || self::isHandled($group)) {
                continue;
            }
            $item = [];
            $withMarketplace = false;
            foreach ($subs as $sub => $parts) {
                if (! isset($parts['value'])) {
                    continue;
                }
                $field = $parts['value']['field'];
                $withMarketplace = $withMarketplace || ! empty($field['group_marketplace']);
                $cast = self::castValue((string) $parts['value']['value'], (string) ($field['type'] ?? 'string'));
                if ($cast === null) {
                    continue;
                }
                $leaf = $cast;
                if (! empty($field['leaf_object'])) {
                    $leaf = [(string) ($field['value_key'] ?? 'value') => $cast];
                    if (! empty($field['has_unit'])) {
                        if (! isset($parts['unit'])) {
                            continue;
                        }
                        $leaf['unit'] = (string) $parts['unit']['value'];
                    }
                    if (! empty($field['leaf_lang'])) {
                        $leaf['language_tag'] = 'en_US';
                    }
                }
                $item[(string) $sub] = ! empty($field['leaf_array']) ? [$leaf] : $leaf;
            }
            if ($item !== []) {
                if ($withMarketplace) {
                    $item['marketplace_id'] = $marketplaceId;
                }
                $attributes[$group] = [$item];
            }
        }

        foreach ($extras as $key => $raw) {
            $key = (string) $key;
            if (preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1 || self::isHandled($key) || isset($attributes[$key])) {
                continue;
            }
            // A made-up name (an earlier guess such as "speaker_maximum_output_power_unit") is not an Amazon
            // attribute: sending it fails the whole listing.
            if ($meta !== [] && ! isset($meta[$key]) && ! in_array($key, $realKeys, true) && ! isset(self::FALLBACK_SHAPES[$key])) {
                continue;
            }
            $field = $meta[$key] ?? self::guessField($key);
            $values = self::cleanValues($raw);
            if ($values === []) {
                continue;
            }
            $shape = (string) ($field['shape'] ?? '');
            if ($shape === '' && isset(self::FALLBACK_SHAPES[$key])) {
                $shape = self::FALLBACK_SHAPES[$key];
            }
            if ($shape !== '') {
                $entry = self::compositeEntry($shape, $field, $values[0], $marketplaceId);
                if ($entry !== null) {
                    $attributes[$key] = [$entry];
                }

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
                if ($field['lang'] ?? false) {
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
