<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Vinted Main Image: the main product image of every SKU as it is used on Vinted (Vinted has no API, so the image is
 * kept here to upload by hand). Every Product Master SKU is a row; an image is uploaded per SKU or in bulk by file
 * name, and downloaded one by one or all together in a ZIP.
 */
class VintedMainImageController extends Controller
{
    private const FOLDER = 'vinted-main-images';

    private const TABLE = 'vinted_main_images';

    private const EXT_BY_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function index()
    {
        return view('market-places.vinted_main_images');
    }

    /** GET /vinted/main-images/data — every SKU with its Vinted main image (the SKUs are brought in first). */
    public function data()
    {
        if (! Schema::hasTable(self::TABLE)) {
            return response()->json(['status' => 500, 'message' => 'Run php artisan migrate first (table vinted_main_images is missing).'], 500);
        }
        $added = $this->syncSkus();
        $stored = $this->storedByKey();

        $data = [];
        foreach ($this->productSkus() as $key => $pm) {
            $row = $stored[$key] ?? null;
            $hasImage = $row && trim((string) $row->image_path) !== '' && Storage::disk('public')->exists((string) $row->image_path);
            $data[] = [
                'id' => $row?->id,
                'parent' => (string) ($pm['parent'] ?? ''),
                'sku' => $pm['sku'],
                'has_image' => $hasImage,
                'url' => $hasImage ? $this->urlFor($row) : '',
                'ref_image' => $pm['ref'],
                'file_name' => $hasImage ? (string) $row->original_name : '',
                'file_size' => $hasImage ? (int) $row->file_size : null,
                'width' => $hasImage ? $row->width : null,
                'height' => $hasImage ? $row->height : null,
                'uploaded_by' => $hasImage ? (string) $row->uploaded_by : '',
                'uploaded_at' => $hasImage && $row->uploaded_at ? (string) $row->uploaded_at : '',
            ];
        }

        return response()->json(['status' => 200, 'data' => $data, 'added' => $added]);
    }

    /** POST /vinted/main-images/import-skus — brings every Product Master SKU in as a row. */
    public function importSkus()
    {
        if (! Schema::hasTable(self::TABLE)) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first.'], 500);
        }
        $added = $this->syncSkus();

