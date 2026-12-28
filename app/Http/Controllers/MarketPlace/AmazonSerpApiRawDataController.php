<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Raw Data SERP API AMZ — stored SerpApi Amazon responses, every API field as a column.
 */
class AmazonSerpApiRawDataController extends Controller
{
    private const TABLE = 'serp_api_raw_responses';

    private const PREVIEW_CHARS = 160;

    private const MAX_PAGE_SIZE = 200;

    private const COLUMN_SAMPLE_ROWS = 40;

    /** @var list<string> */
    private const MARKETPLACES = ['amazon', 'amazon_product'];

    public function index()
    {
        return view('market-places.amazon_serp_api_raw_data', [
            'sources' => $this->sources(),
            'tableExists' => Schema::hasTable(self::TABLE),
        ]);
    }

    public function columns(Request $request): JsonResponse
    {
        $source = $this->resolveSource($request);
        abort_unless(Schema::hasTable(self::TABLE), 404, 'Table '.self::TABLE.' does not exist on this environment.');

        return response()->json([
            'source' => $source,
            'columns' => $this->buildColumns($source),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $source = $this->resolveSource($request);
        abort_unless(Schema::hasTable(self::TABLE), 404, 'Table '.self::TABLE.' does not exist on this environment.');

        $size = max(1, min(self::MAX_PAGE_SIZE, (int) $request->query('size', 50)));
        $page = max(1, (int) $request->query('page', 1));

        $query = $this->baseQuery($source);

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('search_query', 'like', $like)
                    ->orWhere('marketplace', 'like', $like);
            });
        }

        $sortable = [
            'id' => true,
            'search_query' => true,
            'page' => true,
            'marketplace' => true,
            'http_status' => true,
            'success' => true,
            'created_at' => true,
            'updated_at' => true,
        ];

        foreach ((array) $request->query('filter', []) as $f) {
            $field = (string) ($f['field'] ?? '');
            $value = trim((string) ($f['value'] ?? ''));
            if ($value === '' || ! isset($sortable[$field])) {
                continue;
            }
            $query->where($field, 'like', '%'.addcslashes($value, '%_\\').'%');
        }

        $total = (clone $query)->count();

