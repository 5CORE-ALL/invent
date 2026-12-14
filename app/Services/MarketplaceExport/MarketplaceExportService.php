<?php

namespace App\Services\MarketplaceExport;

use App\Support\Marketplace\ListingManagerAmazonHydrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Fills a marketplace upload template from our masters.
 *
 * Value of a template column for a SKU, first hit wins:
 *   1. a value typed for this SKU (export_sku_data.values)       -> source "typed"
 *   2. the column's mapping (export_template_mappings):
 *        a master field (title, UPC, bullets, images, dimensions ...) -> "master"
 *        a fixed value (same for every SKU)                           -> "fixed"
 *        the SKU's category                                           -> "category"
 *   3. nothing                                                        -> "empty"
 * Nothing is guessed: a required column that stays empty is reported and highlighted in the file.
 */
class MarketplaceExportService
{
    /** Master fields a column can take its value from (key => label). */
    public const SOURCES = [
        '' => '— nothing (fill by hand) —',
        'fixed' => 'Fixed value (same for every SKU)',
        'category' => 'Category of the SKU',
        'sku' => 'SKU',
        'variant_group' => 'Variant group (parent, else the SKU)',
        'parent' => 'Parent SKU',
        'title' => 'Title (best available)',
        'title_150' => 'Title 150',
        'title_100' => 'Title 100',
        'title_80' => 'Title 80',
        'title_60' => 'Title 60',
        'upc' => 'UPC',
        'brand' => 'Brand',
        'mpn' => 'MPN / model',
        'description' => 'Description (plain text)',
        'description_500' => 'Description cut to 500 characters',
        'bullet_1' => 'Bullet 1', 'bullet_2' => 'Bullet 2', 'bullet_3' => 'Bullet 3', 'bullet_4' => 'Bullet 4', 'bullet_5' => 'Bullet 5',
        'image_1' => 'Image 1 (main)', 'image_2' => 'Image 2', 'image_3' => 'Image 3', 'image_4' => 'Image 4', 'image_5' => 'Image 5',
        'image_6' => 'Image 6', 'image_7' => 'Image 7', 'image_8' => 'Image 8', 'image_9' => 'Image 9', 'image_10' => 'Image 10', 'image_11' => 'Image 11',
        'color' => 'Colour',
        'origin_label' => 'Country of origin (Imported / Made in USA)',
        'country_code' => 'Country of origin code (US, CN ...)',
        'package_length' => 'Package length (in)',
        'package_width' => 'Package width (in)',
        'package_height' => 'Package height (in)',
        'weight_lb' => 'Package weight (lb)',
        'price' => 'Price',
        'list_price' => 'List price',
        'msrp' => 'MSRP (Std Prc of the pricing page, else list price, else price)',
    ];

    /** Sources written to the sheet as numbers; everything else is written as text so codes keep their zeros. */
    private const NUMERIC_SOURCES = ['package_length', 'package_width', 'package_height', 'weight_lb', 'price', 'list_price', 'msrp'];

    /** @var array<string, array<string, mixed>> */
    private array $templates = [];

    // ---------------------------------------------------------------- templates

    /** @return array<string, mixed>|null */
    public function template(string $key): ?array
    {
        $key = trim($key);
        if (isset($this->templates[$key])) {
            return $this->templates[$key];
        }
        if (! Schema::hasTable('export_templates')) {
            return null;
        }
        $row = DB::table('export_templates')->where('key', $key)->first();
        if (! $row) {
            return null;
        }

        return $this->templates[$key] = [
            'key' => $row->key,
            'name' => $row->name,
            'file_path' => $row->file_path,
            'data_sheet' => $row->data_sheet,
            'first_row' => (int) $row->first_row,
            'fields' => json_decode((string) $row->fields, true) ?: [],
            'categories' => json_decode((string) $row->categories, true) ?: [],
            'updated_at' => (string) $row->updated_at,
        ];
    }

    /** @return list<array{key: string, name: string, fields: int, categories: int}> */
    public function templateList(): array
    {
        if (! Schema::hasTable('export_templates')) {
            return [];
        }
        $out = [];
        foreach (DB::table('export_templates')->orderBy('name')->get(['key', 'name', 'fields', 'categories']) as $row) {
            $out[] = [
                'key' => (string) $row->key,
                'name' => (string) $row->name,
                'fields' => count(json_decode((string) $row->fields, true) ?: []),
                'categories' => count(json_decode((string) $row->categories, true) ?: []),
            ];
        }

        return $out;
    }

