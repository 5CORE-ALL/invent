<?php

namespace App\Services\MarketplaceManager\Concerns;

use App\Models\ProductMaster;
use Illuminate\Support\Facades\Log;

/**
 * Temu publish: required category attributes that have no data for the SKU are not guessed. They are collected here, with
 * the options Temu allows, so the page can ask the user to pick / type them. The answers are kept on the SKU in Product
 * Master (Values.temu_attributes) and read back as explicit answers on the next publish.
 *
 * Used by Temu2ListingPublishService (also Temu 1) and Temu3ListingPublishService.
 */
trait TemuAttributePrompts
{
    /** @var array<string, array<string, mixed>> attribute name => prompt */
    private array $attributePrompts = [];

    /** @var array<string, string> normalised attribute name => the value the user chose for this SKU */
    private array $explicitAttributeAnswers = [];

    /**
     * @param  array<string, mixed>  $prop
     * @param  mixed  $values  the options Temu lists for the attribute
     */
    private function recordAttributePrompt(array $prop, string $name, mixed $values, ?int $parentVid): void
    {
        if ($name === '' || isset($this->attributePrompts[$name])) {
            return;
        }
        $options = [];
        if (is_array($values)) {
            foreach ($values as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $label = trim((string) ($row['value'] ?? $row['specName'] ?? $row['name'] ?? $row['attributeValue'] ?? ''));
                if ($label === '') {
                    continue;
                }
                $parentVids = array_map('intval', $row['parentVids'] ?? []);
                if ($parentVids !== [] && $parentVid !== null && ! in_array($parentVid, $parentVids, true)) {
                    continue;
                }
                $options[$label] = true;
            }
        }
        $unit = '';
        $units = $prop['valueUnitList'] ?? $prop['attributeValueUnitList'] ?? [];
        if (is_array($units) && is_array($units[0] ?? null)) {
            $unit = trim((string) ($units[0]['valueUnit'] ?? $units[0]['unitName'] ?? $units[0]['name'] ?? ''));
        }
        $this->attributePrompts[$name] = [
            'name' => $name,
            'control' => $options !== [] ? 'select' : 'text',
            'options' => array_slice(array_keys($options), 0, 200),
            'sensitive' => $this->isSensitiveAttribute($name),
            'unit' => $unit,
        ];
    }

    /**
     * What the page needs to ask the user before this SKU can be published.
     *
     * @return list<array<string, mixed>>
     */
    private function attributePromptsFor(string $sku): array
    {
        $out = [];
        foreach ($this->attributePrompts as $prompt) {
            $out[] = ['sku' => $sku] + $prompt;
        }

        return $out;
    }

    /** The answers saved for this SKU (Product Master, Values.temu_attributes). */
    private function loadExplicitAttributeAnswers(ProductMaster $product): void
    {
        $this->explicitAttributeAnswers = [];
        try {
            $values = is_array($product->Values) ? $product->Values : [];
            $saved = $values['temu_attributes'] ?? [];
            if (! is_array($saved)) {
                return;
            }
            foreach ($saved as $name => $value) {
                if (is_string($name) && is_scalar($value) && trim((string) $value) !== '') {
                    $this->explicitAttributeAnswers[$this->normAttr($name)] = trim((string) $value);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Temu publish: could not read saved attribute answers', ['error' => $e->getMessage()]);
        }
    }

    private function explicitAnswerFor(string $attributeName): ?string
    {
        return $this->explicitAttributeAnswers[$this->normAttr($attributeName)] ?? null;
    }
}
