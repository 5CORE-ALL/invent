<?php

namespace App\SocialMedia\Studio;

use App\Models\StudioPost;
use App\Models\StudioPostTarget;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Throwable;

class StudioPublisher
{
    public function __construct(private readonly StudioRegistry $registry)
    {
    }

    /** Publish every target that is not yet live. Never throws; failures are stored per target. */
    public function publish(StudioPost $post): StudioPost
    {
        StudioSchema::ensure();
        @set_time_limit(300);

        $post->forceFill(['status' => 'publishing'])->save();
        $post->load('targets.account');
        $media = $post->media ?? [];

        foreach ($post->targets as $target) {
            if ($target->status === 'published') {
                continue;
            }
            $this->publishTarget($post, $target, $media);
        }

        $post->load('targets');
        $total = $post->targets->count();
        $ok = $post->targets->where('status', 'published')->count();
        $post->status = $total === 0 ? 'failed' : ($ok === $total ? 'published' : ($ok > 0 ? 'partial' : 'failed'));
        if ($ok > 0 && ! $post->published_at) {
            $post->published_at = StudioPost::nowApp();
        }
        $post->save();

        return $post->load('targets.account');
    }

    /** @param  list<array<string, mixed>>  $media */
    private function publishTarget(StudioPost $post, StudioPostTarget $target, array $media): void
    {
        $account = $target->account;
        try {
            if (! $account) {
                throw new SocialMediaApiException('This account was disconnected.');
            }
            $driver = $this->registry->driver($account->platform);
            $caps = $driver->capabilities();
            if (! $caps['publish']) {
                throw new SocialMediaApiException(ucfirst($account->platform).' publishing is not available.');
            }

            $caption = (string) (($post->overrides ?? [])[(string) $account->id] ?? $post->caption);
            $length = mb_strlen($caption.($post->link ? "\n".$post->link : ''));
            if ($caps['max_chars'] > 0 && $length > $caps['max_chars']) {
                throw new SocialMediaApiException("Text is {$length} characters; {$account->platform} allows {$caps['max_chars']}.");
            }
            foreach ($media as $item) {
                if (! in_array($item['type'] ?? 'image', $caps['media'], true)) {
                    throw new SocialMediaApiException(ucfirst($account->platform).' does not accept '.($item['type'] ?? 'this').' files here.');
                }
            }

            $result = $driver->publish($account, $caption, $post->link, $media);
            $target->forceFill([
                'status' => 'published',
                'external_id' => $result['id'] ?? null,
                'permalink' => $result['url'] ?? null,
                'error' => null,
                'published_at' => StudioPost::nowApp(),
            ])->save();
        } catch (Throwable $e) {
            $target->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 900)])->save();
        }
    }

    /** Called by the scheduler: everything scheduled whose time has come. */
    public function publishDue(): int
    {
        StudioSchema::ensure();
        $count = 0;
        StudioPost::query()
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', StudioPost::nowApp())
            ->orderBy('scheduled_at')
            ->limit(25)
            ->get()
            ->each(function (StudioPost $post) use (&$count) {
                $this->publish($post);
                $count++;
            });

        return $count;
    }
}
