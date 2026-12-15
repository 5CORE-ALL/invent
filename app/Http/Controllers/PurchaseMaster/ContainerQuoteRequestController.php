<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\ContainerQuotation;
use App\Models\ContainerQuoteReceived;
use App\Models\ContainerQuoteRequest;
use App\Models\ContainerQuoteResubmission;
use App\Models\Supplier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Forwarder quote requests for the Quotations Container page.
 *
 *  - 5Core users manage forwarders, edit the email text, and send a separate
 *    email (with a personal secure link) to every selected forwarder.
 *  - The forwarder opens the link (no login), sees the container details
 *    read-only, fills in the quote, and it is saved straight into the app.
 */
class ContainerQuoteRequestController extends Controller
{
    private const FORWARDER_TYPE = 'Forwarders';

    private const TYPES = ['Supplier', 'Forwarders', 'Photographer'];

    private const SENDER_EMAIL = 'sourcing1@5core.com';

    private const SENDER_NAME = '5Core Sourcing';

    private const PURCHASE_EMAIL = 'purchase@5core.com';

    private const PURCHASE_NAME = '5Core Purchase';

    private const DEFAULT_SUBJECT = 'Quotation request - {container} ({loading_port} to {discharge_port})';

    private const DEFAULT_BODY = "Dear {forwarder},\n\n"
        ."Please share your best all-inclusive quotation for the following shipment:\n\n"
        ."Container: {container}\n"
        ."Container size: {container_size}\n"
        ."Pickup address: {pickup_address}\n"
        ."Load port: {loading_port}\n"
        ."Via port: {via_port}\n"
        ."Discharge port: {discharge_port}\n"
        ."Gross weight: {gross_weight}\n\n"
        ."Kindly fill in your quote (shipping line, estimated sailing date, pickup charges and freight) using this secure form:\n"
        ."{link}\n\n"
        ."Thanks & regards,\n"
        .'5Core Sourcing Team';

    private const PLACEHOLDERS = [
        'forwarder', 'container', 'container_size', 'pickup_address', 'loading_port',
        'via_port', 'discharge_port', 'gross_weight', 'link',
    ];

    // ── Internal (5Core users) ────────────────────────────────────────────

    /**
     * Forwarder pool for the "Forwarder" button. Names come from the Suppliers page
     * (same `suppliers` table), filtered by type — Forwarders by default.
     */
    public function forwarders(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $type = trim((string) $request->query('type', self::FORWARDER_TYPE));

        return response()->json($this->forwarderPayload($type));
    }

