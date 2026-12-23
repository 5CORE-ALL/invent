<?php

namespace App\Console\Commands;

use App\Services\DobaApiService;
use Illuminate\Console\Command;

/**
 * Saves Doba's full category list (used to pick a category when a new product is created on Doba) and searches it.
 * The first run takes a few minutes: Doba allows 3 calls a second.
 */
class DobaCategories extends Command
{
    protected $signature = 'doba:categories {terms?* : words to search for, e.g. conga drum} {--refresh : download the category list again} {--mine : list the categories your existing Doba products are in}';

    protected $description = 'Download Doba\'s category list (once) and search it for a category id';

    public function handle(DobaApiService $doba): int
    {
        try {
            $tree = $doba->categoryTree((bool) $this->option('refresh'), function (int $calls, int $cats, int $queued): void {
                $this->line("Doba categories: {$calls} calls, {$cats} categories, {$queued} to go...");
            });
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $leaves = count(array_filter($tree, static fn ($c) => $c['leaf'] ?? false));
        $this->info('Doba category list saved: '.count($tree).' categories, '.$leaves.' you can publish into.');

        if ($this->option('mine')) {
            // Doba only lets a supplier list in categories inside its approved "business scope": the ones its products already use are safe.
            $rows = \Illuminate\Support\Facades\DB::table('doba_metrics')->whereNotNull('cat_id')->where('cat_id', '!=', '')
                ->select('cat_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) as n'))->groupBy('cat_id')->orderByDesc('n')->get();
            $this->info('Categories your existing Doba products are in ('.count($rows).'):');
            foreach ($rows as $row) {
                $this->line($row->cat_id.'  |  '.($tree[$row->cat_id]['name'] ?? '?').'  |  '.$row->n.' products');
            }
        }

        $terms = trim(implode(' ', (array) $this->argument('terms')));
        if ($terms !== '') {
            $rows = $doba->searchCategories($terms, 25);
            if ($rows === []) {
                $this->warn('No category matches "'.$terms.'".');
            }
            foreach ($rows as $row) {
                $this->line($row['id'].'  |  '.$row['name'].'  (score '.$row['score'].')');
            }
        }

        return self::SUCCESS;
    }
}
