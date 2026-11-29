<?php

namespace App\Support\Marketplace;

/**
 * Rewrite an Alibaba ICBU product schema so a Missing L SKU can be added
 * from a listed sibling (or a category template).
 */
class AlibabaProductSchema
{
    public static function rewrite(string $xml, string $title, string $sku, string $price): string
    {
        $xml = trim($xml);
        $title = trim($title);
        $sku = trim($sku);
        $price = number_format((float) $price, 2, '.', '');
        if ($xml === '' || $title === '' || $sku === '') {
            return $xml;
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded || $dom->documentElement === null) {
            return $xml;
        }

        $xp = new \DOMXPath($dom);
        foreach ($xp->query('//field[@id="productId" or @id="product_id"]') as $field) {
            $field->parentNode?->removeChild($field);
        }

        $titleSet = false;
        foreach (['productTitle', 'subject', 'productName'] as $id) {
            foreach ($xp->query('//field[@id="'.$id.'"]/value') as $value) {
                self::setText($value, $title);
                $titleSet = true;
            }
        }
        if (! $titleSet) {
            $field = $dom->createElement('field');
            $field->setAttribute('id', 'productTitle');
            $field->setAttribute('type', 'input');
            $value = $dom->createElement('value');
            self::setText($value, $title);
            $field->appendChild($value);
            $dom->documentElement->insertBefore($field, $dom->documentElement->firstChild);
        }

        $skuFields = $xp->query('//field[@id="sku"]/complex-values');
        if ($skuFields !== false && $skuFields->length > 1) {
            for ($i = $skuFields->length - 1; $i >= 1; $i--) {
                $extra = $skuFields->item($i);
                $extra?->parentNode?->removeChild($extra);
            }
        }

        foreach ($xp->query('//field[@id="skuCode" or @id="sku_code" or @id="skuOuterId"]/value') as $value) {
            self::setText($value, $sku);
        }
        foreach ($xp->query('//field[@id="price" or @id="range_min" or @id="range_max"]/value') as $value) {
            if (is_numeric(trim($value->textContent))) {
                self::setText($value, $price);
            }
        }

        $out = $dom->saveXML($dom->documentElement);

        return is_string($out) ? $out : $xml;
    }

    public static function xmlFromPayload(array $payload): string
    {
        $found = '';
        $walk = function (mixed $node) use (&$walk, &$found): void {
            if (is_string($node) && str_contains($node, '<field')) {
                if ($found === '' || str_contains($node, 'productTitle') || str_contains($node, 'itemSchema')) {
                    $found = $node;
                }

                return;
            }
            if (is_array($node)) {
                foreach ($node as $child) {
                    $walk($child);
                }
            }
        };
        $walk($payload);

        return trim($found);
    }

