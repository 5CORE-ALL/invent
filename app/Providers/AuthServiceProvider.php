<?php

namespace App\Providers;

use App\Models\ResourceMaster;
use App\Models\User;
use App\Policies\ResourceMasterPolicy;
use App\Support\SocialMediaAccess;
use App\Support\SuperAdminAccess;
use App\Support\TeamManagementAccess;
use App\Support\UserSettingsAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        \App\Models\Task::class => \App\Policies\TaskPolicy::class,
        ResourceMaster::class => ResourceMasterPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        Gate::before(function (User $user, string $ability, array $arguments = []) {
            // Editing / deleting a task is limited to its assignor (or the president),
            // so super-admins must go through TaskPolicy for those abilities.
            if (($arguments[0] ?? null) instanceof \App\Models\Task
                && in_array($ability, ['update', 'updateLinks', 'delete', 'forceDelete', 'bulkUpdate'], true)) {
                return null;
            }

            if (SuperAdminAccess::is($user)) {
                return true;
            }
        });

        Gate::define('resources-master.manage', function (User $user): bool {
            $emails = array_map('strtolower', config('resources_master.manager_emails', []));

            return in_array(strtolower((string) $user->email), $emails, true);
        });

        Gate::define('resources-master.force-delete', function (User $user): bool {
            $emails = array_map('strtolower', config('resources_master.force_delete_emails', []));

            return in_array(strtolower((string) $user->email), $emails, true);
        });

        Gate::define('payroll.manage', function (User $user): bool {
            $emails = array_map('strtolower', config('payroll.manager_emails', []));

            return in_array(strtolower((string) $user->email), $emails, true);
        });

        Gate::define('payroll.sheet-admin', function (User $user): bool {
            $emails = array_map('strtolower', config('payroll.sheet_admin_emails', []));

            return in_array(strtolower((string) $user->email), $emails, true);
        });

        Gate::define('team.management.view', function (User $user) {
            return TeamManagementAccess::canView($user)
                ? true
                : \Illuminate\Auth\Access\Response::deny('Not Authorised');
        });

        Gate::define('team.management.view-salary', function (User $user): bool {
            return TeamManagementAccess::canViewSalary($user);
        });

        Gate::define('team.management.edit', function (User $user): bool {
            return TeamManagementAccess::canEdit($user);
        });

        Gate::define('user.settings.manage', function (User $user): bool {
            return UserSettingsAccess::canManage($user);
        });

        Gate::define('social_media.view', fn (User $user): bool => SocialMediaAccess::canView($user));
        Gate::define('social_media.analytics', fn (User $user): bool => SocialMediaAccess::canView($user));
        Gate::define('social_media.publish', fn (User $user): bool => SocialMediaAccess::canPublish($user));
        Gate::define('social_media.manage', fn (User $user): bool => SocialMediaAccess::canManage($user));
        Gate::define('social_media.connect', fn (User $user): bool => SocialMediaAccess::canManage($user));
        Gate::define('social_media.sync', fn (User $user): bool => SocialMediaAccess::canManage($user));
        Gate::define('social_media.targets', fn (User $user): bool => SocialMediaAccess::canManage($user));
        Gate::define('social_media.reports', fn (User $user): bool => SocialMediaAccess::canManage($user));
    }
}
