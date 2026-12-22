<?php

namespace App\Support;

use App\Models\User;

/**
 * Who may open /tasks/summary: these accounts see the whole page; everyone else may only open
 * their own summary (?user_id=<own id>).
 */
class TaskSummaryAccess
{
    private const EMAILS = [
        'president@5core.com',
        'software5@5core.com',
    ];

    public static function allows(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user !== null && in_array(strtolower(trim((string) $user->email)), self::EMAILS, true);
    }

    /** The summary link for this user: the whole page, or only their own row. */
    public static function urlFor(User $user): string
    {
        return route('tasks.summary', self::allows($user) ? [] : ['user_id' => $user->id]);
    }
}
