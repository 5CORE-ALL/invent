<?php

namespace App\Console\Commands;

use App\Services\SheinApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shows which image types Shein itself uses on the products already in Seller Hub (the stored full-detail answers of
 * shein_metrics, or a live full-detail call for one SKU), so the "SKU Image" type the publish sends can be checked.
 */
class SheinProbeImagesCommand extends Command
{
    protected $signature = 'shein:probe-images {sku? : Show the image lists of this SKU} {--live : Ask Shein for the SKU (full-detail) instead of the stored copy} {--all : Print every field of the SKU, not only the image ones} {--spec : Also ask Shein for the publish requirements of its category (read-only)}';

    protected $description = 'List the image types (MAIN, DETAIL, SQUARE, ...) found on the Shein listings, and every image-related field of one SKU';

    public function handle(): int
    {
        if (! Schema::hasTable('shein_metrics')) {
            $this->error('shein_metrics does not exist.');

            return self::FAILURE;
        }

        $sku = trim((string) $this->argument('sku'));
        if ($sku !== '') {
            return $this->showSku($sku);
        }

        $types = [];
        $seen = 0;
        DB::table('shein_metrics')->whereNotNull('raw_data')->select(['id', 'raw_data'])->orderBy('id')->chunkById(200, function ($rows) use (&$types, &$seen) {
            foreach ($rows as $row) {
                $raw = json_decode((string) $row->raw_data, true);
                if (! is_array($raw)) {
                    continue;
                }
                $seen++;
                foreach ((array) ($raw['imageList'] ?? []) as $img) {
                    if (is_array($img)) {
                        $t = (string) ($img['imageType'] ?? $img['image_type'] ?? '(none)');
                        $types[$t] = ($types[$t] ?? 0) + 1;
                    }
                }
            }
        });
        $this->line('Products read: '.$seen);
        foreach ($types as $type => $count) {
            $this->line(sprintf('  imageType %-20s %d images', $type, $count));
        }
        $this->line('Run "php artisan shein:probe-images <SKU>" to see every image field of one product.');

        return self::SUCCESS;
    }

    private function showSku(string $sku): int
    {
        $raw = null;
        $row = DB::table('shein_metrics')->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])->first();
        if ($this->option('live') && $row && trim((string) ($row->shein_sku_code ?? '')) !== '') {
            $details = app(SheinApiService::class)->getProductDetails(trim((string) $row->shein_sku_code));
            $raw = is_array($details['raw_data'] ?? null) ? $details['raw_data'] : (is_array($details) ? $details : null);
        }
        if ($raw === null && $row) {
            $raw = json_decode((string) ($row->raw_data ?? ''), true);
        }
        if (! is_array($raw)) {
            $this->error('No Shein data stored for '.$sku.'.');

            return self::FAILURE;
        }

        $this->line(($this->option('all') ? 'All fields of ' : 'Image fields of ').$sku.':');
        $this->walk($raw, '');

        if ($this->option('spec')) {
            $typeId = (int) ($raw['productTypeId'] ?? $raw['product_type_id'] ?? 0);
            $categoryId = (int) ($raw['categoryId'] ?? $raw['category_id'] ?? 0);
            $this->line('');
            $this->line('Shein publish requirements for product type '.$typeId.' / category '.$categoryId.':');
            $api = app(SheinApiService::class);
            $tries = [
                ['/open-api/goods/query-publish-fill-in-standard', ['product_type_id_list' => [$typeId]]],
                ['/open-api/goods/query-publish-fill-in-standard', ['product_type_id' => $typeId]],
                ['/open-api/goods/query-publish-fill-in-standard', ['category_id' => $categoryId]],
            ];
            foreach ($tries as [$endpoint, $body]) {
                try {
                    $json = $api->probePost($endpoint, $body);
                    $this->line($endpoint.' '.json_encode($body).' =>');
                    $this->line(mb_substr((string) json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 0, 6000));

                    break;
                } catch (\Throwable $e) {
                    $this->line($endpoint.' '.json_encode($body).' failed: '.mb_substr($e->getMessage(), 0, 300));
                }
            }
        }

        return self::SUCCESS;
    }

    /** @param  array<mixed>  $node */
    private function walk(array $node, string $path, int $depth = 0): void
    {
        if ($depth > 5) {
            return;
        }
        foreach ($node as $key => $value) {
            $here = $path === '' ? (string) $key : $path.'.'.$key;
            if (is_array($value)) {
                $this->walk($value, $here, $depth + 1);

                continue;
            }
            if ($this->option('all') || preg_match('/image|img|pic|photo/i', $here) || (is_string($value) && preg_match('#^https?://.*\.(jpe?g|png|webp)#i', $value))) {
                $this->line('  '.$here.' = '.mb_substr((string) (is_bool($value) ? ($value ? 'true' : 'false') : $value), 0, 140));
            }
        }
    }
}
