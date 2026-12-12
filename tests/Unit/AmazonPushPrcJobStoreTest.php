<?php

namespace Tests\Unit;

use App\Services\Support\AmazonPushPrcJobStore;
use Tests\TestCase;

class AmazonPushPrcJobStoreTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/amazon-push-prc-'.bin2hex(random_bytes(4)).'.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
        parent::tearDown();
    }

    public function test_successful_tasks_distinguish_submission_from_live_confirmation(): void
    {
        $response = $this->store()->toApiResponse([
            'status' => 'completed', 'total' => 4, 'ok_count' => 4,
            'tasks' => [
                ['sku' => 'A', 'status' => 'ok', 'effective' => 12.25, 'live_price' => 12.25],
                ['sku' => 'B', 'status' => 'ok', 'effective' => 12.25, 'live_price' => 12.26],
                ['sku' => 'C', 'status' => 'ok', 'effective' => 12.25],
                ['sku' => 'D', 'status' => 'ok', 'effective' => 12.25, 'skipped' => true],
            ],
        ]);
        $this->assertSame(1, $response['confirmed_count']);
        $this->assertSame(2, $response['unconfirmed_count']);
        $this->assertSame(1, $response['skipped_count']);
        $this->assertSame(12.26, $response['tasks'][1]['live_price']);
        $this->assertNull($response['tasks'][2]['live_price']);
    }

    public function test_cancel_does_not_block_the_same_s_prc(): void
    {
        $this->writeJob([
            'status' => 'running',
            'tasks' => [],
            'total' => 0,
            'failed_block' => [
                'DS CH BLU' => ['effective' => 29.99, 'error' => 'Cancelled by user.'],
            ],
        ]);

        $state = $this->store()->create([[
            'sku' => 'DS CH BLU',
            'std' => 34.99,
            'effective' => 29.99,
            'sale' => 29.99,
        ]]);

        $this->assertSame('running', $state['status']);
        $this->assertSame(1, $state['total']);
        $this->assertSame('pending', $state['tasks'][0]['status']);
        $this->assertSame(29.99, $state['tasks'][0]['effective']);
        $this->assertArrayNotHasKey('DS CH BLU', $state['failed_block']);
    }

    public function test_empty_running_job_does_not_stay_running(): void
    {
        $this->writeJob([
            'status' => 'running',
            'tasks' => [],
            'total' => 0,
            'last_message' => 'Push Prc queued (0 SKU(s)).',
        ]);

        $state = $this->store()->create([[
            'sku' => 'DS CH BLU',
            'std' => 0,
        ]]);

        $this->assertSame(0, $state['total']);
        $this->assertFalse($this->store()->isActive($this->store()->load()));
        $this->assertSame('idle', $this->store()->load()['status']);
    }

    public function test_new_job_after_failed_run_retries_the_same_s_prc(): void
    {
        $this->writeJob([
            'status' => 'failed',
            'tasks' => [[
                'sku' => 'DS CH BLU',
                'std' => 34.99,
                'effective' => 29.99,
                'status' => 'failed',
                'error' => 'Amazon did not accept the price update (status: INVALID).',
            ]],
            'failed_block' => [
                'DS CH BLU' => [
                    'effective' => 29.99,
                    'error' => 'Amazon did not accept the price update (status: INVALID).',
                ],
            ],
        ]);

        $retried = $this->store()->create([[
            'sku' => 'DS CH BLU',
            'std' => 34.99,
            'effective' => 29.99,
            'sale' => 29.99,
        ]]);

        $this->assertSame('running', $retried['status']);
        $this->assertSame(1, $retried['total']);
        $this->assertSame('pending', $retried['tasks'][0]['status']);
        $this->assertSame([], $retried['failed_block']);
    }

    public function test_append_skips_same_target_already_failed_while_job_is_running(): void
    {
        $this->writeJob([
            'status' => 'running',
            'tasks' => [[
                'sku' => 'DS CH BLU',
                'std' => 34.99,
                'effective' => 29.99,
                'sale' => 29.99,
                'status' => 'failed',
                'error' => 'Amazon did not accept the price update (status: INVALID).',
            ]],
            'total' => 1,
            'failed_block' => [
                'DS CH BLU' => [
                    'effective' => 29.99,
                    'error' => 'Amazon did not accept the price update (status: INVALID).',
                ],
            ],
        ]);

        $state = $this->store()->append([[
            'sku' => 'DS CH BLU',
            'std' => 34.99,
            'effective' => 29.99,
            'sale' => 29.99,
        ]]);

        $this->assertSame(1, $state['total']);
        $this->assertSame('failed', $state['tasks'][0]['status']);
    }

    public function test_orphaned_pushing_task_is_retried_once_then_failed(): void
    {
        $this->writeJob([
            'status' => 'running',
            'tasks' => [
                ['sku' => 'A', 'std' => 10, 'effective' => 9, 'status' => 'ok'],
                ['sku' => 'GRACK 5N1', 'std' => 33.88, 'effective' => 31.3, 'status' => 'pushing', 'attempts' => 1],
            ],
            'total' => 2,
            'current_sku' => 'GRack 5N1',
        ]);

        $state = $this->store()->recoverOrphanedPushing();
        $this->assertSame('pending', $state['tasks'][1]['status']);
        $this->assertNull($state['current_sku']);
        $this->assertSame(1, $state['ok_count']);

        $second = $this->writeJobAndRecover(2);
        $this->assertSame('failed', $second['tasks'][0]['status']);
        $this->assertSame(1, $second['fail_count']);
        $this->assertSame([], $second['failed_block']);
    }

    /** @return array<string, mixed> */
    private function writeJobAndRecover(int $attempts): array
    {
        $this->writeJob([
            'status' => 'running',
            'tasks' => [['sku' => 'GRACK 5N1', 'std' => 33.88, 'effective' => 31.3, 'status' => 'pushing', 'attempts' => $attempts]],
            'total' => 1,
            'ok_count' => 0,
        ]);

        return $this->store()->recoverOrphanedPushing();
    }

    private function store(): AmazonPushPrcJobStore
    {
        return AmazonPushPrcJobStore::atPath($this->path);
    }

    /** @param  array<string, mixed>  $state */
    private function writeJob(array $state): void
    {
        file_put_contents($this->path, json_encode($state));
    }
}
