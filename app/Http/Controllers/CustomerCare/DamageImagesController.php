<?php

namespace App\Http\Controllers\CustomerCare;

use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The pictures attached to issues on /customer-care/all-issues (Image 1 / Image 2), by SKU, for the QC team on
 * /forecast.analysis: a count per SKU for the column, the gallery of one SKU (every order / issue of it) and the
 * same gallery as a PDF.
 */
class DamageImagesController extends Controller
{
    private const TABLE = 'dispatch_issue_issues';

    private function ready(): bool
    {
        return Schema::hasTable(self::TABLE)
            && Schema::hasColumn(self::TABLE, 'sku')
            && Schema::hasColumn(self::TABLE, 'image_1_path')
            && Schema::hasColumn(self::TABLE, 'image_2_path');
    }

    private function hasImage($q): void
    {
        $q->where(function ($w) {
            $w->where(function ($a) {
                $a->whereNotNull('image_1_path')->where('image_1_path', '!=', '');
            })->orWhere(function ($b) {
                $b->whereNotNull('image_2_path')->where('image_2_path', '!=', '');
            });
        });
    }

    /**
     * GET /forecast-analysis/damage-images/counts
     * SKU (upper case) => {issues, orders, images}
     */
    public function counts(): JsonResponse
    {
        if (! $this->ready()) {
            return response()->json(['success' => true, 'data' => (object) []]);
        }
        try {
            $query = DB::table(self::TABLE)->whereNotNull('sku')->where('sku', '!=', '');
            $this->hasImage($query);
            $hasOrder = Schema::hasColumn(self::TABLE, 'order_number');
            $rows = $query
                ->selectRaw(
                    'UPPER(TRIM(sku)) as k, COUNT(*) as issues, '
                    .($hasOrder ? 'COUNT(DISTINCT NULLIF(TRIM(order_number), \'\')) as orders, ' : '0 as orders, ')
                    ."SUM((image_1_path IS NOT NULL AND image_1_path <> '') + (image_2_path IS NOT NULL AND image_2_path <> '')) as images"
                )
                ->groupByRaw('UPPER(TRIM(sku))')
                ->get();
            $out = [];
            foreach ($rows as $r) {
                $out[(string) $r->k] = ['issues' => (int) $r->issues, 'orders' => (int) $r->orders, 'images' => (int) $r->images];
            }

            return response()->json(['success' => true, 'data' => (object) $out]);
        } catch (\Throwable $e) {
            Log::warning('Damage images counts failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Could not load the damage image counts.'], 500);
        }
    }

    /**
     * Every issue of the SKU that has a picture, newest first.
     *
     * @return list<array<string, mixed>>
     */
    private function entriesFor(string $sku): array
    {
        if (! $this->ready()) {
            return [];
        }
        $wanted = ['id', 'sku', 'order_number', 'marketplace_1', 'marketplace_2', 'what_happened', 'issue', 'issue_remark', 'issue_notes',
            'issue_date', 'qty', 'department', 'created_by', 'created_at', 'is_archived', 'image_1_path', 'image_2_path'];
        $cols = array_values(array_intersect($wanted, Schema::getColumnListing(self::TABLE)));
        $key = strtoupper(trim($sku));
        $query = DB::table(self::TABLE)->whereRaw('UPPER(TRIM(sku)) = ?', [$key]);
        $this->hasImage($query);
        $rows = $query->orderByDesc('id')->get($cols);

        $entries = [];
        foreach ($rows as $row) {
            $images = [];
            foreach (['image_1_path', 'image_2_path'] as $i => $col) {
                $path = trim((string) ($row->{$col} ?? ''));
                if ($path === '') {
                    continue;
                }
                $images[] = ['path' => $path, 'url' => $this->publicUrl($path), 'label' => 'Image '.($i + 1)];
            }
            if ($images === []) {
                continue;
            }
            $date = trim((string) ($row->issue_date ?? ''));
            if ($date === '' && ! empty($row->created_at)) {
                $date = substr((string) $row->created_at, 0, 10);
            }
            $entries[] = [
                'id' => (int) $row->id,
                'order' => trim((string) ($row->order_number ?? '')),
                'marketplace' => trim(implode(' / ', array_filter([trim((string) ($row->marketplace_1 ?? '')), trim((string) ($row->marketplace_2 ?? ''))]))),
                'issue' => trim((string) ($row->what_happened ?? '')),
                'detail' => trim(implode(': ', array_filter([trim((string) ($row->issue ?? '')), trim((string) ($row->issue_remark ?? ''))]))),
                'notes' => trim((string) ($row->issue_notes ?? '')),
                'qty' => isset($row->qty) ? (float) $row->qty : null,
                'department' => trim((string) ($row->department ?? '')),
                'date' => $date,
                'by' => trim((string) ($row->created_by ?? '')),
                'archived' => ! empty($row->is_archived),
                'images' => $images,
            ];
        }

        return $entries;
    }

    private function publicUrl(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if (! app()->runningInConsole() && request()) {
            return rtrim(request()->root(), '/').'/storage/'.$path;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * GET /forecast-analysis/damage-images?sku=
     */
    public function show(Request $request): JsonResponse
    {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }
        try {
            $entries = $this->entriesFor($sku);
        } catch (\Throwable $e) {
            Log::warning('Damage images load failed: '.$e->getMessage());

            return response()->json(['success' => false, 'message' => 'Could not load the images.'], 500);
        }
        $images = array_sum(array_map(static fn ($e) => count($e['images']), $entries));
        $orders = count(array_unique(array_filter(array_map(static fn ($e) => $e['order'], $entries))));

        return response()->json([
            'success' => true,
            'sku' => $sku,
            'issues' => count($entries),
            'orders' => $orders,
            'images' => $images,
            'entries' => $entries,
        ]);
    }

    /**
     * The picture as a small JPEG data URI, so a PDF with dozens of photos stays light.
     */
    private function embeddable(string $path): ?string
    {
        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                return null;
            }
            $raw = $disk->get($path);
            $img = @imagecreatefromstring($raw);
            if ($img === false) {
                return null;
            }
            $w = imagesx($img);
            $h = imagesy($img);
            $max = 900;
            if ($w > $max || $h > $max) {
                $scale = $max / max($w, $h);
                $nw = max(1, (int) round($w * $scale));
                $nh = max(1, (int) round($h * $scale));
                $small = imagecreatetruecolor($nw, $nh);
                imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
                imagecopyresampled($small, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($img);
                $img = $small;
            } else {
                // flatten transparency on white (PNG / GIF / WEBP)
                $flat = imagecreatetruecolor($w, $h);
                imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
                imagecopy($flat, $img, 0, 0, 0, 0, $w, $h);
                imagedestroy($img);
                $img = $flat;
            }
            ob_start();
            imagejpeg($img, null, 72);
            $jpeg = (string) ob_get_clean();
            imagedestroy($img);

            return 'data:image/jpeg;base64,'.base64_encode($jpeg);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * GET /forecast-analysis/damage-images/pdf?sku=
     */
    public function pdf(Request $request)
    {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            abort(422, 'SKU is required.');
        }
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $entries = $this->entriesFor($sku);
        foreach ($entries as &$entry) {
            foreach ($entry['images'] as &$image) {
                $image['data'] = $this->embeddable($image['path']);
            }
            unset($image);
        }
        unset($entry);

        $images = array_sum(array_map(static fn ($e) => count($e['images']), $entries));
        $orders = count(array_unique(array_filter(array_map(static fn ($e) => $e['order'], $entries))));

        $pdf = Pdf::loadView('customer-care.damage-images-pdf', [
            'sku' => $sku,
            'entries' => $entries,
            'images' => $images,
            'orders' => $orders,
            'generatedAt' => now()->format('Y-m-d H:i'),
        ])->setPaper('a4', 'portrait');

        $file = 'Damage-images-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $sku).'.pdf';

        return $pdf->stream($file);
    }
}
