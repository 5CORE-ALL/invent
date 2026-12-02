<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaApiException;

/** One Studio "account" = one Tumblr blog. Uses the NPF (Neue Post Format) posting endpoint. */
class TumblrDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'tumblr';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => false, 'reply' => false, 'hide' => false, 'delete' => false, 'like' => false,
            'media' => ['image', 'video'], 'max_chars' => 4000,
            'note' => 'Each blog is its own account. Text, photos, video and a link. Tumblr has no public comments API.',
        ];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $blocks = [];
        if (trim($caption) !== '') {
            $blocks[] = ['type' => 'text', 'text' => trim($caption)];
        }
        foreach (array_slice($media, 0, 10) as $m) {
            if (($m['type'] ?? 'image') === 'video') {
                $blocks[] = ['type' => 'video', 'media' => ['type' => $this->mediaMime($m), 'url' => $m['url']]];
            } else {
                $blocks[] = ['type' => 'image', 'media' => [['type' => $this->mediaMime($m), 'url' => $m['url']]]];
            }
        }
        if ($link) {
            $blocks[] = ['type' => 'link', 'url' => $link];
        }
        if ($blocks === []) {
            throw new SocialMediaApiException('Tumblr needs some text or media.');
        }

        $blog = rawurlencode($account->external_account_id);
        $res = $this->decode($this->http($this->token($account))->post('https://api.tumblr.com/v2/blog/'.$blog.'/posts', [
            'content' => $blocks, 'state' => 'published',
        ]));
        $id = (string) ($res['response']['id'] ?? $res['response']['id_string'] ?? '');

        return ['id' => $id, 'url' => $id !== '' ? 'https://'.$account->external_account_id.'.tumblr.com/post/'.$id : null];
    }
}
