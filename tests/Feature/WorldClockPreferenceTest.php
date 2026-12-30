<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserWorldClockPreference;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WorldClockPreferenceTest extends TestCase
{
    private string $url;

    private string $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->url = route('profile.world-clocks.update', [], false);
        // The HTTP middleware purges the DB connection between requests.
        $this->database = tempnam(sys_get_temp_dir(), 'world-clock-test');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->database,
            'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('sqlite');
        $this->assertSame($this->database, DB::connection()->getDatabaseName());
        Artisan::call('migrate', ['--path' => 'database/migrations/2014_10_12_000000_create_users_table.php', '--force' => true]);
        Schema::table('users', function ($table) {
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        Schema::create('permissions', function ($table) {
            $table->string('role');
            $table->json('permissions');
        });
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if (isset($this->database)) {
            unlink($this->database);
        }
        parent::tearDown();
    }

    private function user(string $name): User
    {
        return User::forceCreate(['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'x']);
    }

    public function test_each_user_keeps_their_own_selection(): void
    {
        $alex = $this->user('Alex');
        $sam = $this->user('Sam');

        // Before the table exists the top bar falls back to its default.
        $this->assertSame([], UserWorldClockPreference::clocksFor($alex->id));

        $this->actingAs($alex)->postJson($this->url, ['clocks' => ['wc-in', 'wc-ca']])
            ->assertOk()->assertJsonPath('clocks', ['wc-ca', 'wc-in']);
        $this->actingAs($sam)->postJson($this->url, ['clocks' => ['wc-cn']])->assertOk();
        $this->actingAs($alex)->postJson($this->url, ['clocks' => ['wc-oh', 'wc-in'], 'scope' => 'fulfillment'])->assertOk();

        $this->assertSame(['wc-ca', 'wc-in'], UserWorldClockPreference::clocksFor($alex->id));
        $this->assertSame(['wc-in', 'wc-oh'], UserWorldClockPreference::clocksFor($alex->id, 'fulfillment'));
        $this->assertSame(['wc-cn'], UserWorldClockPreference::clocksFor($sam->id));

        $this->actingAs($alex);
        $html = view('layouts.shared.world-clocks-inline')->render();
        $this->assertStringContainsString('var saved = clean(["wc-ca","wc-in"]);', $html);
    }

    public function test_invalid_selections_and_guests_are_rejected(): void
    {
        $this->postJson($this->url, ['clocks' => ['wc-in']])->assertUnauthorized();

        $this->actingAs($this->user('Alex'));
        $this->postJson($this->url, ['clocks' => []])->assertUnprocessable();
        $this->postJson($this->url, ['clocks' => ['wc-xx']])->assertUnprocessable();
        $this->postJson($this->url, ['clocks' => ['wc-in'], 'scope' => 'other'])->assertUnprocessable();
    }
}
