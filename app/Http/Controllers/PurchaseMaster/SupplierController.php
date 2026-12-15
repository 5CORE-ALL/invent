<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Supplier;
use App\Models\SupplierBankAccount;
use App\Models\SupplierBankAccountHistory;
use App\Models\SupplierEditHistory;
use App\Models\SupplierRating;
use App\Models\SupplierRemarkHistory;
use App\Support\SupplierForms;
use Illuminate\Support\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SupplierController extends Controller
{
    function supplierList(Request $request)
    {
        $query = Supplier::query();

        // Apply category filter
        if ($request->filled('category')) {
            $categoryName = $request->get('category');
            $category = Category::where('name', $categoryName)->first();
            if ($category) {
                $query->where('category_id', 'LIKE', '%' . $category->id . '%');
            }
        }

        // Apply type filter
        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }

        // Apply search filter
        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', '%' . $search . '%')
                  ->orWhere('company', 'LIKE', '%' . $search . '%')
                  ->orWhere('alias', 'LIKE', '%' . $search . '%');
                if (Schema::hasColumn('suppliers', 'reference')) {
                    $q->orWhere('reference', 'LIKE', '%' . $search . '%');
                }
                $q->orWhere('email', 'LIKE', '%' . $search . '%')
                  ->orWhere('phone', 'LIKE', '%' . $search . '%');
            });
        }

        // "Missing data" badges (red dots): how many suppliers lack each field, and the optional filter
        // ?missing=email,qq (suppliers that lack ALL the listed fields).
        $missingFields = ['category_id', 'company', 'zone', 'phone', 'alibaba', 'link_1688', 'qq', 'email', 'whatsapp', 'wechat'];
        $missingCounts = array_fill_keys(array_merge($missingFields, ['bank']), 0);
        try {
            $selects = array_map(
                fn ($c) => "SUM(CASE WHEN {$c} IS NULL OR TRIM({$c}) = '' THEN 1 ELSE 0 END) AS {$c}",
                $missingFields
            );
            $agg = (clone $query)->reorder()->selectRaw(implode(', ', $selects))->first();
            foreach ($missingFields as $c) {
                $missingCounts[$c] = (int) ($agg->{$c} ?? 0);
            }
            $missingCounts['bank'] = (clone $query)->whereDoesntHave('bankAccounts')->count();
        } catch (\Throwable $e) {
            // badges are optional; never break the list
        }
        $missingActive = array_values(array_intersect(
            array_filter(array_map('trim', explode(',', (string) $request->get('missing', '')))),
            array_merge($missingFields, ['bank'])
        ));
        // Email dropdown: ?email_filter=blank (no email) | filled (has an email). Applied to every page of the list.
        $emailFilter = in_array($request->get('email_filter'), ['blank', 'filled'], true) ? $request->get('email_filter') : '';
        if ($emailFilter === 'blank' && ! in_array('email', $missingActive, true)) {
            $missingActive[] = 'email';
        }
        if ($emailFilter === 'filled') {
            $missingActive = array_values(array_diff($missingActive, ['email']));
            $query->whereNotNull('email')->whereRaw("TRIM(email) <> ''");
        } elseif (in_array('email', $missingActive, true)) {
            $emailFilter = 'blank';
        }
        foreach ($missingActive as $field) {
            if ($field === 'bank') {
                $query->whereDoesntHave('bankAccounts');
            } else {
                $query->where(function ($q) use ($field) {
                    $q->whereNull($field)->orWhereRaw("TRIM({$field}) = ''");
                });
            }
        }

        // "Select all" in the table header: the ids of EVERY supplier matching the current filters (all pages).
        if ($request->boolean('ids_only')) {
            $ids = (clone $query)->reorder()->pluck('suppliers.id')->map(fn ($v) => (int) $v)->values();

            return response()->json(['success' => true, 'ids' => $ids, 'count' => $ids->count()]);
        }

        // Apply sorting (whitelisted to prevent SQL injection)
        $sortableColumns = [
            'category' => 'category_id',
            'name'     => 'name',
            'approval' => 'approval_status',
            'status'   => 'status',
            'reference'=> 'reference',
            'company'  => 'company',
            'alias'    => 'alias',
            'parent'   => 'parent',
            'zone'     => 'zone',
            'phone'    => 'phone',
            'rating'   => null,            // computed via correlated subquery
            'alibaba'  => 'alibaba',
            'link_1688'=> 'link_1688',
            'qq'       => 'qq',
            'email'    => 'email',
            'whatsapp' => 'whatsapp',
            'wechat'   => 'wechat',
        ];
        if (! Schema::hasColumn('suppliers', 'reference')) {
            unset($sortableColumns['reference']);
        }

        $sortKey   = $request->get('sort');
        $direction = strtolower((string) $request->get('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($sortKey && array_key_exists($sortKey, $sortableColumns)) {
            if ($sortKey === 'rating') {
                $query->orderByRaw(
                    '(SELECT AVG(final_score) FROM supplier_ratings WHERE supplier_ratings.supplier_id = suppliers.id) ' . $direction
                );
                $query->orderBy('name', 'asc');
            } else {
                $column = $sortableColumns[$sortKey];
                $query->orderBy($column, $direction);
                if ($column !== 'name') {
                    $query->orderBy('name', 'asc');
                }
            }
        } else {
            // No explicit sort requested — keep prior behaviour (default MySQL order).
            $sortKey   = '';
            $direction = 'asc';
        }

        // Get total count before pagination (for filtered results)
        $filteredCount = $query->count();
        
        // Get total count of all suppliers (unfiltered)
        $totalCount = Supplier::count();
        
        // Page size like the Amazon Analytics page: 25 / 50 / 100 / 200 / 500 / 1000 / All (default 25)
        $perPageChoice = (string) $request->get('per_page', '25');
        if (! in_array($perPageChoice, ['25', '50', '100', '200', '500', '1000', 'all'], true)) {
            $perPageChoice = '25';
        }
        $perPage = $perPageChoice === 'all' ? max(1, (int) $filteredCount) : (int) $perPageChoice;

        $suppliers = $query->with(['ratings', 'latestRemark'])
            ->withCount('bankAccounts')
            ->paginate($perPage)
            ->appends($request->query());
        $categories = $this->categoriesWithSupplierCounts();
        $canEditSupplierBank = $this->canEditSupplierBank();
        $bankSupplierNames = Supplier::distinctNamesForListPage()->values()->all();

        $historyMeta = $this->editHistoryMeta($suppliers->pluck('id')->all());

        // Dropdown values for the Add / Edit form + type filter: the defaults plus anything already in use
        // (so a type / zone added with "Add New" shows up for everyone).
        $allTypes = $this->distinctValuesWithDefaults('type', ['Supplier', 'Forwarders', 'Photographer']);
        $allZones = $this->distinctValuesWithDefaults('zone', ['GHZ', 'Ningbo', 'Tianjin']);

        // If AJAX request, return JSON
        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'html' => view('purchase-master.supplier.partials.rows', compact('suppliers', 'categories', 'canEditSupplierBank', 'historyMeta', 'allTypes', 'allZones'))->render(),
                'pagination' => (string) $suppliers->onEachSide(1)->links('pagination::bootstrap-5'),
                'currentPage' => $suppliers->currentPage(),
                'perPage' => $perPage,
                'lastPage' => max(1, $suppliers->lastPage()),
                'filteredCount' => $filteredCount,
                'totalCount' => $totalCount,
                'sort' => $sortKey,
                'direction' => $direction,
                'missingCounts' => $missingCounts,
            ]);
        }

        return view('purchase-master.supplier.suppliers' , compact(
            'missingCounts',
            'missingActive',
            'emailFilter',
            'perPageChoice',
            'suppliers',
            'categories',
            'filteredCount',
            'totalCount',
            'sortKey',
            'direction',
            'canEditSupplierBank',
            'bankSupplierNames',
            'historyMeta',
            'allTypes',
            'allZones'
        ));
    }

    /**
     * Bank account edit allowed only for Sruit / Candy / President.
     */
    protected function canEditSupplierBank(): bool
    {
        $email = strtolower(trim((string) (auth()->user()->email ?? '')));

        return in_array($email, [
            'sourcing1@5core.com',
            'purchase@5core.com',
            'president@5core.com',
        ], true);
    }

    protected function bankAccountFields(): array
    {
        return [
            'supplier_name',
            'company_name',
            'swift',
            'address',
            'address_2',
            'city',
            'province',
            'country',
            'account_number',
            'acc_type',
        ];
    }

    /**
     * All typed text fields: letters, numbers, spaces only (no special characters).
     *
     * @return list<string>
     */
    protected function bankAccountNoSpecialCharFields(): array
    {
        return ['company_name', 'swift', 'account_number', 'address', 'address_2', 'city'];
    }

    protected function bankAccountFieldRules(): array
    {
        $rules = [];
        foreach ($this->bankAccountFields() as $field) {
            if ($field === 'acc_type') {
                $rules[$field] = ['required', 'string', 'in:RMB,USD'];
                continue;
            }
            if ($field === 'country') {
                $rules[$field] = ['required', 'string', 'in:China,India,Hong Kong'];
                continue;
            }
            if ($field === 'province') {
                $rules[$field] = ['required', 'string', 'in:'.implode(',', config('supplier_bank.provinces', []))];
                continue;
            }
            // Typed text fields are capped at 45 chars (supplier_name is a pick-list, kept at the column size).
            $rules[$field] = $field === 'address_2'
                ? ['nullable', 'string', 'max:45']   // Address 2 is optional
                : ['required', 'string', 'min:1', 'max:'.($field === 'supplier_name' ? 50 : 45)];
            if (in_array($field, $this->bankAccountNoSpecialCharFields(), true)) {
                // Letters (any language), numbers, spaces only.
                $rules[$field][] = 'regex:/^[\p{L}\p{N}\s]*$/u';
            }
        }

        // Optional extras: amount + currency (USD / RMB) and two images (file / snippet).
        $rules['currency'] = ['nullable', 'string', 'in:USD,RMB'];
        $rules['file_image'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'];
        $rules['snippet_image'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'];

        return $rules;
    }

    /**
     * Apply currency / images to the account (not saved here).
     * Returns the list of changes in history format.
     */
    protected function applyBankAccountExtras(Request $request, array $data, SupplierBankAccount $account): array
    {
        $changes = [];

        $currency = ($data['currency'] ?? '') !== '' ? $data['currency'] : 'USD';

        if ($account->currency !== $currency) {
            $changes['currency'] = ['old' => $account->currency, 'new' => $currency];
            $account->currency = $currency;
        }

        // Images (Add file / Add snippet) are only accepted for Yuan accounts.
        foreach (['file_image', 'snippet_image'] as $col) {
            if ($currency === 'RMB' && $request->hasFile($col)) {
                $old = $account->{$col};
                if ($old && Storage::disk('public')->exists($old)) {
                    Storage::disk('public')->delete($old);
                }
                $account->{$col} = $request->file($col)->store('supplier_bank_accounts', 'public');
                $changes[$col] = ['old' => $old, 'new' => $account->{$col}];
            }
        }

        return $changes;
    }

    protected function bankAccountValidationMessages(): array
    {
        return [
            'supplier_name.required' => 'Supplier name is required.',
            'company_name.required' => 'Beneficiary is required.',
            'company_name.regex' => 'Beneficiary cannot contain special characters.',
            'swift.required' => 'Swift is required.',
            'address.required' => 'Address is required.',
            'address.regex' => 'Address cannot contain special characters.',
            'address_2.regex' => 'Address 2 cannot contain special characters.',
            'swift.regex' => 'Swift cannot contain special characters.',
            'account_number.regex' => 'Account number cannot contain special characters.',
            'city.regex' => 'City cannot contain special characters.',
            'city.required' => 'City is required.',
            'province.required' => 'Province is required.',
            'province.in' => 'Please select a valid province.',
            'country.required' => 'Country is required.',
            'country.in' => 'Country must be China, India, or Hong Kong.',
            'account_number.required' => 'Account number is required.',
            'acc_type.required' => 'Acc Type is required.',
            'acc_type.in' => 'Acc Type must be RMB or US $.',
        ];
    }

    protected function authBankUserName(): string
    {
        $name = trim((string) (auth()->user()->name ?? ''));
        if ($name === '') {
            return 'Unknown';
        }

        return explode(' ', $name)[0] ?: 'Unknown';
    }

    public function getSupplierBankAccounts($id)
    {
        $supplier = Supplier::findOrFail($id);
        $accounts = SupplierBankAccount::where('supplier_id', $supplier->id)
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'can_edit' => $this->canEditSupplierBank(),
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'company' => $supplier->company,
            ],
            'accounts' => $accounts,
        ]);
    }

    public function storeSupplierBankAccount(Request $request, $id)
    {
        if (!$this->canEditSupplierBank()) {
            return response()->json(['success' => false, 'message' => 'You are not allowed to edit bank details.'], 403);
        }

        $supplier = Supplier::findOrFail($id);
        $data = $request->validate(
            $this->bankAccountFieldRules(),
            $this->bankAccountValidationMessages()
        );

        foreach ($this->bankAccountFields() as $field) {
            $data[$field] = trim((string) ($data[$field] ?? ''));
        }

        $account = new SupplierBankAccount(array_merge(
            array_intersect_key($data, array_flip($this->bankAccountFields())),
            ['supplier_id' => $supplier->id]
        ));
        $this->applyBankAccountExtras($request, $data, $account);
        $account->save();

        SupplierBankAccountHistory::create([
            'supplier_id' => $supplier->id,
            'supplier_bank_account_id' => $account->id,
            'user_id' => auth()->id(),
            'user_name' => $this->authBankUserName(),
            'action' => 'created',
            'changes' => ['new' => $account->only(array_merge(
                $this->bankAccountFields(),
                ['currency', 'file_image', 'snippet_image']
            ))],
        ]);

        return response()->json([
            'success' => true,
            'account' => $account,
            'message' => 'Bank account added.',
        ]);
    }

    public function updateSupplierBankAccount(Request $request, $id, $accountId)
    {
        if (!$this->canEditSupplierBank()) {
            return response()->json(['success' => false, 'message' => 'You are not allowed to edit bank details.'], 403);
        }

        $supplier = Supplier::findOrFail($id);
        $account = SupplierBankAccount::where('supplier_id', $supplier->id)
            ->where('id', $accountId)
            ->firstOrFail();

        $data = $request->validate(
            $this->bankAccountFieldRules(),
            $this->bankAccountValidationMessages()
        );

        $old = $account->only($this->bankAccountFields());
        $changes = [];
        foreach ($this->bankAccountFields() as $field) {
            $val = trim((string) ($data[$field] ?? ''));
            if ((string) ($old[$field] ?? '') !== $val) {
                $changes[$field] = ['old' => $old[$field], 'new' => $val];
            }
            $account->{$field} = $val;
        }

        $changes = array_merge($changes, $this->applyBankAccountExtras($request, $data, $account));

        if ($changes === []) {
            return response()->json(['success' => true, 'account' => $account, 'message' => 'No changes.']);
        }

        $account->save();

        SupplierBankAccountHistory::create([
            'supplier_id' => $supplier->id,
            'supplier_bank_account_id' => $account->id,
            'user_id' => auth()->id(),
            'user_name' => $this->authBankUserName(),
            'action' => 'updated',
            'changes' => $changes,
        ]);

        return response()->json([
            'success' => true,
            'account' => $account,
            'message' => 'Bank account updated.',
        ]);
    }

    public function deleteSupplierBankAccount($id, $accountId)
    {
        if (!$this->canEditSupplierBank()) {
            return response()->json(['success' => false, 'message' => 'You are not allowed to edit bank details.'], 403);
        }

        $supplier = Supplier::findOrFail($id);
        $account = SupplierBankAccount::where('supplier_id', $supplier->id)
            ->where('id', $accountId)
            ->firstOrFail();

        $snapshot = $account->only($this->bankAccountFields());
        $account->delete();

        SupplierBankAccountHistory::create([
            'supplier_id' => $supplier->id,
            'supplier_bank_account_id' => null,
            'user_id' => auth()->id(),
            'user_name' => $this->authBankUserName(),
            'action' => 'deleted',
            'changes' => ['old' => $snapshot],
        ]);

        return response()->json(['success' => true, 'message' => 'Bank account deleted.']);
    }

    public function getSupplierBankHistory($id)
    {
        $supplier = Supplier::findOrFail($id);
        $history = SupplierBankAccountHistory::where('supplier_id', $supplier->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (SupplierBankAccountHistory $item) {
                $at = $item->created_at;
                return [
                    'id' => $item->id,
                    'action' => $item->action,
                    'user_name' => $item->user_name ?: 'Unknown',
                    'account_id' => $item->supplier_bank_account_id,
                    'changes' => $item->changes,
                    'date_label' => $at ? ($at->format('j') . strtoupper($at->format('M'))) : '',
                    'created_at' => $at?->toIso8601String(),
                ];
            });

        return response()->json([
            'success' => true,
            'history' => $history,
        ]);
    }

    /**
     * Categories with supplier_count per category (same logic as category list page).
     */
    private function categoriesWithSupplierCounts(): Collection
    {
        $categories = Category::orderBy('name')->get();
        // One query instead of one COUNT per category.
        $counts = [];
        foreach (DB::table('suppliers')->whereNotNull('category_id')->pluck('category_id') as $csv) {
            foreach (array_unique(array_map('trim', explode(',', (string) $csv))) as $cid) {
                if ($cid !== '') {
                    $counts[$cid] = ($counts[$cid] ?? 0) + 1;
                }
            }
        }
        foreach ($categories as $category) {
            $category->supplier_count = $counts[(string) $category->id] ?? 0;
        }

        return $categories;
    }

    /**
     * Export the (optionally filtered) supplier list to a CSV file.
     * Honours the same category / type / search filters as the list page.
     */
    public function exportSuppliers(Request $request)
    {
        $query = Supplier::query();

        if ($request->filled('category')) {
            $category = Category::where('name', $request->get('category'))->first();
            if ($category) {
                $query->where('category_id', 'LIKE', '%' . $category->id . '%');
            }
        }

        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }

        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', '%' . $search . '%')
                  ->orWhere('company', 'LIKE', '%' . $search . '%')
                  ->orWhere('alias', 'LIKE', '%' . $search . '%');
                if (Schema::hasColumn('suppliers', 'reference')) {
                    $q->orWhere('reference', 'LIKE', '%' . $search . '%');
                }
                $q->orWhere('email', 'LIKE', '%' . $search . '%')
                  ->orWhere('phone', 'LIKE', '%' . $search . '%');
            });
        }

        $categoryNameById = Category::pluck('name', 'id');

        $resolveCategoryNames = function ($categoryId) use ($categoryNameById) {
            if ($categoryId === null || $categoryId === '') {
                return '';
            }
            $ids = preg_split('/[,\s]+/', (string) $categoryId, -1, PREG_SPLIT_NO_EMPTY);
            $names = [];
            foreach ($ids as $id) {
                if (isset($categoryNameById[$id])) {
                    $names[] = $categoryNameById[$id];
                }
            }
            return implode(', ', $names);
        };

        $columns = [
            'Type', 'Category', 'Name', 'Company', 'Alias', 'Parent', 'Phone', 'City', 'Zone',
            'Email', 'WhatsApp', 'WeChat', 'Alibaba', '1688', 'QQ', 'Others', 'Address', 'Approval Status',
        ];

        // Fetch all rows up-front. Running queries inside a streamed callback can
        // fail ("prepare() on null") because the DB connection may be gone by the
        // time the callback executes, so build the full CSV string here instead.
        $suppliers = $query->orderBy('name')->get();

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $columns);
        foreach ($suppliers as $s) {
            fputcsv($handle, [
                $s->type ?? '',
                $resolveCategoryNames($s->category_id ?? ''),
                $s->name ?? '',
                $s->company ?? '',
                $s->alias ?? '',
                $s->parent ?? '',
                $s->phone ?? '',
                $s->city ?? '',
                $s->zone ?? '',
                $s->email ?? '',
                $s->whatsapp ?? '',
                $s->wechat ?? '',
                $s->alibaba ?? '',
                $s->link_1688 ?? '',
                $s->qq ?? '',
                $s->others ?? '',
                $s->address ?? '',
                $s->approval_status ?? '',
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        $filename = 'suppliers-' . now()->format('Y-m-d_His') . '.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Return suppliers list as JSON for dropdowns (e.g. forecast analysis).
     */
    public function getSuppliersJson(Request $request)
    {
        // Same suppliers table as the Supplier list page. Duplicate names collapse to one entry
        // that keeps the first non-empty value of each detail (company, links, contact info).
        $detailFields = ['company', 'alibaba', 'link_1688', 'email', 'phone', 'whatsapp', 'wechat', 'qq'];
        $detailsByName = Supplier::query()
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('id')
            ->get(array_merge(['name'], $detailFields))
            ->groupBy('name')
            ->map(function ($rows) use ($detailFields) {
                $out = [];
                foreach ($detailFields as $field) {
                    $first = $rows->first(fn ($r) => trim((string) $r->{$field}) !== '');
                    $out[$field] = $first ? trim((string) $first->{$field}) : '';
                }
                return $out;
            });

        $blank = array_fill_keys($detailFields, '');
        $suppliers = Supplier::distinctNameRowsForDropdownJson()
            ->map(fn ($s) => array_merge(
                ['id' => $s->id, 'name' => $s->name],
                $detailsByName->get($s->name, $blank)
            ));
        return response()->json(['suppliers' => $suppliers]);
    }

    /**
     * Return categories as JSON for add-supplier form (e.g. on forecast page).
     */
    public function getCategoriesJson(Request $request)
    {
        $categories = Category::orderBy('name')->get(['id', 'name']);
        return response()->json(['categories' => $categories]);
    }

    /** WhatsApp numbers are always stored with a leading "+" and digits only (null when empty). */
    private function normalizeWhatsapp($value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : '+' . $digits;
    }

    /**
     * A phone-number WeChat ID always gets a country prefix: 13924469339 -> +8613924469339
     * (numbers already starting with + or 86 are kept). Text handles are left as typed.
     */
    private function normalizeWechat($value): ?string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^\+?[\d\s\-().]+$/', $v)) {
            return $v;
        }

        $digits = preg_replace('/\D/', '', $v);
        if ($digits === '') {
            return $v;
        }
        if ($v[0] !== '+' && ! (str_starts_with($digits, '86') && strlen($digits) >= 12)) {
            $digits = '86' . ltrim($digits, '0');
        }

        return '+' . $digits;
    }

    // ── Draft emails (saved subject + message templates for emailing suppliers) ──

    private const DRAFT_PLACEHOLDERS = ['supplier', 'company', 'email', 'sender', 'form_link'];

    /** Built-in starting points shown on top of the saved drafts (read-only). */
    private const DEFAULT_SUPPLIER_DRAFTS = [
        [
            'subject' => 'Quotation request - {company}',
            'body' => "Dear {supplier},\n\nWe are interested in your products. Please share your best price list, MOQ, lead time and payment terms for the items we discussed.\n\nLooking forward to your reply.\n\nThanks & regards,\n{sender}",
        ],
        [
            'subject' => 'Sample request - {company}',
            'body' => "Dear {supplier},\n\nBefore placing an order we would like to receive samples of the following items. Please confirm the sample cost, shipping charges and the time needed to dispatch.\n\nThanks & regards,\n{sender}",
        ],
        [
            'subject' => 'Order follow-up - {company}',
            'body' => "Dear {supplier},\n\nPlease share the latest production / shipment status of our order, along with the expected ready date.\n\nThanks & regards,\n{sender}",
        ],
        [
            'subject' => 'Payment confirmation - {company}',
            'body' => "Dear {supplier},\n\nWe have processed the payment for our order. Please find the details attached and confirm once received.\n\nThanks & regards,\n{sender}",
        ],
        [
            'subject' => 'Updated contact & bank details - {company}',
            'body' => "Dear {supplier},\n\nPlease confirm that your company name, contact details and bank account details we have on file are still correct. Let us know about any changes before we send the next payment.\n\nThanks & regards,\n{sender}",
        ],
        [
            'subject' => 'Bank account details - {company}',
            'body' => "Dear {supplier},\n\nBefore we send the next payment, please confirm your bank account details using the Bank Account Form below (account holder, bank name, account number, SWIFT code and bank address).\n\nThanks & regards,\n{sender}",
        ],
    ];

    private function denyUnlessInternalUser(): ?\Illuminate\Http\JsonResponse
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'is5CoreMember') && $user->is5CoreMember()) {
            return null;
        }

        return response()->json(['success' => false, 'message' => 'Only 5Core users can do this.'], 403);
    }

    private function supplierDraftsMissing(): ?\Illuminate\Http\JsonResponse
    {
        if (Schema::hasTable('supplier_email_drafts')) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Draft emails are not set up on the server yet — run: php artisan migrate',
        ], 500);
    }

    /** @return array<string, mixed> */
    private function supplierDraftsPayload(): array
    {
        $list = [];
        $attached = Schema::hasTable('supplier_draft_forms')
            ? DB::table('supplier_draft_forms')->pluck('form_key', 'draft_id')->all()
            : [];
        $hiddenDefaults = Schema::hasTable('supplier_hidden_drafts')
            ? DB::table('supplier_hidden_drafts')->pluck('draft_id')->map(fn ($v) => (int) $v)->all()
            : [];
        foreach (self::DEFAULT_SUPPLIER_DRAFTS as $i => $d) {
            $id = -($i + 1);
            if (in_array($id, $hiddenDefaults, true)) {
                continue; // deleted from this page
            }
            $list[] = ['id' => $id, 'subject' => $d['subject'], 'body' => $d['body'], 'builtin' => true, 'form_key' => $attached[$id] ?? null];
        }
        if (Schema::hasTable('supplier_email_drafts')) {
            foreach (DB::table('supplier_email_drafts')->orderBy('id')->get() as $d) {
                $list[] = ['id' => (int) $d->id, 'subject' => $d->subject, 'body' => $d->body, 'builtin' => false, 'form_key' => $attached[(int) $d->id] ?? null];
            }
        }

        $senders = [];
        $defaultSender = '';
        try {
            $mailboxes = app(ContainerQuoteRequestController::class);
            foreach ($mailboxes->senderOptions() as $key => $opt) {
                $senders[] = ['key' => (string) $key, 'email' => $opt['email'], 'name' => $opt['name']];
            }
            $defaultSender = $mailboxes->defaultSenderKey();
        } catch (\Throwable $e) {
            // sender list is only needed for bulk sending
        }

        return [
            'success' => true,
            'drafts' => $list,
            'placeholders' => self::DRAFT_PLACEHOLDERS,
            'senders' => $senders,
            'default_sender' => $defaultSender,
            'forms' => SupplierFormController::formList(),
        ];
    }

    /** @return array<int, string> valid email addresses found in a free-text field */
    private function extractSupplierEmails(string $raw): array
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

    /**
     * Send one draft to every selected supplier — a separate, personalised email per supplier
     * (never one email with everybody in the To / CC field).
     */
    public function sendSupplierDraft(Request $request)
    {
        if ($deny = $this->denyUnlessInternalUser()) {
            return $deny;
        }

        $data = $request->validate([
            'draft_id' => 'required|integer',
            'supplier_ids' => 'required|array|min:1',   // no upper limit (the page sends them in small batches)
            'supplier_ids.*' => 'integer',
            'sender' => 'nullable|string|max:40',
            'form_key' => 'nullable|string|max:40',
        ]);

        $formKey = trim((string) ($data['form_key'] ?? ''));
        if ($formKey !== '') {
            if (! SupplierForms::get($formKey)) {
                return response()->json(['success' => false, 'message' => 'Unknown form.'], 422);
            }
            if (! Schema::hasTable('supplier_form_requests')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Supplier forms are not set up on the server yet — run: php artisan migrate',
                ], 500);
            }
        }

        $draft = collect($this->supplierDraftsPayload()['drafts'])->firstWhere('id', (int) $data['draft_id']);
        if (! $draft) {
            return response()->json(['success' => false, 'message' => 'Draft not found.'], 404);
        }

        $mailboxes = app(ContainerQuoteRequestController::class);
        $options = $mailboxes->senderOptions();
        $key = trim((string) ($data['sender'] ?? ''));
        $sender = $options[$key !== '' && isset($options[$key]) ? $key : $mailboxes->defaultSenderKey()] ?? reset($options);
        if (! $sender) {
            return response()->json(['success' => false, 'message' => 'No sender mailbox is configured.'], 422);
        }
        if (str_starts_with($sender['mailer'], 'quotes')
            && trim((string) config('mail.mailers.' . $sender['mailer'] . '.password')) === '') {
            return response()->json([
                'success' => false,
                'message' => 'The ' . $sender['email'] . ' mailbox is not connected yet: its mail password is missing in .env.',
            ], 422);
        }

        $senderName = trim((string) (Auth::user()->name ?? '')) ?: $sender['name'];
        $results = [];
        @set_time_limit(0);

        $suppliers = Supplier::whereNull('deleted_at')
            ->whereIn('id', array_unique($data['supplier_ids']))
            ->orderBy('name')
            ->get();

        foreach ($suppliers as $supplier) {
            $emails = $this->extractSupplierEmails((string) $supplier->email);
            if (! $emails) {
                $results[] = ['supplier' => $supplier->name, 'email' => '', 'ok' => false,
                    'message' => 'No valid email address saved for this supplier.'];
                continue;
            }

            // A separate one-time form link for every supplier (each can fill it in only once).
            $formReq = null;
            $url = '';
            if ($formKey !== '') {
                $formReq = SupplierFormController::createRequest($supplier, $formKey, $senderName);
                $url = SupplierFormController::urlFor($formReq);
            }

            $map = [
                'supplier' => (string) $supplier->name,
                'company' => trim((string) $supplier->company) !== '' ? (string) $supplier->company : (string) $supplier->name,
                'email' => $emails[0],
                'sender' => $senderName,
                'form_link' => $url,
            ];
            $fill = fn (string $text): string => preg_replace_callback(
                '/\{(supplier|company|email|sender|form_link)\}/',
                fn ($m) => $map[$m[1]],
                $text
            );
            $subject = $fill((string) $draft['subject']);
            $bodyText = $fill((string) $draft['body']);
            if ($url !== '' && ! str_contains((string) $draft['body'], '{form_link}')) {
                $bodyText = rtrim($bodyText) . "\n\nPlease fill in this form (it can be submitted only once):\n" . $url;
            }
            $html = nl2br(e($bodyText));
            if ($url !== '') {
                $html = str_replace(e($url), '<a href="' . e($url) . '">' . e($url) . '</a>', $html);
            }

            try {
                Mail::mailer($sender['mailer'])->html($html, function ($m) use ($sender, $emails, $supplier, $subject) {
                    $m->from($sender['email'], $sender['name'])->subject($subject);
                    if (! empty($sender['reply_to'])) {
                        $m->replyTo($sender['reply_to'], $sender['name']);
                    }
                    foreach ($emails as $i => $addr) {
                        $m->to($addr, $i === 0 ? $supplier->name : null);
                    }
                });
                if ($formReq) {
                    $formReq->update(['sent_at' => now()]);
                }
                $results[] = ['supplier' => $supplier->name, 'email' => implode(', ', $emails), 'ok' => true, 'form' => $formKey !== ''];
            } catch (\Throwable $e) {
                if ($formReq) {
                    $formReq->delete(); // the mail never left, so drop the unused link
                }
                Log::warning('Supplier draft email failed for supplier ' . $supplier->id . ': ' . $e->getMessage());
                $results[] = ['supplier' => $supplier->name, 'email' => implode(', ', $emails), 'ok' => false,
                    'message' => 'Could not send: ' . mb_substr($e->getMessage(), 0, 200)];
            }
        }

        $sent = count(array_filter($results, fn ($r) => $r['ok']));

        return response()->json([
            'success' => true,
            'sent' => $sent,
            'failed' => count($results) - $sent,
            'results' => $results,
            'from' => $sender['email'],
        ]);
    }

    public function supplierDrafts()
    {
        if ($deny = $this->denyUnlessInternalUser()) {
            return $deny;
        }

        return response()->json($this->supplierDraftsPayload());
    }

    /** Add a draft, or edit an existing one when an id is sent. */
    public function saveSupplierDraft(Request $request)
    {
        if ($deny = $this->denyUnlessInternalUser()) {
            return $deny;
        }
        if ($missing = $this->supplierDraftsMissing()) {
            return $missing;
        }

        $data = $request->validate([
            'id' => 'nullable|integer|min:1',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:10000',
            'form_key' => 'nullable|string|max:50',
            'replace_default' => 'nullable|integer|lt:0',
        ]);
        $formKey = ! empty($data['form_key']) && SupplierForms::get($data['form_key']) ? $data['form_key'] : null;

        if (! empty($data['id'])) {
            $updated = DB::table('supplier_email_drafts')->where('id', (int) $data['id'])->update([
                'subject' => trim($data['subject']),
                'body' => $data['body'],
                'updated_at' => now(),
            ]);
            if (! $updated && ! DB::table('supplier_email_drafts')->where('id', (int) $data['id'])->exists()) {
                return response()->json(['success' => false, 'message' => 'Draft not found.'], 404);
            }
        } else {
            $newId = DB::table('supplier_email_drafts')->insertGetId([
                'subject' => trim($data['subject']),
                'body' => $data['body'],
                'created_by' => trim((string) (Auth::user()->name ?? '')) ?: 'System',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // a copy made from a default draft keeps the form that was attached to it
            if ($formKey) {
                $this->storeDraftFormKey((int) $newId, $formKey);
            }
            // editing a default saves your own version in its place: the default is hidden from this page
            if (! empty($data['replace_default'])) {
                $this->hideDefaultDraft((int) $data['replace_default']);
            }
        }

        return response()->json($this->supplierDraftsPayload());
    }

    private function storeDraftFormKey(int $draftId, ?string $formKey): void
    {
        if (! Schema::hasTable('supplier_draft_forms')) {
            return;
        }
        if (! $formKey) {
            DB::table('supplier_draft_forms')->where('draft_id', $draftId)->delete();

            return;
        }
        DB::table('supplier_draft_forms')->updateOrInsert(
            ['draft_id' => $draftId],
            [
                'form_key' => $formKey,
                'updated_by' => trim((string) (Auth::user()->name ?? '')) ?: 'System',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
    }

    /** Hide a built-in default draft from the Draft emails list (this page only). */
    private function hideDefaultDraft(int $draftId): void
    {
        if ($draftId >= 0 || ! Schema::hasTable('supplier_hidden_drafts')) {
            return;
        }
        DB::table('supplier_hidden_drafts')->updateOrInsert(
            ['draft_id' => $draftId],
            ['hidden_by' => trim((string) (Auth::user()->name ?? '')) ?: 'System', 'created_at' => now(), 'updated_at' => now()]
        );
        $this->storeDraftFormKey($draftId, null);
    }

    /** Remember which form is attached to a draft (empty form_key = none). */
    public function saveSupplierDraftForm(Request $request)
    {
        if ($deny = $this->denyUnlessInternalUser()) {
            return $deny;
        }
        if (! Schema::hasTable('supplier_draft_forms')) {
            return response()->json(['success' => false, 'message' => 'Run "php artisan migrate" once to save attached forms.'], 503);
        }

        $data = $request->validate([
            'draft_id' => 'required|integer|not_in:0',
            'form_key' => 'nullable|string|max:50',
        ]);
        $formKey = $data['form_key'] ?? null;
        if ($formKey && ! SupplierForms::get($formKey)) {
            return response()->json(['success' => false, 'message' => 'Unknown form.'], 422);
        }
        $this->storeDraftFormKey((int) $data['draft_id'], $formKey ?: null);

        return response()->json(['success' => true, 'draft_id' => (int) $data['draft_id'], 'form_key' => $formKey ?: null]);
    }

    public function deleteSupplierDraft(Request $request)
    {
        if ($deny = $this->denyUnlessInternalUser()) {
            return $deny;
        }
        if ($missing = $this->supplierDraftsMissing()) {
            return $missing;
        }

        $data = $request->validate(['id' => 'required|integer|not_in:0']);
        if ((int) $data['id'] < 0) {
            // a default draft is built in: deleting it just removes it from this page
            $this->hideDefaultDraft((int) $data['id']);

            return response()->json($this->supplierDraftsPayload());
        }
        DB::table('supplier_email_drafts')->where('id', (int) $data['id'])->delete();
        $this->storeDraftFormKey((int) $data['id'], null);

        return response()->json($this->supplierDraftsPayload());
    }

    /** @param array<int, string> $defaults @return array<int, string> */
    private function distinctValuesWithDefaults(string $column, array $defaults): array
    {
        $used = Supplier::query()->whereNotNull($column)->where($column, '!=', '')->distinct()->pluck($column)
            ->map(fn ($v) => trim((string) $v))->filter()->all();
        $seen = [];
        $out = [];
        foreach (array_merge($defaults, $used) as $v) {
            $k = mb_strtolower($v);
            if ($v !== '' && ! isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $v;
            }
        }

        return $out;
    }

    // ── Edit history (who changed what on the Suppliers page) ──

    /** Fields shown in the history, with their label. */
    private const HISTORY_LABELS = [
        'type' => 'Type', 'category_id' => 'Category (Main Items)', 'name' => 'Supplier name', 'company' => 'Company',
        'alias' => 'Alias', 'parent' => 'Parent', 'country_code' => 'Prefix', 'phone' => 'Phone', 'city' => 'City',
        'zone' => 'Zone', 'email' => 'Email', 'whatsapp' => 'WhatsApp', 'wechat' => 'WeChat', 'alibaba' => 'Alibaba',
        'link_1688' => '1688', 'qq' => 'QQ', 'website' => 'Website', 'others' => 'Others', 'address' => 'Address',
        'bank_details' => 'Bank details', 'approval_status' => 'Approved', 'status' => 'Status', 'reference' => 'Reference', 'photo' => 'Picture',
    ];

    private const HISTORY_APPROVAL = ['red' => 'Disqualified', 'yellow' => 'Explore', 'green' => 'Qualified'];

    /** Readable text for one field value in the history (category ids become names, etc.). */
    private function historyValue(string $field, $value, array $categoryNames): string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return '';
        }
        if ($field === 'category_id') {
            return collect(explode(',', $v))->map(fn ($id) => $categoryNames[(int) trim($id)] ?? trim($id))->filter()->implode(', ');
        }
        if ($field === 'approval_status') {
            return self::HISTORY_APPROVAL[$v] ?? $v;
        }

        return mb_strlen($v) > 600 ? mb_substr($v, 0, 600) . '…' : $v;
    }

    /** Never lets a logging problem break saving the supplier. */
    private function logSupplierEdit(Supplier $supplier, string $action, array $dirty, array $original): void
    {
        try {
            if (! Schema::hasTable('supplier_edit_histories')) {
                return;
            }

            $changes = [];
            if ($action !== 'created' && $action !== 'deleted') {
                $ids = [];
                foreach (['category_id'] as $f) {
                    foreach ([$dirty[$f] ?? null, $original[$f] ?? null] as $val) {
                        foreach (explode(',', (string) $val) as $id) {
                            if (trim($id) !== '') {
                                $ids[] = (int) trim($id);
                            }
                        }
                    }
                }
                $categoryNames = $ids ? Category::whereIn('id', array_unique($ids))->pluck('name', 'id')->all() : [];

                foreach (self::HISTORY_LABELS as $field => $label) {
                    if (! array_key_exists($field, $dirty)) {
                        continue;
                    }
                    $old = $this->historyValue($field, $original[$field] ?? null, $categoryNames);
                    $new = $this->historyValue($field, $dirty[$field], $categoryNames);
                    if ($old === $new) {
                        continue; // e.g. empty string -> null
                    }
                    $changes[] = ['field' => $field, 'label' => $label, 'old' => $old, 'new' => $new];
                }
                if (! $changes) {
                    return; // nothing really changed
                }
            }

            SupplierEditHistory::create([
                'supplier_id' => $supplier->id,
                'user_id' => Auth::id(),
                'user_name' => trim((string) (Auth::user()->name ?? '')) ?: 'System',
                'action' => $action,
                'changes' => $changes,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Supplier edit history could not be saved: ' . $e->getMessage());
        }
    }

    /** Edit count + last edit per supplier, for the History column. @return array<int, array<string, mixed>> */
    private function editHistoryMeta(array $supplierIds): array
    {
        if (! $supplierIds || ! Schema::hasTable('supplier_edit_histories')) {
            return [];
        }

        $counts = SupplierEditHistory::query()
            ->whereIn('supplier_id', $supplierIds)
            ->selectRaw('supplier_id, COUNT(*) AS edits, MAX(id) AS last_id')
            ->groupBy('supplier_id')
            ->get();
        $last = SupplierEditHistory::query()->whereIn('id', $counts->pluck('last_id'))->get()->keyBy('supplier_id');

        $out = [];
        foreach ($counts as $row) {
            $l = $last->get($row->supplier_id);
            $out[(int) $row->supplier_id] = [
                'count' => (int) $row->edits,
                'by' => $l->user_name ?? '',
                'at' => $l && $l->created_at ? $l->created_at->diffForHumans() : '',
                'at_full' => $l && $l->created_at ? $l->created_at->format('d M Y H:i') : '',
            ];
        }

        return $out;
    }

    /** Full edit history of one supplier (newest first) for the History popup. */
    public function supplierEditHistory($id)
    {
        $supplier = Supplier::findOrFail($id);
        $rows = Schema::hasTable('supplier_edit_histories')
            ? SupplierEditHistory::where('supplier_id', $supplier->id)->orderByDesc('id')->limit(200)->get()
            : collect();

        return response()->json([
            'success' => true,
            'supplier' => $supplier->name,
            'history' => $rows->map(fn ($h) => [
                'id' => $h->id,
                'user' => $h->user_name ?: 'System',
                'action' => $h->action,
                'at' => optional($h->created_at)->format('d M Y H:i'),
                'ago' => optional($h->created_at)->diffForHumans(),
                'changes' => $h->changes ?: [],
            ])->values(),
        ]);
    }

    public function postSupplier(Request $request)
    {
        // "＋ Add New…" placeholder entries from the form must never be saved as real values.
        if (is_array($request->input('category_id'))) {
            $request->merge(['category_id' => array_values(array_filter(
                $request->input('category_id'),
                fn ($v) => $v !== '__add_new__'
            ))]);
        }
        if ($request->input('zone') === '__add_new__') {
            $request->merge(['zone' => null]);
        }

        $data = $request->except('_token');

        $rules = [
            'photo'        => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:4096',
            'type'         => 'required|string|not_in:__add_new__',
            'category_id'  => 'required|array',
            'category_id.*'=> 'integer',
            'name'         => 'required|string',
            'email'        => 'nullable|email',
            'parent'       => 'nullable|string',
        ];

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $inputs = $request->all();

        try {
            if (!empty($inputs['supplier_id'])) {
                $supplier = Supplier::findOrFail($inputs['supplier_id']);
            } else {
                $supplier = new Supplier;
            }

            $supplier->type         = trim($inputs['type']);
            $supplier->category_id  = !empty($inputs['category_id']) && is_array($inputs['category_id']) 
                ? implode(',', array_filter($inputs['category_id'])) 
                : null;
            $supplier->name         = trim($inputs['name']);
            $supplier->company      = !empty($inputs['company']) ? trim($inputs['company']) : null;
            if (Schema::hasColumn('suppliers', 'reference') && array_key_exists('reference', $inputs)) {
                $supplier->reference = trim((string) $inputs['reference']) !== '' ? trim((string) $inputs['reference']) : null;
            }
            // The Alias field is no longer on the form; keep any alias already saved.
            if (array_key_exists('alias', $inputs)) {
                $supplier->alias    = !empty($inputs['alias']) ? trim($inputs['alias']) : null;
            }
            $supplier->parent       = !empty($inputs['parent']) ? trim($inputs['parent']) : null;
            $supplier->country_code = !empty($inputs['country_code']) ? trim($inputs['country_code']) : null;
            $supplier->phone        = !empty($inputs['phone']) ? trim($inputs['phone']) : null;
            $supplier->city         = !empty($inputs['city']) ? trim($inputs['city']) : null;
            $supplier->zone         = !empty($inputs['zone']) ? trim($inputs['zone']) : null;
            $supplier->email        = !empty($inputs['email']) ? trim($inputs['email']) : null;
            $supplier->whatsapp     = $this->normalizeWhatsapp($inputs['whatsapp'] ?? null);
            $supplier->wechat       = $this->normalizeWechat($inputs['wechat'] ?? null);
            $supplier->alibaba      = !empty($inputs['alibaba']) ? trim($inputs['alibaba']) : null;
            $supplier->link_1688    = !empty($inputs['link_1688']) ? trim($inputs['link_1688']) : null;
            $supplier->qq           = !empty($inputs['qq']) ? trim($inputs['qq']) : null;
            $supplier->website      = !empty($inputs['website']) ? trim($inputs['website']) : null;
            $supplier->others       = !empty($inputs['others']) ? trim($inputs['others']) : null;
            $supplier->address      = !empty($inputs['address']) ? trim($inputs['address']) : null;
            $supplier->bank_details = !empty($inputs['bank_details']) ? trim($inputs['bank_details']) : null;

            if ($request->has('approval_status')) {
                $ap = $request->input('approval_status');
                $supplier->approval_status = ($ap === '' || $ap === null)
                    ? null
                    : (in_array($ap, ['red', 'green', 'yellow'], true) ? $ap : null);
            }

            // Contact picture: upload / replace / remove (public/uploads/suppliers)
            if (Schema::hasColumn('suppliers', 'photo')) {
                if ($request->hasFile('photo')) {
                    $newPhoto = $this->storeSupplierPhoto($request->file('photo'));
                    $this->deleteSupplierPhotoFile($supplier->photo);
                    $supplier->photo = $newPhoto;
                } elseif ($request->input('remove_photo') === '1' && $supplier->photo) {
                    $this->deleteSupplierPhotoFile($supplier->photo);
                    $supplier->photo = null;
                }
            }

            $isNewSupplier = ! $supplier->exists;
            $dirty = $supplier->getDirty();
            $original = $supplier->getOriginal();

            if ($supplier->save()) {
                $this->logSupplierEdit($supplier, $isNewSupplier ? 'created' : 'updated', $dirty, $original);
                $msg = !empty($inputs['supplier_id'])
                    ? 'Supplier successfully updated.'
                    : 'Supplier successfully created.';
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => true,
                        'message' => $msg,
                        'supplier' => ['id' => $supplier->id, 'name' => $supplier->name],
                    ]);
                }
                Session::flash('flash_message', $msg);
            } else {
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['success' => false, 'message' => 'Something went wrong while saving.']);
                }
                Session::flash('flash_message', 'Something went wrong while saving.');
            }
        } catch (\Exception $e) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 422);
            }
            Session::flash('flash_message', 'Error: ' . $e->getMessage());
        }

        return redirect()->back();
    }

    /**
     * Bulk edit: apply ONLY the supplied fields to every selected supplier.
     * Works for any ids (also rows on other pages) and never requires the
     * untouched fields, so incomplete records can still be bulk-updated.
     */
    public function bulkUpdateSuppliers(Request $request)
    {
        $payload = $request->validate([
            'ids'       => 'required|array|min:1',
            'ids.*'     => 'integer',
            'fields'    => 'required|array|min:1',
        ]);

        $fields = $payload['fields'];

        $textColumns = ['company', 'parent', 'country_code', 'phone', 'city', 'zone',
            'alibaba', 'link_1688', 'qq', 'website', 'others', 'address', 'bank_details', 'alias'];
        if (Schema::hasColumn('suppliers', 'reference')) {
            $textColumns[] = 'reference';
        }
        $errors = [];

        if (array_key_exists('email', $fields) && trim((string) $fields['email']) !== ''
            && ! filter_var(trim((string) $fields['email']), FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email is not valid.';
        }
        if (array_key_exists('type', $fields) && (trim((string) $fields['type']) === '' || $fields['type'] === '__add_new__')) {
            $errors[] = 'Type cannot be empty.';
        }
        if (array_key_exists('zone', $fields) && $fields['zone'] === '__add_new__') {
            unset($fields['zone']);
        }
        if (array_key_exists('category_id', $fields)) {
            $cats = array_values(array_filter((array) $fields['category_id'], fn ($v) => $v !== '__add_new__' && is_numeric($v)));
            if (! $cats) {
                $errors[] = 'Pick at least one category.';
            }
            $fields['category_id'] = $cats;
        }
        if ($errors) {
            return response()->json(['success' => false, 'message' => implode(' ', $errors)], 422);
        }

        $updated = 0;
        DB::transaction(function () use ($payload, $fields, $textColumns, &$updated) {
            foreach (Supplier::whereIn('id', array_unique($payload['ids']))->get() as $supplier) {
                foreach ($textColumns as $col) {
                    if (array_key_exists($col, $fields)) {
                        $v = trim((string) $fields[$col]);
                        $supplier->{$col} = $v !== '' ? $v : null;
                    }
                }
                if (array_key_exists('type', $fields)) {
                    $supplier->type = trim((string) $fields['type']);
                }
                if (array_key_exists('email', $fields)) {
                    $v = trim((string) $fields['email']);
                    $supplier->email = $v !== '' ? $v : null;
                }
                if (array_key_exists('whatsapp', $fields)) {
                    $supplier->whatsapp = $this->normalizeWhatsapp($fields['whatsapp']);
                }
                if (array_key_exists('wechat', $fields)) {
                    $supplier->wechat = $this->normalizeWechat($fields['wechat']);
                }
                if (array_key_exists('category_id', $fields)) {
                    $supplier->category_id = implode(',', $fields['category_id']);
                }
                if (array_key_exists('approval_status', $fields)) {
                    $ap = $fields['approval_status'];
                    $supplier->approval_status = in_array($ap, ['red', 'green', 'yellow'], true) ? $ap : null;
                }

                $dirty = $supplier->getDirty();
                $original = $supplier->getOriginal();
                if ($dirty) {
                    $supplier->save();
                    $this->logSupplierEdit($supplier, 'updated', $dirty, $original);
                    $updated++;
                }
            }
        });

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'message' => $updated . ' supplier' . ($updated === 1 ? '' : 's') . ' updated.',
        ]);
    }

    private function storeSupplierPhoto(\Illuminate\Http\UploadedFile $file): string
    {
        $dir = public_path('uploads/suppliers');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $ext = strtolower($file->extension() ?: 'jpg');
        $name = 'supplier_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $file->move($dir, $name);

        return $name;
    }

    private function deleteSupplierPhotoFile(?string $name): void
    {
        if ($name && basename($name) === $name) {
            $path = public_path('uploads/suppliers/' . $name);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    public function updateApprovalStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'approval_status' => 'nullable|in:red,green,yellow',
        ]);

        $supplier = Supplier::findOrFail($id);
        $supplier->approval_status = $validated['approval_status'] ?? null;
        $dirty = $supplier->getDirty();
        $original = $supplier->getOriginal();
        $supplier->save();
        $this->logSupplierEdit($supplier, 'approval', $dirty, $original);

        return response()->json([
            'success' => true,
            'approval_status' => $supplier->approval_status,
        ]);
    }

    /** Manual status of a supplier (only suppliers of Type "Supplier"; never changed automatically). */
    public const SUPPLIER_STATUSES = ['Active', 'On Hold', 'Inactive', 'Blacklisted'];

    public function updateSupplierStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:' . implode(',', self::SUPPLIER_STATUSES)],
        ]);

        $supplier = Supplier::findOrFail($id);
        if (strcasecmp(trim((string) $supplier->type), 'Supplier') !== 0) {
            return response()->json(['success' => false, 'message' => 'Status can only be set for suppliers (Type = Supplier).'], 422);
        }
        $supplier->status = ($validated['status'] ?? '') !== '' ? $validated['status'] : null;
        $dirty = $supplier->getDirty();
        $original = $supplier->getOriginal();
        $supplier->save();
        $this->logSupplierEdit($supplier, 'updated', $dirty, $original);

        return response()->json(['success' => true, 'status' => $supplier->status]);
    }

    /** Short reference on a forwarder (Type = Forwarders). Shown next to that name in the forwarder options. */
    public function updateSupplierReference(Request $request, $id)
    {
        if (! Schema::hasColumn('suppliers', 'reference')) {
            return response()->json(['success' => false, 'message' => 'Reference is not set up yet — run: php artisan migrate'], 500);
        }

        $validated = $request->validate([
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $supplier = Supplier::findOrFail($id);
        if (strcasecmp(trim((string) $supplier->type), 'Forwarders') !== 0) {
            return response()->json(['success' => false, 'message' => 'Reference can only be set for forwarders (Type = Forwarders).'], 422);
        }
        $supplier->reference = trim((string) ($validated['reference'] ?? '')) !== '' ? trim((string) $validated['reference']) : null;
        $dirty = $supplier->getDirty();
        $original = $supplier->getOriginal();
        $supplier->save();
        $this->logSupplierEdit($supplier, 'updated', $dirty, $original);

        return response()->json(['success' => true, 'reference' => $supplier->reference]);
    }

    function deleteSupplier($id)
    {
        $supplier = Supplier::findOrFail($id);
        if ($supplier->delete()) {
            $this->logSupplierEdit($supplier, 'deleted', [], []);
            Session::flash('flash_message', 'Supplier successfully deleted…');
        } else {
            Session::flash('flash_message', 'Something went wrong.');
        }
        return redirect()->back();
    }

    public function bulkImport(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|mimes:xlsx,xls,csv,txt|max:2048',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            $file = $request->file('file');
            $spreadsheet = IOFactory::load($file);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            $header = array_map('strtolower', $rows[0]); // lowercased headers for consistency

            foreach (array_slice($rows, 1) as $row) {
                $data = array_combine($header, $row);

                if (empty($data['name'])) continue; // skip empty rows

                Supplier::create([
                    'type'          => $data['type'] ?? '',
                    'category_id'   => $data['category_id'] ?? null,
                    'name'          => $data['name'] ?? '',
                    'company'       => $data['company'] ?? '',
                    'alias'         => $data['alias'] ?? '',
                    'sku'           => $data['sku'] ?? '',
                    'parent'        => $data['parent'] ?? '',
                    'country_code'  => $data['country_code'] ?? '',
                    'phone'         => $data['phone'] ?? '',
                    'city'          => $data['city'] ?? '',
                    'zone'          => $data['zone'] ?? '',
                    'email'         => $data['email'] ?? '',
                    'whatsapp'      => $this->normalizeWhatsapp($data['whatsapp'] ?? null) ?? '',
                    'wechat'        => $this->normalizeWechat($data['wechat'] ?? null) ?? '',
                    'alibaba'       => $data['alibaba'] ?? '',
                    'link_1688'     => $data['link_1688'] ?? $data['1688'] ?? '',
                    'qq'            => $data['qq'] ?? '',
                    'others'        => $data['others'] ?? '',
                    'address'       => $data['address'] ?? '',
                    'bank_details'  => $data['bank_details'] ?? '',
                ]);
            }

            return redirect()->back()->with('flash_message', 'Suppliers imported successfully.');
        } catch (\Throwable $e) {
            return redirect()->back()->withErrors(['file' => 'Invalid file format or structure.'])->withInput();
        }
    }

    //rating 
    public function storeRating(Request $request)
    {
        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'evaluation_date' => 'required|date',
            'rating_id' => 'nullable|integer|exists:supplier_ratings,id',
        ]);

        $criteriaRows = $request->input('criteria', []);
        if (! is_array($criteriaRows)) {
            $criteriaRows = [];
        }

        $criteria = [];
        $weightedPoints = 0.0;
        $weightSumFilled = 0.0;
        foreach ($criteriaRows as $c) {
            if (! is_array($c)) {
                continue;
            }
            $label = isset($c['label']) ? (string) $c['label'] : '';
            $weight = isset($c['weight']) ? (float) $c['weight'] : 0;
            $raw = $c['score'] ?? null;
            if ($raw === '' || $raw === null) {
                $criteria[] = ['label' => $label, 'weight' => $weight, 'score' => null];
                continue;
            }
            if (! is_numeric($raw)) {
                return redirect()->back()->withErrors(['criteria' => 'Each score must be a number between 0 and 10, or left blank.'])->withInput();
            }
            $score = (float) $raw;
            if ($score < 0 || $score > 10) {
                return redirect()->back()->withErrors(['criteria' => 'Scores must be between 0 and 10.'])->withInput();
            }
            $weightedPoints += $score * ($weight / 10);
            $weightSumFilled += $weight;
            $criteria[] = ['label' => $label, 'weight' => $weight, 'score' => $score];
        }

        $hasAnyScore = $weightSumFilled > 0;
        // Percentage 0–100 using only filled rows: 100 * sum(score*weight/10) / sum(weight_filled)
        $finalScore = $hasAnyScore
            ? round(100 * $weightedPoints / $weightSumFilled, 2)
            : null;

        $ratingId = $validated['rating_id'] ?? null;
        if ($ratingId) {
            $rating = SupplierRating::query()
                ->where('id', $ratingId)
                ->where('supplier_id', $validated['supplier_id'])
                ->firstOrFail();
            $rating->update([
                'evaluation_date' => $validated['evaluation_date'],
                'criteria' => $criteria,
                'final_score' => $finalScore,
            ]);
            $message = 'Supplier rating updated successfully.';
        } else {
            SupplierRating::create([
                'supplier_id' => $validated['supplier_id'],
                'evaluation_date' => $validated['evaluation_date'],
                'criteria' => $criteria,
                'final_score' => $finalScore,
            ]);
            $message = 'Supplier rating saved successfully!';
        }

        return redirect()->back()->with('flash_message', $message);
    }

}
