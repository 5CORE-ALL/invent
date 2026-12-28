<?php

namespace App\Http\Controllers\CustomerCare;

use App\Http\Controllers\CustomerCare\Concerns\AttachesAllIssuesLinkFields;
use App\Http\Controllers\InventoryManagement\OutgoingController;
use App\Models\AmazonDatasheet;
use App\Support\CustomerCareDepartments;
use App\Support\CustomerCareIssueFanout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DispatchIssuesController extends IssueBoardControllerBase
{
    use AttachesAllIssuesLinkFields;

    /**
     * Per-request memoization of expensive Schema::hasTable / hasColumn lookups.
     * Each Schema call hits INFORMATION_SCHEMA (~30-150 ms), so calling them
     * inside the per-row mapping loop costs hundreds of redundant queries.
     * @var array<string, bool>|null
     */
    private ?array $schemaFlags = null;

    private function schemaFlags(): array
    {
        if ($this->schemaFlags !== null) {
            return $this->schemaFlags;
        }
        $issues  = $this->issuesTable();
        $history = $this->historyTable();
        return $this->schemaFlags = [
            'issues_has_image'   => Schema::hasTable($issues)  && Schema::hasColumn($issues,  'image_1_path'),
            'issues_has_claim'   => Schema::hasTable($issues)  && Schema::hasColumn($issues,  'claim_filed'),
            'issues_has_claim_dates' => Schema::hasTable($issues) && Schema::hasColumn($issues, 'claim_filed_at'),
            'history_has_image'  => Schema::hasTable($history) && Schema::hasColumn($history, 'image_1_path'),
            'history_has_claim'  => Schema::hasTable($history) && Schema::hasColumn($history, 'claim_filed'),
            'history_has_claim_dates' => Schema::hasTable($history) && Schema::hasColumn($history, 'claim_filed_at'),
        ];
    }

    protected function viewName(): string
    {
        return 'customer-care.all_issues';
    }

    /**
     * Augment the shared view data with the list of warehouses so the All
     * Issues modal can render a warehouse picker for the "Outgoing needed?"
     * flow without an extra fetch.
     */
    protected function issueBoardIndexData(): array
    {
        $data = parent::issueBoardIndexData();
        // Dedupe by name (case-insensitive, trimmed) so that any accidental
        // duplicate rows in the `warehouses` table (e.g. two "Main Godown"
        // entries with different ids) only surface once in the All Issues
        // warehouse picker. We keep the first occurrence by id ascending,
        // which is the canonical/original record.
        //
        // We also EXCLUDE soft-deleted warehouses (`deleted_at IS NOT NULL`),
        // otherwise an archived duplicate could be picked here and then fail
        // downstream in OutgoingController::processOutgoingFromIssue(), which
        // is exactly how Shopify deductions used to silently no-op when a
        // user picked a soft-deleted warehouse. This is the *primary* guard;
        // the OutgoingController also accepts soft-deleted warehouses now to
        // recover any legacy issue rows already saved with a deleted id.
        $data['outgoingWarehouses'] = DB::table('warehouses')
            ->select('id', 'name')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get()
            ->unique(fn ($w) => mb_strtolower(trim((string) $w->name)))
            ->sortBy(fn ($w) => mb_strtolower((string) $w->name))
            ->values();
        return $data;
    }

    /** Second entry point: same datatable and APIs as All Issues, alternate shell/titles. */
    public function dispatchIssueBoard()
    {
        return view('customer-care.dispatch', $this->issueBoardIndexData());
    }

    /** Same datatable and APIs as All Issues, filtered to the "Dispatch" department only. */
    public function dispatchOnlyBoard()
    {
        return view('customer-care.dispatch_issues_only', $this->issueBoardIndexData());
    }

    /** Same data and APIs as All Issues (`dispatch_issue_issues`), alternate titles. */
    public function carrierAndClaimBoard()
    {
        return view('customer-care.carrier_and_claim', $this->issueBoardIndexData());
    }

    /** Same board as Carrier and Claim, filtered to department "Carrier Issue" (`dispatch_issue_issues`). */
    public function carrierIssueBoard()
    {
        return view('customer-care.carrier_issue', $this->issueBoardIndexData());
    }

    /** Tabulator board: same data and APIs as All Issues (`dispatch_issue_issues`), filtered to the "Chargeback" department. */
    public function chargebackBoard()
    {
        return view('customer-care.chargeback_issues', $this->issueBoardIndexData());
    }

    /** Tabulator board: same data and APIs as All Issues (`dispatch_issue_issues`), filtered to the "Shipping" department. */
    public function shippingIssuesLabelBoard()
    {
        return view('customer-care.shipping_issues_label', $this->issueBoardIndexData());
    }

    /** Same All Issues Tabulator board, locked to the "Listing" department. */
    public function listingErrorsBoard()
    {
        return view('customer-care.all_issues', $this->issueBoardIndexData() + [
            'pageTitle' => 'Listing Errors Issues',
            'addIssueButtonText' => 'Listing Errors',
            'lockedDepartment' => 'Listing',
            'hideDepartmentColumnAndFilter' => true,
            'colVisChannel' => 'listing_errors_issues',
        ]);
    }

    /** Same All Issues Tabulator board, locked to the "Pricing" department. */
    public function pricingIssuesBoard()
    {
        return view('customer-care.all_issues', $this->issueBoardIndexData() + [
            'pageTitle' => 'Pricing Issues',
            'addIssueButtonText' => 'Pricing Issues',
            'lockedDepartment' => 'Pricing',
            'hideDepartmentColumnAndFilter' => true,
            'colVisChannel' => 'pricing_issues',
        ]);
    }

    protected function issuesTable(): string
    {
        return 'dispatch_issue_issues';
    }

    protected function historyTable(): string
    {
        return 'dispatch_issue_issue_histories';
    }

    protected function moduleKey(): string
    {
        return 'dispatch_issues';
    }

    /** Dropdowns whose older saved options were one-off notes and are kept out of the lists. */
    private const RESET_DROPDOWN_FIELDS = ['what_happened', 'action', 'root_cause_found', 'root_cause_fixed'];

    /** Only options added with + after this moment are listed. */
    private const DROPDOWN_OPTIONS_SINCE = '2026-12-28 10:00:00';

    public function dropdownOptionsIndex(Request $request): JsonResponse
    {
        $fieldType = $this->normalizeFieldType((string) $request->query('field_type', ''));
        if (! in_array($fieldType, self::RESET_DROPDOWN_FIELDS, true)) {
            return parent::dropdownOptionsIndex($request);
        }

        $options = DB::table('customer_care_issue_dropdown_options')
            ->where('module_key', $this->moduleKey())
            ->where('field_type', $fieldType)
            ->where('created_at', '>=', self::DROPDOWN_OPTIONS_SINCE)
            ->orderBy('option_value')
            ->pluck('option_value')
            ->values();

        return response()->json(['data' => $options]);
    }

    public function dropdownOptionsStore(Request $request): JsonResponse
    {
        $fieldType = $this->normalizeFieldType((string) $request->input('field_type', ''));
        if (in_array($fieldType, self::RESET_DROPDOWN_FIELDS, true)) {
            $validated = $request->validate(['option_value' => 'required|string|max:60000']);
            $optionValue = trim((string) $validated['option_value']);

            // Re-adding a hidden older option brings that option back.
            $hidden = DB::table('customer_care_issue_dropdown_options')
                ->where('module_key', $this->moduleKey())
                ->where('field_type', $fieldType)
                ->whereRaw('LOWER(option_value) = ?', [strtolower($optionValue)])
                ->where(fn ($q) => $q->whereNull('created_at')->orWhere('created_at', '<', self::DROPDOWN_OPTIONS_SINCE))
                ->first();

            if ($hidden) {
                DB::table('customer_care_issue_dropdown_options')->where('id', $hidden->id)->update([
                    'option_value' => $optionValue,
                    'created_by_user_id' => auth()->id(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return response()->json(['message' => 'Option added successfully.']);
            }
        }

        return parent::dropdownOptionsStore($request);
    }

    protected function extraValidationRules(): array
    {
        return [
            'order_number'           => 'required|string|max:60000',
            'refund_amount'          => 'nullable|numeric|min:0',
            'total_loss'             => 'nullable|numeric',
            'tracking_number'        => 'nullable|string|max:60000',
            'issue_link'             => 'nullable|string|max:60000',
            // Action sub-fields (see all_issues modal)
            'refund_type'            => 'nullable|in:partial,full',
            'replacement_sku'        => 'nullable|string|max:60000',
            'replacement_qty_sending' => 'nullable|numeric|min:0',
            'outgoing_needed'        => 'nullable|boolean',
            'outgoing_warehouse_id'  => 'nullable|integer|exists:warehouses,id',
            // Replacement / Alternate Sent tracking: no length limit (TEXT column).
            'replacement_tracking'   => 'nullable|string|max:60000',
            'replacement_extra_lines'                          => 'nullable|array|max:15',
            'replacement_extra_lines.*.sku'                    => 'nullable|string|max:60000',
            'replacement_extra_lines.*.qty'                    => 'nullable|numeric|min:0',
            'replacement_extra_lines.*.tracking'               => 'nullable|string|max:60000',
            'replacement_extra_lines.*.outgoing_needed'        => 'nullable',
            'replacement_extra_lines.*.outgoing_warehouse_id'  => 'nullable|integer',
            'replacement_extra_lines.*.outgoing_processed_at'  => 'nullable|string|max:40',
            'replacement_extra_lines.*.outgoing_inventory_id'  => 'nullable|integer',
            // Carrier dropdown shown on Carrier Claims / Carrier Scan Issues. Persisted
            // on dispatch_issue_issues.issue_carrier (also the column edited inline from
            // the table). Final allow-list (USPS / UPS / FEDEX / GOFO) is enforced after
            // case-normalization in buildExtraPayload().
            'issue_carrier'          => 'nullable|string|max:20',
            // Issue? sub-fields (driven by what_happened)
            'wrong_sent_sku'         => 'nullable|string|max:60000',
            'issue_notes'            => 'nullable|string|max:60000',
            'qty_mismatch_type'      => 'nullable|in:less,more',
            'qty_sent'               => 'nullable|numeric|min:0',
            'qty_ordered'            => 'nullable|numeric|min:0',
            // Wrong Item Sent → Outgoing trigger sub-fields. Independent of the
            // Replacement action's `outgoing_*` columns so an issue can fire
            // BOTH outgoings (replacement SKU + wrongly sent SKU) on a single save.
            'wrong_sent_qty'                   => 'nullable|numeric|min:0',
            'wrong_sent_outgoing_needed'       => 'nullable|boolean',
            'wrong_sent_outgoing_warehouse_id' => 'nullable|integer|exists:warehouses,id',
            // "Why it happened" dropdown shown inside the Wrong Item Sent panel.
            // Built-in options + custom user-added options stored in
            // customer_care_issue_dropdown_options under field_type='wrong_sent_reason'.
            'wrong_sent_reason'                => 'nullable|string|max:60000',
            // Required when Responsible Dept includes "Other".
            'department_other_note'            => 'nullable|string|max:60000',
        ];
    }

    protected function buildExtraPayload(array $validated): array
    {
        $tn = isset($validated['tracking_number']) ? trim((string) $validated['tracking_number']) : '';
        $il = isset($validated['issue_link']) ? trim((string) $validated['issue_link']) : '';
        $rsku = isset($validated['replacement_sku']) ? trim((string) $validated['replacement_sku']) : '';
        $rtype = isset($validated['refund_type']) ? trim((string) $validated['refund_type']) : '';

        // Carrier dropdown — case-normalize to UPPERCASE and accept only the
        // four allow-listed values. Anything else (free-text legacy values,
        // empty string, etc.) is stored as null so the column never carries
        // an off-list value forward.
        $carrierRaw = isset($validated['issue_carrier']) ? trim((string) $validated['issue_carrier']) : '';
        $carrierUpper = $carrierRaw === '' ? '' : strtoupper($carrierRaw);
        $carrierValue = in_array($carrierUpper, ['USPS', 'UPS', 'FEDEX', 'GOFO'], true)
            ? $carrierUpper
            : null;

        // Only persist sub-fields when the matching Action is selected; otherwise
        // null them out so a previous Action's data doesn't linger after a switch.
        $action = isset($validated['action_1']) ? trim((string) $validated['action_1']) : '';
        $isRefund      = strcasecmp($action, 'Refund') === 0;
        $isReplacement = strcasecmp($action, 'Replacement') === 0 || strcasecmp($action, 'Alternate Sent') === 0;

        // Same idea for the "Issue?" sub-fields (column `what_happened`).
        // `issue_notes` is shared free-text used by both the Wrong Item Sent
        // sub-form AND the generic notes box shown for Damaged / 0 Stock /
        // custom user-added issues. Only Wrong Quantity Sent suppresses it
        // (that variant has its own structured radio + qty fields).
        $whatHappened = isset($validated['what_happened']) ? trim((string) $validated['what_happened']) : '';
        $isWrongItem  = strcasecmp($whatHappened, 'Wrong Item Sent') === 0;
        $isWrongQty   = strcasecmp($whatHappened, 'Wrong Quantity Sent') === 0;
        $wrongSku     = isset($validated['wrong_sent_sku']) ? trim((string) $validated['wrong_sent_sku']) : '';
        $issueNotes   = isset($validated['issue_notes']) ? trim((string) $validated['issue_notes']) : '';
        $qtyType      = isset($validated['qty_mismatch_type']) ? trim((string) $validated['qty_mismatch_type']) : '';

        $payload = [
            'order_number'            => isset($validated['order_number']) ? trim((string) $validated['order_number']) : null,
            'refund_amount'           => $isRefund && isset($validated['refund_amount']) ? (float) $validated['refund_amount'] : null,
            'refund_type'             => $isRefund && in_array($rtype, ['partial', 'full'], true) ? $rtype : null,
            'tracking_number'         => $tn !== '' ? $tn : null,
            'issue_link'              => $il !== '' ? $il : null,
            'replacement_sku'         => $rsku !== '' ? $rsku : null,
            'replacement_qty_sending' => isset($validated['replacement_qty_sending']) && $validated['replacement_qty_sending'] !== ''
                ? (float) $validated['replacement_qty_sending']
                : null,
            'outgoing_needed'         => (bool) ($validated['outgoing_needed'] ?? false),
            'outgoing_warehouse_id'   => (bool) ($validated['outgoing_needed'] ?? false) && isset($validated['outgoing_warehouse_id'])
                ? (int) $validated['outgoing_warehouse_id']
                : null,
            // Issue? sub-fields:
            'wrong_sent_sku'          => $isWrongItem && $wrongSku !== '' ? $wrongSku : null,
            'issue_notes'             => (! $isWrongQty && $issueNotes !== '') ? $issueNotes : null,
            'qty_mismatch_type'       => $isWrongQty && in_array($qtyType, ['less', 'more'], true) ? $qtyType : null,
            'qty_sent'                => $isWrongQty && isset($validated['qty_sent']) && $validated['qty_sent'] !== '' ? (float) $validated['qty_sent'] : null,
            'qty_ordered'             => $isWrongQty && isset($validated['qty_ordered']) && $validated['qty_ordered'] !== '' ? (float) $validated['qty_ordered'] : null,
        ];

        if (Schema::hasColumn($this->issuesTable(), 'replacement_extra_lines')) {
            $extraLines = $this->parseReplacementExtraLines($validated['replacement_extra_lines'] ?? null);
            $payload['replacement_extra_lines'] = $extraLines === [] ? null : json_encode($extraLines);
        }

        // Wrong Item Sent → outgoing pipeline (independent of Replacement
        // outgoing). Only persist these when Wrong Item Sent is the active
        // sub-section so a switch to a different "Issue?" type clears them.
        if (Schema::hasColumn($this->issuesTable(), 'wrong_sent_qty')) {
            $wrongQtyRaw = $validated['wrong_sent_qty'] ?? null;
            $payload['wrong_sent_qty'] = $isWrongItem && $wrongQtyRaw !== null && $wrongQtyRaw !== ''
                ? (float) $wrongQtyRaw
                : null;
        }
        if (Schema::hasColumn($this->issuesTable(), 'wrong_sent_outgoing_needed')) {
            $payload['wrong_sent_outgoing_needed'] = $isWrongItem
                ? (bool) ($validated['wrong_sent_outgoing_needed'] ?? false)
                : false;
        }
        if (Schema::hasColumn($this->issuesTable(), 'wrong_sent_outgoing_warehouse_id')) {
            $payload['wrong_sent_outgoing_warehouse_id'] =
                $isWrongItem
                && (bool) ($validated['wrong_sent_outgoing_needed'] ?? false)
                && isset($validated['wrong_sent_outgoing_warehouse_id'])
                && $validated['wrong_sent_outgoing_warehouse_id'] !== ''
                    ? (int) $validated['wrong_sent_outgoing_warehouse_id']
                    : null;
        }
        if (Schema::hasColumn($this->issuesTable(), 'wrong_sent_reason')) {
            $reasonRaw = isset($validated['wrong_sent_reason']) ? trim((string) $validated['wrong_sent_reason']) : '';
            $payload['wrong_sent_reason'] = $isWrongItem && $reasonRaw !== '' ? $reasonRaw : null;
        }

        // Only persist `issue_carrier` when the column actually exists on the
        // table — guards against running on schemas that pre-date the carrier
        // migration (which would throw on insert/update).
        if (Schema::hasColumn($this->issuesTable(), 'issue_carrier')) {
            $payload['issue_carrier'] = $carrierValue;
        }

        // Responsible Dept → Other note. Cleared unless "Other" is among the
        // selected departments so a prior note doesn't linger after a switch.
        if (Schema::hasColumn($this->issuesTable(), 'department_other_note')) {
            $deptList = CustomerCareDepartments::normalizeStringList(
                is_array($validated['department'] ?? null)
                    ? $validated['department']
                    : []
            );
            $hasOther = in_array('Other', $deptList, true);
            $otherNote = isset($validated['department_other_note'])
                ? trim((string) $validated['department_other_note'])
                : '';
            $payload['department_other_note'] = ($hasOther && $otherNote !== '') ? $otherNote : null;
        }

        if (request()->exists('total_loss')) {
            $lossRaw = request()->input('total_loss');
            $payload['total_loss'] = ($lossRaw === null || $lossRaw === '') ? null : (float) $lossRaw;
        }

        return $payload;
    }

    /**
     * Resolve a warehouse name from its id, caching the full id→name map for
     * the request. Uses the query builder (not Eloquent) so soft-deleted
     * warehouses are still resolved — the outgoing picker hides them, but a
     * previously saved issue may still reference one and the edit modal needs
     * the name to re-inject the option.
     */
    private ?array $warehouseNameMap = null;

    private function warehouseNameById($id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }
        if ($this->warehouseNameMap === null) {
            $this->warehouseNameMap = DB::table('warehouses')
                ->pluck('name', 'id')
                ->map(fn ($n) => (string) $n)
                ->toArray();
        }
        return $this->warehouseNameMap[(int) $id] ?? null;
    }

    protected function extraRowFields(object $row): array
    {
        return array_merge(
            $this->dispatchImageSliceIfPresent($row, $this->issuesTable()),
            [
                'order_number'            => $row->order_number ?? null,
                'refund_amount'           => $row->refund_amount !== null ? (float) $row->refund_amount : null,
                'refund_type'             => $row->refund_type ?? null,
                'total_loss'              => $row->total_loss !== null ? (float) $row->total_loss : null,
                'tracking_number'         => $row->tracking_number ?? null,
                'issue_link'              => $row->issue_link ?? null,
                'group_id'                => $row->group_id ?? null,
                'replacement_sku'         => $row->replacement_sku ?? null,
                'replacement_qty_sending' => isset($row->replacement_qty_sending) && $row->replacement_qty_sending !== null ? (float) $row->replacement_qty_sending : null,
                'outgoing_needed'         => (bool) ($row->outgoing_needed ?? false),
                'outgoing_warehouse_id'   => isset($row->outgoing_warehouse_id) && $row->outgoing_warehouse_id !== null ? (int) $row->outgoing_warehouse_id : null,
                // Name (incl. soft-deleted / de-duped warehouses) so the edit
                // modal can re-inject the saved option even when it's not in the
                // filtered picker — otherwise the select renders blank on edit.
                'outgoing_warehouse_name' => $this->warehouseNameById($row->outgoing_warehouse_id ?? null),
                'outgoing_processed_at'   => $row->outgoing_processed_at ?? null,
                'outgoing_inventory_id'   => isset($row->outgoing_inventory_id) && $row->outgoing_inventory_id !== null ? (int) $row->outgoing_inventory_id : null,
                'replacement_extra_lines' => $this->presentReplacementExtraLines($row->replacement_extra_lines ?? null),
                // Issue? sub-fields:
                'wrong_sent_sku'          => $row->wrong_sent_sku ?? null,
                'issue_notes'             => $row->issue_notes ?? null,
                'qty_mismatch_type'       => $row->qty_mismatch_type ?? null,
                'qty_sent'                => isset($row->qty_sent) && $row->qty_sent !== null ? (float) $row->qty_sent : null,
                'qty_ordered'             => isset($row->qty_ordered) && $row->qty_ordered !== null ? (float) $row->qty_ordered : null,
                // Wrong Item Sent → outgoing trigger sub-fields. The processed_at /
                // inventory_id pair lets the modal lock the checkbox so a re-save
                // never double-decrements Shopify.
                'wrong_sent_qty'                   => isset($row->wrong_sent_qty) && $row->wrong_sent_qty !== null ? (float) $row->wrong_sent_qty : null,
                'wrong_sent_outgoing_needed'       => (bool) ($row->wrong_sent_outgoing_needed ?? false),
                'wrong_sent_outgoing_warehouse_id' => isset($row->wrong_sent_outgoing_warehouse_id) && $row->wrong_sent_outgoing_warehouse_id !== null ? (int) $row->wrong_sent_outgoing_warehouse_id : null,
                'wrong_sent_outgoing_warehouse_name' => $this->warehouseNameById($row->wrong_sent_outgoing_warehouse_id ?? null),
                'wrong_sent_outgoing_processed_at' => $row->wrong_sent_outgoing_processed_at ?? null,
                'wrong_sent_outgoing_inventory_id' => isset($row->wrong_sent_outgoing_inventory_id) && $row->wrong_sent_outgoing_inventory_id !== null ? (int) $row->wrong_sent_outgoing_inventory_id : null,
                // "Why it happened" reason for the Wrong Item Sent panel.
                'wrong_sent_reason'                => $row->wrong_sent_reason ?? null,
                'department_other_note'            => $row->department_other_note ?? null,
            ],
            $this->dispatchClaimCarrierRowSlice($row, $this->issuesTable())
        );
    }

    protected function extraHistoryRowFields(object $row): array
    {
        return array_merge(
            $this->dispatchImageSliceIfPresent($row, $this->historyTable()),
            [
                'tracking_number' => $row->tracking_number ?? null,
                'issue_link'      => $row->issue_link ?? null,
            ],
            $this->dispatchClaimCarrierRowSlice($row, $this->historyTable())
        );
    }

    protected function validateIssueAttachments(Request $request): void
    {
        $request->validate([
            'image_1' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp|max:10240',
            'image_2' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp|max:10240',
        ]);
    }

    protected function afterIssueInsert(int $issueId, Request $request): void
    {
        $paths = $this->persistDispatchImagesToDir($request, 'issues/'.$issueId, null);
        if ($paths === []) {
            return;
        }

        DB::table($this->issuesTable())->where('id', $issueId)->update($paths);
        $hid = DB::table($this->historyTable())
            ->where('orders_on_hold_issue_id', $issueId)
            ->where('event_type', 'created')
            ->orderByDesc('id')
            ->value('id');
        if ($hid) {
            DB::table($this->historyTable())->where('id', $hid)->update($paths);
        }
    }

    protected function afterIssueUpdate(int $issueId, Request $request, object $existingIssueRow): void
    {
        $paths = $this->persistDispatchImagesToDir($request, 'issues/'.$issueId, $existingIssueRow);
        if ($paths === []) {
            return;
        }

        DB::table($this->issuesTable())->where('id', $issueId)->update($paths);
        $hid = DB::table($this->historyTable())->where('orders_on_hold_issue_id', $issueId)->orderByDesc('id')->value('id');
        if ($hid) {
            DB::table($this->historyTable())->where('id', $hid)->update($paths);
        }
    }

    /**
     * @return array<string, string|null>
     */
    private function dispatchImageSliceIfPresent(object $row, string $table): array
    {
        $flags = $this->schemaFlags();
        $key = $table === $this->historyTable() ? 'history_has_image' : 'issues_has_image';
        if (empty($flags[$key])) {
            return [];
        }

        $p1 = $row->image_1_path ?? null;
        $p2 = $row->image_2_path ?? null;

        return [
            'image_1_path' => $p1,
            'image_2_path' => $p2,
            'image_1_url'  => $this->publicIssueImageUrl($p1),
            'image_2_url'  => $this->publicIssueImageUrl($p2),
        ];
    }

    private function publicIssueImageUrl(?string $path): ?string
    {
        if ($path === null || trim((string) $path) === '') {
            return null;
        }

        $path = str_replace('\\', '/', trim((string) $path));
        $path = ltrim($path, '/');

        // Use the current request’s root URL so <img src> works when APP_URL
        // does not match the browser host (e.g. localhost vs 127.0.0.1) or when
        // the app is served from a subpath.
        if (app()->bound('request') && request() && ! app()->runningInConsole()) {
            return rtrim(request()->root(), '/') . '/storage/' . $path;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * @return array<string, string>
     */
    private function persistDispatchImagesToDir(Request $request, string $relativeDir, ?object $existingRow): array
    {
        if (! Schema::hasColumn($this->issuesTable(), 'image_1_path')) {
            return [];
        }

        $disk = 'public';
        $prefix = 'customer-care/dispatch-issues/'.$relativeDir;
        $out = [];

        foreach ([
            'image_1' => 'image_1_path',
            'image_2' => 'image_2_path',
        ] as $field => $column) {
            if (! $request->hasFile($field)) {
                continue;
            }
            $old = $existingRow ? ($existingRow->{$column} ?? null) : null;
            if (is_string($old) && $old !== '' && Storage::disk($disk)->exists($old)) {
                Storage::disk($disk)->delete($old);
            }
            $out[$column] = $request->file($field)->store($prefix, $disk);
        }

        return $out;
    }

    protected function csvImportColumnMap(): array
    {
        return [
            'tracking_number' => ['tracking_number', 'tracking', 'tracking number'],
            'issue_link'      => ['issue_link', 'link', 'url'],
            'issue_carrier'   => ['issue_carrier', 'carrier'],
            'claimable'       => ['claimable', 'claimable?'],
            'claimable_remark' => ['claimable_remark', 'claimable remark', 'not claimable reason', 'notes', 'remark'],
            'claim_filed'     => ['claim_filed', 'claim filed'],
            'amp_usd'         => ['amp_usd', 'amt $', 'amt$', 'amt usd', 'amt'],
            'amt_rec'         => ['amt_rec', 'amt rec', 'amount received', 'amt received'],
            'claim_received'  => ['claim_received', 'claim recd', 'claim received'],
        ];
    }

    protected function csvImportExtraPayload(callable $get): array
    {
        $issuesTable = $this->issuesTable();

        $payload = [
            'tracking_number' => self::csvNonEmpty($get('tracking_number')),
            'issue_link'      => self::csvNonEmpty($get('issue_link')),
        ];

        if (Schema::hasColumn($issuesTable, 'issue_carrier')) {
            $payload['issue_carrier'] = self::csvNonEmpty($get('issue_carrier'), 20);
        }
        if (Schema::hasColumn($issuesTable, 'claimable')) {
            $claimableRaw = $get('claimable');
            $payload['claimable'] = trim((string) ($claimableRaw ?? '')) === ''
                ? true
                : self::csvParseBool($claimableRaw);
        }
        if (Schema::hasColumn($issuesTable, 'claimable_remark')) {
            $payload['claimable_remark'] = self::clampToMaxWords($get('claimable_remark'), 50);
        }
        if (Schema::hasColumn($issuesTable, 'claim_filed')) {
            $payload['claim_filed'] = self::csvParseBool($get('claim_filed'));
        }
        if (Schema::hasColumn($issuesTable, 'amp_usd')) {
            $payload['amp_usd'] = self::csvNonEmpty($get('amp_usd'), 6);
        }
        if (Schema::hasColumn($issuesTable, 'amt_rec')) {
            $payload['amt_rec'] = self::csvNonEmpty($get('amt_rec'), 6);
        }
        if (Schema::hasColumn($issuesTable, 'claim_received')) {
            $payload['claim_received'] = self::csvParseBool($get('claim_received'));
        }

        return $payload;
    }

    /** Trim, collapse whitespace, keep at most $maxWords words. Null when blank. */
    private static function clampToMaxWords(?string $raw, int $maxWords = 50): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) ($raw ?? '')) ?? '');
        if ($v === '') {
            return null;
        }
        $words = preg_split('/\s+/u', $v, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($words) > $maxWords) {
            $v = implode(' ', array_slice($words, 0, $maxWords));
        }

        return $v;
    }

    /** Trim → null when blank, optionally cap to a max length. */
    private static function csvNonEmpty(?string $raw, ?int $max = null): ?string
    {
        $v = trim((string) ($raw ?? ''));
        if ($v === '') {
            return null;
        }
        if ($max !== null && $max > 0) {
            $v = mb_substr($v, 0, $max);
        }
        return $v;
    }

    /** Parse common boolean spellings from CSV cells (yes/no, true/false, 1/0, y/n). */
    private static function csvParseBool(?string $raw): bool
    {
        $v = strtolower(trim((string) ($raw ?? '')));
        if ($v === '') {
            return false;
        }
        return in_array($v, ['1', 'true', 'yes', 'y', 't'], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function dispatchClaimCarrierRowSlice(object $row, string $table): array
    {
        $flags = $this->schemaFlags();
        $key = $table === $this->historyTable() ? 'history_has_claim' : 'issues_has_claim';
        if (empty($flags[$key])) {
            return [];
        }

        $amp = $row->amp_usd ?? null;
        $amtRec = $row->amt_rec ?? null;

        $slice = [
            'claim_filed' => (bool) ($row->claim_filed ?? false),
            'amp_usd' => $amp !== null && trim((string) $amp) !== '' ? (string) $amp : null,
            'amt_rec' => $amtRec !== null && trim((string) $amtRec) !== '' ? (string) $amtRec : null,
            'claim_received' => (bool) ($row->claim_received ?? false),
            'issue_carrier' => isset($row->issue_carrier) && $row->issue_carrier !== null && trim((string) $row->issue_carrier) !== ''
                ? trim((string) $row->issue_carrier)
                : null,
        ];

        if (Schema::hasColumn($table, 'claimable')) {
            $slice['claimable'] = (bool) ($row->claimable ?? true);
        }
        if (property_exists($row, 'claimable_remark')) {
            $remark = trim((string) ($row->claimable_remark ?? ''));
            $slice['claimable_remark'] = $remark !== '' ? $remark : null;
        }
        if ($table === $this->issuesTable() && isset($row->id)) {
            // Recd requests waiting for the president, and who approved the received ones.
            $this->pendingRecd ??= \App\Services\CustomerCare\CarrierClaimLedger::pendingByIssue();
            $p = $this->pendingRecd[(int) $row->id] ?? null;
            $slice['claim_recd_status'] = $p ? 'pending' : '';
            $slice['claim_recd_by'] = $p ? ($p['claimed_by_name'] ?: ($p['claimed_by_email'] ?? null)) : null;
            $slice['claim_recd_requested_at_display'] = $p ? $this->formatClaimDate($p['requested_at'] ?? null) : null;
        }
        $dateKey = $table === $this->historyTable() ? 'history_has_claim_dates' : 'issues_has_claim_dates';
        if (! empty($flags[$dateKey])) {
            $slice['claim_filed_at'] = $row->claim_filed_at ?? null;
            $slice['claim_filed_at_display'] = $this->formatClaimDate($row->claim_filed_at ?? null);
            $slice['claim_received_at'] = $row->claim_received_at ?? null;
            $slice['claim_received_at_display'] = $this->formatClaimDate($row->claim_received_at ?? null);
        }

        return $slice;
    }

    /** @var array<int, array<string, mixed>>|null pending Recd requests by issue id (one query per request) */
    private ?array $pendingRecd = null;

    private function formatClaimDate(mixed $raw): ?string
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($raw)->timezone(config('app.timezone'))->format('d-m-Y H:i');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function snapshotIssueToHistory(int $issueId, string $eventType = 'updated'): void
    {
        $issue = DB::table($this->issuesTable())->where('id', $issueId)->first();
        if (! $issue) {
            return;
        }

        $user = auth()->user();
        $now = now();
        $histCols = Schema::getColumnListing($this->historyTable());
        $payload = [];
        foreach ((array) $issue as $key => $value) {
            if ($key === 'id') {
                continue;
            }
            if (in_array($key, $histCols, true)) {
                $payload[$key] = $value;
            }
        }
        $payload['orders_on_hold_issue_id'] = $issueId;
        $payload['event_type'] = $eventType;
        $payload['revision_no'] = ((int) DB::table($this->historyTable())
            ->where('orders_on_hold_issue_id', $issueId)
            ->max('revision_no')) + 1;
        $payload['created_by'] = trim((string) ($user?->name ?? 'System')) ?: 'System';
        if (in_array('created_by_user_id', $histCols, true)) {
            $payload['created_by_user_id'] = $user?->id;
        }
        if (in_array('logged_at', $histCols, true)) {
            $payload['logged_at'] = $now;
        }
        $payload['created_at'] = $now;
        $payload['updated_at'] = $now;

        DB::table($this->historyTable())->insert($payload);
    }

    private static function parseAmpUsdAmount(mixed $raw): float
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '') {
            return 0.0;
        }
        $s = preg_replace('/[^0-9.\-]/', '', $s) ?? '';
        if ($s === '' || $s === '.' || $s === '-') {
            return 0.0;
        }
        $v = (float) $s;

        return is_finite($v) ? round($v, 2) : 0.0;
    }

    public function claimsStats(Request $request): JsonResponse
    {
        $empty = [
            'filed' => ['count' => 0, 'amount' => 0.0],
            'pending' => ['count' => 0, 'amount' => 0.0],
            'received' => ['count' => 0, 'amount' => 0.0],
        ];
        if (! Schema::hasColumn($this->issuesTable(), 'claim_filed')) {
            return response()->json($empty);
        }

        $department = trim((string) $request->query('department', 'Carrier'));
        if ($department === '') {
            $department = 'Carrier';
        }

        $query = DB::table($this->issuesTable())
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            });
        CustomerCareDepartments::applyWhereDepartmentMatches($query, 'department', $department);
        $hasAmtRec = Schema::hasColumn($this->issuesTable(), 'amt_rec');
        $rows = $query->get(array_merge(['claim_filed', 'claim_received', 'amp_usd'], $hasAmtRec ? ['amt_rec'] : []));

        $filedC = 0;
        $filedA = 0.0;
        $pendingC = 0;
        $pendingA = 0.0;
        $receivedC = 0;
        $receivedA = 0.0;
        $receivedIncBase = 0.0;
        foreach ($rows as $r) {
            $amt = self::parseAmpUsdAmount($r->amp_usd ?? null);
            $filed = (bool) ($r->claim_filed ?? false);
            $rec = (bool) ($r->claim_received ?? false);
            if ($filed) {
                $filedC++;
                $filedA += $amt;
            }
            if ($filed && ! $rec) {
                $pendingC++;
                $pendingA += $amt;
            }
            if ($rec) {
                $receivedC++;
                // The Recd box shows the amount actually received (Amt Rec); Incentive still uses the AMT $ column.
                $receivedA += self::parseAmpUsdAmount($r->amt_rec ?? null);
                $receivedIncBase += $amt;
            }
        }

        return response()->json([
            'filed' => ['count' => $filedC, 'amount' => round($filedA, 2)],
            'pending' => ['count' => $pendingC, 'amount' => round($pendingA, 2)],
            'received' => ['count' => $receivedC, 'amount' => round($receivedA, 2), 'incentive_base' => round($receivedIncBase, 2)],
        ]);
    }

    /** Incentive badge history dot: L30 claims-received snapshots saved on the 1st of every month. */
    public function incentiveHistory(Request $request): JsonResponse
    {
        $department = trim((string) $request->query('department', 'Carrier')) ?: 'Carrier';

        return response()->json([
            'rate' => \App\Services\CustomerCare\CarrierClaimIncentive::RATE,
            'history' => \App\Services\CustomerCare\CarrierClaimIncentive::history($department),
        ]);
    }

    public function updateClaimFiled(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'claim_filed')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['claim_filed' => 'required|boolean']);
        $next = (bool) $validated['claim_filed'];

        $existing = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->first();
        if (! $existing) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $updates = ['claim_filed' => $next, 'updated_at' => now()];
        if (Schema::hasColumn($this->issuesTable(), 'claim_filed_at')) {
            $updates['claim_filed_at'] = $next
                ? ($existing->claim_filed_at ?: now())
                : null;
        }

        DB::table($this->issuesTable())->where('id', $id)->update($updates);
        $this->snapshotIssueToHistory($id, 'updated');

        $fresh = DB::table($this->issuesTable())->where('id', $id)->first();

        return response()->json([
            'message' => 'Updated.',
            'claim_filed' => $next,
            'claim_filed_at' => $fresh->claim_filed_at ?? null,
            'claim_filed_at_display' => $this->formatClaimDate($fresh->claim_filed_at ?? null),
        ]);
    }

    public function updateNfe(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'nfe')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['nfe' => 'nullable|in:yes,no']);
        $next = $validated['nfe'] ?? null;

        $updated = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['nfe' => $next, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        return response()->json(['message' => 'Updated.', 'nfe' => $next]);
    }

    /** Inline-edit endpoint for the "Resolved" dropdown (yes = resolved, no = not resolved). */
    public function updateResolved(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'resolved')) {
            return response()->json(['message' => 'Not available. Run php artisan migrate.'], 503);
        }
        $validated = $request->validate(['resolved' => 'required|in:yes,no']);
        $next = $validated['resolved'];

        $updated = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['resolved' => $next, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        return response()->json(['message' => 'Updated.', 'resolved' => $next]);
    }

    public function updateClaimable(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'claimable')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['claimable' => 'required|boolean']);
        $next = (bool) $validated['claimable'];

        $updated = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['claimable' => $next, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        return response()->json(['message' => 'Updated.', 'claimable' => $next]);
    }

    /**
     * Inline-edit endpoint for the "Notes" column beside Claimable on the
     * Carrier Claims board — reason the case is not claimable (50 words max).
     */
    public function updateClaimableRemark(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'claimable_remark')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['claimable_remark' => 'nullable|string|max:60000']);
        $value = self::clampToMaxWords($validated['claimable_remark'] ?? null, 50);

        $updated = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['claimable_remark' => $value, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        return response()->json(['message' => 'Updated.', 'claimable_remark' => $value]);
    }

    /**
     * Claim Recd dot (Carrier Claims).
     *   action=request  anybody: asks for the claim to be marked received; it waits for president@5core.com
     *                   (the president marks it received straight away)
     *   action=approve  president only: a waiting request becomes received
     *   action=reject   president only: a waiting request is refused (it can be requested again)
     *   action=revert   president only: a received claim is switched off (it stays in the history)
     * A received claim is never switched off by anybody else, so the dot cannot flip back to red by a stray click.
     */
    public function updateClaimReceived(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'claim_received')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['action' => 'required|in:request,approve,reject,revert']);
        $action = $validated['action'];
        $user = $request->user();
        $isPresident = \App\Services\CustomerCare\CarrierClaimLedger::isPresident($user);

        $existing = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->first();
        if (! $existing) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $ledger = \App\Services\CustomerCare\CarrierClaimLedger::class;
        $row = $ledger::find($id);
        $received = (bool) ($existing->claim_received ?? false);
        $pending = $row && ($row['status'] ?? '') === 'pending';

        $markReceived = function () use ($id, $existing, $user, $ledger) {
            $updates = ['claim_received' => true, 'updated_at' => now()];
            if (Schema::hasColumn($this->issuesTable(), 'claim_received_at')) {
                $updates['claim_received_at'] = $existing->claim_received_at ?: now();
            }
            DB::table($this->issuesTable())->where('id', $id)->update($updates);
            $fresh = DB::table($this->issuesTable())->where('id', $id)->first();
            $ledger::approve($fresh, $user);
        };

        if ($action === 'request') {
            if ($received) {
                return response()->json(['message' => 'This claim is already marked as received.'], 409);
            }
            if ($pending) {
                return response()->json(['message' => 'Already waiting for approval by '.$ledger::PRESIDENT_EMAIL.'.'], 409);
            }
            if ($isPresident) {
                $markReceived();
            } else {
                $ledger::request($existing, $user);
            }
        } elseif (! $isPresident) {
            return response()->json(['message' => 'Only '.$ledger::PRESIDENT_EMAIL.' can do this.'], 403);
        } elseif ($action === 'approve') {
            if (! $pending) {
                return response()->json(['message' => 'There is no request waiting for approval.'], 409);
            }
            $markReceived();
        } elseif ($action === 'reject') {
            if (! $pending) {
                return response()->json(['message' => 'There is no request waiting for approval.'], 409);
            }
            $ledger::reject($id, $user);
        } else { // revert
            if (! $received) {
                return response()->json(['message' => 'This claim is not marked as received.'], 409);
            }
            $updates = ['claim_received' => false, 'updated_at' => now()];
            if (Schema::hasColumn($this->issuesTable(), 'claim_received_at')) {
                $updates['claim_received_at'] = null;
            }
            DB::table($this->issuesTable())->where('id', $id)->update($updates);
            $ledger::revert($id, $user);
        }

        $this->snapshotIssueToHistory($id, 'updated');
        $fresh = DB::table($this->issuesTable())->where('id', $id)->first();

        return response()->json([
            'message' => 'Updated.',
            'claim_received' => (bool) ($fresh->claim_received ?? false),
            'claim_received_at' => $fresh->claim_received_at ?? null,
            'claim_received_at_display' => $this->formatClaimDate($fresh->claim_received_at ?? null),
        ] + $this->claimRecdSlice($id));
    }

    /**
     * Who asked for / approved the Recd of an issue, for the dot and its tooltip.
     *
     * @return array<string, mixed>
     */
    private function claimRecdSlice(int $issueId): array
    {
        $row = \App\Services\CustomerCare\CarrierClaimLedger::find($issueId);
        $status = (string) ($row['status'] ?? '');
        $fmt = fn ($v) => $v ? $this->formatClaimDate($v) : null;

        return [
            'claim_recd_status' => $status === 'pending' ? 'pending' : '',
            'claim_recd_by' => $row['claimed_by_name'] ?? ($row['claimed_by_email'] ?? null),
            'claim_recd_requested_at_display' => $fmt($row['requested_at'] ?? null),
            'claim_recd_approved_by' => $status === 'received' ? ($row['decided_by_name'] ?? ($row['decided_by_email'] ?? null)) : null,
        ];
    }

    /**
     * GET claims-ledger?department=&from=&to=&carrier=
     * The permanent history of received claims and the incentive earned, between two dates (by the day the claim was
     * received), with who claimed each one and the amount. Also the requests still waiting for the president.
     */
    public function claimsLedger(Request $request): JsonResponse
    {
        $department = trim((string) $request->query('department', 'Carrier')) ?: 'Carrier';
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('from', '')) ? (string) $request->query('from') : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('to', '')) ? (string) $request->query('to') : null;
        $carrier = trim((string) $request->query('carrier', ''));

        return response()->json(\App\Services\CustomerCare\CarrierClaimLedger::report($department, $from, $to, $carrier !== '' ? $carrier : null) + [
            'rate' => \App\Services\CustomerCare\CarrierClaimIncentive::RATE,
            'is_president' => \App\Services\CustomerCare\CarrierClaimLedger::isPresident($request->user()),
            'president_email' => \App\Services\CustomerCare\CarrierClaimLedger::PRESIDENT_EMAIL,
        ]);
    }

    public function updateAmpUsd(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'amp_usd')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['amp_usd' => 'nullable|string|max:6']);
        $raw = isset($validated['amp_usd']) ? trim((string) $validated['amp_usd']) : '';
        $value = $raw === '' ? null : $raw;

        $updated = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['amp_usd' => $value, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        return response()->json(['message' => 'Updated.', 'amp_usd' => $value]);
    }

    /**
     * Inline-edit endpoint for the "Amt Rec" (Amount Received) column on the
     * Carrier & Claim board. Mirrors `updateAmpUsd` — same 6-char free-text
     * field, same archive guard.
     */
    public function updateAmtRec(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'amt_rec')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['amt_rec' => 'nullable|string|max:6']);
        $raw = isset($validated['amt_rec']) ? trim((string) $validated['amt_rec']) : '';
        $value = $raw === '' ? null : $raw;

        $updated = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['amt_rec' => $value, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        // A claim that is already approved as received keeps its recorded amount (and incentive) in step.
        \App\Services\CustomerCare\CarrierClaimLedger::syncAmount($id, $value);

        return response()->json(['message' => 'Updated.', 'amt_rec' => $value]);
    }

    public function updateIssueCarrier(Request $request, int $id): JsonResponse
    {
        if (! Schema::hasColumn($this->issuesTable(), 'issue_carrier')) {
            return response()->json(['message' => 'Not available.'], 503);
        }
        $validated = $request->validate(['issue_carrier' => 'nullable|string|max:20']);
        $raw = isset($validated['issue_carrier']) ? trim((string) $validated['issue_carrier']) : '';
        if ($raw === '') {
            $normalized = null;
        } else {
            $normalized = strtoupper($raw);
            if (! in_array($normalized, ['USPS', 'UPS', 'FEDEX', 'GOFO'], true)) {
                return response()->json(['message' => 'Invalid carrier.'], 422);
            }
        }

        $updated = DB::table($this->issuesTable())
            ->where('id', $id)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->update(['issue_carrier' => $normalized, 'updated_at' => now()]);

        if ($updated === 0) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        return response()->json(['message' => 'Updated.', 'issue_carrier' => $normalized]);
    }

    /**
     * Replacement / Alternate-Sent SKU lookup for the Action sub-section.
     * Image is sourced from product_master (`Values.image_path` JSON, then
     * main_image / image1 as fallbacks). The available quantity is the only
     * field we read from `shopify_skus.inv` on this page — by explicit
     * product decision.
     */
    public function replacementSkuDetails(Request $request): JsonResponse
    {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['found' => false, 'message' => 'SKU is required.'], 422);
        }

        $pm = DB::table('product_master')
            ->select('sku', 'parent', 'main_image', 'image1', 'Values as values_json')
            ->where('sku', $sku)
            ->first();

        $qtyAvailable = (float) DB::table('shopify_skus')
            ->where('sku', $sku)
            ->value(DB::raw('COALESCE(inv, 0)'));

        $normalizeImage = static function ($path) {
            $p = trim((string) ($path ?? ''));
            if ($p === '') return null;
            if (preg_match('/^(https?:)?\/\//i', $p) || str_starts_with($p, 'data:')) return $p;
            return '/' . ltrim($p, '/');
        };

        $valuesImage = null;
        if ($pm && isset($pm->values_json) && is_string($pm->values_json) && trim($pm->values_json) !== '') {
            $decoded = json_decode($pm->values_json, true);
            if (is_array($decoded)) {
                $valuesImage = $decoded['image_path'] ?? null;
            }
        }

        $imageUrl = $normalizeImage($valuesImage)
            ?? $normalizeImage($pm?->main_image ?? null)
            ?? $normalizeImage($pm?->image1 ?? null);

        return response()->json([
            'found'         => (bool) $pm,
            'sku'           => $sku,
            'parent'        => $pm?->parent,
            'qty_available' => $qtyAvailable,
            'image_url'     => $imageUrl,
        ]);
    }

    /**
     * Override skuDetails so the All Issues modal autocomplete uses ONLY
     * product_master — no shopify_skus inventory lookup. Returns parent and
     * an image URL from the internal catalogue. qty is left at 0; the user
     * enters Order QTY manually in the modal.
     */
    public function skuDetails(Request $request): JsonResponse
    {
        $sku = trim((string) $request->query('sku', ''));
        if ($sku === '') {
            return response()->json(['found' => false, 'message' => 'SKU is required.'], 422);
        }

        $row = DB::table('product_master')
            ->select('sku', 'parent', 'Values as values_json', 'main_image', 'image1')
            ->where('sku', $sku)
            ->first();

        if (! $row) {
            return response()->json(['found' => false, 'message' => 'SKU not found.']);
        }

        $normalizeImage = static function ($path) {
            $p = trim((string) ($path ?? ''));
            if ($p === '') {
                return null;
            }
            if (preg_match('/^(https?:)?\/\//i', $p) || str_starts_with($p, 'data:')) {
                return $p;
            }
            return '/' . ltrim($p, '/');
        };

        $values = [];
        if (isset($row->values_json) && is_string($row->values_json) && trim($row->values_json) !== '') {
            $decoded = json_decode($row->values_json, true);
            if (is_array($decoded)) {
                $values = $decoded;
            }
        }

        $imageUrl = $normalizeImage($values['image_path'] ?? null)
            ?? $normalizeImage($row->main_image ?? null)
            ?? $normalizeImage($row->image1 ?? null);

        return response()->json([
            'found'     => true,
            'sku'       => $row->sku,
            'parent'    => $row->parent,
            'qty'       => 0,
            'image_url' => $imageUrl,
        ]);
    }

    /**
     * Normalize a SKU for the amazon_datsheets lookup. Delegates to the
     * canonical `AmazonDatasheet::normalizeSkuForLookup` so the Loss column
     * resolves prices through the exact same rules as the amazon-tabulator
     * view (uppercase, NBSP→space, trim, strip all spaces, fold trailing
     * piece-count spellings "2 PCS"/"2PCS"/"2PIECES" → "2PC").
     */
    private static function normalizeSkuForAmazonLookup(?string $sku): string
    {
        return AmazonDatasheet::normalizeSkuForLookup($sku);
    }

    /**
     * Build a `normalized-sku => price (float)` map by reading
     * `amazon_datsheets.price` using the same model + normalization as
     * amazon-tabulator-view, so a SKU that resolves to a price there resolves
     * to the same price here. Returns `[]` if the table is missing.
     *
     * Note: We intentionally load the entire datasheet (≈1k rows) and key
     * by normalized SKU, rather than filtering by `whereIn($rawSkus)`. That
     * mirrors amazon-tabulator-view's approach (line ~154 of
     * `OverallAmazonController::getViewAmazonData`) and protects against the
     * SQL filter missing rows whose stored SKU has different whitespace
     * than the issue row.
     *
     * @param  array<int, string>  $rawSkus  Unused (kept for signature parity);
     *                                       caller may pass [] safely.
     * @return array<string, float>
     */
    private function buildAmazonPriceMap(array $rawSkus): array
    {
        $map = [];
        if (! Schema::hasTable('amazon_datsheets')) {
            return $map;
        }

        AmazonDatasheet::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->select('sku', 'price')
            ->get()
            ->each(function ($r) use (&$map) {
                $key = AmazonDatasheet::normalizeSkuForLookup($r->sku ?? '');
                if ($key === '') {
                    return;
                }
                $price = is_numeric($r->price) ? (float) $r->price : 0.0;
                if ($price <= 0) {
                    return;
                }
                // First price wins. Schema unique-constrains sku, so this is
                // really just defensive against post-normalization collisions
                // like "AB 1 PC" + "AB 1PC" mapping to the same key.
                if (! array_key_exists($key, $map)) {
                    $map[$key] = $price;
                }
            });

        return $map;
    }

    /**
     * Build a `lowercased-sku => instructions_item_pkg.instructions` map for
     * the given SKU list by joining product_master → instructions_item_pkg.
     * SKUs without a product_master row, or without an instructions_item_pkg
     * row, are simply absent from the map (caller treats that as "no data").
     *
     * Returns an empty array safely if either table is missing.
     *
     * @param  array<int, string>  $rawSkus
     * @return array<string, string>
     */
    private function buildInstructionsItemPkgMap(array $rawSkus): array
    {
        $map = [];
        if ($rawSkus === []) {
            return $map;
        }
        if (! Schema::hasTable('instructions_item_pkg') || ! Schema::hasTable('product_master')) {
            return $map;
        }

        DB::table('product_master as pm')
            ->leftJoin('instructions_item_pkg as iip', 'iip.product_master_id', '=', 'pm.id')
            ->whereIn('pm.sku', $rawSkus)
            ->select('pm.sku', 'iip.instructions')
            ->get()
            ->each(function ($r) use (&$map) {
                $text = trim((string) ($r->instructions ?? ''));
                if ($text === '') {
                    return;
                }
                $key = strtolower(trim((string) $r->sku));
                if ($key === '') {
                    return;
                }
                $map[$key] = $text;
            });

        return $map;
    }

    public function issuesIndex(): JsonResponse
    {
        $department = trim((string) request()->query('department', ''));
        $query = DB::table($this->issuesTable())
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            });
        if ($department !== '') {
            CustomerCareDepartments::applyWhereDepartmentMatches($query, 'department', $department);
        }
        $rows = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        // Build image map straight from product_master. Most rows have NULL
        // `main_image`/`image1`, so we primarily decode the `Values` JSON column
        // and read its `image_path` key (which already contains the full
        // Shopify CDN URL). main_image / image1 are kept as fallbacks for the
        // few rows where Values has no image. No shopify_skus lookup here.
        $rawSkus = $rows->pluck('sku')
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique()
            ->values()
            ->all();

        $normalizeImage = static function ($path) {
            $p = trim((string) ($path ?? ''));
            if ($p === '') return null;
            if (preg_match('/^(https?:)?\/\//i', $p) || str_starts_with($p, 'data:')) return $p;
            return '/' . ltrim($p, '/');
        };

        $imageMap = [];
        if ($rawSkus !== []) {
            DB::table('product_master')
                ->whereIn('sku', $rawSkus)
                ->select('sku', 'Values as values_json', 'main_image', 'image1')
                ->get()
                ->each(function ($r) use (&$imageMap, $normalizeImage) {
                    $valuesImage = null;
                    if (isset($r->values_json) && is_string($r->values_json) && trim($r->values_json) !== '') {
                        $decoded = json_decode($r->values_json, true);
                        if (is_array($decoded)) {
                            $valuesImage = $decoded['image_path'] ?? null;
                        }
                    }

                    $key = strtolower(trim((string) $r->sku));
                    $imageMap[$key] = $normalizeImage($valuesImage)
                        ?? $normalizeImage($r->main_image ?? null)
                        ?? $normalizeImage($r->image1 ?? null);
                });
        }

        $instrPkgMap = $this->buildInstructionsItemPkgMap($rawSkus);
        $amzPriceMap = $this->buildAmazonPriceMap($rawSkus);

        $tz = config('app.timezone');
        $pacificTz = 'America/Los_Angeles';
        $data = $rows->map(function ($row) use ($tz, $pacificTz, $imageMap, $instrPkgMap, $amzPriceMap) {
            $skuKey = strtolower(trim((string) $row->sku));
            $amzKey = self::normalizeSkuForAmazonLookup((string) ($row->sku ?? ''));
            $amzPrice = $amzKey !== '' && isset($amzPriceMap[$amzKey]) ? $amzPriceMap[$amzKey] : null;
            $rowQty = (float) $row->qty;
            // Issue rows store the number of units affected in `order_qty`;
            // `qty` is almost always 0 (it's a leftover/legacy column from the
            // shared issue board schema). Prefer order_qty so the Loss column
            // is meaningful, and fall back to qty for any legacy row that did
               // populate it.
            $orderQty = $row->order_qty !== null ? (float) $row->order_qty : null;
            $lossQty = ($orderQty !== null && $orderQty > 0)
                ? $orderQty
                : ($rowQty > 0 ? $rowQty : null);
            $amzLoss = ($amzPrice !== null && $lossQty !== null && $lossQty > 0)
                ? round($amzPrice * $lossQty, 2)
                : null;
            $createdAt = $row->created_at ? \Carbon\Carbon::parse($row->created_at) : null;
            return [
                'id'                   => (int) $row->id,
                'sku'                  => $row->sku,
                'image_url'            => $imageMap[$skuKey] ?? null,
                'qty'                  => $rowQty,
                'order_qty'            => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent'               => $row->parent,
                'marketplace_1'        => $row->marketplace_1,
                'marketplace_2'        => $row->marketplace_2,
                'what_happened'        => $row->what_happened,
                'issue'                => $row->issue,
                'issue_remark'         => $row->issue_remark,
                'action_1'             => $row->action_1,
                'action_1_remark'      => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1'           => $row->c_action_1,
                'c_action_1_remark'    => $row->c_action_1_remark,
                'close_note'           => $row->close_note,
                'nfe'                  => $row->nfe ?? null,
                'resolved'             => ($row->resolved ?? null) === 'yes' ? 'yes' : 'no',
                'department'           => CustomerCareDepartments::label($row->department ?? null),
                'departments'          => CustomerCareDepartments::decode($row->department ?? null),
                'created_by'           => $row->created_by,
                'created_at'           => $row->created_at,
                // Day + short month (e.g. "1 Apr") in app timezone — used as the
                // visible cell text.
                'created_at_short'     => $createdAt
                    ? $createdAt->copy()->timezone($tz)->format('j M')
                    : '',
                // Kept for backwards compatibility with CSV export / staleness
                // logic that still reads `created_at_display`.
                'created_at_display'   => $createdAt
                    ? $createdAt->copy()->timezone($tz)->format('d-m-Y H:i')
                    : '',
                // Full date + time in Pacific time, shown as the cell tooltip.
                'created_at_pacific'   => $createdAt
                    ? $createdAt->copy()->timezone($pacificTz)->format('j M Y, H:i T')
                    : '',
                'instructions_item_pkg' => $instrPkgMap[$skuKey] ?? null,
                // Amazon price + derived loss, sourced from amazon_datsheets.
                // The Loss $ column reads `amz_loss` (= amz_price × qty);
                // `amz_price` is exposed so the tooltip can show the unit
                // price + qty breakdown.
                'amz_price'             => $amzPrice,
                'amz_loss'              => $amzLoss,
            ] + $this->extraRowFields($row);
        })->values();

        // Boards that show Tracking ID / Link read-only ask for the All Issues values.
        if (request()->query('link_source') === 'all_issues') {
            $data = collect($this->attachAllIssuesLinkFields($data->all()))->values();
        }

        // Carrier Claims board: rows without a tracking number pick it up from /order-fulfillment (saved automatically).
        if (request()->boolean('fetch_tracking')) {
            $data = collect($this->attachFulfillmentTracking($data->all()))->values();
        }

        // Carrier Claims board: label created date (Veeqo shipment created) per tracking / order number.
        if (request()->boolean('label_date')) {
            $data = collect($this->attachLabelDates($data->all()))->values();
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Fills a missing `tracking_number` from the Order Fulfillment page (`order_fulfillment_trackings`),
     * matched by order number (same SKU preferred, newest saved number otherwise), and saves it on the
     * issue so the next load already has it. A tracking number already on the issue is never touched.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachFulfillmentTracking(array $rows): array
    {
        $table = $this->issuesTable();
        if ($rows === []
            || ! Schema::hasTable('order_fulfillment_trackings')
            || ! Schema::hasColumn($table, 'tracking_number')) {
            return $rows;
        }

        // "#346627" (Shopify / Veeqo) and "346627" are the same order: compare without the leading #.
        $key = static fn ($v): string => ltrim(mb_strtolower(trim((string) $v)), '#');
        $orders = [];
        foreach ($rows as $row) {
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $k = $key($row['order_number'] ?? '');
            if ($k !== '') {
                $orders[$k] = $k;
            }
        }
        if ($orders === []) {
            return $rows;
        }
        $lookup = [];
        foreach ($orders as $k) {
            $lookup[] = $k;
            $lookup[] = '#'.$k;
        }
        // Original-case spellings too (MySQL compares case-insensitively, so the lower-case ones match them).
        $veeqo = $this->veeqoTrackingByOrder($lookup, $key);

        $map = [];
        foreach (array_chunk($lookup, 500) as $chunk) {
            $found = DB::table('order_fulfillment_trackings')
                ->whereIn('order_id', $chunk)
                ->whereNotNull('tracking_number')
                ->where('tracking_number', '!=', '')
                ->orderByDesc('id')
                ->get(['order_id', 'sku', 'tracking_number']);
            foreach ($found as $rec) {
                $ok = $key($rec->order_id);
                $tn = trim((string) $rec->tracking_number);
                $map[$ok]['any'] ??= $tn;
                $sk = $key($rec->sku ?? '');
                if ($sk !== '') {
                    $map[$ok]['sku'][$sk] ??= $tn;
                }
            }
        }

        foreach ($rows as $i => $row) {
            if (trim((string) ($row['tracking_number'] ?? '')) !== '') {
                continue;
            }
            $ok = $key($row['order_number'] ?? '');
            if ($ok === '' || (! isset($map[$ok]) && ! isset($veeqo[$ok]))) {
                continue;
            }
            // Order Fulfillment page number first; then the label bought in Veeqo (UPS / FedEx labels live there).
            $tn = $map[$ok]['sku'][$key($row['sku'] ?? '')] ?? $map[$ok]['any'] ?? $this->pickVeeqoTracking($veeqo[$ok] ?? [], (string) ($row['issue_carrier'] ?? ''));
            if ($tn === null || $tn === '') {
                continue;
            }
            $rows[$i]['tracking_number'] = $tn;
            if (! empty($row['id'])) {
                DB::table($table)
                    ->where('id', (int) $row['id'])
                    ->where(function ($q) {
                        $q->whereNull('tracking_number')->orWhere('tracking_number', '');
                    })
                    ->update(['tracking_number' => $tn]);
            }
        }

        return $rows;
    }

    /**
     * Veeqo labels (UPS / FedEx are bought there) per order: order key => list of [tracking, carrier text, created at].
     * Cancelled labels are skipped; oldest label first so the original shipment wins over a replacement.
     *
     * @param  list<string>  $orderSpellings  every spelling to look up ("123" and "#123")
     * @return array<string, list<array{0: string, 1: string, 2: string}>>
     */
    private function veeqoTrackingByOrder(array $orderSpellings, callable $key): array
    {
        if ($orderSpellings === [] || ! Schema::hasTable('veeqo_billing_shipments')) {
            return [];
        }
        $out = [];
        foreach (array_chunk($orderSpellings, 500) as $chunk) {
            $found = DB::table('veeqo_billing_shipments')
                ->whereIn('order_number', $chunk)
                ->whereNotNull('tracking_number')
                ->where('tracking_number', '!=', '')
                ->where(function ($q) {
                    $q->whereNull('tracking_cancelled')->orWhere('tracking_cancelled', false);
                })
                ->orderBy('shipment_created_at')
                ->orderBy('id')
                ->get(['order_number', 'tracking_number', 'carrier_name', 'carrier_slug', 'service_carrier_name', 'shipment_created_at']);
            foreach ($found as $rec) {
                $ok = $key($rec->order_number);
                $carrier = trim(((string) $rec->carrier_name).' '.((string) $rec->carrier_slug).' '.((string) $rec->service_carrier_name));
                $out[$ok][] = [trim((string) $rec->tracking_number), $carrier, (string) ($rec->shipment_created_at ?? '')];
            }
        }

        return $out;
    }

    /**
     * Pick the Veeqo tracking number for an issue: the label of the carrier named on the issue (UPS / FedEx / USPS)
     * when there is one, otherwise the oldest label.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $labels
     */
    private function pickVeeqoTracking(array $labels, string $issueCarrier): ?string
    {
        if ($labels === []) {
            return null;
        }
        $want = mb_strtolower(trim($issueCarrier));
        if ($want !== '') {
            $aliases = [
                'fedex' => ['fedex', 'fed ex', 'fdx'],
                'ups' => ['ups'],
                'usps' => ['usps', 'postal'],
            ];
            $needles = [$want];
            foreach ($aliases as $names) {
                foreach ($names as $n) {
                    if (str_contains($want, $n)) {
                        $needles = $names;
                        break 2;
                    }
                }
            }
            foreach ($labels as [$tn, $carrier]) {
                $c = mb_strtolower($carrier);
                foreach ($needles as $n) {
                    if (str_contains($c, $n)) {
                        return $tn;
                    }
                }
            }
        }

        return $labels[0][0];
    }

    /**
     * Adds `label_date` (raw) and `label_date_display` to each row: when the shipping label was created.
     * Source: Veeqo billing shipments (`shipment_created_at`), matched by tracking number first, then by order number;
     * the earliest non-cancelled shipment wins so a later replacement label does not overwrite the original.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachLabelDates(array $rows): array
    {
        if ($rows === [] || ! Schema::hasTable('veeqo_billing_shipments')) {
            return $rows;
        }

        $normTn = static fn ($v): string => strtoupper(preg_replace('/\s+/', '', trim((string) $v)) ?? '');
        $normOrder = static fn ($v): string => ltrim(mb_strtolower(trim((string) $v)), '#');

        $tracks = [];
        $orders = [];
        foreach ($rows as $row) {
            $tn = $normTn($row['tracking_number'] ?? '');
            if ($tn !== '') {
                $tracks[$tn] = $tn;
            }
            $on = $normOrder($row['order_number'] ?? '');
            if ($on !== '') {
                $orders[$on] = $on;
            }
        }

        $byTracking = [];
        $byOrder = [];
        $collect = function ($found) use (&$byTracking, &$byOrder, $normTn, $normOrder): void {
            if (empty($found->shipment_created_at)) {
                return;
            }
            $at = (string) $found->shipment_created_at;
            $tk = $normTn($found->tracking_number ?? '');
            if ($tk !== '' && (! isset($byTracking[$tk]) || $at < $byTracking[$tk])) {
                $byTracking[$tk] = $at;
            }
            $ok = $normOrder($found->order_number ?? '');
            if ($ok !== '' && (! isset($byOrder[$ok]) || $at < $byOrder[$ok])) {
                $byOrder[$ok] = $at;
            }
        };
        $base = fn () => DB::table('veeqo_billing_shipments')
            ->select(['tracking_number', 'order_number', 'shipment_created_at'])
            ->whereNotNull('shipment_created_at')
            ->where(function ($q) {
                $q->whereNull('tracking_cancelled')->orWhere('tracking_cancelled', false);
            });
        foreach (array_chunk(array_values($tracks), 500) as $chunk) {
            foreach ($base()->whereIn('tracking_number', $chunk)->get() as $found) {
                $collect($found);
            }
        }
        $orderSpellings = [];
        foreach ($orders as $on) {
            $orderSpellings[] = $on;
            $orderSpellings[] = '#'.$on;
        }
        foreach (array_chunk($orderSpellings, 500) as $chunk) {
            foreach ($base()->whereIn('order_number', $chunk)->get() as $found) {
                $collect($found);
            }
        }

        $tz = config('app.timezone');
        foreach ($rows as $i => $row) {
            $at = $byTracking[$normTn($row['tracking_number'] ?? '')]
                ?? $byOrder[$normOrder($row['order_number'] ?? '')]
                ?? null;
            if ($at === null) {
                $rows[$i]['label_date'] = null;
                $rows[$i]['label_date_display'] = null;
                $rows[$i]['label_date_full'] = null;

                continue;
            }
            $dt = \Carbon\Carbon::parse($at)->timezone($tz);
            $rows[$i]['label_date'] = $dt->format('Y-m-d H:i:s');
            $rows[$i]['label_date_display'] = $dt->format($dt->year === now($tz)->year ? 'j M' : 'j M Y');
            $rows[$i]['label_date_full'] = $dt->format('d-m-Y H:i');
        }

        return $rows;
    }
    /**
     * Per-row history endpoint backing the "History" button rendered in each
     * row of the All Issues table. Returns every history entry for the given
     * issue row plus its dept-split siblings (rows sharing the same group_id
     * and SKU) so the modal shows the complete audit trail of how that issue
     * evolved — created → updated revisions → archived — across departments.
     *
     * Caller: openRowHistoryModal() in resources/views/customer-care/all_issues.blade.php
     */
    public function rowHistoryIndex(int $id): JsonResponse
    {
        $issue = DB::table($this->issuesTable())->where('id', $id)->first();
        if (! $issue) {
            return response()->json(['data' => [], 'message' => 'Issue not found.'], 404);
        }

        $sku = trim((string) ($issue->sku ?? ''));
        $groupId = $issue->group_id ?? null;

        $scope = strtolower(trim((string) request()->query('scope', 'group')));
        if ($scope === 'row') {
            $relatedIds = [$id];
        } else {
            $relatedIdsQuery = DB::table($this->issuesTable())->select('id');
            if ($groupId && $sku !== '') {
                $relatedIdsQuery->where('group_id', $groupId)->where('sku', $sku);
            } else {
                $relatedIdsQuery->where('id', $id);
            }
            $relatedIds = $relatedIdsQuery->pluck('id')->map(fn ($v) => (int) $v)->all();
            if (! in_array($id, $relatedIds, true)) {
                $relatedIds[] = $id;
            }
        }

        // Fetch oldest-first so we can deduplicate "overwrite-with-same-data"
        // saves by comparing each row to the previous snapshot for the same
        // sibling issue id. The final list is reversed to newest-first below.
        $rows = DB::table($this->historyTable())
            ->whereIn('orders_on_hold_issue_id', $relatedIds)
            ->orderBy('id')
            ->get();

        $tz = config('app.timezone');

        $rawSkus = $rows->pluck('sku')
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique()
            ->values()
            ->all();
        $instrPkgMap = $this->buildInstructionsItemPkgMap($rawSkus);

        // Drop consecutive history rows whose meaningful snapshot is identical
        // to the previous row for the same issue (i.e. the user re-saved with
        // no actual changes). The very first row per issue (typically the
        // `created` event) is always kept. Archive events are also always
        // kept since they carry a state transition the user needs to see.
        $prevFingerprintByIssue = [];
        $kept = $rows->filter(function ($row) use (&$prevFingerprintByIssue) {
            $issueId = (int) ($row->orders_on_hold_issue_id ?? 0);
            $event   = strtolower(trim((string) ($row->event_type ?? '')));
            if ($event === 'archived') {
                $prevFingerprintByIssue[$issueId] = null;
                return true;
            }
            $fingerprint = self::historySnapshotFingerprint($row);
            $prev = $prevFingerprintByIssue[$issueId] ?? null;
            if ($prev !== null && $prev === $fingerprint) {
                return false;
            }
            $prevFingerprintByIssue[$issueId] = $fingerprint;
            return true;
        })->values();

        $data = $kept->map(function ($row) use ($tz, $instrPkgMap) {
            $skuKey = strtolower(trim((string) $row->sku));
            return [
                'id' => (int) $row->id,
                'orders_on_hold_issue_id' => $row->orders_on_hold_issue_id ? (int) $row->orders_on_hold_issue_id : null,
                'event_type' => $row->event_type,
                'revision_no' => $row->revision_no !== null ? (int) $row->revision_no : null,
                'issue_ref' => ($row->orders_on_hold_issue_id
                    ? ((((int) ($row->revision_no ?? 0) > 0)
                        ? ((string) $row->orders_on_hold_issue_id . '.' . (string) ((int) $row->revision_no))
                        : (string) $row->orders_on_hold_issue_id))
                    : null),
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'department' => CustomerCareDepartments::label($row->department ?? null),
                'departments' => CustomerCareDepartments::decode($row->department ?? null),
                'created_by' => $row->created_by,
                'logged_at' => $row->logged_at,
                'logged_at_display' => $row->logged_at
                    ? \Carbon\Carbon::parse($row->logged_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
                'instructions_item_pkg' => $instrPkgMap[$skuKey] ?? null,
            ] + $this->extraHistoryRowFields($row);
        })
        // Newest-first for display.
        ->reverse()
        ->values();

        $claimSlice = $this->dispatchClaimCarrierRowSlice($issue, $this->issuesTable());

        return response()->json([
            'data'          => $data,
            'issue_id'      => $id,
            'group_id'      => $groupId,
            'sku'           => $sku,
            'order_number'  => $issue->order_number ?? null,
            'related_ids'   => array_values($relatedIds),
            'count'         => $data->count(),
            'total_raw'     => $rows->count(),
            'claim_filed' => (bool) ($claimSlice['claim_filed'] ?? false),
            'claim_filed_at_display' => $claimSlice['claim_filed_at_display'] ?? null,
            'claim_received' => (bool) ($claimSlice['claim_received'] ?? false),
            'claim_received_at_display' => $claimSlice['claim_received_at_display'] ?? null,
        ]);
    }

    /**
     * Stable fingerprint of a history row's "meaningful" snapshot used to
     * deduplicate consecutive re-saves that didn't change anything. We only
     * include fields the user can edit from the All Issues modal; logging
     * metadata (created_by, logged_at, revision_no) is intentionally
     * excluded so a re-save with the same values is treated as a duplicate.
     */
    private static function historySnapshotFingerprint(object $row): string
    {
        $fields = [
            'sku', 'qty', 'order_qty', 'parent',
            'marketplace_1', 'marketplace_2',
            'what_happened', 'issue', 'issue_remark',
            'action_1', 'action_1_remark',
            'replacement_tracking', 'tracking_number', 'issue_link',
            'c_action_1', 'c_action_1_remark', 'close_note',
            'department', 'claim_filed', 'claim_received',
            'claim_filed_at', 'claim_received_at',
        ];
        $parts = [];
        foreach ($fields as $f) {
            $v = $row->{$f} ?? null;
            $parts[] = is_scalar($v) ? trim((string) $v) : json_encode($v);
        }
        return implode('|', $parts);
    }

    public function historyIndex(): JsonResponse
    {
        $department = trim((string) request()->query('department', ''));
        $query = DB::table($this->historyTable())->orderByDesc('id')->limit(1000);
        if ($department !== '') {
            CustomerCareDepartments::applyWhereDepartmentMatches($query, 'department', $department);
        }
        $rows = $query->get();
        $tz = config('app.timezone');

        $rawSkus = $rows->pluck('sku')
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique()
            ->values()
            ->all();
        $instrPkgMap = $this->buildInstructionsItemPkgMap($rawSkus);

        $data = $rows->map(function ($row) use ($tz, $instrPkgMap) {
            $skuKey = strtolower(trim((string) $row->sku));
            return [
                'id' => (int) $row->id,
                'orders_on_hold_issue_id' => $row->orders_on_hold_issue_id ? (int) $row->orders_on_hold_issue_id : null,
                'event_type' => $row->event_type,
                'revision_no' => $row->revision_no !== null ? (int) $row->revision_no : null,
                'issue_ref' => ($row->orders_on_hold_issue_id
                    ? ((((int) ($row->revision_no ?? 0) > 0)
                        ? ((string) $row->orders_on_hold_issue_id . '.' . (string) ((int) $row->revision_no))
                        : (string) $row->orders_on_hold_issue_id))
                    : null),
                'sku' => $row->sku,
                'qty' => (float) $row->qty,
                'order_qty' => $row->order_qty !== null ? (float) $row->order_qty : null,
                'parent' => $row->parent,
                'marketplace_1' => $row->marketplace_1,
                'marketplace_2' => $row->marketplace_2,
                'what_happened' => $row->what_happened,
                'issue' => $row->issue,
                'issue_remark' => $row->issue_remark,
                'action_1' => $row->action_1,
                'action_1_remark' => $row->action_1_remark,
                'replacement_tracking' => $row->replacement_tracking,
                'c_action_1' => $row->c_action_1,
                'c_action_1_remark' => $row->c_action_1_remark,
                'close_note' => $row->close_note,
                'department' => CustomerCareDepartments::label($row->department ?? null),
                'departments' => CustomerCareDepartments::decode($row->department ?? null),
                'created_by' => $row->created_by,
                'logged_at' => $row->logged_at,
                'logged_at_display' => $row->logged_at
                    ? \Carbon\Carbon::parse($row->logged_at)->timezone($tz)->format('d-m-Y H:i')
                    : '',
                'instructions_item_pkg' => $instrPkgMap[$skuKey] ?? null,
            ] + $this->extraHistoryRowFields($row);
        })->values();

        return response()->json(['data' => $data]);
    }

    public function archive(int $id): JsonResponse
    {
        if (auth()->user()?->email !== 'president@5core.com') {
            return response()->json(['message' => 'Unauthorised.'], 403);
        }

        $response = parent::archive($id);
        if ($response->getStatusCode() < 400) {
            CustomerCareIssueFanout::archiveFromDispatchId($id);
        }

        return $response;
    }

    /**
     * Hard-delete a single All Issues row plus its history rows.
     *
     * Restricted to the single operations manager account (users table
     * row name="Hritiksha", email="mgr-operations@5core.com"). Both the
     * name and email are checked so an admin renaming the account at
     * one end (display name vs login email) doesn't silently open or
     * close access. Anyone else gets a 403.
     *
     * Unlike `archive()` (which flips `is_archived` and writes an
     * "archived" history event so the audit trail survives), this
     * removes the row entirely along with its history — there is no
     * recovery once the request succeeds, so the JS layer also confirms
     * twice before calling.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = auth()->user();
        $name = trim((string) ($user?->name ?? ''));
        $email = strtolower((string) ($user?->email ?? ''));
        $isHritiksha = $user
            && (strcasecmp($name, 'Hritiksha') === 0 || $email === 'mgr-operations@5core.com');
        if (! $isHritiksha) {
            return response()->json(['message' => 'Unauthorised.'], 403);
        }

        $row = DB::table($this->issuesTable())->where('id', $id)->first();
        if (! $row) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        DB::transaction(function () use ($id) {
            DB::table($this->historyTable())
                ->where('orders_on_hold_issue_id', $id)
                ->delete();
            DB::table($this->issuesTable())->where('id', $id)->delete();
        });
        CustomerCareIssueFanout::deleteFromDispatchId($id);

        return response()->json(['message' => 'Hold issue deleted permanently.']);
    }

    public function l30Issues(\Illuminate\Http\Request $request): JsonResponse
    {
        $tz         = config('app.timezone');
        $days       = max(1, (int) $request->query('days', 30));
        $department = $request->query('department', '');
        $today      = \Carbon\Carbon::now($tz)->startOfDay();
        $chartFrom  = $today->copy()->subDays($days - 1);
        // Need an extra (days-1) of history so the first chart point is a full L30 window.
        $dataFrom   = $chartFrom->copy()->subDays($days - 1);

        $query = DB::table($this->issuesTable())
            ->selectRaw('DATE(created_at) as day, COUNT(*) as issue_count')
            ->whereRaw('DATE(created_at) BETWEEN ? AND ?', [
                $dataFrom->toDateString(),
                $today->toDateString(),
            ]);

        if ($department !== '') {
            CustomerCareDepartments::applyWhereDepartmentMatches($query, 'department', $department);
        }

        $rawDaily = [];
        foreach ($query->groupByRaw('DATE(created_at)')->orderByRaw('DATE(created_at)')->get() as $row) {
            $key = \Carbon\Carbon::parse($row->day)->timezone($tz)->toDateString();
            $rawDaily[$key] = (int) $row->issue_count;
        }

        // Fill every calendar day so rolling sums stay correct across gaps.
        $dailyCounts = [];
        for ($d = $dataFrom->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $dailyCounts[$key] = $rawDaily[$key] ?? 0;
        }

        // Each chart point = trailing N-day total ending on that date (not that day's count).
        $series = [];
        $orderedKeys = array_keys($dailyCounts);
        $running = 0;
        $window = [];
        foreach ($orderedKeys as $key) {
            $window[] = $dailyCounts[$key];
            $running += $dailyCounts[$key];
            if (count($window) > $days) {
                $running -= array_shift($window);
            }
            $end = \Carbon\Carbon::parse($key, $tz)->startOfDay();
            if ($end->lt($chartFrom)) {
                continue;
            }
            $periodFrom = $end->copy()->subDays($days - 1)->toDateString();
            $series[] = [
                'date'        => $key,
                'count'       => $running,
                'period_from' => $periodFrom,
                'period_to'   => $key,
            ];
        }

        $total = (int) ($series[count($series) - 1]['count'] ?? 0);

        return response()->json([
            'total'  => $total,
            'from'   => $chartFrom->toDateString(),
            'to'     => $today->toDateString(),
            'days'   => $days,
            'daily'  => $series,
        ]);
    }

    public function l30Loss(\Illuminate\Http\Request $request): JsonResponse
    {
        $tz         = config('app.timezone');
        $days       = max(1, (int) $request->query('days', 30));
        $department = $request->query('department', '');
        $today      = \Carbon\Carbon::now($tz)->startOfDay();
        $chartFrom  = $today->copy()->subDays($days - 1);
        // Extra (days-1) of history so the first chart point is a full L30 window.
        $dataFrom   = $chartFrom->copy()->subDays($days - 1);

        // Per-row loss is derived from amazon_datsheets.price × issue.order_qty
        // (matches the Loss $ column). Aggregated in PHP because SKU
        // normalization for the amazon join isn't expressible in plain SQL.
        $query = DB::table($this->issuesTable())
            ->select('sku', 'qty', 'order_qty', 'created_at')
            ->whereRaw('DATE(created_at) BETWEEN ? AND ?', [
                $dataFrom->toDateString(),
                $today->toDateString(),
            ]);

        if ($department !== '') {
            CustomerCareDepartments::applyWhereDepartmentMatches($query, 'department', $department);
        }

        $issueRows = $query->orderByRaw('DATE(created_at)')->get();

        $rawSkus = $issueRows->pluck('sku')
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
            ->unique()
            ->values()
            ->all();
        $amzPriceMap = $this->buildAmazonPriceMap($rawSkus);

        $perDay = []; // ['YYYY-MM-DD' => ['loss' => float, 'count' => int]]
        foreach ($issueRows as $r) {
            $day = $r->created_at
                ? \Carbon\Carbon::parse($r->created_at)->timezone($tz)->toDateString()
                : null;
            if ($day === null) {
                continue;
            }
            if (! isset($perDay[$day])) {
                $perDay[$day] = ['loss' => 0.0, 'count' => 0];
            }
            $perDay[$day]['count']++;
            $key = self::normalizeSkuForAmazonLookup((string) ($r->sku ?? ''));
            $price = $key !== '' && isset($amzPriceMap[$key]) ? $amzPriceMap[$key] : null;
            // Prefer order_qty; fall back to qty if order_qty is missing.
            $orderQty = $r->order_qty !== null ? (float) $r->order_qty : 0.0;
            $qty = $orderQty > 0 ? $orderQty : (float) ($r->qty ?? 0);
            if ($price !== null && $qty > 0) {
                $perDay[$day]['loss'] += $price * $qty;
            }
        }

        // Fill every calendar day so rolling sums stay correct across gaps.
        $dailyLoss = [];
        $dailyCount = [];
        for ($d = $dataFrom->copy(); $d->lte($today); $d->addDay()) {
            $key = $d->toDateString();
            $dailyLoss[$key] = (float) ($perDay[$key]['loss'] ?? 0.0);
            $dailyCount[$key] = (int) ($perDay[$key]['count'] ?? 0);
        }

        // Each chart point = trailing N-day loss total ending that date.
        $series = [];
        $orderedKeys = array_keys($dailyLoss);
        $runningLoss = 0.0;
        $runningCount = 0;
        $windowLoss = [];
        $windowCount = [];
        foreach ($orderedKeys as $key) {
            $windowLoss[] = $dailyLoss[$key];
            $windowCount[] = $dailyCount[$key];
            $runningLoss += $dailyLoss[$key];
            $runningCount += $dailyCount[$key];
            if (count($windowLoss) > $days) {
                $runningLoss -= array_shift($windowLoss);
                $runningCount -= array_shift($windowCount);
            }
            $end = \Carbon\Carbon::parse($key, $tz)->startOfDay();
            if ($end->lt($chartFrom)) {
                continue;
            }
            $periodFrom = $end->copy()->subDays($days - 1)->toDateString();
            $series[] = [
                'date'        => $key,
                'loss'        => round($runningLoss, 2),
                'count'       => $runningCount,
                'period_from' => $periodFrom,
                'period_to'   => $key,
            ];
        }

        $total = (float) ($series[count($series) - 1]['loss'] ?? 0.0);

        return response()->json([
            'total' => round($total, 2),
            'from'  => $chartFrom->toDateString(),
            'to'    => $today->toDateString(),
            'days'  => $days,
            'daily' => $series,
        ]);
    }

    /**
     * Override store to support:
     *   1. Multi-SKU entries (one Order Number, several SKUs).
     *   2. Multi-Department entries: when N departments are selected we insert
     *      a separate row per department so other dept-filtered pages each see
     *      their own clean record. All sibling rows share one group_id.
     *
     * Total rows inserted = (number of SKUs) × (number of departments).
     */
    public function store(Request $request): JsonResponse
    {
        $skusPayload = $request->input('skus');

        // Normalise single-SKU mode to the same shape as multi-SKU mode so the
        // dept-split loop below has a single code path.
        if (! is_array($skusPayload) || count($skusPayload) === 0) {
            $skusPayload = [[
                'sku'       => $request->input('sku'),
                'qty'       => $request->input('qty', 0),
                'order_qty' => $request->input('order_qty'),
                'parent'    => $request->input('parent'),
            ]];
        }

        return $this->storeMultiSku($request, $skusPayload);
    }

    private function storeMultiSku(Request $request, array $skusPayload): JsonResponse
    {
        $request->validate([
            'issue'              => 'nullable|string|max:60000',
            'order_number'       => 'required|string|max:60000',
            'refund_amount'      => 'nullable|numeric|min:0',
            'total_loss'         => 'nullable|numeric',
            'marketplace_1'      => 'nullable|string|max:255',
            'marketplace_2'      => 'nullable|string|max:255',
            'what_happened'      => 'nullable|string|max:60000',
            'issue_remark'       => 'nullable|string|max:60000',
            'action_1'           => 'nullable|string|max:60000',
            'action_1_remark'      => 'nullable|string|max:60000',
            'replacement_tracking' => 'nullable|string|max:60000',
            'tracking_number'    => 'nullable|string|max:60000',
            'issue_link'         => 'nullable|string|max:60000',
            'c_action_1'         => 'nullable|string|max:60000',
            'c_action_1_remark'  => 'nullable|string|max:60000',
            'issue_date'         => 'nullable|string|max:100',
            'department'             => 'required|array|min:1',
            'department.*'           => 'required|string|max:100',
            'department_other_note'  => 'nullable|string|max:60000',
        ]);

        $this->validateIssueAttachments($request);

        $depts = CustomerCareDepartments::normalizeStringList($request->input('department', []));
        if (count($depts) === 0) {
            return response()->json([
                'message' => 'Department is required.',
                'errors'  => ['department' => ['Select at least one department.']],
            ], 422);
        }
        $departmentOtherNote = trim((string) $request->input('department_other_note', ''));
        if (in_array('Other', $depts, true) && $departmentOtherNote === '') {
            return response()->json([
                'message' => 'Please enter a note when Responsible Dept is Other.',
                'errors'  => ['department_other_note' => ['Notes are required when Other is selected.']],
            ], 422);
        }

        $user      = auth()->user();
        $createdBy = trim((string) ($user?->name ?? 'System')) ?: 'System';
        $groupId   = Str::uuid()->toString();
        $now       = now();
        $tz        = config('app.timezone');

        $imagePaths = $this->persistDispatchImagesToDir($request, 'groups/'.$groupId, null);

        
        // Include department list so buildExtraPayload can decide whether to
        // keep department_other_note (only when "Other" is selected).
        $sharedPayload = array_merge($this->buildExtraPayload(array_merge($request->all(), [
            'department' => $depts,
            'department_other_note' => $departmentOtherNote,
        ])), [
            'group_id'             => $groupId,
            'order_number'         => $request->input('order_number') ? trim($request->input('order_number')) : null,
            'refund_amount'        => $request->input('refund_amount') !== null && $request->input('refund_amount') !== '' ? (float) $request->input('refund_amount') : null,
            'total_loss'           => $request->input('total_loss') !== null && $request->input('total_loss') !== '' ? (float) $request->input('total_loss') : null,
            'marketplace_1'        => $request->input('marketplace_1') ? trim($request->input('marketplace_1')) : null,
            'marketplace_2'        => $request->input('marketplace_2') ? trim($request->input('marketplace_2')) : null,
            'what_happened'        => $request->input('what_happened') ? trim($request->input('what_happened')) : null,
            'issue'                => $request->filled('issue') ? trim((string) $request->input('issue')) : null,
            'issue_remark'         => $request->input('issue_remark') ? trim($request->input('issue_remark')) : null,
            'action_1'             => $request->input('action_1') ? trim($request->input('action_1')) : null,
            'action_1_remark'      => $request->input('action_1_remark') ? trim($request->input('action_1_remark')) : null,
            'replacement_tracking' => $request->input('replacement_tracking') ? trim($request->input('replacement_tracking')) : null,
            'tracking_number'      => $request->input('tracking_number') ? trim($request->input('tracking_number')) : null,
            'issue_link'           => $request->input('issue_link') ? trim($request->input('issue_link')) : null,
            'c_action_1'           => $request->input('c_action_1') ? trim($request->input('c_action_1')) : null,
            'c_action_1_remark'    => $request->input('c_action_1_remark') ? trim($request->input('c_action_1_remark')) : null,
            'close_note'           => null,
            'issue_date'           => $request->input('issue_date') ? trim($request->input('issue_date')) : null,
            'created_by'           => $createdBy,
            'created_by_user_id'   => $user?->id,
            'created_at'           => $now,
            'updated_at'           => $now,
        ], $imagePaths);

        $insertedRows = [];

        DB::transaction(function () use ($skusPayload, $depts, $sharedPayload, $now, $tz, &$insertedRows) {
            foreach ($skusPayload as $skuEntry) {
                $sku = trim((string) ($skuEntry['sku'] ?? ''));
                if ($sku === '') {
                    continue;
                }

                $skuFields = [
                    'sku'       => $sku,
                    'qty'       => isset($skuEntry['qty']) && $skuEntry['qty'] !== '' ? (float) $skuEntry['qty'] : 0,
                    'order_qty' => isset($skuEntry['order_qty']) && $skuEntry['order_qty'] !== '' ? (float) $skuEntry['order_qty'] : null,
                    'parent'    => isset($skuEntry['parent']) ? trim((string) $skuEntry['parent']) : null,
                ];

                // One row per (SKU, department) so dept-filtered pages stay clean.
                foreach ($depts as $dept) {
                    $payload = array_merge($sharedPayload, $skuFields, [
                        'department' => CustomerCareDepartments::encode([$dept]),
                    ]);

                    $issueId = DB::table($this->issuesTable())->insertGetId($payload);
                    DB::table($this->historyTable())->insert(array_merge($payload, [
                        'orders_on_hold_issue_id' => $issueId,
                        'event_type'              => 'created',
                        'revision_no'             => 0,
                        'logged_at'               => $now,
                    ]));
                    CustomerCareIssueFanout::syncFromDispatchId((int) $issueId);

                    $row = DB::table($this->issuesTable())->where('id', $issueId)->first();
                    $insertedRows[] = [
                    'id'                   => (int) $row->id,
                    'sku'                  => $row->sku,
                    'qty'                  => (float) $row->qty,
                    'order_qty'            => $row->order_qty !== null ? (float) $row->order_qty : null,
                    'parent'               => $row->parent,
                    'group_id'             => $row->group_id,
                    'marketplace_1'        => $row->marketplace_1,
                    'marketplace_2'        => $row->marketplace_2,
                    'what_happened'        => $row->what_happened,
                    'issue'                => $row->issue,
                    'issue_remark'         => $row->issue_remark,
                    'action_1'             => $row->action_1,
                    'action_1_remark'      => $row->action_1_remark,
                    'replacement_tracking' => $row->replacement_tracking,
                    'c_action_1'           => $row->c_action_1,
                    'c_action_1_remark'    => $row->c_action_1_remark,
                    'close_note'           => $row->close_note,
                    'created_by'           => $row->created_by,
                    'created_at'           => $row->created_at,
                    'issue_date'           => $row->issue_date ?? null,
                    'order_number'         => $row->order_number ?? null,
                    'refund_amount'        => $row->refund_amount !== null ? (float) $row->refund_amount : null,
                    'total_loss'           => $row->total_loss !== null ? (float) $row->total_loss : null,
                    'department'           => CustomerCareDepartments::label($row->department ?? null),
                    'departments'          => CustomerCareDepartments::decode($row->department ?? null),
                    'created_at_display'   => $row->created_at
                        ? \Carbon\Carbon::parse($row->created_at)->timezone($tz)->format('d-m-Y H:i')
                        : '',
                ] + $this->extraRowFields($row);
                }
            }
        });

        if (empty($insertedRows)) {
            return response()->json(['message' => 'No valid SKUs provided.'], 422);
        }

        // Outgoing trigger: when "Outgoing needed?" is checked on a Replacement /
        // Alternate Sent issue, mirror the row to /outgoing-view by adjusting
        // Shopify inventory and creating an `inventories` row. We pass every
        // sibling row id from this group so they all get marked as processed.
        $outgoingMsg     = null;
        $outgoingWarning = null;
        $rowIds = array_map(fn ($r) => (int) $r['id'], $insertedRows);
        try {
            $validatedFromRequest = [
                'action_1'                => $request->input('action_1'),
                'outgoing_needed'         => $request->boolean('outgoing_needed'),
                'replacement_sku'         => $request->input('replacement_sku'),
                'replacement_qty_sending' => $request->input('replacement_qty_sending'),
                'outgoing_warehouse_id'   => $request->input('outgoing_warehouse_id'),
                'replacement_tracking'    => $request->input('replacement_tracking'),
            ];
            $outgoing = $this->fireOutgoingForIssue(
                $request,
                $validatedFromRequest,
                $rowIds,
                $request->input('order_number')
            );
            if ($outgoing['success']) {
                $outgoingMsg = 'Shopify inventory adjusted by -' . (int) $request->input('replacement_qty_sending') .
                    ' and a row was added to /outgoing-view.';
            } elseif ($outgoing['error'] && $request->boolean('outgoing_needed')) {
                $outgoingWarning = 'Issue saved, but outgoing could NOT be processed: ' . $outgoing['error'];
            }
        } catch (\Throwable $e) {
            $outgoingWarning = 'Issue saved, but outgoing failed: ' . $e->getMessage();
        }

        $extraOutgoing = $this->fireExtraReplacementOutgoings(
            $rowIds,
            $request->input('order_number'),
            (string) $request->input('action_1')
        );
        foreach ($extraOutgoing['messages'] as $msg) {
            $outgoingMsg = $outgoingMsg ? ($outgoingMsg . ' ' . $msg) : $msg;
        }
        foreach ($extraOutgoing['warnings'] as $warn) {
            $outgoingWarning = $outgoingWarning ? ($outgoingWarning . ' | ' . $warn) : $warn;
        }

        // Wrong Item Sent → outgoing trigger (independent from the Replacement
        // outgoing above). Fires only when the user ticked the new
        // "Outgoing needed?" checkbox inside the Wrong Item Sent sub-section.
        $wrongSentOutgoingMsg = null;
        try {
            $wrongSentValidated = [
                'what_happened'                    => $request->input('what_happened'),
                'wrong_sent_outgoing_needed'       => $request->boolean('wrong_sent_outgoing_needed'),
                'wrong_sent_sku'                   => $request->input('wrong_sent_sku'),
                'wrong_sent_qty'                   => $request->input('wrong_sent_qty'),
                'wrong_sent_outgoing_warehouse_id' => $request->input('wrong_sent_outgoing_warehouse_id'),
            ];
            $wsOutgoing = $this->fireWrongSentOutgoingForIssue(
                $request,
                $wrongSentValidated,
                $rowIds,
                $request->input('order_number')
            );
            if ($wsOutgoing['success']) {
                $wrongSentOutgoingMsg = 'Wrongly sent SKU: Shopify inventory adjusted by -' .
                    (int) $request->input('wrong_sent_qty') . ' and a row was added to /outgoing-view.';
            } elseif ($wsOutgoing['error'] && $request->boolean('wrong_sent_outgoing_needed')) {
                $extra = 'Wrong-item outgoing could NOT be processed: ' . $wsOutgoing['error'];
                $outgoingWarning = $outgoingWarning ? ($outgoingWarning . ' | ' . $extra) : $extra;
            }
        } catch (\Throwable $e) {
            $extra = 'Wrong-item outgoing failed: ' . $e->getMessage();
            $outgoingWarning = $outgoingWarning ? ($outgoingWarning . ' | ' . $extra) : $extra;
        }

        return response()->json([
            'message'          => count($insertedRows) . ' record(s) saved as 1 error group.'
                . ($outgoingMsg ? ' ' . $outgoingMsg : '')
                . ($wrongSentOutgoingMsg ? ' ' . $wrongSentOutgoingMsg : ''),
            'rows'             => $insertedRows,
            'group_id'         => $groupId,
            'outgoing_warning' => $outgoingWarning,
        ], 201);
    }

    /**
     * Override update so that changing the department selection on an existing
     * issue is reconciled across the dept-split sibling rows:
     *   - existing rows whose dept is still selected → updated with new field values
     *   - existing rows whose dept was removed       → archived (soft-deleted)
     *   - newly-added depts not yet represented     → inserted as new rows in the
     *                                                 same group, sharing the SKU
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $existing = DB::table($this->issuesTable())->where('id', $id)->first();
        if (! $existing) {
            return response()->json(['message' => 'Record not found.'], 404);
        }

        $validated = $this->validatePayload($request);
        $this->validateIssueAttachments($request);
        $newDepts  = CustomerCareDepartments::normalizeStringList($validated['department']);
        if (count($newDepts) === 0) {
            return response()->json([
                'message' => 'Department is required.',
                'errors'  => ['department' => ['Select at least one department.']],
            ], 422);
        }

        $user      = auth()->user();
        $actorName = trim((string) ($user?->name ?? 'System')) ?: 'System';

        // Sibling set: every active row with the same group_id AND same SKU.
        // If the row predates the dept-split refactor (no group_id) we treat it
        // as a 1-row group so the same logic still applies.
        $sku = trim((string) $validated['sku']);
        $groupId = $existing->group_id ?: \Illuminate\Support\Str::uuid()->toString();
        $siblingsQuery = DB::table($this->issuesTable())
            ->where('sku', $sku)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            });
        if ($existing->group_id) {
            $siblingsQuery->where('group_id', $existing->group_id);
        } else {
            $siblingsQuery->where('id', $id);
        }
        $siblings = $siblingsQuery->get();

        // Build the field-only payload that's identical for every sibling row
        // (excludes sku/qty/order_qty/parent because those are stable per row,
        // and excludes the department which is set per row below).
        $fieldPayload = [
            'qty'                  => (float) $validated['qty'],
            'order_qty'            => isset($validated['order_qty']) ? (float) $validated['order_qty'] : null,
            'parent'               => isset($validated['parent']) ? trim((string) $validated['parent']) : null,
            'marketplace_1'        => isset($validated['marketplace_1']) ? trim((string) $validated['marketplace_1']) : null,
            'marketplace_2'        => isset($validated['marketplace_2']) ? trim((string) $validated['marketplace_2']) : null,
            'what_happened'        => isset($validated['what_happened']) ? trim((string) $validated['what_happened']) : null,
            'issue'                => (($issueVal = trim((string) ($validated['issue'] ?? ''))) !== '') ? $issueVal : null,
            'issue_remark'         => isset($validated['issue_remark']) ? trim((string) $validated['issue_remark']) : null,
            'action_1'             => isset($validated['action_1']) ? trim((string) $validated['action_1']) : null,
            'action_1_remark'      => isset($validated['action_1_remark']) ? trim((string) $validated['action_1_remark']) : null,
            'replacement_tracking' => isset($validated['replacement_tracking']) ? trim((string) $validated['replacement_tracking']) : null,
            'c_action_1'           => isset($validated['c_action_1']) ? trim((string) $validated['c_action_1']) : null,
            'c_action_1_remark'    => isset($validated['c_action_1_remark']) ? trim((string) $validated['c_action_1_remark']) : null,
            'close_note'           => isset($validated['close_note']) ? trim((string) $validated['close_note']) : null,
            'issue_date'           => isset($validated['issue_date']) ? trim((string) $validated['issue_date']) : null,
        ];
        $fieldPayload = array_merge($fieldPayload, $this->buildExtraPayload($validated));
        if (Schema::hasColumn($this->issuesTable(), 'replacement_extra_lines')
            && array_key_exists('replacement_extra_lines', $fieldPayload)
        ) {
            $fieldPayload['replacement_extra_lines'] = $this->mergeReplacementExtraLineProcessed(
                $fieldPayload['replacement_extra_lines'],
                $existing->replacement_extra_lines ?? null
            );
        }

        $now = now();

        // Carrier Claims / Carrier Scan Issues (and similar single-entry boards):
        // always update the row being edited; append history on that row; never
        // insert a sibling row from dept-split reconcile.
        if ($request->boolean('single_entry_board') && count($newDepts) === 1) {
            $payload = array_merge($fieldPayload, [
                'sku'        => $sku,
                'department' => CustomerCareDepartments::encode($newDepts),
                'group_id'   => $groupId,
                'updated_at' => $now,
            ]);

            DB::transaction(function () use ($id, $existing, $payload, $actorName, $user, $request, $now, $groupId, $sku) {
                DB::table($this->issuesTable())->where('id', $id)->update($payload);

                $nextRevision = ((int) DB::table($this->historyTable())
                    ->where('orders_on_hold_issue_id', $id)
                    ->max('revision_no')) + 1;
                DB::table($this->historyTable())->insert(array_merge($payload, [
                    'orders_on_hold_issue_id' => $id,
                    'event_type'              => 'updated',
                    'revision_no'             => $nextRevision,
                    'created_by'              => $actorName,
                    'created_by_user_id'      => $user?->id,
                    'logged_at'               => $now,
                    'created_at'              => $now,
                ]));

                $this->afterIssueUpdate($id, $request, $existing);

                if (! $existing->group_id) {
                    DB::table($this->issuesTable())->where('id', $id)->update(['group_id' => $groupId]);
                }

                // Fold stray duplicate rows (same group + SKU) into one entry.
                if ($existing->group_id && $sku !== '') {
                    $dupes = DB::table($this->issuesTable())
                        ->where('group_id', $existing->group_id)
                        ->where('sku', $sku)
                        ->where('id', '!=', $id)
                        ->where(function ($q) {
                            $q->whereNull('is_archived')->orWhere('is_archived', false);
                        })
                        ->get();
                    foreach ($dupes as $dupe) {
                        DB::table($this->issuesTable())->where('id', $dupe->id)->update([
                            'is_archived' => true,
                            'archived_at' => $now,
                            'archived_by' => $actorName,
                            'updated_at'  => $now,
                        ]);
                        $dupeRevision = ((int) DB::table($this->historyTable())
                            ->where('orders_on_hold_issue_id', $dupe->id)
                            ->max('revision_no')) + 1;
                        DB::table($this->historyTable())->insert([
                            'orders_on_hold_issue_id' => $dupe->id,
                            'event_type'              => 'archived',
                            'revision_no'             => $dupeRevision,
                            'sku'                     => $dupe->sku,
                            'qty'                     => (float) $dupe->qty,
                            'order_qty'               => $dupe->order_qty !== null ? (float) $dupe->order_qty : null,
                            'parent'                  => $dupe->parent,
                            'marketplace_1'           => $dupe->marketplace_1 ?? null,
                            'marketplace_2'           => $dupe->marketplace_2 ?? null,
                            'what_happened'           => $dupe->what_happened ?? null,
                            'issue'                   => $dupe->issue,
                            'issue_remark'            => $dupe->issue_remark ?? null,
                            'action_1'                => $dupe->action_1 ?? null,
                            'action_1_remark'         => $dupe->action_1_remark ?? null,
                            'replacement_tracking'    => $dupe->replacement_tracking ?? null,
                            'c_action_1'              => $dupe->c_action_1 ?? null,
                            'c_action_1_remark'       => $dupe->c_action_1_remark ?? null,
                            'close_note'              => $dupe->close_note ?? null,
                            'department'              => $dupe->department,
                            'created_by'              => $actorName,
                            'created_by_user_id'      => $user?->id,
                            'logged_at'               => $now,
                            'created_at'              => $now,
                            'updated_at'              => $now,
                        ]);
                    }
                }
            });

            return $this->updateResponseAfterSave($request, $validated, $groupId, $sku);
        }

        // Single row + single department: update in place. The full dept-split
        // reconcile path below archives the row and inserts a "new" one when
        // department strings don't match exactly (e.g. legacy aliases vs the
        // current dropdown values) — which looked like a duplicate entry on
        // Carrier Claims / Carrier Scan Issues.
        if ($siblings->count() === 1 && count($newDepts) === 1) {
            $payload = array_merge($fieldPayload, [
                'sku'        => $sku,
                'department' => CustomerCareDepartments::encode($newDepts),
                'group_id'   => $groupId,
                'updated_at' => $now,
            ]);

            DB::transaction(function () use ($id, $existing, $payload, $actorName, $user, $request, $now, $groupId) {
                DB::table($this->issuesTable())->where('id', $id)->update($payload);

                $nextRevision = ((int) DB::table($this->historyTable())
                    ->where('orders_on_hold_issue_id', $id)
                    ->max('revision_no')) + 1;
                DB::table($this->historyTable())->insert(array_merge($payload, [
                    'orders_on_hold_issue_id' => $id,
                    'event_type'              => 'updated',
                    'revision_no'             => $nextRevision,
                    'created_by'              => $actorName,
                    'created_by_user_id'      => $user?->id,
                    'logged_at'               => $now,
                    'created_at'              => $now,
                ]));

                $this->afterIssueUpdate($id, $request, $existing);

                if (! $existing->group_id) {
                    DB::table($this->issuesTable())->where('id', $id)->update(['group_id' => $groupId]);
                }
            });

            return $this->updateResponseAfterSave($request, $validated, $groupId, $sku);
        }

        DB::transaction(function () use ($id, $siblings, $newDepts, $sku, $groupId, $existing, $fieldPayload, $actorName, $user, $request, $now) {
            // Index existing siblings by their (single) department.
            $existingByDept = [];
            foreach ($siblings as $s) {
                $deptList = CustomerCareDepartments::decode($s->department ?? null);
                $deptKey = $deptList[0] ?? '';
                if ($deptKey !== '' && ! isset($existingByDept[$deptKey])) {
                    $existingByDept[$deptKey] = $s;
                }
            }

            $newDeptSet = array_fill_keys($newDepts, true);

            // 1. Update siblings whose dept is still selected; archive the rest.
            foreach ($siblings as $s) {
                $sDept = (CustomerCareDepartments::decode($s->department ?? null)[0] ?? '');
                if ($sDept !== '' && isset($newDeptSet[$sDept])) {
                    $payload = array_merge($fieldPayload, [
                        'sku'        => $sku,
                        'department' => CustomerCareDepartments::encode([$sDept]),
                        'updated_at' => $now,
                    ]);
                    DB::table($this->issuesTable())->where('id', $s->id)->update($payload);

                    $nextRevision = ((int) DB::table($this->historyTable())
                        ->where('orders_on_hold_issue_id', $s->id)
                        ->max('revision_no')) + 1;
                    DB::table($this->historyTable())->insert(array_merge($payload, [
                        'orders_on_hold_issue_id' => $s->id,
                        'event_type'              => 'updated',
                        'revision_no'             => $nextRevision,
                        'created_by'              => $actorName,
                        'created_by_user_id'      => $user?->id,
                        'logged_at'               => $now,
                        'created_at'              => $now,
                    ]));

                    $this->afterIssueUpdate((int) $s->id, $request, $s);
                } else {
                    // Department removed → archive this sibling.
                    DB::table($this->issuesTable())->where('id', $s->id)->update([
                        'is_archived' => true,
                        'archived_at' => $now,
                        'archived_by' => $actorName,
                        'updated_at'  => $now,
                    ]);

                    $nextRevision = ((int) DB::table($this->historyTable())
                        ->where('orders_on_hold_issue_id', $s->id)
                        ->max('revision_no')) + 1;
                    DB::table($this->historyTable())->insert([
                        'orders_on_hold_issue_id' => $s->id,
                        'event_type'              => 'archived',
                        'revision_no'             => $nextRevision,
                        'sku'                     => $s->sku,
                        'qty'                     => (float) $s->qty,
                        'order_qty'               => $s->order_qty !== null ? (float) $s->order_qty : null,
                        'parent'                  => $s->parent,
                        'marketplace_1'           => $s->marketplace_1 ?? null,
                        'marketplace_2'           => $s->marketplace_2 ?? null,
                        'what_happened'           => $s->what_happened ?? null,
                        'issue'                   => $s->issue,
                        'issue_remark'            => $s->issue_remark ?? null,
                        'action_1'                => $s->action_1 ?? null,
                        'action_1_remark'         => $s->action_1_remark ?? null,
                        'replacement_tracking'    => $s->replacement_tracking ?? null,
                        'c_action_1'              => $s->c_action_1 ?? null,
                        'c_action_1_remark'       => $s->c_action_1_remark ?? null,
                        'close_note'              => $s->close_note ?? null,
                        'department'              => $s->department,
                        'created_by'              => $actorName,
                        'created_by_user_id'      => $user?->id,
                        'logged_at'               => $now,
                        'created_at'              => $now,
                        'updated_at'              => $now,
                    ]);
                }
            }

            // 2. Insert rows for newly-added depts.
            foreach ($newDepts as $newDept) {
                if (isset($existingByDept[$newDept])) {
                    continue;
                }
                $payload = array_merge($fieldPayload, [
                    'sku'                => $sku,
                    'group_id'           => $groupId,
                    'department'         => CustomerCareDepartments::encode([$newDept]),
                    'created_by'         => $actorName,
                    'created_by_user_id' => $user?->id,
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]);
                $newId = DB::table($this->issuesTable())->insertGetId($payload);
                DB::table($this->historyTable())->insert(array_merge($payload, [
                    'orders_on_hold_issue_id' => $newId,
                    'event_type'              => 'created',
                    'revision_no'             => 0,
                    'logged_at'               => $now,
                ]));
            }

            // Backfill group_id on the original row if it was missing.
            if (! $existing->group_id) {
                DB::table($this->issuesTable())->where('id', $id)->update(['group_id' => $groupId]);
            }
        });

        return $this->updateResponseAfterSave($request, $validated, $groupId, $sku);
    }

    /**
     * An order entered with several SKUs is one group (same group_id, one row per SKU and department).
     * When the department of one SKU is changed, every other SKU of that order is moved to the same
     * department(s): rows of another department are archived and a row is added for any department the
     * SKU does not have yet. Rows that already match are left untouched.
     *
     * @param  list<string>  $newDepts
     */
    private function propagateDepartmentsToOrderSkus(string $groupId, string $editedSku, array $newDepts): void
    {
        if ($groupId === '' || $newDepts === []) {
            return;
        }

        $others = DB::table($this->issuesTable())
            ->where('group_id', $groupId)
            ->where('sku', '!=', $editedSku)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->orderBy('id')
            ->get();
        if ($others->isEmpty()) {
            return;
        }

        $user = auth()->user();
        $actorName = trim((string) ($user?->name ?? 'System')) ?: 'System';
        $now = now();
        $historyColumns = array_flip(Schema::getColumnListing($this->historyTable()));
        $issueColumns = array_flip(Schema::getColumnListing($this->issuesTable()));
        $wanted = $newDepts;
        sort($wanted);
        $touchedIds = [];

        DB::transaction(function () use ($others, $newDepts, $wanted, $actorName, $user, $now, $historyColumns, $issueColumns, &$touchedIds) {
            foreach ($others->groupBy('sku') as $siblings) {
                $haveDepts = [];
                foreach ($siblings as $s) {
                    $rowDepts = CustomerCareDepartments::decode($s->department ?? null);
                    $sorted = $rowDepts;
                    sort($sorted);
                    $keep = $rowDepts !== [] && (
                        (count($rowDepts) === 1 && in_array($rowDepts[0], $newDepts, true) && ! isset($haveDepts[$rowDepts[0]]))
                        || $sorted === $wanted
                    );
                    if ($keep) {
                        foreach ($rowDepts as $d) {
                            $haveDepts[$d] = true;
                        }
                        continue;
                    }

                    DB::table($this->issuesTable())->where('id', $s->id)->update([
                        'is_archived' => true,
                        'archived_at' => $now,
                        'archived_by' => $actorName,
                        'updated_at'  => $now,
                    ]);
                    $archived = array_intersect_key((array) $s, $historyColumns);
                    unset($archived['id']);
                    DB::table($this->historyTable())->insert(array_merge($archived, [
                        'orders_on_hold_issue_id' => $s->id,
                        'event_type'              => 'archived',
                        'revision_no'             => ((int) DB::table($this->historyTable())
                            ->where('orders_on_hold_issue_id', $s->id)
                            ->max('revision_no')) + 1,
                        'created_by'              => $actorName,
                        'created_by_user_id'      => $user?->id,
                        'logged_at'               => $now,
                        'created_at'              => $now,
                        'updated_at'              => $now,
                    ]));
                    $touchedIds[] = (int) $s->id;
                }

                // Template for new rows: the first row of this SKU (all its fields except department).
                $template = (array) $siblings->first();
                foreach ($newDepts as $dept) {
                    if (isset($haveDepts[$dept])) {
                        continue;
                    }
                    $payload = array_intersect_key($template, $issueColumns);
                    unset($payload['id']);
                    $payload = array_merge($payload, [
                        'department'         => CustomerCareDepartments::encode([$dept]),
                        'is_archived'        => false,
                        'archived_at'        => null,
                        'archived_by'        => null,
                        'created_by'         => $actorName,
                        'created_by_user_id' => $user?->id,
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ]);
                    $payload = array_intersect_key($payload, $issueColumns);
                    $newId = DB::table($this->issuesTable())->insertGetId($payload);
                    $created = array_intersect_key($payload, $historyColumns);
                    DB::table($this->historyTable())->insert(array_merge($created, [
                        'orders_on_hold_issue_id' => $newId,
                        'event_type'              => 'created',
                        'revision_no'             => 0,
                        'logged_at'               => $now,
                    ]));
                    $touchedIds[] = (int) $newId;
                }
            }
        });

        CustomerCareIssueFanout::syncMany($touchedIds);
    }
    /**
     * Shared post-update response: optional outgoing triggers + JSON payload.
     *
     * @param  array<string, mixed>  $validated
     */
    private function updateResponseAfterSave(Request $request, array $validated, string $groupId, string $sku): JsonResponse
    {
        // One order, one department: every other SKU of this order follows the department chosen here.
        $this->propagateDepartmentsToOrderSkus($groupId, $sku, CustomerCareDepartments::normalizeStringList((array) ($validated['department'] ?? [])));

        $fanoutIds = DB::table($this->issuesTable())
            ->where('sku', $sku)
            ->where('group_id', $groupId)
            ->pluck('id')
            ->all();
        CustomerCareIssueFanout::syncMany($fanoutIds);

        $outgoingMsg          = null;
        $wrongSentOutgoingMsg = null;
        $outgoingWarning      = null;

        $shouldFireRepl  = $request->boolean('outgoing_needed');
        $shouldFireWrong = $request->boolean('wrong_sent_outgoing_needed');

        $rowIds = DB::table($this->issuesTable())
            ->where('group_id', $groupId)
            ->where('sku', $sku)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->pluck('id')
            ->all();
        $rowIds = array_map('intval', $rowIds);

        $extraOutgoing = $this->fireExtraReplacementOutgoings(
            $rowIds,
            $request->input('order_number'),
            (string) $request->input('action_1')
        );
        foreach ($extraOutgoing['messages'] as $msg) {
            $outgoingMsg = $outgoingMsg ? ($outgoingMsg . ' ' . $msg) : $msg;
        }
        foreach ($extraOutgoing['warnings'] as $warn) {
            $outgoingWarning = $outgoingWarning ? ($outgoingWarning . ' | ' . $warn) : $warn;
        }

        if ($shouldFireRepl || $shouldFireWrong) {
            if ($shouldFireRepl) {
                try {
                    $outgoing = $this->fireOutgoingForIssue($request, [
                        'action_1'                => $request->input('action_1'),
                        'outgoing_needed'         => true,
                        'replacement_sku'         => $request->input('replacement_sku'),
                        'replacement_qty_sending' => $request->input('replacement_qty_sending'),
                        'outgoing_warehouse_id'   => $request->input('outgoing_warehouse_id'),
                        'replacement_tracking'    => $request->input('replacement_tracking'),
                    ], $rowIds, $request->input('order_number'));

                    if ($outgoing['success']) {
                        $outgoingMsg = 'Shopify inventory adjusted by -' . (int) $request->input('replacement_qty_sending') .
                            ' and a row was added to /outgoing-view.';
                    } elseif ($outgoing['error'] && stripos($outgoing['error'], 'already processed') === false) {
                        $outgoingWarning = 'Issue updated, but outgoing could NOT be processed: ' . $outgoing['error'];
                    }
                } catch (\Throwable $e) {
                    $outgoingWarning = 'Issue updated, but outgoing failed: ' . $e->getMessage();
                }
            }

            if ($shouldFireWrong) {
                try {
                    $wsOutgoing = $this->fireWrongSentOutgoingForIssue($request, [
                        'what_happened'                    => $request->input('what_happened'),
                        'wrong_sent_outgoing_needed'       => true,
                        'wrong_sent_sku'                   => $request->input('wrong_sent_sku'),
                        'wrong_sent_qty'                   => $request->input('wrong_sent_qty'),
                        'wrong_sent_outgoing_warehouse_id' => $request->input('wrong_sent_outgoing_warehouse_id'),
                    ], $rowIds, $request->input('order_number'));

                    if ($wsOutgoing['success']) {
                        $wrongSentOutgoingMsg = 'Wrongly sent SKU: Shopify inventory adjusted by -' .
                            (int) $request->input('wrong_sent_qty') . ' and a row was added to /outgoing-view.';
                    } elseif ($wsOutgoing['error'] && stripos($wsOutgoing['error'], 'already processed') === false) {
                        $extra = 'Wrong-item outgoing could NOT be processed: ' . $wsOutgoing['error'];
                        $outgoingWarning = $outgoingWarning ? ($outgoingWarning . ' | ' . $extra) : $extra;
                    }
                } catch (\Throwable $e) {
                    $extra = 'Wrong-item outgoing failed: ' . $e->getMessage();
                    $outgoingWarning = $outgoingWarning ? ($outgoingWarning . ' | ' . $extra) : $extra;
                }
            }
        }

        return response()->json([
            'message'          => 'Issue updated. Department changes have been reconciled across sibling rows.'
                . ($outgoingMsg ? ' ' . $outgoingMsg : '')
                . ($wrongSentOutgoingMsg ? ' ' . $wrongSentOutgoingMsg : ''),
            'group_id'         => $groupId,
            'outgoing_warning' => $outgoingWarning,
        ]);
    }

    /**
     * Calls /outgoing-view's pipeline once for an issue (or a group of dept-split
     * sibling rows that all share the same SKU/qty). Adjusts Shopify inventory
     * by -$qty and writes an `inventories` row of type=outgoing. Marks every
     * affected issue row with `outgoing_processed_at` + `outgoing_inventory_id`
     * so re-saves are idempotent.
     *
     * @param  int[]  $issueRowIds  Issue row IDs to flag as processed on success.
     * @return array{success: bool, error: string|null, inventory_id: int|null}
     */
    private function fireOutgoingForIssue(
        Request $request,
        array $validated,
        array $issueRowIds,
        ?string $orderNumber = null
    ): array {
        if (empty($issueRowIds)) {
            return ['success' => false, 'error' => 'No issue rows to mark.', 'inventory_id' => null];
        }

        $needed  = (bool) ($validated['outgoing_needed'] ?? false);
        if (! $needed) {
            return ['success' => false, 'error' => 'Outgoing not requested.', 'inventory_id' => null];
        }

        $sku  = isset($validated['replacement_sku']) ? trim((string) $validated['replacement_sku']) : '';
        $qty  = isset($validated['replacement_qty_sending']) ? (int) $validated['replacement_qty_sending'] : 0;
        $whId = (int) ($validated['outgoing_warehouse_id'] ?? 0);
        if ($sku === '' || $qty <= 0 || $whId <= 0) {
            return ['success' => false, 'error' => 'Replacement SKU, qty and warehouse are required.', 'inventory_id' => null];
        }

        // Skip if any sibling has already been processed (idempotency guard).
        $alreadyProcessed = DB::table($this->issuesTable())
            ->whereIn('id', $issueRowIds)
            ->whereNotNull('outgoing_processed_at')
            ->exists();
        if ($alreadyProcessed) {
            return ['success' => false, 'error' => 'Outgoing already processed for this issue.', 'inventory_id' => null];
        }

        $tracking = isset($validated['replacement_tracking']) ? trim((string) $validated['replacement_tracking']) : null;
        if ($tracking === '') {
            $tracking = null;
        }

        $outgoing = app(OutgoingController::class)->processOutgoingFromIssue($sku, $qty, [
            'warehouse_id'         => $whId,
            'reason'               => 'Replacement (All Issues)',
            'comment'              => 'Auto from All Issues #' . implode(',', $issueRowIds),
            'replacement_tracking' => $tracking,
            'order_id'             => $orderNumber,
        ]);

        if ($outgoing['success']) {
            DB::table($this->issuesTable())
                ->whereIn('id', $issueRowIds)
                ->update([
                    'outgoing_processed_at' => now(),
                    'outgoing_inventory_id' => $outgoing['inventory_id'],
                    'updated_at'            => now(),
                ]);
        }

        return $outgoing;
    }

    /**
     * Mirror of {@see self::fireOutgoingForIssue()} for the Wrong Item Sent
     * sub-section. When the user ticks "Outgoing needed?" inside the Wrong
     * Item Sent panel, we treat the wrongly-sent SKU as having physically
     * left the warehouse and fire the same Outgoing pipeline — adjusting
     * Shopify inventory by -wrong_sent_qty and writing an `inventories` row
     * of type=outgoing.
     *
     * Lives independently of the Replacement outgoing flow so a single issue
     * can fire BOTH (replacement SKU + wrongly sent SKU) on one save.
     *
     * @param  int[]  $issueRowIds  Issue row IDs to flag as processed on success.
     * @return array{success: bool, error: string|null, inventory_id: int|null}
     */
    private function fireWrongSentOutgoingForIssue(
        Request $request,
        array $validated,
        array $issueRowIds,
        ?string $orderNumber = null
    ): array {
        if (empty($issueRowIds)) {
            return ['success' => false, 'error' => 'No issue rows to mark.', 'inventory_id' => null];
        }
        if (! Schema::hasColumn($this->issuesTable(), 'wrong_sent_outgoing_processed_at')) {
            return ['success' => false, 'error' => 'wrong_sent_outgoing_* columns are missing — run the migration.', 'inventory_id' => null];
        }

        $whatHappened = isset($validated['what_happened']) ? trim((string) $validated['what_happened']) : '';
        $isWrongItem  = strcasecmp($whatHappened, 'Wrong Item Sent') === 0;
        $needed       = (bool) ($validated['wrong_sent_outgoing_needed'] ?? false);
        if (! $isWrongItem || ! $needed) {
            return ['success' => false, 'error' => 'Wrong-item outgoing not requested.', 'inventory_id' => null];
        }

        $sku  = isset($validated['wrong_sent_sku']) ? trim((string) $validated['wrong_sent_sku']) : '';
        $qty  = isset($validated['wrong_sent_qty']) ? (int) $validated['wrong_sent_qty'] : 0;
        $whId = (int) ($validated['wrong_sent_outgoing_warehouse_id'] ?? 0);
        if ($sku === '' || $qty <= 0 || $whId <= 0) {
            return ['success' => false, 'error' => 'Wrongly sent SKU, qty and warehouse are required.', 'inventory_id' => null];
        }

        // Skip if any sibling has already been processed (idempotency guard).
        $alreadyProcessed = DB::table($this->issuesTable())
            ->whereIn('id', $issueRowIds)
            ->whereNotNull('wrong_sent_outgoing_processed_at')
            ->exists();
        if ($alreadyProcessed) {
            return ['success' => false, 'error' => 'Wrong-item outgoing already processed for this issue.', 'inventory_id' => null];
        }

        $outgoing = app(OutgoingController::class)->processOutgoingFromIssue($sku, $qty, [
            'warehouse_id' => $whId,
            'reason'       => 'Wrong Item Sent (All Issues)',
            'comment'      => 'Auto (wrong item) from All Issues #' . implode(',', $issueRowIds),
            'order_id'     => $orderNumber,
        ]);

        if ($outgoing['success']) {
            DB::table($this->issuesTable())
                ->whereIn('id', $issueRowIds)
                ->update([
                    'wrong_sent_outgoing_processed_at' => now(),
                    'wrong_sent_outgoing_inventory_id' => $outgoing['inventory_id'],
                    'updated_at'                       => now(),
                ]);
        }

        return $outgoing;
    }

    /**
     * Normalize extra Replacement / Alternate Sent SKU rows from the modal.
     *
     * @param  mixed  $raw
     * @return list<array{sku: string, qty: float, tracking: ?string, outgoing_needed: bool, outgoing_warehouse_id: ?int, outgoing_processed_at: ?string, outgoing_inventory_id: ?int}>
     */
    private function parseReplacementExtraLines($raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $line) {
            if (! is_array($line)) {
                continue;
            }
            $sku = trim((string) ($line['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $tracking = trim((string) ($line['tracking'] ?? ''));
            $neededRaw = $line['outgoing_needed'] ?? false;
            $needed = $neededRaw === true
                || $neededRaw === 1
                || $neededRaw === '1'
                || $neededRaw === 'true'
                || $neededRaw === 'on';
            $whRaw = $line['outgoing_warehouse_id'] ?? null;
            $whId = ($whRaw !== null && $whRaw !== '') ? (int) $whRaw : null;
            $processedAt = isset($line['outgoing_processed_at']) ? trim((string) $line['outgoing_processed_at']) : '';
            $invRaw = $line['outgoing_inventory_id'] ?? null;

            $out[] = [
                'sku' => $sku,
                'qty' => isset($line['qty']) && $line['qty'] !== '' ? (float) $line['qty'] : 0.0,
                'tracking' => $tracking !== '' ? $tracking : null,
                'outgoing_needed' => $needed,
                'outgoing_warehouse_id' => $needed ? $whId : null,
                'outgoing_processed_at' => $processedAt !== '' ? $processedAt : null,
                'outgoing_inventory_id' => ($invRaw !== null && $invRaw !== '') ? (int) $invRaw : null,
            ];
            if (count($out) >= 15) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param  mixed  $raw
     * @return list<array<string, mixed>>
     */
    private function presentReplacementExtraLines($raw): array
    {
        $lines = $this->parseReplacementExtraLines($raw);
        foreach ($lines as $i => $line) {
            $lines[$i]['outgoing_warehouse_name'] = $this->warehouseNameById($line['outgoing_warehouse_id'] ?? null);
        }

        return $lines;
    }

    /**
     * Keep Shopify processed flags when an edit resubmits extra SKU rows.
     */
    private function mergeReplacementExtraLineProcessed(?string $incomingJson, $existingRaw): ?string
    {
        $incoming = $this->parseReplacementExtraLines($incomingJson);
        if ($incoming === []) {
            return null;
        }
        $existing = $this->parseReplacementExtraLines($existingRaw);
        foreach ($incoming as $i => $line) {
            if (! empty($line['outgoing_processed_at'])) {
                continue;
            }
            $prev = $existing[$i] ?? null;
            if ($prev
                && strcasecmp((string) ($prev['sku'] ?? ''), $line['sku']) === 0
                && ! empty($prev['outgoing_processed_at'])
            ) {
                $incoming[$i]['outgoing_processed_at'] = $prev['outgoing_processed_at'];
                $incoming[$i]['outgoing_inventory_id'] = $prev['outgoing_inventory_id'] ?? null;
            }
        }

        return json_encode(array_values($incoming));
    }

    /**
     * Fire /outgoing-view for each extra replacement SKU that has
     * "Outgoing needed?" checked and has not already been processed.
     *
     * @param  int[]  $issueRowIds
     * @return array{messages: list<string>, warnings: list<string>}
     */
    private function fireExtraReplacementOutgoings(array $issueRowIds, ?string $orderNumber, string $action): array
    {
        $messages = [];
        $warnings = [];
        if ($issueRowIds === [] || ! Schema::hasColumn($this->issuesTable(), 'replacement_extra_lines')) {
            return ['messages' => $messages, 'warnings' => $warnings];
        }

        $first = DB::table($this->issuesTable())->whereIn('id', $issueRowIds)->first();
        if (! $first) {
            return ['messages' => $messages, 'warnings' => $warnings];
        }

        $lines = $this->parseReplacementExtraLines($first->replacement_extra_lines ?? null);
        if ($lines === []) {
            return ['messages' => $messages, 'warnings' => $warnings];
        }

        $changed = false;
        foreach ($lines as $i => $line) {
            if (empty($line['outgoing_needed'])) {
                continue;
            }
            if (! empty($line['outgoing_processed_at'])) {
                continue;
            }
            $sku = trim((string) ($line['sku'] ?? ''));
            $qty = (int) ($line['qty'] ?? 0);
            $whId = (int) ($line['outgoing_warehouse_id'] ?? 0);
            $label = $sku !== '' ? $sku : ('SKU ' . ($i + 2));
            if ($sku === '' || $qty <= 0 || $whId <= 0) {
                $warnings[] = 'Extra replacement ' . $label . ': SKU, qty and warehouse are required.';
                continue;
            }

            try {
                $outgoing = app(OutgoingController::class)->processOutgoingFromIssue($sku, $qty, [
                    'warehouse_id' => $whId,
                    'reason' => 'Replacement (All Issues)',
                    'comment' => 'Auto extra SKU from All Issues #' . implode(',', $issueRowIds),
                    'replacement_tracking' => $line['tracking'] ?? null,
                    'order_id' => $orderNumber,
                ]);
            } catch (\Throwable $e) {
                $warnings[] = 'Extra replacement ' . $label . ': ' . $e->getMessage();
                continue;
            }

            if (! empty($outgoing['success'])) {
                $lines[$i]['outgoing_processed_at'] = now()->toDateTimeString();
                $lines[$i]['outgoing_inventory_id'] = $outgoing['inventory_id'] ?? null;
                $changed = true;
                $messages[] = 'Extra SKU ' . $label . ': Shopify inventory adjusted by -' . $qty
                    . ' and a row was added to /outgoing-view.';
            } elseif (! empty($outgoing['error'])) {
                $warnings[] = 'Extra replacement ' . $label . ': ' . $outgoing['error'];
            }
        }

        if ($changed) {
            DB::table($this->issuesTable())
                ->whereIn('id', $issueRowIds)
                ->update([
                    'replacement_extra_lines' => json_encode(array_values($lines)),
                    'updated_at' => now(),
                ]);
        }

        return ['messages' => $messages, 'warnings' => $warnings];
    }
}
