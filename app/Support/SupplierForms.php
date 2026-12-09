<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Forms that can be attached to supplier emails. Each form is a list of fields
 * (English label + Chinese label, since most suppliers read Chinese); the public page,
 * the validation and the "Form responses" screen are all generated from this list.
 *
 * Field keys: name, label, zh, type (text|textarea|number|date|email|tel|url|select|file [picture]),
 *             required (bool), options (for select: value => [en, zh]), section (starts a new heading).
 */
class SupplierForms
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'profile' => [
                'title' => 'Supplier Information Form',
                'zh' => '供应商信息表',
                'intro' => 'Please confirm your company and contact details so we always have them correct.',
                'intro_zh' => '请确认贵公司及联系人信息，以便我们保持资料准确。',
                'fields' => [
                    ['section' => ['Company', '公司信息'], 'name' => 'type', 'label' => 'Type', 'zh' => '类型', 'type' => 'select',
                        'options' => ['Supplier' => ['Supplier', '供应商'], 'Forwarders' => ['Forwarder', '货代'], 'Photographer' => ['Photographer', '摄影师']]],
                    ['name' => 'company_name', 'label' => 'Company name', 'zh' => '公司名称', 'type' => 'text', 'required' => true],
                    ['name' => 'contact_person', 'label' => 'Contact', 'zh' => '联系人', 'type' => 'text', 'required' => true],
                    ['name' => 'category', 'label' => 'Category ( Main Items )', 'zh' => '主营类别', 'type' => 'text'],
                    ['name' => 'main_products', 'label' => 'Main products', 'zh' => '主营产品', 'type' => 'textarea'],
                    ['name' => 'photo', 'label' => 'Contact picture', 'zh' => '联系人照片', 'type' => 'file'],

                    ['section' => ['Contact', '联系方式'], 'name' => 'email', 'label' => 'Email', 'zh' => '邮箱', 'type' => 'email', 'required' => true],
                    ['name' => 'country_code', 'label' => 'Prefix', 'zh' => '区号', 'type' => 'text'],
                    ['name' => 'phone', 'label' => 'Phone', 'zh' => '电话', 'type' => 'tel'],
                    ['name' => 'whatsapp', 'label' => 'WhatsApp', 'zh' => 'WhatsApp', 'type' => 'tel'],
                    ['name' => 'wechat', 'label' => 'WeChat ID', 'zh' => '微信号', 'type' => 'text'],
                    ['name' => 'qq', 'label' => 'QQ', 'zh' => 'QQ', 'type' => 'text'],

                    ['section' => ['Online presence', '线上店铺'], 'name' => 'alibaba', 'label' => 'Alibaba profile', 'zh' => '阿里巴巴', 'type' => 'text'],
                    ['name' => 'link_1688', 'label' => '1688', 'zh' => '1688', 'type' => 'text'],
                    ['name' => 'website', 'label' => 'Website', 'zh' => '网址', 'type' => 'text'],

                    ['section' => ['Location & notes', '地址及备注'], 'name' => 'city', 'label' => 'City', 'zh' => '城市', 'type' => 'text'],
                    ['name' => 'zone', 'label' => 'Zone', 'zh' => '区域', 'type' => 'text'],
                    ['name' => 'others', 'label' => 'Others', 'zh' => '其他', 'type' => 'text'],
                    ['name' => 'address', 'label' => 'Address', 'zh' => '地址', 'type' => 'textarea', 'required' => true],
                ],
            ],
            'bank' => [
                'title' => 'Bank Account Form',
                'zh' => '银行账户表',
                'intro' => 'Please confirm your bank account details so our payments reach you correctly.',
                'intro_zh' => '请确认贵公司的银行账户信息，以便我们准确付款。',
                // the bank fields can be repeated for additional accounts ("+ Add another bank account")
                'repeat' => ['key' => 'extra_banks', 'title' => 'Additional bank account', 'zh' => '其他银行账户', 'add' => 'Add another bank account', 'add_zh' => '添加银行账户', 'max' => 5],
                'fields' => [
                    ['section' => ['Bank details', '银行信息'], 'name' => 'bank_account_name', 'label' => 'Beneficiary', 'zh' => '收款人', 'type' => 'text', 'max' => 50],
                    ['name' => 'beneficiary_address', 'label' => 'Beneficiary address', 'zh' => '收款人地址', 'type' => 'textarea', 'max' => 255],
                    ['name' => 'bank_name', 'label' => 'Bank name', 'zh' => '开户银行', 'type' => 'text', 'max' => 50],
                    ['name' => 'bank_account_number', 'label' => 'Account number', 'zh' => '银行账号', 'type' => 'text', 'max' => 50],
                    ['name' => 'swift_code', 'label' => 'SWIFT code', 'zh' => 'SWIFT 代码', 'type' => 'text', 'max' => 50],
                    ['name' => 'currency', 'label' => 'Currency', 'zh' => '币种', 'type' => 'select',
                        'options' => ['USD' => ['USD', '美元'], 'RMB' => ['Yuan', '人民币']]],
                    ['name' => 'zelle', 'label' => 'Zelle', 'zh' => 'Zelle', 'type' => 'text', 'max' => 80],
                    ['name' => 'bank_address', 'label' => 'Bank address', 'zh' => '银行地址', 'type' => 'textarea', 'max' => 255],
                    ['name' => 'bank_country', 'label' => 'Bank country', 'zh' => '银行所在国家', 'type' => 'text', 'max' => 50],
                    ['name' => 'bank_details', 'label' => 'Bank details (other)', 'zh' => '其他银行信息', 'type' => 'textarea', 'no_repeat' => true],
                ],
            ],
            'quotation' => [
                'title' => 'Price Quotation Form',
                'zh' => '报价单',
                'intro' => 'Please share your best price and terms for the item below.',
                'intro_zh' => '请提供以下产品的最优价格及条款。',
                'fields' => [
                    ['section' => ['Product & price', '产品与价格'], 'name' => 'product_name', 'label' => 'Product / item', 'zh' => '产品名称', 'type' => 'text', 'required' => true],
                    ['name' => 'sku', 'label' => 'Item code / SKU', 'zh' => '产品编号', 'type' => 'text'],
                    ['name' => 'unit_price', 'label' => 'Unit price', 'zh' => '单价', 'type' => 'number', 'required' => true],
                    ['name' => 'currency', 'label' => 'Currency', 'zh' => '币种', 'type' => 'select', 'required' => true,
                        'options' => ['USD' => ['USD', '美元'], 'CNY' => ['CNY', '人民币'], 'EUR' => ['EUR', '欧元']]],
                    ['section' => ['Terms', '条款'], 'name' => 'moq', 'label' => 'Minimum order quantity', 'zh' => '最小起订量', 'type' => 'number', 'required' => true],
                    ['name' => 'lead_time_days', 'label' => 'Lead time (days)', 'zh' => '交货期（天）', 'type' => 'number', 'required' => true],
                    ['name' => 'payment_terms', 'label' => 'Payment terms', 'zh' => '付款方式', 'type' => 'select',
                        'options' => [
                            '30% deposit, 70% before shipment' => ['30% deposit, 70% before shipment', '30%定金，发货前付70%'],
                            '100% advance' => ['100% advance', '全额预付'],
                            'After delivery' => ['After delivery', '货到付款'],
                            'Other' => ['Other (write in remarks)', '其他（请在备注中说明）'],
                        ]],
                    ['name' => 'carton_size', 'label' => 'Carton size / packing', 'zh' => '包装 / 箱规', 'type' => 'text'],
                    ['name' => 'validity_date', 'label' => 'Quote valid until', 'zh' => '报价有效期', 'type' => 'date'],
                    ['name' => 'remarks', 'label' => 'Remarks', 'zh' => '备注', 'type' => 'textarea'],
                ],
            ],
            'order_status' => [
                'title' => 'Order Status Update',
                'zh' => '订单进度更新',
                'intro' => 'Please tell us where your order stands.',
                'intro_zh' => '请告知我们订单的最新进度。',
                'fields' => [
                    ['section' => ['Order', '订单'], 'name' => 'order_ref', 'label' => 'Order / PO number', 'zh' => '订单号', 'type' => 'text', 'required' => true],
                    ['name' => 'status', 'label' => 'Current status', 'zh' => '当前状态', 'type' => 'select', 'required' => true,
                        'options' => [
                            'Not started' => ['Not started', '未开始'],
                            'In production' => ['In production', '生产中'],
                            'Ready to ship' => ['Ready to ship', '待发货'],
                            'Shipped' => ['Shipped', '已发货'],
                        ]],
                    ['name' => 'ready_date', 'label' => 'Expected ready date', 'zh' => '预计完成日期', 'type' => 'date'],
                    ['name' => 'tracking_no', 'label' => 'Tracking / B/L number', 'zh' => '运单号', 'type' => 'text'],
                    ['name' => 'remarks', 'label' => 'Remarks', 'zh' => '备注', 'type' => 'textarea'],
                ],
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function get(?string $key): ?array
    {
        $all = self::all();

        return $key !== null && isset($all[$key]) ? $all[$key] : null;
    }

    /** Rules for one field. */
    private static function fieldRules(array $f, bool $required): array
    {
        $r = [$required ? 'required' : 'nullable'];
        switch ($f['type']) {
            case 'number': array_push($r, 'numeric', 'min:0', 'max:999999999'); break;
            case 'date': $r[] = 'date'; break;
            case 'email': array_push($r, 'email', 'max:255'); break;
            case 'url': array_push($r, 'url', 'max:255'); break;
            case 'file': array_push($r, 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'); break;
            case 'textarea': array_push($r, 'string', 'max:' . (int) ($f['max'] ?? 2000)); break;
            case 'select': $r[] = Rule::in(array_map('strval', array_keys($f['options'] ?? []))); break;
            default: array_push($r, 'string', 'max:' . (int) ($f['max'] ?? 255));
        }

        return $r;
    }

    /** Fields that are repeated for each additional entry (e.g. extra bank accounts). @return array<int, array<string, mixed>> */
    public static function repeatFields(array $form): array
    {
        if (empty($form['repeat'])) {
            return [];
        }

        return array_values(array_filter($form['fields'], fn ($f) => empty($f['no_repeat']) && $f['type'] !== 'file'));
    }

    /** Laravel validation rules generated from a form definition. @return array<string, array<int, mixed>> */
    public static function rules(array $form): array
    {
        $rules = [];
        foreach ($form['fields'] as $f) {
            $rules[$f['name']] = self::fieldRules($f, ! empty($f['required']));
        }
        if (! empty($form['repeat'])) {
            $key = $form['repeat']['key'];
            $rules[$key] = ['nullable', 'array', 'max:' . (int) $form['repeat']['max']];
            foreach (self::repeatFields($form) as $f) {
                $rules[$key . '.*.' . $f['name']] = self::fieldRules($f, false);
            }
        }

        return $rules;
    }
}
