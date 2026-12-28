<?php

namespace App\Http\Controllers\MarketPlace\ListingMarketPlace;

use App\Http\Controllers\Controller;
use App\Support\Marketplace\CjDropshippingExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Export of the ticked SKUs on /listing-cjdropshipping as CJ's "Create Product" import file.
 */
class CjDropshippingExportController extends Controller
{
    /** Rows for the export window: masters + remembered details, with the problems of each row. */
    public function prepare(Request $request): JsonResponse
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:300',
            'skus.*' => 'required|string',
        ]);
        @set_time_limit(300);

        return response()->json([
            'success' => true,
            'defaults' => CjDropshippingExport::defaults(),
            'options' => CjDropshippingExport::options(),
            'rows' => $this->forClient(CjDropshippingExport::rows($data['skus'])),
        ]);
    }

    /** Re-checks the rows after an edit (and remembers the typed details) without making the file. */
    public function check(Request $request): JsonResponse
    {
        [$posted, $defaults] = $this->input($request);
        CjDropshippingExport::saveDefaults($defaults);
        CjDropshippingExport::remember($posted);

        return response()->json([
            'success' => true,
            'rows' => $this->forClient(CjDropshippingExport::rows(array_keys($posted), $posted, $defaults)),
        ]);
    }

    public function suggest(Request $request): JsonResponse
    {
        [$posted, $defaults] = $this->input($request);
        @set_time_limit(300);
        $rows = CjDropshippingExport::rows(array_keys($posted), $posted, $defaults);
        $result = CjDropshippingExport::suggest($rows);
        if ($result['items'] === []) {
            return response()->json(['success' => false, 'message' => $result['error']], 422);
        }

        return response()->json(['success' => true, 'items' => $result['items']]);
    }

    public function download(Request $request): JsonResponse|BinaryFileResponse
    {
        [$posted, $defaults] = $this->input($request);
        @set_time_limit(300);
        CjDropshippingExport::saveDefaults($defaults);
        CjDropshippingExport::remember($posted);

        $rows = CjDropshippingExport::rows(array_keys($posted), $posted, $defaults);
        $bad = array_values(array_filter($rows, static fn ($r) => $r['problems'] !== []));
        $skipInvalid = $request->boolean('skip_invalid');
        if ($bad !== [] && ! $skipInvalid) {
            return response()->json([
                'success' => false,
                'message' => count($bad).' of '.count($rows).' SKU(s) break CJ\'s template rules. Fix them or export the valid rows only.',
                'rows' => $this->forClient($rows),
            ], 422);
        }
        $good = array_values(array_filter($rows, static fn ($r) => $r['problems'] === []));
        if ($good === []) {
            return response()->json(['success' => false, 'message' => 'No SKU is ready to export.', 'rows' => $this->forClient($rows)], 422);
        }

        $suffix = trim((string) $request->input('spu_suffix', ''));
        $path = CjDropshippingExport::build($good, $suffix);

        return response()->download($path, 'cj-create-product-'.now()->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Exported-Rows' => (string) count($good),
            'X-Skipped-Rows' => (string) count($bad),
            'Access-Control-Expose-Headers' => 'X-Exported-Rows, X-Skipped-Rows',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, string>}
     */
    private function input(Request $request): array
    {
        $request->validate([
            'rows' => 'required|array|min:1|max:300',
            'rows.*.sku' => 'required|string',
            'defaults' => 'nullable|array',
        ]);
        $posted = [];
        foreach ((array) $request->input('rows') as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $fields = [];
            foreach (CjDropshippingExport::EDITABLE as $field) {
                if (array_key_exists($field, $row)) {
                    $fields[$field] = trim((string) $row[$field]);
                }
            }
            $posted[$sku] = $fields;
        }
        $defaults = array_merge(CjDropshippingExport::defaults(), array_map(static fn ($v) => trim((string) $v), (array) $request->input('defaults', [])));

        return [$posted, $defaults];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function forClient(array $rows): array
    {
        return array_map(static function (array $row) {
            $row['image_count'] = count($row['images']);
            $row['first_image'] = $row['images'][0] ?? '';
            $row['description_length'] = mb_strlen((string) $row['description_source']);
            unset($row['images'], $row['description_source'], $row['aplus_html']);

            return $row;
        }, $rows);
    }
}
