<?php

namespace App\Console\Commands;

use App\Services\SheinApiService;
use Illuminate\Console\Command;

/**
 * Shows what Shein returns for the fields of a category (names, required, dropdown values), straight from the API.
 * Use it to check why a field has no name / no dropdown in the "Fill the missing attributes" window.
 *
 *   php artisan shein:attribute-template --search="car speaker"
 *   php artisan shein:attribute-template 12345 --raw
 */
class SheinAttributeTemplateCommand extends Command
{
    protected $signature = 'shein:attribute-template {product_type_id? : Shein product type id} {--search= : find the category first by this text} {--raw : print the first fields exactly as Shein sent them}';

    protected $description = 'Show the attribute template (field names and dropdown values) Shein returns for a category';

    public function handle(SheinApiService $api): int
    {
        $productTypeId = (int) $this->argument('product_type_id');
        $search = trim((string) $this->option('search'));

        if ($search !== '') {
            $found = $api->searchListingCategories($search, $search);
            $hits = array_values((array) ($found['categories'] ?? []));
            if ($hits === []) {
                $this->error($found['message'] ?? 'No category found for "'.$search.'".');

                return self::FAILURE;
            }
            foreach (array_slice($hits, 0, 10) as $i => $hit) {
                $this->line(($i + 1).'. '.json_encode($hit, JSON_UNESCAPED_UNICODE));
            }
            if ($productTypeId <= 0) {
                $productTypeId = (int) ($hits[0]['product_type_id'] ?? 0);
                $this->info('Using product_type_id '.$productTypeId.' (first hit).');
            }
        }
        if ($productTypeId <= 0) {
            $this->error('Give a product_type_id or --search="...".');

            return self::FAILURE;
        }

        $post = new \ReflectionMethod($api, 'sheinApiPost');
        $post->setAccessible(true);
        $json = $post->invoke($api, '/open-api/goods/query-attribute-template', ['product_type_id_list' => [$productTypeId]]);
        $rows = $json['info']['data'] ?? $json['info'] ?? [];
        $this->line('response keys: '.implode(', ', array_keys($json['info'] ?? [])));

        foreach ((array) $rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $this->line('row keys: '.implode(', ', array_keys($row)));
            $infos = $row['attribute_infos'] ?? $row['attributeInfos'] ?? [];
            $this->info(count($infos).' fields');
            $table = [];
            foreach ($infos as $a) {
                $values = $a['attribute_value_info_list'] ?? $a['attributeValueInfoList'] ?? [];
                $table[] = [
                    $a['attribute_id'] ?? $a['attributeId'] ?? '',
                    ($a['attribute_name_en'] ?? '') !== '' ? $a['attribute_name_en'] : (($a['attribute_name'] ?? '') !== '' ? $a['attribute_name'] : '(no name)'),
                    $a['attribute_status'] ?? '',
                    $a['attribute_mode'] ?? '',
                    $a['attribute_label'] ?? '',
                    is_array($values) ? count($values) : '-',
                ];
            }
            $this->table(['id', 'name', 'status(3=required)', 'mode(2=sale)', 'label', 'values'], $table);
            if ($this->option('raw')) {
                foreach (array_slice($infos, 0, 3) as $a) {
                    foreach ($a as $k => $v) {
                        if (is_array($v) && count($v) > 3) {
                            $a[$k] = array_merge(array_slice($v, 0, 2), ['... '.count($v).' items']);
                        }
                    }
                    $this->line(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                }
            }
        }

        return self::SUCCESS;
    }
}
