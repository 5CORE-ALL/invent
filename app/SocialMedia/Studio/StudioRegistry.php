<?php

namespace App\SocialMedia\Studio;

use App\SocialMedia\Studio\Drivers\BlueskyDriver;
use App\SocialMedia\Studio\Drivers\FacebookDriver;
use App\SocialMedia\Studio\Drivers\InstagramDriver;
use App\SocialMedia\Studio\Drivers\LinkedInDriver;
use App\SocialMedia\Studio\Drivers\MastodonDriver;
use App\SocialMedia\Studio\Drivers\StudioDriver;
use App\SocialMedia\Studio\Drivers\TelegramDriver;
use App\SocialMedia\Studio\Drivers\TikTokDriver;
use App\SocialMedia\Studio\Drivers\XDriver;
use App\SocialMedia\Studio\Drivers\YouTubeDriver;
use InvalidArgumentException;

class StudioRegistry
{
    /** @var array<string, class-string<StudioDriver>> */
    private const DRIVERS = [
        'facebook' => FacebookDriver::class,
        'instagram' => InstagramDriver::class,
        'linkedin' => LinkedInDriver::class,
        'youtube' => YouTubeDriver::class,
        'x' => XDriver::class,
        'tiktok' => TikTokDriver::class,
        'bluesky' => BlueskyDriver::class,
        'mastodon' => MastodonDriver::class,
        'telegram' => TelegramDriver::class,
    ];

    /**
     * Look & connect method per network. connect = oauth (one-click, needs developer app keys) or manual (paste credentials).
     * To add another network: write a driver, add it above and add a row here.
     */
    private const META = [
        'facebook' => ['label' => 'Facebook', 'icon' => 'fa-brands fa-facebook-f', 'color' => '#1877f2', 'connect' => 'oauth', 'oauth' => 'meta'],
        'instagram' => ['label' => 'Instagram', 'icon' => 'fa-brands fa-instagram', 'color' => '#e1306c', 'connect' => 'oauth', 'oauth' => 'meta'],
        'linkedin' => ['label' => 'LinkedIn', 'icon' => 'fa-brands fa-linkedin-in', 'color' => '#0a66c2', 'connect' => 'oauth', 'oauth' => 'linkedin'],
        'youtube' => ['label' => 'YouTube', 'icon' => 'fa-brands fa-youtube', 'color' => '#ff0033', 'connect' => 'oauth', 'oauth' => 'google'],
        'x' => ['label' => 'X', 'icon' => 'fa-brands fa-x-twitter', 'color' => '#111111', 'connect' => 'oauth', 'oauth' => 'x'],
        'tiktok' => ['label' => 'TikTok', 'icon' => 'fa-brands fa-tiktok', 'color' => '#00c2c7', 'connect' => 'oauth', 'oauth' => 'tiktok'],
        'bluesky' => [
            'label' => 'Bluesky', 'icon' => 'fa-brands fa-bluesky', 'color' => '#1185fe', 'connect' => 'manual',
            'fields' => [
                ['name' => 'external_account_id', 'label' => 'Handle', 'placeholder' => 'yourbrand.bsky.social', 'type' => 'text', 'required' => true],
                ['name' => 'access_token', 'label' => 'App password', 'placeholder' => 'xxxx-xxxx-xxxx-xxxx', 'type' => 'password', 'required' => true],
                ['name' => 'profile_url', 'label' => 'Server (optional)', 'placeholder' => 'https://bsky.social', 'type' => 'text', 'required' => false],
            ],
        ],
        'mastodon' => [
            'label' => 'Mastodon', 'icon' => 'fa-brands fa-mastodon', 'color' => '#6364ff', 'connect' => 'manual',
            'fields' => [
                ['name' => 'profile_url', 'label' => 'Instance URL', 'placeholder' => 'https://mastodon.social', 'type' => 'text', 'required' => true],
                ['name' => 'external_account_id', 'label' => 'Username', 'placeholder' => 'yourbrand', 'type' => 'text', 'required' => true],
                ['name' => 'access_token', 'label' => 'Access token', 'placeholder' => 'Preferences > Development', 'type' => 'password', 'required' => true],
            ],
        ],
        'telegram' => [
            'label' => 'Telegram', 'icon' => 'fa-brands fa-telegram', 'color' => '#27a7e7', 'connect' => 'manual',
            'fields' => [
                ['name' => 'access_token', 'label' => 'Bot token', 'placeholder' => '123456:ABC-DEF…', 'type' => 'password', 'required' => true],
                ['name' => 'external_account_id', 'label' => 'Channel / chat id', 'placeholder' => '@yourchannel or -100123…', 'type' => 'text', 'required' => true],
                ['name' => 'account_name', 'label' => 'Display name', 'placeholder' => 'Our channel', 'type' => 'text', 'required' => false],
            ],
        ],
    ];

    /** @return list<string> */
    public function platforms(): array
    {
        return array_keys(self::DRIVERS);
    }

    public function driver(string $platform): StudioDriver
    {
        $class = self::DRIVERS[$platform] ?? null;
        if ($class === null) {
            throw new InvalidArgumentException('Unsupported platform: '.$platform);
        }

        return app($class);
    }

    /** @return array<string, array<string, mixed>> */
    public function catalog(): array
    {
        $out = [];
        foreach (self::META as $key => $meta) {
            $oauthKey = $meta['oauth'] ?? null;
            $configured = $oauthKey === null
                ? true
                : (filled(config("social_media.oauth.$oauthKey.client_id")) && filled(config("social_media.oauth.$oauthKey.client_secret")));
            $out[$key] = $meta + [
                'key' => $key,
                'configured' => $configured,
                'caps' => $this->driver($key)->capabilities(),
            ];
        }

        return $out;
    }
}
