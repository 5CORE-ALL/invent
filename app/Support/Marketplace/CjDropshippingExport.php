<?php

namespace App\Support\Marketplace;

use App\Models\CjdropshippingListingStatus;
use App\Models\ProductMaster;
use App\Services\Ai\AiJsonClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * "Create Product" import file of the CJ Dropshipping seller portal.
 *
 * The file is made from CJ's own template (resources/cj/cj-create-product-template.xlsx): its three header rows
 * (group names, column names, rules) are kept exactly as CJ gave them and the product rows start on row 4.
 * Every value follows the rule CJ prints under its column (limits, required fields, integer / 2 decimals, URL types).
 *
 * Title, description, photos, price, stock, weight and size come from our masters. What the masters can not know
 * (CJ category, HS code, declared names, material) is typed once per SKU in the export window and remembered.
 */
class CjDropshippingExport
{
    public const CHANNEL = 'cjdropshipping';

    private const PROFILE_KEY = 'cj_export';

    private const FIRST_DATA_ROW = 4;

    /** Values that are typed by hand per SKU and remembered for the next export. */
    public const PROFILE_FIELDS = ['category', 'hs_code', 'declared_cn', 'declared_en', 'material', 'attr_name', 'attr_value', 'self_pickup'];

    /** Everything the export window can change before the file is made. */
    public const EDITABLE = [
        'title', 'category', 'hs_code', 'declared_cn', 'declared_en', 'material', 'attr_name', 'attr_value',
        'price', 'self_pickup', 'declaration_price', 'inventory', 'weight_g', 'length_mm', 'width_mm', 'height_mm',
    ];

    public static function templatePath(): string
    {
        return resource_path('cj/cj-create-product-template.xlsx');
    }

    // ------------------------------------------------------------------ defaults shared by every SKU

    /** @return array<string, string> */
    public static function factoryDefaults(): array
    {
        return [
            'category' => '',
            'hs_code' => '',
            'material' => '',
            'shipping_template' => 'UPS US to PR/US | USPS US to US | GOFO US to PR/US | Fedex US to PR/US',
            'package' => 'Carton',
            'logistics_attribute' => 'Ordinary',
            'warehouse' => '5 Core Inc',
            'auto_list' => 'Enable',
        ];
    }

    private static function defaultsFile(): string
    {
        return storage_path('app/cj_export_defaults.json');
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        $saved = [];
        if (is_file(self::defaultsFile())) {
            $decoded = json_decode((string) @file_get_contents(self::defaultsFile()), true);
            $saved = is_array($decoded) ? $decoded : [];
        }
        $out = self::factoryDefaults();
        foreach ($out as $key => $_) {
            if (array_key_exists($key, $saved) && is_string($saved[$key])) {
                $out[$key] = trim($saved[$key]);
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $defaults */
    public static function saveDefaults(array $defaults): array
    {
        $clean = self::factoryDefaults();
        foreach ($clean as $key => $_) {
            if (array_key_exists($key, $defaults)) {
                $clean[$key] = trim((string) $defaults[$key]);
            }
        }
        @file_put_contents(self::defaultsFile(), json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $clean;
    }

    // ------------------------------------------------------------------ one row per SKU

    /**
     * Rows for the export window (masters + remembered CJ details), with the problems found in each.
     *
     * @param  list<string>  $skus
     * @param  array<string, array<string, mixed>>  $posted  values typed in the window, by SKU (they win over everything)
     * @param  array<string, string>|null  $defaults
     * @return list<array<string, mixed>>
     */
    public static function rows(array $skus, array $posted = [], ?array $defaults = null): array
    {
        $defaults ??= self::defaults();
        $skus = array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), $skus), static fn ($s) => $s !== '' && stripos($s, 'PARENT') === false)));
        if ($skus === []) {
            return [];
        }

        $master = [];
        foreach (MasterListingDetails::fetch($skus, false, false)['rows'] as $row) {
            $master[(string) $row['sku']] = $row;
        }
        $products = ProductMaster::query()->whereNull('deleted_at')->whereIn('sku', $skus)->get()
            ->keyBy(static fn ($p) => strtolower(trim((string) $p->sku)));
        $statuses = Schema::hasTable('cjdropshipping_listing_statuses')
            ? CjdropshippingListingStatus::query()->whereIn('sku', $skus)->get()->keyBy(static fn ($r) => strtolower(trim((string) $r->sku)))
            : collect();
        $cjPrices = [];
        if (Schema::hasTable('cj_sprices')) {
            foreach (DB::table('cj_sprices')->whereIn('sku', $skus)->get(['sku', 'sprice']) as $r) {
                $cjPrices[strtolower(trim((string) $r->sku))] = (float) $r->sprice;
            }
        }

