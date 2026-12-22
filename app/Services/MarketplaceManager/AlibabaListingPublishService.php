<?php

namespace App\Services\MarketplaceManager;

use App\Models\AlibabaMetric;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\AlibabaApiService;
use App\Support\Marketplace\AlibabaProductSchema;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\LmpStdPrice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Add Missing L SKUs to Alibaba by cloning a listed sibling's product schema
 * (category and required attributes stay) and setting this SKU's title and Std Prc.
 */
class AlibabaListingPublishService
{
    public function __construct(private AlibabaApiService $api)
    {
    }

    /**
     * @param  list<string>  $skus
     * @param  array<string, mixed>  $overrides
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    public function publishSkus(
        array $skus,
        bool $expandSiblings = true,
        string $mode = 'variation',
        string $parentHint = '',
        ?int $categoryId = null,
        array $overrides = []
    ): array {
        $skus = $this->uniqueSkus($skus);
        if ($skus === []) {
            return ['success' => false, 'message' => 'SKU is required.'];
        }
        if (! $this->api->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Alibaba API credentials missing. Set ALIBABA_APP_KEY, ALIBABA_APP_SECRET, and ALIBABA_ACCESS_TOKEN.',
            ];
        }

        $mode = strtolower(trim($mode)) === 'single' ? 'single' : 'variation';
        if ($expandSiblings && $mode === 'variation') {
            $skus = $this->expandMissingSiblings($skus);
        }
        if (count($skus) > 1) {
            return $this->publishEach($skus, $parentHint, $categoryId, $overrides);
        }

        return $this->publishOne($skus[0], $parentHint, $categoryId, $overrides);
    }

    /**
     * @param  list<string>  $skus
     * @param  array<string, mixed>  $overrides
     * @return array{success: bool, message: string, goods_id?: string|null, skus?: list<string>}
     */
    private function publishEach(array $skus, string $parentHint, ?int $categoryId, array $overrides): array
    {
        $ok = [];
        $fail = [];
        $listed = [];
        $missing = [];
        $note = '';
        $lastId = null;
        foreach ($skus as $sku) {
            $one = $this->publishOne($sku, $parentHint, $categoryId, strcasecmp($sku, $skus[0]) === 0 ? $overrides : []);
            if ($one['success'] ?? false) {
                $ok[] = $one['message'] ?? ('Added '.$sku);
                foreach ($one['skus'] ?? [$sku] as $listedSku) {
                    $listed[] = $listedSku;
                }
                if (! empty($one['goods_id'])) {
                    $lastId = $one['goods_id'];
                }
            } else {
                $fail[] = $sku.': '.($one['message'] ?? 'Alibaba add failed');
                foreach ((array) ($one['missing_attributes'] ?? []) as $ask) {
                    $missing[] = $ask;
                }
                if ($note === '' && ! empty($one['attribute_note'])) {
                    $note = (string) $one['attribute_note'];
                }
            }
        }

        if ($ok === [] && $missing !== []) {
            return [
                'success' => false,
                'message' => 'Alibaba needs one more detail before this can be published.',
                'missing_attributes' => $missing,
                'attribute_save_url' => url('/listing-alibaba-attributes/save'),
                'attribute_note' => $note !== '' ? $note : self::TEMPLATE_NOTE,
            ];
        }

        return [
            'success' => $fail === [],
            'message' => trim(implode(' ', $ok).($fail !== [] ? ' '.implode(' ', $fail) : '')),
            'goods_id' => $lastId,
            'sku_id' => $lastId,
            'skus' => array_values(array_unique($listed)),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    private function publishOne(string $sku, string $parentHint, ?int $categoryId, array $overrides): array
    {
        $sku = trim($sku);
        if ($sku === '' || stripos($sku, 'PARENT') !== false) {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $existingId = $this->listedProductId($sku);
        if ($existingId !== '') {
            return [
                'success' => true,
                'message' => $sku.' is already on Alibaba (product '.$existingId.').',
                'goods_id' => $existingId,
                'sku_id' => $existingId,
                'skus' => [$sku],
            ];
        }

        $product = $this->findProduct($sku);
        if (! $product) {
            return ['success' => false, 'message' => $sku.' was not found in CP Master.'];
        }

        $title = trim((string) ($overrides['title'] ?? ''));
        if ($title === '') {
            $title = $this->resolveTitle($product, $sku);
        }
        $title = mb_substr($title, 0, 128);
        if ($title === '') {
            return ['success' => false, 'message' => $sku.': title is missing on CP Master.'];
        }

        // The price typed on the draft wins; otherwise the LMP Overall Std Prc.
        $price = isset($overrides['price']) && (float) $overrides['price'] > 0 ? (float) $overrides['price'] : LmpStdPrice::forSku($sku);
        if ($price === null || $price <= 0) {
            return ['success' => false, 'message' => $sku.': set Std Prc on LMP Overall before adding it to Alibaba.'];
        }

        $templateId = $this->templateProductId($product, $sku, $parentHint);
        // No listed sibling to copy: the product the user picked in the "missing details" window.
        $savedTemplate = '';
        if ($templateId === '') {
            $savedTemplate = self::savedTemplate($sku);
            $templateId = $savedTemplate;
        }
        $schema = ['success' => false, 'message' => ''];
        $catId = $categoryId !== null && $categoryId > 0 ? (string) $categoryId : '';
        if ($templateId !== '') {
            $info = $this->api->getProductInfo($templateId);
            $productData = is_array($info['data'] ?? null) ? $info['data'] : [];
            $fromProduct = AlibabaProductSchema::categoryIdFromProduct($productData);
            if ($fromProduct !== '') {
                $catId = $fromProduct;
            }
            $schema = $this->api->productSchemaXml($templateId);
        }
        if (empty($schema['success']) && $catId !== '') {
            $schema = $this->api->renderCategorySchema($catId);
            if (empty($schema['success'])) {
                // Alibaba's category-schema "render" call answers "The specified API Path is invalid" for this app.
                // A category the account already sells in has live products, and a live product's schema is the same
                // template: clone that one instead.
                $renderMessage = (string) ($schema['message'] ?? '');
                $sameCategoryId = $this->listedProductInCategory($catId);
                $cloneMessage = '';
                if ($sameCategoryId !== '') {
                    $schema = $this->api->productSchemaXml($sameCategoryId);
                    if (! empty($schema['success'])) {
                        $templateId = $sameCategoryId;
                    } else {
                        $cloneMessage = ' Copying live product '.$sameCategoryId.' (same category) also failed: '.(string) ($schema['message'] ?? '');
                    }
                }
                if (empty($schema['success'])) {
                    $schema['message'] = $renderMessage.($sameCategoryId === ''
                        ? ' (No product of your account in category '.$catId.' could be found to copy; run "php artisan alibaba:category-ids --limit=200" once, then try again.)'
                        : $cloneMessage);
                    Log::warning('Alibaba publish: no schema for category', ['cat_id' => $catId, 'same_category_product' => $sameCategoryId, 'render' => $renderMessage, 'clone' => $cloneMessage]);
                }
            }
        }
        if ($catId === '' ) {
            return [
                'success' => false,
                'message' => $sku.': no listed Alibaba product in this parent to copy. List one SKU from this parent on Alibaba first, or enter an Alibaba category id.',
            ];
        }
        if (empty($schema['success']) || trim((string) ($schema['xml'] ?? '')) === '') {
            // Alibaba will not give a category's empty form (it asks for a product_id). Ask for a live product to
            // copy instead of failing; a product that was picked and still did not work is dropped.
            if ($savedTemplate !== '') {
                self::forgetTemplate($sku);
            }

            return [
                'success' => false,
                'message' => $sku.': '.((string) ($schema['message'] ?? 'Alibaba schema could not be loaded.')),
            ] + ($savedTemplate === '' ? $this->templateAsk($sku, $catId, (string) ($schema['message'] ?? '')) : []);
        }

        // The SKU's own description and photos (draft values first, then the masters), so the new product does not
        // keep the copied sibling's description and images.
        $images = is_array($overrides['images'] ?? null) ? array_values(array_filter(array_map(static fn ($u) => trim((string) $u), $overrides['images']))) : [];
        if ($images === []) {
            $images = $this->productImages($product, $sku);
        }
        $description = trim((string) ($overrides['description'] ?? ''));
        if ($description === '') {
            // The Description Master text first (what the team wrote for this SKU), then the product master columns.
            $master = $this->descriptionMaster($sku);
            $description = $master !== '' ? (preg_match('/<[^>]+>/', $master) === 1 ? $master : nl2br(e($master), false)) : '';
        }
        if ($description === '') {
            $description = $this->resolveDescription($product, $title);
        }
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);
        $quantity = (int) ($shopify->available_to_sell ?? $shopify->inv ?? 0);
        // Attribute fields found by their label on the category form.
        $labelValues = [
            '/^place of origin$/' => ['value' => 'China', 'complex' => true],
            '/^brand( name)?$/' => ['value' => '5 Core', 'complex' => true],
            '/^model( number)?$/' => ['value' => $sku, 'complex' => true],
            '/^(unit price|price|fob price)( \(.*\))?$/' => ['value' => number_format($price, 2, '.', '')],
            '/^(inventory|stock|stock quantity|available stock|quantity in stock|inventory quantity)$/' => ['value' => $quantity > 0 ? (string) $quantity : ''],
            '/^(detailed description|product description|description)$/' => ['value' => $description],
        ];
        // A new product's photos must be Alibaba photo bank files (file id), not links: upload them first.
        $assets = [];
        $uploadNote = '';
        foreach (array_slice($images, 0, 6) as $imageUrl) {
            $up = $this->api->uploadPhotobankImage($imageUrl);
            if (! empty($up['success'])) {
                $assets[] = ['file_id' => (string) $up['file_id'], 'url' => (string) ($up['url'] ?? '')];
                continue;
            }
            $uploadNote = (string) ($up['message'] ?? 'photo upload failed');
            Log::warning('Alibaba photo upload skipped', ['sku' => $sku, 'image' => mb_substr($imageUrl, 0, 200), 'message' => $uploadNote]);
            if ($assets === []) {
                break;
            }
        }
        $xml = AlibabaProductSchema::rewrite(
            (string) $schema['xml'],
            $title,
            $sku,
            number_format($price, 2, '.', ''),
            $description !== '' ? $description : null,
            $images,
            self::savedFieldValues($sku, $catId),
            $assets,
            $labelValues
        );

        if (! self::$formLogged) {
            self::$formLogged = true;
            Log::info('Alibaba category form fields', ['cat_id' => $catId, 'fields' => AlibabaProductSchema::formOutline($xml)]);
        }
        // Required attributes nothing answered (Type, Material ...): ask once (twice at most), keep the answers per category.
        $blank = AlibabaProductSchema::requiredBlankFields($xml);
        $asksKey = 'alibaba.attrs.asks.v1:'.strtoupper($sku);
        if ($blank !== [] && (int) \Illuminate\Support\Facades\Cache::get($asksKey, 0) < 2) {
            \Illuminate\Support\Facades\Cache::put($asksKey, (int) \Illuminate\Support\Facades\Cache::get($asksKey, 0) + 1, now()->addHours(12));

            return [
                'success' => false,
                'message' => $sku.': Alibaba needs '.count($blank).' more required detail(s) for this category: '.implode(', ', array_map(static fn ($b) => $b['name'], $blank)).'.',
            ] + $this->attributeAsks($sku, $catId, $blank);
        }
        $added = $this->api->addProductSchema($catId, $xml);
        if (empty($added['success']) || trim((string) ($added['product_id'] ?? '')) === '') {
            Log::warning('Alibaba listing add failed', [
                'sku' => $sku,
                'cat_id' => $catId,
                'template' => $templateId,
                'message' => $added['message'] ?? '',
            ]);

            $addMessage = (string) ($added['message'] ?? 'Alibaba did not create the product.');
            if (stripos($addMessage, 'IMAGE') !== false || stripos($addMessage, 'scImages') !== false) {
                $outline = AlibabaProductSchema::fieldOutline((string) $schema['xml'], 'scImages');
                $addMessage .= ' [photos: '.($assets !== [] ? count($assets).' uploaded to the photo bank' : 'none uploaded'.($uploadNote !== '' ? ' ('.$uploadNote.')' : ''))
                    .($outline !== '' ? '; form field '.$outline : '').']';
            }

            // Fields Alibaba names as required but missing: ask for them, keep the answers, publish again.
            return [
                'success' => false,
                'message' => $sku.': '.$addMessage,
            ] + $this->fieldAsks($sku, $catId, (string) $schema['xml'], $addMessage);
        }

        $productId = trim((string) $added['product_id']);
        $this->persistListed($sku, $productId, $title, $price);
        $this->forgetListingCaches();

        $copied = $templateId !== '' ? ' Copied the category from listed product '.$templateId.'.' : '';

        return [
            'success' => true,
            'message' => 'Added '.$sku.' to Alibaba (product '.$productId.').'.$copied,
            'goods_id' => $productId,
            'sku_id' => $productId,
            'skus' => [$sku],
        ];
    }

    private const TEMPLATE_NOTE = 'Alibaba does not hand out the empty form of a category (it asks for an existing product id). Pick a live Alibaba product in the same kind of category: the new product copies its category and required fields, and this SKU\'s title, price, photos and description replace the copied ones. Your pick is kept for this SKU. For a brand-new category with no live product yet, add that first product once in the Alibaba.com seller panel; it then shows in this list.';

    private static function templateKey(string $sku): string
    {
        return 'alibaba.template.v1:'.strtoupper(trim($sku));
    }

    public static function rememberTemplate(string $sku, string $productId): void
    {
        \Illuminate\Support\Facades\Cache::forever(self::templateKey($sku), trim($productId));
    }

    public static function savedTemplate(string $sku): string
    {
        return trim((string) \Illuminate\Support\Facades\Cache::get(self::templateKey($sku), ''));
    }

    public static function forgetTemplate(string $sku): void
    {
        \Illuminate\Support\Facades\Cache::forget(self::templateKey($sku));
    }

    /**
     * The "missing details" question for a SKU Alibaba cannot build a form for: which live product to copy.
     *
     * @return array<string, mixed>
     */
    /** Fields that belong to one SKU: never kept for the whole category. */
    private const SKU_FIELDS = ['productTitle', 'subject', 'productName', 'scImages', 'productKeywords', 'productDescription', 'description'];

    /**
     * Values typed in the window for the required fields (field id => value): for the SKU, and for the category too
     * (except what is specific to one SKU), so the next SKU of the category does not ask again.
     *
     * @param  array<string, string>  $values
     */
    public static function rememberFieldValues(string $sku, array $values): void
    {
        $cache = \Illuminate\Support\Facades\Cache::class;
        $skuKey = 'alibaba.fields.sku.v1:'.strtoupper(trim($sku));
        $asked = $cache::get('alibaba.asked.v1:'.strtoupper(trim($sku)));
        $catId = is_array($asked) ? (string) ($asked['cat'] ?? '') : '';
        $own = $cache::get($skuKey, []);
        $cache::forever($skuKey, array_merge(is_array($own) ? $own : [], $values));
        if ($catId !== '') {
            $shared = array_diff_key($values, array_flip(self::SKU_FIELDS));
            if ($shared !== []) {
                $catKey = 'alibaba.fields.cat.v1:'.$catId;
                $old = $cache::get($catKey, []);
                $cache::forever($catKey, array_merge(is_array($old) ? $old : [], $shared));
            }
        }
    }

    /** @return array<string, string> */
    public static function savedFieldValues(string $sku, string $catId): array
    {
        $cache = \Illuminate\Support\Facades\Cache::class;
        $cat = $catId !== '' ? $cache::get('alibaba.fields.cat.v1:'.$catId, []) : [];
        $own = $cache::get('alibaba.fields.sku.v1:'.strtoupper(trim($sku)), []);

        return array_merge(is_array($cat) ? $cat : [], is_array($own) ? $own : []);
    }

    /**
     * The "missing details" questions for the fields Alibaba's add error names as required but missing.
     *
     * @return array<string, mixed>
     */
    private function fieldAsks(string $sku, string $catId, string $xml, string $message): array
    {
        $missing = AlibabaProductSchema::missingFieldsFromError($message);
        if ($missing === []) {
            return [];
        }
        $known = [
            'productTitle' => 'Product title',
            'scImages' => 'Product images (image URLs, comma separated)',
            'productKeywords' => 'Product keywords (comma separated)',
            'priceUnit' => 'Price unit',
        ];
        $asks = [];
        $asked = [];
        foreach ($missing as $id => $zh) {
            $info = AlibabaProductSchema::fieldInfo($xml, (string) $id);
            $label = $known[$id] ?? '';
            if ($label === '') {
                $label = (string) ($info['name'] ?? '');
            }
            if ($label === '') {
                $label = (string) $id;
            }
            $options = (array) ($info['options'] ?? []);
            $asks[] = [
                'sku' => $sku,
                'name' => $label.' ['.$id.']',
                'sensitive' => true,
                'control' => ($options !== [] && ($info['type'] ?? '') !== 'multicheck') ? 'select' : 'text',
                'options' => $options,
                'hint' => 'Required by Alibaba for category '.$catId.($zh !== '' ? ' ('.$zh.')' : '').'.',
                'unit' => '',
            ];
            $asked[(string) $id] = $label;
        }
        \Illuminate\Support\Facades\Cache::put('alibaba.asked.v1:'.strtoupper(trim($sku)), ['cat' => $catId, 'fields' => $asked], now()->addHours(12));

        return [
            'missing_attributes' => $asks,
            'attribute_save_url' => url('/listing-alibaba-attributes/save'),
            'attribute_note' => 'Alibaba requires these fields for this category. Fill them once: they are kept (for every SKU you list in this category, where it makes sense) and the listing is published again.',
        ];
    }

    private static bool $formLogged = false;

    /**
     * Questions for required attribute fields of the category form that nothing in the masters answers.
     *
     * @param  list<array{id: string, name: string, type: string, options: list<array{value: string, label: string}>}>  $blank
     * @return array<string, mixed>
     */
    private function attributeAsks(string $sku, string $catId, array $blank): array
    {
        $asks = [];
        $asked = [];
        foreach ($blank as $b) {
            $options = (array) $b['options'];
            $asks[] = [
                'sku' => $sku,
                'name' => $b['name'].' ['.$b['id'].']',
                'sensitive' => true,
                'control' => ($options !== [] && $b['type'] !== 'multicheck') ? 'select' : 'text',
                'options' => $options,
                'hint' => 'Required by Alibaba for category '.$catId.'.',
                'unit' => '',
            ];
            $asked[(string) $b['id']] = (string) $b['name'];
        }
        \Illuminate\Support\Facades\Cache::put('alibaba.asked.v1:'.strtoupper(trim($sku)), ['cat' => $catId, 'fields' => $asked], now()->addHours(12));

        return [
            'missing_attributes' => $asks,
            'attribute_save_url' => url('/listing-alibaba-attributes/save'),
            'attribute_note' => 'Alibaba needs these product details for this category (Place of Origin, Brand, Model Number, price, stock and description are filled from your masters). Fill them once: they are kept for every SKU of this category and the listing is published again.',
        ];
    }

    private function descriptionMaster(string $sku): string
    {
        try {
            $tables = array_values(array_unique(array_merge(
                ['alibaba_metrics'],
                array_values(\App\Services\Support\ProductMasterMarketplaceMaps::descriptionTableMap())
            )));
            foreach ($tables as $table) {
                if (! \Illuminate\Support\Facades\Schema::hasTable($table)
                    || ! \Illuminate\Support\Facades\Schema::hasColumn($table, 'description_master')
                    || ! \Illuminate\Support\Facades\Schema::hasColumn($table, 'sku')) {
                    continue;
                }
                $text = trim((string) \Illuminate\Support\Facades\DB::table($table)
                    ->whereRaw('UPPER(TRIM(REPLACE(sku, ?, ?))) = ?', ["\u{00a0}", ' ', strtoupper(trim($sku))])
                    ->whereNotNull('description_master')
                    ->where('description_master', '!=', '')
                    ->value('description_master'));
                if ($text !== '') {
                    return $text;
                }
            }
        } catch (\Throwable) {
            // fall back to the product master columns
        }

        return '';
    }

    private function templateAsk(string $sku, string $catId, string $reason = ''): array
    {
        $options = [];
        try {
            if (Schema::hasTable('alibaba_metrics')) {
                $rows = AlibabaMetric::query()
                    ->whereNotNull('product_id')->where('product_id', '!=', '')
                    ->orderBy('product_name')
                    ->limit(300)
                    ->get(['sku', 'product_id', 'product_name']);
                foreach ($rows as $row) {
                    $id = trim((string) $row->product_id);
                    if (! ctype_digit($id) || strlen($id) < 6) {
                        continue;
                    }
                    $name = trim((string) ($row->product_name ?? ''));
                    $rowSku = trim((string) $row->sku);
                    $options[$id] = [
                        'value' => $id,
                        'label' => ($name !== '' ? mb_substr($name, 0, 70) : $rowSku).' ('.$rowSku.') - '.$id,
                    ];
                }
            }
        } catch (\Throwable) {
            $options = [];
        }

        return [
            'missing_attributes' => [[
                'sku' => $sku,
                'name' => 'Alibaba product to copy',
                'sensitive' => true,
                'control' => $options !== [] ? 'select' : 'text',
                'options' => array_values($options),
                'hint' => 'A live Alibaba product in the same category'.($catId !== '' ? ' ('.$catId.')' : '').'. Alibaba needs its product id as the starting form.'.($reason !== '' ? ' Alibaba said: '.mb_substr($reason, 0, 300) : ''),
                'unit' => '',
            ]],
            'attribute_save_url' => url('/listing-alibaba-attributes/save'),
            'attribute_note' => self::TEMPLATE_NOTE,
        ];
    }

    /**
     * A listed Alibaba product of this account that sits in the given category (its schema is cloned for a new
     * SKU). The category -> product map is filled by `php artisan alibaba:category-ids`; if the category is not in it
     * yet, a few listed products are read now.
     */
    private function listedProductInCategory(string $catId): string
    {
        $cacheKey = 'alibaba.catid_to_product.v1';
        $map = \Illuminate\Support\Facades\Cache::get($cacheKey, []);
        $map = is_array($map) ? $map : [];
        if (! empty($map[$catId])) {
            return (string) $map[$catId];
        }

        try {
            $seen = array_flip(array_values(array_filter($map, 'is_string')));
            $deadline = microtime(true) + 35;
            $rows = AlibabaMetric::query()
                ->whereNotNull('product_id')->where('product_id', '!=', '')
                ->orderByDesc('id')
                ->limit(60)
                ->pluck('product_id');
            foreach ($rows as $productId) {
                $productId = trim((string) $productId);
                if ($productId === '' || isset($seen[$productId])) {
                    continue;
                }
                if (microtime(true) > $deadline) {
                    break;
                }
                $info = $this->api->getProductInfo($productId);
                $data = is_array($info['data'] ?? null) ? $info['data'] : [];
                $id = AlibabaProductSchema::categoryIdFromProduct($data);
                if ($id !== '' && empty($map[$id])) {
                    $map[$id] = $productId;
                }
                if ($id === $catId) {
                    break;
                }
            }
            \Illuminate\Support\Facades\Cache::put($cacheKey, $map, now()->addDays(14));
        } catch (\Throwable $e) {
            // fall through
        }

        return (string) ($map[$catId] ?? '');
    }

    /**
     * Category of a listed SKU of the same parent (the one a new SKU is copied from), for the category box.
     *
     * @return array{id?: string, path?: string, name?: string}
     */
    public function suggestCategoryForSku(string $sku): array
    {
        try {
            $product = $this->findProduct($sku);
            if (! $product || ! $this->api->isConfigured()) {
                return [];
            }
            $templateId = $this->templateProductId($product, $sku, '');
            if ($templateId === '') {
                return [];
            }
            $info = $this->api->getProductInfo($templateId);
            $data = is_array($info['data'] ?? null) ? $info['data'] : [];
            $id = AlibabaProductSchema::categoryIdFromProduct($data);
            if ($id === '') {
                return [];
            }
            $name = trim((string) ($data['categoryName'] ?? $data['category_name'] ?? ''));
            $path = ($name !== '' ? $name : 'Category '.$id).' (copied from listed product '.$templateId.')';

            return ['id' => $id, 'path' => $path, 'name' => $name !== '' ? $name : $path];
        } catch (\Throwable) {
            return [];
        }
    }

    private function persistListed(string $sku, string $productId, string $title, float $price): void
    {
        if (! Schema::hasTable('alibaba_metrics')) {
            return;
        }

        $row = AlibabaMetric::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
        if (! $row) {
            $row = new AlibabaMetric(['sku' => $sku]);
        }
        $row->sku = $sku;
        $row->product_id = $productId;
        $row->product_name = $title;
        $row->price = $price;
        $row->save();
    }

    private function forgetListingCaches(): void
    {
        try {
            ListingChannelCounts::refreshChannelOnMissingListingPage('alibaba');
            app(AlibabaLiveListingsService::class)->clearCache();
        } catch (\Throwable $e) {
            Log::warning('Alibaba listing cache refresh failed', ['error' => $e->getMessage()]);
        }
    }

    private function listedProductId(string $sku): string
    {
        if (! Schema::hasTable('alibaba_metrics')) {
            return '';
        }
        $row = AlibabaMetric::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
        $id = trim((string) ($row->product_id ?? ''));
        if ($id === '' || strcasecmp($id, $sku) === 0) {
            return '';
        }

        return $id;
    }

    private function templateProductId(ProductMaster $product, string $sku, string $parentHint): string
    {
        if (! Schema::hasTable('alibaba_metrics')) {
            return '';
        }
        $parent = trim($parentHint) !== '' ? trim($parentHint) : trim((string) ($product->parent ?? ''));
        if ($parent === '') {
            return '';
        }

        $siblingSkus = [];
        ProductMaster::query()
            ->whereNull('deleted_at')
            ->where('parent', $parent)
            ->get(['sku'])
            ->each(function ($row) use (&$siblingSkus, $sku) {
                $candidate = trim((string) $row->sku);
                if ($candidate !== '' && strcasecmp($candidate, $sku) !== 0 && stripos($candidate, 'PARENT') === false) {
                    $siblingSkus[strtoupper($candidate)] = true;
                }
            });
        if ($siblingSkus === []) {
            return '';
        }

        $match = AlibabaMetric::query()
            ->whereNotNull('product_id')
            ->where('product_id', '!=', '')
            ->get(['sku', 'product_id'])
            ->first(function ($row) use ($siblingSkus) {
                $norm = strtoupper(trim((string) $row->sku));
                $id = trim((string) $row->product_id);

                return $norm !== '' && isset($siblingSkus[$norm]) && $id !== '' && strcasecmp($id, (string) $row->sku) !== 0;
            });

        return $match ? trim((string) $match->product_id) : '';
    }

    /**
     * @param  list<string>  $seedSkus
     * @return list<string>
     */
    private function expandMissingSiblings(array $seedSkus): array
    {
        $out = [];
        foreach ($seedSkus as $sku) {
            $product = $this->findProduct($sku);
            $parent = trim((string) ($product->parent ?? ''));
            if ($parent === '') {
                $out[] = $sku;
                continue;
            }
            ProductMaster::query()
                ->whereNull('deleted_at')
                ->where('parent', $parent)
                ->orderBy('sku')
                ->get(['sku'])
                ->each(function ($row) use (&$out) {
                    $candidate = trim((string) $row->sku);
                    if ($candidate !== '' && stripos($candidate, 'PARENT') === false && $this->listedProductId($candidate) === '') {
                        $out[] = $candidate;
                    }
                });
        }

        return $this->uniqueSkus($out !== [] ? $out : $seedSkus);
    }

    private function findProduct(string $sku): ?ProductMaster
    {
        return ProductMaster::query()
            ->whereNull('deleted_at')
            ->where('sku', $sku)
            ->first()
            ?: ProductMaster::query()
                ->whereNull('deleted_at')
                ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                ->first();
    }

    /**
     * Description from the masters: variation content, then the HTML / text description columns, then the bullets.
     */
    private function resolveDescription(ProductMaster $product, string $title): string
    {
        $fromVariation = \App\Support\Marketplace\VariationListingContent::descriptionFor($product);
        if ($fromVariation !== null && trim($fromVariation) !== '') {
            return trim($fromVariation);
        }
        $html = trim((string) ($product->description_html ?? ''));
        if ($html !== '') {
            return $html;
        }
        foreach (['description_1500', 'description_1000', 'description_800', 'description_600', 'product_description'] as $col) {
            $text = trim((string) ($product->{$col} ?? ''));
            if ($text !== '') {
                return $text;
            }
        }
        $lines = [];
        for ($i = 1; $i <= 5; $i++) {
            $bullet = trim((string) ($product->{'bullet'.$i} ?? ''));
            if ($bullet !== '') {
                $lines[] = '- '.$bullet;
            }
        }

        return $lines !== [] ? $title."\n\n".implode("\n", $lines) : '';
    }

    /**
     * Photos of the SKU: color / variation images, else the Image Master slots of the SKU and its parent, else the
     * Shopify photo. Public https URLs only (Alibaba reads them itself); at most 6 main images.
     *
     * @return list<string>
     */
    private function productImages(ProductMaster $product, string $sku): array
    {
        try {
            if (\App\Support\Marketplace\VariationListingContent::active()) {
                return array_values(array_filter(\App\Support\Marketplace\ListingManagerAmazonHydrator::variationSkuImageUrls($sku, 6), fn ($u) => preg_match('#^https?://#i', (string) $u) === 1));
            }
            $color = \App\Support\Marketplace\ListingManagerAmazonHydrator::colorImageUrls($sku, trim((string) ($product->parent ?? '')), 6);
            if ($color !== []) {
                return array_slice(array_values(array_filter($color, fn ($u) => preg_match('#^https?://#i', (string) $u) === 1)), 0, 6);
            }
        } catch (\Throwable $e) {
            Log::warning('Alibaba listing images (color) failed', ['sku' => $sku, 'error' => $e->getMessage()]);
        }

        $urls = [];
        $push = function (?string $value) use (&$urls): void {
            $value = trim((string) $value);
            if ($value === '') {
                return;
            }
            if (str_starts_with($value, '//')) {
                $value = 'https:'.$value;
            } elseif (! preg_match('#^https?://#i', $value)) {
                $base = rtrim((string) config('app.url'), '/');
                if ($base === '') {
                    return;
                }
                $value = $base.'/'.ltrim($value, '/');
            }
            if (! in_array($value, $urls, true)) {
                $urls[] = $value;
            }
        };
        $gallery = function (ProductMaster $p) use ($push): void {
            $any = false;
            for ($i = 1; $i <= 20; $i++) {
                $v = trim((string) ($p->{'image'.$i} ?? ''));
                if ($v !== '') {
                    $any = true;
                    $push($v);
                }
            }
            if (! $any) {
                $push((string) ($p->main_image ?? ''));
            }
        };
        $gallery($product);
        $parentSku = trim((string) ($product->parent ?? ''));
        if ($parentSku !== '' && strcasecmp($parentSku, $sku) !== 0) {
            $parent = ProductMaster::query()->whereNull('deleted_at')->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($parentSku)])->first();
            if ($parent) {
                $gallery($parent);
            }
        }
        if ($urls === []) {
            $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);
            $push((string) ($shopify?->image_src ?? ''));
        }

        return array_slice($urls, 0, 6);
    }

    private function resolveTitle(ProductMaster $product, string $sku): string
    {
        $fromVariation = \App\Support\Marketplace\VariationListingContent::titleFor($product);
        if ($fromVariation !== null) {
            return $fromVariation;
        }
        foreach (['title80', 'title100', 'title150', 'title60'] as $field) {
            $title = trim((string) ($product->{$field} ?? ''));
            if ($title !== '') {
                return $title;
            }
        }
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);

        return trim((string) ($shopify->product_title ?? $shopify->title ?? $sku));
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function uniqueSkus(array $skus): array
    {
        $out = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $key = strtoupper($sku);
            if (! isset($out[$key])) {
                $out[$key] = $sku;
            }
        }

        return array_values($out);
    }
}
