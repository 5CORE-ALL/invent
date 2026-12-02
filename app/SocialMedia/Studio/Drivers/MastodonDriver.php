<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Support\Facades\Http;

/** Any Mastodon server: instance URL + an access token created under Preferences → Development. */
class MastodonDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'mastodon';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => false, 'reply' => false, 'hide' => false, 'delete' => false, 'like' => false,
            'media' => ['image', 'video'], 'max_chars' => 500,
            'note' => 'Works with any Mastodon server. Needs write:statuses and write:media on the token.',
        ];
    }

    private function base(SocialMediaAccount $account): string
    {
        $base = rtrim((string) $account->profile_url, '/');
        if ($base === '' || ! str_starts_with($base, 'http')) {
            throw new SocialMediaApiException('Mastodon instance URL is missing — reconnect the account.');
        }

        return $base;
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $token = $this->token($account);
        $base = $this->base($account);
        $text = trim($link ? $caption."\n".$link : $caption);
        if ($text === '' && $media === []) {
            throw new SocialMediaApiException('Mastodon needs some text or media.');
        }

        $ids = [];
        foreach (array_slice($media, 0, 4) as $item) {
            $res = $this->decode(Http::withToken($token)->acceptJson()->timeout(180)
                ->attach('file', $this->mediaBytes($item), basename((string) parse_url((string) $item['url'], PHP_URL_PATH)) ?: 'media')
                ->post($base.'/api/v2/media'));
            $ids[] = (string) $res['id'];
        }

        $body = ['status' => $text, 'visibility' => 'public'];
        if ($ids !== []) {
            $body['media_ids'] = $ids;
        }
        $res = $this->decode(Http::withToken($token)->acceptJson()->timeout(60)->post($base.'/api/v1/statuses', $body));

        return ['id' => (string) ($res['id'] ?? ''), 'url' => $res['url'] ?? null];
    }
}