        $out = [];
        foreach ($skus as $sku) {
            $key = strtolower($sku);
            $m = $master[$sku] ?? [];
            $product = $products->get($key);
            $status = $statuses->get($key);
            $value = $status && is_array($status->value) ? $status->value : [];
            $profile = is_array($value[self::PROFILE_KEY] ?? null) ? $value[self::PROFILE_KEY] : [];
            $in = $posted[$sku] ?? [];

            $images = self::images((string) ($m['images'] ?? ''));
            $variation = ['type' => '', 'name' => ''];
            try {
                $variation = ListingManagerFamily::attributesForSku($sku);
            } catch (\Throwable) {
            }

            $price = ($cjPrices[$key] ?? 0) > 0 ? $cjPrices[$key] : (float) ($m['price'] ?? 0);
            $weightKg = (float) ($m['weight_kg'] ?? 0);

            $auto = [
                'title' => self::titleFor($product, (string) ($m['title'] ?? '')),
                'category' => (string) ($profile['category'] ?? $defaults['category'] ?? ''),
                'hs_code' => (string) ($profile['hs_code'] ?? $defaults['hs_code'] ?? ''),
                'declared_cn' => (string) ($profile['declared_cn'] ?? ''),
                'declared_en' => (string) ($profile['declared_en'] ?? ''),
                'material' => (string) ($profile['material'] ?? $defaults['material'] ?? ''),
                'attr_name' => (string) ($profile['attr_name'] ?? (trim((string) ($variation['type'] ?? '')) ?: 'Color')),
                'attr_value' => (string) ($profile['attr_value'] ?? trim((string) ($variation['name'] ?? ''))),
                'price' => $price > 0 ? number_format($price, 2, '.', '') : '',
                'self_pickup' => (string) ($profile['self_pickup'] ?? ''),
                'declaration_price' => $price > 0 ? (string) max(1, (int) round($price)) : '',
                'inventory' => (string) min(99999, max(0, (int) ($m['inventory'] ?? 0))),
                'weight_g' => $weightKg > 0 ? (string) max(1, (int) round($weightKg * 1000)) : '',
                'length_mm' => self::mm($m['length_cm'] ?? ''),
                'width_mm' => self::mm($m['width_cm'] ?? ''),
                'height_mm' => self::mm($m['height_cm'] ?? ''),
            ];

            $row = ['sku' => $sku, 'parent' => (string) ($m['parent'] ?? ''), 'images' => $images, 'description_source' => (string) ($m['description'] ?? '')];
            foreach (self::EDITABLE as $field) {
                $row[$field] = array_key_exists($field, $in) ? trim((string) $in[$field]) : $auto[$field];
            }
            foreach (['shipping_template', 'package', 'logistics_attribute', 'warehouse', 'auto_list'] as $field) {
                $row[$field] = (string) ($defaults[$field] ?? '');
            }
            $row['listed_on_cj'] = (string) ($value['listed'] ?? '') === 'Listed';
            $row['problems'] = self::problems($row);
            $out[] = $row;
        }