    /**
     * Guess where each column takes its value from, by its label / code. Only used to seed a new template; the
     * mapping screen changes anything afterwards.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, array{source: string, fixed: string}>
     */
    public function defaultMapping(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $code = (string) $f['code'];
            $text = strtolower($code.' '.(string) $f['label']);
            $source = '';
            $fixed = '';
            if (preg_match('/in.?house|internal use|do not complete|appeal|republish|onboarding|gem rule/', $text)) {
                $source = '';
            } elseif (($special = self::codeBoundDefault($code)) !== null) {
                // Columns whose meaning the code gives (Best Buy: images, feature bullets, document / video blocks).
                $source = $special;
            } elseif (str_contains($text, 'category') && str_contains($text, 'code')) {
                $source = 'category';
            } elseif (preg_match('/^(shop ?sku|seller ?sku|sku|item ?sku)\b/', strtolower((string) $f['label'])) || strtolower($code) === 'shopsku') {
                $source = 'sku';
            } elseif (preg_match('/variant group|\bpid\b|group code|\bspu\b/', $text)) {
                $source = 'variant_group';
            } elseif (preg_match('/^package (length|width|height) of package 1$/', strtolower((string) $f['label']), $m)) {
                $source = 'package_'.$m[1];
            } elseif (strtolower((string) $f['label']) === 'package weight of package 1') {
                $source = 'weight_lb';
            } elseif (preg_match('/^product images? (\d)$/', strtolower((string) $f['label']), $m) && (int) $m[1] >= 1 && (int) $m[1] <= 6) {
                $source = 'image_'.$m[1];
            } elseif (strtolower((string) $f['label']) === 'product details') {
                $source = 'description';
            } elseif (preg_match('/^highlights (\d)$/', strtolower((string) $f['label']), $m) && (int) $m[1] >= 1 && (int) $m[1] <= 5) {
                $source = 'bullet_'.$m[1];
            } elseif (preg_match('/^(ship from country|package size unit|package weight unit|packaging weight unit|number of packages|use default return address|shipping limitations|prohibited marketplace|processing time)/', strtolower((string) $f['label']))) {
                $source = 'fixed';
                $fixed = match (true) {
                    str_starts_with(strtolower((string) $f['label']), 'ship from') => 'US',
                    str_contains(strtolower((string) $f['label']), 'size unit') => 'inch',
                    str_contains(strtolower((string) $f['label']), 'weight unit') => 'lbs',
                    str_starts_with(strtolower((string) $f['label']), 'number of') => '1',
                    str_starts_with(strtolower((string) $f['label']), 'use default') => 'Yes',
                    str_starts_with(strtolower((string) $f['label']), 'processing') => '3',
                    default => 'Unlimited',
                };
            } elseif (preg_match('/\bupc\b/', $text)) {
                $source = 'upc';
            } elseif (preg_match('/product ?name|^title|\btitle$/', strtolower((string) $f['label'])) && ! str_contains($text, 'harmonize')) {
                $source = 'title';
            } elseif (preg_match('/\bbrand\b/', $text)) {
                $source = 'brand';
            } elseif (preg_match('/long description|productlongdescription/', $text)) {
                $source = str_contains($text, '500') ? 'description_500' : 'description';
            } elseif (preg_match('/(?:bullet|fnb)\s*(\d)\b/', $text, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 5 && ! str_contains($text, 'fnb20')) {
                $source = 'bullet_'.$m[1];
            } elseif (preg_match('/shipping.*length|dimensions-length/', $text)) {
                $source = 'package_length';
            } elseif (preg_match('/shipping.*width|dimensions-width/', $text)) {
                $source = 'package_width';
            } elseif (preg_match('/shipping.*height|dimensions-height/', $text)) {
                $source = 'package_height';
            } elseif (preg_match('/shipping dimension.*unit|dimensions-units/', $text)) {
                $source = 'fixed';
                $fixed = 'inches';
            } elseif (preg_match('/shipping weight.*unit|weight-units/', $text)) {
                $source = 'fixed';
                $fixed = 'lbs';
            } elseif (preg_match('/shipping weight/', $text)) {
                $source = 'weight_lb';
            } elseif (str_contains($text, 'msrp')) {
                $source = 'msrp';
            } elseif (preg_match('/main image/', $text)) {
                $source = 'image_1';
            } elseif (preg_match('/second image/', $text)) {
                $source = 'image_2';
            } elseif (preg_match('/third image/', $text)) {
                $source = 'image_3';
            } elseif (preg_match('/additional image\s*(\d+)/', $text, $m) && (int) $m[1] <= 8) {
                $source = 'image_'.(3 + (int) $m[1]);
            } elseif (preg_match('/color description|site color/', $text)) {
                $source = 'color';
            } elseif (preg_match('/country of origin|^origin/', $text)) {
                $source = 'origin_label';
            } elseif (str_contains($text, 'warranty')) {
                $source = 'fixed';
                $fixed = 'N';
            } elseif (str_contains($text, 'harmonize')) {
                $source = 'fixed';
                $fixed = 'No';
            } elseif (str_contains($text, 'ai generated')) {
                $source = 'fixed';
                $fixed = 'N';
            }
            if ($source !== '') {
                $out[$code] = ['source' => $source, 'fixed' => $fixed];
            }
        }

        return $out;
    }

