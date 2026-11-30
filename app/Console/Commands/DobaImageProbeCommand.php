<?php

namespace App\Console\Commands;

use App\Services\DobaApiService;
use Illuminate\Console\Command;

/**
 * Why do Doba image pushes change nothing? Shows which image fields Doba's goods/detail returns for a SKU and,
 * with --upload=URL, which "upload image to Doba" endpoint answers (Doba only accepts images hosted on its platform).
 *
 *   php artisan doba:image-probe "CAPO AL BLU"
 *   php artisan doba:image-probe "CAPO AL BLU" --upload=https://example.com/img.jpg
 */
class DobaImageProbeCommand extends Command
{
    protected $signature = 'doba:image-probe {sku : Seller SKU} {--upload= : Image URL to try the Doba upload endpoints with}';

    protected $description = 'Show the image fields Doba returns for a SKU; optionally probe the Doba image upload endpoints';

    public function handle(DobaApiService $doba): int
    {
        $probe = $doba->imageProbe((string) $this->argument('sku'));
        $this->line(json_encode($probe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $url = trim((string) $this->option('upload'));
        if ($url !== '') {
            $this->newLine();
            $this->info('Trying Doba image upload endpoints with '.$url);
            foreach ($doba->probeImageUpload($url) as $row) {
                $this->line(json_encode($row, JSON_UNESCAPED_SLASHES));
            }
        }

        return self::SUCCESS;
    }
}