        return response()->json(['success' => true, 'added' => $added, 'total' => count($this->productSkus())]);
    }

    /** POST /vinted/main-images/upload (sku, file) — sets or replaces the main image of one SKU. */
    public function upload(Request $request)
    {
        $request->validate([
            'sku' => 'required|string|max:191',
            'file' => 'required|file|mimes:jpg,jpeg,png,webp|max:10240',
        ]);
        $skus = $this->productSkus();
        $key = $this->key((string) $request->input('sku'));
        if (! isset($skus[$key])) {
            return response()->json(['success' => false, 'message' => 'That SKU is not in Product Master.'], 422);
        }
        $file = $request->file('file');
        $result = $this->saveImage($skus[$key], (string) @file_get_contents($file->getRealPath()), (string) $file->getClientOriginalName(), $request);
        if (is_string($result)) {
            return response()->json(['success' => false, 'message' => $result], 422);
        }

        return response()->json(['success' => true, 'sku' => $skus[$key]['sku'], 'image' => $result]);
    }

    /**
     * POST /vinted/main-images/bulk-upload (files[]) — many images at once. A file is matched to the SKU that is its
     * file name (SKU.jpg; spaces, dashes and slashes do not matter). Files that match no SKU, or more than one, are listed.
     */
    public function bulkUpload(Request $request)
    {
        $request->validate([
            'files' => 'required|array|min:1|max:40',
            'files.*' => 'file|mimes:jpg,jpeg,png,webp|max:10240',
        ]);
        @set_time_limit(300);
        $skus = $this->productSkus();
        $exact = [];
        $loose = [];
        foreach ($skus as $key => $pm) {
            $exact[$key] = $key;
            $loose[$this->looseKey($pm['sku'])][] = $key;
        }

        $saved = [];
        $problems = [];
        foreach ($request->file('files', []) as $file) {
            $name = (string) $file->getClientOriginalName();
            $stem = pathinfo($name, PATHINFO_FILENAME);
            $match = $exact[$this->key($stem)] ?? null;
            if ($match === null) {
                $candidates = $loose[$this->looseKey($stem)] ?? [];
                if (count($candidates) === 1) {
                    $match = $candidates[0];
                } elseif (count($candidates) > 1) {
                    $problems[] = $name.': matches more than one SKU, upload it on the SKU row.';

                    continue;
                }
            }
            if ($match === null) {
                $problems[] = $name.': no SKU has this name.';

                continue;
            }
            $result = $this->saveImage($skus[$match], (string) @file_get_contents($file->getRealPath()), $name, $request);
            if (is_string($result)) {
                $problems[] = $name.': '.$result;

                continue;
            }
            $saved[] = $skus[$match]['sku'];
        }

        return response()->json(['success' => true, 'saved' => $saved, 'problems' => $problems]);
    }

    /** GET /vinted/main-images/download/{id} */
    public function download(int $id)
    {
        $row = DB::table(self::TABLE)->where('id', $id)->first();
        if (! $row || trim((string) $row->image_path) === '' || ! Storage::disk('public')->exists((string) $row->image_path)) {
            abort(404, 'There is no image for this SKU.');
        }
        $ext = strtolower(pathinfo((string) $row->image_path, PATHINFO_EXTENSION)) ?: 'jpg';

        return Storage::disk('public')->download((string) $row->image_path, $this->fileBase((string) $row->sku).'.'.$ext);
    }

    /** GET /vinted/main-images/download-zip?ids=1,2,3 — the images of the given rows, or of every SKU that has one. */
    public function downloadZip(Request $request)
    {
        if (! class_exists(\ZipArchive::class)) {
            return response()->json(['success' => false, 'message' => 'The ZIP extension is not installed on the server.'], 500);
        }
        @set_time_limit(300);
        $query = DB::table(self::TABLE)->whereNotNull('image_path')->where('image_path', '!=', '')->orderBy('sku');
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->query('ids', '')))));
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }
        $zipPath = tempnam(sys_get_temp_dir(), 'vmi');
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::OVERWRITE | \ZipArchive::CREATE) !== true) {
            return response()->json(['success' => false, 'message' => 'Could not create the ZIP file.'], 500);
        }
        $disk = Storage::disk('public');
        $used = [];
        $added = 0;
        foreach ($query->get(['sku', 'image_path']) as $row) {
            if (! $disk->exists((string) $row->image_path)) {
                continue;
            }
            $ext = strtolower(pathinfo((string) $row->image_path, PATHINFO_EXTENSION)) ?: 'jpg';
            $base = $this->fileBase((string) $row->sku);
            $name = $base.'.'.$ext;
            for ($n = 2; isset($used[strtolower($name)]); $n++) {
                $name = $base.'_'.$n.'.'.$ext;
            }
            $used[strtolower($name)] = true;
            $zip->addFile($disk->path((string) $row->image_path), $name);
            $added++;
        }
        $zip->close();
        if ($added === 0) {
            @unlink($zipPath);

            return response()->json(['success' => false, 'message' => 'There is no image to download yet.'], 422);
        }

        return response()->download($zipPath, 'vinted_main_images_'.now()->format('Ymd_His').'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
    }

    /** POST /vinted/main-images/delete (id) */
    public function destroy(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer']);
        $row = DB::table(self::TABLE)->where('id', $data['id'])->first();
        if (! $row) {
            return response()->json(['success' => false, 'message' => 'Row not found.'], 404);
        }
        if (trim((string) $row->image_path) !== '') {
            Storage::disk('public')->delete((string) $row->image_path);
        }
        DB::table(self::TABLE)->where('id', $row->id)->update([
            'image_path' => null, 'original_name' => null, 'file_size' => null, 'mime_type' => null,
            'width' => null, 'height' => null, 'uploaded_by' => null, 'uploaded_at' => null, 'updated_at' => now(),
        ]);

        return response()->json(['success' => true]);
    }

    // ---- helpers ----

    /**
     * Stores the image as the Vinted main image of the SKU (the old file is removed). Returns the row's image data,
     * or an error text.
     *
     * @param  array{sku: string, parent: string, ref: string}  $pm
     * @return array<string, mixed>|string
     */
    private function saveImage(array $pm, string $bytes, string $originalName, Request $request)
    {
        if ($bytes === '' || strlen($bytes) > 10 * 1024 * 1024) {
            return 'The file is empty or larger than 10 MB.';
        }
        $info = @getimagesizefromstring($bytes);
        $ext = $info !== false ? (self::EXT_BY_MIME[strtolower((string) ($info['mime'] ?? ''))] ?? null) : null;
        if ($info === false || $ext === null) {
            return 'The file is not a JPG, PNG or WEBP image.';
        }

        $row = DB::table(self::TABLE)->whereRaw('LOWER(TRIM(sku)) = ?', [$this->key($pm['sku'])])->first();
        $path = self::FOLDER.'/'.$this->fileBase($pm['sku']).'_'.uniqid().'.'.$ext;
        Storage::disk('public')->put($path, $bytes);

        $now = now();
        $payload = [
            'parent' => $pm['parent'] !== '' ? $pm['parent'] : null,
            'image_path' => $path,
            'original_name' => mb_substr($originalName, 0, 255),
            'file_size' => strlen($bytes),
            'mime_type' => (string) $info['mime'],
            'width' => (int) $info[0],
            'height' => (int) $info[1],
            'uploaded_by' => mb_substr((string) ($request->user()?->name ?? ''), 0, 191),
            'uploaded_at' => $now,
            'updated_at' => $now,
        ];
        if ($row) {
            if (trim((string) $row->image_path) !== '') {
                Storage::disk('public')->delete((string) $row->image_path);
            }
            DB::table(self::TABLE)->where('id', $row->id)->update($payload);
            $id = $row->id;
        } else {
            $id = DB::table(self::TABLE)->insertGetId($payload + ['sku' => $pm['sku'], 'created_at' => $now]);
        }
        Log::info('Vinted main image saved', ['sku' => $pm['sku'], 'user_id' => $request->user()?->id, 'bytes' => strlen($bytes)]);

        return [
            'id' => $id,
            'url' => '/storage/'.$path.'?v='.$now->timestamp,
            'file_name' => $payload['original_name'],
            'file_size' => $payload['file_size'],
            'width' => $payload['width'],
            'height' => $payload['height'],
            'uploaded_by' => $payload['uploaded_by'],
            'uploaded_at' => (string) $now,
        ];
    }

    /** Adds a row for every Product Master SKU that has none yet. */
    private function syncSkus(): int
    {
        $have = array_keys($this->storedByKey());
        $have = array_flip($have);
        $missing = [];
        $now = now();
        foreach ($this->productSkus() as $key => $pm) {
            if (! isset($have[$key])) {
                $missing[] = [
                    'sku' => $pm['sku'],
                    'parent' => $pm['parent'] !== '' ? $pm['parent'] : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($missing, 500) as $chunk) {
            DB::table(self::TABLE)->insertOrIgnore($chunk);
        }

        return count($missing);
    }

    /** @return array<string, object> lower case SKU => stored row */
    private function storedByKey(): array
    {
        $out = [];
        foreach (DB::table(self::TABLE)->get() as $row) {
            $out[$this->key((string) $row->sku)] = $row;
        }

        return $out;
    }

    /**
     * Product Master SKUs (PARENT placeholder rows left out), by lower case SKU.
     *
     * @return array<string, array{sku: string, parent: string, ref: string}>
     */
    private function productSkus(): array
    {
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }
        $columns = array_values(array_filter(['sku', 'parent', 'main_image', 'image1'], static fn ($c) => Schema::hasColumn('product_master', $c)));
        $out = [];
        foreach (DB::table('product_master')->whereNotNull('sku')->orderBy('sku')->get($columns) as $row) {
            $sku = trim((string) $row->sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $ref = trim((string) ($row->main_image ?? ''));
            if ($ref === '') {
                $ref = trim((string) ($row->image1 ?? ''));
            }
            if (str_starts_with($ref, 'storage/')) {
                $ref = '/'.$ref;
            }
            if (! preg_match('#^(https?://|/)#i', $ref)) {
                $ref = '';
            }
            $out[$this->key($sku)] ??= ['sku' => $sku, 'parent' => trim((string) ($row->parent ?? '')), 'ref' => $ref];
        }

        return $memo = $out;
    }

    private function urlFor(object $row): string
    {
        return '/storage/'.ltrim((string) $row->image_path, '/').'?v='.strtotime((string) ($row->uploaded_at ?? $row->updated_at ?? 'now'));
    }

    private function key(string $sku): string
    {
        return strtolower(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    /** Letters and digits only, so "A-1 B" and "a1b" are the same name. */
    private function looseKey(string $name): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $name));
    }

    /** A SKU as a file name (no slashes or other characters a file name cannot hold). */
    private function fileBase(string $sku): string
    {
        $safe = trim((string) preg_replace('/[\\\\\/:*?"<>|]+/', '_', trim($sku)), ' _.');

        return $safe !== '' ? mb_substr($safe, 0, 150) : 'image';
    }
}
