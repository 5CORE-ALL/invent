<?php

namespace App\Console\Commands;

use App\Services\ShopifyPlsTokenService;
use Illuminate\Console\Command;

/**
 * Why the PLS API dot on /map-issues is red: shows which credentials are set (never the secrets), duplicate keys in .env,
 * and what Shopify answers to the token request and to the shop call. Read only.
 */
class PlsApiCheck extends Command
{
    protected $signature = 'pls:api-check {--fresh : Forget the cached token and the cached ping first}';

    protected $description = 'PLS (ProLightSounds Shopify) API: show why /map-issues says it is not connected';

    public function handle(ShopifyPlsTokenService $svc): int
    {
        if ($this->option('fresh')) {
            $svc->clearCache();
            \Illuminate\Support\Facades\Cache::forget('mm.shopify.pls.api.ping.v1');
        }

        $cfg = (array) config('services.prolightsounds');
        $set = static fn ($v): string => trim((string) $v) === '' ? 'MISSING' : 'set ('.strlen(trim((string) $v)).' chars, ends ...'.substr(trim((string) $v), -4).')';
        $this->info('Credentials the app reads');
        foreach (['domain' => 'PROLIGHTSOUNDS_SHOPIFY_DOMAIN', 'client_id' => 'PROLIGHTSOUNDS_SHOPIFY_CLIENT_ID', 'client_secret' => 'PROLIGHTSOUNDS_SHOPIFY_CLIENT_SECRET', 'password' => 'PROLIGHTSOUNDS_SHOPIFY_PASSWORD', 'access_token' => 'PROLIGHTSOUNDS_SHOPIFY_ACCESS_TOKEN'] as $key => $env) {
            $this->line(sprintf('  %-38s %s', $env, $set($cfg[$key] ?? '')));
        }

        // The same key twice in .env: only one of the values is used.
        $envFile = base_path('.env');
        if (is_file($envFile)) {
            $seen = [];
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $n => $line) {
                if (preg_match('/^\s*(PROLIGHTSOUNDS_[A-Z_]+)\s*=/', $line, $m)) {
                    $seen[$m[1]][] = $n + 1;
                }
            }
            foreach ($seen as $name => $lines) {
                if (count($lines) > 1) {
                    $this->warn('  '.$name.' is written '.count($lines).' times in .env (lines '.implode(', ', $lines).'). Keep one.');
                }
            }
        }

        $this->newLine();
        $this->info('Shop call');
        $ping = $svc->pingShop();
        $this->line('  '.($ping['connected'] ? 'CONNECTED' : 'NOT CONNECTED').' - '.$ping['message']);
        if ($svc->lastTokenError !== '') {
            $this->warn('  Token request failed: '.$svc->lastTokenError);
            $this->line('  The app then falls back to the fixed token (PASSWORD / ACCESS_TOKEN), which is what failed above.');
        }
        if (! $ping['connected']) {
            $this->newLine();
            $this->line('What the message usually means:');
            $this->line('  HTTP 401 "Invalid API key or access token" : the fixed shpat_ token was revoked / the app was reinstalled, and client credentials did not give a new one.');
            $this->line('  token request HTTP 400/401                 : client id / secret wrong, or the app is not installed on this shop.');
            $this->line('  HTTP 402/403/423                           : the shop is frozen, unpaid or the app lost its scope.');
            $this->line('  HTTP 404                                   : wrong PROLIGHTSOUNDS_SHOPIFY_DOMAIN.');
        }

        return $ping['connected'] ? self::SUCCESS : self::FAILURE;
    }
}
