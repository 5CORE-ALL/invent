<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Support\Facades\Http;

/** Connect with a handle + app password (Settings → App passwords on bsky.app). No OAuth app needed. */
class BlueskyDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'bluesky';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => false, 'reply' => false, 'hide' => false, 'delete' => false, 'like' => false,
            'media' => ['image'], 'max_chars' => 300,
            'note' => 'Connect with your handle and an app password. Up to 4 images per post.',
        ];
    }

    private function pds(SocialMediaAccount $account): string
    {
        return rtrim($account->profile_url && str_starts_with((string) $account->profile_url, 'http') && ! str_contains((string) $account->profile_url, 'bsky.app')
            ? (string) $account->profile_url
            : 'https://bsky.social', '/');
    }

    /** @return array{jwt:string,did:string,handle:string,pds:string} */
    private function session(SocialMediaAccount $account): array
    {
        $pds = $this->pds($account);
        $res = Http::acceptJson()->timeout(30)->post($pds.'/xrpc/com.atproto.server.createSession', [
            'identifier' => $account->external_account_id,
            'password' => (string) $account->access_token,
        ]);
        $json = $this->decode($res);

        return ['jwt' => (string) $json['accessJwt'], 'did' => (string) $json['did'], 'handle' => (string) ($json['handle'] ?? $account->external_account_id), 'pds' => $pds];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $s = $this->session($account);
        $text = trim($link ? $caption."\n".$link : $caption);
        if ($text === '' && $media === []) {
            throw new SocialMediaApiException('Bluesky needs some text or an image.');
        }

        $record = [
            '$type' => 'app.bsky.feed.post',
            'text' => $text,
            'createdAt' => gmdate('Y-m-d\TH:i:s.000\Z'),
            'langs' => ['en'],
        ];

        $facets = [];
        if (preg_match_all('~https?://[^\s]+~u', $text, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$url, $start]) {
                $url = rtrim($url, '.,;:!?)');
                $facets[] = [
                    'index' => ['byteStart' => $start, 'byteEnd' => $start + strlen($url)],
                    'features' => [['$type' => 'app.bsky.richtext.facet#link', 'uri' => $url]],
                ];
            }
        }
        if (preg_match_all('~(?<![\w/])#(\w+)~u', $text, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$tag, $start]) {
                $facets[] = [
                    'index' => ['byteStart' => $start, 'byteEnd' => $start + strlen($tag)],
                    'features' => [['$type' => 'app.bsky.richtext.facet#tag', 'tag' => ltrim($tag, '#')]],
                ];
            }
        }
        if ($facets !== []) {
            $record['facets'] = $facets;
        }

        $images = array_values(array_filter($media, fn ($x) => ($x['type'] ?? '') === 'image'));
        if (count($media) > count($images)) {
            throw new SocialMediaApiException('Bluesky video upload is not supported yet — remove the video or untick Bluesky.');
        }
        if ($images !== []) {
            $embedded = [];
            foreach (array_slice($images, 0, 4) as $image) {
                $blob = $this->decode(Http::withToken($s['jwt'])->acceptJson()->timeout(120)
                    ->withBody($this->mediaBytes($image), $this->mediaMime($image))
                    ->post($s['pds'].'/xrpc/com.atproto.repo.uploadBlob'));
                $embedded[] = ['alt' => '', 'image' => $blob['blob']];
            }
            $record['embed'] = ['$type' => 'app.bsky.embed.images', 'images' => $embedded];
        }

        $res = $this->decode(Http::withToken($s['jwt'])->acceptJson()->timeout(30)->post($s['pds'].'/xrpc/com.atproto.repo.createRecord', [
            'repo' => $s['did'],
            'collection' => 'app.bsky.feed.post',
            'record' => $record,
        ]));

        $uri = (string) ($res['uri'] ?? '');
        $rkey = $uri !== '' ? substr($uri, strrpos($uri, '/') + 1) : '';

        return ['id' => $uri, 'url' => $rkey !== '' ? 'https://bsky.app/profile/'.$s['handle'].'/post/'.$rkey : null];
    }
}
