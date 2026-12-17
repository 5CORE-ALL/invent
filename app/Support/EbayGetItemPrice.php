<?php

namespace App\Support;

use App\Services\MarketplaceManager\EbayLiveListingMapper;
use SimpleXMLElement;

/**
 * Live listing price from Trading GetItem / GetSellerList payloads.
 * CurrentPrice is what seller hub shows; StartPrice can stay at an older Dil stamp.
 */
class EbayGetItemPrice
{
    /**
     * @param  array<string, mixed>  $payload  Full API array or the Item node
     */
    public static function fromGetItemPayload(array $payload, string $sku = ''): ?float
    {
        $item = is_array($payload['Item'] ?? null) ? $payload['Item'] : $payload;

        return self::fromItem($item, $sku);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function fromItem(array $item, string $sku = ''): ?float
    {
        $sku = trim($sku);
        $vars = $item['Variations']['Variation'] ?? null;
        if (is_array($vars) && $vars !== [] && $sku !== '') {
            $list = (isset($vars['SKU']) || isset($vars['StartPrice']) || isset($vars['SellingStatus']))
                ? [$vars]
                : $vars;
            $sawVariation = false;
            foreach ($list as $variation) {
                if (! is_array($variation)) {
                    continue;
                }
                $sawVariation = true;
                if (! EbayLiveListingMapper::skuEquals(self::variationSku($variation), $sku)) {
                    continue;
                }
                // Matched this variation. Never fall through to the parent price — that is a sibling's price.
                return self::parseMoney($variation['SellingStatus']['CurrentPrice'] ?? null)
                    ?? self::parseMoney($variation['StartPrice'] ?? null);
            }
            if ($sawVariation) {
                return null;
            }
        }

        return self::parseMoney($item['SellingStatus']['CurrentPrice'] ?? null)
            ?? self::parseMoney($item['StartPrice'] ?? null)
            ?? self::parseMoney($item['BuyItNowPrice'] ?? null);
    }

    /**
     * Seller-hub current price on one variation.
     * CurrentPrice wins; Price / StartPrice are only used when it is absent.
     * A variation with no price of its own returns null — never the parent listing price.
     */
    public static function fromVariationXml(SimpleXMLElement $variation, ?float $parentPrice = null): ?float
    {
        unset($parentPrice);
        if (isset($variation->SellingStatus->CurrentPrice)) {
            $current = self::fromXmlElement($variation->SellingStatus->CurrentPrice);
            if ($current !== null) {
                return $current;
            }
        }
        foreach (['CurrentPrice', 'Price', 'StartPrice', 'BuyItNowPrice'] as $field) {
            if (! isset($variation->{$field})) {
                continue;
            }
            $amount = self::fromXmlElement($variation->{$field});
            if ($amount !== null) {
                return $amount;
            }
        }

        return null;
    }

    /**
     * SKU => seller-hub current price from a GetMyeBaySelling or GetItem item.
     * Variation SKUs do not inherit the parent price.
     *
     * @return array<string, float>
     */
    public static function pricesBySkuFromSellingItem(SimpleXMLElement $item): array
    {
        $out = [];
        $sawVariation = false;
        foreach ($item->Variations->Variation as $variation) {
            $sawVariation = true;
            $sku = trim((string) ($variation->SKU ?? ''));
            if ($sku === '') {
                continue;
            }
            $price = self::fromVariationXml($variation);
            if ($price !== null) {
                $out[$sku] = $price;
            }
        }
        if ($sawVariation) {
            return $out;
        }

        $sku = trim((string) ($item->SKU ?? ''));
        if ($sku === '') {
            return $out;
        }
        $price = isset($item->SellingStatus->CurrentPrice)
            ? self::fromXmlElement($item->SellingStatus->CurrentPrice)
            : null;
        if ($price === null && isset($item->StartPrice)) {
            $price = self::fromXmlElement($item->StartPrice);
        }
        if ($price !== null) {
            $out[$sku] = $price;
        }

        return $out;
    }

    public static function fromXmlElement(SimpleXMLElement $node): ?float
    {
        return self::parseMoney(trim((string) $node));
    }

    /**
     * TSV inventory row. A current-price column beats the list / start price.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromReportRow(array $row): ?float
    {
        $lower = [];
        foreach ($row as $key => $value) {
            $lower[strtolower(trim((string) $key))] = $value;
        }
        foreach (['currentprice', 'current_price', 'price', 'startprice', 'buyitnowprice'] as $key) {
            if (! array_key_exists($key, $lower)) {
                continue;
            }
            $amount = self::parseMoney($lower[$key]);
            if ($amount !== null) {
                return $amount;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $variation
     */
    private static function variationSku(array $variation): string
    {
        $raw = $variation['SKU'] ?? '';
        if (is_array($raw)) {
            $raw = $raw[0] ?? $raw['#text'] ?? $raw['@content'] ?? '';
            if (is_array($raw)) {
                $raw = '';
            }
        }

        return trim((string) $raw);
    }

    public static function parseMoney(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            $n = round((float) $raw, 2);

            return $n > 0 ? $n : null;
        }
        if (is_array($raw)) {
            foreach (['@content', '#text', '_', '#', 'value', 'Value'] as $key) {
                if (isset($raw[$key]) && is_numeric($raw[$key])) {
                    $n = round((float) $raw[$key], 2);

                    return $n > 0 ? $n : null;
                }
            }
            if (isset($raw[0]) && is_numeric($raw[0])) {
                $n = round((float) $raw[0], 2);

                return $n > 0 ? $n : null;
            }
            foreach ($raw as $key => $val) {
                if ($key === '@attributes') {
                    continue;
                }
                if (is_numeric($val)) {
                    $n = round((float) $val, 2);

                    return $n > 0 ? $n : null;
                }
            }
        }
        if (is_string($raw) && preg_match('/[\d.]+/', $raw, $m)) {
            $n = round((float) $m[0], 2);

            return $n > 0 ? $n : null;
        }

        return null;
    }
}
