<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Keeps the "5% off coupon" box of the 5core.com product page in step with the SAVE5* coupons: each variant that is on an
 * ACTIVE one carries the metafield custom.coupon_code (read by the theme snippet c5-coupon), every other variant has none.
 * The coupon automation removes a SKU once it sells; without this job the box would keep offering a code that no longer works.
 * Touches only that metafield.
 */
class ShopifyCouponBoxSyncCommand extends Command
{
    private const NS = 'custom';

    private const KEY = 'coupon_code';

    protected $signature = 'shopify:coupon-box-sync {--dry-run : Report the changes without writing to Shopify}';

    protected $description = 'Sync the product page coupon box (variant metafield) with the active SAVE5 coupons';

    public function handle(): int
    {
        $want = DB::table('shopify_coupon_items as i')
            ->join('shopify_coupons as c', 'c.id', '=', 'i.shopify_coupon_id')
            ->where('c.account', 'shopify_b2c')
            ->where('c.code', 'like', 'SAVE5%')
            ->where('c.shopify_status', 'ACTIVE')
            ->where('i.state', 'verified')
            ->pluck('c.code', 'i.variant_gid')
            ->all();

        try {
            $have = $this->currentCodes();

            $set = array_filter($want, static fn ($code, $gid) => ($have[$gid] ?? null) !== $code, ARRAY_FILTER_USE_BOTH);
            $delete = array_keys(array_diff_key($have, $want));

            if (! $this->option('dry-run')) {
                $this->write($set, $delete);
            }
        } catch (RuntimeException $e) {
            Log::warning('[Coupon box sync] failed', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('%son coupon=%d set=%d removed=%d', $this->option('dry-run') ? '(dry run) ' : '', count($want), count($set), count($delete)));

        return self::SUCCESS;
    }

    /** @return array<string, string> variant gid => code now stored on Shopify */
    private function currentCodes(): array
    {
        $q = 'query($after: String) { productVariants(first: 250, after: $after) { pageInfo { hasNextPage endCursor }
            nodes { id metafield(namespace: "'.self::NS.'", key: "'.self::KEY.'") { value } } } }';
        $out = [];
        $after = null;
        do {
            $page = $this->graphql($q, ['after' => $after])['productVariants'];
            foreach ($page['nodes'] as $node) {
                if (! empty($node['metafield']['value'])) {
                    $out[$node['id']] = $node['metafield']['value'];
                }
            }
            $after = $page['pageInfo']['endCursor'];
        } while ($page['pageInfo']['hasNextPage']);

        return $out;
    }

    /**
     * @param  array<string, string>  $set
     * @param  list<string>  $delete
     */
    private function write(array $set, array $delete): void
    {
        foreach (array_chunk($set, 25, true) as $chunk) {
            $fields = [];
            foreach ($chunk as $gid => $code) {
                $fields[] = ['ownerId' => $gid, 'namespace' => self::NS, 'key' => self::KEY, 'type' => 'single_line_text_field', 'value' => $code];
            }
            $data = $this->graphql('mutation($m: [MetafieldsSetInput!]!) { metafieldsSet(metafields: $m) { userErrors { message } } }', ['m' => $fields]);
            $this->assertNoUserErrors($data['metafieldsSet']);
        }
        foreach (array_chunk($delete, 250) as $chunk) {
            $fields = array_map(static fn ($gid) => ['ownerId' => $gid, 'namespace' => self::NS, 'key' => self::KEY], $chunk);
            $data = $this->graphql('mutation($m: [MetafieldIdentifierInput!]!) { metafieldsDelete(metafields: $m) { userErrors { message } } }', ['m' => $fields]);
            $this->assertNoUserErrors($data['metafieldsDelete']);
        }
    }

    /** @param  array<string, mixed>  $payload */
    private function assertNoUserErrors(array $payload): void
    {
        if (! empty($payload['userErrors'])) {
            throw new RuntimeException('Shopify refused the metafield write: '.$payload['userErrors'][0]['message']);
        }
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    private function graphql(string $query, array $variables): array
    {
        $host = preg_replace('#^https?://#', '', rtrim((string) config('services.shopify.store_url'), '/'));
        $res = Http::timeout(60)->retry(3, 2000, throw: false)
            ->withHeaders(['X-Shopify-Access-Token' => (string) config('services.shopify.access_token')])
            ->post('https://'.$host.'/admin/api/'.config('shopify_coupons.api_version').'/graphql.json', ['query' => $query, 'variables' => $variables]);

        if (! $res->successful() || $res->json('errors') || ! is_array($res->json('data'))) {
            throw new RuntimeException('Shopify request failed (HTTP '.$res->status().'): '.mb_substr($res->body(), 0, 200));
        }

        return $res->json('data');
    }
}
