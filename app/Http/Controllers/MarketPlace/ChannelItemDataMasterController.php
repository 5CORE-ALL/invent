<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Support\Marketplace\ChannelItemData;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Channel Item Data Masters: one row per marketplace that has an Item Data page, with the "Missing specifics" figure
 * each page last saved (its <prefix>_missing_history table), the change since the day before and a 30 day trend.
 * A page saves its figure when it is opened, so a marketplace whose page was never opened has no figure yet.
 */
class ChannelItemDataMasterController extends Controller
{
    public function index()
    {
        return view('market-places.channel_item_data_master');
    }

    public function data(): JsonResponse
    {
        $rows = [];
        foreach ($this->channels() as $c) {
            $rows[] = $this->rowFor($c);
        }

        return response()->json([
            'ok' => true,
            'rows' => $rows,
            'total_missing' => (int) array_sum(array_map(static fn ($r) => (int) ($r['missing'] ?? 0), $rows)),
            'with_data' => count(array_filter($rows, static fn ($r) => $r['missing'] !== null)),
        ]);
    }

    /** @return list<array{label: string, prefix: string, route: string, group: string}> */
    private function channels(): array
    {
        $out = [
            ['label' => 'Amazon', 'prefix' => 'amz1', 'route' => 'amz.item.data', 'group' => 'Amazon'],
            ['label' => 'eBay 1', 'prefix' => 'ebay1', 'route' => 'ebay1.data', 'group' => 'eBay'],
            ['label' => 'eBay 2', 'prefix' => 'ebay2', 'route' => 'ebay2.item.data', 'group' => 'eBay'],
            ['label' => 'eBay 3', 'prefix' => 'ebay3', 'route' => 'ebay3.item.data', 'group' => 'eBay'],
            ['label' => 'Temu 1', 'prefix' => 'temu1', 'route' => 'temu1.item.data', 'group' => 'Temu'],
            ['label' => 'Temu 2', 'prefix' => 'temu2', 'route' => 'temu2.item.data', 'group' => 'Temu'],
            ['label' => 'Temu 3', 'prefix' => 'temu3', 'route' => 'temu3.item.data', 'group' => 'Temu'],
            ['label' => 'TikTok 1', 'prefix' => 'tiktok1', 'route' => 'tiktok1.item.data', 'group' => 'TikTok'],
            ['label' => 'TikTok 2', 'prefix' => 'tiktok2', 'route' => 'tiktok2.item.data', 'group' => 'TikTok'],
        ];
        foreach (ChannelItemData::all() as $c) {
            $out[] = ['label' => $c['label'], 'prefix' => 'cid_'.$c['key'], 'route' => $c['route'], 'group' => $c['api'] ? 'API connected' : 'Manual'];
        }

        return $out;
    }

    /** @param  array{label: string, prefix: string, route: string, group: string}  $c */
    private function rowFor(array $c): array
    {
        $url = '';
        try {
            $url = route($c['route']);
        } catch (\Throwable $e) {
            $url = '';
        }
        $row = [
            'channel' => $c['label'],
            'group' => $c['group'],
            'url' => $url,
            'missing' => null,
            'cells' => null,
            'pct' => null,
            'categories_count' => null,
            'categories' => [],
            'prev_missing' => null,
            'change' => null,
            'date' => null,
            'trend' => [],
        ];

        $table = $c['prefix'].'_missing_history';
        try {
            if (! Schema::hasTable($table)) {
                return $row;
            }
            $days = DB::table($table)->orderByDesc('snapshot_date')->limit(30)
                ->get(['snapshot_date', 'total_missing', 'total_cells', 'categories_count', 'categories']);
        } catch (\Throwable $e) {
            return $row;
        }
        if ($days->isEmpty()) {
            return $row;
        }

        $latest = $days->first();
        $prev = $days->get(1);
        $row['missing'] = (int) $latest->total_missing;
        $row['cells'] = (int) $latest->total_cells;
        $row['pct'] = $row['cells'] > 0 ? round($row['missing'] * 100 / $row['cells'], 1) : 0.0;
        $row['categories_count'] = (int) $latest->categories_count;
        $row['date'] = (string) $latest->snapshot_date;
        $row['prev_missing'] = $prev ? (int) $prev->total_missing : null;
        $row['change'] = $prev ? $row['missing'] - (int) $prev->total_missing : null;
        $cats = json_decode((string) $latest->categories, true);
        $row['categories'] = is_array($cats) ? array_slice($cats, 0, 200) : [];
        $row['trend'] = $days->reverse()->map(static fn ($d) => (int) $d->total_missing)->values()->all();

        return $row;
    }
}