        return $out;
    }

    /** Image links CJ accepts (http/https, jpg / jpeg / png / webp), in master order, de-duplicated. */
    private static function images(string $joined): array
    {
        $urls = [];
        foreach (preg_split('/,\s+(?=https?:)/i', $joined) ?: [] as $url) {
            $url = trim($url);
            if ($url !== '' && preg_match('#^https?://#i', $url) && preg_match('#\.(jpe?g|png|webp)(\?|$)#i', $url)) {
                $urls[] = $url;
            }
        }

        return array_values(array_unique($urls));
    }

    private static function mm(mixed $cm): string
    {
        $n = (float) $cm;

        return $n > 0 ? (string) max(1, (int) round($n * 10)) : '';
    }

    /** The longest Title Master title that fits CJ's 200 characters, else the one the masters loader gives. */
    private static function titleFor(?ProductMaster $product, string $fallback): string
    {
        if ($product) {
            foreach (['title100', 'title80', 'title150', 'title75', 'title60'] as $col) {
                $v = trim((string) ($product->getAttribute($col) ?? ''));
                if ($v !== '' && mb_strlen($v) <= 200) {
                    return $v;
                }
            }
        }

        return trim($fallback);
    }

    /**
     * Description cell: text, then the detail images after a "|" (CJ needs at least one image, 3000 characters max).
     * Photos after the first five (the carousel) are used; with fewer, the photos are repeated.
     *
     * @param  array<string, mixed>  $row
     */
    public static function descriptionCell(array $row): string
    {
        $images = (array) ($row['images'] ?? []);
        if ($images === []) {
            return '';
        }
        $detail = count($images) > 5 ? array_slice($images, 5, 8) : array_slice($images, 0, 3);
        $tail = ' | '.implode('|', $detail);

        $text = (string) ($row['description_source'] ?? '');
        $text = trim((string) preg_replace('/\s+/u', ' ', str_replace(['|', '｜'], '/', $text)));
        $room = 3000 - mb_strlen($tail);
        if (mb_strlen($text) > $room) {
            $cut = mb_substr($text, 0, $room);
            $space = mb_strrpos($cut, ' ');
            $text = rtrim($space !== false && $space > $room * 0.6 ? mb_substr($cut, 0, $space) : $cut);
        }

        return $text.$tail;
    }

    // ------------------------------------------------------------------ the template's rules

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    public static function problems(array $row): array
    {
        $p = [];
        $han = static fn (string $s): bool => preg_match('/\p{Han}/u', $s) === 1;
        $len = static fn (string $s): int => mb_strlen($s);
        $money = static fn (string $s): bool => preg_match('/^\d{1,5}(\.\d{1,2})?$/', $s) === 1 && (float) $s >= 0.01 && (float) $s <= 99999;
        $whole = static fn (string $s, int $min, int $max): bool => preg_match('/^\d+$/', $s) === 1 && (int) $s >= $min && (int) $s <= $max;

        $sku = (string) $row['sku'];
        if ($len($sku) > 30) {
            $p[] = 'SKU is longer than 30 characters (CJ limit)';
        }
        if ($han($sku)) {
            $p[] = 'SKU has Chinese characters';
        }
        if (trim((string) $row['category']) === '') {
            $p[] = 'Category is required (copy it from CJ\'s Category List)';
        }
        $title = (string) $row['title'];
        if ($title === '') {
            $p[] = 'Product name is empty (add a Title Master title)';
        } elseif ($len($title) > 200) {
            $p[] = 'Product name is over 200 characters';
        } elseif ($han($title)) {
            $p[] = 'Product name must not have Chinese characters';
        }
        if (count((array) $row['images']) === 0) {
            $p[] = 'No usable photo (needs a jpg / jpeg / png / webp link in Image Master)';
        }
        if (self::descriptionCell($row) === '' || trim((string) $row['description_source']) === '') {
            $p[] = 'Description is empty (add it in Description Master)';
        }
        $hs = (string) $row['hs_code'];
        if ($hs === '') {
            $p[] = 'HS code is required';
        } elseif (preg_match('/^\d{6,10}$/', $hs) !== 1) {
            $p[] = 'HS code must be 6-10 digits';
        }
        $cn = (string) $row['declared_cn'];
        if ($cn === '' || $len($cn) > 50) {
            $p[] = 'Declared name (Chinese) is required, 1-50 characters';
        }
        $en = (string) $row['declared_en'];
        if ($en === '' || $len($en) > 100) {
            $p[] = 'Declared name (English) is required, 1-100 characters';
        }
        foreach (['package' => 'Package', 'logistics_attribute' => 'Logistics attribute'] as $field => $label) {
            if (trim((string) $row[$field]) === '') {
                $p[] = $label.' is required (set it in the defaults)';
            }
        }
        if (trim((string) $row['material']) === '') {
            $p[] = 'Material is required';
        }
        $attrName = (string) $row['attr_name'];
        $attrValue = (string) $row['attr_value'];
        if ($attrName === '' || $len($attrName) > 30 || $han($attrName)) {
            $p[] = 'Sales attribute must be 1-30 characters, no Chinese (e.g. Color)';
        }
        if ($attrValue === '' || $len($attrValue) > 30 || $han($attrValue)) {
            $p[] = 'Attribute value must be 1-30 characters, no Chinese (e.g. Silver)';
        }
        if (! $money((string) $row['price'])) {
            $p[] = 'Commodity price must be 0.01-99999 with up to 2 decimals';
        }
        if ((string) $row['self_pickup'] !== '' && ! $money((string) $row['self_pickup'])) {
            $p[] = 'Self-pickup price must be 0.01-99999 with up to 2 decimals';
        }
        if (! $whole((string) $row['declaration_price'], 1, 99999)) {
            $p[] = 'Declaration price must be a whole number 1-99999';
        }
        if (! in_array((string) $row['auto_list'], ['Enable', 'Disable'], true)) {
            $p[] = 'Auto List must be Enable or Disable';
        }
        if (trim((string) $row['warehouse']) === '') {
            $p[] = 'Shipping warehouse is required, otherwise CJ does not list the SKU';
        }
        if (! $whole((string) $row['inventory'], 0, 99999)) {
            $p[] = 'Inventory must be a whole number 0-99999';
        }
        foreach (['weight_g' => 'Weight (g)', 'length_mm' => 'Length (mm)', 'width_mm' => 'Width (mm)', 'height_mm' => 'Height (mm)'] as $field => $label) {
            if (! $whole((string) $row[$field], 1, 99999)) {
                $p[] = $label.' must be a whole number 1-99999 (fill it in Dim/Wt Master)';
            }
        }

        return $p;
    }

    // ------------------------------------------------------------------ remembered per-SKU details

    /**
     * @param  array<string, array<string, mixed>>  $posted
     */
    public static function remember(array $posted): void
    {
        if (! Schema::hasTable('cjdropshipping_listing_statuses')) {
            return;
        }
        $service = app(SheetListingCatalogService::class);
        foreach ($posted as $sku => $fields) {
            $keep = [];
            foreach (self::PROFILE_FIELDS as $field) {
                if (array_key_exists($field, $fields)) {
                    $keep[$field] = trim((string) $fields[$field]);
                }
            }
            if ($keep === []) {
                continue;
            }
            // A cleared box removes the remembered value (saveProfile drops empty values; null clears the old one).
            foreach ($keep as $field => $v) {
                if ($v === '') {
                    $keep[$field] = null;
                }
            }
            try {
                $service->saveProfile(self::CHANNEL, (string) $sku, self::PROFILE_KEY, $keep);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('CJ export: could not remember details', ['sku' => $sku, 'error' => $e->getMessage()]);
            }
        }
    }

    // ------------------------------------------------------------------ the file

    /**
     * Fills a copy of CJ's template with the rows and saves it; returns the path of the new .xlsx.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function build(array $rows): string
    {
        $book = IOFactory::load(self::templatePath());
        $sheet = $book->getSheetByName('Create Product') ?? $book->getSheet(0);

        // Column letters come from CJ's own header row, so they follow the template if CJ moves a column.
        $col = [];
        $highestCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn(2));
        for ($i = 1; $i <= $highestCol; $i++) {
            $col[trim((string) $sheet->getCell([$i, 2])->getValue())] = $i;
        }

        // CJ's sample rows (row 4 down) are removed; headers, merged group titles and rules stay.
        $last = max($sheet->getHighestRow(), self::FIRST_DATA_ROW);
        for ($r = self::FIRST_DATA_ROW; $r <= $last; $r++) {
            for ($i = 1; $i <= $highestCol; $i++) {
                $sheet->getCell([$i, $r])->setValue(null);
            }
        }

        $put = static function (int $r, string $header, mixed $value, bool $number = false) use ($sheet, $col): void {
            if (! isset($col[$header]) || $value === '' || $value === null) {
                return;
            }
            $cell = $sheet->getCell([$col[$header], $r]);
            if ($number) {
                $cell->setValueExplicit((float) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
            } else {
                $cell->setValueExplicit((string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        };

        $r = self::FIRST_DATA_ROW;
        foreach ($rows as $row) {
            $images = (array) $row['images'];
            $put($r, 'Product Hierarchy', 'Single SKU Product');
            $put($r, 'Category', $row['category']);
            $put($r, 'SPU Item Number', $row['sku']);
            $put($r, 'Product Name', $row['title']);
            foreach (range(1, 5) as $n) {
                $put($r, 'Product Image '.$n, $images[$n - 1] ?? '');
            }
            $put($r, 'Description', self::descriptionCell($row));
            $put($r, 'HS Code', $row['hs_code']);
            $put($r, 'Declared Name (Chinese)', $row['declared_cn']);
            $put($r, 'Declared Name', $row['declared_en']);
            $put($r, 'Shipping Template', $row['shipping_template']);
            $put($r, 'Package', $row['package']);
            $put($r, 'Logistics attribute', $row['logistics_attribute']);
            $put($r, 'Material', $row['material']);
            $put($r, 'SKU Item Number', $row['sku']);
            $put($r, 'Sales Attribute/Specification 1', $row['attr_name']);
            $put($r, 'Attribute Value / Spec Value 1', $row['attr_value']);
            $put($r, 'SKU/Variant Image', $images[0] ?? '');
            $put($r, 'Commodity price ($)', round((float) $row['price'], 2), true);
            $put($r, 'Self-pickup Price ($)', $row['self_pickup'] !== '' ? round((float) $row['self_pickup'], 2) : '', true);
            $put($r, 'Declaration Price ($)', (int) $row['declaration_price'], true);
            $put($r, 'Auto List', $row['auto_list']);
            $put($r, 'Shipping Warehouse 1', $row['warehouse']);
            $put($r, 'Inventory 1', (int) $row['inventory'], true);
            $put($r, 'Weight(Packaging Included) (g)', (int) $row['weight_g'], true);
            $put($r, 'Length (mm)', (int) $row['length_mm'], true);
            $put($r, 'Width (mm)', (int) $row['width_mm'], true);
            $put($r, 'Height (mm)', (int) $row['height_mm'], true);
            $r++;
        }

        $book->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'cjx');
        $target = $path.'.xlsx';
        @unlink($path);
        IOFactory::createWriter($book, 'Xlsx')->save($target);
        $book->disconnectWorksheets();
        unset($book);

        return $target;
    }

    // ------------------------------------------------------------------ AI help for the typed fields

    /**
     * Suggests declared names (English + Chinese), HS code and material for rows that miss them.
     * The CJ category is not guessed: it must match CJ's own Category List exactly.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{items: array<string, array<string, string>>, error: string}
     */
    public static function suggest(array $rows): array
    {
        $items = [];
        $error = '';
        $system = 'You prepare customs data for a CJ Dropshipping product import. Reply with JSON only: '
            .'{"items":[{"sku":"","declared_en":"","declared_cn":"","hs_code":"","material":""}]}. '
            .'declared_en: the plain generic product name for customs (max 100 characters, English only, no brand, no marketing words). '
            .'declared_cn: the same name in Simplified Chinese (max 50 characters). '
            .'hs_code: the 10-digit Chinese customs HS code as listed on hsbianma.com. '
            .'material: only words from Fabric, Plastic, Leather, Metal, joined with " | " (for example "Metal | Plastic"); use the closest ones. '
            .'Keep the sku exactly as given. Answer for every sku.';

        foreach (array_chunk($rows, 12) as $chunk) {
            $list = [];
            foreach ($chunk as $row) {
                $list[] = ['sku' => $row['sku'], 'title' => $row['title'], 'description' => mb_substr((string) $row['description_source'], 0, 350)];
            }
            [$json, $err] = app(AiJsonClient::class)->ask($system, json_encode(['products' => $list], JSON_UNESCAPED_UNICODE), 3000);
            if (! is_array($json)) {
                $error = $err;

                continue;
            }
            foreach ((array) ($json['items'] ?? []) as $item) {
                $sku = trim((string) ($item['sku'] ?? ''));
                if ($sku === '') {
                    continue;
                }
                $items[$sku] = [
                    'declared_en' => mb_substr(trim((string) ($item['declared_en'] ?? '')), 0, 100),
                    'declared_cn' => mb_substr(trim((string) ($item['declared_cn'] ?? '')), 0, 50),
                    'hs_code' => preg_replace('/\D+/', '', (string) ($item['hs_code'] ?? '')) ?: '',
                    'material' => trim((string) ($item['material'] ?? '')),
                ];
            }
        }

        return ['items' => $items, 'error' => $items === [] ? ($error ?: 'AI returned nothing.') : ''];
    }
}
