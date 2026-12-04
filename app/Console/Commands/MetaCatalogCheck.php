<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Read-only health check: is Meta Commerce Manager connected to Shopify, and are the
 * Shopify products arriving in the Meta catalog / Facebook & Instagram shop?
 * Changes nothing — only GET / GraphQL queries.
 */
class MetaCatalogCheck extends Command
{
    protected $signature = 'meta:catalog-check {--ad-account= : Meta ad account id (default: services.meta.sheet_ad_account_id)}';

    protected $description = 'Check Meta catalog / Facebook & Instagram shop vs Shopify products (read-only)';

    private string $base;
    private string $token;

    public function handle(): int
    {
        $this->base  = rtrim((string) config('services.meta.base_url', 'https://graph.facebook.com/' . config('services.meta.api_version', 'v21.0')), '/');
        $this->token = (string) config('services.meta.access_token');
        if ($this->token === '') {
            $this->error('META_ACCESS_TOKEN is not configured.');

            return 1;
        }
        $acct = trim((string) ($this->option('ad-account') ?: config('services.meta.sheet_ad_account_id')));
        if ($acct !== '' && ! str_starts_with($acct, 'act_')) {
            $acct = 'act_' . $acct;
        }

        $this->line('');
        $this->info('═══ 1. META token permissions ═══');
        $perm = $this->get('me/permissions', ['limit' => 100]);
        $granted = [];
        foreach ((array) ($perm['data'] ?? []) as $p) {
            if (($p['status'] ?? '') === 'granted') {
                $granted[] = $p['permission'];
            }
        }
        $this->line('granted: ' . ($granted ? implode(', ', $granted) : '(none readable)'));
        foreach (['catalog_management', 'business_management', 'ads_read', 'commerce_account_read_settings', 'commerce_account_manage_orders'] as $need) {
            $this->line(sprintf('  %-34s %s', $need, in_array($need, $granted, true) ? 'yes' : 'NO'));
        }

        $this->line('');
        $this->info('═══ 2. Business + catalogs ═══');
        $businessIds = [];
        if ($acct !== '') {
            $b = $this->get($acct, ['fields' => 'name,business{id,name}']);
            if (! empty($b['business']['id'])) {
                $businessIds[$b['business']['id']] = $b['business']['name'] ?? '';
            }
        }
        $mine = $this->get('me/businesses', ['fields' => 'id,name', 'limit' => 50]);
        foreach ((array) ($mine['data'] ?? []) as $biz) {
            $businessIds[$biz['id']] = $biz['name'] ?? '';
        }
        foreach ($businessIds as $id => $name) {
            $this->line("business {$id}  {$name}");
        }
        if (! $businessIds) {
            $this->warn('No business found for this token (needs business_management).');
        }

        $catalogs = [];
        $fields = 'id,name,vertical,product_count,feed_count';
        foreach (array_keys($businessIds) as $bid) {
            foreach (['owned_product_catalogs', 'client_product_catalogs'] as $edge) {
                foreach ((array) ($this->get("{$bid}/{$edge}", ['fields' => $fields, 'limit' => 50])['data'] ?? []) as $c) {
                    $catalogs[$c['id']] = $c;
                }
            }
        }
        if ($acct !== '') {
            foreach ((array) ($this->get("{$acct}/product_catalogs", ['fields' => $fields, 'limit' => 50])['data'] ?? []) as $c) {
                $catalogs[$c['id']] = $c;
            }
        }
        if (! $catalogs) {
            $this->warn('No product catalog found — Shopify is NOT feeding a catalog (or the token cannot see it).');
        }

        foreach ($catalogs as $cid => $c) {
            $this->line('');
            $this->info("── Catalog {$cid}  \"" . ($c['name'] ?? '') . '"  vertical=' . ($c['vertical'] ?? '?') . '  products=' . ($c['product_count'] ?? '?') . '  feeds=' . ($c['feed_count'] ?? '?'));

            $feeds = $this->get("{$cid}/product_feeds", [
                'fields' => 'id,name,ingestion_source_type,schedule,latest_upload{start_time,end_time,num_detected_items,num_persisted_items,num_invalid_items,error_count,warning_count}',
                'limit'  => 25,
            ]);
            foreach ((array) ($feeds['data'] ?? []) as $f) {
                $u = (array) ($f['latest_upload'] ?? []);
                $this->line(sprintf(
                    '  feed %s "%s" source=%s  last upload %s: detected %s, loaded %s, invalid %s, errors %s',
                    $f['id'], $f['name'] ?? '', $f['ingestion_source_type'] ?? '?',
                    $u['end_time'] ?? 'never', $u['num_detected_items'] ?? '-', $u['num_persisted_items'] ?? '-',
                    $u['num_invalid_items'] ?? '-', $u['error_count'] ?? '-'
                ));
            }
            if (empty($feeds['data']) && empty($feeds['__error'])) {
                $this->line('  (no feeds — products may be synced directly by the Shopify app)');
            }

            $total = $this->get("{$cid}/products", ['limit' => 1, 'summary' => 'total_count']);
            $this->line('  products in catalog: ' . ($total['summary']['total_count'] ?? '?'));
            $inStock = $this->get("{$cid}/products", [
                'limit' => 1, 'summary' => 'total_count',
                'filter' => json_encode(['availability' => ['eq' => 'in stock']]),
            ]);
            $this->line('  of which in stock:   ' . ($inStock['summary']['total_count'] ?? '?'));

            $sets = $this->get("{$cid}/product_sets", ['fields' => 'id,name,product_count', 'limit' => 30]);
            foreach ((array) ($sets['data'] ?? []) as $s) {
                $this->line(sprintf('  set %s "%s": %s products', $s['id'], $s['name'] ?? '', $s['product_count'] ?? '?'));
            }

            $diag = $this->get("{$cid}/diagnostics", ['limit' => 20]);
            foreach ((array) ($diag['data'] ?? []) as $d) {
                $this->warn('  issue: ' . ($d['title'] ?? $d['type'] ?? json_encode($d)) . ' — affects ' . ($d['num_items'] ?? '?') . ' items');
            }
        }

        $this->line('');
        $this->info('═══ 3. Commerce accounts / Shops ═══');
        $found = false;
        foreach (array_keys($businessIds) as $bid) {
            $cms = $this->get("{$bid}/commerce_merchant_settings", ['fields' => 'id,display_name,setup_status', 'limit' => 20]);
            foreach ((array) ($cms['data'] ?? []) as $m) {
                $found = true;
                $this->line('  commerce account ' . $m['id'] . '  "' . ($m['display_name'] ?? '') . '"  setup=' . ($m['setup_status'] ?? '?'));
                foreach (['facebook_channel', 'instagram_channel'] as $ch) {
                    $r = $this->get($m['id'], ['fields' => $ch . '{id,name,username,status}']);
                    if (! empty($r[$ch])) {
                        $this->line("    {$ch}: " . json_encode($r[$ch]));
                    }
                }
                $shops = $this->get($m['id'] . '/shops', ['fields' => 'id,name,shop_status,fb_sales_channel{status},ig_sales_channel{status}']);
                foreach ((array) ($shops['data'] ?? []) as $s) {
                    $this->line('    shop: ' . json_encode($s));
                }
            }
        }
        if (! $found) {
            $this->warn('  no commerce account (Facebook/Instagram Shop) visible to this token.');
        }

        $this->line('');
        $this->info('═══ 4. SHOPIFY side ═══');
        $this->shopifyCheck(array_sum(array_map(fn ($c) => (int) ($c['product_count'] ?? 0), $catalogs)));

        return 0;
    }

