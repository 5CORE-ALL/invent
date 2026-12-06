<?php

namespace App\Http\Controllers\ProductMaster;

use App\Http\Controllers\Controller;
use App\Models\ProductMaster;
use App\Support\Marketplace\LmpStdPrice;
use App\Support\Marketplace\MsrpCatalog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MSRP (maximum retail price) per marketplace: which ones get it through their API and a CSV for the rest.
 */
class MsrpMasterController extends Controller
{
    public function index()
    {
        $rows = $this->rows();
        $total = count($rows);
        $withMsrp = 0;
        $priceAbove = 0;
        foreach ($rows as $r) {
            if ($r['msrp'] !== null) {
                $withMsrp++;
                if ($r['price'] !== null && $r['price'] > $r['msrp']) {
                    $priceAbove++;
                }
            }
        }

        return view('msrp-master', [
            'channels' => MsrpCatalog::channels(),
            'stats' => [
                'total' => $total,
                'with_msrp' => $withMsrp,
                'missing' => $total - $withMsrp,
                'price_above' => $priceAbove,
            ],
        ]);
    }

    /**
     * GET /msrp-master/export?channel=<key>|csv_all&all=1
     * One marketplace: SKU, MSRP, our price. "csv_all": every marketplace without an MSRP API in one file.
     * Only SKUs that have an MSRP unless all=1.
     */
    public function export(Request $request): StreamedResponse
    {
        $channel = strtolower(trim((string) $request->query('channel', '')));
        $includeMissing = $request->boolean('all');
        $channels = MsrpCatalog::channels();

        if ($channel === 'csv_all') {
            $targets = array_values(array_filter($channels, static fn ($c) => $c['mode'] === 'csv'));
        } else {
            $targets = array_values(array_filter($channels, static fn ($c) => $c['key'] === $channel));
            if ($targets === []) {
                abort(404, 'Unknown marketplace.');
            }
        }

        $rows = $this->rows();
        $name = 'msrp_'.($channel === 'csv_all' ? 'csv_marketplaces' : $channel).'_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($rows, $targets, $includeMissing) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8
            fputcsv($out, ['Marketplace', 'SKU', 'Parent', 'MSRP', 'Our Price', 'Check']);
            foreach ($targets as $target) {
                foreach ($rows as $r) {
                    if ($r['msrp'] === null && ! $includeMissing) {
                        continue;
                    }
                    $check = 'OK';
                    if ($r['msrp'] === null) {
                        $check = 'No MSRP in Product Master';
                    } elseif ($r['price'] !== null && $r['price'] > $r['msrp']) {
                        $check = 'Our price is above MSRP - fix before uploading';
                    }
                    fputcsv($out, [
                        $target['label'],
                        $r['sku'],
                        $r['parent'],
                        $r['msrp'] !== null ? number_format($r['msrp'], 2, '.', '') : '',
                        $r['price'] !== null ? number_format($r['price'], 2, '.', '') : '',
                        $check,
                    ]);
                }
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return list<array{sku: string, parent: string, msrp: ?float, price: ?float}>
     */
    private function rows(): array
    {
        $products = ProductMaster::query()
            ->whereNull('deleted_at')
            ->whereRaw('UPPER(TRIM(sku)) NOT LIKE ?', ['PARENT%'])
            ->orderBy('sku')
            ->get(['id', 'sku', 'parent', 'Values']);
        LmpStdPrice::attach($products);

        $out = [];
        foreach ($products as $p) {
            $sku = trim((string) $p->sku);
            if ($sku === '') {
                continue;
            }
            $price = $p->std_price ?? null;
            $out[] = [
                'sku' => $sku,
                'parent' => trim((string) ($p->parent ?? '')),
                'msrp' => MsrpCatalog::fromValues($p->Values),
                'price' => is_numeric($price) && (float) $price > 0 ? (float) $price : null,
            ];
        }

        return $out;
    }
}
