<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierFormRequest;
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
            'supplier_id' => 'required|integer',
            'form_key' => 'required|string|max:40',
        ]);
        if (! SupplierForms::get($data['form_key'])) {
            return response()->json(['success' => false, 'message' => 'Unknown form.'], 422);
        }
        $supplier = Supplier::whereNull('deleted_at')->find($data['supplier_id']);
        if (! $supplier) {
            return response()->json(['success' => false, 'message' => 'Supplier not found.'], 404);
        }

        $req = self::createRequest($supplier, $data['form_key'], trim((string) (Auth::user()->name ?? '')) ?: 'System');

        return response()->json(['success' => true, 'url' => self::urlFor($req), 'request_id' => $req->id]);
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
                    $answers[] = ['label' => $f['label'], 'zh' => $f['zh'], 'value' => (string) $value];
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
                'url' => $r->submitted_at ? null : self::urlFor($r),
                'answers' => $answers,
            ];
        })->values();

        return response()->json(['success' => true, 'rows' => $rows, 'forms' => self::formList()]);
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
            'submitted' => (bool) $req->submitted_at,
            'justSubmitted' => (bool) session('supplier_form_saved'),
        ]);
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
            $v = $values[$f['name']] ?? null;
            $clean[$f['name']] = is_string($v) ? trim($v) : $v;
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
        }

        return redirect()->route('supplier.form.public', $token);
    }
}
