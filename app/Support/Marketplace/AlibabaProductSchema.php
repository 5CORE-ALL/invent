<?php

namespace App\Support\Marketplace;

/**
 * Rewrite an Alibaba ICBU product schema so a Missing L SKU can be added
 * from a listed sibling (or a category template).
 */
class AlibabaProductSchema
{
    /**
     * @param  string|null  $description  Listing description (HTML or plain); left as the template's when empty
     * @param  list<string>  $images  Main image URLs; left as the template's when empty
     */
    public static function rewrite(string $xml, string $title, string $sku, string $price, ?string $description = null, array $images = [], array $fieldValues = [], array $imageAssets = [], array $labelValues = []): string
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
            foreach ($xp->query('//field[@id="'.$id.'"]') as $titleField) {
                if ($titleField instanceof \DOMElement && self::setFieldValue($titleField, $title)) {
                    $titleSet = true;
                }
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

        if ($description !== null && trim($description) !== '') {
            $target = self::findTextField($xp, self::DESCRIPTION_IDS, '/description|detail/');
            if ($target instanceof \DOMElement) {
                self::setFieldText($target, $description);
            }
        }

        $images = array_values(array_filter(array_map('trim', $images), fn ($u) => $u !== ''));
        if ($images !== []) {
            $target = self::findFieldById($xp, self::MAIN_IMAGE_IDS);
            if ($target instanceof \DOMElement && $target->parentNode !== null) {
                $built = self::imageFieldNode(new \DOMDocument(), $xp, $target, array_slice($images, 0, 6), array_slice(array_values($imageAssets), 0, 6));
                if ($built !== null) {
                    $target->parentNode->replaceChild($dom->importNode($built, true), $target);
                }
            }
        }

        // A blank category form: the fields every listing needs that this SKU's own data answers.
        self::autoFill($xp, $title);
        // Defaults for the attribute fields, found by the label Alibaba shows (Place of Origin, Brand Name ...).
        self::applyLabelValues($xp, $labelValues);
        // Values typed in the "missing details" window (field id => value) win over everything.
        foreach ($fieldValues as $fieldId => $fieldValue) {
            $fieldId = (string) $fieldId;
            if (preg_match('/^[A-Za-z0-9_]+$/', $fieldId) !== 1 || trim((string) $fieldValue) === '') {
                continue;
            }
            foreach ($xp->query('//field[@id="'.$fieldId.'"]') as $target) {
                if ($target instanceof \DOMElement) {
                    self::setFieldValue($target, (string) $fieldValue);
                }
            }
        }

        $out = $dom->saveXML($dom->documentElement);

        return is_string($out) ? $out : $xml;
    }

    private static function labelOf(\DOMElement $field): string
    {
        $name = strtolower(trim((string) ($field->getAttribute('name') ?: $field->getAttribute('title'))));
        $name = trim(str_replace('*', '', $name), " \t:");

        return preg_replace('/\s+/', ' ', $name) ?? $name;
    }

    /**
     * Fill attribute fields by their label. $rules: regex on the lower case label => ['value' => text, 'complex' => bool];
     * 'complex' lets a group field (country + region ...) take the value in its first text / pick-list slot.
     *
     * @param  array<string, array{value: string, complex?: bool}>  $rules
     */
    private static function applyLabelValues(\DOMXPath $xp, array $rules): void
    {
        if ($rules === []) {
            return;
        }
        foreach ($xp->query('/itemSchema/field') as $field) {
            if (! $field instanceof \DOMElement) {
                continue;
            }
            $label = self::labelOf($field);
            if ($label === '') {
                continue;
            }
            foreach ($rules as $regex => $rule) {
                $value = trim((string) ($rule['value'] ?? ''));
                if ($value === '' || preg_match($regex, $label) !== 1) {
                    continue;
                }
                self::setLabelled($field, $value, ! empty($rule['complex']));
                break;
            }
        }
    }

