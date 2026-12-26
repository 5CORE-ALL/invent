<?php

namespace App\Http\Controllers\MarketPlace\ListingMarketPlace;

use App\Http\Controllers\Controller;
use App\Models\ProductMaster;
use App\Services\MarketplaceManager\EbayListingPublishService;
use App\Services\MarketplaceManager\ListingVariationPreviewService;
use App\Services\ProductMaster\BackstageSpecificationStore;
use Illuminate\Http\Request;

class ListingPublishCommonController extends Controller
{
    /**
     * Temu publish: keep the attribute values the user picked / typed in the "missing attributes" window on the SKU
     * (Product Master, Values.temu_attributes). The next publish reads them as explicit answers.
     * POST { sku, values: { "Power Mode": "Battery", ... } }
     */
    public function saveTemuAttributes(Request $request)
    {
        return $this->saveChannelAttributes($request, 'temu_attributes');
    }

    /**
     * Shein publish: same window, answers kept in Values.shein_attributes and read back by the next publish.
     */
    public function saveSheinAttributes(Request $request)
    {
        return $this->saveChannelAttributes($request, 'shein_attributes');
    }

    /**
     * Amazon publish: the fields Amazon said were missing, answered in the "fill the missing attributes" window.
     * POST { sku, values: { "Model Number": "...", ... } } — kept on the Amz Data page, read by the next publish.
     */
    /**
     * Alibaba: the live product picked in the "missing details" window, copied for this SKU on the next try.
     */
    public function saveAlibabaAttributes(Request $request)
    {
        $data = $request->validate([
            'sku' => 'required|string|max:191',
            'values' => 'required|array|min:1|max:10',
            'values.*' => 'nullable|string|max:240',
        ]);
        $sku = trim($data['sku']);
        $productId = '';
        $fields = [];
        foreach ($data['values'] as $name => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            // Required fields of the category form are asked as "Label [fieldId]".
            if (preg_match('/\[([A-Za-z0-9_]+)\]\s*$/', (string) $name, $m) === 1) {
                $fields[$m[1]] = $value;
                continue;
            }
            $digits = preg_replace('/\D+/', '', $value) ?? '';
            if ($digits !== '' && $productId === '') {
                $productId = $digits;
            }
        }
        if ($productId === '' && $fields === []) {
            return response()->json(['success' => false, 'message' => 'Fill the requested values first.'], 422);
        }
        if ($productId !== '') {
            \App\Services\MarketplaceManager\AlibabaListingPublishService::rememberTemplate($sku, $productId);
        }
        if ($fields !== []) {
            \App\Services\MarketplaceManager\AlibabaListingPublishService::rememberFieldValues($sku, $fields);
        }

        return response()->json(['success' => true, 'saved' => count($fields) + ($productId !== '' ? 1 : 0), 'message' => 'Saved for '.$sku.'.']);
    }

    public function saveAmazonAttributes(Request $request)
    {
        $data = $request->validate([
            'sku' => 'required|string|max:191',
            'values' => 'required|array|min:1|max:60',
            'values.*' => 'nullable|string|max:240',
        ]);
        $kept = app(\App\Services\MarketplaceManager\AmazonRequiredAttributes::class)
            ->saveAnswers(trim($data['sku']), $data['values']);
        if ($kept < 0) {
            return response()->json(['success' => false, 'message' => 'Click Publish again so Amazon can name the missing fields first.'], 422);
        }
        if ($kept === 0) {
            return response()->json(['success' => false, 'message' => 'Nothing to save: every value is blank.'], 422);
        }

        return response()->json(['success' => true, 'saved' => $kept, 'message' => 'Saved '.$kept.' attribute(s) on '.trim($data['sku']).'.']);
    }

    private function saveChannelAttributes(Request $request, string $valuesKey)
    {
        $data = $request->validate([
            'sku' => 'required|string|max:191',
            'values' => 'required|array|min:1|max:60',
            'values.*' => 'nullable|string|max:240',
        ]);
        $sku = trim($data['sku']);
        $product = ProductMaster::query()
            ->whereNull('deleted_at')
            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
            ->first();
        if (! $product) {
            return response()->json(['success' => false, 'message' => 'SKU not found in Product Master: '.$sku], 404);
        }

        $values = is_array($product->Values) ? $product->Values : [];
        $saved = is_array($values[$valuesKey] ?? null) ? $values[$valuesKey] : [];
        $count = 0;
        foreach ($data['values'] as $name => $value) {
            $name = trim((string) $name);
            $value = trim((string) $value);
            if ($name === '' || mb_strlen($name) > 120) {
                continue;
            }
            if ($value === '') {
                continue;
            }
            $saved[$name] = $value;
            $count++;
        }
        if ($count === 0) {
            return response()->json(['success' => false, 'message' => 'Nothing to save: every value is blank.'], 422);
        }
        $values[$valuesKey] = $saved;
        // Straight update: saving the model would re-run the LP / CBM recalculation and status hooks for a note field.
        ProductMaster::query()->whereKey($product->getKey())->toBase()->update(['Values' => json_encode($values)]);

        return response()->json(['success' => true, 'saved' => $count, 'message' => 'Saved '.$count.' attribute(s) on '.$product->sku.'.']);
    }

