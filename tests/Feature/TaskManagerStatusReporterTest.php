<?php

namespace Tests\Feature;

use App\Services\CronMonitor\TaskManagerStatusReporter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TaskManagerStatusReporterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.taskmanager.url' => 'https://tm.example/api/v1/scheduler-status', 'services.taskmanager.api_key' => 'k']);
        config(['cache.default' => 'array']);
        Cache::store('array')->flush();
    }

    public function test_a_successful_post_is_sent_once(): void
    {
        Http::fake(['tm.example/*' => Http::response(['ok' => true])]);

        $this->assertTrue((new TaskManagerStatusReporter())->post(['status' => 'running']));
        Http::assertSentCount(1);
    }

    public function test_a_404_is_not_retried_and_pauses_posting_so_the_scheduler_is_not_slowed(): void
    {
        Http::fake(['tm.example/*' => Http::response('404 Not Found', 404)]);
        $r = new TaskManagerStatusReporter();

        $this->assertFalse($r->post(['status' => 'running']));
        Http::assertSentCount(1); // no retries

        for ($i = 0; $i < 50; $i++) { // the other ~50 tasks due in the same minute
            $this->assertFalse($r->post(['status' => 'running']));
        }
        Http::assertSentCount(1); // breaker open: nothing else is sent
    }

    public function test_a_connection_error_also_pauses_posting_and_never_throws(): void
    {
        $calls = 0;
        Http::fake(['tm.example/*' => function () use (&$calls) {
            $calls++;
            throw new \Illuminate\Http\Client\ConnectionException('timeout');
        }]);
        $r = new TaskManagerStatusReporter();

        $this->assertFalse($r->post(['status' => 'x']));
        $this->assertFalse($r->post(['status' => 'x']));
        $this->assertSame(1, $calls);
        $this->assertTrue(Cache::has(TaskManagerStatusReporter::DOWN_KEY));
    }

    public function test_posting_resumes_after_the_pause(): void
    {
        Http::fake(['tm.example/*' => Http::sequence()->push('x', 500)->push(['ok' => true])]);
        $r = new TaskManagerStatusReporter();

        $this->assertFalse($r->post([]));
        Cache::forget(TaskManagerStatusReporter::DOWN_KEY); // the 5 minutes have passed
        $this->assertTrue($r->post([]));
    }
}
