<?php

namespace App\SocialMedia\Studio;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;

class StudioInbox
{
    public function __construct(private readonly StudioRegistry $registry)
    {
    }

    /** @return array{synced:int,error:?string} */
    public function sync(SocialMediaAccount $account): array
    {
        StudioSchema::ensure();
        $driver = $this->registry->driver($account->platform);
        if (! $driver->capabilities()['comments']) {
            return ['synced' => 0, 'error' => null];
        }

        try {
            $rows = $driver->fetchComments($account);
        } catch (\Throwable $e) {
            return ['synced' => 0, 'error' => $e->getMessage()];
        }

        $mineParents = [];
        foreach ($rows as $row) {
            $existing = StudioComment::query()
                ->where('account_id', $account->id)
                ->where('external_id', $row['external_id'])
                ->first();

            $data = [
                'platform' => $account->platform,
                'external_post_id' => $row['external_post_id'] ?? null,
                'parent_external_id' => $row['parent_external_id'] ?? null,
                'author_name' => $row['author_name'] ?? null,
                'author_id' => $row['author_id'] ?? null,
                'author_avatar' => $row['author_avatar'] ?? null,
                'body' => $row['body'] ?? '',
                'like_count' => (int) ($row['like_count'] ?? 0),
                'post_excerpt' => $row['post_excerpt'] ?? null,
                'post_url' => $row['post_url'] ?? null,
                'is_mine' => (bool) ($row['is_mine'] ?? false),
                'is_hidden' => (bool) ($row['is_hidden'] ?? false),
                'commented_at' => $row['commented_at'] ?? null,
            ];

            if ($existing) {
                $existing->fill($data)->save();
            } else {
                // our own comments never need an answer
                $data['status'] = $data['is_mine'] ? 'resolved' : 'open';
                StudioComment::query()->create($data + ['account_id' => $account->id, 'external_id' => $row['external_id']]);
            }

            if ($data['is_mine'] && $data['parent_external_id']) {
                $mineParents[$data['parent_external_id']] = true;
            }
        }

        if ($mineParents !== []) {
            StudioComment::query()
                ->where('account_id', $account->id)
                ->where('status', 'open')
                ->whereIn('external_id', array_keys($mineParents))
                ->update(['status' => 'replied']);
        }

        return ['synced' => count($rows), 'error' => null];
    }
}
