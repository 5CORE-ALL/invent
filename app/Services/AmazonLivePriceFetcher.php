<?php

namespace App\Services;

use App\Models\SerpApiRawResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AmazonLivePriceFetcher
{
    public function getApiKey(): ?string
    {
        $key = config('services.serpapi.key');

        return $key ?: null;
    }

    public function resolveAmazonDomain(?string $marketplace = null): string
    {
        $marketplace = strtolower(trim((string) $marketplace));

        return match ($marketplace) {
            'amazon.co.uk', 'amazon_uk', 'amazon-uk' => 'amazon.co.uk',
            'amazon.ca', 'amazon_ca', 'amazon-ca' => 'amazon.ca',
            'amazon.de', 'amazon_de', 'amazon-de' => 'amazon.de',
            default => 'amazon.com',
        };
    }

    public function extractAsinFromUrl(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        if (preg_match('/\/(?:dp|gp\/product|product)\/([A-Z0-9]{10})/i', $url, $matches)) {
            return strtoupper($matches[1]);
        }

        return null;
    }

    public function resolveAsin(?string $productLink, ?string $storedAsin = null): ?string
    {
        $fromLink = $this->extractAsinFromUrl($productLink);
        if ($fromLink) {
            return $fromLink;
        }

        $storedAsin = strtoupper(trim((string) $storedAsin));
        if ($storedAsin !== '' && preg_match('/^[A-Z0-9]{10}$/', $storedAsin)) {
            return $storedAsin;
        }

        return null;
    }

    /**
     * @return array{
     *     asin: string,
     *     price: float,
     *     title: ?string,
     *     link: ?string,
     *     image: ?string,
     *     rating: ?float,
     *     reviews: ?int,
     *     sales_rank: ?int,
     *     sales_rank_category: ?string,
     *     sales_rank_text: ?string,
     *     extracted_old_price: ?float,
     *     delivery: ?array,
     *     seller_name: ?string,
     *     stock: ?string,
     *     stock_quantity: ?int
     * }|null
     */
    public function fetchByAsin(string $asin, ?string $marketplace = null): ?array
    {
        $apiKey = $this->getApiKey();
        if (!$apiKey) {
            return null;
        }

        $asin = strtoupper(trim($asin));
        $amazonDomain = $this->resolveAmazonDomain($marketplace);

        try {
            $response = Http::timeout(15)->get('https://serpapi.com/search', [
                'engine' => 'amazon_product',
                'amazon_domain' => $amazonDomain,
                'asin' => $asin,
                'api_key' => $apiKey,
            ]);
            $this->storeRawResponse($asin, $amazonDomain, $response);

            return $this->parseProductResponse($response, $asin, $amazonDomain);
        } catch (\Throwable $e) {
            Log::warning('AmazonLivePriceFetcher: fetch failed', [
                'asin' => $asin,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Fetch many ASINs in parallel (Http::pool), keyed by ASIN.
     * Duplicate ASINs are requested once. Use for LMP Pull so N competitors
     * finish in ~1–2 SerpApi round-trips instead of N sequential calls.
     *
     * @param  array<int, array{asin: string, marketplace?: string|null}>  $requests
     * @return array<string, array|null>
     */
    public function fetchManyByAsin(array $requests, int $parallelBatchSize = 8): array
    {
        $apiKey = $this->getApiKey();
        if (!$apiKey || $requests === []) {
            return [];
        }

        // Dedupe by ASIN (first marketplace wins)
        $unique = [];
        foreach ($requests as $req) {
            $asin = strtoupper(trim((string) ($req['asin'] ?? '')));
            if ($asin === '' || isset($unique[$asin])) {
                continue;
            }
            $unique[$asin] = [
                'asin' => $asin,
                'marketplace' => $req['marketplace'] ?? null,
                'domain' => $this->resolveAmazonDomain($req['marketplace'] ?? null),
            ];
        }

        $results = [];
        $chunks = array_chunk(array_values($unique), max(1, $parallelBatchSize));

        foreach ($chunks as $chunk) {
            try {
                $responses = Http::pool(function ($pool) use ($chunk, $apiKey) {
                    foreach ($chunk as $item) {
                        $pool->as($item['asin'])->timeout(15)->get('https://serpapi.com/search', [
                            'engine' => 'amazon_product',
                            'amazon_domain' => $item['domain'],
                            'asin' => $item['asin'],
                            'api_key' => $apiKey,
                        ]);
                    }
                });
            } catch (\Throwable $e) {
                Log::warning('AmazonLivePriceFetcher: pool fetch failed', [
                    'message' => $e->getMessage(),
                    'asins' => array_column($chunk, 'asin'),
                ]);
                foreach ($chunk as $item) {
                    $results[$item['asin']] = null;
                }
                continue;
            }

            foreach ($chunk as $item) {
                $asin = $item['asin'];
                $response = $responses[$asin] ?? null;
                if (!$response) {
                    $results[$asin] = null;
                    continue;
                }
                try {
                    $this->storeRawResponse($asin, $item['domain'], $response);
                    $results[$asin] = $this->parseProductResponse($response, $asin, $item['domain']);
                } catch (\Throwable $e) {
                    Log::warning('AmazonLivePriceFetcher: parse failed', [
                        'asin' => $asin,
                        'message' => $e->getMessage(),
                    ]);
                    $results[$asin] = null;
                }
            }
        }

        return $results;
    }

    /**
     * @param  \Illuminate\Http\Client\Response  $response
     * @return array{
     *     asin: string,
     *     price: float,
     *     title: ?string,
     *     link: ?string,
     *     image: ?string,
     *     rating: ?float,
     *     reviews: ?int,
     *     sales_rank: ?int,
     *     sales_rank_category: ?string,
     *     sales_rank_text: ?string,
     *     extracted_old_price: ?float,
     *     delivery: ?array,
     *     seller_name: ?string,
     *     stock: ?string,
     *     stock_quantity: ?int
     * }|null
     */
    private function storeRawResponse(string $asin, string $amazonDomain, $response): void
    {
        if (! is_object($response) || ! method_exists($response, 'status') || ! Schema::hasTable('serp_api_raw_responses')) {
            return;
        }

        try {
            SerpApiRawResponse::create([
                'search_query' => $asin,
                'page' => 1,
                'marketplace' => 'amazon_product',
                'request_params' => [
                    'engine' => 'amazon_product',
                    'amazon_domain' => $amazonDomain,
                    'asin' => $asin,
                    'api_key' => '(stored)',
                ],
                'http_status' => $response->status(),
                'raw_body' => method_exists($response, 'body') ? $response->body() : '',
                'success' => method_exists($response, 'successful') ? $response->successful() : false,
            ]);
        } catch (\Throwable $e) {
            Log::warning('AmazonLivePriceFetcher: raw SerpApi store failed', [
                'asin' => $asin,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function parseProductResponse($response, string $asin, string $amazonDomain): ?array
    {
        if (!$response->successful()) {
            Log::warning('AmazonLivePriceFetcher: SerpApi HTTP error', [
                'asin' => $asin,
                'status' => method_exists($response, 'status') ? $response->status() : null,
            ]);

            return null;
        }

        $data = $response->json();
        if (! is_array($data) || ! empty($data['error'])) {
            return null;
        }

        $product = $data['product_results'] ?? null;
        if (!$product || ! is_array($product)) {
            return null;
        }

        $price = $this->extractPrice($product);
        if ($price === null) {
            return null;
        }

        $title = $product['title'] ?? null;
        $link = $product['link'] ?? "https://www.{$amazonDomain}/dp/{$asin}";
        $image = $this->extractImage($product);
        $stockInfo = $this->extractStock($data, $product);
        $rankInfo = $this->extractBestSellersRank($data);

        return [
            'asin' => $asin,
            'price' => round($price, 2),
            'title' => $title,
            'link' => $link,
            'image' => $image,
            'rating' => isset($product['rating']) && is_numeric($product['rating']) ? (float) $product['rating'] : null,
            'reviews' => isset($product['reviews']) && is_numeric($product['reviews']) ? (int) $product['reviews'] : null,
            'sales_rank' => $rankInfo['sales_rank'],
            'sales_rank_category' => $rankInfo['sales_rank_category'],
            'sales_rank_text' => $rankInfo['sales_rank_text'],
            'extracted_old_price' => $this->extractOldPrice($data, $product),
            'delivery' => isset($product['delivery']) && is_array($product['delivery'])
                ? array_values(array_filter(array_map('strval', $product['delivery'])))
                : null,
            'seller_name' => $this->extractSellerFromTitle($title),
            'stock' => $stockInfo['stock'],
            'stock_quantity' => $stockInfo['stock_quantity'],
        ] + $this->extractBuyBox($data);
    }

    /**
     * Buy Box seller and fulfilment type from purchase_options. "Shipper / Seller" is one party;
     * otherwise "Sold by" plus "Ships from" (Amazon shipping a third-party sale = FBA).
     *
     * @return array{buy_box_owner: ?string, seller_type: ?string}
     */
    public function extractBuyBox(array $data): array
    {
        foreach (['buy_new', 'single_offer'] as $option) {
            $features = $data['purchase_options'][$option]['features'] ?? null;
            if (! is_array($features)) {
                continue;
            }
            $combined = trim((string) ($features['shipper_seller']['text'] ?? ''));
            $seller = trim((string) ($features['sold_by']['text'] ?? '')) ?: $combined;
            if ($seller === '') {
                continue;
            }
            $shipper = trim((string) ($features['ships_from']['text'] ?? '')) ?: $combined;
            $type = preg_match('/^amazon(\.com)?\b/i', $seller)
                ? 'AMZ'
                : ($shipper === '' ? null : (stripos($shipper, 'amazon') === 0 ? 'FBA' : 'FBM'));

            return ['buy_box_owner' => mb_substr($seller, 0, 191), 'seller_type' => $type];
        }

        return ['buy_box_owner' => null, 'seller_type' => null];
    }

    /**
     * Best Sellers Rank from SerpApi amazon_product.
     * Rank lives on product_details.best_sellers_rank (extracted_rank + text).
     * The first entry is the main category rank shown in the LMP Rank column.
     *
     * @return array{sales_rank: ?int, sales_rank_category: ?string, sales_rank_text: ?string}
     */
    public function extractBestSellersRank(array $data): array
    {
        $raw = $data['product_details']['best_sellers_rank']
            ?? $data['product_results']['best_sellers_rank']
            ?? $data['product_results']['bestsellers_rank']
            ?? $data['best_sellers_rank']
            ?? null;

        $entries = [];
        if (is_string($raw) && trim($raw) !== '') {
            $parsed = $this->parseBestSellerRankEntry($raw);
            if ($parsed !== null) {
                $entries[] = $parsed;
            }
        } elseif (is_array($raw)) {
            foreach ($raw as $item) {
                $parsed = $this->parseBestSellerRankEntry($item);
                if ($parsed !== null) {
                    $entries[] = $parsed;
                }
            }
        }

        if ($entries === []) {
            return [
                'sales_rank' => null,
                'sales_rank_category' => null,
                'sales_rank_text' => null,
            ];
        }

        $texts = [];
        foreach ($entries as $entry) {
            $texts[] = $entry['text'];
        }

        return [
            'sales_rank' => $entries[0]['rank'],
            'sales_rank_category' => $entries[0]['category'],
            'sales_rank_text' => mb_substr(implode(' · ', $texts), 0, 1000),
        ];
    }

    /**
     * @param  mixed  $item
     * @return array{rank: int, category: ?string, text: string}|null
     */
    private function parseBestSellerRankEntry($item): ?array
    {
        $rank = null;
        $category = null;
        $text = null;

        if (is_string($item)) {
            $text = trim(preg_replace('/\s+/', ' ', $item) ?? $item);
        } elseif (is_array($item)) {
            if (isset($item['extracted_rank']) && is_numeric($item['extracted_rank'])) {
                $rank = (int) $item['extracted_rank'];
            } elseif (isset($item['rank']) && is_numeric($item['rank'])) {
                $rank = (int) $item['rank'];
            }
            if (! empty($item['text']) && is_string($item['text'])) {
                $text = trim(preg_replace('/\s+/', ' ', $item['text']) ?? $item['text']);
            }
            if (! empty($item['category']) && is_string($item['category'])) {
                $category = trim($item['category']);
            } elseif (! empty($item['link_text']) && is_string($item['link_text'])
                && ! preg_match('/^see top\s+\d+/i', trim($item['link_text']))) {
                $category = trim($item['link_text']);
            }
        } else {
            return null;
        }

        if (($rank === null || $rank <= 0) && is_string($text) && preg_match('/#?\s*([\d,]+)/', $text, $m)) {
            $rank = (int) str_replace(',', '', $m[1]);
        }

        if ($rank === null || $rank <= 0) {
            return null;
        }

        if (($category === null || $category === '') && is_string($text)
            && preg_match('/\bin\s+(.+?)(?:\s*\(|$)/i', $text, $c)) {
            $category = trim($c[1]);
        }

        if ($category !== null) {
            $category = mb_substr($category, 0, 191);
        }

        if ($text === null || $text === '') {
            $text = '#'.$rank.($category ? ' in '.$category : '');
        }

        return [
            'rank' => $rank,
            'category' => $category !== '' ? $category : null,
            'text' => $text,
        ];
    }

    /**
     * SerpApi amazon_product exposes stock as text, e.g. "In Stock" or
     * "Only 3 left in stock - order soon." Also check purchase_options.buy_new.
     *
     * @return array{stock: ?string, stock_quantity: ?int}
     */
    public function extractStock(array $data, array $product): array
    {
        $candidates = [];

        if (! empty($product['stock']) && is_string($product['stock'])) {
            $candidates[] = $product['stock'];
        }

        $buyNew = $data['purchase_options']['buy_new'] ?? null;
        if (is_array($buyNew) && ! empty($buyNew['stock']) && is_string($buyNew['stock'])) {
            $candidates[] = $buyNew['stock'];
        }

        // Some responses nest stock under offers[0]
        if (! empty($product['offers']) && is_array($product['offers'])) {
            foreach ($product['offers'] as $offer) {
                if (is_array($offer) && ! empty($offer['stock']) && is_string($offer['stock'])) {
                    $candidates[] = $offer['stock'];
                    break;
                }
            }
        }

        $stock = null;
        foreach ($candidates as $text) {
            $text = trim(preg_replace('/\s+/', ' ', $text));
            if ($text !== '') {
                $stock = $text;
                break;
            }
        }

        if ($stock === null) {
            return ['stock' => null, 'stock_quantity' => null];
        }

        $qty = null;
        if (preg_match('/only\s+(\d+)\s+left/i', $stock, $m)) {
            $qty = (int) $m[1];
        } elseif (preg_match('/(\d+)\s+left\s+in\s+stock/i', $stock, $m)) {
            $qty = (int) $m[1];
        } elseif (preg_match('/\bout\s+of\s+stock\b/i', $stock)) {
            $qty = 0;
        }

        return [
            'stock' => mb_substr($stock, 0, 255),
            'stock_quantity' => $qty,
        ];
    }

    private function extractPrice(array $product): ?float
    {
        if (isset($product['extracted_price']) && is_numeric($product['extracted_price'])) {
            return (float) $product['extracted_price'];
        }

        if (isset($product['price']['value'])) {
            return (float) $product['price']['value'];
        }

        if (!empty($product['price']) && is_string($product['price']) && preg_match('/[\d,.]+/', $product['price'], $matches)) {
            return (float) str_replace(',', '', $matches[0]);
        }

        return null;
    }

    private function extractImage(array $product): ?string
    {
        if (!empty($product['thumbnail']) && is_string($product['thumbnail'])) {
            return $product['thumbnail'];
        }

        if (!empty($product['thumbnails'][0]) && is_string($product['thumbnails'][0])) {
            return $product['thumbnails'][0];
        }

        if (!empty($product['image']) && is_string($product['image'])) {
            return $product['image'];
        }

        return null;
    }

    private function extractOldPrice(array $data, array $product): ?float
    {
        if (isset($product['extracted_old_price']) && is_numeric($product['extracted_old_price'])) {
            return (float) $product['extracted_old_price'];
        }

        if (!empty($product['old_price']) && is_string($product['old_price']) && preg_match('/[\d,.]+/', $product['old_price'], $matches)) {
            return (float) str_replace(',', '', $matches[0]);
        }

        $buyNew = $data['purchase_options']['buy_new'] ?? null;
        if (is_array($buyNew)) {
            if (isset($buyNew['extracted_old_price']) && is_numeric($buyNew['extracted_old_price'])) {
                return (float) $buyNew['extracted_old_price'];
            }
            if (!empty($buyNew['old_price']) && is_string($buyNew['old_price']) && preg_match('/[\d,.]+/', $buyNew['old_price'], $matches)) {
                return (float) str_replace(',', '', $matches[0]);
            }
        }

        return null;
    }

    private function extractSellerFromTitle(?string $title): ?string
    {
        if ($title === null || trim($title) === '') {
            return null;
        }

        $title = trim($title);
        $patterns = [
            '/\s+by\s+([^\-|(]+)$/i',
            '/\s+-\s+([^\-|(]+)$/u',
            '/\s*[|]\s*([^\-|(]+)$/u',
            '/\s*\(\s*([^)]+)\)\s*$/u',
            '/Sold\s+by\s+([^\.\-|(]+)/i',
            '/from\s+([^\.\-|(]+?)(?:\s*[\.\-|]|$)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $title, $matches)) {
                $seller = trim(preg_replace('/\s+/', ' ', $matches[1]));
                if (strlen($seller) >= 2 && strlen($seller) <= 255 && !preg_match('/^\d+$/', $seller)) {
                    return $seller;
                }
            }
        }

        return null;
    }
}
