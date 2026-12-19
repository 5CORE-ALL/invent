<?php

namespace Tests\Feature;

use App\Cache\ResilientFileStore;
use App\Services\ShopifyCoupons\ShopifyCouponAutomation;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;

/**
 * Production runs CACHE_DRIVER=file (App\Cache\ResilientFileStore, one server). The automation's per-account lock and the
 * scheduler's withoutOverlapping() both rest on it, so this exercises the REAL store class on a real temp directory:
 * atomic acquire between two repositories and between two real PHP processes, owner-only release, expiry / crash recovery,
 * fail-closed on an unwritable directory, and the automation + cron-catch-up behaviour on top of it.
 *   php -d memory_limit=1G vendor/bin/phpunit tests/Feature/ShopifyCouponProductionCacheLockTest.php
 */
class ShopifyCouponProductionCacheLockTest extends ShopifyCouponTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/coupon-lock-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $this->useFileStore($this->dir);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->dir);
        config(['cache.default' => 'array']);
        Cache::forgetDriver('file');
        parent::tearDown();
    }

    private function useFileStore(string $path): void
    {
        config(['cache.default' => 'file', 'cache.stores.file' => ['driver' => 'file', 'path' => $path, 'lock_path' => $path]]);
        Cache::forgetDriver('file');
        Cache::forgetDriver('array');
    }

    private function store(): ResilientFileStore
    {
        $s = Cache::store('file')->getStore();
        $this->assertInstanceOf(ResilientFileStore::class, $s);

        return $s;
    }

    /** Run a PHP snippet in a separate process with the app booted (real flock between processes). */
    private function php(string $body): string
    {
        $script = $this->dir.'/p'.bin2hex(random_bytes(3)).'.php';
        file_put_contents($script, "<?php\nrequire '".base_path('vendor/autoload.php')."';\n\$app = require '".base_path('bootstrap/app.php')."';\n"
            ."\$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();\n"
            ."\$store = (new App\\Cache\\ResilientFileStore(\$app['files'], '".$this->dir."'))->setLockDirectory('".$this->dir."');\n".$body);
        $out = [];
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>&1', $out);

        return trim(implode("\n", $out));
    }

    public function test_the_file_driver_resolves_to_the_resilient_store_and_it_is_a_lock_provider(): void
    {
        $this->assertInstanceOf(LockProvider::class, $this->store());
        $this->assertSame('file', config('cache.default'));
    }

    public function test_a_lock_is_exclusive_owner_released_and_reusable(): void
    {
        $a = Cache::lock('shopify-coupon-automation:shopify_b2c', 900);
        $b = Cache::lock('shopify-coupon-automation:shopify_b2c', 900);
        $other = Cache::lock('shopify-coupon-automation:pls', 900);

        $this->assertTrue($a->get());
        $this->assertFalse($b->get(), 'a second holder is refused while the first runs');
        $this->assertTrue($other->get(), 'another account has its own lock');
        $this->assertFalse($b->release(), 'only the owner can release');
        $this->assertFalse(Cache::lock('shopify-coupon-automation:shopify_b2c', 900)->get(), 'still held');
        $this->assertTrue($a->release());
        $this->assertTrue($b->get(), 'free after the owner released it');
        $b->release();
        $other->release();
    }

    public function test_a_lock_expires_so_a_crashed_run_cannot_block_the_account_forever(): void
    {
        $this->assertTrue(Cache::lock('shopify-coupon-automation:b5c', 900)->get());   // the holder crashes: never released
        $this->assertFalse(Cache::lock('shopify-coupon-automation:b5c', 900)->get());

        Carbon::setTestNow(now()->addSeconds(899));
        $this->assertFalse(Cache::lock('shopify-coupon-automation:b5c', 900)->get(), 'not yet');
        Carbon::setTestNow(now()->addSeconds(2));
        $l = Cache::lock('shopify-coupon-automation:b5c', 900);
        $this->assertTrue($l->get(), 'after the TTL the next run takes over');
        $l->release();
    }

    public function test_the_lock_is_atomic_across_real_processes_and_survives_a_crash_until_it_expires(): void
    {
        // process A takes the lock and DIES without releasing it
        $this->assertSame('GOT', $this->php("\$l = \$store->lock('shopify-coupon-automation:pls', 4); echo \$l->get() ? 'GOT' : 'NO'; exit(0);"));

        // this process (and a third one) cannot take it
        $this->assertFalse(Cache::lock('shopify-coupon-automation:pls', 4)->get());
        $this->assertSame('NO', $this->php("\$l = \$store->lock('shopify-coupon-automation:pls', 4); echo \$l->get() ? 'GOT' : 'NO';"));
        // an unrelated lock is free
        $this->assertSame('GOT', $this->php("\$l = \$store->lock('shopify-coupon-automation:b5c', 4); echo \$l->get() ? 'GOT' : 'NO'; \$l->release();"));

        // the TTL passes (real clock: the processes use real time)
        sleep(5);
        $l = Cache::lock('shopify-coupon-automation:pls', 4);
        $this->assertTrue($l->get(), 'the crashed holder no longer blocks the account');
        $this->assertSame('NO', $this->php("\$l = \$store->lock('shopify-coupon-automation:pls', 4); echo \$l->get() ? 'GOT' : 'NO';"), 'and now this process holds it against another process');
        $l->release();
    }

    public function test_an_unwritable_cache_directory_fails_closed_not_open(): void
    {
        $file = $this->dir.'/not-a-directory';
        file_put_contents($file, 'x');
        $this->useFileStore($file.'/cache');   // a directory under a regular file can never be created

        $lock = Cache::lock('shopify-coupon-automation:shopify_b2c', 900);
        $this->assertFalse($lock->get(), 'a lock that cannot be written is NOT granted (the run is skipped, never run twice)');
    }

    public function test_the_automation_skips_when_the_lock_is_held_and_runs_again_once_it_is_free_or_expired(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $auto = app(ShopifyCouponAutomation::class);
        $auto->setEnabled('shopify_b2c', true, 'tester');
        $this->sell('shopify_b2c', 'CS 04 2W', 1);
        $this->shopify->requests = [];

        $held = Cache::lock('shopify-coupon-automation:shopify_b2c', 900);
        $this->assertTrue($held->get());
        $r = $auto->run('shopify_b2c', ['execute' => true]);
        $this->assertSame('skipped_locked', $r['status']);
        $this->assertSame([], $this->shopify->requests, 'a skipped run touches nothing');
        $this->assertSame([], $this->refreshJobs);
        $this->assertSame('skipped_off', $auto->run('pls', ['execute' => true])['status'], 'another account is unaffected');

        // the holder crashed: after the 900 s TTL the next scheduled run takes over
        Carbon::setTestNow(now()->addSeconds(901));
        $this->markSalesRefreshed('shopify_b2c', 1);
        $r = $auto->run('shopify_b2c', ['execute' => true]);
        $this->assertNotSame('skipped_locked', $r['status'], $r['message']);
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertTrue(Cache::lock('shopify-coupon-automation:shopify_b2c', 5)->get(), 'the finished run released its own lock');
    }

    public function test_a_run_that_throws_still_releases_its_lock(): void
    {
        $this->assertTrue($this->make('shopify_b2c', 'SAVE05OFF', ['CS 04 2W'])['ok']);
        $auto = app(ShopifyCouponAutomation::class);
        $auto->setEnabled('shopify_b2c', true, 'tester');
        \App\Services\ShopifyCoupons\ShopifyCouponSalesRefresher::useRunner(function () {
            throw new \RuntimeException('boom');
        });

        $r = $auto->run('shopify_b2c', ['execute' => true]);

        $this->assertFalse($r['ok']);
        $lock = Cache::lock('shopify-coupon-automation:shopify_b2c', 5);
        $this->assertTrue($lock->get(), 'no lock is left behind by a failing run');
        $lock->release();
    }

    public function test_the_scheduler_overlap_mutex_for_the_three_events_uses_the_same_atomic_store(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $events = [];
        foreach ($this->app->make(\Illuminate\Console\Scheduling\Schedule::class)->events() as $e) {
            if (str_starts_with((string) $e->description, 'shopify-coupon-automation-')) {
                $events[$e->description] = $e;
            }
        }
        $this->assertCount(3, $events);
        foreach ($events as $name => $e) {
            $this->assertTrue($e->withoutOverlapping, $name);
            $this->assertSame(30, $e->expiresAt, $name.': the overlap mutex expires after 30 minutes if a worker dies');
            $this->assertTrue($e->mutex->create($e), $name.': first holder gets the mutex');
            $this->assertFalse($e->mutex->create($e), $name.': a second tick is refused while it is held');
            $e->mutex->forget($e);
            $this->assertTrue($e->mutex->create($e), $name.': free again after release');
            $e->mutex->forget($e);
        }
    }

    public function test_cron_run_missed_never_re_runs_the_coupon_automation_out_of_schedule(): void
    {
        // control: without the skip entry the catch-up WOULD list the job (its `a-b/10` cron is not recognised as high-frequency)
        config(['cron-monitor.miss_catchup.skip_commands' => []]);
        Artisan::call('cron:run-missed', ['--dry-run' => true]);
        $this->assertStringContainsString('shopify:coupon-automation', Artisan::output(), 'control');

        $configured = (array) (require base_path('config/cron-monitor.php'))['miss_catchup']['skip_commands'];
        $this->assertContains('shopify:coupon-automation', $configured);
        config(['cron-monitor.miss_catchup.skip_commands' => $configured]);
        $code = Artisan::call('cron:run-missed', ['--dry-run' => true]);
        $out = Artisan::output();
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString('shopify:coupon-automation', $out);
    }
}
