<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;

class InstagramDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'instagram';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => true, 'reply' => true, 'hide' => true, 'delete' => true, 'like' => false,
            'media' => ['image', 'video'], 'max_chars' => 2200,
            'note' => 'Business/Creator account linked to a Page. Needs a photo or video (video is posted as a Reel).',
        ];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        if ($media === []) {
            throw new SocialMediaApiException('Instagram needs at least one image or video.');
        }
        $token = $this->token($account);
        $ig = rawurlencode($account->external_account_id);
        $caption = $link ? trim($caption."\n\n".$link) : $caption;

        if (count($media) === 1) {
            $item = $media[0];
            $body = ['caption' => $caption];
            if (($item['type'] ?? '') === 'video') {
                $body['media_type'] = 'REELS';
                $body['video_url'] = $item['url'];
            } else {
                $body['image_url'] = $item['url'];
            }
            $container = $this->decode($this->http($token)->post($this->graph($ig.'/media'), $body));
            $creation = (string) $container['id'];
        } else {
            $children = [];
            foreach (array_slice($media, 0, 10) as $item) {
                $body = ['is_carousel_item' => true];
                if (($item['type'] ?? '') === 'video') {
                    $body['media_type'] = 'VIDEO';
                    $body['video_url'] = $item['url'];
                } else {
                    $body['image_url'] = $item['url'];
                }
                $child = $this->decode($this->http($token)->post($this->graph($ig.'/media'), $body));
                $children[] = (string) $child['id'];
            }
            foreach ($children as $childId) {
                $this->waitUntilReady($token, $childId);
            }
            $container = $this->decode($this->http($token)->post($this->graph($ig.'/media'), [
                'media_type' => 'CAROUSEL',
                'children' => $children,
                'caption' => $caption,
            ]));
            $creation = (string) $container['id'];
        }

        $this->waitUntilReady($token, $creation);

        $published = $this->decode($this->http($token)->post($this->graph($ig.'/media_publish'), ['creation_id' => $creation]));
        $id = (string) ($published['id'] ?? '');

        $url = null;
        try {
            $info = $this->decode($this->http($token, [], 20)->get($this->graph(rawurlencode($id)), ['fields' => 'permalink']));
            $url = $info['permalink'] ?? null;
        } catch (\Throwable) {
        }

        return ['id' => $id, 'url' => $url];
    }

    private function waitUntilReady(string $token, string $containerId): void
    {
        for ($i = 0; $i < 40; $i++) {
            $res = $this->decode($this->http($token, [], 20)->get($this->graph(rawurlencode($containerId)), ['fields' => 'status_code,status']));
            $code = (string) ($res['status_code'] ?? 'FINISHED');
            if ($code === 'FINISHED') {
                return;
            }
            if ($code === 'ERROR' || $code === 'EXPIRED') {
                throw new SocialMediaApiException('Instagram could not process the media: '.($res['status'] ?? $code));
            }
            sleep(3);
        }
        throw new SocialMediaApiException('Instagram is still processing the media — try again in a minute.');
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $token = $this->token($account);
        $ig = rawurlencode($account->external_account_id);
        $limit = (int) config('social_media.studio.inbox_posts_per_account', 15);
        $res = $this->decode($this->http($token)->get($this->graph($ig.'/media'), [
            'fields' => 'id,caption,permalink,comments.limit(50){id,text,username,timestamp,like_count,hidden,from{id,username},replies.limit(25){id,text,username,timestamp,like_count,hidden,from{id,username}}}',
            'limit' => $limit,
        ]));

        $own = strtolower((string) $account->username);
        $out = [];
        $push = function (array $c, array $media, ?string $parent) use (&$out, $own) {
            $user = (string) ($c['username'] ?? ($c['from']['username'] ?? ''));
            $out[] = [
                'external_id' => (string) $c['id'],
                'external_post_id' => (string) $media['id'],
                'parent_external_id' => $parent,
                'author_name' => $user !== '' ? '@'.$user : null,
                'author_id' => $c['from']['id'] ?? null,
                'author_avatar' => null,
                'body' => $c['text'] ?? '',
                'like_count' => (int) ($c['like_count'] ?? 0),
                'commented_at' => $this->ts($c['timestamp'] ?? null),
                'post_excerpt' => mb_substr((string) ($media['caption'] ?? ''), 0, 140),
                'post_url' => $media['permalink'] ?? null,
                'is_mine' => $own !== '' && strtolower($user) === $own,
                'is_hidden' => (bool) ($c['hidden'] ?? false),
            ];
        };
        foreach ($res['data'] ?? [] as $media) {
            foreach ($media['comments']['data'] ?? [] as $c) {
                $push($c, $media, null);
                foreach ($c['replies']['data'] ?? [] as $r) {
                    $push($r, $media, (string) $c['id']);
                }
            }
        }

        return $out;
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        $target = $comment->parent_external_id ?: $comment->external_id;
        $res = $this->decode($this->http($this->token($account))->post($this->graph(rawurlencode($target).'/replies'), ['message' => $text]));

        return ['id' => $res['id'] ?? null];
    }

    public function hide(SocialMediaAccount $account, StudioComment $comment, bool $hide = true): void
    {
        $this->decode($this->http($this->token($account))->post($this->graph(rawurlencode($comment->external_id)), ['hide' => $hide]));
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        $this->decode($this->http($this->token($account))->delete($this->graph(rawurlencode($comment->external_id))));
    }
}
