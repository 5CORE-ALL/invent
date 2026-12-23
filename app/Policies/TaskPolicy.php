<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Support\AttendanceAccess;
use App\Support\BotTasks;
use App\Support\SuperAdminAccess;
use App\Support\TaskBusinessTime;
use Illuminate\Auth\Access\Response;

class TaskPolicy
{
    /**
     * Known login emails for full task access (any action on any task).
     * Permission is always checked against the logged-in email — never the display name.
     */
    private const FULL_ACCESS_EMAILS = [
        'president@5core.com',          // Amarjit Singh
        'presiden@5core.com',           // Known typo login used by President
        'sr.manager@5core.com',         // Jasmine
        'inventory@5core.com',          // Ritu
        'ritu.kaur013@gmail.com',       // Ritu
        'sjoy7486@gmail.com',           // Joy (SJOY)
        'sourcing@5core.com',           // Joy Huang
        'ineetkalra@5core.com',         // Ineet / Innet
        'priyanka@5core.com',           // Priyanka
        'priyankakalra@5core.com',      // Priyanka Kalra
        'software5@5core.com',          // Shobha
        'mgr-operations@5core.com',     // Hritiksha
        'mgr-content@5core.com',        // Srimanta
        'support@5core.com',            // Jisan
        'mgr-advertisement@5core.com',  // Nishtha
        'hr@5core.com',                 // HR
    ];

    /**
     * Users.name tokens used only to look up extra emails from the users table
     * (in case a login email changed). Not used to grant access by display name.
     */
    private const FULL_ACCESS_NAME_NEEDLES = [
        'jasmine',
        'ritu',
        'joy',
        'sjoy',
        'ineet',
        'innet',
        'priyanka',
        'amarjit',
        'president',
        'shobha',
    ];

    /** @var list<string>|null */
    private static ?array $fullAccessEmailCache = null;

    public static function resetFullAccessEmailCache(): void
    {
        self::$fullAccessEmailCache = null;
    }

    /**
     * The only logins that may edit or delete a task they did not assign
     * (regular tasks and automated task templates). Everyone else, including
     * admins, super-admins and the full-access seniors, can edit/delete only
     * tasks where they are the assignor.
     *
     * @var list<string>
     */
    private const PRESIDENT_EMAILS = [
        'president@5core.com',
        'presiden@5core.com',       // Known typo login used by President
        'software5@5core.com',      // Shobha — same edit/delete-anyone-task access as the President
    ];

    /**
     * Logins that may DELETE tasks assigned by someone else (regular, corrective-action and automated
     * templates) but get none of the president's other rights: they still cannot edit another
     * assignor's task, change an assignor, or bulk-update.
     *
     * @var list<string>
     */
    private const DELETE_ANY_TASK_EMAILS = [
        'inventory@5core.com',      // Ritu (users table login)
        'ritu.kaur013@gmail.com',   // Ritu (alternate login)
    ];

