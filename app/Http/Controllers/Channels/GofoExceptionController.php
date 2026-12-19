<?php

namespace App\Http\Controllers\Channels;

use App\Models\GofoException;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\MarketplaceManager\MarketplaceManagerRegistry;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GOFO Exceptions: damaged / oversize / discarded parcels GOFO mailed us about.
 *
 * Typing a tracking number fetches the marketplace order (order id, SKU, qty, SKU image) the same way the
 * Not Authorized tracking page does. The loss is filled from the SKU's selling price on our own site
 * (shopify_skus.price x qty) and can be overwritten by hand.
 *
 * Extends the Sales Order Fulfillment controller only to reuse its tracking -> order lookup and image helpers;
 * every action here is prefixed `ge` so nothing in the parent is overridden.
 */
class GofoExceptionController extends SalesOrderFulfillmentController
{
    /** @var list<string> */
    protected const GE_EDITABLE = [
        'mail_date', 'tracking_number', 'order_id', 'sku', 'quantity',
        'resp_dept', 'mail_response', 'cc_action', 'loss_amount', 'notes',
    ];

    protected const GE_MAX_FILES = 12;

    public function gePage(): View
    {
        return view('channels.gofo_exceptions');
    }

    public function geData(): JsonResponse
    {
        $rows = GofoException::query()
            ->orderByDesc('mail_date')
            ->orderByDesc('id')
            ->get();
        $this->geRecheckShopify($rows);
        $rows = $rows->map(fn (GofoException $r) => $this->geRow($r))->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /**
     * Rows saved as "No order found" before Shopify B2C / B2B were searched (or before the Shopify sync had the
     * tracking number): look again in the Shopify tables only (cheap), at most every 10 minutes per row.
     *
     * @param  \Illuminate\Support\Collection<int, GofoException>  $rows
     */
    protected function geRecheckShopify($rows): void
    {
        foreach ($rows as $row) {
            if ($row->lookup_status !== 'not_found' || trim((string) $row->tracking_number) === '') {
                continue;
            }
            try {
                if (! Cache::add('gofo_exc_shopify_recheck:'.$row->id.':'.md5((string) $row->tracking_number), 1, 600)) {
                    continue;
                }
                $hit = $this->geFindShopifyOrderByTracking((string) $row->tracking_number);
                if ($hit === null) {
                    continue;
                }
                $this->geApplyHit($row, $hit, (string) $row->sku); // fills order id, SKU, qty, image and loss
                $row->save();
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Every column of every row as a CSV (opens in Excel / Google Sheets): the ones on screen plus the order
     * channel, product title, SKU image / price, lookup result and the proof image links.
     */
    public function geExport(): StreamedResponse
    {
        $headers = [
            'ID', 'Mail Date', 'Tracking Number', 'Order ID', 'Channel', 'SKU', 'Qty', 'Product Title',
            'SKU Image URL', 'SKU Price', 'Tracking Lookup', 'Resp Dept', 'Mail Response', 'CC Action',
            'Loss $', 'Loss Entered By Hand', 'Notes', 'Proof Images', 'Proof Image Links',
            'Created At', 'Updated At',
        ];
        $base = rtrim((string) config('app.url'), '/');
        $name = 'gofo-exceptions-'.now($this->sofTimezone())->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($headers, $base) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            GofoException::query()->orderByDesc('mail_date')->orderByDesc('id')->chunk(500, function ($rows) use ($out, $base) {
                foreach ($rows as $r) {
                    $links = [];
                    foreach ((array) ($r->attachments ?? []) as $a) {
                        if (! empty($a['path'])) {
                            $links[] = $base.'/storage/'.ltrim((string) $a['path'], '/');
                        }
                    }
                    $image = (string) ($r->sku_image ?? '');
                    fputcsv($out, [
                        $r->id,
                        $r->mail_date?->format('Y-m-d'),
                        $r->tracking_number,
                        $r->order_id,
                        $r->channel_label,
                        $r->sku,
                        $r->quantity,
                        $r->product_title,
                        $image !== '' && str_starts_with($image, '/') ? $base.$image : $image,
                        $r->sku_price,
                        $r->lookup_status,
                        $r->resp_dept,
                        $r->mail_response,
                        $r->cc_action,
                        $r->loss_amount,
                        $r->loss_manual ? 'Yes' : 'No',
                        $r->notes,
                        count($links),
                        implode(' | ', $links),
                        $r->created_at?->format('Y-m-d H:i:s'),
                        $r->updated_at?->format('Y-m-d H:i:s'),
                    ]);
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Add rows from a Google Sheet (public link or a downloaded CSV / XLSX). Columns are matched by header name:
     * Mail Date, Tracking Number, Order ID, SKU, Qty, Resp Dept, Mail Response, CC Action, Loss, Notes.
     * A tracking number that is already on the page is skipped.
     */
    public function geImport(Request $request): JsonResponse
    {
        $request->validate([
            'sheet_url' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'max:20480', 'mimes:csv,txt,xlsx,xls'],
        ]);

        @set_time_limit(300);

        try {
            if ($request->hasFile('file')) {
                $rows = $this->geReadUploadedFile($request->file('file'));
            } elseif (trim((string) $request->input('sheet_url', '')) !== '') {
                $rows = $this->geReadGoogleSheet(trim((string) $request->input('sheet_url')));
            } else {
                return $this->geFail('Paste a Google Sheet link or choose a file.');
            }
        } catch (\RuntimeException $e) {
            return $this->geFail($e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return $this->geFail('Could not read that sheet: '.$e->getMessage());
        }

        $map = $this->geMapHeader($rows);
        if ($map === null) {
            return $this->geFail('The first row must be a header row with at least a "Tracking Number" column.');
        }
        [$headerIndex, $cols] = $map;

        $lookup = $request->boolean('lookup', true);
        $deadline = microtime(true) + 60;
        $existing = GofoException::query()->whereNotNull('tracking_number')->pluck('tracking_number')
            ->mapWithKeys(fn ($t) => [strtoupper((string) $t) => true])->all();
        $userId = $request->user()?->id;
        $today = now($this->sofTimezone())->toDateString();

        $added = 0;
        $dupes = 0;
        $blank = 0;
        $notFetched = 0;
        $notFound = 0;
        $dataRows = array_slice($rows, $headerIndex + 1);
        if (count($dataRows) > 1000) {
            return $this->geFail('Up to 1000 rows can be imported at once. This sheet has '.count($dataRows).'.');
        }

        foreach ($dataRows as $line) {
            $get = static function (string $key) use ($cols, $line): string {
                $i = $cols[$key] ?? null;

                return $i === null ? '' : trim((string) ($line[$i] ?? ''));
            };
            $tracking = strtoupper((string) preg_replace('/\s+/', '', $get('tracking_number')));
            if ($tracking === '') {
                $blank++;

                continue;
            }
            if (isset($existing[$tracking])) {
                $dupes++;

                continue;
            }
            $existing[$tracking] = true;

            $row = new GofoException;
            $row->tracking_number = mb_substr($tracking, 0, 128);
            $row->mail_date = $this->geParseDate($get('mail_date')) ?? $today;
            $row->resp_dept = $this->geClip($get('resp_dept'), 191);
            $row->mail_response = $this->geClip($get('mail_response'), 191);
            $row->cc_action = $this->geClip($get('cc_action'), 191);
            $row->notes = $this->geClip($get('notes'), 5000);
            $row->created_by = $userId;
            $row->updated_by = $userId;

            $sku = $get('sku');
            $orderId = $get('order_id');
            $qty = is_numeric($get('quantity')) && (int) $get('quantity') >= 1 ? (int) $get('quantity') : null;

            if ($sku === '') {
                if ($lookup && microtime(true) < $deadline) {
                    $result = $this->geApplyTracking($row);
                    if (is_array($result) && empty($result['found'])) {
                        $notFound++;
                    }
                } else {
                    $notFetched += $lookup ? 1 : 0;
                }
                if ($orderId !== '') {
                    $row->order_id = $this->geClip($orderId, 128);
                }
                if ($qty !== null) {
                    $row->quantity = $qty;
                }
            } else {
                $row->sku = $this->geClip($sku, 191);
                $row->order_id = $this->geClip($orderId, 128);
                $row->quantity = $qty ?? 1;
                $this->geApplySku($row);
            }

            $lossText = (string) preg_replace('/[^0-9.\-]/', '', $get('loss_amount'));
            if ($lossText !== '' && is_numeric($lossText) && (float) $lossText >= 0) {
                $row->loss_amount = round((float) $lossText, 2);
                $row->loss_manual = true;
            } else {
                $this->geApplyLoss($row);
            }

            $row->save();
            $added++;
        }

        $parts = ["Added {$added} row".($added === 1 ? '' : 's').'.'];
        if ($dupes > 0) {
            $parts[] = "{$dupes} skipped (tracking number already on the page).";
        }
        if ($blank > 0) {
            $parts[] = "{$blank} blank row".($blank === 1 ? '' : 's').' ignored.';
        }
        if ($notFound > 0) {
            $parts[] = "{$notFound} had no matching order for the tracking number.";
        }
        if ($notFetched > 0) {
            $parts[] = "{$notFetched} not auto-filled (time limit): re-enter the tracking number on a row to fetch it.";
        }

        return response()->json([
            'success' => true,
            'added' => $added,
            'skipped_duplicates' => $dupes,
            'message' => implode(' ', $parts),
        ]);
    }

    protected function geClip(string $value, int $max): ?string
    {
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    protected function geParseDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        try {
            if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
                // Spreadsheet serial day number.
                return Carbon::create(1899, 12, 30)->addDays((int) floor((float) $value))->toDateString();
            }

            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<list<string>>  $rows
     * @return array{0: int, 1: array<string, int>}|null header row index and column index per field
     */
    protected function geMapHeader(array $rows): ?array
    {
        $aliases = [
            'mail_date' => ['maildate', 'date', 'maildated', 'mailreceived', 'datereceived', 'emaildate'],
            'tracking_number' => ['trackingnumber', 'tracking', 'trackingno', 'trackingid', 'trackingnum', 'trk', 'trackingcode'],
            'order_id' => ['orderid', 'order', 'orderno', 'ordernumber', 'ordernum'],
            'sku' => ['sku', 'skucode', 'itemsku'],
            'quantity' => ['qty', 'quantity'],
            'resp_dept' => ['respdept', 'responsibledept', 'responsibledepartment', 'department', 'dept', 'responsibility'],
            'mail_response' => ['mailresponse', 'response', 'gofoResponse'],
            'cc_action' => ['ccaction', 'customercareaction', 'action'],
            'loss_amount' => ['loss', 'lossamount', 'lossusd', 'amount'],
            'notes' => ['notes', 'note', 'remarks', 'remark', 'comment', 'comments'],
        ];

        foreach (array_slice($rows, 0, 10, true) as $i => $line) {
            $cols = [];
            foreach ((array) $line as $idx => $cell) {
                $key = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $cell));
                if ($key === '') {
                    continue;
                }
                foreach ($aliases as $field => $names) {
                    if (! isset($cols[$field]) && in_array($key, array_map('strtolower', $names), true)) {
                        $cols[$field] = (int) $idx;
                    }
                }
            }
            if (isset($cols['tracking_number'])) {
                return [(int) $i, $cols];
            }
        }

        return null;
    }

    /** @return list<list<string>> */
    protected function geReadUploadedFile(\Illuminate\Http\UploadedFile $file): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (in_array($ext, ['xlsx', 'xls'], true)) {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath())->getActiveSheet();

            return array_map(
                fn ($r) => array_map(fn ($c) => (string) ($c ?? ''), array_values((array) $r)),
                $sheet->toArray(null, true, true, false)
            );
        }

        return $this->geParseCsv((string) file_get_contents($file->getRealPath()));
    }

    /** @return list<list<string>> */
    protected function geReadGoogleSheet(string $url): array
    {
        if (! preg_match('#docs\.google\.com/spreadsheets/d/([a-zA-Z0-9_-]+)#', $url, $m)) {
            throw new \RuntimeException('That is not a Google Sheets link (docs.google.com/spreadsheets/d/…).');
        }
        $export = 'https://docs.google.com/spreadsheets/d/'.$m[1].'/export?format=csv';
        if (preg_match('/[#&?]gid=(\d+)/', $url, $g)) {
            $export .= '&gid='.$g[1];
        }

        $response = Http::timeout(40)->withHeaders(['User-Agent' => 'Mozilla/5.0 (GOFO-Exceptions-Import)'])->get($export);
        $body = (string) $response->body();
        $type = strtolower((string) $response->header('Content-Type'));
        if (! $response->successful() || str_contains($type, 'text/html') || stripos(ltrim($body), '<!doctype html') === 0) {
            throw new \RuntimeException('Google would not give the sheet. Open the sheet → Share → General access → "Anyone with the link" (Viewer), then try again.');
        }

        return $this->geParseCsv($body);
    }

    /** @return list<list<string>> */
    protected function geParseCsv(string $body): array
    {
        if (str_starts_with($body, "\xEF\xBB\xBF")) {
            $body = substr($body, 3);
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $body);
        rewind($fh);
        $rows = [];
        while (($line = fgetcsv($fh)) !== false) {
            if ($line === [null] || $line === []) {
                continue;
            }
            $rows[] = array_map(fn ($c) => (string) ($c ?? ''), $line);
        }
        fclose($fh);

        return $rows;
    }

    /** A blank row dated today; the user then types the tracking number into it. */
    public function geStore(Request $request): JsonResponse
    {
        $row = GofoException::query()->create([
            'mail_date' => now($this->sofTimezone())->toDateString(),
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        return response()->json(['success' => true, 'row' => $this->geRow($row)]);
    }

    public function geUpdate(Request $request, int $id): JsonResponse
    {
        $row = GofoException::query()->findOrFail($id);
        $field = (string) $request->input('field', '');
        if (! in_array($field, self::GE_EDITABLE, true)) {
            return $this->geFail('That column cannot be edited.');
        }

        $value = $request->input('value');
        $value = is_string($value) ? trim($value) : $value;
        $lookup = null;
        $duplicate = false;

        switch ($field) {
            case 'mail_date':
                if ($value === null || $value === '') {
                    $row->mail_date = null;
                    break;
                }
                try {
                    $row->mail_date = Carbon::parse((string) $value)->toDateString();
                } catch (\Throwable) {
                    return $this->geFail('Enter a valid date.');
                }
                break;

            case 'tracking_number':
                $tracking = strtoupper((string) preg_replace('/\s+/', '', (string) ($value ?? '')));
                if (strlen($tracking) > 128) {
                    return $this->geFail('Tracking number is too long.');
                }
                $row->tracking_number = $tracking !== '' ? $tracking : null;
                $lookup = $this->geApplyTracking($row);
                if ($tracking !== '') {
                    $duplicate = GofoException::query()
                        ->where('tracking_number', $tracking)
                        ->where('id', '!=', $row->id)
                        ->exists();
                }
                break;

            case 'sku':
                $sku = (string) ($value ?? '');
                $changed = strcasecmp(trim((string) $row->sku), $sku) !== 0;
                $row->sku = $sku !== '' ? mb_substr($sku, 0, 191) : null;
                if ($changed) {
                    $row->loss_manual = false;
                    $row->product_title = null;
                }
                $this->geApplySku($row);
                break;

            case 'quantity':
                if ($value === null || $value === '') {
                    $row->quantity = null;
                } elseif (is_numeric($value) && (int) $value >= 1 && (int) $value <= 100000) {
                    $row->quantity = (int) $value;
                } else {
                    return $this->geFail('Quantity must be a whole number of 1 or more.');
                }
                $this->geApplyLoss($row);
                break;

            case 'loss_amount':
                if ($value === null || $value === '') {
                    // Cleared by hand = go back to the automatic value.
                    $row->loss_manual = false;
                    $this->geApplyLoss($row);
                } elseif (is_numeric($value) && (float) $value >= 0 && (float) $value <= 10000000) {
                    $row->loss_amount = round((float) $value, 2);
                    $row->loss_manual = true;
                } else {
                    return $this->geFail('Loss must be an amount of 0 or more.');
                }
                break;

            case 'notes':
                $row->notes = $value !== null && $value !== '' ? mb_substr((string) $value, 0, 5000) : null;
                break;

            default: // order_id, resp_dept, mail_response, cc_action
                $max = $field === 'order_id' ? 128 : 191;
                $row->{$field} = $value !== null && $value !== '' ? mb_substr((string) $value, 0, $max) : null;
                if ($field === 'order_id') {
                    $row->mm_slug = null;
                    $row->channel_label = null;
                }
        }

        $row->updated_by = $request->user()?->id;
        $row->save();

        return response()->json([
            'success' => true,
            'row' => $this->geRow($row),
            'lookup' => $lookup,
            'duplicate' => $duplicate,
        ]);
    }

    public function geUpload(Request $request, int $id): JsonResponse
    {
        $row = GofoException::query()->findOrFail($id);

        $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:10240'],
        ], [
            'files.*.image' => 'Only image files can be uploaded.',
            'files.*.mimes' => 'Use a JPG, PNG, GIF or WEBP image.',
            'files.*.max' => 'Each image must be 10 MB or smaller.',
        ]);

        $attachments = array_values((array) ($row->attachments ?? []));
        $files = $request->file('files', []);
        if (count($attachments) + count($files) > self::GE_MAX_FILES) {
            return $this->geFail('A row can hold up to '.self::GE_MAX_FILES.' images.');
        }

        foreach ($files as $file) {
            $path = $file->store('gofo_exceptions/'.$row->id, 'public');
            if (! is_string($path) || $path === '') {
                continue;
            }
            $attachments[] = [
                'path' => $path,
                'name' => mb_substr((string) $file->getClientOriginalName(), 0, 120),
                'size' => (int) $file->getSize(),
            ];
        }

        $row->attachments = $attachments;
        $row->updated_by = $request->user()?->id;
        $row->save();

        return response()->json(['success' => true, 'row' => $this->geRow($row)]);
    }

    public function geDeleteFile(Request $request, int $id): JsonResponse
    {
        $row = GofoException::query()->findOrFail($id);
        $path = (string) $request->input('path', '');

        $attachments = array_values((array) ($row->attachments ?? []));
        $kept = array_values(array_filter($attachments, fn ($a) => ($a['path'] ?? '') !== $path));
        if (count($kept) === count($attachments)) {
            return $this->geFail('That image is not on this row.', 404);
        }

        Storage::disk('public')->delete($path);
        $row->attachments = $kept;
        $row->updated_by = $request->user()?->id;
        $row->save();

        return response()->json(['success' => true, 'row' => $this->geRow($row)]);
    }

    public function geDestroy(int $id): JsonResponse
    {
        $row = GofoException::query()->findOrFail($id);
        foreach ((array) ($row->attachments ?? []) as $a) {
            if (! empty($a['path'])) {
                Storage::disk('public')->delete($a['path']);
            }
        }
        $row->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Fill order id / SKU / qty / image / loss from the tracking number.
     *
     * @return array{found: bool, label?: string, order_id?: string}|null null when the tracking was cleared
     */
    protected function geApplyTracking(GofoException $row): ?array
    {
        $oldSku = trim((string) $row->sku);

        foreach (['order_id', 'mm_slug', 'channel_label', 'sku', 'quantity', 'product_title', 'sku_image', 'sku_price'] as $col) {
            $row->{$col} = null;
        }

        $tracking = trim((string) $row->tracking_number);
        if ($tracking === '') {
            $row->lookup_status = null;
            $row->loss_manual = false;
            $this->geApplyLoss($row);

            return null;
        }

        @set_time_limit(90);
        $hit = $this->geFindOrderByTracking($tracking);
        if ($hit === null) {
            $row->lookup_status = 'not_found';
            $this->geApplyLoss($row);

            return ['found' => false];
        }

        return $this->geApplyHit($row, $hit, $oldSku);
    }

    /**
     * @param  array{order_id: string, slug: string, label: string, sku: string, quantity: ?int, title: string}  $hit
     * @return array{found: bool, label?: string, order_id?: string}
     */
    protected function geApplyHit(GofoException $row, array $hit, string $oldSku): array
    {
        $row->lookup_status = 'found';
        $row->order_id = $hit['order_id'] !== '' ? $hit['order_id'] : null;
        $row->mm_slug = $hit['slug'] !== '' ? $hit['slug'] : null;
        $row->channel_label = $hit['label'] !== '' ? $hit['label'] : null;
        $row->sku = $hit['sku'] !== '' ? mb_substr($hit['sku'], 0, 191) : null;
        $row->quantity = $hit['quantity'] ?? ($row->sku !== null ? 1 : null);
        $row->product_title = $hit['title'] !== '' ? mb_substr($hit['title'], 0, 500) : null;

        // A different SKU means a different item: forget a hand-typed loss that belonged to the old one.
        if (strcasecmp($oldSku, (string) $row->sku) !== 0) {
            $row->loss_manual = false;
        }
        $this->geApplySku($row);

        return ['found' => true, 'label' => (string) $row->channel_label, 'order_id' => (string) $row->order_id];
    }

    /**
     * Marketplace order that owns this tracking number: synced marketplace rows first (same lookup as the
     * Not Authorized tracking page), then the tracking numbers Order Fulfillment saved.
     *
     * @return array{order_id: string, slug: string, label: string, sku: string, quantity: ?int, title: string}|null
     */
    protected function geFindOrderByTracking(string $tracking): ?array
    {
        $labels = [];
        foreach (MarketplaceManagerRegistry::channels() as $channel) {
            $slug = (string) ($channel['slug'] ?? '');
            if ($slug !== '') {
                $labels[$slug] = (string) ($channel['label'] ?? $slug);
            }
        }

        try {
            $found = $this->channelOrdersByTrackingNumber([$tracking]);
            $hit = $found !== [] ? reset($found) : null;
            if (is_array($hit) && trim((string) ($hit['order_id'] ?? '')) !== '') {
                $qty = $hit['quantity'] ?? null;
                $out = [
                    'order_id' => trim((string) $hit['order_id']),
                    'slug' => trim((string) ($hit['slug'] ?? '')),
                    'label' => trim((string) ($hit['label'] ?? '')),
                    'sku' => trim((string) ($hit['sku'] ?? '')),
                    'quantity' => is_numeric($qty) && (int) $qty >= 1 ? (int) $qty : null,
                    'title' => trim((string) ($hit['display_title'] ?? '')),
                ];

                // Some order tables (Temu, TikTok…) have no plain `sku` column: read the SKU the same way the
                // order pages do, from the order row itself.
                if ($out['sku'] === '' && $out['slug'] !== '' && (int) ($hit['row_id'] ?? 0) > 0) {
                    $out = $this->geFillFromOrderRow($out, (int) $hit['row_id']);
                }

                return $out;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            if (Schema::hasTable('order_fulfillment_trackings')) {
                $needles = array_values(array_unique([$tracking, $this->trackingLookupKey($tracking)]));
                $saved = DB::table('order_fulfillment_trackings')
                    ->whereIn('tracking_number', $needles)
                    ->whereNotNull('order_id')
                    ->where('order_id', '!=', '')
                    ->orderByDesc('id')
                    ->first(['mm_slug', 'order_id', 'sku']);
                if ($saved) {
                    $slug = trim((string) $saved->mm_slug);

                    return [
                        'order_id' => trim((string) $saved->order_id),
                        'slug' => $slug,
                        'label' => $labels[$slug] ?? ucwords(str_replace(['_', '-'], ' ', $slug)),
                        'sku' => trim((string) ($saved->sku ?? '')),
                        'quantity' => null,
                        'title' => '',
                    ];
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->geFindShopifyOrderByTracking($tracking);
    }

    /**
     * Shopify B2C / B2B orders: they are not in the marketplace tables searched above, but the Shopify sync
     * keeps the fulfillment tracking number on each order line (shopify_b2c_daily_data / shopify_b2b_daily_data).
     *
     * @return array{order_id: string, slug: string, label: string, sku: string, quantity: ?int, title: string}|null
     */
    protected function geFindShopifyOrderByTracking(string $tracking): ?array
    {
        $key = $this->trackingLookupKey($tracking);
        if ($key === '') {
            return null;
        }
        $needles = array_values(array_unique([$tracking, $key]));

        foreach ([
            ['table' => 'shopify_b2c_daily_data', 'slug' => 'shopify_b2c', 'label' => 'Shopify B2C'],
            ['table' => 'shopify_b2b_daily_data', 'slug' => 'shopify_b2b', 'label' => 'Shopify B2B'],
        ] as $source) {
            try {
                $table = $source['table'];
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tracking_number')) {
                    continue;
                }
                $select = array_values(array_filter(
                    ['order_number', 'order_id', 'sku', 'quantity', 'product_title'],
                    fn ($c) => Schema::hasColumn($table, $c)
                ));
                $hit = DB::table($table)->whereIn('tracking_number', $needles)->orderBy('id')->first($select);
                if (! $hit) {
                    // Shopify keeps a customer-typed value as is (spaces, dashes, several numbers in one field).
                    $hit = DB::table($table)->where('tracking_number', 'like', '%'.$key.'%')->orderBy('id')->first($select);
                }
                if (! $hit) {
                    continue;
                }
                $orderId = trim((string) ($hit->order_number ?? ''));
                if ($orderId === '') {
                    $orderId = trim((string) ($hit->order_id ?? ''));
                }
                if ($orderId === '') {
                    continue;
                }
                $qty = $hit->quantity ?? null;

                return [
                    'order_id' => $orderId,
                    'slug' => $source['slug'],
                    'label' => $source['label'],
                    'sku' => trim((string) ($hit->sku ?? '')),
                    'quantity' => is_numeric($qty) && (int) $qty >= 1 ? (int) $qty : null,
                    'title' => trim((string) ($hit->product_title ?? '')),
                ];
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return null;
    }

    /**
     * @param  array{order_id: string, slug: string, label: string, sku: string, quantity: ?int, title: string}  $out
     * @return array{order_id: string, slug: string, label: string, sku: string, quantity: ?int, title: string}
     */
    protected function geFillFromOrderRow(array $out, int $rowId): array
    {
        try {
            $query = $this->allOrdersQuery($out['slug']);
            if ($query === null) {
                return $out;
            }
            $order = $query->where($query->getModel()->getTable().'.id', $rowId)->first();
            if (! $order) {
                return $out;
            }

            $n = $this->normalizeOrderFields($out['slug'], $order);
            $candidates = $this->rowLookupSkus([
                'sku' => $n['sku'] ?? '',
                'catalog_sku' => $n['catalog_sku'] ?? '',
                'display_sku' => $n['display_sku'] ?? '',
            ]);
            if ($candidates !== []) {
                // Prefer the candidate our own catalog knows (so the image and price resolve).
                $known = ShopifySku::mapByProductSkus($candidates);
                $out['sku'] = (string) ($known->keys()->first() ?? $candidates[0]);
            }
            if ($out['quantity'] === null && is_numeric($n['quantity'] ?? null) && (int) $n['quantity'] >= 1) {
                $out['quantity'] = (int) $n['quantity'];
            }
            if ($out['title'] === '' && trim((string) ($n['display_title'] ?? '')) !== '') {
                $out['title'] = trim((string) $n['display_title']);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $out;
    }

    /** SKU image + our-site selling price for the row's SKU, then the auto loss. */
    protected function geApplySku(GofoException $row): void
    {
        $sku = trim((string) $row->sku);
        $row->sku_image = null;
        $row->sku_price = null;

        if ($sku !== '') {
            $info = $this->geSkuInfo($sku);
            $row->sku_image = $info['image'];
            $row->sku_price = $info['price'];
            if (trim((string) $row->product_title) === '' && $info['title'] !== '') {
                $row->product_title = mb_substr($info['title'], 0, 500);
            }
        }

        $this->geApplyLoss($row);
    }

    /** Loss = our-site selling price x qty, unless the user typed a loss by hand. */
    protected function geApplyLoss(GofoException $row): void
    {
        if ($row->loss_manual) {
            return;
        }
        $price = $row->sku_price;
        $qty = max(1, (int) ($row->quantity ?? 1));
        $row->loss_amount = $price !== null && (float) $price > 0 ? round((float) $price * $qty, 2) : null;
    }

    /** @return array{image: ?string, price: ?float, title: string} */
    protected function geSkuInfo(string $sku): array
    {
        $image = null;
        $price = null;
        $title = '';

        try {
            $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);
            if ($shopify) {
                $p = $shopify->price;
                $price = is_numeric($p) && (float) $p > 0 ? round((float) $p, 2) : null;
                $image = $this->resolveSkuImageUrl($shopify->image_src ?? null);
                $title = trim((string) ($shopify->product_title ?? ''));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        if ($image === null && Schema::hasTable('product_master')) {
            try {
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                $product = ProductMaster::query()
                    ->where('sku', $sku)
                    ->first(['sku', 'main_image', 'main_image_brand', 'image1']);
                if (! $product && $norm !== '') {
                    $product = ProductMaster::query()
                        ->whereRaw('UPPER(TRIM(sku)) = ?', [$norm])
                        ->first(['sku', 'main_image', 'main_image_brand', 'image1']);
                }
                if ($product) {
                    $image = $this->resolveSkuImageUrl($product->main_image ?? null)
                        ?? $this->resolveSkuImageUrl($product->main_image_brand ?? null)
                        ?? $this->resolveSkuImageUrl($product->image1 ?? null);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ['image' => $image, 'price' => $price, 'title' => $title];
    }

    /** @return array<string, mixed> */
    protected function geRow(GofoException $r): array
    {
        $files = [];
        foreach ((array) ($r->attachments ?? []) as $a) {
            $path = (string) ($a['path'] ?? '');
            if ($path === '') {
                continue;
            }
            $files[] = [
                'path' => $path,
                'name' => (string) ($a['name'] ?? basename($path)),
                'url' => '/storage/'.ltrim($path, '/'),
            ];
        }

        return [
            'id' => $r->id,
            'mail_date' => $r->mail_date?->format('Y-m-d'),
            'tracking_number' => $r->tracking_number,
            'order_id' => $r->order_id,
            'mm_slug' => $r->mm_slug,
            'channel_label' => $r->channel_label,
            'sku' => $r->sku,
            'quantity' => $r->quantity,
            'product_title' => $r->product_title,
            'sku_image' => $r->sku_image,
            'sku_price' => $r->sku_price,
            'lookup_status' => $r->lookup_status,
            'resp_dept' => $r->resp_dept,
            'mail_response' => $r->mail_response,
            'cc_action' => $r->cc_action,
            'loss_amount' => $r->loss_amount,
            'loss_manual' => (bool) $r->loss_manual,
            'notes' => $r->notes,
            'files' => $files,
            'files_count' => count($files),
        ];
    }

    protected function geFail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