        $sorted = false;
        foreach ((array) $request->query('sort', []) as $s) {
            $field = (string) ($s['field'] ?? '');
            if (! isset($sortable[$field])) {
                continue;
            }
            $query->orderBy($field, strtolower((string) ($s['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc');
            $sorted = true;
        }
        if (! $sorted) {
            $query->orderByDesc('id');
        }

        $rows = [];
        foreach ($query->forPage($page, $size)->get() as $row) {
            $rows[] = $this->presentRow((array) $row);
        }

        return response()->json([
            'last_page' => max(1, (int) ceil($total / $size)),
            'last_row' => $total,
            'total' => $total,
            'data' => $rows,
        ]);
    }

    public function cell(Request $request): JsonResponse
    {
        abort_unless(Schema::hasTable(self::TABLE), 404);

        $id = (int) $request->query('id');
        $column = (string) $request->query('column', '');
        $row = DB::table(self::TABLE)->where('id', $id)->first();
        abort_unless($row, 404);

        $known = $column === 'raw_body'
            || $column === 'request_params'
            || str_starts_with($column, 'params.')
            || str_starts_with($column, 'api.')
            || in_array($column, ['id', 'search_query', 'page', 'marketplace', 'http_status', 'success', 'created_at', 'updated_at'], true);
        abort_unless($known, 404, 'Unknown column.');

        $value = $this->cellValue((array) $row, $column);

        $pretty = null;
        if (is_array($value)) {
            $pretty = json_encode($this->redact($value), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } elseif (is_string($value) && $value !== '') {
            $decoded = $this->decodeJson($value);
            if (is_array($decoded)) {
                $pretty = json_encode($this->redact($decoded), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }

        return response()->json([
            'column' => $column,
            'value' => $pretty ?? (is_scalar($value) || $value === null ? (string) $value : json_encode($value)),
            'is_json' => $pretty !== null,
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sources(): array
    {
        return [
            'product' => [
                'label' => 'Product (amazon_product)',
                'api' => 'SerpApi engine=amazon_product — stored raw_body, every field flattened',
                'marketplace' => 'amazon_product',
            ],
            'search' => [
                'label' => 'Search (amazon)',
                'api' => 'SerpApi engine=amazon — stored raw_body, every field flattened',
                'marketplace' => 'amazon',
            ],
            'all' => [
                'label' => 'All AMZ',
                'api' => 'serp_api_raw_responses for amazon and amazon_product',
                'marketplace' => null,
            ],
        ];
    }

    private function resolveSource(Request $request): string
    {
        $source = (string) $request->query('source', 'product');
        abort_unless(isset($this->sources()[$source]), 404, 'Unknown source.');

        return $source;
    }

    private function baseQuery(string $source)
    {
        $query = DB::table(self::TABLE)->whereIn('marketplace', self::MARKETPLACES);
        $marketplace = $this->sources()[$source]['marketplace'];
        if ($marketplace !== null) {
            $query->where('marketplace', $marketplace);
        }

        return $query;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildColumns(string $source): array
    {
        $out = [];
        foreach (['id', 'search_query', 'page', 'marketplace', 'http_status', 'success', 'created_at', 'updated_at'] as $name) {
            $out[] = [
                'name' => $name,
                'type' => 'db',
                'long' => false,
                'kind' => 'db',
                'sortable' => true,
            ];
        }

        $out[] = [
            'name' => 'request_params',
            'type' => 'json',
            'long' => true,
            'kind' => 'db',
            'sortable' => false,
        ];
        $out[] = [
            'name' => 'raw_body',
            'type' => 'longtext',
            'long' => true,
            'kind' => 'db',
            'sortable' => false,
        ];

        foreach ($this->discoverApiFields($source) as $name => $isJson) {
            $out[] = [
                'name' => $name,
                'type' => 'api',
                'long' => $isJson,
                'kind' => 'api',
                'sortable' => false,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, bool>
     */
    private function discoverApiFields(string $source): array
    {
        return Cache::remember('serp_amz_raw_cols:'.$source, now()->addMinutes(10), function () use ($source) {
            $rows = $this->baseQuery($source)
                ->orderByDesc('id')
                ->limit(self::COLUMN_SAMPLE_ROWS)
                ->get(['request_params', 'raw_body']);

            $fields = [];
            foreach ($rows as $row) {
                foreach ($this->flattenStored((array) $row) as $name => $value) {
                    $fields[$name] = ($fields[$name] ?? false) || $this->looksLikeJson($value);
                }
            }

            ksort($fields);

            return $fields;
        });
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function presentRow(array $row): array
    {
        $out = [
            'id' => $row['id'] ?? null,
            'search_query' => $row['search_query'] ?? null,
            'page' => $row['page'] ?? null,
            'marketplace' => $row['marketplace'] ?? null,
            'http_status' => $row['http_status'] ?? null,
            'success' => isset($row['success']) ? ((int) $row['success'] === 1 ? 'true' : 'false') : null,
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];

        foreach (['request_params', 'raw_body'] as $col) {
            $full = $row[$col] ?? null;
            $text = $full === null ? null : (is_string($full) ? $full : json_encode($full));
            $out[$col.'__len'] = $text === null ? 0 : mb_strlen($text);
            $out[$col] = $text === null ? null : mb_substr($text, 0, self::PREVIEW_CHARS);
        }

        foreach ($this->flattenStored($row) as $name => $value) {
            if (is_string($value) && mb_strlen($value) > self::PREVIEW_CHARS) {
                $out[$name.'__len'] = mb_strlen($value);
                $out[$name] = mb_substr($value, 0, self::PREVIEW_CHARS);
            } else {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function flattenStored(array $row): array
    {
        $out = [];

        $params = $this->decodeJson($row['request_params'] ?? null);
        if (is_array($params)) {
            foreach ($this->flatten($this->redact($params), 'params') as $name => $value) {
                $out[$name] = $value;
            }
        }

        $body = $this->decodeJson($row['raw_body'] ?? null);
        if (is_array($body)) {
            foreach ($this->flatten($this->redact($body), 'api') as $name => $value) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function cellValue(array $row, string $column): mixed
    {
        if ($column === 'raw_body' || $column === 'request_params') {
            return $row[$column] ?? null;
        }

        if (str_starts_with($column, 'params.')) {
            $decoded = $this->decodeJson($row['request_params'] ?? null);

            return is_array($decoded) ? $this->valueAtPath($this->redact($decoded), substr($column, 7)) : null;
        }

        if (str_starts_with($column, 'api.')) {
            $decoded = $this->decodeJson($row['raw_body'] ?? null);

            return is_array($decoded) ? $this->valueAtPath($this->redact($decoded), substr($column, 4)) : null;
        }

        return array_key_exists($column, $row) ? $row[$column] : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function valueAtPath(array $data, string $path): mixed
    {
        $cursor = $data;
        foreach (explode('.', $path) as $part) {
            if (! is_array($cursor) || ! array_key_exists($part, $cursor)) {
                return null;
            }
            $cursor = $cursor[$part];
        }

        return $cursor;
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

    private function looksLikeJson(mixed $value): bool
    {
        return is_string($value) && $value !== '' && ($value[0] === '[' || $value[0] === '{') && strlen($value) > 2;
    }

    private function decodeJson(mixed $value): mixed
    {
        for ($i = 0; $i < 3 && is_string($value) && $value !== ''; $i++) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return is_array($value) ? $value : null;
            }
            $value = $decoded;
        }

        return $value;
    }
}
