<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Supplier;
use App\Models\SupplierBankAccount;
use App\Models\SupplierEditHistory;
use App\Models\SupplierFormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Copies the answers of a submitted "Supplier Information Form" / "Bank Account Form" into the supplier's own record
 * (and bank account), and writes an entry in the supplier's edit history.
 * Only answers that were actually filled in are applied — blank answers never erase existing data.
 */
class SupplierFormApplier
{
    private const TEXT_FIELDS = [
        'company_name' => 'company',
        'contact_person' => 'name',
        'email' => 'email',
        'country_code' => 'country_code',
        'phone' => 'phone',
        'website' => 'website',
        'address' => 'address',
        'main_products' => 'parent',
        'qq' => 'qq',
        'alibaba' => 'alibaba',
        'link_1688' => 'link_1688',
        'city' => 'city',
        'zone' => 'zone',
        'others' => 'others',
        'bank_details' => 'bank_details',
    ];

    private const LABELS = [
        'type' => 'Type', 'category_id' => 'Category (Main Items)', 'name' => 'Contact', 'company' => 'Company',
        'parent' => 'Product / Parent', 'country_code' => 'Prefix', 'phone' => 'Phone', 'city' => 'City', 'zone' => 'Zone',
        'email' => 'Email', 'whatsapp' => 'WhatsApp', 'wechat' => 'WeChat', 'alibaba' => 'Alibaba', 'link_1688' => '1688',
        'qq' => 'QQ', 'website' => 'Website', 'others' => 'Others', 'address' => 'Address', 'bank_details' => 'Bank details',
        'photo' => 'Picture',
    ];

    /**
     * @return array<int, string>|null  labels of what changed, or null when this form can't be applied
     */
    public static function apply(SupplierFormRequest $req, string $actor = 'Supplier (via form)'): ?array
    {
        if (! in_array($req->form_key, ['profile', 'bank'], true) || ! $req->submitted_at || ! $req->supplier_id || ! is_array($req->data)) {
            return null;
        }
        $supplier = Supplier::whereNull('deleted_at')->find($req->supplier_id);
        if (! $supplier) {
            return null;
        }

        $a = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $req->data);
        $filled = fn (string $k) => isset($a[$k]) && $a[$k] !== '' && $a[$k] !== null;
        $original = $supplier->getOriginal();

