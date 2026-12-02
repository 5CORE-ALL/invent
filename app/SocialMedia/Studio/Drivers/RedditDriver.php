<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * One Studio "account" = a subreddit the signed-in person moderates (external id "r/Name"),
 * or their own profile ("u/name"). The first line of the caption is the post title.
 */
class RedditDriver extends StudioDriver
{
    private const API = 'https://oauth.reddit.com';

    public function platform(): string
    {
        return 'reddit';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => true, 'reply' => true, 'hide' => true, 'delete' => true, 'like' => true,
            'media' => ['image'], 'max_chars' => 10000,
            'note' => 'Posts to subreddits you moderate (or your profile). First line = title, rest = text; a link or an image becomes a link post. "Hide" removes the comment (mods only).',
        ];
    }

    private function r(SocialMediaAccount $account): PendingRequest
    {
        return Http::withToken($this->token($account))->acceptJson()->timeout(60)
            ->withHeaders(['User-Agent' => (string) config('social_media.oauth.reddit.user_agent', 'web:5core-social-studio:1.0')]);
    }

    private function sr(SocialMediaAccount $account): string
    {
        $id = (string) $account->external_account_id;
        if (str_starts_with($id, 'u/')) {
            return 'u_'.substr($id, 2);
        }

        return ltrim(preg_replace('#^r/#i', '', $id) ?? $id, '/');
    }

    /** @param array<string, mixed> $res */
    private function jsonErrors(array $res): void
    {
        $errors = $res['json']['errors'] ?? [];
        if ($errors !== []) {
            $first = $errors[0];
            throw new SocialMediaApiException('Reddit: '.(is_array($first) ? implode(' — ', array_filter(array_map('strval', array_slice($first, 0, 2)))) : (string) $first));
        }
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $lines = preg_split('/\R/', trim($caption), 2) ?: [''];
        $title = mb_substr(trim($lines[0]), 0, 300);
        if ($title === '') {
            throw new SocialMediaApiException('Reddit posts need a title (first line of the text).');
        }
        $rest = trim($lines[1] ?? '');
        $image = collect($media)->first(fn ($m) => ($m['type'] ?? 'image') === 'image');

        $form = ['api_type' => 'json', 'sr' => $this->sr($account), 'title' => $title, 'resubmit' => 'true', 'sendreplies' => 'true'];
        if ($link) {
            $form += ['kind' => 'link', 'url' => $link];
        } elseif ($image) {
            $form += ['kind' => 'link', 'url' => $image['url']];
        } else {
            $form += ['kind' => 'self', 'text' => $rest];
        }

        $res = $this->decode($this->r($account)->asForm()->post(self::API.'/api/submit', $form));
        $this->jsonErrors($res);
        $data = $res['json']['data'] ?? [];

        return ['id' => (string) ($data['name'] ?? $data['id'] ?? ''), 'url' => $data['url'] ?? null];
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $me = (string) $account->username;
        if ($me === '') {
            return [];
        }
        $limit = (int) config('social_media.studio.inbox_posts_per_account', 15);
        $sr = strtolower($this->sr($account));
        $list = $this->decode($this->r($account)->get(self::API.'/user/'.rawurlencode($me).'/submitted', ['limit' => 50, 'raw_json' => 1]));

        $posts = [];
        foreach ($list['data']['children'] ?? [] as $child) {
            $d = $child['data'] ?? [];
            if (strtolower((string) ($d['subreddit'] ?? '')) === $sr) {
                $posts[] = $d;
            }
            if (count($posts) >= $limit) {
                break;
            }
        }

        $out = [];
        foreach ($posts as $post) {
            try {
                $thread = $this->decode($this->r($account)->get(self::API.'/comments/'.$post['id'], ['limit' => 100, 'depth' => 4, 'raw_json' => 1]));
            } catch (\Throwable) {
                continue;
            }
            $this->flatten($thread[1]['data']['children'] ?? [], $post, $me, $out);
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @param  array<string, mixed>  $post
     * @param  list<array<string, mixed>>  $out
     */
    private function flatten(array $nodes, array $post, string $me, array &$out): void
    {
        foreach ($nodes as $node) {
            if (($node['kind'] ?? '') !== 't1') {
                continue;
            }
            $c = $node['data'];
            $author = (string) ($c['author'] ?? '');
            $parent = (string) ($c['parent_id'] ?? '');
            $out[] = [
                'external_id' => (string) $c['name'],
                'external_post_id' => (string) $post['name'],
                'parent_external_id' => str_starts_with($parent, 't1_') ? $parent : null,
                'author_name' => $author !== '' ? 'u/'.$author : null,
                'author_id' => $author ?: null,
                'author_avatar' => null,
                'body' => (string) ($c['body'] ?? ''),
                'like_count' => (int) ($c['score'] ?? 0),
                'commented_at' => isset($c['created_utc']) ? $this->ts(date('c', (int) $c['created_utc'])) : null,
                'post_excerpt' => mb_substr((string) ($post['title'] ?? ''), 0, 140),
                'post_url' => isset($c['permalink']) ? 'https://www.reddit.com'.$c['permalink'] : null,
                'is_mine' => strtolower($author) === strtolower($me),
                'is_hidden' => ($c['body'] ?? '') === '[removed]',
            ];
            $replies = $c['replies'] ?? null;
            if (is_array($replies)) {
                $this->flatten($replies['data']['children'] ?? [], $post, $me, $out);
            }
        }
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        $res = $this->decode($this->r($account)->asForm()->post(self::API.'/api/comment', [
            'api_type' => 'json', 'thing_id' => $comment->external_id, 'text' => $text,
        ]));
        $this->jsonErrors($res);

        return ['id' => $res['json']['data']['things'][0]['data']['name'] ?? null];
    }

    public function hide(SocialMediaAccount $account, StudioComment $comment, bool $hide = true): void
    {
        $this->decode($this->r($account)->asForm()->post(self::API.($hide ? '/api/remove' : '/api/approve'), [
            'id' => $comment->external_id, 'spam' => 'false',
        ]));
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        $this->decode($this->r($account)->asForm()->post(self::API.'/api/del', ['id' => $comment->external_id]));
    }

    public function like(SocialMediaAccount $account, StudioComment $comment): void
    {
        $this->decode($this->r($account)->asForm()->post(self::API.'/api/vote', ['id' => $comment->external_id, 'dir' => 1]));
    }
}
