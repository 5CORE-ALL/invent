<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierFormRequest;
use App\Support\SupplierFormApplier;
use App\Support\SupplierForms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Forms emailed to suppliers from the Suppliers page ("Draft emails" → Attach form).
 *
 *  - Internal (5Core users): create a personal link for a supplier, list the answers received.
 *  - Public (no login): the supplier opens the link, fills in the form ONCE, and the answers are
 *    stored in supplier_form_requests.data. After the first submit the link is locked.
 */
class SupplierFormController extends Controller
{
    // ── Shared helper (also used by SupplierController when sending drafts) ──

    /** Create a one-time form link for a supplier. */
    public static function createRequest(Supplier $supplier, string $formKey, string $by): SupplierFormRequest
    {
        $emails = preg_split('/[;,\s]+/', (string) $supplier->email) ?: [];

        return SupplierFormRequest::create([
            'token' => Str::random(48),
            'supplier_id' => $supplier->id,
            'supplier_name' => $supplier->name,
            'supplier_email' => trim((string) ($emails[0] ?? '')) ?: null,
            'form_key' => $formKey,
            'created_by' => $by,
        ]);
    }

    /** A one-time link that is not tied to a supplier yet (used when a draft is copied without picking a supplier). */
    public static function createGenericRequest(string $formKey, string $by): SupplierFormRequest
    {
        return SupplierFormRequest::create([
            'token' => Str::random(48),
            'supplier_id' => null,
            'supplier_name' => 'Supplier',
            'supplier_email' => null,
            'form_key' => $formKey,
            'created_by' => $by,
        ]);
    }

    public static function urlFor(SupplierFormRequest $req): string
    {
        return route('supplier.form.public', $req->token);
    }

    /** @return array<int, array{key: string, title: string, zh: string}> */
    public static function formList(): array
    {
        $out = [];
        foreach (SupplierForms::all() as $key => $f) {
            $out[] = ['key' => $key, 'title' => $f['title'], 'zh' => $f['zh']];
        }

        return $out;
    }