    public static function userIsDeleteAnyTaskUser(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));

        return $email !== '' && in_array($email, self::DELETE_ANY_TASK_EMAILS, true);
    }

    /**
     * Logins that may EDIT any automated task template (automate_tasks), not only the ones they assigned.
     * Edit only: they still cannot delete someone else's template, and get none of the president's other task rights.
     *
     * @var list<string>
     */
    private const AUTOMATED_TASK_EDITOR_EMAILS = [
        'pricing1@5core.com', // Tannistha
    ];

    /**
     * Full access to /tasks/automated: see every template, create, edit and delete any of them (and their checklists).
     * Checked against the login email only.
     *
     * @var list<string>
     */
    private const AUTOMATED_TASK_ADMIN_EMAILS = [
        'president@5core.com',
        'software5@5core.com',
        'tech-support@5core.com',
    ];

    public static function userIsAutomatedTaskAdmin(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));

        return $email !== '' && in_array($email, self::AUTOMATED_TASK_ADMIN_EMAILS, true);
    }

    public static function userIsAutomatedTaskEditor(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));

        return $email !== '' && in_array($email, self::AUTOMATED_TASK_EDITOR_EMAILS, true);
    }

    public static function userIsPresident(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));

        return $email !== '' && in_array($email, self::PRESIDENT_EMAILS, true);
    }

    /**
     * Directors: org level Director (same definition as attendance / Task Summary), by org level,
     * role, or a designation containing the word "director". Delete only, no edit rights.
     */
    public static function userIsDirector(?User $user): bool
    {
        return $user !== null && AttendanceAccess::isDirector($user);
    }

    /**
     * May delete tasks assigned by someone else: the president, every Director, and Ritu
     * (delete only, no edit).
     */
    public static function userCanDeleteAnyTask(?User $user): bool
    {
        return self::userIsPresident($user)
            || self::userIsDirector($user)
            || self::userIsDeleteAnyTaskUser($user);
    }

    public static function userCanEditAnyTask(?User $user): bool
    {
        return self::userIsPresident($user);
    }

    /**
     * Full edit of a regular task: the assignor, or the president.
     */
    public static function userCanEditTask(User $user, Task $task): bool
    {
        return self::userIsPresident($user)
            || self::userIsAssignor($user, $task->assignor)
            || (BotTasks::canManage($user) && BotTasks::isBotTask($task));
    }

    public static function userCanDeleteCorrectiveTasks(?User $user): bool
    {
        return self::userCanDeleteAnyTask($user);
    }

    /**
     * May pick a different assignor when CREATING a task.
     * President only — everyone else is always the assignor of what they create.
     */
    public static function userCanChangeTaskAssignor(?User $user): bool
    {
        return self::userIsPresident($user);
    }

    /**
     * May hand an EXISTING task over to a different assignor: whoever can fully
     * edit it (its current assignor, or the president).
     */
    public static function userCanReassignTaskAssignor(?User $user, Task $task): bool
    {
        return $user !== null && self::userCanEditTask($user, $task);
    }

    public static function taskIsCorrectiveAction(Task $task): bool
    {
        return (bool) ($task->is_corrective_action ?? false);
    }

    public static function userCanAccessTaskMaintenanceTools(?User $user): bool
    {
        return $user !== null && self::userHasFullTaskAccess($user);
    }

    /**
     * Check if user is admin
     */
    private function isAdmin(User $user): bool
    {
        return SuperAdminAccess::is($user) || strtolower($user->role ?? '') === 'admin';
    }

    /**
     * assign_to may be a single email or comma-separated emails (shared task).
     */
    private function userIsAssignee(User $user, Task $task): bool
    {
        return self::userIsListedAssignee($user, $task->assign_to ?? null);
    }

    /**
     * assign_to may be a single email or comma-separated emails (shared task).
     */
    public static function userIsListedAssignee(User $user, mixed $assignTo): bool
    {
        $assignTo = trim((string) $assignTo);
        if ($assignTo === '') {
            return false;
        }
        $needle = strtolower(trim((string) ($user->email ?? '')));
        if ($needle === '') {
            return false;
        }
        foreach (array_map('trim', explode(',', $assignTo)) as $part) {
            if ($part !== '' && strtolower($part) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Admin, super-admin, or a user with full task access may see and edit every automated template.
     */
    public static function userHasAutomatedTaskAdminAccess(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return SuperAdminAccess::isTaskAdmin($user)
            || self::userHasFullTaskAccess($user)
            || self::userIsAutomatedTaskAdmin($user);
    }

    /**
     * View an automate_tasks row for SOP / checklist / update-form work.
     * The Automated Tasks list itself shows every template so any user can edit links.
     * Admins and full-access users see all; everyone else sees templates they assigned
     * or that are assigned to them for those other actions.
     */
    public static function userCanViewAutomatedTask(User $user, object $task): bool
    {
        if (self::userHasAutomatedTaskAdminAccess($user)) {
            return true;
        }

        if (self::userIsAssignor($user, $task->assignor ?? null)) {
            return true;
        }

        return self::userIsListedAssignee($user, $task->assign_to ?? null);
    }

    /**
     * Edit an automate_tasks row. Assignees may view a template but not change it.
     */
    public static function userCanModifyAutomatedTask(User $user, object $task): bool
    {
        if (self::userIsPresident($user) || self::userIsAutomatedTaskEditor($user) || self::userIsAutomatedTaskAdmin($user)) {
            return true;
        }

        return self::userIsAssignor($user, $task->assignor ?? null);
    }

    /**
     * Delete an automate_tasks row: the assignor, or the president.
     */
    public static function userCanDeleteAutomatedTask(User $user, object $task): bool
    {
        if (self::userCanDeleteAnyTask($user) || self::userIsAutomatedTaskAdmin($user)) {
            return true;
        }

        return self::userIsAssignor($user, $task->assignor ?? null);
    }

    /**
     * Older task rows store assignor as a display name; newer rows store an email.
     * Match either, case-insensitive, including first-name-only stored values
     * (e.g. assignor "Amarjit" vs users.name "Amarjit Singh").
     */
    public static function userIsAssignor(User $user, mixed $assignor): bool
    {
        $assignor = strtolower(trim((string) $assignor));
        if ($assignor === '') {
            return false;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));
        if ($email !== '' && $assignor === $email) {
            return true;
        }

        $name = strtolower(trim((string) ($user->name ?? '')));
        if ($name === '') {
            return false;
        }
        if ($assignor === $name) {
            return true;
        }

        $nameFirst = strtolower(trim((string) (preg_split('/\s+/', $name, 2)[0] ?? '')));

        return $nameFirst !== '' && ! str_contains($assignor, ' ') && $assignor === $nameFirst;
    }

    /**
     * Look up the user recorded as assignor (email or name on older rows).
     *
     * @param  iterable<int, User>|null  $users
     */
    public static function findUserForAssignorValue(?string $assignor, $users = null): ?User
    {
        $value = trim((string) $assignor);
        if ($value === '') {
            return null;
        }

        $pool = $users ?? User::query()->get(['id', 'name', 'email', 'avatar', 'designation']);
        foreach ($pool as $candidate) {
            if ($candidate instanceof User && self::userIsAssignor($candidate, $value)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Server-side twin of the /tasks page "Missed" rule (taskCountsAsMissed in tasks/index):
     * status Missed, the is_missed flag, a weekly/monthly automated task past its window,
     * or any other task whose TID day has already passed. Done / Archived are never missed.
     */
    public static function taskIsMissed(Task $task): bool
    {
        $status = trim((string) ($task->status ?? ''));
        if ($status === 'Done' || $status === 'Archived') {
            return false;
        }
        if ($status === 'Missed' || ! empty($task->is_missed)) {
            return true;
        }

        try {
            $isAuto = ! empty($task->is_automate_task);
            if ($isAuto && TaskBusinessTime::isWeeklyOrMonthly((string) ($task->schedule_type ?? ''))) {
                $assignees = array_values(array_filter(array_map(
                    fn ($e) => strtolower(trim($e)),
                    explode(',', (string) ($task->assign_to ?? ''))
                )));

                return TaskBusinessTime::isOverdueByTiming(
                    $task->start_date,
                    $task->created_at,
                    $task->schedule_type,
                    true,
                    $task->group ?? null,
                    $assignees
                );
            }

            $tid = TaskBusinessTime::businessDateFromStart($task->start_date);

            return $tid !== null && TaskBusinessTime::today()->toDateString() > $tid;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Single source of truth for delete (row + bulk).
     * president@5core.com can delete any task (including CA and missed).
     * The assignee can delete a corrective-action task assigned to them.
     * Everyone else can delete only their own non-CA tasks.
     * Missed tasks follow the same delete rules as other tasks.
     */
    public static function userCanDeleteTask(User $user, Task $task): bool
    {
        if (self::userCanDeleteAnyTask($user)) {
            return true;
        }

        if (self::taskIsCorrectiveAction($task)) {
            return self::userIsListedAssignee($user, $task->assign_to ?? null);
        }

        return self::userIsAssignor($user, $task->assignor)
            || (BotTasks::canManage($user) && BotTasks::isBotTask($task));
    }

    /**
     * Auto-deleted missed rows on /tasks live in deleted_tasks. Same delete rules as a live task.
     */
    public static function userCanDeleteDeletedTask(User $user, \App\Models\DeletedTask $task): bool
    {
        if (self::userCanDeleteAnyTask($user)) {
            return true;
        }

        $corrective = ! empty($task->is_corrective_action);
        if ($corrective) {
            return self::userIsListedAssignee($user, $task->assign_to ?? null);
        }

        return self::userIsAssignor($user, $task->assignor);
    }

    /**
     * Full task access: any action on any task. Checked by login email only.
     * Extra emails are pulled from users.name (Jasmine, Ritu, Joy, Ineet, Priyanka, Amarjit, Shobha).
     */
    public static function userHasFullTaskAccess(User $user): bool
    {
        return SuperAdminAccess::is($user) || self::userHasSpecialTaskPermission($user);
    }

    /**
     * @return list<string>
     */
    public static function fullAccessEmails(): array
    {
        if (self::$fullAccessEmailCache !== null) {
            return self::$fullAccessEmailCache;
        }

        $emails = [];
        foreach (self::FULL_ACCESS_EMAILS as $email) {
            $email = strtolower(trim($email));
            if ($email !== '') {
                $emails[$email] = $email;
            }
        }

        try {
            $users = User::query()
                ->select(['name', 'email'])
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->get();
            foreach ($users as $candidate) {
                if (! self::userNameMatchesFullAccessNeedles((string) ($candidate->name ?? ''))) {
                    continue;
                }
                $candidateEmail = strtolower(trim((string) ($candidate->email ?? '')));
                if ($candidateEmail !== '') {
                    $emails[$candidateEmail] = $candidateEmail;
                }
            }
        } catch (\Throwable $e) {
            // users table unavailable (tests / boot) — hardcoded emails still apply
        }

        self::$fullAccessEmailCache = array_values($emails);

        return self::$fullAccessEmailCache;
    }

    public static function userNameMatchesFullAccessNeedles(string $name): bool
    {
        $name = strtolower(trim($name));
        if ($name === '') {
            return false;
        }

        $tokens = preg_split('/\s+/', $name) ?: [];
        foreach ($tokens as $token) {
            $token = trim((string) $token);
            if ($token !== '' && in_array($token, self::FULL_ACCESS_NAME_NEEDLES, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if the logged-in email is on the full-access list.
     * Display name on the session user is never enough by itself.
     */
    public static function userHasSpecialTaskPermission(User $user): bool
    {
        $email = trim(strtolower((string) ($user->email ?? '')));

        return $email !== '' && in_array($email, self::fullAccessEmails(), true);
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        // All authenticated users can access the task list page
        return true;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Task $task): bool
    {
        if ($this->isAdmin($user) || self::userHasFullTaskAccess($user)) {
            return true;
        }

        // User can view if they are the assignor OR assignee (assignor may be name or email)
        return self::userIsAssignor($user, $task->assignor) || $this->userIsAssignee($user, $task);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        // All authenticated users can create tasks
        return true;
    }

    /**
     * Determine whether the user can update the model.
     *
     * Full edit (title, group, date, assignee, priority, etc): assignor +
     * president override only. Assignees use {@see updateLinks()} to add
     * reference/SOP links so they can deliver and review their own work.
     */
    public function update(User $user, Task $task): bool
    {
        // Only the assignor (name or email) or the president can edit.
        return self::userCanEditTask($user, $task);
    }

    /**
     * Determine whether the user can update only the link/reference fields
     * (l1/l2/training/video/form/report/checklist/pl/process) on a task.
     *
     * Granted to every signed-in user, so anyone can attach reference / proof
     * links to a task. Title, description, group, dates, assignee and priority
     * stay locked for everyone except the assignor / president and must go
     * through {@see update()}.
     */
    public function updateLinks(User $user, Task $task): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update only the status.
     */
    public function updateStatus(User $user, Task $task): bool
    {
        if ($this->isAdmin($user) || self::userHasFullTaskAccess($user)) {
            return true;
        }

        // User can update status if they are assignor OR assignee (assign_to can be comma-separated)
        return self::userIsAssignor($user, $task->assignor) || $this->userIsAssignee($user, $task);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Task $task): bool
    {
        return self::userCanDeleteTask($user, $task);
    }

    /**
     * Determine whether the user can perform bulk operations.
     */
    public function bulkUpdate(User $user): bool
    {
        return self::userIsPresident($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Task $task): bool
    {
        return $this->isAdmin($user) || self::userHasFullTaskAccess($user);
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Task $task): bool
    {
        return self::userCanDeleteTask($user, $task);
    }
}
