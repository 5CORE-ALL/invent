<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Latest stored SerpApi Amazon payload for an LMP competitor ASIN,
 * flattened into the same column names as /serp-api-amz-raw-data.
 */
class AmazonSerpRawLookup
{
    private const TABLE = 'serp_api_raw_responses';

    /**
     * @param  list<string>  $asins
     * @return array<string, array<string, mixed>>
     */
    public function forAsins(array $asins): array
    {
        $wanted = [];
        foreach ($asins as $asin) {
            $asin = strtoupper(trim((string) $asin));
            if ($asin !== '') {
                $wanted[$asin] = true;
            }
        }
        $asins = array_keys($wanted);
        if ($asins === [] || ! Schema::hasTable(self::TABLE)) {
            return [];
        }

        $found = $this->productRows($asins);
        $missing = array_values(array_filter($asins, fn ($asin) => ! isset($found[$asin])));
        if ($missing !== []) {
            foreach ($this->searchRows($missing) as $asin => $payload) {
                $found[$asin] = $payload;
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $asins
     * @return array<string, array<string, mixed>>
     */
    private function productRows(array $asins): array
    {
        $rows = DB::table(self::TABLE)
            ->where('marketplace', 'amazon_product')
            ->whereIn('search_query', $asins)
            ->orderByDesc('id')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $asin = strtoupper(trim((string) $row->search_query));
            if ($asin === '' || isset($out[$asin])) {
                continue;
            }
            $out[$asin] = $this->present((array) $row, $this->decodeJson($row->raw_body ?? null));
        }

        return $out;
    }

    /**
     * @param  list<string>  $asins
     * @return array<string, array<string, mixed>>
     */
    private function searchRows(array $asins): array
    {
        $query = DB::table(self::TABLE)
            ->where('marketplace', 'amazon')
            ->where(function ($w) use ($asins) {
                foreach ($asins as $asin) {
                    $w->orWhere('raw_body', 'like', '%'.$asin.'%');
                }
            })
            ->orderByDesc('id')
            ->limit(80);

        $need = array_fill_keys($asins, true);
        $out = [];
        foreach ($query->get() as $row) {
            if ($need === []) {
                break;
            }
            $body = $this->decodeJson($row->raw_body ?? null);
            if (! is_array($body)) {
                continue;
            }
            foreach (array_keys($need) as $asin) {
                $item = $this->findAsinResult($body, $asin);
                if ($item === null) {
                    continue;
                }
                $payload = $body;
                $payload['lmp_result'] = $item;
                $out[$asin] = $this->present((array) $row, $payload);
                unset($need[$asin]);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null
     */
    private function findAsinResult(array $body, string $asin): ?array
    {
        foreach (['organic_results', 'featured_products'] as $key) {
            $list = $body[$key] ?? null;
            if (! is_array($list)) {
                continue;
            }
            foreach ($list as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (strtoupper((string) ($item['asin'] ?? '')) === $asin) {
                    return $item;
                }
                foreach (($item['products'] ?? []) as $product) {
                    if (is_array($product) && strtoupper((string) ($product['asin'] ?? '')) === $asin) {
                        return $product;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function present(array $row, mixed $body): array
    {
        $out = [
            'serp.id' => $row['id'] ?? null,
            'serp.search_query' => $row['search_query'] ?? null,
            'serp.page' => $row['page'] ?? null,
            'serp.marketplace' => $row['marketplace'] ?? null,
            'serp.http_status' => $row['http_status'] ?? null,
            'serp.success' => isset($row['success']) ? (((int) $row['success'] === 1) ? 'true' : 'false') : null,
            'serp.created_at' => isset($row['created_at']) ? (string) $row['created_at'] : null,
            'serp.updated_at' => isset($row['updated_at']) ? (string) $row['updated_at'] : null,
            'serp.request_params' => $this->stringify($row['request_params'] ?? null),
            'serp.raw_body' => $this->stringify($row['raw_body'] ?? null),
        ];

        $params = $this->decodeJson($row['request_params'] ?? null);
        if (is_array($params)) {
            foreach ($this->flatten($this->redact($params), 'params') as $name => $value) {
                $out[$name] = $value;
            }
        }

        if (is_array($body)) {
            foreach ($this->flatten($this->redact($body), 'api') as $name => $value) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function flatten(array $data, string $prefix = ''): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                if ($value === []) {
                    $out[$name] = null;
                } elseif (! array_is_list($value)) {
                    $out += $this->flatten($value, $name);
                } elseif ($this->isScalarList($value)) {
                    $out[$name] = implode(', ', array_map(static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v, $value));
                } else {
                    $out[$name] = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            } elseif (is_bool($value)) {
                $out[$name] = $value ? 'true' : 'false';
            } else {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    private function isScalarList(array $list): bool
    {
        foreach ($list as $v) {
            if (! is_scalar($v) && $v !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function redact(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && strcasecmp($key, 'api_key') === 0) {
                $out[$key] = '(hidden)';
                continue;
            }
            $out[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $out;
    }

    private function stringify(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: null;
        }

        return (string) $value;
    }

    private function decodeJson(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value;
        }
        for ($i = 0; $i < 3 && is_string($value) && $value !== ''; $i++) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return null;
            }
            $value = $decoded;
        }

        return $value;
    }
}
