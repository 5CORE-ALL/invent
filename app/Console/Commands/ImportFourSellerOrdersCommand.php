<?php

namespace App\Console\Commands;

use App\Services\FourSellerOrderImportService;
use Illuminate\Console\Command;

class ImportFourSellerOrdersCommand extends Command
{
    protected $signature = 'fourseller:import-orders
        {file? : Path to the 4Seller order export (.txt/.tsv/.csv/.xlsx)}
        {--template= : Write an empty upload template (header + sample row) to this path instead of importing}';

    protected $description = 'Import a 4Seller order export into the fourseller_orders table (or write the upload template)';

    public function handle(FourSellerOrderImportService $service): int
    {
        if ($template = $this->option('template')) {
            file_put_contents($template, $service->templateContents());
            $this->info("Template written to {$template}");

            return self::SUCCESS;
        }

        $file = (string) $this->argument('file');
        if ($file === '' || ! is_file($file)) {
            $this->error('Give the path of an existing file, or use --template=<path>.');

            return self::FAILURE;
        }

        try {
            $r = $service->import($file);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Batch {$r['batch']}: {$r['total']} rows, {$r['created']} created, {$r['updated']} updated, {$r['skipped']} skipped.");
        foreach (array_slice($r['errors'], 0, 20) as $err) {
            $this->warn($err);
        }

        return self::SUCCESS;
    }
}
