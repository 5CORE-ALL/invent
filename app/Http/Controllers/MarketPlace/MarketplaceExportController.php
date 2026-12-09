<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Services\MarketplaceExport\ExportTemplateParser;
use App\Services\MarketplaceExport\MarketplaceExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Marketplace Export: for marketplaces without a working API (or none at all), fill the marketplace's own upload
 * template from our masters. See MarketplaceExportService for how a value is chosen.
 */
class MarketplaceExportController extends Controller
{
    public function __construct(private readonly MarketplaceExportService $service) {}

    public function index(Request $request)
    {
        $templates = $this->service->templateList();
        $itemPages = [];
        foreach ($templates as $t) {
            $channel = \App\Support\Marketplace\ChannelItemData::forTemplate((string) $t['key']);
            if ($channel !== null) {
                $itemPages[(string) $t['key']] = ['label' => $channel['label'], 'url' => url($channel['base'])];
            }
        }

        return view('market-places.marketplace_export', [
            'templates' => $templates,
            'sources' => MarketplaceExportService::SOURCES,
            'selected' => (string) $request->query('template', ''),
            'itemPages' => (object) $itemPages,
        ]);
    }

    /** Grid rows + template info. */
    public function data(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['status' => 404, 'message' => 'Template not found. Upload it first.'], 404);
        }

        $saved = [];
        foreach (DB::table('export_sku_data')->where('template_key', $tpl['key'])->get(['sku', 'category_code', 'category_state', 'values']) as $row) {
            $values = json_decode((string) ($row->values ?? ''), true);
            $saved[$this->key((string) $row->sku)] = [
                'category' => (string) ($row->category_code ?? ''),
                'state' => (string) ($row->category_state ?? ''),
                'typed' => is_array($values) ? count(array_filter($values, static fn ($v) => trim((string) $v) !== '')) : 0,
            ];
        }

        // A marketplace with an Item Data page (Macy's) takes the category of every SKU from that page.
        $page = $this->pageOverlay($tpl, array_column($this->productRows(), 'sku'), false);

        $rows = [];
        foreach ($this->productRows() as $p) {
            $s = $saved[$this->key($p['sku'])] ?? null;
            $category = $s['category'] ?? '';
            $state = $s['state'] ?? '';
            if ($category === '' && ($only = $this->onlyCategory($tpl)) !== '') {
                $category = $only; // a template with one category: every SKU is in it
                $state = 'confirmed';
            }
            $fromPage = (string) ($page[$this->key($p['sku'])]['category'] ?? '');
            if ($fromPage !== '') {
                $category = $fromPage;
                $state = 'confirmed';
            }
            $rows[] = [
                'sku' => $p['sku'],
                'parent' => $p['parent'],
                'title' => $p['title'],
                'category' => $category,
                'state' => $state,
                'typed' => $s['typed'] ?? 0,
            ];
        }

        return response()->json([
            'status' => 200,
            'template' => ['key' => $tpl['key'], 'name' => $tpl['name'], 'categories' => $tpl['categories'], 'fields' => count($tpl['fields'])],
            'data' => $rows,
        ]);
    }

    public function uploadTemplate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            // The extension is checked, not the detected MIME type: the server's MIME database reports some perfectly good
            // .xlsx files (zipped differently by the tool that made them) as plain zip. The file is opened and read below.
            'file' => 'required|file|extensions:xlsx,xlsm|max:20480',
        ]);
        $key = Str::slug($data['name']) ?: 'template';

        try {
            $tmp = $request->file('file')->getRealPath();
            $parsed = (new ExportTemplateParser)->parse($tmp);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Could not read this template: '.$e->getMessage()], 422);
        }
        if ($parsed['fields'] === []) {
            return response()->json(['success' => false, 'message' => 'No columns found in the template. Row 1 of the "Data" sheet must have the column names.'], 422);
        }

        $path = 'export-templates/'.$key.'.xlsx';
        Storage::disk('local')->put($path, file_get_contents($request->file('file')->getRealPath()));

        $now = now();
        $payload = [
            'name' => $data['name'],
            'file_path' => $path,
            'data_sheet' => $parsed['data_sheet'],
            'first_row' => $parsed['first_row'],
            'fields' => json_encode($parsed['fields'], JSON_UNESCAPED_UNICODE),
            'categories' => json_encode($parsed['categories'], JSON_UNESCAPED_UNICODE),
            'uploaded_by' => $request->user()?->id,
            'updated_at' => $now,
        ];
        if (DB::table('export_templates')->where('key', $key)->exists()) {
            DB::table('export_templates')->where('key', $key)->update($payload);
        } else {
            DB::table('export_templates')->insert($payload + ['key' => $key, 'created_at' => $now]);
        }

        // A first upload gets a starting mapping guessed from the column names; a re-upload keeps what was set.
        $seeded = 0;
        $have = $this->service->mapping($key);
        foreach ($this->service->defaultMapping($parsed['fields']) as $code => $m) {
            if (isset($have[$code])) {
                continue;
            }
            DB::table('export_template_mappings')->insert([
                'template_key' => $key, 'field_code' => $code, 'source' => $m['source'],
                'fixed_value' => $m['fixed'] !== '' ? $m['fixed'] : null, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $seeded++;
        }

        // A marketplace with an Item Data page: the categories and columns of the sheet become the ones of that page too.
        $channel = $this->linkedChannel(['key' => $key]);
        if ($channel !== null) {
            try {
                $catalog = new \App\Services\MarketplaceExport\ChannelCategoryCatalog;
                $fresh = $this->service->template($key);
                if ($catalog->ready() && $fresh !== null) {
                    $catalog->importSheet($channel, $fresh);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Item Data categories from the uploaded template failed', ['channel' => $channel, 'error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'success' => true,
            'key' => $key,
            'fields' => count($parsed['fields']),
            'categories' => count($parsed['categories']),
            'mapped' => $seeded,
            'message' => 'Template "'.$data['name'].'" read: '.count($parsed['fields']).' columns, '.count($parsed['categories']).' categories.',
        ]);
    }

    public function mapping(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        $map = $this->service->mapping($tpl['key']);
        $rows = [];
        foreach ($tpl['fields'] as $f) {
            $m = $map[$f['code']] ?? ['source' => '', 'fixed' => ''];
            $rows[] = [
                'code' => $f['code'],
                'label' => $f['label'],
                'required_in' => count(array_filter($f['req'], static fn ($r) => $r === 'R')),
                'source' => $m['source'],
                'fixed' => $m['fixed'],
                'options' => count($f['options']),
                'options_list' => count($f['options']) <= 400 ? $f['options'] : [],
            ];
        }

        return response()->json(['success' => true, 'rows' => $rows, 'categories' => count($tpl['categories'])]);
    }

    public function saveMapping(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        $rows = (array) $request->input('rows', []);
        $valid = array_keys(MarketplaceExportService::SOURCES);
        $codes = array_column($tpl['fields'], 'code');
        $now = now();
        $n = 0;
        foreach ($rows as $r) {
            $code = (string) ($r['code'] ?? '');
            $source = (string) ($r['source'] ?? '');
            if (! in_array($code, $codes, true) || ! in_array($source, $valid, true)) {
                continue;
            }
            $fixed = $source === 'fixed' ? trim((string) ($r['fixed'] ?? '')) : '';
            DB::table('export_template_mappings')->updateOrInsert(
                ['template_key' => $tpl['key'], 'field_code' => $code],
                ['source' => $source, 'fixed_value' => $fixed !== '' ? $fixed : null, 'updated_at' => $now]
            );
            $n++;
        }

        return response()->json(['success' => true, 'saved' => $n, 'message' => 'Mapping saved.']);
    }

    /** Set (or clear) the category of SKUs. */
    public function setCategory(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        // Category is chosen per parent: every child SKU of the given parents gets it.
        $skus = array_values(array_unique(array_merge($this->skus($request), $this->childrenOf((array) $request->input('parents', [])))));
        $category = trim((string) $request->input('category', ''));
        if ($category !== '' && ! in_array($category, $tpl['categories'], true)) {
            return response()->json(['success' => false, 'message' => 'That is not a category of this template.'], 422);
        }
        foreach ($skus as $sku) {
            $this->saveSku($tpl['key'], $sku, [
                'category_code' => $category !== '' ? $category : null,
                'category_state' => $category !== '' ? 'confirmed' : null,
            ]);
        }
        $this->storeOnItemPage($tpl, $skus, $category);

        return response()->json(['success' => true, 'count' => count($skus), 'category' => $category, 'skus' => $skus]);
    }

    /** Suggest a category for the given SKUs that have none (nothing is exported until it is confirmed). */
    public function suggest(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        // One suggestion per parent (a SKU without a parent is its own group); every child of the parent gets it.
        $wantedParents = array_map('strval', (array) $request->input('parents', []));
        $wantedSkus = array_flip(array_map([$this, 'key'], $this->skus($request)));
        $groups = [];
        foreach ($this->productRows() as $p) {
            $groupKey = $p['parent'] !== '' ? 'p:'.$this->key($p['parent']) : 's:'.$this->key($p['sku']);
            $groups[$groupKey]['label'] = $p['parent'] !== '' ? $p['parent'] : $p['sku'];
            $groups[$groupKey]['children'][] = $p;
            $groups[$groupKey]['wanted'] = ($groups[$groupKey]['wanted'] ?? false)
                || isset($wantedSkus[$this->key($p['sku'])])
                || ($p['parent'] !== '' && in_array($p['parent'], $wantedParents, true));
        }
        $assigned = [];
        foreach (DB::table('export_sku_data')->where('template_key', $tpl['key'])->whereNotNull('category_code')->get(['sku', 'category_code']) as $row) {
            $assigned[$this->key((string) $row->sku)] = (string) $row->category_code;
        }
        // SKUs that already have a category on the Item Data page are not suggested again.
        foreach ($this->pageOverlay($tpl, array_column($this->productRows(), 'sku'), false) as $k => $over) {
            if ($over['category'] !== '') {
                $assigned[$k] = $over['category'];
            }
        }

        $done = 0;
        $none = 0;
        $items = [];
        foreach ($groups as $g) {
            if (empty($g['wanted'])) {
                continue;
            }
            $hasOne = false;
            foreach ($g['children'] as $c) {
                $hasOne = $hasOne || isset($assigned[$this->key($c['sku'])]);
            }
            if ($hasOne) {
                continue; // already has a category: not overwritten
            }
            $titles = implode(' ', array_slice(array_filter(array_map(static fn ($c) => $c['title'], $g['children'])), 0, 3));
            $cat = $this->service->suggestCategory($titles !== '' ? $titles : (string) $g['label'], $tpl['categories']);
            if ($cat === null) {
                $none++;

                continue;
            }
            foreach ($g['children'] as $c) {
                $this->saveSku($tpl['key'], $c['sku'], ['category_code' => $cat, 'category_state' => 'suggested']);
                $items[$c['sku']] = $cat;
            }
            $done++;
        }

        return response()->json(['success' => true, 'suggested' => $done, 'no_match' => $none, 'items' => (object) $items]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        $skus = $this->skus($request);
        // A confirmed suggestion becomes the category of the SKU on the Item Data page too.
        foreach (DB::table('export_sku_data')->where('template_key', $tpl['key'])->whereIn('sku', $skus)
            ->where('category_state', 'suggested')->whereNotNull('category_code')->get(['sku', 'category_code']) as $s) {
            $this->storeOnItemPage($tpl, [(string) $s->sku], (string) $s->category_code);
        }
        $n = DB::table('export_sku_data')->where('template_key', $tpl['key'])->whereIn('sku', $skus)
            ->where('category_state', 'suggested')->update(['category_state' => 'confirmed', 'updated_at' => now()]);

        return response()->json(['success' => true, 'confirmed' => $n]);
    }

    /** All columns of the SKU's category with the value each would get and where it comes from. */
    public function skuDetail(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        $sku = trim((string) $request->query('sku', ''));
        if (! $tpl || $sku === '') {
            return response()->json(['success' => false, 'message' => 'Template or SKU missing.'], 404);
        }
        $saved = DB::table('export_sku_data')->where('template_key', $tpl['key'])->where('sku', $sku)->first();
        $category = trim((string) ($saved->category_code ?? ''));
        $over = $this->pageOverlay($tpl, [$sku])[$this->key($sku)] ?? null;
        if ($over !== null && $over['category'] !== '') {
            $category = $over['category']; // the Item Data page decides
        }
        if (! in_array($category, $tpl['categories'], true)) {
            $category = $this->onlyCategory($tpl);
        }
        if ($category === '') {
            return response()->json(['success' => false, 'message' => 'Choose a category for this SKU first.'], 422);
        }
        $typed = array_merge($over['values'] ?? [], json_decode((string) ($saved->values ?? ''), true) ?: []);
        $resolved = $this->service->resolve($tpl, $category, $this->service->mapping($tpl['key']), $typed, $this->service->masterValues($sku));

        $fields = [];
        foreach ($tpl['fields'] as $f) {
            $r = $resolved[$f['code']];
            if (! $r['applicable']) {
                continue;
            }
            $fields[] = [
                'code' => $f['code'],
                'label' => $f['label'],
                'required' => $r['required'],
                'value' => $r['value'],
                'source' => $r['source'],
                'invalid' => $r['invalid'],
                'options' => count($f['options']) <= 400 ? $f['options'] : [],
                'many_options' => count($f['options']) > 400,
                'description' => $f['description'],
                'example' => $f['example'],
            ];
        }
        usort($fields, static fn ($a, $b) => [$b['required'], $a['value'] !== ''] <=> [$a['required'], $b['value'] !== '']);

        return response()->json(['success' => true, 'sku' => $sku, 'category' => $category, 'fields' => $fields]);
    }

    /** Type a value for fields on one or many SKUs (empty value removes the typed value). */
    public function saveValues(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        $skus = $this->skus($request);
        $values = (array) $request->input('values', []);
        $codes = array_column($tpl['fields'], 'code');
        $values = array_filter($values, static fn ($v, $k) => in_array((string) $k, $codes, true), ARRAY_FILTER_USE_BOTH);
        if ($skus === [] || $values === []) {
            return response()->json(['success' => false, 'message' => 'Nothing to save.'], 422);
        }
        foreach ($skus as $sku) {
            $row = DB::table('export_sku_data')->where('template_key', $tpl['key'])->where('sku', $sku)->first();
            $current = json_decode((string) ($row->values ?? ''), true) ?: [];
            foreach ($values as $code => $v) {
                $v = trim((string) $v);
                if ($v === '') {
                    unset($current[$code]);
                } else {
                    $current[$code] = $v;
                }
            }
            $this->saveSku($tpl['key'], $sku, ['values' => json_encode($current, JSON_UNESCAPED_UNICODE)]);
        }

        // The data page shows the new value of the edited cells straight away.
        $rows = count($skus) <= 5 ? $this->cellRows($tpl, $skus, false) : [];

        return response()->json(['success' => true, 'count' => count($skus), 'rows' => $rows]);
    }

    /** The "<Marketplace> Data" page: every column of the template, one row per SKU under its parent. */
    public function sheet(Request $request)
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return redirect()->route('marketplace.export')->with('error', 'Upload the template first.');
        }
        $columns = [];
        foreach ($tpl['fields'] as $i => $f) {
            $columns[] = [
                'i' => $i,
                'code' => $f['code'],
                'label' => $f['label'],
                'options' => count($f['options']) <= 400 ? $f['options'] : [],
                'many' => count($f['options']) > 400,
                'req' => count(array_filter($f['req'], static fn ($r) => $r === 'R')),
                'description' => $f['description'],
            ];
        }

        return view('market-places.marketplace_export_data', [
            'tplKey' => $tpl['key'],
            'tplName' => $tpl['name'],
            'columns' => $columns,
            'categories' => $tpl['categories'],
        ]);
    }

    /**
     * Resolved cells (value + where it comes from) of some SKUs, for the data page. Master data is cached for a few
     * minutes because reading it per SKU is the slow part; "fresh" re-reads it.
     */
    public function rows(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        @set_time_limit(300);

        // cache_only: the data page opens at once with the master data the server already holds, then asks for the rest in
        // the background (and a scheduled job keeps that data warm), so nothing waits on the slow master reading.
        return response()->json(['success' => true, 'rows' => $this->cellRows($tpl, $this->skus($request), (bool) $request->input('fresh', false), (bool) $request->input('cache_only', false))]);
    }

    /**
     * @param  array<string, mixed>  $tpl
     * @param  list<string>  $skus
     * @return list<array<string, mixed>>
     */
    private function cellRows(array $tpl, array $skus, bool $fresh, bool $cacheOnly = false): array
    {
        $mapping = $this->service->mapping($tpl['key']);
        $saved = [];
        foreach (DB::table('export_sku_data')->where('template_key', $tpl['key'])->whereIn('sku', $skus)->get() as $row) {
            $saved[$this->key((string) $row->sku)] = $row;
        }
        $page = $this->pageOverlay($tpl, $skus);
        $out = [];
        foreach ($skus as $sku) {
            $row = $saved[$this->key($sku)] ?? null;
            $category = trim((string) ($row->category_code ?? ''));
            if (! in_array($category, $tpl['categories'], true)) {
                $category = $this->onlyCategory($tpl);
            }
            $over = $page[$this->key($sku)] ?? null;
            $state = (string) ($row->category_state ?? '');
            if ($over !== null && $over['category'] !== '') {
                $category = $over['category']; // the Item Data page decides
                $state = 'confirmed';
            }
            $typed = array_merge($over['values'] ?? [], json_decode((string) ($row->values ?? ''), true) ?: []);
            $cacheKey = self::masterCacheKey($sku);
            if ($fresh) {
                \Illuminate\Support\Facades\Cache::forget($cacheKey);
            }
            if ($cacheOnly) {
                $master = \Illuminate\Support\Facades\Cache::get($cacheKey);
                if (! is_array($master)) {
                    // Not read yet: the page asks again in the background.
                    $out[] = ['sku' => $sku, 'category' => $category, 'state' => $state, 'v' => null, 'm' => null];

                    continue;
                }
            } else {
                $master = \Illuminate\Support\Facades\Cache::remember($cacheKey, self::MASTER_TTL, fn () => $this->service->masterValues($sku));
            }
            $resolved = $this->service->resolve($tpl, $category, $mapping, $typed, $master);

            $values = [];
            $meta = [];
            foreach ($tpl['fields'] as $f) {
                $r = $resolved[$f['code']];
                $values[] = $r['value'];
                // s: t typed, m master, f fixed, c category, e empty; flags: r required, i invalid value, n not used by the category
                $meta[] = ($r['applicable'] ? substr($r['source'], 0, 1) : 'n').($r['required'] ? 'r' : '').($r['invalid'] ? 'i' : '');
            }
            $out[] = ['sku' => $sku, 'category' => $category, 'state' => $state, 'v' => $values, 'm' => $meta];
        }

        return $out;
    }

    /**
     * @param  mixed  $parents
     * @return list<string> child SKUs of the given parent names
     */
    private function childrenOf(mixed $parents): array
    {
        $wanted = array_flip(array_map(fn ($p) => $this->key((string) $p), (array) $parents));
        if ($wanted === []) {
            return [];
        }
        $out = [];
        foreach ($this->productRows() as $p) {
            if ($p['parent'] !== '' && isset($wanted[$this->key($p['parent'])])) {
                $out[] = $p['sku'];
            }
        }

        return $out;
    }

    /** What an export of these SKUs would give: ready, skipped (no category), missing required columns. */
    public function check(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        @set_time_limit(600);
        $prepared = $this->prepare($tpl, $this->skus($request));

        $missing = [];
        foreach ($prepared['rows'] as $row) {
            $labels = $this->service->missingLabels($tpl, $row['resolved']);
            if ($labels !== []) {
                $missing[] = ['sku' => $row['sku'], 'category' => $row['category'], 'fields' => $labels];
            }
        }

        return response()->json([
            'success' => true,
            'total' => count($prepared['rows']) + count($prepared['no_category']),
            'exportable' => count($prepared['rows']),
            'complete' => count($prepared['rows']) - count($missing),
            'suggested_only' => $prepared['suggested'],
            'no_category' => $prepared['no_category'],
            'missing' => array_slice($missing, 0, 300),
            'missing_count' => count($missing),
        ]);
    }

    public function download(Request $request)
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            abort(404, 'Template not found.');
        }
        @set_time_limit(900);
        @ini_set('memory_limit', '1G');
        $skus = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $request->input('skus', '')) ?: [])));
        $prepared = $this->prepare($tpl, $skus);
        if ($prepared['rows'] === []) {
            abort(422, 'None of the selected SKUs has a category. Choose categories first.');
        }

        $file = $this->service->buildWorkbook($tpl, $prepared['rows']);

        return response()->download($file, $tpl['key'].'_export_'.now()->format('Ymd_His').'.xlsx')->deleteFileAfterSend(true);
    }

    // ----------------------------------------------------------------- helpers

    /**
     * @param  array<string, mixed>  $tpl
     * @param  list<string>  $skus
     * @return array{rows: list<array<string, mixed>>, no_category: list<string>, suggested: int}
     */
    private function prepare(array $tpl, array $skus): array
    {
        $mapping = $this->service->mapping($tpl['key']);
        $saved = [];
        foreach (DB::table('export_sku_data')->where('template_key', $tpl['key'])->whereIn('sku', $skus)->get() as $row) {
            $saved[$this->key((string) $row->sku)] = $row;
        }
        $page = $this->pageOverlay($tpl, $skus);
        $rows = [];
        $noCategory = [];
        $suggested = 0;
        foreach ($skus as $sku) {
            $row = $saved[$this->key($sku)] ?? null;
            $over = $page[$this->key($sku)] ?? null;
            $category = trim((string) ($row->category_code ?? ''));
            if ($over !== null && $over['category'] !== '') {
                $category = $over['category']; // the category chosen on the Item Data page
                $row = null;
            }
            if ($category === '' || ! in_array($category, $tpl['categories'], true)) {
                $category = $this->onlyCategory($tpl);
            }
            if ($category === '') {
                $noCategory[] = $sku;

                continue;
            }
            if (($row->category_state ?? '') === 'suggested') {
                $suggested++;
            }
            $typed = array_merge($over['values'] ?? [], json_decode((string) ($saved[$this->key($sku)]->values ?? ''), true) ?: []);
            $rows[] = [
                'sku' => $sku,
                'category' => $category,
                'resolved' => $this->service->resolve($tpl, $category, $mapping, $typed, \Illuminate\Support\Facades\Cache::remember(self::masterCacheKey($sku), self::MASTER_TTL, fn () => $this->service->masterValues($sku))),
            ];
        }

        return ['rows' => $rows, 'no_category' => $noCategory, 'suggested' => $suggested];
    }

    /** @return array<string, mixed>|null */
    private function template(Request $request): ?array
    {
        return $this->service->template((string) ($request->input('template') ?? $request->query('template', '')));
    }

    /** @return list<string> */
    private function skus(Request $request): array
    {
        $skus = $request->input('skus', []);
        if (is_string($skus)) {
            $skus = preg_split('/\R/', $skus) ?: [];
        }

        return array_values(array_unique(array_filter(array_map(static fn ($s) => trim((string) $s), (array) $skus), static fn ($s) => $s !== '')));
    }

    /** @param  array<string, mixed>  $fields */
    private function saveSku(string $templateKey, string $sku, array $fields): void
    {
        $now = now();
        $exists = DB::table('export_sku_data')->where('template_key', $templateKey)->where('sku', $sku)->exists();
        if ($exists) {
            DB::table('export_sku_data')->where('template_key', $templateKey)->where('sku', $sku)->update($fields + ['updated_at' => $now]);
        } else {
            DB::table('export_sku_data')->insert($fields + ['template_key' => $templateKey, 'sku' => $sku, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** @return list<array{sku: string, parent: string, title: string}> */
    private function productRows(): array
    {
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }
        $titleCols = array_values(array_filter(['title150', 'title100', 'title80', 'title60'], static fn ($c) => Schema::hasColumn('product_master', $c)));
        $cols = array_values(array_filter(['sku', 'parent'], static fn ($c) => Schema::hasColumn('product_master', $c)));
        $out = [];
        foreach (DB::table('product_master')->whereNotNull('sku')->orderBy('sku')->get(array_merge($cols, $titleCols)) as $row) {
            $sku = trim((string) $row->sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $title = '';
            foreach ($titleCols as $c) {
                if (trim((string) ($row->$c ?? '')) !== '') {
                    $title = trim((string) $row->$c);
                    break;
                }
            }
            $parent = trim((string) ($row->parent ?? ''));
            $out[] = ['sku' => $sku, 'parent' => stripos($parent, 'PARENT') === 0 ? '' : $parent, 'title' => $title];
        }

        return $memo = $out;
    }

    /**
     * The Macy's Data page (/macys-item-data) and this export are one data set: its category and the values typed or
     * filled there are used here too (a value typed on the export page wins).
     *
     * @param  array<string, mixed>  $tpl
     * @param  list<string>  $skus
     * @return array<string, array{category: string, values: array<string, string>}>  by lower case SKU
     */
    private function pageOverlay(array $tpl, array $skus, bool $withValues = true): array
    {
        $channel = $this->linkedChannel($tpl);
        if ($channel === null || $skus === []) {
            return [];
        }
        $macys = app(\App\Services\MarketplaceExport\LinkedItemDataService::class)->forChannel($channel);
        if (! $macys->ready()) {
            return [];
        }
        $aspect = static fn (string $n): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $n) ?? $n);
        $codeByLabel = [];
        foreach ($tpl['fields'] as $f) {
            $codeByLabel[$aspect((string) $f['label'])] = (string) $f['code'];
        }
        $upper = static fn ($s): string => strtoupper(trim(str_replace("\u{00a0}", ' ', (string) $s)));
        $original = [];
        foreach ($skus as $s) {
            $original[$upper($s)] ??= trim((string) $s);
        }
        $wanted = array_keys($original);

        // The category every SKU has on the Item Data page: stored there, Macy's live category, or its parent's.
        // Worked out over every product SKU, so it is kept for a few minutes instead of being redone for each small batch
        // the data page asks for (storeOnItemPage forgets it when a category is chosen).
        $derived = [];
        $derivedRaw = \Illuminate\Support\Facades\Cache::remember(
            'mx_derived_'.$channel.'_'.$tpl['key'],
            300,
            fn () => $macys->categoriesForProducts($this->productRows())
        );
        foreach ($derivedRaw as $k => $path) {
            $derived[$k] = $this->canonicalCategory($tpl, (string) $path);
        }

        $stored = [];
        foreach (array_chunk($wanted, 500) as $chunk) {
            foreach (DB::table($macys->table())->whereIn('sku', $chunk)->get(['sku', 'category_path', 'specifics']) as $row) {
                $stored[$upper($row->sku)] = $row;
            }
        }

        $out = [];
        foreach ($wanted as $key) {
            $row = $stored[$key] ?? null;
            $category = $row ? $this->canonicalCategory($tpl, trim((string) $row->category_path)) : '';
            if ($category === '') {
                $category = $derived[$key] ?? '';
            }
            if ($row === null && $category === '') {
                continue;
            }
            $values = [];
            if ($withValues) {
                $specifics = $row ? (array) json_decode((string) $row->specifics, true) : [];
                // Same columns as the Item Data page: fixed Brand / MPN / Model / Manufacturer / Country and the values of eBay 1 / Amz Data.
                $specifics = $macys->enrich($specifics, $key, $original[$key], $category);
                foreach ($specifics as $name => $value) {
                    $code = $codeByLabel[$aspect((string) $name)] ?? null;
                    if ($code !== null && is_scalar($value) && trim((string) $value) !== '') {
                        $values[$code] = trim((string) $value);
                    }
                }
            }
            $out[$this->key($original[$key])] = ['category' => $category, 'values' => $values];
        }

        return $out;
    }

    /**
     * Writes the category chosen on the export page to the Item Data page of the marketplace too, so the two pages never
     * disagree. Only marketplaces that have such a page (Macy's).
     *
     * @param  array<string, mixed>  $tpl
     * @param  list<string>  $skus
     */
    private function storeOnItemPage(array $tpl, array $skus, string $category): void
    {
        $channel = $this->linkedChannel($tpl);
        if ($channel === null) {
            return;
        }
        app(\App\Services\MarketplaceExport\LinkedItemDataService::class)->forChannel($channel)->storeCategory($skus, $category);
        \Illuminate\Support\Facades\Cache::forget('mx_derived_'.$channel.'_'.$tpl['key']);
    }

    /**
     * Channel key of the marketplace whose Item Data page shares its data with this template (macys, bestbuyusa, doba,
     * topdawg, purchasingpower), or null.
     *
     * @param  array<string, mixed>  $tpl
     */
    private function linkedChannel(array $tpl): ?string
    {
        $channel = \App\Support\Marketplace\ChannelItemData::forTemplate((string) ($tpl['key'] ?? ''));

        return $channel !== null && \App\Support\Marketplace\ChannelItemData::isExportLinked($channel['key']) ? $channel['key'] : null;
    }

    /** @param  array<string, mixed>  $tpl */
    private function canonicalCategory(array $tpl, string $category): string
    {
        foreach ($tpl['categories'] as $c) {
            if (strcasecmp((string) $c, $category) === 0) {
                return (string) $c;
            }
        }

        return '';
    }

    /** The category of a template that has only one (a flat template such as Doba's), else ''. */
    private function onlyCategory(array $tpl): string
    {
        return count($tpl['categories']) === 1 ? (string) $tpl['categories'][0] : '';
    }

    private function key(string $sku): string
    {
        return mb_strtolower(trim($sku));
    }

    /** How long the master data of a SKU is kept; the scheduled export-masters:warm job refreshes it long before. */
    public const MASTER_TTL = 21600;

    /** Cache key of the master data of a SKU (shared with the export-masters:warm command). */
    public static function masterCacheKey(string $sku): string
    {
        return 'mx_master_'.md5(mb_strtolower(trim($sku)));
    }
}
