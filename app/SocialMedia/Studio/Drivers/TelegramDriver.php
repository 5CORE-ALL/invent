<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use Illuminate\Support\Facades\Http;

/** Telegram channel or group: bot token + chat id (add the bot as an admin of the channel). */
class TelegramDriver extends StudioDriver
{
    public function platform(): string
    {
        return 'telegram';
    }

    public function capabilities(): array
    {
        return [
            'publish' => true, 'comments' => false, 'reply' => false, 'hide' => false, 'delete' => false, 'like' => false,
            'media' => ['image', 'video'], 'max_chars' => 4096,
            'note' => 'Create a bot with @BotFather, add it as admin of your channel, then connect with the bot token and channel id.',
        ];
    }

    private function call(string $token, string $method, array $body): array
    {
        $res = Http::acceptJson()->timeout(120)->post('https://api.telegram.org/bot'.$token.'/'.$method, $body);
        $json = $res->json() ?? [];
        if (! $res->successful() || ! ($json['ok'] ?? false)) {
            throw new SocialMediaApiException((string) ($json['description'] ?? 'Telegram rejected the request.'));
        }

        return $json['result'] ?? [];
    }

    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        $token = (string) $account->access_token;
        $chat = $account->external_account_id;
        $text = trim($link ? $caption."\n".$link : $caption);
        if ($text === '' && $media === []) {
            throw new SocialMediaApiException('Telegram needs some text or media.');
        }

        if ($media === []) {
            $result = $this->call($token, 'sendMessage', ['chat_id' => $chat, 'text' => $text]);
        } elseif (count($media) === 1) {
            $isVideo = ($media[0]['type'] ?? '') === 'video';
            $result = $this->call($token, $isVideo ? 'sendVideo' : 'sendPhoto', [
                'chat_id' => $chat,
                $isVideo ? 'video' : 'photo' => $media[0]['url'],
                'caption' => mb_substr($text, 0, 1024),
            ]);
        } else {
            $group = [];
            foreach (array_slice($media, 0, 10) as $i => $item) {
                $group[] = array_filter([
                    'type' => ($item['type'] ?? '') === 'video' ? 'video' : 'photo',
                    'media' => $item['url'],
                    'caption' => $i === 0 ? mb_substr($text, 0, 1024) : null,
                ]);
            }
            $result = $this->call($token, 'sendMediaGroup', ['chat_id' => $chat, 'media' => $group]);
            $result = $result[0] ?? [];
        }

        $messageId = (string) ($result['message_id'] ?? '');
        $username = $result['chat']['username'] ?? ltrim((string) $account->username, '@');
        $url = $messageId !== '' && $username ? 'https://t.me/'.$username.'/'.$messageId : null;

        return ['id' => $messageId, 'url' => $url];
    }
}
