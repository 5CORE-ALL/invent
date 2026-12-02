<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Any self-hosted WordPress site (REST API + an Application Password).
 * profile_url = site URL, username = WP login, access_token = the application password.
 */
class WordPressDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'wordpress';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => true, 'reply' => true, 'hide' => true, 'delete' => true, 'like' => false,
            'media' => ['image'], 'max_chars' => 20000,
            'note' => 'Publishes blog posts (first line = title, first photo = featured image). Moderate comments: reply, hold/unhold, delete.',
        ];
    }

    private function base(SocialMediaAccount $account): string
    {
        $base = rtrim((string) $account->profile_url, '/');
        if (! str_starts_with($base, 'http')) {
            throw new SocialMediaApiException('WordPress site URL is missing — reconnect the site.');
        }

        return $base.'/wp-json/wp/v2';
    }

    private function wp(SocialMediaAccount $account): PendingRequest
    {
        return Http::withBasicAuth((string) $account->username, (string) $account->access_token)->acceptJson()->timeout(90);
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $base = $this->base($account);
        $lines = preg_split('/\R/', trim($caption), 2) ?: [''];
        $title = mb_substr(trim($lines[0]), 0, 120);
        if ($title === '') {
            throw new SocialMediaApiException('WordPress posts need a title (first line of the text).');
        }
        $rest = trim($lines[1] ?? '');

        $html = $rest !== '' ? '<p>'.nl2br(e($rest)).'</p>' : '';
        if ($link) {
            $html .= '<p><a href="'.e($link).'">'.e($link).'</a></p>';
        }

        $featured = null;
        $images = array_values(array_filter($media, fn ($m) => ($m['type'] ?? 'image') === 'image'));
        foreach ($images as $i => $item) {
            $name = basename((string) parse_url((string) $item['url'], PHP_URL_PATH)) ?: 'image.jpg';
            $up = $this->decode($this->wp($account)->withHeaders([
                'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Content-Type' => $this->mediaMime($item),
            ])->withBody($this->mediaBytes($item), $this->mediaMime($item))->post($base.'/media'));
            if ($i === 0) {
                $featured = (int) $up['id'];
            } else {
                $html .= '<p><img src="'.e((string) ($up['source_url'] ?? $item['url'])).'" alt=""></p>';
            }
        }

        $body = ['title' => $title, 'content' => $html, 'status' => 'publish'];
        if ($featured) {
            $body['featured_media'] = $featured;
        }
        $res = $this->decode($this->wp($account)->post($base.'/posts', $body));

        return ['id' => (string) ($res['id'] ?? ''), 'url' => $res['link'] ?? null];
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $base = $this->base($account);
        $me = $this->decode($this->wp($account)->get($base.'/users/me', ['context' => 'edit']));
        $res = $this->decode($this->wp($account)->get($base.'/comments', [
            'per_page' => 50, 'orderby' => 'date', 'order' => 'desc', 'context' => 'edit', 'status' => 'all',
        ]));

        $titles = [];
        try {
            foreach ($this->decode($this->wp($account)->get($base.'/posts', ['per_page' => 100, '_fields' => 'id,title,link', 'status' => 'any'])) as $p) {
                $titles[$p['id']] = [$p['title']['rendered'] ?? '', $p['link'] ?? null];
            }
        } catch (\Throwable) {
        }

        $out = [];
        foreach ($res as $c) {
            if (($c['status'] ?? '') === 'trash' || ($c['status'] ?? '') === 'spam') {
                continue;
            }
            $out[] = [
                'external_id' => (string) $c['id'],
                'external_post_id' => (string) ($c['post'] ?? ''),
                'parent_external_id' => ! empty($c['parent']) ? (string) $c['parent'] : null,
                'author_name' => $c['author_name'] ?? null,
                'author_id' => (string) ($c['author'] ?? ''),
                'author_avatar' => $c['author_avatar_urls']['96'] ?? ($c['author_avatar_urls']['48'] ?? null),
                'body' => trim(html_entity_decode(strip_tags((string) ($c['content']['rendered'] ?? '')), ENT_QUOTES | ENT_HTML5)),
                'like_count' => 0,
                'commented_at' => $this->ts(($c['date_gmt'] ?? null) ? $c['date_gmt'].'Z' : null),
                'post_excerpt' => mb_substr(html_entity_decode(strip_tags((string) ($titles[$c['post']][0] ?? '')), ENT_QUOTES | ENT_HTML5), 0, 140),
                'post_url' => $c['link'] ?? ($titles[$c['post']][1] ?? null),
                'is_mine' => (int) ($c['author'] ?? 0) === (int) ($me['id'] ?? -1),
                'is_hidden' => ($c['status'] ?? '') === 'hold',
            ];
        }

        return $out;
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        $res = $this->decode($this->wp($account)->post($this->base($account).'/comments', [
            'post' => (int) $comment->external_post_id, 'parent' => (int) $comment->external_id, 'content' => $text,
        ]));

        return ['id' => isset($res['id']) ? (string) $res['id'] : null];
    }

    public function hide(SocialMediaAccount $account, StudioComment $comment, bool $hide = true): void
    {
        $this->decode($this->wp($account)->post($this->base($account).'/comments/'.(int) $comment->external_id, [
            'status' => $hide ? 'hold' : 'approved',
        ]));
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        $this->decode($this->wp($account)->delete($this->base($account).'/comments/'.(int) $comment->external_id, ['force' => 'true']));
    }
}
