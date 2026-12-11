<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\AmazonDatasheet;
use App\Models\Category;
use App\Models\Ebay2Metric;
use App\Models\Ebay3Metric;
use App\Models\EbayMetric;
use App\Models\FbaShipCalculation;
use App\Models\FbaTable;
use App\Models\InstructionsItemPkg;
use App\Models\ProductCategory;
use App\Models\ProductGroup;
use App\Models\ProductMaster;
use App\Models\QcImprovementReqBeforeItemPkg;
use App\Models\QcMastersEntry;
use App\Models\RfqForm;
use App\Models\Supplier;
use App\Models\ShippingMasterHistory;
use App\Models\ShippingSlabRateHistory;
use App\Models\ShopifySku;
use App\Models\BadgeData;
use App\Services\AmazonSpApiService;
use App\Services\ComboMultiLabelShipService;
use App\Services\LinkedSkuGroupService;
use App\Services\EbayApiService;
use App\Services\WalmartApiService;
use App\Support\Badges\ComplianceMasterBadgeCalculator;
use App\Support\OpenAiRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use SimpleXMLElement;

class CategoryController extends Controller
{
    /**
     * The /category.list page is a Tabulator: this renders the shell plus the data the modals need. The rows
     * themselves come from categoryListData().
     */
    public function categoryList(Request $request)
    {
        $allCategories = Category::query()->orderBy('name')->get(['id', 'name']);
        $mfrCategoryNames = ProductCategory::query()
            ->pluck('category_name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique(fn ($name) => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
        $usedCategoryNames = $allCategories
            ->mapWithKeys(fn ($c) => [mb_strtolower(trim((string) $c->name)) => (int) $c->id])
            ->all();

        return view('purchase-master.category.category_list', compact('allCategories', 'mfrCategoryNames', 'usedCategoryNames'));
    }

    /**
     * JSON rows for the Tabulator: one row per CP Master SKU / PARENT row of each category (the category
     * columns are repeated on every row), one row for a category with no SKUs, and - while the Parent /
     * SKU filters are used - the matching rows that are in no category. Filters: ?parent= ?sku= ?mfr=
     */
    public function categoryListData(Request $request)
    {
        $data = $this->buildCategoryList($request);
        $rows = [];

        foreach ($data['categories'] as $category) {
            $base = [
                'category_id' => (int) $category->id,
                'category_name' => (string) $category->name,
                'supplier_count' => (int) ($category->supplier_count ?? 0),
                'parents' => array_values($category->parents_list ?? []),
                'parents_autofilled' => (bool) ($category->parents_autofilled ?? false),
            ];
            $skus = $category->cp_master_skus ?? [];
            if ($skus === []) {
                $rows[] = $base + ['kind' => 'empty', 'key' => 'c'.$category->id, 'parent' => '', 'sku' => '', 'is_parent' => false, 'image' => null];
                continue;
            }
            foreach ($skus as $item) {
                $rows[] = $base + [
                    'kind' => 'sku',
                    'key' => 'c'.$category->id.'|'.$item['sku'],
                    'parent' => (string) $item['parent'],
                    'sku' => (string) $item['sku'],
                    'is_parent' => (bool) $item['is_parent'],
                    'image' => $item['image'] ?? null,
                ];
            }
        }

        foreach ($data['uncategorizedSkus'] as $item) {
            $rows[] = [
                'kind' => 'uncat',
                'key' => 'u|'.$item['sku'],
                'category_id' => 0,
                'category_name' => '',
                'supplier_count' => 0,
                'parents' => [],
                'parents_autofilled' => false,
                'parent' => (string) $item['parent'],
                'sku' => (string) $item['sku'],
                'is_parent' => (bool) $item['is_parent'],
                'image' => $item['image'] ?? null,
            ];
        }

        return response()->json($rows);
    }

    /**
     * JSON rows for the "Category - Supplier" tab on /category.list: ONE row per unique category (names
     * are compared case-insensitively, so a name that is saved twice is still one row) with the
     * suppliers linked to it. A supplier is linked to a category through suppliers.category_id.
     */
    public function categorySupplierData(Request $request)
    {
        $suppliersByCategoryId = [];
        Supplier::query()
            ->whereNotNull('category_id')
            ->where('category_id', '!=', '')
            ->get(['id', 'name', 'company', 'category_id'])
            ->each(function ($supplier) use (&$suppliersByCategoryId) {
                $label = trim((string) ($supplier->name ?? ''));
                if ($label === '') {
                    $label = trim((string) ($supplier->company ?? ''));
                }
                if ($label === '') {
                    $label = '#'.$supplier->id;
                }
                foreach ($this->supplierCategoryIds($supplier) as $categoryId) {
                    $suppliersByCategoryId[$categoryId][(int) $supplier->id] = ['id' => (int) $supplier->id, 'name' => $label];
                }
            });

        $rows = [];
        foreach (Category::query()->orderBy('name')->orderBy('id')->get(['id', 'name']) as $category) {
            $name = trim((string) $category->name);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            if (! isset($rows[$key])) {
                $rows[$key] = ['key' => $key, 'category_id' => (int) $category->id, 'category_ids' => [], 'category_name' => $name, 'suppliers' => []];
            }
            $rows[$key]['category_ids'][] = (int) $category->id;
            foreach ($suppliersByCategoryId[(int) $category->id] ?? [] as $supplierId => $supplier) {
                $rows[$key]['suppliers'][$supplierId] = $supplier;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $suppliers = array_values($row['suppliers']);
            usort($suppliers, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
            $row['suppliers'] = $suppliers;
            $row['supplier_count'] = count($suppliers);
            $out[] = $row;
        }

        return response()->json($out);
    }

    private function buildCategoryList(Request $request): array
    {
        $parentFilter = trim((string) $request->query('parent', ''));
        $skuFilter = trim((string) $request->query('sku', ''));
        $mfrFilter = trim((string) $request->query('mfr', ''));

        $categoriesQuery = Category::query();
        if ($mfrFilter !== '') {
            $categoriesQuery->where('name', 'like', $this->likeContains($mfrFilter));
        }
        if ($parentFilter !== '' || $skuFilter !== '') {
            $categoriesQuery->whereIn('id', $this->categoryIdsMatchingCpMasterFilters($parentFilter, $skuFilter));
        }

        // No paging: every matching category is shown on one page.
        $categories = $categoriesQuery->orderBy('id')->get();

        // For the searchable Category Name dropdown: the MFR categories known to CP Master (a category is
        // linked to SKUs by name), and the names already taken by categories on this page.
        $mfrCategoryNames = ProductCategory::query()
            ->pluck('category_name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique(fn ($name) => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
        $usedCategoryNames = Category::query()->get(['id', 'name'])
            ->mapWithKeys(fn ($c) => [mb_strtolower(trim((string) $c->name)) => (int) $c->id])
            ->all();
        // Every category (id + name), for the "add this SKU to a category" picker on uncategorised rows.
        $allCategories = Category::query()->orderBy('name')->get(['id', 'name']);
        $categoryIds = $categories->pluck('id')->all();

        // While searching by Parent / SKU, also list the matching CP Master rows that are not in any
        // category, so a search never says "not found" for a SKU that exists.
        $uncategorizedSkus = [];
        if (($parentFilter !== '' || $skuFilter !== '') && $mfrFilter === '') {
            $uncategorizedSkus = $this->uncategorizedSkus($parentFilter, $skuFilter);
        }

        if ($categoryIds === []) {
            return compact('categories', 'uncategorizedSkus');
        }

        $suppliers = Supplier::query()
            ->where(function ($query) use ($categoryIds) {
                foreach ($categoryIds as $categoryId) {
                    $query->orWhereRaw('FIND_IN_SET(?, REPLACE(category_id, " ", ""))', [$categoryId]);
                }
            })
            ->get(['id', 'name', 'category_id', 'sku', 'parent']);

        $suppliersByCategoryId = [];
        foreach ($suppliers as $supplier) {
            foreach (preg_split('/\s*,\s*/', (string) ($supplier->category_id ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $rawId) {
                $catId = (int) trim($rawId);
                if ($catId > 0) {
                    $suppliersByCategoryId[$catId][] = $supplier;
                }
            }
        }

        $linkedSkuContext = $this->buildCategoryLinkedSkuContext();
        $linkedSkuGroupService = app(LinkedSkuGroupService::class);
        $seedSkusByCategoryId = [];
        $allSeedSkus = [];

        foreach ($categories as $category) {
            $categorySuppliers = $suppliersByCategoryId[$category->id] ?? [];
            $category->supplier_count = count($categorySuppliers);
            $parents = [];
            $seeds = [];
            foreach ($categorySuppliers as $supplier) {
                foreach (preg_split('/\s*,\s*/', (string) ($supplier->parent ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $parent) {
                    $parent = trim($parent);
                    if ($parent !== '') {
                        $parents[$parent] = true;
                    }
                }

                foreach (preg_split('/\s*,\s*/', (string) ($supplier->sku ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                    $token = trim($token);
                    if ($token !== '') {
                        $seeds[$token] = true;
                    }
                }

                foreach ($this->rfqLinkedSkusForCategorySupplier($supplier, $linkedSkuContext) as $linkedSku) {
                    $seeds[$linkedSku] = true;
                }
            }

            $parentsList = array_keys($parents);
            sort($parentsList, SORT_NATURAL | SORT_FLAG_CASE);
            $category->parents_list = $parentsList;

            $seedList = array_keys($seeds);
            $seedSkusByCategoryId[$category->id] = $seedList;
            $allSeedSkus = array_merge($allSeedSkus, $seedList);
        }

        $allSeedSkus = array_values(array_unique(array_filter($allSeedSkus)));
        if ($allSeedSkus !== []) {
            $linkedSkuGroupService->prepareForSkus($allSeedSkus);
        }

        foreach ($categories as $category) {
            $merged = [];
            foreach ($seedSkusByCategoryId[$category->id] ?? [] as $seedSku) {
                foreach ($linkedSkuGroupService->groupContaining($seedSku) as $memberSku) {
                    $memberSku = trim((string) $memberSku);
                    if ($memberSku !== '') {
                        $merged[$memberSku] = true;
                    }
                }
            }

            $linkedList = array_keys($merged);
            sort($linkedList, SORT_NATURAL | SORT_FLAG_CASE);
            $category->linked_skus_list = $linkedList;
        }

        $this->attachCpMasterSkus($categories, $parentFilter, $skuFilter);

        return compact('categories', 'uncategorizedSkus');
    }

    /**
     * CP Master rows matching the Parent / SKU search that belong to no category on this page (no MFR
     * category, or an MFR category that has no matching category). A PARENT row whose child SKUs are in a
     * category is not repeated here, because it is already listed under that category.
     *
     * @return list<array{parent: string, sku: string, is_parent: bool, image: ?string}>
     */
    private function uncategorizedSkus(string $parentFilter, string $skuFilter): array
    {
        $products = ProductMaster::query()
            ->whereNotNull('sku')->where('sku', '!=', '')
            ->when($parentFilter !== '', fn ($q) => $q->where('parent', 'like', $this->likeContains($parentFilter)))
            ->when($skuFilter !== '', fn ($q) => $q->where('sku', 'like', $this->likeContains($skuFilter)))
            ->orderBy('sku')
            ->limit(1000)
            ->get(['sku', 'parent', 'category_id', 'mfr_category_ids']);
        if ($products->isEmpty()) {
            return [];
        }

        $categoryNameKeys = [];
        foreach (Category::query()->pluck('name') as $name) {
            $categoryNameKeys[mb_strtolower(trim((string) $name))] = true;
        }
        $mfrNameKeyById = [];
        foreach (ProductCategory::query()->get(['id', 'category_name']) as $mfrCategory) {
            $mfrNameKeyById[(int) $mfrCategory->id] = mb_strtolower(trim((string) $mfrCategory->category_name));
        }
        $inCategory = function ($product) use ($categoryNameKeys, $mfrNameKeyById): bool {
            foreach ($this->normalizeProductCategoryIds($product->mfr_category_ids, $product->category_id) as $mfrId) {
                if (isset($mfrNameKeyById[$mfrId], $categoryNameKeys[$mfrNameKeyById[$mfrId]])) {
                    return true;
                }
            }

            return false;
        };

        $rows = [];
        $parentRowParents = [];
        foreach ($products as $product) {
            if ($inCategory($product)) {
                continue;
            }
            $sku = trim((string) $product->sku);
            $isParent = stripos($sku, 'PARENT') === 0;
            $parent = trim((string) ($product->parent ?? ''));
            if ($parent === '' && $isParent) {
                $parent = trim(substr($sku, 6));
            }
            if ($isParent && $parent !== '') {
                $parentRowParents[$parent] = true;
            }
            $rows[] = ['parent' => $parent, 'sku' => $sku, 'is_parent' => $isParent];
        }

        // Drop PARENT rows that are already shown under a category through their children.
        $coveredParents = [];
        foreach (array_chunk(array_keys($parentRowParents), 500) as $chunk) {
            foreach (ProductMaster::query()->whereIn('parent', $chunk)->get(['sku', 'parent', 'category_id', 'mfr_category_ids']) as $sibling) {
                if (stripos((string) $sibling->sku, 'PARENT') !== 0 && $inCategory($sibling)) {
                    $coveredParents[trim((string) $sibling->parent)] = true;
                }
            }
        }
        $rows = array_values(array_filter($rows, fn ($row) => ! ($row['is_parent'] && isset($coveredParents[$row['parent']]))));

        usort($rows, function ($a, $b) {
            return strnatcasecmp($a['parent'], $b['parent'])
                ?: ((int) $b['is_parent'] <=> (int) $a['is_parent'])
                ?: strnatcasecmp($a['sku'], $b['sku']);
        });

        $holder = (object) ['cp_master_skus' => $rows];
        $this->attachSkuImages([$holder]);

        return $holder->cp_master_skus;
    }

    private function likeContains(string $value): string
    {
        return '%'.addcslashes($value, '\\%_').'%';
    }

    /**
     * Ids of categories that have at least one CP Master row matching the Parent / SKU filters
     * (partial, case-insensitive). Categories are matched to CP Master by Mfr category name.
     *
     * @return list<int>
     */
    private function categoryIdsMatchingCpMasterFilters(string $parentFilter, string $skuFilter): array
    {
        $products = ProductMaster::query()
            ->when($parentFilter !== '', fn ($q) => $q->where('parent', 'like', $this->likeContains($parentFilter)))
            ->when($skuFilter !== '', fn ($q) => $q->where('sku', 'like', $this->likeContains($skuFilter)))
            ->get(['category_id', 'mfr_category_ids', 'parent']);

        $mfrIds = [];
        $uncategorizedParents = [];
        foreach ($products as $product) {
            $productMfrIds = [];
            foreach (is_array($product->mfr_category_ids) ? $product->mfr_category_ids : [] as $id) {
                $productMfrIds[(int) $id] = true;
            }
            if ($product->category_id) {
                $productMfrIds[(int) $product->category_id] = true;
            }
            unset($productMfrIds[0]);

            if ($productMfrIds === []) {
                // e.g. a PARENT row, which usually has no Mfr category itself: it is listed under the
                // categories of its child SKUs, so look those up through the parent name.
                $parentName = trim((string) ($product->parent ?? ''));
                if ($parentName !== '') {
                    $uncategorizedParents[$parentName] = true;
                }
                continue;
            }

            $mfrIds += $productMfrIds;
        }

        foreach (array_chunk(array_keys($uncategorizedParents), 500) as $parentChunk) {
            $siblings = ProductMaster::query()
                ->whereIn('parent', $parentChunk)
                ->get(['category_id', 'mfr_category_ids']);
            foreach ($siblings as $sibling) {
                foreach (is_array($sibling->mfr_category_ids) ? $sibling->mfr_category_ids : [] as $id) {
                    $mfrIds[(int) $id] = true;
                }
                if ($sibling->category_id) {
                    $mfrIds[(int) $sibling->category_id] = true;
                }
            }
        }
        unset($mfrIds[0]);
        if ($mfrIds === []) {
            return [];
        }

        $names = ProductCategory::query()
            ->whereIn('id', array_keys($mfrIds))
            ->pluck('category_name')
            ->map(fn ($name) => mb_strtolower(trim((string) $name)))
            ->filter()
            ->unique()
            ->values()
            ->all();
        if ($names === []) {
            return [];
        }

        return Category::query()
            ->get(['id', 'name'])
            ->filter(fn ($category) => in_array(mb_strtolower(trim((string) $category->name)), $names, true))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Fills `cp_master_skus` on each category: SKUs from CP Master (product_master) whose Mfr
     * category matches the category name, together with the PARENT row(s) of those SKUs.
     * Each item is ['parent' => string, 'sku' => string, 'is_parent' => bool], ordered parent group
     * by parent group (PARENT row first, then its children). When Parent / SKU filters are given,
     * only matching rows are kept (partial, case-insensitive).
     *
     * @param  iterable<Category>  $categories
     */
    private function attachCpMasterSkus($categories, string $parentFilter = '', string $skuFilter = ''): void
    {
        // collect($paginator) would expand to the paginator's array form, so use its items.
        $categoryList = $categories instanceof \Illuminate\Pagination\AbstractPaginator
            ? $categories->getCollection()
            : collect($categories);
        $nameKeyByCategoryId = [];
        foreach ($categoryList as $category) {
            $key = mb_strtolower(trim((string) $category->name));
            $nameKeyByCategoryId[$category->id] = $key;
            $category->cp_master_skus = [];
        }

        $nameKeys = array_values(array_unique(array_filter($nameKeyByCategoryId)));
        if ($nameKeys === []) {
            return;
        }

        // Mfr category id (product_categories) => name key, for categories on this page only.
        $mfrNameKeyById = [];
        foreach (ProductCategory::query()->get(['id', 'category_name']) as $mfrCategory) {
            $key = mb_strtolower(trim((string) $mfrCategory->category_name));
            if (in_array($key, $nameKeys, true)) {
                $mfrNameKeyById[(int) $mfrCategory->id] = $key;
            }
        }
        if ($mfrNameKeyById === []) {
            return;
        }

        $mfrIds = array_keys($mfrNameKeyById);
        $products = ProductMaster::query()
            ->where(function ($query) use ($mfrIds) {
                $query->whereIn('category_id', $mfrIds);
                foreach ($mfrIds as $mfrId) {
                    $query->orWhereJsonContains('mfr_category_ids', $mfrId)
                        ->orWhereJsonContains('mfr_category_ids', (string) $mfrId);
                }
            })
            ->get(['id', 'sku', 'parent', 'category_id', 'mfr_category_ids']);

        // name key => [sku => parent]
        $skusByNameKey = [];
        foreach ($products as $product) {
            $sku = trim((string) ($product->sku ?? ''));
            if ($sku === '') {
                continue;
            }

            $ids = is_array($product->mfr_category_ids) ? $product->mfr_category_ids : [];
            $ids = array_map('intval', $ids);
            if ($product->category_id) {
                $ids[] = (int) $product->category_id;
            }

            foreach (array_unique($ids) as $mfrId) {
                if (isset($mfrNameKeyById[$mfrId])) {
                    $skusByNameKey[$mfrNameKeyById[$mfrId]][$sku] = trim((string) ($product->parent ?? ''));
                }
            }
        }

        // Make sure the PARENT row of every listed SKU is present, even if it has no category itself.
        $parentSkuNames = [];
        foreach ($skusByNameKey as $skuMap) {
            foreach ($skuMap as $parent) {
                if ($parent !== '') {
                    $parentSkuNames['PARENT '.$parent] = true;
                }
            }
        }
        $existingParentSkus = [];
        if ($parentSkuNames !== []) {
            foreach (array_chunk(array_keys($parentSkuNames), 500) as $chunk) {
                foreach (ProductMaster::query()->whereIn('sku', $chunk)->get(['sku', 'parent', 'category_id', 'mfr_category_ids']) as $parentRow) {
                    // Only a PARENT row that was never categorised is listed under its children's category.
                    // One removed from the page (explicit empty list) or categorised elsewhere is not.
                    if ($parentRow->category_id || $parentRow->mfr_category_ids !== null) {
                        continue;
                    }
                    $existingParentSkus[mb_strtoupper(trim((string) $parentRow->sku))] = trim((string) $parentRow->sku);
                }
            }
        }

        foreach ($categoryList as $category) {
            $skuMap = $skusByNameKey[$nameKeyByCategoryId[$category->id]] ?? [];
            if ($skuMap === []) {
                continue;
            }

            // parent => ['parent_sku' => ?string, 'children' => list<string>]
            $groups = [];
            foreach ($skuMap as $sku => $parent) {
                $isParentRow = stripos($sku, 'PARENT') === 0;
                $groupKey = $parent !== '' ? $parent : ($isParentRow ? trim(substr($sku, 6)) : '');
                $groups[$groupKey] ??= ['parent_sku' => null, 'children' => []];

                if ($isParentRow) {
                    $groups[$groupKey]['parent_sku'] = $sku;
                } else {
                    $groups[$groupKey]['children'][] = $sku;
                }
            }

            uksort($groups, fn ($a, $b) => strnatcasecmp((string) $a, (string) $b));

            // Auto-fill the Product (parents) column from CP Master when the category's suppliers
            // have no parents: use the parents of the products in the same Mfr category.
            if (($category->parents_list ?? []) === []) {
                $cpParents = array_values(array_filter(array_map('strval', array_keys($groups)), fn ($parent) => $parent !== ''));
                if ($cpParents !== []) {
                    $category->parents_list = $cpParents;
                    $category->parents_autofilled = true;
                }
            }

            $items = [];
            foreach ($groups as $groupKey => $group) {
                $parentSku = $group['parent_sku'];
                if ($parentSku === null && $groupKey !== '') {
                    $parentSku = $existingParentSkus[mb_strtoupper('PARENT '.$groupKey)] ?? null;
                }
                if ($parentSku !== null) {
                    $items[] = ['parent' => (string) $groupKey, 'sku' => $parentSku, 'is_parent' => true];
                }

                $children = $group['children'];
                sort($children, SORT_NATURAL | SORT_FLAG_CASE);
                foreach ($children as $child) {
                    $items[] = ['parent' => (string) $groupKey, 'sku' => $child, 'is_parent' => false];
                }
            }

            if ($parentFilter !== '' || $skuFilter !== '') {
                $items = array_values(array_filter($items, function ($item) use ($parentFilter, $skuFilter) {
                    return ($parentFilter === '' || mb_stripos($item['parent'], $parentFilter) !== false)
                        && ($skuFilter === '' || mb_stripos($item['sku'], $skuFilter) !== false);
                }));
            }

            $category->cp_master_skus = $items;
        }

        $this->attachSkuImages($categoryList);
    }

    /**
     * Fill the 'image' key of every listed SKU row: Shopify image first, else the CP Master
     * Values.image_path (same order as the CP Master page), else null.
     */
    private function attachSkuImages($categoryList): void
    {
        $allSkus = [];
        foreach ($categoryList as $category) {
            foreach ($category->cp_master_skus ?? [] as $item) {
                $allSkus[$item['sku']] = true;
            }
        }
        if ($allSkus === []) {
            return;
        }

        $normalize = fn ($sku) => trim(str_replace("\u{00a0}", ' ', (string) $sku));
        $images = [];
        foreach (array_chunk(array_keys($allSkus), 500) as $chunk) {
            foreach (ProductMaster::query()->whereIn('sku', $chunk)->get(['sku', 'Values']) as $product) {
                $values = $product->Values;
                if (is_string($values)) {
                    $values = json_decode($values, true);
                }
                $local = is_array($values) ? trim((string) ($values['image_path'] ?? '')) : '';
                if ($local !== '') {
                    $images[$normalize($product->sku)] = preg_match('#^https?://#i', $local) ? $local : '/'.ltrim($local, '/');
                }
            }
            foreach (ShopifySku::query()->whereIn('sku', $chunk)->whereNotNull('image_src')->get(['sku', 'image_src']) as $shopify) {
                if (trim((string) $shopify->image_src) !== '') {
                    $images[$normalize($shopify->sku)] = trim((string) $shopify->image_src); // Shopify wins
                }
            }
        }

        foreach ($categoryList as $category) {
            $items = $category->cp_master_skus ?? [];
            foreach ($items as $i => $item) {
                $items[$i]['image'] = $images[$normalize($item['sku'])] ?? null;
            }
            $category->cp_master_skus = $items;
        }
    }

    /**
     * @return array{rfq_by_norm: array<string, array<string, true>>, parent_by_sku_norm: array<string, string>}
     */
    private function buildCategoryLinkedSkuContext(): array
    {
        $rfqByNorm = [];
        foreach (RfqForm::query()->whereNotNull('linked_skus')->get(['linked_skus']) as $form) {
            $linked = $form->linked_skus;
            if (! is_array($linked)) {
                $linked = json_decode((string) $linked, true) ?: [];
            }

            $displaySkus = array_values(array_unique(array_filter(array_map(
                fn ($value) => trim((string) $value),
                $linked
            ))));

            foreach ($displaySkus as $sku) {
                $norm = strtoupper($sku);
                if ($norm === '') {
                    continue;
                }

                foreach ($displaySkus as $relatedSku) {
                    $rfqByNorm[$norm][$relatedSku] = true;
                }
            }
        }

        $parentBySkuNorm = [];
        foreach (ProductMaster::query()->select('sku', 'parent')->get() as $product) {
            $norm = strtoupper(trim((string) ($product->sku ?? '')));
            if ($norm === '') {
                continue;
            }

            $parentBySkuNorm[$norm] = str_replace(' ', '', strtoupper(trim((string) ($product->parent ?? ''))));
        }

        return [
            'rfq_by_norm' => $rfqByNorm,
            'parent_by_sku_norm' => $parentBySkuNorm,
        ];
    }

    /**
     * @param  array{rfq_by_norm: array<string, array<string, true>>, parent_by_sku_norm: array<string, string>}  $context
     * @return list<string>
     */
    private function rfqLinkedSkusForCategorySupplier(Supplier $supplier, array $context): array
    {
        $rfqByNorm = $context['rfq_by_norm'] ?? [];
        $parentBySkuNorm = $context['parent_by_sku_norm'] ?? [];
        if ($rfqByNorm === []) {
            return [];
        }

        $supplierSkuNorms = array_filter(array_map(
            static fn ($value) => strtoupper(trim($value)),
            preg_split('/\s*,\s*/', (string) ($supplier->sku ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []
        ));

        $supplierParentNorms = array_filter(array_map(
            static fn ($value) => str_replace(' ', '', strtoupper(trim($value))),
            preg_split('/\s*,\s*/', (string) ($supplier->parent ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []
        ));

        $matched = [];
        foreach ($rfqByNorm as $normSku => $displayMap) {
            if (in_array($normSku, $supplierSkuNorms, true)) {
                $matched = array_merge($matched, array_keys($displayMap));
                continue;
            }

            $skuParentNorm = $parentBySkuNorm[$normSku] ?? '';
            if ($skuParentNorm === '') {
                continue;
            }

            foreach ($supplierParentNorms as $supplierParentNorm) {
                if ($supplierParentNorm !== '' && $supplierParentNorm === $skuParentNorm) {
                    $matched = array_merge($matched, array_keys($displayMap));
                    break;
                }
            }
        }

        return array_values(array_unique(array_filter(array_map('trim', $matched))));
    }

    /**
     * @return list<int>
     */
    private function supplierCategoryIds(Supplier $supplier): array
    {
        $ids = [];
        foreach (preg_split('/\s*,\s*/', (string) ($supplier->category_id ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $rawId) {
            $id = (int) trim($rawId);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    private function supplierInCategory(Supplier $supplier, int $categoryId): bool
    {
        return in_array($categoryId, $this->supplierCategoryIds($supplier), true);
    }

    private function categorySupplierPayload(Supplier $supplier): array
    {
        return [
            'id' => (int) $supplier->id,
            'name' => (string) ($supplier->name ?? ''),
            'company' => (string) ($supplier->company ?? ''),
            'phone' => (string) ($supplier->phone ?? ''),
            'email' => (string) ($supplier->email ?? ''),
            'whatsapp' => (string) ($supplier->whatsapp ?? ''),
            'wechat' => (string) ($supplier->wechat ?? ''),
            'city' => (string) ($supplier->city ?? ''),
        ];
    }

    private function categorySuppliersQuery(int $categoryId)
    {
        return Supplier::query()
            ->whereRaw('FIND_IN_SET(?, REPLACE(category_id, " ", ""))', [$categoryId])
            ->orderBy('name');
    }

    /**
     * Suppliers linked to a category (what the Suppliers count on /category.list stands for), plus
     * the other suppliers that could be linked to it.
     * Suppliers are tied to categories, so every SKU / parent row of the category shares this list.
     */
    public function categorySuppliers($id)
    {
        $category = Category::findOrFail($id);
        $suppliers = $this->categorySuppliersQuery((int) $category->id)->get();
        $linkedIds = $suppliers->pluck('id')->all();

        $available = Supplier::query()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->whereNotIn('id', $linkedIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($s) => ['id' => (int) $s->id, 'name' => (string) $s->name])
            ->values();

        return response()->json([
            'success' => true,
            'category' => ['id' => (int) $category->id, 'name' => $category->name],
            'suppliers' => $suppliers->map(fn ($s) => $this->categorySupplierPayload($s))->values(),
            'available' => $available,
        ]);
    }

    /**
     * Add a supplier to a category: link an existing one (supplier_id) or create a new one (name).
     */
    public function categorySupplierStore(Request $request, $id)
    {
        $category = Category::findOrFail($id);
        $categoryId = (int) $category->id;

        $validator = Validator::make($request->all(), [
            'supplier_id' => 'nullable|integer|exists:suppliers,id',
            'name' => 'required_without:supplier_id|nullable|string|max:255',
            'company' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'email' => 'nullable|string|max:255',
            'whatsapp' => 'nullable|string|max:255',
            'wechat' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        if ($request->filled('supplier_id')) {
            $supplier = Supplier::findOrFail((int) $request->input('supplier_id'));
            $ids = $this->supplierCategoryIds($supplier);
            if (! in_array($categoryId, $ids, true)) {
                $ids[] = $categoryId;
                $supplier->category_id = implode(',', $ids);
                $supplier->save();
            }
        } else {
            $supplier = new Supplier();
            $supplier->type = 'Supplier';
            $supplier->category_id = (string) $categoryId;
            foreach (['name', 'company', 'phone', 'email', 'whatsapp', 'wechat', 'city'] as $field) {
                $value = trim((string) $request->input($field, ''));
                $supplier->{$field} = $value !== '' ? $value : null;
            }
            $supplier->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Supplier added.',
            'supplier' => $this->categorySupplierPayload($supplier),
            'count' => $this->categorySuppliersQuery($categoryId)->count(),
        ]);
    }

    /**
     * Edit a supplier from the modal. Only the fields that are sent are changed, so nothing else on
     * the supplier is lost. The supplier record is shared, so the edit applies everywhere it is linked.
     */
    public function categorySupplierUpdate(Request $request, $id, $supplierId)
    {
        $category = Category::findOrFail($id);
        $supplier = Supplier::findOrFail($supplierId);
        if (! $this->supplierInCategory($supplier, (int) $category->id)) {
            return response()->json(['success' => false, 'message' => 'Supplier is not linked to this category.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'company' => 'sometimes|nullable|string|max:255',
            'phone' => 'sometimes|nullable|string|max:255',
            'email' => 'sometimes|nullable|string|max:255',
            'whatsapp' => 'sometimes|nullable|string|max:255',
            'wechat' => 'sometimes|nullable|string|max:255',
            'city' => 'sometimes|nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        foreach (['name', 'company', 'phone', 'email', 'whatsapp', 'wechat', 'city'] as $field) {
            if ($request->has($field)) {
                $value = trim((string) $request->input($field, ''));
                $supplier->{$field} = $value !== '' ? $value : null;
            }
        }
        $supplier->save();

        return response()->json([
            'success' => true,
            'message' => 'Supplier updated.',
            'supplier' => $this->categorySupplierPayload($supplier),
        ]);
    }

    /**
     * Remove a supplier from a category. Only the link to this category is removed; the supplier
     * record itself (and its other categories, bank accounts, ratings...) stays in /supplier.list.
     */
    public function categorySupplierDetach($id, $supplierId)
    {
        $category = Category::findOrFail($id);
        $categoryId = (int) $category->id;
        $supplier = Supplier::findOrFail($supplierId);

        $ids = $this->supplierCategoryIds($supplier);
        if (! in_array($categoryId, $ids, true)) {
            return response()->json(['success' => false, 'message' => 'Supplier is not linked to this category.'], 404);
        }

        $remaining = array_values(array_filter($ids, fn ($cid) => $cid !== $categoryId));
        $supplier->category_id = $remaining === [] ? null : implode(',', $remaining);
        $supplier->save();

        return response()->json([
            'success' => true,
            'message' => 'Supplier removed from this category.',
            'count' => $this->categorySuppliersQuery($categoryId)->count(),
        ]);
    }

    /**
     * Delete rows (SKU / PARENT lines) from a category's list: each given CP Master SKU is unlinked from
     * this category's MFR category. The SKU itself stays in CP Master (and in its other categories).
     * A PARENT row that was only shown because of its children has no category to remove, so it is
     * marked as removed with an explicit empty category list. Only the SKUs given are touched; a PARENT
     * row never removes its child SKUs.
     */
    public function categoryRowsDelete(Request $request, $id)
    {
        $category = Category::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'skus' => 'required|array|min:1|max:500',
            'skus.*' => 'required|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $nameKey = mb_strtolower(trim((string) $category->name));
        $mfrIds = [];
        foreach (ProductCategory::query()->get(['id', 'category_name']) as $mfrCategory) {
            if (mb_strtolower(trim((string) $mfrCategory->category_name)) === $nameKey) {
                $mfrIds[] = (int) $mfrCategory->id;
            }
        }

        $skus = array_values(array_unique(array_map('trim', $request->input('skus'))));
        $products = ProductMaster::query()->whereIn('sku', $skus)->get(['id', 'sku', 'category_id', 'mfr_category_ids']);

        $removed = 0;
        $skipped = [];
        foreach ($products as $product) {
            $ids = $this->normalizeProductCategoryIds($product->mfr_category_ids, $product->category_id);
            $remaining = array_values(array_filter($ids, fn ($cid) => ! in_array($cid, $mfrIds, true)));
            $isParentRow = stripos((string) $product->sku, 'PARENT') === 0;

            if (count($remaining) === count($ids)) {
                // Not linked to this category. Only a never-categorised PARENT row (listed via its
                // children) can still be removed: give it an explicit empty list.
                if (! ($isParentRow && $ids === [] && $product->mfr_category_ids === null)) {
                    $skipped[] = (string) $product->sku;
                    continue;
                }
            }

            // Query-builder update: no model events (the model's saving hooks recalculate values /
            // may archive on Shopify) and the JSON has to be encoded by hand.
            ProductMaster::query()->whereKey($product->id)->update([
                'mfr_category_ids' => json_encode($remaining),
                'category_id' => $remaining[0] ?? null,
            ]);
            $removed++;
        }

        return response()->json([
            'success' => true,
            'message' => $removed === 1 ? '1 row removed.' : $removed.' rows removed.',
            'removed' => $removed,
            'skipped' => $skipped,
        ]);
    }

    /**
     * Quick search over CP Master SKUs for the "Add products" modal. Matches SKU or parent (partial,
     * case-insensitive). When category_id is given, each hit says whether it is already in that category.
     */
    public function categorySkuSearch(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $category = $request->query('category_id') ? Category::find($request->query('category_id')) : null;
        $mfrIds = $category ? $this->mfrCategoryIdsForName($category->name) : [];

        $query = ProductMaster::query()->whereNotNull('sku')->where('sku', '!=', '');
        if ($q !== '') {
            $like = $this->likeContains($q);
            $query->where(function ($w) use ($like) {
                $w->where('sku', 'like', $like)->orWhere('parent', 'like', $like);
            });
        }

        $items = $query->orderBy('sku')->limit(100)->get(['sku', 'parent', 'category_id', 'mfr_category_ids'])
            ->map(function ($p) use ($mfrIds) {
                $ids = $this->normalizeProductCategoryIds($p->mfr_category_ids, $p->category_id);

                return [
                    'sku' => (string) $p->sku,
                    'parent' => (string) ($p->parent ?? ''),
                    'already' => $mfrIds !== [] && count(array_intersect($ids, $mfrIds)) > 0,
                ];
            })->values();

        return response()->json(['success' => true, 'items' => $items]);
    }

    /**
     * Add (move) CP Master SKUs to one or more categories (the category of the clicked row, or the categories
     * of all selected rows); the SKUs leave the MFR categories they were in. A category that has no matching CP Master MFR category yet gets one created,
     * because that is what links SKUs to a category.
     */
    public function categoryRowsAdd(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'category_ids' => 'required|array|min:1|max:200',
            'category_ids.*' => 'required|integer',
            'skus' => 'required|array|min:1|max:500',
            'skus.*' => 'required|string|max:255',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $categories = Category::query()->whereIn('id', $request->input('category_ids'))->get();
        if ($categories->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Category not found.'], 404);
        }

        $skus = array_values(array_unique(array_filter(array_map('trim', $request->input('skus')), fn ($s) => $s !== '')));
        $products = ProductMaster::query()->whereIn('sku', $skus)->get(['id', 'sku', 'category_id', 'mfr_category_ids']);
        if ($products->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'None of those SKUs exist in CP Master.'], 422);
        }

        // The CP Master MFR category that stands for each chosen category (created when missing).
        $targets = [];
        foreach ($categories as $category) {
            $mfrIds = $this->mfrCategoryIdsForName($category->name);
            if ($mfrIds === []) {
                try {
                    $created = ProductCategory::create([
                        'category_name' => trim((string) $category->name),
                        'status' => 'active',
                    ]);
                } catch (\Throwable $e) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Could not create the MFR category "'.$category->name.'" in CP Master: '.$e->getMessage(),
                    ], 500);
                }
                $mfrIds = [(int) $created->id];
            }
            $targets[] = $mfrIds[0];
        }
        $targets = array_values(array_unique($targets));

        // Adding SKUs to a category MOVES them: the SKU is listed only under the chosen category(ies) and is
        // taken out of the MFR categories it was in before.
        $added = 0;
        foreach ($products as $product) {
            $ids = $this->normalizeProductCategoryIds($product->mfr_category_ids, $product->category_id);
            $same = count($ids) === count($targets) && count(array_diff($ids, $targets)) === 0;
            if ($same) {
                continue;
            }
            // Query-builder update: avoids the model's saving hooks; JSON is encoded by hand.
            ProductMaster::query()->whereKey($product->id)->update([
                'mfr_category_ids' => json_encode($targets),
                'category_id' => $targets[0],
            ]);
            $added++;
        }

        return response()->json([
            'success' => true,
            'message' => $added === 1 ? '1 SKU moved.' : $added.' SKUs moved.',
            'added' => $added,
        ]);
    }

    /**
     * Rename a category (Category - Supplier tab). A category is linked to its CP Master SKUs by NAME
     * (through the MFR category of the same name), so the MFR category is renamed with it and the SKUs
     * stay in the category. Refused when the new name is already used by another category or by another
     * MFR category in CP Master - merging those is what "Category merge" is for.
     */
    public function renameCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'new_name' => 'required|string|max:255',
            'category_ids' => 'required|array|min:1|max:50',
            'category_ids.*' => 'required|integer',
        ], ['new_name.required' => 'Enter the category name.']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $newName = trim((string) $request->input('new_name'));
        if ($newName === '') {
            return response()->json(['success' => false, 'message' => 'Enter the category name.'], 422);
        }
        $newKey = mb_strtolower($newName);

        $ids = array_values(array_unique(array_map('intval', $request->input('category_ids'))));
        $categories = Category::query()->whereIn('id', $ids)->get();
        if ($categories->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'The category was not found (already deleted?).'], 404);
        }

        $duplicate = Category::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$newKey])
            ->whereNotIn('id', $categories->pluck('id')->all())
            ->first();
        if ($duplicate) {
            return response()->json([
                'success' => false,
                'message' => 'A category named "'.$duplicate->name.'" already exists. Pick a different name, or use Category merge to combine them.',
            ], 422);
        }

        $oldMfrIds = [];
        foreach ($categories as $category) {
            $oldMfrIds = array_merge($oldMfrIds, $this->mfrCategoryIdsForName($category->name));
        }
        $oldMfrIds = array_values(array_unique($oldMfrIds));
        $clash = array_diff($this->mfrCategoryIdsForName($newName), $oldMfrIds);
        if ($clash !== []) {
            return response()->json([
                'success' => false,
                'message' => 'An MFR category named "'.$newName.'" already exists in CP Master. Pick a different name, or use Category merge to combine them.',
            ], 422);
        }

        DB::transaction(function () use ($categories, $oldMfrIds, $newName) {
            if ($oldMfrIds !== []) {
                ProductCategory::query()->whereIn('id', $oldMfrIds)->update(['category_name' => $newName]);
            }
            foreach ($categories as $category) {
                $category->name = $newName;
                $category->save();
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Category renamed to "'.$newName.'".',
            'category' => ['id' => (int) $categories->first()->id, 'name' => $newName],
        ]);
    }

    /**
     * Delete categories (Category - Supplier tab). Only the category itself is deleted: each of its
     * suppliers just loses the link to it (the supplier stays in Supplier List, with its other
     * categories), and CP Master SKUs are left alone (they stay in CP Master and are simply listed as
     * "no category" until they are put in another one).
     */
    public function deleteCategories(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'category_ids' => 'required|array|min:1|max:500',
            'category_ids.*' => 'required|integer',
        ], ['category_ids.required' => 'Pick at least one category to delete.']);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()], 422);
        }

        $ids = array_values(array_unique(array_map('intval', $request->input('category_ids'))));
        $categories = Category::query()->whereIn('id', $ids)->get(['id', 'name']);
        if ($categories->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'The categories were not found (already deleted?).'], 404);
        }
        $foundIds = $categories->pluck('id')->map(fn ($i) => (int) $i)->all();

        $unlinked = 0;
        DB::transaction(function () use ($foundIds, &$unlinked) {
            $suppliers = Supplier::query()->where(function ($q) use ($foundIds) {
                foreach ($foundIds as $id) {
                    $q->orWhereRaw('FIND_IN_SET(?, REPLACE(category_id, " ", ""))', [$id]);
                }
            })->get();
            foreach ($suppliers as $supplier) {
                $remaining = array_values(array_filter($this->supplierCategoryIds($supplier), fn ($cid) => ! in_array($cid, $foundIds, true)));
                $supplier->category_id = $remaining === [] ? null : implode(',', $remaining);
                $supplier->save();
                $unlinked++;
            }
            Category::query()->whereIn('id', $foundIds)->delete();
        });

        $n = count($foundIds);

        return response()->json([
            'success' => true,
            'message' => $n.' categor'.($n === 1 ? 'y' : 'ies').' deleted ('.$unlinked.' supplier link'.($unlinked === 1 ? '' : 's').' removed).',
            'deleted' => $n,
            'suppliers_unlinked' => $unlinked,
        ]);
    }

    /**
     * Merge categories ("Category merge" on /category.list): everything that belongs to the chosen
     * categories (their CP Master SKUs and their suppliers) is moved under ONE category with the new
     * name, and the chosen categories are then removed.
     *
     * - The new name must be free, unless it is the name of one of the chosen categories: then that
     *   category is the one that is kept and the others are merged into it.
     * - SKUs: every CP Master product linked to one of the merged MFR categories is linked to the
     *   merged MFR category instead (its other MFR categories are left alone).
     * - Suppliers: the merged category ids on a supplier are replaced by the merged category id.
     * - The merged MFR categories in CP Master are soft-deleted (restorable); nothing else is deleted.
     */
    public function mergeCategories(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'new_name' => 'required|string|max:255',
            'category_ids' => 'required|array|min:1|max:500',
            'category_ids.*' => 'required|integer',
        ], [
            'new_name.required' => 'Enter the new MFR category name.',
            'category_ids.required' => 'Pick at least one MFR category to merge.',
            'category_ids.min' => 'Pick at least one MFR category to merge.',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        $newName = trim((string) $request->input('new_name'));
        if ($newName === '') {
            return response()->json(['success' => false, 'message' => 'Enter the new MFR category name.'], 422);
        }
        $nameKey = mb_strtolower($newName);

        $chosen = Category::query()->whereIn('id', array_unique($request->input('category_ids')))->get();
        if ($chosen->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'The chosen categories were not found.'], 404);
        }

        $existing = Category::query()->whereRaw('LOWER(TRIM(name)) = ?', [$nameKey])->first();
        if ($existing && ! $chosen->contains('id', $existing->id)) {
            return response()->json([
                'success' => false,
                'message' => 'A category named "'.$existing->name.'" already exists. Pick a different name, or tick it in the list to merge into it.',
            ], 422);
        }

        $result = DB::transaction(function () use ($existing, $chosen, $newName) {
            $target = $existing;
            if (! $target) {
                $target = new Category;
                $target->name = $newName;
                $target->status = 'active';
                $target->code = strtoupper(Str::slug($newName, '_'));
                $target->save();
            }
            $targetId = (int) $target->id;
            $sources = $chosen->reject(fn ($c) => (int) $c->id === $targetId)->values();

            // The CP Master MFR category that stands for the merged category (created when missing).
            $targetMfrIds = $this->mfrCategoryIdsForName($target->name);
            if ($targetMfrIds === []) {
                $created = ProductCategory::create([
                    'category_name' => trim((string) $target->name),
                    'status' => 'active',
                ]);
                $targetMfrIds = [(int) $created->id];
            }
            $targetMfr = $targetMfrIds[0];

            $sourceMfrIds = [];
            foreach ($sources as $source) {
                $sourceMfrIds = array_merge($sourceMfrIds, $this->mfrCategoryIdsForName($source->name));
            }
            $sourceMfrIds = array_values(array_diff(array_unique($sourceMfrIds), $targetMfrIds));

            // SKUs
            $skusMoved = 0;
            if ($sourceMfrIds !== []) {
                ProductMaster::query()->select(['id', 'category_id', 'mfr_category_ids'])
                    ->chunkById(500, function ($products) use ($sourceMfrIds, $targetMfr, &$skusMoved) {
                        foreach ($products as $product) {
                            $ids = $this->normalizeProductCategoryIds($product->mfr_category_ids, $product->category_id);
                            if (count(array_intersect($ids, $sourceMfrIds)) === 0) {
                                continue;
                            }
                            $merged = [];
                            $placed = false;
                            foreach ($ids as $cid) {
                                if (in_array($cid, $sourceMfrIds, true)) {
                                    if (! $placed) {
                                        $merged[] = $targetMfr;
                                        $placed = true;
                                    }
                                } else {
                                    $merged[] = $cid;
                                }
                            }
                            $merged = array_values(array_unique($merged));
                            // Query-builder update: avoids the model's saving hooks; JSON is encoded by hand.
                            ProductMaster::query()->whereKey($product->id)->update([
                                'mfr_category_ids' => json_encode($merged),
                                'category_id' => $merged[0] ?? null,
                            ]);
                            $skusMoved++;
                        }
                    });
            }

            // Suppliers
            $sourceIds = $sources->pluck('id')->map(fn ($i) => (int) $i)->all();
            $suppliersMoved = 0;
            if ($sourceIds !== []) {
                $suppliers = Supplier::query()->where(function ($q) use ($sourceIds) {
                    foreach ($sourceIds as $sid) {
                        $q->orWhereRaw('FIND_IN_SET(?, REPLACE(category_id, " ", ""))', [$sid]);
                    }
                })->get();
                foreach ($suppliers as $supplier) {
                    $merged = [];
                    $placed = false;
                    foreach ($this->supplierCategoryIds($supplier) as $cid) {
                        if (in_array($cid, $sourceIds, true)) {
                            if (! $placed) {
                                $merged[] = $targetId;
                                $placed = true;
                            }
                        } else {
                            $merged[] = $cid;
                        }
                    }
                    $supplier->category_id = implode(',', array_values(array_unique($merged)));
                    $supplier->save();
                    $suppliersMoved++;
                }
            }

            // The merged-away categories (and their now-empty MFR categories in CP Master)
            if ($sourceIds !== []) {
                Category::query()->whereIn('id', $sourceIds)->delete();
            }
            if ($sourceMfrIds !== []) {
                ProductCategory::query()->whereIn('id', $sourceMfrIds)->delete();
            }

            return [
                'target' => $target,
                'merged' => $sources->count(),
                'skus' => $skusMoved,
                'suppliers' => $suppliersMoved,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Merged '.$result['merged'].' categor'.($result['merged'] === 1 ? 'y' : 'ies')
                .' into "'.$result['target']->name.'" ('.$result['skus'].' SKUs, '.$result['suppliers'].' suppliers moved).',
            'category' => ['id' => (int) $result['target']->id, 'name' => $result['target']->name],
            'merged' => $result['merged'],
            'skus_moved' => $result['skus'],
            'suppliers_moved' => $result['suppliers'],
        ]);
    }

    /**
     * @return list<int> ids of CP Master MFR categories whose name matches the category name
     */
    private function mfrCategoryIdsForName($name): array
    {
        $nameKey = mb_strtolower(trim((string) $name));
        $ids = [];
        foreach (ProductCategory::query()->get(['id', 'category_name']) as $mfrCategory) {
            if (mb_strtolower(trim((string) $mfrCategory->category_name)) === $nameKey) {
                $ids[] = (int) $mfrCategory->id;
            }
        }

        return $ids;
    }

    /**
     * @param  mixed  $mfrCategoryIds
     * @return list<int>
     */
    private function normalizeProductCategoryIds($mfrCategoryIds, $categoryId): array
    {
        $ids = [];
        foreach (is_array($mfrCategoryIds) ? $mfrCategoryIds : [] as $cid) {
            if ((int) $cid > 0) {
                $ids[(int) $cid] = (int) $cid;
            }
        }
        if ($categoryId && (int) $categoryId > 0) {
            $ids[(int) $categoryId] = (int) $categoryId;
        }

        return array_values($ids);
    }

    public function show($id)
    {
        $category = Category::findOrFail($id);

        return response()->json([
            'success' => true,
            'category' => $category,
        ]);
    }

    public function postCategory(Request $request)
    {
        $data = $request->except('_token');

        $rule = [
            'category_name' => 'required',
        ];

        $validator = Validator::make($data, $rule);

        if ($validator->fails()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            return redirect()->back()->withErrors($validator)->withInput();
        }

        $inputs = $request->all();
        if (! empty($inputs['category_id'])) {
            $category_obj = Category::findOrFail($inputs['category_id']);
        } else {
            $category_obj = new Category;
        }

        $newName = trim($inputs['category_name']);
        $nameChanged = ! $category_obj->exists
            || mb_strtolower(trim((string) $category_obj->name)) !== mb_strtolower($newName);
        if ($nameChanged) {
            $duplicate = Category::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($newName)])
                ->when($category_obj->exists, fn ($q) => $q->where('id', '!=', $category_obj->id))
                ->exists();
            if ($duplicate) {
                $message = 'A category named "'.$newName.'" already exists. Pick a different name.';
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => $message], 422);
                }

                return redirect()->back()->withErrors(['category_name' => $message])->withInput();
            }
        }

