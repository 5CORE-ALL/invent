<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\ContainerQuotation;
use App\Models\ContainerQuoteReceived;
use App\Models\ContainerQuoteRequest;
use App\Models\Supplier;
use App\Models\TransitContainerDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ContainerQuotationController extends Controller
{
    /** Private folder (storage/app) for screenshots attached to manually entered quotes. */
    private const SHOT_DIR = 'container-quote-screenshots';

    private const SHOT_NAME_REGEX = '/^[A-Za-z0-9]{20,64}\.(png|jpe?g|gif|webp)$/i';

    private const FIELDS = [
        'supplier', 'container_size', 'pickup_address', 'loading_port', 'via_port', 'discharge_port',
        'gross_weight',
    ];

    public function index()
    {
        // Forwarder dropdown: everyone saved as type "Forwarders" on the Suppliers page,
        // plus any name already used on a received quote. Reference is shown next to the name.
        $hasReference = Schema::hasColumn('suppliers', 'reference');
        $forwarderRows = [];
        Supplier::query()
            ->whereNull('deleted_at')->where('type', 'Forwarders')
            ->whereNotNull('name')->where('name', '!=', '')
            ->get($hasReference ? ['name', 'reference'] : ['name'])
            ->each(function ($s) use (&$forwarderRows) {
                $name = trim((string) $s->name);
                if ($name === '') {
                    return;
                }
                $forwarderRows[mb_strtolower($name)] = [
                    'name' => $name,
                    'reference' => trim((string) ($s->reference ?? '')) ?: null,
                ];
            });
        ContainerQuoteReceived::query()
            ->whereNotNull('forwarder')->where('forwarder', '!=', '')
            ->pluck('forwarder')
            ->each(function ($name) use (&$forwarderRows) {
                $name = trim((string) $name);
                $key = mb_strtolower($name);
                if ($name !== '' && ! isset($forwarderRows[$key])) {
                    $forwarderRows[$key] = ['name' => $name, 'reference' => null];
                }
            });
        $forwarders = collect($forwarderRows)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        // Shipping lines used on any quote so far — offered as a dropdown next time.
        $shippingLines = ContainerQuoteReceived::query()
            ->whereNotNull('shipping_line')->where('shipping_line', '!=', '')
            ->pluck('shipping_line')
            ->map(fn ($s) => trim((string) $s))->filter()
            ->unique(fn ($s) => mb_strtolower($s))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        $suppliers = Supplier::where('type', 'Supplier')
            ->whereNotNull('name')->where('name', '!=', '')
            ->distinct()->orderBy('name')->pluck('name');

        $canEdit = $this->canFill();

        // Last pickup address + loading port saved for each supplier — reused to prefill the Q form next time.
        $supplierDefaults = [];
        ContainerQuotation::query()
            ->whereNotNull('supplier')->where('supplier', '!=', '')
            ->orderBy('updated_at')->orderBy('id')
            ->get(['supplier', 'pickup_address', 'loading_port'])
            ->each(function ($q) use (&$supplierDefaults) {
                $key = mb_strtolower(trim((string) $q->supplier));
                foreach (['pickup_address', 'loading_port'] as $f) {
                    if (trim((string) $q->{$f}) !== '') {
                        $supplierDefaults[$key][$f] = $q->{$f};
                    }
                }
            });

        // Mailboxes the Send popup can use. purchase@5core.com is always one of them.
        $quoteMail = app(ContainerQuoteRequestController::class);
        $senderOptions = array_values($quoteMail->senderOptions());
        $senderKey = $quoteMail->defaultSenderKey();
        $senderEmail = collect($senderOptions)->firstWhere('key', $senderKey)['email'] ?? 'sourcing1@5core.com';

        return view('purchase-master.container_quotations.index', compact('forwarders', 'suppliers', 'canEdit', 'supplierDefaults', 'senderEmail', 'senderOptions', 'senderKey', 'shippingLines'));
    }

    /**
     * One row per container listed on /ready-to-ship (open containers),
     * latest container first, joined with any saved quotation details.
     */
    public function data(): JsonResponse
    {
        $containers = $this->readyToShipContainers();
        $quotes = ContainerQuotation::whereIn('container_number', $containers)->get()->keyBy('container_number');
        $received = ContainerQuoteReceived::whereIn('container_number', $containers)
            ->orderBy('id')->get()->groupBy('container_number');
        $canFill = $this->canFill();
        $requests = [];
        if ($canFill && Schema::hasTable('container_quote_requests')) {
            $requestController = app(ContainerQuoteRequestController::class);
            foreach (ContainerQuoteRequest::whereIn('container_number', $containers)->pluck('container_number')->unique() as $cn) {
                $requests[$cn] = $requestController->requestRows($cn, true);
            }
        }

        $hidden = Schema::hasTable('container_quotation_hidden')
            ? DB::table('container_quotation_hidden')->whereIn('container_number', $containers)->pluck('container_number')->all()
            : [];
        $hidden = array_flip($hidden);

        $rows = [];
        foreach ($containers as $name) {
            $q = $quotes->get($name);
            $rows[] = [
                'container_number' => $name,
                'has_details' => (bool) $q,
                'hidden' => isset($hidden[$name]),
                'supplier' => $q->supplier ?? null,
                'container_size' => $q->container_size ?? null,
                'pickup_address' => $q->pickup_address ?? null,
                'loading_port' => $q->loading_port ?? null,
                'via_port' => $q->via_port ?? null,
                'discharge_port' => $q->discharge_port ?? null,
                'gross_weight' => $q->gross_weight ?? null,
                'updated_by' => $q->updated_by ?? null,
                'updated_at' => $q && $q->updated_at ? $q->updated_at->format('d M Y, H:i') : null,
                'quotes' => $this->quoteRows($received->get($name)),
                'requests' => $requests[$name] ?? [],
            ];
        }

        return response()->json($rows);
    }

    /**
     * Hide / unhide containers from the default list (shared by everyone; nothing is deleted).
     */
    public function hide(Request $request): JsonResponse
    {
        if (! $this->canFill()) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'containers' => 'required|array|min:1|max:500',
            'containers.*' => 'required|string|max:191',
            'hidden' => 'required|boolean',
        ]);

        if (! Schema::hasTable('container_quotation_hidden')) {
            return response()->json([
                'success' => false,
                'message' => 'Hide is not set up on the server yet — run: php artisan migrate',
            ], 500);
        }

        $names = array_values(array_intersect(array_unique($data['containers']), $this->readyToShipContainers()));
        if ($names === []) {
            return response()->json(['success' => false, 'message' => 'No matching containers.'], 404);
        }

        if ($data['hidden']) {
            $by = trim((string) (Auth::user()->name ?? '')) ?: 'System';
            foreach ($names as $name) {
                DB::table('container_quotation_hidden')->updateOrInsert(
                    ['container_number' => $name],
                    ['hidden_by' => $by, 'hidden_at' => now()]
                );
            }
        } else {
            DB::table('container_quotation_hidden')->whereIn('container_number', $names)->delete();
        }

        return response()->json(['success' => true, 'containers' => $names, 'hidden' => (bool) $data['hidden']]);
    }

    /** Approval time in California time (America/Los_Angeles), e.g. "18 NOV 26, 10:33 AM PST". */
    private function approvedAtLabel($approvedAt): ?string
    {
        if (empty($approvedAt)) {
            return null;
        }

        $t = \Illuminate\Support\Carbon::parse($approvedAt)->setTimezone('America/Los_Angeles');

        return strtoupper($t->format('j M y')).', '.$t->format('g:i A T');
    }

    /**
     * Approve one received quote for a container. Only one quote stays approved.
     * Removing that approval, or moving it to another quote, requires a reason.
     */
    public function approve(Request $request): JsonResponse
    {
        if (! $this->canFill()) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'quote_id' => 'required|integer',
            'clear' => 'nullable|boolean',
            'reason' => 'nullable|string|max:1000',
        ]);

        if (! Schema::hasColumn('container_quote_received', 'approved_at')) {
            return response()->json([
                'success' => false,
                'message' => 'Approval is not set up on the server yet — run: php artisan migrate',
            ], 500);
        }

        $quote = ContainerQuoteReceived::find($data['quote_id']);
        if (! $quote || ! in_array($quote->container_number, $this->readyToShipContainers(), true)) {
            return response()->json(['success' => false, 'message' => 'Quote not found.'], 404);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        $clear = ! empty($data['clear']);
        $user = trim((string) (Auth::user()->name ?? '')) ?: 'System';
        $already = ContainerQuoteReceived::where('container_number', $quote->container_number)
            ->whereNotNull('approved_at')->first();
        $changing = $clear || ($already && (int) $already->id !== (int) $quote->id);

        if ($changing && $reason === '') {
            return response()->json([
                'success' => false,
                'message' => 'A reason is required to change the approval.',
            ], 422);
        }
        if ($changing && ! $this->approvalChangeReady()) {
            return response()->json([
                'success' => false,
                'message' => 'Changing an approval is not set up on the server yet — run: php artisan migrate',
            ], 500);
        }
        if ($clear && (empty($quote->approved_at) || ($already && (int) $already->id !== (int) $quote->id))) {
            return response()->json([
                'success' => false,
                'message' => 'This quote is not the approved one.',
            ], 422);
        }

        DB::transaction(function () use ($quote, $already, $clear, $reason, $user, $changing) {
            if ($clear) {
                $this->logApprovalChange($quote, 'cleared', $reason, null, $user);
                $quote->approved_by = null;
                $quote->approved_at = null;
                $quote->approval_reason = null;
                $quote->save();

                return;
            }

            if ($already && (int) $already->id !== (int) $quote->id) {
                $this->logApprovalChange($quote, 'changed', $reason, $already, $user);
                $already->approved_by = null;
                $already->approved_at = null;
                $already->approval_reason = null;
                $already->save();
            } elseif (! $quote->approved_at) {
                $this->logApprovalChange($quote, 'approved', $reason, null, $user);
            }

            if (! $quote->approved_at || $changing) {
                $quote->approved_by = $user;
                $quote->approved_at = now();
                if (Schema::hasColumn('container_quote_received', 'approval_reason')) {
                    $quote->approval_reason = $reason !== '' ? $reason : null;
                }
                $quote->save();
            }
        });

        return response()->json([
            'success' => true,
            'container_number' => $quote->container_number,
            'quotes' => $this->quoteRows(
                ContainerQuoteReceived::where('container_number', $quote->container_number)->orderBy('id')->get()
            ),
            'requests' => app(ContainerQuoteRequestController::class)->requestRows($quote->container_number, true),
        ]);
    }

    private function approvalChangeReady(): bool
    {
        return Schema::hasColumn('container_quote_received', 'approval_reason')
            && Schema::hasTable('container_quote_approval_log');
    }

    private function logApprovalChange(ContainerQuoteReceived $quote, string $action, string $reason, ?ContainerQuoteReceived $previous, string $user): void
    {
        if (! Schema::hasTable('container_quote_approval_log')) {
            return;
        }

        DB::table('container_quote_approval_log')->insert([
            'quote_id' => $quote->id,
            'container_number' => $quote->container_number,
            'forwarder' => $quote->forwarder,
            'action' => $action,
            'previous_quote_id' => $previous?->id,
            'previous_forwarder' => $previous?->forwarder,
            'reason' => $reason !== '' ? $reason : null,
            'changed_by' => $user,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * "C" (Clear) in the QR Form: wipe the quote a forwarder submitted (one row, or several ticked rows at once)
     * so the form is blank again and can be sent to them for fresh data. Their link stays the same.
     * A full copy of what was cleared (including any resubmissions) is kept in container_quote_clear_log.
     * An approved quote is never cleared.
     */
    public function clear(Request $request): JsonResponse
    {
        if (! $this->canFill()) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'container_number' => 'required|string|max:255',
            'request_ids' => 'nullable|array|max:100',
            'request_ids.*' => 'integer',
            'quote_ids' => 'nullable|array|max:100',   // manual quotes (entered by hand, no forwarder request)
            'quote_ids.*' => 'integer',
        ]);
        if (empty($data['request_ids']) && empty($data['quote_ids'])) {
            return response()->json(['success' => false, 'message' => 'Nothing selected to clear.'], 422);
        }

        $container = trim($data['container_number']);
        if (! in_array($container, $this->readyToShipContainers(), true)) {
            return response()->json(['success' => false, 'message' => 'Unknown container.'], 404);
        }
        if (! Schema::hasTable('container_quote_clear_log')) {
            return response()->json([
                'success' => false,
                'message' => 'Clear is not set up on the server yet — run: php artisan migrate',
            ], 500);
        }

        $user = trim((string) (Auth::user()->name ?? '')) ?: 'System';
        $hasRevs = Schema::hasTable('container_quote_resubmissions');
        $cleared = [];
        $skipped = [];

        $reqs = ContainerQuoteRequest::where('container_number', $container)
            ->whereIn('id', array_map('intval', $data['request_ids'] ?? []))->orderBy('id')->get();
        $manual = ContainerQuoteReceived::where('container_number', $container)->whereNull('request_id')
            ->whereIn('id', array_map('intval', $data['quote_ids'] ?? []))->orderBy('id')->get();

        DB::transaction(function () use ($reqs, $manual, $container, $user, $hasRevs, &$cleared, &$skipped) {
            // Manual quotes: a copy goes to the log, then the row is removed (its screenshot file is kept for the log).
            foreach ($manual as $q) {
                $label = trim((string) $q->forwarder) !== '' ? $q->forwarder : 'Manual quote';
                if (! empty($q->approved_at)) {
                    $skipped[] = $label.' (manual): approved quote cannot be cleared';
                    continue;
                }
                DB::table('container_quote_clear_log')->insert([
                    'request_id' => 0,
                    'container_number' => $container,
                    'forwarder' => $label.' (manual)',
                    'snapshot' => json_encode(['quote' => $q->toArray(), 'manual' => true], JSON_UNESCAPED_UNICODE),
                    'cleared_by' => $user,
                    'cleared_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $q->delete();
                $cleared[] = $label.' (manual)';
            }

            foreach ($reqs as $req) {
                $quote = ContainerQuoteReceived::where('request_id', $req->id)->first();
                if (! $quote) {
                    $skipped[] = $req->forwarder_name.': no quote to clear';
                    continue;
                }
                if (! empty($quote->approved_at)) {
                    $skipped[] = $req->forwarder_name.': approved quote cannot be cleared';
                    continue;
                }

                $revs = $hasRevs ? DB::table('container_quote_resubmissions')->where('request_id', $req->id)->orderBy('revision_no')->get() : collect();
                DB::table('container_quote_clear_log')->insert([
                    'request_id' => $req->id,
                    'container_number' => $container,
                    'forwarder' => $req->forwarder_name,
                    'snapshot' => json_encode([
                        'quote' => $quote->toArray(),
                        'resubmissions' => $revs->map(fn ($r) => (array) $r)->all(),
                        'submitted_at' => optional($req->submitted_at)->toDateTimeString(),
                    ], JSON_UNESCAPED_UNICODE),
                    'cleared_by' => $user,
                    'cleared_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($hasRevs) {
                    DB::table('container_quote_resubmissions')->where('request_id', $req->id)->delete();
                }
                $quote->delete();

                $reset = ['submitted_at' => null, 'quote_changed_at' => null, 'quote_changes' => null];
                if (Schema::hasColumn('container_quote_requests', 'allow_resubmission')) {
                    $reset['allow_resubmission'] = false;
                }
                $req->update($reset);
                $cleared[] = $req->forwarder_name;
            }
        });

        return response()->json([
            'success' => true,
            'container_number' => $container,
            'cleared' => $cleared,
            'skipped' => $skipped,
            'quotes' => $this->quoteRows(
                ContainerQuoteReceived::where('container_number', $container)->orderBy('id')->get()
            ),
            'requests' => app(ContainerQuoteRequestController::class)->requestRows($container, true),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        if (! $this->canFill()) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'container_number' => 'required|string|max:255',
            'supplier' => 'nullable|string|max:255',
            'container_size' => 'nullable|string|max:50',
            'pickup_address' => 'nullable|string|max:2000',
            'loading_port' => 'nullable|string|max:255',
            'via_port' => 'nullable|string|max:255',
            'discharge_port' => 'nullable|string|max:255',
            'gross_weight' => 'nullable|string|max:100',
        ]);

        $container = trim($data['container_number']);
        if (! in_array($container, $this->readyToShipContainers(), true)) {
            return response()->json(['success' => false, 'message' => 'Unknown container.'], 422);
        }

        $values = [];
        foreach (self::FIELDS as $f) {
            $v = $data[$f] ?? null;
            $values[$f] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        }
        $values['updated_by'] = trim((string) (Auth::user()->name ?? '')) ?: 'System';

        $quote = ContainerQuotation::updateOrCreate(['container_number' => $container], $values);

        return response()->json([
            'success' => true,
            'row' => [
                'container_number' => $quote->container_number,
                'has_details' => true,
                'supplier' => $quote->supplier,
                'container_size' => $quote->container_size,
                'pickup_address' => $quote->pickup_address,
                'loading_port' => $quote->loading_port,
                'via_port' => $quote->via_port,
                'discharge_port' => $quote->discharge_port,
                'gross_weight' => $quote->gross_weight,
                'updated_by' => $quote->updated_by,
                'updated_at' => $quote->updated_at ? $quote->updated_at->format('d M Y, H:i') : null,
            ],
        ]);
    }

    /**
     * Replace the set of received forwarder quotes for one container.
     */
    public function saveQuotes(Request $request): JsonResponse
    {
        if (! $this->canFill()) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'container_number' => 'required|string|max:255',
            'quotes' => 'nullable|array|max:50',
            'quotes.*.id' => 'nullable|integer',
            'quotes.*.request_id' => 'nullable|integer',
            'quotes.*.forwarder' => 'nullable|string|max:255',
            'quotes.*.shipping_line' => 'nullable|string|max:255',
            'quotes.*.landing_sea_port' => 'nullable|string|max:255',
            'quotes.*.est_dt_sail' => 'nullable|date',
            'quotes.*.pickup_charges' => 'nullable|numeric|min:0',
            'quotes.*.document_charges' => 'nullable|numeric|min:0',
            'quotes.*.freight' => 'nullable|numeric|min:0',
            'quotes.*.total' => 'nullable|numeric|min:0',
            'quotes.*.mail_text' => 'nullable|string|max:20000',
            'quotes.*.screenshot_path' => ['nullable', 'string', 'max:100', 'regex:'.self::SHOT_NAME_REGEX],
        ]);

        $container = trim($data['container_number']);
        if (! in_array($container, $this->readyToShipContainers(), true)) {
            return response()->json(['success' => false, 'message' => 'Unknown container.'], 422);
        }

        $user = trim((string) (Auth::user()->name ?? '')) ?: 'System';
        $validRequestIds = ContainerQuoteRequest::where('container_number', $container)->pluck('id')->all();
        // Approved quotes are locked: they are never edited, replaced or deleted from this table.
        $approvedIds = Schema::hasColumn('container_quote_received', 'approved_at')
            ? ContainerQuoteReceived::where('container_number', $container)->whereNotNull('approved_at')->pluck('id')->all()
            : [];
        $hasLanding = Schema::hasColumn('container_quote_received', 'landing_sea_port');
        // Mail text + screenshot only exist once the migration has run.
        $hasExtra = Schema::hasColumn('container_quote_received', 'screenshot_path')
            && Schema::hasColumn('container_quote_received', 'mail_text');
        $oldShots = $hasExtra
            ? ContainerQuoteReceived::where('container_number', $container)
                ->when($approvedIds, fn ($qb) => $qb->whereNotIn('id', $approvedIds))
                ->whereNotNull('screenshot_path')->pluck('screenshot_path')->all()
            : [];
        $rows = [];
        foreach (($data['quotes'] ?? []) as $i => $q) {
            if (isset($q['id']) && in_array((int) $q['id'], $approvedIds, true)) {
                continue;
            }
            $fwd = trim((string) ($q['forwarder'] ?? ''));
            $pickup = ($q['pickup_charges'] ?? '') === '' ? null : (float) $q['pickup_charges'];
            $document = ($q['document_charges'] ?? '') === '' ? null : (float) $q['document_charges'];
            $freight = ($q['freight'] ?? '') === '' ? null : (float) $q['freight'];
            $total = ($q['total'] ?? '') === '' ? null : round((float) $q['total'], 2);
            $reqId = isset($q['request_id']) && in_array((int) $q['request_id'], $validRequestIds, true)
                ? (int) $q['request_id'] : null;
            $line = trim((string) ($q['shipping_line'] ?? ''));
            $port = trim((string) ($q['landing_sea_port'] ?? ''));
            $sail = trim((string) ($q['est_dt_sail'] ?? ''));
            if ($fwd === '' && $line === '' && $sail === '' && $pickup === null && $document === null && $freight === null && $total === null) {
                continue; // completely empty row
            }
            // Landing Sea Port is mandatory on quotes typed in by us; quotes that came through the forwarder's form keep theirs as is.
            if ($hasLanding && $reqId === null && $port === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Row '.($i + 1).': Landing Sea Port is mandatory.',
                ], 422);
            }
            if ($fwd === '' || $line === '' || $sail === '' || $pickup === null || $freight === null || $total === null) {
                return response()->json([
                    'success' => false,
                    'message' => 'Row '.($i + 1).': all fields are mandatory (Forwarder, Shipping Line, Est Dt Sail, Pickup Charges, Freight, Total).',
                ], 422);
            }
            if ($total < round($pickup + $document + $freight, 2)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Row '.($i + 1).': Total must include all charges (at least Pickup + Document Charges + Freight).',
                ], 422);
            }
            $row = [
                'container_number' => $container,
                'request_id' => $reqId,
                'source' => $reqId ? 'forwarder' : 'internal',
                'forwarder' => $fwd,
                'shipping_line' => $line === '' ? null : $line,
                'est_dt_sail' => $sail === '' ? null : date('Y-m-d', strtotime($sail)),
                'pickup_charges' => $pickup,
                'document_charges' => $document,
                'freight' => $freight,
                'total' => $total,
                'updated_by' => $user,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if ($hasLanding) {
                $row['landing_sea_port'] = $port === '' ? null : $port;
            }
            if ($hasExtra) {
                // Only manual quotes (no forwarder form link) carry a pasted mail text / screenshot.
                $mailText = $reqId ? '' : trim((string) ($q['mail_text'] ?? ''));
                $shot = $reqId ? '' : trim((string) ($q['screenshot_path'] ?? ''));
                if ($shot !== '' && ! Storage::disk('local')->exists(self::SHOT_DIR.'/'.$shot)) {
                    $shot = '';
                }
                $row['mail_text'] = $mailText === '' ? null : $mailText;
                $row['screenshot_path'] = $shot === '' ? null : $shot;
            }
            $rows[] = $row;
        }

        DB::transaction(function () use ($container, $rows, $approvedIds) {
            ContainerQuoteReceived::where('container_number', $container)
                ->when($approvedIds, fn ($qb) => $qb->whereNotIn('id', $approvedIds))
                ->delete();
            if ($rows) {
                ContainerQuoteReceived::insert($rows);
            }
        });

        // Screenshots of removed / replaced quotes are no longer referenced: delete the files.
        $keptShots = array_filter(array_column($rows, 'screenshot_path'));
        foreach (array_diff($oldShots, $keptShots) as $gone) {
            if (preg_match(self::SHOT_NAME_REGEX, (string) $gone)) {
                Storage::disk('local')->delete(self::SHOT_DIR.'/'.$gone);
            }
        }

        return response()->json([
            'success' => true,
            'container_number' => $container,
            'quotes' => $this->quoteRows(
                ContainerQuoteReceived::where('container_number', $container)->orderBy('id')->get()
            ),
        ]);
    }

    /**
     * Edit ONE received quote (the row's pencil in the QR Form): forwarder name, shipping line, sail date and charges.
     * Without a quote id but with a request id, the quote is created for that request. Approved quotes are locked.
     */
    public function updateQuote(Request $request): JsonResponse
    {
        if (! $this->canFill()) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'container_number' => 'required|string|max:255',
            'quote_id' => 'nullable|integer',
            'request_id' => 'nullable|integer',
            'forwarder' => 'required|string|max:255',
            'shipping_line' => 'required|string|max:255',
            'landing_sea_port' => 'nullable|string|max:255',
            'est_dt_sail' => 'required|date',
            'pickup_charges' => 'required|numeric|min:0',
            'document_charges' => 'nullable|numeric|min:0',
            'freight' => 'required|numeric|min:0',
            'total' => 'required|numeric|min:0',
        ]);

        $container = trim($data['container_number']);
        if (! in_array($container, $this->readyToShipContainers(), true)) {
            return response()->json(['success' => false, 'message' => 'Unknown container.'], 422);
        }

        $pickup = (float) $data['pickup_charges'];
        $document = ($data['document_charges'] ?? '') === '' || $data['document_charges'] === null ? null : (float) $data['document_charges'];
        $freight = (float) $data['freight'];
        $total = round((float) $data['total'], 2);
        if ($total < round($pickup + (float) $document + $freight, 2)) {
            return response()->json([
                'success' => false,
                'message' => 'Total must include all charges (at least Pickup + Document Charges + Freight).',
            ], 422);
        }

        $user = trim((string) (Auth::user()->name ?? '')) ?: 'System';
        $quote = null;
        if (! empty($data['quote_id'])) {
            $quote = ContainerQuoteReceived::where('container_number', $container)->where('id', (int) $data['quote_id'])->first();
            if (! $quote) {
                return response()->json(['success' => false, 'message' => 'Quote not found.'], 404);
            }
            if (! empty($quote->approved_at)) {
                return response()->json(['success' => false, 'message' => 'This quote is approved and locked.'], 422);
            }
        } elseif (! empty($data['request_id'])) {
            $req = ContainerQuoteRequest::where('container_number', $container)->where('id', (int) $data['request_id'])->first();
            if (! $req) {
                return response()->json(['success' => false, 'message' => 'Request not found.'], 404);
            }
            $quote = ContainerQuoteReceived::where('request_id', $req->id)->first();
            if ($quote && ! empty($quote->approved_at)) {
                return response()->json(['success' => false, 'message' => 'This quote is approved and locked.'], 422);
            }
            if (! $quote) {
                $quote = new ContainerQuoteReceived();
                $quote->container_number = $container;
                $quote->request_id = $req->id;
                $quote->source = 'forwarder';
            }
        } else {
            return response()->json(['success' => false, 'message' => 'Quote not found.'], 404);
        }

        $quote->forwarder = trim($data['forwarder']);
        $quote->shipping_line = trim($data['shipping_line']);
        if (Schema::hasColumn('container_quote_received', 'landing_sea_port')) {
            $port = trim((string) ($data['landing_sea_port'] ?? ''));
            if ($port === '' && empty($quote->request_id)) {
                return response()->json(['success' => false, 'message' => 'Landing Sea Port is mandatory.'], 422);
            }
            $quote->landing_sea_port = $port === '' ? null : $port;
        }
        $quote->est_dt_sail = date('Y-m-d', strtotime($data['est_dt_sail']));
        $quote->pickup_charges = $pickup;
        $quote->document_charges = $document;
        $quote->freight = $freight;
        $quote->total = $total;
        $quote->updated_by = $user;
        $quote->save();

        return response()->json([
            'success' => true,
            'container_number' => $container,
            'quotes' => $this->quoteRows(
                ContainerQuoteReceived::where('container_number', $container)->orderBy('id')->get()
            ),
            'requests' => app(ContainerQuoteRequestController::class)->requestRows($container, true),
        ]);
    }

    /** Upload one screenshot for a manual quote; the returned name is sent back with the quote on Save. */
    public function uploadScreenshot(Request $request): JsonResponse
    {
        if (! $this->canFill()) {
            return $this->forbidden();
        }
        if (! Schema::hasColumn('container_quote_received', 'screenshot_path')) {
            return response()->json([
                'success' => false,
                'message' => 'Screenshots are not set up on the server yet — run: php artisan migrate',
            ], 500);
        }

        $request->validate(['screenshot' => 'required|file|mimes:png,jpg,jpeg,gif,webp|max:8192']);

        $file = $request->file('screenshot');
        $ext = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'png'));
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        $name = Str::random(40).'.'.$ext;
        $file->storeAs(self::SHOT_DIR, $name, 'local');

        return response()->json(['success' => true, 'path' => $name]);
    }

    /** Show the screenshot saved on a quote (login required, files are not public). */
    public function screenshot(int $id)
    {
        if (! $this->canFill()) {
            abort(403);
        }

        $quote = ContainerQuoteReceived::find($id);
        $name = (string) ($quote->screenshot_path ?? '');
        if ($name === '' || ! preg_match(self::SHOT_NAME_REGEX, $name)) {
            abort(404);
        }
        $full = Storage::disk('local')->path(self::SHOT_DIR.'/'.$name);
        if (! is_file($full)) {
            abort(404);
        }

        return response()->file($full, ['Cache-Control' => 'private, max-age=3600']);
    }

    /**
     * Quotes entered by hand for one container (no forwarder form link behind them).
     *
     * @return array<int, array<string, mixed>>
     */
    public function manualQuoteRows(string $container): array
    {
        return $this->quoteRows(
            ContainerQuoteReceived::where('container_number', $container)->whereNull('request_id')->orderBy('id')->get()
        );
    }

    /** The quotation forms may only be filled in by 5Core team members (@5core.com). */
    private function canFill(): bool
    {
        $user = Auth::user();

        return $user && method_exists($user, 'is5CoreMember') && $user->is5CoreMember();
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Only 5Core users can fill in this form.',
        ], 403);
    }

    /**
     * @param  \Illuminate\Support\Collection|null  $rows
     * @return array<int, array<string, mixed>>
     */
    private function quoteRows($rows): array
    {
        if (! $rows) {
            return [];
        }

        return $rows->map(fn ($r) => [
            'id' => $r->id,
            'approved_by' => $r->approved_by ?? null,
            'approved_at' => $this->approvedAtLabel($r->approved_at ?? null),
            'approval_reason' => trim((string) ($r->approval_reason ?? '')) !== '' ? $r->approval_reason : null,
            'request_id' => $r->request_id,
            'source' => $r->source,
            'manual' => empty($r->request_id),
            'mail_text' => $r->mail_text ?? null,
            'screenshot_path' => $r->screenshot_path ?? null,
            'screenshot_url' => ! empty($r->screenshot_path) ? route('container.quotations.quotes.screenshot', $r->id) : null,
            'updated_by' => $r->updated_by ?? null,
            'forwarder' => $r->forwarder,
            'shipping_line' => $r->shipping_line,
            'landing_sea_port' => $r->landing_sea_port ?? null,
            'est_dt_sail' => $r->est_dt_sail ? substr((string) $r->est_dt_sail, 0, 10) : null,
            'pickup_charges' => $r->pickup_charges !== null ? (float) $r->pickup_charges : null,
            'document_charges' => $r->document_charges !== null ? (float) $r->document_charges : null,
            'freight' => $r->freight !== null ? (float) $r->freight : null,
            'total' => $r->total !== null ? (float) $r->total : null,
        ])->values()->all();
    }
    /**
     * Same container list the /ready-to-ship page offers (open containers),
     * newest number first.
     *
     * @return array<int, string>
     */
    public function readyToShipContainers(): array
    {
        $names = TransitContainerDetail::where(function ($q) {
            $q->whereNull('status')->orWhereRaw("TRIM(status) = ''");
        })->distinct()->pluck('tab_name')
            ->map(fn ($n) => trim((string) $n))
            ->filter(fn ($n) => $n !== '')
            ->unique()->values()->all();

        usort($names, fn ($a, $b) => strnatcasecmp($b, $a));

        return $names;
    }
}