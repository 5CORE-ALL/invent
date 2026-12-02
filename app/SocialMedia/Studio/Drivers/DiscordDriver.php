<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Support\Facades\Http;

/** A Discord channel through a webhook URL (Channel settings → Integrations → Webhooks). */
class DiscordDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'discord';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => false, 'reply' => false, 'hide' => false, 'delete' => false, 'like' => false,
            'media' => ['image', 'video'], 'max_chars' => 2000,
            'note' => 'Posts into a channel via its webhook URL. Photos show as embeds; videos are linked.',
        ];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $url = (string) $account->access_token;
        if (! str_starts_with($url, 'https://')) {
            throw new SocialMediaApiException('Discord webhook URL is missing — reconnect the channel.');
        }

        $content = trim($caption);
        $embeds = [];
        foreach (array_slice($media, 0, 10) as $m) {
            if (($m['type'] ?? 'image') === 'video') {
                $content .= "\n".$m['url'];
            } elseif (count($embeds) < 4) {
                $embeds[] = ['image' => ['url' => $m['url']]];
            }
        }
        if ($link) {
            $content = trim($content."\n".$link);
        }
        if (trim($content) === '' && $embeds === []) {
            throw new SocialMediaApiException('Discord needs some text or media.');
        }

        $body = ['content' => mb_substr($content, 0, 2000)];
        if ($embeds) {
            $body['embeds'] = $embeds;
        }
        $res = $this->decode(Http::acceptJson()->timeout(30)->post($url.(str_contains($url, '?') ? '&' : '?').'wait=true', $body));
        $id = (string) ($res['id'] ?? '');
        $guild = (string) ($res['guild_id'] ?? '@me');
        $channel = (string) ($res['channel_id'] ?? '');

        return ['id' => $id, 'url' => ($id !== '' && $channel !== '') ? "https://discord.com/channels/$guild/$channel/$id" : null];
    }
}
