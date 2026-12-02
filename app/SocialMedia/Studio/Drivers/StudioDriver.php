<?php

namespace App\SocialMedia\Studio\Drivers;

use App\Models\SocialMediaAccount;
use App\Models\StudioComment;
use App\SocialMedia\Exceptions\SocialMediaApiException;
use App\SocialMedia\Exceptions\SocialMediaAuthException;
use App\SocialMedia\Exceptions\SocialMediaRateLimitException;
use App\SocialMedia\Studio\StudioTokens;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * One driver per network. A driver only advertises what the official API really allows;
 * the UI reads capabilities() to decide which buttons to show.
 */
abstract class StudioDriver
{
    abstract public function platform(): string;

    /**
     * @return array{publish:bool,comments:bool,reply:bool,hide:bool,delete:bool,like:bool,media:list<string>,max_chars:int,note:string}
     */
    public function capabilities(): array
    {
        return [
            'publish' => false, 'comments' => false, 'reply' => false, 'hide' => false,
            'delete' => false, 'like' => false, 'media' => [], 'max_chars' => 0, 'note' => '',
        ];
    }

    /**
     * @param  list<array{url:string,type:string,path?:string}>  $media
     * @return array{id:string,url:?string}
     */
    public function publish(SocialMediaAccount $account, string $caption, ?string $link, array $media): array
    {
        throw new SocialMediaApiException(ucfirst($this->platform()).' publishing is not available through its official API for this app.');
    }

    /**
     * Normalised comments: external_id, external_post_id, parent_external_id, author_name, author_id,
     * author_avatar, body, like_count, commented_at, post_excerpt, post_url, is_mine, is_hidden.
     *
     * @return list<array<string, mixed>>
     */
    public function fetchComments(SocialMediaAccount $account): array
    {
        return [];
    }

    /** @return array{id:?string} */
    public function reply(SocialMediaAccount $account, StudioComment $comment, string $text): array
    {
        throw new SocialMediaApiException('Replying is not available for '.ucfirst($this->platform()).'.');
    }

    public function hide(SocialMediaAccount $account, StudioComment $comment, bool $hide = true): void
    {
        throw new SocialMediaApiException('Hiding comments is not available for '.ucfirst($this->platform()).'.');
    }

    public function delete(SocialMediaAccount $account, StudioComment $comment): void
    {
        throw new SocialMediaApiException('Deleting comments is not available for '.ucfirst($this->platform()).'.');
    }

    public function like(SocialMediaAccount $account, StudioComment $comment): void
    {
        throw new SocialMediaApiException('Liking comments is not available for '.ucfirst($this->platform()).'.');
    }

    protected function token(SocialMediaAccount $account): string
    {
        return StudioTokens::fresh($account);
    }

    protected function graph(string $path): string
    {
        return 'https://graph.facebook.com/'.config('social_media.graph_version', 'v21.0').'/'.ltrim($path, '/');
    }

    protected function http(string $token, array $headers = [], int $timeout = 60): PendingRequest
    {
        $req = Http::withToken($token)->acceptJson()->timeout($timeout);

        return $headers === [] ? $req : $req->withHeaders($headers);
    }

    /** @return array<string, mixed> */
    protected function decode(Response $response): array
    {
        if ($response->status() === 429) {
            throw new SocialMediaRateLimitException('Rate limited by '.ucfirst($this->platform()).' — try again in a few minutes.');
        }
        if (! $response->successful()) {
            $message = $this->errorMessage($response);
            $graphCode = (int) ($response->json('error.code') ?? 0);
            if ($response->status() === 401 || $graphCode === 190) {
                throw new SocialMediaAuthException($message ?: 'Access token rejected — reconnect the account.');
            }
            throw new SocialMediaApiException($message ?: 'The platform API returned HTTP '.$response->status().'.');
        }

        return $response->json() ?? [];
    }

    protected function errorMessage(Response $response): string
    {
        $json = $response->json();
        if (! is_array($json)) {
            return trim((string) $response->body());
        }
        $candidates = [
            $json['error']['error_user_msg'] ?? null,
            $json['error']['message'] ?? null,
            is_string($json['error'] ?? null) ? $json['error'] : null,
            $json['error_description'] ?? null,
            $json['detail'] ?? null,
            $json['errors'][0]['message'] ?? null,
            $json['message'] ?? null,
            $json['title'] ?? null,
        ];
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return '';
    }

    /** Absolute local path of an uploaded media item (for APIs that need the bytes). */
    protected function mediaBytes(array $item): string
    {
        $path = $item['path'] ?? null;
        if ($path && is_file($path)) {
            return (string) file_get_contents($path);
        }
        $res = Http::timeout(120)->get($item['url']);
        if (! $res->successful()) {
            throw new SocialMediaApiException('Could not read the media file '.$item['url']);
        }

        return $res->body();
    }

    protected function mediaMime(array $item): string
    {
        $ext = strtolower(pathinfo(parse_url((string) $item['url'], PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));

        return match ($ext) {
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
            'mp4' => 'video/mp4', 'mov' => 'video/quicktime',
            default => 'image/jpeg',
        };
    }

    protected function ts(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            return \Carbon\Carbon::parse($value)->setTimezone(config('app.timezone'))->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }
}
