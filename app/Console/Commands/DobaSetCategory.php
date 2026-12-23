<?php

namespace App\Console\Commands;

use App\Services\DobaApiService;
use Illuminate\Console\Command;

/**
 * Chooses the Doba category a SKU is created in (and every SKU of the same Product Master category).
 * Find the id first with: php artisan doba:categories <words>
 */
class DobaSetCategory extends Command
{
    protected $signature = 'doba:set-category {sku : the SKU, e.g. "CONGO 2XP"} {category_id : id from doba:categories}';

    protected $description = 'Choose the Doba category used when a SKU (and its Product Master category) is created on Doba';

    public function handle(DobaApiService $doba): int
    {
        $result = $doba->setCategoryForSku((string) $this->argument('sku'), (string) $this->argument('category_id'));
        $result['success'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
