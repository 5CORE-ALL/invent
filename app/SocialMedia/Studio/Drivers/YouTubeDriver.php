<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;

class YouTubeDriver extends StudioDriver
{
    private const API = 'https://www.googleapis.com/youtube/v3';

    public function platform(): string
    {
        return 'youtube';
    }

    public function capabilities(): array
    {
        return [
            'publish' => false, 'comments' => true, 'reply' => true, 'hide' => true, 'delete' => true, 'like' => false,
            'media' => [], 'max_chars' => 10000,
            'note' => 'Manage comments on your channel videos. Uploading videos is done in YouTube Studio.',
        ];
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $token = $this->token($account);
        $res = $this->decode($this->http($token)->get(self::API.'/commentThreads', [
            'part' => 'snippet,replies',
            'allThreadsRelatedToChannelId' => $account->external_account_id,
            'maxResults' => 50,
            'order' => 'time',
            'textFormat' => 'plainText',
        ]));

        $out = [];
        $map = function (array $snippet, string $id, ?string $parent) use ($account, &$out) {
            $video = $snippet['videoId'] ?? null;
            $authorChannel = $snippet['authorChannelId']['value'] ?? null;
            $out[] = [
                'external_id' => $id,
                'external_post_id' => $video,
                'parent_external_id' => $parent,
                'author_name' => $snippet['authorDisplayName'] ?? null,
                'author_id' => $authorChannel,
                'author_avatar' => $snippet['authorProfileImageUrl'] ?? null,
                'body' => $snippet['textDisplay'] ?? ($snippet['textOriginal'] ?? ''),
                'like_count' => (int) ($snippet['likeCount'] ?? 0),
                'commented_at' => $this->ts($snippet['publishedAt'] ?? null),
                'post_excerpt' => $video ? 'Video '.$video : null,
                'post_url' => $video ? 'https://www.youtube.com/watch?v='.$video : null,
                'is_mine' => $authorChannel !== null && (string) $authorChannel === (string) $account->external_account_id,
                'is_hidden' => false,
            ];
        };

        foreach ($res['items'] ?? [] as $thread) {
            $top = $thread['snippet']['topLevelComment'] ?? null;
            if (! $top) {
                continue;
            }
            $map($top['snippet'] ?? [], (string) $top['id'], null);
            foreach ($thread['replies']['comments'] ?? [] as $reply) {
                $map($reply['snippet'] ?? [], (string) $reply['id'], (string) $top['id']);
            }
        }

        return $out;
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        $parent = $comment->parent_external_id ?: $comment->external_id;
        $res = $this->decode($this->http($this->token($account))->post(self::API.'/comments?part=snippet', [
            'snippet' => ['parentId' => $parent, 'textOriginal' => $text],
        ]));

        return ['id' => $res['id'] ?? null];
    }

    public function hide(SocialMediaAccount $account, StudioComment $comment, bool $hide = true): void
    {
        $this->decode($this->http($this->token($account))->post(self::API.'/comments/setModerationStatus?'.http_build_query([
            'id' => $comment->external_id,
            'moderationStatus' => $hide ? 'rejected' : 'published',
        ])));
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        $this->decode($this->http($this->token($account))->delete(self::API.'/comments?'.http_build_query(['id' => $comment->external_id])));
    }
}
