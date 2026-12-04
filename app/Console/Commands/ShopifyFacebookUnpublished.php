<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Read-only: ACTIVE Shopify products that are NOT published to the "Facebook & Instagram"
 * sales channel (so they never reach the Meta catalog / Shop). Prints CSV to stdout.
 */
class ShopifyFacebookUnpublished extends Command
{
    protected $signature = 'shopify:fb-unpublished {--channel= : Publication id of the Facebook & Instagram channel (auto-detected)}';

    protected $description = 'List active Shopify products not published to the Facebook & Instagram channel (CSV)';

    public function handle(): int
    {
        $store = preg_replace('#^https?://#', '', rtrim(trim((string) config('services.shopify.store_url')), '/'));
        $tok   = (string) config('services.shopify.access_token');
        $ver   = config('services.shopify.api_version', '2025-01');
        if ($store === '' || $tok === '') {
            $this->error('Shopify store_url / access_token not configured.');

            return 1;
        }

        $gql = function (string $query, array $vars = []) use ($store, $tok, $ver) {
            return Http::timeout(90)->withHeaders(['X-Shopify-Access-Token' => $tok])
                ->post("https://{$store}/admin/api/{$ver}/graphql.json", $vars ? ['query' => $query, 'variables' => $vars] : ['query' => $query])->json();
        };

        $pubId = trim((string) $this->option('channel'));
        if ($pubId === '') {
            foreach ((array) ($gql('{ publications(first: 50) { nodes { id name } } }')['data']['publications']['nodes'] ?? []) as $n) {
                if (stripos((string) $n['name'], 'facebook') !== false) {
                    $pubId = preg_replace('#\D#', '', (string) $n['id']);
                    break;
                }
            }
        }
        if ($pubId === '') {
            $this->error('Facebook & Instagram sales channel not found in Shopify.');

            return 1;
        }

        $out = fopen('php://output', 'w');
        fputcsv($out, ['title', 'sku', 'vendor', 'product_type', 'inventory', 'on_online_store', 'handle', 'admin_url']);

        $after = null;
        $n = 0;
        do {
            $r = $gql('query($q: String!, $after: String) { products(first: 100, after: $after, query: $q) {
                pageInfo { hasNextPage endCursor }
                nodes { id title handle vendor productType totalInventory publishedOnCurrentPublication
                        variants(first: 1) { nodes { sku } } } } }',
                ['q' => 'status:active AND -publication_ids:' . $pubId, 'after' => $after]);
            if (! empty($r['errors'])) {
                $this->error(json_encode($r['errors'][0]['message'] ?? $r['errors']));

                return 1;
            }
            foreach ((array) ($r['data']['products']['nodes'] ?? []) as $p) {
                $n++;
                fputcsv($out, [
                    $p['title'], $p['variants']['nodes'][0]['sku'] ?? '', $p['vendor'], $p['productType'],
                    $p['totalInventory'], ! empty($p['publishedOnCurrentPublication']) ? 'yes' : 'no', $p['handle'],
                    "https://{$store}/admin/products/" . preg_replace('#\D#', '', (string) $p['id']),
                ]);
            }
            $page  = $r['data']['products']['pageInfo'] ?? [];
            $after = ! empty($page['hasNextPage']) ? $page['endCursor'] : null;
        } while ($after);

        fclose($out);
        fwrite(STDERR, "{$n} product(s) not published to channel {$pubId}\n");

        return 0;
    }
}
