<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaApiException;

/** One Studio "account" = one Pinterest board. Pins need a public image URL. */
class PinterestDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'pinterest';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => false, 'reply' => false, 'hide' => false, 'delete' => false, 'like' => false,
            'media' => ['image'], 'max_chars' => 800,
            'note' => 'Each board is its own account. Pins need an image (2–5 images make a carousel); the first line becomes the pin title. Pinterest has no public comments API.',
        ];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $images = array_values(array_filter($media, fn ($m) => ($m['type'] ?? 'image') === 'image'));
        if ($images === []) {
            throw new SocialMediaApiException('Pinterest pins need at least one image.');
        }

        $lines = preg_split('/\R/', trim($caption), 2) ?: [''];
        $title = mb_substr(trim($lines[0]), 0, 100);
        $description = mb_substr(trim($lines[1] ?? $lines[0]), 0, 800);

        $source = count($images) === 1
            ? ['source_type' => 'image_url', 'url' => $images[0]['url']]
            : ['source_type' => 'multiple_image_urls', 'items' => array_map(fn ($m) => ['url' => $m['url']], array_slice($images, 0, 5))];

        $body = [
            'board_id' => $account->external_account_id,
            'title' => $title,
            'description' => $description,
            'media_source' => $source,
        ];
        if ($link) {
            $body['link'] = $link;
        }

        $res = $this->decode($this->http($this->token($account))->post('https://api.pinterest.com/v5/pins', $body));
        $id = (string) ($res['id'] ?? '');

        return ['id' => $id, 'url' => $id !== '' ? 'https://www.pinterest.com/pin/'.$id.'/' : null];
    }
}
