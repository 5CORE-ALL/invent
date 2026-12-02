<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;

class FacebookDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'facebook';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => true, 'reply' => true, 'hide' => true, 'delete' => true, 'like' => true,
            'media' => ['image', 'video'], 'max_chars' => 63206,
            'note' => 'Posts to the Page. Needs the pages_manage_posts and pages_manage_engagement permissions.',
        ];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $page = rawurlencode($account->external_account_id);
        $token = $this->token($account);
        $images = array_values(array_filter($media, fn ($m) => ($m['type'] ?? '') === 'image'));
        $videos = array_values(array_filter($media, fn ($m) => ($m['type'] ?? '') === 'video'));

        if ($videos !== []) {
            $res = $this->decode($this->http($token, [], 180)->post($this->graph($page.'/videos'), [
                'file_url' => $videos[0]['url'],
                'description' => $caption,
            ]));
            $id = (string) ($res['id'] ?? '');
        } elseif (count($images) === 1) {
            $res = $this->decode($this->http($token)->post($this->graph($page.'/photos'), [
                'url' => $images[0]['url'],
                'caption' => $this->withLink($caption, $link),
            ]));
            $id = (string) ($res['post_id'] ?? $res['id'] ?? '');
        } elseif (count($images) > 1) {
            $attached = [];
            foreach ($images as $image) {
                $photo = $this->decode($this->http($token)->post($this->graph($page.'/photos'), [
                    'url' => $image['url'],
                    'published' => false,
                ]));
                $attached[] = ['media_fbid' => (string) $photo['id']];
            }
            $res = $this->decode($this->http($token)->post($this->graph($page.'/feed'), [
                'message' => $this->withLink($caption, $link),
                'attached_media' => $attached,
            ]));
            $id = (string) ($res['id'] ?? '');
        } else {
            $body = ['message' => $caption];
            if ($link) {
                $body['link'] = $link;
            }
            if (trim($caption) === '' && ! $link) {
                throw new SocialMediaApiException('Facebook needs some text, a link or media.');
            }
            $res = $this->decode($this->http($token)->post($this->graph($page.'/feed'), $body));
            $id = (string) ($res['id'] ?? '');
        }

        if ($id === '') {
            throw new SocialMediaApiException('Facebook accepted the request but returned no post id.');
        }

        $url = null;
        try {
            $info = $this->decode($this->http($token, [], 20)->get($this->graph(rawurlencode($id)), ['fields' => 'permalink_url']));
            $url = $info['permalink_url'] ?? null;
            if ($url && str_starts_with($url, '/')) {
                $url = 'https://www.facebook.com'.$url;
            }
        } catch (\Throwable) {
            // permalink is a nicety; the post is already live
        }

        return ['id' => $id, 'url' => $url ?: 'https://www.facebook.com/'.$id];
    }

    private function withLink(string $caption, ?string $link): string
    {
        return $link ? trim($caption."\n\n".$link) : $caption;
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $token = $this->token($account);
        $page = rawurlencode($account->external_account_id);
        $limit = (int) config('social_media.studio.inbox_posts_per_account', 15);
        $res = $this->decode($this->http($token)->get($this->graph($page.'/posts'), [
            'fields' => 'id,message,permalink_url,comments.limit(50).filter(stream).order(reverse_chronological){id,message,from{id,name,picture{url}},created_time,like_count,parent{id},is_hidden}',
            'limit' => $limit,
        ]));

        $out = [];
        foreach ($res['data'] ?? [] as $post) {
            foreach ($post['comments']['data'] ?? [] as $c) {
                $out[] = [
                    'external_id' => (string) $c['id'],
                    'external_post_id' => (string) $post['id'],
                    'parent_external_id' => $c['parent']['id'] ?? null,
                    'author_name' => $c['from']['name'] ?? null,
                    'author_id' => $c['from']['id'] ?? null,
                    'author_avatar' => $c['from']['picture']['data']['url'] ?? ($c['from']['picture']['url'] ?? null),
                    'body' => $c['message'] ?? '',
                    'like_count' => (int) ($c['like_count'] ?? 0),
                    'commented_at' => $this->ts($c['created_time'] ?? null),
                    'post_excerpt' => mb_substr((string) ($post['message'] ?? ''), 0, 140),
                    'post_url' => $post['permalink_url'] ?? null,
                    'is_mine' => isset($c['from']['id']) && (string) $c['from']['id'] === (string) $account->external_account_id,
                    'is_hidden' => (bool) ($c['is_hidden'] ?? false),
                ];
            }
        }

        return $out;
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        // Facebook only nests one level deep, so a reply to a reply goes under the top comment.
        $target = $comment->parent_external_id ?: $comment->external_id;
        $res = $this->decode($this->http($this->token($account))->post($this->graph(rawurlencode($target).'/comments'), ['message' => $text]));

        return ['id' => $res['id'] ?? null];
    }

    public function hide(SocialMediaAccount $account, StudioComment $comment, bool $hide = true): void
    {
        $this->decode($this->http($this->token($account))->post($this->graph(rawurlencode($comment->external_id)), ['is_hidden' => $hide]));
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        $this->decode($this->http($this->token($account))->delete($this->graph(rawurlencode($comment->external_id))));
    }

    public function like(SocialMediaAccount $account, StudioComment $comment): void
    {
        $this->decode($this->http($this->token($account))->post($this->graph(rawurlencode($comment->external_id).'/likes')));
    }
}