        $category_obj->name = $newName;
        // The form has no Status field any more: keep the saved status, and start new categories as active.
        // (A status is still honoured when one is sent.)
        if (! empty($inputs['status'])) {
            $category_obj->status = $inputs['status'];
        } elseif (! $category_obj->exists || empty($category_obj->status)) {
            $category_obj->status = 'active';
        }

        // Generate code if not exists
        if (empty($category_obj->code)) {
            $category_obj->code = strtoupper(Str::slug($category_obj->name, '_'));
        }

        $category_obj->save();

        $message = ! empty($inputs['category_id'])
            ? 'Successfully updated category.'
            : 'Successfully created category.';

        // Return JSON response for AJAX requests
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'category' => $category_obj,
            ]);
        }

        return redirect()->back()->with('flash_message', $message);
    }

    public function destroy($id)
    {
        $category = Category::findOrFail($id);
        $category->delete();

        return redirect()->back()->with('flash_message', 'Category deleted successfully.');
    }

    public function bulkDelete(Request $request)
    {
        $ids = $request->input('ids');
        if (! is_array($ids) || empty($ids)) {
            return response()->json(['success' => false, 'message' => 'No categories selected.']);
        }

        Category::whereIn('id', $ids)->delete();

        return response()->json(['success' => true, 'message' => 'Categories deleted.']);
    }

    public function idMaster()
    {
        return view('id-master');
    }

    public function getIdMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            $shopifyImage = $shopifySkus[$normalizedSku]->image_src ?? null;
            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function dimWtMaster()
    {
        return view('dim-wt-master');
    }

    /**
     * QC Upgrade — same UI and shared APIs as {@see dimWtMaster()} (read/update/import/push).
     */
    public function qcUpgrade()
    {
        return view('qc-upgrade');
    }

    /**
     * QC Masters — Tabulator grid over the same product_master dataset as dim-wt-master.
     */
    public function qcMasters()
    {
        return view('qc_masters');
    }

    /**
     * Same grid and API as dimWtMaster(); carton-focused default section on the CTN view.
     */
    public function dimWtMasterCtn()
    {
        return view('dim-wt-master-ctn');
    }

    /**
     * Sidebar badge: child SKUs that are not verified (N Verify), same logic as dim-wt-master.blade.php.
     */
    public static function notVerifiedCountForSidebar(): int
    {
        return (int) Cache::remember('dim_wt_items_n_verify_sidebar_count', 300, function () {
            return ProductMaster::query()
                ->whereRaw("UPPER(sku) NOT LIKE '%PARENT%'")
                ->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`Values`, '$.verified_data')), '0') NOT IN ('1', 'true')")
                ->count();
        });
    }

    public static function forgetNotVerifiedSidebarCountCache(): void
    {
        Cache::forget('dim_wt_items_n_verify_sidebar_count');
    }

    /**
     * Sidebar badge: child SKUs still missing at least one compliance field (Battery…Graph).
     */
    public static function missingComplianceCountForSidebar(): int
    {
        return ComplianceMasterBadgeCalculator::cachedMissingSkuCount();
    }

    public static function forgetMissingComplianceSidebarCountCache(): void
    {
        ComplianceMasterBadgeCalculator::forgetCache();
    }

    /**
     * Persist compliance summary badge counts into badges_data (+ daily history).
     */
    public function snapshotComplianceMasterBadges(Request $request)
    {
        $data = ComplianceMasterBadgeCalculator::emptyCounts();
        foreach (array_keys($data) as $key) {
            $val = $request->input($key);
            if (! is_numeric($val)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Missing numeric count for '.$key,
                ], 422);
            }
            $data[$key] = (int) $val;
        }

        BadgeData::saveForPage(ComplianceMasterBadgeCalculator::PAGE_NAME, $data);
        self::forgetMissingComplianceSidebarCountCache();

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * Verified history graph (dot in the Verified column head): verified SKU count per day.
     */
    public function dimWtVerifiedHistory(Request $request)
    {
        $days = (int) $request->query('days', 30);

        return response()->json(
            ['success' => true] + app(\App\Services\DimWtVerifiedHistoryService::class)->series($days)
        );
    }

    public function getDimWtMasterData(Request $request)
    {
        // First load: persist Label Type = STD for every product that has none yet.
        $this->ensureShippingLabelTypeDefaults();

        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        $instructionsPkgByProductId = InstructionsItemPkg::query()
            ->whereIn('product_master_id', $products->pluck('id'))
            ->get()
            ->keyBy('product_master_id');

        $qcImprovementBeforeItemPkgByProductId = QcImprovementReqBeforeItemPkg::query()
            ->whereIn('product_master_id', $products->pluck('id'))
            ->get()
            ->keyBy('product_master_id');

        $qcMastersEntriesByProductId = QcMastersEntry::query()
            ->whereIn('product_master_id', $products->pluck('id'))
            ->get()
            ->keyBy('product_master_id');

        // Product IDs that have at least one change-history record (for the History dot).
        // Also the latest change per product (field, old → new, who, when) for the History column.
        $latestHistoryByProductId = collect();
        try {
            $latestHistoryIds = ShippingMasterHistory::query()
                ->whereIn('product_id', $products->pluck('id'))
                ->selectRaw('MAX(id) as id')
                ->groupBy('product_id')
                ->pluck('id');
            $latestHistoryByProductId = ShippingMasterHistory::query()
                ->whereIn('id', $latestHistoryIds)
                ->get()
                ->keyBy('product_id');
        } catch (\Throwable $e) {
            Log::warning('Dim Wt history summary failed: '.$e->getMessage());
        }
        $historyFieldLabels = self::shippingHistoryFieldLabels();

        // Supplier per SKU — same source as Forecast Analysis (mfrg_progress.supplier → mfrg_supplier column)
        $normalizeDimWtSku = static function (?string $sku): string {
            if ($sku === null || $sku === '') {
                return '';
            }
            $sku = strtoupper(trim($sku));
            $sku = preg_replace('/\s+/u', ' ', $sku);
            $sku = preg_replace('/[^\S\r\n]+/u', ' ', $sku);

            return trim($sku);
        };
        $mfrgByNormSku = [];
        $mfrgByNoSpacesSku = [];
        foreach (DB::table('mfrg_progress')->whereNull('deleted_at')->get(['sku', 'supplier']) as $mfrgRow) {
            $k = $normalizeDimWtSku($mfrgRow->sku ?? '');
            if ($k === '') {
                continue;
            }
            // Last row wins per key (matches ForecastAnalysisController keyBy behavior)
            $mfrgByNormSku[$k] = $mfrgRow;
            $mfrgByNoSpacesSku[str_replace(' ', '', $k)] = $mfrgRow;
        }

        // C link (Clink) — same source as To Order Analysis grid: forecast_analysis.clink by SKU
        $forecastClinkBySku = [];
        $forecastClinkBySkuNoSpaces = [];
        foreach (DB::table('forecast_analysis')->get(['sku', 'clink']) as $faRow) {
            $fk = strtoupper(trim(str_replace("\u{00a0}", ' ', $faRow->sku ?? '')));
            if ($fk === '') {
                continue;
            }
            $forecastClinkBySku[$fk] = $faRow;
            $forecastClinkBySkuNoSpaces[str_replace(' ', '', $fk)] = $faRow;
        }

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }
            $row['id'] = $product->id;
            $row['SKU'] = $product->sku;
            $row['Parent'] = $product->parent;

            // Label Type defaults to STD when unset (same field as Shipping Master)
            $allowedLabelTypes = ['ENV', 'STD', 'O-Size', 'Pallet', 'OV-Wt'];
            $labelType = isset($row['label_type']) ? trim((string) $row['label_type']) : '';
            $row['label_type'] = in_array($labelType, $allowedLabelTypes, true) ? $labelType : 'STD';

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            $shopifyImage = $shopifySkus[$normalizedSku]->image_src ?? null;
            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $lastHistory = $latestHistoryByProductId->get($product->id);
            $row['has_history'] = $lastHistory !== null;
            $row['history_last'] = $lastHistory ? [
                'field' => $historyFieldLabels[$lastHistory->field] ?? $lastHistory->field,
                'old' => $lastHistory->old_value,
                'new' => $lastHistory->new_value,
                'by' => $lastHistory->updated_by ?: 'N/A',
                'at' => $lastHistory->updated_at
                    ? Carbon::parse($lastHistory->updated_at)->timezone('EST')->format('j M Y H:i T')
                    : null,
                'ts' => $lastHistory->updated_at ? Carbon::parse($lastHistory->updated_at)->timestamp : 0,
            ] : null;

            $pkg = $instructionsPkgByProductId->get($product->id);
            $row['instructions_item_pkg'] = $pkg && $pkg->instructions !== null ? (string) $pkg->instructions : '';
            $row['item_pkg_cover'] = $this->resolveItemPkgCoverUrl($row);

            $qcBefore = $qcImprovementBeforeItemPkgByProductId->get($product->id);
            $row['qc_improvement_req_before_item_pkg'] = $qcBefore && $qcBefore->qc_improvement_req !== null
                ? (string) $qcBefore->qc_improvement_req
                : '';

            $qcEntry = $qcMastersEntriesByProductId->get($product->id);
            $row['qc_problem_issue'] = $qcEntry && $qcEntry->problem_issue !== null
                ? (string) $qcEntry->problem_issue
                : '';
            $row['qc_suggestion_improve'] = $qcEntry && $qcEntry->suggestion_improve !== null
                ? (string) $qcEntry->suggestion_improve
                : '';
            $row['qc_issue_image'] = $qcEntry && $qcEntry->image_path
                ? '/storage/'.ltrim((string) $qcEntry->image_path, '/')
                : null;
            $row['qc_issue_image_kb'] = $qcEntry && $qcEntry->image_size_kb !== null
                ? (int) $qcEntry->image_size_kb
                : null;
            $row['qc_issue_video'] = $qcEntry && $qcEntry->video_path
                ? '/storage/'.ltrim((string) $qcEntry->video_path, '/')
                : null;
            $row['qc_issue_video_kb'] = $qcEntry && $qcEntry->video_size_kb !== null
                ? (int) $qcEntry->video_size_kb
                : null;
            $row['qc_user_history'] = $qcEntry && is_array($qcEntry->user_history)
                ? $qcEntry->user_history
                : [];
            $row['qc_user_history_label'] = $qcEntry
                ? $qcEntry->latestUserHistoryLabel()
                : '';

            $normSkuKey = $normalizeDimWtSku($product->sku);
            $mfrgMatch = $mfrgByNormSku[$normSkuKey] ?? null;
            if ($mfrgMatch === null && $normSkuKey !== '') {
                $mfrgMatch = $mfrgByNoSpacesSku[str_replace(' ', '', $normSkuKey)] ?? null;
            }
            $row['supplier'] = $mfrgMatch && isset($mfrgMatch->supplier)
                ? trim((string) $mfrgMatch->supplier)
                : '';

            $toOrderSkuKey = strtoupper(trim(str_replace("\u{00a0}", ' ', $product->sku)));
            $fcRow = $forecastClinkBySku[$toOrderSkuKey] ?? null;
            if ($fcRow === null && $toOrderSkuKey !== '') {
                $fcRow = $forecastClinkBySkuNoSpaces[str_replace(' ', '', $toOrderSkuKey)] ?? null;
            }
            $row['c_link'] = $fcRow ? trim((string) ($fcRow->clink ?? '')) : '';

            $result[] = $row;
        }

        // Attach dim/wt sibling links from dim_wt_sku_links, else live dim/wt matches
        try {
            $result = app(\App\Services\DimWtSkuLinkService::class)->attachLinkedSkusToRows($result);
        } catch (\Throwable $e) {
            foreach ($result as &$row) {
                $row['dim_wt_linked_skus'] = [];
            }
            unset($row);
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function getSkusForDimWtDropdown(Request $request)
    {
        try {
            // Fetch distinct SKUs from ProductMaster, excluding PARENT rows
            $skus = ProductMaster::where('sku', 'NOT LIKE', 'PARENT %')
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->select('sku', 'parent')
                ->orderBy('sku', 'asc')
                ->get()
                ->unique('sku')
                ->values();

            return response()->json([
                'success' => true,
                'data' => $skus,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching SKUs for Dim Wt: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error fetching SKUs: '.$e->getMessage(),
            ], 500);
        }
    }

    public function storeDimWtMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'wt_act' => 'nullable|numeric',
                'wt_act_kg' => 'nullable|numeric',
                'wt_decl' => 'nullable|numeric',
                'l' => 'nullable|numeric',
                'w' => 'nullable|numeric',
                'h' => 'nullable|numeric',
                'l_decl' => 'nullable|numeric',
                'w_decl' => 'nullable|numeric',
                'h_decl' => 'nullable|numeric',
                'l_cm' => 'nullable|numeric',
                'w_cm' => 'nullable|numeric',
                'h_cm' => 'nullable|numeric',
                'cbm' => 'nullable|numeric',
                'ctn_l' => 'nullable|numeric',
                'ctn_w' => 'nullable|numeric',
                'ctn_h' => 'nullable|numeric',
                'ctn_cbm' => 'nullable|numeric',
                'ctn_qty' => 'nullable|numeric',
                'ctn_cbm_each' => 'nullable|numeric',
                'cbm_e' => 'nullable|numeric',
                'ctn_gwt' => 'nullable|numeric',
                'ctn_weight_kg' => 'nullable|numeric',
                'ctn_weight_lb' => 'nullable|numeric',
                'ctn_instructions' => 'nullable|string|max:100',
            ]);

            // Get the product by SKU to retrieve parent
            $existingProduct = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Prepare Values array with dim-wt fields
            $values = [];

            if (isset($validated['wt_act']) && $validated['wt_act'] !== null) {
                $values['wt_act'] = $validated['wt_act'];
            }
            if (isset($validated['wt_act_kg']) && $validated['wt_act_kg'] !== null) {
                $values['wt_act_kg'] = $validated['wt_act_kg'];
            }
            if (isset($validated['wt_decl']) && $validated['wt_decl'] !== null) {
                $values['wt_decl'] = $validated['wt_decl'];
            }
            if (isset($validated['l']) && $validated['l'] !== null) {
                $values['l'] = $validated['l'];
            }
            if (isset($validated['w']) && $validated['w'] !== null) {
                $values['w'] = $validated['w'];
            }
            if (isset($validated['h']) && $validated['h'] !== null) {
                $values['h'] = $validated['h'];
            }
            if (isset($validated['l_decl']) && $validated['l_decl'] !== null) {
                $values['l_decl'] = $validated['l_decl'];
            }
            if (isset($validated['w_decl']) && $validated['w_decl'] !== null) {
                $values['w_decl'] = $validated['w_decl'];
            }
            if (isset($validated['h_decl']) && $validated['h_decl'] !== null) {
                $values['h_decl'] = $validated['h_decl'];
            }
            if (isset($validated['l_cm']) && $validated['l_cm'] !== null) {
                $values['l_cm'] = $validated['l_cm'];
            }
            if (isset($validated['w_cm']) && $validated['w_cm'] !== null) {
                $values['w_cm'] = $validated['w_cm'];
            }
            if (isset($validated['h_cm']) && $validated['h_cm'] !== null) {
                $values['h_cm'] = $validated['h_cm'];
            }
            if (isset($validated['cbm']) && $validated['cbm'] !== null) {
                $values['cbm'] = $validated['cbm'];
            }
            if (isset($validated['ctn_l']) && $validated['ctn_l'] !== null) {
                $values['ctn_l'] = $validated['ctn_l'];
            }
            if (isset($validated['ctn_w']) && $validated['ctn_w'] !== null) {
                $values['ctn_w'] = $validated['ctn_w'];
            }
            if (isset($validated['ctn_h']) && $validated['ctn_h'] !== null) {
                $values['ctn_h'] = $validated['ctn_h'];
            }
            if (isset($validated['ctn_cbm']) && $validated['ctn_cbm'] !== null) {
                $values['ctn_cbm'] = $validated['ctn_cbm'];
            }
            if (isset($validated['ctn_qty']) && $validated['ctn_qty'] !== null) {
                $values['ctn_qty'] = $validated['ctn_qty'];
            }
            if (isset($validated['ctn_cbm_each']) && $validated['ctn_cbm_each'] !== null) {
                $values['ctn_cbm_each'] = $validated['ctn_cbm_each'];
            }
            if (isset($validated['cbm_e']) && $validated['cbm_e'] !== null) {
                $values['cbm_e'] = $validated['cbm_e'];
            }
            if (isset($validated['ctn_gwt']) && $validated['ctn_gwt'] !== null) {
                $values['ctn_gwt'] = $validated['ctn_gwt'];
            }
            if (isset($validated['ctn_weight_kg']) && $validated['ctn_weight_kg'] !== null) {
                $values['ctn_weight_kg'] = $validated['ctn_weight_kg'];
            }
            if (isset($validated['ctn_weight_lb']) && $validated['ctn_weight_lb'] !== null) {
                $values['ctn_weight_lb'] = $validated['ctn_weight_lb'];
            }
            if (array_key_exists('ctn_weight_kg', $validated) && $validated['ctn_weight_kg'] !== null && $validated['ctn_weight_kg'] !== '' && is_numeric($validated['ctn_weight_kg'])) {
                $values['ctn_weight_lb'] = round((float) $validated['ctn_weight_kg'] * 2.2046226218, 4);
            }
            if (array_key_exists('ctn_instructions', $validated) && $validated['ctn_instructions'] !== null && $validated['ctn_instructions'] !== '') {
                $values['ctn_instructions'] = mb_substr((string) $validated['ctn_instructions'], 0, 100);
            }

            // Update existing product or create new one
            if ($existingProduct) {
                // Merge with existing Values
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if (! is_array($existingValues)) {
                    $existingValues = [];
                }

                $mergedValues = array_merge($existingValues, $values);
                $existingProduct->Values = $mergedValues;
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                // Create new product (shouldn't happen if SKU dropdown is working correctly)
                $product = ProductMaster::create([
                    'sku' => $validated['sku'],
                    'parent' => $parent,
                    'Values' => ! empty($values) ? $values : null,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Dim & Wt Master stored successfully',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error storing Dim & Wt Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updateDimWtMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'product_id' => 'required|integer',
                'sku' => 'required|string',
                'parent' => 'nullable|string',
                'wt_act_kg' => 'nullable|numeric',
                'wt_act' => 'nullable|numeric',
                'wt_decl' => 'nullable|numeric',
                'l' => 'nullable|numeric',
                'w' => 'nullable|numeric',
                'h' => 'nullable|numeric',
                'l_decl' => 'nullable|numeric',
                'w_decl' => 'nullable|numeric',
                'h_decl' => 'nullable|numeric',
                'l_cm' => 'nullable|numeric',
                'w_cm' => 'nullable|numeric',
                'h_cm' => 'nullable|numeric',
                'cbm' => 'nullable|numeric',
                'ctn_l' => 'nullable|numeric',
                'ctn_w' => 'nullable|numeric',
                'ctn_h' => 'nullable|numeric',
                'ctn_cbm' => 'nullable|numeric',
                'ctn_qty' => 'nullable|string|max:100',
                'ctn_cbm_each' => 'nullable|numeric',
                'cbm_e' => 'nullable|numeric',
                'ctn_gwt' => 'nullable|numeric',
                'ctn_weight_kg' => 'nullable|numeric',
                'ctn_weight_lb' => 'nullable|numeric',
                'ctn_instructions' => 'nullable|string|max:100',
                'ship' => 'nullable|numeric',
                'ship_base' => 'nullable|numeric',
                'ship_bb' => 'nullable|numeric',
                'ship_bb_base' => 'nullable|numeric',
                'tt_ship' => 'nullable|numeric',
                'temu_ship' => 'nullable|numeric',
                'temu_ship_base' => 'nullable|numeric',
                'ebay2_ship' => 'nullable|numeric',
                'gofo' => 'nullable|numeric',
                'temu_gofo' => 'nullable|numeric',
                'fedex' => 'nullable|numeric',
                'ups' => 'nullable|numeric',
                'usps' => 'nullable|numeric',
                'uni' => 'nullable|numeric',
                'label_qty' => 'nullable|integer',
                'label_type' => 'nullable|string|in:ENV,STD,O-Size,Pallet,OV-Wt',
                'o_size_charge' => 'nullable|string|max:20',
                'pr_charge' => 'nullable|string|max:20',
                'fba_ship_calculation' => 'nullable|numeric',
                'fba_manual_ship' => 'nullable|numeric',
                'save_also_to_siblings' => 'nullable|boolean',
            ]);

            // Find the product
            $product = ProductMaster::find($validated['product_id']);

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found.',
                ], 404);
            }

            // Get existing Values or create new array
            $values = is_array($product->Values) ? $product->Values :
                     (is_string($product->Values) ? json_decode($product->Values, true) : []);

            if (! is_array($values)) {
                $values = [];
            }

            // Update the specific fields in Values (array_key_exists so 0 is kept; null clears)
            $assignNumeric = static function (array &$values, array $validated, string $key): void {
                if (! array_key_exists($key, $validated)) {
                    return;
                }
                $v = $validated[$key];
                $values[$key] = ($v === null || $v === '') ? null : (is_numeric($v) ? (0 + $v) : $v);
            };
            foreach (['wt_act', 'wt_act_kg', 'wt_decl', 'l', 'w', 'h', 'l_decl', 'w_decl', 'h_decl'] as $dimKey) {
                $assignNumeric($values, $validated, $dimKey);
            }
            if (isset($validated['l_cm'])) {
                $values['l_cm'] = $validated['l_cm'];
            }
            if (isset($validated['w_cm'])) {
                $values['w_cm'] = $validated['w_cm'];
            }
            if (isset($validated['h_cm'])) {
                $values['h_cm'] = $validated['h_cm'];
            }
            if (isset($validated['cbm'])) {
                $values['cbm'] = $validated['cbm'];
            }
            if (isset($validated['ctn_l'])) {
                $values['ctn_l'] = $validated['ctn_l'];
            }
            if (isset($validated['ctn_w'])) {
                $values['ctn_w'] = $validated['ctn_w'];
            }
            if (isset($validated['ctn_h'])) {
                $values['ctn_h'] = $validated['ctn_h'];
            }
            if (isset($validated['ctn_cbm'])) {
                $values['ctn_cbm'] = $validated['ctn_cbm'];
            }
            if (array_key_exists('ctn_qty', $validated)) {
                $v = $validated['ctn_qty'];
                if ($v === null || $v === '') {
                    $values['ctn_qty'] = null;
                } else {
                    $trimmed = trim((string) $v);
                    $values['ctn_qty'] = $trimmed === '' ? null : (is_numeric($trimmed) ? (0 + $trimmed) : $trimmed);
                }
            }
            if (isset($validated['ctn_cbm_each'])) {
                $values['ctn_cbm_each'] = $validated['ctn_cbm_each'];
            }
            if (isset($validated['cbm_e'])) {
                $values['cbm_e'] = $validated['cbm_e'];
            }
            if (isset($validated['ctn_gwt'])) {
                $values['ctn_gwt'] = $validated['ctn_gwt'];
            }
            if (isset($validated['ctn_weight_kg'])) {
                $values['ctn_weight_kg'] = $validated['ctn_weight_kg'];
            }
            if (isset($validated['ctn_weight_lb'])) {
                $values['ctn_weight_lb'] = $validated['ctn_weight_lb'];
            }
            if (array_key_exists('ctn_weight_kg', $validated) && $validated['ctn_weight_kg'] !== null && $validated['ctn_weight_kg'] !== '' && is_numeric($validated['ctn_weight_kg'])) {
                $values['ctn_weight_lb'] = round((float) $validated['ctn_weight_kg'] * 2.2046226218, 4);
            }
            if (array_key_exists('ctn_instructions', $validated)) {
                $raw = $validated['ctn_instructions'];
                if ($raw === null || $raw === '') {
                    unset($values['ctn_instructions']);
                } else {
                    $values['ctn_instructions'] = mb_substr((string) $raw, 0, 100);
                }
            }

            foreach (['ship', 'ship_base', 'ship_bb', 'ship_bb_base', 'tt_ship', 'temu_ship', 'temu_ship_base', 'ebay2_ship', 'gofo', 'temu_gofo', 'fedex', 'ups', 'usps', 'uni'] as $shipField) {
                if (array_key_exists($shipField, $validated)) {
                    $v = $validated[$shipField];
                    $values[$shipField] = ($v !== null && $v !== '') ? (float) $v : null;
                }
            }
            if (array_key_exists('label_qty', $validated)) {
                $v = $validated['label_qty'];
                $values['label_qty'] = ($v !== null && $v !== '') ? (int) $v : null;
            }
            if (array_key_exists('label_type', $validated)) {
                $v = $validated['label_type'];
                $values['label_type'] = ($v !== null && $v !== '') ? (string) $v : 'STD';
            }
            // Handling Charge is retired: never stored or added to Ship.
            unset($values['handling_charge']);
            if (array_key_exists('o_size_charge', $validated)) {
                $v = $validated['o_size_charge'];
                if ($v === null || $v === '') {
                    $values['o_size_charge'] = null;
                } else {
                    $values['o_size_charge'] = mb_substr(trim((string) $v), 0, 20);
                }
            }
            if (array_key_exists('pr_charge', $validated)) {
                $v = $validated['pr_charge'];
                if ($v === null || $v === '') {
                    $values['pr_charge'] = null;
                } else {
                    $values['pr_charge'] = mb_substr(trim((string) $v), 0, 20);
                }
            }
            if (array_key_exists('save_also_to_siblings', $validated)) {
                $values['save_also_to_siblings'] = filter_var($validated['save_also_to_siblings'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }

            // Snapshot of the OLD Values (before save) for change tracking
            $oldValues = is_array($product->getOriginal('Values'))
                ? $product->getOriginal('Values')
                : (is_string($product->getOriginal('Values')) ? json_decode($product->getOriginal('Values'), true) : []);
            if (! is_array($oldValues)) {
                $oldValues = [];
            }

            $this->syncShippingMasterShipTotal($values, $validated, $oldValues);
            $this->syncShippingMasterTemuShipTotal($values, $validated, $oldValues);
            $this->syncShippingMasterShipBbTotal($values, $validated, $oldValues);
            $comboShipService = app(ComboMultiLabelShipService::class);
            $comboShipService->syncValidated($product, $values, $validated);

            // Save the updated Values
            $product->Values = $values;
            $product->save();

            if (array_key_exists('ship', $validated) || array_key_exists('label_qty', $validated)) {
                try {
                    $comboShipService->persistCombosContainingSku((string) $product->sku);
                } catch (\Throwable $comboErr) {
                    Log::warning('Combo label-qty ship sync failed: '.$comboErr->getMessage());
                }
            }

            // Capture FBA old values (separate table) before syncing
            $fbaOldShip = null;
            $fbaOldManualTotal = null;
            if (array_key_exists('fba_ship_calculation', $validated) || array_key_exists('fba_manual_ship', $validated)) {
                [$fbaOldShip, $fbaOldManualTotal] = $this->snapshotFbaCalcForProduct($product);
                $this->syncFbaShipCalculationFromShippingMaster($product, $validated);
            }

            // Log history for every changed field (Values + FBA)
            $this->logShippingMasterChanges($product, $validated, $oldValues, $values, $fbaOldShip, $fbaOldManualTotal);

            // Invalidate comparison / API slab-rate cache when ship fields change
            $shipKeys = ['ship', 'ship_bb', 'tt_ship', 'temu_ship', 'ebay2_ship', 'gofo', 'temu_gofo', 'fedex', 'ups', 'usps', 'uni'];
            foreach ($shipKeys as $shipKey) {
                if (array_key_exists($shipKey, $validated)) {
                    Cache::forget("shipping_slab_rates:{$shipKey}");
                    Cache::forget("shipping_slab_rates_decl_v2:{$shipKey}");
                }
            }

            // Linked-SKU dim copy is opt-in (save_also_to_siblings). Unselected
            // children must not change when one SKU's Itm wt GW / dims are saved.
            $linkResult = ['linked_skus' => [], 'updated_skus' => []];
            try {
                $linkResult = app(\App\Services\DimWtSkuLinkService::class)
                    ->onDimWtChanged($product, $validated, Auth::user()?->name);
            } catch (\Throwable $linkErr) {
                Log::warning('Dim/Wt SKU link sync on update failed: '.$linkErr->getMessage());
            }

            $linkedUpdated = count($linkResult['updated_skus'] ?? []);
            $message = 'Dim & Wt Master updated successfully';
            if (! empty($linkResult['delinked'])) {
                $message .= ' (Link SKU delinked)';
            } elseif ($linkedUpdated > 0) {
                $message .= " (auto-synced to {$linkedUpdated} linked sibling SKU(s))";
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $product,
                'linked_skus' => $linkResult['linked_skus'] ?? [],
                'updated_skus' => $linkResult['updated_skus'] ?? [],
                'delinked' => (bool) ($linkResult['delinked'] ?? false),
                'former_skus' => $linkResult['former_skus'] ?? [],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error updating Dim & Wt Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Fetch the existing FBA ship calculation totals so we can record the
     * "old value" in shipping_master_history. Returns
     * [fba_ship_calculation, fba_manual_ship_total] where the manual total
     * matches the value shown in the page (fee + send_cost).
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function snapshotFbaCalcForProduct(ProductMaster $product): array
    {
        $normalizedSku = str_replace("\u{00a0}", ' ', (string) $product->sku);
        $baseKey = strtoupper(trim(preg_replace('/\s*FBA\s*/i', '', $normalizedSku)));
        $exactKey = strtoupper(trim($normalizedSku));

        $calc = FbaShipCalculation::whereRaw('UPPER(TRIM(sku)) = ?', [$baseKey])->first()
            ?? FbaShipCalculation::whereRaw('UPPER(TRIM(sku)) = ?', [$exactKey])->first();

        if (! $calc) {
            return [null, null];
        }

        $shipCalc = $calc->fba_ship_calculation !== null ? (float) $calc->fba_ship_calculation : null;
        $manualTotal = round((float) ($calc->fba_fee_manual ?? 0) + (float) ($calc->send_cost ?? 0), 2);

        return [$shipCalc, $manualTotal];
    }

    /**
     * Human-readable labels used by the History modal. Keys match the
     * payload fields submitted from shipping-master.blade.php.
     *
     * @return array<string,string>
     */
    public static function shippingHistoryFieldLabels(): array
    {
        return [
            'ship' => 'Ship',
            'ship_bb' => 'Ship BB',
            'ship_bb_base' => 'Ship BB Base',
            'tt_ship' => 'TT 1 Ship',
            'temu_ship' => 'Temu ship',
            'temu_ship_base' => 'Temu ship Base',
            'temu_gofo' => 'Temu GOFO',
            'ebay2_ship' => 'Ebay2 ship',
            'gofo' => 'GOFO',
            'fedex' => 'Fedex',
            'ups' => 'UPS',
            'usps' => 'USPS',
            'uni' => 'UNI',
            'fba_ship_calculation' => 'FBA ship',
            'fba_manual_ship' => 'FBA manual ship',
            'wt_act' => 'Item WT ACT (LB)',
            'wt_act_kg' => 'Item Weight ACT (Kg)',
            'wt_decl' => 'Itm wt GW Decl',
            'l' => 'Item Length (inch)',
            'w' => 'Item Width (inch)',
            'h' => 'Item Height (inch)',
            'l_decl' => 'Item L IN Decl',
            'w_decl' => 'Item W IN Decl',
            'h_decl' => 'Item H IN Decl',
            'l_cm' => 'Item Length (CM)',
            'w_cm' => 'Item Width (CM)',
            'h_cm' => 'Item Height (CM)',
            'ctn_l' => 'CTN L (CM)',
            'ctn_w' => 'CTN W (CM)',
            'ctn_h' => 'CTN H (CM)',
            'ctn_qty' => 'CTN (QTY)',
            'ctn_cbm' => 'CTN (CBM)',
            'ctn_cbm_each' => 'CTN (CBM/Each)',
            'ctn_weight_kg' => 'CTN Weight (Kg)',
            'ctn_weight_lb' => 'CTN Weight (LB)',
            'ctn_instructions' => 'CTN Instructions',
            'cbm' => 'CBM',
            'cbm_e' => 'CBM (E)',
            'ctn_gwt' => 'CTN GWT',
            'label_qty' => 'Label Qty',
            'label_type' => 'Label Type',
            'o_size_charge' => 'O-Size Charge',
            'pr_charge' => 'PR Charge',
            'ship_base' => 'Ship Base',
            'verified_data' => 'Verified',
        ];
    }

    /**
     * Compare old vs new values and write one history row per field that
     * actually changed. Tracks both `Values`-JSON fields and the two FBA
     * fields that live in fba_ship_calculations.
     *
     * @param  array<string,mixed>  $validated
     * @param  array<string,mixed>  $oldValues
     * @param  array<string,mixed>  $newValues
     */
    private function logShippingMasterChanges(
        ProductMaster $product,
        array $validated,
        array $oldValues,
        array $newValues,
        ?float $fbaOldShip,
        ?float $fbaOldManualTotal
    ): void {
        $trackedValueFields = [
            'wt_act', 'wt_act_kg', 'wt_decl',
            'l', 'w', 'h', 'l_decl', 'w_decl', 'h_decl', 'l_cm', 'w_cm', 'h_cm',
            'cbm', 'cbm_e', 'ctn_gwt',
            'ctn_l', 'ctn_w', 'ctn_h', 'ctn_cbm', 'ctn_qty', 'ctn_cbm_each',
            'ctn_weight_kg', 'ctn_weight_lb', 'ctn_instructions',
            'label_qty',
            'label_type',
            'o_size_charge',
            'pr_charge',
            'ship', 'ship_base', 'ship_bb', 'ship_bb_base', 'tt_ship', 'temu_ship', 'temu_ship_base', 'ebay2_ship',
            'gofo', 'temu_gofo', 'fedex', 'ups', 'usps', 'uni',
        ];

        $user = Auth::user()?->name ?? 'N/A';
        $now = Carbon::now();
        $rows = [];

        foreach ($trackedValueFields as $field) {
            if (! array_key_exists($field, $validated)) {
                continue; // user did not submit this field this time
            }
            $old = $oldValues[$field] ?? null;
            $new = $newValues[$field] ?? null;
            if ($this->shippingHistoryValuesEqual($old, $new)) {
                continue;
            }
            $rows[] = [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'field' => $field,
                'old_value' => $this->shippingHistoryStringify($old),
                'new_value' => $this->shippingHistoryStringify($new),
                'updated_by' => $user,
                'updated_at' => $now,
            ];
        }

        // FBA fields live in fba_ship_calculations, snapshotted earlier.
        if (array_key_exists('fba_ship_calculation', $validated)) {
            $newShip = $validated['fba_ship_calculation'];
            $newShip = ($newShip === null || $newShip === '') ? null : (float) $newShip;
            if (! $this->shippingHistoryValuesEqual($fbaOldShip, $newShip)) {
                $rows[] = [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'field' => 'fba_ship_calculation',
                    'old_value' => $this->shippingHistoryStringify($fbaOldShip),
                    'new_value' => $this->shippingHistoryStringify($newShip),
                    'updated_by' => $user,
                    'updated_at' => $now,
                ];
            }
        }
        if (array_key_exists('fba_manual_ship', $validated)) {
            $newManual = $validated['fba_manual_ship'];
            $newManual = ($newManual === null || $newManual === '') ? null : (float) $newManual;
            if (! $this->shippingHistoryValuesEqual($fbaOldManualTotal, $newManual)) {
                $rows[] = [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'field' => 'fba_manual_ship',
                    'old_value' => $this->shippingHistoryStringify($fbaOldManualTotal),
                    'new_value' => $this->shippingHistoryStringify($newManual),
                    'updated_by' => $user,
                    'updated_at' => $now,
                ];
            }
        }

        if (! empty($rows)) {
            try {
                ShippingMasterHistory::insert($rows);
            } catch (\Throwable $e) {
                Log::warning('Failed to record shipping master history: '.$e->getMessage());
            }
        }
    }

    /** Decide whether two scalar values are "the same" for change tracking. */
    private function shippingHistoryValuesEqual($a, $b): bool
    {
        $isEmpty = function ($v): bool {
            return $v === null || $v === '' || (is_array($v) && empty($v));
        };
        if ($isEmpty($a) && $isEmpty($b)) {
            return true;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) < 0.000001;
        }

        return (string) $a === (string) $b;
    }

    /** Stringify a value for storage in the history table. */
    private function shippingHistoryStringify($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_array($v) || is_object($v)) {
            return json_encode($v);
        }

        return (string) $v;
    }

    /**
     * GET /shipping-master/history/{id}
     * Returns the change-log for one ProductMaster row, newest first.
     */
    public function getShippingMasterHistory($id)
    {
        $product = ProductMaster::find($id);
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        $labels = self::shippingHistoryFieldLabels();

        $history = ShippingMasterHistory::where('product_id', $product->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->map(function ($h) use ($labels) {
                return [
                    'id' => $h->id,
                    'field' => $h->field,
                    'field_label' => $labels[$h->field] ?? $h->field,
                    'old_value' => $h->old_value,
                    'new_value' => $h->new_value,
                    'updated_by' => $h->updated_by ?: 'N/A',
                    'updated_at' => $h->updated_at
                        ? Carbon::parse($h->updated_at)->timezone('EST')->format('j M Y H:i T')
                        : null,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'sku' => $product->sku,
            'product_id' => $product->id,
            'history' => $history,
        ]);
    }

    /**
     * POST /shipping-master/slab-history
     * Log one history row per (slab × carrier) change from the Slab Rates modal Apply.
     */
    public function storeShippingSlabRateHistory(Request $request)
    {
        $validated = $request->validate([
            'changes' => 'required|array|min:1',
            'changes.*.slab_key' => 'required|string|max:64',
            'changes.*.slab_label' => 'nullable|string|max:191',
            'changes.*.field' => 'required|string|max:64',
            'changes.*.old_value' => 'nullable',
            'changes.*.new_value' => 'nullable',
            'changes.*.skus_updated' => 'nullable|integer|min:0',
            'changes.*.scope' => 'nullable|string|max:32',
        ]);

        $labels = self::shippingHistoryFieldLabels();
        $user = Auth::user()?->name ?? 'N/A';
        $now = Carbon::now();
        $rows = [];

        foreach ($validated['changes'] as $change) {
            $field = (string) $change['field'];
            $old = array_key_exists('old_value', $change) && $change['old_value'] !== ''
                ? (string) $change['old_value']
                : null;
            $new = array_key_exists('new_value', $change) && $change['new_value'] !== ''
                ? (string) $change['new_value']
                : null;
            if ($old === $new) {
                continue;
            }
            $rows[] = [
                'slab_key' => (string) $change['slab_key'],
                'slab_label' => isset($change['slab_label']) ? (string) $change['slab_label'] : null,
                'field' => $field,
                'old_value' => $old,
                'new_value' => $new,
                'skus_updated' => (int) ($change['skus_updated'] ?? 0),
                'scope' => isset($change['scope']) ? (string) $change['scope'] : null,
                'updated_by' => $user,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return response()->json([
                'success' => true,
                'message' => 'No slab rate changes to record.',
                'recorded' => 0,
            ]);
        }

        try {
            ShippingSlabRateHistory::insert($rows);
        } catch (\Throwable $e) {
            Log::warning('Failed to record shipping slab rate history: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to record slab history.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'recorded' => count($rows),
            'field_labels' => $labels,
        ]);
    }

    /**
     * GET /shipping-master/slab-history/{slabKey}
     * Returns Apply-history for one weight slab, newest first.
     */
    public function getShippingSlabRateHistory(string $slabKey)
    {
        $slabKey = trim($slabKey);
        if ($slabKey === '') {
            return response()->json(['success' => false, 'message' => 'Slab key is required.'], 422);
        }

        $labels = self::shippingHistoryFieldLabels();

        $history = ShippingSlabRateHistory::where('slab_key', $slabKey)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->map(function ($h) use ($labels) {
                return [
                    'id' => $h->id,
                    'slab_key' => $h->slab_key,
                    'slab_label' => $h->slab_label,
                    'field' => $h->field,
                    'field_label' => $labels[$h->field] ?? $h->field,
                    'old_value' => $h->old_value,
                    'new_value' => $h->new_value,
                    'skus_updated' => (int) $h->skus_updated,
                    'scope' => $h->scope,
                    'updated_by' => $h->updated_by ?: 'N/A',
                    'updated_at' => $h->updated_at
                        ? Carbon::parse($h->updated_at)->timezone('EST')->format('j M Y H:i T')
                        : null,
                ];
            })
            ->values()
            ->all();

        $slabLabel = $history[0]['slab_label'] ?? $slabKey;

        return response()->json([
            'success' => true,
            'slab_key' => $slabKey,
            'slab_label' => $slabLabel,
            'history' => $history,
        ]);
    }

    /**
     * Persist Ship as slab + o-size + PR (same total the Ship column shows).
     * ship_base keeps the slab rate so later charge edits do not double-count.
     *
     * @param  array<string,mixed>  $values
     * @param  array<string,mixed>  $validated
     * @param  array<string,mixed>  $oldValues
     */
    private function syncShippingMasterShipTotal(array &$values, array &$validated, array $oldValues): void
    {
        $chargesTouched = array_key_exists('o_size_charge', $validated)
            || array_key_exists('pr_charge', $validated)
            || array_key_exists('label_type', $validated);

        if (array_key_exists('ship', $validated) && array_key_exists('ship_base', $validated)) {
            return;
        }

        $chargeAmount = static function (array $src, string $key): float {
            $raw = $src[$key] ?? 0;
            if ($raw === null || $raw === '') {
                return 0.0;
            }

            return is_numeric($raw) ? (float) $raw : 0.0;
        };

        if (array_key_exists('ship', $validated) && ! array_key_exists('ship_base', $validated)) {
            $incoming = $validated['ship'];
            if ($incoming !== null && $incoming !== '' && is_numeric($incoming)) {
                $base = (float) $incoming;
                $total = round(
                    $base
                    + $chargeAmount($values, 'o_size_charge')
                    + $chargeAmount($values, 'pr_charge'),
                    2
                );
                $values['ship_base'] = $base;
                $values['ship'] = $total;
                $validated['ship_base'] = $base;
                $validated['ship'] = $total;
            }

            return;
        }

        if (! $chargesTouched) {
            return;
        }

        $base = null;
        if (isset($values['ship_base']) && is_numeric($values['ship_base'])) {
            $base = (float) $values['ship_base'];
        } elseif (isset($oldValues['ship_base']) && is_numeric($oldValues['ship_base'])) {
            $base = (float) $oldValues['ship_base'];
        } elseif (isset($oldValues['ship']) && is_numeric($oldValues['ship'])) {
            $base = (float) $oldValues['ship'];
        }
        if ($base === null) {
            return;
        }

        $total = round(
            $base
            + $chargeAmount($values, 'o_size_charge')
            + $chargeAmount($values, 'pr_charge'),
            2
        );
        $values['ship_base'] = $base;
        $values['ship'] = $total;
        $validated['ship_base'] = $base;
        $validated['ship'] = $total;
    }

    /**
     * Persist Temu ship as slab + o-size (same total the Temu ship column shows).
     * temu_ship_base keeps the slab rate so later charge edits do not double-count.
     *
     * @param  array<string,mixed>  $values
     * @param  array<string,mixed>  $validated
     * @param  array<string,mixed>  $oldValues
     */
    private function syncShippingMasterTemuShipTotal(array &$values, array &$validated, array $oldValues): void
    {
        $chargesTouched = array_key_exists('o_size_charge', $validated)
            || array_key_exists('label_type', $validated);

        if (array_key_exists('temu_ship', $validated) && array_key_exists('temu_ship_base', $validated)) {
            return;
        }

        $chargeAmount = static function (array $src, string $key): float {
            $raw = $src[$key] ?? 0;
            if ($raw === null || $raw === '') {
                return 0.0;
            }

            return is_numeric($raw) ? (float) $raw : 0.0;
        };

        if (array_key_exists('temu_ship', $validated) && ! array_key_exists('temu_ship_base', $validated)) {
            $incoming = $validated['temu_ship'];
            if ($incoming !== null && $incoming !== '' && is_numeric($incoming)) {
                $base = (float) $incoming;
                $total = round(
                    $base
                    + $chargeAmount($values, 'o_size_charge'),
                    2
                );
                $values['temu_ship_base'] = $base;
                $values['temu_ship'] = $total;
                $validated['temu_ship_base'] = $base;
                $validated['temu_ship'] = $total;
            }

            return;
        }

        if (! $chargesTouched) {
            return;
        }

        $base = null;
        if (isset($values['temu_ship_base']) && is_numeric($values['temu_ship_base'])) {
            $base = (float) $values['temu_ship_base'];
        } elseif (isset($oldValues['temu_ship_base']) && is_numeric($oldValues['temu_ship_base'])) {
            $base = (float) $oldValues['temu_ship_base'];
        } elseif (isset($oldValues['temu_ship']) && is_numeric($oldValues['temu_ship'])) {
            $oldType = $oldValues['label_type'] ?? '';
            $compact = strtolower(preg_replace('/[\s_-]+/', '', trim((string) $oldType)));
            $legacyHalf = 0.0;
            if ($compact === 'osize') {
                $legacyHalf = round($chargeAmount($oldValues, 'o_size_charge') * 0.5, 2);
            }
            $base = (float) $oldValues['temu_ship'] - $legacyHalf;
        }
        if ($base === null) {
            return;
        }

        $total = round(
            $base
            + $chargeAmount($values, 'o_size_charge'),
            2
        );
        $values['temu_ship_base'] = $base;
        $values['temu_ship'] = $total;
        $validated['temu_ship_base'] = $base;
        $validated['temu_ship'] = $total;
    }

    /**
     * Persist Ship BB as slab + o-size (same total the Ship BB column shows).
     * ship_bb_base keeps the slab rate so later charge edits do not double-count.
     *
     * @param  array<string,mixed>  $values
     * @param  array<string,mixed>  $validated
     * @param  array<string,mixed>  $oldValues
     */
    private function syncShippingMasterShipBbTotal(array &$values, array &$validated, array $oldValues): void
    {
        $chargesTouched = array_key_exists('o_size_charge', $validated)
            || array_key_exists('label_type', $validated);

        if (array_key_exists('ship_bb', $validated) && array_key_exists('ship_bb_base', $validated)) {
            return;
        }

        $chargeAmount = static function (array $src, string $key): float {
            $raw = $src[$key] ?? 0;
            if ($raw === null || $raw === '') {
                return 0.0;
            }

            return is_numeric($raw) ? (float) $raw : 0.0;
        };

        if (array_key_exists('ship_bb', $validated) && ! array_key_exists('ship_bb_base', $validated)) {
            $incoming = $validated['ship_bb'];
            if ($incoming !== null && $incoming !== '' && is_numeric($incoming)) {
                $base = (float) $incoming;
                $total = round(
                    $base
                    + $chargeAmount($values, 'o_size_charge'),
                    2
                );
                $values['ship_bb_base'] = $base;
                $values['ship_bb'] = $total;
                $validated['ship_bb_base'] = $base;
                $validated['ship_bb'] = $total;
            }

            return;
        }

        if (! $chargesTouched) {
            return;
        }

        $base = null;
        if (isset($values['ship_bb_base']) && is_numeric($values['ship_bb_base'])) {
            $base = (float) $values['ship_bb_base'];
        } elseif (isset($oldValues['ship_bb_base']) && is_numeric($oldValues['ship_bb_base'])) {
            $base = (float) $oldValues['ship_bb_base'];
        } elseif (isset($oldValues['ship_bb']) && is_numeric($oldValues['ship_bb'])) {
            $oldType = $oldValues['label_type'] ?? '';
            $compact = strtolower(preg_replace('/[\s_-]+/', '', trim((string) $oldType)));
            $legacy = 0.0;
            if ($compact === 'osize') {
                $legacy = $chargeAmount($oldValues, 'o_size_charge');
            }
            $base = (float) $oldValues['ship_bb'] - $legacy;
        }
        if ($base === null) {
            return;
        }

        $total = round(
            $base
            + $chargeAmount($values, 'o_size_charge'),
            2
        );
        $values['ship_bb_base'] = $base;
        $values['ship_bb'] = $total;
        $validated['ship_bb_base'] = $base;
        $validated['ship_bb'] = $total;
    }

    /**
     * Persist FBA ship / manual ship to fba_ship_calculations (not ProductMaster.Values).
     * Rows are keyed by base SKU (FBA suffix stripped), matching getShippingMasterData().
     */
    protected function syncFbaShipCalculationFromShippingMaster(ProductMaster $product, array $validated): void
    {
        $normalizedSku = str_replace("\u{00a0}", ' ', (string) $product->sku);
        $baseSku = trim(preg_replace('/\s*FBA\s*/i', '', $normalizedSku));
        if ($baseSku === '') {
            return;
        }

        $baseKey = strtoupper($baseSku);
        $exactKey = strtoupper(trim($normalizedSku));

        $calc = FbaShipCalculation::whereRaw('UPPER(TRIM(sku)) = ?', [$baseKey])->first()
            ?? FbaShipCalculation::whereRaw('UPPER(TRIM(sku)) = ?', [$exactKey])->first();

        $needsCreate = ! $calc
            && (
                (array_key_exists('fba_ship_calculation', $validated) && $validated['fba_ship_calculation'] !== null && $validated['fba_ship_calculation'] !== '')
                || (array_key_exists('fba_manual_ship', $validated) && $validated['fba_manual_ship'] !== null && $validated['fba_manual_ship'] !== '')
            );

        if (! $calc && $needsCreate) {
            $calc = new FbaShipCalculation;
            $calc->sku = $baseSku;
            $calc->fba_ship_calculation = 0;
            $calc->fba_fee_manual = 0;
            $calc->send_cost = 0;
        }

        if (! $calc) {
            return;
        }

        if (array_key_exists('fba_ship_calculation', $validated)) {
            $v = $validated['fba_ship_calculation'];
            $calc->fba_ship_calculation = ($v !== null && $v !== '') ? (float) $v : 0;
        }

        if (array_key_exists('fba_manual_ship', $validated)) {
            $v = $validated['fba_manual_ship'];
            $sendCost = (float) ($calc->send_cost ?? 0);
            if ($v !== null && $v !== '') {
                $calc->fba_fee_manual = max(0, round((float) $v - $sendCost, 2));
            } else {
                $calc->fba_fee_manual = 0;
            }
        }

        $calc->save();
    }

    public function shippingMaster()
    {
        return view('shipping-master');
    }

    public function getShippingMasterData(Request $request)
    {
        // First load: persist Label Type = STD for every product that has none yet.
        $this->ensureShippingLabelTypeDefaults();

        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        $fbaShipCalcs = FbaShipCalculation::all()->keyBy(function ($row) {
            return strtoupper(trim($row->sku));
        });

        $fbaSellerByBaseSku = FbaTable::whereRaw("seller_sku LIKE '%FBA%' OR seller_sku LIKE '%fba%'")
            ->get()
            ->keyBy(function ($item) {
                $base = preg_replace('/\s*FBA\s*/i', '', $item->seller_sku ?? '');

                return strtoupper(trim($base));
            });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }
            $row['id'] = $product->id;
            $row['SKU'] = $product->sku;
            $row['Parent'] = $product->parent;

            // Label Type defaults to STD when unset
            $allowedLabelTypes = ['ENV', 'STD', 'O-Size', 'Pallet', 'OV-Wt'];
            $labelType = isset($row['label_type']) ? trim((string) $row['label_type']) : '';
            $row['label_type'] = in_array($labelType, $allowedLabelTypes, true) ? $labelType : 'STD';

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            $shopifyImage = isset($shopifySkus[$normalizedSku]) ? ($shopifySkus[$normalizedSku]->image_src ?? null) : null;
            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $baseSkuKey = strtoupper(trim(preg_replace('/\s*FBA\s*/i', '', $normalizedSku)));
            $exactSkuKey = strtoupper(trim($normalizedSku));
            $fbaCalc = $fbaShipCalcs->get($baseSkuKey) ?? $fbaShipCalcs->get($exactSkuKey);
            $fbaRow = $fbaSellerByBaseSku->get($baseSkuKey);

            $row['fba_sku'] = ($fbaCalc && $fbaCalc->fba_sku)
                ? $fbaCalc->fba_sku
                : ($fbaRow ? $fbaRow->seller_sku : null);
            $row['fba_ship'] = $fbaCalc && $fbaCalc->fba_ship_calculation !== null
                ? (float) $fbaCalc->fba_ship_calculation
                : null;
            $row['fba_manual_ship'] = $fbaCalc
                ? round((float) $fbaCalc->fba_fee_manual + (float) $fbaCalc->send_cost, 2)
                : null;

            $result[] = $row;
        }

        // Attach dim/wt sibling links from dim_wt_sku_links (same as dim-wt-master)
        try {
            $result = app(\App\Services\DimWtSkuLinkService::class)->attachLinkedSkusToRows($result);
        } catch (\Throwable $e) {
            foreach ($result as &$row) {
                $row['dim_wt_linked_skus'] = [];
            }
            unset($row);
        }

        try {
            $result = app(ComboMultiLabelShipService::class)->applyAndPersistRows($result);
        } catch (\Throwable $e) {
            Log::warning('Shipping Master combo label-qty ship backfill failed: '.$e->getMessage());
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    /**
     * One-time backfill: set Values.label_type = STD for every product
     * that does not yet have a Label Type. Cached so it only runs once.
     */
    private function ensureShippingLabelTypeDefaults(): void
    {
        $cacheKey = 'shipping_master_label_type_std_backfilled';
        if (Cache::get($cacheKey)) {
            return;
        }

        try {
            ProductMaster::query()->orderBy('id')->chunkById(200, function ($products) {
                foreach ($products as $product) {
                    $values = is_array($product->Values)
                        ? $product->Values
                        : (is_string($product->Values) ? json_decode($product->Values, true) : []);
                    if (! is_array($values)) {
                        $values = [];
                    }

                    $current = isset($values['label_type']) ? trim((string) $values['label_type']) : '';
                    if ($current !== '') {
                        continue;
                    }

                    $values['label_type'] = 'STD';
                    $product->Values = $values;
                    $product->save();
                }
            });

            Cache::forever($cacheKey, true);
        } catch (\Throwable $e) {
            Log::warning('Shipping Master label_type STD backfill failed: '.$e->getMessage());
        }
    }

    public function getShippingMasterStatuses()
    {
        try {
            // Get all products and extract status from Values field
            $products = ProductMaster::all();
            $statuses = [];

            foreach ($products as $product) {
                // Get Values from product
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);

                if (is_array($values) && isset($values['status']) && ! empty($values['status'])) {
                    $statuses[] = $values['status'];
                }
            }

            // Get distinct status values and sort them
            $uniqueStatuses = array_values(array_unique($statuses));
            sort($uniqueStatuses);

            return response()->json([
                'success' => true,
                'data' => $uniqueStatuses,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statuses',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateShippingMaster(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        $validated = $request->validate([
            'sku' => 'required|string',
            'ship' => 'nullable|numeric',
            'ship_bb' => 'nullable|numeric',
            'tt_ship' => 'nullable|numeric',
            'temu_ship' => 'nullable|numeric',
            'ebay2_ship' => 'nullable|numeric',
            'label_qty' => 'nullable|integer',
        ]);

        try {
            $product = ProductMaster::where('sku', $validated['sku'])->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found',
                ], 404);
            }

            // Get current Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (! is_array($values)) {
                $values = [];
            }

            // Update shipping fields
            if (isset($validated['ship'])) {
                $values['ship'] = $validated['ship'] !== null && $validated['ship'] !== '' ? (float) $validated['ship'] : null;
            }
            if (isset($validated['ship_bb'])) {
                $values['ship_bb'] = $validated['ship_bb'] !== null && $validated['ship_bb'] !== '' ? (float) $validated['ship_bb'] : null;
            }
            if (isset($validated['tt_ship'])) {
                $values['tt_ship'] = $validated['tt_ship'] !== null && $validated['tt_ship'] !== '' ? (float) $validated['tt_ship'] : null;
            }
            if (isset($validated['temu_ship'])) {
                $values['temu_ship'] = $validated['temu_ship'] !== null && $validated['temu_ship'] !== '' ? (float) $validated['temu_ship'] : null;
            }
            if (isset($validated['ebay2_ship'])) {
                $values['ebay2_ship'] = $validated['ebay2_ship'] !== null && $validated['ebay2_ship'] !== '' ? (float) $validated['ebay2_ship'] : null;
            }
            if (isset($validated['label_qty'])) {
                $values['label_qty'] = $validated['label_qty'] !== null && $validated['label_qty'] !== '' ? (int) $validated['label_qty'] : null;
            }

            app(ComboMultiLabelShipService::class)->syncValidated($product, $values, $validated);

            // Save updated Values
            $product->Values = $values;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Shipping data updated successfully',
                'data' => [
                    'sku' => $product->sku,
                    'ship' => $values['ship'] ?? null,
                    'ship_bb' => $values['ship_bb'] ?? null,
                    'tt_ship' => $values['tt_ship'] ?? null,
                    'temu_ship' => $values['temu_ship'] ?? null,
                    'ebay2_ship' => $values['ebay2_ship'] ?? null,
                    'label_qty' => $values['label_qty'] ?? null,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error updating shipping data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating shipping data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function getSkusForShippingMaster(Request $request)
    {
        try {
            // Get all SKUs that are not parent SKUs
            $skus = ProductMaster::whereNotNull('sku')
                ->where('sku', 'not like', 'PARENT %')
                ->orderBy('sku', 'asc')
                ->get(['sku'])
                ->map(function ($item) {
                    return ['sku' => $item->sku];
                });

            return response()->json([
                'success' => true,
                'data' => $skus,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching SKUs for shipping master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error fetching SKUs: '.$e->getMessage(),
            ], 500);
        }
    }

    public function storeShippingMaster(Request $request)
    {
        $request->headers->set('Accept', 'application/json');

        $validated = $request->validate([
            'sku' => 'required|string',
            'ship' => 'nullable|numeric',
            'ship_bb' => 'nullable|numeric',
            'tt_ship' => 'nullable|numeric',
            'temu_ship' => 'nullable|numeric',
            'ebay2_ship' => 'nullable|numeric',
            'label_qty' => 'nullable|integer',
        ]);

        try {
            $product = ProductMaster::where('sku', $validated['sku'])->first();

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found',
                ], 404);
            }

            // Get current Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (! is_array($values)) {
                $values = [];
            }

            // Update shipping fields
            if (isset($validated['ship'])) {
                $values['ship'] = $validated['ship'] !== null && $validated['ship'] !== '' ? (float) $validated['ship'] : null;
            }
            if (isset($validated['ship_bb'])) {
                $values['ship_bb'] = $validated['ship_bb'] !== null && $validated['ship_bb'] !== '' ? (float) $validated['ship_bb'] : null;
            }
            if (isset($validated['tt_ship'])) {
                $values['tt_ship'] = $validated['tt_ship'] !== null && $validated['tt_ship'] !== '' ? (float) $validated['tt_ship'] : null;
            }
            if (isset($validated['temu_ship'])) {
                $values['temu_ship'] = $validated['temu_ship'] !== null && $validated['temu_ship'] !== '' ? (float) $validated['temu_ship'] : null;
            }
            if (isset($validated['ebay2_ship'])) {
                $values['ebay2_ship'] = $validated['ebay2_ship'] !== null && $validated['ebay2_ship'] !== '' ? (float) $validated['ebay2_ship'] : null;
            }
            if (isset($validated['label_qty'])) {
                $values['label_qty'] = $validated['label_qty'] !== null && $validated['label_qty'] !== '' ? (int) $validated['label_qty'] : null;
            }

            app(ComboMultiLabelShipService::class)->syncValidated($product, $values, $validated);

            // Save updated Values
            $product->Values = $values;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Shipping data saved successfully',
                'data' => [
                    'sku' => $product->sku,
                    'ship' => $values['ship'] ?? null,
                    'ship_bb' => $values['ship_bb'] ?? null,
                    'tt_ship' => $values['tt_ship'] ?? null,
                    'temu_ship' => $values['temu_ship'] ?? null,
                    'ebay2_ship' => $values['ebay2_ship'] ?? null,
                    'label_qty' => $values['label_qty'] ?? null,
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Error saving shipping data: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving shipping data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importShippingMaster(Request $request)
    {
        if (! $this->canImportShippingMaster()) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to import Shipping Master data.',
            ], 403);
        }

        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');
            $extension = strtolower($file->getClientOriginalExtension());

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings
            $columnMap = [
                'sku' => 'sku',
                'ship' => 'ship',
                'ship_bb' => 'ship_bb',
                'temu_ship' => 'temu_ship',
                'ebay2_ship' => 'ebay2_ship',
                'label_qty' => 'label_qty',
            ];

            // Find column indices
            $columnIndices = [];
            foreach ($columnMap as $key => $value) {
                $index = array_search($key, $headers);
                if ($index !== false) {
                    $columnIndices[$value] = $index;
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update SHIP if column exists and has value
                if (isset($columnIndices['ship']) && isset($row[$columnIndices['ship']])) {
                    $shipValue = trim($row[$columnIndices['ship']]);
                    if ($shipValue !== '') {
                        $values['ship'] = $shipValue;
                        $hasChanges = true;
                    }
                }

                // Update SHIP BB if column exists and has value
                if (isset($columnIndices['ship_bb']) && isset($row[$columnIndices['ship_bb']])) {
                    $shipBbValue = trim($row[$columnIndices['ship_bb']]);
                    if ($shipBbValue !== '') {
                        $values['ship_bb'] = $shipBbValue;
                        $hasChanges = true;
                    }
                }

                // Update TEMU SHIP if column exists and has value
                if (isset($columnIndices['temu_ship']) && isset($row[$columnIndices['temu_ship']])) {
                    $temuShipValue = trim($row[$columnIndices['temu_ship']]);
                    if ($temuShipValue !== '') {
                        $values['temu_ship'] = $temuShipValue;
                        $hasChanges = true;
                    }
                }

                // Update EBAY2 SHIP if column exists and has value
                if (isset($columnIndices['ebay2_ship']) && isset($row[$columnIndices['ebay2_ship']])) {
                    $ebay2ShipValue = trim($row[$columnIndices['ebay2_ship']]);
                    if ($ebay2ShipValue !== '') {
                        $values['ebay2_ship'] = $ebay2ShipValue;
                        $hasChanges = true;
                    }
                }

                // Update Label QTY if column exists and has value
                if (isset($columnIndices['label_qty']) && isset($row[$columnIndices['label_qty']])) {
                    $labelQtyValue = trim($row[$columnIndices['label_qty']]);
                    if ($labelQtyValue !== '') {
                        // Convert to numeric if it's a number
                        $values['label_qty'] = is_numeric($labelQtyValue) ? (int) $labelQtyValue : $labelQtyValue;
                        $hasChanges = true;
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $values = app(ComboMultiLabelShipService::class)
                        ->applyToValues((string) $product->sku, (string) ($product->parent ?? ''), $values);
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('Shipping Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function generalSpecificMaster()
    {
        return view('general-specific-master');
    }

    public function getGeneralSpecificMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            $shopifyImage = $shopifySkus[$normalizedSku]->image_src ?? null;
            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function updateGeneralSpecificMaster(Request $request)
    {
        if (is_array($request->input('skus')) && count($request->input('skus')) > 1) {
            return $this->bulkUpdateGeneralSpecificMaster($request);
        }

        try {
            $validated = $request->validate([
                'product_id' => 'required|integer',
                'sku' => 'required|string',
                'parent' => 'nullable|string',
                'brand' => 'nullable|string',
                'handling_time' => 'nullable|string',
                'country_of_origin' => 'nullable|string',
                'warranty' => 'nullable|string',
                'prop_warning' => 'nullable|string',
                'condition' => 'nullable|string',
            ]);

            // Find the product
            $product = ProductMaster::find($validated['product_id']);

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found.',
                ], 404);
            }

            // Get existing Values or create new array
            $values = is_array($product->Values) ? $product->Values :
                     (is_string($product->Values) ? json_decode($product->Values, true) : []);

            if (! is_array($values)) {
                $values = [];
            }

            // Update the specific fields in Values
            if (isset($validated['brand'])) {
                $values['brand'] = $validated['brand'];
            }
            if (isset($validated['handling_time'])) {
                $values['handling_time'] = $validated['handling_time'];
            }
            if (isset($validated['country_of_origin'])) {
                $values['country_of_origin'] = $validated['country_of_origin'];
            }
            if (isset($validated['warranty'])) {
                $values['warranty'] = $validated['warranty'];
            }
            if (isset($validated['prop_warning'])) {
                $values['prop_warning'] = $validated['prop_warning'];
            }
            if (isset($validated['condition'])) {
                $values['condition'] = $validated['condition'];
                $values['Condition'] = $validated['condition']; // Also update capitalized version
            }

            // Save the updated Values
            $product->Values = $values;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'General Specific Master updated successfully',
                'data' => $product,
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating General Specific Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Apply filled general-specific fields to every selected SKU.
     * A blank field is left unchanged on that row.
     */
    private function bulkUpdateGeneralSpecificMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'skus' => 'required|array|min:2|max:5000',
                'skus.*' => 'required|string|max:255',
                'brand' => 'nullable|string',
                'handling_time' => 'nullable|string',
                'country_of_origin' => 'nullable|string',
                'warranty' => 'nullable|string',
                'prop_warning' => 'nullable|string',
                'condition' => 'nullable|string',
            ]);

            $updates = [];
            foreach (['brand', 'handling_time', 'country_of_origin', 'warranty', 'prop_warning', 'condition'] as $field) {
                $value = trim((string) ($validated[$field] ?? ''));
                if ($value !== '') {
                    $updates[$field] = $value;
                }
            }
            if ($updates === []) {
                return response()->json([
                    'success' => false,
                    'message' => 'Enter at least one field. Blank fields are left unchanged.',
                ], 422);
            }

            $skus = array_values(array_unique(array_map(static fn ($sku) => trim((string) $sku), $validated['skus'])));
            $products = ProductMaster::query()->whereIn('sku', $skus)->get();
            $updated = 0;
            foreach ($products as $product) {
                $values = is_array($product->Values) ? $product->Values :
                    (is_string($product->Values) ? json_decode($product->Values, true) : []);
                if (! is_array($values)) {
                    $values = [];
                }
                foreach ($updates as $field => $value) {
                    $values[$field] = $value;
                    if ($field === 'condition') {
                        $values['Condition'] = $value;
                    }
                }
                $product->Values = $values;
                $product->save();
                $updated++;
            }

            return response()->json([
                'success' => true,
                'message' => 'Updated '.$updated.' row'.($updated === 1 ? '' : 's').'.',
                'updated' => $updated,
            ]);
        } catch (\Exception $e) {
            Log::error('Error bulk updating General Specific Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error updating data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function storeGeneralSpecificMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'brand' => 'nullable|string',
                'handling_time' => 'nullable|string',
                'country_of_origin' => 'nullable|string',
                'warranty' => 'nullable|string',
                'prop_warning' => 'nullable|string',
                'condition' => 'nullable|string',
            ]);

            // Get the product by SKU to retrieve parent
            $existingProduct = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Check if product with same SKU already has general specific data
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                // Check if any general specific fields already exist
                $hasGeneralSpecificData = ! empty($existingValues['brand']) ||
                                         ! empty($existingValues['handling_time']) ||
                                         ! empty($existingValues['country_of_origin']) ||
                                         ! empty($existingValues['warranty']) ||
                                         ! empty($existingValues['prop_warning']) ||
                                         ! empty($existingValues['condition']);

                if ($hasGeneralSpecificData) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has general specific data. Please use edit instead.',
                    ], 409);
                }
            }

            // Prepare Values array with general specific fields
            $values = [];

            if (! empty($validated['brand'])) {
                $values['brand'] = $validated['brand'];
            }
            if (! empty($validated['handling_time'])) {
                $values['handling_time'] = $validated['handling_time'];
            }
            if (! empty($validated['country_of_origin'])) {
                $values['country_of_origin'] = $validated['country_of_origin'];
            }
            if (! empty($validated['warranty'])) {
                $values['warranty'] = $validated['warranty'];
            }
            if (! empty($validated['prop_warning'])) {
                $values['prop_warning'] = $validated['prop_warning'];
            }
            if (! empty($validated['condition'])) {
                $values['condition'] = $validated['condition'];
                $values['Condition'] = $validated['condition']; // Also set capitalized version
            }

            // Update existing product or create new one
            if ($existingProduct) {
                // Merge with existing Values
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if (! is_array($existingValues)) {
                    $existingValues = [];
                }

                $mergedValues = array_merge($existingValues, $values);
                $existingProduct->Values = $mergedValues;
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                // Create new product (shouldn't happen if SKU dropdown is working correctly)
                $product = ProductMaster::create([
                    'sku' => $validated['sku'],
                    'parent' => $parent,
                    'Values' => ! empty($values) ? $values : null,
                ]);
            }

            // If parent exists, also create/update the parent row
            if ($parent) {
                $parentSku = 'PARENT '.$parent;
                $parentRow = ProductMaster::where('sku', $parentSku)
                    ->where('parent', $parent)
                    ->first();

                if (! $parentRow) {
                    ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $parent,
                        'Values' => null,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'General Specific Data added successfully',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error storing General Specific Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importGeneralSpecificMaster(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings
            $columnMap = [
                'sku' => 'sku',
                'brand' => 'brand',
                'handling_time' => 'handling_time',
                'country_of_origin' => 'country_of_origin',
                'warranty' => 'warranty',
                'prop_warning' => 'prop_warning',
                'condition' => 'condition',
            ];

            // Find column indices
            $columnIndices = [];
            foreach ($columnMap as $key => $value) {
                $index = array_search($key, $headers);
                if ($index !== false) {
                    $columnIndices[$value] = $index;
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)
                    ->where('sku', 'NOT LIKE', 'PARENT %')
                    ->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update Brand if column exists and has value
                if (isset($columnIndices['brand']) && isset($row[$columnIndices['brand']])) {
                    $brandValue = trim($row[$columnIndices['brand']]);
                    if ($brandValue !== '') {
                        $values['brand'] = $brandValue;
                        $hasChanges = true;
                    }
                }

                // Update Handling Time if column exists and has value
                if (isset($columnIndices['handling_time']) && isset($row[$columnIndices['handling_time']])) {
                    $handlingTimeValue = trim($row[$columnIndices['handling_time']]);
                    if ($handlingTimeValue !== '') {
                        $values['handling_time'] = $handlingTimeValue;
                        $hasChanges = true;
                    }
                }

                // Update Country of Origin if column exists and has value
                if (isset($columnIndices['country_of_origin']) && isset($row[$columnIndices['country_of_origin']])) {
                    $countryOfOriginValue = trim($row[$columnIndices['country_of_origin']]);
                    if ($countryOfOriginValue !== '') {
                        $values['country_of_origin'] = $countryOfOriginValue;
                        $hasChanges = true;
                    }
                }

                // Update Warranty if column exists and has value
                if (isset($columnIndices['warranty']) && isset($row[$columnIndices['warranty']])) {
                    $warrantyValue = trim($row[$columnIndices['warranty']]);
                    if ($warrantyValue !== '') {
                        $values['warranty'] = $warrantyValue;
                        $hasChanges = true;
                    }
                }

                // Update Prop Warning if column exists and has value
                if (isset($columnIndices['prop_warning']) && isset($row[$columnIndices['prop_warning']])) {
                    $propWarningValue = trim($row[$columnIndices['prop_warning']]);
                    if ($propWarningValue !== '') {
                        $values['prop_warning'] = $propWarningValue;
                        $hasChanges = true;
                    }
                }

                // Update Condition if column exists and has value
                if (isset($columnIndices['condition']) && isset($row[$columnIndices['condition']])) {
                    $conditionValue = trim($row[$columnIndices['condition']]);
                    if ($conditionValue !== '') {
                        $values['condition'] = $conditionValue;
                        $values['Condition'] = $conditionValue; // Also update capitalized version
                        $hasChanges = true;
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('General Specific Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function getSkusForDropdown(Request $request)
    {
        try {
            // Fetch distinct SKUs from ProductMaster, excluding PARENT rows
            $skus = ProductMaster::where('sku', 'NOT LIKE', 'PARENT %')
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->select('sku', 'parent')
                ->orderBy('sku', 'asc')
                ->get()
                ->unique('sku')
                ->values()
                ->map(function ($item) {
                    return [
                        'sku' => $this->normalizeSkuDisplayValue($item->sku),
                        'parent' => $this->normalizeSkuDisplayValue($item->parent),
                    ];
                });

            return response()->json([
                'success' => true,
                'data' => $skus,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching SKUs: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error fetching SKUs: '.$e->getMessage(),
            ], 500);
        }
    }

    public function complianceMaster()
    {
        return view('compliance-master');
    }

    /** Dedicated "Compliance <Badge>" page: the Compliance Masters table limited to one field. */
    public function compliancePage(string $slug)
    {
        $page = \App\Support\Compliance\CompliancePages::all()[$slug] ?? abort(404);

        return view('compliance-master', [
            'complianceField' => $page['field'],
            'complianceTitle' => $page['title'],
            'complianceLabel' => $page['label'],
        ]);
    }

    public function packingInstructionsMaster()
    {
        return view('packing_instructions');
    }

    /**
     * Keys stored in product_master.Values for the Packing Instructions master grid.
     *
     * @return list<string>
     */
    private function packingInstructionsValueKeys(): array
    {
        return [
            'packing_box_spec',
            'packing_units_ctn',
            'packing_fragile',
            'packing_seal_method',
            'packing_instructions',
            'packing_sheet_url',
            'packing_cdr_path',
        ];
    }

    /**
     * True when any packing-instructions field is non-empty (Add should use Edit instead).
     */
    private function packingInstructionsRowHasFieldKeys(array $values): bool
    {
        foreach ($this->packingInstructionsValueKeys() as $k) {
            if (! array_key_exists($k, $values)) {
                continue;
            }
            if (trim((string) ($values[$k] ?? '')) !== '') {
                return true;
            }
        }

        return count($this->normalizePackingImagesList($values)) > 0;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    private function mergePackingInstructionsFieldsFromRequest(array $validated): array
    {
        $out = [];
        foreach ($this->packingInstructionsValueKeys() as $field) {
            $raw = $validated[$field] ?? '';
            $out[$field] = $raw !== null ? trim((string) $raw) : '';
        }

        return $out;
    }

    public function storePackingInstructionsMaster(Request $request)
    {
        try {
            $rules = ['sku' => 'required|string'];
            foreach ($this->packingInstructionsValueKeys() as $k) {
                $rules[$k] = 'nullable|string|max:2000';
            }
            $validated = $request->validate($rules);

            $existingProduct = $this->findProductMasterBySkuForCompliance($validated['sku']);
            $parent = $existingProduct ? $existingProduct->parent : null;

            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                    (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if ($this->packingInstructionsRowHasFieldKeys(is_array($existingValues) ? $existingValues : [])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has packing instructions. Please use edit instead.',
                    ], 409);
                }
            }

            $patch = $this->mergePackingInstructionsFieldsFromRequest($validated);

            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                    (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);
                if (! is_array($existingValues)) {
                    $existingValues = [];
                }
                $existingProduct->Values = array_merge($existingValues, $patch);
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                $canonicalSku = $this->normalizeSkuDisplayValue($validated['sku']);
                $product = ProductMaster::create([
                    'sku' => $canonicalSku !== '' ? $canonicalSku : $validated['sku'],
                    'parent' => $parent,
                    'Values' => $patch,
                ]);
            }

            if ($parent) {
                $parentSku = 'PARENT '.$parent;
                $parentRow = ProductMaster::where('sku', $parentSku)
                    ->where('parent', $parent)
                    ->first();
                if (! $parentRow) {
                    ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $parent,
                        'Values' => null,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Packing instructions saved successfully',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error storing Packing Instructions Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updatePackingInstructionsMaster(Request $request)
    {
        try {
            $rules = ['sku' => 'required|string'];
            foreach ($this->packingInstructionsValueKeys() as $k) {
                $rules[$k] = 'nullable|string|max:2000';
            }
            $validated = $request->validate($rules);

            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found for this SKU.',
                ], 404);
            }

            $existingValues = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }

            $patch = $this->mergePackingInstructionsFieldsFromRequest($validated);
            foreach ($patch as $k => $v) {
                $existingValues[$k] = $v;
            }
            $product->Values = $existingValues;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Packing instructions updated successfully.',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating Packing Instructions Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function clearPackingInstructionsMaster(Request $request)
    {
        try {
            $validated = $request->validate(['sku' => 'required|string']);
            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found for this SKU.',
                ], 404);
            }

            $existingValues = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }
            $this->deletePackingInstructionImageFilesFromValues($existingValues);
            $this->deletePackingCdrStoredFileIfAny($existingValues['packing_cdr_path'] ?? null);
            unset($existingValues['packing_images']);
            foreach ($this->packingInstructionsValueKeys() as $k) {
                unset($existingValues[$k]);
            }
            $product->Values = $existingValues;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'Packing instructions cleared for this SKU.',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error clearing Packing Instructions Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error clearing data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<array{id: string, path: string, name: string, uploaded_at: string}>
     */
    private function normalizePackingImagesList(array $values): array
    {
        $raw = $values['packing_images'] ?? [];
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $p = trim($item);
                $out[] = [
                    'id' => 'legacy-'.md5($p),
                    'path' => $p,
                    'name' => basename($p),
                    'uploaded_at' => '',
                ];

                continue;
            }
            if (is_array($item) && ! empty($item['path'])) {
                $out[] = [
                    'id' => isset($item['id']) && is_string($item['id']) ? $item['id'] : (string) Str::uuid(),
                    'path' => trim((string) $item['path']),
                    'name' => isset($item['name']) ? (string) $item['name'] : basename((string) $item['path']),
                    'uploaded_at' => isset($item['uploaded_at']) ? (string) $item['uploaded_at'] : '',
                ];
            }
        }

        return $out;
    }

    private function packingImageDiskRelativePath(string $storagePath): ?string
    {
        $s = trim($storagePath);
        if ($s === '') {
            return null;
        }
        $s = ltrim($s, '/');
        if (str_starts_with($s, 'storage/')) {
            return substr($s, strlen('storage/'));
        }

        return $s;
    }

    /**
     * @param  mixed  $storagePath  Values JSON path like storage/packing_instruction_cdr/…
     */
    private function deletePackingCdrStoredFileIfAny($storagePath): void
    {
        if (! is_string($storagePath) || trim($storagePath) === '') {
            return;
        }
        $rel = $this->packingImageDiskRelativePath($storagePath);
        if ($rel && Storage::disk('public')->exists($rel)) {
            Storage::disk('public')->delete($rel);
        }
    }

    /**
     * @param  list<array{id: string, path: string, name: string, uploaded_at: string}>  $images
     */
    private function deletePackingInstructionImageFilesFromValues(array $values): void
    {
        foreach ($this->normalizePackingImagesList($values) as $img) {
            $rel = $this->packingImageDiskRelativePath($img['path']);
            if ($rel && Storage::disk('public')->exists($rel)) {
                Storage::disk('public')->delete($rel);
            }
        }
    }

    private function packingImagePublicUrl(string $storagePath): string
    {
        $s = trim($storagePath);
        if ($s === '') {
            return '';
        }
        if (str_starts_with($s, 'http://') || str_starts_with($s, 'https://')) {
            return $s;
        }

        return '/'.ltrim($s, '/');
    }

    /**
     * Itm pkg Cover: Values.item_pkg_cover, else first packing_images entry.
     *
     * @param  array<string, mixed>  $values
     */
    private function resolveItemPkgCoverUrl(array $values): ?string
    {
        $direct = trim((string) ($values['item_pkg_cover'] ?? ''));
        if ($direct !== '') {
            $url = $this->packingImagePublicUrl($direct);

            return $url !== '' ? $url : null;
        }

        $raw = $values['packing_images'] ?? [];
        if (! is_array($raw) || $raw === []) {
            return null;
        }

        $first = $raw[0] ?? null;
        if (is_string($first) && trim($first) !== '') {
            $url = $this->packingImagePublicUrl($first);

            return $url !== '' ? $url : null;
        }
        if (is_array($first) && ! empty($first['path'])) {
            $url = $this->packingImagePublicUrl((string) $first['path']);

            return $url !== '' ? $url : null;
        }

        return null;
    }

    public function listPackingInstructionImages(Request $request)
    {
        $request->validate(['sku' => 'required|string']);
        $product = $this->findProductMasterBySkuForCompliance($request->input('sku'));
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }
        $values = is_array($product->Values) ? $product->Values
            : (is_string($product->Values) ? json_decode($product->Values, true) : []);
        if (! is_array($values)) {
            $values = [];
        }
        $images = $this->normalizePackingImagesList($values);
        $payload = array_map(function (array $img) {
            return [
                'id' => $img['id'],
                'path' => $img['path'],
                'name' => $img['name'],
                'uploaded_at' => $img['uploaded_at'],
                'url' => $this->packingImagePublicUrl($img['path']),
            ];
        }, $images);

        return response()->json(['success' => true, 'images' => $payload]);
    }

    public function uploadPackingInstructionImage(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'image' => 'required|file|image|max:10240',
            ]);
            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
            if (! $product) {
                return response()->json(['success' => false, 'message' => 'Product not found for this SKU.'], 404);
            }

            $needle = $this->normalizeSkuDisplayValue($validated['sku']);
            $folder = 'packing_instruction_images/'.substr(hash('sha256', $needle !== '' ? $needle : $validated['sku']), 0, 20);
            $stored = $request->file('image')->store($folder, 'public');
            $storagePath = 'storage/'.$stored;

            $existingValues = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }
            $list = $this->normalizePackingImagesList($existingValues);
            $entry = [
                'id' => (string) Str::uuid(),
                'path' => $storagePath,
                'name' => $request->file('image')->getClientOriginalName(),
                'uploaded_at' => now()->toIso8601String(),
            ];
            $list[] = $entry;
            $existingValues['packing_images'] = $list;
            $product->Values = $existingValues;
            $product->save();

            return response()->json([
                'success' => true,
                'id' => $entry['id'],
                'path' => $entry['path'],
                'url' => $this->packingImagePublicUrl($entry['path']),
                'name' => $entry['name'],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Packing instruction image upload: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Upload failed: '.$e->getMessage()], 500);
        }
    }

    public function deletePackingInstructionImage(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'id' => 'required|string',
            ]);
            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
            if (! $product) {
                return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
            }
            $existingValues = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }
            $list = $this->normalizePackingImagesList($existingValues);
            $found = null;
            $next = [];
            foreach ($list as $img) {
                if ($img['id'] === $validated['id']) {
                    $found = $img;
                } else {
                    $next[] = $img;
                }
            }
            if (! $found) {
                return response()->json(['success' => false, 'message' => 'Image not found.'], 404);
            }
            $rel = $this->packingImageDiskRelativePath($found['path']);
            if ($rel && Storage::disk('public')->exists($rel)) {
                Storage::disk('public')->delete($rel);
            }
            if ($next === []) {
                unset($existingValues['packing_images']);
            } else {
                $existingValues['packing_images'] = $next;
            }
            $product->Values = $existingValues;
            $product->save();

            return response()->json(['success' => true, 'message' => 'Image removed.']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            Log::error('Packing instruction image delete: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function uploadPackingInstructionCdr(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'cdr' => 'required|file|max:51200',
            ]);
            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
            if (! $product) {
                return response()->json(['success' => false, 'message' => 'Product not found for this SKU.'], 404);
            }

            $existingValues = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }

            $oldPath = $existingValues['packing_cdr_path'] ?? null;
            $this->deletePackingCdrStoredFileIfAny($oldPath);

            $needle = $this->normalizeSkuDisplayValue($validated['sku']);
            $folder = 'packing_instruction_cdr/'.substr(hash('sha256', $needle !== '' ? $needle : $validated['sku']), 0, 20);
            $stored = $request->file('cdr')->store($folder, 'public');
            $storagePath = 'storage/'.$stored;

            $existingValues['packing_cdr_path'] = $storagePath;
            $product->Values = $existingValues;
            $product->save();

            return response()->json([
                'success' => true,
                'path' => $storagePath,
                'url' => $this->packingImagePublicUrl($storagePath),
                'name' => $request->file('cdr')->getClientOriginalName(),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Packing instruction CDR upload: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Upload failed: '.$e->getMessage()], 500);
        }
    }

    public function deletePackingInstructionCdr(Request $request)
    {
        try {
            $validated = $request->validate(['sku' => 'required|string']);
            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
            if (! $product) {
                return response()->json(['success' => false, 'message' => 'Product not found for this SKU.'], 404);
            }
            $existingValues = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }
            $this->deletePackingCdrStoredFileIfAny($existingValues['packing_cdr_path'] ?? null);
            unset($existingValues['packing_cdr_path']);
            $product->Values = $existingValues;
            $product->save();

            return response()->json(['success' => true, 'message' => 'Design file removed.']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            Log::error('Packing instruction CDR delete: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function aiDefectScanPackingImage(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string',
            'id' => 'required|string',
        ]);
        $apiKey = config('services.openai.key');
        if (! $apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'OpenAI is not configured. Set OPENAI_API_KEY in .env to enable AI defect detection.',
            ], 503);
        }
        $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }
        $values = is_array($product->Values) ? $product->Values
            : (is_string($product->Values) ? json_decode($product->Values, true) : []);
        if (! is_array($values)) {
            $values = [];
        }
        $list = $this->normalizePackingImagesList($values);
        $found = null;
        foreach ($list as $img) {
            if ($img['id'] === $validated['id']) {
                $found = $img;
                break;
            }
        }
        if (! $found) {
            return response()->json(['success' => false, 'message' => 'Image not found.'], 404);
        }
        $rel = $this->packingImageDiskRelativePath($found['path']);
        if (! $rel || ! Storage::disk('public')->exists($rel)) {
            return response()->json(['success' => false, 'message' => 'Image file missing on server.'], 404);
        }
        $bytes = Storage::disk('public')->get($rel);
        $mime = Storage::disk('public')->mimeType($rel) ?: 'image/jpeg';
        if (! str_starts_with((string) $mime, 'image/')) {
            return response()->json(['success' => false, 'message' => 'Not an image file.'], 422);
        }
        $b64 = base64_encode($bytes);
        $model = (string) config('services.openai.packing_vision_model', 'gpt-4o-mini');
        $prompt = <<<'PROMPT'
