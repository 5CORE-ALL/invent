<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;

class LinkedInDriver extends StudioDriver
{
    private const API = 'https://api.linkedin.com/rest';

    public function platform(): string
    {
        return 'linkedin';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => true, 'reply' => true, 'hide' => false, 'delete' => true, 'like' => false,
            'media' => ['image'], 'max_chars' => 3000,
            'note' => 'Company Page or personal profile. Image posts supported; video is not yet.',
        ];
    }

    private function headers(): array
    {
        return [
            'Linkedin-Version' => (string) config('social_media.linkedin_version', '202608'),
            'X-Restli-Protocol-Version' => '2.0.0',
        ];
    }

    private function authorUrn(SocialMediaAccount $account): string
    {
        $id = (string) $account->external_account_id;
        if (str_starts_with($id, 'urn:li:')) {
            return $id;
        }
        if (str_starts_with($id, 'person:')) {
            return 'urn:li:person:'.substr($id, 7);
        }

        return 'urn:li:organization:'.$id;
    }

    /** LinkedIn "little text" treats these characters as markup, so plain text must escape them. */
    private function escape(string $text): string
    {
        return preg_replace('/([\\\\|{}\[\]()<>*_~])/u', '\\\\$1', $text) ?? $text;
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $token = $this->token($account);
        $author = $this->authorUrn($account);

        $body = [
            'author' => $author,
            'commentary' => $this->escape($caption),
            'visibility' => 'PUBLIC',
            'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];

        $images = array_values(array_filter($media, fn ($m) => ($m['type'] ?? '') === 'image'));
        if (count($media) > count($images)) {
            throw new SocialMediaApiException('LinkedIn video posting is not supported yet — remove the video or untick LinkedIn.');
        }

        if (count($images) === 1) {
            $body['content'] = ['media' => ['id' => $this->uploadImage($token, $author, $images[0])]];
        } elseif (count($images) > 1) {
            $body['content'] = ['multiImage' => ['images' => array_map(
                fn ($img) => ['id' => $this->uploadImage($token, $author, $img), 'altText' => ''],
                array_slice($images, 0, 20)
            )]];
        } elseif ($link) {
            $body['content'] = ['article' => ['source' => $link, 'title' => mb_substr(trim(strtok($caption, "\n") ?: $link), 0, 200)]];
        }

        if (trim($caption) === '' && ! isset($body['content'])) {
            throw new SocialMediaApiException('LinkedIn needs some text, a link or an image.');
        }

        $res = $this->http($token, $this->headers())->post(self::API.'/posts', $body);
        if (! $res->successful()) {
            $this->decode($res);
        }
        $urn = (string) ($res->header('x-restli-id') ?: ($res->json('id') ?? ''));

        return ['id' => $urn, 'url' => $urn !== '' ? 'https://www.linkedin.com/feed/update/'.$urn : null];
    }

    private function uploadImage(string $token, string $owner, array $image): string
    {
        $init = $this->decode($this->http($token, $this->headers())->post(self::API.'/images?action=initializeUpload', [
            'initializeUploadRequest' => ['owner' => $owner],
        ]));
        $uploadUrl = $init['value']['uploadUrl'] ?? null;
        $urn = $init['value']['image'] ?? null;
        if (! $uploadUrl || ! $urn) {
            throw new SocialMediaApiException('LinkedIn did not return an upload URL.');
        }
        $put = \Illuminate\Support\Facades\Http::withToken($token)->timeout(120)
            ->withBody($this->mediaBytes($image), $this->mediaMime($image))->put($uploadUrl);
        if (! $put->successful()) {
            throw new SocialMediaApiException('LinkedIn image upload failed (HTTP '.$put->status().').');
        }

        return (string) $urn;
    }

    public function fetchComments(SocialMediaAccount $account): array
    {
        $token = $this->token($account);
        $author = $this->authorUrn($account);
        $limit = (int) config('social_media.studio.inbox_posts_per_account', 15);

        $posts = $this->decode($this->http($token, $this->headers())->get(self::API.'/posts', [
            'author' => $author, 'q' => 'author', 'count' => $limit, 'sortBy' => 'LAST_MODIFIED',
        ]));

        $out = [];
        foreach ($posts['elements'] ?? [] as $post) {
            $postUrn = (string) ($post['id'] ?? '');
            if ($postUrn === '') {
                continue;
            }
            try {
                $comments = $this->decode($this->http($token, $this->headers())->get(self::API.'/socialActions/'.rawurlencode($postUrn).'/comments', ['count' => 50]));
            } catch (\Throwable) {
                continue;
            }
            foreach ($comments['elements'] ?? [] as $c) {
                $urn = (string) ($c['$URN'] ?? $c['commentUrn'] ?? $c['id'] ?? '');
                if ($urn === '') {
                    continue;
                }
                $createdMs = (int) ($c['created']['time'] ?? 0);
                $out[] = [
                    'external_id' => $urn,
                    'external_post_id' => $postUrn,
                    'parent_external_id' => $c['parentComment'] ?? null,
                    'author_name' => 'LinkedIn member',
                    'author_id' => $c['actor'] ?? null,
                    'author_avatar' => null,
                    'body' => $c['message']['text'] ?? '',
                    'like_count' => (int) ($c['likesSummary']['totalLikes'] ?? 0),
                    'commented_at' => $createdMs ? $this->ts(date('c', intdiv($createdMs, 1000))) : null,
                    'post_excerpt' => mb_substr((string) ($post['commentary'] ?? ''), 0, 140),
                    'post_url' => 'https://www.linkedin.com/feed/update/'.$postUrn,
                    'is_mine' => ($c['actor'] ?? null) === $author,
                    'is_hidden' => false,
                ];
            }
        }

        return $out;
    }

    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        $postUrn = (string) $comment->external_post_id;
        $author = $this->authorUrn($account);
        $body = ['actor' => $author, 'object' => $postUrn, 'message' => ['text' => $text]];
        $body['parentComment'] = $comment->parent_external_id ?: $comment->external_id;
        $res = $this->decode($this->http($this->token($account), $this->headers())->post(self::API.'/socialActions/'.rawurlencode($postUrn).'/comments', $body));

        return ['id' => $res['$URN'] ?? ($res['id'] ?? null)];
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        $postUrn = (string) $comment->external_post_id;
        $commentId = $comment->external_id;
        if (preg_match('/,(\d+)\)$/', $commentId, $m)) {
            $commentId = $m[1];
        }
        $this->decode($this->http($this->token($account), $this->headers())->delete(
            self::API.'/socialActions/'.rawurlencode($postUrn).'/comments/'.rawurlencode($commentId).'?actor='.rawurlencode($this->authorUrn($account))
        ));
    }
}