    private function denyUnlessInternal(): ?JsonResponse
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'is5CoreMember') && $user->is5CoreMember()) {
            return null;
        }

        return response()->json(['success' => false, 'message' => 'Only 5Core users can do this.'], 403);
    }

    private function tableMissing(): ?JsonResponse
    {
        if (Schema::hasTable('supplier_form_requests')) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Supplier forms are not set up on the server yet — run: php artisan migrate',
        ], 500);
    }

    // ── Internal ──────────────────────────────────────────────────────────

    /** One personal link for one supplier (used by the single-supplier Email / Copy actions). */
    public function link(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }
        if ($missing = $this->tableMissing()) {
            return $missing;
        }

        $data = $request->validate([
            'supplier_id' => 'nullable|integer',
            'form_key' => 'required|string|max:40',
        ]);
        if (! SupplierForms::get($data['form_key'])) {
            return response()->json(['success' => false, 'message' => 'Unknown form.'], 422);
        }
        $by = trim((string) (Auth::user()->name ?? '')) ?: 'System';
        if (empty($data['supplier_id'])) {
            // no supplier picked (e.g. Copy on a draft): a general one-time link
            $req = self::createGenericRequest($data['form_key'], $by);

            return response()->json(['success' => true, 'url' => self::urlFor($req), 'request_id' => $req->id]);
        }
        $supplier = Supplier::whereNull('deleted_at')->find($data['supplier_id']);
        if (! $supplier) {
            return response()->json(['success' => false, 'message' => 'Supplier not found.'], 404);
        }

        $req = self::createRequest($supplier, $data['form_key'], $by);

        return response()->json(['success' => true, 'url' => self::urlFor($req), 'request_id' => $req->id]);
    }

    /** Copy a submitted profile form into the supplier's record (also used to catch up older submissions). */
    public function applyToSupplier(int $id): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }
        $req = SupplierFormRequest::find($id);
        if (! $req || ! $req->submitted_at) {
            return response()->json(['success' => false, 'message' => 'This form has not been submitted yet.'], 422);
        }
        $actor = 'Supplier form (applied by ' . (trim((string) (Auth::user()->name ?? '')) ?: 'staff') . ')';
        $changed = SupplierFormApplier::apply($req, $actor);
        if ($changed === null) {
            return response()->json(['success' => false, 'message' => 'Only submitted Supplier Information forms of an existing supplier can be applied.'], 422);
        }

        return response()->json(['success' => true, 'changed' => $changed, 'message' => $changed ? 'Supplier updated: ' . implode(', ', $changed) . '.' : 'Supplier record already matches the form.']);
    }

    /** Forms sent to suppliers and the answers received (newest first). */
    public function responses(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessInternal()) {
            return $deny;
        }
        if (! Schema::hasTable('supplier_form_requests')) {
            return response()->json(['success' => true, 'rows' => [], 'forms' => self::formList()]);
        }

        $query = SupplierFormRequest::query()->orderByDesc('id')->limit(300);
        if ($request->query('status') === 'submitted') {
            $query->whereNotNull('submitted_at');
        } elseif ($request->query('status') === 'pending') {
            $query->whereNull('submitted_at');
        }

        $rows = $query->get()->map(function (SupplierFormRequest $r) {
            $form = SupplierForms::get($r->form_key);
            $answers = [];
            if ($form && $r->submitted_at) {
                foreach ($form['fields'] as $f) {
                    $value = $r->data[$f['name']] ?? null;
                    if ($value === null || $value === '') {
                        continue;
                    }
                    // show the English + Chinese choice text for select answers
                    if ($f['type'] === 'select' && isset($f['options'][$value])) {
                        $value = $f['options'][$value][0] . ' / ' . $f['options'][$value][1];
                    }
                    $answer = ['label' => $f['label'], 'zh' => $f['zh'], 'value' => (string) $value];
                    if ($f['type'] === 'file') {
                        $answer['url'] = asset((string) $value);
                    }
                    $answers[] = $answer;
                }
                if (! empty($form['repeat'])) {
                    foreach ((array) ($r->data[$form['repeat']['key']] ?? []) as $i => $entry) {
                        $parts = [];
                        foreach (SupplierForms::repeatFields($form) as $f) {
                            $v = $entry[$f['name']] ?? null;
                            if ($v === null || $v === '') {
                                continue;
                            }
                            if ($f['type'] === 'select' && isset($f['options'][$v])) {
                                $v = $f['options'][$v][0];
                            }
                            $parts[] = $f['label'] . ': ' . $v;
                        }
                        if ($parts) {
                            $answers[] = ['label' => $form['repeat']['title'] . ' #' . ($i + 2), 'zh' => $form['repeat']['zh'], 'value' => implode(' · ', $parts)];
                        }
                    }
                }
            }

            return [
                'id' => $r->id,
                'supplier' => $r->supplier_name,
                'supplier_id' => $r->supplier_id,
                'email' => $r->supplier_email,
                'form' => $form['title'] ?? $r->form_key,
                'form_key' => $r->form_key,
                'created_by' => $r->created_by,
                'created_at' => optional($r->created_at)->format('d M Y H:i'),
                'sent_at' => optional($r->sent_at)->format('d M Y H:i'),
                'submitted_at' => optional($r->submitted_at)->format('d M Y H:i'),
                'status' => $r->submitted_at ? 'submitted' : 'pending',
                'can_apply' => in_array($r->form_key, ['profile', 'bank'], true) && $r->submitted_at && $r->supplier_id,
                'applied_at' => ! empty($r->applied_at) ? $r->applied_at->format('d M Y H:i') : null,
                'url' => $r->submitted_at ? null : self::urlFor($r),
                'answers' => $answers,
            ];
        })->values();

        return response()->json(['success' => true, 'rows' => $rows, 'forms' => self::formList()]);
    }

    /** Read-only preview of a form (optionally pre-filled for a supplier). Nothing is created or sent. */
    public function preview(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! method_exists($user, 'is5CoreMember') || ! $user->is5CoreMember()) {
            abort(403);
        }
        $form = SupplierForms::get((string) $request->query('form_key'));
        if (! $form) {
            abort(404);
        }
        $supplier = $request->query('supplier_id')
            ? Supplier::whereNull('deleted_at')->find((int) $request->query('supplier_id'))
            : null;

        $req = new SupplierFormRequest([
            'token' => 'preview',
            'supplier_id' => $supplier->id ?? null,
            'supplier_name' => $supplier->name ?? 'Preview',
            'form_key' => $request->query('form_key'),
        ]);

        return view('purchase-master.supplier.public-form', [
            'req' => $req,
            'form' => $form,
            'prefill' => $supplier ? $this->prefillFor($req, $form) : [],
            'submitted' => false,
            'justSubmitted' => false,
            'preview' => true,
        ]);
    }

    // ── Public (supplier, no login) ───────────────────────────────────────

    public function show(string $token)
    {
        $req = SupplierFormRequest::where('token', $token)->first();
        $form = $req ? SupplierForms::get($req->form_key) : null;
        if (! $req || ! $form) {
            abort(404);
        }

        return view('purchase-master.supplier.public-form', [
            'req' => $req,
            'form' => $form,
            'prefill' => $req->submitted_at ? [] : $this->prefillFor($req, $form),
            'submitted' => (bool) $req->submitted_at,
            'justSubmitted' => (bool) session('supplier_form_saved'),
        ]);
    }

    /**
     * Values we already know about the supplier, keyed by form field name, so the form opens pre-filled
     * (the supplier can still change anything). Only fields that exist in this form are returned.
     *
     * @return array<string, string>
     */
    private function prefillFor(SupplierFormRequest $req, array $form): array
    {
        $known = [];
        try {
            $s = $req->supplier_id ? Supplier::whereNull('deleted_at')->find($req->supplier_id) : null;
            $firstEmail = function (?string $raw): string {
                foreach (preg_split('/[;,\s]+/', (string) $raw) ?: [] as $part) {
                    if (filter_var(trim($part), FILTER_VALIDATE_EMAIL)) {
                        return trim($part);
                    }
                }

                return '';
            };

            if ($s) {
                $prefix = trim((string) $s->country_code);
                $phone = trim((string) $s->phone);
                $known = [
                    'company_name' => $s->company ?: $s->name,
                    'contact_person' => $s->name,
                    'email' => $firstEmail($s->email),
                    'country_code' => $prefix,
                    'phone' => $phone,
                    'type' => $s->type,
                    'category' => $this->categoryNames((string) $s->category_id),
                    'qq' => $s->qq,
                    'alibaba' => $s->alibaba,
                    'link_1688' => $s->link_1688,
                    'city' => $s->city,
                    'zone' => $s->zone,
                    'others' => $s->others,
                    'bank_details' => $s->bank_details,
                    'photo' => $s->photo_url,
                    'whatsapp' => preg_replace('/\\D/', '', (string) $s->whatsapp) !== '' ? '+' . preg_replace('/\\D/', '', (string) $s->whatsapp) : '',
                    'wechat' => $s->wechat,
                    'website' => $s->website ?? '',
                    'address' => $s->address,
                    'main_products' => $s->parent,
                ];
                $cur = strtoupper(trim((string) $s->currency));
                $known['currency'] = $cur === 'RMB' ? 'CNY' : $cur;
                if ($req->form_key === 'bank') {
                    $known['currency'] = '';  // the bank form uses the bank account's own currency (USD / RMB)
                }

                if (Schema::hasTable('supplier_bank_accounts')) {
                    $bank = \App\Models\SupplierBankAccount::where('supplier_id', $s->id)->orderByDesc('id')->first();
                    if ($bank) {
                        $known['bank_account_name'] = $bank->company_name;
                        $known['bank_account_number'] = $bank->account_number;
                        $known['swift_code'] = $bank->swift;
                        $known['zelle'] = $bank->zelle ?? '';
                        $bc = strtoupper(trim((string) $bank->currency));
                        $known['currency'] = in_array($bc, ['USD', 'RMB'], true) ? $bc : ($req->form_key === 'bank' ? '' : ($known['currency'] ?? ''));
                        $known['bank_address'] = implode(', ', array_filter(array_map('trim', [
                            (string) $bank->address, (string) $bank->address_2, (string) $bank->city, (string) $bank->province,
                        ])));
                        $known['bank_country'] = $bank->country;
                        $known['beneficiary_address'] = $bank->beneficiary_address ?? '';
                    }
                }
            }
            if (empty($known['email'])) {
                $known['email'] = $firstEmail($req->supplier_email);
            }
            if (empty($known['contact_person']) && $req->supplier_name) {
                $known['contact_person'] = $req->supplier_name;
            }
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($form['fields'] as $f) {
            $v = trim((string) ($known[$f['name']] ?? ''));
            if ($v === '') {
                continue;
            }
            if ($f['type'] === 'select' && ! array_key_exists($v, $f['options'] ?? [])) {
                continue;
            }
            $out[$f['name']] = $v;
        }

        return $out;
    }

    /** "Driver Unit, Mic Stand" from a comma separated list of category ids. */
    private function categoryNames(string $ids): string
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', $ids))));
        if (! $ids) {
            return '';
        }

        return \App\Models\Category::whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');
    }

    public function submit(Request $request, string $token)
    {
        $req = SupplierFormRequest::where('token', $token)->first();
        $form = $req ? SupplierForms::get($req->form_key) : null;
        if (! $req || ! $form) {
            abort(404);
        }
        if ($req->submitted_at) {
            return redirect()->route('supplier.form.public', $token);
        }

        $values = $request->validate(SupplierForms::rules($form));

        $clean = [];
        foreach ($form['fields'] as $f) {
            if ($f['type'] === 'file') {
                $file = $request->file($f['name']);
                if ($file && $file->isValid()) {
                    $dir = public_path('uploads/supplier-forms');
                    if (! is_dir($dir)) {
                        mkdir($dir, 0775, true);
                    }
                    $fileName = 'form_' . $req->id . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . strtolower($file->extension() ?: 'jpg');
                    $file->move($dir, $fileName);
                    $clean[$f['name']] = 'uploads/supplier-forms/' . $fileName;
                } else {
                    $clean[$f['name']] = null;
                }
                continue;
            }
            $v = $values[$f['name']] ?? null;
            $clean[$f['name']] = is_string($v) ? trim($v) : $v;
        }

        // additional entries (e.g. extra bank accounts): keep only the ones that have something filled in
        if (! empty($form['repeat'])) {
            $rows = [];
            foreach ((array) ($values[$form['repeat']['key']] ?? []) as $entry) {
                $row = [];
                foreach (SupplierForms::repeatFields($form) as $f) {
                    $v = is_array($entry) ? ($entry[$f['name']] ?? null) : null;
                    $row[$f['name']] = is_string($v) ? trim($v) : $v;
                }
                if (array_filter($row, fn ($v) => $v !== null && $v !== '')) {
                    $rows[] = $row;
                }
            }
            $clean[$form['repeat']['key']] = $rows;
        }

        // Only the first submit wins, even if the link is opened twice at the same moment.
        $saved = DB::transaction(function () use ($req, $clean, $request) {
            $row = SupplierFormRequest::where('id', $req->id)->lockForUpdate()->first();
            if (! $row || $row->submitted_at) {
                return false;
            }
            $row->update([
                'data' => $clean,
                'submitted_at' => now(),
                'submitted_ip' => mb_substr((string) $request->ip(), 0, 64),
            ]);

            return true;
        });

        if ($saved) {
            session()->flash('supplier_form_saved', true);
            // put the answers into the supplier's own record right away (never blocks the thank-you page)
            try {
                SupplierFormApplier::apply(SupplierFormRequest::find($req->id));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Supplier form answers could not be applied: ' . $e->getMessage());
            }
        }

        return redirect()->route('supplier.form.public', $token);
    }
}
