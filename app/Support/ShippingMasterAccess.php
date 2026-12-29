<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may change data on /shipping-master (rates, slab rates, label type / qty, charges, verified flag, delete).
 * Everyone else can view the page and read the histories.
 *
 * Allowed: the president, and the users named Shreya, Pankti and Titas (first name of the account, or the part of the
 * e-mail before the @). Edit the lists below to change the group.
 */
class ShippingMasterAccess
{
    public const EDITOR_EMAILS = ['president@5core.com'];

    public const EDITOR_FIRST_NAMES = ['shreya', 'pankti', 'titas'];

    /** Fields of /dim-wt-master/update that are shipping rates or label settings, not dimensions or weights. */
    public const RATE_FIELDS = [
        'ship', 'ship_base', 'ship_bb', 'ship_bb_base', 'tt_ship', 'temu_ship', 'temu_ship_base', 'ebay2_ship',
        'gofo', 'temu_gofo', 'fedex', 'ups', 'usps', 'uni', 'label_qty', 'label_type', 'o_size_charge',
        'pr_charge', 'fba_ship_calculation', 'fba_manual_ship',
    ];

    public static function canEdit(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }
        $email = strtolower(trim((string) ($user->email ?? '')));
        if ($email !== '' && in_array($email, self::EDITOR_EMAILS, true)) {
            return true;
        }
        $first = strtolower(trim((string) (preg_split('/[\s._-]+/', trim((string) ($user->name ?? '')))[0] ?? '')));
        $local = strtolower(trim((string) (preg_split('/[._\-+@]/', $email)[0] ?? '')));

        return ($first !== '' && in_array($first, self::EDITOR_FIRST_NAMES, true))
            || ($local !== '' && in_array($local, self::EDITOR_FIRST_NAMES, true));
    }
}