    private static function setLabelled(\DOMElement $field, string $value, bool $allowComplex): void
    {
        $type = strtolower((string) $field->getAttribute('type'));
        if ($type === 'complex') {
            if (! $allowComplex) {
                return;
            }
            if (self::setFieldValue($field, $value)) {
                return;
            }
            $xp = new \DOMXPath($field->ownerDocument);
            $first = null;
            foreach ($xp->query('./fields/field | ./complex-value/field', $field) as $sub) {
                if ($sub instanceof \DOMElement && in_array(strtolower((string) $sub->getAttribute('type')), ['input', 'singlecheck'], true)) {
                    $first = $sub;
                    break;
                }
            }
            if (! $first instanceof \DOMElement) {
                return;
            }
            $text = strtolower((string) $first->getAttribute('type')) === 'singlecheck' ? (self::optionValue($first, $value) ?? $value) : $value;
            foreach (iterator_to_array($field->childNodes) as $child) {
                if ($child instanceof \DOMElement && in_array($child->nodeName, ['value', 'values', 'complex-values', 'complex-value', 'fields'], true)) {
                    $field->removeChild($child);
                }
            }
            $doc = $field->ownerDocument;
            $complex = $doc->createElement('complex-value');
            $slot = $doc->createElement('field');
            $slot->setAttribute('id', (string) $first->getAttribute('id'));
            $slot->setAttribute('type', (string) $first->getAttribute('type'));
            $slotValue = $doc->createElement('value');
            $slotValue->appendChild($doc->createTextNode($text));
            $slot->appendChild($slotValue);
            $complex->appendChild($slot);
            $field->appendChild($complex);

            return;
        }
        self::setFieldValue($field, $value);
    }

