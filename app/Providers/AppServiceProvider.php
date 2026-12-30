<?php

namespace App\Providers;

use App\Services\Crm\Contracts\FollowUpServiceInterface;
use App\Services\Crm\Contracts\ShopifyServiceInterface;
use App\Services\Crm\FollowUpService;
use App\Services\Crm\ShopifyService;
use App\Database\MemoizedMySqlBuilder;
use App\Database\MemoizedMySqlConnection;
use Illuminate\Database\Connection;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as ViewInstance;
use App\Cache\ResilientFileStore;
use App\Models\Announcement;
use App\Models\DesignationRrCheckpoint;
use App\Models\DesignationRrItem;
use App\Models\Permission;
use App\Models\UserRrCheckpointProgress;
use App\Models\FbaManualData;
use App\Models\ScopeOfImprovement;
use App\Models\UserIncentive;
use App\Support\ChatWorkspace;
use App\Support\Marketplace\AlibabaEnv;
use App\Support\DarL30Metrics;
use App\Support\TaskBusinessTime;
use App\Observers\FbaManualDataObserver;
use App\Services\Attendance\AttendanceService;
use App\Support\AttendanceMacBuilds;
use App\Support\StoragePathGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->pinScheduleRunClock();

        // Memoize Schema::hasTable()/hasColumn() lookups (each one is a slow
        // information_schema query). Web requests only; CLI keeps stock behaviour.
        MemoizedMySqlBuilder::$enabled = ! $this->app->runningInConsole();
        Connection::resolverFor('mysql', function ($connection, $database, $prefix, $config) {
            return new MemoizedMySqlConnection($connection, $database, $prefix, $config);
        });

        $this->app->singleton(FollowUpServiceInterface::class, FollowUpService::class);
        $this->app->singleton(ShopifyServiceInterface::class, ShopifyService::class);
    }

    /**
     * Cron records the minute it fired. schedule:run often boots past that
     * minute, and Laravel then treats the daily job as not due. Pin the clock
     * for this process only. Child artisan commands do not use schedule:run
     * on argv, so they keep real time.
     */
    protected function pinScheduleRunClock(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $argv = $_SERVER['argv'] ?? [];
        if (! in_array('schedule:run', $argv, true)) {
            return;
        }

        $at = getenv('SCHEDULE_RUN_AT');
        if (! is_string($at) || trim($at) === '') {
            return;
        }

        try {
            \Illuminate\Support\Carbon::setTestNow(
                \Illuminate\Support\Carbon::parse(trim($at), 'Asia/Kolkata')
            );
        } catch (\Throwable) {
            // A bad timestamp must not stop the scheduler.
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // File cache (sidebar badges, ShouldBeUnique locks): optimize:clear can wipe
        // storage/framework/cache/data; recreate before any Cache::put/lock.
        StoragePathGuard::ensure();
        AlibabaEnv::apply();
        $this->registerAcePageComposer();
        View::composer(\App\Support\AnalyticsTopScroll::VIEWS, function (ViewInstance $view) {
            $view->with('analyticsTopScroll', true);
        });

        // Override default "file" driver so missing shard dirs retry instead of 500.
        Cache::extend('file', function ($app, array $config) {
            return Cache::repository(
                (new ResilientFileStore(
                    $app['files'],
                    $config['path'],
                    $config['permission'] ?? null
                ))->setLockDirectory($config['lock_path'] ?? null)
            );
        });

        // Register FbaManualData observer
        FbaManualData::observe(FbaManualDataObserver::class);

        View::composer('*', function ($view) {
            // Only set permissions if not already set by controller
            if (!$view->offsetExists('permissions')) {
                $permissions = [];
                try {
                    if (Auth::check()) {
                        $userRole = Auth::user()->role;
                        $rolePermission = Permission::where('role', $userRole)->first();
                        $permissions = $rolePermission ? $rolePermission->permissions : [];
                        // Add whatever was granted to this person by name (Permissions overview → Grant access).
                        $permissions = \App\Helpers\PermissionHelper::mergeWithGrants(Auth::id(), is_array($permissions) ? $permissions : []);
                    }
                } catch (\Throwable $e) {
                    // Never 500 the layout if file cache dirs are momentarily missing/unwritable.
                    \Illuminate\Support\Facades\Log::warning('Sidebar permissions unavailable', [
                        'error' => $e->getMessage(),
                    ]);
                }
                $view->with('permissions', $permissions);
            }
        });

        View::composer(['layouts.vertical', 'layouts.horizontal'], function (ViewInstance $view) {
            $this->composeLayoutFavicon($view);
            $this->composeAgentUpdate($view);
            $this->composeUserIncentiveBadge($view);
            $this->composeUserDarBadge($view);
            $this->composeUserSoiBadge($view);
            $this->composePostedAnnouncementBadge($view);
            $this->composeUserRrBadge($view);
            $this->composeChatUnread($view);
        });

        $this->app->booted(fn () => $this->registerListingPublishRoutes());
    }

    /**
     * Cached routes from before listing-common POST existed still expose the
     * Shopify GET /{first}/{second} wildcard, which 405s publish preview.
     */
    private function registerListingPublishRoutes(): void
    {
        $hasPost = false;
        foreach (Route::getRoutes() as $route) {
            if (in_array('POST', $route->methods(), true) && $route->uri() === 'listing-common/publish-preview') {
                $hasPost = true;
                break;
            }
        }
        if ($hasPost) {
            return;
        }

        $controller = \App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPublishCommonController::class;
        Route::middleware(['web', 'auth'])->group(function () use ($controller) {
            Route::post('/listing-common/publish-preview', [$controller, 'preview']);
            Route::post('/listing-common/publish', [$controller, 'publish']);
            Route::post('/listing-publish-preview', [$controller, 'preview']);
            Route::post('/listing-publish', [$controller, 'publish']);
        });
    }

    /**
     * Set favicon / apple-touch icon from config/page_icons.php using page $title, then route name.
     */
    private function composeLayoutFavicon(ViewInstance $view): void
    {
        $data = $view->getData();
        if (! empty($data['favicon'] ?? null)) {
            return;
        }

        $payload = $this->resolvePageIconFromConfig($data);
        if ($payload !== null) {
            $view->with($payload);
        }
    }

    /**
     * Logged-in user's own incentive total for the topbar ₹ badge.
     *
     * @var array{topbarIncentiveTotal: float, topbarIncentiveCount: int, topbarIncentiveAlert: bool, topbarIncentiveDaysLeft: int|null, topbarIncentiveCountdown: bool, topbarIncentiveExtendItems: list<array{id: int, title: string, cutoff: string}>}|null
     */
    private ?array $userIncentiveBadge = null;

    private function composeUserIncentiveBadge(ViewInstance $view): void
    {
        if ($this->userIncentiveBadge === null) {
            $total = 0.0;
            $count = 0;
            $alert = false;
            $daysLeft = null;
            $extendItems = [];
            $user = Auth::user();
            if ($user) {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('user_incentives')) {
                        $cols = ['id', 'title', 'amount'];
                        if (\Illuminate\Support\Facades\Schema::hasColumn('user_incentives', 'additional_condition')) {
                            $cols[] = 'additional_condition';
                        }
                        if (\Illuminate\Support\Facades\Schema::hasColumn('user_incentives', 'achieved_at')) {
                            $cols[] = 'achieved_at';
                        }
                        $rows = UserIncentive::query()
                            ->where('user_id', $user->id)
                            ->where('is_active', true)
                            ->orderBy('sort_order')
                            ->orderBy('id')
                            ->get($cols);
                        $count = $rows->count();
                        $total = (float) $rows->sum('amount');
                        $today = TaskBusinessTime::incentiveToday()->startOfDay();
                        foreach ($rows as $row) {
                            if (! empty($row->achieved_at)) {
                                continue;
                            }
                            $raw = trim((string) ($row->additional_condition ?? ''));
                            $iso = '';
                            if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $match)) {
                                $iso = $match[1];
                            }
                            $extendItems[] = [
                                'id' => (int) $row->id,
                                'title' => (string) ($row->title ?? ''),
                                'cutoff' => $iso,
                            ];
                            if ($raw === '') {
                                continue;
                            }
                            try {
                                $cutoff = \Carbon\Carbon::parse($raw)->startOfDay();
                            } catch (\Throwable $e) {
                                continue;
                            }
                            $days = (int) round(($cutoff->getTimestamp() - $today->getTimestamp()) / 86400);
                            if ($daysLeft === null || $days < $daysLeft) {
                                $daysLeft = $days;
                            }
                        }
                        $alert = $daysLeft !== null && $daysLeft <= 1;
                    }
                } catch (\Throwable $e) {
                    $total = 0.0;
                    $count = 0;
                    $alert = false;
                    $daysLeft = null;
                    $extendItems = [];
                }
            }
            $this->userIncentiveBadge = [
                'topbarIncentiveTotal' => $total,
                'topbarIncentiveCount' => $count,
                'topbarIncentiveAlert' => $alert,
                'topbarIncentiveDaysLeft' => $daysLeft,
                'topbarIncentiveCountdown' => $daysLeft !== null && $daysLeft > 1,
                'topbarIncentiveExtendItems' => $extendItems,
            ];
        }

        $view->with($this->userIncentiveBadge);
    }

    /**
     * Logged-in user's own DAR L30 % for the topbar button.
     *
     * @var array{topbarDarPct: int, topbarDarCount: int, topbarDarTarget: int, topbarDarBand: string}|null
     */
    private ?array $userDarBadge = null;

    private function composeUserDarBadge(ViewInstance $view): void
    {
        if ($this->userDarBadge === null) {
            $metrics = [
                'dar_l30_pct' => 0,
                'dar_l30_count' => 0,
                'dar_l30_target' => DarL30Metrics::TARGET,
                'dar_l30_band' => 'low',
            ];
            $user = Auth::user();
            if ($user) {
                try {
                    $metrics = DarL30Metrics::forUserId((int) $user->id);
                } catch (\Throwable $e) {
                    // keep zeros — never break the layout
                }
            }
            $this->userDarBadge = [
                'topbarDarPct' => (int) ($metrics['dar_l30_pct'] ?? 0),
                'topbarDarCount' => (int) ($metrics['dar_l30_count'] ?? 0),
                'topbarDarTarget' => (int) ($metrics['dar_l30_target'] ?? DarL30Metrics::TARGET),
                'topbarDarBand' => (string) ($metrics['dar_l30_band'] ?? 'low'),
            ];
        }

        $view->with($this->userDarBadge);
    }

    /**
     * Logged-in user's own Scope of Improvement count for the topbar SI button.
     *
     * @var array{topbarSoiCount: int}|null
     */
    private ?array $userSoiBadge = null;

    private function composeUserSoiBadge(ViewInstance $view): void
    {
        if ($this->userSoiBadge === null) {
            $count = 0;
            $user = Auth::user();
            if ($user) {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('scope_of_improvements')) {
                        $count = (int) ScopeOfImprovement::query()
                            ->where('user_id', (int) $user->id)
                            ->count();
                    }
                } catch (\Throwable $e) {
                    $count = 0;
                }
            }
            $this->userSoiBadge = [
                'topbarSoiCount' => $count,
            ];
        }

        $view->with($this->userSoiBadge);
    }

    /**
     * Posted notice-board announcements for the topbar megaphone.
     *
     * @var array{topbarAnnCount: int}|null
     */
    private ?array $postedAnnouncementBadge = null;

    private function composePostedAnnouncementBadge(ViewInstance $view): void
    {
        if ($this->postedAnnouncementBadge === null) {
            $count = 0;
            if (Auth::check()) {
                try {
                    if (
                        \Illuminate\Support\Facades\Schema::hasTable('announcements')
                        && \Illuminate\Support\Facades\Schema::hasColumn('announcements', 'posted_at')
                    ) {
                        $countQuery = Announcement::query()->posted();
                        if (
                            \Illuminate\Support\Facades\Schema::hasTable('announcement_views')
                            && Auth::id()
                        ) {
                            $countQuery->unreadBy((int) Auth::id());
                        }
                        $count = (int) $countQuery->count();
                    }
                } catch (\Throwable $e) {
                    $count = 0;
                }
            }
            $this->postedAnnouncementBadge = [
                'topbarAnnCount' => $count,
            ];
        }

        $view->with($this->postedAnnouncementBadge);
    }

    /**
     * Logged-in user's own R&R item count and CL R&R score for the topbar circles.
     *
     * @var array{topbarRrCount: int, topbarClrrCount: int, topbarClrrPercent: int}|null
     */
    private ?array $userRrBadge = null;

    private function composeUserRrBadge(ViewInstance $view): void
    {
        if ($this->userRrBadge === null) {
            $rrCount = 0;
            $clrrCount = 0;
            $clrrPercent = 0;
            $user = Auth::user();
            $designation = trim((string) ($user->designation ?? ''));
            if ($user && $designation !== '') {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('designation_rr_items')) {
                        $itemIds = DesignationRrItem::query()
                            ->forDesignation($designation)
                            ->pluck('id');
                        $rrCount = $itemIds->count();
                        if (
                            $rrCount > 0
                            && \Illuminate\Support\Facades\Schema::hasTable('designation_rr_checkpoints')
                        ) {
                            $weights = DesignationRrCheckpoint::query()
                                ->whereIn('designation_rr_item_id', $itemIds)
                                ->pluck('weightage', 'id');
                            $clrrCount = $weights->count();
                            $total = (int) $weights->sum(fn ($weight) => max(1, (int) $weight));
                            if (
                                $total > 0
                                && \Illuminate\Support\Facades\Schema::hasTable('user_rr_checkpoint_progress')
                            ) {
                                $checkedIds = UserRrCheckpointProgress::query()
                                    ->where('user_id', (int) $user->id)
                                    ->where('checked', true)
                                    ->whereIn('designation_rr_checkpoint_id', $weights->keys())
                                    ->pluck('designation_rr_checkpoint_id');
                                $earned = 0;
                                foreach ($checkedIds as $checkpointId) {
                                    $earned += max(1, (int) ($weights[$checkpointId] ?? 0));
                                }
                                $clrrPercent = (int) round(($earned / $total) * 100);
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    $rrCount = 0;
                    $clrrCount = 0;
                    $clrrPercent = 0;
                }
            }
            $this->userRrBadge = [
                'topbarRrCount' => $rrCount,
                'topbarClrrCount' => $clrrCount,
                'topbarClrrPercent' => $clrrPercent,
            ];
        }

        $view->with($this->userRrBadge);
    }

    /**
     * Unread Invent Chat count for the topbar.
     *
     * @var array{topbarChatUnread: int}|null
     */
    private ?array $chatUnreadBadge = null;

    private function composeChatUnread(ViewInstance $view): void
    {
        if ($this->chatUnreadBadge === null) {
            $count = 0;
            $unreadChats = 0;
            $user = Auth::user();
            if ($user) {
                try {
                    $count = ChatWorkspace::yellowChatCount($user);
                    $unreadChats = ChatWorkspace::unreadChatCount($user);
                } catch (\Throwable $e) {
                    $count = 0;
                }
            }
            $this->chatUnreadBadge = [
                'topbarChatUnread' => $count,
                'topbarChatUnreadChats' => $unreadChats,
            ];
        }

        $view->with($this->chatUnreadBadge);
    }

    private function composeAgentUpdate(ViewInstance $view): void
    {
        if ($view->offsetExists('agent_update_available')) {
            return;
        }

        $user = Auth::user();
        if (! $user) {
            $view->with('agent_update_available', false);
            return;
        }

        try {
            $status = app(AttendanceService::class)->desktopAgentStatusForUser($user);
            $os = strtolower((string) ($status['os_name'] ?? ''));
            $isMac = $os === 'darwin' || str_starts_with($os, 'mac');
            $macUrl = null;
            if ($isMac) {
                $macDisplay = AttendanceMacBuilds::forDisplay(AttendanceMacBuilds::located());
                $macUrl = isset($macDisplay[0]['arch'])
                    ? route('attendance.agent.download.mac', ['arch' => $macDisplay[0]['arch']])
                    : null;
            }
            $view->with([
                'agent_update_available' => ! empty($status['update_available']),
                'agent_installed_version' => $status['installed_version'] ?? null,
                'agent_latest_version' => $status['latest_version'] ?? config('attendance.agent_version'),
                'agent_download_url' => $isMac
                    ? ($macUrl ?: route('attendance.agent'))
                    : route('attendance.agent.download'),
                'agent_platform' => $isMac ? 'mac' : 'windows',
                'agent_mac_download_available' => $macUrl !== null,
            ]);
        } catch (\Throwable $e) {
            $view->with('agent_update_available', false);
        }
    }

    /**
     * @param  array<string, mixed>  $layoutData
     * @return array{favicon: string, faviconType: string, appleTouchIcon: string}|null
     */
    private function resolvePageIconFromConfig(array $layoutData): ?array
    {
        $cfg = config('page_icons', []);
        $definitions = $cfg['definitions'] ?? [];
        $iconKey = null;

        $title = isset($layoutData['title']) ? trim((string) $layoutData['title']) : '';
        if ($title !== '' && isset($cfg['by_title_exact'][$title])) {
            $iconKey = $cfg['by_title_exact'][$title];
        }

        if ($iconKey === null && $title !== '' && ! empty($cfg['by_title_contains']) && is_array($cfg['by_title_contains'])) {
            foreach ($cfg['by_title_contains'] as $needle => $key) {
                if ($needle !== '' && str_contains($title, (string) $needle)) {
                    $iconKey = $key;
                    break;
                }
            }
        }

        $request = request();
        $route = $request->route();

        if ($iconKey === null && $route && $route->getName() === 'any') {
            $seg = $route->parameter('any');
            $anyMap = $cfg['by_any_segment'] ?? [];
            if (is_string($seg) && $seg !== '' && isset($anyMap[$seg])) {
                $iconKey = $anyMap[$seg];
            }
        }

        if ($iconKey === null && $route && ($routeName = $route->getName()) && ! empty($cfg['by_route']) && is_array($cfg['by_route'])) {
            foreach ($cfg['by_route'] as $pattern => $key) {
                if (Str::is($pattern, $routeName)) {
                    $iconKey = $key;
                    break;
                }
            }
        }

        if ($iconKey === null || ! isset($definitions[$iconKey]['file'])) {
            return null;
        }

        $relative = $definitions[$iconKey]['file'];
        $url = preg_match('#^https?://#i', $relative) ? $relative : asset($relative);
        $mime = $this->mimeTypeForPublicIconPath($relative);

        return [
            'favicon' => $url,
            'faviconType' => $mime,
            'appleTouchIcon' => $url,
        ];
    }

    private function mimeTypeForPublicIconPath(string $relativePath): string
    {
        $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        return match ($ext) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'ico' => 'image/x-icon',
            default => 'image/x-icon',
        };
    }
    /**
     * Auto Task Events: give the analytics / active-channels pages listed in config/ace.php the
     * "+ ATE" and "ATE" top-bar buttons (rendered by layouts/shared/topbar via $aceEnabled).
     */
    protected function registerAcePageComposer(): void
    {
        // These pages embed the ATE buttons in their own toolbar, so the top bar must not add a second set.
        View::composer(['pages.add-user', 'market-places.promotions'], function (ViewInstance $view) {
            $view->with('aceBuiltIn', true);
        });

        $pages = (array) config('ace.pages', []);
        if ($pages === []) {
            return;
        }

        View::composer(array_keys($pages), function (ViewInstance $view) use ($pages) {
            $cfg = $pages[$view->name()] ?? [];
            $source = null;
            if (! empty($cfg['route'])) {
                try {
                    $source = route($cfg['route'], [], false);
                } catch (\Throwable $e) {
                    $source = null;
                }
            } elseif (! empty($cfg['url'])) {
                $source = (string) $cfg['url'];
            }

            $view->with([
                'aceEnabled' => true,
                'acePage' => \App\Support\Ace\AcePages::pageKey(request()->path()),
                'aceSource' => $source,
            ]);
        });
    }
}
