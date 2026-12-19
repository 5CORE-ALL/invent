<?php

namespace App\Console\Commands;

use App\Models\AlibabaMetric;
use App\Services\AlibabaApiService;
use App\Support\Marketplace\AlibabaProductSchema;
use Illuminate\Console\Command;

/**
 * Alibaba has no keyword category search in the app, so the category id for a new listing is taken from products
 * that are already live on Alibaba. This reads those products and prints each category id with the products in it.
 */
class AlibabaCategoryIds extends Command
{
    protected $signature = 'alibaba:category-ids
        {--match= : Only products whose title / SKU contains this text (e.g. "woofer", "XLR")}
        {--limit=80 : Max listed products to read from Alibaba}';

    protected $description = 'List the Alibaba category ids used by your already-listed products (to pick one for a new listing).';

    public function handle(AlibabaApiService $api): int
    {
        if (! $api->isConfigured()) {
            $this->error('Alibaba API credentials are not configured.');

            return self::FAILURE;
        }

        $match = trim((string) $this->option('match'));
        $query = AlibabaMetric::query()->whereNotNull('product_id')->where('product_id', '!=', '');
        if ($match !== '') {
            $like = '%'.$match.'%';
            $query->where(function ($q) use ($like) {
                $q->where('product_name', 'like', $like)->orWhere('sku', 'like', $like);
            });
        }
        $rows = $query->limit((int) $this->option('limit'))->get(['sku', 'product_id', 'product_name']);
        if ($rows->isEmpty()) {
            $this->warn('No listed Alibaba products found'.($match !== '' ? " matching \"{$match}\"" : '').'.');

            return self::SUCCESS;
        }

        $this->info('Reading '.$rows->count().' listed Alibaba product(s)...');
        $byCategory = [];
        $productMap = [];
        foreach ($rows as $row) {
            try {
                $info = $api->getProductInfo((string) $row->product_id);
                $data = is_array($info['data'] ?? null) ? $info['data'] : [];
                $id = AlibabaProductSchema::categoryIdFromProduct($data);
                if ($id === '') {
                    continue;
                }
                $name = trim((string) ($data['categoryName'] ?? $data['category_name'] ?? ''));
                $byCategory[$id]['name'] = $byCategory[$id]['name'] ?? $name;
                $productMap[$id] ??= (string) $row->product_id;
                $byCategory[$id]['items'][] = trim((string) $row->sku).' — '.mb_substr((string) $row->product_name, 0, 60);
            } catch (\Throwable $e) {
                // skip products Alibaba cannot return
            }
            usleep(200000);
        }

        if ($productMap !== []) {
            // Used by the Alibaba publish: a new SKU in one of these categories clones this live product's schema.
            $old = \Illuminate\Support\Facades\Cache::get('alibaba.catid_to_product.v1', []);
            \Illuminate\Support\Facades\Cache::put('alibaba.catid_to_product.v1', array_merge(is_array($old) ? $old : [], $productMap), now()->addDays(14));
        }

        if ($byCategory === []) {
            $this->warn('No category ids could be read.');

            return self::SUCCESS;
        }

        uasort($byCategory, static fn ($a, $b) => count($b['items']) <=> count($a['items']));
        foreach ($byCategory as $id => $cat) {
            $this->line('');
            $this->info('Category ID '.$id.($cat['name'] !== '' ? '  ('.$cat['name'].')' : '').' — '.count($cat['items']).' product(s)');
            foreach (array_slice($cat['items'], 0, 4) as $item) {
                $this->line('    '.$item);
            }
        }

        return self::SUCCESS;
    }
}