    /**
     * Required fields (top level, text or pick-list) that are still blank: what Alibaba will want filled.
     *
     * @return list<array{id: string, name: string, type: string, options: list<array{value: string, label: string}>}>
     */
    public static function requiredBlankFields(string $xml): array
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML(trim($xml));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return [];
        }
        $xp = new \DOMXPath($dom);
        $out = [];
        foreach ($xp->query('/itemSchema/field') as $field) {
            if (! $field instanceof \DOMElement) {
                continue;
            }
            $type = strtolower((string) $field->getAttribute('type'));
            $id = (string) $field->getAttribute('id');
            if ($id === '' || ! in_array($type, ['input', 'singlecheck', 'multicheck', 'multiinput'], true) || self::fieldHasValue($field)) {
                continue;
            }
            if ($xp->query('./rules/rule[@name="requiredRule"][@value="true"]', $field)->length === 0
                || $xp->query('./rules/rule[@name="disableRule"][@value="true"]', $field)->length > 0
                || $xp->query('./rules/rule[@name="readOnlyRule"][@value="true"]', $field)->length > 0) {
                continue;
            }
            $info = self::fieldInfo($xml, $id);
            $out[] = [
                'id' => $id,
                'name' => (string) ($info['name'] ?? '') !== '' ? (string) $info['name'] : $id,
                'type' => $type,
                'options' => (array) ($info['options'] ?? []),
            ];
            if (count($out) >= 15) {
                break;
            }
        }

        return $out;
    }

    /** One line per top level field (id, label, type, required, number of choices), for the log. */
    public static function formOutline(string $xml): string
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML(trim($xml));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return '';
        }
        $xp = new \DOMXPath($dom);
        $lines = [];
        foreach ($xp->query('/itemSchema/field') as $field) {
            if (! $field instanceof \DOMElement) {
                continue;
            }
            $req = $xp->query('./rules/rule[@name="requiredRule"][@value="true"]', $field)->length > 0 ? '*' : '';
            $subs = [];
            foreach ($xp->query('./fields/field | ./complex-value/field', $field) as $sub) {
                $subs[] = $sub->getAttribute('id');
            }
            $lines[] = $field->getAttribute('id').' | '.$field->getAttribute('name').$req.' | '.$field->getAttribute('type')
                .' | opts='.$field->getElementsByTagName('option')->length.($subs !== [] ? ' | subs='.implode(',', array_slice($subs, 0, 8)) : '')
                .(self::fieldHasValue($field) ? ' | has value' : '');
        }

        return implode("\n", $lines);
    }

    /** The fields Alibaba names as missing in an add error: id => its label in the error. */
    public static function missingFieldsFromError(string $message): array
    {
        $out = [];
        if (preg_match_all('/isv\.missing-parameter:([A-Za-z0-9_]+):([^;:]*)/u', $message, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $out[$hit[1]] ??= trim($hit[2]);
            }
        }

        return $out;
    }

    /**
     * What the form says about one field: type, name and the choices of a pick-list.
     *
     * @return array{type: string, name: string, options: list<array{value: string, label: string}>}|null
     */
    public static function fieldInfo(string $xml, string $id): ?array
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $id) !== 1) {
            return null;
        }
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML(trim($xml));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            return null;
        }
        $field = (new \DOMXPath($dom))->query('//field[@id="'.$id.'"]')->item(0);
        if (! $field instanceof \DOMElement) {
            return null;
        }
        $options = [];
        foreach ($field->getElementsByTagName('option') as $option) {
            $value = trim((string) $option->getAttribute('value'));
            $label = trim((string) ($option->getAttribute('displayName') ?: $option->getAttribute('display-name') ?: $option->getAttribute('name') ?: $value));
            if ($value !== '') {
                $options[] = ['value' => $value, 'label' => $label !== '' ? $label : $value];
            }
        }

        return [
            'type' => strtolower((string) $field->getAttribute('type')),
            'name' => trim((string) ($field->getAttribute('name') ?: $field->getAttribute('title'))),
            'options' => $options,
        ];
    }

    private static function fieldHasValue(\DOMElement $field): bool
    {
        foreach ($field->childNodes as $child) {
            if (! $child instanceof \DOMElement) {
                continue;
            }
            if (in_array($child->nodeName, ['complex-values', 'complex-value'], true)) {
                return true;
            }
            if (in_array($child->nodeName, ['value', 'values'], true) && trim($child->textContent) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Put a text into a simple field (input, multi input, pick-list). Pick-list answers may be the option's label.
     * Returns false for a field of another kind (a group of fields, a label).
     */
    public static function setFieldValue(\DOMElement $field, string $text): bool
    {
        $type = strtolower((string) $field->getAttribute('type'));
        if ($type === 'complex') {
            return self::fillInputGroup($field, $text);
        }
        if (! in_array($type, ['input', 'textarea', 'richtext', 'multiinput', 'singlecheck', 'multicheck'], true)) {
            return false;
        }
        $multi = in_array($type, ['multiinput', 'multicheck'], true);
        $parts = $multi
            ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $text) ?: [])))
            : [trim($text)];
        if ($parts === [] || $parts[0] === '') {
            return false;
        }
        if (in_array($type, ['singlecheck', 'multicheck'], true)) {
            $mapped = [];
            foreach ($parts as $part) {
                $mapped[] = self::optionValue($field, $part) ?? $part;
            }
            $parts = $mapped;
        }
        foreach (iterator_to_array($field->childNodes) as $child) {
            if ($child instanceof \DOMElement && in_array($child->nodeName, ['value', 'values', 'complex-values', 'complex-value'], true)) {
                $field->removeChild($child);
            }
        }
        $doc = $field->ownerDocument;
        if ($multi) {
            $values = $doc->createElement('values');
            foreach ($parts as $part) {
                $value = $doc->createElement('value');
                $value->appendChild($doc->createTextNode($part));
                $values->appendChild($value);
            }
            $field->appendChild($values);
        } else {
            $value = $doc->createElement('value');
            $value->appendChild($doc->createTextNode($parts[0]));
            $field->appendChild($value);
        }

        return true;
    }

    /**
     * A group made only of text slots (keywords: productKeywords_0, productKeywords_1 ...): one entry per slot.
     * Returns false for a group with other kinds of fields.
     */
    private static function fillInputGroup(\DOMElement $field, string $text): bool
    {
        $xp = new \DOMXPath($field->ownerDocument);
        $subs = [];
        foreach ($xp->query('./fields/field | ./complex-value/field', $field) as $sub) {
            if (strtolower((string) $sub->getAttribute('type')) !== 'input') {
                return false;
            }
            $subs[(string) $sub->getAttribute('id')] ??= (string) $sub->getAttribute('id');
        }
        $parts = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $text) ?: [])));
        if ($subs === [] || $parts === []) {
            return false;
        }
        foreach (iterator_to_array($field->childNodes) as $child) {
            if ($child instanceof \DOMElement && in_array($child->nodeName, ['value', 'values', 'complex-values', 'complex-value', 'fields'], true)) {
                $field->removeChild($child);
            }
        }
        $doc = $field->ownerDocument;
        $complex = $doc->createElement('complex-value');
        $i = 0;
        foreach ($subs as $subId) {
            if (! isset($parts[$i])) {
                break;
            }
            $child = $doc->createElement('field');
            $child->setAttribute('id', $subId);
            $child->setAttribute('type', 'input');
            $value = $doc->createElement('value');
            $value->appendChild($doc->createTextNode($parts[$i]));
            $child->appendChild($value);
            $complex->appendChild($child);
            $i++;
        }
        $field->appendChild($complex);

        return true;
    }

    /** The value of the option a typed word / label stands for, or null. */
    private static function optionValue(\DOMElement $field, string $word): ?string
    {
        $word = strtolower(trim($word));
        $options = [];
        foreach ($field->getElementsByTagName('option') as $option) {
            $options[] = [
                'value' => (string) $option->getAttribute('value'),
                'label' => strtolower((string) ($option->getAttribute('displayName') ?: $option->getAttribute('display-name') ?: $option->getAttribute('name'))),
            ];
        }
        foreach ($options as $o) {
            if (strtolower($o['value']) === $word || $o['label'] === $word) {
                return $o['value'];
            }
        }
        foreach ($options as $o) {
            if ($word !== '' && ($o['label'] !== '' && str_contains($o['label'], $word))) {
                return $o['value'];
            }
        }

        return null;
    }

    /** Keywords for a product from its title: short phrases from the first words. */
    public static function keywordsFromTitle(string $title): array
    {
        $words = preg_split('/[^\p{L}\p{N}\-]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $skip = ['for', 'and', 'the', 'with', 'from', 'core', 'pack', 'new'];
        $clean = array_values(array_filter($words, static fn ($w) => mb_strlen($w) > 2 && ! in_array($w, $skip, true) && ! ctype_digit($w)));
        $phrases = [
            implode(' ', array_slice($clean, 0, 3)),
            implode(' ', array_slice($clean, 1, 2)),
            implode(' ', array_slice($clean, 0, 2)),
        ];

        return array_values(array_unique(array_filter($phrases, static fn ($p) => $p !== '')));
    }

    /** Required fields of a blank category form that the title / SKU answers: keywords, price unit. */
    private static function autoFill(\DOMXPath $xp, string $title): void
    {
        foreach ($xp->query('//field[@id="productKeywords"]') as $field) {
            if ($field instanceof \DOMElement && ! self::fieldHasValue($field)) {
                self::setFieldValue($field, implode("\n", self::keywordsFromTitle($title)));
            }
        }
        foreach ($xp->query('//field[@id="priceUnit"]') as $field) {
            if ($field instanceof \DOMElement && ! self::fieldHasValue($field)) {
                self::setFieldValue($field, 'piece');
            }
        }
    }

    /** Field ids (lower case, no _ or -) Alibaba uses for the listing title. */
    public const TITLE_IDS = ['producttitle', 'subject', 'title', 'productname'];

    /** Field ids (lower case, no _ or -) Alibaba uses for the listing description. */
    public const DESCRIPTION_IDS = ['description', 'productdescription', 'detaildescription', 'detail', 'richtextdescription'];

    public const MAIN_IMAGE_IDS = ['mainimage', 'mainimages', 'mainpicture', 'mainpictures', 'productimage', 'productimages', 'images', 'scimages'];

    /**
     * Incremental schema XML that sets one text field (title or description) of an existing listing.
     * The field is found in the listing's own schema, so each listing keeps its layout.
     *
     * @param  list<string>  $ids  normalized candidate field ids
     * @return array{xml?: string, error?: string, field?: string}
     */
    public static function textFieldUpdateXml(string $schemaXml, array $ids, string $text, ?string $fuzzy, string $what): array
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML(trim($schemaXml));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded || $dom->documentElement === null) {
            return ['error' => 'Alibaba returned a product schema that could not be read.'];
        }

        $xp = new \DOMXPath($dom);
        $target = self::findTextField($xp, $ids, $fuzzy);
        if (! $target instanceof \DOMElement) {
            return ['error' => 'This Alibaba listing has no '.$what.' field in its product schema, so the '.$what.' cannot be pushed.'];
        }

        $out = new \DOMDocument();
        $root = $out->createElement('itemSchema');
        $out->appendChild($root);
        $field = $out->createElement('field');
        $field->setAttribute('id', (string) $target->getAttribute('id'));
        $field->setAttribute('type', (string) $target->getAttribute('type'));
        $value = $out->createElement('value');
        // A title is sent as typed (it may hold < or &); only a description is converted to the field's text format.
        $value->appendChild($out->createTextNode($what === 'description' ? self::textFor($target, $text) : trim($text)));
        $field->appendChild($value);
        $root->appendChild($field);
        $xml = $out->saveXML($root);

        return is_string($xml) && $xml !== ''
            ? ['xml' => $xml, 'field' => (string) $target->getAttribute('id')]
            : ['error' => 'Could not build the Alibaba '.$what.' update.'];
    }

    private static function normalizedId(\DOMElement $field): string
    {
        return strtolower(str_replace(['_', '-'], '', (string) $field->getAttribute('id')));
    }

    /**
     * @param  list<string>  $ids
     */
    private static function findFieldById(\DOMXPath $xp, array $ids): ?\DOMElement
    {
        foreach ($xp->query('//field') as $field) {
            if ($field instanceof \DOMElement && in_array(self::normalizedId($field), $ids, true)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * A single-value text field: an exact id first, then (optionally) a field whose id matches the pattern.
     *
     * @param  list<string>  $ids
     */
    private static function findTextField(\DOMXPath $xp, array $ids, ?string $fuzzy): ?\DOMElement
    {
        $isText = static fn (\DOMElement $f): bool => in_array(strtolower((string) $f->getAttribute('type')), ['input', 'richtext', 'textarea'], true);
        foreach ($ids as $id) {
            foreach ($xp->query('//field') as $field) {
                if ($field instanceof \DOMElement && self::normalizedId($field) === $id && $isText($field)) {
                    return $field;
                }
            }
        }
        if ($fuzzy !== null) {
            foreach ($xp->query('//field') as $field) {
                if (! $field instanceof \DOMElement || ! $isText($field)) {
                    continue;
                }
                $id = self::normalizedId($field);
                if (preg_match($fuzzy, $id) === 1 && preg_match('/image|picture|video|photo|url|link/', $id) !== 1) {
                    return $field;
                }
            }
        }

        return null;
    }

    /** HTML for a rich text field, plain text for a plain one. */
    private static function textFor(\DOMElement $field, string $text): string
    {
        $type = strtolower((string) $field->getAttribute('type'));
        $isRich = $type === 'richtext' || str_contains(strtolower((string) $field->getAttribute('id')), 'rich');
        $text = trim($text);
        if ($isRich) {
            return preg_match('#</?(p|br|ul|ol|li|div|h[1-6]|strong|b|em|span|table)\b#i', $text) === 1
                ? $text
                : nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
        }

        $plain = preg_replace('#<\s*br\s*/?>|</\s*(p|div|li|h[1-6])\s*>#i', "\n", $text) ?? $text;
        $plain = html_entity_decode(strip_tags($plain), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $plain) ?? $plain);
    }

    private static function setFieldText(\DOMElement $field, string $text): void
    {
        $values = $field->getElementsByTagName('value');
        if ($values->length > 0) {
            self::setText($values->item(0), self::textFor($field, $text));

            return;
        }
        $value = $field->ownerDocument->createElement('value');
        self::setText($value, self::textFor($field, $text));
        $field->appendChild($value);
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
        if ($found !== '') {
            return $found;
        }

        // schema/add answers {"result":{"success":true,"data":<new product id>}}.
        $walkResult = function (mixed $node) use (&$walkResult, &$found): void {
            if ($found !== '' || ! is_array($node)) {
                return;
            }
            if (! empty($node['success']) && isset($node['data']) && is_scalar($node['data']) && preg_match('/^\d{8,20}$/', trim((string) $node['data'])) === 1) {
                $found = trim((string) $node['data']);

                return;
            }
            foreach ($node as $child) {
                $walkResult($child);
            }
        };
        $walkResult($payload);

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
    private static function imageFieldNode(\DOMDocument $out, \DOMXPath $xp, \DOMElement $field, array $urls, array $assets = []): ?\DOMElement
    {
        $type = strtolower((string) $field->getAttribute('type'));
        $node = $out->createElement('field');
        $node->setAttribute('id', (string) $field->getAttribute('id'));
        $node->setAttribute('type', (string) $field->getAttribute('type'));

        // Photos already uploaded to Alibaba's photo bank (file id + url): a group that has a file id slot takes those.
        if ($assets !== [] && in_array($type, ['complex', 'multicomplex'], true)) {
            $byAsset = self::assetFieldNode($out, $xp, $field, $assets);
            if ($byAsset !== null) {
                return $byAsset;
            }
        }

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
        $remainingAssets = $assets;
        $placed = 0;
        foreach ($subFields as $sub) {
            $subType = strtolower((string) $sub->getAttribute('type'));
            $subId = (string) $sub->getAttribute('id');
            if (preg_match('/alt|text|name|count|size|title|desc/i', $subId) === 1) {
                continue;
            }
            if ($subType === 'multiinput') {
                $child = self::imageFieldNode($out, $xp, $sub, $remaining, $assets);
                $remaining = [];
            } elseif ($subType === 'multicomplex' || $subType === 'complex') {
                $child = self::imageFieldNode($out, $xp, $sub, $remaining, $assets);
                $remaining = [];
            } elseif ($subType === 'input') {
                $child = $out->createElement('field');
                $child->setAttribute('id', $subId);
                $child->setAttribute('type', 'input');
                // Alibaba wants each photo slot as <value fileId="photo bank id">photo bank url</value>.
                $asset = $assets !== [] ? array_shift($remainingAssets) : null;
                if ($assets !== [] && $asset === null) {
                    continue;
                }
                $next = $asset !== null ? (string) ($asset['url'] ?? '') : array_shift($remaining);
                if ($next !== null && $next !== '') {
                    $value = $out->createElement('value');
                    if ($asset !== null) {
                        $value->setAttribute('fileId', (string) ($asset['file_id'] ?? ''));
                    }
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

    /**
     * A complex / multi complex image field filled from uploaded photos: the slot named like "fileId" takes the
     * photo's file id, the slot named like "url" its link. Null when the group has no file id slot.
     *
     * @param  list<array{file_id: string, url: string}>  $assets
     */
    private static function assetFieldNode(\DOMDocument $out, \DOMXPath $xp, \DOMElement $field, array $assets): ?\DOMElement
    {
        $type = strtolower((string) $field->getAttribute('type'));
        $subs = [];
        $seen = [];
        foreach ($xp->query('./fields/field | ./complex-value/field | ./complex-values/complex-value/field', $field) as $sub) {
            $subId = (string) $sub->getAttribute('id');
            if ($subId === '' || isset($seen[$subId])) {
                continue;
            }
            $seen[$subId] = true;
            $subs[] = $sub;
        }
        $hasFileId = false;
        foreach ($subs as $sub) {
            if (preg_match('/file.?id/i', (string) $sub->getAttribute('id')) === 1) {
                $hasFileId = true;
            }
        }
        if (! $hasFileId) {
            return null;
        }

        $make = static function (array $asset) use ($out, $subs): ?\DOMElement {
            $complex = $out->createElement('complex-value');
            foreach ($subs as $sub) {
                $subId = (string) $sub->getAttribute('id');
                $subType = strtolower((string) $sub->getAttribute('type'));
                if (in_array($subType, ['complex', 'multicomplex', 'singlecheck', 'multicheck', 'multiinput'], true)) {
                    continue;
                }
                if (preg_match('/file.?id/i', $subId) === 1) {
                    $val = (string) ($asset['file_id'] ?? '');
                } elseif (preg_match('/url|link|path/i', $subId) === 1) {
                    $val = (string) ($asset['url'] ?? '');
                } else {
                    continue;
                }
                if ($val === '') {
                    continue;
                }
                $child = $out->createElement('field');
                $child->setAttribute('id', $subId);
                $child->setAttribute('type', $subType !== '' ? $subType : 'input');
                $value = $out->createElement('value');
                $value->appendChild($out->createTextNode($val));
                $child->appendChild($value);
                $complex->appendChild($child);
            }

            return $complex->hasChildNodes() ? $complex : null;
        };

        $node = $out->createElement('field');
        $node->setAttribute('id', (string) $field->getAttribute('id'));
        $node->setAttribute('type', (string) $field->getAttribute('type'));
        if ($type === 'multicomplex') {
            $list = $out->createElement('complex-values');
            foreach ($assets as $asset) {
                $one = $make($asset);
                if ($one !== null) {
                    $list->appendChild($one);
                }
            }
            if (! $list->hasChildNodes()) {
                return null;
            }
            $node->appendChild($list);

            return $node;
        }
        $one = $make($assets[0]);
        if ($one === null) {
            return null;
        }
        $node->appendChild($one);

        return $node;
    }

    /** One line about a field's layout (type and the ids inside), for error messages. */
    public static function fieldOutline(string $xml, string $id): string
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML(trim($xml));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded || preg_match('/^[A-Za-z0-9_]+$/', $id) !== 1) {
            return '';
        }
        $field = (new \DOMXPath($dom))->query('//field[@id="'.$id.'"]')->item(0);
        if (! $field instanceof \DOMElement) {
            return '';
        }
        $parts = [];
        foreach ($field->getElementsByTagName('field') as $sub) {
            $parts[] = $sub->getAttribute('id').'('.$sub->getAttribute('type').')';
        }

        return $id.' is '.$field->getAttribute('type').($parts !== [] ? ' with '.implode(', ', array_slice($parts, 0, 12)) : '');
    }

    private static function setText(\DOMNode $node, string $text): void
    {
        while ($node->firstChild) {
            $node->removeChild($node->firstChild);
        }
        $node->appendChild($node->ownerDocument->createTextNode($text));
    }
}
