<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;

/**
 * Google Business Profile. One Studio "account" = one location ("accounts/123/locations/456").
 * Posts are "What's new" updates; the inbox is the location's customer reviews (reply = owner reply).
 */
class GoogleBusinessDriver extends StudioDriver
{
    private const API = 'https://mybusiness.googleapis.com/v4';

    private const STARS = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];

    public function platform(): string
    {
        return 'google_business';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => true, 'reply' => true, 'hide' => false, 'delete' => true, 'like' => false,
            'media' => ['image'], 'max_chars' => 1500,
            'note' => 'Posts "What\'s new" updates (1 photo + optional Learn-more link). Inbox = customer reviews; replies are owner replies.',
        ];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $body = ['languageCode' => 'en-US', 'topicType' => 'STANDARD', 'summary' => mb_substr(trim($caption), 0, 1500)];
        if ($body['summary'] === '') {
            throw new SocialMediaApiException('Google Business posts need some text.');
        }
        $image = collect($media)->first(fn ($m) => ($m['type'] ?? 'image') === 'image');
        if ($image) {
            $body['media'] = [['mediaFormat' => 'PHOTO', 'sourceUrl' => $image['url']]];
        }
        if ($link) {
            $body['callToAction'] = ['actionType' => 'LEARN_MORE', 'url' => $link];
        }

        $res = $this->decode($this->http($this->token($account))->post(self::API.'/'.$account->external_account_id.'/localPosts', $body));

        return ['id' => (string) ($res['name'] ?? ''), 'url' => $res['searchUrl'] ?? null];
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $res = $this->decode($this->http($this->token($account))->get(self::API.'/'.$account->external_account_id.'/reviews', [
            'pageSize' => 50, 'orderBy' => 'updateTime desc',
        ]));

        $out = [];
        foreach ($res['reviews'] ?? [] as $r) {
            $stars = self::STARS[$r['starRating'] ?? ''] ?? 0;
            $rating = $stars > 0 ? str_repeat('★', $stars).str_repeat('☆', 5 - $stars) : '';
            $text = trim((string) ($r['comment'] ?? ''));
            $reviewId = (string) ($r['reviewId'] ?? basename((string) $r['name']));
            $out[] = [
                'external_id' => $reviewId,
                'external_post_id' => (string) $r['name'],
                'parent_external_id' => null,
                'author_name' => ($r['reviewer']['displayName'] ?? null) ?: 'Google user',
                'author_id' => null,
                'author_avatar' => $r['reviewer']['profilePhotoUrl'] ?? null,
                'body' => trim($rating.' '.$text),
                'like_count' => 0,
                'commented_at' => $this->ts($r['createTime'] ?? null),
                'post_excerpt' => 'Google review · '.$account->account_name,
                'post_url' => null,
                'is_mine' => false,
                'is_hidden' => false,
            ];
            if (! empty($r['reviewReply']['comment'])) {
                $out[] = [
                    'external_id' => $reviewId.'-reply',
                    'external_post_id' => (string) $r['name'],
                    'parent_external_id' => $reviewId,
                    'author_name' => $account->account_name,
                    'author_id' => null,
                    'author_avatar' => null,
                    'body' => (string) $r['reviewReply']['comment'],
                    'like_count' => 0,
                    'commented_at' => $this->ts($r['reviewReply']['updateTime'] ?? null),
                    'post_excerpt' => 'Google review · '.$account->account_name,
                    'post_url' => null,
                    'is_mine' => true,
                    'is_hidden' => false,
                ];
            }
        }

        return $out;
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        $this->decode($this->http($this->token($account))->put(self::API.'/'.$comment->external_post_id.'/reply', ['comment' => $text]));

        return ['id' => $comment->external_id.'-reply'];
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        // Reviews belong to customers; only our own reply can be removed.
        $res = $this->http($this->token($account))->delete(self::API.'/'.$comment->external_post_id.'/reply');
        if (! $res->successful()) {
            $this->decode($res);
        }
    }
}
