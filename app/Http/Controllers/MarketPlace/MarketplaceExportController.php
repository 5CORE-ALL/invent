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
        return view('market-places.marketplace_export', [
            'templates' => $this->service->templateList(),
            'sources' => MarketplaceExportService::SOURCES,
            'selected' => (string) $request->query('template', ''),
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

        $rows = [];
        foreach ($this->productRows() as $p) {
            $s = $saved[$this->key($p['sku'])] ?? null;
            $rows[] = [
                'sku' => $p['sku'],
                'parent' => $p['parent'],
                'title' => $p['title'],
                'category' => $s['category'] ?? '',
                'state' => $s['state'] ?? '',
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
            'file' => 'required|file|mimes:xlsx,xlsm|max:20480',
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
        $skus = $this->skus($request);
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

        return response()->json(['success' => true, 'count' => count($skus), 'category' => $category]);
    }

    /** Suggest a category for the given SKUs that have none (nothing is exported until it is confirmed). */
    public function suggest(Request $request): JsonResponse
    {
        $tpl = $this->template($request);
        if (! $tpl) {
            return response()->json(['success' => false, 'message' => 'Template not found.'], 404);
        }
        $skus = $this->skus($request);
        $products = [];
        foreach ($this->productRows() as $p) {
            $products[$this->key($p['sku'])] = $p;
        }
        $assigned = [];
        foreach (DB::table('export_sku_data')->where('template_key', $tpl['key'])->whereNotNull('category_code')->get(['sku', 'category_code']) as $row) {
            $assigned[$this->key((string) $row->sku)] = (string) $row->category_code;
        }
        $byParent = [];
        foreach ($products as $k => $p) {
            if ($p['parent'] !== '' && isset($assigned[$k])) {
                $byParent[$p['parent']][] = $assigned[$k];
            }
        }

        $done = 0;
        $none = 0;
        $items = [];
        foreach ($skus as $sku) {
            $k = $this->key($sku);
            if (isset($assigned[$k]) || ! isset($products[$k])) {
                continue;
            }
            $p = $products[$k];
            $cat = $this->service->suggestCategory($p['title'] !== '' ? $p['title'] : $sku, $tpl['categories'], $byParent[$p['parent']] ?? []);
            if ($cat === null) {
                $none++;

                continue;
            }
            $this->saveSku($tpl['key'], $p['sku'], ['category_code' => $cat, 'category_state' => 'suggested']);
            $assigned[$k] = $cat;
            $items[$p['sku']] = $cat;
            if ($p['parent'] !== '') {
                $byParent[$p['parent']][] = $cat;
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
        if ($category === '') {
            return response()->json(['success' => false, 'message' => 'Choose a category for this SKU first.'], 422);
        }
        $typed = json_decode((string) ($saved->values ?? ''), true) ?: [];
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

        return response()->json(['success' => true, 'count' => count($skus)]);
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
        $rows = [];
        $noCategory = [];
        $suggested = 0;
        foreach ($skus as $sku) {
            $row = $saved[$this->key($sku)] ?? null;
            $category = trim((string) ($row->category_code ?? ''));
            if ($category === '' || ! in_array($category, $tpl['categories'], true)) {
                $noCategory[] = $sku;

                continue;
            }
            if (($row->category_state ?? '') === 'suggested') {
                $suggested++;
            }
            $typed = json_decode((string) ($row->values ?? ''), true) ?: [];
            $rows[] = [
                'sku' => $sku,
                'category' => $category,
                'resolved' => $this->service->resolve($tpl, $category, $mapping, $typed, $this->service->masterValues($sku)),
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

    private function key(string $sku): string
    {
        return mb_strtolower(trim($sku));
    }
}