    public static function productIdFromPayload(array $payload): string
    {
        $found = '';
        $walk = function (mixed $node, ?string $key = null) use (&$walk, &$found): void {
            if ($found !== '') {
                return;
            }
            if (is_array($node)) {
                foreach ($node as $childKey => $child) {
                    $walk($child, is_string($childKey) ? $childKey : null);
                }

                return;
            }
            if (! is_scalar($node) || $key === null) {
                return;
            }
            $normalized = strtolower(str_replace(['-', '_'], '', $key));
            if (! in_array($normalized, ['productid', 'itemid', 'goodsid'], true)) {
                return;
            }
            $id = trim((string) $node);
            if ($id !== '' && preg_match('/^\d+$/', $id) === 1) {
                $found = $id;
            }
        };
        $walk($payload);

        return $found;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    public static function categoryIdFromProduct(array $product): string
    {
        foreach (['categoryId', 'category_id', 'catId', 'cat_id'] as $key) {
            $id = trim((string) ($product[$key] ?? ''));
            if ($id !== '' && ctype_digit($id)) {
                return $id;
            }
        }

        return '';
    }

    /**
     * Incremental schema XML (only the main image field) that sets the listing's main images.
     * The field layout is read from the product's own schema, so each listing keeps its own structure:
     * a multi-value field takes all links, a group of single link fields takes one link per slot.
     *
     * @param  list<string>  $urls
     * @return array{xml?: string, error?: string}
     */
    public static function mainImageUpdateXml(string $schemaXml, array $urls): array
    {
        $urls = array_values(array_filter(array_map('trim', $urls), fn ($u) => $u !== ''));
        if ($urls === []) {
            return ['error' => 'At least one image URL is required.'];
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML(trim($schemaXml));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded || $dom->documentElement === null) {
            return ['error' => 'Alibaba returned a product schema that could not be read.'];
        }

        $xp = new \DOMXPath($dom);
        $target = null;
        foreach ($xp->query('//field') as $field) {
            $id = strtolower(str_replace(['_', '-'], '', (string) $field->getAttribute('id')));
            if (in_array($id, ['mainimage', 'mainimages', 'mainpicture', 'mainpictures', 'productimage', 'productimages', 'images'], true)) {
                $target = $field;
                break;
            }
        }
        if (! $target instanceof \DOMElement) {
            return ['error' => 'This Alibaba listing has no main image field in its product schema, so images cannot be pushed.'];
        }

        $out = new \DOMDocument();
        $root = $out->createElement('itemSchema');
        $out->appendChild($root);
        $built = self::imageFieldNode($out, $xp, $target, $urls);
        if ($built === null) {
            return ['error' => 'The Alibaba main image field ('.$target->getAttribute('id').', '.$target->getAttribute('type').') has a layout this app cannot fill yet.'];
        }
        $root->appendChild($built);
        $xml = $out->saveXML($root);

        return is_string($xml) && $xml !== '' ? ['xml' => $xml] : ['error' => 'Could not build the Alibaba image update.'];
    }

    /**
     * @param  list<string>  $urls
     */
    private static function imageFieldNode(\DOMDocument $out, \DOMXPath $xp, \DOMElement $field, array $urls): ?\DOMElement
    {
        $type = strtolower((string) $field->getAttribute('type'));
        $node = $out->createElement('field');
        $node->setAttribute('id', (string) $field->getAttribute('id'));
        $node->setAttribute('type', (string) $field->getAttribute('type'));

        if ($type === 'multiinput') {
            $values = $out->createElement('values');
            foreach ($urls as $url) {
                $value = $out->createElement('value');
                $value->appendChild($out->createTextNode($url));
                $values->appendChild($value);
            }
            $node->appendChild($values);

            return $node;
        }

        if ($type === 'input') {
            $value = $out->createElement('value');
            $value->appendChild($out->createTextNode($urls[0]));
            $node->appendChild($value);

            return $node;
        }

        if ($type !== 'complex') {
            return null;
        }

        $subFields = [];
        $seen = [];
        foreach ($xp->query('./complex-value/field | ./fields/field', $field) as $sub) {
            $subId = (string) $sub->getAttribute('id');
            if ($subId === '' || isset($seen[$subId])) {
                continue;
            }
            $seen[$subId] = true;
            $subFields[] = $sub;
        }

        $complex = $out->createElement('complex-value');
        $remaining = $urls;
        $placed = 0;
        foreach ($subFields as $sub) {
            $subType = strtolower((string) $sub->getAttribute('type'));
            $subId = (string) $sub->getAttribute('id');
            if (preg_match('/alt|text|name|count|size|title|desc/i', $subId) === 1) {
                continue;
            }
            if ($subType === 'multiinput') {
                $child = self::imageFieldNode($out, $xp, $sub, $remaining);
                $remaining = [];
            } elseif ($subType === 'input') {
                $child = $out->createElement('field');
                $child->setAttribute('id', $subId);
                $child->setAttribute('type', 'input');
                $next = array_shift($remaining);
                if ($next !== null) {
                    $value = $out->createElement('value');
                    $value->appendChild($out->createTextNode($next));
                    $child->appendChild($value);
                }
            } else {
                continue;
            }
            if ($child !== null) {
                $complex->appendChild($child);
                $placed++;
            }
        }

        if ($placed === 0) {
            return null;
        }
        $node->appendChild($complex);

        return $node;
    }

    private static function setText(\DOMNode $node, string $text): void
    {
        while ($node->firstChild) {
            $node->removeChild($node->firstChild);
        }
        $node->appendChild($node->ownerDocument->createTextNode($text));
    }
}
