<?php

namespace App\Console\Commands;

use App\Services\DobaApiService;
use Illuminate\Console\Command;

/** Shows what Doba answers for the account's shipping fee templates (needed to create products). */
class DobaShipping extends Command
{
    protected $signature = 'doba:shipping';

    protected $description = 'Show the shipping fee templates Doba returns for this account';

    public function handle(DobaApiService $doba): int
    {
        $this->line((string) json_encode($doba->shippingTemplatesRaw(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $r = $doba->resolveShippingTemplateId();
        $r['id'] !== '' ? $this->info('Template that will be used: '.$r['id']) : $this->error($r['message']);

        return self::SUCCESS;
    }
}
