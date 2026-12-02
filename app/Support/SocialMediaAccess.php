<?php

namespace App\Support;

use App\Models\User;

class SocialMediaAccess
{
    public static function canView(User $user): bool
    {
        return $user->is5CoreMember() || self::canManage($user);
    }

    /** Post, schedule, reply and moderate comments from Social Studio. */
    public static function canPublish(User $user): bool
    {
        if (self::canManage($user)) {
            return true;
        }
        $emails = array_map('strtolower', config('social_media.publisher_emails', []));

        return in_array(strtolower((string) $user->email), $emails, true);
    }

    public static function canManage(User $user): bool
    {
        if ($user->isDirector()) {
            return true;
        }

        $emails = array_map('strtolower', config('social_media.manager_emails', []));

        return in_array(strtolower((string) $user->email), $emails, true);
    }
}