    public function preview(Request $request, ListingVariationPreviewService $preview)
    {
        $channel = strtolower(trim((string) $request->input('channel', '')));
        $skus = $this->skusFromRequest($request);
        if ($skus === []) {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one SKU.',
                'groups' => [],
            ], 422);
        }
        if ($channel === '') {
            return response()->json([
                'success' => false,
                'message' => 'Marketplace channel is missing. Refresh the page and try Publish again.',
                'groups' => [],
            ], 422);
        }

        $mode = strtolower(trim((string) $request->input('mode', 'variation'))) === 'single'
            ? 'single'
            : 'variation';

        return response()->json($preview->previewFromSkus($skus, $channel, $this->skuParentsFromRequest($request), $mode));
    }

    /** Search the parent (variation) listings that already exist on a marketplace. */
    public function existingParents(Request $request)
    {
        $channel = strtolower(trim((string) $request->input('channel', '')));
        if ($channel === '') {
            return response()->json(['success' => false, 'message' => 'Marketplace channel is missing.', 'parents' => []], 422);
        }

        try {
            $parents = \App\Support\Marketplace\ListingExistingParents::search(
                $channel,
                (string) $request->input('q', ''),
                (string) $request->input('parent', '')
            );
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'parents' => []], 500);
        }

        return response()->json([
            'success' => true,
            'attach_supported' => \App\Support\Marketplace\ListingExistingParents::supports($channel),
            'parents' => $parents,
        ]);
    }

    public function publish(Request $request, ListingVariationPreviewService $preview)
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }

        $channel = strtolower(trim((string) $request->input('channel', '')));
        $skus = $this->skusFromRequest($request);
        if ($skus === []) {
            return response()->json([
                'success' => false,
                'message' => 'SKU is required.',
            ], 422);
        }
        if ($channel === '') {
            return response()->json([
                'success' => false,
                'message' => 'Marketplace channel is missing. Refresh the page and try Publish again.',
            ], 422);
        }

        // Long publishes (Temu etc.) run in the background; the page polls publishStatus() for the answer.
        if ($request->boolean('async') && ! $request->boolean('_inline')
            && \App\Services\MarketplaceManager\MarketplaceManagerRegistry::isSupported($channel)) {
            $token = (string) \Illuminate\Support\Str::uuid();
            $input = $request->except(['async', '_token']);
            $input['channel'] = $channel;
            \App\Jobs\RunListingPublishJob::put($token, ['status' => 'queued', 'channel' => $channel, 'user_id' => \Illuminate\Support\Facades\Auth::id(), 'queued_at' => now()->toIso8601String()]);
            \App\Jobs\RunListingPublishJob::dispatch($token, $channel, $input, \Illuminate\Support\Facades\Auth::id());

            return response()->json(['success' => true, 'queued' => true, 'token' => $token, 'message' => 'Publishing in the background.'], 202);
        }
        // The browser or proxy giving up must not stop a publish half way (the marketplace may already have the listing).
        @ignore_user_abort(true);

        $mode = strtolower(trim((string) $request->input('mode', 'variation'))) === 'single'
            ? 'single'
            : 'variation';
        $parentHint = trim((string) $request->input('parent', $request->input('parent_hint', '')));
        $categoryId = (int) preg_replace('/\D+/', '', (string) $request->input('category_id', ''));
        $categoryUuid = trim((string) $request->input('category_uuid', ''));
        $categoryName = trim((string) $request->input('category_name', ''));
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $categoryUuid)) {
            $categoryUuid = '';
        }
        $weightLb = $this->positiveFloatFromRequest($request, 'weight_lb', 'package_weight_lb');
        $weightKg = $this->positiveFloatFromRequest($request, 'weight_kg', 'package_weight_kg');
        $itemSpecifics = $this->itemSpecificsFromRequest($request);
        $overrides = $itemSpecifics !== [] ? ['item_specifics' => $itemSpecifics] : [];
        if (str_starts_with(str_replace(['-', '_', ' '], '', $channel), 'newegg')) {
            $overrides['follow_feed'] = true;
        }

        // Variation listing: add to an existing parent listing, or force a brand-new parent.
        $attach = strtolower(trim((string) $request->input('attach', '')));
        if ($mode === 'variation' && in_array($attach, ['existing', 'new'], true)) {
            if (! \App\Support\Marketplace\ListingExistingParents::supports($channel)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Adding to an existing parent listing is not supported on this marketplace yet.',
                ], 422);
            }
            $existingId = trim((string) $request->input('existing_listing_id', ''));
            // Amazon identifies a parent by its seller SKU (may contain spaces, e.g. "WALL SPK PARENT"); the others use a numeric/alphanumeric id.
            $idPattern = \App\Support\Marketplace\ListingExistingParents::isAmazon($channel) ? '/^[\x20-\x7E]{3,100}$/' : '/^[A-Za-z0-9_\-]{3,64}$/';
            if ($attach === 'existing' && ! preg_match($idPattern, $existingId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Select the existing parent listing to add this variation to.',
                ], 422);
            }
            $overrides['attach_mode'] = $attach;
            $overrides['existing_listing_id'] = $attach === 'existing' ? $existingId : '';
        }

        try {
            $result = $preview->publishSkus(
                $skus,
                $channel,
                ! $request->boolean('confirmed'),
                $mode,
                $parentHint,
                $categoryId > 0 ? $categoryId : null,
                $categoryUuid !== '' ? $categoryUuid : null,
                $categoryName !== '' ? $categoryName : null,
                $weightLb,
                $weightKg,
                $overrides
            );
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Publish failed: '.$e->getMessage(),
            ], 500);
        }

        $this->rememberBackstage($result, $channel, $skus, $itemSpecifics);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    /** Answer of a background publish started with async=1. */
    public function publishStatus(Request $request)
    {
        $token = trim((string) $request->query('token', ''));
        if (! preg_match('/^[0-9a-f-]{36}$/i', $token)) {
            return response()->json(['success' => false, 'status' => 'unknown', 'message' => 'Unknown publish.'], 404);
        }
        $state = \App\Jobs\RunListingPublishJob::state($token);
        if ($state === null) {
            return response()->json(['success' => false, 'status' => 'unknown', 'message' => 'This publish is no longer tracked. Check the marketplace before publishing again.'], 404);
        }
        $owner = $state['user_id'] ?? null;
        if ($owner !== null && (int) $owner !== (int) \Illuminate\Support\Facades\Auth::id()) {
            return response()->json(['success' => false, 'status' => 'unknown', 'message' => 'Not your publish.'], 403);
        }

        return response()->json([
            'success' => true,
            'status' => $state['status'] ?? 'queued',
            'http' => $state['http'] ?? null,
            'result' => $state['result'] ?? null,
        ]);
    }

    /**
     * Keep the specifications that went out with this push for other marketplaces.
     *
     * @param  array<string, mixed>  $result
     * @param  list<string>  $requestedSkus
     * @param  array<string, string>  $itemSpecifics
     */
    private function rememberBackstage(array $result, string $channel, array $requestedSkus, array $itemSpecifics): void
    {
        $listed = [];
        foreach ((array) ($result['skus'] ?? []) as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $listed[] = $sku;
            }
        }
        if ($listed === [] && ($result['success'] ?? false)) {
            $listed = $requestedSkus;
        }
        if ($listed === []) {
            return;
        }

        app(BackstageSpecificationStore::class)->recordProducts($listed, $channel, $itemSpecifics);
    }

    /**
     * eBay: required item specifics still missing before publishing (filled in the publish window).
     */
    public function ebayRequiredSpecifics(Request $request, EbayListingPublishService $ebay)
    {
        $skus = $this->skusFromRequest($request);
        $channel = strtolower(trim((string) $request->input('channel', '')));
        $categoryId = (int) preg_replace('/\D+/', '', (string) $request->input('category_id', ''));
        $categoryName = trim((string) $request->input('category_name', ''));

        try {
            return response()->json($ebay->requiredSpecifics(
                $skus,
                $channel,
                (string) $request->input('mode', 'variation'),
                trim((string) $request->input('parent', '')),
                $categoryId > 0 ? $categoryId : null,
                $categoryName !== '' ? $categoryName : null,
                $this->itemSpecificsFromRequest($request)
            ));
        } catch (\Throwable $e) {
            return response()->json(['success' => true, 'missing' => [], 'aspects_loaded' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function itemSpecificsFromRequest(Request $request): array
    {
        $raw = $request->input('item_specifics', []);
        if (is_string($raw) && $raw !== '') {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $name => $value) {
            $name = trim((string) $name);
            $value = is_scalar($value) ? trim((string) $value) : '';
            if ($name !== '' && $value !== '') {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function skusFromRequest(Request $request): array
    {
        $skus = $request->input('skus');
        if (! is_array($skus) || $skus === []) {
            $single = trim((string) $request->input('sku', ''));
            $skus = $single !== '' ? [$single] : [];
        }

        $out = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $out[] = $sku;
            }
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function skuParentsFromRequest(Request $request): array
    {
        $raw = $request->input('sku_parents', $request->input('skuParents', []));
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $sku => $parent) {
            if (is_array($parent)) {
                $sku = $parent['sku'] ?? $sku;
                $parent = $parent['parent'] ?? '';
            }
            $sku = trim((string) $sku);
            $parent = trim((string) $parent);
            if ($sku !== '') {
                $out[$sku] = $parent;
            }
        }

        return $out;
    }

    private function positiveFloatFromRequest(Request $request, string ...$keys): ?float
    {
        foreach ($keys as $key) {
            $raw = $request->input($key);
            if ($raw === null || $raw === '') {
                continue;
            }
            if (is_string($raw)) {
                $raw = trim(str_replace(',', '', $raw));
            }
            if (! is_numeric($raw)) {
                continue;
            }
            $n = (float) $raw;
            if ($n > 0) {
                return $n;
            }
        }

        return null;
    }
}