You are an expert retail packaging QC inspector. Analyze this product/packaging photo for visible defects relevant to shipping and customer experience.

Look for: dents, tears, crushing, stains, moisture, poor sealing/tape, wrong or missing labels, barcode/label readability issues, color mismatch vs expected packaging, foreign objects, dust, and any damage that could cause returns.

Respond with ONLY valid JSON (no markdown) in this exact shape:
{"severity":"none|low|medium|high","summary":"one short paragraph","defects":[{"type":"string","detail":"string","confidence":"high|medium|low"}],"recommendations":["string"]}
If the image is unclear, say so in summary and lower confidence.
PROMPT;

        try {
            $response = Http::withHeaders(OpenAiRequest::authHeaders())
                ->timeout(120)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => $model,
                    'max_tokens' => 900,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $prompt],
                                [
                                    'type' => 'image_url',
                                    'image_url' => [
                                        'url' => 'data:'.$mime.';base64,'.$b64,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]);
            if (! $response->successful()) {
                Log::warning('OpenAI packing vision error', ['body' => $response->body()]);

                return response()->json([
                    'success' => false,
                    'message' => 'AI service error: '.$response->json('error.message', 'Request failed'),
                ], 502);
            }
            $text = $response->json('choices.0.message.content');
            if (! is_string($text) || trim($text) === '') {
                return response()->json(['success' => false, 'message' => 'Empty AI response.'], 502);
            }
            $text = trim($text);
            $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
            $text = preg_replace('/\s*```$/', '', $text);
            $decoded = json_decode($text, true);
            if (! is_array($decoded)) {
                return response()->json([
                    'success' => true,
                    'raw' => $text,
                    'parsed' => null,
                    'message' => 'AI returned non-JSON; see raw text.',
                ]);
            }

            return response()->json([
                'success' => true,
                'analysis' => $decoded,
                'model' => $model,
            ]);
        } catch (\Exception $e) {
            Log::error('AI packing defect scan: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Decode HTML entities (e.g. &nbsp;), replace Unicode spaces with ASCII space, collapse whitespace.
     * Used for compliance master display and for matching SKUs that were stored with entity/nbsp text.
     */
    private function normalizeSkuDisplayValue(?string $value): string
    {
        if ($value === null) {
            return '';
        }
        $s = trim((string) $value);
        if ($s === '') {
            return '';
        }
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace("\u{00A0}", ' ', $s);
        $s = preg_replace('/[\x{2000}-\x{200B}\x{202F}\x{205F}\x{3000}]/u', ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s);

        return trim($s);
    }

    /**
     * Resolve a product row by SKU when the request may use normalized spacing but DB still holds &nbsp; / NBSP.
     */
    private function findProductMasterBySkuForCompliance(string $sku): ?ProductMaster
    {
        $needle = $this->normalizeSkuDisplayValue($sku);
        if ($needle === '') {
            return null;
        }

        $nonParent = fn () => ProductMaster::query()->where('sku', 'NOT LIKE', 'PARENT %');

        $direct = $nonParent()->where('sku', $sku)->first();
        if ($direct) {
            return $direct;
        }

        $directNorm = $nonParent()->where('sku', $needle)->first();
        if ($directNorm) {
            return $directNorm;
        }

        foreach ($nonParent()->whereNotNull('sku')->where('sku', '!=', '')->cursor() as $product) {
            if ($this->normalizeSkuDisplayValue($product->sku) === $needle) {
                return $product;
            }
        }

        return null;
    }

    public function getComplianceMasterData(Request $request)
    {
        $products = ProductMaster::query()
            ->select(['id', 'parent', 'sku', 'Values'])
            ->orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        $shopifySkus = ShopifySku::query()
            ->select(['sku', 'inv', 'image_src'])
            ->get()
            ->keyBy(function ($item) {
                return $this->normalizeSkuDisplayValue($item->sku);
            });

        $fieldKeys = ComplianceMasterBadgeCalculator::FIELD_KEYS;
        $result = [];
        foreach ($products as $product) {
            $values = $product->Values;
            if (is_string($values)) {
                $values = json_decode($values, true);
            }
            if (! is_array($values)) {
                $values = [];
            }

            $row = [
                'id' => $product->id,
                'Parent' => $this->normalizeSkuDisplayValue($product->parent),
                'SKU' => $this->normalizeSkuDisplayValue($product->sku),
            ];
            foreach ($fieldKeys as $key) {
                $row[$key] = $values[$key] ?? null;
                [$img, $pdf] = ComplianceMasterBadgeCalculator::fieldFiles($values, $key);
                $row[$key.'_img'] = $img !== '' ? $img : null;
                $row[$key.'_pdf'] = $pdf !== '' ? $pdf : null;
            }

            $normalizedSku = $row['SKU'];
            $shopifyData = $shopifySkus[$normalizedSku] ?? null;
            $row['ctn_instructions'] = isset($values['ctn_instructions'])
                ? mb_substr(trim((string) $values['ctn_instructions']), 0, 100)
                : '';
            $row['shopify_inv'] = ($shopifyData && $shopifyData->inv !== null) ? (float) $shopifyData->inv : 0;
            $shopifyImage = $shopifyData ? ($shopifyData->image_src ?? null) : null;
            $localImage = isset($values['image_path']) && $values['image_path'] ? $values['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage;
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim((string) $localImage, '/');
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        $result = $this->attachComplianceSupplierColumns($result);

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    /**
     * Supplier name + email for compliance rows: SKU from mfrg_progress (same as Dim/Wt / Forecast),
     * then name/email from the suppliers table used by /supplier.list.
     *
     * @param  list<array<string, mixed>>  $result
     * @return list<array<string, mixed>>
     */
    private function attachComplianceSupplierColumns(array $result): array
    {
        $normalizeSku = function (?string $sku): string {
            return strtoupper($this->normalizeSkuDisplayValue($sku));
        };
        $compactSku = static function (string $sku): string {
            return str_replace(' ', '', $sku);
        };

        $supplierBySku = [];
        $supplierBySkuCompact = [];
        if (Schema::hasTable('mfrg_progress')) {
            $query = DB::table('mfrg_progress')->whereNotNull('supplier')->whereRaw("TRIM(supplier) != ''");
            if (Schema::hasColumn('mfrg_progress', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            foreach ($query->get(['sku', 'supplier']) as $row) {
                $key = $normalizeSku($row->sku ?? '');
                $name = trim((string) ($row->supplier ?? ''));
                if ($key === '' || $name === '') {
                    continue;
                }
                $supplierBySku[$key] = $name;
                $supplierBySkuCompact[$compactSku($key)] = $name;
            }
        }

        $byName = [];
        $byAlias = [];
        $bySupplierSku = [];
        $remember = static function (array &$map, string $key, array $payload): void {
            if ($key === '') {
                return;
            }
            $existing = $map[$key] ?? null;
            if ($existing === null || (($payload['email'] ?? '') !== '' && ($existing['email'] ?? '') === '')) {
                $map[$key] = $payload;
            }
        };
        foreach (Supplier::query()->get(['name', 'alias', 'email', 'sku']) as $supplier) {
            $name = trim((string) ($supplier->name ?? ''));
            $email = trim((string) ($supplier->email ?? ''));
            $payload = ['name' => $name, 'email' => $email];
            if ($name !== '') {
                $remember($byName, strtoupper($name), $payload);
            }
            $alias = trim((string) ($supplier->alias ?? ''));
            if ($alias !== '') {
                $remember($byAlias, strtoupper($alias), $payload);
            }
            $skuTokens = preg_split('/\s*,\s*/', (string) ($supplier->sku ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($skuTokens as $skuToken) {
                $skuKey = $normalizeSku($skuToken);
                if ($skuKey === '') {
                    continue;
                }
                $remember($bySupplierSku, $skuKey, $payload);
                $remember($bySupplierSku, $compactSku($skuKey), $payload);
            }
        }

        foreach ($result as &$row) {
            $skuKey = $normalizeSku($row['SKU'] ?? '');
            $fromMfrg = '';
            if ($skuKey !== '') {
                $fromMfrg = $supplierBySku[$skuKey]
                    ?? $supplierBySkuCompact[$compactSku($skuKey)]
                    ?? '';
            }

            $match = null;
            if ($fromMfrg !== '') {
                $want = strtoupper($fromMfrg);
                $match = $byName[$want] ?? $byAlias[$want] ?? null;
            }
            if ($match === null && $skuKey !== '') {
                $match = $bySupplierSku[$skuKey]
                    ?? $bySupplierSku[$compactSku($skuKey)]
                    ?? null;
            }

            $row['supplier'] = trim((string) (($match['name'] ?? '') !== '' ? $match['name'] : $fromMfrg));
            $row['supplier_email'] = trim((string) ($match['email'] ?? ''));
        }
        unset($row);

        return $result;
    }

    /**
     * Upload image for a compliance field (Battery, Wireless, …). Returns storage path for Values JSON.
     */
    public function uploadComplianceFieldImage(Request $request)
    {
        try {
            $validated = $request->validate([
                'field' => 'required|string|in:'.implode(',', ComplianceMasterBadgeCalculator::FIELD_KEYS),
                'image' => 'required|file|image|max:5120',
            ]);

            $path = $request->file('image')->store('compliance_field_images', 'public');
            $storagePath = 'storage/'.$path;

            return response()->json([
                'success' => true,
                'path' => $storagePath,
                'url' => '/'.ltrim($storagePath, '/'),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Compliance field image upload: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Upload failed: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Upload PDF for a compliance REQ field. Returns storage path for Values JSON (same pattern as *_img).
     */
    public function uploadComplianceFieldPdf(Request $request)
    {
        try {
            $request->validate([
                'field' => 'required|string|in:'.implode(',', ComplianceMasterBadgeCalculator::FIELD_KEYS),
                'pdf' => 'required|file|mimes:pdf|max:15360',
            ]);

            $path = $request->file('pdf')->store('compliance_field_pdfs', 'public');
            $storagePath = 'storage/'.$path;

            return response()->json([
                'success' => true,
                'path' => $storagePath,
                'url' => '/'.ltrim($storagePath, '/'),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Compliance field PDF upload: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Upload failed: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove an uploaded compliance image or PDF from Values and public storage.
     */
    public function deleteComplianceFieldFile(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'field' => 'required|string|in:'.implode(',', ComplianceMasterBadgeCalculator::FIELD_KEYS),
                'kind' => 'required|string|in:image,pdf',
            ]);

            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);
            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found for this SKU.',
                ], 404);
            }

            $values = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($values)) {
                $values = [];
            }

            $field = $validated['field'];
            $pathKey = $validated['kind'] === 'pdf' ? $field.'_pdf' : $field.'_img';
            [$resolvedImg, $resolvedPdf] = ComplianceMasterBadgeCalculator::fieldFiles($values, $field);
            $storedPath = $validated['kind'] === 'pdf' ? $resolvedPdf : $resolvedImg;
            if ($storedPath === '') {
                $storedPath = trim((string) ($values[$pathKey] ?? ''));
            }

            $clearKeys = $validated['kind'] === 'pdf'
                ? [$field.'_pdf', $field.'_PDF', ucfirst($field).'_pdf']
                : [$field.'_img', $field.'_image', $field.'_Image', ucfirst($field).'_img', ucfirst($field).'_image'];
            foreach ($clearKeys as $clearKey) {
                $values[$clearKey] = '';
            }

            $currentVal = trim((string) ($values[$field] ?? ''));
            $valueIsThisFile = $currentVal !== ''
                && strcasecmp($currentVal, $storedPath) === 0;
            if ($valueIsThisFile) {
                $values[$field] = 'REQ';
            }

            $product->Values = $values;
            $product->save();

            $this->deleteComplianceStoredPublicFile($storedPath);

            self::forgetMissingComplianceSidebarCountCache();

            return response()->json([
                'success' => true,
                'message' => 'File removed.',
                'sku' => $validated['sku'],
                'field' => $field,
                'kind' => $validated['kind'],
                $pathKey => '',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Compliance field file delete: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Delete failed: '.$e->getMessage(),
            ], 500);
        }
    }

    private function deleteComplianceStoredPublicFile(string $storedPath): void
    {
        $path = trim(str_replace('\\', '/', $storedPath));
        if ($path === '') {
            return;
        }
        $path = preg_replace('#^/+#', '', $path) ?? $path;
        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }
        if (! str_starts_with($path, 'compliance_field_images/')
            && ! str_starts_with($path, 'compliance_field_pdfs/')) {
            return;
        }

        try {
            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        } catch (\Throwable $e) {
            Log::info('Compliance field file delete skipped: '.$e->getMessage());
        }
    }

    /**
     * True when any compliance field key is already stored (including N/A), so Add should use Edit instead.
     */
    private function complianceMasterRowHasFieldKeys(array $values): bool
    {
        $fields = ComplianceMasterBadgeCalculator::FIELD_KEYS;
        foreach ($fields as $f) {
            if (! array_key_exists($f, $values)) {
                continue;
            }
            if (trim((string) ($values[$f] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    private function mergeComplianceFieldsFromRequest(array $validated): array
    {
        $out = [];
        foreach (ComplianceMasterBadgeCalculator::FIELD_KEYS as $field) {
            $v = $validated[$field] ?? '';
            $out[$field] = $v !== null ? trim((string) $v) : '';
            if ($out[$field] === '') {
                $out[$field] = 'N/A';
            }
            $imgKey = $field.'_img';
            $iv = $validated[$imgKey] ?? '';
            $out[$imgKey] = $iv !== null ? trim((string) $iv) : '';
            $pdfKey = $field.'_pdf';
            $pv = $validated[$pdfKey] ?? '';
            $out[$pdfKey] = $pv !== null ? trim((string) $pv) : '';
        }

        return $out;
    }

    /**
     * Copy compliance field patch onto sibling child SKUs under the same parent.
     *
     * @param  array<string, string>  $patch
     * @return list<string> Updated sibling SKUs
     */
    private function applyCompliancePatchToSiblingProducts(ProductMaster $source, array $patch, bool $applySiblings): array
    {
        if (! $applySiblings || $patch === []) {
            return [];
        }

        $parent = trim((string) ($source->parent ?? ''));
        if ($parent === '') {
            return [];
        }

        $sourceSkuNorm = $this->normalizeSkuDisplayValue((string) $source->sku);
        $updated = [];

        $siblings = ProductMaster::query()
            ->where('sku', 'NOT LIKE', 'PARENT %')
            ->whereRaw('TRIM(parent) = ?', [$parent])
            ->get();

        foreach ($siblings as $sib) {
            if ($this->normalizeSkuDisplayValue((string) $sib->sku) === $sourceSkuNorm) {
                continue;
            }

            $existingValues = is_array($sib->Values) ? $sib->Values
                : (is_string($sib->Values) ? json_decode($sib->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }

            foreach ($patch as $k => $v) {
                $existingValues[$k] = $v;
            }

            $sib->Values = $existingValues;
            $sib->save();
            $updated[] = $this->normalizeSkuDisplayValue((string) $sib->sku) ?: (string) $sib->sku;
        }

        return $updated;
    }

    public function storeComplianceMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'battery' => 'nullable|string',
                'wireless' => 'nullable|string',
                'electric' => 'nullable|string',
                'gcc' => 'nullable|string',
                'rohs' => 'nullable|string',
                'blanket' => 'nullable|string',
                'bluetooth' => 'nullable|string',
                'logo' => 'nullable|string',
                'graph' => 'nullable|string',
                'tsp' => 'nullable|string',
                'batch' => 'nullable|string',
                'energy_star_registration' => 'nullable|string',
                'us_energy_efficiency_label' => 'nullable|string',
                'battery_img' => 'nullable|string|max:500',
                'wireless_img' => 'nullable|string|max:500',
                'electric_img' => 'nullable|string|max:500',
                'gcc_img' => 'nullable|string|max:500',
                'rohs_img' => 'nullable|string|max:500',
                'blanket_img' => 'nullable|string|max:500',
                'bluetooth_img' => 'nullable|string|max:500',
                'logo_img' => 'nullable|string|max:500',
                'graph_img' => 'nullable|string|max:500',
                'tsp_img' => 'nullable|string|max:500',
                'batch_img' => 'nullable|string|max:500',
                'energy_star_registration_img' => 'nullable|string|max:500',
                'us_energy_efficiency_label_img' => 'nullable|string|max:500',
                'battery_pdf' => 'nullable|string|max:500',
                'wireless_pdf' => 'nullable|string|max:500',
                'electric_pdf' => 'nullable|string|max:500',
                'gcc_pdf' => 'nullable|string|max:500',
                'rohs_pdf' => 'nullable|string|max:500',
                'blanket_pdf' => 'nullable|string|max:500',
                'bluetooth_pdf' => 'nullable|string|max:500',
                'logo_pdf' => 'nullable|string|max:500',
                'graph_pdf' => 'nullable|string|max:500',
                'tsp_pdf' => 'nullable|string|max:500',
                'batch_pdf' => 'nullable|string|max:500',
                'energy_star_registration_pdf' => 'nullable|string|max:500',
                'us_energy_efficiency_label_pdf' => 'nullable|string|max:500',
                'apply_siblings' => 'nullable|boolean',
            ]);

            // Get the product by SKU to retrieve parent (match normalized spacing vs DB)
            $existingProduct = $this->findProductMasterBySkuForCompliance($validated['sku']);

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Check if product with same SKU already has compliance data
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                    (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if ($this->complianceMasterRowHasFieldKeys(is_array($existingValues) ? $existingValues : [])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has compliance data. Please use edit instead.',
                    ], 409);
                }
            }

            $values = $this->mergeComplianceFieldsFromRequest($validated);

            // Update existing product or create new one
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                    (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if (! is_array($existingValues)) {
                    $existingValues = [];
                }

                $mergedValues = array_merge($existingValues, $values);
                $existingProduct->Values = $mergedValues;
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                $canonicalSku = $this->normalizeSkuDisplayValue($validated['sku']);
                $product = ProductMaster::create([
                    'sku' => $canonicalSku !== '' ? $canonicalSku : $validated['sku'],
                    'parent' => $parent,
                    'Values' => $values,
                ]);
            }

            // If parent exists, also create/update the parent row
            if ($parent) {
                $parentSku = 'PARENT '.$parent;
                $parentRow = ProductMaster::where('sku', $parentSku)
                    ->where('parent', $parent)
                    ->first();

                if (! $parentRow) {
                    ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $parent,
                        'Values' => null,
                    ]);
                }
            }

            $siblingSkus = $this->applyCompliancePatchToSiblingProducts(
                $product,
                $values,
                ! empty($validated['apply_siblings'])
            );

            $message = 'Compliance Data added successfully';
            if (count($siblingSkus) > 0) {
                $message .= ' (+'.count($siblingSkus).' siblings)';
            }

            self::forgetMissingComplianceSidebarCountCache();

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $product,
                'siblings' => $siblingSkus,
                'siblings_count' => count($siblingSkus),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error storing Compliance Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Update compliance fields (N/A / REQ + optional per-field images) on an existing product row.
     */
    public function updateComplianceMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'battery' => 'nullable|string',
                'wireless' => 'nullable|string',
                'electric' => 'nullable|string',
                'gcc' => 'nullable|string',
                'rohs' => 'nullable|string',
                'blanket' => 'nullable|string',
                'bluetooth' => 'nullable|string',
                'logo' => 'nullable|string',
                'graph' => 'nullable|string',
                'tsp' => 'nullable|string',
                'batch' => 'nullable|string',
                'energy_star_registration' => 'nullable|string',
                'us_energy_efficiency_label' => 'nullable|string',
                'battery_img' => 'nullable|string|max:500',
                'wireless_img' => 'nullable|string|max:500',
                'electric_img' => 'nullable|string|max:500',
                'gcc_img' => 'nullable|string|max:500',
                'rohs_img' => 'nullable|string|max:500',
                'blanket_img' => 'nullable|string|max:500',
                'bluetooth_img' => 'nullable|string|max:500',
                'logo_img' => 'nullable|string|max:500',
                'graph_img' => 'nullable|string|max:500',
                'tsp_img' => 'nullable|string|max:500',
                'batch_img' => 'nullable|string|max:500',
                'energy_star_registration_img' => 'nullable|string|max:500',
                'us_energy_efficiency_label_img' => 'nullable|string|max:500',
                'battery_pdf' => 'nullable|string|max:500',
                'wireless_pdf' => 'nullable|string|max:500',
                'electric_pdf' => 'nullable|string|max:500',
                'gcc_pdf' => 'nullable|string|max:500',
                'rohs_pdf' => 'nullable|string|max:500',
                'blanket_pdf' => 'nullable|string|max:500',
                'bluetooth_pdf' => 'nullable|string|max:500',
                'logo_pdf' => 'nullable|string|max:500',
                'graph_pdf' => 'nullable|string|max:500',
                'tsp_pdf' => 'nullable|string|max:500',
                'batch_pdf' => 'nullable|string|max:500',
                'energy_star_registration_pdf' => 'nullable|string|max:500',
                'us_energy_efficiency_label_pdf' => 'nullable|string|max:500',
                'apply_siblings' => 'nullable|boolean',
            ]);

            $product = $this->findProductMasterBySkuForCompliance($validated['sku']);

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found for this SKU.',
                ], 404);
            }

            $existingValues = is_array($product->Values) ? $product->Values
                : (is_string($product->Values) ? json_decode($product->Values, true) : []);
            if (! is_array($existingValues)) {
                $existingValues = [];
            }

            $patch = $this->mergeComplianceFieldsFromRequest($validated);
            foreach ($patch as $k => $v) {
                $existingValues[$k] = $v;
            }

            $product->Values = $existingValues;
            $product->save();

            $siblingSkus = $this->applyCompliancePatchToSiblingProducts(
                $product,
                $patch,
                ! empty($validated['apply_siblings'])
            );

            $message = 'Compliance data updated successfully.';
            if (count($siblingSkus) > 0) {
                $message .= ' (+'.count($siblingSkus).' siblings)';
            }

            self::forgetMissingComplianceSidebarCountCache();

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $product,
                'siblings' => $siblingSkus,
                'siblings_count' => count($siblingSkus),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating Compliance Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Batch edit: set the chosen compliance fields (REQ or N/A) on many SKUs at once.
     * Fields that are not in the request are left alone, and so are the files attached to REQ fields.
     * Setting a field to N/A clears its image and PDF, exactly like a single edit does.
     */
    public function batchUpdateComplianceMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'skus' => 'required|array|min:1|max:1000',
                'skus.*' => 'required|string',
                'fields' => 'required|array|min:1',
            ]);

            $allowed = ComplianceMasterBadgeCalculator::FIELD_KEYS;
            $fields = [];
            foreach ($validated['fields'] as $key => $mode) {
                $mode = strtoupper(trim((string) $mode));
                if (! in_array($key, $allowed, true) || ! in_array($mode, ['REQ', 'N/A'], true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid field or value: '.$key.'.',
                    ], 422);
                }
                $fields[$key] = $mode;
            }

            $updated = [];
            $missing = [];
            $seen = [];
            foreach ($validated['skus'] as $sku) {
                $normalized = strtoupper($this->normalizeSkuDisplayValue($sku));
                if ($normalized === '' || isset($seen[$normalized])) {
                    continue;
                }
                $seen[$normalized] = true;

                $product = $this->findProductMasterBySkuForCompliance($sku);
                if (! $product) {
                    $missing[] = $sku;

                    continue;
                }

                $values = is_array($product->Values) ? $product->Values
                    : (is_string($product->Values) ? json_decode($product->Values, true) : []);
                if (! is_array($values)) {
                    $values = [];
                }
                foreach ($fields as $key => $mode) {
                    $values[$key] = $mode;
                    if ($mode === 'N/A') {
                        $values[$key.'_img'] = '';
                        $values[$key.'_pdf'] = '';
                    }
                }
                $product->Values = $values;
                $product->save();
                $updated[] = $this->normalizeSkuDisplayValue((string) $product->sku);
            }

            self::forgetMissingComplianceSidebarCountCache();

            $message = 'Updated '.count($updated).' SKU'.(count($updated) === 1 ? '' : 's').'.';
            if ($missing !== []) {
                $message .= ' '.count($missing).' not found.';
            }

            return response()->json([
                'success' => $updated !== [],
                'message' => $message,
                'updated' => $updated,
                'missing' => $missing,
            ], $updated !== [] ? 200 : 404);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Error batch updating Compliance Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importComplianceMaster(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings
            $columnMap = [
                'sku' => 'sku',
                'battery' => 'battery',
                'wireless' => 'wireless',
                'electric' => 'electric',
                'gcc' => 'gcc',
                'rohs' => 'rohs',
                'blanket' => 'blanket',
                'bluetooth' => 'bluetooth',
                'logo' => 'logo',
                'graph' => 'graph',
                'tsp' => 'tsp',
                'batch' => 'batch',
                'energy_star_registration' => 'energy_star_registration',
                'us_energy_efficiency_label' => 'us_energy_efficiency_label',
            ];

            // Find column indices
            $columnIndices = [];
            foreach ($columnMap as $key => $value) {
                $index = array_search($key, $headers);
                if ($index !== false) {
                    $columnIndices[$value] = $index;
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = $this->normalizeSkuDisplayValue(trim((string) $row[$columnIndices['sku']]));

                // Find product by SKU (normalized match)
                $product = $this->findProductMasterBySkuForCompliance($sku);

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update Battery if column exists and has value
                if (isset($columnIndices['battery']) && isset($row[$columnIndices['battery']])) {
                    $batteryValue = trim($row[$columnIndices['battery']]);
                    if ($batteryValue !== '') {
                        $values['battery'] = $batteryValue;
                        $hasChanges = true;
                    }
                }

                // Update Wireless if column exists and has value
                if (isset($columnIndices['wireless']) && isset($row[$columnIndices['wireless']])) {
                    $wirelessValue = trim($row[$columnIndices['wireless']]);
                    if ($wirelessValue !== '') {
                        $values['wireless'] = $wirelessValue;
                        $hasChanges = true;
                    }
                }

                // Update Electric if column exists and has value
                if (isset($columnIndices['electric']) && isset($row[$columnIndices['electric']])) {
                    $electricValue = trim($row[$columnIndices['electric']]);
                    if ($electricValue !== '') {
                        $values['electric'] = $electricValue;
                        $hasChanges = true;
                    }
                }

                foreach (['gcc', 'rohs', 'blanket', 'bluetooth', 'logo', 'graph', 'tsp', 'batch', 'energy_star_registration', 'us_energy_efficiency_label'] as $field) {
                    if (isset($columnIndices[$field]) && isset($row[$columnIndices[$field]])) {
                        $v = trim((string) $row[$columnIndices[$field]]);
                        if ($v !== '') {
                            $values[$field] = $v;
                            $hasChanges = true;
                        }
                    }
                }

                // Update Graph if column exists and has value
                if (isset($columnIndices['graph']) && isset($row[$columnIndices['graph']])) {
                    $graphValue = trim($row[$columnIndices['graph']]);
                    if ($graphValue !== '') {
                        $values['graph'] = $graphValue;
                        $hasChanges = true;
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            self::forgetMissingComplianceSidebarCountCache();

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('Compliance Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function aPlusImagesMaster()
    {
        return view('a-plus-images-master');
    }

    public function getAPlusImagesMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Fetch amazon data view with buyer and seller links
        $amazonDataViews = \App\Models\AmazonDataView::all()->keyBy(function ($item) {
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Fetch junglescout data for LQS (Listing Quality Score)
        $junglescoutData = \DB::table('junglescout_product_data')
            ->get()
            ->keyBy(function ($item) {
                return str_replace("\u{00a0}", ' ', $item->sku);
            });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                
                // Ovl30 is shopify_quantity (same as product-master page)
                $row['ovl30'] = $row['shopify_quantity'];
                
                // Calculate Dil (Days in Inventory) = (shopify_quantity / shopify_inv) * 100
                $inv = $row['shopify_inv'];
                $ovl30 = $row['shopify_quantity'];
                $dil = ($inv > 0) ? ($ovl30 / $inv) * 100 : 0;
                $row['dil'] = round($dil, 2);
                
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $row['ovl30'] = 0;
                $row['dil'] = 0;
                $shopifyImage = null;
            }

            $shopifyImage = $shopifySkus[$normalizedSku]->image_src ?? null;
            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            // Add Amazon buyer and seller links from amazon_data_view
            if (isset($amazonDataViews[$normalizedSku])) {
                $amazonData = $amazonDataViews[$normalizedSku];
                $amazonValue = is_array($amazonData->value) ? $amazonData->value : json_decode($amazonData->value, true);
                $row['buyer_link'] = $amazonValue['buyer_link'] ?? null;
                $row['seller_link'] = $amazonValue['seller_link'] ?? null;
            } else {
                $row['buyer_link'] = null;
                $row['seller_link'] = null;
            }

            // Add Junglescout LQS data
            if (isset($junglescoutData[$normalizedSku])) {
                $jsData = $junglescoutData[$normalizedSku];
                $jsDataValue = is_array($jsData->data) ? $jsData->data : json_decode($jsData->data, true);
                $row['listing_quality_score'] = $jsDataValue['listing_quality_score'] ?? null;
                $row['lqs'] = $jsDataValue['listing_quality_score'] ?? null;
            } else {
                $row['listing_quality_score'] = null;
                $row['lqs'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function storeAPlusImagesMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'db' => 'nullable|string',
                'standard_a_plus' => 'nullable|string',
                'premium_a_plus' => 'nullable|string',
            ]);

            // Get the product by SKU to retrieve parent
            $existingProduct = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Check if product with same SKU already has A+ images data
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                // Check if any A+ images fields already exist
                $hasAPlusImagesData = ! empty($existingValues['db']) ||
                                     ! empty($existingValues['standard_a_plus']) ||
                                     ! empty($existingValues['premium_a_plus']);

                if ($hasAPlusImagesData) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has A+ images data. Please use edit instead.',
                    ], 409);
                }
            }

            // Prepare Values array with A+ images fields
            $values = [];

            if (! empty($validated['db'])) {
                $values['db'] = $validated['db'];
            }
            if (! empty($validated['standard_a_plus'])) {
                $values['standard_a_plus'] = $validated['standard_a_plus'];
            }
            if (! empty($validated['premium_a_plus'])) {
                $values['premium_a_plus'] = $validated['premium_a_plus'];
            }

            // Update existing product or create new one
            if ($existingProduct) {
                // Merge with existing Values
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if (! is_array($existingValues)) {
                    $existingValues = [];
                }

                $mergedValues = array_merge($existingValues, $values);
                $existingProduct->Values = $mergedValues;
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                // Create new product (shouldn't happen if SKU dropdown is working correctly)
                $product = ProductMaster::create([
                    'sku' => $validated['sku'],
                    'parent' => $parent,
                    'Values' => ! empty($values) ? $values : null,
                ]);
            }

            // If parent exists, also create/update the parent row
            if ($parent) {
                $parentSku = 'PARENT '.$parent;
                $parentRow = ProductMaster::where('sku', $parentSku)
                    ->where('parent', $parent)
                    ->first();

                if (! $parentRow) {
                    ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $parent,
                        'Values' => null,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'A+ Images Data added successfully',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error storing A+ Images Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importAPlusImagesMaster(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings (try multiple variations)
            $columnIndices = [];

            // Find SKU column
            foreach ($headers as $index => $header) {
                if ($header === 'sku') {
                    $columnIndices['sku'] = $index;
                    break;
                }
            }

            // Find DB column
            foreach ($headers as $index => $header) {
                if (in_array($header, ['db', 'd_b'])) {
                    $columnIndices['db'] = $index;
                    break;
                }
            }

            // Find Standard A+ column (try multiple variations)
            foreach ($headers as $index => $header) {
                if (in_array($header, ['standard_a_plus', 'standard_a', 'standardaplus', 'standard_a'])) {
                    $columnIndices['standard_a_plus'] = $index;
                    break;
                }
            }

            // If not found, try partial match
            if (! isset($columnIndices['standard_a_plus'])) {
                foreach ($headers as $index => $header) {
                    if (strpos($header, 'standard') !== false && (strpos($header, 'a') !== false || strpos($header, 'plus') !== false)) {
                        $columnIndices['standard_a_plus'] = $index;
                        break;
                    }
                }
            }

            // Find Premium A+ column (try multiple variations)
            foreach ($headers as $index => $header) {
                if (in_array($header, ['premium_a_plus', 'premium_a', 'premiumaplus', 'premium_a'])) {
                    $columnIndices['premium_a_plus'] = $index;
                    break;
                }
            }

            // If not found, try partial match
            if (! isset($columnIndices['premium_a_plus'])) {
                foreach ($headers as $index => $header) {
                    if (strpos($header, 'premium') !== false && (strpos($header, 'a') !== false || strpos($header, 'plus') !== false)) {
                        $columnIndices['premium_a_plus'] = $index;
                        break;
                    }
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)
                    ->where('sku', 'NOT LIKE', 'PARENT %')
                    ->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update DB if column exists and has value
                if (isset($columnIndices['db']) && isset($row[$columnIndices['db']])) {
                    $dbValue = trim($row[$columnIndices['db']]);
                    if ($dbValue !== '') {
                        $values['db'] = $dbValue;
                        $hasChanges = true;
                    }
                }

                // Update Standard A+ if column exists and has value
                if (isset($columnIndices['standard_a_plus']) && isset($row[$columnIndices['standard_a_plus']])) {
                    $standardAPlusValue = trim($row[$columnIndices['standard_a_plus']]);
                    if ($standardAPlusValue !== '') {
                        $values['standard_a_plus'] = $standardAPlusValue;
                        $hasChanges = true;
                    }
                }

                // Update Premium A+ if column exists and has value
                if (isset($columnIndices['premium_a_plus']) && isset($row[$columnIndices['premium_a_plus']])) {
                    $premiumAPlusValue = trim($row[$columnIndices['premium_a_plus']]);
                    if ($premiumAPlusValue !== '') {
                        $values['premium_a_plus'] = $premiumAPlusValue;
                        $hasChanges = true;
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('A+ Images Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updateAuditSuggestion(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku'                  => 'required|string',
                // audit_suggestion has no character limit (stored in a JSON / LONGTEXT
                // column). MySQL's JSON column tops out at ~4 GB, so this is effectively
                // unlimited for any realistic suggestion text.
                'audit_suggestion'     => 'nullable|string',
                'is_fixed'             => 'nullable|boolean',
                // link_data is accepted as an array (up to 4 URLs). Each item is optional / nullable.
                'link_data'            => 'nullable|array|max:4',
                'link_data.*'          => 'nullable|string|max:2048',
                // screenshot is accepted as an array of images (multi-select). Each ≤ 5MB.
                'screenshot'           => 'nullable|array',
                'screenshot.*'         => 'nullable|image|max:5120',
                'voice_note'           => 'nullable|file|mimes:webm,mp3,wav,ogg|max:10240',
                // Paths the user clicked the X icon on — server removes them from
                // the saved audit_screenshot array AND unlinks the file from storage.
                'deleted_screenshots'  => 'nullable|array',
                'deleted_screenshots.*'=> 'nullable|string',
            ]);

            // Normalize SKU (replace non-breaking spaces with regular spaces) — same
            // pattern used by updateDBLink / uploadImage so PARENT rows are accepted too.
            $normalizedSku = str_replace("\u{00a0}", ' ', $validated['sku']);

            $product = ProductMaster::where('sku', $normalizedSku)->first();

            if (!$product) {
                $product = ProductMaster::where('sku', $validated['sku'])->first();
            }

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found for SKU: '.$validated['sku'],
                ], 404);
            }

            // Get existing Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (!is_array($values)) {
                $values = [];
            }

            // Update audit suggestion
            $values['audit_suggestion'] = $validated['audit_suggestion'];

            // Handle link data (array of up to 4 URLs).
            // We overwrite whenever the client sent the field at all, even if all
            // slots are blank — that way clearing every URL in the UI actually
            // clears the saved value on the server.
            if ($request->has('link_data')) {
                $links = (array) $request->input('link_data', []);
                $links = array_values(array_filter(array_map(function ($l) {
                    return is_string($l) ? trim($l) : '';
                }, $links), function ($l) {
                    return $l !== '';
                }));
                $values['audit_link_data'] = $links;
            }

            // Handle screenshot deletions (X icon on saved thumbs). We remove the
            // submitted paths from the saved audit_screenshot array AND unlink the
            // physical file from storage. Done BEFORE the new-upload step so a Save
            // that both deletes some and uploads new still produces the right array.
            if (!empty($validated['deleted_screenshots']) && is_array($validated['deleted_screenshots'])) {
                $existing = isset($values['audit_screenshot']) ? $values['audit_screenshot'] : [];
                if (is_string($existing) && $existing !== '') {
                    $existing = [$existing];
                } elseif (!is_array($existing)) {
                    $existing = [];
                }

                $toDelete = array_map(function ($p) { return ltrim((string) $p, '/'); }, $validated['deleted_screenshots']);

                $existing = array_values(array_filter($existing, function ($path) use ($toDelete) {
                    $needle = ltrim((string) $path, '/');
                    return !in_array($needle, $toDelete, true);
                }));

                foreach ($toDelete as $delPath) {
                    if ($delPath === '') continue;
                    try {
                        // Only delete inside the audit_screenshots folder to be safe.
                        if (strpos($delPath, 'audit_screenshots/') === 0 && \Storage::disk('public')->exists($delPath)) {
                            \Storage::disk('public')->delete($delPath);
                        }
                    } catch (\Throwable $t) {
                        \Log::warning('Failed to unlink audit screenshot: '.$delPath.' — '.$t->getMessage());
                    }
                }

                $values['audit_screenshot'] = $existing;
            }

            // Handle screenshots (multi-file upload). Append to existing array so old
            // screenshots are preserved when the user adds new ones.
            if ($request->hasFile('screenshot')) {
                $existing = isset($values['audit_screenshot']) ? $values['audit_screenshot'] : [];
                // Back-compat: old saves stored a single string — wrap it into an array.
                if (is_string($existing) && $existing !== '') {
                    $existing = [$existing];
                } elseif (!is_array($existing)) {
                    $existing = [];
                }

                foreach ((array) $request->file('screenshot') as $idx => $screenshot) {
                    if (!$screenshot) continue;
                    $ext  = $screenshot->getClientOriginalExtension() ?: 'png';
                    $name = 'audit_screenshot_'.preg_replace('/[^A-Za-z0-9_\-]/', '_', $validated['sku']).'_'.time().'_'.$idx.'.'.$ext;
                    $path = $screenshot->storeAs('audit_screenshots', $name, 'public');
                    if ($path) {
                        $existing[] = $path;
                    }
                }
                $values['audit_screenshot'] = $existing;
            }

            // Handle voice note (single file)
            if ($request->hasFile('voice_note')) {
                $voiceNote = $request->file('voice_note');
                $voiceNoteName = 'audit_voice_note_' . $validated['sku'] . '_' . time() . '.' . ($voiceNote->getClientOriginalExtension() ?: 'webm');
                $voiceNotePath = $voiceNote->storeAs('audit_voice_notes', $voiceNoteName, 'public');
                $values['audit_voice_note'] = $voiceNotePath;
            }

            $product->Values = $values;
            $product->save();

            // Store in history with Fixed marker if applicable
            $historyData = [
                'sku' => $validated['sku'],
                'audit_suggestion' => $validated['audit_suggestion'],
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'Unknown',
                'created_at' => now(),
                'updated_at' => now(),
            ];

            // Add action type if it's a "Fixed" action
            if (isset($validated['is_fixed']) && $validated['is_fixed']) {
                $historyData['action_type'] = 'FIXED';
            }

            \DB::table('audit_suggestion_history')->insert($historyData);

            // Return the freshly-saved values so the front-end can update its
            // tableData cache and Tabulator row in-place. This avoids the
            // stale-data race where the user re-opens the modal before the
            // background table.setData(url) AJAX refresh completes.
            return response()->json([
                'success' => true,
                'message' => 'Audit suggestion updated successfully',
                'data' => [
                    'audit_suggestion' => $values['audit_suggestion'] ?? null,
                    'audit_link_data'  => isset($values['audit_link_data']) ? $values['audit_link_data'] : [],
                    'audit_screenshot' => isset($values['audit_screenshot']) ? $values['audit_screenshot'] : [],
                    'audit_voice_note' => $values['audit_voice_note'] ?? null,
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('Update Audit Suggestion Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update audit suggestion: '.$e->getMessage(),
            ], 500);
        }
    }

    public function updateDBLink(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'db' => 'nullable|string|url',
            ]);

            // Normalize SKU
            $normalizedSku = str_replace("\u{00a0}", ' ', $validated['sku']);

            // Find product by SKU
            $product = ProductMaster::where('sku', $normalizedSku)->first();

            // Fallback to original SKU if normalized one didn't work
            if (!$product) {
                $product = ProductMaster::where('sku', $validated['sku'])->first();
            }

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found',
                ], 404);
            }

            // Get existing Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (!is_array($values)) {
                $values = [];
            }

            // Update DB link
            $values['db'] = $validated['db'];
            $values['DB'] = $validated['db']; // Also update uppercase version for compatibility

            // Save to database
            $product->Values = $values;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => 'DB link updated successfully',
            ]);

        } catch (\Exception $e) {
            \Log::error('Update DB Link Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update DB link: '.$e->getMessage(),
            ], 500);
        }
    }

    public function getAuditHistory($sku)
    {
        try {
            $history = \DB::table('audit_suggestion_history')
                ->where('sku', $sku)
                ->orderBy('created_at', 'desc')
                ->limit(50)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $history,
            ]);

        } catch (\Exception $e) {
            \Log::error('Get Audit History Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load history: '.$e->getMessage(),
            ], 500);
        }
    }

    public function uploadImage(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'image_type' => 'required|in:premium,standard',
                'image_file' => 'required|file|mimes:jpeg,jpg,png,gif,bmp,webp,svg|max:10240', // max 10MB
            ]);

            // Normalize the SKU (replace non-breaking spaces with regular spaces)
            $normalizedSku = str_replace("\u{00a0}", ' ', $validated['sku']);
            
            // Find product by SKU (including PARENT SKUs)
            $product = ProductMaster::where('sku', $normalizedSku)->first();
            
            // If not found with normalized SKU, try the original SKU
            if (!$product) {
                $product = ProductMaster::where('sku', $validated['sku'])->first();
            }

            if (!$product) {
                \Log::error('Product not found for SKU: ' . $validated['sku'] . ' (normalized: ' . $normalizedSku . ')');
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found for SKU: ' . $validated['sku'],
                ], 404);
            }

            // Get existing Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (!is_array($values)) {
                $values = [];
            }

            // Upload and store image
            $imageFile = $request->file('image_file');
            $imageName = $validated['image_type'] . '_' . $validated['sku'] . '_' . time() . '.' . $imageFile->getClientOriginalExtension();
            
            // Create directory if it doesn't exist
            $directory = 'audit_images';
            if (!Storage::disk('public')->exists($directory)) {
                Storage::disk('public')->makeDirectory($directory);
            }
            
            $imagePath = $imageFile->storeAs($directory, $imageName, 'public');
            
            // Update Values field based on image type
            if ($validated['image_type'] === 'premium') {
                $values['premium_image'] = $imagePath;
            } else {
                $values['standard_image'] = $imagePath;
            }
            
            $product->Values = $values;
            $product->save();

            return response()->json([
                'success' => true,
                'message' => ucfirst($validated['image_type']) . ' image uploaded successfully',
                'image_path' => $imagePath,
            ]);

        } catch (\Exception $e) {
            \Log::error('Upload Image Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to upload image: '.$e->getMessage(),
            ], 500);
        }
    }

    public function toggleStatus(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'status' => 'required|in:red,green',
            ]);

            // Normalize the SKU (replace non-breaking spaces with regular spaces)
            $normalizedSku = str_replace("\u{00a0}", ' ', $validated['sku']);
            
            // Find product by SKU (including PARENT SKUs)
            $product = ProductMaster::where('sku', $normalizedSku)->first();
            
            // If not found with normalized SKU, try the original SKU
            if (!$product) {
                $product = ProductMaster::where('sku', $validated['sku'])->first();
            }

            if (!$product) {
                \Log::error('Product not found for SKU: ' . $validated['sku'] . ' (normalized: ' . $normalizedSku . ')');
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found for SKU: ' . $validated['sku'],
                ], 404);
            }

            // Get existing Values
            $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
            if (!is_array($values)) {
                $values = [];
            }

            // Update status toggle
            $values['status_toggle'] = $validated['status'];
            $product->Values = $values;
            $product->save();

            // Store in status history
            \DB::table('status_toggle_history')->insert([
                'sku' => $validated['sku'],
                'status' => $validated['status'],
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name ?? 'Unknown',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Status updated successfully',
            ]);

        } catch (\Exception $e) {
            \Log::error('Toggle Status Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to toggle status: '.$e->getMessage(),
            ], 500);
        }
    }

    public function getStatusHistory($sku)
    {
        try {
            $history = \DB::table('status_toggle_history')
                ->where('sku', $sku)
                ->orderBy('created_at', 'desc')
                ->limit(50)
                ->get();

            return response()->json([
                'success' => true,
                'history' => $history,
            ]);

        } catch (\Exception $e) {
            \Log::error('Get Status History Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load status history: '.$e->getMessage(),
            ], 500);
        }
    }

    public function pushData(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
            ]);

            // Find product by SKU
            $product = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            if (!$product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found',
                ], 404);
            }

            // TODO: Implement push logic here
            // This is a placeholder for the actual push functionality
            // You can add your specific push logic based on your requirements
            
            \Log::info('Push data requested for SKU: ' . $validated['sku']);

            return response()->json([
                'success' => true,
                'message' => 'Data pushed successfully for SKU: ' . $validated['sku'],
            ]);

        } catch (\Exception $e) {
            \Log::error('Push Data Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to push data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function keywordsMaster()
    {
        return view('keywords-master');
    }

    public function getKeywordsMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            $shopifyImage = $shopifySkus[$normalizedSku]->image_src ?? null;
            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function storeKeywordsMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'backend_keywords' => 'nullable|string',
                'generic_keyword' => 'nullable|string',
            ]);

            // Get the product by SKU to retrieve parent
            $existingProduct = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Check if product with same SKU already has keywords data
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                // Check if any keywords fields already exist
                $hasKeywordsData = ! empty($existingValues['backend_keywords']) ||
                                 ! empty($existingValues['generic_keyword']);

                if ($hasKeywordsData) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has keywords data. Please use edit instead.',
                    ], 409);
                }
            }

            // Prepare Values array with keywords fields
            $values = [];

            if (! empty($validated['backend_keywords'])) {
                $values['backend_keywords'] = $validated['backend_keywords'];
            }
            if (! empty($validated['generic_keyword'])) {
                $values['generic_keyword'] = $validated['generic_keyword'];
            }

            // Update existing product or create new one
            if ($existingProduct) {
                // Merge with existing Values
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if (! is_array($existingValues)) {
                    $existingValues = [];
                }

                $mergedValues = array_merge($existingValues, $values);
                $existingProduct->Values = $mergedValues;
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                // Create new product (shouldn't happen if SKU dropdown is working correctly)
                $product = ProductMaster::create([
                    'sku' => $validated['sku'],
                    'parent' => $parent,
                    'Values' => ! empty($values) ? $values : null,
                ]);
            }

            // If parent exists, also create/update the parent row
            if ($parent) {
                $parentSku = 'PARENT '.$parent;
                $parentRow = ProductMaster::where('sku', $parentSku)
                    ->where('parent', $parent)
                    ->first();

                if (! $parentRow) {
                    ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $parent,
                        'Values' => null,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Keywords Data added successfully',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error storing Keywords Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importKeywordsMaster(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings (try multiple variations)
            $columnIndices = [];

            // Find SKU column
            foreach ($headers as $index => $header) {
                if ($header === 'sku') {
                    $columnIndices['sku'] = $index;
                    break;
                }
            }

            // Find Backend Keywords column (try multiple variations)
            foreach ($headers as $index => $header) {
                if (in_array($header, ['backend_keywords', 'backendkeywords', 'backend_keyword'])) {
                    $columnIndices['backend_keywords'] = $index;
                    break;
                }
            }

            // If not found, try partial match
            if (! isset($columnIndices['backend_keywords'])) {
                foreach ($headers as $index => $header) {
                    if (strpos($header, 'backend') !== false && (strpos($header, 'keyword') !== false || strpos($header, 'keywords') !== false)) {
                        $columnIndices['backend_keywords'] = $index;
                        break;
                    }
                }
            }

            // Find Generic Keyword column (try multiple variations)
            foreach ($headers as $index => $header) {
                if (in_array($header, ['generic_keyword', 'generickeyword', 'generic_keywords'])) {
                    $columnIndices['generic_keyword'] = $index;
                    break;
                }
            }

            // If not found, try partial match
            if (! isset($columnIndices['generic_keyword'])) {
                foreach ($headers as $index => $header) {
                    if (strpos($header, 'generic') !== false && (strpos($header, 'keyword') !== false || strpos($header, 'keywords') !== false)) {
                        $columnIndices['generic_keyword'] = $index;
                        break;
                    }
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)
                    ->where('sku', 'NOT LIKE', 'PARENT %')
                    ->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update Backend Keywords if column exists and has value
                if (isset($columnIndices['backend_keywords']) && isset($row[$columnIndices['backend_keywords']])) {
                    $backendKeywordsValue = trim($row[$columnIndices['backend_keywords']]);
                    if ($backendKeywordsValue !== '') {
                        $values['backend_keywords'] = $backendKeywordsValue;
                        $hasChanges = true;
                    }
                }

                // Update Generic Keyword if column exists and has value
                if (isset($columnIndices['generic_keyword']) && isset($row[$columnIndices['generic_keyword']])) {
                    $genericKeywordValue = trim($row[$columnIndices['generic_keyword']]);
                    if ($genericKeywordValue !== '') {
                        $values['generic_keyword'] = $genericKeywordValue;
                        $hasChanges = true;
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('Keywords Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function competitorsMaster()
    {
        return view('competitors-master');
    }

    public function getCompetitorsMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function storeCompetitorsMaster(Request $request)
    {
        try {
            $validated = $request->validate([
                'sku' => 'required|string',
                'brand_1' => 'nullable|string',
                'link_1' => 'nullable|string',
                'brand_2' => 'nullable|string',
                'link_2' => 'nullable|string',
                'brand_3' => 'nullable|string',
                'link_3' => 'nullable|string',
                'brand_4' => 'nullable|string',
                'link_4' => 'nullable|string',
                'brand_5' => 'nullable|string',
                'link_5' => 'nullable|string',
            ]);

            // Get the product by SKU to retrieve parent
            $existingProduct = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Check if product with same SKU already has competitors data
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                // Check if any competitors fields already exist
                $hasCompetitorsData = ! empty($existingValues['brand_1']) ||
                                     ! empty($existingValues['link_1']) ||
                                     ! empty($existingValues['brand_2']) ||
                                     ! empty($existingValues['link_2']) ||
                                     ! empty($existingValues['brand_3']) ||
                                     ! empty($existingValues['link_3']) ||
                                     ! empty($existingValues['brand_4']) ||
                                     ! empty($existingValues['link_4']) ||
                                     ! empty($existingValues['brand_5']) ||
                                     ! empty($existingValues['link_5']);

                if ($hasCompetitorsData) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has competitors data. Please use edit instead.',
                    ], 409);
                }
            }

            // Prepare Values array with competitors fields
            $values = [];

            if (! empty($validated['brand_1'])) {
                $values['brand_1'] = $validated['brand_1'];
            }
            if (! empty($validated['link_1'])) {
                $values['link_1'] = $validated['link_1'];
            }
            if (! empty($validated['brand_2'])) {
                $values['brand_2'] = $validated['brand_2'];
            }
            if (! empty($validated['link_2'])) {
                $values['link_2'] = $validated['link_2'];
            }
            if (! empty($validated['brand_3'])) {
                $values['brand_3'] = $validated['brand_3'];
            }
            if (! empty($validated['link_3'])) {
                $values['link_3'] = $validated['link_3'];
            }
            if (! empty($validated['brand_4'])) {
                $values['brand_4'] = $validated['brand_4'];
            }
            if (! empty($validated['link_4'])) {
                $values['link_4'] = $validated['link_4'];
            }
            if (! empty($validated['brand_5'])) {
                $values['brand_5'] = $validated['brand_5'];
            }
            if (! empty($validated['link_5'])) {
                $values['link_5'] = $validated['link_5'];
            }

            // Update existing product or create new one
            if ($existingProduct) {
                // Merge with existing Values
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if (! is_array($existingValues)) {
                    $existingValues = [];
                }

                $mergedValues = array_merge($existingValues, $values);
                $existingProduct->Values = $mergedValues;
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                // Create new product (shouldn't happen if SKU dropdown is working correctly)
                $product = ProductMaster::create([
                    'sku' => $validated['sku'],
                    'parent' => $parent,
                    'Values' => ! empty($values) ? $values : null,
                ]);
            }

            // If parent exists, also create/update the parent row
            if ($parent) {
                $parentSku = 'PARENT '.$parent;
                $parentRow = ProductMaster::where('sku', $parentSku)
                    ->where('parent', $parent)
                    ->first();

                if (! $parentRow) {
                    ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $parent,
                        'Values' => null,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Competitors Data added successfully',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error: '.$e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error storing Competitors Master: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importCompetitorsMaster(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings
            $columnIndices = [];

            // Find SKU column
            foreach ($headers as $index => $header) {
                if ($header === 'sku') {
                    $columnIndices['sku'] = $index;
                    break;
                }
            }

            // Find Brand and Link columns (Brand 1 through Brand 5, Link 1 through Link 5)
            for ($i = 1; $i <= 5; $i++) {
                $brandKey = "brand_{$i}";
                $linkKey = "link_{$i}";

                // Find Brand column
                foreach ($headers as $index => $header) {
                    if (in_array($header, [$brandKey, "brand{$i}", "brand_{$i}"])) {
                        $columnIndices[$brandKey] = $index;
                        break;
                    }
                }

                // If not found, try partial match
                if (! isset($columnIndices[$brandKey])) {
                    foreach ($headers as $index => $header) {
                        if (strpos($header, 'brand') !== false && (strpos($header, (string) $i) !== false || preg_match('/brand\s*'.$i.'/i', $header))) {
                            $columnIndices[$brandKey] = $index;
                            break;
                        }
                    }
                }

                // Find Link column
                foreach ($headers as $index => $header) {
                    if (in_array($header, [$linkKey, "link{$i}", "link_{$i}"])) {
                        $columnIndices[$linkKey] = $index;
                        break;
                    }
                }

                // If not found, try partial match
                if (! isset($columnIndices[$linkKey])) {
                    foreach ($headers as $index => $header) {
                        if (strpos($header, 'link') !== false && (strpos($header, (string) $i) !== false || preg_match('/link\s*'.$i.'/i', $header))) {
                            $columnIndices[$linkKey] = $index;
                            break;
                        }
                    }
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)
                    ->where('sku', 'NOT LIKE', 'PARENT %')
                    ->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update Brand and Link columns (Brand 1 through Brand 5, Link 1 through Link 5)
                for ($i = 1; $i <= 5; $i++) {
                    $brandKey = "brand_{$i}";
                    $linkKey = "link_{$i}";

                    // Update Brand if column exists and has value
                    if (isset($columnIndices[$brandKey]) && isset($row[$columnIndices[$brandKey]])) {
                        $brandValue = trim($row[$columnIndices[$brandKey]]);
                        if ($brandValue !== '') {
                            $values[$brandKey] = $brandValue;
                            $hasChanges = true;
                        }
                    }

                    // Update Link if column exists and has value
                    if (isset($columnIndices[$linkKey]) && isset($row[$columnIndices[$linkKey]])) {
                        $linkValue = trim($row[$columnIndices[$linkKey]]);
                        if ($linkValue !== '') {
                            $values[$linkKey] = $linkValue;
                            $hasChanges = true;
                        }
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('Competitors Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function targetKeywordsMaster()
    {
        return view('target-keywords-master');
    }

    public function getTargetKeywordsMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function targetProductsMaster()
    {
        return view('target-products-master');
    }

    public function getTargetProductsMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function tagLinesMaster()
    {
        return view('tag-lines-master');
    }

    public function getTagLinesMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function groupMaster()
    {
        return view('group-master');
    }

    public function getGroupMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'group_id' => $product->group_id,
                'group' => $product->productGroup ? $product->productGroup->group_name : ($product->group ?? null),
                'category_id' => $product->category_id,
                'category' => $product->productCategory ? $product->productCategory->category_name : ($product->category ?? null),
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function updateProductField(Request $request)
    {
        try {
            $request->validate([
                'product_id' => 'required|integer',
                'sku' => 'required|string',
                'field' => 'required|string|in:group_id,category_id',
                'value' => 'nullable|integer',
            ]);

            $product = ProductMaster::find($request->product_id);

            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'Product not found.',
                ], 404);
            }

            // Verify SKU matches
            if ($product->sku !== $request->sku) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU mismatch.',
                ], 400);
            }

            $field = $request->field;
            $value = $request->value ? (int) $request->value : null;

            // Validate that the group/category exists if value is provided
            if ($value !== null) {
                if ($field === 'group_id') {
                    // Check if group exists (including soft-deleted to see if it exists at all)
                    $group = ProductGroup::withTrashed()->find($value);
                    if (! $group) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Selected group does not exist. Please select a valid group.',
                        ], 400);
                    }
                    if ($group->trashed() || $group->status !== 'active') {
                        return response()->json([
                            'success' => false,
                            'message' => 'Selected group exists but is deleted or inactive. Please restore it or select a different group.',
                        ], 400);
                    }
                } elseif ($field === 'category_id') {
                    // Check if category exists (including soft-deleted to see if it exists at all)
                    $category = ProductCategory::withTrashed()->find($value);
                    if (! $category) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Selected category does not exist. Please select a valid category.',
                        ], 400);
                    }
                    if ($category->trashed() || $category->status !== 'active') {
                        return response()->json([
                            'success' => false,
                            'message' => 'Selected category exists but is deleted or inactive. Please restore it or select a different category.',
                        ], 400);
                    }
                }
            }

            // Update the field with error handling
            try {
                $product->$field = $value;
                $product->save();

                // Load relationship to get name
                $product->load(['productGroup', 'productCategory']);

                return response()->json([
                    'success' => true,
                    'message' => ucfirst(str_replace('_id', '', $field)).' updated successfully.',
                    'data' => [
                        'id' => $product->id,
                        'sku' => $product->sku,
                        $field => $product->$field,
                        'group_name' => $product->productGroup ? $product->productGroup->group_name : null,
                        'category_name' => $product->productCategory ? $product->productCategory->category_name : null,
                    ],
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Handle foreign key constraint violations
                if ($e->getCode() == 23000) {
                    $errorMsg = 'Failed to update '.str_replace('_id', '', $field).'. ';
                    if (strpos($e->getMessage(), 'group_id_foreign') !== false) {
                        $errorMsg .= 'The selected group does not exist in the database.';
                    } elseif (strpos($e->getMessage(), 'category_id_foreign') !== false) {
                        $errorMsg .= 'The selected category does not exist in the database.';
                    } else {
                        $errorMsg .= 'Database constraint violation occurred.';
                    }

                    Log::error('Update product field foreign key error: '.$e->getMessage());

                    return response()->json([
                        'success' => false,
                        'message' => $errorMsg,
                    ], 400);
                }
                throw $e; // Re-throw if it's not a foreign key error
            }

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Update product field error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update field: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all product groups
     */
    public function getProductGroups()
    {
        try {
            // Only get active, non-deleted groups
            $groups = ProductGroup::where('status', 'active')
                ->whereNull('deleted_at') // Explicitly exclude soft-deleted
                ->orderBy('group_name', 'asc')
                ->get(['id', 'group_name', 'description']);

            return response()->json([
                'success' => true,
                'groups' => $groups,
            ]);
        } catch (\Exception $e) {
            Log::error('Get product groups error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch groups',
                'groups' => [],
            ], 500);
        }
    }

    /**
     * Get all product categories
     */
    public function getProductCategories()
    {
        try {
            // Only get active, non-deleted categories
            $categories = ProductCategory::where('status', 'active')
                ->whereNull('deleted_at') // Explicitly exclude soft-deleted
                ->orderBy('category_name', 'asc')
                ->get(['id', 'category_name', 'code', 'description']);

            return response()->json([
                'success' => true,
                'categories' => $categories,
            ]);
        } catch (\Exception $e) {
            Log::error('Get product categories error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch categories',
                'categories' => [],
            ], 500);
        }
    }

    /**
     * Store a new product group
     */
    public function storeProductGroup(Request $request)
    {
        try {
            $request->validate([
                'group_name' => 'required|string|max:191|unique:product_groups,group_name',
                'description' => 'nullable|string',
                'status' => 'nullable|string|in:active,inactive',
            ]);

            $group = ProductGroup::create([
                'group_name' => trim($request->group_name),
                'description' => $request->description,
                'status' => $request->status ?? 'active',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Group created successfully',
                'group' => $group,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Store product group error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to create group: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Store a new product category
     */
    public function storeProductCategory(Request $request)
    {
        try {
            $request->validate([
                'category_name' => 'required|string|max:191|unique:product_categories,category_name',
                'code' => 'nullable|string|max:191|unique:product_categories,code',
                'description' => 'nullable|string',
                'status' => 'nullable|string|in:active,inactive',
            ]);

            $category = ProductCategory::create([
                'category_name' => trim($request->category_name),
                'code' => $request->code ? trim($request->code) : null,
                'description' => $request->description,
                'status' => $request->status ?? 'active',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Category created successfully',
                'category' => $category,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Store product category error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to create category: '.$e->getMessage(),
            ], 500);
        }
    }

    public function uploadGroupMasterExcel(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls|max:10240', // Max 10MB
        ]);

        try {
            $file = $request->file('excel_file');
            $spreadsheet = IOFactory::load($file->getPathName());
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (empty($rows) || count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows.',
                ], 400);
            }

            // Get headers from first row
            $headers = array_map('trim', $rows[0]);
            unset($rows[0]);

            // Map Excel column names to database fields
            $columnMapping = [
                'ID' => 'id',
                'id' => 'id',
                'CATEGORY' => 'category',
                'category' => 'category',
                'category_id' => 'category_id',
                'GROUPS' => 'group',
                'group' => 'group',
                'group_id' => 'group_id',
                'groups' => 'group',
                'Image Path' => 'image_path',
                'image_path' => 'image_path',
                'Parent' => 'parent',
                'parent' => 'parent',
                'SKU' => 'sku',
                'sku' => 'sku',
                'Status' => 'status',
                'status' => 'status',
                'INV' => 'shopify_inv',
                'shopify_inv' => 'shopify_inv',
                'Title150' => 'title150',
                'title150' => 'title150',
                'Title100' => 'title100',
                'title100' => 'title100',
                'Title80' => 'title80',
                'title80' => 'title80',
                'Title60' => 'title60',
                'title60' => 'title60',
                'Bullet1' => 'bullet1',
                'bullet1' => 'bullet1',
                'Bullet2' => 'bullet2',
                'bullet2' => 'bullet2',
                'Bullet3' => 'bullet3',
                'bullet3' => 'bullet3',
                'Bullet4' => 'bullet4',
                'bullet4' => 'bullet4',
                'Bullet5' => 'bullet5',
                'bullet5' => 'bullet5',
                'Product Description' => 'product_description',
                'product_description' => 'product_description',
                'Feature1' => 'feature1',
                'feature1' => 'feature1',
                'Feature2' => 'feature2',
                'feature2' => 'feature2',
                'Feature3' => 'feature3',
                'feature3' => 'feature3',
                'Feature4' => 'feature4',
                'feature4' => 'feature4',
                'Main Image' => 'main_image',
                'main_image' => 'main_image',
                'Main Image Brand' => 'main_image_brand',
                'main_image_brand' => 'main_image_brand',
                'Image1' => 'image1',
                'image1' => 'image1',
                'Image2' => 'image2',
                'image2' => 'image2',
                'Image3' => 'image3',
                'image3' => 'image3',
                'Image4' => 'image4',
                'image4' => 'image4',
                'Image5' => 'image5',
                'image5' => 'image5',
                'Image6' => 'image6',
                'image6' => 'image6',
                'Image7' => 'image7',
                'image7' => 'image7',
                'Image8' => 'image8',
                'image8' => 'image8',
                'Image9' => 'image9',
                'image9' => 'image9',
                'Image10' => 'image10',
                'image10' => 'image10',
                'Image11' => 'image11',
                'image11' => 'image11',
                'Image12' => 'image12',
                'image12' => 'image12',
            ];

            // Create header index map
            $headerIndexMap = [];
            foreach ($headers as $index => $header) {
                $normalizedHeader = trim($header);
                if (isset($columnMapping[$normalizedHeader])) {
                    $headerIndexMap[$columnMapping[$normalizedHeader]] = $index;
                }
            }

            // Check if SKU column exists (required)
            if (! isset($headerIndexMap['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column is required in the Excel file.',
                ], 400);
            }

            $updatedCount = 0;
            $skippedCount = 0;
            $errors = [];

            // Pre-load all groups and categories for lookup (including inactive for checking duplicates)
            $allGroups = ProductGroup::pluck('id', 'group_name')->mapWithKeys(function ($id, $name) {
                return [strtolower(trim($name)) => $id];
            });

            $allCategories = ProductCategory::pluck('id', 'category_name')->mapWithKeys(function ($id, $name) {
                return [strtolower(trim($name)) => $id];
            });

            // Active groups/categories for validation
            $groupsMap = ProductGroup::where('status', 'active')
                ->pluck('id', 'group_name')
                ->mapWithKeys(function ($id, $name) {
                    return [strtolower(trim($name)) => $id];
                });

            $categoriesMap = ProductCategory::where('status', 'active')
                ->pluck('id', 'category_name')
                ->mapWithKeys(function ($id, $name) {
                    return [strtolower(trim($name)) => $id];
                });

            DB::beginTransaction();

            foreach ($rows as $rowIndex => $row) {
                // Skip empty rows
                if (empty(array_filter($row))) {
                    continue;
                }

                // Get SKU from row
                $skuIndex = $headerIndexMap['sku'];
                $sku = isset($row[$skuIndex]) ? trim($row[$skuIndex]) : null;

                if (empty($sku)) {
                    $skippedCount++;

                    continue;
                }

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)->first();

                if (! $product) {
                    $skippedCount++;
                    $errors[] = 'Row '.($rowIndex + 2).": SKU '{$sku}' not found in database.";

                    continue;
                }

                // Prepare update data
                $updateData = [];
                $valuesToUpdate = [];

                // Fields that go directly to product_master table (excluding group and category which are handled separately)
                $directFields = [
                    'parent', 'title150', 'title100', 'title80', 'title60',
                    'bullet1', 'bullet2', 'bullet3', 'bullet4', 'bullet5',
                    'product_description', 'feature1', 'feature2', 'feature3', 'feature4',
                    'main_image', 'main_image_brand',
                    'image1', 'image2', 'image3', 'image4', 'image5', 'image6',
                    'image7', 'image8', 'image9', 'image10', 'image11', 'image12',
                ];

                foreach ($directFields as $field) {
                    if (isset($headerIndexMap[$field])) {
                        $value = isset($row[$headerIndexMap[$field]]) ? trim($row[$headerIndexMap[$field]]) : null;
                        if ($value !== null && $value !== '') {
                            $updateData[$field] = $value;
                        }
                    }
                }

                // Handle status field
                if (isset($headerIndexMap['status'])) {
                    $statusValue = isset($row[$headerIndexMap['status']]) ? trim($row[$headerIndexMap['status']]) : null;
                    if ($statusValue !== null && $statusValue !== '') {
                        $validStatuses = ['Active', 'DC', '2BDC', 'Sourcing', 'In Transit', 'To Order', 'MFRG'];
                        if (in_array($statusValue, $validStatuses)) {
                            $updateData['status'] = $statusValue;
                        }
                    }
                }

                // Handle category - lookup category_id from category name
                if (isset($headerIndexMap['category']) || isset($headerIndexMap['category_id'])) {
                    $categoryIndex = $headerIndexMap['category'] ?? $headerIndexMap['category_id'] ?? null;
                    if ($categoryIndex !== null) {
                        $categoryValue = isset($row[$categoryIndex]) ? trim($row[$categoryIndex]) : null;
                        if ($categoryValue !== null && $categoryValue !== '') {
                            // Check if it's already an ID (numeric)
                            if (is_numeric($categoryValue)) {
                                $categoryId = (int) $categoryValue;
                                // Verify category exists (including soft-deleted to check if it exists at all)
                                $category = ProductCategory::withTrashed()->find($categoryId);
                                if ($category) {
                                    if ($category->trashed() || $category->status !== 'active') {
                                        // Category exists but is deleted or inactive
                                        $errors[] = 'Row '.($rowIndex + 2).": Category ID '{$categoryValue}' exists but is deleted or inactive. Please restore it or use a different category.";
                                    } else {
                                        $updateData['category_id'] = $categoryId;
                                    }
                                } else {
                                    $errors[] = 'Row '.($rowIndex + 2).": Category ID '{$categoryValue}' does not exist. Please use a valid category ID or category name.";
                                }
                            } else {
                                // It's a category name, look it up
                                $categoryNameLower = strtolower($categoryValue);
                                if (isset($categoriesMap[$categoryNameLower])) {
                                    $updateData['category_id'] = $categoriesMap[$categoryNameLower];
                                } else {
                                    // Category doesn't exist, check if it was created in this transaction or exists but inactive
                                    if (isset($allCategories[$categoryNameLower])) {
                                        // Category exists but might be inactive, use it anyway
                                        $updateData['category_id'] = $allCategories[$categoryNameLower];
                                        $categoriesMap[$categoryNameLower] = $allCategories[$categoryNameLower];
                                    } else {
                                        // Category doesn't exist, create it automatically
                                        try {
                                            $newCategory = ProductCategory::create([
                                                'category_name' => trim($categoryValue),
                                                'status' => 'active',
                                            ]);
                                            $updateData['category_id'] = $newCategory->id;

                                            // Add to maps for subsequent rows
                                            $categoriesMap[$categoryNameLower] = $newCategory->id;
                                            $allCategories[$categoryNameLower] = $newCategory->id;
                                        } catch (\Illuminate\Database\QueryException $e) {
                                            // If duplicate (created in same transaction), look it up
                                            if ($e->getCode() == 23000) {
                                                $existingCategory = ProductCategory::where('category_name', trim($categoryValue))->first();
                                                if ($existingCategory) {
                                                    $updateData['category_id'] = $existingCategory->id;
                                                    $categoriesMap[$categoryNameLower] = $existingCategory->id;
                                                    $allCategories[$categoryNameLower] = $existingCategory->id;
                                                } else {
                                                    $errors[] = 'Row '.($rowIndex + 2).": Failed to create category '{$categoryValue}'.";
                                                }
                                            } else {
                                                $errors[] = 'Row '.($rowIndex + 2).": Failed to create category '{$categoryValue}': ".$e->getMessage();
                                            }
                                        } catch (\Exception $e) {
                                            $errors[] = 'Row '.($rowIndex + 2).": Failed to create category '{$categoryValue}': ".$e->getMessage();
                                        }
                                    }
                                }
                            }
                        } else {
                            // Empty value means remove category
                            $updateData['category_id'] = null;
                        }
                    }
                }

                // Handle group - lookup group_id from group name
                if (isset($headerIndexMap['group']) || isset($headerIndexMap['group_id'])) {
                    $groupIndex = $headerIndexMap['group'] ?? $headerIndexMap['group_id'] ?? null;
                    if ($groupIndex !== null) {
                        $groupValue = isset($row[$groupIndex]) ? trim($row[$groupIndex]) : null;
                        if ($groupValue !== null && $groupValue !== '') {
                            // Check if it's already an ID (numeric)
                            if (is_numeric($groupValue)) {
                                $groupId = (int) $groupValue;
                                // Verify group exists (including soft-deleted to check if it exists at all)
                                $group = ProductGroup::withTrashed()->find($groupId);
                                if ($group) {
                                    if ($group->trashed() || $group->status !== 'active') {
                                        // Group exists but is deleted or inactive
                                        $errors[] = 'Row '.($rowIndex + 2).": Group ID '{$groupValue}' exists but is deleted or inactive. Please restore it or use a different group.";
                                    } else {
                                        $updateData['group_id'] = $groupId;
                                    }
                                } else {
                                    $errors[] = 'Row '.($rowIndex + 2).": Group ID '{$groupValue}' does not exist. Please use a valid group ID or group name.";
                                }
                            } else {
                                // It's a group name, look it up
                                $groupNameLower = strtolower($groupValue);
                                if (isset($groupsMap[$groupNameLower])) {
                                    $updateData['group_id'] = $groupsMap[$groupNameLower];
                                } else {
                                    // Group doesn't exist, check if it was created in this transaction or exists but inactive
                                    if (isset($allGroups[$groupNameLower])) {
                                        // Group exists but might be inactive, use it anyway
                                        $updateData['group_id'] = $allGroups[$groupNameLower];
                                        $groupsMap[$groupNameLower] = $allGroups[$groupNameLower];
                                    } else {
                                        // Group doesn't exist, create it automatically
                                        try {
                                            $newGroup = ProductGroup::create([
                                                'group_name' => trim($groupValue),
                                                'status' => 'active',
                                            ]);
                                            $updateData['group_id'] = $newGroup->id;

                                            // Add to maps for subsequent rows
                                            $groupsMap[$groupNameLower] = $newGroup->id;
                                            $allGroups[$groupNameLower] = $newGroup->id;
                                        } catch (\Illuminate\Database\QueryException $e) {
                                            // If duplicate (created in same transaction), look it up
                                            if ($e->getCode() == 23000) {
                                                $existingGroup = ProductGroup::where('group_name', trim($groupValue))->first();
                                                if ($existingGroup) {
                                                    $updateData['group_id'] = $existingGroup->id;
                                                    $groupsMap[$groupNameLower] = $existingGroup->id;
                                                    $allGroups[$groupNameLower] = $existingGroup->id;
                                                } else {
                                                    $errors[] = 'Row '.($rowIndex + 2).": Failed to create group '{$groupValue}'.";
                                                }
                                            } else {
                                                $errors[] = 'Row '.($rowIndex + 2).": Failed to create group '{$groupValue}': ".$e->getMessage();
                                            }
                                        } catch (\Exception $e) {
                                            $errors[] = 'Row '.($rowIndex + 2).": Failed to create group '{$groupValue}': ".$e->getMessage();
                                        }
                                    }
                                }
                            }
                        } else {
                            // Empty value means remove group
                            $updateData['group_id'] = null;
                        }
                    }
                }

                // Handle image_path (goes into Values JSON)

                if (isset($headerIndexMap['image_path'])) {
                    $imagePathValue = isset($row[$headerIndexMap['image_path']]) ? trim($row[$headerIndexMap['image_path']]) : null;
                    if ($imagePathValue !== null && $imagePathValue !== '') {
                        $valuesToUpdate['image_path'] = $imagePathValue;
                    }
                }

                // Update Values JSON if needed
                if (! empty($valuesToUpdate)) {
                    $currentValues = is_array($product->Values) ? $product->Values :
                                    (is_string($product->Values) ? json_decode($product->Values, true) : []);
                    if (! is_array($currentValues)) {
                        $currentValues = [];
                    }
                    $mergedValues = array_merge($currentValues, $valuesToUpdate);
                    $updateData['Values'] = $mergedValues;
                }

                // Validate foreign keys before updating
                if (isset($updateData['category_id']) && $updateData['category_id'] !== null) {
                    if (! ProductCategory::where('id', $updateData['category_id'])->exists()) {
                        $errors[] = 'Row '.($rowIndex + 2).": Category ID '{$updateData['category_id']}' does not exist. Skipping update for SKU '{$sku}'.";
                        $skippedCount++;

                        continue;
                    }
                }

                if (isset($updateData['group_id']) && $updateData['group_id'] !== null) {
                    if (! ProductGroup::where('id', $updateData['group_id'])->exists()) {
                        $errors[] = 'Row '.($rowIndex + 2).": Group ID '{$updateData['group_id']}' does not exist. Skipping update for SKU '{$sku}'.";
                        $skippedCount++;

                        continue;
                    }
                }

                // Update the product
                if (! empty($updateData)) {
                    try {
                        $product->update($updateData);
                        $updatedCount++;
                    } catch (\Illuminate\Database\QueryException $e) {
                        // Handle foreign key constraint violations
                        if ($e->getCode() == 23000) {
                            $errorMsg = 'Row '.($rowIndex + 2).": Failed to update product '{$sku}'. ";
                            if (strpos($e->getMessage(), 'category_id_foreign') !== false) {
                                $errorMsg .= 'Invalid category_id. The category does not exist in the database.';
                            } elseif (strpos($e->getMessage(), 'group_id_foreign') !== false) {
                                $errorMsg .= 'Invalid group_id. The group does not exist in the database.';
                            } else {
                                $errorMsg .= 'Database constraint violation: '.substr($e->getMessage(), 0, 100);
                            }
                            $errors[] = $errorMsg;
                            $skippedCount++;
                        } else {
                            throw $e; // Re-throw if it's not a foreign key error
                        }
                    } catch (\Exception $e) {
                        $errors[] = 'Row '.($rowIndex + 2).": Error updating product '{$sku}': ".$e->getMessage();
                        $skippedCount++;
                    }
                } else {
                    $skippedCount++;
                }
            }

            DB::commit();

            $message = "Excel file processed successfully. Updated: {$updatedCount} records";
            if ($skippedCount > 0) {
                $message .= ", Skipped: {$skippedCount} records";
            }
            if (! empty($errors) && count($errors) <= 10) {
                $message .= '. Errors: '.implode('; ', $errors);
            } elseif (! empty($errors)) {
                $message .= '. '.count($errors).' errors occurred (showing first 10): '.implode('; ', array_slice($errors, 0, 10));
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'updated' => $updatedCount,
                'skipped' => $skippedCount,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Excel upload error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to process Excel file: '.$e->getMessage(),
            ], 500);
        }
    }

    public function seoKeywordsMaster()
    {
        return view('seo-keywords-master');
    }

    public function getSeoKeywordsMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    /**
     * Shipping Master Import is limited to these accounts only.
     */
    private function canImportShippingMaster(): bool
    {
        $email = strtolower(trim((string) (Auth::user()->email ?? '')));

        return in_array($email, ['ecomm5@5core.com', 'shipping@5core.com'], true);
    }

    public function importDimWtMaster(Request $request)
    {
        // Shipping Master posts here with import_context=shipping_master.
        $isShippingMasterImport = $request->input('import_context') === 'shipping_master';
        if ($isShippingMasterImport && ! $this->canImportShippingMaster()) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to import Shipping Master data.',
            ], 403);
        }

        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // For CSV files, auto-detect delimiter (tab vs comma vs semicolon)
            $ext = strtolower($file->getClientOriginalExtension());
            if ($ext === 'csv') {
                $fp = fopen($file->getPathName(), 'r');
                $firstLine = fgets($fp);
                fclose($fp);
                $delimiter = ',';
                if (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
                    $delimiter = "\t";
                } elseif (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
                    $delimiter = ';';
                }
                $reader = IOFactory::createReader('Csv');
                $reader->setDelimiter($delimiter);
                $spreadsheet = $reader->load($file->getPathName());
            } else {
                $spreadsheet = IOFactory::load($file->getPathName());
            }

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Normalize a header string to lowercase with special chars replaced by underscores
            $normalizeHeader = function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            };

            $headers = array_map($normalizeHeader, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Map from normalized header name -> internal field name.
            // Covers the sample file headers ("Weight ACT (Kg)" etc.) after normalization
            // as well as plain short-form names for flexibility.
            $columnMap = [
                'sku' => 'sku',
                // Sample-file normalized headers (parentheses/spaces → underscores)
                'weight_act__kg_' => 'wt_act_kg',   // Weight ACT (Kg)
                'wt_act__lb_' => 'wt_act',      // WT ACT (LB) — legacy header
                'itm_wt_gw' => 'wt_act',       // Itm wt GW (renamed column)
                'itm_wt_gw_decl' => 'wt_decl', // Itm wt GW Decl
                'wt_decl__lb_' => 'wt_decl',     // WT DECL (LB) — legacy header
                'item_l_in' => 'l',            // Item L IN
                'item_w_in' => 'w',            // Item W IN
                'item_h_in' => 'h',            // Item H IN
                'item_l_in_decl' => 'l_decl',  // Item L IN Decl
                'item_w_in_decl' => 'w_decl',  // Item W IN Decl
                'item_h_in_decl' => 'h_decl',  // Item H IN Decl
                'length__inch_' => 'l',            // Length (inch)
                'width__inch_' => 'w',            // Width (inch)
                'height__inch_' => 'h',            // Height (Inch)
                'length__cm_' => 'l_cm',         // Length (CM)
                'width__cm_' => 'w_cm',         // Width (CM)
                'height__cm_' => 'h_cm',         // Height (CM)
                'cbm' => 'cbm',
                'ctn_l__cm_' => 'ctn_l',        // CTN L (CM)
                'ctn_w__cm_' => 'ctn_w',        // CTN W (CM)
                'ctn_h__cm_' => 'ctn_h',        // CTN H (CM)
                'ctn__cbm_' => 'ctn_cbm',      // CTN (CBM)
                'ctn__qty_' => 'ctn_qty',      // CTN (QTY)
                'ctn__cbm_each_' => 'ctn_cbm_each', // CTN (CBM/Each)
                'cbm__e_' => 'cbm_e',        // CBM (E)
                'ctn_weight__kg_' => 'ctn_weight_kg', // CTN Weight (KG)
                'ctn_wt__lb_' => 'ctn_weight_lb', // CTN WT (LB)
                'instructions' => 'ctn_instructions',
                'instructions__ctn_' => 'ctn_instructions', // legacy: Instructions (CTN)
                'instructions_ctn' => 'ctn_instructions', // column header "Instructions CTN"
                'ctn' => 'ctn_instructions', // short header "CTN"
                'ctn_instructions' => 'ctn_instructions',
                // Verified flag – sheet uses 0/1, stored into Values['verified_data'] as int
                'verified' => 'verified_data',
                'verified__0_1_' => 'verified_data', // "Verified (0/1)"
                'verified_data' => 'verified_data',
                'n_verify' => 'verified_data',
                // Short-form / plain names for custom files
                'wt_act' => 'wt_act',
                'wt_act_kg' => 'wt_act_kg',
                'wt_decl' => 'wt_decl',
                'l' => 'l',
                'w' => 'w',
                'h' => 'h',
                'l_decl' => 'l_decl',
                'w_decl' => 'w_decl',
                'h_decl' => 'h_decl',
                'length_decl__inch_' => 'l_decl',
                'width_decl__inch_' => 'w_decl',
                'height_decl__inch_' => 'h_decl',
                'l_cm' => 'l_cm',
                'w_cm' => 'w_cm',
                'h_cm' => 'h_cm',
                'ctn_l' => 'ctn_l',
                'ctn_w' => 'ctn_w',
                'ctn_h' => 'ctn_h',
                'ctn_cbm' => 'ctn_cbm',
                'ctn_qty' => 'ctn_qty',
                'ctn_cbm_each' => 'ctn_cbm_each',
                'cbm_e' => 'cbm_e',
                'ctn_gwt' => 'ctn_gwt',
                'ctn_weight_kg' => 'ctn_weight_kg',
                'ctn_weight_lb' => 'ctn_weight_lb',
                'ship' => 'ship',
                'ship_bb' => 'ship_bb',
                'tt_ship' => 'tt_ship',
                'temu_ship' => 'temu_ship',
                'ebay2_ship' => 'ebay2_ship',
                'gofo' => 'gofo',
                'temu_gofo' => 'temu_gofo',
                'temu__gofo' => 'temu_gofo',
                'fedex' => 'fedex',
                'ups' => 'ups',
                'usps' => 'usps',
                'uni' => 'uni',
                'o_size_charge' => 'o_size_charge',
                'o_size__charge' => 'o_size_charge',
                'osize_charge' => 'o_size_charge',
                'pr_charge' => 'pr_charge',
                'pr__charge' => 'pr_charge',
            ];

            // Find column indices
            $columnIndices = [];
            foreach ($columnMap as $key => $value) {
                $index = array_search($key, $headers);
                if ($index !== false) {
                    $columnIndices[$value] = $index;
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];
            \App\Services\StoreCartonQtySync::beginBatch();

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)
                    ->where('sku', 'NOT LIKE', 'PARENT %')
                    ->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                // Process each column
                foreach ($columnIndices as $field => $colIndex) {
                    if ($field === 'sku') {
                        continue;
                    } // Skip SKU field
                    // TT Ship is no longer managed from /shipping-master
                    if ($isShippingMasterImport && $field === 'tt_ship') {
                        continue;
                    }

                    if (isset($row[$colIndex]) && $row[$colIndex] !== '' && $row[$colIndex] !== null) {
                        $value = trim($row[$colIndex]);
                        if ($value !== '') {
                            // Convert to float for numeric fields
                            if (in_array($field, ['wt_act', 'wt_act_kg', 'wt_decl', 'l', 'w', 'h', 'l_decl', 'w_decl', 'h_decl', 'l_cm', 'w_cm', 'h_cm', 'cbm', 'ctn_l', 'ctn_w', 'ctn_h', 'ctn_cbm', 'ctn_qty', 'ctn_cbm_each', 'cbm_e', 'ctn_gwt', 'ctn_weight_kg', 'ctn_weight_lb', 'ship', 'ship_bb', 'tt_ship', 'temu_ship', 'ebay2_ship', 'gofo', 'temu_gofo', 'fedex', 'ups', 'usps', 'uni'])) {
                                $value = is_numeric($value) ? (float) $value : null;
                                // Treat 0 (or blank) as "no change" — keep the old value
                                if ($value === null || $value == 0) {
                                    continue;
                                }
                            } elseif ($field === 'ctn_instructions') {
                                $value = mb_substr($value, 0, 100);
                            } elseif ($field === 'o_size_charge') {
                                $value = mb_substr($value, 0, 20);
                            } elseif ($field === 'pr_charge') {
                                $value = mb_substr($value, 0, 20);
                            } elseif ($field === 'verified_data') {
                                // Sheet supplies 0/1 (or yes/true); store the real value as int 0/1.
                                // 0/blank means "no change" — keep the old verified value.
                                $isVerified = in_array(strtolower((string) $value), ['1', 'yes', 'true', 'y', 'verified'], true);
                                if (! $isVerified) {
                                    continue;
                                }
                                $value = 1;
                            }
                            if ($value !== null) {
                                $values[$field] = $value;
                            }
                        }
                    }
                }

                if (isset($values['ctn_weight_kg']) && is_numeric($values['ctn_weight_kg'])) {
                    $values['ctn_weight_lb'] = round((float) $values['ctn_weight_kg'] * 2.2046226218, 4);
                }

                // Calculate CTN CBM if CTN L, W, H are provided but CTN CBM is not
                if (! isset($values['ctn_cbm']) || $values['ctn_cbm'] == 0) {
                    if (isset($values['ctn_l']) && isset($values['ctn_w']) && isset($values['ctn_h'])) {
                        $values['ctn_cbm'] = ($values['ctn_l'] * $values['ctn_w'] * $values['ctn_h']) / 1000000;
                    }
                }

                // Calculate CTN CBM/Each if CTN CBM and CTN QTY are provided but CTN CBM/Each is not
                if (! isset($values['ctn_cbm_each']) || $values['ctn_cbm_each'] == 0) {
                    if (isset($values['ctn_cbm']) && isset($values['ctn_qty']) && $values['ctn_qty'] > 0) {
                        $values['ctn_cbm_each'] = $values['ctn_cbm'] / $values['ctn_qty'];
                    }
                }

                // Snapshot of the OLD Values (before save) for change tracking.
                $oldValues = is_array($product->getOriginal('Values'))
                    ? $product->getOriginal('Values')
                    : (is_string($product->getOriginal('Values')) ? json_decode($product->getOriginal('Values'), true) : []);
                if (! is_array($oldValues)) {
                    $oldValues = [];
                }

                // Save the updated Values
                $product->Values = $values;
                $product->save();
                $updated++;
                $imported++;

                // Record every changed value so sheet uploads are auditable in the
                // History modal (who uploaded, what changed, old → new value).
                try {
                    $historyUser = (Auth::user()?->name ?? 'N/A').' (sheet upload)';
                    $historyNow = Carbon::now();
                    $trackedImportFields = [
                        'wt_act', 'wt_act_kg', 'wt_decl',
                        'l', 'w', 'h', 'l_decl', 'w_decl', 'h_decl', 'l_cm', 'w_cm', 'h_cm',
                        'cbm', 'cbm_e', 'ctn_gwt',
                        'ctn_l', 'ctn_w', 'ctn_h', 'ctn_cbm', 'ctn_qty', 'ctn_cbm_each',
                        'ctn_weight_kg', 'ctn_weight_lb', 'ctn_instructions',
                        'ship', 'ship_bb', 'tt_ship', 'temu_ship', 'ebay2_ship',
                        'gofo', 'temu_gofo', 'fedex', 'ups', 'usps', 'uni',
                    ];
                    $importHistoryRows = [];
                    foreach ($trackedImportFields as $historyField) {
                        $oldFieldValue = $oldValues[$historyField] ?? null;
                        $newFieldValue = $values[$historyField] ?? null;
                        if ($this->shippingHistoryValuesEqual($oldFieldValue, $newFieldValue)) {
                            continue;
                        }
                        $importHistoryRows[] = [
                            'product_id' => $product->id,
                            'sku' => $product->sku,
                            'field' => $historyField,
                            'old_value' => $this->shippingHistoryStringify($oldFieldValue),
                            'new_value' => $this->shippingHistoryStringify($newFieldValue),
                            'updated_by' => $historyUser,
                            'updated_at' => $historyNow,
                        ];
                    }
                    if (! empty($importHistoryRows)) {
                        ShippingMasterHistory::insert($importHistoryRows);
                    }
                } catch (\Throwable $historyError) {
                    Log::warning('Failed to record dim-wt import history: '.$historyError->getMessage());
                }
            }

            $message = "Successfully imported {$imported} records.";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            \App\Services\StoreCartonQtySync::flushBatch();

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);
        } catch (\Exception $e) {
            \App\Services\StoreCartonQtySync::flushBatch();
            Log::error('Dim Wt Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function pushDimWtDataToPlatforms(Request $request)
    {
        try {
            $request->validate([
                'skus' => 'required|array',
                'skus.*.sku' => 'required|string',
                'skus.*.id' => 'required|integer',
            ]);

            $skus = $request->input('skus');
            $platforms = [
                'amazon', 'ebay', 'ebay2', 'ebay3', 'shopify', 'walmart',
                'doba', 'temu', 'shein', 'bestbuy', 'macy',
                'reverb', 'wayfair', 'faire', 'aliexpress', 'mercari',
                'fb_marketplace', 'tiktok_shop', 'fb_shop', 'insta_shop', 'pls',
            ];

            $results = [];
            $totalSuccess = 0;
            $totalFailed = 0;
            $errors = [];

            // Initialize results for each platform
            foreach ($platforms as $platform) {
                $results[$platform] = [
                    'success' => 0,
                    'failed' => 0,
                    'errors' => [],
                ];
            }

            // Process each SKU
            foreach ($skus as $skuData) {
                $sku = trim($skuData['sku']);
                $productId = $skuData['id'];

                // Get product from database
                $product = ProductMaster::find($productId);

                if (! $product || $product->sku !== $sku) {
                    $errors[] = "SKU {$sku}: Product not found";
                    $totalFailed++;

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values :
                         (is_string($product->Values) ? json_decode($product->Values, true) : []);

                if (! is_array($values)) {
                    $values = [];
                }

                // Update dimensions and weight in Values
                $hasChanges = false;
                if (isset($skuData['wt_act']) && $skuData['wt_act'] !== null) {
                    $values['wt_act'] = (float) $skuData['wt_act'];
                    $hasChanges = true;
                }
                if (isset($skuData['wt_decl']) && $skuData['wt_decl'] !== null) {
                    $values['wt_decl'] = (float) $skuData['wt_decl'];
                    $hasChanges = true;
                }
                if (isset($skuData['l']) && $skuData['l'] !== null) {
                    $values['l'] = (float) $skuData['l'];
                    $hasChanges = true;
                }
                if (isset($skuData['w']) && $skuData['w'] !== null) {
                    $values['w'] = (float) $skuData['w'];
                    $hasChanges = true;
                }
                if (isset($skuData['h']) && $skuData['h'] !== null) {
                    $values['h'] = (float) $skuData['h'];
                    $hasChanges = true;
                }
                if (isset($skuData['l_decl']) && $skuData['l_decl'] !== null) {
                    $values['l_decl'] = (float) $skuData['l_decl'];
                    $hasChanges = true;
                }
                if (isset($skuData['w_decl']) && $skuData['w_decl'] !== null) {
                    $values['w_decl'] = (float) $skuData['w_decl'];
                    $hasChanges = true;
                }
                if (isset($skuData['h_decl']) && $skuData['h_decl'] !== null) {
                    $values['h_decl'] = (float) $skuData['h_decl'];
                    $hasChanges = true;
                }
                if (isset($skuData['cbm']) && $skuData['cbm'] !== null) {
                    $values['cbm'] = (float) $skuData['cbm'];
                    $hasChanges = true;
                }

                // Save to ProductMaster if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                }

                // Push to each platform
                foreach ($platforms as $platform) {
                    try {
                        $success = $this->pushToPlatform($platform, $sku, $skuData);

                        if ($success) {
                            $results[$platform]['success']++;
                            $totalSuccess++;
                        } else {
                            $results[$platform]['failed']++;
                            $totalFailed++;
                            $results[$platform]['errors'][] = "SKU {$sku}: Update failed";
                        }
                    } catch (\Exception $e) {
                        $results[$platform]['failed']++;
                        $totalFailed++;
                        $errorMsg = "SKU {$sku}: ".$e->getMessage();
                        $results[$platform]['errors'][] = $errorMsg;
                        $errors[] = ucfirst($platform).' - '.$errorMsg;
                        Log::error("Push Dim/Wt to {$platform} failed for SKU {$sku}: ".$e->getMessage());
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Push operation completed',
                'results' => $results,
                'total_success' => $totalSuccess,
                'total_failed' => $totalFailed,
                'errors' => array_slice($errors, 0, 50), // Limit errors to first 50
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Push Dim/Wt Data Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Error pushing data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Push dimensions and weight to a specific platform
     *
     * @param  string  $platform  Platform name
     * @param  string  $sku  Product SKU
     * @param  array  $data  Dimension and weight data
     * @return bool Success status
     */
    private function pushToPlatform($platform, $sku, $data)
    {
        try {
            switch (strtolower($platform)) {
                case 'amazon':
                    return $this->pushToAmazon($sku, $data);

                case 'ebay':
                case 'ebay2':
                case 'ebay3':
                    return $this->pushToEbay($platform, $sku, $data);

                case 'shopify':
                    return $this->pushToShopify($sku, $data);

                case 'walmart':
                    return $this->pushToWalmart($sku, $data);

                case 'doba':
                    return $this->pushToDoba($sku, $data);

                case 'temu':
                    return $this->pushToTemu($sku, $data);

                case 'shein':
                    return $this->pushToShein($sku, $data);

                case 'bestbuy':
                    return $this->pushToBestBuy($sku, $data);

                case 'macy':
                    return $this->pushToMacy($sku, $data);

                case 'reverb':
                    return $this->pushToReverb($sku, $data);

                case 'wayfair':
                    return $this->pushToWayfair($sku, $data);

                case 'faire':
                    return $this->pushToFaire($sku, $data);

                case 'aliexpress':
                    return $this->pushToAliExpress($sku, $data);

                case 'mercari':
                    return $this->pushToMercari($sku, $data);

                case 'fb_marketplace':
                    return $this->pushToFbMarketplace($sku, $data);

                case 'tiktok_shop':
                    return $this->pushToTikTokShop($sku, $data);

                case 'fb_shop':
                    return $this->pushToFbShop($sku, $data);

                case 'insta_shop':
                    return $this->pushToInstaShop($sku, $data);

                case 'pls':
                    return $this->pushToPls($sku, $data);

                default:
                    Log::warning("Unknown platform: {$platform} for SKU: {$sku}");

                    return false;
            }
        } catch (\Exception $e) {
            Log::error("Error pushing to {$platform} for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    // Platform-specific push methods
    // These methods can be implemented to call the respective API services

    private function pushToAmazon($sku, $data)
    {
        try {
            // Get ASIN from AmazonDatasheet
            $amazonData = AmazonDatasheet::where('sku', $sku)->first();

            if (! $amazonData || ! $amazonData->asin) {
                Log::warning("Amazon ASIN not found for SKU: {$sku}");

                return false;
            }

            $asin = $amazonData->asin;
            $amazonService = new AmazonSpApiService;
            $accessToken = $amazonService->getAccessToken();

            if (! $accessToken) {
                Log::error('Failed to get Amazon access token');

                return false;
            }

            $sellerId = config('services.amazon_sp.seller_id');
            $marketplaceId = config('services.amazon_sp.marketplace_id');

            if (! $sellerId) {
                Log::error('Amazon seller ID not configured');

                return false;
            }

            // Build payload for Amazon SP API
            // Amazon expects dimensions in inches and weight in pounds
            $patches = [];

            // Package dimensions
            if (isset($data['l']) && $data['l'] !== null) {
                $patches[] = [
                    'op' => 'replace',
                    'path' => '/attributes/item_package_dimensions/item_package_length',
                    'value' => [
                        [
                            'value' => (float) $data['l'],
                            'unit' => 'inches',
                        ],
                    ],
                ];
            }
            if (isset($data['w']) && $data['w'] !== null) {
                $patches[] = [
                    'op' => 'replace',
                    'path' => '/attributes/item_package_dimensions/item_package_width',
                    'value' => [
                        [
                            'value' => (float) $data['w'],
                            'unit' => 'inches',
                        ],
                    ],
                ];
            }
            if (isset($data['h']) && $data['h'] !== null) {
                $patches[] = [
                    'op' => 'replace',
                    'path' => '/attributes/item_package_dimensions/item_package_height',
                    'value' => [
                        [
                            'value' => (float) $data['h'],
                            'unit' => 'inches',
                        ],
                    ],
                ];
            }

            // Package weight
            if (isset($data['wt_act']) && $data['wt_act'] !== null) {
                $patches[] = [
                    'op' => 'replace',
                    'path' => '/attributes/item_package_weight',
                    'value' => [
                        [
                            'value' => (float) $data['wt_act'],
                            'unit' => 'pounds',
                        ],
                    ],
                ];
            }

            if (empty($patches)) {
                Log::warning("No dimension/weight data to update for Amazon SKU: {$sku}");

                return false;
            }

            // Get product type (required for Amazon SP API)
            $productType = 'PRODUCT'; // Default, can be enhanced to get actual product type

            $encodedSku = urlencode($asin);
            $endpoint = "https://sellingpartnerapi-na.amazon.com/listings/2021-08-01/items/{$sellerId}/{$encodedSku}?marketplaceIds={$marketplaceId}";

            $body = [
                'productType' => $productType,
                'patches' => $patches,
            ];

            $response = Http::withToken($accessToken)
                ->withHeaders([
                    'x-amz-access-token' => $accessToken,
                    'content-type' => 'application/json',
                    'accept' => 'application/json',
                ])
                ->timeout(30)
                ->patch($endpoint, $body);

            $responseData = $response->json();

            // Amazon returns 202 (Accepted) for successful updates
            if ($response->status() === 202 || $response->successful()) {
                Log::info("Successfully updated Amazon dimensions/weight for SKU: {$sku}");

                return true;
            } else {
                Log::error("Failed to update Amazon dimensions/weight for SKU: {$sku}", [
                    'status' => $response->status(),
                    'response' => $responseData,
                ]);

                return false;
            }
        } catch (\Exception $e) {
            Log::error("Error pushing dim/wt to Amazon for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function pushToEbay($platform, $sku, $data)
    {
        try {
            // Get item_id based on platform
            $itemId = null;
            switch (strtolower($platform)) {
                case 'ebay':
                    $ebayMetric = EbayMetric::where('sku', $sku)->first();
                    $itemId = $ebayMetric ? $ebayMetric->item_id : null;
                    break;
                case 'ebay2':
                    $ebayMetric = Ebay2Metric::where('sku', $sku)->first();
                    $itemId = $ebayMetric ? $ebayMetric->item_id : null;
                    break;
                case 'ebay3':
                    $ebayMetric = Ebay3Metric::where('sku', $sku)->first();
                    $itemId = $ebayMetric ? $ebayMetric->item_id : null;
                    break;
            }

            if (! $itemId) {
                Log::warning("eBay item_id not found for SKU: {$sku} on platform: {$platform}");

                return false;
            }

            $ebayService = new EbayApiService;

            // Get item details first to ensure we have all required fields
            $itemDetails = $ebayService->getItem($itemId);

            if (! $itemDetails) {
                Log::error("Failed to get eBay item details for item_id: {$itemId}");

                return false;
            }

            // Build XML for ReviseItem with dimensions and weight
            $xml = new SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><ReviseItemRequest xmlns="urn:ebay:apis:eBLBaseComponents"/>');
            $credentials = $xml->addChild('RequesterCredentials');

            $authToken = $ebayService->generateBearerToken();
            $credentials->addChild('eBayAuthToken', $authToken ?? '');

            $xml->addChild('ErrorLanguage', 'en_US');
            $xml->addChild('WarningLevel', 'High');
            $xml->addChild('DetailLevel', 'ReturnAll');

            $item = $xml->addChild('Item');
            $item->addChild('ItemID', $itemId);

            // Add SKU if available
            if (isset($itemDetails['Item']['SKU']) && ! empty($itemDetails['Item']['SKU'])) {
                $item->addChild('SKU', $itemDetails['Item']['SKU']);
            }

            // Add ShippingPackageDetails with dimensions and weight
            $shippingPackageDetails = $item->addChild('ShippingPackageDetails');

            // Weight (eBay expects weight in pounds)
            if (isset($data['wt_act']) && $data['wt_act'] !== null) {
                $shippingPackageDetails->addChild('WeightMajor', (int) $data['wt_act']); // Whole pounds
                $shippingPackageDetails->addChild('WeightMinor', (int) (($data['wt_act'] - (int) $data['wt_act']) * 16)); // Ounces
            }

            // Dimensions (eBay expects dimensions in inches)
            if (isset($data['l']) && $data['l'] !== null) {
                $shippingPackageDetails->addChild('PackageDepth', (float) $data['l']);
            }
            if (isset($data['w']) && $data['w'] !== null) {
                $shippingPackageDetails->addChild('PackageWidth', (float) $data['w']);
            }
            if (isset($data['h']) && $data['h'] !== null) {
                $shippingPackageDetails->addChild('PackageHeight', (float) $data['h']);
            }

            $xmlBody = $xml->asXML();

            $endpoint = config('services.ebay.trading_api_endpoint');
            $headers = [
                'X-EBAY-API-COMPATIBILITY-LEVEL' => config('services.ebay.compat_level'),
                'X-EBAY-API-DEV-NAME' => config('services.ebay.dev_id'),
                'X-EBAY-API-APP-NAME' => config('services.ebay.app_id'),
                'X-EBAY-API-CERT-NAME' => config('services.ebay.cert_id'),
                'X-EBAY-API-CALL-NAME' => 'ReviseItem',
                'X-EBAY-API-SITEID' => config('services.ebay.site_id'),
                'Content-Type' => 'text/xml',
            ];

            $response = Http::withHeaders($headers)
                ->withBody($xmlBody, 'text/xml')
                ->post($endpoint);

            $body = $response->body();
            libxml_use_internal_errors(true);
            $xmlResp = simplexml_load_string($body);

            if ($xmlResp === false) {
                Log::error("Failed to parse eBay ReviseItem response for SKU: {$sku}", ['body' => $body]);

                return false;
            }

            $responseArray = json_decode(json_encode($xmlResp), true);
            $ack = $responseArray['Ack'] ?? 'Failure';

            if ($ack === 'Success' || $ack === 'Warning') {
                Log::info("Successfully updated eBay dimensions/weight for SKU: {$sku} on platform: {$platform}");

                return true;
            } else {
                $errors = $responseArray['Errors'] ?? [];
                $errorMsg = is_array($errors) && isset($errors['LongMessage']) ? $errors['LongMessage'] : 'Unknown error';
                Log::error("Failed to update eBay dimensions/weight for SKU: {$sku}", [
                    'ack' => $ack,
                    'errors' => $errors,
                ]);

                return false;
            }
        } catch (\Exception $e) {
            Log::error("Error pushing dim/wt to eBay ({$platform}) for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function pushToShopify($sku, $data)
    {
        try {
            // Get variant_id from ShopifySku
            $shopifySku = ShopifySku::where('sku', $sku)->first();

            if (! $shopifySku || ! $shopifySku->variant_id) {
                Log::warning("Shopify variant_id not found for SKU: {$sku}");

                return false;
            }

            $variantId = $shopifySku->variant_id;
            $storeUrl = 'https://'.config('services.shopify.store_url');
            $apiVersion = '2025-01';
            $accessToken = config('services.shopify.password');

            if (! $storeUrl || ! $accessToken) {
                Log::error('Shopify credentials missing');

                return false;
            }

            // Build payload with weight and dimensions
            $payload = [
                'variant' => [
                    'id' => $variantId,
                ],
            ];

            // Add weight (in grams) - Shopify expects weight in grams
            if (isset($data['wt_act']) && $data['wt_act'] !== null) {
                $payload['variant']['weight'] = (float) $data['wt_act'] * 453.592; // Convert lbs to grams
                $payload['variant']['weight_unit'] = 'g';
            }

            // Add dimensions (in cm) - Shopify expects dimensions in cm
            if (isset($data['l']) && $data['l'] !== null) {
                $payload['variant']['length'] = (float) $data['l'] * 2.54; // Convert inches to cm
            }
            if (isset($data['w']) && $data['w'] !== null) {
                $payload['variant']['width'] = (float) $data['w'] * 2.54; // Convert inches to cm
            }
            if (isset($data['h']) && $data['h'] !== null) {
                $payload['variant']['height'] = (float) $data['h'] * 2.54; // Convert inches to cm
            }

            // Rate limiting: 2 calls per second
            $rateLimitKey = 'shopify_api_rate_limit';
            $now = now();
            $windowStart = $now->copy()->startOfSecond();
            $recentCalls = Cache::get($rateLimitKey, []);
            $recentCalls = array_filter($recentCalls, function ($timestamp) use ($windowStart) {
                return $timestamp >= $windowStart->timestamp;
            });

            if (count($recentCalls) >= 2) {
                $waitTime = 1000000 - ($now->micro);
                usleep($waitTime + 100000);
                $recentCalls = [];
            }

            $recentCalls[] = now()->timestamp;
            Cache::put($rateLimitKey, $recentCalls, 2);

            $url = "{$storeUrl}/admin/api/{$apiVersion}/variants/{$variantId}.json";

            $response = Http::withHeaders([
                'X-Shopify-Access-Token' => $accessToken,
                'Content-Type' => 'application/json',
            ])->put($url, $payload);

            if ($response->successful()) {
                Log::info("Successfully updated Shopify dimensions/weight for SKU: {$sku}");

                return true;
            } else {
                Log::error("Failed to update Shopify dimensions/weight for SKU: {$sku}", [
                    'status' => $response->status(),
                    'response' => $response->json(),
                ]);

                return false;
            }
        } catch (\Exception $e) {
            Log::error("Error pushing dim/wt to Shopify for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function pushToWalmart($sku, $data)
    {
        try {
            $walmartService = new WalmartApiService;
            $accessToken = $walmartService->getAccessToken();

            if (! $accessToken) {
                Log::error('Failed to get Walmart access token');

                return false;
            }

            $baseUrl = config('services.walmart.api_endpoint');

            // Build payload for Walmart item update
            $payload = [
                'sku' => $sku,
            ];

            // Walmart expects dimensions in inches and weight in pounds
            if (isset($data['l']) || isset($data['w']) || isset($data['h']) || isset($data['wt_act'])) {
                $payload['product'] = [];

                if (isset($data['l']) && $data['l'] !== null) {
                    $payload['product']['shelfLength'] = (float) $data['l'];
                }
                if (isset($data['w']) && $data['w'] !== null) {
                    $payload['product']['shelfWidth'] = (float) $data['w'];
                }
                if (isset($data['h']) && $data['h'] !== null) {
                    $payload['product']['shelfHeight'] = (float) $data['h'];
                }
                if (isset($data['wt_act']) && $data['wt_act'] !== null) {
                    $payload['product']['productWeight'] = [
                        'value' => (float) $data['wt_act'],
                        'unit' => 'LB',
                    ];
                }
            }

            $endpoint = $baseUrl."/v3/items/{$sku}";

            $response = Http::withHeaders([
                'WM_SEC.ACCESS_TOKEN' => $accessToken,
                'WM_QOS.CORRELATION_ID' => uniqid(),
                'WM_SVC.NAME' => 'Walmart Marketplace',
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->put($endpoint, $payload);

            if ($response->successful()) {
                Log::info("Successfully updated Walmart dimensions/weight for SKU: {$sku}");

                return true;
            } else {
                Log::error("Failed to update Walmart dimensions/weight for SKU: {$sku}", [
                    'status' => $response->status(),
                    'response' => $response->json(),
                ]);

                return false;
            }
        } catch (\Exception $e) {
            Log::error("Error pushing dim/wt to Walmart for SKU {$sku}: ".$e->getMessage());

            return false;
        }
    }

    private function pushToDoba($sku, $data)
    {
        // Doba API not yet implemented
        Log::info("Pushing dim/wt to Doba for SKU: {$sku} - API not implemented");

        return false; // Return false to indicate not implemented
    }

    private function pushToTemu($sku, $data)
    {
        // Temu API not yet implemented
        Log::info("Pushing dim/wt to Temu for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToShein($sku, $data)
    {
        // Shein API not yet implemented
        Log::info("Pushing dim/wt to Shein for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToBestBuy($sku, $data)
    {
        // BestBuy API not yet implemented
        Log::info("Pushing dim/wt to BestBuy for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToMacy($sku, $data)
    {
        // Macy's API not yet implemented
        Log::info("Pushing dim/wt to Macy for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToReverb($sku, $data)
    {
        // Reverb API not yet implemented
        Log::info("Pushing dim/wt to Reverb for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToWayfair($sku, $data)
    {
        // Wayfair API not yet implemented
        Log::info("Pushing dim/wt to Wayfair for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToFaire($sku, $data)
    {
        // Faire API not yet implemented
        Log::info("Pushing dim/wt to Faire for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToAliExpress($sku, $data)
    {
        // AliExpress API not yet implemented
        Log::info("Pushing dim/wt to AliExpress for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToMercari($sku, $data)
    {
        // Mercari API not yet implemented
        Log::info("Pushing dim/wt to Mercari for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToFbMarketplace($sku, $data)
    {
        // Facebook Marketplace API not yet implemented
        Log::info("Pushing dim/wt to FB Marketplace for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToTikTokShop($sku, $data)
    {
        // TikTok Shop API not yet implemented
        Log::info("Pushing dim/wt to TikTok Shop for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToFbShop($sku, $data)
    {
        // Facebook Shop API not yet implemented
        Log::info("Pushing dim/wt to FB Shop for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToInstaShop($sku, $data)
    {
        // Instagram Shop API not yet implemented
        Log::info("Pushing dim/wt to Instagram Shop for SKU: {$sku} - API not implemented");

        return false;
    }

    private function pushToPls($sku, $data)
    {
        // PLS API not yet implemented
        Log::info("Pushing dim/wt to PLS for SKU: {$sku} - API not implemented");

        return false;
    }

    public function packageIncludesMaster()
    {
        return view('package-includes-master');
    }

    public function getPackageIncludesMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function storePackageIncludesMaster(Request $request)
    {
        try {
            // Build validation rules for all items
            $rules = ['sku' => 'required|string'];
            for ($i = 1; $i <= 10; $i++) {
                $rules["item{$i}"] = 'nullable|string';
            }

            $validated = $request->validate($rules);

            // Get the product by SKU to retrieve parent
            $existingProduct = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Check if product with same SKU already has package includes data
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                // Check if any item fields already exist
                $hasPackageIncludesData = false;
                for ($i = 1; $i <= 10; $i++) {
                    if (! empty($existingValues["item{$i}"])) {
                        $hasPackageIncludesData = true;
                        break;
                    }
                }

                if ($hasPackageIncludesData) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has package includes data. Please use edit instead.',
                    ], 409);
                }
            }

            // Prepare Values array with item fields
            $values = [];

            for ($i = 1; $i <= 10; $i++) {
                if (! empty($validated["item{$i}"])) {
                    $values["item{$i}"] = $validated["item{$i}"];
                }
            }

            // Update existing product or create new one
            if ($existingProduct) {
                // Merge with existing Values
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                if (! is_array($existingValues)) {
                    $existingValues = [];
                }

                $mergedValues = array_merge($existingValues, $values);
                $existingProduct->Values = $mergedValues;
                $existingProduct->save();
                $product = $existingProduct;
            } else {
                // Create new product (shouldn't happen if SKU dropdown is working correctly)
                $product = ProductMaster::create([
                    'sku' => $validated['sku'],
                    'parent' => $parent,
                    'Values' => ! empty($values) ? $values : null,
                ]);
            }

            // If parent exists, also create/update the parent row
            if ($parent) {
                $parentSku = 'PARENT '.$parent;
                $parentRow = ProductMaster::where('sku', $parentSku)
                    ->where('parent', $parent)
                    ->first();

                if (! $parentRow) {
                    ProductMaster::create([
                        'sku' => $parentSku,
                        'parent' => $parent,
                        'Values' => null,
                    ]);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Package includes data saved successfully',
                'data' => $product,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importPackageIncludesMaster(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings
            $columnIndices = [];

            // Find SKU column
            foreach ($headers as $index => $header) {
                if ($header === 'sku') {
                    $columnIndices['sku'] = $index;
                    break;
                }
            }

            // Find Item columns (Item1 through Item10)
            for ($i = 1; $i <= 10; $i++) {
                $itemKey = "item{$i}";
                foreach ($headers as $index => $header) {
                    if (in_array($header, [$itemKey, "item_{$i}", "item{$i}"])) {
                        $columnIndices[$itemKey] = $index;
                        break;
                    }
                }

                // If not found, try partial match
                if (! isset($columnIndices[$itemKey])) {
                    foreach ($headers as $index => $header) {
                        if (strpos($header, 'item') !== false && (strpos($header, (string) $i) !== false || preg_match('/item\s*'.$i.'/i', $header))) {
                            $columnIndices[$itemKey] = $index;
                            break;
                        }
                    }
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)
                    ->where('sku', 'NOT LIKE', 'PARENT %')
                    ->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update Item columns (Item1 through Item10) if they exist and have values
                for ($i = 1; $i <= 10; $i++) {
                    $itemKey = "item{$i}";
                    if (isset($columnIndices[$itemKey]) && isset($row[$columnIndices[$itemKey]])) {
                        $itemValue = trim($row[$columnIndices[$itemKey]]);
                        if ($itemValue !== '') {
                            $values[$itemKey] = $itemValue;
                            $hasChanges = true;
                        }
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('Package Includes Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function qaMaster()
    {
        return view('qa-master');
    }

    public function getQAMasterData(Request $request)
    {
        // Fetch all products from the database ordered by parent and SKU
        $products = ProductMaster::orderBy('parent', 'asc')
            ->orderByRaw("CASE WHEN sku LIKE 'PARENT %' THEN 1 ELSE 0 END")
            ->orderBy('sku', 'asc')
            ->get();

        // Fetch all shopify SKUs and normalize keys by replacing non-breaking spaces
        $shopifySkus = ShopifySku::all()->keyBy(function ($item) {
            // Normalize SKU: replace non-breaking spaces (\u00a0) with regular spaces
            return str_replace("\u{00a0}", ' ', $item->sku);
        });

        // Prepare data in the same format as your sheet (flatten Values)
        $result = [];
        foreach ($products as $product) {
            $row = [
                'id' => $product->id,
                'Parent' => $product->parent,
                'SKU' => $product->sku,
                'title150' => $product->title150,
                'title100' => $product->title100,
                'title80' => $product->title80,
                'title60' => $product->title60,
                'bullet1' => $product->bullet1,
                'bullet2' => $product->bullet2,
                'bullet3' => $product->bullet3,
                'bullet4' => $product->bullet4,
                'bullet5' => $product->bullet5,
                'product_description' => $product->product_description,
                'feature1' => $product->feature1,
                'feature2' => $product->feature2,
                'feature3' => $product->feature3,
                'feature4' => $product->feature4,
                'main_image' => $product->main_image,
                'main_image_brand' => $product->main_image_brand,
                'image1' => $product->image1,
                'image2' => $product->image2,
                'image3' => $product->image3,
                'image4' => $product->image4,
                'image5' => $product->image5,
                'image6' => $product->image6,
                'image7' => $product->image7,
                'image8' => $product->image8,
                'image9' => $product->image9,
                'image10' => $product->image10,
                'image11' => $product->image11,
                'image12' => $product->image12,
            ];

            // Merge the Values array (if not null)
            if (is_array($product->Values)) {
                $row = array_merge($row, $product->Values);
            } elseif (is_string($product->Values)) {
                $values = json_decode($product->Values, true);
                if (is_array($values)) {
                    $row = array_merge($row, $values);
                }
            }

            // Add Shopify inv and quantity if available
            // Normalize the product SKU for lookup
            $normalizedSku = str_replace("\u{00a0}", ' ', $product->sku);

            if (isset($shopifySkus[$normalizedSku])) {
                $shopifyData = $shopifySkus[$normalizedSku];
                $row['shopify_inv'] = $shopifyData->inv !== null ? (float) $shopifyData->inv : 0;
                $row['shopify_quantity'] = $shopifyData->quantity !== null ? (float) $shopifyData->quantity : 0;
                $shopifyImage = $shopifyData->image_src ?? null;
            } else {
                $row['shopify_inv'] = 0;
                $row['shopify_quantity'] = 0;
                $shopifyImage = null;
            }

            // image_path is inside $row (from Values JSON)
            $localImage = isset($row['image_path']) && $row['image_path'] ? $row['image_path'] : null;
            if ($shopifyImage) {
                $row['image_path'] = $shopifyImage; // Use Shopify URL
            } elseif ($localImage) {
                $row['image_path'] = '/'.ltrim($localImage, '/'); // Use local path, ensure leading slash
            } else {
                $row['image_path'] = null;
            }

            $result[] = $row;
        }

        return response()->json([
            'message' => 'Data loaded from database',
            'data' => $result,
            'status' => 200,
        ]);
    }

    public function storeQAMaster(Request $request)
    {
        try {
            // Build validation rules for all questions and answers
            $rules = ['sku' => 'required|string'];
            for ($i = 1; $i <= 10; $i++) {
                $rules["question{$i}"] = 'nullable|string';
                $rules["answer{$i}"] = 'nullable|string';
            }

            $validated = $request->validate($rules);

            // Get the product by SKU to retrieve parent
            $existingProduct = ProductMaster::where('sku', $validated['sku'])
                ->where('sku', 'NOT LIKE', 'PARENT %')
                ->first();

            $parent = null;
            if ($existingProduct) {
                $parent = $existingProduct->parent;
            }

            // Check if product with same SKU already has Q&A data
            if ($existingProduct) {
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                // Check if any Q&A fields already exist
                $hasQAData = false;
                for ($i = 1; $i <= 10; $i++) {
                    if (! empty($existingValues["question{$i}"]) || ! empty($existingValues["answer{$i}"])) {
                        $hasQAData = true;
                        break;
                    }
                }

                if ($hasQAData) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This SKU already has Q&A data. Please use edit instead.',
                    ], 409);
                }
            }

            // Prepare Values array with Q&A fields
            $values = [];

            for ($i = 1; $i <= 10; $i++) {
                if (! empty($validated["question{$i}"])) {
                    $values["question{$i}"] = $validated["question{$i}"];
                }
                if (! empty($validated["answer{$i}"])) {
                    $values["answer{$i}"] = $validated["answer{$i}"];
                }
            }

            // Update existing product or create new one
            if ($existingProduct) {
                // Merge with existing Values
                $existingValues = is_array($existingProduct->Values) ? $existingProduct->Values :
                                 (is_string($existingProduct->Values) ? json_decode($existingProduct->Values, true) : []);

                $mergedValues = array_merge($existingValues ?? [], $values);

                $existingProduct->update([
                    'Values' => $mergedValues,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Q&A data updated successfully',
                    'data' => $existingProduct,
                ]);
            } else {
                // Create new product
                $newProduct = ProductMaster::create([
                    'sku' => $validated['sku'],
                    'parent' => $parent,
                    'Values' => $values,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Q&A data created successfully',
                    'data' => $newProduct,
                ]);
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error saving data: '.$e->getMessage(),
            ], 500);
        }
    }

    public function importQAMaster(Request $request)
    {
        $request->validate([
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $file = $request->file('excel_file');

            // Load spreadsheet - PhpSpreadsheet handles both Excel and CSV
            $spreadsheet = IOFactory::load($file->getPathName());

            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            if (count($rows) < 2) {
                return response()->json([
                    'success' => false,
                    'message' => 'Excel file is empty or has no data rows',
                ], 422);
            }

            // Clean headers - normalize to lowercase and replace spaces/special chars
            $headers = array_map(function ($header) {
                if ($header === null) {
                    return '';
                }

                return strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $header)));
            }, $rows[0]);

            // Remove header row
            unset($rows[0]);

            // Expected column mappings
            $columnIndices = [];

            // Find SKU column (support "sku", "seller_sku", and variations)
            foreach ($headers as $index => $header) {
                if (! empty($header) && strpos($header, 'sku') !== false) {
                    $columnIndices['sku'] = $index;
                    break;
                }
            }

            // Find Question and Answer columns
            // Support both formats: Question1/Answer1 and FAQ 1/ANS 1
            for ($i = 1; $i <= 10; $i++) {
                $questionKey = "question{$i}";
                $answerKey = "answer{$i}";

                // Find Question column - try multiple patterns
                foreach ($headers as $index => $header) {
                    // Standard format: question1, question_1, question 1
                    if (in_array($header, [$questionKey, "question_{$i}", "question{$i}"])) {
                        $columnIndices[$questionKey] = $index;
                        break;
                    }
                    // FAQ format: faq_1, faq1
                    if (in_array($header, ["faq_{$i}", "faq{$i}"])) {
                        $columnIndices[$questionKey] = $index;
                        break;
                    }
                }

                // If not found, try partial match
                if (! isset($columnIndices[$questionKey])) {
                    foreach ($headers as $index => $header) {
                        // Match question/FAQ with number
                        if ((strpos($header, 'question') !== false || strpos($header, 'faq') !== false) &&
                            (strpos($header, (string) $i) !== false || preg_match('/(question|faq)\s*'.$i.'/i', $header))) {
                            $columnIndices[$questionKey] = $index;
                            break;
                        }
                    }
                }

                // Find Answer column - try multiple patterns
                foreach ($headers as $index => $header) {
                    // Standard format: answer1, answer_1, answer 1
                    if (in_array($header, [$answerKey, "answer_{$i}", "answer{$i}"])) {
                        $columnIndices[$answerKey] = $index;
                        break;
                    }
                    // ANS format: ans_1, ans1
                    if (in_array($header, ["ans_{$i}", "ans{$i}"])) {
                        $columnIndices[$answerKey] = $index;
                        break;
                    }
                }

                // If not found, try partial match
                if (! isset($columnIndices[$answerKey])) {
                    foreach ($headers as $index => $header) {
                        // Match answer/ANS with number
                        if ((strpos($header, 'answer') !== false || strpos($header, 'ans') !== false) &&
                            (strpos($header, (string) $i) !== false || preg_match('/(answer|ans)\s*'.$i.'/i', $header))) {
                            $columnIndices[$answerKey] = $index;
                            break;
                        }
                    }
                }
            }

            if (! isset($columnIndices['sku'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'SKU column not found in the Excel file',
                ], 422);
            }

            $imported = 0;
            $updated = 0;
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // +2 because we removed header and arrays are 0-indexed

                // Skip empty rows
                if (empty($row[$columnIndices['sku']])) {
                    continue;
                }

                $sku = trim($row[$columnIndices['sku']]);

                // Find product by SKU
                $product = ProductMaster::where('sku', $sku)
                    ->where('sku', 'NOT LIKE', 'PARENT %')
                    ->first();

                if (! $product) {
                    $errors[] = "Row {$rowNumber}: SKU '{$sku}' not found in database";

                    continue;
                }

                // Get existing Values
                $values = is_array($product->Values) ? $product->Values : json_decode($product->Values, true);
                if (! is_array($values)) {
                    $values = [];
                }

                $hasChanges = false;

                // Update Question and Answer columns (Question1 through Question10, Answer1 through Answer10)
                for ($i = 1; $i <= 10; $i++) {
                    $questionKey = "question{$i}";
                    $answerKey = "answer{$i}";

                    // Update Question if column exists and has value
                    if (isset($columnIndices[$questionKey]) && isset($row[$columnIndices[$questionKey]])) {
                        $questionValue = trim($row[$columnIndices[$questionKey]]);
                        if ($questionValue !== '') {
                            $values[$questionKey] = $questionValue;
                            $hasChanges = true;
                        }
                    }

                    // Update Answer if column exists and has value
                    if (isset($columnIndices[$answerKey]) && isset($row[$columnIndices[$answerKey]])) {
                        $answerValue = trim($row[$columnIndices[$answerKey]]);
                        if ($answerValue !== '') {
                            $values[$answerKey] = $answerValue;
                            $hasChanges = true;
                        }
                    }
                }

                // Update product if there are changes
                if ($hasChanges) {
                    $product->Values = $values;
                    $product->save();
                    $updated++;
                    $imported++;
                }
            }

            $message = "Successfully imported {$imported} record(s). Updated {$updated} record(s).";
            if (count($errors) > 0) {
                $message .= ' '.count($errors).' error(s) occurred.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'imported' => $imported,
                'updated' => $updated,
                'errors' => $errors,
            ]);

        } catch (\Exception $e) {
            Log::error('Q&A Master Import Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Import failed: '.$e->getMessage(),
            ], 500);
        }
    }
}
