<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;

/**
 * Daily chatbot reminder for the "Done" column of the Task Summary page:
 * a member with more than DONE_LIMIT tasks in Done gets reminded to check them and clear them out.
 */
final class UserDoneNudge
{
    /** Remind when the Done count is over this number. */
    public const DONE_LIMIT = 5;

    /**
     * @return list<string>
     */
    public static function messages(): array
    {
        return [
            'Done tasks stay on your list until they are checked and deleted. Clear them today.',
            'A long Done list slows your task summary. Check the finished tasks and delete them.',
            'Finished work only counts once it is closed out. Go through your Done tasks and clear them.',
        ];
    }

    /** Tasks assigned to the user (as an assignee) with status Done: the "Done" column of /task-summary. */
    public static function countForUser(?User $user): int
    {
        if (! $user) {
            return 0;
        }

        $email = strtolower(trim((string) $user->email));
        if ($email === '') {
            return 0;
        }

        return (int) Task::query()
            ->where('status', 'Done')
            ->where(function ($q) use ($email) {
                $q->whereRaw('LOWER(TRIM(assign_to)) = ?', [$email])
                    ->orWhereRaw('LOWER(assign_to) LIKE ?', [$email.',%'])
                    ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email])
                    ->orWhereRaw('LOWER(assign_to) LIKE ?', ['%,'.$email.',%']);
            })
            ->count();
    }

    public static function shouldRemind(int $count): bool
    {
        return $count > self::DONE_LIMIT;
    }
}