    /** Longest text the column's instructions allow, 0 when they name none. */
    public static function maxLengthOf(string $description): int
    {
        if (preg_match('/maximum length\s*:?\s*(\d{1,5})/i', $description, $m) === 1
            || preg_match('/cannot exceed\s*(\d{1,5})\s*characters/i', $description, $m) === 1) {
            return (int) $m[1];
        }

        return 0;
    }

    /**
     * What a column's code says it holds, for the columns the label guess got wrong.
     * Returns a source key, '' for "nothing (fill by hand)", or null when the code says nothing special.
     *   - Best Buy images: frontZoom, angleZoom, leftZoom, backZoom, altViewZoom1..7
     *   - Best Buy feature bullets: the description column takes the bullet; the title column (60 characters) has no master
     *   - document / video blocks: titles and urls are not product titles, so nothing is filled
     */
    public static function codeBoundDefault(string $code): ?string
    {
        $c = strtolower(trim($code));
        $images = ['frontzoom' => 'image_1', 'anglezoom' => 'image_2', 'leftzoom' => 'image_3', 'backzoom' => 'image_4'];
        if (isset($images[$c])) {
            return $images[$c];
        }
        if (preg_match('/^altviewzoom(\d+)$/', $c, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 7) {
            return 'image_'.(4 + (int) $m[1]);
        }
        if (preg_match('/^featurebullets\.(\d)\.description$/', $c, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 5) {
            return 'bullet_'.$m[1];
        }
        if (preg_match('/^(featurebullets|productdocuments|productvideos)\./', $c)) {
            return '';
        }

        return null;
    }

    /** @return array<string, array{source: string, fixed: string}> */
    public function mapping(string $key): array
    {
        $out = [];
        if (! Schema::hasTable('export_template_mappings')) {
            return $out;
        }
        foreach (DB::table('export_template_mappings')->where('template_key', $key)->get() as $row) {
            $out[(string) $row->field_code] = ['source' => (string) $row->source, 'fixed' => (string) ($row->fixed_value ?? '')];
        }

        // A mapping saved before the code-bound defaults existed put the product title into the bullet / document /
        // video title columns and left the images and bullet descriptions empty. Correct those, keep any other choice.
        $tpl = $this->template($key);
        foreach ((array) (is_array($tpl) ? ($tpl['fields'] ?? []) : []) as $f) {
            $code = (string) ($f['code'] ?? '');
            $bound = self::codeBoundDefault($code);
            if ($bound === null) {
                continue;
            }
            $have = isset($out[$code]) ? (string) $out[$code]['source'] : null;
            if ($have === null || $have === 'title' || str_starts_with($have, 'title_')) {
                if ($bound !== '') {
                    $out[$code] = ['source' => $bound, 'fixed' => ''];
                } else {
                    unset($out[$code]);
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------- master data

    /**
     * Everything our masters know about one SKU, by source key.
     *
     * @return array<string, string>
     */
    public function masterValues(string $sku): array
    {
        $sku = trim($sku);
        $out = array_fill_keys(array_diff(array_keys(self::SOURCES), ['', 'fixed', 'category']), '');
        $out['sku'] = $sku;

        $pm = [];
        try {
            $row = DB::table('product_master')->where('sku', $sku)->first();
            $pm = $row ? (array) $row : [];
        } catch (\Throwable) {
        }

        $hydrated = [];
        $details = [];
        try {
            $hydrated = ListingManagerAmazonHydrator::hydrate($sku, false);
            $details = ListingManagerAmazonHydrator::detailsFromHydration($hydrated, [], null);
        } catch (\Throwable) {
        }

        $parent = trim((string) ($pm['parent'] ?? ''));
        $realParent = $parent !== '' && stripos($parent, 'PARENT') !== 0 ? $parent : '';
        $out['parent'] = $realParent;
        $out['variant_group'] = $realParent !== '' ? $realParent : $sku;

        foreach (['60', '80', '100', '150'] as $n) {
            $out['title_'.$n] = trim((string) ($pm['title'.$n] ?? ''));
        }
        $out['title'] = trim((string) ($hydrated['title'] ?? '')) ?: ($out['title_150'] ?: ($out['title_100'] ?: ($out['title_80'] ?: $out['title_60'])));
        if ($out['title'] === $sku) {
            $out['title'] = '';
        }

        $out['upc'] = trim((string) ($details['upc'] ?? $hydrated['upc'] ?? ''));
        $out['brand'] = trim((string) ($details['brand'] ?? $hydrated['brand'] ?? ''));
        $out['mpn'] = trim((string) ($details['mpn'] ?? $sku));
        $desc = $this->plainText((string) ($details['description'] ?? $hydrated['description'] ?? ''));
        $out['description'] = $desc;
        $out['description_500'] = $this->clip($desc, 500);
        for ($i = 1; $i <= 5; $i++) {
            $out['bullet_'.$i] = $this->plainText((string) ($details['bullet_'.$i] ?? ($hydrated['bullets'][$i - 1] ?? '')));
        }
        $images = array_values(array_filter(array_map('trim', (array) ($details['images'] ?? $hydrated['images'] ?? [])), static fn ($u) => preg_match('#^https?://#i', $u)));
        for ($i = 1; $i <= 11; $i++) {
            $out['image_'.$i] = $images[$i - 1] ?? '';
        }
        $out['color'] = trim((string) ($details['color'] ?? $hydrated['color'] ?? ''));
        $code = strtoupper(trim((string) ($details['country_of_origin'] ?? $hydrated['country_of_origin'] ?? '')));
        $out['country_code'] = $code;
        $out['origin_label'] = $code === '' ? '' : (in_array($code, ['US', 'USA'], true) ? 'Made in USA' : 'Imported');

        foreach (['package_length', 'package_width', 'package_height'] as $k) {
            $out[$k] = $this->number($details[$k] ?? $hydrated[$k] ?? '');
        }
        $lb = (float) ($details['package_weight_lb'] ?? $hydrated['package_weight_lb'] ?? 0);
        $oz = (float) ($details['package_weight_oz'] ?? $hydrated['package_weight_oz'] ?? 0);
        $out['weight_lb'] = ($lb + $oz / 16) > 0 ? $this->number(round($lb + $oz / 16, 2)) : '';

        $price = isset($hydrated['price']) && $hydrated['price'] !== null ? (float) $hydrated['price'] : 0.0;
        $list = (float) ($hydrated['list_price'] ?? 0);
        $out['price'] = $price > 0 ? $this->number($price) : '';
        $out['list_price'] = $list > 0 ? $this->number($list) : '';
        $out['msrp'] = $out['list_price'] !== '' ? $out['list_price'] : $out['price'];

        // MSRP is the Std Prc of the pricing analytics pages (/macys-pricing, /amazon-tabulator-view ...).
        $std = $this->standardPrice($sku);
        if ($std !== null) {
            $out['msrp'] = $this->number($std);
        }

        return $out;
    }

    /**
     * Std Prc of a SKU: amazon_data_view.STANDARD_PRICE, the store every pricing page shares. A SKU without one takes the
     * Std Prc of a SKU linked to it in Sku Link LMP (as /macys-pricing does).
     */
    public function standardPrice(string $sku): ?float
    {
        $read = static function (array $skus): array {
            $found = [];
            foreach (\App\Models\AmazonDataView::whereIn('sku', $skus)->get(['sku', 'value']) as $row) {
                $val = is_array($row->value) ? $row->value : (json_decode((string) ($row->value ?? ''), true) ?: []);
                $std = $val['STANDARD_PRICE'] ?? null;
                if (is_numeric($std) && (float) $std > 0) {
                    $found[strtoupper(trim((string) $row->sku))] = round((float) $std, 2);
                }
            }

            return $found;
        };
        try {
            $own = $read([$sku]);
            if (isset($own[strtoupper($sku)])) {
                return $own[strtoupper($sku)];
            }
            $group = app(\App\Services\LmpSkuGroupService::class);
            $group->prepareForSkus([$sku]);
            $linked = array_values(array_filter(
                array_map('trim', $group->groupContaining($sku)),
                static fn ($s) => $s !== '' && strcasecmp($s, $sku) !== 0
            ));
            if ($linked === []) {
                return null;
            }
            $found = $read($linked);
            foreach ($linked as $s) {
                if (isset($found[strtoupper($s)])) {
                    return $found[strtoupper($s)];
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }

    // ----------------------------------------------------------------- resolve

    /**
     * Value of every template column for one SKU.
     *
     * @param  array<string, mixed>  $tpl
     * @param  array<string, array{source: string, fixed: string}>  $mapping
     * @param  array<string, string>  $typed
     * @param  array<string, string>  $master
     * @return array<string, array{value: string, source: string, required: bool, applicable: bool, invalid: bool, numeric: bool}>
     */
    public function resolve(array $tpl, ?string $category, array $mapping, array $typed, array $master): array
    {
        $out = [];
        foreach ($tpl['fields'] as $f) {
            $code = (string) $f['code'];
            $flag = $category !== null && $category !== '' ? ($f['req'][$category] ?? 'O') : 'O';
            $applicable = $flag !== 'N';
            $value = '';
            $source = 'empty';
            $numeric = false;

            if (isset($typed[$code]) && trim((string) $typed[$code]) !== '') {
                $value = trim((string) $typed[$code]);
                $source = 'typed';
            } else {
                $map = $mapping[$code] ?? ['source' => '', 'fixed' => ''];
                $src = $map['source'];
                // The "Category Name" column always carries the category the SKU is exported under.
                if ($src === '' && (preg_match('/(^|[^a-z])category[ _.-]?name$/i', $code) === 1 || preg_match('/^category[ _.-]?name$/i', trim((string) ($f['label'] ?? ''))) === 1)) {
                    $src = 'category';
                }
                if ($src === 'fixed') {
                    $value = trim($map['fixed']);
                    $source = $value !== '' ? 'fixed' : 'empty';
                } elseif ($src === 'category') {
                    $value = (string) $category;
                    $source = $value !== '' ? 'category' : 'empty';
                } elseif ($src !== '' && array_key_exists($src, $master)) {
                    $value = trim((string) $master[$src]);
                    $source = $value !== '' ? 'master' : 'empty';
                    $numeric = in_array($src, self::NUMERIC_SOURCES, true);
                    // The sheet states the longest text a column takes ("Maximum Length:120", "cannot exceed 60 characters").
                    // A longer master text is cut at a word instead of being rejected by the marketplace.
                    $max = ($numeric || in_array($src, ['sku', 'variant_group', 'parent', 'upc', 'mpn', 'color', 'brand'], true))
                        ? 0
                        : self::maxLengthOf((string) ($f['description'] ?? ''));
                    if ($max > 0 && mb_strlen($value) > $max) {
                        $value = $this->clip($value, $max);
                    }
                }
            }

            $invalid = false;
            if ($value !== '' && ! empty($f['options'])) {
                $hit = $this->matchOption($f['options'], $value);
                if ($hit !== null) {
                    $value = $hit;
                } else {
                    $invalid = true;
                }
            }

            $out[$code] = [
                'value' => $applicable ? $value : '',
                'source' => $applicable ? $source : 'empty',
                'required' => $applicable && $flag === 'R',
                'applicable' => $applicable,
                'invalid' => $applicable && $invalid,
                'numeric' => $numeric,
            ];
        }

        return $out;
    }

    /**
     * Required columns that have no (valid) value.
     *
     * @param  array<string, mixed>  $tpl
     * @param  array<string, array<string, mixed>>  $resolved
     * @return list<string> column labels
     */
    public function missingLabels(array $tpl, array $resolved): array
    {
        $out = [];
        foreach ($tpl['fields'] as $f) {
            $r = $resolved[$f['code']] ?? null;
            if ($r && $r['required'] && ($r['value'] === '' || $r['invalid'])) {
                $out[] = (string) $f['label'].($r['invalid'] ? ' (not an allowed value)' : '');
            }
        }

        return $out;
    }

    /** @param  list<string>  $options */
    private function matchOption(array $options, string $value): ?string
    {
        $norm = static fn (string $s): string => strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $s));
        $want = $norm($value);
        foreach ($options as $o) {
            if ((string) $o === $value) {
                return (string) $o;
            }
        }
        foreach ($options as $o) {
            if ($want !== '' && $norm((string) $o) === $want) {
                return (string) $o;
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- category

    /**
     * Best category for a SKU: the one its siblings (same parent) already have, else the category whose path words
     * best match the product's title. Returns null when nothing matches well enough to suggest.
     *
     * @param  list<string>  $categories
     * @param  list<string>  $siblingCategories
     */
    public function suggestCategory(string $title, array $categories, array $siblingCategories = []): ?string
    {
        $counts = array_count_values(array_filter($siblingCategories, static fn ($c) => in_array($c, $categories, true)));
        if ($counts !== []) {
            arsort($counts);

            return (string) array_key_first($counts);
        }

        $stop = ['and', 'the', 'for', 'with', 'of', 'all', 'set', 'pcs', 'pc', 'pack', 'inch', 'new'];
        $tokens = static function (string $s) use ($stop): array {
            $words = preg_split('/[^a-z0-9]+/', strtolower($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $out = [];
            foreach ($words as $w) {
                $w = strlen($w) > 3 && str_ends_with($w, 's') ? substr($w, 0, -1) : $w;
                if (strlen($w) >= 3 && ! in_array($w, $stop, true)) {
                    $out[$w] = true;
                }
            }

            return array_keys($out);
        };
        $titleTokens = $tokens($title);
        if ($titleTokens === []) {
            return null;
        }

        $best = null;
        $bestScore = 0;
        foreach ($categories as $cat) {
            $parts = explode('/', $cat);
            $score = 0;
            foreach ($parts as $depth => $part) {
                $weight = $depth >= count($parts) - 2 ? 3 : 1; // the last two levels say what the product is
                foreach ($tokens($part) as $t) {
                    if (in_array($t, $titleTokens, true)) {
                        $score += $weight;
                    }
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $cat;
            }
        }

        return $bestScore >= 3 ? $best : null;
    }

    // ------------------------------------------------------------------ export

    /**
     * Writes the filled template and returns the path of the temporary .xlsx.
     *
     * @param  array<string, mixed>  $tpl
     * @param  list<array{sku: string, resolved: array<string, array<string, mixed>>}>  $rows
     */
    public function buildWorkbook(array $tpl, array $rows): string
    {
        $path = is_file((string) $tpl['file_path']) ? (string) $tpl['file_path'] : Storage::disk('local')->path((string) $tpl['file_path']);
        if (! is_file($path)) {
            throw new \RuntimeException('The uploaded template file is missing. Upload the template again.');
        }

        // The marketplace's own file is kept byte for byte and only the data rows are added to its Data sheet. Going through
        // a spreadsheet library rewrites the header cells (rich text, shared strings) and a marketplace importer such as
        // Mirakl then answers "XLSX header is invalid".
        try {
            return $this->patchTemplate($path, $tpl, $rows);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Marketplace export: direct template patch failed, using the library writer', ['error' => $e->getMessage()]);
        }

        return $this->buildWorkbookWithLibrary($path, $tpl, $rows);
    }

    /**
     * @param  array<string, mixed>  $tpl
     * @param  list<array{sku: string, resolved: array<string, array<string, mixed>>}>  $rows
     */
    private function patchTemplate(string $path, array $tpl, array $rows): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mexp_').'.xlsx';
        if (! copy($path, $tmp)) {
            throw new \RuntimeException('Could not copy the template.');
        }
        $zip = new \ZipArchive;
        if ($zip->open($tmp) !== true) {
            throw new \RuntimeException('Could not open the template as a zip.');
        }

        // Data sheet: workbook.xml name -> r:id -> workbook.xml.rels target.
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $rels = (string) $zip->getFromName('xl/_rels/workbook.xml.rels');
        $rid = null;
        if (preg_match_all('#<sheet\b[^>]*>#', $workbook, $sheets)) {
            foreach ($sheets[0] as $tag) {
                if (preg_match('#\bname="([^"]*)"#', $tag, $n) && html_entity_decode($n[1]) === (string) $tpl['data_sheet'] && preg_match('#\br:id="([^"]*)"#', $tag, $r)) {
                    $rid = $r[1];
                    break;
                }
            }
        }
        $target = null;
        if ($rid !== null && preg_match_all('#<Relationship\b[^>]*>#', $rels, $relTags)) {
            foreach ($relTags[0] as $tag) {
                if (preg_match('#\bId="'.preg_quote($rid, '#').'"#', $tag) && preg_match('#\bTarget="([^"]*)"#', $tag, $t)) {
                    $target = ltrim($t[1], '/');
                    break;
                }
            }
        }
        if ($target === null) {
            throw new \RuntimeException('Data sheet not found in the template.');
        }
        $name = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
        $xml = $zip->getFromName($name);
        if ($xml === false || ! str_contains($xml, '</sheetData>')) {
            throw new \RuntimeException('Data sheet XML not readable.');
        }

        // Column styles of the sheet (kept on every new cell, as Excel does when typing into the column).
        $style = [];
        if (preg_match_all('#<col\b[^>]*>#', $xml, $cols)) {
            foreach ($cols[0] as $tag) {
                if (preg_match('#\bmin="(\d+)"#', $tag, $a) && preg_match('#\bmax="(\d+)"#', $tag, $b) && preg_match('#\bstyle="(\d+)"#', $tag, $s)) {
                    for ($i = (int) $a[1]; $i <= min((int) $b[1], 1000); $i++) {
                        $style[$i] = $s[1];
                    }
                }
            }
        }

        $first = (int) $tpl['first_row'];

        // Only the columns of the categories being exported are kept: a column that is "not applicable" (NA) to every one
        // of the exported SKUs' categories is dropped from the sheet (header and all), so a Best Buy export of Instrument
        // Strings does not carry the 1,300 columns of every other category. $map: old column index => new column index.
        $map = $this->keptColumns($tpl, $rows);
        $prune = $map !== [];
        $toCol = static fn (int $index): string => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index);
        $lastCol = $prune ? $toCol(count($map)) : null;

        // Rows from the first data row on are replaced (a template normally has none); header rows lose the dropped columns.
        $remapCells = static function (string $rowXml) use ($map): string {
            $rowXml = preg_replace('#(<row\b[^>]*?)\sspans="[^"]*"#', '$1', $rowXml) ?? $rowXml;

            return preg_replace_callback(
                '#<c\b([^>]*?)\br="([A-Z]+)(\d+)"([^>]*?)(/>|>.*?</c>)#s',
                static function ($m) use ($map): string {
                    $idx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($m[2]);
                    if (! isset($map[$idx])) {
                        return '';
                    }

                    return '<c'.$m[1].'r="'.\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($map[$idx]).$m[3].'"'.$m[4].$m[5];
                },
                $rowXml
            ) ?? $rowXml;
        };
        $xml = preg_replace_callback(
            '#<row\b[^>]*\br="(\d+)"[^>]*?(?:/>|>.*?</row>)#s',
            static fn ($m) => (int) $m[1] >= $first ? '' : ($prune ? $remapCells($m[0]) : $m[0]),
            $xml
        ) ?? $xml;

        if ($prune) {
            // Column widths / styles of the kept columns, renumbered.
            $xml = preg_replace_callback('#<cols>(.*?)</cols>#s', static function ($m) use ($map): string {
                $new = [];
                if (preg_match_all('#<col\b[^>]*/?>#', $m[1], $tags)) {
                    foreach ($tags[0] as $tag) {
                        if (! preg_match('#\bmin="(\d+)"#', $tag, $a) || ! preg_match('#\bmax="(\d+)"#', $tag, $b)) {
                            continue;
                        }
                        $base = preg_replace('#\s(?:min|max)="\d+"#', '', $tag) ?? $tag;
                        for ($i = (int) $a[1]; $i <= min((int) $b[1], 16384); $i++) {
                            if (isset($map[$i])) {
                                $new[$map[$i]] = preg_replace('#^<col#', '<col min="'.$map[$i].'" max="'.$map[$i].'"', $base);
                            }
                        }
                    }
                }
                ksort($new);

                return '<cols>'.implode('', $new).'</cols>';
            }, $xml, 1) ?? $xml;

            // Drop-downs of the kept columns, renumbered; the sheet-wide formatting range ends at the new last column.
            $kept = 0;
            $xml = preg_replace_callback('#<dataValidation\b[^>]*?\bsqref="([^"]*)"[^>]*?(?:/>|>.*?</dataValidation>)#s', static function ($m) use ($map, &$kept): string {
                $ranges = [];
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $range) {
                    if (preg_match('/^([A-Z]+)(\d+)(?::([A-Z]+)(\d+))?$/', $range, $p) !== 1) {
                        continue;
                    }
                    $from = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($p[1]);
                    $to = isset($p[3]) && $p[3] !== '' ? \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($p[3]) : $from;
                    $cols = array_values(array_filter(range($from, min($to, $from + 2000)), static fn ($i) => isset($map[$i])));
                    if ($cols === []) {
                        continue;
                    }
                    $lo = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($map[$cols[0]]);
                    $hi = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($map[end($cols)]);
                    $ranges[] = isset($p[3]) && $p[3] !== '' ? $lo.$p[2].':'.$hi.$p[4] : $lo.$p[2];
                }
                if ($ranges === []) {
                    return '';
                }
                $kept++;

                return preg_replace('#\bsqref="[^"]*"#', 'sqref="'.implode(' ', $ranges).'"', $m[0], 1) ?? $m[0];
            }, $xml) ?? $xml;
            $xml = preg_replace('#<dataValidations\b[^>]*\bcount="\d+"#', '<dataValidations count="'.$kept.'"', $xml, 1) ?? $xml;
            $xml = preg_replace_callback('#(<conditionalFormatting\b[^>]*\bsqref=")([A-Z]+)(\d+):([A-Z]+)(\d+)(")#', static fn ($m) => $m[1].$m[2].$m[3].':'.$lastCol.$m[5].$m[6], $xml) ?? $xml;
        }

        $escape = static function (string $text): string {
            $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text) ?? $text;

            return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        $out = '';
        $line = $first;
        foreach ($rows as $row) {
            $cells = '';
            foreach ($tpl['fields'] as $f) {
                $r = $row['resolved'][$f['code']] ?? null;
                if (! $r || ! $r['applicable'] || $r['value'] === '') {
                    continue;
                }
                $idx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($f['col']);
                if ($prune && ! isset($map[$idx])) {
                    continue;
                }
                $col = $prune ? $toCol($map[$idx]) : $f['col'];
                $s = isset($style[$idx]) ? ' s="'.$style[$idx].'"' : '';
                if ($r['numeric'] && is_numeric($r['value'])) {
                    $cells .= '<c r="'.$col.$line.'"'.$s.'><v>'.(float) $r['value'].'</v></c>';
                } else {
                    $cells .= '<c r="'.$col.$line.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.$escape((string) $r['value']).'</t></is></c>';
                }
            }
            $out .= '<row r="'.$line.'">'.$cells.'</row>';
            $line++;
        }
        $xml = str_replace('</sheetData>', $out.'</sheetData>', $xml);
        $last = max($first, $line - 1);
        $xml = preg_replace_callback('#<dimension\b[^>]*\bref="([A-Z]+)(\d+):([A-Z]+)(\d+)"#', static fn ($m) => '<dimension ref="'.$m[1].$m[2].':'.($lastCol ?? $m[3]).max((int) $m[4], $last).'"', $xml, 1) ?? $xml;

        if (! $zip->addFromString($name, $xml) || ! $zip->close()) {
            throw new \RuntimeException('Could not write the export.');
        }

        return $tmp;
    }

    /**
     * Fallback: load and save the template with PhpSpreadsheet (required cells without a value are filled red).
     *
     * @param  array<string, mixed>  $tpl
     * @param  list<array{sku: string, resolved: array<string, array<string, mixed>>}>  $rows
     */
    private function buildWorkbookWithLibrary(string $path, array $tpl, array $rows): string
    {
        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName($tpl['data_sheet']) ?? $book->getSheet(0);
        $book->setActiveSheetIndex($book->getIndex($sheet));

        $line = (int) $tpl['first_row'];
        $red = 'FFFFC7CE';
        foreach ($rows as $row) {
            foreach ($tpl['fields'] as $f) {
                $cell = $f['col'].$line;
                $r = $row['resolved'][$f['code']] ?? null;
                if (! $r || ! $r['applicable']) {
                    continue;
                }
                if ($r['value'] !== '') {
                    if ($r['numeric'] && is_numeric($r['value'])) {
                        $sheet->setCellValueExplicit($cell, (float) $r['value'], DataType::TYPE_NUMERIC);
                    } else {
                        $sheet->setCellValueExplicit($cell, $r['value'], DataType::TYPE_STRING);
                    }
                }
                if ($r['required'] && ($r['value'] === '' || $r['invalid'])) {
                    $sheet->getStyle($cell)->getFill()->setFillType('solid')->getStartColor()->setARGB($red);
                }
            }
            $line++;
        }

        // Drop the columns that do not belong to the exported categories (highest first so the letters stay valid).
        $map = $this->keptColumns($tpl, $rows);
        if ($map !== []) {
            $drop = [];
            foreach ($tpl['fields'] as $f) {
                $idx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($f['col']);
                if (! isset($map[$idx])) {
                    $drop[] = $idx;
                }
            }
            rsort($drop);
            foreach ($drop as $idx) {
                $sheet->removeColumnByIndex($idx);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'mexp_').'.xlsx';
        IOFactory::createWriter($book, 'Xlsx')->save($tmp);
        $book->disconnectWorksheets();

        return $tmp;
    }

    /**
     * Columns to keep in the export: every field that applies (required, recommended or optional) to the category of at
     * least one exported SKU. Returns old column index => new (consecutive) column index, or [] to keep every column.
     *
     * @param  array<string, mixed>  $tpl
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, int>
     */
    private function keptColumns(array $tpl, array $rows): array
    {
        $applies = [];
        foreach ($rows as $row) {
            foreach ($row['resolved'] ?? [] as $code => $r) {
                if (! empty($r['applicable'])) {
                    $applies[$code] = true;
                }
            }
        }
        if ($applies === []) {
            return [];
        }

        $map = [];
        $n = 0;
        foreach ($tpl['fields'] as $f) {
            if (isset($applies[$f['code']])) {
                $map[\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($f['col'])] = ++$n;
            }
        }
        if (count($map) === count($tpl['fields'])) {
            return [];
        }

        return $map;
    }

    // ----------------------------------------------------------------- helpers

    private function plainText(string $html): string
    {
        $text = preg_replace('#<\s*(br|/p|/div|/li|/h[1-6])\s*/?>#i', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function clip(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " \t,;-");
    }

    private function number(mixed $value): string
    {
        $v = trim((string) $value);
        if ($v === '' || ! is_numeric($v) || (float) $v <= 0) {
            return '';
        }

        return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    }
}