    /** "+ Add" — create a new party on the Suppliers page data (default type Forwarders). */
    public function saveForwarder(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'reference' => 'nullable|string|max:100',
            'company' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:100',
            'type' => 'required|string|in:'.implode(',', self::TYPES),
        ]);

        $name = trim($data['name']);
        $exists = Supplier::whereNull('deleted_at')
            ->where('type', $data['type'])->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'A '.$data['type'].' with this name already exists.',
            ], 422);
        }

        $supplier = new Supplier();
        $supplier->type = $data['type'];
        $supplier->category_id = '';
        $supplier->name = $name;
        $supplier->company = ! empty($data['company']) ? trim($data['company']) : null;
        if (Schema::hasColumn('suppliers', 'reference')) {
            $supplier->reference = trim((string) ($data['reference'] ?? '')) !== '' ? trim((string) $data['reference']) : null;
        }
        $supplier->email = ! empty($data['email']) ? trim($data['email']) : null;
        try {
            $supplier->save();
        } catch (\Illuminate\Database\QueryException $e) {
            // Some databases (e.g. local dumps) have an id column without AUTO_INCREMENT.
            if (! str_contains($e->getMessage(), "'id' doesn't have a default value")) {
                throw $e;
            }
            $newId = (int) Supplier::max('id') + 1;
            $supplier->id = $newId;
            $supplier->save();
            $supplier->id = $newId; // lastInsertId is 0 without AUTO_INCREMENT
        }

        // Newly added party is selected straight away.
        $ids = $this->selectedIds();
        $ids[] = (int) $supplier->id;
        $this->storeSelectedIds($ids);

        return response()->json($this->forwarderPayload($data['type']));
    }

    /** Edit the name / company / email of a party listed in the Forwarder modal (same `suppliers` row). */
    public function updateForwarder(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate([
            'id' => 'required|integer',
            'name' => 'required|string|max:100',
            'reference' => 'nullable|string|max:100',
            'company' => 'nullable|string|max:100',
            'email' => 'nullable|string|max:255',
        ]);

        $supplier = Supplier::whereNull('deleted_at')->where('id', (int) $data['id'])->first();
        if (! $supplier || ! in_array($supplier->type, self::TYPES, true)) {
            return response()->json(['success' => false, 'message' => 'Not found.'], 404);
        }

        $name = trim($data['name']);
        $dup = Supplier::whereNull('deleted_at')->where('type', $supplier->type)
            ->where('id', '!=', $supplier->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => 'A '.$supplier->type.' with this name already exists.',
            ], 422);
        }

        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '') {
            $valid = $this->extractEmails($email);
            $tokens = array_filter(preg_split('/[;,\s]+/', $email) ?: [], fn ($t) => trim($t) !== '');
            if (! $valid || count($valid) !== count($tokens)) {
                return response()->json(['success' => false, 'message' => 'Enter a valid email address.'], 422);
            }
        }

        $oldName = trim((string) $supplier->name);
        $supplier->name = $name;
        $supplier->company = ! empty($data['company']) ? trim($data['company']) : null;
        if (Schema::hasColumn('suppliers', 'reference') && array_key_exists('reference', $data)) {
            $supplier->reference = trim((string) ($data['reference'] ?? '')) !== '' ? trim((string) $data['reference']) : null;
        }
        $supplier->email = $email === '' ? null : $email;

        DB::transaction(function () use ($supplier, $oldName, $name) {
            $supplier->save();

            if ($oldName !== $name && Schema::hasTable(self::HISTORY_TABLE)) {
                DB::table(self::HISTORY_TABLE)->where('forwarder_id', $supplier->id)->update(['forwarder_name' => $name]);
            }

            // Quotes and requests keep a copy of the forwarder's name: rename it there too.
            if ($supplier->type === self::FORWARDER_TYPE && $oldName !== $name) {
                $requestIds = ContainerQuoteRequest::where('forwarder_id', $supplier->id)->pluck('id')->all();
                ContainerQuoteRequest::where('forwarder_id', $supplier->id)->update(['forwarder_name' => $name]);
                ContainerQuoteReceived::where(function ($q) use ($requestIds, $oldName) {
                    $q->where('forwarder', $oldName);
                    if ($requestIds) {
                        $q->orWhereIn('request_id', $requestIds);
                    }
                })->update(['forwarder' => $name]);
                if (\Illuminate\Support\Facades\Schema::hasColumn('container_quotations', 'forwarder')) {
                    ContainerQuotation::where('forwarder', $oldName)->update(['forwarder' => $name]);
                }
            }
        });

        return response()->json($this->forwarderPayload((string) $supplier->type));
    }

    // ── Forwarder history (issues logged per forwarder: commitment / performance) ──

    private const HISTORY_TABLE = 'container_forwarder_history';

    private const DEFAULT_ISSUE_TYPES = [
        'Late reply', 'Quote changed after submitting', 'Shipment delay', 'Wrong charges / extra charges',
        'Documentation issue', 'Did not honour quote', 'Poor communication', 'Other',
    ];

    /** @return array{0: int|null, 1: string} forwarder id (when it is on the Suppliers list) and its name */
    private function resolveHistoryForwarder(?int $id, string $name): array
    {
        $sup = null;
        if ($id) {
            $sup = Supplier::whereNull('deleted_at')->find($id);
        }
        if (! $sup && trim($name) !== '') {
            $sup = Supplier::whereNull('deleted_at')->where('type', self::FORWARDER_TYPE)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->first();
        }

        return [$sup ? (int) $sup->id : null, $sup ? (string) $sup->name : trim($name)];
    }

    private function historyQuery(?int $id, string $name)
    {
        $q = DB::table(self::HISTORY_TABLE);
        $lname = mb_strtolower(trim($name));
        if ($id) {
            return $q->where(function ($w) use ($id, $lname) {
                $w->where('forwarder_id', $id)
                    ->orWhere(fn ($x) => $x->whereNull('forwarder_id')->whereRaw('LOWER(forwarder_name) = ?', [$lname]));
            });
        }

        return $q->whereRaw('LOWER(forwarder_name) = ?', [$lname]);
    }

    /** Issue counts for the History column: by forwarder id and by (lower-case) name. @return array{byId: array, byName: array} */
    public function historyCounts(): array
    {
        $out = ['byId' => (object) [], 'byName' => (object) []];
        if (! Schema::hasTable(self::HISTORY_TABLE)) {
            return $out;
        }
        $byId = [];
        $byName = [];
        foreach (DB::table(self::HISTORY_TABLE)->select('forwarder_id', 'forwarder_name')->get() as $r) {
            if ($r->forwarder_id) {
                $byId[(string) $r->forwarder_id] = ($byId[(string) $r->forwarder_id] ?? 0) + 1;
            }
            $k = mb_strtolower(trim((string) $r->forwarder_name));
            $byName[$k] = ($byName[$k] ?? 0) + 1;
        }

        return ['byId' => (object) $byId, 'byName' => (object) $byName];
    }

    /** @return array<int, string> issue types already used, most used first, then the suggested ones */
    private function issueTypes(): array
    {
        $used = [];
        if (Schema::hasTable(self::HISTORY_TABLE)) {
            $used = DB::table(self::HISTORY_TABLE)->select('issue_type', DB::raw('COUNT(*) as c'))
                ->groupBy('issue_type')->orderByDesc('c')->pluck('issue_type')->all();
        }
        $seen = array_map('mb_strtolower', $used);
        foreach (self::DEFAULT_ISSUE_TYPES as $t) {
            if (! in_array(mb_strtolower($t), $seen, true)) {
                $used[] = $t;
            }
        }

        return array_values($used);
    }

    private function historyPayload(?int $id, string $name): array
    {
        [$fid, $fname] = $this->resolveHistoryForwarder($id, $name);
        $entries = [];
        if (Schema::hasTable(self::HISTORY_TABLE)) {
            $entries = $this->historyQuery($fid, $fname)->orderByDesc('id')->get()->map(fn ($r) => [
                'id' => (int) $r->id,
                'issue_type' => $r->issue_type,
                'container_number' => $r->container_number,
                'note' => $r->note,
                'created_by' => $r->created_by,
                'created_at' => $r->created_at ? \Illuminate\Support\Carbon::parse($r->created_at)->format('d M Y, H:i') : null,
            ])->all();
        }

        return [
            'success' => true,
            'forwarder_id' => $fid,
            'forwarder' => $fname,
            'entries' => $entries,
            'types' => $this->issueTypes(),
            'counts' => $this->historyCounts(),
        ];
    }

    public function history(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate(['forwarder_id' => 'nullable|integer', 'name' => 'nullable|string|max:255']);
        if (empty($data['forwarder_id']) && trim((string) ($data['name'] ?? '')) === '') {
            return response()->json(['success' => false, 'message' => 'Forwarder not found.'], 404);
        }

        return response()->json($this->historyPayload(
            ! empty($data['forwarder_id']) ? (int) $data['forwarder_id'] : null,
            (string) ($data['name'] ?? '')
        ));
    }

    private function historyMissing(): ?JsonResponse
    {
        if (Schema::hasTable(self::HISTORY_TABLE)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Forwarder history is not set up on the server yet — run: php artisan migrate',
        ], 500);
    }

    public function saveHistory(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }
        if ($missing = $this->historyMissing()) {
            return $missing;
        }

        $data = $request->validate([
            'forwarder_id' => 'nullable|integer',
            'name' => 'nullable|string|max:255',
            'container_number' => 'nullable|string|max:255',
            'issue_type' => 'required|string|max:100',
            'note' => 'nullable|string|max:5000',
        ]);

        [$fid, $fname] = $this->resolveHistoryForwarder(
            ! empty($data['forwarder_id']) ? (int) $data['forwarder_id'] : null,
            (string) ($data['name'] ?? '')
        );
        if ($fname === '') {
            return response()->json(['success' => false, 'message' => 'Forwarder not found.'], 404);
        }

        // Reuse the spelling of an existing type that only differs in letter case.
        $type = trim($data['issue_type']);
        foreach ($this->issueTypes() as $t) {
            if (mb_strtolower($t) === mb_strtolower($type)) {
                $type = $t;
                break;
            }
        }

        DB::table(self::HISTORY_TABLE)->insert([
            'forwarder_id' => $fid,
            'forwarder_name' => $fname,
            'container_number' => trim((string) ($data['container_number'] ?? '')) ?: null,
            'issue_type' => $type,
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
            'created_by' => trim((string) (Auth::user()->name ?? '')) ?: 'System',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json($this->historyPayload($fid, $fname));
    }

    public function deleteHistory(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }
        if ($missing = $this->historyMissing()) {
            return $missing;
        }

        $data = $request->validate(['id' => 'required|integer']);
        $row = DB::table(self::HISTORY_TABLE)->where('id', (int) $data['id'])->first();
        if (! $row) {
            return response()->json(['success' => false, 'message' => 'Entry not found.'], 404);
        }
        DB::table(self::HISTORY_TABLE)->where('id', (int) $data['id'])->delete();

        return response()->json($this->historyPayload($row->forwarder_id ? (int) $row->forwarder_id : null, (string) $row->forwarder_name));
    }

    /** Save which forwarders are selected (used by the Send button). */
    public function saveSelection(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate([
            'ids' => 'nullable|array|max:500',
            'ids.*' => 'integer',
        ]);

        $this->storeSelectedIds($data['ids'] ?? []);

        return response()->json(['success' => true, 'selected' => $this->selectedIds(), 'selected_list' => $this->selectedList()]);
    }

    /** Selected forwarders (resolved), for the Send modal. */
    public function selectedForwarders(): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        return response()->json(['success' => true, 'selected_list' => $this->selectedList()]);
    }
    public function getText(): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        return response()->json(['success' => true] + $this->defaultMailText() + [
            'placeholders' => self::PLACEHOLDERS,
        ]);
    }

    // ── Draft emails (several saved subject + message pairs; the ticked one is used for sending) ──

    /** @return array<string, mixed> */
    private function draftsPayload(): array
    {
        $activeId = $this->activeDraftId();
        $default = $this->defaultMailText();
        $list = [[
            'id' => 0,
            'name' => 'Default',
            'subject' => $default['subject'],
            'body' => $default['body'],
            'active' => $activeId === 0,
            'builtin' => true,
        ]];
        if (Schema::hasTable('container_quote_drafts')) {
            foreach (DB::table('container_quote_drafts')->orderBy('id')->get() as $d) {
                $list[] = [
                    'id' => (int) $d->id,
                    'name' => $d->subject,
                    'subject' => $d->subject,
                    'body' => $d->body,
                    'active' => $activeId === (int) $d->id,
                    'builtin' => false,
                ];
            }
        }

        return ['success' => true, 'drafts' => $list, 'placeholders' => self::PLACEHOLDERS];
    }

    public function drafts(): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        return response()->json($this->draftsPayload());
    }

    private function draftsMissing(): ?JsonResponse
    {
        if (Schema::hasTable('container_quote_drafts')) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Draft emails are not set up on the server yet — run: php artisan migrate',
        ], 500);
    }

    /** "+" — add a draft, or edit an existing one when an id is sent. */
    public function saveDraft(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }
        if ($missing = $this->draftsMissing()) {
            return $missing;
        }

        $data = $request->validate([
            'id' => 'nullable|integer',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:10000',
        ]);


        if (! empty($data['id'])) {
            $found = DB::table('container_quote_drafts')->where('id', (int) $data['id'])->exists();
            if (! $found) {
                return response()->json(['success' => false, 'message' => 'Draft not found.'], 404);
            }
            DB::table('container_quote_drafts')->where('id', (int) $data['id'])->update([
                'subject' => trim($data['subject']),
                'body' => $data['body'],
                'updated_at' => now(),
            ]);
        } else {
            DB::table('container_quote_drafts')->insert([
                'subject' => trim($data['subject']),
                'body' => $data['body'],
                'created_by' => trim((string) (Auth::user()->name ?? '')) ?: 'System',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return response()->json($this->draftsPayload());
    }

    public function deleteDraft(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }
        if ($missing = $this->draftsMissing()) {
            return $missing;
        }

        $data = $request->validate(['id' => 'required|integer|min:1']);
        DB::table('container_quote_drafts')->where('id', (int) $data['id'])->delete();

        return response()->json($this->draftsPayload());
    }

    /** Tick a draft: it is the one used for the emails sent from now on (0 = the default text). */
    public function selectDraft(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate(['id' => 'required|integer|min:0']);
        $id = (int) $data['id'];
        if ($id > 0) {
            if ($missing = $this->draftsMissing()) {
                return $missing;
            }
            if (! DB::table('container_quote_drafts')->where('id', $id)->exists()) {
                return response()->json(['success' => false, 'message' => 'Draft not found.'], 404);
            }
        }

        DB::table('container_quote_settings')->updateOrInsert(
            ['key' => 'active_draft_id'],
            ['value' => (string) $id, 'updated_at' => now(), 'created_at' => now()]
        );

        return response()->json($this->draftsPayload());
    }

    /** Id of the draft used for sending; 0 = the default text (also when the chosen draft was deleted). */
    private function activeDraftId(): int
    {
        $id = (int) DB::table('container_quote_settings')->where('key', 'active_draft_id')->value('value');
        if ($id > 0 && Schema::hasTable('container_quote_drafts')
            && DB::table('container_quote_drafts')->where('id', $id)->exists()) {
            return $id;
        }

        return 0;
    }

    public function saveText(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        if ($request->boolean('reset')) {
            DB::table('container_quote_settings')->whereIn('key', ['mail_subject', 'mail_body'])->delete();

            return response()->json(['success' => true] + $this->defaultMailText());
        }

        $data = $request->validate([
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:10000',
        ]);

        foreach (['mail_subject' => $data['subject'], 'mail_body' => $data['body']] as $key => $value) {
            DB::table('container_quote_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return response()->json(['success' => true] + $this->defaultMailText());
    }

    /**
     * Data for the combined "QR Form" preview: the container's Q details plus
     * every request sent for it and the quotes that came back.
     */
    public function formData(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $container = trim((string) $request->query('container', ''));

        return response()->json([
            'success' => true,
            'container_number' => $container,
            'details' => $this->containerDetails($container),
            'requests' => $this->requestRows($container, true),
            'manual_quotes' => app(ContainerQuotationController::class)->manualQuoteRows($container),
            'history' => $this->historyCounts(),
        ]);
    }

    /**
     * Preview of the email each selected forwarder will receive (before pressing Send).
     * Uses the saved email text + the container's Q details.
     */
    public function preview(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate([
            'container' => 'required|string|max:255',
            'forwarder_id' => 'nullable|integer',
            'sender' => 'nullable|string|max:40',
        ]);

        $container = trim($data['container']);
        $fwd = ! empty($data['forwarder_id']) ? Supplier::whereNull('deleted_at')->find($data['forwarder_id']) : null;
        if (! empty($data['forwarder_id']) && ! $fwd) {
            return response()->json(['success' => false, 'message' => 'Forwarder not found.'], 404);
        }
        // No forwarder chosen yet: show the draft with a generic name.
        $fwdName = $fwd ? $fwd->name : '[Forwarder name]';

        $emails = $fwd ? $this->extractEmails((string) $fwd->email) : [];
        $existing = ContainerQuoteRequest::where('container_number', $container)
            ->where('forwarder_email', $emails[0] ?? '')->first();
        // A personal link is only created on Send; show the existing one if this forwarder already has it.
        $url = $existing
            ? route('container.quote.form', $existing->token)
            : str_replace('PERSONALLINKPERSONALLINK', '[personal-link-created-on-send]', route('container.quote.form', 'PERSONALLINKPERSONALLINK'));

        $mail = $this->renderMail($fwdName, $container, $this->containerDetails($container), $this->mailText(), $url);
        $from = $this->resolveSender($data['sender'] ?? null);

        return response()->json([
            'success' => true,
            'from' => $from['name'].' <'.$from['email'].'>',
            'sender_key' => $from['key'],
            'to' => $emails ? implode(', ', $emails) : '',
            'forwarder' => $fwdName,
            'subject' => $mail['subject'],
            'html' => $mail['html'].'<br><br><small>Attached: quotation form (PDF) with the container details filled in.</small>',
            'attachment' => 'Quotation-Form-'.(preg_replace('/[^A-Za-z0-9_-]+/', '-', $container) ?: 'container').'.pdf',
            'has_details' => (bool) ContainerQuotation::where('container_number', $container)->exists(),
        ]);
    }

    /**
     * "Show draft" in the QR Form: the email as it would go to ONE existing request (forwarder), as plain
     * text the user can edit for this email only.
     */
    public function requestDraft(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate([
            'container' => 'required|string|max:255',
            'request_id' => 'required|integer',
            'sender' => 'nullable|string|max:40',
            'draft_id' => 'nullable|integer|min:0',
            'allow_resubmission' => 'nullable|boolean',
        ]);

        $container = trim($data['container']);
        $req = ContainerQuoteRequest::where('container_number', $container)->where('id', (int) $data['request_id'])->first();
        if (! $req) {
            return response()->json(['success' => false, 'message' => 'Request not found.'], 404);
        }

        $emails = $this->requestEmails($req);
        // A draft picked in the Show draft popup (0 = Default); otherwise the one ticked in the Draft emails list.
        $draftId = isset($data['draft_id']) ? (int) $data['draft_id'] : $this->activeDraftId();
        if ($draftId > 0 && ! (Schema::hasTable('container_quote_drafts') && DB::table('container_quote_drafts')->where('id', $draftId)->exists())) {
            return response()->json(['success' => false, 'message' => 'Draft not found.'], 404);
        }
        $text = $this->mailText($draftId);
        $url = route('container.quote.form', $req->token);
        $d = $this->containerDetails($container);
        $map = $this->placeholderMap($req->forwarder_name, $container, $d, $url);
        $from = $this->resolveSender($data['sender'] ?? null);

        // A forwarder who has already filled in a quote gets that quote shown instead of a form link
        // (so there is no way to submit a new one), and no blank form PDF.
        $quote = ContainerQuoteReceived::where('request_id', $req->id)->first();
        $hasQuote = $quote && $quote->total !== null;
        // "Allow resubmission" is off unless 5Core switched it on for this request. It also works for an approved
        // quote: the revised quote is stored separately and the approved one is never changed.
        // When the popup switches draft it passes the current state of its "Allow resubmission" switch.
        $wantsResubmit = array_key_exists('allow_resubmission', $data) && $data['allow_resubmission'] !== null
            ? (bool) $data['allow_resubmission'] : (bool) $req->allow_resubmission;
        $allowed = $hasQuote && $wantsResubmit;
        $resubmitText = $this->resubmitText($url);
        if ($hasQuote) {
            $rawBody = $this->replaceLinkParagraph($text['body'], '{QUOTE_BLOCK}');
            $body = $this->fillText($rawBody, $map, (string) $req->forwarder_name);
            $block = $this->quoteBlock($quote);
            $body = str_contains($body, '{QUOTE_BLOCK}')
                ? str_replace('{QUOTE_BLOCK}', $block, $body)
                : rtrim($body)."\n\n".$block;
            if ($allowed) {
                $body = rtrim($body)."\n\n".$resubmitText;
            }
        } else {
            $body = $this->draftBody($this->fillText($text['body'], $map, (string) $req->forwarder_name), $url, (string) $req->forwarder_name, $container);
        }

        return response()->json([
            'success' => true,
            'request_id' => (int) $req->id,
            'forwarder' => $req->forwarder_name,
            'to' => implode(', ', $emails),
            'from' => $from['name'].' <'.$from['email'].'>',
            'subject' => $this->fillText($text['subject'], $map, (string) $req->forwarder_name),
            'body' => $body,
            'draft_id' => $draftId,
            'has_quote' => (bool) $hasQuote,
            'allow_resubmission' => (bool) $allowed,
            'resubmit_text' => $resubmitText,
            'has_details' => $d['has_details'],
        ]);
    }

    /** The paragraph added to the email when resubmission is switched on (the toggle in the draft adds / removes it). */
    private function resubmitText(string $url): string
    {
        return "If you would like to revise your quotation, please submit the revised quote using this secure form:\n".$url;
    }

    /**
     * Send ONLY the chosen request(s) their (possibly edited) email. Nothing is saved as a template.
     */
    public function sendDraft(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate([
            'container_number' => 'required|string|max:255',
            'sender' => 'nullable|string|max:40',
            'mails' => 'required|array|min:1|max:50',
            'mails.*.request_id' => 'required|integer',
            'mails.*.subject' => 'required|string|max:255',
            'mails.*.body' => 'required|string|max:20000',
            'mails.*.allow_resubmission' => 'nullable|boolean',
        ]);

        if (collect($data['mails'])->contains(fn ($m) => ! empty($m['allow_resubmission']))
            && ! (Schema::hasColumn('container_quote_requests', 'allow_resubmission') && Schema::hasTable('container_quote_resubmissions'))) {
            return response()->json([
                'success' => false,
                'message' => 'Resubmission is not set up on the server yet — run: php artisan migrate',
            ], 500);
        }

        $container = trim($data['container_number']);
        if (! in_array($container, app(ContainerQuotationController::class)->readyToShipContainers(), true)) {
            return response()->json(['success' => false, 'message' => 'Unknown container.'], 422);
        }
        if (! ContainerQuotation::where('container_number', $container)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Please fill in the Q details for this container before sending.',
            ], 422);
        }

        $sender = $this->resolveSender($data['sender'] ?? null);
        if (str_starts_with($sender['mailer'], 'quotes') && trim((string) config('mail.mailers.'.$sender['mailer'].'.password')) === '') {
            return response()->json([
                'success' => false,
                'message' => 'The '.$sender['email'].' mailbox is not connected yet: its mail password is missing in .env.',
            ], 422);
        }

        $details = $this->containerDetails($container);
        $user = trim((string) (Auth::user()->name ?? '')) ?: 'System';
        $results = [];

        foreach ($data['mails'] as $m) {
            $req = ContainerQuoteRequest::where('container_number', $container)->where('id', (int) $m['request_id'])->first();
            if (! $req) {
                $results[] = ['forwarder' => '#'.$m['request_id'], 'email' => '', 'ok' => false, 'message' => 'Request not found.'];
                continue;
            }
            $url = route('container.quote.form', $req->token);
            $body = (string) $m['body'];
            // The text is exactly what the user edited; nothing is added or forced back in.
            $quote = ContainerQuoteReceived::where('request_id', $req->id)->whereNotNull('total')->first();
            $answered = (bool) $quote;
            // Resubmission only applies to a forwarder who already quoted (approved or not).
            $allowResubmit = $answered && ! empty($m['allow_resubmission']);
            $emails = $this->requestEmails($req);
            if (! $emails) {
                $results[] = [
                    'forwarder' => $req->forwarder_name,
                    'email' => '',
                    'ok' => false,
                    'message' => 'No email address saved for this forwarder.',
                ];
                continue;
            }

            try {
                $this->sendOne($sender, $emails, $req->forwarder_name, $container, $details, [], $url, [
                    'subject' => trim((string) $m['subject']),
                    'body' => $body,
                    // already quoted: no blank form PDF (it carries the link to submit a new quote),
                    // unless 5Core allowed resubmission
                    'no_pdf' => $answered && ! $allowResubmit,
                ]);
                $update = ['sent_at' => now(), 'sent_by' => $user, 'last_error' => null];
                if ($answered && Schema::hasColumn('container_quote_requests', 'allow_resubmission')) {
                    // The toggle in the draft is the state: on = the link accepts one revised quote, off = it stays locked.
                    $update['allow_resubmission'] = $allowResubmit;
                    if ($allowResubmit && ! $req->allow_resubmission) {
                        $update['resubmission_allowed_by'] = $user;
                        $update['resubmission_allowed_at'] = now();
                    }
                }
                $req->update($update);
                $results[] = ['forwarder' => $req->forwarder_name, 'email' => implode(', ', $emails), 'ok' => true];
            } catch (\Throwable $e) {
                Log::warning('Quote request mail failed: '.$e->getMessage());
                $req->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
                $results[] = [
                    'forwarder' => $req->forwarder_name,
                    'email' => implode(', ', $emails),
                    'ok' => false,
                    'message' => 'Could not send: '.mb_substr($e->getMessage(), 0, 200),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'results' => $results,
            'requests' => $this->requestRows($container, true),
        ]);
    }

    /**
     * Fill the {placeholders}; also the typed variants people use in drafts, such as
     * [Forwarder's Name], [Forwarder Name] or [Forwarder], which become the forwarder's name.
     *
     * @param  array<string, string>  $map
     */
    private function fillText(string $text, array $map, string $toName): string
    {
        $text = strtr($text, $map);
        $name = trim($toName) === '' ? '-' : trim($toName);

        return (string) preg_replace('/[\[\{]\s*forwarder(?:[\x{2019}\'`]?s)?(?:\s+name)?\s*[\]\}]/iu', addcslashes($name, '\\$'), $text);
    }

    /** Replace the paragraph(s) holding the {link} placeholder with $replacement (first one) and drop the others. */
    private function replaceLinkParagraph(string $body, string $replacement): string
    {
        $parts = preg_split('/(\R[ \t]*\R)/', $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$body];
        $out = [];
        $placed = false;
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                $out[] = $part; // the blank-line separator
                continue;
            }
            if (str_contains($part, '{link}')) {
                if (! $placed) {
                    $out[] = $replacement;
                    $placed = true;
                } else {
                    array_pop($out); // drop the separator that belonged to the removed paragraph
                }
                continue;
            }
            $out[] = $part;
        }

        return implode('', $out);
    }

    /** The quote the forwarder already filled in, as plain text for the email. */
    private function quoteBlock(ContainerQuoteReceived $q): string
    {
        $usd = fn ($v) => $v === null || $v === '' ? '-' : '$'.number_format((float) $v, 2);
        $lines = [
            'Your quotation as received:',
            'Shipping line: '.(trim((string) $q->shipping_line) !== '' ? $q->shipping_line : '-'),
            'Landing sea port: '.(trim((string) ($q->landing_sea_port ?? '')) !== '' ? $q->landing_sea_port : '-'),
            'Est. date of sailing: '.($q->est_dt_sail ? date('d M Y', strtotime((string) $q->est_dt_sail)) : '-'),
            'Pickup charges: '.$usd($q->pickup_charges),
            'Document charges: '.$usd($q->document_charges),
            'Freight: '.$usd($q->freight),
            'Total: '.$usd($q->total),
        ];

        return implode("\n", $lines);
    }

    /** The draft as shown / edited: makes sure it has the forwarder's personal link and names the attached PDF. */
    private function draftBody(string $body, string $url, string $forwarder, string $container): string
    {
        if (! str_contains($body, $url)) {
            $body = rtrim($body)."\n\nPlease fill in your quote using this secure form:\n".$url;
        }
        $file = 'Quotation-Form-'.(preg_replace('/[^A-Za-z0-9_-]+/', '-', $container) ?: 'container').'.pdf';

        return rtrim($body)."\n\nAttached: ".$file.' — the quotation form (PDF) with the container details filled in for '.$forwarder.'.';
    }

    /** Where a request's email goes: the forwarder's current saved address(es), else the one the request was created with. @return array<int, string> */
    private function requestEmails(ContainerQuoteRequest $req): array
    {
        if ($req->forwarder_id) {
            $sup = Supplier::whereNull('deleted_at')->find($req->forwarder_id);
            if ($sup && ($e = $this->extractEmails((string) $sup->email))) {
                return $e;
            }
        }

        return $this->extractEmails((string) $req->forwarder_email);
    }

    /** @return array<string, string> */
    private function placeholderMap(string $toName, string $container, array $d, string $url): array
    {
        $vals = [
            'forwarder' => $toName,
            'container' => $container,
            'container_size' => $d['container_size'],
            'pickup_address' => $d['pickup_address'],
            'loading_port' => $d['loading_port'],
            'via_port' => $d['via_port'],
            'discharge_port' => $d['discharge_port'],
            'gross_weight' => $d['gross_weight'],
            'link' => $url,
        ];
        $map = [];
        foreach ($vals as $k => $v) {
            $map['{'.$k.'}'] = trim((string) $v) === '' ? '-' : trim((string) $v);
        }

        return $map;
    }

    public function send(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate([
            'container_number' => 'required|string|max:255',
            'forwarder_ids' => 'required|array|min:1|max:50',
            'forwarder_ids.*' => 'integer',
            'sender' => 'nullable|string|max:40',
        ]);

        $container = trim($data['container_number']);
        if (! in_array($container, app(ContainerQuotationController::class)->readyToShipContainers(), true)) {
            return response()->json(['success' => false, 'message' => 'Unknown container.'], 422);
        }

        $quotation = ContainerQuotation::where('container_number', $container)->first();
        if (! $quotation) {
            return response()->json([
                'success' => false,
                'message' => 'Please fill in the Q details for this container before sending.',
            ], 422);
        }

        $sender = $this->resolveSender($data['sender'] ?? null);
        $mailer = $sender['mailer'];
        if (str_starts_with($mailer, 'quotes') && trim((string) config('mail.mailers.'.$mailer.'.password')) === '') {
            return response()->json([
                'success' => false,
                'message' => 'The '.$sender['email'].' mailbox is not connected yet: its mail password is missing in .env.',
            ], 422);
        }

        $text = $this->mailText();
        $details = $this->containerDetails($container);
        $user = trim((string) (Auth::user()->name ?? '')) ?: 'System';
        $results = [];

        foreach (Supplier::whereNull('deleted_at')->whereIn('id', $data['forwarder_ids'])->orderBy('name')->get() as $fwd) {
            $emails = $this->extractEmails((string) $fwd->email);
            if (! $emails) {
                $results[] = [
                    'forwarder' => $fwd->name,
                    'email' => '',
                    'ok' => false,
                    'message' => 'No email address saved for this forwarder — add it on the Suppliers page.',
                ];
                continue;
            }

            $req = ContainerQuoteRequest::firstOrNew([
                'container_number' => $container,
                'forwarder_email' => $emails[0],
            ]);
            if (! $req->exists) {
                $req->token = Str::random(48);
            }
            $req->forwarder_id = $fwd->id;
            $req->forwarder_name = $fwd->name;
            $req->save();

            $url = route('container.quote.form', $req->token);

            try {
                $this->sendOne($sender, $emails, $fwd->name, $container, $details, $text, $url);
                $req->update(['sent_at' => now(), 'sent_by' => $user, 'last_error' => null]);
                $results[] = ['forwarder' => $fwd->name, 'email' => implode(', ', $emails), 'ok' => true];
            } catch (\Throwable $e) {
                Log::warning('Quote request mail failed: '.$e->getMessage());
                $req->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
                $results[] = [
                    'forwarder' => $fwd->name,
                    'email' => implode(', ', $emails),
                    'ok' => false,
                    'message' => 'Could not send: '.mb_substr($e->getMessage(), 0, 200),
                ];
            }
        }
        return response()->json([
            'success' => true,
            'results' => $results,
            'requests' => $this->requestRows($container, true),
        ]);
    }

    // ── Public (forwarder, no login) ──────────────────────────────────────

    public function publicForm(string $token)
    {
        $req = ContainerQuoteRequest::where('token', $token)->first();
        if (! $req) {
            abort(404);
        }

        $open = in_array($req->container_number, app(ContainerQuotationController::class)->readyToShipContainers(), true);
        $existing = ContainerQuoteReceived::where('request_id', $req->id)->first();
        $answered = $existing && $existing->total !== null;
        // Once a quote is in, the form stays closed unless 5Core switched "Allow resubmission" on for this request.
        $canResubmit = $answered && (bool) $req->allow_resubmission;
        $revisions = Schema::hasTable('container_quote_resubmissions')
            ? ContainerQuoteResubmission::where('request_id', $req->id)->orderBy('revision_no')->get()
            : collect();
        // A revised quote starts from the latest figures the forwarder gave.
        $latest = $revisions->last() ?: $existing;

        return view('purchase-master.container_quotations.public-form', [
            'req' => $req,
            'details' => $this->containerDetails($req->container_number),
            'existing' => $existing,
            'answered' => (bool) $answered,
            'canResubmit' => $canResubmit,
            'revisions' => $revisions,
            'latest' => $latest,
            'open' => $open,
            'saved' => session('quote_saved', false),
        ]);
    }

    public function publicSubmit(Request $request, string $token)
    {
        $req = ContainerQuoteRequest::where('token', $token)->first();
        if (! $req) {
            abort(404);
        }
        if (! in_array($req->container_number, app(ContainerQuotationController::class)->readyToShipContainers(), true)) {
            abort(410, 'This quotation request is closed.');
        }

        $current = ContainerQuoteReceived::where('request_id', $req->id)->first();
        // A quote is already in: a new one is only accepted when 5Core allowed resubmission for this request.
        $answered = $current && $current->total !== null;
        if ($answered && ! $req->allow_resubmission) {
            return back()->withErrors(['quote' => ! empty($current->approved_at)
                ? 'This quotation has been approved and is now locked — it can no longer be changed.'
                : 'Your quotation has already been received. To revise it, please ask 5Core to enable resubmission.']);
        }

        $data = $request->validate([
            'shipping_line' => 'required|string|max:255',
            'landing_sea_port' => 'required|string|max:255',
            'est_dt_sail' => 'required|date',
            'pickup_charges' => 'required|numeric|min:0|max:99999999',
            'document_charges' => 'nullable|numeric|min:0|max:99999999',
            'freight' => 'required|numeric|min:0|max:99999999',
            'total' => 'required|numeric|min:0|max:99999999',
        ]);

        $pickup = (float) $data['pickup_charges'];
        $document = isset($data['document_charges']) && $data['document_charges'] !== '' ? (float) $data['document_charges'] : null;
        $freight = (float) $data['freight'];
        $total = round((float) $data['total'], 2);
        if ($total < round($pickup + (float) $document + $freight, 2)) {
            return back()->withInput()->withErrors([
                'total' => 'Total must include all charges (at least Pickup + Document Charges + Freight).',
            ]);
        }
        $line = trim((string) $data['shipping_line']);
        $port = trim((string) $data['landing_sea_port']);
        $sail = trim((string) $data['est_dt_sail']);

        $values = [
            'forwarder' => $req->forwarder_name,
            'shipping_line' => $line === '' ? null : $line,
            'est_dt_sail' => $sail === '' ? null : date('Y-m-d', strtotime($sail)),
            'pickup_charges' => $pickup,
            'document_charges' => $document,
            'freight' => $freight,
            'total' => $total,
            'source' => 'forwarder',
            'updated_by' => $req->forwarder_name.' (forwarder)',
        ];
        if (Schema::hasColumn('container_quote_received', 'landing_sea_port')) {
            $values['landing_sea_port'] = $port === '' ? null : $port;
        }

        DB::transaction(function () use ($req, $values, $answered, $current) {
            $row = ContainerQuoteReceived::where('request_id', $req->id)->first();
            if ($answered && $current) {
                // Resubmission: keep the original quote as it is and store the revised one as its own record,
                // with a snapshot of the quote it replaces, so both can be compared.
                $latest = ContainerQuoteResubmission::where('request_id', $req->id)->orderByDesc('revision_no')->first();
                $prev = $latest ?: $current;
                $fields = ['shipping_line', 'landing_sea_port', 'est_dt_sail', 'pickup_charges', 'document_charges', 'freight', 'total'];
                $snapshot = ['source' => $latest ? 'revision '.$latest->revision_no : 'original'];
                foreach ($fields as $f) {
                    $snapshot[$f] = $prev->{$f};
                }
                ContainerQuoteResubmission::create([
                    'request_id' => $req->id,
                    'container_number' => $req->container_number,
                    'revision_no' => $latest ? ((int) $latest->revision_no + 1) : 1,
                    'forwarder' => $req->forwarder_name,
                    'shipping_line' => $values['shipping_line'],
                    'landing_sea_port' => $values['landing_sea_port'] ?? null,
                    'est_dt_sail' => $values['est_dt_sail'],
                    'pickup_charges' => $values['pickup_charges'],
                    'document_charges' => $values['document_charges'],
                    'freight' => $values['freight'],
                    'total' => $values['total'],
                    'previous_values' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                    'submitted_by' => $values['updated_by'],
                    'submitted_at' => now(),
                ]);
                // Red alert for 5Core, compared with the quote this revision replaces.
                $this->flagChanges($req, $prev, $values);
                // One revised quote per permission: the link locks again until it is allowed once more.
                $req->allow_resubmission = false;
                $req->save();
            } elseif ($row) {
                $this->flagChanges($req, $row, $values);
                $row->update($values);
            } else {
                ContainerQuoteReceived::create($values + [
                    'container_number' => $req->container_number,
                    'request_id' => $req->id,
                ]);
            }
            if (! $answered) {
                $req->update(['submitted_at' => now()]); // a resubmission keeps the original submission time
            }
        });

        return redirect()->route('container.quote.form', $token)->with('quote_saved', true);
    }

    /**
     * Acknowledge a forwarder's changed quote (clears the red triangle).
     */
    public function acknowledgeChange(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }

        $data = $request->validate(['request_id' => 'required|integer']);
        $req = ContainerQuoteRequest::find($data['request_id']);
        if (! $req) {
            return response()->json(['success' => false, 'message' => 'Request not found.'], 404);
        }

        $req->update([
            'quote_changed_at' => null,
            'quote_changes' => null,
            'change_ack_by' => trim((string) (Auth::user()->name ?? '')) ?: 'System',
            'change_ack_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'requests' => $this->requestRows($req->container_number, true),
        ]);
    }

    /**
     * When a forwarder re-submits a quote that differs from what was saved, record the
     * difference so 5Core sees a red alert. Unacknowledged changes accumulate: the
     * original "old" value is kept and the newest "new" value wins.
     */
    private function flagChanges(ContainerQuoteRequest $req, object $row, array $values): void
    {
        $labels = [
            'shipping_line' => 'Shipping Line',
            'landing_sea_port' => 'Landing Sea Port',
            'est_dt_sail' => 'Est Dt Sail',
            'pickup_charges' => 'Pickup Charges',
            'document_charges' => 'Document Charges',
            'freight' => 'Freight',
            'total' => 'Total',
        ];

        $pending = [];
        if ($req->quote_changed_at && $req->quote_changes) {
            $decoded = json_decode((string) $req->quote_changes, true);
            $pending = is_array($decoded) ? $decoded : [];
        }

        $changes = $pending;
        foreach ($labels as $field => $label) {
            $old = $row->{$field};
            $new = $values[$field] ?? null;
            $oldNorm = $this->normalizeValue($field, $old);
            $newNorm = $this->normalizeValue($field, $new);

            // A quote saved before the Landing Sea Port field existed is not a "change" once it is filled in.
            if ($field === 'landing_sea_port' && $oldNorm === null && ! array_key_exists($field, $pending)) {
                continue;
            }

            $original = array_key_exists($field, $pending) ? $pending[$field]['old'] : $oldNorm;
            if ($original === $newNorm) {
                unset($changes[$field]);
                continue;
            }
            if ($oldNorm !== $newNorm || isset($pending[$field])) {
                $changes[$field] = ['label' => $label, 'old' => $original, 'new' => $newNorm];
            }
        }

        if ($changes) {
            $req->quote_changes = json_encode($changes, JSON_UNESCAPED_UNICODE);
            $req->quote_changed_at = now();
        } else {
            $req->quote_changes = null;
            $req->quote_changed_at = null;
        }
        $req->save();
    }

    private function normalizeValue(string $field, $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (in_array($field, ['pickup_charges', 'document_charges', 'freight', 'total'], true)) {
            return number_format((float) $value, 2, '.', '');
        }
        if ($field === 'est_dt_sail') {
            return substr((string) $value, 0, 10);
        }

        return trim((string) $value);
    }
    // ── Helpers ───────────────────────────────────────────────────────────

    private function denyUnlessInternal(): ?JsonResponse
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'is5CoreMember') && $user->is5CoreMember()) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Only 5Core users can do this.',
        ], 403);
    }

    /** @return array<int, int> */
    private function selectedIds(): array
    {
        $raw = DB::table('container_quote_settings')->where('key', 'selected_forwarders')->value('value');
        $ids = json_decode((string) $raw, true);

        return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
    }

    private function storeSelectedIds(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        DB::table('container_quote_settings')->updateOrInsert(
            ['key' => 'selected_forwarders'],
            ['value' => json_encode($ids), 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function partyRows($query): array
    {
        $cols = ['id', 'name', 'company', 'email', 'type'];
        if (Schema::hasColumn('suppliers', 'reference')) {
            $cols[] = 'reference';
        }

        return $query->orderBy('name')->get($cols)->map(fn ($s) => [
            'id' => (int) $s->id,
            'name' => $s->name,
            'reference' => trim((string) ($s->reference ?? '')) !== '' ? $s->reference : null,
            'company' => $s->company,
            'email' => $s->email,
            'has_email' => count($this->extractEmails((string) $s->email)) > 0,
            'type' => $s->type,
        ])->all();
    }

    private function forwarderPayload(string $type): array
    {
        $type = in_array($type, self::TYPES, true) ? $type : self::FORWARDER_TYPE;

        return [
            'success' => true,
            'type' => $type,
            'types' => self::TYPES,
            'forwarders' => $this->partyRows(Supplier::whereNull('deleted_at')->where('type', $type)),
            'selected' => $this->selectedIds(),
            'selected_list' => $this->selectedList(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function selectedList(): array
    {
        $ids = $this->selectedIds();
        if (! $ids) {
            return [];
        }

        return $this->partyRows(Supplier::whereNull('deleted_at')->whereIn('id', $ids));
    }

    /** @return array<int, string> valid email addresses found in a free-text field */
    private function extractEmails(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[;,\s]+/', $raw) ?: [] as $part) {
            $part = strtolower(trim($part));
            if ($part !== '' && filter_var($part, FILTER_VALIDATE_EMAIL)) {
                $out[] = $part;
            }
        }

        return array_values(array_unique($out));
    }
    /** The text actually sent: the ticked draft, or the default text when none is ticked. @return array{subject: string, body: string} */
    private function mailText(?int $draftId = null): array
    {
        $id = $draftId ?? $this->activeDraftId();
        if ($id > 0) {
            $d = DB::table('container_quote_drafts')->where('id', $id)->first();
            if ($d) {
                return ['subject' => (string) $d->subject, 'body' => (string) $d->body];
            }
        }

        return $this->defaultMailText();
    }

    /** @return array{subject: string, body: string} */
    private function defaultMailText(): array
    {
        $rows = DB::table('container_quote_settings')
            ->whereIn('key', ['mail_subject', 'mail_body'])->pluck('value', 'key');

        return [
            'subject' => (string) ($rows['mail_subject'] ?? self::DEFAULT_SUBJECT),
            'body' => (string) ($rows['mail_body'] ?? self::DEFAULT_BODY),
        ];
    }

    /** Q details shown (read-only) on the combined form. Supplier is internal and not shared. */
    private function containerDetails(string $container): array
    {
        $q = ContainerQuotation::where('container_number', $container)->first();

        return [
            'container_number' => $container,
            'has_details' => (bool) $q,
            'container_size' => $q->container_size ?? null,
            'pickup_address' => $q->pickup_address ?? null,
            'loading_port' => $q->loading_port ?? null,
            'via_port' => $q->via_port ?? null,
            'discharge_port' => $q->discharge_port ?? null,
            'gross_weight' => $q->gross_weight ?? null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function requestRows(string $container, bool $withLinks): array
    {
        $quotes = ContainerQuoteReceived::where('container_number', $container)
            ->whereNotNull('request_id')->get()->keyBy('request_id');
        $revisions = Schema::hasTable('container_quote_resubmissions')
            ? ContainerQuoteResubmission::where('container_number', $container)->orderBy('revision_no')->get()->groupBy('request_id')
            : collect();

        return ContainerQuoteRequest::where('container_number', $container)
            ->orderBy('id')->get()->map(function ($r) use ($quotes, $withLinks, $revisions) {
                $q = $quotes->get($r->id);

                return [
                    'id' => $r->id,
                    'forwarder' => $r->forwarder_name,
                    'forwarder_id' => $r->forwarder_id ? (int) $r->forwarder_id : null,
                    'email' => $r->forwarder_email,
                    'sent_at' => $r->sent_at ? $r->sent_at->format('d M Y, H:i') : null,
                    'sent_by' => $r->sent_by,
                    'submitted_at' => $r->submitted_at ? $r->submitted_at->format('d M Y, H:i') : null,
                    'last_error' => $r->last_error,
                    'shipping_line' => $q && trim((string) $q->shipping_line) !== '' ? $q->shipping_line : null,
                    'landing_sea_port' => $q && trim((string) ($q->landing_sea_port ?? '')) !== '' ? $q->landing_sea_port : null,
                    'est_dt_sail' => $q && $q->est_dt_sail ? substr((string) $q->est_dt_sail, 0, 10) : null,
                    'pickup_charges' => $q && $q->pickup_charges !== null ? (float) $q->pickup_charges : null,
                    'document_charges' => $q && $q->document_charges !== null ? (float) $q->document_charges : null,
                    'freight' => $q && $q->freight !== null ? (float) $q->freight : null,
                    'total' => $q && $q->total !== null ? (float) $q->total : null,
                    'quote_id' => $q ? (int) $q->id : null,
                    'approved_by' => $q->approved_by ?? null,
                    'approval_reason' => ($q && trim((string) ($q->approval_reason ?? '')) !== '') ? $q->approval_reason : null,
                    'approved_at' => ($q && ! empty($q->approved_at))
                        ? \Illuminate\Support\Carbon::parse($q->approved_at)->setTimezone('America/Los_Angeles')->format('j M y, g:i A T')
                        : null,
                    'changed' => (bool) $r->quote_changed_at,
                    'changed_at' => $r->quote_changed_at ? $r->quote_changed_at->format('d M Y, H:i') : null,
                    'changes' => $r->quote_changed_at && $r->quote_changes
                        ? array_values((array) json_decode((string) $r->quote_changes, true)) : [],
                    'url' => $withLinks ? route('container.quote.form', $r->token) : null,
                    'allow_resubmission' => (bool) ($r->allow_resubmission ?? false),
                    'resubmissions' => ($revisions->get($r->id) ?? collect())->map(fn ($v) => [
                        'revision_no' => (int) $v->revision_no,
                        'submitted_at' => $v->submitted_at ? $v->submitted_at->format('d M Y, H:i') : null,
                        'shipping_line' => trim((string) $v->shipping_line) !== '' ? $v->shipping_line : null,
                        'landing_sea_port' => trim((string) $v->landing_sea_port) !== '' ? $v->landing_sea_port : null,
                        'est_dt_sail' => $v->est_dt_sail ? substr((string) $v->est_dt_sail, 0, 10) : null,
                        'pickup_charges' => $v->pickup_charges !== null ? (float) $v->pickup_charges : null,
                        'document_charges' => $v->document_charges !== null ? (float) $v->document_charges : null,
                        'freight' => $v->freight !== null ? (float) $v->freight : null,
                        'total' => $v->total !== null ? (float) $v->total : null,
                    ])->values()->all(),
                ];
            })->values()->all();
    }

    /**
     * Render the subject + HTML body exactly as it goes out (used by both send and preview).
     *
     * @return array{subject: string, html: string}
     */
    private function renderMail(string $toName, string $container, array $d, array $text, string $url): array
    {
        $vals = [
            'forwarder' => $toName,
            'container' => $container,
            'container_size' => $d['container_size'],
            'pickup_address' => $d['pickup_address'],
            'loading_port' => $d['loading_port'],
            'via_port' => $d['via_port'],
            'discharge_port' => $d['discharge_port'],
            'gross_weight' => $d['gross_weight'],
            'link' => $url,
        ];
        $map = [];
        foreach ($vals as $k => $v) {
            $map['{'.$k.'}'] = trim((string) $v) === '' ? '-' : trim((string) $v);
        }

        $subject = $this->fillText($text['subject'], $map, $toName);
        $rawBody = $text['body'];
        if (! str_contains($rawBody, '{link}')) {
            // A first request must carry the forwarder's personal form link, even if the draft has no {link}.
            $rawBody = rtrim($rawBody)."\n\nPlease fill in your quote using this secure form:\n{link}";
        }
        $body = $this->fillText($rawBody, $map, $toName);

        $html = nl2br(e($body));
        $html = str_replace(e($url), '<a href="'.e($url).'">'.e($url).'</a>', $html);

        return ['subject' => $subject, 'html' => $html];
    }

    /**
     * Mailboxes the Quotations Container page can send from.
     * sourcing1, every connected personal mailbox, and always purchase@5core.com.
     *
     * @return array<string, array{key: string, mailer: string, email: string, name: string, reply_to: string}>
     */
    public function senderOptions(): array
    {
        $has = fn (string $mailer): bool => $mailer !== '' && trim((string) config('mail.mailers.'.$mailer.'.password')) !== '';
        $out = [];

        $quotes = (string) config('mail.quote_mailer', 'quotes');
        $out['sourcing'] = [
            'key' => 'sourcing',
            'mailer' => $quotes,
            'email' => (string) config('mail.mailers.'.$quotes.'.username', self::SENDER_EMAIL),
            'name' => self::SENDER_NAME,
            'reply_to' => (string) config('mail.mailers.'.$quotes.'.username', self::SENDER_EMAIL),
        ];

        foreach ((array) config('mail.quote_senders', []) as $key => $def) {
            $mailer = (string) ($def['mailer'] ?? '');
            $email = (string) ($def['from_email'] ?? '');
            if ($email === '' || ! $has($mailer) || strcasecmp($email, self::PURCHASE_EMAIL) === 0) {
                continue;
            }
            $out[(string) $key] = [
                'key' => (string) $key,
                'mailer' => $mailer,
                'email' => $email,
                'name' => (string) ($def['from_name'] ?? self::SENDER_NAME),
                'reply_to' => $email,
            ];
        }

        $purchaseReady = $has('quotes_purchase');
        $out['purchase'] = [
            'key' => 'purchase',
            'mailer' => $purchaseReady ? 'quotes_purchase' : $quotes,
            'email' => self::PURCHASE_EMAIL,
            'name' => $this->purchaseSenderName(),
            'reply_to' => self::PURCHASE_EMAIL,
        ];

        return $out;
    }

    /** Dropdown default: purchase@5core.com when that user is logged in, otherwise their usual mailbox. */
    public function defaultSenderKey(): string
    {
        $userEmail = mb_strtolower(trim((string) (Auth::user()->email ?? '')));
        if ($userEmail === self::PURCHASE_EMAIL) {
            return 'purchase';
        }

        $current = mb_strtolower($this->sender()['email']);
        foreach ($this->senderOptions() as $opt) {
            if ($opt['key'] !== 'purchase' && mb_strtolower($opt['email']) === $current) {
                return $opt['key'];
            }
        }

        return 'sourcing';
    }

    /**
     * Mailbox chosen in the Send / Draft popup. Unknown keys fall back to the page default.
     *
     * @return array{key: string, mailer: string, email: string, name: string, reply_to: string}
     */
    private function resolveSender(?string $key): array
    {
        $options = $this->senderOptions();
        $key = trim((string) $key);
        if ($key !== '' && isset($options[$key])) {
            return $options[$key];
        }

        return $options[$this->defaultSenderKey()] ?? $options['sourcing'];
    }

    private function purchaseSenderName(): string
    {
        try {
            $name = \App\Models\User::query()->whereRaw('LOWER(email) = ?', [self::PURCHASE_EMAIL])->value('name');
        } catch (\Throwable $e) {
            $name = null;
        }

        return trim((string) $name) !== '' ? trim((string) $name) : self::PURCHASE_NAME;
    }

    /**
     * Mailbox the quote request goes out from: the logged-in user's own mailbox when one is
     * configured and connected (config mail.quote_senders, e.g. Candy), otherwise sourcing1@5core.com.
     *
     * @return array{mailer: string, email: string, name: string}
     */
    public function sender(): array
    {
        $default = [
            'mailer' => (string) config('mail.quote_mailer', 'quotes'),
            'email' => self::SENDER_EMAIL,
            'name' => self::SENDER_NAME,
        ];

        $user = Auth::user();
        if (! $user) {
            return $default;
        }

        $hay = mb_strtolower(trim((string) ($user->name ?? '')).' '.trim((string) ($user->email ?? '')));
        foreach ((array) config('mail.quote_senders', []) as $def) {
            foreach ((array) ($def['match'] ?? []) as $needle) {
                $needle = mb_strtolower(trim((string) $needle));
                if ($needle === '' || ! str_contains($hay, $needle)) {
                    continue;
                }
                $mailer = (string) ($def['mailer'] ?? '');
                // Only use the personal mailbox once its app password is in .env; otherwise fall back.
                if ($mailer !== '' && trim((string) config('mail.mailers.'.$mailer.'.password')) !== '') {
                    return [
                        'mailer' => $mailer,
                        'email' => (string) ($def['from_email'] ?? self::SENDER_EMAIL),
                        'name' => (string) ($def['from_name'] ?? self::SENDER_NAME),
                    ];
                }

                return $default;
            }
        }

        return $default;
    }

    private function sendOne(array $sender, array $toEmails, string $toName, string $container, array $d, array $text, string $url, ?array $custom = null): void
    {
        if ($custom !== null) {
            // One-off wording typed by the user for this single email (already filled in, not saved anywhere).
            $subject = $custom['subject'];
            $html = nl2br(e($custom['body']));
            $html = str_replace(e($url), '<a href="'.e($url).'">'.e($url).'</a>', $html);
        } else {
            ['subject' => $subject, 'html' => $html] = $this->renderMail($toName, $container, $d, $text, $url);
        }

        // The quotation form (container details filled in from our Quotations page) goes along as a PDF.
        $pdf = null;
        $skipPdf = $custom !== null && ! empty($custom['no_pdf']);
        $filename = 'Quotation-Form-'.(preg_replace('/[^A-Za-z0-9_-]+/', '-', $container) ?: 'container').'.pdf';
        try {
            if ($skipPdf) {
                throw new \RuntimeException('skip');
            }
            $logoPath = public_path('images/5core_logo_tight.png');
            $logo = is_file($logoPath) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath)) : '';
            $pdf = Pdf::loadView('purchase-master.container_quotations.form-pdf', [
                'container' => $container,
                'forwarder' => $toName,
                'd' => $d,
                'url' => $url,
                'logo' => $logo,
                'date' => now()->format('d M Y'),
                'fromEmail' => $sender['email'],
            ])->setPaper('a4')->output();
            if ($custom === null) {
                $html .= '<br><br><small>Attached: quotation form (PDF) with the container details filled in.</small>';
            }
        } catch (\Throwable $e) {
            if (! $skipPdf) {
                Log::warning('Quote form PDF could not be generated: '.$e->getMessage());
            }
            $pdf = null;
        }

        Mail::mailer($sender['mailer'])->html($html, function ($m) use ($sender, $toEmails, $toName, $subject, $pdf, $filename) {
            $m->from($sender['email'], $sender['name'])->subject($subject);
            if (! empty($sender['reply_to'])) {
                $m->replyTo($sender['reply_to'], $sender['name']);
            }
            if ($pdf !== null) {
                $m->attachData($pdf, $filename, ['mime' => 'application/pdf']);
            }
            foreach ($toEmails as $i => $addr) {
                $m->to($addr, $i === 0 ? $toName : null);
            }
        });
    }
}