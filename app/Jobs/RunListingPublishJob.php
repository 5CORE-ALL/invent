<?php

namespace App\Jobs;

use App\Http\Controllers\MarketPlace\ListingMarketPlace\ListingPublishCommonController;
use App\Models\User;
use App\Services\MarketplaceManager\ListingVariationPreviewService;
use App\Services\MarketplaceManager\MarketplaceManagerRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Runs one marketplace "Publish" in the background.
 *
 * Publishing (image upload, category, variation specs, the marketplace's own create call) takes minutes. Run inside the
 * web request it outlived the proxy timeout, the page only saw "Publish to X failed." and the listing was often
 * created anyway, so the next try hit duplicates. The page now starts the job and polls the result.
 */
class RunListingPublishJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1500;

    public const CACHE_PREFIX = 'listing_publish_job:';

    /**
     * @param  array<string, mixed>  $input  the publish form fields
     */
    public function __construct(
        public string $token,
        public string $channel,
        public array $input,
        public ?int $userId = null,
    ) {
        $this->onQueue(MarketplaceManagerRegistry::listingsQueueFor($channel));
    }

    public static function key(string $token): string
    {
        return self::CACHE_PREFIX.$token;
    }

    /** @return array<string, mixed>|null */
    public static function state(string $token): ?array
    {
        $state = Cache::get(self::key($token));

        return is_array($state) ? $state : null;
    }

    public static function put(string $token, array $state): void
    {
        Cache::put(self::key($token), $state, now()->addHours(2));
    }

    public function handle(ListingPublishCommonController $controller, ListingVariationPreviewService $preview): void
    {
        self::put($this->token, ['status' => 'running', 'channel' => $this->channel, 'user_id' => $this->userId, 'started_at' => now()->toIso8601String()]);

        if ($this->userId && ($user = User::query()->find($this->userId))) {
            Auth::setUser($user);
        }

        try {
            $request = Request::create('/listing-common/publish', 'POST', array_merge($this->input, ['_inline' => 1, 'async' => 0]));
            $response = $controller->publish($request, $preview);
            $result = json_decode((string) $response->getContent(), true);
            self::put($this->token, [
                'status' => 'done',
                'channel' => $this->channel,
                'user_id' => $this->userId,
                'http' => $response->getStatusCode(),
                'result' => is_array($result) ? $result : ['success' => false, 'message' => 'Publish returned an unreadable answer.'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Listing publish job failed', ['channel' => $this->channel, 'error' => $e->getMessage()]);
            self::put($this->token, [
                'status' => 'done',
                'channel' => $this->channel,
                'user_id' => $this->userId,
                'http' => 500,
                'result' => ['success' => false, 'message' => 'Publish failed: '.$e->getMessage()],
            ]);
        }
    }

    /** Worker killed it (timeout, memory) or it threw outside handle(). */
    public function failed(\Throwable $e): void
    {
        $state = self::state($this->token);
        if (($state['status'] ?? '') === 'done') {
            return;
        }
        Log::error('Listing publish job crashed', ['channel' => $this->channel, 'error' => $e->getMessage()]);
        self::put($this->token, [
            'status' => 'done',
            'channel' => $this->channel,
            'user_id' => $this->userId,
            'http' => 500,
            'result' => ['success' => false, 'message' => 'Publish stopped: '.mb_substr($e->getMessage(), 0, 300).' Check the marketplace before publishing again; the listing may already exist.'],
        ]);
    }
}