        foreach (self::TEXT_FIELDS as $answer => $column) {
            if ($filled($answer)) {
                $supplier->{$column} = (string) $a[$answer];
            }
        }
        if ($filled('whatsapp') && ($d = preg_replace('/\D/', '', (string) $a['whatsapp'])) !== '') {
            $supplier->whatsapp = '+' . $d;
        }
        if ($filled('wechat')) {
            $supplier->wechat = self::wechat((string) $a['wechat']);
        }
        if ($filled('type') && in_array($a['type'], ['Supplier', 'Forwarders', 'Photographer'], true)) {
            $supplier->type = $a['type'];
        }
        if ($filled('category')) {
            $wanted = array_filter(array_map(fn ($n) => mb_strtolower(trim($n)), explode(',', (string) $a['category'])));
            if ($wanted) {
                $ids = Category::all(['id', 'name'])
                    ->filter(fn ($c) => in_array(mb_strtolower(trim((string) $c->name)), $wanted, true))
                    ->pluck('id')->all();
                if ($ids) {
                    sort($ids);
                    $current = array_filter(array_map('intval', explode(',', (string) $supplier->category_id)));
                    sort($current);
                    if ($current !== $ids) {
                        $supplier->category_id = implode(',', $ids);
                    }
                }
            }
        }
        if ($filled('photo') && Schema::hasColumn('suppliers', 'photo')) {
            $src = public_path((string) $a['photo']);
            if (is_file($src) && str_starts_with((string) $a['photo'], 'uploads/supplier-forms/')) {
                $dir = public_path('uploads/suppliers');
                if (! is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                $name = 'supplier_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . pathinfo($src, PATHINFO_EXTENSION);
                if (@copy($src, $dir . '/' . $name)) {
                    if ($supplier->photo && basename($supplier->photo) === $supplier->photo && is_file($dir . '/' . $supplier->photo)) {
                        @unlink($dir . '/' . $supplier->photo);
                    }
                    $supplier->photo = $name;
                } else {
                    Log::warning('Supplier form picture could not be copied to ' . $dir . ' (check the folder owner / write permission): ' . $src);
                }
            }
        }

        $dirty = $supplier->getDirty();
        $changes = [];
        $categoryNames = Category::pluck('name', 'id')->all();
        foreach (self::LABELS as $field => $label) {
            if (! array_key_exists($field, $dirty)) {
                continue;
            }
            $old = self::show($field, $original[$field] ?? null, $categoryNames);
            $new = self::show($field, $dirty[$field], $categoryNames);
            if ($old !== $new) {
                $changes[] = ['field' => $field, 'label' => $label, 'old' => $old, 'new' => $new];
            }
        }
        if ($dirty) {
            $supplier->save();
        }

        // bank account: update the latest one (or create the first one)
        $bankChange = self::applyBank($supplier, $a);
        if ($bankChange) {
            $changes[] = $bankChange;
        }

        // additional bank accounts ("+ Add another bank account" on the form): each becomes its own bank account
        foreach ((array) ($a['extra_banks'] ?? []) as $extra) {
            if ($c = self::addExtraBank($supplier, (array) $extra)) {
                $changes[] = $c;
            }
        }

        if ($changes) {
            try {
                if (Schema::hasTable('supplier_edit_histories')) {
                    SupplierEditHistory::create([
                        'supplier_id' => $supplier->id,
                        'user_id' => null,
                        'user_name' => $actor,
                        'action' => 'updated',
                        'changes' => $changes,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Supplier form history could not be saved: ' . $e->getMessage());
            }
        }

        if (Schema::hasColumn('supplier_form_requests', 'applied_at')) {
            $req->forceFill(['applied_at' => now()])->save();
        }

        return array_map(fn ($c) => $c['label'], $changes);
    }

    /** @param array<string, mixed> $a */
    private static function applyBank(Supplier $supplier, array $a): ?array
    {
        if (! Schema::hasTable('supplier_bank_accounts')) {
            return null;
        }
        $map = [
            'company_name' => $a['bank_account_name'] ?? null,
            'account_number' => $a['bank_account_number'] ?? null,
            'swift' => $a['swift_code'] ?? null,
            'address' => $a['bank_address'] ?? null,
            'nick_name' => $a['bank_name'] ?? null,
            'currency' => in_array($a['currency'] ?? null, ['USD', 'RMB'], true) ? $a['currency'] : null,
            'zelle' => Schema::hasColumn('supplier_bank_accounts', 'zelle') ? ($a['zelle'] ?? null) : null,
            'country' => $a['bank_country'] ?? null,
            'beneficiary_address' => Schema::hasColumn('supplier_bank_accounts', 'beneficiary_address') ? ($a['beneficiary_address'] ?? null) : null,
        ];
        $map = array_filter($map, fn ($v) => $v !== null && trim((string) $v) !== '');
        if (! $map) {
            return null;
        }

        $bank = SupplierBankAccount::where('supplier_id', $supplier->id)->orderByDesc('id')->first();
        if ($bank) {
            // the form shows address / city / province / country joined into one line — don't split it up if untouched
            if (isset($map['address'])) {
                $joined = implode(', ', array_filter(array_map('trim', [
                    (string) $bank->address, (string) $bank->address_2, (string) $bank->city, (string) $bank->province,
                ])));
                if (trim((string) $map['address']) === $joined) {
                    unset($map['address']);
                }
            }
            foreach ($map as $col => $v) {
                if (trim((string) $bank->{$col}) === trim((string) $v)) {
                    unset($map[$col]);
                }
            }
            if (! $map) {
                return null;
            }
            $bank->forceFill($map)->save();
            $verb = 'updated';
        } else {
            SupplierBankAccount::create(array_merge([
                'supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name,
            ], $map));
            $verb = 'added';
        }

        return ['field' => 'bank_account', 'label' => 'Bank account', 'old' => '', 'new' => 'Bank account ' . $verb . ' from the form (' . implode(', ', array_keys($map)) . ')'];
    }

    /** @param array<string, mixed> $x */
    private static function addExtraBank(Supplier $supplier, array $x): ?array
    {
        if (! Schema::hasTable('supplier_bank_accounts')) {
            return null;
        }
        $map = [
            'company_name' => $x['bank_account_name'] ?? null,
            'account_number' => $x['bank_account_number'] ?? null,
            'swift' => $x['swift_code'] ?? null,
            'address' => $x['bank_address'] ?? null,
            'nick_name' => $x['bank_name'] ?? null,
            'country' => $x['bank_country'] ?? null,
            'currency' => in_array($x['currency'] ?? null, ['USD', 'RMB'], true) ? $x['currency'] : null,
        ];
        foreach (['zelle', 'beneficiary_address'] as $col) {
            if (Schema::hasColumn('supplier_bank_accounts', $col)) {
                $map[$col] = $x[$col === 'zelle' ? 'zelle' : 'beneficiary_address'] ?? null;
            }
        }
        $map = array_filter($map, fn ($v) => $v !== null && trim((string) $v) !== '');
        if (! $map) {
            return null;
        }
        // don't add the same account twice (same account number already saved for this supplier)
        if (isset($map['account_number']) && SupplierBankAccount::where('supplier_id', $supplier->id)
            ->where('account_number', $map['account_number'])->exists()) {
            return null;
        }
        SupplierBankAccount::create(array_merge(['supplier_id' => $supplier->id, 'supplier_name' => $supplier->name], $map));

        return ['field' => 'bank_account', 'label' => 'Bank account', 'old' => '', 'new' => 'Additional bank account added from the form (' . ($map['nick_name'] ?? $map['account_number'] ?? $map['company_name'] ?? 'new') . ')'];
    }

    private static function show(string $field, $value, array $categoryNames): string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return '';
        }
        if ($field === 'category_id') {
            return collect(explode(',', $v))->map(fn ($id) => $categoryNames[(int) trim($id)] ?? trim($id))->filter()->implode(', ');
        }

        return mb_strlen($v) > 600 ? mb_substr($v, 0, 600) . '…' : $v;
    }

    private static function wechat(string $v): string
    {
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
}
