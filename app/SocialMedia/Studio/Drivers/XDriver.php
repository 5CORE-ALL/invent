<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Support\Facades\Http;

class XDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'x';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => false, 'reply' => false, 'hide' => false, 'delete' => false, 'like' => false,
            'media' => ['image'], 'max_chars' => 280,
            'note' => 'Posts need an X API plan that includes write access. Reading replies needs a paid tier, so the inbox skips X.',
        ];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $token = $this->token($account);
        $text = trim($link ? $caption."\n".$link : $caption);
        if ($text === '' && $media === []) {
            throw new SocialMediaApiException('X needs some text or an image.');
        }

        $body = ['text' => $text];
        $images = array_values(array_filter($media, fn ($m) => ($m['type'] ?? '') === 'image'));
        if (count($media) > count($images)) {
            throw new SocialMediaApiException('X video upload is not supported yet — remove the video or untick X.');
        }
        if ($images !== []) {
            $ids = [];
            foreach (array_slice($images, 0, 4) as $image) {
                $ids[] = $this->uploadImage($token, $image);
            }
            $body['media'] = ['media_ids' => $ids];
        }

        $res = $this->decode($this->http($token)->post('https://api.x.com/2/tweets', $body));
        $id = (string) ($res['data']['id'] ?? '');
        $handle = $account->username ?: 'i';

        return ['id' => $id, 'url' => $id !== '' ? 'https://x.com/'.ltrim($handle, '@').'/status/'.$id : null];
    }

    private function uploadImage(string $token, array $image): string
    {
        $res = Http::withToken($token)->acceptJson()->timeout(120)
            ->attach('media', $this->mediaBytes($image), 'upload.'.(explode('/', $this->mediaMime($image))[1] ?? 'jpg'))
            ->post('https://api.x.com/2/media/upload', ['media_category' => 'tweet_image']);
        $json = $this->decode($res);
        $id = $json['data']['id'] ?? $json['media_id_string'] ?? null;
        if (! $id) {
            throw new SocialMediaApiException('X did not return a media id.');
        }

        return (string) $id;
    }
}