    private function shopifyCheck(int $metaProducts): void
    {
        $store = trim((string) config('services.shopify.store_url'));
        $tok   = (string) config('services.shopify.access_token');
        $ver   = config('services.shopify.api_version', '2025-01');
        if ($store === '' || $tok === '') {
            $this->warn('Shopify store_url / access_token not configured.');

            return;
        }
        $store = preg_replace('#^https?://#', '', rtrim($store, '/'));

        $gql = function (string $query) use ($store, $tok, $ver) {
            $r = Http::timeout(60)->withHeaders(['X-Shopify-Access-Token' => $tok])
                ->post("https://{$store}/admin/api/{$ver}/graphql.json", ['query' => $query]);

            return $r->json() ?: ['errors' => [['message' => 'HTTP ' . $r->status()]]];
        };

        $counts = $gql('{ shop { name myshopifyDomain } all: productsCount { count } active: productsCount(query: "status:active") { count } }');
        $all    = $counts['data']['all']['count'] ?? null;
        $active = $counts['data']['active']['count'] ?? null;
        $this->line('shop: ' . ($counts['data']['shop']['name'] ?? '?') . ' (' . ($counts['data']['shop']['myshopifyDomain'] ?? $store) . ')');
        $this->line("Shopify products: total {$all}, active {$active}");
        if (! empty($counts['errors'])) {
            $this->warn('  ' . json_encode($counts['errors'][0]['message'] ?? $counts['errors']));
        }

        $pubs = $gql('{ publications(first: 50) { nodes { id name catalog { title } } } }');
        $nodes = (array) ($pubs['data']['publications']['nodes'] ?? []);
        if ($nodes) {
            $this->line('sales channels / publications:');
            foreach ($nodes as $n) {
                $this->line('  - ' . ($n['name'] ?? $n['catalog']['title'] ?? $n['id']) . '  (' . $n['id'] . ')');
            }
        } else {
            $this->warn('  could not list sales channels (token needs read_publications): ' . json_encode($pubs['errors'][0]['message'] ?? ''));
        }

        $fb = array_values(array_filter($nodes, fn ($n) => preg_match('/facebook|instagram|meta/i', (string) ($n['name'] ?? ''))));
        if ($fb) {
            foreach ($fb as $n) {
                $this->line('  Facebook/Instagram channel is installed in Shopify: ' . $n['name']);
            }
        } elseif ($nodes) {
            $this->warn('  No Facebook & Instagram sales channel found in Shopify -> app is NOT connected / not published.');
        }

        $this->line('');
        $this->info('Summary: Shopify active products = ' . ($active ?? '?') . ' | products in Meta catalog(s) = ' . $metaProducts);
    }

    /** GET helper — returns decoded JSON, or ['__error' => msg] (and prints a short warning). */
    private function get(string $path, array $params = []): array
    {
        $r = Http::timeout(90)->get("{$this->base}/{$path}", ['access_token' => $this->token] + $params);
        if ($r->successful()) {
            return (array) $r->json();
        }
        $msg = $r->json('error.message') ?? ('HTTP ' . $r->status());
        $this->line("    ! {$path}: {$msg}");

        return ['__error' => $msg];
    }
}
