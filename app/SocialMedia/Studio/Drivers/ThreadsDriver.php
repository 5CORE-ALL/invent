<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Support\Facades\Http;

/** Threads (Meta). Needs a Threads app with threads_basic, threads_content_publish, threads_manage_replies, threads_read_replies. */
class ThreadsDriver extends StudioDriver
{
    private const API = 'https://graph.threads.net/v1.0';

    public function platform(): string
    {
        return 'threads';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => true, 'reply' => true, 'hide' => true, 'delete' => false, 'like' => false,
            'media' => ['image', 'video'], 'max_chars' => 500,
            'note' => 'Text, photos, video and carousels (2–20 items). Read replies, answer them and hide/unhide.',
        ];
    }

    /** @return array<string, mixed> */
    private function call(string $method, string $path, string $token, array $params = []): array
    {
        $params['access_token'] = $token;
        $http = Http::acceptJson()->timeout(90);
        $res = $method === 'GET' ? $http->get(self::API.'/'.ltrim($path, '/'), $params) : $http->asForm()->post(self::API.'/'.ltrim($path, '/'), $params);

        return $this->decode($res);
    }

    private function waitReady(string $containerId, string $token): void
    {
        for ($i = 0; $i < 30; $i++) {
            $st = $this->call('GET', $containerId, $token, ['fields' => 'status,error_message']);
            $status = $st['status'] ?? 'FINISHED';
            if ($status === 'FINISHED') {
                return;
            }
            if ($status === 'ERROR' || $status === 'EXPIRED') {
                throw new SocialMediaApiException('Threads could not process the media: '.($st['error_message'] ?? $status));
            }
            sleep(3);
        }
        throw new SocialMediaApiException('Threads is still processing the media — try again in a minute.');
    }

    /** @return array{id:string,url:?string} */
    private function finish(string $userId, string $containerId, string $token): array
    {
        $pub = $this->call('POST', $userId.'/threads_publish', $token, ['creation_id' => $containerId]);
        $id = (string) ($pub['id'] ?? '');
        $url = null;
        if ($id !== '') {
            try {
                $url = $this->call('GET', $id, $token, ['fields' => 'permalink'])['permalink'] ?? null;
            } catch (\Throwable) {
            }
        }

        return ['id' => $id, 'url' => $url];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $token = $this->token($account);
        $uid = $account->external_account_id;
        $text = trim($caption);
        $media = array_slice($media, 0, 20);

        if ($media === []) {
            if ($text === '' && ! $link) {
                throw new SocialMediaApiException('Threads needs some text or media.');
            }
            $params = ['media_type' => 'TEXT', 'text' => $text];
            if ($link) {
                $params['link_attachment'] = $link;
            }
            $c = $this->call('POST', $uid.'/threads', $token, $params);

            return $this->finish($uid, (string) $c['id'], $token);
        }

        if ($link) {
            $text = trim($text."\n\n".$link);
        }

        if (count($media) === 1) {
            $m = $media[0];
            $isVideo = ($m['type'] ?? 'image') === 'video';
            $c = $this->call('POST', $uid.'/threads', $token, [
                'media_type' => $isVideo ? 'VIDEO' : 'IMAGE',
                ($isVideo ? 'video_url' : 'image_url') => $m['url'],
                'text' => $text,
            ]);
            $this->waitReady((string) $c['id'], $token);

            return $this->finish($uid, (string) $c['id'], $token);
        }

        $children = [];
        foreach ($media as $m) {
            $isVideo = ($m['type'] ?? 'image') === 'video';
            $item = $this->call('POST', $uid.'/threads', $token, [
                'media_type' => $isVideo ? 'VIDEO' : 'IMAGE',
                ($isVideo ? 'video_url' : 'image_url') => $m['url'],
                'is_carousel_item' => 'true',
            ]);
            $this->waitReady((string) $item['id'], $token);
            $children[] = (string) $item['id'];
        }
        $c = $this->call('POST', $uid.'/threads', $token, ['media_type' => 'CAROUSEL', 'children' => implode(',', $children), 'text' => $text]);
        $this->waitReady((string) $c['id'], $token);

        return $this->finish($uid, (string) $c['id'], $token);
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $token = $this->token($account);
        $limit = (int) config('social_media.studio.inbox_posts_per_account', 15);
        $mine = strtolower(ltrim((string) $account->username, '@'));
        $posts = $this->call('GET', $account->external_account_id.'/threads', $token, ['fields' => 'id,text,permalink,timestamp', 'limit' => $limit]);

        $out = [];
        foreach ($posts['data'] ?? [] as $post) {
            try {
                $thread = $this->call('GET', $post['id'].'/conversation', $token, [
                    'fields' => 'id,text,username,timestamp,permalink,hide_status,replied_to{id}', 'reverse' => 'true',
                ]);
            } catch (\Throwable) {
                continue;
            }
            foreach ($thread['data'] ?? [] as $r) {
                $parent = $r['replied_to']['id'] ?? null;
                $user = (string) ($r['username'] ?? '');
                $out[] = [
                    'external_id' => (string) $r['id'],
                    'external_post_id' => (string) $post['id'],
                    'parent_external_id' => ($parent && (string) $parent !== (string) $post['id']) ? (string) $parent : null,
                    'author_name' => $user !== '' ? '@'.$user : null,
                    'author_id' => $user ?: null,
                    'author_avatar' => null,
                    'body' => $r['text'] ?? '',
                    'like_count' => 0,
                    'commented_at' => $this->ts($r['timestamp'] ?? null),
                    'post_excerpt' => mb_substr((string) ($post['text'] ?? ''), 0, 140),
                    'post_url' => $r['permalink'] ?? ($post['permalink'] ?? null),
                    'is_mine' => $mine !== '' && strtolower($user) === $mine,
                    'is_hidden' => ($r['hide_status'] ?? '') === 'HIDDEN',
                ];
            }
        }

        return $out;
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        $token = $this->token($account);
        $c = $this->call('POST', $account->external_account_id.'/threads', $token, [
            'media_type' => 'TEXT', 'text' => $text, 'reply_to_id' => $comment->external_id,
        ]);
        $done = $this->finish($account->external_account_id, (string) $c['id'], $token);

        return ['id' => $done['id']];
    }

    public function hide(SocialMediaAccount $account, StudioComment $comment, bool $hide = true): void
    {
        $this->call('POST', $comment->external_id.'/manage_reply', $this->token($account), ['hide' => $hide ? 'true' : 'false']);
    }
}
